<?php
/**
 * Personnel Military Service Section
 * Dedicated endpoint for editing personnel military service information
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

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

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_edit_any = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);
$can_edit_self = in_array('edit_my_personnel_hr', $permissions ?? []);

// Get personnel ID from URL first
$personnel_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$personnel_id) {
    header('Location: personnel_list.php');
    exit;
}

// Determine if user can edit this specific personnel record
$can_edit = $can_edit_any; // Start with existing logic

// If user has edit_my_personnel_hr permission, check if this is their own record
if (!$can_edit && $can_edit_self) {
    // Get the correct user ID for mapping check
    $user = $_SESSION['user'] ?? [];
    $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
    
    // Check user_personnel_mapping to see if kullanici_id maps to personnel_id
    $pdo_check = DatabaseManager::getInstance()->getConnection();
    $stmt_check = $pdo_check->prepare("
        SELECT COUNT(*) as count
        FROM user_personnel_mapping
        WHERE kullanici_id = ? AND personelid = ? AND is_active = 1
    ");
    $stmt_check->execute([$session_user_id, $personnel_id]);
    $mapping_result = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if ($mapping_result && $mapping_result['count'] > 0) {
        $can_edit = true;
    }
}

if (!$can_edit) {
    header('Location: personnel_list.php');
    exit;
}

$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = DatabaseManager::getInstance()->getConnection();
        $pdo->beginTransaction();

        // Get existing data
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$personnel) {
            header('Location: personnel_list.php');
            exit;
        }

        // Capture old military data for logging
        $oldStmt = $pdo->prepare("SELECT * FROM askerlik WHERE personelid = ? ORDER BY askerlikid ASC");
        $oldStmt->execute([$personnel_id]);
        $oldMilitaryData = $oldStmt->fetchAll(PDO::FETCH_ASSOC);

        // Delete all existing askerlik records for this personnel
        $stmt = $pdo->prepare("DELETE FROM askerlik WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        
        // Process military service data
        if (isset($_POST['askerlik']) && is_array($_POST['askerlik'])) {
            $stmt = $pdo->prepare("INSERT INTO askerlik (personelid, askerlik_durumu, tecil_tarihi, freeentry) VALUES (?, ?, ?, ?)");
            
            foreach ($_POST['askerlik'] as $askerlik) {
                if (!empty($askerlik['durum'])) {
                    $freeentry_data = [
                        'baslama_tarihi' => $askerlik['baslama_tarihi'] ?: null,
                        'bitis_tarihi' => $askerlik['bitis_tarihi'] ?: null,
                        'gorev_yeri' => trim($askerlik['gorev_yeri'] ?? ''),
                        'rutbe' => trim($askerlik['rutbe'] ?? ''),
                        'updated_by' => $_SESSION['employee_id'],
                        'updated_via' => 'web_interface',
                        'last_update' => date('Y-m-d H:i:s')
                    ];
                    
                    $stmt->execute([
                        $personnel_id,
                        trim($askerlik['durum']),
                        null,
                        json_encode($freeentry_data)
                    ]);
                }
            }
        }
        
        $pdo->commit();

        // Get new military data for logging
        $newStmt = $pdo->prepare("SELECT * FROM askerlik WHERE personelid = ? ORDER BY askerlikid ASC");
        $newStmt->execute([$personnel_id]);
        $newMilitaryData = $newStmt->fetchAll(PDO::FETCH_ASSOC);

        // Log form action
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'personnel_id' => $personnel_id,
                'personnel_name' => $personnel['ad'] . ' ' . $personnel['soyad']
            ];

            $formLogger->logUpdate(
                'personnel_section_military.php',
                'personnel_military_form',
                $personnel_id,
                ['military_records' => $oldMilitaryData],
                ['military_records' => $newMilitaryData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_military.php: " . $logError->getMessage());
        }

        $success_message = "Askerlik bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel military service update error: " . $e->getMessage());
    }
}

// Load personnel data
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        header('Location: personnel_list.php');
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT * FROM askerlik WHERE personelid = ? ORDER BY askerlikid ASC");
    $stmt->execute([$personnel_id]);
    $askerlik_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
}

ob_start();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<div class="container-fluid bg-light py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10 col-xl-8">
            <div class="card shadow-primary border-0">
                <div class="card-header bg-dark text-light">
                    <div class="d-flex align-items-center justify-content-between">
                        <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-light btn-sm">
                            <i class="fas fa-arrow-left me-2"></i>Bölümler
                        </a>
                        <h4 class="mb-0">Askerlik Bilgileri</h4>
                        <span class="text-light"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></span>
                    </div>
                </div>
                
                <div class="card-body bg-light">
                    <?php if ($success_message): ?>
                        <div class="alert alert-primary alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-dark alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($error_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post" class="needs-validation" novalidate>
                        <div class="mb-4">
                            <h5 class="text-dark mb-3">Askerlik Bilgileri</h5>
                            <div id="askerlik-container">
                                <?php if ($askerlik_data): foreach($askerlik_data as $i=>$row): ?>
                                <?php $freeentry = json_decode($row['freeentry'] ?? '{}', true) ?: []; ?>
                                <div class="askerlik-row border border-medium rounded p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label text-dark">Askerlik Durumu</label>
                                            <select name="askerlik[<?= $i ?>][durum]" class="form-select" required>
                                                <option value="">Seçiniz</option>
                                                <option value="Yapıldı" <?= ($row['askerlik_durumu'] === 'Yapıldı') ? 'selected' : '' ?>>Yapıldı</option>
                                                <option value="Muaf" <?= ($row['askerlik_durumu'] === 'Muaf') ? 'selected' : '' ?>>Muaf</option>
                                                <option value="Tecilli" <?= ($row['askerlik_durumu'] === 'Tecilli') ? 'selected' : '' ?>>Tecilli</option>
                                                <option value="Yapılmadı" <?= ($row['askerlik_durumu'] === 'Yapılmadı') ? 'selected' : '' ?>>Yapılmadı</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-dark">Başlama Tarihi</label>
                                            <input type="date" name="askerlik[<?= $i ?>][baslama_tarihi]" class="form-control" value="<?= htmlspecialchars($freeentry['baslama_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-dark">Bitiş Tarihi</label>
                                            <input type="date" name="askerlik[<?= $i ?>][bitis_tarihi]" class="form-control" value="<?= htmlspecialchars($freeentry['bitis_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-dark">Görev Yeri</label>
                                            <input type="text" name="askerlik[<?= $i ?>][gorev_yeri]" class="form-control"
                                                   value="<?= htmlspecialchars($freeentry['gorev_yeri'] ?? '') ?>"
                                                   placeholder="Görev yeri" maxlength="100" oninput="normalizeText(this)">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-dark">Rütbe</label>
                                            <input type="text" name="askerlik[<?= $i ?>][rutbe]" class="form-control"
                                                   value="<?= htmlspecialchars($freeentry['rutbe'] ?? '') ?>"
                                                   placeholder="Rütbe" maxlength="50" oninput="normalizeText(this)">
                                        </div>
                                        <div class="col-md-6 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.askerlik-row').remove()" class="btn btn-outline-danger w-100">
                                                <i class="fas fa-trash me-2"></i>Sil
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                            </div>
                            <button type="button" onclick="addAskerlik()" class="btn btn-outline-primary">
                                <i class="fas fa-plus me-2"></i>Askerlik Bilgisi Ekle
                            </button>
                        </div>
                        
                        <div class="d-flex gap-2 justify-content-end">
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-secondary">İptal</a>
                            <button type="submit" class="btn btn-primary">Kaydet</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Text normalization functions
function normalizeText(input) {
    // Basic normalization - only remove excessive whitespace, preserve spaces
    let value = input.value;
    // Only replace multiple consecutive spaces/tabs/newlines with single space
    value = value.replace(/[ \t\r\n]+/g, ' ');
    // Remove leading/trailing whitespace only if it's excessive
    value = value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
    input.value = value;
}

function addAskerlik() {
    const container = document.getElementById('askerlik-container');
    const index = container.querySelectorAll('.askerlik-row').length;
    
    const newRow = document.createElement('div');
    newRow.className = 'askerlik-row border border-medium rounded p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label text-dark">Askerlik Durumu</label>
                <select name="askerlik[${index}][durum]" class="form-select" required>
                    <option value="">Seçiniz</option>
                    <option value="Yapıldı">Yapıldı</option>
                    <option value="Muaf">Muaf</option>
                    <option value="Tecilli">Tecilli</option>
                    <option value="Yapılmadı">Yapılmadı</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label text-dark">Başlama Tarihi</label>
                <input type="date" name="askerlik[${index}][baslama_tarihi]" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label text-dark">Bitiş Tarihi</label>
                <input type="date" name="askerlik[${index}][bitis_tarihi]" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label text-dark">Görev Yeri</label>
                <input type="text" name="askerlik[${index}][gorev_yeri]" class="form-control"
                       placeholder="Görev yeri" maxlength="100" oninput="normalizeText(this)">
            </div>
            <div class="col-md-6">
                <label class="form-label text-dark">Rütbe</label>
                <input type="text" name="askerlik[${index}][rutbe]" class="form-control"
                       placeholder="Rütbe" maxlength="50" oninput="normalizeText(this)">
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button type="button" onclick="this.closest('.askerlik-row').remove()" class="btn btn-outline-danger w-100">
                    <i class="fas fa-trash me-2"></i>Sil
                </button>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
}
</script>

<?php
$content = ob_get_clean();
render_full_page('Askerlik - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
