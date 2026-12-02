<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\CatRepository;

final class CatService
{
    public const MAX_AGE = 30;
    public const MAX_PER_PAGE = 100;
    public const MAX_PAGE = 1_000_000;

    public function __construct(private readonly CatRepository $cats)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @return array{
     *     items: list<array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, total_pages: int},
     *     filters: array{sex?: string, age?: int, age_min?: int, age_max?: int, q?: string}
     * }
     */
    public function paginate(array $query, int $defaultPerPage = 10): array
    {
        $errors = [];
        $pageValue = $query['page'] ?? 1;
        $perPageValue = $query['per_page'] ?? $defaultPerPage;
        $page = $this->parsePositiveInt(
            $pageValue === '' ? 1 : $pageValue,
            'page',
            self::MAX_PAGE,
            $errors,
        );
        $perPage = $this->parsePositiveInt(
            $perPageValue === '' ? $defaultPerPage : $perPageValue,
            'per_page',
            self::MAX_PER_PAGE,
            $errors,
        );

        $filters = [];

        if (array_key_exists('sex', $query) && $query['sex'] !== '') {
            if (!is_string($query['sex']) || !in_array(strtolower(trim($query['sex'])), ['male', 'female'], true)) {
                $errors['sex'][] = 'Пол должен быть male или female.';
            } else {
                $filters['sex'] = strtolower(trim($query['sex']));
            }
        }

        foreach (['age', 'age_min', 'age_max'] as $field) {
            if (!array_key_exists($field, $query) || $query[$field] === '') {
                continue;
            }

            $age = $this->parseAge($query[$field], $field, $errors);
            if ($age !== null) {
                $filters[$field] = $age;
            }
        }

        if (isset($filters['age_min'], $filters['age_max']) && $filters['age_min'] > $filters['age_max']) {
            $errors['age_min'][] = 'Минимальный возраст не может быть больше максимального.';
        }

        if (array_key_exists('q', $query) && $query['q'] !== '') {
            if (!is_string($query['q'])) {
                $errors['q'][] = 'Поисковый запрос должен быть строкой.';
            } elseif ($this->length(trim($query['q'])) > 100) {
                $errors['q'][] = 'Поисковый запрос не должен превышать 100 символов.';
            } else {
                $filters['q'] = trim($query['q']);
            }
        }

        if ($errors !== []) {
            throw HttpException::badRequest(
                'invalid_query',
                'Некорректные параметры запроса.',
                $errors,
            );
        }

        $result = $this->cats->paginate($filters, $page, $perPage);
        $totalPages = $result['total'] === 0
            ? 0
            : (int) ceil($result['total'] / $perPage);

        return [
            'items' => $result['items'],
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
                'total_pages' => $totalPages,
            ],
            'filters' => $filters,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        $cat = $this->cats->find($id);

        if ($cat === null) {
            throw HttpException::notFound('Кошка не найдена.');
        }

        return $cat;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $data = $this->validate($input, null);
        $id = $this->cats->create($data, $data['father_ids']);

        return $this->get($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input): array
    {
        $existing = $this->get($id);
        $data = $this->validate($input, $existing);
        $this->cats->update($id, $data, $data['father_ids']);

        return $this->get($id);
    }

    public function delete(int $id): void
    {
        if (!$this->cats->delete($id)) {
            throw HttpException::notFound('Кошка не найдена.');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array{name: string, sex: string, age: int, mother_id: ?int, father_ids: list<int>}
     */
    private function validate(array $input, ?array $existing): array
    {
        $errors = [];

        $name = $this->parseName($input, $existing, $errors);
        $sex = $this->parseSex($input, $existing, $errors);
        $age = $this->parseAgeValue($input, $existing, $errors);
        $motherId = $this->parseMotherId($input, $existing, $errors);
        $fatherIds = $this->parseFathers($input, $existing, $errors);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $id = $existing === null ? null : (int) $existing['id'];

        if ($id !== null && $motherId === $id) {
            $errors['mother_id'][] = 'Кошка не может быть своей матерью.';
        }

        if ($id !== null && in_array($id, $fatherIds, true)) {
            $errors['father_ids'][] = 'Кошка не может быть своим отцом.';
        }

        if ($motherId !== null && in_array($motherId, $fatherIds, true)) {
            $errors['father_ids'][] = 'Мать не может одновременно быть отцом.';
        }

        $parents = $this->cats->findParents(array_merge(
            $motherId === null ? [] : [$motherId],
            $fatherIds,
        ));

        if ($motherId !== null) {
            if (!isset($parents[$motherId])) {
                $errors['mother_id'][] = 'Мать не найдена.';
            } elseif ($parents[$motherId]['sex'] !== 'female') {
                $errors['mother_id'][] = 'Мать должна быть женского пола.';
            } elseif ($parents[$motherId]['age'] <= $age) {
                $errors['mother_id'][] = 'Возраст матери должен быть больше возраста кошки.';
            }
        }

        foreach ($fatherIds as $fatherId) {
            if (!isset($parents[$fatherId])) {
                $errors['father_ids'][] = sprintf('Отец с идентификатором %d не найден.', $fatherId);
                continue;
            }

            if ($parents[$fatherId]['sex'] !== 'male') {
                $errors['father_ids'][] = sprintf(
                    'Отец «%s» должен быть мужского пола.',
                    $parents[$fatherId]['name'],
                );
            }

            if ($parents[$fatherId]['age'] <= $age) {
                $errors['father_ids'][] = sprintf(
                    'Возраст отца «%s» должен быть больше возраста кошки.',
                    $parents[$fatherId]['name'],
                );
            }
        }

        if ($id !== null) {
            $children = $this->cats->findChildren($id);

            foreach ($children as $child) {
                if ($child['age'] >= $age) {
                    $errors['age'][] = sprintf(
                        'Возраст должен быть больше возраста потомства: «%s» (#%d).',
                        $child['name'],
                        $child['id'],
                    );
                }

                if ($sex === 'male' && $child['relation'] === 'mother') {
                    $errors['sex'][] = 'Нельзя изменить пол на male: кошка является матерью.';
                }

                if ($sex === 'female' && $child['relation'] === 'father') {
                    $errors['sex'][] = 'Нельзя изменить пол на female: кошка является отцом.';
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'name' => $name,
            'sex' => $sex,
            'age' => $age,
            'mother_id' => $motherId,
            'father_ids' => $fatherIds,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @param array<string, list<string>> $errors
     * @return list<int>
     */
    private function parseFathers(array $input, ?array $existing, array &$errors): array
    {
        if (!array_key_exists('father_ids', $input)) {
            return $existing === null
                ? []
                : array_values(array_map('intval', $existing['father_ids'] ?? []));
        }

        $value = $input['father_ids'];

        if ($value === null) {
            return [];
        }

        if (!is_array($value) || !array_is_list($value)) {
            $errors['father_ids'][] = 'Отцы должны быть массивом идентификаторов.';

            return [];
        }

        $parsedIds = [];

        foreach ($value as $item) {
            $fatherId = $this->parseFatherIdValue($item);

            if ($fatherId === null) {
                $errors['father_ids'][] = 'Идентификатор отца должен быть положительным целым числом.';
            } else {
                $parsedIds[] = $fatherId;
            }
        }

        if (count($parsedIds) !== count(array_unique($parsedIds))) {
            $errors['father_ids'][] = 'Отцы не должны повторяться.';
        }

        return array_values(array_unique($parsedIds));
    }

    private function parseFatherIdValue(mixed $value): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9]\d*$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @param array<string, list<string>> $errors
     */
    private function parseName(array $input, ?array $existing, array &$errors): string
    {
        if (!array_key_exists('name', $input)) {
            if ($existing !== null) {
                return (string) $existing['name'];
            }

            $errors['name'][] = 'Имя обязательно.';

            return '';
        }

        if (!is_string($input['name'])) {
            $errors['name'][] = 'Имя должно быть строкой.';

            return '';
        }

        $name = trim($input['name']);
        $length = $this->length($name);

        if ($length === 0) {
            $errors['name'][] = 'Имя не может быть пустым.';
        } elseif ($length > 100) {
            $errors['name'][] = 'Имя не должно превышать 100 символов.';
        }

        return $name;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @param array<string, list<string>> $errors
     */
    private function parseSex(array $input, ?array $existing, array &$errors): string
    {
        if (!array_key_exists('sex', $input)) {
            if ($existing !== null) {
                return (string) $existing['sex'];
            }

            $errors['sex'][] = 'Пол обязателен.';

            return '';
        }

        if (!is_string($input['sex'])) {
            $errors['sex'][] = 'Пол должен быть male или female.';

            return '';
        }

        $sex = strtolower(trim($input['sex']));
        if (!in_array($sex, ['male', 'female'], true)) {
            $errors['sex'][] = 'Пол должен быть male или female.';
        }

        return $sex;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @param array<string, list<string>> $errors
     */
    private function parseAgeValue(array $input, ?array $existing, array &$errors): int
    {
        if (!array_key_exists('age', $input)) {
            if ($existing !== null) {
                return (int) $existing['age'];
            }

            $errors['age'][] = 'Возраст обязателен.';

            return 0;
        }

        $age = $this->parseAge($input['age'], 'age', $errors);

        return $age ?? 0;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @param array<string, list<string>> $errors
     */
    private function parseMotherId(array $input, ?array $existing, array &$errors): ?int
    {
        if (!array_key_exists('mother_id', $input)) {
            return $existing === null || $existing['mother_id'] === null
                ? null
                : (int) $existing['mother_id'];
        }

        $value = $input['mother_id'];

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9]\d*$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        $errors['mother_id'][] = 'Идентификатор матери должен быть положительным целым числом.';

        return null;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function parsePositiveInt(mixed $value, string $field, ?int $max, array &$errors): int
    {
        if (is_int($value) && $value >= 1 && ($max === null || $value <= $max)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9]\d*$/', trim($value)) === 1) {
            $number = (int) trim($value);
            if ($max === null || $number <= $max) {
                return $number;
            }
        }

        $errors[$field][] = $max === null
            ? 'Значение должно быть целым числом не меньше 1.'
            : sprintf('Значение должно быть целым числом от 1 до %d.', $max);

        return $field === 'page' ? 1 : 10;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function parseAge(mixed $value, string $field, array &$errors): ?int
    {
        if (is_int($value)) {
            $age = $value;
        } elseif (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            $age = (int) trim($value);
        } else {
            $errors[$field][] = sprintf('Возраст должен быть целым числом от 0 до %d.', self::MAX_AGE);

            return null;
        }

        if ($age < 0 || $age > self::MAX_AGE) {
            $errors[$field][] = sprintf('Возраст должен быть целым числом от 0 до %d.', self::MAX_AGE);

            return null;
        }

        return $age;
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
