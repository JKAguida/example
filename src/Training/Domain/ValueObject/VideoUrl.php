<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Enlace a un vídeo o GIF que muestra cómo se hace el ejercicio. La app no guarda archivos: solo el enlace,
 * que la página pone en un <a href>. Por eso solo https: un "javascript:" o un "data:" ejecutarían código al
 * pulsarlo, y http va sin cifrar.
 */
final class VideoUrl {
    public const MAX_LENGTH = 500;

    private function __construct(private readonly string $value) {}

    public static function create(string $txt) : self {
        $url = trim($txt);
        // Exactamente "https://", en minúsculas: FILTER_VALIDATE_URL acepta cualquier esquema, también
        // "javascript://...". El prefijo con las dos barras exige además que haya una autoridad (host).
        if (!str_starts_with($url, 'https://')) {
            throw new InvalidInputException("El enlace debe empezar por https://");
        }
        // Sin espacios ni caracteres de control dentro, y solo ASCII: lo valida FILTER_VALIDATE_URL.
        if (strlen($url) > self::MAX_LENGTH || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidInputException("El enlace no es una URL válida de hasta " . self::MAX_LENGTH . " caracteres");
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['host'] ?? '') === '') {
            throw new InvalidInputException("El enlace no tiene dominio");
        }
        // Un usuario o contraseña dentro de la URL (https://ana:secreto@...) acabaría a la vista en la página.
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidInputException("El enlace no puede llevar usuario ni contraseña");
        }
        return new self($url);
    }

    /** Lo que manda el cliente en un campo opcional: ausente o en blanco es "sin enlace". */
    public static function fromOptional(?string $txt) : ?self {
        if ($txt === null || trim($txt) === '') return null;
        return self::create($txt);
    }

    /** Para el valor guardado en la base. El mensaje no copia el enlace. */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Un enlace de ejercicio guardado en la base no cumple la regla de VideoUrl. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string {
        return $this->value;
    }
}
