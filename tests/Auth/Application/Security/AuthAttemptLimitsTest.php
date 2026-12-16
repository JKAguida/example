<?php

declare(strict_types=1);

namespace Tests\Auth\Application\Security;

use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Domain\ValueObject\Email;
use App\Shared\Application\RateLimit\AttemptLimit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** La tabla de límites de Auth. Los números van escritos aquí a propósito: cambiarlos tiene que romper un test. */
#[CoversClass(AuthAttemptLimits::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(Email::class)]
final class AuthAttemptLimitsTest extends TestCase
{
    private const IP = '203.0.113.7';

    #[Test]
    #[DataProvider('table')]
    public function each_limit_has_its_maximum_and_its_window(AttemptLimit $limit, int $max, int $minutes): void
    {
        self::assertSame($max, $limit->maxAttempts());
        self::assertSame($minutes * 60, $limit->windowSeconds());
    }

    /** @return iterable<string, array{AttemptLimit, int, int}> */
    public static function table(): iterable
    {
        $ana = Email::create('ana@example.com');

        yield 'login: email + ip' => [AuthAttemptLimits::loginByEmailAndIp($ana, self::IP), 5, 15];
        yield 'login: ip' => [AuthAttemptLimits::loginByIp(self::IP), 30, 15];
        yield 'login: email' => [AuthAttemptLimits::loginByEmail($ana), 50, 60];
        yield 'correos: ip' => [AuthAttemptLimits::emailsByIp(self::IP), 10, 60];
        yield 'registro: email' => [AuthAttemptLimits::registrationByEmail($ana), 3, 30];
        yield 'recuperar: email' => [AuthAttemptLimits::recoveryByEmail($ana), 3, 30];
        yield 'reenviar: email' => [AuthAttemptLimits::confirmationByEmail($ana), 3, 30];
    }

    #[Test]
    public function no_two_limits_share_a_counter(): void
    {
        $limits = array_column(iterator_to_array(self::table()), 0);

        self::assertCount(7, array_unique(array_map(static fn (AttemptLimit $l): string => $l->key(), $limits)));
        self::assertCount(7, array_unique(array_map(static fn (AttemptLimit $l): string => $l->name(), $limits)));
    }

    /** El nombre va al log: no puede llevar el email ni la ip. */
    #[Test]
    public function the_name_does_not_carry_the_email_or_the_ip(): void
    {
        foreach (self::table() as [$limit]) {
            self::assertStringNotContainsString('ana@example.com', $limit->name());
            self::assertStringNotContainsString(self::IP, $limit->name());
        }
    }

    #[Test]
    public function the_login_pair_changes_with_the_email_and_with_the_ip(): void
    {
        $ana = Email::create('ana@example.com');
        $key = AuthAttemptLimits::loginByEmailAndIp($ana, self::IP)->key();

        self::assertNotSame($key, AuthAttemptLimits::loginByEmailAndIp(Email::create('beto@example.com'), self::IP)->key());
        self::assertNotSame($key, AuthAttemptLimits::loginByEmailAndIp($ana, '203.0.113.8')->key());
    }

    #[Test]
    #[DataProvider('sameClient')]
    public function two_addresses_of_the_same_client_share_the_counters(string $one, string $other): void
    {
        $this->assertSameClient(true, $one, $other);
    }

    /** @return iterable<string, array{string, string}> */
    public static function sameClient(): iterable
    {
        yield 'la misma IPv4' => ['203.0.113.7', '203.0.113.7'];
        yield 'dos IPv6 de la misma red /64' => ['2001:db8:1:2::1', '2001:db8:1:2:ffff:ffff:ffff:ffff'];
        yield 'la misma IPv6 escrita de dos formas' => ['2001:db8::1', '2001:0DB8:0:0:0:0:0:1'];
        yield 'una IPv4 y la misma escrita como IPv6' => ['203.0.113.7', '::ffff:203.0.113.7'];
    }

    #[Test]
    #[DataProvider('differentClients')]
    public function two_different_clients_have_their_own_counters(string $one, string $other): void
    {
        $this->assertSameClient(false, $one, $other);
    }

    /** @return iterable<string, array{string, string}> */
    public static function differentClients(): iterable
    {
        yield 'dos IPv4 vecinas' => ['203.0.113.7', '203.0.113.8'];
        yield 'dos redes /64 vecinas' => ['2001:db8:1:2::1', '2001:db8:1:3::1'];
        // Todas las IPv4 escritas como IPv6 caen en la misma /64 (::/64): por red compartirían contador.
        yield 'dos IPv4 distintas escritas como IPv6' => ['::ffff:203.0.113.7', '::ffff:203.0.113.8'];
        yield 'dos textos que no son una ip' => ['desconocida', 'otra'];
    }

    private function assertSameClient(bool $same, string $one, string $other): void
    {
        $ana = Email::create('ana@example.com');

        self::assertSame($same, AuthAttemptLimits::loginByIp($one)->key() === AuthAttemptLimits::loginByIp($other)->key());
        self::assertSame($same, AuthAttemptLimits::emailsByIp($one)->key() === AuthAttemptLimits::emailsByIp($other)->key());
        self::assertSame(
            $same,
            AuthAttemptLimits::loginByEmailAndIp($ana, $one)->key() === AuthAttemptLimits::loginByEmailAndIp($ana, $other)->key(),
        );
    }
}
