<?php
require_once '../config/config.php';

requireRole('user'); 
requireCsrfToken();

// -----------------------------------------------------------
// Verify user is an alumni and get their alumni_id
// -----------------------------------------------------------
$stmt = $pdo->prepare("
    SELECT a.alumni_id, a.first_name, a.program_graduated 
    FROM alumni a
    JOIN user_profiles up ON up.user_id = a.user_id
    JOIN profiles p ON p.profile_id = up.profile_id
    WHERE a.user_id = ? 
      AND p.profile_key = 'alumni' 
      AND up.assignment_status = 'active'
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$alumni = $stmt->fetch();

if (!$alumni) {
    die("Access denied. Only verified alumni can access this survey.");
}

$alumniId = (int) $alumni['alumni_id'];
$currentYear = date('Y');
$message = '';
$error = '';
$isUnlocked = false;

// -----------------------------------------------------------
// Check if a survey already exists for this year
// -----------------------------------------------------------
$stmt = $pdo->prepare("SELECT * FROM alumni_employment_surveys WHERE alumni_id = ? AND survey_year = ?");
$stmt->execute([$alumniId, $currentYear]);
$existingSurvey = $stmt->fetch();

// If no survey exists, or session flag is set, the form is unlocked
if (!$existingSurvey || isset($_SESSION['unlock_survey_' . $currentYear])) {
    $isUnlocked = true;
}

// -----------------------------------------------------------
// Handle Password Verification (Unlock Form)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'unlock') {
    
    $password = $_POST['current_password'] ?? '';

    if ($password === '') {
        $error = 'Password is required to unlock the survey.';
    } else {
        // Verify password
        $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ? LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
        $hash = $stmt->fetchColumn();

        if ($hash && password_verify($password, $hash)) {
            $_SESSION['unlock_survey_' . $currentYear] = true;
            $isUnlocked = true;
            $message = 'Survey unlocked. You can now edit your responses.';
        } else {
            $error = 'Incorrect password. Survey remains locked.';
            logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'unlock-survey-failed', 'failed');
        }
    }
}

// -----------------------------------------------------------
// Handle Survey Submission (Save)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    
    // Safety check: ensure they are allowed to save
    if (!$isUnlocked) {
        $error = 'You must unlock the survey to make changes.';
    } else {
        $laborForceStatus = $_POST['labor_force_status'] ?? '';
        
        $employmentType = $_POST['employment_type'] ?? null;
        $wantsMoreHours = isset($_POST['wants_more_hours']) ? 1 : null;
        $isAligned      = isset($_POST['is_aligned_to_program']) ? 1 : null;
        
        $companyName = trim($_POST['company_name'] ?? '');
        $jobTitle    = trim($_POST['job_title'] ?? '');

        if (!in_array($laborForceStatus, ['employed', 'unemployed', 'not_in_labor_force'])) {
            $error = 'Please select a valid labor force status.';
        } else {
            try {
                $pdo->beginTransaction();

                if ($existingSurvey) {
                    // Update
                    $stmt = $pdo->prepare("
                        UPDATE alumni_employment_surveys SET
                            labor_force_status = ?,
                            employment_type = ?,
                            wants_more_hours = ?,
                            is_aligned_to_program = ?,
                            company_name = ?,
                            job_title = ?,
                            survey_submitted_at = CURRENT_TIMESTAMP,
                            survey_submitted_by = ?
                        WHERE survey_id = ?
                    ");
                    $stmt->execute([
                        $laborForceStatus,
                        $laborForceStatus === 'employed' ? $employmentType : null,
                        $laborForceStatus === 'employed' ? $wantsMoreHours : null,
                        $laborForceStatus === 'employed' ? $isAligned : null,
                        $laborForceStatus === 'employed' ? ($companyName ?: null) : null,
                        $laborForceStatus === 'employed' ? ($jobTitle ?: null) : null,
                        $_SESSION['user_id'],
                        $existingSurvey['survey_id']
                    ]);
                    $message = 'Your employment survey has been updated and locked.';
                } else {
                    // Insert
                    $stmt = $pdo->prepare("
                        INSERT INTO alumni_employment_surveys (
                            alumni_id, survey_year, labor_force_status, 
                            employment_type, wants_more_hours, is_aligned_to_program, 
                            company_name, job_title, survey_submitted_by
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $alumniId,
                        $currentYear,
                        $laborForceStatus,
                        $laborForceStatus === 'employed' ? $employmentType : null,
                        $laborForceStatus === 'employed' ? $wantsMoreHours : null,
                        $laborForceStatus === 'employed' ? $isAligned : null,
                        $laborForceStatus === 'employed' ? ($companyName ?: null) : null,
                        $laborForceStatus === 'employed' ? ($jobTitle ?: null) : null,
                        $_SESSION['user_id']
                    ]);
                    $message = 'Thank you! Your employment survey has been submitted and locked.';
                }

                // Record tracer participation for this year
                updateTracerOnSurveySubmission($pdo, $alumniId, $currentYear, $_SESSION['user_id'], $_SESSION['user_email'] ?? null);

                $pdo->commit();
                
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'submit-employment-survey', 'success');

                // LOCK the survey again after saving
                unset($_SESSION['unlock_survey_' . $currentYear]);
                $isUnlocked = false;

                // Refresh data
                $stmt = $pdo->prepare("SELECT * FROM alumni_employment_surveys WHERE alumni_id = ? AND survey_year = ?");
                $stmt->execute([$alumniId, $currentYear]);
                $existingSurvey = $stmt->fetch();

            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Failed to save survey. Please try again.';
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'submit-employment-survey', 'failed');
            }
        }
    }
}

// Pre-fill variables
$valStatus   = $existingSurvey['labor_force_status'] ?? '';
$valType     = $existingSurvey['employment_type'] ?? '';
$valHours    = $existingSurvey['wants_more_hours'] ?? false;
$valAligned  = $existingSurvey['is_aligned_to_program'] ?? false;
$valCompany  = $existingSurvey['company_name'] ?? '';
$valTitle    = $existingSurvey['job_title'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employment Survey - <?= $currentYear ?></title>
    <style>
        .conditional-field { display: none; margin-top: 15px; padding: 15px; border-left: 4px solid #007bff; background: #f8f9fa; }
        .form-group { margin-bottom: 15px; }
        .msg-success { color: green; font-weight: bold; }
        .msg-error { color: red; font-weight: bold; }
        
        .locked-view { background: #f8f9fa; border: 1px solid #ddd; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .locked-view table { width: 100%; max-width: 600px; border-collapse: collapse; }
        .locked-view th, .locked-view td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; }
        .locked-view th { width: 40%; color: #555; }
    </style>
</head>
<body>

    <form method="POST" action="../../auth/signout.php" style="float: right;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Alumni Employment Survey</h1>
    <p><a href="index.php">&larr; Back</a></p>

    <hr>

    <?php if ($message): ?>
        <p class="msg-success"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <p class="msg-error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <!-- ============================= -->
    <!-- LOCKED VIEW                   -->
    <!-- ============================= -->
    <?php if ($existingSurvey && !$isUnlocked): ?>

        <h2>Your Survey for <?= $currentYear ?> (Locked)</h2>
        <p>Your responses have been recorded. To make changes, you must unlock the survey.</p>

        <div class="locked-view">
            <table>
                <tr>
                    <th>Labor Force Status</th>
                    <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $existingSurvey['labor_force_status']))) ?></td>
                </tr>
                <?php if ($existingSurvey['labor_force_status'] === 'employed'): ?>
                    <tr>
                        <th>Employment Type</th>
                        <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $existingSurvey['employment_type']))) ?></td>
                    </tr>
                    <tr>
                        <th>Company</th>
                        <td><?= htmlspecialchars($existingSurvey['company_name'] ?: '—') ?></td>
                    </tr>
                    <tr>
                        <th>Job Title</th>
                        <td><?= htmlspecialchars($existingSurvey['job_title'] ?: '—') ?></td>
                    </tr>
                    <tr>
                        <th>Aligned to Program</th>
                        <td><?= $existingSurvey['is_aligned_to_program'] ? 'Yes' : 'No' ?></td>
                    </tr>
                    <tr>
                        <th>Seeking More Hours</th>
                        <td><?= $existingSurvey['wants_more_hours'] ? 'Yes' : 'No' ?></td>
                    </tr>
                <?php endif; ?>
                <tr>
                    <th>Last Submitted</th>
                    <td><?= htmlspecialchars(date('M d, Y h:i A', strtotime($existingSurvey['survey_submitted_at']))) ?></td>
                </tr>
            </table>
        </div>

        <h3>Unlock to Edit</h3>
        <p>Please enter your account password to make changes.</p>
        
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="unlock">
            
            <p>
                <label>Password</label><br>
                <input type="password" name="current_password" required autocomplete="current-password">
            </p>
            <button type="submit">Unlock Survey</button>
        </form>

    <!-- ============================= -->
    <!-- EDIT FORM (UNLOCKED)          -->
    <!-- ============================= -->
    <?php else: ?>

        <h2><?= $existingSurvey ? "Update Survey for {$currentYear}" : "Submit Survey for {$currentYear}" ?></h2>
        
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="save">

            <!-- 1. Labor Force Status -->
            <div class="form-group">
                <label><strong>1. What is your primary labor force status?</strong></label><br>
                <label>
                    <input type="radio" name="labor_force_status" value="employed" required 
                           <?= $valStatus === 'employed' ? 'checked' : '' ?> onclick="toggleEmployedFields(true)">
                    Employed (including self-employed)
                </label><br>
                
                <label>
                    <input type="radio" name="labor_force_status" value="unemployed" 
                           <?= $valStatus === 'unemployed' ? 'checked' : '' ?> onclick="toggleEmployedFields(false)">
                    Unemployed (actively looking for work)
                </label><br>
                
                <label>
                    <input type="radio" name="labor_force_status" value="not_in_labor_force" 
                           <?= $valStatus === 'not_in_labor_force' ? 'checked' : '' ?> onclick="toggleEmployedFields(false)">
                    Not in Labor Force (e.g., full-time student, homemaker, not looking)
                </label>
            </div>

            <!-- 2. Conditional Fields (Only if Employed) -->
            <div id="employed-details" class="conditional-field" style="<?= $valStatus === 'employed' ? 'display:block;' : '' ?>">
                <div class="form-group">
                    <label><strong>2. What is your employment type?</strong></label><br>
                    <select name="employment_type">
                        <option value="">-- Select --</option>
                        <option value="full_time" <?= $valType === 'full_time' ? 'selected' : '' ?>>Full Time</option>
                        <option value="part_time" <?= $valType === 'part_time' ? 'selected' : '' ?>>Part Time</option>
                        <option value="self_employed" <?= $valType === 'self_employed' ? 'selected' : '' ?>>Self-Employed / Business Owner</option>
                        <option value="contractual" <?= $valType === 'contractual' ? 'selected' : '' ?>>Contractual / Project-based</option>
                        <option value="unpaid_family_worker" <?= $valType === 'unpaid_family_worker' ? 'selected' : '' ?>>Unpaid Family Worker</option>
                    </select>
                </div>

                <div class="form-group">
                    <label><strong>3. Company / Organization Name (Optional)</strong></label><br>
                    <input type="text" name="company_name" value="<?= htmlspecialchars($valCompany) ?>" maxlength="150" placeholder="e.g. Acme Corp, Freelance">
                </div>

                <div class="form-group">
                    <label><strong>4. Job Title / Role (Optional)</strong></label><br>
                    <input type="text" name="job_title" value="<?= htmlspecialchars($valTitle) ?>" maxlength="150" placeholder="e.g. Civil Engineer, Graphic Designer">
                </div>

                <div class="form-group">
                    <label><strong>5. Is this job related to your college degree?</strong></label><br>
                    <label>
                        <input type="checkbox" name="is_aligned_to_program" value="1" <?= $valAligned ? 'checked' : '' ?>>
                        Yes, my current job is aligned with my program (<?= htmlspecialchars($alumni['program_graduated']) ?>)
                    </label>
                </div>

                <div class="form-group">
                    <label><strong>6. Are you looking for additional hours of work or another job?</strong></label><br>
                    <label>
                        <input type="checkbox" name="wants_more_hours" value="1" <?= $valHours ? 'checked' : '' ?>>
                        Yes, I want more hours/additional jobs (Underemployed)
                    </label>
                </div>
            </div>

            <button type="submit">Save and Lock Survey</button>
        </form>

    <?php endif; ?>

    <script>
        function toggleEmployedFields(isEmployed) {
            const container = document.getElementById('employed-details');
            if (isEmployed) {
                container.style.display = 'block';
            } else {
                container.style.display = 'none';
                container.querySelector('select').value = '';
                container.querySelectorAll('input[type="text"]').forEach(i => i.value = '');
                container.querySelectorAll('input[type="checkbox"]').forEach(c => c.checked = false);
            }
        }
    </script>

</body>
</html>