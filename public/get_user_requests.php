<?php
/**
 * YUNUS ERP HR System - Get User Leave Requests
 * AJAX endpoint for fetching leave requests for a specific personnel
 */

// Load configuration and start session
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

session_start();

// Check authentication
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true ||
    $_SESSION['authenticated'] !== true
) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Check permissions
$permissions = $_SESSION['permissions'] ?? [];
$can_view_requests = in_array('view_personnel_izin_durumu_list_hr', $permissions) || 
                     in_array('Administrator', $permissions) ||
                     in_array('make_izin_talebi_for_any_user_hr', $permissions) ||
                     in_array('make_izin_talebi_your_my_user_hr', $permissions);

if (!$can_view_requests) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Insufficient permissions']);
    exit;
}

// Get personnel ID from request
$personel_id = isset($_GET['personel_id']) ? (int)$_GET['personel_id'] : null;

if (!$personel_id) {
    echo json_encode(['success' => false, 'error' => 'Personnel ID required']);
    exit;
}

// Check if user can view this personnel's requests
$current_user_id = $_SESSION['employee_id'] ?? null;
$can_view_any = in_array('Administrator', $permissions) || 
                in_array('view_personnel_izin_durumu_list_hr', $permissions) ||
                in_array('make_izin_talebi_for_any_user_hr', $permissions);

if (!$can_view_any && $current_user_id != $personel_id) {
    // Check if user can only view their own requests
    $can_view_own = in_array('make_izin_talebi_your_my_user_hr', $permissions);
    if (!$can_view_own) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Can only view own requests']);
        exit;
    }
}

try {
    require_once __DIR__ . '/../includes/db.php';
    
    // Fetch leave requests for the personnel
    $stmt = $pdo->prepare("
        SELECT i.izinhareketid, i.izin_tipi, i.baslangic, i.bitis, i.toplam_gun, i.aciklama,
               d.ad AS departman_adi,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')), ''), 'Beklemede') AS durum,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.yanit_notu')), ''), JSON_EXTRACT(i.freeentry, '$.yanit_notu')) AS yanit_notu,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onaylayan')), ''), JSON_EXTRACT(i.freeentry, '$.onaylayan')) AS onaylayan,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onay_tarihi')), ''), JSON_EXTRACT(i.freeentry, '$.onay_tarihi')) AS onay_tarihi
        FROM izin i
        JOIN personel p ON p.personelid = i.personelid
        LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE i.personelid = ? 
        ORDER BY i.baslangic DESC 
        LIMIT 20
    ");
    
    $stmt->execute([$personel_id]);
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format dates for display
    foreach ($requests as &$request) {
        $request['baslangic'] = date('Y-m-d', strtotime($request['baslangic']));
        $request['bitis'] = date('Y-m-d', strtotime($request['bitis']));
    }
    
    echo json_encode([
        'success' => true,
        'requests' => $requests,
        'count' => count($requests)
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching user requests: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'error' => 'Database error occurred'
    ]);
}
?>
