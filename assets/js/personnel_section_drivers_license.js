/**
 * Personnel Drivers License Section JavaScript
 * Handles form functionality, validation, and dynamic row management
 */

class DriversLicenseManager {
    constructor() {
        this.container = document.getElementById('ehliyet-container');
        this.form = document.getElementById('ehliyet-form');
        this.init();
    }

    init() {
        this.bindEvents();
        this.addValidationToExistingRows();
    }

    bindEvents() {
        // Form submission validation
        if (this.form) {
            this.form.addEventListener('submit', (e) => this.validateForm(e));
        }

        // Add button event
        const addBtn = document.querySelector('.add-btn');
        if (addBtn) {
            addBtn.addEventListener('click', () => this.addLicenseRow());
        }
    }

    addLicenseRow() {
        const index = this.container.querySelectorAll('.ehliyet-row').length;
        
        const newRow = document.createElement('div');
        newRow.className = 'ehliyet-row border rounded p-3 mb-3 bg-light';
        newRow.setAttribute('data-index', index);
        
        newRow.innerHTML = this.generateRowHTML(index);
        
        this.container.appendChild(newRow);
        
        // Add validation listeners to new row
        this.addValidationListeners(newRow);
        
        // Update all indices
        this.updateIndices();
        
        // Scroll to new row
        newRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    generateRowHTML(index) {
        const today = new Date().toISOString().split('T')[0];
        
        return `
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Ehliyet Sınıfı <span class="text-danger">*</span></label>
                    <select name="ehliyet[${index}][ehliyet_sinifi]" required class="form-select ehliyet-sinifi">
                        <option value="">Ehliyet Sınıfı Seçin</option>
                        <option value="A1">A1 - Motosiklet (125cc)</option>
                        <option value="A2">A2 - Motosiklet (35kW)</option>
                        <option value="B">B - Otomobil</option>
                        <option value="C">C - Kamyon</option>
                        <option value="D">D - Minibüs</option>
                        <option value="E">E - Çekici</option>
                        <option value="F">F - Traktör</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Veriliş Tarihi <span class="text-danger">*</span></label>
                    <input type="date" name="ehliyet[${index}][verilis_tarihi]" required class="form-control verilis-tarihi" max="${today}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Geçerlilik Tarihi <span class="text-danger">*</span></label>
                    <input type="date" name="ehliyet[${index}][gecerlilik_tarihi]" required class="form-control gecerlilik-tarihi">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Ehliyet Numarası</label>
                    <input type="text" name="ehliyet[${index}][ehliyet_no]" placeholder="Ehliyet numarası" class="form-control ehliyet-no" maxlength="20">
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <button type="button" class="btn btn-outline-danger btn-sm remove-btn" title="Bu ehliyet bilgisini sil">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
        `;
    }

    removeLicenseRow(button) {
        if (confirm('Bu ehliyet bilgisini silmek istediğinizden emin misiniz?')) {
            button.closest('.ehliyet-row').remove();
            this.updateIndices();
        }
    }

    updateIndices() {
        const rows = this.container.querySelectorAll('.ehliyet-row');
        rows.forEach((row, index) => {
            row.setAttribute('data-index', index);
            
            // Update name attributes
            const inputs = row.querySelectorAll('input, select');
            inputs.forEach(input => {
                const fieldName = input.name.match(/\[([^\]]+)\]$/)[1];
                input.name = `ehliyet[${index}][${fieldName}]`;
            });
        });
    }

    addValidationListeners(row) {
        const verilisTarihi = row.querySelector('.verilis-tarihi');
        const gecerlilikTarihi = row.querySelector('.gecerlilik-tarihi');
        const removeBtn = row.querySelector('.remove-btn');
        
        // Date validation
        if (verilisTarihi && gecerlilikTarihi) {
            verilisTarihi.addEventListener('change', () => this.validateDates(verilisTarihi, gecerlilikTarihi));
            gecerlilikTarihi.addEventListener('change', () => this.validateDates(verilisTarihi, gecerlilikTarihi));
        }
        
        // Remove button event
        if (removeBtn) {
            removeBtn.addEventListener('click', () => this.removeLicenseRow(removeBtn));
        }
        
        // Real-time validation feedback
        this.addRealTimeValidation(row);
    }

    validateDates(verilisInput, gecerlilikInput) {
        if (verilisInput.value && gecerlilikInput.value) {
            const verilisDate = new Date(verilisInput.value);
            const gecerlilikDate = new Date(gecerlilikInput.value);
            
            if (verilisDate > gecerlilikDate) {
                this.showFieldError(verilisInput, 'Veriliş tarihi geçerlilik tarihinden sonra olamaz');
                this.showFieldError(gecerlilikInput, 'Geçerlilik tarihi veriliş tarihinden önce olamaz');
                return false;
            } else {
                this.clearFieldError(verilisInput);
                this.clearFieldError(gecerlilikInput);
            }
        }
        return true;
    }

    addRealTimeValidation(row) {
        const requiredFields = row.querySelectorAll('[required]');
        
        requiredFields.forEach(field => {
            field.addEventListener('blur', () => this.validateField(field));
            field.addEventListener('input', () => this.clearFieldError(field));
        });
    }

    validateField(field) {
        if (field.hasAttribute('required') && !field.value.trim()) {
            this.showFieldError(field, 'Bu alan zorunludur');
            return false;
        }
        
        // Specific field validations
        if (field.classList.contains('ehliyet-sinifi') && field.value === '') {
            this.showFieldError(field, 'Lütfen ehliyet sınıfı seçin');
            return false;
        }
        
        if (field.classList.contains('verilis-tarihi') && field.value) {
            const selectedDate = new Date(field.value);
            const today = new Date();
            if (selectedDate > today) {
                this.showFieldError(field, 'Veriliş tarihi bugünden sonra olamaz');
                return false;
            }
        }
        
        this.clearFieldError(field);
        return true;
    }

    showFieldError(field, message) {
        this.clearFieldError(field);
        
        const errorDiv = document.createElement('div');
        errorDiv.className = 'invalid-feedback d-block';
        errorDiv.textContent = message;
        
        field.parentNode.appendChild(errorDiv);
        field.classList.add('is-invalid');
    }

    clearFieldError(field) {
        const existingError = field.parentNode.querySelector('.invalid-feedback');
        if (existingError) {
            existingError.remove();
        }
        field.classList.remove('is-invalid');
    }

    addValidationToExistingRows() {
        const existingRows = this.container.querySelectorAll('.ehliyet-row');
        existingRows.forEach(row => {
            this.addValidationListeners(row);
        });
    }

    validateForm(e) {
        const rows = this.container.querySelectorAll('.ehliyet-row');
        let isValid = true;
        
        // Clear all previous errors
        this.clearAllErrors();
        
        if (rows.length === 0) {
            alert('En az bir ehliyet bilgisi eklemelisiniz.');
            e.preventDefault();
            return false;
        }
        
        rows.forEach((row, index) => {
            const sinif = row.querySelector('.ehliyet-sinifi');
            const verilis = row.querySelector('.verilis-tarihi');
            const gecerlilik = row.querySelector('.gecerlilik-tarihi');
            
            // Validate required fields
            if (!this.validateField(sinif) || !this.validateField(verilis) || !this.validateField(gecerlilik)) {
                isValid = false;
            }
            
            // Validate dates
            if (sinif.value && verilis.value && gecerlilik.value) {
                if (!this.validateDates(verilis, gecerlilik)) {
                    isValid = false;
                }
            }
        });
        
        if (!isValid) {
            e.preventDefault();
            alert('Lütfen tüm hataları düzeltin ve tekrar deneyin.');
            return false;
        }
        
        return true;
    }

    clearAllErrors() {
        const errorDivs = document.querySelectorAll('.invalid-feedback');
        errorDivs.forEach(error => error.remove());
        
        const fields = document.querySelectorAll('.ehliyet-row input, .ehliyet-row select');
        fields.forEach(field => {
            field.classList.remove('is-invalid');
        });
    }

    // Utility methods
    showSuccessMessage(message) {
        this.showMessage(message, 'success');
    }

    showErrorMessage(message) {
        this.showMessage(message, 'error');
    }

    showMessage(message, type) {
        const messageDiv = document.createElement('div');
        messageDiv.className = `alert alert-${type === 'success' ? 'primary' : 'dark'} alert-dismissible fade show`;
        messageDiv.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'}"></i> ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        const form = document.querySelector('#ehliyet-form');
        form.insertBefore(messageDiv, form.firstChild);
        
        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (messageDiv.parentNode) {
                messageDiv.remove();
            }
        }, 5000);
    }
}

// Global instance
let driversLicenseManager;

// Global functions for HTML onclick compatibility
function addEhliyet() {
    if (driversLicenseManager) {
        driversLicenseManager.addLicenseRow();
    }
}

function removeEhliyet(button) {
    if (driversLicenseManager) {
        driversLicenseManager.removeLicenseRow(button);
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    driversLicenseManager = new DriversLicenseManager();
});

// Export for potential external use
if (typeof module !== 'undefined' && module.exports) {
    module.exports = DriversLicenseManager;
}
