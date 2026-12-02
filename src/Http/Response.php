<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;

final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status = 200,
        public array $headers = [],
        public string $body = '',
    ) {
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        try {
            $body = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        } catch (JsonException) {
            $body = '{"error":{"code":"internal_error","message":"Не удалось сформировать ответ."}}';
            $status = 500;
        }

        return new self($status, array_merge([
            'Content-Type' => 'application/json; charset=utf-8',
        ], $headers), $body);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($status, [
            'Content-Type' => 'text/html; charset=utf-8',
        ], $html);
    }

    public static function redirect(string $location, int $status = 303): self
    {
        return new self($status, [
            'Location' => $location,
            'Content-Type' => 'text/plain; charset=utf-8',
        ], '');
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($this->status !== 204) {
            echo $this->body;
        }
    }
}
