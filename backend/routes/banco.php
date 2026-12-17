<?php
// ============================================================
// banco.php — O BANCO DE QUESTÕES DO MÓDULO (lado do professor).
//
//   GET  /modulos/{id}/banco           → as perguntas (com gabarito)
//   PUT  /modulos/{id}/banco           → salva a lista inteira
//   POST /modulos/{id}/banco/importar  → LÊ um arquivo do Word e
//                                        PROPÕE as perguntas dele
//
// O QUE É O BANCO
// ---------------
// Um monte de perguntas que pertence ao MÓDULO, não a um quiz.
// Os exercícios daquele módulo configurados com "sortear N
// perguntas" puxam daqui. Assim o aluno que refaz o exercício
// pega perguntas diferentes em vez de decorar as mesmas.
//
// 🔒 ESTAS ROTAS MANDAM O GABARITO, E PODEM — quem está do outro
// lado é o professor. A rota do ALUNO é outra (routes/aluno.php)
// e lá a coluna "correta" não é nem consultada.
//
// 🔒 O PORTEIRO É O Conteudo::modulo() — ele sobe a corrente
// módulo → curso → unidade e confere se termina na unidade de
// quem pediu. Sem ele, o admin de Candeias editaria o banco de
// Vitória só trocando o número na URL.
// ============================================================


// ------------------------------------------------------------
// GET /modulos/{id}/banco
// ------------------------------------------------------------
function banco_listar(int $moduloId): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $modulo  = Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    // Só as ativas: as aposentadas (perguntas que o professor
    // tirou mas que já tinham resposta de aluno) não voltam para
    // a tela de edição — senão ele apagaria de novo, e de novo.
    $stmt = $pdo->prepare(
        'SELECT id, ordem, enunciado, assunto, peso, aula_id
           FROM questoes
          WHERE modulo_id = ? AND ativo = 1
          ORDER BY ordem, id'
    );
    $stmt->execute([$moduloId]);
    $questoes = $stmt->fetchAll();

    $lista = [];
    if ($questoes) {
        $ids  = array_column($questoes, 'id');
        $vaga = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare(
            "SELECT id, questao_id, texto, correta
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

        $lista = array_map(fn(array $q) => [
            'id'           => (int)$q['id'],
            'enunciado'    => $q['enunciado'],
            'assunto'      => $q['assunto'],
            'peso'         => (float)$q['peso'],
            // null = "geral do módulo": não é de aula nenhuma, só
            // cai na revisão. A tela agrupa por este campo.
            'aula_id'      => $q['aula_id'] !== null ? (int)$q['aula_id'] : null,
            'alternativas' => $porQuestao[(int)$q['id']] ?? [],
        ], $questoes);
    }

    // As aulas do módulo, com quantas perguntas cada uma já tem.
    // É a visão que a professora pediu: dá pra ver de relance que
    // a aula 4 está vazia — o que se perde quando cada aula tem
    // sua própria tela isolada.
    $stmt = $pdo->prepare(
        'SELECT a.id, a.ordem, a.titulo,
                (SELECT COUNT(*) FROM questoes q
                  WHERE q.aula_id = a.id AND q.ativo = 1) AS total_questoes
           FROM aulas a
          WHERE a.modulo_id = ? AND a.ativo = 1
          ORDER BY a.ordem, a.id'
    );
    $stmt->execute([$moduloId]);
    $aulas = array_map(fn(array $a) => [
        'id'             => (int)$a['id'],
        'ordem'          => (int)$a['ordem'],
        'titulo'         => $a['titulo'],
        'total_questoes' => (int)$a['total_questoes'],
    ], $stmt->fetchAll());

    // TODOS os exercícios do módulo, sorteando ou não.
    //
    // ⚠️ POR QUE TODOS, E NÃO SÓ OS QUE SORTEIAM:
    // cadastrar perguntas aqui NÃO faz nada aparecer pro aluno —
    // quem entrega pergunta pra ele é o exercício. Quem só
    // cadastra o banco e vai conferir como aluno não vê nada
    // mudar e conclui que o sistema está quebrado (aconteceu de
    // verdade em 19/08/2026). Mandando a lista inteira, a tela
    // consegue mostrar "estes exercícios existem e NENHUM está
    // usando o banco — quer ligar?" com um botão do lado.
    $stmt = $pdo->prepare(
        'SELECT e.id, e.titulo, e.sorteio_qtd, e.aula_id,
                (SELECT COUNT(*) FROM questoes q
                  WHERE q.exercicio_id = e.id AND q.ativo = 1) AS total_questoes
           FROM exercicios e
          WHERE e.modulo_id = ? AND e.ativo = 1
          ORDER BY e.id'
    );
    $stmt->execute([$moduloId]);
    $exercicios = array_map(function (array $e) use ($moduloId) {
        $aulaId = $e['aula_id'] !== null ? (int)$e['aula_id'] : null;
        return [
            'id'             => (int)$e['id'],
            'titulo'         => $e['titulo'],
            'sorteio_qtd'    => (int)$e['sorteio_qtd'],
            'total_questoes' => (int)$e['total_questoes'],
            'aula_id'        => $aulaId,
            // 🔑 O NÚMERO QUE IMPORTA: quantas perguntas ESTE
            // exercício alcança de verdade. Um exercício preso à
            // aula 2 só enxerga o banco da aula 2 — mostrar o
            // total do módulo aqui esconderia justamente o
            // problema que a tela existe pra denunciar.
            'banco_dele'     => Banco::tamanho($moduloId, $aulaId),
        ];
    }, $stmt->fetchAll());

    $usam = array_values(array_filter($exercicios, fn(array $e) => $e['sorteio_qtd'] > 0));

    Http::json([
        'modulo' => [
            'id'     => (int)$modulo['id'],
            'numero' => (int)($modulo['numero'] ?? 0),
            'titulo' => $modulo['titulo'],
            'curso_id' => (int)$modulo['curso_id'],
        ],
        'questoes'  => $lista,
        'aulas'     => $aulas,
        // "prontas" pode ser menor que o total se alguma ficou
        // pela metade direto no phpMyAdmin — o sorteio ignora essas.
        'prontas'   => Banco::tamanho($moduloId),
        'exercicios_que_sorteiam' => $usam,
        'exercicios_do_modulo'    => $exercicios,
    ]);
}


// ------------------------------------------------------------
// PUT /modulos/{id}/banco — SALVA A LISTA INTEIRA.
//
// Mesma ideia da tela de montar quiz: o professor digita, arruma,
// apaga uma, e clica em salvar. A rota recebe a lista inteira e
// acerta o banco para ficar igual à tela.
//
// ⚠️ A DIFERENÇA IMPORTANTE PARA O QUIZ DE LISTA FIXA:
// aqui, pergunta que sumiu da lista mas JÁ FOI RESPONDIDA por
// algum aluno é APOSENTADA (para de ser sorteada), não apagada.
// No banco isso é essencial: a mesma pergunta é reusada por
// turmas inteiras, e apagar levaria junto — por CASCADE — as
// respostas de todo mundo que já a respondeu. As notas deles
// mudariam sozinhas, depois de eles já terem visto.
// Quem faz isso é o Banco::sincronizar(..., preservarHistorico: true).
//
// Corpo esperado:
// { "questoes": [
//     { "id": 12, "enunciado": "...", "assunto": "Sinais vitais", "peso": 1,
//       "alternativas": [ {"id": 33, "texto": "...", "correta": true }, ... ] }
// ]}
// ------------------------------------------------------------
function banco_salvar(int $moduloId): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $questoes = $b['questoes'] ?? null;
    if (!is_array($questoes)) {
        Http::error('Envie a lista de questões.', 400);
    }

    // Mesmas regras do quiz: enunciado, 2+ alternativas, e
    // exatamente uma marcada como certa.
    Banco::validarLista($questoes);

    // 🔒 As aulas que a pergunta PODE apontar: só as deste módulo.
    // Sem esta lista, alguém trocaria o número no corpo do pedido
    // e penduraria a pergunta numa aula de outro curso.
    $stmt = Database::conn()->prepare('SELECT id FROM aulas WHERE modulo_id = ?');
    $stmt->execute([$moduloId]);
    $aulasValidas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    $total = Banco::sincronizar($questoes, 'modulo_id', $moduloId, true, $aulasValidas);

    Http::json([
        'mensagem'       => 'Banco de questões salvo.',
        'total_questoes' => $total,
        'prontas'        => Banco::tamanho($moduloId),
    ]);
}


// ------------------------------------------------------------
// POST /modulos/{id}/banco/importar — SUBIR AS QUESTÕES DO WORD.
//
// O PEDIDO DA DIREÇÃO (21/08/2026)
// --------------------------------
// "Em vez de criar as questões dentro da plataforma, o professor
// sobe o arquivo com as questões e elas já ficam prontas pro
// aluno responder."
//
// 🔒 ESTA ROTA NÃO GRAVA NADA. Ela lê o arquivo, entende o que
// conseguir e DEVOLVE uma proposta — quem grava é o PUT aqui de
// cima, depois de o professor conferir na tela e clicar em
// "Salvar banco". Três motivos, nesta ordem:
//
//   1. Nenhum leitor de documento acerta 100%. Gravando direto,
//      pergunta lida errado entraria no banco e o primeiro a
//      descobrir seria o ALUNO, na prova.
//   2. O arquivo quase nunca diz qual alternativa é a certa de um
//      jeito que dê pra confiar de olhos fechados. A tela mostra
//      o que ficou sem resposta e cobra antes de deixar salvar.
//   3. Sem caminho de escrita aqui, o pior que um arquivo
//      malandro consegue fazer é uma prévia feia na tela.
//
// E o arquivo NÃO fica no servidor: é lido da pasta temporária e
// jogado fora. Ele não é material do curso — é só o transporte.
// ------------------------------------------------------------
function banco_importar(int $moduloId): void
{
    $payload = Auth::requireAdmin();

    // Num envio de arquivo os campos vêm em $_POST, não no JSON —
    // o corpo do pedido está ocupado carregando o arquivo.
    $unidade = Auth::adminUnidade($payload, $_POST['unidade'] ?? null);
    Conteudo::modulo($moduloId, $unidade['id']);   // 🔒 porteiro

    $arquivo = $_FILES['arquivo'] ?? null;
    if (!$arquivo) {
        Http::error('Escolha o arquivo do Word com as questões.', 400);
    }

    // --- Chegou inteiro? ---
    $erro = $arquivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
        Http::error('O arquivo é grande demais.', 413);
    }
    if ($erro !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
        Http::error('Não consegui receber o arquivo. Tente enviar de novo.', 400);
    }

    // --- Cabe no limite? ---
    // Arquivo de questões é texto: 5 MB já é muito. O limite baixo
    // é de propósito — quanto menor, menos um arquivo estranho
    // consegue ocupar da memória do servidor.
    $maxBytes = 5 * 1024 * 1024;
    $tamanho  = (int)($arquivo['size'] ?? 0);
    if ($tamanho <= 0) {
        Http::error('O arquivo chegou vazio.', 400);
    }
    if ($tamanho > $maxBytes) {
        Http::error('O arquivo passa de 5 MB. Um arquivo só de questões costuma ter bem menos '
                  . 'que isso — se ele tem imagens pesadas, tire elas e mande de novo.', 413);
    }

    // --- 🔒 É MESMO UM WORD? ---
    // Não pelo nome do arquivo (qualquer um renomeia) nem pelo que
    // o navegador declarou (qualquer um mente): pelo que tem
    // dentro. Documento do Word de verdade carrega um
    // "word/document.xml" lá no meio, e é isso que a gente procura.
    if (!Zip::ehDocx($arquivo['tmp_name'])) {
        Http::error(
            'Este arquivo não é um documento do Word (.docx). Se ele for .doc antigo ou PDF, '
          . 'abra no Word e use "Salvar como" escolhendo "Documento do Word (.docx)".',
            415
        );
    }

    $linhas = LeitorDocx::linhas($arquivo['tmp_name']);
    if ($linhas === null) {
        Http::error('Consegui abrir o arquivo, mas não consegui ler o texto dele. '
                  . 'Tente abrir no Word e salvar de novo como .docx.', 422);
    }

    // --- As aulas do módulo ---
    // Servem pra duas coisas: entender as linhas "Aula 3" do
    // arquivo, e conferir que a aula escolhida na tela é mesmo
    // deste módulo. 🔒 Sem essa conferência, alguém trocaria o
    // número no pedido e penduraria as perguntas numa aula de
    // outro curso.
    $stmt = Database::conn()->prepare(
        'SELECT id, ordem, titulo FROM aulas WHERE modulo_id = ? AND ativo = 1 ORDER BY ordem, id'
    );
    $stmt->execute([$moduloId]);
    $aulas = array_map(fn(array $a) => [
        'id'     => (int)$a['id'],
        'ordem'  => (int)$a['ordem'],
        'titulo' => $a['titulo'],
    ], $stmt->fetchAll());

    $aulaPadrao = isset($_POST['aula_id']) && $_POST['aula_id'] !== ''
        ? (int)$_POST['aula_id']
        : null;

    if ($aulaPadrao !== null && !in_array($aulaPadrao, array_column($aulas, 'id'), true)) {
        Http::error('A aula escolhida não é deste módulo.', 400);
    }

    $lido = ImportadorDeQuestoes::ler($linhas, $aulas, $aulaPadrao);

    // ------------------------------------------------------------
    // 📌 02/09/2026 — A MESMA PERGUNTA NÃO ENTRA DUAS VEZES.
    //
    // Pedido dela: *"impedir do professor subir o arquivo em word
    // repetido para a mesma aula, para não dar erro"*. O erro que
    // o aluno via: o banco da aula com 40 perguntas sendo 20
    // cópias, e o sorteio entregando a mesma pergunta duas vezes
    // na mesma prova.
    //
    // 🔑 SÃO DOIS JEITOS DE DUPLICAR, e só um deles o banco
    // enxerga:
    //   1. importou, SALVOU, e importou de novo → está no banco;
    //   2. importou DUAS VEZES seguidas sem salvar → não está em
    //      lugar nenhum ainda, só na tela do professor.
    //
    // Por isso a tela manda junto (`ja_na_tela`) os enunciados que
    // ela já está mostrando. A comparação inteira acontece AQUI,
    // com uma regra só — se a tela comparasse por conta dela, as
    // duas normalizações divergiriam com o tempo e a mesma
    // pergunta seria "repetida" de um lado e "nova" do outro.
    //
    // ⚠️ A pergunta repetida é DESCARTADA, não devolvida marcada:
    // devolver e deixar a tela decidir criaria um segundo lugar
    // onde a regra pode ser desobedecida.
    // ------------------------------------------------------------
    // ⚠️ O MÓDULO INTEIRO, e a comparação é feita POR AULA, com a
    // aula de CADA pergunta — não com a aula escolhida no seletor.
    // O arquivo do Word manda perguntas pra aulas diferentes
    // (basta uma linha "Aula 2" no meio dele).
    $jaTem = Banco::jaExistem($moduloId);

    // O que já está na tela do professor, ainda sem salvar. Vem
    // com a aula de cada uma, pelo mesmo motivo.
    foreach (json_decode((string)($_POST['ja_na_tela'] ?? '[]'), true) ?: [] as $item) {
        if (!is_array($item)) { continue; }
        $aula  = isset($item['aula_id']) && $item['aula_id'] !== null && $item['aula_id'] !== ''
            ? (int)$item['aula_id'] : null;
        $chave = Banco::chaveNaAula($aula, (string)($item['enunciado'] ?? ''));
        if ($chave !== '') {
            $jaTem[$chave] = true;
        }
    }

    $novas     = [];
    $repetidas = [];

    foreach ($lido['questoes'] as $q) {
        $aula  = isset($q['aula_id']) && $q['aula_id'] !== null ? (int)$q['aula_id'] : null;
        $chave = Banco::chaveNaAula($aula, (string)($q['enunciado'] ?? ''));

        // Enunciado vazio não é repetição — é arquivo com problema,
        // e quem reclama disso são os avisos do importador.
        if ($chave !== '' && isset($jaTem[$chave])) {
            $repetidas[] = $q['enunciado'];
            continue;
        }

        // 🪤 Marca já: duas perguntas IGUAIS DENTRO DO MESMO
        // ARQUIVO também são repetição. Sem esta linha, um Word
        // com a pergunta colada duas vezes passaria inteiro.
        if ($chave !== '') {
            $jaTem[$chave] = true;
        }
        $novas[] = $q;
    }

    Http::json([
        'questoes' => $novas,
        'avisos'   => $lido['avisos'],
        'resumo'   => $lido['resumo'],

        // Quantas foram barradas e QUAIS (as primeiras). O número
        // sozinho faria o professor procurar o que "sumiu" do
        // arquivo dele.
        'repetidas'       => count($repetidas),
        'repetidas_quais' => array_slice($repetidas, 0, 5),
        // 🔑 A tela repete isto pro professor em letras garrafais.
        // Ele acabou de ver 40 perguntas aparecerem e é natural
        // achar que já está tudo guardado — sair da tela agora
        // perderia o trabalho inteiro.
        'mensagem' => 'Li o arquivo. NADA foi salvo ainda — confira as perguntas e clique em '
                    . '"Salvar banco".',
    ]);
}
