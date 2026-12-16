<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Application\DTO\ResendConfirmationRequestDTO;
use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\Entity\VerificationToken;
use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\Port\TransactionManagerInterface;


use App\Auth\Domain\Events\ConfirmationTokenResent;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Shared\Application\Port\EventDispatcherInterface;

final class ResendConfirmationAccountToken {
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly VerificationTokenRepositoryInterface $verificationTokenRepository,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly AttemptLimiterInterface $attemptLimiter
    ){}

    public function execute(ResendConfirmationRequestDTO $request):void {
        $email = Email::create($request->email());

        // Antes de buscar la cuenta: si no, el 429 diría qué emails tienen una cuenta sin confirmar. La ip va primero
        // para que una ya bloqueada no gaste el cupo de direcciones ajenas.
        $this->attemptLimiter->hit(
            AuthAttemptLimits::emailsByIp($request->ip()),
            AuthAttemptLimits::confirmationByEmail($email)
        );

        $userExists = $this->userRepository->findByEmail($email);
        if(!$userExists) return;
        if($userExists->isVerified()) return;
        $verificationToken = VerificationToken::create(
            TokenType::EmailConfirmation,
            $userExists->userId()
        );

        // begin() va fuera del try: si falla, no hay transacción que deshacer, y el rollback del catch
        // lanzaría otro error que taparía a este.
        $this->transactionManager->begin();
        try {
            $this->verificationTokenRepository->deleteAllByTokenType($userExists->userId(),TokenType::EmailConfirmation);
            $this->verificationTokenRepository->save($verificationToken);
            $this->transactionManager->commit();
        } catch (\Throwable $th) {
            $this->transactionManager->rollback();
            throw $th;
        }
        $event = ConfirmationTokenResent::create(
            $userExists->userId(),
            $email,
            $userExists->userName(),
            $verificationToken->tokenValue()
        );
        $this->eventDispatcher->dispatch($event);
    }
}