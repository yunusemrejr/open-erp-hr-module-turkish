<?php
/**
 * Personnel Detail Sections Dashboard
 * Main entry point for viewing personnel information in modular sections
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
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>";
    exit;
}

// Get personnel ID from URL
$personnel_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$personnel_id) {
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
// Users can view if: they have admin rights, can view any, or can view their own AND it's their own record
if (!($can_read_any || ($can_read_self && $isSelf))) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Bu personel kaydını görüntüleme izniniz yok.</p>";
    exit;
}

// Log page access
try {
    if (function_exists('log_page_access')) {
        log_page_access('personnel_detail_sections', [
            'action' => 'view',
            'personnel_id' => $personnel_id,
            'user_id' => $_SESSION['employee_id'],
            'permissions' => array_keys($permissions ?? [])
        ]);
    } else {
        error_log("log_page_access function not available for personnel_detail_sections");
    }
} catch (Exception $e) {
    // Log access logging failure but don't block the page
    error_log("Failed to log page access for personnel_detail_sections: " . $e->getMessage());
}

// Debug logging for permission check
if (DEVELOPMENT_MODE) {
    error_log("Permission check - hasAdmin: " . ($hasAdmin ? 'true' : 'false') . 
              ", can_read_any: " . ($can_read_any ? 'true' : 'false') . 
              ", can_read_self: " . ($can_read_self ? 'true' : 'false') . 
              ", isSelf: " . ($isSelf ? 'true' : 'false') . 
              ", personnel_id: {$personnel_id}");
}

// Load basic personnel info for display with proper department join
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    if (!$pdo) {
        throw new Exception("Database connection failed");
    }
    
    // First, let's check if the personnel record exists
    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM personel WHERE personelid = ?");
    if (!$check_stmt) {
        throw new Exception("Failed to prepare personnel existence check statement");
    }
    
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
    
    if (!$stmt) {
        throw new Exception("Failed to prepare personnel data statement");
    }
    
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
    
    // In development mode, show more detailed error
    if (DEVELOPMENT_MODE) {
        echo "<div class='alert alert-danger'>";
        echo "<h3>Database Error</h3>";
        echo "<p><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p><strong>Personnel ID:</strong> " . htmlspecialchars($personnel_id) . "</p>";
        echo "<p><strong>User ID:</strong> " . htmlspecialchars($_SESSION['employee_id']) . "</p>";
        echo "<p><strong>Is Self:</strong> " . ($isSelf ? 'Yes' : 'No') . "</p>";
        echo "<p><strong>Can Read Any:</strong> " . ($can_read_any ? 'Yes' : 'No') . "</p>";
        echo "<p><strong>Can Read Self:</strong> " . ($can_read_self ? 'Yes' : 'No') . "</p>";
        echo "</div>";
        echo "<a href='personnel_list.php' class='btn btn-secondary'>Listeye Dön</a>";
        exit;
    } else {
        header('Location: personnel_list.php?error=load_error');
        exit;
    }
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

$position = $freeentry['position'] ?? 'Belirtilmemiş';
$department_name = $departman_adi; // Use the properly joined department name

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

// Build navbar action buttons (center area) per navbar rules
$headerButtons = [
    [
        'href' => "personnel_edit_sections.php?id={$personnel_id}",
        'icon' => 'fa-edit',
        'class' => 'nav-link text-light px-3',
        'title' => 'Düzenle'
    ],
    [
        'href' => "personnel_detail_view.php?id={$personnel_id}",
        'icon' => 'fa-eye',
        'class' => 'nav-link text-light px-3',
        'title' => 'Tek Sayfa Görüntüle'
    ],
];
$rightContent = build_header_content($headerButtons);

ob_start();
?>

<div class="mb-4">
    <div class="card border-0 shadow-sm bg-white">
        <div class="card-body">
            <h1 class="h3 mb-3 text-dark"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></h1>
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
            <a href="personnel_detail_meta.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-user fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Temel Bilgiler</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_certificates.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-certificate fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Sertifikalar</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_work_history.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-briefcase fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">İş Geçmişi</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_education.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-graduation-cap fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Eğitim</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_credit_cards.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-credit-card fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Kredi Kartları</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_passport.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-passport fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Pasaport</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_assets.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-laptop fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Demirbaş</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_benefits.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-gift fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Yan Haklar</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_emergency.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-phone-alt fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Acil Durum</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_address.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-map-marker-alt fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Adres</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_military.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-medal fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Askerlik</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_languages.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-globe fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Dil Bilgileri</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_drivers_license.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-car fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Ehliyet</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_health.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-heartbeat fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Sağlık</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="personnel_detail_notes.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-sticky-note fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">Notlar</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="kullanici_izin_gecmisi.php?id=<?= $personnel_id ?>" class="text-decoration-none">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fas fa-calendar-check fa-lg text-primary" aria-hidden="true"></i>
                        <span class="fw-semibold text-dark">İzin Geçmişi</span>
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>

<script src="../assets/js/personnel_detail_sections.js"></script>

<?php
$content = ob_get_clean();
render_full_page('Personel Detay - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_list.php', true, $rightContent, 'container');
?>
