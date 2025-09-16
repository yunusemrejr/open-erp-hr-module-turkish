#!/usr/bin/env php
<?php
/**
 * YUNUS ERP HR System - Database Backup Cron Job
 *
 * This script creates a compressed (ZIP) backup of the main ERP database
 * and saves it to the server root directory for secure archiving.
 *
 * Schedule this via cron job:
 *
 * # Run weekly backup every Friday at midnight
 * 0 0 * * 5 /usr/bin/php /path/to/erp-hr/cron/database_backup.php
 *
 * # Alternative schedules:
 * # Every Saturday at 2 AM: 0 2 * * 6 /usr/bin/php /path/to/erp-hr/cron/database_backup.php
 * # Monthly backup on 1st day: 0 3 1 * * /usr/bin/php /path/to/erp-hr/cron/database_backup.php
 *
 * Prerequisites:
 * - mysqldump command must be available
 * - zip command must be available
 * - PHP must have exec() function enabled
 * - Write permissions to / (root directory) for backup storage
 */

// Set error reporting for production (no display)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Set timezone
date_default_timezone_set('Europe/Istanbul');

// Define base path
$basePath = dirname(__DIR__);

// Include required files
require_once $basePath . '/includes/Config.php';
require_once $basePath . '/includes/Logger.php';

echo "==========================================\n";
echo "YUNUS ERP HR Database Backup Cron Job\n";
echo "==========================================\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "==========================================\n\n";

try {
    // Initialize configuration
    $config = Config::getInstance();
    echo "✅ Configuration loaded successfully\n";

    // Get database configuration
    $dbConfig = $config->getDatabaseConfig('main');
    echo "✅ Database configuration retrieved\n";

    // Generate backup filename with timestamp
    $timestamp = date('Y-m-d_H-i-s');
    $backupDir = '/home/pi9ns0tmjtto/private/'; // Private backup directory
    $sqlFilename = "erp_database_backup_{$timestamp}.sql";
    $zipFilename = "erp_database_backup_{$timestamp}.zip";
    $sqlPath = "/tmp/{$sqlFilename}";
    $zipPath = $backupDir . $zipFilename;

    // Verify required commands are available
    $requiredCommands = ['mysqldump', 'zip'];
    foreach ($requiredCommands as $cmd) {
        $checkCmd = "which {$cmd} 2>/dev/null";
        $output = shell_exec($checkCmd);
        if (empty(trim($output))) {
            throw new Exception("Required command '{$cmd}' is not available in PATH");
        }
    }
    echo "✅ Required backup commands verified\n";

    // Verify write permissions to backup directory
    if (!is_writable($backupDir)) {
        throw new Exception("No write permissions to backup directory: {$backupDir}");
    }
    echo "✅ Write permissions to backup directory verified\n";

    // Start backup process
    echo "\n🔄 Starting database backup process...\n";
    $startTime = microtime(true);

    // Build mysqldump command with security options
    $mysqldumpCmd = sprintf(
        'mysqldump --host=%s --port=%s --user=%s --password=%s --single-transaction --routines --triggers --databases %s > %s',
        escapeshellarg($dbConfig['host']),
        escapeshellarg($dbConfig['port']),
        escapeshellarg($dbConfig['username']),
        escapeshellarg($dbConfig['password']),
        escapeshellarg($dbConfig['dbname']),
        escapeshellarg($sqlPath)
    );

    // Execute mysqldump
    echo "📤 Creating database dump...\n";
    $mysqldumpOutput = shell_exec($mysqldumpCmd . ' 2>&1');
    $returnCode = 0;

    if ($returnCode !== 0 || !file_exists($sqlPath) || filesize($sqlPath) === 0) {
        throw new Exception("mysqldump failed: " . ($mysqldumpOutput ?: 'Unknown error'));
    }

    $dumpSize = filesize($sqlPath);
    echo "✅ Database dump created successfully (" . number_format($dumpSize) . " bytes)\n";

    // Compress the SQL file into ZIP
    echo "🗜️  Compressing backup file...\n";
    $zipCmd = sprintf(
        'zip -q -9 %s %s',
        escapeshellarg($zipPath),
        escapeshellarg($sqlPath)
    );

    $zipOutput = shell_exec($zipCmd . ' 2>&1');
    $zipReturnCode = 0;

    if ($zipReturnCode !== 0 || !file_exists($zipPath)) {
        // Clean up SQL file on failure
        if (file_exists($sqlPath)) {
            unlink($sqlPath);
        }
        throw new Exception("ZIP compression failed: " . ($zipOutput ?: 'Unknown error'));
    }

    $zipSize = filesize($zipPath);
    $compressionRatio = $dumpSize > 0 ? round(($zipSize / $dumpSize) * 100, 2) : 0;

    // Clean up temporary SQL file
    if (file_exists($sqlPath)) {
        unlink($sqlPath);
    }

    $endTime = microtime(true);
    $executionTime = round($endTime - $startTime, 2);

    // Success output
    echo "\n✅ Database backup completed successfully!\n";
    echo "📁 Backup location: {$zipPath}\n";
    echo "📊 Original size: " . number_format($dumpSize) . " bytes\n";
    echo "📦 Compressed size: " . number_format($zipSize) . " bytes\n";
    echo "🗜️  Compression ratio: {$compressionRatio}%\n";
    echo "⏱️  Execution time: {$executionTime} seconds\n";
    echo "📅 Completed at: " . date('Y-m-d H:i:s') . "\n";

    // Log success to system log
    syslog(LOG_INFO, "YUNUS ERP HR Database Backup: Completed successfully - File: {$zipPath}, Size: {$zipSize} bytes, Time: {$executionTime}s");

    // Optional: Clean up old backups (keep last 4 weeks)
    echo "\n🧹 Cleaning up old backups...\n";
    $cleanupCmd = "find {$backupDir} -maxdepth 1 -name 'erp_database_backup_*.zip' -type f -mtime +28 -delete 2>/dev/null || true";
    shell_exec($cleanupCmd);
    echo "✅ Old backup cleanup completed\n";

    exit(0);

} catch (Exception $e) {
    echo "\n💥 Backup process failed:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";

    // Log failure to system log
    syslog(LOG_ERR, "YUNUS ERP HR Database Backup: Failed - " . $e->getMessage());

    exit(1);

} catch (Error $e) {
    echo "\n💥 Fatal PHP error occurred:\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";

    // Log error to system log
    syslog(LOG_ERR, "YUNUS ERP HR Database Backup: Fatal PHP error - " . $e->getMessage());

    exit(1);
}
