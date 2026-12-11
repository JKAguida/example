<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\CreateExerciseRequestDTO;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;

final class CreateExercise {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /** @throws \App\Training\Domain\Exception\ExerciseNameAlreadyExistsException si el dueño ya usa ese nombre */
    public function execute(CreateExerciseRequestDTO $dto): ExerciseResponseDTO {
        // El dueño sale del access token (ya verificado); los datos, del cliente: se validan antes de abrir nada.
        $exercise = Exercise::create(
            ExerciseId::generate(),
            OwnerId::fromString($dto->ownerId()),
            ExerciseName::create($dto->name()),
            ExerciseNotes::fromOptional($dto->notes()),
            VideoUrl::fromOptional($dto->videoUrl()),
            $dto->unilateral(),
        );

        $this->transactionManager->begin();
        try {
            // El nombre repetido lo detecta el índice único al guardar: sin ventana entre mirar y escribir.
            $this->exerciseRepository->save($exercise);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return ExerciseResponseDTO::of($exercise);
    }
}
