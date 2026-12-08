<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Borra un ejercicio de quien lo pide, si ninguna de sus rutinas lo usa. La comprobación y el borrado van en la
 * misma transacción; si aun así una rutina lo añade entre medias, la clave foránea lo impide y el repositorio
 * lanza la misma excepción, sin nombres.
 */
final class DeleteExercise {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws ExerciseNotFoundException si el id no es de un ejercicio de quien lo pide (ajeno, inexistente o mal escrito)
     * @throws ExerciseInUseException si alguna de sus rutinas lo usa, con los nombres de esas rutinas
     */
    public function execute(DeleteExerciseRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        if (!ExerciseId::isWellFormed($dto->exerciseId())) throw new ExerciseNotFoundException();
        $exerciseId = ExerciseId::fromString($dto->exerciseId());

        $this->transactionManager->begin();
        try {
            $exercise = $this->exerciseRepository->findByIdAndOwner($exerciseId, $ownerId) ?? throw new ExerciseNotFoundException();
            $routineNames = $this->routineRepository->routineNamesUsing($exerciseId, $ownerId);
            if ($routineNames !== []) throw new ExerciseInUseException($routineNames);
            $this->exerciseRepository->delete($exercise);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
