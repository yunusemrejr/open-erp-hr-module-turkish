/**
 * Personnel Passport Detail JavaScript
 * Handles passport information display and security features
 */

// Initialize passport section when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    initPassportSection();
    addSecurityFeatures();
});

function initPassportSection() {
    // Initialize passport counters and status indicators
    updatePassportCounters();
    addSearchFunctionality();
}

function updatePassportCounters() {
    const passportItems = document.querySelectorAll('.passport-item');
    const totalCount = passportItems.length;
    const validCount = document.querySelectorAll('.passport-status.valid').length;
    const expiredCount = totalCount - validCount;
    
    // Update summary values if they exist
    const totalElement = document.querySelector('.summary-item:nth-child(1) .summary-value');
    const validElement = document.querySelector('.summary-item:nth-child(2) .summary-value');
    const expiredElement = document.querySelector('.summary-item:nth-child(3) .summary-value');
    
    if (totalElement) totalElement.textContent = totalCount;
    if (validElement) validElement.textContent = validCount;
    if (expiredElement) expiredElement.textContent = expiredCount;
}

function addSearchFunctionality() {
    // Create search bar for passports
    const searchContainer = document.createElement('div');
    searchContainer.className = 'search-container';
    searchContainer.style.cssText = `
        margin-bottom: 20px;
        padding: 15px;
        background: var(--card-background-color, #ffffff);
        border: 2px solid var(--card-border-color, #e5e7eb);
        border-radius: 10px;
    `;
    
    searchContainer.innerHTML = `
        <div class="search-input-group">
            <i class="fas fa-search"></i>
            <input type="text" id="passport-search" placeholder="Pasaport bilgilerinde ara..." />
        </div>
        <div class="search-filters">
            <label>
                <input type="checkbox" id="show-valid" checked> Geçerli
            </label>
            <label>
                <input type="checkbox" id="show-expired" checked> Süresi Dolmuş
            </label>
        </div>
    `;
    
    // Insert search before passport sections
    const passportSections = document.querySelector('.passport-sections');
    if (passportSections) {
        passportSections.parentNode.insertBefore(searchContainer, passportSections);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('passport-search');
    const showValidCheckbox = document.getElementById('show-valid');
    const showExpiredCheckbox = document.getElementById('show-expired');
    
    function filterPassports() {
        const searchTerm = searchInput.value.toLowerCase();
        const showValid = showValidCheckbox.checked;
        const showExpired = showExpiredCheckbox.checked;
        
        document.querySelectorAll('.passport-item').forEach(item => {
            const text = item.textContent.toLowerCase();
            const isValid = item.querySelector('.passport-status.valid') !== null;
            
            const matchesSearch = text.includes(searchTerm);
            const matchesStatus = (isValid && showValid) || (!isValid && showExpired);
            
            if (matchesSearch && matchesStatus) {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });
    }
    
    searchInput.addEventListener('input', filterPassports);
    showValidCheckbox.addEventListener('change', filterPassports);
    showExpiredCheckbox.addEventListener('change', filterPassports);
}

function addSecurityFeatures() {
    // Security features for passport data
    // Add audit logging for sensitive data access
    addAuditLogging();
}

function addAuditLogging() {
    // Log when sensitive data is viewed
    const passportItems = document.querySelectorAll('.passport-item');
    passportItems.forEach(item => {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    logSensitiveDataAccess('passport_viewed', {
                        timestamp: new Date().toISOString(),
                        userAgent: navigator.userAgent,
                        url: window.location.href
                    });
                }
            });
        });
        
        observer.observe(item);
    });
}

function logSensitiveDataAccess(action, data) {
    // Send audit log to server (if available)
    try {
        if (typeof window.logAuditEvent === 'function') {
            window.logAuditEvent(action, data);
        } else {
            // Fallback: log to console in development
            if (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1') {
                console.log('AUDIT LOG:', action, data);
            }
        }
    } catch (error) {
        // Silent fail in production
        if (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1') {
            console.error('Audit logging failed:', error);
        }
    }
}

// Export functions for potential external use
window.PassportManager = {
    initPassportSection,
    updatePassportCounters,
    addSearchFunctionality,
    addSecurityFeatures,
    logSensitiveDataAccess
};
