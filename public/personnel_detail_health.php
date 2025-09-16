<?php
/**
 * Personnel Health Section
 * Dedicated endpoint for viewing personnel health information
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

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
$can_edit = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel sağlık bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Get personnel ID from URL
$personnel_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$personnel_id) {
    header('Location: personnel_list.php');
    exit;
}

try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    if (!$pdo) {
        throw new Exception("Database connection failed");
    }
    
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
    $isSelf = resolveIsSelf($pdo, $personnel_id);

    // Enforce access rules: if user only has self-view, restrict to their mapped personnel
    if (!$can_read_any && $can_read_self && !$isSelf) {
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }
    
    // Get personnel data using only schema fields
    try {
        $stmt = $pdo->prepare("SELECT personelid, ad, soyad, sicil_no, kan_grubu, engellilik_durumu, freeentry FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$personnel) {
            throw new Exception("Personel bulunamadı");
        }
        
        $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];
        if (json_last_error() !== JSON_ERROR_NONE) {
            $freeentryArr = [];
        }
    } catch (Exception $e) {
        echo "<div class='alert alert-danger'>Personel verisi yüklenirken hata oluştu: " . htmlspecialchars($e->getMessage()) . "</div>";
        exit;
    }
    
    // Load health data from personel.freeentry (new system)
    $saglik_data = [];
    try {
        // First try to get data from the new system (personel.freeentry)
        if (!empty($freeentryArr['saglik_data']) && is_array($freeentryArr['saglik_data'])) {
            $saglik_data = $freeentryArr['saglik_data'];
        } else {
            // Fallback to old system (saglik table)
            try {
                $saglik_stmt = $pdo->prepare("SELECT * FROM saglik WHERE personelid = ?");
                $saglik_stmt->execute([$personnel_id]);
                $old_saglik_data = $saglik_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Convert old format to new format for consistency
                foreach ($old_saglik_data as $old_saglik) {
                    if (!empty($old_saglik['acil_durumda_bilinmesi_gereken_hastalik'])) {
                        $saglik_data[] = [
                            'hastalik_adi' => $old_saglik['acil_durumda_bilinmesi_gereken_hastalik'] ?? '',
                            'ilac_adi' => json_decode($old_saglik['freeentry'] ?? '{}', true)['ilac_adi'] ?? '',
                            'aciklama' => json_decode($old_saglik['freeentry'] ?? '{}', true)['aciklama'] ?? ''
                        ];
                    }
                }
            } catch (Exception $e) {
                // Silent fallback - old system not available
            }
        }
    } catch (Exception $e) {
        // Silent fallback - health data not available
    }
    
    // Load additional health-related data from freeentry
    $acil_durum_hastalik = $freeentryArr['acil_durum_hastalik'] ?? '';
    $kan_grubu = $personnel['kan_grubu'] ?? '';
    $engellilik_durumu = $personnel['engellilik_durumu'] ?? '';
    
    // Load emergency contact data
    $acil_durum_data = $freeentryArr['acil_durum_data'] ?? [];
    
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<a href='personnel_list.php' class='btn btn-secondary'>Personel Listesine Dön</a>";
    exit;
}

// Log page access
try {
    log_page_access('personnel_detail_health', [
        'action' => 'view',
        'personnel_id' => $personnel_id,
        'user_id' => $_SESSION['employee_id'],
        'permissions' => array_keys($permissions ?? [])
    ]);
} catch (Exception $e) {
    // Silent fallback - logging not critical
}

ob_start();
?>

<div class="container mt-4">
    <div class="card">
        <div class="card-header bg-dark text-light">
            <h2 class="mb-0">Sağlık Bilgileri - <?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></h2>
            <small class="text-light">Sicil: <?= htmlspecialchars($personnel['sicil_no']) ?></small>
        </div>
        
        <div class="card-body">
            <!-- General Health Information -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="text-primary mb-3">Genel Sağlık Bilgileri</h4>
                    <div class="row">
                        <?php if (!empty($kan_grubu)): ?>
                        <div class="col-md-6 mb-3">
                            <div class="d-flex justify-content-between align-items-center p-3 border rounded">
                                <strong>Kan Grubu:</strong>
                                <span class="badge bg-primary"><?= htmlspecialchars($kan_grubu) ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($engellilik_durumu)): ?>
                        <div class="col-md-6 mb-3">
                            <div class="d-flex justify-content-between align-items-center p-3 border rounded">
                                <strong>Engellilik Durumu:</strong>
                                <span class="badge bg-secondary"><?= htmlspecialchars($engellilik_durumu) ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($acil_durum_hastalik)): ?>
                        <div class="col-12 mb-3">
                            <div class="p-3 border rounded">
                                <strong>Acil Durumda Bilinmesi Gereken Hastalık:</strong>
                                <p class="mb-0 mt-2"><?= htmlspecialchars($acil_durum_hastalik) ?></p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Health Conditions and Medications -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="text-primary mb-3">Hastalık ve İlaç Bilgileri</h4>
                    <?php if (!empty($saglik_data)): ?>
                        <?php foreach ($saglik_data as $index => $saglik): ?>
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0">Hastalık/Allerji #<?= $index + 1 ?></h6>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($saglik['hastalik_adi'])): ?>
                                <div class="row mb-2">
                                    <div class="col-md-3"><strong>Hastalık/Allerji:</strong></div>
                                    <div class="col-md-9"><?= htmlspecialchars($saglik['hastalik_adi']) ?></div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($saglik['ilac_adi'])): ?>
                                <div class="row mb-2">
                                    <div class="col-md-3"><strong>Kullanılan İlaç:</strong></div>
                                    <div class="col-md-9"><?= htmlspecialchars($saglik['ilac_adi']) ?></div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($saglik['aciklama'])): ?>
                                <div class="row mb-2">
                                    <div class="col-md-3"><strong>Açıklama:</strong></div>
                                    <div class="col-md-9"><?= htmlspecialchars($saglik['aciklama']) ?></div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            Bu personelin sağlık bilgisi bulunmamaktadır.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Emergency Contact Information -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="text-primary mb-3">Acil Durum İletişim Bilgileri</h4>
                    <?php if (!empty($acil_durum_data)): ?>
                        <?php foreach ($acil_durum_data as $acil): ?>
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <h6 class="mb-0"><?= htmlspecialchars($acil['ad_soyad'] ?? '') ?></h6>
                                <small class="text-muted"><?= htmlspecialchars($acil['yakinlik'] ?? '') ?></small>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php if (!empty($acil['telefon'])): ?>
                                    <div class="col-md-6 mb-2">
                                        <i class="fas fa-phone text-primary"></i>
                                        <span class="ms-2"><?= htmlspecialchars($acil['telefon']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($acil['email'])): ?>
                                    <div class="col-md-6 mb-2">
                                        <i class="fas fa-envelope text-primary"></i>
                                        <span class="ms-2"><?= htmlspecialchars($acil['email']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($acil['adres'])): ?>
                                    <div class="col-12 mb-2">
                                        <i class="fas fa-map-marker-alt text-primary"></i>
                                        <span class="ms-2"><?= htmlspecialchars($acil['adres']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($acil['aciklama'])): ?>
                                    <div class="col-12 mb-2">
                                        <i class="fas fa-info-circle text-primary"></i>
                                        <span class="ms-2"><?= htmlspecialchars($acil['aciklama']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            Acil durum iletişim bilgisi bulunmamaktadır.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Navigation -->
            <div class="card-footer bg-dark">
                <div class="d-flex justify-content-between">
                    <a href="personnel_detail_view.php?id=<?= $personnel_id ?>" class="btn btn-outline-light">
                        <i class="fas fa-arrow-left"></i> Genel Görünüm
                    </a>
                    <a href="personnel_list.php" class="btn btn-outline-light">
                        <i class="fas fa-list"></i> Personel Listesi
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Health Condition Modal -->
<?php if ($can_edit): ?>
<div class="modal fade" id="healthModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-dark text-light">
                <h5 class="modal-title" id="modalTitle">Sağlık Bilgisi Ekle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="healthForm" onsubmit="saveHealthCondition(event)">
                <div class="modal-body">
                    <input type="hidden" id="healthIndex" value="">
                    
                    <div class="mb-3">
                        <label for="hastalik_adi" class="form-label">Hastalık/Allerji *</label>
                        <input type="text" class="form-control" id="hastalik_adi" name="hastalik_adi" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="ilac_adi" class="form-label">Kullanılan İlaç</label>
                        <input type="text" class="form-control" id="ilac_adi" name="ilac_adi">
                    </div>
                    
                    <div class="mb-3">
                        <label for="aciklama" class="form-label">Açıklama</label>
                        <textarea class="form-control" id="aciklama" name="aciklama" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
try {
    $content = ob_get_clean();

    // Ensure personnel data is available before rendering
    if (isset($personnel['ad']) && isset($personnel['soyad'])) {
        $page_title = 'Personel Sağlık Bilgileri - ' . htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']);
    } else {
        $page_title = 'Personel Sağlık Bilgileri';
    }

    render_full_page(
        $page_title,
        $content,
        true,
        'personnel_list.php',
        true,
        '',
        'container-fluid'
    );
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>Sayfa yüklenirken hata oluştu: " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<a href='personnel_list.php' class='btn btn-secondary'>Personel Listesine Dön</a>";
}
?>
