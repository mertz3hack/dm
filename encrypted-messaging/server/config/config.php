<?php
/**
 * General Configuration
 */

return [
    // WebSocket Server Settings
    'websocket' => [
        'host' => getenv('WS_HOST') ?: '0.0.0.0',
        'port' => getenv('WS_PORT') ?: 8080,
    ],

    // Security Settings
    'security' => [
        'jwt_secret' => getenv('JWT_SECRET') ?: 'CHANGE_THIS_SECRET_KEY_IN_PRODUCTION',
        'jwt_expiry' => 86400, // 24 hours
        'session_expiry' => 3600, // 1 hour for WebSocket sessions
        'max_login_attempts' => 5,
        'lockout_duration' => 900, // 15 minutes
    ],

    // File Upload Settings
    'files' => [
        'max_size' => 30 * 1024 * 1024, // 30MB in bytes
        'allowed_types' => [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp',
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/plain',
            'application/zip',
            'application/x-rar-compressed'
        ],
        'storage_path' => __DIR__ . '/../../storage/files/',
    ],

    // Rate Limiting
    'rate_limit' => [
        'messages_per_minute' => 30,
        'api_requests_per_minute' => 60,
    ],

    // CORS Settings (customize for your application)
    'cors' => [
        'allowed_origins' => ['*'], // Change to specific domains in production
        'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'Authorization'],
    ],
];
