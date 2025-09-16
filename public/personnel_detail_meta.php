<?php
/**
 * YUNUS ERP HR System - Personnel Basic Info Detail View
 * Shows basic personnel information in a clean, view-only format
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
$config = Config::getInstance();

// Local fallback for decrypt_sensitive_data if not available on target environment
if (!function_exists('decrypt_sensitive_data')) {
    function decrypt_sensitive_data($encrypted) {
        if ($encrypted === '' || $encrypted === null) return '';
        $config = Config::getInstance();
        $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
        if (empty($key)) return $encrypted;
        $cipher = 'AES-256-CBC';
        $ivlen = openssl_cipher_iv_length($cipher);
        $data = base64_decode($encrypted, true);
        if ($data === false) return $encrypted;
        $iv = substr($data, 0, $ivlen);
        $ciphertext = substr($data, $ivlen);
        $plain = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        return ($plain === false) ? $encrypted : $plain;
    }
}

if (!defined('DEVELOPMENT_MODE')) define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));

session_start();

// Auth & Permission check
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_update = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);

if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>";
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<div class='alert alert-danger'>Geçersiz isteğiniz.</div><a href='personnel_list.php' class='btn btn-secondary'>Listeye dön</a>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/PersonnelHierarchy.php';
require_once __DIR__ . '/../includes/header.php';

// Safe htmlspecialchars function to handle arrays, null, and other data types
function safe_htmlspecialchars($value) {
    if ($value === null) {
        return '';
    }
    if (is_array($value)) {
        return htmlspecialchars(json_encode($value));
    }
    return htmlspecialchars((string)$value);
}

// Function to calculate seniority from work history
if (!function_exists('calculate_work_history_seniority')) {
    function calculate_work_history_seniority($pdo, $personnel_id) {
        try {
            // Get personnel data
            $stmt = $pdo->prepare("SELECT freeentry FROM personel WHERE personelid = ?");
            $stmt->execute([$personnel_id]);
            $personnel = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$personnel) return false;

            $freeentry = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];
            $is_gecmisi = $freeentry['is_gecmisi'] ?? [];

            $total_days = 0;

            // Calculate total seniority from all work history entries
            foreach ($is_gecmisi as $work) {
                if (!empty($work['ise_giris_tarihi']) && !empty($work['isten_cikis_tarihi'])) {
                    $start_date = strtotime($work['ise_giris_tarihi']);
                    $end_date = strtotime($work['isten_cikis_tarihi']);

                    if ($start_date && $end_date && $end_date > $start_date) {
                        $work_days = ceil(($end_date - $start_date) / (60 * 60 * 24));
                        $total_days += $work_days;
                    }
                }
            }

            // Calculate example_company tenure if available
            if (!empty($freeentry['example_company_ise_giris_tarihi'])) {
                $example_company_start = strtotime($freeentry['example_company_ise_giris_tarihi']);
                $example_company_end = !empty($freeentry['example_company_isten_cikis_tarihi']) ?
                          strtotime($freeentry['example_company_isten_cikis_tarihi']) :
                          time(); // Current time if still employed

                if ($example_company_start && $example_company_end && $example_company_end > $example_company_start) {
                    $example_company_days = ceil(($example_company_end - $example_company_start) / (60 * 60 * 24));
                    $total_days += $example_company_days;
                }
            }

            // Convert total days to years, months, days
            $total_years = floor($total_days / 365);
            $remaining_days = $total_days % 365;
            $total_months = floor($remaining_days / 30);
            $total_remaining_days = $remaining_days % 30;

            $seniority_text = '';
            if ($total_years > 0) $seniority_text .= $total_years . ' yıl ';
            if ($total_months > 0) $seniority_text .= $total_months . ' ay ';
            if ($total_remaining_days > 0) $seniority_text .= $total_remaining_days . ' gün';

            $seniority_text = trim($seniority_text);

            // Update the database with calculated seniority
            $freeentry['toplam_kidem'] = $seniority_text;
            $freeentry['example_company_oncesi_deneyim'] = calculate_pre_example_company_experience($is_gecmisi);
            $freeentry['example_company_deneyim'] = calculate_example_company_experience($freeentry);
            $freeentry['last_seniority_calculation'] = date('Y-m-d H:i:s');

            // Check if kidem_suresi column exists before updating
            try {
                $column_check = $pdo->query("SHOW COLUMNS FROM personel LIKE 'kidem_suresi'");
                $column_exists = $column_check && $column_check->rowCount() > 0;

                if ($column_exists) {
                    $update_stmt = $pdo->prepare("UPDATE personel SET freeentry = ?, kidem_suresi = ? WHERE personelid = ?");
                    $update_stmt->execute([json_encode($freeentry), $seniority_text, $personnel_id]);
                } else {
                    // Only update freeentry if kidem_suresi column doesn't exist
                    $update_stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
                    $update_stmt->execute([json_encode($freeentry), $personnel_id]);
                    error_log("kidem_suresi column not found in personel table, only updated freeentry for personnel ID: $personnel_id");
                }
            } catch (Exception $e) {
                // Fallback: try to update only freeentry
                try {
                    $update_stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
                    $update_stmt->execute([json_encode($freeentry), $personnel_id]);
                    error_log("Fallback update successful for personnel ID: $personnel_id after column check failed: " . $e->getMessage());
                } catch (Exception $fallback_e) {
                    error_log("Failed to update personnel record ID: $personnel_id - " . $fallback_e->getMessage());
                }
            }

            return $seniority_text;

        } catch (Exception $e) {
            error_log("Error calculating work history seniority: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('calculate_pre_example_company_experience')) {
    function calculate_pre_example_company_experience($is_gecmisi) {
        $total_days = 0;

        foreach ($is_gecmisi as $work) {
            if (!empty($work['ise_giris_tarihi']) && !empty($work['isten_cikis_tarihi'])) {
                $start_date = strtotime($work['ise_giris_tarihi']);
                $end_date = strtotime($work['isten_cikis_tarihi']);

                if ($start_date && $end_date && $end_date > $start_date) {
                    $work_days = ceil(($end_date - $start_date) / (60 * 60 * 24));
                    $total_days += $work_days;
                }
            }
        }

        $years = floor($total_days / 365);
        $months = floor(($total_days % 365) / 30);

        $experience_text = '';
        if ($years > 0) $experience_text .= $years . ' yıl ';
        if ($months > 0) $experience_text .= $months . ' ay ';
        return trim($experience_text) ?: '0 yıl';
    }
}

if (!function_exists('calculate_example_company_experience')) {
    function calculate_example_company_experience($freeentry) {
        if (empty($freeentry['example_company_ise_giris_tarihi'])) {
            return '0 yıl';
        }

        $example_company_start = strtotime($freeentry['example_company_ise_giris_tarihi']);
        $example_company_end = !empty($freeentry['example_company_isten_cikis_tarihi']) ?
                  strtotime($freeentry['example_company_isten_cikis_tarihi']) :
                  time(); // Current time if still employed

        if (!$example_company_start || !$example_company_end || $example_company_end <= $example_company_start) {
            return '0 yıl';
        }

        $example_company_days = ceil(($example_company_end - $example_company_start) / (60 * 60 * 24));
        $years = floor($example_company_days / 365);
        $months = floor(($example_company_days % 365) / 30);

        $experience_text = '';
        if ($years > 0) $experience_text .= $years . ' yıl ';
        if ($months > 0) $experience_text .= $months . ' ay ';
        return trim($experience_text) ?: '0 yıl';
    }
}

if (!function_exists('calculate_age')) {
    function calculate_age($birth_date) {
        if (empty($birth_date)) {
            return null;
        }

        try {
            $birth = new DateTime($birth_date);
            $today = new DateTime();
            $age = $today->diff($birth);

            return $age->y;
        } catch (Exception $e) {
            error_log("Error calculating age for birth date: $birth_date - " . $e->getMessage());
            return null;
        }
    }
}

// Function to render notes array in a user-friendly format
function render_notes($notes) {
    if (empty($notes)) {
        return '';
    }

    // If notes is a string, try to decode it as JSON
    if (is_string($notes)) {
        $decoded = json_decode($notes, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $notes = $decoded;
        } else {
            // If it's not JSON, treat it as plain text
            return nl2br(safe_htmlspecialchars($notes));
        }
    }

    // If notes is not an array, return as string
    if (!is_array($notes)) {
        return nl2br(safe_htmlspecialchars((string)$notes));
    }

    // Render array of notes
    $html = '<div class="notes-list">';
    foreach ($notes as $index => $note) {
        if (is_array($note)) {
            $html .= '<div class="note-item border rounded p-3 mb-3 bg-light">';
            $html .= '<div class="row g-2">';

            // Note text
            if (isset($note['not_metni'])) {
                $html .= '<div class="col-12">';
                $html .= '<div class="fw-bold mb-2">' . safe_htmlspecialchars($note['not_metni']) . '</div>';
                $html .= '</div>';
            }

            // Note details in a smaller row
            $html .= '<div class="col-12">';
            $html .= '<div class="row g-2">';

            if (isset($note['not_tipi'])) {
                $html .= '<div class="col-md-3 col-sm-6">';
                $html .= '<small class="text-muted d-block">Not Tipi</small>';
                $html .= '<span class="badge bg-secondary">' . safe_htmlspecialchars($note['not_tipi']) . '</span>';
                $html .= '</div>';
            }

            if (isset($note['onem_derecesi'])) {
                $importance_class = 'bg-primary-blue';
                if ($note['onem_derecesi'] === 'Yüksek') {
                    $importance_class = 'bg-dark-navy';
                } elseif ($note['onem_derecesi'] === 'Orta') {
                    $importance_class = 'bg-medium-gray';
                }
                $html .= '<div class="col-md-3 col-sm-6">';
                $html .= '<small class="text-muted d-block">Önem Derecesi</small>';
                $html .= '<span class="badge ' . $importance_class . '">' . safe_htmlspecialchars($note['onem_derecesi']) . '</span>';
                $html .= '</div>';
            }

            if (isset($note['tarih'])) {
                $html .= '<div class="col-md-3 col-sm-6">';
                $html .= '<small class="text-muted d-block">Tarih</small>';
                $html .= '<span class="text-dark-navy">' . safe_htmlspecialchars($note['tarih']) . '</span>';
                $html .= '</div>';
            }

            if (isset($note['kategori'])) {
                $html .= '<div class="col-md-3 col-sm-6">';
                $html .= '<small class="text-muted d-block">Kategori</small>';
                $html .= '<span class="text-dark-navy">' . safe_htmlspecialchars($note['kategori']) . '</span>';
                $html .= '</div>';
            }

            $html .= '</div>';
            $html .= '</div>';

            $html .= '</div>';
            $html .= '</div>';
        } else {
            // If note is not an array, display as plain text
            $html .= '<div class="note-item border rounded p-3 mb-3 bg-light">';
            $html .= '<div class="fw-bold">' . safe_htmlspecialchars((string)$note) . '</div>';
            $html .= '</div>';
        }
    }
    $html .= '</div>';

    return $html;
}

log_page_access('personnel_detail_meta', [
    'action' => 'view',
    'personnel_id' => $id,
    'user_id' => $_SESSION['employee_id'],
    'permissions' => array_keys($permissions ?? [])
]);

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Resolve whether requested record is the current user's own personnel record
    $isSelf = false;
    try {
        $user = $_SESSION['user'] ?? [];
        $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
        $current_personel_id = null;
        if ($session_user_id) {
            try {
                $col = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
                if ($col && $col->rowCount() > 0) {
                    $st = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                }
            } catch (Exception $e) {}
            if (!$current_personel_id) {
                try {
                    $tbl = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'");
                    if ($tbl && $tbl->rowCount() > 0) {
                        $st = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id = ? AND is_active = 1 LIMIT 1");
                        $st->execute([$session_user_id]);
                        $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                    }
                } catch (Exception $e) {}
            }
            if (!$current_personel_id) {
                try {
                    $st = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id') = ? LIMIT 1");
                    $st->execute([$session_user_id]);
                    $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                } catch (Exception $e) {}
            }
            $isSelf = ($current_personel_id && (int)$current_personel_id === (int)$id);
        }
    } catch (Exception $e) { $isSelf = false; }

    if (!$can_read_any && $can_read_self && !$isSelf) {
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT p.*, d.ad AS departman_adi, m.ad AS manager_ad, m.soyad AS manager_soyad
        FROM personel p
        LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
        LEFT JOIN personel m ON p.manager_id = m.personelid
        WHERE p.personelid = ?
    ");
    $stmt->execute([$id]);
    $personel = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$personel) {
        echo "<h2>Personel bulunamadı.</h2><a href='personnel_list.php' class='btn btn-secondary'>Listeye dön</a>";
        exit;
    }

    $personel['departman_adi'] = empty($personel['departman_adi']) ? 'Belirtilmemiş' : $personel['departman_adi'];
    $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
    
    // Decrypt sensitive data for display
    if (isset($personel['tc_kimlik_no'])) {
        if (DEVELOPMENT_MODE) error_log("TC Kimlik No before decryption: '" . $personel['tc_kimlik_no'] . "'");
        $original_tc = $personel['tc_kimlik_no'];
        $decrypted_tc = decrypt_sensitive_string($personel['tc_kimlik_no']);
        if ($decrypted_tc !== null) $personel['tc_kimlik_no'] = $decrypted_tc;
        else error_log("Failed to decrypt TC Kimlik No for personnel ID {$id}, encrypted: '{$original_tc}'");
        if (DEVELOPMENT_MODE) error_log("TC Kimlik No decrypted: '" . $original_tc . "' -> '" . $personel['tc_kimlik_no'] . "'");
    }
    
    if (isset($personel['sicil_no'])) {
        if (DEVELOPMENT_MODE) error_log("Sicil No before decryption: '" . $personel['sicil_no'] . "'");
        $original_sicil = $personel['sicil_no'];
        $decrypted_sicil = decrypt_sensitive_string($personel['sicil_no']);
        if ($decrypted_sicil !== null) $personel['sicil_no'] = $decrypted_sicil;
        else error_log("Failed to decrypt Sicil No for personnel ID {$id}, encrypted: '{$original_sicil}'");
        if (DEVELOPMENT_MODE) error_log("Sicil No decrypted: '" . $original_sicil . "' -> '" . $personel['sicil_no'] . "'");
    }
    
    // Decrypt sensitive freeentry fields for display
    $sensitive_fields = ['iban_hesap_no', 'kisisel_iban_hesaplari', 'kisisel_cep_no', 'sirket_cep_no', 'mail_adres'];
    foreach ($sensitive_fields as $k) {
        if (!empty($freeentry[$k]) && ($d = decrypt_sensitive_data($freeentry[$k])) !== '') {
            $freeentry[$k] = $d;
        }
    }
    
    $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';

    // Calculate and update seniority and age when viewing personnel details
    try {
        $calculated_seniority = calculate_work_history_seniority($pdo, $id);
        if ($calculated_seniority !== false) {
            // Reload freeentry to get updated data, but preserve decrypted sensitive fields
            $reload_stmt = $pdo->prepare("SELECT freeentry FROM personel WHERE personelid = ?");
            $reload_stmt->execute([$id]);
            $reloaded = $reload_stmt->fetch(PDO::FETCH_ASSOC);
            if ($reloaded) {
                $new_freeentry = json_decode($reloaded['freeentry'] ?? '{}', true) ?: [];
                // Preserve the decrypted sensitive fields
                $sensitive_fields = ['iban_hesap_no', 'kisisel_iban_hesaplari', 'kisisel_cep_no', 'sirket_cep_no', 'mail_adres'];
                foreach ($sensitive_fields as $field) {
                    if (!empty($freeentry[$field])) {
                        $new_freeentry[$field] = $freeentry[$field];
                    }
                }
                $freeentry = $new_freeentry;
            }
        }

        // Calculate age if birth date exists
        if (!empty($personel['dogum_tarihi'])) {
            $calculated_age = calculate_age($personel['dogum_tarihi']);
            if ($calculated_age !== null && (!isset($freeentry['yas']) || $freeentry['yas'] != $calculated_age)) {
                $freeentry['yas'] = $calculated_age;

                // Update database with calculated age
                try {
                    $age_update_stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
                    $age_update_stmt->execute([json_encode($freeentry), $id]);
                } catch (Exception $age_e) {
                    error_log("Error updating age calculation: " . $age_e->getMessage());
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error updating seniority calculation on view: " . $e->getMessage());
    }

    if ($hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []) || ($isSelf && in_array('view_my_personnel_details_hr', $permissions ?? []))) {
        $personel['tc_kimlik_no'] = decrypt_string($personel['tc_kimlik_no']);
    } else {
        $personel['tc_kimlik_no'] = '***';
    }

} catch (Exception $e) {
    error_log("Meta detail view error: " . $e->getMessage());
    echo "<div class='alert alert-danger'>Veri yükleme hatası: " . htmlspecialchars($e->getMessage()) . "</div>";
    exit;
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
                            <p class="mb-0">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                            <?php
                            // Display manager information if available
                            if (!empty($personel['manager_id'])) {
                                try {
                                    $hierarchyManager = new PersonnelHierarchy();
                                    $manager = $hierarchyManager->getManager($id);
                                    if ($manager) {
                                        echo '<small class="text-light"><i class="fa-solid fa-user-tie me-1"></i>Yönetici: ' . htmlspecialchars($manager['ad'] . ' ' . $manager['soyad']) . '</small>';
                                    }
                                } catch (Exception $e) {
                                    // Silently handle error
                                }
                            }
                            ?>
                        </div>
                        <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-light">
                            <i class="fas fa-arrow-left"></i> Detay Menüsüne Dön
                        </a>
                    </div>
                </div>



                <div class="card-body">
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
                                            <label class="form-label fw-bold">Ad</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['ad']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Soyad</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['soyad']) ?></p>
                                        </div>
                                        <?php if ($can_read_any || $isSelf): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">TC Kimlik No</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['tc_kimlik_no'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">SGK/Sigorta No</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['sicil_no']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Cinsiyet</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['cinsiyet']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Doğum Tarihi</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['dogum_tarihi']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Medeni Durum</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['medeni_durum']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Kan Grubu</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['kan_grubu'] ?? $freeentry['kan_grubu'] ?? 'Belirtilmemiş') ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Engellilik Durumu</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['engellilik_durumu']) ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ek Kişisel Bilgiler -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Ek Kişisel Bilgiler</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <?php if (isset($freeentry['yas'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Yaş</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['yas']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['cocuk_sayisi'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Çocuk Sayısı</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['cocuk_sayisi']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['dogum_yeri_il'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Doğum Yeri İl</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['dogum_yeri_il']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['dogum_yeri_ilce'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Doğum Yeri İlçe</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['dogum_yeri_ilce']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['bulundugu_yaka'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Bulunduğu Yaka</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['bulundugu_yaka']) ?></p>
                                        </div>
                                        <?php endif; ?>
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
                                            <label class="form-label fw-bold">Mevcut Çalışma Durumu</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['mevcut_calisma_durumu']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Departman</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['departman_adi']) ?></p>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Pozisyon/Rol</label>
                                            <p class="mb-0"><?= htmlspecialchars($personel['position']) ?></p>
                                        </div>
                                        <?php if (isset($freeentry['calisma_sekli'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Çalışma Şekli</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['calisma_sekli']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['company_bolum'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Şirket Bölümü</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['company_bolum']) ?></p>
                                        </div>
                                        <?php endif; ?>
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
                                        <?php if (isset($freeentry['sirket_hatti_var_mi'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Şirket Hattı Var mı?</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['sirket_hatti_var_mi']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['sirket_cep_no'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Şirket Cep No</label>
                                            <p class="mb-0"><?= getPhoneDisplayValue($freeentry['sirket_cep_no'], $permissions) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['kisisel_cep_no'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Kişisel Cep No</label>
                                            <p class="mb-0"><?= getPhoneDisplayValue($freeentry['kisisel_cep_no'], $permissions) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['mail_adres'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Mail Adres</label>
                                            <p class="mb-0"><?= getEmailDisplayValue($freeentry['mail_adres'], $permissions) ?></p>
                                        </div>
                                        <?php endif; ?>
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
                                        <?php if (isset($freeentry['sigortalilik_durumu'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Sigortalılık Durumu</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['sigortalilik_durumu']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['iban_hesap_no'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">IBAN Hesap No</label>
                                            <p class="mb-0"><?= getIBANDisplayValue($freeentry['iban_hesap_no'], $permissions) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['kisisel_iban_hesaplari'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Kişisel IBAN Hesapları</label>
                                            <p class="mb-0"><?= getIBANDisplayValue($freeentry['kisisel_iban_hesaplari'], $permissions) ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- example_company İş Tarihleri -->
                        <div class="col-md-6">
                            <div class="card h-100 border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">example_company İş Tarihleri</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <?php if (isset($freeentry['example_company_ise_giris_tarihi'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">example_company İşe Giriş Tarihi</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['example_company_ise_giris_tarihi']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (isset($freeentry['example_company_isten_cikis_tarihi'])): ?>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">example_company İşten Çıkış Tarihi</label>
                                            <p class="mb-0"><?= safe_htmlspecialchars($freeentry['example_company_isten_cikis_tarihi']) ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Önceki Pozisyonlar -->
                        <?php
                        $onceki_pozisyonlar = $freeentry['onceki_pozisyonlar'] ?? [];
                        if (!empty($onceki_pozisyonlar)):
                            $departman_names = [];
                            try {
                                $dept_stmt = $pdo->prepare("SELECT departmanid, ad FROM departman");
                                $dept_stmt->execute();
                                while ($dept = $dept_stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $departman_names[$dept['departmanid']] = $dept['ad'];
                                }
                            } catch (Exception $e) {
                                error_log("Error loading departments: " . $e->getMessage());
                            }
                        ?>
                        <div class="col-12">
                            <div class="card border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Şirketteki Önceki Pozisyonları</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <?php foreach ($onceki_pozisyonlar as $pozisyon): ?>
                                        <div class="col-md-6">
                                            <div class="card border-primary-blue">
                                                <div class="card-body">
                                                    <div class="row g-2">
                                                        <div class="col-6">
                                                            <small class="text-muted">Başlangıç:</small>
                                                            <p class="mb-0"><?= safe_htmlspecialchars($pozisyon['baslangic_tarihi'] ?? 'Belirtilmemiş') ?></p>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Bitiş:</small>
                                                            <p class="mb-0"><?= safe_htmlspecialchars($pozisyon['bitis_tarihi'] ?? 'Belirtilmemiş') ?></p>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Departman:</small>
                                                            <p class="mb-0"><?= safe_htmlspecialchars($departman_names[$pozisyon['departman_id']] ?? 'Belirtilmemiş') ?></p>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Pozisyon:</small>
                                                            <p class="mb-0"><?= safe_htmlspecialchars($pozisyon['pozisyon_adi'] ?? 'Belirtilmemiş') ?></p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- İş Geçmişi -->
                        <?php
                        $freeentry_is_gecmisi = [];
                        try {
                            $freeentry_is_gecmisi = $freeentry['is_gecmisi'] ?? [];
                            if (!is_array($freeentry_is_gecmisi)) {
                                $freeentry_is_gecmisi = [];
                            }
                        } catch (Exception $e) {
                            $freeentry_is_gecmisi = [];
                            error_log("Error loading freeentry work history for personnel ID $id: " . $e->getMessage());
                        }
                        if(!empty($freeentry_is_gecmisi)): ?>
                        <div class="col-12">
                            <div class="card border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">İş Geçmişi</h3>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <?php foreach((array)$freeentry_is_gecmisi as $is): ?>
                                        <div class="col-md-6">
                                            <div class="card border-primary-blue">
                                                <div class="card-body">
                                                    <div class="row g-2">
                                                        <div class="col-6">
                                                            <small class="text-muted">Firma Adı</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['firma_adi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Ülke</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['ulke']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Şehir</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['sehir']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">İşe Giriş Tarihi</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['ise_giris_tarihi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">İşten Çıkış Tarihi</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['isten_cikis_tarihi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Hesaplanan Kıdem</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['calculated_kidem_suresi'] ?? $is['kidem_suresi'] ?? 'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Pozisyon</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['pozisyon']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <?php if(!empty($is['aciklama'])): ?>
                                                        <div class="col-12">
                                                            <small class="text-muted">Açıklama</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['aciklama']) ?></div>
                                                        </div>
                                                        <?php endif; ?>
                                                        <?php if(!empty($is['gorev_tanimi'])): ?>
                                                        <div class="col-12">
                                                            <small class="text-muted">Görev Tanımı</small>
                                                            <div class="fw-bold"><?= safe_htmlspecialchars($is['gorev_tanimi']) ?></div>
                                                        </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Yıllık İzin Özeti -->
                        <div class="col-12">
                            <div class="card border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0"><i class="fas fa-calendar-alt"></i> Yıllık İzin Özeti</h3>
                                </div>
                                <div class="card-body">
                                    <?php
                                    // Calculate and display annual leave summary
                                    $leave_summary = calculateAnnualLeaveSummary($pdo, $id);
                                    echo renderAnnualLeaveSummary($leave_summary);
                                    ?>
                                </div>
                            </div>
                        </div>

                        <!-- Manager Information Section -->
                        <div class="col-12">
                            <div class="card border-info">
                                <div class="card-header bg-info text-white">
                                    <h3 class="h5 mb-0">
                                        <i class="fa-solid fa-sitemap me-2"></i>
                                        Yönetici Bilgileri
                                    </h3>
                                </div>
                                <div class="card-body">
                                    <?php
                                    try {
                                        $hierarchyManager = new PersonnelHierarchy();
                                        $currentManager = $hierarchyManager->getManager($id);
                                        $subordinates = $hierarchyManager->getSubordinates($id);
                                        $allManagers = $hierarchyManager->getAllManagers($id);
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
                                                    <a href="personnel_detail_meta.php?id=<?= $currentManager['personelid'] ?>" 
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
                                                <div class="subordinates-list overflow-auto">
                                                    <?php foreach ($subordinates as $subordinate): ?>
                                                        <div class="d-flex align-items-center p-2 bg-light rounded mb-2">
                                                            <div class="flex-grow-1">
                                                                <h6 class="mb-1 small"><?= htmlspecialchars($subordinate['ad'] . ' ' . $subordinate['soyad']) ?></h6>
                                                                <small class="text-muted"><?= htmlspecialchars($subordinate['departman_adi'] ?? 'Departman yok') ?></small>
                                                            </div>
                                                            <a href="personnel_detail_meta.php?id=<?= $subordinate['personelid'] ?>" 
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
                                                        <a href="personnel_detail_meta.php?id=<?= $manager['personelid'] ?>" 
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

                        <!-- Notlar -->
                        <?php if (!empty($freeentry['notlar'])): ?>
                        <div class="col-12">
                            <div class="card border-dark-navy">
                                <div class="card-header bg-dark-navy text-pure-white">
                                    <h3 class="h5 mb-0">Notlar</h3>
                                </div>
                                <div class="card-body">
                                    <?= render_notes($freeentry['notlar']) ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-footer bg-light">
                    <div class="d-flex justify-content-between">
                        <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Detay Menüsüne Dön
                        </a>
                        <?php if ($can_update): ?>
                        <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> Düzenle
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
render_full_page(
    'Temel Bilgiler - ' . $personel['ad'] . ' ' . $personel['soyad'],
    $content,
    true,
    'personnel_detail_sections.php?id=' . $id,
    true,
    '',
    'container',
    '',
    ''
);
?>
