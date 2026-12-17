<?php
// ============================================================
// testar-prazo-por-tempo.php
//
// Confere, contra a API RODANDO, a 5a ENTREGA da direcao:
// O MODULO ABRE POR TEMPO.
//
// 📌 09/09/2026 — ESTE ARQUIVO CONTINUA VALENDO INTEIRO, e isso e
// a prova de uma coisa: o prazo virou do MODULO, mas o modulo que
// ninguem preencheu se comporta EXATAMENTE como antes. E por isso
// que o dia da migracao passa sem nada mudar pra ninguem.
// A regra nova tem bateria propria: testar-prazo-por-modulo.php
//
// 📌 09/09/2026b — A REGRA MUDOU DE NOVO, e este arquivo mudou
// junto: o modulo passou a exigir o prazo E o anterior concluido.
// De 01/09 ate 09/09 valia "so o tempo manda".
//
// A REGRA, em portugues:
//   • aluno COM data de entrada: o 1o modulo abre na data de
//     entrada, e cada modulo abre no prazo cadastrado NELE.
//     Modulo sem prazo cadastrado cai no padrao da escola: o 2o
//     180 dias depois da entrada, o 3o aos 360... e
//     🔥 PRECISA DAS DUAS COISAS — o prazo cumprido E o modulo
//     anterior concluido. Nenhuma das duas sozinha abre nada;
//   • a liberacao na mao da secretaria ganha de tudo, inclusive
//     do prazo (e a valvula de escape dos dois lados: de quem
//     terminou rapido e de quem entrou no meio do curso);
//   • 🔥 aluno SEM data continua funcionando EXATAMENTE como
//     hoje (o modulo abre concluindo o anterior). E isto que
//     impede o deploy de trancar a escola inteira no primeiro
//     minuto, porque no dia D ninguem tem data.
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: cadeado por data errado
// nao da tela vermelha — da ALUNO TRANCADO esperando um modulo
// que ja devia ter aberto, ou curso inteiro aberto de uma vez.
// Por isso ele confere o que o SERVIDOR responde, nao a tela.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-prazo-por-tempo.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-PRAZO) e leva tudo embora no
// fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';
// 🔑 Carregado so pelas FUNCOES: e daqui que sai o
// aluno_registrar_entrada, e a propriedade mais importante dele
// (o login do aluno NAO pode apagar o prazo que a escola digitou)
// so da pra testar chamando a funcao de verdade.
require $RAIZ . '/backend/routes/auth.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9990';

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

/** "ha N dias" no formato que o banco guarda. */
// 🕒 01/09/2026b — AS DATAS DAQUI SAEM DA Trilha::hoje(), NAO DO
// SERVIDOR.
//
// Antes era `new DateTimeImmutable('today')`, que pergunta o fuso
// ao php.ini. No XAMPP daqui vem Europe/Berlin, 5 horas a frente:
// depois das 19h de Pernambuco este arquivo montava as datas de
// AMANHA e cobrava do sistema o cadeado de hoje. Cinco conferencias
// caiam de uma vez, e nenhuma delas era bug do sistema.
//
// 🔑 A licao vale muito alem do teste: era o mesmo relogio trocado
// que fazia o modulo abrir UM DIA ANTES em producao, toda noite.
function diasAtras(int $n): string
{
    return (new DateTimeImmutable(Trilha::hoje()))->modify("-{$n} days")->format('Y-m-d');
}

function diasAFrente(int $n): string
{
    return (new DateTimeImmutable(Trilha::hoje()))->modify("+{$n} days")->format('Y-m-d');
}

echo "TESTE — O MODULO ABRE POR TEMPO (o prazo do aluno)\n";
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

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-PRAZO'");
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999994, 'ZZ-TESTE-PRAZO']);
$cursoId = (int)$pdo->lastInsertId();

// 4 modulos, 1 aula cada. Sem disciplina e SEM EXERCICIO: assim o
// unico cadeado em jogo e o do modulo, que e o que este teste mede.
$mods  = [];
$aulas = [];
for ($i = 1; $i <= 4; $i++) {
    $pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, ?, ?, ?, 1)')
        ->execute([$cursoId, $i, $i, "Modulo {$i}"]);
    $mods[$i] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, 1, ?, ?, ?, ?, 1)'
    )->execute([$mods[$i], "Aula do modulo {$i}", 'youtube', 'M7lc1UVf-VE', 600]);
    $aulas[$i] = (int)$pdo->lastInsertId();
}

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9990, 'matricula' => MATRICULA,
    'cursoId' => $cursoId,
    'user' => ['id' => 9990, 'nome' => 'Aluna Do Prazo', 'matricula' => MATRICULA,
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-PRAZO'],
]);

echo "  curso {$cursoId} — modulos " . implode(', ', $mods) . "\n";

// ---- Ferramentas do teste --------------------------------------

/** Os modulos da trilha, por posicao (1..4). */
function trilha(string $token): array
{
    [$s, $r] = chamar('GET', '/aluno/curso', null, $token);
    $porPosicao = [];
    $i = 0;
    foreach ($r['modulos'] ?? [] as $m) { $porPosicao[++$i] = $m; }
    return $porPosicao;
}

/** Quais posicoes estao abertas, como "1,2" — facil de ler na falha. */
function abertos(array $t): string
{
    $l = [];
    foreach ($t as $pos => $m) { if (!empty($m['liberado'])) { $l[] = $pos; } }
    return $l ? implode(',', $l) : '(nenhum)';
}

/** Marca a aula como assistida, sem passar pelo player. */
function assistir(PDO $pdo, int $aulaId): void
{
    $pdo->prepare(
        'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
         VALUES (?, 1, ?, 1, 600, 600)
         ON DUPLICATE KEY UPDATE concluida = 1'
    )->execute([$aulaId, MATRICULA]);
}

/** Grava o prazo direto no banco (o caminho da tela e testado a parte).
 *
 * 🔑 `$dias` grava a coluna VELHA `dias_por_modulo`, a do prazo por
 * aluno. Desde 09/09/2026 ela NAO manda em nada — e continua sendo
 * escrita aqui de proposito, pra secao 4 provar que nao manda.
 *
 * O `curso_id` entra pra regua da secretaria sair dos modulos DESTE
 * curso, que e como ela funciona desde 09/09/2026.
 */
function porPrazo(PDO $pdo, ?string $dataEntrada, ?int $dias = null): void
{
    global $cursoId;

    $pdo->prepare(
        'INSERT INTO alunos (unidade_id, matricula, data_entrada, dias_por_modulo, curso_id)
              VALUES (1, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE data_entrada = VALUES(data_entrada),
                                 dias_por_modulo = VALUES(dias_por_modulo),
                                 curso_id = VALUES(curso_id)'
    )->execute([MATRICULA, $dataEntrada, $dias, $cursoId]);
}


// ------------------------------------------------------------
titulo('1. 🔥 SEM data cadastrada: NADA muda (a regra de sempre)');
// ------------------------------------------------------------
// Este e o teste mais importante do arquivo. Se ele falhar, o
// deploy tranca a escola inteira no primeiro minuto.
$t = trilha($tokenAluno);
checar('o Modulo 1 esta aberto',           ($t[1]['liberado'] ?? null) === true);
checar('o Modulo 2 esta trancado',         ($t[2]['liberado'] ?? null) === false);
checar('  e o motivo fala de CONCLUIR, nao de data',
    str_contains((string)($t[2]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));
// 🪤 `?? 'x'` NAO serve aqui: o ?? trata null como "nao veio", e o
// teste passaria mesmo se o campo sumisse. Confere-se a CHAVE.
checar('  e nao ha data de abertura nenhuma',
    array_key_exists('abre_em', $t[2]) && $t[2]['abre_em'] === null);

assistir($pdo, $aulas[1]);
$t = trilha($tokenAluno);
checar('🔑 concluido o Modulo 1, o Modulo 2 ABRE (como sempre foi)',
    ($t[2]['liberado'] ?? null) === true);
checar('  e o Modulo 3 continua trancado', ($t[3]['liberado'] ?? null) === false);


// ------------------------------------------------------------
titulo('2. 🔥 COM data de HOJE: o PRAZO tranca quem ja concluiu');
// ------------------------------------------------------------
// O Modulo 1 continua CONCLUIDO do passo anterior. Isso NAO basta
// pra abrir o 2: o prazo dele e daqui a 180 dias. E a metade da
// regra que diz "quem terminar rapido espera".
porPrazo($pdo, diasAtras(0));

$t = trilha($tokenAluno);
checar('o Modulo 1 abre na data de entrada', ($t[1]['liberado'] ?? null) === true);
checar('🔥 o Modulo 2 TRANCA, mesmo com o 1 concluido', ($t[2]['liberado'] ?? null) === false,
    'abertos: ' . abertos($t));
checar('  e agora o motivo diz a DATA',
    str_contains((string)($t[2]['motivo'] ?? ''), 'abre em'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));
checar('  que e daqui a 180 dias',
    ($t[2]['abre_em'] ?? '') === diasAFrente(180),
    'veio ' . ($t[2]['abre_em'] ?? '?') . ', esperava ' . diasAFrente(180));
checar('  e o 3o modulo aos 360',
    ($t[3]['abre_em'] ?? '') === diasAFrente(360));

// 🔒 E o servidor recusa DE VERDADE, nao so na tela.
[$s, $r] = chamar('GET', "/aluno/aulas/{$aulas[2]}", null, $tokenAluno);
checar('🔒 o servidor recusa o video do Modulo 2 com 423', $s === 423, "status {$s}");
checar('  dizendo a data ao aluno',
    str_contains((string)($r['message'] ?? ''), 'abre em'),
    (string)($r['message'] ?? ''));


// ------------------------------------------------------------
titulo('3. O relogio andando — E O TEMPO SOZINHO NAO BASTA');
// ------------------------------------------------------------
// 📌 09/09/2026b — O "E" NO LUGAR DO "OU". O modulo so abre com as
// DUAS coisas: o prazo cumprido E o anterior concluido. O Modulo 1
// esta concluido desde a secao 1; os outros nao.
porPrazo($pdo, diasAtras(180));
$t = trilha($tokenAluno);
checar('aos 180 dias, com o 1 concluido: abertos o 1 e o 2',
    abertos($t) === '1,2', 'abertos: ' . abertos($t));

porPrazo($pdo, diasAtras(179));
$t = trilha($tokenAluno);
checar('🔒 um dia antes (179): so o 1', abertos($t) === '1', 'abertos: ' . abertos($t));

// 🔥 A CONFERENCIA QUE ESTA ENTREGA EXISTE PRA GARANTIR: o prazo do
// 3o modulo ja passou, e ele CONTINUA FECHADO porque o aluno nao
// concluiu o 2o. Ate 09/09/2026 esta linha dava '1,2,3'.
porPrazo($pdo, diasAtras(360));
$t = trilha($tokenAluno);
checar('🔥 aos 360, o 3o NAO abre: o 2o nao foi concluido',
    abertos($t) === '1,2', 'abertos: ' . abertos($t));
checar('  e o motivo dele fala de CONCLUIR, nao de data',
    str_contains((string)($t[3]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[3]['motivo'] ?? '(vazio)'));

// Concluido o 2o, ele abre — porque o prazo ja tinha passado.
assistir($pdo, $aulas[2]);
$t = trilha($tokenAluno);
checar('🔑 concluido o 2o, o 3o abre na hora (o prazo ja tinha passado)',
    abertos($t) === '1,2,3', 'abertos: ' . abertos($t));

// E o contrario tambem: concluir sem prazo cumprido nao adianta.
assistir($pdo, $aulas[3]);
porPrazo($pdo, diasAtras(360));
$t = trilha($tokenAluno);
checar('🔥 o 3o concluido NAO antecipa o 4o: falta o prazo dele',
    abertos($t) === '1,2,3', 'abertos: ' . abertos($t));
checar('  e o motivo do 4o volta a falar da DATA',
    str_contains((string)($t[4]['motivo'] ?? ''), 'abre em'),
    'motivo: ' . ($t[4]['motivo'] ?? '(vazio)'));

porPrazo($pdo, diasAtras(1000));
$t = trilha($tokenAluno);
checar('aos 1000 dias, com tudo concluido: o curso inteiro',
    abertos($t) === '1,2,3,4', 'abertos: ' . abertos($t));


// ------------------------------------------------------------
titulo('4. 🔥 O INTERVALO POR ALUNO MORREU (09/09/2026)');
// ------------------------------------------------------------
// Ate 09/09/2026 a coluna `alunos.dias_por_modulo` mandava no
// ritmo do curso inteiro daquele aluno. O prazo passou a ser do
// MODULO, e essa coluna deixou de ser lida.
//
// 🔒 ELA NAO FOI APAGADA DO BANCO, de proposito: e o valor
// guardado nela que devolve o comportamento antigo se esta
// entrega precisar voltar atras. Por isso o teste GRAVA um valor
// nela e cobra que NADA aconteca — se um dia alguem religar essa
// leitura sem querer, cai aqui.
//
// (A regra nova, o prazo de cada modulo, tem bateria propria:
//  testar-prazo-por-modulo.php)
porPrazo($pdo, diasAtras(60), 30);
$t = trilha($tokenAluno);
checar('🔒 30 dias por aluno NAO abre o 2o (o modulo manda)',
    abertos($t) === '1', 'abertos: ' . abertos($t));
checar('  e o 2o segue no padrao da escola, aos 180 da entrada',
    ($t[2]['abre_em'] ?? '') === diasAFrente(120),
    'veio ' . ($t[2]['abre_em'] ?? '?') . ', esperava ' . diasAFrente(120));

// Zero na coluna velha tambem nao pode abrir o curso todo.
porPrazo($pdo, diasAtras(0), 0);
$t = trilha($tokenAluno);
checar('🔒 zero na coluna velha nao abre tudo', abertos($t) === '1', 'abertos: ' . abertos($t));


// ------------------------------------------------------------
titulo('5. Data no FUTURO tranca ate o primeiro modulo');
// ------------------------------------------------------------
// E como a escola marca uma turma que comeca mes que vem.
porPrazo($pdo, diasAFrente(30));
$t = trilha($tokenAluno);
checar('nada aberto ainda', abertos($t) === '(nenhum)', 'abertos: ' . abertos($t));
checar('  e o Modulo 1 diz quando abre',
    ($t[1]['abre_em'] ?? '') === diasAFrente(30));


// ------------------------------------------------------------
titulo('6. 🔓 A liberacao na mao ganha do prazo');
// ------------------------------------------------------------
// A valvula de escape dos dois lados: de quem entrou no meio do
// curso e de quem terminou rapido e nao quer esperar 6 meses.
[$s] = chamar('POST', "/modulos/{$mods[3]}/liberar",
    ['matricula' => MATRICULA, 'motivo' => 'veio da turma presencial'], $tokenAdmin, $cab);
checar('a secretaria libera o Modulo 3 na mao', $s === 200, "status {$s}");

$t = trilha($tokenAluno);
checar('🔑 o Modulo 3 ABRE, mesmo com a data no futuro',
    ($t[3]['liberado'] ?? null) === true, 'abertos: ' . abertos($t));
checar('  e so ele: o 1, o 2 e o 4 seguem trancados',
    abertos($t) === '3', 'abertos: ' . abertos($t));

[$s] = chamar('DELETE', "/modulos/{$mods[3]}/liberar",
    ['matricula' => MATRICULA], $tokenAdmin, $cab);
$t = trilha($tokenAluno);
checar('tirada a liberacao, ele volta a trancar', abertos($t) === '(nenhum)');


// ------------------------------------------------------------
titulo('7. Tirar o prazo devolve a regra antiga');
// ------------------------------------------------------------
// 🧹 Desfaz o que a secao 3 assistiu, pra este teste voltar ao
// estado que ele mede: SO o Modulo 1 concluido. Sem isto o curso
// inteiro ja estaria aberto e a secao nao provaria nada.
$pdo->prepare('DELETE FROM aula_progresso WHERE matricula = ? AND aula_id IN (?, ?)')
    ->execute([MATRICULA, $aulas[2], $aulas[3]]);

[$s, $r] = chamar('DELETE', '/alunos/prazo', ['matricula' => MATRICULA], $tokenAdmin, $cab);
checar('a secretaria tira o prazo', $s === 200, "status {$s}");

$t = trilha($tokenAluno);
checar('🔑 o Modulo 2 volta a abrir (o 1 esta concluido)',
    ($t[2]['liberado'] ?? null) === true, 'abertos: ' . abertos($t));
checar('  e o motivo do 3 volta a falar de CONCLUIR',
    str_contains((string)($t[3]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[3]['motivo'] ?? '(vazio)'));
checar('  e o aluno NAO perdeu o que assistiu',
    ($t[1]['aulas_feitas'] ?? 0) === 1);


// ------------------------------------------------------------
titulo('8. A tela da secretaria (as rotas novas)');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/alunos/prazo', [
    'matricula' => MATRICULA, 'data_entrada' => diasAtras(0),
], $tokenAdmin, $cab);
checar('salva o prazo pela rota', $s === 200, "status {$s}");

// 📌 09/09/2026 — A REGUA SAI DOS MODULOS DE VERDADE do curso do
// aluno, com o titulo de cada um. Antes eram quatro posicoes
// genericas de 180 em 180, iguais pra qualquer curso.
checar('  e devolve a regua de datas pra conferir o que foi digitado',
    count($r['regua'] ?? []) === 4
    && ($r['regua'][1]['abre_em'] ?? '') === diasAFrente(180),
    'regua: ' . json_encode($r['regua'] ?? null));
checar('  com o TITULO de cada modulo do curso dele',
    ($r['regua'][0]['titulo'] ?? '') === 'Modulo 1'
    && ($r['regua'][3]['titulo'] ?? '') === 'Modulo 4',
    'regua: ' . json_encode($r['regua'] ?? null));

[$s, $r] = chamar('GET', '/alunos', null, $tokenAdmin, $cab);
checar('a lista abre', $s === 200, "status {$s}");
$eu = null;
foreach ($r['alunos'] ?? [] as $a) { if ($a['matricula'] === MATRICULA) { $eu = $a; } }
checar('  e o aluno aparece nela', $eu !== null);
checar('  com a data que foi salva', ($eu['data_entrada'] ?? '') === diasAtras(0));
checar('  marcado como "tem prazo"', ($eu['tem_prazo'] ?? null) === true);
checar('  e a tela recebe o padrao da escola', ($r['dias_padrao'] ?? 0) === 180);

// 🔑 O campo velho NAO PODE mais sair na resposta: se saisse, uma
// tela antiga em cache continuaria mostrando um numero que nao
// manda em nada — e a secretaria acreditaria nele.
checar('🔒 a resposta nao carrega mais o intervalo por aluno',
    is_array($eu)
    && !array_key_exists('dias_que_valem', $eu)
    && !array_key_exists('dias_por_modulo', $eu));

// A busca por matricula (a secretaria vem do Sponte com o numero).
[$s, $r] = chamar('GET', '/alunos?busca=' . MATRICULA, null, $tokenAdmin, $cab);
checar('a busca por matricula acha', count($r['alunos'] ?? []) === 1, 'achou ' . count($r['alunos'] ?? []));

// ---- O que a rota tem que RECUSAR ----
[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => '2026-02-31'], $tokenAdmin, $cab);
checar('🔒 recusa 31 de fevereiro (data que "parece" certa)', $s === 400, "status {$s}");

[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => '10/03/2026'], $tokenAdmin, $cab);
checar('🔒 recusa data em formato errado', $s === 400, "status {$s}");

[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => '20226-03-10'], $tokenAdmin, $cab);
checar('🔒 recusa ano fora do razoavel (dedo escorregado)', $s === 400, "status {$s}");

[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => '', 'data_entrada' => diasAtras(0)], $tokenAdmin, $cab);
checar('🔒 recusa matricula vazia', $s === 400, "status {$s}");

// 🪤 A ARMADILHA DO DIA DO DEPLOY: o navegador de quem estiver com
// a tela aberta continua com o JS antigo por um tempo, e esse JS
// manda `dias_por_modulo` no corpo. A rota tem que ACEITAR o
// pedido e simplesmente ignorar o campo — recusar com 400 faria a
// secretaria nao conseguir salvar data nenhuma ate atualizar a
// pagina, e ela nao teria como saber disso.
[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => diasAtras(0), 'dias_por_modulo' => 99999],
    $tokenAdmin, $cab);
checar('🪤 a tela ANTIGA ainda consegue salvar (o campo velho e ignorado)',
    $s === 200, "status {$s}");

$t = trilha($tokenAluno);
checar('  e aquele 99999 nao encostou no cadeado',
    ($t[2]['abre_em'] ?? '') === diasAFrente(180),
    'veio ' . ($t[2]['abre_em'] ?? '?'));

[$s] = chamar('GET', '/alunos', null, null, $cab);
checar('🔒 sem login a lista nao abre', $s === 401, "status {$s}");

[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => diasAtras(0)], null, $cab);
checar('🔒 sem login nao salva prazo', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('9. 🔒 O LOGIN DO ALUNO NAO PODE APAGAR O PRAZO');
// ------------------------------------------------------------
// O EAD anota o aluno a cada entrada. Se essa anotacao mexesse em
// data_entrada, todo login do aluno apagaria o que a secretaria
// digitou — e o cadeado do curso mudaria sozinho, sem ninguem ter
// pedido. E o tipo de bug que so aparece semanas depois.
chamar('POST', '/alunos/prazo',
    ['matricula' => MATRICULA, 'data_entrada' => diasAtras(200)],
    $tokenAdmin, $cab);

aluno_registrar_entrada(1, MATRICULA, 'Aluna Do Prazo', 'ZZ-TESTE-PRAZO');

$q = $pdo->prepare('SELECT * FROM alunos WHERE unidade_id = 1 AND matricula = ?');
$q->execute([MATRICULA]);
$linha = $q->fetch();

checar('🔒 a data de entrada continua intacta depois do login',
    (string)($linha['data_entrada'] ?? '') === diasAtras(200),
    'ficou ' . var_export($linha['data_entrada'] ?? null, true));
checar('o nome chegou sozinho na entrada', ($linha['nome'] ?? '') === 'Aluna Do Prazo');
checar('  e o curso tambem',                ($linha['curso_nome'] ?? '') === 'ZZ-TESTE-PRAZO');
checar('o primeiro acesso foi anotado',     !empty($linha['primeiro_acesso']));

// Segunda entrada: o primeiro acesso NAO pode ser reescrito — e
// dele que sai a data de entrada sugerida na tela.
$pdo->prepare('UPDATE alunos SET primeiro_acesso = ? WHERE unidade_id = 1 AND matricula = ?')
    ->execute(['2020-01-01 08:00:00', MATRICULA]);
aluno_registrar_entrada(1, MATRICULA, 'Aluna Do Prazo', 'ZZ-TESTE-PRAZO');
$q->execute([MATRICULA]);
$linha = $q->fetch();
checar('🔑 o primeiro acesso nao e reescrito na 2a entrada',
    str_starts_with((string)($linha['primeiro_acesso'] ?? ''), '2020-01-01'),
    'ficou ' . var_export($linha['primeiro_acesso'] ?? null, true));
checar('  mas o ultimo acesso anda', !empty($linha['ultimo_acesso'])
    && !str_starts_with((string)$linha['ultimo_acesso'], '2020-01-01'));

// Nome vazio (o Sponte pode devolver vazio num dia ruim) nao pode
// apagar o nome que ja estava la.
aluno_registrar_entrada(1, MATRICULA, '', null);
$q->execute([MATRICULA]);
$linha = $q->fetch();
checar('🔒 entrada sem nome nao apaga o nome que ja existia',
    ($linha['nome'] ?? '') === 'Aluna Do Prazo');


// ------------------------------------------------------------
titulo('10. Incluir na mao quem nunca entrou no EAD');
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute(['9989']);

[$s] = chamar('POST', '/alunos/prazo',
    ['matricula' => '9989', 'data_entrada' => diasAtras(10)], $tokenAdmin, $cab);
checar('a secretaria inclui um aluno que nunca entrou', $s === 200, "status {$s}");

[$s, $r] = chamar('GET', '/alunos?busca=9989', null, $tokenAdmin, $cab);
$novo = $r['alunos'][0] ?? null;
checar('  ele aparece na lista', $novo !== null);
// 🪤 De novo: a chave, nao o `??` (que trata null como ausente).
checar('  sem nome ainda (o nome chega no 1o acesso dele)',
    is_array($novo) && array_key_exists('nome', $novo) && $novo['nome'] === null);
checar('  mas ja com o prazo valendo', ($novo['tem_prazo'] ?? null) === true);
// Este aluno nao esta ligado a curso nenhum (foi incluido pela
// matricula e nunca entrou), entao a regua nao tem modulos de onde
// sair e cai no padrao da escola. E o mais honesto que da pra
// dizer — e nao pode vir vazia, senao a data digitada fica sem
// conferencia nenhuma.
checar('  e a regua cai no padrao da escola (ele nao tem curso ainda)',
    count($novo['regua'] ?? []) === 4
    && ($novo['regua'][1]['abre_em'] ?? '') === diasAFrente(170),
    'regua: ' . json_encode($novo['regua'] ?? null));

$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute(['9989']);


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-PRAZO'")->fetchColumn();
echo "\nLimpeza: curso de teste apagado" . ($sobrou === 0 ? ' (conferido).' : ' — ATENCAO, sobrou algo!') . "\n";
echo "O conteudo de verdade da escola nao foi tocado.\n";

echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSARAM: {$ok}\n";
if ($falhas) {
    echo "FALHARAM: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "Nenhuma falha.\n";
