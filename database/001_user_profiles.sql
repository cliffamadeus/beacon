-- ============================================================
-- Schema: Beacon (profiles)
-- ============================================================

CREATE TABLE IF NOT EXISTS profiles (
    profile_id          INT AUTO_INCREMENT PRIMARY KEY,
    profile_key         VARCHAR(50)  UNIQUE NOT NULL,
    profile_label       VARCHAR(100) NOT NULL,
    profile_description VARCHAR(255) NULL,
    profile_is_active   TINYINT(1) NOT NULL DEFAULT 1,
    profile_created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    profile_updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                                     ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS user_profiles (
    user_profile_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_id           INT NOT NULL,
    profile_id        INT NOT NULL,
    assigned_by       INT NULL,                                -- was NOT NULL
    assigned_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    revoked_at        TIMESTAMP NULL,
    assignment_status ENUM('active','revoked') NOT NULL DEFAULT 'active',

    -- Only active rows collide; revoked rows have NULL marker
    active_marker TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN assignment_status = 'active' THEN 1 ELSE NULL END
        ) STORED,

    CONSTRAINT fk_user_profiles_user
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_user_profiles_profile
        FOREIGN KEY (profile_id) REFERENCES profiles(profile_id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_profiles_assigned_by
        FOREIGN KEY (assigned_by) REFERENCES users(user_id) ON DELETE SET NULL,

    UNIQUE KEY uniq_active_user_profile (user_id, profile_id, active_marker),
    INDEX idx_user_profiles_user (user_id, assignment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Seed profiles
-- ------------------------------------------------------------
INSERT IGNORE INTO profiles
    (profile_key, profile_label, profile_description)
VALUES
    ('registrar_office',      'Registrar Office',
     'Verifies and seeds alumni data with board resolution code'),
    ('alumni_affairs_staff',  'Alumni Affairs staff',
     'Data processor for the verified and seed alumni data from the registrar'),
    ('alumni',                'alumni',
     'Primary stakeholder of the alumni office.');