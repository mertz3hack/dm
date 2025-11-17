<?php
/**
 * Messages API Endpoint
 * Handles message sending, retrieval, and management
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/Message.php';
require_once __DIR__ . '/../classes/Contact.php';

$method = $_SERVER['REQUEST_METHOD'];
$message = new Message();
$contact = new Contact();

try {
    $userId = authenticate();

    switch ($method) {
        case 'POST':
            $data = getJsonInput();
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'send':
                    // Send message
                    validateRequired($data, ['toUserId', 'encryptedContent', 'encryptedKey', 'nonce']);

                    checkRateLimit('message_' . $userId, 30, 60);

                    // Check if blocked
                    if ($contact->isBlocked($userId, $data['toUserId'])) {
                        sendError('Cannot send message to this user', 403);
                    }

                    $messageId = $message->sendMessage(
                        $userId,
                        $data['toUserId'],
                        $data['encryptedContent'],
                        $data['encryptedKey'],
                        $data['nonce'],
                        $data['signature'] ?? null,
                        $data['messageType'] ?? 'text'
                    );

                    sendResponse([
                        'success' => true,
                        'message_id' => $messageId,
                        'timestamp' => date('Y-m-d H:i:s')
                    ], 201);
                    break;

                case 'mark_read':
                    // Mark message as read
                    validateRequired($data, ['messageId']);

                    $message->markAsRead($data['messageId'], $userId);

                    sendResponse(['success' => true]);
                    break;

                case 'mark_conversation_read':
                    // Mark entire conversation as read
                    validateRequired($data, ['contactId']);

                    $message->markConversationAsRead($userId, $data['contactId']);

                    sendResponse(['success' => true]);
                    break;

                case 'delete':
                    // Delete message
                    validateRequired($data, ['messageId']);

                    $message->deleteMessage($data['messageId'], $userId);

                    sendResponse(['success' => true]);
                    break;

                case 'typing':
                    // Set typing indicator
                    validateRequired($data, ['typingToUserId']);

                    if ($data['isTyping']) {
                        $message->setTypingIndicator($userId, $data['typingToUserId']);
                    } else {
                        $message->clearTypingIndicator($userId, $data['typingToUserId']);
                    }

                    sendResponse(['success' => true]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'conversation':
                    // Get conversation history
                    $contactId = $_GET['contactId'] ?? null;
                    if (!$contactId) {
                        sendError('Missing contactId parameter', 400);
                    }

                    $limit = min((int)($_GET['limit'] ?? 50), 100);
                    $offset = (int)($_GET['offset'] ?? 0);

                    $messages = $message->getConversation($userId, $contactId, $limit, $offset);

                    sendResponse([
                        'success' => true,
                        'messages' => $messages,
                        'count' => count($messages)
                    ]);
                    break;

                case 'recent':
                    // Get recent conversations
                    $limit = min((int)($_GET['limit'] ?? 20), 50);

                    $conversations = $message->getRecentConversations($userId, $limit);

                    sendResponse([
                        'success' => true,
                        'conversations' => $conversations
                    ]);
                    break;

                case 'unread_count':
                    // Get unread message count
                    $count = $message->getUnreadCount($userId);

                    sendResponse([
                        'success' => true,
                        'unread_count' => $count
                    ]);
                    break;

                case 'stats':
                    // Get message statistics
                    $stats = $message->getMessageStats($userId);

                    sendResponse([
                        'success' => true,
                        'stats' => $stats
                    ]);
                    break;

                case 'typing_status':
                    // Get typing status
                    $typingUsers = $message->getTypingStatus($userId);

                    sendResponse([
                        'success' => true,
                        'typing_users' => $typingUsers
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
