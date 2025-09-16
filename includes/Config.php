<?php
/**
 * Production-Ready Configuration Manager
 * Handles environment variables, validation, and secure configuration loading
 */

class Config {
    private static $instance = null;
    private $config = [];
    private $validated = false;
    private $errors = [];
    
    private function __construct() {
        $this->loadEnvironmentVariables();
        $this->setDefaults();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Load environment variables from .env file or system environment
     */
    private function loadEnvironmentVariables() {
        // Auto-detect environment based on server and file presence
        $this->autoDetectEnvironment();
        
        // Try to load from .env file first - check multiple possible locations
        $envFile = $this->findEnvFile();
        if ($envFile) {
            $this->loadDotEnv($envFile);
        }
        
        // Load environment-specific config based on detected environment
        if ($this->config['APP_ENV'] === 'development') {
            $devConfigFile = $this->findConfigFile('config.env.development');
            if ($devConfigFile) {
                $this->loadDotEnv($devConfigFile);
            }
        } else {
            $prodConfigFile = $this->findConfigFile('config.env.production');
            if ($prodConfigFile) {
                $this->loadDotEnv($prodConfigFile);
            }
        }
        
        // Fallback: If no database configuration was loaded, try to create a basic one
        if (empty($this->config['DB_NAME']) && $this->config['APP_ENV'] === 'production') {
            // Try to load from the production config file directly
            $fallbackConfig = __DIR__ . '/../../private/erp-hr/config.env.production';
            if (file_exists($fallbackConfig) && is_readable($fallbackConfig)) {
                $this->loadDotEnv($fallbackConfig);
            }
        }
        
        // Override with system environment variables
        foreach ($_ENV as $key => $value) {
            $this->config[$key] = $value;
        }
        
        // Also check $_SERVER for environment variables
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'APP_') === 0 || 
                strpos($key, 'DB_') === 0 || 
                strpos($key, 'AUTH_') === 0 || 
                strpos($key, 'HUB_') === 0 ||
                strpos($key, 'SESSION_') === 0 ||
                strpos($key, 'LOG_') === 0 ||
                strpos($key, 'DEVELOPMENT_') === 0 ||
                strpos($key, 'DEV_') === 0) {
                $this->config[$key] = $value;
            }
        }
    }
    
    /**
     * Find the .env file in various possible locations
     */
    private function findEnvFile() {
        $possiblePaths = [
            // Standard location relative to includes directory
            __DIR__ . '/../.env',
            // Production structure: private/erp-hr/.env
            __DIR__ . '/../../private/erp-hr/.env',
            // Alternative production structure: private/.env
            __DIR__ . '/../../private/.env',
            // Root level .env
            __DIR__ . '/../../../.env',
            // System root .env (fallback)
            '/.env',
            // Absolute path for production (based on known structure)
            '/home/pi9ns0tmjtto/private/erp-hr/.env'
        ];
        
        foreach ($possiblePaths as $path) {
            if (file_exists($path) && is_readable($path)) {
                return $path;
            }
        }
        
        return null;
    }
    
    /**
     * Find config files in various possible locations
     */
    private function findConfigFile($filename) {
        $possiblePaths = [
            // Standard location relative to includes directory
            __DIR__ . '/../' . $filename,
            // Production structure: private/erp-hr/
            __DIR__ . '/../../private/erp-hr/' . $filename,
            // Alternative production structure: private/
            __DIR__ . '/../../private/' . $filename,
            // Root level config
            __DIR__ . '/../../../' . $filename,
            // System root config (fallback)
            '/' . $filename,
            // Absolute path for production (based on known structure)
            '/home/pi9ns0tmjtto/private/erp-hr/' . $filename
        ];
        
        foreach ($possiblePaths as $path) {
            if (file_exists($path) && is_readable($path)) {
                return $path;
            }
        }
        
        return null;
    }
    
    /**
     * Auto-detect environment based on server characteristics
     */
    private function autoDetectEnvironment() {
        // Default to production for security
        $this->config['APP_ENV'] = 'production';
        $this->config['APP_DEBUG'] = 'false';
        $this->config['DEVELOPMENT_MODE'] = 'false';
        
        // Check if we're in development environment
        $isDevelopment = false;
        
        // Check server name/host
        if (isset($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
            if (in_array($host, ['localhost', '127.0.0.1', 'localhost:8000', '127.0.0.1:8000'])) {
                $isDevelopment = true;
            }
        }
        
        // Check if we're running on localhost
        if (isset($_SERVER['SERVER_ADDR']) && in_array($_SERVER['SERVER_ADDR'], ['127.0.0.1', '::1'])) {
            $isDevelopment = true;
        }
        
        // Check if development config file exists and we're on localhost
        if ($isDevelopment && file_exists(__DIR__ . '/../config.env.development')) {
            $this->config['APP_ENV'] = 'development';
            $this->config['APP_DEBUG'] = 'true';
            $this->config['DEVELOPMENT_MODE'] = 'true';
        }
        
        // Force production mode for specific production domains
        if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'erp.it-YUNUSERPHR.com') !== false) {
            $this->config['APP_ENV'] = 'production';
            $this->config['APP_DEBUG'] = 'false';
            $this->config['DEVELOPMENT_MODE'] = 'false';
        }
    }
    
    /**
     * Parse .env file manually (simple implementation)
     */
    private function loadDotEnv($file) {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        $loadedKeys = [];
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) continue; // Skip comments
            
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                
                // Remove quotes if present
                if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                    (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                    $value = substr($value, 1, -1);
                }
                
                $this->config[$key] = $value;
                $loadedKeys[] = $key;
            }
        }
    }
    
    /**
     * Set default values for configuration
     */
    private function setDefaults() {
        $defaults = [
            // Environment
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_NAME' => 'YUNUS ERP HR System',
            'APP_TIMEZONE' => 'Europe/Istanbul',
            'DEVELOPMENT_MODE' => 'false',
            
            // Database defaults
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_CHARSET' => 'utf8mb4',
            
            // Security defaults
            'SESSION_LIFETIME' => '7200',
            'SESSION_SECURE' => 'true',
            'SESSION_HTTPONLY' => 'true',
            'SESSION_SAMESITE' => 'Strict',
            'SESSION_COOKIE_NAME' => 'YUNUS_ERP_HR_session',
            'PASSWORD_MIN_LENGTH' => '8',
            'RATE_LIMIT_ENABLED' => 'true',
            'RATE_LIMIT_MAX_ATTEMPTS' => '5',
            'RATE_LIMIT_WINDOW' => '900',
            
            // File upload defaults
            'UPLOAD_MAX_SIZE' => '10485760', // 10MB
            'UPLOAD_ALLOWED_TYPES' => 'pdf,doc,docx,jpg,jpeg,png,gif',
            
            // Logging defaults
            'LOG_LEVEL' => 'warning',
            'LOG_MAX_FILES' => '30',
            'LOG_MAX_SIZE' => '10485760',
            'ERROR_REPORTING' => 'false',
            'DISPLAY_ERRORS' => 'false',
            
            // SSL defaults
            'SSL_REQUIRED' => 'true',
            'SSL_REDIRECT' => 'true',
            'HSTS_ENABLED' => 'true',
            'HSTS_MAX_AGE' => '31536000'
        ];
        
        foreach ($defaults as $key => $value) {
            if (!isset($this->config[$key])) {
                $this->config[$key] = $value;
            }
        }
    }
    
    /**
     * Get configuration value with type casting
     */
    public function get($key, $default = null) {
        return isset($this->config[$key]) ? $this->config[$key] : $default;
    }
    
    /**
     * Get configuration value as boolean
     */
    public function getBool($key, $default = false) {
        $value = $this->get($key, $default);
        if (is_bool($value)) return $value;
        return in_array(strtolower($value), ['true', '1', 'yes', 'on']);
    }
    
    /**
     * Get configuration value as integer
     */
    public function getInt($key, $default = 0) {
        return (int) $this->get($key, $default);
    }
    
    /**
     * Get configuration value as array (comma-separated)
     */
    public function getArray($key, $default = []) {
        $value = $this->get($key);
        if ($value === null) return $default;
        return array_map('trim', explode(',', $value));
    }
    
    /**
     * Validate configuration for production requirements
     */
    public function validate() {
        $this->errors = [];
        
        // Required configuration keys (production only)
        if ($this->get('APP_ENV') === 'production') {
            $required = [
                'DB_NAME', 'DB_USER',
                'HUB_DB_NAME', 'HUB_DB_USER'
            ];
            
            // Only require AUTH_DB keys if AUTH_DB is actually configured
            $authDbHost = $this->get('AUTH_DB_HOST');
            $authDbName = $this->get('AUTH_DB_NAME');
            $authDbUser = $this->get('AUTH_DB_USER');
            
            if (!empty($authDbHost) || !empty($authDbName) || !empty($authDbUser)) {
                $required[] = 'AUTH_DB_NAME';
                $required[] = 'AUTH_DB_USER';
            }
            
            foreach ($required as $key) {
                if (empty($this->get($key))) {
                    $this->errors[] = "Required configuration key '$key' is missing or empty";
                }
            }
        }
        
        // Password validation - allow empty passwords in development
        // Only require passwords for databases that are actually configured
        $passwordKeys = ['DB_PASS', 'HUB_DB_PASS'];
        
        // Check if AUTH_DB is configured before requiring its password
        if ($this->get('APP_ENV') === 'production') {
            $authDbHost = $this->get('AUTH_DB_HOST');
            $authDbName = $this->get('AUTH_DB_NAME');
            $authDbUser = $this->get('AUTH_DB_USER');
            
            // Only require AUTH_DB_PASS if AUTH_DB is actually configured
            if (!empty($authDbHost) || !empty($authDbName) || !empty($authDbUser)) {
                $passwordKeys[] = 'AUTH_DB_PASS';
            }
        }
        
        foreach ($passwordKeys as $key) {
            if ($this->get('APP_ENV') === 'production' && empty($this->get($key))) {
                $this->errors[] = "Required configuration key '$key' is missing or empty in production";
            }
        }
        
        // Security validation
        if ($this->getBool('APP_DEBUG') && $this->get('APP_ENV') === 'production') {
            $this->errors[] = "APP_DEBUG should be false in production environment";
        }
        
        if (strlen($this->get('APP_KEY', '')) < 32) {
            $this->errors[] = "APP_KEY must be at least 32 characters long";
        }
        
        if (strlen($this->get('SESSION_SECRET', '')) < 32) {
            $this->errors[] = "SESSION_SECRET must be at least 32 characters long";
        }
        
        // Database validation
        if (!in_array($this->get('DB_CHARSET'), ['utf8', 'utf8mb4'])) {
            $this->errors[] = "DB_CHARSET should be utf8 or utf8mb4";
        }
        
        // File upload validation
        $maxSize = $this->getInt('UPLOAD_MAX_SIZE');
        if ($maxSize > 52428800) { // 50MB
            $this->errors[] = "UPLOAD_MAX_SIZE should not exceed 50MB for security";
        }
        
        // SSL validation for production
        if ($this->get('APP_ENV') === 'production') {
            if (!$this->getBool('SSL_REQUIRED')) {
                $this->errors[] = "SSL_REQUIRED should be true in production";
            }
            
            if ($this->getBool('ERROR_REPORTING') || $this->getBool('DISPLAY_ERRORS')) {
                $this->errors[] = "Error reporting should be disabled in production";
            }
        }
        
        $this->validated = true;
        return empty($this->errors);
    }
    
    /**
     * Get validation errors
     */
    public function getValidationErrors() {
        return $this->errors;
    }
    
    /**
     * Check if configuration is valid
     */
    public function isValid() {
        if (!$this->validated) {
            $this->validate();
        }
        return empty($this->errors);
    }
    
    /**
     * Get database configuration array
     */
    public function getDatabaseConfig($type = 'main') {
        $prefix = $type === 'auth' ? 'AUTH_DB_' : ($type === 'hub' ? 'HUB_DB_' : 'DB_');
        
        $config = [
            'host' => $this->get($prefix . 'HOST'),
            'port' => $this->getInt($prefix . 'PORT'),
            'dbname' => $this->get($prefix . 'NAME'),
            'username' => $this->get($prefix . 'USER'),
            'password' => $this->get($prefix . 'PASS'),
            'charset' => $this->get($prefix . 'CHARSET', $this->get('DB_CHARSET'))
        ];
        
        // Add socket if specified
        $socket = $this->get($prefix . 'SOCKET', $this->get('DB_SOCKET'));
        if ($socket) {
            $config['unix_socket'] = $socket;
        }
        
        return $config;
    }
    
    /**
     * Build DSN string for PDO
     */
    public function buildDSN($type = 'main') {
        $config = $this->getDatabaseConfig($type);
        
        // Use socket if available, otherwise use host/port
        if (isset($config['unix_socket']) && file_exists($config['unix_socket'])) {
            $dsn = "mysql:unix_socket={$config['unix_socket']};dbname={$config['dbname']};charset={$config['charset']}";
        } else {
            $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
            
            if (isset($config['port'])) {
                $dsn .= ";port={$config['port']}";
            } else {
                $dsn .= ";port=3306";
            }
        }
        
        return $dsn;
    }
    
    /**
     * Get application root path
     */
    public function getAppPath() {
        // In production, the app path might be different from the config file location
        if ($this->get('APP_ENV') === 'production') {
            // Check if we're in the expected production structure
            $currentPath = __DIR__;
            if (strpos($currentPath, 'public_html') !== false) {
                // We're in public_html, return the current directory's parent
                return dirname($currentPath);
            } else {
                // Fallback to standard path
                return dirname(__DIR__);
            }
        }
        
        // Development mode - standard path
        return dirname(__DIR__);
    }
    
    /**
     * Get public path
     */
    public function getPublicPath() {
        return $this->getAppPath() . '/public';
    }
    
    /**
     * Get storage path
     */
    public function getStoragePath() {
        return $this->get('DOCUMENTS_PATH', $this->getAppPath() . '/storage');
    }
    
    /**
     * Get upload path
     */
    public function getUploadPath() {
        return $this->get('UPLOAD_STORAGE_PATH', $this->getAppPath() . '/uploads');
    }
    
    /**
     * Get log path
     */
    public function getLogPath() {
        return $this->get('LOG_PATH', $this->getAppPath() . '/logs');
    }
    
    /**
     * Get authentication URL based on environment
     */
    public function getAuthUrl($redirectUrl = null) {
        $authMode = $this->get('AUTH_MODE', 'production');
        
        if ($authMode === 'development' || $this->getBool('DEVELOPMENT_MODE', false)) {
            $baseUrl = $this->get('AUTH_DEV_LOGIN_URL', 'dev_login.php');
        } else {
            $baseUrl = $this->get('AUTH_PROD_LOGIN_URL', 'https://it-YUNUSERPHR.com/auth');
        }
        
        if ($redirectUrl) {
            $redirectParam = $this->get('AUTH_REDIRECT_PARAM', 'redirect');
            $separator = strpos($baseUrl, '?') !== false ? '&' : '?';
            $baseUrl .= $separator . $redirectParam . '=' . urlencode($redirectUrl);
        }
        
        return $baseUrl;
    }
    
    /**
     * Get authentication URL with additional parameters
     */
    public function getAuthUrlWithParams($params = []) {
        $baseUrl = $this->getAuthUrl();
        $authMode = $this->get('AUTH_MODE', 'production');
        
        // Add default parameters for production
        if ($authMode === 'production' || !$this->getBool('DEVELOPMENT_MODE', false)) {
            $params['app'] = $this->get('AUTH_APP_NAME', 'erp-hr');
            $params['timestamp'] = time();
        }
        
        if (!empty($params)) {
            $separator = strpos($baseUrl, '?') !== false ? '&' : '?';
            $baseUrl .= $separator . http_build_query($params);
        }
        
        return $baseUrl;
    }
    
    /**
     * Get asset URL base path for proper asset linking
     */
    public function getAssetUrl($path = '') {
        $appUrl = rtrim($this->get('APP_URL', ''), '/');
        $assetPath = $path ? '/' . ltrim($path, '/') : '';
        return $appUrl . '/assets' . $assetPath;
    }
    
    /**
     * Get base URL for the application
     */
    public function getBaseUrl() {
        return rtrim($this->get('APP_URL', ''), '/');
    }
    
    /**
     * Export configuration for debugging (without sensitive data)
     */
    public function toArray($includeSensitive = false) {
        $config = $this->config;
        
        if (!$includeSensitive) {
            $sensitiveKeys = ['PASS', 'PASSWORD', 'SECRET', 'KEY', 'TOKEN'];
            foreach ($config as $key => $value) {
                foreach ($sensitiveKeys as $sensitive) {
                    if (strpos($key, $sensitive) !== false) {
                        $config[$key] = '***HIDDEN***';
                        break;
                    }
                }
            }
        }
        
        return $config;
    }

    /**
     * Debug configuration loading process
     * Useful for troubleshooting in production
     */
    public function debugConfigLoading() {
        if (!$this->getBool('APP_DEBUG', false)) {
            return "Debug mode is disabled";
        }
        
        $debug = [];
        $debug[] = "Current directory: " . __DIR__;
        $debug[] = "App path: " . $this->getAppPath();
        $debug[] = "Environment: " . $this->get('APP_ENV', 'unknown');
        
        // Check .env file locations
        $envFile = $this->findEnvFile();
        $debug[] = "Found .env: " . ($envFile ?: 'none');
        
        // Check config file locations
        $devConfig = $this->findConfigFile('config.env.development');
        $prodConfig = $this->findConfigFile('config.env.production');
        $debug[] = "Found dev config: " . ($devConfig ?: 'none');
        $debug[] = "Found prod config: " . ($prodConfig ?: 'none');
        
        return implode("\n", $debug);
    }
}