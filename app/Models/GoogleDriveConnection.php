<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The Google account authorised to receive verification photos.
 *
 * @property int $id
 * @property string|null $account_email
 * @property string $refresh_token
 * @property string|null $scopes
 * @property string|null $root_folder_id
 * @property int|null $connected_by
 * @property Carbon $connected_at
 * @property string|null $google_account_id
 * @property Carbon|null $tested_at
 * @property Carbon|null $enabled_at
 * @property Carbon|null $paused_at
 * @property string|null $last_error
 * @property int|null $quota_used
 * @property int|null $quota_limit
 * @property Carbon|null $quota_checked_at
 */
#[Fillable(['account_email', 'refresh_token', 'scopes', 'root_folder_id', 'connected_by', 'connected_at'])]
#[Hidden(['refresh_token'])]
class GoogleDriveConnection extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'tested_at' => 'datetime',
            'enabled_at' => 'datetime',
            'paused_at' => 'datetime',
            'quota_checked_at' => 'datetime',
            'quota_used' => 'integer',
            'quota_limit' => 'integer',
        ];
    }

    public static function department(): ?self
    {
        return self::query()->whereNotNull('google_account_id')->latest('connected_at')->first();
    }

    public function ready(): bool
    {
        return $this->google_account_id !== null && $this->root_folder_id !== null
            && $this->tested_at !== null && $this->paused_at === null;
    }
}
