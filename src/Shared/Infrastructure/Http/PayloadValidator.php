<?php

namespace App\Shared\Infrastructure\Http;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Domain\Exception\InvalidInputException;

final class PayloadValidator {
    /**
     * Presencia y tipo: cada campo esperado está (isset) y es texto. Si el valor vale o no lo deciden
     * después los value objects.
     *
     * @param ?array<string,mixed> $payload
     * @param list<string> $expectedData
     * 
    */
    public static function validate(?array $payload,array $expectedData):void{
        $notFound = [];
        if(!$payload) throw new IncompletePayloadException("El payload viene vacío. Se esperaban: ".json_encode($expectedData),$expectedData);
        foreach($expectedData as $value){
            if(!isset($payload[$value])) $notFound[] = $value;
        }

        if(count($notFound)>0){
            throw new IncompletePayloadException("El payload no está completo, faltan: ".json_encode($notFound),$notFound);
        }

        // Todo lo que leen los controllers es texto. Una lista o un objeto acabaría en un TypeError (500) al
        // armar el DTO, y un número o un booleano PHP lo convertiría en texto sin avisar. El mensaje nombra
        // los campos y no copia los valores, que pueden ser un email o una contraseña.
        $notText = array_values(array_filter($expectedData, fn(string $field) => !is_string($payload[$field])));
        if(count($notText)>0){
            throw new InvalidInputException("Campos que no son texto: ".json_encode($notText));
        }
    }

    /**
     * Campos que son una lista JSON (las entradas de una rutina): tienen que estar, como en validate(), y ser una
     * lista, no un objeto ni un valor suelto. Qué lleva cada elemento no lo sabe este validador compartido: lo
     * comprueba el controller de su contexto. Una lista vacía pasa: cuántos elementos valen lo decide el dominio.
     *
     * @param ?array<mixed> $payload
     * @param list<string> $listFields
     */
    public static function validateList(?array $payload,array $listFields):void{
        $notFound = array_values(array_filter($listFields, fn(string $field) => !isset($payload[$field])));
        if(count($notFound)>0){
            throw new IncompletePayloadException("El payload no está completo, faltan: ".json_encode($notFound),$notFound);
        }
        $notList = array_values(array_filter($listFields, fn(string $field) => !is_array($payload[$field]) || !array_is_list($payload[$field])));
        if(count($notList)>0){
            throw new InvalidInputException("Campos que no son una lista: ".json_encode($notList));
        }
    }

    /**
     * Campos opcionales: pueden faltar o venir en null, y si vienen con algo tiene que ser texto, por lo mismo
     * que en validate(). Sin cuerpo no hay nada que comprobar: isset() sobre null es false.
     *
     * @param ?array<mixed> $payload
     * @param list<string> $optionalData
     */
    public static function validateOptional(?array $payload,array $optionalData):void{
        $notText = array_values(array_filter($optionalData, fn(string $field) => isset($payload[$field]) && !is_string($payload[$field])));
        if(count($notText)>0){
            throw new InvalidInputException("Campos opcionales que no son texto: ".json_encode($notText));
        }
    }
}