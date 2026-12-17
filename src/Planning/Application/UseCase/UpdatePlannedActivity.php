<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\UpdatePlannedActivityRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/** Cambia los datos de una actividad de un día. Si vino de una plantilla, la separa de ella en ese día. */
final class UpdatePlannedActivity {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si un dato no cumple las reglas
     * @throws PlannedActivityNotFoundException si no está en ese día de quien la pide (ajena, inexistente o con el id mal escrito)
     */
    public function execute(UpdatePlannedActivityRequestDTO $dto): PlannedDayResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos se validan antes de buscar nada: un 400 no depende de si el id existe.
        $date = PlanDate::create($dto->date());
        $details = ActivityDetailsFromRequest::read($dto->activity());
        if (!PlannedActivityId::isWellFormed($dto->activityId())) throw new PlannedActivityNotFoundException();
        $activityId = PlannedActivityId::fromString($dto->activityId());

        $this->transactionManager->begin();
        try {
            $day = $this->dayRepository->findForUpdate($ownerId, $date);
            $day->editActivity($activityId, $details);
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
