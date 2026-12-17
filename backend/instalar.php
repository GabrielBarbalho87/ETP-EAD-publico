<?php
// ============================================================
// instalar.php — DEIXA O BANCO PRONTO PARA USO.
//
// O schema.sql cria as tabelas VAZIAS. Só com ele, o sistema
// sobe e ninguém consegue entrar: não existe unidade nenhuma
// (o login do aluno pede a unidade) nem nenhum administrador.
//
// Este arquivo resolve as duas coisas:
//   1. cria as 3 unidades (Vitória, Candeias, Gravatá)
//   2. cria o super-admin, com a senha que você escolher
//
// USO (na linha de comando, dentro da pasta backend/):
//   php instalar.php <usuario> <senha> "<Nome Completo>"
//
// Exemplo:
//   php instalar.php admin UmaSenhaBoa123 "Direção ETP"
//
// Rodar de novo com o MESMO usuário só troca a senha e o nome —
// não duplica nada, e não mexe no conteúdo já cadastrado.
//
// 🔒 POR QUE ELE SÓ RODA NO TERMINAL
// Se desse pra abrir este arquivo pelo navegador, qualquer pessoa
// que descobrisse o endereço criaria um super-admin e entraria no
// painel. A trava abaixo é o que impede isso. Ele também mora em
// backend/, que fica FORA da pasta que o navegador enxerga — são
// duas proteções, não uma.
//
// ⚠️ SE VOCÊ NÃO TIVER TERMINAL NO SERVIDOR: dá pra fazer o mesmo
// pelo phpMyAdmin. Veja o passo 6 do guia de instalação.
// ============================================================

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Este script só pode ser executado pela linha de comando.\n");
}

require __DIR__ . '/lib/Database.php';

$usuario = trim($argv[1] ?? '');
$senha   = (string)($argv[2] ?? '');
$nome    = trim($argv[3] ?? '');

if ($usuario === '' || $senha === '' || $nome === '') {
    fwrite(STDERR, "Uso: php instalar.php <usuario> <senha> \"<Nome Completo>\"\n");
    exit(1);
}

// As mesmas regras que a tela de Acessos cobra, pra não criar
// pelo terminal uma conta que o painel depois recusaria.
if (!preg_match('/^[A-Za-z0-9_.-]+$/', $usuario)) {
    fwrite(STDERR, "O usuário não pode ter espaço nem acento (use letras, números, . _ -).\n");
    exit(1);
}
if (strlen($senha) < 8) {
    fwrite(STDERR, "A senha precisa ter pelo menos 8 caracteres.\n");
    exit(1);
}

$pdo = Database::conn();

echo "Banco: " . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n\n";

// ------------------------------------------------------------
// 1. AS UNIDADES
//
// Os nomes têm que bater EXATAMENTE com os do lib/unidades.js do
// site (é ele que monta a lista do login). Se divergirem, o aluno
// escolhe "Vitória" na tela e o servidor responde "unidade
// inválida" — e o erro parece ser da senha.
// ------------------------------------------------------------
$unidades = ['Vitória', 'Candeias', 'Gravatá'];
$criadas  = 0;

foreach ($unidades as $u) {
    $stmt = $pdo->prepare('SELECT id FROM unidades WHERE nome = ?');
    $stmt->execute([$u]);
    if ($stmt->fetchColumn()) {
        echo "  unidade {$u}: já existia\n";
        continue;
    }
    $pdo->prepare('INSERT INTO unidades (nome, ativo) VALUES (?, 1)')->execute([$u]);
    $criadas++;
    echo "  unidade {$u}: criada\n";
}

// ------------------------------------------------------------
// 2. O SUPER-ADMIN
//
// unidade_id NULO = manda nas três (é o que o painel lê para
// mostrar o seletor de unidade no cabeçalho).
//
// 🔒 A senha NUNCA é guardada como você digitou: o
// password_hash() a transforma num embaralhado do qual não se
// volta. Nem quem abrir o banco consegue ler a senha.
// ------------------------------------------------------------
$hash = password_hash($senha, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
$stmt->execute([$usuario]);
$existente = (int)$stmt->fetchColumn();

if ($existente > 0) {
    $pdo->prepare(
        'UPDATE usuarios SET senha_hash = ?, nome = ?, role = ?, unidade_id = NULL, ativo = 1
          WHERE id = ?'
    )->execute([$hash, $nome, 'super', $existente]);
    echo "\n  super-admin \"{$usuario}\": senha e nome ATUALIZADOS\n";
} else {
    $pdo->prepare(
        'INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo)
         VALUES (NULL, ?, ?, ?, ?, 1)'
    )->execute([$usuario, $hash, $nome, 'super']);
    echo "\n  super-admin \"{$usuario}\": CRIADO\n";
}

// ------------------------------------------------------------
// 3. Conferência
// ------------------------------------------------------------
$totalUni  = (int)$pdo->query('SELECT COUNT(*) FROM unidades WHERE ativo = 1')->fetchColumn();
$totalSuper = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE role = 'super' AND ativo = 1")->fetchColumn();

echo "\n";
echo "Unidades ativas:   {$totalUni}\n";
echo "Super-admins:      {$totalSuper}\n";

if ($totalUni < 3) {
    echo "\n⚠️  Esperava 3 unidades. Confira a tabela antes de seguir.\n";
    exit(1);
}

echo "\nPronto. Já dá pra entrar em /admin/login com o usuário acima.\n";
echo "⚠️  Troque a senha assim que entrar, e apague este arquivo do servidor\n";
echo "    depois da instalação (ele não é necessário no dia a dia).\n";
