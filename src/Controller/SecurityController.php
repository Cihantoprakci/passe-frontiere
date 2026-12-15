<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\AccountMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('account');
        }

        return $this->render('security/login.html.twig', [
            'last_email' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/connexion/lien', name: 'app_login_link', methods: ['POST'])]
    public function sendLoginLink(
        Request $request,
        UserRepository $userRepository,
        AccountMailer $accountMailer,
        RateLimiterFactoryInterface $accountEmailLimiter,
    ): Response {
        if (!$this->isCsrfTokenValid('login-link', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $email = trim($request->getPayload()->getString('email'));
        // Limité par visiteur, et par adresse pour que personne ne puisse remplir la boîte de quelqu'un.
        $isAccepted = $accountEmailLimiter->create($request->getClientIp())->consume()->isAccepted()
            && $accountEmailLimiter->create('lien-' . hash('sha256', mb_strtolower($email)))->consume()->isAccepted();
        if (!$isAccepted) {
            $this->addFlash('error', 'Trop de demandes. Réessayez dans une heure.');

            return $this->redirectToRoute('app_login');
        }

        $user = $userRepository->findOneBy(['email' => $email]);
        if ($user) {
            $accountMailer->sendLoginLink($user);
        }

        // Même message sans compte, pour ne pas révéler qui est inscrit.
        $this->addFlash('success', 'Si un compte existe avec cette adresse, un lien de connexion vient de partir. Il dure 15 minutes.');

        return $this->redirectToRoute('app_login');
    }

    // Le lien reçu affiche un bouton ; c'est le bouton (POST) qui connecte, traité par le pare-feu.
    #[Route('/connexion/verifier', name: 'app_login_check', methods: ['GET', 'POST'])]
    public function checkLoginLink(Request $request): Response
    {
        $link = [];
        foreach (['user', 'expires', 'hash'] as $key) {
            $link[$key] = $request->query->getString($key);
        }

        if (in_array('', $link, true)) {
            return $this->redirectToRoute('app_login');
        }

        $response = $this->render('security/login_check.html.twig', $link);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[Route('/deconnexion', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('Cette route est gérée par le pare-feu.');
    }
}
