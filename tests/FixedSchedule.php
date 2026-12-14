<?php

namespace App\Tests;

use App\Entity\BorderReading;
use App\Service\MeasureSchedule;

// Dans les tests, le relevé mesure toujours le sens vers Genève, quelle que soit l'heure.
class FixedSchedule extends MeasureSchedule
{
    public function getDirectionsDue(\DateTimeImmutable $now, ?array $lastMeasures = null): array
    {
        return [BorderReading::TO_GENEVA];
    }
}
