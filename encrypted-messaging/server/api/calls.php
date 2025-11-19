<?php
/**
 * Audio Calls API Endpoint
 * Handles call initiation, answering, rejecting, and call management
 */

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../classes/AudioCall.php';

$method = $_SERVER['REQUEST_METHOD'];
$audioCall = new AudioCall();

try {
    $userId = authenticate();

    switch ($method) {
        case 'POST':
            $data = getJsonInput();
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'initiate':
                    // Initiate a call
                    validateRequired($data, ['calleeId']);

                    checkRateLimit('call_initiate_' . $userId, 10, 60);

                    $callId = $audioCall->initiateCall(
                        $userId,
                        $data['calleeId'],
                        $data['callType'] ?? 'audio'
                    );

                    sendResponse([
                        'success' => true,
                        'call_id' => $callId,
                        'message' => 'Call initiated'
                    ], 201);
                    break;

                case 'answer':
                    // Answer incoming call
                    validateRequired($data, ['callId']);

                    $audioCall->answerCall($data['callId'], $userId);

                    sendResponse([
                        'success' => true,
                        'message' => 'Call answered'
                    ]);
                    break;

                case 'reject':
                    // Reject incoming call
                    validateRequired($data, ['callId']);

                    $audioCall->rejectCall($data['callId'], $userId);

                    sendResponse([
                        'success' => true,
                        'message' => 'Call rejected'
                    ]);
                    break;

                case 'end':
                    // End active call
                    validateRequired($data, ['callId']);

                    $duration = $audioCall->endCall(
                        $data['callId'],
                        $userId,
                        $data['endReason'] ?? 'normal'
                    );

                    sendResponse([
                        'success' => true,
                        'duration' => $duration,
                        'message' => 'Call ended'
                    ]);
                    break;

                case 'signal':
                    // Save WebRTC signaling data
                    validateRequired($data, ['callId', 'toUserId', 'signalType', 'signalData']);

                    $audioCall->saveSignalingData(
                        $data['callId'],
                        $userId,
                        $data['toUserId'],
                        $data['signalType'],
                        $data['signalData']
                    );

                    sendResponse([
                        'success' => true,
                        'message' => 'Signal saved'
                    ]);
                    break;

                case 'ringing':
                    // Mark call as ringing
                    validateRequired($data, ['callId']);

                    $audioCall->setCallRinging($data['callId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'Call status updated'
                    ]);
                    break;

                case 'metric':
                    // Save call quality metric
                    validateRequired($data, ['callId', 'metricType', 'metricValue']);

                    $audioCall->saveCallMetric(
                        $data['callId'],
                        $userId,
                        $data['metricType'],
                        $data['metricValue']
                    );

                    sendResponse(['success' => true]);
                    break;

                case 'block':
                    // Block caller
                    validateRequired($data, ['blockedUserId']);

                    $audioCall->blockCaller($userId, $data['blockedUserId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'User blocked from calling'
                    ]);
                    break;

                case 'unblock':
                    // Unblock caller
                    validateRequired($data, ['blockedUserId']);

                    $audioCall->unblockCaller($userId, $data['blockedUserId']);

                    sendResponse([
                        'success' => true,
                        'message' => 'User unblocked'
                    ]);
                    break;

                case 'settings':
                    // Update call settings
                    $audioCall->updateUserSettings($userId, $data);

                    sendResponse([
                        'success' => true,
                        'message' => 'Settings updated'
                    ]);
                    break;

                default:
                    sendError('Invalid action', 400);
            }
            break;

        case 'GET':
            $action = $_GET['action'] ?? '';

            switch ($action) {
                case 'active':
                    // Get active call
                    $call = $audioCall->getActiveCall($userId);

                    if ($call) {
                        sendResponse([
                            'success' => true,
                            'call' => $call
                        ]);
                    } else {
                        sendResponse([
                            'success' => true,
                            'call' => null
                        ]);
                    }
                    break;

                case 'history':
                    // Get call history
                    $limit = min((int)($_GET['limit'] ?? 50), 100);
                    $offset = (int)($_GET['offset'] ?? 0);

                    $history = $audioCall->getCallHistory($userId, $limit, $offset);

                    sendResponse([
                        'success' => true,
                        'calls' => $history
                    ]);
                    break;

                case 'stats':
                    // Get call statistics
                    $stats = $audioCall->getCallStats($userId);

                    sendResponse([
                        'success' => true,
                        'stats' => $stats
                    ]);
                    break;

                case 'signals':
                    // Get pending signaling data
                    $callId = $_GET['callId'] ?? null;
                    $signals = $audioCall->getPendingSignals($userId, $callId);

                    sendResponse([
                        'success' => true,
                        'signals' => $signals
                    ]);
                    break;

                case 'session':
                    // Get call session details
                    $callId = $_GET['callId'] ?? null;
                    if (!$callId) {
                        sendError('Missing callId parameter', 400);
                    }

                    $call = $audioCall->getCallSession($callId);

                    sendResponse([
                        'success' => true,
                        'call' => $call
                    ]);
                    break;

                case 'settings':
                    // Get call settings
                    $settings = $audioCall->getUserSettings($userId);

                    sendResponse([
                        'success' => true,
                        'settings' => $settings
                    ]);
                    break;

                case 'blocked':
                    // Get blocked callers
                    $blocked = $audioCall->getBlockedCallers($userId);

                    sendResponse([
                        'success' => true,
                        'blocked' => $blocked
                    ]);
                    break;

                case 'ice_servers':
                    // Get ICE servers configuration
                    $iceServers = $audioCall->getICEServers();

                    sendResponse([
                        'success' => true,
                        'ice_servers' => $iceServers
                    ]);
                    break;

                case 'metrics':
                    // Get call quality metrics
                    $callId = $_GET['callId'] ?? null;
                    if (!$callId) {
                        sendError('Missing callId parameter', 400);
                    }

                    $metrics = $audioCall->getCallMetrics($callId);

                    sendResponse([
                        'success' => true,
                        'metrics' => $metrics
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
