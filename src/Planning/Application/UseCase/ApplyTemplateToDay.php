<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\ApplyTemplateToDayRequestDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Copia en un día las actividades de una plantilla. Si ya estaba aplicada, es "volver a aplicar": el día queda como la
 * plantilla es ahora, sin tocar lo hecho.
 */
final class ApplyTemplateToDay {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si la fecha no vale o el día pasaría de 100 actividades
     * @throws DayTemplateNotFoundException si el id no es de una plantilla suya (ajena, inexistente o mal escrito)
     */
    public function execute(ApplyTemplateToDayRequestDTO $dto): PlannedDayResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $date = PlanDate::create($dto->date());
        if (!DayTemplateId::isWellFormed($dto->templateId())) throw new DayTemplateNotFoundException();
        $templateId = DayTemplateId::fromString($dto->templateId());

        // Primero la plantilla y después el día, siempre en ese orden. Entre los dos bloqueos, otra petición puede cambiar el
        // día (marcar algo como hecho): hay que leer lo último, no la foto que dejó la lectura de la plantilla.
        $this->transactionManager->beginReadingLatest();
        try {
            $template = $this->templateRepository->findByIdAndOwnerForUpdate($templateId, $ownerId) ?? throw new DayTemplateNotFoundException();
            $day = $this->dayRepository->findForUpdate($ownerId, $date);
            $day->applyTemplate($template);
            $this->dayRepository->save($day);
            $response = PlannedDayResponseDTO::of($day, $this->templateRepository->findNamesByOwner($ownerId));
            $this->transactionManager->commit();
            return $response;
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
