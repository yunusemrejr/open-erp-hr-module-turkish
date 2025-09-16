<?php
/**
 * Kullanıcı İzin Geçmişi (User Leave History)
 * Displays leave history for a specific personnel
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

session_start();

// Authentication check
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

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>İzin geçmişini görüntüleme izniniz yok.</p>";
    exit;
}

// Get personnel ID from URL
$personnel_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$personnel_id) {
    header('Location: personnel_list.php');
    exit;
}

// Check if user can view this specific personnel record
$isSelf = false;
try {
    $user = $_SESSION['user'] ?? [];
    $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
    $current_personel_id = null;
    
    if ($session_user_id) {
        // Try to find the current user's personnel record using multiple methods
        try {
            $pdo = DatabaseManager::getInstance()->getConnection();
            
            // Method 1: Check if associated_user_id column exists
            $col = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
            if ($col && $col->rowCount() > 0) {
                $st = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                $st->execute([$session_user_id]);
                $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
            }
        } catch (Exception $e) {}
        
        if (!$current_personel_id) {
            try {
                // Method 2: Check user_personnel_mapping table
                $tbl = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'");
                if ($tbl && $tbl->rowCount() > 0) {
                    $st = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                }
            } catch (Exception $e) {}
        }
        
        if (!$current_personel_id) {
            try {
                // Method 3: Check freeentry JSON for kullanici_id
                $st = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
                $st->execute([$session_user_id]);
                $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
            } catch (Exception $e) {}
        }
        
        $isSelf = ($current_personel_id && (int)$current_personel_id === (int)$personnel_id);
    }
} catch (Exception $e) { 
    $isSelf = false; 
}

// Check if user has permission to view this specific personnel record
if (!($can_read_any || ($can_read_self && $isSelf))) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Bu personel kaydının izin geçmişini görüntüleme izniniz yok.</p>";
    exit;
}

// Load personnel info for display
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    if (!$pdo) {
        throw new Exception("Database connection failed");
    }
    
    // Check if the personnel record exists
    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM personel WHERE personelid = ?");
    if (!$check_stmt) {
        throw new Exception("Failed to prepare personnel existence check statement");
    }
    
    $check_stmt->execute([$personnel_id]);
    $exists = $check_stmt->fetchColumn();
    
    if (!$exists) {
        error_log("Personnel ID {$personnel_id} not found in database");
        header('Location: personnel_list.php?error=personnel_not_found');
        exit;
    }
    
    // Get personnel basic info
    $stmt = $pdo->prepare("
        SELECT p.*, d.ad AS departman_adi
        FROM personel p
        LEFT JOIN departman d 
          ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE p.personelid = ?
    ");
    
    if (!$stmt) {
        throw new Exception("Failed to prepare personnel data statement");
    }
    
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        error_log("Failed to fetch personnel data for ID {$personnel_id}");
        header('Location: personnel_list.php?error=fetch_failed');
        exit;
    }
    
    $departman_adi = $personnel['departman_adi'] ?? 'Belirtilmemiş';
    
} catch (Exception $e) {
    error_log("Error loading personnel ID {$personnel_id}: " . $e->getMessage());
    
    if (DEVELOPMENT_MODE) {
        echo "<div class='alert alert-danger'>";
        echo "<h3>Database Error</h3>";
        echo "<p><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "</div>";
        exit;
    } else {
        header('Location: personnel_list.php?error=load_error');
        exit;
    }
}

// Fetch leave history for the personnel
$leave_requests = [];
try {
    $stmt = $pdo->prepare("
        SELECT i.izinhareketid, i.izin_tipi, i.baslangic, i.bitis, i.toplam_gun, i.aciklama,
               d.ad AS departman_adi,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')), ''), 'Beklemede') AS durum,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.yanit_notu')), ''), JSON_EXTRACT(i.freeentry, '$.yanit_notu')) AS yanit_notu,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onaylayan')), ''), JSON_EXTRACT(i.freeentry, '$.onaylayan')) AS onaylayan,
               COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.onay_tarihi')), ''), JSON_EXTRACT(i.freeentry, '$.onay_tarihi')) AS onay_tarihi,
               i.freeentry
        FROM izin i
        JOIN personel p ON p.personelid = i.personelid
        LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        WHERE i.personelid = ? 
        ORDER BY i.baslangic DESC
    ");
    $stmt->execute([$personnel_id]);
    $leave_requests = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    
} catch (Exception $e) {
    error_log("Error fetching leave requests for personnel ID {$personnel_id}: " . $e->getMessage());
    $leave_requests = [];
}

// Parse freeentry for additional info
$freeentry = [];
if (!empty($personnel['freeentry'])) {
    $decoded = json_decode($personnel['freeentry'], true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $freeentry = $decoded ?: [];
    }
}

$position = $freeentry['position'] ?? 'Belirtilmemiş';
$department_name = $departman_adi;

// Build navbar action buttons
$headerButtons = [
    [
        'href' => "personnel_detail_sections.php?id={$personnel_id}",
        'icon' => 'fa-arrow-left',
        'class' => 'nav-link text-light px-3',
        'title' => 'Geri Dön'
    ],
    [
        'href' => "izin_talep.php",
        'icon' => 'fa-plus',
        'class' => 'nav-link text-light px-3',
        'title' => 'Yeni İzin Talebi'
    ],
];
$rightContent = build_header_content($headerButtons);

ob_start();
?>

<div class="mb-4">
    <div class="card border-0 shadow-sm bg-white">
        <div class="card-body">
            <h1 class="h3 mb-3 text-dark"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?> - İzin Geçmişi</h1>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">Pozisyon</div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($position) ?></div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">Departman</div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($department_name) ?></div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="small text-secondary">Toplam İzin Kaydı</div>
                    <div class="fw-semibold text-dark"><?= count($leave_requests) ?> kayıt</div>
                </div>
            </div>
        </div>
    </div>
    
    <section class="card shadow-sm mt-4" aria-label="İzin Geçmişi">
        <div class="card-header bg-medium text-light">
            <h4 class="card-title mb-0"><i class="fa-solid fa-list-check me-2"></i>İzin Geçmişi</h4>
        </div>
        <div class="card-body">
            <?php if (!empty($leave_requests)): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="bg-medium text-light">
                            <tr>
                                <th>İzin Tipi</th>
                                <th>Başlangıç</th>
                                <th>Bitiş</th>
                                <th>Toplam Gün</th>
                                <th>Durum</th>
                                <th>Onaylayan/Reddeden</th>
                                <th>Yanıt Notu</th>
                                <th>Departman</th>
                                <?php if (in_array('Administrator', $permissions) || in_array('edit_izin_days_for_anyone_hr', $permissions)): ?>
                                <th>İşlemler</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leave_requests as $request): ?>
                                <tr>
                                    <td>
                                        <span class="fw-bold text-dark"><?= htmlspecialchars($request['izin_tipi']) ?></span>
                                    </td>
                                    <td>
                                        <span class="text-dark"><?= date('d.m.Y', strtotime($request['baslangic'])) ?></span>
                                    </td>
                                    <td>
                                        <span class="text-dark"><?= date('d.m.Y', strtotime($request['bitis'])) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary"><?= $request['toplam_gun'] ?> gün</span>
                                    </td>
                                    <td>
                                        <?php
                                        $status_class = '';
                                        $status_icon = '';
                                        switch ($request['durum']) {
                                            case 'Onaylandı':
                                                $status_class = 'bg-success';
                                                $status_icon = 'fa-check-circle';
                                                break;
                                            case 'Reddedildi':
                                                $status_class = 'bg-danger';
                                                $status_icon = 'fa-times-circle';
                                                break;
                                            case 'Beklemede':
                                                $status_class = 'bg-warning';
                                                $status_icon = 'fa-clock';
                                                break;
                                            default:
                                                $status_class = 'bg-secondary';
                                                $status_icon = 'fa-question-circle';
                                        }
                                        ?>
                                        <span class="badge <?= $status_class ?> text-light">
                                            <i class="fa-solid <?= $status_icon ?> me-1"></i>
                                            <?= htmlspecialchars($request['durum']) ?>
                                        </span>
                                        <?php 
                                        // Check if this request was submitted with insufficient days
                                        $freeentry = json_decode($request['freeentry'] ?? '{}', true);
                                        if (isset($freeentry['insufficient_days_warning']) && $freeentry['insufficient_days_warning']): 
                                        ?>
                                        <div class="mt-1">
                                            <small class="text-warning">
                                                <i class="fa-solid fa-exclamation-triangle me-1"></i>
                                                Yetersiz günle talep edildi
                                            </small>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= htmlspecialchars($request['onaylayan'] ?? '-') ?></span>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= htmlspecialchars($request['yanit_notu'] ?? '-') ?></span>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?= htmlspecialchars($request['departman_adi'] ?? 'Belirtilmemiş') ?></span>
                                    </td>
                                    <?php if (in_array('Administrator', $permissions) || in_array('edit_izin_days_for_anyone_hr', $permissions)): ?>
                                    <td>
                                        <div class="d-flex gap-2">
                                            <a href="izin_detail.php?action=edit_leave&id=<?= $request['izinhareketid'] ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="İzin tarihlerini düzenle">
                                                <i class="fa-solid fa-edit"></i>
                                            </a>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <div class="text-muted">
                        <i class="fa-solid fa-calendar-check fa-3x mb-3 text-medium"></i>
                        <h4 class="text-dark">İzin kaydı bulunamadı</h4>
                        <p class="text-medium">Bu personel için henüz izin kaydı bulunmuyor.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php
$content = ob_get_clean();
render_full_page('İzin Geçmişi - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $personnel_id, true, $rightContent, 'container');
?>
