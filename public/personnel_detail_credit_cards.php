<?php
/**
 * YUNUS ERP HR System - Personnel Credit Cards Detail View
 * Shows personnel credit card information in a clean, view-only format
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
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
$can_view_credit_cards = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

echo "<!-- DEBUG: Permissions: hasAdmin=" . ($hasAdmin ? 'true' : 'false') . ", can_read_any=" . ($can_read_any ? 'true' : 'false') . ", can_read_self=" . ($can_read_self ? 'true' : 'false') . " -->\n";

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    echo "<!-- DEBUG: Permission denied -->\n";
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Kredi kartı bilgilerini görüntüleme izniniz yok.</p>";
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

    // Check if user can view this specific personnel
    $isSelf = resolveIsSelf($pdo, $id);

    // Enforce access rules: if user only has self-view, restrict to their mapped personnel
    if (!$can_read_any && $can_read_self && !$isSelf) {
        echo "<!-- DEBUG: Access denied for this specific personnel -->\n";
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    // Log page access
    try {
        log_page_access('personnel_detail_credit_cards', [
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
    
    // Load credit cards from traditional kredi_karti table
    $kredi_kartlari = $pdo->prepare("SELECT * FROM kredi_karti WHERE personelid=?");
    $kredi_kartlari->execute([$id]);
    $kredi_kartlari = $kredi_kartlari->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<!-- DEBUG: Credit cards data count: " . count($kredi_kartlari) . " -->\n";
    
    // Decrypt sensitive credit card data
    foreach ($kredi_kartlari as &$card) {
        // Decrypt card number if it exists and is encrypted
        if (!empty($card['kart_numarasi'])) {
            $card['kart_numarasi'] = decrypt_credit_card($card['kart_numarasi']);
        }
        
        // Decrypt card holder name if it exists and is encrypted
        if (!empty($card['kart_sahibi'])) {
            $card['kart_sahibi'] = decrypt_sensitive_string($card['kart_sahibi']);
        }
        
        // Decrypt description if it exists and is encrypted
        if (!empty($card['aciklama'])) {
            $card['aciklama'] = decrypt_sensitive_string($card['aciklama']);
        }
    }
    unset($card); // Break the reference
    
    echo "<!-- DEBUG: Credit card data decrypted -->\n";
    
    // Log credit card data access
    if (!empty($kredi_kartlari)) {
        try {
            log_user_action('CREDIT_CARDS_VIEWED', [
                'personnel_id' => $id,
                'user_id' => $_SESSION['employee_id'],
                'cards_count' => count($kredi_kartlari),
                'action' => 'view'
            ], 'kredi_karti', $id);
            echo "<!-- DEBUG: Credit card access logged -->\n";
        } catch (Exception $e) {
            echo "<!-- DEBUG: Credit card access logging failed: " . $e->getMessage() . " -->\n";
        }
    }
    
    // Log successful load for debugging
    error_log("Successfully loaded credit cards for personnel ID {$id}: {$personel['ad']} {$personel['soyad']}");
    
    echo "<!-- DEBUG: Data load completed successfully -->\n";
    
} catch (Exception $e) {
    echo "<!-- DEBUG: Data load failed: " . $e->getMessage() . " -->\n";
    error_log("Error loading credit cards for personnel ID {$id}: " . $e->getMessage());
    header('Location: personnel_list.php?error=load_error');
    exit;
}

ob_start();
?>

<div class="container-fluid py-4">
    <!-- Header Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-1 text-primary">
                        <i class="fas fa-credit-card me-2"></i>Kredi Kartları
                    </h1>
                    <p class="text-muted mb-0">
                        Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?>
                    </p>
                </div>
                <div>
                    <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Detay Menüsüne Dön
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (DEVELOPMENT_MODE): ?>
    <!-- Debug Information -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-warning">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0"><i class="fas fa-bug me-2"></i>Debug Bilgileri</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Personel ID:</strong> <?= $id ?></p>
                            <p><strong>Personel Adı:</strong> <?= htmlspecialchars($personel['ad'] ?? 'NULL') ?></p>
                            <p><strong>Personel Soyadı:</strong> <?= htmlspecialchars($personel['soyad'] ?? 'NULL') ?></p>
                            <p><strong>Departman:</strong> <?= htmlspecialchars($personel['departman_adi'] ?? 'NULL') ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Pozisyon:</strong> <?= htmlspecialchars($personel['position'] ?? 'NULL') ?></p>
                            <p><strong>Kredi Kartı Sayısı:</strong> <?= count($kredi_kartlari) ?></p>
                            <p><strong>Freeentry Anahtarları:</strong> <?= implode(', ', array_keys($freeentry)) ?></p>
                            <p><strong>Database Connection:</strong> <?= $pdo ? 'OK' : 'FAILED' ?></p>
                        </div>
                    </div>
                    <?php if (!empty($kredi_kartlari)): ?>
                    <div class="mt-3">
                        <p><strong>İlk Kart Anahtarları:</strong> <?= implode(', ', array_keys($kredi_kartlari[0])) ?></p>
                        <p><strong>İlk Kart Verisi:</strong> <code><?= htmlspecialchars(json_encode($kredi_kartlari[0])) ?></code></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Credit Cards Section -->
    <?php if (!empty($kredi_kartlari)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
              
                <div class="card-body">
                    <div class="row g-4">
                        <?php foreach($kredi_kartlari as $index => $card): ?>
                        <div class="col-lg-6 col-xl-4">
                            <div class="card h-100 border-primary">
                                <div class="card-header d-flex justify-content-between align-items-center bg-light">
                                    <span class="badge bg-primary fs-6">#<?= $index + 1 ?></span>
                                    <span class="badge <?= (isset($card['aktif']) && $card['aktif'] == 0) ? 'bg-danger' : 'bg-success' ?>">
                                        <?php
                                        // Handle 'aktif' field from traditional table
                                        $durum = 'Aktif'; // Default to active
                                        if (isset($card['aktif'])) {
                                            $val = $card['aktif'];
                                            if (is_bool($val)) {
                                                $durum = $val ? 'Aktif' : 'Pasif';
                                            } elseif (is_string($val) && trim($val) !== '') {
                                                $durum = $val;
                                            } elseif (is_numeric($val)) {
                                                $durum = ((int)$val) ? 'Aktif' : 'Pasif';
                                            }
                                        }
                                        echo htmlspecialchars($durum);
                                        ?>
                                    </span>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <small class="text-muted">Kart Adı</small>
                                            <p class="mb-2 fw-bold"><?= htmlspecialchars($card['kart_adi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Kart Numarası</small>
                                            <p class="mb-2 fw-bold text-primary"><?= htmlspecialchars($card['kart_numarasi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Son Kullanma</small>
                                            <p class="mb-2 fw-bold"><?= htmlspecialchars($card['son_kullanma_ay'] ?? '') ?>/<?= htmlspecialchars($card['son_kullanma_yil'] ?? '') ?></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Kart Tipi</small>
                                            <p class="mb-2 fw-bold"><?= htmlspecialchars($card['kart_tipi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Banka Adı</small>
                                            <p class="mb-2 fw-bold"><?= htmlspecialchars($card['banka_adi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-12">
                                            <small class="text-muted">Kart Sahibi</small>
                                            <p class="mb-2 fw-bold"><?= htmlspecialchars($card['kart_sahibi'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <?php if (!empty($card['aciklama'])): ?>
                                        <div class="col-12">
                                            <small class="text-muted">Açıklama</small>
                                            <p class="mb-0"><?= htmlspecialchars($card['aciklama']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (DEVELOPMENT_MODE): ?>
                                    <div class="mt-3 p-2 bg-light rounded">
                                        <small class="text-muted d-block mb-2">Debug Kart #<?= $index + 1 ?></small>
                                        <div class="row g-1">
                                            <div class="col-6">
                                                <small><strong>kart_adi:</strong> <?= htmlspecialchars($card['kart_adi'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>kart_numarasi:</strong> <?= htmlspecialchars($card['kart_numarasi'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>son_kullanma_ay:</strong> <?= htmlspecialchars($card['son_kullanma_ay'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>son_kullanma_yil:</strong> <?= htmlspecialchars($card['son_kullanma_yil'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>kart_tipi:</strong> <?= htmlspecialchars($card['kart_tipi'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>banka_adi:</strong> <?= htmlspecialchars($card['banka_adi'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>kart_sahibi:</strong> <?= htmlspecialchars($card['kart_sahibi'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-6">
                                                <small><strong>aktif:</strong> <?= htmlspecialchars($card['aktif'] ?? 'NULL') ?></small>
                                            </div>
                                            <div class="col-12">
                                                <small><strong>aciklama:</strong> <?= htmlspecialchars($card['aciklama'] ?? 'NULL') ?></small>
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
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- No Credit Cards Message -->
    <?php if (empty($kredi_kartlari)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-info">
                <div class="card-body text-center py-5">
                    <i class="fas fa-credit-card fa-3x text-info mb-3"></i>
                    <h3 class="text-info">Kredi Kartı Bilgisi Bulunamadı</h3>
                    <p class="text-muted">Bu personelin henüz kredi kartı bilgisi kaydı bulunmamaktadır.</p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Credit Cards Summary -->
    <?php if (!empty($kredi_kartlari)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-success">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie me-2"></i>Kredi Kartları Özeti
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h2 text-primary mb-1"><?= count($kredi_kartlari) ?></div>
                                <div class="text-muted">Toplam Kart</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h2 text-success mb-1"><?= count(array_filter($kredi_kartlari, function($card) { 
                                    return !isset($card['aktif']) || $card['aktif'] != 0; 
                                })) ?></div>
                                <div class="text-muted">Aktif Kartlar</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center p-3 bg-light rounded">
                                <div class="h2 text-danger mb-1"><?= count(array_filter($kredi_kartlari, function($card) { 
                                    return isset($card['aktif']) && $card['aktif'] == 0; 
                                })) ?></div>
                                <div class="text-muted">Pasif Kartlar</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Action Buttons -->
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between">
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

<?php
$content = ob_get_clean();
render_full_page('Kredi Kartları - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container-fluid');
?>
