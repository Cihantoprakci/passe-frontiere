<?php

namespace App\Service;

use App\Trip\Place;
use App\Trip\TripSearch;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Garde la dernière recherche de trajet dans le navigateur, et nulle part sur le serveur :
 * un départ et une arrivée sont souvent un domicile et un lieu de travail.
 */
class TripCookie
{
    public const NAME = 'recherche';

    private const LIFETIME = '+1 year';

    public function read(Request $request): ?TripSearch
    {
        $data = json_decode((string) $request->cookies->get(self::NAME, ''), true);
        if (!is_array($data)) {
            return null;
        }

        foreach (['de', 'deRef', 'a', 'aRef', 'mode', 'heure'] as $key) {
            if (!is_string($data[$key] ?? null)) {
                return null;
            }
        }

        $from = Place::fromRef($data['de'], $data['deRef']);
        $to = Place::fromRef($data['a'], $data['aRef']);

        return $from && $to ? TripSearch::create($from, $to, $data['mode'], $data['heure']) : null;
    }

    public function create(TripSearch $search, bool $secure): Cookie
    {
        $value = json_encode([
            'de' => $search->from->name,
            'deRef' => $search->from->getRef(),
            'a' => $search->to->name,
            'aRef' => $search->to->getRef(),
            'mode' => $search->mode,
            'heure' => $search->getTimeValue(),
        ]);

        return Cookie::create(self::NAME, $value, new \DateTimeImmutable(self::LIFETIME), '/', null, $secure, true, false, Cookie::SAMESITE_LAX);
    }
}
