<?php

namespace App\Planning\Application\Service;
use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Exception\InvalidInputException;

/** Lo que comparten los casos de uso que reciben una actividad: pasar lo que manda el cliente a ActivityDetails. */
final class ActivityDetailsFromRequest {
    private function __construct(){}

    /** @throws InvalidInputException si un dato no cumple las reglas */
    public static function read(ActivityRequestDTO $dto):ActivityDetails {
        return new ActivityDetails(
            ActivityTitle::create($dto->title()),
            ActivityNotes::fromOptional($dto->notes()),
            TimeSlot::fromOptional($dto->start(), $dto->end()),
            ActivityColor::fromRequest($dto->color()),
        );
    }
}
