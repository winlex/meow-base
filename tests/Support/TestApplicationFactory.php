<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Repositories\CatRepository;
use App\Services\CatService;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class TestApplicationFactory
{
    public static function create(): Application
    {
        $pdo = TestDatabase::pdo();
        $repository = new CatRepository($pdo);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'strict_variables' => false,
            'cache' => false,
            'autoescape' => 'html',
        ]);
        $twig->addGlobal('app_name', 'Кошки');

        return new Application(new CatService($repository), $repository, $twig, true);
    }
}
