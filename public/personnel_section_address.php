<?php
/**
 * Personnel Address Section
 * Dedicated endpoint for editing personnel address information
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

// Personnel ID already defined above

$success_message = '';
$error_message = '';

// Normalization and validation helper functions
function normalizeAddressField($value, $maxLength = 255) {
    // Trim whitespace and normalize internal spaces
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);

    // Remove potentially harmful characters but keep Turkish characters
    $value = filter_var($value, FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);
    $value = preg_replace('/[<>"\'&]/', '', $value);

    // Limit length
    if (strlen($value) > $maxLength) {
        $value = substr($value, 0, $maxLength);
    }

    return $value;
}

function normalizePostalCode($value) {
    // Trim and remove non-numeric characters except spaces and hyphens
    $value = trim($value);
    $value = preg_replace('/[^\d\s\-]/', '', $value);

    // Limit to 20 characters
    if (strlen($value) > 20) {
        $value = substr($value, 0, 20);
    }

    return $value;
}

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

        // Capture old address data for logging
        $oldAddressesStmt = $pdo->prepare("SELECT * FROM adres WHERE personelid = ? ORDER BY adres_tipi");
        $oldAddressesStmt->execute([$personnel_id]);
        $oldAddresses = $oldAddressesStmt->fetchAll(PDO::FETCH_ASSOC);

        // Process address data
        if (isset($_POST['adres']) && is_array($_POST['adres'])) {
            // First, delete existing addresses for this personnel
            $delete_stmt = $pdo->prepare("DELETE FROM adres WHERE personelid = ?");
            $delete_stmt->execute([$personnel_id]);

            // Insert new address data
            foreach ($_POST['adres'] as $adres) {
                // Validate and sanitize required fields
                $adres_tipi = trim($adres['adres_tipi'] ?? '');
                $sehir = trim($adres['sehir'] ?? '');
                $ilce = trim($adres['ilce'] ?? '');

                // Validate required fields are not empty
                if (empty($adres_tipi) || empty($sehir) || empty($ilce)) {
                    continue; // Skip invalid address entries
                }

                // Validate field lengths
                if (strlen($adres_tipi) > 50 || strlen($sehir) > 100 || strlen($ilce) > 100) {
                    throw new Exception("Adres alanlarından bazıları çok uzun.");
                }

                // Sanitize and validate all text fields
                $ulke = !empty($adres['ulke']) ? normalizeAddressField($adres['ulke'], 100) : '';
                $mahalle = !empty($adres['mahalle']) ? normalizeAddressField($adres['mahalle'], 100) : '';
                $cadde_sokak = !empty($adres['cadde_sokak']) ? normalizeAddressField($adres['cadde_sokak'], 255) : '';
                $bina_no = !empty($adres['bina_no']) ? normalizeAddressField($adres['bina_no'], 20) : '';
                $daire_no = !empty($adres['daire_no']) ? normalizeAddressField($adres['daire_no'], 20) : '';
                $posta_kodu = !empty($adres['posta_kodu']) ? normalizePostalCode($adres['posta_kodu']) : '';

                $insert_stmt = $pdo->prepare("
                    INSERT INTO adres (personelid, adres_tipi, ulke, mahalle, sehir, ilce, posta_kodu, freeentry)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $freeentry_data = [
                    'cadde_sokak' => $cadde_sokak,
                    'bina_no' => $bina_no,
                    'daire_no' => $daire_no,
                    'updated_by' => $_SESSION['employee_id'],
                    'updated_via' => 'web_interface',
                    'last_update' => date('Y-m-d H:i:s')
                ];

                $insert_stmt->execute([
                    $personnel_id,
                    $adres_tipi,
                    $ulke,
                    $mahalle,
                    $sehir,
                    $ilce,
                    $posta_kodu,
                    json_encode($freeentry_data, JSON_UNESCAPED_UNICODE)
                ]);
            }
        }

        // Prepare new addresses data for logging
        $newAddressesStmt = $pdo->prepare("SELECT * FROM adres WHERE personelid = ? ORDER BY adres_tipi");
        $newAddressesStmt->execute([$personnel_id]);
        $newAddresses = $newAddressesStmt->fetchAll(PDO::FETCH_ASSOC);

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
                'personnel_section_address.php',
                'personnel_address_form',
                $personnel_id,
                ['addresses' => $oldAddresses],
                ['addresses' => $newAddresses],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_address.php: " . $logError->getMessage());
        }

        $success_message = "Adres bilgileri başarıyla güncellendi.";

    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel address update error: " . $e->getMessage());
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
    
    // Load address data from adres table
    $adres_stmt = $pdo->prepare("SELECT * FROM adres WHERE personelid = ?");
    $adres_stmt->execute([$personnel_id]);
    $adres_data = $adres_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
}

ob_start();
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-primary">
                <div class="card-header">
                    <div class="d-flex align-items-center">
                        <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-light btn-sm me-3">
                            <i class="fas fa-arrow-left"></i>
                        </a>
                        <div>
                            <h1 class="h3 mb-1">Adres</h1>
                            <p class="mb-0"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="card-body">
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-primary alert-dismissible" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?= htmlspecialchars($success_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-dark alert-dismissible" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?= htmlspecialchars($error_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post">
                        <div class="row">
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h3 class="h5 mb-0">Adres Bilgileri</h3>
                                    <button type="button" class="btn btn-primary btn-sm" onclick="addAdres()">
                                        <i class="fas fa-plus me-2"></i>Adres Ekle
                                    </button>
                                </div>
                                
                                <div id="adres-container">
                                    <?php if ($adres_data): foreach($adres_data as $i=>$row): ?>
                                    <?php $row_fe = json_decode($row['freeentry'] ?? '{}', true) ?: []; ?>
                                    <div class="adres-row card border-primary mb-3">
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Adres Tipi <span class="text-primary">*</span></label>
                                                    <select name="adres[<?= $i ?>][adres_tipi]" class="form-select" required>
                                                        <option value="">Adres Tipi Seçin</option>
                                                        <option value="İkametgah" <?= ($row['adres_tipi'] === 'İkametgah') ? 'selected' : '' ?>>İkametgah</option>
                                                        <option value="İş Adresi" <?= ($row['adres_tipi'] === 'İş Adresi') ? 'selected' : '' ?>>İş Adresi</option>
                                                        <option value="Geçici Adres" <?= ($row['adres_tipi'] === 'Geçici Adres') ? 'selected' : '' ?>>Geçici Adres</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Ülke</label>
                                                    <input type="text" name="adres[<?= $i ?>][ulke]" value="<?= htmlspecialchars($row['ulke'] ?? '') ?>" class="form-control" placeholder="Ülke" maxlength="100" data-field-type="country">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Mahalle</label>
                                                    <input type="text" name="adres[<?= $i ?>][mahalle]" value="<?= htmlspecialchars($row['mahalle'] ?? '') ?>" class="form-control" placeholder="Mahalle" maxlength="100" data-field-type="neighborhood">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Cadde/Sokak</label>
                                                    <input type="text" name="adres[<?= $i ?>][cadde_sokak]" value="<?= htmlspecialchars($row_fe['cadde_sokak'] ?? '') ?>" class="form-control" placeholder="Cadde/Sokak" maxlength="255" data-field-type="street">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Bina No</label>
                                                    <input type="text" name="adres[<?= $i ?>][bina_no]" value="<?= htmlspecialchars($row_fe['bina_no'] ?? '') ?>" class="form-control" placeholder="Bina No" maxlength="20" data-field-type="building">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Daire No</label>
                                                    <input type="text" name="adres[<?= $i ?>][daire_no]" value="<?= htmlspecialchars($row_fe['daire_no'] ?? '') ?>" class="form-control" placeholder="Daire No" maxlength="20" data-field-type="apartment">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Şehir <span class="text-primary">*</span></label>
                                                    <input type="text" name="adres[<?= $i ?>][sehir]" value="<?= htmlspecialchars($row['sehir'] ?? '') ?>" class="form-control" placeholder="Şehir" required maxlength="100" data-field-type="city">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">İlçe <span class="text-primary">*</span></label>
                                                    <input type="text" name="adres[<?= $i ?>][ilce]" value="<?= htmlspecialchars($row['ilce'] ?? '') ?>" class="form-control" placeholder="İlçe" required maxlength="100" data-field-type="district">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold">Posta Kodu</label>
                                                    <input type="text" name="adres[<?= $i ?>][posta_kodu]" value="<?= htmlspecialchars($row['posta_kodu'] ?? '') ?>" class="form-control" placeholder="Posta Kodu" maxlength="20" data-field-type="postal">
                                                </div>
                                                <div class="col-12 text-end">
                                                    <button type="button" onclick="this.closest('.adres-row').remove()" class="btn btn-secondary btn-sm">
                                                        <i class="fas fa-trash me-2"></i>Sil
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-secondary">
                                <i class="fas fa-times me-2"></i>İptal
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Kaydet
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const addressTypes = ['İkametgah', 'İş Adresi', 'Geçici Adres'];
const addressFields = [
    {name: 'adres_tipi', type: 'select', required: true, options: addressTypes},
    {name: 'ulke', type: 'text', placeholder: 'Ülke', maxlength: 100, fieldType: 'country'},
    {name: 'mahalle', type: 'text', placeholder: 'Mahalle', maxlength: 100, fieldType: 'neighborhood'},
    {name: 'cadde_sokak', type: 'text', placeholder: 'Cadde/Sokak', maxlength: 255, fieldType: 'street'},
    {name: 'bina_no', type: 'text', placeholder: 'Bina No', maxlength: 20, fieldType: 'building'},
    {name: 'daire_no', type: 'text', placeholder: 'Daire No', maxlength: 20, fieldType: 'apartment'},
    {name: 'sehir', type: 'text', placeholder: 'Şehir', required: true, maxlength: 100, fieldType: 'city'},
    {name: 'ilce', type: 'text', placeholder: 'İlçe', required: true, maxlength: 100, fieldType: 'district'},
    {name: 'posta_kodu', type: 'text', placeholder: 'Posta Kodu', maxlength: 20, fieldType: 'postal'}
];

function addAdres() {
    const container = document.getElementById('adres-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'adres-row card border-primary mb-3';
    
    const fieldsHTML = addressFields.map(field => {
        if (field.type === 'select') {
            const options = field.options.map(opt =>
                `<option value="${opt}" ${opt === 'İkametgah' ? 'selected' : ''}>${opt}</option>`
            ).join('');
            return `
                <div class="col-md-6">
                    <label class="form-label fw-bold">${field.placeholder || field.name.replace('_', ' ').toUpperCase()} ${field.required ? '<span class="text-primary">*</span>' : ''}</label>
                    <select name="adres[${index}][${field.name}]" class="form-select" ${field.required ? 'required' : ''}>
                        <option value="">${field.placeholder || 'Seçin'}</option>
                        ${options}
                    </select>
                </div>
            `;
        }
        return `
            <div class="col-md-6">
                <label class="form-label fw-bold">${field.placeholder || field.name.replace('_', ' ').toUpperCase()} ${field.required ? '<span class="text-primary">*</span>' : ''}</label>
                <input type="${field.type}" name="adres[${index}][${field.name}]" class="form-control" placeholder="${field.placeholder}" ${field.required ? 'required' : ''} ${field.maxlength ? `maxlength="${field.maxlength}"` : ''} ${field.fieldType ? `data-field-type="${field.fieldType}"` : ''}>
            </div>
        `;
    }).join('');
    
    newRow.innerHTML = `
        <div class="card-body">
            <div class="row g-3">
                ${fieldsHTML}
                <div class="col-12 text-end">
                    <button type="button" onclick="this.closest('.adres-row').remove()" class="btn btn-secondary btn-sm">
                        <i class="fas fa-trash me-2"></i>Sil
                    </button>
                </div>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
}

// Input validation and normalization functions
function normalizeTextInput(input) {
    // Trim whitespace and normalize internal spaces
    let value = input.value.trim();
    value = value.replace(/\s+/g, ' '); // Replace multiple spaces with single space

    // Remove potentially harmful characters but keep Turkish characters
    value = value.replace(/[<>\"'&]/g, '');

    // Limit length based on field type
    const maxLength = input.getAttribute('maxlength');
    if (maxLength && value.length > maxLength) {
        value = value.substring(0, maxLength);
    }

    input.value = value;
}

function validateTextInput(input) {
    const value = input.value;
    const maxLength = input.getAttribute('maxlength');
    const fieldType = input.getAttribute('data-field-type');

    // Basic validation
    if (maxLength && value.length > maxLength) {
        showValidationError(input, `Bu alan en fazla ${maxLength} karakter olabilir.`);
        return false;
    }

    // Field-specific validation
    switch (fieldType) {
        case 'building':
        case 'apartment':
            // Allow numbers, letters, and common building/apartment symbols
            if (!/^[\w\s\-\/\.]*$/.test(value)) {
                showValidationError(input, 'Geçersiz karakterler. Sadece harf, rakam, tire, slash ve nokta kullanabilirsiniz.');
                return false;
            }
            break;
        case 'postal':
            // Allow postal code format (numbers, spaces, hyphens)
            if (value && !/^[\d\s\-]*$/.test(value)) {
                showValidationError(input, 'Posta kodu sadece rakam, boşluk ve tire içerebilir.');
                return false;
            }
            break;
    }

    clearValidationError(input);
    return true;
}

function showValidationError(input, message) {
    // Remove existing error message
    clearValidationError(input);

    // Add error styling
    input.classList.add('is-invalid');

    // Create and show error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    input.parentNode.appendChild(errorDiv);
}

function clearValidationError(input) {
    input.classList.remove('is-invalid');
    const existingError = input.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
}

// Attach event listeners to existing inputs
document.addEventListener('DOMContentLoaded', function() {
    // Attach to all text inputs in address forms
    document.querySelectorAll('input[type="text"][data-field-type]').forEach(input => {
        input.addEventListener('input', function() {
            normalizeTextInput(this);
            validateTextInput(this);
        });

        input.addEventListener('blur', function() {
            normalizeTextInput(this);
            validateTextInput(this);
        });
    });
});

// Re-attach listeners when new address rows are added
const originalAddAdres = addAdres;
addAdres = function() {
    originalAddAdres();
    // Attach listeners to newly created inputs
    setTimeout(() => {
        document.querySelectorAll('input[type="text"][data-field-type]').forEach(input => {
            if (!input.hasAttribute('data-listener-attached')) {
                input.setAttribute('data-listener-attached', 'true');
                input.addEventListener('input', function() {
                    normalizeTextInput(this);
                    validateTextInput(this);
                });
                input.addEventListener('blur', function() {
                    normalizeTextInput(this);
                    validateTextInput(this);
                });
            }
        });
    }, 100);
};
</script>

<?php
$content = ob_get_clean();
render_full_page('Adres - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container-fluid');
?>
