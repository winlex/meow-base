<?php

declare(strict_types=1);

use Tests\Support\TestDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = TestDatabase::pdo();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DROP TABLE IF EXISTS cat_fathers');
$pdo->exec('DROP TABLE IF EXISTS cats');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
if ($schema === false) {
    throw new RuntimeException('Не удалось прочитать database/schema.sql.');
}

foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    $pdo->exec($statement);
}
