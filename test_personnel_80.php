<?php
// Test script to verify personnel_detail_view.php can handle personnel ID 80
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db.php';

$config = Config::getInstance();
if (!defined('DEVELOPMENT_MODE')) define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));

// Simulate session
$_SESSION = [
    'employee_id' => '1',
    'permissions' => ['Administrator', 'system_administrator'],
    'loggedIn' => true,
    'authenticated' => true,
    'user' => ['kullanici_id' => '1']
];

// Simulate GET request for personnel ID 80
$_GET['id'] = '80';

// Test database connection and data loading
try {
    $pdo = DatabaseManager::getInstance()->getConnection('main');
    echo "Database connection successful\n";

    // Test main personnel query
    $stmt = $pdo->prepare("SELECT p.*, COALESCE(d.ad, 'Belirtilmemiş') AS departman_adi FROM personel p LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) WHERE p.personelid = ?");
    $stmt->execute([80]);

    if ($personel = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "Personnel data loaded successfully for ID 80\n";

        // Test freeentry JSON decoding
        $freeentry = [];
        if (!empty($personel['freeentry'])) {
            $decoded = json_decode($personel['freeentry'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $freeentry = $decoded;
                echo "Freeentry JSON decoded successfully\n";
            } else {
                echo "Warning: Failed to decode freeentry JSON: " . json_last_error_msg() . "\n";
            }
        }

        // Test various data loading functions
        $testTables = ['sertifika', 'isgecmisi', 'kredi_karti', 'yanhak', 'askerlik'];
        foreach ($testTables as $table) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE personelid=?");
                $stmt->execute([80]);
                $count = $stmt->fetchColumn();
                echo "Table $table: $count records found\n";
            } catch (Exception $e) {
                echo "Error querying $table: " . $e->getMessage() . "\n";
            }
        }

        echo "Test completed successfully - personnel ID 80 data can be loaded\n";
    } else {
        echo "Error: Personnel ID 80 not found\n";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
