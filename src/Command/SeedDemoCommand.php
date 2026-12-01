<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Booking\BookingService;
use App\Security\AuthenticatedUser;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:demo:seed', description: 'Seed deterministic MADAR demonstration data (demo environment only).')]
final class SeedDemoCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly BookingService $bookingService,
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->environment !== 'demo') {
            $io->error('Le seed de démonstration est refusé hors de APP_ENV=demo.');

            return Command::FAILURE;
        }

        $ids = [
            'driver' => '00000000-0000-4000-8000-000000000001',
            'passenger' => '00000000-0000-4000-8000-000000000002',
            'vehicle' => '00000000-0000-4000-8000-000000000003',
            'trip' => '00000000-0000-4000-8000-000000000004',
            'admin' => '00000000-0000-4000-8000-000000000005',
        ];
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $departure = $now->modify('+2 days')->setTime(8, 0);
        $times = [$departure, $departure->modify('+2 hours'), $departure->modify('+4 hours'), $departure->modify('+6 hours')];
        $cities = [
            ['00000000-0000-4000-8000-000000000011', 'Agadir', 'agadir', 30.4200, -9.5900],
            ['00000000-0000-4000-8000-000000000012', 'Essaouira', 'essaouira', 31.5131, -9.7697],
            ['00000000-0000-4000-8000-000000000013', 'Marrakech', 'marrakech', 31.6295, -7.9811],
            ['00000000-0000-4000-8000-000000000014', 'Casablanca', 'casablanca', 33.5731, -7.5898],
        ];

        $this->connection->transactional(function () use ($ids, $cities, $now, $departure, $times): void {
            $this->ensureUser($ids['driver'], 'demo-driver@madar.local', 'Conducteur démonstration', 'MadarDemo2026!');
            $this->ensureUser($ids['passenger'], 'demo-passenger@madar.local', 'Passager démonstration', 'MadarDemo2026!');
            $this->ensureUser($ids['admin'], 'demo-admin@madar.local', 'Administration démonstration', 'MadarAdminDemo2026!', ['ROLE_ADMIN']);
            foreach ($cities as [$id, $name, $slug, $latitude, $longitude]) {
                $this->connection->executeStatement('INSERT INTO cities (id, name, slug, latitude, longitude) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), latitude = VALUES(latitude), longitude = VALUES(longitude)', [$id, $name, $slug, $latitude, $longitude]);
            }
            foreach ($cities as $index => [, $name, $slug, $latitude, $longitude]) {
                $pointId = sprintf('00000000-0000-4000-8000-0000000000%02d', 41 + $index);
                $actualCityId = (string) $this->connection->fetchOne('SELECT id FROM cities WHERE slug = ?', [$slug]);
                $this->connection->executeStatement('INSERT INTO meeting_points (id, city_id, label, address, latitude, longitude, created_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE address = VALUES(address)', [$pointId, $actualCityId, 'Centre-ville · démonstration', 'Point de rencontre de démonstration, '.$name, $latitude, $longitude, $now->format('Y-m-d H:i:s.u')]);
            }
            $this->connection->executeStatement('INSERT INTO vehicles (id, owner_id, make, model, color, seat_count, created_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE owner_id = VALUES(owner_id)', [$ids['vehicle'], $ids['driver'], 'Dacia', 'Jogger', 'Vert forêt', 3, $now->format('Y-m-d H:i:s.u')]);
            $this->connection->executeStatement('INSERT INTO trips (id, driver_id, vehicle_id, status, departure_at, created_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE departure_at = VALUES(departure_at), status = VALUES(status)', [$ids['trip'], $ids['driver'], $ids['vehicle'], 'scheduled', $departure->format('Y-m-d H:i:s.u'), $now->format('Y-m-d H:i:s.u')]);
            $cityIds = [];
            foreach ($cities as [, , $slug]) {
                $cityIds[] = (string) $this->connection->fetchOne('SELECT id FROM cities WHERE slug = ?', [$slug]);
            }
            foreach ($cityIds as $position => $cityId) {
                $stopId = sprintf('00000000-0000-4000-8000-0000000000%02d', 21 + $position);
                $this->connection->executeStatement('INSERT INTO trip_stops (id, trip_id, city_id, position, arrival_at, departure_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE arrival_at = VALUES(arrival_at), departure_at = VALUES(departure_at)', [$stopId, $ids['trip'], $cityId, $position, $times[$position]->format('Y-m-d H:i:s.u'), $times[$position]->format('Y-m-d H:i:s.u')]);
            }
            foreach ([3500, 4500, 6500] as $sequence => $price) {
                $origin = sprintf('00000000-0000-4000-8000-0000000000%02d', 21 + $sequence);
                $destination = sprintf('00000000-0000-4000-8000-0000000000%02d', 22 + $sequence);
                $segmentId = sprintf('00000000-0000-4000-8000-0000000000%02d', 31 + $sequence);
                $this->connection->executeStatement('INSERT INTO trip_segments (id, trip_id, origin_stop_id, destination_stop_id, sequence_no, capacity, price_minor_units) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE capacity = VALUES(capacity), price_minor_units = VALUES(price_minor_units)', [$segmentId, $ids['trip'], $origin, $destination, $sequence, 3, $price]);
            }
        });

        $existing = $this->connection->fetchOne('SELECT id FROM bookings WHERE trip_id = ? AND passenger_id = ? LIMIT 1', [$ids['trip'], $ids['passenger']]);
        if ($existing === false) {
            $receipt = $this->bookingService->book($ids['passenger'], $ids['trip'], 1, 3, 1, 'demo-seed-booking-2026');
            $io->writeln(sprintf('Réservation démonstration créée : %s (%d DH).', $receipt->bookingId, intdiv($receipt->totalMinorUnits, 100)));
        }
        $io->success('Données de démonstration MADAR prêtes. Les comptes sont explicitement limités à APP_ENV=demo.');

        return Command::SUCCESS;
    }

    /** @param list<string> $roles */
    private function ensureUser(string $id, string $email, string $displayName, string $password, array $roles = ['ROLE_USER']): void
    {
        $existing = $this->connection->fetchOne('SELECT id FROM users WHERE id = ?', [$id]);
        if ($existing !== false) {
            $this->connection->update('users', ['roles' => json_encode(array_values(array_unique([...$roles, 'ROLE_USER'])), JSON_THROW_ON_ERROR)], ['id' => $id]);

            return;
        }
        $effectiveRoles = array_values(array_unique([...$roles, 'ROLE_USER']));
        $user = new AuthenticatedUser($id, $email, '', $effectiveRoles);
        $this->connection->insert('users', [
            'id' => $id,
            'email' => $email,
            'display_name' => $displayName,
            'password_hash' => $this->passwordHasher->hashPassword($user, $password),
            'roles' => json_encode($effectiveRoles, JSON_THROW_ON_ERROR),
            'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ]);
    }
}
