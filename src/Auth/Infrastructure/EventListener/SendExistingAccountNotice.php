<?php

namespace App\Auth\Infrastructure\EventListener;

use App\Shared\Application\Port\EventListenerInterface;
use App\Shared\Application\Port\MailerInterface;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Shared\Application\DTO\MailDTO;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;

/**
 * Avisa al dueño de una cuenta de que alguien intentó registrarse con su email.
 * Sin token: quien provoca el correo puede no ser el dueño. Solo enlaza a las páginas de siempre
 * (entrar, recuperar la contraseña, pedir otra vez el correo de confirmación).
 */
final class SendExistingAccountNotice implements EventListenerInterface {
    public function __construct(
        private readonly MailerInterface $mailer
    ) {}

    public function handle(DomainEventInterface $event): void {
        if(!$event instanceof RegistrationAttemptedWithExistingEmail) return;
        // Sin ella los enlaces saldrían sin el dominio: es un error de configuración (500 BAD_CONFIGURATION).
        $host = EnvironmentLoader::envOrFail('ORIGIN_ONE');
        // Lo que se escribe dentro de HTML se escapa aquí, sin depender de que UserName solo admita letras.
        $name = htmlspecialchars($event->userName()->value(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body =<<<HTML
            <!DOCTYPE html>
            <html lang="es">

            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Intento de registro con tu email</title>
            </head>

            <body
                style="font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; background-color: #13011d; width: 100%;">
                <table cellpadding="0" cellspacing="0" border="0" width="100%" bgcolor="#13011d" style="table-layout: fixed;">
                    <tr>
                        <td align="center" style="padding: 20px 10px;">

                            <table cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width: 600px; margin: 0 auto;">
                                <tr>
                                    <td align="left" style="padding: 10px 24px;">
                                        <h1
                                            style="font-size: 32px; color: #ffffff; font-weight: 400; margin: 0; font-family: 'Segoe UI', sans-serif;">
                                            JK<strong style="font-weight: 900;">App</strong>
                                        </h1>
                                    </td>
                                </tr>

                                <tr>
                                    <td height="10"></td>
                                </tr>

                                <tr>
                                    <td align="center" bgcolor="#0d0613" style="padding: 40px 30px; border-radius: 8px;">

                                        <h2
                                            style="font-size: 24px; color: #ffffff; margin: 0 0 20px 0; text-align: center; font-family: 'Segoe UI', sans-serif;">
                                            Ya tienes una cuenta
                                        </h2>

                                        <p
                                            style="font-size: 16px; color: #ffffff; margin: 0 0 10px 0; text-align: center; line-height: 1.5;">
                                            Hola, {$name}.
                                        </p>

                                        <p
                                            style="font-size: 16px; color: #ffffff; margin: 0 0 10px 0; text-align: center; line-height: 1.5; padding: 0 10%;">
                                            Alguien intentó registrarse en <strong>JKApp</strong> con este email, que ya tiene
                                            una cuenta. No se creó ninguna cuenta nueva y la tuya sigue igual.
                                        </p>

                                        <p
                                            style="font-size: 16px; color: #ffffff; margin: 0 0 30px 0; text-align: center; line-height: 1.5; padding: 0 10%;">
                                            Si fuiste tú, no hace falta que te registres otra vez: inicia sesión con tu cuenta.
                                        </p>

                                        <table cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" bgcolor="#0d166b" style="border-radius: 8px;">
                                                    <a href="{$host}/Auth/Login/login.html"
                                                        target="_blank"
                                                        style="font-size: 16px; font-weight: bold; color: #ffffff; text-decoration: none; padding: 15px 30px; display: inline-block; font-family: 'Segoe UI', sans-serif;">
                                                        Iniciar sesión
                                                    </a>
                                                </td>
                                            </tr>
                                        </table>

                                        <p
                                            style="font-size: 16px; color: #ffffff; margin: 30px 0 10px 0; text-align: center; line-height: 1.5; padding: 0 10%;">
                                            ¿No recuerdas tu contraseña?
                                            <a href="{$host}/Auth/RecoverAccount/recover.html" target="_blank"
                                                style="color: #ffffff; font-weight: bold;">Recupérala aquí</a>.
                                        </p>

                                        <p
                                            style="font-size: 16px; color: #ffffff; margin: 0 0 0 0; text-align: center; line-height: 1.5; padding: 0 10%;">
                                            ¿Todavía no confirmaste tu cuenta?
                                            <a href="{$host}/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html" target="_blank"
                                                style="color: #ffffff; font-weight: bold;">Pide otra vez el correo de confirmación</a>.
                                        </p>

                                        <p
                                            style="font-size: 14px; color: #ffffff; margin: 30px 0 0 0; text-align: center; line-height: 1.5; padding: 0 10%;">
                                            Si no fuiste tú, no tienes que hacer nada: puedes ignorar este mensaje.
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </body>

            </html>
        HTML;
        $mailData = new MailDTO(
            [$event->email()->value()],
            "Intento de registro con tu email",
            $body,
            // El texto plano lleva los mismos enlaces: hay clientes de correo que solo muestran este. No es
            // HTML, así que el nombre va sin escapar.
            "Hola, {$event->userName()->value()}.\n\n"
            ."Alguien intentó registrarse en JKApp con este email, que ya tiene una cuenta. No se creó ninguna cuenta nueva y la tuya sigue igual.\n\n"
            ."Si fuiste tú, no hace falta que te registres otra vez: inicia sesión con tu cuenta:\n"
            ."{$host}/Auth/Login/login.html\n\n"
            ."¿No recuerdas tu contraseña? Recupérala aquí:\n"
            ."{$host}/Auth/RecoverAccount/recover.html\n\n"
            ."¿Todavía no confirmaste tu cuenta? Pide otra vez el correo de confirmación:\n"
            ."{$host}/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html\n\n"
            ."Si no fuiste tú, no tienes que hacer nada: puedes ignorar este mensaje"
        );
        $this->mailer->send($mailData);
    }
}