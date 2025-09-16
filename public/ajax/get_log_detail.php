<?php
/**
 * AJAX endpoint to fetch detailed log information
 * Returns JSON response with complete log details
 */

// Set JSON response header first
header('Content-Type: application/json');

// Disable error display for production
error_reporting(0);
ini_set('display_errors', 0);

// Wrap everything in try-catch to ensure valid JSON response
try {
    session_start();
    require_once __DIR__ . '/../../includes/Config.php';
    require_once __DIR__ . '/../../includes/formVersionLogger.php';
    require_once __DIR__ . '/../../includes/db.php';

    $config = Config::getInstance();

// Authentication check
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true
) {
    echo json_encode([
        'success' => false,
        'error' => 'Authentication required'
    ]);
    exit;
}

$permissions = $_SESSION['permissions'];

// Check if user has log permissions
if (!in_array('view_logs_page_in_full_hr', $permissions) && !in_array('Administrator', $permissions)) {
    echo json_encode([
        'success' => false,
        'error' => 'Insufficient permissions'
    ]);
    exit;
}

// Validate and sanitize log ID
$log_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($log_id <= 0) {
    echo json_encode([
        'success' => false,
        'error' => 'Invalid log ID'
    ]);
    exit;
}

    $pdo = DatabaseManager::getInstance()->getConnection();
    
    // Fetch detailed log information
        $sql = "SELECT
        fvl.*,
        COALESCE(k.kullanici_adi, CONCAT(p.ad, ' ', p.soyad), CONCAT('User #', fvl.user_id)) as user_name,
        p.ad as personnel_first_name,
        p.soyad as personnel_last_name
    FROM form_version_logs fvl
    LEFT JOIN kullanici k ON k.kullanici_id = fvl.user_id
    LEFT JOIN personel p ON p.personelid = fvl.user_id OR JSON_EXTRACT(p.freeentry, '$.kullanici_id') = fvl.user_id
    WHERE fvl.id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$log_id]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$log) {
        echo json_encode([
            'success' => false,
            'error' => 'Log not found'
        ]);
        exit;
    }
    
    // Parse JSON fields if they exist
    if (!empty($log['old_values_json'])) {
        $log['old_values_parsed'] = json_decode($log['old_values_json'], true);
    }
    
    if (!empty($log['new_values_json'])) {
        $log['new_values_parsed'] = json_decode($log['new_values_json'], true);
    }
    
    if (!empty($log['additional_data'])) {
        $log['additional_data_parsed'] = json_decode($log['additional_data'], true);
    }
    
    // Return successful response
    echo json_encode([
        'success' => true,
        'log' => $log
    ]);

} catch (Exception $e) {
    // Catch any errors in the entire script
    error_log("Fatal error in get_log_detail.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Server error occurred'
    ]);
}
?>
