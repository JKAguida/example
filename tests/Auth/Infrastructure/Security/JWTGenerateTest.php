<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Security;

use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Security\JWTGenerate;
use App\Auth\Infrastructure\Security\JWTVerify;
use App\Shared\Domain\ValueObject\UUIDv7;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Las llaves se generan aquí, en archivos temporales: el test no depende de las .pem del equipo.
 *
 * El token lleva `sub`, `iat` y `exp` (15 minutos). `iat` faltaba hasta el 2026-12-12, y JWTVerify lo leía igual:
 * cada petición autenticada dejaba "Undefined property: stdClass::$iat" en el log.
 */
#[CoversClass(JWTGenerate::class)]
#[UsesClass(JWTVerify::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class JWTGenerateTest extends TestCase
{
    private string $privateKeyFile = '';
    private string $publicKey = '';
    private string $publicKeyFile = '';

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($key === false || $details === false || !openssl_pkey_export($key, $private)) {
            throw new RuntimeException('No se pudo generar una llave RSA para el test');
        }
        $this->publicKey = $details['key'];
        $this->privateKeyFile = (string) tempnam(sys_get_temp_dir(), 'jwt-priv-');
        file_put_contents($this->privateKeyFile, (string) $private);
        $this->publicKeyFile = (string) tempnam(sys_get_temp_dir(), 'jwt-pub-');
        file_put_contents($this->publicKeyFile, $this->publicKey);
    }

    protected function tearDown(): void
    {
        foreach ([$this->privateKeyFile, $this->publicKeyFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    #[Test]
    public function the_token_carries_the_user_the_issue_time_and_an_expiry_fifteen_minutes_later(): void
    {
        $userId = UserId::generate();

        $before = time();
        $token = (new JWTGenerate($this->privateKeyFile))->generate($userId);
        $after = time();

        $claims = (array) JWT::decode($token, new Key($this->publicKey, 'RS256'));
        self::assertSame(['sub', 'iat', 'exp'], array_keys($claims));
        self::assertSame($userId->value(), $claims['sub']);
        self::assertIsInt($claims['iat']);
        self::assertGreaterThanOrEqual($before, $claims['iat']);
        self::assertLessThanOrEqual($after, $claims['iat']);
        self::assertSame($claims['iat'] + 15 * 60, $claims['exp']);
    }

    /** La pareja: lo que firma JWTGenerate lo acepta JWTVerify, sin avisos (la configuración convierte un aviso en fallo). */
    #[Test]
    public function the_verifier_accepts_what_it_signs(): void
    {
        $userId = UserId::generate();

        $token = (new JWTGenerate($this->privateKeyFile))->generate($userId);

        self::assertSame(['sub' => $userId->value()], (new JWTVerify($this->publicKeyFile))->verify($token));
    }
}
