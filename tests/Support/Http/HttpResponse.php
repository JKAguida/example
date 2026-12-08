<?php

declare(strict_types=1);

namespace Tests\Support\Http;

use LogicException;
use RuntimeException;

/**
 * Una respuesta HTTP tal como llegó: línea de estado, cabeceras en su orden (repetidas incluidas) y cuerpo.
 */
final class HttpResponse
{
    /**
     * @param list<array{string, string}> $headers pares [nombre, valor], en el orden en que llegaron
     */
    private function __construct(
        public readonly string $statusLine,
        public readonly int $status,
        private readonly array $headers,
        public readonly string $body,
    ) {
    }

    /**
     * @param string $head la línea de estado y las cabeceras, separadas por saltos de línea de HTTP (CRLF)
     */
    public static function fromRaw(string $head, string $body): self
    {
        $lines = explode("\r\n", trim($head));
        $statusLine = (string) array_shift($lines);     // "HTTP/1.1 201 Created"

        $headers = [];
        foreach ($lines as $line) {
            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $headers[] = [$name, trim($value)];
        }

        return new self($statusLine, (int) (explode(' ', $statusLine)[1] ?? 0), $headers, $body);
    }

    /**
     * Todos los valores de una cabecera, que puede venir repetida (una `Set-Cookie` por cookie).
     * El nombre se compara sin distinguir mayúsculas, como manda HTTP.
     *
     * @return list<string>
     */
    public function headers(string $name): array
    {
        $values = [];
        foreach ($this->headers as [$headerName, $value]) {
            if (strcasecmp($headerName, $name) === 0) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /** El valor de una cabecera que viene una sola vez; null si no viene. */
    public function header(string $name): ?string
    {
        $values = $this->headers($name);
        if (count($values) > 1) {
            throw new LogicException("La cabecera $name viene repetida: hay que leerla con headers().");
        }

        return $values[0] ?? null;
    }

    /**
     * El cuerpo, que debe ser un objeto JSON. Si no lo es, el error enseña el cuerpo: ahí sale el aviso de
     * PHP que lo haya estropeado.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $decoded = json_decode($this->body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Se esperaba un objeto JSON y llegó ({$this->statusLine}):\n" . $this->body);
        }

        return $decoded;
    }
}
