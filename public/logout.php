<?php
session_start();
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/Logger.php';

// Log the logout action
if (isset($_SESSION['employee_id'])) {
    $employee_id = $_SESSION['employee_id'];
    $username = $_SESSION['user']['kullaniciadi'] ?? 'Unknown';
    
    // Log to user_audit_log table
    try {
        log_user_action('LOGOUT', [
            'employee_id' => $employee_id,
            'username' => $username,
            'logout_time' => date('Y-m-d H:i:s'),
            'session_duration' => time() - ($_SESSION['login_time'] ?? time()),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        error_log("Failed to log logout action: " . $e->getMessage());
    }
    
    // Structured log via Logger
    try {
        Logger::getInstance()->info('User logout', [
            'employee_id' => $employee_id,
            'username' => $username,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        // swallow
    }
}

// Destroy all session data
$_SESSION = array();

// If it's desired to kill the session, also delete the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Finally, destroy the session
session_destroy();

// Redirect to login page
header('Location: login.php');
exit;
?> 