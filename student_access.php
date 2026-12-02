<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/student_record_helpers.php';
require_login(['coordinator']);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
$conn = db_connection();

if (empty($_SESSION['student_access_csrf'])) {
    $_SESSION['student_access_csrf'] = bin2hex(random_bytes(32));
}

$issued_code = '';
$issued_student_name = '';
$error = '';
$success = $_SESSION['student_access_message'] ?? '';
unset($_SESSION['student_access_message']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $student_id = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    if (!hash_equals($_SESSION['student_access_csrf'], $csrf) || !$student_id) {
        http_response_code(400);
        $error = 'Invalid request. Refresh the page and try again.';
    } elseif ($action === 'delete_student') {
        try {
            delete_student_record($conn, $student_id);
            $_SESSION['student_access_message'] = 'Student record and related data deleted.';
            header('Location: student_access.php');
            exit();
        } catch (Throwable $e) {
            error_log('Student record deletion from access page failed: ' . $e->getMessage());
            http_response_code(500);
            $error = 'Unable to delete student record.';
        }
    } elseif ($action !== 'issue_activation_code') {
        http_response_code(400);
        $error = 'Invalid request. Refresh the page and try again.';
    } else {
        $lookup = $conn->prepare("SELECT id, student_name FROM students WHERE id = ? AND status = 'APPROVED' LIMIT 1");
        $lookup->bind_param('i', $student_id);
        $lookup->execute();
        $student = $lookup->get_result()->fetch_assoc();
        $lookup->close();

        if (!$student) {
            http_response_code(404);
            $error = 'Approved student account not found.';
        } else {
            $issued_student_name = $student['student_name'];
            $issued_code = bin2hex(random_bytes(16));
            $code_hash = hash('sha256', $issued_code);
            $conn->begin_transaction();
            try {
                $update = $conn->prepare("UPDATE students
                    SET password_hash = NULL, activation_code_hash = ?, activation_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
                    WHERE id = ? AND status = 'APPROVED'");
                if (!$update) {
                    throw new RuntimeException('Unable to prepare student activation code.');
                }
                $update->bind_param('si', $code_hash, $student_id);
                if (!$update->execute() || $update->affected_rows !== 1) {
                    $update->close();
                    throw new RuntimeException('Unable to create student activation code.');
                }
                $update->close();

                $revoke = $conn->prepare('UPDATE student_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE student_id = ? AND revoked_at IS NULL');
                if (!$revoke) {
                    throw new RuntimeException('Unable to prepare student token revocation.');
                }
                $revoke->bind_param('i', $student_id);
                if (!$revoke->execute()) {
                    $revoke->close();
                    throw new RuntimeException('Unable to revoke existing student tokens.');
                }
                $revoke->close();
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Unable to issue student activation code: ' . $e->getMessage());
                http_response_code(500);
                $issued_code = '';
                $error = 'Unable to create an activation code. Please try again.';
            }
        }
    }
}

$students = [];
$result = $conn->query("SELECT id, student_name, strand, password_hash
    FROM students
    WHERE status = 'APPROVED'
    ORDER BY student_name");
if (!$result) {
    error_log('Unable to list approved students for access management: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load approved students.');
}
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student App Access - i-Tracker</title>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet">
    <link rel="stylesheet" href="coordinator_sidebar.css">
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #f8fafc; color: #172554; }
        main { max-width: 1000px; margin: 32px auto; padding: 24px; }
        .card { background: #fff; border: 1px solid #dbeafe; border-radius: 12px; padding: 20px; margin: 16px 0; }
        .row { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        button { border: 0; border-radius: 8px; padding: 10px 14px; color: #fff; background: #1d4ed8; cursor: pointer; }
        .code { padding: 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; font-family: monospace; overflow-wrap: anywhere; }
        .error { color: #b91c1c; }
        small { color: #64748b; }
    </style>
</head>
<body>
<div class="coordinator-shell">
<?php require __DIR__ . '/coordinator_sidebar.php'; ?>
<main class="coordinator-content">
    <h1>Student App Access</h1>
    <p>Generate a one-time activation code for an approved student. Share it directly with that student. It expires after 24 hours and can be used once to set or reset their app password.</p>
    <?php if ($error !== ''): ?><p class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
    <?php if ($issued_code !== ''): ?>
        <section class="card">
            <strong>Activation code for <?php echo htmlspecialchars($issued_student_name, ENT_QUOTES, 'UTF-8'); ?>. Show it to the student now; it will not be displayed again.</strong>
            <p class="code"><?php echo htmlspecialchars($issued_code, ENT_QUOTES, 'UTF-8'); ?></p>
        </section>
    <?php endif; ?>
    <?php if (!$students): ?><p>No approved students were found.</p><?php endif; ?>
    <p>Double-click a student card to delete the record and its related data.</p>
    <?php foreach ($students as $student): ?>
        <section class="card row" data-delete-student data-student-name="<?php echo htmlspecialchars($student['student_name'], ENT_QUOTES, 'UTF-8'); ?>">
            <div>
                <strong><?php echo htmlspecialchars($student['student_name'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                <small><?php echo htmlspecialchars($student['strand'] ?? '', ENT_QUOTES, 'UTF-8'); ?> · <?php echo empty($student['password_hash']) ? 'App password not set' : 'App password set'; ?></small>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="issue_activation_code">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['student_access_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="student_id" value="<?php echo (int)$student['id']; ?>">
                <button type="submit">Issue / reset activation code</button>
            </form>
            <form method="post" data-delete-form hidden>
                <input type="hidden" name="action" value="delete_student">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['student_access_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="student_id" value="<?php echo (int)$student['id']; ?>">
            </form>
        </section>
    <?php endforeach; ?>
</main>
</div>
<script>
document.querySelectorAll('[data-delete-student]').forEach(function (card) {
    card.addEventListener('dblclick', function (event) {
        if (event.target.closest('button, form, a, input, select, textarea, label')) {
            return;
        }

        var studentName = card.dataset.studentName;
        if (window.confirm('Permanently delete ' + studentName + ' and all related attendance, evaluation, assignment, and access data?')) {
            card.querySelector('[data-delete-form]').submit();
        }
    });
});
</script>
</body>
</html>
