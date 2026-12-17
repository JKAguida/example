<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Shared\Infrastructure\Http\Request;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Support\Http\RunsControllers;
use Tests\Support\Planning\PlansDays;

/** Base de los tests de los controllers de la semana: controller y caso de uso reales sobre los fakes, con la sesión de Ana. */
abstract class PlannedDayControllersTestCase extends TestCase
{
    use PlansDays;
    use RunsControllers;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const DAY = '2026-12-16';

    protected TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->withoutAnythingPlanned();
        $this->transaction = new TransactionManagerSpy();
        $this->startCapturing();
    }

    protected function tearDown(): void
    {
        $this->stopCapturing();
    }

    /**
     * @param ?array<mixed> $body
     * @param array<string, mixed> $query
     */
    protected static function request(string $method, string $path, ?array $body = null, array $query = []): Request
    {
        $request = Request::reconstitute($method, $path, $body, $query, '203.0.113.7', 'Bearer access-token', 'Firefox');
        $request->setUserId(self::ANA);

        return $request;
    }
}
