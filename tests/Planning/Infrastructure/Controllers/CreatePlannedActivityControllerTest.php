<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\CreatePlannedActivityRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\CreatePlannedActivity;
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
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Controllers\CreatePlannedActivityController;
use App\Planning\Infrastructure\Controllers\PlannedDayJson;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /planning/activities/create con `{date, title, notes, start, end, color}`. */
#[CoversClass(CreatePlannedActivityController::class)]
#[UsesClass(PlannedDayJson::class)]
#[UsesClass(CreatePlannedActivity::class)]
#[UsesClass(CreatePlannedActivityRequestDTO::class)]
#[UsesClass(ActivityRequestDTO::class)]
#[UsesClass(ActivityDetailsFromRequest::class)]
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
final class CreatePlannedActivityControllerTest extends PlannedDayControllersTestCase
{
    #[Test]
    public function it_answers_201_with_the_whole_day(): void
    {
        $this->planned(self::ANA, self::DAY, 'Comprar pan');

        $this->runController($this->controllerFor(['date' => self::DAY, 'title' => 'Dormir', 'notes' => 'Pronto', 'start' => '23:00', 'end' => '07:00', 'color' => 'blue']));

        self::assertSame(201, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Actividad añadida.', $json['msg']);
        self::assertIsArray($json['data']);
        self::assertSame([self::DAY, ['Comprar pan', 'Dormir']], [$json['data']['day']['date'], array_column($json['data']['day']['activities'], 'title')]);
        self::assertSame([
            'id' => $this->activityId(self::ANA, self::DAY, 'Dormir'),
            'title' => 'Dormir', 'notes' => 'Pronto', 'start' => '23:00', 'end' => '07:00', 'color' => 'blue', 'done' => false, 'templateId' => null,
        ], $json['data']['day']['activities'][1]);
    }

    #[Test]
    public function the_notes_and_the_times_can_be_missing_or_null(): void
    {
        $this->runController($this->controllerFor(['date' => self::DAY, 'title' => 'Comer', 'color' => 'red', 'notes' => null, 'start' => null]));

        self::assertSame(['Comer'], $this->storedTitles(self::ANA, self::DAY));
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('badBodies')]
    public function a_missing_field_is_an_incomplete_payload_and_another_type_is_client_input(array $body, ?string $missing): void
    {
        $error = $this->failureOfController($this->controllerFor($body));

        if ($missing === null) {
            self::assertInstanceOf(InvalidInputException::class, $error);
        } else {
            self::assertInstanceOf(IncompletePayloadException::class, $error);
            self::assertSame(['missingFields' => [$missing]], $error->context());
        }
        $this->assertNothingWasSent();
        self::assertSame([], $this->transaction->calls());
    }

    /** @return array<string, array{array<mixed>, ?string}> el cuerpo y el campo que falta, o null si es de otro tipo */
    public static function badBodies(): array
    {
        $whole = ['date' => self::DAY, 'title' => 'Comer', 'color' => 'red'];

        return [
            'sin date' => [array_diff_key($whole, ['date' => 0]), 'date'],
            'sin title' => [array_diff_key($whole, ['title' => 0]), 'title'],
            'sin color' => [array_diff_key($whole, ['color' => 0]), 'color'],
            'notas como lista' => [['notes' => ['x']] + $whole, null],
            'inicio numérico' => [['start' => 9] + $whole, null],
            'fin booleano' => [['end' => false] + $whole, null],
        ];
    }

    /** @param array<mixed> $body */
    private function controllerFor(array $body): CreatePlannedActivityController
    {
        return new CreatePlannedActivityController(
            new CreatePlannedActivity($this->days, $this->templates, $this->transaction),
            self::request('POST', '/planning/activities/create', $body),
        );
    }
}
