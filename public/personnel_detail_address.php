<?php
/**
 * YUNUS ERP HR System - Personnel Address Detail View
 * Shows personnel address information in a clean, view-only format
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
    require_once __DIR__ . '/../includes/footer.php';
} catch (Exception $e) {
    die("Error loading includes: " . $e->getMessage());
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
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Permission check
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_view_address = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Adres bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='alert bg-dark-navy text-pure-white border-0'>Geçersiz personel ID.</div><a href='personnel_list.php' class='btn bg-medium-gray text-pure-white'>Listeye dön</a>";
    exit;
}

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
        log_page_access('personnel_detail_address', [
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
        LEFT JOIN departman d 
          ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    $stmt->execute([$id]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        throw new Exception("Personel bulunamadı");
    }

    if (empty($personel['departman_adi'])) {
        $personel['departman_adi'] = 'Belirtilmemiş';
    }

    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
    
    // Decrypt sensitive data for display
    if (!empty($personel['sicil_no'])) {
        $original_sicil = $personel['sicil_no'];
        $decrypted_sicil = decrypt_sensitive_string($personel['sicil_no']);
        if ($decrypted_sicil !== null) {
            $personel['sicil_no'] = $decrypted_sicil;
        } else {
            error_log("Failed to decrypt SGK /Sicil No for personnel ID {$id}, encrypted: '{$original_sicil}'");
        }
    }
    
    // Load address data from adres table
    $adres_data = [];
    try {
        $adres_stmt = $pdo->prepare("SELECT * FROM adres WHERE personelid = ?");
        $adres_stmt->execute([$id]);
        $adres_data = $adres_stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Error loading adres from table: '. $e->getMessage());
    }
    
} catch (Exception $e) {
    error_log("Address detail view error: " . $e->getMessage());
    echo "<div class='alert bg-dark-navy text-pure-white border-0'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
}

ob_start();
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card border-0">
                <div class="card-header bg-primary-blue text-pure-white">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-map-marker-alt me-3 fs-4"></i>
                        <div>
                            <h1 class="h3 mb-1">Adres Bilgileri</h1>
                            <p class="mb-0"><?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-briefcase text-primary-blue me-2"></i>
                                <span class="fw-bold"><?= htmlspecialchars($personel['position']) ?></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-building text-primary-blue me-2"></i>
                                <span class="fw-bold"><?= htmlspecialchars($personel['departman_adi']) ?></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-id-card text-primary-blue me-2"></i>
                                <span class="fw-bold"><?= htmlspecialchars($personel['sicil_no'] ?? 'Belirtilmemiş') ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if (DEVELOPMENT_MODE): ?>
                    <div class="alert bg-primary-blue text-pure-white border-0">
                        <h6 class="alert-heading">Debug Information</h6>
                        <p class="mb-1"><strong>Personnel ID:</strong> <?= $id ?></p>
                        <p class="mb-1"><strong>Address Data Count:</strong> <?= count($adres_data) ?></p>
                        <p class="mb-0"><strong>Freeentry Keys:</strong> <?= htmlspecialchars(implode(', ', array_keys($freeentry))) ?></p>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($adres_data)): ?>
                        <div class="row g-4">
                            <?php foreach ($adres_data as $index => $adres): ?>
                                <?php $adres_fe = json_decode($adres['freeentry'] ?? '{}', true) ?: []; ?>
                                <div class="col-12">
                                    <div class="card border-primary-blue">
                                        <div class="card-header bg-pure-white border-bottom border-primary-blue d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-map-marker-alt text-primary-blue me-2"></i>
                                                <span class="fw-bold"><?= htmlspecialchars($adres['adres_tipi'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                            <span class="badge <?= getAddressPriorityClass(getAddressPriority($adres['adres_tipi'] ?? '')) ?>">
                                                <?= getAddressPriorityText(getAddressPriority($adres['adres_tipi'] ?? '')) ?>
                                            </span>
                                        </div>
                                        
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <?php if (!empty($adres['mahalle'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Mahalle</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres['mahalle']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres_fe['cadde_sokak']) || !empty($adres['acik_adres'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Cadde/Sokak</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres_fe['cadde_sokak'] ?? $adres['acik_adres'] ?? 'Belirtilmemiş') ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres_fe['bina_no'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Bina No</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres_fe['bina_no']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres_fe['daire_no'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Daire No</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres_fe['daire_no']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres['sehir'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Şehir</label>
                                                    <p class="mb-2"><?= htmlspecialchars($adres['sehir']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres['ilce'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">İlçe</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres['ilce']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres['posta_kodu']) || !empty($adres_fe['posta_kodu'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Posta Kodu</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres['posta_kodu'] ?? $adres_fe['posta_kodu'] ?? 'Belirtilmemiş') ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres['ulke'])): ?>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold text-medium-gray">Ülke</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres['ulke']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres['acik_adres']) && empty($adres_fe['cadde_sokak'])): ?>
                                                <div class="col-12">
                                                    <label class="form-label fw-bold text-medium-gray">Adres Detay</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres['acik_adres']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($adres_fe['notlar'])): ?>
                                                <div class="col-12">
                                                    <label class="form-label fw-bold text-medium-gray">Notlar</label>
                                                    <p class="mb-0"><?= htmlspecialchars($adres_fe['notlar']) ?></p>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                   
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-map-marker-alt text-medium-gray fs-1 mb-3"></i>
                            <h3 class="text-medium-gray">Adres Bilgisi Bulunamadı</h3>
                            <p class="text-medium-gray">Bu personelin kayıtlı adres bilgisi bulunmamaktadır.</p>
                        </div>
                    <?php endif; ?>
                </div>
         
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page('Adres Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>

<?php
// Helper functions for address data - optimized and compact
function getAddressPriority($adres_tipi) {
    if (empty($adres_tipi)) return 'low';
    $adres_tipi = strtolower($adres_tipi);
    if (strpos($adres_tipi, 'ikametgah') !== false || strpos($adres_tipi, 'ana') !== false) return 'high';
    elseif (strpos($adres_tipi, 'iş') !== false || strpos($adres_tipi, 'calisma') !== false) return 'medium';
    else return 'low';
}

function getAddressPriorityClass($priority) {
    return match($priority) {
        'high' => 'bg-primary-blue text-pure-white',
        'medium' => 'bg-medium-gray text-pure-white',
        'low' => 'bg-dark-navy text-pure-white',
        default => 'bg-dark-navy text-pure-white'
    };
}

function getAddressPriorityText($priority) {
    return match($priority) {
        'high' => 'Yüksek Öncelik',
        'medium' => 'Orta Öncelik',
        'low' => '', // Removed "Düşük Öncelik" label as requested
        default => ''
    };
}
?>
