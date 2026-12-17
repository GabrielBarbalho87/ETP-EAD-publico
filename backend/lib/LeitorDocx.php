<?php
// ============================================================
// LeitorDocx.php — TRANSFORMA UM ARQUIVO DO WORD EM LINHAS.
//
// O QUE ELE FAZ (e o que NÃO faz)
// -------------------------------
// Ele NÃO entende de questões. O trabalho dele acaba quando o
// documento do Word vira uma lista de linhas simples, assim:
//
//   [ ['texto' => '1) Qual é a capital do Brasil?', 'marcada' => false, ...],
//     ['texto' => 'a) Brasília',                    'marcada' => true,  ...] ]
//
// Quem olha essas linhas e descobre onde começa uma pergunta é o
// ImportadorDeQuestoes. Separado assim porque são dois problemas
// diferentes: ler o Word é mexer com XML, e achar as perguntas é
// mexer com o jeito que o professor escreve. Juntar os dois num
// arquivo só faria uma coisa impossível de testar.
//
// 🔑 POR QUE A FORMATAÇÃO IMPORTA ("marcada")
// A escola respondeu que os professores marcam a alternativa
// certa de duas formas: um gabarito no fim do arquivo, OU a
// alternativa certa em negrito/sublinhado/colorida. A segunda só
// dá pra enxergar olhando a FORMATAÇÃO — se a gente jogasse fora
// o negrito e ficasse só com o texto, essa informação sumiria e
// o professor teria que remarcar tudo na mão.
//
// COMO É UM .DOCX POR DENTRO
// Um zip com XMLs. O texto mora no "word/document.xml", onde:
//   <w:p>   = um parágrafo (uma linha do documento)
//   <w:r>   = um pedaço do parágrafo com a mesma formatação
//   <w:rPr> = a formatação daquele pedaço (negrito, cor…)
//   <w:t>   = o texto em si
// ============================================================

require_once __DIR__ . '/Zip.php';

final class LeitorDocx
{
    private const NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /**
     * Abre o .docx e devolve as linhas dele.
     *
     * Cada linha:
     *   texto   → o que está escrito, já limpo
     *   marcada → algum pedaço com peso visual (negrito, sublinhado,
     *             realce ou cor). É o "esta é a certa" do professor.
     *   lista   → o Word estava numerando sozinho esta linha
     *   nivel   → o recuo dessa numeração (0 = principal)
     *
     * Devolve null se o arquivo não for um Word de verdade.
     */
    public static function linhas(string $caminho): ?array
    {
        $xml = Zip::ler($caminho, 'word/document.xml');
        if ($xml === null || $xml === '') {
            return null;
        }

        // 🔒 libxml_disable_entity_loader não existe mais no PHP 8,
        // mas o LIBXML_NONET fecha a porta que interessa: um XML
        // não vai buscar nada na internet nem no disco do servidor.
        $doc = new DOMDocument();
        $antes = libxml_use_internal_errors(true);
        $abriu = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOENT);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);

        if (!$abriu) {
            return null;
        }

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('w', self::NS);

        $paragrafos = $xpath->query('//w:body//w:p');
        if ($paragrafos === false) {
            return null;
        }

        $linhas = [];
        foreach ($paragrafos as $p) {
            foreach (self::linhasDoParagrafo($p, $xpath) as $linha) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    // ------------------------------------------------------------
    // UM PARÁGRAFO PODE VIRAR MAIS DE UMA LINHA
    //
    // Quem aperta Shift+Enter em vez de Enter cria uma quebra
    // DENTRO do mesmo parágrafo (<w:br/>). Pra quem escreveu, são
    // duas linhas; pro XML, é uma só. Se a gente não separasse, a
    // pergunta e a primeira alternativa virariam a mesma linha e
    // o importador não acharia nenhuma das duas.
    // ------------------------------------------------------------
    private static function linhasDoParagrafo(DOMNode $p, DOMXPath $xpath): array
    {
        $pedacos = [];
        self::colher($p, ['forte' => false], $pedacos);

        // O Word numerando sozinho (aquela lista automática).
        $numPr = $xpath->query('./w:pPr/w:numPr', $p);
        $lista = $numPr !== false && $numPr->length > 0;
        $nivel = 0;
        if ($lista) {
            $ilvl = $xpath->query('./w:pPr/w:numPr/w:ilvl/@w:val', $p);
            if ($ilvl !== false && $ilvl->length > 0) {
                $nivel = (int)$ilvl->item(0)->nodeValue;
            }
        }

        // Junta os pedaços, cortando nas quebras.
        $linhas  = [];
        $atual   = ['texto' => '', 'marcada' => false];
        $fechar  = function () use (&$linhas, &$atual, $lista, $nivel) {
            $texto = self::limpar($atual['texto']);
            if ($texto !== '') {
                $linhas[] = [
                    'texto'   => $texto,
                    'marcada' => $atual['marcada'],
                    'lista'   => $lista,
                    'nivel'   => $nivel,
                ];
            }
            $atual = ['texto' => '', 'marcada' => false];
        };

        foreach ($pedacos as $pedaco) {
            if (isset($pedaco['quebra'])) {
                $fechar();
                continue;
            }
            $atual['texto'] .= $pedaco['texto'];
            if ($pedaco['forte'] && self::valeComoMarca($pedaco['texto'])) {
                $atual['marcada'] = true;
            }
        }
        $fechar();

        return $linhas;
    }

    // ------------------------------------------------------------
    // ANDA PELO XML JUNTANDO TEXTO E FORMATAÇÃO
    // ------------------------------------------------------------
    private static function colher(DOMNode $no, array $fmt, array &$saida): void
    {
        foreach ($no->childNodes as $filho) {
            if ($filho->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $nome = $filho->localName;

            // A formatação do parágrafo inteiro (w:pPr) não é texto.
            if ($nome === 'pPr' || $nome === 'rPr') {
                continue;
            }

            // Texto que alguém APAGOU com o controle de alterações
            // ligado. Ele continua no arquivo, invisível na tela do
            // Word — trazer isso pra cá ressuscitaria questão que o
            // professor tinha tirado.
            if ($nome === 'del' || $nome === 'delText' || $nome === 'delInstrText') {
                continue;
            }

            // Campos automáticos (número de página, sumário…).
            if ($nome === 'instrText' || $nome === 'fldChar') {
                continue;
            }

            if ($nome === 'r') {
                // Um pedaço com formatação própria.
                self::colher($filho, self::formatacaoDoPedaco($filho), $saida);
                continue;
            }

            if ($nome === 't') {
                $saida[] = ['texto' => $filho->textContent, 'forte' => $fmt['forte']];
                continue;
            }

            if ($nome === 'tab') {
                $saida[] = ['texto' => ' ', 'forte' => false];
                continue;
            }

            if ($nome === 'br' || $nome === 'cr') {
                $saida[] = ['quebra' => true];
                continue;
            }

            // Célula de tabela, caixa de texto, hyperlink, o que for:
            // desce mais um nível procurando texto.
            self::colher($filho, $fmt, $saida);
        }
    }

    /**
     * "Este pedaço tem peso visual?"
     *
     * Negrito, sublinhado, realce (aquele marca-texto amarelo) ou
     * cor diferente de preto. São os quatro jeitos que uma pessoa
     * usa pra dizer "olha aqui" num documento — e a escola confirmou
     * que é assim que o professor aponta a alternativa certa.
     */
    private static function formatacaoDoPedaco(DOMNode $r): array
    {
        $forte = false;

        foreach ($r->childNodes as $filho) {
            if ($filho->nodeType !== XML_ELEMENT_NODE || $filho->localName !== 'rPr') {
                continue;
            }

            foreach ($filho->childNodes as $marca) {
                if ($marca->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }

                $val = $marca instanceof DOMElement ? $marca->getAttributeNS(self::NS, 'val') : '';

                switch ($marca->localName) {
                    case 'b':
                        // <w:b/> sozinho = negrito. Com val="0" é o
                        // contrário: "desliga o negrito que vinha do
                        // estilo". Tratar os dois igual marcaria como
                        // certa justamente a alternativa desmarcada.
                        if ($val !== '0' && $val !== 'false') { $forte = true; }
                        break;

                    case 'u':
                        if ($val !== '' && $val !== 'none') { $forte = true; }
                        break;

                    case 'highlight':
                        if ($val !== '' && $val !== 'none') { $forte = true; }
                        break;

                    case 'color':
                        // "auto" e preto são a cor normal do texto.
                        if ($val !== '' && $val !== 'auto' && strtoupper($val) !== '000000') {
                            $forte = true;
                        }
                        break;
                }
            }
        }

        return ['forte' => $forte];
    }

    /**
     * Só conta como marcação se o pedaço em negrito for CONTEÚDO.
     *
     * ⚠️ Isto existe por um motivo prático: muito professor põe a
     * letrinha em negrito ("**a)** Brasília") por estética, em
     * TODAS as alternativas. Sem esta peneira, as quatro sairiam
     * marcadas como certas e a leitura viraria lixo.
     */
    private static function valeComoMarca(string $texto): bool
    {
        $t = trim($texto);
        if ($t === '') {
            return false;
        }
        // Só a letrinha do item ("a", "a)", "(b)") ou só pontuação.
        if (preg_match('/^\(?[a-hA-H]\s*[).\-–:]?\)?$/u', $t)) {
            return false;
        }
        if (preg_match('/^[\s\p{P}\p{S}]+$/u', $t)) {
            return false;
        }
        return true;
    }

    /** Tira espaço duplicado, espaço invisível e as pontas. */
    private static function limpar(string $texto): string
    {
        // Espaço que não quebra (o do Word), tabulação, quebra solta.
        $texto = str_replace(["\xC2\xA0", "\t", "\r", "\n"], ' ', $texto);
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
        return trim($texto);
    }
}
