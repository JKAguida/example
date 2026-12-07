<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\Entity;

use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Events\UserRegistered;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * register() crea una cuenta nueva y deja el evento UserRegistered (el llamador lo recoge con
 * pullDomainEvents() y lo despacha después del commit). reconstitute() rehace una cuenta guardada y no
 * genera eventos. Los métodos de cambio actualizan updatedAt y nunca createdAt.
 */
#[CoversClass(User::class)]
#[UsesClass(UserRegistered::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(UUIDv7::class)]
final class UserTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    /** Hash Argon2id de una contraseña inventada (el mismo de PasswordTest). */
    private const HASH = '$argon2id$v=19$m=65536,t=4,p=1$OHBTR3V3RWxzbFlSOWtnbw$LBREX62o4/UCqFIIKs+a9z+uHHDyWMrXmI71SqPgwlg';

    /** Hash bcrypt de la misma contraseña (el de PasswordHashTest), para cambiar a un hash distinto. */
    private const NEW_HASH = '$2y$10$epwLBVfJezYc8ME6gEL4eOBOSJYKc9tl3BgIh/RZJKdDJJeorlNBq';

    private const STORED_CREATED_AT = '2026-01-10 08:00:00';
    private const STORED_UPDATED_AT = '2026-02-20 09:30:00';

    #[Test]
    public function a_registered_user_keeps_the_data_it_was_registered_with(): void
    {
        $user = self::registeredUser();

        self::assertSame(self::USER_ID, $user->userId()->value());
        self::assertSame('Ana', $user->userName()->value());
        self::assertSame('López', $user->lastName()->value());
        self::assertSame('ana@example.com', $user->email()->value());
        self::assertSame(self::HASH, $user->password()->value());
    }

    /** La cuenta se confirma después, con el enlace del correo: hasta entonces no puede iniciar sesión. */
    #[Test]
    public function a_registered_user_starts_unverified(): void
    {
        self::assertFalse(self::registeredUser()->isVerified());
    }

    #[Test]
    public function a_registered_user_is_created_and_updated_at_the_moment_of_registration(): void
    {
        $before = new DateTimeImmutable();
        $user = self::registeredUser();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before, $user->createdAt());
        self::assertLessThanOrEqual($after, $user->createdAt());
        self::assertEquals($user->createdAt(), $user->updatedAt());
    }

    /** El evento lleva lo que necesita el correo de confirmación: a quién, a qué dirección y cómo saludarle. */
    #[Test]
    public function registering_leaves_one_user_registered_event_with_the_user_data(): void
    {
        $events = self::registeredUser()->pullDomainEvents();

        self::assertCount(1, $events);
        $event = $events[0];
        self::assertInstanceOf(UserRegistered::class, $event);
        self::assertSame(self::USER_ID, $event->userRegisteredId()->value());
        self::assertSame('ana@example.com', $event->email()->value());
        self::assertSame('Ana', $event->userName()->value());
    }

    /** Si no se vaciara, un segundo llamador volvería a despachar el evento y saldría otro correo. */
    #[Test]
    public function pulling_the_events_empties_them(): void
    {
        $user = self::registeredUser();
        $user->pullDomainEvents();

        self::assertSame([], $user->pullDomainEvents());
    }

    #[Test]
    public function a_reconstituted_user_keeps_what_was_stored(): void
    {
        $user = self::storedUser(isVerified: true);

        self::assertSame(self::USER_ID, $user->userId()->value());
        self::assertSame('Ana', $user->userName()->value());
        self::assertSame('López', $user->lastName()->value());
        self::assertSame('ana@example.com', $user->email()->value());
        self::assertSame(self::HASH, $user->password()->value());
        self::assertTrue($user->isVerified());
        self::assertSame(self::STORED_CREATED_AT, $user->createdAt()->format('Y-m-d H:i:s'));
        self::assertSame(self::STORED_UPDATED_AT, $user->updatedAt()->format('Y-m-d H:i:s'));
    }

    /** Cargar una cuenta guardada no es registrarla: no debe salir otro correo de confirmación. */
    #[Test]
    public function a_reconstituted_user_has_no_events(): void
    {
        self::assertSame([], self::storedUser()->pullDomainEvents());
    }

    #[Test]
    public function confirming_the_account_verifies_the_user(): void
    {
        $user = self::storedUser(isVerified: false);

        self::assertChangeWasRecorded($user, fn() => $user->confirmAccount());
        self::assertTrue($user->isVerified());
    }

    #[Test]
    public function changing_the_password_replaces_the_hash(): void
    {
        $user = self::storedUser();

        self::assertChangeWasRecorded($user, fn() => $user->changePassword(Password::create(self::NEW_HASH)));
        self::assertSame(self::NEW_HASH, $user->password()->value());
    }

    #[Test]
    public function correcting_the_name_replaces_it(): void
    {
        $user = self::storedUser();

        self::assertChangeWasRecorded($user, fn() => $user->correctUserName(UserName::create('Ana María')));
        self::assertSame('Ana María', $user->userName()->value());
    }

    #[Test]
    public function correcting_the_last_names_replaces_them(): void
    {
        $user = self::storedUser();

        self::assertChangeWasRecorded($user, fn() => $user->correctLastNames(LastName::create('López García')));
        self::assertSame('López García', $user->lastName()->value());
    }

    /** Ejecuta el cambio y comprueba que movió updatedAt a ese momento y dejó createdAt como estaba. */
    private static function assertChangeWasRecorded(User $user, callable $change): void
    {
        $before = new DateTimeImmutable();
        $change();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before, $user->updatedAt());
        self::assertLessThanOrEqual($after, $user->updatedAt());
        self::assertSame(self::STORED_CREATED_AT, $user->createdAt()->format('Y-m-d H:i:s'));
    }

    private static function registeredUser(): User
    {
        return User::register(
            UserId::fromString(self::USER_ID),
            UserName::create('Ana'),
            LastName::create('López'),
            Email::create('ana@example.com'),
            Password::create(self::HASH),
        );
    }

    /** Un usuario como lo devuelve el repositorio, con fechas viejas para que se note si cambian. */
    private static function storedUser(bool $isVerified = true): User
    {
        return User::reconstitute(
            UserId::fromString(self::USER_ID),
            UserName::fromString('Ana'),
            LastName::fromString('López'),
            Email::fromString('ana@example.com'),
            Password::create(self::HASH),
            $isVerified,
            new DateTimeImmutable(self::STORED_CREATED_AT),
            new DateTimeImmutable(self::STORED_UPDATED_AT),
        );
    }
}
