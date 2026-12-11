<?php

namespace App\DataFixtures;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Service\MeasureSchedule;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class ReadingFixtures extends Fixture implements DependentFixtureInterface
{
    // Retard typique en minutes, heure par heure : le matin vers Genève, le soir vers la France.
    private const RUSH = [
        BorderReading::TO_GENEVA => [6 => 4, 7 => 12, 8 => 16, 9 => 11, 10 => 6, 11 => 4, 12 => 3, 13 => 3, 14 => 3, 15 => 3, 16 => 4, 17 => 4, 18 => 3, 19 => 2, 20 => 1, 21 => 1],
        BorderReading::TO_FRANCE => [6 => 1, 7 => 2, 8 => 3, 9 => 3, 10 => 3, 11 => 3, 12 => 4, 13 => 3, 14 => 4, 15 => 6, 16 => 11, 17 => 16, 18 => 13, 19 => 6, 20 => 3, 21 => 2],
    ];

    private const BUSY = ['moillesulaz' => 1.0, 'thonex-vallard' => 0.7, 'veyrier' => 0.3, 'croix-de-rozon' => 0.2, 'bardonnex' => 1.2, 'perly' => 0.5];

    public function load(ObjectManager $manager): void
    {
        $schedule = new MeasureSchedule();
        $start = new \DateTimeImmutable('-5 weeks midnight');
        $now = new \DateTimeImmutable();
        $count = 0;

        foreach (self::BUSY as $slug => $factor) {
            $border = $this->getReference('border-' . $slug, Border::class);
            $date = $start;

            while ($date < $now) {
                // Mêmes moments de mesure qu'en ligne : 15 minutes aux heures de pointe, une heure sinon, rien la nuit.
                foreach ($schedule->getDirectionsDue($date) as $direction) {
                    $minutes = self::RUSH[$direction][(int) $date->format('G')] ?? 0;
                    if ((int) $date->format('N') >= 6) {
                        $minutes = $minutes / 3;
                    }

                    $delay = (int) round(($minutes * $factor + mt_rand(0, 20) / 10) * 60);
                    $freeFlow = 600;

                    $reading = new BorderReading();
                    $reading->setBorder($border);
                    $reading->setDirection($direction);
                    $reading->setMeasuredAt($date);
                    $reading->setFreeFlowSeconds($freeFlow);
                    $reading->setTravelSeconds($freeFlow + $delay);
                    $reading->setDelaySeconds($delay);
                    $manager->persist($reading);

                    $count++;
                    if ($count % 500 === 0) {
                        $manager->flush();
                    }
                }

                $date = $date->modify('+15 minutes');
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [BorderFixtures::class];
    }
}
