<?php
// Ultra-compact session configuration
ini_set('session.cookie_path','/'); ini_set('session.cookie_httponly',1); ini_set('session.cookie_secure',0); ini_set('session.cookie_samesite','Lax');
$debug_log_file=__DIR__.'/izintalepdebug.log'; $debug_start_time=microtime(true);
function debug_log($msg,$data=null,$level='INFO'){
    global $debug_log_file,$debug_start_time;
    $ts=date('Y-m-d H:i:s'); $mem=memory_get_usage(true); $exec=round((microtime(true)-$debug_start_time)*1000,2);
    $log="[$ts][$level][{$exec}ms][MEM:{$mem}B] $msg";
    if($data!==null) $log.="\n".(is_array($data)||is_object($data)?json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PARTIAL_OUTPUT_ON_ERROR):"Data: $data");
    file_put_contents($debug_log_file,$log."\n".str_repeat('-',60)."\n",FILE_APPEND|LOCK_EX);
}

// Consolidated personnel record creation and sync
function auto_create_personnel_record($user, $employee, $session_employee_id) {
    global $pdo;
    try {
        $personelid = $session_employee_id ?: ($employee['personelid'] ?? $user['kullanici_id'] ?? null);
        if (!$personelid) return false;
        $kullanici_id = $user['kullanici_id'] ?? null; $email = $user['email'] ?? ($employee['email'] ?? null);
        [$ad, $soyad] = !empty($employee['ad']) && !empty($employee['soyad']) ? [$employee['ad'], $employee['soyad']] : 
            array_pad(preg_split('/\s+/', trim($user['kullanici_adi'] ?? ''), 2), 2, 'Kullanıcı');
        $ad = $ad ?: 'Kullanıcı'; $soyad = $soyad ?: ($ad === 'Kullanıcı' ? 'Adı' : 'Vurgun');
        
        // Check existing records
        foreach([["SELECT personelid FROM personel WHERE personelid=? OR associated_user_id=? LIMIT 1", [$personelid, $kullanici_id]],
                ["SELECT personelid FROM user_personnel_mapping WHERE kullanici_id=? AND is_active=1 LIMIT 1", [$kullanici_id]]] as [$q, $p]) {
            $stmt = $pdo->prepare($q); try { $stmt->execute($p); if ($id = $stmt->fetchColumn()) return $id; } catch (Exception $e) { debug_log("Check failed", ['error'=>$e->getMessage()]); }
        }
        
        $freeentry = json_encode(['kullanici_id'=>$kullanici_id, 'email'=>$email, 'position'=>'Kullanıcı', 'department_id'=>2, 'izin_gunleri'=>30, 'created_via'=>'auto_create', 'created_at'=>date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE);
        $pdo->prepare("INSERT INTO personel (personelid, ad, soyad, sicil_no, mevcut_calisma_durumu, freeentry) VALUES (?, ?, ?, ?, ?, ?)")->execute([$personelid, $ad, $soyad, 'AUTO_'.$personelid, 'Çalışıyor', $freeentry]);
        debug_log("Personnel record auto-created", compact('personelid','ad','soyad')); return $personelid;
    } catch (Exception $e) { debug_log("Error auto-creating personnel record", ['error'=>$e->getMessage()]); return false; }
}

function sync_missing_personnel_records() {
    global $pdo;
    try {
        $users = []; foreach (['kullanici', 'kullanicilar'] as $t) { try { $users = $pdo->query("SELECT kullanici_id, kullanici_adi, email FROM $t WHERE aktif=1")->fetchAll(PDO::FETCH_ASSOC); if ($users) break; } catch (Exception $e) { debug_log("$t table not found", ['error'=>$e->getMessage()]); } }
        if (!$users) return 0;
        
        $created = 0; $check = $pdo->prepare("SELECT 1 FROM personel WHERE personelid=? OR JSON_EXTRACT(freeentry, '$.kullanici_id')=? OR associated_user_id=? LIMIT 1");
        $map = $pdo->prepare("SELECT 1 FROM user_personnel_mapping WHERE kullanici_id=? AND is_active=1 LIMIT 1");
        $ins = $pdo->prepare("INSERT INTO personel (personelid, ad, soyad, sicil_no, mevcut_calisma_durumu, freeentry) VALUES (?, ?, ?, ?, ?, ?)");
        
        foreach ($users as $u) {
            $id = $u['kullanici_id']; $check->execute([$id, $id, $id]); $map->execute([$id]);
            if ($check->fetchColumn() || $map->fetchColumn()) continue;
            [$ad, $soyad] = array_pad(preg_split('/\s+/', trim($u['kullanici_adi'] ?? ''), 2), 2, 'Kullanıcı');
            $ad = $ad ?: 'Kullanıcı'; $soyad = $soyad ?: ($n[0] ? 'Vurgun' : 'Adı');
            $free = json_encode(['kullanici_id'=>$id, 'email'=>$u['email'], 'position'=>'Kullanıcı', 'department_id'=>2, 'izin_gunleri'=>30, 'created_via'=>'sync', 'created_at'=>date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE);
            $ins->execute([$id, $ad, $soyad, 'SYNC_'.$id, 'Çalışıyor', $free]); $created++;
        }
        debug_log("Sync completed", ['total_users'=>count($users), 'created_records'=>$created]); return $created;
    } catch (Exception $e) { debug_log("Error during sync", ['error'=>$e->getMessage()]); return 0; }
}

debug_log("=== İZİN TALEP SCRIPT STARTED ===", ['script' => __FILE__, 'timestamp' => date('Y-m-d H:i:s')]);
session_start(); foreach (['db','auth','LoggingWrapper','functions','formVersionLogger'] as $inc) require_once __DIR__ . "/../includes/$inc.php";
global $pdo; if (empty($pdo)) $pdo = DatabaseManager::getInstance()->getConnection('main');

// Simplified security class loading
try { require_once __DIR__ . '/../includes/Security.php'; $security = Security::getInstance(); } catch (Exception $e) {
    $security = new class { function validateCSRFToken($t, $a) { $k = "csrf_token_$a"; return !empty($_SESSION[$k]) && hash_equals($_SESSION[$k], $t); }
        function generateCSRFToken($a) { $k = "csrf_token_$a"; return $_SESSION[$k] ?: ($_SESSION[$k] = bin2hex(random_bytes(32))); }
        function enforceActionInterval($a, $s) { $k = "last_action_$a"; $n = time(); if (!empty($_SESSION[$k]) && $n-$_SESSION[$k]<$s) return false; $_SESSION[$k]=$n; return true; } };
}

// Authentication and permission check
if (empty($_SESSION['authenticated'])) { header('Location: login.php'); exit; }
$permissions = $_SESSION['permissions'] ?? []; $required = ['make_izin_talebi_your_my_user_hr', 'make_izin_talebi_for_any_user_hr', 'Administrator'];
if (!array_intersect($required, $permissions)) {
    // Log permission denial for audit trail
    log_unauthorized_access('izin_talep', 'create', 'Required one of: make_izin_talebi_your_my_user_hr, make_izin_talebi_for_any_user_hr, Administrator', [
        'required_permissions' => $required,
        'user_permissions' => $permissions,
        'page' => 'izin_talep.php',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    http_response_code(403); echo "<h1>Erişim Reddedildi</h1><p>İzin talep etme izniniz yok.</p>"; exit;
}

// Comprehensive leave management permission functions
function can_reset_leave_days($permissions) {
    return in_array('reset_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_edit_leave_days($permissions) {
    return in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_add_leave_days($permissions) {
    return in_array('add_new_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function has_comprehensive_leave_access($permissions) {
    return can_reset_leave_days($permissions) && can_edit_leave_days($permissions) && can_add_leave_days($permissions);
}

// Consolidated user mapping check
$current_user_kullanici_id = $_SESSION['user']['kullanici_id'] ?? null; $current_user_already_mapped = false; $current_user_mapped_personelid = null;
if ($current_user_kullanici_id) {
    foreach ([["SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1", "HR center", fn($pdo) => $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'")->rowCount()],
              ["SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1", "user_personnel_mapping"],
              ["SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1", "legacy freeentry"]] as [$sql, $label, $colCheck]) {
        if ($colCheck && !$colCheck($pdo)) continue;
        try { $id = $pdo->prepare($sql); $id->execute([$current_user_kullanici_id]);
            if ($current_user_mapped_personelid = $id->fetchColumn()) { $current_user_already_mapped = true; break; }
        } catch (Exception $e) { debug_log("Mapping error ($label)", ['error' => $e->getMessage()]); }
    }
    $current_user_already_mapped = (bool)$current_user_mapped_personelid;
}

if ($current_user_already_mapped) {
    $current_personel_id = $current_user_mapped_personelid;
} else {
    if (is_system_admin() && ($sync_result = sync_missing_personnel_records()) > 0) {
        $message = "Sistem senkronizasyonu tamamlandı. {$sync_result} yeni personel kaydı oluşturuldu.";
    }
}

require_once __DIR__ . '/../includes/footer.php'; 
require_once __DIR__ . '/../includes/LeaveCalculator.php';
[$message, $error, $is_admin] = ['', '', is_system_admin()];

// Input validation functions (using existing normalize_text_input from functions.php)

function validate_input_data($data) {
    $errors = [];

    // Validate personel_id
    if (empty($data['personel_id']) || !is_numeric($data['personel_id'])) {
        $errors[] = 'Geçerli bir personel seçimi yapınız.';
    }

    // Validate izin_tipi
    $valid_types = ['Yıllık İzin', 'Hastalık İzni', 'Mazeret İzni', 'Ücretsiz İzin', 'Doğum İzni', 'Babalar İzni', 'Evlilik İzni', 'Ölüm İzni', 'Diğer'];
    if (empty($data['izin_tipi']) || !in_array($data['izin_tipi'], $valid_types, true)) {
        $errors[] = 'Geçerli bir izin tipi seçiniz.';
    }

    // Validate dates
    if (empty($data['baslangic']) || !strtotime($data['baslangic'])) {
        $errors[] = 'Geçerli bir başlangıç tarihi giriniz.';
    }
    if (empty($data['bitis']) || !strtotime($data['bitis'])) {
        $errors[] = 'Geçerli bir bitiş tarihi giriniz.';
    }

    if (!empty($data['baslangic']) && !empty($data['bitis']) && strtotime($data['baslangic']) && strtotime($data['bitis'])) {
        if (strtotime($data['baslangic']) > strtotime($data['bitis'])) {
            $errors[] = 'Başlangıç tarihi bitiş tarihinden sonra olamaz.';
        }
    }

    // Validate aciklama length
    if (isset($data['aciklama']) && strlen($data['aciklama']) > 1000) {
        $errors[] = 'Açıklama alanı 1000 karakteri aşamaz.';
    }

    return $errors;
}

/**
 * Log leave request creation with comprehensive details
 */
function log_leave_request_creation($izin_id, $personel_id, $izin_tipi, $baslangic, $bitis, $toplam_gun, $aciklama, $user_id = null) {
    global $pdo;

    try {
        $user_id = $user_id ?: ($_SESSION['employee_id'] ?? null);

        // Get personnel details for logging
        $personel_stmt = $pdo->prepare("SELECT ad, soyad FROM personel WHERE personelid = ?");
        $personel_stmt->execute([$personel_id]);
        $personel = $personel_stmt->fetch(PDO::FETCH_ASSOC);

        $log_data = [
            'izin_id' => $izin_id,
            'personel_id' => $personel_id,
            'personel_adi' => $personel ? ($personel['ad'] . ' ' . $personel['soyad']) : 'Bilinmiyor',
            'izin_tipi' => $izin_tipi,
            'baslangic' => $baslangic,
            'bitis' => $bitis,
            'toplam_gun' => $toplam_gun,
            'aciklama' => $aciklama,
            'created_by' => $user_id,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];

        $stmt = $pdo->prepare("
            INSERT INTO user_audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, 'CREATE_LEAVE_REQUEST', 'izin', ?, NULL, ?, ?, ?)
        ");

        $stmt->execute([
            $user_id,
            $izin_id,
            json_encode($log_data, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        debug_log("Leave request creation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log("Error logging leave request creation", ['error' => $e->getMessage()]);
        return false;
    }
}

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

/**
 * Log leave request cancellation with comprehensive details
 */
function log_leave_request_cancellation($izin_id, $personel_id, $reason = '', $user_id = null) {
    global $pdo;

    try {
        $user_id = $user_id ?: ($_SESSION['employee_id'] ?? null);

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
            'cancellation_reason' => $reason,
            'cancelled_by' => $user_id,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];

        $stmt = $pdo->prepare("
            INSERT INTO user_audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, 'CANCEL_LEAVE_REQUEST', 'izin', ?, NULL, ?, ?, ?)
        ");

        $stmt->execute([
            $user_id,
            $izin_id,
            json_encode($log_data, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        debug_log("Leave request cancellation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log("Error logging leave request cancellation", ['error' => $e->getMessage()]);
        return false;
    }
}

/**
 * Log leave days operations (add, edit, reset)
 */
function log_leave_days_operation($action_type, $personel_id, $old_days, $new_days, $reason = '', $user_id = null) {
    global $pdo;

    try {
        $user_id = $user_id ?: ($_SESSION['employee_id'] ?? null);

        // Get personnel details
        $personel_stmt = $pdo->prepare("SELECT ad, soyad FROM personel WHERE personelid = ?");
        $personel_stmt->execute([$personel_id]);
        $personel = $personel_stmt->fetch(PDO::FETCH_ASSOC);

        $log_data = [
            'personel_id' => $personel_id,
            'personel_adi' => $personel ? ($personel['ad'] . ' ' . $personel['soyad']) : 'Bilinmiyor',
            'action_type' => $action_type,
            'old_leave_days' => $old_days,
            'new_leave_days' => $new_days,
            'days_difference' => $new_days - $old_days,
            'reason' => $reason,
            'performed_by' => $user_id,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];

        $stmt = $pdo->prepare("
            INSERT INTO user_audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, ?, 'personel', ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $user_id,
            $action_type,
            $personel_id,
            json_encode(['leave_days' => $old_days], JSON_UNESCAPED_UNICODE),
            json_encode($log_data, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        debug_log("Leave days operation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log("Error logging leave days operation", ['error' => $e->getMessage()]);
        return false;
    }
}

// Consolidated form processing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_request') {
    $csrf_ok = $security->validateCSRFToken($_POST['csrf_token'] ?? '', 'leave_request');
    $interval_ok = $security->enforceActionInterval('leave_request_submit', 2);
    
    if (!$csrf_ok || !$interval_ok) { $error = 'Güvenlik kontrolü başarısız.'; } else {
        // Extract and normalize input data
        $raw_data = [
            'personel_id' => $_POST['personel_id'] ?? '',
            'izin_tipi' => $_POST['izin_tipi'] ?? '',
            'baslangic' => $_POST['baslangic'] ?? '',
            'bitis' => $_POST['bitis'] ?? '',
            'aciklama' => $_POST['aciklama'] ?? ''
        ];

        // Validate input data
        $validation_errors = validate_input_data($raw_data);
        if (!empty($validation_errors)) {
            $error = implode('<br>', $validation_errors);
        } else {
            // Normalize inputs
            $personel_id = (int)$raw_data['personel_id'];
            $izin_tipi = trim($raw_data['izin_tipi']);
            $baslangic = trim($raw_data['baslangic']);
            $bitis = trim($raw_data['bitis']);
            $aciklama = normalize_text_input($raw_data['aciklama'], 1000);

                try {
                    // Use the new LeaveCalculator for accurate calculations
                    $leaveCalculator = new LeaveCalculator($pdo);
                    $validation = $leaveCalculator->validateLeaveRequest($personel_id, $baslangic, $bitis, $izin_tipi);
                    
                    if (!$validation['valid']) {
                        if (isset($validation['error'])) {
                            $error = $validation['error'];
                        } else {
                            $error = "İzin talebi geçersiz: Yetersiz izin günü veya limit aşıldı.";
                        }
                    } else {
                        // Get the calculated leave days
                        $calculation = $validation['calculation'];
                        $toplam_gun = $calculation['final_days'];
                        
                        // Prepare freeentry data with calculation details
                        $freeentry_data = [
                            'durum' => 'Beklemede',
                            'talep_eden' => $_SESSION['user']['kullanici_adi'] ?? $_SESSION['user']['kullaniciadi'] ?? 'Sistem',
                            'talep_tarihi' => date('Y-m-d H:i:s'),
                            'onaylayan' => null,
                            'onay_tarihi' => null,
                            'yanit_notu' => null,
                            'calculation_details' => $calculation['calculation_details'],
                            'holidays_excluded' => $calculation['holidays'],
                            'saturday_deductions' => $calculation['saturday_deductions']
                        ];
                        
                        // Add balance information for paid leaves
                        if (isset($validation['balance_after_request'])) {
                            $freeentry_data['leave_balance_before'] = $validation['actual_available'];
                            $freeentry_data['leave_balance_after'] = $validation['balance_after_request'];
                            $freeentry_data['insufficient_days_warning'] = $validation['warning'];
                        }
                        
                        // Add unpaid leave information
                        if (isset($validation['remaining_unpaid'])) {
                            $freeentry_data['unpaid_leave_used'] = $toplam_gun;
                            $freeentry_data['unpaid_leave_remaining'] = $validation['remaining_unpaid'] - $toplam_gun;
                        }
                        
                        $freeentry = json_encode($freeentry_data, JSON_UNESCAPED_UNICODE);
                        
                        // Insert the leave request
                        $next_id = $pdo->query("SELECT COALESCE(MAX(izinhareketid),0)+1 FROM izin")->fetchColumn();
                        $pdo->prepare('INSERT INTO izin (izinhareketid,personelid,izin_tipi,baslangic,bitis,toplam_gun,aciklama,freeentry) VALUES (?,?,?,?,?,?,?,?)')->execute([$next_id, $personel_id, $izin_tipi, $baslangic, $bitis, $toplam_gun, $aciklama, $freeentry]);

                        // Log the leave request creation
                        log_leave_request_creation($next_id, $personel_id, $izin_tipi, $baslangic, $bitis, $toplam_gun, $aciklama);

                        // Log the form action using FormVersionLogger
                        $formLogger = FormVersionLogger::getInstance();
                        $newValues = [
                            'izinhareketid' => $next_id,
                            'personelid' => $personel_id,
                            'izin_tipi' => $izin_tipi,
                            'baslangic' => $baslangic,
                            'bitis' => $bitis,
                            'toplam_gun' => $toplam_gun,
                            'aciklama' => $aciklama,
                            'freeentry' => $freeentry
                        ];
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'action_type' => 'create_leave_request',
                            'calculation_details' => $calculation['calculation_details'],
                            'holidays_excluded' => count($calculation['holidays']),
                            'saturday_deductions' => $calculation['saturday_deductions']
                        ];
                        
                        // Add validation details
                        if (isset($validation['balance_after_request'])) {
                            $additionalData['leave_type'] = 'paid';
                            $additionalData['available_days'] = $validation['available_days'];
                            $additionalData['used_days'] = $validation['used_days'];
                            $additionalData['actual_available'] = $validation['actual_available'];
                            $additionalData['balance_after_request'] = $validation['balance_after_request'];
                            $additionalData['insufficient_days_warning'] = $validation['warning'];
                        } else {
                            $additionalData['leave_type'] = 'unpaid';
                            $additionalData['max_unpaid'] = $validation['max_unpaid'];
                            $additionalData['used_unpaid'] = $validation['used_unpaid'];
                            $additionalData['remaining_unpaid'] = $validation['remaining_unpaid'];
                        }
                        
                        $formLogger->logCreate(
                            'izin_talep.php',
                            'leave_request_form',
                            $next_id,
                            $newValues,
                            $additionalData
                        );

                        // Prepare success message with calculation details
                        $message_parts = ["İzin talebi başarıyla gönderildi."];
                        $message_parts[] = "Hesaplanan izin günü: {$toplam_gun} gün";
                        
                        if ($calculation['holiday_days'] > 0) {
                            $message_parts[] = "Resmi tatiller hariç: {$calculation['holiday_days']} gün";
                        }
                        
                        if ($calculation['saturday_deductions'] > 0) {
                            $message_parts[] = "Cumartesi kesintileri: -{$calculation['saturday_deductions']} gün";
                        }
                        
                        if (isset($validation['balance_after_request'])) {
                            if ($validation['balance_after_request'] >= 0) {
                                $message_parts[] = "Kalan izin günü: {$validation['balance_after_request']} gün";
                            } else {
                                $message_parts[] = "Uyarı: Negatif bakiye! Kalan izin günü: {$validation['balance_after_request']} gün";
                            }
                        } elseif (isset($validation['remaining_unpaid'])) {
                            $message_parts[] = "Kalan ücretsiz izin günü: " . ($validation['remaining_unpaid'] - $toplam_gun) . " gün";
                        }
                        
                        $message = implode(" | ", $message_parts);
                    }
                } catch (Exception $e) { 
                    $error = 'İzin talebi oluşturulurken bir hata oluştu: ' . $e->getMessage(); 
                    debug_log("Leave request creation error", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
                }
            }
        }
    }

// Handle AJAX request for leave calculation
if (isset($_GET['action']) && $_GET['action'] === 'calculate_leave' && isset($_GET['start_date']) && isset($_GET['end_date'])) {
    header('Content-Type: application/json');
    
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
    $leave_type = $_GET['leave_type'] ?? '';
    
    try {
        $leaveCalculator = new LeaveCalculator($pdo);
        $calculation = $leaveCalculator->calculateLeaveDays($start_date, $end_date, true);
        $breakdown = $leaveCalculator->getCalculationBreakdown($start_date, $end_date, true);
        
        echo json_encode([
            'success' => true,
            'calculation' => $calculation,
            'breakdown' => $breakdown
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle AJAX request for canceling leave requests
if (isset($_GET['action']) && $_GET['action'] === 'cancel_leave_request' && isset($_GET['request_id'])) {
    header('Content-Type: application/json');
    
    $request_id = (int)$_GET['request_id'];
    
    // Use the same personnel ID resolution logic as the main page
    $current_personel_id = null;
    $user = $_SESSION['user'] ?? [];
    $employee = $_SESSION['employee_id'] ?? [];
    $session_employee_id = $_SESSION['employee_id'] ?? null;
    
    // Try to resolve personnel ID using the same logic as main page
    $try_map = [
        ["SELECT personelid FROM personel WHERE personelid = ? LIMIT 1", $session_employee_id],
        ["SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1", $user['kullanici_id'] ?? null],
        ["SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1", $user['kullanici_id'] ?? null],
        ["SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1", $user['kullanici_id'] ?? null],
        ["SELECT personelid FROM personel WHERE personelid = ? LIMIT 1", $employee['personelid'] ?? null]
    ];
    
    foreach ($try_map as $map) {
        $sql = $map[0];
        $param = $map[1];
        
        if ($current_personel_id || !$param) continue;
        try { 
            $stmt = $pdo->prepare($sql); 
            $stmt->execute([$param]); 
            $result = $stmt->fetchColumn();
            if ($result) { $current_personel_id = $result; break; }
        } catch (Exception $e) { 
            error_log("Personnel ID resolution failed: " . $e->getMessage());
        }
    }
    
    if (!$current_personel_id) {
        echo json_encode(['success' => false, 'error' => 'Personel bilgisi bulunamadı']);
        exit;
    }
    
    try {
        // First, verify the request belongs to the current user and is pending
        $stmt = $pdo->prepare("
            SELECT i.izinhareketid, i.personelid, i.izin_tipi, i.baslangic, i.bitis, i.toplam_gun, i.aciklama,
                   COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')), ''), 'Beklemede') AS durum
            FROM izin i 
            WHERE i.izinhareketid = ? AND i.personelid = ?
        ");
        $stmt->execute([$request_id, $current_personel_id]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) {
            echo json_encode(['success' => false, 'error' => 'İzin talebi bulunamadı veya size ait değil']);
            exit;
        }
        
        if ($request['durum'] !== 'Beklemede') {
            echo json_encode(['success' => false, 'error' => 'Sadece beklemedeki talepler iptal edilebilir. Mevcut durum: ' . $request['durum']]);
            exit;
        }
        
        // Update the request status to cancelled
        $stmt = $pdo->prepare("
            UPDATE izin 
            SET freeentry = JSON_SET(
                COALESCE(freeentry, '{}'),
                '$.durum', 'İptal Edildi',
                '$.iptal_tarihi', NOW(),
                '$.iptal_eden', ?,
                '$.iptal_notu', 'Talep sahibi tarafından iptal edildi'
            )
            WHERE izinhareketid = ?
        ");
        $update_result = $stmt->execute([$current_personel_id, $request_id]);
        
        if (!$update_result) {
            echo json_encode(['success' => false, 'error' => 'İptal işlemi başarısız oldu']);
            exit;
        }
        
        // Log the cancellation
        try {
            log_leave_request_cancellation($request_id, $current_personel_id, 'Talep sahibi tarafından iptal edildi');
        } catch (Exception $log_error) {
            // Don't fail the whole operation if logging fails
            error_log("Cancel request - Logging failed: " . $log_error->getMessage());
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'İzin talebi başarıyla iptal edildi'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'İptal işlemi sırasında hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Handle AJAX request for user leave requests
if (isset($_GET['action']) && $_GET['action'] === 'get_user_requests' && isset($_GET['personel_id'])) {
    header('Content-Type: application/json');

    $requested_personel_id = (int)$_GET['personel_id'];

    // Define permissions and current personnel ID for AJAX context
    $permissions = $_SESSION['permissions'] ?? [];
    $perm_any = in_array('make_izin_talebi_for_any_user_hr', $permissions, true);
    $is_admin = in_array('Administrator', $permissions);

    // Get current personnel ID for the logged-in user
    $current_personel_id = null;
    if (!empty($_SESSION['user']['kullanici_id'])) {
        $user_id = $_SESSION['user']['kullanici_id'];
        $stmt = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
        $stmt->execute([$user_id]);
        $current_personel_id = $stmt->fetchColumn();
    }

    // Security check - user can only see their own requests unless they have permission
    if (!$is_admin && !$perm_any && $requested_personel_id !== $current_personel_id) {
        echo json_encode(['success' => false, 'error' => 'Yetkisiz erişim']);
        exit;
    }

    try {
        // Debug logging
        error_log("AJAX: Fetching leave requests for personnel ID: $requested_personel_id");

        $stmt = $pdo->prepare("
            SELECT i.izinhareketid, i.izin_tipi, i.baslangic, i.bitis, i.toplam_gun, i.aciklama,
                   d.ad AS departman_adi,
                   COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')), ''), 'Beklemede') AS durum,
                   COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.yanit_notu')), ''), JSON_EXTRACT(i.freeentry, '$.yanit_notu')) AS yanit_notu,
                   COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onaylayan')), ''), JSON_EXTRACT(i.freeentry, '$.onaylayan')) AS onaylayan,
                   COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onay_tarihi')), ''), JSON_EXTRACT(i.freeentry, '$.onay_tarihi')) AS onay_tarihi,
                   i.freeentry
            FROM izin i
            JOIN personel p ON p.personelid = i.personelid
            LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
            WHERE i.personelid = ? ORDER BY i.baslangic DESC LIMIT 10
        ");
        $stmt->execute([$requested_personel_id]);
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Debug logging
        error_log("AJAX: Found " . count($requests) . " leave requests for personnel ID: $requested_personel_id");

        echo json_encode([
            'success' => true,
            'requests' => $requests ?: []
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Consolidated personnel list logic
$permissions = $permissions ?? []; $perm_any = in_array('make_izin_talebi_for_any_user_hr', $permissions, true); $perm_own = in_array('make_izin_talebi_your_my_user_hr', $permissions, true);
$current_personel_id = null;

if (!empty($current_user_already_mapped) && !empty($current_user_mapped_personelid)) {
    $current_personel_id = $current_user_mapped_personelid;
} else {
    if (is_system_admin() && ($sync_result = sync_missing_personnel_records()) > 0) {
        $message = "Sistem senkronizasyonu tamamlandı. {$sync_result} yeni personel kaydı oluşturuldu.";
    }
    
    // Only try to resolve personnel ID if not already mapped
    if (!$current_personel_id) {
        $user = $_SESSION['user'] ?? []; $employee = $_SESSION['employee_id'] ?? []; $session_employee_id = $_SESSION['employee_id'] ?? null;
        
        // Consolidated personnel ID resolution
        $try_map = [
            ["SELECT personelid FROM personel WHERE personelid = ? LIMIT 1", $session_employee_id],
            ["SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1", $user['kullanici_id'] ?? null, fn() => $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'")->rowCount()],
            ["SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1", $user['kullanici_id'] ?? null, fn() => $pdo->query("SHOW COLUMNS FROM personel LIKE 'user_personnel_mapping'")->rowCount()],
            ["SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1", $user['kullanici_id'] ?? null],
            ["SELECT personelid FROM personel WHERE personelid = ? LIMIT 1", $employee['personelid'] ?? null]
        ];
        
        foreach ($try_map as $map) {
            $sql = $map[0];
            $param = $map[1];
            $cond = $map[2] ?? null;
        
            if ($current_personel_id || !$param || ($cond && !$cond())) continue;
            try { 
                $stmt = $pdo->prepare($sql); 
                $stmt->execute([$param]); 
                $result = $stmt->fetchColumn();
                if ($result) { $current_personel_id = $result; break; }
            } catch (Exception $e) { }
        }
    }
}

// Consolidated personnel query with permission filtering
$personnel_query = "
    SELECT p.personelid, p.ad, p.soyad, p.sicil_no,
           COALESCE(JSON_EXTRACT(p.freeentry, '$.position'), 'Belirtilmemiş') as pozisyon,
           COALESCE(JSON_EXTRACT(p.freeentry, '$.department_id'), '') as departman_id,
           COALESCE(JSON_EXTRACT(p.freeentry, '$.izin_gunleri'), 0) as leave_days,
           d.ad as departman_adi
    FROM personel p
    LEFT JOIN departman d ON CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) = d.departmanid
    WHERE p.mevcut_calisma_durumu = 'Çalışıyor'";

// Apply permission-based filtering
if ($is_admin || $perm_any) {
    // Admin or users with 'make_izin_talebi_for_any_user_hr' can see all personnel
    $personnel_query .= "";
} elseif ($perm_own) {
    // Users with 'make_izin_talebi_your_my_user_hr' can only see themselves
    $personnel_query .= $current_personel_id ? " AND p.personelid = " . intval($current_personel_id) : " AND 1=0";
} else {
    // Users with no leave permissions can only see themselves
    $personnel_query .= $current_personel_id ? " AND p.personelid = " . intval($current_personel_id) : " AND 1=0";
}

$personnel_query .= " ORDER BY p.ad, p.soyad";

$personnel_list = $pdo->query($personnel_query)->fetchAll(PDO::FETCH_ASSOC);
$personnel_list = array_map(function($p) { $p['leave_days'] = (int)($p['leave_days'] ?? 0); return $p; }, $personnel_list);

// Consolidated user requests query
$user_requests = [];
if ($current_personel_id) {
         $stmt = $pdo->prepare("
         SELECT i.izinhareketid, i.izin_tipi, i.baslangic, i.bitis, i.toplam_gun, i.aciklama,
                d.ad AS departman_adi,
                COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')), ''), 'Beklemede') AS durum,
                COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.yanit_notu')), ''), JSON_EXTRACT(i.freeentry, '$.yanit_notu')) AS yanit_notu,
                COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onaylayan')), ''), JSON_EXTRACT(i.freeentry, '$.onaylayan')) AS onaylayan,
                COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onay_tarihi')), ''), JSON_EXTRACT(i.freeentry, '$.onay_tarihi')) AS onay_tarihi,
                i.freeentry
        FROM izin i
        JOIN personel p ON p.personelid = i.personelid
        LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE i.personelid = ? ORDER BY i.baslangic DESC LIMIT 10
     ");
     $stmt->execute([$current_personel_id]);
     $user_requests = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

require_once __DIR__ . '/../includes/header.php';
$_SESSION['csrf_tokens']['leave_request'] = ['token' => $csrf_token = $security->generateCSRFToken('leave_request'), 'expires' => time() + 3600];

// Consolidated header buttons - rules-compliant
$header_buttons = [];

// Add buttons based on comprehensive permissions
if (can_edit_leave_days($permissions)) {
    $header_buttons[] = [
        'href' => 'bekleyen_izinler.php',
        'icon' => 'fa-clock',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'Bekleyen izin talepleri'
    ];
}

if (in_array('view_personnel_izin_durumu_list_hr', $permissions) || in_array('Administrator', $permissions)) {
    $header_buttons[] = [
        'href' => 'izinler.php',
        'icon' => 'fa-list',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'Tüm izinleri'
    ];
}

// Add comprehensive management button if user has all permissions
if (has_comprehensive_leave_access($permissions)) {
    $header_buttons[] = [
        'href' => 'izin_detail.php?action=create',
        'icon' => 'fa-calendar-plus',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'İzin Yönetimi'
    ];
}
$right_content = build_header_content($header_buttons);

ob_start();
?>
    <li>
        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-check-circle me-2"></i><?= htmlspecialchars($message) ?>
            <div class="mt-2 small opacity-75">
                <i class="fa-solid fa-clock me-1"></i>Dashboard'a yönlendiriliyorsunuz... <span id="countdown">1</span> saniye
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <script>let c = 1, e = document.getElementById('countdown'); setTimeout(() => { if(e) e.textContent = 0; location.href='dashboard.php'; }, 1000);</script>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-exclamation-triangle me-2"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
 
        <div class="container-fluid">
            
            
            <section class="card shadow-sm mb-4">
                <div class="card-header bg-primary text-light">
                    <h3 class="card-title mb-0"><i class="fa-solid fa-calendar-plus me-2"></i>Yeni İzin Talebi</h3>
                </div>
                <div class="card-body">
                    <form method="POST" class="needs-validation" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="action" value="submit_request">
                        
                        <div class="mb-3">
                            <label for="personel_select" class="form-label fw-bold">Personel</label>
                            <select name="personel_id" id="personel_select" class="form-select border-medium" required>
                                <option value="">Seçiniz</option>
                                <?php foreach ($personnel_list as $p): ?>
                                    <option value="<?= $p['personelid'] ?>" data-leave-days="<?= $p['leave_days'] ?>">
                                        <?= htmlspecialchars("{$p['ad']} {$p['soyad']} - {$p['departman_adi']}") ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" id="leave_balance">
                                <span class="text-medium">Mevcut İzin Günü: </span>
                                <span id="available_days" class="fw-bold text-primary">0</span> gün
                                <div id="balance_warning" class="mt-1" style="display: none;"></div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="izin_tipi" class="form-label fw-bold">İzin Tipi</label>
                            <select name="izin_tipi" id="izin_tipi" class="form-select border-medium" required>
                                <option value="">Seçiniz</option>
                                <?php foreach (["Yıllık İzin","Hastalık İzni","Mazeret İzni","Ücretsiz İzin","Doğum İzni","Babalar İzni","Evlilik İzni","Ölüm İzni","Diğer"] as $tip): ?>
                                    <option value="<?= $tip ?>"><?= $tip ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="row mb-3">
                            <?php foreach (['baslangic' => 'Başlangıç Tarihi', 'bitis' => 'Bitiş Tarihi'] as $id => $label): ?>
                            <div class="col-md-6">
                                <label for="<?= $id ?>" class="form-label fw-bold"><?= $label ?></label>
                                <input type="date" name="<?= $id ?>" id="<?= $id ?>" class="form-control border-medium" required 
                                       <?php if (!in_array('Administrator', $permissions) && !in_array('make_izin_talebi_for_any_user_hr', $permissions)): ?>
                                       min="<?= date('Y-m-d') ?>"
                                       <?php endif; ?>>
                      
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="alert alert-info mb-3" id="leave_validation" style="display: none;">
                            <div class="d-flex align-items-center">
                                <i class="fa-solid fa-info-circle me-2 text-info"></i>
                                <div>
                                    <div class="fw-bold">İzin Günü Kontrolü</div>
                                    <div class="small">Talep edilen: <span id="requested_days" class="fw-bold">0</span> gün | Mevcut: <span id="current_available_days" class="fw-bold">0</span> gün</div>
                                    <div id="validation_message" class="small mt-1"></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fa-solid fa-info-circle me-2 text-info"></i>
                                <div>
                                    <div class="fw-bold">İzin Talebi Politikası</div>
                                    <div class="small">Yetersiz izin günü olsa bile talep edebilirsiniz. Ancak bakiye -10 günün altına düşecek talepler reddedilir.</div>
                                </div>
                            </div>
                        </div>
                        
                      
                        
                        <div class="mb-3">
                            <label for="aciklama" class="form-label fw-bold">Açıklama</label>
                            <textarea name="aciklama" id="aciklama" class="form-control border-medium" rows="4" maxlength="1000" placeholder="İzin talebinizin nedenini ve detaylarını açıklayın..." oninput="updateCharCount()"></textarea>
                            <div class="form-text">
                                <small class="text-muted">
                                    <span id="char_count">0</span>/1000 karakter
                                    <span id="char_warning" class="text-warning" style="display: none;">
                                        <i class="fa-solid fa-exclamation-triangle me-1"></i>Maksimum karaktere ulaşıldı
                                    </span>
                                </small>
                            </div>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <?php foreach ([['submit', 'submit_btn', 'İzin Talebi Gönder', 'btn-primary'], ['reset', '', 'Temizle', 'btn-outline-secondary']] as [$type, $id, $text, $class]): ?>
                            <button type="<?= $type ?>"<?= $id ? " id=\"$id\"" : "" ?> class="btn <?= $class ?>"<?= $type === 'submit' ? ' disabled' : '' ?>>
                                <i class="fa-solid fa-<?= $type === 'submit' ? 'paper-plane' : 'eraser' ?> me-1"></i><?= $text ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </form>
                </div>
            </section>
            
            <section class="card shadow-sm" aria-label="İzin Talepleri">
                <div class="card-header bg-medium text-light">
                    <h4 class="card-title mb-0"><i class="fa-solid fa-list-check me-2"></i>İzin Talepleri</h4>
                </div>
                <div class="card-body">
                    <?php
                    $can_select_any_user = $is_admin || $perm_any;
                    $can_select_dept_users = false; // Users with perm_own can only see themselves now
                    $can_only_see_self = !$can_select_any_user;

                    // Show initial table only if user can only see themselves AND has requests
                    $show_initial_table = ($can_only_see_self || $can_select_dept_users) && $current_personel_id && !empty($user_requests);
                    ?>

                    <?php if ($show_initial_table): ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead class="bg-medium text-light">
                                    <tr>
                                        <th>İzin Tipi</th>
                                        <th>Başlangıç</th>
                                        <th>Bitiş</th>
                                        <th>Toplam Gün</th>
                                        <th>Durum</th>
                                        <th>Onaylayan/Reddeden</th>
                                        <th>Yanıt Notu</th>
                                        <th>Departman</th>
                                        <?php if (in_array('Administrator', $permissions) || in_array('edit_izin_days_for_anyone_hr', $permissions)): ?>
                                        <th>İşlemler</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($user_requests as $request): ?>
                                        <tr>
                                            <td>
                                                <span class="fw-bold text-dark"><?= htmlspecialchars($request['izin_tipi']) ?></span>
                                            </td>
                                            <td>
                                                <span class="text-dark"><?= date('d.m.Y', strtotime($request['baslangic'])) ?></span>
                                            </td>
                                            <td>
                                                <span class="text-dark"><?= date('d.m.Y', strtotime($request['bitis'])) ?></span>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary"><?= $request['toplam_gun'] ?> gün</span>
                                            </td>
                                            <td>
                                                <?php
                                                $status_class = '';
                                                $status_icon = '';
                                                switch ($request['durum']) {
                                                    case 'Onaylandı':
                                                        $status_class = 'bg-success';
                                                        $status_icon = 'fa-check-circle';
                                                        break;
                                                    case 'Reddedildi':
                                                        $status_class = 'bg-danger';
                                                        $status_icon = 'fa-times-circle';
                                                        break;
                                                    case 'Beklemede':
                                                        $status_class = 'bg-warning';
                                                        $status_icon = 'fa-clock';
                                                        break;
                                                    default:
                                                        $status_class = 'bg-secondary';
                                                        $status_icon = 'fa-question-circle';
                                                }
                                                ?>
                                                <span class="badge <?= $status_class ?> text-light">
                                                    <i class="fa-solid <?= $status_icon ?> me-1"></i>
                                                    <?= htmlspecialchars($request['durum']) ?>
                                                </span>
                                                <?php 
                                                // Check if this request was submitted with insufficient days
                                                $freeentry = json_decode($request['freeentry'] ?? '{}', true);
                                                if (isset($freeentry['insufficient_days_warning']) && $freeentry['insufficient_days_warning']): 
                                                ?>
                                                <div class="mt-1">
                                                    <small class="text-warning">
                                                        <i class="fa-solid fa-exclamation-triangle me-1"></i>
                                                        Yetersiz günle talep edildi
                                                    </small>
                                                </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="text-muted"><?= htmlspecialchars($request['onaylayan'] ?? '-') ?></span>
                                            </td>
                                            <td>
                                                <span class="text-muted"><?= htmlspecialchars($request['yanit_notu'] ?? '-') ?></span>
                                            </td>
                                            <td>
                                                <span class="text-muted"><?= htmlspecialchars($request['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                                            </td>
                                            <?php if (in_array('Administrator', $permissions) || in_array('edit_izin_days_for_anyone_hr', $permissions)): ?>
                                            <td>
                                                <div class="d-flex gap-2">
                                                    <a href="izin_detail.php?action=edit_leave&id=<?= $request['izinhareketid'] ?>" 
                                                       class="btn btn-sm btn-outline-primary" 
                                                       title="İzin tarihlerini düzenle">
                                                        <i class="edit-leave-btn" 
                                                           data-leave-id="<?= $request['izinhareketid'] ?>"
                                                           data-current-days="<?= $request['toplam_gun'] ?>"
                                                           data-leave-type="<?= htmlspecialchars($request['izin_tipi']) ?>">
                                                            <i class="fa-solid fa-edit"></i>
                                                        </a>
                                                </div>
                                            </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div id="user_requests_container" class="text-center py-4">
                            <div class="text-muted">
                                <i class="fa-solid fa-user-check fa-3x mb-3 text-medium"></i>
                                <h4 class="text-dark">Personel seçiniz</h4>
                                <p class="text-medium">İzin taleplerini görüntülemek için yukarıdan bir personel seçin.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

    <!-- Consolidated CSS and JS -->
    <script>
        window.csrfToken = '<?= htmlspecialchars($csrf_token) ?>';
        <?php if ($current_personel_id): ?>window.currentPersonelId = '<?= $current_personel_id ?>';<?php endif; ?>
        window.userPermissions = {
            isAdmin: <?= (int)$is_admin ?> === 1,
            canMakeRequestsForAnyUser: <?= json_encode($perm_any) ?>,
            canMakeRequestsForOwnUser: <?= json_encode($perm_own) ?>,
            canResetLeaveDays: <?= json_encode(can_reset_leave_days($permissions)) ?>,
            canEditLeaveDays: <?= json_encode(can_edit_leave_days($permissions)) ?>,
            canAddLeaveDays: <?= json_encode(can_add_leave_days($permissions)) ?>,
            hasComprehensiveAccess: <?= json_encode(has_comprehensive_leave_access($permissions)) ?>,
            canSelectAnyUser: <?= json_encode($can_select_any_user ?? ($is_admin || $perm_any)) ?>,
            canSelectDeptUsers: false
        };
        <?php if ($message): ?>window.pageMessage = <?= json_encode($message) ?>;<?php endif; ?>
        <?php if ($error): ?>window.pageError = <?= json_encode($error) ?>;<?php endif; ?>
        
        // Personnel selection change handler
        document.getElementById('personel_select').addEventListener('change', function() {
            const selectedPersonelId = this.value;
            const leaveBalanceDiv = document.getElementById('leave_balance');
            const availableDaysSpan = document.getElementById('available_days');
            const balanceWarningDiv = document.getElementById('balance_warning');
            const userRequestsContainer = document.getElementById('user_requests_container');

            if (selectedPersonelId) {
                const selectedOption = this.options[this.selectedIndex];
                const leaveDays = parseInt(selectedOption.dataset.leaveDays) || 0;
                availableDaysSpan.textContent = leaveDays;
                leaveBalanceDiv.style.display = 'block';

                // Show balance warning if negative
                if (leaveDays < 0) {
                    balanceWarningDiv.innerHTML = `<span class="text-danger"><i class="fa-solid fa-exclamation-triangle me-1"></i>Negatif bakiye: ${leaveDays} gün</span>`;
                    balanceWarningDiv.style.display = 'block';
                    availableDaysSpan.className = 'fw-bold text-danger';
                } else if (leaveDays === 0) {
                    balanceWarningDiv.innerHTML = `<span class="text-warning"><i class="fa-solid fa-exclamation-triangle me-1"></i>İzin günü kalmadı</span>`;
                    balanceWarningDiv.style.display = 'block';
                    availableDaysSpan.className = 'fw-bold text-warning';
                } else {
                    balanceWarningDiv.style.display = 'none';
                    availableDaysSpan.className = 'fw-bold text-primary';
                }

                // Load leave requests for selected personnel
                loadLeaveRequests(selectedPersonelId);
            } else {
                leaveBalanceDiv.style.display = 'none';
                balanceWarningDiv.style.display = 'none';
                userRequestsContainer.innerHTML = `
                    <div class="text-center py-4">
                        <div class="text-muted">
                            <i class="fa-solid fa-user-check fa-3x mb-3 text-medium"></i>
                            <h4 class="text-dark">Personel seçiniz</h4>
                            <p class="text-medium">İzin taleplerini görüntülemek için yukarıdan bir personel seçin.</p>
                        </div>
                    </div>
                `;
            }
        });
        
        // Load leave requests for selected personnel
        function loadLeaveRequests(personelId) {
            console.log('Loading leave requests for personnel ID:', personelId);
            fetch(`izin_talep.php?action=get_user_requests&personel_id=${personelId}`)
                .then(response => {
                    console.log('Response status:', response.status);
                    return response.json();
                })
                .then(data => {
                    console.log('AJAX Response:', data);
                    if (data.success && data.requests && data.requests.length > 0) {
                        displayLeaveRequests(data.requests);
                    } else {
                        console.log('No requests found or error:', data);
                        displayNoRequests();
                    }
                })
                .catch(error => {
                    console.error('Error loading leave requests:', error);
                    displayNoRequests();
                });
        }
        
        // Display leave requests in table format
        function displayLeaveRequests(requests) {
            const container = document.getElementById('user_requests_container');
            let tableHTML = `
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="bg-medium text-light">
                            <tr>
                                <th>İzin Tipi</th>
                                <th>Başlangıç</th>
                                <th>Bitiş</th>
                                <th>Toplam Gün</th>
                                <th>Durum</th>
                                <th>Onaylayan/Reddeden</th>
                                <th>Yanıt Notu</th>
                                <th>Departman</th>
                                ${window.userPermissions.canEditLeaveDays ? '<th>İşlemler</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>
            `;

            requests.forEach(request => {
                const statusClass = getStatusClass(request.durum);
                const statusIcon = getStatusIcon(request.durum);

                // Check for insufficient days warning from freeentry
                let insufficientWarning = '';
                try {
                    const freeentry = JSON.parse(request.freeentry || '{}');
                    if (freeentry.insufficient_days_warning) {
                        insufficientWarning = `
                            <div class="mt-1">
                                <small class="text-warning">
                                    <i class="fa-solid fa-exclamation-triangle me-1"></i>
                                    Yetersiz günle talep edildi
                                </small>
                            </div>
                        `;
                    }
                } catch (e) {
                    // Ignore JSON parse errors
                }

                tableHTML += `
                    <tr>
                        <td><span class="fw-bold text-dark">${request.izin_tipi}</span></td>
                        <td><span class="text-dark">${formatDate(request.baslangic)}</span></td>
                        <td><span class="text-dark">${formatDate(request.bitis)}</span></td>
                        <td><span class="badge bg-primary">${request.toplam_gun} gün</span></td>
                        <td>
                            <span class="badge ${statusClass} text-light">
                                <i class="fa-solid ${statusIcon} me-1"></i>
                                ${request.durum}
                            </span>
                            ${insufficientWarning}
                        </td>
                        <td><span class="text-muted">${request.onaylayan || '-'}</span></td>
                        <td><span class="text-muted">${request.yanit_notu || '-'}</span></td>
                        <td><span class="text-muted">${request.departman_adi || 'Belirtilmemiş'}</span></td>
                        <td>
                            <div class="d-flex gap-2">
                                ${window.userPermissions.canEditLeaveDays ? `
                                <a href="izin_detail.php?action=edit_leave&id=${request.izinhareketid}"
                                   class="btn btn-sm btn-outline-primary"
                                   title="İzin tarihlerini düzenle">
                                    <i class="fa-solid fa-edit"></i>
                                </a>
                                ` : ''}
                                ${request.durum === 'Beklemede' ? `
                                <button onclick="cancelLeaveRequest(${request.izinhareketid})"
                                        class="btn btn-sm btn-outline-danger"
                                        title="İzin talebini iptal et">
                                    <i class="fa-solid fa-times"></i>
                                </button>
                                ` : ''}
                            </div>
                        </td>
                    </tr>
                `;
            });

            tableHTML += `
                        </tbody>
                    </table>
                </div>
            `;

            container.innerHTML = tableHTML;
        }
        
        // Display no requests message
        function displayNoRequests() {
            const container = document.getElementById('user_requests_container');
            container.innerHTML = `
                <div class="text-center py-4">
                    <div class="text-muted">
                        <i class="fa-solid fa-calendar-check fa-3x mb-3 text-medium"></i>
                        <h4 class="text-dark">İzin talebi bulunamadı</h4>
                        <p class="text-medium">Seçilen personel için henüz izin talebi bulunmuyor.</p>
                    </div>
                </div>
            `;
        }

        // Helper functions
        function getStatusClass(status) {
            switch (status) {
                case 'Onaylandı': return 'bg-success';
                case 'Reddedildi': return 'bg-danger';
                case 'Beklemede': return 'bg-warning';
                case 'İptal Edildi': return 'bg-secondary';
                default: return 'bg-secondary';
            }
        }

        function getStatusIcon(status) {
            switch (status) {
                case 'Onaylandı': return 'fa-check-circle';
                case 'Reddedildi': return 'fa-times-circle';
                case 'Beklemede': return 'fa-clock';
                case 'İptal Edildi': return 'fa-ban';
                default: return 'fa-question-circle';
            }
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('tr-TR');
        }

        // Character count function for textarea
        function updateCharCount() {
            const textarea = document.getElementById('aciklama');
            const charCount = document.getElementById('char_count');
            const charWarning = document.getElementById('char_warning');
            const maxLength = 1000;

            if (textarea && charCount) {
                const currentLength = textarea.value.length;
                charCount.textContent = currentLength;

                if (currentLength >= maxLength * 0.9) {
                    charCount.className = currentLength >= maxLength ? 'text-danger fw-bold' : 'text-warning fw-bold';
                    if (currentLength >= maxLength) {
                        charWarning.style.display = 'inline';
                    } else {
                        charWarning.style.display = 'none';
                    }
                } else {
                    charCount.className = 'text-muted';
                    charWarning.style.display = 'none';
                }
            }
        }
        
        function getStatusIcon(status) {
            switch (status) {
                case 'Onaylandı': return 'fa-check-circle';
                case 'Reddedildi': return 'fa-times-circle';
                case 'Beklemede': return 'fa-clock';
                case 'İptal Edildi': return 'fa-ban';
                default: return 'fa-question-circle';
            }
        }
        
        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('tr-TR');
        }
        
        // Initialize if personnel is pre-selected
        if (window.currentPersonelId) {
            document.getElementById('personel_select').value = window.currentPersonelId;
            document.getElementById('personel_select').dispatchEvent(new Event('change'));
        }
        
        // Date validation and form handling
        const baslangicInput = document.getElementById('baslangic');
        const bitisInput = document.getElementById('bitis');
        const submitBtn = document.getElementById('submit_btn');
        const validationDiv = document.getElementById('leave_validation');
        
        // Enable submit button when form is valid
        function validateForm() {
            const personelSelected = document.getElementById('personel_select').value;
            const izinTipiSelected = document.getElementById('izin_tipi').value;
            const baslangic = baslangicInput.value;
            const bitis = bitisInput.value;
            
            const isValid = personelSelected && izinTipiSelected && baslangic && bitis;
            submitBtn.disabled = !isValid;
            
            // Show validation info if dates are selected
            if (baslangic && bitis) {
                const startDate = new Date(baslangic);
                const endDate = new Date(bitis);
                const daysDiff = Math.ceil((endDate - startDate) / (1000 * 60 * 60 * 24)) + 1;
                
                if (daysDiff > 0) {
                    // Check if dates are in the past for non-authorized users
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    
                    if (startDate < today && !window.userPermissions.isAdmin && !window.userPermissions.canMakeRequestsForAnyUser) {
                        document.getElementById('validation_message').innerHTML = '<span class="text-danger">Geçmiş tarihler seçilemez!</span>';
                        submitBtn.disabled = true;
                        validationDiv.style.display = 'block';
                    } else {
                        // Use new calculation system
                        calculateLeaveDays(baslangic, bitis, izinTipiSelected);
                    }
                } else {
                    document.getElementById('validation_message').innerHTML = '<span class="text-danger">Bitiş tarihi başlangıç tarihinden sonra olmalıdır!</span>';
                    submitBtn.disabled = true;
                    validationDiv.style.display = 'block';
                }
            } else {
                validationDiv.style.display = 'none';
            }
        }
        
        // Calculate leave days using the new system
        function calculateLeaveDays(startDate, endDate, leaveType) {
            fetch(`izin_talep.php?action=calculate_leave&start_date=${startDate}&end_date=${endDate}&leave_type=${encodeURIComponent(leaveType)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayCalculationResults(data.calculation, data.breakdown, leaveType);
                    } else {
                        document.getElementById('validation_message').innerHTML = '<span class="text-danger">Hesaplama hatası: ' + data.error + '</span>';
                        submitBtn.disabled = true;
                    }
                })
                .catch(error => {
                    console.error('Calculation error:', error);
                    document.getElementById('validation_message').innerHTML = '<span class="text-danger">Hesaplama hatası oluştu.</span>';
                    submitBtn.disabled = true;
                });
        }
        
        // Display calculation results
        function displayCalculationResults(calculation, breakdown, leaveType) {
            const personelSelect = document.getElementById('personel_select');
            const selectedOption = personelSelect.options[personelSelect.selectedIndex];
            const availableDays = parseInt(selectedOption.dataset.leaveDays) || 0;
            
            // Update basic info
            document.getElementById('requested_days').textContent = calculation.final_days;
            document.getElementById('current_available_days').textContent = availableDays;
            validationDiv.style.display = 'block';
            
            // Build detailed message
            let messageParts = [];
            let messageClass = 'text-success';
            let isWarning = false;
            
            // Basic calculation info
            messageParts.push(`Hesaplanan izin günü: ${calculation.final_days} gün`);
            
            // Holiday exclusions
            if (calculation.holiday_days > 0) {
                messageParts.push(`Resmi tatiller hariç: ${calculation.holiday_days} gün`);
                if (calculation.holidays.length > 0) {
                    const holidayNames = calculation.holidays.map(h => h.holiday_name).join(', ');
                    messageParts.push(`Tatiller: ${holidayNames}`);
                }
            }
            
            // Saturday deductions
            if (calculation.saturday_deductions > 0) {
                messageParts.push(`Cumartesi kesintileri: -${calculation.saturday_deductions} gün`);
            }
            
            // Balance check for paid leaves
            const paidTypes = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
            if (paidTypes.includes(leaveType)) {
                // This is a simplified check - the server will do the full validation
                const balanceAfter = availableDays - calculation.final_days;
                
                if (balanceAfter < -10) {
                    messageParts.push(`Uyarı: Bakiye -10 günün altına düşecek! (${balanceAfter} gün)`);
                    messageClass = 'text-danger';
                    submitBtn.disabled = true;
                } else if (balanceAfter < 0) {
                    messageParts.push(`Uyarı: Negatif bakiye oluşacak! (${balanceAfter} gün)`);
                    messageClass = 'text-warning';
                    isWarning = true;
                    submitBtn.disabled = false;
                } else {
                    messageParts.push(`Kalan bakiye: ${balanceAfter} gün`);
                    submitBtn.disabled = false;
                }
            } else {
                // For unpaid leaves, just show the calculation
                messageParts.push('Ücretsiz izin türü');
                submitBtn.disabled = false;
            }
            
            // Display the message
            const messageHtml = messageParts.map(part => `<span>${part}</span>`).join(' | ');
            document.getElementById('validation_message').innerHTML = `<span class="${messageClass}">${messageHtml}</span>`;
            
            // Add warning icon if needed
            if (isWarning) {
                document.getElementById('validation_message').innerHTML = 
                    `<i class="fa-solid fa-exclamation-triangle me-1"></i>${document.getElementById('validation_message').innerHTML}`;
            }
        }
        
        // Add event listeners for form validation
        baslangicInput.addEventListener('change', validateForm);
        bitisInput.addEventListener('change', validateForm);
        document.getElementById('personel_select').addEventListener('change', validateForm);
        document.getElementById('izin_tipi').addEventListener('change', validateForm);
        
        // Cancel leave request function
        function cancelLeaveRequest(requestId) {
            if (confirm('Bu izin talebini iptal etmek istediğinizden emin misiniz?')) {
                fetch(`?action=cancel_leave_request&request_id=${requestId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Show success message
                            const alertDiv = document.createElement('div');
                            alertDiv.className = 'alert alert-success alert-dismissible fade show';
                            alertDiv.innerHTML = `
                                <i class="fa-solid fa-check-circle me-2"></i>
                                ${data.message}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            `;
                            
                            // Insert at the top of the page
                            const container = document.querySelector('.container-fluid');
                            container.insertBefore(alertDiv, container.firstChild);
                            
                            // Reload the leave requests to update the display
                            const selectedPersonelId = document.getElementById('personel_select').value;
                            if (selectedPersonelId) {
                                loadLeaveRequests(selectedPersonelId);
                            }
                        } else {
                            alert('Hata: ' + data.error);
                        }
                    })
                    .catch(error => {
                        console.error('Error canceling leave request:', error);
                        alert('İptal işlemi sırasında bir hata oluştu.');
                    });
            }
        }

        // Initial validation
        validateForm();

        // Initialize character count
        updateCharCount();
    </script>

<?php
$body_content = ob_get_clean();

debug_log("=== SCRIPT COMPLETION ===", [
    'body_content_length' => strlen($body_content),
    'personnel_list_count' => count($personnel_list),
    'user_requests_count' => count($user_requests),
    'final_memory_usage' => memory_get_usage(true),
    'execution_time_ms' => isset($debug_start_time) ? (int)((microtime(true) - $debug_start_time) * 1000) : 0
]);

render_full_page('İzin Talebi - ERP HR', $body_content, true, 'dashboard.php', true, $right_content ?? null, 'container');
?>