<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Profile\PublicDriverProfileService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicDriverProfileController extends AbstractController
{
    public function __construct(private readonly PublicDriverProfileService $profiles) {}

    #[Route('/drivers/{id}', name: 'public_driver_profile', methods: ['GET'])]
    public function __invoke(string $id): Response
    {
        $profile = $this->profiles->find($id);
        if ($profile === null) {
            throw new NotFoundHttpException('Profil conducteur introuvable.');
        }

        return $this->render('driver/profile.html.twig', ['profile' => $profile]);
    }
}
