<?php

declare(strict_types=1);

/**
 * Singleton PDO (PostgreSQL) connection built from environment values.
 * Enabled with SSL required for Supabase.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host     = Env::get('DB_HOST', 'localhost');
        $port     = Env::int('DB_PORT', 5432);
        $name     = Env::get('DB_NAME', 'postgres');
        $user     = Env::get('DB_USER', 'postgres');
        $pass     = Env::get('DB_PASS', '');
        $ssl      = Env::get('DB_SSL', 'require');

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port,
            $name,
            $ssl
        );

        self::$pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        return self::$pdo;
    }
}