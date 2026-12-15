<?php

namespace App\Controller;

use App\Service\CarPlanner;
use App\Service\PlaceFinder;
use App\Service\TripCookie;
use App\Service\TripPlanner;
use App\Trip\Place;
use App\Trip\TripSearch;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class TripController extends AbstractController
{
    #[Route('/trajet', name: 'trip_index', methods: ['GET'])]
    public function index(
        Request $request,
        TripCookie $tripCookie,
        TripPlanner $tripPlanner,
        CarPlanner $carPlanner,
        RateLimiterFactoryInterface $tripSearchLimiter,
    ): Response {
        $search = $tripCookie->read($request);
        if (!$search) {
            return $this->renderPage();
        }

        if (!$tripSearchLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            return $this->renderPage($search, ['error' => 'Trop de recherches à la suite. Réessayez dans quelques minutes.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $result = $tripPlanner->getTrips($search);

        return $this->renderPage($search, [
            'trips' => $result['trips'],
            'down' => $result['down'],
            'car' => $carPlanner->getTrip($search),
        ]);
    }

    // La recherche arrive en POST et repart dans un cookie : les adresses ne passent jamais dans l'URL.
    #[Route('/trajet', name: 'trip_search', methods: ['POST'])]
    public function search(Request $request, TripCookie $tripCookie, PlaceFinder $placeFinder, RateLimiterFactoryInterface $placeSearchLimiter): Response
    {
        $data = $request->getPayload();
        $limiter = $placeSearchLimiter->create($request->getClientIp());
        $places = [];

        foreach (['from', 'to'] as $field) {
            $name = $data->getString($field);
            $places[$field] = Place::fromRef($name, $data->getString($field . 'Ref'));

            // Texte tapé sans rien choisir dans la liste : on prend la première proposition.
            if (!$places[$field] && $limiter->consume()->isAccepted()) {
                $places[$field] = $placeFinder->search($name)[0] ?? null;
            }
        }

        if (!$places['from'] || !$places['to']) {
            return $this->renderPage(null, [
                'error' => ($places['from'] ? 'Arrivée' : 'Départ') . ' introuvable autour de Genève. Essayez une adresse ou un arrêt.',
                'typed' => ['from' => $data->getString('from'), 'to' => $data->getString('to')],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $search = TripSearch::create($places['from'], $places['to'], $data->getString('mode'), $data->getString('time'));
        $response = $this->redirectToRoute('trip_index', ['_fragment' => 'trajets'], Response::HTTP_SEE_OTHER);
        $response->headers->setCookie($tripCookie->create($search, $request->isSecure()));

        return $response;
    }

    #[Route('/trajet/effacer', name: 'trip_clear', methods: ['POST'])]
    public function clear(): Response
    {
        $response = $this->redirectToRoute('trip_index', [], Response::HTTP_SEE_OTHER);
        $response->headers->clearCookie(TripCookie::NAME);

        return $response;
    }

    // Les propositions pendant la frappe. En POST, pour la même raison.
    #[Route('/lieux', name: 'place_search', methods: ['POST'])]
    public function places(Request $request, PlaceFinder $placeFinder, RateLimiterFactoryInterface $placeSearchLimiter): JsonResponse
    {
        if (!$placeSearchLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            return $this->json([], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $this->json(array_map(
            fn (Place $place) => ['name' => $place->name, 'ref' => $place->getRef(), 'kind' => $place->kind],
            $placeFinder->search($request->getPayload()->getString('texte')),
        ));
    }

    private function renderPage(?TripSearch $search = null, array $data = [], int $status = Response::HTTP_OK): Response
    {
        $response = $this->render('trip/index.html.twig', $data + [
            'search' => $search,
            'modes' => TripSearch::MODES,
            'trips' => [],
            'down' => false,
            'car' => null,
            'error' => null,
            'typed' => ['from' => $search?->from->name, 'to' => $search?->to->name],
        ], new Response(status: $status));
        // La page contient des adresses : aucun cache ne doit la garder.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
