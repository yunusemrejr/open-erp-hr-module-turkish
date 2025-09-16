<?php
/**
 * YUNUS ERP HR System - Department List
 * Uses session-based authentication system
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
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'] ?? ($_SESSION['hub_permissions'] ?? []);
    $user = $_SESSION['user'] ?? [];
    error_log("Department list access: Employee ID $employee_id authenticated successfully");
} else {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Derive capability flags from session permissions
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$canReadDepartment = $hasAdmin || in_array('view_departments_list_hr', $permissions ?? []);
$can_create = $hasAdmin || in_array('create_new_department_hr', $permissions ?? []);
$can_update = $hasAdmin || in_array('edit_any_department_hr', $permissions ?? []);
$can_delete = $hasAdmin || in_array('delete_any_department_hr', $permissions ?? []);
$can_manage_staff = $hasAdmin || in_array('edit_any_department_hr', $permissions ?? []);
$can_view_budget = $hasAdmin || in_array('view_department_details_hr', $permissions ?? []);
$can_update_budget = $hasAdmin || in_array('edit_any_department_hr', $permissions ?? []);

// Check if user has department view permission
if (!$canReadDepartment) {
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <script src='https://cdn.tailwindcss.com'></script>
    </head>
    <body>
        <div>
            <div>
                <div>
                    <i></i>
                </div>
                <h1>Erişim Reddedildi</h1>
                <p>Departman listesini görüntüleme izniniz bulunmamaktadır.</p>
            </div>
            <div>
                <a href='dashboard.php'>
                    <i></i>
                    Dashboard'a Dön
                </a>
            </div>
        </div>
    </body>
    </html>";
    exit;
}

// Include required files
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('departman_list');
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/footer.php';

// Permission check functions - Session-based (no database queries)
function has_erp_permission($module, $action) {
    global $permissions;
    $permission = $action . '_department_hr';
    return in_array($permission, $permissions) || in_array('Administrator', $permissions);
}

function is_administrator() {
    global $permissions;
    return in_array('Administrator', $permissions);
}

// Get department data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');
    $stmt = $pdo->query('SELECT * FROM departman ORDER BY CASE WHEN ad LIKE ".%" THEN 1 ELSE 0 END, ad');
    $departman_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Extract company information from freeentry JSON for each department
    foreach ($departman_list as &$departman) {
        $freeentry = json_decode($departman['freeentry'] ?? '{}', true) ?: [];
        $departman['sirket_adi'] = $freeentry['sirket_adi'] ?? 'YUNUS ERP HR';
        $departman['company_id'] = $freeentry['company_id'] ?? null;
    }
    unset($departman);
} catch (Exception $e) {
    error_log("Database error in department list: " . $e->getMessage());
    $departman_list = [];
}

// Debug: Log permissions for troubleshooting
error_log("User permissions for department list: " . implode(', ', $permissions));
error_log("Can create: " . ($can_create ? 'true' : 'false'));
error_log("Can update: " . ($can_update ? 'true' : 'false'));
error_log("Can delete: " . ($can_delete ? 'true' : 'false'));

// Header buttons following navbar design rules - white text, transparent background, no borders
$header_buttons = [];
if ($can_create) {
    $header_buttons[] = [
        'href' => 'departman_edit.php?action=create',
        'icon' => 'fa-plus',
        'class' => 'btn btn-sm text-light bg-transparent border-0',
        'title' => 'Yeni departman oluştur'
    ];
}
if ($can_update) {
    $header_buttons[] = [
        'href' => 'demirbas_manage.php',
        'icon' => 'fa-toolbox',
        'class' => 'btn btn-sm text-light bg-transparent border-0',
        'title' => 'Demirbaşları yönet'
    ];
    // Add Identity button next to Assets button for company profile access
    if ($canReadDepartment) {
        $header_buttons[] = [
            'href' => 'company_profile.php',
            'icon' => 'fa-id-card',
            'class' => 'btn btn-sm text-light bg-transparent border-0',
            'title' => 'Şirket profili görüntüle'
        ];
    }
}
$right_content = build_header_content($header_buttons);

// Build the main content
$debugMode = isset($_GET['debug']) && $_GET['debug'] === '1';
if ($debugMode) {
    $perm_text = is_array($permissions) ? implode(', ', $permissions) : '(no permissions)';
    $right_content .= "<article class='card' style='max-width: 420px;'>"
        . "<header><hgroup><h4>Debug</h4><h3>Dept Perms</h3></hgroup></header>"
        . "<dl style='font-size: .85rem'>"
        . "<dt>hasAdmin</dt><dd>" . ($hasAdmin ? 'true' : 'false') . "</dd>"
        . "<dt>canRead</dt><dd>" . ($canReadDepartment ? 'true' : 'false') . "</dd>"
        . "<dt>canCreate</dt><dd>" . ($can_create ? 'true' : 'false') . "</dd>"
        . "<dt>canUpdate</dt><dd>" . ($can_update ? 'true' : 'false') . "</dd>"
        . "<dt>canDelete</dt><dd>" . ($can_delete ? 'true' : 'false') . "</dd>"
        . "<dt>session perms</dt><dd style='white-space: normal'>" . htmlspecialchars($perm_text) . "</dd>"
        . "</dl></article>";
}

ob_start();
?>
<div class="container-fluid">
    <!-- Statistics Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="card-title mb-1">Toplam Departman</h4>
                            <h2 class="display-4 mb-0"><?= count($departman_list) ?></h2>
                        </div>
                        <div class="text-end">
                            <i class="fa-solid fa-building fa-3x text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Department Records Section -->
    <div class="card bg-light text-dark">
        <div class="card-body">
            <?php if (empty($departman_list)): ?>
                <div class="text-center py-5">
                    <i class="fa-solid fa-building fa-4x text-secondary mb-3"></i>
                    <h3 class="text-secondary">Henüz departman kaydı yok</h3>
                    <?php if ($can_create): ?>
                        <a href="departman_edit.php?action=create" class="btn btn-primary btn-lg">
                            <i class="fa-solid fa-plus me-2"></i> İlk Departmanı Ekle
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="bg-primary text-light">
                            <tr>
                                <th scope="col" class="w-60">ID</th>
                                <th scope="col" style="min-width: 200px;">Departman Adı</th>
                                <th scope="col" style="width: 80px;">Kod</th>
                                <th scope="col" class="w-140">Vergi No</th>
                                <th scope="col">Şirket</th>
                                <th scope="col">Açıklama</th>
                                <th scope="col" class="w-200">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($departman_list as $departman): ?>
                                <tr>
                                    <td>
                                        <span class="badge badge-primary px-2 py-1">
                                            <?= htmlspecialchars($departman['departmanid']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="departman_edit.php?id=<?= $departman['departmanid'] ?>" 
                                           class="text-primary text-decoration-none fw-medium d-block text-truncate" 
                                           style="max-width: 200px;" 
                                           title="<?= htmlspecialchars($departman['ad']) ?>">
                                            <i class="fa-solid fa-building text-muted me-2"></i>
                                            <?= htmlspecialchars($departman['ad']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <?php if ($departman['departman_kodu']): ?>
                                            <span class="badge badge-secondary px-2 py-1 font-monospace">
                                                <?= htmlspecialchars($departman['departman_kodu']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($departman['vergi_no']): ?>
                                            <span class="font-monospace">
                                                <?= htmlspecialchars($departman['vergi_no']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="text-primary fw-medium">
                                            <i class="fa-solid fa-building me-1"></i>
                                            <?= htmlspecialchars($departman['sirket_adi']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="text-truncate max-width-200" title="<?= htmlspecialchars($departman['aciklama'] ?? '') ?>">
                                            <?= htmlspecialchars($departman['aciklama'] ?? 'Açıklama yok') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <a href="departman_edit.php?id=<?= $departman['departmanid'] ?>&action=view" 
                                           class="btn btn-outline-primary btn-sm" 
                                           title="Departmanı görüntüle">
                                            <i class="fa-solid fa-eye me-1"></i> Görüntüle
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();

// Render the full page with standardized header
render_full_page('Departman Listesi', $content, true, 'dashboard.php', true, $right_content, 'container', '', '');
?> 