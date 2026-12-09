<?php

return [
    'demo_logins' => [
        'pddemo' => 'pd@dilg-demo.test',
        'hrdemo' => 'hr@dilg-demo.test',
        'admindemo' => 'admin@dilg-demo.test',
        'userdemo' => 'employee@dilg-demo.test',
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

    'default_max_gps_accuracy_meters' => (int) env('DTR_DEFAULT_MAX_GPS_ACCURACY_METERS', 100),

    'face_verification' => [
        'required' => (bool) env('DTR_FACE_VERIFICATION_REQUIRED', true),
        'url' => env('DTR_FACE_VERIFICATION_URL', 'http://127.0.0.1:8181'),
        'token' => env('DTR_FACE_VERIFICATION_TOKEN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Verification Photos
    |--------------------------------------------------------------------------
    |
    | Photos are kept in local storage when taken and moved to Google Drive by
    | the weekly "photos:transfer-to-drive" command. The day is 0 (Sunday)
    | to 6 (Saturday); the time uses the application timezone.
    |
    */

    'photos' => [
        'disk' => 'local',
        'directory' => 'attendance-photos',
        'max_upload_kilobytes' => 5120,
        'min_dimension' => 240,
        'max_dimension' => 6000,
        'output_max_dimension' => 1600,
        'output_jpeg_quality' => 85,
        'drive_transfer_day' => (int) env('DTR_DRIVE_TRANSFER_DAY', 0),
        'drive_transfer_time' => env('DTR_DRIVE_TRANSFER_TIME', '01:00'),
    ],

];
