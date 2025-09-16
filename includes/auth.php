<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/LoggingWrapper.php';
require_once __DIR__ . '/Permissions.php';
require_once __DIR__ . '/Logger.php';

// Include unauthorized access logging functions
require_once __DIR__ . '/SecurityLogger.php';

function check_permission($required_role) {
    global $user;

    if (!isset($user['rol']) || $user['rol'] !== $required_role) {
        // Log unauthorized access attempt
        SecurityLogger::logUnauthorizedPageAccess(
            $_SERVER['REQUEST_URI'] ?? 'unknown',
            "Required role: {$required_role}, User role: " . ($user['rol'] ?? 'none')
        );

        header('HTTP/1.1 403 Forbidden');
        exit('Yetkiniz yok.');
    }
}

function user_has_erp_role($perm) {
    return hexample_companyermission($perm);
}

function has_erp_permission($module, $action) {
    return hasErpPermission($module, $action);
}

function check_crud_permission($module, $action) {
    if (!has_erp_permission($module, $action)) {
        // Log unauthorized access attempt
        SecurityLogger::logUnauthorizedDatabaseOperation(
            $module,
            $action,
            "CRUD operation denied for module: {$module}, action: {$action}"
        );

        header('HTTP/1.1 403 Forbidden');
        exit('Bu işlem için yetkiniz yok.');
    }
}

/**
 * Check if current user has administrator privileges
 */
function is_system_admin() {
    return isSystemAdmin();
}

/**
 * Enhanced authentication check with single database validation
 */
function authenticate_user_with_validation($username, $password = null) {
    global $pdo;
    
    try {
        // Check user in consolidated YUNUS_ERP_HR_CENTRAL database
        $stmt = $pdo->prepare('SELECT * FROM kullanici WHERE kullanici_adi = ? AND active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return [
                'valid' => false,
                'errors' => ["User not found or inactive in system"],
                'warnings' => [],
                'user' => null
            ];
        }
        
        // Password verification if provided
        if ($password !== null && !empty($user['password_hash'])) {
            if (!password_verify($password, $user['password_hash'])) {
                return [
                    'valid' => false,
                    'errors' => ["Invalid password"],
                    'warnings' => [],
                    'user' => null
                ];
            }
        }
        
        // Update last login
        $update_stmt = $pdo->prepare('UPDATE kullanici SET last_login = NOW() WHERE kullanici_id = ?');
        $update_stmt->execute([$user['kullanici_id']]);
        
        try {
            Logger::getInstance()->info('Authentication successful', [
                'username' => $username,
                'user_id' => $user['kullanici_id'] ?? null
            ]);
        } catch (Exception $e) {}
        
        return [
            'valid' => true,
            'errors' => [],
            'warnings' => [],
            'user' => $user
        ];
        
    } catch (Exception $e) {
        try {
            Logger::getInstance()->error('Authentication error', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        } catch (Exception $ex) {}
        
        return [
            'valid' => false,
            'errors' => ["Authentication system error: " . $e->getMessage()],
            'warnings' => [],
            'user' => null
        ];
    }
}

/**
 * Check if the current user's database consistency is valid
 */
function check_user_database_consistency() {
    // If no user is logged in, consistency doesn't apply
    if (!isset($_SESSION['user']['kullaniciadi'])) {
        return false;
    }
    
    try {
        $username = $_SESSION['user']['kullaniciadi'];
        $validation = validate_user_data_consistency($username);
        
        // Allow warnings but not errors for regular operations
        return $validation['valid'];
        
    } catch (Exception $e) {
        // Log the error but don't block operations for database connectivity issues
        try {
            Logger::getInstance()->warning('Database consistency check failed', [
                'error' => $e->getMessage()
            ]);
        } catch (Exception $ex) {}
        
        // In development, allow operations to continue even if consistency check fails
        $config = Config::getInstance();
        if ($config->get('APP_ENV') === 'development') {
            return true;
        }
        
        return false;
    }
}

/**
 * Security wrapper for database operations
 */
function secure_database_operation($operation_name, $callback) {
    // Check database consistency before any operation
    if (!check_user_database_consistency()) {
        try {
            Logger::getInstance()->warning('Database operation blocked due to consistency failure', [
                'operation' => $operation_name
            ]);
        } catch (Exception $ex) {}
        
        header('HTTP/1.1 403 Forbidden');
        exit('Güvenlik kontrolü başarısız. Lütfen yeniden giriş yapın.');
    }
    
    // Execute the operation
    try {
        $result = $callback();
        
        try {
            Logger::getInstance()->info('Secure operation completed', [
                'operation' => $operation_name
            ]);
        } catch (Exception $ex) {}
        
        return $result;
    } catch (Exception $e) {
        try {
            Logger::getInstance()->error('Secure operation failed', [
                'operation' => $operation_name,
                'error' => $e->getMessage()
            ]);
        } catch (Exception $ex) {}
        throw $e;
    }
}

function get_user_permissions_from_roles($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT p.permission_name
            FROM user_permission_group_memberships upgm
            JOIN group_permissions gp ON upgm.group_id = gp.group_id
            JOIN individual_permissions p ON gp.permission_id = p.permission_id
            WHERE upgm.user_id = ? AND upgm.is_active = 1
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        error_log('Error getting user permissions from roles: ' . $e->getMessage());
        return [];
    }
}
?> 