<?php
/**
 * YUNUS ERP HR System - Get Help Detail AJAX Endpoint
 * Returns detailed help content for modal display
 */

// Start session and check authentication
session_start();

header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

// Check authentication
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true ||
    $_SESSION['authenticated'] !== true
) {
    echo json_encode([
        'success' => false,
        'message' => 'Oturum süresi dolmuş. Lütfen tekrar giriş yapın.'
    ]);
    exit;
}

// Get help ID from request
$help_id = $_GET['id'] ?? null;

if (!$help_id || !is_numeric($help_id)) {
    echo json_encode([
        'success' => false,
        'message' => 'Geçersiz yardım ID.'
    ]);
    exit;
}

// Include required files
require_once __DIR__ . '/../../includes/Config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/LoggingWrapper.php';

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection();

    // Check if help table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'help'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Yardım sistemi henüz kurulmamış. Lütfen sistem yöneticisi ile iletişime geçin.'
        ]);
        exit;
    }

    // Get help content
    $stmt = $pdo->prepare("
        SELECT help_id, title, content, keywords, required_permissions, category, created_at, updated_at
        FROM help
        WHERE help_id = ? AND is_active = 1
    ");
    $stmt->execute([$help_id]);
    $help_item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$help_item) {
        echo json_encode([
            'success' => false,
            'message' => 'Yardım içeriği bulunamadı.'
        ]);
        exit;
    }

    // Check permissions
    $permissions = $_SESSION['permissions'] ?? [];
    $required_permissions = json_decode($help_item['required_permissions'] ?? '[]', true);

    if (is_array($required_permissions) && !empty($required_permissions)) {
        $has_permission = false;

        foreach ($required_permissions as $req_perm) {
            if (in_array($req_perm, $permissions) || in_array('Administrator', $permissions)) {
                $has_permission = true;
                break;
            }
        }

        if (!$has_permission) {
            echo json_encode([
                'success' => false,
                'message' => 'Bu yardım içeriğine erişim izniniz bulunmamaktadır.'
            ]);
            exit;
        }
    }

    // Format the content for better display
    $help_item['content'] = nl2br(htmlspecialchars($help_item['content']));
    $help_item['title'] = htmlspecialchars($help_item['title']);
    $help_item['category'] = htmlspecialchars($help_item['category'] ?? 'Genel');
    $help_item['keywords'] = htmlspecialchars($help_item['keywords'] ?? '');

    // Log help detail access
    log_user_action('HELP_DETAIL_VIEW', [
        'help_id' => $help_id,
        'title' => $help_item['title'],
        'category' => $help_item['category']
    ]);

    echo json_encode([
        'success' => true,
        'data' => $help_item
    ]);

} catch (Exception $e) {
    error_log("Help detail retrieval error: " . $e->getMessage());
    error_log("Help detail error details - Help ID: " . $help_id . ", User: " . ($_SESSION['employee_id'] ?? 'unknown'));

    echo json_encode([
        'success' => false,
        'message' => 'Yardım içeriği yüklenirken bir hata oluştu. Lütfen tekrar deneyin.'
    ]);
}
?>
