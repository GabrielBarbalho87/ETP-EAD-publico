<?php
// ============================================================
// aulas.php — AS AULAS (o vídeo em si).
//
// Esta é a tela onde a escola cadastra a aula: título, descrição
// e o link do vídeo. É o coração do sistema.
//
// Rotas (todas só para ADMIN):
//   GET    /aulas?modulo_id=5  → lista as aulas do módulo
//   GET    /aulas/{id}         → abre uma aula pra editar
//   POST   /aulas              → cria
//   PUT    /aulas/{id}         → altera
//   DELETE /aulas/{id}         → apaga
//
// (A rota que o ALUNO usa pra ASSISTIR é outra, e entra na
//  Fase 3. Aqui é só o lado de quem cadastra.)
// ============================================================


// ------------------------------------------------------------
// Monta o "pacote" de uma aula do jeito que a tela espera.
// Fica numa função só pra lista e edição não saírem diferentes
// uma da outra com o tempo.
// ------------------------------------------------------------
// ------------------------------------------------------------
// aulas_disciplina_do_modulo — CONFERE QUE A DISCIPLINA ESCOLHIDA
// É DO MESMO MÓDULO DA AULA.
//
// 🔒 Por que isto existe: o id da disciplina chega do navegador.
// Sem esta conferência, alguém poderia mandar a aula de
// Administração para uma disciplina de Enfermagem — e o cadeado,
// que é por disciplina, passaria a valer com base numa matéria de
// outro curso. O porteiro (Conteudo::disciplina) já garante que a
// disciplina é da unidade certa; aqui a gente fecha a última
// brecha, que é o módulo.
//
// Devolve o id validado, ou null quando a aula é solta.
// ------------------------------------------------------------
function aulas_disciplina_do_modulo($valorCru, int $moduloId, int $unidadeId): ?int
{
    // null / "" / 0 = "sem disciplina", e isso é um valor válido:
    // é assim que se tira uma aula de dentro da disciplina.
    if ($valorCru === null || $valorCru === '' || (int)$valorCru <= 0) {
        return null;
    }

    $disciplina = Conteudo::disciplina((int)$valorCru, $unidadeId);   // 🔒 porteiro

    if ((int)$disciplina['modulo_id'] !== $moduloId) {
        Http::error('Essa disciplina é de outro módulo.', 400);
    }

    return (int)$disciplina['id'];
}


function aulas_formatar(array $a): array
{
    return [
        'id'             => (int)$a['id'],
        'modulo_id'      => (int)$a['modulo_id'],
        // 🔑 VAZIO É NORMAL, não é erro: é a "aula solta no módulo",
        // que é como TODO o conteúdo cadastrado antes de 29/08/2026
        // está — e como ele vai continuar até alguém organizar.
        'disciplina_id'  => isset($a['disciplina_id']) && $a['disciplina_id'] !== null
            ? (int)$a['disciplina_id'] : null,
        'titulo'         => $a['titulo'],
        'descricao'      => $a['descricao'],
        'ordem'          => (int)$a['ordem'],
        'video_provedor' => $a['video_provedor'],
        'video_id'       => $a['video_id'],
        'duracao_seg'    => $a['duracao_seg'] !== null ? (int)$a['duracao_seg'] : null,
        'material_nome'  => $a['material_nome'],
        'ativo'          => (bool)$a['ativo'],
    ];
}


// ------------------------------------------------------------
// GET /aulas?modulo_id=5
// ------------------------------------------------------------
function aulas_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $moduloId = (int)($_GET['modulo_id'] ?? 0);
    if ($moduloId <= 0) {
        Http::error('Informe o módulo.', 400);
    }

    $modulo = Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $stmt = Database::conn()->prepare(
        'SELECT * FROM aulas WHERE modulo_id = ? ORDER BY ordem, id'
    );
    $stmt->execute([$moduloId]);

    Http::json([
        'modulo' => [
            'id'     => (int)$modulo['id'],
            'titulo' => $modulo['titulo'],
            'curso'  => $modulo['curso_nome'],
            // O id do curso vai junto pra tela saber voltar pra
            // lista de módulos daquele curso sem ter que perguntar
            // ao servidor de novo.
            'curso_id' => (int)$modulo['curso_id'],
            // 📌 25/11/2026 — a tela do exercício só oferece "é a
            // prova do minicurso" quando o módulo É minicurso.
            'minicurso' => !empty($modulo['minicurso']),
        ],
        'aulas'  => array_map('aulas_formatar', $stmt->fetchAll()),
    ]);
}


// ------------------------------------------------------------
// GET /aulas/{id} — abre uma aula só (tela de editar).
// ------------------------------------------------------------
function aulas_obter(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $aula    = Conteudo::aula($id, $unidade['id']);          // 🔒 porteiro

    Http::json(aulas_formatar($aula));
}


// ------------------------------------------------------------
// POST /aulas — cadastra a aula.
// ------------------------------------------------------------
function aulas_criar(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    // A unidade pode vir pela URL, pelo cabeçalho X-Unidade ou aqui
    // no corpo (ver o comentário em modulos_criar).
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $moduloId = (int)($b['modulo_id'] ?? 0);
    if ($moduloId <= 0) {
        Http::error('Informe o módulo da aula.', 400);
    }
    Conteudo::modulo($moduloId, $unidade['id']);             // 🔒 porteiro

    $titulo = trim((string)($b['titulo'] ?? ''));
    if ($titulo === '') {
        Http::error('A aula precisa de um título.', 400);
    }

    // O provedor só pode ser um dos quatro que o banco aceita.
    // Se chegar qualquer outra palavra, cai no youtube (o de hoje)
    // em vez de estourar um erro do MySQL na cara do usuário.
    $provedor = (string)($b['video_provedor'] ?? 'youtube');
    if (!in_array($provedor, ['youtube', 'vimeo', 'panda', 'bunny'], true)) {
        $provedor = 'youtube';
    }

    // Aceita o link colado e tira o ID de dentro (ver Conteudo.php).
    $videoId = Conteudo::videoId($provedor, (string)($b['video'] ?? $b['video_id'] ?? ''));

    $descricao = trim((string)($b['descricao'] ?? ''));
    $descricao = $descricao === '' ? null : $descricao;

    $duracao = isset($b['duracao_seg']) ? max(0, (int)$b['duracao_seg']) : null;

    // Em qual disciplina ela entra (ou nenhuma).
    $disciplinaId = aulas_disciplina_do_modulo(
        $b['disciplina_id'] ?? null,
        $moduloId,
        $unidade['id']
    );

    // A posição é contada DENTRO da disciplina quando ela tem uma, e
    // dentro do módulo quando é solta. Assim duas disciplinas podem
    // ter aulas 1, 2 e 3 cada uma sem uma atrapalhar a outra — quem
    // desempata na tela é a ordem da própria disciplina.
    $ordem = $disciplinaId !== null
        ? Conteudo::proximaOrdem('aulas', 'disciplina_id', $disciplinaId)
        : Conteudo::proximaOrdem('aulas', 'modulo_id', $moduloId);

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'INSERT INTO aulas
                (modulo_id, disciplina_id, titulo, descricao, ordem,
                 video_provedor, video_id, duracao_seg, ativo, criado_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $stmt->execute([
        $moduloId,
        $disciplinaId,
        mb_substr($titulo, 0, 200),
        $descricao,
        $ordem,
        $provedor,
        $videoId,
        $duracao,
        (int)($payload['adminId'] ?? 0) ?: null,
    ]);

    Http::json([
        'id'       => (int)$pdo->lastInsertId(),
        'video_id' => $videoId,   // a tela mostra pra pessoa conferir
        'mensagem' => 'Aula cadastrada.',
    ], 201);
}


// ------------------------------------------------------------
// PUT /aulas/{id} — altera a aula.
// Igual ao módulo: só mexe no que foi enviado.
// ------------------------------------------------------------
function aulas_atualizar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $aula    = Conteudo::aula($id, $unidade['id']);          // 🔒 porteiro

    $campos  = [];
    $valores = [];

    if (array_key_exists('titulo', $b)) {
        $titulo = trim((string)$b['titulo']);
        if ($titulo === '') {
            Http::error('A aula precisa de um título.', 400);
        }
        $campos[]  = 'titulo = ?';
        $valores[] = mb_substr($titulo, 0, 200);
    }

    if (array_key_exists('descricao', $b)) {
        $descricao = trim((string)$b['descricao']);
        $campos[]  = 'descricao = ?';
        $valores[] = $descricao === '' ? null : $descricao;
    }

    // O provedor e o vídeo andam juntos: se a pessoa trocou o link,
    // o ID novo tem que ser lido com o provedor CERTO. Por isso o
    // provedor é decidido antes, mesmo que só o link tenha mudado.
    $provedorAtual = $aula['video_provedor'];
    if (array_key_exists('video_provedor', $b)) {
        $p = (string)$b['video_provedor'];
        if (in_array($p, ['youtube', 'vimeo', 'panda', 'bunny'], true)) {
            $provedorAtual = $p;
            $campos[]  = 'video_provedor = ?';
            $valores[] = $p;
        }
    }

    $videoAtual = (string)$aula['video_id'];
    if (array_key_exists('video', $b) || array_key_exists('video_id', $b)) {
        $videoAtual = Conteudo::videoId(
            $provedorAtual,
            (string)($b['video'] ?? $b['video_id'] ?? '')
        );
        $campos[]  = 'video_id = ?';
        $valores[] = $videoAtual;
    }

    // Trocou o vídeo de verdade? Provedor conta junto: o mesmo
    // código em outro provedor é outro vídeo.
    $trocouVideo = $videoAtual !== (string)$aula['video_id']
        || $provedorAtual !== $aula['video_provedor'];

    // ------------------------------------------------------------
    // A DURAÇÃO — e a armadilha que custou caro em 01/09/2026.
    //
    // 🐛 O QUE ACONTECEU: a escola cadastrou a aula com o vídeo
    // errado, de 22 min. O sistema aprendeu "1320 segundos". Depois
    // ela trocou o link pelo vídeo certo, de 14 min — e a duração
    // continuou 22 min, porque a duração só muda quando alguém
    // manda uma nova, e o player só aprende sozinho quando ela está
    // VAZIA. Resultado: o aluno perseguia 70% de 22 minutos numa
    // aula de 14, e ela nunca concluía.
    //
    // 🔑 A REGRA AGORA: trocar o vídeo APAGA a duração do vídeo
    // antigo — ela não descreve mais nada. Só sobrevive uma duração
    // DIFERENTE da que estava guardada, porque essa alguém digitou
    // de propósito. Reenviar o mesmo número é o que a tela faz
    // sozinha (o campo de minutos vem preenchido com o que está no
    // banco), e foi exatamente isso que escondeu o problema.
    // ------------------------------------------------------------
    $duracaoAntiga = $aula['duracao_seg'] !== null ? (int)$aula['duracao_seg'] : null;
    $duracaoFinal  = array_key_exists('duracao_seg', $b)
        ? ($b['duracao_seg'] === null ? null : max(0, (int)$b['duracao_seg']))
        : $duracaoAntiga;

    if ($trocouVideo && $duracaoFinal === $duracaoAntiga) {
        $duracaoFinal = null;   // o player mede de novo, no vídeo novo
    }

    if (array_key_exists('duracao_seg', $b) || $duracaoFinal !== $duracaoAntiga) {
        $campos[]  = 'duracao_seg = ?';
        $valores[] = $duracaoFinal;
    }

    if (array_key_exists('ordem', $b)) {
        $campos[]  = 'ordem = ?';
        $valores[] = max(1, (int)$b['ordem']);
    }

    // Mudar a aula de disciplina (ou tirar dela, mandando vazio).
    //
    // ⚠️ Quando a aula MUDA de disciplina e a tela não disse a
    // posição nova, ela vai pro FIM da disciplina de destino. Sem
    // isso ela levaria junto a posição antiga e cairia empatada com
    // outra aula — e empate de posição vira ordem imprevisível na
    // tela do aluno, que é justamente onde a ordem importa.
    if (array_key_exists('disciplina_id', $b)) {
        $novaDisciplina = aulas_disciplina_do_modulo(
            $b['disciplina_id'],
            (int)$aula['modulo_id'],
            $unidade['id']
        );

        $campos[]  = 'disciplina_id = ?';
        $valores[] = $novaDisciplina;

        $mudou = $novaDisciplina !== (
            $aula['disciplina_id'] !== null ? (int)$aula['disciplina_id'] : null
        );

        if ($mudou && !array_key_exists('ordem', $b)) {
            $campos[]  = 'ordem = ?';
            $valores[] = $novaDisciplina !== null
                ? Conteudo::proximaOrdem('aulas', 'disciplina_id', $novaDisciplina)
                : Conteudo::proximaOrdem('aulas', 'modulo_id', (int)$aula['modulo_id']);
        }
    }

    if (array_key_exists('ativo', $b)) {
        $campos[]  = 'ativo = ?';
        $valores[] = !empty($b['ativo']) ? 1 : 0;
    }

    if (!$campos) {
        Http::error('Nada para alterar.', 400);
    }

    $valores[] = (int)$aula['id'];
    Database::conn()
        ->prepare('UPDATE aulas SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($valores);

    // A duração mudou, então o alvo dos 70% mudou junto: quem já
    // tinha assistido o bastante passa a constar como concluído
    // AGORA, sem depender de voltar à aula e assistir mais um
    // pedaço. Ver Trilha::recalcularConclusoes — ela só marca,
    // nunca tira conclusão de ninguém.
    $concluidosAgora = 0;
    if ($duracaoFinal !== $duracaoAntiga) {
        $concluidosAgora = Trilha::recalcularConclusoes((int)$aula['id'], $duracaoFinal);
    }

    Http::json([
        'mensagem'        => 'Aula atualizada.',
        'duracao_seg'     => $duracaoFinal,
        // A tela avisa que a duração vai ser medida de novo — assim
        // ninguém estranha o campo de minutos ter ficado vazio.
        'duracao_medir'   => $duracaoFinal === null,
        'concluidos_agora' => $concluidosAgora,
    ]);
}


// ------------------------------------------------------------
// DELETE /aulas/{id} — apaga a aula.
//
// ⚠️ Junto com a aula vai embora o PROGRESSO dos alunos nela
// (quem já assistiu) e os exercícios ligados a ela — é o
// ON DELETE CASCADE do schema, e não tem lixeira.
//
// Por isso, se algum aluno já assistiu, esta função exige uma
// confirmação explícita da tela. Desativar costuma ser melhor
// que apagar: some do app do aluno e o histórico continua lá.
// ------------------------------------------------------------
function aulas_excluir(int $id): void
{
    // 🔒 SÓ O SUPER-ADMIN APAGA (decisão da direção, 27/08/2026).
    // A coordenação continua criando e editando aula normalmente —
    // só não apaga. Apagar leva junto o progresso de quem já
    // assistiu, e isso não tem desfazer.
    //
    // ⚠️ A tela também esconde o botão de quem não é super, mas
    // esconder botão NÃO é segurança: quem souber o endereço chama
    // direto. Quem manda de verdade é esta linha.
    $payload = Auth::requireSuper();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $aula    = Conteudo::aula($id, $unidade['id']);          // 🔒 porteiro

    $pdo = Database::conn();

    $conta = $pdo->prepare('SELECT COUNT(*) FROM aula_progresso WHERE aula_id = ?');
    $conta->execute([$aula['id']]);
    $alunos = (int)$conta->fetchColumn();

    if ($alunos > 0 && empty($b['confirmar'])) {
        Http::error(
            "{$alunos} aluno(s) já assistiram esta aula. Apagar apaga também esse "
            . 'histórico. Se a ideia é só tirar do ar, desative a aula em vez de apagar. '
            . 'Confirme para apagar mesmo assim.',
            409
        );
    }

    $pdo->prepare('DELETE FROM aulas WHERE id = ?')->execute([$aula['id']]);

    Http::json([
        'mensagem'            => 'Aula apagada.',
        'progressos_apagados' => $alunos,
    ]);
}
