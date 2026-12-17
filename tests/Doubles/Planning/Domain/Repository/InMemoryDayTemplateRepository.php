<?php

declare(strict_types=1);

namespace Tests\Doubles\Planning\Domain\Repository;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;

/**
 * Fake: un repositorio de plantillas que funciona de verdad, en memoria. Guarda y devuelve copias rehechas con
 * reconstitute() (sin los eventos pendientes, como al leer de MySQL), copia el índice único (dueño, nombre sin
 * distinguir mayúsculas) y no cambia el dueño de una plantilla guardada.
 *
 * No bloquea: "ForUpdate" aquí es una lectura normal. Que otra petición espere lo prueba DayTemplateRepositoryTest
 * contra MySQL.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryDayTemplateRepository implements DayTemplateRepositoryInterface
{
    /** @var array<string, DayTemplate> por templateId */
    private array $templates = [];

    public function findByIdAndOwnerForUpdate(DayTemplateId $id, OwnerId $ownerId): ?DayTemplate
    {
        $stored = $this->templates[$id->value()] ?? null;

        return $stored === null || !$stored->ownerId()->equals($ownerId) ? null : self::copy($stored);
    }

    public function findAllByOwner(OwnerId $ownerId): array
    {
        $mine = array_values(array_filter($this->templates, static fn(DayTemplate $t) => $t->ownerId()->equals($ownerId)));
        usort($mine, static fn(DayTemplate $a, DayTemplate $b): int => self::key($a) <=> self::key($b));

        return array_map(self::copy(...), $mine);
    }

    public function findNamesByOwner(OwnerId $ownerId): array
    {
        return array_map(
            static fn(DayTemplate $t) => $t->name(),
            array_filter($this->templates, static fn(DayTemplate $t) => $t->ownerId()->equals($ownerId)),
        );
    }

    public function save(DayTemplate $template): void
    {
        $id = $template->id()->value();
        $owner = isset($this->templates[$id]) ? $this->templates[$id]->ownerId() : $template->ownerId();

        foreach ($this->templates as $storedId => $stored) {
            if ($storedId !== $id && $stored->ownerId()->equals($owner) && self::key($stored) === self::key($template)) {
                throw new DayTemplateNameAlreadyExistsException('Ya hay una plantilla del usuario con ese nombre (índice único de planning_day_templates)');
            }
        }

        $this->templates[$id] = DayTemplate::reconstitute($template->id(), $owner, $template->name(), $template->activities());
    }

    public function delete(DayTemplate $template): void
    {
        $stored = $this->templates[$template->id()->value()] ?? null;
        if ($stored !== null && $stored->ownerId()->equals($template->ownerId())) {
            unset($this->templates[$template->id()->value()]);
        }
    }

    /** Solo para los tests: cuántas plantillas hay guardadas, de cualquier dueño. */
    public function count(): int
    {
        return count($this->templates);
    }

    private static function key(DayTemplate $template): string
    {
        return mb_strtolower($template->name()->value(), 'UTF-8');
    }

    private static function copy(DayTemplate $template): DayTemplate
    {
        return DayTemplate::reconstitute($template->id(), $template->ownerId(), $template->name(), $template->activities());
    }
}
