<?php
// ============================================================
// 2026-08-27-login-unico.php — O EAD PASSA A CONHECER AS CONTAS
// DO MINHAS APOSTILAS.
//
// A partir de hoje o administrador NÃO digita mais usuário e
// senha aqui: ele entra pelo painel do Minhas Apostilas. Mas as
// contas deste banco não podem simplesmente sumir —
//
// 🔑 POR QUE NÃO DÁ PRA APAGAR AS CONTAS ANTIGAS:
// cada aula, cada exercício e cada questão guarda QUEM CADASTROU,
// apontando pra tabela usuarios (a chave criado_por). Apagar as
// contas apagaria a autoria de todo o conteúdo já cadastrado.
//
// Então a conta continua existindo — ela vira a IDENTIDADE da
// pessoa aqui dentro — e esta migração só acrescenta um campo que
// diz de qual conta do Minhas Apostilas ela é o espelho.
//
// COMO A LIGAÇÃO ACONTECE, na primeira vez que a pessoa entra:
//   1. já existe conta com este apostilas_admin_id?  → usa ela
//   2. existe conta com o MESMO nome de usuário?     → ADOTA ela
//      (é a mesma pessoa; assim o histórico é preservado)
//   3. não existe nenhuma?                           → cria uma
//
// COMO RODAR (na linha de comando, dentro de backend/):
//   php migracoes/2026-08-27-login-unico.php
//
// Pode rodar duas vezes: confere antes e diz "já existia".
// NÃO apaga nada e NÃO mexe em nenhuma outra tabela.
// ============================================================

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script só pode ser executado pela linha de comando.\n");
}

require __DIR__ . '/../lib/Database.php';

$pdo = Database::conn();

echo "Banco: " . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n\n";

/** A coluna existe nessa tabela? */
$existeColuna = static function (PDO $pdo, string $tabela, string $coluna): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
          WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$tabela, $coluna]);
    return (int)$stmt->fetchColumn() > 0;
};

// ------------------------------------------------------------
// 1. apostilas_admin_id — o número da conta lá do outro sistema.
//
// UNIQUE: duas contas daqui não podem espelhar a mesma conta de
// lá. Sem essa trava, um tropeço no código criaria contas
// duplicadas e o histórico ficaria espalhado entre elas.
//
// NULL é permitido, e é o estado das contas ANTIGAS — inclusive
// da conta reserva do super. Elas continuam valendo; só ainda não
// foram ligadas a ninguém do Minhas Apostilas.
// ------------------------------------------------------------
if ($existeColuna($pdo, 'usuarios', 'apostilas_admin_id')) {
    echo "  usuarios.apostilas_admin_id: já existia\n";
} else {
    $pdo->exec(
        'ALTER TABLE usuarios
         ADD COLUMN apostilas_admin_id INT NULL AFTER role,
         ADD UNIQUE KEY uniq_apostilas_admin (apostilas_admin_id)'
    );
    echo "  usuarios.apostilas_admin_id: CRIADA\n";
}

// ------------------------------------------------------------
// 2. Conferência — e o retrato de quem tem conta hoje, que é
//    justamente o que vai ser adotado na primeira entrada.
// ------------------------------------------------------------
echo "\nContas que existem hoje neste banco:\n";
$linhas = $pdo->query(
    'SELECT u.usuario, u.nome, u.role, u.ativo, un.nome AS unidade, u.apostilas_admin_id
       FROM usuarios u
       LEFT JOIN unidades un ON un.id = u.unidade_id
      ORDER BY FIELD(u.role, "super", "unidade", "professor"), u.usuario'
)->fetchAll();

if (!$linhas) {
    echo "  (nenhuma)\n";
} else {
    foreach ($linhas as $l) {
        printf(
            "  %-20s %-12s %-14s %-10s %s\n",
            $l['usuario'],
            $l['role'],
            $l['unidade'] ?: '(as 3 unidades)',
            $l['ativo'] ? 'ativa' : 'INATIVA',
            $l['apostilas_admin_id'] ? 'já ligada' : 'ainda não ligada'
        );
    }
}

$supers = (int)$pdo->query(
    "SELECT COUNT(*) FROM usuarios WHERE role = 'super' AND ativo = 1"
)->fetchColumn();

echo "\nContas de super ativas: {$supers}\n";
if ($supers === 0) {
    echo "⚠️  ATENÇÃO: sem nenhum super ativo, a CHAVE RESERVA (/admin/login)\n";
    echo "   não abre pra ninguém. Crie um super antes de subir isto.\n";
}
echo "\nPronto. Nenhuma linha foi apagada e nenhuma outra tabela foi tocada.\n";
