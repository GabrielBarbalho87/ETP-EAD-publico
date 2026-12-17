<?php
// ============================================================
// testar-turma-e-prazo-automatico.php
//
// Confere, contra a API RODANDO, as tres mudancas de 01/09/2026b:
//
//  1) O PRAZO NASCE SOZINHO. O aluno entra no EAD e ja sai com a
//     data de entrada marcada — ninguem digita nada.
//     🔥 E a data e escrita UMA VEZ SO. Se o login reescrevesse,
//     toda entrada do aluno apagaria a correcao da secretaria, e
//     o cadeado do curso mudaria sozinho semanas depois, sem
//     ninguem ter mexido em nada. E o tipo de bug que so aparece
//     em producao e que ninguem consegue reproduzir.
//
//  2) A TURMA VEM DO SPONTE na entrada do aluno.
//
//  3) A ESCOLA LIBERA UM MODULO PARA A TURMA INTEIRA, e a
//     liberacao 🔥 CONTINUA VALENDO PARA QUEM ENTRAR DEPOIS —
//     e isso que faz ela ser uma regra e nao um mutirao.
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: nada aqui da tela
// vermelha quando quebra. Da aluno trancado esperando um modulo
// que a coordenacao ja liberou, ou turma inteira aberta por
// engano. Por isso ele confere o que o SERVIDOR responde e o que
// ficou GRAVADO, nunca a tela.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-turma-e-prazo-automatico.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-TURMA) e leva tudo embora no
// fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';
// 🔑 E daqui que sai o aluno_registrar_entrada. A propriedade mais
// importante desta entrega (o login NAO pode apagar a data) so da
// pra testar chamando a funcao de verdade, como o login chama.
require $RAIZ . '/backend/routes/auth.php';

const API   = 'http://localhost:8000/api';
const MAT_A = '9991';   // a aluna da turma liberada
const MAT_B = '9992';   // aluno da MESMA turma, que so entra depois
const MAT_C = '9993';   // aluno de OUTRA turma (nao pode pegar carona)
const MAT_D = '9994';   // aluno SEM turma nenhuma

const TURMA_X = 991154;  // a turma liberada
const TURMA_Y = 991155;  // a outra turma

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

// 🕒 O MESMO RELOGIO DO SISTEMA, de proposito.
//
// Este teste pegou um bug de verdade em 01/09/2026b: o PHP do
// XAMPP vem em Europe/Berlin e o MySQL no horario da maquina, e
// os dois discordavam do dia inteiro toda noite. Se aqui a gente
// perguntasse o dia ao servidor (`new DateTimeImmutable('today')`)
// em vez de a Trilha::hoje(), o teste passaria a concordar com o
// erro em vez de pega-lo.
function hoje(): string   { return Trilha::hoje(); }
function diasAtras(int $n): string
{
    return (new DateTimeImmutable(hoje()))->modify("-{$n} days")->format('Y-m-d');
}

echo str_repeat('=', 62) . "\n";
echo "TESTE — A TURMA E O PRAZO QUE NASCE SOZINHO (01/09/2026b)\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin (a chave reserva)', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-TURMA'");
foreach ([MAT_A, MAT_B, MAT_C, MAT_D] as $m) {
    $pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([$m]);
}

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999993, 'ZZ-TESTE-TURMA']);
$cursoId = (int)$pdo->lastInsertId();

// 3 modulos, 1 aula cada. Sem exercicio: o unico cadeado em jogo
// e o do modulo, que e o que este teste mede.
$mods = [];
for ($i = 1; $i <= 3; $i++) {
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, ?, ?, ?, 1)')
        ->execute([$cursoId, $i, $i, "Modulo {$i}"]);
    $mods[$i] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, 1, ?, ?, ?, ?, 1)'
    )->execute([$mods[$i], "Aula do modulo {$i}", 'youtube', 'M7lc1UVf-VE', 600]);
    // 📌 09/09/2026b — os ids das aulas passaram a fazer falta: o
    // modulo so abre com o prazo cumprido E o anterior concluido,
    // entao o teste precisa conseguir concluir um modulo.
    $aulasT[$i] = (int)$pdo->lastInsertId();
}

function crachaDe(string $matricula, int $cursoId): string
{
    return Jwt::encode([
        'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => (int)$matricula,
        'matricula' => $matricula, 'cursoId' => $cursoId,
        'user' => ['id' => (int)$matricula, 'nome' => 'Aluno ' . $matricula,
                   'matricula' => $matricula, 'role' => 'aluno',
                   'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-TURMA'],
    ]);
}

$tokenA = crachaDe(MAT_A, $cursoId);
$tokenB = crachaDe(MAT_B, $cursoId);
$tokenC = crachaDe(MAT_C, $cursoId);
$tokenD = crachaDe(MAT_D, $cursoId);

echo "  curso {$cursoId} — modulos " . implode(', ', $mods) . "\n";

/** Os modulos da trilha, por posicao (1..3). */
function trilha(string $token): array
{
    [, $r] = chamar('GET', '/aluno/curso', null, $token);
    $porPosicao = []; $i = 0;
    foreach ($r['modulos'] ?? [] as $m) { $porPosicao[++$i] = $m; }
    return $porPosicao;
}

/** A linha do aluno como ficou gravada. */
function linhaDoAluno(PDO $pdo, string $matricula): ?array
{
    $st = $pdo->prepare('SELECT * FROM alunos WHERE unidade_id = 1 AND matricula = ?');
    $st->execute([$matricula]);
    return $st->fetch() ?: null;
}


// ============================================================
titulo('1. 🔥 O PRAZO NASCE SOZINHO NO PRIMEIRO ACESSO');
// ============================================================
// A mudanca que a direcao pediu: "assim que o aluno entrasse no
// EAD ele ja entrasse com 180 dias".
checar('antes de entrar, o aluno nem existe na tabela',
    linhaDoAluno($pdo, MAT_A) === null);

aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');

$a = linhaDoAluno($pdo, MAT_A);
checar('depois de entrar, a linha existe', $a !== null);
checar('  e a data de entrada foi marcada com HOJE',
    ($a['data_entrada'] ?? null) === hoje(),
    'gravou: ' . var_export($a['data_entrada'] ?? null, true));
checar('  o nome veio junto',       ($a['nome'] ?? '') === 'Aluna Da Turma');
checar('  a TURMA veio junto',      (int)($a['turma_id'] ?? 0) === TURMA_X);
checar('  o nome da turma tambem',  ($a['turma_nome'] ?? '') === 'ZZ Turma 2026.1');
checar('  o curso do EAD tambem',   (int)($a['curso_id'] ?? 0) === $cursoId);

// 🔑 `prazo_por` vazio e o que faz a tela dizer "marcada no 1o
// acesso" em vez de "digitada por Fulano". Se algum dia alguem
// preencher isto aqui, a secretaria passa a confiar numa data
// que ninguem conferiu.
checar('  e ninguem consta como autor da data (ela nasceu sozinha)',
    array_key_exists('prazo_por', $a) && $a['prazo_por'] === null);

// A trilha ja responde por tempo, sem a secretaria ter feito nada.
$t = trilha($tokenA);
checar('o Modulo 1 abre na hora (a data de entrada e hoje)',
    ($t[1]['liberado'] ?? null) === true);
checar('o Modulo 2 ja aparece FECHADO, por tempo',
    ($t[2]['liberado'] ?? null) === false);
checar('  e o motivo fala de DATA, nao de concluir',
    str_contains((string)($t[2]['motivo'] ?? ''), 'abre em'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));


// ============================================================
titulo('2. 🔥 O LOGIN NAO REESCREVE A DATA (o bug silencioso)');
// ============================================================
// A secretaria corrige a data porque a turma comecou em marco.
// Se a proxima entrada do aluno apagasse essa correcao, o cadeado
// voltaria sozinho semanas depois e ninguem ligaria uma coisa na
// outra.
$pdo->prepare('UPDATE alunos SET data_entrada = ?, prazo_por = NULL WHERE unidade_id = 1 AND matricula = ?')
    ->execute([diasAtras(200), MAT_A]);

aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');

$a = linhaDoAluno($pdo, MAT_A);
checar('a data corrigida pela escola SOBREVIVEU ao novo acesso',
    ($a['data_entrada'] ?? null) === diasAtras(200),
    'ficou: ' . var_export($a['data_entrada'] ?? null, true));

// E a consequencia visivel: com 200 dias, o modulo 2 ja abriu.
//
// 📌 09/09/2026b — o Modulo 1 precisa estar CONCLUIDO pra isso.
// O prazo virou o piso, nao o suficiente: sem esta linha o teste
// mediria a regra errada e o "200 dias" nao provaria nada.
$pdo->prepare(
    'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
     VALUES (?, 1, ?, 1, 600, 600)
     ON DUPLICATE KEY UPDATE concluida = 1'
)->execute([$aulasT[1], MAT_A]);

$t = trilha($tokenA);
checar('  e com 200 dias, e o 1o concluido, o Modulo 2 abriu (a correcao teve efeito)',
    ($t[2]['liberado'] ?? null) === true);
checar('  o Modulo 3 continua fechado (360 dias ainda nao)',
    ($t[3]['liberado'] ?? null) === false);

// ⚠️ 09/09/2026 — `dias_por_modulo` DEIXOU DE MANDAR NO CADEADO
// (o prazo virou do modulo: ver testar-prazo-por-modulo.php). Esta
// conferencia continua aqui de proposito: e o valor guardado nessa
// coluna que devolve o comportamento antigo se aquela entrega
// precisar voltar atras, e o login do aluno nao pode apaga-lo.
$pdo->prepare('UPDATE alunos SET dias_por_modulo = 30 WHERE unidade_id = 1 AND matricula = ?')
    ->execute([MAT_A]);
aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');
$a = linhaDoAluno($pdo, MAT_A);
checar('o intervalo antigo guardado no aluno sobrevive ao login (e o voltar-atras)',
    (int)($a['dias_por_modulo'] ?? 0) === 30);
$pdo->prepare('UPDATE alunos SET dias_por_modulo = NULL, data_entrada = ? WHERE unidade_id = 1 AND matricula = ?')
    ->execute([hoje(), MAT_A]);


// ============================================================
titulo('3. 🔥 TIRAR O PRAZO CONTINUA VALENDO DEPOIS DE UM LOGIN');
// ============================================================
// Este e o par do anterior, e o mais facil de quebrar sem
// perceber: se o login repusesse a data, "tirar o prazo" viraria
// um botao que desfaz sozinho no dia seguinte.
[$s] = chamar('DELETE', '/alunos/prazo', ['matricula' => MAT_A], $tokenAdmin, $cab);
checar('a secretaria tira o prazo pela API', $s === 200, "status {$s}");

$a = linhaDoAluno($pdo, MAT_A);
checar('  a data ficou vazia', array_key_exists('data_entrada', $a) && $a['data_entrada'] === null);

aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');
$a = linhaDoAluno($pdo, MAT_A);
checar('🔥 depois de um novo acesso, ela CONTINUA vazia',
    array_key_exists('data_entrada', $a) && $a['data_entrada'] === null,
    'voltou: ' . var_export($a['data_entrada'] ?? null, true));

// 📌 09/09/2026b — olha o Modulo 3, nao o 2. O 1o esta concluido
// desde a secao 2, entao sem prazo o 2o ABRE — que e justamente a
// regra antiga funcionando. Quem segura o 3o e a conclusao do 2o.
$t = trilha($tokenA);
checar('  o Modulo 2 abre so pela conclusao do 1o (a regra antiga)',
    ($t[2]['liberado'] ?? null) === true);
checar('  e o aluno voltou a regra antiga (motivo fala de CONCLUIR)',
    str_contains((string)($t[3]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[3]['motivo'] ?? '(vazio)'));
// 🪤 A CHAVE, nao o `??`: sem prazo nao pode sobrar data nenhuma
// no cadeado. O `??` trataria null como "nao veio" e passaria ate
// se o campo sumisse da resposta.
checar('  e nao sobrou data de abertura nenhuma',
    array_key_exists('abre_em', $t[3]) && $t[3]['abre_em'] === null);

// Devolve o prazo pro resto do teste.
$pdo->prepare('UPDATE alunos SET data_entrada = ? WHERE unidade_id = 1 AND matricula = ?')
    ->execute([hoje(), MAT_A]);


// ============================================================
titulo('4. A TURMA ACOMPANHA O SPONTE (mas o vazio nao apaga)');
// ============================================================
aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_Y, 'ZZ Turma 2026.2');
$a = linhaDoAluno($pdo, MAT_A);
checar('aluno que mudou de turma no Sponte muda aqui tambem',
    (int)($a['turma_id'] ?? 0) === TURMA_Y);
checar('  e o nome da turma acompanha',
    ($a['turma_nome'] ?? '') === 'ZZ Turma 2026.2');

// 🪤 O Sponte oscila. Uma resposta sem turma NAO pode apagar a
// turma certa que ja estava aqui — senao o aluno sairia da turma
// (e das liberacoes dela) por causa de um soluco de rede.
aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, null, null);
$a = linhaDoAluno($pdo, MAT_A);
checar('🪤 resposta SEM turma nao apaga a turma que ja estava gravada',
    (int)($a['turma_id'] ?? 0) === TURMA_Y);

// Volta pra turma X, que e a que vai ser liberada.
aluno_registrar_entrada(1, MAT_A, 'Aluna Da Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');
$a = linhaDoAluno($pdo, MAT_A);
checar('  e volta pra turma X quando o Sponte manda',
    (int)($a['turma_id'] ?? 0) === TURMA_X);

// Os outros alunos do cenario.
aluno_registrar_entrada(1, MAT_C, 'Aluno Outra Turma', 'ZZ-TESTE-TURMA', $cursoId, TURMA_Y, 'ZZ Turma 2026.2');
aluno_registrar_entrada(1, MAT_D, 'Aluno Sem Turma',   'ZZ-TESTE-TURMA', $cursoId, null,    null);
$d = linhaDoAluno($pdo, MAT_D);
checar('aluno sem turma no Sponte entra do mesmo jeito',
    $d !== null && array_key_exists('turma_id', $d) && $d['turma_id'] === null);
checar('  e ele tambem ganha a data de entrada de hoje',
    ($d['data_entrada'] ?? null) === hoje());


// ============================================================
titulo('5. GET /turmas — a lista de onde a secretaria escolhe');
// ============================================================
[$s, $r] = chamar('GET', '/turmas', null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");

$porId = [];
foreach ($r['turmas'] ?? [] as $t2) { $porId[(int)$t2['turma_id']] = $t2; }
checar('a turma X aparece',           isset($porId[TURMA_X]));
checar('  com o nome que veio do Sponte',
    ($porId[TURMA_X]['turma_nome'] ?? '') === 'ZZ Turma 2026.1');
checar('  e com 1 aluno (so a MAT_A esta nela)',
    (int)($porId[TURMA_X]['alunos'] ?? 0) === 1,
    'contou: ' . ($porId[TURMA_X]['alunos'] ?? '?'));
checar('a turma Y tambem aparece',    isset($porId[TURMA_Y]));
// O aluno sem turma nao pode virar uma "turma vazia" na lista.
checar('aluno sem turma NAO vira uma turma na lista',
    !isset($porId[0]));

[$s] = chamar('GET', '/turmas');
checar('🔒 sem cracha de admin, a rota recusa', $s === 401, "status {$s}");


// ============================================================
titulo('6. 🔥 LIBERAR A TURMA ABRE O MODULO — e ganha do prazo');
// ============================================================
$t = trilha($tokenA);
checar('antes de liberar, o Modulo 2 esta fechado por tempo',
    ($t[2]['liberado'] ?? null) === false);

[$s, $r] = chamar('POST', '/modulos/' . $mods[2] . '/liberar-turma',
    ['turma_id' => TURMA_X, 'motivo' => 'turma adiantada'], $tokenAdmin, $cab);
checar('a liberacao da turma e aceita', $s === 200, "status {$s} — " . ($r['message'] ?? ''));
checar('  e a resposta diz quantos alunos pegou',
    (int)($r['alunos'] ?? 0) === 1);

$t = trilha($tokenA);
checar('🔥 o Modulo 2 ABRIU para a aluna da turma',
    ($t[2]['liberado'] ?? null) === true);
checar('  e sem motivo de cadeado nenhum',
    array_key_exists('motivo', $t[2]) && $t[2]['motivo'] === null);
checar('o Modulo 3 continua fechado (so o 2 foi liberado)',
    ($t[3]['liberado'] ?? null) === false);

// A carona indevida: o aluno da OUTRA turma nao pode abrir.
$t = trilha($tokenC);
checar('🔒 aluno de OUTRA turma NAO pega carona',
    ($t[2]['liberado'] ?? null) === false);
// E o sem turma tambem nao.
$t = trilha($tokenD);
checar('🔒 aluno SEM turma tambem nao pega carona',
    ($t[2]['liberado'] ?? null) === false);


// ============================================================
titulo('7. 🔥 A LIBERACAO VALE PARA QUEM ENTRAR DEPOIS');
// ============================================================
// Esta e a decisao dela, e a razao de a tabela guardar a TURMA e
// nao a lista de matriculas de hoje. Se este teste falhar, a
// secretaria teria que voltar na tela a cada aluno novo — e nao
// teria como saber que precisa.
checar('o aluno B ainda nem existe', linhaDoAluno($pdo, MAT_B) === null);

aluno_registrar_entrada(1, MAT_B, 'Aluno Que Chegou Depois', 'ZZ-TESTE-TURMA', $cursoId, TURMA_X, 'ZZ Turma 2026.1');

$t = trilha($tokenB);
checar('🔥 ele entrou HOJE e ja encontrou o Modulo 2 ABERTO',
    ($t[2]['liberado'] ?? null) === true);
checar('  mesmo tendo data de entrada de hoje (o prazo diria "fechado")',
    (linhaDoAluno($pdo, MAT_B)['data_entrada'] ?? null) === hoje());

[$s, $r] = chamar('GET', '/turmas', null, $tokenAdmin, $cab);
$porId = [];
foreach ($r['turmas'] ?? [] as $t2) { $porId[(int)$t2['turma_id']] = $t2; }
checar('  e a turma agora conta 2 alunos',
    (int)($porId[TURMA_X]['alunos'] ?? 0) === 2);


// ============================================================
titulo('8. A LISTA DE LIBERACOES DO MODULO');
// ============================================================
[$s, $r] = chamar('GET', '/modulos/' . $mods[2] . '/liberacoes', null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");
checar('a turma liberada aparece na lista',
    count($r['turmas'] ?? []) === 1);
checar('  com o nome da turma',
    ($r['turmas'][0]['turma_nome'] ?? '') === 'ZZ Turma 2026.1');
checar('  com o motivo anotado',
    ($r['turmas'][0]['motivo'] ?? '') === 'turma adiantada');
checar('  e com a contagem de alunos DE HOJE (2, nao 1 de quando liberou)',
    (int)($r['turmas'][0]['alunos'] ?? 0) === 2,
    'contou: ' . ($r['turmas'][0]['alunos'] ?? '?'));
checar('nenhum aluno solto foi liberado ainda',
    count($r['liberacoes'] ?? []) === 0);


// ============================================================
titulo('9. AS RECUSAS DA ROTA (o dedo escorregado)');
// ============================================================
// 🔑 Turma inexistente TEM que dar erro. Sem esta conferencia, um
// numero digitado a toa viraria uma liberacao pendurada no banco
// pra sempre, sem dono e sem efeito — e a tela mostraria "turma
// liberada" como se fosse verdade.
[$s] = chamar('POST', '/modulos/' . $mods[2] . '/liberar-turma',
    ['turma_id' => 987654, 'motivo' => 'chute'], $tokenAdmin, $cab);
checar('🔒 turma que nao existe nesta unidade e recusada', $s === 404, "status {$s}");

[$s] = chamar('POST', '/modulos/' . $mods[2] . '/liberar-turma', ['motivo' => 'sem turma'], $tokenAdmin, $cab);
checar('🔒 sem turma_id, recusa', $s === 400, "status {$s}");

[$s] = chamar('POST', '/modulos/' . $mods[2] . '/liberar-turma', ['turma_id' => TURMA_X]);
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");

// Liberar de novo nao pode virar erro na cara de quem esta
// resolvendo um problema — so atualiza o motivo.
[$s, $r] = chamar('POST', '/modulos/' . $mods[2] . '/liberar-turma',
    ['turma_id' => TURMA_X, 'motivo' => 'motivo novo'], $tokenAdmin, $cab);
checar('liberar a MESMA turma de novo nao da erro', $s === 200, "status {$s}");
[$s, $r] = chamar('GET', '/modulos/' . $mods[2] . '/liberacoes', null, $tokenAdmin, $cab);
checar('  e nao duplicou a linha', count($r['turmas'] ?? []) === 1);
checar('  so trocou o motivo', ($r['turmas'][0]['motivo'] ?? '') === 'motivo novo');


// ============================================================
titulo('10. GET /alunos/{mat}/modulos — a janela de liberar');
// ============================================================
[$s, $r] = chamar('GET', '/alunos/' . MAT_A . '/modulos', null, $tokenAdmin, $cab);
checar('a rota responde', $s === 200, "status {$s}");
checar('o cabecalho traz o nome do aluno',
    ($r['aluno']['nome'] ?? '') === 'Aluna Da Turma');
checar('  e a turma dele',   ($r['aluno']['turma'] ?? '') === 'ZZ Turma 2026.1');
checar('vieram os 3 modulos', count($r['modulos'] ?? []) === 3);

$porPos = [];
foreach ($r['modulos'] ?? [] as $m) { $porPos[(int)$m['posicao']] = $m; }
checar('o Modulo 1 esta ABERTO por data',      ($porPos[1]['estado'] ?? '') === 'aberto');
checar('o Modulo 2 esta LIBERADO',             ($porPos[2]['estado'] ?? '') === 'liberado');
checar('  e a tela sabe que foi pela TURMA',   ($porPos[2]['liberado_turma'] ?? null) === true);
checar('  e que NAO foi no nome dele',         ($porPos[2]['liberado_aluno'] ?? null) === false);
checar('o Modulo 3 esta FECHADO por tempo',    ($porPos[3]['estado'] ?? '') === 'fechado');
checar('  e traz a data em que ele abre',
    !empty($porPos[3]['abre_em']));

[$s] = chamar('GET', '/alunos/' . MAT_A . '/modulos');
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");

[$s] = chamar('GET', '/alunos/8888888/modulos', null, $tokenAdmin, $cab);
checar('🔒 aluno que nao existe da 404', $s === 404, "status {$s}");


// ============================================================
titulo('11. 🪤 TIRAR A LIBERACAO DA TURMA NAO DESFAZ A DO ALUNO');
// ============================================================
// São dois caminhos independentes de proposito. Se retirar a
// liberacao da turma apagasse a individual, o caso particular que
// alguem resolveu a mao sumiria junto, sem aviso — e voltaria
// como "o sistema trancou o aluno de novo".
[$s] = chamar('POST', '/modulos/' . $mods[3] . '/liberar',
    ['matricula' => MAT_A, 'motivo' => 'caso particular'], $tokenAdmin, $cab);
checar('a aluna A e liberada no NOME dela, no Modulo 3', $s === 200, "status {$s}");

[$s] = chamar('POST', '/modulos/' . $mods[3] . '/liberar-turma',
    ['turma_id' => TURMA_X, 'motivo' => 'turma tambem'], $tokenAdmin, $cab);
checar('e a turma dela tambem e liberada no Modulo 3', $s === 200, "status {$s}");

$t = trilha($tokenA);
checar('  o Modulo 3 abriu', ($t[3]['liberado'] ?? null) === true);

[$s] = chamar('DELETE', '/modulos/' . $mods[3] . '/liberar-turma',
    ['turma_id' => TURMA_X], $tokenAdmin, $cab);
checar('a liberacao da TURMA e retirada', $s === 200, "status {$s}");

$t = trilha($tokenA);
checar('🪤 a aluna A CONTINUA com o Modulo 3 aberto (a dela nao foi tocada)',
    ($t[3]['liberado'] ?? null) === true);

$t = trilha($tokenB);
checar('  mas o aluno B (so pela turma) foi fechado de volta',
    ($t[3]['liberado'] ?? null) === false);


// ============================================================
titulo('12. RETIRAR A LIBERACAO DA TURMA FECHA DE VOLTA');
// ============================================================
[$s] = chamar('DELETE', '/modulos/' . $mods[2] . '/liberar-turma',
    ['turma_id' => TURMA_X], $tokenAdmin, $cab);
checar('a liberacao do Modulo 2 e retirada', $s === 200, "status {$s}");

$t = trilha($tokenB);
checar('o aluno B voltou a ver o Modulo 2 fechado',
    ($t[2]['liberado'] ?? null) === false);
checar('  e o motivo voltou a falar de data',
    str_contains((string)($t[2]['motivo'] ?? ''), 'abre em'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));

[$s, $r] = chamar('GET', '/modulos/' . $mods[2] . '/liberacoes', null, $tokenAdmin, $cab);
checar('  e a lista de turmas liberadas ficou vazia',
    count($r['turmas'] ?? []) === 0);


// ============================================================
titulo('13. A LISTA DE ALUNOS mostra turma e procedencia da data');
// ============================================================
// 🔑 O aluno B e o certo pra medir "data automatica": ele nasceu
// de um login e a secretaria nunca encostou nele. A aluna A ja
// teve o prazo tirado e reposto no teste 3, entao ela TEM autor —
// e e assim que a tela tem que mostra-la.
[$s, $r] = chamar('GET', '/alunos?busca=' . MAT_B, null, $tokenAdmin, $cab);
checar('a busca por matricula acha', $s === 200 && count($r['alunos'] ?? []) === 1, "status {$s}");
$linha = $r['alunos'][0] ?? [];
checar('  a turma vem na lista',  ($linha['turma'] ?? '') === 'ZZ Turma 2026.1');
checar('  e a data consta como automatica (ninguem digitou)',
    ($linha['data_automatica'] ?? null) === true);

// O outro lado da mesma moeda: quem a secretaria tocou NAO pode
// aparecer como automatico, senao ela confiaria numa data
// conferida por ninguem.
[$s, $r] = chamar('GET', '/alunos?busca=' . MAT_A, null, $tokenAdmin, $cab);
$linhaA = $r['alunos'][0] ?? [];
checar('e a aluna em que a secretaria mexeu NAO consta como automatica',
    ($linhaA['data_automatica'] ?? null) === false);

// A busca pela TURMA: e assim que a secretaria acha a turma toda.
[$s, $r] = chamar('GET', '/alunos?busca=' . urlencode('ZZ Turma 2026.1'), null, $tokenAdmin, $cab);
checar('a busca pelo nome da TURMA acha os 2 alunos dela',
    count($r['alunos'] ?? []) === 2,
    'achou: ' . count($r['alunos'] ?? []));

// Depois que a secretaria digita, a data deixa de ser automatica.
[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MAT_B, 'data_entrada' => diasAtras(10)], $tokenAdmin, $cab);
checar('a secretaria salva uma data na mao', $s === 200, "status {$s}");
[$s, $r] = chamar('GET', '/alunos?busca=' . MAT_B, null, $tokenAdmin, $cab);
$linha = $r['alunos'][0] ?? [];
checar('  agora a data NAO e mais automatica',
    ($linha['data_automatica'] ?? null) === false);


// ============================================================
titulo('Limpeza');
// ============================================================
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
foreach ([MAT_A, MAT_B, MAT_C, MAT_D] as $m) {
    $pdo->prepare('DELETE FROM alunos WHERE unidade_id = 1 AND matricula = ?')->execute([$m]);
}
// O CASCADE do modulo leva as liberacoes junto; conferir e barato
// e pega um dia em que alguem mexer nas chaves estrangeiras.
$st = $pdo->prepare('SELECT COUNT(*) FROM turma_liberacoes WHERE modulo_id IN (?, ?, ?)');
$st->execute([$mods[1], $mods[2], $mods[3]]);
checar('apagar o curso levou as liberacoes de turma junto',
    (int)$st->fetchColumn() === 0);

echo "\n" . str_repeat('=', 62) . "\n";
echo "RESULTADO: {$ok} conferencias passaram, " . count($falhas) . " falharam\n";
foreach ($falhas as $f) { echo "  FALHOU  {$f}\n"; }
echo str_repeat('=', 62) . "\n";
exit(count($falhas) === 0 ? 0 : 1);
