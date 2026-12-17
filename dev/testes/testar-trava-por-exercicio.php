<?php
// ============================================================
// testar-trava-por-exercicio.php
//
// Confere, contra a API RODANDO, a 4a ENTREGA da direcao:
// O EXERCICIO DESTRAVA A PROXIMA AULA.
//
// Antes disto, dentro de uma disciplina aberta as aulas eram
// TODAS livres e o aluno escolhia a ordem. Agora a aula seguinte
// so abre depois que o exercicio da anterior for RESPONDIDO.
//
// AS REGRAS QUE A ESCOLA DECIDIU (29/08 e 01/09/2026):
//   • RESPONDER basta — a NOTA nao conta. Sao 2 tentativas por
//     exercicio: exigir nota minima prenderia PARA SEMPRE quem
//     tirasse 4 nas duas, sem saida dentro do sistema;
//   • aula SEM exercicio cadastrado nao segura ninguem;
//   • exercicio SOLTO do modulo (sem aula) nao trava nada — ele e
//     a revisao do conjunto;
//   • responder tambem entrou em CONCLUIR a disciplina e o modulo,
//     senao o exercicio da ULTIMA aula nao seguraria nada (e e
//     justo onde o professor costuma po-lo).
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: cadeado errado nao da
// tela vermelha — da ALUNO TRANCADO sem motivo, ou aluno passando
// por cima da regra. Por isso ele nao confia na tela: confere o
// que o SERVIDOR responde (423) e o que a trilha diz.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-trava-por-exercicio.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-TRAVA-EX) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9991';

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

echo "TESTE — O EXERCICIO DESTRAVA A PROXIMA AULA\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin (a chave reserva)', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-TRAVA-EX'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999995, 'ZZ-TESTE-TRAVA-EX']);
$cursoId = (int)$pdo->lastInsertId();

// --- Modulo 1: com DISCIPLINAS (o conteudo novo) ---
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
    ->execute([$cursoId, 'Modulo 1']);
$modulo1 = (int)$pdo->lastInsertId();

// --- Modulo 2: existe so pra provar que ele NAO abre enquanto o 1
//     tiver exercicio pendente ---
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 2, 2, ?, 1)')
    ->execute([$cursoId, 'Modulo 2']);
$modulo2 = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 1, ?, ?, ?, ?, 1)'
)->execute([$modulo2, 'Aula do modulo 2', 'youtube', 'M7lc1UVf-VE', 600]);

$novaDisciplina = $pdo->prepare(
    'INSERT INTO disciplinas (modulo_id, ordem, titulo, ativo) VALUES (?, ?, ?, 1)'
);
$novaDisciplina->execute([$modulo1, 1, 'Disciplina A']);
$discA = (int)$pdo->lastInsertId();
$novaDisciplina->execute([$modulo1, 2, 'Disciplina B']);
$discB = (int)$pdo->lastInsertId();

$novaAula = $pdo->prepare(
    'INSERT INTO aulas (modulo_id, disciplina_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
);

// Disciplina A: 3 aulas. A 1a tem exercicio; a 2a nao tem.
$novaAula->execute([$modulo1, $discA, 1, 'A1 — tem exercicio', 'youtube', 'M7lc1UVf-VE', 600]);
$a1 = (int)$pdo->lastInsertId();
$novaAula->execute([$modulo1, $discA, 2, 'A2 — sem exercicio', 'youtube', 'M7lc1UVf-VE', 600]);
$a2 = (int)$pdo->lastInsertId();
$novaAula->execute([$modulo1, $discA, 3, 'A3 — a ultima da disciplina', 'youtube', 'M7lc1UVf-VE', 600]);
$a3 = (int)$pdo->lastInsertId();

// Disciplina B: 1 aula, so pra provar o cadeado entre disciplinas.
$novaAula->execute([$modulo1, $discB, 1, 'B1', 'youtube', 'M7lc1UVf-VE', 600]);
$b1 = (int)$pdo->lastInsertId();

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9991, 'matricula' => MATRICULA,
    'cursoId' => $cursoId,
    'user' => ['id' => 9991, 'nome' => 'Aluno Do Cadeado', 'matricula' => MATRICULA,
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-TRAVA-EX'],
]);

echo "  curso {$cursoId} — aulas A1={$a1} A2={$a2} A3={$a3} B1={$b1}\n";

// ---- Ferramentas do teste --------------------------------------

/** Cria um exercicio com 1 pergunta e devolve o id. */
function novoExercicio(string $tokenAdmin, array $cab, int $moduloId, ?int $aulaId, string $titulo): int
{
    $corpo = ['modulo_id' => $moduloId, 'titulo' => $titulo, 'sorteio_qtd' => 0];
    if ($aulaId !== null) { $corpo['aula_id'] = $aulaId; }

    [$s, $r] = chamar('POST', '/exercicios', $corpo, $tokenAdmin, $cab);
    $id = (int)($r['id'] ?? 0);
    if ($id <= 0) { exit("\nNao consegui criar o exercicio '{$titulo}' (status {$s}).\n"); }

    chamar('PUT', "/exercicios/{$id}/questoes", ['questoes' => [[
        'enunciado'    => 'Quanto e 2 x 2?',
        'peso'         => 1,
        'alternativas' => [
            ['texto' => '4', 'correta' => true],
            ['texto' => '5', 'correta' => false],
        ],
    ]]], $tokenAdmin, $cab);

    return $id;
}

/** As respostas do exercicio: certas ou ERRADAS de proposito. */
function gabarito(PDO $pdo, int $exId, bool $certo): array
{
    $q = $pdo->prepare('SELECT id FROM questoes WHERE exercicio_id = ? AND ativo = 1 ORDER BY id');
    $q->execute([$exId]);
    $respostas = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $qid) {
        $a = $pdo->prepare(
            'SELECT id FROM alternativas WHERE questao_id = ? AND correta = ? ORDER BY id LIMIT 1'
        );
        $a->execute([$qid, $certo ? 1 : 0]);
        $respostas[(string)$qid] = (int)$a->fetchColumn();
    }
    return $respostas;
}

/** Marca a aula como assistida, sem passar pelo player. */
function assistir(PDO $pdo, int $aulaId): void
{
    $pdo->prepare(
        'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
         VALUES (?, 1, ?, 1, 600, 600)
         ON DUPLICATE KEY UPDATE concluida = 1, segundos_assistidos = 600'
    )->execute([$aulaId, MATRICULA]);
}

/** A trilha do aluno, achatada: aula_id => a aula como o servidor a ve. */
function trilhaPorAula(string $token): array
{
    [$s, $r] = chamar('GET', '/aluno/curso', null, $token);
    $mapa = [];
    foreach ($r['modulos'] ?? [] as $m) {
        foreach ($m['aulas'] ?? [] as $a) { $mapa[(int)$a['id']] = $a; }
    }
    return $mapa;
}

/** Um modulo da trilha, pelo id. */
function moduloDaTrilha(string $token, int $moduloId): ?array
{
    [$s, $r] = chamar('GET', '/aluno/curso', null, $token);
    foreach ($r['modulos'] ?? [] as $m) {
        if ((int)$m['id'] === $moduloId) { return $m; }
    }
    return null;
}

/** Uma disciplina da trilha, pelo id. */
function disciplinaDaTrilha(string $token, int $discId): ?array
{
    [$s, $r] = chamar('GET', '/aluno/curso', null, $token);
    foreach ($r['modulos'] ?? [] as $m) {
        foreach ($m['disciplinas'] ?? [] as $d) {
            if ((int)$d['id'] === $discId) { return $d; }
        }
    }
    return null;
}


// ------------------------------------------------------------
titulo('1. ANTES de existir exercicio, tudo continua como era');
// ------------------------------------------------------------
// 🔑 Esta parte protege o conteudo que a escola ja tem no ar: sem
// exercicio cadastrado, NADA pode ter mudado de comportamento.
$mapa = trilhaPorAula($tokenAluno);
checar('A1 aberta', ($mapa[$a1]['liberada'] ?? null) === true);
checar('A2 aberta', ($mapa[$a2]['liberada'] ?? null) === true);
checar('A3 aberta', ($mapa[$a3]['liberada'] ?? null) === true);
checar('e nenhuma aula acusa exercicio pendente',
    ($mapa[$a1]['exercicio_pendente'] ?? null) === false
    && ($mapa[$a3]['exercicio_pendente'] ?? null) === false);

[$s] = chamar('GET', "/aluno/aulas/{$a2}", null, $tokenAluno);
checar('e o video da A2 abre normalmente', $s === 200, "status {$s}");


// ------------------------------------------------------------
titulo('2. 🔒 O exercicio da A1 tranca a A2 (e a A3 junto)');
// ------------------------------------------------------------
$exA1 = novoExercicio($tokenAdmin, $cab, $modulo1, $a1, 'Exercicio da A1');

$mapa = trilhaPorAula($tokenAluno);
checar('A1 continua ABERTA (rever aula ja aberta e livre)',
    ($mapa[$a1]['liberada'] ?? null) === true);
checar('A1 aparece marcada como "exercicio pendente"',
    ($mapa[$a1]['exercicio_pendente'] ?? null) === true);
checar('🔒 A2 TRANCOU', ($mapa[$a2]['liberada'] ?? null) === false);
checar('🔒 e a A3 tambem (quem tranca, tranca o resto da fila)',
    ($mapa[$a3]['liberada'] ?? null) === false);
checar('  e o motivo cita a aula certa, escrito pro aluno ler',
    str_contains((string)($mapa[$a2]['motivo'] ?? ''), 'A1 — tem exercicio')
    && str_contains((string)($mapa[$a2]['motivo'] ?? ''), 'Responda o exercício'),
    'motivo: ' . ($mapa[$a2]['motivo'] ?? '(vazio)'));

// 🔒 A parte que importa de verdade: o SERVIDOR recusa. Cadeado
// desenhado na tela nao segura quem monta o endereco na mao.
[$s, $r] = chamar('GET', "/aluno/aulas/{$a2}", null, $tokenAluno);
checar('🔒 o servidor recusa o VIDEO da A2 com 423', $s === 423, "status {$s}");
checar('  e explica o que fazer', str_contains((string)($r['message'] ?? ''), 'Responda o exercício'),
    (string)($r['message'] ?? ''));

[$s] = chamar('POST', "/aluno/aulas/{$a2}/visto",
    ['segundos' => 60, 'segundos_video' => 60, 'posicao' => 60], $tokenAluno);
checar('🔒 e recusa gravar PROGRESSO na A2 com 423', $s === 423, "status {$s}");


// ------------------------------------------------------------
titulo('3. 🔑 RESPONDER basta — a NOTA nao conta');
// ------------------------------------------------------------
// Responde TUDO ERRADO de proposito. Se o cadeado abrir mesmo
// assim, esta provado que a regra e "responder", nao "acertar" —
// que e o que impede prender pra sempre quem vai mal duas vezes.
[$s, $r] = chamar('POST', "/aluno/exercicios/{$exA1}/responder",
    ['respostas' => gabarito($pdo, $exA1, false)], $tokenAluno);
checar('o aluno responde (e erra tudo)', $s === 200, "status {$s}");
checar('  a nota foi ZERO mesmo', (float)($r['nota'] ?? -1) === 0.0,
    'nota ' . var_export($r['nota'] ?? null, true));

$mapa = trilhaPorAula($tokenAluno);
checar('🔑 mesmo zerando, a A2 ABRIU', ($mapa[$a2]['liberada'] ?? null) === true);
checar('  a A3 abriu junto',            ($mapa[$a3]['liberada'] ?? null) === true);
checar('  e a A1 nao acusa mais pendencia',
    ($mapa[$a1]['exercicio_pendente'] ?? null) === false);

[$s] = chamar('GET', "/aluno/aulas/{$a2}", null, $tokenAluno);
checar('e o servidor entrega o video da A2', $s === 200, "status {$s}");


// ------------------------------------------------------------
titulo('4. Aula SEM exercicio nao segura ninguem');
// ------------------------------------------------------------
// A A2 nao tem exercicio nenhum. Ela nao pode travar a A3 —
// senao a escola precisaria cadastrar quiz em toda aula.
checar('A2 nao tem exercicio e a A3 esta aberta',
    ($mapa[$a2]['exercicio_pendente'] ?? null) === false
    && ($mapa[$a3]['liberada'] ?? null) === true);


// ------------------------------------------------------------
titulo('5. Exercicio SOLTO do modulo (sem aula) nao trava nada');
// ------------------------------------------------------------
$exSolto = novoExercicio($tokenAdmin, $cab, $modulo1, null, 'Revisao do modulo');

$mapa = trilhaPorAula($tokenAluno);
checar('as aulas seguem todas abertas',
    ($mapa[$a1]['liberada'] ?? null) === true
    && ($mapa[$a2]['liberada'] ?? null) === true
    && ($mapa[$a3]['liberada'] ?? null) === true);
checar('e nenhuma acusa pendencia por causa dele',
    ($mapa[$a3]['exercicio_pendente'] ?? null) === false);


// ------------------------------------------------------------
titulo('6. 🔒 O exercicio da ULTIMA aula segura a DISCIPLINA seguinte');
// ------------------------------------------------------------
// Este e o furo que ela mandou fechar: a A3 nao tem "proxima aula"
// dentro da disciplina, entao o exercicio dela nao seguraria nada
// — e o professor costuma por o exercicio justamente na ultima.
$exA3 = novoExercicio($tokenAdmin, $cab, $modulo1, $a3, 'Exercicio da A3');

assistir($pdo, $a1);
assistir($pdo, $a2);
assistir($pdo, $a3);

$d = disciplinaDaTrilha($tokenAluno, $discA);
checar('as 3 aulas da Disciplina A constam assistidas', ($d['aulas_feitas'] ?? 0) === 3);
checar('🔒 mas a Disciplina A NAO esta concluida (falta responder)',
    ($d['concluida'] ?? null) === false);
checar('  e a tela recebe o numero pra explicar isso', ($d['exercicios_pendentes'] ?? 0) === 1);

$dB = disciplinaDaTrilha($tokenAluno, $discB);
checar('🔒 e a Disciplina B continua TRANCADA', ($dB['liberada'] ?? null) === false);

checar('  e a Disciplina A tem 3 de 3 assistidas e mesmo assim nao fecha',
    ($d['aulas_feitas'] ?? 0) === ($d['total_aulas'] ?? -1) && ($d['concluida'] ?? null) === false);

$m1 = moduloDaTrilha($tokenAluno, $modulo1);
checar('🔒 o Modulo 1 tambem nao fecha', ($m1['concluido'] ?? null) === false);
checar('  e o modulo diz quantos exercicios faltam',
    ($m1['exercicios_pendentes'] ?? 0) === 1);

$m2 = moduloDaTrilha($tokenAluno, $modulo2);
checar('🔒 e o Modulo 2 continua trancado', ($m2['liberado'] ?? null) === false);


// ------------------------------------------------------------
titulo('7. Respondeu: a disciplina fecha e a seguinte abre');
// ------------------------------------------------------------
[$s] = chamar('POST', "/aluno/exercicios/{$exA3}/responder",
    ['respostas' => gabarito($pdo, $exA3, true)], $tokenAluno);
checar('o aluno responde o exercicio da A3', $s === 200, "status {$s}");

$d  = disciplinaDaTrilha($tokenAluno, $discA);
$dB = disciplinaDaTrilha($tokenAluno, $discB);
checar('🔑 a Disciplina A fechou',        ($d['concluida'] ?? null) === true);
checar('🔑 e a Disciplina B ABRIU',       ($dB['liberada'] ?? null) === true);

// O modulo so fecha quando a B tambem estiver assistida — o
// exercicio nao pula etapa nenhuma, so deixou de segurar.
$m1 = moduloDaTrilha($tokenAluno, $modulo1);
checar('o Modulo 1 ainda nao fechou (falta assistir a B1)',
    ($m1['concluido'] ?? null) === false);
checar('  e nao ha mais exercicio pendente nele',
    ($m1['exercicios_pendentes'] ?? 0) === 0);

assistir($pdo, $b1);
$m1 = moduloDaTrilha($tokenAluno, $modulo1);
$m2 = moduloDaTrilha($tokenAluno, $modulo2);
checar('🔑 assistida a B1, o Modulo 1 fecha', ($m1['concluido'] ?? null) === true);
checar('🔑 e o Modulo 2 ABRE',                ($m2['liberado'] ?? null) === true);


// ------------------------------------------------------------
titulo('8. Exercicio DESATIVADO nao trava');
// ------------------------------------------------------------
// A escola desativa um exercicio quando ele saiu de linha. Ele nao
// pode continuar segurando a fila do lado de la.
$exB1 = novoExercicio($tokenAdmin, $cab, $modulo1, $b1, 'Exercicio da B1');
$m1 = moduloDaTrilha($tokenAluno, $modulo1);
checar('com o exercicio ATIVO o Modulo 1 reabre a pendencia',
    ($m1['concluido'] ?? null) === false && ($m1['exercicios_pendentes'] ?? 0) === 1);
// 🔑 Aqui SIM todas as 4 aulas estao assistidas — e o modulo
// continua aberto por causa de UM exercicio em branco. E este o
// furo que a escola mandou fechar.
checar('  🔒 e agora sim: TODAS as aulas assistidas e o modulo nao fecha',
    ($m1['aulas_feitas'] ?? 0) === ($m1['total_aulas'] ?? -1)
    && ($m1['concluido'] ?? null) === false,
    ($m1['aulas_feitas'] ?? '?') . ' de ' . ($m1['total_aulas'] ?? '?'));

$m2 = moduloDaTrilha($tokenAluno, $modulo2);
checar('  🔒 e o Modulo 2 volta a trancar', ($m2['liberado'] ?? null) === false);

$pdo->prepare('UPDATE exercicios SET ativo = 0 WHERE id = ?')->execute([$exB1]);
$m1 = moduloDaTrilha($tokenAluno, $modulo1);
checar('🔑 desativado, ele para de segurar', ($m1['concluido'] ?? null) === true);
checar('  e a pendencia some da conta',      ($m1['exercicios_pendentes'] ?? 0) === 0);


// ------------------------------------------------------------
titulo('9. A aba "Exercicios" nao oferece o que o servidor recusa');
// ------------------------------------------------------------
// Antes desta entrega a aba olhava so o cadeado do MODULO. Com a
// trava nova ela ofereceria um exercicio de aula trancada, e o
// aluno levaria um erro seco no clique.
$pdo->prepare('UPDATE exercicios SET ativo = 1 WHERE id = ?')->execute([$exB1]);

// Zera as respostas da A1 pra trancar a A2/A3 de novo.
$pdo->prepare(
    'DELETE t FROM tentativas t WHERE t.exercicio_id = ? AND t.matricula = ?'
)->execute([$exA1, MATRICULA]);

$exA2 = novoExercicio($tokenAdmin, $cab, $modulo1, $a2, 'Exercicio da A2 (aula trancada)');

[$s, $r] = chamar('GET', '/aluno/exercicios', null, $tokenAluno);
$porId = [];
foreach ($r['exercicios'] ?? [] as $e) { $porId[(int)$e['id']] = $e; }

checar('o exercicio da A1 (aula aberta) aparece liberado',
    ($porId[$exA1]['liberado'] ?? null) === true);
checar('🔒 o exercicio da A2 (aula trancada) aparece BLOQUEADO',
    ($porId[$exA2]['liberado'] ?? null) === false);
checar('  com o motivo escrito',
    str_contains((string)($porId[$exA2]['motivo'] ?? ''), 'Responda o exercício'),
    'motivo: ' . ($porId[$exA2]['motivo'] ?? '(vazio)'));
checar('o exercicio SOLTO do modulo continua liberado',
    ($porId[$exSolto]['liberado'] ?? null) === true);

// 🔒 E o servidor recusa de verdade, nao so na listagem.
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exA2}", null, $tokenAluno);
checar('🔒 abrir o exercicio da aula trancada da 423', $s === 423, "status {$s}");


// ------------------------------------------------------------
titulo('10. "Onde parei" aponta pra aula com exercicio em branco');
// ------------------------------------------------------------
// Sem isto, quem assistiu tudo e deixou um exercicio em branco via
// a home dizer que estava em dia, com o curso travado e nada na
// tela apontando o que faltava.
[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$onde = $r['onde_parei'] ?? null;

checar('o "onde parei" existe', $onde !== null);
checar('🔑 e aponta pra A1, que esta assistida mas com exercicio em branco',
    (int)($onde['aula_id'] ?? 0) === $a1, 'apontou pra ' . var_export($onde['aula_id'] ?? null, true));
checar('  dizendo que ela ja foi assistida',    ($onde['ja_assistida'] ?? null) === true);
checar('  e que o exercicio esta pendente',     ($onde['exercicio_pendente'] ?? null) === true);


// ------------------------------------------------------------
titulo('11. O que NAO pode ter mudado');
// ------------------------------------------------------------
// A trava nova nao pode ter estragado o cadeado que ja existia.
$mapa = trilhaPorAula($tokenAluno);
checar('a aula do Modulo 2 nao vaza o video (modulo reaberto so por conclusao)',
    !isset($mapa[$a1]['video_id']) && !isset($mapa[$a2]['video_id']));

[$s] = chamar('GET', "/aluno/aulas/{$a1}", null, $tokenAluno);
checar('a A1, aberta, continua entregando o video', $s === 200, "status {$s}");

[$s] = chamar('GET', "/aluno/aulas/{$a1}", null, null);
checar('🔒 e sem login nada abre', $s === 401, "status {$s}");


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-TRAVA-EX'")->fetchColumn();
echo "\nLimpeza: curso de teste apagado" . ($sobrou === 0 ? ' (conferido).' : ' — ATENCAO, sobrou algo!') . "\n";
echo "O conteudo de verdade da escola nao foi tocado.\n";

echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSARAM: {$ok}\n";
if ($falhas) {
    echo "FALHARAM: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
