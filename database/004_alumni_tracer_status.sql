-- ============================================================
-- MIGRATION: alumni_tracer_status
-- Tracks per-year tracer participation for each alumni:
-- when they last submitted the employment survey and when
-- their alumni profile was last updated, plus a derived
-- status (responsive / partial / non_responsive).
--
-- Design notes:
--   * One row per (alumni_id, survey_year) so participation
--     can be reported historically per year. The year
--     dropdown on the tracer dashboard defaults to the
--     current year.
--   * Alumni without a row for a year default to
--     'non_responsive' in application code (LEFT JOIN).
--   * tracer_status is maintained in PHP on write
--     (see functions/tracer.php) so the rule can change
--     without a schema migration.
-- ============================================================

CREATE TABLE IF NOT EXISTS alumni_tracer_status (
    tracer_id           INT AUTO_INCREMENT PRIMARY KEY,

    alumni_id           INT NOT NULL,
    survey_year         YEAR NOT NULL,

    survey_submitted_at TIMESTAMP NULL DEFAULT NULL,
    profile_updated_at  TIMESTAMP NULL DEFAULT NULL,
    last_activity_at    TIMESTAMP NULL DEFAULT NULL,

    tracer_status       ENUM('responsive','non_responsive','partial')
                        NOT NULL DEFAULT 'non_responsive',

    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_tracer_alumni
        FOREIGN KEY (alumni_id) REFERENCES alumni(alumni_id)
        ON DELETE CASCADE,

    UNIQUE KEY uniq_tracer_alumni_year (alumni_id, survey_year),
    INDEX idx_tracer_year_status (survey_year, tracer_status),
    INDEX idx_tracer_last_activity (last_activity_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Backfill: alumni who already submitted a survey before this
-- table existed get a 'partial' row for that survey year
-- (survey known, profile update not known for that year).
-- profile_updated_at is intentionally not derived from
-- alumni_updated_at, which also changes on record creation.
-- ------------------------------------------------------------
INSERT IGNORE INTO alumni_tracer_status
    (alumni_id, survey_year, survey_submitted_at, last_activity_at, tracer_status)
SELECT
    alumni_id,
    survey_year,
    survey_submitted_at,
    survey_submitted_at,
    'partial'
FROM alumni_employment_surveys;
