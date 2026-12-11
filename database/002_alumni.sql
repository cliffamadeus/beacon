-- ============================================================
-- MIGRATION: alumni
-- Creates the alumni registry table and links it to users.
--
-- Design notes:
--   * alumni can exist standalone (no user account yet).
--     user_id is nullable so records can be seeded from the
--     registrar before an account is created.
--   * One user maps to at most one alumni record (unique user_id).
--   * A single account can be linked later via the manager /
--     registrar "claim" flow.
--   * `old_school_id` is the source system's stable identifier;
--     it is UNIQUE so re-imports are idempotent.
--   * Names are stored as separate columns (first/middle/last/
--     extension) to match registrar data, not a single full_name.
-- ============================================================

-- ------------------------------------------------------------
-- 1. Create the alumni table
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alumni (
    alumni_id              INT AUTO_INCREMENT PRIMARY KEY,

    -- Link to the optional user account (NULL = registry-only record)
    user_id                INT NULL,

    -- Source / registrar identifiers
    old_school_id          VARCHAR(50)  UNIQUE NOT NULL,

    -- Personal information
    first_name             VARCHAR(100) NOT NULL,
    middle_name            VARCHAR(100) NULL,
    last_name              VARCHAR(100) NOT NULL,
    name_extension         VARCHAR(20)  NULL,   -- e.g. Jr., Sr., III

    -- Contact
    email                  VARCHAR(254) NULL,

    -- Academic / board data
    board_resolution_no    VARCHAR(100) NULL,
    institute              VARCHAR(150) NULL,
    program_graduated      VARCHAR(150) NULL,

    -- Timestamps
    alumni_created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    alumni_updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_alumni_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    -- One user account can own at most one alumni record
    UNIQUE KEY uniq_alumni_user (user_id),

    -- Common lookup paths
    INDEX idx_alumni_name       (last_name, first_name),
    INDEX idx_alumni_email      (email),
    INDEX idx_alumni_institute  (institute),
    INDEX idx_alumni_program    (program_graduated)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;