<?php
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();
defined('DEVELOPMENT_MODE') || define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
session_start();
if (
    !empty($_SESSION['employee_id']) &&
    !empty($_SESSION['permissions']) &&
    !empty($_SESSION['loggedIn']) &&
    !empty($_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];
    $user['kullaniciadi'] = $user['kullaniciadi'] ?? ($user['kullanici_adi'] ?? 'Kullanıcı');
    error_log("Kullanıcı Bilgileri access: Employee ID $employee_id authenticated successfully");
} else {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

if (empty($permissions)) {
    http_response_code(403);
    echo "<!DOCTYPE html><html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1.0'><title>Erişim Reddedildi - YUNUS ERP HR</title><link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'><link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'></head><body><main class='container'><article class='card'><header><hgroup><h1><i class='fa-solid fa-ban' aria-hidden='true'></i> Erişim Reddedildi</h1><p>HR sistemine erişim izniniz bulunmamaktadır.</p></hgroup></header><div class='action-buttons'><a href='https://it-YUNUSERPHR.com' role='button' class='primary'><i class='fa-solid fa-home' aria-hidden='true'></i> Ana Sayfaya Dön</a></div></article></main></body></html>";
    exit;
}
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/footer.php';

log_page_access('kullanici_bilgileri', ['employee_id'=>$employee_id,'permissions_count'=>count($permissions)]);

function get_activity_display_info($action, $table_name = '') {
    static $info = [
        'PAGE_ACCESS'=>['Sayfa erişimi','Sistem sayfasına erişim','fa-solid fa-eye','bg-blue-100 text-blue-600'],
        'FORM_SUBMISSION'=>['Form gönderimi','Form verisi gönderildi','fa-solid fa-paper-plane','bg-green-100 text-green-600'],
        'CREATE'=>['Kayıt oluşturuldu',null,'fa-solid fa-plus','bg-green-100 text-green-600'],
        'UPDATE'=>['Kayıt güncellendi',null,'fa-solid fa-edit','bg-yellow-100 text-yellow-600'],
        'DELETE'=>['Kayıt silindi',null,'fa-solid fa-trash','bg-red-100 text-red-600'],
        'LOGIN'=>['Giriş yapıldı','Sisteme giriş yapıldı','fa-solid fa-right-to-bracket','bg-blue-100 text-blue-600'],
        'LOGOUT'=>['Çıkış yapıldı','Sistemden çıkış yapıldı','fa-solid fa-right-from-bracket','bg-gray-100 text-gray-600'],
        'LEAVE_REQUEST_CREATED'=>['Yetki talebi oluşturuldu','Yeni yetki talebi gönderildi','fa-solid fa-calendar-alt','bg-green-100 text-green-600'],
        'LEAVE_REQUEST_APPROVED'=>['Yetki talebi onaylandı','Yetki talebi onaylandı','fa-solid fa-check-circle','bg-green-100 text-green-600'],
        'LEAVE_REQUEST_REJECTED'=>['Yetki talebi reddedildi','Yetki talebi reddedildi','fa-solid fa-times-circle','bg-red-100 text-red-600'],
        'LEAVE_REQUEST_REVOKED'=>['Yetki talebi iptal edildi','Yetki talebi iptal edildi','fa-solid fa-ban','bg-gray-100 text-gray-600'],
        'LEAVE_DETAILS_VIEWED'=>['Yetki detayları görüntülendi','Yetki talebi detayları incelendi','fa-solid fa-eye','bg-blue-100 text-blue-600'],
        'LEAVE_DAYS_RESET'=>['Yetki günleri sıfırlandı','Personel yetki günleri sıfırlandı','fa-solid fa-undo','bg-orange-100 text-orange-600'],
        'PERSONNEL_CREATED'=>['Personel eklendi','Yeni personel kaydı oluşturuldu','fa-solid fa-user-plus','bg-green-100 text-green-600'],
        'PERSONNEL_UPDATED'=>['Personel güncellendi','Personel bilgileri güncellendi','fa-solid fa-user-edit','bg-yellow-100 text-yellow-600'],
        'PERSONNEL_DELETED'=>['Personel silindi','Personel kaydı silindi','fa-solid fa-user-times','bg-red-100 text-red-600'],
        'DEPARTMENT_CREATED'=>['Departman eklendi','Yeni departman oluşturuldu','fa-solid fa-building','bg-green-100 text-green-600'],
        'DEPARTMENT_UPDATED'=>['Departman güncellendi','Departman bilgileri güncellendi','fa-solid fa-building','bg-yellow-100 text-yellow-600'],
        'DEPARTMENT_DELETED'=>['Departman silindi','Departman kayıtlarını silebilir','fa-solid fa-building','bg-red-100 text-red-600'],
        'SYSTEM_CONFIG_CHANGED'=>['Sistem ayarları değiştirildi','Sistem konfigürasyonu güncellendi','fa-solid fa-cog','bg-purple-100 text-purple-600'],
        'DATABASE_BACKUP'=>['Veritabanı yedeklendi','Veritabanı yedekleme işlemi yapıldı','fa-solid fa-database','bg-blue-100 text-blue-600'],
        'LOG_EXPORTED'=>['Log dosyası dışa aktarıldı','Sistem logları dışa aktarıldı','fa-solid fa-download','bg-blue-100 text-blue-600'],
        'UI_INTERACTION'=>['Arayüz etkileşimi','Kullanıcı arayüzünde etkileşim yapıldı','fa-solid fa-mouse-pointer','bg-gray-100 text-gray-600'],
        'SEARCH'=>['Arama yapıldı','Sistemde arama işlemi gerçekleştirildi','fa-solid fa-search','bg-blue-100 text-blue-600'],
        'EXPORT'=>['Dışa aktarma','Veri dışa aktarma işlemi yapıldı','fa-solid fa-file-export','bg-green-100 text-green-600'],
        'IMPORT'=>['İçe aktarma','Veri içe aktarma işlemi yapıldı','fa-solid fa-file-import','bg-blue-100 text-blue-600'],
        'NAVIGATION'=>['Sayfa geçişi','Sistem sayfaları arasında geçiş yapıldı','fa-solid fa-route','bg-gray-100 text-gray-600'],
        'SESSION_EVENT'=>['Oturum olayı','Oturum ile ilgili işlem yapıldı','fa-solid fa-user-clock','bg-blue-100 text-blue-600'],
        'SECURITY_EVENT'=>['Güvenlik olayı','Güvenlik ile ilgili işlem yapıldı','fa-solid fa-shield-alt','bg-red-100 text-red-600']
    ];
    if(isset($info[$action])) {
        $i = $info[$action];
        $desc = $i[1];
        if($action==='CREATE') $desc = $table_name ? "$table_name tablosuna yeni kayıt eklendi" : 'Yeni kayıt oluşturuldu';
        elseif($action==='UPDATE') $desc = $table_name ? "$table_name tablosunda kayıt güncellendi" : 'Kayıt güncellendi';
        elseif($action==='DELETE') $desc = $table_name ? "$table_name tablosundan kayıt silindi" : 'Kayıt silindi';
        return ['title'=>$i[0],'description'=>$desc,'icon'=>$i[2],'color'=>$i[3]];
    }
    $t = ucfirst(strtolower(str_replace('_',' ',$action)));
    return ['title'=>$t,'description'=>'Sistem aktivitesi','icon'=>'fa-solid fa-cog','color'=>'bg-gray-100 text-gray-600'];
}

function get_permission_display_info($permission) {
    static $permission_info = null;
    if ($permission_info === null) {
        $permission_info = [
            // Core System
            'Administrator' => ['title'=>'Yönetici','description'=>'Tüm sistem yetkilerine sahip','icon'=>'fa-solid fa-crown','category'=>'Yönetim'],
            'system_administrator' => ['title'=>'Sistem Yöneticisi','description'=>'Tüm sistem yönetim yetkilerine sahip','icon'=>'fa-solid fa-user-shield','category'=>'Yönetim'],
            // Personnel Module
            'read_personnel_hr' => ['title'=>'Personel Görüntüleme','description'=>'Personel listesini görüntüleyebilir','icon'=>'fa-solid fa-users','category'=>'Personel'],
            'create_personnel_hr' => ['title'=>'Personel Ekleme','description'=>'Yeni personel kaydı oluşturabilir','icon'=>'fa-solid fa-user-plus','category'=>'Personel'],
            'update_personnel_hr' => ['title'=>'Personel Güncelleme','description'=>'Personel bilgilerini güncelleyebilir','icon'=>'fa-solid fa-user-edit','category'=>'Personel'],
            'delete_personnel_hr' => ['title'=>'Personel Silme','description'=>'Personel kayıtlarını silebilir','icon'=>'fa-solid fa-user-times','category'=>'Personel'],
            'view_tc_kimlik_no_hr' => ['title'=>'TC Kimlik No Görüntüleme','description'=>'TC kimlik numaralarını görüntüleyebilir','icon'=>'fa-solid fa-id-card','category'=>'Personel'],
            'view_salary_info_hr' => ['title'=>'Maaş Bilgileri','description'=>'Personel maaş bilgilerini görüntüleyebilir','icon'=>'fa-solid fa-money-bill','category'=>'Personel'],
            'view_contact_details_hr' => ['title'=>'İletişim Bilgileri','description'=>'Personel iletişim bilgilerini görüntüleyebilir','icon'=>'fa-solid fa-address-book','category'=>'Personel'],
            // Personnel File Operations
            'upload_personnel_files_hr'=>['title'=>'Dosya Yükleme','description'=>'Personel dosyalarını yükleyebilir','icon'=>'fa-solid fa-upload','category'=>'Personel'],
            'download_personnel_files_hr'=>['title'=>'Dosya İndirme','description'=>'Personel dosyalarını indirebilir','icon'=>'fa-solid fa-download','category'=>'Personel'],
            'delete_personnel_files_hr'=>['title'=>'Dosya Silme','description'=>'Personel dosyalarını silebilir','icon'=>'fa-solid fa-trash','category'=>'Personel'],
            // Department Module
            'read_department_hr'=>['title'=>'Departman Görüntüleme','description'=>'Departman listesini görüntüleyebilir','icon'=>'fa-solid fa-building','category'=>'Departman'],
            'create_department_hr'=>['title'=>'Departman Ekleme','description'=>'Yeni departman oluşturabilir','icon'=>'fa-solid fa-plus','category'=>'Departman'],
            'update_department_hr'=>['title'=>'Departman Güncelleme','description'=>'Departman bilgilerini güncelleyebilir','icon'=>'fa-solid fa-edit','category'=>'Personel'],
            'delete_department_hr'=>['title'=>'Departman Silme','description'=>'Departman kayıtlarını silebilir','icon'=>'fa-solid fa-trash','category'=>'Departman'],
            'manage_department_staff_hr'=>['title'=>'Departman Personeli Yönetimi','description'=>'Departman personelini yönetebilir','icon'=>'fa-solid fa-users-cog','category'=>'Departman'],
            'view_department_budget_hr'=>['title'=>'Departman Bütçesi Görüntüleme','description'=>'Departman bütçe bilgilerini görüntüleyebilir','icon'=>'fa-solid fa-chart-pie','category'=>'Departman'],
            'update_department_budget_hr'=>['title'=>'Departman Bütçesi Güncelleme','description'=>'Departman bütçe bilgilerini güncelleyebilir','icon'=>'fa-solid fa-edit','category'=>'Departman'],
            // Demirbas Module
            'edit_any_department_hr'=>['title'=>'Demirbaş Yönetimi','description'=>'Demirbaş kayıtlarını yönetebilir','icon'=>'fa-solid fa-boxes','category'=>'Demirbaş'],
        ];

        // Optimize: Use compact loops for repeated permission patterns

        // Personnel submodules
        foreach([
            ['certificates','Sertifika','Personel sertifikalarını','fa-certificate'],
            ['education','Eğitim','Personel eğitim bilgilerini','fa-graduation-cap'],
            ['work_history','İş Geçmişi','Personel iş geçmişini','fa-briefcase'],
            ['credit_cards','Kredi Kartı','Personel kredi kartı bilgilerini','fa-credit-card']
        ] as $p) {
            $k = $p[0]; $t = $p[1]; $d = $p[2]; $i = $p[3];
            $permission_info["read_{$k}_hr"]    = ['title'=>"$t Görüntüleme",'description'=>"$d görüntüleyebilir",'icon'=>"fa-solid $i",'category'=>'Personel'];
            $permission_info["create_{$k}_hr"]  = ['title'=>"$t Ekleme",'description'=>"Yeni $t".($k==='education'?' bilgisi':'')." ekleyebilir",'icon'=>'fa-solid fa-plus','category'=>'Personel'];
            $permission_info["update_{$k}_hr"]  = ['title'=>"$t Güncelleme",'description'=>"$t".($k==='education'?'':' bilgilerini')." güncelleyebilir",'icon'=>'fa-solid fa-edit','category'=>'Personel'];
            $permission_info["delete_{$k}_hr"]  = ['title'=>"$t Silme",'description'=>"$t kayıtlarını silebilir",'icon'=>'fa-solid fa-trash','category'=>'Personel'];
        }

        // Leave Module
        foreach([
            ['read_izin_hr','Yetki Görüntüleme','Yetki listesini görüntüleyebilir','fa-calendar-alt'],
            ['create_izin_hr','Yetki Ekleme','Yeni yetki kaydı oluşturabilir','fa-plus'],
            ['update_izin_hr','Yetki Güncelleme','Yetki bilgilerini güncelleyebilir','fa-edit'],
            ['delete_izin_hr','Yetki Silme','Yetki kayıtlarını silebilir','fa-trash'],
            ['approve_leave_hr','Yetki Onaylama','Yetki taleplerini onaylayabilir','fa-check'],
            ['reject_leave_hr','Yetki Reddetme','Yetki taleplerini reddedebilir','fa-times'],
            ['cancel_leave_hr','Yetki İptal Etme','Onaylanmış yetkileri iptal edebilir','fa-ban'],
            ['view_leave_balance_hr','Yetki Bakiyesi Görüntüleme','Yetki bakiyelerini görüntüleyebilir','fa-balance-scale'],
            ['update_leave_balance_hr','Yetki Bakiyesi Güncelleme','Yetki bakiyelerini güncelleyebilir','fa-edit'],
            ['reset_leave_balance_hr','Yetki Bakiyesi Sıfırlama','Yıllık yetki bakiyelerini sıfırlayabilir','fa-redo'],
            ['manage_leave_types_hr','Yetki Türleri Yönetimi','Yetki türlerini yönetebilir','fa-cog'],
            ['view_leave_types_hr','Yetki Türleri Görüntüleme','Yetki türlerini görüntüleyebilir','fa-eye']
        ] as $l) {
            $permission_info[$l[0]] = [
                'title' => $l[1],
                'description' => $l[2],
                'icon' => "fa-solid $l[3]",
                'category' => 'Yetkiler'
            ];
        }

        // Log & Audit + System Admin + Reporting
        foreach([
            // Log & Audit
            ['read_log_hr','Log Görüntüleme','Sistem loglarını görüntüleyebilir','fa-file-alt','Log'],
            ['delete_log_hr','Log Silme','Sistem loglarını silebilir','fa-trash','Log'],
            ['export_logs_hr','Log Dışa Aktarma','Sistem loglarını dışa aktarabilir','fa-download','Log'],
            ['view_audit_trail_hr','Denetim İzleme','Kullanıcı aktivite izlerini görüntüleyebilir','fa-search','Log'],
            ['configure_logging_hr','Log Yapılandırması','Log seviyelerini yapılandırabilir','fa-cog','Log'],
            ['archive_logs_hr','Log Arşivleme','Eski logları arşivleyebilir','fa-archive','Log'],
            // System Administration
            ['manage_users_hr','Kullanıcı Yönetimi','Sistem kullanıcılarını yönetebilir','fa-users-cog','Sistem'],
            ['assign_roles_hr','Rol Atama','Kullanıcılara rol atayabilir','fa-user-tag','Personel'],
            ['manage_permissions_hr','İzin Yönetimi','Kullanıcı izinlerini yönetebilir','fa-key','Sistem'],
            ['create_roles_hr','Rol Oluşturma','Yeni roller oluşturabilir','fa-plus','Sistem'],
            ['edit_roles_hr','Rol Düzenleme','Mevcut rolleri düzenleyebilir','fa-edit','Personel'],
            ['delete_roles_hr','Rol Silme','Rolleri silebilir','fa-trash','Sistem'],
            ['assign_permissions_to_roles_hr','Role İzin Atama','Rollere izin atayabilir','fa-link','Sistem'],
            ['configure_system_hr','Sistem Yapılandırması','Sistem ayarlarını değiştirebilir','fa-cogs','Sistem'],
            ['view_system_info_hr','Sistem Bilgileri','Sistem bilgilerini görüntüleyebilir','fa-info-circle','Sistem'],
            ['manage_database_hr','Veritabanı Yönetimi','Veritabanı bakım işlemlerini yapabilir','fa-database','Sistem'],
            // Reporting
            ['generate_personnel_reports_hr','Personel Raporu Oluşturma','Personel raporları oluşturabilir','fa-chart-bar','Raporlama'],
            ['view_personnel_reports_hr','Personel Raporu Görüntüleme','Personel raporlarını görüntüleyebilir','fa-eye','Raporlama'],
            ['export_personnel_reports_hr','Personel Raporu Dışa Aktarma','Personel raporlarını dışa aktarabilir','fa-download','Raporlama'],
            ['generate_leave_reports_hr','İzin Raporu Oluşturma','İzin raporları oluşturabilir','fa-chart-bar','Raporlama'],
            ['view_leave_reports_hr','İzin Raporu Görüntüleme','İzin raporlarını görüntüleyebilir','fa-eye','Raporlama'],
            ['export_leave_reports_hr','İzin Raporu Dışa Aktarma','İzin raporlarını dışa aktarabilir','fa-download','Raporlama'],
            ['generate_department_reports_hr','Departman Raporu Oluşturma','Departman raporları oluşturabilir','fa-chart-bar','Raporlama'],
            ['view_department_reports_hr','Departman Raporu Görüntüleme','Departman raporlarını görüntüleyebilir','fa-eye','Raporlama'],
            ['export_department_reports_hr','Departman Raporu Dışa Aktarma','Departman raporlarını dışa aktarabilir','fa-download','Raporlama'],
            ['generate_system_reports_hr','Sistem Raporu Oluşturma','Sistem raporları oluşturabilir','fa-chart-bar','Raporlama'],
            ['view_system_reports_hr','Sistem Raporu Görüntüleme','Sistem raporlarını görüntüleyebilir','fa-eye','Raporlama'],
            ['export_system_reports_hr','Sistem Raporu Dışa Aktarma','Sistem raporlarını dışa aktarabilir','fa-download','Raporlama']
        ] as $p) {
            $permission_info[$p[0]] = [
                'title' => $p[1],
                'description' => $p[2],
                'icon' => 'fa-solid '.$p[3],
                'category' => $p[4]
            ];
        }

        // Integration
        foreach([
            ['access_external_apis_hr','Harici API Erişimi','Harici ERP API\'lerine erişebilir','fa-plug'],
            ['sync_external_data_hr','Harici Veri Senkronizasyonu','Harici sistemlerle veri senkronize edebilir','fa-sync'],
            ['manage_integrations_hr','Entegrasyon Yönetimi','Sistem entegrasyonlarını yapılandırabilir','fa-cogs'],
            ['import_data_hr','Veri İçe Aktarma','Harici kaynaklardan veri içe aktarabilir','fa-upload'],
            ['export_data_hr','Veri Dışa Aktarma','Verileri harici sistemlere aktarabilir','fa-download'],
            ['validate_imports_hr','İçe Aktarma Doğrulama','İçe aktarılan verileri doğrulayabilir','fa-check-circle']
        ] as $i) {
            $permission_info[$i[0]] = [
                'title' => $i[1],
                'description' => $i[2],
                'icon' => 'fa-solid '.$i[3],
                'category' => 'Entegrasyon'
            ];
        }
    }

    return $permission_info[$permission] ?? [
        'title' => ucfirst(strtolower(str_replace('_', ' ', $permission))),
        'description' => 'İzin açıklaması mevcut değil',
        'icon' => 'fa-solid fa-check',
        'category' => 'Genel'
    ];
}

// Get user's personnel role/position information
$personnelRole = null;
try {
    error_log("DEBUG: Session data - employee_id: " . ($_SESSION['employee_id'] ?? 'NULL') . ", user: " . json_encode($_SESSION['user'] ?? []) . ", user variable: " . json_encode($user ?? []));
    $user_id_for_personnel = $user['kullanici_id'] ?? $employee_id;
    $personnelData = null;

    // 1. Try user_personnel_mapping
    $mappings = ($stmt = $pdo->prepare("SELECT * FROM user_personnel_mapping WHERE kullanici_id = ?")) && $stmt->execute([$user_id_for_personnel]) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    if (!empty($mappings)) {
        $personnelData = ($stmt = $pdo->prepare("SELECT personelid, freeentry, ad, soyad FROM personel WHERE personelid = ?")) && $stmt->execute([$mappings[0]['personelid']]) ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    }
    // 2. Try personel.associated_user_id
    if (!$personnelData) {
        $personel_by_user = ($stmt = $pdo->prepare("SELECT personelid, ad, soyad, associated_user_id FROM personel WHERE associated_user_id = ?")) && $stmt->execute([$user_id_for_personnel]) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if (!empty($personel_by_user)) {
            $personnelData = ($stmt = $pdo->prepare("SELECT personelid, freeentry, ad, soyad FROM personel WHERE associated_user_id = ? LIMIT 1")) && $stmt->execute([$user_id_for_personnel]) ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        }
    }
    // 3. Try name match
    if (!$personnelData && !empty($user['kullanici_adi'])) {
        $user_name = $user['kullanici_adi'];
        $personnelData = ($stmt = $pdo->prepare("SELECT personelid, freeentry, ad, soyad FROM personel WHERE CONCAT(ad, ' ', soyad) LIKE ? OR ad LIKE ? OR soyad LIKE ? LIMIT 1")) && $stmt->execute([$user_name, $user_name, $user_name]) ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    }
    // 4. Try employee_id as personelid
    if (!$personnelData) {
        $personnelData = ($stmt = $pdo->prepare("SELECT personelid, freeentry, ad, soyad FROM personel WHERE personelid = ? LIMIT 1")) && $stmt->execute([$employee_id]) ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    }
    // Extract role info
    if ($personnelData) {
        $freeentry = json_decode($personnelData['freeentry'] ?? '{}', true) ?: [];
        $personnelRole = [
            'role_name' => $freeentry['position'] ?? 'Belirtilmemiş',
            'role_description' => 'Personel pozisyonu',
            'department_name' => $freeentry['department_name'] ?? 'Belirtilmemiş',
            'personnel_name' => trim($personnelData['ad'] . ' ' . $personnelData['soyad'])
        ];
        error_log("DEBUG: SUCCESS - Final personnelRole array: " . json_encode($personnelRole));
    } else {
        error_log("DEBUG: FAILED - No personnel data found, personnelRole remains null");
    }
} catch (Exception $e) {
    error_log("ERROR - Failed to get personnel role: " . $e->getMessage());
}
// Get user's kullanici_id for activity tracking
// Use more robust user ID resolution similar to log.php
try {
    $kullanici_id = null;

    // First priority: Use kullanici_id from session user data
    if (!empty($user['kullanici_id'])) {
        $kullanici_id = $user['kullanici_id'];
        error_log("DEBUG: Using kullanici_id from session user data: $kullanici_id");
    }

    // Second priority: Check if employee_id exists in audit logs directly
    if (!$kullanici_id) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL");
        $stmt->execute([$employee_id]);
        $log_count = $stmt->fetchColumn();

        if ($log_count > 0) {
            $kullanici_id = $employee_id;
            error_log("DEBUG: Using employee_id directly (found $log_count logs): $kullanici_id");
        }
    }

    // Third priority: Try to find user_id through user_personnel_mapping
    if (!$kullanici_id && !empty($user['kullanici_id'])) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL");
        $stmt->execute([$user['kullanici_id']]);
        $log_count = $stmt->fetchColumn();

        if ($log_count > 0) {
            $kullanici_id = $user['kullanici_id'];
            error_log("DEBUG: Using user_id from mapping (found $log_count logs): $kullanici_id");
        }
    }

    // Fourth priority: Try associated_user_id from personnel table
    if (!$kullanici_id) {
        $stmt = $pdo->prepare("SELECT associated_user_id FROM personel WHERE personelid = ? AND associated_user_id IS NOT NULL");
        $stmt->execute([$employee_id]);
        $associated_user_id = $stmt->fetchColumn();

        if ($associated_user_id) {
            // Check if this associated_user_id has logs
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL");
            $stmt->execute([$associated_user_id]);
            $log_count = $stmt->fetchColumn();

            if ($log_count > 0) {
                $kullanici_id = $associated_user_id;
                error_log("DEBUG: Using associated_user_id from personel table (found $log_count logs): $kullanici_id");
            }
        }
    }

    // Final fallback: Use employee_id
    if (!$kullanici_id) {
        $kullanici_id = $employee_id;
        error_log("DEBUG: Using employee_id as fallback: $kullanici_id");
    }

    error_log("DEBUG: Final kullanici_id for activity tracking: $kullanici_id");

} catch (Exception $e) {
    error_log("Failed to get kullanici_id: " . $e->getMessage());
    $kullanici_id = $employee_id;
}

// Get recent activities for this user (last 50 activities)
try {
    $stmt = $pdo->prepare("SELECT * FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL ORDER BY created_at DESC LIMIT 50");
    $stmt->execute([$kullanici_id]);
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

    error_log("Kullanıcı Bilgileri: Found " . count($recent_activities) . " activities for user_id=$kullanici_id");

    // If no activities found with the resolved user_id, try employee_id as last resort
    if (empty($recent_activities) && $kullanici_id != $employee_id) {
        error_log("Kullanıcı Bilgileri: No activities found with resolved user_id=$kullanici_id, trying employee_id=$employee_id");
        $stmt->execute([$employee_id]);
        $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($recent_activities)) {
            error_log("Kullanıcı Bilgileri: Found " . count($recent_activities) . " activities using employee_id fallback");
        }
    }
} catch (Exception $e) {
    error_log("Error fetching recent activities: " . $e->getMessage());
    $recent_activities = [];
}

// Process activities to add rich details
foreach ($recent_activities as &$activity) {
    $nv = !empty($activity['new_values']) && is_array($tmp=json_decode($activity['new_values'],true)) ? $tmp : [];
    $ov = !empty($activity['old_values']) && is_array($tmp=json_decode($activity['old_values'],true)) ? $tmp : [];
    $d = $nv['details'] ?? $ov['details'] ?? null; $details = [];
    switch ($activity['action']) {
        case 'PAGE_ACCESS':
            if (is_array($d)) {
                if (!empty($d['page'])) $details[] = 'Sayfa: ' . $d['page'];
                if (!empty($d['parameters']) && is_array($d['parameters'])) $details[] = 'Parametreler: ' . count($d['parameters']);
            } break;
        case 'FORM_SUBMISSION':
            if (is_array($d)) {
                if (!empty($d['form_name'])) $details[] = 'Form: ' . $d['form_name'];
                if (array_key_exists('result', $d)) $details[] = 'Sonuç: ' . (is_scalar($d['result']) ? $d['result'] : 'Başarılı');
                if (!empty($d['data']) && is_array($d['data'])) $details[] = 'Alanlar: ' . count($d['data']);
            } break;
        case 'DATABASE_OPERATION':
            if ($activity['table_name']) $details[] = 'Tablo: ' . $activity['table_name'];
            if ($activity['record_id']) $details[] = 'Kayıt ID: ' . $activity['record_id'];
            if (is_array($d) && !empty($d['operation'])) $details[] = 'İşlem: ' . $d['operation'];
            break;
        case 'CREATE':
            if ($activity['table_name']) $details[] = 'Tablo: ' . $activity['table_name'];
            if ($activity['record_id']) $details[] = 'Kayıt ID: ' . $activity['record_id'];
            $details[] = 'Yeni kayıt oluşturuldu'; break;
        case 'UPDATE':
            if ($activity['table_name']) $details[] = 'Tablo: ' . $activity['table_name'];
            if ($activity['record_id']) $details[] = 'Kayıt ID: ' . $activity['record_id'];
            $details[] = 'Kayıt güncellendi'; break;
        case 'DELETE':
            if ($activity['table_name']) $details[] = 'Tablo: ' . $activity['table_name'];
            if ($activity['record_id']) $details[] = 'Kayıt ID: ' . $activity['record_id'];
            $details[] = 'Kayıt silindi'; break;
        case 'LOGIN': $details[] = 'Sisteme giriş yapıldı'; break;
        case 'LOGOUT': $details[] = 'Sistemden çıkış yapıldı'; break;
        default:
            if (is_array($d) && !empty($d)) {
                $pairs = []; $i=0;
                foreach ($d as $k => $v) {
                    $pairs[] = is_scalar($v) ? "$k: $v" : (is_array($v) ? "$k (" . count($v) . ")" : '');
                    if (++$i >= 3) break;
                }
                if ($pairs) $details[] = implode(', ', $pairs);
            }
    }
    if (empty($details)) {
        if ($activity['table_name']) $details[] = 'Tablo: ' . $activity['table_name'];
        if ($activity['record_id']) $details[] = 'Kayıt ID: ' . $activity['record_id'];
    }
    $activity['detay'] = implode(', ', $details) ?: 'Sistem işlemi';
}

// Get recent activity counts for this user (last 7 days)
try {
    // Get total activities count
    $total_activities_stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $total_activities_stmt->execute([$kullanici_id]);
    $total_activities = $total_activities_stmt->fetchColumn();
    
    // Get today's activity count
    $today_activities_stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND DATE(created_at) = CURDATE()");
    $today_activities_stmt->execute([$kullanici_id]);
    $today_activities = $today_activities_stmt->fetchColumn();
    
    // Get this week's activity count
    $week_activities_stmt = $pdo->prepare("SELECT COUNT(*) FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND YEARWEEK(created_at) = YEARWEEK(NOW())");
    $week_activities_stmt->execute([$kullanici_id]);
    $week_activities = $week_activities_stmt->fetchColumn();
    
    // If no activities found and kullanici_id is different from employee_id, try employee_id
    if ($total_activities == 0 && $kullanici_id != $employee_id) {
        $total_activities_stmt->execute([$employee_id]);
        $total_activities = $total_activities_stmt->fetchColumn();
        
        $today_activities_stmt->execute([$employee_id]);
        $today_activities = $today_activities_stmt->fetchColumn();
        
        $week_activities_stmt->execute([$employee_id]);
        $week_activities = $week_activities_stmt->fetchColumn();
        
        if ($total_activities > 0) {
            error_log("Kullanıcı Bilgileri: Found activity counts using employee_id fallback");
        }
    }
    
    error_log("Kullanıcı Bilgileri: Activity counts - Total: $total_activities, Today: $today_activities, Week: $week_activities");
} catch (Exception $e) {
    error_log("Error fetching activity counts: " . $e->getMessage());
    $total_activities = 0;
    $today_activities = 0;
    $week_activities = 0;
}

// Login timestamps for KPI usage
$current_login = null;
$previous_login = null;
try {
    $stmt = $pdo->prepare("SELECT created_at FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND action = 'LOGIN' ORDER BY created_at DESC LIMIT 2");
    $stmt->execute([$kullanici_id]);
    $logins = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // If no logins found and kullanici_id is different from employee_id, try employee_id
    if (empty($logins) && $kullanici_id != $employee_id) {
        $stmt->execute([$employee_id]);
        $logins = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($logins)) {
            error_log("Kullanıcı Bilgileri: Found login times using employee_id fallback");
        }
    }
    
    if (!empty($logins)) {
        $current_login = $logins[0] ?? null;
        $previous_login = $logins[1] ?? null;
    }
} catch (Exception $e) {
    error_log("Failed to get login times for KPIs: " . $e->getMessage());
}
// KPI activity insights (compact)
$unique_actions_count = $distinct_tables_count = 0; $last_activity_time = null;
if (!empty($recent_activities)) {
    $last_activity_time = $recent_activities[0]['created_at'] ?? null;
    $actions = $tables = [];
    foreach ($recent_activities as $ra) {
        !empty($ra['action']) && ($actions[$ra['action']] = 1);
        !empty($ra['table_name']) && ($tables[$ra['table_name']] = 1);
    }
    $unique_actions_count = count($actions); $distinct_tables_count = count($tables);
}
log_page_access('kullanici_bilgileri', ['description'=>'Kullanıcı Bilgileri sayfasına erişim','employee_id'=>$employee_id]);
log_user_action('PAGE_ACCESS', ['page'=>'kullanici_bilgileri','description'=>'Kullanıcı Bilgileri sayfasına erişim']);
$right_content = build_header_content([], true);
ob_start();
?>

<main class="container" id="main-content">
    <!-- Page Header -->
    <section class="row mb-4" aria-label="Sayfa Başlığı">
        <div class="col-12">
            <div class="card border-0 shadow-primary bg-light">
                <div class="card-header bg-dark text-light text-center">
                    <h1 class="card-title mb-0">
                        <i class="fa-solid fa-user fa-lg me-3" aria-hidden="true"></i>
                        Kullanıcı Bilgileri
                    </h1>
                </div>
 
            </div>
        </div>
    </section>

    <!-- Main Content - 3 Columns -->
    <section class="row g-4 align-items-stretch" aria-label="Ana İçerik">
        <!-- User Information -->
        <div class="col-12 col-lg-4">
            <div class="card h-100 d-flex flex-column border-0 shadow-medium bg-light">
                <div class="card-header bg-dark text-light">
                    <h2 class="card-title mb-0">
                        <i class="fa-solid fa-user me-2" aria-hidden="true"></i>
                        Temel Bilgiler
                    </h2>
                    <?php if (in_array('Administrator', $permissions)): ?>
                        <span class="badge bg-medium text-light ms-2">
                            <i class="fa-solid fa-crown me-1" aria-hidden="true"></i>Yönetici
                        </span>
                    <?php endif; ?>
                </div>
                
                <div class="card-body bg-light text-dark flex-grow-1 overflow-auto" style="max-height: 400px;">
                    <dl class="row">
                        <dt class="col-sm-4 text-dark">
                            <i class="fa-solid fa-user me-1" aria-hidden="true"></i>
                            Kullanıcı Adı
                        </dt>
                        <dd class="col-sm-8 text-dark"><?= htmlspecialchars($user['kullanici_adi'] ?? $user['kullaniciadi'] ?? 'N/A') ?></dd>
                        
                        <dt class="col-sm-4 text-dark">
                            <i class="fa-solid fa-id-card me-1" aria-hidden="true"></i>
                            Kullanıcı ID
                        </dt>
                        <dd class="col-sm-8 text-dark">#<?= htmlspecialchars($_SESSION['employee_id'] ?? 'N/A') ?></dd>
                        
                        <?php if (!empty($user['email'])): ?>
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-envelope me-1" aria-hidden="true"></i>
                                Email
                            </dt>
                            <dd class="col-sm-8 text-dark"><?= htmlspecialchars($user['email']) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <!-- Session Info Section -->
                    <div class="mb-4 pb-3 border-bottom border-primary">
                        <h5 class="text-dark mb-3">
                            <i class="fa-solid fa-circle-check me-2" aria-hidden="true"></i>
                            Oturum Bilgileri
                        </h5>
                        <dl class="row">
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                                Oturum Durumu
                            </dt>
                            <dd class="col-sm-8">
                                <?php if (isset($_SESSION['authenticated']) && $_SESSION['authenticated'] === true): ?>
                                    <span class="badge bg-primary text-light">
                                        <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Aktif
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-dark text-light">
                                        <i class="fa-solid fa-times me-1" aria-hidden="true"></i>Pasif
                                    </span>
                                <?php endif; ?>
                            </dd>
                            
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-key me-1" aria-hidden="true"></i>
                                Toplam İzin
                            </dt>
                            <dd class="col-sm-8 text-dark"><?= count($permissions) ?> izin</dd>
                        </dl>
                    </div>

                    <!-- Role Info Section -->
                    <div class="mb-4 pb-3 border-bottom border-primary">
                        <h5 class="text-dark mb-3">
                            <i class="fa-solid fa-briefcase me-2" aria-hidden="true"></i>
                            Rol Bilgileri
                        </h5>
                        

                        
                        <dl class="row">
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-briefcase me-1" aria-hidden="true"></i>
                                Personel Rolü
                            </dt>
                            <dd class="col-sm-8 text-dark">
                                <?php if ($personnelRole): ?>
                                    <strong><?= htmlspecialchars($personnelRole['role_name']) ?></strong><br>
                                    <small class="opacity-75"><?= htmlspecialchars($personnelRole['role_description']) ?></small>
                                <?php else: ?>
                                    <em class="opacity-75">Rol Belirtilmemiş</em>
                                <?php endif; ?>
                            </dd>
                            
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-building me-1" aria-hidden="true"></i>
                                Departman
                            </dt>
                            <dd class="col-sm-8 text-dark">
                                <?php if ($personnelRole && !empty($personnelRole['department_name'])): ?>
                                    <strong><?= htmlspecialchars($personnelRole['department_name']) ?></strong>
                                <?php else: ?>
                                    <em class="opacity-75">Departman Belirtilmemiş</em>
                                <?php endif; ?>
                            </dd>
                            
                            <?php if ($personnelRole && !empty($personnelRole['personnel_name'])): ?>
                                <dt class="col-sm-4 text-dark">
                                    <i class="fa-solid fa-user me-1" aria-hidden="true"></i>
                                    Personel Adı
                                </dt>
                                <dd class="col-sm-8 text-dark">
                                    <strong><?= htmlspecialchars($personnelRole['personnel_name']) ?></strong>
                                </dd>
                            <?php endif; ?>
                        </dl>
                    </div>

                    <!-- Login History Section -->
                    <div class="mb-4">
                        <h5 class="text-dark mb-3">
                            <i class="fa-solid fa-history me-2" aria-hidden="true"></i>
                            Giriş Geçmişi
                        </h5>
                        <dl class="row">
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-clock me-1" aria-hidden="true"></i>
                                Önceki Giriş
                            </dt>
                            <dd class="col-sm-8 text-dark">
                                <?php 
                                try {
                                    $stmt = $pdo->prepare("SELECT created_at FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND action = 'LOGIN' ORDER BY created_at DESC LIMIT 1 OFFSET 1");
                                    $stmt->execute([$employee_id]);
                                    $previous_login = $stmt->fetch(PDO::FETCH_COLUMN);
                                    echo $previous_login ? date('d.m.Y H:i', strtotime($previous_login)) : 'İlk giriş';
                                } catch (Exception $e) {
                                    error_log("Failed to get previous login time: " . $e->getMessage());
                                    echo isset($_SESSION['previous_login_time']) && $_SESSION['previous_login_time'] ? date('d.m.Y H:i', strtotime($_SESSION['previous_login_time'])) : 'İlk giriş';
                                }
                                ?>
                            </dd>
                            
                            <dt class="col-sm-4 text-dark">
                                <i class="fa-solid fa-sign-in-alt me-1" aria-hidden="true"></i>
                                Bu Giriş
                            </dt>
                            <dd class="col-sm-8 text-dark">
                                <?php 
                                try {
                                    $stmt = $pdo->prepare("SELECT created_at FROM user_audit_log WHERE user_id = ? AND user_id IS NOT NULL AND action = 'LOGIN' ORDER BY created_at DESC LIMIT 1");
                                    $stmt->execute([$employee_id]);
                                    $current_login = $stmt->fetch(PDO::FETCH_COLUMN);
                                    echo $current_login ? date('d.m.Y H:i', strtotime($current_login)) : 'Bilinmiyor';
                                } catch (Exception $e) {
                                    error_log("Failed to get current login time: " . $e->getMessage());
                                    echo isset($_SESSION['current_login_time']) ? date('d.m.Y H:i', strtotime($_SESSION['current_login_time'])) : 'Bilinmiyor';
                                }
                                ?>
                            </dd>
                        </dl>
                    </div>
                </div>
                
                <div class="card-footer bg-light" style="background-color: var(--pure-white) !important;">
                    <div class="row g-3">
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-sign-in-alt fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= !empty($previous_login) ? date('d.m.Y H:i', strtotime($previous_login)) : 'İlk giriş' ?></div>
                                <small class="text-dark opacity-75">Son Giriş</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-calendar-day fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= (int)($today_activities ?? 0) ?></div>
                                <small class="text-dark opacity-75">Bugünkü Aktivite</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-calendar-week fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= (int)($week_activities ?? 0) ?></div>
                                <small class="text-dark opacity-75">Haftalık Aktivite</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

                <!-- Recent Activity -->
        <div class="col-12 col-lg-4">
            <div class="card h-100 d-flex flex-column border-0 shadow-medium bg-light">
                <div class="card-header bg-dark text-light">
                    <h2 class="card-title mb-0">
                        <i class="fa-solid fa-history me-2" aria-hidden="true"></i>
                        Son Aktiviteler
                    </h2>
                </div>
                
                <!-- Activity Summary Statistics -->
                <div class="card-body bg-light text-dark flex-grow-1 overflow-auto" style="max-height: 400px;">
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-md-3">
                            <div class="text-center">
                                <div class="text-primary fw-bold fs-4"><?= (int)$total_activities ?></div>
                                <div class="text-dark small">Toplam (7 gün)</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-center">
                                <div class="text-primary fw-bold fs-4"><?= (int)$today_activities ?></div>
                                <div class="text-dark small">Bugün</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-center">
                                <div class="text-primary fw-bold fs-4"><?= (int)$week_activities ?></div>
                                <div class="text-dark small">Bu Hafta</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-center">
                                <div class="text-primary fw-bold fs-4"><?= (int)$unique_actions_count ?></div>
                                <div class="text-dark small">Farklı İşlem</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="activity-list">
                        <?php if (!empty($recent_activities)): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($recent_activities as $activity): 
                                    $activity_info = get_activity_display_info($activity['action'], $activity['table_name']);
                                    $activity_details = $activity['detay'];
                                ?>
                                    <div class="list-group-item bg-light border-primary">
                                        <div class="d-flex w-100 justify-content-between align-items-start mb-2">
                                            <h6 class="mb-1 text-dark">
                                                <i class="fa-solid <?= $activity_info['icon'] ?? 'fa-info-circle' ?> me-2" aria-hidden="true"></i><?= htmlspecialchars($activity_info['title']) ?>
                                            </h6>
                                            <small class="text-dark opacity-75">
                                                <i class="fa-solid fa-clock me-1" aria-hidden="true"></i><?= date('H:i', strtotime($activity['created_at'])) ?>
                                            </small>
                                        </div>
                                        <p class="mb-2 text-dark opacity-75"><?= htmlspecialchars($activity_info['description']) ?></p>
                                        
                                        <?php if (!empty($activity_details) && $activity_details !== 'Sistem işlemi'): ?>
                                            <div class="mb-2">
                                                <small class="text-dark opacity-75">
                                                    <i class="fa-solid fa-info-circle me-1" aria-hidden="true"></i><?= htmlspecialchars($activity_details) ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($activity['record_id'] || $activity['table_name']): ?>
                                            <div class="mb-2">
                                                <?php if ($activity['table_name']): ?>
                                                    <span class="badge bg-medium text-light me-2">
                                                        <i class="fa-solid fa-database me-1" aria-hidden="true"></i><?= htmlspecialchars($activity['table_name']) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($activity['record_id']): ?>
                                                    <span class="badge bg-primary text-light">
                                                        <i class="fa-solid fa-hashtag me-1" aria-hidden="true"></i>ID: <?= htmlspecialchars($activity['record_id']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-dark opacity-75"><?= date('d.m.Y', strtotime($activity['created_at'])) ?></small>
                                            <?php if ($activity['table_name']): ?>
                                                <small class="text-dark opacity-75">
                                                    <i class="fa-solid fa-table me-1" aria-hidden="true"></i><?= htmlspecialchars($activity['table_name']) ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fa-solid fa-inbox fa-3x text-medium opacity-50 mb-3" aria-hidden="true"></i>
                                <h5 class="text-dark">Henüz aktivite yok</h5>
                                <p class="text-dark opacity-75">Sistem aktiviteleriniz burada görünecek</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card-footer bg-light" style="background-color: var(--pure-white) !important;">
                    <div class="row g-3 mb-3">
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-list-check fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= (int)$unique_actions_count ?></div>
                                <small class="text-dark opacity-75">Eşsiz Aksiyon</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-table fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= (int)$distinct_tables_count ?></div>
                                <small class="text-dark opacity-75">Modül/Tablo</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-clock fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= !empty($last_activity_time) ? date('d.m.Y H:i', strtotime($last_activity_time)) : '-' ?></div>
                                <small class="text-dark opacity-75">Son Aktivite</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <a href="log.php?username=<?= urlencode($user['kullanici_adi'] ?? $user['kullaniciadi'] ?? '') ?>&quick_filter=last_7_days" 
                           class="btn btn-outline-primary">
                            <i class="fa-solid fa-external-link-alt me-2" aria-hidden="true"></i>Tüm Aktiviteleri Görüntüle
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Permissions (moved into main row as third column) -->
        <div class="col-12 col-lg-4">
            <div class="card h-100 d-flex flex-column border-0 shadow-medium bg-light">
                <div class="card-header bg-dark text-light">
                    <h2 class="card-title mb-0">
                        <i class="fa-solid fa-shield-alt me-2" aria-hidden="true"></i>
                        Yetkiler
                    </h2>
                    <span class="badge bg-medium text-light ms-2">
                        <i class="fa-solid fa-key me-1" aria-hidden="true"></i><?= count($permissions) ?> izin
                    </span>
                </div>
                <?php
                $permissions_by_category = [];
                foreach ($permissions as $p) {
                    $i = get_permission_display_info($p);
                    $permissions_by_category[$i['category']][] = $i;
                }
                ?>
                <div class="card-body bg-light text-dark flex-grow-1 overflow-auto" style="max-height: 400px;">
                    <?php foreach ($permissions_by_category as $category => $category_permissions): ?>
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="text-dark mb-0">
                                    <i class="fa-solid fa-folder me-2" aria-hidden="true"></i><?= htmlspecialchars($category) ?>
                                </h5>
                                <span class="badge bg-medium text-light"><?= count($category_permissions) ?></span>
                            </div>
                            <div class="list-group list-group-flush">
                                <?php foreach ($category_permissions as $permission_info): ?>
                                    <div class="list-group-item bg-light border-primary">
                                        <div class="d-flex align-items-start">
                                            <div class="me-3 mt-1">
                                                <i class="fa-solid <?= $permission_info['icon'] ?? 'fa-check' ?> text-primary" aria-hidden="true"></i>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h6 class="text-dark mb-1"><?= htmlspecialchars($permission_info['title']) ?></h6>
                                                <p class="text-dark opacity-75 mb-0 small"><?= htmlspecialchars($permission_info['description']) ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="card-footer bg-light" style="background-color: var(--pure-white) !important;">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-key fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= count($permissions) ?></div>
                                <small class="text-dark opacity-75">Toplam İzin</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-center">
                                <div class="text-dark mb-1"><i class="fa-solid fa-folder fa-lg" aria-hidden="true"></i></div>
                                <div class="text-dark fw-bold"><?= count($permissions_by_category) ?></div>
                                <small class="text-dark opacity-75">Kategoriler</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </section>

    <!-- User Permissions -->
    
</main>

<?php
$content = ob_get_clean();
render_full_page('Kullanıcı Bilgileri - İnsan Kaynakları Modülü',$content,true,'dashboard.php',true,$right_content,'container','','');
?>
