<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Middleware;

use App\Auth\Application\Security\Exception\AccessTokenExpiredException;
use App\Auth\Application\Security\TokenValidatorInterface;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Application\Security\FakeTokenValidator;

/**
 * La autorización gruesa: ¿la petición trae un access token que vale? Si vale, el middleware deja en la
 * petición el id del usuario del token, y de ahí lo leen los controllers protegidos (nunca de un id que
 * mande el cliente). Si no vale, lanza: no hay next(), y la excepción decide la respuesta.
 *
 * El validador es un fake. La firma y la caducidad reales de un JWT son cosa de su adaptador (JWTVerify).
 */
#[CoversClass(CheckAuthMiddleware::class)]
#[UsesClass(Request::class)]
#[UsesClass(InvalidTokenException::class)]
final class CheckAuthMiddlewareTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    #[Test]
    public function a_valid_token_leaves_the_id_of_its_user_in_the_request(): void
    {
        $request = self::requestWith('Bearer ' . self::tokenOf(self::ANA));

        self::authenticate($request);

        self::assertSame(self::ANA, $request->userId());
    }

    /** El nombre del esquema no distingue mayúsculas (RFC 7235): la expresión lleva `i`. */
    #[Test]
    #[DataProvider('spellingsOfTheScheme')]
    public function the_bearer_scheme_is_accepted_in_any_letter_case(string $scheme): void
    {
        $request = self::requestWith($scheme . ' ' . self::tokenOf(self::ANA));

        self::authenticate($request);

        self::assertSame(self::ANA, $request->userId());
    }

    /** @return array<string, array{string}> */
    public static function spellingsOfTheScheme(): array
    {
        return [
            'minúsculas' => ['bearer'],
            'mayúsculas' => ['BEARER'],
            'mezcladas'  => ['bEaReR'],
        ];
    }

    #[Test]
    public function a_request_without_the_authorization_header_is_rejected(): void
    {
        self::assertRejected(InvalidTokenException::class, self::requestWith(null));
    }

    /**
     * Donde cabe, el token es uno válido: lo que se rechaza es la forma de la cabecera, no el token.
     */
    #[Test]
    #[DataProvider('headersThatAreNotABearerToken')]
    public function a_header_that_is_not_a_bearer_token_is_rejected(string $header): void
    {
        self::assertRejected(InvalidTokenException::class, self::requestWith($header));
    }

    /** @return array<string, array{string}> */
    public static function headersThatAreNotABearerToken(): array
    {
        $token = self::tokenOf(self::ANA);

        return [
            'cabecera vacía'                 => [''],
            'otro esquema'                   => ['Basic ' . $token],
            'el token sin esquema'           => [$token],
            'Bearer sin token'               => ['Bearer'],
            'Bearer y un espacio, sin token' => ['Bearer '],
            'Bearer pegado al token'         => ['Bearer' . $token],
            'dos puntos tras Bearer'         => ['Bearer: ' . $token],
            'texto antes de Bearer'          => ['Authorization Bearer ' . $token],
        ];
    }

    #[Test]
    public function a_token_that_the_validator_does_not_accept_is_rejected(): void
    {
        self::assertRejected(InvalidTokenException::class, self::requestWith('Bearer no-es-un-token-nuestro'));
    }

    /**
     * Caducado no es lo mismo que inválido: sale como ACCESS_TOKEN_EXPIRED, que es el `code` con el que
     * el front pide un token nuevo con la cookie en vez de mandar al login.
     */
    #[Test]
    public function an_expired_token_comes_out_as_expired_and_not_as_invalid(): void
    {
        $request = self::requestWith('Bearer ' . FakeTokenValidator::expiredTokenFor(self::ANA));

        self::assertRejected(AccessTokenExpiredException::class, $request);
    }

    /**
     * El middleware no traduce ni se traga lo que lanza el validador: un fallo que no es culpa del
     * cliente (aquí, la llave pública que no se puede leer) tiene que llegar al manejador como lo que es,
     * un 500, y no como un 401.
     */
    #[Test]
    public function a_failure_of_the_validator_reaches_the_caller_untouched(): void
    {
        $failure = new BadConfigurationException('La public key está vacía.');
        $broken = new class($failure) extends FakeTokenValidator {
            public function __construct(private readonly BadConfigurationException $failure)
            {
            }

            public function verify(string $jwt): array
            {
                throw $this->failure;
            }
        };
        $request = self::requestWith('Bearer ' . self::tokenOf(self::ANA));

        try {
            self::authenticate($request, $broken);
            self::fail('Se esperaba BadConfigurationException');
        } catch (BadConfigurationException $thrown) {
            self::assertSame($failure, $thrown);
            self::assertNull($request->userId());
        }
    }

    /**
     * La cabecera es `Bearer <token>` y nada más (RFC 6750). Hasta el 2026-12-07 el middleware tomaba la
     * primera palabra tras `Bearer` y no miraba el resto: `Bearer <token> sobra` entraba. Ahora lo que
     * venga detrás hace que la cabecera no valga.
     */
    #[Test]
    #[DataProvider('textAfterTheToken')]
    public function anything_after_the_token_makes_the_header_invalid(string $rest): void
    {
        self::assertRejected(InvalidTokenException::class, self::requestWith('Bearer ' . self::tokenOf(self::ANA) . $rest));
    }

    /** @return array<string, array{string}> */
    public static function textAfterTheToken(): array
    {
        return [
            'otra palabra'             => [' sobra'],
            'un segundo token, válido' => [' Bearer ' . self::tokenOf(self::BETO)],
            'una coma y otro esquema'  => [', Basic abc'],
        ];
    }

    /** Los espacios al principio y al final del valor de una cabecera no forman parte de él (RFC 9110). */
    #[Test]
    #[DataProvider('surroundingSpaces')]
    public function spaces_around_the_header_value_do_not_count(string $header): void
    {
        $request = self::requestWith($header);

        self::authenticate($request);

        self::assertSame(self::ANA, $request->userId());
    }

    /** @return array<string, array{string}> */
    public static function surroundingSpaces(): array
    {
        $token = self::tokenOf(self::ANA);

        return [
            'un espacio al final'     => ['Bearer ' . $token . ' '],
            'un tabulador al final'   => ['Bearer ' . $token . "\t"],
            'un espacio al principio' => [' Bearer ' . $token],
        ];
    }

    /**
     * Entre `Bearer` y el token van uno o más espacios (RFC 6750: `1*SP`). Hasta el 2026-12-07 cabía uno
     * solo, y con dos la cabecera salía como si no trajera token.
     */
    #[Test]
    public function several_spaces_between_the_scheme_and_the_token_are_accepted(): void
    {
        $request = self::requestWith('Bearer   ' . self::tokenOf(self::ANA));

        self::authenticate($request);

        self::assertSame(self::ANA, $request->userId());
    }

    /** El separador es el espacio y no otro: hasta el 2026-12-07 valía un tabulador (`\s` en la expresión). */
    #[Test]
    public function a_tab_between_the_scheme_and_the_token_is_rejected(): void
    {
        self::assertRejected(InvalidTokenException::class, self::requestWith("Bearer\t" . self::tokenOf(self::ANA)));
    }

    private static function tokenOf(string $userId): string
    {
        return FakeTokenGenerator::tokenFor($userId);
    }

    /** Una petición a una ruta protegida, con esa cabecera Authorization (null: no la trae). */
    private static function requestWith(?string $authorization): Request
    {
        return Request::reconstitute('GET', '/auth/me', null, null, '127.0.0.1', $authorization, 'PHPUnit');
    }

    private static function authenticate(Request $request, ?TokenValidatorInterface $validator = null): void
    {
        (new CheckAuthMiddleware($validator ?? new FakeTokenValidator(), $request))->execute();
    }

    /**
     * Una petición rechazada tampoco puede quedar con usuario: es lo que el bootstrap mira para saber si
     * hay sesión.
     *
     * @param class-string<\Throwable> $expected
     */
    private static function assertRejected(string $expected, Request $request): void
    {
        try {
            self::authenticate($request);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);
            self::assertNull($request->userId());

            return;
        }

        self::fail("Se esperaba $expected");
    }
}
