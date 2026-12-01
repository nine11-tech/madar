<?php

declare(strict_types=1);

namespace App\Application\Trip;

use RuntimeException;

final class DriverTripException extends RuntimeException
{
    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
