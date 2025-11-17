-- Encrypted Zero-Trust Messaging Platform - Database Schema
-- All messages and files are encrypted client-side before storage

CREATE DATABASE IF NOT EXISTS encrypted_messaging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE encrypted_messaging;

-- Users table
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    public_key_sign TEXT NOT NULL,  -- Ed25519 public key for signing
    public_key_encrypt TEXT NOT NULL,  -- X25519 public key for encryption
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    status ENUM('online', 'offline', 'away') DEFAULT 'offline',
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- Messages table (stores encrypted messages)
CREATE TABLE messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_user_id INT UNSIGNED NOT NULL,
    to_user_id INT UNSIGNED NOT NULL,
    encrypted_content MEDIUMTEXT NOT NULL,  -- Encrypted message content
    encrypted_key TEXT NOT NULL,  -- Encrypted symmetric key
    nonce VARCHAR(48) NOT NULL,  -- Nonce for encryption
    signature TEXT,  -- Message signature for verification
    message_type ENUM('text', 'file', 'system') DEFAULT 'text',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    deleted_by_sender BOOLEAN DEFAULT FALSE,
    deleted_by_receiver BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_conversation (from_user_id, to_user_id, created_at),
    INDEX idx_receiver (to_user_id, read_at),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Contacts/Connections table
CREATE TABLE contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'accepted', 'blocked') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (contact_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_contact (user_id, contact_id),
    INDEX idx_user_status (user_id, status)
) ENGINE=InnoDB;

-- Encrypted file attachments
CREATE TABLE files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    encrypted_filename VARCHAR(255) NOT NULL,  -- Original filename encrypted
    file_hash VARCHAR(64) NOT NULL,  -- SHA-256 hash for integrity
    encrypted_data LONGBLOB NOT NULL,  -- Encrypted file data (max ~4GB, limited to 30MB by application)
    file_size INT UNSIGNED NOT NULL,  -- Size in bytes
    mime_type VARCHAR(100),
    nonce VARCHAR(48) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    INDEX idx_message (message_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- WebSocket sessions for real-time presence
CREATE TABLE websocket_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    session_token VARCHAR(64) UNIQUE NOT NULL,
    connection_id VARCHAR(64),  -- Internal WebSocket connection ID
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_token (session_token),
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB;

-- Typing indicators (temporary, cleared periodically)
CREATE TABLE typing_indicators (
    user_id INT UNSIGNED NOT NULL,
    typing_to_user_id INT UNSIGNED NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, typing_to_user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (typing_to_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_recipient (typing_to_user_id)
) ENGINE=InnoDB;

-- Key rotation history (for forward secrecy)
CREATE TABLE key_rotation_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    old_public_key_encrypt TEXT NOT NULL,
    new_public_key_encrypt TEXT NOT NULL,
    rotated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- Audit log for security events
CREATE TABLE audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED,
    event_type VARCHAR(50) NOT NULL,  -- login, logout, key_rotation, etc.
    ip_address VARCHAR(45),
    user_agent TEXT,
    metadata JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_event (event_type),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Notification preferences
CREATE TABLE notification_settings (
    user_id INT UNSIGNED PRIMARY KEY,
    message_notifications BOOLEAN DEFAULT TRUE,
    sound_enabled BOOLEAN DEFAULT TRUE,
    desktop_notifications BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
