<?php
/**
 * Encrypted File Handler Class
 * Handles encrypted file upload, storage, and retrieval
 */

require_once __DIR__ . '/Database.php';

class FileHandler {
    private $db;
    private $config;
    private $maxFileSize;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->config = require __DIR__ . '/../config/config.php';
        $this->maxFileSize = $this->config['files']['max_size'];
    }

    /**
     * Store encrypted file
     */
    public function storeFile($messageId, $encryptedFilename, $encryptedData, $nonce, $mimeType = null) {
        // Validate file size
        $fileSize = strlen($encryptedData);
        if ($fileSize > $this->maxFileSize) {
            throw new Exception("File size exceeds maximum allowed size of " .
                              ($this->maxFileSize / 1024 / 1024) . "MB");
        }

        // Calculate hash for integrity
        $fileHash = hash('sha256', $encryptedData);

        // Store in database
        $fileId = $this->db->insert('files', [
            'message_id' => $messageId,
            'encrypted_filename' => $encryptedFilename,
            'file_hash' => $fileHash,
            'encrypted_data' => $encryptedData,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
            'nonce' => $nonce,
        ]);

        return [
            'file_id' => $fileId,
            'file_hash' => $fileHash,
            'file_size' => $fileSize
        ];
    }

    /**
     * Retrieve encrypted file
     */
    public function getFile($fileId, $userId) {
        // Get file with message ownership check
        $sql = "SELECT f.*, m.from_user_id, m.to_user_id
                FROM files f
                JOIN messages m ON f.message_id = m.id
                WHERE f.id = ?";

        $file = $this->db->fetchOne($sql, [$fileId]);

        if (!$file) {
            throw new Exception("File not found");
        }

        // Verify user has access to this file
        if ($file['from_user_id'] != $userId && $file['to_user_id'] != $userId) {
            throw new Exception("Unauthorized access to file");
        }

        return $file;
    }

    /**
     * Get files for a message
     */
    public function getMessageFiles($messageId, $userId) {
        // Verify user has access to the message
        $message = $this->db->fetchOne(
            "SELECT from_user_id, to_user_id FROM messages WHERE id = ?",
            [$messageId]
        );

        if (!$message) {
            throw new Exception("Message not found");
        }

        if ($message['from_user_id'] != $userId && $message['to_user_id'] != $userId) {
            throw new Exception("Unauthorized");
        }

        // Get files
        return $this->db->fetchAll(
            "SELECT id, message_id, encrypted_filename, file_hash, file_size, mime_type, nonce, created_at
             FROM files WHERE message_id = ?",
            [$messageId]
        );
    }

    /**
     * Delete file
     */
    public function deleteFile($fileId, $userId) {
        $file = $this->getFile($fileId, $userId);

        // Delete from database
        $this->db->delete('files', 'id = ?', [$fileId]);

        return true;
    }

    /**
     * Verify file integrity
     */
    public function verifyFileIntegrity($fileId) {
        $file = $this->db->fetchOne(
            "SELECT encrypted_data, file_hash FROM files WHERE id = ?",
            [$fileId]
        );

        if (!$file) {
            return false;
        }

        $currentHash = hash('sha256', $file['encrypted_data']);
        return hash_equals($file['file_hash'], $currentHash);
    }

    /**
     * Get storage statistics for user
     */
    public function getUserStorageStats($userId) {
        $sql = "SELECT
                    COUNT(f.id) as file_count,
                    SUM(f.file_size) as total_size
                FROM files f
                JOIN messages m ON f.message_id = m.id
                WHERE m.from_user_id = ? OR m.to_user_id = ?";

        $result = $this->db->fetchOne($sql, [$userId, $userId]);

        return [
            'file_count' => $result['file_count'] ?? 0,
            'total_size' => $result['total_size'] ?? 0,
            'max_file_size' => $this->maxFileSize
        ];
    }

    /**
     * Clean up orphaned files (files without messages)
     */
    public function cleanupOrphanedFiles() {
        $this->db->query(
            "DELETE FROM files WHERE message_id NOT IN (SELECT id FROM messages)"
        );
    }

    /**
     * Validate MIME type
     */
    public function isAllowedMimeType($mimeType) {
        if (empty($this->config['files']['allowed_types'])) {
            return true; // No restrictions
        }

        return in_array($mimeType, $this->config['files']['allowed_types']);
    }
}
