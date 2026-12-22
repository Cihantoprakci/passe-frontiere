<?php

namespace App\Controller;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Repository\BorderReadingRepository;
use App\Service\BorderBoard;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class BorderController extends AbstractController
{
    public const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    private const FIRST_HOUR = 6;

    private const LAST_HOUR = 21;

    private const BUSY_MINUTES = 5;

    // Où chercher la meilleure heure : le matin vers Genève, le soir vers la France.
    private const BEST_HOURS = [
        BorderReading::TO_GENEVA => [6, 9, 'le matin'],
        BorderReading::TO_FRANCE => [15, 19, 'le soir'],
    ];

    #[Route('/douanes', name: 'border_index')]
    public function index(Request $request, BorderBoard $borderBoard): Response
    {
        $direction = $this->getDirection($request);
        $rows = $borderBoard->getRows($direction);

        return $this->render('border/index.html.twig', [
            'rows' => $rows,
            'direction' => $direction,
            'directions' => BorderReading::DIRECTIONS,
            'latest' => $this->getLatest($rows),
        ]);
    }

    #[Route('/douanes/{slug}', name: 'border_show')]
    public function show(
        #[MapEntity(mapping: ['slug' => 'slug'])] Border $border,
        Request $request,
        BorderReadingRepository $readingRepository,
    ): Response {
        $direction = $this->getDirection($request);
        $day = $request->query->getInt('jour', (int) date('N'));
        if (!isset(self::DAYS[$day])) {
            $day = 1;
        }

        $averages = $readingRepository->findAverageDelayByHour($border, $day, $direction);
        $hours = [];
        for ($hour = self::FIRST_HOUR; $hour <= self::LAST_HOUR; $hour++) {
            $hours[$hour] = $averages[$hour] ?? null;
        }

        [$best, $worst] = $this->getBestAndWorst($hours, $direction);

        return $this->render('border/show.html.twig', [
            'border' => $border,
            'reading' => $readingRepository->findLatest($border, $direction),
            'direction' => $direction,
            'directions' => BorderReading::DIRECTIONS,
            'day' => $day,
            'days' => self::DAYS,
            'hasData' => count($averages) > 0,
            'busyMinutes' => self::BUSY_MINUTES,
            'busyRanges' => $this->getBusyRanges($hours),
            'hours' => $hours,
            'isToday' => $day === (int) date('N'),
            'best' => $best,
            'worst' => $worst,
            'bestMoment' => self::BEST_HOURS[$direction][2],
        ]);
    }

    private function getDirection(Request $request): string
    {
        return BorderReading::chooseDirection($request->query->getString('sens'));
    }

    private function getLatest(array $rows): ?BorderReading
    {
        $latest = null;

        foreach ($rows as ['reading' => $reading]) {
            if ($reading && (!$latest || $reading->getMeasuredAt() > $latest->getMeasuredAt())) {
                $latest = $reading;
            }
        }

        return $latest;
    }

    private function getBusyRanges(array $hours): array
    {
        $ranges = [];
        $start = null;

        foreach ($hours as $hour => $minutes) {
            if ($minutes >= self::BUSY_MINUTES && $start === null) {
                $start = $hour;
            }

            if ($minutes < self::BUSY_MINUTES && $start !== null) {
                $ranges[] = [$start, $hour];
                $start = null;
            }
        }

        if ($start !== null) {
            $ranges[] = [$start, self::LAST_HOUR + 1];
        }

        return $ranges;
    }

    /**
     * L'heure la plus calme et la plus chargée du moment utile : [heure, minutes] chacune, ou null.
     */
    private function getBestAndWorst(array $hours, string $direction): array
    {
        [$first, $last] = self::BEST_HOURS[$direction];
        $best = null;
        $worst = null;

        for ($hour = $first; $hour <= $last; $hour++) {
            $minutes = $hours[$hour];
            if ($minutes === null) {
                continue;
            }

            if ($best === null || $minutes < $best[1]) {
                $best = [$hour, $minutes];
            }

            if ($worst === null || $minutes > $worst[1]) {
                $worst = [$hour, $minutes];
            }
        }

        return [$best, $worst];
    }
}
