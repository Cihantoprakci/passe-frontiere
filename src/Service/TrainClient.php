<?php

namespace App\Service;

use App\Entity\BorderReading;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class TrainClient
{
    public const STATIONS = ['Annemasse', 'Reignier', 'La Roche-sur-Foron', 'Thonon-les-Bains', 'Évian-les-Bains'];

    public const ARRIVAL = 'Genève-Cornavin';

    private const API_LIMIT = 8;

    // Tram et bus : l'API en propose parfois pour rejoindre une autre gare.
    private const NOT_TRAINS = ['T', 'B', 'BUS'];

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {
    }

    // $direction : vers Genève (de la gare à Genève-Cornavin) ou vers la France (le retour, de Genève-Cornavin à la gare).
    public function getNextTrains(string $station, int $limit = 6, ?\DateTimeImmutable $from = null, string $direction = BorderReading::TO_GENEVA): array
    {
        $from ??= new \DateTimeImmutable();
        $trains = [];

        foreach ($this->getTrains($station, $from, $direction) as $train) {
            if ($train['departure']->modify('+' . $train['delay'] . ' minutes') >= $from) {
                $trains[] = $train;
            }
        }

        return array_slice($trains, 0, $limit);
    }

    private function getTrains(string $station, \DateTimeImmutable $from, string $direction): array
    {
        $slot = $from > new \DateTimeImmutable() ? $from->format('H:i') : 'now';
        $key = 'trains_' . md5($station . $slot . $direction);
        [$start, $end] = $direction === BorderReading::TO_FRANCE ? [self::ARRIVAL, $station] : [$station, self::ARRIVAL];

        return $this->cache->get($key, function (ItemInterface $item) use ($start, $end, $from) {
            $item->expiresAfter(60);

            try {
                $response = $this->httpClient->request('GET', 'https://transport.opendata.ch/v1/connections', [
                    'query' => [
                        'from' => $start,
                        'to' => $end,
                        'date' => $from->format('Y-m-d'),
                        'time' => $from->format('H:i'),
                        'limit' => self::API_LIMIT,
                    ],
                ]);

                return $this->readConnections($response->toArray());
            } catch (\Exception $e) {
                $item->expiresAfter(10);

                return [];
            }
        });
    }

    private function readConnections(array $data): array
    {
        $trains = [];

        foreach ($data['connections'] ?? [] as $connection) {
            $section = $connection['sections'][0] ?? null;
            if (!$section || empty($section['journey']) || in_array($section['journey']['category'] ?? '', self::NOT_TRAINS, true)) {
                continue;
            }

            $line = (string) $section['journey']['number'];
            if (!str_starts_with($line, 'L')) {
                $line = $section['journey']['category'] . ' ' . $line;
            }

            $trains[] = [
                'departure' => new \DateTimeImmutable($connection['from']['departure']),
                'arrival' => new \DateTimeImmutable($connection['to']['arrival']),
                'line' => $line,
                'direction' => $section['journey']['to'],
                'platform' => $connection['from']['platform'],
                'delay' => (int) ($connection['from']['delay'] ?? 0),
                'minutes' => $this->durationInMinutes($connection['duration']),
            ];
        }

        return $trains;
    }

    private function durationInMinutes(string $duration): int
    {
        preg_match('/(\d+)d(\d+):(\d+):(\d+)/', $duration, $parts);

        if (!$parts) {
            return 0;
        }

        return (int) $parts[1] * 1440 + (int) $parts[2] * 60 + (int) $parts[3];
    }
}
