<?php

namespace App\Controller;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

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
    public function index(Request $request, BorderRepository $borderRepository, BorderReadingRepository $readingRepository): Response
    {
        $direction = $this->getDirection($request);
        $rows = [];

        foreach ($borderRepository->findActive() as $border) {
            $readings = [];
            foreach (array_keys(BorderReading::DIRECTIONS) as $item) {
                $readings[$item] = $readingRepository->findLatest($border, $item);
            }
            $rows[] = ['border' => $border, 'readings' => $readings];
        }

        usort($rows, fn (array $a, array $b) => $this->getSortKey($a['readings'][$direction]) <=> $this->getSortKey($b['readings'][$direction]));

        return $this->render('border/index.html.twig', [
            'rows' => $rows,
            'direction' => $direction,
            'directions' => BorderReading::DIRECTIONS,
            'fastest' => $this->getFastest($rows, $direction),
            'latest' => $this->getLatest($rows),
        ]);
    }

    #[Route('/douanes/{slug}', name: 'border_show')]
    public function show(
        #[MapEntity(mapping: ['slug' => 'slug'])] Border $border,
        Request $request,
        BorderReadingRepository $readingRepository,
        ChartBuilderInterface $chartBuilder,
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
            'bestHour' => $this->getBestHour($hours, $direction),
            'bestMoment' => self::BEST_HOURS[$direction][2],
            'chart' => $this->createChart($chartBuilder, $hours),
        ]);
    }

    private function getDirection(Request $request): string
    {
        $direction = $request->query->getString('sens');

        return isset(BorderReading::DIRECTIONS[$direction]) ? $direction : BorderReading::getCurrentDirection();
    }

    private function getSortKey(?BorderReading $reading): int
    {
        return $reading ? $reading->getDelaySeconds() : PHP_INT_MAX;
    }

    private function getFastest(array $rows, string $direction): ?BorderReading
    {
        foreach ($rows as $row) {
            $reading = $row['readings'][$direction];
            if ($reading && $reading->isFresh()) {
                return $reading;
            }
        }

        return null;
    }

    private function getLatest(array $rows): ?BorderReading
    {
        $latest = null;

        foreach ($rows as $row) {
            foreach ($row['readings'] as $reading) {
                if ($reading && (!$latest || $reading->getMeasuredAt() > $latest->getMeasuredAt())) {
                    $latest = $reading;
                }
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

    private function getBestHour(array $hours, string $direction): ?int
    {
        [$first, $last] = self::BEST_HOURS[$direction];
        $best = null;

        for ($hour = $first; $hour <= $last; $hour++) {
            if ($hours[$hour] === null) {
                continue;
            }

            if ($best === null || $hours[$hour] < $hours[$best]) {
                $best = $hour;
            }
        }

        return $best;
    }

    private function createChart(ChartBuilderInterface $chartBuilder, array $hours): Chart
    {
        $labels = [];
        $colors = [];
        foreach ($hours as $hour => $minutes) {
            $labels[] = $hour . ' h';
            $colors[] = $minutes >= self::BUSY_MINUTES ? '#0f3a80' : '#1a5dc8';
        }

        $chart = $chartBuilder->createChart(Chart::TYPE_BAR);
        $chart->setData([
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Retard moyen en minutes',
                    'data' => array_values($hours),
                    'backgroundColor' => $colors,
                    'borderRadius' => 4,
                ],
            ],
        ]);
        $chart->setOptions([
            'maintainAspectRatio' => false,
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['stepSize' => 5],
                    'title' => ['display' => true, 'text' => 'minutes'],
                ],
                'x' => ['grid' => ['display' => false]],
            ],
        ]);

        return $chart;
    }
}
