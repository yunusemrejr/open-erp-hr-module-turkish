<?php
/**
 * Personnel Health Section
 * Dedicated endpoint for editing personnel health information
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
        
        $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];

        // Capture old health data for logging
        $oldHealthData = $freeentryArr['saglik_data'] ?? [];

        // Process health data
        if (isset($_POST['saglik']) && is_array($_POST['saglik'])) {
            $saglik_data = [];
            foreach ($_POST['saglik'] as $saglik) {
                if (!empty($saglik['hastalik_adi']) || !empty($saglik['ilac_adi']) || !empty($saglik['aciklama'])) {
                    $saglik_data[] = [
                        'hastalik_adi' => trim($saglik['hastalik_adi'] ?? ''),
                        'ilac_adi' => trim($saglik['ilac_adi'] ?? ''),
                        'aciklama' => trim($saglik['aciklama'] ?? '')
                    ];
                }
            }
            $freeentryArr['saglik_data'] = $saglik_data;
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new health data for logging
        $newHealthData = $freeentryArr['saglik_data'] ?? [];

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
                'personnel_section_health.php',
                'personnel_health_form',
                $personnel_id,
                ['health_records' => $oldHealthData],
                ['health_records' => $newHealthData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_health.php: " . $logError->getMessage());
        }

        $success_message = "Sağlık bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel health update error: " . $e->getMessage());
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
    $saglik_data = $freeentryArr['saglik_data'] ?? [];
    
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
                            <h4 class="mb-1">Sağlık</h4>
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
                                <h5 class="mb-0">Sağlık Bilgileri</h5>
                                <button type="button" onclick="addSaglik()" class="btn btn-primary btn-sm">
                                    Yeni Sağlık Bilgisi Ekle
                                </button>
                            </div>
                            
                            <div id="saglik-container">
                                <?php if ($saglik_data): foreach($saglik_data as $i=>$row): ?>
                                <div class="saglik-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Hastalık/Allerji Adı</label>
                                            <input type="text" class="form-control"
                                                   name="saglik[<?= $i ?>][hastalik_adi]"
                                                   value="<?= htmlspecialchars($row['hastalik_adi'] ?? '') ?>"
                                                   placeholder="Hastalık/Allerji adı"
                                                   maxlength="100"
                                                   onblur="normalizeText(this)">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Kullanılan İlaç</label>
                                            <input type="text" class="form-control"
                                                   name="saglik[<?= $i ?>][ilac_adi]"
                                                   value="<?= htmlspecialchars($row['ilac_adi'] ?? '') ?>"
                                                   placeholder="Kullanılan ilaç"
                                                   maxlength="100"
                                                   onblur="normalizeText(this)">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Açıklama</label>
                                            <textarea class="form-control"
                                                      name="saglik[<?= $i ?>][aciklama]"
                                                      placeholder="Açıklama"
                                                      rows="1"
                                                      maxlength="500"
                                                      oninput="updateCharCounter(this); normalizeTextarea(this)"><?= htmlspecialchars($row['aciklama'] ?? '') ?></textarea>
                                            <small class="text-muted char-counter" id="aciklama-counter-<?= $i ?>"></small>
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.saglik-row').remove()" 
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
function addSaglik() {
    const container = document.getElementById('saglik-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'saglik-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Hastalık/Allerji Adı</label>
                <input type="text" class="form-control"
                       name="saglik[${index}][hastalik_adi]"
                       placeholder="Hastalık/Allerji adı"
                       maxlength="100"
                       onblur="normalizeText(this)">
            </div>
            <div class="col-md-4">
                <label class="form-label">Kullanılan İlaç</label>
                <input type="text" class="form-control"
                       name="saglik[${index}][ilac_adi]"
                       placeholder="Kullanılan ilaç"
                       maxlength="100"
                       onblur="normalizeText(this)">
            </div>
            <div class="col-md-3">
                <label class="form-label">Açıklama</label>
                <textarea class="form-control"
                          name="saglik[${index}][aciklama]"
                          placeholder="Açıklama"
                          rows="1"
                          maxlength="500"
                          oninput="updateCharCounter(this); normalizeTextarea(this)"></textarea>
                <small class="text-muted char-counter" id="aciklama-counter-${index}"></small>
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.saglik-row').remove()" 
                        class="btn btn-outline-danger btn-sm">
                    Sil
                </button>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
}

// Text normalization functions
function normalizeText(input) {
    // Get current value without aggressive normalization
    let value = input.value;

    // Only normalize multiple consecutive spaces/tabs/newlines to single space
    // This preserves single spaces during typing
    value = value.replace(/\s{2,}/g, ' ');

    // Trim only leading/trailing whitespace
    value = value.trim();

    // Remove potentially harmful characters but keep spaces
    value = value.replace(/[<>\"'&]/g, '');

    input.value = value;
}

function normalizeTextarea(textarea) {
    // Basic normalization for textarea - preserve line breaks and spaces
    let value = textarea.value;
    // Only clean up excessive whitespace sequences, preserve single spaces and line breaks
    value = value.replace(/[ \t]+/g, ' '); // Replace multiple spaces/tabs with single space
    // Don't trim leading/trailing whitespace in textarea to preserve formatting
    textarea.value = value;
}

function updateCharCounter(textarea) {
    const counterId = textarea.name.replace(/\[/g, '-').replace(/\]/g, '') + '-counter';
    const counter = document.getElementById(counterId);
    if (counter) {
        const remaining = textarea.maxLength - textarea.value.length;
        counter.textContent = remaining + ' karakter kaldı';
        if (remaining < 50) {
            counter.className = 'text-warning';
        } else if (remaining < 10) {
            counter.className = 'text-danger';
        } else {
            counter.className = 'text-muted';
        }
    }
}

// Initialize character counters for existing textareas
document.addEventListener('DOMContentLoaded', function() {
    const textareas = document.querySelectorAll('textarea[maxlength]');
    textareas.forEach(function(textarea) {
        updateCharCounter(textarea);
    });
});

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
render_full_page('Sağlık - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
