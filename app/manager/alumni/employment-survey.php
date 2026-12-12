<?php
require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$section = $_GET['section'] ?? 'list';
$action  = $_GET['action']  ?? '';
$currentYear = date('Y');

// -----------------------------------------------------------
// Handle Form Submission (Add / Edit)
// -----------------------------------------------------------
if ($section === 'edit' && $action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $alumniId = (int) ($_POST['alumni_id'] ?? 0);
    $surveyId = (int) ($_POST['survey_id'] ?? 0);
    $surveyYear = (int) ($_POST['survey_year'] ?? $currentYear);
    
    $laborForceStatus = $_POST['labor_force_status'] ?? '';
    $employmentType   = $_POST['employment_type'] ?? null;
    $wantsMoreHours   = isset($_POST['wants_more_hours']) ? 1 : null;
    $isAligned        = isset($_POST['is_aligned_to_program']) ? 1 : null;
    $companyName      = trim($_POST['company_name'] ?? '');
    $jobTitle         = trim($_POST['job_title'] ?? '');

    if ($alumniId <= 0 || !in_array($laborForceStatus, ['employed', 'unemployed', 'not_in_labor_force'])) {
        $_SESSION['alert'] = 'Invalid submission.';
        header("Location: employment-survey.php?section=list");
        exit;
    }

    try {
        $pdo->beginTransaction();

        if ($surveyId > 0) {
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
                $surveyId
            ]);
            $_SESSION['alert'] = 'Employment survey updated successfully.';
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
                $surveyYear,
                $laborForceStatus,
                $laborForceStatus === 'employed' ? $employmentType : null,
                $laborForceStatus === 'employed' ? $wantsMoreHours : null,
                $laborForceStatus === 'employed' ? $isAligned : null,
                $laborForceStatus === 'employed' ? ($companyName ?: null) : null,
                $laborForceStatus === 'employed' ? ($jobTitle ?: null) : null,
                $_SESSION['user_id']
            ]);
            $_SESSION['alert'] = 'Employment survey created successfully.';
        }

        // Record tracer participation for the submitted survey year
        updateTracerOnSurveySubmission($pdo, $alumniId, $surveyYear, $_SESSION['user_id'], $_SESSION['user_email'] ?? null);

        $pdo->commit();
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'manage-employment-survey', 'success');
        
        header("Location: employment-survey.php?section=view&id={$alumniId}&year={$surveyYear}");
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['alert'] = 'Failed to save survey.';
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'manage-employment-survey', 'failed');
        header("Location: employment-survey.php?section=edit&id={$alumniId}&year={$surveyYear}");
        exit;
    }
}

// -----------------------------------------------------------
// Fetch Data for List & View
// -----------------------------------------------------------
$filterYear = (int) ($_GET['year'] ?? $currentYear);
$alumniList = [];
$selectedAlumni = null;
$selectedSurvey = null;
$surveyHistory = [];

if ($section === 'list') {
    // Fetch all alumni and LEFT JOIN their survey for the selected year
    $stmt = $pdo->prepare("
        SELECT 
            a.alumni_id, a.first_name, a.middle_name, a.last_name, a.name_extension, 
            a.program_graduated, a.old_school_id,
            s.survey_id, s.labor_force_status, s.employment_type, s.is_aligned_to_program, s.wants_more_hours
        FROM alumni a
        LEFT JOIN alumni_employment_surveys s 
            ON s.alumni_id = a.alumni_id AND s.survey_year = ?
        ORDER BY a.last_name ASC, a.first_name ASC
    ");
    $stmt->execute([$filterYear]);
    $alumniList = $stmt->fetchAll();
}

if ($section === 'view' || $section === 'edit') {
    $alumniId = (int) ($_GET['id'] ?? 0);
    
    // Fetch Alumni Info
    $stmt = $pdo->prepare("SELECT * FROM alumni WHERE alumni_id = ?");
    $stmt->execute([$alumniId]);
    $selectedAlumni = $stmt->fetch();

    if (!$selectedAlumni) {
        $_SESSION['alert'] = 'Alumni not found.';
        header("Location: employment-survey.php");
        exit;
    }

    // Fetch Survey for the selected year
    $stmt = $pdo->prepare("
        SELECT * FROM alumni_employment_surveys 
        WHERE alumni_id = ? AND survey_year = ?
    ");
    $stmt->execute([$alumniId, $filterYear]);
    $selectedSurvey = $stmt->fetch();

    // Fetch Survey History (all years)
    $stmt = $pdo->prepare("
        SELECT * FROM alumni_employment_surveys 
        WHERE alumni_id = ?
        ORDER BY survey_year DESC
    ");
    $stmt->execute([$alumniId]);
    $surveyHistory = $stmt->fetchAll();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Employment Surveys</title>
    <style>
        .conditional-field { display: none; margin-top: 15px; padding: 15px; border-left: 4px solid #0056b3; background: #f8f9fa; }
        .form-group { margin-bottom: 15px; }
        .status-employed { color: green; font-weight: bold; }
        .status-unemployed { color: red; font-weight: bold; }
        .status-nilf { color: gray; font-weight: bold; }
        .status-missing { color: #d9534f; font-style: italic; }
        .badge-warning { background: #ffc107; color: #000; padding: 2px 6px; border-radius: 3px; font-size: 0.85em; }
        .badge-success { background: #28a745; color: #fff; padding: 2px 6px; border-radius: 3px; font-size: 0.85em; }
    </style>
</head>
<body>

    <form method="POST" action="../../../auth/signout.php" style="float: right;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Employment Surveys</h1>

    <nav>
        <a href="../index.php">Dashboard</a> |
        <a href="index.php">Alumni Registry</a> |
        <a href="employment-survey.php"><strong>Employment Surveys</strong></a> |
        <a href="tracer-status.php">Tracer Status</a> |
        <a href="import.php">Import CSV</a>
    </nav>

    <hr>

    <!-- ============================= -->
    <!-- LIST VIEW                     -->
    <!-- ============================= -->
    <?php if ($section === 'list'): ?>

        <h2>Alumni Employment Survey Status</h2>
        
        <form method="GET" action="employment-survey.php">
            <input type="hidden" name="section" value="list">
            <label>Survey Year: </label>
            <select name="year" onchange="this.form.submit()">
                <?php for ($y = $currentYear; $y >= $currentYear - 5; $y--): ?>
                    <option value="<?= $y ?>" <?= $filterYear === $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </form>

        <br>

        <?php if (empty($alumniList)): ?>
            <p>No alumni records found.</p>
        <?php else: ?>
            <table border="1" cellpadding="8" width="100%">
                <thead>
                    <tr>
                        <th>Alumni Name</th>
                        <th>Program</th>
                        <th>Labor Force Status (<?= $filterYear ?>)</th>
                        <th>Employment Type</th>
                        <th>Aligned?</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alumniList as $a): ?>
                        <?php
                            $fullName = trim(
                                $a['first_name'] . ' ' .
                                ($a['middle_name'] ?? '') . ' ' .
                                $a['last_name'] .
                                (!empty($a['name_extension']) ? ' ' . $a['name_extension'] : '')
                            );
                            $hasSurvey = !empty($a['survey_id']);
                        ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($fullName) ?></strong><br>
                                <small><?= htmlspecialchars($a['old_school_id']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($a['program_graduated'] ?? '—') ?></td>
                            <td>
                                <?php if (!$hasSurvey): ?>
                                    <span class="status-missing">No Survey Submitted</span>
                                <?php elseif ($a['labor_force_status'] === 'employed'): ?>
                                    <span class="status-employed">Employed</span>
                                <?php elseif ($a['labor_force_status'] === 'unemployed'): ?>
                                    <span class="status-unemployed">Unemployed</span>
                                <?php else: ?>
                                    <span class="status-nilf">Not in Labor Force</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $hasSurvey && $a['employment_type'] ? htmlspecialchars(ucwords(str_replace('_', ' ', $a['employment_type']))) : '—' ?>
                            </td>
                            <td>
                                <?php if ($hasSurvey && $a['labor_force_status'] === 'employed'): ?>
                                    <?php if ($a['is_aligned_to_program']): ?>
                                        <span class="badge-success">Yes</span>
                                    <?php else: ?>
                                        <span class="badge-warning">No</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="employment-survey.php?section=view&id=<?= $a['alumni_id'] ?>&year=<?= $filterYear ?>">
                                    <?= $hasSurvey ? 'View / Edit Survey' : 'Add Survey' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- VIEW DETAILS & FORM           -->
    <!-- ============================= -->
    <?php if (($section === 'view' || $section === 'edit') && $selectedAlumni): ?>
        
        <?php
            $alumniName = trim(
                $selectedAlumni['first_name'] . ' ' .
                ($selectedAlumni['middle_name'] ?? '') . ' ' .
                $selectedAlumni['last_name'] .
                (!empty($selectedAlumni['name_extension']) ? ' ' . $selectedAlumni['name_extension'] : '')
            );
        ?>

        <p>
            <a href="employment-survey.php?section=list&year=<?= $filterYear ?>">&larr; Back to Survey List</a> |
            <a href="view.php?id=<?= $selectedAlumni['alumni_id'] ?>">View Alumni Profile</a>
        </p>

        <h2>Employment Survey: <?= htmlspecialchars($alumniName) ?></h2>
        <p><strong>Program:</strong> <?= htmlspecialchars($selectedAlumni['program_graduated'] ?? '—') ?></p>
        <p><strong>Institute:</strong> <?= htmlspecialchars($selectedAlumni['institute'] ?? '—') ?></p>
        
        <hr>

        <?php if (isset($_SESSION['alert'])): ?>
            <p style="color: green; font-weight: bold;"><?= htmlspecialchars($_SESSION['alert']) ?></p>
            <?php unset($_SESSION['alert']); ?>
        <?php endif; ?>

        <!-- 1. SURVEY FORM -->
        <h3><?= $selectedSurvey ? "Update Survey for {$filterYear}" : "Add Survey for {$filterYear}" ?></h3>

        <form method="POST" action="employment-survey.php?section=edit&action=save">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="survey_id" value="<?= $selectedSurvey ? (int) $selectedSurvey['survey_id'] : 0 ?>">
            <input type="hidden" name="alumni_id" value="<?= (int) $selectedAlumni['alumni_id'] ?>">
            <input type="hidden" name="survey_year" value="<?= $filterYear ?>">

            <!-- 1. Labor Force Status -->
            <div class="form-group">
                <label><strong>Labor Force Status</strong></label><br>
                <label>
                    <input type="radio" name="labor_force_status" value="employed" required 
                           <?= ($selectedSurvey['labor_force_status'] ?? '') === 'employed' ? 'checked' : '' ?> onclick="toggleEmployedFields(true)">
                    <strong>Employed</strong> (including self-employed, part-time, contractual)
                </label><br>
                
                <label>
                    <input type="radio" name="labor_force_status" value="unemployed" 
                           <?= ($selectedSurvey['labor_force_status'] ?? '') === 'unemployed' ? 'checked' : '' ?> onclick="toggleEmployedFields(false)">
                    <strong>Unemployed</strong> (actively looking for work)
                </label><br>
                
                <label>
                    <input type="radio" name="labor_force_status" value="not_in_labor_force" 
                           <?= ($selectedSurvey['labor_force_status'] ?? '') === 'not_in_labor_force' ? 'checked' : '' ?> onclick="toggleEmployedFields(false)">
                    <strong>Not in Labor Force</strong> (e.g., full-time student, not looking)
                </label>
            </div>

            <!-- 2. Conditional Fields -->
            <div id="employed-details" class="conditional-field" style="<?= ($selectedSurvey['labor_force_status'] ?? '') === 'employed' ? 'display:block;' : '' ?>">
                
                <div class="form-group">
                    <label><strong>Employment Type</strong></label><br>
                    <select name="employment_type">
                        <option value="">-- Select --</option>
                        <option value="full_time" <?= ($selectedSurvey['employment_type'] ?? '') === 'full_time' ? 'selected' : '' ?>>Full Time</option>
                        <option value="part_time" <?= ($selectedSurvey['employment_type'] ?? '') === 'part_time' ? 'selected' : '' ?>>Part Time</option>
                        <option value="self_employed" <?= ($selectedSurvey['employment_type'] ?? '') === 'self_employed' ? 'selected' : '' ?>>Self-Employed / Business Owner</option>
                        <option value="contractual" <?= ($selectedSurvey['employment_type'] ?? '') === 'contractual' ? 'selected' : '' ?>>Contractual / Project-based</option>
                        <option value="unpaid_family_worker" <?= ($selectedSurvey['employment_type'] ?? '') === 'unpaid_family_worker' ? 'selected' : '' ?>>Unpaid Family Worker</option>
                    </select>
                </div>

                <div class="form-group">
                    <label><strong>Company / Organization Name (Optional)</strong></label><br>
                    <input type="text" name="company_name" value="<?= htmlspecialchars($selectedSurvey['company_name'] ?? '') ?>" maxlength="150">
                </div>

                <div class="form-group">
                    <label><strong>Job Title / Role (Optional)</strong></label><br>
                    <input type="text" name="job_title" value="<?= htmlspecialchars($selectedSurvey['job_title'] ?? '') ?>" maxlength="150">
                </div>

                <div class="form-group">
                    <label><strong>Job Alignment</strong></label><br>
                    <label>
                        <input type="checkbox" name="is_aligned_to_program" value="1" <?= !empty($selectedSurvey['is_aligned_to_program']) ? 'checked' : '' ?>>
                        Yes, the job is directly related to <?= htmlspecialchars($selectedAlumni['program_graduated'] ?? 'their degree') ?>.
                    </label>
                </div>

                <div class="form-group">
                    <label><strong>Underemployment Flag</strong></label><br>
                    <label>
                        <input type="checkbox" name="wants_more_hours" value="1" <?= !empty($selectedSurvey['wants_more_hours']) ? 'checked' : '' ?>>
                        Yes, the alumni is seeking additional hours or another job.
                    </label>
                </div>
            </div>

            <button type="submit">Save Survey</button>
        </form>

        <hr>

        <!-- 3. HISTORY -->
        <h3>Survey History</h3>
        <?php if (empty($surveyHistory)): ?>
            <p>No historical surveys found for this alumni.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Year</th>
                        <th>Labor Force Status</th>
                        <th>Employment Type</th>
                        <th>Company</th>
                        <th>Job Title</th>
                        <th>Last Updated</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($surveyHistory as $h): ?>
                        <tr <?= $h['survey_year'] == $filterYear ? 'style="background-color: #f0f8ff;"' : '' ?>>
                            <td><strong><?= htmlspecialchars($h['survey_year']) ?></strong></td>
                            <td>
                                <?php if ($h['labor_force_status'] === 'employed'): ?>
                                    <span class="status-employed">Employed</span>
                                <?php elseif ($h['labor_force_status'] === 'unemployed'): ?>
                                    <span class="status-unemployed">Unemployed</span>
                                <?php else: ?>
                                    <span class="status-nilf">Not in Labor Force</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $h['employment_type'] ? htmlspecialchars(ucwords(str_replace('_', ' ', $h['employment_type']))) : '—' ?></td>
                            <td><?= htmlspecialchars($h['company_name'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($h['job_title'] ?? '—') ?></td>
                            <td><?= htmlspecialchars(date('M d, Y', strtotime($h['survey_submitted_at']))) ?></td>
                            <td>
                                <?php if ($h['survey_year'] != $filterYear): ?>
                                    <a href="employment-survey.php?section=view&id=<?= $selectedAlumni['alumni_id'] ?>&year=<?= $h['survey_year'] ?>">View</a>
                                <?php else: ?>
                                    <em>Currently Editing</em>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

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