<?php

declare(strict_types=1);

namespace Tests\Support\Http;

use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use Throwable;

/**
 * Lo que repiten los tests de controllers: ejecutar uno, capturar lo que escribe (Response::send() hace
 * echo) y el status, que es estado global de PHP. Lo usan los tests de Training; los de Auth tienen sus
 * propias copias (deuda anotada en CLAUDE.md).
 *
 * Quien lo use llama a startCapturing() en setUp() y a stopCapturing() en tearDown().
 */
trait RunsControllers
{
    /** Un status que ninguna respuesta usa: si sigue ahí, nadie respondió. */
    private int $statusNotSent = 599;

    private string $sentBody = '';

    protected function startCapturing(): void
    {
        $this->sentBody = '';
        http_response_code($this->statusNotSent);
    }

    protected function stopCapturing(): void
    {
        http_response_code(200);
    }

    /** Ejecuta el controller y guarda lo que escribió, falle o no. */
    protected function handle(HandlerInterface $controller): void
    {
        ob_start();
        try {
            $controller->execute();
        } finally {
            $this->sentBody = (string) ob_get_clean();
        }
    }

    protected function failureOf(HandlerInterface $controller): Throwable
    {
        try {
            $this->handle($controller);
        } catch (Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el controller dejara salir un error');
    }

    /** @return array<string, mixed> el sobre JSON que se envió */
    protected function sentJson(): array
    {
        $json = json_decode($this->sentBody, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return $json;
    }

    protected function assertNothingWasSent(): void
    {
        self::assertSame('', $this->sentBody);
        self::assertSame($this->statusNotSent, http_response_code());
    }
}
