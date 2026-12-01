<?php

declare(strict_types=1);

namespace App\Application\Review;

use RuntimeException;

final class ReviewException extends RuntimeException
{
    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
