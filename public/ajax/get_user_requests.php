<?php
/**
 * AJAX endpoint to fetch user's leave requests
 * Returns JSON data for dynamic loading
 */

// Start session and check authentication
session_start();

// Reliable session authentication check
if (
    !isset($_SESSION['authenticated']) ||
    $_SESSION['authenticated'] !== true
) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/LoggingWrapper.php';

// Get permissions from session
$permissions = $_SESSION['permissions'] ?? [];

// Permission check functions
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_' . $module . '_hr';
    return in_array($permission, $permissions) || in_array('Administrator', $permissions);
}

function is_system_admin() {
    global $permissions;
    return in_array('Administrator', $permissions) || in_array('system_administrator', $permissions);
}

$is_admin = is_system_admin();

// Get the requested personel ID
$personel_id = isset($_GET['personel_id']) ? (int)$_GET['personel_id'] : null;

if (!$personel_id) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Missing personel_id parameter']);
    exit;
}

// Permission check: Only admins or users with permission can view other users' requests
if (!$is_admin && !has_erp_permission('izin', 'read')) {
    // Get current user's personelid using the same logic as the main page
    $user = $_SESSION['user'] ?? [];
    $employee = $_SESSION['employee'] ?? [];
    
    $session_user_id = null;
    $kullanici_id = null;
    
    // Method 1: Check if session employee_id is actually a valid personnel ID
    if (!empty($_SESSION['employee_id'])) {
        $potential_id = $_SESSION['employee_id'];
        $check_stmt = $pdo->prepare("SELECT personelid FROM personel WHERE personelid = ? LIMIT 1");
        $check_stmt->execute([$potential_id]);
        $exists_in_personel = $check_stmt->fetchColumn();
        
        if ($exists_in_personel) {
            $session_user_id = $potential_id;
        } else {
            $kullanici_id = $potential_id;
        }
    }
    
    // Method 2: If we have a kullanici_id, find the corresponding personnel record
    if (!$session_user_id && !empty($user['kullanici_id'])) {
        $kullanici_id = $user['kullanici_id'];
        
        // Try HR center mapping system first
        try {
            $column_exists_stmt = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
            $associated_user_id_exists = $column_exists_stmt->rowCount() > 0;
            
            if ($associated_user_id_exists) {
                $stmt = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                $stmt->execute([$kullanici_id]);
                $current_personel_id = $stmt->fetchColumn();
            }
        } catch (Exception $e) {
            // Column doesn't exist, continue with other methods
        }
        
        // Try user_personnel_mapping table
        if (!$current_personel_id) {
            try {
                $table_exists_stmt = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'");
                $mapping_table_exists = $table_exists_stmt->rowCount() > 0;
                
                if ($mapping_table_exists) {
                    $stmt = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1");
                    $stmt->execute([$kullanici_id]);
                    $current_personel_id = $stmt->fetchColumn();
                }
            } catch (Exception $e) {
                // Table doesn't exist, continue with other methods
            }
        }
        
        // Try legacy freeentry mapping
        if (!$current_personel_id) {
            $stmt = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
            $stmt->execute([$kullanici_id]);
            $current_personel_id = $stmt->fetchColumn();
        }
        
        // Try email mapping as last resort
        if (!$current_personel_id && !empty($user['email'])) {
            $stmt = $pdo->prepare("SELECT p.personelid FROM personel p LEFT JOIN iletisim i ON p.personelid = i.personelid WHERE (i.kisisel_mail = ? OR i.sirket_mail = ?) LIMIT 1");
            $stmt->execute([$user['email'], $user['email']]);
            $current_personel_id = $stmt->fetchColumn();
        }
    }
    
    // Method 3: If we have employee.personelid, use it (but verify it exists)
    if (!$current_personel_id && !empty($employee['personelid'])) {
        $potential_personelid = $employee['personelid'];
        $check_stmt = $pdo->prepare("SELECT personelid FROM personel WHERE personelid = ? LIMIT 1");
        $check_stmt->execute([$potential_personelid]);
        $exists = $check_stmt->fetchColumn();
        
        if ($exists) {
            $current_personel_id = $potential_personelid;
        }
    }
    
    // Check if user has permission to view the requested personnel
    if ($personel_id != $current_personel_id) {
        // Check if user has permission to make requests for any user
        if (!has_erp_permission('izin', 'create') || 
            !in_array('make_izin_talebi_for_any_user_hr', $permissions, true)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Access denied - you can only view your own requests']);
            exit;
        }
    }
}

try {
    // Log the request for debugging
    error_log("AJAX: Fetching requests for personel_id: " . $personel_id);
    
    // Fetch user's leave requests with department info
    $sql = "
        SELECT 
            i.izinhareketid,
            i.izin_tipi,
            i.baslangic,
            i.bitis,
            i.toplam_gun,
            i.aciklama,
            -- Join to get department name
            d.ad AS departman_adi,
            -- Map durum from JSON
            CASE JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum'))
                WHEN 'Onaylandı' THEN 'Onaylandı'
                WHEN 'Reddedildi' THEN 'Reddedildi'
                WHEN 'İptal Edildi' THEN 'İptal Edildi'
                ELSE 'Beklemede'
            END AS durum,
            -- Extract approval/rejection details from JSON (handle both quoted and unquoted)
            COALESCE(
                JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.yanit_notu')),
                JSON_EXTRACT(i.freeentry, '$.yanit_notu')
            ) AS yanit_notu,
            COALESCE(
                JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onaylayan')),
                JSON_EXTRACT(i.freeentry, '$.onaylayan')
            ) AS onaylayan,
            COALESCE(
                JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onay_tarihi')),
                JSON_EXTRACT(i.freeentry, '$.onay_tarihi')
            ) AS onay_tarihi,
            -- Extract raw durum JSON if needed
            i.freeentry
        FROM izin i
        INNER JOIN personel p ON p.personelid = i.personelid
        LEFT JOIN departman d 
            ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE i.personelid = ?
        ORDER BY i.baslangic DESC
        LIMIT 10
    ";
    
    error_log("AJAX: Executing SQL query: " . $sql);
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$personel_id]);
    $user_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    error_log("AJAX: Found " . count($user_requests) . " requests for personel_id: " . $personel_id);
    
    // Debug: Log the fetched data to see what we're getting
    if (isset($_GET['debug']) && $_GET['debug'] === '1') {
        error_log("DEBUG: AJAX - Fetched user requests data:");
        foreach ($user_requests as $req) {
            error_log("Request ID: " . $req['izinhareketid'] . 
                     ", Status: " . $req['durum'] . 
                     ", Yanit Notu: " . ($req['yanit_notu'] ?? 'NULL') . 
                     ", Onaylayan: " . ($req['onaylayan'] ?? 'NULL') . 
                     ", Onay Tarihi: " . ($req['onay_tarihi'] ?? 'NULL'));
        }
    }
    
    // Also get user info for context
    $user_stmt = $pdo->prepare("
        SELECT 
            p.ad, 
            p.soyad,
            d.ad as departman_adi
        FROM personel p
        LEFT JOIN departman d 
            ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    $user_stmt->execute([$personel_id]);
    $user_info = $user_stmt->fetch(PDO::FETCH_ASSOC);
    
    error_log("AJAX: User info fetched: " . json_encode($user_info));
    
    // Ensure proper headers are set
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    $response = [
        'success' => true,
        'user_info' => $user_info,
        'requests' => $user_requests,
        'debug' => [
            'personel_id' => $personel_id,
            'request_count' => count($user_requests),
            'timestamp' => date('Y-m-d H:i:s')
        ]
    ];
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    error_log("AJAX: Response sent successfully");
    
} catch (Exception $e) {
    error_log("AJAX Error fetching user requests: " . $e->getMessage());
    error_log("AJAX Error trace: " . $e->getTraceAsString());
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    
    $error_response = [
        'success' => false,
        'error' => 'Internal server error: ' . $e->getMessage(),
        'debug' => [
            'personel_id' => $personel_id,
            'timestamp' => date('Y-m-d H:i:s'),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    ];
    
    echo json_encode($error_response, JSON_UNESCAPED_UNICODE);
}
?>
