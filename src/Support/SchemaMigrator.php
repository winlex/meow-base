<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use RuntimeException;

final class SchemaMigrator
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function migrate(string $schemaPath): void
    {
        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('Не удалось прочитать схему БД: ' . $schemaPath);
        }

        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $this->pdo->exec($statement);
        }

        $this->ensureColumns();
        $this->ensureFathersColumn();
        $this->ensureIndexes();
    }

    /**
     * CREATE TABLE IF NOT EXISTS не меняет уже существующую таблицу.
     * Дополняем её колонками, которые появились в новых версиях схемы.
     */
    private function ensureColumns(): void
    {
        $columns = [
            'mother_id' => 'INT UNSIGNED NULL',
            'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ];

        foreach ($columns as $column => $definition) {
            if ($this->columnExists('cats', $column)) {
                continue;
            }

            $this->pdo->exec(sprintf(
                'ALTER TABLE cats ADD COLUMN `%s` %s',
                $column,
                $definition,
            ));
        }
    }

    /**
     * В старых версиях схемы колонка называлась иначе. Приводим её
     * к актуальному имени, чтобы существующий том продолжал работать.
     */
    private function ensureFathersColumn(): void
    {
        if (! $this->tableExists('cat_fathers') || $this->columnExists('cat_fathers', 'father')) {
            return;
        }

        $statement = $this->pdo->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
            . ' AND COLUMN_NAME <> :cat_id ORDER BY ORDINAL_POSITION LIMIT 1',
        );
        $statement->execute([
            ':table_name' => 'cat_fathers',
            ':cat_id' => 'cat_id',
        ]);
        $column = $statement->fetchColumn();

        if ($column === false) {
            return;
        }

        $this->pdo->exec(sprintf(
            'ALTER TABLE cat_fathers CHANGE COLUMN `%s` `father` INT UNSIGNED NOT NULL',
            (string) $column,
        ));
    }

    private function ensureIndexes(): void
    {
        $indexes = [
            'idx_cats_sex' => 'sex',
            'idx_cats_age' => 'age',
            'idx_cats_mother_id' => 'mother_id',
        ];

        foreach ($indexes as $index => $column) {
            if ($this->indexExists('cats', $index)) {
                continue;
            }

            $this->pdo->exec(sprintf(
                'ALTER TABLE cats ADD INDEX `%s` (`%s`)',
                $index,
                $column,
            ));
        }

        if (!$this->foreignKeyExists('cats', 'mother_id', 'cats')) {
            $orphans = (int) $this->pdo->query(
                'SELECT COUNT(*) FROM cats c'
                . ' LEFT JOIN cats m ON m.id = c.mother_id'
                . ' WHERE c.mother_id IS NOT NULL AND m.id IS NULL',
            )->fetchColumn();

            if ($orphans === 0) {
                $this->pdo->exec(
                    'ALTER TABLE cats ADD CONSTRAINT fk_cats_mother'
                    . ' FOREIGN KEY (mother_id) REFERENCES cats (id)'
                    . ' ON DELETE SET NULL ON UPDATE CASCADE',
                );
            }
        }
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name',
        );
        $statement->execute([':table_name' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name',
        );
        $statement->execute([
            ':table_name' => $table,
            ':column_name' => $column,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name',
        );
        $statement->execute([
            ':table_name' => $table,
            ':index_name' => $index,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function foreignKeyExists(string $table, string $column, string $referencedTable): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
            . ' AND COLUMN_NAME = :column_name AND REFERENCED_TABLE_NAME = :referenced_table',
        );
        $statement->execute([
            ':table_name' => $table,
            ':column_name' => $column,
            ':referenced_table' => $referencedTable,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }
}
