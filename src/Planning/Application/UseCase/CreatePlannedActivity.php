<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\CreatePlannedActivityRequestDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/** Añade a un día una actividad suelta, que no viene de ninguna plantilla. */
final class CreatePlannedActivity {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si un dato no cumple las reglas o el día ya tiene 100 actividades
     */
    public function execute(CreatePlannedActivityRequestDTO $dto): PlannedDayResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $date = PlanDate::create($dto->date());
        $details = ActivityDetailsFromRequest::read($dto->activity());

        $this->transactionManager->begin();
        try {
            $day = $this->dayRepository->findForUpdate($ownerId, $date);
            $day->addActivity($details);
            $this->dayRepository->save($day);
            // Antes del commit: si esto fallara, no quedaría guardado un cambio que se responde como error.
            $response = PlannedDayResponseDTO::of($day, $this->templateRepository->findNamesByOwner($ownerId));
            $this->transactionManager->commit();
            return $response;
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
