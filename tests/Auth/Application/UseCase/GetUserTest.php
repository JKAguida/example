<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\GetUserResponseDTO;
use App\Auth\Application\UseCase\GetUser;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;
use Tests\Doubles\Auth\Domain\Service\FakePasswordHash;

/**
 * Los datos del perfil para `/auth/me`: nombre, apellidos, email y roles del usuario de la sesión. El id
 * no lo manda el cliente: sale del access token, que ya comprobó el middleware.
 */
#[CoversClass(GetUser::class)]
#[UsesClass(GetUserResponseDTO::class)]
#[UsesClass(User::class)]
#[UsesClass(Role::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UserName::class)]
#[UsesClass(LastName::class)]
#[UsesClass(Email::class)]
#[UsesClass(Password::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
final class GetUserTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';

    private InMemoryUserRepository $users;
    private InMemoryRoleRepository $roles;
    private InMemoryUserRoleRepository $userRoles;

    /** Los roles del sistema ya están guardados, como después de `seed-roles`. */
    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->roles = new InMemoryRoleRepository();
        $this->roles->save(Role::create(RoleType::User));
        $this->roles->save(Role::create(RoleType::Admin));
        $this->userRoles = new InMemoryUserRoleRepository($this->roles);
    }

    #[Test]
    public function it_returns_the_name_last_name_and_email_of_the_user(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User);

        $profile = $this->profileOf(self::ANA);

        self::assertSame('Ana María', $profile->userName());
        self::assertSame('Núñez', $profile->lastName());
        self::assertSame('ana@example.com', $profile->email());
    }

    /** Los roles van con el valor de RoleType, que es lo que el front traduce a texto. */
    #[Test]
    public function it_returns_every_role_of_the_user_by_its_value(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User, RoleType::Admin);

        $roles = $this->profileOf(self::ANA)->roles();

        sort($roles);
        self::assertSame(['admin_role', 'user_role'], $roles);
    }

    #[Test]
    public function it_returns_the_data_of_that_user_and_not_of_another(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User);
        $this->storeUser(self::BETO, 'Beto', 'Ruiz', 'beto@example.com', RoleType::User, RoleType::Admin);

        $profile = $this->profileOf(self::ANA);

        self::assertSame('ana@example.com', $profile->email());
        self::assertSame(['user_role'], $profile->roles());
    }

    /**
     * El access token era válido, pero su cuenta ya no existe: se trata como una sesión que no vale
     * (TOKEN_INVALID), que es lo que hace que el front intente renovar y, si no puede, vaya al login.
     */
    #[Test]
    public function an_id_without_account_is_rejected_as_an_invalid_session(): void
    {
        $this->storeUser(self::ANA, 'Ana María', 'Núñez', 'ana@example.com', RoleType::User);

        $this->profileExpecting(InvalidTokenException::class, self::NOBODY);
    }

    /** El id lo pone el servidor al firmar el token, así que uno mal formado es problema suyo (500), no del cliente. */
    #[Test]
    public function an_id_that_is_not_one_of_ours_fails_as_corrupted_data(): void
    {
        $this->profileExpecting(CorruptedPersistedDataException::class, 'no-es-un-id');
    }

    private function profileOf(string $userId): GetUserResponseDTO
    {
        return (new GetUser($this->users, $this->userRoles))->execute($userId);
    }

    /** @param class-string<\Throwable> $expected */
    private function profileExpecting(string $expected, string $userId): void
    {
        try {
            $this->profileOf($userId);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);

            return;
        }

        self::fail("Se esperaba $expected");
    }

    private function storeUser(string $userId, string $name, string $lastName, string $email, RoleType ...$roles): void
    {
        $id = UserId::fromString($userId);
        $this->users->save(User::reconstitute(
            $id,
            UserName::fromString($name),
            LastName::fromString($lastName),
            Email::fromString($email),
            Password::create(FakePasswordHash::currentHashOf('una contraseña de ejemplo')),
            true,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        ));
        foreach ($roles as $type) {
            $role = $this->roles->findByRoleType($type);
            self::assertNotNull($role);
            $this->userRoles->assignRoleToUser($id, $role->roleId());
        }
    }
}
