<?php
// ============================================================
// modulos.php — OS MÓDULOS DE UM CURSO.
//
// Módulo é a "parte" do curso: Módulo 1, Módulo 2, Módulo 3.
// Dentro de cada módulo ficam as aulas.
//
// 📌 09/09/2026 — O MÓDULO PASSOU A CARREGAR O PRÓPRIO PRAZO
// (`dias_para_abrir`): em quantos dias, contados da matrícula do
// aluno, ele abre. Antes o prazo era do aluno e valia igual para
// todos os módulos. Quem usa esse número é lib/Trilha.php.
//
// Rotas (todas só para ADMIN):
//   GET    /modulos?curso_id=3   → lista os módulos daquele curso
//   POST   /modulos              → cria um módulo
//   PUT    /modulos/{id}         → muda título, descrição, ordem, prazo
//   DELETE /modulos/{id}         → apaga o módulo
//
// 🔒 Repare que TODA função aqui embaixo começa igual:
//    pede o crachá de admin, descobre a unidade, e só então
//    encosta no banco. E qualquer id que veio do navegador passa
//    pelo Conteudo (o porteiro) antes de ser usado.
// ============================================================


// ------------------------------------------------------------
// GET /modulos?curso_id=3
// ------------------------------------------------------------
function modulos_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $cursoId = (int)($_GET['curso_id'] ?? 0);
    if ($cursoId <= 0) {
        Http::error('Informe o curso.', 400);
    }

    // 🔒 O porteiro: esse curso é mesmo da unidade dele?
    $curso = Conteudo::curso($cursoId, $unidade['id']);

    $stmt = Database::conn()->prepare(
        'SELECT m.id, m.numero, m.titulo, m.descricao, m.ordem, m.ativo,
                m.dias_para_abrir, m.minicurso, m.carga_horaria,
                m.professor_id, (SELECT u.nome FROM usuarios u WHERE u.id = m.professor_id) AS professor_nome,
                (SELECT COUNT(*) FROM aulas a WHERE a.modulo_id = m.id) AS total_aulas,
                (SELECT COUNT(*) FROM disciplinas d WHERE d.modulo_id = m.id) AS total_disciplinas
           FROM modulos m
          WHERE m.curso_id = ?
          -- 📌 17/11/2026 — os minicursos vão pro FIM da lista do
          -- painel, separados dos módulos, igual à tela do aluno.
          ORDER BY m.minicurso, m.ordem, m.id'
    );
    $stmt->execute([$cursoId]);

    $linhas  = $stmt->fetchAll();
    $posicao = 0;

    Http::json([
        'curso'   => ['id' => (int)$curso['id'], 'nome' => $curso['nome']],
        // O padrão da escola, pra tela dizer o que vale no módulo
        // que ninguém preencheu sem ter uma 2ª cópia do número.
        'dias_padrao' => Trilha::DIAS_POR_MODULO,
        'modulos' => array_map(function (array $m) use (&$posicao) {
            // Minicurso não conta posição — a mesma conta da Trilha.
            $ehMinicurso = !empty($m['minicurso']);
            if (!$ehMinicurso) {
                $posicao++;
            }

            return [
            'minicurso'   => $ehMinicurso,
            // 📌 25/11/2026 — horas do minicurso (vão no certificado).
            'carga_horaria' => $m['carga_horaria'] !== null ? (int)$m['carga_horaria'] : null,
            // 📌 08/12/2026 — quem responde as dúvidas (minicurso).
            'professor_id'   => $m['professor_id'] !== null ? (int)$m['professor_id'] : null,
            'professor_nome' => $m['professor_nome'],
            'id'          => (int)$m['id'],
            'numero'      => (int)$m['numero'],
            'titulo'      => $m['titulo'],
            'descricao'   => $m['descricao'],
            'ordem'       => (int)$m['ordem'],
            'ativo'       => (bool)$m['ativo'],
            'total_aulas' => (int)$m['total_aulas'],

            // 📌 09/09/2026 — EM QUANTOS DIAS ESTE MÓDULO ABRE,
            // contados da matrícula do aluno.
            //
            // 🔑 Vão os DOIS números de propósito:
            //   • `dias_para_abrir` é o que está digitado (null =
            //     ninguém digitou);
            //   • `dias_que_valem` é o que o cadeado usa de fato —
            //     o mesmo, ou o padrão por posição.
            // A tela precisa da diferença: ela mostra a data que
            // vale, mas o campo tem que aparecer vazio pra quem
            // nunca preencheu, senão o próximo a editar acha que
            // alguém escolheu aquele número.
            'dias_para_abrir' => $m['dias_para_abrir'] !== null ? (int)$m['dias_para_abrir'] : null,
            'dias_que_valem'  => Trilha::diasAteAbrir($m['dias_para_abrir'], $posicao),
            // Quantas disciplinas o módulo tem. ZERO é normal, não é
            // erro: é o módulo antigo, com as aulas soltas dentro.
            // A tela usa este número pra decidir se desenha as
            // caixas de disciplina ou a lista simples de sempre.
            'total_disciplinas' => (int)$m['total_disciplinas'],
            ];
        }, $linhas),
    ]);
}


// ------------------------------------------------------------
// O PRAZO QUE VEIO DA TELA — lido do corpo do pedido.
//
// 📌 09/09/2026. Devolve o que gravar em `dias_para_abrir`:
// null quando o campo veio vazio (= o padrão da escola) ou quando
// a tela nem mandou o campo, e o número quando veio preenchido.
//
// 🔑 ZERO É VÁLIDO E NÃO É "VAZIO": é assim que se diz "abre na
// data de entrada", que é o caso do 1º módulo do curso. Por isso a
// conferência é `=== ''` e `=== null`, nunca `empty()`.
// ------------------------------------------------------------
function modulos_dias_do_corpo(array $b): ?int
{
    $bruto = $b['dias_para_abrir'] ?? null;

    if ($bruto === null || $bruto === '') {
        return null;
    }

    if (!is_numeric($bruto)) {
        Http::error('O prazo do módulo precisa ser um número de dias.', 400);
    }

    $dias = (int)$bruto;
    if ($dias < 0 || $dias > 3650) {
        Http::error('O prazo do módulo precisa estar entre 0 e 3650 dias.', 400);
    }

    return $dias;
}


// ------------------------------------------------------------
// 📌 25/11/2026 — A CARGA HORÁRIA DO MINICURSO, em horas inteiras.
// Vazio = não informada (null); o certificado sai sem a frase.
// ------------------------------------------------------------
function modulos_carga_do_corpo(array $b): ?int
{
    $bruto = $b['carga_horaria'] ?? null;

    if ($bruto === null || $bruto === '') {
        return null;
    }
    if (!is_numeric($bruto) || (int)$bruto < 1 || (int)$bruto > 999) {
        Http::error('A carga horária precisa ser um número de horas entre 1 e 999.', 400);
    }

    return (int)$bruto;
}


// ------------------------------------------------------------
// POST /modulos — cria um módulo dentro de um curso.
// ------------------------------------------------------------
// 📌 08/12/2026 — o dono das dúvidas do minicurso, conferido: tem que
// ser alguém ATIVO que pode responder NESTA unidade (mesma regra da
// disciplina). null = a coordenação responde.
function modulos_professor_do_corpo(array $b, int $unidadeId): ?int
{
    $bruto = $b['professor_id'] ?? null;
    if ($bruto === null || $bruto === '') return null;
    $id = (int)$bruto;
    if ($id <= 0 || !Duvidas::podeResponder($id, $unidadeId)) {
        Http::error('Escolha um professor ou coordenador desta unidade.', 400);
    }
    return $id;
}

function modulos_criar(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    // O super-admin diz em qual unidade está trabalhando. Ele pode
    // dizer pela URL (?unidade=), pelo cabeçalho X-Unidade ou aqui
    // dentro do corpo — os três valem, pra tela usar o que for mais
    // cômodo. Para o admin de unidade isso é IGNORADO: a unidade
    // dele vem do crachá e ponto.
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $cursoId = (int)($b['curso_id'] ?? 0);
    if ($cursoId <= 0) {
        Http::error('Informe o curso.', 400);
    }
    Conteudo::curso($cursoId, $unidade['id']);   // 🔒 porteiro

    $titulo = trim((string)($b['titulo'] ?? ''));
    if ($titulo === '') {
        Http::error('O módulo precisa de um título.', 400);
    }
    // Corta no tamanho da coluna. Sem isso o banco recusaria a
    // gravação com um erro feio em vez de simplesmente encurtar.
    $titulo = mb_substr($titulo, 0, 160);

    // 📌 01/09/2026f — A DESCRIÇÃO PASSOU A SER OBRIGATÓRIA.
    // Era opcional desde o começo; a direção pediu que virasse
    // obrigatória. Ela é o que o aluno lê pra saber o que vem pela
    // frente no módulo, e módulo sem descrição chegava na tela
    // dele como um título solto.
    //
    // ⚠️ A conferência é AQUI, não só na tela: tela pode ser
    // pulada com o F12, e a regra tem que valer igual pra todo
    // mundo que escreve no banco.
    $descricao = trim((string)($b['descricao'] ?? ''));
    if ($descricao === '') {
        Http::error('O módulo precisa de uma descrição.', 400);
    }

    // Número do módulo ("Módulo 2"). Se não vier, tenta o próximo.
    $numero = (int)($b['numero'] ?? 0);
    $ordem  = Conteudo::proximaOrdem('modulos', 'curso_id', $cursoId);
    if ($numero <= 0) {
        $numero = $ordem;
    }

    // 📌 09/09/2026 — o prazo do módulo, digitado na hora de criar.
    // Vazio é aceito: o módulo nasce no padrão da escola e alguém
    // preenche depois. Obrigar aqui travaria quem só quer cadastrar
    // o conteúdo e acertar o calendário no fim.
    $dias = modulos_dias_do_corpo($b);

    // 📌 17/11/2026 — minicurso: livre, sem prazo. O prazo é
    // descartado aqui pra não ficar um número esquecido no banco.
    $minicurso = !empty($b['minicurso']) ? 1 : 0;
    if ($minicurso) {
        $dias = null;
    }

    // 📌 25/11/2026 — a carga horária só existe no minicurso (é ela
    // que sai impressa no certificado).
    $carga = $minicurso ? modulos_carga_do_corpo($b) : null;
    $professorId = $minicurso ? modulos_professor_do_corpo($b, (int)$unidade['id']) : null;

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'INSERT INTO modulos (curso_id, numero, titulo, descricao, ordem, dias_para_abrir, minicurso, carga_horaria, professor_id, ativo)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([$cursoId, $numero, $titulo, $descricao, $ordem, $dias, $minicurso, $carga, $professorId]);
    $moduloId = (int)$pdo->lastInsertId();

    // ⚠️ A PRIMEIRA DISCIPLINA, CRIADA JUNTO (pedido dela, 29/08/2026:
    // "ao criar o módulo tem que criar a disciplina dentro do módulo").
    //
    // 🔑 Mas NÃO é obrigatória, e isso foi decidido: se o professor
    // ainda não sabe o nome da matéria, ele cria o módulo e nomeia
    // depois. Obrigar aqui só faria ele inventar "Disciplina 1" pra
    // conseguir sair da tela — e nome inventado ninguém corrige.
    $disciplinaId = null;
    $primeira     = trim((string)($b['disciplina'] ?? ''));
    if ($primeira !== '') {
        $disciplinaId = disciplinas_gravar_nova(
            $moduloId,
            $primeira,
            '',
            (int)($payload['adminId'] ?? 0) ?: null
        );
    }

    Http::json([
        'id'            => $moduloId,
        'disciplina_id' => $disciplinaId,
        'mensagem'      => ($minicurso ? 'Minicurso' : 'Módulo')
            . ($disciplinaId !== null ? ' e disciplina criados.' : ' criado.'),
    ], 201);
}


// ------------------------------------------------------------
// PUT /modulos/{id} — muda o que já existe.
//
// Só mexe no que foi ENVIADO: se a tela mandar só o título, a
// descrição fica como estava. É por isso do array_key_exists em
// vez de "se não veio, vira vazio" — que apagaria sem querer.
// ------------------------------------------------------------
function modulos_atualizar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $campos = [];
    $valores = [];

    if (array_key_exists('titulo', $b)) {
        $titulo = trim((string)$b['titulo']);
        if ($titulo === '') {
            Http::error('O módulo precisa de um título.', 400);
        }
        $campos[]  = 'titulo = ?';
        $valores[] = mb_substr($titulo, 0, 160);
    }

    // 📌 01/09/2026f — obrigatória também ao EDITAR, senão a regra
    // valeria só pra módulo novo e o antigo continuaria podendo
    // ficar sem descrição pra sempre.
    //
    // 🔑 Repare no `array_key_exists`: quem NÃO manda o campo (a
    // tela que só arrasta a ordem, por exemplo) não é obrigado a
    // mandar descrição. A regra pega quem tenta gravar VAZIO, não
    // quem não está mexendo nisso.
    if (array_key_exists('descricao', $b)) {
        $descricao = trim((string)$b['descricao']);
        if ($descricao === '') {
            Http::error('O módulo precisa de uma descrição.', 400);
        }
        $campos[]  = 'descricao = ?';
        $valores[] = $descricao;
    }

    if (array_key_exists('numero', $b)) {
        $campos[]  = 'numero = ?';
        $valores[] = max(1, (int)$b['numero']);
    }

    // 📌 09/09/2026 — EM QUANTOS DIAS O MÓDULO ABRE.
    //
    // 🔑 Mesmo `array_key_exists` do resto: a tela que só arrasta a
    // ordem não manda este campo, e não pode apagar o prazo sem
    // querer. Quem MANDA o campo vazio está apagando de propósito —
    // é assim que se devolve um módulo ao padrão da escola.
    if (array_key_exists('dias_para_abrir', $b)) {
        $campos[]  = 'dias_para_abrir = ?';
        $valores[] = modulos_dias_do_corpo($b);
    }

    // 📌 17/11/2026 — virar (ou deixar de ser) minicurso.
    if (array_key_exists('minicurso', $b)) {
        $campos[]  = 'minicurso = ?';
        $valores[] = !empty($b['minicurso']) ? 1 : 0;
    }

    // 📌 25/11/2026 — horas do minicurso (certificado). Vazio apaga.
    if (array_key_exists('carga_horaria', $b)) {
        $campos[]  = 'carga_horaria = ?';
        $valores[] = modulos_carga_do_corpo($b);
    }

    // 📌 08/12/2026 — quem responde as dúvidas do minicurso. Vazio
    // devolve à coordenação.
    if (array_key_exists('professor_id', $b)) {
        $campos[]  = 'professor_id = ?';
        $valores[] = modulos_professor_do_corpo($b, (int)$unidade['id']);
    }

    if (array_key_exists('ordem', $b)) {
        $campos[]  = 'ordem = ?';
        $valores[] = max(1, (int)$b['ordem']);
    }

    if (array_key_exists('ativo', $b)) {
        $campos[]  = 'ativo = ?';
        $valores[] = !empty($b['ativo']) ? 1 : 0;
    }

    if (!$campos) {
        Http::error('Nada para alterar.', 400);
    }

    $valores[] = (int)$modulo['id'];
    Database::conn()
        ->prepare('UPDATE modulos SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($valores);

    Http::json(['mensagem' => 'Módulo atualizado.']);
}


// ------------------------------------------------------------
// GET /modulos/{id}/liberacoes — QUEM JÁ FOI LIBERADO NA MÃO.
//
// A tela de liberar precisa mostrar a lista antes de mexer nela.
// Sem isto, tirar uma liberação seria às cegas: a secretaria teria
// que lembrar de cor quais matrículas foram liberadas e digitar
// certinho — e errar um dígito silenciosamente não faz nada.
//
// 🔒 Só leitura, só admin, e só do módulo da unidade dele: o
// porteiro (Conteudo::modulo) roda antes de qualquer consulta.
// Não sai nada além do que a própria escola escreveu aqui.
// ------------------------------------------------------------
function modulos_liberacoes(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $stmt = Database::conn()->prepare(
        'SELECT l.matricula, l.motivo, l.criado_em,
                u.nome AS liberado_por,
                a.nome AS nome_aluno
           FROM modulo_liberacoes l
           LEFT JOIN usuarios u ON u.id = l.liberado_por
           LEFT JOIN alunos   a ON a.unidade_id = l.unidade_id
                               AND a.matricula  = l.matricula
          WHERE l.modulo_id = ? AND l.unidade_id = ?
          ORDER BY l.criado_em DESC'
    );
    $stmt->execute([(int)$modulo['id'], $unidade['id']]);

    // 📌 01/09/2026b — o NOME do aluno entrou na lista.
    // Antes aparecia só "Matrícula 9802", e conferir se era a
    // pessoa certa exigia ir procurar o número em outro lugar.
    $liberacoes = [];
    foreach ($stmt->fetchAll() as $l) {
        $liberacoes[] = [
            'matricula'    => $l['matricula'],
            'nome'         => $l['nome_aluno'] ?? null,
            'motivo'       => $l['motivo'],
            'criado_em'    => $l['criado_em'],
            'liberado_por' => $l['liberado_por'],
        ];
    }

    // 📌 01/09/2026b — AS LIBERAÇÕES DE TURMA, na mesma resposta.
    //
    // Elas vêm juntas porque a pergunta que a secretaria faz ao
    // abrir esta janela é uma só: "quem está liberado neste
    // módulo?". Separar em duas chamadas faria a tela mostrar
    // metade da resposta enquanto a outra ainda carrega — e alguém
    // liberaria de novo quem já estava liberado.
    $stmt = Database::conn()->prepare(
        'SELECT t.turma_id, t.turma_nome, t.motivo, t.criado_em,
                u.nome AS liberado_por,
                (SELECT COUNT(*) FROM alunos a
                  WHERE a.unidade_id = t.unidade_id
                    AND a.turma_id   = t.turma_id) AS alunos
           FROM turma_liberacoes t
           LEFT JOIN usuarios u ON u.id = t.liberado_por
          WHERE t.modulo_id = ? AND t.unidade_id = ?
          ORDER BY t.criado_em DESC'
    );
    $stmt->execute([(int)$modulo['id'], $unidade['id']]);

    Http::json([
        'liberacoes' => $liberacoes,
        'turmas'     => array_map(fn(array $t) => [
            'turma_id'     => (int)$t['turma_id'],
            'turma_nome'   => $t['turma_nome'],
            'motivo'       => $t['motivo'],
            'criado_em'    => $t['criado_em'],
            'liberado_por' => $t['liberado_por'],
            // Quantos alunos do EAD estão nessa turma HOJE. É um
            // número que cresce sozinho, e é essa a graça: mostra
            // que a liberação vale pra quem chegar depois.
            'alunos'       => (int)$t['alunos'],
        ], $stmt->fetchAll()),
    ]);
}


// ------------------------------------------------------------
// POST /modulos/{id}/liberar — A VÁLVULA DE ESCAPE DA TRAVA.
//
// A regra normal do curso é automática: terminou o módulo, o
// próximo abre sozinho, na hora. Ninguém precisa autorizar nada,
// e é assim que vai ser pra 99% dos alunos.
//
// Esta rota é para o 1% da vida real: o aluno que entrou na turma
// no meio do curso, o que já viu aquele conteúdo presencialmente,
// o que ficou preso por um problema no vídeo. Sem ela, o jeito de
// resolver seria mexer no banco com o sistema no ar.
//
// Guarda QUEM liberou e POR QUÊ.
//
// Corpo: { "matricula": "9761", "motivo": "veio da turma presencial" }
// ------------------------------------------------------------
function modulos_liberar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    // Mesma limpeza da matrícula que o login faz.
    $matricula = preg_replace('/[^0-9A-Za-z]/', '', (string)($b['matricula'] ?? ''));
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    $motivo = trim((string)($b['motivo'] ?? ''));
    $motivo = $motivo === '' ? null : mb_substr($motivo, 0, 255);

    // Se já estiver liberado, só atualiza o motivo — clicar duas
    // vezes não pode virar erro na cara de quem está resolvendo
    // o problema de um aluno.
    Database::conn()->prepare(
        'INSERT INTO modulo_liberacoes (modulo_id, unidade_id, matricula, motivo, liberado_por)
              VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), liberado_por = VALUES(liberado_por)'
    )->execute([
        (int)$modulo['id'],
        $unidade['id'],
        $matricula,
        $motivo,
        (int)($payload['adminId'] ?? 0) ?: null,
    ]);

    Http::json([
        'mensagem' => "Módulo liberado para a matrícula {$matricula}.",
    ]);
}


// ------------------------------------------------------------
// DELETE /modulos/{id}/liberar — desfaz a liberação manual.
// O aluno volta a seguir a regra automática (não perde nada do
// que já assistiu; só volta a depender do módulo anterior).
// ------------------------------------------------------------
function modulos_retirar_liberacao(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $matricula = preg_replace('/[^0-9A-Za-z]/', '', (string)($b['matricula'] ?? ''));
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    Database::conn()->prepare(
        'DELETE FROM modulo_liberacoes WHERE modulo_id = ? AND unidade_id = ? AND matricula = ?'
    )->execute([(int)$modulo['id'], $unidade['id'], $matricula]);

    Http::json(['mensagem' => 'Liberação manual removida.']);
}


// ------------------------------------------------------------
// POST /modulos/{id}/liberar-turma — LIBERA O MÓDULO PARA A
// TURMA INTEIRA.
//
// 📌 01/09/2026b. A irmã de `modulos_liberar`, que faz o mesmo
// para um aluno só. Nasceu porque liberar turma de 40 alunos um
// por um não é uma tarefa, é um convite a esquecer três.
//
// 🔑 O QUE ELA GRAVA É A TURMA, NÃO OS ALUNOS DELA. Essa é a
// decisão que faz a coisa funcionar: a liberação passa a valer
// também para quem entrar no EAD DEPOIS. Se aqui a gente
// espalhasse uma linha por matrícula, o aluno que abrisse as
// aulas pela primeira vez amanhã encontraria o módulo fechado, e
// ninguém ligaria uma coisa na outra — a secretaria teria que
// lembrar de voltar aqui a cada aluno novo.
//
// Corpo: { "turma_id": 1154, "motivo": "turma adiantada" }
// ------------------------------------------------------------
function modulos_liberar_turma(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $turmaId = (int)($b['turma_id'] ?? 0);
    if ($turmaId <= 0) {
        Http::error('Escolha a turma.', 400);
    }

    // 🔒 A turma tem que ser uma turma DESTA unidade — quer dizer,
    // tem que existir pelo menos um aluno daqui nela. Sem esta
    // conferência, um número digitado à toa viraria uma liberação
    // pendurada no banco pra sempre, sem dono e sem efeito, e a
    // tela mostraria "turma 9999 liberada" como se fosse verdade.
    $stmt = Database::conn()->prepare(
        'SELECT turma_nome, COUNT(*) AS alunos
           FROM alunos
          WHERE unidade_id = ? AND turma_id = ?'
    );
    $stmt->execute([$unidade['id'], $turmaId]);
    $turma = $stmt->fetch();

    if (!$turma || (int)$turma['alunos'] === 0) {
        Http::error('Turma não encontrada nesta unidade.', 404);
    }

    $motivo = trim((string)($b['motivo'] ?? ''));
    $motivo = $motivo === '' ? null : mb_substr($motivo, 0, 255);

    // Liberar duas vezes só atualiza o motivo — clicar de novo não
    // pode virar erro na cara de quem está resolvendo um problema.
    Database::conn()->prepare(
        'INSERT INTO turma_liberacoes (modulo_id, unidade_id, turma_id, turma_nome, motivo, liberado_por)
              VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
              turma_nome   = VALUES(turma_nome),
              motivo       = VALUES(motivo),
              liberado_por = VALUES(liberado_por)'
    )->execute([
        (int)$modulo['id'],
        $unidade['id'],
        $turmaId,
        $turma['turma_nome'] !== null ? mb_substr((string)$turma['turma_nome'], 0, 200) : null,
        $motivo,
        (int)($payload['adminId'] ?? 0) ?: null,
    ]);

    $nome   = $turma['turma_nome'] ?: ('turma ' . $turmaId);
    $quanto = (int)$turma['alunos'];

    Http::json([
        'mensagem' => "Módulo liberado para {$nome} — {$quanto} aluno(s) hoje, "
                    . 'e quem entrar depois já encontra aberto.',
        'alunos'   => $quanto,
    ]);
}


// ------------------------------------------------------------
// DELETE /modulos/{id}/liberar-turma — desfaz a liberação da
// turma. Todo mundo dela volta a seguir o prazo.
//
// ⚠️ Isto NÃO mexe nas liberações individuais: se algum aluno
// daquela turma também tinha sido liberado no nome dele, ele
// continua liberado. São dois caminhos independentes de
// propósito — tirar a liberação da turma não pode desfazer, sem
// avisar, o caso particular que alguém resolveu à mão.
//
// Corpo: { "turma_id": 1154 }
// ------------------------------------------------------------
function modulos_retirar_liberacao_turma(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $turmaId = (int)($b['turma_id'] ?? 0);
    if ($turmaId <= 0) {
        Http::error('Escolha a turma.', 400);
    }

    Database::conn()->prepare(
        'DELETE FROM turma_liberacoes
          WHERE modulo_id = ? AND unidade_id = ? AND turma_id = ?'
    )->execute([(int)$modulo['id'], $unidade['id'], $turmaId]);

    Http::json([
        'mensagem' => 'Liberação da turma retirada. Todos voltam a seguir o prazo.',
    ]);
}


// ------------------------------------------------------------
// DELETE /modulos/{id} — apaga o módulo.
//
// ⚠️ Apagar um módulo apaga TAMBÉM as aulas dele, os exercícios
// e as respostas dos alunos — isso está no schema, no
// "ON DELETE CASCADE". É o comportamento certo (não faz sentido
// deixar aula órfã), mas é DEFINITIVO: não tem lixeira.
//
// Por isso esta função avisa quantas aulas vão junto ANTES de
// apagar. A tela deve mostrar esse número na confirmação, para
// ninguém apagar um módulo cheio achando que estava vazio.
// ------------------------------------------------------------
function modulos_excluir(int $id): void
{
    // 🔒 SÓ O SUPER-ADMIN APAGA (decisão da direção, 27/08/2026).
    //
    // 🔑 ESTA É A TRAVA MAIS IMPORTANTE DAS QUATRO: apagar o módulo
    // leva TODAS AS AULAS dele junto. Travar só o "apagar aula" e
    // deixar esta aberta seria uma tranca de mentira — bastaria
    // apagar o módulo pra conseguir o mesmo estrago, e maior.
    $payload = Auth::requireSuper();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $modulo  = Conteudo::modulo($id, $unidade['id']);   // 🔒 porteiro

    $pdo = Database::conn();

    $conta = $pdo->prepare('SELECT COUNT(*) FROM aulas WHERE modulo_id = ?');
    $conta->execute([$modulo['id']]);
    $aulas = (int)$conta->fetchColumn();

    // A tela precisa mandar "confirmar": true quando o módulo tem
    // aula dentro. É um freio de mão contra o clique sem querer.
    if ($aulas > 0 && empty($b['confirmar'])) {
        Http::error(
            "Este módulo tem {$aulas} aula(s). Apagar o módulo apaga as aulas "
            . 'e o progresso dos alunos nelas. Confirme para continuar.',
            409
        );
    }

    $pdo->prepare('DELETE FROM modulos WHERE id = ?')->execute([$modulo['id']]);

    Http::json([
        'mensagem'      => 'Módulo apagado.',
        'aulas_apagadas'=> $aulas,
    ]);
}
