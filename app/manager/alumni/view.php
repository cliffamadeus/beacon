<?php

require '../../../config/config.php';

requireRole('manager');

requireCsrfToken();

$action = $_GET['action'] ?? '';

$id = (int) ($_GET['id'] ?? $_POST['alumni_id'] ?? 0);

if ($id <= 0) {
    $_SESSION['alert'] = 'Invalid alumni ID.';
    header('Location: index.php');
    exit;
}

// -----------------------------------------------------------
// Helper: verify the current manager's password
// -----------------------------------------------------------
function verifyCurrentPassword(PDO $pdo, int $userId, string $password): bool
{
    $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();

    if (!$hash) {
        return false;
    }

    return password_verify($password, $hash);
}

// -----------------------------------------------------------
// EDIT (requires current password)
// -----------------------------------------------------------
if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $currentPassword = $_POST['current_password'] ?? '';

    $oldSchoolId       = trim($_POST['old_school_id'] ?? '');
    $firstName         = trim($_POST['first_name'] ?? '');
    $middleName        = trim($_POST['middle_name'] ?? '');
    $lastName          = trim($_POST['last_name'] ?? '');
    $nameExtension     = trim($_POST['name_extension'] ?? '');
    $email             = trim($_POST['email'] ?? '');
    $boardResolutionNo = trim($_POST['board_resolution_no'] ?? '');
    $institute         = trim($_POST['institute'] ?? '');
    $programGraduated  = trim($_POST['program_graduated'] ?? '');

    if ($currentPassword === '') {
        $_SESSION['alert'] = 'Your password is required to save changes.';
    } elseif (!verifyCurrentPassword($pdo, (int) $_SESSION['user_id'], $currentPassword)) {
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'edit-alumni-auth-failed', 'failed');
        $_SESSION['alert'] = 'Incorrect password. Changes were not saved.';
    } elseif ($firstName === '' || $lastName === '' || $oldSchoolId === '') {
        $_SESSION['alert'] = 'Old school ID, first name, and last name are required.';
    } else {
        $stmt = $pdo->prepare("SELECT alumni_id FROM alumni WHERE alumni_id = ? LIMIT 1");
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            $_SESSION['alert'] = 'Alumni record not found.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    UPDATE alumni SET
                        old_school_id = ?, first_name = ?, middle_name = ?, last_name = ?, 
                        name_extension = ?, email = ?, board_resolution_no = ?, 
                        institute = ?, program_graduated = ?
                    WHERE alumni_id = ?
                ");
                $stmt->execute([
                    $oldSchoolId, $firstName, $middleName !== '' ? $middleName : null,
                    $lastName, $nameExtension !== '' ? $nameExtension : null,
                    $email !== '' ? $email : null, $boardResolutionNo !== '' ? $boardResolutionNo : null,
                    $institute !== '' ? $institute : null, $programGraduated !== '' ? $programGraduated : null,
                    $id,
                ]);

                // Record tracer profile activity for the current year
                updateTracerOnProfileUpdate($pdo, $id, null, $_SESSION['user_id'], $_SESSION['user_email'] ?? null);

                $pdo->commit();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'edit-alumni', 'success');
                $_SESSION['alert'] = 'Alumni record updated.';

            } catch (Exception $e) {
                $pdo->rollBack();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'edit-alumni', 'failed');
                $_SESSION['alert'] = 'Could not update alumni record (old school ID may already exist).';
            }
        }
    }

    header("Location: view.php?id={$id}");
    exit;
}

// -----------------------------------------------------------
// DELETE (requires current password)
// -----------------------------------------------------------
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $currentPassword = $_POST['current_password'] ?? '';

    if ($currentPassword === '') {
        $_SESSION['alert'] = 'Your password is required to delete this record.';
    } elseif (!verifyCurrentPassword($pdo, (int) $_SESSION['user_id'], $currentPassword)) {
        logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-alumni-auth-failed', 'failed');
        $_SESSION['alert'] = 'Incorrect password. Record was not deleted.';
    } else {
        $stmt = $pdo->prepare("SELECT old_school_id FROM alumni WHERE alumni_id = ? LIMIT 1");
        $stmt->execute([$id]);
        $oldSchoolId = $stmt->fetchColumn();

        if (!$oldSchoolId) {
            $_SESSION['alert'] = 'Alumni record not found.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("DELETE FROM alumni WHERE alumni_id = ?");
                $stmt->execute([$id]);
                $pdo->commit();

                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-alumni', 'success');
                $_SESSION['alert'] = "Alumni record '{$oldSchoolId}' deleted.";

            } catch (Exception $e) {
                $pdo->rollBack();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'delete-alumni', 'failed');
                $_SESSION['alert'] = 'Could not delete alumni record.';
            }
        }
    }

    header("Location: index.php");
    exit;
}

// -----------------------------------------------------------
// Fetch: single alumni for view / edit / delete
// -----------------------------------------------------------
$stmt = $pdo->prepare("
    SELECT alumni.*, users.user_username
    FROM alumni
    LEFT JOIN users ON users.user_id = alumni.user_id
    WHERE alumni.alumni_id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$selected = $stmt->fetch();

if (!$selected) {
    $_SESSION['alert'] = 'Alumni record not found.';
    header('Location: index.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Alumni Details</title>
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
        <a href="tracer-status.php">Tracer Status</a> |
        <a href="import.php">Import CSV</a>
    </nav>

    <hr>

    <!-- ============================= -->
    <!-- VIEW                          -->
    <!-- ============================= -->
    <?php if ($action === ''): ?>

        <h2>Alumni Details</h2>

        <table border="1" cellpadding="8">
            <tr><th>Old School ID</th><td><?= htmlspecialchars($selected['old_school_id']) ?></td></tr>
            <tr><th>First Name</th><td><?= htmlspecialchars($selected['first_name']) ?></td></tr>
            <tr><th>Middle Name</th><td><?= htmlspecialchars($selected['middle_name'] ?? '—') ?></td></tr>
            <tr><th>Last Name</th><td><?= htmlspecialchars($selected['last_name']) ?></td></tr>
            <tr><th>Name Extension</th><td><?= htmlspecialchars($selected['name_extension'] ?? '—') ?></td></tr>
            <tr><th>Email</th><td><?= htmlspecialchars($selected['email'] ?? '—') ?></td></tr>
            <tr><th>Board Resolution No</th><td><?= htmlspecialchars($selected['board_resolution_no'] ?? '—') ?></td></tr>
            <tr><th>Institute</th><td><?= htmlspecialchars($selected['institute'] ?? '—') ?></td></tr>
            <tr><th>Program Graduated</th><td><?= htmlspecialchars($selected['program_graduated'] ?? '—') ?></td></tr>
            <tr><th>Linked User</th><td><?= htmlspecialchars($selected['user_username'] ?? '—') ?></td></tr>
        </table>

        <p>
            <a href="view.php?id=<?= $id ?>&action=edit">Edit</a> |
            <a href="view.php?id=<?= $id ?>&action=delete">Delete</a> |
            <a href="../employment-survey.php?section=view&id=<?= $id ?>">Employment Survey</a> |
            <a href="index.php">Back to list</a>
        </p>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- EDIT                          -->
    <!-- ============================= -->
    <?php if ($action === 'edit'): ?>

        <h2>Edit Alumni</h2>

        <form method="POST" action="view.php?id=<?= $id ?>&action=edit">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="alumni_id" value="<?= $id ?>">

            <p><label>Old School ID</label><br>
            <input type="text" name="old_school_id" value="<?= htmlspecialchars($selected['old_school_id']) ?>" required></p>
            <p><label>First Name</label><br>
            <input type="text" name="first_name" value="<?= htmlspecialchars($selected['first_name']) ?>" required></p>
            <p><label>Middle Name</label><br>
            <input type="text" name="middle_name" value="<?= htmlspecialchars($selected['middle_name'] ?? '') ?>"></p>
            <p><label>Last Name</label><br>
            <input type="text" name="last_name" value="<?= htmlspecialchars($selected['last_name']) ?>" required></p>
            <p><label>Name Extension</label><br>
            <input type="text" name="name_extension" value="<?= htmlspecialchars($selected['name_extension'] ?? '') ?>"></p>
            <p><label>Email</label><br>
            <input type="email" name="email" value="<?= htmlspecialchars($selected['email'] ?? '') ?>"></p>
            <p><label>Board Resolution No</label><br>
            <input type="text" name="board_resolution_no" value="<?= htmlspecialchars($selected['board_resolution_no'] ?? '') ?>"></p>
            <p><label>Institute</label><br>
            <input type="text" name="institute" value="<?= htmlspecialchars($selected['institute'] ?? '') ?>"></p>
            <p><label>Program Graduated</label><br>
            <input type="text" name="program_graduated" value="<?= htmlspecialchars($selected['program_graduated'] ?? '') ?>"></p>

            <hr>

            <p>
                <label><strong>Confirm your password</strong></label><br>
                <input type="password" name="current_password" autocomplete="current-password" required>
            </p>

            <button type="submit">Save Changes</button>
            <a href="view.php?id=<?= $id ?>">Cancel</a>
        </form>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- DELETE                        -->
    <!-- ============================= -->
    <?php if ($action === 'delete'): ?>

        <h2>Delete Alumni</h2>

        <p>You are about to permanently delete this alumni record. <strong>Note: This will NOT delete their user account.</strong></p>

        <table border="1" cellpadding="8">
            <tr><th>Old School ID</th><td><?= htmlspecialchars($selected['old_school_id']) ?></td></tr>
            <tr><th>Name</th><td><?= htmlspecialchars(trim(
                    $selected['first_name'] . ' ' . ($selected['middle_name'] ?? '') . ' ' . 
                    $selected['last_name'] . (!empty($selected['name_extension']) ? ' ' . $selected['name_extension'] : '')
                )) ?></td></tr>
        </table>

        <p style="color: red;"><strong>This action cannot be undone.</strong></p>

        <form method="POST" action="view.php?id=<?= $id ?>&action=delete">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="alumni_id" value="<?= $id ?>">

            <p>
                <label><strong>Confirm your password</strong></label><br>
                <input type="password" name="current_password" autocomplete="current-password" required>
            </p>

            <button type="submit">Delete Permanently</button>
            <a href="view.php?id=<?= $id ?>">Cancel</a>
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