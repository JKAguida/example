<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\AccountConfirm;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Controllers\AccountConfirmController;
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
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * POST /auth/confirm: el token del correo de confirmación llega en el cuerpo JSON, campo `confirmation`.
 *
 * Nunca se lee de la URL: el servidor web escribe la URL entera en su registro de accesos, y quien leyera
 * ese registro tendría el token. Por eso un token que venga solo en la query es, para el controller, un
 * payload incompleto (400), aunque el token sea bueno.
 *
 * El caso de uso es el real, montado sobre los fakes: lo que se comprueba es lo que pasa con la cuenta.
 */
#[CoversClass(AccountConfirmController::class)]
#[UsesClass(AccountConfirm::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(InvalidCredentialsException::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class AccountConfirmControllerTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    /** La de la cuenta. Empieza y acaba en espacio, para que un recorte se note. */
    private const PASSWORD = ' una contraseña cualquiera ';

    /** Un status que ninguna respuesta de estos tests usa: si sigue ahí, nadie respondió. */
    private const STATUS_NOT_SENT = 599;

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;

    /** Lo que el controller escribió como respuesta en la última petición. */
    private string $sentBody = '';

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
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
    public function the_token_in_the_json_body_confirms_the_account_and_is_used_up(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $this->handle($this->post(body: ['confirmation' => $token->tokenValue()->value(), 'rawPassword' => self::PASSWORD]));

        self::assertTrue($this->storedUser()->isVerified());
        self::assertNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token ya no debe servir');
    }

    #[Test]
    public function it_answers_200_with_the_message_in_the_usual_envelope(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $this->handle($this->post(body: ['confirmation' => $token->tokenValue()->value(), 'rawPassword' => self::PASSWORD]));

        self::assertSame(200, http_response_code());
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Cuenta confirmada, ya puede iniciar sesión',
                'data' => null,
                'metadata' => null,
            ],
            json_decode($this->sentBody, true, flags: JSON_THROW_ON_ERROR),
        );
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
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $error = $this->failureOf($this->post(body: $body, query: ['confirmation' => $token->tokenValue()->value()]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertContains('confirmation', $error->context()['missingFields']);
        self::assertFalse($this->storedUser()->isVerified());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token no se gastó');
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{?array<string,mixed>}> */
    public static function bodiesWithoutTheToken(): array
    {
        return [
            'petición sin cuerpo' => [null],
            'cuerpo JSON vacío' => [[]],
            'cuerpo con otros campos' => [['token' => 'no es el campo que se espera', 'rawPassword' => self::PASSWORD]],
        ];
    }

    /** Confirmar pide también la contraseña de la cuenta (ver AccountConfirmTest): sin ella, el enlace no se gasta. */
    #[Test]
    public function without_the_password_the_payload_is_incomplete_and_the_token_is_not_spent(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $error = $this->failureOf($this->post(body: ['confirmation' => $token->tokenValue()->value()]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['rawPassword']], $error->context());
        self::assertFalse($this->storedUser()->isVerified());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()));
        $this->assertNothingWasSent();
    }

    /** La contraseña llega al caso de uso tal como se escribió: recortada ya no es la de la cuenta. */
    #[Test]
    public function the_password_is_checked_as_it_was_typed(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $error = $this->failureOf($this->post(body: ['confirmation' => $token->tokenValue()->value(), 'rawPassword' => trim(self::PASSWORD)]));

        self::assertInstanceOf(InvalidCredentialsException::class, $error);
        self::assertFalse($this->storedUser()->isVerified());
        $this->assertNothingWasSent();
    }

    /** Con un token en cada sitio manda el del cuerpo: el bueno de la query no rescata al malo del cuerpo. */
    #[Test]
    public function the_token_of_the_query_string_is_ignored_even_when_the_body_carries_another(): void
    {
        $this->storeUnverifiedUser();
        $token = $this->storeConfirmationToken();

        $error = $this->failureOf($this->post(
            body: ['confirmation' => str_repeat('0a', 32), 'rawPassword' => self::PASSWORD],
            query: ['confirmation' => $token->tokenValue()->value()],
        ));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertFalse($this->storedUser()->isVerified());
    }

    /** El controller no atrapa nada: el error del caso de uso sube tal cual al manejador del bootstrap. */
    #[Test]
    public function a_token_that_does_not_exist_goes_up_to_the_error_handler(): void
    {
        $this->storeUnverifiedUser();

        $error = $this->failureOf($this->post(body: ['confirmation' => str_repeat('0a', 32), 'rawPassword' => self::PASSWORD]));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertFalse($this->storedUser()->isVerified());
        $this->assertNothingWasSent();
    }

    /**
     * @param ?array<string,mixed> $body
     * @param array<string,string> $query
     */
    private function post(?array $body, array $query = []): Request
    {
        return Request::reconstitute('POST', '/auth/confirm', $body, $query, '203.0.113.7', null, 'Firefox');
    }

    /** Ejecuta el controller con esa petición y guarda lo que escribió, falle o no. */
    private function handle(Request $request): void
    {
        $controller = new AccountConfirmController(
            new AccountConfirm($this->tokens, $this->users, new FakePasswordHash(), new TransactionManagerSpy()),
            $request,
        );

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

    private function storeUnverifiedUser(): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString('ana@example.com'),
            Password::create(FakePasswordHash::currentHashOf(self::PASSWORD)),
            false,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    private function storedUser(): User
    {
        $user = $this->users->findById(UserId::fromString(self::USER_ID));
        self::assertNotNull($user);

        return $user;
    }

    /** Un token de confirmación del usuario, guardado y sin caducar. */
    private function storeConfirmationToken(): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s')),
            TokenType::EmailConfirmation,
            UserId::fromString(self::USER_ID),
        );
        $this->tokens->save($token);

        return $token;
    }
}
