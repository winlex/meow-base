<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

final class HealthTest extends ApiTestCase
{
    public function testHealthEndpointReportsDatabaseStatus(): void
    {
        $response = $this->request('GET', '/health');
        $body = json_decode($response->body, true);

        self::assertSame(200, $response->status);
        self::assertSame('ok', $body['status']);
        self::assertSame('ok', $body['checks']['database']['status']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $body['timestamp']);
    }

    public function testApiHealthAliasWorks(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response->status);
        self::assertSame('ok', json_decode($response->body, true)['status']);
    }
}
