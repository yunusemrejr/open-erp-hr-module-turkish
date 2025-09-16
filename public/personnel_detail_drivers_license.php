<?php
/**
 * YUNUS ERP HR System - Personnel Drivers License Detail View
 * Dedicated view for personnel drivers license information
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

session_start();

// Auth & Permission check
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

$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_update = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='alert alert-danger'><strong>Geçersiz isteğiniz.</strong><br><a href='personnel_section_drivers_license.php' class='btn btn-outline-primary mt-2'>Geri Dön</a></div>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';

// Function to resolve if current user is viewing their own personnel record
function resolveIsSelf($pdo, $id) {
    $uid = $_SESSION['user']['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
    if (!$uid) return false;
    foreach ([
        function($pdo, $uid) { $c = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'"); if ($c && $c->rowCount()) { $s = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id=? LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); } },
        function($pdo, $uid) { $t = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'"); if ($t && $t->rowCount()) { $s = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id=? AND is_active=1 LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); } },
        function($pdo, $uid) { $s = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id')=? LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); }
    ] as $fn) { try { if ($pid = $fn($pdo, $uid)) return (int)$pid === (int)$id; } catch (\Throwable $e) {} }
    return false;
}

// Check if user can view this specific personnel record
$isSelf = resolveIsSelf($pdo, $id);

// Enforce access rules: if user only has self-view, restrict to their mapped personnel
if (!$can_read_any && $can_read_self && !$isSelf) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
    exit;
}

require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';

// Log page access
log_page_access('personnel_detail_drivers_license', [
    'action' => 'view',
    'personnel_id' => $id,
    'user_id' => $_SESSION['employee_id'],
    'permissions' => array_keys($permissions ?? [])
]);

// Load data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Load personnel basic info
    $stmt = $pdo->prepare("
        SELECT p.*, d.ad AS departman_adi
        FROM personel p
        LEFT JOIN departman d 
          ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    $stmt->execute([$id]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        echo "<div class='alert alert-warning'><h2>Personel bulunamadı.</h2><a href='personnel_section_drivers_license.php?id=" . $id . "' class='btn btn-outline-primary'>Geri Dön</a></div>";
        exit;
    }

    // Extract freeentry data
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    
    // Load drivers license data from both sources
    $ehliyet_data = [];
    
    // First try to get data from the new system (personel.freeentry)
    if (!empty($freeentry['ehliyet_data']) && is_array($freeentry['ehliyet_data'])) {
        $ehliyet_data = $freeentry['ehliyet_data'];
        error_log("Ehliyet data loaded from freeentry. Count: " . count($ehliyet_data) . " for personel ID: " . $id);
    }
    
    // If no data in freeentry, try to load from ehliyet table (fallback)
    if (empty($ehliyet_data)) {
        try {
            $ehliyet_stmt = $pdo->prepare("SELECT * FROM ehliyet WHERE personelid = ?");
            $ehliyet_stmt->execute([$id]);
            $old_ehliyet_data = $ehliyet_stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Convert old format to new format for consistency
            foreach ($old_ehliyet_data as $old_ehliyet) {
                if (!empty($old_ehliyet['ehliyet_bilgisi'])) {
                    $ehliyet_data[] = [
                        'ehliyet_sinifi' => $old_ehliyet['ehliyet_bilgisi'],
                        'verilis_tarihi' => $old_ehliyet['ilk_alim_tarihi'] ?? '',
                        'gecerlilik_tarihi' => json_decode($old_ehliyet['freeentry'] ?? '{}', true)['gecerlilik_tarihi'] ?? '',
                        'ehliyet_no' => json_decode($old_ehliyet['freeentry'] ?? '{}', true)['ehliyet_no'] ?? ''
                    ];
                }
            }
            error_log("Ehliyet data loaded from ehliyet table. Count: " . count($ehliyet_data) . " for personel ID: " . $id);
        } catch (Exception $e) {
            error_log("Error loading ehliyet from table: " . $e->getMessage());
        }
    }
    
    error_log("Final ehliyet data count: " . count($ehliyet_data) . " for personel ID: " . $id);

} catch (Exception $e) {
    error_log("Drivers license detail view error: " . $e->getMessage());
    echo "<div class='alert alert-dark'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}

ob_start();
?>

<!-- Drivers License Detail View -->
<div class="container-fluid py-4">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <a href="personnel_section_drivers_license.php?id=<?= $id ?>" class="btn btn-outline-light me-3">
                        <i class="fa-solid fa-arrow-left"></i> Personel Detayına Dön
                    </a>
                    <div>
                        <h1 class="h3 mb-0">Ehliyet Bilgileri</h1>
                        <p class="mb-0 text-white-50"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?> - <?= htmlspecialchars($personel['departman_adi'] ?? 'Belirtilmemiş') ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-body bg-light">
            <!-- Debug Info -->
            <?php if (DEVELOPMENT_MODE): ?>
            <div class="alert alert-info mb-4">
                <h4 class="h6 mb-2">Debug Information</h4>
                <div class="row">
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Personel ID:</strong> <?= $id ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Ehliyet data count:</strong> <?= count($ehliyet_data) ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Freeentry keys:</strong> <?= htmlspecialchars(implode(', ', array_keys($freeentry))) ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Ehliyet data:</strong> <?= htmlspecialchars(json_encode($ehliyet_data)) ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Drivers License Information -->
            <div class="drivers-license-section">
                <?php if (!empty($ehliyet_data)): ?>
                    <div class="row g-4">
                        <?php foreach ($ehliyet_data as $index => $ehliyet): ?>
                        <div class="col-12 col-lg-6">
                            <div class="card border-primary h-100 shadow-sm">
                                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                                    <h3 class="h5 mb-0">Ehliyet #<?= $index + 1 ?></h3>
                                    <?php if ($can_update): ?>
                                    <a href="personnel_section_drivers_license.php?id=<?= $id ?>" class="btn btn-outline-light btn-sm">
                                        <i class="fa-solid fa-edit"></i> Düzenle
                                    </a>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
                                                <label class="fw-bold text-dark mb-0">Ehliyet Sınıfı:</label>
                                                <span class="text-primary fw-semibold"><?= htmlspecialchars($ehliyet['ehliyet_sinifi'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        
                                        <?php if (!empty($ehliyet['verilis_tarihi'])): ?>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
                                                <label class="fw-bold text-dark mb-0">Veriliş Tarihi:</label>
                                                <span class="text-secondary"><?= htmlspecialchars($ehliyet['verilis_tarihi']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($ehliyet['gecerlilik_tarihi'])): ?>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
                                                <label class="fw-bold text-dark mb-0">Geçerlilik Tarihi:</label>
                                                <span class="text-secondary"><?= htmlspecialchars($ehliyet['gecerlilik_tarihi']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($ehliyet['ehliyet_no'])): ?>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
                                                <label class="fw-bold text-dark mb-0">Ehliyet Numarası:</label>
                                                <span class="text-secondary"><?= htmlspecialchars($ehliyet['ehliyet_no']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Debug info for individual record -->
                                    <?php if (DEVELOPMENT_MODE): ?>
                                    <div class="mt-3 p-3 bg-warning text-dark rounded">
                                        <h5 class="h6 mb-2">Debug Record #<?= $index + 1 ?></h5>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>ehliyet_sinifi:</strong> <?= htmlspecialchars($ehliyet['ehliyet_sinifi'] ?? 'NULL') ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>verilis_tarihi:</strong> <?= htmlspecialchars($ehliyet['verilis_tarihi'] ?? 'NULL') ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>gecerlilik_tarihi:</strong> <?= htmlspecialchars($ehliyet['gecerlilik_tarihi'] ?? 'NULL') ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>ehliyet_no:</strong> <?= htmlspecialchars($ehliyet['ehliyet_no'] ?? 'NULL') ?></p>
                                            </div>
                                        </div>
                                        <p class="mb-0 small"><strong>Full record:</strong> <?= htmlspecialchars(json_encode($ehliyet)) ?></p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <div class="mb-4">
                            <i class="fa-solid fa-id-card fa-3x text-muted"></i>
                        </div>
                        <h4 class="text-dark mb-3">Ehliyet Bilgisi Bulunamadı</h4>
                        <p class="text-muted mb-4">Bu personelin ehliyet bilgisi bulunmamaktadır.</p>
                        <?php if ($can_update): ?>
                        <a href="personnel_section_drivers_license.php?id=<?= $id ?>" class="btn btn-primary">
                            <i class="fa-solid fa-plus"></i> Ehliyet Bilgisi Ekle
                        </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Navigation -->
            <div class="d-flex flex-wrap gap-3 justify-content-center mt-5 pt-4 border-top">
                <a href="personnel_section_drivers_license.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Personel Detayına Dön
                </a>
                <?php if ($can_update): ?>
                <a href="personnel_section_drivers_license.php?id=<?= $id ?>" class="btn btn-primary">
                    <i class="fa-solid fa-edit"></i> Ehliyet Bilgilerini Düzenle
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page(
    'Ehliyet Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'],
    $content,
    true,
    'personnel_section_drivers_license.php?id=' . $id,
    true,
    '',
    'container-fluid',
    '',
    ''
);
?>
