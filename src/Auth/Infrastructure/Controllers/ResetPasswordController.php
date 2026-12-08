<?php

namespace App\Auth\Infrastructure\Controllers;
use App\Auth\Application\UseCase\ResetPassword;
use App\Shared\Infrastructure\Http\Response;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;


final class ResetPasswordController implements HandlerInterface{
    public function __construct(
        private readonly ResetPassword $resetPassword,
        private readonly Request $req
    ){}

    public function execute(): void {
        // El token se lee del cuerpo, nunca de la URL: el servidor web la escribe entera en su registro de accesos.
        $data = $this->req->body();
        PayloadValidator::validate($data,['confirmation','rawPassword']);

        $this->resetPassword->reset(
            $data['confirmation'],
            $data['rawPassword']
        );
        $response = new Response(
            msg: "Contraseña actualizada",
        );
        $response->send();
    }
}