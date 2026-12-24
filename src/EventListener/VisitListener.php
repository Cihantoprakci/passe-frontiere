<?php

namespace App\EventListener;

use App\Repository\VisitCountRepository;
use App\Service\VisitSource;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * Compte les pages ouvertes, une fois la réponse envoyée. Aucun cookie, aucune adresse IP, rien sur le visiteur.
 */
#[AsEventListener]
class VisitListener
{
    private const ROUTES = ['dashboard', 'border_index', 'border_show', 'train_index', 'trip_index', 'commute_edit', 'method', 'app_register'];

    private const BOTS = '/bot|crawl|spider|slurp|preview|externalhit|facebookcatalog|headless|lighthouse|monitor|curl|wget|python|http-?client/i';

    public function __construct(
        private VisitCountRepository $visitCountRepository,
        private VisitSource $visitSource,
        private Security $security,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->getResponse()->getStatusCode() !== 200 || !$this->isPageOpenedBySomeone($request)) {
            return;
        }

        // Une panne du compteur ne doit jamais gêner le site.
        try {
            if (!$this->security->isGranted('ROLE_ADMIN')) {
                $this->visitCountRepository->add($request->getPathInfo(), $this->visitSource->find($request), new \DateTimeImmutable());
            }
        } catch (\Throwable $error) {
            $this->logger->error('Visite non comptée : ' . $error->getMessage());
        }
    }

    private function isPageOpenedBySomeone(Request $request): bool
    {
        $agent = $request->headers->get('User-Agent', '');

        // Tous les navigateurs récents envoient Sec-Fetch-Site, presque aucun robot déguisé ne le fait.
        return $request->isMethod('GET')
            && in_array($request->attributes->get('_route'), self::ROUTES, true)
            && $request->headers->has('Sec-Fetch-Site')
            && !str_contains($request->headers->get('Sec-Purpose', ''), 'prefetch')
            && $agent !== ''
            && !preg_match(self::BOTS, $agent);
    }
}
