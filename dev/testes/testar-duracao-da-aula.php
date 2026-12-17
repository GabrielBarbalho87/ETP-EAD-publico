<?php
// ============================================================
// testar-duracao-da-aula.php
//
// Confere, contra a API RODANDO, o conserto de 01/09/2026:
// TROCAR O LINK DO VIDEO APAGA A DURACAO ANTIGA, E CORRIGIR A
// DURACAO RECALCULA QUEM JA TINHA ASSISTIDO O BASTANTE.
//
// 🐛 O QUE ESTAVA ERRADO (achado por ela, testando de verdade):
// a escola cadastrou uma aula com o video ERRADO, de 22 minutos.
// O sistema aprendeu 1320 segundos. Depois ela trocou o link pelo
// video CERTO, de 14 minutos — e a duracao continuou 22 min,
// porque:
//   • a duracao so muda quando alguem manda uma nova, E
//   • o player so aprende sozinho quando ela esta VAZIA, E
//   • a tela de editar devolve a duracao velha sem ninguem
//     digitar nada (o campo vem preenchido do banco).
// Resultado: o aluno perseguia 70% de 22 min numa aula de 14, e a
// aula so concluiu quando ela corrigiu a duracao na mao, ja no
// minuto 12.
//
// O QUE ESTE TESTE APERTA:
//   • trocar o video apaga a duracao, mesmo quando a tela reenvia
//     a duracao velha (que e o caso REAL do bug);
//   • colar o link inteiro do MESMO video nao apaga nada;
//   • duracao digitada JUNTO com o link novo manda no sistema;
//   • 🔑 corrigir a duracao conclui na hora quem ja tinha
//     assistido o bastante — inclusive quem nao esta na tela;
//   • 🔒 e NUNCA tira conclusao de ninguem, nem quando a aula
//     nova e mais longa;
//   • quando o player REAPRENDE a duracao, o recalculo tambem
//     acontece (e o caminho de quem trocou o link e deixou o
//     sistema medir);
//   • quem NAO chegou nos 70% continua sem concluir.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-duracao-da-aula.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-DURACAO) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';

// Os numeros do caso real dela, pra conta ficar reconhecivel:
const VIDEO_ERRADO = 1320;   // 22 min — o video que entrou por engano
const VIDEO_CERTO  = 840;    // 14 min — o video correto
const ASSISTIDO    = 720;    // 12 min — onde ela estava quando corrigiu
// 70% de 840 = 588  -> 720 CONCLUI
// 70% de 1320 = 924 -> 720 NAO conclui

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

echo "TESTE — A DURACAO DA AULA (trocar o link / corrigir os minutos)\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin (a chave reserva)', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

// ⚠️ X-Unidade-Id (numero) e nao X-Unidade (nome).
$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-DURACAO'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999996, 'ZZ-TESTE-DURACAO']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
    ->execute([$cursoId, 'Modulo 1']);
$moduloId = (int)$pdo->lastInsertId();

$inserirAula = $pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, ?, ?, ?, ?, ?, 1)'
);

// ---- Ferramentas do teste --------------------------------------

/** Cria uma aula do teste e devolve o id. */
function novaAula(PDO $pdo, int $moduloId, int $ordem, string $titulo, string $video, ?int $duracao): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([$moduloId, $ordem, $titulo, 'youtube', $video, $duracao]);
    return (int)$pdo->lastInsertId();
}

/**
 * Poe um aluno com progresso PARADO na aula — sem passar pelo
 * player. E assim que se testa "quem ja tinha assistido": o aluno
 * de verdade nao esta com a tela aberta na hora em que a escola
 * corrige o cadastro.
 */
function alunoParado(PDO $pdo, int $aulaId, string $matricula, int $segundos, int $concluida = 0): void
{
    $pdo->prepare(
        'INSERT INTO aula_progresso
                (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
         VALUES (?, 1, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE concluida = VALUES(concluida),
                                 segundos_assistidos = VALUES(segundos_assistidos)'
    )->execute([$aulaId, $matricula, $concluida, $segundos, $segundos]);
}

/** Le do BANCO (nao da resposta) se o aluno consta como concluido. */
function estaConcluida(PDO $pdo, int $aulaId, string $matricula): bool
{
    $q = $pdo->prepare('SELECT concluida FROM aula_progresso WHERE aula_id = ? AND matricula = ?');
    $q->execute([$aulaId, $matricula]);
    return (int)$q->fetchColumn() === 1;
}

/** A duracao que ficou gravada na aula (null = "vai ser medida"). */
function duracaoDe(PDO $pdo, int $aulaId): ?int
{
    $q = $pdo->prepare('SELECT duracao_seg FROM aulas WHERE id = ?');
    $q->execute([$aulaId]);
    $v = $q->fetchColumn();
    return $v === null || $v === false ? null : (int)$v;
}

/** O codigo de video que ficou gravado. */
function videoDe(PDO $pdo, int $aulaId): string
{
    $q = $pdo->prepare('SELECT video_id FROM aulas WHERE id = ?');
    $q->execute([$aulaId]);
    return (string)$q->fetchColumn();
}

echo "  curso {$cursoId} / modulo {$moduloId} — so para este teste\n";


// ------------------------------------------------------------
titulo('1. A conta que o conserto usa (Trilha)');
// ------------------------------------------------------------
checar('70% de 14 min (840s) sao 588s',  Trilha::alvoDeConclusao(VIDEO_CERTO) === 588,
    'deu ' . Trilha::alvoDeConclusao(VIDEO_CERTO));
checar('70% de 22 min (1320s) sao 924s', Trilha::alvoDeConclusao(VIDEO_ERRADO) === 924,
    'deu ' . Trilha::alvoDeConclusao(VIDEO_ERRADO));
checar('12 min assistidos NAO batem o alvo do video de 22 min', ASSISTIDO < 924);
checar('  mas batem o alvo do video de 14 min',                 ASSISTIDO >= 588);


// ------------------------------------------------------------
titulo('2. 🐛 O CASO REAL: trocar o link com a tela reenviando a duracao velha');
// ------------------------------------------------------------
// Este e o teste que existe por causa do bug. A tela de editar
// manda a duracao antiga sem ninguem ter digitado nada.
$aula1 = novaAula($pdo, $moduloId, 1, 'Aula com o video errado', 'VIDEOERRADO', VIDEO_ERRADO);
alunoParado($pdo, $aula1, '9995', ASSISTIDO);

checar('antes: o aluno tem 12 min e NAO consta concluido', !estaConcluida($pdo, $aula1, '9995'));

[$s, $r] = chamar('PUT', "/aulas/{$aula1}", [
    'titulo'      => 'Aula com o video errado',
    'video'       => 'https://www.youtube.com/watch?v=VIDEOCERTOO',
    'duracao_seg' => VIDEO_ERRADO,   // 👈 o que a tela mandava sozinha
], $tokenAdmin, $cab);

checar('o servidor aceita a troca do link', $s === 200, "status {$s}");
checar('o video novo ficou gravado', videoDe($pdo, $aula1) === 'VIDEOCERTOO', videoDe($pdo, $aula1));
checar('🔑 a duracao do video ANTIGO foi apagada', duracaoDe($pdo, $aula1) === null,
    'ficou ' . var_export(duracaoDe($pdo, $aula1), true));
checar('  e a resposta avisa que a duracao vai ser medida', ($r['duracao_medir'] ?? null) === true);


// ------------------------------------------------------------
titulo('3. O player reaprende — e quem ja assistiu conclui na hora');
// ------------------------------------------------------------
// Duas alunas na mesma aula: a 9995 esta PARADA (com 12 min ja
// assistidos, foi quem sofreu o bug) e a 9994 abre a aula agora,
// do zero. O player da 9994 e quem ensina a duracao certa.
alunoParado($pdo, $aula1, '9994', 0);

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9994, 'matricula' => '9994',
    'cursoId' => $cursoId,
    'user' => ['id' => 9994, 'nome' => 'Aluna Nova', 'matricula' => '9994',
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-DURACAO'],
]);

[$s, $r] = chamar('POST', "/aluno/aulas/{$aula1}/visto",
    ['segundos' => 30, 'segundos_video' => 30, 'posicao' => 30, 'duracao' => VIDEO_CERTO],
    $tokenAluno);

checar('a batida do player foi aceita', $s === 200, "status {$s}");
checar('a aula aprendeu os 14 min do video novo', duracaoDe($pdo, $aula1) === VIDEO_CERTO,
    'ficou ' . var_export(duracaoDe($pdo, $aula1), true));
checar('🔑 a aluna que estava PARADA com 12 min virou concluida sozinha',
    estaConcluida($pdo, $aula1, '9995'));
checar('  e quem so assistiu 30 segundos NAO concluiu', !estaConcluida($pdo, $aula1, '9994'));


// ------------------------------------------------------------
titulo('4. Corrigir a duracao na mao (o que ela fez as pressas)');
// ------------------------------------------------------------
$aula2 = novaAula($pdo, $moduloId, 2, 'Aula com duracao errada', 'VIDEOERRADO', VIDEO_ERRADO);
alunoParado($pdo, $aula2, '9995', ASSISTIDO);
alunoParado($pdo, $aula2, '9993', 100);   // essa aqui mal comecou

[$s, $r] = chamar('PUT', "/aulas/{$aula2}", [
    'duracao_seg' => VIDEO_CERTO,   // 👈 so a duracao, sem trocar o video
], $tokenAdmin, $cab);

checar('o servidor aceita corrigir so a duracao', $s === 200, "status {$s}");
checar('a duracao nova ficou gravada', duracaoDe($pdo, $aula2) === VIDEO_CERTO);
checar('🔑 quem tinha 12 min virou concluido NA HORA, sem voltar a assistir',
    estaConcluida($pdo, $aula2, '9995'));
checar('  e a resposta conta 1 aluno concluido agora', ($r['concluidos_agora'] ?? null) === 1,
    'veio ' . var_export($r['concluidos_agora'] ?? null, true));
checar('🔒 quem so tinha 100 segundos continua sem concluir', !estaConcluida($pdo, $aula2, '9993'));


// ------------------------------------------------------------
titulo('5. 🔒 O recalculo NUNCA tira conclusao de ninguem');
// ------------------------------------------------------------
// A aula 2 acabou de concluir pra 9995. Se a escola agora trocar
// por um video LONGO, ela nao pode perder o que ja conquistou —
// perderia junto a disciplina seguinte, que ja tinha aberto.
[$s, $r] = chamar('PUT', "/aulas/{$aula2}", ['duracao_seg' => 3600], $tokenAdmin, $cab);

checar('a duracao virou 60 min', duracaoDe($pdo, $aula2) === 3600);
checar('🔒 quem ja constava concluido CONTINUA concluido', estaConcluida($pdo, $aula2, '9995'));
checar('  e ninguem novo foi marcado', ($r['concluidos_agora'] ?? null) === 0);


// ------------------------------------------------------------
titulo('6. Colar o link INTEIRO do mesmo video nao e trocar de video');
// ------------------------------------------------------------
// Acontece toda hora: a pessoa abre a aula pra mexer no titulo e
// cola de novo o link do mesmo video. Apagar a duracao aqui seria
// perder um dado bom por nada.
$aula3 = novaAula($pdo, $moduloId, 3, 'Aula certinha', 'VIDEOCERTOO', VIDEO_CERTO);

[$s, $r] = chamar('PUT', "/aulas/{$aula3}", [
    'titulo'      => 'Aula certinha (titulo novo)',
    'video'       => 'https://www.youtube.com/watch?v=VIDEOCERTOO',
    'duracao_seg' => VIDEO_CERTO,
], $tokenAdmin, $cab);

checar('a aula foi salva', $s === 200, "status {$s}");
checar('🔑 a duracao continua la (o video e o mesmo)', duracaoDe($pdo, $aula3) === VIDEO_CERTO,
    'ficou ' . var_export(duracaoDe($pdo, $aula3), true));


// ------------------------------------------------------------
titulo('7. Duracao digitada junto com o link novo manda no sistema');
// ------------------------------------------------------------
// Quem digita um numero diferente do que estava la esta decidindo
// de proposito. O sistema obedece — a escola sabe o que cadastrou.
$aula4 = novaAula($pdo, $moduloId, 4, 'Aula que vai trocar', 'VIDEOERRADO', VIDEO_ERRADO);

[$s, $r] = chamar('PUT', "/aulas/{$aula4}", [
    'video'       => 'OUTROVIDEOO',
    'duracao_seg' => 600,           // 👈 digitada na mao, 10 min
], $tokenAdmin, $cab);

checar('a duracao digitada foi respeitada', duracaoDe($pdo, $aula4) === 600,
    'ficou ' . var_export(duracaoDe($pdo, $aula4), true));


// ------------------------------------------------------------
titulo('8. Apagar o campo de minutos apaga a duracao');
// ------------------------------------------------------------
// A tela manda duracao_seg = null quando a pessoa esvazia o campo.
// Antes disso nao apagava nada: o numero velho ficava no banco.
$aula5 = novaAula($pdo, $moduloId, 5, 'Aula pra esvaziar', 'VIDEOCERTOO', VIDEO_CERTO);

[$s, $r] = chamar('PUT', "/aulas/{$aula5}", ['duracao_seg' => null], $tokenAdmin, $cab);

checar('a duracao foi apagada', duracaoDe($pdo, $aula5) === null,
    'ficou ' . var_export(duracaoDe($pdo, $aula5), true));
checar('  e a resposta avisa que vai ser medida', ($r['duracao_medir'] ?? null) === true);


// ------------------------------------------------------------
titulo('9. O que NAO pode ter mudado (o resto do cadastro)');
// ------------------------------------------------------------
// Mexer na duracao nao pode ter estragado a edicao comum da aula,
// que e o que a escola faz o dia inteiro.
$aula6 = novaAula($pdo, $moduloId, 6, 'Aula normal', 'VIDEOCERTOO', VIDEO_CERTO);

[$s, $r] = chamar('PUT', "/aulas/{$aula6}", [
    'titulo'    => 'Aula normal renomeada',
    'descricao' => 'Um recado do professor',
], $tokenAdmin, $cab);

$q = $pdo->prepare('SELECT titulo, descricao, duracao_seg FROM aulas WHERE id = ?');
$q->execute([$aula6]);
$dep = $q->fetch();

checar('o titulo mudou',            $dep['titulo'] === 'Aula normal renomeada');
checar('o recado foi salvo',        $dep['descricao'] === 'Um recado do professor');
checar('🔑 e a duracao ficou intacta (ninguem mexeu no video nem nos minutos)',
    (int)$dep['duracao_seg'] === VIDEO_CERTO);
checar('  e nenhum aluno foi marcado a toa', ($r['concluidos_agora'] ?? null) === 0);

// Reenviar a MESMA duracao, sem trocar o video, nao pode mexer em
// ninguem — e o que acontece toda vez que alguem salva a aula sem
// mudar nada.
alunoParado($pdo, $aula6, '9992', ASSISTIDO);
[$s, $r] = chamar('PUT', "/aulas/{$aula6}", ['duracao_seg' => VIDEO_CERTO], $tokenAdmin, $cab);
checar('salvar sem mudar nada nao recalcula ninguem', ($r['concluidos_agora'] ?? null) === 0);
checar('  (o aluno com 12 min segue como estava)', !estaConcluida($pdo, $aula6, '9992'));


// ------------------------------------------------------------
titulo('10. A trava de sempre continua de pe');
// ------------------------------------------------------------
[$s, $r] = chamar('PUT', "/aulas/{$aula6}", ['titulo' => 'Sem token'], null, $cab);
checar('🔒 sem login a edicao e recusada', $s === 401, "status {$s}");


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-DURACAO'")->fetchColumn();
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
