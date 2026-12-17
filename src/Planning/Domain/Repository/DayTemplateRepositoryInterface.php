<?php

namespace App\Planning\Domain\Repository;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;

/**
 * Las plantillas de día. Toda lectura es "de este dueño": una ajena y una que no existe son lo mismo. La plantilla se
 * guarda y se lee entera, con sus actividades.
 */
interface DayTemplateRepositoryInterface {
    /**
     * La plantilla, bloqueada hasta que termine la transacción de quien llama: otra petición que la pida así espera.
     * Es para cambiarla, borrarla o copiarla en un día. Sin el bloqueo, editarla mientras otra petición la borra la
     * volvería a crear, y aplicarla mientras se edita copiaría una versión vieja.
     */
    public function findByIdAndOwnerForUpdate(DayTemplateId $id, OwnerId $ownerId):?DayTemplate;

    /** @return list<DayTemplate> todas las del dueño, por nombre (sin distinguir mayúsculas) */
    public function findAllByOwner(OwnerId $ownerId):array;

    /**
     * Solo los nombres, sin leer las actividades: es lo que enseña un día de las plantillas que tiene aplicadas.
     *
     * @return array<string,DayTemplateName> los de todas las plantillas del dueño, por el id de cada una
     */
    public function findNamesByOwner(OwnerId $ownerId):array;

    /**
     * Crea la plantilla o, si su id ya está guardado, cambia su nombre y sustituye sus actividades (sin cambiar su
     * dueño). Va dentro de la transacción de quien llama.
     *
     * @throws DayTemplateNameAlreadyExistsException si el dueño ya tiene otra con ese nombre, sin distinguir mayúsculas
     */
    public function save(DayTemplate $template):void;

    /** Borra la plantilla con sus actividades. Los días donde está aplicada no se tocan. */
    public function delete(DayTemplate $template):void;
}
