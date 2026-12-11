<?php

namespace App\Tests\Controller;

use App\Entity\Alert;
use App\Entity\Border;
use App\Entity\BorderReading;
use App\Entity\Commute;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class AppTestCase extends WebTestCase
{
    protected const PASSWORD = 'un-mot-de-passe-long';

    protected KernelBrowser $client;

    protected EntityManagerInterface $entityManager;

    protected Border $border;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        static::getContainer()->get('cache.app')->clear();
        static::getContainer()->get('cache.rate_limiter')->clear();

        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $this->border = $this->createBorder('Moillesulaz', 'moillesulaz');
    }

    protected function createBorder(string $name, string $slug): Border
    {
        $border = new Border();
        $border->setName($name);
        $border->setSlug($slug);
        $border->setFrenchSide('Gaillard');
        $border->setSwissSide('Thônex');
        $border->setRoad('Route de Genève');
        $border->setStartLat(46.19105);
        $border->setStartLng(6.21180);
        $border->setEndLat(46.19310);
        $border->setEndLng(6.20250);

        $this->entityManager->persist($border);
        $this->entityManager->flush();

        return $border;
    }

    // Sans sens ($direction à null), c'est un ancien relevé sur 1 km.
    protected function createReading(int $minutes, string $date = 'now', ?Border $border = null, ?string $direction = BorderReading::TO_GENEVA): BorderReading
    {
        $reading = new BorderReading();
        $reading->setBorder($border ?? $this->border);
        if ($direction) {
            $reading->setDirection($direction);
        }
        $reading->setMeasuredAt(new \DateTimeImmutable($date));
        $reading->setFreeFlowSeconds(120);
        $reading->setTravelSeconds(120 + $minutes * 60);
        $reading->setDelaySeconds($minutes * 60);

        $this->entityManager->persist($reading);
        $this->entityManager->flush();

        return $reading;
    }

    protected function createUser(string $email, bool $verified = true): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $user->setVerified($verified);
        $user->setAlertsConsent(true);
        $user->setCommute(new Commute());

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    protected function createAlert(User $user, int $threshold = 10): Alert
    {
        $alert = new Alert();
        $alert->setBorder($this->border);
        $alert->setThresholdMinutes($threshold);
        $alert->setWindowStart(new \DateTimeImmutable('00:00'));
        $alert->setWindowEnd(new \DateTimeImmutable('23:59'));
        $user->addAlert($alert);

        $this->entityManager->persist($alert);
        $this->entityManager->flush();

        return $alert;
    }
}
