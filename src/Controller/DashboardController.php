<?php

namespace App\Controller;

use App\Entity\Alert;
use App\Entity\BorderReading;
use App\Entity\User;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;
use App\Service\ExchangeRateClient;
use App\Service\TrainClient;
use App\Service\TripAdvisor;
use App\Service\WeatherClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'dashboard')]
    public function index(
        BorderRepository $borderRepository,
        BorderReadingRepository $readingRepository,
        TrainClient $trainClient,
        WeatherClient $weatherClient,
        ExchangeRateClient $exchangeRateClient,
        TripAdvisor $tripAdvisor,
    ): Response {
        $user = $this->getUser();
        $commute = $user instanceof User ? $user->getCommute() : null;

        $station = $commute ? $commute->getStationFrom() : 'Annemasse';
        $border = $commute?->getBorder() ?? $borderRepository->findOneBy(['slug' => 'moillesulaz']);
        // Le tableau de bord ne conseille encore que le trajet aller, vers Genève.
        $reading = $border ? $readingRepository->findLatest($border, BorderReading::TO_GENEVA) : null;

        $now = new \DateTimeImmutable();
        $departure = $tripAdvisor->getDepartureTime($commute?->getLeaveAt(), $now);

        $trains = $trainClient->getNextTrains($station, 3, $departure);
        $train = $trains[0] ?? null;

        $carMinutes = $tripAdvisor->getCarMinutes($station, $reading, $now);
        $trainMinutes = $tripAdvisor->getTrainMinutes($train, $departure);

        $alert = null;
        if ($user instanceof User) {
            $alert = $user->getAlerts()->findFirst(fn (int $key, Alert $item) => $item->isActive());
        }

        return $this->render('dashboard/index.html.twig', [
            'station' => $station,
            'arrival' => TrainClient::ARRIVAL,
            'leaveAt' => $departure > $now ? $departure : null,
            'border' => $border,
            'reading' => $reading,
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
