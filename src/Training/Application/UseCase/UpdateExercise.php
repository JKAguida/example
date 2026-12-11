<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\DTO\UpdateExerciseRequestDTO;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;

final class UpdateExercise {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws ExerciseNotFoundException si el id no es de un ejercicio de quien lo pide (ajeno, inexistente o mal escrito)
     * @throws \App\Training\Domain\Exception\ExerciseNameAlreadyExistsException si otro ejercicio suyo ya usa ese nombre
     */
    public function execute(UpdateExerciseRequestDTO $dto): ExerciseResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos se validan antes de buscar nada: un 400 no depende de si el id existe.
        $name = ExerciseName::create($dto->name());
        $notes = ExerciseNotes::fromOptional($dto->notes());
        $videoUrl = VideoUrl::fromOptional($dto->videoUrl());
        // El id lo manda el cliente: uno mal escrito es un ejercicio que no existe (404), no un dato corrupto.
        if (!ExerciseId::isWellFormed($dto->exerciseId())) throw new ExerciseNotFoundException();
        $exerciseId = ExerciseId::fromString($dto->exerciseId());

        $this->transactionManager->begin();
        try {
            // Se busca "el ejercicio X de este dueño": uno ajeno no se llega a cargar.
            $exercise = $this->exerciseRepository->findByIdAndOwner($exerciseId, $ownerId) ?? throw new ExerciseNotFoundException();
            $exercise->update($name, $notes, $videoUrl, $dto->unilateral());
            $this->exerciseRepository->save($exercise);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return ExerciseResponseDTO::of($exercise);
    }
}
