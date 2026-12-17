<?php
// ============================================================
// alunos.php — A TELA DE ALUNOS DA SECRETARIA.
//
// 📌 Nasceu em 01/09/2026 com a 5ª entrega da direção: O MÓDULO
// ABRE POR TEMPO. É aqui que a escola diz, para cada aluno, DE
// QUANDO conta o relógio.
//
// 📌 09/09/2026 — ESTA TELA ENCOLHEU, e foi de propósito. O
// "um módulo a cada quantos dias" saiu daqui: o tempo de cada
// módulo passou a ser cadastrado NO MÓDULO, na tela do curso,
// porque a escola precisava de tempos diferentes para módulos
// diferentes. O que sobrou aqui é a data de entrada — e ela é
// justamente a parte que é do aluno, não do curso.
//
// 🔑 POR QUE ESTA TELA EXISTE AQUI, E NÃO NO MINHAS APOSTILAS:
// decisão dela. Um cadeado que depende de um sistema falar com o
// outro um dia abre (ou tranca) errado por causa de rede — e quem
// sente isso é o aluno, na véspera da prova. As datas moram no
// banco do EAD, junto com a regra que as usa.
//
// Rotas (todas só para ADMIN):
//   GET    /alunos?busca=maria   → a lista, com nome e prazo
//   POST   /alunos/prazo         → salva a data de entrada e os dias
//   DELETE /alunos/prazo         → tira o prazo (volta a regra antiga)
//
// ⚠️ ESTA NÃO É A LISTA DE MATRICULADOS DA ESCOLA. Quem manda
// nisso é o Sponte. Aqui aparece quem já abriu as aulas em vídeo
// pelo menos uma vez (o EAD anota na entrada, ver auth.php) mais
// quem a secretaria incluiu na mão pra adiantar o prazo.
// ============================================================


// ------------------------------------------------------------
// Quantos módulos a tela mostra na "régua" de datas.
//
// 🔑 A régua é a defesa contra o erro de digitação. Uma data
// errada no campo não parece errada; mas "o 2º módulo abre em
// 06/09/2027" salta aos olhos de quem digitou 2027 sem querer.
// ------------------------------------------------------------
const ALUNOS_MODULOS_NA_REGUA = 4;


// ------------------------------------------------------------
// A RÉGUA DE UM ALUNO — em que dia abre cada um dos primeiros
// módulos DO CURSO DELE.
//
// 📌 09/09/2026 — antes esta régua era genérica: quatro posições
// contadas de 180 em 180. Agora que cada módulo tem o seu prazo,
// régua genérica MENTIRIA — mostraria datas que não são as datas
// daquele curso. Ela passou a sair dos módulos de verdade, com o
// título de cada um, que é o que a secretaria reconhece.
//
// `$modulos` são os módulos do curso, já na ordem, com o campo
// `dias_para_abrir` CRU (o NULL importa — ver Trilha::diasAteAbrir).
// Curso desconhecido chega aqui como lista vazia, e aí a régua cai
// no padrão da escola, que é o mais honesto que dá pra dizer.
// ------------------------------------------------------------
function alunos_regua(?string $dataEntrada, array $modulos): array
{
    if ($dataEntrada === null) {
        // Sem data não há o que calcular, e mostrar datas
        // inventadas seria pior que não mostrar nada.
        return [];
    }

    $regua = [];

    if ($modulos === []) {
        for ($i = 1; $i <= ALUNOS_MODULOS_NA_REGUA; $i++) {
            $regua[] = [
                'posicao' => $i,
                'titulo'  => null,
                'abre_em' => Trilha::dataDeAbertura(
                    $dataEntrada,
                    Trilha::diasAteAbrir(null, $i)
                ),
            ];
        }
        return $regua;
    }

    $posicao = 0;
    foreach ($modulos as $m) {
        $posicao++;
        if ($posicao > ALUNOS_MODULOS_NA_REGUA) { break; }

        $regua[] = [
            'posicao' => $posicao,
            'titulo'  => $m['titulo'],
            'abre_em' => Trilha::dataDeAbertura(
                $dataEntrada,
                Trilha::diasAteAbrir($m['dias_para_abrir'] ?? null, $posicao)
            ),
        ];
    }

    return $regua;
}


// ------------------------------------------------------------
// Os módulos de cada curso, na ordem, para as réguas.
//
// 🔑 Uma consulta só para a lista inteira. A tela mostra até 500
// alunos e eles se repetem em poucos cursos — perguntar curso por
// curso seria uma consulta por aluno.
// ------------------------------------------------------------
function alunos_modulos_por_curso(PDO $pdo, array $cursoIds): array
{
    $cursoIds = array_values(array_unique(array_filter($cursoIds, fn($id) => (int)$id > 0)));
    if ($cursoIds === []) {
        return [];
    }

    $vaga = implode(',', array_fill(0, count($cursoIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT curso_id, titulo, ordem, dias_para_abrir
           FROM modulos
          WHERE curso_id IN ({$vaga}) AND ativo = 1
            AND minicurso = 0   -- 📌 17/11/2026: minicurso não tem prazo
          ORDER BY curso_id, ordem, id"
    );
    $stmt->execute($cursoIds);

    $porCurso = [];
    foreach ($stmt->fetchAll() as $m) {
        $porCurso[(int)$m['curso_id']][] = $m;
    }

    return $porCurso;
}


// ------------------------------------------------------------
// Monta o pacote de um aluno do jeito que a tela espera.
// ------------------------------------------------------------
function alunos_formatar(array $a, array $modulosDoCurso = []): array
{
    $dataEntrada = $a['data_entrada'] !== null ? (string)$a['data_entrada'] : null;

    return [
        'matricula'       => $a['matricula'],
        'nome'            => $a['nome'],
        'curso'           => $a['curso_nome'],
        'primeiro_acesso' => $a['primeiro_acesso'],
        'ultimo_acesso'   => $a['ultimo_acesso'],

        // 📌 01/09/2026b — a turma, vinda do Sponte na entrada.
        'turma_id'        => $a['turma_id'] !== null ? (int)$a['turma_id'] : null,
        'turma'           => $a['turma_nome'],

        // 🔑 De onde veio esta data: `prazo_por` vazio quer dizer
        // que ela nasceu sozinha no primeiro acesso; com nome, quer
        // dizer que um humano digitou. A secretaria precisa da
        // diferença pra saber em qual confiar — a automática é a
        // data em que ele ABRIU O EAD, que pode não ser a data em
        // que ele começou o curso.
        'data_automatica' => $dataEntrada !== null && ($a['prazo_por_nome'] ?? null) === null,

        'data_entrada'    => $dataEntrada,

        // ⚠️ 09/09/2026 — `dias_por_modulo` e `dias_que_valem`
        // SAÍRAM DAQUI. O prazo deixou de ser do aluno e virou do
        // módulo; deixar o campo antigo na resposta faria a tela
        // continuar mostrando um número que não manda mais em nada.

        // Verdadeiro = este aluno está sob a regra do tempo.
        // Falso = ele funciona como sempre funcionou.
        'tem_prazo'       => $dataEntrada !== null,

        'regua'           => alunos_regua($dataEntrada, $modulosDoCurso),
        'prazo_por'       => $a['prazo_por_nome'] ?? null,
        'prazo_em'        => $a['prazo_em'],
    ];
}


// ------------------------------------------------------------
// GET /alunos?busca=maria
//
// A busca pega nome OU matrícula, porque a secretaria tem os dois
// à mão dependendo de onde ela está olhando.
// ------------------------------------------------------------
function alunos_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $busca = trim((string)($_GET['busca'] ?? ''));

    $sql = 'SELECT a.matricula, a.nome, a.curso_nome, a.curso_id,
                   a.primeiro_acesso, a.ultimo_acesso,
                   a.turma_id, a.turma_nome,
                   a.data_entrada, a.prazo_em,
                   u.nome AS prazo_por_nome
              FROM alunos a
              LEFT JOIN usuarios u ON u.id = a.prazo_por
             WHERE a.unidade_id = ?';
    $valores = [$unidade['id']];

    if ($busca !== '') {
        // A turma entra na busca junto com nome e matrícula: quando
        // a secretaria digita "2026.1" ela está procurando a turma,
        // e obrigá-la a saber que existe um filtro separado pra
        // isso seria só uma regra a mais pra decorar.
        $sql .= ' AND (a.nome LIKE ? OR a.matricula LIKE ? OR a.turma_nome LIKE ?)';
        $valores[] = '%' . $busca . '%';
        $valores[] = '%' . $busca . '%';
        $valores[] = '%' . $busca . '%';
    }

    // Quem tem prazo primeiro (é neles que a secretaria mexe), e
    // dentro de cada grupo por nome. Aluno sem nome — o que foi
    // incluído na mão e nunca entrou — cai no fim da lista.
    $sql .= ' ORDER BY a.data_entrada IS NULL, a.nome IS NULL, a.nome, a.matricula
              LIMIT 500';

    $pdo  = Database::conn();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($valores);
    $linhas = $stmt->fetchAll();

    // Os módulos dos cursos que aparecem nesta lista, pra cada
    // régua sair com as datas do curso DAQUELE aluno.
    $porCurso = alunos_modulos_por_curso($pdo, array_column($linhas, 'curso_id'));

    $alunos = array_map(
        fn(array $a) => alunos_formatar($a, $porCurso[(int)($a['curso_id'] ?? 0)] ?? []),
        $linhas
    );

    $comPrazo = 0;
    foreach ($alunos as $a) {
        if ($a['tem_prazo']) { $comPrazo++; }
    }

    Http::json([
        'alunos'  => $alunos,
        'unidade' => ['id' => (int)$unidade['id'], 'nome' => $unidade['nome']],
        'resumo'  => [
            'total'     => count($alunos),
            'com_prazo' => $comPrazo,
            'sem_prazo' => count($alunos) - $comPrazo,
        ],
        // O padrão da escola — o que vale no módulo que ainda não
        // tem prazo digitado. Vai daqui pra tela não ter uma
        // segunda cópia desse número.
        'dias_padrao' => Trilha::DIAS_POR_MODULO,
    ]);
}


// ------------------------------------------------------------
// POST /alunos/prazo — SALVA A DATA DE ENTRADA DO ALUNO.
//
// Corpo: { matricula, data_entrada: "2026-03-10" }
//
// 📌 09/09/2026 — `dias_por_modulo` SAIU do corpo. O tempo de cada
// módulo passou a ser cadastrado no próprio módulo. O que sobra
// aqui, e continua sendo do aluno, é DE QUANDO conta o relógio.
//
// Serve para os dois casos da tela: mexer no prazo de um aluno da
// lista, e incluir na mão um aluno que ainda não entrou no EAD
// (aí a linha é criada agora, sem nome — o nome chega sozinho no
// primeiro acesso dele).
// ------------------------------------------------------------
function alunos_salvar_prazo(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    // Mesma limpeza da matrícula que o login e a liberação fazem.
    $matricula = preg_replace('/[^0-9A-Za-z]/', '', (string)($b['matricula'] ?? ''));
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    $data = trim((string)($b['data_entrada'] ?? ''));
    if ($data === '') {
        Http::error('Informe a data de entrada do aluno.', 400);
    }

    // 🔒 A data é conferida de verdade, não só pelo formato:
    // "2026-02-31" casa com o formato e não existe no calendário.
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    if (!$d || $d->format('Y-m-d') !== $data) {
        Http::error('Data de entrada inválida.', 400);
    }

    // Um limite largo, só pra barrar dedo escorregado (ano 20226).
    // Data futura é PERMITIDA de propósito: é como a escola marca
    // uma turma que começa mês que vem.
    $ano = (int)$d->format('Y');
    if ($ano < 2000 || $ano > 2100) {
        Http::error('Data de entrada fora do razoável. Confira o ano.', 400);
    }

    // 🔑 `dias_por_modulo` NÃO entra mais na gravação, e a coluna
    // NÃO é limpa: o valor que estiver lá fica intocado, e é ele
    // que faz o voltar-atrás desta entrega ser só repor os PHP
    // antigos. Limpar aqui apagaria em silêncio o prazo que a
    // secretaria digitou meses atrás, sem chance de voltar.
    $pdo = Database::conn();
    $pdo->prepare(
        'INSERT INTO alunos (unidade_id, matricula, data_entrada, prazo_por, prazo_em)
              VALUES (?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE
              data_entrada = VALUES(data_entrada),
              prazo_por    = VALUES(prazo_por),
              prazo_em     = NOW()'
    )->execute([
        $unidade['id'],
        $matricula,
        $d->format('Y-m-d'),
        (int)($payload['adminId'] ?? 0) ?: null,
    ]);

    // A régua volta na resposta pra tela poder mostrar na hora o
    // que aquela data significa, sem pedir a lista de novo. Ela sai
    // dos módulos do curso DESTE aluno — e o aluno acabou de ser
    // criado se não existia, então a leitura vem depois da escrita.
    $stmt = $pdo->prepare('SELECT curso_id FROM alunos WHERE unidade_id = ? AND matricula = ?');
    $stmt->execute([$unidade['id'], $matricula]);
    $cursoId = (int)($stmt->fetchColumn() ?: 0);

    $porCurso = alunos_modulos_por_curso($pdo, [$cursoId]);

    Http::json([
        'mensagem' => "Prazo salvo para a matrícula {$matricula}.",
        'regua'    => alunos_regua($d->format('Y-m-d'), $porCurso[$cursoId] ?? []),
    ]);
}


// ------------------------------------------------------------
// DELETE /alunos/prazo — TIRA O PRAZO DO ALUNO.
//
// Ele NÃO some da lista e não perde nada do que assistiu: volta a
// funcionar como sempre funcionou, com o módulo abrindo quando o
// anterior é concluído. É o desfazer desta entrega inteira, um
// aluno de cada vez.
//
// Corpo: { matricula }
// ------------------------------------------------------------
function alunos_tirar_prazo(): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $matricula = preg_replace('/[^0-9A-Za-z]/', '', (string)($b['matricula'] ?? ''));
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    // 🔑 `dias_por_modulo` deixou de ser limpo aqui (09/09/2026):
    // é o valor guardado dele que devolve o prazo antigo se esta
    // entrega precisar voltar atrás. Com `data_entrada` vazia ele
    // não faz efeito nenhum de qualquer jeito.
    Database::conn()->prepare(
        'UPDATE alunos
            SET data_entrada = NULL,
                prazo_por = ?, prazo_em = NOW()
          WHERE unidade_id = ? AND matricula = ?'
    )->execute([
        (int)($payload['adminId'] ?? 0) ?: null,
        $unidade['id'],
        $matricula,
    ]);

    Http::json([
        'mensagem' => 'Prazo removido. O aluno volta a abrir os módulos concluindo o anterior.',
    ]);
}


// ------------------------------------------------------------
// GET /turmas — AS TURMAS QUE O EAD CONHECE NESTA UNIDADE.
//
// 📌 01/09/2026b. Serve para a lista onde a secretaria escolhe a
// turma que vai liberar. Sai daqui, e não do Sponte, de propósito:
// liberar uma turma que ninguém do EAD frequenta não faria nada, e
// a lista ficaria cheia de turmas antigas de anos atrás.
//
// A contagem é de alunos DO EAD (quem já abriu as aulas alguma
// vez), não de matriculados na escola. Os dois números podem
// diferir, e é por isso que a tela diz "no EAD".
// ------------------------------------------------------------
function turmas_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $stmt = Database::conn()->prepare(
        'SELECT turma_id, MAX(turma_nome) AS turma_nome, COUNT(*) AS alunos
           FROM alunos
          WHERE unidade_id = ? AND turma_id IS NOT NULL
          GROUP BY turma_id
          ORDER BY turma_nome IS NULL, turma_nome'
    );
    $stmt->execute([$unidade['id']]);

    Http::json(['turmas' => array_map(fn(array $t) => [
        'turma_id'   => (int)$t['turma_id'],
        // Turma sem nome não deveria acontecer (o nome vem junto do
        // número no Sponte), mas se acontecer é melhor a secretaria
        // ver o número do que uma linha em branco na lista.
        'turma_nome' => $t['turma_nome'] ?? ('Turma ' . $t['turma_id']),
        'alunos'     => (int)$t['alunos'],
    ], $stmt->fetchAll())]);
}


// ------------------------------------------------------------
// GET /alunos/{matricula}/modulos — OS MÓDULOS DESTE ALUNO, COM
// O ESTADO DO CADEADO DE CADA UM.
//
// 📌 01/09/2026b. Existe porque liberar um módulo para um aluno
// só era possível a partir da tela do MÓDULO, digitando a
// matrícula de cor. Quem está resolvendo o problema de um aluno
// está olhando pro aluno, não pro módulo — e é de lá que a
// pergunta nasce ("o que está travando a Adrielly?").
//
// 🔑 09/09/2026b — QUEM RESPONDE "ABRIU?" AQUI É A PRÓPRIA
// TRILHA, a mesma que responde pro aluno.
//
// Até aqui esta tela fazia a conta por conta própria, e podia:
// enquanto o cadeado era só a data, bastava comparar duas datas.
// Deixou de bastar quando o módulo passou a exigir TAMBÉM o
// anterior concluído — e progresso de aluno esta rota não tem.
//
// Se as duas contas ficassem separadas, a secretaria veria
// "aberto" e o aluno veria o cadeado, e ninguém saberia qual das
// duas mentiu. Chamar a Trilha custa algumas consultas a mais
// numa tela de UM aluno, e em troca as duas telas não têm COMO
// discordar.
// ------------------------------------------------------------
function alunos_modulos(string $matriculaUrl): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $matricula = preg_replace('/[^0-9A-Za-z]/', '', $matriculaUrl);
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'SELECT nome, curso_nome, curso_id, turma_id, turma_nome,
                data_entrada
           FROM alunos
          WHERE unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$unidade['id'], $matricula]);
    $aluno = $stmt->fetch();

    if (!$aluno) {
        Http::error('Aluno não encontrado nesta unidade.', 404);
    }

    // O curso do aluno. Quem entrou ANTES de 01/09/2026b tem a
    // linha sem `curso_id` (a coluna nasceu depois dele), e só
    // ganha o número no próximo login. Até lá, o nome do curso
    // ainda resolve — sem isto a tela viria vazia justamente para
    // os alunos que já usam o sistema.
    $cursoId = (int)($aluno['curso_id'] ?? 0);
    if ($cursoId <= 0 && !empty($aluno['curso_nome'])) {
        $stmt = $pdo->prepare(
            'SELECT id FROM cursos WHERE unidade_id = ? AND nome = ? LIMIT 1'
        );
        $stmt->execute([$unidade['id'], $aluno['curso_nome']]);
        $cursoId = (int)($stmt->fetchColumn() ?: 0);
    }

    if ($cursoId <= 0) {
        Http::json([
            'aluno'   => alunos_resumo($aluno, $matricula),
            'modulos' => [],
            'aviso'   => 'Este aluno ainda não está ligado a nenhum curso com aulas cadastradas.',
        ]);
    }

    // 🪤 `ativo = 1` E `ORDER BY ordem, id` TÊM QUE SER OS MESMOS
    // DA TRILHA (09/09/2026b). É a posição que decide o prazo do
    // módulo sem número; se esta lista contasse um módulo
    // DESATIVADO e a trilha não, as posições andariam uma casa e as
    // duas telas mostrariam datas diferentes pro mesmo aluno.
    $stmt = $pdo->prepare(
        'SELECT id, titulo, ordem, dias_para_abrir FROM modulos
          WHERE curso_id = ? AND ativo = 1
            AND minicurso = 0   -- 📌 17/11/2026: livre, nada a liberar
          ORDER BY ordem, id'
    );
    $stmt->execute([$cursoId]);
    $modulos = $stmt->fetchAll();

    // 🔑 A RESPOSTA DE VERDADE: a mesma Trilha que o aluno vê.
    // Daqui saem "abriu ou não" e o texto do cadeado.
    $daTrilha = [];
    foreach (Trilha::montar($cursoId, (int)$unidade['id'], $matricula) as $m) {
        $daTrilha[(int)$m['id']] = $m;
    }

    // As liberações que já existem, nas duas origens.
    $stmt = $pdo->prepare(
        'SELECT modulo_id, motivo FROM modulo_liberacoes
          WHERE unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$unidade['id'], $matricula]);
    $doAluno = [];
    foreach ($stmt->fetchAll() as $l) {
        $doAluno[(int)$l['modulo_id']] = $l['motivo'];
    }

    $daTurma = [];
    if (!empty($aluno['turma_id'])) {
        $stmt = $pdo->prepare(
            'SELECT modulo_id, motivo FROM turma_liberacoes
              WHERE unidade_id = ? AND turma_id = ?'
        );
        $stmt->execute([$unidade['id'], (int)$aluno['turma_id']]);
        foreach ($stmt->fetchAll() as $l) {
            $daTurma[(int)$l['modulo_id']] = $l['motivo'];
        }
    }

    $saida   = [];
    $posicao = 0;
    foreach ($modulos as $m) {
        $posicao++;
        $moduloId = (int)$m['id'];

        // 🔑 09/09/2026 — os dias saem DO MÓDULO, e `dias_para_abrir`
        // vai cru: é o NULL que faz cair no padrão da escola.
        $dias = Trilha::diasAteAbrir($m['dias_para_abrir'] ?? null, $posicao);

        $porAluno = array_key_exists($moduloId, $doAluno);
        $porTurma = array_key_exists($moduloId, $daTurma);

        // 🔑 09/09/2026b — quem responde é a Trilha, não uma conta
        // feita aqui. `liberado` já embute os três degraus (a
        // liberação na mão, o prazo e o anterior concluído), e o
        // `motivo` é o texto que o ALUNO está lendo neste momento
        // no cadeado — que é exatamente o que a secretaria precisa
        // ver pra responder "por que não abriu pra ele?".
        $naTrilha = $daTrilha[$moduloId] ?? null;
        $aberto   = (bool)($naTrilha['liberado'] ?? false);

        if ($porAluno || $porTurma) {
            $estado = 'liberado';
        } else {
            $estado = $aberto ? 'aberto' : 'fechado';
        }

        $saida[] = [
            'id'              => $moduloId,
            'posicao'         => $posicao,
            'titulo'          => $m['titulo'],
            // Quantos dias depois da matrícula este módulo abre —
            // o número que está cadastrado NELE. A tela mostra
            // junto da data pra quem confere entender de onde a
            // data saiu, sem abrir a tela do curso.
            'dias_para_abrir' => $dias,
            'prazo_proprio'   => ($m['dias_para_abrir'] ?? null) !== null,
            // A data sai da TRILHA também, e não de uma conta feita
            // aqui: assim não existe nem a chance de esta tela
            // mostrar um dia e o aluno ver outro.
            'abre_em'         => $naTrilha['abre_em'] ?? null,
            'estado'          => $estado,
            'liberado_aluno'  => $porAluno,
            'liberado_turma'  => $porTurma,
            'motivo'          => $porAluno ? $doAluno[$moduloId] : ($porTurma ? $daTurma[$moduloId] : null),

            // 🔑 O TEXTO QUE O ALUNO ESTÁ LENDO no cadeado, palavra
            // por palavra. Fechado por data, por conclusão ou pelos
            // dois — a frase já diz qual é, e a secretaria lê a
            // mesma coisa que ele. Null quando o módulo está
            // aberto.
            'por_que_fechado' => $naTrilha['motivo'] ?? null,
        ];
    }

    Http::json([
        'aluno'   => alunos_resumo($aluno, $matricula),
        'modulos' => $saida,
    ]);
}


// ------------------------------------------------------------
// O cabeçalho do aluno, do jeito que as duas respostas acima
// precisam. Separado só pra não haver duas versões dele.
// ------------------------------------------------------------
function alunos_resumo(array $a, string $matricula): array
{
    return [
        'matricula'    => $matricula,
        'nome'         => $a['nome'],
        'curso'        => $a['curso_nome'],
        'turma_id'     => $a['turma_id'] !== null ? (int)$a['turma_id'] : null,
        'turma'        => $a['turma_nome'],
        'data_entrada' => $a['data_entrada'] !== null ? (string)$a['data_entrada'] : null,
    ];
}
