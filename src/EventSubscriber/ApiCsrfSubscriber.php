<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ApiCsrfSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly CsrfTokenManagerInterface $tokens) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', -20]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/') || in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true) || $this->security->getUser() === null) {
            return;
        }
        if ($this->tokens->isTokenValid(new CsrfToken('api', (string) $request->headers->get('X-CSRF-Token', '')))) {
            return;
        }

        $event->setResponse(new JsonResponse(['error' => 'Jeton CSRF manquant ou invalide.'], 419));
    }
}
