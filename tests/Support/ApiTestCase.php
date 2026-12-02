<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;

abstract class ApiTestCase extends TestCase
{
    protected Application $app;
    private static int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->app = TestApplicationFactory::create();
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $query
     */
    protected function request(
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
    ): Response {
        $rawBody = $body === null ? '' : (string) json_encode($body, JSON_UNESCAPED_UNICODE);

        return $this->app->handle(new Request(
            $method,
            $path,
            $query,
            [],
            ['ACCEPT' => 'application/json'],
            $rawBody,
        ));
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    protected function json(
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
    ): array {
        $response = $this->request($method, $path, $body, $query);
        $decoded = json_decode($response->body, true);

        self::assertIsArray($decoded, 'Ответ должен быть JSON-объектом. Тело: ' . $response->body);

        return $decoded;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function createCat(array $overrides = []): array
    {
        self::$counter++;
        $payload = array_merge([
            'name' => 'Кошка ' . self::$counter,
            'sex' => 'male',
            'age' => 5,
        ], $overrides);

        $response = $this->request('POST', '/api/cats', $payload);
        self::assertSame(201, $response->status, $response->body);

        $decoded = json_decode($response->body, true);
        self::assertIsArray($decoded);

        return $decoded['data'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function assertError(Response $response, int $status, string $code): array
    {
        self::assertSame($status, $response->status, $response->body);
        $decoded = json_decode($response->body, true);
        self::assertIsArray($decoded);
        self::assertSame($code, $decoded['error']['code'] ?? null, $response->body);
        self::assertArrayHasKey('message', $decoded['error'] ?? []);

        return $decoded;
    }
}
