<?php
// ============================================================
// testar-limite-tentativas.php
//
// Confere, contra a API RODANDO, a regra que a direcao pediu em
// 27/08/2026: O ALUNO FAZ CADA EXERCICIO NO MAXIMO 2 VEZES.
// Antes disso ele refazia a vontade.
//
// O QUE ESTE TESTE APERTA, e por que:
//   • as 2 primeiras vezes passam (senao a regra virou 1);
//   • a 3a e recusada AO ABRIR (conforto: ele nao responde uma
//     prova inteira pra descobrir no fim que nao valia);
//   • 🔒 a 3a e recusada AO ENVIAR MESMO SEM ABRIR — este e o
//     teste que importa, porque quem souber o endereco chama a
//     rota de envio direto, sem passar pela tela;
//   • a MELHOR nota continua valendo (a direcao nao pediu pra
//     mudar isso, entao mudar seria erro);
//   • exercicio com tentativas_max = 0 continua sem limite — e a
//     prova de que nada do que ja existia quebrou.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-limite-tentativas.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-TENTATIVAS) e leva tudo
// embora no fim. Nao encosta em conteudo de verdade da escola.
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

echo "TESTE — LIMITE DE 2 TENTATIVAS POR EXERCICIO\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin (a chave reserva)', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-TENTATIVAS'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999998, 'ZZ-TESTE-TENTATIVAS']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
    ->execute([$cursoId, 'Modulo de teste']);
$moduloId = (int)$pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 1, ?, ?, ?, ?, 1)'
)->execute([$moduloId, 'Aula de teste', 'youtube', 'M7lc1UVf-VE', 600]);

$cab = ['X-Unidade-Id' => '1'];

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9998, 'matricula' => '9998',
    'cursoId' => $cursoId,
    'user' => ['id' => 9998, 'nome' => 'Aluno Das Tentativas', 'matricula' => '9998',
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-TENTATIVAS'],
]);

echo "  curso {$cursoId} / modulo {$moduloId} — so para este teste\n";


// ------------------------------------------------------------
titulo('1. Exercicio novo ja nasce com o limite de 2');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'titulo' => 'Quiz do limite', 'sorteio_qtd' => 0,
], $tokenAdmin, $cab);
checar('o professor cria o exercicio', $s === 201 && !empty($r['id']), "status {$s}");
$exId = (int)($r['id'] ?? 0);
if ($exId <= 0) { exit("\nSem exercicio, nao da pra seguir.\n"); }

$max = $pdo->prepare('SELECT tentativas_max FROM exercicios WHERE id = ?');
$max->execute([$exId]);
checar('e ele nasce com tentativas_max = 2 (antes nascia 0 = a vontade)',
    (int)$max->fetchColumn() === 2);

// Duas perguntas, uma alternativa certa em cada.
$questoes = [];
for ($i = 1; $i <= 2; $i++) {
    $questoes[] = [
        'enunciado'    => "Pergunta {$i}: quanto e 2 x {$i}?",
        'peso'         => 1,
        'alternativas' => [
            ['texto' => (string)(2 * $i), 'correta' => true],
            ['texto' => 'errada A',       'correta' => false],
            ['texto' => 'errada B',       'correta' => false],
        ],
    ];
}
[$s] = chamar('PUT', "/exercicios/{$exId}/questoes", ['questoes' => $questoes], $tokenAdmin, $cab);
checar('as perguntas foram salvas', $s === 200, "status {$s}");

/** Le do banco o gabarito, pra poder responder certo ou errado de proposito. */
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


// ------------------------------------------------------------
titulo('2. As duas tentativas que ele TEM');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exId}", null, $tokenAluno);
checar('1a vez: abre normalmente', $s === 200, "status {$s}");
checar('  e a tela sabe que o limite e 2', ($r['meu_historico']['maximo'] ?? 0) === 2);
checar('  e que ele tem 2 pela frente',    ($r['meu_historico']['restantes'] ?? 0) === 2);

[$s, $r] = chamar('POST', "/aluno/exercicios/{$exId}/responder",
    ['respostas' => gabarito($pdo, $exId, true)], $tokenAluno);
checar('1a vez: envia e tira nota cheia', $s === 200 && (float)($r['nota'] ?? 0) > 0, "status {$s}");
$notaBoa = (float)($r['nota'] ?? 0);
checar('  ainda pode refazer',        ($r['pode_refazer'] ?? null) === true);
checar('  e ja usou 1 de 2',          ($r['tentativas_usadas'] ?? 0) === 1);

[$s, $r] = chamar('GET', "/aluno/exercicios/{$exId}", null, $tokenAluno);
checar('2a vez: abre normalmente', $s === 200, "status {$s}");
checar('  e a tela avisa que so resta 1 (a ultima)', ($r['meu_historico']['restantes'] ?? 0) === 1);

// De proposito ERRA tudo na 2a, pra provar que a melhor nota manda.
[$s, $r] = chamar('POST', "/aluno/exercicios/{$exId}/responder",
    ['respostas' => gabarito($pdo, $exId, false)], $tokenAluno);
checar('2a vez: envia (errando tudo de proposito)', $s === 200, "status {$s}");
checar('  agora NAO pode mais refazer', ($r['pode_refazer'] ?? null) === false);
checar('  e usou 2 de 2',               ($r['tentativas_usadas'] ?? 0) === 2);


// ------------------------------------------------------------
titulo('3. 🔒 A TERCEIRA NAO PASSA');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exId}", null, $tokenAluno);
checar('3a vez: ABRIR e recusado (409)', $s === 409, "status {$s}");
checar('  e a mensagem explica o motivo',
    str_contains((string)($r['message'] ?? $r['error'] ?? ''), 'limite'));

// 🔒 O TESTE MAIS IMPORTANTE DO ARQUIVO.
// Esconder o botao nao e seguranca: quem souber o endereco chama
// a rota de envio direto, sem nunca abrir a tela.
[$s, $r] = chamar('POST', "/aluno/exercicios/{$exId}/responder",
    ['respostas' => gabarito($pdo, $exId, true)], $tokenAluno);
checar('3a vez: ENVIAR DIRETO, sem abrir, tambem e recusado (409)', $s === 409, "status {$s}");

$conta = $pdo->prepare(
    'SELECT COUNT(*) FROM tentativas WHERE exercicio_id = ? AND matricula = ? AND enviada_em IS NOT NULL'
);
$conta->execute([$exId, '9998']);
checar('  e nenhuma tentativa a mais foi gravada (continuam 2)', (int)$conta->fetchColumn() === 2);


// ------------------------------------------------------------
titulo('4. A melhor nota continua valendo');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/aluno/exercicios', null, $tokenAluno);
$meu = null;
foreach (($r['exercicios'] ?? []) as $e) { if ((int)$e['id'] === $exId) { $meu = $e; } }
checar('o exercicio aparece na lista do aluno', $meu !== null);
checar('  a nota mostrada e a MELHOR (a 1a), nao a ultima',
    $meu && abs((float)$meu['minha_melhor_nota'] - $notaBoa) < 0.01,
    'mostrou ' . ($meu['minha_melhor_nota'] ?? '?') . ', esperava ' . $notaBoa);
checar('  a lista diz que ele nao pode mais refazer', $meu && $meu['pode_refazer'] === false);
checar('  e diz qual e o limite',                     $meu && (int)$meu['tentativas_max'] === 2);


// ------------------------------------------------------------
titulo('5. Regressao — exercicio SEM limite continua sem limite');
// ------------------------------------------------------------
// tentativas_max = 0 e o que os exercicios antigos guardavam. A
// migracao troca por 2, mas o codigo tem que continuar entendendo
// o 0 — senao um exercicio que a migracao nao alcancar trava o
// aluno sem ninguem entender por que.
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'titulo' => 'Quiz sem limite', 'sorteio_qtd' => 0,
], $tokenAdmin, $cab);
$exLivre = (int)($r['id'] ?? 0);
$pdo->prepare('UPDATE exercicios SET tentativas_max = 0 WHERE id = ?')->execute([$exLivre]);
chamar('PUT', "/exercicios/{$exLivre}/questoes", ['questoes' => $questoes], $tokenAdmin, $cab);

for ($vez = 1; $vez <= 3; $vez++) {
    [$s] = chamar('POST', "/aluno/exercicios/{$exLivre}/responder",
        ['respostas' => gabarito($pdo, $exLivre, true)], $tokenAluno);
    checar("sem limite: a {$vez}a vez passa", $s === 200, "status {$s}");
}


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-TENTATIVAS'")->fetchColumn();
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
