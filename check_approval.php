<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php';

try {
    $conn = project_db_connection();

    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    $student_name = trim($_POST['student_name'] ?? $_GET['student_name'] ?? '');
    $strand = trim($_POST['strand'] ?? $_GET['strand'] ?? '');
    $device_id = trim($_POST['device_id'] ?? $_GET['device_id'] ?? '');

    // 1. Keep your Auto-table creation
    $conn->query("CREATE TABLE IF NOT EXISTS students (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_name VARCHAR(255) NOT NULL,
        strand VARCHAR(100),
        dob VARCHAR(50),
        gender VARCHAR(20),
        address TEXT,
        phone VARCHAR(50),
        email VARCHAR(100),
        parents VARCHAR(255),
        password_hash VARCHAR(255) DEFAULT NULL,
        activation_code_hash CHAR(64) DEFAULT NULL,
        activation_expires_at DATETIME DEFAULT NULL,
        device_id VARCHAR(255),
        status VARCHAR(50) DEFAULT 'PENDING',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // -------------------------------------------------------------
    // ACTION: REGISTER
    // -------------------------------------------------------------
    if ($action === 'register') {
        if (empty($student_name)) {
            echo json_encode(['status' => 'ERROR', 'message' => 'Student name is required']);
            exit();
        }

        // NEW: Strict Check 1 - Is Name Taken?
        $name_check = $conn->prepare("SELECT id FROM students WHERE LOWER(TRIM(student_name)) = LOWER(TRIM(?)) LIMIT 1");
        $name_check->bind_param('s', $student_name);
        $name_check->execute();
        if ($name_check->get_result()->num_rows > 0) {
            echo json_encode(['status' => 'EXISTS', 'message' => 'Error: This name is already existing.']);
            exit();
        }

        // NEW: Strict Check 2 - Is Device Taken?
        if (!empty($device_id)) {
            $dev_check = $conn->prepare("SELECT student_name FROM students WHERE device_id = ? AND device_id != '' LIMIT 1");
            $dev_check->bind_param('s', $device_id);
            $dev_check->execute();
            $dev_res = $dev_check->get_result();
            if ($row = $dev_res->fetch_assoc()) {
                echo json_encode([
                    'status' => 'EXISTS',
                    'message' => 'Error: This phone is already registered to ' . $row['student_name']
                ]);
                exit();
            }
        }

        // Proceed with original registration logic
        $dob = trim($_POST['dob'] ?? $_GET['dob'] ?? '') ?: null;
        $gender = trim($_POST['gender'] ?? $_GET['gender'] ?? '');
        $address = trim($_POST['address'] ?? $_GET['address'] ?? '');
        $phone = trim($_POST['phone'] ?? $_GET['phone'] ?? '');
        $email = trim($_POST['email'] ?? $_GET['email'] ?? '');
        $parents = trim($_POST['parents'] ?? $_GET['parents'] ?? '');
        $password = $_POST['password'] ?? '';
        
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $status = 'PENDING';

        $insert_stmt = $conn->prepare('INSERT INTO students (student_name, strand, dob, gender, address, phone, email, parents, password_hash, device_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert_stmt->bind_param('sssssssssss', $student_name, $strand, $dob, $gender, $address, $phone, $email, $parents, $password_hash, $device_id, $status);

        if ($insert_stmt->execute()) {
            echo json_encode(['status' => 'PENDING', 'message' => 'Registration submitted. Waiting for approval.']);
        } else {
            echo json_encode(['status' => 'ERROR', 'message' => 'Insert failed: ' . $insert_stmt->error]);
        }
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: CHECK
    // -------------------------------------------------------------
    if ($action === 'check') {
        $stmt = $conn->prepare("SELECT student_name, status, strand FROM students WHERE LOWER(TRIM(student_name)) = LOWER(TRIM(?)) OR (device_id = ? AND device_id != '') LIMIT 1");
        $stmt->bind_param('ss', $student_name, $device_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            echo json_encode([
                'status' => strtoupper($row['status']),
                'strand' => $row['strand'],
                'student_name' => $row['student_name'],
                'message' => 'Status retrieved successfully'
            ]);
        } else {
            echo json_encode(['status' => 'NOT_REGISTERED', 'message' => 'No account found.']);
        }
        exit();
    }

} catch (Throwable $e) {
    echo json_encode(['status' => 'ERROR', 'message' => 'Server error: ' . $e->getMessage()]);
}
