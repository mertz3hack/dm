<?php
/**
 * User Management Class
 * Handles user authentication, registration, and profile management
 */

require_once __DIR__ . '/Database.php';

class User {
    private $db;
    private $config;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->config = require __DIR__ . '/../config/config.php';
    }

    /**
     * Register a new user with public keys
     */
    public function register($username, $email, $password, $publicKeySign, $publicKeyEncrypt) {
        // Validate input
        if (!$this->validateUsername($username)) {
            throw new Exception("Invalid username format");
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email format");
        }

        if (strlen($password) < 8) {
            throw new Exception("Password must be at least 8 characters");
        }

        // Check if user exists
        if ($this->getUserByUsername($username)) {
            throw new Exception("Username already exists");
        }

        if ($this->getUserByEmail($email)) {
            throw new Exception("Email already exists");
        }

        // Hash password
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);

        // Insert user
        $userId = $this->db->insert('users', [
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'public_key_sign' => $publicKeySign,
            'public_key_encrypt' => $publicKeyEncrypt,
        ]);

        // Create default notification settings
        $this->db->insert('notification_settings', [
            'user_id' => $userId,
        ]);

        // Log registration
        $this->logAuditEvent($userId, 'registration', $_SERVER['REMOTE_ADDR'] ?? null);

        return $userId;
    }

    /**
     * Authenticate user and return JWT token
     */
    public function login($username, $password) {
        $user = $this->getUserByUsername($username);

        if (!$user) {
            throw new Exception("Invalid credentials");
        }

        if (!password_verify($password, $user['password_hash'])) {
            throw new Exception("Invalid credentials");
        }

        // Generate JWT token
        $token = $this->generateJWT($user['id']);

        // Update last seen
        $this->updateLastSeen($user['id']);

        // Log login
        $this->logAuditEvent($user['id'], 'login', $_SERVER['REMOTE_ADDR'] ?? null);

        return [
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'public_key_sign' => $user['public_key_sign'],
                'public_key_encrypt' => $user['public_key_encrypt'],
            ]
        ];
    }

    /**
     * Verify JWT token and return user ID
     */
    public function verifyToken($token) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new Exception("Invalid token format");
        }

        list($header, $payload, $signature) = $parts;

        // Verify signature
        $validSignature = hash_hmac(
            'sha256',
            $header . '.' . $payload,
            $this->config['security']['jwt_secret'],
            true
        );

        if (!hash_equals(base64_decode(strtr($signature, '-_', '+/')), $validSignature)) {
            throw new Exception("Invalid token signature");
        }

        // Decode payload
        $payloadData = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);

        // Check expiration
        if ($payloadData['exp'] < time()) {
            throw new Exception("Token expired");
        }

        return $payloadData['user_id'];
    }

    /**
     * Get user by ID
     */
    public function getUserById($userId) {
        return $this->db->fetchOne(
            "SELECT id, username, email, public_key_sign, public_key_encrypt, status, last_seen
             FROM users WHERE id = ?",
            [$userId]
        );
    }

    /**
     * Get user by username
     */
    public function getUserByUsername($username) {
        return $this->db->fetchOne(
            "SELECT * FROM users WHERE username = ?",
            [$username]
        );
    }

    /**
     * Get user by email
     */
    public function getUserByEmail($email) {
        return $this->db->fetchOne(
            "SELECT * FROM users WHERE email = ?",
            [$email]
        );
    }

    /**
     * Search users by username pattern
     */
    public function searchUsers($query, $currentUserId, $limit = 20) {
        return $this->db->fetchAll(
            "SELECT id, username, status, last_seen
             FROM users
             WHERE username LIKE ? AND id != ?
             LIMIT ?",
            ['%' . $query . '%', $currentUserId, $limit]
        );
    }

    /**
     * Update user status (online/offline/away)
     */
    public function updateStatus($userId, $status) {
        if (!in_array($status, ['online', 'offline', 'away'])) {
            throw new Exception("Invalid status");
        }

        $this->db->update('users',
            ['status' => $status],
            'id = :id',
            ['id' => $userId]
        );
    }

    /**
     * Update last seen timestamp
     */
    public function updateLastSeen($userId) {
        $this->db->query(
            "UPDATE users SET last_seen = CURRENT_TIMESTAMP WHERE id = ?",
            [$userId]
        );
    }

    /**
     * Rotate encryption keys
     */
    public function rotateEncryptionKey($userId, $newPublicKeyEncrypt) {
        $user = $this->getUserById($userId);

        // Store old key in history
        $this->db->insert('key_rotation_history', [
            'user_id' => $userId,
            'old_public_key_encrypt' => $user['public_key_encrypt'],
            'new_public_key_encrypt' => $newPublicKeyEncrypt,
        ]);

        // Update current key
        $this->db->update('users',
            ['public_key_encrypt' => $newPublicKeyEncrypt],
            'id = :id',
            ['id' => $userId]
        );

        $this->logAuditEvent($userId, 'key_rotation');
    }

    /**
     * Generate JWT token
     */
    private function generateJWT($userId) {
        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode([
            'user_id' => $userId,
            'iat' => time(),
            'exp' => time() + $this->config['security']['jwt_expiry']
        ]);

        $base64Header = strtr(base64_encode($header), '+/', '-_');
        $base64Payload = strtr(base64_encode($payload), '+/', '-_');

        $signature = hash_hmac(
            'sha256',
            $base64Header . '.' . $base64Payload,
            $this->config['security']['jwt_secret'],
            true
        );

        $base64Signature = strtr(base64_encode($signature), '+/', '-_');

        return $base64Header . '.' . $base64Payload . '.' . $base64Signature;
    }

    /**
     * Validate username format
     */
    private function validateUsername($username) {
        return preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username);
    }

    /**
     * Log audit event
     */
    private function logAuditEvent($userId, $eventType, $ipAddress = null) {
        $this->db->insert('audit_log', [
            'user_id' => $userId,
            'event_type' => $eventType,
            'ip_address' => $ipAddress,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);
    }
}
