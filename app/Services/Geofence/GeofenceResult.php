<?php

namespace App\Services\Geofence;

use App\Enums\GeofenceStatus;

final readonly class GeofenceResult
{
    public function __construct(
        public GeofenceStatus $status,
        public ?float $distanceMeters,
        public int $radiusMeters,
    ) {}
}
