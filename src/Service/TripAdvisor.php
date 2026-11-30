<?php

namespace App\Service;

use App\Entity\BorderReading;

class TripAdvisor
{
    public const CAR_MINUTES = [
        'Annemasse' => 22,
        'Reignier' => 30,
        'La Roche-sur-Foron' => 40,
        'Thonon-les-Bains' => 45,
        'Évian-les-Bains' => 55,
    ];

    private const LEAVE_SOON = '+1 hour';

    public function getDepartureTime(?\DateTimeImmutable $leaveAt, \DateTimeImmutable $now): \DateTimeImmutable
    {
        if (!$leaveAt) {
            return $now;
        }

        $departure = $now->setTime((int) $leaveAt->format('G'), (int) $leaveAt->format('i'));

        if ($departure > $now && $departure <= $now->modify(self::LEAVE_SOON)) {
            return $departure;
        }

        return $now;
    }

    public function getCarMinutes(string $station, ?BorderReading $reading, ?\DateTimeImmutable $now = null): int
    {
        $minutes = self::CAR_MINUTES[$station] ?? 30;

        if ($reading && $reading->isFresh($now)) {
            $minutes += $reading->getDelayMinutes();
        }

        return $minutes;
    }

    public function getTrainMinutes(?array $train, \DateTimeImmutable $departure): ?int
    {
        if (!$train) {
            return null;
        }

        $seconds = $train['arrival']->getTimestamp() + $train['delay'] * 60 - $departure->getTimestamp();

        return max(0, (int) ceil($seconds / 60));
    }

    public function compare(int $carMinutes, ?int $trainMinutes): array
    {
        if ($trainMinutes === null) {
            return ['best' => null, 'gain' => 0];
        }

        if ($trainMinutes <= $carMinutes) {
            return ['best' => 'train', 'gain' => $carMinutes - $trainMinutes];
        }

        return ['best' => 'car', 'gain' => $trainMinutes - $carMinutes];
    }
}
