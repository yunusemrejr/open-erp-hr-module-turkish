<?php
/**
 * YUNUS ERP HR System - Help Table Creation Script
 * Run this script to create the help table and populate sample data
 */

// Start session and check authentication
session_start();

// Check if user is administrator
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions']) ||
    !in_array('Administrator', $_SESSION['permissions'] ?? [])
) {
    die('Bu işlem için yönetici yetkisi gereklidir.');
}

// Include required files
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/db.php';

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection();

    echo "<h2>Yardım Sistemi Kurulumu</h2>";

    // Check if help table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'help'");
    $tableExists = $tableCheck->rowCount() > 0;

    if ($tableExists) {
        echo "<p style='color: green;'>✅ Help tablosu zaten mevcut.</p>";

        // Check if data exists
        $count = $pdo->query('SELECT COUNT(*) FROM help')->fetchColumn();
        echo "<p>Mevcut kayıt sayısı: <strong>$count</strong></p>";

        if ($count == 0) {
            echo "<h3>Örnek Veri Ekleme</h3>";
            echo "<form method='POST' action=''>
                <button type='submit' name='populate' class='btn btn-primary'>
                    Örnek Yardım Verilerini Ekle
                </button>
            </form>";
        }
    } else {
        echo "<p style='color: orange;'>⚠️ Help tablosu bulunamadı. Oluşturuluyor...</p>";

        // Create help table
        $createTableSQL = "
            CREATE TABLE `help` (
              `help_id` int(11) NOT NULL,
              `title` varchar(255) NOT NULL,
              `content` longtext NOT NULL,
              `keywords` text DEFAULT NULL,
              `required_permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`required_permissions`)),
              `category` varchar(100) DEFAULT NULL,
              `is_active` tinyint(1) DEFAULT 1,
              `created_at` timestamp NULL DEFAULT current_timestamp(),
              `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              `created_by` int(11) DEFAULT NULL,
              `updated_by` int(11) DEFAULT NULL,
              `display_order` int(11) DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
        ";

        $pdo->exec($createTableSQL);

        // Add indexes
        $pdo->exec("ALTER TABLE `help` ADD PRIMARY KEY (`help_id`)");
        $pdo->exec("ALTER TABLE `help` ADD KEY `idx_help_category` (`category`)");
        $pdo->exec("ALTER TABLE `help` ADD KEY `idx_help_active` (`is_active`)");
        $pdo->exec("ALTER TABLE `help` ADD KEY `idx_help_permissions` (`required_permissions`(255))");
        $pdo->exec("ALTER TABLE `help` ADD KEY `idx_help_display_order` (`display_order`)");

        // Add auto increment
        $pdo->exec("ALTER TABLE `help` MODIFY `help_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11");

        echo "<p style='color: green;'>✅ Help tablosu başarıyla oluşturuldu.</p>";
        echo "<p>Şimdi örnek verileri ekleyebilirsiniz.</p>";

        echo "<form method='POST' action=''>
            <button type='submit' name='populate' class='btn btn-primary'>
                Örnek Yardım Verilerini Ekle
            </button>
        </form>";
    }

    // Handle populate request
    if (isset($_POST['populate'])) {
        $sampleData = [
            [1, 'İzin Talebi Nasıl Yapılır?', 'İzin talebi yapmak için İzin Talebi sayfasını kullanabilirsiniz. Başlangıç ve bitiş tarihlerini seçin, izin türünü belirtin (yıllık izin, hastalık izni vb.), açıklama yazın ve talebinizi gönderin. Talebiniz yöneticiniz tarafından onaylandıktan sonra izin bakiyenizden otomatik olarak düşülecektir. İzin taleplerinizi takip etmek için İzinler sayfasını kullanabilirsiniz.', 'izin,talep,yıllık,izin,yapmak,başvuru,mazeret,hastalık', '["make_izin_talebi_your_my_user_hr","make_izin_talebi_for_any_user_hr"]', 'İzin Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 1],
            [2, 'Bekleyen İzinler Nasıl Onaylanır?', 'Bekleyen İzinler sayfasından tüm bekleyen izin taleplerini görüntüleyebilir ve onaylayabilir/reddedebilirsiniz. Her izin talebi için personel bilgileri, talep tarihi, izin türü ve açıklamayı inceleyebilir, uygun kararı verebilirsiniz. Onaylanan talepler otomatik olarak personelin izin bakiyesinden düşülür.', 'bekleyen,izin,onay,red,approve,reject,talep,çalışan', '["approve_bekleyen_izinler_of_anyone_hr","reject_bekleyen_izinler_of_anyone_hr","view_bekleyen_izinler_list_hr"]', 'İzin Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 2],
            [3, 'Personel Listesi Nasıl Kullanılır?', 'Personel Listesi sayfasından tüm çalışanları görüntüleyebilir, arama yapabilir ve detaylarına ulaşabilirsiniz. İsim, sicil numarası veya departmana göre filtreleme yapabilir, çalışanların iletişim bilgileri, pozisyonları ve çalışma durumlarını görebilirsiniz. Gelişmiş arama ve filtreleme seçeneklerini kullanarak istediğiniz kriterlere göre personelleri listeleyebilirsiniz.', 'personel,liste,çalışan,arama,filtre,sicil,departman,pozisyon', '["view_personnel_list_hr","view_others_personnel_details_hr"]', 'Personel Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 3],
            [4, 'İzin Durumu ve Bakiyeleri Nasıl Yönetilir?', 'İzinler sayfasından personellerin izin bakiyelerini görüntüleyebilir, düzenleyebilir ve yönetebilirsiniz. Yıllık izin, hastalık izni, mazeret izni gibi tüm izin türlerinin güncel bakiyelerini takip edebilirsiniz. İzin günleri ekleme/çıkarma, izin türleri yönetimi ve geçmiş izin kayıtları görüntüleme işlemlerini yapabilirsiniz.', 'izin,bakiye,kontrol,durum,yönetim,yıllık,hastalık,mazeret', '["view_personnel_izin_durumu_list_hr","edit_izin_days_for_anyone_hr","add_new_izin_days_for_anyone_hr"]', 'İzin Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 4],
            [5, 'Yeni Personel Nasıl Eklenir?', 'Yeni personel eklemek için Personel Oluştur sayfasını kullanabilirsiniz. Kişisel bilgiler (TC kimlik, ad-soyad, doğum tarihi), iletişim bilgileri (telefon, e-posta, adres), çalışma bilgileri (departman, pozisyon, işe giriş tarihi) ve diğer gerekli alanları doldurarak yeni personel kaydı oluşturabilirsiniz. Sistem otomatik olarak sicil numarası atar.', 'personel,ekle,yeni,oluştur,sicil,kayıt,kayıt,çalışan', '["create_new_personnel_hr","edit_any_personnel_hr"]', 'Personel Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 5],
            [6, 'Departman Yönetimi Nasıl Yapılır?', 'Departman Yönetimi sayfasından departman bilgilerini görüntüleyebilir, düzenleyebilir ve yeni departmanlar oluşturabilirsiniz. Her departmanın detaylı bilgilerini (adres, telefon, yetkili kişi), ilişkilendirilmiş personelleri ve departman bazlı raporları takip edebilirsiniz. Departmanlar arası personel transferleri de bu sayfadan yönetilebilir.', 'departman,yönetim,oluştur,düzenle,transfer,çalışan,organizasyon', '["view_departments_list_hr","view_department_details_hr","edit_any_department_hr","create_new_department_hr"]', 'Departman Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 6],
            [7, 'İzin Günleri Nasıl Düzenlenir?', 'Personellerin izin günlerini manuel olarak ekleyebilir, çıkarabilir veya düzenleyebilirsiniz. İzin bakiyesi düzeltmeleri, geçmiş dönem düzeltmeleri ve özel durumlar için izin günü ayarlamaları yapabilirsiniz. Bu işlemler için kapsamlı izin yönetimi yetkilerine sahip olmanız gerekir.', 'izin,gün,düzenle,ekle,çıkar,bakiye,düzeltme,yönetim', '["add_new_izin_days_for_anyone_hr","edit_izin_days_for_anyone_hr","reset_izin_days_for_anyone_hr"]', 'İzin Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 7],
            [8, 'Kişisel Bilgiler Nasıl Güncellenir?', 'Kullanıcı Bilgileri sayfasından kendi personel bilgilerinizi görüntüleyebilir ve güncelleyebilirsiniz. Kişisel bilgiler, iletişim bilgileri, adres bilgileri, eğitim geçmişi, sertifikalar, dil bilgileri, askeri hizmet bilgileri ve diğer detayları düzenleyebilirsiniz. Profil fotoğrafı yükleme ve şifre değişikliği de bu sayfadan yapılır.', 'profil,bilgi,güncelle,kullanıcı,kişisel,eğitim,sertifika,dil', '["view_my_personnel_details_hr","edit_my_personnel_hr"]', 'Kullanıcı Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 8],
            [9, 'Dashboard Nasıl Kullanılır?', 'Dashboard (Ana Sayfa) sistem özetini ve önemli bilgileri görüntüler. Bekleyen izin talepleri sayısı, personel istatistikleri, departman bilgileri, sistem durumu ve hızlı erişim bağlantıları bulunur. Ana menüden tüm modüllere kolay erişim sağlayabilirsiniz.', 'dashboard,özet,istatistik,ana,sayfa,menü,navigasyon', '["view_dashboard_hr"]', 'Genel', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 9],
            [10, 'Sistem Logları Nasıl Görüntülenir?', 'Log Kayıtları sayfasından sistemdeki tüm işlemleri takip edebilirsiniz. Kullanıcı giriş/çıkışları, veri değişiklikleri, izin işlemleri, hata kayıtları ve güvenlik olayları hakkında detaylı bilgi alabilirsiniz. Logları tarih, kullanıcı veya işlem türüne göre filtreleyebilirsiniz.', 'log,kayıt,görüntüle,takip,güvenlik,hata,işlem', '["view_logs_page_in_full_hr","view_logs_page_for_only_my_user_hr"]', 'Sistem Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 10],
            [11, 'HR Kontrol Merkezi Nasıl Kullanılır?', 'HR Kontrol Merkezi sayfasından kullanıcı-personel eşleştirmelerini yönetebilirsiniz. Sistem kullanıcılarını personel kayıtları ile ilişkilendirebilir, yetki gruplarını düzenleyebilir ve kullanıcı eşleştirme işlemlerini takip edebilirsiniz. Bu sayfa gelişmiş HR yönetimi için kullanılır.', 'hr,kontrol,merkezi,eşleştirme,kullanıcı,personel,yetki', '["view_hr_control_center_hr","add_new_personel_eslestirmeleri_for_anyone_in_hr_control_center_hr"]', 'Sistem Yönetimi', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 11],
            [12, 'Yardım Sistemi Nasıl Kullanılır?', 'Yardım sayfasından sistem kullanımı hakkında detaylı bilgi alabilirsiniz. Kategorilere göre veya arama yaparak istediğiniz konuda yardım bulabilir, adım adım talimatları takip edebilirsiniz. Her yardım konusu için gerekli izinler belirtilmiştir.', 'yardım,sistem,kullanım,talimat,kılavuz,rehber', '[]', 'Genel', 1, '2025-01-01 00:00:00', '2025-01-01 00:00:00', 1, 1, 12]
        ];

        $stmt = $pdo->prepare("INSERT INTO help (help_id, title, content, keywords, required_permissions, category, is_active, created_at, updated_at, created_by, updated_by, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $inserted = 0;
        foreach ($sampleData as $data) {
            try {
                $stmt->execute($data);
                $inserted++;
            } catch (Exception $e) {
                echo "<p style='color: red;'>Hata: " . $e->getMessage() . "</p>";
            }
        }

        echo "<p style='color: green;'>✅ $inserted adet örnek yardım verisi başarıyla eklendi.</p>";
        echo "<p><a href='help.php' class='btn btn-success'>Yardım Sistemini Test Et</a></p>";
    }

} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Hata: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Lütfen sistem yöneticisi ile iletişime geçin.</p>";
}
?>
