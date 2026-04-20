<?php

declare(strict_types=1);

class DatabaseConfig {
    public static function getDsn(): string {
        $host = $_ENV['DB_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DB_PORT'] ?? '3306';
        $db = $_ENV['DB_NAME'] ?? 'healthbridge';
        return "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    }

    public static function getUser(): string {
        return $_ENV['DB_USER'] ?? 'root';
    }

    public static function getPassword(): string {
        return $_ENV['DB_PASS'] ?? '';
    }
}
