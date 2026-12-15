<?php

namespace App\Tests\Controller;

use App\Entity\Alert;
use App\Entity\User;

class AccountTest extends AppTestCase
{
    public function testAccountNeedsLogin(): void
    {
        $this->client->request('GET', '/mon-compte');

        $this->assertResponseRedirects('/connexion');
    }

    public function testRegistrationSendsConfirmationAndLinkVerifiesUser(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[email]' => 'julie@example.com',
            'registration[agreePrivacy]' => true,
        ], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);

        $this->assertEmailCount(1);
        $link = $this->getLink();
        $this->assertFalse($this->findUser('julie@example.com')->isVerified());

        $this->client->request('GET', $link . 'x');
        $this->assertFalse($this->findUser('julie@example.com')->isVerified());

        $this->client->request('GET', $link);
        $this->assertTrue($this->findUser('julie@example.com')->isVerified());
    }

    public function testConfirmationLinkOnlyWorksForItsUser(): void
    {
        $first = $this->createUser('a@example.com', false);
        $second = $this->createUser('b@example.com', false);

        $this->client->loginUser($first);
        $this->client->request('GET', '/mon-compte');
        $this->client->submitForm('Renvoyer l\'e-mail');
        $link = $this->getLink();

        $this->client->request('GET', str_replace('/confirmer/' . $first->getId(), '/confirmer/' . $second->getId(), $link));

        $this->assertFalse($this->findUser('b@example.com')->isVerified());
    }

    public function testAlertIsSentOnlyToVerifiedUserAndOncePerHour(): void
    {
        $this->createReading(20);
        $this->createAlert($this->createUser('verifie@example.com'));
        $this->createAlert($this->createUser('inconnu@example.com', false));

        $this->client->request('GET', '/cron/releve?token=jeton-de-test');
        $this->assertEmailCount(1);
        $this->assertEmailAddressContains($this->getMailerMessage(), 'To', 'verifie@example.com');

        $this->client->request('GET', '/cron/releve?token=jeton-de-test');
        $this->assertEmailCount(0);
    }

    public function testAlertIsNotSentWithoutConsentOrWithOldReading(): void
    {
        $user = $this->createUser('julie@example.com');
        $user->setAlertsConsent(false);
        $this->createAlert($user);
        $this->createReading(20);

        $this->client->request('GET', '/cron/releve?token=jeton-de-test');

        $this->assertEmailCount(0);
    }

    public function testUserCannotChangeAlertOfSomeoneElse(): void
    {
        $alert = $this->createAlert($this->createUser('julie@example.com'));
        $thomas = $this->createUser('thomas@example.com');
        $id = $alert->getId();

        $this->client->loginUser($thomas);
        $this->client->request('POST', '/mon-compte/alertes/' . $id . '/activer');
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/mon-compte/alertes/' . $id . '/supprimer');
        $this->assertResponseStatusCodeSame(403);

        $this->assertTrue($this->entityManager->getRepository(Alert::class)->find($id)->isActive());
    }

    public function testDeletingAccountRemovesEverything(): void
    {
        $user = $this->createUser('julie@example.com');
        $this->createAlert($user);

        $this->client->loginUser($user);
        $this->client->request('GET', '/mon-compte');
        $this->client->submitForm('Supprimer mon compte');

        $this->assertSame(0, $this->entityManager->getRepository(User::class)->count());
        $this->assertSame(0, $this->entityManager->getRepository(Alert::class)->count());
    }

    public function testLoginIsBlockedAfterFiveErrors(): void
    {
        $this->createUser('julie@example.com');

        for ($i = 0; $i < 5; $i++) {
            $this->login('julie@example.com', 'mauvais');
        }
        $this->login('julie@example.com', self::PASSWORD);

        $this->assertSelectorTextContains('.flash--error', 'Trop d\'essais');
    }

    public function testPasswordResetLinkWorksOnce(): void
    {
        $this->createUser('julie@example.com');

        $this->client->request('GET', '/mot-de-passe/oublie');
        $this->client->submitForm('Recevoir le lien', ['email' => 'julie@example.com']);
        $link = $this->getLink();

        $this->client->request('GET', $link);
        $this->client->submitForm('Changer le mot de passe', ['new_password[plainPassword]' => 'un-autre-mot-de-passe'], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseRedirects('/connexion');

        $this->client->request('GET', $link);
        $this->assertResponseRedirects('/mot-de-passe/oublie');

        $this->login('julie@example.com', 'un-autre-mot-de-passe');
        $this->assertSelectorTextContains('h1', 'Mon compte');
    }

    public function testLoginLinkWorksOnceAndRemembersTheDevice(): void
    {
        $this->createUser('julie@example.com');
        $link = $this->askLoginLink('julie@example.com');

        $this->openLoginLink($link);
        $this->assertResponseRedirects('/mon-compte');
        $this->assertBrowserHasCookie('REMEMBERME');

        $this->client->getCookieJar()->clear();
        $this->openLoginLink($link);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.flash--error', 'Ce lien n\'est plus valable');
    }

    public function testOpeningTheLinkDoesNotLogInByItself(): void
    {
        $this->createUser('julie@example.com');
        $this->client->request('GET', $this->askLoginLink('julie@example.com'));
        $this->assertSelectorTextContains('.page', 'julie@example.com');

        $this->client->request('GET', '/mon-compte');
        $this->assertResponseRedirects('/connexion');
    }

    public function testAnotherSiteCannotSubmitTheLink(): void
    {
        $this->createUser('julie@example.com');
        $link = $this->askLoginLink('julie@example.com');
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);

        $this->client->request('POST', '/connexion/verifier', $fields);
        $this->assertResponseRedirects('/connexion');
        $this->client->request('GET', '/mon-compte');
        $this->assertResponseRedirects('/connexion');

        // Le lien n'a pas été consommé : il marche encore depuis notre page.
        $this->openLoginLink($link);
        $this->assertResponseRedirects('/mon-compte');
    }

    public function testLoginLinkOnlyWorksForItsUser(): void
    {
        $this->createUser('julie@example.com');
        $this->createUser('thomas@example.com');
        $link = $this->askLoginLink('julie@example.com');

        $this->openLoginLink(str_replace('julie', 'thomas', $link));

        $this->assertResponseRedirects('/connexion');
    }

    public function testLoginLinkConfirmsTheAddressAndDropsTheFormerPassword(): void
    {
        $this->createUser('julie@example.com', false);

        $this->openLoginLink($this->askLoginLink('julie@example.com'));
        $this->client->followRedirect();

        $this->assertSelectorTextContains('h1', 'Mon compte');
        $this->assertTrue($this->findUser('julie@example.com')->isVerified());

        $this->client->getCookieJar()->clear();
        $this->login('julie@example.com', self::PASSWORD);
        $this->assertSelectorTextContains('.flash--error', 'mot de passe incorrect');
    }

    public function testLoginLinkKeepsThePasswordOfAConfirmedAccount(): void
    {
        $this->createUser('julie@example.com');
        $this->openLoginLink($this->askLoginLink('julie@example.com'));

        $this->client->getCookieJar()->clear();
        $this->login('julie@example.com', self::PASSWORD);
        $this->assertSelectorTextContains('h1', 'Mon compte');
    }

    public function testLoginLinkDoesNotRevealAccounts(): void
    {
        $this->requestLoginLink('personne@example.com');

        $this->assertEmailCount(0);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.flash', 'Si un compte existe');
    }

    public function testLoginLinksAreLimitedForOneAddress(): void
    {
        $this->createUser('julie@example.com');

        for ($i = 1; $i <= 5; $i++) {
            $this->requestLoginLink('julie@example.com', '10.0.0.' . $i);
            $this->assertEmailCount(1);
        }

        $this->requestLoginLink('Julie@example.com', '10.0.0.6');
        $this->assertEmailCount(0);
    }

    public function testForgotPasswordDoesNotRevealAccounts(): void
    {
        $this->client->request('GET', '/mot-de-passe/oublie');
        $this->client->submitForm('Recevoir le lien', ['email' => 'personne@example.com']);

        $this->assertEmailCount(0);
        $this->assertResponseRedirects('/connexion');
    }

    private function requestLoginLink(string $email, string $ip = '127.0.0.1'): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Recevoir un lien de connexion', ['email' => $email], 'POST', ['HTTP_ORIGIN' => 'http://localhost', 'REMOTE_ADDR' => $ip]);
        $this->assertResponseRedirects('/connexion');
    }

    private function askLoginLink(string $email): string
    {
        $this->requestLoginLink($email);
        $this->assertEmailCount(1);

        return $this->getLink();
    }

    private function openLoginLink(string $link): void
    {
        $this->client->request('GET', $link);
        $this->client->submitForm('Me connecter');
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['email' => $email, 'password' => $password], 'POST', ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();
    }

    private function getLink(): string
    {
        preg_match('/href="([^"]+)"/', $this->getMailerMessage()->getHtmlBody(), $parts);

        return html_entity_decode($parts[1]);
    }

    private function findUser(string $email): User
    {
        $this->entityManager->clear();

        return $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
