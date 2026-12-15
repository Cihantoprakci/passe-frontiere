<?php

namespace App\Controller;

use App\Entity\Alert;
use App\Entity\Border;
use App\Entity\BorderReading;
use App\Entity\User;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;
use App\Service\BorderBoard;
use App\Service\CommuteCookie;
use App\Service\ExchangeRateClient;
use App\Service\TrainClient;
use App\Service\TripAdvisor;
use App\Service\WeatherClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'dashboard')]
    public function index(
        Request $request,
        BorderRepository $borderRepository,
        BorderReadingRepository $readingRepository,
        BorderBoard $borderBoard,
        TrainClient $trainClient,
        WeatherClient $weatherClient,
        ExchangeRateClient $exchangeRateClient,
        TripAdvisor $tripAdvisor,
        CommuteCookie $commuteCookie,
    ): Response {
        $user = $this->getUser();
        $commute = ($user instanceof User ? $user->getCommute() : null) ?? $commuteCookie->read($request);

        $station = $commute ? $commute->getStationFrom() : 'Annemasse';
        $border = $commute?->getBorder() ?? $borderRepository->findOneBy(['slug' => Border::DEFAULT_SLUG]);

        // L'aller (vers Genève) le matin, le retour (vers la France) à partir de 13 h, sauf si l'utilisateur choisit.
        $now = new \DateTimeImmutable();
        $direction = BorderReading::chooseDirection($request->query->getString('sens'), $now);
        $isReturn = $direction === BorderReading::TO_FRANCE;
        $reading = $border ? $readingRepository->findLatest($border, $direction) : null;

        // L'heure de départ enregistrée est celle de l'aller : le retour part maintenant.
        $departure = $isReturn ? $now : $tripAdvisor->getDepartureTime($commute?->getLeaveAt(), $now);

        $trains = $trainClient->getNextTrains($station, 3, $departure, $direction);
        $train = $trains[0] ?? null;

        $carMinutes = $tripAdvisor->getCarMinutes($station, $reading, $now);
        $trainMinutes = $tripAdvisor->getTrainMinutes($train, $departure);

        $alert = null;
        if ($user instanceof User) {
            $alert = $user->getAlerts()->findFirst(fn (int $key, Alert $item) => $item->isActive());
        }

        return $this->render('dashboard/index.html.twig', [
            'direction' => $direction,
            'from' => $isReturn ? TrainClient::ARRIVAL : $station,
            'to' => $isReturn ? $station : TrainClient::ARRIVAL,
            'station' => $station,
            'leaveAt' => $departure > $now ? $departure : null,
            'border' => $border,
            'reading' => $reading,
            'rows' => $borderBoard->getRows($direction),
            'train' => $train,
            'others' => array_slice($trains, 1),
            'carMinutes' => $carMinutes,
            'trainMinutes' => $trainMinutes,
            'advice' => $tripAdvisor->compare($carMinutes, $trainMinutes),
            'alert' => $alert,
            'weather' => $weatherClient->getCurrent(),
            'rate' => $exchangeRateClient->getEuroToFranc(),
        ]);
    }
}
