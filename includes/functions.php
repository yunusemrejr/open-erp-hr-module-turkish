<?php
function log_action($pdo, $kullanici_id, $aksiyon, $detay = null) {
    $stmt = $pdo->prepare("INSERT INTO log (kullanici_id, aksiyon, detay, ip_adres) VALUES (?, ?, ?, ?)");
    $stmt->execute([$kullanici_id, $aksiyon, $detay, $_SERVER['REMOTE_ADDR']]);
}

/**
 * Validate Turkish IBAN number
 * Turkish IBAN format: TR + 2 check digits + 5 bank code + 1 reserve + 16 account number = 26 characters total
 * 
 * @param string $iban The IBAN to validate
 * @return array Returns ['valid' => bool, 'formatted' => string, 'error' => string]
 */
function validateTurkishIBAN($iban) {
    // Remove spaces and convert to uppercase
    $iban = strtoupper(str_replace(' ', '', trim($iban)));
    
    // Check if it starts with TR
    if (!str_starts_with($iban, 'TR')) {
        return ['valid' => false, 'formatted' => '', 'error' => 'IBAN TR ile başlamalıdır'];
    }
    
    // Check length (TR + 24 digits = 26 characters)
    if (strlen($iban) !== 26) {
        return ['valid' => false, 'formatted' => '', 'error' => 'IBAN 26 karakter olmalıdır (TR + 24 rakam)'];
    }
    
    // Check if all characters after TR are numeric
    $numbers = substr($iban, 2);
    if (!ctype_digit($numbers)) {
        return ['valid' => false, 'formatted' => '', 'error' => 'IBAN sadece TR ve rakamlardan oluşmalıdır'];
    }
    
    // Perform MOD-97 check for IBAN validation
    // Move first 4 characters to end and replace letters with numbers (T=29, R=27)
    $rearranged = substr($iban, 4) . '2927' . substr($iban, 2, 2);
    
    // Calculate MOD 97
    $remainder = '';
    for ($i = 0; $i < strlen($rearranged); $i++) {
        $remainder .= $rearranged[$i];
        if (strlen($remainder) > 2) {
            $remainder = (int)$remainder % 97;
        }
    }
    $remainder = (int)$remainder % 97;
    
    if ($remainder !== 1) {
        return ['valid' => false, 'formatted' => '', 'error' => 'Geçersiz IBAN kontrol rakamı'];
    }
    
    // Format IBAN with spaces for display (TR12 3456 7890 1234 5678 9012 34)
    $formatted = substr($iban, 0, 4) . ' ' . 
                 substr($iban, 4, 4) . ' ' . 
                 substr($iban, 8, 4) . ' ' . 
                 substr($iban, 12, 4) . ' ' . 
                 substr($iban, 16, 4) . ' ' . 
                 substr($iban, 20, 4) . ' ' . 
                 substr($iban, 24, 2);
    
    return ['valid' => true, 'formatted' => $formatted, 'error' => ''];
}

/**
 * Get bank name from Turkish IBAN
 * Uses the 5-digit bank code to identify the bank
 * 
 * @param string $iban The IBAN number
 * @return string Bank name or 'Bilinmeyen Banka'
 */
function getBankNameFromIBAN($iban) {
    $iban = strtoupper(str_replace(' ', '', trim($iban)));
    
    if (strlen($iban) < 7) {
        return 'Bilinmeyen Banka';
    }
    
    $bankCode = substr($iban, 2, 5);
    
    // Common Turkish bank codes
    $bankCodes = [
        '00001' => 'Türkiye Cumhuriyet Merkez Bankası',
        '00010' => 'T.C. Ziraat Bankası ',
        '00012' => 'Türkiye Halk Bankası ',
        '00015' => 'Türkiye Vakıflar Bankası T.A.O.',
        '00017' => 'Türk Ekonomi Bankası ',
        '00032' => 'Türkiye İş Bankası ',
        '00046' => 'Akbank T.',
        '00062' => 'Türkiye Garanti Bankası ',
        '00064' => 'İş Bankası (İş Yatırım)',
        '00067' => 'Yapı ve Kredi Bankası ',
        '00099' => 'ING Bank ',
        '00103' => 'Fibabanka ',
        '00111' => 'QNB Finansbank ',
        '00124' => 'Şekerbank T.',
        '00134' => 'Denizbank ',
        '00135' => 'Anadolubank ',
        '00146' => 'Odea Bank ',
        '00148' => 'Türkiye Kalkınma Bankası ',
        '00149' => 'ICBC Turkey Bank ',
        '00203' => 'Iller Bankası ',
        '00205' => 'Vakıf Katılım Bankası ',
        '00206' => 'Türkiye Finans Katılım Bankası ',
        '00208' => 'Albaraka Türk Katılım Bankası ',
        '00209' => 'Kuveyt Türk Katılım Bankası ',
        '00210' => 'Emlak Katılım Bankası '
    ];
    
    return $bankCodes[$bankCode] ?? 'Bilinmeyen Banka (' . $bankCode . ')';
} 

/**
 * Encrypt sensitive data using AES-256-CBC
 * This function is used for encrypting sensitive information like IBAN, TC Kimlik No, etc.
 */
function encrypt_string($plain) {
    if (empty($plain)) {
        return '';
    }
    
    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for encryption");
        return $plain; // Return plain text if no key available
    }
    
    $cipher = "AES-256-CBC";
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($ivlen);
    $ciphertext = openssl_encrypt($plain, $cipher, $key, OPENSSL_RAW_DATA, $iv);
    
    if ($ciphertext === false) {
        error_log("Encryption failed for: " . substr($plain, 0, 10) . "...");
        return $plain; // Return plain text if encryption fails
    }
    
    return base64_encode($iv . $ciphertext);
}

function decrypt_string($encrypted) {
    if (empty($encrypted)) {
        return null;
    }

    $config = Config::getInstance();
    $key_env = getenv('ENCRYPTION_KEY');
    $key_conf = $config->get('ENCRYPTION_KEY');
    $encryption_keys = [];

    // Try .env key(s)
    if (!empty($key_env)) $encryption_keys[] = $key_env;
    if (!empty($key_conf) && $key_conf !== $key_env) $encryption_keys[] = $key_conf;

    // Remove duplicates
    $encryption_keys = array_unique($encryption_keys);

    $cipher = 'AES-256-CBC';
    $errors = [];
    $possible_decodings = [
        // Try base64 direct
        function($enc) { return base64_decode($enc, true); },
        // Try hex direct - check if length is even
        function($enc) { return (ctype_xdigit($enc) && strlen($enc) % 2 === 0) ? hex2bin($enc) : false; }
    ];

    foreach ($possible_decodings as $decodeFunc) {
        $decoded = $decodeFunc($encrypted);
        if ($decoded === false || $decoded === null) continue;
        $ivlen = openssl_cipher_iv_length($cipher);

        foreach ($encryption_keys as $key) {
            $key_variants = [$key, hash('sha256', $key, true)]; // try raw and SHA256-hashed

            foreach ($key_variants as $tryKey) {
                // 1. Try with IV prepended (standard)
                $iv = substr($decoded, 0, $ivlen);
                // Pad IV to required length if it's shorter
                if (strlen($iv) < $ivlen) {
                    $iv = str_pad($iv, $ivlen, "\0");
                }
                $ciphertext = substr($decoded, $ivlen);

                $plain = openssl_decrypt($ciphertext, $cipher, $tryKey, OPENSSL_RAW_DATA, $iv);
                if ($plain !== false && preg_match('/^\d{11}$/', $plain)) {
                    return $plain; // Valid Turkish TCKN must be 11 digits
                }
                // 2. Try legacy (decrypt without IV: rare but not impossible)
                $legacy_iv = str_repeat("\0", $ivlen);
                $plain = openssl_decrypt($decoded, $cipher, $tryKey, OPENSSL_RAW_DATA, $legacy_iv);
                if ($plain !== false && preg_match('/^\d{11}$/', $plain)) {
                    return $plain;
                }
                // 3. Try without any IV (ECB mode, but ONLY if original was encrypted in ECB. Dangerous. Not recommended long term.)
                $plain = openssl_decrypt($decoded, 'AES-256-ECB', $tryKey, OPENSSL_RAW_DATA);
                if ($plain !== false && preg_match('/^\d{11}$/', $plain)) {
                    return $plain;
                }
            }
        }
    }

    // Try if someone stored plaintext (shouldn't, but just in case)
    if (preg_match('/^\d{11}$/', $encrypted)) {
        return $encrypted;
    }

    // If all fails
    error_log("Decryption failed for tc_kimlik_no: $encrypted /// Tried keys: ".json_encode($encryption_keys));
    return null;
}

/**
 * Decrypt credit card data using AES-256-CBC
 * This function is specifically designed for credit card information
 * and matches the encryption method used in personnel_edit_create.php
 */
function decrypt_credit_card($encrypted) {
    if (empty($encrypted)) {
        return null;
    }

    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for credit card decryption");
        return null;
    }

    $cipher = "AES-256-CBC";
    $ivlen = openssl_cipher_iv_length($cipher);
    
    try {
        // Decode from base64
        $decoded = base64_decode($encrypted, true);
        if ($decoded === false) {
            error_log("Failed to base64 decode credit card data");
            return null;
        }
        
        // Extract IV and ciphertext
        if (strlen($decoded) <= $ivlen) {
            error_log("Credit card data too short for IV extraction");
            return null;
        }
        
        $iv = substr($decoded, 0, $ivlen);
        // Pad IV to required length if it's shorter
        if (strlen($iv) < $ivlen) {
            $iv = str_pad($iv, $ivlen, "\0");
        }
        $ciphertext = substr($decoded, $ivlen);

        // Decrypt
        $plaintext = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        
        if ($plaintext === false) {
            error_log("Failed to decrypt credit card data with key length: " . strlen($key));
            return null;
        }
        
        return $plaintext;
        
    } catch (Exception $e) {
        error_log("Exception during credit card decryption: " . $e->getMessage());
        return null;
    }
}

/**
 * Encrypt credit card data using AES-256-CBC
 * This function is specifically designed for credit card information
 * and matches the decryption method used in decrypt_credit_card
 */
function encrypt_credit_card($plaintext) {
    if (empty($plaintext)) {
        return '';
    }
    
    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for credit card encryption");
        return $plaintext; // Return plain text if no key available
    }
    
    $cipher = "AES-256-CBC";
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($ivlen);
    $ciphertext = openssl_encrypt($plaintext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
    
    if ($ciphertext === false) {
        error_log("Credit card encryption failed for: " . substr($plaintext, 0, 10) . "...");
        return $plaintext; // Return plain text if encryption fails
    }
    
    return base64_encode($iv . $ciphertext);
}

/**
 * Decrypt sensitive string data using AES-256-CBC
 * This function is designed for general sensitive information like names, descriptions, etc.
 * It's more flexible than decrypt_string which is specifically for TC Kimlik No
 */
function decrypt_sensitive_string($encrypted) {
    if (empty($encrypted)) {
        return '';
    }
    
    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for sensitive string decryption");
        return $encrypted; // Return encrypted text if no key available
    }
    
    $cipher = "AES-256-CBC";
    $expected_ivlen = openssl_cipher_iv_length($cipher);
    
    try {
        $data = base64_decode($encrypted, true);
        if ($data === false) {
            // If not base64, might be plain text
            return $encrypted;
        }
        
        // Check if data is long enough to contain IV
        if (strlen($data) <= $expected_ivlen) {
            // Data too short, might be plain text
            return $encrypted;
        }
        
        $iv = substr($data, 0, $expected_ivlen);
        // Pad IV to required length if it's shorter
        if (strlen($iv) < $expected_ivlen) {
            $iv = str_pad($iv, $expected_ivlen, "\0");
        }
        $ciphertext = substr($data, $expected_ivlen);

        $plain = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        
        if ($plain === false) {
            // Decryption failed, might be plain text
            return $encrypted;
        }
        
        return $plain;
        
    } catch (Exception $e) {
        error_log("Exception during sensitive string decryption: " . $e->getMessage());
        return $encrypted; // Return encrypted text if decryption fails
    }
}

/**
 * Encrypt sensitive string data using AES-256-CBC
 * This function is designed for general sensitive information like names, descriptions, etc.
 * It's more flexible than encrypt_string which is specifically for TC Kimlik No
 */
function encrypt_sensitive_string($plaintext) {
    if (empty($plaintext)) {
        return '';
    }
    
    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for sensitive string encryption");
        return $plaintext; // Return plain text if no key available
    }
    
    $cipher = "AES-256-CBC";
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($ivlen);
    $ciphertext = openssl_encrypt($plaintext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
    
    if ($ciphertext === false) {
        error_log("Sensitive string encryption failed for: " . substr($plaintext, 0, 10) . "...");
        return $plaintext; // Return plain text if encryption fails
    }
    
    return base64_encode($iv . $ciphertext);
}

/**
 * Decrypt sensitive data using AES-256-CBC
 * This function is used for decrypting sensitive information like IBAN, etc.
 * It's more flexible than decrypt_string which is specifically for TC Kimlik No
 */
function decrypt_sensitive_data($encrypted) {
    if (empty($encrypted)) {
        return '';
    }
    
    $config = Config::getInstance();
    $key = getenv('ENCRYPTION_KEY') ?: $config->get('ENCRYPTION_KEY');
    
    if (empty($key)) {
        error_log("No encryption key found for sensitive data decryption");
        return $encrypted; // Return encrypted text if no key available
    }
    
    $cipher = "AES-256-CBC";
    $expected_ivlen = openssl_cipher_iv_length($cipher);
    
    try {
        $data = base64_decode($encrypted);
        if ($data === false) {
            // If not base64, might be plain text
            return $encrypted;
        }
        
        // Check if data is long enough to contain IV
        if (strlen($data) <= $expected_ivlen) {
            // Data too short, might be plain text
            return $encrypted;
        }
        
        $iv = substr($data, 0, $expected_ivlen);
        $ciphertext = substr($data, $expected_ivlen);
        
        // Ensure IV is exactly the expected length
        if (strlen($iv) !== $expected_ivlen) {
            // Pad or truncate IV to expected length
            if (strlen($iv) < $expected_ivlen) {
                $iv = str_pad($iv, $expected_ivlen, "\0");
            } else {
                $iv = substr($iv, 0, $expected_ivlen);
            }
        }
        
        $plain = openssl_decrypt($ciphertext, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        
        if ($plain === false) {
            // If decryption fails, might be plain text
            return $encrypted;
        }
        
        return $plain;
    } catch (Exception $e) {
        error_log("Decryption error for sensitive data: " . $e->getMessage());
        return $encrypted; // Return encrypted text if decryption fails
    }
}

/**
 * Get user permissions from session, automatically handling both 'permissions' and 'hub_permissions' fields
 * This function ensures compatibility between different session structures
 * 
 * @return array Array of user permissions
 */
function get_user_permissions() {
    $permissions = $_SESSION['permissions'] ?? [];
    $hub_permissions = $_SESSION['hub_permissions'] ?? [];
    
    // If regular permissions is empty but hub_permissions exists, use hub_permissions
    if (empty($permissions) && !empty($hub_permissions)) {
        $permissions = $hub_permissions;
    }
    
    // Ensure we always return an array
    return is_array($permissions) ? $permissions : [];
}

/**
 * Check if user has a specific permission, automatically handling both session permission fields
 *
 * @param string $permission The permission to check
 * @param array $additional_permissions Optional additional permissions to check
 * @return bool True if user has the permission
 */
function has_permission($permission, $additional_permissions = []) {
    $user_permissions = get_user_permissions();

    // Check for Administrator or system_administrator first
    if (in_array('Administrator', $user_permissions) || in_array('system_administrator', $user_permissions)) {
        return true;
    }

    // Check for the specific permission
    if (in_array($permission, $user_permissions)) {
        return true;
    }

    // Check additional permissions if provided
    foreach ($additional_permissions as $additional_permission) {
        if (in_array($additional_permission, $user_permissions)) {
            return true;
        }
    }

    return false;
}

/**
 * Normalize and sanitize text input for general use
 * Removes excessive whitespace, normalizes line endings, and sanitizes HTML
 *
 * @param string $input The input text to normalize
 * @param int $maxLength Maximum allowed length (0 = no limit)
 * @return string Normalized text
 */
function normalize_text_input($input, $maxLength = 0) {
    if (empty($input)) {
        return '';
    }

    // Convert to string if not already
    $input = (string) $input;

    // Remove null bytes and other dangerous characters
    $input = str_replace(["\0", "\r\n", "\r"], ["", "\n", "\n"], $input);

    // Trim whitespace from beginning and end
    $input = trim($input);

    // Normalize multiple spaces to single space
    $input = preg_replace('/\s+/', ' ', $input);

    // Normalize multiple newlines to double newline (paragraph breaks)
    $input = preg_replace('/\n{3,}/', "\n\n", $input);

    // Apply length limit if specified
    if ($maxLength > 0 && strlen($input) > $maxLength) {
        $input = substr($input, 0, $maxLength);
        // Make sure we don't cut in the middle of a word
        $lastSpace = strrpos($input, ' ');
        if ($lastSpace !== false && $lastSpace > $maxLength * 0.8) {
            $input = substr($input, 0, $lastSpace);
        }
        $input = rtrim($input); // Remove trailing space if any
    }

    return $input;
}

/**
 * Normalize and sanitize search input
 * Optimized for search functionality with special handling for Turkish characters
 *
 * @param string $input The search input to normalize
 * @param int $maxLength Maximum allowed length (default: 100)
 * @return string Normalized search text
 */
function normalize_search_input($input, $maxLength = 100) {
    if (empty($input)) {
        return '';
    }

    // Convert to string if not already
    $input = (string) $input;

    // Trim whitespace
    $input = trim($input);

    // Convert Turkish characters for better search matching
    $input = str_replace(
        ['ı', 'ğ', 'ü', 'ş', 'ö', 'ç', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'],
        ['i', 'g', 'u', 's', 'o', 'c', 'I', 'G', 'U', 'S', 'O', 'C'],
        $input
    );

    // Convert to lowercase for case-insensitive search
    $input = mb_strtolower($input, 'UTF-8');

    // Remove multiple spaces
    $input = preg_replace('/\s+/', ' ', $input);

    // Apply length limit
    if (strlen($input) > $maxLength) {
        $input = substr($input, 0, $maxLength);
    }

    return $input;
}

/**
 * Validate text input length and content
 *
 * @param string $input The input to validate
 * @param array $options Validation options (minLength, maxLength, required, allowEmpty, pattern, fieldName)
 * @return array ['valid' => bool, 'error' => string, 'normalized' => string]
 */
function validate_text_input($input, $options = []) {
    $defaults = [
        'minLength' => 0,
        'maxLength' => 0,
        'required' => false,
        'allowEmpty' => true,
        'fieldName' => 'Alan',
        'pattern' => null // Regular expression pattern for validation
    ];

    $options = array_merge($defaults, $options);

    // Handle empty input
    if (empty($input) || trim($input) === '') {
        if ($options['required']) {
            return [
                'valid' => false,
                'error' => $options['fieldName'] . ' zorunludur.',
                'normalized' => ''
            ];
        } elseif (!$options['allowEmpty']) {
            return [
                'valid' => false,
                'error' => $options['fieldName'] . ' boş olamaz.',
                'normalized' => ''
            ];
        } else {
            return [
                'valid' => true,
                'error' => '',
                'normalized' => ''
            ];
        }
    }

    // Normalize the input
    $normalized = normalize_text_input($input, $options['maxLength']);

    // Check minimum length
    if ($options['minLength'] > 0 && strlen($normalized) < $options['minLength']) {
        return [
            'valid' => false,
            'error' => $options['fieldName'] . ' en az ' . $options['minLength'] . ' karakter olmalıdır.',
            'normalized' => $normalized
        ];
    }

    // Check maximum length
    if ($options['maxLength'] > 0 && strlen($input) > $options['maxLength']) {
        return [
            'valid' => false,
            'error' => $options['fieldName'] . ' en fazla ' . $options['maxLength'] . ' karakter olabilir.',
            'normalized' => $normalized
        ];
    }

    // Check for potentially dangerous content
    if (preg_match('/[<>\'";\\\\]/', $normalized)) {
        return [
            'valid' => false,
            'error' => $options['fieldName'] . ' geçersiz karakterler içeriyor.',
            'normalized' => $normalized
        ];
    }

    // Check pattern validation if specified
    if ($options['pattern'] !== null) {
        if (!preg_match($options['pattern'], $normalized)) {
            return [
                'valid' => false,
                'error' => $options['fieldName'] . ' geçersiz format içeriyor. Sadece harfler, boşluklar, tire (-) ve kesme işareti (\') kullanılabilir.',
                'normalized' => $normalized
            ];
        }
    }

    return [
        'valid' => true,
        'error' => '',
        'normalized' => $normalized
    ];
}

/**
 * Security helper functions for masking sensitive data display
 */

/**
 * Mask IBAN number for display
 * Shows first 4 and last 4 characters, masks the middle
 *
 * @param string $iban The IBAN to mask
 * @return string Masked IBAN for display
 */
function maskIBAN($iban) {
    if (empty($iban)) {
        return 'Belirtilmemiş';
    }

    // Remove spaces and format
    $iban = strtoupper(str_replace(' ', '', trim($iban)));

    if (strlen($iban) < 8) {
        return '***';
    }

    // Show first 4 chars (TR12) and last 4 chars
    $first = substr($iban, 0, 4);
    $last = substr($iban, -4);

    return $first . ' **** **** **** ' . $last;
}

/**
 * Mask phone number for display
 * Shows first 4 and last 2 digits, masks the middle
 *
 * @param string $phone The phone number to mask
 * @return string Masked phone number for display
 */
function maskPhoneNumber($phone) {
    if (empty($phone)) {
        return 'Belirtilmemiş';
    }

    // Remove all non-numeric characters
    $phone = preg_replace('/[^0-9]/', '', $phone);

    if (strlen($phone) < 6) {
        return '***';
    }

    // Show first 4 digits and last 2 digits
    $first = substr($phone, 0, 4);
    $last = substr($phone, -2);

    return $first . ' *** ** ' . $last;
}

/**
 * Mask email address for display
 * Shows first few characters of username and domain, masks the middle
 *
 * @param string $email The email address to mask
 * @return string Masked email address for display
 */
function maskEmail($email) {
    if (empty($email)) {
        return 'Belirtilmemiş';
    }

    // Split email into username and domain
    $atPos = strpos($email, '@');
    if ($atPos === false) {
        return '***';
    }

    $username = substr($email, 0, $atPos);
    $domain = substr($email, $atPos + 1);

    // Mask username - show first 2-3 chars, mask rest
    if (strlen($username) <= 3) {
        $maskedUsername = substr($username, 0, 1) . str_repeat('*', strlen($username) - 1);
    } else {
        $maskedUsername = substr($username, 0, 2) . str_repeat('*', strlen($username) - 2);
    }

    // Mask domain - show first part, mask rest
    $dotPos = strpos($domain, '.');
    if ($dotPos !== false) {
        $domainPart = substr($domain, 0, $dotPos);
        $tld = substr($domain, $dotPos);
        $maskedDomain = substr($domainPart, 0, 2) . str_repeat('*', strlen($domainPart) - 2) . $tld;
    } else {
        $maskedDomain = str_repeat('*', strlen($domain));
    }

    return $maskedUsername . '@' . $maskedDomain;
}

/**
 * Check if user has permission to view sensitive data
 * If user has any personnel viewing permissions, they should see actual values instead of masked
 *
 * @param array $permissions User's permissions array
 * @return bool True if user can view sensitive data
 */
function canViewSensitiveData($permissions) {
    if (!is_array($permissions)) {
        return false;
    }

    // If user can view personnel details, they should see actual values instead of masked
    return in_array('Administrator', $permissions) ||
           in_array('system_administrator', $permissions) ||
           in_array('view_sensitive_personnel_data', $permissions) ||
           in_array('view_others_personnel_details_hr', $permissions) ||
           in_array('view_my_personnel_details_hr', $permissions);
}

/**
 * Check if user has permission to edit sensitive data
 *
 * @param array $permissions User's permissions array
 * @return bool True if user can edit sensitive data
 */
function canEditSensitiveData($permissions) {
    if (!is_array($permissions)) {
        return false;
    }

    return in_array('Administrator', $permissions) ||
           in_array('system_administrator', $permissions) ||
           in_array('edit_sensitive_personnel_data', $permissions);
}

/**
 * Get masked or full value based on permissions
 *
 * @param string $value The original value
 * @param string $type The type of data (iban, phone, email, etc.)
 * @param array $permissions User's permissions
 * @return string Masked or full value
 */
function getMaskedValue($value, $type, $permissions) {
    if (canViewSensitiveData($permissions)) {
        return $value ?: 'Belirtilmemiş';
    }

    switch ($type) {
        case 'iban':
            return maskIBAN($value);
        case 'phone':
            return maskPhoneNumber($value);
        case 'email':
            return maskEmail($value);
        case 'tc':
            return empty($value) ? 'Belirtilmemiş' : '***';
        default:
            return empty($value) ? 'Belirtilmemiş' : '***';
    }
}

/**
 * Get IBAN display value with permission check
 *
 * @param string $iban The IBAN value
 * @param array $permissions User's permissions
 * @return string Display value
 */
function getIBANDisplayValue($iban, $permissions) {
    return getMaskedValue($iban, 'iban', $permissions);
}

/**
 * Get phone display value with permission check
 *
 * @param string $phone The phone value
 * @param array $permissions User's permissions
 * @return string Display value
 */
function getPhoneDisplayValue($phone, $permissions) {
    return getMaskedValue($phone, 'phone', $permissions);
}

/**
 * Get email display value with permission check
 *
 * @param string $email The email value
 * @param array $permissions User's permissions
 * @return string Display value
 */
function getEmailDisplayValue($email, $permissions) {
    return getMaskedValue($email, 'email', $permissions);
}

/**
 * Calculate annual leave summary for a personnel
 *
 * @param PDO $pdo Database connection
 * @param int $personnel_id Personnel ID
 * @return array Leave summary data
 */
function calculateAnnualLeaveSummary($pdo, $personnel_id) {
    try {
        // Get personnel data and freeentry
        $stmt = $pdo->prepare("
            SELECT freeentry
            FROM personel
            WHERE personelid = ?
        ");
        $stmt->execute([$personnel_id]);
        $personnel = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$personnel) {
            return [
                'official_entitlement' => 0,
                'actual_entitlement' => 0,
                'used_leave_current_year' => 0,
                'remaining_leave_current_year' => 0,
                'last_calculation' => null,
                'error' => 'Personel bulunamadı'
            ];
        }

        $freeentry = json_decode($personnel['freeentry'] ?? '{}', true) ?: [];

        // Get official entitlement from freeentry
        $official_entitlement = (int)($freeentry['entitled_leave_days'] ?? 0);

        // Calculate actual entitlement (considering adjustments, transfers, rollovers)
        $actual_entitlement = $official_entitlement;

        // Check for adjustments in freeentry
        if (isset($freeentry['leave_adjustments'])) {
            $adjustments = $freeentry['leave_adjustments'];
            if (is_array($adjustments)) {
                foreach ($adjustments as $adjustment) {
                    if (isset($adjustment['amount']) && isset($adjustment['year'])) {
                        $adjustment_year = (int)$adjustment['year'];
                        $current_year = (int)date('Y');
                        if ($adjustment_year === $current_year) {
                            $actual_entitlement += (int)$adjustment['amount'];
                        }
                    }
                }
            }
        }

        // Check for rollovers from previous year
        if (isset($freeentry['rollover_leave_days'])) {
            $rollover = (int)$freeentry['rollover_leave_days'];
            $actual_entitlement += $rollover;
        }

        // Calculate used leave days in current year
        $paid_leave_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
        $placeholders = implode(',', array_fill(0, count($paid_leave_types), '?'));

        $used_stmt = $pdo->prepare("
            SELECT COALESCE(SUM(toplam_gun), 0)
            FROM izin
            WHERE personelid = ?
            AND izin_tipi IN ($placeholders)
            AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.durum')) = 'Onaylandı'
            AND YEAR(baslangic) = YEAR(CURDATE())
        ");

        $used_stmt->execute(array_merge([$personnel_id], $paid_leave_types));
        $used_leave_current_year = (int)$used_stmt->fetchColumn();

        // Calculate remaining leave
        $remaining_leave_current_year = max(0, $actual_entitlement - $used_leave_current_year);

        return [
            'official_entitlement' => $official_entitlement,
            'actual_entitlement' => $actual_entitlement,
            'used_leave_current_year' => $used_leave_current_year,
            'remaining_leave_current_year' => $remaining_leave_current_year,
            'last_calculation' => $freeentry['last_entitled_calculation'] ?? null,
            'rollover_days' => $freeentry['rollover_leave_days'] ?? 0,
            'adjustments' => $freeentry['leave_adjustments'] ?? [],
            'error' => null
        ];

    } catch (Exception $e) {
        error_log("Error calculating annual leave summary for personnel ID {$personnel_id}: " . $e->getMessage());
        return [
            'official_entitlement' => 0,
            'actual_entitlement' => 0,
            'used_leave_current_year' => 0,
            'remaining_leave_current_year' => 0,
            'last_calculation' => null,
            'error' => 'Hesaplama hatası: ' . $e->getMessage()
        ];
    }
}

/**
 * Render annual leave summary as HTML
 *
 * @param array $leave_summary Leave summary data
 * @return string HTML content
 */
function renderAnnualLeaveSummary($leave_summary) {
    if (isset($leave_summary['error'])) {
        return '<div class="alert alert-danger">' . htmlspecialchars($leave_summary['error']) . '</div>';
    }

    $html = '<div class="annual-leave-summary">';

    // Official Entitlement
    $html .= '<div class="row g-3">';
    $html .= '<div class="col-md-6">';
    $html .= '<div class="card border-primary-blue h-100">';
    $html .= '<div class="card-header bg-primary-blue text-pure-white">';
    $html .= '<h6 class="mb-0"><i class="fas fa-calendar-check"></i> Resmi İzin Hakkı</h6>';
    $html .= '</div>';
    $html .= '<div class="card-body">';
    $html .= '<div class="d-flex align-items-center">';
    $html .= '<div class="flex-grow-1">';
    $html .= '<h3 class="mb-1 text-primary">' . $leave_summary['official_entitlement'] . ' gün</h3>';
    $html .= '<small class="text-muted">Kıdeme göre hesaplanan yıllık izin</small>';
    $html .= '</div>';
    $html .= '<div class="text-primary"><i class="fas fa-award fa-2x"></i></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    // Actual Entitlement
    $html .= '<div class="col-md-6">';
    $html .= '<div class="card border-dark-navy h-100">';
    $html .= '<div class="card-header bg-dark-navy text-pure-white">';
    $html .= '<h6 class="mb-0"><i class="fas fa-check-circle"></i> Gerçek İzin Hakkı</h6>';
    $html .= '</div>';
    $html .= '<div class="card-body">';
    $html .= '<div class="d-flex align-items-center">';
    $html .= '<div class="flex-grow-1">';
    $html .= '<h3 class="mb-1 text-dark">' . $leave_summary['actual_entitlement'] . ' gün</h3>';
    $html .= '<small class="text-muted">Düzenlemeler ve devirler dahil</small>';
    if ($leave_summary['rollover_days'] > 0) {
        $html .= '<br><small class="text-success"><i class="fas fa-plus-circle"></i> ' . $leave_summary['rollover_days'] . ' gün devir</small>';
    }
    $html .= '</div>';
    $html .= '<div class="text-success"><i class="fas fa-star fa-2x"></i></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    // Used Leave
    $html .= '<div class="col-md-6">';
    $html .= '<div class="card border-warning h-100">';
    $html .= '<div class="card-header bg-warning text-dark">';
    $html .= '<h6 class="mb-0"><i class="fas fa-calendar-minus"></i> Bu Yıl Kullanılan İzin</h6>';
    $html .= '</div>';
    $html .= '<div class="card-body">';
    $html .= '<div class="d-flex align-items-center">';
    $html .= '<div class="flex-grow-1">';
    $html .= '<h3 class="mb-1 text-warning">' . $leave_summary['used_leave_current_year'] . ' gün</h3>';
    $html .= '<small class="text-muted">' . date('Y') . ' yılı kullanılan izin</small>';
    $html .= '</div>';
    $html .= '<div class="text-warning"><i class="fas fa-clock fa-2x"></i></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    // Remaining Leave
    $remaining_class = $leave_summary['remaining_leave_current_year'] > 5 ? 'success' : ($leave_summary['remaining_leave_current_year'] > 0 ? 'warning' : 'danger');
    $remaining_icon = $leave_summary['remaining_leave_current_year'] > 5 ? 'smile' : ($leave_summary['remaining_leave_current_year'] > 0 ? 'meh' : 'frown');
    $remaining_bg = $leave_summary['remaining_leave_current_year'] > 5 ? 'success' : ($leave_summary['remaining_leave_current_year'] > 0 ? 'warning' : 'danger');

    $html .= '<div class="col-md-6">';
    $html .= '<div class="card border-' . $remaining_class . ' h-100">';
    $html .= '<div class="card-header bg-' . $remaining_bg . ' text-white">';
    $html .= '<h6 class="mb-0"><i class="fas fa-calendar-times"></i> Kalan İzin</h6>';
    $html .= '</div>';
    $html .= '<div class="card-body">';
    $html .= '<div class="d-flex align-items-center">';
    $html .= '<div class="flex-grow-1">';
    $html .= '<h3 class="mb-1 text-' . $remaining_class . '">' . $leave_summary['remaining_leave_current_year'] . ' gün</h3>';
    $html .= '<small class="text-muted">Bu yıl kalan izin günü</small>';
    $html .= '</div>';
    $html .= '<div class="text-' . $remaining_class . '"><i class="fas fa-' . $remaining_icon . ' fa-2x"></i></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    // Show adjustments if any
    if (!empty($leave_summary['adjustments'])) {
        $html .= '<div class="col-12 mt-3">';
        $html .= '<div class="card border-info">';
        $html .= '<div class="card-header bg-info text-white">';
        $html .= '<h6 class="mb-0"><i class="fas fa-info-circle"></i> İzin Düzenlemeleri</h6>';
        $html .= '</div>';
        $html .= '<div class="card-body">';
        $html .= '<div class="row g-2">';

        foreach ($leave_summary['adjustments'] as $adjustment) {
            if (isset($adjustment['year']) && (int)$adjustment['year'] === (int)date('Y')) {
                $amount = (int)($adjustment['amount'] ?? 0);
                $reason = $adjustment['reason'] ?? 'Belirtilmemiş';
                $type_class = $amount > 0 ? 'success' : 'danger';
                $type_icon = $amount > 0 ? 'plus' : 'minus';

                $html .= '<div class="col-md-4">';
                $html .= '<div class="d-flex align-items-center p-2 border rounded bg-light">';
                $html .= '<i class="fas fa-' . $type_icon . '-circle text-' . $type_class . ' me-2"></i>';
                $html .= '<div>';
                $html .= '<strong class="text-' . $type_class . '">' . ($amount > 0 ? '+' : '') . $amount . ' gün</strong><br>';
                $html .= '<small class="text-muted">' . htmlspecialchars($reason) . '</small>';
                $html .= '</div>';
                $html .= '</div>';
                $html .= '</div>';
            }
        }

        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
    }

    // Show calculation info
    if ($leave_summary['last_calculation']) {
        $html .= '<div class="col-12 mt-3">';
        $html .= '<div class="alert alert-light border">';
        $html .= '<small class="text-muted">';
        $html .= '<i class="fas fa-history"></i> Son hesaplanma: ' . htmlspecialchars($leave_summary['last_calculation']);
        $html .= '</small>';
        $html .= '</div>';
        $html .= '</div>';
    }

    $html .= '</div>'; // Close row
    $html .= '</div>'; // Close annual-leave-summary

    return $html;
}


