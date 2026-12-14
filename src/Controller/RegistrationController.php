<?php

namespace App\Controller;

use App\Entity\Commute;
use App\Entity\User;
use App\Form\RegistrationType;
use App\Repository\UserRepository;
use App\Service\AccountMailer;
use App\Service\CommuteCookie;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        Security $security,
        AccountMailer $accountMailer,
        RateLimiterFactoryInterface $accountEmailLimiter,
        CommuteCookie $commuteCookie,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('account');
        }

        $user = new User();
        $form = $this->createForm(RegistrationType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$accountEmailLimiter->create($request->getClientIp())->consume()->isAccepted()) {
                $form->addError(new FormError('Trop de demandes. Réessayez dans une heure.'));

                return $this->render('security/register.html.twig', ['form' => $form]);
            }

            $plainPassword = $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            // Le trajet choisi avant l'inscription, sur cet appareil, passe dans le compte.
            $user->setCommute($commuteCookie->read($request) ?? new Commute());

            $entityManager->persist($user);
            $entityManager->flush();

            if ($accountMailer->sendConfirmation($user)) {
                $this->addFlash('success', 'Votre compte est créé. Ouvrez l\'e-mail reçu pour confirmer votre adresse.');
            } else {
                $this->addFlash('error', 'Votre compte est créé, mais l\'e-mail de confirmation n\'est pas parti. Renvoyez-le depuis cette page.');
            }

            return $security->login($user, 'form_login', 'main');
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/inscription/confirmer/{id}', name: 'app_confirm', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirm(int $id, Request $request, UserRepository $userRepository, AccountMailer $accountMailer, EntityManagerInterface $entityManager): Response
    {
        $user = $userRepository->find($id);

        if (!$user || !$accountMailer->isValidLink($request->getRequestUri())) {
            $this->addFlash('error', 'Ce lien n\'est plus valable. Demandez-en un autre depuis votre compte.');

            return $this->redirectToRoute('account');
        }

        $user->setVerified(true);
        $entityManager->flush();

        $this->addFlash('success', 'Votre adresse e-mail est confirmée.');

        return $this->redirectToRoute('account');
    }
}
