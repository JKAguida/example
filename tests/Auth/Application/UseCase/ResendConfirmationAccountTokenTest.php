<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\ResendConfirmationRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Application\UseCase\ResendConfirmationAccountToken;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Events\ConfirmationTokenResent;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Pedir otra vez el correo de confirmación de la cuenta. Solo hace algo si el email tiene una cuenta sin
 * confirmar: guarda un token de confirmación nuevo (el anterior deja de servir) y avisa con el evento
 * ConfirmationTokenResent, del que sale el correo. Si el email no tiene cuenta, o la cuenta ya está
 * confirmada, no pasa nada y no falla: la respuesta es la misma, para no revelar nada de la cuenta. Por lo
 * mismo, los límites de intentos (por ip y por dirección) se cuentan antes de buscarla.
 */
#[CoversClass(ResendConfirmationAccountToken::class)]
#[UsesClass(ResendConfirmationRequestDTO::class)]
#[UsesClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
#[UsesClass(User::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(ConfirmationTokenResent::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UUIDv7::class)]
final class ResendConfirmationAccountTokenTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER_USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const EMAIL = 'ana@example.com';
    private const IP = '203.0.113.7';
    private const OTHER_IP = '198.51.100.23';

    private InMemoryUserRepository $users;
    private InMemoryVerificationTokenRepository $tokens;
    private TransactionManagerSpy $transaction;
    private EventDispatcherSpy $events;
    private InMemoryAttemptLimiter $limiter;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->tokens = new InMemoryVerificationTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
        $this->limiter = new InMemoryAttemptLimiter();
    }

    #[Test]
    public function an_unverified_account_gets_a_new_confirmation_token_inside_one_transaction(): void
    {
        $this->storeUser(verified: false);

        $this->resend(self::EMAIL);

        self::assertNotNull($this->storedConfirmationToken());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** El token del aviso es el que se guardó: de él sale el enlace del correo, y tiene que funcionar. */
    #[Test]
    public function it_announces_the_resend_once_with_the_stored_token_and_only_after_the_commit(): void
    {
        $events = new class($this->transaction) extends EventDispatcherSpy {
            /** @var list<string> */
            public array $transactionWhenDispatched = [];

            public function __construct(private readonly TransactionManagerSpy $transaction)
            {
            }

            public function dispatch(DomainEventInterface $event): void
            {
                $this->transactionWhenDispatched = $this->transaction->calls();
                parent::dispatch($event);
            }
        };
        $this->events = $events;
        $this->storeUser(verified: false);

        $this->resend(self::EMAIL);

        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(ConfirmationTokenResent::class, $event);
        self::assertSame(self::USER_ID, $event->userRequestId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame('Ana', $event->userName()->value());
        $stored = $this->storedConfirmationToken();
        self::assertNotNull($stored);
        self::assertSame($stored->tokenValue()->value(), $event->tokenValue()->value());
        self::assertSame(['begin', 'commit'], $events->transactionWhenDispatched);
    }

    #[Test]
    public function the_email_is_matched_ignoring_case(): void
    {
        $this->storeUser(verified: false);

        $this->resend('ANA@Example.COM');

        self::assertNotNull($this->storedConfirmationToken());
    }

    /** Pedir el correo otra vez deja sin efecto el enlace anterior: solo vale el último. */
    #[Test]
    public function the_new_token_replaces_the_previous_confirmation_token(): void
    {
        $this->storeUser(verified: false);
        $previous = $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $this->resend(self::EMAIL);

        self::assertNull($this->tokens->findByTokenValue($previous->tokenValue()), 'el enlace anterior ya no debe servir');
        $current = $this->storedConfirmationToken();
        self::assertNotNull($current);
        self::assertNotSame($previous->tokenValue()->value(), $current->tokenValue()->value());
    }

    #[Test]
    public function it_leaves_the_recovery_token_of_the_user_alone(): void
    {
        $this->storeUser(verified: false);
        $recovery = $this->storeToken(TokenType::PasswordRecovery, self::USER_ID);

        $this->resend(self::EMAIL);

        self::assertNotNull($this->tokens->findByTokenValue($recovery->tokenValue()));
    }

    #[Test]
    public function it_leaves_the_confirmation_tokens_of_other_users_alone(): void
    {
        $this->storeUser(verified: false);
        $ofSomeoneElse = $this->storeToken(TokenType::EmailConfirmation, self::OTHER_USER_ID);

        $this->resend(self::EMAIL);

        self::assertNotNull($this->tokens->findByTokenValue($ofSomeoneElse->tokenValue()));
    }

    /** Misma respuesta que con una cuenta sin confirmar: desde fuera no se sabe en qué estado está. */
    #[Test]
    public function an_account_already_confirmed_does_nothing_and_does_not_fail(): void
    {
        $this->storeUser(verified: true);

        $this->resend(self::EMAIL);

        $this->assertNothingWasTouched();
    }

    /** Misma respuesta que con un email que sí tiene cuenta: desde fuera no se distingue. */
    #[Test]
    public function an_email_without_account_does_nothing_and_does_not_fail(): void
    {
        $this->storeUser(verified: false);

        $this->resend('nadie@example.com');

        $this->assertNothingWasTouched();
    }

    #[Test]
    public function a_malformed_email_is_rejected_as_client_input(): void
    {
        $this->storeUser(verified: false);

        $error = $this->failureOfResend('ana.example.com');

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)), 'lo mal escrito no cuenta');
        $this->assertNothingWasTouched();
    }

    /** Sin token guardado no hay enlace que mandar: se pide rollback, el error sale y no se avisa. */
    #[Test]
    public function if_the_token_cannot_be_saved_it_is_rolled_back_and_nothing_is_announced(): void
    {
        $this->tokens = new class extends InMemoryVerificationTokenRepository {
            public function save(VerificationToken $data): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->storeUser(verified: false);

        $error = $this->failureOfResend(self::EMAIL);

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Deuda aceptada (correo síncrono dentro de la petición): si el correo no sale, la persona recibe un
     * error y el token queda guardado. Mientras el correo esté caído, ese error solo aparece con cuentas
     * sin confirmar, así que deja ver cuáles lo están.
     */
    #[Test]
    public function if_the_announcement_fails_the_error_goes_out_and_the_token_stays_stored(): void
    {
        $this->events = new class extends EventDispatcherSpy {
            public function dispatch(DomainEventInterface $event): void
            {
                throw new RuntimeException('el servidor de correo no responde');
            }
        };
        $this->storeUser(verified: false);

        $error = $this->failureOfResend(self::EMAIL);

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertNotNull($this->storedConfirmationToken());
    }

    /**
     * begin() va antes del try. Dentro, un fallo al abrir la transacción acabaría en el rollback del catch,
     * que también falla porque no hay transacción abierta (así responde PDO), y ese segundo error taparía
     * en el log la causa real.
     */
    #[Test]
    public function if_the_transaction_cannot_be_opened_that_error_goes_out_and_not_the_one_of_the_rollback(): void
    {
        $databaseDown = new class implements TransactionManagerInterface {
            public function begin(): void
            {
                throw new RuntimeException('la base no responde');
            }

            public function beginReadingLatest(): void
            {
                $this->begin();
            }

            public function commit(): void
            {
            }

            public function rollback(): void
            {
                throw new RuntimeException('There is no active transaction');
            }
        };
        $this->storeUser(verified: false);
        $useCase = new ResendConfirmationAccountToken($this->users, $this->tokens, $databaseDown, $this->events, $this->limiter);

        $error = null;
        try {
            $useCase->execute(new ResendConfirmationRequestDTO(self::EMAIL, self::IP));
        } catch (\Throwable $e) {
            $error = $e;
        }

        self::assertNotNull($error, 'Se esperaba que el reenvío fallara');
        self::assertSame('la base no responde', $error->getMessage());
        self::assertNull($this->storedConfirmationToken());
        self::assertSame([], $this->events->dispatched());
    }

    /** Cada petición manda un correo: a partir de la cuarta no se toca nada, y el último enlace sigue sirviendo. */
    #[Test]
    public function the_fourth_request_for_an_address_is_rejected_and_touches_nothing(): void
    {
        $this->storeUser(verified: false);
        $this->resend(self::EMAIL);
        $this->resend('ANA@Example.COM');
        $this->resend(self::EMAIL);
        $lastToken = $this->storedConfirmationToken();
        self::assertNotNull($lastToken);

        // Desde otra ip: el cupo es de la dirección, no de quien lo pide.
        $error = $this->failureOfResend(self::EMAIL, self::OTHER_IP);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame($lastToken->tokenValue()->value(), $this->storedConfirmationToken()?->tokenValue()->value());
        self::assertSame(['begin', 'commit', 'begin', 'commit', 'begin', 'commit'], $this->transaction->calls());
        self::assertCount(3, $this->events->dispatched());
    }

    /** Se cuenta antes de buscar la cuenta: si no, el rechazo diría qué emails la tienen sin confirmar. */
    #[Test]
    #[DataProvider('statesOfTheAccount')]
    public function the_limit_is_reached_at_the_same_request_whatever_the_state_of_the_account(string $email, bool $verified): void
    {
        $this->storeUser($verified);

        for ($i = 1; $i <= 3; $i++) {
            $this->resend($email);
        }

        self::assertInstanceOf(TooManyAttemptsException::class, $this->failureOfResend($email));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function statesOfTheAccount(): iterable
    {
        yield 'una cuenta sin confirmar' => [self::EMAIL, false];
        yield 'una cuenta ya confirmada' => [self::EMAIL, true];
        yield 'un email sin cuenta' => ['nadie@example.com', false];
    }

    /**
     * La ip se cuenta primero: si no, una ip ya bloqueada seguiría gastando el cupo de direcciones ajenas y
     * dejaría a sus dueños sin poder pedir el correo.
     */
    #[Test]
    public function the_eleventh_request_from_an_ip_is_rejected_without_spending_the_quota_of_the_address(): void
    {
        $this->storeUser(verified: false);
        for ($i = 1; $i <= 10; $i++) {
            $this->resend("persona{$i}@example.com");
        }

        $error = $this->failureOfResend(self::EMAIL);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::confirmationByEmail(Email::create(self::EMAIL))));
        self::assertNull($this->storedConfirmationToken());
        self::assertSame([], $this->events->dispatched());

        $this->resend(self::EMAIL, self::OTHER_IP);
        self::assertNotNull($this->storedConfirmationToken(), 'desde otra ip se puede seguir pidiendo');
    }

    /** El contador por ip es el mismo para todos los correos; el de la dirección, propio de esta ruta. */
    #[Test]
    public function it_counts_in_the_shared_counter_of_the_ip_and_in_its_own_counter_of_the_address(): void
    {
        $this->resend(self::EMAIL);

        $email = Email::create(self::EMAIL);
        self::assertSame(1, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)));
        self::assertSame(1, $this->limiter->attemptsOf(AuthAttemptLimits::confirmationByEmail($email)));
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::recoveryByEmail($email)));
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::registrationByEmail($email)));
    }

    private function resend(string $email, string $ip = self::IP): void
    {
        $useCase = new ResendConfirmationAccountToken($this->users, $this->tokens, $this->transaction, $this->events, $this->limiter);

        $useCase->execute(new ResendConfirmationRequestDTO($email, $ip));
    }

    private function failureOfResend(string $email, string $ip = self::IP): \Throwable
    {
        try {
            $this->resend($email, $ip);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el reenvío fallara');
    }

    private function assertNothingWasTouched(): void
    {
        self::assertNull($this->storedConfirmationToken());
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    private function storeUser(bool $verified): void
    {
        $this->users->save(User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString(self::EMAIL),
            Password::create(FakePasswordHash::currentHashOf('una contraseña de ejemplo')),
            $verified,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
    }

    /** Un token ya guardado, vigente, del tipo y del usuario que se pidan. */
    private function storeToken(TokenType $type, string $userId): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString($userId),
        );
        $this->tokens->save($token);

        return $token;
    }

    private function storedConfirmationToken(): ?VerificationToken
    {
        return $this->tokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, UserId::fromString(self::USER_ID));
    }
}
