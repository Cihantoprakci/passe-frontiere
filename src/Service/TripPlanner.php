<?php

namespace App\Service;

use App\Trip\Place;
use App\Trip\TripSearch;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Les trajets en train, tram, bus et à pied entre deux lieux, du plus conseillé au moins conseillé.
 *
 * transport.opendata.ch calcule les correspondances, mais connaît mal la marche côté français : il peut
 * envoyer à 13 minutes à pied quand un tram est à 250 mètres. Autour d'un point en France, on part donc
 * nous-mêmes des arrêts proches, on ajoute la marche, et on compare.
 */
class TripPlanner
{
    private const MAX_TRIPS = 4;

    private const MAX_NEXT = 2;

    // Nombre d'appels par recherche, au plus.
    private const MAX_REQUESTS = 5;

    private const MAX_STOPS = 4;

    private const API_LIMIT = 5;

    // Les numéros des arrêts suisses commencent par 85.
    private const SWISS_PREFIX = '85';

    // 4,5 km/h, et un chemin 30 % plus long que le vol d'oiseau.
    private const WALK_SECONDS_PER_METER = 1.3 / 1.25;

    private const MAX_WALK_SECONDS = 20 * 60;

    private const MAX_WALK_ONLY_SECONDS = 30 * 60;

    // Un changement doit faire gagner au moins 2 minutes pour valoir le coup.
    private const TRANSFER_COST = 120;

    // Une minute à pied compte une demi-minute de plus : on ne marche pas 10 minutes pour en gagner 2.
    private const WALK_COST = 30;

    // Marcher 3 minutes de moins ne suffit pas pour garder un trajet plus lent.
    private const WALK_TOLERANCE = 3;

    private const KINDS = ['T' => 'tram', 'B' => 'bus', 'BUS' => 'bus', 'NFB' => 'bus', 'EV' => 'bus', 'CAR' => 'bus', 'BAT' => 'boat'];

    private const LABELS = ['tram' => 'Tram ', 'bus' => 'Bus ', 'boat' => 'Bateau '];

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private PlaceFinder $placeFinder,
    ) {
    }

    /**
     * @return array{trips: list<array>, down: bool} down : la source des horaires n'a pas répondu
     */
    public function getTrips(TripSearch $search): array
    {
        $trips = [];
        $requests = [];

        foreach ($this->getPairs($search) as [$start, $end]) {
            $time = $search->isArrival()
                ? $search->time->modify('-' . $end['walk'] . ' seconds')
                : $search->time->modify('+' . $start['walk'] . ' seconds');
            $requests[] = [$start, $end, $time];
        }

        $down = $requests !== [];
        foreach ($this->getConnections($requests, $search->isArrival()) as $index => $connections) {
            if ($connections === null) {
                continue;
            }

            $down = false;
            foreach ($connections as $connection) {
                $trip = $this->readTrip($connection, $requests[$index][0], $requests[$index][1], $search);
                if ($trip && $this->isOnTime($trip, $search)) {
                    $trips[] = $trip;
                }
            }
        }

        $walk = $this->getWalkTrip($search);
        if ($walk) {
            $trips[] = $walk;
        }

        return ['trips' => $this->sortTrips($trips, $search), 'down' => $down];
    }

    /**
     * Les couples arrêt de départ et arrêt d'arrivée à essayer, les moins de marche d'abord.
     */
    private function getPairs(TripSearch $search): array
    {
        $ends = $this->getAccess($search->to);
        $pairs = [];

        foreach ($this->getAccess($search->from) as $start) {
            foreach ($ends as $end) {
                if ($start['query'] !== $end['query']) {
                    $pairs[] = [$start, $end];
                }
            }
        }

        usort($pairs, fn (array $a, array $b) => $a[0]['walk'] + $a[1]['walk'] <=> $b[0]['walk'] + $b[1]['walk']);

        return array_slice($pairs, 0, self::MAX_REQUESTS);
    }

    /**
     * Par où entrer dans le réseau : l'arrêt choisi, le point lui-même en Suisse, ou les arrêts proches en France.
     */
    private function getAccess(Place $place): array
    {
        if ($place->stopId) {
            return [['query' => $place->stopId, 'name' => $place->name, 'walk' => 0]];
        }

        $point = [
            'query' => number_format($place->lat, 6, '.', '') . ',' . number_format($place->lng, 6, '.', ''),
            'name' => $place->name,
            'walk' => 0,
        ];
        $nearby = $this->placeFinder->findNearbyStops($place);
        if (!$nearby || str_starts_with((string) $nearby[0]->stopId, self::SWISS_PREFIX)) {
            return [$point];
        }

        // Les 2 arrêts les plus proches, puis le tram et le train : ils valent souvent quelques minutes de plus à pied.
        $chosen = array_slice($nearby, 0, 2);
        foreach (['tram', 'train'] as $kind) {
            $same = array_filter($nearby, fn (Place $stop) => $stop->kind === $kind);
            $chosen = array_merge($chosen, array_slice($same, 0, 1));
        }

        $access = [];
        foreach ($chosen as $stop) {
            $walk = $this->getWalkSeconds($place->distanceTo($stop->lat, $stop->lng));
            if ($walk <= self::MAX_WALK_SECONDS) {
                $access[$stop->stopId] = ['query' => $stop->stopId, 'name' => $stop->name, 'walk' => $walk];
            }
        }

        return $access ? array_slice(array_values($access), 0, self::MAX_STOPS) : [$point];
    }

    // Arrondi à la minute au-dessus.
    private function getWalkSeconds(float $meters): int
    {
        return (int) ceil($meters * self::WALK_SECONDS_PER_METER / 60) * 60;
    }

    /**
     * Toutes les demandes partent en même temps ; null pour celles qui ont échoué.
     */
    private function getConnections(array $requests, bool $isArrival): array
    {
        $results = [];
        $responses = [];

        foreach ($requests as $index => [$start, $end, $time]) {
            $query = [
                'from' => $start['query'],
                'to' => $end['query'],
                'date' => $time->format('Y-m-d'),
                'time' => $time->format('H:i'),
                'limit' => self::API_LIMIT,
            ];
            if ($isArrival) {
                $query['isArrivalTime'] = 1;
            }

            $key = 'trip_' . md5(json_encode($query));
            $results[$index] = $this->cache->get($key, function (ItemInterface $item, bool &$save) {
                $save = false;

                return null;
            });

            if ($results[$index] === null) {
                $responses[$index] = [$key, $this->httpClient->request('GET', 'https://transport.opendata.ch/v1/connections', [
                    'query' => $query,
                    'timeout' => 6,
                    'max_duration' => 8,
                ])];
            }
        }

        foreach ($responses as $index => [$key, $response]) {
            try {
                $connections = $response->toArray()['connections'] ?? [];
            } catch (\Exception) {
                continue;
            }

            $results[$index] = $this->cache->get($key, function (ItemInterface $item) use ($connections) {
                $item->expiresAfter(60);

                return $connections;
            });
        }

        return $results;
    }

    private function readTrip(array $connection, array $start, array $end, TripSearch $search): ?array
    {
        $legs = [];
        if ($start['walk'] > 0) {
            $legs[] = $this->createWalk($search->from->name, $start['name'], $start['walk']);
        }

        foreach ($connection['sections'] ?? [] as $section) {
            $leg = $this->readLeg($section);
            if ($leg) {
                $this->addLeg($legs, $leg);
            }
        }

        if ($end['walk'] > 0) {
            $this->addLeg($legs, $this->createWalk($end['name'], $search->to->name, $end['walk']));
        }

        $rides = array_values(array_filter($legs, fn (array $leg) => $leg['kind'] !== 'walk'));
        if (!$rides) {
            return null;
        }

        $legs[0]['from'] = $search->from->name;
        $legs[array_key_last($legs)]['to'] = $search->to->name;
        $delay = $rides[array_key_last($rides)]['delay'];

        return $this->createTrip(
            $legs,
            (new \DateTimeImmutable($connection['from']['departure']))->modify('-' . $start['walk'] . ' seconds'),
            (new \DateTimeImmutable($connection['to']['arrival']))->modify('+' . ($end['walk'] + $delay * 60) . ' seconds'),
        );
    }

    // Deux marches de suite n'en font qu'une.
    private function addLeg(array &$legs, array $leg): void
    {
        $last = array_key_last($legs);

        if ($leg['kind'] === 'walk' && $last !== null && $legs[$last]['kind'] === 'walk') {
            $legs[$last]['to'] = $leg['to'];
            $legs[$last]['minutes'] += $leg['minutes'];
        } else {
            $legs[] = $leg;
        }
    }

    private function readLeg(array $section): ?array
    {
        $from = $section['departure']['station']['name'] ?? '';
        $to = $section['arrival']['station']['name'] ?? '';
        $journey = $section['journey'] ?? null;

        if (!$journey) {
            $seconds = (int) ($section['walk']['duration'] ?? 0);

            return $seconds > 0 ? $this->createWalk($from, $to, $seconds) : null;
        }

        $category = $journey['category'] ?? '';
        $kind = self::KINDS[$category] ?? 'train';
        $number = (string) ($journey['number'] ?? '');
        // « L1 » se suffit à lui-même, mais « 33 » devient « RE 33 ».
        $label = match (true) {
            $kind !== 'train' => self::LABELS[$kind] . $number,
            preg_match('/^[A-Z]/', $number) === 1 => $number,
            default => trim($category . ' ' . $number),
        };

        return [
            'kind' => $kind,
            'label' => $label,
            'direction' => $journey['to'] ?? '',
            'from' => $from,
            'to' => $to,
            'departure' => new \DateTimeImmutable($section['departure']['departure']),
            'arrival' => new \DateTimeImmutable($section['arrival']['arrival']),
            'platform' => $kind === 'train' ? ($section['departure']['platform'] ?? null) : null,
            'delay' => max(0, (int) ($section['departure']['delay'] ?? 0)),
            'stops' => max(1, count($journey['passList'] ?? []) - 1),
        ];
    }

    private function createWalk(string $from, string $to, int $seconds): array
    {
        return ['kind' => 'walk', 'from' => $from, 'to' => $to, 'minutes' => (int) ceil($seconds / 60)];
    }

    private function getWalkTrip(TripSearch $search): ?array
    {
        $seconds = $this->getWalkSeconds($search->from->distanceTo($search->to->lat, $search->to->lng));
        if ($seconds === 0 || $seconds > self::MAX_WALK_ONLY_SECONDS) {
            return null;
        }

        $departure = $search->isArrival() ? $search->time->modify('-' . $seconds . ' seconds') : $search->time;

        return $this->createTrip(
            [$this->createWalk($search->from->name, $search->to->name, $seconds)],
            $departure,
            $departure->modify('+' . $seconds . ' seconds'),
        );
    }

    private function createTrip(array $legs, \DateTimeImmutable $departure, \DateTimeImmutable $arrival): array
    {
        return [
            'legs' => $legs,
            'departure' => $departure,
            'arrival' => $arrival,
            'minutes' => (int) round(($arrival->getTimestamp() - $departure->getTimestamp()) / 60),
            'transfers' => max(0, count($this->getLines($legs)) - 1),
            'walkMinutes' => array_sum(array_column($legs, 'minutes')),
            'next' => [],
            'earliest' => false,
        ];
    }

    private function getLines(array $legs): array
    {
        return array_column($legs, 'label');
    }

    // Une minute de marge : l'API compte en minutes, et « maintenant » a des secondes.
    private function isOnTime(array $trip, TripSearch $search): bool
    {
        return $search->isArrival()
            ? $trip['arrival'] <= $search->time
            : $trip['departure'] >= $search->time->modify('-1 minute');
    }

    // Un seul trajet par suite de lignes (les départs suivants vont dans « next »), sans ceux qui n'apportent rien.
    private function sortTrips(array $trips, TripSearch $search): array
    {
        usort($trips, fn (array $a, array $b) => $this->getCost($a, $search) <=> $this->getCost($b, $search));

        $groups = [];
        foreach ($trips as $trip) {
            $key = implode('>', $this->getLines($trip['legs']));
            if (!isset($groups[$key])) {
                $groups[$key] = $trip;
            } elseif ($this->isAnotherDeparture($trip, $groups[$key], $search)) {
                $groups[$key]['next'][] = $trip['departure'];
            }
        }

        $kept = [];
        foreach ($groups as $trip) {
            foreach ($kept as $better) {
                if ($this->getTimeCost($better, $search) <= $this->getTimeCost($trip, $search)
                    && $better['transfers'] <= $trip['transfers']
                    && $better['walkMinutes'] <= $trip['walkMinutes'] + self::WALK_TOLERANCE) {
                    continue 2;
                }
            }

            $trip['next'] = array_slice($trip['next'], 0, self::MAX_NEXT);
            sort($trip['next']);
            $kept[] = $trip;
        }

        $kept = array_slice($kept, 0, self::MAX_TRIPS);
        if ($kept) {
            $costs = array_map(fn (array $trip) => $this->getTimeCost($trip, $search), $kept);
            $first = array_search(min($costs), $costs, true);
            // Le premier est déjà « conseillé » : on ne signale le plus rapide que si c'en est un autre.
            $kept[$first]['earliest'] = $first > 0;
        }

        return $kept;
    }

    // Même premier arrêt, mais le passage d'après (ou celui d'avant, quand l'heure d'arrivée est fixée).
    private function isAnotherDeparture(array $trip, array $kept, TripSearch $search): bool
    {
        $isFurther = $search->isArrival() ? $trip['departure'] < $kept['departure'] : $trip['departure'] > $kept['departure'];

        return $isFurther && $trip['legs'][0]['to'] === $kept['legs'][0]['to'] && !in_array($trip['departure'], $kept['next']);
    }

    private function getCost(array $trip, TripSearch $search): int
    {
        return $this->getTimeCost($trip, $search) + $trip['transfers'] * self::TRANSFER_COST + $trip['walkMinutes'] * self::WALK_COST;
    }

    // Arriver le plus tôt possible ou, quand l'heure d'arrivée est fixée, partir le plus tard possible.
    private function getTimeCost(array $trip, TripSearch $search): int
    {
        return $search->isArrival() ? -$trip['departure']->getTimestamp() : $trip['arrival']->getTimestamp();
    }
}
