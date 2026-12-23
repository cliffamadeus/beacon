<?php

// -----------------------------------------------------------
// Alumni tracer status: derived status + upsert helpers
//
// A row in alumni_tracer_status is scoped to one
// (alumni_id, survey_year). Hooks only stamp the row for
// the activity's year (survey year for survey submits,
// current year for profile edits), so presence of the two
// timestamps on that row is equivalent to "completed in
// that year".
// -----------------------------------------------------------

// Derived tracer status from the two activity timestamps.
// Both set -> responsive, exactly one -> partial, none -> non_responsive.
function computeTracerStatus($surveySubmittedAt, $profileUpdatedAt)
{
    $hasSurvey  = !empty($surveySubmittedAt);
    $hasProfile = !empty($profileUpdatedAt);

    if ($hasSurvey && $hasProfile) {
        return 'responsive';
    }

    if ($hasSurvey || $hasProfile) {
        return 'partial';
    }

    return 'non_responsive';
}

// Upsert the tracer row for one activity and return the
// previous/new status so callers can audit status changes.
// $activityType is 'survey' or 'profile'.
function upsertTracerActivity(PDO $pdo, int $alumniId, int $surveyYear, string $activityType, $actorUserId = null, $actorEmail = null)
{
    if ($surveyYear <= 0) {
        $surveyYear = (int) date('Y');
    }

    $stmt = $pdo->prepare("
        SELECT survey_submitted_at, profile_updated_at, tracer_status
        FROM alumni_tracer_status
        WHERE alumni_id = ? AND survey_year = ?
        LIMIT 1
    ");
    $stmt->execute([$alumniId, $surveyYear]);
    $existing = $stmt->fetch();

    $previousStatus = $existing ? $existing['tracer_status'] : null;
    $existingSurveyAt  = $existing['survey_submitted_at'] ?? null;
    $existingProfileAt = $existing['profile_updated_at'] ?? null;

    if ($activityType === 'survey') {
        $newStatus = computeTracerStatus(date('Y-m-d H:i:s'), $existingProfileAt);
        $stmt = $pdo->prepare("
            INSERT INTO alumni_tracer_status (
                alumni_id, survey_year, survey_submitted_at, profile_updated_at,
                last_activity_at, tracer_status
            ) VALUES (?, ?, NOW(), NULL, NOW(), ?)
            ON DUPLICATE KEY UPDATE
                survey_submitted_at = NOW(),
                last_activity_at = NOW(),
                tracer_status = ?
        ");
        $stmt->execute([$alumniId, $surveyYear, $newStatus, $newStatus]);
    } else {
        $newStatus = computeTracerStatus($existingSurveyAt, date('Y-m-d H:i:s'));
        $stmt = $pdo->prepare("
            INSERT INTO alumni_tracer_status (
                alumni_id, survey_year, survey_submitted_at, profile_updated_at,
                last_activity_at, tracer_status
            ) VALUES (?, ?, NULL, NOW(), NOW(), ?)
            ON DUPLICATE KEY UPDATE
                profile_updated_at = NOW(),
                last_activity_at = NOW(),
                tracer_status = ?
        ");
        $stmt->execute([$alumniId, $surveyYear, $newStatus, $newStatus]);
    }

    $changed = ($previousStatus !== $newStatus);

    // Record the status change in the activity log when an
    // actor is known. The surrounding submit/edit flows log
    // their own actions separately.
    if ($changed && $actorUserId !== null && function_exists('logActivity')) {
        logActivity($pdo, $actorUserId, $actorEmail, 'tracer-status-changed', 'success');
    }

    return [
        'alumni_id' => $alumniId,
        'survey_year' => $surveyYear,
        'previous_status' => $previousStatus,
        'tracer_status' => $newStatus,
        'changed' => $changed,
    ];
}

// Called after a successful employment survey save
// (alumni/survey.php and manager employment-survey.php).
function updateTracerOnSurveySubmission(PDO $pdo, int $alumniId, int $surveyYear, $actorUserId = null, $actorEmail = null)
{
    return upsertTracerActivity($pdo, $alumniId, $surveyYear, 'survey', $actorUserId, $actorEmail);
}

// Called after a successful alumni profile edit
// (manager alumni/view.php). Defaults to the current year,
// since profile edits are not tied to a survey year in the UI.
function updateTracerOnProfileUpdate(PDO $pdo, int $alumniId, ?int $surveyYear = null, $actorUserId = null, $actorEmail = null)
{
    return upsertTracerActivity($pdo, $alumniId, $surveyYear ?? (int) date('Y'), 'profile', $actorUserId, $actorEmail);
}

// Participation for a year: share of all alumni who have a
// tracer row for the year with a survey submission.
// Falls back to the surveys table if the tracer table does
// not exist yet (migration not applied), so dashboards
// keep working instead of failing on a missing table.
function getTracerParticipationRate(PDO $pdo, int $surveyYear)
{
    if ($surveyYear <= 0) {
        $surveyYear = (int) date('Y');
    }

    $total = (int) $pdo->query("SELECT COUNT(*) FROM alumni")->fetchColumn();
    $responded = 0;

    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT alumni_id)
            FROM alumni_tracer_status
            WHERE survey_year = ? AND survey_submitted_at IS NOT NULL
        ");
        $stmt->execute([$surveyYear]);
        $responded = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT alumni_id)
                FROM alumni_employment_surveys
                WHERE survey_year = ?
            ");
            $stmt->execute([$surveyYear]);
            $responded = (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $responded = 0;
        }
    }

    $rate = $total > 0 ? round(($responded / $total) * 100, 1) : 0;

    return [
        'survey_year' => $surveyYear,
        'total' => $total,
        'responded' => $responded,
        'rate' => $rate,
    ];
}

?>
