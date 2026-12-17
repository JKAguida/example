<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\OwnerId;

/** Todas las plantillas de quien pregunta, con sus actividades. Solo lee: sin transacción. */
final class ListDayTemplates {
    public function __construct(
        private readonly DayTemplateRepositoryInterface $templateRepository,
    ){}

    /** @return list<DayTemplateResponseDTO> por nombre */
    public function execute(string $ownerId): array {
        return array_map(DayTemplateResponseDTO::of(...), $this->templateRepository->findAllByOwner(OwnerId::fromString($ownerId)));
    }
}
