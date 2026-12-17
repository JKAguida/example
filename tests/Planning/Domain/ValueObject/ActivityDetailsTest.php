<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\TimeSlot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** Lo que se sabe de una actividad. Las notas y el horario pueden faltar. Las reglas son de cada valor. */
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
}
