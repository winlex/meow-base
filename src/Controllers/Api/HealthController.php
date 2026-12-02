<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Http\Request;
use App\Http\Response;
use App\Repositories\CatRepository;
use Throwable;

final class HealthController
{
    public function __construct(private readonly CatRepository $cats)
    {
    }

    public function show(Request $request, array $params = []): Response
    {
        try {
            $this->cats->healthCheck();

            return Response::json([
                'status' => 'ok',
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'checks' => [
                    'database' => ['status' => 'ok'],
                ],
            ]);
        } catch (Throwable $exception) {
            error_log('Healthcheck failed: ' . $exception->getMessage());

            return Response::json([
                'status' => 'error',
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'checks' => [
                    'database' => ['status' => 'error'],
                ],
            ], 503);
        }
    }
}
