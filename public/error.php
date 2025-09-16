<?php
/**
 * YUNUS ERP HR System - Error Page
 * Handles 403 and 404 errors
 */

$error_code = $_SERVER['REDIRECT_STATUS'] ?? 404;
$error_message = '';

switch ($error_code) {
    case 403:
        $error_message = 'Erişim Reddedildi';
        $error_description = 'Bu sayfaya erişim yetkiniz bulunmamaktadır.';
        break;
    case 404:
        $error_message = 'Sayfa Bulunamadı';
        $error_description = 'Aradığınız sayfa mevcut değil veya taşınmış olabilir.';
        break;
    default:
        $error_message = 'Hata Oluştu';
        $error_description = 'Beklenmeyen bir hata oluştu.';
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>YUNUS ERP HR System - <?php echo $error_message; ?></title>
   
</head>
<body>
    <div>
        <h1><?php echo $error_code; ?></h1>
        <h2><?php echo $error_message; ?></h2>
        <p><?php echo $error_description; ?></p>
        <a href="/">Ana Sayfaya Dön</a>
    </div>
</body>
</html> 