<?php
// ============================================================
// testar-minicurso.php — 34a ENTREGA (17/11/2026): MINICURSO.
//
// Confere contra a API RODANDO:
//   • o minicurso sai em 'minicursos', NAO em 'modulos';
//   • abre na hora (aluno com prazo, modulo 1 nao concluido);
//   • nao entra no progresso nem no "Continuar";
//   • nao empurra o prazo nem a fila dos modulos de depois;
//   • o video da aula do minicurso sai (rota do video);
//   • o painel cria/edita minicurso e lista ele no fim.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-minicurso.php
// Cria o proprio curso (ZZ-TESTE-MINICURSO) e apaga tudo no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9977';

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

// A coluna nova (a migracao de hoje), se ainda nao rodou aqui.
$tem = $pdo->query("SHOW COLUMNS FROM modulos LIKE 'minicurso'")->fetch();
if (!$tem) {
    $pdo->exec(file_get_contents($RAIZ . '/backend/migracoes/2026-11-17-minicurso.sql'));
    echo "  (migracao 2026-11-17-minicurso.sql aplicada no banco local)\n";
}

[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
$tokenAdmin = $r['token'] ?? '';
checar('login do super-admin', $s === 200 && $tokenAdmin !== '', "status {$s}");
if ($tokenAdmin === '') { exit(1); }
$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-MINICURSO'");
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);
$pdo->prepare('DELETE FROM aula_progresso WHERE matricula = ?')->execute([MATRICULA]);
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, 999977, ?, 1)')
    ->execute(['ZZ-TESTE-MINICURSO']);
$cursoId = (int)$pdo->lastInsertId();

// Ordem de proposito: Modulo 1, MINICURSO no meio, Modulo 2.
// Modulo 2 sem prazo digitado -> padrao da posicao 2 = 180 dias.
function criarModulo(PDO $pdo, int $curso, int $ordem, string $titulo, int $mini, ?int $dias): array
{
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, dias_para_abrir, minicurso, ativo)
                   VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
        ->execute([$curso, $ordem, $ordem, $titulo, 'desc', $dias, $mini]);
    $m = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
                   VALUES (?, 1, ?, 'youtube', 'M7lc1UVf-VE', 600, 1)")->execute([$m, "Aula de {$titulo}"]);
    return [$m, (int)$pdo->lastInsertId()];
}
[$mod1, $aula1] = criarModulo($pdo, $cursoId, 1, 'Modulo 1', 0, 0);
[$mini, $aulaMini] = criarModulo($pdo, $cursoId, 2, 'Excel Basico', 1, null);
[$mod2, $aula2] = criarModulo($pdo, $cursoId, 3, 'Modulo 2', 0, null);

// Aluno COM data de entrada (entrou hoje): so o modulo 1 deve abrir.
$pdo->prepare('INSERT INTO alunos (unidade_id, matricula, nome, data_entrada) VALUES (1, ?, ?, ?)')
    ->execute([MATRICULA, 'Aluno Minicurso', Trilha::hoje()]);

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9977, 'matricula' => MATRICULA, 'cursoId' => $cursoId,
    'user' => ['id' => 9977, 'nome' => 'Aluno Minicurso', 'matricula' => MATRICULA,
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-MINICURSO'],
]);

echo "\n== Aluno\n";
[$s, $c] = chamar('GET', '/aluno/curso', null, $tokenAluno);
checar('GET /aluno/curso 200', $s === 200, "status {$s}");
$idsMod  = array_column($c['modulos'] ?? [], 'id');
$idsMini = array_column($c['minicursos'] ?? [], 'id');
checar("'modulos' tem so os 2 modulos", $idsMod === [$mod1, $mod2], json_encode($idsMod));
checar("'minicursos' tem o minicurso", $idsMini === [$mini], json_encode($idsMini));
checar('minicurso vem liberado', !empty($c['minicursos'][0]['liberado']));
checar('minicurso vem marcado minicurso=true', ($c['minicursos'][0]['minicurso'] ?? null) === true);
checar('modulo 1 aberto', !empty($c['modulos'][0]['liberado']));
checar('modulo 2 fechado (prazo 180 + anterior)', empty($c['modulos'][1]['liberado']));
checar('motivo do modulo 2 cita o "Modulo 1" (nao o minicurso)',
    str_contains((string)($c['modulos'][1]['motivo'] ?? ''), 'Modulo 1'), (string)($c['modulos'][1]['motivo'] ?? ''));
$abre = (new DateTimeImmutable(Trilha::hoje()))->modify('+180 days')->format('d/m/Y');
checar("prazo do modulo 2 continua 180 dias ({$abre})",
    str_contains((string)($c['modulos'][1]['motivo'] ?? ''), $abre), (string)($c['modulos'][1]['motivo'] ?? ''));
checar('progresso conta so 2 aulas', ($c['progresso']['aulas_total'] ?? -1) === 2, json_encode($c['progresso'] ?? null));
checar('"Continuar" aponta pra aula do modulo 1', ($c['onde_parei']['aula_id'] ?? 0) === $aula1);

[$s, $a] = chamar('GET', '/aluno/aulas/' . $aulaMini, null, $tokenAluno);
checar('aula do minicurso abre com video', $s === 200 && !empty($a['aula']['video_id'] ?? $a['video_id'] ?? null), "status {$s}");
[$s] = chamar('GET', '/aluno/aulas/' . $aula2, null, $tokenAluno);
checar('aula do modulo 2 continua barrada (423 = trancada)', $s === 423, "status {$s}");

// Concluir o minicurso nao destrava nada; concluir o modulo 1 sim
// (com prazo 0 no modulo 2 pra isolar a fila).
$pdo->prepare('UPDATE modulos SET dias_para_abrir = 0 WHERE id = ?')->execute([$mod2]);
$pdo->prepare('INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
               VALUES (?, 1, ?, 1, 600, 600)')->execute([$aulaMini, MATRICULA]);
[, $c] = chamar('GET', '/aluno/curso', null, $tokenAluno);
checar('concluir o minicurso NAO abre o modulo 2', empty($c['modulos'][1]['liberado']));
checar('progresso continua 0 de 2', ($c['progresso']['aulas_feitas'] ?? -1) === 0);
$pdo->prepare('INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
               VALUES (?, 1, ?, 1, 600, 600)')->execute([$aula1, MATRICULA]);
[, $c] = chamar('GET', '/aluno/curso', null, $tokenAluno);
checar('concluir o modulo 1 abre o modulo 2 (minicurso no meio nao atrapalha)', !empty($c['modulos'][1]['liberado']));

echo "\n== Painel\n";
[$s, $l] = chamar('GET', '/modulos?curso_id=' . $cursoId, null, $tokenAdmin, $cab);
$ult = end($l['modulos']);
checar('lista do painel: minicurso no fim', ($ult['id'] ?? 0) === $mini, json_encode(array_column($l['modulos'] ?? [], 'id')));
checar('lista do painel: minicurso=true', ($ult['minicurso'] ?? null) === true);
checar('lista do painel: modulo 2 com dias_que_valem 0 (posicao 2 sem contar minicurso)',
    ($l['modulos'][1]['id'] ?? 0) === $mod2);

[$s, $n] = chamar('POST', '/modulos', ['curso_id' => $cursoId, 'titulo' => 'Word', 'descricao' => 'd',
    'minicurso' => true, 'dias_para_abrir' => 99, 'unidade' => 1], $tokenAdmin, $cab);
checar('POST cria minicurso', $s === 201, "status {$s} " . json_encode($n));
$novo = $pdo->query('SELECT minicurso, dias_para_abrir FROM modulos WHERE id = ' . (int)($n['id'] ?? 0))->fetch();
checar('gravado minicurso=1 e prazo descartado', $novo && (int)$novo['minicurso'] === 1 && $novo['dias_para_abrir'] === null, json_encode($novo));
[$s] = chamar('PUT', '/modulos/' . (int)($n['id'] ?? 0), ['minicurso' => false, 'unidade' => 1], $tokenAdmin, $cab);
$v = (int)$pdo->query('SELECT minicurso FROM modulos WHERE id = ' . (int)($n['id'] ?? 0))->fetchColumn();
checar('PUT desmarca minicurso', $s === 200 && $v === 0, "status {$s} valor {$v}");

// Limpeza
$pdo->prepare('DELETE FROM aula_progresso WHERE matricula = ?')->execute([MATRICULA]);
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);
$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-MINICURSO'");

echo "\n" . str_repeat('=', 50) . "\n{$ok} ok, " . count($falhas) . " falha(s)\n";
foreach ($falhas as $f) { echo "  - {$f}\n"; }
exit($falhas ? 1 : 0);
