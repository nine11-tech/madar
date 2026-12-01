<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CsrfController
{
    public function __construct(private readonly CsrfTokenManagerInterface $tokens) {}

    #[Route('/api/csrf-token', name: 'api_csrf_token', methods: ['GET'])]
    public function token(): JsonResponse
    {
        $response = new JsonResponse(['data' => ['token' => $this->tokens->getToken('api')->getValue()]]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
