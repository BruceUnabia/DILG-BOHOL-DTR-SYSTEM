<?php

namespace App\Models;

use Database\Factories\WorkplaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property float $latitude
 * @property float $longitude
 * @property int $geofence_radius_meters
 * @property int $max_gps_accuracy_meters
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'address', 'latitude', 'longitude', 'geofence_radius_meters', 'max_gps_accuracy_meters', 'is_active'])]
class Workplace extends Model
{
    public const MAX_RADIUS_METERS = 150;

    public static function accuracyLimit(int $radiusMeters): int
    {
        return min(50, max(5, intdiv($radiusMeters, 2)));
    }

    /** @use HasFactory<WorkplaceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_meters' => 'integer',
            'max_gps_accuracy_meters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AccessCode, $this>
     */
    public function accessCodes(): HasMany
    {
        return $this->hasMany(AccessCode::class);
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
