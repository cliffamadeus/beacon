<?php

require '../../../config/config.php';

requireRole('manager');

requireCsrfToken();

$section = $_GET['section'] ?? 'list';
$action  = $_GET['action']  ?? '';

// -----------------------------------------------------------
// Fetch: list of alumni
// -----------------------------------------------------------
$alumniList = $pdo->query("
    SELECT
        alumni.alumni_id,
        alumni.old_school_id,
        alumni.first_name,
        alumni.middle_name,
        alumni.last_name,
        alumni.name_extension,
        alumni.email,
        alumni.board_resolution_no,
        alumni.institute,
        alumni.program_graduated,
        alumni.user_id,
        users.user_username
    FROM alumni
    LEFT JOIN users ON users.user_id = alumni.user_id
    ORDER BY alumni.last_name ASC, alumni.first_name ASC
")->fetchAll();

// -----------------------------------------------------------
// ADD (create a new alumni record AND a user account)
// -----------------------------------------------------------
if ($section === 'add' && $action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $oldSchoolId       = trim($_POST['old_school_id'] ?? '');
    $firstName         = trim($_POST['first_name'] ?? '');
    $middleName        = trim($_POST['middle_name'] ?? '');
    $lastName          = trim($_POST['last_name'] ?? '');
    $nameExtension     = trim($_POST['name_extension'] ?? '');
    $email             = trim($_POST['email'] ?? '');
    $boardResolutionNo = trim($_POST['board_resolution_no'] ?? '');
    $institute         = trim($_POST['institute'] ?? '');
    $programGraduated  = trim($_POST['program_graduated'] ?? '');

    // Generate a username from the email
    $username = explode('@', $email)[0];
    $baseUsername = $username;
    $counter = 1;
    while (true) {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_username = ?");
        $stmt->execute([$username]);
        if (!$stmt->fetch()) break;
        $username = $baseUsername . $counter;
        $counter++;
    }

    $newId = 0;

    if ($oldSchoolId === '' || $firstName === '' || $lastName === '' || $email === '') {
        $_SESSION['alert'] = 'Old school ID, first name, last name, and email are required.';
    } else {
        // Duplicate checks
        $stmt = $pdo->prepare("SELECT alumni_id FROM alumni WHERE old_school_id = ? LIMIT 1");
        $stmt->execute([$oldSchoolId]);
        
        $stmt2 = $pdo->prepare("SELECT user_id FROM users WHERE user_email = ? LIMIT 1");
        $stmt2->execute([$email]);

        if ($stmt->fetch()) {
            $_SESSION['alert'] = 'That old school ID already exists.';
        } elseif ($stmt2->fetch()) {
            $_SESSION['alert'] = 'That email is already registered to a user account.';
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Create User
                $stmt = $pdo->prepare("
                    INSERT INTO users (
                        user_email, user_username, user_password, user_role, user_verified, user_must_change_password
                    ) VALUES (?, ?, ?, 'user', 1, 1)
                ");
                $stmt->execute([$email, $username, password_hash('password123', PASSWORD_DEFAULT)]);
                $newUserId = (int) $pdo->lastInsertId();

                // 2. Assign Profile
                $stmt = $pdo->prepare("SELECT profile_id FROM profiles WHERE profile_key = 'alumni' LIMIT 1");
                $stmt->execute();
                $alumniProfileId = $stmt->fetchColumn();

                if ($alumniProfileId) {
                    $stmt = $pdo->prepare("
                        INSERT INTO user_profiles (user_id, profile_id, assigned_by, assignment_status)
                        VALUES (?, ?, ?, 'active')
                    ");
                    $stmt->execute([$newUserId, $alumniProfileId, $_SESSION['user_id']]);
                }

                // 3. Create Alumni
                $stmt = $pdo->prepare("
                    INSERT INTO alumni (
                        user_id, old_school_id, first_name, middle_name, last_name, name_extension, 
                        email, board_resolution_no, institute, program_graduated
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $newUserId, $oldSchoolId, $firstName, $middleName !== '' ? $middleName : null,
                    $lastName, $nameExtension !== '' ? $nameExtension : null, $email,
                    $boardResolutionNo !== '' ? $boardResolutionNo : null,
                    $institute !== '' ? $institute : null, $programGraduated !== '' ? $programGraduated : null,
                ]);

                $newId = (int) $pdo->lastInsertId();

                $pdo->commit();

                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-alumni', 'success');
                $_SESSION['alert'] = "Alumni record and user account created. Username: $username, Temp Password: password123";

            } catch (Exception $e) {
                $pdo->rollBack();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-alumni', 'failed');
                $_SESSION['alert'] = 'Could not create alumni record.';
            }
        }
    }

    if ($newId > 0) {
        header("Location: view.php?id={$newId}");
    } else {
        header("Location: index.php?section=add");
    }
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Alumni List</title>
</head>
<body>

    <form method="POST" action="../../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Alumni</h1>

    <nav>
        <a href="../index.php">Back to Dashboard</a> |
        <a href="index.php">Alumni Registry</a> |
        <a href="employment-survey.php">Employment Surveys</a> |
        <a href="import.php">Import CSV</a>
    </nav>

    <hr>

    <!-- ============================= -->
    <!-- LIST                          -->
    <!-- ============================= -->
    <?php if ($section === 'list'): ?>

        <h2>Alumni Registry</h2>

        <p>
            <a href="index.php?section=add">Add Alumni</a>
        </p>

        <?php if (empty($alumniList)): ?>
            <p>No alumni records yet.</p>
        <?php else: ?>
            <table border="1" cellpadding="8">
                <thead>
                    <tr>
                        <th>Old School ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Institute</th>
                        <th>Program</th>
                        <th>Linked User</th>
                        <th>Actions</th>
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
                        ?>
                        <tr>
                            <td><code><?= htmlspecialchars($a['old_school_id']) ?></code></td>
                            <td><?= htmlspecialchars($fullName) ?></td>
                            <td><?= htmlspecialchars($a['email'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($a['institute'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($a['program_graduated'] ?? '—') ?></td>
                            <td>
                                <?php if ($a['user_username']): ?>
                                    <?= htmlspecialchars($a['user_username']) ?>
                                <?php else: ?>
                                    <em>—</em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="view.php?id=<?= (int) $a['alumni_id'] ?>">Select</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- ADD                           -->
    <!-- ============================= -->
    <?php if ($section === 'add'): ?>

        <h2>Add Alumni</h2>
        
        <p>Creates an alumni record and a linked user account with the temporary password <code>password123</code>.</p>

        <form method="POST" action="index.php?section=add&action=save">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

            <p><label>Old School ID</label><br><input type="text" name="old_school_id" required></p>
            <p><label>First Name</label><br><input type="text" name="first_name" required></p>
            <p><label>Middle Name</label><br><input type="text" name="middle_name"></p>
            <p><label>Last Name</label><br><input type="text" name="last_name" required></p>
            <p><label>Name Extension</label><br><input type="text" name="name_extension" placeholder="Jr., Sr., III"></p>
            <p><label>Email</label><br><input type="email" name="email" required></p>
            <p><label>Board Resolution No</label><br><input type="text" name="board_resolution_no"></p>
            <p><label>Institute</label><br><input type="text" name="institute"></p>
            <p><label>Program Graduated</label><br><input type="text" name="program_graduated"></p>

            <button type="submit">Save &amp; Create Account</button>
            <a href="index.php">Cancel</a>
        </form>

    <?php endif; ?>

</body>

<?php if (isset($_SESSION['alert'])): ?>
    <script>
        alert(<?= json_encode($_SESSION['alert']) ?>);
    </script>
    <?php unset($_SESSION['alert']); ?>
<?php endif; ?>

</html>