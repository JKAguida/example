<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\EventListener;

use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\EventListener\SendExistingAccountNotice;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Application\DTO\MailDTO;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Shared\Application\Port\MailerSpy;

/**
 * El correo que recibe el dueño de una cuenta cuando alguien intenta registrarse con su email. El registro
 * responde lo mismo exista o no la cuenta, así que este correo es la única señal de que ya existía, y solo
 * la ve quien lee ese buzón.
 *
 * No lleva token: avisa y enlaza a las páginas donde el dueño puede entrar, recuperar su contraseña o
 * pedir otra vez el correo de confirmación. Cada una de esas páginas pide lo suyo.
 */
#[CoversClass(SendExistingAccountNotice::class)]
#[UsesClass(RegistrationAttemptedWithExistingEmail::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(BadConfigurationException::class)]
#[UsesClass(MailDTO::class)]
#[UsesClass(UserId::class)]
#[UsesClass(Email::class)]
#[UsesClass(UserName::class)]
#[UsesClass(UUIDv7::class)]
final class SendExistingAccountNoticeTest extends TestCase
{
    private const ORIGIN = 'https://app.example.test';
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const EMAIL = 'beatriz@example.com';
    private const NAME = 'Beatriz';

    private MailerSpy $mailer;
    private string|false $originBefore;

    /** El listener arma los enlaces con ORIGIN_ONE: se fija aquí y se deja como estaba al terminar. */
    protected function setUp(): void
    {
        $this->mailer = new MailerSpy();
        $this->originBefore = getenv('ORIGIN_ONE');
        putenv('ORIGIN_ONE=' . self::ORIGIN);
    }

    protected function tearDown(): void
    {
        putenv($this->originBefore === false ? 'ORIGIN_ONE' : 'ORIGIN_ONE=' . $this->originBefore);
    }

    #[Test]
    public function it_sends_one_notice_to_the_email_of_the_existing_account(): void
    {
        $this->handle(self::attempt());

        self::assertCount(1, $this->mailer->sent());
        self::assertSame([self::EMAIL], $this->mailer->sent()[0]->recipients());
    }

    /** El nombre es el guardado en la cuenta: el evento ya lo trae, y el correo no tiene otro de donde sacarlo. */
    #[Test]
    public function the_notice_greets_the_owner_by_the_name_stored_in_the_account(): void
    {
        $this->handle(self::attempt());

        self::assertStringContainsString('Hola, ' . self::NAME, $this->notice()->messageBody());
    }

    /** Entrar, recuperar la contraseña y pedir otra vez el correo de confirmación. Ningún otro enlace. */
    #[Test]
    public function the_notice_links_to_login_recovery_and_resend_confirmation_and_nowhere_else(): void
    {
        $this->handle(self::attempt());

        self::assertSame(
            [
                self::ORIGIN . '/Auth/Login/login.html',
                self::ORIGIN . '/Auth/RecoverAccount/recover.html',
                self::ORIGIN . '/Auth/ResendConfirmAccountToken/resendConfirmAccountToken.html',
            ],
            self::linksOf($this->notice()->messageBody()),
        );
    }

    /**
     * Quien provoca este correo no tiene por qué ser el dueño de la cuenta. Con un token dentro, cualquiera
     * podría hacer que se generaran tokens para una cuenta ajena. Los tokens de la app son 64 caracteres
     * hexadecimales y viajan en el parámetro `confirmation`.
     */
    #[Test]
    public function the_notice_carries_no_token(): void
    {
        $this->handle(self::attempt());

        $notice = $this->notice();
        foreach ([$notice->subject(), $notice->messageBody(), $notice->altBody()] as $text) {
            self::assertStringNotContainsString('confirmation', $text);
            self::assertDoesNotMatchRegularExpression('/[0-9a-fA-F]{64}/', $text);
        }
        foreach (self::linksOf($notice->messageBody()) as $link) {
            self::assertStringNotContainsString('?', $link, 'ningún enlace lleva parámetros');
        }
    }

    /** El dispatcher solo le entrega su evento, pero el listener no depende de eso. */
    #[Test]
    public function it_ignores_any_other_event(): void
    {
        $this->handle(UserRegistered::create(
            UserId::fromString(self::USER_ID),
            Email::create(self::EMAIL),
            UserName::create(self::NAME),
        ));

        self::assertSame([], $this->mailer->sent());
    }

    /**
     * Igual que el correo de confirmación de un registro nuevo. Si este listener se callara el fallo, con
     * el correo caído un email nuevo daría error y uno ya registrado no, y eso los distinguiría.
     */
    #[Test]
    public function if_the_mail_cannot_be_sent_the_error_goes_out(): void
    {
        $this->mailer = new class extends MailerSpy {
            public function send(MailDTO $data): void
            {
                throw new RuntimeException('el servidor de correo no responde');
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('el servidor de correo no responde');

        $this->handle(self::attempt());
    }

    private function handle(RegistrationAttemptedWithExistingEmail|UserRegistered $event): void
    {
        (new SendExistingAccountNotice($this->mailer))->handle($event);
    }

    /** Alguien intentó registrarse con el email de la cuenta de Beatriz. */
    private static function attempt(): RegistrationAttemptedWithExistingEmail
    {
        return RegistrationAttemptedWithExistingEmail::create(
            UserId::fromString(self::USER_ID),
            Email::create(self::EMAIL),
            UserName::create(self::NAME),
        );
    }

    /** El único correo pedido. */
    private function notice(): MailDTO
    {
        self::assertCount(1, $this->mailer->sent());

        return $this->mailer->sent()[0];
    }

    /**
     * @return list<string> a dónde apunta cada enlace del correo, en orden alfabético
     */
    private static function linksOf(string $html): array
    {
        preg_match_all('/href="([^"]*)"/', $html, $matches);
        $links = $matches[1];
        sort($links);

        return $links;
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
            $this->handle(self::attempt());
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
        $this->handle(self::attempt());
        $mail = $this->mailer->sent()[0];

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

    /** @return list<string> */
    private static function linksIn(string $html): array
    {
        preg_match_all('/href="([^"]*)"/', $html, $matches);

        return $matches[1];
    }
}
