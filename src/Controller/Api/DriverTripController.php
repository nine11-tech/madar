<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Application\Trip\DriverTripException;
use App\Application\Trip\DriverAnalyticsService;
use App\Application\Trip\DriverTripService;
use App\Application\Trip\VehicleService;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class DriverTripController extends AbstractController
{
    public function __construct(private readonly DriverTripService $trips, private readonly DriverAnalyticsService $analytics, private readonly AuditEventLogger $audit, private readonly VehicleService $vehicles) {}

    #[Route('/api/vehicles', name: 'api_vehicle_create', methods: ['POST'])]
    public function vehicle(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            if (!is_string($payload['make'] ?? null) || !is_string($payload['model'] ?? null) || !is_string($payload['color'] ?? null) || !is_int($payload['seat_count'] ?? null)) {
                throw DriverTripException::invalid('Informations véhicule invalides.');
            }
            $vehicle = $this->vehicles->create($this->user()->getId(), $payload['make'], $payload['model'], $payload['color'], $payload['seat_count']);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }
        $this->audit->record($this->user()->getId(), 'vehicle.created', 'vehicle', $vehicle['id']);

        return new JsonResponse(['data' => $vehicle], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/driver/trips', name: 'api_driver_trip_create', methods: ['POST'])]
    public function trip(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            if (!isset($payload['stops'], $payload['segment_prices'])
                || !is_array($payload['stops'])
                || !array_is_list($payload['stops'])
                || !is_array($payload['segment_prices'])
                || !array_is_list($payload['segment_prices'])
                || !is_string($payload['vehicle_id'] ?? null)
                || !preg_match('/^[A-Za-z0-9-]{1,36}$/', (string) ($payload['vehicle_id'] ?? ''))
                || !is_string($payload['departure_at'] ?? null)
            ) {
                throw DriverTripException::invalid('Format de publication invalide.');
            }
            foreach ($payload['stops'] as $stop) {
                if (!is_array($stop)
                    || !is_string($stop['city_slug'] ?? null)
                    || !is_string($stop['arrival_at'] ?? null)
                    || !is_string($stop['departure_at'] ?? null)
                    || !is_string($stop['meeting_point_id'] ?? '')
                    || ($stop['geocoded_location'] ?? null) !== null && !is_array($stop['geocoded_location'] ?? null)
                ) {
                    throw DriverTripException::invalid('Format d’étape invalide.');
                }
            }
            foreach ($payload['segment_prices'] as $price) {
                if (!is_int($price)) {
                    throw DriverTripException::invalid('Les prix de segment doivent être exprimés en centimes entiers.');
                }
            }
            $result = $this->trips->publish($this->user()->getId(), (string) ($payload['vehicle_id'] ?? ''), (string) ($payload['departure_at'] ?? ''), $payload['stops'] ?? [], $payload['segment_prices'] ?? []);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }
        $this->audit->record($this->user()->getId(), 'trip.published', 'trip', $result['id'], ['segment_count' => $result['segment_count']]);

        return new JsonResponse(['data' => $result], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/driver/trips/{id}', name: 'api_driver_trip_cancel', methods: ['DELETE'])]
    public function cancel(string $id): JsonResponse
    {
        try {
            $result = $this->trips->cancel($this->user()->getId(), $id);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_FORBIDDEN);
        }
        $this->audit->record($this->user()->getId(), 'trip.cancelled', 'trip', $result['trip_id'], ['cancelled_bookings' => $result['cancelled_bookings']]);

        return new JsonResponse(['data' => $result]);
    }

    #[Route('/api/driver/trips/{id}/complete', name: 'api_driver_trip_complete', methods: ['POST'])]
    public function complete(string $id): JsonResponse
    {
        try {
            $result = $this->trips->complete($this->user()->getId(), $id);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->audit->record($this->user()->getId(), 'trip.completed', 'trip', $result['trip_id'], ['completed_bookings' => $result['completed_bookings']]);

        return new JsonResponse(['data' => $result]);
    }

    #[Route('/api/driver/trips/{id}/manifest', name: 'api_driver_trip_manifest', methods: ['GET'])]
    public function manifest(string $id): JsonResponse
    {
        try {
            $result = $this->trips->manifest($this->user()->getId(), $id);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_FORBIDDEN);
        }

        return new JsonResponse(['data' => $result]);
    }

    #[Route('/api/driver/analytics', name: 'api_driver_analytics', methods: ['GET'])]
    public function analytics(): JsonResponse
    {
        return new JsonResponse(['data' => $this->analytics->forDriver($this->user()->getId())]);
    }

    private function user(): AuthenticatedUser
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
