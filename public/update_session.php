<?php
session_start();

if (!isset($_SESSION['authenticated'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/Logger.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('update_session');

try {
    // Fetch fresh user data from database
    $stmt = $auth_pdo->prepare('SELECT * FROM kullanici WHERE kullanici_adi = ? LIMIT 1');
    $stmt->execute([$_SESSION['user']['kullaniciadi']]);
    $user_from_db = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user_from_db) {
        // Update session with fresh database permissions
        $_SESSION['user']['rol'] = $user_from_db['rol'];
        
        // Log the update
        try {
            Logger::getInstance()->info('Session permissions updated', [
                'username' => $_SESSION['user']['kullaniciadi'] ?? 'Unknown',
                'roles' => $user_from_db['rol']
            ]);
            log_user_action('SESSION_PERMISSIONS_UPDATE', [
                'username' => $_SESSION['user']['kullaniciadi'] ?? 'Unknown'
            ]);
        } catch (Exception $e) {}
        
        echo "<!DOCTYPE html>
<html lang='tr'>
<head>
    <meta charset='UTF-8'>
    <title>İzinler Güncellendi</title>
</head>
<body>
    <h2>✅ İzinler Başarıyla Güncellendi!</h2>
    <p><strong>Yeni İzinler:</strong> " . htmlspecialchars($user_from_db['rol']) . "</p>
    <p><a href='dashboard.php'>Dashboard'a Dön</a></p>
    <p><a href='izinler.php'>İzinler Sayfasını Test Et</a></p>
    <p><a href='departman_list.php'>Departmanlar Sayfasını Test Et</a></p>
    <script>
        setTimeout(function(){
            window.location.href = 'dashboard.php';
        }, 3000);
    </script>
</body>
</html>";
        
    } else {
        echo "Hata: Kullanıcı veritabanında bulunamadı.";
    }
    
} catch (Exception $e) {
    echo "Hata: " . $e->getMessage();
}
?> 