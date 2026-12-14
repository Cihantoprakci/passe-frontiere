<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Service\CommuteCookie;
use Symfony\Component\BrowserKit\Cookie;

class CommuteTest extends AppTestCase
{
    public function testVisitorCanChooseStationWithoutAccount(): void
    {
        $this->client->request('GET', '/mon-trajet');
        $this->assertResponseIsSuccessful();

        $this->chooseCommute('Thonon-les-Bains', '07:45');

        $this->assertResponseRedirects('/');
        $this->assertNotNull($this->client->getCookieJar()->get(CommuteCookie::NAME));

        $this->client->request('GET', '/?sens=geneve');
        $this->assertSelectorTextContains('.hero__text', 'Thonon-les-Bains vers Genève-Cornavin');
    }

    public function testVisitorStationIsUsedOnTrainPage(): void
    {
        $this->client->request('GET', '/mon-trajet');
        $this->chooseCommute('Reignier', '07:10');

        $this->client->request('GET', '/trains');
        $this->assertSelectorExists('#gare option[value="Reignier"][selected]');
    }

    public function testBrokenCookieIsIgnored(): void
    {
        $this->client->getCookieJar()->set(new Cookie(CommuteCookie::NAME, '{"gare":"Lyon","douane":"inconnue"}'));

        $this->client->request('GET', '/?sens=geneve');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.hero__text', 'Annemasse vers Genève-Cornavin');
    }

    public function testLoggedInUserSavesCommuteInAccount(): void
    {
        $user = $this->createUser('lea@example.com');
        $this->client->loginUser($user);

        $this->client->request('GET', '/mon-trajet');
        $this->chooseCommute('Évian-les-Bains', '06:50');

        $this->assertNull($this->client->getCookieJar()->get(CommuteCookie::NAME));
        $this->entityManager->clear();
        $saved = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'lea@example.com']);
        $this->assertSame('Évian-les-Bains', $saved->getCommute()->getStationFrom());
        $this->assertSame('06:50', $saved->getCommute()->getLeaveAt()->format('H:i'));
    }

    public function testNewAccountKeepsTheCommuteChosenBefore(): void
    {
        $this->client->request('GET', '/mon-trajet');
        $this->chooseCommute('La Roche-sur-Foron', '07:20');

        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[email]' => 'sami@example.com',
            'registration[plainPassword]' => self::PASSWORD,
            'registration[agreePrivacy]' => true,
        ], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);

        $this->entityManager->clear();
        $saved = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'sami@example.com']);
        $this->assertSame('La Roche-sur-Foron', $saved->getCommute()->getStationFrom());
        $this->assertSame('moillesulaz', $saved->getCommute()->getBorder()->getSlug());
    }

    private function chooseCommute(string $station, string $leaveAt): void
    {
        $this->client->submitForm('Enregistrer mon trajet', [
            'commute[stationFrom]' => $station,
            'commute[border]' => (string) $this->border->getId(),
            'commute[leaveAt]' => $leaveAt,
        ], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
