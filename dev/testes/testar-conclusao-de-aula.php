<?php
// ============================================================
// testar-conclusao-de-aula.php
//
// Confere, contra a API RODANDO, a regra que a direcao pediu em
// 31/08/2026: A AULA CONCLUI COM 70% ASSISTIDOS, E O ALUNO PODE
// ASSISTIR NA VELOCIDADE QUE QUISER.
//
// 🐛 O QUE ESTAVA ERRADO ANTES (foi ela que achou, assistindo uma
// aula inteira de Enfermagem como aluna, em 1.5x): o servidor
// creditava SEGUNDOS DE RELOGIO. Em 1.5x um video de 10 min passa
// em 6min40 de relogio — creditava 6:40 contra um alvo de 9 min e
// a aula NUNCA concluia, por mais que ela assistisse.
//
// AGORA o player manda tambem os SEGUNDOS DE VIDEO (soma a
// velocidade a cada segundo) e o servidor credita esses, cortando
// no dobro do relogio.
//
// O QUE ESTE TESTE APERTA, e por que:
//   • conclui com 70% e NAO conclui com 69% (a regra nova);
//   • conclui em 1.5x e em 2x, no tempo proporcional (o bug dela);
//   • 🔒 ARRASTAR A BOLINHA NAO CONCLUI — nem de uma vez, nem
//     martelando a rota, nem jurando 999 segundos de video. Esta
//     e a parte que protege o diploma da escola;
//   • 🔒 arrastar com o video tocando em 1x nao rende NADA a mais
//     do que assistir de verdade;
//   • video pausado nao credita;
//   • build antigo (sem "segundos_video") continua funcionando;
//   • aula trancada continua recusando com 423.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-conclusao-de-aula.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-CONCLUSAO) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';

// A aula de teste tem 10 minutos redondos, pra conta na cabeca
// ficar facil: 70% de 600 = 420.
const DURACAO = 600;
const ALVO    = 420;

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

echo "TESTE — CONCLUSAO DE AULA: 70% + VELOCIDADE LIVRE\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin (a chave reserva)', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-CONCLUSAO'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999997, 'ZZ-TESTE-CONCLUSAO']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
    ->execute([$cursoId, 'Modulo 1 — o que ele pode ver']);
$modulo1 = (int)$pdo->lastInsertId();

// Modulo 2 nasce trancado, porque o 1 nao foi concluido. Serve pra
// provar que a rota de progresso continua recusando aula trancada.
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 2, 2, ?, 1)')
    ->execute([$cursoId, 'Modulo 2 — trancado']);
$modulo2 = (int)$pdo->lastInsertId();

$inserirAula = $pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, ?, ?, ?, ?, ?, 1)'
);
$inserirAula->execute([$modulo1, 1, 'Aula de 10 minutos', 'youtube', 'M7lc1UVf-VE', DURACAO]);
$aulaId = (int)$pdo->lastInsertId();

$inserirAula->execute([$modulo2, 1, 'Aula trancada', 'youtube', 'M7lc1UVf-VE', DURACAO]);
$aulaTrancada = (int)$pdo->lastInsertId();

// Uma aula SEM duracao cadastrada: o player e quem ensina.
$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 2, ?, ?, ?, NULL, 1)'
)->execute([$modulo1, 'Aula sem duracao cadastrada', 'youtube', 'M7lc1UVf-VE']);
$aulaSemDuracao = (int)$pdo->lastInsertId();

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9997, 'matricula' => '9997',
    'cursoId' => $cursoId,
    'user' => ['id' => 9997, 'nome' => 'Aluno Da Velocidade', 'matricula' => '9997',
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-CONCLUSAO'],
]);

echo "  curso {$cursoId} / aula {$aulaId} de " . DURACAO . "s — so para este teste\n";

// ---- Ferramentas do teste --------------------------------------

/** Apaga o progresso, pra cada cenario comecar do zero. */
function zerar(PDO $pdo, int $aulaId): void
{
    $pdo->prepare('DELETE FROM aula_progresso WHERE aula_id = ? AND matricula = ?')
        ->execute([$aulaId, '9997']);
}

/**
 * Empurra a ultima batida para tras no tempo.
 *
 * 🔑 E ISTO QUE TORNA O TESTE POSSIVEL: a trava do servidor mede
 * RELOGIO DE VERDADE. Sem envelhecer a linha, o teste inteiro
 * aconteceria dentro do mesmo segundo e nada seria creditado —
 * e uma bateria que espera 7 minutos ninguem roda.
 */
function envelhecer(PDO $pdo, int $aulaId, int $segundos): void
{
    $pdo->prepare(
        'UPDATE aula_progresso SET atualizado_em = DATE_SUB(NOW(), INTERVAL ? SECOND)
          WHERE aula_id = ? AND matricula = ?'
    )->execute([$segundos, $aulaId, '9997']);
}

/** Uma batida do player: relogio, video e onde a bolinha esta. */
function assistir(int $aulaId, string $token, int $relogio, ?int $video = null, int $posicao = 0): array
{
    $corpo = ['segundos' => $relogio, 'posicao' => $posicao];
    if ($video !== null) { $corpo['segundos_video'] = $video; }
    return chamar('POST', "/aluno/aulas/{$aulaId}/visto", $corpo, $token);
}

/** Quanto ja foi creditado, lido do banco (nao da resposta). */
function assistido(PDO $pdo, int $aulaId): int
{
    $q = $pdo->prepare('SELECT segundos_assistidos FROM aula_progresso WHERE aula_id = ? AND matricula = ?');
    $q->execute([$aulaId, '9997']);
    return (int)$q->fetchColumn();
}


// ------------------------------------------------------------
titulo('1. A regra nova: 70%, nao mais 90%');
// ------------------------------------------------------------
checar('a constante do servidor esta em 0.7', abs(Trilha::FRACAO_CONCLUSAO - 0.7) < 0.0001,
    'esta em ' . Trilha::FRACAO_CONCLUSAO);

zerar($pdo, $aulaId);

// Seis batidas de 1 minuto: 360s = 60% da aula.
$resposta = [];
for ($i = 1; $i <= 6; $i++) {
    [$s, $resposta] = assistir($aulaId, $tokenAluno, 60, 60, $i * 60);
    if ($s !== 200) { checar("batida {$i} respondeu 200", false, "status {$s}"); break; }
    envelhecer($pdo, $aulaId, 60);
}
checar('6 minutos assistidos foram creditados inteiros', assistido($pdo, $aulaId) === 360,
    'creditou ' . assistido($pdo, $aulaId));
checar('  com 60% a aula ainda NAO esta concluida', ($resposta['concluida'] ?? null) === false);

// Mais 54s: 414 = 69% da aula. Um segundo abaixo da regra.
[$s, $resposta] = assistir($aulaId, $tokenAluno, 54, 54, 414);
envelhecer($pdo, $aulaId, 60);
checar('com 69% (414 de 600) ainda NAO conclui', ($resposta['concluida'] ?? null) === false,
    'assistido ' . assistido($pdo, $aulaId));

// Os 6 segundos que faltavam: 420 = exatamente 70%.
[$s, $resposta] = assistir($aulaId, $tokenAluno, 6, 6, 420);
checar('🎯 com 70% cravado (420 de 600) CONCLUI', ($resposta['concluida'] ?? null) === true,
    'assistido ' . assistido($pdo, $aulaId));
checar('  e o servidor devolve o total certo', ($resposta['segundos_assistidos'] ?? 0) === 420);


// ------------------------------------------------------------
titulo('2. 🐛 O BUG DELA: assistir acelerado tem que concluir');
// ------------------------------------------------------------
// Em 1.5x o relogio anda 40s enquanto o video anda 60s. Antes o
// servidor creditava 40 e a aula nunca fechava.
zerar($pdo, $aulaId);
$relogioGasto = 0;
for ($i = 1; $i <= 7; $i++) {
    [$s, $resposta] = assistir($aulaId, $tokenAluno, 40, 60, $i * 60);
    if ($s !== 200) { checar("batida {$i} em 1.5x respondeu 200", false, "status {$s}"); break; }
    $relogioGasto += 40;
    envelhecer($pdo, $aulaId, 40);
}
checar('🎯 em 1.5x a aula CONCLUI (era o bug: nao concluia nunca)',
    ($resposta['concluida'] ?? null) === true, 'assistido ' . assistido($pdo, $aulaId));
checar('  e cada minuto de video foi creditado inteiro', assistido($pdo, $aulaId) === 420);
checar('  gastando menos relogio do que a aula dura', $relogioGasto === 280 && $relogioGasto < ALVO,
    "gastou {$relogioGasto}s de relogio");

// Em 2x: 30s de relogio para 60s de video.
zerar($pdo, $aulaId);
$relogioGasto = 0;
for ($i = 1; $i <= 7; $i++) {
    [$s, $resposta] = assistir($aulaId, $tokenAluno, 30, 60, $i * 60);
    if ($s !== 200) { checar("batida {$i} em 2x respondeu 200", false, "status {$s}"); break; }
    $relogioGasto += 30;
    envelhecer($pdo, $aulaId, 30);
}
checar('🎯 em 2x a aula CONCLUI', ($resposta['concluida'] ?? null) === true,
    'assistido ' . assistido($pdo, $aulaId));
checar('  em metade do tempo — 210s de relogio', $relogioGasto === 210);


// ------------------------------------------------------------
titulo('3. 🔒 ARRASTAR A BOLINHA NAO CONCLUI');
// ------------------------------------------------------------
// A pergunta que ela fez antes de eu escrever uma linha:
// "se o aluno arrastar a barra ele consegue burlar e concluir?"

// 3a) Uma batida so, jurando ter visto a aula inteira.
zerar($pdo, $aulaId);
[$s, $resposta] = assistir($aulaId, $tokenAluno, 600, 600, 600);
checar('arrastar pro fim e jurar 600s NAO conclui', ($resposta['concluida'] ?? null) === false,
    'assistido ' . assistido($pdo, $aulaId));
checar('  a 1a batida credita no maximo 120 (o teto de folga)',
    assistido($pdo, $aulaId) === 120, 'creditou ' . assistido($pdo, $aulaId));

// 3b) Martelando a rota, sem deixar o relogio andar.
for ($i = 1; $i <= 10; $i++) {
    [$s, $resposta] = assistir($aulaId, $tokenAluno, 600, 600, 600);
}
checar('martelar a rota 10 vezes seguidas continua NAO concluindo',
    ($resposta['concluida'] ?? null) === false, 'assistido ' . assistido($pdo, $aulaId));
checar('  porque sem relogio andando quase nada entra (< 200s)',
    assistido($pdo, $aulaId) < 200, 'chegou a ' . assistido($pdo, $aulaId));

// 3c) O teto e o DOBRO do relogio, nao mais que isso.
zerar($pdo, $aulaId);
assistir($aulaId, $tokenAluno, 1, 1, 10);          // so pra criar a linha
$pdo->prepare('UPDATE aula_progresso SET segundos_assistidos = 0 WHERE aula_id = ? AND matricula = ?')
    ->execute([$aulaId, '9997']);
envelhecer($pdo, $aulaId, 10);
assistir($aulaId, $tokenAluno, 999, 999, 590);
$creditado = assistido($pdo, $aulaId);

// 🪤 ESTA CONFERENCIA ERA CRAVADA EM 22 E PISCAVA (01/09/2026d).
//
// O `envelhecer` recua o relogio 10 segundos e a rota e chamada
// LOGO EM SEGUIDA — mas quem conta os segundos e o servidor, com
// NOW(). Se a ida e volta HTTP demora mais de 1 segundo (maquina
// carregada rodando as 12 baterias em fila), ele ve 11 segundos e
// credita 24. E 24 esta CERTO para 11 segundos: o produto se
// comportou bem, o teste e que supunha um relogio que nao escorrega.
//
// 🔑 A tolerancia NAO afrouxa a regra que isto protege. A regra e
// "o credito e cortado no DOBRO DO RELOGIO, nao no que o player
// jura". O aluno jurou 999 segundos de video; qualquer numero
// nesta faixa prova que os 999 foram ignorados. Uma falha de
// verdade aqui daria 999, 590 ou 120 — nunca 24.
$piso = 22;   // os 10s que pedimos: (10+1) * 2
$teto = 28;   // folga de ate 3 segundos de rede: (13+1) * 2
checar('🔒 juras de 999s de video sao cortadas no DOBRO DO RELOGIO (~22s)',
    $creditado >= $piso && $creditado <= $teto,
    "creditou {$creditado}, esperado entre {$piso} e {$teto}");
checar('  e nem de longe os 999 jurados, nem os 590 da bolinha',
    $creditado < 120, "creditou {$creditado}");

// 3d) 🔑 O CASO REALISTA: arrastar COM o video tocando, em 1x.
// O player manda video = relogio, entao arrastar nao rende nada a
// mais do que assistir de verdade. E o que fecha a brecha.
zerar($pdo, $aulaId);
assistir($aulaId, $tokenAluno, 1, 1, 0);
$pdo->prepare('UPDATE aula_progresso SET segundos_assistidos = 0 WHERE aula_id = ? AND matricula = ?')
    ->execute([$aulaId, '9997']);
envelhecer($pdo, $aulaId, 60);
assistir($aulaId, $tokenAluno, 60, 60, 580);        // pulou pro fim do video
checar('🔒 arrastar com o video tocando em 1x rende os mesmos 60s de sempre',
    assistido($pdo, $aulaId) === 60, 'creditou ' . assistido($pdo, $aulaId));


// ------------------------------------------------------------
titulo('4. Video pausado nao credita');
// ------------------------------------------------------------
$antes = assistido($pdo, $aulaId);
envelhecer($pdo, $aulaId, 60);
[$s, $resposta] = assistir($aulaId, $tokenAluno, 0, 0, 580);
checar('batida de zero segundos e aceita sem erro', $s === 200, "status {$s}");
checar('  e nao move o progresso', assistido($pdo, $aulaId) === $antes,
    'era ' . $antes . ', virou ' . assistido($pdo, $aulaId));


// ------------------------------------------------------------
titulo('5. Regressao — build antigo, sem "segundos_video"');
// ------------------------------------------------------------
// Quem estiver com a tela velha no navegador nao manda o campo
// novo. Tem que continuar contando pelo relogio, como antes —
// senao o deploy congela o progresso de quem nao deu F5.
zerar($pdo, $aulaId);
assistir($aulaId, $tokenAluno, 1, null, 0);
$pdo->prepare('UPDATE aula_progresso SET segundos_assistidos = 0 WHERE aula_id = ? AND matricula = ?')
    ->execute([$aulaId, '9997']);
envelhecer($pdo, $aulaId, 60);
[$s, $resposta] = assistir($aulaId, $tokenAluno, 60, null, 120);
checar('sem o campo novo, credita pelo relogio (60s)', assistido($pdo, $aulaId) === 60,
    'creditou ' . assistido($pdo, $aulaId));
checar('  e a resposta continua com o mesmo formato',
    $s === 200 && array_key_exists('concluida', (array)$resposta) &&
    array_key_exists('modulo_concluido', (array)$resposta), "status {$s}");


// ------------------------------------------------------------
titulo('6. Regressao — o resto do que ja existia');
// ------------------------------------------------------------
// 6a) Aula trancada continua trancada. Se isto passar a aceitar,
// o aluno grava progresso numa aula do modulo 2 e destrava o
// curso sem assistir o 1.
[$s, $r] = assistir($aulaTrancada, $tokenAluno, 60, 120, 60);
checar('🔒 aula de modulo trancado recusa a batida com 423', $s === 423, "status {$s}");

// 6b) A duracao continua sendo aprendida do player quando a escola
// nao digitou — e o alvo dos 70% sai dessa duracao aprendida.
zerar($pdo, $aulaSemDuracao);
[$s, $r] = chamar('POST', "/aluno/aulas/{$aulaSemDuracao}/visto",
    ['segundos' => 60, 'segundos_video' => 60, 'posicao' => 60, 'duracao' => 100], $tokenAluno);
$q = $pdo->prepare('SELECT duracao_seg FROM aulas WHERE id = ?');
$q->execute([$aulaSemDuracao]);
checar('aula sem duracao aprende os 100s que o player informou', (int)$q->fetchColumn() === 100);
checar('  e 60 de 100 (60%) ainda nao conclui', ($r['concluida'] ?? null) === false);
envelhecer($pdo, $aulaSemDuracao, 30);
[$s, $r] = chamar('POST', "/aluno/aulas/{$aulaSemDuracao}/visto",
    ['segundos' => 10, 'segundos_video' => 10, 'posicao' => 70], $tokenAluno);
checar('  e 70 de 100 (70%) conclui', ($r['concluida'] ?? null) === true);

// 6c) Concluida nao volta atras.
envelhecer($pdo, $aulaSemDuracao, 30);
[$s, $r] = chamar('POST', "/aluno/aulas/{$aulaSemDuracao}/visto",
    ['segundos' => 1, 'segundos_video' => 1, 'posicao' => 5], $tokenAluno);
checar('  e depois de concluida ela nao desconclui', ($r['concluida'] ?? null) === true);

// 6d) A posicao continua sendo guardada (e o "voce parou em").
$q = $pdo->prepare('SELECT posicao_seg FROM aula_progresso WHERE aula_id = ? AND matricula = ?');
$q->execute([$aulaSemDuracao, '9997']);
checar('a posicao da bolinha continua sendo gravada', (int)$q->fetchColumn() === 5);


// ------------------------------------------------------------
titulo('7. A conta que a direcao vai fazer');
// ------------------------------------------------------------
// Uma aula de 10 min, assistida de ponta a ponta em 1x, tem que
// concluir com folga — ninguem pode terminar a aula e ver
// "nao concluida", que foi exatamente o que aconteceu com ela.
zerar($pdo, $aulaId);
for ($i = 1; $i <= 10; $i++) {
    assistir($aulaId, $tokenAluno, 60, 60, $i * 60);
    envelhecer($pdo, $aulaId, 60);
}
$q = $pdo->prepare('SELECT concluida FROM aula_progresso WHERE aula_id = ? AND matricula = ?');
$q->execute([$aulaId, '9997']);
checar('🎯 quem assiste a aula INTEIRA em 1x conclui', (int)$q->fetchColumn() === 1);
checar('  e chegou aos 600s de credito', assistido($pdo, $aulaId) === 600,
    'creditou ' . assistido($pdo, $aulaId));


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-CONCLUSAO'")->fetchColumn();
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
