<?php

use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Models\Workplace;
use App\Services\Geofence\GeofenceCalculator;
use App\Services\Geofence\LocationReading;

/**
 * A point the given number of meters due north of the workplace.
 */
function pointNorthOf(Workplace $workplace, float $meters): array
{
    return [$workplace->latitude + rad2deg($meters / GeofenceCalculator::EARTH_RADIUS_METERS), $workplace->longitude];
}

test('haversine distance matches a known reference distance', function () {
    // One degree of latitude on a sphere of radius 6,371 km is 2πR / 360 ≈ 111,194.93 m.
    $calculator = new GeofenceCalculator;

    expect($calculator->distanceInMeters(0, 0, 1, 0))->toEqualWithDelta(111_194.93, 0.01)
        ->and($calculator->distanceInMeters(14.5995, 120.9842, 14.5995, 120.9842))->toBe(0.0);
});

test('readings are classified against the workplace radius', function (float $metersAway, float $accuracy, GeofenceStatus $expected) {
    $workplace = Workplace::factory()->make(['geofence_radius_meters' => 100, 'max_gps_accuracy_meters' => 50]);
    [$latitude, $longitude] = pointNorthOf($workplace, $metersAway);

    $result = (new GeofenceCalculator)->evaluate($workplace, new LocationReading($latitude, $longitude, $accuracy, LocationSource::Gps));

    expect($result->status)->toBe($expected)
        ->and($result->distanceMeters)->toEqualWithDelta($metersAway, 0.5)
        ->and($result->radiusMeters)->toBe(100);
})->with([
    'at the site' => [0, 10, GeofenceStatus::Within],
    'just inside the radius' => [99, 10, GeofenceStatus::Within],
    'just outside the radius' => [101, 10, GeofenceStatus::Outside],
    'far away' => [2_500, 10, GeofenceStatus::Outside],
    'inside but accuracy too poor' => [20, 75, GeofenceStatus::Unverified],
]);

test('a reading without coordinates is unverified with no distance', function () {
    $workplace = Workplace::factory()->make();

    $result = (new GeofenceCalculator)->evaluate($workplace, LocationReading::unavailable('User denied Geolocation'));

    expect($result->status)->toBe(GeofenceStatus::Unverified)
        ->and($result->distanceMeters)->toBeNull();
});

test('a previously oversized geofence is evaluated with a 150 meter cap', function () {
    $workplace = Workplace::factory()->make(['geofence_radius_meters' => 400]);
    [$latitude, $longitude] = pointNorthOf($workplace, 160);
    $result = (new GeofenceCalculator)->evaluate($workplace, new LocationReading($latitude, $longitude, 10, LocationSource::Gps));
    expect($result->status)->toBe(GeofenceStatus::Outside)->and($result->radiusMeters)->toBe(150);
});
