<?php
/**
 * Audio Call Management Class
 * Handles audio call sessions, signaling, and call history
 * Standalone module that can work independently of messaging
 */

require_once __DIR__ . '/Database.php';

class AudioCall {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Initiate a call
     */
    public function initiateCall($callerId, $calleeId, $callType = 'audio') {
        // Validate call type
        if (!in_array($callType, ['audio', 'video'])) {
            throw new Exception("Invalid call type");
        }

        // Check if caller is blocked
        if ($this->isBlocked($calleeId, $callerId)) {
            throw new Exception("Cannot call this user");
        }

        // Check if callee is already in a call
        if ($this->isUserInCall($calleeId)) {
            throw new Exception("User is busy");
        }

        // Check if caller is already in a call
        if ($this->isUserInCall($callerId)) {
            throw new Exception("You are already in a call");
        }

        // Create call session
        $callId = $this->db->insert('call_sessions', [
            'caller_id' => $callerId,
            'callee_id' => $calleeId,
            'call_type' => $callType,
            'status' => 'calling'
        ]);

        return $callId;
    }

    /**
     * Answer a call
     */
    public function answerCall($callId, $userId) {
        $call = $this->getCallSession($callId);

        if (!$call) {
            throw new Exception("Call not found");
        }

        // Verify user is the callee
        if ($call['callee_id'] != $userId) {
            throw new Exception("Unauthorized");
        }

        // Verify call is still ringing
        if (!in_array($call['status'], ['calling', 'ringing'])) {
            throw new Exception("Call is no longer available");
        }

        // Update call status
        $this->db->update('call_sessions',
            [
                'status' => 'active',
                'answered_at' => date('Y-m-d H:i:s')
            ],
            'id = :id',
            ['id' => $callId]
        );

        return true;
    }

    /**
     * Reject a call
     */
    public function rejectCall($callId, $userId) {
        $call = $this->getCallSession($callId);

        if (!$call) {
            throw new Exception("Call not found");
        }

        // Verify user is the callee
        if ($call['callee_id'] != $userId) {
            throw new Exception("Unauthorized");
        }

        // Update call status
        $this->db->update('call_sessions',
            [
                'status' => 'rejected',
                'ended_at' => date('Y-m-d H:i:s'),
                'end_reason' => 'declined'
            ],
            'id = :id',
            ['id' => $callId]
        );

        return true;
    }

    /**
     * End a call
     */
    public function endCall($callId, $userId, $endReason = 'normal') {
        $call = $this->getCallSession($callId);

        if (!$call) {
            throw new Exception("Call not found");
        }

        // Verify user is part of the call
        if ($call['caller_id'] != $userId && $call['callee_id'] != $userId) {
            throw new Exception("Unauthorized");
        }

        // Calculate duration if call was active
        $duration = 0;
        if ($call['answered_at']) {
            $duration = strtotime('now') - strtotime($call['answered_at']);
        }

        // Update call status
        $this->db->update('call_sessions',
            [
                'status' => 'ended',
                'ended_at' => date('Y-m-d H:i:s'),
                'duration' => $duration,
                'end_reason' => $endReason
            ],
            'id = :id',
            ['id' => $callId]
        );

        return $duration;
    }

    /**
     * Mark call as ringing (callee's device is ringing)
     */
    public function setCallRinging($callId) {
        $this->db->update('call_sessions',
            ['status' => 'ringing'],
            'id = :id AND status = :status',
            ['id' => $callId, 'status' => 'calling']
        );
    }

    /**
     * Mark call as missed (timeout)
     */
    public function markCallMissed($callId) {
        $this->db->update('call_sessions',
            [
                'status' => 'missed',
                'ended_at' => date('Y-m-d H:i:s'),
                'end_reason' => 'timeout'
            ],
            'id = :id',
            ['id' => $callId]
        );
    }

    /**
     * Get call session
     */
    public function getCallSession($callId) {
        return $this->db->fetchOne(
            "SELECT * FROM call_sessions WHERE id = ?",
            [$callId]
        );
    }

    /**
     * Get active call for user
     */
    public function getActiveCall($userId) {
        return $this->db->fetchOne(
            "SELECT * FROM call_sessions
             WHERE (caller_id = ? OR callee_id = ?)
             AND status IN ('calling', 'ringing', 'active')
             ORDER BY started_at DESC LIMIT 1",
            [$userId, $userId]
        );
    }

    /**
     * Check if user is in a call
     */
    public function isUserInCall($userId) {
        $call = $this->getActiveCall($userId);
        return $call !== false;
    }

    /**
     * Get call history for user
     */
    public function getCallHistory($userId, $limit = 50, $offset = 0) {
        $sql = "SELECT cs.*,
                       caller.username as caller_username,
                       callee.username as callee_username,
                       CASE
                           WHEN cs.caller_id = ? THEN 'outgoing'
                           ELSE 'incoming'
                       END as direction
                FROM call_sessions cs
                JOIN users caller ON cs.caller_id = caller.id
                JOIN users callee ON cs.callee_id = callee.id
                WHERE cs.caller_id = ? OR cs.callee_id = ?
                ORDER BY cs.started_at DESC
                LIMIT ? OFFSET ?";

        return $this->db->fetchAll($sql, [$userId, $userId, $userId, $limit, $offset]);
    }

    /**
     * Get call statistics
     */
    public function getCallStats($userId) {
        $stats = $this->db->fetchOne(
            "SELECT
                COUNT(*) as total_calls,
                SUM(CASE WHEN caller_id = ? THEN 1 ELSE 0 END) as outgoing_calls,
                SUM(CASE WHEN callee_id = ? THEN 1 ELSE 0 END) as incoming_calls,
                SUM(CASE WHEN status = 'ended' AND duration > 0 THEN 1 ELSE 0 END) as answered_calls,
                SUM(CASE WHEN status = 'missed' AND callee_id = ? THEN 1 ELSE 0 END) as missed_calls,
                SUM(duration) as total_duration
             FROM call_sessions
             WHERE caller_id = ? OR callee_id = ?",
            [$userId, $userId, $userId, $userId, $userId]
        );

        return $stats;
    }

    /**
     * Save WebRTC signaling data
     */
    public function saveSignalingData($callId, $fromUserId, $toUserId, $signalType, $signalData) {
        // Validate signal type
        if (!in_array($signalType, ['offer', 'answer', 'ice_candidate', 'renegotiate'])) {
            throw new Exception("Invalid signal type");
        }

        // Store signaling data
        $this->db->insert('call_signaling', [
            'call_session_id' => $callId,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'signal_type' => $signalType,
            'signal_data' => json_encode($signalData)
        ]);
    }

    /**
     * Get pending signaling data for user
     */
    public function getPendingSignals($userId, $callId = null) {
        if ($callId) {
            $signals = $this->db->fetchAll(
                "SELECT * FROM call_signaling
                 WHERE to_user_id = ? AND call_session_id = ? AND processed = FALSE
                 ORDER BY created_at ASC",
                [$userId, $callId]
            );
        } else {
            $signals = $this->db->fetchAll(
                "SELECT * FROM call_signaling
                 WHERE to_user_id = ? AND processed = FALSE
                 ORDER BY created_at ASC",
                [$userId]
            );
        }

        // Mark as processed
        if (!empty($signals)) {
            $ids = array_map(function($s) { return $s['id']; }, $signals);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $this->db->query(
                "UPDATE call_signaling SET processed = TRUE WHERE id IN ($placeholders)",
                $ids
            );
        }

        // Decode signal data
        foreach ($signals as &$signal) {
            $signal['signal_data'] = json_decode($signal['signal_data'], true);
        }

        return $signals;
    }

    /**
     * Clean up old signaling data
     */
    public function cleanupSignalingData() {
        // Delete signaling data older than 1 hour
        $this->db->query(
            "DELETE FROM call_signaling
             WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
    }

    /**
     * Save call quality metric
     */
    public function saveCallMetric($callId, $userId, $metricType, $metricValue) {
        $this->db->insert('call_metrics', [
            'call_session_id' => $callId,
            'user_id' => $userId,
            'metric_type' => $metricType,
            'metric_value' => $metricValue
        ]);
    }

    /**
     * Get call quality metrics
     */
    public function getCallMetrics($callId) {
        return $this->db->fetchAll(
            "SELECT * FROM call_metrics WHERE call_session_id = ? ORDER BY recorded_at ASC",
            [$callId]
        );
    }

    /**
     * Get user call settings
     */
    public function getUserSettings($userId) {
        $settings = $this->db->fetchOne(
            "SELECT * FROM call_settings WHERE user_id = ?",
            [$userId]
        );

        if (!$settings) {
            // Create default settings
            $this->db->insert('call_settings', ['user_id' => $userId]);
            $settings = $this->getUserSettings($userId);
        }

        return $settings;
    }

    /**
     * Update user call settings
     */
    public function updateUserSettings($userId, $settings) {
        $allowedFields = [
            'auto_answer', 'call_notifications', 'ringtone',
            'audio_input_device', 'audio_output_device',
            'enable_echo_cancellation', 'enable_noise_suppression',
            'enable_auto_gain_control'
        ];

        $updateData = [];
        foreach ($settings as $key => $value) {
            if (in_array($key, $allowedFields)) {
                $updateData[$key] = $value;
            }
        }

        if (empty($updateData)) {
            return false;
        }

        $this->db->update('call_settings',
            $updateData,
            'user_id = :user_id',
            ['user_id' => $userId]
        );

        return true;
    }

    /**
     * Block caller
     */
    public function blockCaller($userId, $blockedUserId) {
        try {
            $this->db->insert('call_blocks', [
                'user_id' => $userId,
                'blocked_user_id' => $blockedUserId
            ]);
            return true;
        } catch (Exception $e) {
            // Already blocked
            return false;
        }
    }

    /**
     * Unblock caller
     */
    public function unblockCaller($userId, $blockedUserId) {
        $this->db->delete('call_blocks',
            'user_id = ? AND blocked_user_id = ?',
            [$userId, $blockedUserId]
        );
    }

    /**
     * Check if caller is blocked
     */
    public function isBlocked($userId, $callerId) {
        $block = $this->db->fetchOne(
            "SELECT * FROM call_blocks WHERE user_id = ? AND blocked_user_id = ?",
            [$userId, $callerId]
        );
        return $block !== false;
    }

    /**
     * Get blocked callers
     */
    public function getBlockedCallers($userId) {
        return $this->db->fetchAll(
            "SELECT cb.*, u.username as blocked_username
             FROM call_blocks cb
             JOIN users u ON cb.blocked_user_id = u.id
             WHERE cb.user_id = ?",
            [$userId]
        );
    }

    /**
     * Get ICE servers configuration
     */
    public function getICEServers() {
        $servers = $this->db->fetchAll(
            "SELECT * FROM ice_servers WHERE active = TRUE ORDER BY priority DESC"
        );

        $iceServers = [];
        foreach ($servers as $server) {
            $config = ['urls' => $server['url']];

            if ($server['username']) {
                $config['username'] = $server['username'];
            }
            if ($server['credential']) {
                $config['credential'] = $server['credential'];
            }

            $iceServers[] = $config;
        }

        return $iceServers;
    }

    /**
     * Add ICE server
     */
    public function addICEServer($serverType, $url, $username = null, $credential = null, $priority = 0) {
        return $this->db->insert('ice_servers', [
            'server_type' => $serverType,
            'url' => $url,
            'username' => $username,
            'credential' => $credential,
            'priority' => $priority
        ]);
    }

    /**
     * Delete old call sessions (cleanup)
     */
    public function cleanupOldCalls($daysOld = 90) {
        $this->db->query(
            "DELETE FROM call_sessions
             WHERE started_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$daysOld]
        );
    }
}
