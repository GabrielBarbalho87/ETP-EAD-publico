<?php
// ============================================================
// Http.php — Utilitários de requisição/resposta HTTP em JSON
// e configuração de CORS. Centraliza o formato das respostas.
// ============================================================

class Http
{
    // Aplica os cabeçalhos de CORS (permite o frontend em dev chamar a API).
    public static function cors(): void
    {
        $cfg    = require __DIR__ . '/../config/config.php';
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if (in_array($origin, $cfg['cors_origins'], true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Access-Control-Allow-Credentials: true');
        }
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept');
        header('Vary: Origin');

        // Requisição de "preflight" do navegador — responde vazio e encerra.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    // Lê e decodifica o corpo JSON da requisição.
    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) return [];
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    // Impede que navegador/proxy guardem (cacheiem) as respostas da API.
    // Sem isto, listas (aulas, notas...) podem vir "velhas" depois de uma
    // mudança, só atualizando ao relogar. Toda resposta JSON é dinâmica.
    //
    // 🔒 Aqui isso também é SEGURANÇA, não só comodidade: sem no-store, a
    // resposta com as notas de um aluno poderia ficar guardada no cache de
    // um computador compartilhado (laboratório da escola) e aparecer pro
    // próximo que sentasse na máquina.
    private static function semCache(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    // ------------------------------------------------------------
    // 🔒 CABEÇALHOS DE SEGURANÇA — vão em TODA resposta.
    //
    // São avisos que o servidor manda pro navegador dizendo
    // "não faça besteira com o que eu te entreguei". Cada linha
    // fecha um tipo de golpe:
    // ------------------------------------------------------------
    private static function seguranca(): void
    {
        // "Não tente adivinhar o tipo do arquivo, acredite no que eu disse."
        // Sem isso, o navegador pode olhar um arquivo que mandamos como
        // texto, achar que é código, e RODAR o código. É assim que um
        // trabalho enviado por aluno viraria um ataque nos outros alunos.
        header('X-Content-Type-Options: nosniff');

        // "Ninguém pode colocar minha página dentro de um quadrinho
        // invisível em outro site." Isso impede o golpe do clickjacking:
        // o bandido põe o nosso sistema invisível por cima do site dele,
        // e o aluno acha que está clicando em "jogar" mas está clicando
        // em "excluir minha conta".
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");

        // "Quando o usuário sair daqui pra outro site, não conte o
        // endereço completo de onde ele estava." Sem isso, o endereço
        // (que pode ter o número de matrícula) vaza pro site de destino.
        header('Referrer-Policy: strict-origin-when-cross-origin');

        // "Este site não precisa de câmera, microfone nem localização."
        // Se um dia alguém conseguir injetar código aqui, ele ainda
        // assim não consegue ligar a câmera do aluno.
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }

    // Envia uma resposta JSON de sucesso e encerra.
    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        self::semCache();
        self::seguranca();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Envia uma resposta de erro (com a chave "message" que o frontend lê) e encerra.
    public static function error(string $message, int $status = 400): void
    {
        http_response_code($status);
        self::semCache();
        self::seguranca();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ------------------------------------------------------------
    // 🔒 ERRO INESPERADO (quando o programa quebra sem querer).
    //
    // POR QUE ESTA FUNÇÃO EXISTE:
    // Quando o PHP quebra, ele escreve uma mensagem MUITO detalhada,
    // tipo "erro na tabela usuarios, arquivo /home/etp/backend/lib/...".
    // Pra gente, ótimo. Pra quem está tentando invadir, é um mapa do
    // tesouro: entrega o nome das tabelas e o caminho das pastas.
    //
    // Então esta função faz o seguinte:
    //   • ANOTA o detalhe completo no log (que só nós lemos);
    //   • MOSTRA pro usuário só "deu erro, tenta de novo".
    //
    // No seu computador ('producao' => false no config), ela mostra
    // o detalhe na tela mesmo — senão você não conseguiria consertar
    // nada às cegas.
    // ------------------------------------------------------------
    public static function erroInterno(Throwable $e): void
    {
        $cfg = require __DIR__ . '/../config/config.php';

        // O detalhe vai SEMPRE pro log, dando ou não erro na tela.
        error_log('[ETP-EAD] ' . $e->getMessage()
                . ' em ' . $e->getFile() . ':' . $e->getLine());

        if (empty($cfg['producao'])) {
            // Modo desenvolvimento: pode mostrar tudo, é o seu PC.
            self::error('Erro interno: ' . $e->getMessage(), 500);
        }

        // Modo produção: boca fechada.
        self::error('Ocorreu um erro inesperado. Tente novamente.', 500);
    }
}
