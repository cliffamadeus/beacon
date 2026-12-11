-- ============================================================
-- Schema: Blitz
-- Engine: InnoDB
-- Charset: utf8mb4
-- ============================================================


-- ============================================================
-- TABLE: users
-- Stores all accounts (local and OAuth).
-- ============================================================

CREATE TABLE IF NOT EXISTS users (
    user_id             INT AUTO_INCREMENT PRIMARY KEY,

    user_email          VARCHAR(50)  UNIQUE NOT NULL,
    user_username       VARCHAR(20)  UNIQUE NOT NULL,
    user_password       VARCHAR(255) NOT NULL,
    user_google_id      VARCHAR(255) UNIQUE NULL,

    user_role           ENUM('admin', 'manager', 'user') NOT NULL DEFAULT 'user',
    user_auth_provider  ENUM('local', 'google')          NOT NULL DEFAULT 'local',
    user_avatar_url     VARCHAR(255) NULL,

    -- Verification flag: 0 = unverified, 1 = verified
    user_verified       TINYINT(1) NOT NULL DEFAULT 0,

    user_created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                                    ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- COLUMN: user_must_change_password
-- Set to 1 when an account is created with a temporary password
-- (e.g. the manager's "Add Team Member" flow).
--
-- loginUser() returns 'must_change_password' when this is 1,
-- and the login page redirects to /auth/change-password.php.
-- The flag is cleared when the user saves a new password.
-- ============================================================

ALTER TABLE users
    ADD COLUMN user_must_change_password TINYINT(1) NOT NULL DEFAULT 0
    AFTER user_verified;


-- ============================================================
-- TABLE: activity_logs
-- Audit trail for user actions (create, update, delete, etc.).
-- ============================================================

CREATE TABLE IF NOT EXISTS activity_logs (
    activity_log_id         INT AUTO_INCREMENT PRIMARY KEY,

    user_id                 VARCHAR(50),
    user_email              VARCHAR(50),
    activity_log_action     VARCHAR(50) NOT NULL,
    activity_log_status     ENUM('success', 'failed') DEFAULT 'success',

    -- Client context
    activity_log_ip_address VARCHAR(45),
    activity_log_user_agent VARCHAR(255),

    activity_log_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: user_sessions
-- Tracks login sessions and their durations.
-- ============================================================

CREATE TABLE IF NOT EXISTS user_sessions (
    session_id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id          INT NOT NULL,
    session_start    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    session_end      DATETIME DEFAULT NULL,
    session_duration INT      DEFAULT NULL,

    CONSTRAINT fk_user_sessions_user_id
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- TABLE: password_reset_requests
-- Pending / resolved password reset tickets.
--
-- reset_pending_marker is a generated column used to enforce
-- "at most one pending request per user" via a unique index.
-- ============================================================

CREATE TABLE IF NOT EXISTS password_reset_requests (
    reset_request_id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id                    INT NOT NULL,
    reset_request_status       ENUM('pending', 'done') NOT NULL DEFAULT 'pending',
    reset_request_created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reset_request_resolved_at  TIMESTAMP NULL,
    reset_request_resolved_by  INT NULL,

    reset_pending_marker TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN reset_request_status = 'pending' THEN 1 ELSE NULL END
        ) STORED,

    CONSTRAINT fk_reset_request_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_reset_request_admin
        FOREIGN KEY (reset_request_resolved_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL,

    UNIQUE KEY uniq_pending_per_user (user_id, reset_pending_marker)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- SEED DATA: default accounts
-- Password for all seed accounts: "password" (bcrypt hash below).
-- Marked verified so they are not locked out on first login.
-- ============================================================

INSERT IGNORE INTO users
(
    user_email,
    user_username,
    user_password,
    user_role,
    user_verified
)
VALUES
(
    'admin@example.com',
    'admin',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'admin',
    1
),
(
    'manager@example.com',
    'manager',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'manager',
    1
),
(
    'user@example.com',
    'user',
    '$2y$10$HNfhClczEWBxcFuJwP53iu2Y75Tba7IEtmX8vX.1tp0dZ5EVt9CbO',
    'user',
    1
);