<?php
/**
 * Database Fix Script for Demirbas ID Issues
 * This script fixes demirbas records with invalid demirbasid values
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/db.php';

$config = Config::getInstance();

// Only allow this script to run in development or with admin access
if (!isset($_GET['admin_key']) || $_GET['admin_key'] !== 'fix_demirbas_2025') {
    die('Access denied. This script requires admin key.');
}

try {
    $pdo = DatabaseManager::getInstance()->getConnection('main');
    
    echo "<h1>Demirbas ID Fix Script</h1>";
    echo "<p>Fixing demirbas records with invalid IDs...</p>";
    
    // Check current demirbas table structure
    echo "<h2>1. Checking Current Table Structure</h2>";
    $stmt = $pdo->query("DESCRIBE demirbas");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td>{$col['Field']}</td>";
        echo "<td>{$col['Type']}</td>";
        echo "<td>{$col['Null']}</td>";
        echo "<td>{$col['Key']}</td>";
        echo "<td>{$col['Default']}</td>";
        echo "<td>{$col['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check current demirbas data
    echo "<h2>2. Checking Current Demirbas Data</h2>";
    $stmt = $pdo->query("SELECT demirbasid, ad, marka, model, durum FROM demirbas ORDER BY demirbasid ASC");
    $demirbas_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<p>Found " . count($demirbas_list) . " demirbas records:</p>";
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th>demirbasid</th><th>ad</th><th>marka</th><th>model</th><th>durum</th></tr>";
    foreach ($demirbas_list as $d) {
        echo "<tr>";
        echo "<td>{$d['demirbasid']}</td>";
        echo "<td>{$d['ad']}</td>";
        echo "<td>{$d['marka']}</td>";
        echo "<td>{$d['model']}</td>";
        echo "<td>{$d['durum']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Check for invalid IDs
    $invalid_records = array_filter($demirbas_list, function($d) {
        return $d['demirbasid'] <= 0;
    });
    
    if (empty($invalid_records)) {
        echo "<h2>3. No Invalid IDs Found</h2>";
        echo "<p>All demirbas records have valid IDs. No fix needed.</p>";
    } else {
        echo "<h2>3. Found Invalid IDs - Fixing...</h2>";
        echo "<p>Found " . count($invalid_records) . " records with invalid IDs:</p>";
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Get the highest valid ID
            $stmt = $pdo->query("SELECT MAX(demirbasid) as max_id FROM demirbas WHERE demirbasid > 0");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $next_id = ($result['max_id'] ?? 0) + 1;
            
            echo "<p>Next available ID: $next_id</p>";
            
            // Fix each invalid record
            foreach ($invalid_records as $record) {
                $old_id = $record['demirbasid'];
                $new_id = $next_id++;
                
                echo "<p>Fixing record: {$record['ad']} (ID: $old_id → $new_id)</p>";
                
                // Update the demirbasid
                $stmt = $pdo->prepare("UPDATE demirbas SET demirbasid = ? WHERE demirbasid = ?");
                $stmt->execute([$new_id, $old_id]);
                
                // Update any related zimmet records
                $stmt = $pdo->prepare("UPDATE zimmet SET demirbasid = ? WHERE demirbasid = ?");
                $stmt->execute([$new_id, $old_id]);
                
                echo "<p>✓ Updated demirbas and zimmet records</p>";
            }
            
            // Reset auto-increment
            $stmt = $pdo->query("ALTER TABLE demirbas AUTO_INCREMENT = $next_id");
            echo "<p>✓ Reset auto-increment to $next_id</p>";
            
            // Commit transaction
            $pdo->commit();
            echo "<h3>✅ Fix Completed Successfully!</h3>";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo "<h3>❌ Error During Fix</h3>";
            echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
            throw $e;
        }
    }
    
    // Verify the fix
    echo "<h2>4. Verification</h2>";
    $stmt = $pdo->query("SELECT demirbasid, ad, marka, model, durum FROM demirbas ORDER BY demirbasid ASC");
    $fixed_demirbas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<p>After fix - " . count($fixed_demirbas) . " demirbas records:</p>";
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th>demirbasid</th><th>ad</th><th>marka</th><th>model</th><th>durum</th></tr>";
    foreach ($fixed_demirbas as $d) {
        echo "<tr>";
        echo "<td>{$d['demirbasid']}</td>";
        echo "<td>{$d['ad']}</td>";
        echo "<td>{$d['marka']}</td>";
        echo "<td>{$d['model']}</td>";
        echo "<td>{$d['durum']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<h2>5. Next Steps</h2>";
    echo "<p>✅ Database fixed! Now:</p>";
    echo "<ol>";
    echo "<li>Go back to <a href='personnel_section_assets.php?id=80'>personnel assets page</a></li>";
    echo "<li>Refresh the page</li>";
    echo "<li>You should now see available demirbaş in the dropdown</li>";
    echo "<li>The 'Zimmet Ekle' button should work properly</li>";
    echo "</ol>";
    
    echo "<p><strong>Note:</strong> Delete this fix script after use for security.</p>";
    
} catch (Exception $e) {
    echo "<h2>❌ Error</h2>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Check the error logs for more details.</p>";
}
?>
