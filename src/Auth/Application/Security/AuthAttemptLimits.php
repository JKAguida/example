<?php

namespace App\Auth\Application\Security;

use App\Auth\Domain\ValueObject\Email;
use App\Shared\Application\RateLimit\AttemptLimit;

/**
 * Los límites de intentos de Auth, todos aquí. El orden en que se cuentan lo pone cada caso de uso, y importa: el
 * limitador se para en el primero superado.
 *
 * - Login: email + ip → ip → email. Una ip que ya gastó sus intentos con un email no suma en el contador de la cuenta;
 *   si sumara, una sola ip podría dejar fuera al dueño.
 * - Correos: ip → email. Si no, una ip ya bloqueada seguiría gastando el cupo de direcciones ajenas.
 */
final class AuthAttemptLimits {
    private const MINUTE = 60;

    private function __construct(){}

    public static function loginByEmailAndIp(Email $email, string $ip):AttemptLimit {
        // La ip va delante: no lleva espacios, así que no hay dos parejas distintas con el mismo texto.
        return new AttemptLimit('login: email + ip', self::client($ip)." ".$email->value(), 5, 15 * self::MINUTE);
    }

    public static function loginByIp(string $ip):AttemptLimit {
        return new AttemptLimit('login: ip', self::client($ip), 30, 15 * self::MINUTE);
    }

    public static function loginByEmail(Email $email):AttemptLimit {
        return new AttemptLimit('login: email', $email->value(), 50, 60 * self::MINUTE);
    }

    /** Compartido por registrarse, recuperar la contraseña y reenviar la confirmación: las tres mandan un correo. */
    public static function emailsByIp(string $ip):AttemptLimit {
        return new AttemptLimit('correos: ip', self::client($ip), 10, 60 * self::MINUTE);
    }

    // Los tres por dirección duran 30 minutos, lo que vive un enlace (TokenExpiration). Cada uno lleva su contador: que
    // otro gaste el de registrarse con tu email no te impide recuperar la contraseña.
    public static function registrationByEmail(Email $email):AttemptLimit {
        return new AttemptLimit('registro: email', $email->value(), 3, 30 * self::MINUTE);
    }

    public static function recoveryByEmail(Email $email):AttemptLimit {
        return new AttemptLimit('recuperar contraseña: email', $email->value(), 3, 30 * self::MINUTE);
    }

    public static function confirmationByEmail(Email $email):AttemptLimit {
        return new AttemptLimit('reenviar confirmación: email', $email->value(), 3, 30 * self::MINUTE);
    }

    /**
     * Quién llama, según su ip. En IPv6 es la red /64 (los primeros 8 bytes): una conexión doméstica la recibe entera y
     * podría estrenar dirección en cada intento. Una IPv4 escrita como IPv6 (::ffff:a.b.c.d) cuenta como la IPv4: todas
     * caen en la misma /64 y compartirían contador.
     */
    private static function client(string $ip):string {
        if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) return $ip;
        $bytes = (string) inet_pton($ip);
        if(str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) return (string) inet_ntop(substr($bytes, 12));
        return bin2hex(substr($bytes, 0, 8))."/64";
    }
}
