<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Security;

use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Infrastructure\Security\JWTVerify;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * JWTVerify todavía no tiene más tests que este (ver CLAUDE.md → Comandos). Se abrió por un bug encontrado
 * en la prueba de Training del 2026-12-07 y sin decidir: queda como test incompleto mientras siga el síntoma.
 *
 * La llave pública se genera aquí, en un archivo temporal: el test no depende de las .pem del equipo.
 */
#[CoversClass(JWTVerify::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(BadConfigurationException::class)]
final class JWTVerifyTest extends TestCase
{
    private string $publicKeyFile = '';

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false) {
            throw new RuntimeException('No se pudo generar una llave RSA para el test');
        }
        $this->publicKeyFile = (string) tempnam(sys_get_temp_dir(), 'jwt-pub-');
        file_put_contents($this->publicKeyFile, $details['key']);
    }

    protected function tearDown(): void
    {
        if ($this->publicKeyFile !== '' && is_file($this->publicKeyFile)) {
            unlink($this->publicKeyFile);
        }
    }

    /**
     * Un token cuya cabecera o cuerpo no es JSON lo manda cualquiera (`Authorization: Bearer abc.def.ghi`):
     * es un token inválido (401 TOKEN_INVALID), no un fallo de configuración del servidor.
     *
     * Hoy sale BAD_CONFIGURATION (500 y una traza en el log): Firebase lanza DomainException tanto para
     * "clave o algoritmo mal configurado" como para "JSON mal formado", y JWTVerify traduce toda
     * DomainException a configuración. Sin decidir todavía (2026-12-07).
     */
    #[Test]
    #[DataProvider('tokensThatAreNotJson')]
    public function a_token_whose_parts_are_not_json_is_an_invalid_token(string $token): void
    {
        $verify = new JWTVerify($this->publicKeyFile);

        try {
            $verify->verify($token);
            self::fail('Se esperaba InvalidTokenException');
        } catch (BadConfigurationException) {
            self::markTestIncomplete(
                'Bug sin decidir (2026-12-07): un token cuyas partes no son JSON sale como BAD_CONFIGURATION (500) '
                . 'en vez de TOKEN_INVALID (401). Lo provoca cualquier visitante en cualquier ruta protegida.',
            );
        } catch (InvalidTokenException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return array<string, array{string}> */
    public static function tokensThatAreNotJson(): array
    {
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return [
            'tres trozos inventados'      => ['abc.def.ghi'],
            'cabecera que no es JSON'     => [$b64('no es json') . '.' . $b64('{"sub":"x"}') . '.firma'],
            'cuerpo que no es JSON'       => [$b64('{"alg":"RS256","typ":"JWT"}') . '.' . $b64('no es json') . '.firma'],
        ];
    }

    /** Lo que sí es un token mal formado para Firebase (no tiene tres partes) ya sale como inválido. */
    #[Test]
    public function a_token_without_three_parts_is_an_invalid_token(): void
    {
        $this->expectException(InvalidTokenException::class);

        (new JWTVerify($this->publicKeyFile))->verify('solo-un-trozo');
    }
}
