<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\ClearDeletedTemplateFromDaysRequestDTO;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\TransactionManagerInterface;

/**
 * Quita una plantilla borrada de los días que la usaban sin retocar, de hoy en adelante: sus actividades pendientes se
 * van y las hechas se quedan como sueltas. Lo llama el listener de DayTemplateDeleted, con su propia transacción.
 */
final class ClearDeletedTemplateFromDays {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    public function execute(ClearDeletedTemplateFromDaysRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $templateId = DayTemplateId::fromString($dto->templateId());
        $today = PlanDate::fromString($dto->today());

        // No queda plantilla que bloquear, ni nadie que pueda aplicarla: aplicar la busca y ya no la encuentra. Los días,
        // por fecha y leyendo cada uno como está.
        $this->transactionManager->beginReadingLatest();
        try {
            foreach ($this->dayRepository->datesUsingTemplateFrom($ownerId, $templateId, $today) as $date) {
                $day = $this->dayRepository->findForUpdate($ownerId, $date);
                $day->clearDeletedTemplate($templateId);
                $this->dayRepository->save($day);
            }
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
