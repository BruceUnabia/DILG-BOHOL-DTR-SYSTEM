<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A known Drive folder ID, so folders are not searched for on every upload.
 *
 * @property int $id
 * @property string $parent_drive_id
 * @property string $name
 * @property string $drive_folder_id
 */
#[Fillable(['parent_drive_id', 'name', 'drive_folder_id'])]
class GoogleDriveFolder extends Model
{
    //
}
