<?php
/**
 * YUNUS ERP HR System - Personel List
 * Uses session-based authentication system
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Function to calculate age from birth date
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

session_start();

// Authentication check
if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];
    $user_id_for_personnel = $user['kullanici_id'] ?? $employee_id;
    error_log("Personel list access: Employee ID $employee_id authenticated successfully");
} else {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Permission flags
$hasAdmin = in_array('Administrator', $permissions ?? []);
$canReadPersonel = $hasAdmin || in_array('view_personnel_list_hr', $permissions ?? []);
$can_create = $hasAdmin || in_array('create_new_personnel_hr', $permissions ?? []);
$can_update = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);
$can_delete = $hasAdmin || in_array('delete_any_personnel_hr', $permissions ?? []);
$canViewOthersDetails = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

// Check specific permissions
$can_view_tc = $hasAdmin || $canViewOthersDetails;
$can_view_salary = $hasAdmin || $canViewOthersDetails;
$can_view_contact = $hasAdmin || $canViewOthersDetails;
$can_manage_certificates = $hasAdmin || $canViewOthersDetails;
$can_manage_education = $hasAdmin || $canViewOthersDetails;
$can_manage_work_history = $hasAdmin || $canViewOthersDetails;
$can_manage_credit_cards = $hasAdmin || $canViewOthersDetails;
$can_upload_files = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);
$can_download_files = $hasAdmin || $canViewOthersDetails;
$can_delete_files = $hasAdmin || in_array('edit_any_personnel_hr', $permissions ?? []);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('personel_list');
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/footer.php';

// Check if user can see their own personnel records
$canSeeOwnPersonnel = false;
if (!$canReadPersonel) {
    try {
        $dbManager = DatabaseManager::getInstance();
        $pdo = $dbManager->getConnection('main');
        $ownPersonnelStmt = $pdo->prepare("SELECT COUNT(*) as count FROM personel WHERE associated_user_id = ?");
        $ownPersonnelStmt->execute([$user_id_for_personnel]);
        $canSeeOwnPersonnel = $ownPersonnelStmt->fetch(PDO::FETCH_ASSOC)['count'] > 0;
    } catch (Exception $e) {
        error_log("Error checking own personnel: " . $e->getMessage());
        $canSeeOwnPersonnel = false;
    }
}

if (!$canReadPersonel && !$canSeeOwnPersonnel) {
    // Log unauthorized access attempt
    SecurityLogger::logUnauthorizedPageAccess('personnel_list', 'No permission to view personnel list or own personnel records');

    http_response_code(403);
    echo "<!DOCTYPE html><html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Erişim Reddedildi - YUNUS ERP HR</title></head><body><div><h1>Erişim Reddedildi</h1><p>Personel listesini görüntüleme izniniz bulunmamaktadır.</p><a href='dashboard.php'>Dashboard'a Dön</a></div></body></html>";
    exit;
}

// Check if logged-in user is a test account
$current_user_is_test = false;
try {
    // First try to get email from session user data
    if (!empty($user['email'])) {
        $current_user_is_test = stripos($user['email'], 'test.bot') !== false;
    } else {
        // Fallback: look up user by employee_id in user_personnel_mapping or personel table
        $user_stmt = $pdo->prepare("
            SELECT k.email
            FROM kullanici k
            LEFT JOIN user_personnel_mapping upm ON k.kullanici_id = upm.kullanici_id
            WHERE upm.personelid = ? AND upm.is_active = 1
            UNION
            SELECT k.email
            FROM kullanici k
            INNER JOIN personel p ON k.kullanici_id = p.associated_user_id
            WHERE p.personelid = ?
        ");
        $user_stmt->execute([$employee_id, $employee_id]);
        $current_user = $user_stmt->fetch(PDO::FETCH_ASSOC);
        $current_user_is_test = $current_user && stripos($current_user['email'] ?? '', 'test.bot') !== false;
    }
} catch (Exception $e) {
    error_log("Error checking if current user is test account: " . $e->getMessage());
}

// Get personel data
try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Show ALL personnel in lists including test bots - KPI will filter them out
    $baseQuery = 'SELECT p.personelid, p.ad, p.soyad, p.cinsiyet, p.dogum_tarihi, p.mevcut_calisma_durumu, p.freeentry, p.manager_id, d.ad as departman_adi, m.ad as manager_ad, m.soyad as manager_soyad, CASE WHEN active_izin.izinhareketid IS NOT NULL THEN CASE WHEN JSON_EXTRACT(active_izin.freeentry, "$.durum") = "Onaylandı" THEN "İzinli" WHEN JSON_EXTRACT(active_izin.freeentry, "$.durum") = "Beklemede" THEN "İzin Bekliyor" WHEN JSON_EXTRACT(active_izin.freeentry, "$.durum") = "Reddedildi" THEN "İzin Reddedildi" ELSE "İzin Bekliyor" END ELSE "Çalışıyor" END as current_izin_durum, active_izin.izin_tipi, active_izin.baslangic, active_izin.bitis FROM personel p LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, "$.department_id")) AS UNSIGNED) LEFT JOIN personel m ON p.manager_id = m.personelid LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id LEFT JOIN iletisim i ON p.personelid = i.personelid LEFT JOIN (SELECT izin1.*, ROW_NUMBER() OVER (PARTITION BY izin1.personelid ORDER BY izin1.baslangic DESC) as rn FROM izin izin1 WHERE izin1.baslangic <= CURDATE() AND izin1.bitis >= CURDATE()) active_izin ON p.personelid = active_izin.personelid AND active_izin.rn = 1 WHERE 1=1';

    if ($canReadPersonel && $canViewOthersDetails) {
        $stmt = $pdo->query($baseQuery . ' ORDER BY p.ad, p.soyad');
    } elseif ($canReadPersonel && !$canViewOthersDetails) {
        $userDeptStmt = $pdo->prepare("SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.department_id')) AS UNSIGNED) as user_department_id FROM personel WHERE associated_user_id = ?");
        $userDeptStmt->execute([$user_id_for_personnel]);
        $userDepartment = $userDeptStmt->fetch(PDO::FETCH_ASSOC);

        if ($userDepartment && $userDepartment['user_department_id']) {
            $stmt = $pdo->prepare($baseQuery . ' AND (CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, "$.department_id")) AS UNSIGNED) = ? OR p.associated_user_id = ?) ORDER BY p.ad, p.soyad');
            $stmt->execute([$userDepartment['user_department_id'], $user_id_for_personnel]);
        } else {
            $stmt = $pdo->prepare($baseQuery . ' AND p.associated_user_id = ? ORDER BY p.ad, p.soyad');
            $stmt->execute([$user_id_for_personnel]);
        }
    } else {
        $stmt = $pdo->prepare($baseQuery . ' AND p.associated_user_id = ? ORDER BY p.ad, p.soyad');
        $stmt->execute([$user_id_for_personnel]);
    }
    
    $personel_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($personel_list as &$personel) {
        $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
        $personel['olusturma_tarihi'] = $freeentry['olusturma_tarihi'] ?? $personel['createdat'] ?? '';
        $personel['olusturan_kullanici'] = $freeentry['olusturan_kullanici'] ?? '';
        $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
        $personel['departman_adi'] = $personel['departman_adi'] ?: 'Belirtilmemiş';

        // Calculate age if birth date exists and age is not already calculated
        if (!empty($personel['dogum_tarihi'])) {
            $calculated_age = calculate_age($personel['dogum_tarihi']);
            if ($calculated_age !== null && (!isset($freeentry['yas']) || $freeentry['yas'] != $calculated_age)) {
                $freeentry['yas'] = $calculated_age;

                // Update database with calculated age
                try {
                    $age_update_stmt = $pdo->prepare("UPDATE personel SET freeentry = ? WHERE personelid = ?");
                    $age_update_stmt->execute([json_encode($freeentry), $personel['personelid']]);
                } catch (Exception $age_e) {
                    error_log("Error updating age calculation for personnel ID {$personel['personelid']}: " . $age_e->getMessage());
                }
            }
        }

        // Calculate seniority if not already calculated or outdated
        $needs_seniority_calculation = false;

        // Check if calculations are missing or outdated
        if (empty($freeentry['toplam_kidem']) ||
            empty($freeentry['example_company_oncesi_deneyim']) ||
            empty($freeentry['example_company_deneyim']) ||
            !isset($freeentry['last_seniority_calculation'])) {
            $needs_seniority_calculation = true;
        }

        // If example_company entry/exit dates exist but example_company experience is not calculated
        if (!empty($freeentry['example_company_ise_giris_tarihi']) &&
            (empty($freeentry['example_company_deneyim']) || $freeentry['example_company_deneyim'] === 'Hesaplanacak')) {
            $needs_seniority_calculation = true;
        }

        // If no previous work history but example_company experience exists
        if (empty($freeentry['is_gecmisi']) &&
            !empty($freeentry['example_company_ise_giris_tarihi']) &&
            empty($freeentry['example_company_oncesi_deneyim'])) {
            $needs_seniority_calculation = true;
        }

        if ($needs_seniority_calculation) {
            try {
                // Calculate work history seniority
                calculate_work_history_seniority($pdo, $personel['personelid']);
            } catch (Exception $e) {
                error_log("Error calculating seniority for personnel ID {$personel['personelid']} in list: " . $e->getMessage());
            }
        }
    }
    unset($personel);
} catch (Exception $e) {
    error_log("Database error in personnel list: " . $e->getMessage());
    $personel_list = [];
}

// Header buttons following navbar design rules - white text, transparent background, no borders
$header_buttons = [];
if ($can_create) {
    $header_buttons[] = [
        'href' => 'personnel_create.php', 
        'icon' => 'fa-plus', 
        'class' => 'btn btn-sm text-light bg-transparent border-0', 
        'title' => 'Yeni personel ekle'
    ];
}

// Add hierarchy link if user has permission
$canViewHierarchy = $hasAdmin || in_array('view_hierarchy_hr', $permissions ?? []);
if ($canViewHierarchy) {
    $header_buttons[] = [
        'href' => 'personnel_hierarchy.php', 
        'icon' => 'fa-sitemap', 
        'class' => 'btn btn-sm text-light bg-transparent border-0', 
        'title' => 'Organizasyon hiyerarşisi'
    ];
}
// Removed info button per request
$right_content = build_header_content($header_buttons);

// Start page buffer
ob_start();
?>

<div class="container-fluid">
    <!-- Statistics Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-1"><span class="small text-secondary">Toplam Personel</span> <span class="text-muted small">(Test Bot Dahil)</span></h4>
                            <h2 class="display-4 mb-0">
                                <?php
                                // Count only non-test-bot personnel for KPI (list shows all, KPI excludes test bots)
                                $kpi_count = 0; 
                                foreach ($personel_list as $personel) {
                                    $has_test_email = false;

                                    // Check user email
                                    if (!empty($personel['associated_user_id'])) {
                                        try {
                                            $user_stmt = $pdo->prepare("SELECT email FROM kullanici WHERE kullanici_id = ?");
                                            $user_stmt->execute([$personel['associated_user_id']]);
                                            $user_data = $user_stmt->fetch(PDO::FETCH_ASSOC);
                                           
                                        } catch (Exception $e) {
                                            // Continue counting if lookup fails
                                        }
                                    }

                                    // Check personnel emails if not already flagged
                                    if (!$has_test_email && !empty($personel['personelid'])) {
                                        try {
                                            $email_stmt = $pdo->prepare("SELECT kisisel_mail, sirket_mail FROM iletisim WHERE personelid = ?");
                                            $email_stmt->execute([$personel['personelid']]);
                                            $email_data = $email_stmt->fetch(PDO::FETCH_ASSOC);
                                            if ($email_data) {
                                                $freeentry = json_decode($personel['freeentry'] ?? '{}', true);
                                                $mail_adres = $freeentry['mail_adres'] ?? '';
                                                if (stripos($mail_adres, 'test.bot') !== false ||
                                                    stripos($email_data['kisisel_mail'] ?? '', 'test.bot') !== false ||
                                                    stripos($email_data['sirket_mail'] ?? '', 'test.bot') !== false) {
                                                    $has_test_email = true;
                                                }
                                            }
                                        } catch (Exception $e) {
                                            // Continue counting if lookup fails
                                        }
                                    }

                                    // Only count if not test bot AND status is "Çalışıyor"
                                    if (!$has_test_email && $personel['mevcut_calisma_durumu'] === 'Çalışıyor') {
                                        $kpi_count++;
                                    }
                                }
                                echo $kpi_count;// test bots are excluded from KPI count THAT IS WHY WE -1
                                ?>
                            </h2>
                        </div>
                        <div class="text-end">
                            <i class="fa-solid fa-users fa-3x text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Personnel Records Section -->
    <div class="card bg-light text-dark">
        <div class="card-header">
            <h2 class="card-title mb-0">
                <i class="fa-solid fa-list me-2"></i> Personeller
            </h2>
        </div>
        <div class="card-body">
            <?php if (empty($personel_list)): ?>
                <div class="text-center py-5">
                    <i class="fa-solid fa-user fa-4x text-secondary mb-3"></i>
                    <h3 class="text-secondary">Henüz personel kaydı yok</h3>
                    <?php if ($can_create): ?>
                        <a href="personnel_create.php" class="btn btn-primary btn-lg">
                            <i class="fa-solid fa-plus me-2"></i> İlk Personeli Ekle
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Filter and Sort Controls -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card bg-light text-dark border-0">
                            <button type="button"
                                class="btn btn-sm btn-primary d-inline-flex align-items-center px-3 py-1 mb-2"
                                id="filterToggleBtn"
                                style="font-size: 0.95rem; border-radius: 0.5rem; min-width: 110px; box-shadow: 0 1px 2px rgba(0,0,0,0.04);"
                                onclick="toggleFilters()"
                                aria-expanded="false"
                                aria-controls="filterCollapse"
                            >
                                <i class="fa-solid fa-filter me-2"></i>
                                Filtreler
                                <i class="fa-solid fa-chevron-down ms-2" id="filterToggleIcon" style="transition: transform 0.3s; font-size: 1em;"></i>
                            </button>
                            <div class="card-body collapse" id="filterCollapse">
                                <div class="row g-3">
                                    <div class="col-md-2">
                                        <select id="departmentFilter" class="form-select bg-light text-dark border border-primary" onchange="filterPersonnel()">
                                            <option value="">Tüm Departmanlar</option>
                                            <?php 
                                            $departments = array_unique(array_filter(array_column($personel_list, 'departman_adi'))); 
                                            foreach ($departments as $dept): 
                                                if (!empty($dept) && $dept !== 'Belirtilmemiş'): 
                                            ?>
                                                <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                                            <?php 
                                                endif; 
                                            endforeach; 
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <select id="positionFilter" class="form-select bg-light text-dark border border-primary" onchange="filterPersonnel()">
                                            <option value="">Tüm Pozisyonlar</option>
                                            <?php 
                                            $positions = array_unique(array_filter(array_column($personel_list, 'position'))); 
                                            foreach ($positions as $pos): 
                                                if (!empty($pos) && $pos !== 'Belirtilmemiş'): 
                                            ?>
                                                <option value="<?= htmlspecialchars($pos) ?>"><?= htmlspecialchars($pos) ?></option>
                                            <?php 
                                                endif; 
                                            endforeach; 
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <select id="genderFilter" class="form-select bg-light text-dark border border-primary" onchange="filterPersonnel()">
                                            <option value="">Tüm Cinsiyetler</option>
                                            <option value="Erkek">Erkek</option>
                                            <option value="Kadın">Kadın</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <select id="statusFilter" class="form-select bg-light text-dark border border-primary" onchange="filterPersonnel()">
                                            <option value="">Tüm Durumlar</option>
                                            <option value="Çalışıyor" selected>Çalışıyor</option>
                                            <option value="Deneme Süresinde">Deneme Süresinde</option>
                                            <option value="İşten Ayrıldı">İşten Ayrıldı</option>
                                            <option value="Pasif">Pasif</option>
                                            <option value="Askıya Alındı">Askıya Alındı</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <select id="leaveFilter" class="form-select bg-light text-dark border border-primary" onchange="filterPersonnel()">
                                            <option value="">Tüm İzin Durumları</option>
                                            <option value="İzinli">İzinli</option>
                                            <option value="İzin Bekliyor">İzin Bekliyor</option>
                                            <option value="İzin Reddedildi">İzin Reddedildi</option>
                                            <option value="Çalışıyor">Çalışıyor</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <select id="sortBy" class="form-select bg-light text-dark border border-primary" onchange="sortPersonnel()">
                                            <option value="ad">Ad (A-Z)</option>
                                            <option value="ad-desc">Ad (Z-A)</option>
                                            <option value="soyad">Soyad (A-Z)</option>
                                            <option value="soyad-desc">Soyad (Z-A)</option>
                                            <option value="dogum_tarihi">Doğum Tarihi (Eski-Yeni)</option>
                                            <option value="dogum_tarihi-desc">Doğum Tarihi (Yeni-Eski)</option>
                                            <option value="departman">Departman (A-Z)</option>
                                            <option value="departman-desc">Departman (Z-A)</option>
                                            <option value="position">Pozisyon (A-Z)</option>
                                            <option value="position-desc">Pozisyon (Z-A)</option>
                                            <option value="calisma_durumu">Çalışma Durumu (A-Z)</option>
                                            <option value="calisma_durumu-desc">Çalışma Durumu (Z-A)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="text-center mt-3">
                                    <button onclick="clearFilters()" class="btn btn-outline-primary">
                                        <i class="fa-solid fa-times me-2"></i> Filtreleri Temizle
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Personnel Table -->
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="bg-primary text-light">
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Ad</th>
                                <th scope="col">Soyad</th>
                                <th scope="col">Cinsiyet</th>
                                <th scope="col">Doğum Tarihi</th>
                                <th scope="col">Çalışma Durumu</th>
                                <th scope="col">Departman</th>
                                <th scope="col">Pozisyon/Rol</th>
                                <th scope="col">Yönetici</th>
                                <th scope="col">İzin Durumu</th>
                                <th scope="col">
                                    İşlem 
                                    <i class="fa-solid fa-info-circle text-primary ms-1" title="Yeni modüler detay sistemi"></i>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($personel_list as $personel):
                                $izin_durum = $personel['current_izin_durum'] ?? 'Çalışıyor';
                                $izin_tipi = $personel['izin_tipi'] ?? '';
                                $baslangic = $personel['baslangic'] ?? '';
                                $bitis = $personel['bitis'] ?? '';
                                
                                // Bootstrap badge classes for status
                                $status_class = match($izin_durum) {
                                    'İzinli' => 'badge badge-primary',
                                    'İzin Bekliyor' => 'badge badge-secondary',
                                    'İzin Reddedildi' => 'badge badge-dark',
                                    default => 'badge badge-secondary'
                                };
                                $status_icon = match($izin_durum) { 
                                    'İzinli' => 'fa-check-circle', 
                                    'İzin Bekliyor' => 'fa-clock', 
                                    'İzin Reddedildi' => 'fa-times-circle', 
                                    default => 'fa-user' 
                                };
                                
                                // Check if personnel is inactive (İşten Ayrıldı)
                                $is_inactive = $personel['mevcut_calisma_durumu'] === 'İşten Ayrıldı';
                                $row_class = $is_inactive ? 'opacity-50' : '';
                            ?>
                                <tr class="<?= $row_class ?>">
                                    <td><?= htmlspecialchars($personel['personelid']) ?></td>
                                    <td><?= htmlspecialchars($personel['ad']) ?></td>
                                    <td><?= htmlspecialchars($personel['soyad']) ?></td>
                                    <td><?= 
                                        $personel['cinsiyet'] ? 
                                        (strtolower($personel['cinsiyet']) === 'erkek' ? 'E' : (strtolower($personel['cinsiyet']) === 'kadın' ? 'K' : htmlspecialchars($personel['cinsiyet']))) : 
                                        '-'
                                    ?></td>
                                    <td><?= $personel['dogum_tarihi'] ? date('d.m.Y', strtotime($personel['dogum_tarihi'])) : '-' ?></td>
                                    <td><?= htmlspecialchars($personel['mevcut_calisma_durumu'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($personel['departman_adi'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($personel['position'] ?? '-') ?></td>
                                    <td>
                                        <?php if (!empty($personel['manager_ad']) && !empty($personel['manager_soyad'])): ?>
                                            <span class="text-primary">
                                                <i class="fa-solid fa-user-tie me-1"></i>
                                                <?= htmlspecialchars($personel['manager_ad'] . ' ' . $personel['manager_soyad']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">
                                                <i class="fa-solid fa-user-slash me-1"></i>
                                                Yönetici yok
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($personel['mevcut_calisma_durumu'] === 'Çalışıyor'): ?>
                                            <span class="<?= $status_class ?>">
                                                <i class="fa-solid <?= $status_icon ?> me-1"></i><?= htmlspecialchars($izin_durum) ?>
                                            </span>
                                            <?php if ($izin_durum !== 'Çalışıyor' && $izin_tipi && $baslangic && $bitis): ?>
                                                <div class="small text-medium mt-1">
                                                    <?= htmlspecialchars($izin_tipi) ?> 
                                                    (<?= date('d.m.Y', strtotime($baslangic)) ?> - <?= date('d.m.Y', strtotime($bitis)) ?>)
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="personnel_detail_sections.php?id=<?= $personel['personelid'] ?>" 
                                           class="btn btn-outline-primary btn-sm" title="Görüntüle">
                                            <i class="fa-solid fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
let originalPersonnelData = <?= json_encode($personel_list) ?>, filteredPersonnelData = [...originalPersonnelData];

function filterPersonnel() {
    const filters = ['departmentFilter', 'positionFilter', 'genderFilter', 'statusFilter', 'leaveFilter'].map(id => document.getElementById(id).value);
    filteredPersonnelData = originalPersonnelData.filter(person => 
        (!filters[0] || person.departman_adi === filters[0]) &&
        (!filters[1] || person.position === filters[1]) &&
        (!filters[2] || person.cinsiyet === filters[2]) &&
        (!filters[3] || person.mevcut_calisma_durumu === filters[3]) &&
        (!filters[4] || person.current_izin_durum === filters[4])
    );
    sortPersonnel();
}

function sortPersonnel() {
    const sortBy = document.getElementById('sortBy').value;
    const [field, direction] = sortBy.includes('-desc') ? [sortBy.replace('-desc', ''), -1] : [sortBy, 1];
    filteredPersonnelData.sort((a, b) => {
        const aVal = a[field] || '', bVal = b[field] || '';
        return direction * (field.includes('tarihi') ? aVal.localeCompare(bVal) : aVal.localeCompare(bVal, 'tr'));
    });
    updateTable();
}

function updateTable() {
    const tbody = document.querySelector('tbody');
    if (!tbody) return;
    
    tbody.innerHTML = filteredPersonnelData.map(person => {
        const birthDate = person.dogum_tarihi ? new Date(person.dogum_tarihi).toLocaleDateString('tr-TR') : '-';
        const izinDurum = person.current_izin_durum || 'Çalışıyor';
        
        // Bootstrap badge classes
        const statusClass = (() => {
            switch(izinDurum) {
                case 'İzinli': return 'badge badge-primary';
                case 'İzin Bekliyor': return 'badge badge-secondary';
                case 'İzin Reddedildi': return 'badge badge-dark';
                default: return 'badge badge-secondary';
            }
        })();
        
        const statusIcon = (() => {
            switch(izinDurum) {
                case 'İzinli': return 'fa-check-circle';
                case 'İzin Bekliyor': return 'fa-clock';
                case 'İzin Reddedildi': return 'fa-times-circle';
                default: return 'fa-user';
            }
        })();
        
        let leaveStatusHtml = '';
        
        if (person.mevcut_calisma_durumu === 'Çalışıyor') {
            leaveStatusHtml = `<span class="${statusClass}"><i class="fa-solid ${statusIcon} me-1"></i>${izinDurum}</span>`;
            
            if (izinDurum !== 'Çalışıyor' && person.izin_tipi && person.baslangic && person.bitis) {
                const startDate = new Date(person.baslangic).toLocaleDateString('tr-TR');
                const endDate = new Date(person.bitis).toLocaleDateString('tr-TR');
                leaveStatusHtml += `<div class="small text-medium mt-1">${person.izin_tipi} (${startDate} - ${endDate})</div>`;
            }
        } else {
            leaveStatusHtml = '<span class="text-muted">-</span>';
        }
        
        // Gender abbreviation
        const gender = person.cinsiyet ? 
            (person.cinsiyet.toLowerCase() === 'erkek' ? 'E' : 
             person.cinsiyet.toLowerCase() === 'kadın' ? 'K' : person.cinsiyet) : '-';
        
        // Check if personnel is inactive (İşten Ayrıldı)
        const isInactive = person.mevcut_calisma_durumu === 'İşten Ayrıldı';
        const rowClass = isInactive ? 'opacity-50' : '';
        
        return `<tr class="${rowClass}">
            <td>${person.personelid}</td>
            <td>${person.ad || ''}</td>
            <td>${person.soyad || ''}</td>
            <td>${gender}</td>
            <td>${birthDate}</td>
            <td>${person.mevcut_calisma_durumu || '-'}</td>
            <td>${person.departman_adi || '-'}</td>
            <td>${person.position || '-'}</td>
            <td>
                ${person.manager_ad && person.manager_soyad ? 
                    `<span class="text-primary"><i class="fa-solid fa-user-tie me-1"></i>${person.manager_ad} ${person.manager_soyad}</span>` : 
                    `<span class="text-muted"><i class="fa-solid fa-user-slash me-1"></i>Yönetici yok</span>`
                }
            </td>
            <td>${leaveStatusHtml}</td>
            <td>
                <a href="personnel_detail_sections.php?id=${person.personelid}" class="btn btn-outline-primary btn-sm" title="Görüntüle">
                    <i class="fa-solid fa-eye"></i>
                </a>
            </td>
        </tr>`;
    }).join('');
    
    // Update total count
    const totalCount = document.querySelector('.display-4');
    if (totalCount) totalCount.textContent = filteredPersonnelData.length;
}

function clearFilters() {
    ['departmentFilter', 'positionFilter', 'genderFilter', 'leaveFilter'].forEach(id => 
        document.getElementById(id).value = ''
    );
    // Reset status filter to default "Çalışıyor"
    document.getElementById('statusFilter').value = 'Çalışıyor';
    document.getElementById('sortBy').value = 'ad';
    filterPersonnel();
}

function updateActiveFilterCount() {
    const filters = ['departmentFilter', 'positionFilter', 'genderFilter', 'statusFilter', 'leaveFilter'];
    const activeCount = filters.filter(id => document.getElementById(id).value !== '').length;
    const activeFilterCountElement = document.getElementById('activeFilterCount');
    if (activeFilterCountElement) {
        activeFilterCountElement.textContent = activeCount;
    }
}

function toggleFilters() {
    const filterCollapse = document.getElementById('filterCollapse');
    const filterToggleIcon = document.getElementById('filterToggleIcon');
    const filterToggleBtn = document.getElementById('filterToggleBtn');
    const expanded = filterCollapse.classList.contains('show');
    if (expanded) {
        // Collapse
        filterCollapse.style.transition = 'all 0.3s ease';
        filterCollapse.style.maxHeight = filterCollapse.scrollHeight + 'px';
        setTimeout(() => {
            filterCollapse.style.maxHeight = '0px';
            filterCollapse.style.overflow = 'hidden';
        }, 10);
        setTimeout(() => {
            filterCollapse.classList.remove('show');
            filterCollapse.style.maxHeight = '';
            filterCollapse.style.overflow = '';
            filterToggleBtn.setAttribute('aria-expanded', 'false');
        }, 300);
        filterToggleIcon.style.transform = 'rotate(0deg)';
        filterToggleIcon.classList.remove('fa-chevron-up');
        filterToggleIcon.classList.add('fa-chevron-down');
    } else {
        // Expand
        filterCollapse.classList.add('show');
        filterCollapse.style.transition = 'all 0.3s ease';
        filterCollapse.style.maxHeight = '0px';
        filterCollapse.style.overflow = 'hidden';
        setTimeout(() => {
            filterCollapse.style.maxHeight = filterCollapse.scrollHeight + 'px';
        }, 10);
        setTimeout(() => {
            filterCollapse.style.maxHeight = '';
            filterCollapse.style.overflow = '';
            filterToggleBtn.setAttribute('aria-expanded', 'true');
        }, 300);
        filterToggleIcon.style.transform = 'rotate(180deg)';
        filterToggleIcon.classList.remove('fa-chevron-down');
        filterToggleIcon.classList.add('fa-chevron-up');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // Apply default filter for "Çalışıyor" status
    document.getElementById('statusFilter').value = 'Çalışıyor';
    filterPersonnel();
    updateActiveFilterCount();
});

function showModularInfo() {
    const modalHtml = `
        <div class="modal fade" id="modularInfoModal" tabindex="-1" aria-labelledby="modularInfoModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title text-primary" id="modularInfoModalLabel">
                            <i class="fa-solid fa-info-circle me-2"></i> Yeni Modüler Detay Sistemi
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3">Personel detayları artık <strong>modüler bölümler</strong> halinde görüntüleniyor! Her bölüm için ayrı sayfa ve özelleştirilmiş görünüm.</p>
                        <div class="bg-medium text-light p-3 rounded border-start border-primary border-4">
                            <h6 class="mb-2">Mevcut Bölümler:</h6>
                            <div class="row">
                                <div class="col-md-6">
                                    <ul class="list-unstyled mb-0">
                                        <li><i class="fa-solid fa-user me-2 text-primary"></i><strong>Temel Bilgiler</strong></li>
                                        <li><i class="fa-solid fa-certificate me-2 text-primary"></i><strong>Sertifikalar</strong></li>
                                        <li><i class="fa-solid fa-briefcase me-2 text-primary"></i><strong>İş Geçmişi</strong></li>
                                        <li><i class="fa-solid fa-graduation-cap me-2 text-primary"></i><strong>Eğitim</strong></li>
                                        <li><i class="fa-solid fa-credit-card me-2 text-primary"></i><strong>Kredi Kartları</strong></li>
                                        <li><i class="fa-solid fa-passport me-2 text-primary"></i><strong>Pasaport</strong></li>
                                        <li><i class="fa-solid fa-laptop me-2 text-primary"></i><strong>Demirbaş</strong></li>
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <ul class="list-unstyled mb-0">
                                        <li><i class="fa-solid fa-gift me-2 text-primary"></i><strong>Yan Haklar</strong></li>
                                        <li><i class="fa-solid fa-exclamation-triangle me-2 text-primary"></i><strong>Acil Durum</strong></li>
                                        <li><i class="fa-solid fa-map-marker-alt me-2 text-primary"></i><strong>Adres</strong></li>
                                        <li><i class="fa-solid fa-shield-alt me-2 text-primary"></i><strong>Askerlik</strong></li>
                                        <li><i class="fa-solid fa-language me-2 text-primary"></i><strong>Dil Bilgileri</strong></li>
                                        <li><i class="fa-solid fa-car me-2 text-primary"></i><strong>Ehliyet</strong></li>
                                        <li><i class="fa-solid fa-heartbeat me-2 text-primary"></i><strong>Sağlık</strong></li>
                                        <li><i class="fa-solid fa-sticky-note me-2 text-primary"></i><strong>Notlar</strong></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Anladım</button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('modularInfoModal');
    if (existingModal) existingModal.remove();
    
    // Add new modal to body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Show modal using Bootstrap
    const modal = new bootstrap.Modal(document.getElementById('modularInfoModal'));
    modal.show();
}
</script>

<?php
$content = ob_get_clean();
render_full_page('Personel Listesi', $content, true, 'dashboard.php', true, $right_content, 'container-fluid', '', '');
?>

