<?php
/**
 * YUNUS ERP HR System - Leave Balance Engine Test Script
 * Diagnostic script to test the leave balance refresh process
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Set timezone
date_default_timezone_set('Europe/Istanbul');

echo "==========================================\n";
echo "YUNUS ERP HR Leave Balance Engine Test\n";
echo "==========================================\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "==========================================\n\n";

try {
    // Include required files
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/LeaveBalanceEngine.php';
    
    // Initialize configuration
    echo "✅ Configuration loaded successfully\n";
    
    // Get database connection
    global $pdo;
    echo "✅ Database connection established\n";
    
    // Test 1: Check personnel data structure
    echo "\n🔍 Test 1: Checking personnel data structure...\n";
    
    $stmt = $pdo->prepare("
        SELECT 
            p.personelid,
            p.ad,
            p.soyad,
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.example_company_ise_giris_tarihi')), 'NOT_SET') as employment_start_date,
            COALESCE(JSON_EXTRACT(p.freeentry, '$.entitled_leave_days'), 'NOT_SET') as entitled_leave_days,
            COALESCE(JSON_EXTRACT(p.freeentry, '$.izin_gunleri'), 'NOT_SET') as izin_gunleri
        FROM personel p
        WHERE p.personelid > 0 
        LIMIT 5
    ");
    $stmt->execute();
    $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Found " . count($personnel) . " personnel records\n";
    
    foreach ($personnel as $person) {
        echo "\n--- Personnel ID: {$person['personelid']} ---\n";
        echo "Name: {$person['ad']} {$person['soyad']}\n";
        echo "Employment Start Date: {$person['employment_start_date']}\n";
        echo "Entitled Leave Days: {$person['entitled_leave_days']}\n";
        echo "Current Leave Balance: {$person['izin_gunleri']}\n";
    }
    
    // Test 2: Check employment start date availability
    echo "\n🔍 Test 2: Checking employment start date availability...\n";
    
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_personnel,
            COUNT(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) IS NOT NULL 
                       AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) != '' 
                       AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) != '0000-00-00'
                       THEN 1 END) as with_start_date,
            COUNT(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) IS NULL 
                       OR JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) = '' 
                       OR JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) = '0000-00-00'
                       THEN 1 END) as without_start_date
        FROM personel 
        WHERE personelid > 0
    ");
    $stmt->execute();
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "Total Personnel: {$stats['total_personnel']}\n";
    echo "With Employment Start Date: {$stats['with_start_date']}\n";
    echo "Without Employment Start Date: {$stats['without_start_date']}\n";
    
    // Test 3: Test the leave balance engine
    echo "\n🔍 Test 3: Testing leave balance engine...\n";
    
    $engine = new LeaveBalanceEngine($pdo);
    echo "✅ Leave balance engine initialized\n";
    
    // Test the entitled leave days calculation for one person
    if (!empty($personnel)) {
        $testPerson = $personnel[0];
        $employmentStartDate = $testPerson['employment_start_date'];
        
        echo "\nTesting calculation for: {$testPerson['ad']} {$testPerson['soyad']}\n";
        echo "Employment Start Date: {$employmentStartDate}\n";
        
        if ($employmentStartDate && $employmentStartDate !== 'NOT_SET' && $employmentStartDate !== '0000-00-00') {
            // Use reflection to test private method
            $reflection = new ReflectionClass($engine);
            $method = $reflection->getMethod('calculateEntitledLeaveDays');
            $method->setAccessible(true);
            
            $entitledDays = $method->invoke($engine, $employmentStartDate, true, true);
            echo "✅ Calculated Entitled Days: {$entitledDays}\n";
        } else {
            echo "❌ Cannot test calculation - no valid employment start date\n";
        }
    }
    
    echo "\n✅ All tests completed successfully!\n";
    
} catch (Exception $e) {
    echo "\n💥 Error occurred:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
} catch (Error $e) {
    echo "\n💥 Fatal PHP error occurred:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}

    // Test 4: Test enhanced pending leave requests functionality
    echo "\n🔍 Test 4: Testing enhanced pending leave requests functionality...\n";

    // Simulate the enhanced query logic
    $stmt = $pdo->prepare("
        SELECT
            i.izinhareketid,
            i.personelid,
            i.izin_tipi,
            i.baslangic,
            i.bitis,
            i.toplam_gun,
            i.freeentry,
            p.ad,
            p.soyad,
            p.freeentry as personel_freeentry,
            CONCAT(p.ad, ' ', p.soyad) as talep_eden,
            JSON_EXTRACT(i.freeentry, '$.durum') as durum,
            JSON_EXTRACT(p.freeentry, '$.izin_gunleri') as current_leave_balance,
            d.ad as departman_adi
        FROM izin i
        LEFT JOIN personel p ON i.personelid = p.personelid
        LEFT JOIN departman d ON CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED) = d.departmanid
        WHERE (i.freeentry IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') IS NULL OR JSON_EXTRACT(i.freeentry, '$.durum') = 'Beklemede')
        ORDER BY i.baslangic ASC
        LIMIT 3
    ");
    $stmt->execute();
    $bekleyen_izinler = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Found " . count($bekleyen_izinler) . " pending leave requests for testing\n";

    if (!empty($bekleyen_izinler)) {
        // Test balance check logic
        $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];

        foreach ($bekleyen_izinler as $izin) {
            echo "\n--- Testing Leave Request ID: {$izin['izinhareketid']} ---\n";
            echo "Personnel: {$izin['talep_eden']} (ID: {$izin['personelid']})\n";
            echo "Leave Type: {$izin['izin_tipi']}\n";
            echo "Requested Days: {$izin['toplam_gun']}\n";

            $is_paid_leave = in_array($izin['izin_tipi'], $paid_leave_types, true);
            echo "Is Paid Leave: " . ($is_paid_leave ? 'YES' : 'NO') . "\n";

            if ($is_paid_leave) {
                $current_balance = (int)($izin['current_leave_balance'] ?? 0);
                $requested_days = (int)$izin['toplam_gun'];
                $insufficient_balance = $current_balance < $requested_days;

                echo "Current Balance: {$current_balance}\n";
                echo "Remaining After: " . ($current_balance - $requested_days) . "\n";
                echo "Insufficient Balance: " . ($insufficient_balance ? 'YES' : 'NO') . "\n";

                if ($insufficient_balance) {
                    $shortfall = $requested_days - $current_balance;
                    $policy_violation = $shortfall > 10;
                    $can_approve = $shortfall <= 10;

                    echo "Shortfall Days: {$shortfall}\n";
                    echo "Policy Violation (>10 days): " . ($policy_violation ? 'YES' : 'NO') . "\n";
                    echo "Can Approve: " . ($can_approve ? 'YES' : 'NO') . "\n";

                    if ($policy_violation) {
                        echo "🚫 BLOCKED: This request violates the 10-day threshold policy and will be rejected\n";
                    } else {
                        echo "⚠️  WARNING: This request exceeds balance but within 10-day policy limit - CAN BE APPROVED with warning\n";
                        echo "Expected Success Message: Leave request approved with " . abs($current_balance - $requested_days) . " day balance shortfall\n";
                    }
                }
            }

            // Test recent leave query for this personnel
            $recent_stmt = $pdo->prepare("
                SELECT
                    baslangic,
                    bitis,
                    toplam_gun,
                    izin_tipi
                FROM izin
                WHERE personelid = ?
                    AND JSON_EXTRACT(freeentry, '$.durum') = 'Onaylandı'
                ORDER BY baslangic DESC
                LIMIT 1
            ");
            $recent_stmt->execute([$izin['personelid']]);
            $recent_leave = $recent_stmt->fetch(PDO::FETCH_ASSOC);

            if ($recent_leave) {
                echo "Recent Leave Found: {$recent_leave['izin_tipi']} ({$recent_leave['baslangic']} - {$recent_leave['bitis']}, {$recent_leave['toplam_gun']} days)\n";
            } else {
                echo "No recent approved leave found\n";
            }
        }

        echo "\n✅ Enhanced pending leave functionality test completed successfully!\n";
    } else {
        echo "No pending leave requests found for testing\n";
    }

echo "\n==========================================\n";
echo "Test completed at: " . date('Y-m-d H:i:s') . "\n";
echo "==========================================\n";
