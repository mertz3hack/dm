<?php
/**
 * Contacts API Endpoint
 * Handles contact management, search, and blocking
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/Contact.php';
require_once __DIR__ . '/../classes/User.php';

$method = $_SERVER['REQUEST_METHOD'];
$contact = new Contact();
$user = new User();

try {
    $userId = authenticate();

    switch ($method) {
        case 'POST':
            $data = getJsonInput();
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'add':
                    // Add contact
                    validateRequired($data, ['contactId']);

                    $contact->addContact($userId, $data['contactId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Contact request sent'
                    ], 201);
                    break;

                case 'accept':
                    // Accept contact request
                    validateRequired($data, ['contactId']);

                    $contact->acceptContact($userId, $data['contactId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Contact request accepted'
                    ]);
                    break;

                case 'remove':
                    // Remove contact
                    validateRequired($data, ['contactId']);

                    $contact->removeContact($userId, $data['contactId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Contact removed'
                    ]);
                    break;

                case 'block':
                    // Block contact
                    validateRequired($data, ['contactId']);

                    $contact->blockContact($userId, $data['contactId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Contact blocked'
                    ]);
                    break;

                case 'unblock':
                    // Unblock contact
                    validateRequired($data, ['contactId']);

                    $contact->unblockContact($userId, $data['contactId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Contact unblocked'
                    ]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            $action = $_GET['action'] ?? 'list';

            switch ($action) {
                case 'list':
                    // Get contact list
                    $contacts = $contact->getContacts($userId);

                    sendResponse([
                        'success' => true,
                        'contacts' => $contacts
                    ]);
                    break;

                case 'pending':
                    // Get pending contact requests
                    $pending = $contact->getPendingRequests($userId);

                    sendResponse([
                        'success' => true,
                        'requests' => $pending
                    ]);
                    break;

                case 'sent':
                    // Get sent contact requests
                    $sent = $contact->getSentRequests($userId);

                    sendResponse([
                        'success' => true,
                        'requests' => $sent
                    ]);
                    break;

                case 'blocked':
                    // Get blocked contacts
                    $blocked = $contact->getBlockedContacts($userId);

                    sendResponse([
                        'success' => true,
                        'blocked' => $blocked
                    ]);
                    break;

                case 'search':
                    // Search users
                    $query = $_GET['q'] ?? '';
                    if (strlen($query) < 2) {
                        sendError('Search query must be at least 2 characters', 400);
                    }

                    $limit = min((int)($_GET['limit'] ?? 20), 50);
                    $results = $user->searchUsers($query, $userId, $limit);

                    sendResponse([
                        'success' => true,
                        'results' => $results
                    ]);
                    break;

                case 'status':
                    // Check contact status with specific user
                    $contactId = $_GET['contactId'] ?? null;
                    if (!$contactId) {
                        sendError('Missing contactId parameter', 400);
                    }

                    $areContacts = $contact->areContacts($userId, $contactId);
                    $isBlocked = $contact->isBlocked($userId, $contactId);

                    sendResponse([
                        'success' => true,
                        'are_contacts' => $areContacts,
                        'is_blocked' => $isBlocked
                    ]);
                    break;

                case 'count':
                    // Get contact count
                    $count = $contact->getContactCount($userId);

                    sendResponse([
                        'success' => true,
                        'count' => $count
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
