<?php

namespace App\Planning\Application\UseCase;
use App\Planning\Application\DTO\GetPlannedWeekRequestDTO;
use App\Planning\Application\DTO\PlannedActivityResponseDTO;
use App\Planning\Application\DTO\PlannedDayResponseDTO;
use App\Planning\Application\DTO\PlannedWeekResponseDTO;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlannedActivity;
use App\Planning\Domain\ValueObject\PlanWeek;
use App\Shared\Domain\Exception\InvalidInputException;

/** La semana que contiene una fecha, con lo que sigue del sábado anterior. */
final class GetPlannedWeek {
    public function __construct(
        private readonly PlannedDayRepositoryInterface $dayRepository,
        private readonly DayTemplateRepositoryInterface $templateRepository,
    ){}

    /** @throws InvalidInputException si la fecha no existe o está fuera de lo que se puede planificar */
    public function execute(GetPlannedWeekRequestDTO $dto): PlannedWeekResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $week = PlanWeek::containing(PlanDate::create($dto->date()));
        $saturdayBefore = $week->saturdayBefore();

        $planned = [];
        foreach ($this->dayRepository->findBetween($ownerId, $saturdayBefore ?? $week->start(), $week->end()) as $day) {
            $planned[$day->date()->value()] = $day;
        }
        $names = $this->templateRepository->findNamesByOwner($ownerId);

        $yesterday = $saturdayBefore === null ? null : $planned[$saturdayBefore->value()] ?? null;
        $carriedOver = array_filter(
            $yesterday?->activities() ?? [],
            static fn(PlannedActivity $a) => $a->details()->timeSlot()?->continuesNextDay() === true,
        );
        return new PlannedWeekResponseDTO(
            $week->start()->value(),
            array_map(static fn(PlannedActivity $a) => PlannedActivityResponseDTO::of($a, $names), array_values($carriedOver)),
            array_map(static fn(PlanDate $date) => PlannedDayResponseDTO::of(
                $planned[$date->value()] ?? PlannedDay::create($ownerId, $date),
                $names,
            ), $week->dates()),
        );
    }
}
