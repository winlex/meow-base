<?php

declare(strict_types=1);

namespace App;

final class Config
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private readonly array $values)
    {
    }

    public static function fromEnv(): self
    {
        return new self([
            'app_name' => self::env('APP_NAME', 'Кошки'),
            'app_env' => self::env('APP_ENV', 'production'),
            'debug' => filter_var(self::env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL),
            'timezone' => self::env('APP_TIMEZONE', 'UTC'),
            'views_path' => self::env('VIEWS_PATH', dirname(__DIR__) . '/templates'),
            'db' => [
                'host' => self::env('DB_HOST', 'db'),
                'port' => (int) self::env('DB_PORT', '3306'),
                'database' => self::env('DB_NAME', 'cats'),
                'username' => self::env('DB_USER', 'cats'),
                'password' => self::env('DB_PASSWORD', 'cats_secret'),
            ],
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDatabase(): array
    {
        /** @var array<string, mixed> $db */
        $db = $this->values['db'];

        return $db;
    }

    public function isDebug(): bool
    {
        return (bool) $this->values['debug'];
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : $value;
    }
}
