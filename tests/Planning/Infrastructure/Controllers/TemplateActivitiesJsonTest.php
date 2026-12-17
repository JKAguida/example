<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Controllers;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Infrastructure\Controllers\TemplateActivitiesJson;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** Las actividades de una plantilla tal como llegan en el JSON: aquí solo presencia y tipo, no si el valor vale. */
#[CoversClass(TemplateActivitiesJson::class)]
#[UsesClass(TemplateActivityRequestDTO::class)]
#[UsesClass(ActivityRequestDTO::class)]
final class TemplateActivitiesJsonTest extends TestCase
{
    #[Test]
    public function it_reads_every_field_and_the_optional_ones_can_be_missing_or_null(): void
    {
        $read = TemplateActivitiesJson::read([
            ['id' => 'x', 'title' => 'Dormir', 'notes' => 'Pronto', 'start' => '23:00', 'end' => '07:00', 'color' => 'blue'],
            ['id' => null, 'title' => 'Comer', 'notes' => null, 'start' => null, 'end' => null, 'color' => 'red'],
            ['title' => '', 'color' => ''],
        ]);

        self::assertSame([
            ['x', 'Dormir', 'Pronto', '23:00', '07:00', 'blue'],
            [null, 'Comer', null, null, null, 'red'],
            [null, '', null, null, null, ''],
        ], array_map(static fn(TemplateActivityRequestDTO $a) => [
            $a->id(), $a->activity()->title(), $a->activity()->notes(), $a->activity()->start(), $a->activity()->end(), $a->activity()->color(),
        ], $read));
    }

    #[Test]
    #[DataProvider('invalidActivities')]
    public function anything_else_is_client_input_and_the_message_names_the_field_without_the_value(mixed $activity, string $named): void
    {
        try {
            TemplateActivitiesJson::read([['title' => 'Comer', 'color' => 'red'], $activity]);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('ctividad 1', $e->getMessage());
            self::assertStringContainsString($named, $e->getMessage());
            self::assertStringNotContainsString('777', $e->getMessage());
        }
    }

    /** @return array<string, array{mixed, string}> */
    public static function invalidActivities(): array
    {
        return [
            'un texto'            => ['777', 'no es un objeto'],
            'null'                => [null, 'no es un objeto'],
            'una lista'           => [['777'], 'no es un objeto'],
            'un objeto vacío'     => [[], '"title","color"'],
            'sin título'          => [['color' => 'red'], '"title"'],
            'título null'         => [['title' => null, 'color' => 'red'], '"title"'],
            'título numérico'     => [['title' => 777, 'color' => 'red'], '"title"'],
            'color como lista'    => [['title' => 'Comer', 'color' => ['777']], '"color"'],
            'id numérico'         => [['id' => 777, 'title' => 'Comer', 'color' => 'red'], '"id"'],
            'notas como lista'    => [['title' => 'Comer', 'color' => 'red', 'notes' => ['777']], '"notes"'],
            'inicio numérico'     => [['title' => 'Comer', 'color' => 'red', 'start' => 777], '"start"'],
            'fin booleano'        => [['title' => 'Comer', 'color' => 'red', 'end' => false], '"end"'],
        ];
    }
}
