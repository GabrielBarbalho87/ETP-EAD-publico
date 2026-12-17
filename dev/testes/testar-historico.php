<?php
// ============================================================
// testar-historico.php — 📜 O HISTÓRICO DO PAINEL (02/10/2026).
//
// Pedido dela: "um log para cada alteração que o usuário de
// administrador fizer". As escolhas dela: registra TODOS do
// painel; só o SUPER vê; quem/quando/o quê/onde; guarda 1 ANO.
//
// O que esta bateria pega:
//   • alteração que DEU CERTO vira linha, com nome e unidade;
//   • pedido RECUSADO, LEITURA, aluno e visitante NÃO viram linha;
//   • o nome do item é o de ANTES (excluir ainda sabe o nome) e o
//     renomear mostra o nome novo;
//   • só o super lê; os filtros funcionam; o que passou de 1 ano
//     some.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-historico.php
//
// 🔒 Cria o próprio curso (ZZ-TESTE-HISTORICO) e leva tudo embora,
// inclusive as linhas de histórico que gerou.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';

const API = 'http://localhost:8000/api';
const MAT = 'ZZH9001';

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

function crachaAdmin(int $id, string $nome, string $role, ?int $unidadeId): string
{
    return Jwt::encode([
        'role' => 'admin', 'adminId' => $id, 'adminRole' => $role, 'unidadeId' => $unidadeId,
        'user' => ['id' => $id, 'nome' => $nome, 'role' => 'admin', 'adminRole' => $role],
    ]);
}

echo str_repeat('=', 62) . "\n";
echo "TESTE — O HISTORICO DO PAINEL\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// As linhas que ESTE teste gerou: tudo acima deste número.
$base = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM registro_admin')->fetchColumn();
$novas = function () use ($pdo, &$base): array {
    return $pdo->query("SELECT * FROM registro_admin WHERE id > {$base} ORDER BY id")->fetchAll();
};
$ultima = function () use ($novas): ?array { $n = $novas(); return $n ? end($n) : null; };

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenSuper = $r['token'] ?? '';
$nomeSuper  = $r['user']['nome'] ?? '';
if ($tokenSuper === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }
$cab = ['X-Unidade-Id' => '1'];
$nomeUnidade1 = $pdo->query('SELECT nome FROM unidades WHERE id = 1')->fetchColumn();

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-HISTORICO'");
$pdo->exec("DELETE FROM usuarios WHERE usuario IN ('zz-prof-hist', 'zz-coord-hist')");
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MAT]);

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999993, 'ZZ-TESTE-HISTORICO']);
$cursoId = (int)$pdo->lastInsertId();

$contas = [];
foreach (['zz-prof-hist' => ['Prof Historia', 'professor'], 'zz-coord-hist' => ['Coord Historia', 'unidade']] as $u => [$nome, $role]) {
    $pdo->prepare("INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo) VALUES (1, ?, ?, ?, ?, 1)")
        ->execute([$u, password_hash('zz', PASSWORD_DEFAULT), $nome, $role]);
    $contas[$u] = (int)$pdo->lastInsertId();
}
$tokenProf  = crachaAdmin($contas['zz-prof-hist'], 'Prof Historia', 'professor', 1);
$tokenCoord = crachaAdmin($contas['zz-coord-hist'], 'Coord Historia', 'unidade', 1);

$pdo->prepare('INSERT INTO alunos (unidade_id, matricula, nome, curso_id) VALUES (1, ?, ?, ?)')
    ->execute([MAT, 'Aluna Historica', $cursoId]);


// ------------------------------------------------------------
titulo('1. ALTERACAO QUE DEU CERTO VIRA LINHA');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/modulos',
    ['curso_id' => $cursoId, 'titulo' => 'ZZ Modulo Hist', 'descricao' => 'para o teste'], $tokenSuper, $cab);
checar('o super cria um modulo', $s === 201 || $s === 200, "status {$s} — " . ($r['message'] ?? ''));
$moduloId = (int)($r['id'] ?? $r['modulo']['id'] ?? 0);
if (!$moduloId) {
    $moduloId = (int)$pdo->query("SELECT id FROM modulos WHERE curso_id = {$cursoId}")->fetchColumn();
}

$l = $ultima();
checar('🔑 virou UMA linha no historico', count($novas()) === 1, 'linhas: ' . count($novas()));
checar('  "Criou o modulo" com o nome do modulo novo',
    ($l['acao'] ?? '') === 'Criou o módulo' && ($l['item'] ?? '') === 'ZZ Modulo Hist', json_encode($l, JSON_UNESCAPED_UNICODE));
checar('  com QUEM fez (nome copiado e cargo)',
    ($l['usuario_nome'] ?? '') === $nomeSuper && ($l['cargo'] ?? '') === 'super');
checar('  e ONDE (a unidade escolhida no painel)',
    (int)($l['unidade_id'] ?? 0) === 1 && ($l['unidade_nome'] ?? '') === $nomeUnidade1);

// Renomear: o item e o nome de ANTES, o novo vai no detalhe.
[$s] = chamar('PUT', "/modulos/{$moduloId}", ['titulo' => 'ZZ Modulo Renomeado'], $tokenSuper, $cab);
checar('o super renomeia o modulo', $s === 200, "status {$s}");
$l = $ultima();
checar('🔑 "Editou o modulo" com o nome de ANTES',
    ($l['acao'] ?? '') === 'Editou o módulo' && ($l['item'] ?? '') === 'ZZ Modulo Hist', ($l['item'] ?? '?'));
checar('  e o nome NOVO no detalhe', ($l['detalhe'] ?? '') === 'novo nome: ZZ Modulo Renomeado', $l['detalhe'] ?? '');


// ------------------------------------------------------------
titulo('2. 🔒 O QUE NAO VIRA LINHA');
// ------------------------------------------------------------
$antes = count($novas());

[$s] = chamar('PUT', "/modulos/{$moduloId}", ['titulo' => ''], $tokenSuper, $cab);
checar('pedido RECUSADO (titulo vazio) leva 400', $s === 400, "status {$s}");
checar('🔑 e nao vira linha (nada foi alterado)', count($novas()) === $antes);

[$s] = chamar('GET', "/modulos?curso_id={$cursoId}", null, $tokenSuper, $cab);
checar('LEITURA (GET) nao vira linha', $s === 200 && count($novas()) === $antes, "status {$s}");

[$s] = chamar('POST', '/modulos', ['curso_id' => $cursoId, 'titulo' => 'invasor', 'descricao' => 'x']);
checar('sem cracha: 401 e nenhuma linha', $s === 401 && count($novas()) === $antes, "status {$s}");

$tokenAluno = Jwt::encode(['role' => 'aluno', 'unidadeId' => 1, 'matricula' => MAT, 'cursoId' => $cursoId,
    'user' => ['nome' => 'Aluna Historica', 'role' => 'aluno']]);
[$s] = chamar('POST', '/modulos', ['curso_id' => $cursoId, 'titulo' => 'aluno', 'descricao' => 'x'], $tokenAluno);
checar('cracha de ALUNO num pedido do painel: recusado e nenhuma linha',
    $s === 403 && count($novas()) === $antes, "status {$s}");

[$s] = chamar('POST', '/modulos/1/banco/importar', [], $tokenSuper, $cab);
checar('ler o Word e propor perguntas (nao grava nada) nao vira linha', count($novas()) === $antes, "status {$s}");


// ------------------------------------------------------------
titulo('3. 🔑 O PROFESSOR TAMBEM FICA REGISTRADO');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', "/modulos/{$moduloId}/liberar", ['matricula' => MAT, 'motivo' => 'teste'], $tokenProf, $cab);
checar('a professora libera o modulo para uma aluna', $s >= 200 && $s < 300, "status {$s} — " . ($r['message'] ?? ''));
$l = $ultima();
checar('  a linha diz que foi ELA, professora',
    ($l['usuario_nome'] ?? '') === 'Prof Historia' && ($l['cargo'] ?? '') === 'professor');
checar('  e PRA QUEM (nome e matricula da aluna)',
    ($l['detalhe'] ?? '') === 'aluno: Aluna Historica (mat. ' . MAT . ')', $l['detalhe'] ?? '');
checar('  e a unidade vem da CONTA dela', (int)($l['unidade_id'] ?? 0) === 1);


// ------------------------------------------------------------
titulo('4. 🔑 EXCLUIR AINDA SABE O NOME');
// ------------------------------------------------------------
[$s] = chamar('DELETE', "/modulos/{$moduloId}", [], $tokenSuper, $cab);
checar('o super exclui o modulo', $s === 200, "status {$s}");
$l = $ultima();
checar('🔑 "Excluiu o modulo" com o nome (buscado ANTES de apagar)',
    ($l['acao'] ?? '') === 'Excluiu o módulo' && ($l['item'] ?? '') === 'ZZ Modulo Renomeado', $l['item'] ?? '?');


// ------------------------------------------------------------
titulo('5. 🔒 SO O SUPER LE O HISTORICO');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/registro', null, $tokenSuper);
checar('o super abre o historico', $s === 200, "status {$s}");
$ids = array_map(fn($x) => $x['id'], $r['registros'] ?? []);
$minhas = array_map(fn($x) => (int)$x['id'], $novas());
checar('  e ve as linhas deste teste, mais nova em cima',
    array_slice($ids, 0, count($minhas)) === array_reverse($minhas));
checar('  com o cargo escrito como a escola fala',
    ($r['registros'][0]['cargo'] ?? '') === 'Super-admin', $r['registros'][0]['cargo'] ?? '');

[$s] = chamar('GET', '/registro', null, $tokenProf);
checar('🔒 professora: 403', $s === 403, "status {$s}");
[$s] = chamar('GET', '/registro', null, $tokenCoord);
checar('🔒 coordenacao: 403', $s === 403, "status {$s}");
[$s] = chamar('GET', '/registro');
checar('🔒 sem cracha: 401', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('6. OS FILTROS');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/registro?pessoa=' . $contas['zz-prof-hist'], null, $tokenSuper);
$deQuem = array_unique(array_map(fn($x) => $x['pessoa'], $r['registros'] ?? []));
checar('filtro por PESSOA traz so a professora', $deQuem === ['Prof Historia'], implode(',', $deQuem));
checar('  e ela aparece na lista de pessoas do filtro',
    in_array($contas['zz-prof-hist'], array_map(fn($p) => $p['id'], $r['pessoas'] ?? []), true));

$hoje  = date('Y-m-d');
$ontem = date('Y-m-d', strtotime('-1 day'));
[, $r] = chamar('GET', "/registro?pessoa={$contas['zz-prof-hist']}&de={$hoje}&ate={$hoje}", null, $tokenSuper);
checar('🔑 "ate hoje" inclui o que aconteceu hoje (o dia inteiro)', ($r['total'] ?? 0) === 1, 'total ' . ($r['total'] ?? '?'));
[, $r] = chamar('GET', "/registro?pessoa={$contas['zz-prof-hist']}&ate={$ontem}", null, $tokenSuper);
checar('  e "ate ontem" nao inclui', ($r['total'] ?? -1) === 0, 'total ' . ($r['total'] ?? '?'));

[, $r] = chamar('GET', '/registro?unidade=999', null, $tokenSuper);
checar('filtro por UNIDADE sem nada: lista vazia', ($r['total'] ?? -1) === 0);


// ------------------------------------------------------------
titulo('7. GUARDA 1 ANO');
// ------------------------------------------------------------
$pdo->prepare("INSERT INTO registro_admin (criado_em, usuario_nome, acao, metodo, rota)
               VALUES (NOW() - INTERVAL 13 MONTH, 'ZZ velho', 'Teste velho', 'PUT', '/zz')")->execute();
$velho = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO registro_admin (criado_em, usuario_nome, acao, metodo, rota)
               VALUES (NOW() - INTERVAL 11 MONTH, 'ZZ recente', 'Teste recente', 'PUT', '/zz')")->execute();
$recente = (int)$pdo->lastInsertId();

chamar('GET', '/registro', null, $tokenSuper);
$restam = $pdo->query("SELECT id FROM registro_admin WHERE id IN ({$velho}, {$recente})")->fetchAll(PDO::FETCH_COLUMN);
checar('🔑 a linha de 13 meses foi apagada ao abrir o historico', !in_array((string)$velho, $restam, true) && !in_array($velho, $restam, true));
checar('  e a de 11 meses ficou', in_array((string)$recente, $restam, true) || in_array($recente, $restam, true));


// ------------------------------------------------------------
titulo('Limpeza');
// ------------------------------------------------------------
$pdo->exec("DELETE FROM registro_admin WHERE id > {$base}");
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$pdo->exec("DELETE FROM usuarios WHERE usuario IN ('zz-prof-hist', 'zz-coord-hist')");
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MAT]);
echo "  curso, contas, aluna e linhas de historico do teste apagados.\n";

echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSARAM: {$ok}\n";
if ($falhas) {
    echo "FALHARAM: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
