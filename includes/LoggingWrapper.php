<?php
/**
 * Comprehensive Logging Wrapper - Bulletproof Implementation
 * Provides easy-to-use functions for logging every action in the system
 * NEVER fails or causes application crashes
 */

// Only include Logger if it exists and we're in a proper session context
if (file_exists(__DIR__ . '/Logger.php') && file_exists(__DIR__ . '/LoggingConfig.php')) {
    require_once __DIR__ . '/Logger.php';
    require_once __DIR__ . '/LoggingConfig.php';
    
    // Initialize logger instance only if we can
    try {
        $logger = Logger::getInstance();
        
        // Verify logger is working
        if (!$logger->isInitialized()) {
            throw new Exception('Logger not properly initialized');
        }
        
    } catch (Exception $e) {
        // Silently fail if logger initialization fails
        $logger = null;
        error_log("Logger initialization failed: " . $e->getMessage());
    }
} else {
    $logger = null;
    error_log("Logger files not found");
}

/**
 * Safe logging wrapper to prevent errors - NEVER fails
 */
function safe_log($method, $params = []) {
    global $logger;
    
    try {
        if (!$logger) {
            // Fallback to simple file logging if main logger not available
            fallback_log($method, $params);
            return;
        }
        
        // Verify logger is still working
        if (!$logger->isInitialized()) {
            throw new Exception('Logger not initialized');
        }
        
        if (method_exists($logger, $method)) {
            call_user_func_array([$logger, $method], $params);
        } else {
            // Method doesn't exist, use fallback
            fallback_log($method, $params);
        }
        
    } catch (Exception $e) {
        // Fallback to simple logging if main logger fails
        fallback_log($method, $params);
        
        // Log the error to system log for debugging
        error_log("Safe log failed for method {$method}: " . $e->getMessage());
    }
}

/**
 * Simple fallback logging when main logger is not available - NEVER fails
 */
function fallback_log($method, $params = []) {
    try {
        $log_dir = __DIR__ . '/../logs';
        
        // Try multiple fallback locations
        $possible_dirs = [
            $log_dir,
            sys_get_temp_dir() . '/erp-hr-fallback-logs',
            '/tmp/erp-hr-fallback-logs'
        ];
        
        $working_dir = null;
        foreach ($possible_dirs as $dir) {
            if (is_dir($dir) || @mkdir($dir, 0755, true)) {
                if (is_writable($dir)) {
                    $working_dir = $dir;
                    break;
                }
            }
        }
        
        if (!$working_dir) {
            // Ultimate fallback - use system temp
            $working_dir = sys_get_temp_dir();
        }
        
        $log_file = $working_dir . '/fallback-' . date('Y-m-d') . '.log';
        $timestamp = date('Y-m-d H:i:s');
        
        // Safe session access
        $user = 'unknown';
        if (isset($_SESSION) && isset($_SESSION['user']['kullaniciadi'])) {
            $user = $_SESSION['user']['kullaniciadi'];
        } elseif (isset($_SESSION) && isset($_SESSION['employee_id'])) {
            $user = 'employee_' . $_SESSION['employee_id'];
        }
        
        // Safe IP access
        $ip = 'unknown';
        if (isset($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        }
        
        // Safe parameter encoding
        $params_str = '[]';
        try {
            $params_str = json_encode($params);
        } catch (Exception $e) {
            $params_str = '["encoding_failed"]';
        }
        
        $log_entry = "[{$timestamp}] {$user}@{$ip} - {$method}: {$params_str}" . PHP_EOL;
        
        // Write with file locking
        if ($fp = @fopen($log_file, 'a')) {
            if (@flock($fp, LOCK_EX)) {
                @fwrite($fp, $log_entry);
                @fflush($fp);
                @flock($fp, LOCK_UN);
            }
            @fclose($fp);
        }
        
    } catch (Exception $e) {
        // Ultimate fallback - just ignore, never crash
        error_log("Fallback logging failed: " . $e->getMessage());
    }
}

/**
 * Log every page access - NEVER fails
 */
function log_page_access($page_name = null, $params = []) {
    try {
        if (!$page_name) {
            $page_name = basename($_SERVER['PHP_SELF'] ?? 'unknown', '.php');
        }
        safe_log('logPageAccess', [$page_name, $params]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log form submissions - NEVER fails
 */
function log_form_submission($form_name, $data = [], $result = null) {
    try {
        safe_log('logFormSubmission', [$form_name, $data, $result]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log database operations - NEVER fails
 */
function log_db_operation($operation, $table, $record_id = null, $old_values = null, $new_values = null) {
    try {
        safe_log('logDatabaseOperation', [$operation, $table, $record_id, $old_values, $new_values]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log authentication events - NEVER fails
 */
function log_auth_event($event, $username, $success, $details = []) {
    try {
        safe_log('logAuthentication', [$event, $username, $success, $details]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log file operations - NEVER fails
 */
function log_file_operation($operation, $file_path, $details = []) {
    try {
        safe_log('logFileOperation', [$operation, $file_path, $details]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log API access - NEVER fails
 */
function log_api_access($endpoint, $method, $response_code, $details = []) {
    try {
        safe_log('logApiAccess', [$endpoint, $method, $response_code, $details]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log errors - NEVER fails
 */
function log_error($error_type, $message, $context = []) {
    try {
        safe_log('logError', [$error_type, $message, $context]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log security events - NEVER fails
 */
function log_security_event($event_type, $details = []) {
    try {
        safe_log('logSecurityEvent', [$event_type, $details]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log user actions - NEVER fails
 */
function log_user_action($action, $details = [], $table = null, $record_id = null, $old_values = null, $new_values = null) {
    try {
        safe_log('logUserAction', [$action, $details, $table, $record_id, $old_values, $new_values]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log UI interactions - NEVER fails
 */
function log_ui_interaction($element, $action, $details = []) {
    try {
        safe_log('logUserAction', ['UI_INTERACTION', [
            'element' => $element,
            'action' => $action,
            'details' => $details
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log search operations - NEVER fails
 */
function log_search($query, $filters = [], $results_count = 0) {
    try {
        safe_log('logUserAction', ['SEARCH', [
            'query' => $query,
            'filters' => $filters,
            'results_count' => $results_count
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log export operations - NEVER fails
 */
function log_export($data_type, $format, $filters = [], $record_count = 0) {
    try {
        safe_log('logUserAction', ['EXPORT', [
            'data_type' => $data_type,
            'format' => $format,
            'filters' => $filters,
            'record_count' => $record_count
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log import operations - NEVER fails
 */
function log_import($data_type, $format, $record_count = 0, $success_count = 0, $error_count = 0) {
    try {
        safe_log('logUserAction', ['IMPORT', [
            'data_type' => $data_type,
            'format' => $format,
            'record_count' => $record_count,
            'success_count' => $success_count,
            'error_count' => $error_count
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log download operations - NEVER fails
 */
function log_download($file_type, $file_name, $file_size = 0) {
    try {
        safe_log('logUserAction', ['DOWNLOAD', [
            'file_type' => $file_type,
            'file_name' => $file_name,
            'file_size' => $file_size
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log upload operations - NEVER fails
 */
function log_upload($file_type, $file_name, $file_size = 0, $success = true) {
    try {
        safe_log('logUserAction', ['UPLOAD', [
            'file_type' => $file_type,
            'file_name' => $file_name,
            'file_size' => $file_size,
            'success' => $success
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log navigation events - NEVER fails
 */
function log_navigation($from_page, $to_page, $method = 'click') {
    try {
        safe_log('logUserAction', ['NAVIGATION', [
            'from_page' => $from_page,
            'to_page' => $to_page,
            'method' => $method
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log session events - NEVER fails
 */
function log_session_event($event_type, $details = []) {
    try {
        safe_log('logUserAction', ['SESSION_EVENT', [
            'event_type' => $event_type,
            'details' => $details
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log configuration changes - NEVER fails
 */
function log_config_change($config_key, $old_value, $new_value, $user_id = null) {
    try {
        safe_log('logUserAction', ['CONFIG_CHANGE', [
            'config_key' => $config_key,
            'old_value' => $old_value,
            'new_value' => $new_value,
            'user_id' => $user_id
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log system events - NEVER fails
 */
function log_system_event($event_type, $details = []) {
    try {
        safe_log('logUserAction', ['SYSTEM_EVENT', [
            'event_type' => $event_type,
            'details' => $details
        ]]);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log unauthorized access attempts - NEVER fails
 */
function log_unauthorized_access($resource, $action, $reason = '', $additional_details = []) {
    try {
        global $pdo;

        // Get current user context
        $user_id = $_SESSION['employee_id'] ?? $_SESSION['user']['kullanici_id'] ?? null;
        $username = $_SESSION['user']['kullaniciadi'] ?? $_SESSION['user']['kullanici_adi'] ?? 'unknown';
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $request_uri = $_SERVER['REQUEST_URI'] ?? 'unknown';
        $request_method = $_SERVER['REQUEST_METHOD'] ?? 'unknown';

        // Enhanced context for unauthorized access
        $context = [
            'resource' => $resource,
            'attempted_action' => $action,
            'reason' => $reason,
            'ip_address' => $ip_address,
            'user_agent' => $user_agent,
            'request_uri' => $request_uri,
            'request_method' => $request_method,
            'session_id' => session_id(),
            'timestamp' => date('Y-m-d H:i:s'),
            'is_authenticated' => isset($_SESSION['authenticated']) && $_SESSION['authenticated'] === true,
            'user_permissions' => $_SESSION['permissions'] ?? [],
            'permissions_count' => count($_SESSION['permissions'] ?? []),
            'details' => $additional_details
        ];

        // Log to file system first
        safe_log('logSecurityEvent', ['UNAUTHORIZED_ACCESS_ATTEMPT', $context]);

        // Log to database audit log if available
        try {
            if ($pdo) {
                // Check if user_audit_log table exists
                $check_table = @$pdo->query("SHOW TABLES LIKE 'user_audit_log'");
                if ($check_table && $check_table->rowCount() > 0) {

                    // Get next ID for user_audit_log table
                    $id_stmt = @$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 as next_id FROM user_audit_log");
                    if ($id_stmt) {
                        $next_id = $id_stmt->fetch()['next_id'];

                        $stmt = @$pdo->prepare('
                            INSERT INTO user_audit_log
                            (id, user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ');

                        if ($stmt) {
                            // Create detailed JSON for unauthorized access
                            $unauth_details = json_encode([
                                'unauthorized_access' => [
                                    'resource' => $resource,
                                    'action' => $action,
                                    'reason' => $reason,
                                    'user_context' => [
                                        'user_id' => $user_id,
                                        'username' => $username,
                                        'is_authenticated' => $context['is_authenticated'],
                                        'permissions_count' => $context['permissions_count']
                                    ],
                                    'request_context' => [
                                        'method' => $request_method,
                                        'uri' => $request_uri,
                                        'user_agent' => $user_agent
                                    ],
                                    'additional_details' => $additional_details
                                ]
                            ]);

                            @$stmt->execute([
                                $next_id,
                                $user_id,
                                'UNAUTHORIZED_ACCESS',
                                $resource,
                                null, // record_id
                                null, // old_values
                                $unauth_details, // new_values contains unauthorized access details
                                $ip_address,
                                $user_agent
                            ]);
                        }
                    }
                }
            }
        } catch (Exception $db_e) {
            // Database logging failed, but file logging already happened
            // Just log this error to system log
            @error_log("Unauthorized access database logging failed: " . $db_e->getMessage());
        }

    } catch (Exception $e) {
        // Ultimate fallback - log to system error log
        @error_log("Unauthorized access logging failed: " . $e->getMessage());
    }
}

/**
 * Log permission denial - NEVER fails
 */
function log_permission_denial($required_permission, $resource = '', $additional_details = []) {
    try {
        $reason = "Required permission: {$required_permission}";
        log_unauthorized_access($resource, 'PERMISSION_DENIED', $reason, $additional_details);
    } catch (Exception $e) {
        // Ignore - logging should never break functionality
    }
}

/**
 * Log authentication failure - NEVER fails
 */
function log_auth_failure($username, $reason = '', $additional_details = []) {
    try {
        $context = [
            'attempted_username' => $username,
            'failure_reason' => $reason,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'request_uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
            'timestamp' => date('Y-m-d H:i:s'),
            'details' => $additional_details
        ];

        // Log as security event
        safe_log('logSecurityEvent', ['AUTHENTICATION_FAILURE', $context]);

        // Also log to database if possible
        try {
            global $pdo;
            if ($pdo) {
                $check_table = @$pdo->query("SHOW TABLES LIKE 'user_audit_log'");
                if ($check_table && $check_table->rowCount() > 0) {
                    $id_stmt = @$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 as next_id FROM user_audit_log");
                    if ($id_stmt) {
                        $next_id = $id_stmt->fetch()['next_id'];

                        $stmt = @$pdo->prepare('
                            INSERT INTO user_audit_log
                            (id, user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ');

                        if ($stmt) {
                            $auth_failure_details = json_encode([
                                'authentication_failure' => $context
                            ]);

                            @$stmt->execute([
                                $next_id,
                                null, // user_id is null for failed auth
                                'AUTH_FAILURE',
                                'authentication',
                                null,
                                null,
                                $auth_failure_details,
                                $context['ip_address'],
                                $context['user_agent']
                            ]);
                        }
                    }
                }
            }
        } catch (Exception $db_e) {
            @error_log("Auth failure database logging failed: " . $db_e->getMessage());
        }

    } catch (Exception $e) {
        @error_log("Auth failure logging failed: " . $e->getMessage());
    }
}

/**
 * Check if logging is available and working
 */
function is_logging_available() {
    global $logger;
    return $logger && $logger->isInitialized();
}

/**
 * Get logging status information
 */
function get_logging_status() {
    global $logger;
    
    if (!$logger) {
        return [
            'status' => 'unavailable',
            'reason' => 'Logger not initialized'
        ];
    }
    
    return [
        'status' => $logger->isInitialized() ? 'working' : 'fallback',
        'fallback_mode' => $logger->isInFallbackMode(),
        'log_level' => $logger->getLogLevel()
    ];
}

?> 