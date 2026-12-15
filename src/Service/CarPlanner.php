<?php

namespace App\Service;

use App\Entity\Border;
use App\Repository\BorderRepository;
use App\Trip\Place;
use App\Trip\TripSearch;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Le même trajet en voiture, avec le trafic et la douane par laquelle il passe.
 */
class CarPlanner
{
    // Distance, en mètres, sous laquelle un point du trajet est « à » une douane.
    private const BORDER_RADIUS = 350;

    public function __construct(
        private TomTomClient $tomTomClient,
        private BorderRepository $borderRepository,
        private CacheInterface $cache,
        private RateLimiterFactoryInterface $tripCarLimiter,
    ) {
    }

    /**
     * @return array{minutes: int, delay: int, departure: \DateTimeImmutable, arrival: \DateTimeImmutable, border: ?Border}|null
     */
    public function getTrip(TripSearch $search): ?array
    {
        $time = $search->mode === TripSearch::NOW ? null : $search->time;
        $key = 'car_' . md5($search->from->getRef() . ':' . $search->to->getRef() . ':' . $search->mode . $time?->getTimestamp());

        $route = $this->cache->get($key, function (ItemInterface $item) use ($search, $time) {
            $item->expiresAfter(120);

            // Le quota gratuit de TomTom sert d'abord à mesurer les douanes.
            $route = $this->tripCarLimiter->create()->consume()->isAccepted()
                ? $this->tomTomClient->getTrip($search->from, $search->to, $time, $search->isArrival())
                : null;
            if (!$route) {
                $item->expiresAfter(30);
            }

            return $route;
        });

        if (!$route) {
            return null;
        }

        $isArrival = $search->isArrival();

        return [
            'minutes' => (int) round($route['travel'] / 60),
            'delay' => max(0, (int) round(($route['travel'] - $route['freeFlow']) / 60)),
            'departure' => $isArrival ? $search->time->modify('-' . $route['travel'] . ' seconds') : $search->time,
            'arrival' => $isArrival ? $search->time : $search->time->modify('+' . $route['travel'] . ' seconds'),
            'border' => $this->findBorder($route['points']),
        ];
    }

    // La douane la plus proche du trajet ; null si le trajet reste du même côté ou passe ailleurs.
    private function findBorder(array $points): ?Border
    {
        $closest = null;
        $distance = self::BORDER_RADIUS;

        foreach ($this->borderRepository->findActive() as $border) {
            $customs = new Place($border->getName(), $border->getCustomsLat(), $border->getCustomsLng());
            foreach ($points as [$lat, $lng]) {
                $meters = $customs->distanceTo($lat, $lng);
                if ($meters < $distance) {
                    $closest = $border;
                    $distance = $meters;
                }
            }
        }

        return $closest;
    }
}
