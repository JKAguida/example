<?php

namespace App\Training\Application\UseCase;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\GetTrainingStatsRequestDTO;
use App\Training\Application\DTO\TrainingStatsResponseDTO;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\TrainingStats;
use App\Training\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Las estadísticas y la racha de quien pregunta, con todo su historial. Se calculan en cada petición (no se guardan) y
 * las semanas se cuentan en la zona horaria que manda el navegador. Solo lee: sin transacción.
 */
final class GetTrainingStats {
    public function __construct(
        private readonly WorkoutRepositoryInterface $workoutRepository,
    ){}

    /** @throws InvalidInputException si la zona horaria no es una que conozca el servidor */
    public function execute(GetTrainingStatsRequestDTO $dto): TrainingStatsResponseDTO {
        // La zona primero: con una que no vale no hace falta cargar nada.
        $zone = UserTimeZone::create($dto->timeZone());
        $workouts = $this->workoutRepository->allByOwner(OwnerId::fromString($dto->ownerId()));
        $stats = TrainingStats::of($workouts, $zone, new DateTimeImmutable('now', new DateTimeZone('UTC')));

        return TrainingStatsResponseDTO::of($zone, $stats);
    }
}
