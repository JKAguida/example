<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Las actividades de una plantilla: de 1 a 50, cada id una vez y siempre en el orden del día. Al editarlas, las que ya
 * estaban conservan su id y uno que no es de la plantilla se rechaza.
 */
#[CoversClass(TemplateActivities::class)]
#[CoversClass(TemplateActivity::class)]
#[CoversClass(TemplateActivityDraft::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
final class TemplateActivitiesTest extends TestCase
{
    private const ID_1 = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const ID_2 = '019aff3e-7c3d-7e4f-8a51-000000000002';
    private const ID_3 = '019aff3e-7c3d-7e4f-8a51-000000000003';

    #[Test]
    public function every_new_activity_gets_its_own_id(): void
    {
        $all = TemplateActivities::create([self::details('Correr'), self::details('Correr')])->all();

        self::assertCount(2, $all);
        self::assertFalse($all[0]->id()->equals($all[1]->id()));
    }

    #[Test]
    public function from_1_to_50_activities_are_accepted(): void
    {
        self::assertCount(1, TemplateActivities::create([self::details('Correr')])->all());
        self::assertCount(50, TemplateActivities::create(array_fill(0, 50, self::details('Correr')))->all());
    }

    #[Test]
    public function an_empty_template_is_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        TemplateActivities::create([]);
    }

    #[Test]
    public function more_than_50_activities_are_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        TemplateActivities::create(array_fill(0, 51, self::details('Correr')));
    }

    #[Test]
    public function they_come_in_the_order_of_the_day_whatever_the_order_given(): void
    {
        $activities = TemplateActivities::create([
            self::details('Dormir', '23:00', '07:00'),
            self::details('Trabajar', '09:00', '14:00'),
            self::details('Comprar pan'),
            self::details('Desayunar', '08:00', '08:30'),
        ]);

        self::assertSame(['Comprar pan', 'Desayunar', 'Trabajar', 'Dormir'], self::titles($activities));
    }

    #[Test]
    public function two_that_tie_go_by_id(): void
    {
        $activities = TemplateActivities::fromStored([self::stored(self::ID_2, 'Correr'), self::stored(self::ID_1, 'Correr')]);

        self::assertSame([self::ID_1, self::ID_2], self::ids($activities));
    }

    #[Test]
    public function editing_keeps_the_id_of_those_that_stay_and_gives_one_to_the_new(): void
    {
        $before = TemplateActivities::fromStored([self::stored(self::ID_1, 'Correr'), self::stored(self::ID_2, 'Leer')]);

        $after = $before->edited([self::draft(self::ID_2, 'Leer una hora'), self::draft(null, 'Nadar')]);

        self::assertSame(['Leer una hora', 'Nadar'], self::titles($after));
        self::assertSame(self::ID_2, self::ids($after)[0]);
        self::assertNotContains(self::ids($after)[1], [self::ID_1, self::ID_2]);
        // La de antes no cambia.
        self::assertSame(['Correr', 'Leer'], self::titles($before));
    }

    #[Test]
    public function an_id_that_is_not_of_this_template_is_client_input(): void
    {
        $activities = TemplateActivities::fromStored([self::stored(self::ID_1, 'Correr')]);
        $this->expectException(InvalidInputException::class);

        $activities->edited([self::draft(self::ID_1, 'Correr'), self::draft(self::ID_3, 'De otra')]);
    }

    #[Test]
    public function the_same_id_twice_is_client_input(): void
    {
        $activities = TemplateActivities::fromStored([self::stored(self::ID_1, 'Correr')]);
        $this->expectException(InvalidInputException::class);

        $activities->edited([self::draft(self::ID_1, 'Correr'), self::draft(self::ID_1, 'Nadar')]);
    }

    #[Test]
    public function editing_has_the_same_limits(): void
    {
        $activities = TemplateActivities::fromStored([self::stored(self::ID_1, 'Correr')]);
        $this->expectException(InvalidInputException::class);

        $activities->edited([]);
    }

    #[Test]
    public function a_stored_template_without_activities_is_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        TemplateActivities::fromStored([]);
    }

    private static function details(string $title, ?string $start = null, ?string $end = null): ActivityDetails
    {
        return new ActivityDetails(ActivityTitle::create($title), null, TimeSlot::fromOptional($start, $end), ActivityColor::Blue);
    }

    private static function stored(string $id, string $title): TemplateActivity
    {
        return new TemplateActivity(TemplateActivityId::fromString($id), self::details($title));
    }

    private static function draft(?string $id, string $title): TemplateActivityDraft
    {
        return new TemplateActivityDraft($id === null ? null : TemplateActivityId::fromString($id), self::details($title));
    }

    /** @return list<string> */
    private static function titles(TemplateActivities $activities): array
    {
        return array_map(static fn(TemplateActivity $a) => $a->details()->title()->value(), $activities->all());
    }

    /** @return list<string> */
    private static function ids(TemplateActivities $activities): array
    {
        return array_map(static fn(TemplateActivity $a) => $a->id()->value(), $activities->all());
    }
}
