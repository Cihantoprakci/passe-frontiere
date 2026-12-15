<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Donne à un compte un mot de passe que personne ne connaît : on s'y connecte par le lien reçu par e-mail.
 * « Mot de passe oublié » permet d'en choisir un.
 */
class RandomPassword
{
    public function __construct(private UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function set(User $user): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));
    }
}
