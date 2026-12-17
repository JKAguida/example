<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Application\DTO\UpdateDayTemplateRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Shared\Application\Port\EventDispatcherInterface;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;

/**
 * Sustituye el nombre y la lista entera de una plantilla: el cliente la manda completa. Los días que la usan se
 * actualizan después, con el evento que se despacha tras el commit.
 */
final class UpdateDayTemplate {
    public function __construct(
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
    ){}

    /**
     * Si falla un listener, la excepción sale (500) con la plantilla ya guardada. Guardarla otra vez lo repite.
     *
     * @throws InvalidInputException si un dato no cumple las reglas, la zona no se conoce o una actividad no es de la plantilla
     * @throws DayTemplateNotFoundException si el id no es de una plantilla de quien la edita (ajena, inexistente o mal escrito)
     * @throws \App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException si otra plantilla suya ya usa ese nombre
     */
    public function execute(UpdateDayTemplateRequestDTO $dto): DayTemplateResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos se validan antes de buscar nada: un 400 no depende de si el id existe.
        $name = DayTemplateName::create($dto->name());
        $drafts = array_map(self::draft(...), $dto->activities());
        $today = PlanDate::at(new DateTimeImmutable(), UserTimeZone::create($dto->timeZone()));
        if (!DayTemplateId::isWellFormed($dto->templateId())) throw new DayTemplateNotFoundException();
        $templateId = DayTemplateId::fromString($dto->templateId());

        $this->transactionManager->begin();
        try {
            $template = $this->templateRepository->findByIdAndOwnerForUpdate($templateId, $ownerId) ?? throw new DayTemplateNotFoundException();
            $template->update($name, $drafts, $today);
            $this->templateRepository->save($template);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        // Fuera del try: la plantilla ya está confirmada y no hay nada que deshacer.
        foreach ($template->pullDomainEvents() as $event) {
            $this->eventDispatcher->dispatch($event);
        }

        return DayTemplateResponseDTO::of($template);
    }

    private static function draft(TemplateActivityRequestDTO $dto):TemplateActivityDraft {
        $id = $dto->id();
        // Un id mal escrito es lo mismo que uno que no es de la plantilla: un dato inválido (400).
        if ($id !== null && !TemplateActivityId::isWellFormed($id)) {
            throw new InvalidInputException("El id de una de las actividades está mal escrito");
        }
        return new TemplateActivityDraft(
            $id === null ? null : TemplateActivityId::fromString($id),
            ActivityDetailsFromRequest::read($dto->activity()),
        );
    }
}
