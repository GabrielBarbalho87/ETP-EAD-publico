<?php
// ============================================================
// Zip.php — TIRA UM ARQUIVO DE DENTRO DE UM .ZIP.
//
// POR QUE ISTO EXISTE
// -------------------
// Um arquivo .docx (Word) é, por dentro, um zip: uma pastinha
// compactada com vários arquivos XML. Pra ler as questões que o
// professor escreveu, a gente precisa abrir esse zip e pegar o
// "word/document.xml" de dentro.
//
// O PHP tem uma classe pronta pra isso (ZipArchive) — mas ela é
// uma EXTENSÃO, que pode estar desligada. No XAMPP do computador
// dela ela está desligada (conferido em 21/08/2026), e no
// servidor da escola a gente não manda instalar nada.
//
// 🔑 A DECISÃO: usar a ZipArchive QUANDO ELA EXISTE, e ter um
// plano B escrito à mão que lê o zip byte a byte. O plano B usa
// só o gzinflate(), que vem junto do PHP em qualquer instalação.
// Assim isto funciona nos dois lugares e nunca dá "não instalado"
// na cara da pessoa.
//
// Não é um leitor de zip completo — é o suficiente pra .docx:
// arquivos pequenos, sem senha, sem ZIP64. É de propósito: quanto
// menos ele tenta fazer, menos ele tem como errar.
// ============================================================

final class Zip
{
    /** Um .docx nunca chega perto disso. O limite existe pra um
     *  zip malandro não estourar a memória do servidor ao
     *  descompactar (o famoso "zip bomba"). */
    private const MAX_DESCOMPACTADO = 25 * 1024 * 1024;   // 25 MB

    /**
     * Devolve o conteúdo de UM arquivo de dentro do zip.
     * Devolve null se o zip não abre ou o arquivo não está lá.
     */
    public static function ler(string $caminhoDoZip, string $arquivoDentro): ?string
    {
        if (!is_file($caminhoDoZip)) {
            return null;
        }

        // --- Caminho preferido: a extensão do PHP, se existir ---
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($caminhoDoZip) === true) {
                $conteudo = $zip->getFromName($arquivoDentro);
                $zip->close();
                if ($conteudo !== false) {
                    return $conteudo;
                }
                // Achou o zip mas não o arquivo: não adianta tentar
                // o plano B, a resposta seria a mesma.
                return null;
            }
            // Não abriu: cai no plano B, vai que é implicância dela.
        }

        return self::lerNaMao($caminhoDoZip, $arquivoDentro);
    }

    /**
     * Diz se o arquivo é mesmo um .docx — não pelo nome nem pelo
     * que o navegador falou, mas por ter lá dentro o
     * "word/document.xml", que é o coração de todo documento do
     * Word. É a única conferência que não dá pra fraudar
     * renomeando o arquivo.
     */
    public static function ehDocx(string $caminho): bool
    {
        return self::ler($caminho, 'word/document.xml') !== null;
    }

    // ------------------------------------------------------------
    // O PLANO B — LENDO O ZIP BYTE A BYTE
    //
    // Um zip termina com um "índice" (o diretório central) que diz
    // quais arquivos existem e onde cada um começa. A gente acha
    // esse índice no fim do arquivo, procura o nome que interessa,
    // pula até o lugar dele e descompacta só aquele pedaço.
    // ------------------------------------------------------------
    private static function lerNaMao(string $caminho, string $procurado): ?string
    {
        $bytes = @file_get_contents($caminho);
        if ($bytes === false || strlen($bytes) < 22) {
            return null;
        }

        // --- 1. Achar o fim do índice (a marca "PK\x05\x06") ---
        // Ele fica nos últimos bytes, mas pode ter um comentário
        // depois — por isso a procura é de trás pra frente.
        $fim = strrpos($bytes, "PK\x05\x06");
        if ($fim === false) {
            return null;
        }

        $totalEntradas = self::u16($bytes, $fim + 10);
        $inicioIndice  = self::u32($bytes, $fim + 16);
        if ($inicioIndice <= 0 || $inicioIndice >= strlen($bytes)) {
            return null;
        }

        // --- 2. Andar pelo índice procurando o nome ---
        $p = $inicioIndice;
        for ($i = 0; $i < $totalEntradas; $i++) {
            if (substr($bytes, $p, 4) !== "PK\x01\x02") {
                return null;   // índice estragado
            }

            $metodo     = self::u16($bytes, $p + 10);
            $tamComp    = self::u32($bytes, $p + 20);
            $tamCru     = self::u32($bytes, $p + 24);
            $tamNome    = self::u16($bytes, $p + 28);
            $tamExtra   = self::u16($bytes, $p + 30);
            $tamComent  = self::u16($bytes, $p + 32);
            $ondeComeca = self::u32($bytes, $p + 42);
            $nome       = substr($bytes, $p + 46, $tamNome);

            if ($nome === $procurado) {
                return self::desempacotar($bytes, $ondeComeca, $metodo, $tamComp, $tamCru);
            }

            $p += 46 + $tamNome + $tamExtra + $tamComent;
            if ($p >= strlen($bytes)) {
                return null;
            }
        }

        return null;   // o índice acabou e o arquivo não estava lá
    }

    /** Pula o cabeçalho do arquivo e descompacta o miolo. */
    private static function desempacotar(
        string $bytes,
        int $ondeComeca,
        int $metodo,
        int $tamComp,
        int $tamCru
    ): ?string {
        if (substr($bytes, $ondeComeca, 4) !== "PK\x03\x04") {
            return null;
        }

        // ⚠️ O cabeçalho de cada arquivo tem tamanho VARIÁVEL: 30
        // bytes fixos + o nome + os "extras". Sem somar os dois
        // últimos, a gente começaria a ler no lugar errado.
        $tamNome  = self::u16($bytes, $ondeComeca + 26);
        $tamExtra = self::u16($bytes, $ondeComeca + 28);
        $dados    = substr($bytes, $ondeComeca + 30 + $tamNome + $tamExtra, $tamComp);

        // 🔒 A trava do "zip bomba": um arquivinho de 1 MB pode
        // dizer que vira 4 GB depois de aberto. A gente confere o
        // tamanho ANUNCIADO antes de gastar memória com ele.
        if ($tamCru > self::MAX_DESCOMPACTADO) {
            return null;
        }

        if ($metodo === 0) {
            return $dados;                       // guardado sem compactar
        }
        if ($metodo === 8) {
            $aberto = @gzinflate($dados);        // o jeito normal
            return $aberto === false ? null : $aberto;
        }

        return null;   // compactação exótica: não é caso de .docx
    }

    private static function u16(string $s, int $pos): int
    {
        $v = @unpack('v', substr($s, $pos, 2));
        return $v ? (int)$v[1] : 0;
    }

    private static function u32(string $s, int $pos): int
    {
        $v = @unpack('V', substr($s, $pos, 4));
        return $v ? (int)$v[1] : 0;
    }
}
