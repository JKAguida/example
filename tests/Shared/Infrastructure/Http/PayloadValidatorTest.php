<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * PayloadValidator comprueba **presencia**: que el cliente mandó los campos que el controller va a leer.
 * Si un valor es válido o no lo deciden después los value objects. Lo que falta sale como
 * IncompletePayloadException (400 INCOMPLETE_PAYLOAD), con los nombres de los campos en su contexto, que
 * es lo que la respuesta lleva en `data`.
 *
 * "Presente" quiere decir lo que dice isset(): la clave existe y su valor no es null.
 */
#[CoversClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
final class PayloadValidatorTest extends TestCase
{
    /**
     * Una petición sin cuerpo llega como null y una sin parámetros como lista vacía (ver RequestTest): en
     * los dos casos faltan todos los campos.
     *
     * @param ?array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('emptyPayloads')]
    public function an_empty_payload_is_missing_every_expected_field(?array $payload): void
    {
        self::assertSame(['email', 'rawPassword'], self::missingFields($payload, ['email', 'rawPassword']));
    }

    /** @return array<string, array{?array<string, mixed>}> */
    public static function emptyPayloads(): array
    {
        return [
            'sin cuerpo (null)' => [null],
            'sin ningún campo'  => [[]],
        ];
    }

    #[Test]
    public function it_reports_only_the_fields_that_are_missing(): void
    {
        $payload = ['lastName' => 'Núñez', 'email' => 'ana@example.com'];

        $missing = self::missingFields($payload, ['userName', 'lastName', 'email', 'rawPassword']);

        self::assertSame(['userName', 'rawPassword'], $missing);
    }

    #[Test]
    public function it_accepts_a_payload_with_every_expected_field(): void
    {
        $payload = ['email' => 'ana@example.com', 'rawPassword' => 'una contraseña'];

        self::assertNull(self::missingFields($payload, ['email', 'rawPassword']));
    }

    /**
     * Solo mira lo que se le pide. Un campo de más no es un error aquí: el controller arma el DTO con los
     * campos que espera y los demás no llegan al caso de uso.
     */
    #[Test]
    public function it_ignores_the_fields_it_was_not_asked_for(): void
    {
        $payload = ['email' => 'ana@example.com', 'rawPassword' => 'una contraseña', 'roleType' => 'admin_role'];

        self::assertNull(self::missingFields($payload, ['email', 'rawPassword']));
    }

    /**
     * Un cuerpo JSON que es una lista (`["ana@example.com", "una contraseña"]`) llega como un array sin
     * nombres de campo: le faltan todos y la respuesta es un 400, no un error del servidor.
     */
    #[Test]
    public function a_json_list_has_none_of_the_expected_fields(): void
    {
        $payload = ['ana@example.com', 'una contraseña'];

        self::assertSame(['email', 'rawPassword'], self::missingFields($payload, ['email', 'rawPassword']));
    }

    /**
     * Un valor vacío no es un campo ausente: el campo vino. Si vale o no lo decide después el value
     * object: un `""` en `email` sale de `Email::create()` como 400 INVALID_INPUT.
     */
    #[Test]
    #[DataProvider('emptyValuesThatAreStillValues')]
    public function a_field_with_an_empty_value_counts_as_present(string|int|bool $value): void
    {
        self::assertNull(self::missingFields(['email' => $value], ['email']));
    }

    /** @return array<string, array{string|int|bool}> */
    public static function emptyValuesThatAreStillValues(): array
    {
        return [
            'texto vacío'    => [''],
            'el número cero' => [0],
            'el texto "0"'   => ['0'],
            'false'          => [false],
        ];
    }

    /** `{"email": null}` es lo mismo que no mandar `email`. */
    #[Test]
    public function a_field_sent_as_null_counts_as_missing(): void
    {
        $payload = ['email' => null, 'rawPassword' => 'una contraseña'];

        self::assertSame(['email'], self::missingFields($payload, ['email', 'rawPassword']));
    }

    /**
     * El mensaje de la excepción se escribe en el log: dice qué campos faltan (son nombres que están en
     * el código) y no copia nada de lo que mandó el cliente, que puede ser un email o una contraseña.
     */
    #[Test]
    public function its_message_names_the_missing_fields_and_copies_none_of_the_values_received(): void
    {
        try {
            PayloadValidator::validate(
                ['email' => 'ana@example.com', 'rawPassword' => 'una contraseña'],
                ['userName', 'lastName', 'email', 'rawPassword'],
            );
            self::fail('Se esperaba IncompletePayloadException');
        } catch (IncompletePayloadException $e) {
            self::assertStringContainsString('userName', $e->getMessage());
            self::assertStringContainsString('lastName', $e->getMessage());
            self::assertStringNotContainsString('ana@example.com', $e->getMessage());
            self::assertStringNotContainsString('una contraseña', $e->getMessage());
        }
    }

    /**
     * Valida el payload y devuelve los campos que el validador dice que faltan, o null si lo acepta.
     *
     * @param ?array<mixed> $payload
     * @param list<string> $expected
     *
     * @return ?list<string>
     */
    private static function missingFields(?array $payload, array $expected): ?array
    {
        try {
            PayloadValidator::validate($payload, $expected);
        } catch (IncompletePayloadException $e) {
            return $e->context()['missingFields'];
        }

        return null;
    }
}
