<?php
namespace App\Auth\Domain\Repository;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\Entity\User;


interface UserRepositoryInterface {
    public function findById(UserId $userId):?User;
    public function findByEmail(Email $email):?User;
    /**
     * Crea la cuenta o, si su id ya está guardado, la actualiza.
     *
     * @throws \App\Auth\Domain\Exception\EmailAlreadyExistsException si es una cuenta nueva y su email ya lo tiene otra
     */
    public function save(User $user):void;
}