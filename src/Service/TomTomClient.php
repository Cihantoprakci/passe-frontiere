<?php

namespace App\Service;

use App\Entity\Border;
use App\Entity\BorderReading;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class TomTomClient
{
    // Le trajet doit passer à moins de 100 m de la douane : TomTom ne peut pas l'éviter par un autre passage.
    private const CUSTOMS_RADIUS = 100;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $tomtomApiKey,
    ) {
    }

    public function hasKey(): bool
    {
        return $this->tomtomApiKey !== '';
    }

    public function getTravelTimes(Border $border, string $direction): ?array
    {
        if (!$this->hasKey()) {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', 'https://api.tomtom.com/routing/1/calculateRoute/' . $this->getLocations($border, $direction) . '/json', [
                'query' => [
                    'key' => $this->tomtomApiKey,
                    'traffic' => 'true',
                    'computeTravelTimeFor' => 'all',
                    'travelMode' => 'car',
                    'routeRepresentation' => 'summaryOnly',
                ],
            ]);
            $data = $response->toArray();
        } catch (\Exception $e) {
            return null;
        }

        $summary = $data['routes'][0]['summary'] ?? null;
        if (!$summary) {
            return null;
        }

        return [
            'travel' => (int) $summary['travelTimeInSeconds'],
            'freeFlow' => (int) $summary['noTrafficTravelTimeInSeconds'],
            'length' => (int) ($summary['lengthInMeters'] ?? 0),
        ];
    }

    private function getLocations(Border $border, string $direction): string
    {
        if ($border->hasRoute()) {
            $locations = [
                $this->point($border->getFrenchPointLat(), $border->getFrenchPointLng()),
                sprintf('circle(%s,%d)', $this->point($border->getCustomsLat(), $border->getCustomsLng()), self::CUSTOMS_RADIUS),
                $this->point($border->getSwissPointLat(), $border->getSwissPointLng()),
            ];
        } else {
            $locations = [
                $this->point($border->getStartLat(), $border->getStartLng()),
                $this->point($border->getEndLat(), $border->getEndLng()),
            ];
        }

        if ($direction === BorderReading::TO_FRANCE) {
            $locations = array_reverse($locations);
        }

        return implode(':', $locations);
    }

    private function point(float $lat, float $lng): string
    {
        return number_format($lat, 5, '.', '') . ',' . number_format($lng, 5, '.', '');
    }
}
