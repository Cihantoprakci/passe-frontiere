<?php

namespace App\Controller;

use App\Form\NewPasswordType;
use App\Repository\UserRepository;
use App\Service\AccountMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/mot-de-passe')]
class PasswordController extends AbstractController
{
    #[Route('/oublie', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function forgot(
        Request $request,
        UserRepository $userRepository,
        AccountMailer $accountMailer,
        RateLimiterFactoryInterface $accountEmailLimiter,
    ): Response {
        if (!$request->isMethod('POST')) {
            return $this->render('security/forgot_password.html.twig');
        }

        if (!$this->isCsrfTokenValid('forgot-password', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!$accountEmailLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $this->addFlash('error', 'Trop de demandes. Réessayez dans une heure.');

            return $this->redirectToRoute('app_forgot_password');
        }

        $user = $userRepository->findOneBy(['email' => $request->getPayload()->getString('email')]);
        if ($user) {
            $accountMailer->sendPasswordReset($user);
        }

        $this->addFlash('success', 'Si un compte existe avec cette adresse, un e-mail vient de partir. Le lien dure une heure.');

        return $this->redirectToRoute('app_login');
    }

    #[Route('/nouveau/{id}/{key}', name: 'app_reset_password', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function reset(
        int $id,
        string $key,
        Request $request,
        UserRepository $userRepository,
        AccountMailer $accountMailer,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $userRepository->find($id);

        if (!$user
            || !$accountMailer->isValidLink($request->getRequestUri())
            || !hash_equals($accountMailer->getPasswordKey($user), $key)
        ) {
            $this->addFlash('error', 'Ce lien n\'est plus valable. Refaites une demande.');

            return $this->redirectToRoute('app_forgot_password');
        }

        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($passwordHasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $user->setVerified(true);
            $entityManager->flush();

            $this->addFlash('success', 'Votre mot de passe est changé. Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/new_password.html.twig', [
            'form' => $form,
        ]);
    }
}
