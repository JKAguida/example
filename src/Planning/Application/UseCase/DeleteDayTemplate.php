<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\DeleteDayTemplateRequestDTO;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Application\Port\EventDispatcherInterface;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;

/** Borra una plantilla con sus actividades. Los días que la usan se limpian después, con el evento que se despacha tras el commit. */
final class DeleteDayTemplate {
    public function __construct(
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
    ){}

    /**
     * Si falla un listener, la excepción sale (500) con la plantilla ya borrada, y no se puede repetir.
     *
     * @throws InvalidInputException si la zona no se conoce
     * @throws DayTemplateNotFoundException si el id no es de una plantilla de quien la borra (ajena, inexistente o mal escrito)
     */
    public function execute(DeleteDayTemplateRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $today = PlanDate::at(new DateTimeImmutable(), UserTimeZone::create($dto->timeZone()));
        if (!DayTemplateId::isWellFormed($dto->templateId())) throw new DayTemplateNotFoundException();
        $templateId = DayTemplateId::fromString($dto->templateId());

        $this->transactionManager->begin();
        try {
            $template = $this->templateRepository->findByIdAndOwnerForUpdate($templateId, $ownerId) ?? throw new DayTemplateNotFoundException();
            $template->delete($today);
            $this->templateRepository->delete($template);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        // Fuera del try: ya está confirmado y no hay nada que deshacer.
        foreach ($template->pullDomainEvents() as $event) {
            $this->eventDispatcher->dispatch($event);
        }
    }
}
