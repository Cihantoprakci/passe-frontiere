<?php

namespace App\Tests\Controller;

use App\Repository\VisitCountRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class VisitTest extends AppTestCase
{
    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) AppleWebKit/605.1.15 Version/26.0 Mobile/15E148 Safari/604.1';

    #[DataProvider('getArrivals')]
    public function testVisitKeepsOnlyWhereItComesFrom(string $url, ?string $referer, string $source): void
    {
        $this->open($url, $referer);

        $this->assertResponseIsSuccessful();
        $this->assertSame([$source => 1], $this->getSources());
        $this->assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public static function getArrivals(): array
    {
        return [
            ['/methode', null, 'Lien direct ou appli'],
            ['/methode', 'https://www.google.fr/', 'Google'],
            ['/methode', 'android-app://com.google.android.googlequicksearchbox/', 'Google'],
            ['/methode', 'https://l.facebook.com/', 'Facebook'],
            ['/methode?fbclid=abc', null, 'Facebook'],
            ['/methode', 'https://www.bing.com/', 'Autre moteur de recherche'],
            ['/methode', 'https://forum.example/secret?nom=dupont', 'Autre site'],
            ['/methode', 'n\'importe quoi', 'Lien direct ou appli'],
        ];
    }

    public function testMovingInsideTheSiteIsNotANewVisit(): void
    {
        $this->open('/douanes?sens=france', 'https://www.google.fr/');
        $this->open('/douanes/moillesulaz?jour=2', 'http://localhost/douanes?sens=france');
        $this->open('/douanes/moillesulaz', 'http://localhost/douanes');

        $this->assertSame(['Google' => 1], $this->getSources());
        $this->assertSame(['/douanes/moillesulaz' => 2, '/douanes' => 1], $this->getRepository()->countViewsByPage(new \DateTimeImmutable('today')));
    }

    #[DataProvider('getIgnored')]
    public function testRobotsAndOtherPagesAreNotCounted(string $url, array $server): void
    {
        $this->client->request('GET', $url, server: $server);

        $this->assertSame([], $this->getSources());
    }

    public static function getIgnored(): array
    {
        $phone = ['HTTP_USER_AGENT' => self::PHONE, 'HTTP_SEC_FETCH_SITE' => 'none'];

        return [
            'robot de Google' => ['/methode', ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'] + $phone],
            'aperçu de Facebook' => ['/methode', ['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'] + $phone],
            'robot déguisé' => ['/methode', ['HTTP_USER_AGENT' => self::PHONE]],
            'page préchargée' => ['/methode', ['HTTP_SEC_PURPOSE' => 'prefetch;prerender'] + $phone],
            'page introuvable' => ['/douanes/inconnue', $phone],
            'connexion' => ['/connexion', $phone],
            'plan du site' => ['/sitemap.xml', $phone],
        ];
    }

    public function testSiteStillWorksWhenTheCounterIsDown(): void
    {
        $this->entityManager->getConnection()->executeStatement('DROP TABLE visit_count');

        $this->open('/methode');

        $this->assertResponseIsSuccessful();
    }

    public function testVisitsPageIsOnlyForTheAdmin(): void
    {
        $this->client->request('GET', '/mon-compte/visites');
        $this->assertResponseRedirects('/connexion');

        $this->client->loginUser($this->createUser('client@example.com'));
        $this->client->request('GET', '/mon-compte/visites');
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/mon-compte');
        $this->assertSelectorNotExists('a[href="/mon-compte/visites"]');
    }

    public function testAdminSeesTheNumbersAndIsNotCounted(): void
    {
        $repository = $this->getRepository();
        $today = new \DateTimeImmutable('today');
        $repository->add('/douanes/moillesulaz', 'Google', $today);
        $repository->add('/', 'Facebook', $today);
        $repository->add('/', 'Facebook', $today->modify('-3 days'));
        $repository->add('/', 'Facebook', $today->modify('-20 days'));
        $repository->add('/', 'Facebook', $today->modify('-30 days'));
        $repository->add('/trains', 'interne', $today);

        $user = $this->createUser('admin@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();
        $this->client->loginUser($user);

        $this->open('/methode');
        $crawler = $this->client->request('GET', '/mon-compte/visites');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['2', '3', '4'], $crawler->filter('.totals dd')->each(fn ($node) => $node->text()));
        $this->assertCount(14, $crawler->filter('.hours__item'));
        $this->assertSame(['Facebook 3', 'Google 1'], $crawler->filter('.ranking')->eq(0)->filter('li')->each(fn ($node) => $node->text()));
        $this->assertSame(['Accueil 3', 'Douane de Moillesulaz 1', 'Trains 1'], $crawler->filter('.ranking')->eq(1)->filter('li')->each(fn ($node) => $node->text()));

        $this->client->request('GET', '/mon-compte');
        $this->assertSelectorExists('a[href="/mon-compte/visites"]');
    }

    public function testOnlyAConfirmedAccountCanBecomeAdmin(): void
    {
        $this->createUser('oui@example.com');
        $this->createUser('non@example.com', false);
        $command = new CommandTester((new Application(static::$kernel))->find('app:make-admin'));

        $this->assertSame(0, $command->execute(['email' => 'oui@example.com']));
        $this->assertSame(1, $command->execute(['email' => 'non@example.com']));
        $this->assertSame(1, $command->execute(['email' => 'inconnu@example.com']));

        $roles = $this->entityManager->getConnection()->fetchAllKeyValue('SELECT email, roles FROM `user` ORDER BY email');
        $this->assertSame(['non@example.com' => '[]', 'oui@example.com' => '["ROLE_ADMIN"]'], $roles);
    }

    private function open(string $url, ?string $referer = null): void
    {
        $server = ['HTTP_USER_AGENT' => self::PHONE, 'HTTP_SEC_FETCH_SITE' => 'none'];
        if ($referer !== null) {
            $server['HTTP_REFERER'] = $referer;
        }

        // Une nouvelle arrivée : on ne garde pas l'adresse de la page ouverte juste avant.
        $this->client->getHistory()->clear();
        $this->client->request('GET', $url, server: $server);
    }

    private function getSources(): array
    {
        return $this->getRepository()->countVisitsBySource(new \DateTimeImmutable('today'));
    }

    private function getRepository(): VisitCountRepository
    {
        return static::getContainer()->get(VisitCountRepository::class);
    }
}
