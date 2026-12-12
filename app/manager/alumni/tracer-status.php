<?php
require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$currentYear = (int) date('Y');
$filterYear = (int) ($_GET['year'] ?? $currentYear);
if ($filterYear <= 0) {
    $filterYear = $currentYear;
}

// -----------------------------------------------------------
// Fetch all alumni with their tracer row for the year.
// Alumni without a row default to non_responsive.
// -----------------------------------------------------------
$stmt = $pdo->prepare("
    SELECT
        a.alumni_id, a.first_name, a.middle_name, a.last_name, a.name_extension,
        a.program_graduated, a.institute,
        t.survey_submitted_at, t.profile_updated_at, t.last_activity_at, t.tracer_status
    FROM alumni a
    LEFT JOIN alumni_tracer_status t
        ON t.alumni_id = a.alumni_id AND t.survey_year = ?
    ORDER BY a.last_name ASC, a.first_name ASC
");
$stmt->execute([$filterYear]);
$tracerRows = $stmt->fetchAll();

// Derive each row's status and build display/CSV values
$rows = [];
$counts = ['responsive' => 0, 'partial' => 0, 'non_responsive' => 0];

foreach ($tracerRows as $r) {
    $hasTracerRow = $r['survey_submitted_at'] !== null
        || $r['profile_updated_at'] !== null
        || $r['last_activity_at'] !== null
        || $r['tracer_status'] !== null;

    // Recompute from timestamps so a stale stored status in an
    // older row does not misreport participation.
    $status = $hasTracerRow
        ? computeTracerStatus($r['survey_submitted_at'], $r['profile_updated_at'])
        : 'non_responsive';

    if (!isset($counts[$status])) {
        $counts[$status] = 0;
    }
    $counts[$status]++;

    $fullName = trim(
        $r['first_name'] . ' ' .
        ($r['middle_name'] ?? '') . ' ' .
        $r['last_name'] .
        (!empty($r['name_extension']) ? ' ' . $r['name_extension'] : '')
    );

    $rows[] = [
        'alumni_id' => (int) $r['alumni_id'],
        'name' => $fullName,
        'program' => $r['program_graduated'] ?? '',
        'institute' => $r['institute'] ?? '',
        'survey_submitted_at' => $r['survey_submitted_at'],
        'profile_updated_at' => $r['profile_updated_at'],
        'last_activity_at' => $r['last_activity_at'],
        'tracer_status' => $status,
    ];
}

$totalAlumni = count($rows);
$responsiveRate = $totalAlumni > 0 ? round(($counts['responsive'] / $totalAlumni) * 100, 1) : 0;
$partialRate = $totalAlumni > 0 ? round(($counts['partial'] / $totalAlumni) * 100, 1) : 0;
$nonResponsiveRate = $totalAlumni > 0 ? round(($counts['non_responsive'] / $totalAlumni) * 100, 1) : 0;

// -----------------------------------------------------------
// CSV export
// -----------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="tracer-status-' . $filterYear . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Program', 'Institute', 'Last Survey Submitted', 'Last Profile Update', 'Last Activity', 'Current Tracer Status']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['name'],
            $row['program'],
            $row['institute'],
            $row['survey_submitted_at'] ?? '',
            $row['profile_updated_at'] ?? '',
            $row['last_activity_at'] ?? '',
            $row['tracer_status'],
        ]);
    }
    fclose($out);
    exit;
}

// -----------------------------------------------------------
// Year options: current year back 5 years, plus any year
// present in tracer/survey data so older data stays reachable
// -----------------------------------------------------------
$yearOptions = [];
for ($y = $currentYear; $y >= $currentYear - 5; $y--) {
    $yearOptions[] = $y;
}
try {
    $yearStmt = $pdo->query("
        SELECT DISTINCT survey_year FROM alumni_tracer_status
        UNION
        SELECT DISTINCT survey_year FROM alumni_employment_surveys
        ORDER BY survey_year DESC
    ");
    foreach ($yearStmt->fetchAll(PDO::FETCH_COLUMN) as $y) {
        $yearOptions[] = (int) $y;
    }
} catch (PDOException $e) {
    // Tracer/survey tables may be empty or not migrated yet;
    // the default range above is still offered.
}
$yearOptions[] = $filterYear;
$yearOptions = array_values(array_unique($yearOptions));
rsort($yearOptions);

$statusLabels = [
    'responsive' => 'Responsive',
    'partial' => 'Partial',
    'non_responsive' => 'Non-Responsive',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Tracer Status</title>
    <style>
        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-top: 20px; }
        .card { border: 1px solid #ddd; border-radius: 8px; padding: 16px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .card .card-label { color: #555; font-weight: bold; }
        .card .card-value { font-size: 1.6em; font-weight: bold; margin-top: 6px; }
        .card .card-rate { color: #555; margin-top: 2px; }
        .badge { padding: 2px 8px; border-radius: 10px; font-size: 0.85em; font-weight: bold; white-space: nowrap; }
        .badge-responsive { background: #28a745; color: #fff; }
        .badge-partial { background: #ffc107; color: #000; }
        .badge-non-responsive { background: #dc3545; color: #fff; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f8f9fa; }
    </style>
</head>
<body>

    <form method="POST" action="../../../auth/signout.php" style="float: right;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Tracer Status</h1>

    <nav>
        <a href="../index.php">Dashboard</a> |
        <a href="index.php">Alumni Registry</a> |
        <a href="employment-survey.php">Employment Surveys</a> |
        <a href="tracer-status.php"><strong>Tracer Status</strong></a> |
        <a href="employment-rating.php">Employment Ratings</a>
    </nav>

    <hr>

    <h2>Tracer Participation (<?= $filterYear ?>)</h2>

    <form method="GET" action="tracer-status.php">
        <label>Year: </label>
        <select name="year" onchange="this.form.submit()">
            <?php foreach ($yearOptions as $y): ?>
                <option value="<?= (int) $y ?>" <?= $filterYear === (int) $y ? 'selected' : '' ?>><?= (int) $y ?></option>
            <?php endforeach; ?>
        </select>
        <a href="tracer-status.php?year=<?= $filterYear ?>&amp;export=csv" style="margin-left: 20px;">Export CSV</a>
    </form>

    <div class="summary-grid">
        <div class="card">
            <div class="card-label">Total Alumni</div>
            <div class="card-value"><?= $totalAlumni ?></div>
        </div>
        <div class="card">
            <div class="card-label">Responsive</div>
            <div class="card-value"><?= $counts['responsive'] ?></div>
            <div class="card-rate"><?= $responsiveRate ?>%</div>
        </div>
        <div class="card">
            <div class="card-label">Partial</div>
            <div class="card-value"><?= $counts['partial'] ?></div>
            <div class="card-rate"><?= $partialRate ?>%</div>
        </div>
        <div class="card">
            <div class="card-label">Non-Responsive</div>
            <div class="card-value"><?= $counts['non_responsive'] ?></div>
            <div class="card-rate"><?= $nonResponsiveRate ?>%</div>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <p style="margin-top: 20px;">No alumni records found.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Program</th>
                    <th>Institute</th>
                    <th>Last Survey Submitted</th>
                    <th>Last Profile Update</th>
                    <th>Current Tracer Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row['name']) ?></strong></td>
                        <td><?= htmlspecialchars($row['program'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($row['institute'] ?: '—') ?></td>
                        <td><?= $row['survey_submitted_at'] ? htmlspecialchars(date('M d, Y h:i A', strtotime($row['survey_submitted_at']))) : '—' ?></td>
                        <td><?= $row['profile_updated_at'] ? htmlspecialchars(date('M d, Y h:i A', strtotime($row['profile_updated_at']))) : '—' ?></td>
                        <td>
                            <span class="badge badge-<?= htmlspecialchars(str_replace('_', '-', $row['tracer_status'])) ?>">
                                <?= htmlspecialchars($statusLabels[$row['tracer_status']] ?? $row['tracer_status']) ?>
                            </span>
                        </td>
                        <td><a href="view.php?id=<?= (int) $row['alumni_id'] ?>">View Profile</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

</body>
</html>
