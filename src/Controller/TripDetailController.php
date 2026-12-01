<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Trip\TripDetailService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class TripDetailController extends AbstractController
{
    public function __construct(private readonly TripDetailService $details) {}

    #[Route('/trips/{id}', name: 'trip_detail', methods: ['GET'])]
    public function __invoke(string $id): Response
    {
        $detail = $this->details->find($id);
        if ($detail === null) {
            throw new NotFoundHttpException('Trajet introuvable.');
        }

        return $this->render('trip/detail.html.twig', ['detail' => $detail]);
    }
}
