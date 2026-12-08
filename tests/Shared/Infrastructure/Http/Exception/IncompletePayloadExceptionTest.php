<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http\Exception;

use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * La excepción lleva dos cosas para dos lectores: el mensaje, que va al log, y el contexto, que
 * HandlerExceptions copia en `data` para que la respuesta diga qué campos faltan.
 */
#[CoversClass(IncompletePayloadException::class)]
final class IncompletePayloadExceptionTest extends TestCase
{
    /**
     * Es la excepción la que pone la etiqueta `missingFields`, no el manejador: así el manejador puede
     * copiar el contexto de cualquier excepción sin conocer su clase.
     */
    #[Test]
    public function it_labels_the_fields_it_receives_as_missing_fields(): void
    {
        $exception = new IncompletePayloadException('Faltan campos', ['email', 'rawPassword']);

        self::assertSame(['missingFields' => ['email', 'rawPassword']], $exception->context());
    }

    #[Test]
    public function it_keeps_its_message_for_the_log(): void
    {
        $exception = new IncompletePayloadException('El payload no está completo, faltan: ["email"]', ['email']);

        self::assertSame('El payload no está completo, faltan: ["email"]', $exception->getMessage());
    }
}
