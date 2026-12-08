<?php

declare(strict_types=1);

namespace Tests\Support\Http;

use RuntimeException;

/**
 * Un `php -S` de verdad, para lo que solo existe en una petición real y no se ve dentro del proceso de
 * PHPUnit: las cabeceras que salen (`headers_list()` está vacío en CLI), el cuerpo que llega por
 * `php://input` y el `exit` de un middleware.
 *
 * Sirve los scripts de `fixtures/`, uno por clase probada: cargan la clase real, la ejecutan y devuelven
 * lo que vieron. No arranca la app: ni `public/index.php`, ni `.env`, ni base de datos.
 *
 * Uso: `start()` en `setUpBeforeClass()` y `stop()` en `tearDownAfterClass()`.
 */
final class LocalServer
{
    private const HOST = '127.0.0.1';
    private const SECONDS_TO_START = 5.0;

    /** @param resource|null $process el `php -S`; null cuando ya se paró */
    private function __construct(
        private $process,
        private readonly int $port,
        private readonly string $logFile,
    ) {
    }

    /**
     * @param array<string, string> $env el entorno COMPLETO del servidor. No hereda el de quien lanza los
     *                                   tests: así el resultado no depende de lo que haya en la terminal.
     *                                   Una variable con valor vacío no llega: PHP la descarta al lanzarlo
     */
    public static function start(array $env = []): self
    {
        $port = self::freePort();
        $logFile = (string) tempnam(sys_get_temp_dir(), 'servidor-de-tests-');

        $process = proc_open(
            [
                PHP_BINARY,
                // Tan estricto como PHPUnit, tenga lo que tenga el php.ini del equipo: cualquier aviso de
                // PHP (deprecations incluidas) se escribe en la respuesta, y sin búfer de salida eso
                // estropea el cuerpo y las cabeceras que vinieran después. El test que lo provocó falla.
                '-d', 'error_reporting=-1',
                '-d', 'display_errors=1',
                '-d', 'output_buffering=0',
                '-S', self::HOST . ':' . $port,
                '-t', __DIR__ . '/fixtures',
            ],
            // La salida del servidor va a un archivo: no ensucia la de PHPUnit y, si no arranca, dice por qué.
            [0 => ['null'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
            $pipes,
            null,
            $env,
        );
        if ($process === false) {
            throw new RuntimeException('No se pudo lanzar el servidor de tests (proc_open falló).');
        }

        $server = new self($process, $port, $logFile);
        // Red: si los tests mueren por un error fatal o un exit, sin pasar por tearDownAfterClass(), se
        // para aquí. No cubre que maten el proceso de PHPUnit con una señal (kill): el servidor queda vivo.
        register_shutdown_function($server->stop(...));
        $server->waitUntilItAnswers();

        return $server;
    }

    /** La dirección completa de un script: `url('/cors.php')` da `http://127.0.0.1:<puerto>/cors.php`. */
    public function url(string $path): string
    {
        return 'http://' . self::HOST . ':' . $this->port . $path;
    }

    /** Para el servidor y espera a que el proceso termine. Llamarlo dos veces no hace nada la segunda. */
    public function stop(): void
    {
        if ($this->process === null) {
            return;
        }

        proc_terminate($this->process);
        proc_close($this->process);
        $this->process = null;
        unlink($this->logFile);
    }

    /**
     * Le pide un puerto libre al sistema: abre un socket en el puerto 0, mira cuál le tocó y lo suelta.
     * Entre soltarlo y que el servidor lo ocupe, otro programa podría quedárselo: por eso después no basta
     * con que alguien responda en ese puerto (ver `waitUntilItAnswers()`).
     */
    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://' . self::HOST . ':0');
        if ($socket === false) {
            throw new RuntimeException('No se pudo pedir un puerto libre al sistema.');
        }
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($address, (int) strrpos($address, ':') + 1);
    }

    /**
     * Espera a que el servidor responda, con un límite. "Responde" es que `fixtures/pid.php` devuelva el
     * número de proceso del `php -S` que se lanzó aquí: si en el puerto contesta otro programa, no vale.
     */
    private function waitUntilItAnswers(): void
    {
        $deadline = microtime(true) + self::SECONDS_TO_START;
        $oneSecondPerTry = stream_context_create(['http' => ['timeout' => 1.0]]);

        while ($this->process !== null && microtime(true) < $deadline) {
            $status = proc_get_status($this->process);
            if (!$status['running']) {
                break;      // murió al arrancar; su salida dice por qué (el puerto ocupado, por ejemplo)
            }
            // La @ calla el warning de "conexión rechazada" de cada intento mientras el servidor no escucha.
            $answer = @file_get_contents($this->url('/pid.php'), false, $oneSecondPerTry);
            if ($answer === (string) $status['pid']) {
                return;
            }
            usleep(10_000);
        }

        $output = (string) file_get_contents($this->logFile);
        $this->stop();

        throw new RuntimeException(sprintf(
            "El servidor de tests no respondió en %s:%d (se le esperan %d segundos). Su salida:\n%s",
            self::HOST,
            $this->port,
            self::SECONDS_TO_START,
            $output,
        ));
    }
}
