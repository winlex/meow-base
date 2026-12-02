<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

final class Database
{
    /**
     * @param array<string, mixed> $config
     */
    public static function connect(array $config): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            (string) $config['host'],
            (int) $config['port'],
            (string) $config['database'],
        );

        try {
            $pdo = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $exception) {
            throw new PDOException('Не удалось подключиться к базе данных.', 0, $exception);
        }

        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }
}
