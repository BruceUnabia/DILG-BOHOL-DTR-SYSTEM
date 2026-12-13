<?php

namespace App\Services\Geofence;

use App\Enums\GeofenceStatus;
use App\Models\Workplace;

/**
 * Decides whether a reported location is inside a workplace's geofence.
 *
 * This runs on the server only. The browser sends raw coordinates and never a verdict.
 */
class GeofenceCalculator
{
    /**
     * Mean Earth radius in meters, as used by the Haversine formula.
     */
    public const EARTH_RADIUS_METERS = 6_371_000;

    /**
     * Great-circle distance in meters between two coordinates (Haversine formula).
     */
    public function distanceInMeters(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): float
    {
        $latitudeDelta = deg2rad($latitudeB - $latitudeA);
        $longitudeDelta = deg2rad($longitudeB - $longitudeA);

        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin($longitudeDelta / 2) ** 2;

        return self::EARTH_RADIUS_METERS * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Evaluate a reading against the workplace geofence.
     *
     * - No coordinates                         → UNVERIFIED (distance unknown)
     * - Accuracy missing or worse than allowed → UNVERIFIED (distance still recorded)
     * - Distance within the radius             → WITHIN
     * - Otherwise                              → OUTSIDE (accepted, but flagged for review)
     */
    public function evaluate(Workplace $workplace, LocationReading $reading): GeofenceResult
    {
        $radius = min($workplace->geofence_radius_meters, Workplace::MAX_RADIUS_METERS);

        if ($reading->latitude === null || $reading->longitude === null) {
            return new GeofenceResult(GeofenceStatus::Unverified, null, $radius);
        }

        $distance = round($this->distanceInMeters(
            $workplace->latitude,
            $workplace->longitude,
            $reading->latitude,
            $reading->longitude,
        ), 2);

        if ($reading->accuracyMeters === null || $reading->accuracyMeters > Workplace::accuracyLimit($radius)) {
            return new GeofenceResult(GeofenceStatus::Unverified, $distance, $radius);
        }

        return new GeofenceResult(
            $distance <= $radius ? GeofenceStatus::Within : GeofenceStatus::Outside,
            $distance,
            $radius,
        );
    }
}
