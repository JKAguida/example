<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Persistence\VerificationTokenRepository;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Auth\Domain\Repository\VerificationTokenRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los tokens de verificación (confirmar la cuenta, recuperar la contraseña),
 * contra una base de verdad (la de tests: ver TestDatabase).
 *
 * Hereda los casos del contrato, que son los mismos que pasa el fake
 * (InMemoryVerificationTokenRepositoryTest), y añade lo que solo hace MySQL: la fila que queda escrita, la
 * clave primaria, la clave foránea con su borrado en cascada, la precisión de la caducidad y cómo compara
 * la columna el valor del token.
 */
#[CoversClass(VerificationTokenRepository::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class VerificationTokenRepositoryTest extends VerificationTokenRepositoryContractTestCase
{
    /** Códigos de MySQL: "esa clave ya existe" y "la fila a la que apunta la clave foránea no existe". */
    private const DUPLICATE_ENTRY = 1062;
    private const NO_REFERENCED_ROW = 1452;

    private const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';

    private const COLUMNS = 'SELECT tokenId, tokenValue, tokenExpiration, tokenType, userId FROM verification_tokens ORDER BY tokenId';

    private PDO $pdo;

    protected function createRepository(): VerificationTokenRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new VerificationTokenRepository($this->pdo);
    }

    protected function givenUser(string $userId): UserId
    {
        Rows::user($this->pdo, $userId, 'usuario-' . substr($userId, -4) . '@example.com');

        return UserId::fromString($userId);
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return PDOException::class;
    }

    /** El tipo se guarda con el valor del enum ('password_recovery'), no con su nombre. */
    #[Test]
    public function it_writes_each_field_to_its_own_column(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon, '2031-12-31 23:59:58'));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->begona, '2032-02-03 04:05:06'));

        self::assertSame(
            [
                [
                    'tokenId' => self::TOKEN_A,
                    'tokenValue' => str_repeat('a', 64),
                    'tokenExpiration' => '2031-12-31 23:59:58',
                    'tokenType' => 'email_confirmation',
                    'userId' => self::RAMON,
                ],
                [
                    'tokenId' => self::TOKEN_B,
                    'tokenValue' => str_repeat('b', 64),
                    'tokenExpiration' => '2032-02-03 04:05:06',
                    'tokenType' => 'password_recovery',
                    'userId' => self::BEGONA,
                ],
            ],
            Rows::read($this->pdo, self::COLUMNS),
        );
    }

    /** Lo que el contrato llama "rechazo" es, en MySQL, la clave primaria: no se añade una segunda fila. */
    #[Test]
    public function a_repeated_id_is_stopped_by_the_primary_key(): void
    {
        $token = self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon);
        $this->tokens->save($token);

        $rejection = $this->catchFrom(fn() => $this->tokens->save($token));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DUPLICATE_ENTRY, $rejection->errorInfo[1] ?? null);
        self::assertSame(1, Rows::count($this->pdo, 'verification_tokens'));
    }

    /**
     * El fake lo acepta: no tiene clave foránea. Es además lo que hoy deshace un registro cruzado con otro
     * del mismo email (ver el hallazgo en UserRepositoryTest): el token apunta a un usuario que no llegó
     * a guardarse y MySQL lo rechaza.
     */
    #[Test]
    public function a_token_cannot_be_saved_for_a_user_that_does_not_exist(): void
    {
        $orphan = self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, UserId::fromString(self::NOBODY));

        $rejection = $this->catchFrom(fn() => $this->tokens->save($orphan));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::NO_REFERENCED_ROW, $rejection->errorInfo[1] ?? null);
        self::assertSame(0, Rows::count($this->pdo, 'verification_tokens'));
    }

    /** ON DELETE CASCADE: al borrar un usuario se van sus tokens, y solo los suyos. */
    #[Test]
    public function deleting_a_user_takes_its_tokens_with_it(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_B, 'b', TokenType::PasswordRecovery, $this->ramon));
        $this->tokens->save(self::token(self::TOKEN_C, 'c', TokenType::PasswordRecovery, $this->begona));

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :userId', ['userId' => self::RAMON]);

        self::assertNull($this->tokens->findByTokenValue(self::value('a')));
        self::assertNull($this->tokens->findByTokenValue(self::value('b')));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('c')), 'el de Begoña sigue');
    }

    /**
     * La columna es TIMESTAMP sin decimales y el adaptador manda la fecha sin ellos: los microsegundos se
     * cortan (no se redondean), así que un token nunca vive más de lo que dice su entidad. El fake los
     * conserva.
     */
    #[Test]
    public function it_cuts_the_expiration_to_whole_seconds(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon, '2031-12-31 23:59:58.999999'));

        self::assertSame(
            '2031-12-31 23:59:58.000000',
            $this->storedToken('a')->tokenExpiration()->value()->format('Y-m-d H:i:s.u'),
        );
    }

    /**
     * El valor del token es un secreto y se compara exacto: la columna `tokenValue` usa una collation binaria
     * (migración 008). Hasta el 2026-12-07 usaba utf8mb4_unicode_ci, que no distingue mayúsculas, tildes ni
     * espacios al final, y un token escrito de otra de esas formas encontraba la misma fila. Ahora el
     * adaptador busca igual que el fake, letra por letra.
     */
    #[Test]
    #[DataProvider('otherWaysToWriteTheSameValue')]
    public function the_column_only_matches_the_value_written_exactly_as_it_was_issued(string $sent): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        self::assertNull($this->tokens->findByTokenValue(TokenValue::fromString($sent)));
        self::assertNotNull($this->tokens->findByTokenValue(self::value('a')));
    }

    /** @return array<string, array{string}> */
    public static function otherWaysToWriteTheSameValue(): array
    {
        return [
            'en mayúsculas' => [str_repeat('A', 64)],
            'con tildes' => [str_repeat('á', 64)],
            'con un espacio al final' => [str_repeat('a', 64) . ' '],
        ];
    }

    /**
     * Dos tokens con el mismo valor no pueden convivir: el índice único de `tokenValue` (migración 008) lo
     * impide, y es además el que usa la búsqueda por valor. Con 32 bytes aleatorios no debería pasar nunca;
     * si pasara, findByTokenValue() devolvería uno cualquiera de los dos.
     */
    #[Test]
    public function two_tokens_cannot_share_the_same_value(): void
    {
        $this->tokens->save(self::token(self::TOKEN_A, 'a', TokenType::EmailConfirmation, $this->ramon));

        $rejection = $this->catchFrom(fn() => $this->tokens->save(self::token(self::TOKEN_B, 'a', TokenType::PasswordRecovery, $this->begona)));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DUPLICATE_ENTRY, $rejection->errorInfo[1] ?? null);
        self::assertStringContainsString('tokenValue', $rejection->getMessage(), 'lo rechaza el índice del valor, no otra clave');
    }

    #[Test]
    #[DataProvider('idsThatAreNotUuidV7')]
    public function a_stored_id_that_is_not_a_uuid_v7_is_corrupted_data(string $column): void
    {
        $notV7 = '019aff3e-5a1b-4c2d-8e3f-0000000000b1';
        if ($column === 'userId') {
            // La clave foránea exige que ese usuario exista, aunque su id esté mal.
            Rows::user($this->pdo, $notV7, 'id-corrupto@example.com');
        }
        Rows::verificationToken(
            $this->pdo,
            $column === 'tokenId' ? $notV7 : self::TOKEN_A,
            $column === 'userId' ? $notV7 : self::RAMON,
            str_repeat('a', 64),
        );

        $this->expectException(CorruptedPersistedDataException::class);

        $this->tokens->findByTokenValue(self::value('a'));
    }

    /** @return array<string, array{string}> */
    public static function idsThatAreNotUuidV7(): array
    {
        return [
            'el id del token' => ['tokenId'],
            'el id del usuario' => ['userId'],
        ];
    }

    /** Un tipo que el código no conoce es un dato corrupto (500 CORRUPTED_DATA), no un ValueError (ver TokenTypeTest). */
    #[Test]
    public function a_stored_token_type_the_code_does_not_know_is_corrupted_data(): void
    {
        Rows::verificationToken($this->pdo, self::TOKEN_A, self::RAMON, str_repeat('a', 64));
        Rows::write($this->pdo, "UPDATE verification_tokens SET tokenType = 'magic_link' WHERE tokenId = :tokenId", ['tokenId' => self::TOKEN_A]);

        $this->expectException(CorruptedPersistedDataException::class);

        $this->tokens->findByTokenValue(self::value('a'));
    }
}
