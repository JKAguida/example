<?php

declare(strict_types=1);

namespace Tests\Contracts\Auth\Domain\Repository;

use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de RefreshTokenRepositoryInterface (las sesiones): los mismos casos contra el adaptador de
 * MySQL (RefreshTokenRepositoryTest) y contra el fake (InMemoryRefreshTokenRepositoryTest). Ver
 * UserRepositoryContractTestCase.
 *
 * En MySQL una sesión solo se puede guardar si su usuario existe (clave foránea); por eso el contrato pide
 * los usuarios con givenUser().
 *
 * save() solo guarda sesiones nuevas: la marca de uso la pone markAsRotated(). Guardar otra vez una sesión
 * que ya está falla en los dos (en MySQL, por la clave primaria), con la excepción de cada uno
 * (rejectionOfARepeatedRow()).
 */
abstract class RefreshTokenRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BEGONA = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    protected const SESSION_A = '019aff3e-5a1b-7c2d-8e3f-0000000000c1';
    protected const SESSION_B = '019aff3e-5a1b-7c2d-8e3f-0000000000c2';
    protected const SESSION_C = '019aff3e-5a1b-7c2d-8e3f-0000000000c3';
    protected const UNKNOWN_SESSION = '019aff3e-5a1b-7c2d-8e3f-0000000000cf';

    protected const FIREFOX = 'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';

    protected RefreshTokenRepositoryInterface $sessions;

    protected UserId $ramon;
    protected UserId $begona;

    protected function setUp(): void
    {
        $this->sessions = $this->createRepository();
        $this->ramon = $this->givenUser(self::RAMON);
        $this->begona = $this->givenUser(self::BEGONA);
    }

    /** Un repositorio sin ninguna sesión. Se llama antes que givenUser(). */
    abstract protected function createRepository(): RefreshTokenRepositoryInterface;

    /** Deja al usuario en condiciones de tener sesiones y devuelve su id. */
    abstract protected function givenUser(string $userId): UserId;

    /** @return class-string<\Throwable> lo que lanza cada uno al guardar una sesión que ya está */
    abstract protected function rejectionOfARepeatedRow(): string;

    /**
     * Una sesión no se reescribe: save() es para las nuevas. Hasta el 2026-12-07 el adaptador actualizaba la
     * marca de uso de la que ya estaba, y el fake la sustituía entera; desde que Refresh marca con
     * markAsRotated() nadie lo necesitaba. La guardada sigue igual, sin marca.
     */
    #[Test]
    public function saving_a_session_that_is_already_stored_fails_and_leaves_it_as_it_was(): void
    {
        $session = self::session(self::SESSION_A, 'a', $this->ramon, userAgent: 'Portátil');
        $this->sessions->save($session);
        $again = RefreshToken::reconstitute(
            $session->tokenId(),
            self::value('b'),
            RefreshTokenExpiration::fromString('2032-01-01 00:00:00'),
            $this->ramon,
            'Móvil',
            '198.51.100.1',
            new DateTimeImmutable('2030-05-06 07:08:09'),
        );

        $rejection = $this->catchFrom(fn() => $this->sessions->save($again));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'guardar dos veces la misma sesión debe fallar');
        self::assertSameSession($session, $this->sessions->findByTokenValue(self::value('a')));
        self::assertFalse($this->storedSession('a')->wasRotated(), 'la marca no se guarda por save()');
        self::assertNull($this->sessions->findByTokenValue(self::value('b')));
    }

    #[Test]
    public function it_finds_no_session_for_a_value_that_was_never_issued(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));

        self::assertNull($this->sessions->findByTokenValue(self::value('f')));
    }

    #[Test]
    #[DataProvider('browsers')]
    public function a_saved_session_comes_back_with_every_field(string $userAgent, string $ip): void
    {
        $session = self::session(self::SESSION_A, 'a', $this->ramon, '2031-12-31 23:59:58', $userAgent, $ip);

        $this->sessions->save($session);

        self::assertSameSession($session, $this->sessions->findByTokenValue($session->tokenValue()));
    }

    /** @return array<string, array{string, string}> */
    public static function browsers(): array
    {
        return [
            'navegador corriente por IPv4' => [self::FIREFOX, '203.0.113.7'],
            // El navegador manda lo que quiere en User-Agent: tiene que volver tal cual, sin ejecutarse ni perder letras.
            'navegador con tildes, ñ, comillas y un emoji, por IPv6' => [
                'Navegador "Ñandú" de O\'Brien; áéíóú ü \\ % _ 🦊',
                '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
            ],
            'sin navegador conocido' => ['unknown', '127.0.0.1'],
        ];
    }

    /**
     * La caducidad la decide PHP comparando la fecha guardada con la hora de ahora, así que la fecha tiene
     * que volver tal como se guardó (ver el mismo caso en el contrato de los tokens de verificación).
     */
    #[Test]
    public function a_session_is_as_expired_when_it_comes_back_as_when_it_was_saved(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, self::fromNow('+1 minute')));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->ramon, self::fromNow('-1 minute')));

        self::assertFalse($this->storedSession('a')->isExpired(), 'a la que le queda un minuto sigue vigente');
        self::assertTrue($this->storedSession('b')->isExpired(), 'la que caducó hace un minuto sigue caducada');
    }

    /** Un usuario tiene una sesión por navegador en el que entró, y cada cookie encuentra la suya. */
    #[Test]
    public function it_keeps_each_session_apart(): void
    {
        $laptop = self::session(self::SESSION_A, 'a', $this->ramon, userAgent: 'Portátil', ip: '203.0.113.7');
        $phone = self::session(self::SESSION_B, 'b', $this->ramon, userAgent: 'Móvil', ip: '198.51.100.23');
        $others = self::session(self::SESSION_C, 'c', $this->begona, userAgent: 'Tableta', ip: '192.0.2.99');
        $this->sessions->save($laptop);
        $this->sessions->save($phone);
        $this->sessions->save($others);

        self::assertSameSession($laptop, $this->sessions->findByTokenValue(self::value('a')));
        self::assertSameSession($phone, $this->sessions->findByTokenValue(self::value('b')));
        self::assertSameSession($others, $this->sessions->findByTokenValue(self::value('c')));
    }

    /** Lo que hacen Logout y la rotación de Refresh: se va esa sesión y ninguna otra. */
    #[Test]
    public function deleting_a_session_removes_only_that_session(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_C, 'c', $this->begona));

        $this->sessions->delete(TokenId::fromString(self::SESSION_A));

        self::assertNull($this->sessions->findByTokenValue(self::value('a')), 'la borrada ya no sirve');
        self::assertNotNull($this->sessions->findByTokenValue(self::value('b')), 'la otra sesión de Ramón sigue');
        self::assertNotNull($this->sessions->findByTokenValue(self::value('c')), 'la de Begoña sigue');
    }

    #[Test]
    public function deleting_a_session_that_does_not_exist_changes_nothing(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));

        $this->sessions->delete(TokenId::fromString(self::UNKNOWN_SESSION));
        $this->sessions->delete(TokenId::fromString(self::UNKNOWN_SESSION));

        self::assertNotNull($this->sessions->findByTokenValue(self::value('a')));
    }

    /** Lo que hacen LogoutAll y ResetPassword: se van todas las sesiones de ese usuario y ninguna de otro. */
    #[Test]
    public function deleting_all_removes_every_session_of_that_user_and_none_of_another(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_C, 'c', $this->begona));

        $this->sessions->deleteAll($this->ramon);

        self::assertNull($this->sessions->findByTokenValue(self::value('a')));
        self::assertNull($this->sessions->findByTokenValue(self::value('b')));
        self::assertNotNull($this->sessions->findByTokenValue(self::value('c')), 'la de Begoña sigue');
    }

    /** Marcar una sesión sin usar la deja marcada con esa fecha y responde que sí la marcó. */
    #[Test]
    public function marking_a_session_that_was_not_used_marks_it_and_says_so(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));

        $marked = $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_A), new DateTimeImmutable('2030-05-06 07:08:09'));

        self::assertTrue($marked);
        self::assertSame('2030-05-06 07:08:09', $this->storedSession('a')->rotatedAt()?->format('Y-m-d H:i:s'));
    }

    /** Solo esa sesión: las otras del mismo usuario (otros navegadores) siguen sin usar. */
    #[Test]
    public function marking_a_session_leaves_the_other_sessions_of_the_user_unmarked(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->ramon));

        $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_A), new DateTimeImmutable('2030-05-06 07:08:09'));

        self::assertFalse($this->storedSession('b')->wasRotated());
    }

    /**
     * La segunda vez no: es lo que hace que de dos renovaciones con el mismo token solo una cuente. La
     * fecha que queda es la de la primera.
     */
    #[Test]
    public function marking_a_session_already_used_says_no_and_keeps_the_first_date(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));
        $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_A), new DateTimeImmutable('2030-05-06 07:08:09'));

        $markedAgain = $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_A), new DateTimeImmutable('2030-05-06 08:00:00'));

        self::assertFalse($markedAgain);
        self::assertSame('2030-05-06 07:08:09', $this->storedSession('a')->rotatedAt()?->format('Y-m-d H:i:s'));
    }

    /** Una sesión que ya no está (se cerró mientras tanto) tampoco se marca, y no aparece ninguna. */
    #[Test]
    public function marking_a_session_that_does_not_exist_says_no_and_creates_nothing(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon));

        $marked = $this->sessions->markAsRotated(TokenId::fromString(self::UNKNOWN_SESSION), new DateTimeImmutable());

        self::assertFalse($marked);
        self::assertFalse($this->storedSession('a')->wasRotated(), 'la otra sesión sigue sin marcar');
    }

    #[Test]
    public function deleting_all_for_a_user_without_sessions_changes_nothing(): void
    {
        $this->sessions->save(self::session(self::SESSION_C, 'c', $this->begona));

        $this->sessions->deleteAll($this->ramon);
        $this->sessions->deleteAll($this->ramon);

        self::assertNotNull($this->sessions->findByTokenValue(self::value('c')));
    }

    /**
     * La limpieza periódica (purge-expired-tokens): se van las sesiones caducadas de todos los usuarios,
     * usadas o no, y se quedan las que siguen vivas aunque ya se hayan usado. Dice cuántas borró.
     */
    #[Test]
    public function deleting_all_expired_removes_the_expired_sessions_of_every_user_and_says_how_many(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, self::fromNow('-1 minute')));
        $this->sessions->save(self::session(self::SESSION_B, 'b', $this->begona, self::fromNow('-2 days')));
        $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_B), new DateTimeImmutable('-3 days'));
        $this->sessions->save(self::session(self::SESSION_C, 'c', $this->ramon, self::fromNow('+1 minute')));
        $this->sessions->markAsRotated(TokenId::fromString(self::SESSION_C), new DateTimeImmutable());

        $deleted = $this->sessions->deleteAllExpired(new DateTimeImmutable());

        self::assertSame(2, $deleted);
        self::assertNull($this->sessions->findByTokenValue(self::value('a')));
        self::assertNull($this->sessions->findByTokenValue(self::value('b')));
        self::assertNotNull($this->sessions->findByTokenValue(self::value('c')), 'usada pero viva: sigue');
    }

    /** Sin nada caducado no borra nada, y repetirla tampoco. */
    #[Test]
    public function deleting_all_expired_when_nothing_expired_deletes_nothing(): void
    {
        $this->sessions->save(self::session(self::SESSION_A, 'a', $this->ramon, self::fromNow('+1 minute')));

        self::assertSame(0, $this->sessions->deleteAllExpired(new DateTimeImmutable()));
        self::assertSame(0, $this->sessions->deleteAllExpired(new DateTimeImmutable()));
        self::assertNotNull($this->sessions->findByTokenValue(self::value('a')));
    }

    /**
     * Una sesión con valores fijos. La caducidad va a segundos enteros: es la precisión que comparten el
     * adaptador y el fake.
     *
     * @param string $letter una letra hexadecimal: el valor del token son 64 de ellas (ver value())
     */
    protected static function session(
        string $tokenId,
        string $letter,
        UserId $userId,
        string $expiration = '2031-01-02 03:04:05',
        string $userAgent = self::FIREFOX,
        string $ip = '203.0.113.7',
    ): RefreshToken {
        return RefreshToken::reconstitute(
            TokenId::fromString($tokenId),
            self::value($letter),
            RefreshTokenExpiration::fromString($expiration),
            $userId,
            $userAgent,
            $ip,
        );
    }

    /** Un valor de token con la forma de los reales: 64 caracteres hexadecimales en minúsculas. */
    protected static function value(string $letter): TokenValue
    {
        return TokenValue::fromString(str_repeat($letter, 64));
    }

    /** Una fecha relativa a ahora, al segundo. */
    protected static function fromNow(string $modifier): string
    {
        return (new DateTimeImmutable($modifier))->format('Y-m-d H:i:s');
    }

    protected function storedSession(string $letter): RefreshToken
    {
        $session = $this->sessions->findByTokenValue(self::value($letter));
        self::assertNotNull($session, 'la sesión debería estar guardada');

        return $session;
    }

    protected static function assertSameSession(RefreshToken $expected, ?RefreshToken $actual): void
    {
        self::assertNotNull($actual, 'la sesión debería estar guardada');
        self::assertSame(self::fields($expected), self::fields($actual));
    }

    /** @return array<string, string> todos los campos de una sesión, con la caducidad al segundo */
    protected static function fields(RefreshToken $session): array
    {
        return [
            'tokenId' => $session->tokenId()->value(),
            'tokenValue' => $session->tokenValue()->value(),
            'refreshTokenExpiration' => $session->refreshTokenExpiration()->value()->format('Y-m-d H:i:s'),
            'userId' => $session->userId()->value(),
            'userAgent' => $session->userAgent(),
            'ip' => $session->ip(),
        ];
    }
}
