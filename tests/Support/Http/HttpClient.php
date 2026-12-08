<?php

declare(strict_types=1);

namespace Tests\Support\Http;

use RuntimeException;

/**
 * Cliente HTTP mínimo sobre la extensión curl. Manda lo que el test le dice y devuelve la respuesta entera
 * (línea de estado, todas las cabeceras y cuerpo), también cuando es un 4xx o un 5xx.
 *
 * curl añade por su cuenta `Host` y `Accept`, y `Content-Type: application/x-www-form-urlencoded` si hay
 * cuerpo y el test no dice otro. No manda `User-Agent`, `Origin`, `Cookie` ni `Authorization`.
 */
final class HttpClient
{
    /**
     * @param list<string> $headers líneas `Nombre: valor`
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('Los tests con servidor real necesitan la extensión curl de PHP.');
        }
        if ($method === '') {
            throw new RuntimeException('Falta el método de la petición.');
        }

        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('No se pudo preparar la petición a ' . $url);
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,     // la respuesta completa: línea de estado + cabeceras + cuerpo
            CURLOPT_TIMEOUT => 5,
            CURLOPT_PROXY => '',        // directo al servidor local, aunque el equipo tenga un proxy configurado
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($curl);
        if (!is_string($raw)) {
            throw new RuntimeException("$method $url no obtuvo respuesta: " . curl_error($curl));
        }
        $headSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

        return HttpResponse::fromRaw(substr($raw, 0, $headSize), substr($raw, $headSize));
    }
}
