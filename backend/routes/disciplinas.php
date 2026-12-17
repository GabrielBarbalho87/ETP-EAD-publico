<?php
// ============================================================
// disciplinas.php — AS DISCIPLINAS DE UM MÓDULO.
//
// O curso é  Curso → Módulo → Disciplina → Aula.
// A disciplina é a matéria dentro do módulo ("Anatomia e
// Fisiologia Humana", "Biossegurança"). Dentro dela ficam as aulas.
//
// Rotas (todas só para ADMIN):
//   GET    /disciplinas?modulo_id=30   → lista as do módulo
//   POST   /disciplinas                → cria
//   PUT    /disciplinas/{id}           → muda título, descrição, ordem
//   DELETE /disciplinas/{id}           → apaga (SÓ SUPER)
//
// 🔑 DUAS COISAS QUE VALE SABER ANTES DE MEXER AQUI:
//
// 1) MÓDULO SEM DISCIPLINA CONTINUA VALENDO. Todo o conteúdo
//    cadastrado antes de 29/08/2026 tem as aulas soltas dentro do
//    módulo, e vai continuar assim até alguém organizar. O sistema
//    inteiro trata "aula sem disciplina" como normal, não como erro.
//
// 2) APAGAR A DISCIPLINA NÃO APAGA AS AULAS. O schema tem
//    ON DELETE SET NULL: as aulas voltam a ser soltas no módulo.
//    Apagar uma caixa não pode apagar o que estava dentro dela —
//    e é por isso que esta rota, ao contrário do apagar módulo,
//    não precisa perguntar "tem certeza?" com contagem de aulas.
// ============================================================


// ------------------------------------------------------------
// GET /disciplinas?modulo_id=30
// ------------------------------------------------------------
function disciplinas_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $moduloId = (int)($_GET['modulo_id'] ?? 0);
    if ($moduloId <= 0) {
        Http::error('Informe o módulo.', 400);
    }

    // 🔒 O porteiro: esse módulo é mesmo da unidade dele?
    $modulo = Conteudo::modulo($moduloId, $unidade['id']);

    $stmt = Database::conn()->prepare(
        'SELECT d.id, d.titulo, d.descricao, d.ordem, d.ativo, d.professor_id,
                u.nome AS professor_nome,
                (SELECT COUNT(*) FROM aulas a WHERE a.disciplina_id = d.id) AS total_aulas
           FROM disciplinas d
           LEFT JOIN usuarios u ON u.id = d.professor_id
          WHERE d.modulo_id = ?
          ORDER BY d.ordem, d.id'
    );
    $stmt->execute([$moduloId]);

    // Quantas aulas do módulo ainda estão SOLTAS (sem disciplina).
    // A tela precisa disso pra mostrar a caixa "Aulas sem
    // disciplina" — sem esse número ela não saberia que existe
    // conteúdo esperando ser organizado.
    $soltas = Database::conn()->prepare(
        'SELECT COUNT(*) FROM aulas WHERE modulo_id = ? AND disciplina_id IS NULL'
    );
    $soltas->execute([$moduloId]);

    Http::json([
        'modulo' => [
            'id'     => (int)$modulo['id'],
            'numero' => (int)$modulo['numero'],
            'titulo' => $modulo['titulo'],
        ],
        'disciplinas' => array_map(fn(array $d) => [
            'id'          => (int)$d['id'],
            'titulo'      => $d['titulo'],
            'descricao'   => $d['descricao'],
            'ordem'       => (int)$d['ordem'],
            'ativo'       => (bool)$d['ativo'],
            'total_aulas' => (int)$d['total_aulas'],

            // 📌 09/09/2026 — QUEM RESPONDE AS DÚVIDAS DESTA
            // DISCIPLINA. Vazio é normal, e é como todas nascem:
            // aí a dúvida vai para a coordenação (lib/Duvidas.php).
            'professor_id'   => $d['professor_id'] !== null ? (int)$d['professor_id'] : null,
            'professor_nome' => $d['professor_nome'],
        ], $stmt->fetchAll()),
        'aulas_sem_disciplina' => (int)$soltas->fetchColumn(),
    ]);
}


// ------------------------------------------------------------
// POST /disciplinas — cria uma disciplina dentro de um módulo.
//
// Corpo: { "modulo_id": 30, "titulo": "Anatomia", "descricao": "..." }
// ------------------------------------------------------------
function disciplinas_criar(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $moduloId = (int)($b['modulo_id'] ?? 0);
    if ($moduloId <= 0) {
        Http::error('Informe o módulo.', 400);
    }
    Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $id = disciplinas_gravar_nova(
        $moduloId,
        (string)($b['titulo'] ?? ''),
        (string)($b['descricao'] ?? ''),
        (int)($payload['adminId'] ?? 0) ?: null
    );

    Http::json(['id' => $id, 'mensagem' => 'Disciplina criada.'], 201);
}


// ------------------------------------------------------------
// A gravação em si, separada porque DUAS rotas precisam dela: esta
// e a de criar módulo (que já cria a primeira disciplina junto,
// pedido dela em 29/08/2026). Duas cópias divergiriam — alguém
// arrumaria o corte de 160 caracteres num lado e esqueceria do
// outro. É o mesmo motivo do EditorDePerguntas e do TrilhaDoCurso.
//
// Devolve o id da disciplina criada.
// ------------------------------------------------------------
function disciplinas_gravar_nova(int $moduloId, string $titulo, string $descricao, ?int $autorId): int
{
    $titulo = trim($titulo);
    if ($titulo === '') {
        Http::error('A disciplina precisa de um título.', 400);
    }
    // Corta no tamanho da coluna. Sem isso o banco recusaria a
    // gravação com um erro feio em vez de simplesmente encurtar.
    $titulo = mb_substr($titulo, 0, 160);

    $descricao = trim($descricao);
    $descricao = $descricao === '' ? null : $descricao;

    $ordem = Conteudo::proximaOrdem('disciplinas', 'modulo_id', $moduloId);

    $pdo = Database::conn();
    $pdo->prepare(
        'INSERT INTO disciplinas (modulo_id, titulo, descricao, ordem, ativo, criado_por)
              VALUES (?, ?, ?, ?, 1, ?)'
    )->execute([$moduloId, $titulo, $descricao, $ordem, $autorId]);

    return (int)$pdo->lastInsertId();
}


// ------------------------------------------------------------
// PUT /disciplinas/{id} — muda o que já existe.
//
// Só mexe no que foi ENVIADO (array_key_exists): se a tela mandar
// só o título, a descrição fica como estava. "Se não veio, vira
// vazio" apagaria a descrição sem ninguém pedir.
// ------------------------------------------------------------
function disciplinas_atualizar(int $id): void
{
    $payload    = Auth::requireAdmin();
    $b          = Http::body();
    $unidade    = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $disciplina = Conteudo::disciplina($id, $unidade['id']);   // 🔒 porteiro

    $campos  = [];
    $valores = [];

    if (array_key_exists('titulo', $b)) {
        $titulo = trim((string)$b['titulo']);
        if ($titulo === '') {
            Http::error('A disciplina precisa de um título.', 400);
        }
        $campos[]  = 'titulo = ?';
        $valores[] = mb_substr($titulo, 0, 160);
    }

    if (array_key_exists('descricao', $b)) {
        $descricao = trim((string)$b['descricao']);
        $campos[]  = 'descricao = ?';
        $valores[] = $descricao === '' ? null : $descricao;
    }

    if (array_key_exists('ordem', $b)) {
        $campos[]  = 'ordem = ?';
        $valores[] = max(1, (int)$b['ordem']);
    }

    if (array_key_exists('ativo', $b)) {
        $campos[]  = 'ativo = ?';
        $valores[] = !empty($b['ativo']) ? 1 : 0;
    }

    // 📌 09/09/2026 — QUEM RESPONDE AS DÚVIDAS DESTA DISCIPLINA.
    //
    // 🔒 O id enviado tem que ser de alguém que EXISTE, está
    // ATIVO, é professor ou coordenação, e é DESTA unidade. Sem
    // esta conferência, trocar o número na tela penduraria as
    // dúvidas dos alunos numa conta de outra unidade — e elas
    // sumiriam da fila de quem deveria responder.
    //
    // Vazio devolve a disciplina à coordenação, e é assim que se
    // desfaz uma escolha errada.
    if (array_key_exists('professor_id', $b)) {
        $professorId = $b['professor_id'] === null || $b['professor_id'] === ''
            ? null
            : (int)$b['professor_id'];

        if ($professorId !== null) {
            $stmt = Database::conn()->prepare(
                "SELECT id FROM usuarios
                  WHERE id = ? AND ativo = 1
                    AND (
                          (role IN ('professor', 'unidade') AND (unidade_id = ? OR unidade_id IS NULL))
                          /* 📌 08/12/2026 — coordenador que trabalha nesta unidade */
                       OR (role = 'coordenador' AND EXISTS (SELECT 1 FROM usuario_unidades uu
                                                              WHERE uu.usuario_id = usuarios.id AND uu.unidade_id = ?))
                        )"
            );
            $stmt->execute([$professorId, $unidade['id'], $unidade['id']]);
            if ($stmt->fetchColumn() === false) {
                Http::error('Escolha um professor ou coordenador desta unidade.', 400);
            }
        }

        $campos[]  = 'professor_id = ?';
        $valores[] = $professorId;
    }

    if (!$campos) {
        Http::error('Nada para alterar.', 400);
    }

    $valores[] = (int)$disciplina['id'];
    Database::conn()
        ->prepare('UPDATE disciplinas SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($valores);

    Http::json(['mensagem' => 'Disciplina atualizada.']);
}


// ------------------------------------------------------------
// PUT /modulos/{id}/organizar — A ORDEM INTEIRA DO MÓDULO, DE UMA
// VEZ SÓ. É o que o arrastar da tela usa.
//
// Corpo:
//   {
//     "disciplinas": [ { "id": 7, "aulas": [12, 15, 13] },
//                      { "id": 9, "aulas": [21] } ],
//     "soltas":      [ 30, 31 ]
//   }
//
// 🔑 POR QUE UMA ROTA SÓ, E NÃO UM PEDIDO POR AULA:
// arrastar uma aula de uma disciplina para outra mexe em TRÊS
// coisas ao mesmo tempo — a disciplina dela, a posição no destino
// e as posições de quem ficou para trás na origem. Mandando um
// pedido por item, um erro no meio (internet caindo, aba fechada)
// deixaria metade da ordem gravada e metade não — e a ordem é o
// que decide o cadeado do aluno. Aqui é tudo ou nada.
//
// A ordem é a POSIÇÃO na lista: o primeiro id vira ordem 1, o
// segundo 2, e assim por diante. A tela não precisa calcular
// número nenhum, só mandar na sequência em que desenhou.
// ------------------------------------------------------------
function modulos_organizar(int $moduloId): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    // 🔒 O QUE REALMENTE É DESTE MÓDULO. Tudo que chegou do
    // navegador é conferido contra estas duas listas: id que não
    // estiver aqui é simplesmente ignorado. Sem isto, alguém
    // poderia mandar a aula de outro curso e ela mudaria de dono.
    $stmt = $pdo->prepare('SELECT id FROM disciplinas WHERE modulo_id = ?');
    $stmt->execute([$moduloId]);
    $disciplinasDoModulo = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    $stmt = $pdo->prepare('SELECT id FROM aulas WHERE modulo_id = ?');
    $stmt->execute([$moduloId]);
    $aulasDoModulo = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    // ⚠️ Uma aula não pode aparecer em dois lugares da mesma lista.
    // Se a tela mandasse a mesma aula em duas disciplinas, ela
    // acabaria na última — em silêncio. Aqui a primeira vale e as
    // repetidas são descartadas.
    $jaVistas = [];

    $mudancas = ['disciplinas' => 0, 'aulas' => 0];

    // Quais disciplinas a tela citou — o resto vai pro fim da fila
    // (o porquê está mais abaixo).
    $citadas = [];

    $pdo->beginTransaction();
    try {
        $posDisciplina = 0;

        foreach ((array)($b['disciplinas'] ?? []) as $d) {
            $discId = (int)($d['id'] ?? 0);
            if (!isset($disciplinasDoModulo[$discId]) || isset($citadas[$discId])) {
                continue;   // 🔒 não é deste módulo, ou veio repetida
            }
            $citadas[$discId] = true;

            $posDisciplina++;
            $pdo->prepare('UPDATE disciplinas SET ordem = ? WHERE id = ?')
                ->execute([$posDisciplina, $discId]);
            $mudancas['disciplinas']++;

            $posAula = 0;
            foreach ((array)($d['aulas'] ?? []) as $aulaId) {
                $aulaId = (int)$aulaId;
                if (!isset($aulasDoModulo[$aulaId]) || isset($jaVistas[$aulaId])) {
                    continue;
                }
                $jaVistas[$aulaId] = true;
                $posAula++;

                $pdo->prepare('UPDATE aulas SET disciplina_id = ?, ordem = ? WHERE id = ?')
                    ->execute([$discId, $posAula, $aulaId]);
                $mudancas['aulas']++;
            }
        }

        // ⚠️ AS DISCIPLINAS QUE A TELA NÃO CITOU VÃO PARA O FIM.
        //
        // Na prática a tela manda o módulo inteiro, então isto quase
        // nunca roda. Mas se um dia mandar só parte — outra tela, um
        // pedido pela metade — as não citadas ficariam com a ordem
        // ANTIGA e poderiam empatar com as novas (duas disciplinas
        // com ordem 1). Empate de ordem é decidido por desempate
        // interno, ou seja: a fila do aluno mudaria sozinha, sem
        // ninguém ter pedido. Mandando as sobras para o fim, a
        // numeração continua sendo 1, 2, 3… sem buraco nem empate.
        $sobraram = $pdo->prepare(
            'SELECT id FROM disciplinas WHERE modulo_id = ? ORDER BY ordem, id'
        );
        $sobraram->execute([$moduloId]);
        foreach (array_map('intval', $sobraram->fetchAll(PDO::FETCH_COLUMN)) as $discId) {
            if (isset($citadas[$discId])) {
                continue;
            }
            $posDisciplina++;
            $pdo->prepare('UPDATE disciplinas SET ordem = ? WHERE id = ?')
                ->execute([$posDisciplina, $discId]);
        }

        // As que ficaram fora de qualquer disciplina.
        $posSolta = 0;
        foreach ((array)($b['soltas'] ?? []) as $aulaId) {
            $aulaId = (int)$aulaId;
            if (!isset($aulasDoModulo[$aulaId]) || isset($jaVistas[$aulaId])) {
                continue;
            }
            $jaVistas[$aulaId] = true;
            $posSolta++;

            $pdo->prepare('UPDATE aulas SET disciplina_id = NULL, ordem = ? WHERE id = ?')
                ->execute([$posSolta, $aulaId]);
            $mudancas['aulas']++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[ETP-EAD] falha ao organizar o modulo ' . $moduloId . ': ' . $e->getMessage());
        Http::error('Não consegui salvar a nova ordem. Tente de novo.', 500);
    }

    Http::json([
        'mensagem'             => 'Ordem salva.',
        'disciplinas_mexidas'  => $mudancas['disciplinas'],
        'aulas_mexidas'        => $mudancas['aulas'],
    ]);
}


// ------------------------------------------------------------
// DELETE /disciplinas/{id} — apaga a disciplina.
//
// 🔒 SÓ O SUPER-ADMIN APAGA (mesma regra das aulas, módulos,
// materiais e exercícios, fechada em 27/08/2026).
//
// ⚠️ As aulas NÃO são apagadas: o ON DELETE SET NULL do schema faz
// elas voltarem a ser aulas soltas do módulo. A resposta diz
// quantas voltaram, pra tela poder avisar — senão o professor
// apaga a disciplina e acha que perdeu 8 aulas.
// ------------------------------------------------------------
function disciplinas_excluir(int $id): void
{
    $payload    = Auth::requireSuper();
    $b          = Http::body();
    $unidade    = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $disciplina = Conteudo::disciplina($id, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    $conta = $pdo->prepare('SELECT COUNT(*) FROM aulas WHERE disciplina_id = ?');
    $conta->execute([(int)$disciplina['id']]);
    $aulas = (int)$conta->fetchColumn();

    $pdo->prepare('DELETE FROM disciplinas WHERE id = ?')->execute([(int)$disciplina['id']]);

    Http::json([
        'mensagem'      => $aulas > 0
            ? "Disciplina apagada. As {$aulas} aula(s) dela voltaram a ser aulas soltas do módulo."
            : 'Disciplina apagada.',
        'aulas_soltas'  => $aulas,
    ]);
}
