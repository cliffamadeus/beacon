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

// -----------------------------------------------------------
// List alumni registered with the employer's company
// -----------------------------------------------------------
$employerAlumni = getEmployerAlumni($pdo, $employer);

// -----------------------------------------------------------
// Feedback submissions made by this employer
// -----------------------------------------------------------
$feedbackList = [];
$stmt = $pdo->prepare("
    SELECT
        f.feedback_id,
        f.alumni_id,
        f.employment_status,
        f.job_title,
        f.is_aligned_to_program,
        f.submitted_at,
        a.first_name,
        a.last_name
    FROM employer_feedback f
    JOIN alumni a ON a.alumni_id = f.alumni_id
    WHERE f.employer_id = ?
    ORDER BY f.submitted_at DESC
");
$stmt->execute([$employer['employer_id']]);
$feedbackList = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Portal</title>
</head>
<body>

    <form method="POST" action="../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Employer Portal</h1>

    <p>Company: <strong><?= htmlspecialchars($employer['company_name']) ?></strong></p>

    <nav>
        <a href="index.php">Dashboard</a> |
        <a href="../../app/manager/index.php">Back to Manager Panel</a>
    </nav>

    <hr>

    <h2>Alumni Registered with Your Company</h2>

    <?php if (empty($employerAlumni)): ?>
        <p>No alumni are registered with your company.</p>
    <?php else: ?>

        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Old School ID</th>
                    <th>Program</th>
                    <th>Survey Status</th>
                    <th>Company</th>
                    <th>Job Title</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employerAlumni as $a): ?>
                    <tr>
                        <td><?= htmlspecialchars(trim($a['first_name'] . ' ' . $a['last_name'])) ?></td>
                        <td><code><?= htmlspecialchars($a['old_school_id']) ?></code></td>
                        <td><?= htmlspecialchars($a['program_graduated'] ?? '—') ?></td>
                        <td>
                            <?php
                                if ($a['labor_force_status'] === 'employed') {
                                    echo '<span style="color: green;">Employed</span>';
                                } elseif ($a['labor_force_status'] === 'unemployed') {
                                    echo '<span style="color: red;">Unemployed</span>';
                                } else {
                                    echo '<span style="color: gray;">Not in Labor Force</span>';
                                }
                            ?>
                        </td>
                        <td><?= htmlspecialchars($a['company_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($a['job_title'] ?? '—') ?></td>
                        <td>
                            <a href="feedback.php?alumni_id=<?= (int) $a['alumni_id'] ?>">Submit Feedback</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php endif; ?>

    <h2>Feedback Submitted by Your Company</h2>

    <?php if (empty($feedbackList)): ?>
        <p>No feedback submitted yet.</p>
    <?php else: ?>

        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>Alumni</th>
                    <th>Employment Status</th>
                    <th>Job Title</th>
                    <th>Aligned?</th>
                    <th>Submitted</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($feedbackList as $f): ?>
                    <tr>
                        <td><?= htmlspecialchars(trim($f['first_name'] . ' ' . $f['last_name'])) ?></td>
                        <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $f['employment_status']))) ?></td>
                        <td><?= htmlspecialchars($f['job_title'] ?? '—') ?></td>
                        <td><?= $f['is_aligned_to_program'] ? 'Yes' : 'No' ?></td>
                        <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($f['submitted_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php endif; ?>

<?php if (isset($_SESSION['alert'])): ?>
    <script>
        alert(<?= json_encode($_SESSION['alert']) ?>);
    </script>
    <?php unset($_SESSION['alert']); ?>
<?php endif; ?>

</body>
</html>
