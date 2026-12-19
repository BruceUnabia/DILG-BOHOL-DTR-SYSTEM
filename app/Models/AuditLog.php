<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $actor_role
 * @property int|null $workplace_id
 * @property string $action
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property string|null $ip_address
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'actor_role', 'workplace_id', 'action', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /**
     * Record an auditable action. When the actor is omitted, use the signed-in user.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function record(string $action, ?Model $auditable = null, ?array $oldValues = null, ?array $newValues = null, ?int $workplaceId = null, ?User $actor = null): self
    {
        $actor ??= Auth::user();
        $workplaceId ??= match (true) {
            $auditable instanceof Workplace => $auditable->id,
            $auditable instanceof AccessCode, $auditable instanceof AttendanceRecord, $auditable instanceof User => $auditable->workplace_id,
            $auditable instanceof Employee => $auditable->default_workplace_id,
            $auditable instanceof CorrectionRequest, $auditable instanceof OutsideWorkRecord => $auditable->employee->default_workplace_id,
            default => null,
        };

        return self::create([
            'user_id' => $actor?->id,
            'actor_role' => $actor?->role->value,
            'workplace_id' => $workplaceId ?? $actor?->workplace_id,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
