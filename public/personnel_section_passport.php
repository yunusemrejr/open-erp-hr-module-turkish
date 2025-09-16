<?php
/**
 * Personnel Passport Section
 * Dedicated endpoint for editing personnel passport information
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';

$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

session_start();

// Authentication check - using positive logic
if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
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
} else {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

require_once __DIR__ . '/../includes/header.php';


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
        
        $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];

        // Capture old passport data for logging (without sensitive passport numbers)
        $oldPassportData = [];
        foreach ($freeentryArr['pasaport_data'] ?? [] as $passport) {
            $oldPassportData[] = [
                'duzenleme_tarihi' => $passport['duzenleme_tarihi'] ?? null,
                'gecerlilik_tarihi' => $passport['gecerlilik_tarihi'] ?? null,
                'veren_makam' => $passport['veren_makam'] ?? '',
                'seyahat_programi_no' => $passport['seyahat_programi_no'] ?? ''
            ];
        }

        // Process passport data
        if (isset($_POST['pasaport']) && is_array($_POST['pasaport'])) {
            $pasaport_data = [];
            foreach ($_POST['pasaport'] as $pasaport) {
                if (!empty($pasaport['pasaport_no'])) {
                    $encrypted_number = encrypt_sensitive_string(trim($pasaport['pasaport_no']));
                    
                    $pasaport_data[] = [
                        'pasaport_no' => $encrypted_number,
                        'duzenleme_tarihi' => $pasaport['duzenleme_tarihi'] ?: null,
                        'gecerlilik_tarihi' => $pasaport['gecerlilik_tarihi'] ?: null,
                        'veren_makam' => trim($pasaport['veren_makam'] ?? ''),
                        'seyahat_programi_no' => trim($pasaport['seyahat_programi_no'] ?? '')
                    ];
                }
            }
            $freeentryArr['pasaport_data'] = $pasaport_data;
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new passport data for logging (without sensitive passport numbers)
        $newPassportData = [];
        foreach ($freeentryArr['pasaport_data'] ?? [] as $passport) {
            $newPassportData[] = [
                'duzenleme_tarihi' => $passport['duzenleme_tarihi'] ?? null,
                'gecerlilik_tarihi' => $passport['gecerlilik_tarihi'] ?? null,
                'veren_makam' => $passport['veren_makam'] ?? '',
                'seyahat_programi_no' => $passport['seyahat_programi_no'] ?? ''
            ];
        }

        // Log form action (without sensitive passport data)
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'personnel_id' => $personnel_id,
                'personnel_name' => $personnel['ad'] . ' ' . $personnel['soyad'],
                'old_passports_count' => count($oldPassportData),
                'new_passports_count' => count($newPassportData)
            ];

            $formLogger->logUpdate(
                'personnel_section_passport.php',
                'personnel_passport_form',
                $personnel_id,
                ['passports' => $oldPassportData],
                ['passports' => $newPassportData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_passport.php: " . $logError->getMessage());
        }

        $success_message = "Pasaport bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel passport update error: " . $e->getMessage());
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
    $pasaport_data = $freeentryArr['pasaport_data'] ?? [];
    
    // Decrypt sensitive passport data for editing
    foreach ($pasaport_data as &$pas) {
        if (!empty($pas['pasaport_no'])) {
            $decrypted_number = decrypt_sensitive_string($pas['pasaport_no']);
            if ($decrypted_number !== null) {
                $pas['pasaport_no'] = $decrypted_number;
            }
        }
    }
    unset($pas);
    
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
                            <h4 class="mb-1">Pasaport Bilgileri</h4>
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
                                <h5 class="mb-0">Pasaport Kayıtları</h5>
                                <button type="button" onclick="addPasaport()" class="btn btn-primary btn-sm">
                                    Yeni Pasaport
                                </button>
                            </div>
                            
                            <div id="pasaport-container">
                                <?php if ($pasaport_data): foreach($pasaport_data as $i=>$row): ?>
                                <div class="pasaport-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Pasaport No</label>
                                            <input type="text" class="form-control" 
                                                   name="pasaport[<?= $i ?>][pasaport_no]" 
                                                   value="<?= htmlspecialchars($row['pasaport_no']) ?>" 
                                                   placeholder="Pasaport No" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Düzenleme Tarihi</label>
                                            <input type="date" class="form-control" 
                                                   name="pasaport[<?= $i ?>][duzenleme_tarihi]" 
                                                   value="<?= htmlspecialchars($row['duzenleme_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Geçerlilik Tarihi</label>
                                            <input type="date" class="form-control" 
                                                   name="pasaport[<?= $i ?>][gecerlilik_tarihi]" 
                                                   value="<?= htmlspecialchars($row['gecerlilik_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label">Veren Makam</label>
                                            <input type="text" class="form-control" 
                                                   name="pasaport[<?= $i ?>][veren_makam]" 
                                                   value="<?= htmlspecialchars($row['veren_makam'] ?? '') ?>" 
                                                   placeholder="Veren Makam">
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.pasaport-row').remove()" 
                                                    class="btn btn-outline-danger btn-sm">
                                                Sil
                                            </button>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Seyahat Programı No</label>
                                            <input type="text" class="form-control" 
                                                   name="pasaport[<?= $i ?>][seyahat_programi_no]" 
                                                   value="<?= htmlspecialchars($row['seyahat_programi_no'] ?? '') ?>" 
                                                   placeholder="Seyahat Programı No">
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
function addPasaport() {
    const container = document.getElementById('pasaport-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'pasaport-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Pasaport No</label>
                <input type="text" class="form-control" 
                       name="pasaport[${index}][pasaport_no]" placeholder="Pasaport No" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Düzenleme Tarihi</label>
                <input type="date" class="form-control" 
                       name="pasaport[${index}][duzenleme_tarihi]">
            </div>
            <div class="col-md-6">
                <label class="form-label">Geçerlilik Tarihi</label>
                <input type="date" class="form-control" 
                       name="pasaport[${index}][gecerlilik_tarihi]">
            </div>
            <div class="col-md-5">
                <label class="form-label">Veren Makam</label>
                <input type="text" class="form-control" 
                       name="pasaport[${index}][veren_makam]" placeholder="Veren Makam">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.pasaport-row').remove()" 
                        class="btn btn-outline-danger btn-sm">
                    Sil
                </button>
            </div>
            <div class="col-12">
                <label class="form-label">Seyahat Programı No</label>
                <input type="text" class="form-control" 
                       name="pasaport[${index}][seyahat_programi_no]" placeholder="Seyahat Programı No">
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
render_full_page('Pasaport - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
