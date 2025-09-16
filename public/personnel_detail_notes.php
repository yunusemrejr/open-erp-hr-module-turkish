<?php
/**
 * YUNUS ERP HR System - Personnel Notes Detail View
 * Shows personnel notes and special information in a clean, view-only format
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
$can_view_notes = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Not bilgilerini görüntüleme izniniz yok.</p>";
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
        log_page_access('personnel_detail_notes', [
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

    // Extract position and notes from freeentry
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
    
    // Handle both new structured notes array and legacy text notes
    $notlar = $freeentry['notlar'] ?? [];
    if (is_string($notlar)) {
        $notlar = []; // Convert legacy string to empty array for new format
    }
    
    $ek_bilgiler = $freeentry['ek_bilgiler'] ?? '';
    $ozel_durumlar = $freeentry['ozel_durumlar'] ?? '';
    
    echo "<!-- DEBUG: Freeentry parsed, keys: " . implode(', ', array_keys($freeentry)) . " -->\n";
    echo "<!-- DEBUG: Notes count: " . (is_array($notlar) ? count($notlar) : 'not array') . " -->\n";
    echo "<!-- DEBUG: Additional info length: " . strlen($ek_bilgiler) . " -->\n";
    echo "<!-- DEBUG: Special situations length: " . strlen($ozel_durumlar) . " -->\n";
    
    // Log successful load for debugging
    error_log("Successfully loaded notes for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading notes for personnel ID {$id}: " . $e->getMessage());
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
                    <h1 class="h2 text-dark mb-1">Notlar ve Özel Bilgiler</h1>
                    <p class="text-muted mb-0">
                        <i class="fas fa-user me-2"></i>
                        Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?>
                    </p>
                </div>
                <div>
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>
                        Detay Menüsüne Dön
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Debug Information (Development Mode Only) -->
    <?php if (DEVELOPMENT_MODE): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-medium">
                <div class="card-header bg-medium text-light">
                    <h4 class="mb-0"><i class="fas fa-bug me-2"></i>Debug Bilgileri</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p class="mb-2"><strong>Personel ID:</strong> <?= $id ?></p>
                            <p class="mb-2"><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Personel Soyadı:</strong> <?= htmlspecialchars($personel['soyad'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-2"><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                            <p class="mb-2"><strong>Notlar:</strong> 
                                <?php if (is_array($notlar)): ?>
                                    <?= count($notlar) ?> adet yapılandırılmış not
                                <?php elseif (is_string($notlar) && !empty($notlar)): ?>
                                    <?= strlen($notlar) ?> karakter (eski format)
                                <?php else: ?>
                                    Yok
                                <?php endif; ?>
                            </p>
                            <p class="mb-2"><strong>Ek Bilgiler Uzunluğu:</strong> <?= strlen($ek_bilgiler) ?> karakter</p>
                            <p class="mb-2"><strong>Özel Durumlar Uzunluğu:</strong> <?= strlen($ozel_durumlar) ?> karakter</p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-12">
                            <p class="mb-2"><strong>Freeentry Anahtarları:</strong> <?= implode(', ', array_keys($freeentry)) ?></p>
                            <p class="mb-0"><strong>Database Connection:</strong> <?= $pdo ? 'OK' : 'FAILED' ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Notes Content -->
    <div class="row">
        <div class="col-12">
            <!-- Structured Notes -->
            <?php if (!empty($notlar) && is_array($notlar)): ?>
            <div class="card mb-4 border-primary shadow-sm">
                <div class="card-header bg-primary text-light">
                    <h3 class="h5 mb-0">
                        <i class="fas fa-sticky-note me-2"></i>
                        Personel Notları (<?= count($notlar) ?> adet)
                    </h3>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php foreach ($notlar as $index => $not): ?>
                        <div class="col-12 mb-3">
                            <div class="card border-light-subtle">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <h6 class="card-title text-dark mb-2">
                                                <i class="fas fa-comment me-2 text-primary"></i>
                                                Not #<?= $index + 1 ?>
                                            </h6>
                                            <p class="card-text mb-3"><?= nl2br(htmlspecialchars($not['not_metni'] ?? '')) ?></p>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="d-flex flex-column gap-2">
                                                <?php if (!empty($not['not_tipi'])): ?>
                                                <div class="d-flex align-items-center">
                                                    <span class="badge bg-info me-2">
                                                        <i class="fas fa-tag me-1"></i>Tip
                                                    </span>
                                                    <span class="text-dark"><?= htmlspecialchars($not['not_tipi']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($not['onem_derecesi'])): ?>
                                                <div class="d-flex align-items-center">
                                                    <?php
                                                    $importanceColor = 'bg-secondary';
                                                    switch($not['onem_derecesi']) {
                                                        case 'Kritik': $importanceColor = 'bg-danger'; break;
                                                        case 'Yüksek': $importanceColor = 'bg-warning'; break;
                                                        case 'Normal': $importanceColor = 'bg-info'; break;
                                                        case 'Düşük': $importanceColor = 'bg-success'; break;
                                                    }
                                                    ?>
                                                    <span class="badge <?= $importanceColor ?> me-2">
                                                        <i class="fas fa-exclamation-triangle me-1"></i>Önem
                                                    </span>
                                                    <span class="text-dark"><?= htmlspecialchars($not['onem_derecesi']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($not['tarih'])): ?>
                                                <div class="d-flex align-items-center">
                                                    <span class="badge bg-secondary me-2">
                                                        <i class="fas fa-calendar me-1"></i>Tarih
                                                    </span>
                                                    <span class="text-dark"><?= htmlspecialchars($not['tarih']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($not['kategori'])): ?>
                                                <div class="d-flex align-items-center">
                                                    <span class="badge bg-dark me-2">
                                                        <i class="fas fa-folder me-1"></i>Kategori
                                                    </span>
                                                    <span class="text-dark"><?= htmlspecialchars($not['kategori']) ?></span>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Legacy Notes (for backward compatibility) -->
            <?php if (empty($notlar) && !empty($freeentry['notlar']) && is_string($freeentry['notlar'])): ?>
            <div class="card mb-4 border-primary shadow-sm">
                <div class="card-header bg-primary text-light">
                    <h3 class="h5 mb-0">
                        <i class="fas fa-sticky-note me-2"></i>
                        Genel Notlar (Eski Format)
                    </h3>
                </div>
                <div class="card-body">
                    <div class="note-content">
                        <p class="mb-3"><?= nl2br(htmlspecialchars($freeentry['notlar'])) ?></p>
                        <div class="d-flex flex-wrap gap-3 text-muted small">
                            <span><i class="fas fa-text-width me-1"></i><?= strlen($freeentry['notlar']) ?> karakter</span>
                            <span><i class="fas fa-font me-1"></i><?= str_word_count($freeentry['notlar']) ?> kelime</span>
                            <span><i class="fas fa-list me-1"></i><?= substr_count($freeentry['notlar'], "\n") + 1 ?> satır</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Additional Information -->
            <?php if (!empty($ek_bilgiler)): ?>
            <div class="card mb-4 border-medium shadow-sm">
                <div class="card-header bg-medium text-light">
                    <h3 class="h5 mb-0">
                        <i class="fas fa-info-circle me-2"></i>
                        Ek Bilgiler
                    </h3>
                </div>
                <div class="card-body">
                    <div class="note-content">
                        <p class="mb-3"><?= nl2br(htmlspecialchars($ek_bilgiler)) ?></p>
                        <div class="d-flex flex-wrap gap-3 text-muted small">
                            <span><i class="fas fa-text-width me-1"></i><?= strlen($ek_bilgiler) ?> karakter</span>
                            <span><i class="fas fa-font me-1"></i><?= str_word_count($ek_bilgiler) ?> kelime</span>
                            <span><i class="fas fa-list me-1"></i><?= substr_count($ek_bilgiler, "\n") + 1 ?> satır</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Special Situations -->
            <?php if (!empty($ozel_durumlar)): ?>
            <div class="card mb-4 border-dark shadow-sm">
                <div class="card-header bg-dark text-light">
                    <h3 class="h5 mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Özel Durumlar
                    </h3>
                </div>
                <div class="card-body">
                    <div class="note-content">
                        <p class="mb-3"><?= nl2br(htmlspecialchars($ozel_durumlar)) ?></p>
                        <div class="d-flex flex-wrap gap-3 text-muted small">
                            <span><i class="fas fa-text-width me-1"></i><?= strlen($ozel_durumlar) ?> karakter</span>
                            <span><i class="fas fa-font me-1"></i><?= str_word_count($ozel_durumlar) ?> kelime</span>
                            <span><i class="fas fa-list me-1"></i><?= substr_count($ozel_durumlar, "\n") + 1 ?> satır</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- No Notes Message -->
            <?php if (empty($notlar) && empty($ek_bilgiler) && empty($ozel_durumlar)): ?>
            <div class="card mb-4 border-medium">
                <div class="card-body text-center py-5">
                    <i class="fas fa-sticky-note fa-3x text-muted mb-3"></i>
                    <h3 class="h4 text-dark mb-3">Not Bilgisi Bulunamadı</h3>
                    <p class="text-muted mb-2">Bu personelin henüz not bilgisi bulunmamaktadır.</p>
                    <p class="text-muted small">💡 Notlar, personel hakkında önemli bilgileri kaydetmek için kullanılır.</p>
                </div>
            </div>
            <?php endif; ?>




        </div>
    </div>

    <!-- Action Buttons -->
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between">
                <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary">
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

<?php
$content = ob_get_clean();
render_full_page('Notlar - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container');
?>
