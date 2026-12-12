CREATE TABLE IF NOT EXISTS alumni_employment_surveys (
    survey_id INT AUTO_INCREMENT PRIMARY KEY,
    alumni_id INT NOT NULL,
    survey_year YEAR NOT NULL,
    
    labor_force_status ENUM('employed', 'unemployed', 'not_in_labor_force') NOT NULL,
    
    employment_type ENUM('full_time', 'part_time', 'self_employed', 'contractual', 'unpaid_family_worker') NULL,
    wants_more_hours TINYINT(1) NULL,       -- 1 = Underemployed
    is_aligned_to_program TINYINT(1) NULL,  -- 1 = Job matches degree
    
    company_name VARCHAR(150) NULL,
    job_title VARCHAR(150) NULL,
    
    survey_submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    survey_submitted_by INT NULL,
    
    CONSTRAINT fk_survey_alumni FOREIGN KEY (alumni_id) REFERENCES alumni(alumni_id) ON DELETE CASCADE,
    CONSTRAINT fk_survey_user FOREIGN KEY (survey_submitted_by) REFERENCES users(user_id) ON DELETE SET NULL,
    
    UNIQUE KEY uniq_alumni_year (alumni_id, survey_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;