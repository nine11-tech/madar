#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Reproducible final-seat race demonstration.
 *
 * Local usage (the Compose database must be running and madar_test migrated):
 *   php scripts/concurrency-final-seat.php
 *
 * Docker usage from the repository root:
 *   docker run --rm --network madar_default \
 *     -e APP_ENV=test -e APP_DEBUG=0 -e APP_SECRET=test-secret \
 *     -e DATABASE_URL='mysql://madar:madar@database:3306/madar_test?serverVersion=8.4&charset=utf8mb4' \
 *     -v "$PWD":/app -w /app madar-app \
 *     php scripts/concurrency-final-seat.php
 *
 * The script deletes and recreates only its namespaced fixture rows in the
 * database selected by DATABASE_URL. It refuses the demo database `madar`.
 * It starts two independent PHP processes, each with its own MySQL connection,
 * racing to reserve the same one-seat portion. Expected result: one winner,
 * one rejected attempt, and no segment over capacity.
 */

use App\Application\Booking\BookingException;
use App\Application\Booking\BookingService;
use App\Application\Booking\CancellationPolicy;
use Doctrine\DBAL\Connection;

require dirname(__DIR__).'/vendor/autoload.php';

$options = getopt('', ['help', 'worker:', 'barrier:', 'result:']);
if (isset($options['help'])) {
    fwrite(STDOUT, "Usage: php scripts/concurrency-final-seat.php\n\n");
    fwrite(STDOUT, "Requires DATABASE_URL for an isolated MySQL database (madar_test or a name beginning disposable_).\n");
    fwrite(STDOUT, "The database must already have the current Doctrine migrations applied.\n");
    fwrite(STDOUT, "Docker example is documented in this file's header and in docs/DEMO.md.\n");
    exit(0);
}

$databaseUrl = getenv('DATABASE_URL') ?: '';
$databaseName = parse_url($databaseUrl, PHP_URL_PATH);
$databaseName = is_string($databaseName) ? ltrim($databaseName, '/') : '';
if ($databaseUrl === '' || ($databaseName !== 'madar_test' && !str_starts_with($databaseName, 'disposable_'))) {
    fail('Refusing to run: DATABASE_URL must target madar_test or disposable_*; demo database madar is never allowed.');
}

if (isset($options['worker'], $options['barrier'], $options['result'])) {
    worker((string) $options['barrier'], (string) $options['result']);
    exit(0);
}

$connection = connection();
prepareFixture($connection);

$temporaryDirectory = sys_get_temp_dir().'/madar-concurrency-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryDirectory, 0700, true)) {
    fail('Could not create temporary coordination directory.');
}
$barrier = $temporaryDirectory.'/go';
$children = [];

try {
    for ($worker = 1; $worker <= 2; ++$worker) {
        $result = $temporaryDirectory.'/worker-'.$worker.'.json';
        $command = [PHP_BINARY, __FILE__, '--worker='.$worker, '--barrier='.$barrier, '--result='.$result];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            fail('Could not start worker process.');
        }
        $children[] = [$process, $pipes, $result];
    }
    touch($barrier);

    $results = [];
    foreach ($children as [$process, $pipes, $result]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if (!is_file($result)) {
            fail("Worker exited without a result (exit $exitCode): $stdout $stderr");
        }
        $payload = json_decode((string) file_get_contents($result), true, 512, JSON_THROW_ON_ERROR);
        $results[] = $payload + ['exit_code' => $exitCode, 'stderr' => $stderr];
    }

    $confirmed = (int) $connection->fetchOne("SELECT COUNT(*) FROM bookings WHERE trip_id = 'concurrency-trip' AND status = 'confirmed'");
    $allocations = $connection->fetchAllAssociative("SELECT ts.id, ts.capacity, COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN bs.quantity ELSE 0 END), 0) AS reserved FROM trip_segments ts LEFT JOIN booking_segments bs ON bs.segment_id = ts.id LEFT JOIN bookings b ON b.id = bs.booking_id WHERE ts.id LIKE 'concurrency-segment-%' GROUP BY ts.id, ts.capacity ORDER BY ts.sequence_no");
    $validInvariant = count($allocations) === 3 && array_reduce($allocations, static fn (bool $valid, array $row): bool => $valid && (int) $row['reserved'] <= (int) $row['capacity'], true);
    $wins = count(array_filter($results, static fn (array $result): bool => ($result['outcome'] ?? '') === 'won'));

    if ($wins !== 1 || $confirmed !== 1 || !$validInvariant) {
        fail('Concurrency assertion failed: '.json_encode(compact('results', 'confirmed', 'allocations'), JSON_THROW_ON_ERROR));
    }
    fwrite(STDOUT, "PASS: exactly one of two independent MySQL workers won; final segment allocation is within capacity.\n");
    foreach ($results as $result) {
        fwrite(STDOUT, sprintf("  worker %s: %s%s\n", $result['worker'], $result['outcome'], isset($result['booking_id']) ? ' ('.$result['booking_id'].')' : ''));
    }
} finally {
    foreach ($children as [$process, $pipes]) {
        if (is_resource($process)) {
            proc_terminate($process);
        }
    }
    foreach (glob($temporaryDirectory.'/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($temporaryDirectory);
}

function worker(string $barrier, string $result): void
{
    while (!is_file($barrier)) {
        usleep(1000);
    }
    $db = connection();
    try {
        $receipt = (new BookingService($db, new CancellationPolicy()))->book('concurrency-passenger-'.basename($result, '.json'), 'concurrency-trip', 0, 3, 1, 'concurrency-key-'.basename($result, '.json'));
        file_put_contents($result, json_encode(['worker' => basename($result), 'outcome' => 'won', 'booking_id' => $receipt->bookingId], JSON_THROW_ON_ERROR));
    } catch (BookingException $exception) {
        file_put_contents($result, json_encode(['worker' => basename($result), 'outcome' => 'lost', 'reason' => $exception->getMessage()], JSON_THROW_ON_ERROR));
    } catch (Throwable $exception) {
        file_put_contents($result, json_encode(['worker' => basename($result), 'outcome' => 'error', 'reason' => $exception->getMessage()], JSON_THROW_ON_ERROR));
        exit(1);
    }
}

function connection(): Connection
{
    $kernel = new App\Kernel(getenv('APP_ENV') ?: 'test', false);
    $kernel->boot();
    return $kernel->getContainer()->get('doctrine.dbal.default_connection');
}

function prepareFixture(Connection $db): void
{
    $db->executeStatement("DELETE bs FROM booking_segments bs JOIN trip_segments ts ON ts.id = bs.segment_id WHERE ts.id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE sp FROM simulated_payments sp JOIN bookings b ON b.id = sp.booking_id WHERE b.trip_id = 'concurrency-trip'");
    $db->executeStatement("DELETE FROM idempotency_records WHERE user_id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE FROM bookings WHERE trip_id = 'concurrency-trip'");
    $db->executeStatement("DELETE FROM trip_segments WHERE id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE FROM trip_stops WHERE id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE FROM trips WHERE id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE FROM cities WHERE id LIKE 'concurrency-%'");
    $db->executeStatement("DELETE FROM users WHERE id LIKE 'concurrency-%'");
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    $future = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    foreach (['concurrency-driver', 'concurrency-passenger-worker-1', 'concurrency-passenger-worker-2'] as $id) {
        $db->insert('users', ['id' => $id, 'email' => $id.'@test.local', 'display_name' => $id, 'password_hash' => 'test', 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
    }
    $db->insert('trips', ['id' => 'concurrency-trip', 'driver_id' => 'concurrency-driver', 'status' => 'scheduled', 'departure_at' => $future, 'created_at' => $now]);
    foreach ([['a', 'Agadir', 0], ['b', 'Essaouira', 1], ['c', 'Marrakech', 2], ['d', 'Casablanca', 3]] as [$suffix, $name, $position]) {
        $cityId = 'concurrency-city-'.$suffix;
        $db->insert('cities', ['id' => $cityId, 'name' => $name, 'slug' => 'concurrency-'.$suffix, 'latitude' => 30, 'longitude' => -9]);
        $db->insert('trip_stops', ['id' => 'concurrency-stop-'.$suffix, 'trip_id' => 'concurrency-trip', 'city_id' => $cityId, 'position' => $position, 'arrival_at' => $future, 'departure_at' => $future]);
    }
    foreach ([['a', 'concurrency-stop-a', 'concurrency-stop-b', 0], ['b', 'concurrency-stop-b', 'concurrency-stop-c', 1], ['c', 'concurrency-stop-c', 'concurrency-stop-d', 2]] as [$suffix, $origin, $destination, $sequence]) {
        $db->insert('trip_segments', ['id' => 'concurrency-segment-'.$suffix, 'trip_id' => 'concurrency-trip', 'origin_stop_id' => $origin, 'destination_stop_id' => $destination, 'sequence_no' => $sequence, 'capacity' => 1, 'price_minor_units' => 100]);
    }
}

function fail(string $message): never
{
    fwrite(STDERR, "FAIL: $message\n");
    exit(1);
}
