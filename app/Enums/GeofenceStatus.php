<?php

namespace App\Enums;

enum GeofenceStatus: string
{
    case Within = 'within';
    case Outside = 'outside';
    case Unverified = 'unverified';

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
