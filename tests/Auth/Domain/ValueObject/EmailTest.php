<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\Email;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Email::class)]
final class EmailTest extends TestCase
{
    #[Test]
    public function it_accepts_a_well_formed_email(): void
    {
        $email = Email::create('ana@example.com');

        self::assertSame('ana@example.com', $email->value());
    }

    /**
     * Se guarda en minúsculas: así "Ana@..." y "ana@..." son la misma cuenta y el
     * registro no admite duplicados que solo difieren en mayúsculas.
     */
    #[Test]
    public function it_stores_the_email_in_lowercase(): void
    {
        $email = Email::create('Ana.Lopez@Example.COM');

        self::assertSame('ana.lopez@example.com', $email->value());
    }

    /**
     * Valor que manda el cliente: si no es un email, es culpa suya (400 INVALID_INPUT),
     * no un error del servidor.
     */
    #[Test]
    #[DataProvider('malformedEmails')]
    public function it_rejects_a_malformed_email_as_client_input(string $malformed): void
    {
        $this->expectException(InvalidInputException::class);

        Email::create($malformed);
    }

    /** @return array<string, array{string}> */
    public static function malformedEmails(): array
    {
        return [
            'vacío'             => [''],
            'sin arroba'        => ['ana.example.com'],
            'sin dominio'       => ['ana@'],
            'sin usuario'       => ['@example.com'],
            'dos arrobas'       => ['ana@@example.com'],
            'con espacio'       => ['ana lopez@example.com'],
            'espacio al final'  => ['ana@example.com '],
        ];
    }

    #[Test]
    public function two_emails_that_differ_only_in_case_are_equal(): void
    {
        $lower = Email::create('ana@example.com');
        $mixed = Email::create('ANA@Example.com');

        self::assertTrue($lower->equals($mixed));
    }

    #[Test]
    public function two_different_emails_are_not_equal(): void
    {
        $ana = Email::create('ana@example.com');
        $beto = Email::create('beto@example.com');

        self::assertFalse($ana->equals($beto));
    }
}
