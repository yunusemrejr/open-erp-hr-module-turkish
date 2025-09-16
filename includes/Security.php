<?php
/**
 * Production-Ready Security Manager
 * Handles CSRF protection, input validation, session security, and rate limiting
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';

class Security {
    private static $instance = null;
    private $config;
    private $logger;
    private $csrfTokens = [];
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        
        // Initialize security headers
        $this->setSecurityHeaders();
        
        // Initialize session security
        $this->initializeSession();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Set security headers for production
     */
    private function setSecurityHeaders() {
        if (headers_sent()) {
            return;
        }
        
        // Content Security Policy (allow required CDNs)
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; img-src 'self' data:; font-src 'self' data: https://cdnjs.cloudflare.com; connect-src 'self'");
        
        // Security headers
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        
        // HSTS for HTTPS
        if ($this->config->getBool('HSTS_ENABLED') && isset($_SERVER['HTTPS'])) {
            $maxAge = $this->config->getInt('HSTS_MAX_AGE', 31536000);
            header("Strict-Transport-Security: max-age={$maxAge}; includeSubDomains; preload");
        }
        
        // Remove server information
        header_remove('X-Powered-By');
        header_remove('Server');
    }
    
    /**
     * Initialize secure session configuration
     */
    private function initializeSession() {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        
        // Configure session settings
        ini_set('session.cookie_httponly', $this->config->getBool('SESSION_HTTPONLY', true) ? 1 : 0);
        ini_set('session.cookie_secure', $this->config->getBool('SESSION_SECURE', true) ? 1 : 0);
        ini_set('session.cookie_samesite', $this->config->get('SESSION_SAMESITE', 'Strict'));
        ini_set('session.use_strict_mode', 1);
        ini_set('session.gc_maxlifetime', $this->config->getInt('SESSION_LIFETIME', 7200));
        
        $cookieName = $this->config->get('SESSION_COOKIE_NAME', 'YUNUS_ERP_HR_session');
        session_name($cookieName);
        
        // Start session
        session_start();
        
        // Regenerate session ID periodically
        $this->regenerateSessionId();
    }
    
    /**
     * Regenerate session ID for security
     */
    private function regenerateSessionId() {
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        }
        
        // Regenerate every 30 minutes
        if (time() - $_SESSION['last_regeneration'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
    
    /**
     * Generate CSRF token
     */
    public function generateCSRFToken($action = 'default') {
        if (!isset($_SESSION['csrf_tokens'])) {
            $_SESSION['csrf_tokens'] = [];
        }
        
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_tokens'][$action] = [
            'token' => $token,
            'expires' => time() + 3600 // 1 hour expiration
        ];
        
        // Clean up expired tokens
        $this->cleanupCSRFTokens();
        
        return $token;
    }
    
    /**
     * Validate CSRF token
     */
    public function validateCSRFToken($token, $action = 'default') {
        if (!isset($_SESSION['csrf_tokens'][$action])) {
            $this->logger->warning('CSRF token validation failed - no token found', [
                'action' => $action,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
            return false;
        }
        
        $storedToken = $_SESSION['csrf_tokens'][$action];
        
        // Check expiration
        if (time() > $storedToken['expires']) {
            unset($_SESSION['csrf_tokens'][$action]);
            $this->logger->warning('CSRF token validation failed - token expired', [
                'action' => $action,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
            return false;
        }
        
        // Validate token
        if (!hash_equals($storedToken['token'], $token)) {
            $this->logger->warning('CSRF token validation failed - token mismatch', [
                'action' => $action,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
            return false;
        }
        
        // Token is valid, remove it (one-time use)
        unset($_SESSION['csrf_tokens'][$action]);
        return true;
    }
    
    /**
     * Clean up expired CSRF tokens
     */
    private function cleanupCSRFTokens() {
        if (!isset($_SESSION['csrf_tokens'])) {
            return;
        }
        
        $currentTime = time();
        foreach ($_SESSION['csrf_tokens'] as $action => $tokenData) {
            if ($currentTime > $tokenData['expires']) {
                unset($_SESSION['csrf_tokens'][$action]);
            }
        }
    }
    
    /**
     * Rate limiting implementation
     */
    public function checkRateLimit($identifier = null, $maxAttempts = null, $window = null) {
        if (!$this->config->getBool('RATE_LIMIT_ENABLED', true)) {
            return true;
        }
        
        $identifier = $identifier ?: $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $maxAttempts = $maxAttempts ?: $this->config->getInt('RATE_LIMIT_MAX_ATTEMPTS', 5);
        $window = $window ?: $this->config->getInt('RATE_LIMIT_WINDOW', 900); // 15 minutes
        
        $key = 'rate_limit_' . md5($identifier);
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = [
                'attempts' => 0,
                'reset_time' => time() + $window
            ];
        }
        
        $data = $_SESSION[$key];
        
        // Reset if window has passed
        if (time() > $data['reset_time']) {
            $_SESSION[$key] = [
                'attempts' => 0,
                'reset_time' => time() + $window
            ];
            $data = $_SESSION[$key];
        }
        
        // Check if limit exceeded
        if ($data['attempts'] >= $maxAttempts) {
            $this->logger->warning('Rate limit exceeded', [
                'identifier' => $identifier,
                'attempts' => $data['attempts'],
                'max_attempts' => $maxAttempts
            ]);
            return false;
        }
        
        return true;
    }

    /**
     * Enforce a minimum interval between identical actions (e.g., form submits)
     * Returns true if allowed (interval satisfied), false if too frequent
     */
    public function enforceActionInterval(string $actionKey, int $intervalSeconds = 1): bool {
        $key = 'last_action_ts_' . md5($actionKey);
        $now = time();
        if (!empty($_SESSION[$key]) && ($now - (int)$_SESSION[$key]) < $intervalSeconds) {
            return false;
        }
        $_SESSION[$key] = $now;
        return true;
    }
    
    /**
     * Record rate limit attempt
     */
    public function recordRateLimit($identifier = null) {
        if (!$this->config->getBool('RATE_LIMIT_ENABLED', true)) {
            return;
        }
        
        $identifier = $identifier ?: $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = 'rate_limit_' . md5($identifier);
        
        if (!isset($_SESSION[$key])) {
            $window = $this->config->getInt('RATE_LIMIT_WINDOW', 900);
            $_SESSION[$key] = [
                'attempts' => 0,
                'reset_time' => time() + $window
            ];
        }
        
        $_SESSION[$key]['attempts']++;
    }
    
    /**
     * Sanitize input data
     */
    public function sanitizeInput($input, $type = 'string') {
        if (is_array($input)) {
            $sanitized = [];
            foreach ($input as $key => $value) {
                $sanitized[$this->sanitizeInput($key, 'string')] = $this->sanitizeInput($value, $type);
            }
            return $sanitized;
        }
        
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_SANITIZE_EMAIL);
            
            case 'url':
                return filter_var($input, FILTER_SANITIZE_URL);
            
            case 'int':
                return filter_var($input, FILTER_SANITIZE_NUMBER_INT);
            
            case 'float':
                return filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            
            case 'html':
                return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            
            case 'sql':
                // For SQL, we should use prepared statements instead
                return addslashes($input);
            
            case 'filename':
                // Safe filename
                $input = preg_replace('/[^a-zA-Z0-9._-]/', '', $input);
                return substr($input, 0, 255);
            
            case 'string':
            default:
                // Remove null bytes and control characters
                $input = str_replace(chr(0), '', $input);
                $input = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input);
                return trim($input);
        }
    }
    
    /**
     * Validate input data
     */
    public function validateInput($input, $rules) {
        $errors = [];
        
        foreach ($rules as $field => $fieldRules) {
            $value = $input[$field] ?? null;
            
            foreach ($fieldRules as $rule => $ruleValue) {
                switch ($rule) {
                    case 'required':
                        if ($ruleValue && empty($value)) {
                            $errors[$field][] = "Field {$field} is required";
                        }
                        break;
                    
                    case 'min_length':
                        if (strlen($value) < $ruleValue) {
                            $errors[$field][] = "Field {$field} must be at least {$ruleValue} characters";
                        }
                        break;
                    
                    case 'max_length':
                        if (strlen($value) > $ruleValue) {
                            $errors[$field][] = "Field {$field} must not exceed {$ruleValue} characters";
                        }
                        break;
                    
                    case 'email':
                        if ($ruleValue && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $errors[$field][] = "Field {$field} must be a valid email address";
                        }
                        break;
                    
                    case 'numeric':
                        if ($ruleValue && !is_numeric($value)) {
                            $errors[$field][] = "Field {$field} must be numeric";
                        }
                        break;
                    
                    case 'regex':
                        if (!preg_match($ruleValue, $value)) {
                            $errors[$field][] = "Field {$field} format is invalid";
                        }
                        break;
                }
            }
        }
        
        return empty($errors) ? true : $errors;
    }
    
    /**
     * Check if file upload is safe
     */
    public function validateFileUpload($file) {
        $errors = [];
        
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'No file uploaded or upload error';
            return $errors;
        }
        
        // Check file size
        $maxSize = $this->config->getInt('UPLOAD_MAX_SIZE', 10485760); // 10MB
        if ($file['size'] > $maxSize) {
            $errors[] = 'File size exceeds maximum allowed size';
        }
        
        // Check file type
        $allowedTypes = $this->config->getArray('UPLOAD_ALLOWED_TYPES', ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']);
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($extension, $allowedTypes)) {
            $errors[] = 'File type not allowed';
        }
        
        // Check MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowedMimes = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif'
        ];
        
        if (!in_array($mimeType, $allowedMimes)) {
            $errors[] = 'Invalid file type detected';
        }
        
        return empty($errors) ? true : $errors;
    }
    
    /**
     * Generate secure random password
     */
    public function generateSecurePassword($length = 12) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $password = '';
        
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        
        return $password;
    }
    
    /**
     * Hash password securely
     */
    public function hashPassword($password) {
        $algorithm = $this->config->get('PASSWORD_HASH_ALGO', 'PASSWORD_ARGON2ID');
        
        switch ($algorithm) {
            case 'PASSWORD_ARGON2ID':
                return password_hash($password, PASSWORD_ARGON2ID);
            case 'PASSWORD_ARGON2I':
                return password_hash($password, PASSWORD_ARGON2I);
            default:
                return password_hash($password, PASSWORD_DEFAULT);
        }
    }
    
    /**
     * Verify password
     */
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    /**
     * Check password strength
     */
    public function checkPasswordStrength($password) {
        $errors = [];
        $minLength = $this->config->getInt('PASSWORD_MIN_LENGTH', 8);
        
        if (strlen($password) < $minLength) {
            $errors[] = "Password must be at least {$minLength} characters long";
        }
        
        if ($this->config->getBool('PASSWORD_REQUIRE_UPPERCASE', true) && !preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter';
        }
        
        if ($this->config->getBool('PASSWORD_REQUIRE_NUMBERS', true) && !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number';
        }
        
        if ($this->config->getBool('PASSWORD_REQUIRE_SPECIAL', true) && !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character';
        }
        
        return empty($errors) ? true : $errors;
    }
    
    /**
     * Log security event
     */
    public function logSecurityEvent($event, $details = []) {
        $this->logger->warning("Security Event: {$event}", array_merge([
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'timestamp' => date('Y-m-d H:i:s')
        ], $details));
    }
    
    /**
     * Force HTTPS redirect
     */
    public function enforceHTTPS() {
        if ($this->config->getBool('SSL_REQUIRED') && !isset($_SERVER['HTTPS'])) {
            $redirectURL = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
            header("Location: {$redirectURL}", true, 301);
            exit;
        }
    }
    
    /**
     * Get security status for health checks
     */
    public function getSecurityStatus() {
        return [
            'csrf_protection' => true,
            'session_security' => session_status() === PHP_SESSION_ACTIVE,
            'rate_limiting' => $this->config->getBool('RATE_LIMIT_ENABLED'),
            'ssl_required' => $this->config->getBool('SSL_REQUIRED'),
            'security_headers' => true,
            'log_level' => $this->logger->getLogLevel()
        ];
    }

    /**
     * Encrypt sensitive data using AES-256-CBC and ENCRYPTION_KEY from config
     * @param string $plaintext
     * @return string base64-encoded (IV + ciphertext)
     */
    public function encryptData($plaintext) {
        $key = $this->config->get('ENCRYPTION_KEY');
        if (!$key || strlen($key) < 32) {
            throw new Exception('Encryption key is not set or too short');
        }
        $key = substr(hash('sha256', $key, true), 0, 32); // Ensure 32 bytes
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new Exception('Encryption failed');
        }
        return base64_encode($iv . $ciphertext);
    }

    /**
     * Decrypt sensitive data using AES-256-CBC and ENCRYPTION_KEY from config
     * @param string $ciphertext_b64 base64-encoded (IV + ciphertext)
     * @return string plaintext
     */
    public function decryptData($ciphertext_b64) {
        $key = $this->config->get('ENCRYPTION_KEY');
        if (!$key || strlen($key) < 32) {
            throw new Exception('Encryption key is not set or too short');
        }
        $key = substr(hash('sha256', $key, true), 0, 32); // Ensure 32 bytes
        $data = base64_decode($ciphertext_b64);
        if ($data === false || strlen($data) < 17) {
            throw new Exception('Invalid encrypted data');
        }
        $iv = substr($data, 0, 16);
        $ciphertext = substr($data, 16);
        $plaintext = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            throw new Exception('Decryption failed');
        }
        return $plaintext;
    }

    // Define fields that should be encrypted in DB
    const SENSITIVE_DB_FIELDS = [
        'tc_kimlik_no',
        'sirket_mail', 'kisisel_mail',
        'sirket_cep_no', 'kisisel_cep_no',
        'pasaport_no',
        'phone', 'email'
    ];

    /**
     * Encrypt value if field is sensitive
     */
    public function encryptField($field, $value) {
        if ($value === '' || $value === null) return $value;
        if (in_array($field, self::SENSITIVE_DB_FIELDS)) {
            return $this->encryptData($value);
        }
        return $value;
    }

    /**
     * Decrypt value if field is sensitive
     */
    public function decryptField($field, $value) {
        if ($value === '' || $value === null) return $value;
        if (in_array($field, self::SENSITIVE_DB_FIELDS)) {
            try {
                return $this->decryptData($value);
            } catch (Exception $e) {
                return '[DECRYPTION ERROR]';
            }
        }
        return $value;
    }
}

?> 