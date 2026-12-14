<?php

namespace App\Service;

use App\Entity\Commute;
use App\Repository\BorderRepository;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Garde le trajet d'un visiteur sans compte dans son navigateur : gare, douane et heure de départ.
 * Le compte ne sert qu'aux alertes par e-mail.
 */
class CommuteCookie
{
    public const NAME = 'trajet';

    private const LIFETIME = '+1 year';

    public function __construct(private BorderRepository $borderRepository)
    {
    }

    // Le trajet du cookie, jamais enregistré en base ; null si le cookie est absent ou illisible.
    public function read(Request $request): ?Commute
    {
        $data = json_decode((string) $request->cookies->get(self::NAME, ''), true);
        if (!is_array($data) || !in_array($data['gare'] ?? null, TrainClient::STATIONS, true)) {
            return null;
        }

        $commute = new Commute();
        $commute->setStationFrom($data['gare']);

        if (is_string($data['douane'] ?? null)) {
            $commute->setBorder($this->borderRepository->findOneBy(['slug' => $data['douane'], 'active' => true]));
        }

        if (is_string($data['depart'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data['depart'])) {
            $commute->setLeaveAt(new \DateTimeImmutable($data['depart']));
        }

        return $commute;
    }

    public function create(Commute $commute, bool $secure): Cookie
    {
        $value = json_encode([
            'gare' => $commute->getStationFrom(),
            'douane' => $commute->getBorder()?->getSlug(),
            'depart' => $commute->getLeaveAt()->format('H:i'),
        ]);

        return Cookie::create(self::NAME, $value, new \DateTimeImmutable(self::LIFETIME), '/', null, $secure, true, false, Cookie::SAMESITE_LAX);
    }
}
