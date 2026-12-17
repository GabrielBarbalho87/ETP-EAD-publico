<?php
// ============================================================
// Conteudo.php — O PORTEIRO DO CONTEÚDO.
//
// Toda vez que um admin mexe num módulo ou numa aula, alguém
// precisa perguntar: "peraí, isso aí é da SUA unidade mesmo?"
// Quem pergunta é este arquivo.
//
// 🔒 POR QUE ISTO É TÃO IMPORTANTE:
// O admin de Candeias faz login e recebe o crachá dele. Se as
// telas simplesmente confiassem no número que chega do navegador,
// ele poderia trocar "modulo_id=5" por "modulo_id=9" na mão e
// apagar uma aula de Gravatá — sem invadir nada, só mudando um
// número. Isso tem nome (referência insegura a objeto) e é uma
// das falhas mais comuns que existem em sistema de escola.
//
// A regra deste arquivo é simples: o servidor NUNCA acredita no
// número que chegou. Ele vai no banco, sobe a corrente
//     aula → módulo → curso → unidade
// e confere se termina na unidade de quem está pedindo.
//
// E quando não bate, a resposta é "não encontrado" (404), não
// "proibido" (403). De propósito: "proibido" confirmaria que a
// aula 9 existe. "Não encontrado" não conta nada.
// ============================================================

class Conteudo
{
    // ------------------------------------------------------------
    // O curso é desta unidade? Devolve o curso; se não for, encerra.
    // ------------------------------------------------------------
    public static function curso(int $cursoId, int $unidadeId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT id, unidade_id, sponte_curso_id, nome, ativo
               FROM cursos
              WHERE id = ? AND unidade_id = ?'
        );
        $stmt->execute([$cursoId, $unidadeId]);
        $curso = $stmt->fetch();

        if (!$curso) {
            Http::error('Curso não encontrado.', 404);
        }
        return $curso;
    }

    // ------------------------------------------------------------
    // O módulo é desta unidade? Sobe a corrente módulo → curso.
    // Devolve o módulo já com o nome do curso junto (útil na tela).
    // ------------------------------------------------------------
    public static function modulo(int $moduloId, int $unidadeId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT m.*, c.nome AS curso_nome, c.unidade_id
               FROM modulos m
               JOIN cursos c ON c.id = m.curso_id
              WHERE m.id = ? AND c.unidade_id = ?'
        );
        $stmt->execute([$moduloId, $unidadeId]);
        $modulo = $stmt->fetch();

        if (!$modulo) {
            Http::error('Módulo não encontrado.', 404);
        }
        return $modulo;
    }

    // ------------------------------------------------------------
    // A disciplina é desta unidade? Sobe a corrente
    // disciplina → módulo → curso → unidade.
    //
    // Devolve a disciplina já com o módulo e o curso junto, porque
    // quem chama quase sempre precisa dos dois pra montar a tela.
    // ------------------------------------------------------------
    public static function disciplina(int $disciplinaId, int $unidadeId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT d.*, m.titulo AS modulo_titulo, m.numero AS modulo_numero,
                    m.curso_id, c.nome AS curso_nome
               FROM disciplinas d
               JOIN modulos m ON m.id = d.modulo_id
               JOIN cursos  c ON c.id = m.curso_id
              WHERE d.id = ? AND c.unidade_id = ?'
        );
        $stmt->execute([$disciplinaId, $unidadeId]);
        $disciplina = $stmt->fetch();

        if (!$disciplina) {
            Http::error('Disciplina não encontrada.', 404);
        }
        return $disciplina;
    }

    // ------------------------------------------------------------
    // A aula é desta unidade? Sobe a corrente inteira:
    // aula → módulo → curso → unidade.
    // ------------------------------------------------------------
    public static function aula(int $aulaId, int $unidadeId): array
    {
        $stmt = Database::conn()->prepare(
            'SELECT a.*, m.titulo AS modulo_titulo, m.curso_id, c.nome AS curso_nome
               FROM aulas a
               JOIN modulos m ON m.id = a.modulo_id
               JOIN cursos  c ON c.id = m.curso_id
              WHERE a.id = ? AND c.unidade_id = ?'
        );
        $stmt->execute([$aulaId, $unidadeId]);
        $aula = $stmt->fetch();

        if (!$aula) {
            Http::error('Aula não encontrada.', 404);
        }
        return $aula;
    }

    // ------------------------------------------------------------
    // proximaOrdem — descobre em que posição a próxima coisa entra.
    //
    // Se o módulo já tem as aulas 1, 2 e 3, a próxima é a 4.
    // Serve pro admin não precisar digitar o número na mão.
    // ------------------------------------------------------------
    public static function proximaOrdem(string $tabela, string $colunaPai, int $paiId): int
    {
        // ⚠️ O nome da tabela e da coluna NÃO pode vir do navegador —
        // nome de tabela não dá pra passar como "?" no PDO, então a
        // única proteção é esta lista fechada aqui embaixo. Quem
        // chama esta função é o nosso próprio código, com texto fixo.
        //
        // ⚠️ A aula aparece com DUAS colunas possíveis: a ordem dela
        // é contada dentro da DISCIPLINA quando ela tem uma, e dentro
        // do MÓDULO quando ela é solta (o caso de todo o conteúdo
        // cadastrado antes de 29/08/2026). Duas disciplinas podem ter
        // aulas 1, 2 e 3 cada uma sem conflito, porque a listagem
        // sempre ordena por (ordem da disciplina, ordem da aula).
        $permitido = [
            'modulos'     => ['curso_id'],
            'aulas'       => ['modulo_id', 'disciplina_id'],
            'disciplinas' => ['modulo_id'],
        ];
        if (!in_array($colunaPai, $permitido[$tabela] ?? [], true)) {
            throw new RuntimeException('Tabela ou coluna não permitida em proximaOrdem');
        }

        $stmt = Database::conn()->prepare(
            "SELECT COALESCE(MAX(ordem), 0) + 1 FROM {$tabela} WHERE {$colunaPai} = ?"
        );
        $stmt->execute([$paiId]);
        return (int)$stmt->fetchColumn();
    }

    // ------------------------------------------------------------
    // videoId — TRADUZ O QUE O ADMIN COLOU NUM ID DE VÍDEO.
    //
    // Na vida real ninguém digita o ID do vídeo: a pessoa abre o
    // YouTube, aperta "compartilhar" e cola o link inteiro. Então o
    // servidor aceita o link e tira o ID de dentro dele.
    //
    // 🎬 Por que guardar só o ID e não o link: no dia em que a
    // escola sair do YouTube pro serviço pago, o que muda é a CASA
    // do vídeo, não o vídeo. Guardando só o número da casa, a
    // troca é num lugar só. (Está explicado no schema.sql também.)
    //
    // Aceita, por exemplo:
    //   https://www.youtube.com/watch?v=dQw4w9WgXcQ
    //   https://youtu.be/dQw4w9WgXcQ
    //   https://www.youtube.com/embed/dQw4w9WgXcQ
    //   https://www.youtube.com/live/dQw4w9WgXcQ
    //   dQw4w9WgXcQ            (o ID puro, se a pessoa já souber)
    // ------------------------------------------------------------
    public static function videoId(string $provedor, string $entrada): string
    {
        $entrada = trim($entrada);
        if ($entrada === '') {
            Http::error('Informe o link do vídeo da aula.', 400);
        }

        if ($provedor === 'youtube') {
            // O ID do YouTube tem 11 caracteres: letras, números,
            // traço e sublinhado. Estes são os formatos de link.
            $padroes = [
                '~[?&]v=([A-Za-z0-9_-]{11})~',        // .../watch?v=ID
                '~youtu\.be/([A-Za-z0-9_-]{11})~',    // youtu.be/ID
                '~/embed/([A-Za-z0-9_-]{11})~',       // .../embed/ID
                '~/live/([A-Za-z0-9_-]{11})~',        // .../live/ID
                '~/shorts/([A-Za-z0-9_-]{11})~',      // .../shorts/ID
            ];
            foreach ($padroes as $padrao) {
                if (preg_match($padrao, $entrada, $m)) {
                    return $m[1];
                }
            }
            // Não era link: será que já é o ID puro?
            if (preg_match('~^[A-Za-z0-9_-]{11}$~', $entrada)) {
                return $entrada;
            }
            Http::error(
                'Não consegui entender esse link do YouTube. Cole o endereço '
                . 'que aparece na barra do navegador quando o vídeo está aberto.',
                400
            );
        }

        // Os provedores pagos (Vimeo, Panda, Bunny) entram aqui no
        // dia da migração. Por enquanto guardamos o que veio, só
        // limpando caracteres estranhos.
        $limpo = preg_replace('~[^A-Za-z0-9_\-]~', '', $entrada);
        if ($limpo === '') {
            Http::error('Identificador de vídeo inválido.', 400);
        }
        return $limpo;
    }

    // ------------------------------------------------------------
    // urlSegura — CONFERE O LINK QUE O PROFESSOR COLOU.
    //
    // 🔒 POR QUE ISTO EXISTE, e não é frescura:
    // um endereço não precisa começar com "http". Ele pode começar
    // com "javascript:" — e aí o que está escrito depois dos dois
    // pontos VIRA CÓDIGO RODANDO no navegador do aluno na hora em
    // que ele clica no link. Dá para roubar a sessão dele assim.
    // Existe também o "data:", que serve para embutir uma página
    // inteira dentro do próprio endereço.
    //
    // Então a regra é ao contrário do que parece natural: em vez de
    // procurar o que é perigoso (a lista de coisas ruins nunca
    // acaba), a gente só aceita as DUAS coisas que sabemos que são
    // seguras — http e https. Qualquer outra coisa é recusada.
    //
    // Também é gentil: se a pessoa colar "gov.br/saude" sem o
    // "https://" na frente, a gente completa. Isso acontece o tempo
    // todo, porque o navegador esconde o começo do endereço.
    // ------------------------------------------------------------
    public static function urlSegura(string $entrada): string
    {
        $url = trim($entrada);
        if ($url === '') {
            Http::error('O link está vazio.', 400);
        }
        if (mb_strlen($url) > 500) {
            Http::error('Esse link é longo demais.', 400);
        }

        // Sem esquema e parecendo um endereço? Completa com https.
        if (!preg_match('~^[a-zA-Z][a-zA-Z0-9+.\-]*:~', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        $partes = parse_url($url);
        if ($partes === false || empty($partes['scheme']) || empty($partes['host'])) {
            Http::error('Não consegui entender esse link. Confira o endereço.', 400);
        }

        // 🔒 A lista fechada. Só estes dois passam.
        $esquema = strtolower($partes['scheme']);
        if ($esquema !== 'http' && $esquema !== 'https') {
            Http::error('O link precisa começar com http:// ou https://', 400);
        }

        // 🔒 Endereço com usuário e senha embutidos (http://alguem:senha@site)
        // é truque clássico para o aluno achar que está indo para um
        // lugar e ir para outro. Não passa.
        if (isset($partes['user']) || isset($partes['pass'])) {
            Http::error('Esse formato de link não é aceito.', 400);
        }

        return $url;
    }

    // ------------------------------------------------------------
    // guardarUpload — RECEBE UM ARQUIVO E GUARDA COM SEGURANÇA.
    //
    // Aceitar arquivo de fora é a porta mais usada para invadir um
    // site de escola. Os cuidados, um por um:
    //
    // 1) 🔒 O NOME DO ARQUIVO É INVENTADO POR NÓS. Se guardássemos
    //    o nome que veio, alguém poderia mandar um arquivo chamado
    //    "../../public/index.php" e sobrescrever o sistema. Com
    //    nome sorteado (a7f3b2...), isso é impossível.
    //
    // 2) 🔒 A EXTENSÃO SAI DO TIPO REAL, não do nome. Um arquivo
    //    chamado "trabalho.pdf" pode ser um programa por dentro.
    //    O finfo abre o arquivo e olha o conteúdo de verdade; se
    //    não bater com a lista permitida, o arquivo é recusado.
    //
    // 3) 🔒 ELE VAI PARA FORA DA PARTE PÚBLICA DO SITE, numa pasta
    //    com PHP desligado pelo .htaccess. Mesmo que algo perigoso
    //    passe, não tem como ser executado — só baixado.
    //
    // Devolve ['arquivo' => nome novo, 'nome_original' => ..., 'tamanho' => ...].
    //
    // $maxMb: um teto MENOR que o do config para quem precisar
    // (o anexo do chat de dúvidas usa 10 MB — 02/10/2026). Nunca
    // passa do config: ele é o limite da casa.
    // ------------------------------------------------------------
    public static function guardarUpload(array $arquivo, string $subpasta = 'materiais', ?int $maxMb = null): array
    {
        $cfg = require __DIR__ . '/../config/config.php';
        if ($maxMb !== null) {
            $cfg['max_upload_mb'] = min((int)$cfg['max_upload_mb'], $maxMb);
        }

        // --- 1. O upload chegou inteiro? ---
        $erro = $arquivo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
            Http::error('O arquivo é grande demais.', 413);
        }
        if ($erro !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'] ?? '')) {
            Http::error('Não consegui receber o arquivo. Tente enviar de novo.', 400);
        }

        // --- 2. Cabe no limite? ---
        $maxBytes = (int)$cfg['max_upload_mb'] * 1024 * 1024;
        $tamanho  = (int)($arquivo['size'] ?? 0);
        if ($tamanho <= 0) {
            Http::error('O arquivo chegou vazio.', 400);
        }
        if ($tamanho > $maxBytes) {
            Http::error('O arquivo passa de ' . (int)$cfg['max_upload_mb'] . ' MB.', 413);
        }

        // --- 3. 🔒 O que ele É de verdade? ---
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $arquivo['tmp_name']) : null;
        if ($finfo) { finfo_close($finfo); }

        // ------------------------------------------------------------
        // 🪤 02/10/2026 — O WORD QUE O finfo CHAMA DE "ZIP".
        //
        // Ela anexou um .docx de verdade no chat e levou "tipo não
        // aceito". O motivo: o finfo só reconhece um .docx quando a
        // PRIMEIRA peça de dentro dele é a "[Content_Types].xml" —
        // é assim que o Word salva. Mas .docx gerado pelo Google
        // Docs, por sites e por programas costuma vir com as peças
        // em outra ordem, e aí o finfo diz só "application/zip".
        // (Reproduzido aqui: o mesmo arquivo, reordenado, vira zip.)
        //
        // 🔒 A correção NÃO aceita zip. Ela ABRE o zip e confere se
        // tem o "word/document.xml" dentro — o coração de todo
        // documento do Word (a mesma prova que o importador de
        // questões já usa). Zip qualquer continua recusado.
        //
        // O "octet-stream" ("binário sem nome") entra pelo mesmo
        // motivo: há versões do finfo que respondem isso no lugar de
        // "zip" para o mesmo arquivo. A prova exigida é a mesma.
        // ------------------------------------------------------------
        if (in_array($mime, ['application/zip', 'application/octet-stream'], true)
            && Zip::ehDocx($arquivo['tmp_name'])) {
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }

        if (!$mime || !in_array($mime, $cfg['upload_mimes'], true)) {
            Http::error('Tipo de arquivo não aceito. Envie PDF, Word ou imagem.', 415);
        }

        // A extensão vem da NOSSA tabela, nunca do nome enviado.
        $extensoes = [
            'application/pdf'  => 'pdf',
            'image/jpeg'       => 'jpg',
            'image/png'        => 'png',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        $ext = $extensoes[$mime] ?? 'bin';

        // --- 4. Guarda com nome sorteado ---
        $pasta = rtrim($cfg['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR . $subpasta;
        if (!is_dir($pasta) && !@mkdir($pasta, 0775, true) && !is_dir($pasta)) {
            error_log('[ETP-EAD] nao consegui criar a pasta de upload: ' . $pasta);
            Http::error('Não foi possível guardar o arquivo agora.', 500);
        }

        $nome = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($arquivo['tmp_name'], $pasta . DIRECTORY_SEPARATOR . $nome)) {
            error_log('[ETP-EAD] falha ao mover upload para ' . $pasta);
            Http::error('Não foi possível guardar o arquivo agora.', 500);
        }

        // O nome bonito é só TEXTO para mostrar na tela. Tiramos
        // barras e pontos duplos por precaução, para ele nunca poder
        // ser confundido com um caminho de pasta.
        $bonito = (string)($arquivo['name'] ?? 'arquivo');
        $bonito = str_replace(['/', '\\', '..'], '', $bonito);
        $bonito = mb_substr(trim($bonito), 0, 255);

        return [
            'arquivo'       => $nome,
            'nome_original' => $bonito !== '' ? $bonito : 'arquivo.' . $ext,
            'tamanho'       => $tamanho,
        ];
    }

    // ------------------------------------------------------------
    // caminhoDoUpload — onde mora no disco um arquivo guardado
    // pelo guardarUpload.
    //
    // 🔒 basename() garante que, mesmo se o banco tivesse algo
    // estranho gravado, não dá para escapar da pasta de uploads.
    // ------------------------------------------------------------
    public static function caminhoDoUpload(string $subpasta, string $arquivo): string
    {
        $cfg = require __DIR__ . '/../config/config.php';
        return rtrim($cfg['uploads_dir'], '/\\') . DIRECTORY_SEPARATOR
             . $subpasta . DIRECTORY_SEPARATOR . basename($arquivo);
    }

    // ------------------------------------------------------------
    // entregarArquivo — MANDA UM ARQUIVO GUARDADO PRO NAVEGADOR.
    //
    // Saiu de dentro do materiais_baixar em 02/10/2026, quando o
    // chat de dúvidas ganhou anexo: as duas entregas têm que ter
    // EXATAMENTE as mesmas travas, e duas cópias acabariam
    // diferentes um dia.
    //
    // $ver      → a pessoa pediu pra ABRIR em vez de baixar.
    // $abriveis → os tipos que podem ser abertos (o material abre
    //             só PDF; o chat abre PDF e foto).
    //
    // 🔒 A TRAVA, que é o coração disto: "abrir" vale SÓ para os
    // tipos da lista, e o tipo é lido do CONTEÚDO do arquivo agora
    // (`finfo`), não da extensão, não do nome enviado, não do que o
    // banco diz. "attachment" é o que impede um arquivo malandro de
    // virar PÁGINA rodando no nosso endereço — quem consegue rodar
    // página aqui rouba a sessão de quem abrir. PDF vai pro leitor
    // do navegador e foto vira só imagem: nenhum dos dois roda como
    // página, então a porta continua fechada.
    //
    // ⚠️ O `nosniff` FICA NOS DOIS CAMINHOS. Sem ele o navegador
    // "adivinharia" o tipo e a trava acima não valeria nada.
    // ------------------------------------------------------------
    public static function entregarArquivo(
        string $caminho,
        string $nomeOriginal,
        bool $ver,
        array $abriveis = ['application/pdf']
    ): void {
        if (!is_file($caminho)) {
            error_log('[ETP-EAD] arquivo sumido do disco: ' . $caminho);
            Http::error('Arquivo não encontrado.', 404);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? (finfo_file($finfo, $caminho) ?: 'application/octet-stream')
                        : 'application/octet-stream';
        if ($finfo) { finfo_close($finfo); }

        $paraVer = $ver && in_array($mime, $abriveis, true);

        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: ' . ($paraVer ? 'inline' : 'attachment') . '; filename="'
             . str_replace(['"', "\r", "\n"], '', $nomeOriginal) . '"');
        header('Cache-Control: private, max-age=0, no-store');

        // O mesmo cabeçalho que todas as respostas do sistema já
        // mandam: ninguém enquadra isto dentro de outro site. A aba
        // nova não é um quadro, então não muda nada pra quem abre.
        header('X-Frame-Options: DENY');

        readfile($caminho);
        exit;
    }
}
