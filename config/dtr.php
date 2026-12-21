<?php

return [
    'form_48' => [
        'in_charge' => env('DTR_IN_CHARGE', ''),
        'position' => env('DTR_IN_CHARGE_POSITION', ''),
        // Office holidays keyed by YYYY-MM-DD, used only on otherwise empty days.
        'holidays' => [],
    ],

    'demo_logins' => [
        'pddemo' => 'pd@dilg-demo.test',
        'hrdemo' => 'hr@dilg-demo.test',
        'fodemo' => 'field-officer@dilg-demo.test',
        'chdemo' => 'cluster-head@dilg-demo.test',
        'opddemo' => 'opd@dilg-demo.test',
    ],

    /*
    |--------------------------------------------------------------------------
    | Access Codes
    |--------------------------------------------------------------------------
    |
    | How long a generated workplace access code (and its QR code) stays valid,
    | and how long an employee has after a successful scan to submit the
    | time-in or time-out it unlocked.
    |
    */

    'access_code_ttl_hours' => (int) env('DTR_ACCESS_CODE_TTL_HOURS', 12),

    'attendance_ticket_minutes' => (int) env('DTR_ATTENDANCE_TICKET_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Geofencing
    |--------------------------------------------------------------------------
    |
    | Defaults for new workplaces. A reading whose reported GPS accuracy is
    | worse than the workplace's maximum is stored as UNVERIFIED.
    |
    */

    'default_geofence_radius_meters' => (int) env('DTR_DEFAULT_GEOFENCE_RADIUS_METERS', 100),

];
