<?php

// Employer helpers

// Fetch the employer record linked to a user account (NULL if none)
function getEmployerByUserId(PDO $pdo, int $userId)
{
    $stmt = $pdo->prepare("
        SELECT *
        FROM employers
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);

    $row = $stmt->fetch();

    return $row ?: null;
}

// Fetch the employer record for the current session user (NULL if none)
function getEmployerForUserSession(PDO $pdo)
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    return getEmployerByUserId($pdo, (int) $_SESSION['user_id']);
}

// List the alumni registered with the employer's company.
// Security: only alumni whose survey company_name matches the
// employer's company_name (or that were linked via employer_id).
function getEmployerAlumni(PDO $pdo, array $employer)
{
    $stmt = $pdo->prepare("
        SELECT DISTINCT
            a.alumni_id,
            a.first_name,
            a.middle_name,
            a.last_name,
            a.name_extension,
            a.old_school_id,
            a.program_graduated,
            s.survey_id,
            s.survey_year,
            s.labor_force_status,
            s.company_name,
            s.job_title
        FROM alumni a
        JOIN alumni_employment_surveys s
            ON s.alumni_id = a.alumni_id
        WHERE s.company_name = ?
           OR s.employer_id = ?
        ORDER BY a.last_name ASC, a.first_name ASC
    ");
    $stmt->execute([$employer['company_name'], $employer['employer_id']]);

    return $stmt->fetchAll();
}

// Check whether the given alumni may be seen / feedbacked
// by the employer (company_name match or employer_id link).
function isAlumniVisibleToEmployer(PDO $pdo, array $employer, int $alumniId): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM alumni_employment_surveys s
        WHERE s.alumni_id = ?
          AND (s.company_name = ? OR s.employer_id = ?)
        LIMIT 1
    ");
    $stmt->execute([$alumniId, $employer['company_name'], $employer['employer_id']]);

    return (bool) $stmt->fetchColumn();
}
