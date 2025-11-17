<?php
/**
 * WebSocket Session Manager
 * Handles WebSocket session creation, validation, and cleanup
 */

require_once __DIR__ . '/Database.php';

class WebSocketSession {
    private $db;
    private $config;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->config = require __DIR__ . '/../config/config.php';
    }

    /**
     * Create new WebSocket session
     */
    public function createSession($userId, $connectionId) {
        $sessionToken = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + $this->config['security']['session_expiry']);

        // Invalidate old sessions for this user
        $this->db->delete('websocket_sessions', 'user_id = ?', [$userId]);

        // Create new session
        $this->db->insert('websocket_sessions', [
            'user_id' => $userId,
            'session_token' => $sessionToken,
            'connection_id' => $connectionId,
            'expires_at' => $expiresAt,
        ]);

        return $sessionToken;
    }

    /**
     * Validate session token
     */
    public function validateSession($sessionToken) {
        $session = $this->db->fetchOne(
            "SELECT * FROM websocket_sessions
             WHERE session_token = ? AND expires_at > NOW()",
            [$sessionToken]
        );

        if (!$session) {
            return false;
        }

        // Update last activity
        $this->db->update('websocket_sessions',
            ['last_activity' => date('Y-m-d H:i:s')],
            'session_token = :token',
            ['token' => $sessionToken]
        );

        return $session;
    }

    /**
     * Get session by connection ID
     */
    public function getSessionByConnectionId($connectionId) {
        return $this->db->fetchOne(
            "SELECT * FROM websocket_sessions WHERE connection_id = ?",
            [$connectionId]
        );
    }

    /**
     * Get session by user ID
     */
    public function getSessionByUserId($userId) {
        return $this->db->fetchOne(
            "SELECT * FROM websocket_sessions
             WHERE user_id = ? AND expires_at > NOW()",
            [$userId]
        );
    }

    /**
     * Update connection ID for session
     */
    public function updateConnectionId($sessionToken, $connectionId) {
        $this->db->update('websocket_sessions',
            ['connection_id' => $connectionId],
            'session_token = :token',
            ['token' => $sessionToken]
        );
    }

    /**
     * Delete session
     */
    public function deleteSession($sessionToken) {
        $this->db->delete('websocket_sessions', 'session_token = ?', [$sessionToken]);
    }

    /**
     * Delete session by connection ID
     */
    public function deleteSessionByConnectionId($connectionId) {
        $this->db->delete('websocket_sessions', 'connection_id = ?', [$connectionId]);
    }

    /**
     * Clean up expired sessions
     */
    public function cleanupExpiredSessions() {
        $this->db->query("DELETE FROM websocket_sessions WHERE expires_at < NOW()");
    }

    /**
     * Get all active sessions
     */
    public function getActiveSessions() {
        return $this->db->fetchAll(
            "SELECT ws.*, u.username
             FROM websocket_sessions ws
             JOIN users u ON ws.user_id = u.id
             WHERE ws.expires_at > NOW()"
        );
    }

    /**
     * Extend session expiry
     */
    public function extendSession($sessionToken) {
        $newExpiresAt = date('Y-m-d H:i:s', time() + $this->config['security']['session_expiry']);

        $this->db->update('websocket_sessions',
            ['expires_at' => $newExpiresAt],
            'session_token = :token',
            ['token' => $sessionToken]
        );
    }
}
