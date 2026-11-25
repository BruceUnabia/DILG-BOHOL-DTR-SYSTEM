<?php

namespace App\Enums;

enum CorrectionType: string
{
    case MissingTimeIn = 'missing_time_in';
    case MissingTimeOut = 'missing_time_out';
    case IncorrectAttendance = 'incorrect_attendance';
    case DuplicateAttendance = 'duplicate_attendance';

    public function label(): string
    {
        return match ($this) {
            self::MissingTimeIn => 'Missing time-in',
            self::MissingTimeOut => 'Missing time-out',
            self::IncorrectAttendance => 'Incorrect attendance',
            self::DuplicateAttendance => 'Duplicate attendance',
        };
    }

    /**
     * Whether the correction refers to an existing attendance record.
     */
    public function requiresExistingRecord(): bool
    {
        return in_array($this, [self::IncorrectAttendance, self::DuplicateAttendance], true);
    }
}
