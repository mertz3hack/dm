<?php
/**
 * Keys API Endpoint
 * Handles public key exchange and rotation
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/User.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = new User();

try {
    $userId = authenticate();

    switch ($method) {
        case 'POST':
            $data = getJsonInput();
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'rotate':
                    // Rotate encryption key
                    validateRequired($data, ['newPublicKeyEncrypt']);

                    $user->rotateEncryptionKey($userId, $data['newPublicKeyEncrypt']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Encryption key rotated successfully'
                    ]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            $action = $_GET['action'] ?? 'get';

            switch ($action) {
                case 'get':
                    // Get public keys for a user
                    $targetUserId = $_GET['userId'] ?? null;
                    if (!$targetUserId) {
                        sendError('Missing userId parameter', 400);
                    }

                    $targetUser = $user->getUserById($targetUserId);
                    if (!$targetUser) {
                        sendError('User not found', 404);
                    }

                    sendResponse([
                        'success' => true,
                        'user_id' => $targetUser['id'],
                        'username' => $targetUser['username'],
                        'public_key_sign' => $targetUser['public_key_sign'],
                        'public_key_encrypt' => $targetUser['public_key_encrypt']
                    ]);
                    break;

                case 'bulk':
                    // Get public keys for multiple users
                    $userIds = $_GET['userIds'] ?? '';
                    if (!$userIds) {
                        sendError('Missing userIds parameter', 400);
                    }

                    $userIdsArray = explode(',', $userIds);
                    $keys = [];

                    foreach ($userIdsArray as $targetUserId) {
                        $targetUser = $user->getUserById($targetUserId);
                        if ($targetUser) {
                            $keys[] = [
                                'user_id' => $targetUser['id'],
                                'username' => $targetUser['username'],
                                'public_key_sign' => $targetUser['public_key_sign'],
                                'public_key_encrypt' => $targetUser['public_key_encrypt']
                            ];
                        }
                    }

                    sendResponse([
                        'success' => true,
                        'keys' => $keys
                    ]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        default:
            sendError('Method not allowed', 405);
    }

} catch (Exception $e) {
    sendError($e->getMessage(), 400);
}
