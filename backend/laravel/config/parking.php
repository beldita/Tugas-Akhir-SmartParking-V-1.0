<?php

return [
    // Leave empty in local development. Production consumers must provide it.
    'telemetry_token' => env('PARKING_TELEMETRY_TOKEN'),
    'algorithm_url' => env('PARKING_ALGORITHM_URL', 'http://algorithm:8001'),
    'session_minutes' => (int) env('PARKING_SESSION_MINUTES', 15),
    // Temporary manual sensor panel for testing web UI before physical sensors go live.
    // Set PARKING_MANUAL_SENSOR_PANEL=false in .env when live sensors are connected.
    'manual_sensor_panel' => filter_var(
        env('PARKING_MANUAL_SENSOR_PANEL', env('APP_ENV', 'local') !== 'production'),
        FILTER_VALIDATE_BOOLEAN,
    ),
];
