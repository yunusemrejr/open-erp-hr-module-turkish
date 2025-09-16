#!/usr/bin/env php
<?php
/**
 * YUNUS ERP HR System - Leave Balance Refresh Cron Job
 * 
 * This script should be scheduled to run via cron job:
 * 
 * Example cron entries:
 * 
 * # Run daily at 2 AM to refresh leave balances and detect year changes
 * 0 2 * * * /usr/bin/php /path/to/erp-hr/cron/refresh_leave_balances.php
 * 
 * # Run weekly on Sunday at 3 AM for regular maintenance
 * 0 3 * * 0 /usr/bin/php /path/to/erp-hr/cron/refresh_leave_balances.php
 * 
 * # Run monthly on 1st day at 4 AM for comprehensive updates
 * 0 4 1 * * /usr/bin/php /path/to/erp-hr/cron/refresh_leave_balances.php
 * 
 * # Run yearly on January 1st at 5 AM (recommended for yearly reset detection)
 * 0 5 1 1 * /usr/bin/php /path/to/erp-hr/cron/refresh_leave_balances.php
 * 
 * # For production environments, recommended schedule:
 * # Daily at 2 AM for regular updates
 * 0 2 * * * /usr/bin/php /path/to/erp-hr/cron/refresh_leave_balances.php
 */

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Set timezone
date_default_timezone_set('Europe/Istanbul');

// Define base path
$basePath = dirname(__DIR__);

// Include required files
require_once $basePath . '/includes/Config.php';
require_once $basePath . '/includes/db.php';
require_once $basePath . '/includes/LeaveBalanceEngine.php';

echo "==========================================\n";
echo "YUNUS ERP HR Leave Balance Refresh Cron Job\n";
echo "==========================================\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "==========================================\n\n";

try {
    // Initialize configuration
    $config = Config::getInstance();
    echo "✅ Configuration loaded successfully\n";
    
    // Get database connection
    global $pdo;
    echo "✅ Database connection established\n";
    
    // Initialize the leave balance engine
    $engine = new LeaveBalanceEngine($pdo);
    echo "✅ Leave balance engine initialized\n\n";
    
    // Run the leave balance refresh process with year change detection
    echo "🔄 Starting leave balance refresh process with year change detection...\n";
    $startTime = microtime(true);
    
    $success = $engine->runCronJobLeaveBalanceRefresh();
    
    $endTime = microtime(true);
    $executionTime = round($endTime - $startTime, 2);
    
    if ($success) {
        echo "\n✅ Leave balance refresh with year change detection completed successfully!\n";
        echo "⏱️  Execution time: {$executionTime} seconds\n";
        echo "📅 Completed at: " . date('Y-m-d H:i:s') . "\n";
        
        // Log success to system log
        syslog(LOG_INFO, "YUNUS ERP HR Leave Balance Refresh: Completed successfully with year change detection in {$executionTime}s");
        
        exit(0);
    } else {
        echo "\n❌ Leave balance refresh with year change detection failed!\n";
        echo "⏱️  Execution time: {$executionTime} seconds\n";
        echo "📅 Failed at: " . date('Y-m-d H:i:s') . "\n";
        
        // Log failure to system log
        syslog(LOG_ERR, "YUNUS ERP HR Leave Balance Refresh: Failed with year change detection after {$executionTime}s");
        
        exit(1);
    }
    
} catch (Exception $e) {
    echo "\n💥 Fatal error occurred:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    
    // Log error to system log
    syslog(LOG_ERR, "YUNUS ERP HR Leave Balance Refresh: Fatal error - " . $e->getMessage());
    
    exit(1);
} catch (Error $e) {
    echo "\n💥 Fatal PHP error occurred:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
    
    // Log error to system log
    syslog(LOG_ERR, "YUNUS ERP HR Leave Balance Refresh: Fatal PHP error - " . $e->getMessage());
    
    exit(1);
}
