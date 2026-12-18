<?php

return [
    'base_url' => rtrim((string) env('WINNOW_BASE_URL', 'http://winnow-api:8000'), '/'),

    'api_key' => env('WINNOW_API_KEY'),

    'project_slug' => env('WINNOW_PROJECT_SLUG', 'tree-app'),

    'timeout_seconds' => (int) env('WINNOW_TIMEOUT_SECONDS', 5),

    'client_version' => env('WINNOW_CLIENT_VERSION', '1.0.0'),
];
