<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DriverPageController extends AbstractController
{
    public function __construct(private readonly Connection $connection) {}

    #[Route('/driver/publish', name: 'driver_publish', methods: ['GET'])]
    public function __invoke(): Response
    {
        if (!$this->getUser() instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('driver/publish.html.twig', [
            'cities' => $this->connection->fetchAllAssociative('SELECT name, slug FROM cities ORDER BY name'),
            'vehicles' => $this->connection->fetchAllAssociative(
                'SELECT id, make, model, color, seat_count FROM vehicles WHERE owner_id = ? ORDER BY created_at DESC',
                [$this->getUser()->getId()]
            ),
        ]);
    }
}
