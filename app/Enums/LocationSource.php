<?php

namespace App\Enums;

enum LocationSource: string
{
    /** Coordinates reported by the browser Geolocation API. */
    case Gps = 'gps';

    /** Coordinates entered through the testing simulator. Never genuine evidence. */
    case Simulated = 'simulated';

    /** No coordinates were available (permission denied, timeout, unsupported). */
    case None = 'none';
}
