<?php
// ============================================================
// testar-entrada-por-passe.php — CONFERE A TRAVESSIA INTEIRA.
//
// O outro teste (no ETP-App, testar-integracao-ead.php) confere
// o lado de LÁ. Este confere o lado de CÁ e, principalmente, a
// conversa entre os dois servidores: o EAD recebendo um passe e
// ligando de volta pro Minhas Apostilas pra perguntar de quem é.
//
// ⚠️ CRESCEU MUITO EM 27/08/2026. Desde essa data esta travessia
// não é mais um atalho: é a ÚNICA porta de entrada do sistema,
// pro aluno e pro administrador. Então ela passou a carregar o
// que antes era do login — e os testes acompanharam.
//
// COMO RODAR — precisa das DUAS APIs no ar, em portas diferentes:
//   janela 1, em ETP-App/backend (o Minhas Apostilas, na 8002):
//     php -S localhost:8002 -t public public/index.php
//   janela 2: o EAD na 8000, que e a porta de sempre dele —
//     dois cliques no dev/ligar-tudo.bat resolve.
//   janela 3, em ETP-EAD/backend:
//     php ../dev/testes/testar-entrada-por-passe.php
//
// (os endereços de dev estão no bloco 'apostilas' do config.php)
//
// 🔒 USA UMA MATRÍCULA INVENTADA (ZZTESTE9999), que de propósito
// NÃO existe no Sponte. Por isso a travessia do aluno vai até o
// fim e para exatamente no último passo — que é o comportamento
// certo, e é o que este teste comprova. E usa administradores de
// mentira (zzteste.*), apagados no fim dos DOIS bancos. Nenhum
// aluno e nenhum administrador de verdade é tocado.
// ============================================================

require __DIR__ . '/../../backend/lib/Database.php';

const API_EAD   = 'http://localhost:8000/api';
const API_APOS  = 'http://localhost:8002/api';
const MATRICULA = 'ZZTESTE9999';
const ADM_NOVO  = 'zzteste.novo';     // não existe no EAD: tem que ser criado
const ADM_ADOTA = 'zzteste.adota';    // já existe no EAD: tem que ser ADOTADO

$ok = 0; $falhas = [];

function checar(string $oque, bool $passou, string $detalhe = ''): void
{
    global $ok, $falhas;
    if ($passou) { $ok++; echo "  ok   {$oque}\n"; }
    else { $falhas[] = $oque . ($detalhe ? "  ({$detalhe})" : ''); echo "  FALHOU  {$oque}  {$detalhe}\n"; }
}

function chamar(string $url, ?array $corpo = null, array $cabecalhos = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $corpo === null ? 'GET' : 'POST',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $cabecalhos),
        CURLOPT_TIMEOUT        => 15,
    ]);
    if ($corpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo));
    $r = curl_exec($ch);
    $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$s, json_decode((string)$r, true)];
}

// --- As duas APIs estão mesmo no ar? ---
[$s, $b] = chamar(API_EAD . '/ping');
if ($s !== 200) exit("A API do EAD não respondeu em " . API_EAD . " — suba ela antes.\n");
[$s, $b] = chamar(API_APOS . '/ping');
if ($s !== 200) exit("A API do Minhas Apostilas não respondeu em " . API_APOS . " — suba ela antes.\n");

echo "\nAs duas APIs estão no ar.\n";

// O banco AQUI é o do EAD; o do Minhas Apostilas é outro.
$pdoEad = Database::conn();

require __DIR__ . '/../../../ETP-App/backend/lib/Jwt.php';
$cfgApos = require __DIR__ . '/../../../ETP-App/backend/config/config.php';

$pdoApos = new PDO(
    "mysql:host={$cfgApos['db']['host']};port={$cfgApos['db']['port']};dbname={$cfgApos['db']['name']};charset=utf8mb4",
    $cfgApos['db']['user'], $cfgApos['db']['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// 🔑 A unidade tem que existir NOS DOIS bancos com o mesmo nome —
// é pelo NOME que os dois sistemas se entendem, já que cada um
// numera as unidades por conta própria.
$unidadeApos = $pdoApos->query('SELECT id, nome FROM unidades WHERE ativo = 1 ORDER BY id LIMIT 1')->fetch();
$temAqui = $pdoEad->prepare('SELECT id FROM unidades WHERE nome = ? AND ativo = 1');
$temAqui->execute([$unidadeApos['nome']]);
$unidadeEadId = (int)$temAqui->fetchColumn();
if (!$unidadeEadId) {
    exit("A unidade '{$unidadeApos['nome']}' não existe no banco do EAD. Nada a testar.\n");
}

echo "Unidade de teste: {$unidadeApos['nome']}\n\n";

// ------------------------------------------------------------
// Faxina preventiva e os administradores de mentira.
// ------------------------------------------------------------
function limpar(PDO $pdoApos, PDO $pdoEad): void
{
    $pdoApos->prepare('DELETE FROM ead_passes WHERE matricula = ?')->execute([MATRICULA]);
    foreach ([ADM_NOVO, ADM_ADOTA] as $u) {
        $pdoApos->prepare('DELETE FROM admins   WHERE usuario = ?')->execute([$u]);
        $pdoEad->prepare('DELETE FROM usuarios WHERE usuario = ?')->execute([$u]);
    }
}
limpar($pdoApos, $pdoEad);

/** Cria um admin no MINHAS APOSTILAS e devolve o id. */
function criarAdminApos(PDO $pdo, string $usuario, string $role, ?int $unidadeId): int
{
    $pdo->prepare(
        'INSERT INTO admins (nome, usuario, senha_hash, role, unidade_id, ativo) VALUES (?, ?, ?, ?, ?, 1)'
    )->execute([
        'Teste ' . $usuario, $usuario,
        password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        $role, $unidadeId,
    ]);
    return (int)$pdo->lastInsertId();
}

/** O crachá que o painel do Minhas Apostilas usaria. */
function crachaAdmin(int $id, string $role, ?int $unidadeId): string
{
    return Jwt::encode([
        'role' => 'admin', 'adminId' => $id, 'adminRole' => $role,
        'unidadeId' => $unidadeId,
        'user' => ['nome' => 'Teste', 'role' => 'admin'],
    ]);
}

/** Pede um passe ao Minhas Apostilas, como o botão faria. */
function novoPasse(string $rota, string $cracha): string
{
    [$s, $b] = chamar(API_APOS . $rota, [], ['Authorization: Bearer ' . $cracha]);
    preg_match('/passe=([0-9a-f]{64})/', $b['url'] ?? '', $m);
    return $m[1] ?? '';
}

$crachaAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => (int)$unidadeApos['id'], 'alunoId' => 999999,
    'matricula' => MATRICULA, 'cursoId' => null,
    'user' => ['nome' => 'Aluno De Teste', 'matricula' => MATRICULA, 'role' => 'aluno'],
]);

// ============================================================
echo "1) O EAD RECUSA O QUE NÃO PRESTA, SEM NEM PERGUNTAR PRO OUTRO LADO\n";
// ============================================================
[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => 'abc']);
checar('passe curto demais é recusado (400)', $s === 400, "HTTP {$s}");

[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => str_repeat('z', 64)]);
checar('passe com letras que não existem em hexadecimal é recusado (400)', $s === 400, "HTTP {$s}");

[$s, $b] = chamar(API_EAD . '/auth/passe', []);
checar('sem passe nenhum é recusado (400)', $s === 400, "HTTP {$s}");

[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => str_repeat('a', 64)]);
checar('passe inventado é recusado depois de perguntar (401)', $s === 401, "HTTP {$s}");

// ============================================================
echo "\n2) A TRAVESSIA DO ALUNO (os dois servidores conversando)\n";
// ============================================================
$passe = novoPasse('/ead/passe', $crachaAluno);
checar('consegui um passe de aluno pelo Minhas Apostilas', strlen($passe) === 64);

[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => $passe]);
// A matrícula é inventada, então o Sponte não acha — e é ISSO que
// prova que a travessia chegou até o último passo: o EAD só
// consulta o Sponte DEPOIS de o Minhas Apostilas confirmar quem é.
checar('o EAD levou o passe até o fim e só parou no Sponte (404)', $s === 404, "HTTP {$s} " . json_encode($b));

$usado = $pdoApos->prepare('SELECT usado_em FROM ead_passes WHERE passe_hash = ?');
$usado->execute([hash('sha256', $passe)]);
checar('e o passe foi QUEIMADO no caminho (usado_em preenchido)', $usado->fetchColumn() !== null);

[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => $passe]);
checar('o mesmo passe não atravessa duas vezes (401)', $s === 401, "HTTP {$s}");

// ============================================================
echo "\n3) A TRAVESSIA DO ADMINISTRADOR — CONTA NOVA\n";
// ============================================================
$idNovo = criarAdminApos($pdoApos, ADM_NOVO, 'unidade', (int)$unidadeApos['id']);
$passeAdm = novoPasse('/ead/admin/passe', crachaAdmin($idNovo, 'unidade', (int)$unidadeApos['id']));
checar('consegui um passe de administrador', strlen($passeAdm) === 64);

[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => $passeAdm]);
checar('o administrador ATRAVESSA e recebe um crachá (200)', $s === 200, "HTTP {$s} " . json_encode($b));
checar('o crachá é de admin',            ($b['user']['role'] ?? '') === 'admin');
checar('o nível traduzido é "unidade"',  ($b['user']['adminRole'] ?? '') === 'unidade');
checar('a unidade veio junto',           ($b['user']['unidade'] ?? '') === $unidadeApos['nome']);

$conta = $pdoEad->prepare('SELECT * FROM usuarios WHERE usuario = ?');
$conta->execute([ADM_NOVO]);
$linhaNova = $conta->fetch();
checar('a conta espelho FOI CRIADA no banco do EAD', (bool)$linhaNova);
checar('e ficou ligada ao id do Minhas Apostilas', (int)($linhaNova['apostilas_admin_id'] ?? 0) === $idNovo);
checar('a conta espelho ficou presa à unidade certa', (int)($linhaNova['unidade_id'] ?? 0) === $unidadeEadId);

// 🔒 A senha da conta espelho é sorteada e jogada fora: ninguém a
// conhece, nem quem abrir o banco. Se ela fosse previsível, seria
// uma porta de entrada pela chave reserva.
[$s, $b] = chamar(API_EAD . '/auth/login', ['usuario' => ADM_NOVO, 'senha' => '']);
checar('a conta espelho não entra pela chave reserva com senha vazia', $s !== 200, "HTTP {$s}");

// ============================================================
echo "\n4) A TRAVESSIA DO ADMINISTRADOR — CONTA QUE JÁ EXISTIA (ADOÇÃO)\n";
// ============================================================
// 🔑 É o teste que protege o HISTÓRICO: cada aula e cada questão
// guarda quem cadastrou. Se a entrada criasse uma conta nova em
// vez de reencontrar a antiga, a autoria de tudo que já existe
// ficaria órfã da noite pro dia.
$pdoEad->prepare(
    'INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo)
     VALUES (?, ?, ?, ?, "unidade", 1)'
)->execute([$unidadeEadId, ADM_ADOTA, password_hash('senha-antiga-12345', PASSWORD_DEFAULT), 'Conta Antiga']);
$idAntigoNoEad = (int)$pdoEad->lastInsertId();

$idAdota  = criarAdminApos($pdoApos, ADM_ADOTA, 'unidade', (int)$unidadeApos['id']);
$passeAd2 = novoPasse('/ead/admin/passe', crachaAdmin($idAdota, 'unidade', (int)$unidadeApos['id']));
[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => $passeAd2]);
checar('a pessoa entra (200)', $s === 200, "HTTP {$s}");

$conta->execute([ADM_ADOTA]);
$linhaAdotada = $conta->fetch();
checar('ADOTOU a conta que já existia (o id NÃO mudou)',
    (int)($linhaAdotada['id'] ?? 0) === $idAntigoNoEad,
    'antes=' . $idAntigoNoEad . ' agora=' . ($linhaAdotada['id'] ?? '?'));
checar('e agora ela está ligada ao Minhas Apostilas',
    (int)($linhaAdotada['apostilas_admin_id'] ?? 0) === $idAdota);

$quantas = $pdoEad->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = ?');
$quantas->execute([ADM_ADOTA]);
checar('não criou uma segunda conta com o mesmo usuário', (int)$quantas->fetchColumn() === 1);

// ============================================================
echo "\n5) 🔒 AS TRAVAS QUE PROTEGEM O PAINEL DA ESCOLA\n";
// ============================================================
// O passe de ALUNO jamais pode virar entrada de administrador.
$passeAluno2 = novoPasse('/ead/passe', $crachaAluno);
[$s, $b] = chamar(API_EAD . '/auth/passe', ['passe' => $passeAluno2]);
checar('passe de aluno NÃO vira crachá de admin (para no Sponte, 404)',
    $s === 404 && ($b['user']['role'] ?? '') !== 'admin', "HTTP {$s}");

// A chave reserva só abre pra super.
[$s, $b] = chamar(API_EAD . '/auth/login', ['usuario' => ADM_ADOTA, 'senha' => 'senha-antiga-12345']);
checar('quem NÃO é super não entra pela chave reserva, mesmo com a senha certa (403)',
    $s === 403, "HTTP {$s} " . json_encode($b));

[$s, $b] = chamar(API_EAD . '/auth/login', ['usuario' => 'ninguem_zz', 'senha' => 'errada12345']);
checar('usuário inexistente continua sendo recusado (401)', $s === 401, "HTTP {$s}");

[$s, $b] = chamar(API_EAD . '/auth/login', []);
checar('login sem os campos continua pedindo os campos (400)', $s === 400, "HTTP {$s}");

// O login de ALUNO por senha não existe mais neste sistema.
[$s, $b] = chamar(API_EAD . '/auth/login', [
    'tipo' => 'aluno', 'unidade' => $unidadeApos['nome'], 'matricula' => MATRICULA, 'senha' => '123456',
]);
checar('o login de aluno por matrícula+senha NÃO existe mais (não devolve crachá)',
    $s !== 200, "HTTP {$s}");

// ============================================================
echo "\n6) NADA DO QUE JÁ EXISTIA MUDOU\n";
// ============================================================
[$s, $b] = chamar(API_EAD . '/ping');
checar('a API do EAD continua respondendo o ping', $s === 200, "HTTP {$s}");

[$s, $b] = chamar(API_EAD . '/onde-entrar');
checar('a tela de "entre pelo Minhas Apostilas" descobre o endereço',
    $s === 200 && !empty($b['apostilas_url']), "HTTP {$s} " . json_encode($b));

// ============================================================
// FAXINA — tira todo rastro do teste dos DOIS bancos
// ============================================================
limpar($pdoApos, $pdoEad);

$sobrouApos = $pdoApos->prepare(
    'SELECT (SELECT COUNT(*) FROM ead_passes WHERE matricula = ?)
          + (SELECT COUNT(*) FROM admins WHERE usuario IN (?, ?))'
);
$sobrouApos->execute([MATRICULA, ADM_NOVO, ADM_ADOTA]);
checar('não sobrou rastro no banco do Minhas Apostilas', (int)$sobrouApos->fetchColumn() === 0);

$sobrouEad = $pdoEad->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario IN (?, ?)');
$sobrouEad->execute([ADM_NOVO, ADM_ADOTA]);
checar('não sobrou rastro no banco do EAD', (int)$sobrouEad->fetchColumn() === 0);

echo "\n" . str_repeat('=', 52) . "\n";
echo "  {$ok} conferências passaram\n";
if ($falhas) {
    echo "  " . count($falhas) . " FALHARAM:\n";
    foreach ($falhas as $f) echo "    - {$f}\n";
    exit(1);
}
echo "  Nenhuma falha.\n";
