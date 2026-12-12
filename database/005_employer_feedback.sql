-- ============================================================
-- MIGRATION: employer_feedback
-- Employer verification of alumni employment data.
-- ============================================================

CREATE TABLE IF NOT EXISTS employer_feedback (
    feedback_id     INT AUTO_INCREMENT PRIMARY KEY,

    employer_id    INT NOT NULL,
    alumni_id      INT NOT NULL,

    employment_status ENUM('confirmed_employed', 'confirmed_not_employed', 'no_record') NOT NULL,

    job_title           VARCHAR(150) NULL,
    is_aligned_to_program TINYINT(1) NULL,

    submitted_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_feedback_employer
        FOREIGN KEY (employer_id) REFERENCES employers(employer_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_feedback_alumni
        FOREIGN KEY (alumni_id) REFERENCES alumni(alumni_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    INDEX idx_feedback_employer (employer_id),
    INDEX idx_feedback_alumni (alumni_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
