<?php
// ============================================================
// testar-relatorio-de-notas.php
//
// Confere, contra a API RODANDO, o BOLETIM DA TURMA
// (pedido dela em 01/09/2026c).
//
// AS REGRAS QUE ESTE ARQUIVO EXISTE PRA PROTEGER:
//
//  1) 🔥 EXERCICIO NAO RESPONDIDO CONTA COMO ZERO. Decisao dela.
//     O divisor da media e o TOTAL de exercicios do bloco, nao
//     quantos o aluno respondeu. Quem fez 1 de 5 e tirou 10
//     aparece com 2,0.
//
//  2) 🔥 A NOTA E NORMALIZADA PARA 0-10 ANTES DE ENTRAR NA MEDIA.
//     Um exercicio de 5 pontos com nota 4 vale 8,0. Somar notas
//     cruas de exercicios que valem coisas diferentes e o erro
//     classico de boletim — e e INVISIVEL quando todos valem 10,
//     que e o caso de quase todo o conteudo da escola hoje. Por
//     isso este teste cria de proposito um exercicio de 5.
//
//  3) A nota que vale e a MELHOR tentativa (mesma regra da tela
//     de notas de exercicio — se as duas discordassem, a escola
//     veria 8,0 numa tela e 6,0 na outra pro mesmo aluno).
//
//  4) So QUIZ entra na conta. O tipo 'envio' esta em stand-by;
//     conta-lo daria zero pra turma inteira num exercicio que
//     ninguem pode responder.
//
//  5) Exercicio DESLIGADO nao pode continuar dando zero.
//
// 🔒 O QUE ISTO EXISTE PRA PEGAR: boletim errado nao da tela
// vermelha. Da nota errada num papel que a escola arquiva e
// entrega pro aluno. Por isso o teste confere OS NUMEROS, um por
// um, contra contas feitas a mao aqui embaixo.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-relatorio-de-notas.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-BOLETIM) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API   = 'http://localhost:8000/api';
const MAT_A = '9971';   // fez tudo
const MAT_B = '9972';   // fez pela metade  <- o coracao do teste
const MAT_C = '9973';   // nao fez nada
const MAT_D = '9974';   // de OUTRA turma

const TURMA_X = 997001;
const TURMA_Y = 997002;

$ok = 0; $falhas = [];

function checar(string $oQue, bool $passou, string $detalhe = ''): void
{
    global $ok, $falhas;
    if ($passou) { $ok++; echo "  ok   {$oQue}\n"; }
    else {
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
        CURLOPT_TIMEOUT        => 20,
    ]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

echo str_repeat('=', 62) . "\n";
echo "TESTE — O BOLETIM DA TURMA (relatorio de notas)\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-BOLETIM'");
foreach ([MAT_A, MAT_B, MAT_C, MAT_D] as $m) {
    $pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([$m]);
}

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999992, 'ZZ-TESTE-BOLETIM']);
$cursoId = (int)$pdo->lastInsertId();

// ---- O CENARIO, montado a mao pra as contas serem conferiveis ----
//
//  MODULO 1
//    Disciplina "Anatomia"
//       aula 1  -> exercicio EX1  (vale 10)
//       aula 2  -> exercicio EX2  (vale  5)   <- o que pega o bug
//    exercicio solto do modulo   EX3  (vale 10)
//
//  MODULO 2
//    (sem exercicio nenhum)  <- tem que dar "—", nao zero
//
$mod = [];
for ($i = 1; $i <= 2; $i++) {
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, ?, ?, ?, 1)')
        ->execute([$cursoId, $i, $i, "Modulo {$i}"]);
    $mod[$i] = (int)$pdo->lastInsertId();
}

$pdo->prepare('INSERT INTO disciplinas (modulo_id, titulo, ordem, ativo) VALUES (?, ?, 1, 1)')
    ->execute([$mod[1], 'Anatomia']);
$discId = (int)$pdo->lastInsertId();

$aula = [];
for ($i = 1; $i <= 2; $i++) {
    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, disciplina_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
    )->execute([$mod[1], $discId, $i, "Aula {$i}", 'youtube', 'M7lc1UVf-VE', 600]);
    $aula[$i] = (int)$pdo->lastInsertId();
}

function criarExercicio(PDO $pdo, int $moduloId, ?int $aulaId, string $titulo, float $max, string $tipo = 'quiz', int $ativo = 1): int
{
    $pdo->prepare(
        'INSERT INTO exercicios (modulo_id, aula_id, tipo, titulo, nota_maxima, tentativas_max, ativo)
         VALUES (?, ?, ?, ?, ?, 2, ?)'
    )->execute([$moduloId, $aulaId, $tipo, $titulo, $max, $ativo]);
    return (int)$pdo->lastInsertId();
}

$ex1 = criarExercicio($pdo, $mod[1], $aula[1], 'EX1 vale 10', 10);
$ex2 = criarExercicio($pdo, $mod[1], $aula[2], 'EX2 vale 5',   5);
$ex3 = criarExercicio($pdo, $mod[1], null,     'EX3 solto',   10);

function alunoNoEad(PDO $pdo, string $mat, string $nome, int $cursoId, ?int $turmaId, ?string $turmaNome): void
{
    $pdo->prepare(
        'INSERT INTO alunos (unidade_id, matricula, nome, curso_id, turma_id, turma_nome, data_entrada, primeiro_acesso)
              VALUES (1, ?, ?, ?, ?, ?, CURDATE(), NOW())
         ON DUPLICATE KEY UPDATE nome = VALUES(nome), curso_id = VALUES(curso_id),
                                 turma_id = VALUES(turma_id), turma_nome = VALUES(turma_nome)'
    )->execute([$mat, $nome, $cursoId, $turmaId, $turmaNome]);
}

alunoNoEad($pdo, MAT_A, 'Ana Fez Tudo',      $cursoId, TURMA_X, 'ZZ Boletim 2026.1');
alunoNoEad($pdo, MAT_B, 'Bia Fez Metade',    $cursoId, TURMA_X, 'ZZ Boletim 2026.1');
alunoNoEad($pdo, MAT_C, 'Caio Nao Fez Nada', $cursoId, TURMA_X, 'ZZ Boletim 2026.1');
alunoNoEad($pdo, MAT_D, 'Duda Outra Turma',  $cursoId, TURMA_Y, 'ZZ Boletim 2026.2');

/** Grava uma tentativa enviada, com nota. */
function responder(PDO $pdo, int $exercicioId, string $mat, string $nome, float $nota, int $numero = 1): void
{
    $pdo->prepare(
        'INSERT INTO tentativas (exercicio_id, unidade_id, matricula, aluno_nome, numero, enviada_em, nota)
              VALUES (?, 1, ?, ?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE nota = VALUES(nota), enviada_em = NOW()'
    )->execute([$exercicioId, $mat, $nome, $numero, $nota]);
}

// ---- AS NOTAS DO CENARIO (as contas estao ao lado) ----
// ANA: EX1=10/10, EX2=4/5, EX3=8/10
//      normalizado: 10 · 8 · 8   -> modulo 1 = 26/3 = 8,67
//      disciplina Anatomia (EX1,EX2) = (10+8)/2 = 9,00
//      soltos do modulo 1 (EX3)      = 8,00
responder($pdo, $ex1, MAT_A, 'Ana Fez Tudo', 10);
responder($pdo, $ex2, MAT_A, 'Ana Fez Tudo',  4);
responder($pdo, $ex3, MAT_A, 'Ana Fez Tudo',  8);

// BIA: so o EX1, e tirou 10.  <- O CORACAO DO TESTE
//      normalizado: 10 · 0 · 0  -> modulo 1 = 10/3 = 3,33
//      disciplina Anatomia = (10+0)/2 = 5,00
//      soltos = 0,00
responder($pdo, $ex1, MAT_B, 'Bia Fez Metade', 10);

// CAIO: nada. Tudo zero.

// DUDA (outra turma): tirou 10 em tudo — nao pode aparecer no
// boletim da turma X, nem puxar media nenhuma.
responder($pdo, $ex1, MAT_D, 'Duda Outra Turma', 10);
responder($pdo, $ex2, MAT_D, 'Duda Outra Turma',  5);
responder($pdo, $ex3, MAT_D, 'Duda Outra Turma', 10);

echo "  curso {$cursoId} — modulos " . implode(', ', $mod) . " — disciplina {$discId}\n";

/** Acha a linha de um aluno no boletim. */
function linha(array $r, string $mat): ?array
{
    foreach ($r['alunos'] ?? [] as $a) {
        if ($a['matricula'] === $mat) return $a;
    }
    return null;
}

/** Compara float com folga, pra ponto flutuante nao derrubar teste. */
function perto($a, $b): bool
{
    return $a !== null && abs((float)$a - (float)$b) < 0.005;
}


// ============================================================
titulo('1. As turmas do curso');
// ============================================================
[$s, $r] = chamar('GET', '/relatorios/turmas?curso_id=' . $cursoId, null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");

$porId = [];
foreach ($r['turmas'] ?? [] as $t) { $porId[(int)$t['turma_id']] = $t; }
checar('a turma X aparece com 3 alunos',
    (int)($porId[TURMA_X]['alunos'] ?? 0) === 3, 'contou: ' . ($porId[TURMA_X]['alunos'] ?? '?'));
checar('a turma Y aparece com 1',
    (int)($porId[TURMA_Y]['alunos'] ?? 0) === 1);
checar('nao inventou uma turma "sem turma" (todos tem turma)',
    !isset($porId[0]));

[$s] = chamar('GET', '/relatorios/turmas?curso_id=' . $cursoId);
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");
[$s] = chamar('GET', '/relatorios/turmas', null, $tokenAdmin, $cab);
checar('🔒 sem curso, recusa', $s === 400, "status {$s}");


// ============================================================
titulo('2. O boletim da turma X');
// ============================================================
[$s, $r] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");
checar('vieram os 3 alunos da turma X', count($r['alunos'] ?? []) === 3,
    'vieram: ' . count($r['alunos'] ?? []));
checar('🔒 a aluna da OUTRA turma NAO entrou', linha($r, MAT_D) === null);
checar('o cabecalho traz o nome da turma',
    ($r['turma']['turma_nome'] ?? '') === 'ZZ Boletim 2026.1');
checar('e o total de exercicios do curso', (int)($r['total_exercicios'] ?? 0) === 3);
checar('os 2 modulos aparecem', count($r['modulos'] ?? []) === 2);
checar('a disciplina aparece', count($r['disciplinas'] ?? []) === 1);
checar('  e a disciplina sabe de que modulo e',
    (int)($r['disciplinas'][0]['modulo_id'] ?? 0) === $mod[1]);


// ============================================================
titulo('3. 🔥 A NORMALIZACAO — o exercicio de 5 pontos');
// ============================================================
// ANA: EX1 10/10, EX2 4/5, EX3 8/10.
// Normalizado da 10 · 8 · 8. Media do modulo 1 = 26/3 = 8,67.
//
// 🪤 SEM normalizar, a conta seria (10+4+8)/3 = 7,33. As duas
// passam despercebidas se todo exercicio valer 10 — por isso o
// EX2 vale 5 neste teste.
$a = linha($r, MAT_A);
checar('a Ana existe no boletim', $a !== null);
checar('🔥 media do Modulo 1 = 8,67 (e NAO 7,33, que seria sem normalizar)',
    perto($a['modulos'][$mod[1]]['media'] ?? null, 8.67),
    'veio: ' . var_export($a['modulos'][$mod[1]]['media'] ?? null, true));
checar('  e ela consta como tendo feito 3 de 3',
    (int)($a['modulos'][$mod[1]]['feitos'] ?? 0) === 3
    && (int)($a['modulos'][$mod[1]]['total'] ?? 0) === 3);
checar('media da disciplina Anatomia = 9,00  ((10+8)/2)',
    perto($a['disciplinas'][$discId]['media'] ?? null, 9.00),
    'veio: ' . var_export($a['disciplinas'][$discId]['media'] ?? null, true));
checar('media dos soltos do Modulo 1 = 8,00',
    perto($a['soltos'][$mod[1]]['media'] ?? null, 8.00));
checar('media geral = 8,67 (os 3 exercicios do curso)',
    perto($a['geral']['media'] ?? null, 8.67));


// ============================================================
titulo('4. 🔥 QUEM NAO RESPONDEU LEVA ZERO (a decisao dela)');
// ============================================================
// BIA fez SO o EX1 e tirou 10.
//   media do modulo 1 = (10 + 0 + 0)/3 = 3,33
// 🪤 Se o nao-respondido ficasse de fora da media, daria 10,00 —
// que foi exatamente a opcao que ela NAO escolheu.
$b = linha($r, MAT_B);
checar('a Bia existe no boletim', $b !== null);
checar('🔥 media do Modulo 1 = 3,33 (e NAO 10,00)',
    perto($b['modulos'][$mod[1]]['media'] ?? null, 3.33),
    'veio: ' . var_export($b['modulos'][$mod[1]]['media'] ?? null, true));
checar('🔑 e o boletim diz que ela fez 1 de 3',
    (int)($b['modulos'][$mod[1]]['feitos'] ?? 0) === 1
    && (int)($b['modulos'][$mod[1]]['total'] ?? 0) === 3,
    'feitos: ' . ($b['modulos'][$mod[1]]['feitos'] ?? '?'));
checar('media da disciplina = 5,00  ((10+0)/2)',
    perto($b['disciplinas'][$discId]['media'] ?? null, 5.00));
checar('media dos soltos = 0,00 (nao fez o EX3)',
    perto($b['soltos'][$mod[1]]['media'] ?? null, 0.00));

// CAIO nao fez nada: zero em tudo, mas PRESENTE na folha.
$c = linha($r, MAT_C);
checar('o Caio aparece no boletim mesmo sem ter feito nada', $c !== null);
checar('  com media 0,00 no Modulo 1',
    perto($c['modulos'][$mod[1]]['media'] ?? null, 0.00));
checar('  e "0 de 3" do lado, pra escola ver que e falta de entrega',
    (int)($c['modulos'][$mod[1]]['feitos'] ?? 0) === 0);


// ============================================================
titulo('5. MODULO SEM EXERCICIO da "—", nunca zero');
// ============================================================
// 🔑 Zero diria "o aluno foi mal". A verdade e que nao ha o que
// medir — e as duas coisas levam a escola a decisoes diferentes.
foreach ([MAT_A => 'Ana', MAT_B => 'Bia', MAT_C => 'Caio'] as $mat => $nome) {
    $al = linha($r, $mat);
    checar("o Modulo 2 (sem exercicio) da media NULA para a {$nome}",
        array_key_exists('media', $al['modulos'][$mod[2]])
        && $al['modulos'][$mod[2]]['media'] === null,
        'veio: ' . var_export($al['modulos'][$mod[2]]['media'] ?? 'ausente', true));
}
checar('  e o modulo 2 informa 0 exercicios',
    (int)($r['modulos'][1]['exercicios'] ?? -1) === 0);


// ============================================================
titulo('6. O QUE NAO PODE ENTRAR NA CONTA');
// ============================================================
// (a) Exercicio DESLIGADO nao pode continuar dando zero.
$exDesligado = criarExercicio($pdo, $mod[1], null, 'EX4 desligado', 10, 'quiz', 0);
[$s, $r2] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('exercicio DESLIGADO nao entra no total', (int)($r2['total_exercicios'] ?? 0) === 3,
    'total: ' . ($r2['total_exercicios'] ?? '?'));
checar('  e a media da Ana nao mudou', perto(linha($r2, MAT_A)['geral']['media'] ?? null, 8.67));

// (b) Exercicio de ENVIO (fase em stand-by) tambem nao.
$exEnvio = criarExercicio($pdo, $mod[1], null, 'EX5 envio', 10, 'envio');
[$s, $r3] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('exercicio de ENVIO nao entra no total', (int)($r3['total_exercicios'] ?? 0) === 3,
    'total: ' . ($r3['total_exercicios'] ?? '?'));
checar('  e a media da Bia nao caiu por causa dele',
    perto(linha($r3, MAT_B)['modulos'][$mod[1]]['media'] ?? null, 3.33));

$pdo->prepare('DELETE FROM exercicios WHERE id IN (?, ?)')->execute([$exDesligado, $exEnvio]);


// ============================================================
titulo('7. A MELHOR TENTATIVA E QUE VALE');
// ============================================================
// A Bia refaz o EX1 e tira 4. A nota dela nao pode CAIR — a regra
// da escola e a melhor das tentativas, igual a tela de notas.
responder($pdo, $ex1, MAT_B, 'Bia Fez Metade', 4, 2);
[$s, $r4] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('refazer e tirar MENOS nao derruba a media (vale a melhor)',
    perto(linha($r4, MAT_B)['modulos'][$mod[1]]['media'] ?? null, 3.33),
    'veio: ' . var_export(linha($r4, MAT_B)['modulos'][$mod[1]]['media'] ?? null, true));

// E uma tentativa AINDA EM ABERTO (sem enviada_em) nao conta.
$pdo->prepare(
    'INSERT INTO tentativas (exercicio_id, unidade_id, matricula, aluno_nome, numero, enviada_em, nota)
          VALUES (?, 1, ?, ?, 9, NULL, 10)'
)->execute([$ex3, MAT_C, 'Caio Nao Fez Nada']);
[$s, $r5] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('tentativa ainda EM ABERTO nao vira nota',
    perto(linha($r5, MAT_C)['soltos'][$mod[1]]['media'] ?? null, 0.00),
    'veio: ' . var_export(linha($r5, MAT_C)['soltos'][$mod[1]]['media'] ?? null, true));


// ============================================================
titulo('8. SEM turma na URL = o curso inteiro');
// ============================================================
[$s, $r6] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId, null, $tokenAdmin, $cab);
checar('vieram os 4 alunos do curso', count($r6['alunos'] ?? []) === 4,
    'vieram: ' . count($r6['alunos'] ?? []));
checar('  incluindo a da outra turma', linha($r6, MAT_D) !== null);
checar('  e o cabecalho nao afirma turma nenhuma',
    array_key_exists('turma', $r6) && $r6['turma'] === null);
checar('a Duda, que fez tudo com nota cheia, tem media 10,00',
    perto(linha($r6, MAT_D)['geral']['media'] ?? null, 10.00),
    'veio: ' . var_export(linha($r6, MAT_D)['geral']['media'] ?? null, true));


// ============================================================
titulo('9. AS RECUSAS');
// ============================================================
[$s] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId);
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");
[$s] = chamar('GET', '/relatorios/notas', null, $tokenAdmin, $cab);
checar('🔒 sem curso, recusa', $s === 400, "status {$s}");
[$s] = chamar('GET', '/relatorios/notas?curso_id=98765432', null, $tokenAdmin, $cab);
checar('🔒 curso que nao existe da 404', $s === 404, "status {$s}");

// Turma que nao existe: folha vazia, nao erro. A secretaria pode
// ter escolhido uma turma de onde todo mundo ja saiu.
[$s, $r7] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=555444',
    null, $tokenAdmin, $cab);
checar('turma vazia devolve folha vazia, sem erro',
    $s === 200 && count($r7['alunos'] ?? []) === 0, "status {$s}");


// ============================================================
titulo('10. O "onde a turma errou" SAIU da rota de notas');
// ============================================================
// 🔑 A chave `questoes` tem que SUMIR da resposta, nao virar lista
// vazia: lista vazia diria "ninguem errou nada", que e uma mentira
// diferente de "isto nao e mais calculado".
[$s, $r8] = chamar('GET', '/exercicios/' . $ex1 . '/notas', null, $tokenAdmin, $cab);
checar('a rota de notas do exercicio continua respondendo', $s === 200, "status {$s}");
checar('  e ainda traz a lista de alunos', isset($r8['alunos']) && count($r8['alunos']) > 0);
checar('🔥 a chave "questoes" nao existe mais', !array_key_exists('questoes', $r8));


// ============================================================
titulo('11. 🔥 O BOLETIM DE UM ALUNO SO (01/09/2026d)');
// ============================================================
// Aqui a folha mostra CADA EXERCICIO, nao so a media. E o detalhe
// e o que importa: com a regra do zero, um 3,33 pode ser "errou
// quase tudo" ou "deixou dois em branco" — e so a lista responde
// qual dos dois.
[$s, $r] = chamar('GET', '/relatorios/aluno?curso_id=' . $cursoId . '&matricula=' . MAT_B,
    null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");
checar('traz o nome do aluno',  ($r['aluno']['nome'] ?? '') === 'Bia Fez Metade');
checar('  e a turma dele',      ($r['aluno']['turma'] ?? '') === 'ZZ Boletim 2026.1');
checar('vieram os 2 modulos',   count($r['modulos'] ?? []) === 2);

$m1 = $r['modulos'][0] ?? [];
checar('a media do Modulo 1 e a MESMA do relatorio da turma (3,33)',
    perto($m1['media']['media'] ?? null, 3.33),
    'veio: ' . var_export($m1['media']['media'] ?? null, true));
checar('  e a media geral tambem bate',
    perto($r['geral']['media'] ?? null, 3.33));

// 🔑 As duas telas NAO PODEM discordar. Se discordassem, a escola
// veria uma nota no boletim da turma e outra no do aluno — e nao
// teria como saber qual das duas esta certa.
[$sT, $rT] = chamar('GET', '/relatorios/notas?curso_id=' . $cursoId . '&turma_id=' . TURMA_X,
    null, $tokenAdmin, $cab);
checar('🔥 o boletim individual e o da turma dao a MESMA media',
    perto($m1['media']['media'] ?? null, linha($rT, MAT_B)['modulos'][$mod[1]]['media'] ?? null));

// A disciplina, com os exercicios dentro.
$disc = $m1['disciplinas'][0] ?? [];
checar('a disciplina Anatomia aparece dentro do modulo',
    ($disc['titulo'] ?? '') === 'Anatomia');
checar('  com media 5,00', perto($disc['media']['media'] ?? null, 5.00));
checar('  e com os 2 exercicios dela listados', count($disc['exercicios'] ?? []) === 2);

$porTitulo = [];
foreach ($disc['exercicios'] ?? [] as $e) { $porTitulo[$e['titulo']] = $e; }
checar('o EX1 aparece como respondido, nota 10',
    ($porTitulo['EX1 vale 10']['respondeu'] ?? null) === true
    && perto($porTitulo['EX1 vale 10']['nota'] ?? null, 10.0));
checar('🔑 o EX2 aparece como NAO respondido',
    ($porTitulo['EX2 vale 5']['respondeu'] ?? null) === false);
// 🪤 `?? 0` nao serve aqui: o teste passaria se a chave sumisse.
checar('  e a nota dele vem NULA, nao zero',
    array_key_exists('nota', $porTitulo['EX2 vale 5'])
    && $porTitulo['EX2 vale 5']['nota'] === null,
    'veio: ' . var_export($porTitulo['EX2 vale 5']['nota'] ?? 'ausente', true));
checar('  e a folha sabe que ele vale 5 (pra escrever "de 5")',
    perto($porTitulo['EX2 vale 5']['nota_maxima'] ?? null, 5.0));

// Os exercicios fora de disciplina, que CONTAM na media do modulo.
checar('o exercicio solto do modulo aparece separado',
    count($m1['soltos']['exercicios'] ?? []) === 1);
checar('  com media 0,00 (ela nao fez)',
    perto($m1['soltos']['media']['media'] ?? null, 0.00));

// Modulo sem exercicio: "—", nunca zero.
$m2 = $r['modulos'][1] ?? [];
checar('o Modulo 2 (sem exercicio) da media NULA',
    array_key_exists('media', $m2['media']) && $m2['media']['media'] === null);
checar('  e nao inventa disciplina nenhuma', count($m2['disciplinas'] ?? []) === 0);

// A aluna que fez tudo, pra fechar o outro extremo.
[$s, $rA] = chamar('GET', '/relatorios/aluno?curso_id=' . $cursoId . '&matricula=' . MAT_A,
    null, $tokenAdmin, $cab);
checar('a Ana, que fez tudo, da 8,67 no boletim dela',
    perto($rA['geral']['media'] ?? null, 8.67));
$discA = $rA['modulos'][0]['disciplinas'][0] ?? [];
$porTituloA = [];
foreach ($discA['exercicios'] ?? [] as $e) { $porTituloA[$e['titulo']] = $e; }
checar('🔑 a nota do EX2 vem CRUA (4, de 5) — nao convertida pra 8',
    perto($porTituloA['EX2 vale 5']['nota'] ?? null, 4.0),
    'veio: ' . var_export($porTituloA['EX2 vale 5']['nota'] ?? null, true));
checar('  mas a media da disciplina usa a convertida: 9,00',
    perto($discA['media']['media'] ?? null, 9.00));


// ============================================================
titulo('12. AS RECUSAS DO BOLETIM INDIVIDUAL');
// ============================================================
[$s] = chamar('GET', '/relatorios/aluno?curso_id=' . $cursoId . '&matricula=' . MAT_A);
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");
[$s] = chamar('GET', '/relatorios/aluno?curso_id=' . $cursoId, null, $tokenAdmin, $cab);
checar('🔒 sem matricula, recusa', $s === 400, "status {$s}");
[$s] = chamar('GET', '/relatorios/aluno?matricula=' . MAT_A, null, $tokenAdmin, $cab);
checar('🔒 sem curso, recusa', $s === 400, "status {$s}");
[$s] = chamar('GET', '/relatorios/aluno?curso_id=' . $cursoId . '&matricula=8888888',
    null, $tokenAdmin, $cab);
checar('🔒 aluno que nao existe da 404', $s === 404, "status {$s}");
[$s] = chamar('GET', '/relatorios/aluno?curso_id=98765432&matricula=' . MAT_A,
    null, $tokenAdmin, $cab);
checar('🔒 curso que nao existe da 404', $s === 404, "status {$s}");


// ============================================================
titulo('Limpeza');
// ============================================================
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
foreach ([MAT_A, MAT_B, MAT_C, MAT_D] as $m) {
    $pdo->prepare('DELETE FROM alunos WHERE unidade_id = 1 AND matricula = ?')->execute([$m]);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM tentativas WHERE exercicio_id IN (?, ?, ?)');
$st->execute([$ex1, $ex2, $ex3]);
checar('apagar o curso levou as tentativas junto', (int)$st->fetchColumn() === 0);

echo "\n" . str_repeat('=', 62) . "\n";
echo "RESULTADO: {$ok} conferencias passaram, " . count($falhas) . " falharam\n";
foreach ($falhas as $f) { echo "  FALHOU  {$f}\n"; }
echo str_repeat('=', 62) . "\n";
exit(count($falhas) === 0 ? 0 : 1);
