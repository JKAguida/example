<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\EventListener;

use App\Auth\Domain\Events\ConfirmationTokenResent;
use App\Auth\Domain\Events\PasswordRecoveryRequested;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\EventListener\SendPasswordRecoveryEmail;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Application\DTO\MailDTO;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Shared\Application\Port\MailerSpy;

/**
 * El correo de recuperación de contraseña. El token viene en el evento. Es el más delicado de los tres
 * correos: quien tenga ese token puede cambiar la contraseña de la cuenta durante los 30 minutos que vive.
 *
 * El enlace lleva el token detrás de `#` y no de `?`: el navegador nunca manda al servidor lo que va tras
 * la almohadilla, así que el token no queda en el registro de accesos del servidor que sirve el front. La
 * página lo lee de `location.hash` y lo manda a la API en el cuerpo de un POST.
 */
#[CoversClass(SendPasswordRecoveryEmail::class)]
#[UsesClass(PasswordRecoveryRequested::class)]
#[UsesClass(ConfirmationTokenResent::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(BadConfigurationException::class)]
#[UsesClass(MailDTO::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(Email::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UUIDv7::class)]
final class SendPasswordRecoveryEmailTest extends TestCase
{
    private const FRONT = 'https://front.example.test';
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EMAIL = 'ana@example.com';

    private MailerSpy $mailer;

    /** El valor que tenía ORIGIN_ONE antes del test, para devolverlo al terminar. */
    private string|false $originBefore = false;

    protected function setUp(): void
    {
        $this->mailer = new MailerSpy();
        $this->originBefore = getenv('ORIGIN_ONE');
        putenv('ORIGIN_ONE=' . self::FRONT);
    }

    protected function tearDown(): void
    {
        putenv($this->originBefore === false ? 'ORIGIN_ONE' : 'ORIGIN_ONE=' . $this->originBefore);
    }

    #[Test]
    public function the_link_carries_the_token_after_the_hash_and_never_in_the_query_string(): void
    {
        $token = TokenValue::generate();

        $mail = $this->mailSentFor($this->recoveryRequested($token));

        self::assertContains(
            self::FRONT . '/Auth/ResetPassword/reset-password.html#confirmation=' . $token->value(),
            self::linksIn($mail->messageBody()),
        );
        self::assertStringNotContainsString('?confirmation=', $mail->messageBody());
        self::assertTokenOnlyTravelsAfterTheHash($token->value(), $mail);
    }

    #[Test]
    public function the_mail_goes_to_the_email_of_the_event(): void
    {
        $mail = $this->mailSentFor($this->recoveryRequested(TokenValue::generate()));

        self::assertSame([self::EMAIL], $mail->recipients());
    }

    #[Test]
    public function an_event_of_another_kind_is_ignored(): void
    {
        $this->listener()->handle(ConfirmationTokenResent::create(
            UserId::fromString(self::USER_ID),
            Email::fromString(self::EMAIL),
            UserName::fromString('Ana'),
            TokenValue::generate(),
        ));

        self::assertSame([], $this->mailer->sent());
    }

    private function listener(): SendPasswordRecoveryEmail
    {
        return new SendPasswordRecoveryEmail($this->mailer);
    }

    private function recoveryRequested(TokenValue $token): PasswordRecoveryRequested
    {
        return PasswordRecoveryRequested::create(
            UserId::fromString(self::USER_ID),
            Email::fromString(self::EMAIL),
            UserName::fromString('Ana'),
            $token,
        );
    }

    /** Entrega el evento al listener y devuelve el único correo que pidió mandar. */
    private function mailSentFor(PasswordRecoveryRequested $event): MailDTO
    {
        $this->listener()->handle($event);

        $sent = $this->mailer->sent();
        self::assertCount(1, $sent);

        return $sent[0];
    }

    /**
     * En ninguna parte del correo (cuerpo, texto alternativo, asunto) aparece el token si no es justo detrás
     * de `#confirmation=`. Escrito de cualquier otra forma podría acabar en una URL que sí llega al servidor.
     */
    private static function assertTokenOnlyTravelsAfterTheHash(string $token, MailDTO $mail): void
    {
        foreach ([$mail->messageBody(), $mail->altBody(), $mail->subject()] as $part) {
            self::assertSame(
                substr_count($part, '#confirmation=' . $token),
                substr_count($part, $token),
                'el token aparece fuera de un enlace con #confirmation=',
            );
        }
    }

    /** @return list<string> el destino de cada enlace del HTML, en orden */
    private static function linksIn(string $html): array
    {
        preg_match_all('/href="([^"]*)"/', $html, $matches);

        return $matches[1];
    }

    /**
     * Sin ORIGIN_ONE (o vacía) los enlaces saldrían sin el dominio (`/Auth/...`): es un error de configuración
     * (500 BAD_CONFIGURATION) y no se manda el correo. tearDown() deja la variable como estaba (2026-12-07).
     */
    #[Test]
    #[DataProvider('unconfiguredOrigins')]
    public function without_a_configured_origin_it_fails_as_bad_configuration_and_sends_nothing(string $unset): void
    {
        putenv($unset);

        try {
            $this->listener()->handle($this->recoveryRequested(TokenValue::generate()));
            self::fail('Se esperaba BadConfigurationException');
        } catch (BadConfigurationException $e) {
            self::assertStringContainsString('ORIGIN_ONE', $e->getMessage());
        }

        self::assertSame([], $this->mailer->sent(), 'no sale ningún correo con un enlace roto');
    }

    /** @return array<string, array{string}> */
    public static function unconfiguredOrigins(): array
    {
        return [
            'sin definir' => ['ORIGIN_ONE'],
            'vacía'       => ['ORIGIN_ONE='],
        ];
    }

    /**
     * Un cliente de correo que solo muestra el texto plano también tiene que poder seguir los enlaces: el
     * texto plano lleva los mismos que el HTML, en el mismo orden. Hasta el 2026-12-07 no llevaba ninguno.
     */
    #[Test]
    public function the_plain_text_carries_the_same_links_as_the_html(): void
    {
        $mail = $this->mailSentFor($this->recoveryRequested(TokenValue::generate()));

        self::assertNotSame([], self::linksIn($mail->messageBody()));
        self::assertSame(self::linksIn($mail->messageBody()), self::urlsIn($mail->altBody()));
    }

    /**
     * Las direcciones escritas en un texto plano, cada una hasta el primer espacio o salto de línea.
     *
     * @return list<string>
     */
    private static function urlsIn(string $text): array
    {
        preg_match_all('~https?://\S+~', $text, $matches);

        return $matches[0];
    }
}
