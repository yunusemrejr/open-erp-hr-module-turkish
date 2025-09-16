<?php
/**
 * Production-Ready Logger - Bulletproof Implementation
 * Handles secure logging with file rotation and multiple log levels
 * NEVER fails or causes application crashes
 */

require_once __DIR__ . '/Config.php';

class Logger {
    private static $instance = null;
    private $config;
    private $logPath;
    private $logLevel;
    private $maxFileSize;
    private $maxFiles;
    private $isInitialized = false;
    private $fallbackEnabled = false;
    
    const EMERGENCY = 0;
    const ALERT = 1;
    const CRITICAL = 2;
    const ERROR = 3;
    const WARNING = 4;
    const NOTICE = 5;
    const INFO = 6;
    const DEBUG = 7;
    
    private $levels = [
        self::EMERGENCY => 'EMERGENCY',
        self::ALERT => 'ALERT',
        self::CRITICAL => 'CRITICAL',
        self::ERROR => 'ERROR',
        self::WARNING => 'WARNING',
        self::NOTICE => 'NOTICE',
        self::INFO => 'INFO',
        self::DEBUG => 'DEBUG'
    ];
    
    private function __construct() {
        try {
            $this->initializeLogger();
        } catch (Exception $e) {
            // Ultimate fallback - ensure logger never fails
            $this->enableFallbackMode();
        }
    }
    
    /**
     * Initialize logger with comprehensive error handling
     */
    private function initializeLogger() {
        try {
            // Try to get config
            if (class_exists('Config')) {
                $this->config = Config::getInstance();
                $this->logPath = $this->config->getLogPath();
                $this->maxFileSize = $this->config->getInt('LOG_MAX_SIZE', 10485760); // 10MB
                $this->maxFiles = $this->config->getInt('LOG_MAX_FILES', 30);
                
                // Set log level based on configuration
                $configLevel = strtoupper($this->config->get('LOG_LEVEL', 'WARNING'));
                $this->logLevel = array_search($configLevel, $this->levels) ?: self::WARNING;
            } else {
                // Config class not available
                throw new Exception('Config class not available');
            }
            
            // Validate and create log directory
            if (!$this->ensureLogDirectory()) {
                throw new Exception('Failed to create log directory');
            }
            
            $this->isInitialized = true;
            
        } catch (Exception $e) {
            // Fallback to basic configuration
            $this->logPath = $this->getFallbackLogPath();
            $this->maxFileSize = 10485760; // 10MB
            $this->maxFiles = 30;
            $this->logLevel = self::WARNING;
            
            if (!$this->ensureLogDirectory()) {
                $this->enableFallbackMode();
            } else {
                $this->isInitialized = true;
            }
        }
    }
    
    /**
     * Get fallback log path when config fails
     */
    private function getFallbackLogPath() {
        $possiblePaths = [
            __DIR__ . '/../logs',
            sys_get_temp_dir() . '/erp-hr-logs',
            '/tmp/erp-hr-logs'
        ];
        
        foreach ($possiblePaths as $path) {
            if (is_dir($path) || @mkdir($path, 0755, true)) {
                return $path;
            }
        }
        
        return sys_get_temp_dir();
    }
    
    /**
     * Enable fallback mode when all else fails
     */
    private function enableFallbackMode() {
        $this->fallbackEnabled = true;
        $this->logPath = sys_get_temp_dir();
        $this->maxFileSize = 10485760;
        $this->maxFiles = 10;
        $this->logLevel = self::ERROR; // Only log critical errors in fallback mode
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Ensure log directory exists and is writable with comprehensive fallbacks
     */
    private function ensureLogDirectory() {
        try {
            if (!is_dir($this->logPath)) {
                if (!@mkdir($this->logPath, 0755, true)) {
                    // Try alternative locations
                    $alternativePaths = [
                        sys_get_temp_dir() . '/erp-hr-logs',
                        '/tmp/erp-hr-logs',
                        dirname($this->logPath) . '/fallback-logs'
                    ];
                    
                    foreach ($alternativePaths as $altPath) {
                        if (@mkdir($altPath, 0755, true)) {
                            $this->logPath = $altPath;
                            break;
                        }
                    }
                    
                    if (!is_dir($this->logPath)) {
                        return false;
                    }
                }
            }
            
            // Test writeability
            if (!is_writable($this->logPath)) {
                // Try to make writable
                if (!@chmod($this->logPath, 0755)) {
                    // Try alternative location
                    $this->logPath = sys_get_temp_dir();
                    if (!is_dir($this->logPath)) {
                        @mkdir($this->logPath, 0755, true);
                    }
                }
            }
            
            return is_writable($this->logPath);
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Log a message with specified level - NEVER fails
     */
    public function log($level, $message, $context = []) {
        try {
            // Check if we should log this level
            if ($level > $this->logLevel) {
                return;
            }
            
            $timestamp = date('Y-m-d H:i:s');
            $levelName = $this->levels[$level] ?? 'UNKNOWN';
            $contextStr = !empty($context) ? ' ' . json_encode($context) : '';
            
            // Sanitize message for security
            $message = $this->sanitizeMessage($message);
            
            // Format log entry
            $logEntry = "[{$timestamp}] {$levelName}: {$message}{$contextStr}" . PHP_EOL;
            
            // Determine log file name
            $logFile = $this->getLogFileName($level);
            
            // Check file rotation
            $this->rotateLogFile($logFile);
            
            // Write to file
            if (!$this->writeToFile($logFile, $logEntry)) {
                // Fallback to system error log
                $this->fallbackToSystemLog($levelName, $message, $contextStr);
            }
            
            // For critical errors, also log to system error log
            if ($level <= self::CRITICAL) {
                @error_log("example_company-ERP-HR {$levelName}: {$message}");
            }
            
        } catch (Exception $e) {
            // Ultimate fallback - just ignore, never crash
            @error_log("Logger failed: " . $e->getMessage());
        }
    }
    
    /**
     * Fallback to system error log when file writing fails
     */
    private function fallbackToSystemLog($levelName, $message, $contextStr) {
        try {
            @error_log("example_company-ERP-HR {$levelName}: {$message}{$contextStr}");
        } catch (Exception $e) {
            // Ignore - we're already in fallback mode
        }
    }
    
    /**
     * Sanitize log message to prevent log injection
     */
    private function sanitizeMessage($message) {
        try {
            if (!is_string($message)) {
                $message = json_encode($message);
            }
            
            // Remove or escape potentially dangerous characters
            $message = str_replace(["\r", "\n", "\t"], ['\r', '\n', '\t'], $message);
            
            // Limit message length to prevent log flooding
            if (strlen($message) > 1000) {
                $message = substr($message, 0, 997) . '...';
            }
            
            return $message;
        } catch (Exception $e) {
            return 'Message sanitization failed: ' . substr($e->getMessage(), 0, 100);
        }
    }
    
    /**
     * Get log file name based on level and date
     */
    private function getLogFileName($level) {
        try {
            $date = date('Y-m-d');
            $levelName = strtolower($this->levels[$level] ?? 'unknown');
            
            // Group similar levels into same files
            if ($level <= self::ERROR) {
                $fileName = "error-{$date}.log";
            } elseif ($level <= self::WARNING) {
                $fileName = "warning-{$date}.log";
            } else {
                $fileName = "info-{$date}.log";
            }
            
            return $this->logPath . DIRECTORY_SEPARATOR . $fileName;
        } catch (Exception $e) {
            // Fallback to simple filename
            return $this->logPath . DIRECTORY_SEPARATOR . 'fallback-' . date('Y-m-d') . '.log';
        }
    }
    
    /**
     * Rotate log file if it exceeds maximum size
     */
    private function rotateLogFile($logFile) {
        try {
            if (!file_exists($logFile)) {
                return;
            }
            
            if (filesize($logFile) >= $this->maxFileSize) {
                $rotatedFile = $logFile . '.' . time();
                @rename($logFile, $rotatedFile);
                
                // Compress rotated file if possible
                if (function_exists('gzopen')) {
                    $this->compressFile($rotatedFile);
                }
                
                // Clean up old files
                $this->cleanupOldFiles();
            }
        } catch (Exception $e) {
            // Ignore rotation failures
        }
    }
    
    /**
     * Compress log file
     */
    private function compressFile($file) {
        try {
            $gzFile = $file . '.gz';
            
            if ($fp_in = @fopen($file, 'rb')) {
                if ($fp_out = @gzopen($gzFile, 'wb9')) {
                    while (!feof($fp_in)) {
                        @gzwrite($fp_out, fread($fp_in, 1024 * 1024)); // 1MB chunks
                    }
                    @gzclose($fp_out);
                    @fclose($fp_in);
                    @unlink($file); // Remove original after compression
                } else {
                    @fclose($fp_in);
                }
            }
        } catch (Exception $e) {
            // Ignore compression failures
        }
    }
    
    /**
     * Clean up old log files
     */
    private function cleanupOldFiles() {
        try {
            $files = @glob($this->logPath . DIRECTORY_SEPARATOR . '*.log.*');
            if (!$files) return;
            
            // Sort by modification time (oldest first)
            usort($files, function($a, $b) {
                return @filemtime($a) - @filemtime($b);
            });
            
            // Remove oldest files if we exceed the limit
            $fileCount = count($files);
            if ($fileCount > $this->maxFiles) {
                $filesToRemove = array_slice($files, 0, $fileCount - $this->maxFiles);
                foreach ($filesToRemove as $file) {
                    @unlink($file);
                }
            }
        } catch (Exception $e) {
            // Ignore cleanup failures
        }
    }
    
    /**
     * Write to log file with locking and comprehensive fallbacks
     */
    private function writeToFile($logFile, $logEntry) {
        try {
            $attempts = 0;
            $maxAttempts = 3;
            
            while ($attempts < $maxAttempts) {
                if ($fp = @fopen($logFile, 'a')) {
                    if (@flock($fp, LOCK_EX)) {
                        @fwrite($fp, $logEntry);
                        @fflush($fp);
                        @flock($fp, LOCK_UN);
                        @fclose($fp);
                        return true;
                    }
                    @fclose($fp);
                }
                
                $attempts++;
                @usleep(10000); // Wait 10ms before retry
            }
            
            return false;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    // Convenience methods for different log levels - NEVER fail
    public function emergency($message, $context = []) {
        $this->log(self::EMERGENCY, $message, $context);
    }
    
    public function alert($message, $context = []) {
        $this->log(self::ALERT, $message, $context);
    }
    
    public function critical($message, $context = []) {
        $this->log(self::CRITICAL, $message, $context);
    }
    
    public function error($message, $context = []) {
        $this->log(self::ERROR, $message, $context);
    }
    
    public function warning($message, $context = []) {
        $this->log(self::WARNING, $message, $context);
    }
    
    public function notice($message, $context = []) {
        $this->log(self::NOTICE, $message, $context);
    }
    
    public function info($message, $context = []) {
        $this->log(self::INFO, $message, $context);
    }
    
    public function debug($message, $context = []) {
        $this->log(self::DEBUG, $message, $context);
    }
    
    /**
     * Get log statistics safely
     */
    public function getLogStats() {
        try {
            $stats = [
                'log_path' => $this->logPath,
                'log_level' => $this->levels[$this->logLevel] ?? 'UNKNOWN',
                'files' => [],
                'total_size' => 0,
                'status' => $this->isInitialized ? 'initialized' : 'fallback'
            ];
            
            $files = @glob($this->logPath . DIRECTORY_SEPARATOR . '*.log*');
            if ($files) {
                foreach ($files as $file) {
                    try {
                        $size = @filesize($file);
                        $modified = @filemtime($file);
                        $stats['files'][] = [
                            'name' => basename($file),
                            'size' => $size ?: 0,
                            'modified' => $modified ? date('Y-m-d H:i:s', $modified) : 'unknown'
                        ];
                        $stats['total_size'] += ($size ?: 0);
                    } catch (Exception $e) {
                        // Skip problematic files
                    }
                }
            }
            
            return $stats;
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
                'log_path' => $this->logPath
            ];
        }
    }
    
    /**
     * Set log level dynamically
     */
    public function setLogLevel($level) {
        try {
            if (is_string($level)) {
                $level = array_search(strtoupper($level), $this->levels);
            }
            
            if ($level !== false && isset($this->levels[$level])) {
                $this->logLevel = $level;
                return true;
            }
            
            return false;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Get current log level
     */
    public function getLogLevel() {
        return $this->levels[$this->logLevel] ?? 'UNKNOWN';
    }
    
    /**
     * Log user action with comprehensive details - NEVER fails
     */
    public function logUserAction($action, $details = [], $table = null, $record_id = null, $old_values = null, $new_values = null) {
        try {
            $context = [
                'action' => $action,
                'user_id' => $_SESSION['user']['kullanici_id'] ?? $_SESSION['employee_id'] ?? null,
                'username' => $_SESSION['user']['kullaniciadi'] ?? 'unknown',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'request_method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
                'referer' => $_SERVER['HTTP_REFERER'] ?? null,
                'session_id' => session_id(),
                'timestamp' => date('Y-m-d H:i:s'),
                'details' => $details,
                'table' => $table,
                'record_id' => $record_id,
                'old_values' => $old_values,
                'new_values' => $new_values
            ];
            
            $this->info("User Action: {$action}", $context);
            
            // Also log to database if available. If no old/new values provided, persist details for UI.
            $dbOldValues = $old_values;
            $dbNewValues = $new_values;
            if ($dbOldValues === null && $dbNewValues === null && !empty($details)) {
                $dbNewValues = ['details' => $details];
            }
            $this->logToDatabase($action, $table, $record_id, $dbOldValues, $dbNewValues);
            
        } catch (Exception $e) {
            // Fallback logging if user action logging fails
            $this->fallbackToSystemLog('ERROR', "User action logging failed: {$action}", '');
        }
    }
    
    /**
     * Log to database audit log with comprehensive error handling
     */
    private function logToDatabase($action, $table = null, $record_id = null, $old_values = null, $new_values = null) {
        try {
            global $pdo;
            if (!$pdo) return;
            
            // Check if the user_audit_log table exists
            $check_table = @$pdo->query("SHOW TABLES LIKE 'user_audit_log'");
            if (!$check_table || $check_table->rowCount() == 0) {
                // Table doesn't exist, skip database logging
                return;
            }
            
            $kullanici_id = $_SESSION['user']['kullanici_id'] ?? $_SESSION['employee_id'] ?? null;
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
            
            // Get next ID for user_audit_log table
            $id_stmt = @$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 as next_id FROM user_audit_log");
            if (!$id_stmt) return;
            
            $next_id = $id_stmt->fetch()['next_id'];
            
            $stmt = @$pdo->prepare('
                INSERT INTO user_audit_log 
                (id, user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ');
            
            if ($stmt) {
                @$stmt->execute([
                    $next_id,
                    $kullanici_id,
                    $action,
                    $table,
                    $record_id,
                    $old_values ? json_encode($old_values) : null,
                    $new_values ? json_encode($new_values) : null,
                    $ip_address,
                    $user_agent
                ]);
            }
            
        } catch (Exception $e) {
            // Don't log database errors to avoid infinite loops
            // Just write to error log
            @error_log("Database logging failed: " . $e->getMessage());
        }
    }
    
    /**
     * Log page access
     */
    public function logPageAccess($page, $params = []) {
        $this->logUserAction('PAGE_ACCESS', [
            'page' => $page,
            'parameters' => $params
        ]);
    }
    
    /**
     * Log form submission
     */
    public function logFormSubmission($form_name, $data = [], $result = null) {
        $this->logUserAction('FORM_SUBMISSION', [
            'form_name' => $form_name,
            'data' => $data,
            'result' => $result
        ]);
    }
    
    /**
     * Log database operation
     */
    public function logDatabaseOperation($operation, $table, $record_id = null, $old_values = null, $new_values = null) {
        $this->logUserAction('DATABASE_OPERATION', [
            'operation' => $operation,
            'table' => $table,
            'record_id' => $record_id
        ], $table, $record_id, $old_values, $new_values);
    }
    
    /**
     * Log authentication event
     */
    public function logAuthentication($event, $username, $success, $details = []) {
        $this->logUserAction('AUTHENTICATION', [
            'event' => $event,
            'username' => $username,
            'success' => $success,
            'details' => $details
        ]);
    }
    
    /**
     * Log file operation
     */
    public function logFileOperation($operation, $file_path, $details = []) {
        $this->logUserAction('FILE_OPERATION', [
            'operation' => $operation,
            'file_path' => $file_path,
            'details' => $details
        ]);
    }
    
    /**
     * Log API access
     */
    public function logApiAccess($endpoint, $method, $response_code, $details = []) {
        $this->logUserAction('API_ACCESS', [
            'endpoint' => $endpoint,
            'method' => $method,
            'response_code' => $response_code,
            'details' => $details
        ]);
    }
    
    /**
     * Log error with context
     */
    public function logError($error_type, $message, $context = []) {
        $this->error("Error: {$error_type} - {$message}", $context);
    }
    
    /**
     * Log security event
     */
    public function logSecurityEvent($event_type, $details = []) {
        $this->warning("Security Event: {$event_type}", $details);
    }
    
    /**
     * Check if logger is in fallback mode
     */
    public function isInFallbackMode() {
        return $this->fallbackEnabled;
    }
    
    /**
     * Check if logger is properly initialized
     */
    public function isInitialized() {
        return $this->isInitialized;
    }
}

?> 