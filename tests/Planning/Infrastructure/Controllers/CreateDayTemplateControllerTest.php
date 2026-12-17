<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\CreateDayTemplateRequestDTO;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\CreateDayTemplate;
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
use App\Planning\Infrastructure\Controllers\CreateDayTemplateController;
use App\Planning\Infrastructure\Controllers\DayTemplateJson;
use App\Planning\Infrastructure\Controllers\TemplateActivitiesJson;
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

/** POST /planning/templates/create con `{name, activities}`. */
#[CoversClass(CreateDayTemplateController::class)]
#[UsesClass(TemplateActivitiesJson::class)]
#[UsesClass(DayTemplateJson::class)]
#[UsesClass(CreateDayTemplate::class)]
#[UsesClass(CreateDayTemplateRequestDTO::class)]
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
final class CreateDayTemplateControllerTest extends DayTemplateControllersTestCase
{
    #[Test]
    public function it_creates_the_template_and_answers_201_with_it(): void
    {
        $this->runController($this->controllerFor(['name' => 'Oficina', 'activities' => [
            ['title' => 'Dormir', 'notes' => 'Sin pantallas', 'start' => '23:00', 'end' => '07:00', 'color' => 'blue'],
        ]]));

        self::assertSame(201, http_response_code());
        $json = $this->sentJson();
        self::assertSame('Plantilla creada.', $json['msg']);
        $stored = $this->templates->findAllByOwner(OwnerId::fromString(self::ANA))[0] ?? null;
        self::assertNotNull($stored);
        self::assertSame(['template' => [
            'id' => $stored->id()->value(),
            'name' => 'Oficina',
            'activities' => [[
                'id' => $stored->activities()->all()[0]->id()->value(),
                'title' => 'Dormir', 'notes' => 'Sin pantallas', 'start' => '23:00', 'end' => '07:00', 'color' => 'blue',
            ]],
        ]], $json['data']);
    }

    /** Una plantilla nueva solo tiene actividades nuevas: un id que venga no se usa, aunque sea de otra persona. */
    #[Test]
    public function an_id_sent_with_an_activity_is_not_used(): void
    {
        [, $foreign] = $this->store(self::BETO, 'Campo', 'Pasear');

        $this->runController($this->controllerFor(['name' => 'Oficina', 'activities' => [['id' => $foreign, 'title' => 'Comer', 'color' => 'red']]]));

        $stored = $this->templates->findAllByOwner(OwnerId::fromString(self::ANA))[0] ?? null;
        self::assertNotNull($stored);
        self::assertNotSame($foreign, $stored->activities()->all()[0]->id()->value());
    }

    /**
     * @param ?array<mixed> $body
     * @param list<string>  $missing
     */
    #[Test]
    #[DataProvider('incompleteBodies')]
    public function without_a_field_the_payload_is_incomplete(?array $body, array $missing): void
    {
        $error = $this->failureOfController($this->controllerFor($body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => $missing], $error->context());
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{?array<mixed>, list<string>}> */
    public static function incompleteBodies(): array
    {
        return [
            'sin cuerpo'      => [null, ['name']],
            'sin nombre'      => [['activities' => []], ['name']],
            'sin actividades' => [['name' => 'Oficina'], ['activities']],
        ];
    }

    #[Test]
    public function activities_that_are_not_a_list_are_client_input(): void
    {
        $error = $this->failureOfController($this->controllerFor(['name' => 'Oficina', 'activities' => ['title' => 'Comer', 'color' => 'red']]));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->templates->count());
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(?array $body): CreateDayTemplateController
    {
        return new CreateDayTemplateController(
            new CreateDayTemplate($this->templates, $this->transaction),
            self::requestOf(self::ANA, 'POST', '/planning/templates/create', $body),
        );
    }
}
