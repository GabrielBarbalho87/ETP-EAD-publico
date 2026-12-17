<?php
// ============================================================
// relatorios.php — O BOLETIM DA TURMA.
//
// 📌 Nasceu em 01/09/2026c, a pedido dela: *"para o administrador
// conseguir ver o relatório de notas por turma, por módulos e
// disciplinas, e conseguir exportar esse relatório em pdf"*.
//
// 🔑 O QUE ESTA TELA TEM QUE A DE NOTAS NÃO TINHA:
// até aqui, nota no EAD era sempre nota DE UM EXERCÍCIO. Para
// saber como um aluno estava no módulo, alguém abria os
// exercícios um por um e fazia a conta na mão. Aqui a conta é
// feita uma vez, no servidor, e sai igual para todo mundo.
//
// Rotas (só para ADMIN):
//   GET /relatorios/notas?curso_id=38&turma_id=1154
//   GET /relatorios/turmas?curso_id=38   → as turmas daquele curso
//   GET /relatorios/aluno?curso_id=38&matricula=9802  → o boletim
//                                          de UM aluno, com cada
//                                          exercício
//
// ============================================================
// AS 4 DECISÕES DA ESCOLA QUE ESTÃO EMBUTIDAS AQUI
// (todas dela, 01/09/2026, com prévia das telas)
// ============================================================
//
// 1) A NOTA DO MÓDULO É A MÉDIA DOS EXERCÍCIOS DELE.
//    Não a soma, não a lista. Um número por módulo, formato de
//    boletim, que cabe numa folha.
//
// 2) 🔥 EXERCÍCIO NÃO RESPONDIDO CONTA COMO ZERO.
//    Escolha dela, entre as duas que eu mostrei. Quem fez 1 de 5
//    exercícios e tirou 10 aparece com 2,0, não com 10,0. A média
//    vira a nota do módulo de verdade — quem não entregou perde
//    ponto. É por isso que o divisor é o TOTAL DE EXERCÍCIOS do
//    bloco, e não quantos o aluno respondeu.
//
// 3) A NOTA QUE VALE É A MELHOR TENTATIVA.
//    Mesma regra da tela de notas de exercício, e não podia ser
//    outra: se as duas discordassem, a escola veria 8,0 numa tela
//    e 6,0 na outra para o mesmo aluno.
//
// 4) SÓ QUIZ.
//    O tipo 'envio' (trabalho corrigido pelo professor) existe no
//    banco mas a fase está em stand-by por decisão dela. Entrar
//    com ele aqui daria zero para a turma inteira num exercício
//    que ninguém pode responder ainda.
//
// ⚠️ E UMA DECISÃO MINHA, QUE PRECISA ESTAR ESCRITA:
// as notas são NORMALIZADAS PARA 0–10 antes de entrar na média.
// Um exercício vale 10 e outro vale 5; somar 8,0 (de 10) com 4,0
// (de 5) e dividir por 2 daria 6,0, quando os dois são 80%. A
// média de verdade é 8,0. Sem isso o boletim ficaria errado —
// e errado de um jeito que ninguém percebe olhando.
// ============================================================


// ------------------------------------------------------------
// A nota de referência do boletim. Tudo é convertido para esta
// escala antes de entrar em qualquer média.
// ------------------------------------------------------------
const RELATORIO_ESCALA = 10.0;


// ------------------------------------------------------------
// GET /relatorios/turmas?curso_id=38
//
// As turmas que têm aluno NESTE curso. Separada da `/turmas`
// geral de propósito: no boletim, oferecer uma turma que não tem
// ninguém no curso escolhido só produziria uma folha em branco.
//
// A opção "sem turma" vai junto (turma_id = 0) porque o aluno que
// o Sponte não classificou não pode ficar invisível — some do
// boletim e ninguém percebe que ele sumiu.
// ------------------------------------------------------------
function relatorios_turmas(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $cursoId = (int)($_GET['curso_id'] ?? 0);
    if ($cursoId <= 0) {
        Http::error('Informe o curso.', 400);
    }
    Conteudo::curso($cursoId, $unidade['id']);   // 🔒 porteiro

    $stmt = Database::conn()->prepare(
        'SELECT turma_id, MAX(turma_nome) AS turma_nome, COUNT(*) AS alunos
           FROM alunos
          WHERE unidade_id = ? AND curso_id = ? AND turma_id IS NOT NULL
          GROUP BY turma_id
          ORDER BY turma_nome IS NULL, turma_nome'
    );
    $stmt->execute([$unidade['id'], $cursoId]);

    $turmas = array_map(fn(array $t) => [
        'turma_id'   => (int)$t['turma_id'],
        'turma_nome' => $t['turma_nome'] ?? ('Turma ' . $t['turma_id']),
        'alunos'     => (int)$t['alunos'],
    ], $stmt->fetchAll());

    // Os sem turma, se houver algum.
    $stmt = Database::conn()->prepare(
        'SELECT COUNT(*) FROM alunos
          WHERE unidade_id = ? AND curso_id = ? AND turma_id IS NULL'
    );
    $stmt->execute([$unidade['id'], $cursoId]);
    $semTurma = (int)$stmt->fetchColumn();

    if ($semTurma > 0) {
        $turmas[] = [
            'turma_id'   => 0,
            'turma_nome' => 'Alunos sem turma',
            'alunos'     => $semTurma,
        ];
    }

    Http::json(['turmas' => $turmas]);
}


// ------------------------------------------------------------
// GET /relatorios/notas?curso_id=38&turma_id=1154
//
// O boletim: um aluno por linha, uma coluna por módulo, mais os
// blocos por disciplina.
//
// 🔑 POR QUE O CURSO E A TURMA JUNTOS, e não só a turma:
// os módulos e as disciplinas pertencem ao CURSO. Sem o curso não
// há colunas para montar. E filtrar também pelo curso protege o
// caso do aluno que trocou de curso mas continua na turma antiga
// do Sponte — ele não entra num boletim de um curso que não é o
// dele.
// ------------------------------------------------------------
function relatorios_notas(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $cursoId = (int)($_GET['curso_id'] ?? 0);
    if ($cursoId <= 0) {
        Http::error('Informe o curso.', 400);
    }
    $curso = Conteudo::curso($cursoId, $unidade['id']);   // 🔒 porteiro

    // Sem turma_id na URL = o curso inteiro. turma_id = 0 é
    // diferente: são os alunos SEM turma.
    $temTurma = array_key_exists('turma_id', $_GET) && $_GET['turma_id'] !== '';
    $turmaId  = $temTurma ? (int)$_GET['turma_id'] : null;

    $pdo = Database::conn();

    // --- 1. Os alunos do boletim -----------------------------
    $sql = 'SELECT matricula, nome, turma_id, turma_nome, data_entrada
              FROM alunos
             WHERE unidade_id = ? AND curso_id = ?';
    $valores = [$unidade['id'], $cursoId];

    if ($temTurma) {
        if ($turmaId === 0) {
            $sql .= ' AND turma_id IS NULL';
        } else {
            $sql .= ' AND turma_id = ?';
            $valores[] = $turmaId;
        }
    }
    // Sem nome no fim: é o aluno incluído à mão que nunca entrou.
    $sql .= ' ORDER BY nome IS NULL, nome, matricula';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($valores);
    $alunos = $stmt->fetchAll();

    // --- 2. Os módulos e as disciplinas do curso -------------
    $stmt = $pdo->prepare(
        'SELECT id, titulo, ordem FROM modulos
          WHERE curso_id = ? AND ativo = 1
          ORDER BY ordem, id'
    );
    $stmt->execute([$cursoId]);
    $modulos = $stmt->fetchAll();

    // --- 3. Os exercícios que entram na conta ----------------
    //
    // Um SELECT só, com tudo o que o boletim precisa saber de
    // cada exercício: de que módulo é, de que disciplina (via a
    // aula) e quanto ele vale.
    //
    // ⚠️ `ativo = 1`: exercício desligado pelo professor não pode
    // continuar dando zero pra turma inteira.
    // ⚠️ `tipo = 'quiz'`: ver a decisão 4 lá em cima.
    $stmt = $pdo->prepare(
        "SELECT e.id, e.modulo_id, e.nota_maxima,
                a.disciplina_id,
                d.titulo AS disciplina_titulo, d.ordem AS disciplina_ordem,
                m.ordem  AS modulo_ordem
           FROM exercicios e
           JOIN modulos m       ON m.id = e.modulo_id
           LEFT JOIN aulas a    ON a.id = e.aula_id
           LEFT JOIN disciplinas d ON d.id = a.disciplina_id
          WHERE m.curso_id = ? AND m.ativo = 1
            AND e.ativo = 1 AND e.tipo = 'quiz'"
    );
    $stmt->execute([$cursoId]);
    $exercicios = $stmt->fetchAll();

    // --- 4. As melhores notas, de uma vez --------------------
    //
    // 🔑 UMA CONSULTA PARA A TURMA INTEIRA, não uma por aluno.
    // Com 40 alunos e 20 exercícios, o caminho ingênuo seriam 800
    // idas ao banco para montar uma folha.
    $melhor = [];   // [matricula][exercicio_id] = nota
    if ($exercicios) {
        $ids  = array_map(fn(array $e) => (int)$e['id'], $exercicios);
        $vaga = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare(
            "SELECT exercicio_id, matricula, MAX(nota) AS nota
               FROM tentativas
              WHERE unidade_id = ? AND enviada_em IS NOT NULL
                AND nota IS NOT NULL
                AND exercicio_id IN ({$vaga})
              GROUP BY exercicio_id, matricula"
        );
        $stmt->execute(array_merge([$unidade['id']], $ids));

        foreach ($stmt->fetchAll() as $t) {
            $melhor[$t['matricula']][(int)$t['exercicio_id']] = (float)$t['nota'];
        }
    }

    // --- 5. Os blocos: quais exercícios entram em cada média --
    //
    // Cada bloco vira uma coluna do boletim: um por módulo e um
    // por disciplina.
    //
    // 🔑 A DISCIPLINA MORA DENTRO DE UM MÓDULO (`disciplinas.
    // modulo_id`) — ela não atravessa o curso. Por isso o bloco de
    // disciplinas sai ordenado por MÓDULO e depois por ordem dela:
    // é assim que a escola lê a grade, e é assim que o professor
    // vai procurar a linha dele.
    $porModulo     = [];   // modulo_id     => [exercicios]
    $porDisciplina = [];   // disciplina_id => ['titulo'=>, 'modulo_id'=>, ..., 'exercicios'=>]
    $soltosPorModulo = []; // modulo_id     => [exercicios sem disciplina]

    foreach ($exercicios as $e) {
        $moduloId = (int)$e['modulo_id'];
        $porModulo[$moduloId][] = $e;

        $discId = $e['disciplina_id'] !== null ? (int)$e['disciplina_id'] : 0;
        if ($discId > 0) {
            if (!isset($porDisciplina[$discId])) {
                $porDisciplina[$discId] = [
                    'titulo'       => $e['disciplina_titulo'],
                    'modulo_id'    => $moduloId,
                    'modulo_ordem' => (int)$e['modulo_ordem'],
                    'ordem'        => (int)$e['disciplina_ordem'],
                    'exercicios'   => [],
                ];
            }
            $porDisciplina[$discId]['exercicios'][] = $e;
        } else {
            // Exercício solto do módulo (sem aula) ou de aula que
            // não está em disciplina nenhuma. Ele CONTA na média do
            // módulo, mas não pertence a disciplina alguma — e
            // esconder isso faria as contas não fecharem aos olhos
            // de quem confere.
            $soltosPorModulo[$moduloId][] = $e;
        }
    }

    uasort(
        $porDisciplina,
        fn($a, $b) => [$a['modulo_ordem'], $a['ordem'], $a['titulo']]
                  <=> [$b['modulo_ordem'], $b['ordem'], $b['titulo']]
    );

    // --- 6. A conta, aluno por aluno -------------------------
    $linhas = [];
    foreach ($alunos as $al) {
        $mat   = $al['matricula'];
        $notas = $melhor[$mat] ?? [];

        $porModuloDoAluno = [];
        foreach ($modulos as $m) {
            $porModuloDoAluno[(int)$m['id']] =
                relatorios_media($porModulo[(int)$m['id']] ?? [], $notas);
        }

        $porDiscDoAluno = [];
        foreach ($porDisciplina as $discId => $d) {
            $porDiscDoAluno[$discId] = relatorios_media($d['exercicios'], $notas);
        }

        $soltosDoAluno = [];
        foreach ($soltosPorModulo as $moduloId => $lista) {
            $soltosDoAluno[$moduloId] = relatorios_media($lista, $notas);
        }

        // A média geral sai de TODOS os exercícios do curso de uma
        // vez — não é a média das médias dos módulos. Média de
        // média dá peso igual a um módulo de 1 exercício e a um de
        // 10, e o número deixa de significar o que parece.
        $geral = relatorios_media($exercicios, $notas);

        $linhas[] = [
            'matricula'   => $mat,
            'nome'        => $al['nome'],
            'turma'       => $al['turma_nome'],
            'modulos'     => $porModuloDoAluno,
            'disciplinas' => $porDiscDoAluno,
            'soltos'      => $soltosDoAluno,
            'geral'       => $geral,
        ];
    }

    Http::json([
        'curso'  => ['id' => (int)$curso['id'], 'nome' => $curso['nome']],
        'turma'  => $temTurma
            ? [
                'turma_id'   => $turmaId,
                'turma_nome' => $turmaId === 0
                    ? 'Alunos sem turma'
                    : ($alunos[0]['turma_nome'] ?? ('Turma ' . $turmaId)),
              ]
            : null,
        'unidade' => ['id' => (int)$unidade['id'], 'nome' => $unidade['nome']],

        'modulos' => array_map(fn(array $m) => [
            'id'          => (int)$m['id'],
            'titulo'      => $m['titulo'],
            'ordem'       => (int)$m['ordem'],
            'exercicios'  => count($porModulo[(int)$m['id']] ?? []),
            // Quantos exercícios daquele módulo não estão em
            // disciplina nenhuma. A tela usa pra montar a linha
            // "exercícios do módulo".
            'soltos'      => count($soltosPorModulo[(int)$m['id']] ?? []),
        ], $modulos),

        'disciplinas' => array_values(array_map(fn($id) => [
            'id'         => (int)$id,
            'titulo'     => $porDisciplina[$id]['titulo'],
            'modulo_id'  => $porDisciplina[$id]['modulo_id'],
            'exercicios' => count($porDisciplina[$id]['exercicios']),
        ], array_keys($porDisciplina))),

        'alunos' => $linhas,

        // Pra tela poder escrever "de 0 a 10" sem ter uma segunda
        // cópia da regra.
        'escala' => RELATORIO_ESCALA,
        'total_exercicios' => count($exercicios),
        'gerado_em' => Trilha::hoje(),
    ]);
}


// ------------------------------------------------------------
// GET /relatorios/aluno?curso_id=38&matricula=9802
//
// 📌 O BOLETIM DE UM ALUNO SÓ (01/09/2026d), a pedido dela.
//
// 🔑 POR QUE ELE MOSTRA CADA EXERCÍCIO, E O DA TURMA NÃO:
// no relatório da turma ela escolheu só a média, e o motivo era
// largura — um curso com 20 exercícios viraria 20 colunas. Com um
// aluno só esse problema não existe: a folha vira vertical e
// sobra espaço. E aí o detalhe é justamente o que interessa,
// porque a regra do zero torna a média sozinha ambígua: 3,33 pode
// ser "errou quase tudo" ou "deixou dois em branco". A lista diz
// qual dos dois.
//
// A resposta vem ANINHADA (módulo → disciplina → exercício) e não
// em três listas soltas, porque é assim que a folha é lida — e
// montar a hierarquia na tela abriria espaço pra tela e servidor
// discordarem de onde cada exercício mora.
// ------------------------------------------------------------
function relatorios_aluno(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $cursoId = (int)($_GET['curso_id'] ?? 0);
    if ($cursoId <= 0) {
        Http::error('Informe o curso.', 400);
    }
    $curso = Conteudo::curso($cursoId, $unidade['id']);   // 🔒 porteiro

    $matricula = preg_replace('/[^0-9A-Za-z]/', '', (string)($_GET['matricula'] ?? ''));
    if ($matricula === '') {
        Http::error('Informe a matrícula do aluno.', 400);
    }

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'SELECT matricula, nome, turma_nome, data_entrada
           FROM alunos
          WHERE unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$unidade['id'], $matricula]);
    $aluno = $stmt->fetch();

    if (!$aluno) {
        Http::error('Aluno não encontrado nesta unidade.', 404);
    }

    // --- Os módulos, as disciplinas e os exercícios -----------
    $stmt = $pdo->prepare(
        'SELECT id, titulo, ordem FROM modulos
          WHERE curso_id = ? AND ativo = 1 ORDER BY ordem, id'
    );
    $stmt->execute([$cursoId]);
    $modulos = $stmt->fetchAll();

    // O título do exercício entra aqui (o da turma não precisava):
    // é ele que a folha lista linha a linha.
    $stmt = $pdo->prepare(
        "SELECT e.id, e.modulo_id, e.titulo, e.nota_maxima,
                a.disciplina_id,
                d.titulo AS disciplina_titulo, d.ordem AS disciplina_ordem
           FROM exercicios e
           JOIN modulos m       ON m.id = e.modulo_id
           LEFT JOIN aulas a    ON a.id = e.aula_id
           LEFT JOIN disciplinas d ON d.id = a.disciplina_id
          WHERE m.curso_id = ? AND m.ativo = 1
            AND e.ativo = 1 AND e.tipo = 'quiz'
          ORDER BY d.ordem, d.id, e.id"
    );
    $stmt->execute([$cursoId]);
    $exercicios = $stmt->fetchAll();

    // --- As melhores notas DELE ------------------------------
    $notas = [];
    if ($exercicios) {
        $ids  = array_map(fn(array $e) => (int)$e['id'], $exercicios);
        $vaga = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare(
            "SELECT exercicio_id, MAX(nota) AS nota
               FROM tentativas
              WHERE unidade_id = ? AND matricula = ?
                AND enviada_em IS NOT NULL AND nota IS NOT NULL
                AND exercicio_id IN ({$vaga})
              GROUP BY exercicio_id"
        );
        $stmt->execute(array_merge([$unidade['id'], $matricula], $ids));
        foreach ($stmt->fetchAll() as $t) {
            $notas[(int)$t['exercicio_id']] = (float)$t['nota'];
        }
    }

    // Uma linha da folha: o exercício e como ele foi.
    // 🔑 A nota vai CRUA, com a máxima do lado ("4,0 de 5"), e não
    // convertida. Quem lê a folha quer reconhecer a nota que o
    // aluno viu na tela dele; a conversão é assunto da média.
    $linhaDoExercicio = function (array $e) use ($notas): array {
        $id = (int)$e['id'];
        $fez = array_key_exists($id, $notas);
        return [
            'id'          => $id,
            'titulo'      => $e['titulo'],
            'nota'        => $fez ? $notas[$id] : null,
            'nota_maxima' => (float)$e['nota_maxima'],
            'respondeu'   => $fez,
        ];
    };

    // --- A folha, montada módulo a módulo ---------------------
    $saida = [];
    foreach ($modulos as $m) {
        $moduloId = (int)$m['id'];

        $doModulo = array_values(array_filter(
            $exercicios,
            fn(array $e) => (int)$e['modulo_id'] === $moduloId
        ));

        // As disciplinas deste módulo, na ordem da grade.
        $blocos = [];
        $soltos = [];
        foreach ($doModulo as $e) {
            $discId = $e['disciplina_id'] !== null ? (int)$e['disciplina_id'] : 0;
            if ($discId > 0) {
                if (!isset($blocos[$discId])) {
                    $blocos[$discId] = [
                        'id'         => $discId,
                        'titulo'     => $e['disciplina_titulo'],
                        'ordem'      => (int)$e['disciplina_ordem'],
                        'exercicios' => [],
                    ];
                }
                $blocos[$discId]['exercicios'][] = $e;
            } else {
                $soltos[] = $e;
            }
        }
        uasort($blocos, fn($a, $b) => [$a['ordem'], $a['titulo']] <=> [$b['ordem'], $b['titulo']]);

        $disciplinas = [];
        foreach ($blocos as $b) {
            $disciplinas[] = [
                'id'         => $b['id'],
                'titulo'     => $b['titulo'],
                'media'      => relatorios_media($b['exercicios'], $notas),
                'exercicios' => array_map($linhaDoExercicio, $b['exercicios']),
            ];
        }

        $saida[] = [
            'id'          => $moduloId,
            'ordem'       => (int)$m['ordem'],
            'titulo'      => $m['titulo'],
            'media'       => relatorios_media($doModulo, $notas),
            'disciplinas' => $disciplinas,
            // Os exercícios do módulo que não estão em disciplina
            // nenhuma. Eles CONTAM na média do módulo, então
            // escondê-los faria as contas não fecharem para quem
            // confere somando as disciplinas.
            'soltos'      => [
                'media'      => relatorios_media($soltos, $notas),
                'exercicios' => array_map($linhaDoExercicio, $soltos),
            ],
        ];
    }

    Http::json([
        'aluno' => [
            'matricula'    => $aluno['matricula'],
            'nome'         => $aluno['nome'],
            'turma'        => $aluno['turma_nome'],
            'data_entrada' => $aluno['data_entrada'] !== null ? (string)$aluno['data_entrada'] : null,
        ],
        'curso'   => ['id' => (int)$curso['id'], 'nome' => $curso['nome']],
        'unidade' => ['id' => (int)$unidade['id'], 'nome' => $unidade['nome']],
        'modulos' => $saida,
        'geral'   => relatorios_media($exercicios, $notas),
        'escala'  => RELATORIO_ESCALA,
        'total_exercicios' => count($exercicios),
        'gerado_em' => Trilha::hoje(),
    ]);
}


// ------------------------------------------------------------
// relatorios_media — A CONTA, num lugar só.
//
// Recebe os exercícios de um bloco e as melhores notas do aluno.
// Devolve ['media' => float|null, 'feitos' => int, 'total' => int].
//
// 🔥 O EXERCÍCIO NÃO RESPONDIDO ENTRA COMO ZERO (decisão dela).
// É por isso que o divisor é `count($exercicios)`, e não quantos
// o aluno respondeu.
//
// ⚠️ E CADA NOTA É CONVERTIDA PARA A ESCALA antes de somar. Um
// exercício de 5 pontos com nota 4 é 8,0 — não 4,0. Somar as
// notas cruas de exercícios que valem coisas diferentes é o erro
// clássico de boletim, e é invisível quando todos valem 10.
//
// Bloco sem exercício nenhum devolve média null (a tela mostra
// "—"). Zero seria mentira: não é que o aluno foi mal, é que não
// há o que medir.
// ------------------------------------------------------------
function relatorios_media(array $exercicios, array $notasDoAluno): array
{
    $total = count($exercicios);
    if ($total === 0) {
        return ['media' => null, 'feitos' => 0, 'total' => 0];
    }

    $soma   = 0.0;
    $feitos = 0;

    foreach ($exercicios as $e) {
        $id  = (int)$e['id'];
        $max = (float)$e['nota_maxima'];

        if (!array_key_exists($id, $notasDoAluno)) {
            continue;   // não respondeu = zero, e zero não soma nada
        }

        $feitos++;
        // Exercício com nota máxima zerada ou negativa seria um
        // cadastro estragado; contar como zero é melhor do que
        // dividir por zero e derrubar o boletim inteiro.
        if ($max > 0) {
            $soma += ($notasDoAluno[$id] / $max) * RELATORIO_ESCALA;
        }
    }

    return [
        'media'  => round($soma / $total, 2),
        'feitos' => $feitos,
        'total'  => $total,
    ];
}
