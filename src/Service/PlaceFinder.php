<?php

namespace App\Service;

use App\Trip\Place;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Trouve un arrêt, une adresse ou un lieu des deux côtés de la frontière.
 * Arrêts : transport.opendata.ch. Adresses : geo.admin.ch en Suisse, la Géoplateforme de l'IGN en France.
 */
class PlaceFinder
{
    public const MIN_LENGTH = 3;

    private const MAX_PER_SOURCE = 4;

    private const MAX_RESULTS = 8;

    // Le bassin genevois dans le système suisse (MN95) : ouest, sud, est, nord.
    private const SWISS_BOX = '2480000,1105000,2515000,1140000';

    // Les sigles que tout le monde emploie, mais que les sources ne connaissent pas.
    private const SHORT_NAMES = ['hug' => 'Genève, Hôpital', 'onu' => 'Genève, Nations'];

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @return list<Place>
     */
    public function search(string $text): array
    {
        $text = mb_substr(trim(preg_replace('/\s+/', ' ', $text)), 0, 100);
        $text = self::SHORT_NAMES[mb_strtolower($text)] ?? $text;
        if (mb_strlen($text) < self::MIN_LENGTH) {
            return [];
        }

        return $this->cache->get('places_' . md5(mb_strtolower($text)), function (ItemInterface $item) use ($text) {
            $item->expiresAfter(86400);

            // Les 3 demandes partent en même temps.
            $stops = $this->httpClient->request('GET', 'https://transport.opendata.ch/v1/locations', ['query' => ['query' => $text]]);
            $swiss = $this->httpClient->request('GET', 'https://api3.geo.admin.ch/rest/services/api/SearchServer', ['query' => [
                'searchText' => $text, 'type' => 'locations', 'origins' => 'address', 'bbox' => self::SWISS_BOX, 'sr' => 2056, 'lang' => 'fr', 'limit' => 5,
            ]]);
            $french = $this->httpClient->request('GET', 'https://data.geopf.fr/geocodage/search', ['query' => [
                'q' => $text, 'lat' => 46.19, 'lon' => 6.23, 'limit' => 8,
            ]]);

            // Les adresses sans rapport avec le texte sont écartées ; les arrêts approchants servent en cas de faute de frappe.
            $allStops = $this->readStops($this->getData($stops, $item));
            $stops = $this->keepMatches($allStops, $text);
            $addresses = array_merge(
                array_slice($this->keepMatches($this->readFrenchAddresses($this->getData($french, $item)), $text), 0, self::MAX_PER_SOURCE),
                array_slice($this->keepMatches($this->readSwissAddresses($this->getData($swiss, $item)), $text), 0, self::MAX_PER_SOURCE),
            );
            $stops = array_slice($stops || $addresses ? $stops : $allStops, 0, self::MAX_PER_SOURCE);

            // Un numéro dans le texte : c'est sûrement une adresse. Sinon, les arrêts d'abord.
            $places = preg_match('/\d/', $text) ? array_merge($addresses, $stops) : array_merge($stops, $addresses);
            // Les lieux sans arrêt (entreprises, musées) en dernier.
            usort($places, fn (Place $a, Place $b) => ($a->kind === 'place') <=> ($b->kind === 'place'));

            return array_slice($this->removeDoubles($places), 0, self::MAX_RESULTS);
        });
    }

    /**
     * Les arrêts autour d'un point, du plus proche au plus loin.
     *
     * @return list<Place>
     */
    public function findNearbyStops(Place $place): array
    {
        $x = number_format($place->lat, 4, '.', '');
        $y = number_format($place->lng, 4, '.', '');

        $stops = $this->cache->get('stops_' . md5($x . ',' . $y), function (ItemInterface $item) use ($x, $y) {
            // Sans cette liste, le calcul retombe sur la marche de l'API, souvent fausse en France : on essaie 2 fois.
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                $item->expiresAfter(30 * 86400);
                $response = $this->httpClient->request('GET', 'https://transport.opendata.ch/v1/locations', ['query' => ['x' => $x, 'y' => $y, 'type' => 'station']]);
                $stops = $this->readStops($this->getData($response, $item));
                if ($stops) {
                    return $stops;
                }
            }

            return [];
        });

        usort($stops, fn (Place $a, Place $b) => $place->distanceTo($a->lat, $a->lng) <=> $place->distanceTo($b->lat, $b->lng));

        return $stops;
    }

    // Une source en panne ne bloque pas les autres, et le résultat incomplet n'est gardé que quelques secondes.
    private function getData(ResponseInterface $response, ItemInterface $item): array
    {
        try {
            return $response->toArray();
        } catch (\Exception) {
            $item->expiresAfter(10);

            return [];
        }
    }

    private function readStops(array $data): array
    {
        $places = [];

        foreach ($data['stations'] ?? [] as $station) {
            $name = $station['name'] ?? '';
            $id = $station['id'] ?? null;
            // Sans numéro, c'est un lieu connu (Rolex, un musée…) ; les adresses viennent d'ailleurs.
            if (!isset($station['coordinate']['x'], $station['coordinate']['y']) || (!$id && preg_match('/\d/', $name))) {
                continue;
            }

            $places[] = new Place(
                preg_replace('/\bGenf\b/', 'Genève', $name),
                (float) $station['coordinate']['x'],
                (float) $station['coordinate']['y'],
                $id ? (string) $id : null,
                $id ? ($station['icon'] ?? 'bus') : 'place',
            );
        }

        return array_values(array_filter($places, fn (Place $place) => $place->isInZone()));
    }

    private function readSwissAddresses(array $data): array
    {
        $places = [];

        foreach ($data['results'] ?? [] as $result) {
            $address = $result['attrs'] ?? [];
            if (isset($address['label'], $address['lat'], $address['lon'])) {
                // « Rue de Lausanne 20 <b>1201 Genève</b> » devient « Rue de Lausanne 20, 1201 Genève ».
                $name = strip_tags(str_replace(' <b>', ', <b>', $address['label']));
                $places[] = new Place($name, (float) $address['lat'], (float) $address['lon']);
            }
        }

        return array_values(array_filter($places, fn (Place $place) => $place->isInZone()));
    }

    private function readFrenchAddresses(array $data): array
    {
        $places = [];

        foreach ($data['features'] ?? [] as $feature) {
            [$lng, $lat] = $feature['geometry']['coordinates'] ?? [0, 0];
            $address = $feature['properties'] ?? [];
            if (isset($address['name'], $address['city'])) {
                $name = $address['name'] === $address['city'] ? $address['city'] : $address['name'] . ', ' . ($address['postcode'] ?? '') . ' ' . $address['city'];
                $places[] = new Place($name, (float) $lat, (float) $lng);
            }
        }

        return array_values(array_filter($places, fn (Place $place) => $place->isInZone()));
    }

    // Les lieux dont le nom contient tous les mots du texte, sans tenir compte des accents.
    private function keepMatches(array $places, string $text): array
    {
        preg_match_all('/[a-z0-9]{3,}/', $this->simplify($text), $words);

        return array_values(array_filter($places, function (Place $place) use ($words) {
            $name = $this->simplify($place->name);

            return !array_filter($words[0], fn (string $word) => !str_contains($name, $word));
        }));
    }

    private function simplify(string $text): string
    {
        return (new AsciiSlugger())->slug($text, ' ')->lower()->toString();
    }

    private function removeDoubles(array $places): array
    {
        $unique = [];
        foreach ($places as $place) {
            $unique[mb_strtolower($place->name)] ??= $place;
        }

        return array_values($unique);
    }
}
