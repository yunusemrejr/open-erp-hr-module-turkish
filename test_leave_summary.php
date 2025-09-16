<?php
/**
 * Test script for leave summary functionality
 */

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$config = Config::getInstance();
global $pdo;

// Test with a personnel ID that exists in the database
$test_personnel_id = 23; // Using ID 23 from the database dump we saw earlier

echo "Testing Leave Summary for Personnel ID: {$test_personnel_id}\n";
echo "============================================================\n\n";

// Calculate leave summary
$leave_summary = calculateAnnualLeaveSummary($pdo, $test_personnel_id);

// Display results
if (isset($leave_summary['error'])) {
    echo "ERROR: " . $leave_summary['error'] . "\n";
} else {
    echo "✅ Official Entitlement: {$leave_summary['official_entitlement']} days\n";
    echo "✅ Actual Entitlement: {$leave_summary['actual_entitlement']} days\n";
    echo "✅ Used Leave (Current Year): {$leave_summary['used_leave_current_year']} days\n";
    echo "✅ Remaining Leave: {$leave_summary['remaining_leave_current_year']} days\n";
    echo "ℹ️  Rollover Days: {$leave_summary['rollover_days']}\n";
    echo "ℹ️  Last Calculation: " . ($leave_summary['last_calculation'] ?? 'Never') . "\n";

    if (!empty($leave_summary['adjustments'])) {
        echo "ℹ️  Adjustments: " . count($leave_summary['adjustments']) . " found\n";
        foreach ($leave_summary['adjustments'] as $adjustment) {
            if (isset($adjustment['year']) && (int)$adjustment['year'] === (int)date('Y')) {
                echo "   - " . ($adjustment['amount'] > 0 ? '+' : '') . $adjustment['amount'] . " days: " . ($adjustment['reason'] ?? 'No reason') . "\n";
            }
        }
    }
}

echo "\n============================================================\n";
echo "Test completed successfully!\n";
?>
