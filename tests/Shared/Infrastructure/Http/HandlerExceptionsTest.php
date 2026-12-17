<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Auth\Application\Security\Exception\AccessTokenExpiredException;
use App\Auth\Domain\Exception\AccountNotVerifiedException;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\InvalidTokenTypeException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\ExceptionContextInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\NotAuthorizedException;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\Exception\InvalidPathException;
use App\Shared\Infrastructure\Http\HandlerExceptions;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutAlreadyFinishedException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Throwable;

/**
 * HandlerExceptions es el único sitio que traduce una excepción a lo que recibe el cliente. La traducción
 * es la tabla de errores de docs/decisiones/errores.md ("Manejo de errores"): cada situación → status
 * HTTP, `code` y mensaje.
 *
 * Tiene dos lectores y a cada uno le da algo distinto: al cliente, el mensaje fijo de la tabla; al log, el
 * mensaje de la excepción con todo el detalle.
 *
 * handle() devuelve un Response, que no tiene getters. Para leerlo se envía y se captura la salida, que es
 * justo lo que hace el bootstrap (`public/index.php`) con él.
 */
#[CoversClass(HandlerExceptions::class)]
#[UsesClass(Response::class)]
#[UsesClass(AccessTokenExpiredException::class)]
#[UsesClass(AccountNotVerifiedException::class)]
#[UsesClass(EmailAlreadyExistsException::class)]
#[UsesClass(InvalidCredentialsException::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(InvalidTokenTypeException::class)]
#[UsesClass(TokenExpiredException::class)]
#[UsesClass(CorruptedPersistedDataException::class)]
#[UsesClass(InvalidInputException::class)]
#[UsesClass(NotAuthorizedException::class)]
#[UsesClass(BadConfigurationException::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(InvalidPathException::class)]
#[UsesClass(ExerciseNotFoundException::class)]
#[UsesClass(ExerciseNameAlreadyExistsException::class)]
#[UsesClass(ExerciseInUseException::class)]
#[UsesClass(RoutineNotFoundException::class)]
#[UsesClass(RoutineNameAlreadyExistsException::class)]
#[UsesClass(WorkoutInProgressConflictException::class)]
#[UsesClass(WorkoutAlreadyFinishedException::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
#[UsesClass(DayTemplateNameAlreadyExistsException::class)]
#[UsesClass(PlannedActivityNotFoundException::class)]
#[UsesClass(TooManyAttemptsException::class)]
final class HandlerExceptionsTest extends TestCase
{
    /** Mensaje que llevan las excepciones de estos tests: va al log y el cliente no debe leerlo nunca. */
    private const ONLY_FOR_THE_LOG = 'detalle escrito solo para el log';

    private const INTERNAL_ERROR = 'Ha ocurrido un error interno, intente más tarde.';
    private const SERVER_ERROR = 'Ha ocurrido un error en el servidor.';

    /** El status HTTP es estado global del proceso: cada test parte de 200 y lo deja en 200. */
    protected function setUp(): void
    {
        http_response_code(200);
    }

    protected function tearDown(): void
    {
        http_response_code(200);
    }

    // ---- La tabla de errores ----

    /**
     * El mensaje al cliente sale siempre de la tabla, nunca de la excepción: por eso todas llevan aquí un
     * mensaje propio y se comprueba que no aparece en la respuesta.
     */
    #[Test]
    #[DataProvider('errorTable')]
    public function it_answers_each_exception_with_its_row_of_the_error_table(
        Throwable $exception,
        int $status,
        string $code,
        string $msg,
    ): void {
        $handled = self::handle($exception);

        self::assertSame($status, $handled['status']);
        self::assertSame('error', $handled['envelope']['status']);
        self::assertSame($code, $handled['envelope']['code']);
        self::assertSame($msg, $handled['envelope']['msg']);
        self::assertStringNotContainsString(self::ONLY_FOR_THE_LOG, self::everythingTheClientReads($handled));
    }

    /**
     * La tabla de CLAUDE.md, con el mensaje que el front muestra en cada caso. Una fila por excepción
     * registrada en HandlerExceptions.
     *
     * @return array<string, array{Throwable, int, string, string}>
     */
    public static function errorTable(): array
    {
        $log = self::ONLY_FOR_THE_LOG;

        return [
            'access token vencido' => [
                new AccessTokenExpiredException($log), 401, 'ACCESS_TOKEN_EXPIRED',
                'El token ha expirado.',
            ],
            'token de verificación vencido' => [
                new TokenExpiredException($log), 401, 'TOKEN_EXPIRED',
                'El token ha expirado, solicite uno nuevo.',
            ],
            'token que no existe' => [
                new InvalidTokenException($log), 401, 'TOKEN_INVALID',
                'El token no es válido.',
            ],
            'token de otro flujo' => [
                new InvalidTokenTypeException($log), 401, 'TOKEN_INVALID',
                'El token no es válido.',
            ],
            'credenciales malas' => [
                new InvalidCredentialsException($log), 401, 'BAD_CREDENTIALS',
                'Las credenciales de autenticación son incorrectas.',
            ],
            'cuenta sin verificar' => [
                new AccountNotVerifiedException($log), 401, 'NOT_VERIFIED',
                'La cuenta aún no ha sido verificada, revise su email para confirmar la cuenta.',
            ],
            'email ya registrado' => [
                new EmailAlreadyExistsException($log), 409, 'UNIQUE_EXCEPTION',
                'El usuario ya está registrado.',
            ],
            'payload incompleto' => [
                new IncompletePayloadException($log, ['email']), 400, 'INCOMPLETE_PAYLOAD',
                'No se han recibido todos los datos requeridos.',
            ],
            'valor inválido del cliente' => [
                new InvalidInputException($log), 400, 'INVALID_INPUT',
                'El valor recibido no es válido, ingrese un valor correcto.',
            ],
            'ruta no encontrada' => [
                new InvalidPathException($log), 404, 'NOT_FOUND',
                'El recurso solicitado no existe.',
            ],
            'no autorizado' => [
                new NotAuthorizedException($log), 403, 'NOT_AUTHORIZED',
                'No tienes los permisos para acceder al recurso.',
            ],
            // El mismo code que una ruta que no existe: un ejercicio ajeno, uno inexistente y un id mal
            // escrito salen igual, sin decir que el id es de otro.
            'ejercicio que no existe o no es del usuario' => [
                new ExerciseNotFoundException($log), 404, 'NOT_FOUND',
                'El ejercicio no existe.',
            ],
            'nombre de ejercicio repetido' => [
                new ExerciseNameAlreadyExistsException($log), 409, 'UNIQUE_EXCEPTION',
                'Ya tienes un ejercicio con ese nombre.',
            ],
            'ejercicio que está en alguna rutina' => [
                new ExerciseInUseException(['Torso'], $log), 409, 'EXERCISE_IN_USE',
                'El ejercicio está en alguna de tus rutinas: quítalo de ellas antes de borrarlo.',
            ],
            'rutina que no existe o no es del usuario' => [
                new RoutineNotFoundException($log), 404, 'NOT_FOUND',
                'La rutina no existe.',
            ],
            'nombre de rutina repetido' => [
                new RoutineNameAlreadyExistsException($log), 409, 'UNIQUE_EXCEPTION',
                'Ya tienes una rutina con ese nombre.',
            ],
            // Sin `data`: el front pide otra vez la sesión en curso y sigue desde ahí.
            'sesión en curso que cambió en otro dispositivo' => [
                new WorkoutInProgressConflictException($log), 409, 'WORKOUT_CONFLICT',
                'La sesión en curso cambió en otro dispositivo.',
            ],
            'sesión que ya se terminó' => [
                new WorkoutAlreadyFinishedException($log), 409, 'WORKOUT_FINISHED',
                'Esta sesión ya se terminó y no se puede continuar.',
            ],
            'plantilla de día que no existe o no es del usuario' => [
                new DayTemplateNotFoundException($log), 404, 'NOT_FOUND',
                'La plantilla no existe.',
            ],
            'nombre de plantilla de día repetido' => [
                new DayTemplateNameAlreadyExistsException($log), 409, 'UNIQUE_EXCEPTION',
                'Ya tienes una plantilla con ese nombre.',
            ],
            'actividad que no está en ese día del usuario' => [
                new PlannedActivityNotFoundException($log), 404, 'NOT_FOUND',
                'La actividad no está en ese día.',
            ],
            'demasiados intentos' => [
                new TooManyAttemptsException($log, 60), 429, 'TOO_MANY_ATTEMPTS',
                'Demasiados intentos. Vuelve a intentarlo más tarde.',
            ],
            'dato corrupto' => [
                new CorruptedPersistedDataException($log), 500, 'CORRUPTED_DATA',
                self::INTERNAL_ERROR,
            ],
            'configuración incorrecta' => [
                new BadConfigurationException($log), 500, 'BAD_CONFIGURATION',
                self::INTERNAL_ERROR,
            ],
        ];
    }

    /**
     * Guarda de la tabla de arriba: si alguien registra una excepción nueva en el manejador (o quita una)
     * y no toca la tabla de este test, falla aquí en vez de quedar una fila sin probar. Es el único test
     * que mira dentro de la clase (lee el mapa privado por reflexión); no hay otra forma de saber qué
     * excepciones conoce.
     */
    #[Test]
    public function the_error_table_of_this_test_has_one_row_for_every_registered_exception(): void
    {
        $map = (new ReflectionProperty(HandlerExceptions::class, 'code_map'))->getValue(new HandlerExceptions());
        self::assertIsArray($map);
        $registered = array_keys($map);
        $tested = array_values(array_map(
            static fn (array $row): string => $row[0]::class,
            self::errorTable(),
        ));

        sort($registered);
        sort($tested);
        self::assertSame($registered, $tested);
    }

    /** Un número, no un texto: el front calcula los minutos con él. */
    #[Test]
    public function too_many_attempts_sends_the_seconds_to_wait_in_data(): void
    {
        $handled = self::handle(new TooManyAttemptsException('login: ip', 754));

        self::assertSame(['retryAfterSeconds' => 754], $handled['envelope']['data']);
        self::assertStringContainsString('login: ip', $handled['log']);
    }

    /**
     * Las rutinas que usan el ejercicio van en `data` (el front las enseña) y no en el log: son nombres que
     * escribió el usuario, como los de los ejercicios, que tampoco llegan al log.
     */
    #[Test]
    public function an_exercise_in_use_sends_the_names_of_the_routines_in_data_and_not_to_the_log(): void
    {
        $handled = self::handle(new ExerciseInUseException(['Torso', 'Día 1: pierna']));

        self::assertSame(['routines' => ['Torso', 'Día 1: pierna']], $handled['envelope']['data']);
        self::assertStringNotContainsString('Torso', $handled['log']);
    }

    /**
     * "El token no existe" y "el token es de otro flujo" son dos excepciones distintas para el log, pero
     * la respuesta es la misma byte a byte: quien prueba tokens no puede saber cuál de las dos pasó.
     */
    #[Test]
    public function a_token_that_does_not_exist_and_one_of_another_flow_get_the_same_answer(): void
    {
        $doesNotExist = self::handle(new InvalidTokenException());
        $anotherFlow = self::handle(new InvalidTokenTypeException());

        self::assertSame($doesNotExist['status'], $anotherFlow['status']);
        self::assertSame($doesNotExist['body'], $anotherFlow['body']);
    }

    /**
     * Lo que no está en la tabla sale como 500 SERVER_ERROR, también los errores de PHP (TypeError).
     *
     * El mapa se consulta por clase exacta: pertenecer a la misma familia que una excepción registrada no
     * basta. Aquí se ve con \InvalidArgumentException, la clase padre de InvalidInputException (400) y de
     * CorruptedPersistedDataException (500). El caso contrario, una subclase de una registrada, no se
     * puede escribir: las trece son `final`.
     */
    #[Test]
    #[DataProvider('exceptionsOutOfTheTable')]
    public function an_exception_that_is_not_in_the_table_is_a_500_server_error(Throwable $exception): void
    {
        $handled = self::handle($exception);

        self::assertSame(500, $handled['status']);
        self::assertSame('error', $handled['envelope']['status']);
        self::assertSame('SERVER_ERROR', $handled['envelope']['code']);
        self::assertSame(self::SERVER_ERROR, $handled['envelope']['msg']);
    }

    /** @return array<string, array{Throwable}> */
    public static function exceptionsOutOfTheTable(): array
    {
        return [
            'una excepción cualquiera'             => [new \RuntimeException(self::ONLY_FOR_THE_LOG)],
            'un error de PHP'                      => [new \TypeError(self::ONLY_FOR_THE_LOG)],
            'la clase padre de una de la tabla'    => [new \InvalidArgumentException(self::ONLY_FOR_THE_LOG)],
            'la clase base de todas (\Exception)' => [new \Exception(self::ONLY_FOR_THE_LOG)],
        ];
    }

    // ---- El sobre de un error ----

    #[Test]
    public function an_error_without_context_has_no_data_and_no_metadata(): void
    {
        $envelope = self::handle(new InvalidCredentialsException())['envelope'];

        self::assertNull($envelope['data']);
        self::assertNull($envelope['metadata']);
    }

    /** Así la respuesta dice qué campos faltó mandar: van en `data.missingFields`. */
    #[Test]
    public function it_copies_the_context_of_the_exception_into_data(): void
    {
        $exception = new IncompletePayloadException(self::ONLY_FOR_THE_LOG, ['email', 'rawPassword']);

        $envelope = self::handle($exception)['envelope'];

        self::assertSame(['missingFields' => ['email', 'rawPassword']], $envelope['data']);
    }

    /**
     * El manejador pregunta "¿traes contexto?" por la interfaz, sin conocer ninguna clase concreta: una
     * excepción que él no conoce (aquí sale como 500) también ve su contexto copiado en `data`.
     */
    #[Test]
    public function it_asks_for_the_context_through_the_interface_and_not_by_class(): void
    {
        $exception = new class (self::ONLY_FOR_THE_LOG) extends \Exception implements ExceptionContextInterface {
            public function context(): array
            {
                return ['invalidFields' => ['roleType']];
            }
        };

        $envelope = self::handle($exception)['envelope'];

        self::assertSame(['invalidFields' => ['roleType']], $envelope['data']);
    }

    // ---- Dos lectores: el cliente y el log ----

    /**
     * En un 5xx el detalle es interno (una consulta SQL, una ruta del disco, un dato guardado): el cliente
     * lee una frase genérica y el detalle, con la excepción previa incluida, solo queda en el log.
     */
    #[Test]
    #[DataProvider('serverErrors')]
    public function a_server_error_tells_the_client_nothing_and_the_log_everything(Throwable $exception): void
    {
        $handled = self::handle($exception);

        $client = self::everythingTheClientReads($handled);
        self::assertSame(500, $handled['status']);
        self::assertStringNotContainsString('users.email', $client);
        self::assertStringNotContainsString('SQLSTATE', $client);
        self::assertStringContainsString('users.email', $handled['log']);
        self::assertStringContainsString('SQLSTATE', $handled['log']);
    }

    /** @return array<string, array{Throwable}> */
    public static function serverErrors(): array
    {
        $previous = new \RuntimeException('SQLSTATE[HY000]: General error');
        $detail = 'El valor de users.email no cumple la regla';

        return [
            'dato corrupto'            => [new CorruptedPersistedDataException($detail, 0, $previous)],
            'configuración incorrecta' => [new BadConfigurationException($detail, 0, $previous)],
            'excepción desconocida'    => [new \LogicException($detail, 0, $previous)],
        ];
    }

    /**
     * Cada error deja una entrada en el log con lo necesario para encontrarlo: qué se respondió (status y
     * `code`), a qué petición (método y ruta) y por qué (el mensaje de la excepción).
     */
    #[Test]
    public function it_logs_the_status_the_code_the_method_the_path_and_the_message_of_the_exception(): void
    {
        $log = self::handle(new EmailAlreadyExistsException(), 'POST', '/auth/register')['log'];

        self::assertStringContainsString('409', $log);
        self::assertStringContainsString('UNIQUE_EXCEPTION', $log);
        self::assertStringContainsString('POST', $log);
        self::assertStringContainsString('/auth/register', $log);
        self::assertStringContainsString('El email ya está registrado', $log);
    }

    /**
     * La excepción previa es la causa: un value object que rechaza lo guardado lanza
     * CorruptedPersistedDataException con la InvalidInputException que dice qué regla falló. El log lleva
     * las dos, con la clase de la previa, para no tener que adivinar el motivo.
     */
    #[Test]
    public function it_logs_the_previous_exception_too(): void
    {
        $cause = new InvalidInputException('El email no tiene formato de email');
        $exception = new CorruptedPersistedDataException('El email guardado no cumple la regla', 0, $cause);

        $log = self::handle($exception)['log'];

        self::assertStringContainsString('El email guardado no cumple la regla', $log);
        self::assertStringContainsString(InvalidInputException::class, $log);
        self::assertStringContainsString('El email no tiene formato de email', $log);
    }

    /**
     * Cada error ocupa una sola línea del log, venga de donde venga lo que lleva (decidido el 2026-12-07).
     * La ruta la escribe el cliente: con un salto de línea (`%0A` en la URL), lo de detrás quedaba en el log
     * como una entrada aparte que nadie del servidor escribió (falsificación de registros, CWE-117).
     *
     * Es el caso de una ruta que no existe, tal como lo arma Router: la ruta llega dos veces, como `$path` y
     * dentro del mensaje. El salto se escribe como `\n`, así lo inventado se sigue viendo, pero dentro de
     * la línea del error.
     */
    #[Test]
    public function a_path_with_a_line_break_cannot_write_a_second_entry_in_the_log(): void
    {
        $forgedEntry = '[07-Dec-2026 10:00:00 UTC] [200][OK] [POST - /auth/login]: entrada inventada';
        $path = "/auth/x\n" . $forgedEntry;
        $notFound = new InvalidPathException('Ruta no econtrada: ' . $path . ' Método: GET');

        $log = self::handle($notFound, 'GET', $path)['log'];

        // El error tiene que seguir en el log: dejar de escribirlo no cuenta como arreglo.
        self::assertStringContainsString('404', $log);
        self::assertStringContainsString('NOT_FOUND', $log);
        self::assertStringContainsString('/auth/x\\n[07-Dec-2026', $log);
        self::assertCount(1, self::linesOf($log));
    }

    /**
     * Lo que se limpia es la entrada entera, no solo la ruta: un mensaje que copie algo del cliente, o el
     * método, tampoco puede partir la línea. Así la garantía no depende de quién escriba el mensaje.
     */
    #[Test]
    public function a_line_break_in_the_message_or_the_method_stays_inside_the_entry_too(): void
    {
        $log = self::handle(new InvalidInputException("primera\nsegunda"), "GET\r\nX", '/auth/me')['log'];

        self::assertCount(1, self::linesOf($log));
        self::assertStringContainsString('primera\\nsegunda', $log);
        self::assertStringContainsString('GET\\r\\nX', $log);
    }

    /**
     * La traza de la excepción previa también queda en la línea, con sus saltos escritos como `\n`. Es el
     * precio aceptado: en crudo se lee peor, pero cada error sigue siendo una sola entrada.
     */
    #[Test]
    public function the_stack_trace_of_the_previous_exception_stays_in_the_same_line(): void
    {
        $exception = new \LogicException('falló algo', 0, new \RuntimeException('la causa'));

        $log = self::handle($exception)['log'];

        self::assertCount(1, self::linesOf($log));
        self::assertStringContainsString('la causa', $log);
        self::assertStringContainsString('Stack trace:\\n#0', $log);
    }

    /**
     * Otros caracteres que algunos visores o herramientas tratan como fin de línea, y los de control en
     * general (un `\0` puede cortar la línea en algunas herramientas). Ninguno llega tal cual al log.
     */
    #[Test]
    #[DataProvider('charactersThatCanBreakALine')]
    public function other_line_breaks_and_control_characters_are_written_escaped(string $character, string $escaped): void
    {
        $log = self::handle(new InvalidInputException('antes' . $character . 'después'))['log'];

        self::assertStringNotContainsString($character, $log);
        self::assertStringContainsString('antes' . $escaped . 'después', $log);
        self::assertCount(1, self::linesOf($log));
    }

    /** @return array<string, array{string, string}> */
    public static function charactersThatCanBreakALine(): array
    {
        return [
            'retorno de carro'        => ["\r", '\\r'],
            'tabulador'               => ["\t", '\\t'],
            'tabulador vertical'      => ["\x0B", '\\x0B'],
            'salto de página'         => ["\x0C", '\\x0C'],
            'byte nulo'               => ["\x00", '\\x00'],
            'escape (colores ANSI)'   => ["\x1B", '\\x1B'],
            'DEL'                     => ["\x7F", '\\x7F'],
            'NEL (U+0085)'            => ["\u{85}", '\\u{85}'],
            'separador de línea'      => ["\u{2028}", '\\u{2028}'],
            'separador de párrafo'    => ["\u{2029}", '\\u{2029}'],
        ];
    }

    /** Una ruta con bytes que no son UTF-8 válido también se escribe, en una línea. */
    #[Test]
    public function a_path_that_is_not_valid_utf8_is_still_logged_in_one_line(): void
    {
        $path = "/auth/\xFF\xFE\nentrada inventada";

        $log = self::handle(new InvalidPathException('Ruta no econtrada'), 'GET', $path)['log'];

        self::assertStringContainsString('NOT_FOUND', $log);
        self::assertStringContainsString("/auth/\xFF\xFE\\nentrada inventada", $log);
        self::assertCount(1, self::linesOf($log));
    }

    /** @return list<string> las líneas del log; error_log() añade un salto al final de cada entrada */
    private static function linesOf(string $log): array
    {
        return explode("\n", rtrim($log, "\n"));
    }

    /**
     * Pasa la excepción por el manejador real y devuelve todo lo que sale de él: el status HTTP y el
     * cuerpo que recibe el cliente (crudo y decodificado), y lo que queda escrito en el log.
     *
     * El log se desvía a un archivo temporal aquí dentro y no en setUp(): PHPUnit 12 ya desvía error_log
     * justo antes de cada método de test (para avisar si el código escribe en el log sin que el test lo
     * espere), así que un desvío hecho en setUp() quedaría pisado. Al terminar se devuelve el destino que
     * había.
     *
     * @return array{status: int|bool, body: string, envelope: array<mixed>, log: string}
     */
    private static function handle(Throwable $exception, string $method = 'GET', string $path = '/auth/me'): array
    {
        $logFile = tempnam(sys_get_temp_dir(), 'handler-exceptions-test-');
        self::assertIsString($logFile);
        $previousTarget = ini_set('error_log', $logFile);

        try {
            self::assertIsString($previousTarget, 'No se pudo desviar error_log al archivo temporal');
            $response = (new HandlerExceptions())->handle($exception, $method, $path);
            $log = (string) file_get_contents($logFile);
        } finally {
            if (is_string($previousTarget)) {
                ini_set('error_log', $previousTarget);
            }
            unlink($logFile);
        }

        ob_start();
        try {
            $response->send();
        } finally {
            $body = (string) ob_get_clean();
        }

        $envelope = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return ['status' => http_response_code(), 'body' => $body, 'envelope' => $envelope, 'log' => $log];
    }

    /**
     * Todo el texto de la respuesta, sin los escapes de JSON (`ñ`, `\/`), para poder buscar en él.
     *
     * @param array{envelope: array<mixed>, ...} $handled
     */
    private static function everythingTheClientReads(array $handled): string
    {
        return json_encode($handled['envelope'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
