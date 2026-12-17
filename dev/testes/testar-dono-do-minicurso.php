<?php
// ============================================================
// testar-dono-do-minicurso.php — 08/12/2026: QUEM RESPONDE AS
// DÚVIDAS DO MINICURSO.
//
// Confere contra a API RODANDO (8000):
//   • criar/editar minicurso com professor_id (validado: da unidade);
//   • a lista do painel mostra professor_id e professor_nome;
//   • dúvida em aula SOLTA do minicurso vai pro dono do minicurso;
//   • aula numa disciplina COM dono continua indo pro dono dela;
//   • professor desta unidade vê a dúvida na fila dele;
//   • professor de OUTRA unidade é recusado (400); vazio = coordenação.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-dono-do-minicurso.php
// Cria tudo com "zz" e apaga no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';

const API = 'http://localhost:8000/api';
const MAT = '9944';

$ok = 0; $falhas = [];
function checar(string $o, bool $p, string $d = ''): void
{
    global $ok, $falhas;
    if ($p) { $ok++; echo "  ok   {$o}\n"; }
    else { $falhas[] = "{$o} -> {$d}"; echo "  FALHOU  {$o}  -> {$d}\n"; }
}
function chamar(string $metodo, string $rota, ?array $corpo = null, ?string $token = null, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $h = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) { $h[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $h[] = "{$k}: {$v}"; }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 20]);
    if ($corpo !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE)); }
    $b = curl_exec($ch); $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$s, json_decode((string)$b, true), (string)$b];
}

$pdo = Database::conn();
function limpar(PDO $pdo): void
{
    $pdo->exec("DELETE dm FROM duvida_mensagens dm JOIN duvidas d ON d.id = dm.duvida_id WHERE d.matricula = '" . MAT . "'");
    $pdo->prepare('DELETE FROM duvidas WHERE matricula = ?')->execute([MAT]);
    $pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MAT]);
    $pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-DONO-MINI'");
    $pdo->exec("DELETE FROM usuarios WHERE usuario IN ('zz-prof-mini', 'zz-prof-outra', 'zz-prof-disc')");
}
limpar($pdo);

$prof = [];
foreach (['zz-prof-mini' => 1, 'zz-prof-outra' => 2, 'zz-prof-disc' => 1] as $u => $uni) {
    $pdo->prepare("INSERT INTO usuarios (unidade_id, usuario, senha_hash, nome, role, ativo) VALUES (?, ?, 'x', ?, 'professor', 1)")
        ->execute([$uni, $u, 'Prof ' . $u]);
    $prof[$u] = (int)$pdo->lastInsertId();
}
function cracha(array $p): string { return Jwt::encode($p); }
$super = cracha(['role' => 'admin', 'adminId' => 1, 'adminRole' => 'super', 'unidadeId' => null,
    'user' => ['id' => 1, 'nome' => 'Super', 'role' => 'admin', 'adminRole' => 'super']]);
$cab = ['X-Unidade-Id' => '1'];

$pdo->prepare("INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, 999944, 'ZZ-DONO-MINI', 1)")->execute();
$curso = (int)$pdo->lastInsertId();

echo "\n== Painel\n";
[$s, $r, $b] = chamar('POST', '/modulos', ['curso_id' => $curso, 'titulo' => 'Calculo', 'descricao' => 'd',
    'minicurso' => true, 'professor_id' => $prof['zz-prof-outra']], $super, $cab);
checar('professor de OUTRA unidade é recusado (400)', $s === 400, "{$s} {$b}");
[$s, $r, $b] = chamar('POST', '/modulos', ['curso_id' => $curso, 'titulo' => 'Calculo', 'descricao' => 'd',
    'minicurso' => true, 'professor_id' => $prof['zz-prof-mini']], $super, $cab);
$mini = (int)($r['id'] ?? 0);
checar('cria minicurso com o professor (201)', $s === 201 && $mini > 0, "{$s} {$b}");
[$s, $l] = chamar('GET', '/modulos?curso_id=' . $curso, null, $super, $cab);
$m = $l['modulos'][0] ?? [];
checar('lista mostra professor_id e nome', ($m['professor_id'] ?? 0) === $prof['zz-prof-mini'] && ($m['professor_nome'] ?? '') === 'Prof zz-prof-mini', json_encode($m));
[$s] = chamar('PUT', '/modulos/' . $mini, ['professor_id' => null], $super, $cab);
$v = $pdo->query("SELECT professor_id FROM modulos WHERE id = {$mini}")->fetchColumn();
checar('PUT vazio devolve à coordenação', $s === 200 && $v === null, "{$s} " . var_export($v, true));
[$s] = chamar('PUT', '/modulos/' . $mini, ['professor_id' => $prof['zz-prof-mini']], $super, $cab);
checar('PUT põe o professor de volta', $s === 200);

echo "\n== Dúvidas do aluno\n";
$pdo->prepare("INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
               VALUES (?, 1, 'Aula solta', 'youtube', 'M7lc1UVf-VE', 600, 1)")->execute([$mini]);
$aulaSolta = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO disciplinas (modulo_id, titulo, ordem, ativo, professor_id) VALUES (?, ?, 1, 1, ?)')
    ->execute([$mini, 'Disc com dono', $prof['zz-prof-disc']]);
$disc = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO aulas (modulo_id, disciplina_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
               VALUES (?, ?, 1, 'Aula da disciplina', 'youtube', 'M7lc1UVf-VE', 600, 1)")->execute([$mini, $disc]);
$aulaDisc = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO alunos (unidade_id, matricula, nome, curso_id, data_entrada) VALUES (1, ?, ?, ?, CURDATE())')
    ->execute([MAT, 'Aluno Mini', $curso]);
$aluno = cracha(['role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9944, 'matricula' => MAT, 'cursoId' => $curso,
    'user' => ['id' => 9944, 'nome' => 'Aluno Mini', 'matricula' => MAT, 'role' => 'aluno']]);

foreach (['solta' => $aulaSolta, 'disciplina' => $aulaDisc] as $nome => $aula) {
    [$s, , $b] = chamar('POST', "/aluno/aulas/{$aula}/duvidas", ['assunto' => "Duvida {$nome}", 'texto' => 'Como faz?'], $aluno);
    checar("aluno abre dúvida na aula {$nome}", $s === 200 || $s === 201, "{$s} {$b}");
}
$donoSolta = (int)$pdo->query("SELECT professor_id FROM duvidas WHERE matricula = '" . MAT . "' AND aula_id = {$aulaSolta}")->fetchColumn();
$donoDisc  = (int)$pdo->query("SELECT professor_id FROM duvidas WHERE matricula = '" . MAT . "' AND aula_id = {$aulaDisc}")->fetchColumn();
checar('aula solta do minicurso → dono do minicurso', $donoSolta === $prof['zz-prof-mini'], (string)$donoSolta);
checar('aula com disciplina com dono → dono da disciplina', $donoDisc === $prof['zz-prof-disc'], (string)$donoDisc);

$tokProf = cracha(['role' => 'admin', 'adminId' => $prof['zz-prof-mini'], 'adminRole' => 'professor', 'unidadeId' => 1,
    'user' => ['id' => $prof['zz-prof-mini'], 'nome' => 'Prof', 'role' => 'admin', 'adminRole' => 'professor']]);
[$s, $r] = chamar('GET', '/duvidas', null, $tokProf, $cab);
checar('professor do minicurso vê a dúvida na fila dele', count($r['duvidas'] ?? []) === 1, json_encode(array_column($r['duvidas'] ?? [], 'id')));

limpar($pdo);
echo "\n" . str_repeat('=', 50) . "\n{$ok} ok, " . count($falhas) . " falha(s)\n";
foreach ($falhas as $f) { echo "  - {$f}\n"; }
exit($falhas ? 1 : 0);
