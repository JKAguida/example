<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\UseCase\Refresh;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Renovar la sesión con la cookie del refresh token, sin pedir la contraseña. Hace rotación: se crea una
 * sesión nueva, la cookie pasa a llevar su secreto y la vieja se queda guardada, marcada como usada.
 *
 * La marca sirve para detectar la reutilización. Un refresh token ya usado que vuelve a presentarse quiere
 * decir que lo tienen dos (su dueño y quien lo robó), y no se sabe cuál de los dos renovó primero: se cierran
 * todas las sesiones del usuario. Es estricto, sin margen: dos pestañas que renuevan a la vez con la misma
 * cookie, o una respuesta que se pierde por la red, también lo provocan.
 */
#[CoversClass(Refresh::class)]
#[UsesClass(LoginResponseDTO::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class RefreshTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER_USER_ID = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const COOKIE = 'refreshTokenJKApp';
    private const OLD_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/139.0';
    private const OLD_IP = '203.0.113.7';
    private const NEW_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const NEW_IP = '198.51.100.20';

    private InMemoryRefreshTokenRepository $sessions;
    private TransactionManagerSpy $transaction;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->cookies = new CookieManagerSpy();
    }

    #[Test]
    public function a_live_session_returns_a_new_access_token_for_its_user(): void
    {
        $this->browserSendsSession($this->storeSession('+3 days'));

        $response = $this->refresh();

        self::assertSame(FakeTokenGenerator::tokenFor(self::USER_ID), $response->accessToken());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** La sesión nueva es del mismo usuario pero lleva el navegador y la ip de esta petición. */
    #[Test]
    public function the_session_is_rotated_into_a_new_one_with_a_new_cookie(): void
    {
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);

        $before = time();
        $this->refresh();
        $after = time();

        self::assertCount(1, $this->cookies->sets());
        $cookie = $this->cookies->sets()[0];
        self::assertSame(self::COOKIE, $cookie['key']);
        self::assertNotSame($old->tokenValue()->value(), $cookie['value']);
        self::assertTrue($cookie['options']['httpOnly']);
        self::assertTrue($cookie['options']['secure']);
        self::assertSame('Lax', $cookie['options']['sameSite']);
        self::assertGreaterThanOrEqual($before + 7 * 24 * 60 * 60, $cookie['options']['expires']);
        self::assertLessThanOrEqual($after + 7 * 24 * 60 * 60, $cookie['options']['expires']);

        $new = $this->sessions->findByTokenValue(TokenValue::fromString($cookie['value']));
        self::assertNotNull($new, 'la cookie lleva el secreto de la sesión nueva');
        self::assertSame(self::USER_ID, $new->userId()->value());
        self::assertSame(self::NEW_USER_AGENT, $new->userAgent());
        self::assertSame(self::NEW_IP, $new->ip());
        self::assertFalse($new->wasRotated());
        self::assertSame(1, $this->sessions->liveCount(), 'solo se puede renovar con la sesión nueva');
    }

    /**
     * La sesión vieja ya no se borra: se queda guardada con la fecha en que se usó, y por lo demás igual que
     * estaba. Sin ella no habría forma de reconocer ese refresh token si alguien lo presenta otra vez.
     */
    #[Test]
    public function the_old_session_stays_stored_and_marked_with_when_it_was_used(): void
    {
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);

        $before = new DateTimeImmutable();
        $this->refresh();
        $after = new DateTimeImmutable();

        $stored = $this->sessions->findByTokenValue($old->tokenValue());
        self::assertNotNull($stored, 'la sesión vieja sigue guardada');
        self::assertTrue($stored->wasRotated());
        self::assertGreaterThanOrEqual($before, $stored->rotatedAt());
        self::assertLessThanOrEqual($after, $stored->rotatedAt());
        self::assertTrue($stored->tokenId()->equals($old->tokenId()));
        self::assertSame(self::OLD_USER_AGENT, $stored->userAgent());
        self::assertSame(self::OLD_IP, $stored->ip());
        self::assertSame(2, $this->sessions->count(), 'la vieja marcada y la nueva');
    }

    /** Es el objetivo de la rotación: quien guardó la cookie vieja (o la robó) ya no puede renovar con ella. */
    #[Test]
    public function a_refresh_token_that_was_already_used_does_not_work_again(): void
    {
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);
        $this->refresh();

        $this->browserSendsSession($old);

        $this->refreshExpecting(InvalidTokenException::class);
        self::assertCount(1, $this->cookies->sets(), 'la única cookie puesta es la de la primera renovación');
    }

    /**
     * La reutilización: el mismo refresh token llega dos veces. No se sabe si el primero en renovar fue el
     * dueño o el ladrón, así que se cierra todo: la sesión que salió de esa renovación y las de los demás
     * navegadores del usuario. La cookie que trajo esta petición se borra.
     */
    #[Test]
    public function presenting_a_used_refresh_token_closes_every_session_of_the_user(): void
    {
        $stolen = $this->storeSession('+3 days');
        $otherDevice = $this->storeSession('+5 days');
        $this->browserSendsSession($stolen);
        $this->refresh();
        $renewed = TokenValue::fromString($this->cookies->sets()[0]['value']);

        $this->browserSendsSession($stolen);
        $this->refreshExpecting(InvalidTokenException::class);

        self::assertNull($this->sessions->findByTokenValue($renewed), 'la sesión que salió del token repetido');
        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()), 'la de otro navegador');
        self::assertSame(0, $this->sessions->count());
        self::assertNull($this->cookies->get(self::COOKIE), 'la cookie se borra');
    }

    /** Quien renovó primero con el token repetido se quedó con una cookie nueva: tampoco le sirve ya. */
    #[Test]
    public function the_session_renewed_from_a_reused_token_stops_working_too(): void
    {
        $stolen = $this->storeSession('+3 days');
        $this->browserSendsSession($stolen);
        $this->refresh();
        $renewed = $this->cookies->sets()[0]['value'];
        $this->browserSendsSession($stolen);
        $this->refreshExpecting(InvalidTokenException::class);

        $this->cookies->browserSends(self::COOKIE, $renewed);

        $this->refreshExpecting(InvalidTokenException::class);
        self::assertCount(1, $this->cookies->sets());
    }

    #[Test]
    public function a_reused_refresh_token_does_not_close_the_sessions_of_other_users(): void
    {
        $stolen = $this->storeSession('+3 days');
        $someoneElse = $this->storeSession('+3 days', userId: self::OTHER_USER_ID);
        $this->browserSendsSession($stolen);
        $this->refresh();

        $this->browserSendsSession($stolen);
        $this->refreshExpecting(InvalidTokenException::class);

        self::assertNotNull($this->sessions->findByTokenValue($someoneElse->tokenValue()));
        self::assertSame(1, $this->sessions->count());
    }

    /**
     * "Ya usado" se mira antes que "caducado". Un token usado y además caducado sale como reutilización
     * (TOKEN_INVALID y todas las sesiones cerradas), no como TOKEN_EXPIRED.
     */
    #[Test]
    public function a_used_refresh_token_counts_as_reuse_even_if_it_has_also_expired(): void
    {
        $usedAndExpired = $this->storeSession('-1 minute', rotatedRelativeToNow: '-2 hours');
        $otherDevice = $this->storeSession('+5 days');
        $this->browserSendsSession($usedAndExpired);

        $this->refreshExpecting(InvalidTokenException::class);

        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertSame(0, $this->sessions->count());
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /**
     * El cliente ve el TOKEN_INVALID de siempre. El detalle va en el mensaje de la excepción, que es lo que
     * llega al log: de quién eran las sesiones, sin copiar el secreto de ningún refresh token.
     */
    #[Test]
    public function the_reuse_is_described_for_the_log_without_copying_any_token_value(): void
    {
        $stolen = $this->storeSession('+3 days');
        $this->browserSendsSession($stolen);
        $this->refresh();
        $renewed = $this->cookies->sets()[0]['value'];

        $this->browserSendsSession($stolen);
        $error = $this->failureOfRefresh();

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertStringContainsString('reutilizado', $error->getMessage());
        self::assertStringContainsString(self::USER_ID, $error->getMessage());
        self::assertStringNotContainsString($stolen->tokenValue()->value(), $error->getMessage());
        self::assertStringNotContainsString($renewed, $error->getMessage());
    }

    /**
     * La cookie se borra después de cerrar las sesiones, como en LogoutAll. Si cerrarlas falla, la cookie se
     * queda y el siguiente intento vuelve a detectar la reutilización.
     */
    #[Test]
    public function if_the_sessions_cannot_be_closed_on_a_reuse_the_cookie_stays_for_the_next_try(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function deleteAll(UserId $userId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $used = $this->storeSession('+3 days', rotatedRelativeToNow: '-1 hour');
        $this->browserSendsSession($used);

        $error = $this->failureOfRefresh();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame($used->tokenValue()->value(), $this->cookies->get(self::COOKIE));
    }

    /**
     * Las sesiones usadas ya no se borran al renovar, así que la tabla crecería sin fin. Cada renovación
     * borra las del usuario que ya caducaron (usadas o no): con una caducada no se puede hacer nada.
     */
    #[Test]
    public function renewing_removes_the_expired_sessions_of_the_user(): void
    {
        $expired = $this->storeSession('-1 minute');
        $usedAndExpired = $this->storeSession('-1 day', rotatedRelativeToNow: '-8 days');
        $this->browserSendsSession($this->storeSession('+3 days'));

        $this->refresh();

        self::assertNull($this->sessions->findByTokenValue($expired->tokenValue()));
        self::assertNull($this->sessions->findByTokenValue($usedAndExpired->tokenValue()));
        self::assertSame(2, $this->sessions->count(), 'la que se acaba de usar y la nueva');
    }

    /** La limpieza no toca lo que sigue vigente (usado o no) ni las sesiones de otros usuarios. */
    #[Test]
    public function renewing_keeps_the_sessions_that_have_not_expired_and_those_of_other_users(): void
    {
        $otherDevice = $this->storeSession('+1 minute');
        $usedNotExpired = $this->storeSession('+1 minute', rotatedRelativeToNow: '-1 hour');
        $someoneElsesExpired = $this->storeSession('-1 minute', userId: self::OTHER_USER_ID);
        $this->browserSendsSession($this->storeSession('+3 days'));

        $this->refresh();

        self::assertNotNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertNotNull($this->sessions->findByTokenValue($usedNotExpired->tokenValue()));
        self::assertNotNull($this->sessions->findByTokenValue($someoneElsesExpired->tokenValue()));
        self::assertSame(5, $this->sessions->count());
    }

    #[Test]
    public function without_the_cookie_there_is_no_session_to_renew(): void
    {
        $this->storeSession('+3 days');

        $this->refreshExpecting(InvalidTokenException::class);

        $this->assertNothingWasTouched();
    }

    #[Test]
    public function a_cookie_with_an_unknown_token_is_rejected(): void
    {
        $this->storeSession('+3 days');
        $this->cookies->browserSends(self::COOKIE, str_repeat('0a', 32));

        $this->refreshExpecting(InvalidTokenException::class);

        $this->assertNothingWasTouched();
    }

    #[Test]
    public function an_expired_session_cannot_be_renewed(): void
    {
        $this->browserSendsSession($this->storeSession('-1 minute'));

        $this->refreshExpecting(TokenExpiredException::class);

        $this->assertNothingWasTouched();
    }

    /**
     * Guardar la sesión nueva, marcar la vieja y borrar las caducadas van en la misma transacción. Si
     * cualquiera de los tres pasos falla, se pide rollback, el error sale y la cookie no cambia.
     */
    #[Test]
    #[DataProvider('stepsOfTheRotation')]
    public function if_a_step_of_the_rotation_fails_the_transaction_is_rolled_back(string $failingStep): void
    {
        $sessions = new class extends InMemoryRefreshTokenRepository {
            public string $failAt = '';

            public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at): bool
            {
                if ($this->failAt === 'marcar la vieja') {
                    throw new RuntimeException('la base no responde');
                }

                return parent::markAsRotated($tokenId, $at);
            }

            public function save(RefreshToken $refreshToken): void
            {
                if ($this->failAt === 'guardar la nueva') {
                    throw new RuntimeException('la base no responde');
                }
                parent::save($refreshToken);
            }

            public function deleteExpired(UserId $userId, DateTimeImmutable $now): void
            {
                if ($this->failAt === 'borrar las caducadas') {
                    throw new RuntimeException('la base no responde');
                }
                parent::deleteExpired($userId, $now);
            }
        };
        $this->sessions = $sessions;
        $this->browserSendsSession($this->storeSession('+3 days'));
        $sessions->failAt = $failingStep;

        $error = $this->failureOfRefresh();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->cookies->sets());
    }

    /** @return array<string, array{string}> */
    public static function stepsOfTheRotation(): array
    {
        return [
            'no se puede guardar la sesión nueva' => ['guardar la nueva'],
            'no se puede marcar la sesión vieja' => ['marcar la vieja'],
            'no se pueden borrar las sesiones caducadas' => ['borrar las caducadas'],
        ];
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
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);
        $useCase = new Refresh($this->sessions, new FakeTokenGenerator(), $databaseDown, $this->cookies);

        $error = null;
        try {
            $useCase->refresh(self::NEW_USER_AGENT, self::NEW_IP);
        } catch (\Throwable $e) {
            $error = $e;
        }

        self::assertNotNull($error, 'Se esperaba que el refresh fallara');
        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(1, $this->sessions->count());
        self::assertFalse($this->sessions->findByTokenValue($old->tokenValue())?->wasRotated());
        self::assertSame([], $this->cookies->sets());
    }

    /** La cookie es un efecto que no se puede deshacer: sale cuando la transacción ya está confirmada. */
    #[Test]
    public function the_new_cookie_is_sent_only_after_the_commit(): void
    {
        $cookies = new class($this->transaction) extends CookieManagerSpy {
            /** @var list<string> */
            public array $transactionWhenSet = [];

            public function __construct(private readonly TransactionManagerSpy $transaction)
            {
            }

            public function set(string $key, string $value, array $options): void
            {
                $this->transactionWhenSet = $this->transaction->calls();
                parent::set($key, $value, $options);
            }
        };
        $this->cookies = $cookies;
        $this->browserSendsSession($this->storeSession('+3 days'));

        $this->refresh();

        self::assertSame(['begin', 'commit'], $cookies->transactionWhenSet);
    }

    /**
     * Si la cookie nueva no se puede poner, la sesión nueva no le llegaría a nadie: se borra y el error sale.
     * La vieja también se borra. El navegador se quedó con ella y ya está marcada como usada: si siguiera
     * guardada, su siguiente intento contaría como reutilización y un fallo del servidor cerraría las
     * sesiones de todos los navegadores. Borrada, ese intento sale como "no existe": la persona vuelve a
     * iniciar sesión en este navegador, igual que antes de existir la marca, y los demás siguen abiertos.
     */
    #[Test]
    public function if_the_new_cookie_cannot_be_set_this_browser_loses_its_session_and_the_others_stay_open(): void
    {
        $this->cookies = new class extends CookieManagerSpy {
            public function set(string $key, string $value, array $options): void
            {
                throw new RuntimeException('las cabeceras ya se enviaron');
            }
        };
        $otherDevice = $this->storeSession('+5 days');
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);

        $error = $this->failureOfRefresh();

        self::assertSame('las cabeceras ya se enviaron', $error->getMessage());
        self::assertNull($this->sessions->findByTokenValue($old->tokenValue()), 'la vieja se borra');
        self::assertSame(1, $this->sessions->count(), 'la nueva tampoco queda: solo la del otro navegador');

        // El navegador sigue mandando la cookie vieja. No es una reutilización: nadie más renovó con ella.
        $this->refreshExpecting(InvalidTokenException::class);

        $stillOpen = $this->sessions->findByTokenValue($otherDevice->tokenValue());
        self::assertNotNull($stillOpen, 'la sesión del otro navegador sigue abierta');
        self::assertFalse($stillOpen->wasRotated());
    }

    /**
     * En esa limpieza la sesión vieja se borra primero, porque es la que evita el cierre de todas las
     * sesiones. Si la limpieza se rompe a la mitad, queda guardada la sesión nueva, que nadie puede usar (su
     * secreto no salió del servidor), y el siguiente intento del navegador sigue sin contar como reutilización.
     */
    #[Test]
    public function if_that_cleanup_breaks_halfway_the_old_session_is_already_gone(): void
    {
        $this->cookies = new class extends CookieManagerSpy {
            public function set(string $key, string $value, array $options): void
            {
                throw new RuntimeException('las cabeceras ya se enviaron');
            }
        };
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            private int $deletes = 0;

            public function delete(TokenId $tokenId): void
            {
                if (++$this->deletes === 2) {
                    throw new RuntimeException('la base no responde');
                }
                parent::delete($tokenId);
            }
        };
        $otherDevice = $this->storeSession('+5 days');
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);

        $this->failureOfRefresh();

        self::assertNull($this->sessions->findByTokenValue($old->tokenValue()), 'la vieja se borró antes del fallo');

        $this->refreshExpecting(InvalidTokenException::class);

        self::assertNotNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
    }

    /**
     * Dos peticiones a la vez con el mismo token: las dos lo leen sin usar, pero solo una consigue marcarlo
     * (markAsRotated() es atómico). La que llega tarde es una reutilización como cualquier otra: se cierran
     * todas las sesiones del usuario, también la que acaba de abrir la otra petición, y no se crea ninguna.
     * Aquí la "otra petición" es una subclase del fake que marca la sesión justo antes que esta.
     */
    #[Test]
    public function if_another_request_renews_with_the_same_token_at_the_same_time_every_session_is_closed(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at): bool
            {
                parent::markAsRotated($tokenId, $at);

                return parent::markAsRotated($tokenId, $at);
            }
        };
        $session = $this->storeSession('+3 days');
        $otherDevice = $this->storeSession('+5 days');
        $this->browserSendsSession($session);

        $error = $this->failureOfRefresh();

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertStringNotContainsString($session->tokenValue()->value(), $error->getMessage());
        self::assertSame(0, $this->sessions->count(), 'ni la vieja, ni una nueva, ni la del otro navegador');
        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertSame([], $this->cookies->sets(), 'no se manda ninguna cookie nueva');
        self::assertNull($this->cookies->get(self::COOKIE), 'la cookie se borra');
    }

    /**
     * Si otra petición se adelanta, esta no escribe nada: ni sesión nueva ni limpieza. Se ve cuando cerrar
     * las sesiones falla después: no queda ninguna sesión nueva guardada, solo las que ya había.
     */
    #[Test]
    public function the_request_that_arrives_late_writes_no_new_session_even_if_closing_the_others_fails(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at): bool
            {
                parent::markAsRotated($tokenId, $at);

                return parent::markAsRotated($tokenId, $at);
            }

            public function deleteAll(UserId $userId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $this->browserSendsSession($this->storeSession('+3 days'));

        $error = $this->failureOfRefresh();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(1, $this->sessions->count(), 'solo la sesión que ya había');
        self::assertSame([], $this->cookies->sets());
    }

    /**
     * Un logout-all que cierra las sesiones mientras esta petición renueva: la sesión ya no está cuando se
     * intenta marcar. No se abre una sesión nueva que sobreviva al logout-all.
     */
    #[Test]
    public function if_the_session_is_closed_while_it_is_being_renewed_no_new_session_survives(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at): bool
            {
                $this->delete($tokenId);

                return parent::markAsRotated($tokenId, $at);
            }
        };
        $this->browserSendsSession($this->storeSession('+3 days'));

        $this->refreshExpecting(InvalidTokenException::class);

        self::assertSame(0, $this->sessions->count());
        self::assertSame([], $this->cookies->sets());
    }

    private function refresh(): LoginResponseDTO
    {
        $useCase = new Refresh($this->sessions, new FakeTokenGenerator(), $this->transaction, $this->cookies);

        return $useCase->refresh(self::NEW_USER_AGENT, self::NEW_IP);
    }

    private function failureOfRefresh(): \Throwable
    {
        try {
            $this->refresh();
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el refresh fallara');
    }

    /** @param class-string<\Throwable> $expected */
    private function refreshExpecting(string $expected): void
    {
        self::assertInstanceOf($expected, $this->failureOfRefresh());
    }

    private function assertNothingWasTouched(): void
    {
        self::assertSame(1, $this->sessions->count());
        self::assertSame([], $this->cookies->sets());
        self::assertSame([], $this->transaction->calls());
    }

    /**
     * Una sesión guardada, abierta desde otro navegador, con la caducidad relativa a ahora. Con
     * $rotatedRelativeToNow es una sesión que ya se usó para renovar en ese momento.
     */
    private function storeSession(
        string $expiresRelativeToNow,
        ?string $rotatedRelativeToNow = null,
        string $userId = self::USER_ID,
    ): RefreshToken {
        $session = RefreshToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            RefreshTokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            UserId::fromString($userId),
            self::OLD_USER_AGENT,
            self::OLD_IP,
            $rotatedRelativeToNow === null ? null : new DateTimeImmutable($rotatedRelativeToNow),
        );
        $this->sessions->save($session);

        return $session;
    }

    private function browserSendsSession(RefreshToken $session): void
    {
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
    }
}
