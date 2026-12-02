<?php

declare(strict_types=1);

namespace App\Routing;

use App\Exceptions\HttpException;
use App\Http\Request;
use App\Http\Response;
use Closure;

final class Router
{
    /**
     * @var list<array{method: string, pattern: string, handler: callable}>
     */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = $this->normalizePath($request->path);
        $method = strtoupper($request->method);
        $lookupMethod = $method === 'HEAD' ? 'GET' : $method;
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $path, $matches)) {
                continue;
            }

            if ($route['method'] !== $lookupMethod) {
                $allowed[] = $route['method'];
                continue;
            }

            $params = array_filter(
                $matches,
                static fn (string|int $key): bool => is_string($key),
                ARRAY_FILTER_USE_KEY,
            );

            /** @var Response $response */
            $response = ($route['handler'])($request, $params);

            // Тело для HEAD обнуляется централизованно в Application::handle(),
            // чтобы одинаково обрабатывать и успешные ответы, и ошибки.
            return $response;
        }

        if ($allowed !== []) {
            $allowed[] = 'HEAD';
            $allowed = array_values(array_unique($allowed));
            sort($allowed);

            throw HttpException::methodNotAllowed($allowed);
        }

        throw HttpException::notFound('Страница не найдена.');
    }

    private function add(string $method, string $pattern, callable|Closure $handler): void
    {
        $this->routes[] = [
            'method' => $method,
            'pattern' => '#^' . $pattern . '$#',
            'handler' => $handler,
        ];
    }

    private function normalizePath(string $path): string
    {
        if ($path === '' || $path === '/') {
            return '/';
        }

        return rtrim($path, '/');
    }
}
