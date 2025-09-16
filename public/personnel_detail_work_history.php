<?php
/**
 * YUNUS ERP HR System - Personnel Work History Detail View
 * Shows personnel work history information in a clean, view-only format
 */

// Enable error reporting for production
error_reporting(E_ALL);
ini_set('log_errors', 1);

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

try {
    require_once __DIR__ . '/../includes/Config.php';
} catch (Exception $e) {
    die("Config error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/functions.php';
} catch (Exception $e) {
    die("Functions error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/db.php';
} catch (Exception $e) {
    die("DB error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/LoggingWrapper.php';
} catch (Exception $e) {
    die("LoggingWrapper error: " . $e->getMessage());
}

try {
    require_once __DIR__ . '/../includes/header.php'; // Include header.php for render_full_page function
} catch (Exception $e) {
    die("Header error: " . $e->getMessage());
}

$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

try {
    session_start();
} catch (Exception $e) {
    die("Session error: " . $e->getMessage());
}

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

// Permission check
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);
$can_read_self = in_array('view_my_personnel_details_hr', $permissions ?? []);
$can_view_work_history = $hasAdmin || in_array('view_others_personnel_details_hr', $permissions ?? []);

// Require at least some read capability
if (!($can_read_any || $can_read_self)) {
    http_response_code(403);
    echo "<h1>Erişim Reddedildi</h1><p>İş geçmişi bilgilerini görüntüleme izniniz yok.</p>";
    exit;
}

// Input validation
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo "<div class='error'>Geçersiz personel ID.</div><a href='personnel_list.php'>Listeye dön</a>";
    exit;
}

    // Load personnel data
    try {
        $dbManager = DatabaseManager::getInstance();
        $pdo = $dbManager->getConnection('main');

        // Check if user can view this specific personnel
        $isSelf = false;
        try {
            $user = $_SESSION['user'] ?? [];
            $session_user_id = $user['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
            $current_personel_id = null;
            if ($session_user_id) {
                // Check associated_user_id column
                try {
                    $col = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'");
                    if ($col && $col->rowCount() > 0) {
                        $st = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id = ? LIMIT 1");
                        $st->execute([$session_user_id]);
                        $current_personel_id = $st->fetchColumn() ?: $current_personel_id;
                    }
                } catch (Exception $e) {}
                // Check user_personnel_mapping table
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
                // Legacy freeentry mapping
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

        // Enforce access rules: if user only has self-view, restrict to their mapped personnel
        if (!$can_read_any && $can_read_self && !$isSelf) {
            http_response_code(403);
            echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>";
            exit;
        }

        // Log page access
        try {
            log_page_access('personnel_detail_work_history', [
                'action' => 'view',
                'personnel_id' => $id,
                'user_id' => $_SESSION['employee_id'],
                'permissions' => array_keys($permissions ?? [])
            ]);
        } catch (Exception $e) {
            // Silently fail logging
        }

        // Join departman table using department_id from freeentry (matching original pattern)
        $stmt = $pdo->prepare("
            SELECT p.*, d.ad AS departman_adi
            FROM personel p
            LEFT JOIN departman d 
              ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
            WHERE p.personelid = ?
        ");
        $stmt->execute([$id]);
        $personel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$personel) {
            throw new Exception("Personel bulunamadı");
        }

        // Fallback if no departman match
        if (empty($personel['departman_adi'])) {
            $personel['departman_adi'] = 'Belirtilmemiş';
        }

        // Extract position from freeentry
        $freeentry = json_decode($personel['freeentry'] ?? '{}', true) ?: [];
        $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';

        // Load work history from freeentry JSON only (removed legacy table fallback)
        $freeentry_is_gecmisi = $freeentry['is_gecmisi'] ?? [];

        // Calculate seniority if not already calculated or if data has changed
        $needs_calculation = false;

        // Check if calculations are missing or outdated
        if (empty($freeentry['toplam_kidem']) ||
            empty($freeentry['example_company_oncesi_deneyim']) ||
            empty($freeentry['example_company_deneyim']) ||
            !isset($freeentry['last_seniority_calculation'])) {
            $needs_calculation = true;
        }

        // If example_company entry/exit dates exist but example_company experience is not calculated
        if (!empty($freeentry['example_company_ise_giris_tarihi']) &&
            (empty($freeentry['example_company_deneyim']) || $freeentry['example_company_deneyim'] === 'Hesaplanacak')) {
            $needs_calculation = true;
        }

        // If no previous work history but example_company experience exists
        if (empty($freeentry_is_gecmisi) &&
            !empty($freeentry['example_company_ise_giris_tarihi']) &&
            empty($freeentry['example_company_oncesi_deneyim'])) {
            $needs_calculation = true;
        }

        if ($needs_calculation) {
            try {
                // Calculate work history seniority
                $calculated_seniority = calculate_work_history_seniority($pdo, $id);
                if ($calculated_seniority !== false) {
                    // Reload freeentry to get updated data
                    $reload_stmt = $pdo->prepare("SELECT freeentry FROM personel WHERE personelid = ?");
                    $reload_stmt->execute([$id]);
                    $reloaded = $reload_stmt->fetch(PDO::FETCH_ASSOC);
                    if ($reloaded) {
                        $freeentry = json_decode($reloaded['freeentry'] ?? '{}', true) ?: [];
                        $personel['position'] = $freeentry['position'] ?? 'Belirtilmemiş';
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
                error_log("Error calculating seniority in work history view: " . $e->getMessage());
            }
        }

    } catch (Exception $e) {
        error_log("Error loading work history for personnel ID {$id}: " . $e->getMessage());
        header('Location: personnel_list.php?error=load_error');
        exit;
    }

ob_start();
?>

<section class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1 class="h3 mb-0">İş Geçmişi</h1>
                            <p class="mb-0 text-white-50">Personel ID: <?= $id ?> - <?= htmlspecialchars($personel['ad'] . ' ' . $personel['soyad']) ?></p>
                        </div>
                        <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-outline-light btn-sm">
                            <i class="fas fa-arrow-left me-2"></i>
                            Detay Menüsüne Dön
                        </a>
                    </div>
                </div>
                
                <div class="card-body">
                    <div class="row">
                        <!-- example_company İş Bilgileri -->
                        <div class="col-12 mb-4">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="mb-0 text-primary">example_company İş Bilgileri</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">example_company İşe Giriş Tarihi</small>
                                                <span class="fw-bold"><?= htmlspecialchars($freeentry['example_company_ise_giris_tarihi'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">example_company İşten Çıkış Tarihi</small>
                                                <span class="fw-bold"><?= !empty($freeentry['example_company_isten_cikis_tarihi']) ? htmlspecialchars($freeentry['example_company_isten_cikis_tarihi']) : 'Aktif çalışan' ?></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">example_company'de Çalışma Durumu</small>
                                                <span class="fw-bold"><?= htmlspecialchars($personel['mevcut_calisma_durumu'] ?? 'Belirtilmemiş') ?></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">Toplam İş Deneyimi</small>
                                                <span class="fw-bold"><?= !empty($freeentry['toplam_kidem']) ? htmlspecialchars($freeentry['toplam_kidem']) : 'Hesaplanacak' ?></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">example_company Öncesi Deneyim</small>
                                                <span class="fw-bold"><?= !empty($freeentry['example_company_oncesi_deneyim']) ? htmlspecialchars($freeentry['example_company_oncesi_deneyim']) : 'Hesaplanacak' ?></span>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-lg-4 mb-3">
                                            <div class="d-flex flex-column">
                                                <small class="text-muted mb-1">example_company'de Deneyim</small>
                                                <span class="fw-bold"><?= !empty($freeentry['example_company_deneyim']) ? htmlspecialchars($freeentry['example_company_deneyim']) : 'Hesaplanacak' ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        

                        <!-- İş Geçmişi -->
                        <?php if (!empty($freeentry_is_gecmisi)): ?>
                        <div class="col-12 mb-4">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="mb-0 text-primary">Önceki İş Geçmişi</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <?php foreach ($freeentry_is_gecmisi as $index => $is): ?>
                                        <div class="col-12 mb-3">
                                            <div class="card border-start border-primary border-4">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                                        <span class="text-muted">#<?= $index + 1 ?></span>
                                                    </div>
                                                    <div class="row">
                                                        <div class="col-md-6 col-lg-3 mb-2">
                                                            <small class="text-muted d-block">Firma Adı</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['firma_adi'] ?? 'Belirtilmemiş') ?></span>
                                                        </div>
                                                        <div class="col-md-6 col-lg-3 mb-2">
                                                            <small class="text-muted d-block">İşe Giriş Tarihi</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['ise_giris_tarihi'] ?? 'Belirtilmemiş') ?></span>
                                                        </div>
                                                        <div class="col-md-6 col-lg-3 mb-2">
                                                            <small class="text-muted d-block">İşten Çıkış Tarihi</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['isten_cikis_tarihi'] ?? 'Belirtilmemiş') ?></span>
                                                        </div>
                                                        <div class="col-md-6 col-lg-3 mb-2">
                                                            <small class="text-muted d-block">Pozisyon</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['pozisyon'] ?? 'Belirtilmemiş') ?></span>
                                                        </div>
                                                        <div class="col-md-6 col-lg-3 mb-2">
                                                            <small class="text-muted d-block">Kıdem Süresi</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['kidem_suresi'] ?? 'Belirtilmemiş') ?></span>
                                                        </div>
                                                        <?php if (!empty($is['aciklama'])): ?>
                                                        <div class="col-md-6 col-lg-6 mb-2">
                                                            <small class="text-muted d-block">Açıklama</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['aciklama']) ?></span>
                                                        </div>
                                                        <?php endif; ?>
                                                        <?php if (!empty($is['gorev_tanimi'])): ?>
                                                        <div class="col-md-6 col-lg-6 mb-2">
                                                            <small class="text-muted d-block">Görev Tanımı</small>
                                                            <span class="fw-bold"><?= htmlspecialchars($is['gorev_tanimi']) ?></span>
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
                        
                        <!-- No Work History Message -->
                        <?php if (empty($freeentry_is_gecmisi)): ?>
                        <div class="col-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body text-center py-5">
                                    <i class="fas fa-info-circle fa-3x text-muted mb-3"></i>
                                    <h4 class="text-muted">İş Geçmişi Bulunamadı</h4>
                                    <p class="text-muted mb-0">Bu personelin henüz iş geçmişi kaydı bulunmamaktadır.</p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        

                    </div>
                </div>
                
                <div class="card-footer bg-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <a href="personnel_detail_sections.php?id=<?= $id ?>" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-2"></i>
                            Detay Menüsüne Dön
                        </a>
                        <a href="personnel_edit_sections.php?id=<?= $id ?>" class="btn btn-primary">
                            <i class="fas fa-edit me-2"></i>
                            Düzenle
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
render_full_page('İş Geçmişi - ' . $personel['ad'] . ' ' . $personel['soyad'], $content, true, 'personnel_detail_sections.php?id=' . $id, true, '', 'container');
?>
