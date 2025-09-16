<?php
/**
 * Personnel Certificates Section
 * Dedicated endpoint for editing personnel certificates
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

        // Capture old certificates data for logging
        $oldCertificatesData = $freeentryArr['sertifikalar'] ?? [];

        // Process certificates data
        if (isset($_POST['sertifika']) && is_array($_POST['sertifika'])) {
            $sertifikalar = [];
            foreach ($_POST['sertifika'] as $sertifika) {
                if (!empty($sertifika['ad']) && !empty($sertifika['kurum'])) {
                    $sertifikalar[] = [
                        'ad' => trim($sertifika['ad']),
                        'kurum' => trim($sertifika['kurum']),
                        'verilis_tarihi' => $sertifika['verilis_tarihi'] ?: null,
                        'bitis_tarihi' => $sertifika['bitis_tarihi'] ?: null
                    ];
                }
            }
            $freeentryArr['sertifikalar'] = $sertifikalar;
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new certificates data for logging
        $newCertificatesData = $freeentryArr['sertifikalar'] ?? [];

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
                'personnel_section_certificates.php',
                'personnel_certificates_form',
                $personnel_id,
                ['certificates' => $oldCertificatesData],
                ['certificates' => $newCertificatesData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_certificates.php: " . $logError->getMessage());
        }

        $success_message = "Sertifika bilgileri güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme hatası: " . $e->getMessage();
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
    $sertifikalar = $freeentryArr['sertifikalar'] ?? [];
    
} catch (Exception $e) {
    $error_message = "Veri yükleme hatası.";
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
                            <h4 class="mb-1">Sertifikalar</h4>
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
                                <h5 class="mb-0">Sertifika Bilgileri</h5>
                                <button type="button" onclick="addSertifika()" class="btn btn-primary btn-sm">
                                    Yeni Sertifika Ekle
                                </button>
                            </div>
                            
                            <div id="sertifika-container">
                                <?php if ($sertifikalar): foreach($sertifikalar as $i=>$row): ?>
                                <div class="sertifika-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Sertifika Adı</label>
                                            <input type="text" class="form-control"
                                                   name="sertifika[<?= $i ?>][ad]"
                                                   value="<?= htmlspecialchars($row['ad']) ?>"
                                                   placeholder="Sertifika adı"
                                                   maxlength="150"
                                                   oninput="this.value = this.value.trimStart()"
                                                   required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Kurum</label>
                                            <input type="text" class="form-control"
                                                   name="sertifika[<?= $i ?>][kurum]"
                                                   value="<?= htmlspecialchars($row['kurum']) ?>"
                                                   placeholder="Veren kurum"
                                                   maxlength="150"
                                                   oninput="this.value = this.value.trimStart()"
                                                   required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Veriliş Tarihi</label>
                                            <input type="date" class="form-control" 
                                                   name="sertifika[<?= $i ?>][verilis_tarihi]" 
                                                   value="<?= htmlspecialchars($row['verilis_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label">Bitiş Tarihi</label>
                                            <input type="date" class="form-control" 
                                                   name="sertifika[<?= $i ?>][bitis_tarihi]" 
                                                   value="<?= htmlspecialchars($row['bitis_tarihi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.sertifika-row').remove()" 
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
function addSertifika() {
    const container = document.getElementById('sertifika-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'sertifika-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Sertifika Adı</label>
                <input type="text" class="form-control"
                       name="sertifika[${index}][ad]"
                       placeholder="Sertifika adı"
                       maxlength="150"
                       oninput="this.value = this.value.trimStart()"
                       required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Kurum</label>
                <input type="text" class="form-control"
                       name="sertifika[${index}][kurum]"
                       placeholder="Veren kurum"
                       maxlength="150"
                       oninput="this.value = this.value.trimStart()"
                       required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Veriliş Tarihi</label>
                <input type="date" class="form-control" 
                       name="sertifika[${index}][verilis_tarihi]">
            </div>
            <div class="col-md-5">
                <label class="form-label">Bitiş Tarihi</label>
                <input type="date" class="form-control" 
                       name="sertifika[${index}][bitis_tarihi]">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.sertifika-row').remove()" 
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
render_full_page('Sertifikalar - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
