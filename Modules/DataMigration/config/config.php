<?php

return [
    'legacy_connection' => env('DATA_MIGRATION_LEGACY_CONNECTION', 'legacy'),
    'chunk_size' => (int) env('DATA_MIGRATION_CHUNK_SIZE', 200),
    // Absolute path to Saradhi storage/app/public/images (the legacy public disk image directory).
    'legacy_media_path' => env('DATA_MIGRATION_LEGACY_MEDIA_PATH', ''),
    'source_tables' => [
        'users', 'members', 'memberships', 'member_relations',
        'member_dependents', 'member_enums', 'member_details', 'member_units',
    ],

    'profile_sync' => [
        'enabled' => (bool) env('PROFILE_SYNC_ENABLED', false),
        'endpoint' => env('PROFILE_SYNC_SARADHI_ENDPOINT', ''),
        'organization_code' => env('PROFILE_SYNC_ORGANIZATION_CODE', 'SARADHI'),
        'integration_key' => env('UNIT_SYNC_INTEGRATION_KEY', 'saflivo'),
        'secret' => env('UNIT_SYNC_SHARED_SECRET', ''),
        'timeout' => (int) env('PROFILE_SYNC_HTTP_TIMEOUT', 15),
        'max_attempts' => (int) env('PROFILE_SYNC_MAX_ATTEMPTS', 12),
        'allow_http_local' => (bool) env('PROFILE_SYNC_ALLOW_HTTP_LOCAL', false),
    ],

    'legacy_sync' => [
        'integration_key' => env('LEGACY_SYNC_INTEGRATION_KEY', 'saradhi'),
        'secret' => env('LEGACY_SYNC_SHARED_SECRET', ''),
        'timestamp_tolerance_seconds' => (int) env('LEGACY_SYNC_TIMESTAMP_TOLERANCE', 300),
    ],

    'unit_sync' => [
        'endpoint' => env('UNIT_SYNC_SARADHI_ENDPOINT', ''),
        'integration_key' => env('UNIT_SYNC_INTEGRATION_KEY', 'saflivo'),
        'secret' => env('UNIT_SYNC_SHARED_SECRET', ''),
        'timeout' => (int) env('UNIT_SYNC_HTTP_TIMEOUT', 15),
        'max_attempts' => (int) env('UNIT_SYNC_MAX_ATTEMPTS', 8),
        'lock_timeout_minutes' => (int) env('UNIT_SYNC_LOCK_TIMEOUT_MINUTES', 5),
        'retry_base_seconds' => (int) env('UNIT_SYNC_RETRY_BASE_SECONDS', 30),
        'retry_max_seconds' => (int) env('UNIT_SYNC_RETRY_MAX_SECONDS', 3600),
        'allow_http_local' => (bool) env('UNIT_SYNC_ALLOW_HTTP_LOCAL', false),
    ],
];
