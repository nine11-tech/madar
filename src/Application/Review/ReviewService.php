<?php

declare(strict_types=1);

namespace App\Application\Review;

use App\Shared\IdGenerator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class ReviewService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array{id: string, trip_id: string, rating: int} */
    public function create(string $authorId, string $tripId, string $recipientId, int $rating, string $comment): array
    {
        $comment = trim($comment);
        if ($rating < 1 || $rating > 5 || mb_strlen($comment) > 1000) {
            throw ReviewException::invalid('Avis invalide.');
        }

        return $this->connection->transactional(function () use ($authorId, $tripId, $recipientId, $rating, $comment): array {
            if ($authorId === $recipientId) {
                throw ReviewException::invalid('Une personne ne peut pas s’évaluer elle-même.');
            }
            $trip = $this->connection->fetchAssociative('SELECT driver_id, status FROM trips WHERE id = ? FOR UPDATE', [$tripId]);
            if ($trip === false || $trip['status'] !== 'completed') {
                throw ReviewException::invalid('Les avis sont disponibles après la fin du trajet.');
            }
            $isDriverReviewingPassenger = $trip['driver_id'] === $authorId;
            $eligible = $isDriverReviewingPassenger
                ? $this->connection->fetchOne("SELECT 1 FROM bookings WHERE trip_id = ? AND passenger_id = ? AND status IN ('confirmed', 'completed') LIMIT 1", [$tripId, $recipientId])
                : $this->connection->fetchOne("SELECT 1 FROM bookings WHERE trip_id = ? AND passenger_id = ? AND status IN ('confirmed', 'completed') LIMIT 1", [$tripId, $authorId]);
            if (!$eligible || (!$isDriverReviewingPassenger && $recipientId !== $trip['driver_id'])) {
                throw ReviewException::invalid('Cette relation ne peut pas déposer cet avis.');
            }
            try {
                $id = IdGenerator::uuid();
                $this->connection->insert('reviews', [
                    'id' => $id,
                    'trip_id' => $tripId,
                    'author_id' => $authorId,
                    'recipient_id' => $recipientId,
                    'rating' => $rating,
                    'comment' => $comment,
                    'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ReviewException::invalid('Un avis existe déjà pour cette relation.');
            }

            return ['id' => $id, 'trip_id' => $tripId, 'rating' => $rating];
        });
    }
}
