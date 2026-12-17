<?php

namespace App\Planning\Domain\ValueObject;

/**
 * De dónde se copió una actividad de un día: la plantilla y la actividad dentro de ella. Van juntos en un objeto porque
 * uno sin el otro no significa nada; una actividad suelta no tiene origen (null).
 */
final class ActivityOrigin {
    public function __construct(
        private readonly DayTemplateId $templateId,
        private readonly TemplateActivityId $templateActivityId,
    ){}

    public function templateId() : DayTemplateId { return $this->templateId; }
    public function templateActivityId() : TemplateActivityId { return $this->templateActivityId; }
}
