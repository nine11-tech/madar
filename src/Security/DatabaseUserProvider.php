<?php

declare(strict_types=1);

namespace App\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class DatabaseUserProvider implements UserProviderInterface
{
    public function __construct(private readonly Connection $connection) {}

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = $this->connection->fetchAssociative(
            'SELECT id, email, password_hash, roles FROM users WHERE email = ?',
            [$identifier],
        );
        if ($user === false) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);
            throw $exception;
        }

        return new AuthenticatedUser(
            (string) $user['id'],
            (string) $user['email'],
            (string) $user['password_hash'],
            json_decode((string) $user['roles'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$this->supportsClass($user::class)) {
            throw new UnsupportedUserException(sprintf('Unsupported user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, AuthenticatedUser::class, true);
    }
}
