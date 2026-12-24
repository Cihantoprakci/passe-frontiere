<?php

namespace App\Repository;

use App\Entity\VisitCount;
use App\Service\VisitSource;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Une visite est une page ouverte en arrivant d'ailleurs. Passer d'une page à l'autre du site n'en ajoute pas.
 */
class VisitCountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VisitCount::class);
    }

    public function add(string $page, string $source, \DateTimeImmutable $day): void
    {
        $sql = 'INSERT INTO visit_count (day, page, source, views) VALUES (:day, :page, :source, 1)
            ON DUPLICATE KEY UPDATE views = views + 1';

        $this->getEntityManager()->getConnection()->executeStatement($sql, [
            'day' => $day->format('Y-m-d'),
            'page' => $page,
            'source' => $source,
        ]);
    }

    /**
     * @return array<string, int> jour (2026-12-24) => visites, du plus ancien au plus récent, jours vides compris
     */
    public function countVisitsByDay(int $days, \DateTimeImmutable $today): array
    {
        $first = $today->modify('-' . ($days - 1) . ' days');
        $visits = $this->sum('day', $first, 'AND source <> :internal', ['internal' => VisitSource::INTERNAL]);

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $first->modify('+' . $i . ' days')->format('Y-m-d');
            $result[$day] = $visits[$day] ?? 0;
        }

        return $result;
    }

    /**
     * @return array<string, int> source => visites, la plus grande d'abord
     */
    public function countVisitsBySource(\DateTimeImmutable $since): array
    {
        return $this->sum('source', $since, 'AND source <> :internal', ['internal' => VisitSource::INTERNAL]);
    }

    /**
     * @return array<string, int> page => nombre de fois ouverte, la plus vue d'abord
     */
    public function countViewsByPage(\DateTimeImmutable $since): array
    {
        return $this->sum('page', $since);
    }

    private function sum(string $column, \DateTimeImmutable $since, string $where = '', array $params = []): array
    {
        $sql = "SELECT $column, SUM(views) AS total FROM visit_count WHERE day >= :since $where GROUP BY $column ORDER BY total DESC, $column";

        return array_map('intval', $this->getEntityManager()->getConnection()->fetchAllKeyValue($sql, [
            'since' => $since->format('Y-m-d'),
            ...$params,
        ]));
    }
}
