<?php
// ============================================================
// testar-exercicio-embaixo-da-aula.php
//
// Confere, contra a API RODANDO, a entrega de 03/09/2026:
// O EXERCICIO APARECE EMBAIXO DA AULA DELE.
//
// Pedido da direcao: "ajeitar como o exercicio fica posicionado
// dentro da disciplina — os exercicios abaixo de cada aula, para
// saber de qual exercicio e". Vale na tela do administrador E na
// do aluno.
//
// 🔒 O QUE ESTA BATERIA EXISTE PRA PEGAR — sao tres coisas, e
// nenhuma delas da tela vermelha quando quebra:
//
//   1. A ORDEM. A aba Exercicios do aluno agrupa por aula, e a
//      ordem tem que ser a MESMA da trilha (disciplinas na ordem,
//      aulas soltas no fim, revisao do modulo por ultimo).
//      🪤 O ORDER BY do SQL nao da conta: ele ordena por e.id, e o
//      id do exercicio nao tem relacao nenhuma com a ordem das
//      aulas — basta o professor criar o exercicio da aula 5 antes
//      do da aula 2. Por isso este teste cria os exercicios FORA
//      DE ORDEM DE PROPOSITO. Se a ordenacao voltar a sair do id,
//      a tela mostra os exercicios embaralhados dentro do modulo e
//      ninguem recebe erro nenhum.
//
//   2. O NOME DA AULA. Sem o campo 'aula' na resposta, a aba volta
//      a ser uma lista de titulos parecidos sem dono — que e
//      exatamente a queixa que originou esta entrega.
//
//   3. O 'pode_refazer' NA TRILHA. Agora que da pra clicar no
//      exercicio direto da trilha, quem ja gastou as tentativas
//      precisa ver a linha TRAVADA. Sem este campo a tela oferece
//      o clique e o aluno leva um 409 seco na cara.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-exercicio-embaixo-da-aula.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-EX-NA-AULA) e leva tudo embora
// no fim. Nao encosta em conteudo de verdade da escola.
// ============================================================

$RAIZ = 'C:/Users/Aluno - 36/OneDrive/Desktop/ETP-EAD';
require $RAIZ . '/backend/lib/Http.php';
require $RAIZ . '/backend/lib/Database.php';
require $RAIZ . '/backend/lib/Jwt.php';

const API = 'http://localhost:8000/api';
const MATRICULA = '9993';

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

function novoExercicio(string $tokenAdmin, array $cab, int $moduloId, ?int $aulaId, string $titulo): int
{
    $corpo = ['modulo_id' => $moduloId, 'titulo' => $titulo, 'sorteio_qtd' => 0];
    if ($aulaId !== null) { $corpo['aula_id'] = $aulaId; }

    [$s, $r] = chamar('POST', '/exercicios', $corpo, $tokenAdmin, $cab);
    $id = (int)($r['id'] ?? 0);
    if ($id <= 0) { exit("\nNao consegui criar o exercicio '{$titulo}' (status {$s}).\n"); }

    chamar('PUT', "/exercicios/{$id}/questoes", ['questoes' => [[
        'enunciado'    => 'Quanto e 2 x 2?',
        'peso'         => 1,
        'alternativas' => [
            ['texto' => '4', 'correta' => true],
            ['texto' => '5', 'correta' => false],
        ],
    ]]], $tokenAdmin, $cab);

    return $id;
}

/** As respostas de um exercicio (todas certas). */
function gabarito(PDO $pdo, int $exId): array
{
    $q = $pdo->prepare('SELECT id FROM questoes WHERE exercicio_id = ? AND ativo = 1 ORDER BY id');
    $q->execute([$exId]);
    $respostas = [];
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $qid) {
        $a = $pdo->prepare(
            'SELECT id FROM alternativas WHERE questao_id = ? AND correta = 1 ORDER BY id LIMIT 1'
        );
        $a->execute([$qid]);
        $respostas[(string)$qid] = (int)$a->fetchColumn();
    }
    return $respostas;
}

/** Os exercicios de um modulo, como a TRILHA (/aluno/curso) os manda. */
function exerciciosDaTrilha(string $token, int $moduloId): array
{
    [, $r] = chamar('GET', '/aluno/curso', null, $token);
    foreach ($r['modulos'] ?? [] as $m) {
        if ((int)$m['id'] === $moduloId) { return $m['exercicios'] ?? []; }
    }
    return [];
}

/** Um exercicio dentro da lista, pelo id. */
function acharPorId(array $lista, int $id): ?array
{
    foreach ($lista as $e) {
        if ((int)($e['id'] ?? 0) === $id) { return $e; }
    }
    return null;
}

echo "TESTE — O EXERCICIO EMBAIXO DA AULA (03/09/2026)\n";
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

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-EX-NA-AULA'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999993, 'ZZ-TESTE-EX-NA-AULA']);
$cursoId = (int)$pdo->lastInsertId();

// --- Modulo 1: COM disciplinas (o conteudo novo) ---
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, ativo) VALUES (?, 1, 1, ?, ?, 1)')
    ->execute([$cursoId, 'Modulo 1', 'Descricao do modulo 1']);
$modulo1 = (int)$pdo->lastInsertId();

// --- Modulo 2: SEM disciplina (o conteudo antigo, aulas soltas) ---
$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, ativo) VALUES (?, 2, 2, ?, ?, 1)')
    ->execute([$cursoId, 'Modulo 2', 'Descricao do modulo 2']);
$modulo2 = (int)$pdo->lastInsertId();

$novaDisciplina = $pdo->prepare(
    'INSERT INTO disciplinas (modulo_id, ordem, titulo, ativo) VALUES (?, ?, ?, 1)'
);
$novaDisciplina->execute([$modulo1, 1, 'Disciplina A']);
$discA = (int)$pdo->lastInsertId();
$novaDisciplina->execute([$modulo1, 2, 'Disciplina B']);
$discB = (int)$pdo->lastInsertId();

$novaAula = $pdo->prepare(
    'INSERT INTO aulas (modulo_id, disciplina_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
);
$novaAula->execute([$modulo1, $discA, 1, 'A1', 'youtube', 'M7lc1UVf-VE', 600]);
$a1 = (int)$pdo->lastInsertId();
$novaAula->execute([$modulo1, $discA, 2, 'A2', 'youtube', 'M7lc1UVf-VE', 600]);
$a2 = (int)$pdo->lastInsertId();
$novaAula->execute([$modulo1, $discB, 1, 'B1', 'youtube', 'M7lc1UVf-VE', 600]);
$b1 = (int)$pdo->lastInsertId();

// A aula solta do modulo antigo.
$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 1, ?, ?, ?, ?, 1)'
)->execute([$modulo2, 'C1', 'youtube', 'M7lc1UVf-VE', 600]);
$c1 = (int)$pdo->lastInsertId();

$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9993, 'matricula' => MATRICULA,
    'cursoId' => $cursoId,
    'user' => ['id' => 9993, 'nome' => 'Aluno Da Ordem', 'matricula' => MATRICULA,
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-EX-NA-AULA'],
]);

// ------------------------------------------------------------
// 🪤 OS EXERCICIOS NASCEM FORA DE ORDEM, DE PROPOSITO.
//
// A ordem de criacao (= a ordem dos ids) e:
//    B1, revisao, A2, A1, C1
// A ordem CERTA na tela e:
//    A1, A2, B1, revisao  (modulo 1) · C1 (modulo 2)
//
// Nenhuma das duas se parece com a outra. Se alguem trocar a
// ordenacao por "ORDER BY e.id", este teste acusa na hora — e sem
// esta inversao proposital ele passaria com o codigo errado.
// ------------------------------------------------------------
$exB1      = novoExercicio($tokenAdmin, $cab, $modulo1, $b1,  'Exercicio da B1');
$exRevisao = novoExercicio($tokenAdmin, $cab, $modulo1, null, 'Revisao do modulo 1');
$exA2      = novoExercicio($tokenAdmin, $cab, $modulo1, $a2,  'Exercicio da A2');
$exA1      = novoExercicio($tokenAdmin, $cab, $modulo1, $a1,  'Exercicio da A1');
$exC1      = novoExercicio($tokenAdmin, $cab, $modulo2, $c1,  'Exercicio da C1');

checar('os ids nasceram fora da ordem da tela (a armadilha esta armada)',
    $exB1 < $exRevisao && $exRevisao < $exA2 && $exA2 < $exA1,
    "B1={$exB1} rev={$exRevisao} A2={$exA2} A1={$exA1}");


// ------------------------------------------------------------
titulo('1. A TRILHA (/aluno/curso) diz de qual aula e cada exercicio');
// ------------------------------------------------------------
$naTrilha = exerciciosDaTrilha($tokenAluno, $modulo1);
checar('os 4 exercicios do modulo 1 chegam na trilha', count($naTrilha) === 4,
    'vieram ' . count($naTrilha));

$tA1 = acharPorId($naTrilha, $exA1);
$tRev = acharPorId($naTrilha, $exRevisao);

checar('o exercicio da A1 carrega o aula_id dela',
    ($tA1['aula_id'] ?? null) === $a1, json_encode($tA1['aula_id'] ?? null));
checar('a revisao do modulo vem com aula_id NULO',
    array_key_exists('aula_id', $tRev ?? []) && $tRev['aula_id'] === null,
    json_encode($tRev['aula_id'] ?? 'ausente'));

// 🔑 Os tres campos que a linha clicavel da trilha precisa. Sao
// conferidos pela CHAVE (array_key_exists) e nao pelo valor: com
// `?? false` um campo AUSENTE passaria por "false" e o teste diria
// que esta tudo bem com a resposta faltando pedaco.
checar('a trilha manda tentativas_max', array_key_exists('tentativas_max', $tA1 ?? []));
checar('a trilha manda minhas_tentativas', array_key_exists('minhas_tentativas', $tA1 ?? []));
checar('a trilha manda pode_refazer', array_key_exists('pode_refazer', $tA1 ?? []));

checar('quem nao respondeu nada PODE fazer', ($tA1['pode_refazer'] ?? null) === true);
checar('e conta zero tentativas', ($tA1['minhas_tentativas'] ?? null) === 0);


// ------------------------------------------------------------
titulo('2. 🔑 A ORDEM da aba Exercicios e a da TRILHA, nao a dos ids');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/aluno/exercicios', null, $tokenAluno);
checar('a aba Exercicios responde', $s === 200, "status {$s}");

$lista = $r['exercicios'] ?? [];
checar('os 5 exercicios do curso aparecem', count($lista) === 5, 'vieram ' . count($lista));

$ordemQueVeio = array_map(fn($e) => (int)$e['id'], $lista);
$ordemCerta   = [$exA1, $exA2, $exB1, $exRevisao, $exC1];

checar('🔑 A1 → A2 → B1 → revisao → (modulo 2) C1',
    $ordemQueVeio === $ordemCerta,
    'veio ' . implode(',', $ordemQueVeio) . ' | esperado ' . implode(',', $ordemCerta));

// A prova de que a ordem NAO e a dos ids: se fosse, a lista sairia
// exatamente ao contrario no comeco.
checar('e essa ordem nao e a dos ids (a armadilha nao passou)',
    $ordemQueVeio !== [$exB1, $exRevisao, $exA2, $exA1, $exC1]);

checar('a revisao do modulo 1 vem DEPOIS de todos os de aula dele',
    array_search($exRevisao, $ordemQueVeio, true) === 3,
    'posicao ' . array_search($exRevisao, $ordemQueVeio, true));


// ------------------------------------------------------------
titulo('3. O NOME da aula (e o da disciplina) vem junto');
// ------------------------------------------------------------
$porId = [];
foreach ($lista as $e) { $porId[(int)$e['id']] = $e; }

checar('o exercicio da A1 diz o nome da aula',
    ($porId[$exA1]['aula']['titulo'] ?? null) === 'A1',
    json_encode($porId[$exA1]['aula'] ?? null));
checar('e o id dela', ($porId[$exA1]['aula']['id'] ?? null) === $a1);
checar('e a DISCIPLINA a que ela pertence',
    ($porId[$exA1]['aula']['disciplina'] ?? null) === 'Disciplina A');

checar('a aula da outra disciplina traz a disciplina certa',
    ($porId[$exB1]['aula']['disciplina'] ?? null) === 'Disciplina B',
    json_encode($porId[$exB1]['aula'] ?? null));

// ⚠️ O conteudo ANTIGO nao pode quebrar: modulo sem disciplina
// nenhuma continua funcionando, e a tela nao escreve gaveta que
// nao existe.
checar('aula SOLTA (modulo sem disciplina) vem com disciplina NULA',
    array_key_exists('aula', $porId[$exC1])
    && $porId[$exC1]['aula'] !== null
    && $porId[$exC1]['aula']['disciplina'] === null,
    json_encode($porId[$exC1]['aula'] ?? 'ausente'));
checar('mas o NOME da aula solta vem normalmente',
    ($porId[$exC1]['aula']['titulo'] ?? null) === 'C1');

checar('a revisao do modulo vem com aula NULA (nao ha aula pra citar)',
    array_key_exists('aula', $porId[$exRevisao]) && $porId[$exRevisao]['aula'] === null,
    json_encode($porId[$exRevisao]['aula'] ?? 'ausente'));


// ------------------------------------------------------------
titulo('4. 🔒 Gastou as tentativas → a trilha manda NAO oferecer o clique');
// ------------------------------------------------------------
// Uma tentativa so, pra gastar rapido.
$pdo->prepare('UPDATE exercicios SET tentativas_max = 1 WHERE id = ?')->execute([$exA1]);

[$s] = chamar('GET', "/aluno/exercicios/{$exA1}", null, $tokenAluno);
checar('o exercicio da A1 abre na primeira vez', $s === 200, "status {$s}");

[$s] = chamar('POST', "/aluno/exercicios/{$exA1}/responder",
    ['respostas' => gabarito($pdo, $exA1)], $tokenAluno);
checar('e a resposta e aceita', $s === 200, "status {$s}");

$naTrilha = exerciciosDaTrilha($tokenAluno, $modulo1);
$tA1 = acharPorId($naTrilha, $exA1);

checar('🔒 agora a trilha diz pode_refazer = false',
    ($tA1['pode_refazer'] ?? null) === false, json_encode($tA1['pode_refazer'] ?? 'ausente'));
checar('e conta a tentativa usada', ($tA1['minhas_tentativas'] ?? null) === 1);
checar('e o limite que a tela vai escrever na linha',
    ($tA1['tentativas_max'] ?? null) === 1);
checar('e a nota dele ja vem junto (a linha mostra sem 2a chamada)',
    ($tA1['minha_melhor_nota'] ?? null) !== null);

// 🔑 A prova de que o campo nao e enfeite: sem ele a tela ofereceria
// o clique, e o clique acaba AQUI.
[$s] = chamar('GET', "/aluno/exercicios/{$exA1}", null, $tokenAluno);
checar('🔑 e o servidor realmente recusa abrir de novo (409)', $s === 409, "status {$s}");


// ------------------------------------------------------------
titulo('5. Regressao — o que NAO pode ter mudado');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', '/aluno/exercicios', null, $tokenAluno);
$lista = $r['exercicios'] ?? [];
$porId = [];
foreach ($lista as $e) { $porId[(int)$e['id']] = $e; }

checar('a aba continua trazendo os 5, na mesma ordem',
    array_map(fn($e) => (int)$e['id'], $lista) === $ordemCerta);

// Os campos antigos que a tela ja usava.
foreach (['titulo', 'nota_maxima', 'total_questoes', 'liberado', 'motivo',
          'minha_melhor_nota', 'minhas_tentativas', 'tentativas_max',
          'pode_refazer', 'aula_id', 'modulo'] as $campo) {
    checar("o campo antigo '{$campo}' continua na resposta",
        array_key_exists($campo, $porId[$exA1]));
}

checar('o resumo continua vindo', isset($r['resumo']['total'], $r['resumo']['pendentes']));
checar('e conta 1 respondido', ($r['resumo']['respondidos'] ?? null) === 1);

// 🔒 O exercicio do modulo TRANCADO aparece na aba (com cadeado) e
// NAO aparece na trilha — as duas coisas de sempre.
checar('🔒 o exercicio do modulo 2 (trancado) aparece na aba, com cadeado',
    ($porId[$exC1]['liberado'] ?? null) === false
    && !empty($porId[$exC1]['motivo']));

checar('🔒 e a trilha do modulo trancado NAO vaza exercicio nenhum',
    exerciciosDaTrilha($tokenAluno, $modulo2) === []);

// A trava por exercicio continua valendo: a A1 tem exercicio
// respondido agora, entao a A2 abriu.
[, $r2] = chamar('GET', '/aluno/curso', null, $tokenAluno);
$mapaAulas = [];
foreach ($r2['modulos'] ?? [] as $m) {
    foreach ($m['aulas'] ?? [] as $a) { $mapaAulas[(int)$a['id']] = $a; }
}
checar('a A2 abriu depois do exercicio da A1 respondido',
    ($mapaAulas[$a2]['liberada'] ?? null) === true);
checar('e a A1 nao acusa mais exercicio pendente',
    ($mapaAulas[$a1]['exercicio_pendente'] ?? null) === false);


// ------------------------------------------------------------
titulo('6. 🪤 A AULA DESATIVADA — o exercicio dela nao pode sumir');
// ------------------------------------------------------------
// O proprio aulas_excluir recomenda DESATIVAR em vez de apagar
// ("some do app do aluno e o historico continua la"). A aula sai da
// trilha, mas o exercicio dela continua no banco com o aula_id
// preenchido.
//
// 🔒 O RISCO QUE ESTA PARTE EXISTE PRA PEGAR: agora que a tela
// agrupa por aula, um exercicio assim nao tem aula onde aparecer.
// Se a resposta nao der jeito de distingui-lo, ele ou some da tela
// ou e apresentado como "revisao do modulo" — que e mentira.
$pdo->prepare('UPDATE aulas SET ativo = 0 WHERE id = ?')->execute([$b1]);

[, $r] = chamar('GET', '/aluno/exercicios', null, $tokenAluno);
$lista = $r['exercicios'] ?? [];
$porId = [];
foreach ($lista as $e) { $porId[(int)$e['id']] = $e; }

checar('o exercicio da aula desativada CONTINUA na aba (nao sumiu)',
    isset($porId[$exB1]));

// 🔑 As duas chaves juntas sao o que deixa a tela contar a verdade:
// tinha aula (aula_id), mas ela nao esta mais na trilha (aula null).
checar('🔑 ele guarda o aula_id (prova que TINHA aula)',
    ($porId[$exB1]['aula_id'] ?? null) === $b1);
checar('🔑 e vem com aula NULA (prova que ela saiu do ar)',
    array_key_exists('aula', $porId[$exB1]) && $porId[$exB1]['aula'] === null);

checar('e ele fica TRANCADO, com motivo escrito',
    ($porId[$exB1]['liberado'] ?? null) === false && !empty($porId[$exB1]['motivo']));

// E a revisao do modulo continua sendo a UNICA sem aula_id — e o
// que impede a tela de misturar as duas coisas.
checar('a revisao do modulo continua a unica com aula_id nulo',
    $porId[$exRevisao]['aula_id'] === null && $porId[$exB1]['aula_id'] !== null);

$naTrilha = exerciciosDaTrilha($tokenAluno, $modulo1);
checar('e a B1 saiu mesmo da trilha',
    acharPorId($naTrilha, $exB1) !== null
    && !in_array($b1, array_map(fn($a) => (int)$a['id'],
        (function () use ($tokenAluno, $modulo1) {
            [, $x] = chamar('GET', '/aluno/curso', null, $tokenAluno);
            foreach ($x['modulos'] ?? [] as $m) {
                if ((int)$m['id'] === $modulo1) { return $m['aulas'] ?? []; }
            }
            return [];
        })()), true));


// ------------------------------------------------------------
titulo('Limpeza');
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = $pdo->prepare('SELECT COUNT(*) FROM cursos WHERE id = ?');
$sobrou->execute([$cursoId]);
checar('curso de teste apagado', (int)$sobrou->fetchColumn() === 0);

echo "\n" . str_repeat('=', 62) . "\n";
if ($falhas) {
    echo "PASSOU: {$ok}\nFALHOU: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
    exit(1);
}
echo "PASSARAM: {$ok}\nNenhuma falha.\n";
