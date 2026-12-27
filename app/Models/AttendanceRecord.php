<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\RequestStatus;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $transaction_number
 * @property int $employee_id
 * @property int $workplace_id
 * @property int|null $access_code_id
 * @property int|null $device_id
 * @property AttendanceType $type
 * @property AttendanceSource $source
 * @property int|null $paired_time_in_id
 * @property Carbon $recorded_at
 * @property Carbon $effective_at
 * @property Carbon|null $face_verified_at
 * @property float|null $latitude
 * @property float|null $longitude
 * @property float|null $gps_accuracy_meters
 * @property float|null $distance_meters
 * @property int $geofence_radius_meters
 * @property GeofenceStatus $geofence_status
 * @property LocationSource $location_source
 * @property string|null $location_error
 * @property string|null $ip_address
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read Workplace $workplace
 * @property-read AttendancePhoto|null $photo
 * @property-read AttendanceRecord|null $pairedTimeIn
 * @property-read AttendanceRecord|null $timeOut
 */
#[Fillable([
    'employee_id', 'workplace_id', 'access_code_id', 'device_id', 'type', 'source', 'paired_time_in_id',
    'recorded_at', 'effective_at', 'latitude', 'longitude', 'gps_accuracy_meters', 'distance_meters',
    'geofence_radius_meters', 'geofence_status', 'location_source', 'location_error', 'ip_address',
])]
class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'face_verified_at' => 'datetime',
            'type' => AttendanceType::class,
            'source' => AttendanceSource::class,
            'geofence_status' => GeofenceStatus::class,
            'location_source' => LocationSource::class,
            'recorded_at' => 'datetime',
            'effective_at' => 'datetime',
            'voided_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'gps_accuracy_meters' => 'float',
            'distance_meters' => 'float',
            'geofence_radius_meters' => 'integer',
        ];
    }

    /**
     * Format a record ID as its human-readable transaction number, e.g. DTR-00001.
     */
    public static function formatTransactionNumber(int $id): string
    {
        return 'DTR-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Builder<AttendanceRecord>  $query
     */
    #[Scope]
    protected function notVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** @param Builder<AttendanceRecord> $query */
    #[Scope]
    protected function withoutTimeOut(Builder $query): void
    {
        $query->where('type', AttendanceType::TimeIn)
            ->whereDoesntHave('timeOut', fn (Builder $timeOut) => $timeOut->notVoided());
    }

    /** @return HasMany<CorrectionRequest, $this> */
    public function pendingTimeOutCorrections(): HasMany
    {
        return $this->correctionRequests()->where('type', CorrectionType::MissingTimeOut)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Endorsed, RequestStatus::Returned]);
    }

    public function awaitingMissingTimeOut(): bool
    {
        return $this->pending_time_out_corrections_exists ?? $this->pendingTimeOutCorrections()->exists();
    }

    /** @return HasOne<CorrectionRequest, $this> */
    public function latestCorrectionRequest(): HasOne
    {
        return $this->hasOne(CorrectionRequest::class)->latestOfMany();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Workplace, $this>
     */
    public function workplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class);
    }

    /**
     * @return BelongsTo<AccessCode, $this>
     */
    public function accessCode(): BelongsTo
    {
        return $this->belongsTo(AccessCode::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * The time-in this time-out closes.
     *
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function pairedTimeIn(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'paired_time_in_id');
    }

    /**
     * The time-out that closed this time-in.
     *
     * @return HasOne<AttendanceRecord, $this>
     */
    public function timeOut(): HasOne
    {
        return $this->hasOne(AttendanceRecord::class, 'paired_time_in_id');
    }

    /**
     * @return HasOne<AttendancePhoto, $this>
     */
    public function photo(): HasOne
    {
        return $this->hasOne(AttendancePhoto::class);
    }

    /**
     * @return HasMany<CorrectionRequest, $this>
     */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(CorrectionRequest::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
