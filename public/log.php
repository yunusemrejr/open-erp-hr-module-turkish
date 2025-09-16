<?php
/**
 * YUNUS ERP HR System - Log Management with Advanced Filtering
 * Uses global authentication system with reliable session checking
 */

// Start session
session_start();
require_once __DIR__ . '/../includes/Config.php';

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
    error_log("Log access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to global auth
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if user has log permissions
if (!in_array('view_logs_page_in_full_hr', $permissions) && !in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo "<div class='alert alert-danger'>";
    echo "<h3>Erişim Reddedildi</h3>";
    echo "<p>Log sayfasını görüntüleme izniniz bulunmamaktadır.</p>";
    echo "<p>Gerekli izin: <strong>view_logs_page_in_full_hr</strong></p>";
    echo "</div>";
    exit;
}

    // Check specific log permissions
    $can_delete = in_array('delete_others_logs_hr', $permissions) || in_array('Administrator', $permissions);
    $can_export = in_array('view_logs_page_in_full_hr', $permissions) || in_array('Administrator', $permissions);
    $can_view_audit = in_array('view_logs_page_in_full_hr', $permissions) || in_array('Administrator', $permissions);
    $can_configure = in_array('view_logs_page_in_full_hr', $permissions) || in_array('Administrator', $permissions);
    $can_archive = in_array('view_logs_page_in_full_hr', $permissions) || in_array('Administrator', $permissions);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

// Input validation and sanitization functions
function sanitizeString($input, $maxLength = 255) {
    if (!is_string($input)) {
        return '';
    }
    $input = trim($input);
    $input = substr($input, 0, $maxLength);
    return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
}

function sanitizeDate($input) {
    if (empty($input)) {
        return '';
    }

    // Validate date format (YYYY-MM-DD)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
        return '';
    }

    // Validate date is not in future
    $inputDate = strtotime($input);
    $today = strtotime(date('Y-m-d'));

    if ($inputDate === false || $inputDate > $today) {
        return '';
    }

    return $input;
}

function sanitizeNumeric($input, $min = 1, $max = PHP_INT_MAX) {
    $input = filter_var($input, FILTER_SANITIZE_NUMBER_INT);
    $input = (int)$input;

    if ($input < $min || $input > $max) {
        return null;
    }

    return $input;
}

function sanitizeSelectValue($input, $allowedValues = []) {
    if (!is_string($input)) {
        return '';
    }

    $input = trim($input);

    if (empty($allowedValues)) {
        return sanitizeString($input, 100);
    }

    return in_array($input, $allowedValues) ? $input : '';
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Permission check functions - Session-based (no database queries)
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_' . $module . '_hr';
    return in_array($permission, $permissions) || in_array('Administrator', $permissions);
}

function is_system_admin() {
    global $permissions;
    return in_array('Administrator', $permissions) || in_array('system_administrator', $permissions);
}

// Handle delete action with enhanced validation
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && $can_delete) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $message = '<div class="alert alert-danger">Güvenlik hatası: Geçersiz istek.</div>';
    } else {
        // Validate and sanitize log_id
        $log_id = sanitizeNumeric($_POST['log_id'], 1, 999999999);

        if ($log_id === null) {
            $message = '<div class="alert alert-danger">Hata: Geçersiz log ID.</div>';
        } else {
            try {
                // Verify the log exists and capture data for logging before deletion
                $check_stmt = $pdo->prepare('SELECT * FROM user_audit_log WHERE id = ?');
                $check_stmt->execute([$log_id]);
                $oldLogData = $check_stmt->fetch();

                if ($oldLogData) {
                    $stmt = $pdo->prepare('DELETE FROM user_audit_log WHERE id = ?');
                    $stmt->execute([$log_id]);
                    $message = '<div class="alert alert-success">Log kaydı başarıyla silindi.</div>';

                    // Log form action for log deletion
                    try {
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'deleted_log_id' => $log_id,
                            'deleted_log_action' => $oldLogData['action'] ?? 'unknown',
                            'deleted_log_table' => $oldLogData['table_name'] ?? 'unknown',
                            'deleted_log_user' => $oldLogData['user_id'] ?? 'unknown'
                        ];

                        $formLogger->logDelete(
                            'log.php',
                            'user_audit_log',
                            $log_id,
                            $oldLogData,
                            $additionalData
                        );
                    } catch (Exception $e) {
                        error_log("Log deletion logging failed: " . $e->getMessage());
                    }
                } else {
                    $message = '<div class="alert alert-danger">Hata: Log kaydı bulunamadı.</div>';
                }
            } catch (Exception $e) {
                $message = '<div class="alert alert-danger">Hata: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        }
    }
}

// Process and validate filter parameters
$date_from = sanitizeDate($_GET['date_from'] ?? '');
$date_to = sanitizeDate($_GET['date_to'] ?? '');
$action_type = sanitizeString($_GET['action_type'] ?? '', 100);
$username = sanitizeString($_GET['username'] ?? '', 255);
$sort_by = sanitizeSelectValue($_GET['sort_by'] ?? 'created_at', ['created_at', 'action', 'user_id', 'table_name', 'id']);
$sort_order = sanitizeSelectValue($_GET['sort_order'] ?? 'DESC', ['ASC', 'DESC']);
$quick_filter = sanitizeSelectValue($_GET['quick_filter'] ?? '', [
    'today', 'yesterday', 'last_7_days', 'last_30_days',
    'current_week', 'previous_week', 'current_month', 'previous_month'
]);

// Debug: Show what filter parameters we received
if (is_system_admin()) {
    echo "<!-- DEBUG: Received filters - date_from: '$date_from', date_to: '$date_to', action_type: '$action_type', username: '$username' -->\n";
}

// Apply quick filters
if ($quick_filter) {
    switch ($quick_filter) {
        case 'today':
            $date_from = date('Y-m-d');
            $date_to = date('Y-m-d');
            break;
        case 'yesterday':
            $date_from = date('Y-m-d', strtotime('-1 day'));
            $date_to = date('Y-m-d', strtotime('-1 day'));
            break;
        case 'last_7_days':
            $date_from = date('Y-m-d', strtotime('-7 days'));
            $date_to = date('Y-m-d');
            break;
        case 'last_30_days':
            $date_from = date('Y-m-d', strtotime('-30 days'));
            $date_to = date('Y-m-d');
            break;
        case 'current_week':
            $date_from = date('Y-m-d', strtotime('monday this week'));
            $date_to = date('Y-m-d', strtotime('sunday this week'));
            break;
        case 'previous_week':
            $date_from = date('Y-m-d', strtotime('monday last week'));
            $date_to = date('Y-m-d', strtotime('sunday last week'));
            break;
        case 'current_month':
            $date_from = date('Y-m-d', strtotime('first day of this month'));
            $date_to = date('Y-m-d', strtotime('last day of this month'));
            break;
        case 'previous_month':
            $date_from = date('Y-m-d', strtotime('first day of last month'));
            $date_to = date('Y-m-d', strtotime('last day of last month'));
            break;
    }
    
    // Debug: Show quick filter results
    if (is_system_admin()) {
        echo "<!-- DEBUG: Quick filter '$quick_filter' set date_from: '$date_from', date_to: '$date_to' -->\n";
    }
}

// Build WHERE clause
$where_conditions = [];
$params = [];

// Apply date filters
if ($date_from) {
    $where_conditions[] = "DATE(created_at) >= ?";
    $params[] = $date_from;
    
    // Debug: Show date from condition
    if (is_system_admin()) {
        echo "<!-- DEBUG: Added date_from condition: DATE(created_at) >= '$date_from' -->\n";
    }
}

if ($date_to) {
    $where_conditions[] = "DATE(created_at) <= ?";
    $params[] = $date_to;
    
    // Debug: Show date to condition
    if (is_system_admin()) {
        echo "<!-- DEBUG: Added date_to condition: DATE(created_at) <= '$date_to' -->\n";
    }
}

if ($action_type) {
    $where_conditions[] = "action = ?";
    $params[] = $action_type;
}

if ($username) {
    // Try to find the user ID for filtering by checking multiple approaches
    $user_id_for_filter = null;
    
    // First, try to find logs that actually exist for this username
    // This is the most reliable approach - find what user_id has logs for this username
    $username_logs_sql = "SELECT DISTINCT ual.user_id, COUNT(*) as log_count 
                          FROM user_audit_log ual 
                          INNER JOIN kullanici k ON k.kullanici_id = ual.user_id 
                          WHERE k.kullanici_adi = ? 
                          GROUP BY ual.user_id
                          ORDER BY log_count DESC
                          LIMIT 1";
    $username_logs_stmt = $pdo->prepare($username_logs_sql);
    $username_logs_stmt->execute([$username]);
    $username_logs_data = $username_logs_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($username_logs_data && $username_logs_data['user_id']) {
        // Found user ID that actually has logs for this username
        $user_id_for_filter = $username_logs_data['user_id'];
        
        if (is_system_admin()) {
            echo "<!-- DEBUG: Found user_id $user_id_for_filter with " . $username_logs_data['log_count'] . " logs for username '$username' via kullanici table -->\n";
        }
    } else {
        // If no logs found via kullanici table, try personnel table
        // This handles the case where logs use personelid instead of kullanici_id
        $personnel_logs_sql = "SELECT DISTINCT ual.user_id, COUNT(*) as log_count 
                               FROM user_audit_log ual 
                               INNER JOIN personel p ON p.personelid = ual.user_id 
                               WHERE CONCAT(p.ad, ' ', p.soyad) = ? 
                               GROUP BY ual.user_id
                               ORDER BY log_count DESC
                               LIMIT 1";
        $personnel_logs_stmt = $pdo->prepare($personnel_logs_sql);
        $personnel_logs_stmt->execute([$username]);
        $personnel_logs_data = $personnel_logs_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($personnel_logs_data && $personnel_logs_data['user_id']) {
            $user_id_for_filter = $personnel_logs_data['user_id'];
            
            if (is_system_admin()) {
                echo "<!-- DEBUG: Found user_id $user_id_for_filter with " . $personnel_logs_data['log_count'] . " logs for username '$username' via personel table -->\n";
            }
        } else {
            // If still no logs found, try the traditional lookup approach
            // First try exact match with kullanici_adi
            $user_lookup_stmt = $pdo->prepare("SELECT kullanici_id FROM kullanici WHERE kullanici_adi = ?");
            $user_lookup_stmt->execute([$username]);
            $user_id_for_filter = $user_lookup_stmt->fetchColumn();
            
            // If not found, try with different ID fields
            if (!$user_id_for_filter) {
                $user_lookup_stmt2 = $pdo->prepare("SELECT id, user_id, personel_id FROM kullanici WHERE kullanici_adi = ?");
                $user_lookup_stmt2->execute([$username]);
                $alt_user_data = $user_lookup_stmt2->fetch(PDO::FETCH_ASSOC);
                
                if ($alt_user_data) {
                    $user_id_for_filter = $alt_user_data['id'] ?? $alt_user_data['user_id'] ?? $alt_user_data['personel_id'];
                }
            }
            
            // If still not found, try personnel table with exact match
            if (!$user_id_for_filter) {
                $personnel_lookup_stmt = $pdo->prepare("SELECT personelid FROM personel WHERE CONCAT(ad, ' ', soyad) = ?");
                $personnel_lookup_stmt->execute([$username]);
                $user_id_for_filter = $personnel_lookup_stmt->fetchColumn();
            }
            
            // If still not found, try partial matches in personnel table
            if (!$user_id_for_filter) {
                $personnel_partial_stmt = $pdo->prepare("SELECT personelid FROM personel WHERE ad LIKE ? OR soyad LIKE ? OR CONCAT(ad, ' ', soyad) LIKE ?");
                $search_term = "%$username%";
                $personnel_partial_stmt->execute([$search_term, $search_term, $search_term]);
                $user_id_for_filter = $personnel_partial_stmt->fetchColumn();
            }
            
            // If still not found, try partial matches in kullanici table
            if (!$user_id_for_filter) {
                $kullanici_partial_stmt = $pdo->prepare("SELECT kullanici_id FROM kullanici WHERE kullanici_adi LIKE ?");
                $search_term = "%$username%";
                $kullanici_partial_stmt->execute([$search_term]);
                $user_id_for_filter = $kullanici_partial_stmt->fetchColumn();
            }
        }
    }
    
    if ($user_id_for_filter) {
        $where_conditions[] = "user_id = ?";
        $params[] = $user_id_for_filter;
        
        // Debug: Show what user ID we found for filtering
        if (is_system_admin()) {
            echo "<!-- DEBUG: Username filter '$username' resolved to user_id: $user_id_for_filter -->\n";
        }
    } else {
        // If we can't find the user, add a condition that will return no results
        $where_conditions[] = "1 = 0"; // This will always be false
        
        // Debug: Show that no user was found
        if (is_system_admin()) {
            echo "<!-- DEBUG: Username filter '$username' could not be resolved to any user_id -->\n";
        }
    }
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Validate sort parameters and set intelligent defaults
$allowed_sort_fields = ['created_at', 'action', 'user_id', 'table_name', 'id'];
$allowed_sort_orders = ['ASC', 'DESC'];

if (!in_array($sort_by, $allowed_sort_fields)) {
    $sort_by = 'created_at';
}

if (!in_array(strtoupper($sort_order), $allowed_sort_orders)) {
    $sort_order = 'DESC';
}

// Set intelligent default sort order based on field
if (!isset($_GET['sort_order'])) {
    switch ($sort_by) {
        case 'created_at':
            $sort_order = 'DESC'; // Newest first for dates
            break;
        case 'action':
            $sort_order = 'ASC'; // Alphabetical for text
            break;
        case 'user_id':
            $sort_order = 'ASC'; // Ascending for IDs
            break;
        case 'table_name':
            $sort_order = 'ASC'; // Alphabetical for text
            break;
        case 'id':
            $sort_order = 'DESC'; // Newest first for log IDs
            break;
        default:
            $sort_order = 'DESC';
    }
}

// Get sort field display names and descriptions
$sort_field_info = [
    'created_at' => [
        'name' => 'Tarih',
        'desc_asc' => 'Eski → Yeni',
        'desc_desc' => 'Yeni → Eski'
    ],
    'action' => [
        'name' => 'İşlem Türü',
        'desc_asc' => 'A → Z',
        'desc_desc' => 'Z → A'
    ],
    'user_id' => [
        'name' => 'Kullanıcı ID',
        'desc_asc' => 'Küçük → Büyük',
        'desc_desc' => 'Büyük → Küçük'
    ],
    'table_name' => [
        'name' => 'Tablo Adı',
        'desc_asc' => 'A → Z',
        'desc_desc' => 'Z → A'
    ],
    'id' => [
        'name' => 'Log ID',
        'desc_asc' => 'Eski → Yeni',
        'desc_desc' => 'Yeni → Eski'
    ]
];

// Fetch logs with filters
try {
    // Get filtered total count
    $count_sql = "SELECT COUNT(*) as total FROM user_audit_log $where_clause";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_filtered_logs = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get actual total counts for KPIs
    $stmt = $pdo->query('SELECT COUNT(*) as total FROM user_audit_log');
    $total_logs = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $stmt = $pdo->query('SELECT COUNT(*) as recent FROM user_audit_log WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)');
    $recent_logs = $stmt->fetch(PDO::FETCH_ASSOC)['recent'];
    
    // Fetch filtered logs (limit 100) with proper field mapping
    $sql = "SELECT id, user_id, action as islem, table_name, record_id, ip_address, old_values, new_values, created_at as tarih 
            FROM user_audit_log 
            $where_clause 
            ORDER BY $sort_by $sort_order, id DESC 
            LIMIT 100";
    
    // Debug: Show the final SQL query and parameters
    if (is_system_admin()) {
        echo "<!-- DEBUG: Final SQL: $sql -->\n";
        echo "<!-- DEBUG: Parameters: " . json_encode($params) . " -->\n";
        echo "<!-- DEBUG: Where conditions: " . json_encode($where_conditions) . " -->\n";
        
        // Test: Check if there are any logs at all for the date range (without user filter)
        if ($date_from || $date_to) {
            $date_test_conditions = [];
            $date_test_params = [];
            
            if ($date_from) {
                $date_test_conditions[] = "DATE(created_at) >= ?";
                $date_test_params[] = $date_from;
            }
            if ($date_to) {
                $date_test_conditions[] = "DATE(created_at) <= ?";
                $date_test_params[] = $date_to;
            }
            
            $date_test_sql = "SELECT COUNT(*) as total FROM user_audit_log WHERE " . implode(' AND ', $date_test_conditions);
            $date_test_stmt = $pdo->prepare($date_test_sql);
            $date_test_stmt->execute($date_test_params);
            $date_test_count = $date_test_stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            echo "<!-- DEBUG: Date-only test query: $date_test_sql -->\n";
            echo "<!-- DEBUG: Date-only test parameters: " . json_encode($date_test_params) . " -->\n";
            echo "<!-- DEBUG: Date-only test result: $date_test_count logs found -->\n";
            
            // Also show what user IDs actually exist in the logs for this date range
            $user_ids_sql = "SELECT DISTINCT user_id, COUNT(*) as log_count FROM user_audit_log WHERE " . implode(' AND ', $date_test_conditions) . " GROUP BY user_id ORDER BY log_count DESC LIMIT 10";
            $user_ids_stmt = $pdo->prepare($user_ids_sql);
            $user_ids_stmt->execute($date_test_params);
            $user_ids_data = $user_ids_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "<!-- DEBUG: User IDs in logs for date range: " . json_encode($user_ids_data) . " -->\n";
            
            // Try to resolve these user IDs to names
            if (!empty($user_ids_data)) {
                $resolved_users = [];
                foreach ($user_ids_data as $user_log) {
                    $log_user_id = $user_log['user_id'];
                    $log_count = $user_log['log_count'];
                    
                    // Try to get username for this user ID
                    $username_lookup = null;
                    
                    // Try kullanici table
                    $kullanici_stmt = $pdo->prepare("SELECT kullanici_adi FROM kullanici WHERE kullanici_id = ?");
                    $kullanici_stmt->execute([$log_user_id]);
                    $username_lookup = $kullanici_stmt->fetchColumn();
                    
                    // If not found, try personnel table
                    if (!$username_lookup) {
                        $personnel_stmt = $pdo->prepare("SELECT CONCAT(ad, ' ', soyad) as full_name FROM personel WHERE personelid = ?");
                        $personnel_stmt->execute([$log_user_id]);
                        $username_lookup = $personnel_stmt->fetchColumn();
                    }
                    
                    $resolved_users[] = [
                        'user_id' => $log_user_id,
                        'log_count' => $log_count,
                        'username' => $username_lookup ?: "Unknown User #$log_user_id"
                    ];
                }
                
                echo "<!-- DEBUG: Resolved usernames for user IDs in logs: " . json_encode($resolved_users) . " -->\n";
            }
        }
        
        // Test: Check if the specific user has any logs for the date range
        if ($username && ($date_from || $date_to)) {
            $user_date_test_conditions = ["user_id = ?"];
            $user_date_test_params = [$user_id_for_filter ?? 0];
            
            if ($date_from) {
                $user_date_test_conditions[] = "DATE(created_at) >= ?";
                $user_date_test_params[] = $date_from;
            }
            if ($date_to) {
                $user_date_test_conditions[] = "DATE(created_at) <= ?";
                $user_date_test_params[] = $date_to;
            }
            
            $user_date_test_sql = "SELECT COUNT(*) as total FROM user_audit_log WHERE " . implode(' AND ', $user_date_test_conditions);
            $user_date_test_stmt = $pdo->prepare($user_date_test_sql);
            $user_date_test_stmt->execute($user_date_test_params);
            $user_date_test_count = $user_date_test_stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            echo "<!-- DEBUG: User+Date test query: $user_date_test_sql -->\n";
            echo "<!-- DEBUG: User+Date test parameters: " . json_encode($user_date_test_params) . " -->\n";
            echo "<!-- DEBUG: User+Date test result: $user_date_test_count logs found for user_id " . ($user_id_for_filter ?? 'NULL') . " -->\n";
            
            // Test: Check if this user has ANY logs at all (without date filter)
            $user_all_logs_sql = "SELECT COUNT(*) as total FROM user_audit_log WHERE user_id = ?";
            $user_all_logs_stmt = $pdo->prepare($user_all_logs_sql);
            $user_all_logs_stmt->execute([$user_id_for_filter ?? 0]);
            $user_all_logs_count = $user_all_logs_stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            echo "<!-- DEBUG: User all-time logs: $user_all_logs_count logs found for user_id " . ($user_id_for_filter ?? 'NULL') . " -->\n";
            
            // Test: Check what user IDs this username might actually have in logs
            $username_logs_sql = "SELECT DISTINCT ual.user_id, COUNT(*) as log_count 
                                 FROM user_audit_log ual 
                                 INNER JOIN kullanici k ON k.kullanici_id = ual.user_id 
                                 WHERE k.kullanici_adi = ? 
                                 GROUP BY ual.user_id";
            $username_logs_stmt = $pdo->prepare($username_logs_sql);
            $username_logs_stmt->execute([$username]);
            $username_logs_data = $username_logs_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "<!-- DEBUG: Username '$username' has logs with user IDs: " . json_encode($username_logs_data) . " -->\n";
        }
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unique action types for filter dropdown
    $action_types_stmt = $pdo->query("SELECT DISTINCT action FROM user_audit_log WHERE action IS NOT NULL ORDER BY action");
    $action_types = $action_types_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get unique usernames for filter dropdown
    $usernames_stmt = $pdo->query("
        SELECT DISTINCT k.kullanici_adi, k.kullanici_id
        FROM kullanici k 
        INNER JOIN user_audit_log ual ON k.kullanici_id = ual.user_id 
        WHERE k.kullanici_adi IS NOT NULL AND k.kullanici_adi != ''
        ORDER BY k.kullanici_adi
    ");
    $usernames_data = $usernames_stmt->fetchAll(PDO::FETCH_ASSOC);
    $usernames = array_column($usernames_data, 'kullanici_adi');
    
    // Create a user ID to name mapping for faster lookups
    $user_id_to_name = [];
    foreach ($usernames_data as $user_data) {
        $user_id_to_name[$user_data['kullanici_id']] = $user_data['kullanici_adi'];
    }
    
    // Also try to get usernames from alternative approaches
    try {
        // Try to get usernames from kullanici table with different ID fields
        $alt_usernames_stmt = $pdo->query("
            SELECT DISTINCT k.kullanici_adi, k.id, k.user_id, k.personel_id
            FROM kullanici k 
            WHERE k.kullanici_adi IS NOT NULL AND k.kullanici_adi != ''
        ");
        $alt_usernames = $alt_usernames_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($alt_usernames as $alt_user) {
            // Map all possible ID fields to the username
            if ($alt_user['id'] && !isset($user_id_to_name[$alt_user['id']])) {
                $user_id_to_name[$alt_user['id']] = $alt_user['kullanici_adi'];
            }
            if ($alt_user['user_id'] && !isset($user_id_to_name[$alt_user['user_id']])) {
                $user_id_to_name[$alt_user['user_id']] = $alt_user['kullanici_adi'];
            }
            if ($alt_user['personel_id'] && !isset($user_id_to_name[$alt_user['personel_id']])) {
                $user_id_to_name[$alt_user['personel_id']] = $alt_user['kullanici_adi'];
            }
        }
        
        // Also try to get personnel names
        $personnel_stmt = $pdo->query("
            SELECT DISTINCT personelid, CONCAT(ad, ' ', soyad) as full_name
            FROM personel 
            WHERE ad IS NOT NULL AND soyad IS NOT NULL
        ");
        $personnel_names = $personnel_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($personnel_names as $personnel) {
            if (!isset($user_id_to_name[$personnel['personelid']])) {
                $user_id_to_name[$personnel['personelid']] = $personnel['full_name'];
            }
        }
        
    } catch (Exception $e) {
        // If alternative queries fail, continue with what we have
        error_log("Alternative username fetching failed: " . $e->getMessage());
    }
    
    // Also try to get usernames directly from the audit log if they exist
    $direct_usernames_stmt = $pdo->query("
        SELECT DISTINCT user_id, 
               CASE 
                   WHEN user_id IS NULL THEN 'Sistem'
                   WHEN user_id = 0 THEN 'Sistem'
                   ELSE NULL
               END as display_name
        FROM user_audit_log 
        WHERE user_id IS NOT NULL
        ORDER BY user_id
    ");
    $direct_usernames = $direct_usernames_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Merge direct usernames with our mapping (only for system users)
    foreach ($direct_usernames as $direct_user) {
        if ($direct_user['display_name'] && !isset($user_id_to_name[$direct_user['user_id']])) {
            $user_id_to_name[$direct_user['user_id']] = $direct_user['display_name'];
        }
    }
    
    // Get ALL available usernames for the dropdown (not just those with logs)
    try {
        $all_usernames_stmt = $pdo->query("
            SELECT DISTINCT k.kullanici_adi
            FROM kullanici k 
            WHERE k.kullanici_adi IS NOT NULL AND k.kullanici_adi != ''
            ORDER BY k.kullanici_adi
        ");
        $all_usernames = $all_usernames_stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Merge with existing usernames and remove duplicates
        $usernames = array_unique(array_merge($usernames, $all_usernames));
        sort($usernames);
        
    } catch (Exception $e) {
        // If this fails, keep the existing usernames
        error_log("All usernames fetching failed: " . $e->getMessage());
    }
    
    // Add user details to logs
    foreach ($logs as &$log) {
        if ($log['user_id']) {
            
            // First try to get from our pre-fetched mapping
            if (isset($user_id_to_name[$log['user_id']])) {
                $log['kullanici_adi'] = $user_id_to_name[$log['user_id']];
            }
            // Use session user data if it matches the log user ID
            elseif ($log['user_id'] == $employee_id) {
                $log['kullanici_adi'] = $user['kullanici_adi'] ?? 'Kullanıcı';
            } else {
                // For other users, try to get from session first if available
                $username_found = false;
                
                // Try to get from session user data if we have access to it
                if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                    foreach ($_SESSION['user'] as $session_user) {
                        if (is_array($session_user) && isset($session_user['kullanici_id']) && $session_user['kullanici_id'] == $log['user_id']) {
                            if (!empty($session_user['kullanici_adi'])) {
                                $log['kullanici_adi'] = $session_user['kullanici_adi'];
                                $user_id_to_name[$log['user_id']] = $session_user['kullanici_adi'];
                                $username_found = true;
                                break;
                            }
                        }
                    }
                }
                
                // If not found in session, try database approaches
                if (!$username_found) {
                    try {
                        // Approach 1: Try kullanici table with kullanici_id
                        $user_stmt = $pdo->prepare("SELECT kullanici_adi FROM kullanici WHERE kullanici_id = ?");
                        $user_stmt->execute([$log['user_id']]);
                        $fetched_name = $user_stmt->fetchColumn();
                        if ($fetched_name && $fetched_name !== '') {
                            $log['kullanici_adi'] = $fetched_name;
                            $user_id_to_name[$log['user_id']] = $fetched_name;
                            $username_found = true;
                        }
                        
                        // Approach 2: If not found, try kullanici table with other possible ID fields
                        if (!$username_found) {
                            $user_stmt2 = $pdo->prepare("SELECT kullanici_adi FROM kullanici WHERE id = ? OR user_id = ? OR personel_id = ?");
                            $user_stmt2->execute([$log['user_id'], $log['user_id'], $log['user_id']]);
                            $fetched_name2 = $user_stmt2->fetchColumn();
                            if ($fetched_name2 && $fetched_name2 !== '') {
                                $log['kullanici_adi'] = $fetched_name2;
                                $user_id_to_name[$log['user_id']] = $fetched_name2;
                                $username_found = true;
                            }
                        }
                        
                        // Approach 3: Try personel table if it might be a personnel ID
                        if (!$username_found) {
                            $personel_stmt = $pdo->prepare("SELECT CONCAT(ad, ' ', soyad) as full_name FROM personel WHERE personelid = ?");
                            $personel_stmt->execute([$log['user_id']]);
                            $fetched_personel = $personel_stmt->fetchColumn();
                            if ($fetched_personel && $fetched_personel !== '') {
                                $log['kullanici_adi'] = $fetched_personel;
                                $user_id_to_name[$log['user_id']] = $fetched_personel;
                                $username_found = true;
                            }
                        }
                        
                        // If still no name found, show a more descriptive fallback
                        if (!$username_found) {
                            $log['kullanici_adi'] = 'Bilinmeyen Kullanıcı (ID: ' . $log['user_id'] . ')';
                        }
                        
                    } catch (Exception $e) {
                        $log['kullanici_adi'] = 'Bilinmeyen Kullanıcı (ID: ' . $log['user_id'] . ')';
                    }
                }
            }
        } else {
            $log['kullanici_adi'] = 'Sistem';
        }
        
        // Build richer detail from stored JSON (old/new values) and context
        $details = [];
        $nv = [];
        $ov = [];
        if (!empty($log['new_values'])) {
            $decoded = json_decode($log['new_values'], true);
            if (is_array($decoded)) { $nv = $decoded; }
        }
        if (!empty($log['old_values'])) {
            $decoded = json_decode($log['old_values'], true);
            if (is_array($decoded)) { $ov = $decoded; }
        }
        $d = $nv['details'] ?? $ov['details'] ?? null;

        // Special handling for leave-related operations
        if (preg_match('/LEAVE|izin/i', $log['islem'])) {
            $leave_data = $nv ?: $ov;
            if (!empty($leave_data)) {
                if (isset($leave_data['izin_id'])) {
                    $details[] = 'İzin ID: ' . $leave_data['izin_id'];
                }
                if (isset($leave_data['personel_adi'])) {
                    $details[] = 'Personel: ' . $leave_data['personel_adi'];
                }
                if (isset($leave_data['izin_tipi'])) {
                    $details[] = 'İzin Tipi: ' . $leave_data['izin_tipi'];
                }
                if (isset($leave_data['baslangic']) && isset($leave_data['bitis'])) {
                    $details[] = 'Tarih: ' . $leave_data['baslangic'] . ' - ' . $leave_data['bitis'];
                }
                if (isset($leave_data['toplam_gun'])) {
                    $details[] = 'Toplam Gün: ' . $leave_data['toplam_gun'];
                }
                if (isset($leave_data['old_leave_days']) && isset($leave_data['new_leave_days'])) {
                    $days_diff = $leave_data['days_difference'] ?? ($leave_data['new_leave_days'] - $leave_data['old_leave_days']);
                    $details[] = 'İzin Günü: ' . $leave_data['old_leave_days'] . ' → ' . $leave_data['new_leave_days'] . ' (' . ($days_diff > 0 ? '+' : '') . $days_diff . ')';
                }
                if (isset($leave_data['leave_balance_change']) && is_array($leave_data['leave_balance_change'])) {
                    $balance = $leave_data['leave_balance_change'];
                    if (isset($balance['balance_before']) && isset($balance['balance_after'])) {
                        $balance_diff = $balance['balance_after'] - $balance['balance_before'];
                        $details[] = 'Bakiye: ' . $balance['balance_before'] . ' → ' . $balance['balance_after'] . ' (' . ($balance_diff > 0 ? '+' : '') . $balance_diff . ')';
                    }
                }
                if (!empty($leave_data['response_note'])) {
                    $details[] = 'Not: ' . substr($leave_data['response_note'], 0, 50) . (strlen($leave_data['response_note']) > 50 ? '...' : '');
                }
                if (!empty($leave_data['reason'])) {
                    $details[] = 'Neden: ' . $leave_data['reason'];
                }
            }
        }
        
        switch ($log['islem']) {
            case 'PAGE_ACCESS':
                if (is_array($d)) {
                    if (!empty($d['page'])) { $details[] = 'Sayfa: ' . $d['page']; }
                    if (!empty($d['parameters']) && is_array($d['parameters'])) {
                        $details[] = 'Parametreler: ' . count($d['parameters']);
                    }
                }
                break;
            case 'FORM_SUBMISSION':
                if (is_array($d)) {
                    if (!empty($d['form_name'])) { $details[] = 'Form: ' . $d['form_name']; }
                    if (array_key_exists('result', $d)) { $details[] = 'Sonuç: ' . (is_scalar($d['result']) ? $d['result'] : json_encode($d['result'])); }
                    if (!empty($d['data']) && is_array($d['data'])) { $details[] = 'Alanlar: ' . count($d['data']); }
                }
                break;
            case 'DATABASE_OPERATION':
                if ($log['table_name']) $details[] = 'Tablo: ' . $log['table_name'];
                if ($log['record_id']) $details[] = 'Kayıt ID: ' . $log['record_id'];
                if (is_array($d) && !empty($d['operation'])) { $details[] = 'İşlem: ' . $d['operation']; }
                break;
            case 'UNAUTHORIZED_ACCESS':
                if (is_array($d)) {
                    if (!empty($d['resource'])) { $details[] = 'Kaynak: ' . $d['resource']; }
                    if (!empty($d['action'])) { $details[] = 'İşlem: ' . $d['action']; }
                    if (!empty($d['reason'])) { $details[] = 'Neden: ' . $d['reason']; }
                    if (!empty($d['user_permissions']) && is_array($d['user_permissions'])) {
                        $details[] = 'İzin Sayısı: ' . count($d['user_permissions']);
                    }
                    if (!empty($d['is_authenticated'])) {
                        $details[] = 'Kimlik Doğrulama: ' . ($d['is_authenticated'] ? 'Evet' : 'Hayır');
                    }
                }
                break;
            case 'PERMISSION_DENIED':
                if (is_array($d)) {
                    if (!empty($d['resource'])) { $details[] = 'Kaynak: ' . $d['resource']; }
                    if (!empty($d['required_permission'])) { $details[] = 'Gerekli İzin: ' . $d['required_permission']; }
                    if (!empty($d['available_permissions']) && is_array($d['available_permissions'])) {
                        $details[] = 'Mevcut İzinler: ' . count($d['available_permissions']);
                    }
                }
                break;
            case 'AUTH_FAILURE':
                if (is_array($d)) {
                    if (!empty($d['attempted_username'])) { $details[] = 'Kullanıcı: ' . $d['attempted_username']; }
                    if (!empty($d['failure_reason'])) { $details[] = 'Hata Nedeni: ' . $d['failure_reason']; }
                }
                break;
            case 'SUSPICIOUS_ACTIVITY':
                if (is_array($d)) {
                    if (!empty($d['activity_type'])) { $details[] = 'Aktivite Türü: ' . $d['activity_type']; }
                    if (!empty($d['ip_address'])) { $details[] = 'IP: ' . $d['ip_address']; }
                    if (!empty($d['user_agent'])) { $details[] = 'Tarayıcı: ' . substr($d['user_agent'], 0, 30) . (strlen($d['user_agent']) > 30 ? '...' : ''); }
                }
                break;
            default:
                if (is_array($d) && !empty($d)) {
                    $pairs = [];
                    foreach ($d as $k => $v) {
                        if (is_scalar($v)) { $pairs[] = "$k: $v"; }
                        elseif (is_array($v)) { $pairs[] = "$k: (" . count($v) . ")"; }
                        if (count($pairs) >= 4) break;
                    }
                    if (!empty($pairs)) { $details[] = implode(', ', $pairs); }
                }
        }
        // Always append IP and basic fallback if nothing else
        if ($log['ip_address']) $details[] = 'IP: ' . $log['ip_address'];
        if (empty($details)) {
            if ($log['table_name']) $details[] = 'Tablo: ' . $log['table_name'];
            if ($log['record_id']) $details[] = 'Kayıt ID: ' . $log['record_id'];
        }
        $log['detay'] = implode(', ', $details) ?: 'Sistem işlemi';
    }
    
} catch (Exception $e) {
    $logs = [];
    $total_logs = 0;
    $recent_logs = 0;
    $total_filtered_logs = 0;
    $action_types = [];
    $usernames = [];
    $message = '<div class="alert alert-danger">Loglar yüklenemedi: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';
require_once __DIR__ . '/../includes/functions.php';

// Build standardized header buttons
$header_buttons = [];
$header_buttons[] = [
    'href' => 'dashboard.php',
    'icon' => 'fa-gauge',
    'class' => 'btn btn-outline-light btn-sm me-2',
    'title' => "Dashboard'a dön"
];
$header_buttons[] = [
    'href' => 'form_action_logs.php',
    'icon' => 'fa-clipboard-list',
    'class' => 'btn btn-outline-light btn-sm me-2',
    'title' => 'Form İşlem Logları'
];
$header_buttons[] = [
    'href' => 'javascript:location.reload()',
    'icon' => 'fa-rotate',
    'class' => 'btn btn-outline-light btn-sm',
    'title' => 'Sayfayı yenile'
];

$right_content = build_header_content($header_buttons);

// Start output buffering for the body content
ob_start();
?>
        <?= $message ?>
        
        <!-- Log Statistics -->
        <section class="row g-3 mb-4" aria-label="Log İstatistikleri">
            <div class="col-md-4">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <i class="fa-solid fa-database fa-2x mb-2"></i>
                        <h5 class="card-title">Toplam Log Kaydı</h5>
                        <h3 class="mb-0"><?= $total_logs ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <i class="fa-solid fa-clock fa-2x mb-2"></i>
                        <h5 class="card-title">Son 24 Saat</h5>
                        <h3 class="mb-0"><?= $recent_logs ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card bg-secondary text-white">
                    <div class="card-body text-center">
                        <i class="fa-solid fa-filter fa-2x mb-2"></i>
                        <h5 class="card-title">Filtrelenmiş Sonuç</h5>
                        <h3 class="mb-0"><?= $total_filtered_logs ?></h3>
                    </div>
                </div>
            </div>
        </section>

        <!-- Advanced Filters -->
        <?php $filters_active = ($date_from || $date_to || $action_type || $username || !empty($quick_filter)); ?>
        <section class="card mb-4" aria-label="Gelişmiş Filtreler">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0">
                    <i class="fa-solid fa-sliders me-2"></i>
                    Gelişmiş Filtreler
                </h5>
            </div>
            
            <div class="card-body">
                <form method="GET">
                    <!-- Quick Filters -->
                    <div class="mb-4">
                        <h6 class="text-primary mb-3">
                            <i class="fa-solid fa-bolt me-2"></i>
                            Hızlı Filtreler
                        </h6>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" name="quick_filter" value="today" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-day me-1"></i>
                                Bugün
                            </button>
                            <button type="submit" name="quick_filter" value="yesterday" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-minus me-1"></i>
                                Dün
                            </button>
                            <button type="submit" name="quick_filter" value="last_7_days" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-week me-1"></i>
                                Son 7 Gün
                            </button>
                            <button type="submit" name="quick_filter" value="last_30_days" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar me-1"></i>
                                Son 30 Gün
                            </button>
                            <button type="submit" name="quick_filter" value="current_week" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-week me-1"></i>
                                Bu Hafta
                            </button>
                            <button type="submit" name="quick_filter" value="previous_week" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-week me-1"></i>
                                Geçen Hafta
                            </button>
                            <button type="submit" name="quick_filter" value="current_month" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-alt me-1"></i>
                                Bu Ay
                            </button>
                            <button type="submit" name="quick_filter" value="previous_month" class="btn btn-outline-primary btn-sm">
                                <i class="fa-solid fa-calendar-alt me-1"></i>
                                Geçen Ay
                            </button>
                        </div>

                        <div class="mb-3">
                            <h6 class="text-primary mb-3">
                                <i class="fa-solid fa-calendar-check me-2"></i>
                                İzin İşlemleri Hızlı Filtre
                            </h6>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" name="action_type" value="CREATE_LEAVE_REQUEST" class="btn btn-outline-success btn-sm">
                                    <i class="fa-solid fa-plus me-1"></i>
                                    İzin Talepleri
                                </button>
                                <button type="submit" name="action_type" value="APPROVE_LEAVE_REQUEST" class="btn btn-outline-primary btn-sm">
                                    <i class="fa-solid fa-check me-1"></i>
                                    Onaylanan İzinler
                                </button>
                                <button type="submit" name="action_type" value="REJECT_LEAVE_REQUEST" class="btn btn-outline-danger btn-sm">
                                    <i class="fa-solid fa-times me-1"></i>
                                    Reddedilen İzinler
                                </button>
                                <button type="submit" name="action_type" value="ADD_LEAVE_DAYS" class="btn btn-outline-info btn-sm">
                                    <i class="fa-solid fa-calendar-plus me-1"></i>
                                    İzin Günü Ekleme
                                </button>
                                <button type="submit" name="action_type" value="RESET_LEAVE_DAYS" class="btn btn-outline-warning btn-sm">
                                    <i class="fa-solid fa-undo me-1"></i>
                                    İzin Sıfırlama
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Advanced Filter Controls -->
                    <div class="row g-3 mb-4">
                        <!-- Date Range -->
                        <div class="col-md-3">
                            <label class="form-label">Başlangıç Tarihi</label>
                            <input type="date"
                                   name="date_from"
                                   value="<?= htmlspecialchars($date_from) ?>"
                                   class="form-control"
                                   maxlength="10"
                                   pattern="\d{4}-\d{2}-\d{2}"
                                   data-max-date="<?= date('Y-m-d') ?>"
                                   title="Tarih formatı: YYYY-MM-DD">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Bitiş Tarihi</label>
                            <input type="date"
                                   name="date_to"
                                   value="<?= htmlspecialchars($date_to) ?>"
                                   class="form-control"
                                   maxlength="10"
                                   pattern="\d{4}-\d{2}-\d{2}"
                                   data-max-date="<?= date('Y-m-d') ?>"
                                   title="Tarih formatı: YYYY-MM-DD">
                        </div>
                        
                        <!-- Action Type Filter -->
                        <div class="col-md-3">
                            <label class="form-label">İşlem Türü</label>
                            <select name="action_type" class="form-select">
                                <option value="">Tüm İşlemler</option>
                                <!-- Güvenlik işlemleri için özel filtreler -->
                                <optgroup label="Güvenlik İşlemleri">
                                    <option value="UNAUTHORIZED_ACCESS" <?= $action_type === 'UNAUTHORIZED_ACCESS' ? 'selected' : '' ?>>İzinsiz Erişim</option>
                                    <option value="PERMISSION_DENIED" <?= $action_type === 'PERMISSION_DENIED' ? 'selected' : '' ?>>İzin Reddedildi</option>
                                    <option value="AUTH_FAILURE" <?= $action_type === 'AUTH_FAILURE' ? 'selected' : '' ?>>Kimlik Doğrulama Hatası</option>
                                    <option value="SUSPICIOUS_ACTIVITY" <?= $action_type === 'SUSPICIOUS_ACTIVITY' ? 'selected' : '' ?>>Şüpheli Aktivite</option>
                                    <option value="BRUTE_FORCE_ATTEMPT" <?= $action_type === 'BRUTE_FORCE_ATTEMPT' ? 'selected' : '' ?>>Brute Force Denemesi</option>
                                    <option value="SESSION_ANOMALY" <?= $action_type === 'SESSION_ANOMALY' ? 'selected' : '' ?>>Oturum Anomalisi</option>
                                    <option value="RATE_LIMIT_VIOLATION" <?= $action_type === 'RATE_LIMIT_VIOLATION' ? 'selected' : '' ?>>Oran Sınırlaması İhlali</option>
                                </optgroup>
                                <!-- İzin işlemleri için özel filtreler -->
                                <optgroup label="İzin İşlemleri">
                                    <option value="CREATE_LEAVE_REQUEST" <?= $action_type === 'CREATE_LEAVE_REQUEST' ? 'selected' : '' ?>>İzin Talebi Oluşturma</option>
                                    <option value="APPROVE_LEAVE_REQUEST" <?= $action_type === 'APPROVE_LEAVE_REQUEST' ? 'selected' : '' ?>>İzin Talebi Onaylama</option>
                                    <option value="REJECT_LEAVE_REQUEST" <?= $action_type === 'REJECT_LEAVE_REQUEST' ? 'selected' : '' ?>>İzin Talebi Reddetme</option>
                                    <option value="CANCEL_LEAVE_REQUEST" <?= $action_type === 'CANCEL_LEAVE_REQUEST' ? 'selected' : '' ?>>İzin Talebi İptal Etme</option>
                                    <option value="EDIT_LEAVE_REQUEST" <?= $action_type === 'EDIT_LEAVE_REQUEST' ? 'selected' : '' ?>>İzin Talebi Düzenleme</option>
                                    <option value="ADD_LEAVE_DAYS" <?= $action_type === 'ADD_LEAVE_DAYS' ? 'selected' : '' ?>>İzin Günü Ekleme</option>
                                    <option value="EDIT_LEAVE_DAYS" <?= $action_type === 'EDIT_LEAVE_DAYS' ? 'selected' : '' ?>>İzin Günü Düzenleme</option>
                                    <option value="RESET_LEAVE_DAYS" <?= $action_type === 'RESET_LEAVE_DAYS' ? 'selected' : '' ?>>İzin Günü Sıfırlama</option>
                                    <option value="RESET_USED_LEAVE_DAYS" <?= $action_type === 'RESET_USED_LEAVE_DAYS' ? 'selected' : '' ?>>Kullanılan İzin Sıfırlama</option>
                                    <option value="CANCEL_ACTIVE_LEAVE" <?= $action_type === 'CANCEL_ACTIVE_LEAVE' ? 'selected' : '' ?>>Aktif İzin İptali</option>
                                </optgroup>
                                <optgroup label="Diğer İşlemler">
                                    <?php foreach ($action_types as $type): ?>
                                        <?php if (!preg_match('/LEAVE|izin/i', $type)): ?>
                                            <option value="<?= htmlspecialchars($type) ?>" <?= $action_type === $type ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($type) ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                        
                        <!-- Username Filter -->
                        <div class="col-md-3">
                            <label class="form-label">Kullanıcı Adı</label>
                            <select name="username" class="form-select">
                                <option value="">Tüm Kullanıcılar</option>
                                <?php if (!empty($usernames)): ?>
                                    <?php foreach ($usernames as $name): ?>
                                        <?php if (!empty($name) && $name !== ''): ?>
                                            <option value="<?= htmlspecialchars($name) ?>" <?= $username === $name ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($name) ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="" disabled>Kullanıcı bulunamadı</option>
                                <?php endif; ?>
                            </select>
                            <?php if (empty($usernames)): ?>
                                <small class="text-muted">
                                    Henüz kullanıcı kaydı bulunmuyor.
                                </small>
                            <?php else: ?>
                                <small class="text-muted">
                                    <?= count($usernames) ?> kullanıcı bulundu
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Sort Options and Actions -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label">Sıralama Alanı</label>
                            <select name="sort_by" id="sort_by" onchange="updateSortOrder()" class="form-select">
                                <?php foreach ($sort_field_info as $field => $info): ?>
                                    <option value="<?= $field ?>" <?= $sort_by === $field ? 'selected' : '' ?>>
                                        <?= $info['name'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label">Sıralama Yönü</label>
                            <select name="sort_order" id="sort_order" class="form-select">
                                <option value="DESC" <?= $sort_order === 'DESC' ? 'selected' : '' ?>>
                                    <?= $sort_field_info[$sort_by]['desc_desc'] ?>
                                </option>
                                <option value="ASC" <?= $sort_order === 'ASC' ? 'selected' : '' ?>>
                                    <?= $sort_field_info[$sort_by]['desc_asc'] ?>
                                </option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-search me-1"></i>
                                Filtrele
                            </button>
                            
                            <a href="log.php" class="btn btn-outline-secondary">
                                <i class="fa-solid fa-times me-1"></i>
                                Temizle
                            </a>
                        </div>
                    </div>

                    <!-- Active Filters Display -->
                    <?php if ($date_from || $date_to || $action_type || $username): ?>
                        <div class="mt-3">
                            <h6 class="text-primary mb-2">
                                <i class="fa-solid fa-filter me-2"></i>
                                Aktif Filtreler
                            </h6>
                            <div class="d-flex flex-wrap gap-2">
                                <?php
                                $active_filters = [];
                                if ($date_from) $active_filters[] = "<span class='badge bg-primary'>Başlangıç: " . date('d.m.Y', strtotime($date_from)) . "</span>";
                                if ($date_to) $active_filters[] = "<span class='badge bg-primary'>Bitiş: " . date('d.m.Y', strtotime($date_to)) . "</span>";
                                if ($action_type) $active_filters[] = "<span class='badge bg-success'>İşlem: $action_type</span>";
                                if ($username) $active_filters[] = "<span class='badge bg-warning text-dark'>Kullanıcı: $username</span>";
                                echo implode(' ', $active_filters);
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </section>

        <!-- Logs Table -->
        <article class="card">
            <div class="card-header bg-dark text-white">
                <div class="d-flex align-items-center">
                    <div class="me-3">
                        <i class="fa-solid fa-list fa-lg"></i>
                    </div>
                    <div>
                        <h3 class="mb-1">Sistem Log Kayıtları</h3>
                        <p class="mb-0">
                            <?php if ($total_filtered_logs > 100): ?>
                                İlk 100 sonuç gösteriliyor (Toplam: <?= $total_filtered_logs ?> kayıt)
                            <?php else: ?>
                                <?= $total_filtered_logs ?> kayıt gösteriliyor
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <?php if (empty($logs)): ?>
                <div class="card-body text-center py-5">
                    <div class="mb-4">
                        <i class="fa-solid fa-search fa-3x text-muted"></i>
                    </div>
                    <div class="mb-4">
                        <h3>Sonuç bulunamadı</h3>
                        <p class="text-muted">
                            Seçilen filtrelere uygun log kaydı bulunamadı.
                            <?php if ($username && ($date_from || $date_to)): ?>
                                <br><br>
                                <strong>Olası nedenler:</strong>
                                <ul class="text-start">
                                    <li><strong><?= htmlspecialchars($username) ?></strong> kullanıcısının <strong><?= $date_from ? date('d.m.Y', strtotime($date_from)) : '' ?><?= $date_to && $date_from ? ' - ' . date('d.m.Y', strtotime($date_to)) : ($date_to ? date('d.m.Y', strtotime($date_to)) : '') ?></strong> tarihleri arasında log kaydı bulunmuyor</li>
                                    <li>Kullanıcı o tarihlerde sistemde aktif değildi</li>
                                    <li>Log kayıtları farklı bir kullanıcı ID'si ile kaydedilmiş olabilir</li>
                                </ul>
                                <small class="text-muted">
                                    <i class="fa-solid fa-info-circle me-1"></i>
                                    Tarih filtresini kaldırarak tüm logları görebilir veya farklı bir tarih aralığı seçebilirsiniz.
                                </small>
                            <?php endif; ?>
                        </p>
                    </div>
                    <a href="log.php" class="btn btn-outline-primary">
                        <i class="fa-solid fa-times me-1"></i>
                        Filtreleri Temizle
                    </a>
                </div>
            <?php else: ?>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover mb-0">
                            <thead class="bg-primary text-white">
                                <tr>
                                    <th>ID</th>
                                    <th>Tarih</th>
                                    <th>Kullanıcı</th>
                                    <th>İşlem</th>
                                    <th>Detay</th>
                                    <?php if ($can_delete): ?>
                                        <th>İşlemler</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($log['id']) ?></td>
                                        <td>
                                            <div class="d-flex flex-column">
                                                <span class="fw-bold"><?= date('d.m.Y', strtotime($log['tarih'])) ?></span>
                                                <small class="text-muted"><?= date('H:i:s', strtotime($log['tarih'])) ?></small>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <i class="fa-solid fa-user text-primary me-2" aria-hidden="true"></i>
                                                <span><?= htmlspecialchars($log['kullanici_adi'] ?? 'Sistem') ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?= htmlspecialchars($log['islem'] ?? 'N/A') ?></span>
                                        </td>
                                        <td>
                                            <div class="text-truncate" style="max-width: 300px;" title="<?= htmlspecialchars($log['detay'] ?? '') ?>">
                                                <?= htmlspecialchars($log['detay'] ?? 'Detay yok') ?>
                                            </div>
                                        </td>
                                        <?php if ($can_delete): ?>
                                            <td>
                                                <form method="POST" class="d-inline" onsubmit="return validateDeleteForm(this)">
                                                    <input type="hidden" name="action" value="delete" maxlength="10" pattern="[a-zA-Z_]+">
                                                    <input type="hidden" name="log_id" value="<?= (int)$log['id'] ?>" maxlength="10" pattern="\d+">
                                                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                                    <button type="submit"
                                                            onclick="return confirm('Bu log kaydını silmek istediğinize emin misiniz?')"
                                                            class="btn btn-outline-danger btn-sm">
                                                        <i class="fa-solid fa-trash me-1" aria-hidden="true"></i>
                                                        Sil
                                                    </button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </article>
    </div>

    <!-- Permission Info Modal -->
    <div id="permissionModal" class="modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title">İzin Bilgileri</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="closePermissionModal()"></button>
                </div>
                <div class="modal-body" id="permissionContent">
                    <!-- Permission content will be loaded here -->
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer will be rendered by render_full_page -->

    <!-- Custom styles for validation -->
    <style>
        .form-control.is-valid {
            border-color: #198754;
            box-shadow: 0 0 0 0.25rem rgba(25, 135, 84, 0.25);
        }

        .form-control.is-invalid {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
        }

        .form-control.is-valid:focus,
        .form-control.is-invalid:focus {
            border-color: inherit;
            box-shadow: inherit;
        }

        .validation-feedback {
            display: none;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }

        .form-control.is-valid + .validation-feedback.valid-feedback {
            display: block;
            color: #198754;
        }

        .form-control.is-invalid + .validation-feedback.invalid-feedback {
            display: block;
            color: #dc3545;
        }

        /* Enhanced security for hidden inputs */
        input[type="hidden"] {
            display: none !important;
        }

        /* Improved button states */
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Loading state for forms */
        .form-submitting {
            position: relative;
            pointer-events: none;
        }

        .form-submitting::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #3498db;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Header button styling improvements */
        .btn-outline-light {
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #fff;
            background-color: transparent;
            transition: all 0.2s ease-in-out;
        }

        .btn-outline-light:hover {
            background-color: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.5);
            color: #fff;
            transform: translateY(-1px);
        }

        .btn-outline-light:focus {
            box-shadow: 0 0 0 0.2rem rgba(255, 255, 255, 0.25);
        }

        .btn-outline-light:active {
            background-color: rgba(255, 255, 255, 0.2);
            transform: translateY(0);
        }

        /* Ensure proper spacing between header buttons */
        .navbar .btn {
            margin-left: 0.5rem;
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
            line-height: 1.5;
            border-radius: 0.375rem;
        }

        .navbar .btn:first-child {
            margin-left: 0;
        }

        /* Icon spacing within buttons */
        .btn i {
            margin-right: 0.25rem;
        }
    </style>

    <!-- JavaScript for modals and dynamic functionality -->
    <script>
        // Permission modal functions
        function closePermissionModal() {
            const modal = document.getElementById('permissionModal');
            const bsModal = bootstrap.Modal.getInstance(modal);
            if (bsModal) {
                bsModal.hide();
            }
        }
        
        function openPermissionModal() {
            const modal = document.getElementById('permissionModal');
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
        }
        
        // Sort field information for dynamic updates
        const sortFieldInfo = <?= json_encode($sort_field_info) ?>;
        
        function updateSortOrder() {
            const sortBySelect = document.getElementById('sort_by');
            const sortOrderSelect = document.getElementById('sort_order');
            const selectedField = sortBySelect.value;
            
            if (sortFieldInfo[selectedField]) {
                const info = sortFieldInfo[selectedField];
                
                // Update the sort order options with appropriate descriptions
                sortOrderSelect.innerHTML = `
                    <option value="DESC">${info.desc_desc}</option>
                    <option value="ASC">${info.desc_asc}</option>
                `;
                
                // Set intelligent default based on field type
                if (selectedField === 'created_at' || selectedField === 'id') {
                    sortOrderSelect.value = 'DESC'; // Newest first for dates and IDs
                } else {
                    sortOrderSelect.value = 'ASC'; // Alphabetical/ascending for text and user IDs
                }
            }
        }
        
        // Initialize sort order on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateSortOrder();
            initializeFormValidation();
        });

        // Form validation functions
        function validateDeleteForm(form) {
            const logId = form.querySelector('input[name="log_id"]');
            const action = form.querySelector('input[name="action"]');

            // Validate log_id is numeric and positive
            if (!logId || !/^\d+$/.test(logId.value) || parseInt(logId.value) <= 0) {
                alert('Geçersiz log ID.');
                return false;
            }

            // Validate action is safe
            if (!action || !/^[a-zA-Z_]+$/.test(action.value)) {
                alert('Geçersiz işlem.');
                return false;
            }

            return true;
        }

        function initializeFormValidation() {
            // Add validation to date inputs
            const dateInputs = document.querySelectorAll('input[type="date"]');
            dateInputs.forEach(input => {
                input.addEventListener('input', function() {
                    validateDateInput(this);
                });

                input.addEventListener('blur', function() {
                    validateDateInput(this);
                });
            });
        }

        function validateDateInput(input) {
            const value = input.value;
            const maxDate = input.getAttribute('data-max-date');

            // Clear previous validation
            input.classList.remove('is-valid', 'is-invalid');

            if (value === '') {
                return; // Empty is valid
            }

            // Check format
            if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
                input.classList.add('is-invalid');
                return;
            }

            // Check if date is valid
            const date = new Date(value);
            if (isNaN(date.getTime())) {
                input.classList.add('is-invalid');
                return;
            }

            // Check if date is not in future
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (date > today) {
                input.classList.add('is-invalid');
                return;
            }

            // If we have a max date constraint
            if (maxDate) {
                const maxDateObj = new Date(maxDate);
                if (date > maxDateObj) {
                    input.classList.add('is-invalid');
                    return;
                }
            }

            input.classList.add('is-valid');
        }

        // Enhanced form submission validation
        document.addEventListener('submit', function(e) {
            const form = e.target;

            // Only validate GET forms (filter forms), POST forms are handled by validateDeleteForm
            if (form.method.toUpperCase() === 'GET') {
                const dateFrom = form.querySelector('input[name="date_from"]');
                const dateTo = form.querySelector('input[name="date_to"]');

                if (dateFrom && dateTo && dateFrom.value && dateTo.value) {
                    const fromDate = new Date(dateFrom.value);
                    const toDate = new Date(dateTo.value);

                    if (fromDate > toDate) {
                        alert('Başlangıç tarihi, bitiş tarihinden büyük olamaz.');
                        e.preventDefault();
                        return false;
                    }
                }
            }
        });
    </script>
<?php
$body_content = ob_get_clean();
render_full_page(
    'Sistem Logları',
    $body_content,
    true,
    'dashboard.php',
    true,
    $right_content,
    'container',
    '',
            ''
);
?>