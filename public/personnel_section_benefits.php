<?php
/**
 * Personnel Benefits Section
 * Dedicated endpoint for editing personnel benefits (yan haklar)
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

// Normalization and validation helper functions
function normalizeBenefitField($value, $maxLength = 500) {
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

        // Capture old benefits data for logging
        $oldBenefitsData = $freeentryArr['yanhak_data'] ?? [];

        // Process benefits data
        if (isset($_POST['yanhak']) && is_array($_POST['yanhak'])) {
            $yanhak_data = [];
            foreach ($_POST['yanhak'] as $yanhak) {
                // Validate benefit name is not empty and meets minimum requirements
                $benefit_name = trim($yanhak['ad'] ?? '');
                if (!empty($benefit_name)) {
                    // Validate benefit name length
                    if (strlen($benefit_name) > 100) {
                        throw new Exception("Yan hak adı çok uzun. En fazla 100 karakter olabilir.");
                    }
                    if (strlen($benefit_name) < 2) {
                        throw new Exception("Yan hak adı çok kısa. En az 2 karakter olmalıdır.");
                    }

                    // Normalize benefit name
                    $normalized_name = normalizeBenefitField($benefit_name, 100);

                    // Process description if provided
                    $description = trim($yanhak['aciklama'] ?? '');
                    $normalized_description = '';
                    if (!empty($description)) {
                        // Validate description length
                        if (strlen($description) > 500) {
                            throw new Exception("Yan hak açıklaması çok uzun. En fazla 500 karakter olabilir.");
                        }
                        if (strlen($description) < 3) {
                            throw new Exception("Yan hak açıklaması çok kısa. En az 3 karakter olmalıdır.");
                        }
                        $normalized_description = normalizeBenefitField($description, 500);
                    }

                    $yanhak_data[] = [
                        'ad' => $normalized_name,
                        'aciklama' => $normalized_description
                    ];
                }
            }
            $freeentryArr['yanhak_data'] = $yanhak_data;
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new benefits data for logging
        $newBenefitsData = $freeentryArr['yanhak_data'] ?? [];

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
                'personnel_section_benefits.php',
                'personnel_benefits_form',
                $personnel_id,
                ['benefits' => $oldBenefitsData],
                ['benefits' => $newBenefitsData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_benefits.php: " . $logError->getMessage());
        }

        $success_message = "Yan haklar başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel benefits update error: " . $e->getMessage());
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
    $yanhak_data = $freeentryArr['yanhak_data'] ?? [];
    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
}

ob_start();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-light btn-sm">
                            <i class="fas fa-arrow-left me-2"></i>Bölümler
                        </a>
                        <h4 class="mb-0">Yan Haklar</h4>
                        <span class="text-light"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></span>
                    </div>
                </div>
                
                <div class="card-body">
                    <?php if ($success_message): ?>
                        <div class="alert alert-primary alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($success_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-dark alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($error_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post">
                        <div class="mb-4">
                            <h5 class="text-dark mb-3">Yan Haklar</h5>
                            <div id="yanhak-container">
                                <?php if ($yanhak_data): foreach($yanhak_data as $i=>$yh): ?>
                                <div class="yanhak-row row g-3 mb-3 p-3 border border-medium rounded">
                                    <div class="col-md-5">
                                        <label class="form-label text-dark">Hak Adı</label>
                                        <input type="text" class="form-control" name="yanhak[<?= $i ?>][ad]"
                                               value="<?= htmlspecialchars($yh['ad']) ?>" placeholder="Hak adı"
                                               required maxlength="100" data-field-type="benefit-name">
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label text-dark">Açıklama</label>
                                        <input type="text" class="form-control" name="yanhak[<?= $i ?>][aciklama]"
                                               value="<?= htmlspecialchars($yh['aciklama'] ?? '') ?>" placeholder="Açıklama"
                                               maxlength="500" data-field-type="benefit-description">
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <button type="button" onclick="this.closest('.yanhak-row').remove()" 
                                                class="btn btn-outline-danger w-100">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                            </div>
                            <button type="button" onclick="addYanhak()" class="btn btn-outline-primary">
                                <i class="fas fa-plus me-2"></i>Yan Hak Ekle
                            </button>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Kaydet
                            </button>
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-secondary">
                                <i class="fas fa-times me-2"></i>İptal
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function addYanhak() {
    const container = document.getElementById('yanhak-container');
    if (!container) return;
    
    const index = container.querySelectorAll('.yanhak-row').length;
    
    const newRow = document.createElement('div');
    newRow.className = 'yanhak-row row g-3 mb-3 p-3 border border-medium rounded';
    newRow.innerHTML = `
        <div class="col-md-5">
            <label class="form-label text-dark">Hak Adı</label>
            <input type="text" class="form-control" name="yanhak[${index}][ad]" placeholder="Hak adı"
                   required maxlength="100" data-field-type="benefit-name">
        </div>
        <div class="col-md-5">
            <label class="form-label text-dark">Açıklama</label>
            <input type="text" class="form-control" name="yanhak[${index}][aciklama]" placeholder="Açıklama"
                   maxlength="500" data-field-type="benefit-description">
        </div>
        <div class="col-md-2 d-flex align-items-end">
            <button type="button" onclick="this.closest('.yanhak-row').remove()" class="btn btn-outline-danger w-100">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    `;
    
    container.appendChild(newRow);
}

// Input validation and normalization functions for benefits
function normalizeBenefitInput(input) {
    // Get current value
    let value = input.value;

    // Only normalize if there are multiple consecutive spaces
    // This preserves single spaces during typing
    value = value.replace(/\s{2,}/g, ' '); // Replace 2 or more spaces with single space

    // Trim only leading/trailing whitespace
    value = value.trim();

    // Remove potentially harmful characters but keep Turkish characters and spaces
    value = value.replace(/[<>\"'&]/g, '');

    // Limit length based on field type
    const maxLength = input.getAttribute('maxlength');
    if (maxLength && value.length > maxLength) {
        value = value.substring(0, maxLength);
    }

    input.value = value;
}

function validateBenefitInput(input) {
    const value = input.value;
    const maxLength = input.getAttribute('maxlength');
    const fieldType = input.getAttribute('data-field-type');

    // Basic validation
    if (maxLength && value.length > maxLength) {
        showBenefitValidationError(input, `Bu alan en fazla ${maxLength} karakter olabilir.`);
        return false;
    }

    // Field-specific validation
    switch (fieldType) {
        case 'benefit-name':
            // Benefit names should not be empty and should have reasonable content
            if (!value || value.length < 2) {
                showBenefitValidationError(input, 'Hak adı en az 2 karakter olmalıdır.');
                return false;
            }
            break;
        case 'benefit-description':
            // Description is optional but should be reasonable if provided
            if (value && value.length < 3) {
                showBenefitValidationError(input, 'Açıklama en az 3 karakter olmalıdır.');
                return false;
            }
            break;
    }

    clearBenefitValidationError(input);
    return true;
}

function showBenefitValidationError(input, message) {
    // Remove existing error message
    clearBenefitValidationError(input);

    // Add error styling
    input.classList.add('is-invalid');

    // Create and show error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    input.parentNode.appendChild(errorDiv);
}

function clearBenefitValidationError(input) {
    input.classList.remove('is-invalid');
    const existingError = input.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
}

// Attach event listeners to existing inputs
document.addEventListener('DOMContentLoaded', function() {
    // Attach to all text inputs in benefits forms
    document.querySelectorAll('input[type="text"][data-field-type]').forEach(input => {
        input.addEventListener('input', function() {
            // Only validate on input, don't normalize to preserve typing experience
            validateBenefitInput(this);
        });

        input.addEventListener('blur', function() {
            // Only normalize on blur to preserve spaces during typing
            normalizeBenefitInput(this);
            validateBenefitInput(this);
        });
    });
});

// Re-attach listeners when new benefit rows are added
const originalAddYanhak = addYanhak;
addYanhak = function() {
    originalAddYanhak();
    // Attach listeners to newly created inputs
    setTimeout(() => {
        document.querySelectorAll('input[type="text"][data-field-type]').forEach(input => {
            if (!input.hasAttribute('data-listener-attached')) {
                input.setAttribute('data-listener-attached', 'true');
                input.addEventListener('input', function() {
                    // Only validate on input, don't normalize to preserve typing experience
                    validateBenefitInput(this);
                });
                input.addEventListener('blur', function() {
                    // Only normalize on blur to preserve spaces during typing
                    normalizeBenefitInput(this);
                    validateBenefitInput(this);
                });
            }
        });
    }, 100);
};
</script>

<?php
$content = ob_get_clean();
render_full_page('Yan Haklar - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
