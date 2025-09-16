<?php
/**
 * ERP Integration API Endpoint
 * Main entry point for all API requests
 */

require_once __DIR__ . '/../includes/ApiManager.php';

// Set content type for API responses
header('Content-Type: application/json');

try {
    // Initialize API manager
    $apiManager = ApiManager::getInstance();
    
    // Handle the request
    $apiManager->handleRequest();
    
} catch (Exception $e) {
    // Fallback error handling
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'code' => 500,
        'message' => 'API system error',
        'timestamp' => date('c')
    ]);
    
    // Log the error
    error_log("API system error: " . $e->getMessage());
}

?> 