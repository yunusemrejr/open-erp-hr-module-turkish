/**
 * Personnel Detail Work History Section JavaScript
 * Handles interactive features and animations for the work history section
 */
document.addEventListener('DOMContentLoaded', function() {
    initWorkHistorySection();
    addSmoothScrolling();
    addWorkHistoryItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addSearchFunctionality();
});

function initWorkHistorySection() {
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
    
    // Update work history counters
    updateWorkHistoryCounters();
    
    // Add ripple styles
    addRippleStyles();
}

function updateWorkHistoryCounters() {
    const traditionalItems = document.querySelectorAll('.work-history-item.traditional');
    const freeentryItems = document.querySelectorAll('.work-history-item.freeentry');
    const totalItems = traditionalItems.length + freeentryItems.length;
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = totalItems;
        summaryValues[1].textContent = traditionalItems.length;
        summaryValues[2].textContent = freeentryItems.length;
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

function addWorkHistoryItemHoverEffects() {
    const workHistoryItems = document.querySelectorAll('.work-history-item');
    
    workHistoryItems.forEach(item => {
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
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels and roles
    const workHistoryItems = document.querySelectorAll('.work-history-item');
    workHistoryItems.forEach((item, index) => {
        item.setAttribute('role', 'article');
        item.setAttribute('aria-labelledby', `work-history-${index}`);
        item.setAttribute('tabindex', '0');
        
        // Add unique ID for labeling
        const header = item.querySelector('.work-history-header');
        if (header) {
            header.id = `work-history-${index}`;
        }
    });
    
    // Add focus indicators
    const focusableElements = document.querySelectorAll('a, button, .work-history-item');
    focusableElements.forEach(element => {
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
    const skipLinksContainer = document.createElement('div');
    skipLinksContainer.className = 'skip-links';
    skipLinksContainer.innerHTML = `
        <a href="#work-history-sections" class="skip-link">Ana içeriğe atla</a>
        <a href="#section-actions" class="skip-link">Eylemler bölümüne atla</a>
    `;
    
    document.body.insertBefore(skipLinksContainer, document.body.firstChild);
    
    // Style skip links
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
            font-weight: 600;
            transform: translateY(-100%);
            transition: transform 0.3s ease;
        }
        .skip-link:focus {
            transform: translateY(0);
        }
    `;
    document.head.appendChild(style);
}

function addResponsiveBehavior() {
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
                // Swipe up - could be used for navigation
                console.log('Swipe up detected');
            } else {
                // Swipe down - could be used for navigation
                console.log('Swipe down detected');
            }
        }
    }
    
    // Mobile menu toggle (if needed in future)
    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', function() {
            const sections = document.querySelector('.work-history-sections');
            sections.classList.toggle('mobile-expanded');
        });
    }
}

function addRippleStyles() {
    const style = document.createElement('style');
    style.textContent = `
        .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(102, 126, 234, 0.3);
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
        
        .work-history-item {
            position: relative;
            overflow: hidden;
        }
    `;
    document.head.appendChild(style);
}

function updateSectionDataIndicators() {
    // Placeholder for indicating sections with data
    const sections = document.querySelectorAll('.info-section');
    sections.forEach(section => {
        const hasData = section.querySelector('.work-history-item, .info-grid');
        if (hasData) {
            section.classList.add('has-data');
        } else {
            section.classList.add('no-data');
        }
    });
}

function addPrintStyles() {
    const style = document.createElement('style');
    style.textContent = `
        @media print {
            .section-actions,
            .back-link,
            .debug-info,
            .skip-links {
                display: none !important;
            }
            
            .detail-section {
                padding: 0 !important;
            }
            
            .info-section {
                break-inside: avoid;
                border: 1px solid #ccc !important;
                margin-bottom: 20px !important;
                box-shadow: none !important;
            }
            
            .work-history-item {
                break-inside: avoid;
                border: 1px solid #ccc !important;
                box-shadow: none !important;
            }
            
            .work-history-summary {
                background: none !important;
                border: 1px solid #ccc !important;
            }
        }
    `;
    document.head.appendChild(style);
}

function addSearchFunctionality() {
    // Create search bar
    const searchContainer = document.createElement('div');
    searchContainer.className = 'search-container';
    searchContainer.innerHTML = `
        <div class="search-bar">
            <input type="text" id="work-history-search" placeholder="İş geçmişinde ara..." class="search-input">
            <div class="search-filters">
                <button class="filter-btn active" data-filter="all">Tümü</button>
                <button class="filter-btn" data-filter="traditional">Geleneksel</button>
                <button class="filter-btn" data-filter="freeentry">JSON</button>
            </div>
        </div>
    `;
    
    // Insert search bar after the back link
    const backLink = document.querySelector('.back-link');
    if (backLink) {
        backLink.parentNode.insertBefore(searchContainer, backLink.nextSibling);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('work-history-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const activeFilter = getActiveFilter();
            filterWorkHistory(searchTerm, activeFilter);
        });
    }
    
    filterButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            // Remove active class from all buttons
            filterButtons.forEach(b => b.classList.remove('active'));
            // Add active class to clicked button
            this.classList.add('active');
            
            const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
            const filter = this.dataset.filter;
            filterWorkHistory(searchTerm, filter);
        });
    });
    
    // Style search container
    const searchStyle = document.createElement('style');
    searchStyle.textContent = `
        .search-container {
            margin-bottom: 25px;
        }
        
        .search-bar {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .search-input {
            padding: 12px 16px;
            border: 2px solid var(--card-border-color, #e5e7eb);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .search-input:focus {
            outline: none;
            border-color: var(--primary-color, #667eea);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .search-filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 8px 16px;
            border: 2px solid var(--card-border-color, #e5e7eb);
            background: var(--card-background-color, #ffffff);
            color: var(--text-color, #333);
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .filter-btn:hover {
            border-color: var(--primary-color, #667eea);
            background: var(--primary-color, #667eea);
            color: white;
        }
        
        .filter-btn.active {
            background: var(--primary-color, #667eea);
            color: white;
            border-color: var(--primary-color, #667eea);
        }
        
        @media (max-width: 768px) {
            .search-filters {
                justify-content: center;
            }
        }
    `;
    document.head.appendChild(searchStyle);
}

function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

function filterWorkHistory(searchTerm, filter) {
    const workHistoryItems = document.querySelectorAll('.work-history-item');
    let visibleCount = 0;
    
    workHistoryItems.forEach(item => {
        let shouldShow = true;
        
        // Apply filter
        if (filter !== 'all') {
            if (filter === 'traditional' && !item.classList.contains('traditional')) {
                shouldShow = false;
            } else if (filter === 'freeentry' && !item.classList.contains('freeentry')) {
                shouldShow = false;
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
    updateVisibleWorkHistoryCounters();
    
    // Show no results message if needed
    showNoResultsMessage(visibleCount === 0);
}

function updateVisibleWorkHistoryCounters() {
    const visibleTraditional = document.querySelectorAll('.work-history-item.traditional:not([style*="display: none"])');
    const visibleFreeentry = document.querySelectorAll('.work-history-item.freeentry:not([style*="display: none"])');
    const visibleTotal = visibleTraditional.length + visibleFreeentry.length;
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = visibleTotal;
        summaryValues[1].textContent = visibleTraditional.length;
        summaryValues[2].textContent = visibleFreeentry.length;
    }
}

function showNoResultsMessage(show) {
    let noResultsMsg = document.querySelector('.no-results-message');
    
    if (show) {
        if (!noResultsMsg) {
            noResultsMsg = document.createElement('div');
            noResultsMsg.className = 'no-results-message';
            noResultsMsg.innerHTML = `
                <div class="no-work-history">
                    <i class="fas fa-search"></i>
                    <h3>Arama Sonucu Bulunamadı</h3>
                    <p>Arama kriterlerinize uygun iş geçmişi kaydı bulunamadı.</p>
                </div>
            `;
            
            const workHistorySections = document.querySelector('.work-history-sections');
            if (workHistorySections) {
                workHistorySections.appendChild(noResultsMsg);
            }
        }
        noResultsMsg.style.display = 'block';
    } else if (noResultsMsg) {
        noResultsMsg.style.display = 'none';
    }
}

// Export functions for potential external use
window.WorkHistoryManager = {
    initWorkHistorySection,
    updateWorkHistoryCounters,
    filterWorkHistory,
    addSearchFunctionality
};
