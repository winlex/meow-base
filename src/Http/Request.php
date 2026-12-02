<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\HttpException;
use JsonException;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly string $rawBody = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = (string) $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['CONTENT-LENGTH'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        $rawBody = file_get_contents('php://input');

        return new self(
            $method,
            $path,
            $_GET,
            $_POST,
            $headers,
            $rawBody === false ? '' : $rawBody,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtoupper($name)] ?? null;
    }

    public function isApi(): bool
    {
        return $this->path === '/api'
            || str_starts_with($this->path, '/api/')
            || $this->path === '/health';
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('Accept') ?? '';

        return $this->isApi() || str_contains(strtolower($accept), 'application/json');
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonBody(): array
    {
        $raw = trim($this->rawBody);

        if ($raw === '') {
            return [];
        }

        try {
            $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpException::badRequest(
                'invalid_json',
                'Тело запроса должно быть корректным JSON.',
            );
        }

        if (!is_object($data)) {
            throw HttpException::badRequest(
                'invalid_json',
                'Тело запроса должно быть JSON-объектом.',
            );
        }

        /** @var array<string, mixed> $body */
        $body = (array) $data;

        return $body;
    }
}
