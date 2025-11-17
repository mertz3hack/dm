<?php
/**
 * Authentication API Endpoint
 * Handles user registration and login
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/User.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = new User();

try {
    switch ($method) {
        case 'POST':
            $data = getJsonInput();
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'register':
                    // Register new user
                    validateRequired($data, ['username', 'email', 'password', 'publicKeySign', 'publicKeyEncrypt']);

                    checkRateLimit('register_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 5, 3600);

                    $userId = $user->register(
                        $data['username'],
                        $data['email'],
                        $data['password'],
                        $data['publicKeySign'],
                        $data['publicKeyEncrypt']
                    );

                    sendResponse([
                        'success' => true,
                        'message' => 'User registered successfully',
                        'user_id' => $userId
                    ], 201);
                    break;

                case 'login':
                    // Login user
                    validateRequired($data, ['username', 'password']);

                    checkRateLimit('login_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 10, 300);

                    $result = $user->login($data['username'], $data['password']);

                    sendResponse([
                        'success' => true,
                        'token' => $result['token'],
                        'user' => $result['user']
                    ]);
                    break;

                case 'verify':
                    // Verify token
                    validateRequired($data, ['token']);

                    $userId = $user->verifyToken($data['token']);
                    $userData = $user->getUserById($userId);

                    sendResponse([
                        'success' => true,
                        'valid' => true,
                        'user' => [
                            'id' => $userData['id'],
                            'username' => $userData['username'],
                            'email' => $userData['email'],
                            'status' => $userData['status']
                        ]
                    ]);
                    break;

                case 'logout':
                    // Logout (client-side token removal mainly)
                    $userId = authenticate();
                    $user->updateStatus($userId, 'offline');

                    sendResponse([
                        'success' => true,
                        'message' => 'Logged out successfully'
                    ]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            // Get current user info
            $userId = authenticate();
            $userData = $user->getUserById($userId);

            sendResponse([
                'success' => true,
                'user' => [
                    'id' => $userData['id'],
                    'username' => $userData['username'],
                    'email' => $userData['email'],
                    'status' => $userData['status'],
                    'public_key_sign' => $userData['public_key_sign'],
                    'public_key_encrypt' => $userData['public_key_encrypt']
                ]
            ]);
            break;

        default:
            sendError('Method not allowed', 405);
    }

} catch (Exception $e) {
    sendError($e->getMessage(), 400);
}
