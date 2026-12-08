<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\VerifyResetPasswordToken;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Controllers\VerifyResetPasswordTokenController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;

/**
 * POST /auth/verify-reset-token: la página de contraseña nueva pregunta si el token del correo de
 * recuperación sirve, antes de enseñar el formulario. El token llega en el cuerpo JSON, campo `confirmation`.
 *
 * Nunca se lee de la URL (el servidor web la escribe entera en su registro de accesos): un token que venga
 * solo en la query es un payload incompleto (400), aunque el token sea bueno. Por eso la ruta es POST aunque
 * no cambie nada en el servidor: un GET no lleva cuerpo.
 *
 * El caso de uso es el real, montado sobre el fake de tokens.
 */
#[CoversClass(VerifyResetPasswordTokenController::class)]
#[UsesClass(VerifyResetPasswordToken::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class VerifyResetPasswordTokenControllerTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    /** Un status que ninguna respuesta de estos tests usa: si sigue ahí, nadie respondió. */
    private const STATUS_NOT_SENT = 599;

    private InMemoryVerificationTokenRepository $tokens;

    /** Lo que el controller escribió como respuesta en la última petición. */
    private string $sentBody = '';

    protected function setUp(): void
    {
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->sentBody = '';
        // El status es estado global de PHP: se deja en un valor conocido antes de cada test.
        http_response_code(self::STATUS_NOT_SENT);
    }

    protected function tearDown(): void
    {
        http_response_code(200);
    }

    #[Test]
    public function a_live_recovery_token_in_the_json_body_is_accepted_with_a_200(): void
    {
        $token = $this->storeRecoveryToken();

        $this->handle($this->post(body: ['confirmation' => $token->tokenValue()->value()]));

        self::assertSame(200, http_response_code());
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Token válido, puede continuar con el cambio de contraseña.',
                'data' => null,
                'metadata' => null,
            ],
            json_decode($this->sentBody, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    /** Solo mira: el mismo token tiene que servir después para cambiar la contraseña. */
    #[Test]
    public function checking_the_token_does_not_use_it_up(): void
    {
        $token = $this->storeRecoveryToken();

        $this->handle($this->post(body: ['confirmation' => $token->tokenValue()->value()]));

        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()));
    }

    /**
     * El token es bueno y viene en la query, como en los enlaces de antes: no se usa. Falta en el cuerpo, y
     * eso es lo que se le dice al cliente.
     *
     * @param ?array<string,mixed> $body
     */
    #[Test]
    #[DataProvider('bodiesWithoutTheToken')]
    public function a_token_that_only_comes_in_the_query_string_is_not_read(?array $body): void
    {
        $token = $this->storeRecoveryToken();

        $error = $this->failureOf($this->post(body: $body, query: ['confirmation' => $token->tokenValue()->value()]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['confirmation']], $error->context());
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{?array<string,mixed>}> */
    public static function bodiesWithoutTheToken(): array
    {
        return [
            'petición sin cuerpo' => [null],
            'cuerpo JSON vacío' => [[]],
            'cuerpo con otros campos' => [['token' => 'no es el campo que se espera']],
        ];
    }

    /** Con un token en cada sitio manda el del cuerpo: el bueno de la query no rescata al malo del cuerpo. */
    #[Test]
    public function the_token_of_the_query_string_is_ignored_even_when_the_body_carries_another(): void
    {
        $token = $this->storeRecoveryToken();

        $error = $this->failureOf($this->post(
            body: ['confirmation' => str_repeat('0a', 32)],
            query: ['confirmation' => $token->tokenValue()->value()],
        ));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        $this->assertNothingWasSent();
    }

    /** El controller no atrapa nada: el error del caso de uso sube tal cual al manejador del bootstrap. */
    #[Test]
    public function a_token_that_does_not_exist_goes_up_to_the_error_handler(): void
    {
        $this->storeRecoveryToken();

        $error = $this->failureOf($this->post(body: ['confirmation' => str_repeat('0a', 32)]));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        $this->assertNothingWasSent();
    }

    /**
     * @param ?array<string,mixed> $body
     * @param array<string,string> $query
     */
    private function post(?array $body, array $query = []): Request
    {
        return Request::reconstitute('POST', '/auth/verify-reset-token', $body, $query, '203.0.113.7', null, 'Firefox');
    }

    /** Ejecuta el controller con esa petición y guarda lo que escribió, falle o no. */
    private function handle(Request $request): void
    {
        $controller = new VerifyResetPasswordTokenController(new VerifyResetPasswordToken($this->tokens), $request);

        ob_start();
        try {
            $controller->execute();
        } finally {
            $this->sentBody = (string) ob_get_clean();
        }
    }

    private function failureOf(Request $request): \Throwable
    {
        try {
            $this->handle($request);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el controller dejara salir un error');
    }

    private function assertNothingWasSent(): void
    {
        self::assertSame('', $this->sentBody);
        self::assertSame(self::STATUS_NOT_SENT, http_response_code());
    }

    /** Un token de recuperación guardado y sin caducar. */
    private function storeRecoveryToken(): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s')),
            TokenType::PasswordRecovery,
            UserId::fromString(self::USER_ID),
        );
        $this->tokens->save($token);

        return $token;
    }
}
