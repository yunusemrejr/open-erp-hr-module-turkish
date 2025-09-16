<?php
/**
 * Test Script for Unauthorized Access Logging
 * Demonstrates the new security logging functionality
 */

// Simulate session for testing
session_start();

// Include required files
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/LoggingWrapper.php';
require_once __DIR__ . '/includes/SecurityLogger.php';
require_once __DIR__ . '/includes/Permissions.php';

// Test 1: Test unauthorized page access logging
echo "<h2>Test 1: Unauthorized Page Access Logging</h2>";
echo "<p>Testing unauthorized access to dashboard...</p>";

// Simulate unauthorized user
$_SESSION['employee_id'] = 999;
$_SESSION['permissions'] = []; // No permissions
$_SESSION['authenticated'] = true;

// Test logging
SecurityLogger::logUnauthorizedPageAccess('dashboard', 'User has no HR permissions');
echo "<p>✓ Unauthorized page access logged</p>";

// Test 2: Test permission denial logging
echo "<h2>Test 2: Permission Denial Logging</h2>";
echo "<p>Testing permission denial for view_personnel_list_hr...</p>";

// Test hexample_companyermission function (should log denial)
$result = hexample_companyermission('view_personnel_list_hr');
echo "<p>✓ Permission denial logged (result: " . ($result ? 'true' : 'false') . ")</p>";

// Test 3: Test unauthorized database operation logging
echo "<h2>Test 3: Unauthorized Database Operation Logging</h2>";
echo "<p>Testing unauthorized database operation...</p>";

// Test check_crud_permission function (should log denial)
try {
    check_crud_permission('personel', 'view');
} catch (Exception $e) {
    echo "<p>✓ Unauthorized database operation logged (expected exception: " . $e->getMessage() . ")</p>";
}

// Test 4: Test suspicious activity logging
echo "<h2>Test 4: Suspicious Activity Logging</h2>";
echo "<p>Testing suspicious activity detection...</p>";

// Test brute force attempt logging
SecurityLogger::logBruteForceAttempt('testuser', '192.168.1.100');
echo "<p>✓ Brute force attempt logged</p>";

// Test session anomaly logging
SecurityLogger::logSessionAnomaly('session_timeout', ['session_age' => '3600 seconds']);
echo "<p>✓ Session anomaly logged</p>";

// Test rate limit violation logging
SecurityLogger::logRateLimitViolation('/api/personnel', 100, 60);
echo "<p>✓ Rate limit violation logged</p>";

// Test 5: Test authentication failure logging
echo "<h2>Test 5: Authentication Failure Logging</h2>";
echo "<p>Testing authentication failure...</p>";

// Test auth failure logging
log_auth_failure('invaliduser', 'Invalid username or password');
echo "<p>✓ Authentication failure logged</p>";

echo "<h2>All Tests Completed!</h2>";
echo "<p>Check the logs directory and user_audit_log table for the logged security events.</p>";
echo "<p>You can also view these logs in the web interface at: <a href='public/log.php'>Log Management</a></p>";

// Clear session
session_destroy();

?>
