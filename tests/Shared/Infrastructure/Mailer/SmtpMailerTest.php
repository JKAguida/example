<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Mailer;

use App\Shared\Application\DTO\MailDTO;
use App\Shared\Infrastructure\Mailer\SmtpMailer;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El mensaje que arma SmtpMailer, sin red: preSend() lo deja listo y getSentMIMEMessage() da lo que saldría
 * por SMTP. El envío de verdad (la negociación STARTTLS con el servidor) solo se prueba mandando un correo.
 *
 * Lo que se mira es lo que leería un cliente de correo: cada parte decodificada con el juego de caracteres
 * que el propio mensaje declara. Los textos de la app van en UTF-8 y PHPMailer declara `iso-8859-1` si no se
 * le dice otra cosa: el asunto salía como "RecuperaciÃ³n de contraseÃ±a" (corregido el 2026-12-07).
 */
#[CoversClass(SmtpMailer::class)]
#[UsesClass(MailDTO::class)]
final class SmtpMailerTest extends TestCase
{
    private const SUBJECT = '¿Olvidaste tu contraseña? Recuperación';
    private const HTML = '<p>Hola Ñandú, recibirás un enlace para cambiar tu contraseña.</p>';
    private const TEXT = 'Hola Ñandú, recibirás un enlace para cambiar tu contraseña.';

    #[Test]
    public function the_subject_reads_as_it_was_written_with_its_accents(): void
    {
        $mime = self::mimeOf(self::message());

        self::assertSame(self::SUBJECT . ' - JKApp', self::subjectAsRead($mime));
    }

    #[Test]
    public function both_bodies_read_as_they_were_written_with_their_accents(): void
    {
        $parts = self::partsAsRead(self::mimeOf(self::message()));

        self::assertSame(self::TEXT . ' - JKApp', trim($parts['text/plain']));
        self::assertSame(self::HTML, trim($parts['text/html']));
    }

    #[Test]
    public function every_part_declares_utf8(): void
    {
        preg_match_all('/charset=([\w-]+)/i', self::mimeOf(self::message()), $charsets);

        self::assertNotEmpty($charsets[1]);
        self::assertSame(['utf-8'], array_values(array_unique(array_map('strtolower', $charsets[1]))));
    }

    /** La configuración del envío: el servidor y la cuenta que se le pasan, siempre con STARTTLS. */
    #[Test]
    public function it_sends_through_the_given_server_with_starttls_and_authentication(): void
    {
        $mail = self::message();

        self::assertSame('smtp', $mail->Mailer);
        self::assertSame('smtp.example.com', $mail->Host);
        self::assertSame(587, $mail->Port);
        self::assertSame(PHPMailer::ENCRYPTION_STARTTLS, $mail->SMTPSecure);
        self::assertTrue($mail->SMTPAuth);
        self::assertSame('app@example.com', $mail->Username);
        self::assertSame('una clave', $mail->Password);
    }

    /** Sale a nombre de la app, desde la cuenta con la que se entra al servidor. */
    #[Test]
    public function it_comes_from_the_account_of_the_server_in_the_name_of_the_app(): void
    {
        $mail = self::message();

        self::assertSame('app@example.com', $mail->From);
        self::assertSame('JKApp', $mail->FromName);
    }

    /** send() añade los destinatarios de uno en uno: el mensaje armado no lleva ninguno. */
    #[Test]
    public function the_message_carries_no_recipient_yet(): void
    {
        self::assertSame([], self::message()->getToAddresses());
    }

    private static function message(): PHPMailer
    {
        $mailer = new SmtpMailer('smtp.example.com', 'app@example.com', 'una clave', 587);

        return $mailer->message(new MailDTO(['ana@example.com'], self::SUBJECT, self::HTML, self::TEXT));
    }

    /** Lo que saldría por SMTP, sin conectarse: preSend() no abre ninguna conexión. */
    private static function mimeOf(PHPMailer $mail): string
    {
        $mail->addAddress('ana@example.com');
        $mail->preSend();

        return $mail->getSentMIMEMessage();
    }

    /**
     * El asunto como lo muestra un cliente: mb_decode_mimeheader() pasa cada trozo a UTF-8 desde el juego de
     * caracteres que declara. No se usa iconv_mime_decode(): rechaza como mal formado un asunto válido con
     * "?" escrito como =3F.
     */
    private static function subjectAsRead(string $mime): string
    {
        if (preg_match('/^Subject: (.*(?:\r?\n[ \t].*)*)/m', $mime, $subject) !== 1) {
            self::fail('El mensaje no tiene asunto');
        }

        return mb_decode_mimeheader($subject[1]);
    }

    /**
     * Cada parte de texto, decodificada como lo haría un cliente: según su Content-Transfer-Encoding y
     * pasada a UTF-8 desde el juego de caracteres que declara.
     *
     * @return array<string, string> tipo (text/plain, text/html) → contenido
     */
    private static function partsAsRead(string $mime): array
    {
        preg_match_all(
            '/Content-Type: (text\/(?:plain|html)); charset=([\w-]+)\r?\nContent-Transfer-Encoding: ([\w-]+)\r?\n\r?\n(.*?)\r?\n--/s',
            $mime,
            $parts,
            PREG_SET_ORDER,
        );

        $read = [];
        foreach ($parts as [, $type, $charset, $encoding, $content]) {
            $decoded = match (strtolower($encoding)) {
                'quoted-printable' => quoted_printable_decode($content),
                'base64' => (string) base64_decode($content, true),
                default => $content,
            };
            $asUtf8 = mb_convert_encoding($decoded, 'UTF-8', $charset);
            self::assertIsString($asUtf8, "No se pudo leer la parte $type como $charset");
            $read[$type] = $asUtf8;
        }
        self::assertSame(['text/plain', 'text/html'], array_keys($read), 'Se esperaban las dos partes de texto');

        return $read;
    }
}
