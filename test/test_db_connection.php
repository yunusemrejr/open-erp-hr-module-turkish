<?php
/**
 * Simple database connection test
 */

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Testing database connection...\n";

try {
    // Include the database file
    require_once __DIR__ . '/../includes/db.php';
    echo "✅ Database includes loaded\n";
    
    // Check if global PDO is available
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO) {
        echo "✅ Global PDO connection available\n";
        
        // Test a simple query
        $stmt = $pdo->query("SELECT 1 as test");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && $result['test'] == 1) {
            echo "✅ Database query successful\n";
        } else {
            echo "❌ Database query failed\n";
        }
        
        // Test personnel table access
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM personel");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "✅ Personnel table accessible: {$result['count']} records\n";
        
    } else {
        echo "❌ Global PDO connection not available\n";
        echo "PDO type: " . gettype($pdo) . "\n";
        if (isset($pdo)) {
            echo "PDO class: " . get_class($pdo) . "\n";
        }
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}

echo "\nTest completed.\n";
