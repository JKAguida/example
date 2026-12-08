<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\PasswordRecovery;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\PasswordRecoveryRequested;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Infrastructure\Controllers\PasswordRecoveryController;
use App\Shared\Domain\Exception\InvalidInputException;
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
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * `POST /auth/request-new-password`. El controller es un adaptador primario: comprueba que el cuerpo trae
 * `email`, se lo pasa al caso de uso y responde siempre lo mismo, tenga cuenta ese email o no. No atrapa
 * nada: si el caso de uso falla, la excepción sube tal cual y la respuesta de error la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria. Que recibió bien el email se comprueba
 * por su efecto (el token de recuperación guardado y el aviso del que sale el correo), no porque se le haya
 * llamado.
 */
#[CoversClass(PasswordRecoveryController::class)]
#[UsesClass(PasswordRecovery::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(PasswordRecoveryRequested::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
final class PasswordRecoveryControllerTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const ANAS_EMAIL = 'ana@example.com';
    private const BETOS_EMAIL = 'beto@example.com';

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private EventDispatcherSpy $events;

    /** Dos cuentas, para comprobar que el token es de la del email recibido y no de otra. */
    protected function setUp(): void
    {
        // El status es estado global del proceso: cada test parte del 200 de una petición recién llegada.
        http_response_code(200);
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->events = new EventDispatcherSpy();
        $this->storeUser(self::ANA, 'Ana', self::ANAS_EMAIL);
        $this->storeUser(self::BETO, 'Beto', self::BETOS_EMAIL);
    }

    /** El status que deja el controller es estado global del proceso: no se le deja puesto a la clase siguiente. */
    protected function tearDown(): void
    {
        http_response_code(200);
    }

    #[Test]
    public function it_answers_200_and_the_account_of_that_email_gets_a_recovery_token(): void
    {
        $envelope = $this->responseTo($this->request(['email' => self::ANAS_EMAIL]));

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Se ha enviado un email para continuar el proceso', $envelope['msg']);
        self::assertNull($envelope['data']);
        self::assertNull($envelope['metadata']);

        $token = $this->recoveryTokenOf(self::ANA);
        self::assertNotNull($token, 'la cuenta del email recibido debe tener su token de recuperación');
        self::assertNull($this->recoveryTokenOf(self::BETO), 'la otra cuenta no pidió nada');

        // El aviso del que sale el correo: una sola vez, a ese email y con el token guardado.
        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(PasswordRecoveryRequested::class, $event);
        self::assertSame(self::ANAS_EMAIL, $event->email()->value());
        self::assertSame($token->tokenValue()->value(), $event->tokenRecoveryValue()->value());
    }

    /**
     * Desde fuera no se debe poder saber si un email está registrado: la respuesta es la misma, aunque sin
     * cuenta no se guarde ningún token ni se mande ningún correo.
     */
    #[Test]
    public function an_email_without_account_gets_exactly_the_same_answer(): void
    {
        $withoutAccount = $this->responseTo($this->request(['email' => 'nadie@example.com']));
        self::assertSame(200, http_response_code());
        self::assertSame([], $this->events->dispatched(), 'sin cuenta no se manda ningún correo');

        $withAccount = $this->responseTo($this->request(['email' => self::ANAS_EMAIL]));

        self::assertSame($withAccount, $withoutAccount);
    }

    /** @param ?array<string, mixed> $body */
    #[Test]
    #[DataProvider('bodiesWithoutTheEmail')]
    public function a_body_without_the_email_is_rejected_naming_it(?array $body): void
    {
        $error = $this->failureOf($this->request($body));

        self::assertInstanceOf(IncompletePayloadException::class, $error);
        self::assertSame(['missingFields' => ['email']], $error->context());
        self::assertSame([], $this->events->dispatched());
    }

    /** @return iterable<string, array{?array<string, mixed>}> */
    public static function bodiesWithoutTheEmail(): iterable
    {
        yield 'sin cuerpo' => [null];
        yield 'un objeto JSON vacío' => [[]];
        yield 'con otro campo en su lugar' => [['correo' => self::ANAS_EMAIL]];
    }

    /** Sin try/catch en el controller: la excepción del caso de uso es la que llega al handler (400 INVALID_INPUT). */
    #[Test]
    public function a_malformed_email_comes_out_as_the_exception_of_the_use_case(): void
    {
        $error = $this->failureOf($this->request(['email' => 'ana.example.com']));

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame([], $this->events->dispatched());
    }

    /** @param ?array<string, mixed> $body */
    private function request(?array $body): Request
    {
        return Request::reconstitute('POST', '/auth/request-new-password', $body, null, '203.0.113.7', null, 'Firefox');
    }

    private function controller(Request $request): PasswordRecoveryController
    {
        $passwordRecovery = new PasswordRecovery($this->tokens, $this->users, new TransactionManagerSpy(), $this->events);

        return new PasswordRecoveryController($passwordRecovery, $request);
    }

    /**
     * Ejecuta el controller y devuelve el sobre JSON que envió (Response::send() lo escribe con echo).
     *
     * @return array<mixed>
     */
    private function responseTo(Request $request): array
    {
        ob_start();
        try {
            $this->controller($request)->execute();
            $sent = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $envelope = json_decode($sent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return $envelope;
    }

    /** La excepción con la que falla el controller, que además no debe haber respondido nada antes de fallar. */
    private function failureOf(Request $request): \Throwable
    {
        ob_start();
        try {
            $this->controller($request)->execute();
        } catch (\Throwable $e) {
            self::assertSame('', ob_get_contents(), 'un controller que falla no responde: la respuesta la arma el handler');

            return $e;
        } finally {
            ob_end_clean();
        }

        self::fail('Se esperaba que el controller fallara');
    }

    private function storeUser(string $userId, string $name, string $email): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString($userId),
            UserName::fromString($name),
            LastName::fromString('López'),
            Email::fromString($email),
            Password::create(FakePasswordHash::currentHashOf('una contraseña de ejemplo')),
            true,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    private function recoveryTokenOf(string $userId): ?VerificationToken
    {
        return $this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, UserId::fromString($userId));
    }
}
