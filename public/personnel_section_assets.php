<?php
/**
 * Personnel Assets Section
 * Dedicated endpoint for editing personnel asset assignments (zimmet)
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

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF token
        if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("Invalid CSRF token");
        }

        $pdo = DatabaseManager::getInstance()->getConnection();
        
        // Start transaction for data integrity
        $pdo->beginTransaction();
        
        // Get existing data
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$personnel) {
            throw new Exception("Personnel not found");
        }
        
        // Process zimmet data
        if (isset($_POST['zimmet']) && is_array($_POST['zimmet'])) {
            // Filter out empty rows and validate data
            $valid_zimmet = [];
            foreach ($_POST['zimmet'] as $index => $zimmet) {
                
                // Sanitize inputs
                $demirbasid_raw = trim($zimmet['demirbasid'] ?? '');
                $zimmet_tarihi_raw = trim($zimmet['zimmet_tarihi'] ?? '');
                $iade_tarihi_raw = trim($zimmet['iade_tarihi'] ?? '');

                // Validate demirbasid: must be set, not empty, and numeric (including 0)
                $demirbasid = is_numeric($demirbasid_raw) ? (int)$demirbasid_raw : null;
                $demirbasid_valid = $demirbasid !== null && $demirbasid_raw !== '';
                $zimmet_tarihi_valid = !empty($zimmet_tarihi_raw);

                // Additional validation: ensure demirbas exists in database
                if ($demirbasid_valid) {
                    $demirbas_check = $pdo->prepare("SELECT COUNT(*) FROM demirbas WHERE demirbasid = ?");
                    $demirbas_check->execute([$demirbasid]);
                    $demirbas_exists = $demirbas_check->fetchColumn() > 0;
                    $demirbasid_valid = $demirbasid_valid && $demirbas_exists;
                }

                if ($demirbasid_valid && $zimmet_tarihi_valid) {
                    // Validate dates
                    $zimmet_tarihi = date('Y-m-d', strtotime($zimmet_tarihi_raw));
                    $iade_tarihi = !empty($iade_tarihi_raw) ? date('Y-m-d', strtotime($iade_tarihi_raw)) : null;

                    // Ensure iade_tarihi is after zimmet_tarihi if both are provided
                    if ($iade_tarihi && $zimmet_tarihi && $iade_tarihi <= $zimmet_tarihi) {
                        $iade_tarihi = null; // Reset invalid iade_tarihi
                    }

                    $valid_zimmet[] = [
                        'demirbasid' => $demirbasid,
                        'zimmet_tarihi' => $zimmet_tarihi,
                        'iade_tarihi' => $iade_tarihi
                    ];
                }
            }
            

            
            // Backup existing zimmet records before deletion
            $backup_stmt = $pdo->prepare("SELECT * FROM zimmet WHERE personelid = ?");
            $backup_stmt->execute([$personnel_id]);
            $backup_data = $backup_stmt->fetchAll(PDO::FETCH_ASSOC);

            // Delete all existing zimmet records for this personnel
            $delete_stmt = $pdo->prepare("DELETE FROM zimmet WHERE personelid = ?");
            $delete_stmt->execute([$personnel_id]);

            // Insert new zimmet records
            $insert_success = true;
            if (!empty($valid_zimmet)) {
                $freeentry = json_encode([
                    'kaynak' => 'personnel_section_assets',
                    'updated_by' => $_SESSION['employee_id'] ?? null,
                    'updated_at' => date('Y-m-d H:i:s')
                ], JSON_UNESCAPED_UNICODE);

                $insert_stmt = $pdo->prepare("INSERT INTO zimmet (personelid, demirbasid, zimmet_tarihi, iade_tarihi, freeentry) VALUES (?, ?, ?, ?, ?)");

                foreach ($valid_zimmet as $zimmet) {
                    try {
                        $result = $insert_stmt->execute([
                            $personnel_id,
                            $zimmet['demirbasid'],
                            $zimmet['zimmet_tarihi'],
                            $zimmet['iade_tarihi'],
                            $freeentry
                        ]);

                        if (!$result) {
                            $insert_success = false;
                            break;
                        }
                    } catch (Exception $e) {
                        $insert_success = false;
                        error_log("Exception during zimmet insert for demirbas " . $zimmet['demirbasid'] . ": " . $e->getMessage());
                        break;
                    }
                }
            }

            // If insert failed, restore backup data
            if (!$insert_success && !empty($backup_data)) {
                try {
                    $restore_stmt = $pdo->prepare("INSERT INTO zimmet (zimmetid, personelid, demirbasid, zimmet_tarihi, iade_tarihi, freeentry) VALUES (?, ?, ?, ?, ?, ?)");
                    foreach ($backup_data as $backup_row) {
                        $restore_stmt->execute([
                            $backup_row['zimmetid'],
                            $backup_row['personelid'],
                            $backup_row['demirbasid'],
                            $backup_row['zimmet_tarihi'],
                            $backup_row['iade_tarihi'],
                            $backup_row['freeentry']
                        ]);
                    }
                } catch (Exception $e) {
                    throw new Exception("Critical error: Could not restore zimmet data after failed insert");
                }
            }
        } else {
            // If no zimmet data, delete all existing records
            $stmt = $pdo->prepare("DELETE FROM zimmet WHERE personelid = ?");
            $stmt->execute([$personnel_id]);

        }
        
        // Commit transaction
        $pdo->commit();

        // Get new zimmet data for logging
        $newZimmetStmt = $pdo->prepare("
            SELECT z.*, d.ad as demirbas_ad, d.marka, d.model, d.seri_no
            FROM zimmet z
            LEFT JOIN demirbas d ON d.demirbasid = z.demirbasid
            WHERE z.personelid = ?
            ORDER BY z.zimmet_tarihi DESC
        ");
        $newZimmetStmt->execute([$personnel_id]);
        $newZimmetData = $newZimmetStmt->fetchAll(PDO::FETCH_ASSOC);

        // Log form action
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'personnel_id' => $personnel_id,
                'personnel_name' => $personnel['ad'] . ' ' . $personnel['soyad'],
                'deleted_related_records' => $deleted_counts ?? []
            ];

            $formLogger->logUpdate(
                'personnel_section_assets.php',
                'personnel_assets_form',
                $personnel_id,
                ['zimmet_records' => $backup_data],
                ['zimmet_records' => $newZimmetData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_assets.php: " . $logError->getMessage());
        }

        $success_message = "Demirbaş zimmet bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        // Rollback transaction on error
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel assets update error: " . $e->getMessage());
    }
}

// Load personnel data
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    // Get personnel data
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        header('Location: personnel_list.php');
        exit;
    }
    
    // Load existing zimmet data with demirbas details
    $stmt = $pdo->prepare("
        SELECT z.*, d.ad as demirbas_ad, d.marka, d.model, d.seri_no
        FROM zimmet z
        LEFT JOIN demirbas d ON d.demirbasid = z.demirbasid
        WHERE z.personelid = ?
        ORDER BY z.zimmet_tarihi DESC
    ");
    $stmt->execute([$personnel_id]);
    $zimmet_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    

    
    // Load available demirbas list (only active demirbas)
    $stmt = $pdo->prepare("
        SELECT d.demirbasid, d.ad, d.marka, d.model, d.seri_no, d.durum
        FROM demirbas d
        WHERE d.durum = 'Aktif'
        ORDER BY d.ad ASC
    ");
    $stmt->execute();
    $demirbas_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    

    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
}

ob_start();
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="d-flex align-items-center mb-4">
                <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-secondary me-3">
                    <i class="fas fa-arrow-left me-2"></i>Bölümler
                </a>
                <div>
                    <h1 class="h2 text-dark mb-1">Demirbaş</h1>
                    <p class="text-muted mb-0"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></p>
                </div>
            </div>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="post" class="card border-0 shadow-sm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <div class="card-header bg-primary text-white">
                    <h3 class="h5 mb-0">Zimmetler (Demirbaş Atamaları)</h3>
                </div>
                <div class="card-body">
                    <?php if (empty($demirbas_list)): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Dikkat:</strong> Sistemde aktif demirbaş bulunamadı. Lütfen önce demirbaş yönetiminden aktif demirbaş ekleyin.
                    </div>
                    <?php endif; ?>

                    <div id="zimmet-container">
                        <?php if ($zimmet_data): foreach($zimmet_data as $i=>$row): ?>
                        <div class="zimmet-row border rounded p-3 mb-3 bg-light" data-row-index="<?= $i ?>">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Demirbaş <span class="text-danger">*</span></label>
                                    <select name="zimmet[<?= $i ?>][demirbasid]" class="form-select" required>
                                        <option value="">Demirbaş Seçin</option>
                                        <?php foreach ($demirbas_list as $d): ?>
                                        <option value="<?= htmlspecialchars((string)$d['demirbasid']) ?>" <?= ((string)($row['demirbasid'] ?? '')) === (string)$d['demirbasid'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(($d['ad'] ?? '')) ?><?= isset($d['marka']) && $d['marka'] ? ' - '.htmlspecialchars($d['marka']) : '' ?><?= isset($d['model']) && $d['model'] ? ' '.htmlspecialchars($d['model']) : '' ?><?= isset($d['seri_no']) && $d['seri_no'] ? ' ('.htmlspecialchars($d['seri_no']).')' : '' ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Zimmet Tarihi <span class="text-danger">*</span></label>
                                    <input type="date" name="zimmet[<?= $i ?>][zimmet_tarihi]" value="<?= htmlspecialchars($row['zimmet_tarihi'] ?? '') ?>" class="form-control" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">İade Tarihi</label>
                                    <input type="date" name="zimmet[<?= $i ?>][iade_tarihi]" value="<?= htmlspecialchars($row['iade_tarihi'] ?? '') ?>" class="form-control">
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="button" class="btn btn-outline-danger w-100 delete-zimmet-btn" data-action="delete">
                                        <i class="fas fa-trash me-1"></i>Sil
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; else: ?>
                        <div class="text-center text-muted py-4">
                            <i class="fas fa-info-circle fa-2x mb-3"></i>
                            <p class="mb-0">Henüz zimmet kaydı bulunmuyor. Aşağıdaki "Zimmet Ekle" butonunu kullanarak yeni zimmet kaydı ekleyebilirsiniz.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card-footer bg-light">
                    <div class="d-flex gap-2 justify-content-end">
                        <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-secondary">İptal</a>
                        <button type="submit" class="btn btn-primary">Kaydet</button>
                    </div>
                </div>
            </form>
            
            <!-- Add Zimmet Button - Outside the form to prevent submission -->
            <div class="text-center mt-3">
                <button type="button" class="btn btn-outline-primary" id="add-zimmet-btn">
                    <i class="fas fa-plus me-2"></i>Zimmet Ekle
                </button>
            </div>
            
            <!-- Hidden element to store demirbas options for JavaScript -->
            <div id="demirbas-options" class="d-none">
                <option value="">Demirbaş Seçin</option>
                <?php foreach ($demirbas_list as $d): ?>
                <option value="<?= htmlspecialchars((string)$d['demirbasid']) ?>">
                    <?= htmlspecialchars(($d['ad'] ?? '')) ?><?= isset($d['marka']) && $d['marka'] ? ' - '.htmlspecialchars($d['marka']) : '' ?><?= isset($d['model']) && $d['model'] ? ' '.htmlspecialchars($d['model']) : '' ?><?= isset($d['seri_no']) && $d['seri_no'] ? ' ('.htmlspecialchars($d['seri_no']).')' : '' ?>
                </option>
                <?php endforeach; ?>
            </div>
            

        </div>
    </div>
</div>

<!-- Load JavaScript file -->
<script src="../assets/js/personnel_section_assets.js?v=<?= time() ?>"></script>

<?php
$content = ob_get_clean();
render_full_page('Demirbaş - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
