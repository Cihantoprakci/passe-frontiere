<?php

namespace App\Trip;

/**
 * Un départ ou une arrivée : un arrêt (avec son numéro) ou un point sur la carte.
 */
final readonly class Place
{
    // La zone couverte : d'Annecy à Nyon, et du Pays de Gex au Chablais.
    private const ZONE = ['south' => 45.80, 'north' => 46.45, 'west' => 5.85, 'east' => 6.90];

    private const EARTH_RADIUS = 6371000;

    public function __construct(
        public string $name,
        public float $lat,
        public float $lng,
        public ?string $stopId = null,
        public string $kind = 'address',
    ) {
    }

    // Le lieu choisi dans la liste, tel que le formulaire le renvoie ; null s'il est illisible ou hors zone.
    public static function fromRef(string $name, string $ref): ?self
    {
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '' || !preg_match('/^(\d{2}\.\d{1,8}),(\d\.\d{1,8})(?:,(\d{7}))?$/', $ref, $parts)) {
            return null;
        }

        $place = new self($name, (float) $parts[1], (float) $parts[2], $parts[3] ?? null, isset($parts[3]) ? 'stop' : 'address');

        return $place->isInZone() ? $place : null;
    }

    public function getRef(): string
    {
        $ref = number_format($this->lat, 6, '.', '') . ',' . number_format($this->lng, 6, '.', '');

        return $this->stopId ? $ref . ',' . $this->stopId : $ref;
    }

    public function isInZone(): bool
    {
        return $this->lat >= self::ZONE['south'] && $this->lat <= self::ZONE['north']
            && $this->lng >= self::ZONE['west'] && $this->lng <= self::ZONE['east'];
    }

    // En mètres, à vol d'oiseau.
    public function distanceTo(float $lat, float $lng): float
    {
        $x = deg2rad($lng - $this->lng) * cos(deg2rad(($lat + $this->lat) / 2));
        $y = deg2rad($lat - $this->lat);

        return sqrt($x * $x + $y * $y) * self::EARTH_RADIUS;
    }
}
