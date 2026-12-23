<?php

require_once '../config/config.php';

requireRole('user');

requireCsrfToken();

// -----------------------------------------------------------
// Resolve the employer record for the current user
// -----------------------------------------------------------
$employer = getEmployerForUserSession($pdo);

if (!$employer || $employer['status'] !== 'verified') {
    die('Access denied. No verified employer account is linked to this user.');
}

$alumniId = (int) ($_GET['alumni_id'] ?? $_POST['alumni_id'] ?? 0);

$selectedAlumni = null;
$selectedSurvey = null;
$existingFeedback = null;

$error = '';

// -----------------------------------------------------------
// Handle submission
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {

    $postedAlumniId = (int) ($_POST['alumni_id'] ?? $alumniId);
    $employmentStatus = $_POST['employment_status'] ?? '';

    if ($postedAlumniId <= 0) {
        $error = 'Please select an alumni.';
    } elseif (!in_array($employmentStatus, ['confirmed_employed', 'confirmed_not_employed', 'no_record'], true)) {
        $error = 'Please select a valid employment status.';
    } elseif (!isAlumniVisibleToEmployer($pdo, $employer, $postedAlumniId)) {
        $error = 'Access denied. This alumni is not linked to your company.';
    } else {
        $jobTitle = trim($_POST['job_title'] ?? '');
        $isAligned = isset($_POST['is_aligned_to_program']) ? 1 : null;

        if ($employmentStatus === 'confirmed_employed' && $isAligned === null) {
            $error = 'Please confirm whether the role is aligned with the degree.';
        }

        if ($error === '') {
            try {
                $pdo->beginTransaction();

                // Link the alumni survey to this employer (if not already linked)
                $stmt = $pdo->prepare("
                    UPDATE alumni_employment_surveys
                    SET employer_id = ?
                    WHERE alumni_id = ? AND employer_id IS NULL
                ");
                $stmt->execute([$employer['employer_id'], $postedAlumniId]);

                $existing = $pdo->prepare("
                    SELECT feedback_id
                    FROM employer_feedback
                    WHERE employer_id = ? AND alumni_id = ?
                    LIMIT 1
                ");
                $existing->execute([$employer['employer_id'], $postedAlumniId]);
                $existingFeedback = $existing->fetch();

                if ($existingFeedback) {
                    $stmt = $pdo->prepare("
                        UPDATE employer_feedback
                        SET employment_status = ?,
                            job_title = ?,
                            is_aligned_to_program = ?,
                            submitted_at = CURRENT_TIMESTAMP
                        WHERE feedback_id = ?
                    ");
                    $stmt->execute([
                        $employmentStatus,
                        $jobTitle !== '' ? $jobTitle : null,
                        $isAligned,
                        (int) $existingFeedback['feedback_id']
                    ]);
                    $action = 'update-employer-feedback';
                    $alertMessage = 'Employer feedback updated successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO employer_feedback (
                            employer_id,
                            alumni_id,
                            employment_status,
                            job_title,
                            is_aligned_to_program
                        ) VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $employer['employer_id'],
                        $postedAlumniId,
                        $employmentStatus,
                        $jobTitle !== '' ? $jobTitle : null,
                        $isAligned
                    ]);
                    $action = 'add-employer-feedback';
                    $alertMessage = 'Employer feedback submitted successfully.';
                }

                $pdo->commit();

                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, $action, 'success');
                $_SESSION['alert'] = $alertMessage;

                header("Location: index.php");
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Could not save feedback.';
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-employer-feedback', 'failed');
            }
        }
    }
}

// -----------------------------------------------------------
// Resolve the selected alumni (GET) or fetch it for the form
// -----------------------------------------------------------
if ($alumniId > 0) {

    // Security check: only alumni linked to this employer's company
    if (!isAlumniVisibleToEmployer($pdo, $employer, $alumniId)) {
        die('Access denied. This alumni is not linked to your company.');
    }

    $stmt = $pdo->prepare("SELECT * FROM alumni WHERE alumni_id = ?");
    $stmt->execute([$alumniId]);
    $selectedAlumni = $stmt->fetch();

    if (!$selectedAlumni) {
        die('Alumni not found.');
    }

    // Pre-fill with existing feedback
    $stmt = $pdo->prepare("
        SELECT *
        FROM employer_feedback
        WHERE employer_id = ? AND alumni_id = ?
        LIMIT 1
    ");
    $stmt->execute([$employer['employer_id'], $alumniId]);
    $existingFeedback = $stmt->fetch();

    // Latest survey for this alumni (for context)
    $stmt = $pdo->prepare("
        SELECT *
        FROM alumni_employment_surveys
        WHERE alumni_id = ?
        ORDER BY survey_year DESC
        LIMIT 1
    ");
    $stmt->execute([$alumniId]);
    $selectedSurvey = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Feedback</title>
</head>
<body>

    <form method="POST" action="../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Employer Feedback</h1>

    <nav>
        <a href="index.php">Back to Dashboard</a>
    </nav>

    <hr>

    <?php if ($error !== ''): ?>
        <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <?php if (!$selectedAlumni): ?>

        <h2>Alumni Linked to Your Company</h2>
        <?php
            $employerAlumni = getEmployerAlumni($pdo, $employer);
        ?>
        <?php if (empty($employerAlumni)): ?>
            <p>No alumni are registered with your company.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($employerAlumni as $a): ?>
                    <li>
                        <a href="feedback.php?alumni_id=<?= (int) $a['alumni_id'] ?>">
                            <?= htmlspecialchars(trim($a['first_name'] . ' ' . $a['last_name'])) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

    <?php else: ?>

        <h2>Feedback for <?= htmlspecialchars(trim($selectedAlumni['first_name'] . ' ' . $selectedAlumni['last_name'])) ?></h2>
        <p>
            Program: <?= htmlspecialchars($selectedAlumni['program_graduated'] ?? '—') ?><br>
            Self-reported company: <?= htmlspecialchars($selectedSurvey['company_name'] ?? '—') ?>
        </p>

        <form method="POST" action="feedback.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="alumni_id" value="<?= (int) $selectedAlumni['alumni_id'] ?>">

            <p>
                <label><strong>Employment Status</strong></label><br>
                <label>
                    <input type="radio" name="employment_status" value="confirmed_employed" required
                           <?= ($existingFeedback && $existingFeedback['employment_status'] === 'confirmed_employed') ? 'checked' : '' ?>>
                    Confirmed Employed
                </label><br>
                <label>
                    <input type="radio" name="employment_status" value="confirmed_not_employed"
                           <?= ($existingFeedback && $existingFeedback['employment_status'] === 'confirmed_not_employed') ? 'checked' : '' ?>>
                    Confirmed Not Employed
                </label><br>
                <label>
                    <input type="radio" name="employment_status" value="no_record"
                           <?= ($existingFeedback && $existingFeedback['employment_status'] === 'no_record') ? 'checked' : '' ?>>
                    No Record
                </label>
            </p>

            <p>
                <label><strong>Job Title / Role (reported by employer)</strong></label><br>
                <input type="text" name="job_title" maxlength="150" value="<?= htmlspecialchars($existingFeedback['job_title'] ?? '') ?>">
            </p>

            <p id="alignment-field" style="display:none;">
                <label>
                    <input type="checkbox" name="is_aligned_to_program" value="1"
                           <?= (!empty($existingFeedback['is_aligned_to_program'])) ? 'checked' : '' ?>>
                    Yes, the role is aligned with the alumni's degree
                </label>
            </p>

            <button type="submit">Save Feedback</button>
            <a href="index.php">Cancel</a>

            <script>
                const radios = document.querySelectorAll('input[name="employment_status"]');
                const alignmentField = document.getElementById('alignment-field');
                for (const radio of radios) {
                    radio.addEventListener('change', function () {
                        alignmentField.style.display =
                            (this.value === 'confirmed_employed') ? 'block' : 'none';
                    });
                }
            </script>

        </form>

    <?php endif; ?>

</body>
</html>
