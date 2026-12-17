<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\CreateDayTemplateRequestDTO;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\CreateDayTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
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
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Crear una plantilla de día con sus actividades. No despacha nada: una plantilla nueva no está en ningún día. */
#[CoversClass(CreateDayTemplate::class)]
#[CoversClass(CreateDayTemplateRequestDTO::class)]
#[CoversClass(ActivityRequestDTO::class)]
#[CoversClass(ActivityDetailsFromRequest::class)]
#[CoversClass(DayTemplateResponseDTO::class)]
#[CoversClass(TemplateActivityResponseDTO::class)]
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
#[UsesClass(DayTemplateNameAlreadyExistsException::class)]
final class CreateDayTemplateTest extends DayTemplateUseCaseTestCase
{
    #[Test]
    public function it_saves_the_template_and_returns_it_with_the_ids_of_its_activities(): void
    {
        $created = $this->useCase()->execute(new CreateDayTemplateRequestDTO(self::ANA, ' Día de oficina ', [
            self::activity('Dormir', '23:00', '07:00', 'Sin pantallas', 'purple'),
            self::activity('Comprar pan', notes: '  ', color: 'gray'),
        ]));

        $stored = $this->stored($created->id(), self::ANA);
        self::assertNotNull($stored);
        self::assertSame('Día de oficina', $stored->name()->value());
        self::assertSame([
            ['Comprar pan', null, null, null, 'gray'],
            ['Dormir', 'Sin pantallas', '23:00', '07:00', 'purple'],
        ], self::describe($stored));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());

        self::assertSame('Día de oficina', $created->name());
        self::assertSame(
            $this->activityIds($created->id(), self::ANA),
            array_combine(
                array_map(static fn(TemplateActivityResponseDTO $a) => $a->title(), $created->activities()),
                array_map(static fn(TemplateActivityResponseDTO $a) => $a->id(), $created->activities()),
            ),
        );
        $sleep = $created->activities()[1];
        self::assertSame(['Sin pantallas', '23:00', '07:00', 'purple'], [$sleep->notes(), $sleep->start(), $sleep->end(), $sleep->color()]);
    }

    /** @param list<ActivityRequestDTO> $activities */
    #[Test]
    #[DataProvider('invalidData')]
    public function invalid_data_is_rejected_before_the_transaction(string $name, array $activities): void
    {
        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateDayTemplateRequestDTO(self::ANA, $name, $activities)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
        self::assertSame(0, $this->templates->count());
    }

    /** @return array<string, array{string, list<ActivityRequestDTO>}> */
    public static function invalidData(): array
    {
        return [
            'nombre vacío'       => [' ', [self::activity('Trabajar')]],
            'sin actividades'    => ['Oficina', []],
            '51 actividades'     => ['Oficina', array_fill(0, 51, self::activity('Trabajar'))],
            'título vacío'       => ['Oficina', [self::activity('')]],
            'notas muy largas'   => ['Oficina', [self::activity('Trabajar', notes: str_repeat('a', 501))]],
            'solo inicio'        => ['Oficina', [self::activity('Trabajar', '09:00')]],
            'inicio y fin iguales' => ['Oficina', [self::activity('Trabajar', '09:00', '09:00')]],
            'color desconocido'  => ['Oficina', [self::activity('Trabajar', color: 'pink')]],
        ];
    }

    #[Test]
    public function a_name_the_owner_already_uses_is_rejected_and_another_owner_can_use_it(): void
    {
        $this->store(self::ANA, 'Oficina', ['Trabajar']);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateDayTemplateRequestDTO(self::ANA, 'OFICINA', [self::activity('Comer')])));

        self::assertInstanceOf(DayTemplateNameAlreadyExistsException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame('Oficina', $this->useCase()->execute(new CreateDayTemplateRequestDTO(self::BETO, 'Oficina', [self::activity('Comer')]))->name());
    }

    private function useCase(): CreateDayTemplate
    {
        return new CreateDayTemplate($this->templates, $this->transaction);
    }
}
