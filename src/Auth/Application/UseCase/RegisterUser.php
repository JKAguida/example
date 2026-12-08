<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;

use App\Shared\Application\Port\EventDispatcherInterface;
use App\Shared\Application\Port\TransactionManagerInterface;

use App\Auth\Application\Service\CreateUserService;

use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Auth\Domain\ValueObject\Email;

final class RegisterUser {
    public function __construct(
        private readonly CreateUserService $createUserService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TransactionManagerInterface $transactionManager
    ){}

    public function execute(RegisterUserRequestDTO $userData):void{
        $this->transactionManager->begin();
        try {
            // Guardar la entidad
            $user = $this->createUserService->execute($userData);
            $this->transactionManager->commit();
        }catch(EmailAlreadyExistsException){
            // Registro público: no se le dice a quien llama que el email ya tiene cuenta. No se crea nada,
            // se avisa a la cuenta que ya existía y se termina igual que un registro correcto.
            $this->transactionManager->rollback();
            $this->announceAttemptWithExistingEmail($userData);
            return;
        }catch(\Throwable $e){
            $this->transactionManager->rollback();
            throw $e;
        }

        // Despachar eventos
        foreach ($user->pullDomainEvents() as $event) {
            $this->eventDispatcher->dispatch($event);
        }

    }

    /**
     * El aviso lleva los datos guardados de la cuenta, no los que tecleó quien intentó registrarse.
     * Email::create() no falla aquí: CreateUserService ya validó ese mismo email antes de buscarlo.
     */
    private function announceAttemptWithExistingEmail(RegisterUserRequestDTO $userData):void{
        $existingUser = $this->userRepository->findByEmail(Email::create($userData->email()));
        // Si la cuenta ya no está, no queda nadie a quien avisar.
        if(!$existingUser) return;

        $this->eventDispatcher->dispatch(
            RegistrationAttemptedWithExistingEmail::create(
                $existingUser->userId(),
                $existingUser->email(),
                $existingUser->userName()
            )
        );
    }
}