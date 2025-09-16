<?php
/**
 * AJAX endpoint to fetch leave request details
 */

session_start();

// Check authentication
if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Check permissions
$permissions = $_SESSION['permissions'] ?? [];
if (!in_array('edit_izin_days_for_anyone_hr', $permissions) && !in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied. Required permission: edit_izin_days_for_anyone_hr']);
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/Security.php';

// Get leave ID from request
$izin_id = $_GET['id'] ?? null;

if (!$izin_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Leave ID is required']);
    exit;
}

try {
    // Fetch leave details with personnel information
    $query = "
        SELECT 
            i.*,
            p.ad,
            p.soyad,
            p.sicil_no,
            ile.sirket_mail as email,
            COALESCE(JSON_EXTRACT(p.freeentry, '$.position'), 'Belirtilmemiş') as pozisyon,
            COALESCE(JSON_EXTRACT(p.freeentry, '$.department_id'), '') as departman_id,
            d.ad as departman_adi,
            CASE 
                WHEN JSON_EXTRACT(i.freeentry, '$.durum') = 'Onaylandı' THEN 'Onaylandı'
                WHEN JSON_EXTRACT(i.freeentry, '$.durum') = 'Reddedildi' THEN 'Reddedildi'
                WHEN JSON_EXTRACT(i.freeentry, '$.durum') = 'İptal Edildi' THEN 'İptal Edildi'
                ELSE 'Beklemede'
            END as durum,
            JSON_EXTRACT(i.freeentry, '$.talep_eden') as talep_eden,
            JSON_EXTRACT(i.freeentry, '$.talep_tarihi') as talep_tarihi,
            JSON_EXTRACT(i.freeentry, '$.onaylayan') as onaylayan,
            JSON_EXTRACT(i.freeentry, '$.onay_tarihi') as onay_tarihi,
            JSON_EXTRACT(i.freeentry, '$.yanit_notu') as yanit_notu
        FROM izin i
        INNER JOIN personel p ON i.personelid = p.personelid
        LEFT JOIN iletisim ile ON p.personelid = ile.personelid
        LEFT JOIN departman d ON CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) = d.departmanid
        WHERE i.izinhareketid = ?
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([$izin_id]);
    $izin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$izin) {
        http_response_code(404);
        echo json_encode(['error' => 'Leave request not found']);
        exit;
    }
    
    // Decrypt email if exists
    if ($izin['email']) {
        $security = Security::getInstance();
        $izin['email'] = $security->decryptField('sirket_mail', $izin['email']);
    }
    
    // Clean up JSON extracted fields (remove quotes)
    $izin['talep_eden'] = $izin['talep_eden'] ? trim($izin['talep_eden'], '"') : null;
    $izin['onaylayan'] = $izin['onaylayan'] ? trim($izin['onaylayan'], '"') : null;
    $izin['yanit_notu'] = $izin['yanit_notu'] ? trim($izin['yanit_notu'], '"') : null;
    
    // Calculate remaining days if it's a paid leave type
    $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
    $izin['is_paid_leave'] = in_array($izin['izin_tipi'], $paid_leave_types);
    
    if ($izin['is_paid_leave']) {
        // Get available leave days
        $leave_check_stmt = $pdo->prepare("
            SELECT COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as available_days
            FROM personel 
            WHERE personelid = ?
        ");
        $leave_check_stmt->execute([$izin['personelid']]);
        $available_days = $leave_check_stmt->fetchColumn();
        
        $izin['available_days'] = $available_days;
        $izin['remaining_days'] = $available_days - $izin['toplam_gun'];
    }
    
    // Format dates
    $izin['baslangic_formatted'] = date('d.m.Y', strtotime($izin['baslangic']));
    $izin['bitis_formatted'] = date('d.m.Y', strtotime($izin['bitis']));
    
    // Handle JSON extracted dates (they come with quotes)
    $talep_tarihi = $izin['talep_tarihi'];
    if ($talep_tarihi && $talep_tarihi !== 'null') {
        // Remove quotes if present
        $talep_tarihi = trim($talep_tarihi, '"');
        $izin['talep_tarihi_formatted'] = date('d.m.Y H:i', strtotime($talep_tarihi));
    } else {
        $izin['talep_tarihi_formatted'] = null;
    }
    
    $onay_tarihi = $izin['onay_tarihi'];
    if ($onay_tarihi && $onay_tarihi !== 'null') {
        // Remove quotes if present
        $onay_tarihi = trim($onay_tarihi, '"');
        $izin['onay_tarihi_formatted'] = date('d.m.Y H:i', strtotime($onay_tarihi));
    } else {
        $izin['onay_tarihi_formatted'] = null;
    }
    
    // Log the leave details viewing
    require_once __DIR__ . '/../includes/LoggingWrapper.php';
    log_user_action('LEAVE_DETAILS_VIEWED', [
        'izin_id' => $izin_id,
        'personel_id' => $izin['personelid'],
        'izin_tipi' => $izin['izin_tipi'],
        'durum' => $izin['durum']
    ], 'izin', $izin_id);
    
    // Return JSON response
    header('Content-Type: application/json');
    echo json_encode($izin);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error: ' . $e->getMessage()]);
}
?> 