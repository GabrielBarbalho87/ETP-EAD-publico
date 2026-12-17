<?php
// ============================================================
// testar-prazo-por-modulo.php
//
// Confere, contra a API RODANDO, a 22a ENTREGA:
// CADA MODULO DIZ EM QUANTOS DIAS ELE ABRE.
//
// A REGRA, em portugues:
//   • o numero mora NO MODULO (`modulos.dias_para_abrir`) e conta
//     da DATA DE ENTRADA do aluno — nao do modulo anterior. Mexer
//     no 3o NAO empurra o 4o;
//   • 🔥 o prazo e o PISO, nao o suficiente (09/09/2026b): o
//     modulo so abre com o prazo cumprido E o ANTERIOR CONCLUIDO.
//     Foi ela quem pegou isso, pondo 0 dias no 2o modulo e vendo
//     ele abrir sem o aluno ter concluido o 1o;
//   • 0 quer dizer "abre na matricula" — mas continua esperando o
//     anterior;
//   • modulo SEM numero cai no padrao da escola, (posicao-1)x180 —
//     🔥 e e isso que faz o dia da migracao passar sem nada mudar
//     pra ninguem;
//   • aluno SEM data de entrada continua na regra antiga (abre
//     concluindo o anterior), e o prazo do modulo nao encosta
//     nele;
//   • a liberacao na mao da secretaria continua ganhando de tudo.
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: prazo errado nao da tela
// vermelha — da ALUNO TRANCADO esperando um modulo que ja devia
// ter aberto, ou o curso inteiro aberto de uma vez. E o erro so
// aparece na data de abrir, semanas depois de alguem digitar.
// Por isso ele confere o que o SERVIDOR responde, nao a tela.
//
// 🪤 A ARMADILHA QUE ELE VIGIA DE PERTO: NULL e 0 sao coisas
// diferentes. Um `(int)` no lugar errado transforma o NULL de
// quem nunca preencheu em 0, e o curso inteiro abre de uma vez
// pra todo mundo. Tem conferencia so pra isso.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-prazo-por-modulo.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-PRAZO-MOD) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';
require $RAIZ . '/backend/lib/Trilha.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9988';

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

// 🕒 As datas saem da Trilha::hoje(), NAO do relogio do servidor.
// No XAMPP daqui o php.ini vem com Europe/Berlin, 5 horas a
// frente: depois das 19h de Pernambuco este arquivo montaria as
// datas de AMANHA e cobraria do sistema o cadeado de hoje.
function diasAtras(int $n): string
{
    return (new DateTimeImmutable(Trilha::hoje()))->modify("-{$n} days")->format('Y-m-d');
}

function diasAFrente(int $n): string
{
    return (new DateTimeImmutable(Trilha::hoje()))->modify("+{$n} days")->format('Y-m-d');
}

echo "TESTE — CADA MODULO DIZ EM QUANTOS DIAS ELE ABRE\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

$cab = ['X-Unidade-Id' => '1'];

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-PRAZO-MOD'");
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);

$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999993, 'ZZ-TESTE-PRAZO-MOD']);
$cursoId = (int)$pdo->lastInsertId();

// 4 modulos, 1 aula cada, SEM disciplina e SEM exercicio: assim o
// unico cadeado em jogo e o do modulo, que e o que se mede aqui.
// Nascem todos SEM prazo digitado — e o estado do dia da migracao.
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
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9988, 'matricula' => MATRICULA,
    'cursoId' => $cursoId,
    'user' => ['id' => 9988, 'nome' => 'Aluno Do Modulo', 'matricula' => MATRICULA,
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-PRAZO-MOD'],
]);

echo "  curso {$cursoId} — modulos " . implode(', ', $mods) . "\n";

// ---- Ferramentas do teste --------------------------------------

/** Os modulos da trilha do aluno, por posicao (1..4). */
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

/** Marca a aula como assistida, sem passar pelo player.
 *  📌 09/09/2026b — passou a ser necessario aqui: o modulo agora
 *  exige o ANTERIOR CONCLUIDO alem do prazo, entao o teste tem
 *  que andar pela trilha como um aluno de verdade andaria. */
function assistir(PDO $pdo, int $aulaId): void
{
    $pdo->prepare(
        'INSERT INTO aula_progresso (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg)
         VALUES (?, 1, ?, 1, 600, 600)
         ON DUPLICATE KEY UPDATE concluida = 1'
    )->execute([$aulaId, MATRICULA]);
}

/** Desfaz o assistir — pra uma secao voltar ao estado que ela mede. */
function esquecer(PDO $pdo, array $aulaIds): void
{
    $vaga = implode(',', array_fill(0, count($aulaIds), '?'));
    $pdo->prepare("DELETE FROM aula_progresso WHERE matricula = ? AND aula_id IN ({$vaga})")
        ->execute(array_merge([MATRICULA], $aulaIds));
}

/** Grava o prazo de um modulo DIRETO no banco (a rota e testada a parte). */
function prazoDoModulo(PDO $pdo, int $moduloId, ?int $dias): void
{
    $pdo->prepare('UPDATE modulos SET dias_para_abrir = ? WHERE id = ?')
        ->execute([$dias, $moduloId]);
}

/** Data de entrada do aluno. */
function entrouEm(PDO $pdo, ?string $data, int $cursoId): void
{
    $pdo->prepare(
        'INSERT INTO alunos (unidade_id, matricula, data_entrada, curso_id)
              VALUES (1, ?, ?, ?)
         ON DUPLICATE KEY UPDATE data_entrada = VALUES(data_entrada),
                                 curso_id = VALUES(curso_id)'
    )->execute([MATRICULA, $data, $cursoId]);
}


// ------------------------------------------------------------
titulo('1. 🔥 MODULO SEM PRAZO DIGITADO: nada muda (o dia da migracao)');
// ------------------------------------------------------------
// A conferencia mais importante do arquivo. Se ela falhar, o
// deploy mexe no cadeado de quem ja esta estudando — e ninguem
// pediu isso.
entrouEm($pdo, diasAtras(0), $cursoId);

$t = trilha($tokenAluno);
checar('so o Modulo 1 esta aberto', abertos($t) === '1', 'abertos: ' . abertos($t));
checar('  o 2o abre aos 180 da entrada', ($t[2]['abre_em'] ?? '') === diasAFrente(180),
    'veio ' . ($t[2]['abre_em'] ?? '?'));
checar('  o 3o aos 360', ($t[3]['abre_em'] ?? '') === diasAFrente(360));
checar('  e o 4o aos 540', ($t[4]['abre_em'] ?? '') === diasAFrente(540));


// ------------------------------------------------------------
titulo('1b. 🔥 O PRAZO NAO BASTA: precisa do ANTERIOR CONCLUIDO');
// ------------------------------------------------------------
// 📌 09/09/2026b. Foi assim que ela achou a falha: pos 0 dias no
// Modulo 2 e ele abriu de cara, sem o aluno ter concluido o 1.
// Este e o teste daquele caso exato.
prazoDoModulo($pdo, $mods[2], 0);

$t = trilha($tokenAluno);
checar('🔥 com 0 dias e o 1o NAO concluido, o 2o continua FECHADO',
    abertos($t) === '1', 'abertos: ' . abertos($t));
checar('  e a data dele ja e hoje (o prazo cumpriu, faltou o resto)',
    ($t[2]['abre_em'] ?? '') === diasAtras(0), 'veio ' . ($t[2]['abre_em'] ?? '?'));
checar('  e o motivo fala de CONCLUIR, nao de data',
    str_contains((string)($t[2]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));

// 🔒 E o servidor recusa DE VERDADE, nao so na tela.
[$s] = chamar('GET', "/aluno/aulas/{$aulas[2]}", null, $tokenAluno);
checar('🔒 o servidor recusa o video do 2o com 423', $s === 423, "status {$s}");

assistir($pdo, $aulas[1]);
$t = trilha($tokenAluno);
checar('🔑 concluido o 1o, o 2o abre na hora', abertos($t) === '1,2',
    'abertos: ' . abertos($t));

// 🪤 E O AVISO QUANDO FALTAM AS DUAS COISAS. O aluno precisa ler
// as duas: se lesse so a data, esperaria ate la, voltaria e
// acharia o cadeado no mesmo lugar sem entender por que.
esquecer($pdo, [$aulas[1]]);
prazoDoModulo($pdo, $mods[2], 90);
$t = trilha($tokenAluno);
checar('🪤 faltando prazo E conclusao, o motivo diz as DUAS coisas',
    str_contains((string)($t[2]['motivo'] ?? ''), 'abre em')
    && str_contains((string)($t[2]['motivo'] ?? ''), 'concluir'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));

// Daqui pra frente o 1o fica concluido: as secoes seguintes medem
// o PRAZO, e pra isso a outra metade da regra tem que estar OK.
assistir($pdo, $aulas[1]);


// ------------------------------------------------------------
titulo('2. 🔑 O NUMERO DO MODULO MANDA');
// ------------------------------------------------------------
// Tempos DIFERENTES pra modulos diferentes — o pedido inteiro
// desta entrega, num teste so.
prazoDoModulo($pdo, $mods[2], 30);
prazoDoModulo($pdo, $mods[3], 45);
prazoDoModulo($pdo, $mods[4], 400);

$t = trilha($tokenAluno);
checar('o 2o passou a abrir aos 30 dias', ($t[2]['abre_em'] ?? '') === diasAFrente(30),
    'veio ' . ($t[2]['abre_em'] ?? '?'));
checar('o 3o aos 45', ($t[3]['abre_em'] ?? '') === diasAFrente(45));
checar('o 4o aos 400', ($t[4]['abre_em'] ?? '') === diasAFrente(400));
checar('  e nenhum deles abriu ainda', abertos($t) === '1', 'abertos: ' . abertos($t));

// 🔑 NAO ACUMULA. Esta e a escolha dela: o numero conta da
// MATRICULA, nao do modulo anterior. Mexer no 3o nao pode
// empurrar o 4o — se empurrasse, cada correcao no meio do curso
// mudaria o calendario inteiro sem ninguem pedir.
prazoDoModulo($pdo, $mods[3], 300);
$t = trilha($tokenAluno);
checar('🔑 mexer no 3o NAO empurra o 4o', ($t[4]['abre_em'] ?? '') === diasAFrente(400),
    'veio ' . ($t[4]['abre_em'] ?? '?') . ', esperava ' . diasAFrente(400));
checar('  e o 3o foi pros 300', ($t[3]['abre_em'] ?? '') === diasAFrente(300));


// ------------------------------------------------------------
titulo('3. 🪤 ZERO NAO E VAZIO');
// ------------------------------------------------------------
// A armadilha do `(int)` no lugar errado: ele transforma o NULL de
// quem nunca preencheu em 0, e o curso inteiro abre de uma vez.
// As duas metades da armadilha estao aqui.
prazoDoModulo($pdo, $mods[2], 0);
$t = trilha($tokenAluno);
checar('ZERO abre na propria data de entrada', ($t[2]['abre_em'] ?? '') === diasAtras(0),
    'veio ' . ($t[2]['abre_em'] ?? '?'));
// (o 1o esta concluido desde a secao 1b, entao aqui so o prazo
//  esta em jogo — que e o que esta secao mede)
checar('  e o modulo esta mesmo aberto', abertos($t) === '1,2', 'abertos: ' . abertos($t));

prazoDoModulo($pdo, $mods[2], null);
$t = trilha($tokenAluno);
checar('🪤 VAZIO volta pro padrao da escola, NAO pra zero',
    ($t[2]['abre_em'] ?? '') === diasAFrente(180),
    'veio ' . ($t[2]['abre_em'] ?? '?') . ', esperava ' . diasAFrente(180));
checar('  e ele fechou de novo', abertos($t) === '1', 'abertos: ' . abertos($t));


// ------------------------------------------------------------
titulo('4. O relogio andando, com prazos diferentes');
// ------------------------------------------------------------
prazoDoModulo($pdo, $mods[2], 30);
prazoDoModulo($pdo, $mods[3], 45);
prazoDoModulo($pdo, $mods[4], 400);

// 🔑 O aluno vai CONCLUINDO conforme anda, que e o unico jeito de
// o relogio significar alguma coisa desde 09/09/2026b.
entrouEm($pdo, diasAtras(30), $cursoId);
$t = trilha($tokenAluno);
checar('aos 30 dias de curso: abertos o 1 e o 2', abertos($t) === '1,2', 'abertos: ' . abertos($t));

entrouEm($pdo, diasAtras(29), $cursoId);
$t = trilha($tokenAluno);
checar('🔒 um dia antes (29): so o 1', abertos($t) === '1', 'abertos: ' . abertos($t));

// Aos 45 o prazo do 3o cumpriu, mas o 2o nao foi concluido.
entrouEm($pdo, diasAtras(45), $cursoId);
$t = trilha($tokenAluno);
checar('🔥 aos 45, o 3o espera: o 2o nao foi concluido',
    abertos($t) === '1,2', 'abertos: ' . abertos($t));

assistir($pdo, $aulas[2]);
$t = trilha($tokenAluno);
checar('  concluido o 2o, aos 45 abrem 1, 2 e 3', abertos($t) === '1,2,3',
    'abertos: ' . abertos($t));

entrouEm($pdo, diasAtras(400), $cursoId);
$t = trilha($tokenAluno);
checar('🔥 aos 400, o 4o espera: o 3o nao foi concluido',
    abertos($t) === '1,2,3', 'abertos: ' . abertos($t));

assistir($pdo, $aulas[3]);
$t = trilha($tokenAluno);
checar('  concluido o 3o, aos 400 abre o curso inteiro', abertos($t) === '1,2,3,4',
    'abertos: ' . abertos($t));


// ------------------------------------------------------------
titulo('5. 🪤 PRAZO FORA DE ORDEM — a conclusao segura assim mesmo');
// ------------------------------------------------------------
// Como cada modulo conta da matricula, nada impede digitar 400 no
// 3o e 20 no 4o.
//
// 📌 09/09/2026b — E AQUI ESTA A CONSEQUENCIA BOA DA REGRA NOVA:
// antes dela, o 4o abriria mesmo, na frente do 3o. Agora ele
// espera o 3o de qualquer jeito, e o prazo pequeno so e ignorado.
// O sistema NAO inventa correcao nenhuma e nao quebra — o numero
// digitado continua la, ele so nao adianta nada.
esquecer($pdo, [$aulas[2], $aulas[3]]);
prazoDoModulo($pdo, $mods[3], 400);
prazoDoModulo($pdo, $mods[4], 20);
entrouEm($pdo, diasAtras(20), $cursoId);

// Entrada ha 20 dias, com 2o=30, 3o=400 e 4o=20. O prazo do 4o ja
// cumpriu (20 dias), mas o 3o nem abriu — entao o 4o espera.
$t = trilha($tokenAluno);
checar('🔑 o 4o NAO fura a fila, mesmo com o prazo cumprido',
    abertos($t) === '1', 'abertos: ' . abertos($t));
checar('  e o motivo dele fala de CONCLUIR, nao da data',
    str_contains((string)($t[4]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[4]['motivo'] ?? '(vazio)'));
checar('  mas a data dele continua sendo a que foi digitada',
    ($t[4]['abre_em'] ?? '') === diasAtras(0), 'veio ' . ($t[4]['abre_em'] ?? '?'));

// 🔒 E o servidor recusa DE VERDADE os dois — nao basta a tela.
[$s] = chamar('GET', "/aluno/aulas/{$aulas[4]}", null, $tokenAluno);
checar('🔒 o servidor recusa o video do 4o com 423', $s === 423, "status {$s}");

[$s, $r] = chamar('GET', "/aluno/aulas/{$aulas[3]}", null, $tokenAluno);
checar('🔒 e o do 3o tambem', $s === 423, "status {$s}");
checar('  dizendo ao aluno o que falta',
    ($r['message'] ?? '') !== '', (string)($r['message'] ?? ''));

// Volta tudo pro lugar antes de seguir.
prazoDoModulo($pdo, $mods[3], 45);
prazoDoModulo($pdo, $mods[4], 400);
assistir($pdo, $aulas[1]);
assistir($pdo, $aulas[2]);
assistir($pdo, $aulas[3]);


// ------------------------------------------------------------
titulo('6. 🔓 A liberacao na mao continua ganhando do prazo');
// ------------------------------------------------------------
entrouEm($pdo, diasAtras(0), $cursoId);

[$s] = chamar('POST', "/modulos/{$mods[4]}/liberar",
    ['matricula' => MATRICULA, 'motivo' => 'veio da turma presencial'], $tokenAdmin, $cab);
checar('a secretaria libera o 4o na mao', $s === 200, "status {$s}");

$t = trilha($tokenAluno);
checar('🔑 o 4o abre, mesmo faltando 400 dias', abertos($t) === '1,4', 'abertos: ' . abertos($t));

chamar('DELETE', "/modulos/{$mods[4]}/liberar", ['matricula' => MATRICULA], $tokenAdmin, $cab);
$t = trilha($tokenAluno);
checar('tirada a liberacao, ele volta a trancar', abertos($t) === '1', 'abertos: ' . abertos($t));


// ------------------------------------------------------------
titulo('7. 🔥 ALUNO SEM DATA: o prazo do modulo nao encosta nele');
// ------------------------------------------------------------
// E o desfazer desta regra, um aluno de cada vez. Mesmo com todos
// os modulos com prazo digitado, quem nao tem data volta a abrir
// concluindo o anterior — e SEM data nenhuma no cadeado.
//
// 🧹 Zera o que foi assistido nas secoes anteriores: aqui a unica
// coisa que pode estar segurando o 2o modulo e a conclusao do 1o.
esquecer($pdo, [$aulas[1], $aulas[2], $aulas[3]]);
$pdo->prepare('UPDATE alunos SET data_entrada = NULL WHERE unidade_id = 1 AND matricula = ?')
    ->execute([MATRICULA]);

$t = trilha($tokenAluno);
checar('o 1o abre', ($t[1]['liberado'] ?? null) === true);
checar('o 2o tranca', ($t[2]['liberado'] ?? null) === false);
checar('  e o motivo volta a falar de CONCLUIR',
    str_contains((string)($t[2]['motivo'] ?? ''), 'Conclua'),
    'motivo: ' . ($t[2]['motivo'] ?? '(vazio)'));
// 🪤 A CHAVE, nao o `??`: o ?? trata null como "nao veio", e a
// conferencia passaria ate se o campo sumisse da resposta.
checar('  e nao ha data de abertura nenhuma',
    array_key_exists('abre_em', $t[2]) && $t[2]['abre_em'] === null);

entrouEm($pdo, diasAtras(0), $cursoId);


// ------------------------------------------------------------
titulo('8. A TELA DO ADMIN — cadastrar o prazo pelas rotas');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/modulos?curso_id={$cursoId}", null, $tokenAdmin, $cab);
checar('a lista de modulos abre', $s === 200, "status {$s}");
$lista = $r['modulos'] ?? [];
checar('  e manda o padrao da escola', ($r['dias_padrao'] ?? 0) === 180);
checar('  o 2o vem com o prazo digitado', ($lista[1]['dias_para_abrir'] ?? null) === 30);
checar('  e com o que VALE, que e o mesmo', ($lista[1]['dias_que_valem'] ?? null) === 30);

// 🔑 Os dois numeros separados: no modulo 1, que ninguem
// preencheu, o campo tem que vir VAZIO e o que vale tem que vir
// preenchido. Se viessem iguais, quem abrisse a janela de editar
// acharia que alguem escolheu aquele numero.
checar('🔑 no modulo sem prazo, o campo vem VAZIO',
    array_key_exists('dias_para_abrir', $lista[0]) && $lista[0]['dias_para_abrir'] === null);
checar('  mas o que vale vem preenchido (posicao 1 = 0 dias)',
    ($lista[0]['dias_que_valem'] ?? null) === 0);

// --- PUT: mudar o prazo ---
[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 90], $tokenAdmin, $cab);
checar('salva um prazo novo pela rota', $s === 200, "status {$s}");
$t = trilha($tokenAluno);
checar('  e o cadeado do aluno mudou junto', ($t[2]['abre_em'] ?? '') === diasAFrente(90));

// --- PUT com vazio: volta pro padrao ---
[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => null], $tokenAdmin, $cab);
checar('mandar vazio devolve o modulo ao padrao', $s === 200, "status {$s}");
$t = trilha($tokenAluno);
checar('  e ele voltou pros 180 da posicao', ($t[2]['abre_em'] ?? '') === diasAFrente(180),
    'veio ' . ($t[2]['abre_em'] ?? '?'));

// --- PUT com 0 ---
[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 0], $tokenAdmin, $cab);
$linha = $pdo->query("SELECT dias_para_abrir FROM modulos WHERE id = {$mods[2]}")->fetchColumn();
checar('🪤 o ZERO e gravado como zero, nao como vazio',
    $linha !== null && (int)$linha === 0, 'ficou ' . var_export($linha, true));

// --- 🔑 QUEM NAO MANDA O CAMPO NAO PODE APAGAR O PRAZO ---
// A tela que so arrasta a ordem manda `ordem` e mais nada. Se o
// PUT tratasse "campo ausente" como "vazio", arrastar um modulo
// apagaria o calendario dele em silencio.
chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 90], $tokenAdmin, $cab);
[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['titulo' => 'Modulo 2'], $tokenAdmin, $cab);
$linha = $pdo->query("SELECT dias_para_abrir FROM modulos WHERE id = {$mods[2]}")->fetchColumn();
checar('🔑 editar SO o titulo nao apaga o prazo', (int)$linha === 90,
    'ficou ' . var_export($linha, true));

// --- POST: criar ja com prazo ---
[$s, $r] = chamar('POST', '/modulos', [
    'curso_id' => $cursoId, 'titulo' => 'Modulo 5', 'numero' => 5,
    'descricao' => 'o quinto', 'dias_para_abrir' => 600,
], $tokenAdmin, $cab);
checar('cria um modulo ja com o prazo', $s === 201, "status {$s}");
$mods[5] = (int)($r['id'] ?? 0);
$linha = $pdo->query("SELECT dias_para_abrir FROM modulos WHERE id = {$mods[5]}")->fetchColumn();
checar('  e o prazo ficou gravado', (int)$linha === 600, 'ficou ' . var_export($linha, true));

// --- O que a rota tem que RECUSAR ---
[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => -5], $tokenAdmin, $cab);
checar('🔒 recusa prazo negativo (relogio pra tras)', $s === 400, "status {$s}");

[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 99999], $tokenAdmin, $cab);
checar('🔒 recusa prazo absurdo (dedo escorregado)', $s === 400, "status {$s}");

[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 'seis meses'], $tokenAdmin, $cab);
checar('🔒 recusa texto no lugar do numero', $s === 400, "status {$s}");

$linha = $pdo->query("SELECT dias_para_abrir FROM modulos WHERE id = {$mods[2]}")->fetchColumn();
checar('  e nenhuma das recusas mexeu no que estava gravado', (int)$linha === 90,
    'ficou ' . var_export($linha, true));

[$s] = chamar('PUT', "/modulos/{$mods[2]}", ['dias_para_abrir' => 90], null, $cab);
checar('🔒 sem login nao muda prazo nenhum', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('9. A TELA DO ALUNO NA SECRETARIA diz a mesma coisa');
// ------------------------------------------------------------
// 🔒 Se as duas discordassem, a secretaria veria "aberto" e o
// aluno veria o cadeado — e ninguem saberia qual das duas mentiu.
$pdo->prepare('DELETE FROM modulos WHERE id = ?')->execute([$mods[5]]);
prazoDoModulo($pdo, $mods[2], 30);
prazoDoModulo($pdo, $mods[3], 45);
prazoDoModulo($pdo, $mods[4], 400);
entrouEm($pdo, diasAtras(30), $cursoId);
assistir($pdo, $aulas[1]);   // pro 2o poder abrir: prazo E conclusao

[$s, $r] = chamar('GET', '/alunos/' . MATRICULA . '/modulos', null, $tokenAdmin, $cab);
checar('a tela do aluno abre', $s === 200, "status {$s}");
$porPos = [];
foreach ($r['modulos'] ?? [] as $m) { $porPos[(int)$m['posicao']] = $m; }

$t = trilha($tokenAluno);
checar('🔒 a data do 2o bate com a que o aluno ve',
    ($porPos[2]['abre_em'] ?? 'a') === ($t[2]['abre_em'] ?? 'b'),
    'secretaria ' . ($porPos[2]['abre_em'] ?? '?') . ' x aluno ' . ($t[2]['abre_em'] ?? '?'));
checar('  e a do 4o tambem',
    ($porPos[4]['abre_em'] ?? 'a') === ($t[4]['abre_em'] ?? 'b'));
checar('  o 2o aparece como ABERTO', ($porPos[2]['estado'] ?? '') === 'aberto',
    'estado: ' . ($porPos[2]['estado'] ?? '?'));
checar('  e o 4o como FECHADO', ($porPos[4]['estado'] ?? '') === 'fechado');
checar('  ela mostra quantos dias sao', ($porPos[4]['dias_para_abrir'] ?? 0) === 400);
checar('  e diz que esse prazo foi digitado', ($porPos[4]['prazo_proprio'] ?? null) === true);
checar('  enquanto o do 1o veio do padrao', ($porPos[1]['prazo_proprio'] ?? null) === false);

// 📌 09/09/2026b — O TEXTO DO CADEADO CHEGA NA TELA DA SECRETARIA
// palavra por palavra igual ao do aluno. E o que ela le pra
// responder "por que nao abriu pra ele?" — e agora a resposta tem
// tres possibilidades (data, conclusao, as duas).
checar('🔒 e ela recebe o MESMO texto de cadeado que o aluno le',
    ($porPos[4]['por_que_fechado'] ?? 'a') === ($t[4]['motivo'] ?? 'b'),
    'secretaria: ' . ($porPos[4]['por_que_fechado'] ?? '?')
    . ' | aluno: ' . ($t[4]['motivo'] ?? '?'));
checar('  e o modulo aberto vem sem motivo nenhum',
    array_key_exists('por_que_fechado', $porPos[2]) && $porPos[2]['por_que_fechado'] === null);

// 🔥 A DISCORDANCIA QUE ESTA ROTA EXISTE PRA NAO TER: o 3o esta no
// prazo (45 dias, ja passaram 30... nao, faltam 15) — vamos ao caso
// de verdade: o aluno concluiu o 2o e o prazo do 3o AINDA nao
// chegou. Antes de 09/09/2026b esta tela olhava so a data e podia
// dizer "aberto" enquanto o aluno via cadeado.
assistir($pdo, $aulas[2]);
entrouEm($pdo, diasAtras(45), $cursoId);
[$s, $r] = chamar('GET', '/alunos/' . MATRICULA . '/modulos', null, $tokenAdmin, $cab);
$porPos = [];
foreach ($r['modulos'] ?? [] as $m) { $porPos[(int)$m['posicao']] = $m; }
$t = trilha($tokenAluno);
checar('🔒 com o prazo cumprido e o anterior concluido, as duas dizem ABERTO',
    ($porPos[3]['estado'] ?? '') === 'aberto' && ($t[3]['liberado'] ?? null) === true,
    'secretaria: ' . ($porPos[3]['estado'] ?? '?'));

esquecer($pdo, [$aulas[2]]);
[$s, $r] = chamar('GET', '/alunos/' . MATRICULA . '/modulos', null, $tokenAdmin, $cab);
$porPos = [];
foreach ($r['modulos'] ?? [] as $m) { $porPos[(int)$m['posicao']] = $m; }
$t = trilha($tokenAluno);
checar('🔥 tirada a conclusao do 2o, as duas dizem FECHADO (a data nao mudou)',
    ($porPos[3]['estado'] ?? '') === 'fechado' && ($t[3]['liberado'] ?? null) === false,
    'secretaria: ' . ($porPos[3]['estado'] ?? '?'));
assistir($pdo, $aulas[2]);


// ------------------------------------------------------------
titulo('10. A REGUA da lista de alunos sai dos modulos de verdade');
// ------------------------------------------------------------
// A regua e a defesa contra o ano digitado errado. Se ela nao
// usasse os prazos de verdade, mostraria datas que nao existem —
// e a conferencia viraria enfeite.
[$s, $r] = chamar('GET', '/alunos?busca=' . MATRICULA, null, $tokenAdmin, $cab);
$eu = $r['alunos'][0] ?? null;
checar('o aluno aparece na lista', $eu !== null, "status {$s}");
checar('  e a regua tem os modulos do curso dele',
    count($eu['regua'] ?? []) === 4
    && ($eu['regua'][0]['titulo'] ?? '') === 'Modulo 1',
    'regua: ' . json_encode($eu['regua'] ?? null));
// Entrada ha 45 dias, com o 2o em 30 dias e o 4o em 400:
// 45 - 30 = 15 dias atras, e 400 - 45 = 355 dias a frente.
// 🔑 A regua mostra a DATA DO PRAZO, nao "se abriu": ela existe pra
// pegar ano digitado errado, e pra isso tem que ser a data pura.
checar('  com as datas dos prazos digitados',
    ($eu['regua'][1]['abre_em'] ?? '') === diasAtras(15)
    && ($eu['regua'][3]['abre_em'] ?? '') === diasAFrente(355),
    'regua: ' . json_encode($eu['regua'] ?? null));


// ------------------------------------------------------------
// FAXINA
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$pdo->prepare('DELETE FROM alunos WHERE matricula = ?')->execute([MATRICULA]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-PRAZO-MOD'")->fetchColumn();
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
