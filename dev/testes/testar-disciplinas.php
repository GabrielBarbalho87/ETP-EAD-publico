<?php
// ============================================================
// testar-disciplinas.php
//
// Confere, contra a API RODANDO, a DISCIPLINA dentro do módulo
// (Curso → Módulo → Disciplina → Aula) e o cadeado dela: a
// disciplina 2 só abre depois de concluída a 1.
//
// 🔑 O QUE ESTA BATERIA EXISTE PRA PEGAR:
// cadeado errado NÃO dá tela vermelha. Ele dá aluno vendo o que
// não devia, ou aluno preso sem motivo — os dois em silêncio.
// Por isso aqui a gente não confere só o que a TELA mostra:
// confere o que o SERVIDOR ENTREGA quando alguém pede a aula
// direto, sem passar pela tela.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) backend/:  C:\xampp\php\php.exe ../dev/testes/testar-disciplinas.php
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';

const API = 'http://localhost:8000/api';

$ok = 0; $falhas = [];

function checar(string $oQue, bool $passou, string $detalhe = ''): void
{
    global $ok, $falhas;
    if ($passou) {
        $ok++;
        echo "  ok   {$oQue}\n";
    } else {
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

/**
 * Marca a aula como assistida, escrevendo direto no banco.
 *
 * ⚠️ POR QUE NÃO PELA API: a rota /visto tem trava anti-cola —
 * aceita no máximo 60 segundos por batida E não aceita mais tempo
 * do que passou no relógio desde a batida anterior. Concluir uma
 * aula de 10 minutos por ali levaria 10 MINUTOS DE VERDADE, por
 * aula. Essa trava é boa e não é o assunto desta bateria: aqui a
 * gente testa o CADEADO DA DISCIPLINA, e o que ele precisa saber é
 * "esta aula está concluída ou não".
 *
 * 🔒 O que a bateria NÃO abre mão de testar pela API é a recusa:
 * mandar progresso numa aula TRANCADA tem que levar 423, e isso
 * está conferido na seção 5.
 */
function concluirAula(PDO $pdo, int $aulaId, string $matricula = '9998', int $unidadeId = 1): void
{
    $pdo->prepare(
        'INSERT INTO aula_progresso
                (aula_id, unidade_id, matricula, concluida, segundos_assistidos, posicao_seg, atualizado_em)
         VALUES (?, ?, ?, 1, 600, 600, NOW())
         ON DUPLICATE KEY UPDATE concluida = 1, segundos_assistidos = 600, posicao_seg = 600'
    )->execute([$aulaId, $unidadeId, $matricula]);
}

/** Acha um módulo dentro da trilha que o aluno recebeu. */
function moduloDaTrilha(array $trilha, int $moduloId): ?array
{
    foreach ($trilha as $m) {
        if ((int)$m['id'] === $moduloId) { return $m; }
    }
    return null;
}

/** Acha uma disciplina dentro de um módulo da trilha. */
function disciplinaDaTrilha(?array $modulo, int $disciplinaId): ?array
{
    foreach ($modulo['disciplinas'] ?? [] as $d) {
        if ((int)$d['id'] === $disciplinaId) { return $d; }
    }
    return null;
}

echo "TESTE — DISCIPLINA DENTRO DO MODULO + O CADEADO DELA\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

// ------------------------------------------------------------
titulo('Preparacao — o teste cria o proprio curso');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['tipo' => 'admin', 'usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

// ⚠️ X-Unidade-Id (numero) e nao X-Unidade (nome): o nome sofre
// com acento em cabecalho — "Vitória" chega diferente do que esta
// no banco. O proprio Auth.php explica isso.
$cab = ['X-Unidade-Id' => '1'];

// ⚠️ Curso proprio, apagado no fim. NUNCA mexer no conteudo de
// verdade da escola (mesma decisao da bateria do banco de questoes).
$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-DISCIPLINAS'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999998, 'ZZ-TESTE-DISCIPLINAS']);
$cursoId = (int)$pdo->lastInsertId();
echo "  curso {$cursoId} — criado so para este teste\n";

// O cracha do aluno de mentira deste curso.
$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9998, 'matricula' => '9998',
    'cursoId' => $cursoId,
    'user' => ['id' => 9998, 'nome' => 'Aluna de Teste', 'matricula' => '9998',
               'role' => 'aluno', 'unidade' => 'Vitória', 'curso' => 'ZZ-TESTE-DISCIPLINAS'],
]);


// ------------------------------------------------------------
titulo('1. Criar o modulo JA COM a primeira disciplina');
// ------------------------------------------------------------
// ⚠️ `descricao` passou a ser OBRIGATORIA em 01/09/2026f (pedido
// da direção). Antes destas duas chamadas nao mandavam nada e
// passavam; hoje o servidor recusaria.
[$s, $r] = chamar('POST', '/modulos', [
    'curso_id'   => $cursoId,
    'titulo'     => 'Modulo de teste',
    'descricao'  => 'O que o aluno vai aprender aqui.',
    'disciplina' => 'Anatomia',
], $tokenAdmin, $cab);
checar('cria o modulo', $s === 201 && !empty($r['id']), "status {$s}");
$moduloId = (int)($r['id'] ?? 0);
checar('e ja devolve a disciplina criada junto', !empty($r['disciplina_id']),
    'disciplina_id=' . var_export($r['disciplina_id'] ?? null, true));
$disc1 = (int)($r['disciplina_id'] ?? 0);

// Sem o campo, o modulo nasce sem disciplina — foi decidido que
// NAO e obrigatorio.
[$s, $r] = chamar('POST', '/modulos', [
    'curso_id' => $cursoId, 'titulo' => 'Modulo sem disciplina',
    'descricao' => 'Modulo sem disciplina, so pra testar.',
], $tokenAdmin, $cab);
$moduloSemDisc = (int)($r['id'] ?? 0);
checar('modulo sem o campo disciplina tambem e criado', $s === 201 && $moduloSemDisc > 0, "status {$s}");
checar('e nasce sem disciplina nenhuma', ($r['disciplina_id'] ?? null) === null);


// ------------------------------------------------------------
titulo('1b. 📌 A DESCRICAO DO MODULO E OBRIGATORIA (01/09/2026f)');
// ------------------------------------------------------------
// Pedido da direcao: era opcional desde o comeco. E o texto que o
// aluno le pra saber o que vem pela frente — sem ele, o modulo
// chegava na tela dele como um titulo solto.
//
// 🔒 A conferencia tem que ser NO SERVIDOR, nao so na tela: tela
// se pula com o F12, e quem escreve no banco tem que obedecer a
// mesma regra.
[$s] = chamar('POST', '/modulos', [
    'curso_id' => $cursoId, 'titulo' => 'Sem descricao',
], $tokenAdmin, $cab);
checar('🔒 criar SEM o campo descricao e recusado', $s === 400, "status {$s}");

[$s] = chamar('POST', '/modulos', [
    'curso_id' => $cursoId, 'titulo' => 'Descricao vazia', 'descricao' => '',
], $tokenAdmin, $cab);
checar('🔒 criar com descricao VAZIA e recusado', $s === 400, "status {$s}");

// 🪤 So espaco tambem e vazio. Sem o trim, "   " passaria e o
// aluno veria um modulo com descricao em branco do mesmo jeito.
[$s] = chamar('POST', '/modulos', [
    'curso_id' => $cursoId, 'titulo' => 'So espaco', 'descricao' => '     ',
], $tokenAdmin, $cab);
checar('🪤 so espaco em branco tambem e recusado', $s === 400, "status {$s}");

// E ao EDITAR: a regra vale igual, senao o modulo antigo poderia
// ficar sem descricao pra sempre.
[$s] = chamar('PUT', '/modulos/' . $moduloId, ['descricao' => ''], $tokenAdmin, $cab);
checar('🔒 EDITAR apagando a descricao e recusado', $s === 400, "status {$s}");

[$s] = chamar('PUT', '/modulos/' . $moduloId, ['descricao' => 'Agora com descricao.'],
    $tokenAdmin, $cab);
checar('editar COM descricao continua funcionando', $s === 200, "status {$s}");

// 🔑 Quem NAO manda o campo nao e obrigado a mandar: e o caso de
// quem so mexe na ordem ou no numero do modulo. A regra pega quem
// grava VAZIO, nao quem nao esta mexendo nisso.
[$s] = chamar('PUT', '/modulos/' . $moduloId, ['titulo' => 'Modulo de teste'],
    $tokenAdmin, $cab);
checar('🔑 editar SO o titulo (sem mandar descricao) continua passando',
    $s === 200, "status {$s}");


// ------------------------------------------------------------
titulo('2. A segunda disciplina, criada a parte');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/disciplinas', [
    'modulo_id' => $moduloId, 'titulo' => 'Biosseguranca',
], $tokenAdmin, $cab);
checar('cria a 2a disciplina', $s === 201 && !empty($r['id']), "status {$s}");
$disc2 = (int)($r['id'] ?? 0);

[$s, $r] = chamar('GET', "/disciplinas?modulo_id={$moduloId}", null, $tokenAdmin, $cab);
checar('a listagem traz as duas', count($r['disciplinas'] ?? []) === 2,
    'vieram ' . count($r['disciplinas'] ?? []));
checar('na ordem em que foram criadas',
    ($r['disciplinas'][0]['titulo'] ?? '') === 'Anatomia'
    && ($r['disciplinas'][1]['titulo'] ?? '') === 'Biosseguranca');
checar('a 2a ficou com ordem 2 (e o que sustenta o cadeado)',
    (int)($r['disciplinas'][1]['ordem'] ?? 0) === 2, ($r['disciplinas'][1]['ordem'] ?? '?') . '');

// 🔒 Disciplina de outra unidade nao aparece nem e alcancavel.
[$s, $r] = chamar('GET', "/disciplinas?modulo_id={$moduloId}", null, $tokenAdmin, ['X-Unidade-Id' => '2']);
checar('🔒 admin olhando OUTRA unidade nao acha este modulo', $s === 404, "status {$s}");


// ------------------------------------------------------------
titulo('3. As aulas entram dentro da disciplina');
// ------------------------------------------------------------
$video = 'https://www.youtube.com/watch?v=M7lc1UVf-VE';

function criarAula(int $moduloId, ?int $disciplinaId, string $titulo, string $token, array $cab): int
{
    global $video;
    [$s, $r] = chamar('POST', '/aulas', [
        'modulo_id'     => $moduloId,
        'disciplina_id' => $disciplinaId,
        'titulo'        => $titulo,
        'video'         => $video,
        'duracao_seg'   => 600,
    ], $token, $cab);
    return $s === 201 ? (int)$r['id'] : 0;
}

$a1 = criarAula($moduloId, $disc1, 'A1 — ossos', $tokenAdmin, $cab);
$a2 = criarAula($moduloId, $disc1, 'A2 — musculos', $tokenAdmin, $cab);
$b1 = criarAula($moduloId, $disc2, 'B1 — luvas', $tokenAdmin, $cab);
checar('cria 2 aulas na disciplina 1 e 1 na disciplina 2', $a1 && $a2 && $b1,
    "{$a1}/{$a2}/{$b1}");

[$s, $r] = chamar('GET', "/aulas?modulo_id={$moduloId}", null, $tokenAdmin, $cab);
$porId = [];
foreach ($r['aulas'] ?? [] as $a) { $porId[(int)$a['id']] = $a; }
checar('a aula sabe em que disciplina esta', ($porId[$a1]['disciplina_id'] ?? 0) === $disc1);
checar('cada disciplina conta a ordem por conta propria (a B1 e a 1a dela)',
    (int)($porId[$b1]['ordem'] ?? 0) === 1, 'ordem=' . ($porId[$b1]['ordem'] ?? '?'));

// 🔒 A conferencia que impede aula pular de curso.
[$s, $r] = chamar('POST', '/aulas', [
    'modulo_id' => $moduloSemDisc, 'disciplina_id' => $disc1,
    'titulo' => 'intrusa', 'video' => $video,
], $tokenAdmin, $cab);
checar('🔒 disciplina de OUTRO modulo e recusada', $s === 400, "status {$s}");


// ------------------------------------------------------------
titulo('4. O CADEADO — a disciplina 2 nasce trancada');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
checar('o aluno abre o curso', $s === 200, "status {$s}");
$mod = moduloDaTrilha($r['modulos'] ?? [], $moduloId);
checar('o modulo 1 esta aberto', ($mod['liberado'] ?? false) === true);
checar('e ele traz as 2 disciplinas', count($mod['disciplinas'] ?? []) === 2,
    'vieram ' . count($mod['disciplinas'] ?? []));

$d1 = disciplinaDaTrilha($mod, $disc1);
$d2 = disciplinaDaTrilha($mod, $disc2);
checar('a disciplina 1 esta LIBERADA', ($d1['liberada'] ?? false) === true);
checar('a disciplina 2 esta TRANCADA', ($d2['liberada'] ?? true) === false);
checar('e o motivo cita a disciplina anterior pelo nome',
    stripos((string)($d2['motivo'] ?? ''), 'Anatomia') !== false, ($d2['motivo'] ?? ''));

// A aula de dentro tem que carregar o cadeado da disciplina dela.
$aulasDoModulo = [];
foreach ($mod['aulas'] ?? [] as $a) { $aulasDoModulo[(int)$a['id']] = $a; }
checar('a aula da disciplina 1 vem liberada', ($aulasDoModulo[$a1]['liberada'] ?? false) === true);
checar('a aula da disciplina 2 vem TRANCADA', ($aulasDoModulo[$b1]['liberada'] ?? true) === false);


// ------------------------------------------------------------
titulo('5. 🔒 O QUE IMPORTA: o SERVIDOR recusa, nao so a tela');
// ------------------------------------------------------------
// Esconder o link nao e seguranca. Aqui a gente pede a aula
// trancada DIRETO, como faria quem monta o endereco na mao.
[$s, $r] = chamar('GET', "/aluno/aulas/{$b1}", null, $tokenAluno);
checar('🔒 pedir a aula da disciplina trancada responde 423', $s === 423, "status {$s}");
checar('   e o recado fala em disciplina',
    stripos((string)($r['message'] ?? ''), 'disciplina') !== false, ($r['message'] ?? ''));
checar('🔒 e o video NAO vai junto na resposta',
    !isset($r['video_id']) && stripos((string)json_encode($r), 'M7lc1UVf') === false);

// E a de dentro da disciplina aberta, essa abre.
[$s, $r] = chamar('GET', "/aluno/aulas/{$a1}", null, $tokenAluno);
checar('a aula da disciplina aberta abre normalmente', $s === 200, "status {$s}");

// 🔒 Gravar progresso na aula trancada tambem nao pode: senao dava
// pra CONCLUIR a aula trancada e destravar a seguinte sem assistir.
[$s, $r] = chamar('POST', "/aluno/aulas/{$b1}/visto",
    ['segundos' => 600, 'posicao' => 600], $tokenAluno);
checar('🔒 gravar progresso na aula trancada responde 423', $s === 423, "status {$s}");
$gravou = (int)$pdo->query(
    "SELECT COUNT(*) FROM aula_progresso WHERE aula_id = {$b1} AND matricula = '9998'"
)->fetchColumn();
checar('   e nada foi gravado no banco', $gravou === 0, "linhas={$gravou}");


// ------------------------------------------------------------
titulo('6. Concluir a disciplina 1 DESTRAVA a 2');
// ------------------------------------------------------------
foreach ([$a1, $a2] as $aula) {
    concluirAula($pdo, $aula);
}

[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$mod = moduloDaTrilha($r['modulos'] ?? [], $moduloId);
$d1  = disciplinaDaTrilha($mod, $disc1);
$d2  = disciplinaDaTrilha($mod, $disc2);
checar('a disciplina 1 agora esta concluida', ($d1['concluida'] ?? false) === true,
    ($d1['aulas_feitas'] ?? '?') . ' de ' . ($d1['total_aulas'] ?? '?'));
checar('🔓 e a disciplina 2 ABRIU', ($d2['liberada'] ?? false) === true, ($d2['motivo'] ?? ''));
checar('   sem motivo de cadeado sobrando', ($d2['motivo'] ?? null) === null);

[$s, $r] = chamar('GET', "/aluno/aulas/{$b1}", null, $tokenAluno);
checar('🔓 e agora a aula dela abre de verdade (o video sai)',
    $s === 200 && !empty($r['video_id']), "status {$s}");


// ------------------------------------------------------------
titulo('7. Disciplina VAZIA nao prende ninguem');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/disciplinas', [
    'modulo_id' => $moduloId, 'titulo' => 'Disciplina ainda sem aula',
], $tokenAdmin, $cab);
$disc3 = (int)($r['id'] ?? 0);
[$s, $r] = chamar('POST', '/disciplinas', [
    'modulo_id' => $moduloId, 'titulo' => 'Vem depois da vazia',
], $tokenAdmin, $cab);
$disc4 = (int)($r['id'] ?? 0);

[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$mod = moduloDaTrilha($r['modulos'] ?? [], $moduloId);
checar('a disciplina vazia conta como concluida',
    (disciplinaDaTrilha($mod, $disc3)['concluida'] ?? false) === true);
checar('🔓 e por isso NAO tranca a de depois dela',
    (disciplinaDaTrilha($mod, $disc4)['liberada'] ?? false) === true,
    'motivo: ' . (disciplinaDaTrilha($mod, $disc4)['motivo'] ?? ''));


// ------------------------------------------------------------
titulo('8. REGRESSAO — modulo SEM disciplina continua como antes');
// ------------------------------------------------------------
// Este e o caso de TODO o conteudo cadastrado antes de 29/08/2026.
$solta1 = criarAula($moduloSemDisc, null, 'Solta 1', $tokenAdmin, $cab);
$solta2 = criarAula($moduloSemDisc, null, 'Solta 2', $tokenAdmin, $cab);
checar('cria 2 aulas soltas, sem disciplina', $solta1 > 0 && $solta2 > 0);

[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$mod2 = moduloDaTrilha($r['modulos'] ?? [], $moduloSemDisc);
checar('o modulo sem disciplina vem com a lista vazia de disciplinas',
    ($mod2['disciplinas'] ?? null) === []);
checar('mas as aulas dele estao la', count($mod2['aulas'] ?? []) === 2);

// Ele so abre depois do modulo 1, que ainda nao acabou (falta a B1).
checar('o modulo 2 ainda esta trancado (o cadeado de modulo nao mudou)',
    ($mod2['liberado'] ?? true) === false, ($mod2['motivo'] ?? ''));

// Termina o modulo 1 e o 2 abre — com as aulas soltas livres.
concluirAula($pdo, $b1);
[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$mod2 = moduloDaTrilha($r['modulos'] ?? [], $moduloSemDisc);
checar('🔓 concluido o modulo 1, o modulo 2 abre', ($mod2['liberado'] ?? false) === true);
$todasLivres = true;
foreach ($mod2['aulas'] ?? [] as $a) { if (!$a['liberada']) { $todasLivres = false; } }
checar('   e TODAS as aulas soltas dele ficam livres de uma vez', $todasLivres);

[$s, $r] = chamar('GET', "/aluno/aulas/{$solta2}", null, $tokenAluno);
checar('   dando pra abrir a 2a sem ter visto a 1a (era assim antes, continua)',
    $s === 200, "status {$s}");


// ------------------------------------------------------------
titulo('8b. 🔑 DESATIVAR a disciplina NAO some com as aulas dela');
// ------------------------------------------------------------
// Este e o teste de um erro que NAO daria tela vermelha: as aulas
// da disciplina desativada simplesmente sumiriam da trilha, e a
// contagem do modulo passaria a mentir. E e tambem o caminho de
// VOLTA-ATRAS desta alteracao: desligando as disciplinas, tudo
// volta a ser aula solta e o sistema se comporta como antes.
$antesDeSumir = count($mod['aulas'] ?? []);

$pdo->prepare('UPDATE disciplinas SET ativo = 0 WHERE modulo_id = ?')->execute([$moduloId]);

[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$modOff = moduloDaTrilha($r['modulos'] ?? [], $moduloId);

checar('com as disciplinas desligadas, NENHUMA aula sumiu',
    count($modOff['aulas'] ?? []) === $antesDeSumir,
    'tinha ' . $antesDeSumir . ', ficou ' . count($modOff['aulas'] ?? []));
checar('   e a contagem do modulo continua certa',
    (int)($modOff['total_aulas'] ?? -1) === $antesDeSumir,
    'total_aulas=' . ($modOff['total_aulas'] ?? '?'));
checar('   o modulo volta a NAO ter disciplina nenhuma',
    ($modOff['disciplinas'] ?? null) === []);
$todasLivresOff = true;
foreach ($modOff['aulas'] ?? [] as $a) { if (!$a['liberada']) { $todasLivresOff = false; } }
checar('🔓    e todas voltam a seguir so o cadeado do modulo (como antes da alteracao)',
    $todasLivresOff);

// Liga de novo pra seguir o teste de onde estava.
$pdo->prepare('UPDATE disciplinas SET ativo = 1 WHERE modulo_id = ?')->execute([$moduloId]);


// ------------------------------------------------------------
titulo('8c. ORGANIZAR — o arrastar da tela');
// ------------------------------------------------------------
// Uma rota so recebe a organizacao inteira do modulo. E o que
// permite arrastar aula entre disciplinas e mudar a ordem das
// disciplinas sem 20 idas ao servidor.

// Estado de partida: disc1 tem a1 e a2; disc2 foi apagada na
// secao 9? NAO — a secao 9 vem depois. Aqui disc2 ainda existe
// com a b1 dentro (ela voltou pra la na secao 6).
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/organizar", [
    // Inverte a ordem das disciplinas E move a aula a2 da
    // disciplina 1 para a disciplina 2.
    'disciplinas' => [
        ['id' => $disc2, 'aulas' => [$b1, $a2]],
        ['id' => $disc1, 'aulas' => [$a1]],
    ],
    'soltas' => [],
], $tokenAdmin, $cab);
checar('a rota de organizar responde 200', $s === 200, "status {$s}");

[$s, $r] = chamar('GET', "/disciplinas?modulo_id={$moduloId}", null, $tokenAdmin, $cab);
$ordemAgora = array_map(fn($d) => (int)$d['id'], $r['disciplinas'] ?? []);
checar('as disciplinas trocaram de lugar (a 2 virou a 1a)',
    ($ordemAgora[0] ?? 0) === $disc2, implode(',', $ordemAgora));

$daAula = $pdo->query("SELECT disciplina_id, ordem FROM aulas WHERE id = {$a2}")->fetch(PDO::FETCH_ASSOC);
checar('a aula arrastada mudou de disciplina', (int)$daAula['disciplina_id'] === $disc2,
    'disciplina_id=' . $daAula['disciplina_id']);
checar('   e ficou na posicao 2 do destino', (int)$daAula['ordem'] === 2, 'ordem=' . $daAula['ordem']);

// 🔒 As travas da rota.
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/organizar", [
    'disciplinas' => [['id' => $disc1, 'aulas' => [$solta1]]],   // aula de OUTRO modulo
    'soltas' => [],
], $tokenAdmin, $cab);
$intrusa = $pdo->query("SELECT disciplina_id FROM aulas WHERE id = {$solta1}")->fetchColumn();
checar('🔒 aula de OUTRO modulo e ignorada, nao muda de dono', $intrusa === null,
    'disciplina_id=' . var_export($intrusa, true));

// 🔒 A mesma aula mandada em duas disciplinas: vale a primeira.
chamar('PUT', "/modulos/{$moduloId}/organizar", [
    'disciplinas' => [
        ['id' => $disc1, 'aulas' => [$a1, $a2]],
        ['id' => $disc2, 'aulas' => [$a2, $b1]],   // a2 repetida de proposito
    ],
    'soltas' => [],
], $tokenAdmin, $cab);
$ondeFicou = (int)$pdo->query("SELECT disciplina_id FROM aulas WHERE id = {$a2}")->fetchColumn();
checar('🔒 aula repetida em duas disciplinas fica na PRIMEIRA (nao some)',
    $ondeFicou === $disc1, "ficou em {$ondeFicou}");

// 🔒 Modulo de outra unidade nao se organiza.
[$s] = chamar('PUT', "/modulos/{$moduloId}/organizar", ['disciplinas' => []], $tokenAdmin, ['X-Unidade-Id' => '2']);
checar('🔒 admin de outra unidade nao organiza este modulo', $s === 404, "status {$s}");

// Tirar uma aula da disciplina arrastando pra fora.
chamar('PUT', "/modulos/{$moduloId}/organizar", [
    'disciplinas' => [['id' => $disc1, 'aulas' => [$a1]], ['id' => $disc2, 'aulas' => [$b1]]],
    'soltas' => [$a2],
], $tokenAdmin, $cab);
$virouSolta = $pdo->query("SELECT disciplina_id FROM aulas WHERE id = {$a2}")->fetchColumn();
checar('arrastar pra fora deixa a aula solta no modulo', $virouSolta === null,
    'disciplina_id=' . var_export($virouSolta, true));

// E o aluno enxerga a mudanca na hora.
[$s, $r] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$modOrg = moduloDaTrilha($r['modulos'] ?? [], $moduloId);
// 4 e nao 2: alem de disc1 e disc2, a secao 7 criou duas
// disciplinas VAZIAS neste mesmo modulo. Elas nao foram citadas
// no organizar e continuam existindo — e e isso que tem que
// acontecer: organizar nao apaga o que nao foi mencionado.
checar('o aluno ve a nova organizacao (as 4 disciplinas do modulo)',
    count($modOrg['disciplinas'] ?? []) === 4, 'vieram ' . count($modOrg['disciplinas'] ?? []));
$totalNaTrilha = count($modOrg['aulas'] ?? []);
checar('   e nenhuma aula se perdeu no caminho', $totalNaTrilha === 3, "veio {$totalNaTrilha}");

// Devolve tudo pro lugar pra secao 9 continuar valendo.
chamar('PUT', "/modulos/{$moduloId}/organizar", [
    'disciplinas' => [['id' => $disc1, 'aulas' => [$a1, $a2]], ['id' => $disc2, 'aulas' => [$b1]]],
    'soltas' => [],
], $tokenAdmin, $cab);


// ------------------------------------------------------------
titulo('9. Apagar a disciplina NAO apaga as aulas dela');
// ------------------------------------------------------------
[$s, $r] = chamar('DELETE', "/disciplinas/{$disc2}", [], $tokenAdmin, $cab);
checar('o super apaga a disciplina', $s === 200, "status {$s}");
checar('e a resposta avisa quantas aulas voltaram a ser soltas',
    (int)($r['aulas_soltas'] ?? 0) === 1, ($r['aulas_soltas'] ?? '?') . '');

$aindaExiste = (int)$pdo->query("SELECT COUNT(*) FROM aulas WHERE id = {$b1}")->fetchColumn();
checar('🔑 a aula CONTINUA existindo', $aindaExiste === 1);
$semDisciplina = $pdo->query("SELECT disciplina_id FROM aulas WHERE id = {$b1}")->fetchColumn();
checar('   e virou aula solta do modulo', $semDisciplina === null,
    'disciplina_id=' . var_export($semDisciplina, true));

$progresso = (int)$pdo->query(
    "SELECT COUNT(*) FROM aula_progresso WHERE aula_id = {$b1} AND matricula = '9998'"
)->fetchColumn();
checar('   e o progresso do aluno nela tambem ficou', $progresso === 1);


// ------------------------------------------------------------
echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSOU: {$ok}\n";
if ($falhas) {
    echo 'FALHOU: ' . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
} else {
    echo "FALHOU: 0 — tudo certo.\n";
}

// ------------------------------------------------------------
// LIMPEZA — o curso de teste sai inteiro, e o ON DELETE CASCADE
// leva modulos, disciplinas, aulas e progresso junto.
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$pdo->prepare("DELETE FROM aula_progresso WHERE matricula = '9998'")->execute();
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-DISCIPLINAS'")->fetchColumn();
echo "\nLimpeza: curso de teste apagado" . ($sobrou === 0 ? ' (conferido).' : ' — ATENCAO, sobrou algo!') . "\n";
echo "O conteudo de verdade da escola nao foi tocado.\n";
