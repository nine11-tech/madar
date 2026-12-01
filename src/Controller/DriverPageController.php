<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DriverPageController extends AbstractController
{
    #[Route('/driver/publish', name: 'driver_publish', methods: ['GET'])]
    public function __invoke(): Response
    {
        if (!$this->getUser() instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('driver/publish.html.twig');
    }
}
