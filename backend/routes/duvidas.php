<?php
// ============================================================
// duvidas.php — O CHAT DE DÚVIDAS DO ALUNO COM O PROFESSOR.
//
// 📌 Nasceu em 09/09/2026 com a 26ª entrega, pedida pela direção:
// o aluno tira dúvida da aula sem sair da plataforma, e quem
// responde é o professor daquela disciplina.
//
// Rotas do ALUNO:
//   GET  /aluno/aulas/{id}/duvidas   → as dúvidas DELE nesta aula
//   POST /aluno/aulas/{id}/duvidas   → abre uma dúvida
//   GET  /aluno/duvidas              → todas as dúvidas dele
//   GET  /aluno/duvidas/{id}         → a conversa
//   POST /aluno/duvidas/{id}/mensagens → escreve na conversa
//   POST /aluno/duvidas/{id}/encerrar  → o aluno encerra (10/09)
//   GET  /aluno/duvidas/avisos       → 🔔 quantas respostas novas (10/09)
//
// Rotas de QUEM RESPONDE (professor, coordenação, super):
//   GET  /duvidas                    → a fila
//   GET  /duvidas/avisos             → 🔔 quantas esperam resposta (10/09)
//   GET  /duvidas/{id}               → a conversa
//   POST /duvidas/{id}/mensagens     → responde
//   POST /duvidas/{id}/fechar        → encerra o assunto
//   POST /duvidas/{id}/reabrir       → desfaz o encerrar
//
// 📎 O ANEXO (02/10/2026):
//   GET  /duvidas/anexos/{mensagem}?selo=...        → baixa
//   GET  /duvidas/anexos/{mensagem}?selo=...&ver=1  → abre (PDF/foto)
//
// 🔒 A REGRA de prazo e de quem vê o quê mora em lib/Duvidas.php.
// Aqui é só o vai-e-vem com o banco.
// ============================================================


// ------------------------------------------------------------
// O tamanho máximo de uma mensagem.
//
// Generoso de propósito: a dúvida boa é a dúvida detalhada, e um
// aluno que escreveu três parágrafos explicando onde travou não
// pode levar um "texto muito longo" e perder o que digitou.
// O limite existe só pra barrar despejo de texto.
// ------------------------------------------------------------
const DUVIDA_TEXTO_MAX = 4000;


// ------------------------------------------------------------
// 📎 O ANEXO — 02/10/2026, pedido dela: aluno e professor mandam
// arquivo na conversa. As escolhas dela:
//   • PDF, Word e foto — a mesma lista fechada do material de
//     apoio (config `upload_mimes`, conferida pelo CONTEÚDO);
//   • 1 arquivo por mensagem, até 10 MB;
//   • com arquivo, o texto fica opcional.
// Guardado em uploads/duvidas, fora da parte pública do site.
// ------------------------------------------------------------
const DUVIDA_ANEXO_MAX_MB = 10;


// ------------------------------------------------------------
// O corpo do pedido, venha como vier.
//
// Mensagem SEM arquivo chega em JSON, como sempre. Mensagem COM
// arquivo chega como formulário de arquivo (multipart), e aí os
// campos estão em $_POST — o Http::body() não enxerga nada.
//
// 🪤 Arquivo maior do que o PHP do servidor aceita (post_max_size)
// faz o PHP jogar fora o pedido INTEIRO, em silêncio: $_POST e
// $_FILES chegam vazios. Sem a conferência abaixo, o aluno que
// mandou foto grande leria "Escreva a sua dúvida" — uma frase que
// não tem nada a ver com o que aconteceu.
// ------------------------------------------------------------
function duvidas_corpo(): array
{
    $tipo = (string)($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($tipo, 'multipart/form-data') === false) {
        return Http::body();
    }

    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        Http::error('O arquivo passa de ' . DUVIDA_ANEXO_MAX_MB . ' MB.', 413);
    }

    return $_POST;
}


// ------------------------------------------------------------
// Tem arquivo neste pedido? (Só olha — não guarda nada ainda.)
// ------------------------------------------------------------
function duvidas_tem_anexo(): bool
{
    return isset($_FILES['arquivo'])
        && ($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}


// ------------------------------------------------------------
// Guarda o arquivo do pedido, se houver.
//
// 🔑 Chamada SÓ DEPOIS de todas as conferências da rota (texto,
// dono da dúvida, aula liberada). Guardar antes deixaria arquivo
// órfão no disco a cada pedido recusado.
//
// 🔒 Toda a conferência de segurança (tipo real, nome sorteado,
// tamanho) é a do Conteudo::guardarUpload — a mesma do material.
// ------------------------------------------------------------
function duvidas_guardar_anexo(): ?array
{
    if (!duvidas_tem_anexo()) {
        return null;
    }
    return Conteudo::guardarUpload($_FILES['arquivo'], 'duvidas', DUVIDA_ANEXO_MAX_MB);
}


// Tira do disco um anexo que não chegou a virar mensagem.
function duvidas_apagar_anexo(?array $anexo): void
{
    if (empty($anexo['arquivo'])) {
        return;
    }
    $caminho = Conteudo::caminhoDoUpload('duvidas', (string)$anexo['arquivo']);
    if (is_file($caminho)) {
        @unlink($caminho);
    }
}


// ------------------------------------------------------------
// Lê e confere o texto de uma mensagem.
//
// 📎 Com arquivo, o texto pode vir vazio (escolha dela: "o
// professor manda só o PDF corrigido"). Sem arquivo, continua
// obrigatório.
// ------------------------------------------------------------
function duvidas_texto_do_corpo(array $b, string $campo = 'texto', bool $temAnexo = false): string
{
    $texto = trim((string)($b[$campo] ?? ''));

    if ($texto === '') {
        if ($temAnexo) {
            return '';
        }
        Http::error('Escreva a sua dúvida antes de enviar.', 400);
    }
    if (mb_strlen($texto) > DUVIDA_TEXTO_MAX) {
        Http::error('A mensagem ficou longa demais. Tente resumir.', 400);
    }

    return $texto;
}


// ------------------------------------------------------------
// A consulta que monta uma dúvida com a origem dela.
//
// 🔑 LEFT JOIN em tudo, de propósito: aula, disciplina e módulo
// podem ter sido apagados depois. A dúvida NÃO some por isso — os
// títulos vêm nulos e a tela diz o que falta.
//
// 🔔 (10/09/2026) `ultima_da_escola` é o número da última mensagem
// da escola. Comparado com o `aluno_leu_ate`, diz se o aluno tem
// resposta nova pra ler (ver Duvidas::formatar).
// ------------------------------------------------------------
function duvidas_select(): string
{
    return 'SELECT d.*,
                   c.nome   AS curso_nome,
                   m.titulo AS modulo_titulo,
                   di.titulo AS disciplina_titulo,
                   a.titulo AS aula_titulo,
                   u.nome   AS professor_nome,
                   (SELECT COUNT(*) FROM duvida_mensagens dm WHERE dm.duvida_id = d.id)
                     AS total_mensagens,
                   (SELECT MAX(ue.id) FROM duvida_mensagens ue
                     WHERE ue.duvida_id = d.id AND ue.autor_tipo = \'escola\')
                     AS ultima_da_escola
              FROM duvidas d
              LEFT JOIN cursos      c  ON c.id  = d.curso_id
              LEFT JOIN modulos     m  ON m.id  = d.modulo_id
              LEFT JOIN disciplinas di ON di.id = d.disciplina_id
              LEFT JOIN aulas       a  ON a.id  = d.aula_id
              LEFT JOIN usuarios    u  ON u.id  = d.professor_id';
}


// ------------------------------------------------------------
// As mensagens de uma dúvida, na ordem em que foram escritas.
// ------------------------------------------------------------
//
// 🔒 SÓ É CHAMADA DEPOIS DO PORTEIRO (a dúvida é do aluno, ou de
// quem responde por ela). É por isso que pode pendurar o SELO no
// endereço do anexo: quem chegou aqui tem direito de baixá-lo.
// ------------------------------------------------------------
function duvidas_mensagens(int $duvidaId): array
{
    $stmt = Database::conn()->prepare(
        'SELECT id, autor_tipo, autor_nome, texto, anexo_arquivo, anexo_nome,
                anexo_tamanho, criada_em
           FROM duvida_mensagens
          WHERE duvida_id = ?
          ORDER BY id'
    );
    $stmt->execute([$duvidaId]);

    return array_map(function (array $m) {
        $msg = [
            'id'        => (int)$m['id'],
            'de'        => $m['autor_tipo'],          // 'aluno' | 'escola'
            'autor'     => $m['autor_nome'],
            'texto'     => $m['texto'],
            'anexo'     => null,
            'criada_em' => $m['criada_em'],
        ];

        if (!empty($m['anexo_arquivo'])) {
            $endereco = '/api/duvidas/anexos/' . (int)$m['id'] . '?selo='
                      . Auth::assinarAnexo((int)$m['id']);
            // 🔒 O nome no disco (a7f3...pdf) não vai pra tela.
            $msg['anexo'] = [
                'nome'    => $m['anexo_nome'],
                'tamanho' => $m['anexo_tamanho'] !== null ? (int)$m['anexo_tamanho'] : null,
                'baixar'  => $endereco,
            ];
            // "Ver" só pra PDF e foto, pela extensão que o PRÓPRIO
            // sistema escreveu a partir do tipo real. Quem decide de
            // verdade é a entrega (Conteudo::entregarArquivo).
            $ext = strtolower((string)pathinfo((string)$m['anexo_arquivo'], PATHINFO_EXTENSION));
            if (in_array($ext, ['pdf', 'jpg', 'png'], true)) {
                $msg['anexo']['ver'] = $endereco . '&ver=1';
            }
        }

        return $msg;
    }, $stmt->fetchAll());
}


// ------------------------------------------------------------
// Grava uma mensagem e acerta o RELÓGIO DO PRAZO.
//
// 📌 10/09/2026 — O PRAZO VALE PARA CADA MENSAGEM NOVA DO ALUNO
// (pedido dela, depois de testar a 26ª). Antes o prazo era só da
// primeira pergunta: respondida uma vez, a conversa seguia sem
// prazo nenhum, e o aluno que voltava com outra dúvida podia ficar
// esperando para sempre sem a fila acusar nada. Agora:
//
//   aluno pergunta          → prazo de 5 dias úteis
//   escola responde         → relógio para ("Respondida")
//   aluno escreve de novo   → prazo NOVO de 5 dias úteis, contado
//                             do dia desta mensagem
//
// Os dois lados:
//
// • ESCOLA escreve → carimba `respondida_em`, mas só se o relógio
//   estiver correndo (`respondida_em IS NULL`). A 2ª mensagem
//   seguida da escola não mexe na data em que o aluno foi atendido.
//
// • ALUNO escreve depois de ter sido respondido → apaga o carimbo
//   e grava o prazo novo. A dúvida volta pra "Aguardando resposta"
//   e sobe na fila como qualquer outra.
//
// 🔑 ALUNO escrevendo de novo ENQUANTO JÁ ESPERA não mexe no prazo
// (`respondida_em IS NOT NULL` na condição). Se mexesse, cada
// mensagem de "e aí?" do aluno empurraria o prazo pra frente — e
// quanto mais ele insistisse, mais tempo a escola ganharia.
//
// ⚠️ O preço, e ela sabe: um "obrigado!" do aluno também abre um
// prazo novo. Para tirar da fila, a escola responde (ou encerra
// depois de responder) — encerrar sem responder continua recusado.
// ------------------------------------------------------------
//
// 📎 $anexo = o que o duvidas_guardar_anexo devolveu, ou null.
// 🔑 Se a gravação no banco falhar, o arquivo que já foi pro disco
// é apagado: sem a mensagem, ninguém nunca chegaria até ele.
// ------------------------------------------------------------
function duvidas_gravar_mensagem(
    int $duvidaId,
    string $de,
    ?int $autorId,
    ?string $autorNome,
    string $texto,
    ?array $anexo = null
): void {
    $pdo = Database::conn();

    try {
        $pdo->prepare(
            'INSERT INTO duvida_mensagens
                    (duvida_id, autor_tipo, autor_id, autor_nome, texto,
                     anexo_arquivo, anexo_nome, anexo_tamanho)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $duvidaId, $de, $autorId, $autorNome, $texto,
            $anexo['arquivo'] ?? null,
            $anexo['nome_original'] ?? null,
            $anexo['tamanho'] ?? null,
        ]);
    } catch (Throwable $e) {
        duvidas_apagar_anexo($anexo);
        throw $e;
    }

    if ($de === 'escola') {
        $pdo->prepare(
            'UPDATE duvidas SET respondida_em = NOW()
              WHERE id = ? AND respondida_em IS NULL'
        )->execute([$duvidaId]);
        return;
    }

    // O aluno voltou a escrever depois da resposta: prazo novo.
    $pdo->prepare(
        'UPDATE duvidas SET respondida_em = NULL, prazo_em = ?
          WHERE id = ? AND respondida_em IS NOT NULL'
    )->execute([Duvidas::prazoDe(), $duvidaId]);
}


// ============================================================
// O LADO DO ALUNO
// ============================================================

// ------------------------------------------------------------
// GET /aluno/aulas/{id}/duvidas — as dúvidas DELE nesta aula.
//
// 🔒 Só as dele. A conversa é do aluno com a escola, não um
// fórum: colega nenhum lê a pergunta de ninguém.
// ------------------------------------------------------------
function duvidas_do_aluno_na_aula(int $aulaId): void
{
    $ctx = aluno_contexto();

    $stmt = Database::conn()->prepare(
        duvidas_select() . ' WHERE d.unidade_id = ? AND d.matricula = ? AND d.aula_id = ?
                             ORDER BY d.id DESC'
    );
    $stmt->execute([$ctx['unidadeId'], $ctx['matricula'], $aulaId]);

    Http::json([
        'duvidas' => array_map(
            fn(array $d) => Duvidas::formatar($d, true),
            $stmt->fetchAll()
        ),
        // Vai junto pra tela escrever "resposta em até N dias
        // úteis" sem ter uma segunda cópia do número.
        'dias_para_responder' => Duvidas::DIAS_PARA_RESPONDER,
    ]);
}


// ------------------------------------------------------------
// GET /aluno/duvidas — todas as dúvidas do aluno, de todas as
// aulas. É a tela "Minhas dúvidas".
// ------------------------------------------------------------
function duvidas_do_aluno(): void
{
    $ctx = aluno_contexto();

    $stmt = Database::conn()->prepare(
        duvidas_select() . ' WHERE d.unidade_id = ? AND d.matricula = ?
                             ORDER BY d.fechada_em IS NOT NULL, d.id DESC
                             LIMIT 200'
    );
    $stmt->execute([$ctx['unidadeId'], $ctx['matricula']]);
    $linhas = $stmt->fetchAll();

    $saida = array_map(fn(array $d) => Duvidas::formatar($d, true), $linhas);

    $semResposta = 0;
    $novas = 0;
    foreach ($saida as $d) {
        if (!$d['respondida'] && $d['fechada_em'] === null) { $semResposta++; }
        // 🔔 (10/09/2026) resposta que ele ainda não abriu.
        if ($d['nova_resposta']) { $novas++; }
    }

    Http::json([
        'duvidas'             => $saida,
        'sem_resposta'        => $semResposta,
        'novas'               => $novas,
        'dias_para_responder' => Duvidas::DIAS_PARA_RESPONDER,
    ]);
}


// ------------------------------------------------------------
// POST /aluno/aulas/{id}/duvidas — o aluno abre uma dúvida.
//
// Corpo: { assunto, texto } — em JSON, ou em formulário de arquivo
// com o campo `arquivo` junto (📎 02/10/2026).
//
// 🔒 A aula tem que ser do curso DELE e estar LIBERADA. Sem a
// segunda parte, o aluno perguntaria sobre uma aula que ele nem
// pode assistir — e a pergunta em si já entregaria o conteúdo
// dela ("por que na aula 12 o professor diz que...").
// ------------------------------------------------------------
function duvidas_abrir(int $aulaId): void
{
    $ctx = aluno_no_curso_de(aluno_contexto(), 'aula', $aulaId);   // 08/12/2026: aula de outro curso do aluno
    $b   = duvidas_corpo();

    $assunto = trim((string)($b['assunto'] ?? ''));
    if ($assunto === '') {
        Http::error('Dê um título à sua dúvida.', 400);
    }
    $assunto = mb_substr($assunto, 0, 200);

    $texto = duvidas_texto_do_corpo($b, 'texto', duvidas_tem_anexo());

    if ($ctx['cursoId'] <= 0) {
        Http::error('Aula não encontrada.', 404);
    }

    // A aula, e de onde ela vem. Mesma subida do aluno_abrir_aula:
    // aula → disciplina → módulo → curso.
    $stmt = Database::conn()->prepare(
        'SELECT a.id, a.titulo, a.disciplina_id, m.id AS modulo_id, m.curso_id
           FROM aulas a
           JOIN modulos m ON m.id = a.modulo_id
          WHERE a.id = ? AND a.ativo = 1 AND m.ativo = 1 AND m.curso_id = ?'
    );
    $stmt->execute([$aulaId, $ctx['cursoId']]);
    $aula = $stmt->fetch();

    if (!$aula) {
        Http::error('Aula não encontrada.', 404);
    }

    // 🔒 Está liberada pra ele? A mesma pergunta que a rota do
    // vídeo faz, e pelo mesmo motivo.
    $situacao = Trilha::aulaSituacao(
        $aulaId, $ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']
    );
    if ($situacao === null || !$situacao['liberada']) {
        Http::error($situacao['motivo'] ?? 'Esta aula ainda está bloqueada.', 423);
    }

    $disciplinaId = $aula['disciplina_id'] !== null ? (int)$aula['disciplina_id'] : null;

    // 🔑 Para quem vai. NULL = a coordenação (ver lib/Duvidas.php).
    // 📌 08/12/2026 — sem dono na disciplina (ou aula solta, o caso do
    // minicurso), vale o dono do MÓDULO, se tiver.
    $professorId = Duvidas::donoDaDisciplina($disciplinaId)
        ?? Duvidas::donoDoModulo((int)$aula['modulo_id']);

    // O nome do aluno, pra fila mostrar gente e não matrícula.
    $stmt = Database::conn()->prepare(
        'SELECT nome FROM alunos WHERE unidade_id = ? AND matricula = ?'
    );
    $stmt->execute([$ctx['unidadeId'], $ctx['matricula']]);
    $nome = $stmt->fetchColumn() ?: null;

    // 📎 O arquivo é guardado ANTES de a dúvida nascer: se ele for
    // recusado (tipo errado, grande demais), a dúvida não pode
    // ficar criada sem mensagem nenhuma.
    $anexo = duvidas_guardar_anexo();

    // 🔑 Dúvida e primeira mensagem nascem JUNTAS (transação): uma
    // dúvida sem mensagem apareceria na fila sem nada pra ler.
    $pdo = Database::conn();
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO duvidas
                    (unidade_id, matricula, aluno_nome, aula_id, disciplina_id,
                     modulo_id, curso_id, professor_id, assunto, prazo_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $ctx['unidadeId'],
            $ctx['matricula'],
            $nome,
            $aulaId,
            $disciplinaId,
            (int)$aula['modulo_id'],
            (int)$aula['curso_id'],
            $professorId,
            $assunto,
            Duvidas::prazoDe(),
        ]);

        $duvidaId = (int)$pdo->lastInsertId();

        duvidas_gravar_mensagem($duvidaId, 'aluno', null, $nome, $texto, $anexo);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        duvidas_apagar_anexo($anexo);
        throw $e;
    }

    Http::json([
        'id'       => $duvidaId,
        'mensagem' => 'Dúvida enviada. Você recebe a resposta aqui mesmo.',
    ], 201);
}


// ------------------------------------------------------------
// A dúvida, conferindo que ela é MESMO deste aluno.
// ------------------------------------------------------------
function duvidas_do_aluno_ou_404(int $id, array $ctx): array
{
    $stmt = Database::conn()->prepare(
        duvidas_select() . ' WHERE d.id = ? AND d.unidade_id = ? AND d.matricula = ?'
    );
    $stmt->execute([$id, $ctx['unidadeId'], $ctx['matricula']]);
    $duvida = $stmt->fetch();

    // 404 e não 403: não confirmamos que a dúvida de outra pessoa
    // existe, pra não virar um jogo de adivinhar números.
    if (!$duvida) {
        Http::error('Dúvida não encontrada.', 404);
    }

    return $duvida;
}


// ------------------------------------------------------------
// GET /aluno/duvidas/{id} — a conversa, do lado do aluno.
// ------------------------------------------------------------
function duvidas_conversa_do_aluno(int $id): void
{
    $ctx    = aluno_contexto();
    $duvida = duvidas_do_aluno_ou_404($id, $ctx);

    // 🔔 (10/09/2026) ABRIR A CONVERSA É LER: a resposta deixa de
    // ser "nova" e a bolinha do menu apaga. Guarda o número da
    // última mensagem que existe AGORA — o que a escola escrever
    // depois disto volta a ser novidade.
    //
    // As mensagens são buscadas logo abaixo, DEPOIS desta linha:
    // uma resposta que chegue no meio do caminho entra na tela que
    // ele está vendo, e não fica marcada como lida sem ter sido.
    Database::conn()->prepare(
        'UPDATE duvidas
            SET aluno_leu_ate = (SELECT COALESCE(MAX(id), 0)
                                   FROM duvida_mensagens WHERE duvida_id = ?)
          WHERE id = ?'
    )->execute([$id, $id]);
    $duvida['aluno_leu_ate'] = $duvida['ultima_da_escola'] ?? 0;

    Http::json([
        'duvida'              => Duvidas::formatar($duvida, true),
        'mensagens'           => duvidas_mensagens($id),
        'dias_para_responder' => Duvidas::DIAS_PARA_RESPONDER,
    ]);
}


// ------------------------------------------------------------
// POST /aluno/duvidas/{id}/mensagens — o aluno escreve de novo.
//
// 🔑 Escrever numa dúvida FECHADA a REABRE, em vez de recusar. Se
// a resposta não resolveu, obrigar o aluno a abrir outra dúvida
// jogaria fora o contexto todo — e quem responde receberia uma
// pergunta solta, sem a conversa que veio antes.
// ------------------------------------------------------------
function duvidas_aluno_responder(int $id): void
{
    $ctx    = aluno_contexto();
    $duvida = duvidas_do_aluno_ou_404($id, $ctx);
    $texto  = duvidas_texto_do_corpo(duvidas_corpo(), 'texto', duvidas_tem_anexo());

    duvidas_gravar_mensagem($id, 'aluno', null, $duvida['aluno_nome'], $texto, duvidas_guardar_anexo());

    if (!empty($duvida['fechada_em'])) {
        Database::conn()->prepare('UPDATE duvidas SET fechada_em = NULL, fechada_por = NULL WHERE id = ?')
            ->execute([$id]);
    }

    Http::json(['mensagem' => 'Mensagem enviada.'], 201);
}


// ------------------------------------------------------------
// POST /aluno/duvidas/{id}/encerrar — o ALUNO encerra.
//
// 📌 10/09/2026, pedido dela: "para não precisar APENAS a
// coordenação encerrar". E ela escolheu: ele encerra A QUALQUER
// HORA, mesmo sem resposta — a pergunta é dele. Se descobriu
// sozinho, a dúvida sai da fila de quem responde, e a fila escreve
// "Encerrada pelo aluno" pra ninguém achar que ela sumiu.
//
// 🔑 A trava da escola ("responda antes de encerrar") NÃO vale
// aqui, e não é contradição: ela existe pra escola não varrer da
// fila a pergunta de OUTRA pessoa. O aluno encerrando a própria
// pergunta não esconde nada de ninguém.
//
// Igual ao lado da escola: nada é apagado, e escrever de novo
// reabre (duvidas_aluno_responder). Reabrir uma dúvida que nunca
// foi respondida devolve o prazo ANTIGO — encerrar e reabrir não
// pode virar um jeito de ganhar prazo.
// ------------------------------------------------------------
function duvidas_aluno_encerrar(int $id): void
{
    $ctx = aluno_contexto();
    duvidas_do_aluno_ou_404($id, $ctx);   // 🔒 só a dele

    Database::conn()->prepare(
        "UPDATE duvidas SET fechada_em = NOW(), fechada_por = 'aluno'
          WHERE id = ? AND fechada_em IS NULL"
    )->execute([$id]);

    Http::json(['mensagem' => 'Dúvida encerrada.']);
}


// ------------------------------------------------------------
// GET /aluno/duvidas/avisos — 🔔 o número da bolinha do aluno.
//
// 📌 10/09/2026. Escolha dela: o aviso é DENTRO da plataforma (uma
// bolinha no menu), não e-mail nem notificação de celular.
//
// Quantas dúvidas dele têm resposta que ele ainda não abriu. É uma
// conta só, pequena de propósito: a moldura das telas pergunta
// isto a cada troca de tela e a cada minuto.
//
// Conta também a dúvida ENCERRADA: se a escola respondeu e
// encerrou em seguida, a resposta continua sendo novidade pra ele.
// ------------------------------------------------------------
function duvidas_avisos_do_aluno(): void
{
    $ctx = aluno_contexto();

    $stmt = Database::conn()->prepare(
        "SELECT COUNT(*)
           FROM duvidas d
          WHERE d.unidade_id = ? AND d.matricula = ?
            AND EXISTS (SELECT 1 FROM duvida_mensagens m
                         WHERE m.duvida_id = d.id
                           AND m.autor_tipo = 'escola'
                           AND m.id > d.aluno_leu_ate)"
    );
    $stmt->execute([$ctx['unidadeId'], $ctx['matricula']]);

    Http::json(['novas' => (int)$stmt->fetchColumn()]);
}


// ============================================================
// O LADO DE QUEM RESPONDE
// ============================================================

// ------------------------------------------------------------
// GET /duvidas?situacao=abertas|atrasadas|todas
//
// A FILA. Quem é professor vê o que é dele; coordenação e super
// veem a unidade inteira (ver lib/Duvidas.php).
// ------------------------------------------------------------
function duvidas_fila(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $sql     = duvidas_select() . ' WHERE d.unidade_id = ?';
    $valores = [$unidade['id']];

    if (Duvidas::ehSoDoProfessor($payload)) {
        $sql .= ' AND d.professor_id = ?';
        $valores[] = (int)($payload['adminId'] ?? 0);
    }

    $situacao = (string)($_GET['situacao'] ?? 'abertas');
    if ($situacao === 'abertas') {
        $sql .= ' AND d.fechada_em IS NULL';
    }

    // 🔑 A ORDEM É A DA COBRANÇA, não a da chegada: primeiro o que
    // ainda não foi respondido, e dentro disso o mais VELHO em
    // cima — é ele que está mais perto de estourar (ou já
    // estourou). Uma fila ordenada pela chegada esconderia
    // justamente a dúvida esquecida.
    $sql .= ' ORDER BY d.respondida_em IS NOT NULL, d.fechada_em IS NOT NULL,
                       d.prazo_em, d.id
              LIMIT 300';

    $stmt = Database::conn()->prepare($sql);
    $stmt->execute($valores);
    $linhas = $stmt->fetchAll();

    $saida = array_map(fn(array $d) => Duvidas::formatar($d), $linhas);

    // Os dois números que a coordenação usa pra cobrar.
    $abertas = 0;
    $vencidas = 0;
    foreach ($saida as $d) {
        if ($d['fechada_em'] === null) { $abertas++; }
        if ($d['atrasada']) { $vencidas++; }
    }

    Http::json([
        'duvidas' => $saida,
        'resumo'  => [
            'abertas'  => $abertas,
            'vencidas' => $vencidas,
        ],
        'so_minhas'           => Duvidas::ehSoDoProfessor($payload),
        'dias_para_responder' => Duvidas::DIAS_PARA_RESPONDER,
    ]);
}


// ------------------------------------------------------------
// A dúvida, conferindo que este crachá pode vê-la.
// ------------------------------------------------------------
function duvidas_da_escola_ou_404(int $id, array $payload, array $unidade): array
{
    $sql     = duvidas_select() . ' WHERE d.id = ? AND d.unidade_id = ?';
    $valores = [$id, $unidade['id']];

    // 🔒 O porteiro do professor: ele só abre o que é dele. Sem
    // esta linha, trocar o número no endereço mostraria a conversa
    // de qualquer aluno da unidade.
    if (Duvidas::ehSoDoProfessor($payload)) {
        $sql .= ' AND d.professor_id = ?';
        $valores[] = (int)($payload['adminId'] ?? 0);
    }

    $stmt = Database::conn()->prepare($sql);
    $stmt->execute($valores);
    $duvida = $stmt->fetch();

    if (!$duvida) {
        Http::error('Dúvida não encontrada.', 404);
    }

    return $duvida;
}


// ------------------------------------------------------------
// GET /duvidas/{id} — a conversa, do lado de quem responde.
// ------------------------------------------------------------
function duvidas_conversa(int $id): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);
    $duvida  = duvidas_da_escola_ou_404($id, $payload, $unidade);

    Http::json([
        'duvida'              => Duvidas::formatar($duvida),
        'mensagens'           => duvidas_mensagens($id),
        'dias_para_responder' => Duvidas::DIAS_PARA_RESPONDER,
    ]);
}


// ------------------------------------------------------------
// POST /duvidas/{id}/mensagens — a escola responde.
// ------------------------------------------------------------
function duvidas_responder(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = duvidas_corpo();   // 📎 JSON, ou formulário com arquivo
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    duvidas_da_escola_ou_404($id, $payload, $unidade);   // 🔒 porteiro

    $texto = duvidas_texto_do_corpo($b, 'texto', duvidas_tem_anexo());

    duvidas_gravar_mensagem(
        $id,
        'escola',
        (int)($payload['adminId'] ?? 0) ?: null,
        // O nome assinado fica GRAVADO na mensagem: o aluno leu
        // "respondido por Márcia", e é isso que a conversa tem que
        // continuar dizendo mesmo se a conta for apagada.
        (string)($payload['user']['nome'] ?? $payload['nome'] ?? 'Equipe'),
        $texto,
        duvidas_guardar_anexo()
    );

    Http::json(['mensagem' => 'Resposta enviada ao aluno.'], 201);
}


// ------------------------------------------------------------
// POST /duvidas/{id}/fechar — o assunto acabou.
//
// ⚠️ NÃO apaga nada e não impede o aluno de voltar: se ele
// escrever de novo, a dúvida reabre sozinha. Fechar é organização
// da fila, não uma porta trancada na cara dele.
// ------------------------------------------------------------
function duvidas_fechar(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    $duvida  = duvidas_da_escola_ou_404($id, $payload, $unidade);   // 🔒 porteiro

    // 🔑 Fechar sem NENHUMA resposta é recusado. Seria o jeito
    // silencioso de a fila ficar limpa sem o aluno ser atendido —
    // e a dúvida sumiria da cobrança sem ninguém ter respondido.
    if (empty($duvida['respondida_em'])) {
        Http::error('Responda a dúvida antes de encerrar o assunto.', 409);
    }

    Database::conn()->prepare("UPDATE duvidas SET fechada_em = NOW(), fechada_por = 'escola' WHERE id = ?")
        ->execute([$id]);

    Http::json(['mensagem' => 'Assunto encerrado.']);
}


// ------------------------------------------------------------
// POST /duvidas/{id}/reabrir — desfaz o encerrar.
// ------------------------------------------------------------
function duvidas_reabrir(int $id): void
{
    $payload = Auth::requireAdmin();
    $b       = Http::body();
    $unidade = Auth::adminUnidade($payload, $b['unidade'] ?? null);
    duvidas_da_escola_ou_404($id, $payload, $unidade);   // 🔒 porteiro

    Database::conn()->prepare('UPDATE duvidas SET fechada_em = NULL, fechada_por = NULL WHERE id = ?')
        ->execute([$id]);

    Http::json(['mensagem' => 'Assunto reaberto.']);
}


// ------------------------------------------------------------
// GET /duvidas/avisos — 🔔 o número da bolinha do "Dúvidas" no
// painel.
//
// 📌 10/09/2026. Quantas dúvidas estão ESPERANDO RESPOSTA: a
// pergunta nova e o aluno que voltou a escrever (que reabre o
// prazo — ver duvidas_gravar_mensagem). Segue o mesmo porteiro da
// fila: o professor conta só as dele.
//
// 🔑 NÃO É "mensagem não lida", é "mensagem sem resposta". Abrir a
// conversa e não responder NÃO apaga a bolinha — senão bastaria
// espiar pra ela sumir, e a dúvida ficaria esquecida justamente
// por ter sido vista. Por isso a escola não precisa de coluna de
// "leu até": o banco já sabe o que está sem resposta.
// ------------------------------------------------------------
function duvidas_avisos_da_escola(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $sql = 'SELECT COUNT(*) AS aguardando,
                   COALESCE(SUM(prazo_em < ?), 0) AS atrasadas
              FROM duvidas
             WHERE unidade_id = ? AND respondida_em IS NULL AND fechada_em IS NULL';
    // A mesma conta de Duvidas::atrasada(), no hoje da escola.
    $valores = [Trilha::hoje(), $unidade['id']];

    if (Duvidas::ehSoDoProfessor($payload)) {
        $sql .= ' AND professor_id = ?';
        $valores[] = (int)($payload['adminId'] ?? 0);
    }

    $stmt = Database::conn()->prepare($sql);
    $stmt->execute($valores);
    $l = $stmt->fetch();

    Http::json([
        'aguardando' => (int)$l['aguardando'],
        'atrasadas'  => (int)$l['atrasadas'],
    ]);
}


// ------------------------------------------------------------
// GET /professores — quem pode ser dono de uma disciplina.
//
// Serve à lista da tela de disciplina. Traz professores E
// coordenação da unidade: numa escola pequena quem responde a
// dúvida às vezes é a própria coordenadora, e obrigá-la a criar
// uma conta de professor pra isso seria burocracia à toa.
// ------------------------------------------------------------
function duvidas_professores(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $stmt = Database::conn()->prepare(
        "SELECT id, nome, role
           FROM usuarios
          WHERE ativo = 1
            AND (
                  (role IN ('professor', 'unidade') AND (unidade_id = ? OR unidade_id IS NULL))
                  /* 📌 08/12/2026 — coordenador que trabalha nesta unidade */
               OR (role = 'coordenador' AND EXISTS (SELECT 1 FROM usuario_unidades uu
                                                      WHERE uu.usuario_id = usuarios.id AND uu.unidade_id = ?))
                )
          ORDER BY FIELD(role, 'professor', 'coordenador', 'unidade'), nome"
    );
    $stmt->execute([$unidade['id'], $unidade['id']]);

    Http::json(['professores' => array_map(fn(array $u) => [
        'id'    => (int)$u['id'],
        'nome'  => $u['nome'],
        'cargo' => ['professor' => 'Professor', 'coordenador' => 'Coordenador'][$u['role']] ?? 'Coordenação',
    ], $stmt->fetchAll())]);
}


// ------------------------------------------------------------
// GET /duvidas/anexos/{mensagem}?selo=...        → baixa
// GET /duvidas/anexos/{mensagem}?selo=...&ver=1  → abre (PDF/foto)
//
// 📎 02/10/2026. Uma rota só pros dois lados (aluno e escola).
//
// 🔒 Não pede crachá — num clique de link o navegador não manda.
// Quem faz o papel do crachá é o SELO, que só nasce dentro da
// conversa, depois do porteiro (ver duvidas_mensagens), e vence
// em poucos minutos. O arquivo é lido do disco pelo PHP: a pasta
// onde ele mora não é alcançável pelo navegador.
// ------------------------------------------------------------
function duvidas_baixar_anexo(int $mensagemId): void
{
    $selo = (string)($_GET['selo'] ?? '');

    if ($selo === '' || !Auth::conferirAnexo($mensagemId, $selo)) {
        Http::error('Este link expirou. Feche a conversa e abra de novo.', 403);
    }

    $stmt = Database::conn()->prepare(
        'SELECT anexo_arquivo, anexo_nome FROM duvida_mensagens WHERE id = ?'
    );
    $stmt->execute([$mensagemId]);
    $msg = $stmt->fetch();

    if (!$msg || empty($msg['anexo_arquivo'])) {
        Http::error('Arquivo não encontrado.', 404);
    }

    // No chat, a foto também abre (o print do erro é o caso mais
    // comum). Foto não roda como página — a trava continua valendo.
    Conteudo::entregarArquivo(
        Conteudo::caminhoDoUpload('duvidas', (string)$msg['anexo_arquivo']),
        (string)($msg['anexo_nome'] ?? 'arquivo'),
        ($_GET['ver'] ?? '') !== '',
        ['application/pdf', 'image/jpeg', 'image/png']
    );
}
