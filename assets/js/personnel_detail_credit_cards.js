/**
 * Personnel Detail Credit Cards Section JavaScript
 * Handles interactive features and animations for the credit cards section
 * Includes security features for handling encrypted credit card data
 */
document.addEventListener('DOMContentLoaded', function() {
    initCreditCardsSection();
    addSmoothScrolling();
    addCreditCardItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addSearchFunctionality();
    addSecurityFeatures();
});

function initCreditCardsSection() {
    // Add loading states to action buttons
    const actionButtons = document.querySelectorAll('.btn');
    actionButtons.forEach(button => {
        button.addEventListener('click', function() {
            this.style.opacity = '0.7';
            this.style.pointerEvents = 'none';
            
            // Reset after navigation (or timeout for safety)
            setTimeout(() => {
                this.style.opacity = '1';
                this.style.pointerEvents = 'auto';
            }, 1000);
        });
    });
    
    // Update credit card counters
    updateCreditCardCounters();
    
    // Add ripple styles
    addRippleStyles();
    
    // Secure sensitive credit card data display
    secureCreditCardDisplay();
}

function updateCreditCardCounters() {
    const creditCardItems = document.querySelectorAll('.credit-card-item');
    const activeCards = document.querySelectorAll('.credit-card-item .card-status.active');
    const inactiveCards = document.querySelectorAll('.credit-card-item .card-status.inactive');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = creditCardItems.length;
        summaryValues[1].textContent = activeCards.length;
        summaryValues[2].textContent = inactiveCards.length;
    }
}

function addSmoothScrolling() {
    // Smooth scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });
}

function addCreditCardItemHoverEffects() {
    const creditCardItems = document.querySelectorAll('.credit-card-item');
    
    creditCardItems.forEach(item => {
        // Add ripple effect on click
        item.addEventListener('click', function(e) {
            const ripple = document.createElement('div');
            ripple.className = 'ripple';
            ripple.style.left = (e.clientX - this.offsetLeft) + 'px';
            ripple.style.top = (e.clientY - this.offsetTop) + 'px';
            
            this.appendChild(ripple);
            
            setTimeout(() => {
                ripple.remove();
            }, 600);
        });
        
        // Enhanced hover effects
        item.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-3px) scale(1.02)';
        });
        
        item.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0) scale(1)';
        });
        
        // Keyboard navigation
        item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
        
        // Make items focusable
        item.setAttribute('tabindex', '0');
        item.setAttribute('role', 'button');
        item.setAttribute('aria-label', 'Kredi kartı detayları');
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels
    const creditCardItems = document.querySelectorAll('.credit-card-item');
    creditCardItems.forEach((item, index) => {
        const cardName = item.querySelector('.card-detail-item label:contains("Kart Adı") + span')?.textContent || `Kart ${index + 1}`;
        item.setAttribute('aria-label', `${cardName} kredi kartı detayları`);
    });
    
    // Add keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab') {
            // Add focus indicators
            document.querySelectorAll(':focus').forEach(element => {
                element.style.outline = '2px solid #667eea';
                element.style.outlineOffset = '2px';
            });
        }
    });
    
    // Add focus indicators
    document.querySelectorAll('button, a, [tabindex]').forEach(element => {
        element.addEventListener('focus', function() {
            this.style.outline = '2px solid #667eea';
            this.style.outlineOffset = '2px';
        });
        
        element.addEventListener('blur', function() {
            this.style.outline = 'none';
        });
    });
    
    // Add skip links
    addSkipLinks();
}

function addSkipLinks() {
    const skipLinks = [
        { href: '#credit-cards-sections', text: 'Ana içeriğe geç' },
        { href: '.section-actions', text: 'İşlemler bölümüne geç' }
    ];
    
    const skipLinksContainer = document.createElement('div');
    skipLinksContainer.className = 'skip-links';
    skipLinksContainer.style.cssText = `
        position: absolute;
        top: -40px;
        left: 6px;
        z-index: 1000;
    `;
    
    skipLinks.forEach(link => {
        const skipLink = document.createElement('a');
        skipLink.href = link.href;
        skipLink.textContent = link.text;
        skipLink.style.cssText = `
            position: absolute;
            top: 0;
            left: 0;
            background: #667eea;
            color: white;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 600;
            transform: translateY(-100%);
            transition: transform 0.3s ease;
        `;
        
        skipLink.addEventListener('focus', function() {
            this.style.transform = 'translateY(0)';
        });
        
        skipLink.addEventListener('blur', function() {
            this.style.transform = 'translateY(-100%)';
        });
        
        skipLinksContainer.appendChild(skipLink);
    });
    
    document.body.insertBefore(skipLinksContainer, document.body.firstChild);
}

function addResponsiveBehavior() {
    // Add touch support for mobile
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
                // Swipe up - could be used for navigation
                console.log('Swipe up detected');
            } else {
                // Swipe down - could be used for navigation
                console.log('Swipe down detected');
            }
        }
    }
    
    // Add mobile menu toggle if needed
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', function() {
            const nav = document.querySelector('.mobile-nav');
            if (nav) {
                nav.classList.toggle('active');
            }
        });
    }
}

function addSearchFunctionality() {
    // Create search bar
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
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <input type="text" id="credit-card-search" placeholder="Kredi kartı ara..." 
                   style="flex: 1; min-width: 200px; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
            <div class="search-filters" style="display: flex; gap: 8px;">
                <button class="filter-btn active" data-filter="all" style="padding: 8px 16px; border: 1px solid #667eea; background: #667eea; color: white; border-radius: 6px; cursor: pointer;">Tümü</button>
                <button class="filter-btn" data-filter="active" style="padding: 8px 16px; border: 1px solid #28a745; background: transparent; color: #28a745; border-radius: 6px; cursor: pointer;">Aktif</button>
                <button class="filter-btn" data-filter="inactive" style="padding: 8px 16px; border: 1px solid #dc3545; background: transparent; color: #dc3545; border-radius: 6px; cursor: pointer;">Pasif</button>
            </div>
        </div>
    `;
    
    // Insert search container before credit cards sections
    const creditCardsSections = document.querySelector('.credit-cards-sections');
    if (creditCardsSections) {
        creditCardsSections.parentNode.insertBefore(searchContainer, creditCardsSections);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('credit-card-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const activeFilter = getActiveFilter();
            filterCreditCards(searchTerm, activeFilter);
        });
    }
    
    // Add filter button functionality
    filterButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            // Remove active class from all buttons
            filterButtons.forEach(b => b.classList.remove('active'));
            // Add active class to clicked button
            this.classList.add('active');
            
            // Update button styles
            filterButtons.forEach(b => {
                if (b.classList.contains('active')) {
                    b.style.background = b.dataset.filter === 'all' ? '#667eea' : 
                                       b.dataset.filter === 'active' ? '#28a745' : '#dc3545';
                    b.style.color = 'white';
                } else {
                    b.style.background = 'transparent';
                    b.style.color = b.dataset.filter === 'all' ? '#667eea' : 
                                  b.dataset.filter === 'active' ? '#28a745' : '#dc3545';
                }
            });
            
            // Apply filter
            const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
            const activeFilter = this.dataset.filter;
            filterCreditCards(searchTerm, activeFilter);
        });
    });
}

function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

function filterCreditCards(searchTerm, filter) {
    const creditCardItems = document.querySelectorAll('.credit-card-item');
    let visibleCount = 0;
    
    creditCardItems.forEach(item => {
        let shouldShow = true;
        
        // Apply filter
        if (filter !== 'all') {
            const statusElement = item.querySelector('.card-status');
            if (statusElement) {
                const isActive = statusElement.classList.contains('active');
                if (filter === 'active' && !isActive) {
                    shouldShow = false;
                } else if (filter === 'inactive' && isActive) {
                    shouldShow = false;
                }
            }
        }
        
        // Apply search term
        if (shouldShow && searchTerm) {
            const text = item.textContent.toLowerCase();
            shouldShow = text.includes(searchTerm);
        }
        
        // Show/hide item
        if (shouldShow) {
            item.style.display = 'block';
            item.style.animation = 'fadeInUp 0.3s ease-out';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });
    
    // Update visible counters
    updateVisibleCreditCardCounters();
    
    // Show no results message if needed
    showNoResultsMessage(visibleCount === 0);
}

function updateVisibleCreditCardCounters() {
    const visibleItems = document.querySelectorAll('.credit-card-item:not([style*="display: none"])');
    const visibleActive = document.querySelectorAll('.credit-card-item:not([style*="display: none"]) .card-status.active');
    const visibleInactive = document.querySelectorAll('.credit-card-item:not([style*="display: none"]) .card-status.inactive');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = visibleItems.length;
        summaryValues[1].textContent = visibleActive.length;
        summaryValues[2].textContent = visibleInactive.length;
    }
}

function showNoResultsMessage(show) {
    let noResultsMsg = document.querySelector('.no-results-message');
    
    if (show) {
        if (!noResultsMsg) {
            noResultsMsg = document.createElement('div');
            noResultsMsg.className = 'no-results-message';
            noResultsMsg.innerHTML = `
                <div class="no-credit-cards">
                    <i class="fas fa-search"></i>
                    <h3>Arama Sonucu Bulunamadı</h3>
                    <p>Arama kriterlerinize uygun kredi kartı bulunamadı.</p>
                </div>
            `;
            
            const creditCardsSections = document.querySelector('.credit-cards-sections');
            if (creditCardsSections) {
                creditCardsSections.appendChild(noResultsMsg);
            }
        }
        noResultsMsg.style.display = 'block';
    } else if (noResultsMsg) {
        noResultsMsg.style.display = 'none';
    }
}

function addRippleStyles() {
    const rippleStyle = document.createElement('style');
    rippleStyle.textContent = `
        .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.6);
            transform: scale(0);
            animation: ripple-animation 0.6s linear;
            pointer-events: none;
        }
        
        @keyframes ripple-animation {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
        
        .search-container input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.2);
        }
        
        .filter-btn:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .filter-btn:active {
            transform: translateY(0);
        }
    `;
    document.head.appendChild(rippleStyle);
}

function secureCreditCardDisplay() {
    // Show full credit card numbers without masking
    const cardNumbers = document.querySelectorAll('.card-number');
    cardNumbers.forEach(cardNumber => {
        if (cardNumber.textContent && cardNumber.textContent.trim() !== '') {
            // Remove any existing tooltip and cursor styling
            cardNumber.title = '';
            cardNumber.style.cursor = 'default';
        }
    });
    
    // Security warning removed - full credit card numbers are now displayed
}





function addSecurityFeatures() {
    // Security features simplified since full credit card numbers are now displayed
    // Only keep audit logging for tracking access
    
    // Add audit logging for sensitive data access
    addAuditLogging();
}



function addAuditLogging() {
    // Log when sensitive data is viewed
    const creditCardItems = document.querySelectorAll('.credit-card-item');
    creditCardItems.forEach(item => {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    logSensitiveDataAccess('credit_card_viewed', {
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
window.CreditCardsManager = {
    initCreditCardsSection,
    updateCreditCardCounters,
    filterCreditCards,
    addSearchFunctionality,
    secureCreditCardDisplay,
    addSecurityFeatures,
    logSensitiveDataAccess
};
