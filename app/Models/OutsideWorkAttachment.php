<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $path
 * @property int $size
 */
#[Fillable(['name', 'path', 'size'])]
class OutsideWorkAttachment extends Model {}
