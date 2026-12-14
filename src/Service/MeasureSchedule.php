<?php

namespace App\Service;

use App\Entity\BorderReading;

/**
 * Dit quels sens mesurer à chaque appel du relevé (toutes les 15 minutes).
 *
 * Le gratuit de TomTom est de 20 000 appels par mois. Mesurer les 2 sens toutes les 15 minutes
 * en ferait environ 35 000 : on mesure donc toutes les 15 minutes aux heures de pointe,
 * une fois par heure le reste de la journée, et rien la nuit.
 */
class MeasureSchedule
{
    private const FIRST_HOUR = 6;

    private const LAST_HOUR = 21;

    // Heures de pointe des jours de semaine, par sens : [début inclus, fin exclue].
    private const RUSH = [
        BorderReading::TO_GENEVA => ['06:00', '10:00'],
        BorderReading::TO_FRANCE => ['15:30', '19:30'],
    ];

    // Au-delà, un sens est rattrapé tout de suite (après une panne de TomTom ou une mise en ligne).
    // En temps normal, la mesure d'une heure a au plus 45 minutes quand passe le dernier quart d'heure : aucun appel en plus.
    private const CATCH_UP_MINUTES = 55;

    /**
     * @param array<string, \DateTimeImmutable>|null $lastMeasures dernier relevé par sens ; null pour suivre le seul calendrier
     */
    public function getDirectionsDue(\DateTimeImmutable $now, ?array $lastMeasures = null): array
    {
        $hour = (int) $now->format('G');
        if ($hour < self::FIRST_HOUR || $hour > self::LAST_HOUR) {
            return [];
        }

        $weekday = (int) $now->format('N') <= 5;
        $time = $now->format('H:i');
        $startOfHour = (int) $now->format('i') < 15;
        $directions = [];

        foreach (self::RUSH as $direction => [$from, $to]) {
            $rush = $weekday && $time >= $from && $time < $to;

            if ($rush || $startOfHour || $this->isOverdue($direction, $now, $lastMeasures)) {
                $directions[] = $direction;
            }
        }

        return $directions;
    }

    private function isOverdue(string $direction, \DateTimeImmutable $now, ?array $lastMeasures): bool
    {
        if ($lastMeasures === null) {
            return false;
        }

        $last = $lastMeasures[$direction] ?? null;

        return !$last || $last < $now->modify('-' . self::CATCH_UP_MINUTES . ' minutes');
    }
}
