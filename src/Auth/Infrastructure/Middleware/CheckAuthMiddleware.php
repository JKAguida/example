<?php
namespace App\Auth\Infrastructure\Middleware;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Application\Security\TokenValidatorInterface;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;



final class CheckAuthMiddleware implements HandlerInterface{
    public function __construct(
        private readonly TokenValidatorInterface $tokenValidator,
        private readonly Request $req
    ){}

    public function execute():void {
        $token = $this->getBearerToken($this->req->authorization());
        if(!$token) throw new InvalidTokenException("No se encontró el token");
        $decoded = $this->tokenValidator->verify($token);
        $this->req->setUserId($decoded['sub']);
    }

    // La cabecera es "Bearer <token>" y nada más (RFC 6750): el esquema sin distinguir mayúsculas, uno o
    // más espacios y el token. Lo que venga detrás del token hace que no valga. Los espacios y tabuladores
    // de los extremos no son parte del valor de una cabecera (RFC 9110), por eso se quitan antes.
    private function getBearerToken(?string $header):?string {
        if ($header === null) return null;
        if (preg_match('/^Bearer +(\S+)\z/i', trim($header, " \t"), $matches) !== 1) return null;
        return $matches[1];
    }
}