<?php

declare(strict_types=1);

namespace App\Application\Geo;

use RuntimeException;

final class RouteException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Le service de cartographie est momentanément indisponible.');
    }

    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
