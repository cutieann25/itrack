<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/student_auth_helpers.php';

function student_auth_response($status_code, $payload) {
    http_response_code($status_code);
    echo json_encode($payload);
    exit();
}

function student_auth_issue_response($conn, $student) {
    $token = issue_student_bearer_token($conn, (int)$student['id']);
    student_auth_response(200, [
        'status' => 'APPROVED',
        'token' => $token,
        'student_id' => (int)$student['id'],
        'student_name' => $student['student_name'],
        'strand' => $student['strand']
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    student_auth_response(405, ['status' => 'ERROR', 'message' => 'POST is required.']);
}

try {
    $conn = project_db_connection();
    $action = trim($_POST['action'] ?? '');

    if ($action === 'login') {
        $student_name = trim($_POST['student_name'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($student_name === '' || $password === '' || strlen($password) > 128) {
            student_auth_response(400, ['status' => 'ERROR', 'message' => 'Student name and password are required.']);
        }

        $stmt = $conn->prepare("SELECT id, student_name, strand, password_hash, status
            FROM students
            WHERE LOWER(TRIM(student_name)) = LOWER(TRIM(?))
            ORDER BY id ASC");
        if (!$stmt) {
            throw new RuntimeException('Unable to look up student account.');
        }
        $stmt->bind_param('s', $student_name);
        if (!$stmt->execute()) {
            throw new RuntimeException('Unable to look up student account.');
        }
        $result = $stmt->get_result();
        $matches = [];
        $pending = false;
        while ($row = $result->fetch_assoc()) {
            if (strtoupper($row['status']) !== 'APPROVED') {
                $pending = true;
                continue;
            }
            if (!empty($row['password_hash']) && password_verify($password, $row['password_hash'])) {
                $matches[] = $row;
            }
        }
        $stmt->close();

        if (count($matches) !== 1) {
            student_auth_response(401, [
                'status' => 'ERROR',
                'message' => $pending ? 'Your account is awaiting coordinator approval.' : 'Invalid student name or password.'
            ]);
        }

        student_auth_issue_response($conn, $matches[0]);
    }

    if ($action === 'activate') {
        $activation_code = strtolower(trim($_POST['activation_code'] ?? ''));
        $password = $_POST['password'] ?? '';
        if (!preg_match('/^[a-f0-9]{32}$/', $activation_code) || strlen($password) < 8 || strlen($password) > 128) {
            student_auth_response(400, ['status' => 'ERROR', 'message' => 'Enter a valid activation code and a password between 8 and 128 characters.']);
        }

        $activation_hash = hash('sha256', $activation_code);
        $stmt = $conn->prepare("SELECT id, student_name, strand
            FROM students
            WHERE activation_code_hash = ? AND activation_expires_at > UTC_TIMESTAMP()
              AND status = 'APPROVED'
            LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException('Unable to validate activation code.');
        }
        $stmt->bind_param('s', $activation_hash);
        if (!$stmt->execute()) {
            throw new RuntimeException('Unable to validate activation code.');
        }
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$student) {
            student_auth_response(401, ['status' => 'ERROR', 'message' => 'This code can no longer be used. If you already created a password, sign in instead. Otherwise, ask your coordinator for a new activation code.']);
        }

        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        try {
            $update = $conn->prepare("UPDATE students
                SET password_hash = ?, activation_code_hash = NULL, activation_expires_at = NULL
                WHERE id = ? AND activation_code_hash = ? AND activation_expires_at > UTC_TIMESTAMP()
                  AND status = 'APPROVED'");
            if (!$update) {
                throw new RuntimeException('Unable to activate student account.');
            }
            $update->bind_param('sis', $password_hash, $student['id'], $activation_hash);
            if (!$update->execute()) {
                $update->close();
                throw new RuntimeException('Unable to activate student account.');
            }
            if ($update->affected_rows !== 1) {
                $update->close();
                $conn->rollback();
                student_auth_response(409, ['status' => 'ERROR', 'message' => 'This code is no longer active. If you already created a password, sign in; otherwise, ask your coordinator for a new activation code.']);
            }
            $update->close();

            $revoke = $conn->prepare('UPDATE student_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE student_id = ? AND revoked_at IS NULL');
            if (!$revoke) {
                throw new RuntimeException('Unable to revoke previous student access tokens.');
            }
            $revoke->bind_param('i', $student['id']);
            if (!$revoke->execute()) {
                $revoke->close();
                throw new RuntimeException('Unable to revoke previous student access tokens.');
            }
            $revoke->close();
            $token = issue_student_bearer_token($conn, (int)$student['id']);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }

        student_auth_response(200, [
            'status' => 'APPROVED',
            'token' => $token,
            'student_id' => (int)$student['id'],
            'student_name' => $student['student_name'],
            'strand' => $student['strand']
        ]);
    }

    if ($action === 'logout') {
        $token = student_bearer_token();
        if ($token !== null) {
            $token_hash = hash('sha256', $token);
            $stmt = $conn->prepare('UPDATE student_api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = ? AND revoked_at IS NULL');
            if (!$stmt) {
                throw new RuntimeException('Unable to sign out student account.');
            }
            $stmt->bind_param('s', $token_hash);
            if (!$stmt->execute()) {
                throw new RuntimeException('Unable to sign out student account.');
            }
            $stmt->close();
        }
        student_auth_response(200, ['status' => 'SUCCESS', 'message' => 'Signed out.']);
    }

    student_auth_response(400, ['status' => 'ERROR', 'message' => 'Invalid action.']);
} catch (Throwable $e) {
    error_log('Student authentication failed: ' . $e->getMessage());
    student_auth_response(500, ['status' => 'ERROR', 'message' => 'Authentication could not be completed.']);
}
