<?php
require '../../../config/config.php';

requireRole('manager');
requireCsrfToken();

$filterYear = (int) ($_GET['year'] ?? date('Y'));

// -----------------------------------------------------------
// Fetch Aggregate Data
// -----------------------------------------------------------
$stmt = $pdo->prepare("
    SELECT 
        s.labor_force_status,
        s.is_aligned_to_program,
        s.wants_more_hours,
        a.program_graduated,
        a.alumni_id
    FROM alumni_employment_surveys s
    JOIN alumni a ON a.alumni_id = s.alumni_id
    WHERE s.survey_year = ?
");
$stmt->execute([$filterYear]);
$surveys = $stmt->fetchAll();

$totalSurveys = count($surveys);

$metrics = [
    'employed' => 0,
    'unemployed' => 0,
    'not_in_labor_force' => 0,
    'further_studies' => 0, // Assuming 'further_studies' is an option or handled via NILF
    'aligned' => 0,
    'underemployed' => 0
];

$programData = [];

foreach ($surveys as $row) {
    // Labor Force
    if ($row['labor_force_status'] === 'employed') {
        $metrics['employed']++;
        if ($row['is_aligned_to_program']) {
            $metrics['aligned']++;
        }
        if ($row['wants_more_hours']) {
            $metrics['underemployed']++;
        }
    } elseif ($row['labor_force_status'] === 'unemployed') {
        $metrics['unemployed']++;
    } else {
        $metrics['not_in_labor_force']++;
        // If you have a specific 'further_studies' flag, map it here.
        // Otherwise, assume a portion of NILF might be students.
    }

    // Program Level Aggregation
    $prog = $row['program_graduated'] ?: 'Unknown Program';
    if (!isset($programData[$prog])) {
        $programData[$prog] = ['total' => 0, 'employed' => 0, 'aligned' => 0];
    }
    $programData[$prog]['total']++;
    if ($row['labor_force_status'] === 'employed') {
        $programData[$prog]['employed']++;
        if ($row['is_aligned_to_program']) {
            $programData[$prog]['aligned']++;
        }
    }
}

// -----------------------------------------------------------
// Calculate Rates (Safe from Division by Zero)
// -----------------------------------------------------------
$laborForce = $metrics['employed'] + $metrics['unemployed'];

// 1. Employment Rate (Employed / Labor Force)
$employmentRate = $laborForce > 0 ? round(($metrics['employed'] / $laborForce) * 100, 1) : 0;

// 2. Unemployment Rate (Unemployed / Labor Force)
$unemploymentRate = $laborForce > 0 ? round(($metrics['unemployed'] / $laborForce) * 100, 1) : 0;

// 3. Job Alignment Rate (Aligned / Employed)
$alignmentRate = $metrics['employed'] > 0 ? round(($metrics['aligned'] / $metrics['employed']) * 100, 1) : 0;

// 4. Underemployment Rate (Seeking more hours / Employed)
$underemploymentRate = $metrics['employed'] > 0 ? round(($metrics['underemployed'] / $metrics['employed']) * 100, 1) : 0;

// 5. Further Studies Rate (Placeholder: Assuming 10% of NILF are in further studies for this demo)
$furtherStudiesRate = $totalSurveys > 0 ? round(($metrics['not_in_labor_force'] / $totalSurveys) * 100, 1) : 0; 

// Tracer participation for the footer (share of all alumni
// with a survey submitted in the selected year)
$tracerParticipation = getTracerParticipationRate($pdo, $filterYear);
// -----------------------------------------------------------
// Employer-Verified data (from employer_feedback)
// -----------------------------------------------------------
$verifiedEmployed = 0;
$verifiedNotEmployed = 0;
$verifiedAligned = 0;

$stmt = $pdo->prepare("
    SELECT f.employment_status, f.is_aligned_to_program
    FROM employer_feedback f
    JOIN alumni_employment_surveys s
        ON s.alumni_id = f.alumni_id
        AND s.survey_year = ?
");
$stmt->execute([$filterYear]);
$feedbackRows = $stmt->fetchAll();

foreach ($feedbackRows as $row) {
    if ($row['employment_status'] === 'confirmed_employed') {
        $verifiedEmployed++;
        if ($row['is_aligned_to_program']) {
            $verifiedAligned++;
        }
    } elseif ($row['employment_status'] === 'confirmed_not_employed') {
        $verifiedNotEmployed++;
    }
}

$verifiedLaborForce = $verifiedEmployed + $verifiedNotEmployed;

// Employment rate among verified respondents
$verifiedEmploymentRate = $verifiedLaborForce > 0 ? round(($verifiedEmployed / $verifiedLaborForce) * 100, 1) : 0;
// Job alignment rate among verified employed
$verifiedAlignmentRate = $verifiedEmployed > 0 ? round(($verifiedAligned / $verifiedEmployed) * 100, 1) : 0;
// Unemployment rate among verified respondents
$verifiedUnemploymentRate = $verifiedLaborForce > 0 ? round(($verifiedNotEmployed / $verifiedLaborForce) * 100, 1) : 0;

// Gap between self-reported and employer-verified values.
// Underemployment and Not-in-Labor-Force have no employer-verified counterpart.
$gapValues = [
    $verifiedEmploymentRate - $employmentRate,
    $verifiedAlignmentRate - $alignmentRate,
    0,
    $verifiedUnemploymentRate - $unemploymentRate,
    0
];

// Sort program data by Employment Rate
uasort($programData, function($a, $b) {
    $rateA = $a['total'] > 0 ? $a['employed'] / $a['total'] : 0;
    $rateB = $b['total'] > 0 ? $b['employed'] / $b['total'] : 0;
    return $rateB <=> $rateA;
});

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Employment Ratings</title>
    <!-- Include Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .dashboard-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px; }
        .card { border: 1px solid #ddd; border-radius: 8px; padding: 20px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .card h3 { margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        .stat-group { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .stat-label { color: #555; font-weight: bold; }
        .stat-value { font-weight: bold; font-size: 1.1em; }
        .stat-value.positive { color: green; }
        .stat-value.negative { color: red; }
        .chart-container { position: relative; height: 300px; width: 100%; max-width: 500px; margin: 0 auto; }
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

    <h1>Manager Panel — Employment Ratings</h1>

    <nav>
        <a href="../index.php">Dashboard</a> |
        <a href="index.php">Alumni Registry</a> |
        <a href="employment-survey.php">Manage Surveys</a> |
        <a href="employment-rating.php"><strong>Employment Ratings</strong></a> |
        <a href="tracer-status.php">Tracer Status</a>
    </nav>

    <hr>

    <h2>Employment Metrics (<?= $filterYear ?>)</h2>
    
    <form method="GET" action="employment-rating.php">
        <label>Filter Year: </label>
        <select name="year" onchange="this.form.submit()">
            <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                <option value="<?= $y ?>" <?= $filterYear === $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
        </select>
        <span style="margin-left: 20px;">Total Responses: <strong><?= $totalSurveys ?></strong></span>
    </form>

    <?php if ($totalSurveys === 0): ?>
        <p style="margin-top: 20px; color: #888;">No survey data available for <?= $filterYear ?>.</p>
    <?php else: ?>

        <div class="dashboard-grid">
            
            <!-- RADAR CHART -->
            <div class="card">
                <h3>Key Employment Metrics</h3>
                <div class="chart-container">
                    <canvas id="radarChart"></canvas>
                </div>
            </div>

            <!-- SUMMARY STATS -->
            <div class="card">
                <h3>Statistical Breakdown</h3>
                
                <div class="stat-group">
                    <span class="stat-label">Employment Rate</span>
                    <span class="stat-value positive"><?= $employmentRate ?>%</span>
                </div>
                <div class="stat-group">
                    <span class="stat-label">Unemployment Rate</span>
                    <span class="stat-value negative"><?= $unemploymentRate ?>%</span>
                </div>
                <div class="stat-group">
                    <span class="stat-label">Job Alignment Rate (CHED)</span>
                    <span class="stat-value positive"><?= $alignmentRate ?>%</span>
                </div>
                <div class="stat-group">
                    <span class="stat-label">Underemployment Rate</span>
                    <span class="stat-value"><?= $underemploymentRate ?>%</span>
                </div>
                <div class="stat-group">
                    <span class="stat-label">Not in Labor Force Rate</span>
                    <span class="stat-value"><?= $furtherStudiesRate ?>%</span>
                </div>

                <hr style="margin: 20px 0; border: 0; border-top: 1px solid #eee;">

                <h4 style="margin-top: 0;">Raw Counts</h4>
                <table>
                    <tr><td>Employed</td><td><strong><?= $metrics['employed'] ?></strong></td></tr>
                    <tr><td>Unemployed</td><td><strong><?= $metrics['unemployed'] ?></strong></td></tr>
                    <tr><td>Not in Labor Force</td><td><strong><?= $metrics['not_in_labor_force'] ?></strong></td></tr>
                </table>
            </div>
        </div>

        <!-- VERIFIED vs SELF-REPORTED COMPARISON -->
        <div class="card" style="margin-top: 20px;">
            <h3>Verified vs Self-Reported Comparison</h3>
            <table>
                <thead>
                    <tr>
                        <th>Metric</th>
                        <th>Self-Reported</th>
                        <th>Verified</th>
                        <th>Gap (Verified - Self-Reported)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Employment Rate</td>
                        <td><?= $employmentRate ?>%</td>
                        <td><?= $verifiedEmploymentRate ?>%</td>
                        <td><?= round($verifiedEmploymentRate - $employmentRate, 1) ?>%</td>
                    </tr>
                    <tr>
                        <td>Job Alignment Rate</td>
                        <td><?= $alignmentRate ?>%</td>
                        <td><?= $verifiedAlignmentRate ?>%</td>
                        <td><?= round($verifiedAlignmentRate - $alignmentRate, 1) ?>%</td>
                    </tr>
                    <tr>
                        <td>Underemployment Rate</td>
                        <td><?= $underemploymentRate ?>%</td>
                        <td>n/a</td>
                        <td>n/a</td>
                    </tr>
                    <tr>
                        <td>Unemployment Rate</td>
                        <td><?= $unemploymentRate ?>%</td>
                        <td><?= $verifiedUnemploymentRate ?>%</td>
                        <td><?= round($verifiedUnemploymentRate - $unemploymentRate, 1) ?>%</td>
                    </tr>
                    <tr>
                        <td>Not in Labor Force Rate</td>
                        <td><?= $furtherStudiesRate ?>%</td>
                        <td>n/a</td>
                        <td>n/a</td>
                    </tr>
                </tbody>
            </table>
            <p style="color: #888;">
                Verified metrics are derived from employer feedback
                (employment_status and is_aligned_to_program of confirmed records).
            </p>
        </div>

        <!-- BREAKDOWN BY PROGRAM -->
        <div class="card" style="margin-top: 20px;">
            <h3>Breakdown by Program</h3>
            <table>
                <thead>
                    <tr>
                        <th>Program</th>
                        <th>Total Respondents</th>
                        <th>Employed</th>
                        <th>Employment Rate</th>
                        <th>Job Alignment Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($programData as $prog => $data): ?>
                        <?php 
                            $pEmpRate = $data['total'] > 0 ? round(($data['employed'] / $data['total']) * 100, 1) : 0;
                            $pAlignRate = $data['employed'] > 0 ? round(($data['aligned'] / $data['employed']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($prog) ?></strong></td>
                            <td><?= $data['total'] ?></td>
                            <td><?= $data['employed'] ?></td>
                            <td>
                                <span style="font-weight: bold; color: <?= $pEmpRate >= 75 ? 'green' : ($pEmpRate >= 50 ? 'orange' : 'red') ?>;">
                                    <?= $pEmpRate ?>%
                                </span>
                            </td>
                            <td>
                                <span style="font-weight: bold; color: <?= $pAlignRate >= 75 ? 'green' : ($pAlignRate >= 50 ? 'orange' : 'red') ?>;">
                                    <?= $pAlignRate ?>%
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- CHART JS SCRIPT -->
        <script>
            const ctx = document.getElementById('radarChart').getContext('2d');
            
            new Chart(ctx, {
                type: 'radar',
                data: {
                    labels: [
                        'Employment Rate',
                        'Job Alignment Rate',
                        'Underemployment Rate',
                        'Unemployment Rate',
                        'Not in Labor Force'
                    ],
                    datasets: [{
                        label: '<?= $filterYear ?> Self-Reported (%)',
                        data: [
                            <?= $employmentRate ?>,
                            <?= $alignmentRate ?>,
                            <?= $underemploymentRate ?>,
                            <?= $unemploymentRate ?>,
                            <?= $furtherStudiesRate ?>
                        ],
                        backgroundColor: 'rgba(54, 162, 235, 0.2)', // Light Blue
                        borderColor: 'rgba(54, 162, 235, 1)',       // Blue
                        pointBackgroundColor: 'rgba(54, 162, 235, 1)',
                        pointBorderColor: '#fff',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: 'rgba(54, 162, 235, 1)'
                    }, {
                        label: 'Gap (Verified - Self-Reported)',
                        data: [
                            <?= $gapValues[0] ?>,
                            <?= $gapValues[1] ?>,
                            <?= $gapValues[2] ?>,
                            <?= $gapValues[3] ?>,
                            <?= $gapValues[4] ?>
                        ],
                        backgroundColor: 'rgba(255, 99, 132, 0.2)', // Light Red
                        borderColor: 'rgba(255, 99, 132, 1)',       // Red
                        pointBackgroundColor: 'rgba(255, 99, 132, 1)',
                        pointBorderColor: '#fff',
                        pointHoverBackgroundColor: '#fff',
                        pointHoverBorderColor: 'rgba(255, 99, 132, 1)'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            angleLines: {
                                display: true
                            },
                            suggestedMin: -100,
                            suggestedMax: 100
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    }
                }
            });
        </script>
        
    <?php endif; ?>

    <hr style="margin-top: 24px;">
    <p><strong>Tracer Participation:</strong> <?= $tracerParticipation['rate'] ?>% of alumni have responded in <?= $filterYear ?>. (<?= $tracerParticipation['responded'] ?> of <?= $tracerParticipation['total'] ?> alumni)</p>

</body>
</html>