<?php
/**
 * Company Document Download Handler
 * Secure document serving system for company PDFs
 * Only accessible to authenticated users with proper permissions
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Define development mode constant
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Start session for authentication
session_start();

// Include required files
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/functions.php';

// Initialize security
$security = Security::getInstance();

// Authentication check
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true ||
    $_SESSION['authenticated'] !== true
) {
    http_response_code(401);
    error_log("Unauthorized document access attempt - no valid session");
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'] ?? [];

// Check if user has permission to access department/company information
$hasCompanyAccess = in_array('Administrator', $permissions) ||
                   in_array('view_departments_list_hr', $permissions) ||
                   in_array('system_administrator', $permissions) ||
                   in_array('view_company_profile', $permissions) ||
                   in_array('manage_company_documents', $permissions);

// If no permissions, deny access
if (!$hasCompanyAccess) {
    http_response_code(403);
    error_log("Document access denied - insufficient permissions for employee ID: $employee_id");
    echo json_encode(['error' => 'Access denied - insufficient permissions']);
    exit;
}

// Validate request parameters
$document_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$company_id = isset($_GET['company']) ? (int)$_GET['company'] : 0;

if ($document_id <= 0) {
    http_response_code(400);
    error_log("Invalid document ID: $document_id");
    echo json_encode(['error' => 'Invalid document ID']);
    exit;
}

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Get document information with security checks
    $stmt = $pdo->prepare("
        SELECT
            cd.document_id,
            cd.company_id,
            cd.document_name,
            cd.file_name,
            cd.file_path,
            cd.mime_type,
            cd.file_size,
            cd.is_active,
            cp.company_name
        FROM company_documents cd
        JOIN company_profile cp ON cd.company_id = cp.company_id
        WHERE cd.document_id = ?
        AND cd.is_active = 1
        AND cp.is_active = 1
    ");

    $stmt->execute([$document_id]);
    $document = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$document) {
        http_response_code(404);
        error_log("Document not found or inactive: $document_id");
        echo json_encode(['error' => 'Document not found']);
        exit;
    }

    // Additional company filter if specified
    if ($company_id > 0 && $document['company_id'] != $company_id) {
        http_response_code(403);
        error_log("Document access denied - company mismatch for document: $document_id");
        echo json_encode(['error' => 'Access denied - company mismatch']);
        exit;
    }

    // Validate file path to prevent directory traversal
    $file_path = __DIR__ . '/../' . $document['file_path'];
    $real_file_path = realpath($file_path);
    $uploads_dir = realpath(__DIR__ . '/../uploads/');

    // Ensure file is within uploads directory
    if (!$real_file_path || strpos($real_file_path, $uploads_dir) !== 0) {
        http_response_code(403);
        error_log("Security violation: Attempted access to file outside uploads directory: " . $file_path);
        echo json_encode(['error' => 'Access denied - invalid file path']);
        exit;
    }

    if (!file_exists($real_file_path)) {
        http_response_code(404);
        error_log("Document file not found on disk: " . $real_file_path);
        echo json_encode(['error' => 'Document file not found']);
        exit;
    }

    // Additional security: Check file size and type
    if (filesize($real_file_path) !== (int)$document['file_size']) {
        http_response_code(403);
        error_log("Security violation: File size mismatch for document ID: " . $document_id);
        echo json_encode(['error' => 'Access denied - file integrity check failed']);
        exit;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $actual_mime_type = finfo_file($finfo, $real_file_path);
    finfo_close($finfo);

    if ($actual_mime_type !== $document['mime_type'] && $actual_mime_type !== 'application/pdf') {
        http_response_code(403);
        error_log("Security violation: MIME type mismatch for document ID: " . $document_id . " - Expected: {$document['mime_type']} or application/pdf, Got: $actual_mime_type");
        echo json_encode(['error' => 'Access denied - file type validation failed']);
        exit;
    }

    // Log successful access
    error_log("Document download authorized - Employee: $employee_id, Document: {$document['document_name']}, File: {$document['file_name']}");

    // Set appropriate headers for file download
    header('Content-Type: ' . ($document['mime_type'] ?: 'application/pdf'));
    header('Content-Disposition: attachment; filename="' . $document['document_name'] . '.pdf"');
    header('Content-Length: ' . filesize($real_file_path));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: private');
    header('X-Content-Type-Options: nosniff');

    // Clear output buffer
    if (ob_get_level()) {
        ob_clean();
    }

    // Read and output file
    readfile($real_file_path);

    // Log the download in audit trail
    $audit_stmt = $pdo->prepare("
        INSERT INTO user_audit_log (
            user_id,
            action,
            table_name,
            record_id,
            old_values,
            new_values,
            ip_address,
            user_agent,
            created_at
        ) VALUES (?, 'DOCUMENT_DOWNLOAD', 'company_documents', ?, NULL, ?, ?, ?, NOW())
    ");

    $audit_stmt->execute([
        $employee_id,
        $document_id,
        json_encode([
            'document_name' => $document['document_name'],
            'company_name' => $document['company_name'],
            'action' => 'download'
        ]),
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    exit;

} catch (Exception $e) {
    error_log("Document download error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
    exit;
}
?>
