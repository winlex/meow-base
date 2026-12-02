<?php

declare(strict_types=1);

namespace App;

use App\Controllers\Api\CatController as ApiCatController;
use App\Controllers\Api\HealthController;
use App\Controllers\Web\CatController as WebCatController;
use App\Exceptions\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\CatRepository;
use App\Routing\Router;
use App\Services\CatService;
use Throwable;
use Twig\Environment;

final class Application
{
    private readonly Router $router;

    public function __construct(
        private readonly CatService $cats,
        CatRepository $repository,
        private readonly Environment $twig,
        private readonly bool $debug = false,
    ) {
        $this->router = new Router();

        $api = new ApiCatController($cats);
        $health = new HealthController($repository);
        $web = new WebCatController($cats, $repository, $twig);

        $this->router->get('/health', [$health, 'show']);
        $this->router->get('/api/health', [$health, 'show']);

        $this->router->get('/api/cats', [$api, 'index']);
        $this->router->post('/api/cats', [$api, 'store']);
        $this->router->get('/api/cats/(?P<id>\d+)', [$api, 'show']);
        $this->router->put('/api/cats/(?P<id>\d+)', [$api, 'update']);
        $this->router->patch('/api/cats/(?P<id>\d+)', [$api, 'update']);
        $this->router->delete('/api/cats/(?P<id>\d+)', [$api, 'destroy']);

        $this->router->get('/', [$web, 'index']);
        $this->router->get('/cats/create', [$web, 'create']);
        $this->router->post('/cats', [$web, 'store']);
        $this->router->get('/cats/(?P<id>\d+)/edit', [$web, 'edit']);
        $this->router->post('/cats/(?P<id>\d+)', [$web, 'update']);
        $this->router->post('/cats/(?P<id>\d+)/delete', [$web, 'destroy']);
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->router->dispatch($request);
        } catch (HttpException $exception) {
            $response = $this->renderError($request, $exception);
        } catch (Throwable $exception) {
            error_log(sprintf(
                'Unhandled exception [%s]: %s in %s:%d',
                $request->method . ' ' . $request->path,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
            ));

            $response = $this->renderError($request, HttpException::internal(), $exception);
        }

        $response->withHeader('X-Content-Type-Options', 'nosniff');
        $response->withHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->withHeader('Referrer-Policy', 'same-origin');
        $response->withHeader('X-Request-Id', bin2hex(random_bytes(8)));

        // По RFC 9110 ответ на HEAD не должен содержать тело — в том числе
        // когда маршрут не найден или вернул ошибку.
        if (strtoupper($request->method) === 'HEAD') {
            $response->body = '';
        }

        return $response;
    }

    private function renderError(
        Request $request,
        HttpException $exception,
        ?Throwable $original = null,
    ): Response {
        $error = [
            'code' => $exception->getErrorCode(),
            'message' => $exception->getMessage(),
        ];

        if ($exception->getDetails() !== []) {
            $error['details'] = $exception->getDetails();
        }

        if ($request->wantsJson()) {
            return Response::json(
                ['error' => $error],
                $exception->getStatus(),
                $exception->getHeaders(),
            );
        }

        $viewError = $error;
        if ($this->debug && $original !== null) {
            $viewError['debug'] = [
                'class' => $original::class,
                'message' => $original->getMessage(),
                'file' => $original->getFile(),
                'line' => $original->getLine(),
            ];
        }

        try {
            $html = $this->twig->render('error.twig', [
                'status' => $exception->getStatus(),
                'error' => $viewError,
            ]);

            $response = Response::html($html, $exception->getStatus());

            foreach ($exception->getHeaders() as $name => $value) {
                $response->withHeader($name, $value);
            }

            return $response;
        } catch (Throwable $renderException) {
            error_log('Error template rendering failed: ' . $renderException->getMessage());

            return Response::html(
                '<!doctype html><html lang="ru"><meta charset="utf-8">'
                . '<title>Ошибка</title><body><h1>Ошибка ' . $exception->getStatus() . '</h1>'
                . '<p>' . htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</p></body></html>',
                $exception->getStatus(),
            );
        }
    }
}
