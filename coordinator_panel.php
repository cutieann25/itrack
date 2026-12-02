<?php
require_once 'auth.php';
require_once __DIR__ . '/student_record_helpers.php';
require_login(['coordinator']);

$conn = project_db_connection();

if (empty($_SESSION['student_approval_csrf'])) {
    $_SESSION['student_approval_csrf'] = bin2hex(random_bytes(32));
}
$approval_message = $_SESSION['student_approval_message'] ?? '';
unset($_SESSION['student_approval_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_student') {
    $csrf = $_POST['csrf_token'] ?? '';
    $student_id = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
    if (!hash_equals($_SESSION['student_approval_csrf'], $csrf) || !$student_id) {
        http_response_code(400);
        exit('Invalid student deletion request.');
    }

    try {
        delete_student_record($conn, $student_id);
        $_SESSION['student_approval_message'] = 'Student record and related data deleted.';
        header('Location: coordinator_panel.php');
        exit();
    } catch (Throwable $e) {
        error_log('Student record deletion failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to delete student record.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $csrf = $_POST['csrf_token'] ?? '';
    $student_id = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
    $new_status = $_POST['status'] ?? '';
    if (!hash_equals($_SESSION['student_approval_csrf'], $csrf) || !$student_id || !in_array($new_status, ['APPROVED', 'REJECTED'], true)) {
        http_response_code(400);
        exit('Invalid approval request.');
    }

    $conn->begin_transaction();
    try {
        $update = $conn->prepare('UPDATE students SET status = ? WHERE id = ?');
        if (!$update) {
            throw new RuntimeException('Unable to prepare student status update.');
        }
        $update->bind_param('si', $new_status, $student_id);
        if (!$update->execute()) {
            throw new RuntimeException('Unable to update student approval status.');
        }
        if ($update->affected_rows === 0) {
            $exists = $conn->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
            $exists->bind_param('i', $student_id);
            $exists->execute();
            $student_exists = $exists->get_result()->num_rows > 0;
            $exists->close();
            if (!$student_exists) {
                throw new RuntimeException('Student account was not found.');
            }
        }
        $update->close();

        if ($new_status === 'REJECTED') {
            $revoke = $conn->prepare("UPDATE student_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE student_id = ? AND revoked_at IS NULL");
            if (!$revoke) {
                throw new RuntimeException('Unable to prepare student token revocation.');
            }
            $revoke->bind_param('i', $student_id);
            if (!$revoke->execute()) {
                throw new RuntimeException('Unable to revoke rejected student access.');
            }
            $revoke->close();

            $clear_code = $conn->prepare('UPDATE students SET activation_code_hash = NULL, activation_expires_at = NULL WHERE id = ?');
            if (!$clear_code) {
                throw new RuntimeException('Unable to clear student activation code.');
            }
            $clear_code->bind_param('i', $student_id);
            if (!$clear_code->execute()) {
                throw new RuntimeException('Unable to clear student activation code.');
            }
            $clear_code->close();
        }

        $conn->commit();
        $_SESSION['student_approval_message'] = 'Student status updated to ' . strtolower($new_status) . '.';
        header('Location: coordinator_panel.php');
        exit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Student approval update failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to update student approval status.');
    }
}

$result = $conn->query('SELECT id, student_name, strand, gender, dob, phone, parents, status, created_at FROM students ORDER BY created_at DESC');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coordinator Student Approval Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" rel="stylesheet">
    <link rel="stylesheet" href="coordinator_sidebar.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f0f2f5;
            margin: 0;
            padding: 0;
        }
        .coordinator-content { min-width: 0; padding: 24px; }
        .container {
            width: 100%;
            max-width: 1400px;
            min-height: calc(100vh - 48px);
            box-sizing: border-box;
            margin: 0 auto;
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        }
        h2 {
            color: #1A237E;
            border-bottom: 2px solid #1A237E;
            padding-bottom: 10px;
            margin-top: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            table-layout: fixed;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            overflow-wrap: anywhere;
            vertical-align: top;
        }
        th {
            font-size: 13px;
        }
        td {
            font-size: 13px;
        }
        th {
            background: #1A237E;
            color: white;
        }
        .status-PENDING {
            color: #f39c12;
            font-weight: bold;
        }
        .status-APPROVED {
            color: #27ae60;
            font-weight: bold;
        }
        .status-REJECTED {
            color: #c0392b;
            font-weight: bold;
        }
        .btn {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 6px;
            color: white;
            text-decoration: none;
            font-size: 14px;
            margin-right: 6px;
        }
        .btn-dashboard {
            background: #546e7a;
            margin-bottom: 16px;
        }
        .btn:hover {
            opacity: 0.9;
        }
        @media (max-width: 700px) {
            body {
                padding: 12px;
            }
            .container {
                padding: 16px;
            }
            th, td {
                padding: 8px 5px;
                font-size: 11px;
            }
            th {
                font-size: 10px;
            }
            .btn {
                padding: 6px 7px;
                font-size: 11px;
            }
        }

        :root {
            --reference-purple: #dc2626;
            --reference-purple-dark: #991b1b;
            --reference-purple-soft: #fef2f2;
            --reference-page: #fff7f7;
            --reference-line: #fee2e2;
        }
        body { background: var(--reference-page); color: #3f1d1d; }
        .coordinator-content { background: var(--reference-page); padding: 34px 42px 42px; }
        .container { max-width: none; min-height: 0; padding: 28px; border: 1px solid var(--reference-line); border-radius: 12px; box-shadow: 0 10px 26px rgba(127, 29, 29, .06); }
        h2 { color: var(--reference-purple); border-bottom-color: var(--reference-purple); }
        table { margin-top: 24px; border-collapse: separate; border-spacing: 0 6px; }
        th { background: var(--reference-purple); color: #fff; border: 0; }
        th:first-child { border-radius: 8px 0 0 8px; }
        th:last-child { border-radius: 0 8px 8px 0; }
        td { background: #fffafa; border-bottom: 1px solid var(--reference-line); }
        .status-PENDING { color: #a16207; }
        .btn-dashboard { background: var(--reference-purple); }
        .action-cell { min-width: 150px; }
        .action-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .action-form { margin: 0; }
        .action-status {
            font-weight: 700;
        }
        .action-status-approved { color: #15803d; }
        .action-status-rejected { color: #b91c1c; }
        .action-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 8px 14px;
            border: 1px solid transparent;
            border-radius: 8px;
            font: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background-color .15s ease, box-shadow .15s ease, transform .15s ease;
        }
        .action-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(63, 29, 29, .14);
        }
        .action-button:focus-visible {
            outline: 3px solid #fca5a5;
            outline-offset: 2px;
        }
        .action-approve {
            background: #15803d;
            color: #fff;
        }
        .action-approve:hover { background: #166534; }
        .action-reject {
            background: #fff;
            border-color: #fecaca;
            color: #b91c1c;
        }
        .action-reject:hover {
            background: #b91c1c;
            border-color: #b91c1c;
            color: #fff;
        }
        @media (max-width: 700px) {
            .action-controls { align-items: stretch; }
            .action-form { flex: 1 1 100%; }
            .action-button { width: 100%; min-height: 40px; }
        }
    </style>
</head>
<body>
    <div class="coordinator-shell">
        <?php include 'coordinator_sidebar.php'; ?>
        <main class="coordinator-content">
        <div class="container">
        <a href="dashboard.php" class="btn btn-dashboard">&larr; Back to Dashboard</a>
        <h2>Coordinator Student Approval Dashboard</h2>
        <p>Review and manage student access requests for the iTracker system.</p>
        <p>Double-click a student row to delete the record and its related data.</p>
        <?php if ($approval_message !== ''): ?><p role="status"><?php echo htmlspecialchars($approval_message, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Student Full Name</th>
                    <th>Strand</th>
                    <th>Gender</th>
                    <th>Birth Date</th>
                    <th>Contact Number</th>
                    <th>Parents/Guardian</th>
                    <th>Status</th>
                    <th>Submitted</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr data-delete-student data-student-name="<?php echo htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <td><strong><?php echo htmlspecialchars($row['student_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['strand']); ?></td>
                            <td><?php echo htmlspecialchars($row['gender'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($row['dob'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($row['phone'] ?? ''); ?></td>
                            <td><?php echo nl2br(htmlspecialchars($row['parents'] ?? '')); ?></td>
                            <td><span class="status-<?php echo htmlspecialchars($row['status']); ?>"><?php echo htmlspecialchars($row['status'] === 'APPROVED' ? 'Recorded' : $row['status']); ?></span></td>
                            <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                            <td class="action-cell">
                                <div class="action-controls">
                                <?php if ($row['status'] === 'APPROVED'): ?>
                                    <span class="action-status action-status-approved">Approved</span>
                                <?php elseif ($row['status'] === 'REJECTED'): ?>
                                    <span class="action-status action-status-rejected">Rejected</span>
                                <?php else: ?>
                                    <form method="post" class="action-form">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['student_approval_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="student_id" value="<?php echo (int)$row['id']; ?>">
                                        <input type="hidden" name="status" value="APPROVED">
                                        <button type="submit" class="action-button action-approve">Approve</button>
                                    </form>
                                    <form method="post" class="action-form">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['student_approval_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="student_id" value="<?php echo (int)$row['id']; ?>">
                                        <input type="hidden" name="status" value="REJECTED">
                                        <button type="submit" class="action-button action-reject">Reject</button>
                                    </form>
                                <?php endif; ?>
                                    <form method="post" class="delete-form" data-delete-form hidden>
                                        <input type="hidden" name="action" value="delete_student">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['student_approval_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="student_id" value="<?php echo (int)$row['id']; ?>">
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" style="text-align:center; color:#777;">No student records found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
        </main>
    </div>
<script>
document.querySelectorAll('[data-delete-student]').forEach(function (row) {
    row.addEventListener('dblclick', function (event) {
        if (event.target.closest('button, form, a, input, select, textarea, label')) {
            return;
        }

        var studentName = row.dataset.studentName;
        if (window.confirm('Permanently delete ' + studentName + ' and all related attendance, evaluation, assignment, and access data?')) {
            row.querySelector('[data-delete-form]').submit();
        }
    });
});
</script>
</body>
</html>
<?php $conn->close(); ?>
