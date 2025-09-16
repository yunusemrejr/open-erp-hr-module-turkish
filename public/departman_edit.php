<?php
/**
 * YUNUS ERP HR System - Department Edit Management
 * Uses global authentication system with reliable session checking
 */

// Start session
session_start();

// Start output buffering immediately to capture all output
ob_start();

// Load configuration
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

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
    error_log("Department edit access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to global auth
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/Permissions.php';
require_once __DIR__ . '/../includes/footer.php';

// Initialize database connection
$dbManager = DatabaseManager::getInstance();
$pdo = $dbManager->getConnection('main');

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

// Use centralized permission helpers
$id = isset($_GET['id']) && is_numeric($_GET['id']) && $_GET['id'] > 0 ? (int)$_GET['id'] : null;
$action = $_GET['action'] ?? null;

// Derive capability flags from session permissions (read implied by any CRUD or admin)
$hasAdmin = in_array('Administrator', $permissions ?? []);
$canReadDepartment = $hasAdmin || in_array('view_department_details_hr', $permissions ?? []);
$canCreateDepartment = $hasAdmin || in_array('create_new_department_hr', $permissions ?? []);
$canUpdateDepartment = $hasAdmin || in_array('edit_any_department_hr', $permissions ?? []);
$canDeleteDepartment = $hasAdmin || in_array('delete_any_department_hr', $permissions ?? []);
$canViewCompanyDocuments = $hasAdmin || in_array('view_departments_list_hr', $permissions ?? []) || in_array('view_company_profile', $permissions ?? []);

// Check permissions based on action - using actual permission names from session
if ($action === 'create') {
    if (!$canCreateDepartment) {
        // Log permission denial for audit trail
        log_unauthorized_access('departman_edit', 'create', 'Required permission: create_new_department_hr', [
            'required_permission' => 'create_new_department_hr',
            'user_permissions' => $permissions,
            'page' => 'departman_edit.php',
            'action' => 'create',
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "<div class='container mt-5'><div class='card border-danger'><div class='card-body text-center p-4'>";
        echo "<i class='fa-solid fa-exclamation-triangle fa-3x text-danger mb-3'></i>";
        echo "<h1>Erişim Reddedildi</h1>";
        echo "<p>Departman oluşturma izniniz yok.</p>";
        echo "<a href='departman_list.php' class='btn btn-secondary'><i class='fa-solid fa-arrow-left'></i> Listeye Dön</a>";
        echo "</div></div></div>";
        exit;
    }
} elseif ($action === 'edit') {
    if (!$canUpdateDepartment) {
        // Log permission denial for audit trail
        log_unauthorized_access('departman_edit', 'edit', 'Required permission: edit_any_department_hr', [
            'required_permission' => 'edit_any_department_hr',
            'user_permissions' => $permissions,
            'page' => 'departman_edit.php',
            'action' => 'edit',
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "<div class='container mt-5'><div class='card border-danger'><div class='card-body text-center p-4'>";
        echo "<i class='fa-solid fa-exclamation-triangle fa-3x text-danger mb-3'></i>";
        echo "<h1>Erişim Reddedildi</h1>";
        echo "<p>Departman düzenleme izniniz yok.</p>";
        echo "<a href='departman_list.php' class='btn btn-secondary'><i class='fa-solid fa-arrow-left'></i> Listeye Dön</a>";
        echo "</div></div></div>";
        exit;
    }
} elseif ($action === 'delete') {
    if (!$canDeleteDepartment) {
        // Log permission denial for audit trail
        log_unauthorized_access('departman_edit', 'delete', 'Required permission: delete_any_department_hr', [
            'required_permission' => 'delete_any_department_hr',
            'user_permissions' => $permissions,
            'page' => 'departman_edit.php',
            'action' => 'delete',
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "<div class='container mt-5'><div class='card border-danger'><div class='card-body text-center p-4'>";
        echo "<i class='fa-solid fa-exclamation-triangle fa-3x text-danger mb-3'></i>";
        echo "<h1>Erişim Reddedildi</h1>";
        echo "<p>Departman silme izniniz yok.</p>";
        echo "<a href='departman_list.php' class='btn btn-secondary'><i class='fa-solid fa-arrow-left'></i> Listeye Dön</a>";
        echo "</div></div></div>";
        exit;
    }
} elseif ($action === 'view') {
    if (!$canReadDepartment) {
        // Log permission denial for audit trail
        log_unauthorized_access('departman_edit', 'view', 'Required permission: view_department_details_hr', [
            'required_permission' => 'view_department_details_hr',
            'user_permissions' => $permissions,
            'page' => 'departman_edit.php',
            'action' => 'view',
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "<div class='container mt-5'><div class='card border-danger'><div class='card-body text-center p-4'>";
        echo "<i class='fa-solid fa-exclamation-triangle fa-3x text-danger mb-3'></i>";
        echo "<h1>Erişim Reddedildi</h1>";
        echo "<p>Departman görüntüleme izniniz yok.</p>";
        echo "<a href='departman_list.php' class='btn btn-secondary'><i class='fa-solid fa-arrow-left'></i> Listeye Dön</a>";
        echo "</div></div></div>";
        exit;
    }
} else {
    if (!$canReadDepartment) {
        // Log permission denial for audit trail
        log_unauthorized_access('departman_edit', 'view', 'Required permission: view_department_details_hr', [
            'required_permission' => 'view_department_details_hr',
            'user_permissions' => $permissions,
            'page' => 'departman_edit.php',
            'action' => $action ?? 'unknown',
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);

        http_response_code(403);
        echo "<div class='container mt-5'><div class='card border-danger'><div class='card-body text-center p-4'>";
        echo "<i class='fa-solid fa-exclamation-triangle fa-3x text-danger mb-3'></i>";
        echo "<h1>Erişim Reddedildi</h1>";
        echo "<p>Departman görüntüleme izniniz yok.</p>";
        echo "<a href='departman_list.php' class='btn btn-secondary'><i class='fa-solid fa-arrow-left'></i> Listeye Dön</a>";
        echo "</div></div></div>";
        exit;
    }
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Log form submission
    log_form_submission('department_edit', [
        'action' => $action,
        'department_id' => $id,
        'ad' => $_POST['ad'] ?? '',
        'aciklama' => $_POST['aciklama'] ?? ''
    ]);
    
    $ad = $_POST['ad'] ?? '';
    $company_id = (int)($_POST['company_id'] ?? 1);
    $aciklama = $_POST['aciklama'] ?? null;
    $departman_kodu = $_POST['departman_kodu'] ?? '';
    $ticaret_sicil_no = $_POST['ticaret_sicil_no'] ?? '';
    $vergi_no = $_POST['vergi_no'] ?? '';
    $mersis = $_POST['mersis'] ?? '';
    $kayitli_adres = $_POST['kayitli_adres'] ?? '';
    $ticaret_sicil_odasi = $_POST['ticaret_sicil_odasi'] ?? '';
    $vergi_dairesi = $_POST['vergi_dairesi'] ?? '';
    $notlar = $_POST['notlar'] ?? '';

    // Get company profile data for auto-population logic
    $sirket_adi = 'YUNUS ERP HR'; // default
    $company_profile_data = null;
    try {
        $company_stmt = $pdo->prepare('SELECT * FROM company_profile WHERE company_id = ? AND is_active = 1');
        $company_stmt->execute([$company_id]);
        $company_profile_data = $company_stmt->fetch(PDO::FETCH_ASSOC);
        if ($company_profile_data) {
            $sirket_adi = $company_profile_data['company_name'];
        }
    } catch (Exception $e) {
        error_log("Error fetching company profile: " . $e->getMessage());
    }

    // Auto-populate legal information from company profile if available
    if ($company_profile_data) {
        // Map form fields to company profile fields
        $legal_field_mapping = [
            'ticaret_sicil_no' => 'trade_registry_number',
            'vergi_no' => 'tax_number',
            'mersis' => 'mersis_number',
            'vergi_dairesi' => 'tax_office',
            'ticaret_sicil_odasi' => 'chamber_of_commerce',
            'kayitli_adres' => 'registered_address'
        ];

        // Override POST data with company profile data if fields are empty or match
        foreach ($legal_field_mapping as $form_field => $profile_field) {
            $posted_value = $_POST[$form_field] ?? '';
            $profile_value = $company_profile_data[$profile_field] ?? '';

            // If the field is empty in POST or matches the company profile, use company profile value
            if (empty($posted_value) || $posted_value === $profile_value) {
                $_POST[$form_field] = $profile_value;
            }
        }
    }

    // Re-assign variables after potential auto-population
    $ticaret_sicil_no = $_POST['ticaret_sicil_no'] ?? '';
    $vergi_no = $_POST['vergi_no'] ?? '';
    $mersis = $_POST['mersis'] ?? '';
    $kayitli_adres = $_POST['kayitli_adres'] ?? '';
    $ticaret_sicil_odasi = $_POST['ticaret_sicil_odasi'] ?? '';
    $vergi_dairesi = $_POST['vergi_dairesi'] ?? '';

    if ($action === 'create') {
        $freeentry = json_encode([
            'sirket_adi' => $sirket_adi,
            'company_id' => $company_id,
            'olusturma_tarihi' => date('Y-m-d H:i:s'),
            'olusturan_kullanici' => $_SESSION['user']['kullaniciadi'] ?? 'sistem'
        ]);

        // Get next ID for departman table
        $id_stmt = $pdo->query("SELECT COALESCE(MAX(departmanid), 0) + 1 as next_id FROM departman");
        $next_id = $id_stmt->fetch()['next_id'];

        $stmt = $pdo->prepare('INSERT INTO departman (departmanid, ad, aciklama, departman_kodu, ticaret_sicil_no, vergi_no, mersis, kayitli_adres, ticaret_sicil_odasi, vergi_dairesi, notlar, freeentry) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$next_id, $ad, $aciklama, $departman_kodu, $ticaret_sicil_no, $vergi_no, $mersis, $kayitli_adres, $ticaret_sicil_odasi, $vergi_dairesi, $notlar, $freeentry]);

        // Log the department creation
        log_db_operation('INSERT', 'departman', $next_id, null, [
            'ad' => $ad,
            'aciklama' => $aciklama,
            'freeentry' => $freeentry
        ]);

        // Log form action for department creation
        try {
            $newDepartmentData = [
                'ad' => $ad,
                'aciklama' => $aciklama,
                'departman_kodu' => $departman_kodu,
                'ticaret_sicil_no' => $ticaret_sicil_no,
                'vergi_no' => $vergi_no,
                'mersis' => $mersis,
                'kayitli_adres' => $kayitli_adres,
                'ticaret_sicil_odasi' => $ticaret_sicil_odasi,
                'vergi_dairesi' => $vergi_dairesi,
                'notlar' => $notlar,
                'freeentry' => $freeentry
            ];

            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'department_name' => $ad,
                'company_id' => $company_id
            ];

            $formLogger->logCreate(
                'departman_edit',
                'departman',
                $next_id,
                $newDepartmentData,
                $additionalData
            );
        } catch (Exception $e) {
            error_log("Department creation logging failed: " . $e->getMessage());
        }

        $message = 'Departman başarıyla eklendi.';
    } elseif ($action === 'edit' && $id) {
        // Capture old department data for logging
        $oldDepartmentData = $departman;

        // Get existing freeentry data and update company info
        $existing_freeentry = json_decode($departman['freeentry'] ?? '{}', true) ?: [];
        $existing_freeentry['sirket_adi'] = $sirket_adi;
        $existing_freeentry['company_id'] = $company_id;

        $stmt = $pdo->prepare('UPDATE departman SET ad=?, aciklama=?, departman_kodu=?, ticaret_sicil_no=?, vergi_no=?, mersis=?, kayitli_adres=?, ticaret_sicil_odasi=?, vergi_dairesi=?, notlar=?, freeentry=? WHERE departmanid=?');
        $stmt->execute([$ad, $aciklama, $departman_kodu, $ticaret_sicil_no, $vergi_no, $mersis, $kayitli_adres, $ticaret_sicil_odasi, $vergi_dairesi, $notlar, json_encode($existing_freeentry), $id]);

        // Log the department update
        log_db_operation('UPDATE', 'departman', $id, $departman, [
            'ad' => $ad,
            'aciklama' => $aciklama,
            'freeentry' => json_encode($existing_freeentry)
        ]);

        // Log form action for department update
        try {
            $newDepartmentData = [
                'ad' => $ad,
                'aciklama' => $aciklama,
                'departman_kodu' => $departman_kodu,
                'ticaret_sicil_no' => $ticaret_sicil_no,
                'vergi_no' => $vergi_no,
                'mersis' => $mersis,
                'kayitli_adres' => $kayitli_adres,
                'ticaret_sicil_odasi' => $ticaret_sicil_odasi,
                'vergi_dairesi' => $vergi_dairesi,
                'notlar' => $notlar,
                'freeentry' => json_encode($existing_freeentry)
            ];

            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'department_id' => $id,
                'department_name' => $ad,
                'company_id' => $company_id
            ];

            $formLogger->logUpdate(
                'departman_edit',
                'departman',
                $id,
                $oldDepartmentData,
                $newDepartmentData,
                $additionalData
            );
        } catch (Exception $e) {
            error_log("Department update logging failed: " . $e->getMessage());
        }

        $message = 'Departman güncellendi.';
    } elseif ($action === 'delete' && $id) {
        // Capture old department data for logging before deletion
        $oldDepartmentData = $departman;

        $stmt = $pdo->prepare('DELETE FROM departman WHERE departmanid=?');
        $stmt->execute([$id]);

        // Log the department deletion
        log_db_operation('DELETE', 'departman', $id, $departman, null);

        // Log form action for department deletion
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'department_id' => $id,
                'department_name' => $oldDepartmentData['ad'] ?? 'Unknown',
                'company_id' => $oldDepartmentData['company_id'] ?? null
            ];

            $formLogger->logDelete(
                'departman_edit',
                'departman',
                $id,
                $oldDepartmentData,
                $additionalData
            );
        } catch (Exception $e) {
            error_log("Department deletion logging failed: " . $e->getMessage());
        }

        $message = 'Departman silindi.';
    }
    header('Location: departman_list.php');
    exit;
}

$departman = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM departman WHERE departmanid=?');
    $stmt->execute([$id]);
    $departman = $stmt->fetch(PDO::FETCH_ASSOC);

    // Extract company info from freeentry JSON for backward compatibility
    if ($departman) {
        $freeentry = json_decode($departman['freeentry'] ?? '{}', true) ?: [];
        $departman['sirket_adi'] = $freeentry['sirket_adi'] ?? 'YUNUS ERP HR';
        $departman['olusturma_tarihi'] = $freeentry['olusturma_tarihi'] ?? '';
        $departman['olusturan_kullanici'] = $freeentry['olusturan_kullanici'] ?? '';
        $departman['company_id'] = $freeentry['company_id'] ?? null;
    }
}

// Get available companies from company_profile table
$available_companies = [];
$company_profiles = [];
try {
    // Get companies with their profile data
    $stmt = $pdo->query('SELECT * FROM company_profile WHERE is_active = 1 ORDER BY company_name');
    $available_companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Create a lookup array for company profiles
    foreach ($available_companies as $company) {
        $company_profiles[$company['company_id']] = $company;
    }
} catch (Exception $e) {
    error_log("Error fetching companies: " . $e->getMessage());
    // Fallback to default if table doesn't exist yet
    $available_companies = [
        ['company_id' => 1, 'company_name' => 'YUNUS ERP HR', 'short_name' => 'YUNUS ERP HR'],
        ['company_id' => 2, 'company_name' => 'example_company YUNUSEMREJR ERP HR EXAMPLE COMPANY ', 'short_name' => 'example_company DİJİTAL']
    ];
    $company_profiles = [];
}

// Fetch company documents if viewing a department with a company_id
$company_documents = [];
$document_types = [
    'signature_circular' => 'İmza Sirküleri',
    'articles_of_association' => 'Ana Sözleşme',
    'tax_certificate' => 'Vergi Belgesi',
    'other' => 'Diğer'
];

if ($action === 'view' && $departman && isset($departman['company_id']) && $departman['company_id'] && $canViewCompanyDocuments) {
    try {
        $stmt = $pdo->prepare('
            SELECT * FROM company_documents
            WHERE company_id = ? AND is_active = 1
            ORDER BY document_type, document_name
        ');
        $stmt->execute([$departman['company_id']]);
        $company_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get custom document types for this company
        $stmt = $pdo->prepare('SELECT DISTINCT document_type FROM company_documents WHERE company_id = ? AND is_active = 1');
        $stmt->execute([$departman['company_id']]);
        $existing_types = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($existing_types as $type) {
            if (!in_array($type, ['signature_circular', 'articles_of_association', 'tax_certificate', 'other'])) {
                $document_types[$type] = ucwords(str_replace(['_', '-'], ' ', $type));
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching company documents: " . $e->getMessage());
        $company_documents = [];
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/functions.php';

// Set title based on action
$title = '';
if ($action === 'create') {
    $title = 'Yeni Departman';
} elseif ($action === 'edit') {
    $title = 'Departman Düzenle';
} elseif ($action === 'delete') {
    $title = 'Departman Sil';
} elseif ($action === 'view') {
    $title = 'Departman Görüntüle';
} else {
    $title = 'Departman Detay';
}

// Build header buttons based on action
$header_buttons = [];
if ($action === 'create') {
    $header_buttons[] = [
        'href' => 'departman_list.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn btn-outline-secondary',
        'title' => 'Departman listesine dön'
    ];
} elseif ($action === 'edit') {
    $header_buttons[] = [
        'href' => 'departman_list.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn btn-outline-secondary',
        'title' => 'Departman listesine dön'
    ];
    $header_buttons[] = [
        'href' => 'departman_edit.php?id=' . $id . '&action=view',
        'icon' => 'fa-eye',
        'class' => 'btn btn-outline-secondary',
        'title' => 'Departmanı görüntüle'
    ];
} elseif ($action === 'view') {
    $header_buttons[] = [
        'href' => 'departman_list.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn btn-outline-secondary',
        'title' => 'Departman listesine dön'
    ];
    if (in_array('edit_any_department_hr', $permissions) || in_array('Administrator', $permissions)) {
        $header_buttons[] = [
            'href' => 'departman_edit.php?id=' . $id . '&action=edit',
            'icon' => 'fa-edit',
            'class' => 'btn btn-primary',
            'title' => 'Departmanı düzenle'
        ];
    }
}

$right_content = build_header_content($header_buttons);

// Build the main content
?>
        <?php if (($action === 'edit' || $action === 'delete') && !$id): ?>
            <div class="card border-danger">
                <div class="card-body text-center p-4">
                    <i class="fa-solid fa-exclamation-triangle fa-3x text-danger mb-3"></i>
                    <h3>Geçersiz ID</h3>
                    <p>Geçersiz veya eksik departman ID'si.</p>
                    <a href="departman_list.php" class="btn btn-secondary">
                        <i class="fa-solid fa-arrow-left"></i>
                        Listeye Dön
                    </a>
                </div>
            </div>
        <?php elseif ($action === 'view' && !$id): ?>
            <!-- View mode without ID - show search/list interface -->
            <div class="card">
                <div class="card-body text-center p-4">
                    <i class="fa-solid fa-search fa-3x text-primary mb-3"></i>
                    <h3>Departman Görüntüle</h3>
                    <p>Görüntülemek istediğiniz departmanı seçin veya arama yapın.</p>
                    <div class="d-flex gap-3 justify-content-center mt-4">
                        <a href="departman_list.php" class="btn btn-primary">
                            <i class="fa-solid fa-list"></i>
                            Departman Listesi
                        </a>
                        <a href="departman_edit.php?action=create" class="btn btn-outline-secondary">
                            <i class="fa-solid fa-plus"></i>
                            Yeni Departman
                        </a>
                    </div>
                </div>
            </div>
        <?php elseif ($action === 'create' || ($action === 'edit' && $departman)): ?>
            <div class="row">
                <div class="col-12">
                    <h3 class="mb-4">
                        <?= $action === 'create' ? 'Yeni Departman Ekle' : 'Departman Bilgilerini Düzenle' ?>
                    </h3>
                </div>
                
                <form method="post" class="col-12">
                    <!-- Temel Bilgiler -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-info-circle"></i> Temel Bilgiler
                            </h4>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="ad" class="form-label">Departman Adı *</label>
                                    <input type="text" class="form-control" id="ad" name="ad" maxlength="100" required
                                           value="<?= htmlspecialchars($departman['ad'] ?? '') ?>">
                                    <div class="form-text">
                                        <span id="ad-count" class="char-counter">0</span>/100 karakter
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="company_id" class="form-label">Şirket Adı *</label>
                                    <select class="form-select" id="company_id" name="company_id" required>
                                        <option value="">Şirket Seçiniz...</option>
                                        <?php foreach ($available_companies as $company): ?>
                                            <option value="<?= $company['company_id'] ?>"
                                                    <?= (isset($departman['company_id']) && $departman['company_id'] == $company['company_id']) || (!isset($departman['company_id']) && $company['company_id'] == 1) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($company['company_name']) ?>
                                                <?php if ($company['short_name']): ?>
                                                    (<?= htmlspecialchars($company['short_name']) ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="departman_kodu" class="form-label">Departman Kod Adı</label>
                                    <input type="text" class="form-control" id="departman_kodu" name="departman_kodu" maxlength="20"
                                           value="<?= htmlspecialchars($departman['departman_kodu'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="aciklama" class="form-label">Açıklama</label>
                                    <textarea class="form-control" id="aciklama" name="aciklama" rows="3" maxlength="500"
                                              oninput="updateCharCount('aciklama', 500)"><?= htmlspecialchars($departman['aciklama'] ?? '') ?></textarea>
                                    <div class="form-text">
                                        <span id="aciklama-count">0</span>/500 karakter
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Yasal Bilgiler -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-gavel"></i> Yasal Bilgiler
                            </h4>
                            <small class="text-muted">
                                <i class="fa-solid fa-info-circle me-1"></i>
                                Şirket seçildiğinde bilgiler otomatik doldurulur
                            </small>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="ticaret_sicil_no" class="form-label">Ticaret Sicil No</label>
                                    <input type="text" class="form-control" id="ticaret_sicil_no" name="ticaret_sicil_no" maxlength="50"
                                           value="<?= htmlspecialchars($departman['ticaret_sicil_no'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="vergi_no" class="form-label">Vergi No</label>
                                    <input type="text" class="form-control" id="vergi_no" name="vergi_no" maxlength="20"
                                           value="<?= htmlspecialchars($departman['vergi_no'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="mersis" class="form-label">MERSİS</label>
                                    <input type="text" class="form-control" id="mersis" name="mersis" maxlength="30"
                                           value="<?= htmlspecialchars($departman['mersis'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="vergi_dairesi" class="form-label">Vergi Dairesi</label>
                                    <input type="text" class="form-control" id="vergi_dairesi" name="vergi_dairesi" maxlength="200"
                                           value="<?= htmlspecialchars($departman['vergi_dairesi'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="ticaret_sicil_odasi" class="form-label">Ticaret Sicil Odası</label>
                                    <input type="text" class="form-control" id="ticaret_sicil_odasi" name="ticaret_sicil_odasi" maxlength="200"
                                           value="<?= htmlspecialchars($departman['ticaret_sicil_odasi'] ?? '') ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Adres ve İletişim -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-map-marker-alt"></i> Adres ve İletişim
                            </h4>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="kayitli_adres" class="form-label">Kayıtlı Adres</label>
                                <textarea class="form-control" id="kayitli_adres" name="kayitli_adres" rows="3" maxlength="1000"
                                          oninput="updateCharCount('kayitli_adres', 1000)"><?= htmlspecialchars($departman['kayitli_adres'] ?? '') ?></textarea>
                                <div class="form-text">
                                    <span id="kayitli_adres-count">0</span>/1000 karakter
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Departman Notları -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-sticky-note"></i> Departman Notları
                            </h4>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="notlar" class="form-label">Notlar</label>
                                <textarea class="form-control" id="notlar" name="notlar" rows="4" maxlength="2000"
                                          placeholder="Departman ile ilgili ek notlarınızı buraya giriniz..."
                                          oninput="updateCharCount('notlar', 2000)"><?= htmlspecialchars($departman['notlar'] ?? '') ?></textarea>
                                <div class="form-text">
                                    <span id="notlar-count">0</span>/2000 karakter
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-3 justify-content-end align-items-center mt-4">
                        <a href="departman_list.php" class="btn btn-outline-secondary">
                            <i class="fa-solid fa-times" aria-hidden="true"></i>
                            İptal
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save" aria-hidden="true"></i>
                            <?= $action === 'create' ? 'Kaydet' : 'Güncelle' ?>
                        </button>
                    </div>
                </form>
            </div>
        <?php elseif ($action === 'delete' && $departman): ?>
            <div class="row">
                <div class="col-12">
                    <h3 class="mb-4">Departman Sil</h3>
                </div>
                
                <div class="col-12">
                    <div class="card border-danger">
                        <div class="card-header bg-danger text-white">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-exclamation-triangle"></i>
                                Silme İşlemini Onayla
                            </h4>
                        </div>
                        <div class="card-body">
                            <p class="mb-2"><strong><?= htmlspecialchars($departman['ad']) ?></strong></p>
                            <p class="mb-2">ID: <?= htmlspecialchars($departman['departmanid']) ?></p>
                            <?php if ($departman['aciklama']): ?>
                                <p class="mb-3">Açıklama: <?= htmlspecialchars($departman['aciklama']) ?></p>
                            <?php endif; ?>
                            
                            <form method="post">
                                <div class="d-flex gap-3 justify-content-end align-items-center mt-4">
                                    <a href="departman_list.php" class="btn btn-outline-secondary">
                                        <i class="fa-solid fa-times" aria-hidden="true"></i>
                                        Vazgeç
                                    </a>
                                    <button type="submit" class="btn btn-danger">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                        Evet, Sil
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php elseif ($action === 'view' && $departman): ?>
            <div class="row">
                <div class="col-12">
                    <h3 class="mb-4">
                        <i class="fa-solid fa-eye me-2"></i>
                        Departman Görüntüle: <?= htmlspecialchars($departman['ad']) ?>
                    </h3>
                </div>

                <form class="col-12" readonly>
                    <!-- Debug Info (remove in production) -->
                    <?php if (isset($_GET['debug']) && $_GET['debug'] === '1'): ?>
                    <div class="alert alert-info small">
                        <strong>Debug:</strong><br>
                        Company ID: <?= htmlspecialchars($departman['company_id'] ?? 'null') ?><br>
                        Available Companies: <?= count($company_profiles) ?><br>
                        Company Data Available: <?= isset($departman['company_id']) && isset($company_profiles[$departman['company_id']]) ? 'Yes' : 'No' ?>
                    </div>
                    <?php endif; ?>

                    <!-- Temel Bilgiler -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fa-solid fa-info-circle"></i> Temel Bilgiler
                            </h4>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Departman Adı</label>
                                    <div class="text-primary fs-5">
                                        <i class="fa-solid fa-building text-primary me-2"></i>
                                        <?= htmlspecialchars($departman['ad']) ?>
                                    </div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Şirket Adı</label>
                                    <div class="text-primary fs-5">
                                        <i class="fa-solid fa-building text-primary me-2"></i>
                                        <?= htmlspecialchars($departman['sirket_adi']) ?>
                                    </div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">Departman Kod Adı</label>
                                    <div class="font-monospace text-secondary">
                                        <?= htmlspecialchars($departman['departman_kodu'] ?: '-') ?>
                                    </div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-bold">ID</label>
                                    <div class="font-monospace text-secondary">
                                        <?= htmlspecialchars($departman['departmanid']) ?>
                                    </div>
                                </div>

                                <div class="col-12 mb-3">
                                    <label class="form-label fw-bold">Açıklama</label>
                                    <div class="text-secondary">
                                        <?= htmlspecialchars($departman['aciklama'] ?: 'Açıklama yok') ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                        <!-- Yasal Bilgiler -->
                        <?php
                        $company_data = null;
                        $has_legal_info = false;

                        // Try to get company data for legal information
                        if (isset($departman['company_id']) && isset($company_profiles[$departman['company_id']])) {
                            $company_data = $company_profiles[$departman['company_id']];
                            $has_legal_info = !empty($company_data['trade_registry_number']) ||
                                             !empty($company_data['tax_number']) ||
                                             !empty($company_data['mersis_number']) ||
                                             !empty($company_data['tax_office']) ||
                                             !empty($company_data['chamber_of_commerce']);
                        } elseif (!empty($company_profiles)) {
                            // Fallback: Use first available company if department doesn't have company_id
                            $first_company = reset($company_profiles);
                            $company_data = $first_company;
                            $has_legal_info = !empty($first_company['trade_registry_number']) ||
                                             !empty($first_company['tax_number']) ||
                                             !empty($first_company['mersis_number']) ||
                                             !empty($first_company['tax_office']) ||
                                             !empty($first_company['chamber_of_commerce']);
                        }

                        // Always show the section, even if empty
                        ?>
                        <div class="col-lg-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h3 class="h5 mb-0">
                                        <i class="fa-solid fa-gavel"></i>
                                        Yasal Bilgiler
                                    </h3>
                                    <?php if ($company_data): ?>
                                    <small class="badge bg-info">
                                        <i class="fa-solid fa-robot me-1"></i>
                                        Şirket Verileri
                                    </small>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <?php if ($company_data && $has_legal_info): ?>
                                        <?php if (!empty($company_data['trade_registry_number'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-id-card text-primary me-2"></i>
                                                Ticaret Sicil No
                                            </div>
                                            <div class="font-monospace text-primary">
                                                <?= htmlspecialchars($company_data['trade_registry_number']) ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($company_data['tax_number'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-receipt text-primary me-2"></i>
                                                Vergi No
                                            </div>
                                            <div class="font-monospace text-primary">
                                                <?= htmlspecialchars($company_data['tax_number']) ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($company_data['mersis_number'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-database text-primary me-2"></i>
                                                MERSİS
                                            </div>
                                            <div class="font-monospace text-primary">
                                                <?= htmlspecialchars($company_data['mersis_number']) ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($company_data['tax_office'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-building text-primary me-2"></i>
                                                Vergi Dairesi
                                            </div>
                                            <div class="text-primary">
                                                <?= htmlspecialchars($company_data['tax_office']) ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($company_data['chamber_of_commerce'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-landmark text-primary me-2"></i>
                                                Ticaret Sicil Odası
                                            </div>
                                            <div class="text-primary">
                                                <?= htmlspecialchars($company_data['chamber_of_commerce']) ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="text-center py-3">
                                            <i class="fa-solid fa-info-circle fa-2x text-muted mb-2"></i>
                                            <p class="text-muted small mb-0">
                                                <?php if (!$company_data): ?>
                                                    Şirket bilgisi bulunamadı
                                                <?php else: ?>
                                                    Yasal bilgiler henüz tanımlanmamış
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Adres ve İletişim -->
                        <div class="col-lg-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h3 class="h5 mb-0">
                                        <i class="fa-solid fa-map-marker-alt"></i>
                                        Adres ve İletişim
                                    </h3>
                                    <?php if ($company_data): ?>
                                    <small class="badge bg-info">
                                        <i class="fa-solid fa-robot me-1"></i>
                                        Şirket Verileri
                                    </small>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <?php if ($company_data && !empty($company_data['registered_address'])): ?>
                                        <div class="mb-3">
                                            <div class="fw-bold mb-1">
                                                <i class="fa-solid fa-map text-primary me-2"></i>
                                                Kayıtlı Adres
                                            </div>
                                            <div class="text-secondary">
                                                <?= nl2br(htmlspecialchars($company_data['registered_address'])) ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center py-3">
                                            <i class="fa-solid fa-map-marker-alt fa-2x text-muted mb-2"></i>
                                            <p class="text-muted small mb-0">
                                                <?php if (!$company_data): ?>
                                                    Şirket bilgisi bulunamadı
                                                <?php else: ?>
                                                    Adres bilgisi henüz tanımlanmamış
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Departman Notları -->
                        <div class="col-lg-6 mb-4">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h3 class="h5 mb-0">
                                        <i class="fa-solid fa-sticky-note"></i>
                                        Departman Notları
                                    </h3>
                                </div>
                                <div class="card-body">
                                    <?php if (!empty($departman['notlar'])): ?>
                                        <div class="mb-3">
                                            <div class="text-secondary">
                                                <?= nl2br(htmlspecialchars($departman['notlar'])) ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center py-3">
                                            <i class="fa-solid fa-sticky-note fa-2x text-muted mb-2"></i>
                                            <p class="text-muted small mb-0">
                                                Departman notu henüz eklenmemiş
                                            </p>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Şirket Belgeleri Bağlantıları -->
                                    <?php if ($canViewCompanyDocuments && !empty($company_documents)): ?>
                                        <div class="mt-4">
                                            <hr class="my-3">
                                            <h6 class="text-primary mb-3">
                                                <i class="fa-solid fa-file-pdf me-2"></i>
                                                Şirket Belgeleri
                                            </h6>
                                            <div class="list-group list-group-flush">
                                                <?php foreach ($company_documents as $document): ?>
                                                    <?php
                                                    $type_label = isset($document_types[$document['document_type']])
                                                        ? $document_types[$document['document_type']]
                                                        : ucwords(str_replace(['_', '-'], ' ', $document['document_type']));
                                                    ?>
                                                    <a href="company_document_download.php?id=<?= $document['document_id'] ?>&company=<?= $departman['company_id'] ?>"
                                                       class="list-group-item list-group-item-action py-2 px-0"
                                                       target="_blank"
                                                       title="Belgeyi görüntüle: <?= htmlspecialchars($document['document_name']) ?>">
                                                        <div class="d-flex align-items-center">
                                                            <i class="fa-solid fa-file-pdf text-danger me-2"></i>
                                                            <div class="flex-grow-1">
                                                                <div class="fw-medium small">
                                                                    <?= htmlspecialchars($document['document_name']) ?>
                                                                </div>
                                                                <div class="text-muted small">
                                                                    <i class="fa-solid fa-tag me-1"></i>
                                                                    <?= htmlspecialchars($type_label) ?>
                                                                </div>
                                                            </div>
                                                            <i class="fa-solid fa-external-link-alt text-muted small"></i>
                                                        </div>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php elseif ($canViewCompanyDocuments && empty($company_documents) && isset($departman['company_id'])): ?>
                                        <div class="mt-4">
                                            <hr class="my-3">
                                            <div class="text-center py-2">
                                                <i class="fa-solid fa-file-pdf fa-lg text-muted mb-2"></i>
                                                <p class="text-muted small mb-0">
                                                    Şirket için belge bulunamadı
                                                </p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Action buttons for users with appropriate permissions -->
            <div class="d-flex gap-3 justify-content-center mt-4">
                <?php if ($canUpdateDepartment): ?>
                    <a href="departman_edit.php?id=<?= $departman['departmanid'] ?>&action=edit" class="btn btn-outline-primary">
                        <i class="fa-solid fa-edit"></i> Düzenle
                    </a>
                <?php endif; ?>
                
                <?php if ($canDeleteDepartment): ?>
                    <a href="departman_edit.php?id=<?= $departman['departmanid'] ?>&action=delete" 
                       class="btn btn-outline-danger"
                       onclick="return confirm('Bu departmanı silmek istediğinizden emin misiniz? Bu işlem geri alınamaz.')">
                        <i class="fa-solid fa-trash"></i> Sil
                    </a>
                <?php endif; ?>
                
                <a href="departman_list.php" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Listeye Dön
                </a>
            </div>
        <?php elseif ($action === 'view' && $id && !$departman): ?>
            <!-- View mode with invalid ID -->
            <div class="card border-danger">
                <div class="card-body text-center p-4">
                    <i class="fa-solid fa-search fa-3x text-danger mb-3"></i>
                    <h3>Departman Bulunamadı</h3>
                    <p>ID: <?= htmlspecialchars($id) ?> olan departman kaydı bulunamadı.</p>
                    <div class="d-flex gap-3 justify-content-center mt-4">
                        <a href="departman_list.php" class="btn btn-outline-secondary">
                            <i class="fa-solid fa-arrow-left"></i>
                            Listeye Dön
                        </a>
                        <a href="departman_edit.php?action=create" class="btn btn-primary">
                            <i class="fa-solid fa-plus"></i>
                            Yeni Departman Oluştur
                        </a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Generic fallback for any other case -->
            <div class="card border-danger">
                <div class="card-body text-center p-4">
                    <i class="fa-solid fa-exclamation-triangle fa-3x text-danger mb-3"></i>
                    <h3>İşlem Hatası</h3>
                    <p>Beklenmeyen bir durum oluştu. Lütfen tekrar deneyin.</p>
                    <a href="departman_list.php" class="btn btn-outline-secondary">
                        <i class="fa-solid fa-arrow-left"></i>
                        Listeye Dön
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </main>

<?php
$content = ob_get_clean();

// Render the full page with standardized header and footer
render_full_page(
    $title,
    $content,
    true,
    'departman_list.php',
    true,
    $right_content,
    'container',
    '',
    ''
);

// Add CSS for character counters and validation feedback
?>
<style>
.char-counter {
    font-family: 'Courier New', monospace;
    transition: all 0.2s ease;
}

.validation-error {
    animation: fadeIn 0.3s ease-in;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-5px); }
    to { opacity: 1; transform: translateY(0); }
}

.form-control.border-warning {
    border-color: #ffc107 !important;
    box-shadow: 0 0 0 0.2rem rgba(255, 193, 7, 0.25);
}

.form-control.border-danger {
    border-color: #dc3545 !important;
    box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
}

/* Enhanced character counter styling */
.form-text .char-counter {
    display: inline-block;
    min-width: 2.5rem;
    text-align: center;
    background-color: rgba(0, 123, 255, 0.1);
    border-radius: 3px;
    padding: 0.1rem 0.3rem;
    font-size: 0.75rem;
}

.form-text .char-counter.text-warning {
    background-color: rgba(255, 193, 7, 0.15);
    color: #856404 !important;
}

.form-text .char-counter.text-danger {
    background-color: rgba(220, 53, 69, 0.15);
    color: #721c24 !important;
}
</style>

<?php
// Add JavaScript for company auto-population and validation
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const companySelect = document.getElementById('company_id');
    const legalFields = {
        'ticaret_sicil_no': 'trade_registry_number',
        'vergi_no': 'tax_number',
        'mersis': 'mersis_number',
        'vergi_dairesi': 'tax_office',
        'ticaret_sicil_odasi': 'chamber_of_commerce',
        'kayitli_adres': 'registered_address'
    };

    // Company profile data from PHP
    const companyProfiles = <?php echo json_encode($company_profiles); ?>;

    function populateLegalInfo(companyId) {
        if (!companyId || !companyProfiles[companyId]) {
            // Clear all legal fields if no company selected
            Object.keys(legalFields).forEach(fieldId => {
                const element = document.getElementById(fieldId);
                if (element) {
                    element.value = '';
                    element.readOnly = false;
                    element.classList.remove('bg-light');
                }
            });
            return;
        }

        const company = companyProfiles[companyId];

        // Populate legal information fields from company profile
        Object.keys(legalFields).forEach(fieldId => {
            const companyField = legalFields[fieldId];
            const element = document.getElementById(fieldId);

            if (element && company[companyField]) {
                element.value = company[companyField];
                element.readOnly = true;
                element.classList.add('bg-light');
                element.title = 'Bu bilgi şirket profilinden otomatik olarak doldurulmuştur';
            } else if (element) {
                element.value = '';
                element.readOnly = false;
                element.classList.remove('bg-light');
                element.title = '';
            }
        });
    }

    // Initial population if company is already selected
    if (companySelect.value) {
        populateLegalInfo(companySelect.value);
    }

    // Handle company selection change
    companySelect.addEventListener('change', function() {
        populateLegalInfo(this.value);
    });

    // Character count and validation functions
    function updateCharCount(fieldId, maxLength) {
        const element = document.getElementById(fieldId);
        const counter = document.getElementById(fieldId + '-count');

        if (element && counter) {
            const currentLength = element.value.length;
            counter.textContent = currentLength;

            // Visual feedback for character limits
            if (currentLength > maxLength * 0.9) {
                counter.className = 'char-counter text-warning fw-bold';
                element.classList.add('border-warning');
                element.classList.remove('border-danger');
            } else if (currentLength >= maxLength) {
                counter.className = 'char-counter text-danger fw-bold';
                element.classList.add('border-danger');
                element.classList.remove('border-warning');
            } else {
                counter.className = 'char-counter';
                element.classList.remove('border-warning', 'border-danger');
            }
        }
    }

    // Input normalization and validation
    function normalizeInput(element) {
        let value = element.value;

        // Trim whitespace from start and end
        value = value.trim();

        // Remove excessive whitespace between words
        value = value.replace(/\s+/g, ' ');

        // Update the element value
        if (element.value !== value) {
            element.value = value;
        }

        return value;
    }

    // Validate text input (allow only Turkish characters, numbers, and basic punctuation)
    function validateTextInput(element, fieldName) {
        const value = element.value;
        const turkishPattern = /^[a-zA-ZçÇğĞıİöÖşŞüÜ0-9\s\.,;:!?\-\(\)\[\]{}'"]*$/;

        if (value && !turkishPattern.test(value)) {
            showValidationError(element, `${fieldName} için geçersiz karakterler kullanmayınız. Sadece Türkçe harfler, rakamlar ve temel noktalama işaretleri kullanılabilir.`);
            return false;
        }

        return true;
    }

    // Show validation error message
    function showValidationError(element, message) {
        // Remove existing error message
        const existingError = element.parentNode.querySelector('.validation-error');
        if (existingError) {
            existingError.remove();
        }

        // Add error message
        const errorDiv = document.createElement('div');
        errorDiv.className = 'validation-error text-danger small mt-1';
        errorDiv.innerHTML = '<i class="fa-solid fa-exclamation-circle me-1"></i>' + message;

        element.parentNode.appendChild(errorDiv);
        element.classList.add('is-invalid');

        // Remove error after 5 seconds
        setTimeout(() => {
            if (errorDiv.parentNode) {
                errorDiv.remove();
                element.classList.remove('is-invalid');
            }
        }, 5000);
    }

    // Clear validation errors
    function clearValidationError(element) {
        const error = element.parentNode.querySelector('.validation-error');
        if (error) {
            error.remove();
        }
        element.classList.remove('is-invalid');
    }

    // Initialize character counters for existing values
    function initializeCharCounters() {
        const fields = ['ad', 'aciklama', 'kayitli_adres', 'notlar'];
        fields.forEach(fieldId => {
            const element = document.getElementById(fieldId);
            if (element) {
                const maxLength = element.getAttribute('maxlength') || 500;
                updateCharCount(fieldId, maxLength);
            }
        });
    }

    // Form validation before submission
    function validateForm() {
        let isValid = true;
        const errors = [];

        // Validate department name
        const adField = document.getElementById('ad');
        if (adField && !adField.value.trim()) {
            showValidationError(adField, 'Departman adı zorunludur.');
            isValid = false;
        } else if (adField && !validateTextInput(adField, 'Departman adı')) {
            isValid = false;
        }

        // Validate company selection
        const companyField = document.getElementById('company_id');
        if (companyField && !companyField.value) {
            showValidationError(companyField, 'Şirket seçimi zorunludur.');
            isValid = false;
        }

        // Normalize all text inputs before submission
        const textFields = ['ad', 'departman_kodu', 'aciklama', 'ticaret_sicil_no', 'vergi_no', 'mersis', 'vergi_dairesi', 'ticaret_sicil_odasi', 'kayitli_adres', 'notlar'];
        textFields.forEach(fieldId => {
            const element = document.getElementById(fieldId);
            if (element) {
                normalizeInput(element);
                clearValidationError(element);
            }
        });

        return isValid;
    }

    // Attach event listeners
    document.addEventListener('input', function(e) {
        const target = e.target;

        // Handle character count updates for inputs and textareas with maxlength
        if ((target.tagName === 'INPUT' || target.tagName === 'TEXTAREA') && target.id && target.hasAttribute('maxlength')) {
            const maxLength = target.getAttribute('maxlength') || 500;
            updateCharCount(target.id, maxLength);
        }

        // Clear validation errors on input
        if (target.classList.contains('is-invalid')) {
            clearValidationError(target);
        }
    });

    // Form submission validation
    const form = document.querySelector('form[method="post"]');
    if (form) {
        form.addEventListener('submit', function(e) {
            if (!validateForm()) {
                e.preventDefault();
                // Scroll to first error
                const firstError = document.querySelector('.validation-error');
                if (firstError) {
                    firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        });
    }

    // Initialize counters on page load
    initializeCharCounters();
});
</script>
<?php
?> 