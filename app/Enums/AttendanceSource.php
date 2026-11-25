<?php

namespace App\Enums;

enum AttendanceSource: string
{
    /** Recorded by the employee after a validated QR / access-code scan. */
    case Scan = 'scan';

    /** Created by an administrator approving a correction request. */
    case Correction = 'correction';
}
