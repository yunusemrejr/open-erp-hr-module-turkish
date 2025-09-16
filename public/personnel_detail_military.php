<?php
/**
 * YUNUS ERP HR System - Personnel Detail Military Section
 * Shows military service information in a clean, view-only format
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
$config = Config::getInstance();

// Local fallback for decrypt_sensitive_data if not available on target environment
if (!function_exists('decrypt_sensitive_data')) {
    function decrypt_sensitive_data($encrypted) {
        if ($encrypted === '' || $encrypted === null) {
            return '';
        }
        $config = Config::getInstance();
        $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
        if (empty($key)) {
            return $encrypted;
        }
        $cipher = 'AES-256-CBC';
        $ivlen = openssl_cipher_iv_length($cipher);
        $data = base64_decode($encrypted, true);
        if ($data === false) {
            return $encrypted;
        }
        $iv = substr($data, 0, $ivlen);
        $ciphertext = substr($data, $ivlen);
        $plain = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        return ($plain === false) ? $encrypted : $plain;
    }
}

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
$can_delete = $hasAdmin || in_array('delete_any_personnel_hr', $permissions ?? []);

// Check sub-module permissions
$can_view_military = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='error'>Geçersiz personel ID.</div><a href='personnel_list.php'>Listeye dön</a>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';

// Log page access
log_page_access('personnel_detail_military', [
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

    // Load basic personnel info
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
        echo "<h2>Personel bulunamadı.</h2><a href='personnel_list.php'>Listeye dön</a>";
        exit;
    }

    // Load military data from askerlik table
    $askerlik_data = [];
    try {
        $askerlik_stmt = $pdo->prepare("SELECT * FROM askerlik WHERE personelid = ? ORDER BY askerlikid ASC");
        $askerlik_stmt->execute([$id]);
        $askerlik_data = $askerlik_stmt->fetchAll(PDO::FETCH_ASSOC);
        error_log("Military data loaded successfully. Count: " . count($askerlik_data));
    } catch (Exception $e) {
        error_log("Error loading military data: " . $e->getMessage());
    }

    // Load military data from main personel.freeentry (new system)
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $freeentry_military = $freeentry['askerlik_data'] ?? [];

    // If no data in freeentry, use table data
    if (empty($freeentry_military) && !empty($askerlik_data)) {
        $freeentry_military = $askerlik_data;
    }

} catch (Exception $e) {
    error_log("Military detail view error: " . $e->getMessage());
    echo "<div class='error'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}

ob_start();
?>

<!-- Military Service Information Section -->
<section class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-primary text-white">
        <div class="d-flex align-items-center">
            <i class="fas fa-shield-alt me-2"></i>
            <div>
                <h2 class="h4 mb-0">Askerlik Bilgileri</h2>
                <p class="mb-0 small opacity-75"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?> </p>
            </div>
        </div>
    </div>

    <div class="card-body">
        <!-- General Debug Info -->
        <?php if (DEVELOPMENT_MODE): ?>
        <div class="alert alert-info small">
            <strong>Debug Info:</strong><br>
            Personel ID: <?= $id ?><br>
            Military data count: <?= count($freeentry_military) ?><br>
            Table data count: <?= count($askerlik_data) ?><br>
            Freeentry keys: <?= htmlspecialchars(implode(', ', array_keys($freeentry))) ?>
        </div>
        <?php endif; ?>

        <!-- Military Service Records -->
        <div class="military-records">
            <?php if (!empty($freeentry_military)): ?>
                <?php foreach ($freeentry_military as $index => $military): ?>
                    <?php 
                    // Handle both data structures: freeentry and table data
                    $military_fe = [];
                    if (isset($military['freeentry']) && !empty($military['freeentry'])) {
                        $military_fe = json_decode($military['freeentry'], true) ?: [];
                    }
                    
                    // Determine field values based on data source
                    $durum = $military['askerlik_durumu'] ?? $military['durum'] ?? '';
                    $baslama_tarihi = $military_fe['baslama_tarihi'] ?? $military['baslama_tarihi'] ?? '';
                    $bitis_tarihi = $military_fe['bitis_tarihi'] ?? $military['bitis_tarihi'] ?? '';
                    $gorev_yeri = $military_fe['gorev_yeri'] ?? $military['gorev_yeri'] ?? '';
                    $rutbe = $military_fe['rutbe'] ?? $military['rutbe'] ?? '';
                    $tecil_tarihi = $military['tecil_tarihi'] ?? '';
                    ?>
                    
                    <div class="card mb-3 border-start border-4 border-primary">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h3 class="h6 mb-0">Askerlik Kaydı #<?= $index + 1 ?></h3>
                            <?php if (!empty($durum)): ?>
                            <span class="badge bg-<?= strtolower(str_replace([' ', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], ['-', 'i', 'g', 'u', 's', 'o', 'c'], $durum)) === 'tamamlandi' ? 'primary' : (strtolower(str_replace([' ', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], ['-', 'i', 'g', 'u', 's', 'o', 'c'], $durum)) === 'tecil' ? 'info' : 'secondary') ?>">
                                <?= htmlspecialchars($durum) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="card-body">
                            <div class="row">
                                <?php if (!empty($durum)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Askerlik Durumu:</strong>
                                        <span><?= htmlspecialchars($durum) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($baslama_tarihi)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Başlama Tarihi:</strong>
                                        <span><?= htmlspecialchars($baslama_tarihi) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($bitis_tarihi)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Bitiş Tarihi:</strong>
                                        <span><?= htmlspecialchars($bitis_tarihi) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($gorev_yeri)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Görev Yeri:</strong>
                                        <span><?= htmlspecialchars($gorev_yeri) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($rutbe)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Rütbe:</strong>
                                        <span><?= htmlspecialchars($rutbe) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($tecil_tarihi)): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Tecil Tarihi:</strong>
                                        <span><?= htmlspecialchars($tecil_tarihi) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Additional fields from freeentry -->
                                <?php if (!empty($military_fe['aciklama'])): ?>
                                <div class="col-12 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Açıklama:</strong>
                                        <span><?= htmlspecialchars($military_fe['aciklama']) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($military_fe['notlar'])): ?>
                                <div class="col-12 mb-2">
                                    <div class="d-flex">
                                        <strong class="text-muted me-2" style="min-width: 120px;">Notlar:</strong>
                                        <span><?= htmlspecialchars($military_fe['notlar']) ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Debug info for military record -->
                        <?php if (DEVELOPMENT_MODE): ?>
                        <div class="card-footer bg-light small text-muted">
                            <strong>Debug Record #<?= $index + 1 ?>:</strong><br>
                            durum: <?= htmlspecialchars($durum ?? 'NULL') ?><br>
                            baslama_tarihi: <?= htmlspecialchars($baslama_tarihi ?? 'NULL') ?><br>
                            bitis_tarihi: <?= htmlspecialchars($bitis_tarihi ?? 'NULL') ?><br>
                            gorev_yeri: <?= htmlspecialchars($gorev_yeri ?? 'NULL') ?><br>
                            rutbe: <?= htmlspecialchars($rutbe ?? 'NULL') ?><br>
                            tecil_tarihi: <?= htmlspecialchars($tecil_tarihi ?? 'NULL') ?><br>
                            Full record: <?= htmlspecialchars(json_encode($military)) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-info-circle text-muted fa-3x mb-3"></i>
                    <p class="text-muted">Bu personelin askerlik bilgisi bulunmamaktadır.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Navigation -->
        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
            <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i> Tüm Bölümlere Dön
            </a>
            <div>
                <a href="personnel_detail_view.php?id=<?= $id ?>" class="btn btn-primary me-2">
                    <i class="fas fa-eye me-1"></i> Tam Görünüm
                </a>
                <?php if ($can_update): ?>
                <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-outline-primary">
                    <i class="fas fa-edit me-1"></i> Düzenle
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
render_full_page(
    'Askerlik Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'],
    $content,
    true,
    'personnel_detail_sections.php?id=' . $id,
    true,
    '',
    'container',
    '',
''
);
?>
