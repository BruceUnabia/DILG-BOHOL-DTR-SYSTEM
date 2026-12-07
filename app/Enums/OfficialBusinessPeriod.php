<?php

namespace App\Enums;

enum OfficialBusinessPeriod: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case WholeDay = 'whole_day';

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Morning',
            self::Afternoon => 'Afternoon',
            self::WholeDay => 'Whole day',
        };
    }
}
