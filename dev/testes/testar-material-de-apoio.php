<?php
// ============================================================
// testar-material-de-apoio.php
//
// Confere o MATERIAL DE APOIO da aula: o que o professor deixa
// pro aluno consultar depois. Sao dois tipos, e eles funcionam
// bem diferente:
//
//   LINK    -> texto, vai junto com o formulario da aula. A tela
//              manda a lista inteira e o servidor sincroniza
//              (com id atualiza, sem id cria, sumiu apaga).
//   ARQUIVO -> sobe sozinho, na hora, e so sai por DELETE.
//
// 📌 Esta bateria nasceu em 01/09/2026f, quando a tela ganhou o
// botao de ANEXAR ARQUIVO. O servidor ja sabia receber desde o
// comeco — mas ninguem nunca tinha testado, porque nao havia tela
// pra chamar a rota.
//
// 🔥 A CONFERENCIA MAIS IMPORTANTE DO ARQUIVO E A DO ITEM 3:
// salvar um LINK nao pode apagar os ARQUIVOS que ja estavam na
// aula. As duas coisas moram na mesma tabela, e a rota dos links
// apaga "o que nao veio na lista" — se ela nao distinguisse o
// tipo, o professor perderia todos os PDFs da aula ao corrigir
// um link. Isso nao daria erro nenhum: os arquivos simplesmente
// sumiriam, e ninguem saberia por que.
//
// COMO RODAR:
//   1) backend/:  C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
//   2) C:\xampp\php\php.exe testar-material-de-apoio.php
//
// 🔒 Cria o proprio curso (ZZ-TESTE-MATERIAL) e leva tudo embora
// no fim, inclusive os arquivos que subiu.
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

/** Manda um arquivo do jeito que o navegador manda. */
function enviar(string $rota, string $caminho, string $mime, array $campos, ?string $token, array $cab = []): array
{
    $ch = curl_init(API . $rota);
    $cabecalhos = ['Accept: application/json'];
    if ($token) { $cabecalhos[] = 'Authorization: Bearer ' . $token; }
    foreach ($cab as $k => $v) { $cabecalhos[] = "{$k}: {$v}"; }

    $corpo = $campos;
    $corpo['arquivo'] = new CURLFile($caminho, $mime, basename($caminho));

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corpo,
        CURLOPT_HTTPHEADER     => $cabecalhos,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $bruto  = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, json_decode((string)$bruto, true), (string)$bruto];
}

/** Um PDF minimo de verdade — o servidor olha o CONTEUDO, nao o nome. */
function fazerPdf(string $caminho): void
{
    $pdf = "%PDF-1.4\n"
         . "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
         . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
         . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n"
         . "trailer<</Root 1 0 R>>\n%%EOF\n";
    file_put_contents($caminho, $pdf);
}

echo str_repeat('=', 62) . "\n";
echo "TESTE — O MATERIAL DE APOIO (link e arquivo)\n";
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

$pdo->exec("DELETE FROM cursos WHERE nome = 'ZZ-TESTE-MATERIAL'");
$pdo->prepare('INSERT INTO cursos (unidade_id, sponte_curso_id, nome, ativo) VALUES (1, ?, ?, 1)')
    ->execute([999991, 'ZZ-TESTE-MATERIAL']);
$cursoId = (int)$pdo->lastInsertId();

$pdo->prepare('INSERT INTO modulos (curso_id, numero, ordem, titulo, descricao, ativo) VALUES (?, 1, 1, ?, ?, 1)')
    ->execute([$cursoId, 'Modulo do material', 'descricao obrigatoria']);
$moduloId = (int)$pdo->lastInsertId();

$pdo->prepare(
    'INSERT INTO aulas (modulo_id, ordem, titulo, video_provedor, video_id, duracao_seg, ativo)
     VALUES (?, 1, ?, ?, ?, ?, 1)'
)->execute([$moduloId, 'Aula com material', 'youtube', 'M7lc1UVf-VE', 600]);
$aulaId = (int)$pdo->lastInsertId();

$tmp = sys_get_temp_dir();
$pdfBom  = $tmp . DIRECTORY_SEPARATOR . 'zz-material-teste.pdf';
$pdfBom2 = $tmp . DIRECTORY_SEPARATOR . 'zz-material-teste-2.pdf';
$naoVale = $tmp . DIRECTORY_SEPARATOR . 'zz-material-teste.txt';
fazerPdf($pdfBom);
fazerPdf($pdfBom2);
file_put_contents($naoVale, "isto nao e um pdf nem um doc\n");

echo "  curso {$cursoId} — aula {$aulaId}\n";

/** Os materiais da aula, como o servidor devolve. */
function materiais(int $aulaId, string $token, array $cab): array
{
    [, $r] = chamar('GET', "/aulas/{$aulaId}/materiais", null, $token, $cab);
    return $r['materiais'] ?? [];
}
function doTipo(array $lista, string $tipo): array
{
    return array_values(array_filter($lista, fn($m) => $m['tipo'] === $tipo));
}

/** Os CABECALHOS de uma entrega de arquivo, em minusculas.
 *
 *  📌 09/09/2026 — o "ver antes de baixar" e uma diferenca de
 *  CABECALHO (attachment x inline), nao de corpo: sem olhar os
 *  cabecalhos nao da pra provar nada sobre ele.
 *
 *  ⚠️ Baixa o corpo junto (nao usa HEAD) porque a rota entrega o
 *  arquivo com readfile — e e assim que o navegador do aluno faz.
 */
function cabecalhosDe(string $rotaComSelo): array
{
    // O endereco ja vem com /api na frente, vindo do servidor.
    $url = str_starts_with($rotaComSelo, 'http')
        ? $rotaComSelo
        : 'http://localhost:8000' . $rotaComSelo;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $bruto  = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $corte  = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    return [$status, strtolower(substr($bruto, 0, $corte))];
}

/** A linha de um cabecalho, pra falha dizer o que veio de verdade. */
function primeiraLinha(string $cabecalhos, string $qual): string
{
    foreach (explode("\n", $cabecalhos) as $linha) {
        if (str_starts_with(trim($linha), $qual . ':')) { return trim($linha); }
    }
    return '(sem ' . $qual . ')';
}


// ============================================================
titulo('1. ANEXAR UM PDF');
// ============================================================
checar('a aula comeca sem material nenhum', count(materiais($aulaId, $tokenAdmin, $cab)) === 0);

[$s, $r] = enviar("/aulas/{$aulaId}/materiais/arquivo", $pdfBom, 'application/pdf',
    [], $tokenAdmin, $cab);
checar('o PDF e aceito', $s === 201, "status {$s} — " . ($r['message'] ?? ''));
$idPdf = (int)($r['id'] ?? 0);
checar('  e volta com id', $idPdf > 0);

$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('agora a aula tem 1 material', count($lista) === 1);
$arq = doTipo($lista, 'arquivo')[0] ?? [];
checar('  do tipo arquivo',            ($arq['tipo'] ?? '') === 'arquivo');
checar('  guardou o nome original',    ($arq['nome_original'] ?? '') === 'zz-material-teste.pdf');
checar('  e o tamanho',                (int)($arq['tamanho_bytes'] ?? 0) > 0);
// Sem titulo digitado, vale o nome do arquivo — senao a lista do
// aluno teria um item sem nome.
checar('  sem titulo digitado, o titulo vira o nome do arquivo',
    ($arq['titulo'] ?? '') === 'zz-material-teste.pdf');

// 🔒 O nome no disco (a7f3b2.pdf) NAO pode chegar na tela: e
// informacao de graca sobre como o servidor guarda as coisas.
checar('🔒 o nome do arquivo NO DISCO nao vaza pra tela',
    !array_key_exists('arquivo', $arq));

// Com titulo, manda o titulo.
[$s, $r] = enviar("/aulas/{$aulaId}/materiais/arquivo", $pdfBom2, 'application/pdf',
    ['titulo' => 'Roteiro da pratica'], $tokenAdmin, $cab);
checar('um segundo PDF, agora com titulo', $s === 201, "status {$s}");
$idPdf2 = (int)($r['id'] ?? 0);
$lista = materiais($aulaId, $tokenAdmin, $cab);
$titulos = array_column(doTipo($lista, 'arquivo'), 'titulo');
checar('  o titulo digitado foi respeitado', in_array('Roteiro da pratica', $titulos, true),
    implode(' | ', $titulos));


// ============================================================
titulo('2. OS LINKS, pelo caminho deles');
// ============================================================
[$s] = chamar('PUT', "/aulas/{$aulaId}/materiais", [
    'materiais' => [
        ['id' => null, 'titulo' => 'Tabela de referencia', 'url' => 'https://gov.br/saude'],
        ['id' => null, 'titulo' => 'Artigo',               'url' => 'https://exemplo.org/artigo'],
    ],
], $tokenAdmin, $cab);
checar('salvar 2 links funciona', $s === 200, "status {$s}");

$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('a aula passa a ter 4 itens (2 links + 2 arquivos)', count($lista) === 4,
    'tem ' . count($lista));
$links = doTipo($lista, 'link');
checar('  2 sao link',    count($links) === 2);
checar('  2 sao arquivo', count(doTipo($lista, 'arquivo')) === 2);
// O dominio curto que o aluno ve antes de tocar no link.
$dominios = array_column($links, 'dominio');
checar('  o link mostra o dominio ("gov.br")', in_array('gov.br', $dominios, true),
    implode(' | ', $dominios));


// ============================================================
titulo('3. 🔥 SALVAR LINK NAO PODE APAGAR OS ARQUIVOS');
// ============================================================
// A conferencia que este arquivo existe pra fazer.
//
// A rota dos links apaga "o que nao veio na lista". A tela SO
// manda links (arquivo nao tem campo pra editar). Se a rota nao
// distinguisse o tipo, corrigir um link apagaria todos os PDFs da
// aula — sem erro nenhum, sem aviso nenhum.
[$s] = chamar('PUT', "/aulas/{$aulaId}/materiais", [
    'materiais' => [
        ['id' => $links[0]['id'], 'titulo' => 'Tabela CORRIGIDA', 'url' => 'https://gov.br/saude'],
    ],
], $tokenAdmin, $cab);
checar('a tela manda so 1 link (tirou o outro)', $s === 200, "status {$s}");

$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('🔥 OS 2 ARQUIVOS CONTINUAM LA', count(doTipo($lista, 'arquivo')) === 2,
    'sobraram ' . count(doTipo($lista, 'arquivo')));
checar('  e o link que sumiu da lista foi apagado', count(doTipo($lista, 'link')) === 1);
checar('  e o que ficou foi atualizado',
    (doTipo($lista, 'link')[0]['titulo'] ?? '') === 'Tabela CORRIGIDA');

// 🪤 E o contrario tambem: mandar a lista de links VAZIA (a aula
// que so tem arquivos) nao pode limpar os arquivos.
[$s] = chamar('PUT', "/aulas/{$aulaId}/materiais", ['materiais' => []], $tokenAdmin, $cab);
checar('mandar a lista de links VAZIA e aceito', $s === 200, "status {$s}");
$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('🪤 e mesmo assim os 2 arquivos continuam la',
    count(doTipo($lista, 'arquivo')) === 2, 'sobraram ' . count(doTipo($lista, 'arquivo')));
checar('  (os links, esses sim, foram todos embora)', count(doTipo($lista, 'link')) === 0);


// ============================================================
titulo('4. 🔒 O QUE O SERVIDOR RECUSA');
// ============================================================
// 🔒 O tipo sai do CONTEUDO, nunca do nome: um arquivo chamado
// "trabalho.pdf" pode ser um programa por dentro.
[$s, $r] = enviar("/aulas/{$aulaId}/materiais/arquivo", $naoVale, 'application/pdf',
    [], $tokenAdmin, $cab);
checar('🔒 arquivo .txt DISFARCADO de pdf e recusado', $s === 415,
    "status {$s} — " . ($r['message'] ?? ''));

$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('  e nada foi gravado', count(doTipo($lista, 'arquivo')) === 2);

[$s] = enviar("/aulas/{$aulaId}/materiais/arquivo", $pdfBom, 'application/pdf', [], null, $cab);
checar('🔒 sem cracha de admin, recusa', $s === 401, "status {$s}");

[$s] = chamar('POST', "/aulas/{$aulaId}/materiais/arquivo", [], $tokenAdmin, $cab);
checar('🔒 sem arquivo nenhum, recusa', $s === 400, "status {$s}");

[$s] = enviar('/aulas/98765432/materiais/arquivo', $pdfBom, 'application/pdf', [], $tokenAdmin, $cab);
checar('🔒 aula que nao existe da 404', $s === 404, "status {$s}");


// ============================================================
titulo('5. TIRAR UM ARQUIVO');
// ============================================================
// 🔑 O arquivo tem que sair do BANCO e do DISCO. So do banco
// deixaria lixo acumulando no servidor pra sempre.
$st = $pdo->prepare('SELECT arquivo FROM aula_materiais WHERE id = ?');
$st->execute([$idPdf]);
$nomeNoDisco = (string)$st->fetchColumn();
$cfg = require $RAIZ . '/backend/config/config.php';
$caminhoNoDisco = rtrim($cfg['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR . 'materiais'
                . DIRECTORY_SEPARATOR . $nomeNoDisco;
checar('o arquivo existe no disco antes de apagar', is_file($caminhoNoDisco),
    $caminhoNoDisco);

[$s] = chamar('DELETE', "/materiais/{$idPdf}", null, $tokenAdmin, $cab);
checar('o DELETE e aceito', $s === 200, "status {$s}");

$lista = materiais($aulaId, $tokenAdmin, $cab);
checar('  sobrou 1 arquivo', count(doTipo($lista, 'arquivo')) === 1);

// 🪤 SEM ESTA LINHA O TESTE ACUSA UM BUG QUE NAO EXISTE.
// O PHP guarda em cache o resultado de is_file(). Como este mesmo
// processo ja perguntou por este caminho antes do DELETE (e a
// resposta foi "existe"), ele repetiria a resposta velha e o teste
// diria que o arquivo ficou no disco — quando quem apagou foi o
// servidor, noutro processo, que este cache nao enxerga.
clearstatcache(true, $caminhoNoDisco);
checar('🔑 e ele saiu do DISCO tambem', !is_file($caminhoNoDisco), $caminhoNoDisco);

[$s] = chamar('DELETE', "/materiais/{$idPdf}", null, $tokenAdmin, $cab);
checar('apagar de novo da 404 (nao explode)', $s === 404, "status {$s}");


// ============================================================
titulo('6. O QUE O ALUNO RECEBE');
// ============================================================
// O aluno precisa do endereco pronto pra baixar, com um selo
// assinado — senao qualquer um adivinharia o id e baixaria o
// material de outro curso.
$tokenAluno = Jwt::encode([
    'role' => 'aluno', 'unidadeId' => 1, 'alunoId' => 9961, 'matricula' => '9961',
    'cursoId' => $cursoId,
    'user' => ['id' => 9961, 'nome' => 'Aluno Material', 'matricula' => '9961',
               'role' => 'aluno', 'unidade' => 'Vitoria', 'curso' => 'ZZ-TESTE-MATERIAL'],
]);

[$s, $r] = chamar('GET', "/aluno/aulas/{$aulaId}", null, $tokenAluno);
checar('o aluno abre a aula', $s === 200, "status {$s}");
$doAluno = $r['materiais'] ?? $r['aula']['materiais'] ?? [];
$arqAluno = doTipo($doAluno, 'arquivo')[0] ?? [];
checar('  e ve o arquivo', !empty($arqAluno), 'materiais: ' . count($doAluno));
checar('🔑 com o endereco de baixar, assinado',
    isset($arqAluno['download']) && str_contains((string)$arqAluno['download'], 'selo='),
    (string)($arqAluno['download'] ?? '(sem download)'));


// ============================================================
titulo('7. 📌 VER O PDF ANTES DE BAIXAR (09/09/2026)');
// ============================================================
// Pedido da direcao: clicar no material baixava na hora, e o
// aluno nao conseguia espiar o arquivo antes.
//
// 🔒 O QUE ESTE TESTE EXISTE PRA PEGAR: "abrir em vez de baixar"
// e exatamente o que o `attachment` impedia — e o `attachment`
// estava la por seguranca, pra um arquivo malandro nao virar
// PAGINA rodando no nosso endereco. Se um dia alguem afrouxar
// essa trava pra outro tipo de arquivo, cai aqui.

checar('🔑 o PDF vem com o endereco de VER',
    isset($arqAluno['ver']) && str_contains((string)$arqAluno['ver'], 'ver=1'),
    (string)($arqAluno['ver'] ?? '(sem ver)'));

// --- Como o servidor ENTREGA cada um dos dois enderecos ---
[$s, $cabBaixar] = cabecalhosDe((string)$arqAluno['download']);
checar('sem o ver=1, o servidor manda BAIXAR', $s === 200
    && str_contains($cabBaixar, 'content-disposition: attachment'),
    "status {$s} | " . primeiraLinha($cabBaixar, 'content-disposition'));

[$s, $cabVer] = cabecalhosDe((string)$arqAluno['ver']);
checar('🔑 com o ver=1, o servidor manda ABRIR', $s === 200
    && str_contains($cabVer, 'content-disposition: inline'),
    "status {$s} | " . primeiraLinha($cabVer, 'content-disposition'));
checar('  dizendo que e PDF', str_contains($cabVer, 'content-type: application/pdf'),
    primeiraLinha($cabVer, 'content-type'));
// 🔑 O nome que o aluno vai ver na hora de salvar tem que ser o
// NOME ORIGINAL, nao o sorteado do disco (a7f3b2.pdf). Sem isto o
// aluno salvaria um monte de arquivo com nome de codigo.
// (comparado contra o que o proprio material declara, e nao
//  contra um nome escrito a mao: a lista muda de ordem conforme
//  as secoes anteriores apagam e criam arquivos)
checar('  com o nome de verdade do arquivo, pra salvar certo',
    str_contains($cabVer, strtolower((string)$arqAluno['nome_original'])),
    primeiraLinha($cabVer, 'content-disposition')
    . ' | esperava ' . ($arqAluno['nome_original'] ?? '?'));

// 🔒 As travas que NAO podem cair junto.
checar('🔒 o nosniff continua nos DOIS caminhos',
    str_contains($cabVer, 'x-content-type-options: nosniff')
    && str_contains($cabBaixar, 'x-content-type-options: nosniff'));
checar('🔒 e ninguem enquadra o arquivo dentro de outro site',
    str_contains($cabVer, 'x-frame-options: deny'));

// --- 🔥 A TRAVA PRINCIPAL: so PDF abre ---
// Sobe uma IMAGEM (tipo aceito no upload, mas que nao e PDF) e
// tenta forcar o ?ver=1 na mao, como faria quem mexe no endereco.
$png = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zz-material-teste.png';
file_put_contents($png, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
));

[$s, $r] = enviar("/aulas/{$aulaId}/materiais/arquivo", $png, 'image/png',
    ['titulo' => 'Uma imagem'], $tokenAdmin, $cab);
checar('a imagem e aceita no upload', $s === 201, "status {$s} — " . ($r['message'] ?? ''));

[$s, $r] = chamar('GET', "/aluno/aulas/{$aulaId}", null, $tokenAluno);
$imagem = null;
foreach (doTipo($r['materiais'] ?? $r['aula']['materiais'] ?? [], 'arquivo') as $m) {
    if (($m['titulo'] ?? '') === 'Uma imagem') { $imagem = $m; }
}
checar('  e o aluno a recebe', $imagem !== null);
// 🪤 A CHAVE, nao o `??`: o `??` trata null como "nao veio" e a
// conferencia passaria ate se o campo tivesse voltado vazio.
checar('🔑 mas ela NAO ganha endereco de ver (nao e PDF)',
    is_array($imagem) && !array_key_exists('ver', $imagem));

// E se alguem grudar o ?ver=1 na mao, o servidor ignora.
[$s, $cabForcado] = cabecalhosDe((string)$imagem['download'] . '&ver=1');
checar('🔒 forcando o ver=1 numa imagem, o servidor BAIXA assim mesmo',
    $s === 200 && str_contains($cabForcado, 'content-disposition: attachment'),
    "status {$s} | " . primeiraLinha($cabForcado, 'content-disposition'));

@unlink($png);


// ============================================================
titulo('Limpeza');
// ============================================================
$pdo->prepare('DELETE FROM cursos WHERE id = ?')->execute([$cursoId]);
foreach ([$pdfBom, $pdfBom2, $naoVale] as $f) { @unlink($f); }

$st = $pdo->prepare('SELECT COUNT(*) FROM aula_materiais WHERE aula_id = ?');
$st->execute([$aulaId]);
checar('apagar o curso levou os materiais junto', (int)$st->fetchColumn() === 0);

echo "\n" . str_repeat('=', 62) . "\n";
echo "RESULTADO: {$ok} conferencias passaram, " . count($falhas) . " falharam\n";
foreach ($falhas as $f) { echo "  FALHOU  {$f}\n"; }
echo str_repeat('=', 62) . "\n";
exit(count($falhas) === 0 ? 0 : 1);
