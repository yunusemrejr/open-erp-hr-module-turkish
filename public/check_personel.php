<?php
/**
 * Check Personel Table for yunusemrevurgun
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/db.php';

$config = Config::getInstance();

// Only allow access with maintenance key
$key = $_GET['key'] ?? '';
if ($key !== $config->get('MAINTENANCE_KEY')) {
    http_response_code(403);
    die('Access denied. Valid maintenance key required.');
}

echo "<h2>Personel Table Check</h2>\n";

try {
    // Check all personel records
    echo "<h3>All Personel Records</h3>\n";
    $stmt = $pdo->query("SELECT * FROM personel ORDER BY personelid");
    $personnel = $stmt->fetchAll();
    
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>Ad</th><th>Soyad</th><th>Email</th><th>Departman ID</th><th>Status</th></tr>";
    
    foreach ($personnel as $person) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($person['personelid']) . "</td>";
        echo "<td>" . htmlspecialchars($person['ad'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($person['soyad'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($person['email'] ?? 'N/A') . "</td>";
        echo "<td>" . htmlspecialchars($person['departman_id'] ?? 'N/A') . "</td>";
        echo "<td>" . htmlspecialchars($person['status'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check for yunusemrevurgun specifically
    echo "<h3>Search for yunusemrevurgun</h3>\n";
    $stmt = $pdo->prepare("SELECT p.*, i.kisisel_mail, i.sirket_mail FROM personel p LEFT JOIN iletisim i ON p.personelid = i.personelid WHERE p.ad LIKE ? OR p.soyad LIKE ?");
    $stmt->execute(['%yunus%', '%vurgun%']);
    $matches = $stmt->fetchAll();

    if ($matches) {
        echo "<p>Found potential matches:</p>";
        foreach ($matches as $match) {
            $email = $match['kisisel_mail'] ?: $match['sirket_mail'] ?: 'No email';
            echo "<p>ID: {$match['personelid']}, Name: {$match['ad']} {$match['soyad']}, Email: {$email}</p>";
        }
    } else {
        echo "<p>No personel record found for yunusemrevurgun</p>";
    }
    
    // Check HUB employees table
    echo "<h3>HUB Employee Data</h3>\n";
    $stmt = $hub_pdo->prepare("SELECT * FROM employees WHERE id = 1");
    $stmt->execute();
    $hubEmployee = $stmt->fetch();
    
    if ($hubEmployee) {
        echo "<p><strong>HUB Employee ID=1:</strong><br>";
        echo "First Name: " . htmlspecialchars($hubEmployee['first_name'] ?? '') . "<br>";
        echo "Last Name: " . htmlspecialchars($hubEmployee['last_name'] ?? '') . "<br>";
        echo "Email: " . htmlspecialchars($hubEmployee['email'] ?? '') . "<br>";
        echo "Username: " . htmlspecialchars($hubEmployee['username'] ?? '') . "</p>";
    }
    
    // Action to create personel record
    $action = $_GET['action'] ?? '';
    if ($action === 'create_personel' && $hubEmployee) {
        echo "<h3>Creating Personel Record for yunusemrevurgun</h3>\n";
        
        // Check if a departman exists, if not create one
        $deptStmt = $pdo->query("SELECT id FROM departman LIMIT 1");
        $dept = $deptStmt->fetch();
        $departmanId = $dept ? $dept['id'] : 1;
        
        // Create personel record with ID=1
        $insertStmt = $pdo->prepare("
            INSERT INTO personel (personelid, ad, soyad, departman_id, mevcut_calisma_durumu, created_at)
            VALUES (1, ?, ?, ?, 'Çalışıyor', NOW())
            ON DUPLICATE KEY UPDATE
                ad = VALUES(ad),
                soyad = VALUES(soyad),
                departman_id = VALUES(departman_id)
        ");
        
        $firstName = $hubEmployee['first_name'] ?: 'Yunus Emre';
        $lastName = $hubEmployee['last_name'] ?: 'Vurgun';
        $email = $hubEmployee['email'] ?: 'admin@YUNUSERPHR.com';
        
        $result = $insertStmt->execute([$firstName, $lastName, $departmanId]);
        
        if ($result) {
            echo "<p style='color: green;'>✅ Successfully created/updated personel record for ID=1</p>";
        } else {
            echo "<p style='color: red;'>❌ Failed to create personel record</p>";
        }
    } else {
        echo "<h3>Available Actions</h3>\n";
        echo "<p><a href='?key={$key}&action=create_personel'>Create Personel Record for yunusemrevurgun (ID=1)</a></p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
?>
