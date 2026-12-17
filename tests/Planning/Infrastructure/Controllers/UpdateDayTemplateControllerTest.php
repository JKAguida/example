<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\DTO\UpdateDayTemplateRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\UpdateDayTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Events\DayTemplateUpdated;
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
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Planning\Infrastructure\Controllers\DayTemplateJson;
use App\Planning\Infrastructure\Controllers\TemplateActivitiesJson;
use App\Planning\Infrastructure\Controllers\UpdateDayTemplateController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /planning/templates/update con `{templateId, name, activities, timeZone}`: la plantilla entera. */
#[CoversClass(UpdateDayTemplateController::class)]
#[UsesClass(TemplateActivitiesJson::class)]
#[UsesClass(DayTemplateJson::class)]
#[UsesClass(UpdateDayTemplate::class)]
#[UsesClass(UpdateDayTemplateRequestDTO::class)]
#[UsesClass(TemplateActivityRequestDTO::class)]
#[UsesClass(ActivityRequestDTO::class)]
#[UsesClass(ActivityDetailsFromRequest::class)]
#[UsesClass(DayTemplateResponseDTO::class)]
#[UsesClass(TemplateActivityResponseDTO::class)]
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
#[UsesClass(TemplateActivityDraft::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(DayTemplateUpdated::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
final class UpdateDayTemplateControllerTest extends DayTemplateControllersTestCase
{
    #[Test]
    public function it_replaces_the_template_and_answers_200_with_it(): void
    {
        [$id, $activityId] = $this->store(self::ANA, 'Oficina', 'Trabajar');

        $this->runController($this->controllerFor(self::ANA, ['templateId' => $id, 'name' => 'Casa', 'timeZone' => self::ZONE, 'activities' => [
            ['id' => $activityId, 'title' => 'Descansar', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'teal'],
        ]]));

        self::assertSame(200, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Plantilla actualizada.', $json['msg']);
        self::assertSame(['template' => [
            'id' => $id,
            'name' => 'Casa',
            'activities' => [['id' => $activityId, 'title' => 'Descansar', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'teal']],
        ]], $json['data']);
        self::assertSame('Casa', $this->stored(self::ANA, $id)?->name()->value());
    }

    #[Test]
    public function without_the_id_or_the_zone_the_payload_is_incomplete(): void
    {
        $error = $this->failureOfController($this->controllerFor(self::ANA, ['name' => 'Casa', 'activities' => []]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['templateId', 'timeZone']], $error->context());
        $this->assertNothingWasSent();
    }

    /** El IDOR: el id de Ana con la sesión de Beto sube como "no encontrada" y la plantilla no cambia. */
    #[Test]
    public function the_template_of_another_user_goes_up_as_not_found(): void
    {
        [$id] = $this->store(self::ANA, 'Oficina', 'Trabajar');

        $error = $this->failureOfController($this->controllerFor(self::BETO, ['templateId' => $id, 'name' => 'Robada', 'timeZone' => self::ZONE, 'activities' => [['title' => 'Nada', 'color' => 'red']]]));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $error);
        self::assertSame('Oficina', $this->stored(self::ANA, $id)?->name()->value());
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): UpdateDayTemplateController
    {
        return new UpdateDayTemplateController(
            new UpdateDayTemplate($this->templates, $this->transaction, $this->events),
            self::requestOf($owner, 'POST', '/planning/templates/update', $body),
        );
    }
}
