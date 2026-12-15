<?php

namespace App\Service;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;

/**
 * La liste des douanes en couleur, de la plus fluide à la plus bouchée, dans un sens.
 */
class BorderBoard
{
    public function __construct(
        private BorderRepository $borderRepository,
        private BorderReadingRepository $readingRepository,
    ) {
    }

    /**
     * @return list<array{border: Border, reading: ?BorderReading, best: bool}>
     */
    public function getRows(string $direction): array
    {
        $rows = [];
        foreach ($this->borderRepository->findActive() as $border) {
            $rows[] = ['border' => $border, 'reading' => $this->readingRepository->findLatest($border, $direction), 'best' => false];
        }

        usort($rows, fn (array $a, array $b) => $this->getSortKey($a['reading']) <=> $this->getSortKey($b['reading']));

        // Pas de « moins de retard » si la deuxième affiche le même nombre de minutes.
        $first = $rows[0]['reading'] ?? null;
        $second = $rows[1]['reading'] ?? null;
        if ($first?->isFresh() && $second?->isFresh() && $first->getDelayMinutes() < $second->getDelayMinutes()) {
            $rows[0]['best'] = true;
        }

        return $rows;
    }

    // Les mesures récentes d'abord, puis les anciennes, puis les douanes jamais mesurées.
    private function getSortKey(?BorderReading $reading): array
    {
        if (!$reading) {
            return [2, 0];
        }

        return $reading->isFresh() ? [0, $reading->getDelaySeconds()] : [1, 0];
    }
}
