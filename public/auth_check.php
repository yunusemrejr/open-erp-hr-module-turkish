<?php
/**
 * YUNUS ERP HR System - Authentication Check
 * Verifies if user is authenticated with the global system
 * Uses session-based permission checking (no database queries)
 */

session_start();
require_once __DIR__ . '/../includes/Permissions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';

// Check if user is authenticated
if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
    // Not authenticated - redirect to login
    require_once __DIR__ . '/../includes/Config.php';
    $config = Config::getInstance();
    
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if session has required data
if (!isset($_SESSION['employee_id']) || !isset($_SESSION['permissions'])) {
    // Session data missing - redirect to login
    session_destroy();
    require_once __DIR__ . '/../includes/Config.php';
    $config = Config::getInstance();
    
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if user has any HR permissions
if (empty($_SESSION['permissions'])) {
    // No HR permissions - show access denied
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <script src='https://cdn.tailwindcss.com'></script>
    </head>
    <body>
        <div>
            <div>
                <div>
                    <i></i>
                </div>
                <h1>Erişim Reddedildi</h1>
                <p>HR sistemine erişim izniniz bulunmamaktadır.</p>
            </div>
            
            <div>
                <a href='https://it-YUNUSERPHR.com'>
                    <i></i>
                    Ana Sayfaya Dön
                </a>
            </div>
        </div>
        
        
    </body>
    </html>";
    exit;
}

// User is authenticated and has permissions
$current_user = [
    'employee_id' => $_SESSION['employee_id'],
    'permissions' => $_SESSION['permissions'],
    'user_data' => $_SESSION['user'] ?? []
];

// Log page access for audit
log_page_access('auth_check');

// Session-based permission checking functions (no database queries)

// Delegate to centralized permission helpers if needed in templates
// Use: hexample_companyermission(), hasAny(), hasAll(), isSystemAdmin(), hasErpPermission()

// Logging functions are available from LoggingWrapper.php
?> 