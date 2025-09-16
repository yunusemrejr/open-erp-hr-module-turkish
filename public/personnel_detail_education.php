<?php
/**
 * YUNUS ERP HR System - Personnel Education Detail View
 * Shows personnel education information in a clean, view-only format
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

try {
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/functions.php';
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/LoggingWrapper.php';
    require_once __DIR__ . '/../includes/header.php';
} catch (Exception $e) {
    die("Required file error: " . $e->getMessage());
}

$config = Config::getInstance();
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

session_start();

// Authentication check
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header('Location: ' . $config->getAuthUrlWithParams(['redirect' => $currentUrl]));
    exit;
}

// Permission check
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_view_education = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Eğitim bilgilerini görüntüleme izniniz yok.</p>";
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

// Load personnel data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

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
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    // Log page access
    try {
        log_page_access('personnel_detail_education', [
            'action' => 'view',
            'personnel_id' => $id,
            'user_id' => $_SESSION['employee_id'],
            'permissions' => array_keys($permissions ?? [])
        ]);
    } catch (Exception $e) {
        error_log("Page access logging failed: " . $e->getMessage());
    }

    $stmt = $pdo->prepare("
        SELECT p.*, d.ad AS departman_adi
        FROM personel p
        LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    $stmt->execute([$id]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        throw new Exception("Personel bulunamadı");
    }

    $personel['departman_adi'] = $personel['departman_adi'] ?: 'Belirtilmemiş';
    
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
    $egitimler = $freeentry['egitimler'] ?? [];
    
    error_log("Successfully loaded education for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
} catch (Exception $e) {
    error_log("Error loading education for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<div class="container-fluid bg-pure-white">
    <div class="row">
        <div class="col-12">
            <!-- Header Section -->
            <div class="bg-medium-gray p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="text-pure-white mb-1">Eğitim</h1>
                        <p class="text-pure-white mb-0">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                    </div>
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-light">
                        <i class="fas fa-arrow-left"></i> Detay Menüsüne Dön
                    </a>
                </div>
            </div>
            
            <?php if (DEVELOPMENT_MODE): ?>
            <div class="alert alert-info">
                <h5>Debug Bilgileri</h5>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Personel ID:</strong> <?= $id ?></p>
                        <p><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                        <p><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                        <p><strong>Eğitim Kayıt Sayısı:</strong> <?= count($egitimler) ?></p>
                        <p><strong>Database Connection:</strong> <?= $pdo ? 'OK' : 'FAILED' ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Education Content -->
            <div class="bg-pure-white p-4">
                <?php if (!empty($egitimler)): ?>
                <div class="mb-4">
                    <h3 class="text-dark-navy mb-3">Eğitim Bilgileri</h3>
                    <div class="row g-3">
                        <?php foreach($egitimler as $index => $row): ?>
                        <div class="col-12">
                            <div class="card border-primary-blue">
                                <div class="card-header bg-primary-blue text-pure-white">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-dark-navy text-pure-white">#<?= $index + 1 ?></span>
                                        <span class="fw-bold"><?= htmlspecialchars($row['egitim_seviyesi'] ?? 'Belirtilmemiş') ?></span>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark-navy">Eğitim Seviyesi</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['egitim_seviyesi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark-navy">Okul Adı</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['okul_adi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark-navy">Bölüm</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['bolum'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark-navy">Başlama Tarihi</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['start_date'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark-navy">Mezuniyet Tarihi</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['mezuniyet_tarihi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <?php if (!empty($row['aciklama'])): ?>
                                        <div class="col-12">
                                            <label class="form-label fw-bold text-dark-navy">Açıklama</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['aciklama']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($row['notlar'])): ?>
                                        <div class="col-12">
                                            <label class="form-label fw-bold text-dark-navy">Notlar</label>
                                            <p class="mb-2"><?= htmlspecialchars($row['notlar']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (DEVELOPMENT_MODE): ?>
                                    <div class="mt-3 p-3 bg-light border rounded">
                                        <h6 class="text-muted">Debug Kayıt #<?= $index + 1 ?></h6>
                                        <small class="text-muted"><?= htmlspecialchars(json_encode($row)) ?></small>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Education Summary -->
                <div class="bg-medium-gray p-4 rounded">
                    <h3 class="text-pure-white mb-3">Eğitim Özeti</h3>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-center">
                                <div class="h2 text-primary-blue"><?= count($egitimler) ?></div>
                                <div class="text-pure-white">Toplam Eğitim</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-center">
                                <div class="h2 text-primary-blue"><?= getLatestEducationYear($egitimler) ?></div>
                                <div class="text-pure-white">Son Eğitim</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-graduation-cap fa-3x text-muted mb-3"></i>
                    <h3 class="text-dark-navy">Eğitim Bilgisi Bulunamadı</h3>
                    <p class="text-muted">Bu personelin henüz eğitim bilgisi kaydı bulunmamaktadır.</p>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Action Buttons -->
            <div class="bg-pure-white p-4 text-center">
                <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary me-2">
                    <i class="fas fa-arrow-left"></i> Detay Menüsüne Dön
                </a>
                <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> Düzenle
                </a>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page('Eğitim - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>

<?php
// Helper functions
function getHighestEducationLevel($egitimler) {
    $levels = ['İlkokul' => 1, 'Ortaokul' => 2, 'Lise' => 3, 'Önlisans' => 4, 'Lisans' => 5, 'Yüksek Lisans' => 6, 'Doktora' => 7];
    $highest = 'Belirtilmemiş';
    $maxLevel = 0;
    
    foreach ($egitimler as $egitim) {
        $level = $egitim['egitim_seviyesi'] ?? '';
        if (isset($levels[$level]) && $levels[$level] > $maxLevel) {
            $maxLevel = $levels[$level];
            $highest = $level;
        }
    }
    return $highest;
}

function getLatestEducationYear($egitimler) {
    $latestYear = 0;
    foreach ($egitimler as $egitim) {
        $mezuniyetTarihi = $egitim['mezuniyet_tarihi'] ?? '';
        if (!empty($mezuniyetTarihi)) {
            $year = date('Y', strtotime($mezuniyetTarihi));
            if ($year > $latestYear) $latestYear = $year;
        }
    }
    return $latestYear > 0 ? $latestYear : 'Belirtilmemiş';
}
?>
