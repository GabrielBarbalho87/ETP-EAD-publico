<?php
// ============================================================
// testar-banco-de-questoes.php
//
// Confere, contra a API RODANDO, o banco de questões do módulo e
// o sorteio (pedido da direção em 19/08/2026).
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-banco-de-questoes.php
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

/** Monta N perguntas prontas para o banco. */
function perguntas(int $quantas, string $prefixo): array
{
    $lista = [];
    for ($i = 1; $i <= $quantas; $i++) {
        $lista[] = [
            'enunciado'    => "{$prefixo} {$i} - quanto e 2 x {$i}?",
            'assunto'      => $i % 2 === 0 ? 'Pares' : 'Impares',
            'peso'         => 1,
            'alternativas' => [
                ['texto' => (string)(2 * $i),     'correta' => true],
                ['texto' => (string)(2 * $i + 1), 'correta' => false],
                ['texto' => (string)(2 * $i + 2), 'correta' => false],
            ],
        ];
    }
    return $lista;
}

echo "TESTE — BANCO DE QUESTOES DO MODULO + SORTEIO\n";
echo str_repeat('=', 62) . "\n";

$pdo = Database::conn();

/**
 * Tira o limite de tentativas do exercicio (0 = sem limite).
 *
 * ⚠️ POR QUE ISSO EXISTE: desde 27/08/2026 todo exercicio novo nasce
 * com tentativas_max = 2 (Alteracao 4 da direcao). Esta bateria abre e
 * responde o MESMO exercicio muitas vezes de proposito, pra provar que
 * o sorteio nao repete pergunta — da 3a em diante levaria 409 e o teste
 * quebraria por causa de uma regra que NAO e o assunto dele.
 * Quem testa o limite de 2 e o testar-limite-tentativas.php.
 */
function semLimite(PDO $pdo, int $exercicioId): void
{
    $pdo->prepare('UPDATE exercicios SET tentativas_max = 0 WHERE id = ?')->execute([$exercicioId]);
}

// ------------------------------------------------------------
titulo('Preparacao — login de admin e escolha do modulo');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/auth/login', ['tipo' => 'admin', 'usuario' => 'admin', 'senha' => 'SENHA_DE_TESTE']);
checar('login do super-admin', $s === 200 && !empty($r['token']), "status {$s}");
$tokenAdmin = $r['token'] ?? '';
if ($tokenAdmin === '') { exit("\nSem token de admin, nao da pra seguir.\n"); }

// ⚠️ O TESTE CRIA O PROPRIO CURSO E O PROPRIO MODULO.
//
// Antes ele pegava "o primeiro modulo da unidade 1" e limpava o
// banco de questoes dele — e esse modulo era conteudo DE VERDADE
// da escola. Rodar o teste apagaria as perguntas que alguem tinha
// acabado de cadastrar. Agora ele trabalha num canto so dele e
// leva tudo embora no fim.
$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-AUTOMATICO'");
$pdo->prepare(
    'INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)'
)->execute([999999, 'ZZ-TESTE-AUTOMATICO']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 1, 1, ?, 1)'
)->execute([$cursoId, 'Modulo de teste']);
$moduloId = (int)$pdo->lastInsertId();

// Um segundo modulo, pra conferir a trava (ele nasce TRANCADO
// porque o primeiro nao foi concluido).
$pdo->prepare(
    'INSERT INTO modulos (curso_id, numero, ordem, titulo, ativo) VALUES (?, 2, 2, ?, 1)'
)->execute([$cursoId, 'Modulo trancado de teste']);

$modulo = ['titulo' => 'Modulo de teste', 'curso_nome' => 'ZZ-TESTE-AUTOMATICO'];
echo "  curso {$cursoId} / modulo {$moduloId} — criados so para este teste\n";

// ⚠️ O modulo 1 precisa ter UMA AULA pra trava do modulo 2 valer:
// modulo vazio conta como concluido (decisao de projeto), e ai o
// modulo 2 abriria e o teste da trava passaria por engano.
// DUAS aulas, porque o banco e por aula: precisamos provar que o
// exercicio da aula 1 nao pega pergunta da aula 2.
$aulaIds = [];
foreach ([1 => 'Aula um', 2 => 'Aula dois'] as $ordem => $tituloAula) {
    $pdo->prepare(
        'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    )->execute([$moduloId, $ordem, $tituloAula, 'youtube', 'M7lc1UVf-VE', 600]);
    $aulaIds[$ordem] = (int)$pdo->lastInsertId();
}
$aula1 = $aulaIds[1];
$aula2 = $aulaIds[2];

$cab = ['X-Unidade-Id' => '1'];

// Cracha do aluno de teste (matricula 9999, o mesmo do dev).
$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9999, 'matricula' => '9999',
    'cursoId' => $cursoId,
    'user' => ['id' => 9999, 'nome' => 'Rafael Lima dos Santos', 'matricula' => '9999',
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => $modulo['curso_nome']],
]);

// (Nao precisa limpar nada: o curso acabou de nascer vazio.)


// ------------------------------------------------------------
titulo('1. Salvar o banco de questoes do modulo');
// ------------------------------------------------------------
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => perguntas(12, 'P')], $tokenAdmin, $cab);
checar('PUT /modulos/{id}/banco com 12 perguntas', $s === 200, "status {$s} " . substr(json_encode($r), 0, 160));
checar('devolveu prontas = 12', ($r['prontas'] ?? 0) === 12, 'prontas=' . ($r['prontas'] ?? '?'));

[$s, $r] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
checar('GET devolve as 12 perguntas', $s === 200 && count($r['questoes'] ?? []) === 12, 'status ' . $s);
checar('a visao do professor TEM o gabarito',
    isset($r['questoes'][0]['alternativas'][0]['correta']));
checar('o assunto foi guardado', ($r['questoes'][0]['assunto'] ?? '') === 'Impares',
    'assunto=' . ($r['questoes'][0]['assunto'] ?? 'null'));

$idsDoBanco = array_column($r['questoes'], 'id');

// Editar mantendo os ids (a regra que protege o historico da turma)
$editada = $r['questoes'];
$editada[0]['enunciado'] = 'P 1 - quanto e 2 x 1? (corrigido)';
[$s, $r2] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $editada], $tokenAdmin, $cab);
[$s, $r3] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
checar('editar o enunciado NAO troca os ids das perguntas',
    array_column($r3['questoes'], 'id') === $idsDoBanco);


// ------------------------------------------------------------
titulo('2. Conferencias que o cadastro tem que recusar');
// ------------------------------------------------------------
$ruim = perguntas(1, 'X');
$ruim[0]['alternativas'][1]['correta'] = true;   // duas certas
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $ruim], $tokenAdmin, $cab);
checar('recusa pergunta com DUAS respostas certas', $s === 400, "status {$s}");

$ruim = perguntas(1, 'X');
$ruim[0]['alternativas'][0]['correta'] = false;  // nenhuma certa
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $ruim], $tokenAdmin, $cab);
checar('recusa pergunta SEM resposta certa', $s === 400, "status {$s}");

$ruim = perguntas(1, 'X');
array_splice($ruim[0]['alternativas'], 1);       // so uma alternativa
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $ruim], $tokenAdmin, $cab);
checar('recusa pergunta com UMA alternativa so', $s === 400, "status {$s}");

[$s, $r] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
checar('depois das recusas o banco continua com 12 (nao gravou pela metade)',
    count($r['questoes'] ?? []) === 12, 'tem ' . count($r['questoes'] ?? []));


// ------------------------------------------------------------
titulo('3. Porteiro — o banco e da unidade');
// ------------------------------------------------------------
// ⚠️ ATÉ 27/08/2026 este trecho pegava o crachá fazendo login de
// verdade. Não dá mais: o EAD perdeu o login próprio, e o que
// sobrou (/auth/login) só abre pro super — a coordenação de
// Candeias, que é o que interessa aqui, é recusada com 403.
//
// A saída NÃO é pular o teste: ele confere que uma unidade não
// enxerga o conteúdo da outra, que é das paredes mais importantes
// do sistema. Então o crachá é assinado direto, com a mesma chave
// que a entrada pelo Minhas Apostilas usaria. O que está sendo
// testado é o PORTEIRO DO CONTEÚDO, não como a pessoa entrou.
$candeias = $pdo->prepare(
    "SELECT u.id, u.nome, u.usuario, u.role, u.unidade_id
       FROM usuarios u WHERE u.usuario = 'admin_candeias' AND u.ativo = 1"
);
$candeias->execute();
$adm = $candeias->fetch();

if ($adm) {
    $tokenCandeias = Jwt::encode([
        'role'      => 'admin',
        'adminId'   => (int)$adm['id'],
        'adminRole' => $adm['role'],
        'unidadeId' => (int)$adm['unidade_id'],
        'user'      => [
            'id' => (int)$adm['id'], 'nome' => $adm['nome'], 'usuario' => $adm['usuario'],
            'role' => 'admin', 'adminRole' => $adm['role'],
        ],
    ]);
    [$s2] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenCandeias);
    checar('admin de Candeias NAO ve o banco de Vitoria (404)', $s2 === 404, "status {$s2}");
    [$s3] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => perguntas(1, 'INVASAO')], $tokenCandeias);
    checar('admin de Candeias NAO grava no banco de Vitoria (404)', $s3 === 404, "status {$s3}");
} else {
    echo "  (pulado: conta admin_candeias nao existe neste banco)\n";
}
unset($adm);

[$s] = chamar('GET', "/modulos/{$moduloId}/banco");
checar('sem cracha nenhum o banco responde 401', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('4. Criar o exercicio que SORTEIA 4 do banco');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id'   => $moduloId,
    'titulo'      => 'TESTE-SORTEIO',
    'enunciado'   => 'Sorteia 4 perguntas do banco.',
    'nota_maxima' => 10,
    'sorteio_qtd' => 4,
], $tokenAdmin, $cab);
checar('cria exercicio com sorteio_qtd = 4', $s === 201 && !empty($r['id']), "status {$s}");
$exSorteio = (int)($r['id'] ?? 0);
semLimite($pdo, $exSorteio);

[$s, $r] = chamar('GET', "/exercicios/{$exSorteio}", null, $tokenAdmin, $cab);
checar('o exercicio devolve sorteio_qtd = 4', ($r['sorteio_qtd'] ?? 0) === 4);
checar('o exercicio sabe o tamanho do banco (12)', ($r['total_no_banco'] ?? 0) === 12,
    'total_no_banco=' . ($r['total_no_banco'] ?? '?'));
checar('embaralhar_alternativas vem ligado por padrao', ($r['embaralhar_alternativas'] ?? false) === true);


// ------------------------------------------------------------
titulo('5. O aluno abre — o sorteio funciona');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
checar('o aluno abre o exercicio sorteado', $s === 200, "status {$s} " . substr(json_encode($r), 0, 200));
checar('caem exatamente 4 perguntas', count($r['questoes'] ?? []) === 4,
    'caiu ' . count($r['questoes'] ?? []));
checar('a tela sabe que e sorteado', ($r['sorteado'] ?? false) === true);

$prova1 = array_column($r['questoes'] ?? [], 'id');
$bruto1 = json_encode($r);
checar('as 4 perguntas sao do banco do modulo', count(array_diff($prova1, $idsDoBanco)) === 0);
checar('nao caiu pergunta repetida na mesma prova', count(array_unique($prova1)) === 4);

// 🔒 A regra de ouro
checar('a resposta NAO contem a palavra "correta"', stripos($bruto1, 'correta') === false);
$chaves = array_keys($r['questoes'][0]['alternativas'][0]);
sort($chaves);
checar('cada alternativa tem so id e texto', $chaves === ['id', 'texto'], implode(',', $chaves));

// Atualizar a pagina NAO pode trocar a prova
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
$prova1b = array_column($r['questoes'] ?? [], 'id');
checar('ATUALIZAR A PAGINA devolve as MESMAS 4 perguntas', $prova1b === $prova1,
    implode(',', $prova1) . ' vs ' . implode(',', $prova1b));

// Nasceu uma tentativa em aberto, e ela nao conta como respondida
$abertas = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NULL"
)->fetchColumn();
checar('existe 1 prova em aberto (e so 1)', $abertas === 1, "abertas={$abertas}");
checar('a prova aberta NAO conta como tentativa feita',
    ($r['meu_historico']['tentativas'] ?? -1) === 0);


// ------------------------------------------------------------
titulo('6. Embaralhar as alternativas');
// ------------------------------------------------------------
$ordens = [];
for ($i = 0; $i < 8; $i++) {
    [$s, $rr] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
    foreach ($rr['questoes'] as $q) {
        if ($q['id'] === $prova1[0]) {
            $ordens[] = implode('-', array_column($q['alternativas'], 'id'));
        }
    }
}
checar('a ordem das alternativas MUDA entre aberturas', count(array_unique($ordens)) > 1,
    'ordens vistas: ' . count(array_unique($ordens)));
checar('mas as alternativas continuam sendo as mesmas',
    count(array_unique(array_map(fn($o) => implode('-', ((fn($a) => (sort($a) ? $a : $a))(explode('-', $o)))), $ordens))) === 1);


// ------------------------------------------------------------
titulo('7. Responder — a correcao cobra o que caiu');
// ------------------------------------------------------------
// Gabarito real, direto do banco de dados (o aluno nunca ve isto).
function gabarito(PDO $pdo, array $questaoIds): array
{
    $vaga = implode(',', array_fill(0, count($questaoIds), '?'));
    $st = $pdo->prepare("SELECT questao_id, id FROM alternativas WHERE correta = 1 AND questao_id IN ({$vaga})");
    $st->execute($questaoIds);
    $g = [];
    foreach ($st->fetchAll() as $l) { $g[(int)$l['questao_id']] = (int)$l['id']; }
    return $g;
}

[$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
$prova = array_column($r['questoes'], 'id');
$g     = gabarito($pdo, $prova);

[$s, $r] = chamar('POST', "/aluno/exercicios/{$exSorteio}/responder", ['respostas' => $g], $tokenAluno);
checar('responder tudo certo da nota 10', $s === 200 && (float)($r['nota'] ?? 0) === 10.0,
    "status {$s} nota " . ($r['nota'] ?? '?'));
checar('a devolutiva tem as 4 perguntas que cairam', count($r['questoes'] ?? []) === 4);
checar('a devolutiva e das perguntas certas',
    array_column($r['questoes'], 'questao_id') === $prova);

$abertas = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NULL"
)->fetchColumn();
checar('depois de enviar nao sobra prova em aberto', $abertas === 0, "abertas={$abertas}");

$linhas = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NOT NULL"
)->fetchColumn();
checar('gravou 1 tentativa (nao duas)', $linhas === 1, "linhas={$linhas}");


// ------------------------------------------------------------
titulo('8. O SORTEIO PRIORIZA O QUE ELE AINDA NAO VIU');
// ------------------------------------------------------------
// O banco tem 12, cada prova leva 4. Em 3 provas ele tem que ter
// visto as 12, SEM repetir nenhuma. Esse e o coracao do pedido.
$vistas = $prova;
for ($rodada = 2; $rodada <= 3; $rodada++) {
    [$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
    $p = array_column($r['questoes'], 'id');
    checar("rodada {$rodada}: nenhuma pergunta ja vista voltou",
        count(array_intersect($p, $vistas)) === 0,
        'repetiu ' . implode(',', array_intersect($p, $vistas)));
    $vistas = array_merge($vistas, $p);
    chamar('POST', "/aluno/exercicios/{$exSorteio}/responder",
        ['respostas' => gabarito($pdo, $p)], $tokenAluno);
}
checar('em 3 rodadas ele viu as 12 perguntas do banco',
    count(array_unique($vistas)) === 12, 'viu ' . count(array_unique($vistas)));

// 4a rodada: o banco acabou, agora pode repetir — mas nao pode dar erro.
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
checar('4a rodada (banco esgotado) continua entregando 4 perguntas',
    $s === 200 && count($r['questoes'] ?? []) === 4, "status {$s}");


// ------------------------------------------------------------
titulo('9. Fraudes');
// ------------------------------------------------------------
$prova = array_column($r['questoes'], 'id');
$g     = gabarito($pdo, $prova);

// Mandar a nota no corpo
[$s, $rf] = chamar('POST', "/aluno/exercicios/{$exSorteio}/responder",
    ['respostas' => [], 'nota' => 10], $tokenAluno);
checar('mandar "nota: 10" no corpo nao cola (o servidor recalcula)',
    $s === 200 && (float)($rf['nota'] ?? -1) === 0.0, 'nota ' . ($rf['nota'] ?? '?'));

// Responder pergunta que NAO caiu pra ele
$foraDaProva = array_values(array_diff($idsDoBanco, $prova));
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
$prova = array_column($r['questoes'], 'id');
$foraDaProva = array_values(array_diff($idsDoBanco, $prova));
$respostasFora = gabarito($pdo, $foraDaProva);
[$s, $rf] = chamar('POST', "/aluno/exercicios/{$exSorteio}/responder",
    ['respostas' => $respostasFora], $tokenAluno);
checar('acertar perguntas que NAO cairam pra ele da nota 0',
    $s === 200 && (float)($rf['nota'] ?? -1) === 0.0, 'nota ' . ($rf['nota'] ?? '?'));
checar('a correcao so olhou as 4 que cairam', count($rf['questoes'] ?? []) === 4);

// Enviar sem ter aberto (prova expirada)
$pdo->exec("DELETE FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NULL");
[$s, $rf] = chamar('POST', "/aluno/exercicios/{$exSorteio}/responder",
    ['respostas' => $g], $tokenAluno);
checar('enviar sem prova aberta responde 409 (mande abrir de novo)', $s === 409, "status {$s}");

// Aluno de outra unidade / sem cracha
[$s] = chamar('GET', "/aluno/exercicios/{$exSorteio}");
checar('sem cracha o exercicio responde 401', $s === 401, "status {$s}");


// ------------------------------------------------------------
titulo('10. Notas da turma com sorteio');
// ------------------------------------------------------------
[$s, $r] = chamar('GET', "/exercicios/{$exSorteio}/notas", null, $tokenAdmin, $cab);
checar('a tela de notas abre', $s === 200, "status {$s}");
checar('o exercicio se declara sorteado', ($r['exercicio']['sorteado'] ?? false) === true);
checar('o aluno aparece na lista da turma', count($r['alunos'] ?? []) === 1,
    'alunos=' . count($r['alunos'] ?? []));
// 📌 01/09/2026c — AQUI HAVIA 3 CONFERENCIAS DO "ONDE A TURMA
// ERROU" (as perguntas que cairam, o "recebeu", a taxa de acerto).
// Ela pediu a retirada do quadro, e o servidor deixou de calcular.
//
// 🪤 E VALE GUARDAR COMO ELAS SE COMPORTARAM QUANDO O CAMPO SUMIU:
// das 3, so UMA acusou. As outras duas PASSARAM NO VAZIO — uma
// fazia `foreach ($r['questoes'] ?? [])` sobre nada e nunca entrava
// no corpo; a outra comparava `(... ?? 0) >= (... ?? 0)`, ou seja,
// 0 >= 0. Sao dois testes que diriam "tudo certo" com a rota
// devolvendo lixo. Mesma familia da armadilha do `??` que ja custou
// rodadas aqui: **conferir a CHAVE com array_key_exists, nunca o
// valor com `??`**.
checar('🔥 o "onde a turma errou" saiu: a chave "questoes" nao existe mais',
    !array_key_exists('questoes', $r));
checar('  mas a lista de alunos continua inteira',
    isset($r['alunos']) && count($r['alunos']) === 1);
checar('  e o exercicio continua se declarando sorteado',
    ($r['exercicio']['sorteado'] ?? false) === true);


// ------------------------------------------------------------
titulo('11. Aposentar pergunta sem perder o historico da turma');
// ------------------------------------------------------------
$notaAntes = $pdo->query(
    "SELECT nota FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NOT NULL ORDER BY id LIMIT 1"
)->fetchColumn();
$tentativasAntes = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NOT NULL"
)->fetchColumn();

// O professor tira a primeira pergunta da lista (ela ja foi respondida).
[$s, $r] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
$restantes = $r['questoes'];
$removida  = array_shift($restantes);
[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $restantes], $tokenAdmin, $cab);
checar('salvar sem ela funciona', $s === 200, "status {$s}");

$aindaExiste = (int)$pdo->query("SELECT COUNT(*) FROM questoes WHERE id = {$removida['id']}")->fetchColumn();
$ativa       = (int)$pdo->query("SELECT ativo FROM questoes WHERE id = {$removida['id']}")->fetchColumn();
checar('a pergunta respondida NAO foi apagada', $aindaExiste === 1);
checar('ela foi APOSENTADA (ativo = 0)', $ativa === 0, "ativo={$ativa}");

$tentativasDepois = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NOT NULL"
)->fetchColumn();
$notaDepois = $pdo->query(
    "SELECT nota FROM tentativas WHERE exercicio_id = {$exSorteio} AND enviada_em IS NOT NULL ORDER BY id LIMIT 1"
)->fetchColumn();
checar('nenhuma tentativa da turma sumiu', $tentativasDepois === $tentativasAntes,
    "{$tentativasAntes} -> {$tentativasDepois}");
checar('a nota que o aluno ja tinha nao mudou sozinha', (float)$notaDepois === (float)$notaAntes,
    "{$notaAntes} -> {$notaDepois}");

[$s, $r] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
checar('a aposentada nao volta pra tela de edicao', count($r['questoes']) === 11,
    'tem ' . count($r['questoes']));
checar('o banco disponivel caiu pra 11', ($r['prontas'] ?? 0) === 11, 'prontas=' . ($r['prontas'] ?? '?'));

// E ela nao pode mais cair no sorteio.
$caiuDenovo = false;
for ($i = 0; $i < 6; $i++) {
    [$s, $rr] = chamar('GET', "/aluno/exercicios/{$exSorteio}", null, $tokenAluno);
    if (in_array($removida['id'], array_column($rr['questoes'] ?? [], 'id'), true)) { $caiuDenovo = true; }
    chamar('POST', "/aluno/exercicios/{$exSorteio}/responder", ['respostas' => []], $tokenAluno);
}
checar('a pergunta aposentada nunca mais e sorteada', $caiuDenovo === false);


// ------------------------------------------------------------
titulo('12. REGRESSAO — o quiz de lista fixa nao mudou');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'titulo' => 'TESTE-FIXO', 'nota_maxima' => 10,
], $tokenAdmin, $cab);
$exFixo = (int)($r['id'] ?? 0);
checar('cria exercicio SEM sorteio', $s === 201 && $exFixo > 0, "status {$s}");

[$s, $r] = chamar('PUT', "/exercicios/{$exFixo}/questoes", ['questoes' => perguntas(3, 'F')], $tokenAdmin, $cab);
checar('salva 3 perguntas na lista fixa', $s === 200 && ($r['total_questoes'] ?? 0) === 3, "status {$s}");

[$s, $r] = chamar('GET', "/aluno/exercicios/{$exFixo}", null, $tokenAluno);
checar('o aluno recebe as 3, sempre', $s === 200 && count($r['questoes'] ?? []) === 3);
checar('lista fixa nao se declara sorteada', ($r['sorteado'] ?? true) === false);
$f1 = array_column($r['questoes'], 'id');
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exFixo}", null, $tokenAluno);
checar('e sao SEMPRE as mesmas 3, na mesma ordem', array_column($r['questoes'], 'id') === $f1);

$abertas = (int)$pdo->query(
    "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exFixo} AND enviada_em IS NULL"
)->fetchColumn();
checar('lista fixa NAO cria prova em aberto (comportamento antigo intacto)', $abertas === 0,
    "abertas={$abertas}");

[$s, $r] = chamar('POST', "/aluno/exercicios/{$exFixo}/responder",
    ['respostas' => gabarito($pdo, $f1)], $tokenAluno);
checar('responder a lista fixa da 10', $s === 200 && (float)($r['nota'] ?? 0) === 10.0,
    'nota ' . ($r['nota'] ?? '?'));

[$s, $r] = chamar('GET', "/exercicios/{$exFixo}/notas", null, $tokenAdmin, $cab);
// 📌 01/09/2026c — idem: o quadro saiu tambem na lista fixa. O que
// esta rota tem que continuar entregando e a NOTA do aluno.
checar('lista fixa: a chave "questoes" tambem nao existe mais',
    !array_key_exists('questoes', $r));
checar('lista fixa: a nota do aluno continua na lista da turma',
    (float)($r['alunos'][0]['melhor_nota'] ?? -1) === 10.0,
    'nota: ' . var_export($r['alunos'][0]['melhor_nota'] ?? null, true));

// A trava de modulo continua valendo pro sorteado?
$moduloTrancado = $pdo->query(
    "SELECT m.id FROM modulos m WHERE m.curso_id = {$cursoId} AND m.ativo = 1
      ORDER BY m.ordem DESC, m.id DESC LIMIT 1"
)->fetchColumn();
if ($moduloTrancado && (int)$moduloTrancado !== $moduloId) {
    chamar('PUT', "/modulos/{$moduloTrancado}/banco", ['questoes' => perguntas(4, 'T')], $tokenAdmin, $cab);
    [$s, $r] = chamar('POST', '/exercicios', [
        'modulo_id' => (int)$moduloTrancado, 'titulo' => 'TESTE-SORTEIO-TRANCADO', 'sorteio_qtd' => 2,
    ], $tokenAdmin, $cab);
    $exTrancado = (int)($r['id'] ?? 0);
    [$s] = chamar('GET', "/aluno/exercicios/{$exTrancado}", null, $tokenAluno);
    checar('exercicio sorteado de modulo TRANCADO responde 423', $s === 423, "status {$s}");
    $criouProva = (int)$pdo->query(
        "SELECT COUNT(*) FROM tentativas WHERE exercicio_id = {$exTrancado}"
    )->fetchColumn();
    checar('e nao chegou nem a sortear (nenhuma prova criada)', $criouProva === 0);
    $pdo->exec("DELETE FROM exercicios WHERE id = {$exTrancado}");
    $pdo->prepare('DELETE FROM questoes WHERE modulo_id = ?')->execute([(int)$moduloTrancado]);
}


// ------------------------------------------------------------
titulo('13. Banco vazio — o aviso e claro');
// ------------------------------------------------------------
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'titulo' => 'TESTE-SORTEIO-VAZIO', 'sorteio_qtd' => 5,
], $tokenAdmin, $cab);
$exVazio = (int)($r['id'] ?? 0);
$pdo->exec("UPDATE questoes SET ativo = 0 WHERE modulo_id = {$moduloId}");
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exVazio}", null, $tokenAluno);
checar('banco vazio responde 409 com recado, nao tela em branco', $s === 409, "status {$s}");
checar('o recado fala em banco do modulo',
    stripos((string)($r['message'] ?? ''), 'banco') !== false, ($r['message'] ?? ''));
$pdo->exec("UPDATE questoes SET ativo = 1 WHERE modulo_id = {$moduloId} AND id <> {$removida['id']}");
$pdo->exec("DELETE FROM exercicios WHERE id = {$exVazio}");


// ============================================================
titulo('14. O BANCO E POR AULA (pedido dela, 19/08/2026)');
// ============================================================
// A regra: exercicio preso a aula X sorteia SO da aula X. Se o
// aluno acabou de assistir a aula 2, nao pode cair pergunta da
// aula 5 — que ele nem viu ainda.

// Zera o banco do modulo e monta de novo, agora dividido:
// 5 perguntas da aula 1, 5 da aula 2, 3 gerais do modulo.
$pdo->prepare('DELETE FROM questoes WHERE modulo_id = ?')->execute([$moduloId]);

$divididas = [];
foreach (perguntas(5, 'A1') as $q) { $q['aula_id'] = $aula1; $divididas[] = $q; }
foreach (perguntas(5, 'A2') as $q) { $q['aula_id'] = $aula2; $divididas[] = $q; }
foreach (perguntas(3, 'GER') as $q) { $q['aula_id'] = 0; $divididas[] = $q; }

[$s, $r] = chamar('PUT', "/modulos/{$moduloId}/banco", ['questoes' => $divididas], $tokenAdmin, $cab);
checar('salva 13 perguntas divididas por aula', $s === 200, "status {$s}");

[$s, $r] = chamar('GET', "/modulos/{$moduloId}/banco", null, $tokenAdmin, $cab);
$porAula = [];
foreach ($r['questoes'] as $q) { $porAula[$q['aula_id'] ?? 0][] = $q['enunciado']; }
checar('a aula 1 ficou com 5', count($porAula[$aula1] ?? []) === 5, count($porAula[$aula1] ?? []) . '');
checar('a aula 2 ficou com 5', count($porAula[$aula2] ?? []) === 5, count($porAula[$aula2] ?? []) . '');
checar('3 ficaram gerais do modulo', count($porAula[0] ?? []) === 3, count($porAula[0] ?? []) . '');

$aulasNaResposta = array_column($r['aulas'] ?? [], 'total_questoes', 'id');
checar('a tela recebe a contagem por aula (pra mostrar a aula vazia)',
    ($aulasNaResposta[$aula1] ?? 0) === 5 && ($aulasNaResposta[$aula2] ?? 0) === 5);

// 🔒 Nao da pra pendurar a pergunta numa aula de OUTRO modulo.
$aulaDeFora = (int)$pdo->query(
    "SELECT id FROM aulas WHERE modulo_id <> {$moduloId} ORDER BY id LIMIT 1"
)->fetchColumn();
if ($aulaDeFora) {
    $intrusa = perguntas(1, 'INTRUSA');
    $intrusa[0]['aula_id'] = $aulaDeFora;
    chamar('PUT', "/modulos/{$moduloId}/banco",
        ['questoes' => array_merge($divididas, $intrusa)], $tokenAdmin, $cab);
    $virou = $pdo->query(
        "SELECT aula_id FROM questoes WHERE modulo_id = {$moduloId} AND enunciado LIKE 'INTRUSA%'"
    )->fetchColumn();
    checar('pergunta apontando pra aula de OUTRO modulo vira geral (nao grava o vinculo)',
        $virou === null, 'aula_id=' . var_export($virou, true));
    $pdo->exec("DELETE FROM questoes WHERE modulo_id = {$moduloId} AND enunciado LIKE 'INTRUSA%'");
}

// --- O exercicio PRESO A AULA 1 ---
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'aula_id' => $aula1,
    'titulo' => 'TESTE-SORTEIO-AULA1', 'sorteio_qtd' => 3,
], $tokenAdmin, $cab);
$exAula1 = (int)($r['id'] ?? 0);
checar('cria exercicio preso a aula 1 que sorteia 3', $s === 201 && $exAula1 > 0, "status {$s}");
semLimite($pdo, $exAula1);   // abaixo ele e aberto e respondido 6 vezes

[$s, $r] = chamar('GET', "/exercicios/{$exAula1}", null, $tokenAdmin, $cab);
checar('o exercicio da aula 1 enxerga so as 5 dela (nao as 13 do modulo)',
    ($r['total_no_banco'] ?? 0) === 5, 'total_no_banco=' . ($r['total_no_banco'] ?? '?'));
checar('e sabe que o modulo inteiro tem 13 (pra tela poder explicar)',
    ($r['total_no_banco_modulo'] ?? 0) === 13, ($r['total_no_banco_modulo'] ?? '?') . '');

// Abre varias vezes: NUNCA pode cair pergunta da aula 2 nem geral.
$vazou = [];
for ($i = 0; $i < 6; $i++) {
    [$s, $rr] = chamar('GET', "/aluno/exercicios/{$exAula1}", null, $tokenAluno);
    foreach ($rr['questoes'] ?? [] as $q) {
        if (strpos($q['enunciado'], 'A1 ') !== 0) { $vazou[] = $q['enunciado']; }
    }
    chamar('POST', "/aluno/exercicios/{$exAula1}/responder", ['respostas' => []], $tokenAluno);
}
checar('em 6 aberturas NUNCA caiu pergunta de outra aula nem geral',
    count($vazou) === 0, 'vazaram: ' . implode(', ', array_slice($vazou, 0, 4)));

// --- O exercicio de REVISAO (solto no modulo) ---
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'titulo' => 'TESTE-SORTEIO-REVISAO', 'sorteio_qtd' => 13,
], $tokenAdmin, $cab);
$exRevisao = (int)($r['id'] ?? 0);

[$s, $r] = chamar('GET', "/aluno/exercicios/{$exRevisao}", null, $tokenAluno);
$tipos = ['A1' => 0, 'A2' => 0, 'GER' => 0];
foreach ($r['questoes'] ?? [] as $q) {
    foreach ($tipos as $p => $_) { if (strpos($q['enunciado'], $p . ' ') === 0) { $tipos[$p]++; } }
}
checar('a revisao do modulo cai com as 13 (todas as aulas + as gerais)',
    count($r['questoes'] ?? []) === 13, count($r['questoes'] ?? []) . '');
checar('  ...vindo da aula 1', $tipos['A1'] === 5, $tipos['A1'] . '');
checar('  ...vindo da aula 2', $tipos['A2'] === 5, $tipos['A2'] . '');
checar('  ...e as gerais do modulo', $tipos['GER'] === 3, $tipos['GER'] . '');

// --- A aula sem pergunta: o aviso tem que ser claro ---
$pdo->prepare('UPDATE questoes SET ativo = 0 WHERE aula_id = ?')->execute([$aula2]);
[$s, $r] = chamar('POST', '/exercicios', [
    'modulo_id' => $moduloId, 'aula_id' => $aula2,
    'titulo' => 'TESTE-SORTEIO-AULA2-VAZIA', 'sorteio_qtd' => 2,
], $tokenAdmin, $cab);
$exAula2 = (int)($r['id'] ?? 0);
[$s, $r] = chamar('GET', "/aluno/exercicios/{$exAula2}", null, $tokenAluno);
checar('exercicio de aula SEM pergunta responde 409 (mesmo com o modulo cheio)',
    $s === 409, "status {$s}");
[$s, $r] = chamar('GET', "/exercicios/{$exAula2}", null, $tokenAdmin, $cab);
checar('e a tela do professor mostra 0 na aula e 8 no modulo (pra ele entender)',
    ($r['total_no_banco'] ?? -1) === 0 && ($r['total_no_banco_modulo'] ?? 0) === 8,
    ($r['total_no_banco'] ?? '?') . ' / ' . ($r['total_no_banco_modulo'] ?? '?'));
$pdo->prepare('UPDATE questoes SET ativo = 1 WHERE aula_id = ?')->execute([$aula2]);

// --- Apagar a AULA nao pode apagar as perguntas dela ---
$antes = (int)$pdo->query("SELECT COUNT(*) FROM questoes WHERE aula_id = {$aula2}")->fetchColumn();
$pdo->exec("DELETE FROM aulas WHERE id = {$aula2}");
$sobraram = (int)$pdo->query(
    "SELECT COUNT(*) FROM questoes WHERE modulo_id = {$moduloId} AND enunciado LIKE 'A2 %'"
)->fetchColumn();
checar('apagar a aula NAO apaga as perguntas dela', $sobraram === $antes,
    "{$antes} -> {$sobraram}");
$viraramGerais = (int)$pdo->query(
    "SELECT COUNT(*) FROM questoes WHERE modulo_id = {$moduloId} AND enunciado LIKE 'A2 %' AND aula_id IS NULL"
)->fetchColumn();
checar('elas viram "gerais do modulo" a espera de uma aula nova',
    $viraramGerais === $antes, $viraramGerais . '');


// ------------------------------------------------------------
echo "\n" . str_repeat('=', 62) . "\n";
echo "PASSOU: {$ok}\n";
if ($falhas) {
    echo "FALHOU: " . count($falhas) . "\n";
    foreach ($falhas as $f) { echo "  - {$f}\n"; }
} else {
    echo "FALHOU: 0 — tudo certo.\n";
}
// ------------------------------------------------------------
// LIMPEZA — leva embora tudo que o teste criou.
//
// O curso de teste sai inteiro, e o ON DELETE CASCADE do schema
// leva junto modulos, aulas, exercicios, questoes, tentativas e
// respostas. NADA do conteudo de verdade da escola e tocado,
// porque o teste nunca trabalhou fora deste curso.
// ------------------------------------------------------------
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
$sobrou = (int)$pdo->query("SELECT COUNT(*) FROM cursos WHERE nome = 'ZZ-TESTE-AUTOMATICO'")->fetchColumn();
echo "\nLimpeza: curso de teste apagado" . ($sobrou === 0 ? ' (conferido).' : ' — ATENCAO, sobrou algo!') . "\n";
echo "O conteudo de verdade da escola nao foi tocado.\n";
