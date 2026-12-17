<?php
// ============================================================
// testar-duvidas.php
//
// Confere, contra a API RODANDO, a 26a ENTREGA:
// O CHAT DE DUVIDAS DO ALUNO COM O PROFESSOR.
//
// A REGRA, em portugues:
//   • o aluno abre a duvida NA AULA, e ela vai para o PROFESSOR
//     DAQUELA DISCIPLINA;
//   • disciplina SEM professor definido -> a duvida vai para a
//     COORDENACAO. 🔥 E a saida que impede a pergunta de sumir em
//     silencio, e e o caso de TODA disciplina no dia do deploy;
//   • o prazo e de 5 DIAS UTEIS, gravado na abertura — e, desde
//     10/09/2026, RENOVADO a cada mensagem nova do aluno que chega
//     depois de uma resposta (secao 5b);
//   • professor ve so o que e dele; coordenacao ve a unidade
//     inteira, porque e ela que cobra.
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: aqui os erros sao de
// PRIVACIDADE (um aluno lendo a conversa de outro, um professor
// lendo a de uma disciplina que nao e dele) e de SUMICO (a
// pergunta que nao chega em fila nenhuma). Nenhum dos dois da
// tela vermelha — os dois passam despercebidos por meses.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-duvidas.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-DUVIDAS) e as proprias contas
// de professor, e leva tudo embora no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';
require $RAIZ . '/backend/lib/Duvidas.php';

const API = 'http://localhost:8000/api';
const MAT_A = '9971';   // a aluna que pergunta
const MAT_B = '9972';   // o colega, que NAO pode ler nada dela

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
echo "TESTE — O CHAT DE DUVIDAS DO ALUNO COM O PROFESSOR\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenSuper = $r['token'] ?? '';
if ($tokenSuper === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$cab = ['X-Unidade-Id' => '1'];

// Faxina do que possa ter sobrado.
$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-DUVIDAS'");
$pdo->exec("DELETE FROM usuarios WHERE usuario IN ('zz-prof-a', 'zz-prof-b')");
$pdo->prepare('DELETE FROM alunos WHERE matricula IN (?, ?)')->execute([MAT_A, MAT_B]);

// --- O curso: 1 modulo, 2 disciplinas, 1 aula em cada ---
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999991, 'ZZ-TESTE-DUVIDAS']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)')
    ->execute([$cursoId, 'Modulo unico']);
$moduloId = (int)$pdo->lastInsertId();

$discs = [];
$aulas = [];
foreach (['Anatomia', 'Biosseguranca'] as $i => $nome) {
    $pdo->prepare('INSERT INTO disciplinas (modulo_id, titulo, ordem, ativo) VALUES (?, ?, ?, 1)')
        ->execute([$moduloId, $nome, $i + 1]);
    $discs[$nome] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, disciplina_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, ?, 1, ?, ?, ?, ?, 1)'
    )->execute([$moduloId, $discs[$nome], "Aula de {$nome}", 'youtube', 'M7lc1UVf-VE', 600]);
    $aulas[$nome] = (int)$pdo->lastInsertId();
}

// --- Duas contas de professor ---
$profs = [];
foreach (['zz-prof-a' => 'Prof Marcia', 'zz-prof-b' => 'Prof Joao'] as $usuario => $nome) {
    $pdo->prepare(
        "INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo)
         VALUES (1, ?, ?, ?, 'professor', 1)"
    )->execute([$usuario, password_hash('zz-teste-' . $usuario, PASSWORD_DEFAULT), $nome]);
    $profs[$usuario] = (int)$pdo->lastInsertId();
}

/** O cracha de um admin, montado aqui pra nao depender do login. */
function crachaAdmin(int $id, string $nome, string $role, ?int $unidadeId): string
{
    return Jwt::encode([
        'role' => 'admin', 'adminId' => $id, 'adminRole' => $role, 'unidadeId' => $unidadeId,
        'user' => ['id' => $id, 'nome' => $nome, 'role' => 'admin', 'adminRole' => $role],
    ]);
}

$tokenProfA = crachaAdmin($profs['zz-prof-a'], 'Prof Marcia', 'professor', 1);
$tokenProfB = crachaAdmin($profs['zz-prof-b'], 'Prof Joao', 'professor', 1);

/** O cracha de um aluno. */
function crachaAluno(string $matricula, string $nome, int $cursoId): string
{
    return Jwt::encode([
        'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => (int)$matricula,
        'matricula' => $matricula, 'cursoId' => $cursoId,
        'user' => ['id' => (int)$matricula, 'nome' => $nome, 'matricula' => $matricula,
                   'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-DUVIDAS'],
    ]);
}

$tokenA = crachaAluno(MAT_A, 'Aluna Duvidosa', $cursoId);
$tokenB = crachaAluno(MAT_B, 'Colega Curioso', $cursoId);

// Os dois alunos com prazo aberto e o curso liberado.
foreach ([MAT_A => 'Aluna Duvidosa', MAT_B => 'Colega Curioso'] as $mat => $nome) {
    $pdo->prepare(
        'INSERT INTO alunos (unidade_id, matricula, nome, curso_id, data_entrada)
              VALUES (1, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE nome = VALUES(nome), curso_id = VALUES(curso_id),
                                 data_entrada = VALUES(data_entrada)'
    )->execute([$mat, $nome, $cursoId, Trilha::hoje()]);
}

echo "  curso {$cursoId} — disciplinas " . implode(', ', $discs)
   . " — professores " . implode(', ', $profs) . "\n";


// ------------------------------------------------------------
titulo('1. O PRAZO — 5 DIAS UTEIS, pulando o fim de semana');
// ------------------------------------------------------------
// 🔒 O que este bloco pega: uma conta em dias CORRIDOS daria ao
// professor 3 dias de trabalho quando a pergunta cai na quarta.
$casos = [
    // aberta em      -> vence em        (dia da semana)
    ['2026-09-07', '2026-09-14'],  // segunda -> segunda seguinte
    ['2026-09-09', '2026-09-16'],  // quarta  -> quarta seguinte
    ['2026-09-11', '2026-09-18'],  // sexta   -> sexta seguinte
    ['2026-09-12', '2026-09-18'],  // sabado  -> sexta seguinte
    ['2026-09-13', '2026-09-18'],  // domingo -> sexta seguinte
];
foreach ($casos as [$de, $ate]) {
    $veio = Duvidas::prazoDe($de);
    checar("aberta em {$de} vence em {$ate}", $veio === $ate, "veio {$veio}");
}
checar('🔒 e o prazo NUNCA cai num sabado ou domingo', (function () {
    for ($i = 0; $i < 40; $i++) {
        $dia = (new DateTimeImmutable('2026-09-01'))->modify("+{$i} days")->format('Y-m-d');
        if ((int)(new DateTimeImmutable(Duvidas::prazoDe($dia)))->format('N') > 5) { return false; }
    }
    return true;
})());


// ------------------------------------------------------------
titulo('2. 🔥 DISCIPLINA SEM PROFESSOR: a duvida vai pra COORDENACAO');
// ------------------------------------------------------------
// E o caso de TODA disciplina no dia do deploy. Se esta parte
// falhar, a pergunta do aluno nao aparece em fila nenhuma — e
// ninguem descobre, porque nada da erro.
[$s, $r] = chamar('POST', "/aluno/aulas/{$aulas['Anatomia']}/duvidas",
    ['assunto' => 'Duvida sem dono', 'texto' => 'Professor, nao entendi a parte do coracao.'],
    $tokenA);
checar('a aluna abre a duvida', $s === 201 && !empty($r['id']), "status {$s} — " . ($r['message'] ?? ''));
$duvidaOrfa = (int)($r['id'] ?? 0);

$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaOrfa}")->fetch();
checar('🔑 ela nasce SEM professor (a disciplina nao tem dono)',
    $linha && $linha['professor_id'] === null);
checar('  com o prazo gravado, 5 dias uteis a frente',
    ($linha['prazo_em'] ?? '') === Duvidas::prazoDe(), 'veio ' . ($linha['prazo_em'] ?? '?'));
checar('  e guardando de onde veio (curso, modulo, disciplina, aula)',
    (int)$linha['curso_id'] === $cursoId
    && (int)$linha['modulo_id'] === $moduloId
    && (int)$linha['disciplina_id'] === $discs['Anatomia']
    && (int)$linha['aula_id'] === $aulas['Anatomia']);

// A COORDENACAO ve.
[$s, $r] = chamar('GET', '/duvidas', null, $tokenSuper, $cab);
checar('a coordenacao abre a fila', $s === 200, "status {$s}");
$naFila = null;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaOrfa) { $naFila = $d; } }
checar('🔥 e a duvida orfa ESTA la', $naFila !== null);
checar('  marcada como sem professor definido', ($naFila['sem_dono'] ?? null) === true);

// O PROFESSOR NAO ve (nao e dele).
[$s, $r] = chamar('GET', '/duvidas', null, $tokenProfA, $cab);
$viu = false;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaOrfa) { $viu = true; } }
checar('🔒 e o professor NAO ve a duvida que nao e dele', !$viu);


// ------------------------------------------------------------
titulo('3. 🔑 COM PROFESSOR: a duvida vai direto pra ele');
// ------------------------------------------------------------
[$s] = chamar('PUT', "/disciplinas/{$discs['Anatomia']}",
    ['professor_id' => $profs['zz-prof-a']], $tokenSuper, $cab);
checar('a coordenacao poe a Marcia na Anatomia', $s === 200, "status {$s}");

[$s] = chamar('PUT', "/disciplinas/{$discs['Biosseguranca']}",
    ['professor_id' => $profs['zz-prof-b']], $tokenSuper, $cab);
checar('  e o Joao na Biosseguranca', $s === 200, "status {$s}");

[$s, $r] = chamar('POST', "/aluno/aulas/{$aulas['Anatomia']}/duvidas",
    ['assunto' => 'Duvida de Anatomia', 'texto' => 'Como funciona a circulacao?'], $tokenA);
checar('a aluna abre uma duvida de Anatomia', $s === 201, "status {$s}");
$duvidaA = (int)($r['id'] ?? 0);

// 🪤 A 2a DISCIPLINA ESTA TRANCADA ate a 1a ser concluida (regra
// de 29/08/2026), e a rota de abrir duvida respeita isso — o
// aluno nao pergunta sobre aula que ele nem pode assistir, porque
// a PERGUNTA em si ja entregaria o conteudo dela.
//
// Entao a aluna assiste a aula de Anatomia primeiro, como faria
// de verdade. Sem isto o teste levava 423 e parecia defeito.
$pdo->prepare(
    'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
     VALUES (?, 1, ?, 1, 600, 600)
     ON DUPLICATE KEY UPDATE concluida = 1'
)->execute([$aulas['Anatomia'], MAT_A]);

[$s, $r] = chamar('POST', "/aluno/aulas/{$aulas['Biosseguranca']}/duvidas",
    ['assunto' => 'Duvida de Biosseguranca', 'texto' => 'Qual EPI usar?'], $tokenA);
checar('e outra de Biosseguranca (depois de concluir a 1a disciplina)',
    $s === 201, "status {$s} — " . ($r['message'] ?? ''));
$duvidaB = (int)($r['id'] ?? 0);

// A Marcia ve SO a dela.
[$s, $r] = chamar('GET', '/duvidas', null, $tokenProfA, $cab);
$ids = array_map(fn($d) => (int)$d['id'], $r['duvidas'] ?? []);
checar('🔑 a Marcia ve a duvida de Anatomia', in_array($duvidaA, $ids, true));
checar('🔒 e NAO ve a de Biosseguranca', !in_array($duvidaB, $ids, true), 'ids: ' . implode(',', $ids));
checar('  a tela dela sabe que e uma lista so dela', ($r['so_minhas'] ?? null) === true);

// A coordenacao ve as duas.
[$s, $r] = chamar('GET', '/duvidas', null, $tokenSuper, $cab);
$ids = array_map(fn($d) => (int)$d['id'], $r['duvidas'] ?? []);
checar('a coordenacao ve as DUAS', in_array($duvidaA, $ids, true) && in_array($duvidaB, $ids, true));
checar('  e a tela dela sabe que nao e so dela', ($r['so_minhas'] ?? null) === false);

// 🔒 E o porteiro na CONVERSA, nao so na lista.
[$s] = chamar('GET', "/duvidas/{$duvidaB}", null, $tokenProfA, $cab);
checar('🔒 trocando o numero no endereco, a Marcia leva 404 na duvida do Joao',
    $s === 404, "status {$s}");
[$s] = chamar('POST', "/duvidas/{$duvidaB}/mensagens", ['texto' => 'invadindo'], $tokenProfA, $cab);
checar('🔒 e tambem nao consegue RESPONDER nela', $s === 404, "status {$s}");


// ------------------------------------------------------------
titulo('4. 🔒 UM ALUNO NAO LE A CONVERSA DO OUTRO');
// ------------------------------------------------------------
// A conversa e do aluno com a escola, nao um forum.
[$s, $r] = chamar('GET', "/aluno/aulas/{$aulas['Anatomia']}/duvidas", null, $tokenB);
checar('o colega abre a aula', $s === 200, "status {$s}");
checar('🔒 e nao ve duvida nenhuma da colega', count($r['duvidas'] ?? []) === 0,
    'viu ' . count($r['duvidas'] ?? []));

[$s] = chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenB);
checar('🔒 e adivinhando o numero, leva 404', $s === 404, "status {$s}");

[$s] = chamar('POST', "/aluno/duvidas/{$duvidaA}/mensagens", ['texto' => 'oi'], $tokenB);
checar('🔒 e tambem nao consegue escrever nela', $s === 404, "status {$s}");


// ------------------------------------------------------------
titulo('5. A CONVERSA — vai e volta dos dois lados');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/duvidas/{$duvidaA}", null, $tokenProfA, $cab);
checar('a Marcia abre a conversa', $s === 200, "status {$s}");
checar('  e ve a pergunta da aluna',
    count($r['mensagens'] ?? []) === 1 && ($r['mensagens'][0]['de'] ?? '') === 'aluno');
checar('  com a origem escrita (disciplina e aula)',
    ($r['duvida']['disciplina'] ?? '') === 'Anatomia'
    && ($r['duvida']['aula'] ?? '') === 'Aula de Anatomia');
// 🪤 A CHAVE, nao o `??`: `null ?? 'x'` da 'x', e a conferencia
// nunca passaria por mais certo que o sistema estivesse.
checar('  e ainda sem resposta',
    array_key_exists('respondida_em', $r['duvida']) && $r['duvida']['respondida_em'] === null);

[$s] = chamar('POST', "/duvidas/{$duvidaA}/mensagens",
    ['texto' => 'O coracao bombeia o sangue em dois circuitos.'], $tokenProfA, $cab);
checar('a Marcia responde', $s === 201, "status {$s}");

$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 e o relogio do prazo PAROU (respondida_em carimbada)',
    !empty($linha['respondida_em']));
$carimbo = $linha['respondida_em'];

// 🔑 A segunda resposta NAO pode mexer no carimbo: senao a duvida
// nunca constaria como respondida no dia em que realmente foi.
sleep(1);
chamar('POST', "/duvidas/{$duvidaA}/mensagens", ['texto' => 'Qualquer coisa, me chame.'],
    $tokenProfA, $cab);
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 a 2a resposta NAO empurra a data da primeira',
    $linha['respondida_em'] === $carimbo,
    "era {$carimbo}, virou " . $linha['respondida_em']);

// O aluno le a resposta, com o nome de quem respondeu.
[$s, $r] = chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenA);
checar('a aluna ve a conversa', $s === 200, "status {$s}");
checar('  com as 3 mensagens', count($r['mensagens'] ?? []) === 3);
checar('🔑 e o nome de quem respondeu, gravado na mensagem',
    ($r['mensagens'][1]['autor'] ?? '') === 'Prof Marcia',
    'veio ' . ($r['mensagens'][1]['autor'] ?? '?'));
checar('  e ela sabe que ja foi respondida', ($r['duvida']['respondida'] ?? null) === true);

// 🔒 O aluno NAO recebe de quem e a duvida por dentro.
checar('🔒 o pacote do aluno nao carrega o dono nem a matricula dele',
    !array_key_exists('professor', $r['duvida']) && !array_key_exists('sem_dono', $r['duvida']));

[$s] = chamar('POST', "/aluno/duvidas/{$duvidaA}/mensagens",
    ['texto' => 'Entendi, obrigada!'], $tokenA);
checar('a aluna escreve de volta', $s === 201, "status {$s}");


// ------------------------------------------------------------
titulo('5b. 🔑 CADA MENSAGEM NOVA DO ALUNO ABRE UM PRAZO NOVO (10/09/2026)');
// ------------------------------------------------------------
// O pedido dela: "pergunta: prazo de 5 dias > a escola responde >
// o aluno manda outra mensagem: prazo de 5 dias".
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 a mensagem nova da aluna RELIGA o relogio (carimbo apagado)',
    $linha['respondida_em'] === null, 'ficou ' . var_export($linha['respondida_em'], true));
checar('🔑 com um prazo NOVO de 5 dias uteis, contado de hoje',
    $linha['prazo_em'] === Duvidas::prazoDe(), 'veio ' . $linha['prazo_em']);

[$s, $r] = chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenA);
checar('  e a aluna volta a ler que esta esperando resposta',
    ($r['duvida']['respondida'] ?? null) === false);

[$s, $r] = chamar('GET', "/duvidas/{$duvidaA}", null, $tokenProfA, $cab);
checar('  e na fila da Marcia ela volta a "Aguardando resposta"',
    array_key_exists('respondida_em', $r['duvida'] ?? []) && $r['duvida']['respondida_em'] === null
    && ($r['duvida']['atrasada'] ?? null) === false);

// 🔑 Insistir ENQUANTO JA ESPERA nao pode empurrar o prazo: quanto
// mais o aluno cobrasse, mais tempo a escola ganharia.
$ontem = (new DateTimeImmutable(Trilha::hoje()))->modify('-1 day')->format('Y-m-d');
$pdo->prepare('UPDATE duvidas SET prazo_em = ? WHERE id = ?')->execute([$ontem, $duvidaA]);
[$s] = chamar('POST', "/aluno/duvidas/{$duvidaA}/mensagens", ['texto' => 'E ai, professora?'], $tokenA);
checar('a aluna cobra a resposta', $s === 201, "status {$s}");
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 escrever de novo ENQUANTO espera NAO empurra o prazo',
    $linha['prazo_em'] === $ontem, "era {$ontem}, virou " . $linha['prazo_em']);
[$s, $r] = chamar('GET', "/duvidas/{$duvidaA}", null, $tokenProfA, $cab);
checar('  e ela continua marcada como atrasada', ($r['duvida']['atrasada'] ?? null) === true);

// 🔒 A pergunta da vez sem resposta nao pode ser varrida da fila.
[$s] = chamar('POST', "/duvidas/{$duvidaA}/fechar", [], $tokenProfA, $cab);
checar('🔒 encerrar com a mensagem nova do aluno SEM resposta e recusado', $s === 409, "status {$s}");

[$s] = chamar('POST', "/duvidas/{$duvidaA}/mensagens",
    ['texto' => 'Por nada! Bons estudos.'], $tokenProfA, $cab);
checar('a Marcia responde a mensagem da vez', $s === 201, "status {$s}");
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 e a resposta para o relogio de novo', !empty($linha['respondida_em']));
[$s, $r] = chamar('GET', "/duvidas/{$duvidaA}", null, $tokenProfA, $cab);
checar('  e ela deixa de ser atrasada', ($r['duvida']['atrasada'] ?? null) === false);


// ------------------------------------------------------------
titulo('6. ENCERRAR e REABRIR');
// ------------------------------------------------------------
// 🔒 Fechar sem responder seria o jeito silencioso de limpar a
// fila sem atender ninguem.
[$s] = chamar('POST', "/duvidas/{$duvidaOrfa}/fechar", [], $tokenSuper, $cab);
checar('🔒 encerrar SEM ter respondido e recusado', $s === 409, "status {$s}");

[$s] = chamar('POST', "/duvidas/{$duvidaA}/fechar", [], $tokenProfA, $cab);
checar('encerrar depois de responder funciona', $s === 200, "status {$s}");

[$s, $r] = chamar('GET', '/duvidas?situacao=abertas', null, $tokenProfA, $cab);
$ids = array_map(fn($d) => (int)$d['id'], $r['duvidas'] ?? []);
checar('  e ela sai da lista de abertas', !in_array($duvidaA, $ids, true));

[$s, $r] = chamar('GET', '/duvidas?situacao=todas', null, $tokenProfA, $cab);
$ids = array_map(fn($d) => (int)$d['id'], $r['duvidas'] ?? []);
checar('  mas continua em "todas"', in_array($duvidaA, $ids, true));

// 🔑 O aluno escrevendo REABRE. Obrigar ele a abrir outra duvida
// jogaria fora a conversa toda que veio antes.
[$s] = chamar('POST', "/aluno/duvidas/{$duvidaA}/mensagens",
    ['texto' => 'Voltei: surgiu outra duvida no mesmo ponto.'], $tokenA);
checar('a aluna escreve numa duvida encerrada', $s === 201, "status {$s}");
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 e isso REABRE a duvida sozinho', $linha['fechada_em'] === null);
checar('🔑 com prazo novo, porque e uma pergunta nova',
    $linha['respondida_em'] === null && $linha['prazo_em'] === Duvidas::prazoDe(),
    'respondida_em ' . var_export($linha['respondida_em'], true) . ', prazo ' . $linha['prazo_em']);


// ------------------------------------------------------------
titulo('7. 🔴 A DUVIDA ATRASADA');
// ------------------------------------------------------------
// Empurra o prazo pra ontem, sem mexer no resto.
$pdo->prepare('UPDATE duvidas SET prazo_em = ? WHERE id = ?')
    ->execute([(new DateTimeImmutable(Trilha::hoje()))->modify('-1 day')->format('Y-m-d'), $duvidaOrfa]);

[$s, $r] = chamar('GET', '/duvidas', null, $tokenSuper, $cab);
$orfa = null; $primeira = null;
foreach ($r['duvidas'] ?? [] as $i => $d) {
    if ((int)$d['id'] === $duvidaOrfa) { $orfa = $d; }
    if ($i === 0) { $primeira = $d; }
}
checar('🔴 ela aparece marcada como atrasada', ($orfa['atrasada'] ?? null) === true);
checar('  e o resumo conta as vencidas', (int)($r['resumo']['vencidas'] ?? 0) >= 1);
checar('🔑 e ela sobe pro TOPO da fila (a ordem e a da cobranca)',
    (int)($primeira['id'] ?? 0) === $duvidaOrfa,
    'no topo veio a ' . ($primeira['id'] ?? '?'));

// O ALUNO tambem ve que passou do prazo — foi a escolha dela.
[$s, $r] = chamar('GET', '/aluno/duvidas', null, $tokenA);
$minha = null;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaOrfa) { $minha = $d; } }
checar('o aluno ve a dele marcada como atrasada', ($minha['atrasada'] ?? null) === true);
checar('  e recebe o numero de dias pra escrever na tela',
    (int)($r['dias_para_responder'] ?? 0) === 5);

// 🔑 Respondida NAO e atrasada, mesmo com um prazo antigo vencido:
// o que conta e se a mensagem DA VEZ do aluno ja teve resposta.
// (A secao 6 terminou com a aluna escrevendo, entao a Marcia
// responde primeiro.)
chamar('POST', "/duvidas/{$duvidaA}/mensagens", ['texto' => 'Pode perguntar, sim.'],
    $tokenProfA, $cab);
$pdo->prepare('UPDATE duvidas SET prazo_em = ? WHERE id = ?')
    ->execute([(new DateTimeImmutable(Trilha::hoje()))->modify('-9 days')->format('Y-m-d'), $duvidaA]);
[$s, $r] = chamar('GET', '/duvidas?situacao=todas', null, $tokenProfA, $cab);
$resp = null;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaA) { $resp = $d; } }
checar('🔑 duvida ja respondida NAO fica marcada como atrasada',
    ($resp['atrasada'] ?? null) === false);


// ------------------------------------------------------------
titulo('8. 🔒 O QUE O SERVIDOR RECUSA');
// ------------------------------------------------------------
[$s] = chamar('POST', "/aluno/aulas/{$aulas['Anatomia']}/duvidas",
    ['assunto' => '', 'texto' => 'sem titulo'], $tokenA);
checar('🔒 duvida sem titulo', $s === 400, "status {$s}");

[$s] = chamar('POST', "/aluno/aulas/{$aulas['Anatomia']}/duvidas",
    ['assunto' => 'so o titulo', 'texto' => '   '], $tokenA);
checar('🔒 duvida sem texto', $s === 400, "status {$s}");

[$s] = chamar('POST', "/aluno/aulas/{$aulas['Anatomia']}/duvidas",
    ['assunto' => 'gigante', 'texto' => str_repeat('a', 4001)], $tokenA);
checar('🔒 texto absurdo de longo', $s === 400, "status {$s}");

[$s] = chamar('POST', '/aluno/aulas/98765432/duvidas',
    ['assunto' => 'x', 'texto' => 'y'], $tokenA);
checar('🔒 aula que nao existe da 404', $s === 404, "status {$s}");

[$s] = chamar('GET', '/duvidas', null, null, $cab);
checar('🔒 sem login, a fila nao abre', $s === 401, "status {$s}");

[$s] = chamar('GET', '/aluno/duvidas', null, null);
checar('🔒 sem login, as duvidas do aluno nao abrem', $s === 401, "status {$s}");

// 🔒 O ALUNO nao entra na fila da escola, nem por engano.
[$s] = chamar('GET', '/duvidas', null, $tokenA, $cab);
checar('🔒 o cracha de ALUNO nao abre a fila da escola', $s === 403, "status {$s}");

// 🔒 E nao da pra pendurar a disciplina num usuario de outra
// unidade — as duvidas sumiriam da fila de quem deveria ver.
$pdo->prepare("INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo)
               VALUES (2, 'zz-prof-outra', ?, 'Prof De Outra Unidade', 'professor', 1)")
    ->execute([password_hash('zz', PASSWORD_DEFAULT)]);
$deOutra = (int)$pdo->lastInsertId();
[$s] = chamar('PUT', "/disciplinas/{$discs['Anatomia']}",
    ['professor_id' => $deOutra], $tokenSuper, $cab);
checar('🔒 professor de OUTRA unidade e recusado', $s === 400, "status {$s}");
$pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$deOutra]);


// ------------------------------------------------------------
titulo('9. 🔑 O PROFESSOR SAIU DA ESCOLA');
// ------------------------------------------------------------
// A conta e apagada. As disciplinas dele voltam a ficar sem dono
// (e as duvidas novas caem na coordenacao), e as conversas
// antigas NAO se perdem.
$pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$profs['zz-prof-b']]);

$linha = $pdo->query("SELECT professor_id FROM disciplinas WHERE id = {$discs['Biosseguranca']}")->fetch();
checar('🔑 a disciplina dele volta a ficar sem dono', $linha['professor_id'] === null);

[$s, $r] = chamar('GET', "/duvidas/{$duvidaB}", null, $tokenSuper, $cab);
checar('🔑 e a conversa dele continua inteira', $s === 200, "status {$s}");
checar('  agora na fila da coordenacao', ($r['duvida']['sem_dono'] ?? null) === true);

// 🔥 E a MENSAGEM continua assinada com o nome de quem escreveu,
// mesmo com a conta apagada.
chamar('POST', "/duvidas/{$duvidaB}/mensagens", ['texto' => 'resposta antes de sair'],
    $tokenSuper, $cab);
$msg = $pdo->query("SELECT autor_nome FROM duvida_mensagens
                     WHERE duvida_id = {$duvidaB} AND autor_tipo = 'escola' LIMIT 1")->fetch();
checar('🔑 a mensagem guarda o nome de quem assinou', !empty($msg['autor_nome']));


// ------------------------------------------------------------
titulo('10. A LISTA DE QUEM PODE SER DONO');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/professores', null, $tokenSuper, $cab);
checar('a lista abre', $s === 200, "status {$s}");
$nomes = array_column($r['professores'] ?? [], 'nome');
checar('  e traz a professora da unidade', in_array('Prof Marcia', $nomes, true),
    implode(' | ', $nomes));

[$s] = chamar('GET', '/professores', null, null, $cab);
checar('🔒 sem login nao abre', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('11. 🔔 OS AVISOS E O ALUNO ENCERRANDO (10/09/2026)');
// ------------------------------------------------------------
// Os pedidos dela depois de testar a 26a: aviso de resposta nova
// pro aluno, aviso de mensagem nova pra escola, e o aluno podendo
// encerrar a propria duvida. As tres duvidas de teste sao da aluna
// A; o colega B nao tem nenhuma.

function contaEsperando(array $fila): int
{
    return count(array_filter($fila['duvidas'] ?? [],
        fn($d) => $d['respondida_em'] === null && $d['fechada_em'] === null));
}

// --- A bolinha do ALUNO ---
[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenB);
$novasDoColega = (int)($r['novas'] ?? -1);

chamar('POST', "/duvidas/{$duvidaA}/mensagens", ['texto' => 'Mais uma dica: revise o capitulo 3.'],
    $tokenProfA, $cab);

[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenA);
checar('a bolinha da aluna responde', $s === 200, "status {$s}");
$novasAntes = (int)($r['novas'] ?? -1);
// A duvidaA (a Marcia acabou de escrever) e a duvidaB (a
// coordenacao escreveu na secao 9) tem resposta que ela nao abriu.
checar('🔔 e conta as duvidas com resposta que ela ainda nao abriu',
    $novasAntes === 2, "novas {$novasAntes}");

[$s, $r] = chamar('GET', '/aluno/duvidas', null, $tokenA);
$minha = null;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaA) { $minha = $d; } }
checar('🔔 na lista dela, a duvida vem marcada como resposta nova',
    ($minha['nova_resposta'] ?? null) === true);
checar('  e a lista traz o mesmo total da bolinha', (int)($r['novas'] ?? -1) === $novasAntes);

// 🔑 Abrir a conversa e LER.
chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenA);
[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenA);
checar('🔑 abrir a conversa APAGA o aviso daquela duvida',
    (int)($r['novas'] ?? -1) === $novasAntes - 1, 'novas ' . ($r['novas'] ?? '?'));
[$s, $r] = chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenA);
checar('  e ela deixa de vir como resposta nova', ($r['duvida']['nova_resposta'] ?? null) === false);

// A resposta seguinte volta a ser novidade.
chamar('POST', "/duvidas/{$duvidaA}/mensagens", ['texto' => 'Esqueci: tem video extra.'],
    $tokenProfA, $cab);
[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenA);
checar('🔔 e a PROXIMA resposta acende de novo', (int)($r['novas'] ?? -1) === $novasAntes,
    'novas ' . ($r['novas'] ?? '?'));

// 🔒 A bolinha e so dela.
[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenB);
checar('🔒 o colega nao conta as respostas que foram pra ela',
    (int)($r['novas'] ?? -1) === $novasDoColega, "antes {$novasDoColega}, agora " . ($r['novas'] ?? '?'));

// 🔑 A mensagem que ELA escreve nao vira aviso pra ela mesma.
chamar('GET', "/aluno/duvidas/{$duvidaA}", null, $tokenA);   // le tudo
chamar('POST', "/aluno/duvidas/{$duvidaA}/mensagens", ['texto' => 'Obrigada de novo!'], $tokenA);
[$s, $r] = chamar('GET', '/aluno/duvidas/avisos', null, $tokenA);
checar('🔑 a mensagem que ELA escreveu nao acende a bolinha dela',
    (int)($r['novas'] ?? -1) === $novasAntes - 1, 'novas ' . ($r['novas'] ?? '?'));

// --- A bolinha da ESCOLA ---
[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenSuper, $cab);
checar('a bolinha do painel responde', $s === 200, "status {$s}");
$esperandoSuper = (int)($r['aguardando'] ?? -1);
[$s2, $fila] = chamar('GET', '/duvidas?situacao=abertas', null, $tokenSuper, $cab);
checar('🔔 e conta exatamente as que esperam resposta na fila',
    $esperandoSuper === contaEsperando($fila),
    "bolinha {$esperandoSuper}, fila " . contaEsperando($fila));
checar('  e as atrasadas batem com o resumo da fila',
    (int)($r['atrasadas'] ?? -1) === (int)($fila['resumo']['vencidas'] ?? -2));
$esperandoIds = array_map(fn($d) => (int)$d['id'],
    array_filter($fila['duvidas'] ?? [], fn($d) => $d['respondida_em'] === null));
checar('🔑 a mensagem nova da aluna ACENDE a bolinha da escola', in_array($duvidaA, $esperandoIds, true));

[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenProfA, $cab);
[$s2, $fila] = chamar('GET', '/duvidas?situacao=abertas', null, $tokenProfA, $cab);
$esperandoProf = (int)($r['aguardando'] ?? -1);
checar('🔒 a do professor conta so as dele',
    $esperandoProf === contaEsperando($fila) && $esperandoProf < $esperandoSuper,
    "prof {$esperandoProf}, super {$esperandoSuper}");

// 🔑 Espiar nao apaga: so responder.
chamar('GET', "/duvidas/{$duvidaA}", null, $tokenProfA, $cab);
[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenProfA, $cab);
checar('🔑 so ABRIR a conversa NAO apaga a bolinha da escola',
    (int)($r['aguardando'] ?? -1) === $esperandoProf);
chamar('POST', "/duvidas/{$duvidaA}/mensagens", ['texto' => 'Disponha!'], $tokenProfA, $cab);
[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenProfA, $cab);
checar('  responder e que apaga', (int)($r['aguardando'] ?? -1) === $esperandoProf - 1,
    'aguardando ' . ($r['aguardando'] ?? '?'));

[$s] = chamar('GET', '/duvidas/avisos', null, $tokenA, $cab);
checar('🔒 o cracha de ALUNO nao le a bolinha da escola', $s === 403, "status {$s}");
[$s] = chamar('GET', '/duvidas/avisos', null, null, $cab);
checar('🔒 sem login, nem a bolinha da escola...', $s === 401, "status {$s}");
[$s] = chamar('GET', '/aluno/duvidas/avisos', null, null);
checar('🔒 ...nem a do aluno', $s === 401, "status {$s}");

// --- O ALUNO ENCERRA ---
// A orfa ninguem respondeu, e ela esta atrasada. A aluna descobriu
// sozinha e encerra — foi a escolha dela: a qualquer hora, mesmo
// sem resposta.
[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenSuper, $cab);
$antesSuper = (int)($r['aguardando'] ?? -1);

[$s] = chamar('POST', "/aluno/duvidas/{$duvidaOrfa}/encerrar", [], $tokenA);
checar('🔑 a aluna encerra uma duvida SEM resposta', $s === 200, "status {$s}");
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaOrfa}")->fetch();
checar('  e fica gravado que foi ELA', $linha['fechada_em'] !== null && $linha['fechada_por'] === 'aluno');

[$s, $r] = chamar('GET', '/duvidas?situacao=todas', null, $tokenSuper, $cab);
$orfa = null;
foreach ($r['duvidas'] ?? [] as $d) { if ((int)$d['id'] === $duvidaOrfa) { $orfa = $d; } }
checar('🔑 a fila da escola sabe que foi o aluno', ($orfa['fechada_por'] ?? null) === 'aluno');
checar('  e ela deixa de ser atrasada (ninguem espera mais nada)', ($orfa['atrasada'] ?? null) === false);
[$s, $r] = chamar('GET', '/duvidas/avisos', null, $tokenSuper, $cab);
checar('  e sai da bolinha da escola', (int)($r['aguardando'] ?? -1) === $antesSuper - 1,
    "antes {$antesSuper}, agora " . ($r['aguardando'] ?? '?'));

[$s] = chamar('POST', "/aluno/duvidas/{$duvidaOrfa}/encerrar", [], $tokenA);
checar('  encerrar de novo nao da erro', $s === 200, "status {$s}");

// 🔒 So a dela.
[$s] = chamar('POST', "/aluno/duvidas/{$duvidaA}/encerrar", [], $tokenB);
checar('🔒 o colega NAO encerra a duvida dela (404)', $s === 404, "status {$s}");
$linha = $pdo->query("SELECT fechada_em FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('  e ela continua aberta', $linha['fechada_em'] === null);

// Escrever de novo reabre — e com o prazo ANTIGO: encerrar e
// reabrir nao pode virar jeito de ganhar prazo.
$prazoAntigo = $pdo->query("SELECT prazo_em FROM duvidas WHERE id = {$duvidaOrfa}")->fetchColumn();
chamar('POST', "/aluno/duvidas/{$duvidaOrfa}/mensagens", ['texto' => 'Nao, ainda tenho duvida.'], $tokenA);
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaOrfa}")->fetch();
checar('🔑 escrever de novo reabre a que ELA encerrou',
    $linha['fechada_em'] === null && $linha['fechada_por'] === null);
checar('🔑 e, sem resposta nenhuma, o prazo continua o ANTIGO',
    $linha['prazo_em'] === $prazoAntigo, "era {$prazoAntigo}, virou " . $linha['prazo_em']);

// Quando e a ESCOLA que encerra, fica gravado 'escola'.
[$s] = chamar('POST', "/duvidas/{$duvidaA}/fechar", [], $tokenProfA, $cab);
checar('a Marcia encerra a duvidaA (ja respondida)', $s === 200, "status {$s}");
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('🔑 e fica gravado que foi a ESCOLA', $linha['fechada_por'] === 'escola');
chamar('POST', "/duvidas/{$duvidaA}/reabrir", [], $tokenProfA, $cab);
$linha = $pdo->query("SELECT * FROM duvidas WHERE id = {$duvidaA}")->fetch();
checar('  e reabrir limpa quem encerrou', $linha['fechada_em'] === null && $linha['fechada_por'] === null);


// ------------------------------------------------------------
titulo('12. 📎 O ANEXO NA CONVERSA (02/10/2026)');
// ------------------------------------------------------------
// Pedido dela: aluno E professor mandam arquivo. Escolhas: PDF,
// Word e foto; 1 por mensagem; ate 10 MB; texto opcional COM
// arquivo.

/** Manda um formulario com arquivo, do jeito que o navegador manda. */
function enviar(string $rota, ?string $caminho, string $mime, array $campos, ?string $token, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $cabecalhos = ['Accept: application/json'];
    if ($token) { $cabecalhos[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $cabecalhos[] = "{$k}: {$v}"; }

    $corpo = $campos;
    if ($caminho !== null) {
        $corpo['arquivo'] = new CURLFile($caminho, $mime, basename($caminho));
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corpo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 60,
    ]);
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

/** Baixa um endereco do jeito que o clique no link baixa: SEM cracha. */
function baixar(string $endereco): array
{
    $ch = curl_init('http://localhost:8000' . $endereco);
    $cabecalhos = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => function ($c, $linha) use (&$cabecalhos) {
            $p = explode(':', $linha, 2);
            if (count($p) === 2) { $cabecalhos[strtolower(trim($p[0]))] = trim($p[1]); }
            return strlen($linha);
        },
        CURLOPT_TIMEOUT => 20,
    ]);
    $corpo  = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, $corpo, $cabecalhos];
}

$cfgEad   = require $RAIZ . '/backend/config/config.php';
$pastaDuv = rtrim($cfgEad['uploads_dir'], '/\\') . '/duvidas';
$contaArquivos = fn() => is_dir($pastaDuv) ? count(glob($pastaDuv . '/*')) : 0;

$tmp = sys_get_temp_dir();
$pdfTeste = $tmp . '/zz-exercicio do caderno.pdf';
file_put_contents($pdfTeste, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
    . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
    . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
$pngTeste = $tmp . '/zz-correcao.png';
file_put_contents($pngTeste, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$falsoPdf = $tmp . '/zz-trabalho.pdf';               // nome de PDF, recheio de pagina
file_put_contents($falsoPdf, "<html><script>alert(1)</script></html>");
$grande = $tmp . '/zz-grande.pdf';
file_put_contents($grande, "%PDF-1.4\n" . str_repeat('A', 11 * 1024 * 1024));

$antesArquivos = $contaArquivos();
$antesDuvidas  = (int)$pdo->query("SELECT COUNT(*) FROM duvidas WHERE matricula = '" . MAT_A . "'")->fetchColumn();

// --- O que e RECUSADO, e nao deixa sujeira ---
[$s, $r] = enviar("/aluno/aulas/{$aulas['Anatomia']}/duvidas", $falsoPdf, 'application/pdf',
    ['assunto' => 'Arquivo malandro', 'texto' => ''], $tokenA);
checar('🔒 "trabalho.pdf" que por dentro e PAGINA e recusado (415)', $s === 415, "status {$s} — " . ($r['message'] ?? ''));

[$s, $r] = enviar("/aluno/aulas/{$aulas['Anatomia']}/duvidas", $grande, 'application/pdf',
    ['assunto' => 'Arquivo grande', 'texto' => 'segue'], $tokenA);
checar('🔒 arquivo de 11 MB e recusado (413)', $s === 413, "status {$s} — " . ($r['message'] ?? ''));
checar('  com a frase do tamanho (e nao "escreva a sua duvida")',
    str_contains((string)($r['message'] ?? ''), 'MB'), $r['message'] ?? '');

[$s] = enviar("/aluno/aulas/{$aulas['Anatomia']}/duvidas", null, '',
    ['assunto' => 'Sem nada', 'texto' => ''], $tokenA);
checar('🔒 sem texto E sem arquivo continua recusado (400)', $s === 400, "status {$s}");

$depoisDuvidas = (int)$pdo->query("SELECT COUNT(*) FROM duvidas WHERE matricula = '" . MAT_A . "'")->fetchColumn();
checar('🔑 nenhum envio recusado deixou duvida criada sem mensagem', $depoisDuvidas === $antesDuvidas,
    "antes {$antesDuvidas}, depois {$depoisDuvidas}");
checar('🔑 e nenhum deixou arquivo orfao no disco', $contaArquivos() === $antesArquivos,
    "antes {$antesArquivos}, depois " . $contaArquivos());

// --- O aluno abre a duvida SO com o PDF ---
[$s, $r] = enviar("/aluno/aulas/{$aulas['Anatomia']}/duvidas", $pdfTeste, 'application/pdf',
    ['assunto' => 'Olha meu exercicio', 'texto' => ''], $tokenA);
checar('a aluna abre uma duvida SO com o PDF, sem texto (201)', $s === 201, "status {$s} — " . ($r['message'] ?? ''));
$duvidaAnexo = (int)($r['id'] ?? 0);

$msg = $pdo->query("SELECT * FROM duvida_mensagens WHERE duvida_id = {$duvidaAnexo}")->fetch();
checar('  a mensagem guarda o nome enviado e o tamanho',
    $msg && $msg['anexo_nome'] === 'zz-exercicio do caderno.pdf' && (int)$msg['anexo_tamanho'] === filesize($pdfTeste),
    json_encode($msg));
checar('🔒 e o arquivo no disco tem nome SORTEADO, com extensao tirada do tipo real',
    $msg && preg_match('/^[0-9a-f]{32}\.pdf$/', (string)$msg['anexo_arquivo']) === 1
    && is_file($pastaDuv . '/' . $msg['anexo_arquivo']));

// --- A Marcia (dona da Anatomia) ve o anexo ---
[$s, $r, $bruto] = chamar('GET', "/duvidas/{$duvidaAnexo}", null, $tokenProfA, $cab);
$anexo = $r['mensagens'][0]['anexo'] ?? null;
checar('a Marcia abre a conversa e ve o anexo', $s === 200 && is_array($anexo), "status {$s}");
checar('  com nome, tamanho, Baixar e Ver (e PDF)',
    ($anexo['nome'] ?? '') === 'zz-exercicio do caderno.pdf' && !empty($anexo['baixar']) && !empty($anexo['ver']));
checar('🔒 o nome do arquivo no disco NAO vai pra tela', !str_contains($bruto, (string)$msg['anexo_arquivo']));

[$s, $corpo, $cabs] = baixar($anexo['baixar']);
checar('o Baixar entrega o arquivo SEM cracha (o selo basta)', $s === 200 && $corpo === file_get_contents($pdfTeste),
    "status {$s}");
checar('  como download (attachment)', str_starts_with($cabs['content-disposition'] ?? '', 'attachment'),
    $cabs['content-disposition'] ?? '');
checar('  com o nosniff', ($cabs['x-content-type-options'] ?? '') === 'nosniff');

[$s, , $cabs] = baixar($anexo['ver']);
checar('o Ver abre o PDF no navegador (inline)', $s === 200
    && str_starts_with($cabs['content-disposition'] ?? '', 'inline'), $cabs['content-disposition'] ?? '');

// --- 🔒 O selo ---
$msgId = (int)$msg['id'];
[$s] = baixar("/api/duvidas/anexos/{$msgId}");
checar('🔒 sem selo: 403', $s === 403, "status {$s}");
[$s] = baixar(preg_replace('/selo=(\d+)\.[0-9a-f]{4}/', 'selo=$1.0000', $anexo['baixar']));
checar('🔒 selo adulterado: 403', $s === 403, "status {$s}");
$outraMsg = (int)$pdo->query("SELECT MIN(id) FROM duvida_mensagens WHERE duvida_id = {$duvidaA}")->fetchColumn();
$seloDesta = substr($anexo['baixar'], strpos($anexo['baixar'], 'selo=') + 5);
[$s] = baixar("/api/duvidas/anexos/{$outraMsg}?selo={$seloDesta}");
checar('🔒 o selo de uma mensagem nao abre OUTRA', $s === 403, "status {$s}");
require_once $RAIZ . '/backend/lib/Auth.php';
[$s] = baixar("/api/duvidas/anexos/{$msgId}?selo=" . Auth::assinarMaterial($msgId));
checar('🔒 e o selo de MATERIAL com o mesmo numero nao abre anexo', $s === 403, "status {$s}");

// --- 🔒 Quem nao pode, nao chega ao selo ---
[$s] = chamar('GET', "/aluno/duvidas/{$duvidaAnexo}", null, $tokenB);
checar('🔒 o colega nao abre a conversa (e portanto nunca ganha o selo)', $s === 404, "status {$s}");
[$s] = enviar("/aluno/duvidas/{$duvidaAnexo}/mensagens", $pngTeste, 'image/png', ['texto' => ''], $tokenB);
checar('🔒 nem anexa nela (404)', $s === 404, "status {$s}");
checar('  e a tentativa nao deixou arquivo no disco', $contaArquivos() === $antesArquivos + 1);

// --- A Marcia responde SO com uma foto ---
[$s, $r] = enviar("/duvidas/{$duvidaAnexo}/mensagens", $pngTeste, 'image/png', ['texto' => ''], $tokenProfA, $cab);
checar('a Marcia responde SO com uma foto (201)', $s === 201, "status {$s} — " . ($r['message'] ?? ''));
$linha = $pdo->query("SELECT respondida_em FROM duvidas WHERE id = {$duvidaAnexo}")->fetch();
checar('🔑 e resposta so com arquivo CONTA como resposta (o relogio para)', $linha['respondida_em'] !== null);

[$s, $r] = chamar('GET', "/aluno/duvidas/{$duvidaAnexo}", null, $tokenA);
$foto = $r['mensagens'][1]['anexo'] ?? null;
checar('a aluna ve a foto da Marcia', $s === 200 && ($foto['nome'] ?? '') === 'zz-correcao.png');
checar('  com Ver (foto abre no navegador)', !empty($foto['ver']));
[$s, $corpo, $cabs] = baixar($foto['ver'] ?? '');
checar('  e abre como imagem, inline', $s === 200 && ($cabs['content-type'] ?? '') === 'image/png'
    && str_starts_with($cabs['content-disposition'] ?? '', 'inline'), ($cabs['content-type'] ?? '') . ' / ' . ($cabs['content-disposition'] ?? ''));

// --- O aluno volta com texto E arquivo ---
[$s] = enviar("/aluno/duvidas/{$duvidaAnexo}/mensagens", $pdfTeste, 'application/pdf',
    ['texto' => 'Refiz, confere?'], $tokenA);
checar('a aluna volta com texto E arquivo (201)', $s === 201, "status {$s}");
$ultima = $pdo->query("SELECT texto, anexo_nome FROM duvida_mensagens WHERE duvida_id = {$duvidaAnexo} ORDER BY id DESC LIMIT 1")->fetch();
checar('  os dois ficam na mesma mensagem', $ultima['texto'] === 'Refiz, confere?' && $ultima['anexo_nome'] !== null);

// --- 🪤 O WORD (02/10/2026): ela anexou um .docx e levou "tipo nao aceito" ---
// .docx feito fora do Word (Google Docs, sites) vem com as pecas em
// outra ordem, e o finfo diz "application/zip". O servidor tem que
// ABRIR e conferir que e Word — e continuar recusando zip qualquer.
$pastaArq = __DIR__ . '/arquivos';
$wordDoWord = $RAIZ . '/frontend/public/modelo-questoes-etp.docx';
$antesArquivos = $contaArquivos();

[$s, $r] = enviar("/duvidas/{$duvidaAnexo}/mensagens", $wordDoWord,
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['texto' => ''], $tokenProfA, $cab);
checar('Word salvo pelo PROPRIO Word passa (201)', $s === 201, "status {$s} — " . ($r['message'] ?? ''));

[$s, $r] = enviar("/duvidas/{$duvidaAnexo}/mensagens", $pastaArq . '/word-fora-de-ordem.docx',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['texto' => ''], $tokenProfA, $cab);
checar('🪤 Word com as pecas FORA DE ORDEM (o finfo diz "zip") tambem passa (201)',
    $s === 201, "status {$s} — " . ($r['message'] ?? ''));
$ultimo = $pdo->query("SELECT anexo_arquivo FROM duvida_mensagens WHERE duvida_id = {$duvidaAnexo} ORDER BY id DESC LIMIT 1")->fetchColumn();
checar('  e e guardado como .docx (a extensao continua saindo da NOSSA tabela)',
    str_ends_with((string)$ultimo, '.docx'), (string)$ultimo);

[, $r] = chamar('GET', "/aluno/duvidas/{$duvidaAnexo}", null, $tokenA);
$word = end($r['mensagens'])['anexo'] ?? null;
checar('  a aluna ve o Word com Baixar e SEM Ver (Word so baixa)',
    !empty($word['baixar']) && empty($word['ver']));

[$s] = enviar("/duvidas/{$duvidaAnexo}/mensagens", $pastaArq . '/zip-qualquer.zip',
    'application/zip', ['texto' => ''], $tokenProfA, $cab);
checar('🔒 mas um ZIP qualquer (sem Word dentro) continua recusado (415)', $s === 415, "status {$s}");
[$s] = enviar("/duvidas/{$duvidaAnexo}/mensagens", $pastaArq . '/zip-qualquer.zip',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['texto' => ''], $tokenProfA, $cab);
checar('🔒 nem renomeado/disfarcado de Word', $s === 415, "status {$s}");
checar('  e so os 2 Word foram pro disco', $contaArquivos() === $antesArquivos + 2,
    "antes {$antesArquivos}, depois " . $contaArquivos());

// --- Mensagem SEM arquivo segue igual (JSON) ---
[$s, $r] = chamar('GET', "/duvidas/{$duvidaAnexo}", null, $tokenProfA, $cab);
[$s] = chamar('POST', "/duvidas/{$duvidaAnexo}/mensagens", ['texto' => 'Confere sim.'], $tokenProfA, $cab);
checar('mensagem SEM arquivo (JSON) continua funcionando', $s === 201, "status {$s}");
[, $r] = chamar('GET', "/duvidas/{$duvidaAnexo}", null, $tokenProfA, $cab);
$ult = end($r['mensagens']);
checar('  e vem com anexo = null', array_key_exists('anexo', $ult) && $ult['anexo'] === null);

$arquivosDoTeste = $pdo->query("SELECT anexo_arquivo FROM duvida_mensagens dm JOIN duvidas d ON d.id = dm.duvida_id
                                 WHERE d.matricula IN ('" . MAT_A . "','" . MAT_B . "') AND anexo_arquivo IS NOT NULL")
                       ->fetchAll(PDO::FETCH_COLUMN);
foreach ([$pdfTeste, $pngTeste, $falsoPdf, $grande] as $f) { @unlink($f); }


// ------------------------------------------------------------
titulo('Limpeza');
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$pdo->exec("DELETE FROM usuarios WHERE usuario IN ('zz-prof-a', 'zz-prof-b', 'zz-prof-outra')");
$pdo->prepare('DELETE FROM alunos WHERE matricula IN (?, ?)')->execute([MAT_A, MAT_B]);

// 🔥 APAGAR O CURSO NAO PODE APAGAR AS DUVIDAS.
//
// O curso apagado leva modulos, disciplinas e aulas junto (é
// CASCATA). A pergunta do aluno e a resposta do professor TEM que
// sobreviver a isso: sao o registro de um atendimento, e o
// relatorio de quem respondeu no prazo depende deles.
//
// Todos os apontadores viram NULL (SET NULL) e a linha fica.
$q = $pdo->prepare("SELECT * FROM duvidas WHERE matricula IN (?, ?)");
$q->execute([MAT_A, MAT_B]);
$sobreviventes = $q->fetchAll();

checar('🔥 apagar o curso NAO apagou as duvidas', count($sobreviventes) >= 3,
    'sobraram ' . count($sobreviventes));

$tudoNulo = true;
foreach ($sobreviventes as $d) {
    if ($d['aula_id'] !== null || $d['disciplina_id'] !== null
        || $d['modulo_id'] !== null || $d['curso_id'] !== null) {
        $tudoNulo = false;
    }
}
checar('  e os apontadores viraram vazios em vez de apontar pro nada', $tudoNulo);

$msgs = (int)$pdo->query("SELECT COUNT(*) FROM duvida_mensagens dm
                            JOIN duvidas d ON d.id = dm.duvida_id
                           WHERE d.matricula IN ('" . MAT_A . "','" . MAT_B . "')")->fetchColumn();
checar('  e as mensagens da conversa continuam la', $msgs > 0, "mensagens: {$msgs}");
$pdo->prepare('DELETE FROM duvidas WHERE matricula IN (?, ?)')->execute([MAT_A, MAT_B]);
foreach ($arquivosDoTeste as $f) { @unlink($pastaDuv . '/' . basename($f)); }
echo "  duvidas de teste apagadas (e os " . count($arquivosDoTeste) . " anexos do disco).\n";
echo "O conteudo de verdade da escola nao foi tocado.\n";

echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSARAM: {$ok}\n";
if ($falhas) {
    echo "FALHARAM: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
