<?php

namespace App\Auth\Infrastructure\Controllers;
use App\Auth\Application\UseCase\VerifyResetPasswordToken;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;


final class VerifyResetPasswordTokenController implements HandlerInterface{
    public function __construct(
        private readonly VerifyResetPasswordToken $tokenConfirm,
        private readonly Request $req
    ) {}

    public function execute():void {
        // El token se lee del cuerpo, nunca de la URL: el servidor web la escribe entera en su registro de accesos.
        $data = $this->req->body();
        PayloadValidator::validate($data,['confirmation']);

        $this->tokenConfirm->verifyToken($data['confirmation']);
        $response = new Response(
            "Token válido, puede continuar con el cambio de contraseña."
        );
        $response->send();
    }
}