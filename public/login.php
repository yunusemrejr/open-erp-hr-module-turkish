<?php
/**
 * YUNUS ERP HR System - Login Handler
 * Handles authentication flow and session validation
 */

session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('login');

// Check if user is already authenticated
if (
    isset($_SESSION['authenticated'], $_SESSION['loggedIn'], $_SESSION['employee_id'], $_SESSION['permissions']) &&
    $_SESSION['authenticated'] === true &&
    $_SESSION['loggedIn'] === true
) {
    // User is already authenticated, redirect to dashboard
    header('Location: dashboard.php');
    exit;
}

// Check if this is a token-based authentication redirect
$authToken = $_GET['auth_token'] ?? '';
if ($authToken) {
    // Redirect to init.php for token processing
    log_user_action('LOGIN_TOKEN_REDIRECT', ['redirect_to' => 'init.php']);
    header('Location: ../init.php?auth_token=' . urlencode($authToken));
    exit;
}

// Check if user has any HR permissions
if (isset($_SESSION['permissions']) && !empty($_SESSION['permissions'])) {
    // User has permissions, redirect to dashboard
    header('Location: dashboard.php');
    exit;
}

// Check if we're in development mode
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

if ($config->get('APP_ENV') === 'development') {
    // In development, redirect to our development login
    header('Location: ' . $config->getAuthUrl());
    exit;
    } else {
        // In production, redirect to external authentication
        $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                     '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        
        $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
        
        header('Location: ' . $redirectUrl);
        exit;
    }
?> 