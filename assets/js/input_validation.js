/**
 * Reusable Input Validation and Normalization Library
 * Provides standardized validation for text inputs across the application
 */

class InputValidator {
    constructor() {
        this.fieldTypes = {
            // Address fields
            'country': { maxLength: 100, pattern: null },
            'city': { maxLength: 100, pattern: null },
            'district': { maxLength: 100, pattern: null },
            'neighborhood': { maxLength: 100, pattern: null },
            'street': { maxLength: 255, pattern: null },
            'building': { maxLength: 20, pattern: /^[\w\s\-\/\.]*$/ },
            'apartment': { maxLength: 20, pattern: /^[\w\s\-\/\.]*$/ },
            'postal': { maxLength: 20, pattern: /^[\d\s\-]*$/ },

            // Benefit fields
            'benefit-name': { maxLength: 100, minLength: 2, pattern: null },
            'benefit-description': { maxLength: 500, minLength: 3, pattern: null },

            // General text fields
            'text-short': { maxLength: 100, pattern: null },
            'text-medium': { maxLength: 255, pattern: null },
            'text-long': { maxLength: 500, pattern: null },
            'text-xl': { maxLength: 1000, pattern: null }
        };
    }

    /**
     * Normalize text input value
     * @param {string} value - The input value to normalize
     * @param {number} maxLength - Maximum allowed length
     * @returns {string} Normalized value
     */
    normalizeText(value, maxLength = null) {
        if (!value) return '';

        // Trim whitespace and normalize internal spaces
        let normalized = value.trim();
        normalized = normalized.replace(/\s+/g, ' '); // Replace multiple spaces with single space

        // Remove potentially harmful characters but keep Turkish characters
        normalized = normalized.replace(/[<>"'&]/g, '');

        // Limit length if specified
        if (maxLength && normalized.length > maxLength) {
            normalized = normalized.substring(0, maxLength);
        }

        return normalized;
    }

    /**
     * Validate input based on field type
     * @param {string} value - The input value to validate
     * @param {string} fieldType - The field type from fieldTypes
     * @returns {Object} Validation result with isValid and errorMessage
     */
    validateByType(value, fieldType) {
        const fieldConfig = this.fieldTypes[fieldType];
        if (!fieldConfig) {
            return { isValid: true, errorMessage: '' };
        }

        const { maxLength, minLength, pattern } = fieldConfig;

        // Check maximum length
        if (maxLength && value.length > maxLength) {
            return {
                isValid: false,
                errorMessage: `Bu alan en fazla ${maxLength} karakter olabilir.`
            };
        }

        // Check minimum length
        if (minLength && value.length > 0 && value.length < minLength) {
            return {
                isValid: false,
                errorMessage: `Bu alan en az ${minLength} karakter olmalıdır.`
            };
        }

        // Check pattern
        if (pattern && value && !pattern.test(value)) {
            let errorMessage = 'Geçersiz karakterler.';
            switch (fieldType) {
                case 'building':
                case 'apartment':
                    errorMessage += ' Sadece harf, rakam, tire, slash ve nokta kullanabilirsiniz.';
                    break;
                case 'postal':
                    errorMessage += ' Sadece rakam, boşluk ve tire kullanabilirsiniz.';
                    break;
            }
            return { isValid: false, errorMessage };
        }

        return { isValid: true, errorMessage: '' };
    }

    /**
     * Show validation error for an input element
     * @param {HTMLElement} input - The input element
     * @param {string} message - Error message to display
     */
    showValidationError(input, message) {
        this.clearValidationError(input);

        // Add error styling
        input.classList.add('is-invalid');

        // Create and show error message
        const errorDiv = document.createElement('div');
        errorDiv.className = 'invalid-feedback';
        errorDiv.textContent = message;
        input.parentNode.appendChild(errorDiv);
    }

    /**
     * Clear validation error from an input element
     * @param {HTMLElement} input - The input element
     */
    clearValidationError(input) {
        input.classList.remove('is-invalid');
        const existingError = input.parentNode.querySelector('.invalid-feedback');
        if (existingError) {
            existingError.remove();
        }
    }

    /**
     * Setup validation for an input element
     * @param {HTMLElement} input - The input element to setup validation for
     */
    setupValidation(input) {
        const fieldType = input.getAttribute('data-field-type');
        if (!fieldType) return;

        const maxLength = input.getAttribute('maxlength');

        // Attach event listeners
        const handleInput = () => {
            const normalizedValue = this.normalizeText(input.value, maxLength);
            input.value = normalizedValue;

            const validation = this.validateByType(normalizedValue, fieldType);
            if (!validation.isValid) {
                this.showValidationError(input, validation.errorMessage);
            } else {
                this.clearValidationError(input);
            }
        };

        input.addEventListener('input', handleInput);
        input.addEventListener('blur', handleInput);

        // Mark as setup to prevent duplicate listeners
        input.setAttribute('data-validation-setup', 'true');
    }

    /**
     * Setup validation for all inputs with data-field-type attribute
     * @param {string} selector - CSS selector for inputs (default: all inputs with data-field-type)
     */
    setupAllValidations(selector = 'input[type="text"][data-field-type]') {
        document.querySelectorAll(selector).forEach(input => {
            if (!input.hasAttribute('data-validation-setup')) {
                this.setupValidation(input);
            }
        });
    }

    /**
     * Setup validation for dynamically added inputs
     * Call this after adding new input elements to the DOM
     * @param {string} containerSelector - Selector for the container that may have new inputs
     */
    setupDynamicValidations(containerSelector = 'body') {
        setTimeout(() => {
            this.setupAllValidations(`${containerSelector} input[type="text"][data-field-type]`);
        }, 100);
    }
}

// Create global instance
const inputValidator = new InputValidator();

// Auto-setup on DOM ready
document.addEventListener('DOMContentLoaded', function() {
    inputValidator.setupAllValidations();
});

// Export for module usage (if using modules)
if (typeof module !== 'undefined' && module.exports) {
    module.exports = InputValidator;
}
