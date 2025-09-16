/**
 * Personnel Detail Certificates Section JavaScript
 * Handles interactive features and animations for the certificates section
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize the certificates section
    initCertificatesSection();
    
    // Add smooth scrolling for anchor links
    addSmoothScrolling();
    
    // Add hover effects for certificate cards
    addCertificateCardHoverEffects();
    
    // Add accessibility features
    addAccessibilityFeatures();
    
    // Add responsive behavior
    addResponsiveBehavior();
    
    // Add search functionality
    addSearchFunctionality();
});

/**
 * Initialize the certificates section with basic functionality
 */
function initCertificatesSection() {
    console.log('Personnel Detail Certificates Section initialized');
    
    // Add loading states to action buttons
    const actionButtons = document.querySelectorAll('.btn-primary, .btn-secondary');
    actionButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            // Add loading state for edit button
            if (this.classList.contains('btn-primary')) {
                const originalContent = this.innerHTML;
                this.innerHTML = `
                    <i class="fas fa-spinner fa-spin"></i>
                    <span>Yükleniyor...</span>
                `;
                this.disabled = true;
                
                // Remove loading state after navigation (if needed)
                setTimeout(() => {
                    this.innerHTML = originalContent;
                    this.disabled = false;
                }, 2000);
            }
        });
    });
    
    // Initialize certificate counters
    updateCertificateCounters();
}

/**
 * Update certificate counters in summary section
 */
function updateCertificateCounters() {
    const traditionalCards = document.querySelectorAll('.certificate-card.traditional');
    const freeentryCards = document.querySelectorAll('.certificate-card.freeentry');
    const totalCount = traditionalCards.length + freeentryCards.length;
    
    // Update summary values if they exist
    const summaryItems = document.querySelectorAll('.summary-item');
    summaryItems.forEach(item => {
        const label = item.querySelector('.summary-label').textContent;
        const valueElement = item.querySelector('.summary-value');
        
        if (label.includes('Toplam')) {
            valueElement.textContent = totalCount;
        } else if (label.includes('Geleneksel')) {
            valueElement.textContent = traditionalCards.length;
        } else if (label.includes('JSON')) {
            valueElement.textContent = freeentryCards.length;
        }
    });
}

/**
 * Add smooth scrolling behavior for anchor links
 */
function addSmoothScrolling() {
    const links = document.querySelectorAll('a[href^="#"]');
    links.forEach(link => {
        link.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            if (href !== '#') {
                const targetElement = document.querySelector(href);
                if (targetElement) {
                    e.preventDefault();
                    targetElement.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            }
        });
    });
}

/**
 * Add enhanced hover effects for certificate cards
 */
function addCertificateCardHoverEffects() {
    const certificateCards = document.querySelectorAll('.certificate-card');
    
    certificateCards.forEach(card => {
        // Add ripple effect on hover
        card.addEventListener('mouseenter', function() {
            if (!this.querySelector('.ripple-effect')) {
                const ripple = document.createElement('span');
                ripple.className = 'ripple-effect';
                ripple.style.cssText = `
                    position: absolute;
                    width: 100%;
                    height: 100%;
                    background: rgba(102, 126, 234, 0.1);
                    border-radius: 10px;
                    transform: scale(0);
                    animation: rippleExpand 0.6s ease-out;
                    pointer-events: none;
                    z-index: 1;
                `;
                
                this.style.position = 'relative';
                this.appendChild(ripple);
                
                setTimeout(() => {
                    if (ripple.parentNode) {
                        ripple.remove();
                    }
                }, 600);
            }
        });
        
        // Add click effect
        card.addEventListener('click', function(e) {
            // Add click animation
            this.style.transform = 'scale(0.98)';
            setTimeout(() => {
                this.style.transform = '';
            }, 150);
        });
        
        // Add keyboard navigation support
        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
}

/**
 * Add accessibility features
 */
function addAccessibilityFeatures() {
    const certificateCards = document.querySelectorAll('.certificate-card');
    
    certificateCards.forEach((card, index) => {
        // Add ARIA labels
        const heading = card.querySelector('h4');
        if (heading) {
            card.setAttribute('role', 'button');
            card.setAttribute('tabindex', '0');
            card.setAttribute('aria-label', `Sertifika: ${heading.textContent}`);
        }
        
        // Add focus indicators
        card.addEventListener('focusin', function() {
            this.style.outline = '2px solid #667eea';
            this.style.outlineOffset = '2px';
        });
        
        card.addEventListener('focusout', function() {
            this.style.outline = 'none';
        });
    });
    
    // Add skip links for keyboard navigation
    addSkipLinks();
}

/**
 * Add skip links for better keyboard navigation
 */
function addSkipLinks() {
    const skipLinksContainer = document.createElement('div');
    skipLinksContainer.className = 'skip-links';
    skipLinksContainer.innerHTML = `
        <a href="#main-content" class="skip-link">Ana içeriğe geç</a>
        <a href="#certificates-container" class="skip-link">Sertifikalara geç</a>
        <a href="#section-actions" class="skip-link">İşlemlere geç</a>
    `;
    
    document.body.insertBefore(skipLinksContainer, document.body.firstChild);
    
    // Add CSS for skip links
    const style = document.createElement('style');
    style.textContent = `
        .skip-links {
            position: absolute;
            top: -40px;
            left: 6px;
            z-index: 1000;
        }
        
        .skip-link {
            position: absolute;
            top: 0;
            left: 0;
            background: #667eea;
            color: white;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 500;
            transform: translateY(-100%);
            transition: transform 0.3s ease;
        }
        
        .skip-link:focus {
            transform: translateY(0);
        }
    `;
    document.head.appendChild(style);
}

/**
 * Add responsive behavior for mobile devices
 */
function addResponsiveBehavior() {
    // Handle mobile menu toggle if needed
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', function() {
            const certificatesContainer = document.querySelector('.certificates-container');
            certificatesContainer.classList.toggle('mobile-expanded');
        });
    }
    
    // Add touch support for mobile devices
    let touchStartY = 0;
    let touchEndY = 0;
    
    document.addEventListener('touchstart', function(e) {
        touchStartY = e.changedTouches[0].screenY;
    });
    
    document.addEventListener('touchend', function(e) {
        touchEndY = e.changedTouches[0].screenY;
        handleSwipe();
    });
    
    function handleSwipe() {
        const swipeThreshold = 50;
        const diff = touchStartY - touchEndY;
        
        if (Math.abs(diff) > swipeThreshold) {
            if (diff > 0) {
                // Swipe up - could be used for quick actions
                console.log('Swipe up detected');
            } else {
                // Swipe down - could be used for navigation
                console.log('Swipe down detected');
            }
        }
    }
}

/**
 * Add search functionality for certificates
 */
function addSearchFunctionality() {
    const searchContainer = document.createElement('div');
    searchContainer.className = 'search-container';
    searchContainer.innerHTML = `
        <div class="search-wrapper">
            <input type="text" id="certificate-search" placeholder="Sertifikalarda ara..." class="search-input">
            <button type="button" id="clear-search" class="clear-search-btn">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="search-filters">
            <button type="button" class="filter-btn active" data-filter="all">Tümü</button>
            <button type="button" class="filter-btn" data-filter="traditional">Geleneksel</button>
            <button type="button" class="filter-btn" data-filter="freeentry">JSON</button>
        </div>
    `;
    
    const sectionHeader = document.querySelector('.section-header');
    if (sectionHeader) {
        sectionHeader.parentNode.insertBefore(searchContainer, sectionHeader.nextSibling);
    }
    
    const searchInput = document.getElementById('certificate-search');
    const clearButton = document.getElementById('clear-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput && clearButton) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            filterCertificates(searchTerm, getActiveFilter());
        });
        
        clearButton.addEventListener('click', function() {
            searchInput.value = '';
            filterCertificates('', getActiveFilter());
        });
        
        filterButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                // Update active filter
                filterButtons.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                // Apply filter
                const searchTerm = searchInput.value.toLowerCase();
                filterCertificates(searchTerm, this.dataset.filter);
            });
        });
    }
}

/**
 * Get the currently active filter
 */
function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

/**
 * Filter certificates based on search term and filter
 */
function filterCertificates(searchTerm, filter) {
    const certificateCards = document.querySelectorAll('.certificate-card');
    
    certificateCards.forEach(card => {
        const text = card.textContent.toLowerCase();
        const isTraditional = card.classList.contains('traditional');
        const isFreeentry = card.classList.contains('freeentry');
        
        let shouldShow = true;
        
        // Apply search filter
        if (searchTerm && !text.includes(searchTerm)) {
            shouldShow = false;
        }
        
        // Apply type filter
        if (filter === 'traditional' && !isTraditional) {
            shouldShow = false;
        } else if (filter === 'freeentry' && !isFreeentry) {
            shouldShow = false;
        }
        
        // Show/hide card
        if (shouldShow) {
            card.style.display = 'block';
            card.style.opacity = '1';
            card.style.transform = 'scale(1)';
        } else {
            card.style.opacity = '0.3';
            card.style.transform = 'scale(0.95)';
        }
    });
    
    // Update counters for visible certificates
    updateVisibleCertificateCounters();
}

/**
 * Update counters for visible certificates only
 */
function updateVisibleCertificateCounters() {
    const visibleTraditional = document.querySelectorAll('.certificate-card.traditional[style*="opacity: 1"]').length;
    const visibleFreeentry = document.querySelectorAll('.certificate-card.freeentry[style*="opacity: 1"]').length;
    const totalVisible = visibleTraditional + visibleFreeentry;
    
    // Update summary values if they exist
    const summaryItems = document.querySelectorAll('.summary-item');
    summaryItems.forEach(item => {
        const label = item.querySelector('.summary-label').textContent;
        const valueElement = item.querySelector('.summary-value');
        
        if (label.includes('Toplam')) {
            valueElement.textContent = totalVisible;
        } else if (label.includes('Geleneksel')) {
            valueElement.textContent = visibleTraditional;
        } else if (label.includes('JSON')) {
            valueElement.textContent = visibleFreeentry;
        }
    });
}

/**
 * Add CSS animations for ripple effect
 */
function addRippleStyles() {
    if (!document.querySelector('#ripple-styles')) {
        const style = document.createElement('style');
        style.id = 'ripple-styles';
        style.textContent = `
            @keyframes rippleExpand {
                to {
                    transform: scale(1);
                    opacity: 0;
                }
            }
            
            .mobile-expanded {
                max-height: none !important;
                overflow: visible !important;
            }
            
            .certificate-card {
                position: relative;
            }
            
            .search-container {
                margin-bottom: 30px;
                padding: 20px;
                background: var(--card-background-color, #ffffff);
                border: 2px solid var(--card-border-color, #e5e7eb);
                border-radius: 12px;
            }
            
            .search-wrapper {
                display: flex;
                gap: 10px;
                margin-bottom: 15px;
            }
            
            .search-input {
                flex: 1;
                padding: 10px 15px;
                border: 2px solid var(--card-border-color, #e5e7eb);
                border-radius: 8px;
                font-size: 1rem;
                transition: all 0.3s ease;
            }
            
            .search-input:focus {
                outline: none;
                border-color: #667eea;
                box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            }
            
            .clear-search-btn {
                padding: 10px 15px;
                background: #dc3545;
                color: white;
                border: none;
                border-radius: 8px;
                cursor: pointer;
                transition: all 0.3s ease;
            }
            
            .clear-search-btn:hover {
                background: #c82333;
                transform: scale(1.05);
            }
            
            .search-filters {
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
            }
            
            .filter-btn {
                padding: 8px 16px;
                background: var(--card-border-color, #f3f4f6);
                color: var(--color, #374151);
                border: 2px solid var(--card-border-color, #e5e7eb);
                border-radius: 20px;
                cursor: pointer;
                transition: all 0.3s ease;
                font-size: 0.9rem;
                font-weight: 500;
            }
            
            .filter-btn:hover {
                border-color: #667eea;
                background: rgba(102, 126, 234, 0.1);
            }
            
            .filter-btn.active {
                background: #667eea;
                color: white;
                border-color: #667eea;
            }
        `;
        document.head.appendChild(style);
    }
}

// Initialize additional features
document.addEventListener('DOMContentLoaded', function() {
    addRippleStyles();
});

// Export functions for potential external use
window.PersonnelDetailCertificates = {
    initCertificatesSection,
    updateCertificateCounters,
    addAccessibilityFeatures,
    addSearchFunctionality,
    filterCertificates
};
