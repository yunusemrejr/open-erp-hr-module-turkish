<?php
/**
 * Personnel Notes Section
 * Dedicated endpoint for editing personnel notes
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

        // Capture old notes data for logging
        $oldNotesData = $freeentryArr['notlar'] ?? [];

        // Process notes data
        if (isset($_POST['notlar']) && is_array($_POST['notlar'])) {
            $notlar = [];
            foreach ($_POST['notlar'] as $not) {
                if (!empty($not['not_metni'])) {
                    $notlar[] = [
                        'not_metni' => trim($not['not_metni']),
                        'not_tipi' => trim($not['not_tipi'] ?? ''),
                        'onem_derecesi' => trim($not['onem_derecesi'] ?? ''),
                        'tarih' => $not['tarih'] ?: null,
                        'kategori' => trim($not['kategori'] ?? '')
                    ];
                }
            }
            $freeentryArr['notlar'] = $notlar;
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new notes data for logging
        $newNotesData = $freeentryArr['notlar'] ?? [];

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
                'personnel_section_notes.php',
                'personnel_notes_form',
                $personnel_id,
                ['notes' => $oldNotesData],
                ['notes' => $newNotesData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_notes.php: " . $logError->getMessage());
        }

        $success_message = "Notlar başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel notes update error: " . $e->getMessage());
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
    $notlar = $freeentryArr['notlar'] ?? [];
    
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
                            <h4 class="mb-1">Personel Notları</h4>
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
                                <h5 class="mb-0">Personel Notları</h5>
                                <button type="button" onclick="addNot()" class="btn btn-primary btn-sm">
                                    Yeni Not Ekle
                                </button>
                            </div>
                            
                            <div id="not-container">
                                <?php if ($notlar): foreach($notlar as $i=>$row): ?>
                                <div class="not-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Not Metni</label>
                                            <textarea class="form-control"
                                                      name="notlar[<?= $i ?>][not_metni]"
                                                      rows="3"
                                                      placeholder="Not içeriği"
                                                      maxlength="1000"
                                                      oninput="updateCharCounter(this); normalizeTextarea(this)"
                                                      required><?= htmlspecialchars($row['not_metni']) ?></textarea>
                                            <small class="text-muted char-counter" id="not_metni-counter-<?= $i ?>"></small>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Not Tipi</label>
                                            <select class="form-select" name="notlar[<?= $i ?>][not_tipi]">
                                                <option value="">Tip Seçin</option>
                                                <option value="Genel" <?= ($row['not_tipi'] === 'Genel') ? 'selected' : '' ?>>Genel</option>
                                                <option value="Performans" <?= ($row['not_tipi'] === 'Performans') ? 'selected' : '' ?>>Performans</option>
                                                <option value="Hatırlatma" <?= ($row['not_tipi'] === 'Hatırlatma') ? 'selected' : '' ?>>Hatırlatma</option>
                                                <option value="Önemli" <?= ($row['not_tipi'] === 'Önemli') ? 'selected' : '' ?>>Önemli</option>
                                                <option value="Uyarı" <?= ($row['not_tipi'] === 'Uyarı') ? 'selected' : '' ?>>Uyarı</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Önem Derecesi</label>
                                            <select class="form-select" name="notlar[<?= $i ?>][onem_derecesi]">
                                                <option value="">Derece Seçin</option>
                                                <option value="Düşük" <?= ($row['onem_derecesi'] === 'Düşük') ? 'selected' : '' ?>>Düşük</option>
                                                <option value="Normal" <?= ($row['onem_derecesi'] === 'Normal') ? 'selected' : '' ?>>Normal</option>
                                                <option value="Yüksek" <?= ($row['onem_derecesi'] === 'Yüksek') ? 'selected' : '' ?>>Yüksek</option>
                                                <option value="Kritik" <?= ($row['onem_derecesi'] === 'Kritik') ? 'selected' : '' ?>>Kritik</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Tarih</label>
                                            <input type="date" class="form-control" 
                                                   name="notlar[<?= $i ?>][tarih]" 
                                                   value="<?= htmlspecialchars($row['tarih'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Kategori</label>
                                            <input type="text" class="form-control"
                                                   name="notlar[<?= $i ?>][kategori]"
                                                   value="<?= htmlspecialchars($row['kategori'] ?? '') ?>"
                                                   placeholder="örn: İK, Yönetim, Teknik"
                                                   maxlength="50"
                                                   oninput="normalizeText(this)">
                                        </div>
                                        <div class="col-md-4 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.not-row').remove()" 
                                                    class="btn btn-outline-danger btn-sm">
                                                Sil
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                                
                                <?php if (empty($notlar)): ?>
                                <!-- Default empty note card when no notes exist -->
                                <div class="not-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Not Metni</label>
                                            <textarea class="form-control"
                                                      name="notlar[0][not_metni]"
                                                      rows="3"
                                                      placeholder="Not içeriği"
                                                      maxlength="1000"
                                                      oninput="updateCharCounter(this); normalizeTextarea(this)"
                                                      required></textarea>
                                            <small class="text-muted char-counter" id="not_metni-counter-0"></small>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Not Tipi</label>
                                            <select class="form-select" name="notlar[0][not_tipi]">
                                                <option value="">Tip Seçin</option>
                                                <option value="Genel">Genel</option>
                                                <option value="Performans">Performans</option>
                                                <option value="Hatırlatma">Hatırlatma</option>
                                                <option value="Önemli">Önemli</option>
                                                <option value="Uyarı">Uyarı</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Önem Derecesi</label>
                                            <select class="form-select" name="notlar[0][onem_derecesi]">
                                                <option value="">Derece Seçin</option>
                                                <option value="Düşük">Düşük</option>
                                                <option value="Normal">Normal</option>
                                                <option value="Yüksek">Yüksek</option>
                                                <option value="Kritik">Kritik</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Tarih</label>
                                            <input type="date" class="form-control" 
                                                   name="notlar[0][tarih]">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Kategori</label>
                                            <input type="text" class="form-control"
                                                   name="notlar[0][kategori]"
                                                   placeholder="örn: İK, Yönetim, Teknik"
                                                   maxlength="50"
                                                   oninput="normalizeText(this)">
                                        </div>
                                        <div class="col-md-4 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.not-row').remove()" 
                                                    class="btn btn-outline-danger btn-sm">
                                                Sil
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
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
// Text normalization and character counting functions
function normalizeText(input) {
    // Basic normalization - only remove excessive whitespace, preserve spaces
    let value = input.value;
    // Only replace multiple consecutive spaces/tabs/newlines with single space
    value = value.replace(/[ \t\r\n]+/g, ' ');
    // Remove leading/trailing whitespace only if it's excessive
    value = value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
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
        if (remaining < 100) {
            counter.className = 'text-warning';
        } else if (remaining < 50) {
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

function addNot() {
    const container = document.getElementById('not-container');
    const index = container.querySelectorAll('.not-row').length;
    
    const newRow = document.createElement('div');
    newRow.className = 'not-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Not Metni</label>
                <textarea class="form-control"
                          name="notlar[${index}][not_metni]"
                          rows="3"
                          placeholder="Not içeriği"
                          maxlength="1000"
                          oninput="updateCharCounter(this); normalizeTextarea(this)"
                          required></textarea>
                <small class="text-muted char-counter" id="not_metni-counter-${index}"></small>
            </div>
            <div class="col-md-3">
                <label class="form-label">Not Tipi</label>
                <select class="form-select" name="notlar[${index}][not_tipi]">
                    <option value="">Tip Seçin</option>
                    <option value="Genel">Genel</option>
                    <option value="Performans">Performans</option>
                    <option value="Hatırlatma">Hatırlatma</option>
                    <option value="Önemli">Önemli</option>
                    <option value="Uyarı">Uyarı</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Önem Derecesi</label>
                <select class="form-select" name="notlar[${index}][onem_derecesi]">
                    <option value="">Derece Seçin</option>
                    <option value="Düşük">Düşük</option>
                    <option value="Normal">Normal</option>
                    <option value="Yüksek">Yüksek</option>
                    <option value="Kritik">Kritik</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Tarih</label>
                <input type="date" class="form-control" 
                       name="notlar[${index}][tarih]">
            </div>
            <div class="col-md-4">
                <label class="form-label">Kategori</label>
                <input type="text" class="form-control"
                       name="notlar[${index}][kategori]"
                       placeholder="örn: İK, Yönetim, Teknik"
                       maxlength="50"
                       oninput="normalizeText(this)">
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="button" onclick="this.closest('.not-row').remove()" 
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
render_full_page('Personel Notları - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
