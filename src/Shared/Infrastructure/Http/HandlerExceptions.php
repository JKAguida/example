<?php

namespace App\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Response;

use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;

use App\Auth\Domain\Exception\AccountNotVerifiedException;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\InvalidTokenTypeException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Shared\Domain\Exception\NotAuthorizedException;
use App\Shared\Infrastructure\Http\Exception\InvalidPathException;
use App\Shared\Domain\Exception\ExceptionContextInterface;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Auth\Application\Security\Exception\AccessTokenExpiredException;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Exception\WorkoutAlreadyFinishedException;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\Exception\PlannedActivityNotFoundException;



final class HandlerExceptions {
    /** @var array<class-string,array{status_code:int,code:string,msg:string}> */
    private array $code_map = [
        CorruptedPersistedDataException::class => [
            'status_code' => 500,
            'code' => 'CORRUPTED_DATA',
            'msg' => 'Ha ocurrido un error interno, intente más tarde.'
        ],
        BadConfigurationException::class => [
            'status_code' => 500,
            'code' => 'BAD_CONFIGURATION',
            'msg' => 'Ha ocurrido un error interno, intente más tarde.'
        ],
        InvalidInputException::class => [
            'status_code' => 400,
            'code' => 'INVALID_INPUT',
            'msg' => 'El valor recibido no es válido, ingrese un valor correcto.'
        ],
        // Lleva en `data` los segundos que hay que esperar (ExceptionContextInterface).
        TooManyAttemptsException::class => [
            'status_code' => 429,
            'code' => 'TOO_MANY_ATTEMPTS',
            'msg' => 'Demasiados intentos. Vuelve a intentarlo más tarde.'
        ],
        AccountNotVerifiedException::class => [
            'status_code' => 401,
            'code' => 'NOT_VERIFIED',
            'msg' => 'La cuenta aún no ha sido verificada, revise su email para confirmar la cuenta.'
        ],
        EmailAlreadyExistsException::class => [
            'status_code'=> 409,
            'code' => 'UNIQUE_EXCEPTION',
            'msg' => 'El usuario ya está registrado.'
        ],
        InvalidCredentialsException::class => [
            'status_code'=> 401,
            'code' => 'BAD_CREDENTIALS',
            'msg' => 'Las credenciales de autenticación son incorrectas.'
        ],
        InvalidTokenException::class => [
            'status_code'=> 401,
            'code' => 'TOKEN_INVALID',
            'msg' => 'El token no es válido.'
        ],
        InvalidTokenTypeException::class => [
            'status_code'=> 401,
            'code' => 'TOKEN_INVALID',
            'msg' => 'El token no es válido.'
        ],
        TokenExpiredException::class => [
            'status_code'=> 401,
            'code' => 'TOKEN_EXPIRED',
            'msg' => 'El token ha expirado, solicite uno nuevo.'
        ],
        AccessTokenExpiredException::class => [
            'status_code'=> 401,
            'code' => 'ACCESS_TOKEN_EXPIRED',
            'msg' => 'El token ha expirado.'
        ],
        InvalidPathException::class => [
            'status_code'=> 404,
            'code' => 'NOT_FOUND',
            'msg' => 'El recurso solicitado no existe.'
        ],
        IncompletePayloadException::class => [
            'status_code'=> 400,
            'code' => 'INCOMPLETE_PAYLOAD',
            'msg' => 'No se han recibido todos los datos requeridos.'
        ],
        NotAuthorizedException::class => [
            'status_code'=> 403,
            'code' => 'NOT_AUTHORIZED',
            'msg' => 'No tienes los permisos para acceder al recurso.'
        ],
        // Un ejercicio ajeno, uno que no existe y un id mal escrito salen igual: no se revela de quién es un id.
        ExerciseNotFoundException::class => [
            'status_code'=> 404,
            'code' => 'NOT_FOUND',
            'msg' => 'El ejercicio no existe.'
        ],
        ExerciseNameAlreadyExistsException::class => [
            'status_code'=> 409,
            'code' => 'UNIQUE_EXCEPTION',
            'msg' => 'Ya tienes un ejercicio con ese nombre.'
        ],
        // Lleva en `data` los nombres de las rutinas que lo usan (ExceptionContextInterface).
        ExerciseInUseException::class => [
            'status_code'=> 409,
            'code' => 'EXERCISE_IN_USE',
            'msg' => 'El ejercicio está en alguna de tus rutinas: quítalo de ellas antes de borrarlo.'
        ],
        // Como los ejercicios: ajena, inexistente o con el id mal escrito salen igual.
        RoutineNotFoundException::class => [
            'status_code'=> 404,
            'code' => 'NOT_FOUND',
            'msg' => 'La rutina no existe.'
        ],
        RoutineNameAlreadyExistsException::class => [
            'status_code'=> 409,
            'code' => 'UNIQUE_EXCEPTION',
            'msg' => 'Ya tienes una rutina con ese nombre.'
        ],
        // Sin datos en `data`: el front pide la sesión en curso otra vez (GET /training/workouts/in-progress).
        WorkoutInProgressConflictException::class => [
            'status_code'=> 409,
            'code' => 'WORKOUT_CONFLICT',
            'msg' => 'La sesión en curso cambió en otro dispositivo.'
        ],
        WorkoutAlreadyFinishedException::class => [
            'status_code'=> 409,
            'code' => 'WORKOUT_FINISHED',
            'msg' => 'Esta sesión ya se terminó y no se puede continuar.'
        ],
        // Como las rutinas: ajena, inexistente o con el id mal escrito salen igual.
        DayTemplateNotFoundException::class => [
            'status_code'=> 404,
            'code' => 'NOT_FOUND',
            'msg' => 'La plantilla no existe.'
        ],
        DayTemplateNameAlreadyExistsException::class => [
            'status_code'=> 409,
            'code' => 'UNIQUE_EXCEPTION',
            'msg' => 'Ya tienes una plantilla con ese nombre.'
        ],
        PlannedActivityNotFoundException::class => [
            'status_code'=> 404,
            'code' => 'NOT_FOUND',
            'msg' => 'La actividad no está en ese día.'
        ],
    ];

    public function handle(
        \Throwable $exception,
        string $method,
        string $path
    ):Response{
        $exceptionClass = $exception::class;
        if(!isset($this->code_map[$exceptionClass])){
            $msg = "Ha ocurrido un error en el servidor.";
            $status_code = 500;    
            $code = "SERVER_ERROR";    
            $status = 'error';
        }else{
            $msg = $this->code_map[$exceptionClass]['msg'];
            $status_code = $this->code_map[$exceptionClass]['status_code'];    
            $code = $this->code_map[$exceptionClass]['code'];    
            $status = 'error';
        }

        $prev = $exception->getPrevious();
        error_log(self::oneLine("[".$status_code."][".$code."] [".$method ." - ". $path."]: ".$exception->getMessage().(isset($prev)?$prev:'')));
        
        $data = null;
        if($exception instanceof ExceptionContextInterface){
            $data = $exception->context();
        }
        return new Response(
            msg:$msg,
            status_code:$status_code,
            code:$code,
            status:$status,
            data:$data
        );
    }

    /**
     * Una entrada del log ocupa siempre una línea (CWE-117). La ruta, el método y a veces el mensaje los
     * escribe el cliente: un salto de línea en ellos dejaba en el log una entrada inventada. Se escapa la
     * entrada entera, también la traza de la excepción previa, para que la garantía no dependa de quién
     * escriba cada mensaje. Los caracteres de control salen como `\n`, `\r`, `\t` o `\xHH`, y los tres que
     * algunos visores toman por fin de línea (NEL, U+2028, U+2029) como `\u{…}`. Se hace con strtr y una
     * tabla fija, sin expresiones regulares: no falla con bytes que no son UTF-8 válido.
     * Límite aceptado: la barra invertida no se escapa, así que un `\n` escrito como texto se ve igual que
     * un salto escapado; no crea una línea nueva.
     */
    private static function oneLine(string $entry):string{
        $escapes = ["\n"=>'\n', "\r"=>'\r', "\t"=>'\t', "\u{85}"=>'\u{85}', "\u{2028}"=>'\u{2028}', "\u{2029}"=>'\u{2029}'];
        foreach([...range(0x00, 0x1F), 0x7F] as $byte){
            $escapes[chr($byte)] ??= sprintf('\x%02X', $byte);
        }
        return strtr($entry, $escapes);
    }
}