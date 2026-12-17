<?php
// ============================================================
// Certificados.php — A PROVA DO MINICURSO E O CERTIFICADO (37ª).
//
// 📌 25/11/2026. Pedido dela: "nos minicursos colocar provas para o
// aluno ser aprovado e já receber seu certificado na própria
// plataforma". As regras são DELA (perguntadas com opções):
//
//   • APROVADO = todas as aulas do minicurso assistidas E nota da
//     prova >= 6 (em 10). A prova só ABRE depois de assistir tudo —
//     então "passou na prova" já carrega o "assistiu tudo".
//   • 2 tentativas (a regra de todo exercício, EXERCICIOS_TENTATIVAS).
//     Vale a MELHOR nota. Reprovou nas duas = REPROVADO DE VEZ: não
//     existe botão de nova chance (decisão dela).
//   • o certificado traz CARGA HORÁRIA, CÓDIGO DE AUTENTICIDADE e a
//     ASSINATURA da direção (imagem enviada pelo painel), com a
//     palavra "Direção" embaixo. A NOTA não aparece nele.
//   • o aluno baixa em PDF, na própria plataforma.
//
// 🔑 A REGRA MORA AQUI, num lugar só. A trilha diz se a prova está
// liberada (Trilha.php, 'prova.liberada'); quem diz aprovado,
// reprovado e quem emite é este arquivo — a tela do minicurso, a
// tela do resultado e o download perguntam todos pra ele.
// ============================================================

require_once __DIR__ . '/PdfSimples.php';

final class Certificados
{
    // A nota mínima, EM 10 (decisão dela, 25/11/2026). Se a prova
    // tiver outra nota máxima, a conta é proporcional (6 de 10 = 60%).
    public const NOTA_MINIMA = 6.0;

    // Onde a página pública de conferência mora (vai impresso no PDF).
    public const SITE = 'minhasaulas.etpeducacional.com.br';

    // Sem 0/O, 1/I/L: o código é digitado de um papel.
    private const LETRAS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // A assinatura da direção. Uma só (decisão dela). Fica em
    // uploads/, que tem "Require all denied" — sai só pelo PDF e
    // pela rota do painel.
    private const ASSINATURA_MAX = 2 * 1024 * 1024;

    private const AZUL   = '#1F61AB';   // o azul da logo
    private const VERDE  = '#5FA07E';   // o verde da logo, um tom abaixo pra ler no branco
    private const ESCURO = '#14325C';
    private const CINZA  = '#5B6B82';

    // ------------------------------------------------------------
    // A NOTA EM 10, e a conta do "passou".
    // ------------------------------------------------------------
    public static function notaEm10(float $nota, float $notaMaxima): float
    {
        return $notaMaxima > 0 ? round($nota / $notaMaxima * 10, 2) : 0.0;
    }

    public static function passou(?float $melhorNota, float $notaMaxima): bool
    {
        // O 0.0001 é o arredondamento de quem tirou exatamente 6
        // numa prova de nota máxima "quebrada" (ex.: 7 de 11,67).
        return $melhorNota !== null
            && self::notaEm10($melhorNota, $notaMaxima) >= self::NOTA_MINIMA - 0.0001;
    }

    // ------------------------------------------------------------
    // situacao — A PROVA DESTE MINICURSO PARA ESTE ALUNO.
    //
    // Recebe o módulo do jeito que a Trilha devolve. null = o
    // minicurso não tem prova (aí não há certificado).
    //
    // estado:
    //   'assistir'   → ainda falta aula (a prova está trancada);
    //   'disponivel' → pode fazer (ou refazer, se ainda tem tentativa);
    //   'aprovado'   → nota >= 6: certificado liberado;
    //   'reprovado'  → usou as 2 tentativas sem chegar a 6. De vez.
    // ------------------------------------------------------------
    public static function situacao(array $modulo, int $unidadeId, string $matricula): ?array
    {
        $p = $modulo['prova'] ?? null;
        if (!$p) {
            return null;
        }

        $melhor  = $p['minha_melhor_nota'];
        $maxima  = (float)$p['nota_maxima'];
        $aprovado = self::passou($melhor, $maxima);

        if ($aprovado) {
            $estado = 'aprovado';
        } elseif (!$p['pode_refazer']) {
            $estado = 'reprovado';
        } elseif (empty($p['liberada'])) {
            $estado = 'assistir';
        } else {
            $estado = 'disponivel';
        }

        $codigo = null;
        if ($aprovado) {
            $stmt = Database::conn()->prepare(
                'SELECT codigo FROM certificados WHERE modulo_id = ? AND unidade_id = ? AND matricula = ?'
            );
            $stmt->execute([(int)$modulo['id'], $unidadeId, $matricula]);
            $codigo = $stmt->fetchColumn() ?: null;
        }

        $max = (int)$p['tentativas_max'];

        return [
            'exercicio_id'   => (int)$p['id'],
            'titulo'         => $p['titulo'],
            'estado'         => $estado,
            'nota_minima'    => self::NOTA_MINIMA,
            // A nota sempre em 10 na tela, para bater com o "mínimo 6".
            'melhor_nota'    => $melhor !== null ? self::notaEm10((float)$melhor, $maxima) : null,
            'tentativas'     => (int)$p['minhas_tentativas'],
            'tentativas_max' => $max,
            'restantes'      => $max > 0 ? max(0, $max - (int)$p['minhas_tentativas']) : null,
            'aulas_feitas'   => (int)$modulo['aulas_feitas'],
            'total_aulas'    => (int)$modulo['total_aulas'],
            'carga_horaria'  => $modulo['carga_horaria'] ?? null,
            // Já baixou alguma vez? (o código só nasce no 1º download)
            'codigo'         => $codigo,
        ];
    }

    // ------------------------------------------------------------
    // O minicurso DESTE aluno, montado pela Trilha (a regra de
    // sempre). 404 se não é do curso dele ou não é minicurso.
    // ------------------------------------------------------------
    public static function minicursoDoAluno(int $moduloId, array $ctx): array
    {
        if ($ctx['cursoId'] > 0) {
            foreach (Trilha::montar($ctx['cursoId'], $ctx['unidadeId'], $ctx['matricula']) as $m) {
                if ($m['id'] === $moduloId && !empty($m['minicurso'])) {
                    return $m;
                }
            }
        }
        Http::error('Minicurso não encontrado.', 404);
    }

    // ------------------------------------------------------------
    // emitir — devolve o certificado do aluno, criando na 1ª vez.
    //
    // 🔑 É uma FOTOGRAFIA: nome, minicurso, curso, carga horária e
    // data ficam copiados na tabela. Baixar de novo depois dá o MESMO
    // documento, com o MESMO código — mesmo que a escola renomeie o
    // minicurso — e a página de conferência mostra o que está no papel.
    // ------------------------------------------------------------
    public static function emitir(int $moduloId, array $ctx, string $nomeDoCracha): array
    {
        $m = self::minicursoDoAluno($moduloId, $ctx);
        $s = self::situacao($m, $ctx['unidadeId'], $ctx['matricula']);

        if ($s === null) {
            Http::error('Este minicurso não tem prova com certificado.', 404);
        }
        if ($s['estado'] !== 'aprovado') {
            Http::error(
                'O certificado sai depois da aprovação na prova (nota mínima '
                . self::numero(self::NOTA_MINIMA) . ').',
                409
            );
        }

        $pdo = Database::conn();

        $ja = self::doAluno($moduloId, $ctx['unidadeId'], $ctx['matricula']);
        if ($ja) {
            return $ja;
        }

        $provaId = $s['exercicio_id'];
        $prova   = $m['prova'];

        // O DIA da aprovação: a 1ª tentativa que chegou a 6.
        $stmt = $pdo->prepare(
            'SELECT nota, enviada_em FROM tentativas
              WHERE exercicio_id = ? AND unidade_id = ? AND matricula = ? AND enviada_em IS NOT NULL
              ORDER BY enviada_em, id'
        );
        $stmt->execute([$provaId, $ctx['unidadeId'], $ctx['matricula']]);
        $aprovadoEm = null;
        foreach ($stmt->fetchAll() as $t) {
            if (self::passou((float)$t['nota'], (float)$prova['nota_maxima'])) {
                $aprovadoEm = substr((string)$t['enviada_em'], 0, 10);
                break;
            }
        }
        $aprovadoEm = $aprovadoEm ?? Trilha::hoje();

        // O nome: o do cadastro do aluno (vem do Sponte); o do crachá
        // se o cadastro estiver vazio.
        $stmt = $pdo->prepare('SELECT nome FROM alunos WHERE unidade_id = ? AND matricula = ?');
        $stmt->execute([$ctx['unidadeId'], $ctx['matricula']]);
        $nome = trim((string)($stmt->fetchColumn() ?: ''));
        if ($nome === '') {
            $nome = trim($nomeDoCracha);
        }
        if ($nome === '') {
            Http::error('Não encontrei o seu nome no cadastro. Fale com a secretaria.', 409);
        }

        $stmt = $pdo->prepare('SELECT nome FROM cursos WHERE id = ?');
        $stmt->execute([$ctx['cursoId']]);
        $curso = (string)($stmt->fetchColumn() ?: '');

        $ins = $pdo->prepare(
            'INSERT INTO certificados
                    (codigo, modulo_id, exercicio_id, unidade_id, matricula, aluno_nome,
                     minicurso_titulo, curso_nome, carga_horaria, nota, nota_maxima, aprovado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        // O código é sorteado; se (raríssimo) já existir, sorteia de
        // novo. Se o problema for o OUTRO índice único — o aluno
        // clicou duas vezes e o 1º pedido já gravou —, devolve o dele.
        for ($vez = 0; $vez < 5; $vez++) {
            try {
                $ins->execute([
                    self::novoCodigo(),
                    $moduloId,
                    $provaId,
                    $ctx['unidadeId'],
                    $ctx['matricula'],
                    mb_substr($nome, 0, 160),
                    mb_substr((string)$m['titulo'], 0, 160),
                    mb_substr($curso, 0, 200),
                    $m['carga_horaria'] ?? null,
                    (float)$prova['minha_melhor_nota'],
                    (float)$prova['nota_maxima'],
                    $aprovadoEm,
                ]);
                break;
            } catch (PDOException $e) {
                $ja = self::doAluno($moduloId, $ctx['unidadeId'], $ctx['matricula']);
                if ($ja) {
                    return $ja;
                }
                if ($vez === 4) {
                    throw $e;
                }
            }
        }

        return self::doAluno($moduloId, $ctx['unidadeId'], $ctx['matricula']);
    }

    public static function doAluno(int $moduloId, int $unidadeId, string $matricula): ?array
    {
        $stmt = Database::conn()->prepare(
            'SELECT * FROM certificados WHERE modulo_id = ? AND unidade_id = ? AND matricula = ?'
        );
        $stmt->execute([$moduloId, $unidadeId, $matricula]);
        $c = $stmt->fetch();
        return $c ?: null;
    }

    public static function porCodigo(string $codigo): ?array
    {
        $codigo = self::normalizarCodigo($codigo);
        if ($codigo === null) {
            return null;
        }
        $stmt = Database::conn()->prepare(
            'SELECT c.*, u.nome AS unidade_nome
               FROM certificados c
               LEFT JOIN unidades u ON u.id = c.unidade_id
              WHERE c.codigo = ?'
        );
        $stmt->execute([$codigo]);
        $c = $stmt->fetch();
        return $c ?: null;
    }

    // "abcd 2345-efgh" → "ABCD-2345-EFGH". null se não tem cara de código.
    public static function normalizarCodigo(string $bruto): ?string
    {
        $limpo = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $bruto));
        if (strlen($limpo) !== 12) {
            return null;
        }
        return substr($limpo, 0, 4) . '-' . substr($limpo, 4, 4) . '-' . substr($limpo, 8, 4);
    }

    private static function novoCodigo(): string
    {
        $c = '';
        for ($i = 0; $i < 12; $i++) {
            $c .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }
        return substr($c, 0, 4) . '-' . substr($c, 4, 4) . '-' . substr($c, 8, 4);
    }

    // ------------------------------------------------------------
    // O SELO DO DOWNLOAD.
    //
    // O PDF abre por um link comum, e o navegador não manda o crachá
    // nesse caso — o mesmo problema do material e do anexo. O selo
    // só nasce na rota que conferiu o aluno (ou o painel), vale 10
    // minutos, e o texto assinado começa com "certificado:" para não
    // servir em nenhuma outra porta. Mora aqui (e não no Auth.php)
    // para esta entrega não precisar mexer no Auth.
    // ------------------------------------------------------------
    public static function assinar(string $codigo, int $ttl = 600): string
    {
        $exp = time() + $ttl;
        return $exp . '.' . hash_hmac('sha256', "certificado:{$codigo}:{$exp}", self::segredo());
    }

    public static function conferirSelo(string $codigo, string $selo): bool
    {
        $partes = explode('.', $selo, 2);
        if (count($partes) !== 2) return false;
        [$exp, $sig] = $partes;
        if (!ctype_digit($exp) || time() > (int)$exp) return false;

        $esperado = hash_hmac('sha256', "certificado:{$codigo}:{$exp}", self::segredo());
        return hash_equals($esperado, $sig);
    }

    private static function segredo(): string
    {
        $cfg = require __DIR__ . '/../config/config.php';
        return (string)$cfg['jwt']['secret'];
    }

    public static function enderecoDoPdf(string $codigo): string
    {
        return '/api/certificados/' . $codigo . '/pdf?selo=' . rawurlencode(self::assinar($codigo));
    }

    // ============================================================
    // A ASSINATURA DA DIREÇÃO
    // ============================================================
    private static function caminhoDaAssinatura(): string
    {
        return __DIR__ . '/../uploads/certificado/assinatura.jpg';
    }

    /** @return array{bytes:string,largura:int,altura:int,canais:int}|null */
    public static function lerAssinatura(): ?array
    {
        $caminho = self::caminhoDaAssinatura();
        if (!is_file($caminho)) {
            return null;
        }
        $info = @getimagesize($caminho);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) {
            return null;
        }
        return [
            'bytes'   => (string)file_get_contents($caminho),
            'largura' => (int)$info[0],
            'altura'  => (int)$info[1],
            'canais'  => (int)($info['channels'] ?? 3),
        ];
    }

    // Recebe o arquivo do formulário. A TELA já converte a imagem
    // (PNG, foto…) para JPEG de fundo branco antes de mandar; aqui só
    // se confere que é mesmo um JPEG que o PDF sabe ler.
    public static function guardarAssinatura(array $arquivo): void
    {
        if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            Http::error('Envie a imagem da assinatura.', 400);
        }
        if ((int)$arquivo['size'] > self::ASSINATURA_MAX) {
            Http::error('A imagem da assinatura pode ter até 2 MB.', 413);
        }
        $info = @getimagesize($arquivo['tmp_name']);
        if (!$info || $info[2] !== IMAGETYPE_JPEG || !in_array((int)($info['channels'] ?? 3), [1, 3], true)) {
            Http::error('A assinatura precisa ser uma imagem JPEG.', 415);
        }

        $pasta = dirname(self::caminhoDaAssinatura());
        if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
            Http::error('Não consegui criar a pasta da assinatura no servidor.', 500);
        }
        if (!move_uploaded_file($arquivo['tmp_name'], self::caminhoDaAssinatura())) {
            Http::error('Não consegui guardar a assinatura no servidor.', 500);
        }
    }

    // ============================================================
    // O PDF
    // ============================================================
    public static function pdf(array $c): string
    {
        $pdf = new PdfSimples(true);   // A4 deitado: 297 x 210 mm

        $metricas = self::json('metricas-helvetica.json');
        if ($metricas !== null) {
            $pdf->usarMetricas($metricas);
        }

        $L = $pdf->largura();
        $A = $pdf->altura();
        $meio = $L / 2;

        // Moldura: azul por fora, fio verde por dentro.
        $pdf->retangulo(8, 8, $L - 16, $A - 16, null, self::AZUL, 2.5, 1.4);
        $pdf->retangulo(11.5, 11.5, $L - 23, $A - 23, null, self::VERDE, 1.5, 0.35);

        // A logo, no alto e no meio.
        $logo = self::json('logo-etp.json');
        if ($logo !== null && isset($logo['rgb'], $logo['alfa'])) {
            $lw = 58;
            $lh = $lw * $logo['altura'] / max(1, $logo['largura']);
            $pdf->imagem($meio - $lw / 2, 19, $lw, $lh, $logo, 'logo');
        }

        $pdf->texto($meio, 67, 'CERTIFICADO', 'negrito', 34, self::AZUL, 'centro', 1.6);
        $pdf->texto($meio, 75, 'DE CONCLUSÃO DE MINICURSO', 'negrito', 10.5, self::VERDE, 'centro', 0.9);

        $pdf->texto($meio, 91, 'Certificamos que', 'normal', 12, self::CINZA, 'centro');

        $nome = (string)$c['aluno_nome'];
        $pdf->texto($meio, 104, $nome, 'negrito', $pdf->tamanhoQueCabe($nome, 'negrito', 235, 26, 13), self::ESCURO, 'centro');
        $pdf->linha($meio - 100, 108.5, $meio + 100, 108.5, self::VERDE, 0.4);

        $frase = sprintf(
            'concluiu o minicurso “%s”, do curso %s,%s em %s.',
            $c['minicurso_titulo'],
            $c['curso_nome'],
            $c['carga_horaria'] !== null && (int)$c['carga_horaria'] > 0
                ? ' com carga horária de ' . (int)$c['carga_horaria'] . ((int)$c['carga_horaria'] === 1 ? ' hora,' : ' horas,')
                : '',
            self::dataPorExtenso((string)$c['aprovado_em'])
        );
        // "em 25 de novembro de 2026" não se parte na quebra de linha:
        // os espaços da data viram espaço que não quebra (NBSP).
        $frase = preg_replace_callback(
            '/ em (\d{1,2} de \S+ de \d{4})\.$/u',
            fn(array $x) => ' ' . str_replace(' ', "\u{00A0}", 'em ' . $x[1]) . '.',
            $frase
        );
        $y = 120;
        foreach (array_slice(self::quebrar($pdf, $frase, 'normal', 13, 225), 0, 3) as $linha) {
            $pdf->texto($meio, $y, $linha, 'normal', 13, '#1B2E4D', 'centro');
            $y += 7;
        }

        // ---- Rodapé: código (esquerda), assinatura (meio), data (direita)
        $base = 178;

        $ass = self::lerAssinatura();
        if ($ass !== null) {
            // Cabe numa caixa de 70 x 24 mm, sem distorcer.
            $escala = min(70 / max(1, $ass['largura']), 24 / max(1, $ass['altura']));
            $aw = $ass['largura'] * $escala;
            $ah = $ass['altura'] * $escala;
            $pdf->jpeg($meio - $aw / 2, $base - $ah - 0.8, $aw, $ah, $ass['bytes'], $ass['largura'], $ass['altura'], $ass['canais'], 'assinatura');
        }
        $pdf->linha($meio - 42, $base, $meio + 42, $base, self::ESCURO, 0.35);
        $pdf->texto($meio, $base + 5.5, 'Direção', 'negrito', 11, self::ESCURO, 'centro');
        $pdf->texto($meio, $base + 10, 'ETP Educacional', 'normal', 8, self::CINZA, 'centro');

        $pdf->texto(24, $base - 3, 'Código de autenticidade', 'normal', 7.5, self::CINZA);
        $pdf->texto(24, $base + 3.5, (string)$c['codigo'], 'mono', 12, self::AZUL, 'esquerda', 0.3);
        $pdf->texto(24, $base + 8.5, 'Confira em ' . self::SITE . '/certificado', 'normal', 7, self::CINZA);

        $pdf->texto($L - 24, $base + 3.5, 'Emitido em ' . self::data((string)$c['emitido_em']), 'normal', 8, self::CINZA, 'direita');

        return $pdf->gerar('Certificado — ' . $c['minicurso_titulo']);
    }

    // "2026-11-25" → "25 de novembro de 2026"
    public static function dataPorExtenso(string $data): string
    {
        $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho',
                  'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $d = DateTimeImmutable::createFromFormat('Y-m-d', substr($data, 0, 10));
        if (!$d) {
            return $data;
        }
        return (int)$d->format('j') . ' de ' . $meses[(int)$d->format('n') - 1] . ' de ' . $d->format('Y');
    }

    private static function data(string $dataHora): string
    {
        $d = DateTimeImmutable::createFromFormat('Y-m-d', substr($dataHora, 0, 10));
        return $d ? $d->format('d/m/Y') : $dataHora;
    }

    public static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }

    /** @return string[] */
    private static function quebrar(PdfSimples $pdf, string $texto, string $fonte, float $tamanho, float $largura): array
    {
        $linhas = [];
        $atual  = '';
        // Só o espaço comum quebra (o NBSP da data fica grudado).
        foreach (explode(' ', trim($texto)) as $palavra) {
            if ($palavra === '') {
                continue;
            }
            $teste = $atual === '' ? $palavra : $atual . ' ' . $palavra;
            if ($atual !== '' && $pdf->larguraDoTexto($teste, $fonte, $tamanho) > $largura) {
                $linhas[] = $atual;
                $atual = $palavra;
            } else {
                $atual = $teste;
            }
        }
        if ($atual !== '') {
            $linhas[] = $atual;
        }
        return $linhas;
    }

    private static function json(string $arquivo): ?array
    {
        $caminho = __DIR__ . '/certificado/' . $arquivo;
        $dados = is_file($caminho) ? json_decode((string)file_get_contents($caminho), true) : null;
        return is_array($dados) ? $dados : null;
    }
}
