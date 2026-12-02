<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/health/live', methods: ['GET'])]
    public function live(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    #[Route('/health/ready', methods: ['GET'])]
    public function ready(Connection $connection, LoggerInterface $logger): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable $exception) {
            $logger->warning('Database readiness check failed', ['exception_class' => $exception::class, 'error_code' => $exception->getCode()]);
            return new JsonResponse(['status' => 'not_ready'], 503);
        }

        return new JsonResponse(['status' => 'ready']);
    }
}
