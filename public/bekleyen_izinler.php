<?php
/**
 * YUNUS ERP HR System - Pending Leave Requests
 * Uses global authentication system with reliable session checking
 */

// Ultra-compact session configuration
ini_set('session.cookie_path','/'); ini_set('session.cookie_httponly',1); ini_set('session.cookie_secure',0); ini_set('session.cookie_samesite','Lax');
$debug_log_file=__DIR__.'/bekleyenizindebug.log'; $debug_start_time=microtime(true);
function debug_log($msg,$data=null,$level='INFO'){
    global $debug_log_file,$debug_start_time;
    $ts=date('Y-m-d H:i:s'); $mem=memory_get_usage(true); $exec=round((microtime(true)-$debug_start_time)*1000,2);
    $log="[$ts][$level][{$exec}ms][MEM:{$mem}B] $msg";
    if($data!==null) $log.="\n".(is_array($data)||is_object($data)?json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PARTIAL_OUTPUT_ON_ERROR):"Data: $data");
    file_put_contents($debug_log_file,$log."\n".str_repeat('-',60)."\n",FILE_APPEND|LOCK_EX);
}

// Start session
session_start();

// Reliable session authentication check
if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    // User is properly authenticated
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];
    
    // Ensure user data is properly structured
    if (!isset($user['kullaniciadi'])) {
        $user['kullaniciadi'] = 'Kullanıcı';
    }
    
    // Log successful authentication check
    error_log("Pending leave requests access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to global auth
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Load required includes for logging and database functions
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';

// Check if user has permission to view pending leave requests
if (!in_array('view_bekleyen_izinler_list_hr', $permissions) && !in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) && !in_array('Administrator', $permissions)) {
    // Log permission denial for audit trail
    log_unauthorized_access('bekleyen_izinler', 'view', 'Required permission: view_bekleyen_izinler_list_hr or approve_bekleyen_izinler_of_anyone_hr', [
        'required_permissions' => ['view_bekleyen_izinler_list_hr', 'approve_bekleyen_izinler_of_anyone_hr'],
        'user_permissions' => $permissions,
        'page' => 'bekleyen_izinler.php',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // No permissions to view pending leave requests - show access denied
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <link href='../assets/css/bootstrap.min.css' rel='stylesheet'>
        <link href='../assets/css/palette.css' rel='stylesheet'>
        <link href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css' rel='stylesheet'>
    </head>
    <body class='bg-light'>
        <div class='container py-5'>
            <div class='text-center'>
                <div class='mb-4'>
                    <i class='fa-solid fa-exclamation-triangle fa-3x text-dark'></i>
                </div>
                <h1 class='text-dark mb-3'>Erişim Reddedildi</h1>
                <p class='text-muted mb-2'>Bekleyen izin taleplerini görüntüleme izniniz bulunmamaktadır.</p>
                <p class='text-muted mb-4'>Gerekli izinler: <strong>view_bekleyen_izinler_list_hr</strong> veya <strong>approve_bekleyen_izinler_of_anyone_hr</strong></p>
            </div>

            <div class='text-center'>
                <a href='https://it-YUNUSERPHR.com' class='btn btn-primary'>
                    <i class='fa-solid fa-home me-2'></i>
                    Ana Sayfaya Dön
                </a>
            </div>
        </div>
    </body>
    </html>";
    exit;
}

// Check if user has approval permission (for action buttons)
$can_approve = in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) || in_array('Administrator', $permissions);


// Permission check functions - Session-based (no database queries)
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_' . $module . '_hr';
    return in_array($permission, $permissions) || in_array('Administrator', $permissions);
}

// Text input validation functions (using existing functions from functions.php)

/**
 * Log leave request approval/rejection with comprehensive details
 */
function log_leave_request_approval($izin_id, $personel_id, $action, $response_note = '', $leave_balance_change = null, $user_id = null) {
    global $pdo;

    try {
        $user_id = $user_id ?: ($_SESSION['employee_id'] ?? null);
        $action_type = $action === 'approve' ? 'APPROVE_LEAVE_REQUEST' : 'REJECT_LEAVE_REQUEST';

        // Get leave request details
        $leave_stmt = $pdo->prepare("SELECT * FROM izin WHERE izinhareketid = ?");
        $leave_stmt->execute([$izin_id]);
        $leave_request = $leave_stmt->fetch(PDO::FETCH_ASSOC);

        // Get personnel details
        $personel_stmt = $pdo->prepare("SELECT ad, soyad FROM personel WHERE personelid = ?");
        $personel_stmt->execute([$personel_id]);
        $personel = $personel_stmt->fetch(PDO::FETCH_ASSOC);

        $log_data = [
            'izin_id' => $izin_id,
            'personel_id' => $personel_id,
            'personel_adi' => $personel ? ($personel['ad'] . ' ' . $personel['soyad']) : 'Bilinmiyor',
            'izin_tipi' => $leave_request['izin_tipi'] ?? '',
            'baslangic' => $leave_request['baslangic'] ?? '',
            'bitis' => $leave_request['bitis'] ?? '',
            'toplam_gun' => $leave_request['toplam_gun'] ?? 0,
            'action' => $action,
            'response_note' => $response_note,
            'leave_balance_change' => $leave_balance_change,
            'approved_by' => $user_id,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];

        $stmt = $pdo->prepare("
            INSERT INTO user_audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, ?, 'izin', ?, NULL, ?, ?, ?)
        ");

        $stmt->execute([
            $user_id,
            $action_type,
            $izin_id,
            json_encode($log_data, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        debug_log("Leave request approval/rejection logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log("Error logging leave request approval/rejection", ['error' => $e->getMessage()]);
        return false;
    }
}

$message = '';
$error = '';

// Handle redirect messages
if (isset($_SESSION['redirect_after_approval'])) {
    $message = $_SESSION['approval_message'] ?? 'İzin talebi başarıyla onaylandı.';
    unset($_SESSION['redirect_after_approval'], $_SESSION['approval_message']);
}

if (isset($_SESSION['redirect_after_rejection'])) {
    $message = $_SESSION['rejection_message'] ?? 'İzin talebi reddedildi.';
    unset($_SESSION['redirect_after_rejection'], $_SESSION['rejection_message']);
}

// Handle leave request approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $izin_id = $_POST['izin_id'] ?? '';
    $response_note = $_POST['response_note'] ?? '';

    // Server-side validation for response note
    if (!empty($response_note)) {
        // Validate the response note using existing function
        $validation_result = validate_text_input($response_note, [
            'maxLength' => 500,
            'fieldName' => 'Yanıt notu',
            'allowEmpty' => true
        ]);

        if (!$validation_result['valid']) {
            $error = $validation_result['error'];
        } else {
            // Use the normalized version from validation
            $response_note = $validation_result['normalized'];
        }
    }

    // Skip processing if validation errors exist
    if (!empty($error)) {
        // Log validation error
        log_form_submission('leave_approval_validation_error', [
            'izin_id' => $izin_id ?? '',
            'action' => $action ?? '',
            'validation_errors' => $validation_errors ?? [],
            'employee_id' => $employee_id
        ]);
    } elseif ($izin_id && in_array($action, ['approve', 'reject'])) {
        // Log the approval/rejection attempt
        log_form_submission('leave_approval', [
            'izin_id' => $izin_id,
            'action' => $action,
            'response_note' => $response_note,
            'employee_id' => $employee_id
        ]);
        
        try {
            // Get current leave request details
            $stmt = $pdo->prepare("SELECT * FROM izin WHERE izinhareketid = ?");
            $stmt->execute([$izin_id]);
            $izin_talebi = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$izin_talebi) {
                throw new Exception('İzin talebi bulunamadı');
            }
            
            // Check if already processed
            $current_status = json_decode($izin_talebi['freeentry'], true)['durum'] ?? null;
            if ($current_status && $current_status !== 'Beklemede') {
                throw new Exception('Bu izin talebi zaten işlenmiş');
            }

            // Check leave balance policy for approval attempts
            if ($action === 'approve') {
                $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
                $is_paid_leave = in_array($izin_talebi['izin_tipi'], $paid_leave_types, true);

                if ($is_paid_leave) {
                    // Get current leave balance
                    $balance_stmt = $pdo->prepare("
                        SELECT COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as current_balance
                        FROM personel
                        WHERE personelid = ?
                    ");
                    $balance_stmt->execute([$izin_talebi['personelid']]);
                    $balance_data = $balance_stmt->fetch(PDO::FETCH_ASSOC);
                    $current_balance = (int)($balance_data['current_balance'] ?? 0);
                    $requested_days = (int)$izin_talebi['toplam_gun'];

                    // Check policy violation
                    if ($current_balance < $requested_days) {
                        $shortfall = $requested_days - $current_balance;
                        if ($shortfall > 10) {
                            throw new Exception("İzin politikası ihlali! İstenen gün sayısı mevcut bakiyeden {$shortfall} gün fazla. 10 günden fazla olan talepler otomatik olarak reddedilir.");
                        }
                    }
                }
            }
            
            // Update leave request status using JSON
            $freeentry = json_decode($izin_talebi['freeentry'], true) ?: [];
            $freeentry['durum'] = ($action === 'approve') ? 'Onaylandı' : 'Reddedildi';
            $freeentry['onaylayan'] = $_SESSION['user']['kullanici_adi'] ?? $_SESSION['user']['kullaniciadi'] ?? 'Sistem';
            $freeentry['onay_tarihi'] = date('Y-m-d H:i:s');
            $freeentry['yanit_notu'] = $response_note;
            
            // Check if this is a paid leave type that affects balance
            $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
            $is_paid_leave = in_array($izin_talebi['izin_tipi'], $paid_leave_types, true);
            
            // Debug logging for leave balance operations
            error_log("DEBUG: Leave approval process - Action: $action, Leave Type: {$izin_talebi['izin_tipi']}, Is Paid: " . ($is_paid_leave ? 'YES' : 'NO'));
            
            // If approving, reduce the personnel's leave balance
            if ($action === 'approve') {
                if ($is_paid_leave) {
                    error_log("DEBUG: Processing paid leave approval for personnel {$izin_talebi['personelid']}");
                    
                    // Get current leave balance
                    $balance_stmt = $pdo->prepare("
                        SELECT 
                            COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as current_balance,
                            freeentry
                        FROM personel 
                        WHERE personelid = ?
                    ");
                    $balance_stmt->execute([$izin_talebi['personelid']]);
                    $balance_data = $balance_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $current_balance = (int)$balance_data['current_balance'];
                    $requested_days = (int)$izin_talebi['toplam_gun'];
                    
                    error_log("DEBUG: Current balance: $current_balance, Requested days: $requested_days");
                    
                    // Check leave balance policy (10-day threshold)
                    if ($current_balance < $requested_days) {
                        $shortfall = $requested_days - $current_balance;

                        // Policy: Block if shortfall exceeds 10 days, allow with warning if ≤ 10 days
                        if ($shortfall > 10) {
                            throw new Exception("İzin politikası ihlali! İstenen gün sayısı mevcut bakiyeden {$shortfall} gün fazla. 10 günden fazla olan talepler otomatik olarak reddedilir.");
                        }

                        // Log the warning for shortfalls ≤ 10 days
                        error_log("WARNING: Approving leave with insufficient balance. Shortfall: {$shortfall} days (within 10-day policy limit)");
                    }
                    
                    // Calculate new balance
                    $new_balance = $current_balance - $requested_days;
                    
                    error_log("DEBUG: New balance calculated: $current_balance - $requested_days = $new_balance");
                    
                    // Update personnel's leave balance
                    $personnel_freeentry = json_decode($balance_data['freeentry'], true) ?: [];
                    $personnel_freeentry['izin_gunleri'] = $new_balance;
                    
                    // Add approval tracking
                    $personnel_freeentry['last_leave_approval'] = [
                        'izin_id' => $izin_id,
                        'approved_days' => $requested_days,
                        'balance_before' => $current_balance,
                        'balance_after' => $new_balance,
                        'approval_date' => date('Y-m-d H:i:s'),
                        'approver' => $_SESSION['user']['kullanici_adi'] ?? $_SESSION['user']['kullaniciadi'] ?? 'Sistem'
                    ];
                    
                    $update_personnel_stmt = $pdo->prepare("
                        UPDATE personel 
                        SET freeentry = ? 
                        WHERE personelid = ?
                    ");
                    
                    $personnel_update_result = $update_personnel_stmt->execute([
                        json_encode($personnel_freeentry, JSON_UNESCAPED_UNICODE),
                        $izin_talebi['personelid']
                    ]);
                    
                    if (!$personnel_update_result) {
                        throw new Exception('Personel izin günü güncellenirken hata oluştu');
                    }
                    
                    error_log("DEBUG: Personnel leave balance updated successfully in database");
                    
                    // Log the leave balance reduction
                    log_db_operation('UPDATE', 'personel', $izin_talebi['personelid'], [
                        'izin_gunleri' => $current_balance
                    ], [
                        'izin_gunleri' => $new_balance,
                        'leave_request_id' => $izin_id,
                        'days_reduced' => $requested_days
                    ]);
                    
                    // Add leave balance info to the leave request
                    $freeentry['leave_balance_reduction'] = [
                        'balance_before' => $current_balance,
                        'balance_after' => $new_balance,
                        'days_approved' => $requested_days,
                        'reduction_date' => date('Y-m-d H:i:s')
                    ];
                    
                    // Debug logging
                    error_log("DEBUG: Leave balance reduced for personnel {$izin_talebi['personelid']}: {$current_balance} -> {$new_balance} (reduced by {$requested_days} days)");
                } else {
                    error_log("DEBUG: Non-paid leave type - no balance reduction needed");
                }
            } elseif ($action === 'reject') {
                // If rejecting, check if this was previously approved and restore balance if needed
                if ($is_paid_leave) {
                    error_log("DEBUG: Processing paid leave rejection for personnel {$izin_talebi['personelid']}");
                    
                    // Check if this request was previously approved (has leave_balance_reduction)
                    $previous_freeentry = json_decode($izin_talebi['freeentry'], true) ?: [];
                    if (isset($previous_freeentry['leave_balance_reduction'])) {
                        error_log("DEBUG: Previously approved request found - restoring balance");
                        
                        // This was previously approved, restore the balance
                        $balance_restore_stmt = $pdo->prepare("
                            SELECT 
                                COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as current_balance,
                                freeentry
                            FROM personel 
                            WHERE personelid = ?
                        ");
                        $balance_restore_stmt->execute([$izin_talebi['personelid']]);
                        $balance_restore_data = $balance_restore_stmt->fetch(PDO::FETCH_ASSOC);
                        
                        $current_balance = (int)$balance_restore_data['current_balance'];
                        $restore_days = (int)$previous_freeentry['leave_balance_reduction']['days_approved'];
                        $new_balance = $current_balance + $restore_days;
                        
                        error_log("DEBUG: Balance restoration - Current: $current_balance, Restore: $restore_days, New: $new_balance");
                        
                        // Update personnel's leave balance
                        $personnel_freeentry = json_decode($balance_restore_data['freeentry'], true) ?: [];
                        $personnel_freeentry['izin_gunleri'] = $new_balance;
                        
                        // Add rejection tracking
                        $personnel_freeentry['last_leave_rejection'] = [
                            'izin_id' => $izin_id,
                            'rejected_days' => $restore_days,
                            'balance_before' => $current_balance,
                            'balance_after' => $new_balance,
                            'rejection_date' => date('Y-m-d H:i:s'),
                            'rejector' => $_SESSION['user']['kullanici_adi'] ?? $_SESSION['user']['kullaniciadi'] ?? 'Sistem'
                        ];
                        
                        $update_personnel_restore_stmt = $pdo->prepare("
                            UPDATE personel 
                            SET freeentry = ? 
                            WHERE personelid = ?
                        ");
                        
                        $personnel_restore_result = $update_personnel_restore_stmt->execute([
                            json_encode($personnel_freeentry, JSON_UNESCAPED_UNICODE),
                            $izin_talebi['personelid']
                        ]);
                        
                        if (!$personnel_restore_result) {
                            throw new Exception('Personel izin günü geri yüklenirken hata oluştu');
                        }
                        
                        error_log("DEBUG: Personnel leave balance restored successfully in database");
                        
                        // Log the leave balance restoration
                        log_db_operation('UPDATE', 'personel', $izin_talebi['personelid'], [
                            'izin_gunleri' => $current_balance
                        ], [
                            'izin_gunleri' => $new_balance,
                            'leave_request_id' => $izin_id,
                            'days_restored' => $restore_days,
                            'reason' => 'rejection'
                        ]);
                        
                        // Add balance restoration info to the leave request
                        $freeentry['leave_balance_restoration'] = [
                            'balance_before' => $current_balance,
                            'balance_after' => $new_balance,
                            'days_restored' => $restore_days,
                            'restoration_date' => date('Y-m-d H:i:s'),
                            'reason' => 'rejection'
                        ];
                        
                        // Debug logging
                        error_log("DEBUG: Leave balance restored for personnel {$izin_talebi['personelid']}: {$current_balance} -> {$new_balance} (restored by {$restore_days} days)");
                    } else {
                        error_log("DEBUG: No previous approval found - no balance restoration needed");
                    }
                } else {
                    error_log("DEBUG: Non-paid leave type - no balance restoration needed");
                }
            }
            
            $update_stmt = $pdo->prepare("
                UPDATE izin 
                SET freeentry = ? 
                WHERE izinhareketid = ?
            ");
            
            $update_result = $update_stmt->execute([
                json_encode($freeentry, JSON_UNESCAPED_UNICODE),
                $izin_id
            ]);
            
            if ($update_result) {
                // Log the leave request approval/rejection
                log_leave_request_approval($izin_id, $izin_talebi['personelid'], $action, $response_note,
                    $is_paid_leave ? ['balance_before' => $current_balance, 'balance_after' => $current_balance - $requested_days, 'days_reduced' => $requested_days] : null);

                // Log the form action using FormVersionLogger
                $formLogger = FormVersionLogger::getInstance();
                $oldValues = [
                    'izinhareketid' => $izin_talebi['izinhareketid'],
                    'personelid' => $izin_talebi['personelid'],
                    'izin_tipi' => $izin_talebi['izin_tipi'],
                    'baslangic' => $izin_talebi['baslangic'],
                    'bitis' => $izin_talebi['bitis'],
                    'toplam_gun' => $izin_talebi['toplam_gun'],
                    'aciklama' => $izin_talebi['aciklama'],
                    'freeentry' => $izin_talebi['freeentry']
                ];
                
                $newValues = $oldValues;
                $newValues['freeentry'] = json_encode($freeentry, JSON_UNESCAPED_UNICODE);
                
                $additionalData = [
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'session_id' => session_id(),
                    'action' => $action,
                    'response_note' => $response_note,
                    'leave_balance_change' => $is_paid_leave ? [
                        'balance_before' => $current_balance,
                        'balance_after' => $current_balance - $requested_days,
                        'days_reduced' => $requested_days
                    ] : null,
                    'approver' => $_SESSION['user']['kullanici_adi'] ?? $_SESSION['user']['kullaniciadi'] ?? 'Sistem',
                    'approval_date' => date('Y-m-d H:i:s')
                ];
                
                $formLogger->logUpdate(
                    'bekleyen_izinler.php',
                    'leave_approval_form',
                    $izin_id,
                    $oldValues,
                    $newValues,
                    $additionalData
                );

                if ($action === 'approve') {
                    if ($is_paid_leave) {
                        // Check if this was approved with insufficient balance (within policy limits)
                        $balance_shortfall = $current_balance - $requested_days;
                        if ($balance_shortfall < 0 && abs($balance_shortfall) <= 10) {
                            $message = "İzin talebi başarıyla onaylandı. Personelin izin günü {$izin_talebi['toplam_gun']} gün azaltıldı. (Uyarı: " . abs($balance_shortfall) . " gün bakiye yetersizliği)";
                        } else {
                            $message = "İzin talebi başarıyla onaylandı. Personelin izin günü {$izin_talebi['toplam_gun']} gün azaltıldı.";
                        }
                    } else {
                        $message = "İzin talebi başarıyla onaylandı.";
                    }
                    
                    // Redirect back to bekleyen izinler page after approval for consistent UX
                    $_SESSION['redirect_after_approval'] = true;
                    $_SESSION['approval_message'] = $message;
                    header('Location: bekleyen_izinler.php');
                    exit;
                } else {
                    if ($is_paid_leave) {
                        // Check if balance was restored
                        $previous_freeentry = json_decode($izin_talebi['freeentry'], true) ?: [];
                        if (isset($previous_freeentry['leave_balance_reduction'])) {
                            $message = "İzin talebi reddedildi. Personelin izin günü {$izin_talebi['toplam_gun']} gün geri yüklendi.";
                        } else {
                            $message = "İzin talebi reddedildi.";
                        }
                    } else {
                        $message = "İzin talebi reddedildi.";
                    }

                    // Redirect back to bekleyen izinler page after rejection
                    $_SESSION['redirect_after_rejection'] = true;
                    $_SESSION['rejection_message'] = $message;
                    header('Location: bekleyen_izinler.php');
                    exit;
                }
                
                // Log successful action
                log_form_submission('leave_approval_success', [
                    'izin_id' => $izin_id,
                    'action' => $action,
                    'employee_id' => $employee_id,
                    'leave_balance_reduced' => ($action === 'approve' && $is_paid_leave) ? $izin_talebi['toplam_gun'] : 0,
                    'leave_balance_restored' => ($action === 'reject' && $is_paid_leave && isset($previous_freeentry['leave_balance_reduction'])) ? $izin_talebi['toplam_gun'] : 0,
                    'personnel_id' => $izin_talebi['personelid'],
                    'izin_tipi' => $izin_talebi['izin_tipi'],
                    'toplam_gun' => $izin_talebi['toplam_gun']
                ]);
                
                // Log the specific action for audit purposes
                if ($action === 'approve' && $is_paid_leave) {
                    log_user_action('LEAVE_REQUEST_APPROVED', [
                        'izin_id' => $izin_id,
                        'personnel_id' => $izin_talebi['personelid'],
                        'izin_tipi' => $izin_talebi['izin_tipi'],
                        'approved_days' => $izin_talebi['toplam_gun'],
                        'balance_reduction' => $izin_talebi['toplam_gun']
                    ], 'izin', $izin_id);
                } elseif ($action === 'reject' && $is_paid_leave && isset($previous_freeentry['leave_balance_reduction'])) {
                    log_user_action('LEAVE_REQUEST_REJECTED_BALANCE_RESTORED', [
                        'izin_id' => $izin_id,
                        'personnel_id' => $izin_talebi['personelid'],
                        'izin_tipi' => $izin_talebi['izin_tipi'],
                        'rejected_days' => $izin_talebi['toplam_gun'],
                        'balance_restoration' => $izin_talebi['toplam_gun']
                    ], 'izin', $izin_id);
                } else {
                    log_user_action('LEAVE_REQUEST_' . strtoupper($action), [
                        'izin_id' => $izin_id,
                        'personnel_id' => $izin_talebi['personelid'],
                        'izin_tipi' => $izin_talebi['izin_tipi'],
                        'action' => $action
                    ], 'izin', $izin_id);
                }
            } else {
                throw new Exception('İzin talebi güncellenirken hata oluştu');
            }
            
        } catch (Exception $e) {
            $error = 'Hata: ' . $e->getMessage();
            
            // Log error
            log_form_submission('leave_approval_error', [
                'izin_id' => $izin_id,
                'action' => $action,
                'error' => $e->getMessage(),
                'employee_id' => $employee_id
            ]);
        }
    }
}

// Check if logged-in user is a test account
$current_user_is_test = false;
try {
    // First try to get email from session user data
    if (!empty($_SESSION['user']['email'] ?? null)) {
        $current_user_is_test = stripos($_SESSION['user']['email'], 'test.bot') !== false;
    } else {
        // Fallback: look up user by employee_id in user_personnel_mapping or personel table
        $user_stmt = $pdo->prepare("
            SELECT k.email
            FROM kullanici k
            LEFT JOIN user_personnel_mapping upm ON k.kullanici_id = upm.kullanici_id
            WHERE upm.personelid = ? AND upm.is_active = 1
            UNION
            SELECT k.email
            FROM kullanici k
            INNER JOIN personel p ON k.kullanici_id = p.associated_user_id
            WHERE p.personelid = ?
        ");
        $user_stmt->execute([$employee_id, $employee_id]);
        $current_user = $user_stmt->fetch(PDO::FETCH_ASSOC);
        $current_user_is_test = $current_user && stripos($current_user['email'] ?? '', 'test.bot') !== false;
    }
} catch (Exception $e) {
    error_log("Error checking if current user is test account: " . $e->getMessage());
}

// Show all personnel in pending leave requests - no personnel email filtering for display
try {
    $stmt = $pdo->prepare("
        SELECT
            i.izinhareketid,
            i.personelid,
            i.izin_tipi,
            i.baslangic,
            i.bitis,
            i.toplam_gun,
            i.aciklama,
            i.freeentry,
            p.ad,
            p.soyad,
            p.personelid,
            p.freeentry as personel_freeentry,
            CONCAT(p.ad, ' ', p.soyad) as talep_eden,
            JSON_EXTRACT(i.freeentry, '$.durum') as durum,
            JSON_EXTRACT(i.freeentry, '$.talep_eden') as talep_eden_json,
            JSON_EXTRACT(i.freeentry, '$.talep_tarihi') as talep_tarihi,
            JSON_EXTRACT(i.freeentry, '$.onaylayan') as onaylayan,
            JSON_EXTRACT(i.freeentry, '$.onay_tarihi') as onay_tarihi,
            JSON_EXTRACT(i.freeentry, '$.yanit_notu') as yanit_notu,
            JSON_EXTRACT(p.freeentry, '$.department_id') as departman_id,
            JSON_EXTRACT(p.freeentry, '$.izin_gunleri') as current_leave_balance,
            d.ad as departman_adi
        FROM izin i
        LEFT JOIN personel p ON i.personelid = p.personelid
        LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
        LEFT JOIN iletisim ilet ON p.personelid = ilet.personelid
        LEFT JOIN departman d ON CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) = d.departmanid
        WHERE (i.freeentry IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') = 'Beklemede')
        AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
        ORDER BY i.baslangic ASC
    ");
    $stmt->execute();
    $bekleyen_izinler = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate KPI count excluding test bots
    try {
        $kpi_query = "
            SELECT COUNT(*) as kpi_count
            FROM izin i
            LEFT JOIN personel p ON i.personelid = p.personelid
            LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
            LEFT JOIN iletisim ilet ON p.personelid = ilet.personelid
            WHERE (i.freeentry IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') = 'Beklemede')
            AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
            AND (JSON_EXTRACT(p.freeentry, '$.mail_adres') IS NULL OR JSON_EXTRACT(p.freeentry, '$.mail_adres') NOT LIKE '%test.bot%')
            AND (ilet.kisisel_mail IS NULL OR ilet.kisisel_mail NOT LIKE '%test.bot%')
        ";
        $kpi_stmt = $pdo->query($kpi_query);
        $kpi_result = $kpi_stmt->fetch(PDO::FETCH_ASSOC);
        $total_pending = $kpi_result['kpi_count'];
    } catch (Exception $e) {
        // Fallback to PHP count if query fails
        $total_pending = count($bekleyen_izinler);
    }

    // Fetch recent leave history for each personnel
    $recent_leaves = [];
    if (!empty($bekleyen_izinler)) {
        $personnel_ids = array_column($bekleyen_izinler, 'personelid');
        $placeholders = str_repeat('?,', count($personnel_ids) - 1) . '?';

        $recent_stmt = $pdo->prepare("
            SELECT
                personelid,
                baslangic,
                bitis,
                toplam_gun,
                izin_tipi
            FROM izin
            WHERE personelid IN ($placeholders)
                AND JSON_EXTRACT(freeentry, '$.durum') = 'Onaylandı'
            ORDER BY baslangic DESC
        ");
        $recent_stmt->execute($personnel_ids);
        $all_recent_leaves = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Group by personnel and get the most recent one
        foreach ($all_recent_leaves as $leave) {
            if (!isset($recent_leaves[$leave['personelid']])) {
                $recent_leaves[$leave['personelid']] = $leave;
            }
        }
    }

    // Process leave requests to add balance check and recent leave info
    foreach ($bekleyen_izinler as &$izin) {
        $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
        $is_paid_leave = in_array($izin['izin_tipi'], $paid_leave_types, true);

        // Check leave balance sufficiency for paid leaves with 10-day threshold policy
        $izin['insufficient_balance'] = false;
        $izin['policy_violation'] = false;
        $izin['current_balance'] = 0;
        $izin['remaining_after'] = 0;
        $izin['shortfall_days'] = 0;

        if ($is_paid_leave) {
            $current_balance = (int)($izin['current_leave_balance'] ?? 0);
            $requested_days = (int)$izin['toplam_gun'];

            $izin['current_balance'] = $current_balance;
            $izin['remaining_after'] = $current_balance - $requested_days;

            if ($current_balance < $requested_days) {
                $shortfall = $requested_days - $current_balance;
                $izin['shortfall_days'] = $shortfall;
                $izin['insufficient_balance'] = true;

                // Policy: Block if shortfall exceeds 10 days, allow with warning if ≤ 10 days
                $izin['policy_violation'] = $shortfall > 10;
                $izin['can_approve'] = $shortfall <= 10;
            } else {
                $izin['can_approve'] = true;
            }
        } else {
            $izin['can_approve'] = true; // Non-paid leaves don't have balance restrictions
        }

        // Add recent leave information
        $personnel_id = $izin['personelid'];
        $izin['recent_leave'] = $recent_leaves[$personnel_id] ?? null;
    }

} catch (Exception $e) {
    $error = 'İzin talepleri yüklenirken hata oluştu: ' . $e->getMessage();
    $bekleyen_izinler = [];
    $total_pending = 0;
}

require_once __DIR__ . '/../includes/header.php';

// Build standardized header buttons using the proper ERP-HR pattern
$header_buttons = [
    [
        'href' => 'izinler.php',
        'icon' => 'fa-list',
        'class' => 'nav-link text-light px-3',
        'title' => 'Tüm izinleri görüntüle'
    ]
];

$right_content = build_header_content($header_buttons);

// Build the main content
ob_start();
?>

<main id="main-content" class="container-fluid py-4">
    <!-- Alert Messages -->
    <?php if ($message): ?>
    <div class="alert alert-primary alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-check-circle me-2" aria-hidden="true"></i>
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-dark alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-exclamation-triangle me-2" aria-hidden="true"></i>
        <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

<!-- Stats Summary -->
<section class="row g-3 mb-4" aria-label="Bekleyen İzin İstatistikleri">
    <div class="col-md-6 col-lg-4">
        <div class="card bg-light border-primary">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="card-title text-dark mb-1">
                        <i class="fa-solid fa-clock me-2"></i>
                        Bekleyen Talepler
                    </h6>
                    <h2 class="mb-0 text-primary"><?= $total_pending ?></h2>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Pending Leave Requests -->
<div class="card bg-light border-primary">
    <div class="card-header bg-primary text-light">
        <h3 class="mb-0">
            <i class="fa-solid fa-clock me-2" aria-hidden="true"></i>
            Bekleyen İzin Talepleri
        </h3>
     </div>
    
    <div class="card-body">
        <?php if (empty($bekleyen_izinler)): ?>
            <div class="alert alert-info text-center py-5">
                <i class="fa-solid fa-info-circle fa-2x mb-3" aria-hidden="true"></i>
                <p class="mb-0">Bekleyen izin talebi bulunmamaktadır.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($bekleyen_izinler as $izin): ?>
                <?php
                try {
                    $start_date = new DateTime($izin['baslangic']);
                } catch (Exception $e) {
                    $start_date = new DateTime();
                }
                try {
                    $end_date = new DateTime($izin['bitis']);
                } catch (Exception $e) {
                    $end_date = new DateTime();
                }
                $today = new DateTime();
                $today_date = new DateTime($today->format('Y-m-d')); // Date only for comparison
                $start_date_only = new DateTime($izin['baslangic'] . ' 00:00:00'); // Ensure date-only comparison
                $diff = $today_date->diff($start_date_only);
                $is_urgent = $diff->days <= 7 && $diff->invert == 0; // Today or future within 7 days
                ?>
                
                <div class="col-12">
                    <div class="card <?= $is_urgent ? 'border-dark' : 'border-primary' ?> h-100">
                        <div class="card-header d-flex justify-content-between align-items-start">
                            <div>
                                <h5 class="mb-1">
                                    <i class="fa-solid fa-user me-2" aria-hidden="true"></i>
                                    <?= htmlspecialchars($izin['talep_eden']) ?>
                                </h5>
                                <p class="mb-0 text-muted small">
                                    <i class="fa-solid fa-id-card me-1" aria-hidden="true"></i>
                                    ID: <?= htmlspecialchars($izin['personelid']) ?>
                                </p>
                            </div>
                   
                        </div>
                    
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">İzin Türü:</span>
                                    <span class="text-muted"><?= htmlspecialchars($izin['izin_tipi']) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Başlangıç:</span>
                                    <span class="text-muted"><?= $start_date ? $start_date->format('d.m.Y') : 'Geçersiz tarih' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Bitiş:</span>
                                    <span class="text-muted"><?= $end_date ? $end_date->format('d.m.Y') : 'Geçersiz tarih' ?></span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Toplam Gün:</span>
                                    <span class="text-muted"><?= $izin['toplam_gun'] ?> gün</span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Departman:</span>
                                    <span class="text-muted"><?= htmlspecialchars($izin['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Talep Tarihi:</span>
                                    <span class="text-muted"><?php 
                                        if ($izin['talep_tarihi']) {
                                            // Clean the date string and handle JSON extraction issues
                                            $date_string = trim($izin['talep_tarihi'], '"\'');
                                            try {
                                                $date = new DateTime($date_string);
                                                echo $date->format('d.m.Y H:i');
                                            } catch (Exception $e) {
                                                echo 'Geçersiz tarih formatı';
                                            }
                                        } else {
                                            echo 'Belirtilmemiş';
                                        }
                                    ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Leave Balance Policy Warnings -->
                        <?php if ($izin['policy_violation']): ?>
                        <div class="alert alert-dark alert-dismissible fade show mt-3" role="alert">
                            <i class="fa-solid fa-exclamation-triangle me-2" aria-hidden="true"></i>
                            <strong>İzin Politikası İhlali!</strong>
                            <p class="mb-1">İstenen gün sayısı mevcut bakiyeden <?= $izin['shortfall_days'] ?> gün fazla.</p>
                            <p class="mb-0 fw-bold">10 günden fazla olan izin talepleri otomatik olarak reddedilir.</p>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php elseif ($izin['insufficient_balance']): ?>
                        <div class="alert alert-warning alert-dismissible fade show mt-3" role="alert">
                            <i class="fa-solid fa-exclamation-circle me-2" aria-hidden="true"></i>
                            <strong>İzin Hakkı Yetersiz!</strong>
                            Mevcut: <?= $izin['current_balance'] ?> gün, Talep edilen: <?= $izin['toplam_gun'] ?> gün
                            <p class="mb-0">Eksik gün: <?= $izin['shortfall_days'] ?> (10 gün ve altında olduğu için onaylanabilir)</p>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php endif; ?>

                        <!-- Balance Information -->
                        <?php if ($izin['current_balance'] > 0 || $izin['insufficient_balance']): ?>
                        <div class="row g-3 mt-2">
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Mevcut İzin Hakkı:</span>
                                    <span class="text-muted"><?= $izin['current_balance'] ?> gün</span>
                                </div>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Kalan Hak:</span>
                                    <span class="text-muted <?= $izin['remaining_after'] < 0 ? 'fw-bold' : '' ?> <?= $izin['policy_violation'] ? 'text-dark' : '' ?>">
                                        <?= $izin['remaining_after'] ?> gün
                                        <?php if ($izin['remaining_after'] < 0): ?>
                                            <span class="badge bg-<?= $izin['policy_violation'] ? 'dark' : 'warning' ?> ms-1">
                                                <?= $izin['policy_violation'] ? 'Politika İhlali' : 'Uyarı' ?>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>
                            <?php if ($izin['insufficient_balance']): ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="d-flex flex-column">
                                    <span class="fw-bold text-dark mb-1">Eksik Gün Sayısı:</span>
                                    <span class="text-<?= $izin['policy_violation'] ? 'dark' : 'warning' ?> fw-bold">
                                        <?= $izin['shortfall_days'] ?> gün
                                    </span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Recent Leave History -->
                        <?php if ($izin['recent_leave']): ?>
                        <div class="row g-3 mt-2">
                            <div class="col-12">
                                <div class="border border-primary rounded p-2 bg-light">
                                    <h6 class="text-dark mb-2">
                                        <i class="fa-solid fa-history me-2"></i>
                                        Son İzin Geçmişi
                                    </h6>
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <span class="fw-bold text-dark">Tarih Aralığı:</span>
                                            <span class="ms-2 text-muted">
                                                <?php
                                                try {
                                                    $recent_start = new DateTime($izin['recent_leave']['baslangic']);
                                                    $recent_end = new DateTime($izin['recent_leave']['bitis']);
                                                    echo $recent_start->format('d.m.Y') . ' - ' . $recent_end->format('d.m.Y');
                                                } catch (Exception $e) {
                                                    echo 'Geçersiz tarih';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                        <div class="col-md-4">
                                            <span class="fw-bold text-dark">İzin Türü:</span>
                                            <span class="ms-2 text-muted"><?= htmlspecialchars($izin['recent_leave']['izin_tipi']) ?></span>
                                        </div>
                                        <div class="col-md-4">
                                            <span class="fw-bold text-dark">Gün Sayısı:</span>
                                            <span class="ms-2 text-muted"><?= $izin['recent_leave']['toplam_gun'] ?> gün</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                    <?php if ($izin['aciklama']): ?>
                        <div class="mt-3">
                            <span class="fw-bold text-dark">Açıklama:</span>
                            <p class="text-muted mb-0 mt-1"><?= htmlspecialchars($izin['aciklama']) ?></p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($can_approve): ?>
                    <div class="card-footer bg-light border-top border-primary">
                        <div class="d-flex gap-3 flex-wrap justify-content-start">
                            <?php if ($izin['policy_violation']): ?>
                                <!-- Policy violation - disable approval, show reject only -->
                                <button type="button"
                                        onclick="showResponseModal(<?= $izin['izinhareketid'] ?>, 'reject')"
                                        class="btn btn-dark px-4 py-2">
                                    <i class="fa-solid fa-times me-2" aria-hidden="true"></i>
                                    Reddet (Politika İhlali)
                                </button>
                                <div class="d-flex align-items-center text-dark fw-bold">
                                    <i class="fa-solid fa-ban me-2" aria-hidden="true"></i>
                                    Onay engellendi - Politika ihlali
                                </div>
                            <?php else: ?>
                                <!-- Normal case - both buttons enabled -->
                                <button type="button"
                                        onclick="showResponseModal(<?= $izin['izinhareketid'] ?>, 'approve')"
                                        class="btn btn-primary px-4 py-2">
                                    <i class="fa-solid fa-check me-2" aria-hidden="true"></i>
                                    Onayla
                                </button>
                                <button type="button"
                                        onclick="showResponseModal(<?= $izin['izinhareketid'] ?>, 'reject')"
                                        class="btn btn-dark px-4 py-2">
                                    <i class="fa-solid fa-times me-2" aria-hidden="true"></i>
                                    Reddet
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="card-footer bg-light border-top border-primary">
                        <div class="d-flex align-items-center justify-content-center text-muted">
                            <i class="fa-solid fa-eye me-2" aria-hidden="true"></i>
                            <small>Sadece görüntüleme izniniz bulunmaktadır</small>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
</div>
</main>

<!-- Response Modal -->
<div id="responseModal" class="modal fade" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-dark text-light">
                <h5 class="modal-title" id="responseModalTitle">İzin Talebi Yanıtla</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <form method="POST" action="" onsubmit="return validateFormSubmission()">
                <div class="modal-body">
                    <input type="hidden" id="responseIzinId" name="izin_id" value="">
                    <input type="hidden" id="responseAction" name="action" value="">

                    <!-- Validation Error Display -->
                    <div id="validationAlert" class="alert alert-dark alert-dismissible fade show d-none" role="alert">
                        <i class="fa-solid fa-exclamation-triangle me-2"></i>
                        <span id="validationMessage"></span>
                        <button type="button" class="btn-close" onclick="hideValidationAlert()"></button>
                    </div>

                    <div class="mb-3">
                        <label for="responseNote" class="form-label fw-bold">
                            <i class="fa-solid fa-comment me-2"></i>Yanıt Notu (Opsiyonel)
                        </label>
                        <textarea
                            id="responseNote"
                            name="response_note"
                            class="form-control"
                            rows="4"
                            maxlength="500"
                            placeholder="Yanıt notunuzu buraya yazın..."
                            oninput="updateCharCounter()"
                            onpaste="handlePaste(event)"
                            onblur="validateTextarea()"
                        ></textarea>
                        <div class="d-flex justify-content-between mt-1">
                            <small class="text-muted">
                                <i class="fa-solid fa-info-circle me-1"></i>
                                Maksimum 500 karakter
                            </small>
                            <small id="charCounter" class="text-muted">
                                <span id="currentChars">0</span>/500 karakter
                            </small>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-medium" data-bs-dismiss="modal">
                        <i class="fa-solid fa-times me-2"></i>
                        İptal
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-paper-plane me-2"></i>
                        Gönder
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div id="detailsModal" class="modal fade" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-light">
                <h5 class="modal-title">İzin Talebi Detayları</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body" id="detailsContent">
                <p>Yükleniyor...</p>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-medium" data-bs-dismiss="modal">
                    <i class="fa-solid fa-times me-2"></i>
                    Kapat
                </button>
            </div>
        </div>
    </div>
</div>



<!-- JavaScript for modals -->
<script>
    // Character counter and text normalization functions
    function updateCharCounter() {
        const textarea = document.getElementById('responseNote');
        const counter = document.getElementById('currentChars');
        const maxLength = 500;

        if (textarea && counter) {
            const currentLength = textarea.value.length;
            counter.textContent = currentLength;

            // Update counter color based on usage
            const counterElement = document.getElementById('charCounter');
            if (currentLength > maxLength * 0.9) {
                counterElement.className = 'text-dark fw-bold';
            } else if (currentLength > maxLength * 0.7) {
                counterElement.className = 'text-warning';
            } else {
                counterElement.className = 'text-muted';
            }
        }
    }

    function handlePaste(event) {
        // Allow paste but normalize the content after a brief delay
        setTimeout(() => {
            const textarea = event.target;
            if (textarea) {
                normalizeTextareaContent(textarea);
                updateCharCounter();
            }
        }, 10);
    }

    function normalizeTextareaContent(textarea) {
        if (!textarea) return;

        let content = textarea.value;

        // Remove excessive whitespace
        content = content.replace(/\s+/g, ' ').trim();

        // Remove control characters except newlines and tabs
        content = content.replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/g, '');

        // Limit to maximum length
        if (content.length > 500) {
            content = content.substring(0, 500);
        }

        textarea.value = content;
    }

    function showResponseModal(izinId, action) {
        document.getElementById('responseIzinId').value = izinId;
        document.getElementById('responseAction').value = action;

        const title = action === 'approve' ? 'İzin Talebini Onayla' : 'İzin Talebini Reddet';
        document.getElementById('responseModalTitle').textContent = title;

        // Initialize character counter
        updateCharCounter();

        const modal = new bootstrap.Modal(document.getElementById('responseModal'));
        modal.show();
    }

    function closeResponseModal() {
        const modal = bootstrap.Modal.getInstance(document.getElementById('responseModal'));
        if (modal) {
            modal.hide();
        }
        document.getElementById('responseNote').value = '';
        hideValidationAlert();
        updateCharCounter(); // Reset counter
    }

    function validateTextarea() {
        const textarea = document.getElementById('responseNote');
        const validationAlert = document.getElementById('validationAlert');
        const validationMessage = document.getElementById('validationMessage');

        if (!textarea || !validationAlert || !validationMessage) return;

        const content = textarea.value;
        let errors = [];

        // Check character limit
        if (content.length > 500) {
            errors.push('Yanıt notu 500 karakteri aşamaz.');
        }

        // Check for potentially dangerous content
        if (/<script[^>]*>.*?<\/script>/is.test(content)) {
            errors.push('Yanıt notunda geçersiz içerik tespit edildi.');
        }

        // Check for excessive special characters
        const specialChars = content.match(/[^\w\sğüşıöçĞÜŞİÖÇ]/g);
        if (specialChars && specialChars.length > content.length * 0.3) {
            errors.push('Yanıt notunda çok fazla özel karakter bulunmaktadır.');
        }

        // Display validation results
        if (errors.length > 0) {
            validationMessage.textContent = errors.join(' ');
            validationAlert.classList.remove('d-none');
            textarea.classList.add('is-invalid');
        } else {
            validationAlert.classList.add('d-none');
            textarea.classList.remove('is-invalid');
        }
    }

    function hideValidationAlert() {
        const validationAlert = document.getElementById('validationAlert');
        const textarea = document.getElementById('responseNote');

        if (validationAlert) {
            validationAlert.classList.add('d-none');
        }
        if (textarea) {
            textarea.classList.remove('is-invalid');
        }
    }

    function validateFormSubmission() {
        const textarea = document.getElementById('responseNote');

        if (!textarea) return true; // Allow submission if textarea not found

        const content = textarea.value;

        // Always normalize content before submission
        normalizeTextareaContent(textarea);

        // Check for validation errors
        let hasErrors = false;

        if (content.length > 500) {
            hasErrors = true;
        }

        if (/<script[^>]*>.*?<\/script>/is.test(content)) {
            hasErrors = true;
        }

        const specialChars = content.match(/[^\w\sğüşıöçĞÜŞİÖÇ]/g);
        if (specialChars && specialChars.length > content.length * 0.3) {
            hasErrors = true;
        }

        if (hasErrors) {
            // Run validation to show errors
            validateTextarea();

            // Scroll to top of modal to show error
            const modalBody = document.querySelector('#responseModal .modal-body');
            if (modalBody) {
                modalBody.scrollTop = 0;
            }

            return false; // Prevent form submission
        }

        return true; // Allow form submission
    }

    function showDetailsModal(izinId) {
        const modal = new bootstrap.Modal(document.getElementById('detailsModal'));
        modal.show();
        
        const content = document.getElementById('detailsContent');
        content.innerHTML = '<p>Yükleniyor...</p>';
        
        // Fetch leave details via AJAX
        fetch(`get_leave_details.php?id=${izinId}`)
            .then(response => response.json())
            .then(data => {
                content.innerHTML = `
                    <div class="row g-3">
                        <!-- Employee Information -->
                        <div class="col-12">
                            <h6 class="text-dark"><i class="fa-solid fa-user me-2"></i>Personel Bilgileri</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <span class="fw-bold">Ad Soyad:</span>
                                    <span class="ms-2">${data.talep_eden && data.talep_eden !== 'null' ? data.talep_eden : 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Personel ID:</span>
                                    <span class="ms-2">${data.personelid || 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Departman:</span>
                                    <span class="ms-2">${data.departman_adi && data.departman_adi !== 'null' ? data.departman_adi : 'Belirtilmemiş'}</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Leave Information -->
                        <div class="col-12">
                            <h6 class="text-dark"><i class="fa-solid fa-calendar-days me-2"></i>İzin Bilgileri</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <span class="fw-bold">İzin Türü:</span>
                                    <span class="ms-2">${data.izin_tipi || 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Başlangıç Tarihi:</span>
                                    <span class="ms-2">${data.baslangic_formatted || 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Bitiş Tarihi:</span>
                                    <span class="ms-2">${data.bitis_formatted || 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Toplam Gün:</span>
                                    <span class="ms-2">${data.toplam_gun || 0} gün</span>
                                </div>
                                ${data.is_paid_leave ? `
                                <div class="col-md-6">
                                    <span class="fw-bold">Mevcut İzin Günü:</span>
                                    <span class="ms-2">${data.available_days || 0} gün</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Kalan İzin Günü:</span>
                                    <span class="ms-2 text-${(data.remaining_days || 0) < 0 ? 'dark' : 'primary'} fw-bold">${data.remaining_days || 0} gün</span>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                        
                        <!-- Request Details -->
                        <div class="col-12">
                            <h6 class="text-dark"><i class="fa-solid fa-clipboard-list me-2"></i>Talep Detayları</h6>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <span class="fw-bold">Talep Eden:</span>
                                    <span class="ms-2">${data.talep_eden && data.talep_eden !== 'null' ? data.talep_eden : 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Talep Tarihi:</span>
                                    <span class="ms-2">${data.talep_tarihi_formatted || 'Belirtilmemiş'}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Durum:</span>
                                    <span class="ms-2 badge bg-${data.durum === 'Onaylandı' ? 'primary' : data.durum === 'Reddedildi' ? 'dark' : 'warning'}">${data.durum || 'Beklemede'}</span>
                                </div>
                                ${data.onaylayan && data.onaylayan !== 'null' ? `
                                <div class="col-md-6">
                                    <span class="fw-bold">Onaylayan:</span>
                                    <span class="ms-2">${data.onaylayan}</span>
                                </div>
                                <div class="col-md-6">
                                    <span class="fw-bold">Onay Tarihi:</span>
                                    <span class="ms-2">${data.onay_tarihi_formatted || 'Belirtilmemiş'}</span>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                        
                        <!-- Description -->
                        ${data.aciklama && data.aciklama !== 'null' ? `
                        <div class="col-12">
                            <h6 class="text-dark"><i class="fa-solid fa-comment me-2"></i>Açıklama</h6>
                            <p class="text-muted mb-0">${data.aciklama}</p>
                        </div>
                        ` : ''}
                        
                        <!-- Response Note -->
                        ${data.yanit_notu && data.yanit_notu !== 'null' ? `
                        <div class="col-12">
                            <h6 class="text-dark"><i class="fa-solid fa-reply me-2"></i>Yanıt Notu</h6>
                            <p class="mb-0 text-muted">${data.yanit_notu}</p>
                        </div>
                        ` : ''}
                    </div>
                `;
            })
            .catch(error => {
                console.error('Error:', error);
                content.innerHTML = `
                    <div class="alert alert-dark">
                        <i class="fa-solid fa-exclamation-triangle me-2" aria-hidden="true"></i>
                        <p class="mb-1">Hata: ${error.message}</p>
                        <p class="mb-0">İzin detayları yüklenirken bir hata oluştu.</p>
                    </div>
                `;
            });
    }

    function closeDetailsModal() {
        const modal = bootstrap.Modal.getInstance(document.getElementById('detailsModal'));
        if (modal) {
            modal.hide();
        }
    }
</script>

<!-- Skip to main content link for accessibility -->
<a href="#main-content" class="visually-hidden-focusable">Ana içeriğe geç</a>

<?php
$content = ob_get_clean();

// Use the unified render_full_page function
render_full_page(
    'Bekleyen İzin Talepleri',
    $content,
    true,   // show_header
    'dashboard.php',  // back_link
    true,   // show_logout
    $right_content,
    'container',
    '',     // additional_js
            ''  // additional_css
);
?> 