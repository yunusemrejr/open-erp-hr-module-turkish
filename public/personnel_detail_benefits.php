<?php
/**
 * YUNUS ERP HR System - Personnel Benefits Detail View
 * Shows personnel benefits (yan haklar) in a clean, view-only format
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
    require_once __DIR__ . '/../includes/header.php'; // Include header.php for render_full_page function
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
$can_view_benefits = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Yan hak bilgilerini görüntüleme izniniz yok.</p>";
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
        log_page_access('personnel_detail_benefits', [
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
    
    // Load yanhak from both sources: main personel.freeentry AND yanhak table (matching original pattern)
    $yanhaklar = [];
    
    // First try to load from main personel.freeentry
    if (!empty($freeentry['yanhak_data'])) {
        $yanhaklar = $freeentry['yanhak_data'];
        error_log("Yanhak data loaded from freeentry. Count: " . count($yanhaklar) . " for personel ID: " . $id);
        echo "<!-- DEBUG: Benefits loaded from freeentry, count: " . count($yanhaklar) . " -->\n";
    }
    
    // If no data in freeentry, try to load from yanhak table (fallback)
    if (empty($yanhaklar)) {
        try {
            $yq = $pdo->prepare("SELECT * FROM yanhak WHERE personelid = ?");
            $yq->execute([$id]);
            $yanhaklar = $yq->fetchAll(PDO::FETCH_ASSOC);
            error_log("Yanhak data loaded from yanhak table. Count: " . count($yanhaklar) . " for personel ID: " . $id);
            echo "<!-- DEBUG: Benefits loaded from yanhak table, count: " . count($yanhaklar) . " -->\n";
        } catch (Exception $e) {
            error_log('Error loading yanhaklar from table: '. $e->getMessage());
            echo "<!-- DEBUG: Benefits table loading error: " . $e->getMessage() . " -->\n";
        }
    }
    
    error_log("Final yanhak data count: " . count($yanhaklar) . " for personel ID: " . $id);
    error_log("Freeentry keys available: " . implode(', ', array_keys($freeentry)));
    error_log("Yanhak data structure: " . json_encode($yanhaklar));
    
    echo "<!-- DEBUG: Final benefits count: " . count($yanhaklar) . " -->\n";
    
    // Log successful load for debugging
    error_log("Successfully loaded benefits for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading benefits for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<div class="container-fluid py-4">
    <div class="card shadow-primary border-0">
        <div class="card-header bg-dark text-light">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-light me-3">
                        <i class="fa-solid fa-arrow-left"></i> Detay Menüsüne Dön
                    </a>
                    <div>
                        <h1 class="h3 mb-0">Yan Haklar</h1>
                        <p class="mb-0 text-light">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-body bg-light">
            <?php if (DEVELOPMENT_MODE): ?>
            <div class="alert alert-info mb-4">
                <h4 class="h6 mb-2">Debug Bilgileri</h4>
                <div class="row">
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Personel ID:</strong> <?= $id ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Yan Hak Sayısı:</strong> <?= count($yanhaklar) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Freeentry Anahtarları:</strong> <?= implode(', ', array_keys($freeentry)) ?></p>
                    </div>
                </div>
                <?php if (!empty($yanhaklar)): ?>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>İlk Yan Hak Anahtarları:</strong> <?= implode(', ', array_keys($yanhaklar[0])) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>İlk Yan Hak Verisi:</strong> <?= htmlspecialchars(json_encode($yanhaklar[0])) ?></p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Yan Haklar -->
            <?php if (!empty($yanhaklar)): ?>
            <div class="row g-4 mb-4">
                <?php foreach($yanhaklar as $index => $yh): ?>
                <div class="col-12 col-lg-6">
                    <div class="card border-primary h-100">
                        <div class="card-header bg-primary text-light d-flex justify-content-between align-items-center">
                            <h3 class="h5 mb-0">Yan Hak #<?= $index + 1 ?></h3>
                            <span class="badge <?= getBenefitStatus($yh) === 'expired' ? 'bg-danger' : (getBenefitStatus($yh) === 'permanent' ? 'bg-success' : 'bg-warning') ?>">
                                <?= getBenefitStatusText($yh) ?>
                            </span>
                        </div>
                        
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Hak Adı:</label>
                                        <span class="text-primary"><?= htmlspecialchars($yh['ad'] ?? 'Belirtilmemiş') ?></span>
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Açıklama:</label>
                                        <span class="text-medium"><?= htmlspecialchars($yh['aciklama'] ?? 'Açıklama yok') ?></span>
                                    </div>
                                </div>
                                
                                <?php 
                                // Handle both data structures: freeentry and table data
                                $table_freeentry = [];
                                if (isset($yh['freeentry']) && !empty($yh['freeentry'])) {
                                    $table_freeentry = json_decode($yh['freeentry'], true) ?: [];
                                }
                                
                                // Display additional fields from table freeentry
                                if (!empty($table_freeentry['miktar'])): ?>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Miktar:</label>
                                        <span class="text-medium"><?= htmlspecialchars($table_freeentry['miktar']) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($table_freeentry['birim'])): ?>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Birim:</label>
                                        <span class="text-medium"><?= htmlspecialchars($table_freeentry['birim']) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($table_freeentry['baslama_tarihi'])): ?>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Başlama Tarihi:</label>
                                        <span class="text-medium"><?= htmlspecialchars($table_freeentry['baslama_tarihi']) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($table_freeentry['bitis_tarihi'])): ?>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                        <label class="fw-bold text-dark mb-0">Bitiş Tarihi:</label>
                                        <span class="text-medium <?= isBenefitExpired($table_freeentry['bitis_tarihi']) ? 'text-danger' : 'text-success' ?>">
                                            <?= htmlspecialchars($table_freeentry['bitis_tarihi']) ?>
                                            <?php if (isBenefitExpired($table_freeentry['bitis_tarihi'])): ?>
                                            <i class="fa-solid fa-exclamation-triangle ms-1" title="Bu yan hak süresi dolmuş"></i>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (DEVELOPMENT_MODE): ?>
                            <div class="mt-3 p-3 bg-warning text-dark rounded">
                                <h5 class="h6 mb-2">Debug Yan Hak #<?= $index + 1 ?></h5>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>ad:</strong> <?= htmlspecialchars($yh['ad'] ?? 'NULL') ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>aciklama:</strong> <?= htmlspecialchars($yh['aciklama'] ?? 'NULL') ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>Has freeentry:</strong> <?= isset($yh['freeentry']) ? 'YES' : 'NO' ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>Table freeentry keys:</strong> <?= implode(', ', array_keys($table_freeentry)) ?></p>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>miktar:</strong> <?= htmlspecialchars($table_freeentry['miktar'] ?? 'NULL') ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>birim:</strong> <?= htmlspecialchars($table_freeentry['birim'] ?? 'NULL') ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>baslama_tarihi:</strong> <?= htmlspecialchars($table_freeentry['baslama_tarihi'] ?? 'NULL') ?></p>
                                    </div>
                                    <div class="col-6">
                                        <p class="mb-1 small"><strong>bitis_tarihi:</strong> <?= htmlspecialchars($table_freeentry['bitis_tarihi'] ?? 'NULL') ?></p>
                                    </div>
                                </div>
                                <p class="mb-0 small"><strong>Full record:</strong> <?= htmlspecialchars(json_encode($yh)) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Benefits Summary -->
            <div class="card border-info mb-4">
                <div class="card-header bg-info text-light">
                    <h3 class="h5 mb-0">Yan Hak Özeti</h3>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 text-primary mb-1"><?= count($yanhaklar) ?></div>
                                <div class="text-muted">Toplam Yan Hak</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 text-success mb-1"><?= count(array_filter($yanhaklar, function($yh) { return !isBenefitExpired(getBenefitEndDate($yh)); })) ?></div>
                                <div class="text-muted">Aktif Yan Hak</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h4 text-danger mb-1"><?= count(array_filter($yanhaklar, function($yh) { return isBenefitExpired(getBenefitEndDate($yh)); })) ?></div>
                                <div class="text-muted">Süresi Dolmuş</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php else: ?>
            <!-- No Benefits Message -->
            <div class="text-center py-5">
                <div class="mb-4">
                    <i class="fa-solid fa-gift fa-3x text-medium"></i>
                </div>
                <h4 class="text-dark mb-3">Yan Hak Bilgisi Bulunamadı</h4>
                <p class="text-medium mb-4">Bu personelin henüz yan hak bilgisi bulunmamaktadır.</p>
            </div>
            <?php endif; ?>

            <!-- Navigation -->
            <div class="d-flex flex-wrap gap-2 justify-content-center mt-5">
                <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Detay Menüsüne Dön
                </a>
                <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                    <i class="fa-solid fa-edit"></i> Düzenle
                </a>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page('Yan Haklar - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>

<?php
// Helper functions for benefit status
function getBenefitStatus($benefit) {
    $endDate = getBenefitEndDate($benefit);
    if (empty($endDate)) {
        return 'permanent';
    }
    return isBenefitExpired($endDate) ? 'expired' : 'active';
}

function getBenefitStatusText($benefit) {
    $endDate = getBenefitEndDate($benefit);
    if (empty($endDate)) {
        return 'Süresiz';
    }
    return isBenefitExpired($endDate) ? 'Süresi Dolmuş' : 'Aktif';
}

function getBenefitEndDate($benefit) {
    if (isset($benefit['freeentry']) && !empty($benefit['freeentry'])) {
        $table_freeentry = json_decode($benefit['freeentry'], true) ?: [];
        return $table_freeentry['bitis_tarihi'] ?? null;
    }
    return null;
}

function isBenefitExpired($endDate) {
    if (empty($endDate)) {
        return false;
    }
    
    $expiryDate = strtotime($endDate);
    if ($expiryDate === false) {
        return false;
    }
    
    $currentDate = time();
    return $expiryDate < $currentDate;
}
?>
