<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Application\DTO\RegisterUserRequestDTO;

use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\Port\EventDispatcherInterface;
use App\Shared\Application\Port\TransactionManagerInterface;

use App\Auth\Application\Security\AuthAttemptLimits;
use App\Auth\Application\Service\CreateUserService;

use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Events\RegistrationAttemptedWithExistingEmail;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Auth\Domain\ValueObject\UserName;

final class RegisterUser {
    public function __construct(
        private readonly CreateUserService $createUserService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly AttemptLimiterInterface $attemptLimiter
    ){}

    /** La ip va aparte y no en el DTO: lo comparten el alta por un admin y el CLI, que no limitan intentos. */
    public function execute(RegisterUserRequestDTO $userData, string $ip):void{
        // CreateUserService vuelve a validar esto, en el mismo orden. Se hace también aquí porque lo mal escrito no
        // debe gastar intentos: hay que saberlo antes de contar.
        UserName::create($userData->userName());
        LastName::create($userData->lastName());
        $email = Email::create($userData->email());
        RawPassword::create($userData->rawPassword());

        // Antes de mirar si el email tiene cuenta, para que el 429 no lo delate, y fuera de la transacción, para que
        // un rollback no deshaga la cuenta. El orden de los límites importa: ver AuthAttemptLimits.
        $this->attemptLimiter->hit(
            AuthAttemptLimits::emailsByIp($ip),
            AuthAttemptLimits::registrationByEmail($email)
        );

        $this->transactionManager->begin();
        try {
            // Guardar la entidad
            $user = $this->createUserService->execute($userData);
            $this->transactionManager->commit();
        }catch(EmailAlreadyExistsException){
            // Registro público: no se le dice a quien llama que el email ya tiene cuenta. No se crea nada,
            // se avisa a la cuenta que ya existía y se termina igual que un registro correcto.
            $this->transactionManager->rollback();
            $this->announceAttemptWithExistingEmail($email);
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

    /** El aviso lleva los datos guardados de la cuenta, no los que tecleó quien intentó registrarse. */
    private function announceAttemptWithExistingEmail(Email $email):void{
        $existingUser = $this->userRepository->findByEmail($email);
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