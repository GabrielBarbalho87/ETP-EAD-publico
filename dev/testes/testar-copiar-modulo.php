<?php
// ============================================================
// testar-copiar-modulo.php
//
// Confere, contra a API RODANDO, a CÓPIA DE UM MÓDULO INTEIRO
// para outra unidade: disciplinas, aulas, material de apoio,
// exercícios e o banco de questões.
//
// 🔑 O QUE ESTA BATERIA EXISTE PRA PEGAR:
// cópia errada quase nunca dá tela vermelha. Ela dá conteúdo
// silenciosamente torto na OUTRA unidade — a aula copiada ainda
// pendurada na disciplina da unidade de origem, a pergunta sem
// gabarito, o exercício voltando pra 1 tentativa. Ninguém vê no
// dia: vê o aluno, semanas depois.
//
// Por isso aqui quase nada é conferido pela resposta da API. O
// que vale é o que ficou GRAVADO NO BANCO da unidade de destino.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) backend/:  C:\xampp\php\php.exe ../dev/testes/testar-copiar-modulo.php
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';

const API = 'http://localhost:8000/api';

$ok = 0; $falhas = [];

function checar(string $oQue, bool $passou, string $detalhe = ''): void
{
    global $ok, $falhas;
    if ($passou) {
        $ok++;
        echo "  ok   {$oQue}\n";
    } else {
        $falhas[] = $oQue . ($detalhe !== '' ? "  -> {$detalhe}" : '');
        echo "  FALHOU  {$oQue}" . ($detalhe !== '' ? "  -> {$detalhe}" : '') . "\n";
    }
}

function titulo(string $t): void { echo "\n== {$t}\n"; }

function chamar(string $metodo, string $rota, ?array $corpo = null, ?string $token = null, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $cabecalhos = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) { $cabecalhos[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $cabecalhos[] = "{$k}: {$v}"; }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

/** Uma linha só do banco. */
function linha(PDO $pdo, string $sql, array $args = []): ?array
{
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $r = $st->fetch();
    return $r ?: null;
}

/** Várias linhas. */
function linhas(PDO $pdo, string $sql, array $args = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** Um número só. */
function conta(PDO $pdo, string $sql, array $args = []): int
{
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return (int)$st->fetchColumn();
}

echo "TESTE — COPIAR UM MODULO INTEIRO PARA OUTRA UNIDADE\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao — cursos proprios em DUAS unidades');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['tipo' => 'admin', 'usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

// ⚠️ X-Unidade-Id (numero) e nao X-Unidade (nome): nome com acento
// chega corrompido em cabecalho. O proprio Auth.php explica.
$cab1 = ['X-Unidade-Id' => '1'];   // origem
$cab2 = ['X-Unidade-Id' => '2'];   // destino

// ⚠️ Cursos proprios, apagados no fim. NUNCA mexer no conteudo de
// verdade da escola (mesma decisao das outras baterias).
//
// 🔑 O NOME E O MESMO NAS DUAS UNIDADES DE PROPOSITO: e assim que
// da pra testar a sugestao automatica do curso de destino.
$NOME = 'ZZ-TESTE-COPIA';
$pdo->exec("DELETE FROM cursos WHERE nome = '{$NOME}'");

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999901, $NOME]);
$cursoOrigem = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (2, ?, ?, 1)')
    ->execute([999902, $NOME]);
$cursoDestino = (int)$pdo->lastInsertId();

echo "  curso de origem  {$cursoOrigem} (unidade 1)\n";
echo "  curso de destino {$cursoDestino} (unidade 2)\n";

// Um curso a mais na unidade 3, com OUTRO nome — serve pra provar
// que a sugestao nao inventa par onde nao existe.
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (3, ?, ?, 1)')
    ->execute([999903, 'ZZ-TESTE-OUTRO-NOME']);
$cursoTerceiro = (int)$pdo->lastInsertId();


// ------------------------------------------------------------
titulo('1. Montar o modulo de origem, cheio');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/modulos', [
    'curso_id'   => $cursoOrigem,
    'titulo'     => 'Modulo de copia',
    'numero'     => 2,
    'descricao'  => 'descricao do modulo',
    'disciplina' => 'Anatomia',
    // 📌 09/09/2026 — o prazo do modulo. Um numero ESQUISITO de
    // proposito: 210 nao e o padrao de nenhuma posicao, entao se a
    // copia esquecer de levar o campo, o valor cai pra NULL e a
    // conferencia la embaixo pega.
    'dias_para_abrir' => 210,
], $tokenAdmin, $cab1);
checar('cria o modulo de origem', $s === 201 && !empty($r['id']), "status {$s}");
$moduloOrigem = (int)($r['id'] ?? 0);
$disc1        = (int)($r['disciplina_id'] ?? 0);

[$s, $r] = chamar('POST', '/disciplinas', [
    'modulo_id' => $moduloOrigem, 'titulo' => 'Biosseguranca',
], $tokenAdmin, $cab1);
$disc2 = (int)($r['id'] ?? 0);
checar('cria a 2a disciplina', $s === 201 && $disc2 > 0, "status {$s}");

// Duas aulas dentro de disciplina + uma SOLTA no modulo (o caso
// do conteudo anterior a 29/08/2026, que tem que continuar solto
// depois de copiado).
$aulas = [];
foreach ([
    ['Aula A', $disc1, 'dQw4w9WgXcQ', 600],
    ['Aula B', $disc2, 'abcdefghij1', 900],
    ['Aula solta', null, 'zyxwvutsrq2', null],
] as [$tit, $disc, $video, $dur]) {
    $corpo = [
        'modulo_id' => $moduloOrigem,
        'titulo'    => $tit,
        'video'     => $video,
        'descricao' => 'descricao da ' . $tit,
    ];
    if ($disc !== null) { $corpo['disciplina_id'] = $disc; }
    if ($dur !== null)  { $corpo['duracao_seg']   = $dur; }

    [$s, $r] = chamar('POST', '/aulas', $corpo, $tokenAdmin, $cab1);
    checar("cria a aula \"{$tit}\"", $s === 201 && !empty($r['id']), "status {$s}");
    $aulas[$tit] = (int)($r['id'] ?? 0);
}

// Material de apoio: um link na Aula A.
[$s, $r] = chamar('PUT', "/aulas/{$aulas['Aula A']}/materiais", [
    'materiais' => [
        ['tipo' => 'link', 'titulo' => 'Tabela de referencia', 'url' => 'https://gov.br/saude'],
    ],
], $tokenAdmin, $cab1);
checar('grava o material de apoio (link) na Aula A', $s === 200, "status {$s}");

// Um exercicio preso a Aula A, com regras que NAO sao o padrao —
// e justamente por isso servem de prova: se a copia perder as
// regras, elas voltam pro padrao e o teste percebe.
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id'               => $moduloOrigem,
    'aula_id'                 => $aulas['Aula A'],
    'titulo'                  => 'Quiz da aula A',
    'enunciado'               => 'responda com calma',
    'nota_maxima'             => 8,
    'tentativas_max'          => 2,
    'sorteio_qtd'             => 3,
    'embaralhar_alternativas' => 1,
], $tokenAdmin, $cab1);
checar('cria o exercicio', $s === 201 && !empty($r['id']), "status {$s}");
$exercicioOrigem = (int)($r['id'] ?? 0);

// Perguntas do exercicio (lista fixa).
[$s, $r] = chamar('PUT', "/exercicios/{$exercicioOrigem}/questoes", [
    'questoes' => [[
        'enunciado'    => 'Pergunta fixa do quiz',
        'alternativas' => [
            ['texto' => 'errada', 'correta' => 0],
            ['texto' => 'CERTA',  'correta' => 1],
        ],
    ]],
], $tokenAdmin, $cab1);
checar('grava a pergunta do quiz', $s === 200, "status {$s}");

// Banco de questoes do modulo: uma da Aula A, uma geral.
[$s, $r] = chamar('PUT', "/modulos/{$moduloOrigem}/banco", [
    'questoes' => [
        [
            'enunciado'    => 'Pergunta do banco, da aula A',
            'aula_id'      => $aulas['Aula A'],
            'assunto'      => 'Anatomia',
            'alternativas' => [
                ['texto' => 'errada A', 'correta' => 0],
                ['texto' => 'CERTA A',  'correta' => 1],
                ['texto' => 'errada B', 'correta' => 0],
            ],
        ],
        [
            'enunciado'    => 'Pergunta geral do modulo',
            'alternativas' => [
                ['texto' => 'nao',  'correta' => 0],
                ['texto' => 'SIM',  'correta' => 1],
            ],
        ],
    ],
], $tokenAdmin, $cab1);
checar('grava o banco de questoes do modulo', $s === 200, "status {$s}");

// 🔑 Uma pergunta APOSENTADA (ativo = 0), escrita direto no banco:
// a API nao tem rota pra criar assim, e e exatamente o caso que a
// copia NAO pode levar.
$pdo->prepare(
    'INSERT INTO questoes (modulo_id, aula_id, ordem, enunciado, tipo, peso, ativo)
          VALUES (?, NULL, 99, ?, "unica", 1.00, 0)'
)->execute([$moduloOrigem, 'PERGUNTA APOSENTADA']);
$questaoMorta = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO alternativas (questao_id, ordem, texto, correta) VALUES (?, 1, "x", 1)')
    ->execute([$questaoMorta]);

// 🔑 E uma marca de ALUNO na origem: progresso numa aula. Nada
// disso pode aparecer do outro lado.
$pdo->prepare(
    'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida,
                                 segundos_assistidos, posicao_seg, atualizado_em)
          VALUES (?, 1, "9998", 1, 600, 600, NOW())
     ON DUPLICATE KEY UPDATE concluida = 1'
)->execute([$aulas['Aula A']]);


// ------------------------------------------------------------
titulo('2. GET /destinos — pra onde da pra copiar');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/modulos/{$moduloOrigem}/destinos", null, $tokenAdmin, $cab1);
checar('a consulta responde', $s === 200, "status {$s}");
checar('nao oferece a propria unidade como destino',
    !in_array(1, array_column($r['destinos'] ?? [], 'unidadeId'), true));

$destino2 = null;
foreach ($r['destinos'] ?? [] as $d) {
    if ((int)$d['unidadeId'] === 2) { $destino2 = $d; }
}
checar('a unidade 2 aparece como destino', $destino2 !== null);
checar('e ja sugere o curso de MESMO NOME de la',
    (int)($destino2['cursoSugerido'] ?? 0) === $cursoDestino,
    'sugeriu ' . var_export($destino2['cursoSugerido'] ?? null, true));
// ⚠️ array_key_exists, e NAO "?? 'x'": o ?? trata null como "nao
// veio", entao a comparacao com null NUNCA daria certo. Esta
// mesma pegadinha ja custou rodadas na copia de apostilas.
checar('avisa que ainda NAO existe modulo igual la',
    array_key_exists('jaExiste', $destino2) && $destino2['jaExiste'] === null,
    var_export($destino2['jaExiste'] ?? 'ausente', true));

$destino3 = null;
foreach ($r['destinos'] ?? [] as $d) {
    if ((int)$d['unidadeId'] === 3) { $destino3 = $d; }
}
checar('na unidade sem curso de mesmo nome, nao inventa sugestao',
    $destino3 === null || ($destino3['cursoSugerido'] ?? null) === null,
    'sugeriu ' . var_export($destino3['cursoSugerido'] ?? null, true));

// O resumo que a tela mostra antes de copiar.
checar('o resumo conta 2 disciplinas', (int)($r['resumo']['disciplinas'] ?? 0) === 2,
    ($r['resumo']['disciplinas'] ?? '?') . '');
checar('o resumo conta 3 aulas', (int)($r['resumo']['aulas'] ?? 0) === 3,
    ($r['resumo']['aulas'] ?? '?') . '');
checar('o resumo conta 1 material', (int)($r['resumo']['materiais'] ?? 0) === 1,
    ($r['resumo']['materiais'] ?? '?') . '');
checar('o resumo conta 1 exercicio', (int)($r['resumo']['exercicios'] ?? 0) === 1,
    ($r['resumo']['exercicios'] ?? '?') . '');
// 3 perguntas ativas (1 do quiz + 2 do banco). A aposentada NAO conta.
checar('o resumo conta 3 perguntas e IGNORA a aposentada',
    (int)($r['resumo']['questoes'] ?? 0) === 3, ($r['resumo']['questoes'] ?? '?') . '');

// 🔒 O porteiro: admin operando a unidade 2 nao alcanca este modulo.
[$s, $r2] = chamar('GET', "/modulos/{$moduloOrigem}/destinos", null, $tokenAdmin, $cab2);
checar('🔒 modulo de outra unidade nao e alcancavel', $s === 404, "status {$s}");


// ------------------------------------------------------------
titulo('3. A COPIA');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 2, 'cursoId' => $cursoDestino]],
], $tokenAdmin, $cab1);
checar('a copia responde 200', $s === 200, "status {$s}");

$res = $r['resultados'][0] ?? [];
checar('e diz que criou', !empty($res['criado']), json_encode($res, JSON_UNESCAPED_UNICODE));
$moduloCopia = (int)($res['moduloId'] ?? 0);
checar('devolvendo o numero do modulo novo', $moduloCopia > 0);
if ($moduloCopia <= 0) { exit("\nSem modulo copiado, nao da pra conferir o resto.\n"); }


// ------------------------------------------------------------
titulo('4. O QUE FICOU GRAVADO NA UNIDADE 2 (o que realmente importa)');
// ------------------------------------------------------------
$mod = linha($pdo, 'SELECT * FROM modulos WHERE id = ?', [$moduloCopia]);
checar('o modulo novo nasceu no curso de destino',
    (int)($mod['curso_id'] ?? 0) === $cursoDestino);
checar('com o mesmo titulo', ($mod['titulo'] ?? '') === 'Modulo de copia');
checar('com o mesmo numero (faz parte do nome que o aluno le)',
    (int)($mod['numero'] ?? 0) === 2, ($mod['numero'] ?? '?') . '');
checar('com a mesma descricao', ($mod['descricao'] ?? '') === 'descricao do modulo');
// 📌 09/09/2026 — O PRAZO VEM JUNTO. Copiar modulo entre unidades
// e copiar o mesmo curso: o calendario dele e parte do conteudo,
// tanto quanto as aulas. Sem isto a unidade de destino receberia o
// modulo com o prazo em branco e ninguem perceberia — o cadeado
// so erraria meses depois, na data de abrir.
checar('🔑 e com o MESMO prazo de abertura (09/09/2026)',
    (int)($mod['dias_para_abrir'] ?? -1) === 210,
    'veio ' . var_export($mod['dias_para_abrir'] ?? null, true));

// --- disciplinas ---
$discs = linhas($pdo,
    'SELECT * FROM disciplinas WHERE modulo_id = ? ORDER BY ordem, id', [$moduloCopia]);
checar('as 2 disciplinas vieram', count($discs) === 2, count($discs) . '');
checar('na mesma ordem', ($discs[0]['titulo'] ?? '') === 'Anatomia'
    && ($discs[1]['titulo'] ?? '') === 'Biosseguranca');
// 🔒 A ordem e o que sustenta o cadeado: se ela virasse 1,1 as
// duas disciplinas abririam juntas na unidade nova.
checar('🔒 com a ORDEM preservada (1 e 2) — e ela que trava o cadeado',
    (int)($discs[0]['ordem'] ?? 0) === 1 && (int)($discs[1]['ordem'] ?? 0) === 2,
    ($discs[0]['ordem'] ?? '?') . ',' . ($discs[1]['ordem'] ?? '?'));

$discCopia1 = (int)$discs[0]['id'];
$discCopia2 = (int)$discs[1]['id'];
checar('e sao disciplinas NOVAS, nao as da origem',
    $discCopia1 !== $disc1 && $discCopia2 !== $disc2);

// --- aulas ---
$aulasCopia = linhas($pdo,
    'SELECT * FROM aulas WHERE modulo_id = ? ORDER BY ordem, id', [$moduloCopia]);
checar('as 3 aulas vieram', count($aulasCopia) === 3, count($aulasCopia) . '');

$porTitulo = [];
foreach ($aulasCopia as $a) { $porTitulo[$a['titulo']] = $a; }

checar('a Aula A veio com o video certo',
    ($porTitulo['Aula A']['video_id'] ?? '') === 'dQw4w9WgXcQ');
checar('e com a duracao',
    (int)($porTitulo['Aula A']['duracao_seg'] ?? 0) === 600);

// 🔑 A ARMADILHA PRINCIPAL DA COPIA: a aula copiada apontando
// ainda pra disciplina da unidade de ORIGEM. Ninguem ve isso na
// tela do dia — ve o aluno, quando o cadeado libera errado.
checar('🔑 a Aula A esta na disciplina NOVA (nao na da origem)',
    (int)($porTitulo['Aula A']['disciplina_id'] ?? 0) === $discCopia1,
    'aponta pra ' . var_export($porTitulo['Aula A']['disciplina_id'] ?? null, true));
checar('🔑 a Aula B tambem', (int)($porTitulo['Aula B']['disciplina_id'] ?? 0) === $discCopia2);
// ⚠️ Comparacao direta, sem "??" — ver a nota na secao 2.
checar('a aula SOLTA continua solta (sem disciplina)',
    $porTitulo['Aula solta']['disciplina_id'] === null,
    var_export($porTitulo['Aula solta']['disciplina_id'], true));

// --- material de apoio ---
$mats = linhas($pdo,
    'SELECT * FROM aula_materiais WHERE aula_id = ?', [(int)$porTitulo['Aula A']['id']]);
checar('o material de apoio veio junto', count($mats) === 1, count($mats) . '');
checar('com o link certo', ($mats[0]['url'] ?? '') === 'https://gov.br/saude');

// --- exercicio ---
$ex = linha($pdo, 'SELECT * FROM exercicios WHERE modulo_id = ?', [$moduloCopia]);
checar('o exercicio veio', $ex !== null);
checar('preso a AULA NOVA, nao a da origem',
    (int)($ex['aula_id'] ?? 0) === (int)$porTitulo['Aula A']['id'],
    'aponta pra ' . var_export($ex['aula_id'] ?? null, true));
// Estas tres sao regras que voltam pro padrao se a copia esquecer
// de leva-las — e o padrao e diferente do que foi cadastrado.
checar('com as 2 tentativas (o padrao seria 1)',
    (int)($ex['tentativas_max'] ?? 0) === 2, ($ex['tentativas_max'] ?? '?') . '');
checar('com o sorteio de 3 (o padrao seria 0)',
    (int)($ex['sorteio_qtd'] ?? 0) === 3, ($ex['sorteio_qtd'] ?? '?') . '');
checar('e com a nota maxima 8 (o padrao seria 10)',
    (float)($ex['nota_maxima'] ?? 0) === 8.0, ($ex['nota_maxima'] ?? '?') . '');

// --- perguntas ---
$qBanco = linhas($pdo,
    'SELECT * FROM questoes WHERE modulo_id = ? ORDER BY id', [$moduloCopia]);
checar('as 2 perguntas do banco vieram', count($qBanco) === 2, count($qBanco) . '');

$qQuiz = linhas($pdo,
    'SELECT * FROM questoes WHERE exercicio_id = ? ORDER BY id', [(int)$ex['id']]);
checar('e a pergunta do quiz tambem', count($qQuiz) === 1, count($qQuiz) . '');

// 🔑 A aposentada NAO pode ter vindo.
checar('🔑 a pergunta APOSENTADA nao foi copiada',
    conta($pdo, 'SELECT COUNT(*) FROM questoes WHERE modulo_id = ? AND enunciado = ?',
        [$moduloCopia, 'PERGUNTA APOSENTADA']) === 0);

// A pergunta do banco que era da Aula A tem que apontar pra aula nova.
$daAula = null;
foreach ($qBanco as $q) {
    if ($q['enunciado'] === 'Pergunta do banco, da aula A') { $daAula = $q; }
}
checar('a pergunta do banco ligada a aula aponta pra AULA NOVA',
    (int)($daAula['aula_id'] ?? 0) === (int)$porTitulo['Aula A']['id'],
    'aponta pra ' . var_export($daAula['aula_id'] ?? null, true));
checar('e manteve o assunto', ($daAula['assunto'] ?? '') === 'Anatomia');

// --- alternativas e gabarito ---
$alts = linhas($pdo,
    'SELECT * FROM alternativas WHERE questao_id = ? ORDER BY ordem', [(int)$daAula['id']]);
checar('as 3 alternativas vieram', count($alts) === 3, count($alts) . '');
// 🔒 Sem o gabarito, TODO aluno erra a pergunta e ninguem entende
// por que. E o campo mais facil de perder numa copia.
$certas = array_values(array_filter($alts, fn($a) => (int)$a['correta'] === 1));
checar('🔒 com EXATAMENTE uma marcada como certa', count($certas) === 1, count($certas) . '');
checar('🔒 e e a alternativa certa mesmo', ($certas[0]['texto'] ?? '') === 'CERTA A');


// ------------------------------------------------------------
titulo('5. O QUE NAO PODE TER VINDO (o que e do aluno)');
// ------------------------------------------------------------
$idsCopia = array_column($aulasCopia, 'id');
$marcas   = implode(',', array_fill(0, count($idsCopia), '?'));
checar('🚫 nenhum progresso de aluno foi copiado',
    conta($pdo, "SELECT COUNT(*) FROM aula_progresso WHERE aula_id IN ({$marcas})", $idsCopia) === 0);
checar('🚫 nenhuma tentativa de aluno foi copiada',
    conta($pdo, 'SELECT COUNT(*) FROM tentativas WHERE exercicio_id = ?', [(int)$ex['id']]) === 0);
checar('🚫 nenhuma liberacao manual foi copiada',
    conta($pdo, 'SELECT COUNT(*) FROM modulo_liberacoes WHERE modulo_id = ?', [$moduloCopia]) === 0);
// E o progresso da ORIGEM continua onde estava.
checar('e o progresso da origem continua intacto',
    conta($pdo, 'SELECT COUNT(*) FROM aula_progresso WHERE aula_id = ?',
        [$aulas['Aula A']]) === 1);


// ------------------------------------------------------------
titulo('6. AS UNIDADES FICAM INDEPENDENTES (a decisao dela)');
// ------------------------------------------------------------
$pdo->prepare('UPDATE aulas SET titulo = ? WHERE id = ?')
    ->execute(['Aula A EDITADA NA COPIA', (int)$porTitulo['Aula A']['id']]);

$origemAgora = linha($pdo, 'SELECT titulo FROM aulas WHERE id = ?', [$aulas['Aula A']]);
checar('mexer na copia NAO mexe na origem',
    ($origemAgora['titulo'] ?? '') === 'Aula A', $origemAgora['titulo'] ?? '?');


// ------------------------------------------------------------
titulo('7. AS RECUSAS');
// ------------------------------------------------------------
// Copiar de novo: nao pode criar repetido.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 2, 'cursoId' => $cursoDestino]],
], $tokenAdmin, $cab1);
$res = $r['resultados'][0] ?? [];
checar('copiar 2x nao cria repetido', empty($res['criado']), json_encode($res, JSON_UNESCAPED_UNICODE));
checar('e explica o motivo em portugues',
    stripos((string)($res['motivo'] ?? ''), 'existe') !== false, $res['motivo'] ?? '?');
checar('continua existindo UM modulo so no destino',
    conta($pdo, 'SELECT COUNT(*) FROM modulos WHERE curso_id = ?', [$cursoDestino]) === 1);

// 🔒 Curso que NAO e da unidade de destino.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 2, 'cursoId' => $cursoTerceiro]],
], $tokenAdmin, $cab1);
$res = $r['resultados'][0] ?? [];
checar('🔒 curso de OUTRA unidade e recusado', empty($res['criado']),
    json_encode($res, JSON_UNESCAPED_UNICODE));
checar('e nada foi criado no curso da unidade 3',
    conta($pdo, 'SELECT COUNT(*) FROM modulos WHERE curso_id = ?', [$cursoTerceiro]) === 0);

// Copiar pra propria unidade.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 1, 'cursoId' => $cursoOrigem]],
], $tokenAdmin, $cab1);
$res = $r['resultados'][0] ?? [];
checar('copiar pra propria unidade e recusado', empty($res['criado']),
    json_encode($res, JSON_UNESCAPED_UNICODE));
checar('e o curso de origem continua com 1 modulo so',
    conta($pdo, 'SELECT COUNT(*) FROM modulos WHERE curso_id = ?', [$cursoOrigem]) === 1);

// Unidade que nao existe.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 987, 'cursoId' => $cursoDestino]],
], $tokenAdmin, $cab1);
$res = $r['resultados'][0] ?? [];
checar('unidade inexistente e recusada', empty($res['criado']),
    json_encode($res, JSON_UNESCAPED_UNICODE));

// Lista vazia.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", ['destinos' => []], $tokenAdmin, $cab1);
checar('sem destino nenhum, pede pra escolher', $s === 400, "status {$s}");

// 🔒 Modulo de outra unidade nao pode ser a origem.
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 1, 'cursoId' => $cursoOrigem]],
], $tokenAdmin, $cab2);
checar('🔒 nao da pra copiar modulo de unidade que nao e a sua', $s === 404, "status {$s}");

// 🔒 Sem cracha nenhum.
[$s, $r] = chamar('GET', "/modulos/{$moduloOrigem}/destinos");
checar('🔒 sem login, a consulta e recusada', $s === 401, "status {$s}");
[$s, $r] = chamar('POST', "/modulos/{$moduloOrigem}/copiar", [
    'destinos' => [['unidadeId' => 2, 'cursoId' => $cursoDestino]],
]);
checar('🔒 sem login, a copia e recusada', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('8. DEPOIS DE COPIADO, o destino avisa que ja existe');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/modulos/{$moduloOrigem}/destinos", null, $tokenAdmin, $cab1);
$destino2 = null;
foreach ($r['destinos'] ?? [] as $d) {
    if ((int)$d['unidadeId'] === 2) { $destino2 = $d; }
}
checar('agora a unidade 2 avisa "ja existe"',
    (int)($destino2['jaExiste'] ?? 0) === $moduloCopia,
    var_export($destino2['jaExiste'] ?? null, true));


// ------------------------------------------------------------
titulo('Limpeza');
// ------------------------------------------------------------
// Apagar os cursos leva modulos, disciplinas, aulas, exercicios e
// perguntas junto (ON DELETE CASCADE no schema).
$pdo->prepare('DELETE FROM aula_progresso WHERE matricula = "9998"')->execute();
$pdo->exec("DELETE FROM cursos WHERE nome = '{$NOME}' OR nome = 'ZZ-TESTE-OUTRO-NOME'");
echo "  cursos de teste apagados\n";


// ------------------------------------------------------------
echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSOU: {$ok}\n";
if ($falhas) {
    echo "FALHOU: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
