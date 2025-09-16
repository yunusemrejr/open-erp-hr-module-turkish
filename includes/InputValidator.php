<?php
/**
 * Input Validation and Normalization Helper Class
 * Provides standardized validation and sanitization for user inputs
 */

class InputValidator {

    // Field type configurations
    private static $fieldConfigs = [
        // Address fields
        'country' => ['maxLength' => 100],
        'city' => ['maxLength' => 100, 'required' => true],
        'district' => ['maxLength' => 100, 'required' => true],
        'neighborhood' => ['maxLength' => 100],
        'street' => ['maxLength' => 255],
        'building' => ['maxLength' => 20, 'pattern' => '/^[\w\s\-\/\.]*$/u'],
        'apartment' => ['maxLength' => 20, 'pattern' => '/^[\w\s\-\/\.]*$/u'],
        'postal' => ['maxLength' => 20, 'pattern' => '/^[\d\s\-]*$/u'],

        // Benefit fields
        'benefit_name' => ['maxLength' => 100, 'minLength' => 2, 'required' => true],
        'benefit_description' => ['maxLength' => 500, 'minLength' => 3],

        // General text fields
        'text_short' => ['maxLength' => 100],
        'text_medium' => ['maxLength' => 255],
        'text_long' => ['maxLength' => 500],
        'text_xl' => ['maxLength' => 1000],

        // Name fields
        'person_name' => ['maxLength' => 100, 'minLength' => 2, 'required' => true],
        'company_name' => ['maxLength' => 255, 'minLength' => 2, 'required' => true]
    ];

    /**
     * Normalize and sanitize text input
     * @param string $value The input value to normalize
     * @param int|null $maxLength Maximum allowed length
     * @return string Normalized value
     */
    public static function normalizeText($value, $maxLength = null) {
        if (!is_string($value)) {
            return '';
        }

        // Trim whitespace and normalize internal spaces
        $normalized = trim($value);
        $normalized = preg_replace('/\s+/', ' ', $normalized);

        // Remove potentially harmful characters but keep Turkish characters
        $normalized = filter_var($normalized, FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);
        $normalized = preg_replace('/[<>"\'&]/', '', $normalized);

        // Limit length if specified
        if ($maxLength && mb_strlen($normalized) > $maxLength) {
            $normalized = mb_substr($normalized, 0, $maxLength);
        }

        return $normalized;
    }

    /**
     * Validate input based on field type
     * @param string $value The value to validate
     * @param string $fieldType The field type from fieldConfigs
     * @return array Validation result with 'valid' boolean and 'error' message
     */
    public static function validateByType($value, $fieldType) {
        if (!isset(self::$fieldConfigs[$fieldType])) {
            return ['valid' => true, 'error' => ''];
        }

        $config = self::$fieldConfigs[$fieldType];
        $normalizedValue = self::normalizeText($value, $config['maxLength'] ?? null);

        // Check required fields
        if (isset($config['required']) && $config['required'] && empty($normalizedValue)) {
            return [
                'valid' => false,
                'error' => 'Bu alan zorunludur.'
            ];
        }

        // Skip further validation if empty and not required
        if (empty($normalizedValue)) {
            return ['valid' => true, 'error' => ''];
        }

        // Check minimum length
        if (isset($config['minLength']) && mb_strlen($normalizedValue) < $config['minLength']) {
            return [
                'valid' => false,
                'error' => "Bu alan en az {$config['minLength']} karakter olmalıdır."
            ];
        }

        // Check maximum length
        if (isset($config['maxLength']) && mb_strlen($normalizedValue) > $config['maxLength']) {
            return [
                'valid' => false,
                'error' => "Bu alan en fazla {$config['maxLength']} karakter olabilir."
            ];
        }

        // Check pattern
        if (isset($config['pattern']) && !preg_match($config['pattern'], $normalizedValue)) {
            $errorMessage = 'Geçersiz karakterler.';
            switch ($fieldType) {
                case 'building':
                case 'apartment':
                    $errorMessage .= ' Sadece harf, rakam, tire, slash ve nokta kullanabilirsiniz.';
                    break;
                case 'postal':
                    $errorMessage .= ' Sadece rakam, boşluk ve tire kullanabilirsiniz.';
                    break;
                default:
                    $errorMessage .= ' Lütfen geçerli karakterler kullanın.';
            }
            return ['valid' => false, 'error' => $errorMessage];
        }

        return ['valid' => true, 'error' => '', 'normalized' => $normalizedValue];
    }

    /**
     * Validate multiple fields at once
     * @param array $fields Array of ['field_name' => 'field_type'] mappings
     * @param array $values Array of field values
     * @return array Validation results with field names as keys
     */
    public static function validateMultiple($fields, $values) {
        $results = [];
        $allValid = true;

        foreach ($fields as $fieldName => $fieldType) {
            $value = $values[$fieldName] ?? '';
            $validation = self::validateByType($value, $fieldType);

            $results[$fieldName] = $validation;

            if (!$validation['valid']) {
                $allValid = false;
            }
        }

        return [
            'allValid' => $allValid,
            'results' => $results
        ];
    }

    /**
     * Sanitize input for database storage
     * @param string $value The value to sanitize
     * @param int|null $maxLength Maximum allowed length
     * @return string Sanitized value safe for database
     */
    public static function sanitizeForDatabase($value, $maxLength = null) {
        $normalized = self::normalizeText($value, $maxLength);

        // Additional database-specific sanitization
        $normalized = str_replace(['\\', "\0", "\n", "\r", "'", '"'], '', $normalized);

        return $normalized;
    }

    /**
     * Validate email address
     * @param string $email Email to validate
     * @return array Validation result
     */
    public static function validateEmail($email) {
        $normalized = trim($email);

        if (empty($normalized)) {
            return ['valid' => false, 'error' => 'E-posta adresi zorunludur.'];
        }

        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'error' => 'Geçersiz e-posta adresi formatı.'];
        }

        if (strlen($normalized) > 255) {
            return ['valid' => false, 'error' => 'E-posta adresi çok uzun.'];
        }

        return ['valid' => true, 'error' => '', 'normalized' => $normalized];
    }

    /**
     * Validate phone number (basic validation)
     * @param string $phone Phone number to validate
     * @return array Validation result
     */
    public static function validatePhone($phone) {
        $normalized = trim($phone);

        // Remove all non-numeric characters except + and spaces
        $normalized = preg_replace('/[^\d\s\-\+\(\)]/', '', $normalized);

        if (empty($normalized)) {
            return ['valid' => true, 'error' => '', 'normalized' => '']; // Phone is often optional
        }

        if (strlen($normalized) > 20) {
            return ['valid' => false, 'error' => 'Telefon numarası çok uzun.'];
        }

        // Basic phone pattern (very permissive)
        if (!preg_match('/^[\d\s\-\+\(\)]+$/', $normalized)) {
            return ['valid' => false, 'error' => 'Geçersiz telefon numarası formatı.'];
        }

        return ['valid' => true, 'error' => '', 'normalized' => $normalized];
    }

    /**
     * Get field configuration
     * @param string $fieldType Field type name
     * @return array|null Field configuration or null if not found
     */
    public static function getFieldConfig($fieldType) {
        return self::$fieldConfigs[$fieldType] ?? null;
    }

    /**
     * Add custom field type configuration
     * @param string $fieldType Field type name
     * @param array $config Configuration array
     */
    public static function addFieldType($fieldType, $config) {
        self::$fieldConfigs[$fieldType] = $config;
    }
}
?>
