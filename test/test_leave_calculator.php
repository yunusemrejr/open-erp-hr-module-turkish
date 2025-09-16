<?php
/**
 * Test script for LeaveCalculator functionality
 * Run this to verify the leave calculation system works correctly
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LeaveCalculator.php';

echo "<h1>Leave Calculator Test</h1>\n";

try {
    $pdo = DatabaseManager::getInstance()->getConnection('main');
    $calculator = new LeaveCalculator($pdo);
    
    // Test cases
    $test_cases = [
        [
            'name' => 'Monday-Friday Leave (Should deduct Saturday)',
            'start' => '2024-01-15', // Monday
            'end' => '2024-01-19',   // Friday
            'expected_saturday_deductions' => 1
        ],
        [
            'name' => 'Tuesday-Thursday Leave (No Saturday deduction)',
            'start' => '2024-01-16', // Tuesday
            'end' => '2024-01-18',   // Thursday
            'expected_saturday_deductions' => 0
        ],
        [
            'name' => 'Multi-week Leave (Should deduct multiple Saturdays)',
            'start' => '2024-01-15', // Monday
            'end' => '2024-01-26',   // Friday of next week
            'expected_saturday_deductions' => 2
        ],
        [
            'name' => 'Short Leave (2 days, no Saturday deduction)',
            'start' => '2024-01-15', // Monday
            'end' => '2024-01-16',   // Tuesday
            'expected_saturday_deductions' => 0
        ],
        [
            'name' => 'Leave with Holiday (New Year)',
            'start' => '2023-12-29', // Friday
            'end' => '2024-01-02',   // Tuesday (includes New Year)
            'expected_holidays' => 1
        ]
    ];
    
    foreach ($test_cases as $i => $test) {
        echo "<h2>Test " . ($i + 1) . ": " . htmlspecialchars($test['name']) . "</h2>\n";
        
        $calculation = $calculator->calculateLeaveDays($test['start'], $test['end'], true);
        $breakdown = $calculator->getCalculationBreakdown($test['start'], $test['end'], true);
        
        echo "<div style='background: #f5f5f5; padding: 10px; margin: 10px 0;'>\n";
        echo "<strong>Calculation Results:</strong><br>\n";
        echo "Total Days: " . $calculation['total_days'] . "<br>\n";
        echo "Holiday Days: " . $calculation['holiday_days'] . "<br>\n";
        echo "Saturday Deductions: " . $calculation['saturday_deductions'] . "<br>\n";
        echo "Final Days: " . $calculation['final_days'] . "<br>\n";
        
        if (!empty($calculation['holidays'])) {
            echo "Holidays: " . implode(', ', array_column($calculation['holidays'], 'holiday_name')) . "<br>\n";
        }
        
        echo "</div>\n";
        
        // Verify expectations
        $passed = true;
        if (isset($test['expected_saturday_deductions'])) {
            if ($calculation['saturday_deductions'] != $test['expected_saturday_deductions']) {
                echo "<span style='color: red;'>❌ FAIL: Expected " . $test['expected_saturday_deductions'] . " Saturday deductions, got " . $calculation['saturday_deductions'] . "</span><br>\n";
                $passed = false;
            } else {
                echo "<span style='color: green;'>✅ PASS: Saturday deductions correct</span><br>\n";
            }
        }
        
        if (isset($test['expected_holidays'])) {
            if ($calculation['holiday_days'] != $test['expected_holidays']) {
                echo "<span style='color: red;'>❌ FAIL: Expected " . $test['expected_holidays'] . " holidays, got " . $calculation['holiday_days'] . "</span><br>\n";
                $passed = false;
            } else {
                echo "<span style='color: green;'>✅ PASS: Holiday count correct</span><br>\n";
            }
        }
        
        if ($passed) {
            echo "<span style='color: green; font-weight: bold;'>✅ TEST PASSED</span><br>\n";
        } else {
            echo "<span style='color: red; font-weight: bold;'>❌ TEST FAILED</span><br>\n";
        }
        
        echo "<hr>\n";
    }
    
    // Test validation
    echo "<h2>Validation Test</h2>\n";
    echo "<p>Testing leave request validation (requires valid personnel ID)...</p>\n";
    
    // Get a sample personnel ID
    $personnel_stmt = $pdo->query("SELECT personelid FROM personel LIMIT 1");
    $personnel_id = $personnel_stmt->fetchColumn();
    
    if ($personnel_id) {
        $validation = $calculator->validateLeaveRequest($personnel_id, '2024-01-15', '2024-01-19', 'Yıllık İzin');
        echo "<div style='background: #e8f4fd; padding: 10px; margin: 10px 0;'>\n";
        echo "<strong>Validation Results:</strong><br>\n";
        echo "Valid: " . ($validation['valid'] ? 'Yes' : 'No') . "<br>\n";
        if (isset($validation['required_days'])) {
            echo "Required Days: " . $validation['required_days'] . "<br>\n";
        }
        if (isset($validation['available_days'])) {
            echo "Available Days: " . $validation['available_days'] . "<br>\n";
        }
        if (isset($validation['balance_after_request'])) {
            echo "Balance After Request: " . $validation['balance_after_request'] . "<br>\n";
        }
        echo "</div>\n";
    } else {
        echo "<p style='color: orange;'>⚠️ No personnel found in database for validation test</p>\n";
    }
    
    echo "<h2>Test Complete</h2>\n";
    echo "<p>All tests completed. Check results above for any failures.</p>\n";
    
} catch (Exception $e) {
    echo "<div style='background: #ffebee; padding: 10px; margin: 10px 0; color: red;'>\n";
    echo "<strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "\n";
    echo "</div>\n";
}
?>
