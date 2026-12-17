<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\UseCase\ListDayTemplates;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Controllers\DayTemplateJson;
use App\Planning\Infrastructure\Controllers\ListDayTemplatesController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /planning/templates: las plantillas del usuario de la sesión. */
#[CoversClass(ListDayTemplatesController::class)]
#[CoversClass(DayTemplateJson::class)]
#[UsesClass(ListDayTemplates::class)]
#[UsesClass(DayTemplateResponseDTO::class)]
#[UsesClass(TemplateActivityResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class ListDayTemplatesControllerTest extends DayTemplateControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_templates_of_the_session_user(): void
    {
        [$id, $activityId] = $this->store(self::ANA, 'Oficina', 'Trabajar');
        $this->store(self::BETO, 'Campo', 'Pasear');

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame([
            'status' => 'success',
            'code' => null,
            'msg' => 'Se han recuperado las plantillas.',
            'data' => ['templates' => [[
                'id' => $id,
                'name' => 'Oficina',
                'activities' => [['id' => $activityId, 'title' => 'Trabajar', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'green']],
            ]]],
            'metadata' => null,
        ], $this->sentJson());
    }

    #[Test]
    public function without_templates_the_list_is_empty(): void
    {
        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(['templates' => []], $this->sentJson()['data']);
    }

    private function controllerFor(string $owner): ListDayTemplatesController
    {
        return new ListDayTemplatesController(new ListDayTemplates($this->templates), self::requestOf($owner, 'GET', '/planning/templates'));
    }
}
