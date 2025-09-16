/**
 * Personnel Detail Benefits Section JavaScript
 * Handles interactive features and animations for the benefits section
 */
document.addEventListener('DOMContentLoaded', function() {
    initBenefitsSection();
    addSmoothScrolling();
    addBenefitItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addSearchFunctionality();
    addBenefitStatusFeatures();
    addBenefitExpiryMonitoring();
});

function initBenefitsSection() {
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
    
    // Update benefit counters
    updateBenefitCounters();
    
    // Add ripple styles
    addRippleStyles();
    
    // Initialize benefit status display
    initializeBenefitStatus();
    
    // Add benefit expiry warnings
    addBenefitExpiryWarnings();
}

function updateBenefitCounters() {
    const benefitItems = document.querySelectorAll('.benefit-item');
    const activeBenefits = document.querySelectorAll('.benefit-item .benefit-status.active');
    const expiredBenefits = document.querySelectorAll('.benefit-item .benefit-status.expired');
    const permanentBenefits = document.querySelectorAll('.benefit-item .benefit-status.permanent');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = benefitItems.length;
        summaryValues[1].textContent = activeBenefits.length + permanentBenefits.length;
        summaryValues[2].textContent = expiredBenefits.length;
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

function addBenefitItemHoverEffects() {
    const benefitItems = document.querySelectorAll('.benefit-item');
    
    benefitItems.forEach(item => {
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
        item.setAttribute('aria-label', 'Yan hak detayları');
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels
    const benefitItems = document.querySelectorAll('.benefit-item');
    benefitItems.forEach((item, index) => {
        const benefitName = item.querySelector('.benefit-name')?.textContent || `Yan Hak ${index + 1}`;
        const status = item.querySelector('.benefit-status')?.textContent || '';
        item.setAttribute('aria-label', `${benefitName} yan hak detayları - ${status}`);
    });
    
    // Add keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab') {
            // Add focus indicators
            document.querySelectorAll(':focus').forEach(element => {
                element.style.outline = '2px solid #ff6b6b';
                element.style.outlineOffset = '2px';
            });
        }
    });
    
    // Add focus indicators
    document.querySelectorAll('button, a, [tabindex]').forEach(element => {
        element.addEventListener('focus', function() {
            this.style.outline = '2px solid #ff6b6b';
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
        { href: '#benefits-sections', text: 'Ana içeriğe geç' },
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
            background: #ff6b6b;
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
            <input type="text" id="benefits-search" placeholder="Yan hak ara..." 
                   style="flex: 1; min-width: 200px; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
            <div class="search-filters" style="display: flex; gap: 8px;">
                <button class="filter-btn active" data-filter="all" style="padding: 8px 16px; border: 1px solid #ff6b6b; background: #ff6b6b; color: white; border-radius: 6px; cursor: pointer;">Tümü</button>
                <button class="filter-btn" data-filter="active" style="padding: 8px 16px; border: 1px solid #28a745; background: transparent; color: #28a745; border-radius: 6px; cursor: pointer;">Aktif</button>
                <button class="filter-btn" data-filter="expired" style="padding: 8px 16px; border: 1px solid #dc3545; background: transparent; color: #dc3545; border-radius: 6px; cursor: pointer;">Süresi Dolmuş</button>
                <button class="filter-btn" data-filter="permanent" style="padding: 8px 16px; border: 1px solid #17a2b8; background: transparent; color: #17a2b8; border-radius: 6px; cursor: pointer;">Süresiz</button>
            </div>
        </div>
    `;
    
    // Insert search container before benefits sections
    const benefitsSections = document.querySelector('.benefits-sections');
    if (benefitsSections) {
        benefitsSections.parentNode.insertBefore(searchContainer, benefitsSections);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('benefits-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const activeFilter = getActiveFilter();
            filterBenefits(searchTerm, activeFilter);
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
                    b.style.background = b.dataset.filter === 'all' ? '#ff6b6b' : 
                                       b.dataset.filter === 'active' ? '#28a745' : 
                                       b.dataset.filter === 'expired' ? '#dc3545' : '#17a2b8';
                    b.style.color = 'white';
                } else {
                    b.style.background = 'transparent';
                    b.style.color = b.dataset.filter === 'all' ? '#ff6b6b' : 
                                  b.dataset.filter === 'active' ? '#28a745' : 
                                  b.dataset.filter === 'expired' ? '#dc3545' : '#17a2b8';
                }
            });
            
            // Apply filter
            const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
            const activeFilter = this.dataset.filter;
            filterBenefits(searchTerm, activeFilter);
        });
    });
}

function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

function filterBenefits(searchTerm, filter) {
    const benefitItems = document.querySelectorAll('.benefit-item');
    let visibleCount = 0;
    
    benefitItems.forEach(item => {
        let shouldShow = true;
        
        // Apply filter
        if (filter !== 'all') {
            const statusElement = item.querySelector('.benefit-status');
            if (statusElement) {
                const isActive = statusElement.classList.contains('active');
                const isExpired = statusElement.classList.contains('expired');
                const isPermanent = statusElement.classList.contains('permanent');
                
                if (filter === 'active' && !isActive) {
                    shouldShow = false;
                } else if (filter === 'expired' && !isExpired) {
                    shouldShow = false;
                } else if (filter === 'permanent' && !isPermanent) {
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
    updateVisibleBenefitCounters();
    
    // Show no results message if needed
    showNoResultsMessage(visibleCount === 0);
}

function updateVisibleBenefitCounters() {
    const visibleItems = document.querySelectorAll('.benefit-item:not([style*="display: none"])');
    const visibleActive = document.querySelectorAll('.benefit-item:not([style*="display: none"]) .benefit-status.active');
    const visibleExpired = document.querySelectorAll('.benefit-item:not([style*="display: none"]) .benefit-status.expired');
    const visiblePermanent = document.querySelectorAll('.benefit-item:not([style*="display: none"]) .benefit-status.permanent');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = visibleItems.length;
        summaryValues[1].textContent = visibleActive.length + visiblePermanent.length;
        summaryValues[2].textContent = visibleExpired.length;
    }
}

function showNoResultsMessage(show) {
    let noResultsMsg = document.querySelector('.no-results-message');
    
    if (show) {
        if (!noResultsMsg) {
            noResultsMsg = document.createElement('div');
            noResultsMsg.className = 'no-results-message';
            noResultsMsg.innerHTML = `
                <div class="no-benefits">
                    <i class="fas fa-search"></i>
                    <h3>Arama Sonucu Bulunamadı</h3>
                    <p>Arama kriterlerinize uygun yan hak bulunamadı.</p>
                </div>
            `;
            
            const benefitsSections = document.querySelector('.benefits-sections');
            if (benefitsSections) {
                benefitsSections.appendChild(noResultsMsg);
            }
        }
        noResultsMsg.style.display = 'block';
    } else if (noResultsMsg) {
        noResultsMsg.style.display = 'none';
    }
}

function addBenefitStatusFeatures() {
    // Add benefit status indicators
    addBenefitStatusIndicators();
    
    // Add benefit type monitoring
    addBenefitTypeMonitoring();
}

function addBenefitStatusIndicators() {
    const benefitItems = document.querySelectorAll('.benefit-item');
    
    benefitItems.forEach(item => {
        const statusElement = item.querySelector('.benefit-status');
        
        if (statusElement) {
            // Add status change tracking
            const isActive = statusElement.classList.contains('active');
            const isExpired = statusElement.classList.contains('expired');
            const isPermanent = statusElement.classList.contains('permanent');
            
            if (isActive) {
                // Add active benefit indicator
                const activeIndicator = document.createElement('i');
                activeIndicator.className = 'fas fa-check-circle';
                activeIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #28a745;
                    font-size: 0.9rem;
                `;
                activeIndicator.title = 'Aktif yan hak';
                
                statusElement.appendChild(activeIndicator);
            } else if (isExpired) {
                // Add expired benefit indicator
                const expiredIndicator = document.createElement('i');
                expiredIndicator.className = 'fas fa-exclamation-triangle';
                expiredIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #dc3545;
                    font-size: 0.9rem;
                `;
                expiredIndicator.title = 'Süresi dolmuş';
                
                statusElement.appendChild(expiredIndicator);
            } else if (isPermanent) {
                // Add permanent benefit indicator
                const permanentIndicator = document.createElement('i');
                permanentIndicator.className = 'fas fa-infinity';
                permanentIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #17a2b8;
                    font-size: 0.9rem;
                `;
                permanentIndicator.title = 'Süresiz yan hak';
                
                statusElement.appendChild(permanentIndicator);
            }
        }
    });
}

function addBenefitTypeMonitoring() {
    const benefitItems = document.querySelectorAll('.benefit-item');
    
    benefitItems.forEach(item => {
        const amountElement = item.querySelector('.benefit-amount');
        const unitElement = item.querySelector('.benefit-unit');
        
        if (amountElement && unitElement) {
            // Add value highlighting for high amounts
            const amount = parseFloat(amountElement.textContent.replace(/[^\d.-]/g, ''));
            if (!isNaN(amount) && amount > 1000) {
                amountElement.style.background = 'linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%)';
                amountElement.style.color = '#856404';
                amountElement.style.fontWeight = '700';
            }
        }
    });
}

function addBenefitExpiryMonitoring() {
    const benefitItems = document.querySelectorAll('.benefit-item');
    
    benefitItems.forEach(item => {
        const endDateElement = item.querySelector('.benefit-end-date');
        if (endDateElement && !endDateElement.classList.contains('expired')) {
            const endDate = endDateElement.textContent;
            const daysUntilExpiry = getDaysUntilExpiry(endDate);
            
            if (daysUntilExpiry <= 30 && daysUntilExpiry > 0) {
                // Add expiry warning
                const warningBadge = document.createElement('span');
                warningBadge.className = 'expiry-warning';
                warningBadge.textContent = `${daysUntilExpiry} gün kaldı`;
                warningBadge.style.cssText = `
                    background: #ffc107;
                    color: #856404;
                    padding: 4px 8px;
                    border-radius: 12px;
                    font-size: 0.8rem;
                    font-weight: 600;
                    margin-left: 8px;
                    animation: pulse 2s infinite;
                `;
                
                endDateElement.appendChild(warningBadge);
            }
        }
    });
}

function getDaysUntilExpiry(endDate) {
    if (!endDate) return null;
    
    const expiryDate = new Date(endDate);
    if (isNaN(expiryDate.getTime())) return null;
    
    const currentDate = new Date();
    const timeDiff = expiryDate.getTime() - currentDate.getTime();
    const daysDiff = Math.ceil(timeDiff / (1000 * 3600 * 24));
    
    return daysDiff;
}

function initializeBenefitStatus() {
    // Add real-time status updates
    const benefitItems = document.querySelectorAll('.benefit-item');
    
    benefitItems.forEach(item => {
        const statusElement = item.querySelector('.benefit-status');
        const endDateElement = item.querySelector('.benefit-end-date');
        
        if (statusElement && endDateElement) {
            // Update status display every hour
            setInterval(() => {
                updateBenefitStatusDisplay(item);
            }, 60 * 60 * 1000); // 1 hour
            
            // Initial update
            updateBenefitStatusDisplay(item);
        }
    });
}

function updateBenefitStatusDisplay(item) {
    const statusElement = item.querySelector('.benefit-status');
    const endDateElement = item.querySelector('.benefit-end-date');
    
    if (statusElement && endDateElement) {
        const endDate = endDateElement.textContent;
        const daysUntilExpiry = getDaysUntilExpiry(endDate);
        
        // Update status classes and text
        if (daysUntilExpiry === null) {
            statusElement.className = 'benefit-status permanent';
            statusElement.textContent = 'Süresiz';
        } else if (daysUntilExpiry <= 0) {
            statusElement.className = 'benefit-status expired';
            statusElement.textContent = 'Süresi Dolmuş';
        } else {
            statusElement.className = 'benefit-status active';
            statusElement.textContent = 'Aktif';
        }
        
        // Update end date styling
        if (daysUntilExpiry === null) {
            endDateElement.className = 'benefit-end-date permanent';
        } else if (daysUntilExpiry <= 0) {
            endDateElement.className = 'benefit-end-date expired';
        } else {
            endDateElement.className = 'benefit-end-date active';
        }
    }
}

function addBenefitExpiryWarnings() {
    // Check for benefits expiring soon
    const benefitItems = document.querySelectorAll('.benefit-item');
    let expiringSoonCount = 0;
    
    benefitItems.forEach(item => {
        const endDateElement = item.querySelector('.benefit-end-date');
        if (endDateElement && !endDateElement.classList.contains('expired')) {
            const endDate = endDateElement.textContent;
            const daysUntilExpiry = getDaysUntilExpiry(endDate);
            
            if (daysUntilExpiry <= 30 && daysUntilExpiry > 0) {
                expiringSoonCount++;
            }
        }
    });
    
    // Show global warning if any benefits are expiring soon
    if (expiringSoonCount > 0) {
        showGlobalExpiryWarning(expiringSoonCount);
    }
}

function showGlobalExpiryWarning(count) {
    const warningContainer = document.createElement('div');
    warningContainer.className = 'global-expiry-warning';
    warningContainer.style.cssText = `
        background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
        border: 2px solid #ffc107;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 20px;
        text-align: center;
        color: #856404;
        font-weight: 600;
        animation: slideInDown 0.5s ease-out;
    `;
    
    warningContainer.innerHTML = `
        <i class="fas fa-exclamation-triangle" style="margin-right: 8px; color: #ffc107;"></i>
        <strong>${count} yan hak yakında süresi dolacak!</strong>
        <p style="margin: 8px 0 0 0; font-size: 0.9rem; opacity: 0.8;">
            Lütfen süresi dolan yan hakları kontrol edin ve gerekli işlemleri yapın.
        </p>
    `;
    
    // Insert warning before benefits sections
    const benefitsSections = document.querySelector('.benefits-sections');
    if (benefitsSections) {
        benefitsSections.parentNode.insertBefore(warningContainer, benefitsSections);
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
            border-color: #ff6b6b;
            box-shadow: 0 0 0 2px rgba(255, 107, 107, 0.2);
        }
        
        .filter-btn:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .filter-btn:active {
            transform: translateY(0);
        }
        
        .benefit-status i {
            transition: transform 0.3s ease;
        }
        
        .benefit-item:hover .benefit-status i {
            transform: scale(1.1);
        }
        
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .expiry-warning {
            transition: all 0.3s ease;
        }
        
        .benefit-item:hover .expiry-warning {
            transform: scale(1.05);
        }
    `;
    document.head.appendChild(rippleStyle);
}

// Export functions for potential external use
window.BenefitsManager = {
    initBenefitsSection,
    updateBenefitCounters,
    filterBenefits,
    addSearchFunctionality,
    updateBenefitStatusDisplay,
    addBenefitStatusIndicators,
    addBenefitExpiryMonitoring,
    showGlobalExpiryWarning
};
