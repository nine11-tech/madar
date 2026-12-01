<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CityRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\Table(name: 'cities')]
#[ORM\UniqueConstraint(name: 'uniq_cities_slug', columns: ['slug'])]
class City
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'name', type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'slug', type: 'string', length: 140)]
    private string $slug;

    #[ORM\Column(name: 'latitude', type: 'decimal', precision: 9, scale: 6)]
    private string $latitude;

    #[ORM\Column(name: 'longitude', type: 'decimal', precision: 9, scale: 6)]
    private string $longitude;

    public function getId(): string { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getSlug(): string { return $this->slug; }
}
