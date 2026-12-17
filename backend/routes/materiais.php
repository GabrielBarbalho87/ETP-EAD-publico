<?php
// ============================================================
// materiais.php — O MATERIAL DE APOIO DA AULA.
//
// É o que o professor citou na aula e mandou consultar depois:
// "segue o link da tabela de referência", "baixem o roteiro da
// prática". Aparece embaixo do vídeo, na tela do aluno.
//
// Rotas do PROFESSOR:
//   GET    /aulas/{id}/materiais            → lista
//   PUT    /aulas/{id}/materiais            → salva os LINKS de uma vez
//   POST   /aulas/{id}/materiais/arquivo    → sobe um ARQUIVO
//   DELETE /materiais/{id}                  → tira um item
//
// Rota de DOWNLOAD (aluno ou professor):
//   GET /materiais/{id}/arquivo?selo=...
//
// Por que link e arquivo têm caminhos diferentes: link é texto e
// vai junto com o resto do formulário; arquivo precisa subir
// sozinho, no formato que o navegador usa para enviar arquivo.
// ============================================================


// Monta um item do jeito que a tela espera.
// $comSelo = true quando é para o ALUNO, que precisa do endereço
// pronto para baixar.
function materiais_formatar(array $m, bool $comSelo = false): array
{
    $item = [
        'id'     => (int)$m['id'],
        'tipo'   => $m['tipo'],
        'titulo' => $m['titulo'],
        'ordem'  => (int)$m['ordem'],
    ];

    if ($m['tipo'] === 'link') {
        $item['url'] = $m['url'];
        // O endereço curto que aparece embaixo do título ("gov.br/saude"),
        // para o aluno ver para onde vai ANTES de tocar.
        $host = parse_url((string)$m['url'], PHP_URL_HOST);
        $item['dominio'] = $host !== null ? preg_replace('/^www\./', '', $host) : null;
    } else {
        $item['nome_original'] = $m['nome_original'];
        $item['tamanho_bytes'] = $m['tamanho_bytes'] !== null ? (int)$m['tamanho_bytes'] : null;

        // 🔒 O nome do arquivo no disco (a7f3b2.pdf) NÃO vai para a
        // tela. Não serve para nada lá, e é informação a menos
        // entregue de graça sobre como o servidor guarda as coisas.
        if ($comSelo) {
            $endereco = '/api/materiais/' . (int)$m['id'] . '/arquivo?selo='
                      . Auth::assinarMaterial((int)$m['id']);

            $item['download'] = $endereco;

            // 📌 09/09/2026 — O ENDEREÇO DE **VER ANTES DE BAIXAR**.
            //
            // Pedido da direção: clicar no material baixava na hora,
            // e o aluno não tinha como espiar o PDF antes.
            //
            // 🔒 SÓ NASCE PARA PDF, e a pergunta é feita à extensão
            // do arquivo GUARDADO (`a7f3b2.pdf`), nunca ao nome que
            // o professor enviou. Essa extensão foi escrita pelo
            // próprio sistema a partir do tipo REAL do arquivo (ver
            // Conteudo::guardarUpload) — um "trabalho.pdf" que por
            // dentro fosse outra coisa nunca chegaria aqui como pdf.
            //
            // ⚠️ E quem decide de verdade é o servidor, na hora de
            // entregar: se o arquivo não for PDF, a rota ignora o
            // pedido de "ver" e baixa como sempre. Este campo é só
            // a comodidade da tela.
            if (strtolower((string)pathinfo((string)$m['arquivo'], PATHINFO_EXTENSION)) === 'pdf') {
                $item['ver'] = $endereco . '&ver=1';
            }
        }
    }

    return $item;
}


// Busca os materiais de uma aula.
function materiais_da_aula(int $aulaId, bool $comSelo = false): array
{
    $stmt = Database::conn()->prepare(
        'SELECT * FROM aula_materiais WHERE aula_id = ? ORDER BY ordem, id'
    );
    $stmt->execute([$aulaId]);

    return array_map(fn(array $m) => materiais_formatar($m, $comSelo), $stmt->fetchAll());
}


// ------------------------------------------------------------
// GET /aulas/{id}/materiais — a lista, para o professor.
// ------------------------------------------------------------
function materiais_listar(int $aulaId): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    Conteudo::aula($aulaId, $unidade['id']);   // 🔒 porteiro

    Http::json(['materiais' => materiais_da_aula($aulaId)]);
}


// ------------------------------------------------------------
// PUT /aulas/{id}/materiais — salva os LINKS de uma vez.
//
// Mesma ideia das perguntas do quiz: a tela manda a lista
// inteira, e aqui a gente acerta o banco para ficar igual —
// item com id é atualizado, item sem id é criado, item que
// sumiu da lista é apagado.
//
// ⚠️ Os ARQUIVOS não são mexidos por esta rota. Eles sobem por
// outra e só saem pelo DELETE. Se esta rota apagasse "o que não
// veio na lista" sem distinguir, salvar um link novo apagaria os
// PDFs que já estavam lá.
//
// Corpo: { "materiais": [ {"id":3,"titulo":"...","url":"..."} ] }
// ------------------------------------------------------------
function materiais_salvar_links(int $aulaId): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    Conteudo::aula($aulaId, $unidade['id']);   // 🔒 porteiro

    $lista = $b['materiais'] ?? null;
    if (!is_array($lista)) {
        Http::error('Envie a lista de materiais.', 400);
    }

    // --- Confere tudo ANTES de gravar qualquer coisa ---
    $limpos = [];
    foreach ($lista as $i => $item) {
        $titulo = trim((string)($item['titulo'] ?? ''));
        if ($titulo === '') {
            Http::error('O material ' . ($i + 1) . ' está sem título.', 400);
        }
        // 🔒 aqui mora a checagem de "javascript:" — ver Conteudo::urlSegura
        $limpos[] = [
            'id'     => (int)($item['id'] ?? 0),
            'titulo' => mb_substr($titulo, 0, 200),
            'url'    => Conteudo::urlSegura((string)($item['url'] ?? '')),
        ];
    }

    $pdo = Database::conn();
    $pdo->beginTransaction();
    try {
        // Só os LINKS que já existem (arquivo não se mexe aqui).
        $stmt = $pdo->prepare("SELECT id FROM aula_materiais WHERE aula_id = ? AND tipo = 'link'");
        $stmt->execute([$aulaId]);
        $existentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $mantidos   = [];

        // A ordem continua de onde os arquivos pararam, para o
        // professor não ver a lista embaralhar sozinha ao salvar.
        $ordem = 0;
        foreach ($limpos as $item) {
            $ordem++;
            if ($item['id'] > 0 && in_array($item['id'], $existentes, true)) {
                $pdo->prepare(
                    'UPDATE aula_materiais SET titulo = ?, url = ?, ordem = ? WHERE id = ?'
                )->execute([$item['titulo'], $item['url'], $ordem, $item['id']]);
                $mantidos[] = $item['id'];
            } else {
                $pdo->prepare(
                    "INSERT INTO aula_materiais (aula_id, tipo, titulo, url, ordem)
                          VALUES (?, 'link', ?, ?, ?)"
                )->execute([$aulaId, $item['titulo'], $item['url'], $ordem]);
                $mantidos[] = (int)$pdo->lastInsertId();
            }
        }

        $sumiram = array_diff($existentes, $mantidos);
        if ($sumiram) {
            $vaga = implode(',', array_fill(0, count($sumiram), '?'));
            $pdo->prepare("DELETE FROM aula_materiais WHERE id IN ({$vaga})")
                ->execute(array_values($sumiram));
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    Http::json([
        'mensagem'  => 'Material salvo.',
        'materiais' => materiais_da_aula($aulaId),
    ]);
}


// ------------------------------------------------------------
// POST /aulas/{id}/materiais/arquivo — sobe um arquivo.
//
// Vem como formulário de arquivo (multipart), com os campos:
//   arquivo = o arquivo em si
//   titulo  = o nome que o aluno vai ler (opcional; sem ele,
//             usamos o nome do próprio arquivo)
//   unidade = a unidade, para o super-admin
// ------------------------------------------------------------
function materiais_subir_arquivo(int $aulaId): void
{
    $payload = Auth::requireAdmin();

    // Num envio de arquivo os campos chegam em $_POST, não no JSON.
    $unidade = Auth::adminUnidade($payload, $_POST['unidade'] ?? null);
    Conteudo::aula($aulaId, $unidade['id']);   // 🔒 porteiro

    if (empty($_FILES['arquivo'])) {
        Http::error('Escolha um arquivo para enviar.', 400);
    }

    // 🔒 Toda a conferência de segurança mora no Conteudo::guardarUpload
    $salvo = Conteudo::guardarUpload($_FILES['arquivo'], 'materiais');

    $titulo = trim((string)($_POST['titulo'] ?? ''));
    if ($titulo === '') {
        $titulo = $salvo['nome_original'];
    }

    $pdo = Database::conn();
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(ordem), 0) + 1 FROM aula_materiais WHERE aula_id = ?');
    $stmt->execute([$aulaId]);
    $ordem = (int)$stmt->fetchColumn();

    $pdo->prepare(
        "INSERT INTO aula_materiais
                (aula_id, tipo, titulo, arquivo, nome_original, tamanho_bytes, ordem)
         VALUES (?, 'arquivo', ?, ?, ?, ?, ?)"
    )->execute([
        $aulaId,
        mb_substr($titulo, 0, 200),
        $salvo['arquivo'],
        $salvo['nome_original'],
        $salvo['tamanho'],
        $ordem,
    ]);

    Http::json([
        'id'        => (int)$pdo->lastInsertId(),
        'mensagem'  => 'Arquivo enviado.',
        'materiais' => materiais_da_aula($aulaId),
    ], 201);
}


// ------------------------------------------------------------
// DELETE /materiais/{id} — tira um item da lista.
// Se for arquivo, apaga também do disco: deixar arquivo órfão
// ocupando espaço é sujeira que ninguém lembra de limpar depois.
// ------------------------------------------------------------
function materiais_excluir(int $id): void
{
    // 🔒 SÓ O SUPER-ADMIN APAGA (decisão da direção, 27/08/2026).
    // Material de apoio entra na mesma regra do resto do conteúdo:
    // o arquivo sai do disco junto e não volta.
    $payload = Auth::requireSuper();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);

    $pdo  = Database::conn();
    $stmt = $pdo->prepare(
        'SELECT mat.*, a.id AS aula
           FROM aula_materiais mat
           JOIN aulas   a ON a.id = mat.aula_id
           JOIN modulos m ON m.id = a.modulo_id
           JOIN cursos  c ON c.id = m.curso_id
          WHERE mat.id = ? AND c.unidade_id = ?'
    );
    $stmt->execute([$id, $unidade['id']]);
    $mat = $stmt->fetch();

    if (!$mat) {
        Http::error('Material não encontrado.', 404);
    }

    if ($mat['tipo'] === 'arquivo' && !empty($mat['arquivo'])) {
        $cfg     = require __DIR__ . '/../config/config.php';
        $caminho = rtrim($cfg['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR
                 . 'materiais' . DIRECTORY_SEPARATOR . basename($mat['arquivo']);
        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }

    $pdo->prepare('DELETE FROM aula_materiais WHERE id = ?')->execute([$id]);

    Http::json(['mensagem' => 'Material removido.']);
}


// ------------------------------------------------------------
// GET /materiais/{id}/arquivo?selo=...        → baixa
// GET /materiais/{id}/arquivo?selo=...&ver=1  → abre (só PDF)
//
// ENTREGA O ARQUIVO.
//
// 🔒 Repare que esta rota NÃO pede o crachá. Ela não pode: quem
// faz o pedido é o navegador sozinho, num clique de link, e nesse
// caso o crachá não é enviado. Quem faz o papel do crachá aqui é
// o SELO, que só o nosso servidor sabe gerar e que vence em
// poucos minutos (ver Auth::assinarMaterial).
//
// E o arquivo é lido do disco pelo PHP e entregue na resposta —
// a pasta onde ele mora não é alcançável pelo navegador.
// ------------------------------------------------------------
function materiais_baixar(int $id): void
{
    $selo = (string)($_GET['selo'] ?? '');

    if ($selo === '' || !Auth::conferirMaterial($id, $selo)) {
        // Expirou (o aluno deixou a aula aberta muito tempo) ou o
        // selo é inventado. Nos dois casos: recarregar a aula
        // resolve, porque um selo novo é gerado.
        Http::error('Este link de download expirou. Abra a aula novamente.', 403);
    }

    $stmt = Database::conn()->prepare(
        "SELECT arquivo, nome_original FROM aula_materiais WHERE id = ? AND tipo = 'arquivo'"
    );
    $stmt->execute([$id]);
    $mat = $stmt->fetch();

    if (!$mat || empty($mat['arquivo'])) {
        Http::error('Arquivo não encontrado.', 404);
    }

    // 📌 09/09/2026 — VER ANTES DE BAIXAR (pedido da direção):
    // `?ver=1` abre no leitor de PDF do próprio navegador em vez de
    // baixar. 🔒 Só PDF de verdade abre — a trava e o porquê dela
    // moram em Conteudo::entregarArquivo (02/10/2026: saiu daqui
    // pra o anexo do chat usar a MESMA entrega).
    Conteudo::entregarArquivo(
        Conteudo::caminhoDoUpload('materiais', (string)$mat['arquivo']),
        (string)$mat['nome_original'],
        ($_GET['ver'] ?? '') !== ''
    );
}
