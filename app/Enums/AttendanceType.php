<?php

namespace App\Enums;

enum AttendanceType: string
{
    case TimeIn = 'time_in';
    case TimeOut = 'time_out';

    /**
     * The label printed on watermarks and Drive filenames, e.g. "TIME-OUT".
     */
    public function label(): string
    {
        return match ($this) {
            self::TimeIn => 'TIME-IN',
            self::TimeOut => 'TIME-OUT',
        };
    }
}
