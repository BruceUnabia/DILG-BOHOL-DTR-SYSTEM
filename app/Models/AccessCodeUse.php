<?php

namespace App\Models;

use App\Enums\AccessCodeUseResult;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $access_code_id
 * @property int|null $employee_id
 * @property int|null $user_id
 * @property string|null $submitted_value
 * @property AccessCodeUseResult $result
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
#[Fillable(['access_code_id', 'employee_id', 'user_id', 'submitted_value', 'result', 'ip_address', 'user_agent'])]
class AccessCodeUse extends Model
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
            'result' => AccessCodeUseResult::class,
        ];
    }

    /**
     * @return BelongsTo<AccessCode, $this>
     */
    public function accessCode(): BelongsTo
    {
        return $this->belongsTo(AccessCode::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
