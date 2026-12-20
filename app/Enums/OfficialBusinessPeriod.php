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
            self::Morning => 'Half-day Morning',
            self::Afternoon => 'Half-day Afternoon',
            self::WholeDay => 'Whole Day',
        };
    }
}
