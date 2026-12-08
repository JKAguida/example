<?php

declare(strict_types=1);

namespace Tests\Support\Http;

use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use Throwable;

/**
 * Lo que repiten los tests de controllers: ejecutar uno, capturar lo que escribe (Response::send() hace
 * echo) y el status, que es estado global de PHP. Lo usan todos los tests de controllers.
 *
 * Quien lo use llama a startCapturing() en setUp() y a stopCapturing() en tearDown(). Los nombres llevan
 * "Controller" para no chocar con los ayudantes de cada test (`failureOf(Request)`, `handle(Request)`), que
 * arman su controller y delegan aquí. run() no sirve: es un método final de TestCase.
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
    protected function runController(HandlerInterface $controller): void
    {
        ob_start();
        try {
            $controller->execute();
        } finally {
            $this->sentBody = (string) ob_get_clean();
        }
    }

    /** La excepción con la que falla el controller, que además no debe haber escrito nada antes de fallar. */
    protected function failureOfController(HandlerInterface $controller): Throwable
    {
        try {
            $this->runController($controller);
        } catch (Throwable $e) {
            self::assertSame('', $this->sentBody, 'un controller que falla no responde: la respuesta la arma el handler');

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
