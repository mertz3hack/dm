<?php
/**
 * Common API Functions
 * Shared utilities for all API endpoints
 */

// Enable error reporting for development (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Load configuration
$config = require __DIR__ . '/../config/config.php';

// Set CORS headers
header('Access-Control-Allow-Origin: ' . ($config['cors']['allowed_origins'][0] ?? '*'));
header('Access-Control-Allow-Methods: ' . implode(', ', $config['cors']['allowed_methods']));
header('Access-Control-Allow-Headers: ' . implode(', ', $config['cors']['allowed_headers']));
header('Content-Type: application/json');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

/**
 * Send JSON response
 */
function sendResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

/**
 * Send error response
 */
function sendError($message, $statusCode = 400) {
    http_response_code($statusCode);
    echo json_encode(['error' => $message]);
    exit();
}

/**
 * Get JSON input data
 */
function getJsonInput() {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid JSON input', 400);
    }

    return $data;
}

/**
 * Authenticate request and return user ID
 */
function authenticate() {
    require_once __DIR__ . '/../classes/User.php';

    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? '';

    if (!preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        sendError('Missing or invalid authorization header', 401);
    }

    $token = $matches[1];

    try {
        $user = new User();
        $userId = $user->verifyToken($token);
        return $userId;
    } catch (Exception $e) {
        sendError($e->getMessage(), 401);
    }
}

/**
 * Validate required fields in request data
 */
function validateRequired($data, $fields) {
    foreach ($fields as $field) {
        if (!isset($data[$field]) || $data[$field] === '') {
            sendError("Missing required field: {$field}", 400);
        }
    }
}

/**
 * Rate limiting check (simple implementation)
 */
function checkRateLimit($identifier, $limit, $window = 60) {
    $cacheFile = sys_get_temp_dir() . '/rate_limit_' . md5($identifier);

    if (file_exists($cacheFile)) {
        $data = json_decode(file_get_contents($cacheFile), true);
        $currentTime = time();

        // Clean old entries
        $data = array_filter($data, function($timestamp) use ($currentTime, $window) {
            return $timestamp > ($currentTime - $window);
        });

        if (count($data) >= $limit) {
            sendError('Rate limit exceeded. Please try again later.', 429);
        }

        $data[] = $currentTime;
    } else {
        $data = [time()];
    }

    file_put_contents($cacheFile, json_encode($data));
}

/**
 * Sanitize output
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}
