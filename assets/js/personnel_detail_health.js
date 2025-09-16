/**
 * Personnel Health Detail JavaScript
 * Handles interactive functionality for health information management
 */

// Global variables
let healthData = [];
let currentEditIndex = -1;

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initializeHealthPage();
});

/**
 * Initialize the health page
 */
function initializeHealthPage() {
    // Load existing health data if available
    loadHealthData();
    
    // Set up event listeners
    setupEventListeners();
    
    // Initialize tooltips or other UI enhancements
    initializeUIEnhancements();
}

/**
 * Load health data from the page
 */
function loadHealthData() {
    const container = document.getElementById('health-conditions-container');
    if (!container) return;
    
    const items = container.querySelectorAll('.health-condition-item');
    healthData = [];
    
    items.forEach((item, index) => {
        const dataIndex = item.getAttribute('data-index');
        if (dataIndex !== null) {
            const conditionData = extractHealthDataFromDOM(item);
            healthData.push(conditionData);
        }
    });
    
    console.log('Health data loaded:', healthData);
}

/**
 * Extract health data from DOM element
 */
function extractHealthDataFromDOM(element) {
    const hastalikElement = element.querySelector('.detail-row:nth-child(1) span');
    const ilacElement = element.querySelector('.detail-row:nth-child(2) span');
    const aciklamaElement = element.querySelector('.detail-row:nth-child(3) span');
    
    return {
        hastalik_adi: hastalikElement ? hastalikElement.textContent.trim() : '',
        ilac_adi: ilacElement ? ilacElement.textContent.trim() : '',
        aciklama: aciklamaElement ? aciklamaElement.textContent.trim() : ''
    };
}

/**
 * Set up event listeners
 */
function setupEventListeners() {
    // Modal close on outside click
    window.addEventListener('click', function(event) {
        const modal = document.getElementById('healthModal');
        if (event.target === modal) {
            closeHealthModal();
        }
    });
    
    // Escape key to close modal
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeHealthModal();
        }
    });
}

/**
 * Initialize UI enhancements
 */
function initializeUIEnhancements() {
    // Add hover effects to health condition items
    const healthItems = document.querySelectorAll('.health-condition-item');
    healthItems.forEach(item => {
        item.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-2px)';
        });
        
        item.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
    
    // Add loading states to buttons
    const buttons = document.querySelectorAll('button');
    buttons.forEach(button => {
        button.addEventListener('click', function() {
            if (this.type === 'submit') {
                this.style.opacity = '0.7';
                this.disabled = true;
            }
        });
    });
}

/**
 * Show add health form modal
 */
function showAddHealthForm() {
    currentEditIndex = -1;
    document.getElementById('modalTitle').textContent = 'Sağlık Bilgisi Ekle';
    document.getElementById('healthForm').reset();
    document.getElementById('healthIndex').value = '';
    
    // Clear any previous error states
    clearFormErrors();
    
    // Show modal
    document.getElementById('healthModal').style.display = 'block';
    
    // Focus on first input
    setTimeout(() => {
        document.getElementById('hastalik_adi').focus();
    }, 100);
}

/**
 * Show edit health form modal
 */
function editHealthCondition(index) {
    currentEditIndex = index;
    document.getElementById('modalTitle').textContent = 'Sağlık Bilgisi Düzenle';
    
    // Load existing data
    if (healthData[index]) {
        const data = healthData[index];
        document.getElementById('hastalik_adi').value = data.hastalik_adi || '';
        document.getElementById('ilac_adi').value = data.ilac_adi || '';
        document.getElementById('aciklama').value = data.aciklama || '';
    }
    
    document.getElementById('healthIndex').value = index;
    
    // Clear any previous error states
    clearFormErrors();
    
    // Show modal
    document.getElementById('healthModal').style.display = 'block';
    
    // Focus on first input
    setTimeout(() => {
        document.getElementById('hastalik_adi').focus();
    }, 100);
}

/**
 * Close health modal
 */
function closeHealthModal() {
    document.getElementById('healthModal').style.display = 'none';
    
    // Reset form
    document.getElementById('healthForm').reset();
    currentEditIndex = -1;
    
    // Re-enable submit button
    const submitBtn = document.querySelector('#healthForm button[type="submit"]');
    if (submitBtn) {
        submitBtn.style.opacity = '1';
        submitBtn.disabled = false;
    }
}

/**
 * Save health condition
 */
function saveHealthCondition(event) {
    event.preventDefault();
    
    // Validate form
    if (!validateHealthForm()) {
        return false;
    }
    
    // Get form data
    const formData = {
        hastalik_adi: document.getElementById('hastalik_adi').value.trim(),
        ilac_adi: document.getElementById('ilac_adi').value.trim(),
        aciklama: document.getElementById('aciklama').value.trim()
    };
    
    // Show loading state
    const submitBtn = document.querySelector('#healthForm button[type="submit"]');
    const originalText = submitBtn.textContent;
    submitBtn.textContent = 'Kaydediliyor...';
    submitBtn.disabled = true;
    
    // Simulate save operation (replace with actual AJAX call)
    setTimeout(() => {
        if (currentEditIndex >= 0) {
            // Update existing
            healthData[currentEditIndex] = formData;
            updateHealthConditionInDOM(currentEditIndex, formData);
        } else {
            // Add new
            const newIndex = healthData.length;
            healthData.push(formData);
            addHealthConditionToDOM(newIndex, formData);
        }
        
        // Close modal
        closeHealthModal();
        
        // Show success message
        showNotification('Sağlık bilgisi başarıyla kaydedildi.', 'success');
        
        // Reset button
        submitBtn.textContent = originalText;
        submitBtn.disabled = false;
    }, 1000);
    
    return false;
}

/**
 * Validate health form
 */
function validateHealthForm() {
    clearFormErrors();
    
    let isValid = true;
    const hastalikInput = document.getElementById('hastalik_adi');
    const ilacInput = document.getElementById('ilac_adi');
    
    // Validate required fields
    if (!hastalikInput.value.trim()) {
        showFieldError(hastalikInput, 'Hastalık/Allerji alanı zorunludur.');
        isValid = false;
    }
    
    // Validate field lengths
    if (hastalikInput.value.trim().length > 100) {
        showFieldError(hastalikInput, 'Hastalık/Allerji alanı 100 karakterden uzun olamaz.');
        isValid = false;
    }
    
    if (ilacInput.value.trim().length > 100) {
        showFieldError(ilacInput, 'İlaç alanı 100 karakterden uzun olamaz.');
        isValid = false;
    }
    
    return isValid;
}

/**
 * Show field error
 */
function showFieldError(input, message) {
    const errorDiv = document.createElement('div');
    errorDiv.className = 'field-error';
    errorDiv.textContent = message;
    errorDiv.style.color = '#dc3545';
    errorDiv.style.fontSize = '12px';
    errorDiv.style.marginTop = '5px';
    
    input.parentNode.appendChild(errorDiv);
    input.style.borderColor = '#dc3545';
}

/**
 * Clear form errors
 */
function clearFormErrors() {
    // Remove error messages
    const errorDivs = document.querySelectorAll('.field-error');
    errorDivs.forEach(div => div.remove());
    
    // Reset border colors
    const inputs = document.querySelectorAll('#healthForm input, #healthForm textarea');
    inputs.forEach(input => {
        input.style.borderColor = '#e9ecef';
    });
}

/**
 * Update health condition in DOM
 */
function updateHealthConditionInDOM(index, data) {
    const container = document.getElementById('health-conditions-container');
    const existingItem = container.querySelector(`[data-index="${index}"]`);
    
    if (existingItem) {
        // Update existing item
        const hastalikSpan = existingItem.querySelector('.detail-row:nth-child(1) span');
        const ilacSpan = existingItem.querySelector('.detail-row:nth-child(2) span');
        const aciklamexample_companyan = existingItem.querySelector('.detail-row:nth-child(3) span');
        
        if (hastalikSpan) hastalikSpan.textContent = data.hastalik_adi;
        if (ilacSpan) ilacSpan.textContent = data.ilac_adi;
        if (aciklamexample_companyan) aciklamexample_companyan.textContent = data.aciklama;
    }
}

/**
 * Add new health condition to DOM
 */
function addHealthConditionToDOM(index, data) {
    const container = document.getElementById('health-conditions-container');
    
    // Remove no-data message if exists
    const noData = container.querySelector('.no-data');
    if (noData) {
        noData.remove();
    }
    
    // Create new item
    const newItem = document.createElement('div');
    newItem.className = 'health-condition-item';
    newItem.setAttribute('data-index', index);
    
    newItem.innerHTML = `
        <div class="condition-header">
            <h4>Hastalık/Allerji #${index + 1}</h4>
            <button class="btn-edit" onclick="editHealthCondition(${index})">
                <i class="fa-solid fa-edit"></i>
            </button>
        </div>
        
        <div class="condition-details">
            <div class="detail-row">
                <label>Hastalık/Allerji:</label>
                <span>${escapeHtml(data.hastalik_adi)}</span>
            </div>
            ${data.ilac_adi ? `
            <div class="detail-row">
                <label>Kullanılan İlaç:</label>
                <span>${escapeHtml(data.ilac_adi)}</span>
            </div>
            ` : ''}
            ${data.aciklama ? `
            <div class="detail-row">
                <label>Açıklama:</label>
                <span>${escapeHtml(data.aciklama)}</span>
            </div>
            ` : ''}
        </div>
    `;
    
    // Add to container
    container.appendChild(newItem);
    
    // Add hover effects
    newItem.addEventListener('mouseenter', function() {
        this.style.transform = 'translateY(-2px)';
    });
    
    newItem.addEventListener('mouseleave', function() {
        this.style.transform = 'translateY(0)';
    });
}

/**
 * Escape HTML to prevent XSS
 */
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/**
 * Show notification
 */
function showNotification(message, type = 'info') {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 20px;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        z-index: 10000;
        max-width: 300px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        transform: translateX(100%);
        transition: transform 0.3s ease;
    `;
    
    // Set background color based on type
    switch (type) {
        case 'success':
            notification.style.background = '#28a745';
            break;
        case 'error':
            notification.style.background = '#dc3545';
            break;
        case 'warning':
            notification.style.background = '#ffc107';
            notification.style.color = '#212529';
            break;
        default:
            notification.style.background = '#17a2b8';
    }
    
    notification.textContent = message;
    
    // Add to page
    document.body.appendChild(notification);
    
    // Animate in
    setTimeout(() => {
        notification.style.transform = 'translateX(0)';
    }, 100);
    
    // Remove after delay
    setTimeout(() => {
        notification.style.transform = 'translateX(100%)';
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    }, 3000);
}

/**
 * Delete health condition
 */
function deleteHealthCondition(index) {
    if (confirm('Bu sağlık bilgisini silmek istediğinizden emin misiniz?')) {
        // Remove from data array
        healthData.splice(index, 1);
        
        // Remove from DOM
        const container = document.getElementById('health-conditions-container');
        const item = container.querySelector(`[data-index="${index}"]`);
        if (item) {
            item.remove();
        }
        
        // Reindex remaining items
        const remainingItems = container.querySelectorAll('.health-condition-item');
        remainingItems.forEach((item, newIndex) => {
            item.setAttribute('data-index', newIndex);
            const header = item.querySelector('h4');
            if (header) {
                header.textContent = `Hastalık/Allerji #${newIndex + 1}`;
            }
            const editBtn = item.querySelector('.btn-edit');
            if (editBtn) {
                editBtn.onclick = () => editHealthCondition(newIndex);
            }
        });
        
        // Show no-data message if no items left
        if (remainingItems.length === 0) {
            container.innerHTML = `
                <div class="no-data">
                    <i class="fa-solid fa-info-circle"></i>
                    <p>Bu personelin sağlık bilgisi bulunmamaktadır.</p>
                </div>
            `;
        }
        
        showNotification('Sağlık bilgisi başarıyla silindi.', 'success');
    }
}

/**
 * Export health data
 */
function exportHealthData() {
    if (healthData.length === 0) {
        showNotification('Dışa aktarılacak veri bulunamadı.', 'warning');
        return;
    }
    
    // Create CSV content
    let csvContent = 'Hastalık/Allerji,İlaç,Açıklama\n';
    healthData.forEach(item => {
        csvContent += `"${item.hastalik_adi}","${item.ilac_adi}","${item.aciklama}"\n`;
    });
    
    // Create download link
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', `saglik_bilgileri_${new Date().toISOString().split('T')[0]}.csv`);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    showNotification('Sağlık verileri başarıyla dışa aktarıldı.', 'success');
}

// Export functions for global access
window.showAddHealthForm = showAddHealthForm;
window.editHealthCondition = editHealthCondition;
window.closeHealthModal = closeHealthModal;
window.saveHealthCondition = saveHealthCondition;
window.deleteHealthCondition = deleteHealthCondition;
window.exportHealthData = exportHealthData;
