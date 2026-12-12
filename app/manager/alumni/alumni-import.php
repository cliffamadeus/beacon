<?php

require '../../../config/config.php';

requireRole('manager');

requireCsrfToken();

// -----------------------------------------------------------
// Import result summary (rendered after POST)
// -----------------------------------------------------------
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $imported = 0;
    $updated  = 0;
    $skipped  = 0;
    $errors   = [];
    $generatedAccounts = [];

    // ---------------------------------------------------
    // Validate upload
    // ---------------------------------------------------
    if (empty($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload a valid CSV file.';
    } else {
        $file = $_FILES['csv_file'];
        if ($file['size'] > 5 * 1024 * 1024) {
            $errors[] = 'File is too large (max 5 MB).';
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $errors[] = 'Only .csv files are allowed.';
        }
    }

    // ---------------------------------------------------
    // Parse + import
    // ---------------------------------------------------
    if (empty($errors)) {
        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');

        if ($handle === false) {
            $errors[] = 'Could not open the uploaded file.';
        } else {
            // Header
            $header = fgetcsv($handle);
            $expected = [
                'old_school_id', 'first_name', 'middle_name', 'last_name',
                'name_extension', 'email', 'board_resolution_no', 'institute', 'program_graduated',
            ];

            $normalizedHeader = $header ? array_map(
                fn ($h) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', $h))),
                $header
            ) : [];

            if ($normalizedHeader !== $expected) {
                $errors[] = 'Invalid CSV header. Expected: ' . implode(',', $expected);
            } else {
                
                // Prepare statements
                $checkAlumniStmt = $pdo->prepare("SELECT alumni_id FROM alumni WHERE old_school_id = ? LIMIT 1");
                $checkEmailStmt  = $pdo->prepare("SELECT user_id FROM users WHERE user_email = ? LIMIT 1");
                
                $insertUserStmt  = $pdo->prepare("
                    INSERT INTO users (user_email, user_username, user_password, user_role, user_verified, user_must_change_password) 
                    VALUES (?, ?, ?, 'user', 1, 1)
                ");
                
                $profileStmt = $pdo->prepare("SELECT profile_id FROM profiles WHERE profile_key = 'alumni' LIMIT 1");
                $profileStmt->execute();
                $alumniProfileId = $profileStmt->fetchColumn();

                $assignProfileStmt = $pdo->prepare("
                    INSERT INTO user_profiles (user_id, profile_id, assigned_by, assignment_status) 
                    VALUES (?, ?, ?, 'active')
                ");

                $insertAlumniStmt = $pdo->prepare("
                    INSERT INTO alumni (
                        user_id, old_school_id, first_name, middle_name, last_name, 
                        name_extension, email, board_resolution_no, institute, program_graduated
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $line = 1;

                try {
                    $pdo->beginTransaction();

                    while (($row = fgetcsv($handle)) !== false) {
                        $line++;

                        // Skip empty lines
                        if (count($row) === 1 && trim($row[0] ?? '') === '') {
                            continue;
                        }

                        // Pad / truncate to 9 columns
                        $row = array_pad(array_slice($row, 0, 9), 9, null);

                        [
                            $oldSchoolId, $firstName, $middleName, $lastName, $nameExtension,
                            $email, $boardResolutionNo, $institute, $programGraduated,
                        ] = array_map(
                            fn ($v) => ($v === null || trim($v) === '') ? null : trim($v),
                            $row
                        );

                        // Basic validation
                        if ($oldSchoolId === null || $firstName === null || $lastName === null || $email === null) {
                            $skipped++;
                            $errors[] = "Line {$line}: missing required fields (old_school_id, first_name, last_name, email) — skipped.";
                            continue;
                        }

                        // Duplicate checks
                        $checkAlumniStmt->execute([$oldSchoolId]);
                        if ($checkAlumniStmt->fetch()) {
                            $skipped++;
                            $errors[] = "Line {$line}: old_school_id '{$oldSchoolId}' already exists — skipped.";
                            continue;
                        }

                        $checkEmailStmt->execute([$email]);
                        if ($checkEmailStmt->fetch()) {
                            $skipped++;
                            $errors[] = "Line {$line}: email '{$email}' is already registered — skipped.";
                            continue;
                        }

                        // 1. Generate Username
                        $baseUsername = explode('@', $email)[0];
                        $username = $baseUsername;
                        $counter = 1;
                        $checkUserStmt = $pdo->prepare("SELECT user_id FROM users WHERE user_username = ?");
                        while (true) {
                            $checkUserStmt->execute([$username]);
                            if (!$checkUserStmt->fetch()) break;
                            $username = $baseUsername . $counter;
                            $counter++;
                        }

                        // 2. Insert User
                        $insertUserStmt->execute([
                            $email, 
                            $username, 
                            password_hash('password123', PASSWORD_DEFAULT)
                        ]);
                        $newUserId = (int) $pdo->lastInsertId();

                        // 3. Assign Profile
                        if ($alumniProfileId) {
                            $assignProfileStmt->execute([$newUserId, $alumniProfileId, $_SESSION['user_id']]);
                        }

                        // 4. Insert Alumni Record
                        $insertAlumniStmt->execute([
                            $newUserId, $oldSchoolId, $firstName, $middleName, $lastName,
                            $nameExtension, $email, $boardResolutionNo, $institute, $programGraduated
                        ]);

                        $imported++;
                        $generatedAccounts[] = "{$firstName} {$lastName} (Username: {$username})";
                    }

                    $pdo->commit();

                    logActivity(
                        $pdo,
                        $_SESSION['user_id'],
                        $_SESSION['user_email'] ?? null,
                        'import-alumni',
                        'success'
                    );

                } catch (Exception $e) {
                    $pdo->rollBack();

                    logActivity(
                        $pdo,
                        $_SESSION['user_id'],
                        $_SESSION['user_email'] ?? null,
                        'import-alumni',
                        'failed'
                    );

                    $errors[] = 'Import failed and was rolled back: ' . $e->getMessage();
                    $imported = $updated = $skipped = 0;
                    $generatedAccounts = [];
                }
            }

            fclose($handle);
        }
    }

    $result = [
        'imported' => $imported,
        'skipped'  => $skipped,
        'errors'   => $errors,
        'accounts' => $generatedAccounts
    ];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Import Alumni</title>
</head>
<body>

    <form method="POST" action="../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Import Alumni</h1>

    <nav>
        <a href="index.php?section=profiles">Profiles</a> |
        <a href="index.php?section=team">My Team</a>   |
        <a href="alumni.php">Alumni Management</a>     |
        <a href="alumni-import.php">Import Alumni</a>
    </nav>

    <hr>

    <h2>Bulk Import (CSV)</h2>

    <p>
        Upload a CSV with this exact header row:
        <br>
        <code>old_school_id,first_name,middle_name,last_name,name_extension,email,board_resolution_no,institute,program_graduated</code>
    </p>

    <p>
        <strong>Note:</strong> Importing will create a new <strong>User Account</strong> for each row (if the email is not already registered) using the temporary password <code>password123</code>. They will be automatically assigned the <code>alumni</code> profile.
    </p>

    <?php if ($result !== null): ?>

        <h3>Import Summary</h3>

        <ul>
            <li>Imported &amp; Accounts Created: <strong><?= (int) $result['imported'] ?></strong></li>
            <li>Skipped: <strong><?= (int) $result['skipped'] ?></strong></li>
        </ul>

        <?php if (!empty($result['accounts'])): ?>
            <h4>Generated Accounts (Temp Password: password123)</h4>
            <ul>
                <?php foreach ($result['accounts'] as $acc): ?>
                    <li><?= htmlspecialchars($acc) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($result['errors'])): ?>

            <h4 style="color: red;">Errors / Skipped Rows</h4>

            <ul>
                <?php foreach ($result['errors'] as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>

        <?php endif; ?>

        <p>
            <a href="alumni.php">View alumni list</a>
        </p>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

        <p>
            <label>CSV File</label><br>
            <input type="file" name="csv_file" accept=".csv" required>
        </p>

        <button type="submit">Import</button>
        <a href="alumni.php">Cancel</a>
    </form>

</body>

</html>