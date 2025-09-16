/**
 * Personnel Detail Sections Dashboard JavaScript
 * Handles interactive features and animations for the dashboard
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize the dashboard
    initDashboard();
    
    // Add smooth scrolling for anchor links
    addSmoothScrolling();
    
    // Add card hover effects
    addCardHoverEffects();
    
    // Add responsive behavior
    addResponsiveBehavior();
});

/**
 * Initialize the dashboard with basic functionality
 */
function initDashboard() {
    console.log('Personnel Detail Sections Dashboard initialized');
    
    // Add loading states to section cards
    const sectionCards = document.querySelectorAll('.section-card');
    sectionCards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Add loading state
            const originalContent = this.innerHTML;
            this.innerHTML = `
                <div class="loading-state">
                    <i class="fas fa-spinner fa-spin"></i>
                    <span>Yükleniyor...</span>
                </div>
            `;
            
            // Remove loading state after navigation (if needed)
            setTimeout(() => {
                this.innerHTML = originalContent;
            }, 1000);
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
 * Add enhanced hover effects for section cards
 */
function addCardHoverEffects() {
    const sectionCards = document.querySelectorAll('.section-card');
    
    sectionCards.forEach(card => {
        // Add ripple effect on click
        card.addEventListener('click', function(e) {
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                width: ${size}px;
                height: ${size}px;
                left: ${x}px;
                top: ${y}px;
                background: rgba(0, 123, 255, 0.2);
                border-radius: 50%;
                transform: scale(0);
                animation: ripple 0.6s linear;
                pointer-events: none;
            `;
            
            this.appendChild(ripple);
            
            setTimeout(() => {
                ripple.remove();
            }, 600);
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
 * Add responsive behavior for mobile devices
 */
function addResponsiveBehavior() {
    // Handle mobile menu toggle if needed
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', function() {
            const sectionsGrid = document.querySelector('.sections-grid');
            sectionsGrid.classList.toggle('mobile-expanded');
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
            @keyframes ripple {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
            
            .loading-state {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 10px;
                color: #007bff;
            }
            
            .loading-state i {
                font-size: 1.5rem;
            }
            
            .mobile-expanded {
                max-height: none !important;
                overflow: visible !important;
            }
        `;
        document.head.appendChild(style);
    }
}

/**
 * Add accessibility features
 */
function addAccessibilityFeatures() {
    const sectionCards = document.querySelectorAll('.section-card');
    
    sectionCards.forEach((card, index) => {
        // Add ARIA labels
        card.setAttribute('role', 'button');
        card.setAttribute('tabindex', '0');
        card.setAttribute('aria-label', `Görüntüle: ${card.querySelector('.section-title').textContent}`);
        
        // Add keyboard navigation
        card.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                e.preventDefault();
                const nextCard = sectionCards[index + 1] || sectionCards[0];
                nextCard.focus();
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                e.preventDefault();
                const prevCard = sectionCards[index - 1] || sectionCards[sectionCards.length - 1];
                prevCard.focus();
            }
        });
    });
}

// Initialize additional features
document.addEventListener('DOMContentLoaded', function() {
    addRippleStyles();
    addAccessibilityFeatures();
});

// Export functions for potential external use
window.PersonnelDetailDashboard = {
    initDashboard,
    addAccessibilityFeatures
};
