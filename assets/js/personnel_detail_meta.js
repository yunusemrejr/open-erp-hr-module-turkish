/**
 * Personnel Detail Meta Section JavaScript
 * Handles interactive features and animations for the meta section
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize the meta section
    initMetaSection();
    
    // Add smooth scrolling for anchor links
    addSmoothScrolling();
    
    // Add hover effects for info items
    addInfoItemHoverEffects();
    
    // Add accessibility features
    addAccessibilityFeatures();
    
    // Add responsive behavior
    addResponsiveBehavior();
});

/**
 * Initialize the meta section with basic functionality
 */
function initMetaSection() {
    console.log('Personnel Detail Meta Section initialized');
    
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
 * Add enhanced hover effects for info items
 */
function addInfoItemHoverEffects() {
    const infoItems = document.querySelectorAll('.info-item');
    
    infoItems.forEach(item => {
        const span = item.querySelector('span');
        if (span) {
            // Add ripple effect on hover
            item.addEventListener('mouseenter', function() {
                if (!span.querySelector('.ripple-effect')) {
                    const ripple = document.createElement('span');
                    ripple.className = 'ripple-effect';
                    ripple.style.cssText = `
                        position: absolute;
                        width: 100%;
                        height: 100%;
                        background: rgba(102, 126, 234, 0.1);
                        border-radius: 6px;
                        transform: scale(0);
                        animation: rippleExpand 0.6s ease-out;
                        pointer-events: none;
                        z-index: 1;
                    `;
                    
                    span.style.position = 'relative';
                    span.appendChild(ripple);
                    
                    setTimeout(() => {
                        if (ripple.parentNode) {
                            ripple.remove();
                        }
                    }, 600);
                }
            });
        }
    });
}

/**
 * Add accessibility features
 */
function addAccessibilityFeatures() {
    const infoSections = document.querySelectorAll('.info-section');
    
    infoSections.forEach((section, index) => {
        // Add ARIA labels
        const heading = section.querySelector('h3');
        if (heading) {
            section.setAttribute('aria-labelledby', `section-${index}`);
            heading.id = `section-${index}`;
        }
        
        // Add keyboard navigation
        section.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.focus();
            }
        });
        
        // Add focus indicators
        section.addEventListener('focusin', function() {
            this.style.outline = '2px solid #667eea';
            this.style.outlineOffset = '2px';
        });
        
        section.addEventListener('focusout', function() {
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
            const infoSections = document.querySelector('.info-sections');
            infoSections.classList.toggle('mobile-expanded');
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
            
            .info-item {
                position: relative;
            }
            
            .info-item span {
                position: relative;
                z-index: 2;
            }
        `;
        document.head.appendChild(style);
    }
}

/**
 * Handle section data indicators
 */
function updateSectionDataIndicators() {
    // This function could be used to show which sections have data
    // by making API calls or checking localStorage
    const infoSections = document.querySelectorAll('.info-section');
    
    infoSections.forEach(section => {
        // Example: Check if section has data (placeholder logic)
        const hasData = Math.random() > 0.3; // Replace with actual data check
        
        if (hasData) {
            const heading = section.querySelector('h3');
            if (heading) {
                heading.style.color = '#10b981'; // Green color for sections with data
            }
        }
    });
}

/**
 * Add print styles for better printing
 */
function addPrintStyles() {
    const style = document.createElement('style');
    style.textContent = `
        @media print {
            .back-link,
            .section-actions,
            .debug-info {
                display: none !important;
            }
            
            .info-section {
                break-inside: avoid;
                page-break-inside: avoid;
            }
            
            .section-header {
                background: #f8f9fa !important;
                color: #000 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            
            .info-item span {
                background: #f8f9fa !important;
                border: 1px solid #dee2e6 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
        }
    `;
    document.head.appendChild(style);
}

/**
 * Add search functionality for large sections
 */
function addSearchFunctionality() {
    const searchContainer = document.createElement('div');
    searchContainer.className = 'search-container';
    searchContainer.innerHTML = `
        <input type="text" id="section-search" placeholder="Bölümlerde ara..." class="search-input">
        <button type="button" id="clear-search" class="clear-search-btn">Temizle</button>
    `;
    
    const sectionHeader = document.querySelector('.section-header');
    if (sectionHeader) {
        sectionHeader.parentNode.insertBefore(searchContainer, sectionHeader.nextSibling);
    }
    
    const searchInput = document.getElementById('section-search');
    const clearButton = document.getElementById('clear-search');
    
    if (searchInput && clearButton) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const infoSections = document.querySelectorAll('.info-section');
            
            infoSections.forEach(section => {
                const text = section.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    section.style.display = 'block';
                    section.style.opacity = '1';
                } else {
                    section.style.opacity = '0.3';
                }
            });
        });
        
        clearButton.addEventListener('click', function() {
            searchInput.value = '';
            const infoSections = document.querySelectorAll('.info-section');
            infoSections.forEach(section => {
                section.style.opacity = '1';
            });
        });
    }
}

// Initialize additional features
document.addEventListener('DOMContentLoaded', function() {
    addRippleStyles();
    updateSectionDataIndicators();
    addPrintStyles();
    
    // Add search functionality for sections with many items
    const infoSections = document.querySelectorAll('.info-section');
    if (infoSections.length > 5) {
        addSearchFunctionality();
    }
});

// Export functions for potential external use
window.PersonnelDetailMeta = {
    initMetaSection,
    updateSectionDataIndicators,
    addAccessibilityFeatures,
    addSearchFunctionality
};
