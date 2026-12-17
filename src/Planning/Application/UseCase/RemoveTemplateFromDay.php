<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\RemoveTemplateFromDayRequestDTO;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Quita una plantilla de un día: sus actividades pendientes se borran y las hechas se quedan como sueltas. Si no estaba
 * aplicada, el día ya está como se pide.
 */
final class RemoveTemplateFromDay {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si la fecha no vale
     * @throws DayTemplateNotFoundException si el id no es de una plantilla suya (ajena, inexistente o mal escrito)
     */
    public function execute(RemoveTemplateFromDayRequestDTO $dto): PlannedDayResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $date = PlanDate::create($dto->date());
        if (!DayTemplateId::isWellFormed($dto->templateId())) throw new DayTemplateNotFoundException();
        $templateId = DayTemplateId::fromString($dto->templateId());

        $this->transactionManager->begin();
        try {
            // Solo cambia el día, así que solo se bloquea el día. De la plantilla basta saber que es suya.
            $day = $this->dayRepository->findForUpdate($ownerId, $date);
            $names = $this->templateRepository->findNamesByOwner($ownerId);
            if (!isset($names[$templateId->value()])) throw new DayTemplateNotFoundException();
            $day->removeTemplate($templateId);
            $this->dayRepository->save($day);
            $response = PlannedDayResponseDTO::of($day, $names);
            $this->transactionManager->commit();
            return $response;
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
