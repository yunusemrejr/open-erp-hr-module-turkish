<?php
/**
 * YUNUS ERP HR System - Leave Detail Management
 * Uses global authentication system with reliable session checking
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Start session
session_start();

// ===== EXTENSIVE DEBUGGING SYSTEM =====
// Custom debug logging function for izin_detail operations
function debug_log_izin_detail($message, $data = null, $level = 'INFO') {
    $log_file = __DIR__ . '/izindetail.log';
    $timestamp = date('Y-m-d H:i:s');
    $request_id = uniqid('req_', true);
    $session_id = session_id();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $remote_ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    
    $log_entry = "[{$timestamp}] [{$level}] [{$request_id}] [SID:{$session_id}] [IP:{$remote_ip}] [UA:{$user_agent}] {$message}";
    
    if ($data !== null) {
        if (is_array($data) || is_object($data)) {
            $log_entry .= "\n" . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            $log_entry .= "\nData: " . var_export($data, true);
        }
    }
    
    $log_entry .= "\n" . str_repeat('-', 80) . "\n";
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
}

// Log script start
debug_log_izin_detail("=== IZIN_DETAIL.PHP SCRIPT STARTED ===", [
    'script_path' => __FILE__,
    'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'Unknown',
    'request_uri' => $_SERVER['REQUEST_URI'] ?? 'Unknown',
    'query_string' => $_GET ?? [],
    'post_data' => $_POST ?? [],
    'server_vars' => [
        'HTTP_HOST' => $_SERVER['HTTP_HOST'] ?? 'Unknown',
        'HTTPS' => $_SERVER['HTTPS'] ?? 'Off',
        'REQUEST_TIME' => $_SERVER['REQUEST_TIME'] ?? 'Unknown'
    ]
]);

// ===== SESSION DEBUGGING =====
debug_log_izin_detail("Session state before authentication check", [
    'session_id' => session_id(),
    'session_data' => $_SESSION,
    'session_status' => session_status(),
    'session_save_path' => session_save_path()
]);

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
    
    debug_log_izin_detail("Authentication successful", [
        'employee_id' => $employee_id,
        'permissions_count' => count($permissions),
        'permissions' => $permissions,
        'user_data' => $user
    ]);
    
    // Ensure user data is properly structured
    if (!isset($user['kullaniciadi'])) {
        $user['kullaniciadi'] = 'Kullanıcı';
        debug_log_izin_detail("User kullaniciadi not set, using default", ['default_value' => 'Kullanıcı']);
    }
    
    // Log successful authentication check
    error_log("Leave detail access: Employee ID $employee_id authenticated successfully");
} else {
    debug_log_izin_detail("Authentication failed - redirecting to auth", [
        'session_vars_present' => [
            'employee_id' => isset($_SESSION['employee_id']),
            'permissions' => isset($_SESSION['permissions']),
            'loggedIn' => isset($_SESSION['loggedIn']),
            'authenticated' => isset($_SESSION['authenticated'])
        ],
        'session_values' => [
            'loggedIn' => $_SESSION['loggedIn'] ?? 'NOT_SET',
            'authenticated' => $_SESSION['authenticated'] ?? 'NOT_SET'
        ]
    ]);
    
    // Not authenticated - redirect to global auth
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    debug_log_izin_detail("Redirecting to authentication", [
        'current_url' => $currentUrl,
        'redirect_reason' => 'Authentication required'
    ]);
    
    // Check if Config class is available
    if (class_exists('Config')) {
        try {
            $config = Config::getInstance();
            $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
        } catch (Exception $e) {
            debug_log_izin_detail("Config class error", [
                'error' => $e->getMessage(),
                'fallback_redirect' => 'login.php'
            ]);
            $redirectUrl = 'login.php';
        }
    } else {
        debug_log_izin_detail("Config class not available", [
            'fallback_redirect' => 'login.php'
        ]);
        $redirectUrl = 'login.php';
    }
    
    header('Location: ' . $redirectUrl);
    exit;
}

debug_log_izin_detail("Including required files", [
    'db_file' => __DIR__ . '/../includes/db.php',
    'logging_wrapper_file' => __DIR__ . '/../includes/LoggingWrapper.php'
]);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';

// Ensure database connection is available
if (!isset($pdo) || !$pdo) {
    debug_log_izin_detail("Database connection error", [
        'error' => 'PDO connection not available',
        'pdo_exists' => isset($pdo),
        'pdo_type' => gettype($pdo ?? 'NOT_SET')
    ]);
    
    http_response_code(500);
    echo "Veritabanı bağlantı hatası. Lütfen daha sonra tekrar deneyin.";
    exit;
}

debug_log_izin_detail("Database connection verified", [
    'pdo_exists' => isset($pdo),
    'pdo_type' => gettype($pdo),
    'connection_status' => 'OK'
]);

// ===== PERMISSION FUNCTIONS DEBUGGING =====
// Permission check functions - Session-based (no database queries)
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_' . $module . '_hr';
    $has_permission = in_array($permission, $permissions) || in_array('Administrator', $permissions);
    
    debug_log_izin_detail("Permission check", [
        'function' => 'has_erp_permission',
        'module' => $module,
        'action' => $action,
        'permission_string' => $permission,
        'has_permission' => $has_permission,
        'user_permissions' => $permissions
    ]);
    
    return $has_permission;
}

function is_system_admin() {
    global $permissions;
    $is_admin = in_array('Administrator', $permissions) || in_array('system_administrator', $permissions);
    
    debug_log_izin_detail("System admin check", [
        'function' => 'is_system_admin',
        'is_admin' => $is_admin,
        'user_permissions' => $permissions
    ]);
    
    return $is_admin;
}

// Comprehensive leave management permission checks
function can_reset_leave_days() {
    global $permissions;
    return in_array('reset_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_edit_leave_days() {
    global $permissions;
    return in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_add_leave_days() {
    global $permissions;
    return in_array('add_new_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function has_comprehensive_leave_access() {
    return can_reset_leave_days() && can_edit_leave_days() && can_add_leave_days();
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

        debug_log_izin_detail("Leave request creation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log_izin_detail("Error logging leave request creation", ['error' => $e->getMessage()]);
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

        debug_log_izin_detail("Leave request approval/rejection logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log_izin_detail("Error logging leave request approval/rejection", ['error' => $e->getMessage()]);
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

        debug_log_izin_detail("Leave request cancellation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log_izin_detail("Error logging leave request cancellation", ['error' => $e->getMessage()]);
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

        debug_log_izin_detail("Leave days operation logged", $log_data);
        return true;
    } catch (Exception $e) {
        debug_log_izin_detail("Error logging leave days operation", ['error' => $e->getMessage()]);
        return false;
    }
}

/**
 * Input validation and normalization functions
 */
class InputValidator {
    private static $security;

    public static function init() {
        if (!isset(self::$security)) {
            self::$security = Security::getInstance();
        }
    }

    /**
     * Validate and normalize leave days (izin_gunleri)
     */
    public static function validateLeaveDays($input, $fieldName = 'izin_gunleri') {
        $errors = [];

        // Sanitize input
        $input = self::$security->sanitizeInput($input, 'int');

        // Check if numeric
        if (!is_numeric($input)) {
            $errors[] = "{$fieldName} sayısal bir değer olmalıdır.";
        }

        // Convert to integer
        $days = (int)$input;

        // Validate range (reasonable leave days: 0-365)
        if ($days < 0) {
            $errors[] = "{$fieldName} 0'dan küçük olamaz.";
        }

        if ($days > 365) {
            $errors[] = "{$fieldName} 365 günden fazla olamaz.";
        }

        return [
            'value' => $days,
            'errors' => $errors,
            'is_valid' => empty($errors)
        ];
    }

    /**
     * Validate and normalize description/aciklama text
     */
    public static function validateDescription($input, $fieldName = 'aciklama', $maxLength = 500) {
        $errors = [];

        // Sanitize input - allow HTML but prevent XSS
        $input = self::$security->sanitizeInput($input, 'html');

        // Trim whitespace
        $input = trim($input);

        // Check maximum length
        if (mb_strlen($input, 'UTF-8') > $maxLength) {
            $errors[] = "{$fieldName} {$maxLength} karakterden uzun olamaz. Mevcut: " . mb_strlen($input, 'UTF-8') . " karakter.";
        }

        // Check for potentially harmful patterns
        if (preg_match('/<script[^>]*>.*?<\/script>/is', $input)) {
            $errors[] = "{$fieldName} zararlı içerik içeremez.";
        }

        // Check for excessive special characters
        $specialChars = preg_match_all('/[^\w\sğüşöçıİĞÜŞÖÇ\s]/u', $input);
        if ($specialChars > strlen($input) * 0.3) { // More than 30% special characters
            $errors[] = "{$fieldName} aşırı özel karakter içeremez.";
        }

        return [
            'value' => $input,
            'errors' => $errors,
            'is_valid' => empty($errors)
        ];
    }

    /**
     * Validate and normalize date inputs
     */
    public static function validateDate($input, $fieldName = 'tarih', $allow_future_dates = false) {
        $errors = [];

        // Sanitize input
        $input = self::$security->sanitizeInput($input, 'string');
        $input = trim($input);

        // Check if empty when required
        if (empty($input)) {
            $errors[] = "{$fieldName} gereklidir.";
            return [
                'value' => null,
                'errors' => $errors,
                'is_valid' => false
            ];
        }

        // Validate date format and logic
        $date = DateTime::createFromFormat('Y-m-d', $input);
        if (!$date) {
            $errors[] = "{$fieldName} geçerli bir tarih formatında olmalıdır (YYYY-AA-GG).";
        } else {
            // Create inputDate for all validation checks
            $inputDate = clone $date;
            $inputDate->setTime(0, 0, 0);
            
            // Check if date is not in the future (allow today) - unless explicitly allowed
            if (!$allow_future_dates) {
                $today = new DateTime();
                $today->setTime(0, 0, 0); // Reset time to start of day

                if ($inputDate > $today) {
                    $errors[] = "{$fieldName} gelecekteki bir tarih olamaz.";
                }
            }

            // Check if date is not too far in the past (reasonable limit: 2 years ago)
            // Only check this for past dates, not future dates
            $today = new DateTime();
            $today->setTime(0, 0, 0);
            
            if ($inputDate < $today) {
                $twoYearsAgo = new DateTime();
                $twoYearsAgo->modify('-2 years');
                $twoYearsAgo->setTime(0, 0, 0);

                if ($inputDate < $twoYearsAgo) {
                    $errors[] = "{$fieldName} çok eski bir tarih olamaz (maksimum 2 yıl geriye gidebilirsiniz).";
                }
            }
        }

        return [
            'value' => $input,
            'date_object' => $date ?? null,
            'errors' => $errors,
            'is_valid' => empty($errors)
        ];
    }

    /**
     * Validate personnel ID selection
     */
    public static function validatePersonnelId($input, $fieldName = 'personel_id') {
        global $pdo;
        $errors = [];

        // Sanitize input
        $input = self::$security->sanitizeInput($input, 'int');

        // Check if numeric
        if (!is_numeric($input)) {
            $errors[] = "{$fieldName} geçerli bir personel kimliği olmalıdır.";
        }

        $personnelId = (int)$input;

        // Check if personnel exists in database
        if ($personnelId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM personel WHERE personelid = ?');
                $stmt->execute([$personnelId]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$result || $result['count'] == 0) {
                    $errors[] = "Seçilen personel sistemde bulunamadı.";
                }
            } catch (Exception $e) {
                $errors[] = "Personel doğrulaması sırasında hata oluştu.";
                debug_log_izin_detail("Personnel validation error", [
                    'personnel_id' => $personnelId,
                    'error' => $e->getMessage()
                ]);
            }
        } else {
            $errors[] = "{$fieldName} geçerli bir değer olmalıdır.";
        }

        return [
            'value' => $personnelId,
            'errors' => $errors,
            'is_valid' => empty($errors)
        ];
    }

    /**
     * Validate leave date range (baslangic and bitis)
     */
    public static function validateLeaveDateRange($baslangic, $bitis, $allow_future_dates = false) {
        $errors = [];

        // Validate individual dates
        $startValidation = self::validateDate($baslangic, 'Başlangıç tarihi', $allow_future_dates);
        $endValidation = self::validateDate($bitis, 'Bitiş tarihi', $allow_future_dates);

        $errors = array_merge($errors, $startValidation['errors']);
        $errors = array_merge($errors, $endValidation['errors']);

        // If both dates are valid, check the range
        if ($startValidation['is_valid'] && $endValidation['is_valid']) {
            $startDate = $startValidation['date_object'];
            $endDate = $endValidation['date_object'];

            // Check if end date is after start date
            if ($endDate < $startDate) {
                $errors[] = "Bitiş tarihi başlangıç tarihinden önce olamaz.";
            }

            // Check maximum leave duration (reasonable limit: 90 days)
            $interval = $startDate->diff($endDate);
            $totalDays = $interval->days + 1; // Include both start and end dates

            if ($totalDays > 90) {
                $errors[] = "İzin süresi maksimum 90 gün olabilir. İstenen: {$totalDays} gün.";
            }

            // Check minimum leave duration (at least 1 day)
            if ($totalDays < 1) {
                $errors[] = "İzin süresi en az 1 gün olmalıdır.";
            }
        }

        return [
            'start_date' => $startValidation['value'],
            'end_date' => $endValidation['value'],
            'total_days' => isset($totalDays) ? $totalDays : null,
            'errors' => $errors,
            'is_valid' => empty($errors)
        ];
    }

    /**
     * Validate form submission with rate limiting
     */
    public static function validateFormSubmission($action = 'default') {
        $security = self::$security;

        // Check rate limiting (max 5 submissions per minute)
        if (!$security->checkRateLimit('izin_form_' . $action, 5, 60)) {
            return [
                'is_valid' => false,
                'errors' => ['Çok fazla istek gönderildi. Lütfen bir dakika bekleyin.']
            ];
        }

        // Check action interval (minimum 1 second between submissions)
        if (!$security->enforceActionInterval('izin_form_submit_' . $action, 1)) {
            return [
                'is_valid' => false,
                'errors' => ['İstek çok hızlı gönderildi. Lütfen tekrar deneyin.']
            ];
        }

        return ['is_valid' => true, 'errors' => []];
    }
}

// Initialize the validator
InputValidator::init();

/**
 * Helper function to update leave record
 */
function updateLeaveRecord($leave_id, $baslangic, $bitis, $toplam_gun, $aciklama, $old_record) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare('UPDATE izin SET baslangic = ?, bitis = ?, toplam_gun = ?, aciklama = ? WHERE izinhareketid = ?');
        $update_result = $stmt->execute([$baslangic, $bitis, $toplam_gun, $aciklama, $leave_id]);
        
        if ($update_result) {
            // Log the operation
            log_db_operation('UPDATE', 'izin', $leave_id, $old_record, [
                'baslangic' => $baslangic,
                'bitis' => $bitis,
                'toplam_gun' => $toplam_gun,
                'aciklama' => $aciklama
            ]);
            return true;
        }
        return false;
    } catch (Exception $e) {
        debug_log_izin_detail("Error updating leave record", [
            'error' => $e->getMessage(),
            'leave_id' => $leave_id
        ]);
        return false;
    }
}

// Safety check for required functions
if (!function_exists('log_form_submission')) {
    function log_form_submission($form_name, $data = [], $result = null) {
        // Fallback logging if function doesn't exist
        error_log("Form submission: {$form_name} - " . json_encode($data));
    }
}

if (!function_exists('log_security_event')) {
    function log_security_event($event_type, $details = []) {
        // Fallback logging if function doesn't exist
        error_log("Security event: {$event_type} - " . json_encode($details));
    }
}

if (!function_exists('log_db_operation')) {
    function log_db_operation($operation, $table, $record_id = null, $old_values = null, $new_values = null) {
        // Fallback logging if function doesn't exist
        error_log("DB operation: {$operation} on {$table} - " . json_encode(['record_id' => $record_id, 'old' => $old_values, 'new' => $new_values]));
    }
}

// ===== REQUEST PARAMETERS DEBUGGING =====
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$action = $_GET['action'] ?? null;

debug_log_izin_detail("Request parameters parsed", [
    'raw_get' => $_GET,
    'parsed_id' => $id,
    'parsed_action' => $action,
    'id_type' => gettype($id),
    'action_type' => gettype($action)
]);

// ===== PERMISSION CHECKS DEBUGGING =====
debug_log_izin_detail("Starting permission checks for action", [
    'action' => $action,
    'user_permissions' => $permissions,
    'is_admin' => is_system_admin()
]);

// Check permissions based on action - using actual permission names from session
if ($action === 'create') {
    debug_log_izin_detail("Checking create permission", [
        'required_permission' => 'add_new_izin_days_for_anyone_hr',
        'user_has_permission' => can_add_leave_days(),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!can_add_leave_days()) {
        debug_log_izin_detail("Permission denied for create action", [
            'action' => $action,
            'user_permissions' => $permissions,
            'required_permission' => 'add_new_izin_days_for_anyone_hr'
        ]);
        
        http_response_code(403);
        echo "Erişim reddedildi: İzin oluşturma izni yok. Gerekli izin: add_new_izin_days_for_anyone_hr";
        exit;
    }
} elseif ($action === 'edit') {
    debug_log_izin_detail("Checking edit permission", [
        'required_permission' => 'edit_izin_days_for_anyone_hr',
        'user_has_permission' => can_edit_leave_days(),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!can_edit_leave_days()) {
        debug_log_izin_detail("Permission denied for edit action", [
            'action' => $action,
            'user_permissions' => $permissions,
            'required_permission' => 'edit_izin_days_for_anyone_hr'
        ]);
        
        http_response_code(403);
        echo "Erişim reddedildi: İzin düzenleme izni yok. Gerekli izin: edit_izin_days_for_anyone_hr";
        exit;
    }
} elseif ($action === 'remove_izin') {
    debug_log_izin_detail("Checking remove_izin permission", [
        'required_permission' => 'reset_izin_days_for_anyone_hr',
        'user_has_permission' => can_reset_leave_days(),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!can_reset_leave_days()) {
        debug_log_izin_detail("Permission denied for remove_izin action", [
            'action' => $action,
            'user_permissions' => $permissions,
            'required_permission' => 'reset_izin_days_for_anyone_hr'
        ]);
        
        http_response_code(403);
        echo "Erişim reddedildi: İzin silme izni yok. Gerekli izin: reset_izin_days_for_anyone_hr";
        exit;
    }
} elseif ($action === 'edit_leave') {
    debug_log_izin_detail("Checking edit_leave permission", [
        'required_permission' => 'edit_izin_days_for_anyone_hr',
        'user_has_permission' => can_edit_leave_days(),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!can_edit_leave_days()) {
        debug_log_izin_detail("Permission denied for edit_leave action", [
            'is_system_admin' => is_system_admin(),
            'can_edit_leave_days' => can_edit_leave_days(),
            'user_permissions' => $permissions
        ]);
        
        http_response_code(403);
        echo "Erişim reddedildi: İzin tarihlerini düzenleme izni yok. Gerekli izin: edit_izin_days_for_anyone_hr";
        exit;
    }
} elseif ($action === 'cancel_active_izin') {
    debug_log_izin_detail("Checking cancel_active_izin permission", [
        'required_permission' => 'edit_izin_days_for_anyone_hr',
        'user_has_permission' => can_edit_leave_days(),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!can_edit_leave_days()) {
        debug_log_izin_detail("Permission denied for cancel_active_izin action", [
            'action' => $action,
            'user_permissions' => $permissions,
            'required_permission' => 'edit_izin_days_for_anyone_hr'
        ]);
        
        http_response_code(403);
        echo "Erişim reddedildi: Aktif izin iptal izni yok. Gerekli izin: edit_izin_days_for_anyone_hr";
        exit;
    }
} else {
    debug_log_izin_detail("Checking default view permission", [
        'required_permission' => 'view_personnel_izin_durumu_list_hr',
        'user_has_permission' => in_array('view_personnel_izin_durumu_list_hr', $permissions),
        'is_admin' => in_array('Administrator', $permissions)
    ]);
    
    if (!in_array('view_personnel_izin_durumu_list_hr', $permissions) && !in_array('Administrator', $permissions)) {
        debug_log_izin_detail("Permission denied for default view action", [
            'action' => $action,
            'user_permissions' => $permissions,
            'required_permission' => 'view_personnel_izin_durumu_list_hr'
        ]);

        // Log permission denial for audit trail
        log_unauthorized_access('izin_detail', 'view', 'Required permission: view_personnel_izin_durumu_list_hr', [
            'required_permission' => 'view_personnel_izin_durumu_list_hr',
            'user_permissions' => $permissions,
            'page' => 'izin_detail.php',
            'action' => $action,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "Erişim reddedildi: İzin görüntüleme izni yok. Gerekli izin: view_personnel_izin_durumu_list_hr";
        exit;
    }
}

debug_log_izin_detail("All permission checks passed", [
    'action' => $action,
    'user_permissions' => $permissions
]);

// ===== AGGRESSIVE DEBUGGING AFTER PERMISSIONS =====
debug_log_izin_detail("Starting form processing section", [
    'request_method' => $_SERVER['REQUEST_METHOD'],
    'is_post' => $_SERVER['REQUEST_METHOD'] === 'POST',
    'post_data_exists' => !empty($_POST)
]);

// Test database connection immediately
try {
    debug_log_izin_detail("Testing database connection", [
        'pdo_exists' => isset($pdo),
        'pdo_type' => gettype($pdo ?? 'NOT_SET')
    ]);
    
    if (isset($pdo)) {
        $test_stmt = $pdo->query('SELECT 1');
        $test_result = $test_stmt->fetch();
        debug_log_izin_detail("Database connection test successful", [
            'test_result' => $test_result,
            'connection_status' => 'OK'
        ]);
    } else {
        debug_log_izin_detail("Database connection test failed", [
            'error' => 'PDO variable not set'
        ]);
    }
} catch (Exception $e) {
    debug_log_izin_detail("Database connection test exception", [
        'error' => $e->getMessage(),
        'error_type' => get_class($e)
    ]);
}

// Test function availability
debug_log_izin_detail("Testing function availability", [
    'log_form_submission_exists' => function_exists('log_form_submission'),
    'log_security_event_exists' => function_exists('log_security_event'),
    'log_db_operation_exists' => function_exists('log_db_operation'),
    'render_header_exists' => function_exists('render_header'),
    'render_html_structure_exists' => function_exists('render_html_structure')
]);

// Test variable availability
debug_log_izin_detail("Testing variable availability", [
    'id_exists' => isset($id),
    'id_value' => $id,
    'action_exists' => isset($action),
    'action_value' => $action,
    'permissions_exists' => isset($permissions),
    'permissions_count' => is_array($permissions) ? count($permissions) : 'NOT_ARRAY'
]);

// ===== FORM PROCESSING WITH VALIDATION =====
$message = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    debug_log_izin_detail("POST request received", [
        'post_data' => $_POST,
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? 'Unknown',
        'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 'Unknown'
    ]);

    // Get the action from POST data or fall back to URL parameter
    $post_action = $_POST['action'] ?? $action;

    debug_log_izin_detail("Form action determined", [
        'post_action' => $post_action,
        'url_action' => $action,
        'final_action' => $post_action
    ]);

    // Validate form submission (rate limiting)
    $submissionValidation = InputValidator::validateFormSubmission($post_action);
    if (!$submissionValidation['is_valid']) {
        $errors = array_merge($errors, $submissionValidation['errors']);
        debug_log_izin_detail("Form submission validation failed", [
            'errors' => $errors
        ]);
    } else {
        debug_log_izin_detail("Form submission validation passed", [
            'action' => $post_action
        ]);
    }
    
    if ($post_action === 'create') {
        // Validate personnel ID
        $personnelValidation = InputValidator::validatePersonnelId($_POST['personel_id'] ?? '', 'Personel');
        if (!$personnelValidation['is_valid']) {
            $errors = array_merge($errors, $personnelValidation['errors']);
        }
        $personel_id = $personnelValidation['value'];

        // Validate leave days
        $leaveDaysValidation = InputValidator::validateLeaveDays($_POST['izin_gunleri'] ?? '', 'İzin günü sayısı');
        if (!$leaveDaysValidation['is_valid']) {
            $errors = array_merge($errors, $leaveDaysValidation['errors']);
        }
        $izin_gunleri = $leaveDaysValidation['value'];

        // Validate description
        $descriptionValidation = InputValidator::validateDescription($_POST['aciklama'] ?? '', 'Açıklama', 500);
        if (!$descriptionValidation['is_valid']) {
            $errors = array_merge($errors, $descriptionValidation['errors']);
        }
        $aciklama = $descriptionValidation['value'];

        debug_log_izin_detail("Create action - validation results", [
            'personnel_validation' => $personnelValidation,
            'leave_days_validation' => $leaveDaysValidation,
            'description_validation' => $descriptionValidation,
            'total_errors' => count($errors)
        ]);

        // Only proceed if no validation errors
        if (empty($errors)) {
            // Get current freeentry data
            $stmt = $pdo->prepare('SELECT freeentry FROM personel WHERE personelid = ?');
            $stmt->execute([$personel_id]);
            $current_data = $stmt->fetch(PDO::FETCH_ASSOC);

            debug_log_izin_detail("Create action - database query executed", [
                'personel_id' => $personel_id,
                'query' => 'SELECT freeentry FROM personel WHERE personelid = ?',
                'current_data' => $current_data,
                'row_count' => $stmt->rowCount()
            ]);

            if ($current_data) {
                $freeentry = json_decode($current_data['freeentry'] ?? '{}', true) ?: [];
                $current_izin = (int)($freeentry['izin_gunleri'] ?? 0);
                $freeentry['izin_gunleri'] = $current_izin + $izin_gunleri;

                debug_log_izin_detail("Create action - freeentry data processed", [
                    'original_freeentry' => $current_data['freeentry'],
                    'decoded_freeentry' => $freeentry,
                    'current_izin' => $current_izin,
                    'new_izin_total' => $freeentry['izin_gunleri'],
                    'calculation' => "{$current_izin} + {$izin_gunleri} = {$freeentry['izin_gunleri']}"
                ]);

                $stmt = $pdo->prepare('UPDATE personel SET freeentry = ? WHERE personelid = ?');
                $update_result = $stmt->execute([json_encode($freeentry), $personel_id]);

                debug_log_izin_detail("Create action - update query executed", [
                    'update_query' => 'UPDATE personel SET freeentry = ? WHERE personelid = ?',
                    'update_data' => [json_encode($freeentry), $personel_id],
                    'update_success' => $update_result,
                    'affected_rows' => $stmt->rowCount()
                ]);

                // Log the form action using FormVersionLogger
                if ($update_result) {
                    $formLogger = FormVersionLogger::getInstance();
                    $oldValues = [
                        'izin_gunleri' => $current_izin
                    ];
                    $newValues = [
                        'izin_gunleri' => $freeentry['izin_gunleri']
                    ];
                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'action_type' => 'add_leave_days',
                        'days_added' => $izin_gunleri,
                        'aciklama' => $aciklama
                    ];
                    
                    $formLogger->logUpdate(
                        'izin_detail.php',
                        'leave_days_management_form',
                        $personel_id,
                        $oldValues,
                        $newValues,
                        $additionalData
                    );
                }

                $message = 'İzin günleri başarıyla eklendi.';
            } else {
                debug_log_izin_detail("Create action - no personnel found", [
                    'personel_id' => $personel_id,
                    'error' => 'Personnel record not found in database'
                ]);
                $errors[] = 'Personel kaydı bulunamadı.';
            }
        }
    } elseif (($post_action === 'edit' || $post_action === 'update_izin') && $id) {
        // Validate leave days
        $leaveDaysValidation = InputValidator::validateLeaveDays($_POST['izin_gunleri'] ?? '', 'İzin günü sayısı');
        if (!$leaveDaysValidation['is_valid']) {
            $errors = array_merge($errors, $leaveDaysValidation['errors']);
        }
        $izin_gunleri = $leaveDaysValidation['value'];

        // Validate description
        $descriptionValidation = InputValidator::validateDescription($_POST['aciklama'] ?? '', 'Açıklama', 500);
        if (!$descriptionValidation['is_valid']) {
            $errors = array_merge($errors, $descriptionValidation['errors']);
        }
        $aciklama = $descriptionValidation['value'];

        debug_log_izin_detail("Edit action - validation results", [
            'leave_days_validation' => $leaveDaysValidation,
            'description_validation' => $descriptionValidation,
            'total_errors' => count($errors)
        ]);

        // Only proceed if no validation errors
        if (empty($errors)) {
            // Mevcut personelin izin günlerini güncelle
            $stmt = $pdo->prepare('SELECT freeentry FROM personel WHERE personelid = ?');
            $stmt->execute([$id]);
            $current_data = $stmt->fetch(PDO::FETCH_ASSOC);

            debug_log_izin_detail("Edit action - database query executed", [
                'personel_id' => $id,
                'query' => 'SELECT freeentry FROM personel WHERE personelid = ?',
                'current_data' => $current_data,
                'row_count' => $stmt->rowCount()
            ]);

            if ($current_data) {
                $freeentry = json_decode($current_data['freeentry'] ?? '{}', true) ?: [];
                $old_izin = (int)($freeentry['izin_gunleri'] ?? 0);
                $freeentry['izin_gunleri'] = $izin_gunleri;

                debug_log_izin_detail("Edit action - freeentry data processed", [
                    'original_freeentry' => $current_data['freeentry'],
                    'decoded_freeentry' => $freeentry,
                    'old_izin' => $old_izin,
                    'new_izin' => $izin_gunleri,
                    'change' => $izin_gunleri - $old_izin
                ]);

                $stmt = $pdo->prepare('UPDATE personel SET freeentry = ? WHERE personelid = ?');
                $update_result = $stmt->execute([json_encode($freeentry), $id]);

                debug_log_izin_detail("Edit action - update query executed", [
                    'update_query' => 'UPDATE personel SET freeentry = ? WHERE personelid = ?',
                    'update_data' => [json_encode($freeentry), $id],
                    'update_success' => $update_result,
                    'affected_rows' => $stmt->rowCount()
                ]);

                // Log the form action using FormVersionLogger
                if ($update_result) {
                    $formLogger = FormVersionLogger::getInstance();
                    $oldValues = [
                        'izin_gunleri' => $old_izin
                    ];
                    $newValues = [
                        'izin_gunleri' => $izin_gunleri
                    ];
                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'action_type' => 'edit_leave_days',
                        'days_change' => $izin_gunleri - $old_izin,
                        'aciklama' => $aciklama
                    ];
                    
                    $formLogger->logUpdate(
                        'izin_detail.php',
                        'leave_days_management_form',
                        $id,
                        $oldValues,
                        $newValues,
                        $additionalData
                    );
                }

                $message = 'İzin günleri güncellendi.';
            } else {
                debug_log_izin_detail("Edit action - no personnel found", [
                    'personel_id' => $id,
                    'error' => 'Personnel record not found in database'
                ]);
                $errors[] = 'Personel kaydı bulunamadı.';
            }
        }
    } elseif ($post_action === 'edit_leave' && $id) {
        debug_log_izin_detail("Processing edit_leave action", [
            'leave_id' => $id,
            'post_data' => $_POST
        ]);

        // Get the leave record first to check its status
        $stmt = $pdo->prepare('SELECT * FROM izin WHERE izinhareketid = ?');
        $stmt->execute([$id]);
        $leave_record = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Check if this is a pending request
        $is_pending = false;
        if ($leave_record) {
            $current_status = $leave_record['freeentry'] ? json_decode($leave_record['freeentry'], true) : [];
            $status = $current_status['durum'] ?? 'Beklemede';
            $is_pending = ($status === 'Beklemede');
            
        }
        
        // Allow future dates for any pending request (regardless of current start date)
        $allow_future_dates = $is_pending;
        
        // Validate date range
        $dateRangeValidation = InputValidator::validateLeaveDateRange(
            $_POST['baslangic'] ?? '',
            $_POST['bitis'] ?? '',
            $allow_future_dates
        );
        if (!$dateRangeValidation['is_valid']) {
            $errors = array_merge($errors, $dateRangeValidation['errors']);
        }

        // Validate description
        $descriptionValidation = InputValidator::validateDescription($_POST['aciklama'] ?? '', 'Açıklama', 500);
        if (!$descriptionValidation['is_valid']) {
            $errors = array_merge($errors, $descriptionValidation['errors']);
        }
        $aciklama = $descriptionValidation['value'];

        debug_log_izin_detail("Edit leave action - validation results", [
            'date_range_validation' => $dateRangeValidation,
            'description_validation' => $descriptionValidation,
            'total_errors' => count($errors)
        ]);

        // Only proceed if no validation errors
        if (empty($errors)) {
            if ($leave_record) {
                $new_baslangic = $dateRangeValidation['start_date'];
                $new_bitis = $dateRangeValidation['end_date'];
                
                // Use LeaveCalculator for proper calculation
                require_once __DIR__ . '/../includes/LeaveCalculator.php';
                $leaveCalculator = new LeaveCalculator($pdo);
                $calculation = $leaveCalculator->calculateLeaveDays($new_baslangic, $new_bitis, true);
                $new_toplam_gun = $calculation['final_days'];

                if ($new_baslangic && $new_bitis) {
                    $old_toplam_gun = $leave_record['toplam_gun'];
                    $days_difference = $new_toplam_gun - $old_toplam_gun;
                
                // Check if this is a paid leave type that affects balance
                $paid_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
                $is_paid = in_array($leave_record['izin_tipi'], $paid_types, true);
                
                if ($is_paid && $days_difference > 0) {
                    // Check if personnel has enough leave days for the increase
                    $stmt = $pdo->prepare("SELECT COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as available_days FROM personel WHERE personelid = ?");
                    $stmt->execute([$leave_record['personelid']]);
                    $leave_data = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['available_days' => 0];
                    $available_days = (int)($leave_data['available_days'] ?? 0);
                    
                    // Calculate used leave days excluding the current one being edited
                    $stmt = $pdo->prepare("
                        SELECT COALESCE(SUM(i.toplam_gun), 0) 
                        FROM izin i 
                        WHERE i.personelid = ? 
                          AND i.izin_tipi IN (?, ?, ?, ?) 
                          AND JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')) = 'Onaylandı' 
                          AND YEAR(i.baslangic) = YEAR(CURDATE())
                          AND i.izinhareketid != ?
                    ");
                    $stmt->execute([$leave_record['personelid'], ...$paid_types, $id]);
                    $existing_days = (int)$stmt->fetchColumn() ?: 0;
                    
                    $actual_available = $available_days - $existing_days;
                    
                    if ($actual_available < $days_difference) {
                        $shortfall = $days_difference - $actual_available;

                        // Policy: Block if shortfall exceeds 10 days, allow with warning if ≤ 10 days
                        if ($shortfall > 10) {
                            $error = "İzin politikası ihlali! İstenen gün sayısı mevcut bakiyeden {$shortfall} gün fazla. 10 günden fazla olan talepler otomatik olarak reddedilir.";
                        } else {
                                                    // Proceed with update for shortfalls ≤ 10 days
                        $update_result = updateLeaveRecord($id, $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama, $leave_record);
                        if ($update_result) {
                            // Log the leave request editing
                            log_leave_request_creation($id, $leave_record['personelid'], $leave_record['izin_tipi'], $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama);
                            
                            // Log the form action using FormVersionLogger
                            $formLogger = FormVersionLogger::getInstance();
                            $oldValues = [
                                'baslangic' => $leave_record['baslangic'],
                                'bitis' => $leave_record['bitis'],
                                'toplam_gun' => $leave_record['toplam_gun'],
                                'aciklama' => $leave_record['aciklama']
                            ];
                            $newValues = [
                                'baslangic' => $new_baslangic,
                                'bitis' => $new_bitis,
                                'toplam_gun' => $new_toplam_gun,
                                'aciklama' => $aciklama
                            ];
                            $additionalData = [
                                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                                'session_id' => session_id(),
                                'action_type' => 'edit_leave_dates',
                                'personel_id' => $leave_record['personelid'],
                                'izin_tipi' => $leave_record['izin_tipi'],
                                'days_difference' => $new_toplam_gun - $leave_record['toplam_gun'],
                                'balance_warning' => "Uyarı: {$shortfall} gün bakiye yetersizliği"
                            ];
                            
                            $formLogger->logUpdate(
                                'izin_detail.php',
                                'leave_dates_edit_form',
                                $id,
                                $oldValues,
                                $newValues,
                                $additionalData
                            );
                            
                            $message = "İzin tarihleri başarıyla güncellendi. (Uyarı: {$shortfall} gün bakiye yetersizliği)";
                        } else {
                            $error = 'İzin tarihleri güncellenirken hata oluştu.';
                        }
                        }
                    } else {
                        // Sufficient balance - proceed normally
                        $update_result = updateLeaveRecord($id, $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama, $leave_record);
                        if ($update_result) {
                            // Log the leave request editing
                            log_leave_request_creation($id, $leave_record['personelid'], $leave_record['izin_tipi'], $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama);
                            
                            // Log the form action using FormVersionLogger
                            $formLogger = FormVersionLogger::getInstance();
                            $oldValues = [
                                'baslangic' => $leave_record['baslangic'],
                                'bitis' => $leave_record['bitis'],
                                'toplam_gun' => $leave_record['toplam_gun'],
                                'aciklama' => $leave_record['aciklama']
                            ];
                            $newValues = [
                                'baslangic' => $new_baslangic,
                                'bitis' => $new_bitis,
                                'toplam_gun' => $new_toplam_gun,
                                'aciklama' => $aciklama
                            ];
                            $additionalData = [
                                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                                'session_id' => session_id(),
                                'action_type' => 'edit_leave_dates',
                                'personel_id' => $leave_record['personelid'],
                                'izin_tipi' => $leave_record['izin_tipi'],
                                'days_difference' => $new_toplam_gun - $leave_record['toplam_gun']
                            ];
                            
                            $formLogger->logUpdate(
                                'izin_detail.php',
                                'leave_dates_edit_form',
                                $id,
                                $oldValues,
                                $newValues,
                                $additionalData
                            );
                            
                            $message = 'İzin tarihleri başarıyla güncellendi.';
                        } else {
                            $error = 'İzin tarihleri güncellenirken hata oluştu.';
                        }
                    }
                } else {
                    // No balance check needed (unpaid leave or days decreased)
                    $update_result = updateLeaveRecord($id, $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama, $leave_record);
                    if ($update_result) {
                        // Log the leave request editing
                        log_leave_request_creation($id, $leave_record['personelid'], $leave_record['izin_tipi'], $new_baslangic, $new_bitis, $new_toplam_gun, $aciklama);
                        
                        // Log the form action using FormVersionLogger
                        $formLogger = FormVersionLogger::getInstance();
                        $oldValues = [
                            'baslangic' => $leave_record['baslangic'],
                            'bitis' => $leave_record['bitis'],
                            'toplam_gun' => $leave_record['toplam_gun'],
                            'aciklama' => $leave_record['aciklama']
                        ];
                        $newValues = [
                            'baslangic' => $new_baslangic,
                            'bitis' => $new_bitis,
                            'toplam_gun' => $new_toplam_gun,
                            'aciklama' => $aciklama
                        ];
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'action_type' => 'edit_leave_dates',
                            'personel_id' => $leave_record['personelid'],
                            'izin_tipi' => $leave_record['izin_tipi'],
                            'days_difference' => $new_toplam_gun - $leave_record['toplam_gun'],
                            'balance_check' => 'not_required'
                        ];
                        
                        $formLogger->logUpdate(
                            'izin_detail.php',
                            'leave_dates_edit_form',
                            $id,
                            $oldValues,
                            $newValues,
                            $additionalData
                        );
                        
                        $message = 'İzin tarihleri başarıyla güncellendi.';
                    } else {
                        $error = 'İzin tarihleri güncellenirken hata oluştu.';
                    }
                }
                }
            } else {
                $error = 'Başlangıç ve bitiş tarihleri gereklidir.';
            }
        } else {
            $error = 'İzin kaydı bulunamadı.';
        }
    } elseif ($post_action === 'remove_izin' && $id) {
        debug_log_izin_detail("Processing remove_izin action", [
            'personel_id' => $id,
            'action' => $post_action
        ]);
        
        // Check if user can reset leave for this person - only users with reset permission
        $current_user_id = $_SESSION['employee_id'] ?? $_SESSION['employee']['personelid'] ?? null;
        $can_reset_leave = can_reset_leave_days();
        
        debug_log_izin_detail("Remove izin - permission check", [
            'current_user_id' => $current_user_id,
            'target_personel_id' => $id,
            'can_reset_leave_days' => can_reset_leave_days(),
            'session_employee_id' => $_SESSION['employee_id'] ?? 'NOT_SET',
            'session_employee_personelid' => $_SESSION['employee']['personelid'] ?? 'NOT_SET'
        ]);
        
        if (!$can_reset_leave) {
            debug_log_izin_detail("Remove izin - permission denied", [
                'current_user_id' => $current_user_id,
                'target_personel_id' => $id,
                'is_admin' => is_system_admin(),
                'reason' => 'User cannot reset leave for this personnel'
            ]);
            
            log_security_event('UNAUTHORIZED_LEAVE_RESET', [
                'requested_personel_id' => $id,
                'user_personel_id' => $current_user_id,
                'is_admin' => is_system_admin()
            ]);
            $message = 'Hata: İzin günlerini sıfırlama yetkiniz yok. Gerekli izin: reset_izin_days_for_anyone_hr';
        } else {
            debug_log_izin_detail("Remove izin - permission granted, proceeding with reset", [
                'current_user_id' => $current_user_id,
                'target_personel_id' => $id,
                'can_reset_leave_days' => can_reset_leave_days()
            ]);
            
            // Personelin izin günlerini sıfırla (0 yap) - Personeli silme!
            $stmt = $pdo->prepare('SELECT freeentry FROM personel WHERE personelid = ?');
            $stmt->execute([$id]);
            $current_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            debug_log_izin_detail("Remove izin - database query executed", [
                'personel_id' => $id,
                'query' => 'SELECT freeentry FROM personel WHERE personelid = ?',
                'current_data' => $current_data,
                'row_count' => $stmt->rowCount()
            ]);
            
            if ($current_data) {
                $freeentry = json_decode($current_data['freeentry'] ?? '{}', true) ?: [];
                $old_izin = (int)($freeentry['izin_gunleri'] ?? 0);
                $freeentry['izin_gunleri'] = 0;
                
                debug_log_izin_detail("Remove izin - freeentry data processed", [
                    'original_freeentry' => $current_data['freeentry'],
                    'decoded_freeentry' => $freeentry,
                    'old_izin' => $old_izin,
                    'new_izin' => 0,
                    'change' => 0 - $old_izin
                ]);
                
                $stmt = $pdo->prepare('UPDATE personel SET freeentry = ? WHERE personelid = ?');
                $update_result = $stmt->execute([json_encode($freeentry), $id]);

                // Log the leave days operation
                log_leave_days_operation('RESET_LEAVE_DAYS', $id, $old_izin, 0, 'İzin günleri sıfırlandı');

                debug_log_izin_detail("Remove izin - update query executed", [
                    'update_query' => 'UPDATE personel SET freeentry = ? WHERE personelid = ?',
                    'update_data' => [json_encode($freeentry), $id],
                    'update_success' => $update_result,
                    'affected_rows' => $stmt->rowCount()
                ]);

                // Log the leave reset operation
                log_db_operation('UPDATE', 'personel', $id, $current_data, [
                    'izin_gunleri' => 0
                ]);

                // Log the form action using FormVersionLogger
                if ($update_result) {
                    $formLogger = FormVersionLogger::getInstance();
                    $oldValues = [
                        'izin_gunleri' => $old_izin
                    ];
                    $newValues = [
                        'izin_gunleri' => 0
                    ];
                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'action_type' => 'reset_leave_days',
                        'days_reset' => $old_izin,
                        'reason' => 'İzin günleri sıfırlandı'
                    ];
                    
                    $formLogger->logUpdate(
                        'izin_detail.php',
                        'leave_days_management_form',
                        $id,
                        $oldValues,
                        $newValues,
                        $additionalData
                    );
                }

                $message = 'Personelin izin günleri sıfırlandı (izinsiz duruma getirildi).';
            } else {
                debug_log_izin_detail("Remove izin - no personnel found", [
                    'personel_id' => $id,
                    'error' => 'Personnel record not found in database'
                ]);
            }
        }
    } elseif ($post_action === 'cancel_active_izin' && $id) {
        debug_log_izin_detail("Processing cancel_active_izin action", [
            'personel_id' => $id,
            'action' => $post_action,
            'post_data' => $_POST
        ]);

        // Only users with edit permission can cancel leave
        if (!can_edit_leave_days()) {
            debug_log_izin_detail("Cancel izin - permission denied", [
                'is_system_admin' => is_system_admin(),
                'can_edit_leave_days' => can_edit_leave_days(),
                'user_permissions' => $permissions
            ]);

            $message = 'İzin iptal yetkiniz yok. Gerekli izin: edit_izin_days_for_anyone_hr';
        } else {
            debug_log_izin_detail("Cancel izin - permission granted, proceeding", [
                'is_system_admin' => is_system_admin(),
                'can_edit_leave_days' => can_edit_leave_days(),
                'user_permissions' => $permissions
            ]);

            $leave_id_to_cancel = $_POST['leave_id'] ?? null;
            $add_back_remaining = isset($_POST['add_back_remaining']) && $_POST['add_back_remaining'] === '1';

            debug_log_izin_detail("Cancel izin - form options", [
                'leave_id_to_cancel' => $leave_id_to_cancel,
                'add_back_remaining' => $add_back_remaining,
                'raw_add_back_remaining' => $_POST['add_back_remaining'] ?? 'NOT_SET'
            ]);

            if (!$leave_id_to_cancel) {
                $message = 'Hata: İptal edilecek izin kaydı belirtilmemiş.';
                debug_log_izin_detail("Cancel izin - no leave_id provided", [
                    'error' => 'No leave_id provided for cancellation'
                ]);
            } else {
                // Get the specific leave record to cancel
                $stmt = $pdo->prepare("
                    SELECT * FROM izin
                    WHERE izinhareketid = ? AND personelid = ?
                ");
                $stmt->execute([$leave_id_to_cancel, $id]);
                $leave_to_cancel = $stmt->fetch(PDO::FETCH_ASSOC);

                debug_log_izin_detail("Cancel izin - leave query executed", [
                    'leave_id' => $leave_id_to_cancel,
                    'personel_id' => $id,
                    'leave_to_cancel' => $leave_to_cancel,
                    'row_count' => $stmt->rowCount()
                ]);

                if (!$leave_to_cancel) {
                    $message = 'Hata: İptal edilecek izin kaydı bulunamadı.';
                    debug_log_izin_detail("Cancel izin - leave not found", [
                        'leave_id' => $leave_id_to_cancel,
                        'personel_id' => $id,
                        'error' => 'Leave record not found'
                    ]);
                } else {
                    $today = new DateTime();
                    $start_date = new DateTime($leave_to_cancel['baslangic']);
                    $end_date = new DateTime($leave_to_cancel['bitis']);

                    $is_active = ($start_date <= $today && $end_date >= $today);
                    $is_future = ($start_date > $today);

                    debug_log_izin_detail("Cancel izin - leave status determined", [
                        'leave_id' => $leave_id_to_cancel,
                        'is_active' => $is_active,
                        'is_future' => $is_future,
                        'today' => $today->format('Y-m-d'),
                        'start_date' => $start_date->format('Y-m-d'),
                        'end_date' => $end_date->format('Y-m-d')
                    ]);


                    // Use LeaveCalculator for accurate day calculations
                    require_once __DIR__ . '/../includes/LeaveCalculator.php';
                    $leaveCalculator = new LeaveCalculator($pdo);
                    
                    $days_to_restore = 0;
                    $used_days = 0;
                    
                    if ($is_active) {
                        // Active leave: calculate used days and remaining days using LeaveCalculator
                        if ($end_date >= $today) {
                            // Leave is still active - calculate used portion and remaining portion
                            $used_calculation = $leaveCalculator->calculateLeaveDays($start_date->format('Y-m-d'), $today->format('Y-m-d'), true);
                            $remaining_calculation = $leaveCalculator->calculateLeaveDays($today->format('Y-m-d'), $end_date->format('Y-m-d'), true);
                            
                            $used_days = $used_calculation['final_days'];
                            $remaining_days = $remaining_calculation['final_days'];
                            $days_to_restore = $remaining_days; // Restore only remaining days
                            
                            debug_log_izin_detail("Cancel izin - calculated days for active leave using LeaveCalculator", [
                                'leave_id' => $leave_id_to_cancel,
                                'used_days' => $used_days,
                                'remaining_days' => $remaining_days,
                                'days_to_restore' => $days_to_restore,
                                'used_calculation' => $used_calculation,
                                'remaining_calculation' => $remaining_calculation,
                                'start_date' => $start_date->format('Y-m-d'),
                                'today' => $today->format('Y-m-d'),
                                'end_date' => $end_date->format('Y-m-d')
                            ]);
                        } else {
                            // Leave has already ended, no days to restore
                            $used_calculation = $leaveCalculator->calculateLeaveDays($start_date->format('Y-m-d'), $end_date->format('Y-m-d'), true);
                            $used_days = $used_calculation['final_days'];
                            $remaining_days = 0;
                            $days_to_restore = 0;
                            
                            debug_log_izin_detail("Cancel izin - calculated days for ended leave using LeaveCalculator", [
                                'leave_id' => $leave_id_to_cancel,
                                'used_days' => $used_days,
                                'used_calculation' => $used_calculation,
                                'start_date' => $start_date->format('Y-m-d'),
                                'end_date' => $end_date->format('Y-m-d')
                            ]);
                        }
                    } else {
                        // Future leave: restore all days using LeaveCalculator
                        $total_calculation = $leaveCalculator->calculateLeaveDays($start_date->format('Y-m-d'), $end_date->format('Y-m-d'), true);
                        $days_to_restore = $total_calculation['final_days'];
                        $used_days = 0;
                        
                        debug_log_izin_detail("Cancel izin - calculated days for future leave using LeaveCalculator", [
                            'leave_id' => $leave_id_to_cancel,
                            'total_days' => $days_to_restore,
                            'total_calculation' => $total_calculation,
                            'start_date' => $start_date->format('Y-m-d'),
                            'end_date' => $end_date->format('Y-m-d')
                        ]);
                    }
                    
                    // Restore days to personnel's leave balance
                    if ($days_to_restore > 0) {
                        $stmt = $pdo->prepare('SELECT freeentry FROM personel WHERE personelid = ?');
                        $stmt->execute([$id]);
                        $current_data = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($current_data) {
                            $freeentry = json_decode($current_data['freeentry'] ?? '{}', true) ?: [];
                            $current_izin = (int)($freeentry['izin_gunleri'] ?? 0);
                            $new_izin = $current_izin + $days_to_restore;
                            $freeentry['izin_gunleri'] = $new_izin;
                            
                            debug_log_izin_detail("Cancel izin - restored days to personnel balance", [
                                'personel_id' => $id,
                                'current_izin' => $current_izin,
                                'days_to_restore' => $days_to_restore,
                                'new_izin' => $new_izin,
                                'calculation' => "{$current_izin} + {$days_to_restore} = {$new_izin}",
                                'leave_type' => $is_active ? 'active' : 'future'
                            ]);
                            
                            $stmt = $pdo->prepare('UPDATE personel SET freeentry = ? WHERE personelid = ?');
                            $update_result = $stmt->execute([json_encode($freeentry), $id]);
                            
                            debug_log_izin_detail("Cancel izin - personnel balance updated", [
                                'update_success' => $update_result,
                                'affected_rows' => $stmt->rowCount()
                            ]);
                        }
                    }

                    // Log the leave cancellation before marking as cancelled
                    log_leave_request_cancellation($leave_id_to_cancel, $id, 'İzin iptal edildi');

                    // Mark the leave record as cancelled instead of deleting
                    $stmt = $pdo->prepare("
                        UPDATE izin 
                        SET freeentry = JSON_SET(COALESCE(freeentry, '{}'), '$.durum', 'İptal Edildi', '$.iptal_tarihi', NOW(), '$.iptal_sebebi', 'Aktif/Gelecek İzni Kaldır')
                        WHERE izinhareketid = ? AND personelid = ?
                    ");
                    $update_result = $stmt->execute([$leave_id_to_cancel, $id]);

                    debug_log_izin_detail("Cancel izin - leave cancellation executed", [
                        'update_query' => "UPDATE izin SET freeentry = JSON_SET(...) WHERE izinhareketid = ? AND personelid = ?",
                        'update_data' => [$leave_id_to_cancel, $id],
                        'update_success' => $update_result,
                        'affected_rows' => $stmt->rowCount()
                    ]);

                    if ($update_result) {
                        $leave_type = $is_active ? 'aktif' : 'gelecekteki';
                        if ($days_to_restore > 0) {
                            if ($is_active) {
                                $message = "{$leave_type} izin kaydı iptal edildi. Kalan {$days_to_restore} gün personel izin günlerine geri eklendi. (Kullanılan {$used_days} gün düşüldü)";
                            } else {
                                $message = "{$leave_type} izin kaydı iptal edildi. Tüm {$days_to_restore} gün personel izin günlerine geri eklendi.";
                            }
                            debug_log_izin_detail("Cancel izin - success message with days restored", [
                                'message' => $message,
                                'leave_type' => $leave_type,
                                'days_to_restore' => $days_to_restore,
                                'used_days' => $used_days,
                                'is_active' => $is_active,
                                'calculation_method' => 'LeaveCalculator'
                            ]);
                        } else {
                            $message = "{$leave_type} izin kaydı iptal edildi.";
                            debug_log_izin_detail("Cancel izin - success message with no days to restore", [
                                'message' => $message,
                                'leave_type' => $leave_type,
                                'is_active' => $is_active,
                                'days_to_restore' => $days_to_restore,
                                'calculation_method' => 'LeaveCalculator'
                            ]);
                        }
                    } else {
                        $message = 'Hata: İzin kaydı iptal edilemedi.';
                        debug_log_izin_detail("Cancel izin - deletion failed", [
                            'leave_id' => $leave_id_to_cancel,
                            'personel_id' => $id,
                            'error' => 'Failed to delete leave record'
                        ]);
                    }
                }
            }
        }
    } elseif ($post_action === 'reset_used_leave' && $id) {
        // Only users with reset permission can reset used leave
        if (!can_reset_leave_days()) {
            debug_log_izin_detail("Reset used leave - permission denied", [
                'user_permissions' => $permissions,
                'required_permission' => 'reset_izin_days_for_anyone_hr'
            ]);
            $message = 'Kullanılan izin günlerini sıfırlama yetkiniz yok. Gerekli izin: reset_izin_days_for_anyone_hr';
        } else {
            // Get current year used leave days
            $stmt = $pdo->prepare("
                SELECT SUM(toplam_gun) as kullanilan_izin
                FROM izin 
                WHERE personelid = ? 
                  AND YEAR(baslangic) = YEAR(CURDATE())
                  AND JSON_EXTRACT(freeentry, '$.durum') = 'Onaylandı'
            ");
            $stmt->execute([$id]);
            $used_leave_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $used_leave_days = (int)($used_leave_data['kullanilan_izin'] ?? 0);
            
            if ($used_leave_days > 0) {
                // Get current personnel data
                $stmt = $pdo->prepare('SELECT freeentry FROM personel WHERE personelid = ?');
                $stmt->execute([$id]);
                $current_data = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($current_data) {
                    $freeentry = json_decode($current_data['freeentry'] ?? '{}', true) ?: [];
                    $current_izin = (int)($freeentry['izin_gunleri'] ?? 0);
                    
                    // Add back the used leave days to the remaining balance
                    $new_balance = $current_izin + $used_leave_days;
                    $freeentry['izin_gunleri'] = $new_balance;
                    
                    // Update the personnel record
                    $stmt = $pdo->prepare('UPDATE personel SET freeentry = ? WHERE personelid = ?');
                    $stmt->execute([json_encode($freeentry), $id]);

                    // Log the leave days operation
                    log_leave_days_operation('RESET_USED_LEAVE_DAYS', $id, $current_izin, $new_balance, "Kullanılan izin günleri sıfırlandı - {$used_leave_days} gün geri yüklendi");

                    // Log the form action using FormVersionLogger
                    $formLogger = FormVersionLogger::getInstance();
                    $oldValues = [
                        'izin_gunleri' => $current_izin,
                        'used_leave_days' => $used_leave_days
                    ];
                    $newValues = [
                        'izin_gunleri' => $new_balance,
                        'used_leave_days' => 0
                    ];
                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'action_type' => 'reset_used_leave_days',
                        'days_restored' => $used_leave_days,
                        'reason' => 'Kullanılan izin günleri sıfırlandı'
                    ];
                    
                    $formLogger->logUpdate(
                        'izin_detail.php',
                        'leave_days_management_form',
                        $id,
                        $oldValues,
                        $newValues,
                        $additionalData
                    );

                    // Reset the status of all approved leave records for current year to 'İptal Edildi'
                    $stmt = $pdo->prepare("
                        UPDATE izin
                        SET freeentry = JSON_SET(freeentry, '$.durum', 'İptal Edildi', '$.iptal_nedeni', 'Kullanılan izin günleri sıfırlandı')
                        WHERE personelid = ?
                          AND YEAR(baslangic) = YEAR(CURDATE())
                          AND JSON_EXTRACT(freeentry, '$.durum') = 'Onaylandı'
                    ");
                    $stmt->execute([$id]);

                    // Log the operation
                    log_db_operation('UPDATE', 'personel', $id, $current_data, [
                        'izin_gunleri' => $new_balance,
                        'reset_used_leave' => $used_leave_days
                    ]);

                    $message = "Kullanılan izin günleri sıfırlandı. {$used_leave_days} gün izin günlerine eklendi. Yeni bakiye: {$new_balance} gün. Onaylanan izin kayıtları iptal edildi.";
                }
            } else {
                $message = 'Bu yıl kullanılan izin günü bulunmuyor.';
            }
        }
    }

    // Handle validation errors
    if (!empty($errors)) {
        $message = 'Hata: ' . implode(' ', $errors);
        debug_log_izin_detail("Form validation failed", [
            'errors' => $errors,
            'action' => $post_action
        ]);
    } else {
        debug_log_izin_detail("Form processing completed", [
            'action' => $post_action,
            'message' => $message,
            'redirecting_to' => 'izinler.php'
        ]);

        header('Location: izinler.php');
        exit;
    }
}

$personel = null;
$active_izin = null;
if ($id) {
    debug_log_izin_detail("Starting personnel data retrieval", [
        'personel_id' => $id,
        'action' => $action
    ]);
    
    try {
        debug_log_izin_detail("Preparing personnel query", [
            'query_type' => 'SELECT with JOIN',
            'personel_id' => $id
        ]);
        
        $stmt = $pdo->prepare('
            SELECT p.*, d.ad as departman_adi 
            FROM personel p 
            LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, "$.department_id")) AS UNSIGNED)
            WHERE p.personelid = ?
        ');
        
        debug_log_izin_detail("Personnel query prepared", [
            'stmt_type' => gettype($stmt),
            'stmt_class' => get_class($stmt)
        ]);
        
        $stmt->execute([$id]);
        
        debug_log_izin_detail("Personnel query executed", [
            'execution_success' => true,
            'row_count' => $stmt->rowCount()
        ]);
        
        $personel = $stmt->fetch(PDO::FETCH_ASSOC);
        
        debug_log_izin_detail("Personnel data retrieved", [
            'personel_id' => $id,
            'personel_found' => $personel !== false,
            'personel_type' => gettype($personel),
            'row_count' => $stmt->rowCount()
        ]);
        
        // Extract izin_gunleri from freeentry JSON
        if ($personel) {
            debug_log_izin_detail("Processing personnel data", [
                'freeentry_raw' => $personel['freeentry'] ?? 'NOT_SET',
                'freeentry_type' => gettype($personel['freeentry'] ?? 'NOT_SET')
            ]);
            
            $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
            $personel['izin_gunleri'] = (int)($freeentry['izin_gunleri'] ?? 0);
            // departman_adi is now fetched from the JOIN
            if (!$personel['departman_adi']) {
                $personel['departman_adi'] = 'Belirtilmemiş';
            }
            
            debug_log_izin_detail("Personnel data processed", [
                'izin_gunleri' => $personel['izin_gunleri'],
                'departman_adi' => $personel['departman_adi']
            ]);
        }
        
        // Get any active izin for this user
        debug_log_izin_detail("Starting active izin query", [
            'personel_id' => $id
        ]);
        
        $stmt = $pdo->prepare("
            SELECT * FROM izin 
            WHERE personelid = ? 
              AND baslangic <= CURDATE() 
              AND bitis >= CURDATE()
            ORDER BY baslangic DESC 
            LIMIT 1
        ");
        
        $stmt->execute([$id]);
        $active_izin = $stmt->fetch(PDO::FETCH_ASSOC);
        
        debug_log_izin_detail("Active izin data retrieved", [
            'personel_id' => $id,
            'active_izin_found' => $active_izin !== false,
            'active_izin_type' => gettype($active_izin),
            'row_count' => $stmt->rowCount()
        ]);
        
    } catch (PDOException $e) {
        debug_log_izin_detail("Database error while retrieving personnel data", [
            'error' => $e->getMessage(),
            'error_code' => $e->getCode(),
            'error_file' => $e->getFile(),
            'error_line' => $e->getLine(),
            'personel_id' => $id
        ]);
        
        http_response_code(500);
        echo "Veritabanı hatası: " . htmlspecialchars($e->getMessage());
        exit;
    } catch (Exception $e) {
        debug_log_izin_detail("General exception while retrieving personnel data", [
            'error' => $e->getMessage(),
            'error_type' => get_class($e),
            'error_file' => $e->getFile(),
            'error_line' => $e->getLine(),
            'personel_id' => $id
        ]);
        
        http_response_code(500);
        echo "Genel hata: " . htmlspecialchars($e->getMessage());
        exit;
    }
} else {
    debug_log_izin_detail("No personel ID provided", [
        'id' => $id,
        'action' => $action
    ]);
}

// AJAX endpoint for real-time leave calculation
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'calculate_leave') {
    $start_date = $_GET['start_date'];
    $end_date = $_GET['end_date'];
    $leave_type = $_GET['leave_type'] ?? '';
    
    try {
        require_once __DIR__ . '/../includes/LeaveCalculator.php';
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

// Tüm personelleri listele (create için)
$tum_personeller = [];
if ($action === 'create') {
    debug_log_izin_detail("Starting personnel list retrieval for create action", [
        'action' => $action
    ]);
    
    try {
        debug_log_izin_detail("Preparing personnel list query", [
            'query_type' => 'SELECT all personnel with departments'
        ]);
        
        $stmt = $pdo->query('
            SELECT p.*, d.ad as departman_adi 
            FROM personel p 
            LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, "$.department_id")) AS UNSIGNED)
            WHERE p.mevcut_calisma_durumu = \'Çalışıyor\'
            ORDER BY p.ad, p.soyad
        ');
        $tum_personeller = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        debug_log_izin_detail("Personnel list retrieved for create action", [
            'total_personnel' => count($tum_personeller),
            'query_success' => true
        ]);
        
        // Extract izin_gunleri from freeentry JSON for all personnel
        foreach ($tum_personeller as &$p) {
            $freeentry = json_decode($p['freeentry'] ?? '{}', true) ?: [];
            $p['izin_gunleri'] = (int)($freeentry['izin_gunleri'] ?? 0);
            // departman_adi is now fetched from the JOIN
            if (!$p['departman_adi']) {
                $p['departman_adi'] = 'Belirtilmemiş';
            }
        }
        
        debug_log_izin_detail("Personnel list processing completed", [
            'processed_count' => count($tum_personeller)
        ]);
        
    } catch (PDOException $e) {
        debug_log_izin_detail("Database error while retrieving personnel list", [
            'error' => $e->getMessage(),
            'error_code' => $e->getCode(),
            'error_file' => $e->getFile(),
            'error_line' => $e->getLine(),
            'action' => $action
        ]);
        
        $tum_personeller = [];
        $message = 'Personel listesi alınırken hata oluştu: ' . htmlspecialchars($e->getMessage());
    } catch (Exception $e) {
        debug_log_izin_detail("General exception while retrieving personnel list", [
            'error' => $e->getMessage(),
            'error_type' => get_class($e),
            'error_file' => $e->getFile(),
            'error_line' => $e->getLine(),
            'action' => $action
        ]);
        
        $tum_personeller = [];
        $message = 'Personel listesi alınırken genel hata: ' . htmlspecialchars($e->getMessage());
    }
} else {
    debug_log_izin_detail("Skipping personnel list retrieval", [
        'action' => $action,
        'reason' => 'Not create action'
    ]);
}

debug_log_izin_detail("About to include header.php", [
    'header_path' => __DIR__ . '/../includes/header.php',
    'header_exists' => file_exists(__DIR__ . '/../includes/header.php')
]);

try {
    require_once __DIR__ . '/../includes/header.php';
    debug_log_izin_detail("Header.php included successfully", [
        'inclusion_success' => true
    ]);
} catch (Exception $e) {
    debug_log_izin_detail("Error including header.php", [
        'error' => $e->getMessage(),
        'error_type' => get_class($e),
        'error_file' => $e->getFile(),
        'error_line' => $e->getLine()
    ]);
    
    http_response_code(500);
    echo "Header dosyası yüklenirken hata: " . htmlspecialchars($e->getMessage());
    exit;
}

// Build right_content
ob_start();
?>
<?php
$right_content = ob_get_clean();

debug_log_izin_detail("Right content built", [
    'right_content_length' => strlen($right_content),
    'right_content_type' => gettype($right_content)
]);

// Start output buffering for the body content
ob_start();

debug_log_izin_detail("About to call render_header", [
    'title' => 'İzin Detay',
    'back_link' => 'izinler.php',
    'right_content_length' => strlen($right_content)
]);

 
// Flush output buffer to see debug output immediately
if (ob_get_level()) {
    ob_flush();
    flush();
}

try {
    render_header('İzin Detay', 'izinler.php', $right_content);
    debug_log_izin_detail("render_header called successfully", [
        'function_call_success' => true
    ]);
} catch (Exception $e) {
    debug_log_izin_detail("Error calling render_header", [
        'error' => $e->getMessage(),
        'error_type' => get_class($e),
        'error_file' => $e->getFile(),
        'error_line' => $e->getLine()
    ]);
    
    echo "<p><strong>Header render hatası:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><strong>Dosya:</strong> " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p><strong>Satır:</strong> " . htmlspecialchars($e->getLine()) . "</p>";
}
?>

    <main id="main-content" class="container-fluid py-4">
        <?php if ($message && !str_starts_with($message, 'Hata:')): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fa-solid fa-check-circle me-2"></i>
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($message && str_starts_with($message, 'Hata:')): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fa-solid fa-exclamation-triangle me-2"></i>
                <div>
                    <strong>Form doğrulama hataları:</strong>
                    <ul class="mb-0 mt-2">
                        <?php
                        $error_lines = explode(' ', str_replace('Hata: ', '', $message));
                        foreach ($error_lines as $error_line) {
                            if (!empty(trim($error_line))) {
                                echo '<li>' . htmlspecialchars(trim($error_line)) . '</li>';
                            }
                        }
                        ?>
                    </ul>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($action === 'create'): ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">
                        <i class="fa-solid fa-plus me-2"></i>
                        Yeni İzin Günü Ekle
                    </h2>
                </div>
                <div class="card-body">
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Personel</label>
                            <select name="personel_id" class="form-select" required>
                                <option value="">Seçiniz</option>
                                <?php foreach ($tum_personeller as $p): ?>
                                    <option value="<?= $p['personelid'] ?>">
                                        <?= htmlspecialchars($p['ad'] . ' ' . $p['soyad'] . ' (' . ($p['departman_adi'] ?? 'Belirtilmemiş') . ') - Mevcut: ' . $p['izin_gunleri'] . ' gün') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Eklenecek İzin Günü</label>
                            <input type="number" name="izin_gunleri" class="form-control" min="0" max="365" step="1" required
                                   placeholder="0-365 arası bir değer girin"
                                   title="İzin günü sayısı 0 ile 365 arasında olmalıdır">
                            <div class="form-text">Maksimum 365 gün eklenebilir.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Açıklama</label>
                            <textarea name="aciklama" id="aciklama" class="form-control" rows="3" maxlength="500"
                                      placeholder="İzin günü ekleme nedenini açıklayın..."></textarea>
                            <div class="form-text">Maksimum 500 karakter. <span id="aciklama_char_count">0</span>/500</div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-plus me-2"></i>
                                İzin Günü Ekle
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
        <?php elseif ($action === 'edit' && $personel): ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">
                        <i class="fa-solid fa-edit me-2"></i>
                        İzin Günlerini Düzenle
                    </h2>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h3 class="mb-3">Personel Bilgileri</h3>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Personel:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></span>
                            </div>
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Departman:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label fw-bold">İzin Günü</label>
                            <input type="number" name="izin_gunleri" class="form-control" value="<?= htmlspecialchars($personel['izin_gunleri']) ?>" min="0" max="365" step="1" required
                                   placeholder="0-365 arası bir değer girin"
                                   title="İzin günü sayısı 0 ile 365 arasında olmalıdır">
                            <div class="form-text">Maksimum 365 gün ayarlanabilir.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Açıklama</label>
                            <textarea name="aciklama" id="edit_aciklama" class="form-control" rows="3" maxlength="500"
                                      placeholder="İzin günü değişikliği için açıklama ekleyin..."></textarea>
                            <div class="form-text">Maksimum 500 karakter. <span id="edit_aciklama_char_count">0</span>/500</div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" name="action" value="edit" class="btn btn-primary">
                                <i class="fa-solid fa-save me-2"></i>
                                İzin Günlerini Güncelle
                            </button>
                        </div>
                    </form>
                    
                    <?php if (has_comprehensive_leave_access()): ?>
                    <hr class="my-4">
                    
                    <div class="mb-4">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <form method="post" action="?id=<?= $id ?>&action=remove_izin" onsubmit="return confirm('Bu personelin izin günlerini sıfırlamak istediğinize emin misiniz? (Personel silinmez, sadece izinsiz duruma getirilir)');">
                                    <button type="submit" class="btn btn-outline-dark">
                                        <i class="fa-solid fa-undo me-2"></i>
                                        İzin Günlerini Sıfırla
                                    </button>
                                </form>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <form method="post" action="?id=<?= $id ?>&action=reset_used_leave" onsubmit="return confirm('Bu personelin kullanılan izin günlerini sıfırlamak istediğinize emin misiniz? Bu işlem geri alınamaz!');">
                                    <button type="submit" class="btn btn-outline-dark">
                                        <i class="fa-solid fa-rotate-left me-2"></i>
                                        Kullanılan İzin Günlerini Sıfırla
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php
                        // Get both active and future leaves for this personnel (exclude cancelled)
                        $stmt = $pdo->prepare("
                            SELECT * FROM izin
                            WHERE personelid = ?
                              AND (
                                (baslangic <= CURDATE() AND bitis >= CURDATE()) OR  -- Active leaves
                                (baslangic > CURDATE())                             -- Future leaves
                              )
                              AND (
                                freeentry IS NULL 
                                OR JSON_EXTRACT(freeentry, '$.durum') IS NULL 
                                OR JSON_EXTRACT(freeentry, '$.durum') != 'İptal Edildi'
                              )
                            ORDER BY baslangic ASC
                        ");
                        $stmt->execute([$id]);
                        $active_future_leaves = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        if (!empty($active_future_leaves)):
                    ?>
                    <hr class="my-4">

                    <div class="mb-4">
                        <h3 class="mb-3">
                            <i class="fa-solid fa-trash me-2 text-danger"></i>
                            Aktif/Gelecek İzni Kaldır
                        </h3>
                        <p class="text-muted">
                            <em>Bu işlem aktif veya gelecekteki izin kayıtlarını sistemden kaldırır ve personeli çalışıyor konumuna getirir.</em>
                        </p>

                        <?php foreach ($active_future_leaves as $leave): ?>
                        <?php
                            $today = new DateTime();
                            $start_date = new DateTime($leave['baslangic']);
                            $end_date = new DateTime($leave['bitis']);

                            // Determine if this is active or future leave
                            $is_active = ($start_date <= $today && $end_date >= $today);
                            $is_future = ($start_date > $today);

                            // Calculate remaining days (only for active leaves)
                            $remaining_days = 0;
                            if ($is_active && $end_date >= $today) {
                                $remaining_days = $today->diff($end_date)->days + 1;
                            }

                            // Total leave days
                            $total_leave_days = $start_date->diff($end_date)->days + 1;

                            // Status badge
                            $status_text = $is_active ? 'Aktif' : 'Gelecek';
                            $status_class = $is_active ? 'bg-success' : 'bg-info';
                            $status_icon = $is_active ? 'fa-play-circle' : 'fa-clock';
                        ?>
                        <div class="card border-medium mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h6 class="card-title mb-0">
                                    <i class="fa-solid <?= $status_icon ?> me-2"></i>
                                    <?= $status_text ?> İzin Bilgileri
                                </h6>
                                <span class="badge <?= $status_class ?>">
                                    <i class="fa-solid <?= $status_icon ?> me-1"></i>
                                    <?= $status_text ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-2">
                                        <strong>Başlangıç:</strong> <?= htmlspecialchars($leave['baslangic']) ?>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <strong>Bitiş:</strong> <?= htmlspecialchars($leave['bitis']) ?>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <strong>Toplam İzin Günü:</strong> <?= $total_leave_days ?> gün
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <strong>İzin Tipi:</strong> <?= htmlspecialchars($leave['izin_tipi']) ?>
                                    </div>
                                    <?php if ($is_active && $remaining_days > 0): ?>
                                    <div class="col-12 mb-2">
                                        <strong>Kalan İzin Günü:</strong>
                                        <span class="text-warning fw-bold"><?= $remaining_days ?> gün</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($leave['aciklama']): ?>
                                    <div class="col-12 mb-2">
                                        <strong>Açıklama:</strong>
                                        <span class="text-muted fst-italic"><?= htmlspecialchars($leave['aciklama']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="card-footer">
                                <form method="post" action="?id=<?= $id ?>&action=cancel_active_izin&leave_id=<?= $leave['izinhareketid'] ?>"
                                      onsubmit="return confirm('<?= $is_active ? 'Aktif izin kaydını iptal etmek istediğinize emin misiniz? Kalan günler geri eklenecek, kullanılan günler düşülecektir.' : 'Gelecekteki izin kaydını iptal etmek istediğinize emin misiniz? Tüm günler personel izin günlerine geri eklenecektir.' ?>')">
                                    <input type="hidden" name="leave_id" value="<?= $leave['izinhareketid'] ?>">

                                    <?php if ($is_active): ?>
                                    <div class="mb-2">
                                        <small class="text-info">
                                            <i class="fa-solid fa-info-circle me-1"></i>
                                            Aktif izin iptal edildiğinde kalan günler geri eklenecek, kullanılan günler düşülecektir.
                                        </small>
                                    </div>
                                    <?php else: ?>
                                    <div class="mb-2">
                                        <small class="text-info">
                                            <i class="fa-solid fa-info-circle me-1"></i>
                                            Gelecek izin iptal edildiğinde tüm günler personel izin günlerine geri eklenecektir.
                                        </small>
                                    </div>
                                    <?php endif; ?>

                                    <button type="submit" style="color: white !important;" class="btn btn-outline-danger btn-sm">
                                        <i class="fa-solid fa-times-circle me-2"></i>
                                        <span class="d-none d-sm-inline">
                                            <?= $is_active ? 'Aktif İzni İptal Et' : 'Gelecek İzni Sil' ?>
                                        </span>
                                        <span class="d-sm-none">
                                            <?= $is_active ? 'İptal Et' : 'Sil' ?>
                                        </span>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
        <?php elseif ($action === 'edit_leave'): ?>
            <?php
            // Get the leave record to edit
            $leave_id = $id;
            $stmt = $pdo->prepare('SELECT * FROM izin WHERE izinhareketid = ?');
            $stmt->execute([$leave_id]);
            $leave_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($leave_record):
                // Check if this is a pending request for JavaScript validation
                $current_status = $leave_record['freeentry'] ? json_decode($leave_record['freeentry'], true) : [];
                $status = $current_status['durum'] ?? 'Beklemede';
                $is_pending = ($status === 'Beklemede');
                
                // Get personnel info
                $stmt = $pdo->prepare('SELECT p.*, d.ad as departman_adi FROM personel p LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, "$.department_id")) AS UNSIGNED) WHERE p.personelid = ?');
                $stmt->execute([$leave_record['personelid']]);
                $personel_info = $stmt->fetch(PDO::FETCH_ASSOC);
            ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">
                        <i class="fa-solid fa-edit me-2"></i>
                        İzin Tarihlerini Düzenle
                    </h2>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h3 class="mb-3">İzin Bilgileri</h3>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Personel:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel_info['ad'] . ' ' . $personel_info['soyad']) ?></span>
                            </div>
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Departman:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel_info['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                            </div>
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">İzin Tipi:</span>
                                <span class="ms-2"><?= htmlspecialchars($leave_record['izin_tipi']) ?></span>
                            </div>
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Mevcut Toplam Gün:</span>
                                <span class="ms-2"><?= $leave_record['toplam_gun'] ?> gün</span>
                            </div>
                        </div>
                    </div>
                    
                    <?php
                    // Get current leave balance for this personnel
                    $stmt = $pdo->prepare("SELECT COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as available_days FROM personel WHERE personelid = ?");
                    $stmt->execute([$leave_record['personelid']]);
                    $leave_data = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['available_days' => 0];
                    $available_days = (int)($leave_data['available_days'] ?? 0);
                    
                    // Calculate used leave days excluding the current one being edited
                    $paid_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
                    $is_paid = in_array($leave_record['izin_tipi'], $paid_types, true);
                    
                    if ($is_paid) {
                        $stmt = $pdo->prepare("
                            SELECT COALESCE(SUM(i.toplam_gun), 0) 
                            FROM izin i 
                            WHERE i.personelid = ? 
                              AND i.izin_tipi IN (?, ?, ?, ?) 
                              AND JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')) = 'Onaylandı' 
                              AND YEAR(i.baslangic) = YEAR(CURDATE())
                              AND i.izinhareketid != ?
                        ");
                        $stmt->execute([$leave_record['personelid'], ...$paid_types, $leave_id]);
                        $existing_days = (int)$stmt->fetchColumn() ?: 0;
                        $actual_available = $available_days - $existing_days;
                    }
                    ?>
                    
                    <?php if ($is_paid): ?>
                    <div class="alert alert-info mb-3">
                        <div class="d-flex align-items-center">
                            <i class="fa-solid fa-info-circle me-2 text-info"></i>
                            <div>
                                <div class="fw-bold">İzin Günü Durumu</div>
                                <div class="small">Toplam İzin: <span class="fw-bold text-primary"><?= $available_days ?></span> gün | 
                                               Kullanılan (diğer izinler): <span class="fw-bold text-warning"><?= $existing_days ?></span> gün | 
                                               Kalan: <span class="fw-bold text-success"><?= $actual_available ?></span> gün</div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <form method="post" action="?id=<?= $leave_id ?>&action=edit_leave">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Başlangıç Tarihi</label>
                                <input type="date" name="baslangic" class="form-control"
                                       value="<?= htmlspecialchars($leave_record['baslangic']) ?>" required
                                       min="<?= date('Y-m-d', strtotime('-2 years')) ?>"
                                       max="<?= date('Y-m-d', strtotime('+1 year')) ?>"
                                       title="Tarih seçin (maksimum 2 yıl geriye, 1 yıl ileriye gidebilirsiniz)">
                                <div class="form-text">Tarih seçin</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Bitiş Tarihi</label>
                                <input type="date" name="bitis" class="form-control"
                                       value="<?= htmlspecialchars($leave_record['bitis']) ?>" required
                                       min="<?= date('Y-m-d', strtotime('-2 years')) ?>"
                                       max="<?= date('Y-m-d', strtotime('+1 year')) ?>"
                                       title="Tarih seçin (maksimum 2 yıl geriye, 1 yıl ileriye gidebilirsiniz)">
                                <div class="form-text">Tarih seçin</div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Açıklama</label>
                            <textarea name="aciklama" id="leave_aciklama" class="form-control" rows="3" maxlength="500"
                                      placeholder="Tarih değişikliği için açıklama ekleyin..."><?= htmlspecialchars($leave_record['aciklama'] ?? '') ?></textarea>
                            <div class="form-text">Maksimum 500 karakter. <span id="leave_aciklama_char_count">0</span>/500</div>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary" id="updateButton">
                                <i class="fa-solid fa-save me-2"></i>
                                Tarihleri Güncelle
                            </button>
                            <a href="izin_talep.php" class="btn btn-outline-secondary">
                                <i class="fa-solid fa-arrow-left me-2"></i>
                                Geri Dön
                            </a>
                        </div>
                    </form>
                    
                    <?php if ($is_paid): ?>
                    <div class="alert alert-info mt-3" id="edit_leave_validation" style="display: none;">
                        <div class="d-flex align-items-center">
                            <i class="fa-solid fa-info-circle me-2 text-info"></i>
                            <div>
                                <div class="fw-bold">İzin Politikası Kontrolü (10 Gün Limiti)</div>
                                <div class="small">Mevcut: <span id="current_days" class="fw-bold"><?= $leave_record['toplam_gun'] ?></span> gün |
                                               Yeni: <span id="new_days" class="fw-bold">0</span> gün |
                                               Fark: <span id="days_difference" class="fw-bold">0</span> gün</div>
                                <div id="validation_message" class="small mt-1"></div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($is_paid): ?>
            <script>
                // Real-time validation for edit leave form
                const baslangicInput = document.querySelector('input[name="baslangic"]');
                const bitisInput = document.querySelector('input[name="bitis"]');
                const validationDiv = document.getElementById('edit_leave_validation');
                const currentDaysSpan = document.getElementById('current_days');
                const newDaysSpan = document.getElementById('new_days');
                const daysDifferenceSpan = document.getElementById('days_difference');
                const validationMessageDiv = document.getElementById('validation_message');
                const updateButton = document.getElementById('updateButton');
                
                const currentDays = <?= $leave_record['toplam_gun'] ?>;
                const availableDays = <?= $actual_available ?? 0 ?>;
                
                function validateEditLeave() {
                    const baslangic = baslangicInput.value;
                    const bitis = bitisInput.value;
                    
                    if (baslangic && bitis) {
                        // Use AJAX to get proper calculation with holidays and Saturday deductions
                        fetch(`?action=calculate_leave&start_date=${baslangic}&end_date=${bitis}`)
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    const calculation = data.calculation;
                                    const newDays = calculation.final_days;
                                    const daysDifference = newDays - currentDays;
                                    
                                    currentDaysSpan.textContent = currentDays;
                                    newDaysSpan.textContent = newDays;
                                    daysDifferenceSpan.textContent = daysDifference;
                                    
                                    validationDiv.style.display = 'block';
                                    
                                    // Build detailed message
                                    let messageParts = [];
                                    messageParts.push(`Talep edilen: ${calculation.total_days} gün`);
                                    messageParts.push(`Hesaplanan izin günü: ${calculation.final_days} gün`);
                                    
                                    if (calculation.holiday_days > 0) {
                                        messageParts.push(`Resmi tatiller hariç: ${calculation.holiday_days} gün`);
                                    }
                                    
                                    if (calculation.saturday_deductions > 0) {
                                        messageParts.push(`Cumartesi kesintileri: -${calculation.saturday_deductions} gün`);
                                    }
                                    
                                    if (daysDifference > 0) {
                                        // Days increased - check leave balance policy (10-day threshold)
                                        if (daysDifference > availableDays) {
                                            const shortfall = daysDifference - availableDays;

                                            // Policy: Block if shortfall exceeds 10 days, allow with warning if ≤ 10 days
                                            if (shortfall > 10) {
                                                messageParts.push(`<span class="text-danger">İzin politikası ihlali! Kalan: ${availableDays} gün, Ek talep: ${daysDifference} gün, Eksik: ${shortfall} gün (10 günden fazla - Onaylanamaz)</span>`);
                                                updateButton.disabled = true;
                                                updateButton.innerHTML = '<i class="fa-solid fa-ban me-2"></i>Politika İhlali - Güncellenemez';
                                            } else {
                                                messageParts.push(`<span class="text-warning">Uyarı: Kalan: ${availableDays} gün, Ek talep: ${daysDifference} gün, Eksik: ${shortfall} gün (10 gün ve altında olduğu için onaylanabilir)</span>`);
                                                updateButton.disabled = false;
                                                updateButton.innerHTML = '<i class="fa-solid fa-save me-2"></i>Tarihleri Güncelle';
                                            }
                                        } else {
                                            messageParts.push('<span class="text-success">Yeterli izin günü mevcut</span>');
                                            updateButton.disabled = false;
                                            updateButton.innerHTML = '<i class="fa-solid fa-save me-2"></i>Tarihleri Güncelle';
                                        }
                                    } else {
                                        // Days decreased or same - no balance check needed
                                        messageParts.push('<span class="text-success">Gün sayısı azaldı veya aynı kaldı</span>');
                                        updateButton.disabled = false;
                                        updateButton.innerHTML = '<i class="fa-solid fa-save me-2"></i>Tarihleri Güncelle';
                                    }
                                    
                                    // Display the complete message
                                    validationMessageDiv.innerHTML = messageParts.join(' | ');
                                } else {
                                    validationMessageDiv.innerHTML = '<span class="text-danger">Hesaplama hatası: ' + data.error + '</span>';
                                    updateButton.disabled = true;
                                    updateButton.innerHTML = '<i class="fa-solid fa-exclamation-triangle me-2"></i>Hesaplama Hatası';
                                }
                            })
                            .catch(error => {
                                validationMessageDiv.innerHTML = '<span class="text-danger">Bağlantı hatası: ' + error.message + '</span>';
                                updateButton.disabled = true;
                                updateButton.innerHTML = '<i class="fa-solid fa-exclamation-triangle me-2"></i>Bağlantı Hatası';
                            });
                    } else {
                        validationDiv.style.display = 'none';
                        updateButton.disabled = true;
                        updateButton.innerHTML = '<i class="fa-solid fa-clock me-2"></i>Bekleniyor...';
                        return false;
                    }
                }
                
                // Add event listeners
                baslangicInput.addEventListener('change', validateEditLeave);
                bitisInput.addEventListener('change', validateEditLeave);
                
                // Initial validation
                validateEditLeave();
            </script>
            <?php endif; ?>
            <?php else: ?>
            <div class="card border-danger">
                <div class="card-header bg-danger text-light">
                    <h2 class="mb-0">
                        <i class="fa-solid fa-exclamation-triangle me-2"></i>
                        İzin Kaydı Bulunamadı
                    </h2>
                </div>
                <div class="card-body text-center">
                    <p class="mb-4">Düzenlemek istediğiniz izin kaydı bulunamadı.</p>
                    <a href="izin_talep.php" class="btn btn-primary">
                        <i class="fa-solid fa-arrow-left me-2"></i>
                        Geri Dön
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
        <?php elseif ($action === 'remove_izin' && $personel): ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">İzin Günlerini Sıfırlama Onayı</h2>
                </div>
                <div class="card-body">
                    <h3 class="mb-3">Onay Gerekli</h3>
                    <p class="mb-3">
                        <strong><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></strong> adlı personelin izin günlerini sıfırlamak istediğinize emin misiniz?
                    </p>
                    <p class="text-muted mb-4">
                        <em>Bu işlem sadece izin günlerini 0 yapar. Personel kayıtlardan silinmez!</em>
                    </p>
                    
                    <form method="post">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-outline-dark">
                                <i class="fa-solid fa-undo me-2"></i>
                                Evet, İzin Günlerini Sıfırla
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
        <?php elseif ($personel): ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">İzin Bilgileri</h2>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h3 class="mb-3">Personel Bilgileri</h3>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Personel:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></span>
                            </div>
                            <div class="col-md-6 mb-2">
                                <span class="fw-bold">Departman:</span>
                                <span class="ms-2"><?= htmlspecialchars($personel['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <h3 class="mb-3">İzin Durumu</h3>
                        <div class="d-flex align-items-center">
                            <span class="h2 text-primary me-2"><?= (int)$personel['izin_gunleri'] ?></span>
                            <span class="text-muted">gün</span>
                            <?php if ($personel['izin_gunleri'] > 0): ?>
                                <span class="badge bg-success ms-3">
                                    <i class="fa-solid fa-check-circle me-1"></i>
                                    İzinli
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary ms-3">
                                    <i class="fa-solid fa-times-circle me-1"></i>
                                    İzinsiz
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
        <?php else: ?>
            <div class="card border-primary">
                <div class="card-header bg-primary text-light">
                    <h2 class="mb-0">
                        <i class="fa-solid fa-exclamation-triangle me-2"></i>
                        Kayıt Bulunamadı
                    </h2>
                </div>
                <div class="card-body text-center">
                    <p class="mb-4">Aradığınız personel kaydı bulunamadı.</p>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Permission Info Modal -->
    <div id="permissionModal" class="modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-dark text-light">
                    <h5 class="modal-title">İzin Bilgileri</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="permissionContent">
                    <!-- Permission content will be loaded here -->
                </div>
            </div>
        </div>
    </div>
<?php
$body_content = ob_get_clean();

debug_log_izin_detail("Body content generated", [
    'body_content_length' => strlen($body_content),
    'body_content_type' => gettype($body_content)
]);

debug_log_izin_detail("About to call render_html_structure", [
    'title' => 'İzin Detay - ERP HR',
    'body_content_length' => strlen($body_content)
]);

try {
    render_html_structure('İzin Detay - ERP HR', $body_content);
    debug_log_izin_detail("render_html_structure called successfully", [
        'function_call_success' => true
    ]);
} catch (Exception $e) {
    debug_log_izin_detail("Error calling render_html_structure", [
        'error' => $e->getMessage(),
        'error_type' => get_class($e),
        'error_file' => $e->getFile(),
        'error_line' => $e->getLine()
    ]);
    
    // Fallback output
    echo "<!DOCTYPE html><html><head><title>İzin Detay - ERP HR</title></head><body>";
    echo "<h1>İzin Detay</h1>";
    echo "<p>Hata: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Dosya: " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p>Satır: " . htmlspecialchars($e->getLine()) . "</p>";
    echo "<p><a href='izinler.php'>Geri Dön</a></p>";
    echo "</body></html>";
    exit;
}

// Log script completion
debug_log_izin_detail("=== IZIN_DETAIL.PHP SCRIPT COMPLETED SUCCESSFULLY ===", [
    'action' => $action,
    'personel_id' => $id,
    'personel_found' => $personel !== null,
    'active_izin_found' => $active_izin !== null,
    'message' => $message,
    'execution_time' => microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']
]);
?>

<script>
// Input validation and character counting
document.addEventListener('DOMContentLoaded', function() {
    // Character counting for textareas
    function setupCharCount(textareaId, counterId, maxLength) {
        const textarea = document.getElementById(textareaId);
        const counter = document.getElementById(counterId);

        if (textarea && counter) {
            // Initialize counter
            counter.textContent = textarea.value.length;

            // Update counter on input
            textarea.addEventListener('input', function() {
                const length = this.value.length;
                counter.textContent = length;

                // Visual feedback
                if (length > maxLength * 0.9) {
                    counter.style.color = 'red';
                } else if (length > maxLength * 0.8) {
                    counter.style.color = 'orange';
                } else {
                    counter.style.color = 'inherit';
                }

                // Prevent input beyond max length
                if (length > maxLength) {
                    this.value = this.value.substring(0, maxLength);
                    counter.textContent = maxLength;
                }
            });
        }
    }

    // Setup character counting for all textareas
    setupCharCount('aciklama', 'aciklama_char_count', 500);
    setupCharCount('edit_aciklama', 'edit_aciklama_char_count', 500);
    setupCharCount('leave_aciklama', 'leave_aciklama_char_count', 500);

    // Number input validation
    const numberInputs = document.querySelectorAll('input[type="number"]');
    numberInputs.forEach(function(input) {
        input.addEventListener('input', function() {
            const value = parseInt(this.value);
            const min = parseInt(this.getAttribute('min')) || 0;
            const max = parseInt(this.getAttribute('max')) || 365;

            if (value < min) {
                this.value = min;
            } else if (value > max) {
                this.value = max;
            }
        });

        input.addEventListener('blur', function() {
            if (this.value === '' || isNaN(this.value)) {
                this.value = this.getAttribute('min') || 0;
            }
        });
    });

    // Date validation - only for non-pending requests
    const dateInputs = document.querySelectorAll('input[type="date"]');
    const isPendingRequest = <?= $is_pending ? 'true' : 'false' ?>;
    
    dateInputs.forEach(function(input) {
        input.addEventListener('change', function() {
            const selectedDate = new Date(this.value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            const twoYearsAgo = new Date();
            twoYearsAgo.setFullYear(twoYearsAgo.getFullYear() - 2);

            // Only block future dates if this is NOT a pending request
            if (!isPendingRequest && selectedDate > today) {
                alert('Gelecekteki tarih seçemezsiniz!');
                this.value = '';
            } else if (selectedDate < twoYearsAgo) {
                alert('Çok eski bir tarih seçtiniz (maksimum 2 yıl geriye gidebilirsiniz)!');
                this.value = '';
            }
        });
    });

    // Form validation before submission
    const forms = document.querySelectorAll('form');
    forms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            const requiredInputs = form.querySelectorAll('input[required], select[required], textarea[required]');
            let isValid = true;
            let errorMessages = [];

            requiredInputs.forEach(function(input) {
                if (!input.value.trim()) {
                    isValid = false;
                    const label = form.querySelector(`label[for="${input.name}"]`) ||
                                input.previousElementSibling;
                    const fieldName = label ? label.textContent : input.name;
                    errorMessages.push(`${fieldName} alanı zorunludur.`);
                }
            });

            // Check number ranges
            const numberInputs = form.querySelectorAll('input[type="number"]');
            numberInputs.forEach(function(input) {
                const value = parseInt(input.value);
                const min = parseInt(input.getAttribute('min')) || 0;
                const max = parseInt(input.getAttribute('max')) || 365;

                if (value < min || value > max) {
                    isValid = false;
                    errorMessages.push(`${input.name} değeri ${min}-${max} arasında olmalıdır.`);
                }
            });

            // Check textarea lengths
            const textareas = form.querySelectorAll('textarea[maxlength]');
            textareas.forEach(function(textarea) {
                const maxLength = parseInt(textarea.getAttribute('maxlength'));
                if (textarea.value.length > maxLength) {
                    isValid = false;
                    errorMessages.push(`Açıklama alanı ${maxLength} karakterden uzun olamaz.`);
                }
            });

            if (!isValid) {
                e.preventDefault();
                alert('Lütfen formu düzgün doldurun:\n\n' + errorMessages.join('\n'));
                return false;
            }

            // Show loading state
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>İşleniyor...';
            }

            return true;
        });
    });

    // Initialize character counts on page load
    const textareas = document.querySelectorAll('textarea');
    textareas.forEach(function(textarea) {
        const event = new Event('input');
        textarea.dispatchEvent(event);
    });
});
</script> 