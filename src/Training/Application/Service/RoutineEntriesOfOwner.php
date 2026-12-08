<?php

namespace App\Training\Application\Service;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Weight;

/**
 * Lo que comparten CreateRoutine y UpdateRoutine: convertir las entradas que manda el cliente y comprobar que
 * sus ejercicios son de quien guarda la rutina. Como CreateUserService en Auth: no abre transacción, la de quien
 * llama.
 */
final class RoutineEntriesOfOwner {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
    ){}

    /**
     * Sin la base: se llama antes de abrir la transacción.
     *
     * @param list<RoutineEntryRequestDTO> $dtos
     * @throws InvalidInputException si una entrada no cumple las reglas, el id de un ejercicio está mal escrito
     *         o la lista no tiene de 1 a 30 entradas
     */
    public static function from(array $dtos):RoutineEntries {
        return RoutineEntries::create(array_map(static function(RoutineEntryRequestDTO $dto):RoutineEntry {
            // Un id mal escrito es lo mismo que un ejercicio que no existe: un dato inválido (400).
            if (!ExerciseId::isWellFormed($dto->exerciseId())) throw new InvalidInputException(self::NOT_OWNED);
            return new RoutineEntry(
                ExerciseId::fromString($dto->exerciseId()),
                Sets::create($dto->sets()),
                RepRange::create($dto->repsMin(), $dto->repsMax()),
                $dto->weightKg() === null ? null : Weight::fromKg($dto->weightKg()),
            );
        }, $dtos));
    }

    /**
     * Los ejercicios de las entradas, por id. Uno ajeno y uno que no existe salen igual, como dato inválido
     * (400): decir "existe, pero no es tuyo" confirmaría que el id es válido.
     *
     * @return array<string, Exercise>
     * @throws InvalidInputException si alguno no es del dueño
     */
    public function exercisesOf(RoutineEntries $entries, OwnerId $ownerId):array {
        $ids = $entries->exerciseIds();
        $byId = [];
        foreach ($this->exerciseRepository->findByIdsAndOwner($ids, $ownerId) as $exercise) {
            $byId[$exercise->id()->value()] = $exercise;
        }
        // Se compara con los ids sin repetir: un ejercicio puede ir en varias entradas.
        if (count($byId) !== count($ids)) throw new InvalidInputException(self::NOT_OWNED);
        return $byId;
    }

    private const NOT_OWNED = "Algún ejercicio de la rutina no existe o no es del usuario";
}
