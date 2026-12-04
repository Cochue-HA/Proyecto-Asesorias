<?php

declare(strict_types=1);

final class ConexionDB
{
    private static ?PDO $instance = null;

    public static function getConnection(array $dbConfig): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = $dbConfig['host'] ?? '127.0.0.1';
        $port = (int) ($dbConfig['port'] ?? 3306);
        $name = $dbConfig['name'] ?? 'asesoriabot';
        $user = $dbConfig['user'] ?? 'root';
        $pass = $dbConfig['pass'] ?? '';
        $charset = $dbConfig['charset'] ?? 'utf8mb4';

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        self::$instance = new PDO($dsn, $user, $pass, $options);

        return self::$instance;
    }
}