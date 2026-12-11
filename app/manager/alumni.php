<?php

require '../../config/config.php';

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
// Fetch: single alumni for view / edit / delete
// -----------------------------------------------------------
$selected = null;

if (in_array($section, ['view', 'edit', 'delete'], true) && $action === '') {
    $id = (int) ($_GET['id'] ?? 0);

    if ($id > 0) {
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
            header('Location: alumni.php');
            exit;
        }
    }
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

    // Generate a username from the email (e.g., juan.delacruz@example.com -> juan.delacruz)
    $username = explode('@', $email)[0];
    
    // Ensure username is unique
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
        // Duplicate old_school_id or email check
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

                // 1. Create the User Account
                // Default password: password123 (must change on first login)
                $stmt = $pdo->prepare("
                    INSERT INTO users (
                        user_email, user_username, user_password, user_role, user_verified, user_must_change_password
                    ) VALUES (?, ?, ?, 'user', 1, 1)
                ");
                $stmt->execute([$email, $username, password_hash('password123', PASSWORD_DEFAULT)]);
                $newUserId = (int) $pdo->lastInsertId();

                // 2. Assign the 'alumni' profile
                // (Assuming profile_key = 'alumni' exists in the profiles table)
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

                // 3. Create the Alumni Record and link to the User
                $stmt = $pdo->prepare("
                    INSERT INTO alumni (
                        user_id, old_school_id, first_name, middle_name, last_name, name_extension, 
                        email, board_resolution_no, institute, program_graduated
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $newUserId,
                    $oldSchoolId,
                    $firstName,
                    $middleName !== '' ? $middleName : null,
                    $lastName,
                    $nameExtension !== '' ? $nameExtension : null,
                    $email,
                    $boardResolutionNo !== '' ? $boardResolutionNo : null,
                    $institute !== '' ? $institute : null,
                    $programGraduated !== '' ? $programGraduated : null,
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
        header("Location: alumni.php?section=view&id={$newId}");
    } else {
        header("Location: alumni.php?section=add");
    }
    exit;
}

// -----------------------------------------------------------
// EDIT (requires current password)
// -----------------------------------------------------------
if ($section === 'edit' && $action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) ($_POST['alumni_id'] ?? 0);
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

    if ($id <= 0) {
        $_SESSION['alert'] = 'Invalid alumni record.';
    } elseif ($currentPassword === '') {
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

    header("Location: alumni.php?section=view&id={$id}");
    exit;
}

// -----------------------------------------------------------
// DELETE (requires current password)
// -----------------------------------------------------------
if ($section === 'delete' && $action === 'confirm' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) ($_POST['alumni_id'] ?? 0);
    $currentPassword = $_POST['current_password'] ?? '';

    if ($id <= 0) {
        $_SESSION['alert'] = 'Invalid alumni record.';
    } elseif ($currentPassword === '') {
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

    header("Location: alumni.php");
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Panel — Alumni</title>
</head>
<body>

    <form method="POST" action="../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Alumni</h1>

    <nav>
        <a href="index.php?section=profiles">Profiles</a> |
        <a href="index.php?section=team">My Team</a>   |
        <a href="alumni.php">Alumni Management</a>     |
        <a href="alumni-import.php">Import Alumni</a>
    </nav>

    <hr>

    <!-- ============================= -->
    <!-- LIST                          -->
    <!-- ============================= -->
    <?php if ($section === 'list'): ?>

        <h2>Alumni Registry</h2>

        <p>
            <a href="alumni.php?section=add">Add Alumni</a> |
            <a href="alumni-import.php">Import CSV</a>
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
                                <a href="alumni.php?section=view&id=<?= (int) $a['alumni_id'] ?>">Select</a>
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

        <form method="POST" action="alumni.php?section=add&action=save">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

            <p>
                <label>Old School ID</label><br>
                <input type="text" name="old_school_id" required>
            </p>
            <p>
                <label>First Name</label><br>
                <input type="text" name="first_name" required>
            </p>
            <p>
                <label>Middle Name</label><br>
                <input type="text" name="middle_name">
            </p>
            <p>
                <label>Last Name</label><br>
                <input type="text" name="last_name" required>
            </p>
            <p>
                <label>Name Extension</label><br>
                <input type="text" name="name_extension" placeholder="Jr., Sr., III">
            </p>
            <p>
                <label>Email</label><br>
                <input type="email" name="email" required>
            </p>
            <p>
                <label>Board Resolution No</label><br>
                <input type="text" name="board_resolution_no">
            </p>
            <p>
                <label>Institute</label><br>
                <input type="text" name="institute">
            </p>
            <p>
                <label>Program Graduated</label><br>
                <input type="text" name="program_graduated">
            </p>

            <button type="submit">Save &amp; Create Account</button>
            <a href="alumni.php">Cancel</a>
        </form>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- VIEW                          -->
    <!-- ============================= -->
    <?php if ($section === 'view' && $selected): ?>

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
            <a href="alumni.php?section=edit&id=<?= (int) $selected['alumni_id'] ?>">Edit</a> |
            <a href="alumni.php?section=delete&id=<?= (int) $selected['alumni_id'] ?>">Delete</a> |
            <a href="alumni.php">Back to list</a>
        </p>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- EDIT                          -->
    <!-- ============================= -->
    <?php if ($section === 'edit' && $selected): ?>

        <h2>Edit Alumni</h2>

        <form method="POST" action="alumni.php?section=edit&action=save">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="alumni_id" value="<?= (int) $selected['alumni_id'] ?>">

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
            <a href="alumni.php?section=view&id=<?= (int) $selected['alumni_id'] ?>">Cancel</a>
        </form>

    <?php endif; ?>

    <!-- ============================= -->
    <!-- DELETE                        -->
    <!-- ============================= -->
    <?php if ($section === 'delete' && $selected): ?>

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

        <form method="POST" action="alumni.php?section=delete&action=confirm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="alumni_id" value="<?= (int) $selected['alumni_id'] ?>">

            <p>
                <label><strong>Confirm your password</strong></label><br>
                <input type="password" name="current_password" autocomplete="current-password" required>
            </p>

            <button type="submit">Delete Permanently</button>
            <a href="alumni.php?section=view&id=<?= (int) $selected['alumni_id'] ?>">Cancel</a>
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