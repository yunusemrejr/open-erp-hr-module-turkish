<?php
/**
 * Personnel Meta Information Section
 * Edit basic personnel information, contact details, and work information
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/PersonnelHierarchy.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

// Function to calculate age from birth date
function calculateAgeFromBirthDate($birthDate) {
    if (empty($birthDate)) return '';
    
    $birth = new DateTime($birthDate);
    $today = new DateTime();
    $age = $today->diff($birth);
    
    return $age->y >= 0 ? $age->y : '';
}

session_start();

// Authentication check
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_edit_any = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);
$can_edit_self = in_array('edit_my_personnel_hr', $permissions ?? []);
$can_assign_manager = $hasAdmin || in_array('assign_manager_hr', $permissions ?? []);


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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo = DatabaseManager::getInstance()->getConnection();
        
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $existing_personnel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing_personnel) throw new Exception('Personel bulunamadı');

        // Capture old personnel data for logging
        $oldPersonnelData = $existing_personnel;
        $existing_fe = json_decode($existing_personnel['freeentry'] ?? '{}', true) ?: [];
        $oldFreeEntryData = $existing_fe;
        $update_fields = [];
        $params = [];
        
        if (isset($_POST['tc_kimlik_no'])) {
            if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("TC Kimlik No before encryption: '" . $_POST['tc_kimlik_no'] . "'");
            $encrypted_tc = encrypt_sensitive_string($_POST['tc_kimlik_no']);
            if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("TC Kimlik No encrypted: '" . $_POST['tc_kimlik_no'] . "' -> '" . $encrypted_tc . "'");
            $update_fields[] = "tc_kimlik_no = ?";
            $params[] = $encrypted_tc;
        }
        
        if (isset($_POST['sicil_no'])) {
            if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("Sicil No before encryption: '" . $_POST['sicil_no'] . "'");
            $encrypted_sicil = encrypt_sensitive_string($_POST['sicil_no']);
            if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("Sicil No encrypted: '" . $_POST['sicil_no'] . "' -> '" . $encrypted_sicil . "'");
            $update_fields[] = "sicil_no = ?";
            $params[] = $encrypted_sicil;
        }
        
        if (isset($_POST['ad'])) { $update_fields[] = "ad = ?"; $params[] = $_POST['ad']; }
        if (isset($_POST['soyad'])) { $update_fields[] = "soyad = ?"; $params[] = $_POST['soyad']; }
        if (isset($_POST['cinsiyet'])) { $update_fields[] = "cinsiyet = ?"; $params[] = $_POST['cinsiyet']; }
        if (isset($_POST['dogum_tarihi'])) { $update_fields[] = "dogum_tarihi = ?"; $params[] = $_POST['dogum_tarihi']; }
        if (isset($_POST['medeni_durum'])) { $update_fields[] = "medeni_durum = ?"; $params[] = $_POST['medeni_durum']; }
        if (isset($_POST['kan_grubu'])) { $update_fields[] = "kan_grubu = ?"; $params[] = $_POST['kan_grubu']; }
        if (isset($_POST['engellilik_durumu'])) { $update_fields[] = "engellilik_durumu = ?"; $params[] = $_POST['engellilik_durumu']; }
        if (isset($_POST['mevcut_calisma_durumu'])) { $update_fields[] = "mevcut_calisma_durumu = ?"; $params[] = $_POST['mevcut_calisma_durumu']; }
        
        // Update freeentry fields
        if (isset($_POST['dogum_tarihi'])) {
            $existing_fe['yas'] = calculateAgeFromBirthDate($_POST['dogum_tarihi']);
        }
        if (isset($_POST['cocuk_sayisi'])) $existing_fe['cocuk_sayisi'] = $_POST['cocuk_sayisi'];
        if (isset($_POST['dogum_yeri_il'])) $existing_fe['dogum_yeri_il'] = $_POST['dogum_yeri_il'];
        if (isset($_POST['dogum_yeri_ilce'])) $existing_fe['dogum_yeri_ilce'] = $_POST['dogum_yeri_ilce'];
        if (isset($_POST['bulundugu_yaka'])) $existing_fe['bulundugu_yaka'] = $_POST['bulundugu_yaka'];
        if (isset($_POST['position'])) $existing_fe['position'] = $_POST['position'];
        
        if (isset($_POST['department_id'])) {
            $existing_fe['department_id'] = $_POST['department_id'];
            if (!empty($_POST['department_id'])) {
                try {
                    $dept_stmt = $pdo->prepare("SELECT ad FROM departman WHERE departmanid = ?");
                    $dept_stmt->execute([$_POST['department_id']]);
                    $dept_result = $dept_stmt->fetch(PDO::FETCH_ASSOC);
                    if ($dept_result) $existing_fe['department_name'] = $dept_result['ad'];
                } catch (Exception $e) {
                    error_log("Error updating department name: " . $e->getMessage());
                }
            } else {
                $existing_fe['department_name'] = '';
            }
        }
        
        if (isset($_POST['company_bolum'])) $existing_fe['company_bolum'] = $_POST['company_bolum'];
        if (isset($_POST['calisma_sekli'])) $existing_fe['calisma_sekli'] = $_POST['calisma_sekli'];
        if (isset($_POST['sirket_hatti_var_mi'])) $existing_fe['sirket_hatti_var_mi'] = $_POST['sirket_hatti_var_mi'];
        if (isset($_POST['sirket_cep_no'])) $existing_fe['sirket_cep_no'] = $_POST['sirket_cep_no'];
        if (isset($_POST['sigortalilik_durumu'])) $existing_fe['sigortalilik_durumu'] = $_POST['sigortalilik_durumu'];
        if (isset($_POST['mail_adres'])) $existing_fe['mail_adres'] = $_POST['mail_adres'];
        if (isset($_POST['iban_hesap_no'])) $existing_fe['iban_hesap_no'] = $_POST['iban_hesap_no'];
        
        if (isset($_POST['kisisel_iban_hesaplari'])) {
            $kisisel_iban_input = trim($_POST['kisisel_iban_hesaplari'] ?? '');
            if (!empty($kisisel_iban_input)) {
                $existing_fe['kisisel_iban_hesaplari'] = encrypt_string($kisisel_iban_input);
            } else {
                if (isset($existing_fe['kisisel_iban_hesaplari'])) unset($existing_fe['kisisel_iban_hesaplari']);
            }
        } else {
            if (isset($existing_fe['kisisel_iban_hesaplari'])) unset($existing_fe['kisisel_iban_hesaplari']);
        }
        
        if (isset($_POST['kisisel_mail'])) $existing_fe['kisisel_mail'] = $_POST['kisisel_mail'];
        if (isset($_POST['kisisel_cep_no'])) $existing_fe['kisisel_cep_no'] = $_POST['kisisel_cep_no'];
        if (isset($_POST['sirkete_ulasim_yontemi'])) $existing_fe['sirkete_ulasim_yontemi'] = $_POST['sirkete_ulasim_yontemi'];
        if (isset($_POST['acil_durum_hastalik'])) $existing_fe['acil_durum_hastalik'] = $_POST['acil_durum_hastalik'];
        if (isset($_POST['example_company_ise_giris_tarihi'])) $existing_fe['example_company_ise_giris_tarihi'] = $_POST['example_company_ise_giris_tarihi'];
        if (isset($_POST['example_company_isten_cikis_tarihi'])) $existing_fe['example_company_isten_cikis_tarihi'] = $_POST['example_company_isten_cikis_tarihi'];
        
        // Update timestamp
        $existing_fe['updated_by'] = $_SESSION['employee_id'];
        $existing_fe['updated_via'] = 'web_interface';
        $existing_fe['last_update'] = date('Y-m-d H:i:s');
        
        $update_fields[] = "freeentry = ?";
        $params[] = json_encode($existing_fe);
        $params[] = $personnel_id;
        
        $sql = "UPDATE personel SET " . implode(', ', $update_fields) . " WHERE personelid = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        // Get new personnel data for logging
        $newStmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $newStmt->execute([$personnel_id]);
        $newPersonnelData = $newStmt->fetch(PDO::FETCH_ASSOC);
        $newFreeEntryData = json_decode($newPersonnelData['freeentry'] ?? '{}', true) ?: [];

        // Log form action
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'personnel_id' => $personnel_id,
                'personnel_name' => $newPersonnelData['ad'] . ' ' . $newPersonnelData['soyad']
            ];

            $formLogger->logUpdate(
                'personnel_section_meta.php',
                'personnel_meta_form',
                $personnel_id,
                ['personnel' => $oldPersonnelData, 'freeentry' => $oldFreeEntryData],
                ['personnel' => $newPersonnelData, 'freeentry' => $newFreeEntryData],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_meta.php: " . $logError->getMessage());
        }

        $success_message = "Temel bilgiler başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel meta update error: " . $e->getMessage());
    }
}

// Handle manager assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_manager' && $can_assign_manager) {
    try {
        $hierarchyManager = new PersonnelHierarchy();
        $managerId = !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null;
        
        if ($managerId) {
            if ($hierarchyManager->assignManager($personnel_id, $managerId)) {
                $success_message = "Yönetici başarıyla atandı.";
            } else {
                $error_message = "Yönetici atanırken bir hata oluştu.";
            }
        } else {
            if ($hierarchyManager->removeManager($personnel_id)) {
                $success_message = "Yönetici ataması kaldırıldı.";
            } else {
                $error_message = "Yönetici ataması kaldırılırken bir hata oluştu.";
            }
        }
    } catch (Exception $e) {
        $error_message = "Yönetici atama işleminde hata: " . $e->getMessage();
        error_log("Manager assignment error: " . $e->getMessage());
    }
}

// Load personnel data
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        header('Location: personnel_list.php');
        exit;
    }
    
    $freeentryArr = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];
    
    // Decrypt sensitive data for editing
    if (isset($personnel['tc_kimlik_no'])) {
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("TC Kimlik No before decryption: '" . $personnel['tc_kimlik_no'] . "'");
        $original_tc = $personnel['tc_kimlik_no'];
        $decrypted_tc = decrypt_sensitive_string($personnel['tc_kimlik_no']);
        if ($decrypted_tc !== null) $personnel['tc_kimlik_no'] = $decrypted_tc;
        else error_log("Failed to decrypt TC Kimlik No for personnel ID {$personnel_id}, encrypted: '{$original_tc}'");
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("TC Kimlik No decrypted: '" . $original_tc . "' -> '" . $personnel['tc_kimlik_no'] . "'");
    }
    
    if (isset($personnel['sicil_no'])) {
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("Sicil No before decryption: '" . $personnel['sicil_no'] . "'");
        $original_sicil = $personnel['sicil_no'];
        $decrypted_sicil = decrypt_sensitive_string($personnel['sicil_no']);
        if ($decrypted_sicil !== null) $personnel['sicil_no'] = $decrypted_sicil;
        else error_log("Failed to decrypt Sicil No for personnel ID {$personnel_id}, encrypted: '{$original_sicil}'");
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) error_log("Sicil No decrypted: '" . $original_sicil . "' -> '" . $personnel['sicil_no'] . "'");
    }
    
    // Decrypt sensitive data only if user has permission to edit it
    $sensitive_fields = ['kisisel_iban_hesaplari', 'sirket_cep_no', 'mail_adres', 'iban_hesap_no', 'kisisel_cep_no'];
    foreach ($sensitive_fields as $field) {
        if (isset($freeentryArr[$field]) && (canEditSensitiveData($permissions) || $can_edit)) {
            $decrypted = decrypt_sensitive_data($freeentryArr[$field]);
            if ($decrypted !== '') {
                $freeentryArr[$field] = $decrypted;
            }
        }
    }
    
    $current_department_id = $freeentryArr['department_id'] ?? null;
    $current_position = $freeentryArr['position'] ?? '';
    
    // Fetch departments for dropdown
    $departmanlar = $pdo->query("SELECT departmanid, ad FROM departman ORDER BY ad")->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Error loading personnel data: " . $e->getMessage());
    $error_message = "Veri yüklenirken hata oluştu.";
    $departmanlar = [];
}

ob_start();
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card bg-pure-white border-primary-blue">
                <div class="card-header bg-primary-blue text-pure-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1 class="h3 mb-0">Temel Bilgiler</h1>
                            <p class="mb-0"><?= htmlspecialchars($personnel['ad'] . ' ' . $personnel['soyad']) ?></p>
                            <?php
                            // Display manager information if available
                            if (!empty($personnel['manager_id'])) {
                                try {
                                    $hierarchyManager = new PersonnelHierarchy();
                                    $manager = $hierarchyManager->getManager($personnel_id);
                                    if ($manager) {
                                        echo '<small class="text-light"><i class="fa-solid fa-user-tie me-1"></i>Yönetici: ' . htmlspecialchars($manager['ad'] . ' ' . $manager['soyad']) . '</small>';
                                    }
                                } catch (Exception $e) {
                                    // Silently handle error
                                }
                            }
                            ?>
                        </div>
                        <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-outline-light">
                            <i class="fas fa-arrow-left"></i> Bölümler
                        </a>
                    </div>
                </div>
                
                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success m-3"><?= htmlspecialchars($success_message) ?></div>
                <?php endif; ?>
                
                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger m-3"><?= htmlspecialchars($error_message) ?></div>
                <?php endif; ?>
                
                <form method="post" class="card-body">
                    <div class="row g-4">
                        <!-- Kişisel Bilgiler -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Kişisel Bilgiler</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="tc_kimlik_no" class="form-label fw-bold">TC Kimlik No</label>
                                            <input type="text" class="form-control" id="tc_kimlik_no" name="tc_kimlik_no" value="<?= htmlspecialchars($personnel['tc_kimlik_no'] ?? '') ?>"
                                                   maxlength="11" minlength="11" pattern="[0-9]{11}"
                                                   oninput="validateTCNumber(this); normalizeNumeric(this)" required>
                                            <small class="text-muted">11 rakamdan oluşmalıdır</small>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="sicil_no" class="form-label fw-bold">SGK/Sigorta No</label>
                                            <input type="text" class="form-control" id="sicil_no" name="sicil_no" value="<?= htmlspecialchars($personnel['sicil_no'] ?? '') ?>"
                                                   maxlength="20" oninput="normalizeText(this)" required>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="ad" class="form-label fw-bold">Ad</label>
                                            <input type="text" class="form-control" id="ad" name="ad" value="<?= htmlspecialchars($personnel['ad'] ?? '') ?>"
                                                   maxlength="50" oninput="normalizeName(this)" required>
                                        </div>

                                        <div class="col-6">
                                            <label for="soyad" class="form-label fw-bold">Soyad</label>
                                            <input type="text" class="form-control" id="soyad" name="soyad" value="<?= htmlspecialchars($personnel['soyad'] ?? '') ?>"
                                                   maxlength="50" oninput="normalizeName(this)" required>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="cinsiyet" class="form-label fw-bold">Cinsiyet</label>
                                            <select class="form-select" id="cinsiyet" name="cinsiyet" required>
                                                <option value="">Seçiniz</option>
                                                <option value="Erkek" <?= ($personnel['cinsiyet'] === 'Erkek') ? 'selected' : '' ?>>Erkek</option>
                                                <option value="Kadın" <?= ($personnel['cinsiyet'] === 'Kadın') ? 'selected' : '' ?>>Kadın</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="dogum_tarihi" class="form-label fw-bold">Doğum Tarihi</label>
                                            <input type="date" class="form-control" id="dogum_tarihi" name="dogum_tarihi" value="<?= htmlspecialchars($personnel['dogum_tarihi'] ?? '') ?>">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="medeni_durum" class="form-label fw-bold">Medeni Durum</label>
                                            <select class="form-select" id="medeni_durum" name="medeni_durum">
                                                <option value="">Seçiniz</option>
                                                <option value="Bekar" <?= ($personnel['medeni_durum'] === 'Bekar') ? 'selected' : '' ?>>Bekar</option>
                                                <option value="Evli" <?= ($personnel['medeni_durum'] === 'Evli') ? 'selected' : '' ?>>Evli</option>
                                                <option value="Boşanmış" <?= ($personnel['medeni_durum'] === 'Boşanmış') ? 'selected' : '' ?>>Boşanmış</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="kan_grubu" class="form-label fw-bold">Kan Grubu</label>
                                            <select class="form-select" id="kan_grubu" name="kan_grubu">
                                                <option value="">Seçiniz</option>
                                                <option value="A Rh+" <?= ($personnel['kan_grubu'] === 'A Rh+') ? 'selected' : '' ?>>A Rh+</option>
                                                <option value="A Rh-" <?= ($personnel['kan_grubu'] === 'A Rh-') ? 'selected' : '' ?>>A Rh-</option>
                                                <option value="B Rh+" <?= ($personnel['kan_grubu'] === 'B Rh+') ? 'selected' : '' ?>>B Rh+</option>
                                                <option value="B Rh-" <?= ($personnel['kan_grubu'] === 'B Rh-') ? 'selected' : '' ?>>B Rh-</option>
                                                <option value="AB Rh+" <?= ($personnel['kan_grubu'] === 'AB Rh+') ? 'selected' : '' ?>>AB Rh+</option>
                                                <option value="AB Rh-" <?= ($personnel['kan_grubu'] === 'AB Rh-') ? 'selected' : '' ?>>AB Rh-</option>
                                                <option value="0 Rh+" <?= ($personnel['kan_grubu'] === '0 Rh+') ? 'selected' : '' ?>>0 Rh+</option>
                                                <option value="0 Rh-" <?= ($personnel['kan_grubu'] === '0 Rh-') ? 'selected' : '' ?>>0 Rh-</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="engellilik_durumu" class="form-label fw-bold">Engellilik Durumu</label>
                                            <input type="text" class="form-control" id="engellilik_durumu" name="engellilik_durumu" value="<?= htmlspecialchars($personnel['engellilik_durumu'] ?? '') ?>"
                                                   placeholder="Varsa belirtiniz" maxlength="200" oninput="normalizeText(this)">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="yas" class="form-label fw-bold">Yaş</label>
                                            <input type="number" class="form-control" id="yas" name="yas" value="<?= htmlspecialchars($freeentryArr['yas'] ?? '') ?>" placeholder="Yaş" min="16" max="100" readonly>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="cocuk_sayisi" class="form-label fw-bold">Çocuk Sayısı</label>
                                            <input type="number" class="form-control" id="cocuk_sayisi" name="cocuk_sayisi" value="<?= htmlspecialchars($freeentryArr['cocuk_sayisi'] ?? '') ?>" placeholder="Çocuk sayısı" min="0" max="20">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="dogum_yeri_il" class="form-label fw-bold">Doğum Yeri İl</label>
                                            <input type="text" class="form-control" id="dogum_yeri_il" name="dogum_yeri_il" value="<?= htmlspecialchars($freeentryArr['dogum_yeri_il'] ?? '') ?>"
                                                   placeholder="Doğum yeri il" maxlength="50" oninput="normalizeText(this)">
                                        </div>

                                        <div class="col-6">
                                            <label for="dogum_yeri_ilce" class="form-label fw-bold">Doğum Yeri İlçe</label>
                                            <input type="text" class="form-control" id="dogum_yeri_ilce" name="dogum_yeri_ilce" value="<?= htmlspecialchars($freeentryArr['dogum_yeri_ilce'] ?? '') ?>"
                                                   placeholder="Doğum yeri ilçe" maxlength="50" oninput="normalizeText(this)">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="bulundugu_yaka" class="form-label fw-bold">Bulunduğu Yaka</label>
                                            <select class="form-select" id="bulundugu_yaka" name="bulundugu_yaka">
                                                <option value="">Seçiniz</option>
                                                <option value="Avrupa" <?= (($freeentryArr['bulundugu_yaka'] ?? '') === 'Avrupa') ? 'selected' : '' ?>>Avrupa</option>
                                                <option value="Anadolu" <?= (($freeentryArr['bulundugu_yaka'] ?? '') === 'Anadolu') ? 'selected' : '' ?>>Anadolu</option>
                                                <option value="Diğer" <?= (($freeentryArr['bulundugu_yaka'] ?? '') === 'Diğer') ? 'selected' : '' ?>>Diğer</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Çalışma Bilgileri -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Çalışma Bilgileri</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="mevcut_calisma_durumu" class="form-label fw-bold">Mevcut Çalışma Durumu</label>
                                            <select class="form-select" id="mevcut_calisma_durumu" name="mevcut_calisma_durumu" required>
                                                <option value="">Seçiniz</option>
                                                <option value="Çalışıyor" <?= ($personnel['mevcut_calisma_durumu'] === 'Çalışıyor') ? 'selected' : '' ?>>Çalışıyor</option>
                                                <option value="Deneme Süresinde" <?= ($personnel['mevcut_calisma_durumu'] === 'Deneme Süresinde') ? 'selected' : '' ?>>Deneme Süresinde</option>
                                                <option value="İşten Ayrıldı" <?= ($personnel['mevcut_calisma_durumu'] === 'İşten Ayrıldı') ? 'selected' : '' ?>>İşten Ayrıldı</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="department_id" class="form-label fw-bold">Departman</label>
                                            <select class="form-select" id="department_id" name="department_id" required>
                                                <option value="">Seçiniz</option>
                                                <?php foreach ($departmanlar as $dept): ?>
                                                    <option value="<?= $dept['departmanid'] ?>" <?= ($current_department_id == $dept['departmanid']) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($dept['ad']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="position" class="form-label fw-bold">Pozisyon</label>
                                            <input type="text" class="form-control" id="position" name="position" value="<?= htmlspecialchars($current_position) ?>"
                                                   placeholder="Örn: Yazılım Geliştirici" maxlength="100" oninput="normalizeText(this)" required>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="company_bolum" class="form-label fw-bold">Şirket Bölümü</label>
                                            <input type="text" class="form-control" id="company_bolum" name="company_bolum" value="<?= htmlspecialchars($freeentryArr['company_bolum'] ?? '') ?>"
                                                   placeholder="Örn: XOM, OPC, CNA" maxlength="50" oninput="normalizeText(this)">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="calisma_sekli" class="form-label fw-bold">Çalışma Şekli</label>
                                            <select class="form-select" id="calisma_sekli" name="calisma_sekli">
                                                <option value="">Seçiniz</option>
                                                <option value="Tam Zamanlı" <?= (($freeentryArr['calisma_sekli'] ?? '') === 'Tam Zamanlı') ? 'selected' : '' ?>>Tam Zamanlı</option>
                                                <option value="Yarı Zamanlı" <?= (($freeentryArr['calisma_sekli'] ?? '') === 'Yarı Zamanlı') ? 'selected' : '' ?>>Yarı Zamanlı</option>
                                                <option value="Uzaktan Çalışma" <?= (($freeentryArr['calisma_sekli'] ?? '') === 'Uzaktan Çalışma') ? 'selected' : '' ?>>Uzaktan Çalışma</option>
                                                <option value="Hibrit" <?= (($freeentryArr['calisma_sekli'] ?? '') === 'Hibrit') ? 'selected' : '' ?>>Hibrit</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="example_company_ise_giris_tarihi" class="form-label fw-bold">example_company İşe Giriş Tarihi</label>
                                            <input type="date" class="form-control" id="example_company_ise_giris_tarihi" name="example_company_ise_giris_tarihi" value="<?= htmlspecialchars($freeentryArr['example_company_ise_giris_tarihi'] ?? '') ?>">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="example_company_isten_cikis_tarihi" class="form-label fw-bold">example_company İşten Çıkış Tarihi</label>
                                            <input type="date" class="form-control" id="example_company_isten_cikis_tarihi" name="example_company_isten_cikis_tarihi" value="<?= htmlspecialchars($freeentryArr['example_company_isten_cikis_tarihi'] ?? '') ?>">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="acil_durum_hastalik" class="form-label fw-bold">Acil Durum Hastalık</label>
                                            <input type="text" class="form-control" id="acil_durum_hastalik" name="acil_durum_hastalik" value="<?= htmlspecialchars($freeentryArr['acil_durum_hastalik'] ?? '') ?>"
                                                   placeholder="Varsa belirtiniz" maxlength="200" oninput="normalizeText(this)">
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="sirket_hatti_var_mi" class="form-label fw-bold">Şirket Hattı Var mı?</label>
                                            <select class="form-select" id="sirket_hatti_var_mi" name="sirket_hatti_var_mi">
                                                <option value="">Seçiniz</option>
                                                <option value="Evet" <?= (($freeentryArr['sirket_hatti_var_mi'] ?? '') === 'Evet') ? 'selected' : '' ?>>Evet</option>
                                                <option value="Hayır" <?= (($freeentryArr['sirket_hatti_var_mi'] ?? '') === 'Hayır') ? 'selected' : '' ?>>Hayır</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="sigortalilik_durumu" class="form-label fw-bold">Sigortalılık Durumu</label>
                                            <select class="form-select" id="sigortalilik_durumu" name="sigortalilik_durumu">
                                                <option value="">Seçiniz</option>
                                                <option value="Sigortalı Çalışan" <?= (($freeentryArr['sigortalilik_durumu'] ?? '') === 'Sigortalı Çalışan') ? 'selected' : '' ?>>Sigortalı Çalışan</option>
                                                <option value="Sigortasız Çalışan" <?= (($freeentryArr['sigortalilik_durumu'] ?? '') === 'Sigortasız Çalışan') ? 'selected' : '' ?>>Sigortasız Çalışan</option>
                                                <option value="Stajyer" <?= (($freeentryArr['sigortalilik_durumu'] ?? '') === 'Stajyer') ? 'selected' : '' ?>>Stajyer</option>
                                                <option value="Diğer" <?= (($freeentryArr['sigortalilik_durumu'] ?? '') === 'Diğer') ? 'selected' : '' ?>>Diğer</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- İletişim Bilgileri -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">İletişim Bilgileri</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="mail_adres" class="form-label fw-bold">Şirket E-posta</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="email" class="form-control" id="mail_adres" name="mail_adres" value="<?= htmlspecialchars($freeentryArr['mail_adres'] ?? '') ?>"
                                                   placeholder="ornek@email.com" maxlength="100" oninput="normalizeEmail(this)">
                                            <small class="text-muted">Şirket e-posta adresi</small>
                                            <?php else: ?>
                                            <input type="email" class="form-control bg-light" id="mail_adres" name="mail_adres" value="<?= getEmailDisplayValue($freeentryArr['mail_adres'] ?? '', $permissions) ?>"
                                                   placeholder="ornek@email.com" maxlength="100" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>

                                        <div class="col-6">
                                            <label for="kisisel_mail" class="form-label fw-bold">Kişisel E-posta</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="email" class="form-control" id="kisisel_mail" name="kisisel_mail" value="<?= htmlspecialchars($freeentryArr['kisisel_mail'] ?? '') ?>"
                                                   placeholder="ornek@gmail.com" maxlength="100" oninput="normalizeEmail(this)">
                                            <small class="text-muted">Kişisel e-posta adresi</small>
                                            <?php else: ?>
                                            <input type="email" class="form-control bg-light" id="kisisel_mail" name="kisisel_mail" value="<?= getEmailDisplayValue($freeentryArr['kisisel_mail'] ?? '', $permissions) ?>"
                                                   placeholder="ornek@gmail.com" maxlength="100" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="sirket_cep_no" class="form-label fw-bold">Şirket Cep No</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="text" class="form-control" id="sirket_cep_no" name="sirket_cep_no" value="<?= htmlspecialchars($freeentryArr['sirket_cep_no'] ?? '') ?>"
                                                   placeholder="0555 123 45 67" maxlength="20" oninput="formatPhoneNumber(this); normalizePhone(this)">
                                            <small class="text-muted">0555 123 45 67 formatında</small>
                                            <?php else: ?>
                                            <input type="text" class="form-control bg-light" id="sirket_cep_no" name="sirket_cep_no" value="<?= getPhoneDisplayValue($freeentryArr['sirket_cep_no'] ?? '', $permissions) ?>"
                                                   placeholder="0555 123 45 67" maxlength="20" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>

                                        <div class="col-6">
                                            <label for="kisisel_cep_no" class="form-label fw-bold">Kişisel Cep No</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="text" class="form-control" id="kisisel_cep_no" name="kisisel_cep_no" value="<?= htmlspecialchars($freeentryArr['kisisel_cep_no'] ?? '') ?>"
                                                   placeholder="0555 123 45 67" maxlength="20" oninput="formatPhoneNumber(this); normalizePhone(this)">
                                            <small class="text-muted">0555 123 45 67 formatında</small>
                                            <?php else: ?>
                                            <input type="text" class="form-control bg-light" id="kisisel_cep_no" name="kisisel_cep_no" value="<?= getPhoneDisplayValue($freeentryArr['kisisel_cep_no'] ?? '', $permissions) ?>"
                                                   placeholder="0555 123 45 67" maxlength="20" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="col-6">
                                            <label for="sirkete_ulasim_yontemi" class="form-label fw-bold">Şirkete Ulaşım Yöntemi</label>
                                            <select class="form-select" id="sirkete_ulasim_yontemi" name="sirkete_ulasim_yontemi">
                                                <option value="">Seçiniz</option>
                                                <option value="Özel Araç" <?= (($freeentryArr['sirkete_ulasim_yontemi'] ?? '') === 'Özel Araç') ? 'selected' : '' ?>>Özel Araç</option>
                                                <option value="Toplu Taşıma" <?= (($freeentryArr['sirkete_ulasim_yontemi'] ?? '') === 'Toplu Taşıma') ? 'selected' : '' ?>>Toplu Taşıma</option>
                                                <option value="Yürüyerek" <?= (($freeentryArr['sirkete_ulasim_yontemi'] ?? '') === 'Yürüyerek') ? 'selected' : '' ?>>Yürüyerek</option>
                                                <option value="Bisiklet" <?= (($freeentryArr['sirkete_ulasim_yontemi'] ?? '') === 'Bisiklet') ? 'selected' : '' ?>>Bisiklet</option>
                                                <option value="Diğer" <?= (($freeentryArr['sirkete_ulasim_yontemi'] ?? '') === 'Diğer') ? 'selected' : '' ?>>Diğer</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Finansal Bilgiler -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Finansal Bilgiler</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label for="iban_hesap_no" class="form-label fw-bold">IBAN Hesap No</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="text" class="form-control" id="iban_hesap_no" name="iban_hesap_no" value="<?= htmlspecialchars($freeentryArr['iban_hesap_no'] ?? '') ?>"
                                                   placeholder="TR00 0000 0000 0000 0000 0000 00" maxlength="34"
                                                   oninput="formatIBAN(this); normalizeIBAN(this)">
                                            <small class="text-muted">IBAN formatında 34 karakter</small>
                                            <?php else: ?>
                                            <input type="text" class="form-control bg-light" id="iban_hesap_no" name="iban_hesap_no" value="<?= getIBANDisplayValue($freeentryArr['iban_hesap_no'] ?? '', $permissions) ?>"
                                                   placeholder="TR00 0000 0000 0000 0000 0000 00" maxlength="34" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>

                                        <div class="col-6">
                                            <label for="kisisel_iban_hesaplari" class="form-label fw-bold">Bilinmesi Gereken Diğer IBAN Numaraları</label>
                                            <?php if (canEditSensitiveData($permissions) || $can_edit): ?>
                                            <input type="text" class="form-control" id="kisisel_iban_hesaplari" name="kisisel_iban_hesaplari" value="<?= htmlspecialchars($freeentryArr['kisisel_iban_hesaplari'] ?? '') ?>"
                                                   placeholder="TR00 0000 0000 0000 0000 0000 00" maxlength="34"
                                                   oninput="formatIBAN(this); normalizeIBAN(this)">
                                            <small class="text-muted">IBAN formatında 34 karakter</small>
                                            <?php else: ?>
                                            <input type="text" class="form-control bg-light" id="kisisel_iban_hesaplari" name="kisisel_iban_hesaplari" value="<?= getIBANDisplayValue($freeentryArr['kisisel_iban_hesaplari'] ?? '', $permissions) ?>"
                                                   placeholder="TR00 0000 0000 0000 0000 0000 00" maxlength="34" readonly>
                                            <small class="text-muted text-warning">Bu alanı düzenleme yetkiniz yok</small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-footer bg-light mt-4">
                        <div class="d-flex justify-content-between">
                            <button type="submit" class="btn btn-primary">Güncelle</button>
                            <a href="personnel_edit_sections.php?id=<?= $personnel_id ?>" class="btn btn-secondary">İptal</a>
                        </div>
                    </div>
                </form>
                
                <?php if ($can_assign_manager): ?>
                <!-- Manager Assignment Section -->
                <div class="card mt-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">
                            <i class="fa-solid fa-sitemap me-2"></i>
                            Yönetici Ataması
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php
                        // Get current manager
                        $hierarchyManager = new PersonnelHierarchy();
                        $currentManager = $hierarchyManager->getManager($personnel_id);
                        $availableManagers = $hierarchyManager->getAvailableManagers($personnel_id);
                        ?>
                        
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="action" value="assign_manager">
                            
                            <div class="col-md-6">
                                <label for="current_manager" class="form-label">Mevcut Yönetici</label>
                                <input type="text" class="form-control" id="current_manager" 
                                       value="<?= $currentManager ? htmlspecialchars($currentManager['ad'] . ' ' . $currentManager['soyad']) : 'Yönetici atanmamış' ?>" 
                                       readonly>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="manager_id" class="form-label">Yeni Yönetici</label>
                                <select class="form-select" name="manager_id" id="manager_id">
                                    <option value="">Yönetici yok</option>
                                    <?php foreach ($availableManagers as $manager): ?>
                                        <option value="<?= $manager['personelid'] ?>" 
                                                <?= $currentManager && $currentManager['personelid'] == $manager['personelid'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($manager['ad'] . ' ' . $manager['soyad']) ?> 
                                            (<?= htmlspecialchars($manager['departman_adi'] ?? 'Departman yok') ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Mevcut personel listesinden seçin</div>
                            </div>
                            
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-user-plus me-1"></i>
                                    Yönetici Ata/Güncelle
                                </button>
                                <a href="personnel_hierarchy.php" class="btn btn-outline-primary ms-2">
                                    <i class="fa-solid fa-sitemap me-1"></i>
                                    Hiyerarşi Görünümü
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Manager Information Display Section -->
                <div class="card mt-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">
                            <i class="fa-solid fa-sitemap me-2"></i>
                            Yönetici Bilgileri
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php
                        try {
                            $hierarchyManager = new PersonnelHierarchy();
                            $currentManager = $hierarchyManager->getManager($personnel_id);
                            $subordinates = $hierarchyManager->getSubordinates($personnel_id);
                            $allManagers = $hierarchyManager->getAllManagers($personnel_id);
                        } catch (Exception $e) {
                            $currentManager = null;
                            $subordinates = [];
                            $allManagers = [];
                        }
                        ?>
                        
                        <div class="row">
                            <!-- Current Manager -->
                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">
                                    <i class="fa-solid fa-user-tie me-2"></i>
                                    Doğrudan Yönetici
                                </h6>
                                <?php if ($currentManager): ?>
                                    <div class="d-flex align-items-center p-3 bg-light rounded">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1"><?= htmlspecialchars($currentManager['ad'] . ' ' . $currentManager['soyad']) ?></h6>
                                            <small class="text-muted"><?= htmlspecialchars($currentManager['departman_adi'] ?? 'Departman yok') ?></small>
                                        </div>
                                        <a href="personnel_detail_sections.php?id=<?= $currentManager['personelid'] ?>" 
                                           class="btn btn-outline-primary btn-sm">
                                            <i class="fa-solid fa-eye me-1"></i>Görüntüle
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center p-3 bg-light rounded">
                                        <i class="fa-solid fa-user-slash text-muted fa-2x mb-2"></i>
                                        <p class="text-muted mb-0">Doğrudan yönetici atanmamış</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Direct Subordinates -->
                            <div class="col-md-6">
                                <h6 class="text-primary mb-3">
                                    <i class="fa-solid fa-users me-2"></i>
                                    Doğrudan Alt Personeller
                                    <span class="badge bg-primary ms-2"><?= count($subordinates) ?></span>
                                </h6>
                                <?php if (!empty($subordinates)): ?>
                                    <div class="subordinates-list">
                                        <?php foreach ($subordinates as $subordinate): ?>
                                            <div class="d-flex align-items-center p-2 bg-light rounded mb-2">
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1 small"><?= htmlspecialchars($subordinate['ad'] . ' ' . $subordinate['soyad']) ?></h6>
                                                    <small class="text-muted"><?= htmlspecialchars($subordinate['departman_adi'] ?? 'Departman yok') ?></small>
                                                </div>
                                                <a href="personnel_detail_sections.php?id=<?= $subordinate['personelid'] ?>" 
                                                   class="btn btn-outline-primary btn-sm">
                                                    <i class="fa-solid fa-eye"></i>
                                                </a>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center p-3 bg-light rounded">
                                        <i class="fa-solid fa-users text-muted fa-2x mb-2"></i>
                                        <p class="text-muted mb-0">Doğrudan alt personel yok</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Management Chain -->
                        <?php if (!empty($allManagers)): ?>
                            <div class="mt-4">
                                <h6 class="text-primary mb-3">
                                    <i class="fa-solid fa-sitemap me-2"></i>
                                    Yönetim Zinciri
                                </h6>
                                <div class="management-chain">
                                    <?php foreach ($allManagers as $index => $manager): ?>
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="badge bg-secondary me-2"><?= $index + 1 ?></span>
                                            <div class="flex-grow-1">
                                                <strong><?= htmlspecialchars($manager['ad'] . ' ' . $manager['soyad']) ?></strong>
                                                <small class="text-muted ms-2"><?= htmlspecialchars($manager['departman_adi'] ?? 'Departman yok') ?></small>
                                            </div>
                                            <a href="personnel_detail_sections.php?id=<?= $manager['personelid'] ?>" 
                                               class="btn btn-outline-secondary btn-sm">
                                                <i class="fa-solid fa-eye"></i>
                                            </a>
                                        </div>
                                        <?php if ($index < count($allManagers) - 1): ?>
                                            <div class="text-center">
                                                <i class="fa-solid fa-arrow-down text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Quick Actions -->
                        <div class="mt-4 text-center">
                            <a href="personnel_hierarchy.php" class="btn btn-primary">
                                <i class="fa-solid fa-sitemap me-1"></i>
                                Tam Hiyerarşi Görünümü
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page('Temel Bilgiler - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');               
?>

<script>
// Text normalization and validation functions
function normalizeText(input) {
    // Basic normalization - only remove excessive whitespace, preserve spaces
    let value = input.value;
    // Only replace multiple consecutive spaces/tabs/newlines with single space
    value = value.replace(/[ \t\r\n]+/g, ' ');
    // Remove leading/trailing whitespace only if it's excessive
    value = value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
    input.value = value;
}

function normalizeName(input) {
    let value = input.value;
    // Basic normalization - preserve spaces, only clean excessive whitespace
    value = value.replace(/[ \t\r\n]+/g, ' ');
    // Remove leading/trailing whitespace only if excessive
    value = value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');

    // Turkish-aware capitalization - only capitalize first letter of each word
    // Split by spaces and capitalize first letter of each word
    value = value.split(' ').map(word => {
        if (word.length === 0) return word;
        return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
    }).join(' ');

    input.value = value;
}

function normalizeNumeric(input) {
    let value = input.value;
    // Remove all non-numeric characters
    value = value.replace(/[^0-9]/g, '');
    input.value = value;
}

function validateTCNumber(input) {
    let value = input.value;
    // Remove all non-numeric characters
    value = value.replace(/[^0-9]/g, '');
    // Limit to 11 digits
    if (value.length > 11) {
        value = value.substring(0, 11);
    }
    input.value = value;
}

function normalizeEmail(input) {
    let value = input.value;
    // Remove extra whitespace
    value = value.replace(/\s+/g, '').trim();
    // Convert to lowercase
    value = value.toLowerCase();
    input.value = value;
}

function formatPhoneNumber(input) {
    let value = input.value;
    // Remove all non-numeric characters
    value = value.replace(/[^0-9]/g, '');

    // Format as Turkish phone number
    if (value.length >= 3) {
        value = value.substring(0, 4) + ' ' + value.substring(4, 7) + ' ' + value.substring(7, 9) + ' ' + value.substring(9, 11);
    }

    input.value = value.trim();
}

function normalizePhone(input) {
    let value = input.value;
    // Remove all non-numeric characters except spaces
    value = value.replace(/[^0-9\s]/g, '');
    input.value = value;
}

function formatIBAN(input) {
    let value = input.value.toUpperCase();
    // Remove all non-alphanumeric characters
    value = value.replace(/[^A-Z0-9]/g, '');

    // Format IBAN with spaces every 4 characters
    let formatted = '';
    for (let i = 0; i < value.length; i++) {
        if (i > 0 && i % 4 === 0) {
            formatted += ' ';
        }
        formatted += value[i];
    }

    input.value = formatted;
}

function normalizeIBAN(input) {
    let value = input.value.toUpperCase();
    // Remove all non-alphanumeric characters
    value = value.replace(/[^A-Z0-9]/g, '');
    input.value = value;
}

// Function to calculate age from birth date
function calculateAge(birthDate) {
    if (!birthDate) return '';

    const today = new Date();
    const birth = new Date(birthDate);

    let age = today.getFullYear() - birth.getFullYear();
    const monthDiff = today.getMonth() - birth.getMonth();

    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
        age--;
    }

    return age >= 0 ? age : '';
}

// Function to update age field
function updateAge() {
    const birthDateInput = document.getElementById('dogum_tarihi');
    const ageInput = document.getElementById('yas');

    if (birthDateInput && ageInput) {
        const age = calculateAge(birthDateInput.value);
        ageInput.value = age;
    }
}

// Add event listener to birth date input
document.addEventListener('DOMContentLoaded', function() {
    const birthDateInput = document.getElementById('dogum_tarihi');
    if (birthDateInput) {
        birthDateInput.addEventListener('change', updateAge);
        // Calculate initial age if birth date is already set
        if (birthDateInput.value) {
            updateAge();
        }
    }
});
</script>
