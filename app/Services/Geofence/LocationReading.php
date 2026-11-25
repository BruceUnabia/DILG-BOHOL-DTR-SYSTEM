<?php

namespace App\Services\Geofence;

use App\Enums\LocationSource;

/**
 * A location reported by the employee's browser at the moment of a time-in or time-out.
 */
final readonly class LocationReading
{
    public function __construct(
        public ?float $latitude,
        public ?float $longitude,
        public ?float $accuracyMeters,
        public LocationSource $source,
        public ?string $error = null,
    ) {}

    /**
     * A reading for when the browser could not provide coordinates.
     */
    public static function unavailable(?string $error): self
    {
        return new self(null, null, null, LocationSource::None, $error);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
