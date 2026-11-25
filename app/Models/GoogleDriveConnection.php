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
        ];
    }
}
