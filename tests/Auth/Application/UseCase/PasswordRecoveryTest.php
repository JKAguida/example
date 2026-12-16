<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\PasswordRecoveryRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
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
 * Pedir el correo para recuperar la contraseña. Si el email tiene cuenta, se guarda un token de
 * recuperación nuevo (el anterior deja de servir) y se avisa con el evento PasswordRecoveryRequested, del
 * que sale el correo con el enlace. Si no tiene cuenta, no pasa nada y no falla: la respuesta es la misma,
 * para no revelar qué emails están registrados. Por lo mismo, los límites de intentos (por ip y por dirección)
 * se cuentan antes de buscar la cuenta.
 */
#[CoversClass(PasswordRecovery::class)]
#[UsesClass(PasswordRecoveryRequestDTO::class)]
#[UsesClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(TooManyAttemptsException::class)]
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
final class PasswordRecoveryTest extends TestCase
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
    public function it_stores_a_recovery_token_for_the_user_inside_one_transaction(): void
    {
        $this->storeUser();

        $this->request(self::EMAIL);

        self::assertNotNull($this->storedRecoveryToken());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** El token del aviso es el que se guardó: de él sale el enlace del correo, y tiene que funcionar. */
    #[Test]
    public function it_announces_the_request_once_with_the_stored_token_and_only_after_the_commit(): void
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
        $this->storeUser();

        $this->request(self::EMAIL);

        self::assertCount(1, $events->dispatched());
        $event = $events->dispatched()[0];
        self::assertInstanceOf(PasswordRecoveryRequested::class, $event);
        self::assertSame(self::USER_ID, $event->userRequestId()->value());
        self::assertSame(self::EMAIL, $event->email()->value());
        self::assertSame('Ana', $event->userName()->value());
        $stored = $this->storedRecoveryToken();
        self::assertNotNull($stored);
        self::assertSame($stored->tokenValue()->value(), $event->tokenRecoveryValue()->value());
        self::assertSame(['begin', 'commit'], $events->transactionWhenDispatched);
    }

    #[Test]
    public function the_email_is_matched_ignoring_case(): void
    {
        $this->storeUser();

        $this->request('ANA@Example.COM');

        self::assertNotNull($this->storedRecoveryToken());
    }

    /** Pedir el correo otra vez deja sin efecto el enlace anterior: solo vale el último. */
    #[Test]
    public function a_new_request_replaces_the_previous_recovery_token(): void
    {
        $this->storeUser();
        $previous = $this->storeToken(TokenType::PasswordRecovery, self::USER_ID);

        $this->request(self::EMAIL);

        self::assertNull($this->tokens->findByTokenValue($previous->tokenValue()), 'el enlace anterior ya no debe servir');
        $current = $this->storedRecoveryToken();
        self::assertNotNull($current);
        self::assertNotSame($previous->tokenValue()->value(), $current->tokenValue()->value());
    }

    #[Test]
    public function it_leaves_the_confirmation_token_of_the_user_alone(): void
    {
        $this->storeUser();
        $confirmation = $this->storeToken(TokenType::EmailConfirmation, self::USER_ID);

        $this->request(self::EMAIL);

        self::assertNotNull($this->tokens->findByTokenValue($confirmation->tokenValue()));
    }

    #[Test]
    public function it_leaves_the_recovery_tokens_of_other_users_alone(): void
    {
        $this->storeUser();
        $ofSomeoneElse = $this->storeToken(TokenType::PasswordRecovery, self::OTHER_USER_ID);

        $this->request(self::EMAIL);

        self::assertNotNull($this->tokens->findByTokenValue($ofSomeoneElse->tokenValue()));
    }

    /** No se exige cuenta confirmada: quien recibe el correo ya demuestra que el email es suyo. */
    #[Test]
    public function an_unverified_account_can_also_ask_for_the_recovery(): void
    {
        $this->storeUser(verified: false);

        $this->request(self::EMAIL);

        self::assertNotNull($this->storedRecoveryToken());
        self::assertCount(1, $this->events->dispatched());
    }

    /** Misma respuesta que con un email que sí tiene cuenta: desde fuera no se distingue. */
    #[Test]
    public function an_email_without_account_does_nothing_and_does_not_fail(): void
    {
        $this->storeUser();

        $this->request('nadie@example.com');

        self::assertNull($this->storedRecoveryToken());
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function a_malformed_email_is_rejected_as_client_input(): void
    {
        $this->storeUser();

        $error = $this->failureOfRequest('ana.example.com');

        self::assertInstanceOf(InvalidInputException::class, $error);
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)), 'lo mal escrito no cuenta');
        self::assertSame([], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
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
        $this->storeUser();

        $error = $this->failureOfRequest(self::EMAIL);

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    /**
     * Deuda aceptada (correo síncrono dentro de la petición): si el correo no sale, la persona recibe un
     * error y el token queda guardado. Mientras el correo esté caído, ese error solo aparece con emails
     * que tienen cuenta, así que deja ver cuáles están registrados.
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
        $this->storeUser();

        $error = $this->failureOfRequest(self::EMAIL);

        self::assertSame('el servidor de correo no responde', $error->getMessage());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertNotNull($this->storedRecoveryToken());
    }

    /** Cada petición manda un correo: a partir de la cuarta no se toca nada, y el último enlace sigue sirviendo. */
    #[Test]
    public function the_fourth_request_for_an_address_is_rejected_and_touches_nothing(): void
    {
        $this->storeUser();
        $this->request(self::EMAIL);
        $this->request('ANA@Example.COM');
        $this->request(self::EMAIL);
        $lastToken = $this->storedRecoveryToken();
        self::assertNotNull($lastToken);

        // Desde otra ip: el cupo es de la dirección, no de quien lo pide.
        $error = $this->failureOfRequest(self::EMAIL, self::OTHER_IP);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame($lastToken->tokenValue()->value(), $this->storedRecoveryToken()?->tokenValue()->value());
        self::assertSame(['begin', 'commit', 'begin', 'commit', 'begin', 'commit'], $this->transaction->calls());
        self::assertCount(3, $this->events->dispatched());
    }

    /** Se cuenta antes de buscar la cuenta: si no, el rechazo diría qué emails están registrados. */
    #[Test]
    #[DataProvider('accountsAndNoAccount')]
    public function the_limit_is_reached_at_the_same_request_whether_the_email_has_an_account_or_not(string $email): void
    {
        $this->storeUser();

        for ($i = 1; $i <= 3; $i++) {
            $this->request($email);
        }

        self::assertInstanceOf(TooManyAttemptsException::class, $this->failureOfRequest($email));
    }

    /** @return iterable<string, array{string}> */
    public static function accountsAndNoAccount(): iterable
    {
        yield 'un email con cuenta' => [self::EMAIL];
        yield 'un email sin cuenta' => ['nadie@example.com'];
    }

    /**
     * La ip se cuenta primero: si no, una ip ya bloqueada seguiría gastando el cupo de direcciones ajenas y
     * dejaría a sus dueños sin poder pedir el correo.
     */
    #[Test]
    public function the_eleventh_request_from_an_ip_is_rejected_without_spending_the_quota_of_the_address(): void
    {
        $this->storeUser();
        for ($i = 1; $i <= 10; $i++) {
            $this->request("persona{$i}@example.com");
        }

        $error = $this->failureOfRequest(self::EMAIL);

        self::assertInstanceOf(TooManyAttemptsException::class, $error);
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::recoveryByEmail(Email::create(self::EMAIL))));
        self::assertNull($this->storedRecoveryToken());
        self::assertSame([], $this->events->dispatched());

        $this->request(self::EMAIL, self::OTHER_IP);
        self::assertNotNull($this->storedRecoveryToken(), 'desde otra ip se puede seguir pidiendo');
    }

    /** El contador por ip es el mismo para todos los correos; el de la dirección, propio de esta ruta. */
    #[Test]
    public function it_counts_in_the_shared_counter_of_the_ip_and_in_its_own_counter_of_the_address(): void
    {
        $this->request(self::EMAIL);

        $email = Email::create(self::EMAIL);
        self::assertSame(1, $this->limiter->attemptsOf(AuthAttemptLimits::emailsByIp(self::IP)));
        self::assertSame(1, $this->limiter->attemptsOf(AuthAttemptLimits::recoveryByEmail($email)));
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::confirmationByEmail($email)));
        self::assertSame(0, $this->limiter->attemptsOf(AuthAttemptLimits::registrationByEmail($email)));
    }

    private function request(string $email, string $ip = self::IP): void
    {
        $useCase = new PasswordRecovery($this->tokens, $this->users, $this->transaction, $this->events, $this->limiter);

        $useCase->passwordRecoveryRequest(new PasswordRecoveryRequestDTO($email, $ip));
    }

    private function failureOfRequest(string $email, string $ip = self::IP): \Throwable
    {
        try {
            $this->request($email, $ip);
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que la petición fallara');
    }

    private function storeUser(bool $verified = true): void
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

    private function storedRecoveryToken(): ?VerificationToken
    {
        return $this->tokens->findByTokenTypeAndUserId(TokenType::PasswordRecovery, UserId::fromString(self::USER_ID));
    }
}
