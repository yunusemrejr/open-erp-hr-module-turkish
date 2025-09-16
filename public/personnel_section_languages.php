<?php
/**
 * Personnel Languages Section
 * Dedicated endpoint for editing personnel language skills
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
        
        // Start transaction for data integrity
        $pdo->beginTransaction();

        // Get existing data
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$personnel) {
            header('Location: personnel_list.php');
            exit;
        }

        // Capture old language data for logging
        $oldStmt = $pdo->prepare("SELECT * FROM dil WHERE personelid = ? ORDER BY dilid ASC");
        $oldStmt->execute([$personnel_id]);
        $oldLanguageData = $oldStmt->fetchAll(PDO::FETCH_ASSOC);

        // Delete all existing dil records for this personnel
        $stmt = $pdo->prepare("DELETE FROM dil WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        
        // Process language data
        if (isset($_POST['dil']) && is_array($_POST['dil'])) {
            $stmt = $pdo->prepare("INSERT INTO dil (personelid, dil, seviye, freeentry) VALUES (?, ?, ?, ?)");
            
            foreach ($_POST['dil'] as $dil) {
                if (!empty($dil['dil_adi']) && !empty($dil['seviye'])) {
                    // Prepare freeentry data
                    $freeentry_data = [
                        'sertifika' => trim($dil['sertifika'] ?? ''),
                        'updated_by' => $_SESSION['employee_id'],
                        'updated_via' => 'web_interface',
                        'last_update' => date('Y-m-d H:i:s')
                    ];
                    
                    $stmt->execute([
                        $personnel_id,
                        trim($dil['dil_adi']),
                        trim($dil['seviye']),
                        json_encode($freeentry_data)
                    ]);
                }
            }
        }
        
        // Commit transaction
        $pdo->commit();

        // Get new language data for logging
        $newStmt = $pdo->prepare("SELECT * FROM dil WHERE personelid = ? ORDER BY dilid ASC");
        $newStmt->execute([$personnel_id]);
        $newLanguageData = $newStmt->fetchAll(PDO::FETCH_ASSOC);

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
                'personnel_section_languages.php',
                'personnel_languages_form',
                $personnel_id,
                ['languages' => $oldLanguageData],
                ['languages' => $newLanguageData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_languages.php: " . $logError->getMessage());
        }

        $success_message = "Dil bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        // Rollback transaction on error
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel languages update error: " . $e->getMessage());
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
    
    // Load existing dil data from dil table
    $stmt = $pdo->prepare("SELECT * FROM dil WHERE personelid = ? ORDER BY dilid ASC");
    $stmt->execute([$personnel_id]);
    $dil_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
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
                            <h4 class="mb-1">Dil Bilgileri</h4>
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
                                <h5 class="mb-0">Dil Kayıtları</h5>
                                <button type="button" onclick="addDil()" class="btn btn-primary btn-sm">
                                    Yeni Dil Ekle
                                </button>
                            </div>
                            
                            <div id="dil-container">
                                <?php if ($dil_data): foreach($dil_data as $i=>$row): ?>
                                <?php $freeentry = json_decode($row['freeentry'] ?? '{}', true) ?: []; ?>
                                <div class="dil-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Dil Adı</label>
                                            <input type="text" class="form-control"
                                                   name="dil[<?= $i ?>][dil_adi]"
                                                   value="<?= htmlspecialchars($row['dil']) ?>"
                                                   placeholder="Dil Adı"
                                                   maxlength="50"
                                                   oninput="normalizeText(this)"
                                                   required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Seviye</label>
                                            <select class="form-select" 
                                                    name="dil[<?= $i ?>][seviye]" required>
                                                <option value="">Seviye Seçin</option>
                                                <option value="Başlangıç" <?= ($row['seviye'] === 'Başlangıç') ? 'selected' : '' ?>>Başlangıç</option>
                                                <option value="Orta" <?= ($row['seviye'] === 'Orta') ? 'selected' : '' ?>>Orta</option>
                                                <option value="İyi" <?= ($row['seviye'] === 'İyi') ? 'selected' : '' ?>>İyi</option>
                                                <option value="Çok İyi" <?= ($row['seviye'] === 'Çok İyi') ? 'selected' : '' ?>>Çok İyi</option>
                                                <option value="İleri" <?= ($row['seviye'] === 'İleri') ? 'selected' : '' ?>>İleri</option>
                                                <option value="Anadil" <?= ($row['seviye'] === 'Anadil') ? 'selected' : '' ?>>Anadil</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Sertifika</label>
                                            <input type="text" class="form-control"
                                                   name="dil[<?= $i ?>][sertifika]"
                                                   value="<?= htmlspecialchars($freeentry['sertifika'] ?? '') ?>"
                                                   placeholder="Sertifika (Varsa)"
                                                   maxlength="100"
                                                   oninput="normalizeText(this)">
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.dil-row').remove()" 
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
function addDil() {
    const container = document.getElementById('dil-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'dil-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Dil Adı</label>
                <input type="text" class="form-control"
                       name="dil[${index}][dil_adi]"
                       placeholder="Dil Adı"
                       maxlength="50"
                       oninput="normalizeText(this)"
                       required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Seviye</label>
                <select class="form-select" 
                        name="dil[${index}][seviye]" required>
                    <option value="">Seviye Seçin</option>
                    <option value="Başlangıç">Başlangıç</option>
                    <option value="Orta">Orta</option>
                    <option value="İyi">İyi</option>
                    <option value="Çok İyi">Çok İyi</option>
                    <option value="İleri">İleri</option>
                    <option value="Anadil">Anadil</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Sertifika</label>
                <input type="text" class="form-control"
                       name="dil[${index}][sertifika]"
                       placeholder="Sertifika (Varsa)"
                       maxlength="100"
                       oninput="normalizeText(this)">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.dil-row').remove()" 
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
    // Basic normalization - only remove excessive whitespace, preserve spaces
    let value = input.value;
    // Only replace multiple consecutive spaces/tabs/newlines with single space
    value = value.replace(/[ \t\r\n]+/g, ' ');
    // Remove leading/trailing whitespace only if it's excessive
    value = value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
    input.value = value;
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
render_full_page('Dil Bilgileri - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
