<?php
/**
 * Native PHP WebSocket Server
 * Handles real-time encrypted message delivery and presence
 */

// Increase memory and time limits
ini_set('memory_limit', '256M');
set_time_limit(0);
ob_implicit_flush();

require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Message.php';
require_once __DIR__ . '/../classes/WebSocketSession.php';
require_once __DIR__ . '/../classes/AudioCall.php';

class WebSocketServer {
    private $host;
    private $port;
    private $socket;
    private $clients = [];
    private $userSessions = []; // Map user_id => client resource
    private $db;
    private $user;
    private $message;
    private $session;
    private $audioCall;

    public function __construct($host = '0.0.0.0', $port = 8080) {
        $this->host = $host;
        $this->port = $port;
        $this->db = Database::getInstance();
        $this->user = new User();
        $this->message = new Message();
        $this->session = new WebSocketSession();
        $this->audioCall = new AudioCall();

        echo "Encrypted Messaging & Audio Calls WebSocket Server\n";
        echo "==================================================\n\n";
    }

    public function start() {
        // Create socket
        $this->socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($this->socket === false) {
            die("socket_create() failed: " . socket_strerror(socket_last_error()) . "\n");
        }

        // Set socket options
        socket_set_option($this->socket, SOL_SOCKET, SO_REUSEADDR, 1);

        // Bind socket
        if (!socket_bind($this->socket, $this->host, $this->port)) {
            die("socket_bind() failed: " . socket_strerror(socket_last_error($this->socket)) . "\n");
        }

        // Listen
        if (!socket_listen($this->socket, 5)) {
            die("socket_listen() failed: " . socket_strerror(socket_last_error($this->socket)) . "\n");
        }

        echo "Server started on {$this->host}:{$this->port}\n";
        echo "Waiting for connections...\n\n";

        // Main server loop
        while (true) {
            $read = array_merge([$this->socket], $this->clients);
            $write = null;
            $except = null;

            if (socket_select($read, $write, $except, 0, 200000) < 1) {
                continue;
            }

            // Handle new connection
            if (in_array($this->socket, $read)) {
                $newClient = socket_accept($this->socket);
                if ($newClient !== false) {
                    $this->clients[] = $newClient;
                    echo "New connection: " . $this->getClientId($newClient) . "\n";
                }
                unset($read[array_search($this->socket, $read)]);
            }

            // Handle client messages
            foreach ($read as $client) {
                $data = @socket_read($client, 4096);

                if ($data === false || $data === '') {
                    // Client disconnected
                    $this->disconnect($client);
                } else {
                    $this->handleClient($client, $data);
                }
            }

            // Cleanup expired sessions periodically
            if (rand(1, 100) == 1) {
                $this->session->cleanupExpiredSessions();
                $this->message->cleanupTypingIndicators();
            }
        }

        socket_close($this->socket);
    }

    private function handleClient($client, $data) {
        $clientId = $this->getClientId($client);

        // Check if this is a WebSocket handshake
        if (!isset($this->clients[$clientId]['handshake'])) {
            $this->performHandshake($client, $data);
            return;
        }

        // Decode WebSocket frame
        $decoded = $this->decode($data);
        if ($decoded === false) {
            return;
        }

        // Parse JSON message
        $message = json_decode($decoded, true);
        if (!$message || !isset($message['type'])) {
            return;
        }

        try {
            switch ($message['type']) {
                case 'auth':
                    $this->handleAuth($client, $message);
                    break;

                case 'message':
                    $this->handleMessage($client, $message);
                    break;

                case 'typing':
                    $this->handleTyping($client, $message);
                    break;

                case 'read_receipt':
                    $this->handleReadReceipt($client, $message);
                    break;

                case 'status':
                    $this->handleStatus($client, $message);
                    break;

                // Audio/Video Call Signaling
                case 'call_initiate':
                    $this->handleCallInitiate($client, $message);
                    break;

                case 'call_answer':
                    $this->handleCallAnswer($client, $message);
                    break;

                case 'call_reject':
                    $this->handleCallReject($client, $message);
                    break;

                case 'call_end':
                    $this->handleCallEnd($client, $message);
                    break;

                case 'call_signal':
                    $this->handleCallSignal($client, $message);
                    break;

                case 'ping':
                    $this->send($client, json_encode(['type' => 'pong']));
                    break;

                default:
                    $this->send($client, json_encode([
                        'type' => 'error',
                        'message' => 'Unknown message type'
                    ]));
            }
        } catch (Exception $e) {
            $this->send($client, json_encode([
                'type' => 'error',
                'message' => $e->getMessage()
            ]));
        }
    }

    private function handleAuth($client, $message) {
        if (!isset($message['token'])) {
            throw new Exception('Missing token');
        }

        $userId = $this->user->verifyToken($message['token']);
        if (!$userId) {
            throw new Exception('Invalid token');
        }

        $clientId = $this->getClientId($client);

        // Store user session
        $sessionToken = $this->session->createSession($userId, $clientId);
        $this->clients[$clientId]['user_id'] = $userId;
        $this->clients[$clientId]['authenticated'] = true;
        $this->userSessions[$userId] = $client;

        // Update user status to online
        $this->user->updateStatus($userId, 'online');

        // Send success response
        $this->send($client, json_encode([
            'type' => 'auth_success',
            'user_id' => $userId,
            'session_token' => $sessionToken
        ]));

        echo "User {$userId} authenticated on connection {$clientId}\n";

        // Notify contacts that user is online
        $this->broadcastPresence($userId, 'online');
    }

    private function handleMessage($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];

        // Message should already be encrypted on client side
        $messageId = $this->message->sendMessage(
            $userId,
            $message['toUserId'],
            $message['encryptedContent'],
            $message['encryptedKey'],
            $message['nonce'],
            $message['signature'] ?? null,
            $message['messageType'] ?? 'text'
        );

        // Send confirmation to sender
        $this->send($client, json_encode([
            'type' => 'message_sent',
            'message_id' => $messageId,
            'timestamp' => date('Y-m-d H:i:s')
        ]));

        // Forward to recipient if online
        if (isset($this->userSessions[$message['toUserId']])) {
            $recipientClient = $this->userSessions[$message['toUserId']];
            $this->send($recipientClient, json_encode([
                'type' => 'message_received',
                'message_id' => $messageId,
                'from_user_id' => $userId,
                'encrypted_content' => $message['encryptedContent'],
                'encrypted_key' => $message['encryptedKey'],
                'nonce' => $message['nonce'],
                'signature' => $message['signature'] ?? null,
                'message_type' => $message['messageType'] ?? 'text',
                'timestamp' => date('Y-m-d H:i:s')
            ]));
        }
    }

    private function handleTyping($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $typingToUserId = $message['typingToUserId'];

        if ($message['isTyping']) {
            $this->message->setTypingIndicator($userId, $typingToUserId);
        } else {
            $this->message->clearTypingIndicator($userId, $typingToUserId);
        }

        // Notify recipient if online
        if (isset($this->userSessions[$typingToUserId])) {
            $recipientClient = $this->userSessions[$typingToUserId];
            $this->send($recipientClient, json_encode([
                'type' => 'typing_indicator',
                'user_id' => $userId,
                'is_typing' => $message['isTyping']
            ]));
        }
    }

    private function handleReadReceipt($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];

        if (isset($message['messageId'])) {
            $this->message->markAsRead($message['messageId'], $userId);
        } elseif (isset($message['contactId'])) {
            $this->message->markConversationAsRead($userId, $message['contactId']);
        }

        // Optionally notify sender
        if (isset($message['senderId']) && isset($this->userSessions[$message['senderId']])) {
            $senderClient = $this->userSessions[$message['senderId']];
            $this->send($senderClient, json_encode([
                'type' => 'read_receipt',
                'message_id' => $message['messageId'] ?? null,
                'read_by' => $userId
            ]));
        }
    }

    private function handleStatus($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $status = $message['status'] ?? 'online';

        $this->user->updateStatus($userId, $status);

        // Broadcast new status to contacts
        $this->broadcastPresence($userId, $status);
    }

    private function broadcastPresence($userId, $status) {
        $userData = $this->user->getUserById($userId);

        // Send to all connected users (or optionally, just contacts)
        foreach ($this->userSessions as $uid => $client) {
            if ($uid != $userId) {
                $this->send($client, json_encode([
                    'type' => 'presence',
                    'user_id' => $userId,
                    'username' => $userData['username'],
                    'status' => $status
                ]));
            }
        }
    }

    private function disconnect($client) {
        $clientId = $this->getClientId($client);

        if (isset($this->clients[$clientId]['user_id'])) {
            $userId = $this->clients[$clientId]['user_id'];

            // Update status to offline
            $this->user->updateStatus($userId, 'offline');

            // Remove session
            $this->session->deleteSessionByConnectionId($clientId);

            // Remove from user sessions
            unset($this->userSessions[$userId]);

            // Broadcast offline status
            $this->broadcastPresence($userId, 'offline');

            echo "User {$userId} disconnected\n";
        }

        // Remove client
        $key = array_search($client, $this->clients);
        if ($key !== false) {
            unset($this->clients[$key]);
        }
        unset($this->clients[$clientId]);

        @socket_close($client);
    }

    private function performHandshake($client, $data) {
        $lines = explode("\n", $data);
        $headers = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (strpos($line, ':') !== false) {
                list($key, $value) = explode(':', $line, 2);
                $headers[trim($key)] = trim($value);
            }
        }

        if (!isset($headers['Sec-WebSocket-Key'])) {
            socket_close($client);
            return;
        }

        $key = $headers['Sec-WebSocket-Key'];
        $acceptKey = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));

        $response = "HTTP/1.1 101 Switching Protocols\r\n";
        $response .= "Upgrade: websocket\r\n";
        $response .= "Connection: Upgrade\r\n";
        $response .= "Sec-WebSocket-Accept: {$acceptKey}\r\n\r\n";

        socket_write($client, $response, strlen($response));

        $clientId = $this->getClientId($client);
        $this->clients[$clientId] = ['resource' => $client, 'handshake' => true];

        echo "WebSocket handshake completed for {$clientId}\n";
    }

    private function send($client, $message) {
        $encoded = $this->encode($message);
        @socket_write($client, $encoded, strlen($encoded));
    }

    private function encode($message) {
        $length = strlen($message);
        $header = chr(129); // Text frame, FIN bit set

        if ($length <= 125) {
            $header .= chr($length);
        } elseif ($length <= 65535) {
            $header .= chr(126) . pack('n', $length);
        } else {
            $header .= chr(127) . pack('NN', 0, $length);
        }

        return $header . $message;
    }

    private function decode($data) {
        $length = ord($data[1]) & 127;
        $maskStart = 2;
        $dataStart = $maskStart + 4;

        if ($length == 126) {
            $maskStart = 4;
            $dataStart = 8;
        } elseif ($length == 127) {
            $maskStart = 10;
            $dataStart = 14;
        }

        $masks = substr($data, $maskStart, 4);
        $decoded = '';
        $dataLength = strlen($data);

        for ($i = $dataStart; $i < $dataLength; $i++) {
            $decoded .= $data[$i] ^ $masks[($i - $dataStart) % 4];
        }

        return $decoded;
    }

    private function getClientId($client) {
        return (int)$client;
    }

    /**
     * Audio Call Handlers
     */

    private function handleCallInitiate($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $calleeId = $message['calleeId'];
        $callType = $message['callType'] ?? 'audio';

        // Create call session
        $callId = $this->audioCall->initiateCall($userId, $calleeId, $callType);

        // Send confirmation to caller
        $this->send($client, json_encode([
            'type' => 'call_initiated',
            'call_id' => $callId
        ]));

        // Notify callee if online
        if (isset($this->userSessions[$calleeId])) {
            $calleeClient = $this->userSessions[$calleeId];
            $callerData = $this->user->getUserById($userId);

            $this->send($calleeClient, json_encode([
                'type' => 'incoming_call',
                'call_id' => $callId,
                'caller_id' => $userId,
                'caller_username' => $callerData['username'],
                'call_type' => $callType
            ]));

            // Mark as ringing
            $this->audioCall->setCallRinging($callId);
        }

        echo "Call initiated: {$userId} -> {$calleeId} (Call ID: {$callId})\n";
    }

    private function handleCallAnswer($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $callId = $message['callId'];

        // Answer the call
        $this->audioCall->answerCall($callId, $userId);

        // Get call details
        $call = $this->audioCall->getCallSession($callId);

        // Send confirmation to callee
        $this->send($client, json_encode([
            'type' => 'call_answered',
            'call_id' => $callId
        ]));

        // Notify caller if online
        if (isset($this->userSessions[$call['caller_id']])) {
            $callerClient = $this->userSessions[$call['caller_id']];

            $this->send($callerClient, json_encode([
                'type' => 'call_answered',
                'call_id' => $callId
            ]));
        }

        echo "Call answered: Call ID {$callId}\n";
    }

    private function handleCallReject($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $callId = $message['callId'];

        // Reject the call
        $this->audioCall->rejectCall($callId, $userId);

        // Get call details
        $call = $this->audioCall->getCallSession($callId);

        // Send confirmation to callee
        $this->send($client, json_encode([
            'type' => 'call_rejected',
            'call_id' => $callId
        ]));

        // Notify caller if online
        if (isset($this->userSessions[$call['caller_id']])) {
            $callerClient = $this->userSessions[$call['caller_id']];

            $this->send($callerClient, json_encode([
                'type' => 'call_rejected',
                'call_id' => $callId
            ]));
        }

        echo "Call rejected: Call ID {$callId}\n";
    }

    private function handleCallEnd($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $callId = $message['callId'];
        $endReason = $message['endReason'] ?? 'normal';

        // Get call details before ending
        $call = $this->audioCall->getCallSession($callId);

        // End the call
        $duration = $this->audioCall->endCall($callId, $userId, $endReason);

        // Determine the other party
        $otherUserId = ($call['caller_id'] == $userId) ? $call['callee_id'] : $call['caller_id'];

        // Send confirmation to initiator
        $this->send($client, json_encode([
            'type' => 'call_ended',
            'call_id' => $callId,
            'duration' => $duration
        ]));

        // Notify other party if online
        if (isset($this->userSessions[$otherUserId])) {
            $otherClient = $this->userSessions[$otherUserId];

            $this->send($otherClient, json_encode([
                'type' => 'call_ended',
                'call_id' => $callId,
                'duration' => $duration,
                'end_reason' => $endReason
            ]));
        }

        echo "Call ended: Call ID {$callId}, Duration: {$duration}s\n";
    }

    private function handleCallSignal($client, $message) {
        $clientId = $this->getClientId($client);

        if (!isset($this->clients[$clientId]['authenticated'])) {
            throw new Exception('Not authenticated');
        }

        $userId = $this->clients[$clientId]['user_id'];
        $callId = $message['callId'];
        $toUserId = $message['toUserId'];
        $signalType = $message['signalType'];
        $signalData = $message['signalData'];

        // Save signaling data
        $this->audioCall->saveSignalingData($callId, $userId, $toUserId, $signalType, $signalData);

        // Forward signal to recipient if online
        if (isset($this->userSessions[$toUserId])) {
            $recipientClient = $this->userSessions[$toUserId];

            $this->send($recipientClient, json_encode([
                'type' => 'call_signal',
                'call_id' => $callId,
                'from_user_id' => $userId,
                'signal_type' => $signalType,
                'signal_data' => $signalData
            ]));
        }
    }
}

// Start the server
$config = require __DIR__ . '/../config/config.php';
$server = new WebSocketServer(
    $config['websocket']['host'],
    $config['websocket']['port']
);
$server->start();
