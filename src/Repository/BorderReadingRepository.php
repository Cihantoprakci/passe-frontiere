<?php

namespace App\Repository;

use App\Entity\Border;
use App\Entity\BorderReading;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class BorderReadingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BorderReading::class);
    }

    // Les anciens relevés sans sens (tronçon de 1 km) ne sont jamais renvoyés.
    public function findLatest(Border $border, string $direction): ?BorderReading
    {
        return $this->findOneBy(['border' => $border, 'direction' => $direction], ['measuredAt' => 'DESC']);
    }

    public function findLastMeasureDate(): ?\DateTimeImmutable
    {
        $last = $this->findOneBy([], ['id' => 'DESC']);

        return $last?->getMeasuredAt();
    }

    public function findAverageDelayByHour(Border $border, int $isoDay, string $direction, int $weeks = 5): array
    {
        $sql = 'SELECT HOUR(measured_at) AS hour, ROUND(AVG(delay_seconds) / 60) AS minutes
            FROM border_reading
            WHERE border_id = :border
            AND direction = :direction
            AND DAYOFWEEK(measured_at) = :day
            AND measured_at >= :since
            GROUP BY HOUR(measured_at)
            ORDER BY hour';

        $rows = $this->getEntityManager()->getConnection()->executeQuery($sql, [
            'border' => $border->getId(),
            'direction' => $direction,
            'day' => $isoDay % 7 + 1,
            'since' => (new \DateTimeImmutable('-' . $weeks . ' weeks'))->format('Y-m-d H:i:s'),
        ])->fetchAllAssociative();

        $hours = [];
        foreach ($rows as $row) {
            $hours[(int) $row['hour']] = (int) $row['minutes'];
        }

        return $hours;
    }
}
