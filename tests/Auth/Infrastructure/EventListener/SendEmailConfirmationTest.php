<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\EventListener;

use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\PasswordRecoveryRequested;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\EventListener\SendEmailConfirmation;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Application\DTO\MailDTO;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Shared\Application\Port\MailerSpy;

/**
 * El correo de confirmación que sale al registrarse. El evento no trae el token: el listener lo busca en el
 * repositorio (el de confirmación de ese usuario).
 *
 * El enlace lleva el token detrás de `#` y no de `?`: el navegador nunca manda al servidor lo que va tras
 * la almohadilla, así que el token no queda en el registro de accesos del servidor que sirve el front. La
 * página lo lee de `location.hash` y lo manda a la API en el cuerpo de un POST.
 */
#[CoversClass(SendEmailConfirmation::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(PasswordRecoveryRequested::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(BadConfigurationException::class)]
#[UsesClass(MailDTO::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(Email::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class SendEmailConfirmationTest extends TestCase
{
    private const FRONT = 'https://front.example.test';
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER_USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const EMAIL = 'ana@example.com';

    private InMemoryVerificationTokenRepository $tokens;
    private MailerSpy $mailer;

    /** El valor que tenía ORIGIN_ONE antes del test, para devolverlo al terminar. */
    private string|false $originBefore = false;

    protected function setUp(): void
    {
        $this->tokens = new InMemoryVerificationTokenRepository();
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
        $token = $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $mail = $this->mailSentFor($this->userRegistered());

        self::assertContains(
            self::FRONT . '/Auth/ConfirmAccount/confirm-account.html#confirmation=' . $token,
            self::linksIn($mail->messageBody()),
        );
        self::assertStringNotContainsString('?confirmation=', $mail->messageBody());
        self::assertTokenOnlyTravelsAfterTheHash($token, $mail);
    }

    #[Test]
    public function the_mail_goes_to_the_email_of_the_event(): void
    {
        $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $mail = $this->mailSentFor($this->userRegistered());

        self::assertSame([self::EMAIL], $mail->recipients());
    }

    /** Ni el token de recuperación del mismo usuario ni el de confirmación de otra persona. */
    #[Test]
    public function the_link_carries_the_confirmation_token_of_that_user(): void
    {
        $recovery = $this->storeToken(TokenType::PasswordRecovery, self::USER_ID);
        $ofSomeoneElse = $this->storeToken(TokenType::EmailConfirmation, self::OTHER_USER_ID);
        $token = $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $mail = $this->mailSentFor($this->userRegistered());

        self::assertStringContainsString('#confirmation=' . $token . '"', $mail->messageBody());
        self::assertStringNotContainsString($recovery, $mail->messageBody());
        self::assertStringNotContainsString($ofSomeoneElse, $mail->messageBody());
    }

    /** Sin token no hay enlace que mandar: no sale un correo con un enlace roto. */
    #[Test]
    public function without_a_stored_confirmation_token_no_mail_is_sent(): void
    {
        $this->storeToken(TokenType::PasswordRecovery, self::USER_ID);

        $this->listener()->handle($this->userRegistered());

        self::assertSame([], $this->mailer->sent());
    }

    #[Test]
    public function an_event_of_another_kind_is_ignored(): void
    {
        $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $this->listener()->handle(PasswordRecoveryRequested::create(
            UserId::fromString(self::USER_ID),
            Email::fromString(self::EMAIL),
            UserName::fromString('Ana'),
            TokenValue::generate(),
        ));

        self::assertSame([], $this->mailer->sent());
    }

    private function listener(): SendEmailConfirmation
    {
        return new SendEmailConfirmation($this->mailer, $this->tokens);
    }

    private function userRegistered(): UserRegistered
    {
        return UserRegistered::create(
            UserId::fromString(self::USER_ID),
            Email::fromString(self::EMAIL),
            UserName::fromString('Ana'),
        );
    }

    /** Entrega el evento al listener y devuelve el único correo que pidió mandar. */
    private function mailSentFor(UserRegistered $event): MailDTO
    {
        $this->listener()->handle($event);

        $sent = $this->mailer->sent();
        self::assertCount(1, $sent);

        return $sent[0];
    }

    /** Guarda un token sin caducar y devuelve su valor. */
    private function storeToken(TokenType $type, string $userId): string
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString($userId),
        );
        $this->tokens->save($token);

        return $token->tokenValue()->value();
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
        $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);
        putenv($unset);

        try {
            $this->listener()->handle($this->userRegistered());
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
        $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);
        $mail = $this->mailSentFor($this->userRegistered());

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
