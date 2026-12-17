<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\AppliedTemplateResponseDTO;
use App\Planning\Application\DTO\ApplyTemplateToDayRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\UseCase\ApplyTemplateToDay;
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
use App\Planning\Infrastructure\Controllers\ApplyTemplateToDayController;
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

/** POST /planning/days/templates/apply con `{date, templateId}`. */
#[CoversClass(ApplyTemplateToDayController::class)]
#[UsesClass(PlannedDayJson::class)]
#[UsesClass(ApplyTemplateToDay::class)]
#[UsesClass(ApplyTemplateToDayRequestDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(PlannedDayResponseDTO::class)]
#[UsesClass(PlannedActivityResponseDTO::class)]
#[UsesClass(AppliedTemplateResponseDTO::class)]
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
final class ApplyTemplateToDayControllerTest extends PlannedDayControllersTestCase
{
    #[Test]
    public function it_answers_200_with_the_whole_day(): void
    {
        $office = $this->applied(self::ANA, '2026-12-01', 'Oficina', 'Trabajar')->id()->value();
        $this->planned(self::ANA, self::DAY, 'Comprar pan');

        $this->runController($this->controllerFor(['date' => self::DAY, 'templateId' => $office]));

        self::assertSame(200, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Plantilla aplicada.', $json['msg']);
        self::assertIsArray($json['data']);
        self::assertSame(self::DAY, $json['data']['day']['date']);
        self::assertSame([['id' => $office, 'name' => 'Oficina', 'customized' => false]], $json['data']['day']['templates']);
        self::assertSame(['Comprar pan', 'Trabajar'], array_column($json['data']['day']['activities'], 'title'));
        self::assertSame(['Comprar pan', 'Trabajar'], $this->storedTitles(self::ANA, self::DAY));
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
        return [
            'sin date'       => [['templateId' => self::ANA], 'date'],
            'sin templateId' => [['date' => self::DAY], 'templateId'],
            'id como lista'  => [['date' => self::DAY, 'templateId' => ['x']], null],
            'fecha numérica' => [['date' => 20261216, 'templateId' => self::ANA], null],
        ];
    }

    /** @param array<mixed> $body */
    private function controllerFor(array $body): ApplyTemplateToDayController
    {
        return new ApplyTemplateToDayController(
            new ApplyTemplateToDay($this->days, $this->templates, $this->transaction),
            self::request('POST', '/planning/days/templates/apply', $body),
        );
    }
}
