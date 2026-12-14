<?php

namespace App\Controller;

use App\Entity\Border;
use App\Entity\Commute;
use App\Entity\User;
use App\Form\CommuteType;
use App\Repository\BorderRepository;
use App\Service\CommuteCookie;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CommuteController extends AbstractController
{
    // Ouvert à tous : avec un compte, le trajet est enregistré dans le compte ; sans compte, dans le navigateur.
    #[Route('/mon-trajet', name: 'commute_edit')]
    public function edit(Request $request, CommuteCookie $commuteCookie, BorderRepository $borderRepository, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();

        if ($user instanceof User) {
            $commute = $user->getCommute();
            if (!$commute) {
                $commute = new Commute();
                $user->setCommute($commute);
            }
        } else {
            $commute = $commuteCookie->read($request);
            if (!$commute) {
                // Les mêmes choix que le tableau de bord affiche par défaut.
                $commute = (new Commute())->setBorder($borderRepository->findOneBy(['slug' => Border::DEFAULT_SLUG]));
            }
        }

        $form = $this->createForm(CommuteType::class, $commute);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $response = $this->redirectToRoute('dashboard');

            if ($user instanceof User) {
                $entityManager->persist($commute);
                $entityManager->flush();
            } else {
                $response->headers->setCookie($commuteCookie->create($commute, $request->isSecure()));
            }

            $this->addFlash('success', 'Votre trajet est enregistré.');

            return $response;
        }

        return $this->render('commute/edit.html.twig', [
            'form' => $form,
            'hasAccount' => $user instanceof User,
        ]);
    }
}
