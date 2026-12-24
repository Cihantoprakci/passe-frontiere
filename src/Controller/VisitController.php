<?php

namespace App\Controller;

use App\Repository\BorderRepository;
use App\Repository\VisitCountRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class VisitController extends AbstractController
{
    private const DAYS = 30;

    private const CHART_DAYS = 14;

    private const PAGES = [
        '/' => 'Accueil',
        '/douanes' => 'Toutes les douanes',
        '/trains' => 'Trains',
        '/trajet' => 'Trajet de porte à porte',
        '/mon-trajet' => 'Mon trajet',
        '/methode' => 'Méthode',
        '/inscription' => 'Créer un compte',
    ];

    #[Route('/mon-compte/visites', name: 'account_visits')]
    #[IsGranted('ROLE_ADMIN')]
    public function index(VisitCountRepository $visitCountRepository, BorderRepository $borderRepository): Response
    {
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-' . (self::DAYS - 1) . ' days');
        $visits = $visitCountRepository->countVisitsByDay(self::DAYS, $today);

        $names = self::PAGES;
        foreach ($borderRepository->findAll() as $border) {
            $names[$this->generateUrl('border_show', ['slug' => $border->getSlug()])] = 'Douane de ' . $border->getName();
        }

        return $this->render('account/visits.html.twig', [
            'totals' => [
                'Aujourd\'hui' => end($visits),
                '7 jours' => array_sum(array_slice($visits, -7)),
                self::DAYS . ' jours' => array_sum($visits),
            ],
            'chart' => array_slice($visits, -self::CHART_DAYS, null, true),
            'sources' => $visitCountRepository->countVisitsBySource($since),
            'pages' => $visitCountRepository->countViewsByPage($since),
            'names' => $names,
            'days' => self::DAYS,
        ]);
    }
}
