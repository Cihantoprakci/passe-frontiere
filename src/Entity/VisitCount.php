<?php

namespace App\Entity;

use App\Repository\VisitCountRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un compteur anonyme : combien de fois une page a été vue un jour donné, selon d'où venaient les gens.
 * Rien ici ne parle d'un visiteur. Les lignes sont écrites et lues en SQL par VisitCountRepository.
 */
#[ORM\Entity(repositoryClass: VisitCountRepository::class)]
#[ORM\UniqueConstraint(name: 'visit_count_unique', columns: ['day', 'page', 'source'])]
class VisitCount
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Column(length: 150)]
    private string $page;

    #[ORM\Column(length: 30)]
    private string $source;

    #[ORM\Column]
    private int $views = 1;
}
