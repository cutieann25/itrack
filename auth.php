<?php
// auth.php
require_once __DIR__ . '/db_config.php';

ini_set('session.gc_maxlifetime', '1200');
ini_set('session.cookie_lifetime', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db_connection() {
    return project_db_connection();
}

function current_user() {
    return isset($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_login($roles = []) {
    $user = current_user();

    if ($user) {
        $now = time();
        $last_activity = isset($_SESSION['last_activity']) ? (int)$_SESSION['last_activity'] : $now;

        if ($now - $last_activity >= 1200) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $cookie = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
            }
            session_destroy();
            header('Location: login.php?timeout=1');
            exit;
        }

        $_SESSION['last_activity'] = $now;
    }

    if (!$user) {
        header('Location: login.php');
        exit;
    }
    
    if (!empty($roles) && !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('You do not have permission to view this page.');
    }
    return $user;
}

function redirect_for_role($role) {
    header('Location: ' . ($role === 'supervisor' ? 'supervisor.php' : 'dashboard.php'));
    exit;
}
?>
