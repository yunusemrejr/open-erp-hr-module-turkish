<?php
/**
 * YUNUS ERP HR System - Personnel Passport Detail View
 * Shows personnel passport information in a clean, view-only format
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
$can_view_passport = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Pasaport bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
echo "<!-- DEBUG: Personnel ID: $id -->\n";

if ($id <= 0) {
    echo "<!-- DEBUG: Invalid ID -->\n";
    echo "<div class='alert alert-danger'>Geçersiz personel ID.</div><a href='personnel_list.php' class='btn btn-secondary'>Listeye dön</a>";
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
        log_page_access('personnel_detail_passport', [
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
    
    // Load passports from personel.freeentry JSON field (same as edit page)
    $pasaportlar = [];
    try {
        // Extract passport data from freeentry JSON
        if (!empty($freeentry['pasaport_data']) && is_array($freeentry['pasaport_data'])) {
            $pasaportlar = $freeentry['pasaport_data'];
            error_log("Passport data loaded from freeentry for personnel ID {$id}");
        } else {
            // Fallback to traditional pasaport table if no data in freeentry
            $pasaportlar = $pdo->prepare("SELECT * FROM pasaport WHERE personelid=?");
            $pasaportlar->execute([$id]);
            $pasaportlar = $pasaportlar->fetchAll(PDO::FETCH_ASSOC);
            error_log("Passport data loaded from traditional table for personnel ID {$id}");
        }
        
        echo "<!-- DEBUG: Passport data count: " . count($pasaportlar) . " -->\n";
        
        // Decrypt sensitive passport data for display
        foreach ($pasaportlar as &$pas) {
            // Debug: Log raw passport data before decryption
            if (DEVELOPMENT_MODE) {
                error_log("Processing passport before decryption: " . json_encode($pas));
            }
            
            // Decrypt passport number if it exists and is encrypted
            if (!empty($pas['pasaport_no'])) {
                $original_number = $pas['pasaport_no'];
                $decrypted_number = decrypt_sensitive_string($pas['pasaport_no']);
                // Only update if decryption was successful (not null)
                if ($decrypted_number !== null) {
                    $pas['pasaport_no'] = $decrypted_number;
                } else {
                    error_log("Failed to decrypt passport number for personnel ID {$id}, passport index: " . (array_search($pas, $pasaportlar) ?: 'unknown') . ", encrypted: '{$original_number}'");
                }
            }
            
            // Debug: Log each passport after decryption
            if (DEVELOPMENT_MODE) {
                error_log("Processing passport after decryption: " . json_encode($pas));
            }
        }
        unset($pas); // Break the reference
        
    } catch (Exception $e) {
        error_log("Error loading passport data: " . $e->getMessage());
        if (DEVELOPMENT_MODE) {
            error_log("Passport loading error trace: " . $e->getTraceAsString());
        }
    }
    
    // Log successful load for debugging
    error_log("Successfully loaded passport data for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading passport data for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<div class="container-fluid py-4">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 mb-1 text-dark">Pasaport Bilgileri</h1>
                    <p class="text-muted mb-0">
                        <i class="fas fa-user me-2"></i>
                        Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?>
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>
                        Detay Menüsüne Dön
                    </a>
                    <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                        <i class="fas fa-edit me-2"></i>
                        Düzenle
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Debug Information (Development Mode Only) -->
    <?php if (DEVELOPMENT_MODE): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-dark">
                <div class="card-header bg-dark text-light">
                    <h5 class="mb-0"><i class="fas fa-bug me-2"></i>Debug Bilgileri</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p class="mb-2"><strong>Personel ID:</strong> <span class="badge bg-secondary"><?= $id ?></span></p>
                            <p class="mb-2"><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Personel Soyadı:</strong> <?= htmlspecialchars($personel['soyad'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-2"><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Pasaport Sayısı:</strong> <span class="badge bg-primary"><?= count($pasaportlar) ?></span></p>
                            <p class="mb-2"><strong>Database Connection:</strong> <span class="badge <?= $pdo ? 'bg-success' : 'bg-danger' ?>"><?= $pdo ? 'OK' : 'FAILED' ?></span></p>
                            <p class="mb-2"><strong>Passport Data Source:</strong> <span class="badge bg-info"><?= !empty($freeentry['pasaport_data']) ? 'Freeentry JSON' : 'Traditional Table' ?></span></p>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <p class="mb-2"><strong>Freeentry Anahtarları:</strong> <code><?= implode(', ', array_keys($freeentry)) ?></code></p>
                            <?php if (!empty($pasaportlar)): ?>
                            <p class="mb-2"><strong>İlk Pasaport Anahtarları:</strong> <code><?= implode(', ', array_keys($pasaportlar[0])) ?></code></p>
                            <details class="mt-2">
                                <summary><strong>İlk Pasaport Verisi:</strong></summary>
                                <pre class="mt-2 p-2 bg-light border rounded"><code><?= htmlspecialchars(json_encode($pasaportlar[0], JSON_PRETTY_PRINT)) ?></code></pre>
                            </details>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Passport Information -->
    <div class="row">
        <div class="col-12">
            <?php if (!empty($pasaportlar)): ?>
                <!-- Passport List -->
                <div class="card border-dark mb-4">
                    <div class="card-header bg-dark text-light">
                        <h4 class="mb-0"><i class="fas fa-passport me-2"></i> </h4>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php foreach($pasaportlar as $index => $pas): ?>
                            <div class="col-12 mb-4">
                                <div class="card border-medium h-100">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <span class="badge bg-primary fs-6">#<?= $index + 1 ?></span>
                                        <span class="badge <?= isPassportValid($pas) ? 'bg-success' : 'bg-warning' ?> fs-6">
                                            <?= isPassportValid($pas) ? 'Geçerli' : 'Süresi Dolmuş' ?>
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label fw-bold text-dark">Pasaport No</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <code class="fs-6"><?= htmlspecialchars($pas['pasaport_no'] ?? 'Belirtilmemiş') ?></code>
                                                </div>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label fw-bold text-dark">Düzenleme Tarihi</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <?= htmlspecialchars($pas['duzenleme_tarihi'] ?? 'Belirtilmemiş') ?>
                                                </div>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label fw-bold text-dark">Geçerlilik Tarihi</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <span class="<?= isPassportValid($pas) ? 'text-success' : 'text-warning' ?> fw-bold">
                                                        <?= htmlspecialchars($pas['gecerlilik_tarihi'] ?? 'Belirtilmemiş') ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label fw-bold text-dark">Veren Makam</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <?= htmlspecialchars($pas['veren_makam'] ?? 'Belirtilmemiş') ?>
                                                </div>
                                            </div>
                                            <div class="col-12 mb-3">
                                                <label class="form-label fw-bold text-dark">Seyahat Programı No</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <?= htmlspecialchars($pas['seyahat_programi_no'] ?? 'Belirtilmemiş') ?>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Debug Record (Development Mode Only) -->
                                        <?php if (DEVELOPMENT_MODE): ?>
                                        <div class="mt-3 p-3 bg-light border rounded">
                                            <h6 class="text-dark mb-3">Debug Pasaport #<?= $index + 1 ?></h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <p class="mb-1"><strong>pasaport_no:</strong> <?= htmlspecialchars($pas['pasaport_no'] ?? 'NULL') ?></p>
                                                    <p class="mb-1"><strong>duzenleme_tarihi:</strong> <?= htmlspecialchars($pas['duzenleme_tarihi'] ?? 'NULL') ?></p>
                                                    <p class="mb-1"><strong>gecerlilik_tarihi:</strong> <?= htmlspecialchars($pas['gecerlilik_tarihi'] ?? 'NULL') ?></p>
                                                </div>
                                                <div class="col-md-6">
                                                    <p class="mb-1"><strong>veren_makam:</strong> <?= htmlspecialchars($pas['veren_makam'] ?? 'NULL') ?></p>
                                                    <p class="mb-1"><strong>seyahat_programi_no:</strong> <?= htmlspecialchars($pas['seyahat_programi_no'] ?? 'NULL') ?></p>
                                                </div>
                                            </div>
                                            <details class="mt-2">
                                                <summary><strong>Tam kayıt:</strong></summary>
                                                <pre class="mt-2 p-2 bg-white border rounded"><code><?= htmlspecialchars(json_encode($pas, JSON_PRETTY_PRINT)) ?></code></pre>
                                            </details>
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
                <!-- No Passport Message -->
                <div class="card border-dark">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-passport fa-4x text-muted mb-4"></i>
                        <h3 class="text-dark mb-3">Pasaport Bilgisi Bulunamadı</h3>
                        <p class="text-muted mb-4">Bu personelin henüz pasaport bilgisi kaydı bulunmamaktadır.</p>
                        <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>
                            Pasaport Ekle
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page('Pasaport Bilgileri - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>

<?php
// Helper function to check if passport is valid
function isPassportValid($passport) {
    if (empty($passport['gecerlilik_tarihi'])) {
        return false;
    }
    
    $expiryDate = strtotime($passport['gecerlilik_tarihi']);
    if ($expiryDate === false) {
        return false;
    }
    
    $currentDate = time();
    return $expiryDate > $currentDate;
}
?>
