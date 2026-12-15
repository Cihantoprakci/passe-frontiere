<?php

namespace App\Service;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Trip\Place;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class TomTomClient
{
    // Le trajet doit passer à moins de 100 m de la douane : TomTom ne peut pas l'éviter par un autre passage.
    private const CUSTOMS_RADIUS = 100;

    // TomTom renvoie parfois une erreur 500 au hasard : on réessaie une fois, après une courte pause.
    private const ATTEMPTS = 2;

    private ?string $lastError = null;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $tomtomApiKey,
        private int $retryDelaySeconds = 1,
    ) {
    }

    public function hasKey(): bool
    {
        return $this->tomtomApiKey !== '';
    }

    // La raison du dernier échec (par exemple « HTTP 500 »), jamais l'adresse appelée : elle contient la clé.
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getTravelTimes(Border $border, string $direction): ?array
    {
        $route = $this->getRoute($this->getLocations($border, $direction), ['routeRepresentation' => 'summaryOnly']);

        return $route ? [
            'travel' => (int) $route['summary']['travelTimeInSeconds'],
            'freeFlow' => (int) $route['summary']['noTrafficTravelTimeInSeconds'],
            'length' => (int) ($route['summary']['lengthInMeters'] ?? 0),
        ] : null;
    }

    /**
     * Le trajet en voiture d'un lieu à l'autre, avec le trafic, par la douane que TomTom choisit.
     *
     * @return array{travel: int, freeFlow: int, points: list<array{float, float}>}|null
     */
    public function getTrip(Place $from, Place $to, ?\DateTimeImmutable $time = null, bool $isArrival = false): ?array
    {
        $query = [];
        if ($time) {
            $query[$isArrival ? 'arriveAt' : 'departAt'] = $time->format(\DateTimeInterface::ATOM);
        }

        $route = $this->getRoute($this->point($from->lat, $from->lng) . ':' . $this->point($to->lat, $to->lng), $query);

        return $route ? [
            'travel' => (int) $route['summary']['travelTimeInSeconds'],
            'freeFlow' => (int) $route['summary']['noTrafficTravelTimeInSeconds'],
            'points' => array_map(fn (array $point) => [$point['latitude'], $point['longitude']], $route['legs'][0]['points'] ?? []),
        ] : null;
    }

    private function getRoute(string $locations, array $query): ?array
    {
        $this->lastError = null;
        if (!$this->hasKey()) {
            $this->lastError = 'pas de clé';

            return null;
        }

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                sleep($this->retryDelaySeconds);
            }

            $route = $this->requestRoute($locations, $query);
            if ($route) {
                $this->lastError = null;

                return $route;
            }
        }

        return null;
    }

    private function requestRoute(string $locations, array $query): ?array
    {
        try {
            $response = $this->httpClient->request('GET', 'https://api.tomtom.com/routing/1/calculateRoute/' . $locations . '/json', [
                'query' => $query + [
                    'key' => $this->tomtomApiKey,
                    'traffic' => 'true',
                    'computeTravelTimeFor' => 'all',
                    'travelMode' => 'car',
                ],
            ]);
            $data = $response->toArray();
        } catch (HttpExceptionInterface $e) {
            $this->lastError = 'HTTP ' . $e->getResponse()->getStatusCode();

            return null;
        } catch (TransportExceptionInterface) {
            $this->lastError = 'réseau';

            return null;
        } catch (\Exception) {
            $this->lastError = 'réponse illisible';

            return null;
        }

        $route = $data['routes'][0] ?? null;
        if (!isset($route['summary'])) {
            $this->lastError = 'aucun trajet';

            return null;
        }

        return $route;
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
