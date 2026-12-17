<?php
// ============================================================
// certificados.php — O CERTIFICADO DO MINICURSO (37ª, 25/11/2026).
//
// A regra (aprovado, reprovado, nota mínima) mora no
// lib/Certificados.php. Aqui só as portas:
//
//   ALUNO
//   POST /aluno/minicursos/{id}/certificado → emite (na 1ª vez) e
//        devolve o link do PDF, com selo de 10 minutos
//
//   QUALQUER UM (sem login)
//   GET  /certificados/{codigo}/pdf?selo=   → o PDF (o selo é a chave)
//   GET  /certificados/conferir/{codigo}    → a página pública de
//        conferência: "este certificado é verdadeiro?"
//
//   PAINEL
//   GET  /certificados                      → os emitidos na unidade
//   GET  /certificados/{codigo}/link        → link do PDF (reimprimir)
//   GET  /certificados/assinatura           → a assinatura atual
//   POST /certificados/assinatura           → troca (só o super)
// ============================================================


// ------------------------------------------------------------
// POST /aluno/minicursos/{id}/certificado
// ------------------------------------------------------------
function certificados_do_aluno(int $moduloId): void
{
    $ctx  = aluno_no_curso_de(aluno_contexto(), 'modulo', $moduloId);   // 08/12/2026: minicurso de outro curso do aluno
    $p    = Auth::payload();
    $nome = (string)($p['user']['nome'] ?? '');

    $c = Certificados::emitir($moduloId, $ctx, $nome);

    Http::json([
        'codigo' => $c['codigo'],
        'url'    => Certificados::enderecoDoPdf($c['codigo']),
    ]);
}


// ------------------------------------------------------------
// GET /certificados/{codigo}/pdf?selo=
//
// 🔒 Sem crachá (é um link comum), então a chave é o selo — que
// só nasce depois de conferir o aluno dono ou alguém do painel.
// ------------------------------------------------------------
function certificados_pdf(string $codigo): void
{
    $c = Certificados::porCodigo($codigo);
    if (!$c || !Certificados::conferirSelo($c['codigo'], (string)($_GET['selo'] ?? ''))) {
        Http::error('Este link expirou. Volte à plataforma e clique em "Baixar certificado" de novo.', 403);
    }

    $pdf = Certificados::pdf($c);

    // O nome do arquivo sem acento nem espaço: alguns celulares
    // estragam o nome com acento no download.
    // (Tabela própria e não iconv: o iconv de cada servidor translitera
    // diferente — no Windows "á" virava "'a" e o nome saía "b-asico".)
    $base = strtr(mb_strtolower((string)$c['minicurso_titulo']), [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
        'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o',
        'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ]);
    $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
    $arquivo = 'certificado-' . ($base !== '' ? substr($base, 0, 60) : 'minicurso') . '.pdf';

    http_response_code(200);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}


// ------------------------------------------------------------
// GET /certificados/conferir/{codigo} — PÚBLICA, sem login.
//
// É o que a empresa que recebe o certificado consulta. Devolve só
// o que está impresso no papel (sem matrícula, sem nota).
// ------------------------------------------------------------
function certificados_conferir(string $codigo): void
{
    $c = Certificados::porCodigo($codigo);
    if (!$c) {
        Http::error('Não encontramos nenhum certificado com este código.', 404);
    }

    Http::json([
        'codigo'        => $c['codigo'],
        'aluno'         => $c['aluno_nome'],
        'minicurso'     => $c['minicurso_titulo'],
        'curso'         => $c['curso_nome'],
        'carga_horaria' => $c['carga_horaria'] !== null ? (int)$c['carga_horaria'] : null,
        'aprovado_em'   => $c['aprovado_em'],
        'emitido_em'    => substr((string)$c['emitido_em'], 0, 10),
        'unidade'       => $c['unidade_nome'],
    ]);
}


// ------------------------------------------------------------
// GET /certificados — os emitidos na unidade (painel).
// ------------------------------------------------------------
function certificados_listar(): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $stmt = Database::conn()->prepare(
        'SELECT codigo, aluno_nome, matricula, minicurso_titulo, curso_nome, carga_horaria,
                nota, nota_maxima, aprovado_em, emitido_em
           FROM certificados
          WHERE unidade_id = ?
          ORDER BY emitido_em DESC, id DESC
          LIMIT 500'
    );
    $stmt->execute([$unidade['id']]);

    Http::json([
        'certificados' => array_map(fn(array $c) => [
            'codigo'        => $c['codigo'],
            'aluno'         => $c['aluno_nome'],
            'matricula'     => $c['matricula'],
            'minicurso'     => $c['minicurso_titulo'],
            'curso'         => $c['curso_nome'],
            'carga_horaria' => $c['carga_horaria'] !== null ? (int)$c['carga_horaria'] : null,
            // A nota não vai impressa, mas a escola enxerga aqui.
            'nota'          => Certificados::notaEm10((float)$c['nota'], (float)$c['nota_maxima']),
            'aprovado_em'   => $c['aprovado_em'],
            'emitido_em'    => $c['emitido_em'],
        ], $stmt->fetchAll()),
        'tem_assinatura' => Certificados::lerAssinatura() !== null,
    ]);
}


// ------------------------------------------------------------
// GET /certificados/{codigo}/link — o painel reimprime.
// 🔒 Só certificado da unidade de quem pede.
// ------------------------------------------------------------
function certificados_link_do_painel(string $codigo): void
{
    $payload = Auth::requireAdmin();
    $unidade = Auth::adminUnidade($payload);

    $c = Certificados::porCodigo($codigo);
    if (!$c || (int)$c['unidade_id'] !== (int)$unidade['id']) {
        Http::error('Certificado não encontrado.', 404);
    }

    Http::json(['url' => Certificados::enderecoDoPdf($c['codigo'])]);
}


// ------------------------------------------------------------
// GET /certificados/assinatura — a assinatura atual, para a tela
// mostrar (em base64: a imagem mora numa pasta trancada).
// ------------------------------------------------------------
function certificados_assinatura_ver(): void
{
    Auth::requireAdmin();

    $a = Certificados::lerAssinatura();
    Http::json([
        'tem'    => $a !== null,
        'imagem' => $a !== null ? 'data:image/jpeg;base64,' . base64_encode($a['bytes']) : null,
    ]);
}


// ------------------------------------------------------------
// POST /certificados/assinatura — troca a assinatura.
// 🔒 Só o administrador geral: ela sai em TODOS os certificados,
// das 3 unidades, inclusive nos que forem baixados de novo.
// ------------------------------------------------------------
function certificados_assinatura_trocar(): void
{
    Auth::requireSuper();

    Certificados::guardarAssinatura($_FILES['arquivo'] ?? []);

    Http::json(['mensagem' => 'Assinatura guardada.']);
}
