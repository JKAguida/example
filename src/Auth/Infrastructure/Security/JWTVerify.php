<?php

namespace App\Auth\Infrastructure\Security;

use App\Auth\Application\Security\TokenValidatorInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use DomainException;
use InvalidArgumentException;
use UnexpectedValueException;

use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Auth\Application\Security\Exception\AccessTokenExpiredException;


final class JWTVerify implements TokenValidatorInterface {
    /** El mínimo que exige Firebase para RS256 (su constante es privada): si cambia allí, cambiarlo aquí. */
    private const RSA_KEY_MIN_BITS = 2048;

    private readonly Key $key;
    public function __construct(
        private readonly string $publicKey,
    ){

        $publicKeyContent = file_get_contents($this->publicKey);

        if(!$publicKeyContent){
            throw new BadConfigurationException(
                message: "La public key está vacía."
            );
        }
        self::ensureUsableForRs256($publicKeyContent);
        $this->key = new Key($publicKeyContent, 'RS256');
    }

    /**
     * Comprueba aquí lo que Firebase comprobaría al verificar (llave legible, RSA, al menos 2048 bits). Así una
     * DomainException dentro de verify() ya solo puede venir del token, que manda el cliente.
     */
    private static function ensureUsableForRs256(string $pem):void {
        $key = openssl_pkey_get_public($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if($details === false){
            throw new BadConfigurationException("La public key no es una llave pública que OpenSSL pueda leer.");
        }
        if($details['type'] !== OPENSSL_KEYTYPE_RSA){
            throw new BadConfigurationException("La public key no es RSA: el JWT se verifica con RS256.");
        }
        if($details['bits'] < self::RSA_KEY_MIN_BITS){
            throw new BadConfigurationException(
                "La public key tiene {$details['bits']} bits; RS256 necesita al menos ".self::RSA_KEY_MIN_BITS."."
            );
        }
    }

    /** @return array{sub:string} */
    public function verify(string $token):array {
        try {
            $decoded = JWT::decode($token, $this->key);
            // Solo el usuario: es lo único que se usa. Los tokens emitidos antes del 2026-12-12 no traen `iat`.
            return [
                "sub"=>$decoded->sub,
            ];
        } catch (DomainException $e) {
            // Firebase la lanza para una cabecera o un cuerpo que no son JSON válido (lo manda cualquiera) y
            // para una llave inválida o corta. La llave ya se comprobó en el constructor, así que aquí es el
            // token. Se encadena para el log: el mensaje de Firebase no copia el token.
            throw new InvalidTokenException("El JWT no es JSON válido.", $e);
        } catch (SignatureInvalidException $e) {
            // provided JWT signature verification failed.
            throw new InvalidTokenException("El JWT no es válido, ha sido manipulado.");
        } catch (BeforeValidException $e) {
            // provided JWT is trying to be used before "nbf" claim OR
            // provided JWT is trying to be used before "iat" claim.
            //uso prematuro del JWT
            throw new InvalidTokenException("El JWT está siendo usado prematuramente.");
        } catch (ExpiredException $e) {
            // provided JWT is trying to be used after "exp" claim.
            throw new AccessTokenExpiredException("El JWT ha expirado.");
        } catch (UnexpectedValueException $e) {
            // provided JWT is malformed OR
            // provided JWT is missing an algorithm / using an unsupported algorithm OR
            // provided JWT algorithm does not match provided key OR
            // provided key ID in key/key-array is empty or invalid.
            throw new InvalidTokenException("JWT malformado.");
        }
    }
}

