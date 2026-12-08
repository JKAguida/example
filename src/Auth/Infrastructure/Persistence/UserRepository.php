<?php

namespace App\Auth\Infrastructure\Persistence;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\UserName;
use App\Auth\Domain\ValueObject\LastName;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use PDO;
use PDOException;
use DateTimeImmutable;

final class UserRepository implements UserRepositoryInterface {
    public function __construct(private readonly PDO $pdo){
    }

    public function findById(UserId $userId):?User{
        $data = [
            "userId"=>$userId->value()
        ];
        $sql = "SELECT * FROM users WHERE userId = :userId LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if($user){
            return self::reconstitute($user);
        }else{
            return null;
        }
    }

    public function findByEmail(Email $email):?User{
        $data = [
            "email"=>$email->value()
        ];
        $sql = "SELECT * FROM users WHERE email = :email LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if($user){
            return self::reconstitute($user);
        }else{
            return null;
        }
    }
    
    public function save(User $user):void{
        $data = [
            "userId"=>$user->userId()->value(), 
            "userName"=>$user->userName()->value(), 
            "lastName"=>$user->lastName()->value(), 
            "email"=>$user->email()->value(), 
            "pass"=>$user->password()->value(), 
            "isVerified"=>(int)$user->isVerified(), 
            "createdAt"=>$user->createdAt()->format('Y-m-d H:i:s'), 
            "updatedAt"=>$user->updatedAt()->format('Y-m-d H:i:s'),
        ];
        // Crear o actualizar lo decide el id. No se usa INSERT … ON DUPLICATE KEY UPDATE: también salta con
        // el email único, y una cuenta nueva con un email ya usado reescribía la cuenta que lo tenía. El email
        // y la fecha de alta no se actualizan nunca.
        if($this->exists($user->userId())){
            unset($data["email"], $data["createdAt"]);
            $sql = "UPDATE users
                    SET userName = :userName, lastName = :lastName, pass = :pass,
                        isVerified = :isVerified, updatedAt = :updatedAt
                    WHERE userId = :userId";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($data);
            return;
        }

        $sql = "INSERT INTO users (userId, userName, lastName, email, pass, isVerified, createdAt, updatedAt)
                VALUES (:userId, :userName, :lastName, :email, :pass, :isVerified, :createdAt, :updatedAt)";
        $stmt = $this->pdo->prepare($sql);
        try {
            $stmt->execute($data);
        } catch (PDOException $e) {
            if(!self::isTakenEmail($e)) throw $e;
            // El email lo registró otra cuenta después de que el caso de uso lo comprobara (dos registros a
            // la vez): es la misma situación que VerifyEmailExist, y sale con su misma excepción. La de PDO
            // no se encadena porque su mensaje copia el email, y no tiene que llegar al log.
            throw new EmailAlreadyExistsException(
                "El email ya esta registrado: lo guardó otra cuenta entre la comprobación y el INSERT (índice UQK_users_email)"
            );
        }
    }

    /** Error 1062 (clave repetida) en el índice único del email. Con otra clave, el error sigue tal cual. */
    private static function isTakenEmail(PDOException $e):bool{
        return ($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'UQK_users_email');
    }

    private function exists(UserId $userId):bool{
        $stmt = $this->pdo->prepare("SELECT 1 FROM users WHERE userId = :userId LIMIT 1");
        $stmt->execute(["userId"=>$userId->value()]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array{userId:string,userName:string,lastName:string,email:string,pass:string,isVerified:string,createdAt:string,updatedAt:string} $user */
    private static function reconstitute(array $user):User{
        return User::reconstitute(
            UserId::fromString($user['userId']),
            UserName::fromString($user['userName']),
            LastName::fromString($user['lastName']),
            Email::fromString($user['email']),
            Password::create($user['pass']),
            (bool)$user['isVerified'],
            new DateTimeImmutable($user['createdAt']),
            new DateTimeImmutable($user['updatedAt'])
        );
    }
}