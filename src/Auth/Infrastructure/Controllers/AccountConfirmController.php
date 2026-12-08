<?php

namespace App\Auth\Infrastructure\Controllers;
use App\Auth\Application\UseCase\AccountConfirm;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;

final class AccountConfirmController implements HandlerInterface{
    public function __construct(
        private readonly AccountConfirm $accountConfirm,
        private readonly Request $req
    ) {}

    public function execute():void {
        // El token se lee del cuerpo, nunca de la URL: el servidor web la escribe entera en su registro de accesos.
        $data = $this->req->body();
        PayloadValidator::validate($data,['confirmation']);

        $this->accountConfirm->confirmAccount($data['confirmation']);
        $response = new Response(
            "Cuenta confirmada, ya puede iniciar sesión"
        );
        $response->send();
    }
}