<?php
/**
 * Personnel Credit Cards Section
 * Edit credit card information for personnel
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/header.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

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
    // Check user_personnel_mapping to see if employee_id (kullanici_id) maps to personnel_id
    $pdo_check = DatabaseManager::getInstance()->getConnection();
    $stmt_check = $pdo_check->prepare("
        SELECT COUNT(*) as count
        FROM user_personnel_mapping
        WHERE kullanici_id = ? AND personelid = ? AND is_active = 1
    ");
    // Get the correct user ID for mapping check
    $user = $_SESSION['user'] ?? [];
    $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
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
        if (DEVELOPMENT_MODE) {
            error_log("POST data received: " . json_encode($_POST));
        }
        
        $pdo = DatabaseManager::getInstance()->getConnection('main');
        
        // Get existing data
        $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
        $stmt->execute([$personnel_id]);
        $existing_personnel = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$existing_personnel) {
            throw new Exception('Personel bulunamadı');
        }
        
        if (DEVELOPMENT_MODE) {
            error_log("Existing personnel data: " . json_encode($existing_personnel));
        }

        // Capture old credit cards data for logging (without sensitive card numbers)
        $oldCardsStmt = $pdo->prepare("SELECT kart_adi, son_kullanma_ay, son_kullanma_yil, kart_tipi, banka_adi, aktif, created_at FROM kredi_karti WHERE personelid = ?");
        $oldCardsStmt->execute([$personnel_id]);
        $oldCreditCards = $oldCardsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Delete existing credit cards
        $delete_stmt = $pdo->prepare("DELETE FROM kredi_karti WHERE personelid = ?");
        $delete_stmt->execute([$personnel_id]);
        
        if (DEVELOPMENT_MODE) {
            error_log("Deleted existing credit cards for personnel ID: {$personnel_id}");
        }
        
        // Insert new credit cards
        if (isset($_POST['kredi_kart'])) {
            $insert_stmt = $pdo->prepare("
                INSERT INTO kredi_karti (
                    personelid, kart_adi, kart_numarasi, son_kullanma_ay, 
                    son_kullanma_yil, kart_tipi, banka_adi, kart_sahibi, 
                    aciklama, aktif, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            
            foreach ($_POST['kredi_kart'] as $card) {
                if (DEVELOPMENT_MODE) {
                    error_log("Processing card: " . json_encode($card));
                }
                
                if (!empty($card['kart_adi']) && !empty($card['kart_numarasi']) && 
                    !empty($card['son_kullanma_ay']) && !empty($card['son_kullanma_yil']) && 
                    !empty($card['kart_tipi']) && !empty($card['kart_sahibi'])) {
                    
                    $aktif = isset($card['aktif']) ? 1 : 0;
                    
                    $encrypted_card_number = encrypt_credit_card($card['kart_numarasi']);
                    $encrypted_card_holder = encrypt_sensitive_string($card['kart_sahibi']);
                    $encrypted_description = !empty($card['aciklama']) ? encrypt_sensitive_string($card['aciklama']) : '';
                    
                    if (DEVELOPMENT_MODE) {
                        error_log("Encrypting credit card data for personnel ID {$personnel_id}:");
                        error_log("Card number: '{$card['kart_numarasi']}' -> encrypted length: " . strlen($encrypted_card_number));
                        error_log("Card holder: '{$card['kart_sahibi']}' -> encrypted length: " . strlen($encrypted_card_number));
                        error_log("Description: '{$card['aciklama']}' -> encrypted length: " . strlen($encrypted_description));
                    }
                    
                    $insert_stmt->execute([
                        $personnel_id,
                        $card['kart_adi'],
                        $encrypted_card_number,
                        $card['son_kullanma_ay'],
                        $card['son_kullanma_yil'],
                        $card['kart_tipi'],
                        $card['banka_adi'] ?? '',
                        $encrypted_card_holder,
                        $encrypted_description,
                        $aktif
                    ]);
                    
                    if (DEVELOPMENT_MODE) {
                        error_log("Successfully inserted credit card for personnel ID: {$personnel_id}");
                    }
                } else {
                    if (DEVELOPMENT_MODE) {
                        error_log("Skipping card due to missing required fields: " . json_encode($card));
                    }
                }
            }
        } else {
            if (DEVELOPMENT_MODE) {
                error_log("No credit card data submitted in POST");
            }
        }

        // Get new credit cards data for logging (without sensitive card numbers)
        $newCardsStmt = $pdo->prepare("SELECT kart_adi, son_kullanma_ay, son_kullanma_yil, kart_tipi, banka_adi, aktif, created_at FROM kredi_karti WHERE personelid = ?");
        $newCardsStmt->execute([$personnel_id]);
        $newCreditCards = $newCardsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Log form action (without sensitive card data)
        try {
            $additionalData = [
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'session_id' => session_id(),
                'personnel_id' => $personnel_id,
                'personnel_name' => $existing_personnel['ad'] . ' ' . $existing_personnel['soyad'],
                'old_cards_count' => count($oldCreditCards),
                'new_cards_count' => count($newCreditCards)
            ];

            $formLogger->logUpdate(
                'personnel_section_credit_cards.php',
                'personnel_credit_cards_form',
                $personnel_id,
                ['credit_cards' => $oldCreditCards],
                ['credit_cards' => $newCreditCards],
                $additionalData
            );
        } catch (Exception $logError) {
            error_log("FormVersionLogger error in personnel_section_credit_cards.php: " . $logError->getMessage());
        }

        $success_message = "Kredi kartı bilgileri başarıyla güncellendi.";
        
    } catch (Exception $e) {
        $error_message = "Güncelleme sırasında hata oluştu: " . $e->getMessage();
        error_log("Personnel credit cards update error: " . $e->getMessage());
        
        if (DEVELOPMENT_MODE) {
            error_log("Full error details: " . $e->getTraceAsString());
        }
    }
}

// Load personnel data
try {
    $pdo = DatabaseManager::getInstance()->getConnection('main');
    
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$personnel_id]);
    $personnel = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$personnel) {
        header('Location: personnel_list.php');
        exit;
    }
    
    // Load credit cards
    $kredi_kartlari = [];
    try {
        $stmt = $pdo->prepare("SELECT * FROM kredi_karti WHERE personelid = ? ORDER BY kart_adi");
        $stmt->execute([$personnel_id]);
        $kredi_kartlari = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Decrypt sensitive data
        foreach ($kredi_kartlari as &$card) {
            if (!empty($card['kart_numarasi'])) {
                $decrypted_number = decrypt_credit_card($card['kart_numarasi']);
                if ($decrypted_number !== null) {
                    $card['kart_numarasi'] = $decrypted_number;
                }
            }
            
            if (!empty($card['kart_sahibi'])) {
                $decrypted_holder = decrypt_sensitive_string($card['kart_sahibi']);
                if ($decrypted_holder !== null) {
                    $card['kart_sahibi'] = $decrypted_holder;
                }
            }
            
            if (!empty($card['aciklama'])) {
                $decrypted_desc = decrypt_sensitive_string($card['aciklama']);
                if ($decrypted_desc !== null) {
                    $card['aciklama'] = $decrypted_desc;
                }
            }
        }
        unset($card);
        
    } catch (Exception $e) {
        error_log("Error loading credit cards: " . $e->getMessage());
    }
    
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
                            <h4 class="mb-1">Kredi Kartları</h4>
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
                    
                    <?php if (DEVELOPMENT_MODE): ?>
                    <div class="alert alert-secondary">
                        <h6>Debug Bilgileri</h6>
                        <p class="mb-1"><strong>Personel ID:</strong> <?= $personnel_id ?></p>
                        <p class="mb-1"><strong>Personel Adı:</strong> <?= htmlspecialchars($personnel['ad'] ?? 'NULL') ?></p>
                        <p class="mb-0"><strong>Kredi Kartı Sayısı:</strong> <?= count($kredi_kartlari) ?></p>
                        <?php if (!empty($kredi_kartlari)): ?>
                        <hr class="my-2">
                        <h6>Kredi Kartı Verileri:</h6>
                        <?php foreach($kredi_kartlari as $i => $card): ?>
                        <div class="border rounded p-2 mb-2 bg-white">
                            <small><strong>Kart #<?= $i + 1 ?></strong></small>
                            <div class="row g-2">
                                <div class="col-6"><small><strong>kart_adi:</strong> <?= htmlspecialchars($card['kart_adi'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>kart_numarasi:</strong> <?= htmlspecialchars($card['kart_numarasi'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>kart_sahibi:</strong> <?= htmlspecialchars($card['kart_sahibi'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>aciklama:</strong> <?= htmlspecialchars($card['aciklama'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>son_kullanma_ay:</strong> <?= htmlspecialchars($card['son_kullanma_ay'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>son_kullanma_yil:</strong> <?= htmlspecialchars($card['son_kullanma_yil'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>kart_tipi:</strong> <?= htmlspecialchars($card['kart_tipi'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>banka_adi:</strong> <?= htmlspecialchars($card['banka_adi'] ?? 'NULL') ?></small></div>
                                <div class="col-6"><small><strong>aktif:</strong> <?= htmlspecialchars($card['aktif'] ?? 'NULL') ?></small></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <form method="post" class="needs-validation" novalidate>
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">Kredi Kartı Bilgileri</h5>
                                <button type="button" onclick="addKrediKart()" class="btn btn-primary btn-sm">
                                    Yeni Kart Ekle
                                </button>
                            </div>
                            
                            <div id="kredi-kart-container">
                                <?php if (!empty($kredi_kartlari)): foreach($kredi_kartlari as $i=>$row): ?>
                                <div class="kredi-kart-row border p-3 mb-3 bg-light">
                                    <div class="row g-3">
                                        <div class="col-md-3">
                                            <label class="form-label">Kart Adı</label>
                                            <input type="text" class="form-control"
                                                   name="kredi_kart[<?= $i ?>][kart_adi]"
                                                   value="<?= htmlspecialchars($row['kart_adi'] ?? '') ?>"
                                                   placeholder="Kart adı"
                                                   maxlength="50"
                                                   oninput="this.value = this.value.trimStart()"
                                                   required>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Kart Numarası</label>
                                            <input type="text" class="form-control"
                                                   name="kredi_kart[<?= $i ?>][kart_numarasi]"
                                                   value="<?= htmlspecialchars($row['kart_numarasi'] ?? '') ?>"
                                                   placeholder="Kart numarası"
                                                   maxlength="25"
                                                   oninput="this.value = this.value.replace(/[^0-9\s-]/g, '').trimStart()"
                                                   required>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Son Kullanma Ay</label>
                                            <select name="kredi_kart[<?= $i ?>][son_kullanma_ay]" class="form-select" required>
                                                <option value="">Ay</option>
                                                <?php for($m=1; $m<=12; $m++): ?>
                                                <option value="<?= sprintf('%02d', $m) ?>" <?= (($row['son_kullanma_ay'] ?? '') == sprintf('%02d', $m)) ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Son Kullanma Yıl</label>
                                            <select name="kredi_kart[<?= $i ?>][son_kullanma_yil]" class="form-select" required>
                                                <option value="">Yıl</option>
                                                <?php for($y=date('Y'); $y<=date('Y')+10; $y++): ?>
                                                <option value="<?= $y ?>" <?= (($row['son_kullanma_yil'] ?? '') == $y) ? 'selected' : '' ?>><?= $y ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Kart Tipi</label>
                                            <select name="kredi_kart[<?= $i ?>][kart_tipi]" class="form-select" required>
                                                <option value="">Kart Tipi</option>
                                                <option value="Visa" <?= (($row['kart_tipi'] ?? '') === 'Visa') ? 'selected' : '' ?>>Visa</option>
                                                <option value="MasterCard" <?= (($row['kart_tipi'] ?? '') === 'MasterCard') ? 'selected' : '' ?>>MasterCard</option>
                                                <option value="Troy" <?= (($row['kart_tipi'] ?? '') === 'Troy') ? 'selected' : '' ?>>Troy</option>
                                                <option value="Diğer" <?= (($row['kart_tipi'] ?? '') === 'Diğer') ? 'selected' : '' ?>>Diğer</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Banka Adı</label>
                                            <input type="text" class="form-control"
                                                   name="kredi_kart[<?= $i ?>][banka_adi]"
                                                   value="<?= htmlspecialchars($row['banka_adi'] ?? '') ?>"
                                                   placeholder="Banka adı"
                                                   maxlength="100"
                                                   oninput="this.value = this.value.trimStart()">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Kart Sahibi</label>
                                            <input type="text" class="form-control"
                                                   name="kredi_kart[<?= $i ?>][kart_sahibi]"
                                                   value="<?= htmlspecialchars($row['kart_sahibi'] ?? '') ?>"
                                                   placeholder="Kart sahibi"
                                                   maxlength="100"
                                                   oninput="this.value = this.value.trimStart()"
                                                   required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Açıklama</label>
                                            <input type="text" class="form-control"
                                                   name="kredi_kart[<?= $i ?>][aciklama]"
                                                   value="<?= htmlspecialchars($row['aciklama'] ?? '') ?>"
                                                   placeholder="Açıklama"
                                                   maxlength="200"
                                                   oninput="this.value = this.value.trimStart()">
                                        </div>
                                        <div class="col-md-2">
                                            <div class="form-check">
                                                <input type="checkbox" name="kredi_kart[<?= $i ?>][aktif]" value="1" class="form-check-input" <?= (($row['aktif'] ?? 0) == 1) ? 'checked' : '' ?>>
                                                <label class="form-check-label">Aktif</label>
                                            </div>
                                        </div>
                                        <div class="col-md-1 d-flex align-items-end">
                                            <button type="button" onclick="this.closest('.kredi-kart-row').remove()" 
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
function addKrediKart() {
    const container = document.getElementById('kredi-kart-container');
    const index = container.children.length;
    
    const newRow = document.createElement('div');
    newRow.className = 'kredi-kart-row border p-3 mb-3 bg-light';
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Kart Adı</label>
                <input type="text" class="form-control"
                       name="kredi_kart[${index}][kart_adi]"
                       placeholder="Kart adı"
                       maxlength="50"
                       oninput="this.value = this.value.trimStart()"
                       required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Kart Numarası</label>
                <input type="text" class="form-control"
                       name="kredi_kart[${index}][kart_numarasi]"
                       placeholder="Kart numarası"
                       maxlength="25"
                       oninput="this.value = this.value.replace(/[^0-9\s-]/g, '').trimStart()"
                       required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Son Kullanma Ay</label>
                <select name="kredi_kart[${index}][son_kullanma_ay]" class="form-select" required>
                    <option value="">Ay</option>
                    ${generateMonthOptions()}
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Son Kullanma Yıl</label>
                <select name="kredi_kart[${index}][son_kullanma_yil]" class="form-select" required>
                    <option value="">Yıl</option>
                    ${generateYearOptions()}
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Kart Tipi</label>
                <select name="kredi_kart[${index}][kart_tipi]" class="form-select" required>
                    <option value="">Kart Tipi</option>
                    <option value="Visa">Visa</option>
                    <option value="MasterCard">MasterCard</option>
                    <option value="Troy">Troy</option>
                    <option value="Diğer">Diğer</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Banka Adı</label>
                <input type="text" class="form-control"
                       name="kredi_kart[${index}][banka_adi]"
                       placeholder="Banka adı"
                       maxlength="100"
                       oninput="this.value = this.value.trimStart()">
            </div>
            <div class="col-md-3">
                <label class="form-label">Kart Sahibi</label>
                <input type="text" class="form-control"
                       name="kredi_kart[${index}][kart_sahibi]"
                       placeholder="Kart sahibi"
                       maxlength="100"
                       oninput="this.value = this.value.trimStart()"
                       required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Açıklama</label>
                <input type="text" class="form-control"
                       name="kredi_kart[${index}][aciklama]"
                       placeholder="Açıklama"
                       maxlength="200"
                       oninput="this.value = this.value.trimStart()">
            </div>
            <div class="col-md-2">
                <div class="form-check">
                    <input type="checkbox" name="kredi_kart[${index}][aktif]" value="1" class="form-check-input" checked>
                    <label class="form-check-label">Aktif</label>
                </div>
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" onclick="this.closest('.kredi-kart-row').remove()" 
                        class="btn btn-outline-danger btn-sm">
                    Sil
                </button>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
}

function generateMonthOptions() {
    let options = '';
    for (let m = 1; m <= 12; m++) {
        const month = m.toString().padStart(2, '0');
        options += `<option value="${month}">${month}</option>`;
    }
    return options;
}

function generateYearOptions() {
    let options = '';
    const currentYear = new Date().getFullYear();
    for (let y = currentYear; y <= currentYear + 10; y++) {
        options += `<option value="${y}">${y}</option>`;
    }
    return options;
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
render_full_page('Kredi Kartları - ' . $personnel['ad'] . ' ' . $personnel['soyad'], $content, true, 'personnel_edit_sections.php?id=' . $personnel_id, true, '', 'container');
?>
