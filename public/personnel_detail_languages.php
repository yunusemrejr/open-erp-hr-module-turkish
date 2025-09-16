<?php
/**
 * YUNUS ERP HR System - Personnel Languages Detail View
 * Shows personnel language information in a clean, view-only format
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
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

// Permission check
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_view_languages = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Dil bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='alert alert-danger'>Geçersiz personel ID.</div><a href='personnel_list.php' class='btn btn-secondary'>Listeye dön</a>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';

// Log page access
log_page_access('personnel_detail_languages', [
    'action' => 'view',
    'personnel_id' => $id,
    'user_id' => $_SESSION['employee_id'],
    'permissions' => array_keys($permissions ?? [])
]);

// Load data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Resolve whether requested record is the current user's own personnel record
    $isSelf = false;
    try {
        $user = $_SESSION['user'] ?? [];
        $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
        $current_personel_id = null;
        if ($session_user_id) {
            // Check associated_user_id column
            try {
                $col = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
                if ($col && $col->rowCount() > 0) {
                    $st = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                }
            } catch (Exception $e) {}
            // Check user_personnel_mapping table
            if (!$current_personel_id) {
                try {
                    $tbl = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'");
                    if ($tbl && $tbl->rowCount() > 0) {
                        $st = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1");
                        $st->execute([$session_user_id]);
                        $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                    }
                } catch (Exception $e) {}
            }
            // Legacy freeentry mapping
            if (!$current_personel_id) {
                try {
                    $st = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                } catch (Exception $e) {}
            }
            $isSelf = ($current_personel_id && (int)$current_personel_id === (int)$id);
        }
    } catch (Exception $e) { $isSelf = false; }

    // Enforce access rules: if user only has self-view, restrict to their mapped personnel
    if (!$can_read_any && $can_read_self && !$isSelf) {
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    // Load personnel basic info
    $stmt = $pdo->prepare("SELECT p.*, d.ad AS departman_adi FROM personel p LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) WHERE p.personelid = ?");
    $stmt->execute([$id]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        echo "<h2>Personel bulunamadı.</h2><a href='personnel_list.php' class='btn btn-secondary'>Listeye dön</a>";
        exit;
    }

    // Load language data from dil table
    $dil_data = [];
    try {
        $dil_stmt = $pdo->prepare("SELECT * FROM dil WHERE personelid = ? ORDER BY dilid ASC");
        $dil_stmt->execute([$id]);
        $dil_data = $dil_stmt->fetchAll(PDO::FETCH_ASSOC);
        error_log("Languages data loaded successfully. Count: " . count($dil_data));
    } catch (Exception $e) {
        error_log("Error loading languages: " . $e->getMessage());
    }

    // Note: We only load from the dil table as it's the authoritative source
    // The freeentry field might contain old or test data that shouldn't be displayed
    $freeentry_languages = [];

} catch (Exception $e) {
    error_log("Languages detail view error: " . $e->getMessage());
    echo "<div class='alert alert-danger'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}

ob_start();
?>

<!-- Read-only personnel languages detail view -->
<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-10 col-xl-8">
            <div class="card shadow-primary border-0">
                <div class="card-header bg-dark text-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="h4 mb-1">Dil Bilgileri</h2>
                            <p class="mb-0 text-light"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                        </div>
 
                    </div>
                </div>

                <div class="card-body">
                    <!-- General Debug Info -->
                    <?php if (DEVELOPMENT_MODE): ?>
                    <div class="alert alert-info mb-4">
                        <h6 class="alert-heading">General Debug Info:</h6>
                        <div class="row">
                            <div class="col-md-4"><strong>Personel ID:</strong> <?= $id ?></div>
                            <div class="col-md-4"><strong>Languages count:</strong> <?= count($dil_data) ?></div>
                            <div class="col-md-4"><strong>Languages data:</strong> <?= htmlspecialchars(json_encode($dil_data)) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Languages Section -->
                    <div class="languages-section">
                         
                        <?php if (!empty($dil_data)): ?>
                            <div class="row g-3">
                                <?php 
                                // Display languages from traditional dil table
                                if (!empty($dil_data)): 
                                    foreach($dil_data as $index => $dil): 
                                        $freeentry = json_decode($dil['freeentry'] ?? '{}', true) ?: [];
                                ?>
                                <div class="col-12 col-md-6 col-lg-4">
                                    <div class="card h-100 border-medium shadow-sm">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h5 class="card-title h6 text-dark mb-0"><?= htmlspecialchars($dil['dil'] ?? '') ?></h5>
                                                <span class="badge bg-primary"><?= htmlspecialchars($dil['seviye'] ?? '') ?></span>
                                            </div>
                                            <?php if (!empty($freeentry['sertifika'])): ?>
                                            <div class="mt-2">
                                                <small class="text-medium">
                                                    <i class="fas fa-certificate text-primary me-1"></i>
                                                    <?= htmlspecialchars($freeentry['sertifika']) ?>
                                                </small>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <!-- Debug info for language -->
                                            <?php if (DEVELOPMENT_MODE): ?>
                                            <div class="mt-3 p-2 bg-light rounded">
                                                <small class="text-muted">
                                                    <strong>Debug Record #<?= $index + 1 ?>:</strong><br>
                                                    dil: <?= htmlspecialchars($dil['dil'] ?? 'NULL') ?><br>
                                                    seviye: <?= htmlspecialchars($dil['seviye'] ?? 'NULL') ?><br>
                                                    freeentry: <?= htmlspecialchars(json_encode($freeentry)) ?><br>
                                                    sertifika: <?= htmlspecialchars($freeentry['sertifika'] ?? 'NULL') ?>
                                                </small>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-language fa-3x text-medium mb-3"></i>
                                <p class="text-medium">Bu personelin dil bilgisi bulunmamaktadır.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="card-footer bg-medium">
                    <div class="d-flex flex-wrap gap-2 justify-content-between">
                        <div class="d-flex gap-2">
                            <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary">
                                <i class="fas fa-arrow-left me-1"></i> Genel Görünüm
                            </a>
                        </div>
                        <?php if ($hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? [])): ?>
                        <a href="personnel_section_languages.php?id=<?= $id ?>" class="btn btn-primary">
                            <i class="fas fa-edit me-1"></i> Düzenle
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page(
    'Personel Dil Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'],
    $content,
    true,
    'personnel_detail_view.php?id=' . $id,
    true,
    '',
    'container-fluid',
    '',
    '<link rel="stylesheet" href="' . $config->getAssetUrl('css/personnel_detail_languages.css') . '">
    <script src="' . $config->getAssetUrl('js/personnel_detail_languages.js') . '"></script>'
);
?>
