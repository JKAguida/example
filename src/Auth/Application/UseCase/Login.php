<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Application\DTO\LoginRequestDTO;
use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\Service\PasswordHashInterface;
use App\Auth\Application\Security\TokenGeneratorInterface;
use App\Auth\Application\Security\RefreshTokenCookie;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\Exception\InvalidCredentialsException;
use App\Auth\Domain\Exception\AccountNotVerifiedException;
use App\Auth\Domain\Entity\RefreshToken;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Application\Port\CookieManagerInterface;
use App\Shared\Application\Port\AttemptLimiterInterface;


final class Login {
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordHashInterface $passwordHash,
        private readonly TokenGeneratorInterface $tokenGenerator,
        private readonly RefreshTokenRepositoryInterface $refreshTokenRepository,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly CookieManagerInterface $cookieManager,
        private readonly AttemptLimiterInterface $attemptLimiter
    ){}

    public function login(LoginRequestDTO $data): LoginResponseDTO {
        $email = Email::create($data->email());
        // Contar el intento antes de buscar la cuenta: así el límite no dice qué emails existen, y dos peticiones a la
        // vez no se cuelan. El orden importa (ver AuthAttemptLimits).
        $emailAndIpLimit = AuthAttemptLimits::loginByEmailAndIp($email, $data->ip());
        $this->attemptLimiter->hit(
            $emailAndIpLimit,
            AuthAttemptLimits::loginByIp($data->ip()),
            AuthAttemptLimits::loginByEmail($email)
        );
        // Buscar al usuario
        $userExist = $this->userRepository->findByEmail($email);
        if(!$userExist) throw new InvalidCredentialsException();
        // Validar la contraseña
        if( !$this->passwordHash->verify(RawPassword::fromString($data->rawPassword()),$userExist->password()) ) throw new InvalidCredentialsException();
        // Acertar borra solo este contador: borrar el de la ip dejaría seguir probando cuentas ajenas a quien entre en la
        // suya de vez en cuando.
        $this->attemptLimiter->clear($emailAndIpLimit);
        // Validar la confirmacion de la cuenta. Va después de la contraseña: "no confirmada" revela que la
        // cuenta existe, así que solo se le dice a quien la acierta.
        if(!$userExist->isVerified()) throw new AccountNotVerifiedException("La cuenta no ha sido confirmada");
        
        $this->transactionManager->begin();
        try {
            // Generar el access token 
            $accessToken = $this->tokenGenerator->generate($userExist->userId());
            // Generar el refresh token
            $refreshToken = RefreshToken::generate(
                $userExist->userId(),
                $data->userAgent(),
                $data->ip()
            );
            // Persistir el refresh token
            $this->refreshTokenRepository->save($refreshToken);
            $this->transactionManager->commit();
        } catch (\Throwable $th) {
            $this->transactionManager->rollback();
            throw $th;
        }
            
        if( $this->passwordHash->needsRehash($userExist->password()) ){
            $nwHash = $this->passwordHash->hash(RawPassword::fromString($data->rawPassword()));
            $userExist->changePassword($nwHash);
            try {
                $this->userRepository->save($userExist);
            } catch (\Throwable $th) {
                $strTh = $th->getMessage();
                if($strTh){
                    error_log($strTh);
                }
            }
        };

        try {
            $this->cookieManager->set(
                RefreshTokenCookie::NAME,
                $refreshToken->tokenValue()->value(),
                [
                    "expires" => time() + (7*24*60*60),
                    "httpOnly" => true,
                    "secure" => true,
                    "sameSite" => "Lax"
                ]
            );  
        } catch (\Throwable $th) {
            $this->refreshTokenRepository->delete($refreshToken->tokenId());
            throw $th;
        }
        
        // Retornar el DTO
        return new LoginResponseDTO($accessToken);
    }
}