<?php
/**
 * YUNUS ERP HR System - Update Help Content Script
 * Updates existing help content with new step-by-step guides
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

    echo "<h2>Yardım İçeriği Güncellemesi</h2>";

    // New step-by-step help content
    $updatedContent = [
        1 => '• Ana menüye geri gidin
• "İzin Talebi" butonuna tıklayın
• Başlangıç ve bitiş tarihlerini seçin
• İzin türünü belirtin (Yıllık İzin, Hastalık İzni vb.)
• Açıklama bölümüne nedeninizi yazın
• "Gönder" butonuna tıklayın
• Yönetici onayından sonra izin bakiyeniz güncellenecektir',

        2 => '• Ana menüye geri gidin
• "Bekleyen İzinler" butonuna tıklayın
• Personel bilgilerini inceleyin (ad soyad, departman)
• Talep tarihini ve izin türünü kontrol edin
• Mevcut izin bakiyesini görüntüleyin
• Son izin geçmişini gözden geçirin
• Onaylamak için "Onayla" butonuna tıklayın
• Reddetmek için "Reddet" butonuna tıklayın
• Gerekirse yanıt notu ekleyin (maksimum 500 karakter)
• İşlem otomatik olarak loglanır',

        3 => '• Ana menüye geri gidin
• "Personel Listesi" butonuna tıklayın
• Filtre seçeneklerini kullanın (departman, pozisyon, çalışma durumu)
• Çalışanların temel bilgilerini görüntüleyin
• Sıralama seçeneklerini belirleyin (ad, soyad, departman vb.)
• Detayları görmek için çalışan adına tıklayın
• Modüler bölüm sistemi ile farklı bilgilere erişin',

        4 => '• Ana menüye geri gidin
• "İzinler" butonuna tıklayın
• Personel listesini görüntüleyin
• İzin türlerini seçin (yıllık, hastalık, mazeret)
• Güncel bakiyeleri kontrol edin
• Kullanılan izin günlerini görüntüleyin
• Kalan izin günlerini takip edin
• İzin günleri ekleme/çıkarma işlemi yapın
• Aktif izin iptal etme
• Bekleyen izin taleplerini görüntüleyin',

        5 => '• Ana menüye geri gidin
• "Personel Oluştur" butonuna tıklayın
• Personel adını ve soyadını girin
• Sistem otomatik olarak "Çalışıyor" durumunu ayarlar
• Temel kayıt oluşturulur
• Düzenleme sayfasında detaylı bilgiler ekleyin
• Kişisel bilgiler, iletişim bilgileri girin
• Çalışma bilgileri ve diğer detayları tamamlayın',

        6 => '• Ana menüye geri gidin
• "Departman Listesi" butonuna tıklayın
• Departman listesini görüntüleyin
• Yeni departman oluşturmak için "Ekle" butonuna tıklayın
• Mevcut departmanları düzenlemek için departman adına tıklayın
• Temel bilgiler, yasal bilgiler girin
• Adres bilgileri ekleyin
• Şirket profili entegrasyonu ile yasal bilgileri otomatik doldurun
• İlişkili şirket belgelerine erişin',

        7 => '• Ana menüye geri gidin
• "İzinler" butonuna tıklayın
• Personel seçin
• İzin günleri ekleme/çıkarma işlemi yapın
• İzin bakiyesi düzeltmeleri gerçekleştirin
• Geçmiş dönem düzeltmeleri yapın
• Özel durumlar için ayarlamalar yapın
• Kullanılan izin günlerini sıfırlayın
• İzin kayıtlarını iptal edin',

        8 => '• Ana menüye geri gidin
• "Kullanıcı Bilgileri" butonuna tıklayın
• Kişisel bilgiler bölümünü düzenleyin
• İletişim bilgileri güncelleyin
• Adres bilgileri ekleyin veya düzenleyin
• Eğitim geçmişi, sertifikalar girin
• Dil bilgileri, askeri hizmet ekleyin
• Pasaport, çalışma geçmişi düzenleyin
• Sağlık bilgileri, acil durum ekleyin
• Sürücü belgesi, kredi kartı bilgileri girin
• Yan haklar, demirbaş zimmet bilgilerini güncelleyin
• Profil fotoğrafı yükleyin
• Şifre değişikliği yapın',

        9 => '• Ana menüye geri gidin
• Ana sayfa (Dashboard) otomatik olarak yüklenir
• Bekleyen izin talepleri sayısını görüntüleyin
• Toplam personel istatistiklerini inceleyin
• Departman bilgilerini kontrol edin
• Şu anda izinde olan personel sayısını görün
• Hızlı erişim bağlantılarını kullanın
• Personel listesine gidin
• Departman yönetimine erişin
• İzin işlemleri sayfasına gidin',

        10 => '• Ana menüye geri gidin
• "Log Kayıtları" butonuna tıklayın
• Sistemdeki tüm işlemleri takip edin
• Kullanıcı giriş/çıkışlarını görüntüleyin
• Veri değişikliklerini inceleyin
• İzin işlemlerini kontrol edin
• Hata kayıtlarını gözden geçirin
• Güvenlik olaylarını takip edin
• Tarih, kullanıcı veya işlem türüne göre filtreleyin',

        11 => '• Ana menüye geri gidin
• "HR Kontrol Merkezi" butonuna tıklayın
• Kullanıcı-personel eşleştirmelerini görüntüleyin
• Sistem kullanıcılarını personel kayıtları ile ilişkilendirin
• Yeni eşleştirme işlemleri gerçekleştirin
• Kullanıcı eşleştirme işlemlerini takip edin
• Gelişmiş HR yönetimi özelliklerini kullanın',

        12 => '• Ana menüye geri gidin
• "Personel Bilgileri" butonuna tıklayın
• Kendi personel bilgilerinizi görüntüleyin
• Kişisel bilgiler bölümünü inceleyin
• İletişim bilgileri kısmını kontrol edin
• Eğitim geçmişi ve sertifikalarınızı görün
• Çalışma geçmişi bilgilerinizi gözden geçirin
• Sağlık ve diğer bilgileri kontrol edin',

        13 => '• Ana menüye geri gidin
• "Personel Bilgileri" butonuna tıklayın
• Düzenleme moduna geçin
• Kişisel bilgiler bölümünü güncelleyin
• İletişim bilgileri kısmını düzenleyin
• Eğitim geçmişi ve sertifikalar ekleyin
• Çalışma geçmişi bilgilerini güncelleyin
• Sağlık ve diğer bilgileri düzenleyin
• Değişiklikleri kaydedin'
    ];

    $stmt = $pdo->prepare("UPDATE help SET content = ?, updated_at = NOW() WHERE help_id = ?");
    $updated = 0;

    foreach ($updatedContent as $helpId => $content) {
        try {
            $stmt->execute([$content, $helpId]);
            $updated++;
            echo "<p style='color: green;'>✅ Yardım ID $helpId başarıyla güncellendi.</p>";
        } catch (Exception $e) {
            echo "<p style='color: red;'>❌ Yardım ID $helpId güncellenirken hata: " . $e->getMessage() . "</p>";
        }
    }

    echo "<h3>Güncelleme Tamamlandı</h3>";
    echo "<p style='color: green;'>✅ $updated adet yardım içeriği başarıyla güncellendi.</p>";
    echo "<p><a href='help.php' class='btn btn-success'>Yardım Sistemini Test Et</a></p>";

} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Hata: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Lütfen sistem yöneticisi ile iletişime geçin.</p>";
}
?>
