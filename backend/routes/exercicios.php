<?php
// ============================================================
// exercicios.php — O QUIZ, DO LADO DE QUEM MONTA.
//
// Aqui o professor cria o quiz, escreve as perguntas e vê como a
// turma foi. A tela do ALUNO responder está em routes/aluno.php.
//
// Rotas (todas só para ADMIN):
//   GET    /exercicios?modulo_id=5   → lista os quizzes do módulo
//   POST   /exercicios               → cria o quiz (o cabeçalho)
//   GET    /exercicios/{id}          → abre pra editar (COM gabarito)
//   PUT    /exercicios/{id}          → muda título, enunciado, nota
//   DELETE /exercicios/{id}          → apaga
//   PUT    /exercicios/{id}/questoes → salva as perguntas de uma vez
//   GET    /exercicios/{id}/notas    → como a turma foi
//
// ⚠️ DECISÕES DA ESCOLA QUE ESTÃO EMBUTIDAS AQUI (2026-08-14):
//   • Só existe pergunta de MÚLTIPLA ESCOLHA com UMA resposta
//     certa. Certo-ou-errado e "marque todas" ficaram de fora
//     de propósito, pra tela do professor não virar um formulário
//     complicado. O banco aceita os outros tipos se um dia mudar.
//   • ⚠️ O aluno faz o exercício NO MÁXIMO 2 VEZES (mudou em
//     27/08/2026, por decisão da direção — antes era à vontade).
//     A nota que vale continua sendo a MELHOR das tentativas.
//     Quem segura isso é routes/aluno.php, no momento de abrir e
//     no de enviar; aqui só nasce o número.
//   • O quiz NÃO tranca o módulo seguinte (isso é só assistir as
//     aulas — ver lib/Trilha.php).
// ============================================================


// Quantas vezes o aluno pode fazer cada exercício.
//
// Fica aqui, num lugar só, porque é uma REGRA DA ESCOLA e não uma
// escolha de quem monta o quiz: a direção pediu que valesse para
// todos igual. Se um dia pedirem 3, muda-se este número — e a
// migração `2026-08-27-limite-tentativas.sql` reaplica o valor
// novo nos exercícios que já existem.
//
// O valor 0 continua significando "à vontade" no resto do
// sistema; é o que os exercícios antigos guardavam.
const EXERCICIOS_TENTATIVAS = 2;


// ------------------------------------------------------------
// Confere que este exercício é da unidade do admin, subindo a
// corrente exercício → módulo → curso → unidade.
// (É o mesmo cuidado do lib/Conteudo.php, aplicado ao quiz.)
// ------------------------------------------------------------
function exercicios_do_admin(int $exercicioId, int $unidadeId): array
{
    $stmt = Database::conn()->prepare(
        'SELECT e.*, m.titulo AS modulo_titulo, m.curso_id
           FROM exercicios e
           JOIN modulos m ON m.id = e.modulo_id
           JOIN cursos  c ON c.id = m.curso_id
          WHERE e.id = ? AND c.unidade_id = ?'
    );
    $stmt->execute([$exercicioId, $unidadeId]);
    $ex = $stmt->fetch();

    if (!$ex) {
        Http::error('Exercício não encontrado.', 404);
    }
    return $ex;
}


// ------------------------------------------------------------
// 📌 25/11/2026 — A PROVA DO MINICURSO (37ª).
//
// Um exercício marcado como prova é o que decide o certificado
// (nota >= 6, ver lib/Certificados.php). Três regras, conferidas
// AQUI porque a tela pode ser pulada:
//   • só em módulo MINICURSO — módulo comum não dá certificado;
//   • SOLTA do módulo (sem aula) — ela cobra o minicurso inteiro e
//     só abre depois de todas as aulas assistidas;
//   • UMA por minicurso — com duas, qual delas daria o certificado?
// ------------------------------------------------------------
function exercicios_conferir_prova(int $moduloId, ?int $aulaId, int $exercicioId = 0): void
{
    $pdo  = Database::conn();
    $stmt = $pdo->prepare('SELECT minicurso FROM modulos WHERE id = ?');
    $stmt->execute([$moduloId]);
    if ((int)$stmt->fetchColumn() !== 1) {
        Http::error('Só o minicurso tem prova com certificado.', 400);
    }
    if ($aulaId !== null && $aulaId > 0) {
        Http::error('A prova do minicurso fica no minicurso todo, não presa a uma aula.', 400);
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM exercicios WHERE modulo_id = ? AND prova = 1 AND id <> ?'
    );
    $stmt->execute([$moduloId, $exercicioId]);
    if ((int)$stmt->fetchColumn() > 0) {
        Http::error('Este minicurso já tem uma prova. Desmarque a outra antes.', 409);
    }
}


// ------------------------------------------------------------
// GET /exercicios?modulo_id=5  (ou ?aula_id=9)
// ------------------------------------------------------------
function exercicios_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $moduloId = (int)($_GET['modulo_id'] ?? 0);
    $aulaId   = (int)($_GET['aula_id'] ?? 0);

    if ($moduloId <= 0 && $aulaId <= 0) {
        Http::error('Informe o módulo ou a aula.', 400);
    }

    if ($aulaId > 0) {
        $aula     = Conteudo::aula($aulaId, $unidade['id']);   // 🔒 porteiro
        $where    = 'e.aula_id = ?';
        $valor    = $aulaId;
    } else {
        $modulo   = Conteudo::modulo($moduloId, $unidade['id']);
        $where    = 'e.modulo_id = ?';
        $valor    = $moduloId;
    }

    $stmt = Database::conn()->prepare(
        "SELECT e.id, e.tipo, e.titulo, e.enunciado, e.nota_maxima, e.prazo, e.ativo,
                e.aula_id, e.modulo_id,
                e.sorteio_qtd, e.embaralhar_alternativas, e.prova,
                (SELECT COUNT(*) FROM questoes q
                  WHERE q.exercicio_id = e.id AND q.ativo = 1) AS total_questoes,
                /* O banco que ESTE exercicio alcanca. Preso a uma
                   aula, so as perguntas daquela aula; solto no
                   modulo, o banco inteiro. Mostrar o total do
                   modulo num exercicio de aula esconderia o
                   problema que a lista existe pra denunciar. */
                (CASE WHEN e.aula_id IS NULL
                      THEN (SELECT COUNT(*) FROM questoes q
                             WHERE q.modulo_id = e.modulo_id AND q.ativo = 1)
                      ELSE (SELECT COUNT(*) FROM questoes q
                             WHERE q.aula_id = e.aula_id AND q.ativo = 1)
                 END) AS total_no_banco,
                (SELECT COUNT(DISTINCT CONCAT(t.unidade_id,'-',t.matricula))
                   FROM tentativas t
                  WHERE t.exercicio_id = e.id AND t.enviada_em IS NOT NULL) AS alunos_responderam
           FROM exercicios e
          WHERE {$where}
          ORDER BY e.id"
    );
    $stmt->execute([$valor]);

    Http::json(['exercicios' => array_map(fn(array $e) => [
        'id'                 => (int)$e['id'],
        'tipo'               => $e['tipo'],
        'titulo'             => $e['titulo'],
        'enunciado'          => $e['enunciado'],
        'nota_maxima'        => (float)$e['nota_maxima'],
        'prazo'              => $e['prazo'],
        'ativo'              => (bool)$e['ativo'],
        'modulo_id'          => (int)$e['modulo_id'],
        'aula_id'            => $e['aula_id'] !== null ? (int)$e['aula_id'] : null,
        'total_questoes'     => (int)$e['total_questoes'],
        // O sorteio: 0 = lista fixa (as perguntas do próprio
        // exercício); >0 = quantas sortear do banco do módulo.
        'sorteio_qtd'        => (int)$e['sorteio_qtd'],
        'total_no_banco'     => (int)$e['total_no_banco'],
        'embaralhar_alternativas' => (bool)$e['embaralhar_alternativas'],
        'prova'              => (bool)$e['prova'],   // 📌 25/11/2026
        'alunos_responderam' => (int)$e['alunos_responderam'],
    ], $stmt->fetchAll())]);
}


// ------------------------------------------------------------
// POST /exercicios — cria o cabeçalho do quiz.
// As perguntas entram depois, pela rota /questoes.
// ------------------------------------------------------------
function exercicios_criar(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $moduloId = (int)($b['modulo_id'] ?? 0);
    if ($moduloId <= 0) {
        Http::error('Informe o módulo.', 400);
    }
    Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    // O quiz pode ficar preso a UMA aula ("responda depois de
    // assistir esta") ou solto no módulo ("revisão do módulo").
    $aulaId = (int)($b['aula_id'] ?? 0);
    if ($aulaId > 0) {
        $aula = Conteudo::aula($aulaId, $unidade['id']);
        if ((int)$aula['modulo_id'] !== $moduloId) {
            Http::error('Essa aula não é deste módulo.', 400);
        }
    }

    $titulo = trim((string)($b['titulo'] ?? ''));
    if ($titulo === '') {
        Http::error('O exercício precisa de um título.', 400);
    }

    // Por ora só quiz. O tipo 'envio' é a Fase 5.
    $tipo = ($b['tipo'] ?? 'quiz') === 'envio' ? 'envio' : 'quiz';

    $enunciado = trim((string)($b['enunciado'] ?? ''));
    $notaMax   = (float)($b['nota_maxima'] ?? 10);
    if ($notaMax <= 0) { $notaMax = 10; }

    // 🎲 O sorteio. 0 (ou ausente) = lista fixa, como o sistema
    // nasceu. >0 = sorteia essa quantidade do banco do módulo.
    $sorteio = max(0, (int)($b['sorteio_qtd'] ?? 0));
    $embaralhar = array_key_exists('embaralhar_alternativas', $b)
        ? (!empty($b['embaralhar_alternativas']) ? 1 : 0)
        : 1;

    // 📌 25/11/2026 — a prova do minicurso (as três regras).
    $prova = !empty($b['prova']) ? 1 : 0;
    if ($prova) {
        exercicios_conferir_prova($moduloId, $aulaId > 0 ? $aulaId : null);
    }

    $pdo = Database::conn();
    $pdo->prepare(
        'INSERT INTO exercicios
                (modulo_id, aula_id, tipo, titulo, enunciado, nota_maxima, tentativas_max, prazo,
                 sorteio_qtd, embaralhar_alternativas, prova, ativo)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    )->execute([
        $moduloId,
        $aulaId > 0 ? $aulaId : null,
        $tipo,
        mb_substr($titulo, 0, 200),
        $enunciado === '' ? null : $enunciado,
        $notaMax,
        // ⚠️ MUDOU EM 27/08/2026, por decisão da direção: o aluno
        // faz o exercício NO MÁXIMO DUAS VEZES. Até aqui era 0, que
        // neste sistema quer dizer "à vontade".
        //
        // 🔑 O número mora numa constante (EXERCICIOS_TENTATIVAS),
        // lá no topo do arquivo, e não solto aqui: se um dia a
        // direção pedir 3, é um lugar só pra mudar — e a migração
        // que arrumou os exercícios antigos aponta pra ele também.
        EXERCICIOS_TENTATIVAS,
        !empty($b['prazo']) ? (string)$b['prazo'] : null,
        $sorteio,
        $embaralhar,
        $prova,
    ]);

    Http::json(['id' => (int)$pdo->lastInsertId(), 'mensagem' => 'Exercício criado.'], 201);
}


// ------------------------------------------------------------
// GET /exercicios/{id} — abre pra editar.
//
// 🔒 ESTA rota manda o gabarito junto, e PODE — quem está do
// outro lado é o professor, que precisa ver o que marcou como
// certo. A rota do ALUNO é outra, em routes/aluno.php, e lá o
// campo "correta" não aparece de jeito nenhum.
// ------------------------------------------------------------
function exercicios_obter(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $ex      = exercicios_do_admin($id, $unidade['id']);   // 🔒 porteiro

    Http::json([
        'id'          => (int)$ex['id'],
        'tipo'        => $ex['tipo'],
        'titulo'      => $ex['titulo'],
        'enunciado'   => $ex['enunciado'],
        'nota_maxima' => (float)$ex['nota_maxima'],
        'prazo'       => $ex['prazo'],
        'ativo'       => (bool)$ex['ativo'],
        'modulo'      => ['id' => (int)$ex['modulo_id'], 'titulo' => $ex['modulo_titulo']],
        'aula_id'     => $ex['aula_id'] !== null ? (int)$ex['aula_id'] : null,
        'questoes'    => exercicios_questoes_com_gabarito((int)$ex['id']),

        // O sorteio. 0 = lista fixa; >0 = sorteia essa quantidade
        // do banco do módulo. "total_no_banco" é o que a tela usa
        // pra avisar "você pediu 10 e o banco só tem 4".
        'sorteio_qtd'             => (int)$ex['sorteio_qtd'],
        'embaralhar_alternativas' => (bool)$ex['embaralhar_alternativas'],
        'prova'                   => (bool)$ex['prova'],   // 📌 25/11/2026
        // Quantas perguntas ESTE exercício alcança: preso a uma
        // aula, só o banco daquela aula; solto, o módulo inteiro.
        'total_no_banco'          => Banco::tamanho(
            (int)$ex['modulo_id'],
            $ex['aula_id'] !== null ? (int)$ex['aula_id'] : null
        ),
        // E o do módulo inteiro, pra tela poder dizer "a aula está
        // vazia, mas o módulo tem 20 — falta dizer de qual aula
        // são". Sem isso o professor acha que perdeu tudo.
        'total_no_banco_modulo'   => Banco::tamanho((int)$ex['modulo_id']),
    ]);
}


// Monta as perguntas COM a resposta certa marcada (visão do professor).
function exercicios_questoes_com_gabarito(int $exercicioId): array
{
    $pdo = Database::conn();

    $stmt = $pdo->prepare(
        'SELECT id, ordem, enunciado, tipo, peso
           FROM questoes WHERE exercicio_id = ? AND ativo = 1 ORDER BY ordem, id'
    );
    $stmt->execute([$exercicioId]);
    $questoes = $stmt->fetchAll();

    if (!$questoes) {
        return [];
    }

    $ids  = array_column($questoes, 'id');
    $vaga = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare(
        "SELECT id, questao_id, ordem, texto, correta
           FROM alternativas WHERE questao_id IN ({$vaga}) ORDER BY ordem, id"
    );
    $stmt->execute($ids);

    $porQuestao = [];
    foreach ($stmt->fetchAll() as $a) {
        $porQuestao[(int)$a['questao_id']][] = [
            'id'      => (int)$a['id'],
            'texto'   => $a['texto'],
            'correta' => (bool)$a['correta'],   // 🔒 só aqui, visão do professor
        ];
    }

    return array_map(fn(array $q) => [
        'id'           => (int)$q['id'],
        'enunciado'    => $q['enunciado'],
        'peso'         => (float)$q['peso'],
        'alternativas' => $porQuestao[(int)$q['id']] ?? [],
    ], $questoes);
}


// ------------------------------------------------------------
// PUT /exercicios/{id} — muda o cabeçalho.
// ------------------------------------------------------------
function exercicios_atualizar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $ex      = exercicios_do_admin($id, $unidade['id']);   // 🔒 porteiro

    $campos = []; $valores = [];

    if (array_key_exists('titulo', $b)) {
        $t = trim((string)$b['titulo']);
        if ($t === '') { Http::error('O exercício precisa de um título.', 400); }
        $campos[] = 'titulo = ?'; $valores[] = mb_substr($t, 0, 200);
    }
    if (array_key_exists('enunciado', $b)) {
        $e = trim((string)$b['enunciado']);
        $campos[] = 'enunciado = ?'; $valores[] = $e === '' ? null : $e;
    }
    if (array_key_exists('nota_maxima', $b)) {
        $n = (float)$b['nota_maxima'];
        $campos[] = 'nota_maxima = ?'; $valores[] = $n > 0 ? $n : 10;
    }
    if (array_key_exists('prazo', $b)) {
        $campos[] = 'prazo = ?'; $valores[] = !empty($b['prazo']) ? (string)$b['prazo'] : null;
    }
    // Mudar o quiz de lugar: preso a uma aula ("responda depois de
    // assistir esta") ou solto no módulo ("revisão"). Manda 0 ou
    // null pra soltar.
    //
    // 🔒 A aula precisa ser DO MESMO MÓDULO — a mesma conferência
    // que a criação faz. Sem ela, o quiz do Módulo 1 poderia ser
    // pendurado numa aula do Módulo 4 e apareceria pro aluno antes
    // da hora, furando a trava de módulo.
    if (array_key_exists('aula_id', $b)) {
        $novaAula = (int)$b['aula_id'];
        if ($novaAula > 0) {
            $aula = Conteudo::aula($novaAula, $unidade['id']);   // 🔒 porteiro
            if ((int)$aula['modulo_id'] !== (int)$ex['modulo_id']) {
                Http::error('Essa aula não é deste módulo.', 400);
            }
        }
        $campos[] = 'aula_id = ?'; $valores[] = $novaAula > 0 ? $novaAula : null;
    }
    if (array_key_exists('ativo', $b)) {
        $campos[] = 'ativo = ?'; $valores[] = !empty($b['ativo']) ? 1 : 0;
    }

    // 🎲 Ligar/desligar o sorteio, ou mudar quantas perguntas caem.
    //
    // NÃO barramos "pediu 10 e o banco só tem 4": o professor pode
    // muito bem configurar o exercício ANTES de terminar de digitar
    // as perguntas. O sorteio simplesmente entrega o que houver
    // (o LIMIT do SQL não inventa pergunta), e a tela avisa. Barrar
    // aqui obrigaria ele a fazer na ordem que O SISTEMA quer.
    if (array_key_exists('sorteio_qtd', $b)) {
        $campos[] = 'sorteio_qtd = ?'; $valores[] = max(0, (int)$b['sorteio_qtd']);
    }
    if (array_key_exists('embaralhar_alternativas', $b)) {
        $campos[] = 'embaralhar_alternativas = ?';
        $valores[] = !empty($b['embaralhar_alternativas']) ? 1 : 0;
    }

    // 📌 25/11/2026 — marcar/desmarcar como prova do minicurso. A
    // conferência usa a aula que VAI valer depois deste pedido (a
    // nova, se veio; senão a de hoje).
    $vaiSerProva = array_key_exists('prova', $b) ? !empty($b['prova']) : (bool)$ex['prova'];
    if ($vaiSerProva) {
        $aulaQueVale = array_key_exists('aula_id', $b)
            ? ((int)$b['aula_id'] > 0 ? (int)$b['aula_id'] : null)
            : ($ex['aula_id'] !== null ? (int)$ex['aula_id'] : null);
        exercicios_conferir_prova((int)$ex['modulo_id'], $aulaQueVale, (int)$ex['id']);
    }
    if (array_key_exists('prova', $b)) {
        $campos[] = 'prova = ?'; $valores[] = $vaiSerProva ? 1 : 0;
    }

    if (!$campos) { Http::error('Nada para alterar.', 400); }

    $valores[] = (int)$ex['id'];
    Database::conn()
        ->prepare('UPDATE exercicios SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($valores);

    Http::json(['mensagem' => 'Exercício atualizado.']);
}


// ------------------------------------------------------------
// PUT /exercicios/{id}/questoes — SALVA AS PERGUNTAS DE UMA VEZ.
//
// A tela do professor é uma só: ele digita as perguntas, arruma,
// apaga uma, e clica em "salvar". Então esta rota recebe a lista
// INTEIRA e acerta o banco pra ficar igual à tela:
//   • pergunta que veio COM id  → atualiza aquela;
//   • pergunta que veio SEM id  → é nova, cria;
//   • pergunta que sumiu da lista → apaga.
//
// ⚠️ Atualizar em vez de apagar-e-recriar tudo NÃO é frescura:
// as respostas dos alunos apontam pra questão e pra alternativa.
// Se a gente apagasse tudo e recriasse a cada "salvar", o
// professor corrigir uma vírgula num enunciado apagaria o
// histórico da turma inteira.
//
// Corpo esperado:
// { "questoes": [
//     { "id": 12, "enunciado": "...", "peso": 1,
//       "alternativas": [ {"id": 33, "texto": "...", "correta": true }, ... ] }
// ]}
// ------------------------------------------------------------
function exercicios_salvar_questoes(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $ex      = exercicios_do_admin($id, $unidade['id']);   // 🔒 porteiro

    $questoes = $b['questoes'] ?? null;
    if (!is_array($questoes)) {
        Http::error('Envie a lista de questões.', 400);
    }

    $pdo = Database::conn();

    // Alguém já respondeu este quiz? Então mexer nas perguntas
    // pode apagar histórico — pede confirmação antes.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tentativas WHERE exercicio_id = ? AND enviada_em IS NOT NULL'
    );
    $stmt->execute([$ex['id']]);
    $tentativas = (int)$stmt->fetchColumn();

    if ($tentativas > 0 && empty($b['confirmar'])) {
        Http::error(
            "Este quiz já foi respondido {$tentativas} vez(es). Mudar as perguntas pode "
            . 'apagar as respostas antigas. Confirme para continuar.',
            409
        );
    }

    // --- Conferência ANTES de gravar qualquer coisa ---
    // (As regras moram no lib/Banco.php porque o banco de questões
    // do módulo salva com as MESMAS regras. Duas cópias delas
    // viveriam divergindo.)
    Banco::validarLista($questoes);

    $total = Banco::sincronizar($questoes, 'exercicio_id', (int)$ex['id'], false);

    Http::json([
        'mensagem'       => 'Perguntas salvas.',
        'total_questoes' => $total,
    ]);
}


// ------------------------------------------------------------
// DELETE /exercicios/{id}
// ------------------------------------------------------------
function exercicios_excluir(int $id): void
{
    // 🔒 SÓ O SUPER-ADMIN APAGA (decisão da direção, 27/08/2026).
    // Apagar exercício leva junto as TENTATIVAS — ou seja, as notas
    // que os alunos já tiraram nele. É o argumento que colocou o
    // exercício na mesma trava da aula e do módulo.
    $payload = Auth::requireSuper();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $ex      = exercicios_do_admin($id, $unidade['id']);   // 🔒 porteiro

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tentativas WHERE exercicio_id = ? AND enviada_em IS NOT NULL'
    );
    $stmt->execute([$ex['id']]);
    $respostas = (int)$stmt->fetchColumn();

    if ($respostas > 0 && empty($b['confirmar'])) {
        Http::error(
            "Este quiz já foi respondido {$respostas} vez(es). Apagar leva junto todas as "
            . 'notas. Se a ideia é só tirar do ar, desative em vez de apagar. Confirme para apagar.',
            409
        );
    }

    $pdo->prepare('DELETE FROM exercicios WHERE id = ?')->execute([$ex['id']]);

    Http::json(['mensagem' => 'Exercício apagado.', 'notas_apagadas' => $respostas]);
}


// ------------------------------------------------------------
// GET /exercicios/{id}/notas — COMO A TURMA FOI.
//
// A lista de quem respondeu, com a MELHOR nota de cada um (o
// aluno pode refazer, então a que vale é a melhor — é assim que a
// escola lê mesmo).
//
// 📌 01/09/2026c — SAIU DAQUI O "ONDE A TURMA ERROU" (o ranking de
// acerto por pergunta). Foi pedido dela, e a retirada é dos DOIS
// lados: a tela deixou de mostrar E o servidor deixou de calcular.
// Só tirar da tela manteria de pé a consulta mais cara desta rota
// — ela varria `questoes`, `respostas`, `tentativas` e
// `alternativas` de uma vez, a cada abertura — para jogar o
// resultado fora.
//
// 🔑 NADA FOI APAGADO DO BANCO. As respostas, as tentativas e as
// perguntas continuam todas lá; o que saiu foi só o cálculo e o
// quadro. Se um dia ela pedir de volta, é reescrever a consulta —
// o histórico da turma não se perdeu.
// ------------------------------------------------------------
function exercicios_notas(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $ex      = exercicios_do_admin($id, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    // --- 1. Um aluno por linha, com a melhor nota ---
    $stmt = $pdo->prepare(
        'SELECT matricula,
                MAX(aluno_nome)   AS aluno_nome,
                MAX(nota)         AS melhor_nota,
                COUNT(*)          AS tentativas,
                MAX(enviada_em)   AS ultima_vez
           FROM tentativas
          WHERE exercicio_id = ? AND unidade_id = ? AND enviada_em IS NOT NULL
          GROUP BY matricula
          ORDER BY melhor_nota DESC, aluno_nome'
    );
    $stmt->execute([$ex['id'], $unidade['id']]);
    $alunos = array_map(fn(array $a) => [
        'matricula'   => $a['matricula'],
        'nome'        => $a['aluno_nome'],
        'melhor_nota' => $a['melhor_nota'] !== null ? (float)$a['melhor_nota'] : null,
        'tentativas'  => (int)$a['tentativas'],
        'ultima_vez'  => $a['ultima_vez'],
    ], $stmt->fetchAll());

    Http::json([
        'exercicio' => [
            'id'          => (int)$ex['id'],
            'titulo'      => $ex['titulo'],
            'nota_maxima' => (float)$ex['nota_maxima'],
            'sorteado'    => (int)$ex['sorteio_qtd'] > 0,
            'sorteio_qtd' => (int)$ex['sorteio_qtd'],
        ],
        'alunos'   => $alunos,
        // 📌 01/09/2026c — `questoes` saiu daqui junto com o "onde a
        // turma errou". A chave some da resposta de propósito, em vez
        // de virar uma lista vazia: lista vazia diria "nenhum aluno
        // errou nada", que é uma mentira diferente de "isto não é
        // mais calculado".
    ]);
}
