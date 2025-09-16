<?php
/**
 * YUNUS ERP HR System - Development Server Router
 * Handles routing for the PHP built-in server
 */

// Function to get content type for static files
function getContentType($extension) {
    $contentTypes = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject'
    ];
    
    return $contentTypes[$extension] ?? 'application/octet-stream';
}

$requestUri = $_SERVER['REQUEST_URI'];
$requestPath = parse_url($requestUri, PHP_URL_PATH);

// Remove leading slash
$requestPath = ltrim($requestPath, '/');

// If no path is specified, redirect to public/index.php
if (empty($requestPath)) {
    $_SERVER['SCRIPT_NAME'] = '/public/index.php';
    include __DIR__ . '/public/index.php';
    return;
}

// Check if the file exists in the root directory
$rootFile = __DIR__ . '/' . $requestPath;
if (file_exists($rootFile) && is_file($rootFile)) {
    // Check if it's a static file
    $extension = pathinfo($rootFile, PATHINFO_EXTENSION);
    if (in_array($extension, ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'eot'])) {
        // Serve static files directly with proper content type
        $contentType = getContentType($extension);
        header("Content-Type: $contentType");
        header("Content-Length: " . filesize($rootFile));
        readfile($rootFile);
        return;
    }
    // Serve the file directly
    return false;
}

// Check if the file exists in the public directory
$publicFile = __DIR__ . '/public/' . $requestPath;
if (file_exists($publicFile) && is_file($publicFile)) {
    // Check if it's a static file
    $extension = pathinfo($publicFile, PATHINFO_EXTENSION);
    if (in_array($extension, ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'eot'])) {
        // Serve static files directly with proper content type
        $contentType = getContentType($extension);
        header("Content-Type: $contentType");
        header("Content-Length: " . filesize($publicFile));
        readfile($publicFile);
        return;
    }
    // Serve the file from public directory
    $_SERVER['SCRIPT_NAME'] = '/public/' . $requestPath;
    include $publicFile;
    return;
}

// If the path starts with 'public/', try to serve it directly
if (strpos($requestPath, 'public/') === 0) {
    $publicPath = substr($requestPath, 7); // Remove 'public/' prefix
    $publicFile = __DIR__ . '/public/' . $publicPath;
    if (file_exists($publicFile) && is_file($publicFile)) {
        // Check if it's a static file
        $extension = pathinfo($publicFile, PATHINFO_EXTENSION);
        if (in_array($extension, ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'eot'])) {
            // Serve static files directly with proper content type
            $contentType = getContentType($extension);
            header("Content-Type: $contentType");
            header("Content-Length: " . filesize($publicFile));
            readfile($publicFile);
            return;
        }
        $_SERVER['SCRIPT_NAME'] = '/public/' . $publicPath;
        include $publicFile;
        return;
    }
}

// Default: route through public/index.php
$_SERVER['SCRIPT_NAME'] = '/public/index.php';
include __DIR__ . '/public/index.php';
?> 