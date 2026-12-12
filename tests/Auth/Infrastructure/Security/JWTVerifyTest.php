<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Security;

use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Infrastructure\Security\JWTVerify;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Las llaves se generan aquí, en archivos temporales: el test no depende de las .pem del equipo.
 *
 * Firebase lanza DomainException tanto para un token cuyo JSON no vale (lo manda cualquiera) como para una
 * llave inválida o corta (configuración). JWTVerify comprueba la llave al construirse, así que una
 * DomainException al verificar ya solo puede venir del token (decidido el 2026-12-07).
 */
#[CoversClass(JWTVerify::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(BadConfigurationException::class)]
final class JWTVerifyTest extends TestCase
{
    private string $privateKey = '';
    private string $publicKeyFile = '';
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        [$this->privateKey, $publicKey] = self::rsaKeyPair(2048);
        $this->publicKeyFile = $this->writeKey($publicKey);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /** Solo devuelve el usuario: es lo único que se usa (CheckAuthMiddleware). */
    #[Test]
    public function it_reads_the_subject_of_a_token_signed_with_the_matching_key(): void
    {
        $iat = time();
        $token = JWT::encode(['sub' => 'user-1', 'iat' => $iat, 'exp' => $iat + 60], $this->privateKey, 'RS256');

        self::assertSame(['sub' => 'user-1'], (new JWTVerify($this->publicKeyFile))->verify($token));
    }

    /**
     * Hasta el 2026-12-12 JWTGenerate no ponía `iat`, y verify() lo leía igual: cada petición dejaba en el log
     * "Undefined property: stdClass::$iat". Un token así (los emitidos antes del cambio viven 15 minutos) sigue
     * valiendo, sin avisos: la configuración de PHPUnit convierte un aviso en fallo.
     */
    #[Test]
    public function a_token_without_issue_time_is_still_valid_and_raises_no_warning(): void
    {
        $token = JWT::encode(['sub' => 'user-1', 'exp' => time() + 60], $this->privateKey, 'RS256');

        self::assertSame(['sub' => 'user-1'], (new JWTVerify($this->publicKeyFile))->verify($token));
    }

    /** Firebase rechaza un `iat` en el futuro (BeforeValidException): sale como token inválido. */
    #[Test]
    public function a_token_issued_in_the_future_is_an_invalid_token(): void
    {
        $iat = time() + 3600;
        $token = JWT::encode(['sub' => 'user-1', 'iat' => $iat, 'exp' => $iat + 60], $this->privateKey, 'RS256');

        $this->expectException(InvalidTokenException::class);

        (new JWTVerify($this->publicKeyFile))->verify($token);
    }

    /**
     * Un token cuya cabecera o cuerpo no es JSON lo manda cualquiera (`Authorization: Bearer abc.def.ghi`):
     * es un token inválido (401 TOKEN_INVALID), no un fallo de configuración del servidor (500).
     */
    #[Test]
    #[DataProvider('tokensThatAreNotJson')]
    public function a_token_whose_parts_are_not_json_is_an_invalid_token(string $token): void
    {
        $verify = new JWTVerify($this->publicKeyFile);

        $this->expectException(InvalidTokenException::class);

        $verify->verify($token);
    }

    /** @return array<string, array{string}> */
    public static function tokensThatAreNotJson(): array
    {
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = $b64('{"alg":"RS256","typ":"JWT"}');

        return [
            'tres trozos inventados'      => ['abc.def.ghi'],
            'cabecera que no es JSON'     => [$b64('no es json') . '.' . $b64('{"sub":"x"}') . '.firma'],
            'cuerpo que no es JSON'       => [$header . '.' . $b64('no es json') . '.firma'],
            'JSON demasiado anidado'      => [$header . '.' . $b64(str_repeat('[', 600) . str_repeat(']', 600)) . '.firma'],
            'cabecera con UTF-8 inválido' => [$b64("{\"alg\":\"\xff\"}") . '.' . $b64('{"sub":"x"}') . '.firma'],
        ];
    }

    /** Lo que Firebase ya llamaba mal formado (no tiene tres partes) sigue saliendo como inválido. */
    #[Test]
    public function a_token_without_three_parts_is_an_invalid_token(): void
    {
        $this->expectException(InvalidTokenException::class);

        (new JWTVerify($this->publicKeyFile))->verify('solo-un-trozo');
    }

    /** La configuración mala se detecta al construir, antes de mirar ningún token. */
    #[Test]
    #[DataProvider('keysThatCannotVerifyRs256')]
    public function it_refuses_to_build_with_a_key_that_cannot_verify_rs256(string $pem): void
    {
        $file = $this->writeKey($pem);

        $this->expectException(BadConfigurationException::class);

        new JWTVerify($file);
    }

    /** @return array<string, array{string}> */
    public static function keysThatCannotVerifyRs256(): array
    {
        return [
            'un texto que no es una llave'              => ['esto no es una llave'],
            'una RSA de 1024 bits (Firebase pide 2048)' => [self::rsaKeyPair(1024)[1]],
            'una llave EC, no RSA'                      => [self::ecPublicKey()],
            // Firebase solo mira los bits: una DSA de 2048 pasaría y cada token válido saldría como 401.
            'una DSA de 2048 bits, no RSA'              => [self::dsaPublicKey()],
        ];
    }

    private static function dsaPublicKey(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_DSA, 'private_key_bits' => 2048]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false) {
            throw new RuntimeException('No se pudo generar una llave DSA para el test');
        }

        return $details['key'];
    }

    /** @return array{string, string} llave privada y pública, en PEM */
    private static function rsaKeyPair(int $bits): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $bits]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($key === false || $details === false || !openssl_pkey_export($key, $private)) {
            throw new RuntimeException('No se pudo generar una llave RSA para el test');
        }

        return [(string) $private, $details['key']];
    }

    private static function ecPublicKey(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false) {
            throw new RuntimeException('No se pudo generar una llave EC para el test');
        }

        return $details['key'];
    }

    private function writeKey(string $pem): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'jwt-pub-');
        file_put_contents($file, $pem);
        $this->files[] = $file;

        return $file;
    }
}
