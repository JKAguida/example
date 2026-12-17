<?php

namespace App\Planning\Domain\ValueObject;

/**
 * Una plantilla aplicada a un día. "Retocada" quiere decir que ese día se cambió a mano alguna de sus actividades:
 * desde entonces, lo que se edite en la plantilla ya no llega a ese día, hasta que se vuelva a aplicar.
 */
final class AppliedTemplate {
    public function __construct(
        private readonly DayTemplateId $templateId,
        private readonly bool $customized,
    ){}

    public function templateId() : DayTemplateId { return $this->templateId; }
    public function isCustomized() : bool { return $this->customized; }
}
