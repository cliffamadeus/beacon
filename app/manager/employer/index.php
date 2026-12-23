<?php

require '../../../config/config.php';

requireRole('manager');

requireCsrfToken();

$section = $_GET['section'] ?? 'list';
$action  = $_GET['action']  ?? '';

// -----------------------------------------------------------
// List of employers
// -----------------------------------------------------------
$employerList = $pdo->query("
    SELECT *
    FROM employers
    ORDER BY company_name ASC
")->fetchAll();

// -----------------------------------------------------------
// Update employer status (verify / reject)
// -----------------------------------------------------------
if ($action === 'verify' || $action === 'reject') {

    $id = (int) ($_GET['id'] ?? 0);

    $newStatus = $action === 'verify' ? 'verified' : 'rejected';

    $stmt = $pdo->prepare("UPDATE employers SET status = ? WHERE employer_id = ?");
    $stmt->execute([$newStatus, $id]);

    logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'update-employer-status', 'success');

    header("Location: index.php?section=list");
    exit;
}

// -----------------------------------------------------------
// ADD (create a new employer AND a user account)
// -----------------------------------------------------------
if ($section === 'add' && $action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $companyName   = trim($_POST['company_name'] ?? '');
    $contactPerson = trim($_POST['contact_person'] ?? '');
    $email         = trim($_POST['email'] ?? '');

    if ($companyName === '' || $email === '') {
        $_SESSION['alert'] = 'Company name and email are required.';
    } else {
        // Duplicate checks
        $stmt = $pdo->prepare("SELECT employer_id FROM employers WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);

        $stmt2 = $pdo->prepare("SELECT user_id FROM users WHERE user_email = ? LIMIT 1");
        $stmt2->execute([$email]);

        if ($stmt->fetch()) {
            $_SESSION['alert'] = 'That email is already registered to an employer.';
        } elseif ($stmt2->fetch()) {
            $_SESSION['alert'] = 'That email is already registered to a user account.';
        } else {
            // Generate a username from the email
            $username = explode('@', $email)[0];
            $baseUsername = $username;
            $counter = 1;
            while (true) {
                $stmtU = $pdo->prepare("SELECT user_id FROM users WHERE user_username = ?");
                $stmtU->execute([$username]);
                if (!$stmtU->fetch()) break;
                $username = $baseUsername . $counter;
                $counter++;
            }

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

                // 2. Create Employer
                $stmt = $pdo->prepare("
                    INSERT INTO employers (
                        company_name, contact_person, email, user_id, status
                    ) VALUES (?, ?, ?, ?, 'verified')
                ");
                $stmt->execute([$companyName, $contactPerson !== '' ? $contactPerson : null, $email, $newUserId]);

                $pdo->commit();

                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-employer', 'success');
                $_SESSION['alert'] = "Employer created. Login with the company email and temporary password password123.";

            } catch (Exception $e) {
                $pdo->rollBack();
                logActivity($pdo, $_SESSION['user_id'], $_SESSION['user_email'] ?? null, 'add-employer', 'failed');
                $_SESSION['alert'] = 'Could not create employer.';
            }
        }
    }

    header("Location: index.php?section=add");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manager Panel — Employers</title>
</head>
<body>

    <form method="POST" action="../../../auth/signout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <button type="submit">Sign Out</button>
    </form>

    <h1>Manager Panel — Employers</h1>

    <nav>
        <a href="../index.php">Back to Dashboard</a> |
        <a href="index.php?section=add">Add Employer</a>
    </nav>

    <hr>

    <?php if ($section === 'add'): ?>

        <h2>Add Employer</h2>

        <p>Creates an employer record and a linked user account with the temporary password <code>password123</code>.</p>

        <form method="POST" action="index.php?section=add&action=save">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">

            <p><label>Company Name</label><br><input type="text" name="company_name" required></p>
            <p><label>Contact Person</label><br><input type="text" name="contact_person"></p>
            <p><label>Email</label><br><input type="email" name="email" required></p>

            <button type="submit">Save &amp; Create Account</button>
            <a href="index.php">Cancel</a>
        </form>

    <?php endif; ?>

    <h2>Employers</h2>

    <?php if (empty($employerList)): ?>
        <p>No employer records yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>Company</th>
                    <th>Contact Person</th>
                    <th>Email</th>
                    <th>User Account</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employerList as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['company_name']) ?></td>
                        <td><?= htmlspecialchars($e['contact_person'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($e['email']) ?></td>
                        <td><?= htmlspecialchars($e['user_id'] ? 'Linked' : 'None') ?></td>
                        <td>
                            <?php
                                if ($e['status'] === 'verified') {
                                    echo '<span style="color: green;">verified</span>';
                                } elseif ($e['status'] === 'rejected') {
                                    echo '<span style="color: red;">rejected</span>';
                                } else {
                                    echo '<span style="color: orange;">pending</span>';
                                }
                            ?>
                        </td>
                        <td>
                            <a href="index.php?section=list&action=verify&id=<?= (int) $e['employer_id'] ?>">Verify</a> |
                            <a href="index.php?section=list&action=reject&id=<?= (int) $e['employer_id'] ?>">Reject</a>
                        </td>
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
