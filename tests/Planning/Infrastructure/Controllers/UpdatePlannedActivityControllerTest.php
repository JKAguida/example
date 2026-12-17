<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\UpdatePlannedActivityRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\UpdatePlannedActivity;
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
use App\Planning\Infrastructure\Controllers\PlannedDayJson;
use App\Planning\Infrastructure\Controllers\UpdatePlannedActivityController;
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

/** POST /planning/activities/update con `{date, activityId}` y la actividad entera. */
#[CoversClass(UpdatePlannedActivityController::class)]
#[UsesClass(PlannedDayJson::class)]
#[UsesClass(UpdatePlannedActivity::class)]
#[UsesClass(UpdatePlannedActivityRequestDTO::class)]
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
final class UpdatePlannedActivityControllerTest extends PlannedDayControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_whole_day_and_what_is_not_sent_is_emptied(): void
    {
        $id = $this->planned(self::ANA, self::DAY, 'Comer', '14:00', '15:00');

        $this->runController($this->controllerFor(['date' => self::DAY, 'activityId' => $id, 'title' => 'Comer fuera', 'color' => 'red']));

        self::assertSame(200, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Actividad actualizada.', $json['msg']);
        self::assertSame(['day' => ['date' => self::DAY, 'templates' => [], 'activities' => [[
            'id' => $id, 'title' => 'Comer fuera', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'red', 'done' => false, 'templateId' => null,
        ]]]], $json['data']);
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
        $whole = ['date' => self::DAY, 'activityId' => self::ANA, 'title' => 'Comer', 'color' => 'red'];

        return [
            'sin date' => [array_diff_key($whole, ['date' => 0]), 'date'],
            'sin activityId' => [array_diff_key($whole, ['activityId' => 0]), 'activityId'],
            'sin title' => [array_diff_key($whole, ['title' => 0]), 'title'],
            'sin color' => [array_diff_key($whole, ['color' => 0]), 'color'],
            'notas como lista' => [['notes' => ['x']] + $whole, null],
            'inicio numérico' => [['start' => 9] + $whole, null],
            'fin booleano' => [['end' => false] + $whole, null],
        ];
    }

    /** @param array<mixed> $body */
    private function controllerFor(array $body): UpdatePlannedActivityController
    {
        return new UpdatePlannedActivityController(
            new UpdatePlannedActivity($this->days, $this->templates, $this->transaction),
            self::request('POST', '/planning/activities/update', $body),
        );
    }
}
