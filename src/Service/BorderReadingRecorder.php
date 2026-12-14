<?php

namespace App\Service;

use App\Entity\BorderReading;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;
use Doctrine\ORM\EntityManagerInterface;

class BorderReadingRecorder
{
    private const MIN_INTERVAL = '-10 minutes';

    public function __construct(
        private BorderRepository $borderRepository,
        private BorderReadingRepository $readingRepository,
        private TomTomClient $tomTomClient,
        private MeasureSchedule $schedule,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function recordAll(): int
    {
        $count = 0;
        $now = new \DateTimeImmutable();

        $last = $this->readingRepository->findLastMeasureDate();
        if ($last && $last > $now->modify(self::MIN_INTERVAL)) {
            return 0;
        }

        $directions = $this->schedule->getDirectionsDue($now, $this->readingRepository->findLastMeasureDates());
        if (!$directions) {
            return 0;
        }

        foreach ($this->borderRepository->findActive() as $border) {
            foreach ($directions as $direction) {
                usleep(300000);
                $times = $this->tomTomClient->getTravelTimes($border, $direction);
                if (!$times) {
                    continue;
                }

                $reading = new BorderReading();
                $reading->setBorder($border);
                $reading->setDirection($direction);
                $reading->setMeasuredAt($now);
                $reading->setTravelSeconds($times['travel']);
                $reading->setFreeFlowSeconds($times['freeFlow']);
                $reading->setDelaySeconds(max(0, $times['travel'] - $times['freeFlow']));

                $this->entityManager->persist($reading);
                $count++;
            }
        }

        $this->entityManager->flush();

        return $count;
    }
}
