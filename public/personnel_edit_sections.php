<?php
/**
 * Personnel Edit Sections Dashboard
 * Main entry point for editing personnel information in modular sections
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

session_start();

// Authentication check
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true
) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_edit_any = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);
$can_edit_self = in_array('edit_my_personnel_hr', $permissions ?? []);

// Check permissions
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);

// Get personnel ID from URL first
$personnel_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$personnel_id) {
    header('Location: personnel_list.php');
    exit;
}

// Determine if user can edit this specific personnel record
$can_edit = $can_edit_any; // Start with existing logic
$can_delete = $can_edit_any; // Only admin/edit_any can delete

// If user has edit_my_personnel_hr permission, check if this is their own record
if (!$can_edit && $can_edit_self) {
    // Get the correct user ID for mapping check
    $user = $_SESSION['user'] ?? [];
    $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
    
    // Check user_personnel_mapping to see if kullanici_id maps to personnel_id
    $pdo_check = DatabaseManager::getInstance()->getConnection();
    $stmt_check = $pdo_check->prepare("
        SELECT COUNT(*) as count
        FROM user_personnel_mapping
        WHERE kullanici_id = ? AND personelid = ? AND is_active = 1
    ");
    $stmt_check->execute([$session_user_id, $personnel_id]);
    $mapping_result = $stmt_check->fetch(PDO::FETCH_ASSOC);

    // Debug the mapping query
    error_log("DEBUG: Mapping query - session_user_id=$session_user_id, personnel_id=$personnel_id");
    error_log("DEBUG: Mapping result: " . json_encode($mapping_result));

    if ($mapping_result && $mapping_result['count'] > 0) {
        error_log("DEBUG: Found active mapping, granting edit permission");
        $can_edit = true;
        // Users with only edit_my_personnel_hr cannot delete
        $can_delete = false;
    } else {
        error_log("DEBUG: No active mapping found, denying access");
    }
}

if (!$can_edit) {
    header('Location: personnel_list.php');
    exit;
}

// Check if user can view this specific personnel record
$isSelf = false;
try {
    $user = $_SESSION['user'] ?? [];
    $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
    $current_personel_id = null;
    
    if ($session_user_id) {
        // Try to find the current user's personnel record using multiple methods
        try {
            $pdo = DatabaseManager::getInstance()->getConnection();
            
            // Method 1: Check if associated_user_id column exists
            $col = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
            if ($col && $col->rowCount() > 0) {
                $st = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                $st->execute([$session_user_id]);
                $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
            }
        } catch (Exception $e) {}
        
        if (!$current_personel_id) {
            try {
                // Method 2: Check user_personnel_mapping table
                $tbl = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'");
                if ($tbl && $tbl->rowCount() > 0) {
                    $st = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                }
            } catch (Exception $e) {}
        }
        
        if (!$current_personel_id) {
            try {
                // Method 3: Check freeentry JSON for kullanici_id
                $st = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
                $st->execute([$session_user_id]);
                $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
            } catch (Exception $e) {}
        }
        
        $isSelf = ($current_personel_id && (int)$current_personel_id === (int)$personnel_id);
    }
} catch (Exception $e) { 
    $isSelf = false; 
}

// Check if user has permission to view this specific personnel record
if (!$can_read_any && $can_read_self && !$isSelf) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı düzenleyebilirsiniz.</p>";
    exit;
}

// Log page access
try {
    if (function_exists('log_page_access')) {
        log_page_access('personnel_edit_sections', [
            'action' => 'edit',
            'personnel_id' => $personnel_id,
            'user_id' => $_SESSION['employee_id'],
            'permissions' => array_keys($permissions ?? [])
        ]);
    } else {
        error_log("log_page_access function not available for personnel_edit_sections");
    }
} catch (Exception $e) {
    // Log access logging failure but don't block the page
    error_log("Failed to log page access for personnel_edit_sections: " . $e->getMessage());
}

// Load basic personnel info for display with proper department join
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    // First, let's check if the personnel record exists
    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM personel WHERE personelid = ?");
    $check_stmt->execute([$personnel_id]);
    $exists = $check_stmt->fetchColumn();
    
    if (!$exists) {
        error_log("Personnel ID {$personnel_id} not found in database");
        header('Location: personnel_list.php?error=personnel_not_found');
        exit;
    }
    
    $stmt = $pdo->prepare("
        SELECT p.*, d.ad AS departman_adi
        FROM personel p
        LEFT JOIN departman d 
          ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        error_log("Failed to fetch personnel data for ID {$personnel_id}");
        header('Location: personnel_list.php?error=fetch_failed');
        exit;
    }
    
    // Use proper department name from join, fallback to JSON if needed
    $departman_adi = $personnel['departman_adi'] ?? 'Belirtilmemiş';
    
    // Log successful load for debugging
    error_log("Successfully loaded personnel ID {$personnel_id}: {$personnel['ad']} {$personnel['soyad']}");
    
} catch (Exception $e) {
    error_log("Error loading personnel ID {$personnel_id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

// Parse freeentry for additional info
$freeentry = [];
if (!empty($personnel['freeentry'])) {
    $decoded = json_decode($personnel['freeentry'], true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $freeentry = $decoded ?: [];
    } else {
        error_log("JSON decode error for personnel ID {$personnel_id}: " . json_last_error_msg());
        $freeentry = [];
    }
}

// Decrypt sensitive data for display
if (isset($personnel['sicil_no'])) {
    // Debug: Log Sicil No before decryption
    if (DEVELOPMENT_MODE) {
        error_log("Sicil No before decryption: '" . $personnel['sicil_no'] . "'");
    }
    
    $original_sicil = $personnel['sicil_no'];
    $decrypted_sicil = decrypt_sensitive_string($personnel['sicil_no']);
    
    // Only update if decryption was successful (not null)
    if ($decrypted_sicil !== null) {
        $personnel['sicil_no'] = $decrypted_sicil;
    } else {
        error_log("Failed to decrypt Sicil No for personnel ID {$personnel_id}, encrypted: '{$original_sicil}'");
    }
    
    // Debug: Log decryption result
    if (DEVELOPMENT_MODE) {
        error_log("Sicil No decrypted: '" . $original_sicil . "' -> '" . $personnel['sicil_no'] . "'");
    }
}

$position = $freeentry['position'] ?? 'Belirtilmemiş';
$department_name = $departman_adi; // Use the properly joined department name

// Build navbar action buttons (center area) per navbar rules
$headerButtons = [
    [
        'href' => "personnel_detail_sections.php?id={$personnel_id}",
        'icon' => 'fa-eye',
        'class' => 'nav-link text-light px-3',
        'title' => 'Görüntüle'
    ],
    [
        'href' => "personnel_detail_view.php?id={$personnel_id}",
        'icon' => 'fa-file-alt',
        'class' => 'nav-link text-light px-3',
        'title' => 'Tek Sayfa'
    ],
];
$rightContent = build_header_content($headerButtons);

ob_start();
?>

<div class="mb-4 edit-mode-grid">
    <div class="card border-0 shadow-sm bg-white">
        <div class="card-body">
            <div class="d-flex align-items-center gap-2 mb-3">
                <div class="bg-primary text-light px-3 py-1 rounded-pill small">
                    <i class="fas fa-edit me-1"></i>Düzenleme Modu
                </div>
                <h1 class="h3 mb-0 text-dark"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></h1>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">Pozisyon</div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($position) ?></div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">Departman</div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($department_name) ?></div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">SGK/Sigorta No</div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($personnel['sicil_no'] ?? 'Belirtilmemiş') ?></div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-3 mt-1">
        <div class="col">
            <a href="personnel_section_meta.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-user fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Temel Bilgiler</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_certificates.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-certificate fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Sertifikalar</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_work_history.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-briefcase fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">İş Geçmişi</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_education.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-graduation-cap fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Eğitim</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_credit_cards.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-credit-card fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Kredi Kartları</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_passport.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-passport fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Pasaport</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_assets.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-laptop fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Demirbaş</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_benefits.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-gift fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Yan Haklar</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_emergency.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-phone-alt fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Acil Durum</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_address.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-map-marker-alt fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Adres</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_military.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-medal fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Askerlik</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_languages.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-globe fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Dil Bilgileri</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_drivers_license.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-car fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Ehliyet</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_health.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-heartbeat fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Sağlık</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_section_notes.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-sticky-note fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Notlar</span>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <?php if ($hasAdmin): ?>
    <!-- Personnel Delete Section - Admin Only -->
    <div class="mt-4">
        <div class="card border-0 shadow-sm bg-white">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-3">
                        <div class="bg-dark-navy text-pure-white rounded-circle p-2">
                            <i class="fas fa-user-times fa-lg" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h6 class="mb-1 text-dark">Personel Silme</h6>
                            <small class="text-secondary">Bu işlem geri alınamaz. Tüm ilişkili veriler kalıcı olarak silinecektir.</small>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if ($can_delete): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDelete()">
                            <i class="fas fa-trash-alt me-1" aria-hidden="true"></i>
                            Personeli Sil
                        </button>
                        <?php else: ?>
                        <div class="text-muted small">
                            <i class="fas fa-info-circle me-1"></i>
                            Kendi personel kaydınızı silemezsiniz. Sistem yöneticisi ile iletişime geçin.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark-navy text-pure-white">
                    <h5 class="modal-title" id="deleteModalLabel">
                        <i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i>
                        Personel Silme Onayı
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 80px; height: 80px;">
                            <i class="fas fa-user-times fa-2x text-danger" aria-hidden="true"></i>
                        </div>
                    </div>
                    <h6 class="fw-bold text-center mb-3">Bu personel kaydını silmek istediğinizden emin misiniz?</h6>
                    <p class="text-muted mb-3">
                        <strong><?php echo htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']); ?></strong> adlı personelin tüm bilgileri ve ilişkili kayıtları kalıcı olarak silinecektir.
                    </p>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2" aria-hidden="true"></i>
                        <strong>Uyarı:</strong> Bu işlem geri alınamaz. Aşağıdaki veriler silinecektir:
                        <ul class="mb-0 mt-2">
                            <li>Temel personel bilgileri</li>
                            <li>İletişim bilgileri</li>
                            <li>Eğitim ve sertifika kayıtları</li>
                            <li>İş geçmişi</li>
                            <li>Yan haklar ve zimmet kayıtları</li>
                            <li>Diğer ilişkili veriler</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1" aria-hidden="true"></i>
                        İptal
                    </button>
                    <form method="POST" action="personnel_delete.php" class="d-inline">
                        <input type="hidden" name="personnel_id" value="<?php echo $personnel_id; ?>">
                        <input type="hidden" name="csrf_token" value="<?php
                            require_once __DIR__ . '/../includes/Security.php';
                            $security = Security::getInstance();
                            echo $security->generateCSRFToken('delete_personnel');
                        ?>">
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash-alt me-1" aria-hidden="true"></i>
                            Silmeyi Onayla
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php
$content = ob_get_clean();
render_full_page('Personel Düzenle - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_list.php', true, $rightContent, 'container');
?>

<script>
// Apply editing mode grid to entire page
document.addEventListener('DOMContentLoaded', function() {
    // Add editing mode class to body
    document.body.classList.add('edit-mode-grid');

    // Add subtle border to indicate editing mode
    document.body.style.border = '2px solid rgba(69, 106, 149, 0.2)';
    document.body.style.borderRadius = '8px';
    document.body.style.margin = '8px';

    // Add editing mode indicator to page title
    const pageTitle = document.querySelector('title');
    if (pageTitle) {
        pageTitle.textContent = '✏️ ' + pageTitle.textContent;
    }

    // Add visual feedback for editing mode
    // Note: Removed console.log to comply with security rules (no browser logs)
});

// Personnel delete confirmation function
function confirmDelete() {
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    deleteModal.show();
}
</script>
