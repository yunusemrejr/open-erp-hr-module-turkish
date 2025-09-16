<?php
require_once 'init.php';
$pdo = $dbManager->getConnection('main');

try {
    $kpi_query = "
        SELECT COUNT(*) as kpi_count FROM personel p
        LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
        LEFT JOIN iletisim i ON p.personelid = i.personelid
        WHERE (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
        AND (JSON_EXTRACT(p.freeentry, '$.mail_adres') IS NULL OR JSON_EXTRACT(p.freeentry, '$.mail_adres') NOT LIKE '%test.bot%')
        AND (i.kisisel_mail IS NULL OR i.kisisel_mail NOT LIKE '%test.bot%')
        AND p.mevcut_calisma_durumu = 'Çalışıyor'
    ";
    $kpi_stmt = $pdo->query($kpi_query);
    $kpi_result = $kpi_stmt->fetch(PDO::FETCH_ASSOC);
    echo 'KPI Query Result: ' . $kpi_result['kpi_count'] . PHP_EOL;

    // Also check total personnel
    $total_query = 'SELECT COUNT(*) as total FROM personel WHERE mevcut_calisma_durumu = "Çalışıyor"';
    $total_stmt = $pdo->query($total_query);
    $total_result = $total_stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Total Çalışıyor Personnel: ' . $total_result['total'] . PHP_EOL;

    // Check test bot emails
    $test_query = 'SELECT COUNT(*) as test_count FROM kullanici WHERE email LIKE "%test.bot%"';
    $test_stmt = $pdo->query($test_query);
    $test_result = $test_stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Test Bot Users: ' . $test_result['test_count'] . PHP_EOL;

    // Check test bot personnel emails
    $test_personnel_query = 'SELECT COUNT(*) as test_count FROM personel WHERE JSON_EXTRACT(freeentry, "$.mail_adres") LIKE "%test.bot%"';
    $test_personnel_stmt = $pdo->query($test_personnel_query);
    $test_personnel_result = $test_personnel_stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Test Bot Personnel Emails: ' . $test_personnel_result['test_count'] . PHP_EOL;

    // Check test bot iletisim emails
    $test_iletisim_query = 'SELECT COUNT(*) as test_count FROM iletisim WHERE kisisel_mail LIKE "%test.bot%" OR sirket_mail LIKE "%test.bot%"';
    $test_iletisim_stmt = $pdo->query($test_iletisim_query);
    $test_iletisim_result = $test_iletisim_stmt->fetch(PDO::FETCH_ASSOC);
    echo 'Test Bot Iletisim Emails: ' . $test_iletisim_result['test_count'] . PHP_EOL;

} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
?>
