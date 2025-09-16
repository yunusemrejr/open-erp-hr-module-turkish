<?php
/**
 * YUNUS ERP HR System - Leave Management
 * Uses global authentication system with reliable session checking
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Define development mode constant
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Start session
session_start();

// Reliable session authentication check
if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    // User is properly authenticated
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];
    
    // Ensure user data is properly structured
    if (!isset($user['kullaniciadi'])) {
        $user['kullaniciadi'] = 'Kullanıcı';
    }
    
    // Log successful authentication check
    error_log("Leave management access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to test auth simulator in development mode
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    // Use configuration-based authentication URL
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if user has leave permissions
if (!in_array('view_personnel_izin_durumu_list_hr', $permissions) && !in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo "<div class='alert alert-dark text-center p-4'>";
    echo "<h3>Erişim Reddedildi</h3>";
    echo "<p>İzin listesini görüntüleme izniniz bulunmamaktadır.</p>";
    echo "<p>Gerekli izin: <strong>view_personnel_izin_durumu_list_hr</strong></p>";
    echo "</div>";
    exit;
}

// Check specific leave permissions
$can_create = in_array('add_new_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_update = in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_delete = in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_approve = in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_reject = in_array('reject_bekleyen_izinler_of_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_cancel = in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_view_balance = in_array('view_personnel_izin_durumu_list_hr', $permissions) || in_array('Administrator', $permissions);
$can_update_balance = in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_reset_balance = in_array('reset_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_manage_types = in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
$can_view_types = in_array('view_personnel_izin_durumu_list_hr', $permissions) || in_array('Administrator', $permissions);

// Comprehensive leave management permission functions
function can_reset_leave_days($permissions) {
    return in_array('reset_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_edit_leave_days($permissions) {
    return in_array('edit_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function can_add_leave_days($permissions) {
    return in_array('add_new_izin_days_for_anyone_hr', $permissions) || in_array('Administrator', $permissions);
}

function has_comprehensive_leave_access($permissions) {
    return can_reset_leave_days($permissions) && can_edit_leave_days($permissions) && can_add_leave_days($permissions);
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/auth.php';

// Permission check functions are now available from auth.php

// Check if logged-in user is a test account
$current_user_is_test = false;
try {
    // First try to get email from session user data
    if (!empty($user['email'])) {
        $current_user_is_test = stripos($user['email'], 'test.bot') !== false;
    } else {
        // Fallback: look up user by employee_id in user_personnel_mapping or personel table
        $user_stmt = $pdo->prepare("
            SELECT k.email
            FROM kullanici k
            LEFT JOIN user_personnel_mapping upm ON k.kullanici_id = upm.kullanici_id
            WHERE upm.personelid = ? AND upm.is_active = 1
            UNION
            SELECT k.email
            FROM kullanici k
            INNER JOIN personel p ON k.kullanici_id = p.associated_user_id
            WHERE p.personelid = ?
        ");
        $user_stmt->execute([$employee_id, $employee_id]);
        $current_user = $user_stmt->fetch(PDO::FETCH_ASSOC);
        $current_user_is_test = $current_user && stripos($current_user['email'] ?? '', 'test.bot') !== false;
    }
} catch (Exception $e) {
    error_log("Error checking if current user is test account: " . $e->getMessage());
}

// Show all personnel in leave management - no personnel email filtering for display
$query = "
    SELECT
        p.personelid as personel_id,
        p.ad,
        p.soyad,
        i.sirket_mail as email,
        COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.position')), 'Belirtilmemiş') as pozisyon,
        COALESCE(JSON_EXTRACT(p.freeentry, '$.entitled_leave_days'), 0) as hak_edilen_izin_gunleri,
        COALESCE(JSON_EXTRACT(p.freeentry, '$.izin_gunleri'), 0) as kalan_izin_gunleri,
        COALESCE(
            (SELECT SUM(izin2.toplam_gun)
             FROM izin izin2
             WHERE izin2.personelid = p.personelid
             AND YEAR(izin2.baslangic) = YEAR(CURDATE())
             AND JSON_EXTRACT(izin2.freeentry, '$.durum') = 'Onaylandı'
            ), 0
        ) as bu_yil_kullanilan_izin,
        CASE
            WHEN active_izin.izinhareketid IS NOT NULL AND JSON_EXTRACT(active_izin.freeentry, '$.durum') = 'Onaylandı' THEN 'izinli'
            ELSE 'çalışıyor'
        END as current_izin_durum,
        active_izin.izin_tipi,
        active_izin.baslangic,
        active_izin.bitis,
        active_izin.toplam_gun,
        COALESCE(
            (SELECT COUNT(*)
             FROM izin izin3
             WHERE izin3.personelid = p.personelid
             AND (izin3.freeentry IS NULL OR JSON_EXTRACT(izin3.freeentry, '$.durum') IS NULL OR JSON_EXTRACT(izin3.freeentry, '$.durum') = 'Beklemede')
            ), 0
        ) as bekleyen_izin_sayisi
    FROM personel p
    LEFT JOIN iletisim i ON p.personelid = i.personelid
    LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
    LEFT JOIN (
        SELECT
            izin1.*,
            ROW_NUMBER() OVER (PARTITION BY izin1.personelid ORDER BY izin1.baslangic DESC) as rn
        FROM izin izin1
        WHERE izin1.baslangic <= CURDATE() AND izin1.bitis >= CURDATE()
    ) active_izin ON p.personelid = active_izin.personelid AND active_izin.rn = 1
    WHERE p.mevcut_calisma_durumu = 'Çalışıyor'
    AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
    ORDER BY p.ad, p.soyad
";
$stmt = $pdo->query($query);
$izinler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Decrypt sensitive fields for display
require_once __DIR__ . '/../includes/Security.php';
$security = Security::getInstance();
foreach ($izinler as &$izin) {
    if ($izin['email']) {
        $izin['email'] = $security->decryptField('sirket_mail', $izin['email']);
    }
}

// Calculate statistics - exclude test bots from KPIs
$total_personnel = count($izinler);

// Filter out test bot personnel for KPI calculations
$non_test_personnel = array_filter($izinler, function($p) {
    $has_test_email = false;

    // Check if associated user has test email
    if (!empty($p['personel_id'])) {
        try {
            global $pdo;
            $user_stmt = $pdo->prepare("SELECT k.email FROM kullanici k INNER JOIN personel p2 ON k.kullanici_id = p2.associated_user_id WHERE p2.personelid = ?");
            $user_stmt->execute([$p['personel_id']]);
            $user_data = $user_stmt->fetch(PDO::FETCH_ASSOC);
            if ($user_data && stripos($user_data['email'] ?? '', 'test.bot') !== false) {
                $has_test_email = true;
            }
        } catch (Exception $e) {
            // Continue if lookup fails
        }
    }

    return !$has_test_email;
});

$personnel_with_leave = count(array_filter($non_test_personnel, function($p) { return $p['kalan_izin_gunleri'] > 0; }));

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';
require_once __DIR__ . '/../includes/functions.php';

// Build standardized header buttons following navbar rules
$header_buttons = [];

if ($can_create) {
    $header_buttons[] = [
        'href' => 'izin_detail.php?action=create',
        'icon' => 'fa-calendar-plus',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'Yeni izin ata'
    ];
}

if (can_edit_leave_days($permissions)) {
    $header_buttons[] = [
        'href' => 'bekleyen_izinler.php',
        'icon' => 'fa-clock',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'Bekleyen izin taleplerini görüntüle'
    ];
}


if (in_array('official_holiday_crud_control_access_hr', $permissions) || in_array('Administrator', $permissions)) {
    $header_buttons[] = [
        'href' => 'official_holiday_control_panel.php',
        'icon' => 'fa-calendar-days',
        'class' => 'btn btn-outline-light btn-sm me-2',
        'title' => 'Resmi Tatil Yönetimi'
    ];
}

$right_content = build_header_content($header_buttons);

// Start output buffering for the body content
ob_start();
?>
<!DOCTYPE html>
<html lang="tr">
<?php render_html_head('İzin Yönetimi'); ?>
<body>
    <?php render_header('İzin Yönetimi', 'dashboard.php', $right_content); ?>
    
    <main id="main-content" class="container-fluid py-4">
        <!-- Stats Summary -->
        <section class="row g-3 mb-4">
            <div class="col-md-6 col-lg-3">
                <div class="card bg-light border-primary">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <h6 class="card-title text-dark mb-1">İzin Kullanabilecek Personel</h6>
                            <h2 class="mb-0 text-primary"><?= $personnel_with_leave ?></h2>
                        </div>
                        <i class="fa-solid fa-user-clock fa-lg text-primary" aria-hidden="true"></i>
                    </div>
                </div>
            </div>
        </section>

        <!-- Leave Management Table -->
        <div class="card bg-light border-primary">
            <div class="card-header bg-primary text-light">
                <h3 class="mb-0">
                    <i class="fa-solid fa-calendar-check me-2"></i>
                    Personel İzin Durumu
                </h3>
            </div>
            
            <div class="card-body">
                <?php if (empty($izinler)): ?>
                    <div class="text-center py-5">
                        <i class="fa-solid fa-users fa-3x text-muted mb-3"></i>
                        <h3 class="text-dark">Henüz personel kaydı yok</h3>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                    <tr>
                                        <th>Personel</th>
                                        <th>Pozisyon</th>
                                        <th>Resmi izin</th>
                                        <th>Kalan İzin</th>
                                        <th>Kullanılan İzin</th>
                                        <th>Durum</th>
                                        <th>Bekleyen</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                            <tbody>
                                <?php foreach ($izinler as $i): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-dark">
                                                <?= htmlspecialchars($i['ad'] . ' ' . $i['soyad']) ?>
                                            </div>
                                            <div class="text-muted small"><?= htmlspecialchars($i['personel_id']) ?></div>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars($i['pozisyon'] ?? '-') ?>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-success">
                                                <?= (int)$i['hak_edilen_izin_gunleri'] ?>
                                            </span>
                                            <span class="text-muted small">g</span>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-primary">
                                                <?= (int)$i['kalan_izin_gunleri'] ?>
                                            </span>
                                            <span class="text-muted small">g</span>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-dark">
                                                <?= (int)$i['bu_yil_kullanilan_izin'] ?>
                                            </span>
                                            <span class="text-muted small">g</span>
                                        </td>
                                        <td>
                                            <?php
                                            $status_class = '';
                                            $status_icon = '';
                                            $status_text = '';
                                            
                                            switch ($i['current_izin_durum']) {
                                                case 'izinli':
                                                    $status_class = 'bg-success text-light';
                                                    $status_icon = 'fa-check-circle';
                                                    $status_text = 'izinli';
                                                    break;
                                                default:
                                                    $status_class = 'bg-primary text-light';
                                                    $status_icon = 'fa-briefcase';
                                                    $status_text = 'çalışıyor';
                                            }
                                            ?>
                                            <span class="badge <?= $status_class ?> px-2 py-1">
                                                <i class="fa-solid <?= $status_icon ?> me-1"></i>
                                                <?= $status_text ?>
                                            </span>
                                            <?php if ($i['current_izin_durum'] === 'izinli'): ?>
                                                <div class="text-muted small mt-1">
                                                    <?= htmlspecialchars($i['izin_tipi'] ?? '') ?>
                                                    <?php if ($i['baslangic'] && $i['bitis']): ?>
                                                        (<?= date('d.m.Y', strtotime($i['baslangic'])) ?> - <?= date('d.m.Y', strtotime($i['bitis'])) ?>)
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($i['bekleyen_izin_sayisi'] > 0): ?>
                                                <a href="bekleyen_izinler.php" 
                                                   class="btn btn-sm btn-warning" 
                                                   title="Bekleyen izin taleplerini görüntüle">
                                                    <i class="fa-solid fa-clock"></i>
                                                    (<?= $i['bekleyen_izin_sayisi'] ?>)
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <?php if (can_edit_leave_days($permissions)): ?>
                                                    <a href="izin_detail.php?action=edit&id=<?= $i['personel_id'] ?>" 
                                                       class="btn btn-sm btn-outline-primary" 
                                                       title="İzin Düzenle">
                                                        <i class="fa-solid fa-edit"></i>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <?php if (can_add_leave_days($permissions)): ?>
                                                    <a href="izin_detail.php?action=create&personnel_id=<?= $i['personel_id'] ?>" 
                                                       class="btn btn-sm btn-primary" 
                                                       title="Yeni İzin Ata">
                                                        <i class="fa-solid fa-plus"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Permission Info Modal -->
    <div id="permissionModal" class="modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-dark text-light">
                    <h5 class="modal-title">İzin Bilgileri</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="permissionContent"></div>
            </div>
        </div>
    </div>
    
    <?php render_footer(); ?>
    
    <!-- JavaScript for modals -->
    <script>
        // Permission modal functions
        function closePermissionModal() {
            const modal = document.getElementById('permissionModal');
            const bsModal = bootstrap.Modal.getInstance(modal);
            if (bsModal) bsModal.hide();
        }
        
        function openPermissionModal() {
            const modal = document.getElementById('permissionModal');
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
        }
        
        // Ensure modal is hidden on page load
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('permissionModal');
            if (modal) modal.style.display = 'none';
        });
    </script>
    
    <a href="#main-content" class="visually-hidden-focusable">Ana içeriğe geç</a>
</body>
</html> 