-- Audio Calls Module - Database Schema Extension
-- This schema adds audio calling capabilities to the encrypted messaging platform
-- Can be used standalone or integrated with the main messaging system

USE encrypted_messaging;

-- Call sessions table
CREATE TABLE IF NOT EXISTS call_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caller_id INT UNSIGNED NOT NULL,
    callee_id INT UNSIGNED NOT NULL,
    call_type ENUM('audio', 'video') DEFAULT 'audio',
    status ENUM('calling', 'ringing', 'active', 'ended', 'missed', 'rejected', 'failed') DEFAULT 'calling',
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    answered_at TIMESTAMP NULL,
    ended_at TIMESTAMP NULL,
    duration INT UNSIGNED DEFAULT 0, -- Duration in seconds
    end_reason ENUM('normal', 'busy', 'declined', 'timeout', 'error', 'network_failure') NULL,
    FOREIGN KEY (caller_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (callee_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_caller (caller_id, started_at),
    INDEX idx_callee (callee_id, started_at),
    INDEX idx_status (status),
    INDEX idx_started (started_at)
) ENGINE=InnoDB;

-- WebRTC signaling data (temporary, for establishing peer connections)
CREATE TABLE IF NOT EXISTS call_signaling (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    call_session_id BIGINT UNSIGNED NOT NULL,
    from_user_id INT UNSIGNED NOT NULL,
    to_user_id INT UNSIGNED NOT NULL,
    signal_type ENUM('offer', 'answer', 'ice_candidate', 'renegotiate') NOT NULL,
    signal_data TEXT NOT NULL, -- JSON data for WebRTC signaling
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (call_session_id) REFERENCES call_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_call (call_session_id),
    INDEX idx_to_user (to_user_id, processed)
) ENGINE=InnoDB;

-- Call quality metrics (optional, for monitoring)
CREATE TABLE IF NOT EXISTS call_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    call_session_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    metric_type VARCHAR(50) NOT NULL, -- e.g., 'audio_level', 'packet_loss', 'jitter', 'bitrate'
    metric_value DECIMAL(10, 2),
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (call_session_id) REFERENCES call_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_call (call_session_id),
    INDEX idx_recorded (recorded_at)
) ENGINE=InnoDB;

-- Call preferences and settings per user
CREATE TABLE IF NOT EXISTS call_settings (
    user_id INT UNSIGNED PRIMARY KEY,
    auto_answer BOOLEAN DEFAULT FALSE,
    call_notifications BOOLEAN DEFAULT TRUE,
    ringtone VARCHAR(255),
    audio_input_device VARCHAR(255),
    audio_output_device VARCHAR(255),
    enable_echo_cancellation BOOLEAN DEFAULT TRUE,
    enable_noise_suppression BOOLEAN DEFAULT TRUE,
    enable_auto_gain_control BOOLEAN DEFAULT TRUE,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Blocked callers
CREATE TABLE IF NOT EXISTS call_blocks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    blocked_user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (blocked_user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_block (user_id, blocked_user_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- STUN/TURN server configuration (optional, for NAT traversal)
CREATE TABLE IF NOT EXISTS ice_servers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    server_type ENUM('stun', 'turn') NOT NULL,
    url VARCHAR(255) NOT NULL,
    username VARCHAR(255),
    credential VARCHAR(255),
    priority INT DEFAULT 0,
    active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Insert default STUN servers (Google's public STUN servers)
INSERT INTO ice_servers (server_type, url, active) VALUES
('stun', 'stun:stun.l.google.com:19302', TRUE),
('stun', 'stun:stun1.l.google.com:19302', TRUE);

-- Create default call settings for existing users
INSERT INTO call_settings (user_id)
SELECT id FROM users
WHERE id NOT IN (SELECT user_id FROM call_settings);
