<?php

declare(strict_types=1);

use App\Config;
use App\Database;
use App\Support\SchemaMigrator;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = Config::fromEnv();
$pdo = null;
$attempts = 15;

for ($attempt = 1; $attempt <= $attempts; $attempt++) {
    try {
        $pdo = Database::connect($config->getDatabase());
        break;
    } catch (Throwable $exception) {
        if ($attempt === $attempts) {
            fwrite(STDERR, 'Не удалось подключиться к БД для инициализации схемы: ' . $exception->getMessage() . PHP_EOL);
            exit(1);
        }

        fwrite(STDERR, sprintf(
            'БД ещё не готова (попытка %d/%d): %s%s',
            $attempt,
            $attempts,
            $exception->getMessage(),
            PHP_EOL,
        ));
        sleep(2);
    }
}

if (!$pdo instanceof PDO) {
    exit(1);
}

try {
    (new SchemaMigrator($pdo))->migrate(dirname(__DIR__) . '/database/schema.sql');
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ошибка инициализации схемы: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'Схема БД актуальна.' . PHP_EOL);
