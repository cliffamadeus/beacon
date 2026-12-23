-- ============================================================
-- MIGRATION: employers
-- Employer registry. Employers are created by an
-- Admin/Manager and are given a user account (user_id NULL
-- means the account is created later).
-- ============================================================

CREATE TABLE IF NOT EXISTS employers (
    employer_id     INT AUTO_INCREMENT PRIMARY KEY,

    company_name    VARCHAR(150) NOT NULL,
    contact_person  VARCHAR(100) NULL,
    email           VARCHAR(254) NOT NULL UNIQUE,

    user_id         INT NULL,

    status          ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',

    employer_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    employer_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_employers_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    INDEX idx_employers_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
