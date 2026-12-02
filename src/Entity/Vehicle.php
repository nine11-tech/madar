<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VehicleRepository;
use App\Shared\IdGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[ORM\Table(name: 'vehicles')]
#[ORM\Index(name: 'idx_vehicles_owner', columns: ['owner_id'])]
final class Vehicle
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: false)]
    private User $owner;

    #[ORM\Column(length: 80)]
    private string $make;

    #[ORM\Column(length: 80)]
    private string $model;

    #[ORM\Column(length: 40)]
    private string $color;

    #[ORM\Column(name: 'seat_count', type: 'smallint', options: ['unsigned' => true])]
    private int $seatCount;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable', precision: 6)]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $owner, string $make, string $model, string $color, int $seatCount)
    {
        $this->id = IdGenerator::uuid();
        $this->owner = $owner;
        $this->make = $make;
        $this->model = $model;
        $this->color = $color;
        $this->seatCount = $seatCount;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): string { return $this->id; }
    public function getOwnerId(): string { return $this->owner->getId(); }
    public function getMake(): string { return $this->make; }
    public function getModel(): string { return $this->model; }
    public function getColor(): string { return $this->color; }
    public function getSeatCount(): int { return $this->seatCount; }
}
