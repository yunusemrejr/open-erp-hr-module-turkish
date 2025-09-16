<?php
/**
 * Security Logger - Specialized logging for security events
 * Provides enhanced logging for unauthorized access, authentication failures, and security incidents
 */

require_once __DIR__ . '/LoggingWrapper.php';

/**
 * Enhanced unauthorized access logging with security context
 */
class SecurityLogger {

    /**
     * Log unauthorized page access
     */
    public static function logUnauthorizedPageAccess($page, $reason = '') {
        $resource = 'page';
        $action = 'access';
        $details = [
            'page' => $page,
            'referer' => $_SERVER['HTTP_REFERER'] ?? null,
            'query_string' => $_SERVER['QUERY_STRING'] ?? null
        ];

        log_unauthorized_access($resource, $action, $reason, $details);
    }

    /**
     * Log unauthorized API access
     */
    public static function logUnauthorizedApiAccess($endpoint, $method, $reason = '') {
        $resource = 'api';
        $action = 'access';
        $details = [
            'endpoint' => $endpoint,
            'method' => $method,
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
            'accept' => $_SERVER['HTTP_ACCEPT'] ?? null
        ];

        log_unauthorized_access($resource, $action, $reason, $details);
    }

    /**
     * Log unauthorized database operation
     */
    public static function logUnauthorizedDatabaseOperation($table, $operation, $reason = '') {
        $resource = 'database';
        $action = $operation;
        $details = [
            'table' => $table,
            'operation_type' => $operation
        ];

        log_unauthorized_access($resource, $action, $reason, $details);
    }

    /**
     * Log unauthorized file access
     */
    public static function logUnauthorizedFileAccess($file_path, $operation, $reason = '') {
        $resource = 'file';
        $action = $operation;
        $details = [
            'file_path' => $file_path,
            'file_exists' => file_exists($file_path),
            'file_size' => file_exists($file_path) ? filesize($file_path) : null
        ];

        log_unauthorized_access($resource, $action, $reason, $details);
    }

    /**
     * Log suspicious activity
     */
    public static function logSuspiciousActivity($activity_type, $details = []) {
        $context = [
            'activity_type' => $activity_type,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'request_uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
            'session_id' => session_id(),
            'timestamp' => date('Y-m-d H:i:s'),
            'details' => $details
        ];

        safe_log('logSecurityEvent', ['SUSPICIOUS_ACTIVITY', $context]);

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
                            $user_id = $_SESSION['employee_id'] ?? $_SESSION['user']['kullanici_id'] ?? null;
                            $ip_address = $context['ip_address'];
                            $user_agent = $context['user_agent'];

                            $activity_details = json_encode([
                                'suspicious_activity' => $context
                            ]);

                            @$stmt->execute([
                                $next_id,
                                $user_id,
                                'SUSPICIOUS_ACTIVITY',
                                'security',
                                null,
                                null,
                                $activity_details,
                                $ip_address,
                                $user_agent
                            ]);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            @error_log("Suspicious activity database logging failed: " . $e->getMessage());
        }
    }

    /**
     * Log brute force attempt
     */
    public static function logBruteForceAttempt($username, $ip_address) {
        $details = [
            'username' => $username,
            'ip_address' => $ip_address,
            'attempt_count' => 1,
            'time_window' => 'detected'
        ];

        self::logSuspiciousActivity('BRUTE_FORCE_ATTEMPT', $details);
    }

    /**
     * Log session anomaly
     */
    public static function logSessionAnomaly($anomaly_type, $details = []) {
        $context = [
            'anomaly_type' => $anomaly_type,
            'session_id' => session_id(),
            'session_data_size' => strlen(session_encode()),
            'details' => $details
        ];

        self::logSuspiciousActivity('SESSION_ANOMALY', $context);
    }

    /**
     * Log rate limiting violation
     */
    public static function logRateLimitViolation($endpoint, $limit, $window) {
        $details = [
            'endpoint' => $endpoint,
            'limit' => $limit,
            'window_seconds' => $window,
            'request_count' => 1
        ];

        self::logSuspiciousActivity('RATE_LIMIT_VIOLATION', $details);
    }

    /**
     * Log privilege escalation attempt
     */
    public static function logPrivilegeEscalationAttempt($target_permission, $reason = '') {
        $details = [
            'target_permission' => $target_permission,
            'current_permissions' => $_SESSION['permissions'] ?? [],
            'reason' => $reason
        ];

        log_unauthorized_access('privilege', 'escalation', $reason, $details);
    }
}

/**
 * Enhanced permission checking with automatic logging
 */
function check_permission_with_logging($required_permission, $resource = '', $additional_details = []) {
    global $permissions;

    if (!isset($permissions) || !is_array($permissions)) {
        log_permission_denial($required_permission, $resource, array_merge($additional_details, [
            'error' => 'Permissions array not available'
        ]));
        return false;
    }

    if (!in_array($required_permission, $permissions) && !in_array('Administrator', $permissions)) {
        log_permission_denial($required_permission, $resource, $additional_details);
        return false;
    }

    return true;
}

/**
 * Enhanced ERP permission checking with automatic logging
 */
function has_erp_permission_with_logging($module, $action, $resource = '', $additional_details = []) {
    $perms = get_session_permissions();
    $permission = $action . '_' . $module . '_hr';

    // Handle special cases for Turkish module names
    if ($module === 'personel') {
        $permission = $action . '_personnel_hr';
    } elseif ($module === 'departman') {
        $permission = $action . '_department_hr';
    }

    if (!in_array($permission, $perms, true) && !in_array('Administrator', $perms, true)) {
        log_permission_denial($permission, $resource, $additional_details);
        return false;
    }

    return true;
}

?>
