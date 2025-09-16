/**
 * Personnel Section Assets JavaScript
 * Handles zimmet (asset assignment) functionality
 */

// Global variable for zimmet row index
let zimmetRowIndex = 0;

document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM Content Loaded - Initializing personnel section assets');
    
    // Initialize existing rows
    initializeExistingRows();
    
    // Set today's date for existing empty zimmet date fields
    setTodayDate();
    
    // Add zimmet button event
    const addZimmetBtn = document.getElementById('add-zimmet-btn');

    if (addZimmetBtn) {
        console.log('Add zimmet button found, adding event listener');

        addZimmetBtn.addEventListener('click', function(e) {
            console.log('Add zimmet button clicked');

            e.preventDefault();
            e.stopPropagation();

            try {
                const result = addZimmetRow();
                if (result) {
                    console.log('Zimmet row added successfully');
                } else {
                    console.error('Failed to add zimmet row');
                }
            } catch (error) {
                console.error('Error in addZimmetRow:', error);
            }

            return false;
        });

        console.log('Event listener added to add zimmet button');
    } else {
        console.error('Add zimmet button not found - check HTML structure');
    }
    
    // Delete zimmet button events (delegated)
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('delete-zimmet-btn')) {
        
            e.preventDefault();
            e.stopPropagation();
            deleteZimmetRow(e.target);
        }
    });
    
    // Monitor form submission attempts
    const form = document.querySelector('form');
    if (form) {
        console.log('Form found, monitoring submissions');
        
        // Handle form submission
        form.addEventListener('submit', function(e) {
            console.log('Form submit event triggered - checking if intentional');
            // Only allow submission if validateForm() returns true
            if (!validateForm()) {
                console.log('Form submission blocked by validation');
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
            console.log('Form submission allowed');
        });
        
        // Handle save button specifically
        const saveButton = form.querySelector('button[type="submit"]');
        if (saveButton) {
            console.log('Save button found, adding specific handler');
            saveButton.addEventListener('click', function(e) {
                console.log('Save button clicked - this should submit the form');
                // Let the form submit event handle validation
            });
        }
    }
    
    console.log('Personnel section assets initialization complete');
    

});

/**
 * Initialize existing zimmet rows
 */
function initializeExistingRows() {
    const existingRows = document.querySelectorAll('.zimmet-row');
    if (existingRows.length > 0) {
        zimmetRowIndex = existingRows.length;
    }
    console.log('Initialized with', zimmetRowIndex, 'existing rows');
}

/**
 * Add new zimmet row
 */
function addZimmetRow() {
    console.log('addZimmetRow function called');

    const container = document.getElementById('zimmet-container');
    const demirbasOptions = document.getElementById('demirbas-options');

    console.log('Container found:', !!container);
    console.log('Demirbas options found:', !!demirbasOptions);

    if (!container) {
        console.error('Zimmet container not found');
        alert('Hata: Zimmet container bulunamadı. Sayfa yapısını kontrol edin.');
        return false;
    }

    if (!demirbasOptions) {
        console.error('Demirbas options not found');
        alert('Hata: Demirbaş seçenekleri bulunamadı. Sayfa yapısını kontrol edin.');
        return false;
    }

    // Get the actual option elements
    const optionElements = demirbasOptions.querySelectorAll('option');

    console.log('Option elements found:', optionElements.length);

    if (optionElements.length === 0) {
        console.error('No option elements found in demirbas-options');
        alert('Hata: Demirbaş seçenekleri yüklenmemiş. Sayfayı yeniden yükleyin.');
        return false;
    }

    // Build the options HTML manually
    let optionsHTML = '';
    optionElements.forEach((option) => {
        optionsHTML += option.outerHTML;
    });
    
    const newRow = document.createElement('div');
    newRow.className = 'zimmet-row border rounded p-3 mb-3 bg-light';
    newRow.setAttribute('data-row-index', zimmetRowIndex);
    
    newRow.innerHTML = `
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-bold">Demirbaş <span class="text-danger">*</span></label>
                <select name="zimmet[${zimmetRowIndex}][demirbasid]" class="form-select" required>
                    ${optionsHTML}
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Zimmet Tarihi <span class="text-danger">*</span></label>
                <input type="date" name="zimmet[${zimmetRowIndex}][zimmet_tarihi]" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">İade Tarihi</label>
                <input type="date" name="zimmet[${zimmetRowIndex}][iade_tarihi]" class="form-control">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="button" class="btn btn-outline-danger w-100 delete-zimmet-btn" data-action="delete">
                    <i class="fas fa-trash me-1"></i>Sil
                </button>
            </div>
        </div>
    `;
    
    container.appendChild(newRow);
    zimmetRowIndex++;

    console.log('New zimmet row added to container, current row index:', zimmetRowIndex);

    // Set today's date for the new row
    setTimeout(() => {
        const newDateInput = newRow.querySelector('input[name*="[zimmet_tarihi]"]');
        if (newDateInput) {
            newDateInput.value = new Date().toISOString().split('T')[0];
            console.log('Date set for new zimmet row');
        } else {
            console.error('Could not find date input in new row');
        }
    }, 100);

    console.log('Zimmet row addition completed successfully');

    // Return true to indicate success
    return true;
}

/**
 * Delete zimmet row
 */
function deleteZimmetRow(button) {
    const row = button.closest('.zimmet-row');
    if (row) {
        row.remove();
        console.log('Zimmet row deleted');
    }
}

/**
 * Form validation
 */
function validateForm() {
    const zimmetRows = document.querySelectorAll('.zimmet-row');
    let isValid = true;
    let errorMessage = '';
    
    console.log('Validating form with', zimmetRows.length, 'rows');

    // Removed: Check if at least one zimmet row exists (constraint removed)
    // if (zimmetRows.length === 0) {
    //     errorMessage = 'En az bir zimmet kaydı eklemelisiniz.';
    //     isValid = false;
    // }
    
    // Validate each row
    zimmetRows.forEach((row, index) => {
        const demirbasSelect = row.querySelector('select[name*="[demirbasid]"]');
        const zimmetDate = row.querySelector('input[name*="[zimmet_tarihi]"]');
        const iadeDate = row.querySelector('input[name*="[iade_tarihi]"]');
        
        console.log(`Row ${index + 1} validation:`, {
            demirbasValue: demirbasSelect?.value,
            demirbasValueType: typeof demirbasSelect?.value,
            zimmetDateValue: zimmetDate?.value,
            iadeDateValue: iadeDate?.value
        });
        
        // Check required fields - more flexible validation
        if (!demirbasSelect || !demirbasSelect.value || demirbasSelect.value === '0' || demirbasSelect.value === '' || demirbasSelect.value === null) {
            errorMessage = `Satır ${index + 1}: Geçerli bir demirbaş seçimi zorunludur.`;
            isValid = false;
            console.log(`Row ${index + 1} failed: demirbaş not selected`);
        }
        
        if (!zimmetDate || !zimmetDate.value) {
            errorMessage = `Satır ${index + 1}: Zimmet tarihi zorunludur.`;
            isValid = false;
            console.log(`Row ${index + 1} failed: zimmet tarihi missing`);
        }
        
        // Check date logic
        if (zimmetDate && zimmetDate.value && iadeDate && iadeDate.value) {
            if (new Date(iadeDate.value) <= new Date(zimmetDate.value)) {
                errorMessage = `Satır ${index + 1}: İade tarihi zimmet tarihinden sonra olmalıdır.`;
                isValid = false;
                console.log(`Row ${index + 1} failed: iade tarihi logic error`);
            }
        }
    });
    
    if (!isValid) {
        console.log('Validation failed:', errorMessage);
        alert('Lütfen aşağıdaki hataları düzeltin:\n\n' + errorMessage);
        return false;
    }
    
    // Additional validation: ensure no duplicate demirbas assignments
    const selectedDemirbas = [];
    zimmetRows.forEach((row, index) => {
        const demirbasSelect = row.querySelector('select[name*="[demirbasid]"]');
        if (demirbasSelect && demirbasSelect.value && demirbasSelect.value !== '0' && demirbasSelect.value !== '') {
            if (selectedDemirbas.includes(demirbasSelect.value)) {
                errorMessage = `Aynı demirbaş birden fazla kez atanamaz. Satır ${index + 1} ve önceki satırlardan birinde aynı demirbaş seçilmiş.`;
                isValid = false;
                console.log(`Row ${index + 1} failed: duplicate demirbaş`);
            } else {
                selectedDemirbas.push(demirbasSelect.value);
            }
        }
    });
    
    if (!isValid) {
        console.log('Duplicate validation failed:', errorMessage);
        alert('Lütfen aşağıdaki hataları düzeltin:\n\n' + errorMessage);
        return false;
    }
    
    console.log('Form validation passed successfully');
    return true;
}

/**
 * Set today's date for zimmet date fields
 */
function setTodayDate() {
    const today = new Date().toISOString().split('T')[0];
    const zimmetDateInputs = document.querySelectorAll('input[name*="[zimmet_tarihi]"]');
    zimmetDateInputs.forEach(input => {
        if (!input.value) {
            input.value = today;
        }
    });
}
