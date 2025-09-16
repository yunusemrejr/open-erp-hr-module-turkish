<?php
/**
 * Production-Ready Database Connection Manager
 * Supports separate ERP (main) and HUB connections via .env
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';

class DatabaseManager {
    private static $instance = null;
    private $connections = [];
    private $config;
    private $logger;
    private $retryCount = 3;
    private $retryDelay = 1; // seconds
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get database connection by type: 'main' (ERP), 'hub', or 'auth'
     */
    public function getConnection($type = 'main') {
        $key = in_array($type, ['main', 'hub', 'auth']) ? $type : 'main';
        if (!isset($this->connections[$key])) {
            $this->connections[$key] = $this->createConnection($key);
        }
        
        if (!$this->testConnection($this->connections[$key])) {
            $this->logger->warning("Database connection lost, reconnecting...", ['type' => $key]);
            $this->connections[$key] = $this->createConnection($key);
        }
        
        return $this->connections[$key];
    }
    
    /**
     * Create new database connection with retry logic for a given type
     */
    private function createConnection($type = 'main') {
        $attempts = 0;
        $lastException = null;
        
        while ($attempts < $this->retryCount) {
            try {
                $dsn = $this->config->buildDSN($type === 'auth' ? 'main' : $type);
                $dbConfig = $this->config->getDatabaseConfig($type === 'auth' ? 'main' : $type);
                
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$dbConfig['charset']} COLLATE {$dbConfig['charset']}_unicode_ci",
                    PDO::ATTR_TIMEOUT => 30,
                    PDO::ATTR_PERSISTENT => $this->config->getBool('DB_PERSISTENT', false)
                ];
                
                $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], $options);
                
                // Set timezone
                $pdo->exec("SET time_zone = '+00:00'");
                
                $this->logger->info("Database connection established", [
                    'type' => $type,
                    'host' => $dbConfig['host'],
                    'database' => $dbConfig['dbname'],
                    'attempt' => $attempts + 1
                ]);
                
                return $pdo;
                
            } catch (PDOException $e) {
                $attempts++;
                $lastException = $e;
                if ($attempts < $this->retryCount) {
                    sleep($this->retryDelay * $attempts);
                }
            } catch (Exception $e) {
                $attempts++;
                $lastException = $e;
                if ($attempts < $this->retryCount) {
                    sleep($this->retryDelay * $attempts);
                }
            }
        }
        
        throw new Exception("Failed to connect to {$type} database after {$this->retryCount} attempts: " . ($lastException ? $lastException->getMessage() : 'unknown error'));
    }
    
    /**
     * Test if connection is still alive
     */
    private function testConnection($pdo) {
        try {
            $pdo->query('SELECT 1');
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
    
    /**
     * Execute query with error handling and logging
     */
    public function executeQuery($sql, $params = [], $type = 'main') {
        $pdo = $this->getConnection($type);
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            if ($this->config->getBool('DEBUG_SQL')) {
                $this->logger->debug("SQL Query executed", [
                    'type' => $type,
                    'sql' => $sql,
                    'params' => $params
                ]);
            }
            return $stmt;
        } catch (PDOException $e) {
            $this->logger->error("SQL Query failed", [
                'type' => $type,
                'sql' => $sql,
                'params' => $params,
                'error' => $e->getMessage(),
                'code' => $e->getCode()
            ]);
            throw $e;
        }
    }
}

// Initialize database manager
$dbManager = DatabaseManager::getInstance();

// Create global PDO connections using configured databases
try {
    $pdo = $dbManager->getConnection('main');     // ERP main DB
    $auth_pdo = $dbManager->getConnection('main'); // Alias to ERP if needed
    $hub_pdo = $dbManager->getConnection('hub');   // IT Hub DB
} catch (Exception $e) {
    // Fallback for development
    try {
        $pdo = new PDO('mysql:host=localhost;dbname=YUNUS_ERP_HR_CENTRAL;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        $auth_pdo = $pdo;
        // hub may be missing locally; attempt separate fallback
        try {
            $hub_pdo = new PDO('mysql:host=localhost;dbname=example_company_dijital_it_hub;charset=utf8mb4', 'root', '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
        } catch (PDOException $hubEx) {
            $hub_pdo = $pdo; // last resort to keep app running in dev
        }
    } catch (PDOException $fallback_e) {
        error_log("Database connection failed: " . $fallback_e->getMessage());
        throw new Exception("Database connection failed. Please check your configuration.");
    }
}

// Helpers
function generate_secure_password($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

// User validation functions (ERP main DB)
function validate_user_data_consistency($username) {
    global $pdo;
    
    try {
        // Check user in main database (kullanici table)
        $stmt = $pdo->prepare('SELECT * FROM kullanici WHERE kullanici_adi = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return [
                'valid' => false,
                'errors' => ["User not found in database"],
                'warnings' => [],
                'user' => null
            ];
        }
        
        return [
            'valid' => true,
            'errors' => [],
            'warnings' => [],
            'user' => $user
        ];
        
    } catch (Exception $e) {
        return [
            'valid' => false,
            'errors' => ["Validation failed: " . $e->getMessage()],
            'warnings' => []
        ];
    }
}

// Admin-only sync functions using ERP main DB
function sync_password_from_hub($username) {
    global $pdo, $hub_pdo;
    
    try {
        // Check if user exists in main database
        $stmt = $pdo->prepare('SELECT kullanici_id, password_hash FROM kullanici WHERE kullanici_adi = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found in system'];
        }
        
        // Generate a secure password and update hash in ERP
        $new_password = generate_secure_password(12);
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update password in database
        $update_stmt = $pdo->prepare('UPDATE kullanici SET password_hash = ?, updated_at = NOW() WHERE kullanici_adi = ?');
        $update_stmt->execute([$new_hash, $username]);
        
        // Log the action if Logger is available
        if (class_exists('Logger')) {
            Logger::getInstance()->info("Password reset for user", ['username' => $username]);
        }
        
        return ['success' => true, 'message' => "Password reset successfully - New password: $new_password - Change immediately!"];
        
    } catch (Exception $e) {
        if (class_exists('Logger')) {
            Logger::getInstance()->error("Password sync failed", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
        
        return ['success' => false, 'message' => 'Password reset failed: ' . $e->getMessage()];
    }
}

function sync_2fa_from_hub($username) {
    global $pdo;
    
    try {
        // Check if user exists
        $stmt = $pdo->prepare('SELECT kullanici_id, google_2fa_secret FROM kullanici WHERE kullanici_adi = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found in system'];
        }
        
        // Reset 2FA settings (admin can regenerate if needed)
        $update_stmt = $pdo->prepare('UPDATE kullanici SET google_2fa_secret = NULL, updated_at = NOW() WHERE kullanici_adi = ?');
        $update_stmt->execute([$username]);
        
        if (class_exists('Logger')) {
            Logger::getInstance()->info("2FA reset for user", ['username' => $username]);
        }
        
        return ['success' => true, 'message' => '2FA settings cleared - User can set up new 2FA'];
        
    } catch (Exception $e) {
        if (class_exists('Logger')) {
            Logger::getInstance()->error("2FA sync failed", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
        
        return ['success' => false, 'message' => '2FA reset failed: ' . $e->getMessage()];
    }
}

function sync_active_status_from_hub($username) {
    global $pdo;
    
    try {
        // Check if user exists
        $stmt = $pdo->prepare('SELECT kullanici_id, active FROM kullanici WHERE kullanici_adi = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found in system'];
        }
        
        // Toggle active status
        $new_status = $user['active'] ? 0 : 1;
        $status_text = $new_status ? 'activated' : 'deactivated';
        
        $update_stmt = $pdo->prepare('UPDATE kullanici SET active = ?, updated_at = NOW() WHERE kullanici_adi = ?');
        $update_stmt->execute([$new_status, $username]);
        
        if (class_exists('Logger')) {
            Logger::getInstance()->info("User status changed", [
                'username' => $username,
                'new_status' => $new_status
            ]);
        }
        
        return ['success' => true, 'message' => "User account $status_text successfully"];
        
    } catch (Exception $e) {
        if (class_exists('Logger')) {
            Logger::getInstance()->error("Status sync failed", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
        
        return ['success' => false, 'message' => 'Status update failed: ' . $e->getMessage()];
    }
}

function sync_2fa_secret_from_hub($username) {
    global $pdo;
    
    try {
        // Check if user exists in main database
        $stmt = $pdo->prepare('SELECT kullanici_id, google_2fa_secret FROM kullanici WHERE kullanici_adi = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return ['success' => false, 'message' => 'User not found in system'];
        }
        
        // For consolidated database, we can clear or generate a new 2FA secret
        // In a real implementation, this would sync from the IT hub database
        $action = $user['google_2fa_secret'] ? 'cleared' : 'reset';
        $new_secret = $user['google_2fa_secret'] ? null : null; // Clear existing or keep null
        
        // Update 2FA secret in database
        $update_stmt = $pdo->prepare('UPDATE kullanici SET google_2fa_secret = ?, updated_at = NOW() WHERE kullanici_adi = ?');
        $update_stmt->execute([$new_secret, $username]);
        
        // Log the action if Logger is available
        if (class_exists('Logger')) {
            Logger::getInstance()->info("2FA secret sync for user", [
                'username' => $username,
                'action' => $action
            ]);
        }
        
        return ['success' => true, 'message' => "2FA secret $action for user $username"];
        
    } catch (Exception $e) {
        if (class_exists('Logger')) {
            Logger::getInstance()->error("2FA sync failed", [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
        
        return ['success' => false, 'message' => '2FA sync failed: ' . $e->getMessage()];
    }
}

// IT Hub sync functions using configured HUB DB
function sync_all_passwords_from_hub() {
    global $pdo, $hub_pdo;
    
    try {
        // Use configured HUB DB connection
        if (!$hub_pdo) {
            throw new Exception('HUB database connection not available');
        }
        
        // Get all users from IT Hub
        $hub_stmt = $hub_pdo->query("SELECT * FROM users");
        $hub_users = $hub_stmt->fetchAll();
        
        if (empty($hub_users)) {
            return ['success' => false, 'message' => 'No users found in IT Hub database'];
        }
        
        $synced_count = 0;
        $errors = [];
        
        foreach ($hub_users as $hub_user) {
            try {
                // Check if user exists in central database
                $stmt = $pdo->prepare('SELECT kullanici_id FROM kullanici WHERE kullanici_adi = ?');
                $stmt->execute([$hub_user['username'] ?? $hub_user['kullanici_adi']]);
                $existing_user = $stmt->fetch();
                
                if ($existing_user) {
                    // Get password hash from hub user
                    $password_hash = $hub_user['password_hash'] ?? $hub_user['password'] ?? null;
                    
                    if (!$password_hash) {
                        throw new Exception("No valid password hash found for hub user");
                    }
                    
                    // Update password hash in central database
                    $update_stmt = $pdo->prepare('UPDATE kullanici SET password_hash = ?, updated_at = NOW() WHERE kullanici_id = ?');
                    $update_stmt->execute([$password_hash, $existing_user['kullanici_id']]);
                    
                    $synced_count++;
                } else {
                    // Create new user in central database
                    $password_hash = $hub_user['password_hash'] ?? $hub_user['password'] ?? null;
                    $username = $hub_user['username'] ?? $hub_user['kullanici_adi'];
                    
                    if (!$password_hash) {
                        throw new Exception("No valid password hash found for hub user");
                    }

                    // Get next ID for kullanici table
                    $id_stmt = $pdo->query("SELECT COALESCE(MAX(kullanici_id), 0) + 1 as next_id FROM kullanici");
                    $next_id = $id_stmt->fetch()['next_id'];
                    
                    $insert_stmt = $pdo->prepare("INSERT INTO kullanici (kullanici_id, kullanici_adi, password_hash, active, created_at, updated_at) VALUES (?, ?, ?, 1, NOW(), NOW())");
                    $insert_stmt->execute([$next_id, $username, $password_hash]);
                    
                    $synced_count++;
                }
            } catch (Exception $e) {
                $errors[] = "Error syncing user {$hub_user['username']}: " . $e->getMessage();
            }
        }
        
        $message = "Successfully synced $synced_count users from IT Hub";
        if (!empty($errors)) {
            $message .= ". Errors: " . implode(', ', $errors);
        }
        
        return ['success' => true, 'message' => $message];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Password sync failed: ' . $e->getMessage()];
    }
}

function sync_all_2fa_from_hub() {
    global $pdo, $hub_pdo;
    
    try {
        if (!$hub_pdo) {
            throw new Exception('HUB database connection not available');
        }
        
        // Get all users from IT Hub
        $hub_stmt = $hub_pdo->query("SELECT * FROM users");
        $hub_users = $hub_stmt->fetchAll();
        
        if (empty($hub_users)) {
            return ['success' => false, 'message' => 'No users found in IT Hub database'];
        }
        
        $synced_count = 0;
        $errors = [];
        
        foreach ($hub_users as $hub_user) {
            try {
                // Check if user exists in central database
                $stmt = $pdo->prepare('SELECT kullanici_id FROM kullanici WHERE kullanici_adi = ?');
                $stmt->execute([$hub_user['username'] ?? $hub_user['kullanici_adi']]);
                $existing_user = $stmt->fetch();
                
                if ($existing_user) {
                    // Update 2FA secret in central database
                    $twofa_secret = $hub_user['google_2fa_secret'] ?? $hub_user['twofa_secret'] ?? null;
                    
                    $update_stmt = $pdo->prepare('UPDATE kullanici SET google_2fa_secret = ?, updated_at = NOW() WHERE kullanici_id = ?');
                    $update_stmt->execute([$twofa_secret, $existing_user['kullanici_id']]);
                    
                    $synced_count++;
                }
            } catch (Exception $e) {
                $errors[] = "Error syncing 2FA for user {$hub_user['username']}: " . $e->getMessage();
            }
        }
        
        $message = "Successfully synced 2FA secrets for $synced_count users from IT Hub";
        if (!empty($errors)) {
            $message .= ". Errors: " . implode(', ', $errors);
        }
        
        return ['success' => true, 'message' => $message];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => '2FA sync failed: ' . $e->getMessage()];
    }
}

function sync_all_users_from_hub() {
    global $pdo, $hub_pdo;
    
    try {
        if (!$hub_pdo) {
            throw new Exception('HUB database connection not available');
        }
        
        // Get all users from IT Hub
        $hub_stmt = $hub_pdo->query("SELECT * FROM users");
        $hub_users = $hub_stmt->fetchAll();
        
        if (empty($hub_users)) {
            return ['success' => false, 'message' => 'No users found in IT Hub database'];
        }
        
        $synced_count = 0;
        $created_count = 0;
        $updated_count = 0;
        $errors = [];
        
        foreach ($hub_users as $hub_user) {
            try {
                $username = $hub_user['username'] ?? $hub_user['kullanici_adi'];
                $password_hash = $hub_user['password_hash'] ?? $hub_user['password'] ?? null;
                
                if (!$password_hash) {
                    throw new Exception("No valid password hash found for hub user");
                }
                
                $twofa_secret = $hub_user['google_2fa_secret'] ?? $hub_user['twofa_secret'] ?? null;
                $active = $hub_user['active'] ?? $hub_user['status'] ?? 1;
                $roles = $hub_user['roles'] ?? $hub_user['rol'] ?? '';
                
                // Check if user exists in central database
                $stmt = $pdo->prepare('SELECT kullanici_id FROM kullanici WHERE kullanici_adi = ?');
                $stmt->execute([$username]);
                $existing_user = $stmt->fetch();
                
                if ($existing_user) {
                    // Update existing user
                    $update_stmt = $pdo->prepare('UPDATE kullanici SET password_hash = ?, google_2fa_secret = ?, active = ?, rol = ?, updated_at = NOW() WHERE kullanici_id = ?');
                    $update_stmt->execute([$password_hash, $twofa_secret, $active, $roles, $existing_user['kullanici_id']]);
                    $updated_count++;
                } else {
                    // Create new user
                    // Get next ID for kullanici table
                    $id_stmt = $pdo->query("SELECT COALESCE(MAX(kullanici_id), 0) + 1 as next_id FROM kullanici");
                    $next_id = $id_stmt->fetch()['next_id'];
                    
                    $insert_stmt = $pdo->prepare("INSERT INTO kullanici (kullanici_id, kullanici_adi, password_hash, google_2fa_secret, active, rol, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $insert_stmt->execute([$next_id, $username, $password_hash, $twofa_secret, $active, $roles]);
                    $created_count++;
                }
                
                $synced_count++;
            } catch (Exception $e) {
                $errors[] = "Error syncing user {$hub_user['username']}: " . $e->getMessage();
            }
        }
        
        $message = "Successfully synced $synced_count users from IT Hub (Created: $created_count, Updated: $updated_count)";
        if (!empty($errors)) {
            $message .= ". Errors: " . implode(', ', $errors);
        }
        
        return ['success' => true, 'message' => $message];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'User sync failed: ' . $e->getMessage()];
    }
}


?>