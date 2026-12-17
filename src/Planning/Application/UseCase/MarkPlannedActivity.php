<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\MarkPlannedActivityRequestDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/** Marca una actividad de un día como hecha, o la desmarca. No la separa de su plantilla. */
final class MarkPlannedActivity {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si la fecha no vale
     * @throws PlannedActivityNotFoundException si no está en ese día de quien la pide (ajena, inexistente o con el id mal escrito)
     */
    public function execute(MarkPlannedActivityRequestDTO $dto): PlannedDayResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $date = PlanDate::create($dto->date());
        if (!PlannedActivityId::isWellFormed($dto->activityId())) throw new PlannedActivityNotFoundException();
        $activityId = PlannedActivityId::fromString($dto->activityId());

        $this->transactionManager->begin();
        try {
            $day = $this->dayRepository->findForUpdate($ownerId, $date);
            $day->markActivity($activityId, $dto->done());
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
