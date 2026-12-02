<?php

declare(strict_types=1);

namespace App\Application\Trip;

use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;

final class VehicleService
{
    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    /** @return array{id: string, vehicle_id: string, segment_count: int} */
    public function create(string $ownerId, string $make, string $model, string $color, int $seatCount): array
    {
        $make = trim($make);
        $model = trim($model);
        $color = trim($color);
        if ($make === '' || mb_strlen($make) > 80 || $model === '' || mb_strlen($model) > 80 || $color === '' || mb_strlen($color) > 40) {
            throw DriverTripException::invalid('Informations véhicule invalides.');
        }
        if ($seatCount < 1 || $seatCount > 8) {
            throw DriverTripException::invalid('Le véhicule doit proposer entre 1 et 8 places.');
        }

        $owner = $this->entityManager->getReference(User::class, $ownerId);
        $vehicle = new Vehicle($owner, $make, $model, $color, $seatCount);
        $this->entityManager->persist($vehicle);
        $this->entityManager->flush();

        return ['id' => $vehicle->getId(), 'vehicle_id' => $vehicle->getId(), 'segment_count' => 0];
    }
}
