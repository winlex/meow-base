<?php

declare(strict_types=1);

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            getenv('DB_HOST') ?: 'db',
            (int) (getenv('DB_PORT') ?: 3306),
            getenv('DB_NAME') ?: 'cats',
        ),
        getenv('DB_USER') ?: 'cats',
        getenv('DB_PASSWORD') ?: 'cats_secret',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $pdo->query('SELECT 1');
    $pdo->query('SELECT 1 FROM cats LIMIT 1');
    $pdo->query('SELECT 1 FROM cat_fathers LIMIT 1');
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Database healthcheck failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
