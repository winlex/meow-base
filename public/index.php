<?php

declare(strict_types=1);

use App\Application;
use App\Config;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\CatRepository;
use App\Services\CatService;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = Config::fromEnv();
date_default_timezone_set((string) $config->get('timezone', 'UTC'));

$request = Request::fromGlobals();

try {
    $pdo = Database::connect($config->getDatabase());
} catch (Throwable $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());

    $body = $request->wantsJson()
        ? ['error' => ['code' => 'service_unavailable', 'message' => 'База данных недоступна.']]
        : null;

    if ($body !== null) {
        Response::json($body, 503)->send();
    } else {
        Response::html(
            '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Сервис недоступен</title>'
            . '<body><h1>Сервис временно недоступен</h1><p>База данных недоступна.</p></body></html>',
            503,
        )->send();
    }

    exit;
}

$twig = new Environment(new FilesystemLoader((string) $config->get('views_path')), [
    'strict_variables' => false,
    'debug' => $config->isDebug(),
    'cache' => false,
    'autoescape' => 'html',
]);
$twig->addGlobal('app_name', (string) $config->get('app_name', 'Кошки'));

$repository = new CatRepository($pdo);
$application = new Application(
    new CatService($repository),
    $repository,
    $twig,
    $config->isDebug(),
);

$application->handle($request)->send();
