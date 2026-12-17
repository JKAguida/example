<?php

namespace App\Planning\Domain\Repository;
use App\Planning\Domain\Entity\PlannedDay;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;

/** Los días planificados. Un día se guarda y se lee entero, con sus plantillas aplicadas y sus actividades. */
interface PlannedDayRepositoryInterface {
    /**
     * El día, bloqueado hasta que termine la transacción de quien llama: otra petición que lo pida así espera, y lee lo
     * que esta haya guardado. Es para cambiarlo. Si no había nada planificado, devuelve un día vacío, también bloqueado:
     * así dos peticiones que estrenan el mismo día no se pisan.
     */
    public function findForUpdate(OwnerId $ownerId, PlanDate $date):PlannedDay;

    /**
     * Para leer, sin bloquear nada.
     *
     * @return list<PlannedDay> los días del dueño entre las dos fechas (incluidas) que tienen algo, por fecha
     */
    public function findBetween(OwnerId $ownerId, PlanDate $from, PlanDate $to):array;

    /**
     * Las fechas de los días que tienen aplicada la plantilla desde esa fecha (incluida), estén retocados o no: qué hacer
     * con cada uno lo decide el día. La plantilla puede no existir ya. Sin bloquear nada: quien va a cambiarlos pide
     * después cada día con findForUpdate().
     *
     * @return list<PlanDate> por fecha
     */
    public function datesUsingTemplateFrom(OwnerId $ownerId, DayTemplateId $templateId, PlanDate $from):array;

    /** Guarda el día como está: lo que ya no tiene se borra. Va dentro de la transacción de quien llama. */
    public function save(PlannedDay $day):void;
}
