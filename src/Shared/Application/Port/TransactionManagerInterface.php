<?php

namespace App\Shared\Application\Port;

interface TransactionManagerInterface {
    public function begin():void;

    /**
     * Como begin(), pero cada lectura ve lo último que otros hayan confirmado, en vez de la foto que hace la primera. Es
     * para quien bloquea una cosa y después lee otra: con la foto, la segunda podría llegar atrasada, y al guardarla se
     * perdería el cambio de otra petición. Vale solo para esta transacción.
     */
    public function beginReadingLatest():void;
    public function commit():void;
    public function rollback():void;
}