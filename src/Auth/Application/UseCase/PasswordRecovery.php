<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Application\DTO\PasswordRecoveryRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Application\Port\EventDispatcherInterface;
use App\Auth\Domain\Events\PasswordRecoveryRequested;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\Email;

final class PasswordRecovery {
    public function __construct(
        private readonly VerificationTokenRepositoryInterface $verificationTokenRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly AttemptLimiterInterface $attemptLimiter
    ) {}

    public function passwordRecoveryRequest(PasswordRecoveryRequestDTO $request):void{
        $emailVO = Email::create($request->email());

        // Antes de buscar la cuenta: si no, el 429 diría qué emails tienen cuenta. La ip va primero para que una ya
        // bloqueada no gaste el cupo de direcciones ajenas.
        $this->attemptLimiter->hit(
            AuthAttemptLimits::emailsByIp($request->ip()),
            AuthAttemptLimits::recoveryByEmail($emailVO)
        );

        $user = $this->userRepository->findByEmail($emailVO);
        if(!$user) return;

        $tokenType = TokenType::PasswordRecovery;
        $verificationToken = VerificationToken::create(
            $tokenType,
            $user->userId()
        );
        $this->transactionManager->begin();
        try {
            $this->verificationTokenRepository->deleteAllByTokenType($user->userId(),$tokenType);
            $this->verificationTokenRepository->save($verificationToken);
            $this->transactionManager->commit();
        } catch (\Throwable $th) {
            $this->transactionManager->rollback();
            throw $th;
        }

        $event = PasswordRecoveryRequested::create($user->userId(),$emailVO,$user->userName(),$verificationToken->tokenValue());
        
        $this->eventDispatcher->dispatch($event);
    }
}