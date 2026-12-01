<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Trip\TripSearchService;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController extends AbstractController
{
    public function __construct(private readonly TripSearchService $search, private readonly Connection $connection) {}

    #[Route('/search', name: 'search', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $origin = (string) $request->query->get('origin', '');
        $destination = (string) $request->query->get('destination', '');
        $date = $request->query->get('date');
        $passengers = max(1, (int) $request->query->get('passengers', 1));
        $trips = [];
        $error = null;
        if ($origin !== '' || $destination !== '') {
            try {
                $trips = $this->search->search($origin, $destination, is_string($date) && $date !== '' ? $date : null, $passengers);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('search/index.html.twig', [
            'origin' => $origin,
            'destination' => $destination,
            'date' => is_string($date) ? $date : '',
            'passengers' => $passengers,
            'trips' => $trips,
            'error' => $error,
            'cities' => $this->connection->fetchAllAssociative('SELECT name, slug FROM cities ORDER BY name'),
        ]);
    }
}
