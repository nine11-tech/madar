<?php

declare(strict_types=1);

namespace App\Application\Booking;

use RuntimeException;

final class BookingException extends RuntimeException
{
    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
