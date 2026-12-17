<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\GetPlannedWeekRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\PlannedWeekResponseDTO;
use App\Planning\Application\UseCase\GetPlannedWeek;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityOrigin;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\AppliedTemplate;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlanWeek;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Controllers\GetPlannedWeekController;
use App\Planning\Infrastructure\Controllers\PlannedDayJson;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /planning/week?date=2026-12-16: la semana del usuario de la sesión. */
#[CoversClass(GetPlannedWeekController::class)]
#[CoversClass(PlannedDayJson::class)]
#[UsesClass(GetPlannedWeek::class)]
#[UsesClass(GetPlannedWeekRequestDTO::class)]
#[UsesClass(PlannedWeekResponseDTO::class)]
#[UsesClass(PlanWeek::class)]
#[UsesClass(PlannedDayResponseDTO::class)]
#[UsesClass(PlannedActivityResponseDTO::class)]
#[UsesClass(AppliedTemplateResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(PlannedDay::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityOrigin::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(AppliedTemplate::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(PlannedActivity::class)]
#[UsesClass(PlannedActivityId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class GetPlannedWeekControllerTest extends PlannedDayControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_shape_of_the_spec(): void
    {
        $office = $this->applied(self::ANA, '2026-12-13', 'Oficina', 'Trabajar')->id()->value();
        $sleep = $this->planned(self::ANA, '2026-12-12', 'Dormir', '23:00', '07:00');
        $this->planned(self::BETO, '2026-12-13', 'De Beto');

        $this->runController($this->controllerFor(['date' => '2026-12-16']));

        self::assertSame(200, http_response_code());
        $json = $this->sentJson();
        self::assertIsArray($json['data']);
        $week = $json['data']['week'];
        self::assertSame(['start', 'carriedOver', 'days'], array_keys($week));
        self::assertSame('2026-12-13', $week['start']);
        self::assertSame([[
            'id' => $sleep, 'title' => 'Dormir', 'notes' => null, 'start' => '23:00', 'end' => '07:00', 'color' => 'green', 'done' => false, 'templateId' => null,
        ]], $week['carriedOver']);
        self::assertCount(7, $week['days']);
        self::assertSame([
            'date' => '2026-12-13',
            'templates' => [['id' => $office, 'name' => 'Oficina', 'customized' => false]],
            'activities' => [[
                'id' => $this->activityId(self::ANA, '2026-12-13', 'Trabajar'),
                'title' => 'Trabajar', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'green', 'done' => false, 'templateId' => $office,
            ]],
        ], $week['days'][0]);
        self::assertSame(['date' => '2026-12-19', 'templates' => [], 'activities' => []], $week['days'][6]);
    }

    #[Test]
    public function without_a_date_the_payload_is_incomplete_and_a_list_is_client_input(): void
    {
        self::assertInstanceOf(IncompletePayloadException::class, $this->failureOfController($this->controllerFor([])));
        self::assertInstanceOf(InvalidInputException::class, $this->failureOfController($this->controllerFor(['date' => ['2026-12-16']])));
        $this->assertNothingWasSent();
    }

    /** @param array<string, mixed> $query */
    private function controllerFor(array $query): GetPlannedWeekController
    {
        return new GetPlannedWeekController(new GetPlannedWeek($this->days, $this->templates), self::request('GET', '/planning/week', query: $query));
    }
}
