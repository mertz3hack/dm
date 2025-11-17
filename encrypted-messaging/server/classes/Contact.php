<?php
/**
 * Contact Management Class
 * Handles contact relationships and blocking
 */

require_once __DIR__ . '/Database.php';

class Contact {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Send contact request
     */
    public function addContact($userId, $contactId) {
        if ($userId == $contactId) {
            throw new Exception("Cannot add yourself as contact");
        }

        // Check if contact exists
        $existing = $this->getContactRelation($userId, $contactId);

        if ($existing) {
            if ($existing['status'] == 'blocked') {
                throw new Exception("Cannot add blocked contact");
            }
            throw new Exception("Contact request already exists");
        }

        // Create contact request
        $this->db->insert('contacts', [
            'user_id' => $userId,
            'contact_id' => $contactId,
            'status' => 'pending',
        ]);

        return true;
    }

    /**
     * Accept contact request
     */
    public function acceptContact($userId, $contactId) {
        // Update the request where contactId is the requester
        $this->db->update('contacts',
            ['status' => 'accepted'],
            'user_id = :contact_id AND contact_id = :user_id AND status = :status',
            [
                'contact_id' => $contactId,
                'user_id' => $userId,
                'status' => 'pending'
            ]
        );

        // Create reciprocal accepted relationship
        $existing = $this->getContactRelation($userId, $contactId);
        if (!$existing) {
            $this->db->insert('contacts', [
                'user_id' => $userId,
                'contact_id' => $contactId,
                'status' => 'accepted',
            ]);
        } else {
            $this->db->update('contacts',
                ['status' => 'accepted'],
                'user_id = :user_id AND contact_id = :contact_id',
                [
                    'user_id' => $userId,
                    'contact_id' => $contactId
                ]
            );
        }

        return true;
    }

    /**
     * Reject/Remove contact
     */
    public function removeContact($userId, $contactId) {
        $this->db->delete('contacts',
            '(user_id = ? AND contact_id = ?) OR (user_id = ? AND contact_id = ?)',
            [$userId, $contactId, $contactId, $userId]
        );

        return true;
    }

    /**
     * Block contact
     */
    public function blockContact($userId, $contactId) {
        if ($userId == $contactId) {
            throw new Exception("Cannot block yourself");
        }

        // Remove existing contact relations
        $this->removeContact($userId, $contactId);

        // Create block relation
        $this->db->insert('contacts', [
            'user_id' => $userId,
            'contact_id' => $contactId,
            'status' => 'blocked',
        ]);

        return true;
    }

    /**
     * Unblock contact
     */
    public function unblockContact($userId, $contactId) {
        $this->db->delete('contacts',
            'user_id = ? AND contact_id = ? AND status = ?',
            [$userId, $contactId, 'blocked']
        );

        return true;
    }

    /**
     * Get contact list
     */
    public function getContacts($userId, $status = 'accepted') {
        $sql = "SELECT c.id, c.status, c.created_at,
                       u.id as contact_id,
                       u.username,
                       u.status as online_status,
                       u.last_seen,
                       u.public_key_encrypt,
                       u.public_key_sign
                FROM contacts c
                JOIN users u ON c.contact_id = u.id
                WHERE c.user_id = ? AND c.status = ?
                ORDER BY u.username ASC";

        return $this->db->fetchAll($sql, [$userId, $status]);
    }

    /**
     * Get pending contact requests (received)
     */
    public function getPendingRequests($userId) {
        $sql = "SELECT c.id, c.created_at,
                       u.id as requester_id,
                       u.username as requester_username
                FROM contacts c
                JOIN users u ON c.user_id = u.id
                WHERE c.contact_id = ? AND c.status = 'pending'
                ORDER BY c.created_at DESC";

        return $this->db->fetchAll($sql, [$userId]);
    }

    /**
     * Get sent contact requests
     */
    public function getSentRequests($userId) {
        $sql = "SELECT c.id, c.created_at,
                       u.id as contact_id,
                       u.username as contact_username
                FROM contacts c
                JOIN users u ON c.contact_id = u.id
                WHERE c.user_id = ? AND c.status = 'pending'
                ORDER BY c.created_at DESC";

        return $this->db->fetchAll($sql, [$userId]);
    }

    /**
     * Get blocked contacts
     */
    public function getBlockedContacts($userId) {
        return $this->getContacts($userId, 'blocked');
    }

    /**
     * Check if users are contacts
     */
    public function areContacts($userId, $contactId) {
        $relation = $this->getContactRelation($userId, $contactId);
        return $relation && $relation['status'] == 'accepted';
    }

    /**
     * Check if user is blocked
     */
    public function isBlocked($userId, $contactId) {
        $relation = $this->db->fetchOne(
            "SELECT * FROM contacts
             WHERE user_id = ? AND contact_id = ? AND status = 'blocked'",
            [$contactId, $userId]  // Check if contactId blocked userId
        );

        return $relation !== false;
    }

    /**
     * Get contact relation between two users
     */
    private function getContactRelation($userId, $contactId) {
        return $this->db->fetchOne(
            "SELECT * FROM contacts WHERE user_id = ? AND contact_id = ?",
            [$userId, $contactId]
        );
    }

    /**
     * Get contact count
     */
    public function getContactCount($userId, $status = 'accepted') {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM contacts
             WHERE user_id = ? AND status = ?",
            [$userId, $status]
        );

        return $result['count'];
    }
}
