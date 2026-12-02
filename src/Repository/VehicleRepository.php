<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class VehicleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vehicle::class);
    }

    /** @return list<Vehicle> */
    public function findForOwner(string $ownerId): array
    {
        return $this->createQueryBuilder('vehicle')
            ->andWhere('IDENTITY(vehicle.owner) = :owner')
            ->setParameter('owner', $ownerId)
            ->orderBy('vehicle.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
