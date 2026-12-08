<?php

namespace App\Shared\Infrastructure\Http;
use App\Shared\Application\Port\CookieManagerInterface;

/** @phpstan-import-type CookieOptions from CookieManagerInterface */
final class CookieManager implements CookieManagerInterface {
    /** @param CookieOptions $options */
    public function set(string $key,string $value, array $options):void{
        setcookie($key,$value,$options);
    }

    public function delete(string $key):void{
        setcookie($key,"",[
            "expires" => time() - (50*24*60*60),
            "httpOnly" => true,
            "secure" => true,
            "sameSite" => "Lax"
        ]);
    }

    public function get(string $key) : ?string{
        $value = $_COOKIE[$key] ?? null;
        // Con `nombre[]=x` en la cabecera Cookie, PHP entrega un array: no es la cookie que se busca, y se
        // trata como si no viniera. Devolverlo a ?string era un TypeError (500).
        return is_string($value) ? $value : null;
    }
}