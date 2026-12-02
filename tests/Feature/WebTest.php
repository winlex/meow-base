<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApplicationFactory;
use Tests\Support\TestDatabase;

final class WebTest extends TestCase
{
    private Application $app;

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->app = TestApplicationFactory::create();
    }

    public function testIndexAndCreatePageRender(): void
    {
        $index = $this->request('GET', '/');
        self::assertSame(200, $index->status);
        self::assertStringContainsString('Реестр кошек', $index->body);
        self::assertStringContainsString('Пока никого нет', $index->body);

        $this->createViaApi(['name' => 'Папа', 'sex' => 'male', 'age' => 5]);

        $create = $this->request('GET', '/cats/create');
        self::assertSame(200, $create->status);
        self::assertStringContainsString('Добавить кошку', $create->body);
        self::assertStringContainsString('Можно выбрать несколько отцов', $create->body);
        self::assertStringContainsString('name="father_ids[]"', $create->body);
    }

    public function testCreateUpdateDeleteThroughWebForms(): void
    {
        $response = $this->request('POST', '/cats', [
            'name' => 'Мурка',
            'sex' => 'female',
            'age' => '4',
            'mother_id' => '',
            'father_ids' => [],
        ]);

        self::assertSame(303, $response->status);
        self::assertSame('/?success=created', $response->headers['Location']);

        $list = $this->request('GET', '/', [], ['success' => 'created']);
        self::assertStringContainsString('Мурка', $list->body);
        self::assertStringContainsString('Кошка добавлена в реестр.', $list->body);

        $id = $this->findCatId('Мурка');

        $edit = $this->request('GET', '/cats/' . $id . '/edit');
        self::assertSame(200, $edit->status);
        self::assertStringContainsString('Редактировать кошку', $edit->body);

        $update = $this->request('POST', '/cats/' . $id, [
            'name' => 'Мурка II',
            'sex' => 'female',
            'age' => '5',
            'mother_id' => '',
            'father_ids' => [],
        ]);
        self::assertSame(303, $update->status);
        self::assertSame('/?success=updated', $update->headers['Location']);
        self::assertStringContainsString('Мурка II', $this->request('GET', '/')->body);

        $delete = $this->request('POST', '/cats/' . $id . '/delete');
        self::assertSame(303, $delete->status);
        self::assertSame('/?success=deleted', $delete->headers['Location']);
        self::assertStringNotContainsString('Мурка II', $this->request('GET', '/')->body);
    }

    public function testWebFormValidationErrorsAreRendered(): void
    {
        $response = $this->request('POST', '/cats', [
            'name' => '',
            'sex' => 'other',
            'age' => '31',
            'mother_id' => '',
            'father_ids' => [],
        ]);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('Проверьте данные', $response->body);
        self::assertStringContainsString('Имя не может быть пустым', $response->body);
        self::assertStringContainsString('Пол должен быть male или female', $response->body);
        self::assertStringContainsString('Возраст должен быть целым числом от 0 до 30', $response->body);
    }

    public function testParentOptionsAreFilteredBySexAndSelf(): void
    {
        $mother = $this->createViaApi(['name' => 'Мама', 'sex' => 'female', 'age' => 8]);
        $father = $this->createViaApi(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);

        $create = $this->request('GET', '/cats/create');
        self::assertStringContainsString('Мама', $create->body);
        self::assertStringContainsString('Папа', $create->body);

        $editMother = $this->request('GET', '/cats/' . $mother['id'] . '/edit');
        self::assertStringNotContainsString('value="' . $mother['id'] . '"', $editMother->body);
        self::assertStringContainsString('Папа', $editMother->body);

        $editFather = $this->request('GET', '/cats/' . $father['id'] . '/edit');
        self::assertStringNotContainsString('value="' . $father['id'] . '"', $editFather->body);
        self::assertStringContainsString('Мама', $editFather->body);
    }

    public function testEditFormPreselectsMotherAndMultipleFathers(): void
    {
        $mother = $this->createViaApi(['name' => 'Мама', 'sex' => 'female', 'age' => 8]);
        $father1 = $this->createViaApi(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);
        $father2 = $this->createViaApi(['name' => 'Второй папа', 'sex' => 'male', 'age' => 6]);
        $child = $this->createViaApi([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father1['id'], $father2['id']],
        ]);

        $edit = $this->request('GET', '/cats/' . $child['id'] . '/edit');

        self::assertSame(200, $edit->status);
        self::assertMatchesRegularExpression(
            '/value="' . $mother['id'] . '"[^>]*selected/s',
            $edit->body,
        );

        foreach ([$father1, $father2] as $father) {
            self::assertMatchesRegularExpression(
                '/name="father_ids\[\]"\s+value="' . $father['id'] . '"[^>]*checked/s',
                $edit->body,
            );
        }
    }

    public function testWebFormCanSelectMultipleFathers(): void
    {
        $father1 = $this->createViaApi(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);
        $father2 = $this->createViaApi(['name' => 'Второй папа', 'sex' => 'male', 'age' => 6]);

        $response = $this->request('POST', '/cats', [
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => '1',
            'mother_id' => '',
            'father_ids' => [(string) $father1['id'], (string) $father2['id']],
        ]);

        self::assertSame(303, $response->status);

        $childId = $this->findCatId('Ребёнок');
        $body = $this->getApiCat($childId);
        self::assertEqualsCanonicalizing(
            [$father1['id'], $father2['id']],
            $body['data']['father_ids'],
        );

        $list = $this->request('GET', '/');
        self::assertStringContainsString('Папа', $list->body);
        self::assertStringContainsString('Второй папа', $list->body);
    }

    public function testWebFormCanRemoveFathers(): void
    {
        $mother = $this->createViaApi(['name' => 'Мама', 'sex' => 'female', 'age' => 8]);
        $father1 = $this->createViaApi(['name' => 'Папа', 'sex' => 'male', 'age' => 7]);
        $father2 = $this->createViaApi(['name' => 'Второй папа', 'sex' => 'male', 'age' => 6]);
        $child = $this->createViaApi([
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => 1,
            'mother_id' => $mother['id'],
            'father_ids' => [$father1['id'], $father2['id']],
        ]);

        $response = $this->request('POST', '/cats/' . $child['id'], [
            'name' => 'Ребёнок',
            'sex' => 'male',
            'age' => '1',
            'mother_id' => (string) $mother['id'],
            'father_ids' => [],
        ]);

        self::assertSame(303, $response->status);

        $body = $this->getApiCat($child['id']);
        self::assertSame([], $body['data']['father_ids']);
        self::assertSame([], $body['data']['fathers']);
    }

    public function testFiltersAndPaginationAreRendered(): void
    {
        $this->createViaApi(['name' => 'Мурзик', 'sex' => 'male', 'age' => 2]);
        $this->createViaApi(['name' => 'Пуся', 'sex' => 'female', 'age' => 4]);

        $filtered = $this->request('GET', '/', [], ['sex' => 'female']);
        self::assertSame(200, $filtered->status);
        self::assertStringContainsString('Пуся', $filtered->body);
        self::assertStringNotContainsString('Мурзик', $filtered->body);

        $byAge = $this->request('GET', '/', [], ['age' => 2]);
        self::assertSame(200, $byAge->status);
        self::assertStringContainsString('Мурзик', $byAge->body);
        self::assertStringNotContainsString('Пуся', $byAge->body);

        $invalid = $this->request('GET', '/', [], ['sex' => 'bad']);
        self::assertSame(200, $invalid->status);
        self::assertStringContainsString('Некорректные параметры запроса.', $invalid->body);
    }

    public function testPaginationIsRenderedForManyCats(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createViaApi(['name' => 'Кошка ' . $i, 'age' => $i % 10]);
        }

        $response = $this->request('GET', '/');

        self::assertSame(200, $response->status, $response->body);
        self::assertStringContainsString('pagination', $response->body);
        self::assertStringContainsString('page=2', $response->body);

        $outOfRange = $this->request('GET', '/', [], ['page' => 99]);
        self::assertSame(200, $outOfRange->status, $outOfRange->body);
        self::assertStringContainsString('На этой странице никого нет', $outOfRange->body);
        self::assertStringContainsString('pagination', $outOfRange->body);
    }

    public function testUnknownPageReturnsHtml404(): void
    {
        $response = $this->request('GET', '/cats/99999/edit');

        self::assertSame(404, $response->status);
        self::assertStringContainsString('Ошибка 404', $response->body);
    }

    public function testMethodNotAllowedHtmlKeepsAllowHeader(): void
    {
        $response = $this->request('GET', '/cats');

        self::assertSame(405, $response->status);
        self::assertArrayHasKey('Allow', $response->headers);
        self::assertStringContainsString('POST', $response->headers['Allow']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function createViaApi(array $overrides): array
    {
        $response = $this->app->handle(new Request(
            'POST',
            '/api/cats',
            [],
            [],
            ['ACCEPT' => 'application/json'],
            (string) json_encode(array_merge([
                'name' => 'Кошка',
                'sex' => 'male',
                'age' => 5,
            ], $overrides), JSON_UNESCAPED_UNICODE),
        ));

        self::assertSame(201, $response->status, $response->body);

        return json_decode($response->body, true)['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function getApiCat(int $id): array
    {
        $response = $this->app->handle(new Request(
            'GET',
            '/api/cats/' . $id,
            [],
            [],
            ['ACCEPT' => 'application/json'],
            '',
        ));

        self::assertSame(200, $response->status, $response->body);

        return json_decode($response->body, true);
    }

    private function findCatId(string $name): int
    {
        $pdo = TestDatabase::pdo();
        $statement = $pdo->prepare('SELECT id FROM cats WHERE name = :name');
        $statement->execute([':name' => $name]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $query
     */
    private function request(string $method, string $path, array $post = [], array $query = []): Response
    {
        return $this->app->handle(new Request(
            $method,
            $path,
            $query,
            $post,
            ['ACCEPT' => 'text/html'],
            '',
        ));
    }
}
