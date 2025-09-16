<?php
/**
 * YUNUS ERP HR System - Personnel Assets Detail View
 * Shows personnel asset assignments (zimmet) in a clean, view-only format
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

echo "<!-- DEBUG: Starting page load -->\n";

try {
    require_once __DIR__ . '/../includes/Config.php';
    echo "<!-- DEBUG: Config loaded -->\n";
} catch (Exception $e) {
    die("Config error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/functions.php';
    echo "<!-- DEBUG: Functions loaded -->\n";
} catch (Exception $e) {
    die("Functions error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/db.php';
    echo "<!-- DEBUG: DB loaded -->\n";
} catch (Exception $e) {
    die("DB error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/LoggingWrapper.php';
    echo "<!-- DEBUG: LoggingWrapper loaded -->\n";
} catch (Exception $e) {
    die("LoggingWrapper error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/header.php';
    echo "<!-- DEBUG: Header loaded -->\n";
} catch (Exception $e) {
    die("Header error: " . $e->getMessage());
}

$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

echo "<!-- DEBUG: Development mode: " . (DEVELOPMENT_MODE ? 'ON' : 'OFF') . " -->\n";

try {
    session_start();
    echo "<!-- DEBUG: Session started -->\n";
} catch (Exception $e) {
    die("Session error: " . $e->getMessage());
}

// Authentication check
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true
) {
    echo "<!-- DEBUG: Authentication failed -->\n";
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

echo "<!-- DEBUG: Authentication passed -->\n";

// Permission check
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_view_assets = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Demirbaş bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
echo "<!-- DEBUG: Personnel ID: $id -->\n";

if ($id <= 0) {
    echo "<!-- DEBUG: Invalid ID -->\n";
    echo "<div class='error'>Geçersiz personel ID.</div><a href='personnel_list.php'>Listeye dön</a>";
    exit;
}

// Load personnel data
try {
    echo "<!-- DEBUG: Starting data load -->\n";
    
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');
    
    echo "<!-- DEBUG: Database connection established -->\n";

    // Check if user can view this specific personnel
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
        echo "<!-- DEBUG: Access denied for this specific personnel -->\n";
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    // Log page access
    try {
        log_page_access('personnel_detail_assets', [
            'action' => 'view',
            'personnel_id' => $id,
            'user_id' => $_SESSION['employee_id'],
            'permissions' => array_keys($permissions ?? [])
        ]);
        echo "<!-- DEBUG: Page access logged -->\n";
    } catch (Exception $e) {
        echo "<!-- DEBUG: Page access logging failed: " . $e->getMessage() . " -->\n";
    }

    // Join departman table using department_id from freeentry (matching original pattern)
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
        throw new Exception("Personel bulunamadı");
    }

    echo "<!-- DEBUG: Personnel data loaded -->\n";

    // Fallback if no departman match
    if (empty($personel['departman_adi'])) {
        $personel['departman_adi'] = 'Belirtilmemiş';
    }

    // Extract position from freeentry
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
    
    echo "<!-- DEBUG: Freeentry parsed, keys: " . implode(', ', array_keys($freeentry)) . " -->\n";
    
    // Load zimmet with demirbas details (matching original pattern)
    $zimmetler = [];
    try {
        $zq = $pdo->prepare("SELECT z.*, d.ad, d.marka, d.model, d.seri_no FROM zimmet z LEFT JOIN demirbas d ON d.demirbasid = z.demirbasid WHERE z.personelid = ?");
        $zq->execute([$id]);
        $zimmetler = $zq->fetchAll(PDO::FETCH_ASSOC);
        
        // Initialize zimmet debug logging if function doesn't exist
        if (!function_exists('zimmet_debug_log')) {
            function zimmet_debug_log($message, $context = []) {
                try { 
                    error_log(json_encode(['ts'=>date('Y-m-d H:i:s'),'event'=>$message,'ctx'=>$context])."\n", 3, __DIR__.'/zimmetlog.log'); 
                } catch (Throwable $e) {}
            }
        }
        zimmet_debug_log('view_load', ['personelid'=>$id, 'count'=>count($zimmetler)]);
        
        echo "<!-- DEBUG: Assets data count: " . count($zimmetler) . " -->\n";
        
    } catch (Exception $e) {
        error_log('Error loading zimmetler: '. $e->getMessage());
        if (function_exists('zimmet_debug_log')) { 
            zimmet_debug_log('view_error', ['personelid'=>$id, 'err'=>$e->getMessage()]); 
        }
        echo "<!-- DEBUG: Assets loading error: " . $e->getMessage() . " -->\n";
    }
    
    // Log successful load for debugging
    error_log("Successfully loaded assets for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading assets for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<section class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h2 text-dark mb-1">Demirbaş Atamaları</h1>
                    <p class="text-muted mb-0">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                </div>
                <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Detay Menüsüne Dön
                </a>
            </div>
            
            <?php if (DEVELOPMENT_MODE): ?>
            <div class="alert alert-info">
                <h5 class="alert-heading">Debug Bilgileri</h5>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Personel ID:</strong> <?= $id ?></p>
                        <p class="mb-1"><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                        <p class="mb-1"><strong>Personel Soyadı:</strong> <?= htmlspecialchars($personel['soyad'] ?? 'NULL') ?></p>
                        <p class="mb-1"><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                        <p class="mb-1"><strong>Demirbaş Sayısı:</strong> <?= count($zimmetler) ?></p>
                        <p class="mb-1"><strong>Freeentry Anahtarları:</strong> <?= implode(', ', array_keys($freeentry)) ?></p>
                        <p class="mb-1"><strong>Database Connection:</strong> <?= $pdo ? 'OK' : 'FAILED' ?></p>
                    </div>
                </div>
                <?php if (!empty($zimmetler)): ?>
                <hr>
                <p class="mb-1"><strong>İlk Demirbaş Anahtarları:</strong> <?= implode(', ', array_keys($zimmetler[0])) ?></p>
                <p class="mb-1"><strong>İlk Demirbaş Verisi:</strong> <?= htmlspecialchars(json_encode($zimmetler[0])) ?></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($zimmetler)): ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-primary text-white">
                    <h3 class="h5 mb-0">Demirbaş Atamaları</h3>
                </div>
                <div class="card-body p-0">
                    <?php foreach($zimmetler as $index => $z): ?>
                    <div class="border-bottom p-4 <?= $index === count($zimmetler) - 1 ? 'border-0' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="badge bg-light text-dark border">#<?= $index + 1 ?></span>
                            <span class="badge <?= getAssetStatus($z) === 'returned' ? 'bg-light text-dark border' : 'bg-primary text-white' ?>">
                                <?= getAssetStatusText($z) ?>
                            </span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Demirbaş Adı</small>
                                    <span class="fw-semibold"><?= htmlspecialchars($z['ad'] ?? 'Belirtilmemiş') ?></span>
                                </div>
                            </div>
                            <?php if (!empty($z['marka'])): ?>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Marka</small>
                                    <span><?= htmlspecialchars($z['marka']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($z['model'])): ?>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Model</small>
                                    <span><?= htmlspecialchars($z['model']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($z['seri_no'])): ?>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Seri No</small>
                                    <span class="font-monospace"><?= htmlspecialchars($z['seri_no']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Zimmet Tarihi</small>
                                    <span><?= htmlspecialchars($z['zimmet_tarihi'] ?? 'Belirtilmemiş') ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">İade Tarihi</small>
                                    <span class="<?= !empty($z['iade_tarihi']) ? 'text-primary' : 'text-primary' ?>">
                                        <?= htmlspecialchars($z['iade_tarihi'] ?? 'Aktif Zimmet') ?>
                                    </span>
                                </div>
                            </div>
                            
                            <?php 
                            $zimmet_fe = json_decode($z['freeentry'] ?? '{}', true) ?: [];
                            if (!empty($zimmet_fe['aciklama'])): ?>
                            <div class="col-12">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Açıklama</small>
                                    <span><?= htmlspecialchars($zimmet_fe['aciklama']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($zimmet_fe['durum'])): ?>
                            <div class="col-md-6">
                                <div class="d-flex flex-column">
                                    <small class="text-muted fw-bold">Durum</small>
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($zimmet_fe['durum']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (DEVELOPMENT_MODE): ?>
                        <div class="mt-3 p-3 bg-light rounded">
                            <h6 class="fw-bold">Debug Demirbaş #<?= $index + 1 ?></h6>
                            <div class="row g-2 small">
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>ad:</strong> <?= htmlspecialchars($z['ad'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>marka:</strong> <?= htmlspecialchars($z['marka'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>model:</strong> <?= htmlspecialchars($z['model'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>seri_no:</strong> <?= htmlspecialchars($z['seri_no'] ?? 'NULL') ?></p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>zimmet_tarihi:</strong> <?= htmlspecialchars($z['zimmet_tarihi'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>iade_tarihi:</strong> <?= htmlspecialchars($z['iade_tarihi'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>aciklama:</strong> <?= htmlspecialchars($zimmet_fe['aciklama'] ?? 'NULL') ?></p>
                                    <p class="mb-1"><strong>durum:</strong> <?= htmlspecialchars($zimmet_fe['durum']) ?></p>
                                </div>
                            </div>
                            <details class="mt-2">
                                <summary class="fw-bold">Tam Kayıt</summary>
                                <pre class="small mt-2"><?= htmlspecialchars(json_encode($z, JSON_PRETTY_PRINT)) ?></pre>
                            </details>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-light text-dark border">
                    <h3 class="h5 mb-0">Demirbaş Özeti</h3>
                </div>
                <div class="card-body">
                    <div class="row g-3 text-center">
                        <div class="col-md-4">
                            <div class="p-3">
                                <div class="h4 text-primary mb-1"><?= count($zimmetler) ?></div>
                                <small class="text-muted">Toplam Demirbaş</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3">
                                <div class="h4 text-primary mb-1"><?= count(array_filter($zimmetler, function($z) { return empty($z['iade_tarihi']); })) ?></div>
                                <small class="text-muted">Aktif Zimmet</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3">
                                <div class="h4 text-primary mb-1"><?= count(array_filter($zimmetler, function($z) { return !empty($z['iade_tarihi']); })) ?></div>
                                <small class="text-muted">İade Edilen</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="card border-0 shadow-sm text-center py-5">
                <div class="card-body">
                    <i class="fas fa-boxes fa-3x text-muted mb-3"></i>
                    <h3 class="h5 text-muted">Demirbaş Ataması Bulunamadı</h3>
                    <p class="text-muted mb-0">Bu personelin henüz demirbaş ataması bulunmamaktadır.</p>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="d-flex gap-2 justify-content-center">
                <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Detay Menüsüne Dön
                </a>
                <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                    <i class="fas fa-edit me-2"></i>Düzenle
                </a>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
render_full_page('Demirbaş Atamaları - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container');
?>

<?php
// Helper functions for asset status
function getAssetStatus($asset) {
    return !empty($asset['iade_tarihi']) ? 'returned' : 'active';
}

function getAssetStatusText($asset) {
    return !empty($asset['iade_tarihi']) ? 'İade Edildi' : 'Aktif Zimmet';
}
?>
