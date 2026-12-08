<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\TokenType;

use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\Service\PasswordHashInterface;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\Exception\InvalidCredentialsException;

use App\Shared\Application\Port\TransactionManagerInterface;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class AccountConfirm {
    
    public function __construct(
        private readonly VerificationTokenRepositoryInterface $verificationTokenRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordHashInterface $passwordHash,
        private readonly TransactionManagerInterface $transactionManager
    ){}

    public function confirmAccount(string $tokenValue, string $rawPassword):void{
        $tknValueObj = TokenValue::fromString($tokenValue);
        $tokenType = TokenType::EmailConfirmation;


        $tokenExist = $this->verificationTokenRepository->findByTokenValue($tknValueObj);
        if(!$tokenExist) throw new InvalidTokenException("El token no existe");
        
        $tokenExist->ensureTokenValid($tokenType);

        $userExist = $this->userRepository->findById($tokenExist->userId());
        if (!$userExist) throw new CorruptedPersistedDataException("Usuario no encontrado: ".$tokenExist->userId()->value());
       
        // Hace falta la contraseña de la cuenta, no solo el enlace. El enlace prueba que se tiene el buzón; la
        // contraseña la eligió quien se registró, que pudo ser otro con un email ajeno. Sin esto, el dueño del
        // buzón que hacía clic dejaba confirmada una cuenta cuya contraseña conocía el otro. Va después del
        // token: sin un enlace válido no se llega a probar ninguna contraseña. Fallar no gasta el enlace.
        if(!$this->passwordHash->verify(RawPassword::fromString($rawPassword), $userExist->password())){
            throw new InvalidCredentialsException("La contraseña no es la de la cuenta que se intenta confirmar: ".$userExist->userId()->value());
        }

        $userExist->confirmAccount();

        $this->transactionManager->begin();
        try {
            $this->userRepository->save($userExist);
            $this->verificationTokenRepository->delete($tokenExist->tokenId());
            $this->transactionManager->commit();
        } catch (\Throwable $th) {
            $this->transactionManager->rollback();
            throw $th;
        }
    }
}