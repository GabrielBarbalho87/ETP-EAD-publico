<?php
// ============================================================
// testar-anotacoes-do-aluno.php
//
// Confere o CADERNO DO ALUNO (02/09/2026): a caixa de anotacao
// que cada aula ganhou.
//
// 🔒 A CONFERENCIA MAIS IMPORTANTE E A DE PRIVACIDADE.
// A anotacao e do aluno e de mais ninguem. Se um dia alguem
// mexer nesta rota e a matricula passar a sair do corpo do
// pedido em vez do cracha, um aluno leria (e sobrescreveria) o
// caderno do colega — e isso NAO daria erro nenhum, nem apareceria
// em tela nenhuma. So um teste pega.
//
// E as outras regras:
//   • a rota passa pela MESMA porta da aula: aula de outro curso
//     da 404, aula trancada da 423;
//   • anotacao apagada e LINHA APAGADA, nao linha vazia (senao
//     sobra uma linha em branco por aula, pra sempre);
//   • o texto volta junto com a aula, pra caixa ja abrir cheia.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-anotacoes-do-aluno.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-CADERNO) e leva tudo embora.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API   = 'http://localhost:8000/api';
const MAT_A = '9951';   // a dona do caderno
const MAT_B = '9952';   // o colega curioso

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

echo str_repeat('=', 62) . "\n";
echo "TESTE — O CADERNO DO ALUNO (anotacoes da aula)\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-CADERNO'");
foreach ([MAT_A, MAT_B] as $m) {
    $pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([$m]);
}

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999990, 'ZZ-TESTE-CADERNO']);
$cursoId = (int)$pdo->lastInsertId();

// Um curso com 2 modulos: o 2o fica TRANCADO (o 1o nao foi
// concluido), e e nele que a regra do cadeado e medida.
$mod = [];
$aula = [];
for ($i = 1; $i <= 2; $i++) {
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, ativo) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([$cursoId, $i, $i, "Modulo {$i}", 'descricao']);
    $mod[$i] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, 1, ?, ?, ?, ?, 1)'
    )->execute([$mod[$i], "Aula do modulo {$i}", 'youtube', 'M7lc1UVf-VE', 600]);
    $aula[$i] = (int)$pdo->lastInsertId();
}

// Um curso de OUTRO aluno, pra provar que a rota nao atravessa.
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999989, 'ZZ-TESTE-CADERNO-OUTRO']);
$cursoOutro = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, ativo) VALUES (?, 1, 1, ?, ?, 1)')
    ->execute([$cursoOutro, 'Modulo de outro curso', 'descricao']);
$modOutro = (int)$pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 1, ?, ?, ?, ?, 1)'
)->execute([$modOutro, 'Aula de outro curso', 'youtube', 'M7lc1UVf-VE', 600]);
$aulaOutra = (int)$pdo->lastInsertId();

function cracha(string $matricula, int $cursoId, string $nome): string
{
    return Jwt::encode([
        'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => (int)$matricula,
        'matricula' => $matricula, 'cursoId' => $cursoId,
        'user' => ['id' => (int)$matricula, 'nome' => $nome, 'matricula' => $matricula,
                   'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-CADERNO'],
    ]);
}
$tokenA = cracha(MAT_A, $cursoId, 'Aluna Do Caderno');
$tokenB = cracha(MAT_B, $cursoId, 'Colega Curioso');

echo "  curso {$cursoId} — aulas " . implode(', ', $aula) . "\n";

/** A anotacao como o servidor devolve junto com a aula. */
function anotacaoDaAula(int $aulaId, string $token)
{
    [$s, $r] = chamar('GET', "/aluno/aulas/{$aulaId}", null, $token);
    if ($s !== 200) { return "ERRO {$s}"; }
    // 🪤 array_key_exists e nao ?? : o teste tem que distinguir
    // "veio null" de "a chave sumiu da resposta".
    return array_key_exists('anotacao', $r) ? $r['anotacao'] : '(chave ausente)';
}
function noBanco(PDO $pdo, int $aulaId, string $matricula)
{
    $st = $pdo->prepare('SELECT texto FROM aula_anotacoes WHERE aula_id = ? AND unidade_id = 1 AND matricula = ?');
    $st->execute([$aulaId, $matricula]);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}


// ============================================================
titulo('1. ESCREVER E LER DE VOLTA');
// ============================================================
checar('a aula abre sem anotacao nenhuma', anotacaoDaAula($aula[1], $tokenA) === null,
    var_export(anotacaoDaAula($aula[1], $tokenA), true));

[$s, $r] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao",
    ['texto' => "A ordem:\n1. higienizar as maos\n2. calcar as luvas"], $tokenA);
checar('salvar a anotacao funciona', $s === 200 && ($r['salvo'] ?? false) === true, "status {$s}");

checar('e ela volta JUNTO com a aula (a caixa ja abre cheia)',
    anotacaoDaAula($aula[1], $tokenA) === "A ordem:\n1. higienizar as maos\n2. calcar as luvas");

// Salvar por cima substitui, nao acumula.
[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => 'Versao 2'], $tokenA);
checar('salvar de novo SUBSTITUI o texto', $s === 200 && anotacaoDaAula($aula[1], $tokenA) === 'Versao 2');

$st = $pdo->prepare('SELECT COUNT(*) FROM aula_anotacoes WHERE aula_id = ? AND matricula = ?');
$st->execute([$aula[1], MAT_A]);
checar('  e continua UMA linha so no banco', (int)$st->fetchColumn() === 1);

// Acento e quebra de linha tem que voltar iguais.
$comAcento = "Biosseguranca: atencao a paramentacao.\nNao esquecer o avental!";
chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => $comAcento], $tokenA);
checar('acento e quebra de linha voltam iguais',
    anotacaoDaAula($aula[1], $tokenA) === $comAcento);


// ============================================================
titulo('2. 🔒 A ANOTACAO E PRIVADA — a conferencia que mais importa');
// ============================================================
// Se um dia a matricula passar a sair do CORPO do pedido em vez
// do cracha, um aluno leria e sobrescreveria o caderno do colega.
// Isso nao daria erro nenhum e nao apareceria em tela nenhuma.
[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao",
    ['texto' => 'O colega escreveu aqui'], $tokenB);
checar('o colega salva a anotacao DELE na mesma aula', $s === 200, "status {$s}");

checar('🔒 a aluna A continua vendo A DELA',
    anotacaoDaAula($aula[1], $tokenA) === $comAcento,
    var_export(anotacaoDaAula($aula[1], $tokenA), true));
checar('🔒 o colega B ve a DELE',
    anotacaoDaAula($aula[1], $tokenB) === 'O colega escreveu aqui');
checar('  e sao duas linhas separadas no banco',
    noBanco($pdo, $aula[1], MAT_A) !== noBanco($pdo, $aula[1], MAT_B));

// 🔒 E mandar a matricula do outro no corpo NAO pode mudar nada:
// quem manda e o cracha.
[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao",
    ['texto' => 'INVASAO', 'matricula' => MAT_A, 'unidade' => 1], $tokenB);
checar('🔒 mandar a matricula do OUTRO no corpo e ignorado', $s === 200, "status {$s}");
checar('🔒🔒 o caderno da aluna A NAO foi tocado',
    noBanco($pdo, $aula[1], MAT_A) === $comAcento,
    var_export(noBanco($pdo, $aula[1], MAT_A), true));
checar('  (quem mudou foi o do proprio B)',
    noBanco($pdo, $aula[1], MAT_B) === 'INVASAO');


// ============================================================
titulo('3. A MESMA PORTA DA AULA');
// ============================================================
// 🔒 Sem isto, a rota viraria um jeito de descobrir quais ids de
// aula existem, e de escrever em aula que o aluno nem pode abrir.
[$s] = chamar('PUT', "/aluno/aulas/{$aulaOutra}/anotacao", ['texto' => 'x'], $tokenA);
checar('🔒 aula de OUTRO curso da 404', $s === 404, "status {$s}");

[$s] = chamar('PUT', '/aluno/aulas/98765432/anotacao', ['texto' => 'x'], $tokenA);
checar('🔒 aula que nao existe da 404', $s === 404, "status {$s}");

// A aula do modulo 2 esta trancada (o modulo 1 nao foi concluido).
[$s, $r] = chamar('GET', "/aluno/aulas/{$aula[2]}", null, $tokenA);
checar('a aula do modulo 2 esta mesmo trancada', $s === 423, "status {$s}");
[$s] = chamar('PUT', "/aluno/aulas/{$aula[2]}/anotacao", ['texto' => 'x'], $tokenA);
checar('🔒 anotar em aula TRANCADA e recusado com 423', $s === 423, "status {$s}");
checar('  e nada foi gravado', noBanco($pdo, $aula[2], MAT_A) === null);

[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => 'x']);
checar('🔒 sem cracha nenhum, recusa', $s === 401, "status {$s}");


// ============================================================
titulo('4. APAGAR E APAGAR A LINHA, nao deixar linha vazia');
// ============================================================
// 🔑 Sem isto, todo aluno que limpasse a caixa deixaria uma linha
// em branco por aula no banco, pra sempre.
[$s, $r] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => ''], $tokenA);
checar('limpar a caixa e aceito', $s === 200, "status {$s}");
checar('  a resposta avisa que ficou vazia', ($r['vazia'] ?? null) === true);
checar('🔑 a LINHA sumiu do banco', noBanco($pdo, $aula[1], MAT_A) === null,
    var_export(noBanco($pdo, $aula[1], MAT_A), true));
checar('  e a aula volta a abrir sem anotacao',
    anotacaoDaAula($aula[1], $tokenA) === null);

// 🪤 So espaco tambem e vazio — senao " " deixaria a linha viva.
chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => 'volta'], $tokenA);
[$s, $r] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => "   \n  "], $tokenA);
checar('🪤 so espaco em branco tambem apaga a linha',
    ($r['vazia'] ?? null) === true && noBanco($pdo, $aula[1], MAT_A) === null);

// E apagar o do A nao pode encostar no do B.
checar('  e apagar o caderno de A nao mexeu no de B',
    noBanco($pdo, $aula[1], MAT_B) === 'INVASAO');


// ============================================================
titulo('5. O LIMITE DE TAMANHO');
// ============================================================
// O limite existe pra impedir que a caixa vire deposito de
// arquivo — nao pra atrapalhar quem escreve de verdade.
$noLimite = str_repeat('a', 20000);
[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => $noLimite], $tokenA);
checar('20.000 caracteres cabem', $s === 200, "status {$s}");
checar('  e voltam inteiros', mb_strlen((string)anotacaoDaAula($aula[1], $tokenA)) === 20000);

[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao",
    ['texto' => str_repeat('a', 20001)], $tokenA);
checar('🔒 20.001 e recusado com 413', $s === 413, "status {$s}");
checar('  e o que ja estava salvo NAO foi perdido',
    mb_strlen((string)noBanco($pdo, $aula[1], MAT_A)) === 20000);

// 🪤 O corte e por CARACTERE, nao por byte: em UTF-8 um "ç" ocupa
// 2 bytes, e contar bytes recusaria um texto que cabe.
$comCedilha = str_repeat('ç', 15000);   // 15.000 letras, 30.000 bytes
[$s] = chamar('PUT', "/aluno/aulas/{$aula[1]}/anotacao", ['texto' => $comCedilha], $tokenA);
checar('🪤 15.000 cedilhas (30.000 bytes) cabem — o limite e por LETRA',
    $s === 200, "status {$s}");
checar('  e voltam com as 15.000 letras inteiras',
    mb_strlen((string)anotacaoDaAula($aula[1], $tokenA)) === 15000);


// ============================================================
titulo('6. UMA ANOTACAO POR AULA');
// ============================================================
// Concluir o modulo 1 pra destravar o 2 e provar que os cadernos
// nao se misturam entre aulas.
$pdo->prepare(
    'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
     VALUES (?, 1, ?, 1, 600, 600) ON DUPLICATE KEY UPDATE concluida = 1'
)->execute([$aula[1], MAT_A]);

[$s] = chamar('GET', "/aluno/aulas/{$aula[2]}", null, $tokenA);
checar('com o modulo 1 concluido, a aula 2 abre', $s === 200, "status {$s}");

chamar('PUT', "/aluno/aulas/{$aula[2]}/anotacao", ['texto' => 'Caderno da aula 2'], $tokenA);
checar('a anotacao da aula 2 e outra',
    anotacaoDaAula($aula[2], $tokenA) === 'Caderno da aula 2');
checar('  e a da aula 1 continua a dela',
    mb_strlen((string)anotacaoDaAula($aula[1], $tokenA)) === 15000);


// ============================================================
titulo('Limpeza');
// ============================================================
// ⚠️ Apagar a aula tem que levar a anotacao junto (CASCADE) —
// senao sobraria caderno pendurado em aula que nao existe.
$pdo->prepare('DELETE FROM cursos WHERE id IN (?, ?)')->execute([$cursoId, $cursoOutro]);
$st = $pdo->prepare('SELECT COUNT(*) FROM aula_anotacoes WHERE aula_id IN (?, ?)');
$st->execute([$aula[1], $aula[2]]);
checar('apagar o curso levou as anotacoes junto (CASCADE)', (int)$st->fetchColumn() === 0);

echo "\n" . str_repeat('=', 62) . "\n";
echo "RESULTADO: {$ok} conferencias passaram, " . count($falhas) . " falharam\n";
foreach ($falhas as $f) { echo "  FALHOU  {$f}\n"; }
echo str_repeat('=', 62) . "\n";
exit(count($falhas) === 0 ? 0 : 1);
