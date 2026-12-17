<?php
// ============================================================
// Jwt.php — Geração e validação de tokens JWT (HS256), sem
// biblioteca externa. Usado para manter a sessão do usuário.
// ============================================================

class Jwt
{
    // Cria um token assinado a partir de um payload (dados do usuário).
    public static function encode(array $payload): string
    {
        $cfg = require __DIR__ . '/../config/config.php';

        $header  = ['alg' => 'HS256', 'typ' => 'JWT'];
        // Acrescenta emissão (iat) e expiração (exp)
        $payload['iat'] = time();
        $payload['exp'] = time() + (int)$cfg['jwt']['ttl'];

        $segments = [
            self::b64url(json_encode($header)),
            self::b64url(json_encode($payload)),
        ];
        $signing   = implode('.', $segments);
        $signature = hash_hmac('sha256', $signing, $cfg['jwt']['secret'], true);
        $segments[] = self::b64url($signature);

        return implode('.', $segments);
    }

    // Valida a assinatura e a expiração; devolve o payload ou null se inválido.
    public static function decode(?string $token): ?array
    {
        if (!$token) return null;

        $parts = explode('.', $token);
        if (count($parts) !== 3) return null;

        [$h, $p, $s] = $parts;

        $cfg      = require __DIR__ . '/../config/config.php';
        $expected = self::b64url(hash_hmac('sha256', "{$h}.{$p}", $cfg['jwt']['secret'], true));

        // Comparação segura contra timing attack
        if (!hash_equals($expected, $s)) return null;

        $payload = json_decode(self::b64urlDecode($p), true);
        if (!is_array($payload)) return null;

        // Expirado?
        if (isset($payload['exp']) && time() >= $payload['exp']) return null;

        return $payload;
    }

    // Extrai o token do cabeçalho Authorization: Bearer <token>.
    // Procura em várias fontes porque muitos servidores (Apache em
    // CGI/FCGI, como o ServHost) REMOVEM o cabeçalho Authorization
    // antes de chegar no PHP. O .htaccess reexpõe o valor como
    // variável de ambiente (HTTP_AUTHORIZATION / REDIRECT_...).
    public static function fromHeader(): ?string
    {
        $auth = '';

        // 1) getallheaders() — funciona no mod_php (chave pode variar de caixa).
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) { $auth = $v; break; }
            }
        }
        // 2) Fallbacks via $_SERVER (CGI/FCGI + a regra do .htaccess).
        if ($auth === '') {
            $auth = $_SERVER['HTTP_AUTHORIZATION']
                 ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
                 ?? '';
        }

        if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    // --- base64url (sem '=' e com - _ ) ---
    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    private static function b64urlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
