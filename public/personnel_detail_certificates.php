<?php
/**
 * YUNUS ERP HR System - Personnel Certificates Detail View
 * Shows personnel certificates and training information in a clean, view-only format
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

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='alert alert-dark'>Geçersiz isteğiniz.</div><a href='personnel_list.php' class='btn btn-outline-primary'>Listeye dön</a>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';

// Log page access
log_page_access('personnel_detail_certificates', [
    'action' => 'view',
    'personnel_id' => $id,
    'user_id' => $_SESSION['employee_id'],
    'permissions' => array_keys($permissions ?? [])
]);

// Load data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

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

    // Resolve whether requested record is the current user's own personnel record
    $isSelf = resolveIsSelf($pdo, $id);

    // Enforce access rules: if user only has self-view, restrict to their mapped personnel
    if (!$can_read_any && $can_read_self && !$isSelf) {
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    // Load basic personnel info for display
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
        echo "<h2>Personel bulunamadı.</h2><a href='personnel_list.php' class='btn btn-outline-primary'>Listeye dön</a>";
        exit;
    }

    // Load certificates from traditional table
    $sertifikalar = $pdo->prepare("SELECT * FROM sertifika WHERE personelid=?");
    $sertifikalar->execute([$id]);
    $sertifikalar = $sertifikalar->fetchAll(PDO::FETCH_ASSOC);

    // Load certificates from freeentry JSON
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $freeentry_sertifikalar = $freeentry['sertifikalar'] ?? [];

} catch (Exception $e) {
    error_log("Certificates detail view error: " . $e->getMessage());
    echo "<div class='alert alert-dark'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}

ob_start();
?>

<!-- Certificates Detail View -->
<div class="container-fluid py-4">
    <div class="card shadow-primary border-0">
        <div class="card-header bg-dark text-light">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <div>
                        <h1 class="h3 mb-0">Sertifikalar</h1>
                        <p class="mb-0 text-light">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-body bg-light">
            <!-- General Debug Info -->
            <?php if (DEVELOPMENT_MODE): ?>
            <div class="alert alert-info mb-4">
                <h4 class="h6 mb-2">Certificates Debug Info</h4>
                <div class="row">
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Personel ID:</strong> <?= $id ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Traditional certificates count:</strong> <?= count($sertifikalar) ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Freeentry certificates count:</strong> <?= count($freeentry_sertifikalar) ?></p>
                    </div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Freeentry keys:</strong> <?= htmlspecialchars(implode(', ', array_keys($freeentry))) ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="certificates-container">
                <!-- All Certificates Display -->
                <?php 
                // Combine both certificate sources into one array
                $all_certificates = [];
                
                // Add traditional certificates with source info
                foreach($sertifikalar as $cert) {
                    $all_certificates[] = [
                        'ad' => $cert['ad'] ?? 'Belirtilmemiş',
                        'kurum' => $cert['kurum'] ?? 'Belirtilmemiş',
                        'verilis_tarihi' => $cert['verilis_tarihi'] ?? 'Belirtilmemiş',
                        'bitis_tarihi' => $cert['bitis_tarihi'] ?? 'Belirtilmemiş',
                        'aciklama' => null,
                        'source' => 'traditional'
                    ];
                }
                
                // Add freeentry certificates with source info
                foreach($freeentry_sertifikalar as $cert) {
                    $all_certificates[] = [
                        'ad' => $cert['ad'] ?? 'Belirtilmemiş',
                        'kurum' => $cert['kurum'] ?? 'Belirtilmemiş',
                        'verilis_tarihi' => $cert['verilis_tarihi'] ?? 'Belirtilmemiş',
                        'bitis_tarihi' => $cert['bitis_tarihi'] ?? 'Belirtilmemiş',
                        'aciklama' => $cert['aciklama'] ?? null,
                        'source' => 'freeentry'
                    ];
                }
                
                // Sort certificates by name for better organization
                usort($all_certificates, function($a, $b) {
                    return strcmp($a['ad'], $b['ad']);
                });
                ?>
                
                <?php if (!empty($all_certificates)): ?>
                <div class="mb-5">
                     <div class="row g-4">
                        <?php foreach($all_certificates as $index => $cert): ?>
                        <div class="col-12 col-lg-6 col-xl-4">
                            <div class="card border-primary h-100">
                                <div class="card-header bg-primary text-light">
                                    <h4 class="h6 mb-0"><?= htmlspecialchars($cert['ad']) ?></h4>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                                <label class="fw-bold text-dark mb-0">Kurum</label>
                                                <span class="text-primary"><?= htmlspecialchars($cert['kurum']) ?></span>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                                <label class="fw-bold text-dark mb-0">Veriliş Tarihi</label>
                                                <span class="text-medium"><?= htmlspecialchars($cert['verilis_tarihi']) ?></span>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center p-2 bg-light rounded">
                                                <label class="fw-bold text-dark mb-0">Bitiş Tarihi</label>
                                                <span class="text-medium"><?= htmlspecialchars($cert['bitis_tarihi']) ?></span>
                                            </div>
                                        </div>
                                        <?php if (!empty($cert['aciklama'])): ?>
                                        <div class="col-12">
                                            <div class="p-2 bg-light rounded">
                                                <label class="fw-bold text-dark mb-2 d-block">Açıklama</label>
                                                <span class="text-medium"><?= htmlspecialchars($cert['aciklama']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Debug info for certificate -->
                                    <?php if (DEVELOPMENT_MODE): ?>
                                    <div class="mt-3 p-3 bg-warning text-dark rounded">
                                        <h5 class="h6 mb-2">Debug Record #<?= $index + 1 ?></h5>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>ad:</strong> <?= htmlspecialchars($cert['ad']) ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>kurum:</strong> <?= htmlspecialchars($cert['kurum']) ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>verilis_tarihi:</strong> <?= htmlspecialchars($cert['verilis_tarihi']) ?></p>
                                            </div>
                                            <div class="col-6">
                                                <p class="mb-1 small"><strong>bitis_tarihi:</strong> <?= htmlspecialchars($cert['bitis_tarihi']) ?></p>
                                            </div>
                                            <?php if (!empty($cert['aciklama'])): ?>
                                            <div class="col-12">
                                                <p class="mb-0 small"><strong>aciklama:</strong> <?= htmlspecialchars($cert['aciklama']) ?></p>
                                            </div>
                                            <?php endif; ?>
                                            <div class="col-12">
                                                <p class="mb-0 small"><strong>source:</strong> <?= htmlspecialchars($cert['source']) ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php else: ?>
                <!-- No Certificates Message -->
                <div class="text-center py-5">
                    <div class="mb-4">
                        <i class="fa-solid fa-certificate fa-3x text-medium"></i>
                    </div>
                    <h3 class="text-dark mb-3">Bu personelin sertifikası bulunmamaktadır</h3>
                    <p class="text-medium mb-4">Henüz herhangi bir sertifika veya eğitim belgesi eklenmemiş.</p>
                </div>
                <?php endif; ?>
            </div>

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
render_full_page(
    'Sertifikalar - ' . $personel['ad'] . ' ' . $personel['soyad'],
    $content,
    true,
    'personnel_detail_sections.php?id=' . $id,
    true,
    '',
    'container-fluid',
    '',
    ''
);
?>
