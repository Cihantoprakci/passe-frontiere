<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Authenticator\LoginLinkAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Le bouton « Me connecter » ne marche que depuis notre page : sans cela, un autre site pourrait
 * connecter un visiteur, à son insu, à un compte qui n'est pas le sien.
 *
 * Symfony ne vérifie pas de jeton pour les liens de connexion. On l'ajoute ici, avant sa vérification (priorité 512).
 */
#[AsEventListener(priority: 1024)]
class LoginLinkCsrfListener
{
    public const TOKEN_ID = 'login-link-check';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        if ($event->getAuthenticator() instanceof LoginLinkAuthenticator) {
            $token = $this->requestStack->getCurrentRequest()?->getPayload()->getString('_token');
            $event->getPassport()->addBadge(new CsrfTokenBadge(self::TOKEN_ID, $token));
        }
    }
}
