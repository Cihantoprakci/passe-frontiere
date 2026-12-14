<?php

namespace App\Controller;

use App\Entity\BorderReading;
use App\Entity\User;
use App\Service\CommuteCookie;
use App\Service\TrainClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TrainController extends AbstractController
{
    #[Route('/trains', name: 'train_index')]
    public function index(Request $request, TrainClient $trainClient, CommuteCookie $commuteCookie): Response
    {
        $user = $this->getUser();
        $commute = ($user instanceof User ? $user->getCommute() : null) ?? $commuteCookie->read($request);
        $default = $commute ? $commute->getStationFrom() : 'Annemasse';

        $station = $request->query->get('gare', $default);
        if (!in_array($station, TrainClient::STATIONS, true)) {
            $station = 'Annemasse';
        }

        $direction = BorderReading::chooseDirection($request->query->getString('sens'));
        $isReturn = $direction === BorderReading::TO_FRANCE;
        $trains = $trainClient->getNextTrains($station, 6, null, $direction);

        return $this->render('train/index.html.twig', [
            'stations' => TrainClient::STATIONS,
            'station' => $station,
            'direction' => $direction,
            'arrival' => $isReturn ? $station : TrainClient::ARRIVAL,
            'next' => $trains[0] ?? null,
            'others' => array_slice($trains, 1),
        ]);
    }
}
