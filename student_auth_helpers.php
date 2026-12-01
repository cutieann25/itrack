<?php

function student_bearer_token() {
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($authorization === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $authorization = $value;
                break;
            }
        }
    }

    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authorization), $matches)) {
        return null;
    }

    return strtolower($matches[1]);
}

function student_from_bearer_token($conn) {
    $token = student_bearer_token();
    if ($token === null) {
        return null;
    }

    $token_hash = hash('sha256', $token);
    $stmt = $conn->prepare("SELECT s.id, s.student_name, s.strand
        FROM student_api_tokens AS t
        INNER JOIN students AS s ON s.id = t.student_id
        WHERE t.token_hash = ? AND t.revoked_at IS NULL
          AND t.expires_at > UTC_TIMESTAMP() AND s.status = 'APPROVED'
        LIMIT 1");
    if (!$stmt) {
        throw new RuntimeException('Unable to validate student access token.');
    }
    $stmt->bind_param('s', $token_hash);
    if (!$stmt->execute()) {
        throw new RuntimeException('Unable to validate student access token.');
    }

    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $student ?: null;
}

function issue_student_bearer_token($conn, $student_id) {
    $token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $token);
    $expires_at = gmdate('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));

    $stmt = $conn->prepare('INSERT INTO student_api_tokens (student_id, token_hash, expires_at) VALUES (?, ?, ?)');
    if (!$stmt) {
        throw new RuntimeException('Unable to create student access token.');
    }
    $stmt->bind_param('iss', $student_id, $token_hash, $expires_at);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to create student access token.');
    }
    $stmt->close();
    return $token;
}
