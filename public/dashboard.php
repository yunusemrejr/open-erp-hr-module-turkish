<?php
/**
 * YUNUS ERP HR System - Dashboard (Minimal Version)
 * Uses global authentication system with reliable session checking
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Define development mode constant
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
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
        $user['kullaniciadi'] = $user['kullanici_adi'] ?? 'Kullanıcı';
    }
    
    // Log successful authentication check
    error_log("Dashboard access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to test auth simulator in development mode
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    // Use configuration-based authentication URL
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Load required includes for logging functions
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';

// Check if user has any HR permissions
if (empty($permissions)) {
    // Log permission denial for audit trail
    log_unauthorized_access('dashboard', 'access', 'No HR permissions found - empty permissions array', [
        'user_permissions' => $permissions,
        'page' => 'dashboard.php',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // No HR permissions - show access denied
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
        <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
    </head>
    <body>
        <main class='container'>
            <article class='card'>
                <header>
                    <hgroup>
                        <h1><i class='fa-solid fa-ban' aria-hidden='true'></i> Erişim Reddedildi</h1>
                        <p>HR sistemine erişim izniniz bulunmamaktadır.</p>
                    </hgroup>
                </header>
                <div class='action-buttons'>
                    <a href='https://it-YUNUSERPHR.com' role='button' class='primary'>
                        <i class='fa-solid fa-home' aria-hidden='true'></i> Ana Sayfaya Dön
                    </a>
                </div>
            </article>
        </main>
    </body>
    </html>";
    exit;
}

// Include required files
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';

// Initialize database manager
$dbManager = DatabaseManager::getInstance();

// Create dashboardlogs.log file and log access
$dashboard_log_file = __DIR__ . '/../logs/dashboardlogs.log';
$log_dir = dirname($dashboard_log_file);

// Ensure logs directory exists
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

// Log dashboard access to dashboardlogs.log
$log_entry = sprintf(
    "[%s] Dashboard access - Employee ID: %s, Permissions: %d, IP: %s, User Agent: %s\n",
    date('Y-m-d H:i:s'),
    $employee_id,
    count($permissions),
    $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
);

if (file_put_contents($dashboard_log_file, $log_entry, FILE_APPEND | LOCK_EX) === false) {
    error_log("Failed to write to dashboardlogs.log");
}

// Log dashboard access using LoggingWrapper
log_page_access('dashboard', [
    'employee_id' => $employee_id,
    'permissions_count' => count($permissions)
]);

// Dashboard stats - only if user has required permissions
$stats = [];
try {
    $pdo = $dbManager->getConnection();
    
    // Check if user has BOTH required permissions for dashboard KPIs
    $can_view_personnel = in_array('view_personnel_list_hr', $permissions) || 
                         in_array('create_new_personnel_hr', $permissions) || 
                         in_array('edit_any_personnel_hr', $permissions) || 
                         in_array('delete_any_personnel_hr', $permissions) || 
                         in_array('Administrator', $permissions);
    
    $can_view_all_izinler = in_array('view_personnel_izin_durumu_list_hr', $permissions) || 
                           in_array('view_bekleyen_izinler_list_hr', $permissions) || 
                           in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) || 
                           in_array('reject_bekleyen_izinler_of_anyone_hr', $permissions) || 
                           in_array('Administrator', $permissions);
    
    $can_view_dashboard_kpis = $can_view_personnel && $can_view_all_izinler;
    
    // Log permission check to dashboardlogs.log
    $permission_log = sprintf(
        "[%s] Dashboard KPI Permission Check - User: %s, Can view personnel: %s, Can view all izinler: %s, Final result: %s\n",
        date('Y-m-d H:i:s'),
        $employee_id,
        $can_view_personnel ? 'true' : 'false',
        $can_view_all_izinler ? 'true' : 'false',
        $can_view_dashboard_kpis ? 'true' : 'false'
    );
    file_put_contents($dashboard_log_file, $permission_log, FILE_APPEND | LOCK_EX);
    
    if ($can_view_dashboard_kpis) {
        // Check if logged-in user is a test account
$current_user_is_test = false;
try {
    // First try to get email from session user data
    if (!empty($user['email'])) {
        $current_user_is_test = stripos($user['email'], 'test.bot') !== false;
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

        // Build filtering condition - exclude test.bot users unless current user is also test
        $user_filter = $current_user_is_test ? "" : "AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')";
        $personnel_email_filter = $current_user_is_test ? "" : "AND (JSON_EXTRACT(p.freeentry, '$.mail_adres') IS NULL OR JSON_EXTRACT(p.freeentry, '$.mail_adres') NOT LIKE '%test.bot%') AND (i.kisisel_mail IS NULL OR i.kisisel_mail NOT LIKE '%test.bot%') AND (i.sirket_mail IS NULL OR i.sirket_mail NOT LIKE '%test.bot%')";

        $stats = [
            'active_personnel' => $pdo->query("SELECT COUNT(*) FROM personel p
                LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
                LEFT JOIN iletisim i ON p.personelid = i.personelid
                WHERE p.mevcut_calisma_durumu='Çalışıyor' 
                AND (p.ad NOT LIKE '%test%' AND p.soyad NOT LIKE '%test%')
                AND (k.email IS NULL OR k.email NOT LIKE '%test%')
                AND (JSON_EXTRACT(p.freeentry, '$.mail_adres') IS NULL OR JSON_EXTRACT(p.freeentry, '$.mail_adres') NOT LIKE '%test%')
                AND (i.kisisel_mail IS NULL OR i.kisisel_mail NOT LIKE '%test%')
                AND (i.sirket_mail IS NULL OR i.sirket_mail NOT LIKE '%test%')
                {$user_filter}
                {$personnel_email_filter}")->fetchColumn(),
            'active_assets' => $pdo->query("SELECT COUNT(*) FROM demirbas WHERE durum='Aktif'")->fetchColumn(),
            'pending_leaves' => $pdo->query("SELECT COUNT(*) FROM izin iz
                INNER JOIN personel p ON iz.personelid = p.personelid
                LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
                LEFT JOIN iletisim i ON p.personelid = i.personelid
                WHERE (iz.freeentry IS NULL OR JSON_EXTRACT(iz.freeentry, '$.durum') IS NULL OR JSON_EXTRACT(iz.freeentry, '$.durum') = 'Beklemede')
                {$user_filter}
                {$personnel_email_filter}")->fetchColumn(),
            'currently_on_leave' => $pdo->query("SELECT COUNT(DISTINCT p.personelid) FROM personel p
                INNER JOIN (
                    SELECT
                        izin1.personelid,
                        izin1.izinhareketid,
                        izin1.freeentry,
                        ROW_NUMBER() OVER (PARTITION BY izin1.personelid ORDER BY izin1.baslangic DESC) as rn
                    FROM izin izin1
                    WHERE izin1.baslangic <= CURDATE() AND izin1.bitis >= CURDATE()
                ) active_izin ON p.personelid = active_izin.personelid
                LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
                LEFT JOIN iletisim i ON p.personelid = i.personelid
                WHERE active_izin.rn = 1
                  AND JSON_EXTRACT(active_izin.freeentry, '$.durum') = 'Onaylandı'
                  {$user_filter}
                  {$personnel_email_filter}")->fetchColumn()
        ];
        
        // Log stats to dashboardlogs.log
        $stats_log = sprintf(
            "[%s] Dashboard stats calculated - Active Personnel: %d, Active Assets: %d, Pending Leaves: %d, Currently on Leave: %d\n",
            date('Y-m-d H:i:s'),
            $stats['active_personnel'],
            $stats['active_assets'],
            $stats['pending_leaves'],
            $stats['currently_on_leave']
        );
        file_put_contents($dashboard_log_file, $stats_log, FILE_APPEND | LOCK_EX);
    }
    
} catch (Exception $e) {
    $error_log = sprintf(
        "[%s] Dashboard stats error: %s\n",
        date('Y-m-d H:i:s'),
        $e->getMessage()
    );
    file_put_contents($dashboard_log_file, $error_log, FILE_APPEND | LOCK_EX);
    error_log("Dashboard stats error: " . $e->getMessage());
    $stats = [
        'total_personnel' => 0,
        'departments' => 0,
        'pending_leaves' => 0,
        'currently_on_leave' => 0
    ];
}

// Simple permission check function
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_' . $module . '_hr';
    return in_array($permission, $permissions) || in_array('Administrator', $permissions);
}

// Logging functions are available from LoggingWrapper.php

// Log dashboard access
log_page_access('dashboard', [
    'description' => 'Dashboard loaded successfully',
    'employee_id' => $employee_id
]);

// Build header content
$right_content = build_header_content([], true);

// Log header content build
log_user_action('UI_INTERACTION', [
    'element' => 'header',
    'action' => 'build',
    'description' => 'Header content built successfully'
]);

// Build the main content
ob_start();
?>

<!-- Display approval message if redirected from approval -->
<?php if (isset($_SESSION['redirect_after_approval']) && $_SESSION['redirect_after_approval'] && isset($_SESSION['approval_message'])): ?>
    <div class="alert success" style="margin-bottom: 1rem;">
        <i class="fa-solid fa-check-circle" aria-hidden="true"></i>
        <?= htmlspecialchars($_SESSION['approval_message']) ?>
    </div>
    <?php 
    // Clear the session variables after displaying
    unset($_SESSION['redirect_after_approval']);
    unset($_SESSION['approval_message']);
    ?>
<?php endif; ?>

<main class="container" id="main-content">
    <!-- Dashboard Stats - RESTRICTED ACCESS -->
    <?php if (isset($can_view_dashboard_kpis) && $can_view_dashboard_kpis): ?>
    <section class="row g-4 mb-4" aria-label="Sistem İstatistikleri">
        <div class="col-12 col-md-6 col-lg-3">
            <div class="card h-100 border-0 shadow-primary bg-primary">
                <div class="card-body text-center p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h6 class="card-subtitle mb-0 text-light opacity-75 text-uppercase fw-medium small">Aktif Personel Sayısı</h6>
                        <div class="rounded p-2">
                            <i class="fa-solid fa-user-check text-light fa-lg" aria-hidden="true"></i>
                        </div>
                    </div>
                    <h2 class="card-title text-light mb-0 fw-bold display-4"><?= $stats['active_personnel'] ?></h2>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-lg-3">
            <div class="card h-100 border-0 shadow-medium bg-dark">
                <div class="card-body text-center p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h6 class="card-subtitle mb-0 text-light opacity-75 text-uppercase fw-medium small">Aktif Demirbaş Sayısı</h6>
                        <div class="rounded p-2">
                            <i class="fa-solid fa-laptop text-light fa-lg" aria-hidden="true"></i>
                        </div>
                    </div>
                    <h2 class="card-title text-light mb-0 fw-bold display-4"><?= $stats['active_assets'] ?></h2>
                </div>
            </div>
        </div>

        <?php if (in_array('view_bekleyen_izinler_list_hr', $permissions) || in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) || in_array('Administrator', $permissions)): ?>
        <div class="col-12 col-md-6 col-lg-3">
            <div class="card h-100 border-0 shadow-primary bg-primary">
                <div class="card-body text-center p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h6 class="card-subtitle mb-0 text-light opacity-75 text-uppercase fw-medium small">Bekleyen İzinler</h6>
                        <div class="rounded p-2">
                            <i class="fa-solid fa-calendar-days text-light fa-lg" aria-hidden="true"></i>
                        </div>
                    </div>
                    <h2 class="card-title text-light mb-0 fw-bold display-4"><?= $stats['pending_leaves'] ?></h2>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="col-12 col-md-6 col-lg-3">
            <div class="card h-100 border-0 shadow-dark bg-dark position-relative">
                <div class="card-body text-center p-4">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <h6 class="card-subtitle mb-0 text-light opacity-75 text-uppercase fw-medium small">Şu Anda İzinde Olanlar</h6>
                        <div class="rounded p-2">
                            <i class="fa-solid fa-user-clock text-light fa-lg" aria-hidden="true"></i>
                        </div>
                    </div>
                    <h2 class="card-title text-light mb-0 fw-bold display-4"><?= $stats['currently_on_leave'] ?></h2>
                </div>
                <?php if (in_array('view_sensitive_analytics_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                <div class="position-absolute top-0 end-0 p-2">
                    <div class="position-relative">
                        <a href="analytics.php" class="btn btn-primary btn-sm rounded-circle border-0 shadow-primary" title="Analitik Detayları" id="analytics-btn">
                            <i class="fa-solid fa-plus text-light" aria-hidden="true"></i>
                        </a>
                        <div class="analytics-tooltip position-absolute top-0 start-100 ms-2 bg-dark text-light px-2 py-1 rounded small" style="white-space: nowrap; z-index: 1000; opacity: 0; transition: opacity 0.3s ease;">
                            Analitik paneli
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Quick Actions -->
    <section class="mt-5 mb-4" aria-label="Hızlı Erişim">
        <div class="row g-4">
                <?php if (in_array('view_personnel_list_hr', $permissions) || in_array('create_new_personnel_hr', $permissions) || in_array('edit_any_personnel_hr', $permissions) || in_array('delete_any_personnel_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="personnel_list.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-users text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Personel</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('view_departments_list_hr', $permissions) || in_array('create_new_department_hr', $permissions) || in_array('edit_any_department_hr', $permissions) || in_array('delete_any_department_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="departman_list.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-building text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Departmanlar</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('view_personnel_izin_durumu_list_hr', $permissions) || in_array('view_bekleyen_izinler_list_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="izinler.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-calendar-days text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">İzinler</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('make_izin_talebi_for_any_user_hr', $permissions) || in_array('make_izin_talebi_your_my_user_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="izin_talep.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-paper-plane text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">İzin Talebi</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('view_bekleyen_izinler_list_hr', $permissions) || in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="bekleyen_izinler.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-clock text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Bekleyen İzinler</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('edit_any_department_hr', $permissions) || in_array('Administrator', $permissions) || in_array('can_add_a_new_demirbas_but_not_edit_or_delete_other_demirbas_if_not_created_by_same_user_hr', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="demirbas_manage.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-boxes text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Demirbaşlar</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php 
                // Check logs permission - only show for users with full logs view permission
                if (in_array('view_logs_page_in_full_hr', $permissions) || in_array('Administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="log.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-file-alt text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Loglar</span>
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (in_array('view_hr_control_center_hr', $permissions) || in_array('Administrator', $permissions) || in_array('system_administrator', $permissions)): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <a href="hr_control_center.php" class="btn btn-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                            <i class="fa-solid fa-cogs text-light fa-2x mb-3" aria-hidden="true"></i>
                            <span class="text-light fw-medium">Kullanıcı Eşleştirme</span>
                        </a>
                    </div>
                <?php endif; ?>

                <!-- User Data Access - Integrated into main grid -->
                <div class="col-12 col-md-6 col-lg-4">
                    <a href="kullanici_bilgileri.php" class="btn btn-dark w-100 h-100 d-flex flex-column align-items-center justify-content-center p-4 text-decoration-none">
                        <i class="fa-solid fa-user text-light fa-2x mb-3" aria-hidden="true"></i>
                        <span class="text-light fw-medium">Kullanıcı Bilgileri</span>
                    </a>
                </div>
        </div>
    </section>
</main>

<?php
$content = ob_get_clean();

// Log successful page render to dashboardlogs.log
$render_log = sprintf(
    "[%s] Dashboard page rendered successfully - Employee ID: %s, Content length: %d bytes\n",
    date('Y-m-d H:i:s'),
    $employee_id,
    strlen($content)
);
file_put_contents($dashboard_log_file, $render_log, FILE_APPEND | LOCK_EX);

// Log final activity before rendering
log_user_action('PAGE_RENDER', [
    'page' => 'dashboard',
    'description' => 'Page content prepared for rendering'
]);

// Use the unified render_full_page function with proper CSS loading
try {
    render_full_page(
        'İnsan Kaynakları Modülü',
        $content,
        true,   // show_header
        '',     // back_link (dashboard doesn't need back link)
        true,   // show_logout
        $right_content,
        'container',
        '',     // additional_js
        ''      // additional_css
    );
    
    // Log successful render
    log_user_action('PAGE_RENDER_SUCCESS', [
        'page' => 'dashboard',
        'description' => 'Page rendered successfully'
    ]);
    
} catch (Exception $e) {
    // Log render error
    $render_error_log = sprintf(
        "[%s] Dashboard render error: %s\n",
        date('Y-m-d H:i:s'),
        $e->getMessage()
    );
    file_put_contents($dashboard_log_file, $render_error_log, FILE_APPEND | LOCK_EX);
    
    // Fallback display
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Dashboard Error - YUNUS ERP HR</title>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
    </head>
    <body>
        <main class='container'>
            <article class='card'>
                <header>
                    <hgroup>
                        <h1><i class='fa-solid fa-exclamation-triangle' aria-hidden='true'></i> Dashboard Hatası</h1>
                        <p>Dashboard yüklenirken bir hata oluştu. Lütfen tekrar deneyin.</p>
                    </hgroup>
                </header>
                <div class='action-buttons'>
                    <a href='dashboard.php' role='button' class='primary'>
                        <i class='fa-solid fa-redo' aria-hidden='true'></i> Tekrar Dene
                    </a>
                </div>
            </article>
        </main>
    </body>
    </html>";
    
    error_log("Dashboard render error: " . $e->getMessage());
}
?>

<script>
// Show analytics tooltip once per session
document.addEventListener('DOMContentLoaded', function() {
    const analyticsBtn = document.getElementById('analytics-btn');
    const tooltip = document.querySelector('.analytics-tooltip');
    
    if (analyticsBtn && tooltip) {
        // Check if tooltip has been shown in this session
        const tooltipShown = sessionStorage.getItem('analytics_tooltip_shown');
        
        if (!tooltipShown) {
            // Show tooltip after a brief delay
            setTimeout(function() {
                tooltip.style.opacity = '1';
            }, 500);
            
            // Hide tooltip after 10 seconds
            setTimeout(function() {
                tooltip.style.opacity = '0';
            }, 10500);
            
            // Mark as shown in session storage
            sessionStorage.setItem('analytics_tooltip_shown', 'true');
        }
    }
});
</script> 