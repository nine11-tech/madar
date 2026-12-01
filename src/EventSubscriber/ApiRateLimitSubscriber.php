<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class ApiRateLimitSubscriber implements EventSubscriberInterface
{
    public function __construct(#[Target('limiter.api_mutations')] private readonly RateLimiterFactory $limiter) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', -10]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/') || in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $key = substr(hash('sha256', (string) ($request->getClientIp() ?? 'unknown')), 0, 32);
        $limit = $this->limiter->create($key)->consume(1);
        if ($limit->isAccepted()) {
            return;
        }

        $response = new JsonResponse(['error' => 'Trop de demandes. Réessayez plus tard.'], JsonResponse::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        $event->setResponse($response);
    }
}
