<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Shared\Infrastructure\Http\Request;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Planning\Domain\Repository\InMemoryDayTemplateRepository;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Support\Http\RunsControllers;

/**
 * Base de los tests de los controllers de plantillas: controller y caso de uso reales sobre los fakes. El usuario de la
 * sesión lo pone en la petición CheckAuthMiddleware.
 */
abstract class DayTemplateControllersTestCase extends TestCase
{
    use RunsControllers;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const ZONE = 'America/Mexico_City';

    protected InMemoryDayTemplateRepository $templates;
    protected TransactionManagerSpy $transaction;
    protected EventDispatcherSpy $events;

    protected function setUp(): void
    {
        $this->templates = new InMemoryDayTemplateRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
        $this->startCapturing();
    }

    protected function tearDown(): void
    {
        $this->stopCapturing();
    }

    /** @param ?array<mixed> $body */
    protected static function requestOf(string $owner, string $method, string $path, ?array $body = null): Request
    {
        $request = Request::reconstitute($method, $path, $body, [], '203.0.113.7', 'Bearer access-token', 'Firefox');
        $request->setUserId($owner);

        return $request;
    }

    /** @return array{string, string} el id de la plantilla y el de su única actividad */
    protected function store(string $owner, string $name, string $title): array
    {
        $template = DayTemplate::create(DayTemplateId::generate(), OwnerId::fromString($owner), DayTemplateName::create($name), [
            new ActivityDetails(ActivityTitle::create($title), null, null, ActivityColor::Green),
        ]);
        $this->templates->save($template);

        return [$template->id()->value(), $template->activities()->all()[0]->id()->value()];
    }

    protected function stored(string $owner, string $id): ?DayTemplate
    {
        return $this->templates->findByIdAndOwnerForUpdate(DayTemplateId::fromString($id), OwnerId::fromString($owner));
    }
}
