<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\TimeSlot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Lo que se sabe de una actividad. Las notas y el horario pueden faltar. Las reglas son de cada valor;
 * aquí, además, el orden en que van las actividades de un día.
 */
#[CoversClass(ActivityDetails::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(ActivityColor::class)]
final class ActivityDetailsTest extends TestCase
{
    #[Test]
    public function it_holds_what_is_known_of_an_activity(): void
    {
        $title = ActivityTitle::create('Dormir');
        $notes = ActivityNotes::create('Sin pantallas');
        $slot = TimeSlot::create('23:00', '07:00');

        $details = new ActivityDetails($title, $notes, $slot, ActivityColor::Blue);

        self::assertSame($title, $details->title());
        self::assertSame($notes, $details->notes());
        self::assertSame($slot, $details->timeSlot());
        self::assertSame(ActivityColor::Blue, $details->color());
    }

    #[Test]
    public function the_notes_and_the_time_are_optional(): void
    {
        $details = new ActivityDetails(ActivityTitle::create('Comprar pan'), null, null, ActivityColor::Gray);

        self::assertNull($details->notes());
        self::assertNull($details->timeSlot());
    }

    #[Test]
    #[DataProvider('inOrder')]
    public function the_first_goes_before_the_second(ActivityDetails $first, ActivityDetails $second): void
    {
        self::assertLessThan(0, $first->compareTo($second));
        self::assertGreaterThan(0, $second->compareTo($first));
    }

    /** @return array<string, array{ActivityDetails, ActivityDetails}> */
    public static function inOrder(): array
    {
        return [
            'sin hora antes que a las 00:00'      => [self::at('Zumo', null), self::at('Agua', '00:00')],
            'por inicio antes que por título'     => [self::at('Zumo', '08:00'), self::at('Agua', '09:00')],
            'a la misma hora, por título'         => [self::at('Agua', '08:00'), self::at('Zumo', '08:00')],
            'sin distinguir mayúsculas'           => [self::at('agua', '08:00'), self::at('Zumo', '08:00')],
            'sin hora las dos, por título'        => [self::at('Agua', null), self::at('zumo', null)],
        ];
    }

    #[Test]
    public function two_with_the_same_start_and_title_tie(): void
    {
        self::assertSame(0, self::at('Agua', '08:00')->compareTo(self::at('AGUA', '08:00')));
    }

    private static function at(string $title, ?string $start): ActivityDetails
    {
        return new ActivityDetails(ActivityTitle::create($title), null, TimeSlot::fromOptional($start, $start === null ? null : '23:00'), ActivityColor::Blue);
    }
}
