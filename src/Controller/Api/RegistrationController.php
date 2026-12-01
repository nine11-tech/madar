<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Security\AuthenticatedUser;
use App\Shared\IdGenerator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AuditEventLogger $audit,
    ) {}

    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $displayName = trim((string) ($payload['display_name'] ?? ''));
        $password = (string) ($payload['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            return new JsonResponse(['error' => 'Adresse email invalide.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($displayName === '' || mb_strlen($displayName) > 120) {
            return new JsonResponse(['error' => 'Nom affiché invalide.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
            return new JsonResponse(['error' => 'Le mot de passe doit contenir entre 12 et 128 caractères.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = new AuthenticatedUser(IdGenerator::uuid(), $email, '', ['ROLE_USER']);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        try {
            $this->connection->insert('users', [
                'id' => $user->getId(),
                'email' => $email,
                'display_name' => $displayName,
                'password_hash' => $this->passwordHasher->hashPassword($user, $password),
                'roles' => '["ROLE_USER"]',
                'created_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse(['error' => 'Cette adresse email est déjà utilisée.'], JsonResponse::HTTP_CONFLICT);
        }
        $this->audit->record($user->getId(), 'user.registered', 'user', $user->getId());

        return new JsonResponse(['id' => $user->getId(), 'email' => $email, 'display_name' => $displayName], JsonResponse::HTTP_CREATED);
    }
}
