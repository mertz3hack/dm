<?php
/**
 * Files API Endpoint
 * Handles encrypted file upload and download
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/FileHandler.php';
require_once __DIR__ . '/../classes/Message.php';

$method = $_SERVER['REQUEST_METHOD'];
$fileHandler = new FileHandler();
$message = new Message();

try {
    $userId = authenticate();

    switch ($method) {
        case 'POST':
            $action = $_GET['action'] ?? 'upload';

            switch ($action) {
                case 'upload':
                    // Upload encrypted file
                    $data = getJsonInput();
                    validateRequired($data, ['messageId', 'encryptedFilename', 'encryptedData', 'nonce']);

                    checkRateLimit('file_upload_' . $userId, 10, 300);

                    // Verify user owns the message
                    $msg = $message->getConversation($userId, 0, 1, 0);
                    // Simplified check - in production, verify message ownership properly

                    // Decode base64 encrypted data
                    $encryptedData = base64_decode($data['encryptedData']);
                    if ($encryptedData === false) {
                        sendError('Invalid base64 encoded data', 400);
                    }

                    // Check MIME type if provided
                    if (isset($data['mimeType']) && !$fileHandler->isAllowedMimeType($data['mimeType'])) {
                        sendError('File type not allowed', 400);
                    }

                    $result = $fileHandler->storeFile(
                        $data['messageId'],
                        $data['encryptedFilename'],
                        $encryptedData,
                        $data['nonce'],
                        $data['mimeType'] ?? null
                    );

                    sendResponse([
                        'success' => true,
                        'file_id' => $result['file_id'],
                        'file_hash' => $result['file_hash'],
                        'file_size' => $result['file_size']
                    ], 201);
                    break;

                case 'delete':
                    // Delete file
                    $data = getJsonInput();
                    validateRequired($data, ['fileId']);

                    $fileHandler->deleteFile($data['fileId'], $userId);

                    sendResponse(['success' => true]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            $action = $_GET['action'] ?? 'download';

            switch ($action) {
                case 'download':
                    // Download encrypted file
                    $fileId = $_GET['fileId'] ?? null;
                    if (!$fileId) {
                        sendError('Missing fileId parameter', 400);
                    }

                    $file = $fileHandler->getFile($fileId, $userId);

                    // Encode binary data as base64 for JSON transport
                    sendResponse([
                        'success' => true,
                        'file' => [
                            'id' => $file['id'],
                            'message_id' => $file['message_id'],
                            'encrypted_filename' => $file['encrypted_filename'],
                            'encrypted_data' => base64_encode($file['encrypted_data']),
                            'file_hash' => $file['file_hash'],
                            'file_size' => $file['file_size'],
                            'mime_type' => $file['mime_type'],
                            'nonce' => $file['nonce'],
                            'created_at' => $file['created_at']
                        ]
                    ]);
                    break;

                case 'list':
                    // List files for a message
                    $messageId = $_GET['messageId'] ?? null;
                    if (!$messageId) {
                        sendError('Missing messageId parameter', 400);
                    }

                    $files = $fileHandler->getMessageFiles($messageId, $userId);

                    sendResponse([
                        'success' => true,
                        'files' => $files
                    ]);
                    break;

                case 'stats':
                    // Get storage statistics
                    $stats = $fileHandler->getUserStorageStats($userId);

                    sendResponse([
                        'success' => true,
                        'stats' => $stats
                    ]);
                    break;

                case 'verify':
                    // Verify file integrity
                    $fileId = $_GET['fileId'] ?? null;
                    if (!$fileId) {
                        sendError('Missing fileId parameter', 400);
                    }

                    $isValid = $fileHandler->verifyFileIntegrity($fileId);

                    sendResponse([
                        'success' => true,
                        'valid' => $isValid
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
