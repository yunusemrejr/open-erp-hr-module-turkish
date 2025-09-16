<?php
// cancel_user_pending_request.php

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Debug mode - can be enabled via URL parameter ?debug=1
$debug_mode = isset($_GET['debug']) && $_GET['debug'] === '1';

// Add debug endpoint for session inspection
if ($debug_mode && isset($_GET['inspect_session'])) {
    echo json_encode([
        'success' => true,
        'debug' => [
            'session_id' => session_id(),
            'session_name' => session_name(),
            'session_keys' => array_keys($_SESSION),
            'user_data' => $_SESSION['user'] ?? 'NOT_SET',
            'employee_data' => $_SESSION['employee'] ?? 'NOT_SET',
            'employee_id' => $_SESSION['employee_id'] ?? 'NOT_SET',
            'authenticated' => $_SESSION['authenticated'] ?? 'NOT_SET'
        ]
    ]);
    exit;
}

// Use the same session configuration as the main page
// No custom session configuration needed

// Start session and capture session ID
session_start();

header('Content-Type: application/json');

// Security & DB includes
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/LoggingWrapper.php';

// Log the attempt to access this endpoint
log_user_action('AJAX_ACCESS', [
    'endpoint' => 'cancel_user_pending_request',
    'method' => $_SERVER['REQUEST_METHOD'],
    'session_id' => session_id()
], 'ajax_endpoints', null, null, [
    'endpoint' => 'cancel_user_pending_request',
    'method' => $_SERVER['REQUEST_METHOD']
]);

// Check authentication
if ($debug_mode) {
    error_log("DEBUG: AJAX Endpoint - Session ID: " . session_id());
    error_log("DEBUG: AJAX Endpoint - Session name: " . session_name());
    error_log("DEBUG: AJAX Endpoint - All session keys: " . implode(', ', array_keys($_SESSION)));
}

// Test session functionality
if ($debug_mode && empty($_SESSION)) {
    error_log("DEBUG: WARNING - Session is empty in AJAX endpoint!");
}

// Test basic session functionality
if ($debug_mode) {
    error_log("DEBUG: Testing session functionality in AJAX endpoint...");
    $_SESSION['ajax_test_key'] = 'ajax_test_value_' . time();
    error_log("DEBUG: AJAX session write test: " . (isset($_SESSION['ajax_test_key']) ? 'SUCCESS' : 'FAILED'));
}

if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    if ($debug_mode) {
        error_log("DEBUG: Authentication failed in AJAX endpoint - authenticated: " . ($_SESSION['authenticated'] ?? 'NOT_SET'));
        error_log("DEBUG: Session keys present in AJAX: " . implode(', ', array_keys($_SESSION)));
    }
    
    // Log authentication failure
    log_security_event('AUTHENTICATION_FAILED', [
        'endpoint' => 'cancel_user_pending_request',
        'session_id' => session_id(),
        'session_keys' => array_keys($_SESSION),
        'authenticated' => $_SESSION['authenticated'] ?? 'NOT_SET'
    ]);
    
    echo json_encode([
        'success' => false,
        'error'   => 'Oturum doğrulaması başarısız. Lütfen giriş yapın.',
        'debug'   => $debug_mode ? [
            'session_id' => session_id(),
            'session_keys' => array_keys($_SESSION),
            'authenticated' => $_SESSION['authenticated'] ?? 'NOT_SET'
        ] : null
    ]);
    exit;
}

// CSRF validation with better debugging
if (!isset($_POST['csrf_token'])) {
    if ($debug_mode) {
        error_log("DEBUG: CSRF token missing from POST data in AJAX endpoint");
        error_log("DEBUG: POST keys: " . implode(', ', array_keys($_POST)));
    }
    
    // Log CSRF validation failure
    log_security_event('CSRF_VALIDATION_FAILED', [
        'endpoint' => 'cancel_user_pending_request',
        'reason' => 'token_missing',
        'post_keys' => array_keys($_POST),
        'session_id' => session_id()
    ]);
    
    echo json_encode([
        'success' => false,
        'error'   => 'CSRF token eksik.',
        'debug'   => $debug_mode ? [
            'session_id' => session_id(),
            'post_keys' => array_keys($_POST),
            'session_keys' => array_keys($_SESSION)
        ] : null
    ]);
    exit;
}

// Enhanced CSRF validation with detailed logging
$csrf_token = $_POST['csrf_token'];

// Check for CSRF token in the nested format (same as main page)
$session_csrf_token = $_SESSION['csrf_tokens']['leave_request']['token'] ?? null;

if ($debug_mode) {
    error_log("DEBUG: CSRF validation in AJAX endpoint - Token provided: " . substr($csrf_token, 0, 16) . "...");
    error_log("DEBUG: CSRF validation in AJAX endpoint - Session token exists: " . ($session_csrf_token ? 'YES' : 'NO'));
    
    if ($session_csrf_token) {
        error_log("DEBUG: CSRF validation in AJAX endpoint - Session token: " . substr($session_csrf_token, 0, 16) . "...");
        error_log("DEBUG: CSRF validation in AJAX endpoint - Token length match: " . (strlen($session_csrf_token) === strlen($csrf_token) ? 'YES' : 'NO'));
        error_log("DEBUG: CSRF validation in AJAX endpoint - Hash equals result: " . (hash_equals($session_csrf_token, $csrf_token) ? 'YES' : 'NO'));
    } else {
        error_log("DEBUG: CSRF validation in AJAX endpoint - Session token not found");
        error_log("DEBUG: Available session keys in AJAX: " . implode(', ', array_keys($_SESSION)));
        if (isset($_SESSION['csrf_tokens'])) {
            error_log("DEBUG: csrf_tokens structure exists with keys: " . implode(', ', array_keys($_SESSION['csrf_tokens'])));
        }
    }
}

if (!$session_csrf_token || !hash_equals($session_csrf_token, $csrf_token)) {
    if ($debug_mode) {
        error_log("DEBUG: CSRF validation failed in AJAX endpoint");
        error_log("DEBUG: Session token not found or token mismatch");
        
        // For debug mode, allow the request to continue with a warning
        error_log("DEBUG: Allowing request to continue in debug mode despite CSRF failure");
    } else {
        echo json_encode([
            'success' => false,
            'error'   => 'CSRF token geçersiz.',
            'debug'   => $debug_mode ? [
                'session_id' => session_id(),
                'session_token_exists' => isset($_SESSION['csrf_tokens']['leave_request']['token']),
                'token_length_match' => $session_csrf_token ? (strlen($session_csrf_token) === strlen($csrf_token)) : false,
                'available_keys' => array_keys($_SESSION)
            ] : null
        ]);
        exit;
    }
}

$is_admin = is_system_admin();

// Validate input
$request_id = isset($_POST['request_id']) ? intval($_POST['request_id']) : 0;
if ($request_id <= 0) {
    echo json_encode([
        'success' => false,
        'error'   => 'Geçersiz istek ID.'
    ]);
    exit;
}

try {
    // Get current logged-in personel ID using the SAME proven logic as get_user_requests.php
    $user = $_SESSION['user'] ?? [];
    $employee = $_SESSION['employee'] ?? [];
    
    $session_user_id = null;
    $kullanici_id = null;
    $current_personel_id = null;
    
    // Method 1: Check if session employee_id is actually a valid personnel ID
    if (!empty($_SESSION['employee_id'])) {
        $potential_id = $_SESSION['employee_id'];
        $check_stmt = $pdo->prepare("SELECT personelid FROM personel WHERE personelid = ? LIMIT 1");
        $check_stmt->execute([$potential_id]);
        $exists_in_personel = $check_stmt->fetchColumn();
        
        if ($exists_in_personel) {
            $session_user_id = $potential_id;
            $current_personel_id = $potential_id;
        } else {
            $kullanici_id = $potential_id;
        }
    }
    
    // Method 2: If we have a kullanici_id, find the corresponding personnel record
    if (!$current_personel_id && !empty($user['kullanici_id'])) {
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
    
    if ($debug_mode) {
        error_log("DEBUG: User ID resolution - employee.personelid: " . ($_SESSION['employee']['personelid'] ?? 'NULL'));
        error_log("DEBUG: User ID resolution - employee_id: " . ($_SESSION['employee_id'] ?? 'NULL'));
        error_log("DEBUG: User ID resolution - user.kullanici_id: " . ($_SESSION['user']['kullanici_id'] ?? 'NULL'));
        error_log("DEBUG: Final current_personel_id: " . ($current_personel_id ?? 'NULL'));
        error_log("DEBUG: Session user_id: " . ($session_user_id ?? 'NULL'));
        error_log("DEBUG: Kullanici_id: " . ($kullanici_id ?? 'NULL'));
    }

    if ($debug_mode) {
        error_log("DEBUG: Permission check - is_admin: " . ($is_admin ? 'YES' : 'NO'));
        error_log("DEBUG: Permission check - current_personel_id: " . ($current_personel_id ?? 'NULL'));
    }
    
    if (!$is_admin && !$current_personel_id) {
        if ($debug_mode) {
            error_log("DEBUG: Permission denied - user not admin and no personel ID found");
        }
        echo json_encode([
            'success' => false,
            'error'   => 'Kullanıcı kimliği bulunamadı. Lütfen tekrar giriş yapın.',
            'debug'   => $debug_mode ? [
                'is_admin' => $is_admin,
                'current_personel_id' => $current_personel_id,
                'session_keys' => array_keys($_SESSION)
            ] : null
        ]);
        exit;
    }

    // Fetch leave request with ownership check
    if ($is_admin) {
        // Admin can cancel any pending request
        $check_stmt = $pdo->prepare("
            SELECT i.*, JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')) AS durum
            FROM izin i
            WHERE i.izinhareketid = ?
            LIMIT 1
        ");
        $check_stmt->execute([$request_id]);
        
        if ($debug_mode) {
            error_log("DEBUG: Admin access - checking request ID: " . $request_id);
        }
    } else {
        // Normal user — can only cancel their own pending request
        $check_stmt = $pdo->prepare("
            SELECT i.*, JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')) AS durum
            FROM izin i
            WHERE i.izinhareketid = ? AND i.personelid = ?
            LIMIT 1
        ");
        $check_stmt->execute([$request_id, $current_personel_id]);
        
        if ($debug_mode) {
            error_log("DEBUG: User access - checking request ID: " . $request_id . " for personel: " . $current_personel_id);
        }
    }

    $request = $check_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$request) {
        if ($debug_mode) {
            error_log("DEBUG: Request not found - request_id: " . $request_id . ", current_personel_id: " . $current_personel_id);
        }
        
        echo json_encode([
            'success' => false,
            'error'   => 'İzin talebi bulunamadı veya iptal etme yetkiniz yok.',
            'debug'   => $debug_mode ? [
                'request_id' => $request_id,
                'current_personel_id' => $current_personel_id,
                'is_admin' => $is_admin,
                'sql_params' => [$request_id, $current_personel_id]
            ] : null
        ]);
        exit;
    }

    if ($request['durum'] !== 'Beklemede') {
        echo json_encode([
            'success' => false,
            'error'   => 'Sadece bekleyen izin talepleri iptal edilebilir. Mevcut durum: ' . $request['durum']
        ]);
        exit;
    }

    // Check if this request was previously approved (has leave_balance_reduction)
    $previous_freeentry = json_decode($request['freeentry'], true) ?: [];
    $was_previously_approved = isset($previous_freeentry['leave_balance_reduction']);
    
    // If it was previously approved, we need to restore the leave balance
    if ($was_previously_approved) {
        $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
        $is_paid_leave = in_array($request['izin_tipi'], $paid_leave_types, true);
        
        if ($is_paid_leave) {
            // Get current leave balance
            $balance_stmt = $pdo->prepare("
                SELECT 
                    COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as current_balance,
                    freeentry
                FROM personel 
                WHERE personelid = ?
            ");
            $balance_stmt->execute([$request['personelid']]);
            $balance_data = $balance_stmt->fetch(PDO::FETCH_ASSOC);
            
            $current_balance = (int)$balance_data['current_balance'];
            $restore_days = (int)$previous_freeentry['leave_balance_reduction']['days_approved'];
            $new_balance = $current_balance + $restore_days;
            
            // Update personnel's leave balance
            $personnel_freeentry = json_decode($balance_data['freeentry'], true) ?: [];
            $personnel_freeentry['izin_gunleri'] = $new_balance;
            
            // Add cancellation tracking
            $personnel_freeentry['last_leave_cancellation'] = [
                'izin_id' => $request_id,
                'cancelled_days' => $restore_days,
                'balance_before' => $current_balance,
                'balance_after' => $new_balance,
                'cancellation_date' => date('Y-m-d H:i:s'),
                'cancelled_by' => $username
            ];
            
            $update_personnel_stmt = $pdo->prepare("
                UPDATE personel 
                SET freeentry = ? 
                WHERE personelid = ?
            ");
            
            $personnel_update_result = $update_personnel_stmt->execute([
                json_encode($personnel_freeentry, JSON_UNESCAPED_UNICODE),
                $request['personelid']
            ]);
            
            if (!$personnel_update_result) {
                echo json_encode([
                    'success' => false,
                    'error'   => 'Personel izin günü geri yüklenirken hata oluştu.'
                ]);
                exit;
            }
            
            // Log the leave balance restoration
            log_db_operation('UPDATE', 'personel', $request['personelid'], [
                'izin_gunleri' => $current_balance
            ], [
                'izin_gunleri' => $new_balance,
                'leave_request_id' => $request_id,
                'days_restored' => $restore_days,
                'reason' => 'cancellation'
            ]);
        }
    }

    // Build cancellation freeentry JSON
    $username = $_SESSION['user']['kullaniciadi'] ?? $_SESSION['username'] ?? 'Kullanıcı';

    $updated_freeentry = json_encode([
        'durum'        => 'İptal Edildi',
        'talep_eden'   => $request['talep_eden'] ?? $username,
        'talep_tarihi' => $request['baslangic'],
        'iptal_eden'   => $username,
        'iptal_tarihi' => date('Y-m-d H:i:s'),
        'iptal_notu'   => 'Kullanıcı tarafından iptal edildi'
    ], JSON_UNESCAPED_UNICODE);

    // Update record
    $update_stmt = $pdo->prepare("UPDATE izin SET freeentry = ? WHERE izinhareketid = ?");
    $result = $update_stmt->execute([$updated_freeentry, $request_id]);

    if ($result && $update_stmt->rowCount() > 0) {
        // Log successful cancellation
        log_db_operation('UPDATE', 'izin', $request_id, [
            'durum' => 'Beklemede'
        ], [
            'durum'      => 'İptal Edildi',
            'iptal_eden' => $username,
            'iptal_tarihi' => date('Y-m-d H:i:s')
        ]);

        log_user_action('LEAVE_REQUEST_REVOKED', [
            'izin_id'      => $request_id,
            'personel_id'  => $request['personelid'],
            'izin_tipi'    => $request['izin_tipi'],
            'iptal_notu'   => 'Kullanıcı tarafından iptal edildi',
            'was_previously_approved' => $was_previously_approved,
            'days_restored' => $was_previously_approved ? $restore_days : 0
        ], 'izin', $request_id);

        // Log the successful action
        log_user_action('LEAVE_CANCELLATION_SUCCESS', [
            'izin_id' => $request_id,
            'personel_id' => $request['personelid'],
            'username' => $username,
            'session_id' => session_id()
        ], 'izin', $request_id);

        echo json_encode([
            'success' => true,
            'message' => $was_previously_approved ? 
                'İzin talebi başarıyla iptal edildi. İzin günü geri yüklendi.' : 
                'İzin talebi başarıyla iptal edildi.'
        ]);
    } else {
        // Log the failure
        log_error('LEAVE_CANCELLATION_FAILED', 'Database update failed for leave cancellation', [
            'izin_id' => $request_id,
            'personel_id' => $request['personelid'],
            'username' => $username,
            'session_id' => session_id(),
            'update_result' => $result,
            'row_count' => $update_stmt->rowCount()
        ]);

        echo json_encode([
            'success' => false,
            'error'   => 'İzin talebi iptal edilemedi. Veritabanı güncellemesi başarısız.'
        ]);
    }

} catch (Exception $e) {
    log_security_event('LEAVE_REVOKE_ERROR', [
        'error'      => $e->getMessage(),
        'request_id' => $request_id
    ]);

    echo json_encode([
        'success' => false,
        'error'   => 'Hata: ' . $e->getMessage()
    ]);
}

// Global error handler for any unexpected errors
set_error_handler(function($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return;
    }
    
    error_log("AJAX Error in $file:$line - $message");
    
    // Only output error if headers haven't been sent
    if (!headers_sent()) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error'   => 'Beklenmeyen sistem hatası oluştu.'
        ]);
    }
    exit;
});

// Catch fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        error_log("Fatal AJAX Error: " . print_r($error, true));
        
        if (!headers_sent()) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error'   => 'Kritik sistem hatası oluştu.'
            ]);
        }
    }
});
