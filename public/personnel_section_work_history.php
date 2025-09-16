<?php
/**
 * Personnel Work History Section
 * Dedicated endpoint for editing personnel work history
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

        // Capture old work history data for logging
        $oldWorkHistoryData = $freeentryArr['is_gecmisi'] ?? [];

        // Process example_company work info
        if (isset($_POST['example_company_ise_giris_tarihi'])) {
            $freeentryArr['example_company_ise_giris_tarihi'] = $_POST['example_company_ise_giris_tarihi'] ?: null;
        }
        if (isset($_POST['example_company_isten_cikis_tarihi'])) {
            $freeentryArr['example_company_isten_cikis_tarihi'] = $_POST['example_company_isten_cikis_tarihi'] ?: null;
        }
        
        // Process previous work history with validation and normalization
        if (isset($_POST['is_gecmisi']) && is_array($_POST['is_gecmisi'])) {
            $is_gecmisi = [];
            $validation_failed = false;

            foreach ($_POST['is_gecmisi'] as $is) {
                if (!empty($is['firma_adi'])) {
                    $firma_adi = trim($is['firma_adi']);
                    $ulke = trim($is['ulke'] ?? '');
                    $sehir = trim($is['sehir'] ?? '');
                    $pozisyon = trim($is['pozisyon'] ?? '');
                    $aciklama = trim($is['aciklama'] ?? '');
                    $calculated_kidem_suresi = trim($is['calculated_kidem_suresi'] ?? '');

                    // Validate character limits
                    if (mb_strlen($firma_adi, 'UTF-8') > 100) {
                        $error_message = "Firma adı 100 karakteri aşamaz.";
                        $validation_failed = true;
                        break;
                    }
                    if (mb_strlen($ulke, 'UTF-8') > 50) {
                        $error_message = "Ülke adı 50 karakteri aşamaz.";
                        $validation_failed = true;
                        break;
                    }
                    if (mb_strlen($sehir, 'UTF-8') > 50) {
                        $error_message = "Şehir adı 50 karakteri aşamaz.";
                        $validation_failed = true;
                        break;
                    }
                    if (mb_strlen($pozisyon, 'UTF-8') > 100) {
                        $error_message = "Pozisyon 100 karakteri aşamaz.";
                        $validation_failed = true;
                        break;
                    }
                    if (mb_strlen($aciklama, 'UTF-8') > 255) {
                        $error_message = "Açıklama 255 karakteri aşamaz.";
                        $validation_failed = true;
                        break;
                    }

                    $is_gecmisi[] = [
                        'firma_adi' => $firma_adi,
                        'ulke' => $ulke,
                        'sehir' => $sehir,
                        'ise_giris_tarihi' => $is['ise_giris_tarihi'] ?: null,
                        'isten_cikis_tarihi' => $is['isten_cikis_tarihi'] ?: null,
                        'pozisyon' => $pozisyon,
                        'aciklama' => $aciklama,
                        'calculated_kidem_suresi' => $calculated_kidem_suresi,
                        // Keep legacy field for backward compatibility
                        'kidem_suresi' => $calculated_kidem_suresi
                    ];
                }
            }

            if (!$validation_failed) {
                $freeentryArr['is_gecmisi'] = $is_gecmisi;
            }
        }
        
        // Update timestamp
        $freeentryArr['updated_by'] = $_SESSION['employee_id'];
        $freeentryArr['updated_via'] = 'web_interface';
        $freeentryArr['last_update'] = date('Y-m-d H:i:s');
        
        // Update the database
        $stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
        $stmt->execute([json_encode($freeentryArr), $personnel_id]);

        // Get new work history data for logging
        $newWorkHistoryData = $freeentryArr['is_gecmisi'] ?? [];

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
                'personnel_section_work_history.php',
                'personnel_work_history_form',
                $personnel_id,
                ['work_history' => $oldWorkHistoryData],
                ['work_history' => $newWorkHistoryData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_work_history.php: " . $logError->getMessage());
        }

        $success_message = "İş geçmişi bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel work history update error: " . $e->getMessage());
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
    $is_gecmisi = $freeentryArr['is_gecmisi'] ?? [];
    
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
                            <h4 class="mb-1">İş Geçmişi</h4>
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
                            <h5 class="mb-3">example_company İş Bilgileri</h5>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="example_company_ise_giris_tarihi" class="form-label">example_company İşe Giriş Tarihi</label>
                                    <input type="date" class="form-control" 
                                           id="example_company_ise_giris_tarihi" name="example_company_ise_giris_tarihi" 
                                           value="<?= htmlspecialchars($freeentryArr['example_company_ise_giris_tarihi'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="example_company_isten_cikis_tarihi" class="form-label">example_company İşten Çıkış Tarihi</label>
                                    <input type="date" class="form-control" 
                                           id="example_company_isten_cikis_tarihi" name="example_company_isten_cikis_tarihi" 
                                           value="<?= htmlspecialchars($freeentryArr['example_company_isten_cikis_tarihi'] ?? '') ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">Önceki İş Geçmişi (example_company Öncesi)</h5>
                                <button type="button" onclick="addIs()" class="btn btn-primary btn-sm">
                                    Yeni İş Ekle
                                </button>
                            </div>
                            
                            <div id="is-container">
                                <?php if ($is_gecmisi): foreach($is_gecmisi as $i=>$row): ?>
                                <div class="is-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Firma Adı</label>
                                            <input type="text" class="form-control"
                                                   name="is_gecmisi[<?= $i ?>][firma_adi]"
                                                   value="<?= htmlspecialchars($row['firma_adi']) ?>"
                                                   placeholder="Firma adı" required maxlength="100">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Ülke</label>
                                            <input type="text" class="form-control"
                                                   name="is_gecmisi[<?= $i ?>][ulke]"
                                                   value="<?= htmlspecialchars($row['ulke'] ?? '') ?>"
                                                   placeholder="Çalıştığı ülke" maxlength="50">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Şehir</label>
                                            <input type="text" class="form-control"
                                                   name="is_gecmisi[<?= $i ?>][sehir]"
                                                   value="<?= htmlspecialchars($row['sehir'] ?? '') ?>"
                                                   placeholder="Çalıştığı şehir" maxlength="50">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">İşe Giriş Tarihi</label>
                                            <input type="date" class="form-control work-start-date"
                                                   name="is_gecmisi[<?= $i ?>][ise_giris_tarihi]"
                                                   value="<?= htmlspecialchars($row['ise_giris_tarihi'] ?? '') ?>"
                                                   onchange="calculateSeniority(this)">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">İşten Çıkış Tarihi</label>
                                            <input type="date" class="form-control work-end-date"
                                                   name="is_gecmisi[<?= $i ?>][isten_cikis_tarihi]"
                                                   value="<?= htmlspecialchars($row['isten_cikis_tarihi'] ?? '') ?>"
                                                   onchange="calculateSeniority(this)">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Hesaplanan Kıdem Süresi</label>
                                            <input type="text" class="form-control calculated-seniority"
                                                   name="is_gecmisi[<?= $i ?>][calculated_kidem_suresi]"
                                                   value="<?= htmlspecialchars($row['calculated_kidem_suresi'] ?? '') ?>"
                                                   placeholder="Otomatik hesaplanır" readonly>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Pozisyon</label>
                                            <input type="text" class="form-control"
                                                   name="is_gecmisi[<?= $i ?>][pozisyon]"
                                                   value="<?= htmlspecialchars($row['pozisyon'] ?? '') ?>"
                                                   placeholder="Çalıştığı pozisyon" maxlength="100">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label">Açıklama/Detay</label>
                                            <textarea class="form-control"
                                                      name="is_gecmisi[<?= $i ?>][aciklama]"
                                                      placeholder="Çalışma dönemi hakkında açıklama" maxlength="255" rows="2"><?= htmlspecialchars($row['aciklama'] ?? '') ?></textarea>
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.is-row').remove()"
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
function addIs() {
    const container = document.getElementById('is-container');
    const index = container.children.length;

    const newRow = document.createElement('div');
    newRow.className = 'is-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Firma Adı</label>
                <input type="text" class="form-control"
                       name="is_gecmisi[${index}][firma_adi]" placeholder="Firma adı" required maxlength="100">
            </div>
            <div class="col-md-4">
                <label class="form-label">Ülke</label>
                <input type="text" class="form-control"
                       name="is_gecmisi[${index}][ulke]" placeholder="Çalıştığı ülke" maxlength="50">
            </div>
            <div class="col-md-4">
                <label class="form-label">Şehir</label>
                <input type="text" class="form-control"
                       name="is_gecmisi[${index}][sehir]" placeholder="Çalıştığı şehir" maxlength="50">
            </div>
            <div class="col-md-4">
                <label class="form-label">İşe Giriş Tarihi</label>
                <input type="date" class="form-control work-start-date"
                       name="is_gecmisi[${index}][ise_giris_tarihi]" onchange="calculateSeniority(this)">
            </div>
            <div class="col-md-4">
                <label class="form-label">İşten Çıkış Tarihi</label>
                <input type="date" class="form-control work-end-date"
                       name="is_gecmisi[${index}][isten_cikis_tarihi]" onchange="calculateSeniority(this)">
            </div>
            <div class="col-md-4">
                <label class="form-label">Hesaplanan Kıdem Süresi</label>
                <input type="text" class="form-control calculated-seniority"
                       name="is_gecmisi[${index}][calculated_kidem_suresi]" placeholder="Otomatik hesaplanır" readonly>
            </div>
            <div class="col-md-6">
                <label class="form-label">Pozisyon</label>
                <input type="text" class="form-control"
                       name="is_gecmisi[${index}][pozisyon]" placeholder="Çalıştığı pozisyon" maxlength="100">
            </div>
            <div class="col-md-5">
                <label class="form-label">Açıklama/Detay</label>
                <textarea class="form-control"
                          name="is_gecmisi[${index}][aciklama]" placeholder="Çalışma dönemi hakkında açıklama" maxlength="255" rows="2"></textarea>
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.is-row').remove()"
                        class="btn btn-outline-danger btn-sm">
                    Sil
                </button>
            </div>
        </div>
    `;

    container.appendChild(newRow);
}

// Kıdem süresi hesaplama fonksiyonu
function calculateSeniority(element) {
    const row = element.closest('.is-row');
    const startDateInput = row.querySelector('.work-start-date');
    const endDateInput = row.querySelector('.work-end-date');
    const seniorityInput = row.querySelector('.calculated-seniority');

    const startDate = startDateInput.value;
    const endDate = endDateInput.value;

    if (startDate && endDate) {
        const start = new Date(startDate);
        const end = new Date(endDate);

        if (start <= end) {
            const diffTime = Math.abs(end - start);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

            const years = Math.floor(diffDays / 365);
            const remainingDays = diffDays % 365;
            const months = Math.floor(remainingDays / 30);
            const days = remainingDays % 30;

            let seniorityText = '';
            if (years > 0) seniorityText += years + ' yıl ';
            if (months > 0) seniorityText += months + ' ay ';
            if (days > 0) seniorityText += days + ' gün';

            seniorityInput.value = seniorityText.trim();
        } else {
            seniorityInput.value = 'Geçersiz tarih aralığı';
        }
    } else {
        seniorityInput.value = '';
    }
}

// Sayfa yüklendiğinde mevcut kayıtlar için kıdem hesaplaması yap
document.addEventListener('DOMContentLoaded', function() {
    const startDateInputs = document.querySelectorAll('.work-start-date');
    const endDateInputs = document.querySelectorAll('.work-end-date');

    startDateInputs.forEach(input => {
        if (input.value) {
            calculateSeniority(input);
        }
    });

    endDateInputs.forEach(input => {
        if (input.value) {
            calculateSeniority(input);
        }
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
render_full_page('İş Geçmişi - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
