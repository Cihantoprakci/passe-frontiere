<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;

/**
 * Le ciel du décor : il suit le vrai lever et le vrai coucher du soleil à Genève.
 */
class SkyExtension
{
    private const LAT = 46.2;

    private const LNG = 6.15;

    // L'aube dure encore un peu après le lever, le soir commence un peu avant le coucher.
    private const GOLDEN_SECONDS = 40 * 60;

    /**
     * @return array{moment: string, x: int, y: int} le moment, et la place du soleil en % du décor
     */
    #[AsTwigFunction('sky')]
    public function getSky(?\DateTimeImmutable $now = null): array
    {
        $time = ($now ?? new \DateTimeImmutable())->getTimestamp();
        $sun = date_sun_info($time, self::LAT, self::LNG);

        $moment = match (true) {
            $time < $sun['civil_twilight_begin'], $time > $sun['civil_twilight_end'] => 'nuit',
            $time < $sun['sunrise'] + self::GOLDEN_SECONDS => 'aube',
            $time > $sun['sunset'] - self::GOLDEN_SECONDS => 'soir',
            default => 'jour',
        };

        $progress = ($time - $sun['sunrise']) / ($sun['sunset'] - $sun['sunrise']);
        $progress = max(0, min(1, $progress));

        // La nuit, c'est la lune : elle reste en haut à droite.
        if ($moment === 'nuit') {
            return ['moment' => $moment, 'x' => 82, 'y' => 16];
        }

        return [
            'moment' => $moment,
            'x' => (int) round(14 + 72 * $progress),
            'y' => (int) round(90 - 74 * sin(M_PI * $progress)),
        ];
    }
}
