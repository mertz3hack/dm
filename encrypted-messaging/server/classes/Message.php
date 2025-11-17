<?php
/**
 * Message Management Class
 * Handles encrypted message storage and retrieval
 */

require_once __DIR__ . '/Database.php';

class Message {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Store encrypted message
     */
    public function sendMessage($fromUserId, $toUserId, $encryptedContent, $encryptedKey, $nonce, $signature = null, $messageType = 'text') {
        // Validate message type
        if (!in_array($messageType, ['text', 'file', 'system'])) {
            throw new Exception("Invalid message type");
        }

        // Insert message
        $messageId = $this->db->insert('messages', [
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'encrypted_content' => $encryptedContent,
            'encrypted_key' => $encryptedKey,
            'nonce' => $nonce,
            'signature' => $signature,
            'message_type' => $messageType,
        ]);

        return $messageId;
    }

    /**
     * Get conversation history between two users
     */
    public function getConversation($userId1, $userId2, $limit = 50, $offset = 0) {
        $sql = "SELECT m.*,
                       sender.username as sender_username,
                       sender.public_key_sign as sender_public_key_sign,
                       receiver.username as receiver_username
                FROM messages m
                JOIN users sender ON m.from_user_id = sender.id
                JOIN users receiver ON m.to_user_id = receiver.id
                WHERE ((m.from_user_id = ? AND m.to_user_id = ?)
                    OR (m.from_user_id = ? AND m.to_user_id = ?))
                AND NOT (m.deleted_by_sender = 1 AND m.from_user_id = ?)
                AND NOT (m.deleted_by_receiver = 1 AND m.to_user_id = ?)
                ORDER BY m.created_at DESC
                LIMIT ? OFFSET ?";

        return $this->db->fetchAll($sql, [
            $userId1, $userId2,
            $userId2, $userId1,
            $userId1, $userId1,
            $limit, $offset
        ]);
    }

    /**
     * Get recent conversations for a user
     */
    public function getRecentConversations($userId, $limit = 20) {
        $sql = "SELECT DISTINCT
                    CASE
                        WHEN m.from_user_id = ? THEN m.to_user_id
                        ELSE m.from_user_id
                    END as contact_id,
                    u.username as contact_username,
                    u.status as contact_status,
                    u.last_seen as contact_last_seen,
                    (SELECT encrypted_content FROM messages m2
                     WHERE (m2.from_user_id = ? AND m2.to_user_id = contact_id)
                        OR (m2.to_user_id = ? AND m2.from_user_id = contact_id)
                     ORDER BY m2.created_at DESC LIMIT 1) as last_message,
                    (SELECT created_at FROM messages m2
                     WHERE (m2.from_user_id = ? AND m2.to_user_id = contact_id)
                        OR (m2.to_user_id = ? AND m2.from_user_id = contact_id)
                     ORDER BY m2.created_at DESC LIMIT 1) as last_message_time,
                    (SELECT COUNT(*) FROM messages m2
                     WHERE m2.to_user_id = ? AND m2.from_user_id = contact_id
                     AND m2.read_at IS NULL) as unread_count
                FROM messages m
                JOIN users u ON u.id = CASE
                    WHEN m.from_user_id = ? THEN m.to_user_id
                    ELSE m.from_user_id
                END
                WHERE m.from_user_id = ? OR m.to_user_id = ?
                ORDER BY last_message_time DESC
                LIMIT ?";

        return $this->db->fetchAll($sql, [
            $userId, $userId, $userId, $userId, $userId,
            $userId, $userId, $userId, $userId, $limit
        ]);
    }

    /**
     * Mark message as read
     */
    public function markAsRead($messageId, $userId) {
        // Only the recipient can mark as read
        $this->db->query(
            "UPDATE messages SET read_at = CURRENT_TIMESTAMP
             WHERE id = ? AND to_user_id = ? AND read_at IS NULL",
            [$messageId, $userId]
        );
    }

    /**
     * Mark all messages in conversation as read
     */
    public function markConversationAsRead($userId, $contactId) {
        $this->db->query(
            "UPDATE messages SET read_at = CURRENT_TIMESTAMP
             WHERE to_user_id = ? AND from_user_id = ? AND read_at IS NULL",
            [$userId, $contactId]
        );
    }

    /**
     * Delete message (soft delete)
     */
    public function deleteMessage($messageId, $userId) {
        $message = $this->db->fetchOne(
            "SELECT from_user_id, to_user_id FROM messages WHERE id = ?",
            [$messageId]
        );

        if (!$message) {
            throw new Exception("Message not found");
        }

        // Mark as deleted by the appropriate party
        if ($message['from_user_id'] == $userId) {
            $this->db->update('messages',
                ['deleted_by_sender' => 1],
                'id = :id',
                ['id' => $messageId]
            );
        } elseif ($message['to_user_id'] == $userId) {
            $this->db->update('messages',
                ['deleted_by_receiver' => 1],
                'id = :id',
                ['id' => $messageId]
            );
        } else {
            throw new Exception("Unauthorized");
        }

        // If both parties deleted, remove from database (zero-trust principle)
        $updated = $this->db->fetchOne(
            "SELECT deleted_by_sender, deleted_by_receiver FROM messages WHERE id = ?",
            [$messageId]
        );

        if ($updated['deleted_by_sender'] && $updated['deleted_by_receiver']) {
            $this->db->delete('messages', 'id = ?', [$messageId]);
        }
    }

    /**
     * Get unread message count
     */
    public function getUnreadCount($userId) {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM messages
             WHERE to_user_id = ? AND read_at IS NULL",
            [$userId]
        );

        return $result['count'];
    }

    /**
     * Search messages (searches encrypted content, limited utility)
     */
    public function searchMessages($userId, $contactId, $query, $limit = 50) {
        // Note: This searches encrypted content, so it's only useful for
        // metadata search. Client-side search after decryption is preferred.
        $sql = "SELECT m.*, u.username as sender_username
                FROM messages m
                JOIN users u ON m.from_user_id = u.id
                WHERE ((m.from_user_id = ? AND m.to_user_id = ?)
                    OR (m.from_user_id = ? AND m.to_user_id = ?))
                AND m.encrypted_content LIKE ?
                ORDER BY m.created_at DESC
                LIMIT ?";

        return $this->db->fetchAll($sql, [
            $userId, $contactId,
            $contactId, $userId,
            '%' . $query . '%',
            $limit
        ]);
    }

    /**
     * Get typing status
     */
    public function getTypingStatus($userId) {
        return $this->db->fetchAll(
            "SELECT ti.user_id, u.username
             FROM typing_indicators ti
             JOIN users u ON ti.user_id = u.id
             WHERE ti.typing_to_user_id = ?
             AND ti.started_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)",
            [$userId]
        );
    }

    /**
     * Set typing indicator
     */
    public function setTypingIndicator($userId, $typingToUserId) {
        $this->db->query(
            "INSERT INTO typing_indicators (user_id, typing_to_user_id, started_at)
             VALUES (?, ?, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE started_at = CURRENT_TIMESTAMP",
            [$userId, $typingToUserId]
        );
    }

    /**
     * Clear typing indicator
     */
    public function clearTypingIndicator($userId, $typingToUserId) {
        $this->db->delete('typing_indicators',
            'user_id = ? AND typing_to_user_id = ?',
            [$userId, $typingToUserId]
        );
    }

    /**
     * Clean up old typing indicators
     */
    public function cleanupTypingIndicators() {
        $this->db->query(
            "DELETE FROM typing_indicators
             WHERE started_at < DATE_SUB(NOW(), INTERVAL 10 SECOND)"
        );
    }

    /**
     * Get message statistics for user
     */
    public function getMessageStats($userId) {
        $sent = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM messages WHERE from_user_id = ?",
            [$userId]
        );

        $received = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM messages WHERE to_user_id = ?",
            [$userId]
        );

        $unread = $this->getUnreadCount($userId);

        return [
            'sent' => $sent['count'],
            'received' => $received['count'],
            'unread' => $unread
        ];
    }
}
