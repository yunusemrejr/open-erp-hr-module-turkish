<?php
/**
 * Personnel Driver's License Section
 * Dedicated endpoint for editing personnel driver's license information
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
        
        // Get existing data
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$personnel) {
            header('Location: personnel_list.php');
            exit;
        }

        // Capture old driver's license data for logging
        $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];
        $oldDriversLicenseData = $freeentryArr['ehliyet_data'] ?? [];
        
        // Process driver's license data
        if (isset($_POST['ehliyet']) && is_array($_POST['ehliyet'])) {
            $ehliyet_data = [];
            foreach ($_POST['ehliyet'] as $ehliyet) {
                // Only include records with required fields
                if (!empty($ehliyet['ehliyet_sinifi']) && !empty($ehliyet['verilis_tarihi']) && !empty($ehliyet['gecerlilik_tarihi'])) {
                    $ehliyet_data[] = [
                        'ehliyet_sinifi' => trim($ehliyet['ehliyet_sinifi']),
                        'verilis_tarihi' => $ehliyet['verilis_tarihi'],
                        'gecerlilik_tarihi' => $ehliyet['gecerlilik_tarihi'],
                        'ehliyet_no' => trim($ehliyet['ehliyet_no'] ?? ''),
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ];
                }
            }
            $freeentryArr['ehliyet_data'] = $ehliyet_data;
            
            // Also update the traditional ehliyet table for backward compatibility
            try {
                // Delete existing records
                $delete_stmt = $pdo->prepare("DELETE FROM ehliyet WHERE personelid = ?");
                $delete_stmt->execute([$personnel_id]);
                
                // Insert new records if any
                if (!empty($ehliyet_data)) {
                    $insert_stmt = $pdo->prepare("
                        INSERT INTO ehliyet (
                            personelid, ehliyet_bilgisi, ilk_alim_tarihi, freeentry, created_at, updated_at
                        ) VALUES (?, ?, ?, ?, NOW(), NOW())
                    ");
                    
                    foreach ($ehliyet_data as $ehliyet) {
                        $table_freeentry = json_encode([
                            'gecerlilik_tarihi' => $ehliyet['gecerlilik_tarihi'],
                            'ehliyet_no' => $ehliyet['ehliyet_no']
                        ]);
                        
                        $insert_stmt->execute([
                            $personnel_id,
                            $ehliyet['ehliyet_sinifi'],
                            $ehliyet['verilis_tarihi'],
                            $table_freeentry
                        ]);
                    }
                }
            } catch (Exception $e) {
                error_log("Error updating traditional ehliyet table: " . $e->getMessage());
                // Continue with freeentry update even if table update fails
            }
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new driver's license data for logging
        $newDriversLicenseData = $freeentryArr['ehliyet_data'] ?? [];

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
                'personnel_section_drivers_license.php',
                'personnel_drivers_license_form',
                $personnel_id,
                ['drivers_license' => $oldDriversLicenseData],
                ['drivers_license' => $newDriversLicenseData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_drivers_license.php: " . $logError->getMessage());
        }

        $success_message = "Ehliyet bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel driver's license update error: " . $e->getMessage());
    }
}

// Load personnel data
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    // Get existing data
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        header('Location: personnel_list.php');
        exit;
    }
    
    $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];
    $ehliyet_data = $freeentryArr['ehliyet_data'] ?? [];
    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
}

ob_start();
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-10">
            <div class="card">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-secondary btn-sm">
                                Bölümler
                            </a>
                        </div>
                        <div class="text-center">
                            <h4 class="mb-1">Ehliyet</h4>
                            <small><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></small>
                        </div>
                        <div></div>
                    </div>
                </div>
                
                <div class="card-body">
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success" role="alert">
                            <?= htmlspecialchars($success_message) ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger" role="alert">
                            <?= htmlspecialchars($error_message) ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post" class="needs-validation" novalidate>
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">Ehliyet Bilgileri</h5>
                                <button type="button" onclick="addEhliyet()" class="btn btn-primary btn-sm">
                                    Yeni Ehliyet Ekle
                                </button>
                            </div>
                            
                            <div id="ehliyet-container">
                                <?php if ($ehliyet_data): foreach($ehliyet_data as $i=>$row): ?>
                                <div class="ehliyet-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-3">
                                            <label class="form-label">Ehliyet Sınıfı <span class="text-danger">*</span></label>
                                            <select name="ehliyet[<?= $i ?>][ehliyet_sinifi]" required class="form-select" maxlength="10">
                                                <option value="">Ehliyet Sınıfı Seçin</option>
                                                <option value="A1" <?= ($row['ehliyet_sinifi'] === 'A1') ? 'selected' : '' ?>>A1 - Motosiklet (125cc)</option>
                                                <option value="A2" <?= ($row['ehliyet_sinifi'] === 'A2') ? 'selected' : '' ?>>A2 - Motosiklet (35kW)</option>
                                                <option value="B" <?= ($row['ehliyet_sinifi'] === 'B') ? 'selected' : '' ?>>B - Otomobil</option>
                                                <option value="C" <?= ($row['ehliyet_sinifi'] === 'C') ? 'selected' : '' ?>>C - Kamyon</option>
                                                <option value="D" <?= ($row['ehliyet_sinifi'] === 'D') ? 'selected' : '' ?>>D - Minibüs</option>
                                                <option value="E" <?= ($row['ehliyet_sinifi'] === 'E') ? 'selected' : '' ?>>E - Çekici</option>
                                                <option value="F" <?= ($row['ehliyet_sinifi'] === 'F') ? 'selected' : '' ?>>F - Traktör</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Veriliş Tarihi <span class="text-danger">*</span></label>
                                            <input type="date" name="ehliyet[<?= $i ?>][verilis_tarihi]" 
                                                   value="<?= htmlspecialchars($row['verilis_tarihi'] ?? '') ?>" 
                                                   required class="form-control" max="<?= date('Y-m-d') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Geçerlilik Tarihi <span class="text-danger">*</span></label>
                                            <input type="date" name="ehliyet[<?= $i ?>][gecerlilik_tarihi]" 
                                                   value="<?= htmlspecialchars($row['gecerlilik_tarihi'] ?? '') ?>" 
                                                   required class="form-control">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Ehliyet Numarası</label>
                                            <input type="text" name="ehliyet[<?= $i ?>][ehliyet_no]" 
                                                   value="<?= htmlspecialchars($row['ehliyet_no'] ?? '') ?>" 
                                                   placeholder="Ehliyet numarası" class="form-control" maxlength="20">
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.ehliyet-row').remove()" 
                                                    class="btn btn-outline-danger btn-sm">
                                                Sil
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        
                        <div class="d-flex gap-3 justify-content-center pt-3">
                            <button type="submit" class="btn btn-primary">
                                Kaydet
                            </button>
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" 
                               class="btn btn-secondary">
                                İptal
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function addEhliyet() {
    const container = document.getElementById('ehliyet-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'ehliyet-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Ehliyet Sınıfı <span class="text-danger">*</span></label>
                <select name="ehliyet[${index}][ehliyet_sinifi]" required class="form-select" maxlength="10">
                    <option value="">Ehliyet Sınıfı Seçin</option>
                    <option value="A1">A1 - Motosiklet (125cc)</option>
                    <option value="A2">A2 - Motosiklet (35kW)</option>
                    <option value="B">B - Otomobil</option>
                    <option value="C">C - Kamyon</option>
                    <option value="D">D - Minibüs</option>
                    <option value="E">E - Çekici</option>
                    <option value="F">F - Traktör</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Veriliş Tarihi <span class="text-danger">*</span></label>
                <input type="date" name="ehliyet[${index}][verilis_tarihi]" 
                       required class="form-control" max="${new Date().toISOString().split('T')[0]}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Geçerlilik Tarihi <span class="text-danger">*</span></label>
                <input type="date" name="ehliyet[${index}][gecerlilik_tarihi]" 
                       required class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label">Ehliyet Numarası</label>
                <input type="text" name="ehliyet[${index}][ehliyet_no]" 
                       placeholder="Ehliyet numarası" class="form-control" maxlength="20">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.ehliyet-row').remove()" 
                        class="btn btn-outline-danger btn-sm">
                    Sil
                </button>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
}

// Form validation
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();
</script>

<?php
$content = ob_get_clean();
render_full_page('Ehliyet - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
