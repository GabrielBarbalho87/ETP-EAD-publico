<?php
// ============================================================
// gerar-sql-admin.php — PLANO B do instalar.php.
//
// Quando o servidor NÃO tem terminal (linha de comando), não dá
// pra rodar o instalar.php lá. Este arquivo faz o mesmo trabalho
// aqui no computador dela: monta o comando SQL que cria as 3
// unidades e o super-admin, pra ser importado no phpMyAdmin.
//
// 🔒 POR QUE NÃO DÁ PRA SIMPLESMENTE ESCREVER A SENHA NO SQL:
// o banco nunca guarda a senha, guarda um EMBARALHADO dela
// (password_hash). Esse embaralhado só o PHP sabe fazer — por
// isso o SQL precisa ser gerado aqui, e não escrito à mão.
//
// Não roda sozinho: quem chama é o gerar-admin-ead.bat, que
// pergunta usuário, senha e nome.
// ============================================================

$usuario = trim((string)getenv('ADMIN_USER'));
$senha   = (string)getenv('ADMIN_PASS');
$nome    = trim((string)getenv('ADMIN_NOME'));
$destino = (string)getenv('ADMIN_SAIDA');

// As mesmas regras que o instalar.php e a tela de Acessos cobram,
// pra não criar por aqui uma conta que o painel depois recusaria.
if ($usuario === '' || $senha === '' || $nome === '') {
    fwrite(STDERR, "Faltou preencher usuario, senha ou nome.\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_.-]+$/', $usuario)) {
    fwrite(STDERR, "O usuario nao pode ter espaco nem acento (use letras, numeros, . _ -).\n");
    exit(1);
}
if (strlen($senha) < 8) {
    fwrite(STDERR, "A senha precisa ter pelo menos 8 caracteres.\n");
    exit(1);
}

$hash = password_hash($senha, PASSWORD_DEFAULT);

// Aspas do SQL: a barra invertida e a aspa simples são os dois
// caracteres que poderiam "sair" do texto e virar comando.
$sql_txt = static function (string $v): string {
    return "'" . str_replace(['\\', "'"], ['\\\\', "''"], $v) . "'";
};

$u = $sql_txt($usuario);
$n = $sql_txt($nome);
$h = $sql_txt($hash);

$sql = <<<SQL
-- ============================================================
-- Cria as 3 unidades e o super-admin do EAD.
--
-- COMO USAR: phpMyAdmin -> banco etp_ead -> aba Importar ->
-- escolher este arquivo -> Executar.
--
-- Pode rodar duas vezes sem problema: nao duplica nada, so
-- atualiza a senha e o nome do mesmo usuario.
--
-- APAGUE este arquivo do computador depois de usar: o
-- embaralhado da senha esta aqui dentro.
-- ============================================================

-- 1. As unidades. Os nomes tem que bater EXATAMENTE com os do
--    lib/unidades.js do site (com acento), senao o aluno escolhe
--    "Vitoria" na tela e o servidor responde "unidade invalida".
INSERT INTO unidades (nome, ativo) VALUES
  ('Vitória', 1),
  ('Candeias', 1),
  ('Gravatá', 1)
ON DUPLICATE KEY UPDATE ativo = 1;

-- 2. O super-admin. unidade_id NULO = manda nas tres unidades.
INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo) VALUES
  (NULL, {$u}, {$h}, {$n}, 'super', 1)
ON DUPLICATE KEY UPDATE
  senha_hash = VALUES(senha_hash),
  nome       = VALUES(nome),
  role       = 'super',
  unidade_id = NULL,
  ativo      = 1;

-- 3. Conferencia: tem que voltar 3 unidades e 1 super-admin.
SELECT
  (SELECT COUNT(*) FROM unidades WHERE ativo = 1)                       AS unidades_ativas,
  (SELECT COUNT(*) FROM usuarios WHERE role = 'super' AND ativo = 1)    AS super_admins;

SQL;

if ($destino === '') {
    echo $sql;
    exit(0);
}

if (file_put_contents($destino, $sql) === false) {
    fwrite(STDERR, "Nao consegui gravar em: {$destino}\n");
    exit(1);
}

echo "Arquivo gerado: {$destino}\n";
