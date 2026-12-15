<?php

namespace App\EventListener;

use App\Entity\User;
use App\Service\RandomPassword;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Authenticator\LoginLinkAuthenticator;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Se connecter par le lien reçu prouve que l'adresse e-mail est la bonne : le compte est confirmé.
 *
 * Avant cette preuve, n'importe qui a pu créer le compte avec cette adresse. On change donc son mot de passe,
 * ce qui ferme aussi les autres connexions ouvertes.
 */
#[AsEventListener]
class LoginLinkListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RandomPassword $randomPassword,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$event->getAuthenticator() instanceof LoginLinkAuthenticator || !$user instanceof User || $user->isVerified()) {
            return;
        }

        $this->randomPassword->set($user);
        $user->setVerified(true);
        $this->entityManager->flush();
    }
}
