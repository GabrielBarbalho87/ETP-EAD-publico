<?php
// ============================================================
// testar-varios-cursos.php — 38a (08/12/2026): ALUNO COM MAIS DE
// UM CURSO VIGENTE NO SPONTE (ex.: Enfermagem + minicurso).
//
// Confere contra a API RODANDO:
//   • o curso principal = o que tem modulo comum (mesmo vindo 2o);
//   • /aluno/curso: modulos do principal + minicurso do outro curso
//     no bloco 'minicursos' + modulos comuns de um 3o curso em
//     'outros_cursos';
//   • aula do minicurso (outro curso) abre, marca visto, aceita
//     anotacao e duvida;
//   • aula de curso FORA do cracha continua 404;
//   • cracha antigo (so 'cursoId') continua igual: aula do outro
//     curso = 404;
//   • /aluno/exercicios traz exercicio dos dois cursos.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-varios-cursos.php
// Cria os proprios cursos (ZZ-VARIOS-*) e apaga tudo no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';
require $RAIZ . '/backend/lib/CursoResolver.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9966';

$ok = 0; $falhas = [];
function checar(string $o, bool $p, string $d = ''): void
{
    global $ok, $falhas;
    if ($p) { $ok++; echo "  ok   {$o}\n"; }
    else { $falhas[] = "{$o} -> {$d}"; echo "  FALHOU  {$o}  -> {$d}\n"; }
}
function chamar(string $metodo, string $rota, ?array $corpo = null, ?string $token = null): array
{
    $ch = curl_init(API . $rota);
    $h = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) { $h[] = 'Authorization: Bearer ' . $token; }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 20]);
    if ($corpo !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE)); }
    $b = curl_exec($ch); $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$s, json_decode((string)$b, true), (string)$b];
}

$pdo = Database::conn();

function limpar(PDO $pdo): void
{
    foreach (['aula_progresso', 'alunos', 'aula_anotacoes', 'tentativas'] as $t) {
        try { $pdo->prepare("DELETE FROM {$t} WHERE matricula = ?")->execute([MATRICULA]); } catch (Throwable $e) {}
    }
    try {
        $pdo->exec("DELETE dm FROM duvida_mensagens dm JOIN duvidas d ON d.id = dm.duvida_id WHERE d.matricula = '" . MATRICULA . "'");
        $pdo->prepare('DELETE FROM duvidas WHERE matricula = ?')->execute([MATRICULA]);
    } catch (Throwable $e) {}
    $pdo->exec("DELETE FROM cursos WHERE nome LIKE 'ZZ-VARIOS-%'");
}
limpar($pdo);

function criarCurso(PDO $pdo, string $nome, int $sponte): int
{
    $pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
        ->execute([$sponte, $nome]);
    return (int)$pdo->lastInsertId();
}
function criarModulo(PDO $pdo, int $curso, int $ordem, string $titulo, int $mini): array
{
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, dias_para_abrir, minicurso, ativo)
                   VALUES (?, ?, ?, ?, ?, 0, ?, 1)')
        ->execute([$curso, $ordem, $ordem, $titulo, 'desc', $mini]);
    $m = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
                   VALUES (?, 1, ?, 'youtube', 'M7lc1UVf-VE', 600, 1)")->execute([$m, "Aula de {$titulo}"]);
    return [$m, (int)$pdo->lastInsertId()];
}
function criarExercicio(PDO $pdo, int $modulo, string $titulo): int
{
    $pdo->prepare('INSERT INTO exercicios (modulo_id, titulo, enunciado, nota_maxima, ativo) VALUES (?, ?, ?, 10, 1)')
        ->execute([$modulo, $titulo, 'enunciado']);
    return (int)$pdo->lastInsertId();
}

$enf   = criarCurso($pdo, 'ZZ-VARIOS-ENFERMAGEM', 999961);
$mcc   = criarCurso($pdo, 'ZZ-VARIOS-MINICURSO', 999962);
$rad   = criarCurso($pdo, 'ZZ-VARIOS-RADIOLOGIA', 999963);
$fora  = criarCurso($pdo, 'ZZ-VARIOS-FORA', 999964);
[$modEnf, $aulaEnf]   = criarModulo($pdo, $enf, 1, 'Modulo 1 Enf', 0);
[$modMini, $aulaMini] = criarModulo($pdo, $mcc, 1, 'Calculo de Medicamentos', 1);
[$modRad, $aulaRad]   = criarModulo($pdo, $rad, 1, 'Modulo 1 Rad', 0);
[$modFora, $aulaFora] = criarModulo($pdo, $fora, 1, 'Modulo 1 Fora', 0);
$exEnf  = criarExercicio($pdo, $modEnf, 'Exercicio Enf');
$exMini = criarExercicio($pdo, $modMini, 'Exercicio Mini');

$pdo->prepare('INSERT INTO alunos (unidade_id, matricula, nome, data_entrada) VALUES (1, ?, ?, ?)')
    ->execute([MATRICULA, 'Aluna Varios Cursos', Trilha::hoje()]);

echo "\n== Qual curso e o principal\n";
// O Sponte manda o minicurso PRIMEIRO (foi o caso real).
$cursos = CursoResolver::variosPorSponte(1, [
    ['curso_id' => 999962, 'nome' => 'Minicurso', 'turma_id' => 2, 'turma_nome' => 'Turma Mini'],
    ['curso_id' => 999961, 'nome' => 'Enfermagem', 'turma_id' => 1, 'turma_nome' => 'Turma Enf'],
    ['curso_id' => 888888, 'nome' => 'Nao cadastrado aqui'],
]);
checar('2 cursos reconhecidos (o nao cadastrado fica fora)', count($cursos) === 2, json_encode($cursos));
checar('principal = Enfermagem (tem modulo comum), mesmo vindo 2o', ($cursos[0]['id'] ?? 0) === $enf, json_encode($cursos));
checar('turma do principal = a da Enfermagem', ($cursos[0]['turma_id'] ?? 0) === 1);
$so = CursoResolver::variosPorSponte(1, [['curso_id' => 999962, 'nome' => 'Mini']]);
checar('so o minicurso: ele mesmo e o principal', count($so) === 1 && $so[0]['id'] === $mcc);

function cracha(array $ids, int $principal): string
{
    $c = ['role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9966, 'matricula' => MATRICULA, 'cursoId' => $principal,
        'user' => ['id' => 9966, 'nome' => 'Aluna Varios Cursos', 'matricula' => MATRICULA,
                   'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ']];
    if ($ids) $c['cursoIds'] = $ids;
    return Jwt::encode($c);
}
$token = cracha([$enf, $mcc, $rad], $enf);

echo "\n== Tela do curso\n";
[$s, $c] = chamar('GET', '/aluno/curso', null, $token);
checar('GET /aluno/curso 200', $s === 200, "status {$s}");
checar('titulo = curso principal', ($c['curso']['id'] ?? 0) === $enf);
checar("'modulos' = so o da Enfermagem", array_column($c['modulos'] ?? [], 'id') === [$modEnf], json_encode(array_column($c['modulos'] ?? [], 'id')));
checar("'minicursos' traz o minicurso do OUTRO curso", array_column($c['minicursos'] ?? [], 'id') === [$modMini], json_encode(array_column($c['minicursos'] ?? [], 'id')));
checar('minicurso liberado', !empty($c['minicursos'][0]['liberado']));
checar("'outros_cursos' traz a Radiologia com o modulo dela",
    ($c['outros_cursos'][0]['curso']['id'] ?? 0) === $rad
    && array_column($c['outros_cursos'][0]['modulos'] ?? [], 'id') === [$modRad], json_encode($c['outros_cursos'] ?? null));
checar('progresso conta so a Enfermagem (1 aula)', ($c['progresso']['aulas_total'] ?? -1) === 1, json_encode($c['progresso'] ?? null));
checar('curso de fora NAO aparece', !str_contains(json_encode($c), 'ZZ-VARIOS-FORA'));

echo "\n== Aulas\n";
[$s] = chamar('GET', '/aluno/aulas/' . $aulaEnf, null, $token);
checar('aula da Enfermagem abre', $s === 200, "status {$s}");
[$s, $a] = chamar('GET', '/aluno/aulas/' . $aulaMini, null, $token);
checar('aula do minicurso (outro curso) abre', $s === 200, "status {$s}");
[$s] = chamar('GET', '/aluno/aulas/' . $aulaRad, null, $token);
checar('aula da Radiologia (3o curso) abre', $s === 200, "status {$s}");
[$s] = chamar('GET', '/aluno/aulas/' . $aulaFora, null, $token);
checar('aula de curso FORA do cracha = 404', $s === 404, "status {$s}");
[$s, , $b] = chamar('POST', '/aluno/aulas/' . $aulaMini . '/visto', ['segundos' => 30, 'posicao' => 30], $token);
checar('marcar visto na aula do minicurso', $s === 200, "status {$s} {$b}");
[$s, , $b] = chamar('PUT', '/aluno/aulas/' . $aulaMini . '/anotacao', ['texto' => 'nota do minicurso'], $token);
checar('anotacao na aula do minicurso', $s === 200, "status {$s} {$b}");
[$s, , $b] = chamar('POST', '/aluno/aulas/' . $aulaMini . '/duvidas', ['assunto' => 'Teste', 'texto' => 'duvida do minicurso'], $token);
checar('duvida na aula do minicurso', $s === 200 || $s === 201, "status {$s} {$b}");

echo "\n== Exercicios\n";
[$s, $e] = chamar('GET', '/aluno/exercicios', null, $token);
$ids = array_column($e['exercicios'] ?? [], 'id');
checar('lista traz exercicio dos dois cursos', in_array($exEnf, $ids, true) && in_array($exMini, $ids, true), json_encode($ids));
[$s] = chamar('GET', '/aluno/exercicios/' . $exMini, null, $token);
checar('exercicio do minicurso nao da 404', $s !== 404, "status {$s}");

echo "\n== Cracha antigo (so cursoId)\n";
$antigo = cracha([], $enf);
[$s, $c] = chamar('GET', '/aluno/curso', null, $antigo);
checar('curso abre igual', $s === 200 && array_column($c['modulos'] ?? [], 'id') === [$modEnf]);
checar('sem minicurso do outro curso', ($c['minicursos'] ?? []) === []);
[$s] = chamar('GET', '/aluno/aulas/' . $aulaMini, null, $antigo);
checar('aula do outro curso = 404', $s === 404, "status {$s}");

limpar($pdo);
echo "\n" . str_repeat('=', 50) . "\n{$ok} ok, " . count($falhas) . " falha(s)\n";
foreach ($falhas as $f) { echo "  - {$f}\n"; }
exit($falhas ? 1 : 0);
