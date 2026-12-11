<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * PayloadValidator comprueba **presencia y tipo**: que el cliente mandó los campos que el controller va a
 * leer, y que cada uno es texto. Si un valor es válido o no lo deciden después los value objects. Lo que
 * falta sale como IncompletePayloadException (400 INCOMPLETE_PAYLOAD), con los nombres de los campos en su
 * contexto, que es lo que la respuesta lleva en `data`. Lo que no es texto sale como InvalidInputException
 * (400 INVALID_INPUT), el mismo error que un valor inválido (decidido el 2026-12-07).
 *
 * "Presente" quiere decir lo que dice isset(): la clave existe y su valor no es null.
 */
#[CoversClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(InvalidInputException::class)]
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
     * Un texto vacío no es un campo ausente: el campo vino. Si vale o no lo decide después el value
     * object: un `""` en `email` sale de `Email::create()` como 400 INVALID_INPUT.
     */
    #[Test]
    #[DataProvider('emptyTexts')]
    public function a_field_with_an_empty_text_counts_as_present(string $value): void
    {
        self::assertNull(self::missingFields(['email' => $value], ['email']));
    }

    /** @return array<string, array{string}> */
    public static function emptyTexts(): array
    {
        return [
            'texto vacío'  => [''],
            'el texto "0"' => ['0'],
        ];
    }

    /**
     * Todos los campos que leen los controllers son texto. Una lista o un objeto llegaba al DTO, que pide
     * `string`, y PHP lanzaba un TypeError (500). Un número o un booleano PHP lo convertía en texto sin
     * avisar (`true` → "1"); ahora también es un 400: el front siempre manda texto.
     */
    #[Test]
    #[DataProvider('valuesThatAreNotText')]
    public function a_field_that_is_not_text_is_rejected_as_client_input(mixed $value): void
    {
        $this->expectException(InvalidInputException::class);

        PayloadValidator::validate(['email' => 'ana@example.com', 'rawPassword' => $value], ['email', 'rawPassword']);
    }

    /** @return array<string, array{mixed}> */
    public static function valuesThatAreNotText(): array
    {
        return [
            'una lista'      => [['una contraseña']],
            'un objeto'      => [['clave' => 'una contraseña']],
            'una lista vacía' => [[]],
            'un número'      => [12345678],
            'el número cero' => [0],
            'un decimal'     => [1.5],
            'true'           => [true],
            'false'          => [false],
        ];
    }

    /** Si además falta un campo, se dice lo que falta: es la respuesta que trae la lista de campos. */
    #[Test]
    public function a_missing_field_is_reported_before_one_that_is_not_text(): void
    {
        $missing = self::missingFields(['email' => ['ana@example.com']], ['email', 'rawPassword']);

        self::assertSame(['rawPassword'], $missing);
    }

    /** Como el de los campos que faltan: el mensaje va al log, nombra los campos y no copia los valores. */
    #[Test]
    public function its_message_names_the_fields_that_are_not_text_and_copies_none_of_the_values(): void
    {
        try {
            PayloadValidator::validate(
                ['userName' => 'Ana', 'email' => ['ana@example.com'], 'rawPassword' => ['una contraseña']],
                ['userName', 'email', 'rawPassword'],
            );
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('email', $e->getMessage());
            self::assertStringContainsString('rawPassword', $e->getMessage());
            self::assertStringNotContainsString('userName', $e->getMessage());
            self::assertStringNotContainsString('ana@example.com', $e->getMessage());
            self::assertStringNotContainsString('una contraseña', $e->getMessage());
        }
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
     * Los campos opcionales (las notas de un ejercicio) pueden faltar o venir en null; si vienen con algo,
     * tiene que ser texto, por lo mismo que los obligatorios.
     *
     * @param ?array<mixed> $payload
     */
    #[Test]
    #[DataProvider('payloadsWithAcceptableOptionalFields')]
    public function an_optional_field_may_be_absent_null_or_text(?array $payload): void
    {
        PayloadValidator::validateOptional($payload, ['notes', 'videoUrl']);

        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{?array<mixed>}> */
    public static function payloadsWithAcceptableOptionalFields(): array
    {
        return [
            'sin cuerpo'          => [null],
            'sin los campos'      => [['name' => 'Press']],
            'en null'             => [['notes' => null, 'videoUrl' => null]],
            'texto, también vacío' => [['notes' => 'Bajar lento', 'videoUrl' => '']],
        ];
    }

    #[Test]
    #[DataProvider('valuesThatAreNotText')]
    public function an_optional_field_that_is_not_text_is_rejected_as_client_input(mixed $value): void
    {
        $this->expectException(InvalidInputException::class);

        PayloadValidator::validateOptional(['notes' => 'Bien', 'videoUrl' => $value], ['notes', 'videoUrl']);
    }

    #[Test]
    public function its_message_names_the_optional_fields_that_are_not_text_and_copies_none_of_the_values(): void
    {
        try {
            PayloadValidator::validateOptional(['notes' => ['secreto'], 'videoUrl' => 'https://example.com'], ['notes', 'videoUrl']);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('notes', $e->getMessage());
            self::assertStringNotContainsString('videoUrl', $e->getMessage());
            self::assertStringNotContainsString('secreto', $e->getMessage());
        }
    }

    /**
     * Un campo que es una lista (las entradas de una rutina): tiene que estar y ser una lista JSON. Qué lleva
     * cada elemento no es cosa del validador compartido: lo lee el controller de su contexto.
     *
     * @param array<mixed> $list
     */
    #[Test]
    #[DataProvider('lists')]
    public function a_list_field_is_accepted_when_it_is_a_json_list(array $list): void
    {
        PayloadValidator::validateList(['name' => 'Torso', 'entries' => $list], ['entries']);

        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{array<mixed>}> */
    public static function lists(): array
    {
        return [
            'con elementos'                          => [[['sets' => 3], ['sets' => 4]]],
            // json_decode convierte [] y {} en el mismo array vacío: cuántos elementos valen lo decide el dominio.
            'vacía'                                  => [[]],
        ];
    }

    /** @param ?array<mixed> $payload */
    #[Test]
    #[DataProvider('payloadsWithoutTheList')]
    public function a_missing_list_field_makes_the_payload_incomplete(?array $payload): void
    {
        try {
            PayloadValidator::validateList($payload, ['entries']);
            self::fail('Se esperaba IncompletePayloadException');
        } catch (IncompletePayloadException $e) {
            self::assertSame(['missingFields' => ['entries']], $e->context());
        }
    }

    /** @return array<string, array{?array<mixed>}> */
    public static function payloadsWithoutTheList(): array
    {
        return [
            'sin cuerpo'  => [null],
            'sin el campo' => [['name' => 'Torso']],
            'en null'     => [['entries' => null]],
        ];
    }

    #[Test]
    #[DataProvider('valuesThatAreNotAList')]
    public function a_list_field_that_is_not_a_list_is_rejected_as_client_input(mixed $value): void
    {
        $this->expectException(InvalidInputException::class);

        PayloadValidator::validateList(['entries' => $value], ['entries']);
    }

    /** @return array<string, array{mixed}> */
    public static function valuesThatAreNotAList(): array
    {
        return [
            'un objeto'    => [['exerciseId' => 'x', 'sets' => 3]],
            'un texto'     => ['[1,2]'],
            'un número'    => [3],
            'un booleano'  => [true],
            // Un objeto JSON con claves numéricas desordenadas ({"1":…,"0":…}) no es una lista.
            'claves fuera de orden' => [[1 => 'b', 0 => 'a']],
        ];
    }

    #[Test]
    public function its_message_names_the_list_fields_that_are_not_lists_and_copies_none_of_the_values(): void
    {
        try {
            PayloadValidator::validateList(['entries' => ['secreto' => 'valor']], ['entries']);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('entries', $e->getMessage());
            self::assertStringNotContainsString('secreto', $e->getMessage());
            self::assertStringNotContainsString('valor', $e->getMessage());
        }
    }

    /**
     * Un campo que es un sí/no (si un ejercicio es unilateral): tiene que estar y ser un booleano JSON. `false`
     * cuenta como presente.
     */
    #[Test]
    #[DataProvider('booleans')]
    public function a_boolean_field_is_accepted_when_it_is_true_or_false(bool $value): void
    {
        PayloadValidator::validateBool(['name' => 'Curl', 'unilateral' => $value], ['unilateral']);

        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{bool}> */
    public static function booleans(): array
    {
        return ['true' => [true], 'false' => [false]];
    }

    /** @param ?array<mixed> $payload */
    #[Test]
    #[DataProvider('payloadsWithoutTheBoolean')]
    public function a_missing_boolean_field_makes_the_payload_incomplete(?array $payload): void
    {
        try {
            PayloadValidator::validateBool($payload, ['unilateral']);
            self::fail('Se esperaba IncompletePayloadException');
        } catch (IncompletePayloadException $e) {
            self::assertSame(['missingFields' => ['unilateral']], $e->context());
        }
    }

    /** @return array<string, array{?array<mixed>}> */
    public static function payloadsWithoutTheBoolean(): array
    {
        return [
            'sin cuerpo'   => [null],
            'sin el campo' => [['name' => 'Curl']],
            'en null'      => [['unilateral' => null]],
        ];
    }

    /** PHP no convierte nada: "true", 1 o 0 no son un booleano JSON. */
    #[Test]
    #[DataProvider('valuesThatAreNotABoolean')]
    public function a_boolean_field_that_is_not_a_boolean_is_rejected_as_client_input(mixed $value): void
    {
        $this->expectException(InvalidInputException::class);

        PayloadValidator::validateBool(['unilateral' => $value], ['unilateral']);
    }

    /** @return array<string, array{mixed}> */
    public static function valuesThatAreNotABoolean(): array
    {
        return [
            'un texto'   => ['true'],
            'un uno'     => [1],
            'un cero'    => [0],
            'una lista'  => [[true]],
            'texto vacío' => [''],
        ];
    }

    #[Test]
    public function its_message_names_the_boolean_fields_that_are_not_booleans_and_copies_none_of_the_values(): void
    {
        try {
            PayloadValidator::validateBool(['unilateral' => 'secreto'], ['unilateral']);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('unilateral', $e->getMessage());
            self::assertStringNotContainsString('secreto', $e->getMessage());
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
