<?php
// ============================================================
// Database.php — Conexão única (PDO) com o MySQL.
// Uso: $pdo = Database::conn();
// ============================================================

class Database
{
    private static ?PDO $pdo = null;

    // Devolve a conexão PDO, criando-a na primeira chamada.
    public static function conn(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = require __DIR__ . '/../config/config.php';
        $db  = $cfg['db'];

        $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";

        self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // erros viram exceções
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // resultados como array assoc
            PDO::ATTR_EMULATE_PREPARES   => false,                 // prepared statements reais
        ]);

        return self::$pdo;
    }
}
