<?php

namespace App\Controller;

use App\Repository\BorderRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'sitemap', format: 'xml')]
    public function index(BorderRepository $borderRepository): Response
    {
        return $this->render('page/sitemap.xml.twig', ['borders' => $borderRepository->findActive()]);
    }
}
