<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use PDO;
use RuntimeException;

/**
 * SQL directo sobre la base de tests, para lo que un test necesita hacer sin pasar por el adaptador que
 * prueba: dejar puesta una fila que exige una clave foránea, o mirar qué quedó escrito de verdad.
 *
 * Si el usuario de un token se guardara con UserRepository, un fallo de UserRepository rompería también
 * los tests de los tokens. Con SQL directo, cada test de adaptador depende solo de su adaptador.
 */
final class Rows
{
    private function __construct()
    {
    }

    /** Una fila válida en `users`: lo que exigen las claves foráneas de tokens, sesiones y roles. */
    public static function user(PDO $pdo, string $userId, string $email): void
    {
        self::write(
            $pdo,
            'INSERT INTO users (userId, userName, lastName, email, pass) VALUES (:userId, :userName, :lastName, :email, :pass)',
            ['userId' => $userId, 'userName' => 'Nombre', 'lastName' => 'Apellido', 'email' => $email, 'pass' => 'hash-de-relleno'],
        );
    }

    /** Una fila en `roles`, como las que deja `seed-roles`. */
    public static function role(PDO $pdo, string $roleId, string $roleType): void
    {
        self::write($pdo, 'INSERT INTO roles (roleId, roleType) VALUES (:roleId, :roleType)', ['roleId' => $roleId, 'roleType' => $roleType]);
    }

    /** Una fila en `user_roles`: ese usuario tiene ese rol. */
    public static function userRole(PDO $pdo, string $roleId, string $userId): void
    {
        self::write($pdo, 'INSERT INTO user_roles (roleId, userId) VALUES (:roleId, :userId)', ['roleId' => $roleId, 'userId' => $userId]);
    }

    /** Una fila válida en `verification_tokens`, con la caducidad lejos. */
    public static function verificationToken(PDO $pdo, string $tokenId, string $userId, string $tokenValue): void
    {
        self::write(
            $pdo,
            'INSERT INTO verification_tokens (tokenId, tokenValue, tokenExpiration, tokenType, userId)
             VALUES (:tokenId, :tokenValue, :tokenExpiration, :tokenType, :userId)',
            [
                'tokenId' => $tokenId,
                'tokenValue' => $tokenValue,
                'tokenExpiration' => '2031-01-02 03:04:05',
                'tokenType' => 'password_recovery',
                'userId' => $userId,
            ],
        );
    }

    /** Una fila válida en `refresh_tokens`, con la caducidad lejos. */
    public static function refreshToken(PDO $pdo, string $tokenId, string $userId, string $tokenValue): void
    {
        self::write(
            $pdo,
            'INSERT INTO refresh_tokens (tokenId, tokenValue, refreshTokenExpiration, userId, userAgent, ip)
             VALUES (:tokenId, :tokenValue, :refreshTokenExpiration, :userId, :userAgent, :ip)',
            [
                'tokenId' => $tokenId,
                'tokenValue' => $tokenValue,
                'refreshTokenExpiration' => '2031-01-02 03:04:05',
                'userId' => $userId,
                'userAgent' => 'Navegador de relleno',
                'ip' => '203.0.113.7',
            ],
        );
    }

    /**
     * Ejecuta una escritura (INSERT, UPDATE, DELETE).
     *
     * @param array<string, string|int|null> $params
     */
    public static function write(PDO $pdo, string $sql, array $params = []): void
    {
        self::run($pdo, $sql, $params);
    }

    /**
     * Las filas de una consulta, con cada valor como texto (o null), venga como venga del driver.
     *
     * @param array<string, string|int|null> $params
     *
     * @return list<array<string, ?string>>
     */
    public static function read(PDO $pdo, string $sql, array $params = []): array
    {
        $rows = [];
        foreach (self::run($pdo, $sql, $params)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $texts = [];
            foreach ($row as $column => $value) {
                $texts[(string) $column] = is_scalar($value) ? (string) $value : null;
            }
            $rows[] = $texts;
        }

        return $rows;
    }

    public static function count(PDO $pdo, string $table): int
    {
        return (int) (self::read($pdo, 'SELECT COUNT(*) AS total FROM `' . $table . '`')[0]['total'] ?? 0);
    }

    /** @param array<string, string|int|null> $params */
    private static function run(PDO $pdo, string $sql, array $params): \PDOStatement
    {
        $statement = $pdo->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('No se pudo preparar la consulta del test: ' . $sql);
        }
        $statement->execute($params);

        return $statement;
    }
}
