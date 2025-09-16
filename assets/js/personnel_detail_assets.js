/**
 * Personnel Detail Assets Section JavaScript
 * Handles interactive features and animations for the assets section
 */
document.addEventListener('DOMContentLoaded', function() {
    initAssetsSection();
    addSmoothScrolling();
    addAssetItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addSearchFunctionality();
    addAssetStatusFeatures();
});

function initAssetsSection() {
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
    
    // Update asset counters
    updateAssetCounters();
    
    // Add ripple styles
    addRippleStyles();
    
    // Initialize asset status display
    initializeAssetStatus();
}

function updateAssetCounters() {
    const assetItems = document.querySelectorAll('.asset-item');
    const activeAssets = document.querySelectorAll('.asset-item .asset-status.active');
    const returnedAssets = document.querySelectorAll('.asset-item .asset-status.returned');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = assetItems.length;
        summaryValues[1].textContent = activeAssets.length;
        summaryValues[2].textContent = returnedAssets.length;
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

function addAssetItemHoverEffects() {
    const assetItems = document.querySelectorAll('.asset-item');
    
    assetItems.forEach(item => {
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
        item.setAttribute('aria-label', 'Demirbas detaylari');
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels
    const assetItems = document.querySelectorAll('.asset-item');
    assetItems.forEach((item, index) => {
        const assetName = item.querySelector('.asset-name')?.textContent || `Demirbas ${index + 1}`;
        const status = item.querySelector('.asset-status')?.textContent || '';
        item.setAttribute('aria-label', `${assetName} demirbas detaylari - ${status}`);
    });
    
    // Add keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab') {
            // Add focus indicators
            document.querySelectorAll(':focus').forEach(element => {
                element.style.outline = '2px solid var(--primary-blue)';
                element.style.outlineOffset = '2px';
            });
        }
    });
    
    // Add focus indicators
    document.querySelectorAll('button, a, [tabindex]').forEach(element => {
        element.addEventListener('focus', function() {
            this.style.outline = '2px solid var(--primary-blue)';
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
        { href: '#assets-sections', text: 'Ana icerige gec' },
        { href: '.section-actions', text: 'Islemler bolumune gec' }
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
        skipLink.className = 'btn btn-primary position-absolute';
        skipLink.style.cssText = `
            top: 0;
            left: 0;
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
    searchContainer.className = 'search-container card border-0 shadow-sm mb-4';
    
    searchContainer.innerHTML = `
        <div class="card-body">
            <div class="d-flex gap-3 align-items-center flex-wrap">
                <input type="text" id="assets-search" placeholder="Demirbas ara..."
                       class="form-control flex-fill" style="min-width: 200px;">
                <div class="search-filters d-flex gap-2">
                    <button class="filter-btn btn btn-primary active" data-filter="all">Tumu</button>
                    <button class="filter-btn btn btn-outline-success" data-filter="active">Aktif</button>
                    <button class="filter-btn btn btn-outline-secondary" data-filter="returned">Iade Edilen</button>
                </div>
            </div>
        </div>
    `;
    
    // Insert search container before assets sections
    const assetsSections = document.querySelector('.assets-sections');
    if (assetsSections) {
        assetsSections.parentNode.insertBefore(searchContainer, assetsSections);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('assets-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const activeFilter = getActiveFilter();
            filterAssets(searchTerm, activeFilter);
        });
    }
    
    // Add filter button functionality
    filterButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            // Remove active class from all buttons
            filterButtons.forEach(b => {
                b.classList.remove('active', 'btn-primary');
                b.classList.add('btn-outline-primary', 'btn-outline-success', 'btn-outline-secondary');
            });
            
            // Add active class to clicked button
            this.classList.remove('btn-outline-primary', 'btn-outline-success', 'btn-outline-secondary');
            this.classList.add('active', 'btn-primary');
            
            // Apply filter
            const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
            const activeFilter = this.dataset.filter;
            filterAssets(searchTerm, activeFilter);
        });
    });
}

function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

function filterAssets(searchTerm, filter) {
    const assetItems = document.querySelectorAll('.asset-item');
    let visibleCount = 0;
    
    assetItems.forEach(item => {
        let shouldShow = true;
        
        // Apply filter
        if (filter !== 'all') {
            const statusElement = item.querySelector('.asset-status');
            if (statusElement) {
                const isActive = statusElement.classList.contains('active');
                const isReturned = statusElement.classList.contains('returned');
                
                if (filter === 'active' && !isActive) {
                    shouldShow = false;
                } else if (filter === 'returned' && !isReturned) {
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
    updateVisibleAssetCounters();
    
    // Show no results message if needed
    showNoResultsMessage(visibleCount === 0);
}

function updateVisibleAssetCounters() {
    const visibleItems = document.querySelectorAll('.asset-item:not([style*="display: none"])');
    const visibleActive = document.querySelectorAll('.asset-item:not([style*="display: none"]) .asset-status.active');
    const visibleReturned = document.querySelectorAll('.asset-item:not([style*="display: none"]) .asset-status.returned');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = visibleItems.length;
        summaryValues[1].textContent = visibleActive.length;
        summaryValues[2].textContent = visibleReturned.length;
    }
}

function showNoResultsMessage(show) {
    let noResultsMsg = document.querySelector('.no-results-message');
    
    if (show) {
        if (!noResultsMsg) {
            noResultsMsg = document.createElement('div');
            noResultsMsg.className = 'no-results-message';
            noResultsMsg.innerHTML = `
                <div class="text-center py-5">
                    <i class="fas fa-search fa-3x text-muted mb-3"></i>
                    <h3 class="h5 text-muted">Arama Sonucu Bulunamadi</h3>
                    <p class="text-muted mb-0">Arama kriterlerinize uygun demirbas bulunamadi.</p>
                </div>
            `;
            
            const assetsSections = document.querySelector('.assets-sections');
            if (assetsSections) {
                assetsSections.appendChild(noResultsMsg);
            }
        }
        noResultsMsg.style.display = 'block';
    } else if (noResultsMsg) {
        noResultsMsg.style.display = 'none';
    }
}

function addAssetStatusFeatures() {
    // Add asset status indicators
    addAssetStatusIndicators();
    
    // Add asset condition monitoring
    addAssetConditionMonitoring();
}

function addAssetStatusIndicators() {
    const assetItems = document.querySelectorAll('.asset-item');
    
    assetItems.forEach(item => {
        const statusElement = item.querySelector('.asset-status');
        const returnDateElement = item.querySelector('.return-date');
        
        if (statusElement && returnDateElement) {
            // Add status change tracking
            const isActive = statusElement.classList.contains('active');
            
            if (isActive) {
                // Add active asset indicator
                const activeIndicator = document.createElement('i');
                activeIndicator.className = 'fas fa-check-circle ms-2 text-success';
                activeIndicator.style.fontSize = '0.9rem';
                activeIndicator.title = 'Aktif zimmet';
                
                statusElement.appendChild(activeIndicator);
            } else {
                // Add returned asset indicator
                const returnedIndicator = document.createElement('i');
                returnedIndicator.className = 'fas fa-undo ms-2 text-secondary';
                returnedIndicator.style.fontSize = '0.9rem';
                returnedIndicator.title = 'Iade edildi';
                
                statusElement.appendChild(returnedIndicator);
            }
        }
    });
}

function addAssetConditionMonitoring() {
    const assetItems = document.querySelectorAll('.asset-item');
    
    assetItems.forEach(item => {
        const conditionElement = item.querySelector('.asset-condition');
        if (conditionElement) {
            const condition = conditionElement.textContent.toLowerCase();
            
            // Add condition-based styling using Bootstrap classes
            if (condition.includes('yeni') || condition.includes('mukemmel')) {
                conditionElement.className = 'badge bg-success text-white';
            } else if (condition.includes('iyi') || condition.includes('normal')) {
                conditionElement.className = 'badge bg-warning text-dark';
            } else if (condition.includes('kotu') || condition.includes('hasarli')) {
                conditionElement.className = 'badge bg-danger text-white';
            }
        }
    });
}

function initializeAssetStatus() {
    // Add real-time status updates
    const assetItems = document.querySelectorAll('.asset-item');
    
    assetItems.forEach(item => {
        const statusElement = item.querySelector('.asset-status');
        const returnDateElement = item.querySelector('.return-date');
        
        if (statusElement && returnDateElement) {
            // Update status display every hour
            setInterval(() => {
                updateAssetStatusDisplay(item);
            }, 60 * 60 * 1000); // 1 hour
            
            // Initial update
            updateAssetStatusDisplay(item);
        }
    });
}

function updateAssetStatusDisplay(item) {
    const statusElement = item.querySelector('.asset-status');
    const returnDateElement = item.querySelector('.return-date');
    
    if (statusElement && returnDateElement) {
        const returnDate = returnDateElement.textContent;
        const isActive = returnDate === 'Aktif Zimmet';
        
        // Update status classes and text
        statusElement.className = `asset-status ${isActive ? 'active' : 'returned'}`;
        statusElement.textContent = isActive ? 'Aktif Zimmet' : 'Iade Edildi';
        
        // Update return date styling
        returnDateElement.className = `return-date ${isActive ? 'active' : 'returned'}`;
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
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(69, 106, 149, 0.25);
        }
        
        .filter-btn:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .filter-btn:active {
            transform: translateY(0);
        }
        
        .asset-status i {
            transition: transform 0.3s ease;
        }
        
        .asset-item:hover .asset-status i {
            transform: scale(1.1);
        }
    `;
    document.head.appendChild(rippleStyle);
}

// Export functions for potential external use
window.AssetsManager = {
    initAssetsSection,
    updateAssetCounters,
    filterAssets,
    addSearchFunctionality,
    updateAssetStatusDisplay,
    addAssetStatusIndicators
};
