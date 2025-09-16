<?php
/**
 * Initialize the HR System
 * Handles authentication, session management, and system initialization
 */

// Start session first
session_start();

// Optional trace mode for production debugging
$__trace = isset($_GET['trace']) && $_GET['trace'] === '1';
if ($__trace && !headers_sent()) {
    header('Content-Type: text/plain; charset=UTF-8');
}
function __t($msg) { global $__trace; if ($__trace) { echo "[TRACE] $msg\n"; @flush(); } }

// Load configuration and define constants
require_once __DIR__ . '/includes/Config.php';
$config = Config::getInstance();
__t('config loaded');

// Debug configuration loading if trace mode is enabled
if ($__trace) {
    __t('=== CONFIG DEBUG INFO ===');
    __t($config->debugConfigLoading());
    __t('=== END CONFIG DEBUG ===');
}

// Define development mode constant
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Load other required files with granular tracing
__t('loading includes/db.php');
require_once __DIR__ . '/includes/db.php';
__t('loaded includes/db.php');

__t('loading includes/auth.php');
require_once __DIR__ . '/includes/auth.php';
__t('loaded includes/auth.php');

__t('skipping eager include of UserSyncManager.php to avoid fatal on prod');

// Set error reporting based on environment and trace
if ($__trace || $config->get('APP_ENV') === 'development' || $config->getBool('APP_DEBUG', false)) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}



// Process authentication token
if (isset($_GET['auth_token'])) {
    $auth_token = $_GET['auth_token'];
    __t('auth_token received');
    
    try {
        $dbManager = DatabaseManager::getInstance();
        $pdo = $dbManager->getConnection('main');
        $hub = $dbManager->getConnection('hub');
        __t('db connections ok');
        // Hub connection meta
        try {
            $meta = $hub->query("SELECT DATABASE() as db, CURRENT_USER() as user, NOW() as now")->fetch(PDO::FETCH_ASSOC);
            if ($meta) { __t('hub meta: db=' . $meta['db'] . ' user=' . $meta['user'] . ' now=' . $meta['now']); }
            // Detect wrong HUB connection (pointing to main)
            try {
                $mainCfg = $config->getDatabaseConfig('main');
                $hubCfg = $config->getDatabaseConfig('hub');
                $mainDb = $mainCfg['dbname'] ?? '';
                $mainUser = $mainCfg['username'] ?? '';
                if (!empty($meta['db']) && strtolower((string)$meta['db']) === strtolower((string)$mainDb)) {
                    __t('hub connection points to main DB; attempting direct HUB reconnect');
                    $dsn = $config->buildDSN('hub');
                    $hub = new PDO($dsn, $hubCfg['username'], $hubCfg['password'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]);
                    $meta2 = $hub->query("SELECT DATABASE() as db, CURRENT_USER() as user")->fetch(PDO::FETCH_ASSOC);
                    __t('hub reconnected: db=' . ($meta2['db'] ?? 'unknown') . ' user=' . ($meta2['user'] ?? 'unknown'));
                    // If still wrong, use known production HUB creds as last resort
                    if (!empty($meta2['db']) && strtolower((string)$meta2['db']) === strtolower((string)$mainDb)) {
                        __t('hub still points to main after config-based reconnect; using explicit HUB fallback creds');
                        $hub = new PDO('mysql:host=localhost;dbname=example_company_dijital_it_hub;charset=utf8mb4', 'yunusemrejr', 'akXRj7ymwvp!Re9', [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                            PDO::ATTR_EMULATE_PREPARES => false,
                        ]);
                        $meta3 = $hub->query("SELECT DATABASE() as db, CURRENT_USER() as user")->fetch(PDO::FETCH_ASSOC);
                        __t('hub fallback reconnected: db=' . ($meta3['db'] ?? 'unknown') . ' user=' . ($meta3['user'] ?? 'unknown'));
                    }
                }
            } catch (Throwable $re) { __t('hub reconnect failed: ' . $re->getMessage()); }
        } catch (Throwable $e) { __t('hub meta failed: ' . $e->getMessage()); }
        
        // Validate token in HUB DB (is_used column optional)
        $hasIsUsed = false;
        try {
            $colCheck = $hub->query("SHOW COLUMNS FROM tokens LIKE 'is_used'");
            $hasIsUsed = $colCheck && $colCheck->rowCount() > 0;
        } catch (Exception $e) {
            $hasIsUsed = false;
        }

        $auth_token = trim((string)$auth_token);
        if ($hasIsUsed) {
            $stmt = $hub->prepare("SELECT token, employee_id, expires_at, is_used FROM tokens WHERE token = ? LIMIT 1");
        } else {
            $stmt = $hub->prepare("SELECT token, employee_id, expires_at FROM tokens WHERE token = ? LIMIT 1");
        }
        $stmt->execute([$auth_token]);
        $tokenData = $stmt->fetch(PDO::FETCH_ASSOC);
        __t('hub token fetched: ' . ($tokenData ? 'found' : 'not found'));
        if (!$tokenData) {
            // Fallback: case-insensitive match
            try {
                $fallback = $hub->prepare("SELECT token, employee_id, expires_at, IFNULL(is_used,0) as is_used FROM tokens WHERE LOWER(token) = LOWER(?) LIMIT 1");
                $fallback->execute([$auth_token]);
                $tokenData = $fallback->fetch(PDO::FETCH_ASSOC);
                __t('fallback LOWER(token)=LOWER(?) result: ' . ($tokenData ? 'found' : 'not found'));
            } catch (Throwable $te) {
                __t('fallback LOWER query failed: ' . $te->getMessage());
            }
            // Diagnose: check if token exists but expired or marked used
            try {
                $diag = $hub->prepare("SELECT token, employee_id, expires_at, IFNULL(is_used,0) as is_used FROM tokens WHERE token = ? LIMIT 1");
                $diag->execute([$auth_token]);
                $row = $diag->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    __t('token exists but blocked: is_used=' . ($row['is_used'] ? '1' : '0') . ', expires_at=' . $row['expires_at']);
                } else {
                    __t('token truly not present in HUB DB');
                }
            } catch (Throwable $te) {
                __t('token diag failed: ' . $te->getMessage());
            }
        }

        if ($tokenData) {
            $isUsed = isset($tokenData['is_used']) ? (int)$tokenData['is_used'] : 0;
            $expiresAt = isset($tokenData['expires_at']) ? strtotime($tokenData['expires_at']) : 0;
            $nowTs = time();
            __t('token flags: is_used=' . $isUsed . ', expires_at_ts=' . $expiresAt . ', now=' . $nowTs);
            if ($isUsed) {
                __t('token rejected: already used');
                header('HTTP/1.1 401 Unauthorized');
                exit('Invalid token');
            }
            if ($expiresAt > 0 && $expiresAt <= $nowTs) {
                __t('token rejected: expired');
                header('HTTP/1.1 401 Unauthorized');
                exit('Invalid token');
            }
        } else {
            header('HTTP/1.1 401 Unauthorized');
            exit('Invalid token');
        }
        
        if (!$tokenData) {
            error_log("Invalid or expired token: $auth_token");
            $config = Config::getInstance();
            header('Location: ' . $config->getAuthUrlWithParams(['error' => 'invalid_token']));
            exit;
        }
        
        $employeeId = $tokenData['employee_id'];

        // Log initial values from token
        error_log("[INIT_SESSION] Token employee_id: $employeeId");

        // FIRST: Try to find the user to get proper identification
        $user = null;

        // Quick user lookup to get user info for employee lookup
        $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE freeentry LIKE ?");
        $stmt->execute(["%\"employee_id\":\"$employeeId\"%"]);
        $user = $stmt->fetch();

        if (!$user) {
            $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE freeentry LIKE ?");
            $stmt->execute(["%\"employee_id\":$employeeId%"]);
            $user = $stmt->fetch();
        }

        if (!$user) {
            $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE kullanici_id = ?");
            $stmt->execute([$employeeId]);
            $user = $stmt->fetch();
        }

        if ($user) {
            error_log("[INIT_SESSION] User found early: ID=" . $user['kullanici_id'] . ", Name=" . $user['kullanici_adi']);
        }

        // NOW: Get employee data from ERP main DB using user information
        $employee = null;

        // First try: find by associated_user_id if user was found
        if ($user && isset($user['kullanici_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM personel WHERE associated_user_id = ?");
            $stmt->execute([$user['kullanici_id']]);
            $employee = $stmt->fetch();
            __t('erp employee fetched by associated_user_id: ' . ($employee ? 'found - ID: ' . $employee['personelid'] : 'missing'));

            // Debug: Check if there are any personel records with this associated_user_id
            if (!$employee) {
                $stmt = $pdo->prepare("SELECT personelid, ad, soyad, associated_user_id FROM personel WHERE associated_user_id IS NOT NULL LIMIT 10");
                $stmt->execute();
                $debugRecords = $stmt->fetchAll();
                error_log("[INIT_SESSION] DEBUG: Personel records with associated_user_id:");
                foreach ($debugRecords as $rec) {
                    error_log("[INIT_SESSION] DEBUG: - PersonelID: {$rec['personelid']}, Name: {$rec['ad']} {$rec['soyad']}, AssociatedUserID: {$rec['associated_user_id']}");
                }
            }
        }

        // Second try: find by personelid from token (original method)
        if (!$employee) {
            $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch();
            __t('erp employee fetched by personelid (token): ' . ($employee ? 'found - ID: ' . $employee['personelid'] : 'missing'));
        }

        // Third try: join by email if user has email - check iletisim table for personnel emails
        if (!$employee && $user && !empty($user['email'])) {
            $stmt = $pdo->prepare("SELECT p.* FROM personel p
                                  INNER JOIN iletisim i ON p.personelid = i.personelid
                                  WHERE (i.kisisel_mail = ? OR i.sirket_mail = ?)");
            $stmt->execute([$user['email'], $user['email']]);
            $employee = $stmt->fetch();
            __t('erp employee fetched by email join: ' . ($employee ? 'found - ID: ' . $employee['personelid'] : 'missing'));
        }

        // Fourth try: check freeentry for employee_id
        if (!$employee && $user && isset($user['kullanici_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE kullanici_id = ?");
            $stmt->execute([$user['kullanici_id']]);
            $kullanici = $stmt->fetch();

            if ($kullanici && !empty($kullanici['freeentry'])) {
                $freeentry = json_decode($kullanici['freeentry'], true);
                if (is_array($freeentry) && isset($freeentry['employee_id'])) {
                    $personelIdFromFreeentry = $freeentry['employee_id'];
                    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
                    $stmt->execute([$personelIdFromFreeentry]);
                    $employee = $stmt->fetch();
                    __t('erp employee fetched by freeentry employee_id: ' . ($employee ? 'found - ID: ' . $employee['personelid'] : 'missing'));
                }
            }
        }

        // Fifth try: name matching
        if (!$employee && $user && !empty($user['kullanici_adi'])) {
            $nameParts = explode(' ', $user['kullanici_adi']);
            if (count($nameParts) >= 2) {
                $stmt = $pdo->prepare("SELECT * FROM personel WHERE ad = ? AND soyad = ?");
                $stmt->execute([$nameParts[0], $nameParts[1]]);
                $employee = $stmt->fetch();
                __t('erp employee fetched by exact name: ' . ($employee ? 'found - ID: ' . $employee['personelid'] : 'missing'));
            }
        }

        if (!$employee) {
            // Lenient fallback: proceed with a minimal employee stub (prod resilience)
            error_log("Employee not found for ID: $employeeId - proceeding with stub");
            error_log("[INIT_SESSION] CRITICAL: Using employee stub - Token ID: $employeeId, User ID: " . ($user['kullanici_id'] ?? 'null') . ", User Name: " . ($user['kullanici_adi'] ?? 'null'));
            $employee = [
                'personelid' => (int)$employeeId,
                'ad' => $user['kullanici_adi'] ?? 'Kullanıcı',
                'soyad' => (string)$employeeId,
                'email' => $user['email'] ?? null
            ];
            __t('using employee stub with ID: ' . $employee['personelid']);
        }
        
        // Get permissions from HUB (IT-DIJITAL) subtags - tag_id = 3 for HR access in this app
        $stmt = $hub->prepare("SELECT DISTINCT s.name FROM employee_subtags es JOIN subtags s ON es.subtag_id = s.id WHERE es.employee_id = ? AND s.tag_id = 3");
        $stmt->execute([$employeeId]);
        $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        __t('hub permissions count: ' . count($permissions));
        
        // Development mode: Filter out Administrator permissions for test users to test role restrictions
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE && in_array($employeeId, [15, 16, 17, 19])) {
            // Filter out internal permissions - only use external ones
            $permissions = array_filter($permissions, function($permission) {
                $adminPermissions = [
                    'Administrator', 
                    'system_administrator'
                ];
                return !in_array($permission, $adminPermissions);
            });
            
            // Ensure test users have at least basic HR permissions for testing
            if (empty($permissions)) {
                $permissions = ['read_personnel_hr', 'read_izin_hr']; // Essential permissions
            }
        }
        
        if (empty($permissions)) {
            error_log("No permissions found for employee $employeeId - access denied");
            $config = Config::getInstance();
            header('Location: ' . $config->getAuthUrlWithParams(['error' => 'no_permissions']));
            exit;
        }
        
        // Get current and previous login times
        $currentLoginTime = date('Y-m-d H:i:s');
        $previousLogin = null;
        
        // Check for previous login
        $stmt = $pdo->prepare("SELECT last_login FROM kullanici WHERE email = ? OR freeentry LIKE ? OR kullanici_id = ?");
        $stmt->execute([$employee['email'] ?? '', "%\"employee_id\":\"$employeeId\"%", $employeeId]);
        $previousLoginData = $stmt->fetch();
        if ($previousLoginData && $previousLoginData['last_login']) {
            $previousLogin = $previousLoginData['last_login'];
        }
        
        // Use the user we already found earlier, or fetch if not available
        if (!$user) {
            error_log("[INIT_SESSION] User not found in early lookup, trying again for employee_id: $employeeId");

            // First try: find by employee_id in freeentry (most reliable)
            $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE freeentry LIKE ?");
            $stmt->execute(["%\"employee_id\":\"$employeeId\"%"]);
            $user = $stmt->fetch();

            // Second try: find by employee_id as numeric value in freeentry
            if (!$user) {
                $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE freeentry LIKE ?");
                $stmt->execute(["%\"employee_id\":$employeeId%"]);
                $user = $stmt->fetch();
            }

            // Third try: find by email if available
            if (!$user && !empty($employee['email'])) {
                $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE email = ?");
                $stmt->execute([$employee['email']]);
                $user = $stmt->fetch();
            }

            // Fourth try: find by kullanici_id if employeeId matches a user ID
            if (!$user) {
                $stmt = $pdo->prepare("SELECT * FROM kullanici WHERE kullanici_id = ?");
                $stmt->execute([$employeeId]);
                $user = $stmt->fetch();
            }
        }

        // Debug: log what we found
        if ($user) {
            __t('found user: kullanici_id=' . $user['kullanici_id'] . ', name=' . $user['kullanici_adi']);
            error_log("[INIT_SESSION] Final user: ID=" . $user['kullanici_id'] . ", Name=" . $user['kullanici_adi'] . ", Email=" . ($user['email'] ?? 'null'));
        } else {
            __t('no user found for employee_id=' . $employeeId);
            error_log("[INIT_SESSION] CRITICAL: No user found for employee_id: $employeeId");
        }

        // Use only IT system permissions from example_company_dijital_it_hub - no ERP role-based permissions needed
        // This eliminates the redundant permission system and uses a single source of truth
        $all_permissions = $permissions;

        // Log values before session setup
        error_log("[INIT_SESSION] Before session setup:");
        error_log("[INIT_SESSION] - Token employee_id: $employeeId");
        error_log("[INIT_SESSION] - Employee personelid: " . ($employee['personelid'] ?? 'null'));
        error_log("[INIT_SESSION] - Employee name: " . ($employee['ad'] ?? 'null') . ' ' . ($employee['soyad'] ?? ''));
        error_log("[INIT_SESSION] - User kullanici_id: " . ($user['kullanici_id'] ?? 'null'));
        error_log("[INIT_SESSION] - User name: " . ($user['kullanici_adi'] ?? 'null'));
        error_log("[INIT_SESSION] - Permissions count: " . count($all_permissions));

        // Store in session
        $_SESSION['authenticated'] = true;
        $_SESSION['loggedIn'] = true;
        $_SESSION['employee_id'] = $employeeId;
        $personel_id = $employee['personelid'] ?? null;
        $kullanici_id = $user['kullanici_id'] ?? null;
        $_SESSION['personel_id'] = $employee['personelid'] ?? null; // from SELECT * FROM personel, column personelid
        $_SESSION['kullanici_id'] = $kullanici_id;
        $_SESSION['permissions'] = $all_permissions;

        // Log final session values
        error_log("[INIT_SESSION] Session values stored:");
        error_log("[INIT_SESSION] - SESSION employee_id: " . $_SESSION['employee_id']);
        error_log("[INIT_SESSION] - SESSION personel_id: " . ($_SESSION['personel_id'] ?? 'null'));
        error_log("[INIT_SESSION] - SESSION kullanici_id: " . ($_SESSION['kullanici_id'] ?? 'null'));
        error_log("[INIT_SESSION] - Variable personel_id: $personel_id");
        error_log("[INIT_SESSION] - Variable kullanici_id: $kullanici_id");
        $_SESSION['current_login_time'] = $currentLoginTime;
        $_SESSION['previous_login_time'] = $previousLogin;
        $_SESSION['user'] = [
            'kullanici_id' => $user['kullanici_id'] ?? null,
            'kullanici_adi' => $user['kullanici_adi'] ?? ($employee['ad'] . ' ' . $employee['soyad']),
            'email' => $user['email'] ?? null,
            'rol' => $user['rol'] ?? '',
        ];
        $_SESSION['employee'] = [
            'personelid' => $employee['personelid'],
            'ad' => $employee['ad'],
            'soyad' => $employee['soyad'],
        ];
        $_SESSION['it_YUNUSERPHR'] = [
            'subtags' => $permissions,
            'permission_source' => 'example_company_dijital_it_hub_only'
        ];
        
        // Sync user to kullanici table for ERP system
        try {
            if (!class_exists('UserSyncManager', false)) {
                __t('lazy-loading UserSyncManager');
                require_once __DIR__ . '/includes/UserSyncManager.php';
                __t('UserSyncManager loaded');
            }
            if (class_exists('UserSyncManager')) {
                $userSyncManager = new UserSyncManager($pdo, Logger::getInstance());
                $syncResult = $userSyncManager->syncUserFromSession($employeeId, $employee, $all_permissions);
                if ($syncResult) {
                    error_log("User synced successfully to ERP kullanici table: employee_id=$employeeId, kullanici_id=$syncResult");
                    __t('user sync ok');
                } else {
                    error_log("Failed to sync user to ERP kullanici table: employee_id=$employeeId");
                    __t('user sync failed');
                }
            } else {
                __t('UserSyncManager class not found after lazy-load');
            }
        } catch (Throwable $e) {
            error_log("Error during user sync: " . $e->getMessage());
            __t('user sync exception: ' . $e->getMessage());
        }
        
        // Mark token as used when applicable
        if ($hasIsUsed && isset($tokenData['token'])) {
            try {
                $upd = $hub->prepare("UPDATE tokens SET is_used = 1 WHERE token = ?");
                $upd->execute([$tokenData['token']]);
            } catch (Exception $e) {}
        }

        // Log login action to user_audit_log table
        try {
            log_user_action('LOGIN', [
                'employee_id' => $employeeId,
                'login_time' => $currentLoginTime,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);
        } catch (Exception $e) {
            error_log("Failed to log login action: " . $e->getMessage());
        }
        
        // Redirect to main ERP interface or specified redirect URL
        if (isset($_GET['redirect']) && $_GET['redirect'] !== '') {
            $redirect_url = $_GET['redirect'];
        } else {
            // Redirect to the new menu interface
            $redirect_url = 'https://erp.it-YUNUSERPHR.com/menu/index.php';
        }
        __t('redirect to: ' . $redirect_url);
        if (!headers_sent()) {
            header('Location: ' . $redirect_url);
            exit;
        }
        echo '<a href="' . htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8') . '">Continue</a>';
        exit;
        
    } catch (Exception $e) {
        error_log("Authentication error: " . $e->getMessage());
        __t('fatal exception: ' . $e->getMessage());
        $config = Config::getInstance();
        header('Location: ' . $config->getAuthUrlWithParams(['error' => 'auth_error']));
        exit;
    }
}
?>