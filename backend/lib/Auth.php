<?php
// ============================================================
// Auth.php — Guarda das rotas protegidas.
// Lê o token JWT do cabeçalho, valida e devolve o payload.
// Também impõe o papel (aluno/admin) e resolve qual unidade o
// admin está operando (admin de unidade = a sua; super-admin =
// a que ele escolheu no painel, enviada por request).
// ============================================================

class Auth
{
    // Devolve o payload do token válido, ou null se não houver/for inválido.
    public static function payload(): ?array
    {
        return Jwt::decode(Jwt::fromHeader());
    }

    // Exige um token válido. Se faltar/expirar, responde 401 e encerra.
    public static function require(): array
    {
        $p = self::payload();
        if (!$p) {
            Http::error('Sessão expirada. Faça login novamente.', 401);
        }
        return $p;
    }

    // Exige que o usuário seja ALUNO. Devolve o payload.
    public static function requireAluno(): array
    {
        $p = self::require();
        if (($p['role'] ?? '') !== 'aluno') {
            Http::error('Acesso permitido apenas para alunos.', 403);
        }
        return $p;
    }

    // Exige que o usuário seja ADMIN. Devolve o payload.
    public static function requireAdmin(): array
    {
        $p = self::require();
        if (($p['role'] ?? '') !== 'admin') {
            Http::error('Acesso permitido apenas para administradores.', 403);
        }
        return $p;
    }

    // Exige que o usuário seja SUPER-admin (gerencia as 3 unidades).
    // ------------------------------------------------------------
    // 📌 08/12/2026 — O QUE O COORDENADOR PODE CHAMAR.
    //
    // Decisão dela: o coordenador VÊ notas, alunos e progresso e
    // RESPONDE as dúvidas encaminhadas a ele — e mais nada (não cria,
    // não edita, não libera módulo, não muda prazo). Em vez de
    // conferir isso em cada uma das ~70 rotas do painel, a regra fica
    // AQUI, numa lista do que É permitido: rota nova que alguém criar
    // amanhã nasce fechada pra ele, sem ninguém precisar lembrar.
    //
    // Chamado no topo do index.php, antes de todas as rotas.
    // ------------------------------------------------------------
    public static function barrarCoordenador(string $metodo, string $rota): void
    {
        $p = self::payload();
        if (!$p || ($p['role'] ?? '') !== 'admin' || ($p['adminRole'] ?? '') !== 'coordenador') {
            return;
        }
        $permitidas = [
            'GET'  => [
                '#^/auth/validate$#', '#^/unidades$#', '#^/cursos$#', '#^/turmas$#',
                '#^/modulos$#', '#^/exercicios$#', '#^/exercicios/\d+/notas$#',
                '#^/relatorios/(turmas|notas|aluno)$#',
                '#^/alunos$#', '#^/alunos/[0-9A-Za-z]+/modulos$#',
                '#^/duvidas$#', '#^/duvidas/avisos$#', '#^/duvidas/\d+$#',
                '#^/duvidas/anexos/\d+$#',
            ],
            'POST' => [
                '#^/auth/logout$#',
                '#^/duvidas/\d+/(mensagens|fechar|reabrir)$#',
            ],
        ];
        foreach ($permitidas[$metodo] ?? [] as $padrao) {
            if (preg_match($padrao, $rota)) return;
        }
        Http::error('A conta de coordenador não tem acesso a esta parte do painel.', 403);
    }

    public static function requireSuper(): array
    {
        $p = self::requireAdmin();
        if (($p['adminRole'] ?? '') !== 'super') {
            Http::error('Ação permitida apenas ao super-administrador.', 403);
        }
        return $p;
    }

    // ------------------------------------------------------------
    // Resolve a unidade (id) que o ADMIN está operando:
    //   • admin de unidade → sempre a unidade dele (ignora pedido).
    //   • super-admin      → a unidade escolhida no painel, enviada
    //     por request (query ?unidade=Nome, header X-Unidade ou no
    //     corpo como 'unidade'). Sem escolha explícita → erro pedindo
    //     para selecionar a unidade.
    // Devolve ['id' => int, 'nome' => string].
    // ------------------------------------------------------------
    public static function adminUnidade(array $payload, ?string $pedida = null): array
    {
        $pdo = Database::conn();

        // Admin de unidade: fixo na conta.
        // 📌 08/12/2026 — COORDENADOR: escolhe a unidade como o super
        // (cabeçalho X-Unidade-Id), mas SÓ entre as do crachá dele.
        // Sem escolha e com uma unidade só, é ela.
        if (($payload['adminRole'] ?? '') === 'coordenador') {
            $dele = array_map('intval', (array)($payload['unidadeIds'] ?? []));
            $porId = $_SERVER['HTTP_X_UNIDADE_ID'] ?? null;
            $pedidaId = ($porId !== null && ctype_digit(trim((string)$porId))) ? (int)trim((string)$porId) : 0;
            if ($pedidaId <= 0 && count($dele) === 1) $pedidaId = $dele[0];
            if ($pedidaId <= 0) {
                Http::error('Selecione a unidade que deseja gerenciar.', 400);
            }
            if (!in_array($pedidaId, $dele, true)) {
                Http::error('Você não trabalha nesta unidade.', 403);
            }
            $stmt = $pdo->prepare('SELECT id, nome FROM unidades WHERE id = ? AND ativo = 1');
            $stmt->execute([$pedidaId]);
            $u = $stmt->fetch();
            if (!$u) Http::error('Unidade inválida.', 400);
            return ['id' => (int)$u['id'], 'nome' => $u['nome']];
        }

        if (($payload['adminRole'] ?? '') === 'unidade') {
            $uid = (int)($payload['unidadeId'] ?? 0);
            if ($uid <= 0) {
                Http::error('Sua conta não está vinculada a uma unidade.', 403);
            }
            $stmt = $pdo->prepare('SELECT id, nome FROM unidades WHERE id = ? AND ativo = 1');
            $stmt->execute([$uid]);
            $u = $stmt->fetch();
            if (!$u) Http::error('Unidade da sua conta não está disponível.', 403);
            return ['id' => (int)$u['id'], 'nome' => $u['nome']];
        }

        // Super-admin: descobre a unidade pedida.
        //
        // ⚠️ O CAMINHO PREFERIDO É O NÚMERO (X-Unidade-Id), não o
        // nome. Motivo real, pego em teste: "Vitória" e "Gravatá"
        // têm acento, e o navegador manda acento em cabeçalho como
        // byte latin-1 (0xF3) enquanto o banco guarda UTF-8
        // (0xC3 0xB3). Os dois não batem, e a unidade — que existe —
        // era recusada como "Unidade inválida". Só Candeias, sem
        // acento, funcionava.
        //
        // Número não tem acento, não tem maiúscula, não tem como
        // ser reescrito no caminho. O nome continua aceito porque
        // várias rotas antigas mandam 'unidade' no corpo em JSON,
        // que é UTF-8 de verdade e não sofre desse problema.
        $porId = $_SERVER['HTTP_X_UNIDADE_ID'] ?? null;
        if ($porId !== null && ctype_digit(trim((string)$porId))) {
            $stmt = $pdo->prepare('SELECT id, nome FROM unidades WHERE id = ? AND ativo = 1');
            $stmt->execute([(int)trim((string)$porId)]);
            $u = $stmt->fetch();
            if (!$u) Http::error('Unidade inválida.', 400);
            return ['id' => (int)$u['id'], 'nome' => $u['nome']];
        }

        $nome = $pedida
            ?? ($_GET['unidade'] ?? null)
            ?? ($_SERVER['HTTP_X_UNIDADE'] ?? null);
        $nome = $nome !== null ? trim($nome) : '';
        if ($nome === '') {
            Http::error('Selecione a unidade que deseja gerenciar.', 400);
        }
        $stmt = $pdo->prepare('SELECT id, nome FROM unidades WHERE nome = ? AND ativo = 1');
        $stmt->execute([$nome]);
        $u = $stmt->fetch();
        if (!$u) Http::error('Unidade inválida.', 400);
        return ['id' => (int)$u['id'], 'nome' => $u['nome']];
    }

    // ------------------------------------------------------------
    // URL ASSINADA DO PDF — o arquivo fica FORA do public_html e é
    // entregue por uma rota autenticada. Como a tag <object>/PDF.js
    // não manda o cabeçalho Authorization, geramos um "selo" curto
    // (HMAC com validade) que viaja na própria URL do arquivo.
    // ------------------------------------------------------------

    // Gera o selo "exp.assinatura" válido por $ttl segundos para a versão.
    public static function assinarPdf(int $versaoId, int $ttl = 300): string
    {
        $cfg = require __DIR__ . '/../config/config.php';
        $exp = time() + $ttl;
        $msg = "pdf:{$versaoId}:{$exp}";
        $sig = hash_hmac('sha256', $msg, $cfg['jwt']['secret']);
        return "{$exp}.{$sig}";
    }

    // Confere o selo. Devolve true se a assinatura bate e não expirou.
    public static function conferirPdf(int $versaoId, string $selo): bool
    {
        $partes = explode('.', $selo, 2);
        if (count($partes) !== 2) return false;
        [$exp, $sig] = $partes;
        if (!ctype_digit($exp) || time() > (int)$exp) return false;

        $cfg = require __DIR__ . '/../config/config.php';
        $esperado = hash_hmac('sha256', "pdf:{$versaoId}:{$exp}", $cfg['jwt']['secret']);
        return hash_equals($esperado, $sig);
    }

    // ------------------------------------------------------------
    // O MESMO SELO, para o material de apoio da aula.
    //
    // Por que precisa disto: quando o aluno CLICA num link para
    // baixar um PDF, quem faz o pedido é o navegador sozinho — e o
    // navegador NÃO manda o crachá (o cabeçalho Authorization) num
    // clique de link comum. Ou seja, a rota do download não tem
    // como saber quem está pedindo do jeito normal.
    //
    // A solução é dar um "selo" de curta validade: quando o aluno
    // abre a aula (aí sim com crachá conferido), o servidor gera
    // um selo com prazo e o pendura no endereço do arquivo. O
    // download só confere se o selo é nosso e se ainda vale.
    //
    // O selo é assinado com a chave secreta do sistema, então
    // ninguém consegue inventar um por conta própria. E como dura
    // poucos minutos, um endereço copiado e colado num grupo de
    // WhatsApp para de funcionar sozinho.
    // ------------------------------------------------------------
    public static function assinarMaterial(int $materialId, int $ttl = 600): string
    {
        $cfg = require __DIR__ . '/../config/config.php';
        $exp = time() + $ttl;
        $sig = hash_hmac('sha256', "material:{$materialId}:{$exp}", $cfg['jwt']['secret']);
        return "{$exp}.{$sig}";
    }

    public static function conferirMaterial(int $materialId, string $selo): bool
    {
        $partes = explode('.', $selo, 2);
        if (count($partes) !== 2) return false;
        [$exp, $sig] = $partes;
        if (!ctype_digit($exp) || time() > (int)$exp) return false;

        $cfg = require __DIR__ . '/../config/config.php';
        $esperado = hash_hmac('sha256', "material:{$materialId}:{$exp}", $cfg['jwt']['secret']);

        // hash_equals compara em tempo constante — ver o comentário
        // do login sobre timing attack.
        return hash_equals($esperado, $sig);
    }

    // ------------------------------------------------------------
    // 📎 O MESMO SELO, para o anexo do chat de dúvidas (02/10/2026).
    //
    // Mesmo motivo do material: o anexo abre num clique de link, e
    // o navegador não manda o crachá nesse caso. O selo só nasce
    // quando alguém que PODE ler a conversa a abre (o aluno dono, ou
    // quem responde por ela) — então ter o selo é ter tido o direito.
    //
    // 🔒 O texto assinado começa com "anexo:", e o do material com
    // "material:". Sem isso, o selo do material 7 abriria o anexo 7.
    // ------------------------------------------------------------
    public static function assinarAnexo(int $mensagemId, int $ttl = 600): string
    {
        $cfg = require __DIR__ . '/../config/config.php';
        $exp = time() + $ttl;
        $sig = hash_hmac('sha256', "anexo:{$mensagemId}:{$exp}", $cfg['jwt']['secret']);
        return "{$exp}.{$sig}";
    }

    public static function conferirAnexo(int $mensagemId, string $selo): bool
    {
        $partes = explode('.', $selo, 2);
        if (count($partes) !== 2) return false;
        [$exp, $sig] = $partes;
        if (!ctype_digit($exp) || time() > (int)$exp) return false;

        $cfg = require __DIR__ . '/../config/config.php';
        $esperado = hash_hmac('sha256', "anexo:{$mensagemId}:{$exp}", $cfg['jwt']['secret']);
        return hash_equals($esperado, $sig);
    }
}
