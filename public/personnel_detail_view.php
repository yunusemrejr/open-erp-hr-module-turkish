<?php
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/header.php';

$config = Config::getInstance();
if (!function_exists('decrypt_sensitive_data')) {
    function decrypt_sensitive_data($e) {
        if (!$e) return '';
        $k = getenv('ENCRYPTION_KEY') ?: Config::getInstance()->get('ENCRYPTION_KEY');
        if (!$k) return $e;
        $c = 'AES-256-CBC'; $ivl = openssl_cipher_iv_length($c);
        $d = base64_decode($e, true); if ($d === false) return $e;
        $iv = substr($d, 0, $ivl); $ct = substr($d, $ivl);
        $p = openssl_decrypt($ct, $c, $k, OPENSSL_RAW_DATA, $iv);
        return $p === false ? $e : $p;
    }
}
if (!defined('DEVELOPMENT_MODE')) define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));

// Helper function to safely convert values to strings for htmlspecialchars
if (!function_exists('safe_htmlspecialchars')) {
    function safe_htmlspecialchars($value) {
        if (is_array($value)) {
            return htmlspecialchars(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        if (is_null($value) || $value === false) {
            return '';
        }
        return htmlspecialchars((string)$value);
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
if (!function_exists('render_notlar')) {
    function render_notlar($notlar) {
        if (empty($notlar)) {
            return '<em>Not bulunmuyor</em>';
        }

        // If notes is a string, try to decode it as JSON
        if (is_string($notlar)) {
            $decoded = json_decode($notlar, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $notlar = $decoded;
            } else {
                // If it's not JSON, treat it as plain text
                return nl2br(safe_htmlspecialchars($notlar));
            }
        }

        // If notes is not an array, return as string
        if (!is_array($notlar)) {
            return nl2br(safe_htmlspecialchars((string)$notlar));
        }

        // Render array of notes
        $html = '<div class="notes-list">';
        foreach ($notlar as $index => $note) {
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
                    $importance_class = 'bg-info';
                    if ($note['onem_derecesi'] === 'Yüksek') {
                        $importance_class = 'bg-danger';
                    } elseif ($note['onem_derecesi'] === 'Orta') {
                        $importance_class = 'bg-warning';
                    }
                    $html .= '<div class="col-md-3 col-sm-6">';
                    $html .= '<small class="text-muted d-block">Önem Derecesi</small>';
                    $html .= '<span class="badge ' . $importance_class . '">' . safe_htmlspecialchars($note['onem_derecesi']) . '</span>';
                    $html .= '</div>';
                }

                if (isset($note['tarih'])) {
                    $html .= '<div class="col-md-3 col-sm-6">';
                    $html .= '<small class="text-muted d-block">Tarih</small>';
                    $html .= '<span class="text-dark">' . safe_htmlspecialchars($note['tarih']) . '</span>';
                    $html .= '</div>';
                }

                if (isset($note['kategori'])) {
                    $html .= '<div class="col-md-3 col-sm-6">';
                    $html .= '<small class="text-muted d-block">Kategori</small>';
                    $html .= '<span class="text-dark">' . safe_htmlspecialchars($note['kategori']) . '</span>';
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
}

session_start();

$sess = &$_SESSION;
if (empty($sess['employee_id']) || empty($sess['permissions']) || empty($sess['loggedIn']) || empty($sess['authenticated']) || !$sess['loggedIn'] || !$sess['authenticated']) {
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    header('Location: ' . $config->getAuthUrlWithParams(['redirect' => $proto . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']]));
    exit;
}
$perms = $sess['permissions'];
$hasAdmin = in_array('Administrator', $perms) || in_array('system_administrator', $perms);
$can_read_any = $hasAdmin || in_array('view_others_personnel_details_hr', $perms);
$can_read_self = in_array('view_my_personnel_details_hr', $perms);
$can_view_tc = $hasAdmin || in_array('view_others_personnel_details_hr', $perms) || in_array('view_my_personnel_details_hr', $perms);

if (!($can_read_any || $can_read_self)) { http_response_code(403); echo "<h1>Erişim Reddedildi</h1><p>Personel detaylarını görüntüleme izniniz yok.</p>"; exit; }

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { echo "<div class='error'>Geçersiz isteğiniz.</div><a href='personnel_list.php'>Listeye dön</a>"; exit; }

log_page_access('personnel_detail_view', [
    'action' => 'view',
    'personnel_id' => $id,
    'user_id' => $sess['employee_id'],
    'permissions' => array_keys($perms)
]);

try {
    $pdo = DatabaseManager::getInstance()->getConnection('main');
    function resolveIsSelf($pdo, $id) {
        $uid = $_SESSION['user']['kullanici_id'] ?? ($_SESSION['employee_id'] ?? null);
        if (!$uid) return false;
        foreach ([
            function($pdo, $uid) { $c = $pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'"); if ($c && $c->rowCount()) { $s = $pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id=? LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); } },
            function($pdo, $uid) { $t = $pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'"); if ($t && $t->rowCount()) { $s = $pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE kullanici_id=? AND is_active=1 LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); } },
            function($pdo, $uid) { $s = $pdo->prepare("SELECT personelid FROM personel WHERE JSON_EXTRACT(freeentry, '$.kullanici_id')=? LIMIT 1"); $s->execute([$uid]); return $s->fetchColumn(); }
        ] as $fn) { try { if ($pid = $fn($pdo, $uid)) return (int)$pid === (int)$id; } catch (\Throwable $e) {} }
        return false;
    }
    $isSelf = resolveIsSelf($pdo, $id);
    if (!$can_read_any && $can_read_self && !$isSelf) { http_response_code(403); echo "<h1>Erişim Reddedildi</h1><p>Sadece kendi personel kaydınızı görüntüleyebilirsiniz.</p>"; exit; }

    $stmt = $pdo->prepare("SELECT p.*, COALESCE(d.ad, 'Belirtilmemiş') AS departman_adi FROM personel p LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) WHERE p.personelid = ?");
    $stmt->execute([$id]);
    if (!($personel = $stmt->fetch(PDO::FETCH_ASSOC))) { echo "<h2>Personel bulunamadı.</h2><a href='personnel_list.php'>Listeye dön</a>"; exit; }
    // Safe JSON decoding with error handling
    $freeentry = [];
    if (!empty($personel['freeentry'])) {
        $decoded = json_decode($personel['freeentry'], true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $freeentry = $decoded;
        } else {
            error_log("Failed to decode personel freeentry for ID $id: " . json_last_error_msg());
        }
    }
    // Decrypt sensitive data for display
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

                // Update database with calculated age, preserving decrypted sensitive fields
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

    foreach (['tc_kimlik_no','sicil_no'] as $f) if (isset($personel[$f])) {
        $dec = decrypt_sensitive_string($personel[$f]);
        if ($dec !== null) $personel[$f] = $dec;
        elseif (DEVELOPMENT_MODE) error_log("Failed to decrypt $f for personnel ID $id");
    }
    if (!($hasAdmin || in_array('view_others_personnel_details_hr', $perms) || ($isSelf && in_array('view_my_personnel_details_hr', $perms))))
        $personel['tc_kimlik_no'] = '***';

    $fetchAll = fn($tbl) => ($s = $pdo->prepare("SELECT * FROM $tbl WHERE personelid=?")) && $s->execute([$id]) ? $s->fetchAll(PDO::FETCH_ASSOC) : [];

    try {
        $sertifikalar = $fetchAll('sertifika');
    } catch (\Throwable $e) {
        $sertifikalar = [];
        error_log("Error loading certificates for personnel ID $id: " . $e->getMessage());
    }

    // Removed legacy isgecmisi table loading - now using only freeentry JSON data

    try {
        $egitimler = $freeentry['egitimler'] ?? [];
        if (DEVELOPMENT_MODE && $egitimler) error_log("Egitim data loaded from freeentry. Count: ".count($egitimler));
    } catch (\Throwable $e) {
        $egitimler = [];
        error_log("Error loading education data for personnel ID $id: " . $e->getMessage());
    }

    try {
        $kredi_kartlari = $fetchAll('kredi_karti');
    } catch (\Throwable $e) {
        $kredi_kartlari = [];
        error_log("Error loading credit cards for personnel ID $id: " . $e->getMessage());
    }
    try {
        foreach ($kredi_kartlari as &$c) {
            if (!empty($c['kart_numarasi'])) {
                try {
                    $c['kart_numarasi'] = decrypt_credit_card($c['kart_numarasi']);
                } catch (\Throwable $e) {
                    $c['kart_numarasi'] = '***';
                    error_log("Error decrypting credit card number for personnel ID $id: " . $e->getMessage());
                }
            }
            if (!empty($c['kart_sahibi'])) {
                try {
                    $c['kart_sahibi'] = decrypt_sensitive_string($c['kart_sahibi']);
                } catch (\Throwable $e) {
                    $c['kart_sahibi'] = '***';
                    error_log("Error decrypting credit card owner for personnel ID $id: " . $e->getMessage());
                }
            }
            if (!empty($c['aciklama'])) {
                try {
                    $c['aciklama'] = decrypt_sensitive_string($c['aciklama']);
                } catch (\Throwable $e) {
                    $c['aciklama'] = '***';
                    error_log("Error decrypting credit card description for personnel ID $id: " . $e->getMessage());
                }
            }
        }
        unset($c);
    } catch (\Throwable $e) {
        error_log("Error processing credit cards for personnel ID $id: " . $e->getMessage());
    }

    $pasaportlar = [];
    try {
        $pasaportlar = (!empty($freeentry['pasaport_data']) && is_array($freeentry['pasaport_data'])) ? $freeentry['pasaport_data'] : $fetchAll('pasaport');
        if (!empty($pasaportlar) && is_array($pasaportlar)) {
            foreach ($pasaportlar as &$p) {
                if (!empty($p['pasaport_no']) && ($d = decrypt_sensitive_string($p['pasaport_no'])) !== null) $p['pasaport_no'] = $d;
            }
            unset($p);
        } else {
            $pasaportlar = [];
        }
    } catch (\Throwable $e) { if (DEVELOPMENT_MODE) error_log("Error loading passport: ".$e->getMessage()); }

    if (!function_exists('zimmet_debug_log')) {
        function zimmet_debug_log($m, $c = []) {
            try { error_log(json_encode(['ts'=>date('Y-m-d H:i:s'),'event'=>$m,'ctx'=>$c])."\n",3,__DIR__.'/zimmetlog.log'); } catch (\Throwable $e) {}
        }
    }
    try {
        $zq = $pdo->prepare("SELECT z.*,d.ad,d.marka,d.model,d.seri_no FROM zimmet z LEFT JOIN demirbas d ON d.demirbasid=z.demirbasid WHERE z.personelid=?");
        $zimmetler = $zq->execute([$id]) ? $zq->fetchAll(PDO::FETCH_ASSOC) : [];
        zimmet_debug_log('view_load',['personelid'=>$id,'count'=>count($zimmetler)]);
    } catch (\Throwable $e) {
        $zimmetler = [];
        zimmet_debug_log('view_error',['personelid'=>$id,'err'=>$e->getMessage()]);
        error_log("Error loading zimmet data for personnel ID $id: " . $e->getMessage());
    }

    try {
        $yanhaklar = $freeentry['yanhak_data'] ?? [];
        if (empty($yanhaklar)) {
            try {
                $yanhaklar = $fetchAll('yanhak');
            } catch (\Throwable $e) {
                $yanhaklar = [];
                error_log("Error loading yanhak data from database for personnel ID $id: " . $e->getMessage());
            }
        }
    } catch (\Throwable $e) {
        $yanhaklar = [];
        error_log("Error loading yanhak data for personnel ID $id: " . $e->getMessage());
    }
    try {
        $freeentry_sertifikalar = $freeentry['sertifikalar'] ?? [];
    } catch (\Throwable $e) {
        $freeentry_sertifikalar = [];
        error_log("Error loading freeentry certificates for personnel ID $id: " . $e->getMessage());
    }

    try {
        $freeentry_acil_durum = $freeentry['acil_durum_data'] ?? [];
    } catch (\Throwable $e) {
        $freeentry_acil_durum = [];
        error_log("Error loading freeentry emergency data for personnel ID $id: " . $e->getMessage());
    }
    try {
        $saglik_data = [];
        if (!empty($freeentry['saglik_data']) && is_array($freeentry['saglik_data'])) {
            $saglik_data = $freeentry['saglik_data'];
        } else {
            $saglik_data = array_values(array_filter(array_map(function($old){
                if (empty($old['acil_durumda_bilinmesi_gereken_hastalik'])) return null;
                $fe = [];
                if (!empty($old['freeentry'])) {
                    $decoded = json_decode($old['freeentry'], true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $fe = $decoded;
                    }
                }
                return [
                    'hastalik_adi' => $old['acil_durumda_bilinmesi_gereken_hastalik'] ?? '',
                    'ilac_adi'     => $fe['ilac_adi'] ?? '',
                    'aciklama'     => $fe['aciklama'] ?? ''
                ];
            }, $fetchAll('saglik'))));
        }
    } catch (\Throwable $e) { $saglik_data = []; }
    try { $askerlik_data = $fetchAll('askerlik'); } catch (\Throwable $e) {}
    try {
        $ehliyet_data = [];
        if (!empty($freeentry['ehliyet_data']) && is_array($freeentry['ehliyet_data'])) {
            $ehliyet_data = $freeentry['ehliyet_data'];
        } else {
            $ehliyet_data = array_values(array_filter(array_map(function($old){
                if (empty($old['ehliyet_bilgisi'])) return null;
                $fe = [];
                if (!empty($old['freeentry'])) {
                    $decoded = json_decode($old['freeentry'], true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $fe = $decoded;
                    }
                }
                return [
                    'ehliyet_sinifi'    => $old['ehliyet_bilgisi'],
                    'verilis_tarihi'    => $old['ilk_alim_tarihi'] ?? '',
                    'gecerlilik_tarihi' => $fe['gecerlilik_tarihi'] ?? '',
                    'ehliyet_no'        => $fe['ehliyet_no'] ?? ''
                ];
            }, $fetchAll('ehliyet'))));
        }
    } catch (\Throwable $e) { $ehliyet_data = []; }
    foreach (['dil'=>'dil_data','acil_durum'=>'acil_durum_data','adres'=>'adres_data'] as $tbl=>$var)
        try { ${$var} = $fetchAll($tbl); } catch (\Throwable $e) {}

    if (!empty($kredi_kartlari))
        log_user_action('CREDIT_CARDS_VIEWED', [
            'personnel_id'=>$id,
            'user_id'=>$sess['employee_id'],
            'cards_count'=>count($kredi_kartlari),
            'action'=>'view'
        ], 'kredi_karti', $id);

} catch (\Throwable $e) {
    error_log("Detail view error: ".$e->getMessage());
    echo "<div class='error'>Veri yükleme hatası: ".htmlspecialchars($e->getMessage())."</div>";
    exit;
}
ob_start();
?>
<!-- Read-only personnel detail view -->
<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary-blue text-pure-white">
                    <h2 class="card-title mb-0">
                        <i class="fas fa-user-circle me-2"></i>
                        Personel Detay Görüntüleme
                    </h2>
                </div>
                <div class="card-body">


                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-user me-2"></i>Kişisel Bilgiler
                            </h4>
                            <div class="row g-3">
                                <!-- Column 1: Basic ID & Demographics -->
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Ad</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['ad']) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Soyad</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['soyad']) ?></div>
                                    </div>
                                    <?php if ($can_view_tc): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">TC Kimlik No</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['tc_kimlik_no'] ?? 'Belirtilmemiş') ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">SGK/Sigorta No</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['sicil_no']) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Cinsiyet</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['cinsiyet']) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Doğum Tarihi</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['dogum_tarihi']) ?></div>
                                    </div>
                                    <?php if (isset($freeentry['yas'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Yaş</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['yas']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Column 2: Family, Health & Location -->
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Medeni Durum</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['medeni_durum']) ?></div>
                                    </div>
                                    <?php if (isset($freeentry['cocuk_sayisi'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Çocuk Sayısı</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['cocuk_sayisi']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($freeentry['dogum_yeri_il'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Doğum Yeri İl</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['dogum_yeri_il']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($freeentry['dogum_yeri_ilce'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Doğum Yeri İlçe</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['dogum_yeri_ilce']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Kan Grubu</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($personel['kan_grubu'] ?? $freeentry['kan_grubu'] ?? 'Belirtilmemiş') ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Engellilik Durumu</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['engellilik_durumu']) ?></div>
                                    </div>
                                    <?php if (isset($freeentry['bulundugu_yaka'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Bulunduğu Yaka</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['bulundugu_yaka']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-briefcase me-2"></i>Çalışma Bilgileri
                            </h4>
                            <div class="row g-3">
                                <!-- Column 1: Employment Basics & Timeline -->
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Mevcut Çalışma Durumu</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['mevcut_calisma_durumu']) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Çalışma Şekli</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['calisma_sekli']??'Belirtilmemiş') ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Pozisyon/Rol</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['position']) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Departman</label>
                                        <div class="form-control-plaintext"><?= htmlspecialchars($personel['departman_adi']) ?></div>
                                    </div>
                                    <?php if(isset($freeentry['company_bolum'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Şirket Bölümü</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['company_bolum']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if(isset($freeentry['example_company_ise_giris_tarihi'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">example_company İşe Giriş Tarihi</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['example_company_ise_giris_tarihi']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if(isset($freeentry['example_company_isten_cikis_tarihi'])): ?>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">example_company İşten Çıkış Tarihi</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['example_company_isten_cikis_tarihi']) ?></div>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Column 2: Contact, Financial & Other -->
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Mail Adres</label>
                                        <div class="form-control-plaintext"><?= getEmailDisplayValue($freeentry['mail_adres'] ?? '', $perms) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Kişisel Cep No</label>
                                        <div class="form-control-plaintext"><?= getPhoneDisplayValue($freeentry['kisisel_cep_no'] ?? '', $perms) ?></div>
                                    </div>

                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Şirket Hattı Var Mı?</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['sirket_hatti_var_mi']??'Belirtilmemiş') ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Şirket Cep No</label>
                                        <div class="form-control-plaintext"><?= getPhoneDisplayValue($freeentry['sirket_cep_no'] ?? '', $perms) ?></div>
                                    </div>

                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">IBAN Hesap No</label>
                                        <div class="form-control-plaintext"><?= getIBANDisplayValue($freeentry['iban_hesap_no'] ?? '', $perms) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Kişisel IBAN Hesapları</label>
                                        <div class="form-control-plaintext"><?= getIBANDisplayValue($freeentry['kisisel_iban_hesaplari'] ?? '', $perms) ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Sigortalılık Durumu</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['sigortalilik_durumu']??'Belirtilmemiş') ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Acil Durum Hastalığı</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['acil_durum_hastalik']??'Belirtilmemiş') ?></div>
                                    </div>
                                    <div class="form-group mb-3">
                                        <label class="form-label fw-bold text-dark-navy">Şirkete Ulaşım Yöntemi</label>
                                        <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['sirkete_ulasim_yontemi']??'Belirtilmemiş') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php
                    $onceki_pozisyonlar = $freeentry['onceki_pozisyonlar'] ?? [];
                    if($onceki_pozisyonlar): ?>
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="text-primary-blue mb-3">
                                <i class="fas fa-history me-2"></i>Şirketteki Önceki Pozisyonları
                            </h5>
                            <div class="row g-3">
                                <?php
                                $departman_names=[];
                                try{
                                    $dept_stmt=$pdo->prepare("SELECT departmanid, ad FROM departman");
                                    $dept_stmt->execute();
                                    foreach($dept_stmt as $dept)
                                        $departman_names[$dept['departmanid']]=$dept['ad'];
                                }catch(Exception $e){ error_log("Error loading departments: ".$e->getMessage()); }
                                
                                foreach($onceki_pozisyonlar as $pozisyon): ?>
                                <div class="col-md-6">
                                    <div class="card border-primary-blue">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Başlangıç Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pozisyon['baslangic_tarihi']??'Belirtilmemiş') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Bitiş Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pozisyon['bitis_tarihi']??'Belirtilmemiş') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Departman</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($departman_names[$pozisyon['departman_id']]??'Belirtilmemiş') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Pozisyon/Rol</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pozisyon['pozisyon_adi']??'Belirtilmemiş') ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-certificate me-2"></i>Sertifikalar
                            </h4>
                            <div class="row g-3">
                                <?php if($sertifikalar): foreach($sertifikalar as $row): ?>
                                <div class="col-md-6">
                                    <div class="card border-primary-blue">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Ad</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['ad']) ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Kurum</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['kurum']) ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Veriliş Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['verilis_tarihi']) ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Bitiş Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['bitis_tarihi']) ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif;
                                if(!empty($freeentry_sertifikalar)): foreach($freeentry_sertifikalar as $cert): ?>
                                <div class="col-md-6">
                                    <div class="card border-primary-blue">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Ad</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($cert['ad']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Kurum</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($cert['kurum']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Veriliş Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($cert['verilis_tarihi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Bitiş Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($cert['bitis_tarihi']??'') ?></div>
                                                </div>
                                                <?php if(!empty($cert['aciklama'])): ?>
                                                <div class="col-12">
                                                    <small class="text-muted">Açıklama</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($cert['aciklama']) ?></div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif;
                                if(empty($sertifikalar)&&empty($freeentry_sertifikalar)): ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Bu personelin sertifikası bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-briefcase me-2"></i>İş Geçmişi
                            </h4>
                            
                            <div class="card border-primary-blue mb-4">
                                <div class="card-header bg-primary-blue text-pure-white">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-building me-2"></i>example_company İş Bilgileri
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">example_company İşe Giriş Tarihi</label>
                                                <div class="form-control-plaintext"><?= safe_htmlspecialchars($freeentry['example_company_ise_giris_tarihi']??'Belirtilmemiş') ?></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">example_company İşten Çıkış Tarihi</label>
                                                <div class="form-control-plaintext"><?= !empty($freeentry['example_company_isten_cikis_tarihi'])?safe_htmlspecialchars($freeentry['example_company_isten_cikis_tarihi']):'Aktif çalışan' ?></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">example_company'de Çalışma Durumu</label>
                                                <div class="form-control-plaintext"><?= htmlspecialchars($personel['mevcut_calisma_durumu']??'Belirtilmemiş') ?></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">Toplam İş Deneyimi</label>
                                                <div class="form-control-plaintext"><?= !empty($freeentry['toplam_kidem'])?safe_htmlspecialchars($freeentry['toplam_kidem']):'Hesaplanacak' ?></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">example_company Öncesi Deneyim</label>
                                                <div class="form-control-plaintext"><?= !empty($freeentry['example_company_oncesi_deneyim'])?safe_htmlspecialchars($freeentry['example_company_oncesi_deneyim']):'Hesaplanacak' ?></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label class="form-label fw-bold text-dark-navy">example_company'de Deneyim</label>
                                                <div class="form-control-plaintext"><?= !empty($freeentry['example_company_deneyim'])?safe_htmlspecialchars($freeentry['example_company_deneyim']):'Hesaplanacak' ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php
                            // Initialize variable to ensure it's always defined
                            $freeentry_is_gecmisi = [];

                            try {
                                $freeentry_is_gecmisi = $freeentry['is_gecmisi'] ?? [];
                                // Ensure it's an array even if the JSON structure is different
                                if (!is_array($freeentry_is_gecmisi)) {
                                    $freeentry_is_gecmisi = [];
                                }
                            } catch (\Throwable $e) {
                                $freeentry_is_gecmisi = [];
                                error_log("Error loading freeentry work history for personnel ID $id: " . $e->getMessage());
                            }
                            if(!empty($freeentry_is_gecmisi)): ?>
                            <div class="card border-primary-blue mb-4">
                                <div class="card-header bg-primary-blue text-pure-white">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-plus-circle me-2"></i>Önceki İş Geçmişi
                                    </h5>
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
                                                            <div class="fw-bold"><?= htmlspecialchars($is['firma_adi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Ülke</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['ulke']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Şehir</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['sehir']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">İşe Giriş Tarihi</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['ise_giris_tarihi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">İşten Çıkış Tarihi</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['isten_cikis_tarihi']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Hesaplanan Kıdem</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['calculated_kidem_suresi'] ?? $is['kidem_suresi'] ?? 'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <div class="col-6">
                                                            <small class="text-muted">Pozisyon</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['pozisyon']??'Belirtilmemiş') ?></div>
                                                        </div>
                                                        <?php if(!empty($is['aciklama'])): ?>
                                                        <div class="col-12">
                                                            <small class="text-muted">Açıklama</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['aciklama']) ?></div>
                                                        </div>
                                                        <?php endif; ?>
                                                        <?php if(!empty($is['gorev_tanimi'])): ?>
                                                        <div class="col-12">
                                                            <small class="text-muted">Görev Tanımı</small>
                                                            <div class="fw-bold"><?= htmlspecialchars($is['gorev_tanimi']) ?></div>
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
                    </div>
                    <?php endif; ?>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-graduation-cap me-2"></i>Eğitim
                            </h4>
                            <div class="row g-3">
                                <?php if($egitimler): foreach($egitimler as $i=>$row): ?>
                                <div class="col-md-6">
                                    <div class="card border-primary-blue">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Eğitim Seviyesi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['egitim_seviyesi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Okul Adı</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['okul_adi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Bölüm</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['bolum']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Başlama Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['start_date']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Mezuniyet Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($row['mezuniyet_tarihi']??'') ?></div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Bu personelin eğitim bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            

                        </div>
                    </div>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-credit-card me-2"></i>Kredi Kartları
                            </h4>
                            <div class="row g-3">
                                <?php if(!empty($kredi_kartlari)): foreach($kredi_kartlari as $card): ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Kart Adı</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['kart_adi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Kart Numarası</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['kart_numarasi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Son Kullanma Tarihi</small>
                                                    <div class="fw-bold">
                                                        <?= (($card['son_kullanma_ay']??'')||($card['son_kullanma_yil']??''))?htmlspecialchars($card['son_kullanma_ay']??'').'/'.htmlspecialchars($card['son_kullanma_yil']??''):'' ?>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Kart Tipi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['kart_tipi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Banka Adı</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['banka_adi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Kart Sahibi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['kart_sahibi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Açıklama</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($card['aciklama']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Durum</small>
                                                    <div class="fw-bold">
                                                        <?php 
                                                        $val=$card['aktif']??true;
                                                        $durum=(is_bool($val)||is_numeric($val))?($val?'Aktif':'Pasif'):(is_string($val)&&trim($val)!==''?$val:'Aktif');
                                                        echo htmlspecialchars($durum);
                                                        ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Bu personelin kredi kartı bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-passport me-2"></i>Pasaport Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if(!empty($pasaportlar)): foreach($pasaportlar as $pas): ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Pasaport No</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pas['pasaport_no']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Düzenleme Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pas['duzenleme_tarihi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Geçerlilik Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pas['gecerlilik_tarihi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Veren Makam</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pas['veren_makam']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Seyahat Programı No</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($pas['pasaport_no']??'') ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Pasaport bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-laptop me-2"></i>Zimmetler (Demirbaş Atamaları)
                            </h4>
                            <div class="row g-3">
                                <?php if(!empty($zimmetler)): foreach($zimmetler as $z):
                                    $fe = [];
                                    if (!empty($z['freeentry'])) {
                                        $decoded = json_decode($z['freeentry'], true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $fe = $decoded;
                                        }
                                    }
                                ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-12">
                                                    <small class="text-muted">Demirbaş</small>
                                                    <div class="fw-bold">
                                                        <?= htmlspecialchars($z['ad']??'') ?>
                                                        <?= !empty($z['marka'])?' - '.htmlspecialchars($z['marka']):'' ?>
                                                        <?= !empty($z['model'])?' '.htmlspecialchars($z['model']):'' ?>
                                                        <?= !empty($z['seri_no'])?' ('.htmlspecialchars($z['seri_no']).')':'' ?>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Zimmet Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($z['zimmet_tarihi']??'') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">İade Tarihi</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($z['iade_tarihi']??'') ?></div>
                                                </div>
                                                <?php if(!empty($fe['aciklama'])): ?>
                                                <div class="col-12">
                                                    <small class="text-muted">Açıklama</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($fe['aciklama']) ?></div>
                                                </div>
                                                <?php endif; ?>
                                                <?php if(!empty($fe['durum'])): ?>
                                                <div class="col-12">
                                                    <small class="text-muted">Durum</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($fe['durum']) ?></div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Zimmet kaydı bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-gift me-2"></i>Yan Haklar
                            </h4>
                            

                            
                            <div class="row g-3">
                                <?php if (!empty($yanhaklar)): foreach ($yanhaklar as $i=>$yh):
                                    $fe = [];
                                    if (!empty($yh['freeentry'])) {
                                        $decoded = json_decode($yh['freeentry'], true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $fe = $decoded;
                                        }
                                    }
                                ?>
                                <?php
                                    $ekler=[];
                                    foreach(['miktar'=>'Miktar','birim'=>'Birim','baslama_tarihi'=>'Başlama','bitis_tarihi'=>'Bitiş'] as $k=>$l)
                                        if(!empty($fe[$k]))$ekler[]="$l: {$fe[$k]}";
                                    $aciklama=trim(($yh['aciklama']??'').($ekler?' - '.implode(' - ',$ekler):''));
                                ?>
                                <div class="col-md-6">
                                    <div class="card border-primary-blue">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-12">
                                                    <small class="text-muted">Hak Adı</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($yh['ad']??'') ?></div>
                                                </div>
                                                <div class="col-12">
                                                    <small class="text-muted">Açıklama</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($aciklama) ?></div>
                                                </div>
                                            </div>
                                            

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Yan hak bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>Acil Durum Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($freeentry_acil_durum)): foreach ($freeentry_acil_durum as $acil): ?>
                                <div class="col-md-6">
                                    <div class="card border-dark-navy">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php
                                                $fields = [
                                                    'Ad Soyad' => $acil['ad_soyad'] ?? '',
                                                    'Yakınlık' => $acil['yakinlik'] ?? '',
                                                    'Telefon' => $acil['telefon'] ?? '',
                                                    'Adres' => $acil['adres'] ?? '',
                                                    'E-posta' => $acil['email'] ?? '',
                                                    'Açıklama' => $acil['aciklama'] ?? ''
                                                ];
                                                foreach ($fields as $label => $value):
                                                    if ($value !== ''): ?>
                                                <div class="col-6">
                                                    <small class="text-muted"><?= $label ?></small>
                                                    <div class="fw-bold"><?= htmlspecialchars($value) ?></div>
                                                </div>
                                                <?php endif; endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Acil durum bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-map-marker-alt me-2"></i>Adres Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($adres_data)): foreach ($adres_data as $adres):
                                    $adres_fe = [];
                                    if (!empty($adres['freeentry'])) {
                                        $decoded = json_decode($adres['freeentry'], true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $adres_fe = $decoded;
                                        }
                                    }
                                ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php
                                                $fields = [
                                                    'Adres Tipi' => $adres['adres_tipi'] ?? '',
                                                    'Ülke' => $adres['ulke'] ?? '',
                                                    'Şehir' => $adres['sehir'] ?? '',
                                                    'İlçe' => $adres['ilce'] ?? '',
                                                    'Mahalle' => $adres['mahalle'] ?? '',
                                                    'Cadde' => $adres['cadde'] ?? '',
                                                    'Adres Detay' => $adres['adres_detay'] ?? '',
                                                    'Posta Kodu' => $adres_fe['posta_kodu'] ?? '',
                                                    'Notlar' => $adres_fe['notlar'] ?? ''
                                                ];
                                                foreach ($fields as $label => $value):
                                                    if ($value !== ''): ?>
                                                <div class="col-6">
                                                    <small class="text-muted"><?= $label ?></small>
                                                    <div class="fw-bold"><?= htmlspecialchars($value) ?></div>
                                                </div>
                                                <?php endif; endforeach; ?>
                                            </div>
                                            

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; endif; ?>
                                
                                <?php if (empty($adres_data)): ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Adres bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-shield-alt me-2"></i>Askerlik Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($askerlik_data)): foreach ($askerlik_data as $askerlik):
                                    $askerlik_fe = [];
                                    if (!empty($askerlik['freeentry'])) {
                                        $decoded = json_decode($askerlik['freeentry'], true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $askerlik_fe = $decoded;
                                        }
                                    }
                                ?>
                                <?php $fields = [
                                    'Durum' => $askerlik['askerlik_durumu'] ?? '',
                                    'Başlama Tarihi' => $askerlik_fe['baslama_tarihi'] ?? '',
                                    'Bitiş Tarihi' => $askerlik_fe['bitis_tarihi'] ?? '',
                                    'Görev Yeri' => $askerlik_fe['gorev_yeri'] ?? '',
                                    'Rütbe' => $askerlik_fe['rutbe'] ?? ''
                                ]; ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php foreach ($fields as $k => $v): if ($v !== ''): ?>
                                                <div class="col-6">
                                                    <small class="text-muted"><?= $k ?></small>
                                                    <div class="fw-bold"><?= htmlspecialchars($v) ?></div>
                                                </div>
                                                <?php endif; endforeach; ?>
                                            </div>
                                            

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Askerlik bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                                

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-language me-2"></i>Dil Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($dil_data)): foreach ($dil_data as $dil):
                                    $dil_fe = [];
                                    if (!empty($dil['freeentry'])) {
                                        $decoded = json_decode($dil['freeentry'], true);
                                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                            $dil_fe = $decoded;
                                        }
                                    }
                                ?>
                                <div class="col-md-6">
                                    <div class="card border-primary">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Dil</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($dil['dil'] ?? '') ?></div>
                                                </div>
                                                <div class="col-6">
                                                    <small class="text-muted">Seviye</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($dil['seviye'] ?? '') ?></div>
                                                </div>
                                                <?php if (!empty($dil_fe['sertifika'])): ?>
                                                <div class="col-12">
                                                    <small class="text-muted">Sertifika</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($dil_fe['sertifika']) ?></div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Dil bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-car me-2"></i>Ehliyet Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($ehliyet_data)): foreach ($ehliyet_data as $ehliyet): ?>
                                <div class="col-md-6">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <small class="text-muted">Ehliyet Sınıfı</small>
                                                    <div class="fw-bold"><?= htmlspecialchars($ehliyet['ehliyet_sinifi'] ?? '') ?></div>
                                                </div>
                                                <?php foreach(['verilis_tarihi'=>'Veriliş Tarihi','gecerlilik_tarihi'=>'Geçerlilik Tarihi','ehliyet_no'=>'Ehliyet Numarası'] as $f=>$l):
                                                    if (!empty($ehliyet[$f])): ?>
                                                <div class="col-6">
                                                    <small class="text-muted"><?= $l ?></small>
                                                    <div class="fw-bold"><?= htmlspecialchars($ehliyet[$f]) ?></div>
                                                </div>
                                                <?php endif; endforeach; ?>
                                            </div>

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Ehliyet bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>

                            </div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-heartbeat me-2"></i>Sağlık Bilgileri
                            </h4>
                            <div class="row g-3">
                                <?php if (!empty($saglik_data)): foreach ($saglik_data as $saglik): ?>
                                <div class="col-md-6">
                                    <div class="card border-dark-navy">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php foreach(['hastalik_adi'=>'Hastalık/Allerji','ilac_adi'=>'Kullanılan İlaç','aciklama'=>'Açıklama'] as $f=>$l):
                                                    if (!empty($saglik[$f])): ?>
                                                <div class="col-12">
                                                    <small class="text-muted"><?= $l ?></small>
                                                    <div class="fw-bold"><?= htmlspecialchars($saglik[$f]) ?></div>
                                                </div>
                                                <?php endif; endforeach; ?>
                                            </div>
                                            

                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>Sağlık bilgisi bulunmamaktadır.
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($freeentry['notlar']) || !empty($freeentry['ek_bilgiler']) || !empty($freeentry['ozel_durumlar'])): ?>
                    <hr class="my-4">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h4 class="text-primary-blue mb-3">
                                <i class="fas fa-info-circle me-2"></i>Ek Bilgiler
                            </h4>
                            <div class="row g-3">
                                <?php foreach(['notlar'=>'Notlar','ek_bilgiler'=>'Ek Bilgiler','ozel_durumlar'=>'Özel Durumlar'] as $f=>$l):
                                    if (!empty($freeentry[$f])): ?>
                                <div class="<?php echo $f === 'notlar' ? 'col-12' : 'col-md-6'; ?>">
                                    <div class="card border-medium-gray">
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <div class="col-12">
                                                    <small class="text-muted"><?= $l ?></small>
                                                    <div class="fw-bold">
                                                        <?php if ($f === 'notlar'): ?>
                                                            <?= render_notlar($freeentry[$f]) ?>
                                                        <?php else: ?>
                                                            <?= safe_htmlspecialchars($freeentry[$f]) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="row mt-4">
                        <div class="col-12 text-center">
                            <a href="personnel_list.php" class="btn btn-secondary btn-lg">
                                <i class="fas fa-arrow-left me-2"></i>Listeye Dön
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
render_full_page(
    'Personel Detay Görüntüleme',
    ob_get_clean(),
    true,
    'personnel_list.php',
    true,
    '',
    'container',
    '',
    ''
);
