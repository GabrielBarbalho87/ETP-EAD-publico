<?php
// ============================================================
// abrir-como-aluno.php — ENTRAR COMO ALUNO PRA CONFERIR A TELA.
//
// PRA QUE SERVE
// Pra entrar como aluno de verdade é preciso uma matrícula do
// Sponte. Enquanto a gente monta as telas isso atrapalha: não dá
// pra usar a matrícula de um aluno real toda vez que precisar ver
// se um cadeado apareceu no lugar certo.
//
// Este arquivo cria um crachá de teste e abre o navegador já
// logado como o aluno de mentira.
//
// COMO USAR: dê dois cliques no "abrir-como-aluno.bat".
//
// ⚠️ Antes, o site e a API precisam estar ligados:
//    API   → dentro de backend/:
//            C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//    Site  → dentro de frontend/:  npm run dev
//
// 🔒 ISTO NÃO ABRE BURACO NO SISTEMA PUBLICADO.
// O crachá é assinado com a chave que está no config.php do SEU
// computador. E a parte do site que aceita crachá pelo endereço
// (entradaDeDev.js) é apagada pelo Vite quando o site é gerado
// pra subir no servidor — foi conferido.
// ============================================================

require __DIR__ . '/../backend/lib/Http.php';
require __DIR__ . '/../backend/lib/Database.php';
require __DIR__ . '/../backend/lib/Jwt.php';

$pdo = Database::conn();

// Pega o primeiro curso que TENHA módulos — não adianta entrar
// num curso vazio, a tela não teria nada pra mostrar.
$curso = $pdo->query(
    'SELECT c.id, c.nome, c.unidade_id
       FROM cursos c
       JOIN modulos m ON m.curso_id = c.id
      GROUP BY c.id, c.nome, c.unidade_id
      ORDER BY COUNT(m.id) DESC
      LIMIT 1'
)->fetch();

if (!$curso) {
    exit("Nenhum curso com módulos no banco. Cadastre conteúdo antes.\n");
}

$stmt = $pdo->prepare('SELECT nome FROM unidades WHERE id = ?');
$stmt->execute([(int)$curso['unidade_id']]);
$unidade = $stmt->fetchColumn() ?: 'Vitória';

$token = Jwt::encode([
    'role'      => 'aluno',
    'unidadeId' => (int)$curso['unidade_id'],
    'alunoId'   => 9999,
    'matricula' => '9999',
    'cursoId'   => (int)$curso['id'],
    'user'      => [
        'id'        => 9999,
        'nome'      => 'Rafael Lima dos Santos',   // aluno de mentira
        'matricula' => '9999',
        'role'      => 'aluno',
        'unidade'   => $unidade,
        'curso'     => $curso['nome'],
    ],
]);

$endereco = 'http://localhost:5173/#dev-token=' . $token;

echo "Entrando como aluno de teste\n";
echo "  Curso:   {$curso['nome']}\n";
echo "  Unidade: {$unidade}\n\n";

// Abre o navegador padrão do Windows.
// O "start" precisa de um título vazio ("") antes do endereço,
// senão ele acha que o endereço é o título da janela.
exec('start "" "' . $endereco . '"');

echo "Navegador aberto. Se não abriu, copie o endereço abaixo:\n\n$endereco\n";
