<?php
/**
 * ---------------------------------------------------------------------
 *  PdfSimples — um gerador de PDF pequeno, sem biblioteca de fora
 * ---------------------------------------------------------------------
 *  📌 25/11/2026 — trazido da Agência de Detetives (onde já gerava o
 *  certificado aprovado) para o CERTIFICADO DO MINICURSO do EAD. A
 *  única novidade é o `jpeg()`: a assinatura da direção chega como
 *  JPEG e entra no PDF do jeito que veio, sem o PHP precisar abrir a
 *  imagem (o servidor pode não ter a extensão GD).
 *
 *  Faz só o que o certificado precisa: páginas A4, retângulos
 *  (com canto arredondado), linhas, círculos, texto e imagens — a
 *  logo já preparada (ver `imagem()`) e um JPEG cru (ver `jpeg()`).
 *
 *  Por que não uma biblioteca pronta: a hospedagem não tem Composer e o
 *  projeto sobe por cPanel. Um arquivo só, que a gente entende inteiro,
 *  é mais seguro do que colar uma biblioteca de 2 mil linhas.
 *
 *  As fontes são as 14 "padrão" que todo leitor de PDF já tem
 *  (Helvetica e Courier), então o arquivo não carrega fonte nenhuma.
 *  Acentos do português saem certos pela codificação WinAnsi.
 *
 *  Medidas em MILÍMETROS, com a origem no CANTO DE CIMA à esquerda —
 *  como se pensa numa folha. A conversão para o jeito do PDF (pontos,
 *  origem embaixo) é feita aqui dentro.
 * ---------------------------------------------------------------------
 */

declare(strict_types=1);

final class PdfSimples
{
    public const LARGURA = 210.0;   // A4, em mm
    public const ALTURA  = 297.0;

    /** Nome curto → fonte padrão do PDF */
    private const FONTES = [
        'normal'  => ['F1', 'Helvetica'],
        'negrito' => ['F2', 'Helvetica-Bold'],
        'mono'    => ['F3', 'Courier-Bold'],
    ];

    /** @var array<int,string> O desenho de cada página */
    private array $paginas = [];

    /** @var array<string,array<string,mixed>> Imagens usadas, pelo apelido (Im1...) */
    private array $imagens = [];

    /** Tamanho da folha, em mm. Em pé (padrão, cartões) ou deitada (certificado). */
    private float $largura;
    private float $altura;

    public function __construct(bool $paisagem = false)
    {
        $this->largura = $paisagem ? self::ALTURA : self::LARGURA;
        $this->altura  = $paisagem ? self::LARGURA : self::ALTURA;
    }

    /** @var array<string,array<string,int>>|null Largura real de cada letra (opcional) */
    private ?array $metricas = null;

    /**
     * Liga as larguras REAIS das letras (backend/conteudo/metricas-helvetica.json).
     * Sem isto, vale a média por letra de sempre — os cartões de acesso,
     * já aprovados, continuam exatamente como eram.
     */
    public function usarMetricas(array $metricas): void
    {
        $this->metricas = $metricas;
    }

    public function largura(): float
    {
        return $this->largura;
    }

    public function altura(): float
    {
        return $this->altura;
    }

    private function pt(float $mm): float
    {
        return $mm * 72 / 25.4;
    }

    private function n(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 3, '.', ''), '0'), '.');
    }

    /** "#0F2D5A" → "0.059 0.176 0.353" */
    private function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');

        return implode(' ', array_map(
            fn (string $par): string => $this->n(hexdec($par) / 255),
            str_split($hex, 2)
        ));
    }

    private function desenhar(string $comando): void
    {
        if ($this->paginas === []) {
            $this->novaPagina();
        }

        $this->paginas[array_key_last($this->paginas)] .= $comando . "\n";
    }

    public function novaPagina(): void
    {
        $this->paginas[] = '';
    }

    // =================================================================
    //  FORMAS
    // =================================================================

    /**
     * Retângulo. $preencher e $contorno são cores "#RRGGBB" ou null.
     */
    public function retangulo(
        float $x, float $y, float $largura, float $altura,
        ?string $preencher = null, ?string $contorno = null,
        float $raio = 0, float $espessura = 0.3
    ): void {
        $caminho = $raio > 0
            ? $this->caminhoArredondado($x, $y, $largura, $altura, $raio)
            : sprintf(
                '%s %s %s %s re',
                $this->n($this->pt($x)),
                $this->n($this->pt($this->altura - $y - $altura)),
                $this->n($this->pt($largura)),
                $this->n($this->pt($altura))
            );

        $this->pintar($caminho, $preencher, $contorno, $espessura);
    }

    public function circulo(
        float $cx, float $cy, float $raio,
        ?string $preencher = null, ?string $contorno = null, float $espessura = 0.3
    ): void {
        // Um círculo são 4 curvas de Bézier; 0,5523 é a constante que
        // deixa a curva praticamente redonda.
        $k  = 0.5523 * $raio;
        $px = fn (float $v): string => $this->n($this->pt($v));
        $py = fn (float $v): string => $this->n($this->pt($this->altura - $v));

        $c = sprintf('%s %s m ', $px($cx + $raio), $py($cy));
        $c .= sprintf('%s %s %s %s %s %s c ', $px($cx + $raio), $py($cy - $k), $px($cx + $k), $py($cy - $raio), $px($cx), $py($cy - $raio));
        $c .= sprintf('%s %s %s %s %s %s c ', $px($cx - $k), $py($cy - $raio), $px($cx - $raio), $py($cy - $k), $px($cx - $raio), $py($cy));
        $c .= sprintf('%s %s %s %s %s %s c ', $px($cx - $raio), $py($cy + $k), $px($cx - $k), $py($cy + $raio), $px($cx), $py($cy + $raio));
        $c .= sprintf('%s %s %s %s %s %s c h', $px($cx + $k), $py($cy + $raio), $px($cx + $raio), $py($cy + $k), $px($cx + $raio), $py($cy));

        $this->pintar($c, $preencher, $contorno, $espessura);
    }

    /** Linha reta. $tracejado em mm, ex. [1, 1]. */
    public function linha(
        float $x1, float $y1, float $x2, float $y2,
        string $cor = '#000000', float $espessura = 0.3, array $tracejado = [], bool $pontaRedonda = false
    ): void {
        $traco = $tracejado === []
            ? '[] 0 d'
            : '[' . implode(' ', array_map(fn (float $v): string => $this->n($this->pt($v)), $tracejado)) . '] 0 d';

        $this->desenhar(sprintf(
            'q %s RG %s w %s %s J %s %s m %s %s l S Q',
            $this->rgb($cor),
            $this->n($this->pt($espessura)),
            $traco,
            $pontaRedonda ? '1' : '0',
            $this->n($this->pt($x1)),
            $this->n($this->pt($this->altura - $y1)),
            $this->n($this->pt($x2)),
            $this->n($this->pt($this->altura - $y2))
        ));
    }

    private function pintar(string $caminho, ?string $preencher, ?string $contorno, float $espessura): void
    {
        // (if em vez de `match`: o resto do EAD não usa nada de PHP 8)
        if ($preencher !== null && $contorno !== null) {
            $operador = 'B';
        } elseif ($preencher !== null) {
            $operador = 'f';
        } else {
            $operador = 'S';
        }

        $cores = '';
        if ($preencher !== null) { $cores .= $this->rgb($preencher) . ' rg '; }
        if ($contorno !== null)  { $cores .= $this->rgb($contorno) . ' RG ' . $this->n($this->pt($espessura)) . ' w '; }

        $this->desenhar("q {$cores}{$caminho} {$operador} Q");
    }

    private function caminhoArredondado(float $x, float $y, float $l, float $a, float $r): string
    {
        $r  = min($r, $l / 2, $a / 2);
        $k  = 0.5523 * $r;
        $px = fn (float $v): string => $this->n($this->pt($v));
        $py = fn (float $v): string => $this->n($this->pt($this->altura - $v));

        $d = $x + $l;   // direita
        $b = $y + $a;   // embaixo

        return sprintf('%s %s m ', $px($x + $r), $py($y))
            . sprintf('%s %s l ', $px($d - $r), $py($y))
            . sprintf('%s %s %s %s %s %s c ', $px($d - $r + $k), $py($y), $px($d), $py($y + $r - $k), $px($d), $py($y + $r))
            . sprintf('%s %s l ', $px($d), $py($b - $r))
            . sprintf('%s %s %s %s %s %s c ', $px($d), $py($b - $r + $k), $px($d - $r + $k), $py($b), $px($d - $r), $py($b))
            . sprintf('%s %s l ', $px($x + $r), $py($b))
            . sprintf('%s %s %s %s %s %s c ', $px($x + $r - $k), $py($b), $px($x), $py($b - $r + $k), $px($x), $py($b - $r))
            . sprintf('%s %s l ', $px($x), $py($y + $r))
            . sprintf('%s %s %s %s %s %s c h', $px($x), $py($y + $r - $k), $px($x + $r - $k), $py($y), $px($x + $r), $py($y));
    }

    // =================================================================
    //  IMAGEM
    // =================================================================

    /**
     * Desenha uma imagem já preparada (não lê PNG na hora: o servidor
     * pode não ter a extensão de imagem do PHP). O formato é o do
     * `backend/conteudo/logo-cartao.json`:
     *   largura, altura, rgb (cores cruas, zlib, base64),
     *   alfa (transparência crua, zlib, base64).
     *
     * @param array{largura:int,altura:int,rgb:string,alfa:string} $imagem
     */
    public function imagem(float $x, float $y, float $largura, float $altura, array $imagem, string $chave = 'img'): void
    {
        if (!isset($this->imagens[$chave])) {
            $this->imagens[$chave] = $imagem + ['apelido' => 'Im' . (count($this->imagens) + 1)];
        }

        $apelido = $this->imagens[$chave]['apelido'];

        $this->desenhar(sprintf(
            'q %s 0 0 %s %s %s cm /%s Do Q',
            $this->n($this->pt($largura)),
            $this->n($this->pt($altura)),
            $this->n($this->pt($x)),
            $this->n($this->pt($this->altura - $y - $altura)),
            $apelido
        ));
    }

    /**
     * Desenha um JPEG do jeito que veio (o PDF lê JPEG por dentro,
     * com o filtro DCTDecode). Só RGB ou tons de cinza — CMYK é
     * recusado por quem chama (ver Certificados::lerAssinatura).
     */
    public function jpeg(
        float $x, float $y, float $largura, float $altura,
        string $bytes, int $pxLargura, int $pxAltura, int $canais = 3, string $chave = 'jpeg'
    ): void {
        if (!isset($this->imagens[$chave])) {
            $this->imagens[$chave] = [
                'jpeg'    => $bytes,
                'largura' => $pxLargura,
                'altura'  => $pxAltura,
                'canais'  => $canais,
                'apelido' => 'Im' . (count($this->imagens) + 1),
            ];
        }

        $this->desenhar(sprintf(
            'q %s 0 0 %s %s %s cm /%s Do Q',
            $this->n($this->pt($largura)),
            $this->n($this->pt($altura)),
            $this->n($this->pt($x)),
            $this->n($this->pt($this->altura - $y - $altura)),
            $this->imagens[$chave]['apelido']
        ));
    }

    // =================================================================
    //  TEXTO
    // =================================================================

    /**
     * Escreve texto com a LINHA DE BASE em $y.
     * $alinhar: 'esquerda', 'centro' ou 'direita' (em relação a $x).
     */
    public function texto(
        float $x, float $y, string $texto,
        string $fonte = 'normal', float $tamanho = 10, string $cor = '#000000',
        string $alinhar = 'esquerda', float $espacamento = 0
    ): void {
        [$apelido] = self::FONTES[$fonte] ?? self::FONTES['normal'];

        $largura = $this->larguraDoTexto($texto, $fonte, $tamanho, $espacamento);

        if ($alinhar === 'centro')  { $x -= $largura / 2; }
        if ($alinhar === 'direita') { $x -= $largura; }

        $this->desenhar(sprintf(
            'BT %s rg /%s %s Tf %s Tc %s %s Td (%s) Tj ET',
            $this->rgb($cor),
            $apelido,
            $this->n($tamanho),
            $this->n($this->pt($espacamento)),
            $this->n($this->pt($x)),
            $this->n($this->pt($this->altura - $y)),
            $this->escapar($this->paraWinAnsi($texto))
        ));
    }

    /**
     * Largura aproximada do texto, em mm.
     *
     * Courier é exata (toda letra ocupa 0,6 do tamanho). Para Helvetica
     * usamos uma média por letra — erra por pouco, e só é usada para
     * centralizar e para diminuir o nome que não cabe no cartão.
     */
    public function larguraDoTexto(string $texto, string $fonte, float $tamanho, float $espacamento = 0): float
    {
        $letras = mb_strlen($texto);

        if ($this->metricas !== null && isset($this->metricas[$fonte])) {
            $soma = 0;
            $bytes = $this->paraWinAnsi($texto);
            for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
                $soma += $this->metricas[$fonte][(string) ord($bytes[$i])] ?? 556;
            }
            // milésimos do tamanho → pontos → mm
            return ($soma / 1000 * $tamanho) * 25.4 / 72 + max(0, $letras - 1) * $espacamento;
        }
        $medias = ['mono' => 0.600, 'negrito' => 0.580];
        $media  = $medias[$fonte] ?? 0.530;

        // pontos → mm
        return ($letras * $media * $tamanho) * 25.4 / 72 + max(0, $letras - 1) * $espacamento;
    }

    /**
     * O maior tamanho de letra (até $maximo) em que o texto cabe em
     * $larguraMaxima. Nome comprido diminui em vez de sair do cartão.
     */
    public function tamanhoQueCabe(string $texto, string $fonte, float $larguraMaxima, float $maximo, float $minimo = 6): float
    {
        for ($t = $maximo; $t > $minimo; $t -= 0.5) {
            if ($this->larguraDoTexto($texto, $fonte, $t) <= $larguraMaxima) {
                return $t;
            }
        }

        return $minimo;
    }

    private function paraWinAnsi(string $texto): string
    {
        $convertido = @mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');

        return is_string($convertido) ? $convertido : $texto;
    }

    private function escapar(string $texto): string
    {
        return strtr($texto, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    // =================================================================
    //  MONTAGEM DO ARQUIVO
    // =================================================================

    /** Devolve o PDF pronto, como texto binário. */
    public function gerar(string $titulo = 'Documento'): string
    {
        if ($this->paginas === []) {
            $this->novaPagina();
        }

        $objetos = [];   // número => conteúdo

        // 1 = catálogo, 2 = árvore de páginas, 3..5 = fontes, 6 = informações
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        $numeroDaFonte = 3;
        $recursoFontes = '';
        foreach (self::FONTES as [$apelido, $nome]) {
            $objetos[$numeroDaFonte] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$nome} /Encoding /WinAnsiEncoding >>";
            $recursoFontes .= "/{$apelido} {$numeroDaFonte} 0 R ";
            $numeroDaFonte++;
        }

        $objetos[6] = '<< /Title (' . $this->escapar($this->paraWinAnsi($titulo)) . ') /Producer (ETP Educacional) >>';

        $proximo  = 7;
        $filhos   = [];

        // Imagens: cada uma vira 2 objetos — a transparência (SMask) e as cores
        $recursoImagens = '';
        foreach ($this->imagens as $img) {
            if (isset($img['jpeg'])) {
                $num = $proximo++;
                $espaco = ((int) $img['canais']) === 1 ? '/DeviceGray' : '/DeviceRGB';
                $objetos[$num] = "<< /Type /XObject /Subtype /Image /Width {$img['largura']} /Height {$img['altura']} "
                    . "/ColorSpace {$espaco} /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img['jpeg'])
                    . " >>\nstream\n" . $img['jpeg'] . "\nendstream";
                $recursoImagens .= "/{$img['apelido']} {$num} 0 R ";
                continue;
            }

            $alfa  = base64_decode((string) $img['alfa']);
            $cores = base64_decode((string) $img['rgb']);
            $l = (int) $img['largura'];
            $a = (int) $img['altura'];

            $numAlfa = $proximo++;
            $objetos[$numAlfa] = "<< /Type /XObject /Subtype /Image /Width {$l} /Height {$a} "
                . '/ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($alfa)
                . " >>\nstream\n" . $alfa . "\nendstream";

            $numCores = $proximo++;
            $objetos[$numCores] = "<< /Type /XObject /Subtype /Image /Width {$l} /Height {$a} "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /SMask {$numAlfa} 0 R /Length " . strlen($cores)
                . " >>\nstream\n" . $cores . "\nendstream";

            $recursoImagens .= "/{$img['apelido']} {$numCores} 0 R ";
        }

        $recursoXObject = $recursoImagens === '' ? '' : "/XObject << {$recursoImagens}>> ";
        $largura  = $this->n($this->pt($this->largura));
        $altura   = $this->n($this->pt($this->altura));

        foreach ($this->paginas as $desenho) {
            $conteudo = $proximo++;
            $pagina   = $proximo++;

            $objetos[$conteudo] = '<< /Length ' . strlen($desenho) . " >>\nstream\n" . $desenho . "endstream";
            $objetos[$pagina]   = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$largura} {$altura}] "
                                . "/Resources << /Font << {$recursoFontes}>> {$recursoXObject}>> /Contents {$conteudo} 0 R >>";
            $filhos[] = "{$pagina} 0 R";
        }

        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $filhos) . '] /Count ' . count($filhos) . ' >>';

        ksort($objetos);

        // O arquivo e a tabela de onde cada objeto começa (xref)
        $saida   = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posicao = [];

        foreach ($objetos as $numero => $corpo) {
            $posicao[$numero] = strlen($saida);
            $saida .= "{$numero} 0 obj\n{$corpo}\nendobj\n";
        }

        $inicioXref = strlen($saida);
        $total      = max(array_keys($objetos)) + 1;

        $saida .= "xref\n0 {$total}\n0000000000 65535 f \n";
        for ($i = 1; $i < $total; $i++) {
            $saida .= sprintf("%010d 00000 n \n", $posicao[$i] ?? 0);
        }

        $saida .= "trailer\n<< /Size {$total} /Root 1 0 R /Info 6 0 R >>\nstartxref\n{$inicioXref}\n%%EOF\n";

        return $saida;
    }
}
