<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * D'où vient une visite. Seul un nom de cette liste est gardé, jamais l'adresse de la page précédente.
 */
class VisitSource
{
    public const INTERNAL = 'interne';

    public const DIRECT = 'Lien direct ou appli';

    public const OTHER = 'Autre site';

    // Les applis Android donnent un nom à l'envers : com.google.android…, com.facebook.katana.
    private const KNOWN = [
        'Google' => '/(^|\.)google\./',
        'Facebook' => '/(^|\.)(facebook|messenger)\./',
        'Instagram' => '/(^|\.)instagram\./',
        'Autre moteur de recherche' => '/(^|\.)(bing|duckduckgo|ecosia|qwant|yahoo)\./',
    ];

    public function find(Request $request): string
    {
        $host = strtolower((string) parse_url($request->headers->get('Referer', ''), PHP_URL_HOST));
        if ($host === strtolower($request->getHost())) {
            return self::INTERNAL;
        }

        foreach (self::KNOWN as $name => $pattern) {
            if (preg_match($pattern, $host)) {
                return $name;
            }
        }

        // L'appli Facebook cache souvent d'où l'on vient, mais elle ajoute « fbclid » à l'adresse.
        if ($request->query->has('fbclid')) {
            return 'Facebook';
        }

        return $host === '' ? self::DIRECT : self::OTHER;
    }
}
