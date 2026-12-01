<?php
// supervisor_auth_check.php
header('Content-Type: application/json');
require_once 'auth.php';

$conn = db_connection();
$user = $_POST['username'] ?? '';
$pass = $_POST['password'] ?? '';
$stmt = $conn->prepare("SELECT id, username, display_name, password_hash FROM users WHERE username = ? AND role = 'supervisor' AND is_active = 1 LIMIT 1");
$stmt->bind_param('s', $user);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();

if ($account && password_verify($pass, $account['password_hash'])) {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $account['id'],
        'username' => $account['username'],
        'display_name' => $account['display_name'],
        'role' => 'supervisor'
    ];
    echo json_encode(["status" => "SUCCESS", "message" => "Login successful"]);
} else {
    http_response_code(401);
    echo json_encode(["status" => "ERROR", "message" => "Invalid supervisor credentials"]);
}
?>
