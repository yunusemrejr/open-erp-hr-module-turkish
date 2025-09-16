<?php
require_once __DIR__ . '/Config.php';

session_start();

if (!isset($_SESSION['authenticated'])) {
    $config = Config::getInstance();
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
    // Use production auth when APP_ENV=production or AUTH_MODE!=development
    $authMode = $config->get('AUTH_MODE', 'production');
    if ($config->get('APP_ENV') === 'production' && $authMode !== 'development') {
        $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
        header('Location: ' . $redirectUrl);
        exit;
    }
    // Development fallback: local login screen
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'] ?? [];