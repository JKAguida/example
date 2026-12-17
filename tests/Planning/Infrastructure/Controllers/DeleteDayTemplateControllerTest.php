<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\DeleteDayTemplateRequestDTO;
use App\Planning\Application\UseCase\DeleteDayTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Controllers\DeleteDayTemplateController;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /planning/templates/delete con `{templateId, timeZone}`. */
#[CoversClass(DeleteDayTemplateController::class)]
#[UsesClass(DeleteDayTemplate::class)]
#[UsesClass(DeleteDayTemplateRequestDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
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
#[UsesClass(PlanDate::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(DayTemplateDeleted::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
final class DeleteDayTemplateControllerTest extends DayTemplateControllersTestCase
{
    #[Test]
    public function it_deletes_the_template_and_answers_200(): void
    {
        [$id] = $this->store(self::ANA, 'Oficina', 'Trabajar');

        $this->runController($this->controllerFor(self::ANA, ['templateId' => $id, 'timeZone' => self::ZONE]));

        self::assertNull($this->stored(self::ANA, $id));
        self::assertSame(200, http_response_code());
        self::assertSame(['status' => 'success', 'code' => null, 'msg' => 'Plantilla eliminada.', 'data' => null, 'metadata' => null], $this->sentJson());
    }

    #[Test]
    public function without_its_fields_the_payload_is_incomplete_and_one_that_is_not_text_is_client_input(): void
    {
        $missing = $this->failureOfController($this->controllerFor(self::ANA, ['templateId' => self::ANA]));
        $notText = $this->failureOfController($this->controllerFor(self::ANA, ['templateId' => ['x'], 'timeZone' => self::ZONE]));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['timeZone']], $missing->context());
        self::assertInstanceOf(InvalidInputException::class, $notText);
        $this->assertNothingWasSent();
    }

    #[Test]
    public function the_template_of_another_user_goes_up_as_not_found(): void
    {
        [$id] = $this->store(self::ANA, 'Oficina', 'Trabajar');

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['templateId' => $id, 'timeZone' => self::ZONE]));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $error);
        self::assertNotNull($this->stored(self::ANA, $id));
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): DeleteDayTemplateController
    {
        return new DeleteDayTemplateController(
            new DeleteDayTemplate($this->templates, $this->transaction, $this->events),
            self::requestOf($owner, 'POST', '/planning/templates/delete', $body),
        );
    }
}
