<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use Throwable;

final class CatRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function healthCheck(): void
    {
        $this->pdo->query('SELECT 1')->fetchColumn();
    }

    /**
     * @param array{sex?: string, age?: int, age_min?: int, age_max?: int, q?: string} $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginate(array $filters, int $page, int $perPage): array
    {
        $where = [];
        $params = [];

        if (isset($filters['sex'])) {
            $where[] = 'c.sex = :sex';
            $params[':sex'] = $filters['sex'];
        }

        if (isset($filters['age'])) {
            $where[] = 'c.age = :age';
            $params[':age'] = $filters['age'];
        }

        if (isset($filters['age_min'])) {
            $where[] = 'c.age >= :age_min';
            $params[':age_min'] = $filters['age_min'];
        }

        if (isset($filters['age_max'])) {
            $where[] = 'c.age <= :age_max';
            $params[':age_max'] = $filters['age_max'];
        }

        if (isset($filters['q']) && $filters['q'] !== '') {
            $where[] = "c.name LIKE :q ESCAPE '\\\\'";
            $params[':q'] = '%' . addcslashes($filters['q'], '\\%_') . '%';
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $countStatement = $this->pdo->prepare('SELECT COUNT(*) FROM cats c' . $whereSql);
        $this->bindAll($countStatement, $params);
        $countStatement->execute();
        $total = (int) $countStatement->fetchColumn();

        $sql = 'SELECT c.id, c.name, c.sex, c.age, c.mother_id, c.created_at, c.updated_at,'
            . ' m.name AS mother_name'
            . ' FROM cats c'
            . ' LEFT JOIN cats m ON m.id = c.mother_id'
            . $whereSql
            . ' ORDER BY c.id DESC'
            . ' LIMIT :limit OFFSET :offset';

        $statement = $this->pdo->prepare($sql);
        $this->bindAll($statement, $params);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        $rows = $statement->fetchAll();
        $fathers = $this->fathersFor(array_map(
            static fn (array $row): int => (int) $row['id'],
            $rows,
        ));

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrate($row, $fathers[(int) $row['id']] ?? []);
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT c.id, c.name, c.sex, c.age, c.mother_id, c.created_at, c.updated_at,'
            . ' m.name AS mother_name'
            . ' FROM cats c'
            . ' LEFT JOIN cats m ON m.id = c.mother_id'
            . ' WHERE c.id = :id',
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        $fathers = $this->fathersFor([(int) $row['id']]);

        return $this->hydrate($row, $fathers[(int) $row['id']] ?? []);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{id: int, name: string, sex: string, age: int}>
     */
    public function findParents(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = ':parent_' . $index;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name, sex, age FROM cats WHERE id IN (' . implode(', ', $placeholders) . ')',
        );
        $statement->execute($params);

        $parents = [];
        foreach ($statement->fetchAll() as $row) {
            $parents[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'sex' => (string) $row['sex'],
                'age' => (int) $row['age'],
            ];
        }

        return $parents;
    }

    /**
     * @return list<array{id: int, name: string, age: int, relation: string}>
     */
    public function findChildren(int $id): array
    {
        $statement = $this->pdo->prepare(
            'SELECT c.id, c.name, c.age, \'mother\' AS relation'
            . ' FROM cats c WHERE c.mother_id = :mother_id'
            . ' UNION ALL'
            . ' SELECT c.id, c.name, c.age, \'father\' AS relation'
            . ' FROM cats c INNER JOIN cat_fathers cf ON cf.cat_id = c.id'
            . ' WHERE cf.father = :father',
        );
        $statement->execute([
            ':mother_id' => $id,
            ':father' => $id,
        ]);

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'age' => (int) $row['age'],
                'relation' => (string) $row['relation'],
            ],
            $statement->fetchAll(),
        );
    }

    /**
     * @return list<array{id: int, name: string, sex: string, age: int}>
     */
    public function allForSelect(?string $sex = null, ?int $excludeId = null): array
    {
        $where = [];
        $params = [];

        if ($sex !== null) {
            $where[] = 'sex = :sex';
            $params[':sex'] = $sex;
        }

        if ($excludeId !== null) {
            $where[] = 'id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }

        $sql = 'SELECT id, name, sex, age FROM cats';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY name ASC, id ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'sex' => (string) $row['sex'],
                'age' => (int) $row['age'],
            ],
            $statement->fetchAll(),
        );
    }

    /**
     * @param array{name: string, sex: string, age: int, mother_id: ?int} $data
     * @param list<int> $fatherIds
     */
    public function create(array $data, array $fatherIds): int
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO cats (name, sex, age, mother_id) VALUES (:name, :sex, :age, :mother_id)',
            );
            $statement->execute([
                ':name' => $data['name'],
                ':sex' => $data['sex'],
                ':age' => $data['age'],
                ':mother_id' => $data['mother_id'],
            ]);

            $id = (int) $this->pdo->lastInsertId();
            $this->replaceFathers($id, $fatherIds);
            $this->pdo->commit();

            return $id;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param array{name: string, sex: string, age: int, mother_id: ?int} $data
     * @param list<int> $fatherIds
     */
    public function update(int $id, array $data, array $fatherIds): void
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'UPDATE cats SET name = :name, sex = :sex, age = :age, mother_id = :mother_id'
                . ' WHERE id = :id',
            );
            $statement->execute([
                ':name' => $data['name'],
                ':sex' => $data['sex'],
                ':age' => $data['age'],
                ':mother_id' => $data['mother_id'],
                ':id' => $id,
            ]);

            $this->replaceFathers($id, $fatherIds);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM cats WHERE id = :id');
        $statement->execute([':id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function fathersFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = ':cat_' . $index;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $statement = $this->pdo->prepare(
            'SELECT cf.cat_id, f.id, f.name'
            . ' FROM cat_fathers cf'
            . ' INNER JOIN cats f ON f.id = cf.father'
            . ' WHERE cf.cat_id IN (' . implode(', ', $placeholders) . ')'
            . ' ORDER BY f.name ASC, f.id ASC',
        );
        $statement->execute($params);

        $fathers = [];
        foreach ($statement->fetchAll() as $row) {
            $fathers[(int) $row['cat_id']][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ];
        }

        return $fathers;
    }

    /**
     * @param list<int> $fatherIds
     */
    private function replaceFathers(int $catId, array $fatherIds): void
    {
        $delete = $this->pdo->prepare('DELETE FROM cat_fathers WHERE cat_id = :cat_id');
        $delete->execute([':cat_id' => $catId]);

        if ($fatherIds === []) {
            return;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO cat_fathers (cat_id, father) VALUES (:cat_id, :father)',
        );

        foreach ($fatherIds as $father) {
            $insert->execute([
                ':cat_id' => $catId,
                ':father' => $father,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array{id: int, name: string}> $fathers
     * @return array<string, mixed>
     */
    private function hydrate(array $row, array $fathers): array
    {
        $motherId = $row['mother_id'] === null ? null : (int) $row['mother_id'];

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'sex' => (string) $row['sex'],
            'age' => (int) $row['age'],
            'mother_id' => $motherId,
            'mother' => $motherId === null ? null : [
                'id' => $motherId,
                'name' => (string) $row['mother_name'],
            ],
            'father_ids' => array_map(
                static fn (array $father): int => $father['id'],
                $fathers,
            ),
            'fathers' => $fathers,
            'created_at' => $this->formatDate((string) $row['created_at']),
            'updated_at' => $this->formatDate((string) $row['updated_at']),
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function bindAll(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue(
                $key,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR,
            );
        }
    }

    private function formatDate(string $date): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
