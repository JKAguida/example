<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\CreateDayTemplateRequestDTO;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Shared\Application\Port\TransactionManagerInterface;

/** Sin eventos: una plantilla nueva no está en ningún día. */
final class CreateDayTemplate {
    public function __construct(
        private readonly DayTemplateRepositoryInterface $templateRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws \App\Shared\Domain\Exception\InvalidInputException si un dato no cumple las reglas
     * @throws \App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException si ya tiene una plantilla con ese nombre
     */
    public function execute(CreateDayTemplateRequestDTO $dto): DayTemplateResponseDTO {
        $template = DayTemplate::create(
            DayTemplateId::generate(),
            OwnerId::fromString($dto->ownerId()),
            DayTemplateName::create($dto->name()),
            array_map(ActivityDetailsFromRequest::read(...), $dto->activities()),
        );

        $this->transactionManager->begin();
        try {
            $this->templateRepository->save($template);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return DayTemplateResponseDTO::of($template);
    }
}
