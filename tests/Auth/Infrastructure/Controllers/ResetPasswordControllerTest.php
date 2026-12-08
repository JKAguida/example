<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\ResetPassword;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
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
use App\Auth\Infrastructure\Controllers\ResetPasswordController;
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
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * POST /auth/reset-password: el token del correo de recuperación y la contraseña nueva llegan los dos en el
 * cuerpo JSON, campos `confirmation` y `rawPassword`.
 *
 * El token nunca se lee de la URL (el servidor web la escribe entera en su registro de accesos): si viene
 * solo en la query es un payload incompleto (400), aunque el token sea bueno.
 *
 * El caso de uso es el real, montado sobre los fakes: lo que se comprueba es lo que pasa con la contraseña.
 */
#[CoversClass(ResetPasswordController::class)]
#[UsesClass(ResetPassword::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RawPassword::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class ResetPasswordControllerTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OLD_PASSWORD = 'la contraseña de antes';
    private const NEW_PASSWORD = 'la contraseña nueva';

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
    public function the_token_and_the_new_password_in_the_json_body_change_the_password(): void
    {
        $this->storeUser();
        $token = $this->storeRecoveryToken();

        $this->handle($this->post(body: [
            'confirmation' => $token->tokenValue()->value(),
            'rawPassword' => self::NEW_PASSWORD,
        ]));

        self::assertSame(FakePasswordHash::currentHashOf(self::NEW_PASSWORD), $this->storedPasswordHash());
        self::assertNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token ya no debe servir');
    }

    #[Test]
    public function it_answers_200_with_the_message_in_the_usual_envelope(): void
    {
        $this->storeUser();
        $token = $this->storeRecoveryToken();

        $this->handle($this->post(body: [
            'confirmation' => $token->tokenValue()->value(),
            'rawPassword' => self::NEW_PASSWORD,
        ]));

        self::assertSame(200, http_response_code());
        self::assertSame(
            [
                'status' => 'success',
                'code' => null,
                'msg' => 'Contraseña actualizada',
                'data' => null,
                'metadata' => null,
            ],
            json_decode($this->sentBody, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    /**
     * El token es bueno y viene en la query, como hacía antes el front: no se usa. El cliente se entera de
     * todo lo que le falta en el cuerpo de una vez, y la contraseña no cambia.
     *
     * @param ?list<string> $fieldsInTheBody null es una petición sin cuerpo
     * @param list<string> $expectedMissing
     */
    #[Test]
    #[DataProvider('incompleteBodies')]
    public function a_token_that_only_comes_in_the_query_string_is_not_read(?array $fieldsInTheBody, array $expectedMissing): void
    {
        $this->storeUser();
        $token = $this->storeRecoveryToken();
        $complete = ['confirmation' => $token->tokenValue()->value(), 'rawPassword' => self::NEW_PASSWORD, 'otro' => 'x'];
        $body = $fieldsInTheBody === null ? null : array_intersect_key($complete, array_flip($fieldsInTheBody));

        $error = $this->failureOf($this->post(body: $body, query: ['confirmation' => $token->tokenValue()->value()]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => $expectedMissing], $error->context());
        self::assertSame(FakePasswordHash::currentHashOf(self::OLD_PASSWORD), $this->storedPasswordHash());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token no se gastó');
        $this->assertNothingWasSent();
    }

    /** @return array<string, array{?list<string>, list<string>}> */
    public static function incompleteBodies(): array
    {
        return [
            'solo la contraseña en el cuerpo' => [['rawPassword'], ['confirmation']],
            'petición sin cuerpo' => [null, ['confirmation', 'rawPassword']],
            'cuerpo JSON vacío' => [[], ['confirmation', 'rawPassword']],
            'cuerpo con otros campos' => [['otro'], ['confirmation', 'rawPassword']],
        ];
    }

    #[Test]
    public function a_body_with_the_token_but_without_the_new_password_is_incomplete(): void
    {
        $this->storeUser();
        $token = $this->storeRecoveryToken();

        $error = $this->failureOf($this->post(body: ['confirmation' => $token->tokenValue()->value()]));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['rawPassword']], $error->context());
        self::assertSame(FakePasswordHash::currentHashOf(self::OLD_PASSWORD), $this->storedPasswordHash());
        self::assertNotNull($this->tokens->findByTokenValue($token->tokenValue()), 'el token no se gastó');
        $this->assertNothingWasSent();
    }

    /** Con un token en cada sitio manda el del cuerpo: el bueno de la query no rescata al malo del cuerpo. */
    #[Test]
    public function the_token_of_the_query_string_is_ignored_even_when_the_body_carries_another(): void
    {
        $this->storeUser();
        $token = $this->storeRecoveryToken();

        $error = $this->failureOf($this->post(
            body: ['confirmation' => str_repeat('0a', 32), 'rawPassword' => self::NEW_PASSWORD],
            query: ['confirmation' => $token->tokenValue()->value()],
        ));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertSame(FakePasswordHash::currentHashOf(self::OLD_PASSWORD), $this->storedPasswordHash());
    }

    /** El controller no atrapa nada: el error del caso de uso sube tal cual al manejador del bootstrap. */
    #[Test]
    public function a_token_that_does_not_exist_goes_up_to_the_error_handler(): void
    {
        $this->storeUser();

        $error = $this->failureOf($this->post(body: [
            'confirmation' => str_repeat('0a', 32),
            'rawPassword' => self::NEW_PASSWORD,
        ]));

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertSame(FakePasswordHash::currentHashOf(self::OLD_PASSWORD), $this->storedPasswordHash());
        $this->assertNothingWasSent();
    }

    /**
     * @param ?array<string,mixed> $body
     * @param array<string,string> $query
     */
    private function post(?array $body, array $query = []): Request
    {
        return Request::reconstitute('POST', '/auth/reset-password', $body, $query, '203.0.113.7', null, 'Firefox');
    }

    /** Ejecuta el controller con esa petición y guarda lo que escribió, falle o no. */
    private function handle(Request $request): void
    {
        $controller = new ResetPasswordController(
            new ResetPassword(
                $this->tokens,
                $this->users,
                new FakePasswordHash(),
                new TransactionManagerSpy(),
                new InMemoryRefreshTokenRepository(),
            ),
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

    private function storeUser(): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString('ana@example.com'),
            Password::create(FakePasswordHash::currentHashOf(self::OLD_PASSWORD)),
            true,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    private function storedPasswordHash(): string
    {
        $user = $this->users->findById(UserId::fromString(self::USER_ID));
        self::assertNotNull($user);

        return $user->password()->value();
    }

    /** Un token de recuperación del usuario, guardado y sin caducar. */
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
