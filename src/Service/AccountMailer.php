<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;

class AccountMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private UrlHelper $urlHelper,
        private UriSigner $uriSigner,
        private LoginLinkHandlerInterface $loginLinkHandler,
        private LoggerInterface $logger,
        private string $mailerFrom,
    ) {
    }

    public function sendConfirmation(User $user): bool
    {
        $link = $this->createLink('app_confirm', ['id' => $user->getId()], '+1 day');

        return $this->send($user, 'Confirmez votre adresse e-mail', 'emails/confirmation.html.twig', $link);
    }

    public function sendLoginLink(User $user): bool
    {
        $link = $this->loginLinkHandler->createLoginLink($user)->getUrl();

        return $this->send($user, 'Votre lien de connexion', 'emails/login.html.twig', $link);
    }

    public function sendPasswordReset(User $user): bool
    {
        $link = $this->createLink('app_reset_password', [
            'id' => $user->getId(),
            'key' => $this->getPasswordKey($user),
        ], '+1 hour');

        return $this->send($user, 'Choisissez un nouveau mot de passe', 'emails/password.html.twig', $link);
    }

    public function isValidLink(string $uri): bool
    {
        return $this->uriSigner->check($uri);
    }

    public function getPasswordKey(User $user): string
    {
        return substr(hash('sha256', (string) $user->getPassword()), 0, 16);
    }

    private function createLink(string $route, array $parameters, string $duration): string
    {
        $path = $this->urlGenerator->generate($route, $parameters);

        return $this->urlHelper->getAbsoluteUrl($this->uriSigner->sign($path, new \DateTimeImmutable($duration)));
    }

    private function send(User $user, string $subject, string $template, string $link): bool
    {
        $email = (new TemplatedEmail())
            ->from($this->mailerFrom)
            ->to($user->getEmail())
            ->subject($subject)
            ->htmlTemplate($template)
            ->context(['link' => $link]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('E-mail de compte non envoyé : ' . $e->getMessage());

            return false;
        }

        return true;
    }
}
