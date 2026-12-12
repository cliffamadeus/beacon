-- ============================================================
-- MIGRATION: alumni_employment_surveys.employer_id
-- Links a survey to the employer that reported the
-- company / job title, so employers can be matched to
-- their alumni without relying only on company_name.
-- ============================================================

ALTER TABLE alumni_employment_surveys
    ADD COLUMN employer_id INT NULL AFTER company_name;

ALTER TABLE alumni_employment_surveys
    ADD CONSTRAINT fk_survey_employer
        FOREIGN KEY (employer_id) REFERENCES employers(employer_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE;

CREATE INDEX idx_survey_employer ON alumni_employment_surveys (employer_id);
