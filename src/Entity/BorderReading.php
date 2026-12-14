<?php

namespace App\Entity;

use App\Repository\BorderReadingRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BorderReadingRepository::class)]
#[ORM\Index(columns: ['border_id', 'measured_at'])]
#[ORM\Index(columns: ['border_id', 'direction', 'measured_at'])]
class BorderReading
{
    // Hors des heures de pointe, chaque sens n'est mesuré qu'une fois par heure.
    public const FRESH_MINUTES = 75;

    public const TO_GENEVA = 'geneve';

    public const TO_FRANCE = 'france';

    public const DIRECTIONS = [self::TO_GENEVA => 'vers Genève', self::TO_FRANCE => 'vers la France'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'readings')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Border $border = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $measuredAt = null;

    #[ORM\Column]
    private ?int $travelSeconds = null;

    #[ORM\Column]
    private ?int $freeFlowSeconds = null;

    #[ORM\Column]
    private ?int $delaySeconds = null;

    // Vide pour les anciens relevés sur 1 km, qui ne sont plus utilisés.
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $direction = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBorder(): ?Border
    {
        return $this->border;
    }

    public function setBorder(?Border $border): static
    {
        $this->border = $border;

        return $this;
    }

    public function getMeasuredAt(): ?\DateTimeImmutable
    {
        return $this->measuredAt;
    }

    public function setMeasuredAt(\DateTimeImmutable $measuredAt): static
    {
        $this->measuredAt = $measuredAt;

        return $this;
    }

    public function getTravelSeconds(): ?int
    {
        return $this->travelSeconds;
    }

    public function setTravelSeconds(int $travelSeconds): static
    {
        $this->travelSeconds = $travelSeconds;

        return $this;
    }

    public function getFreeFlowSeconds(): ?int
    {
        return $this->freeFlowSeconds;
    }

    public function setFreeFlowSeconds(int $freeFlowSeconds): static
    {
        $this->freeFlowSeconds = $freeFlowSeconds;

        return $this;
    }

    public function getDelaySeconds(): ?int
    {
        return $this->delaySeconds;
    }

    public function setDelaySeconds(int $delaySeconds): static
    {
        $this->delaySeconds = $delaySeconds;

        return $this;
    }

    public function getDirection(): ?string
    {
        return $this->direction;
    }

    public function setDirection(string $direction): static
    {
        $this->direction = $direction;

        return $this;
    }

    public function getDirectionLabel(): string
    {
        return self::DIRECTIONS[$this->direction] ?? '';
    }

    public static function getCurrentDirection(?\DateTimeImmutable $now = null): string
    {
        $now ??= new \DateTimeImmutable();

        return (int) $now->format('G') < 13 ? self::TO_GENEVA : self::TO_FRANCE;
    }

    // Le sens demandé dans l'adresse (?sens=), ou celui du moment s'il est absent ou inconnu.
    public static function chooseDirection(string $asked, ?\DateTimeImmutable $now = null): string
    {
        return isset(self::DIRECTIONS[$asked]) ? $asked : self::getCurrentDirection($now);
    }

    public function getDelayMinutes(): int
    {
        return (int) round($this->delaySeconds / 60);
    }

    public function isFresh(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $this->measuredAt >= $now->modify('-' . self::FRESH_MINUTES . ' minutes');
    }

    public function getStatus(): string
    {
        $minutes = $this->getDelayMinutes();

        if ($minutes >= 15) {
            return 'bouche';
        }

        if ($minutes >= 5) {
            return 'ralenti';
        }

        return 'fluide';
    }
}
