<?php
// ============================================================
// testar-prova-e-certificado.php — 37a ENTREGA (25/11/2026):
// PROVA DO MINICURSO + CERTIFICADO EM PDF.
//
// Confere contra a API RODANDO as regras DELA:
//   • a prova so existe em minicurso, solta, uma por minicurso;
//   • a prova so abre com TODAS as aulas assistidas;
//   • nota minima 6 (6 exato passa), 2 tentativas, vale a melhor;
//   • reprovou nas 2 = reprovado de vez (sem certificado);
//   • o certificado e uma fotografia: mesmo codigo ao baixar de novo,
//     e renomear o minicurso nao muda o papel ja emitido;
//   • o PDF so sai com selo valido; a conferencia publica nao mostra
//     matricula nem nota;
//   • a assinatura da direcao (JPEG) entra no PDF.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-prova-e-certificado.php
// Cria o proprio curso (ZZ-TESTE-CERTIFICADO) e apaga tudo no fim.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';
const MAT_A = '9981';   // vai reprovar
const MAT_B = '9982';   // vai passar com 6 exato na 2a
const MAT_C = '9983';   // so assiste metade

$ok = 0; $falhas = [];
function checar(string $o, bool $p, string $d = ''): void
{
    global $ok, $falhas;
    if ($p) { $ok++; echo "  ok   {$o}\n"; }
    else { $falhas[] = "{$o} -> {$d}"; echo "  FALHOU  {$o}  -> {$d}\n"; }
}
function chamar(string $metodo, string $rota, $corpo = null, ?string $token = null, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $h = ['Accept: application/json'];
    if (!is_array($corpo) || !isset($corpo['__arquivo'])) { $h[] = 'Content-Type: application/json'; }
    if ($token) { $h[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $h[] = "{$k}: {$v}"; }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30, CURLOPT_HEADER => true]);
    if (is_array($corpo) && isset($corpo['__arquivo'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['arquivo' => $corpo['__arquivo']]);
    } elseif ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    $b = (string)curl_exec($ch);
    $s = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $tam = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $cabecalhos = substr($b, 0, $tam);
    $corpoResp  = substr($b, $tam);
    return [$s, json_decode($corpoResp, true), $corpoResp, $cabecalhos];
}
function tokenAluno(string $mat, int $curso, string $nome): string
{
    return Jwt::encode([
        'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => (int)$mat, 'matricula' => $mat, 'cursoId' => $curso,
        'user' => ['id' => (int)$mat, 'nome' => $nome, 'matricula' => $mat,
                   'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-CERTIFICADO'],
    ]);
}

$pdo = Database::conn();
$pdo->query('SELECT carga_horaria FROM modulos LIMIT 1');   // a migracao de hoje precisa ter rodado

[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
$tokenAdmin = $r['token'] ?? '';
checar('login do super-admin', $s === 200 && $tokenAdmin !== '', "status {$s}");
if ($tokenAdmin === '') { exit(1); }
$cab = ['X-Unidade-Id' => '1'];

function limpar(PDO $pdo): void
{
    foreach ([MAT_A, MAT_B, MAT_C] as $m) {
        $pdo->prepare('DELETE FROM certificados WHERE matricula = ?')->execute([$m]);
        $pdo->prepare('DELETE FROM tentativas WHERE matricula = ?')->execute([$m]);
        $pdo->prepare('DELETE FROM aula_progresso WHERE matricula = ?')->execute([$m]);
        $pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([$m]);
    }
    $pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-CERTIFICADO'");
}
limpar($pdo);

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, 999981, ?, 1)')
    ->execute(['ZZ-TESTE-CERTIFICADO']);
$cursoId = (int)$pdo->lastInsertId();

// Um modulo comum e um minicurso com 2 aulas.
$pdo->prepare("INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, dias_para_abrir, minicurso, ativo)
               VALUES (?, 1, 1, 'Modulo 1', 'd', 0, 0, 1)")->execute([$cursoId]);
$mod1 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, minicurso, ativo)
               VALUES (?, 2, 2, 'Excel Básico', 'd', 1, 1)")->execute([$cursoId]);
$mini = (int)$pdo->lastInsertId();
$aulas = [];
foreach ([1, 2] as $o) {
    $pdo->prepare("INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
                   VALUES (?, ?, ?, 'youtube', 'M7lc1UVf-VE', 600, 1)")->execute([$mini, $o, "Aula {$o}"]);
    $aulas[] = (int)$pdo->lastInsertId();
}

foreach ([[MAT_A, 'Ana Reprovada'], [MAT_B, 'Bruno Aprovado da Silva'], [MAT_C, 'Carla Metade']] as [$m, $n]) {
    $pdo->prepare('INSERT INTO alunos (unidade_id, matricula, nome, data_entrada) VALUES (1, ?, ?, ?)')
        ->execute([$m, $n, Trilha::hoje()]);
}
$tA = tokenAluno(MAT_A, $cursoId, 'Ana Reprovada');
$tB = tokenAluno(MAT_B, $cursoId, 'Bruno Aprovado da Silva');
$tC = tokenAluno(MAT_C, $cursoId, 'Carla Metade');

// ------------------------------------------------------------
echo "\n== 1. Painel: carga horaria e as regras da prova\n";
[$s] = chamar('PUT', '/modulos/' . $mini, ['carga_horaria' => 0, 'unidade' => 1], $tokenAdmin, $cab);
checar('carga horaria 0 recusada (400)', $s === 400, "status {$s}");
[$s] = chamar('PUT', '/modulos/' . $mini, ['carga_horaria' => 8, 'unidade' => 1], $tokenAdmin, $cab);
checar('carga horaria 8 aceita', $s === 200, "status {$s}");
[, $l] = chamar('GET', '/modulos?curso_id=' . $cursoId, null, $tokenAdmin, $cab);
$noPainel = array_values(array_filter($l['modulos'] ?? [], fn($m) => $m['id'] === $mini))[0] ?? [];
checar('painel lista carga_horaria 8', ($noPainel['carga_horaria'] ?? null) === 8, json_encode($noPainel));

[, $al] = chamar('GET', '/aulas?modulo_id=' . $mini, null, $tokenAdmin, $cab);
checar('GET /aulas diz que o modulo e minicurso', ($al['modulo']['minicurso'] ?? null) === true, json_encode($al['modulo'] ?? null));

$base = ['titulo' => 'Prova', 'nota_maxima' => 10, 'sorteio_qtd' => 0, 'prova' => true, 'unidade' => 1];
[$s, $r] = chamar('POST', '/exercicios', $base + ['modulo_id' => $mod1], $tokenAdmin, $cab);
checar('prova em modulo comum recusada (400)', $s === 400, "status {$s} " . json_encode($r));
[$s, $r] = chamar('POST', '/exercicios', $base + ['modulo_id' => $mini, 'aula_id' => $aulas[0]], $tokenAdmin, $cab);
checar('prova presa a aula recusada (400)', $s === 400, "status {$s} " . json_encode($r));
[$s, $r] = chamar('POST', '/exercicios', $base + ['modulo_id' => $mini], $tokenAdmin, $cab);
checar('prova do minicurso criada (201)', $s === 201, "status {$s} " . json_encode($r));
$prova = (int)($r['id'] ?? 0);
[$s] = chamar('POST', '/exercicios', $base + ['modulo_id' => $mini], $tokenAdmin, $cab);
checar('segunda prova no mesmo minicurso recusada (409)', $s === 409, "status {$s}");
[$s] = chamar('PUT', '/exercicios/' . $prova, ['aula_id' => $aulas[0], 'unidade' => 1], $tokenAdmin, $cab);
checar('prender a prova a uma aula depois recusado (400)', $s === 400, "status {$s}");
[$s, $e] = chamar('GET', '/exercicios/' . $prova, null, $tokenAdmin, $cab);
checar('GET /exercicios/{id} devolve prova=true', ($e['prova'] ?? null) === true);

// Um exercicio comum no minicurso, preso a aula 1 (nao pode ser confundido com a prova)
[$s, $r] = chamar('POST', '/exercicios', ['titulo' => 'Fixacao', 'modulo_id' => $mini, 'aula_id' => $aulas[0],
    'sorteio_qtd' => 0, 'unidade' => 1], $tokenAdmin, $cab);
$fixacao = (int)($r['id'] ?? 0);
checar('exercicio comum no minicurso criado', $s === 201 && $fixacao > 0, "status {$s}");
$pdo->prepare('UPDATE exercicios SET ativo = 0 WHERE id = ?')->execute([$fixacao]);   // fora do caminho

// 5 perguntas, peso 1: 3 certas = 6,0 (o limite exato)
$qs = [];
for ($i = 1; $i <= 5; $i++) {
    $qs[] = ['enunciado' => "Pergunta {$i}", 'peso' => 1, 'alternativas' => [
        ['texto' => 'certa', 'correta' => true], ['texto' => 'errada', 'correta' => false]]];
}
[$s, $r] = chamar('PUT', '/exercicios/' . $prova . '/questoes', ['questoes' => $qs, 'unidade' => 1], $tokenAdmin, $cab);
checar('5 perguntas salvas na prova', $s === 200, "status {$s} " . json_encode($r));
[, $e] = chamar('GET', '/exercicios/' . $prova, null, $tokenAdmin, $cab);
$certa = []; $errada = [];
foreach ($e['questoes'] ?? [] as $q) {
    foreach ($q['alternativas'] as $a) {
        if ($a['correta']) { $certa[$q['id']] = $a['id']; } else { $errada[$q['id']] = $a['id']; }
    }
}
function respostas(array $certa, array $errada, int $quantasCertas): array
{
    $r = []; $i = 0;
    foreach ($certa as $q => $a) { $r[$q] = $i++ < $quantasCertas ? $a : $errada[$q]; }
    return $r;
}

// ------------------------------------------------------------
echo "\n== 2. Aluno: a prova trancada ate assistir tudo\n";
[$s, $c] = chamar('GET', '/aluno/curso', null, $tA);
$mc = $c['minicursos'][0] ?? [];
checar('minicurso traz certificado.estado = assistir', ($mc['certificado']['estado'] ?? '') === 'assistir', json_encode($mc['certificado'] ?? null));
checar('nota minima 6 informada', ($mc['certificado']['nota_minima'] ?? null) == 6);
checar('carga horaria 8 no minicurso', ($mc['carga_horaria'] ?? null) === 8);
checar('a prova NAO aparece na lista comum de exercicios do minicurso',
    !in_array($prova, array_column($mc['exercicios'] ?? [], 'id'), true));
checar("trilha: 'prova' com liberada=false", isset($mc['prova']) && $mc['prova']['liberada'] === false);
[$s, $r] = chamar('GET', '/aluno/exercicios/' . $prova, null, $tA);
checar('abrir a prova antes de assistir = 423', $s === 423, "status {$s}");
checar('o motivo manda assistir as aulas', str_contains((string)($r['message'] ?? ''), 'Assista todas'), (string)($r['message'] ?? ''));
[$s] = chamar('POST', '/aluno/exercicios/' . $prova . '/responder', ['respostas' => respostas($certa, $errada, 5)], $tA);
checar('responder direto pelo endereco antes de assistir = 423', $s === 423, "status {$s}");
[, $lst] = chamar('GET', '/aluno/exercicios', null, $tA);
$naAba = array_values(array_filter($lst['exercicios'] ?? [], fn($x) => $x['id'] === $prova))[0] ?? [];
checar('aba Exercicios: prova=true, trancada, com motivo',
    ($naAba['prova'] ?? null) === true && ($naAba['liberado'] ?? null) === false && str_contains((string)($naAba['motivo'] ?? ''), 'Assista'),
    json_encode($naAba));

$assistir = function (string $mat, int $aula) use ($pdo) {
    $pdo->prepare('INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
                   VALUES (?, 1, ?, 1, 600, 600)')->execute([$aula, $mat]);
};
$assistir(MAT_C, $aulas[0]);
[, $c] = chamar('GET', '/aluno/curso', null, $tC);
checar('com metade das aulas continua "assistir"', ($c['minicursos'][0]['certificado']['estado'] ?? '') === 'assistir');
[$s] = chamar('GET', '/aluno/exercicios/' . $prova, null, $tC);
checar('com metade das aulas a prova segue 423', $s === 423, "status {$s}");

foreach ([MAT_A, MAT_B] as $m) { foreach ($aulas as $a) { $assistir($m, $a); } }
[, $c] = chamar('GET', '/aluno/curso', null, $tA);
checar('assistiu tudo: estado = disponivel', ($c['minicursos'][0]['certificado']['estado'] ?? '') === 'disponivel', json_encode($c['minicursos'][0]['certificado'] ?? null));
checar('restam 2 tentativas', ($c['minicursos'][0]['certificado']['restantes'] ?? null) === 2);
[$s, $r] = chamar('GET', '/aluno/exercicios/' . $prova, null, $tA);
checar('a prova abre (200)', $s === 200, "status {$s}");
checar('a prova avisa a nota minima ao abrir', ($r['prova']['nota_minima'] ?? null) == 6, json_encode($r['prova'] ?? null));
checar('o gabarito NAO vai para o aluno', !str_contains(json_encode($r), 'correta'));

// ------------------------------------------------------------
echo "\n== 3. Ana: 4,0 e depois 2,0 -> reprovada de vez\n";
[$s, $r] = chamar('POST', '/aluno/exercicios/' . $prova . '/responder', ['respostas' => respostas($certa, $errada, 2)], $tA);
checar('1a tentativa nota 4', $s === 200 && (float)$r['nota'] === 4.0, "status {$s} nota " . ($r['nota'] ?? '?'));
checar('resultado: ainda disponivel, 1 restante', ($r['prova']['estado'] ?? '') === 'disponivel' && ($r['prova']['restantes'] ?? null) === 1, json_encode($r['prova'] ?? null));
checar('com tentativa sobrando, o gabarito NAO sai (nem no JSON)',
    count($r['questoes'] ?? []) === 5
    && count(array_filter($r['questoes'], fn($q) => $q['correta_id'] !== null || $q['correta_texto'] !== null)) === 0);
[$s] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, $tA);
checar('certificado antes de passar = 409', $s === 409, "status {$s}");
chamar('GET', '/aluno/exercicios/' . $prova, null, $tA);
[$s, $r] = chamar('POST', '/aluno/exercicios/' . $prova . '/responder', ['respostas' => respostas($certa, $errada, 1)], $tA);
checar('2a tentativa nota 2', $s === 200 && (float)$r['nota'] === 2.0);
checar('resultado: reprovado, melhor nota 4', ($r['prova']['estado'] ?? '') === 'reprovado' && (float)($r['prova']['melhor_nota'] ?? -1) === 4.0, json_encode($r['prova'] ?? null));
checar('prova encerrada: agora o gabarito aparece',
    count(array_filter($r['questoes'] ?? [], fn($q) => $q['correta_texto'] === 'certa')) === 5);
[$s] = chamar('GET', '/aluno/exercicios/' . $prova, null, $tA);
checar('reprovado: a prova nao abre mais (409)', $s === 409, "status {$s}");
[$s] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, $tA);
checar('reprovado: sem certificado (409)', $s === 409, "status {$s}");
[, $c] = chamar('GET', '/aluno/curso', null, $tA);
checar('tela do minicurso: reprovado', ($c['minicursos'][0]['certificado']['estado'] ?? '') === 'reprovado');

// ------------------------------------------------------------
echo "\n== 4. Bruno: 4,0 e depois 6,0 exato -> aprovado\n";
chamar('GET', '/aluno/exercicios/' . $prova, null, $tB);
chamar('POST', '/aluno/exercicios/' . $prova . '/responder', ['respostas' => respostas($certa, $errada, 2)], $tB);
chamar('GET', '/aluno/exercicios/' . $prova, null, $tB);
[$s, $r] = chamar('POST', '/aluno/exercicios/' . $prova . '/responder', ['respostas' => respostas($certa, $errada, 3)], $tB);
checar('2a tentativa nota 6', $s === 200 && (float)$r['nota'] === 6.0, "status {$s} nota " . ($r['nota'] ?? '?'));
checar('6 exato = aprovado', ($r['prova']['estado'] ?? '') === 'aprovado', json_encode($r['prova'] ?? null));
checar('resultado traz o modulo para o botao do certificado', ($r['prova']['modulo_id'] ?? 0) === $mini);
checar('ainda sem codigo (nasce no 1o download)',
    array_key_exists('codigo', $r['prova'] ?? []) && $r['prova']['codigo'] === null, json_encode($r['prova'] ?? null));

[$s, $r] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, $tB);
$codigo = (string)($r['codigo'] ?? '');
checar('emite o certificado (200)', $s === 200, "status {$s} " . json_encode($r));
checar('codigo no formato XXXX-XXXX-XXXX', (bool)preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $codigo), $codigo);
checar('devolve o link com selo', str_contains((string)($r['url'] ?? ''), '/certificados/' . $codigo . '/pdf?selo='), (string)($r['url'] ?? ''));
[, $r2] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, $tB);
checar('baixar de novo = MESMO codigo', ($r2['codigo'] ?? '') === $codigo);
$linha = $pdo->query("SELECT * FROM certificados WHERE codigo = " . $pdo->quote($codigo))->fetch();
checar('fotografia: nome do cadastro, minicurso, curso, 8 h, nota 6',
    $linha && $linha['aluno_nome'] === 'Bruno Aprovado da Silva' && $linha['minicurso_titulo'] === 'Excel Básico'
    && $linha['curso_nome'] === 'ZZ-TESTE-CERTIFICADO' && (int)$linha['carga_horaria'] === 8 && (float)$linha['nota'] === 6.0,
    json_encode($linha));
[, $c] = chamar('GET', '/aluno/curso', null, $tB);
checar('tela do minicurso: aprovado com o codigo', ($c['minicursos'][0]['certificado']['codigo'] ?? '') === $codigo);
[$s] = chamar('POST', '/aluno/minicursos/' . $mod1 . '/certificado', null, $tB);
checar('certificado de modulo comum = 404', $s === 404, "status {$s}");
[$s] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, null);
checar('certificado sem login = 401', $s === 401, "status {$s}");

// ------------------------------------------------------------
echo "\n== 5. O PDF\n";
[$s, , $pdf, $h] = chamar('GET', substr((string)$r2['url'], 4));
checar('PDF com selo = 200', $s === 200, "status {$s}");
checar('Content-Type application/pdf', stripos($h, 'Content-Type: application/pdf') !== false, $h);
checar('baixa como arquivo (attachment)', stripos($h, 'attachment; filename="certificado-excel-basico.pdf"') !== false, $h);
checar('comeca com %PDF e termina em %%EOF', str_starts_with($pdf, '%PDF-1.4') && str_contains(substr($pdf, -10), '%%EOF'));
checar('o codigo esta impresso', str_contains($pdf, $codigo));
checar('o nome esta impresso', str_contains($pdf, 'Bruno Aprovado da Silva'));
checar('carga horaria impressa', str_contains($pdf, 'carga hor' . "\xE1" . 'ria de 8 horas'));
checar('"Dire' . 'cao" impresso', str_contains($pdf, 'Dire' . "\xE7\xE3" . 'o'));
checar('a nota NAO esta impressa', !str_contains($pdf, 'Nota') && !str_contains($pdf, '6,0'));
checar('sem assinatura enviada ainda: nenhum JPEG', !str_contains($pdf, 'DCTDecode'));
[$s] = chamar('GET', '/certificados/' . $codigo . '/pdf?selo=123.abc');
checar('selo inventado = 403', $s === 403, "status {$s}");
[$s] = chamar('GET', '/certificados/' . $codigo . '/pdf');
checar('sem selo = 403', $s === 403, "status {$s}");
$seloDoOutro = explode('selo=', (string)$r2['url'])[1];
[$s] = chamar('GET', '/certificados/AAAA-BBBB-CCCC/pdf?selo=' . $seloDoOutro);
checar('selo de um codigo nao abre outro', $s === 403, "status {$s}");

// ------------------------------------------------------------
echo "\n== 6. Conferencia publica\n";
[$s, $r] = chamar('GET', '/certificados/conferir/' . $codigo);
checar('conferir sem login = 200', $s === 200, "status {$s}");
checar('mostra aluno, minicurso, carga', ($r['aluno'] ?? '') === 'Bruno Aprovado da Silva' && ($r['minicurso'] ?? '') === 'Excel Básico' && ($r['carga_horaria'] ?? 0) === 8);
checar('NAO mostra matricula nem nota', !array_key_exists('matricula', $r ?? []) && !array_key_exists('nota', $r ?? []), json_encode($r));
[$s, $r] = chamar('GET', '/certificados/conferir/' . strtolower(str_replace('-', '', $codigo)));
checar('aceita minusculas e sem tracos', $s === 200 && ($r['codigo'] ?? '') === $codigo);
[$s] = chamar('GET', '/certificados/conferir/AAAA-BBBB-CCCC');
checar('codigo inexistente = 404', $s === 404, "status {$s}");

$pdo->prepare("UPDATE modulos SET titulo = 'Excel Avancado' WHERE id = ?")->execute([$mini]);
[, $r] = chamar('GET', '/certificados/conferir/' . $codigo);
checar('renomear o minicurso NAO muda o certificado emitido', ($r['minicurso'] ?? '') === 'Excel Básico', json_encode($r));
$pdo->prepare("UPDATE modulos SET titulo = 'Excel Básico' WHERE id = ?")->execute([$mini]);

// ------------------------------------------------------------
echo "\n== 7. Painel: lista, reimprimir, assinatura\n";
[$s, $r] = chamar('GET', '/certificados', null, $tokenAdmin, $cab);
$doBruno = array_values(array_filter($r['certificados'] ?? [], fn($x) => $x['codigo'] === $codigo))[0] ?? [];
checar('lista do painel tem o certificado com nota em 10', ($doBruno['nota'] ?? null) == 6.0, json_encode($doBruno));
[$s] = chamar('GET', '/certificados', null, $tB);
checar('aluno nao lista certificados do painel', $s === 401 || $s === 403, "status {$s}");
[$s, $r] = chamar('GET', '/certificados/' . $codigo . '/link', null, $tokenAdmin, $cab);
checar('painel gera link do PDF', $s === 200 && str_contains((string)($r['url'] ?? ''), 'selo='), "status {$s}");
[$s] = chamar('GET', '/certificados/' . $codigo . '/link', null, $tokenAdmin, ['X-Unidade-Id' => '2']);
checar('painel de OUTRA unidade nao reimprime (404)', $s === 404, "status {$s}");

$arquivoAss = $RAIZ . '/backend/uploads/certificado/assinatura.jpg';
$guardada = is_file($arquivoAss) ? file_get_contents($arquivoAss) : null;

[$s] = chamar('POST', '/certificados/assinatura', ['__arquivo' => new CURLFile($RAIZ . '/dev/testes/arquivos/zip-qualquer.zip', 'image/jpeg', 'a.jpg')], $tokenAdmin, $cab);
checar('assinatura que nao e JPEG recusada (415)', $s === 415, "status {$s}");
[$s] = chamar('POST', '/certificados/assinatura', ['__arquivo' => new CURLFile($RAIZ . '/dev/testes/arquivos/assinatura-teste.jpg', 'image/jpeg', 'ass.jpg')], $tA);
checar('aluno nao troca a assinatura', $s === 401 || $s === 403, "status {$s}");
[$s, $r] = chamar('POST', '/certificados/assinatura', ['__arquivo' => new CURLFile($RAIZ . '/dev/testes/arquivos/assinatura-teste.jpg', 'image/jpeg', 'ass.jpg')], $tokenAdmin, $cab);
checar('super envia a assinatura JPEG', $s === 200, "status {$s} " . json_encode($r));
[$s, $r] = chamar('GET', '/certificados/assinatura', null, $tokenAdmin, $cab);
checar('a tela ve a assinatura', ($r['tem'] ?? false) === true && str_starts_with((string)($r['imagem'] ?? ''), 'data:image/jpeg;base64,'));
[, $r2] = chamar('POST', '/aluno/minicursos/' . $mini . '/certificado', null, $tB);
[$s, , $pdf] = chamar('GET', substr((string)$r2['url'], 4));
checar('com assinatura: o PDF leva o JPEG', $s === 200 && str_contains($pdf, '/DCTDecode'));
file_put_contents(sys_get_temp_dir() . '/certificado-teste.pdf', $pdf);
echo "       (PDF de exemplo em " . sys_get_temp_dir() . "\\certificado-teste.pdf)\n";

// devolve a assinatura que estava (ou apaga a de teste)
if ($guardada !== null) { file_put_contents($arquivoAss, $guardada); } else { @unlink($arquivoAss); }

// ------------------------------------------------------------
echo "\n== 8. Regressao: o resto nao mudou\n";
[, $c] = chamar('GET', '/aluno/curso', null, $tA);
checar("'modulos' continua so o modulo comum", array_column($c['modulos'] ?? [], 'id') === [$mod1]);
checar("modulo comum sem 'prova' (null)", array_key_exists('prova', $c['modulos'][0] ?? []) && $c['modulos'][0]['prova'] === null);
checar('modulo comum sem certificado', !array_key_exists('certificado', $c['modulos'][0] ?? []));

limpar($pdo);

echo "\n" . str_repeat('=', 50) . "\n{$ok} ok, " . count($falhas) . " falha(s)\n";
foreach ($falhas as $f) { echo "  - {$f}\n"; }
exit($falhas ? 1 : 0);
