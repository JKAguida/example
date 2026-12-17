<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\SyncDaysWithTemplateRequestDTO;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\TransactionManagerInterface;

/**
 * Lleva una plantilla editada a los días que la usan sin retocar, de hoy en adelante. Lo llama el listener de
 * DayTemplateUpdated, después del commit de la edición, con su propia transacción: todos los días o ninguno.
 */
final class SyncDaysWithTemplate {
    public function __construct(
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    public function execute(SyncDaysWithTemplateRequestDTO $dto): void {
        // Vienen de un evento que armó el servidor, no de quien llama: un valor que no vale es un fallo nuestro.
        $ownerId = OwnerId::fromString($dto->ownerId());
        $templateId = DayTemplateId::fromString($dto->templateId());
        $today = PlanDate::fromString($dto->today());

        // Como al aplicar: primero la plantilla y después los días, por fecha. Con la plantilla bloqueada nadie la aplica a
        // otro día mientras tanto, y cada día se lee como está, no como estaba al bloquear la plantilla.
        $this->transactionManager->beginReadingLatest();
        try {
            $template = $this->templateRepository->findByIdAndOwnerForUpdate($templateId, $ownerId);
            // Se borró antes de llegar aquí: de los días ya se encarga el listener del borrado.
            if ($template !== null) {
                foreach ($this->dayRepository->datesUsingTemplateFrom($ownerId, $templateId, $today) as $date) {
                    $day = $this->dayRepository->findForUpdate($ownerId, $date);
                    $day->syncWithTemplate($template);
                    $this->dayRepository->save($day);
                }
            }
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
