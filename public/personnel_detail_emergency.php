<?php
/**
 * YUNUS ERP HR System - Personnel Emergency Detail View
 * Shows personnel emergency contact information in a clean, view-only format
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
$can_view_emergency = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Acil durum bilgilerini görüntüleme izniniz yok.</p>";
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
        log_page_access('personnel_detail_emergency', [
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
    
    // Load emergency data from both sources: main personel.freeentry AND acil_durum table (matching original pattern)
    $acil_durum_data = [];
    
    // First try to load from main personel.freeentry
    if (!empty($freeentry['acil_durum_data'])) {
        $acil_durum_data = $freeentry['acil_durum_data'];
        error_log("Emergency data loaded from freeentry. Count: " . count($acil_durum_data) . " for personel ID: " . $id);
        echo "<!-- DEBUG: Emergency data loaded from freeentry, count: " . count($acil_durum_data) . " -->\n";
    }
    
    // If no data in freeentry, try to load from acil_durum table (fallback)
    if (empty($acil_durum_data)) {
        try {
            $acil_durum_stmt = $pdo->prepare("SELECT * FROM acil_durum WHERE personelid = ?");
            $acil_durum_stmt->execute([$id]);
            $acil_durum_data = $acil_durum_stmt->fetchAll(PDO::FETCH_ASSOC);
            error_log("Emergency data loaded from acil_durum table. Count: " . count($acil_durum_data) . " for personel ID: " . $id);
            echo "<!-- DEBUG: Emergency data loaded from acil_durum table, count: " . count($acil_durum_data) . " -->\n";
        } catch (Exception $e) {
            error_log('Error loading acil_durum from table: '. $e->getMessage());
            echo "<!-- DEBUG: Emergency table loading error: " . $e->getMessage() . " -->\n";
        }
    }
    
    error_log("Final emergency data count: " . count($acil_durum_data) . " for personel ID: " . $id);
    error_log("Freeentry keys available: " . implode(', ', array_keys($freeentry)));
    error_log("Emergency data structure: " . json_encode($acil_durum_data));
    
    echo "<!-- DEBUG: Final emergency count: " . count($acil_durum_data) . " -->\n";
    
    // Log successful load for debugging
    error_log("Successfully loaded emergency data for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading emergency data for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<section class="container-fluid py-4">
    <!-- Header Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 mb-1">Acil Durum Bilgileri</h1>
                    <p class="text-muted mb-0">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                </div>
                <div class="d-flex gap-2">
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Detay Menüsüne Dön
                    </a>
                    <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                        <i class="fas fa-edit me-2"></i>Düzenle
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (DEVELOPMENT_MODE): ?>
    <!-- Debug Information -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-medium">
                <div class="card-header">
                    <h4 class="mb-0">Debug Bilgileri</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Personel ID:</strong> <?= $id ?></p>
                            <p class="mb-1"><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                            <p class="mb-1"><strong>Personel Soyadı:</strong> <?= htmlspecialchars($personel['soyad'] ?? 'NULL') ?></p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                            <p class="mb-1"><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                            <p class="mb-1"><strong>Acil Durum Kişi Sayısı:</strong> <?= count($acil_durum_data) ?></p>
                        </div>
                    </div>
                    <p class="mb-1"><strong>Freeentry Anahtarları:</strong> <?= implode(', ', array_keys($freeentry)) ?></p>
                    <p class="mb-1"><strong>Database Connection:</strong> <?= $pdo ? 'OK' : 'FAILED' ?></p>
                    <?php if (!empty($acil_durum_data)): ?>
                    <p class="mb-1"><strong>İlk Acil Durum Anahtarları:</strong> <?= implode(', ', array_keys($acil_durum_data[0])) ?></p>
                    <p class="mb-1"><strong>İlk Acil Durum Verisi:</strong> <?= htmlspecialchars(json_encode($acil_durum_data[0])) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Emergency Information Sections -->
    <div class="row">
        <div class="col-12">
            <?php if (!empty($acil_durum_data)): ?>
            <!-- Emergency Contacts List -->
            <div class="card border-medium mb-4">
                <div class="card-header">
                    <h3 class="h4 mb-0">Acil Durum İletişim Bilgileri</h3>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <?php foreach($acil_durum_data as $index => $acil): ?>
                        <div class="col-12 col-lg-6">
                            <div class="card border-light h-100">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <span class="badge bg-primary fs-6">#<?= $index + 1 ?></span>
                                    <span class="badge <?= getEmergencyPriorityClass($acil) ?>">
                                        <?= getEmergencyPriorityText($acil) ?>
                                    </span>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-6">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">Ad Soyad</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['ad_soyad'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">Yakınlık</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['yakinlik'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">Telefon</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['telefon'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <?php if (!empty($acil['email'])): ?>
                                        <div class="col-12 col-sm-6">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">E-posta</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['email']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <div class="col-12">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">Adres</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['adres'] ?? 'Adres belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <?php if (!empty($acil['aciklama'])): ?>
                                        <div class="col-12">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted fw-bold">Açıklama</small>
                                                <span class="fw-semibold"><?= htmlspecialchars($acil['aciklama']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (DEVELOPMENT_MODE): ?>
                                    <div class="mt-3 p-3 bg-light rounded">
                                        <h6 class="fw-bold">Debug Acil Durum #<?= $index + 1 ?></h6>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <small><strong>ad_soyad:</strong> <?= htmlspecialchars($acil['ad_soyad'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>yakinlik:</strong> <?= htmlspecialchars($acil['yakinlik'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>telefon:</strong> <?= htmlspecialchars($acil['telefon'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>adres:</strong> <?= htmlspecialchars($acil['adres'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>email:</strong> <?= htmlspecialchars($acil['email'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>aciklama:</strong> <?= htmlspecialchars($acil['aciklama'] ?? 'NULL') ?></small>
                                            </div>
                                        </div>
                                        <small class="d-block mt-2"><strong>Full record:</strong> <?= htmlspecialchars(json_encode($acil)) ?></small>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            

            <?php else: ?>
            <!-- No Emergency Contacts Message -->
            <div class="card border-medium mb-4">
                <div class="card-body text-center py-5">
                    <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                    <h3 class="h4 mb-3">Acil Durum Bilgisi Bulunamadı</h3>
                    <p class="text-muted mb-2">Bu personelin henüz acil durum iletişim bilgisi bulunmamaktadır.</p>
                    <p class="text-warning fw-bold">⚠️ Acil durum bilgilerinin eklenmesi önerilir!</p>
                </div>
            </div>
            <?php endif; ?>
            

        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
render_full_page('Acil Durum Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>

<?php
// Helper functions for emergency data
function getEmergencyPriority($emergency) {
    $yakinlik = strtolower($emergency['yakinlik'] ?? '');
    
    if (isFamilyMember($yakinlik)) {
        return 'high';
    } elseif (strpos($yakinlik, 'arkadaş') !== false || strpos($yakinlik, 'dost') !== false) {
        return 'medium';
    } else {
        return 'medium';
    }
}

function getEmergencyPriorityClass($emergency) {
    $priority = getEmergencyPriority($emergency);
    
    switch ($priority) {
        case 'high':
            return 'bg-danger';
        case 'medium':
            return 'bg-warning';
        default:
            return 'bg-secondary';
    }
}

function getEmergencyPriorityText($emergency) {
    $priority = getEmergencyPriority($emergency);
    
   
            return ' ';
    
}

function isFamilyMember($yakinlik) {
    if (empty($yakinlik)) return false;
    
    $familyKeywords = [
        'anne', 'baba', 'kardeş', 'eş', 'karı', 'koca', 'çocuk', 'oğul', 'kız',
        'dede', 'nine', 'amca', 'dayı', 'hala', 'teyze', 'yeğen', 'kuzen',
        'kayın', 'gelin', 'damat', 'enişte', 'yenge', 'baldız', 'elti'
    ];
    
    $yakinlik = strtolower($yakinlik);
    foreach ($familyKeywords as $keyword) {
        if (strpos($yakinlik, $keyword) !== false) {
            return true;
        }
    }
    
    return false;
}
?>
