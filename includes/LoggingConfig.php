<?php
/**
 * Comprehensive Logging Configuration
 * Defines all actions that should be logged in the system
 */

// Define all loggable actions
define('LOGGABLE_ACTIONS', [
    // Authentication actions
    'LOGIN_SUCCESS',
    'LOGIN_FAILED',
    'LOGOUT',
    'PASSWORD_CHANGE',
    'PASSWORD_RESET',
    'SESSION_TIMEOUT',
    'SESSION_HIJACK_ATTEMPT',
    
    // Permission actions
    'PERMISSION_CHECK',
    'PERMISSION_DENIED',
    'PERMISSION_GRANTED',
    'ROLE_ASSIGNMENT',
    'ROLE_REMOVAL',
    
    // Page access actions
    'PAGE_ACCESS',
    'NAVIGATION',
    'SEARCH',
    'EXPORT',
    'IMPORT',
    'DOWNLOAD',
    'UPLOAD',
    
    // Form actions
    'FORM_SUBMISSION',
    'FORM_VALIDATION_ERROR',
    'FORM_SUCCESS',
    
    // Database actions
    'DATABASE_OPERATION',
    'DATABASE_ERROR',
    'QUERY_EXECUTION',
    'TRANSACTION_START',
    'TRANSACTION_COMMIT',
    'TRANSACTION_ROLLBACK',
    
    // File actions
    'FILE_OPERATION',
    'FILE_UPLOAD',
    'FILE_DOWNLOAD',
    'FILE_DELETE',
    'FILE_ACCESS',
    
    // API actions
    'API_ACCESS',
    'API_ERROR',
    'API_RATE_LIMIT',
    'API_AUTHENTICATION',
    
    // UI interactions
    'UI_INTERACTION',
    'BUTTON_CLICK',
    'LINK_CLICK',
    'MODAL_OPEN',
    'MODAL_CLOSE',
    
    // Business logic actions
    'PERSONNEL_CREATE',
    'PERSONNEL_UPDATE',
    'PERSONNEL_DELETE',
    'PERSONNEL_VIEW',
    'DEPARTMENT_CREATE',
    'DEPARTMENT_UPDATE',
    'DEPARTMENT_DELETE',
    'DEPARTMENT_VIEW',
    'LEAVE_REQUEST_CREATE',
    'LEAVE_REQUEST_UPDATE',
    'LEAVE_REQUEST_DELETE',
    'LEAVE_REQUEST_APPROVE',
    'LEAVE_REQUEST_REJECT',
    'LEAVE_REQUEST_VIEW',
    
    // Security actions
    'SECURITY_EVENT',
    'UNAUTHORIZED_ACCESS',
    'CSRF_ATTEMPT',
    'SQL_INJECTION_ATTEMPT',
    'XSS_ATTEMPT',
    'BRUTE_FORCE_ATTEMPT',
    
    // System actions
    'SYSTEM_EVENT',
    'CONFIGURATION_CHANGE',
    'BACKUP_CREATED',
    'BACKUP_RESTORED',
    'MAINTENANCE_MODE',
    'ERROR_OCCURRED',
    'WARNING_GENERATED',
    
    // Session actions
    'SESSION_EVENT',
    'SESSION_CREATED',
    'SESSION_DESTROYED',
    'SESSION_REGENERATED',
    
    // User actions
    'USER_ACTION',
    'PROFILE_UPDATE',
    'PREFERENCES_CHANGE',
    'NOTIFICATION_READ',
    'NOTIFICATION_DISMISSED'
]);

// Define sensitive data fields that should be masked in logs
define('SENSITIVE_FIELDS', [
    'password',
    'password_hash',
    'token',
    'secret',
    'key',
    'api_key',
    'private_key',
    'credit_card',
    'ssn',
    'tc_kimlik_no',
    'phone',
    'email',
    'address'
]);

// Define log levels for different actions
define('LOG_LEVELS', [
    'EMERGENCY' => 0,
    'ALERT' => 1,
    'CRITICAL' => 2,
    'ERROR' => 3,
    'WARNING' => 4,
    'NOTICE' => 5,
    'INFO' => 6,
    'DEBUG' => 7
]);

// Define action severity levels
define('ACTION_SEVERITY', [
    // Critical security events
    'LOGIN_FAILED' => 'WARNING',
    'PERMISSION_DENIED' => 'WARNING',
    'UNAUTHORIZED_ACCESS' => 'WARNING',
    'CSRF_ATTEMPT' => 'WARNING',
    'SQL_INJECTION_ATTEMPT' => 'WARNING',
    'XSS_ATTEMPT' => 'WARNING',
    'BRUTE_FORCE_ATTEMPT' => 'WARNING',
    'SESSION_HIJACK_ATTEMPT' => 'WARNING',
    
    // Important business events
    'PERSONNEL_CREATE' => 'INFO',
    'PERSONNEL_UPDATE' => 'INFO',
    'PERSONNEL_DELETE' => 'WARNING',
    'DEPARTMENT_CREATE' => 'INFO',
    'DEPARTMENT_UPDATE' => 'INFO',
    'DEPARTMENT_DELETE' => 'WARNING',
    'LEAVE_REQUEST_CREATE' => 'INFO',
    'LEAVE_REQUEST_APPROVE' => 'INFO',
    'LEAVE_REQUEST_REJECT' => 'INFO',
    
    // System events
    'SYSTEM_EVENT' => 'NOTICE',
    'CONFIGURATION_CHANGE' => 'WARNING',
    'ERROR_OCCURRED' => 'ERROR',
    'DATABASE_ERROR' => 'ERROR',
    'API_ERROR' => 'ERROR',
    
    // Regular user actions
    'PAGE_ACCESS' => 'DEBUG',
    'FORM_SUBMISSION' => 'INFO',
    'UI_INTERACTION' => 'DEBUG',
    'SEARCH' => 'DEBUG',
    'EXPORT' => 'INFO',
    'IMPORT' => 'INFO',
    'DOWNLOAD' => 'INFO',
    'UPLOAD' => 'INFO'
]);

// Define retention periods for different log types
define('LOG_RETENTION', [
    'SECURITY_EVENT' => 365, // 1 year
    'AUTHENTICATION' => 90,  // 3 months
    'BUSINESS_ACTION' => 180, // 6 months
    'SYSTEM_EVENT' => 365,   // 1 year
    'USER_ACTION' => 90,     // 3 months
    'DEBUG' => 30            // 1 month
]);

/**
 * Check if an action should be logged
 */
function should_log_action($action) {
    return in_array($action, LOGGABLE_ACTIONS);
}

/**
 * Get the severity level for an action
 */
function get_action_severity($action) {
    return ACTION_SEVERITY[$action] ?? 'INFO';
}

/**
 * Mask sensitive data in log entries
 */
function mask_sensitive_data($data) {
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), SENSITIVE_FIELDS)) {
                $data[$key] = '***MASKED***';
            } elseif (is_array($value)) {
                $data[$key] = mask_sensitive_data($value);
            }
        }
    }
    return $data;
}

/**
 * Get retention period for log type
 */
function get_log_retention($log_type) {
    return LOG_RETENTION[$log_type] ?? 90; // Default 90 days
}

/**
 * Validate log entry
 */
function validate_log_entry($action, $details = []) {
    $errors = [];
    
    if (!should_log_action($action)) {
        $errors[] = "Action '$action' is not in the loggable actions list";
    }
    
    if (!is_array($details)) {
        $errors[] = "Details must be an array";
    }
    
    return $errors;
}

/**
 * Format log entry for storage
 */
function format_log_entry($action, $details = [], $table = null, $record_id = null, $old_values = null, $new_values = null) {
    // Mask sensitive data
    $details = mask_sensitive_data($details);
    $old_values = mask_sensitive_data($old_values);
    $new_values = mask_sensitive_data($new_values);
    
    return [
        'action' => $action,
        'severity' => get_action_severity($action),
        'details' => $details,
        'table' => $table,
        'record_id' => $record_id,
        'old_values' => $old_values,
        'new_values' => $new_values,
        'timestamp' => date('Y-m-d H:i:s'),
        'user_id' => $_SESSION['user']['kullanici_id'] ?? null,
        'username' => $_SESSION['user']['kullaniciadi'] ?? 'unknown',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'session_id' => session_id()
    ];
}
?> 