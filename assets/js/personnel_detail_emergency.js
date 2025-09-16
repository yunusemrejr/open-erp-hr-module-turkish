/**
 * Personnel Detail Emergency Section JavaScript
 * Handles interactive features and animations for the emergency section
 */
document.addEventListener('DOMContentLoaded', function() {
    initEmergencySection();
    addSmoothScrolling();
    addEmergencyItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addSearchFunctionality();
    addEmergencyPriorityFeatures();
    addEmergencyContactFeatures();
    addEmergencyGuidelines();
});

function initEmergencySection() {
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
    
    // Update emergency counters
    updateEmergencyCounters();
    
    // Add ripple styles
    addRippleStyles();
    
    // Initialize emergency priority display
    initializeEmergencyPriority();
    
    // Add emergency contact validation
    addEmergencyContactValidation();
    
    // Add priority-based styling
    addPriorityBasedStyling();
}

function updateEmergencyCounters() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    const familyMembers = document.querySelectorAll('.emergency-item .emergency-priority.high');
    const otherContacts = document.querySelectorAll('.emergency-item .emergency-priority.medium, .emergency-item .emergency-priority.low');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = emergencyItems.length;
        summaryValues[1].textContent = familyMembers.length;
        summaryValues[2].textContent = otherContacts.length;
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

function addEmergencyItemHoverEffects() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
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
        item.setAttribute('aria-label', 'Acil durum kişi detayları');
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels
    const emergencyItems = document.querySelectorAll('.emergency-item');
    emergencyItems.forEach((item, index) => {
        const contactName = item.querySelector('.emergency-name')?.textContent || `Acil Durum Kişi ${index + 1}`;
        const priority = item.querySelector('.emergency-priority')?.textContent || '';
        const relationship = item.querySelector('.emergency-relationship')?.textContent || '';
        item.setAttribute('aria-label', `${contactName} - ${relationship} - ${priority}`);
    });
    
    // Add keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab') {
            // Add focus indicators
            document.querySelectorAll(':focus').forEach(element => {
                element.style.outline = '2px solid #dc3545';
                element.style.outlineOffset = '2px';
            });
        }
    });
    
    // Add focus indicators
    document.querySelectorAll('button, a, [tabindex]').forEach(element => {
        element.addEventListener('focus', function() {
            this.style.outline = '2px solid #dc3545';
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
        { href: '#emergency-sections', text: 'Ana içeriğe geç' },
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
            background: #dc3545;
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
            <input type="text" id="emergency-search" placeholder="Acil durum kişisi ara..." 
                   style="flex: 1; min-width: 200px; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px;">
            <div class="search-filters" style="display: flex; gap: 8px;">
                <button class="filter-btn active" data-filter="all" style="padding: 8px 16px; border: 1px solid #dc3545; background: #dc3545; color: white; border-radius: 6px; cursor: pointer;">Tümü</button>
                <button class="filter-btn" data-filter="high" style="padding: 8px 16px; border: 1px solid #dc3545; background: transparent; color: #dc3545; border-radius: 6px; cursor: pointer;">Yüksek Öncelik</button>
                <button class="filter-btn" data-filter="medium" style="padding: 8px 16px; border: 1px solid #ffc107; background: transparent; color: #ffc107; border-radius: 6px; cursor: pointer;">Orta Öncelik</button>
                <button class="filter-btn" data-filter="low" style="padding: 8px 16px; border: 1px solid #6c757d; background: transparent; color: #6c757d; border-radius: 6px; cursor: pointer;">Düşük Öncelik</button>
            </div>
        </div>
    `;
    
    // Insert search container before emergency sections
    const emergencySections = document.querySelector('.emergency-sections');
    if (emergencySections) {
        emergencySections.parentNode.insertBefore(searchContainer, emergencySections);
    }
    
    // Add search functionality
    const searchInput = document.getElementById('emergency-search');
    const filterButtons = document.querySelectorAll('.filter-btn');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const activeFilter = getActiveFilter();
            filterEmergencyContacts(searchTerm, activeFilter);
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
                    b.style.background = b.dataset.filter === 'all' ? '#dc3545' : 
                                       b.dataset.filter === 'high' ? '#dc3545' : 
                                       b.dataset.filter === 'medium' ? '#ffc107' : '#6c757d';
                    b.style.color = 'white';
                } else {
                    b.style.background = 'transparent';
                    b.style.color = b.dataset.filter === 'all' ? '#dc3545' : 
                                  b.dataset.filter === 'high' ? '#dc3545' : 
                                  b.dataset.filter === 'medium' ? '#ffc107' : '#6c757d';
                }
            });
            
            // Apply filter
            const searchTerm = searchInput ? searchInput.value.toLowerCase() : '';
            const activeFilter = this.dataset.filter;
            filterEmergencyContacts(searchTerm, activeFilter);
        });
    });
}

function getActiveFilter() {
    const activeBtn = document.querySelector('.filter-btn.active');
    return activeBtn ? activeBtn.dataset.filter : 'all';
}

function filterEmergencyContacts(searchTerm, filter) {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    let visibleCount = 0;
    
    emergencyItems.forEach(item => {
        let shouldShow = true;
        
        // Apply filter
        if (filter !== 'all') {
            const priorityElement = item.querySelector('.emergency-priority');
            if (priorityElement) {
                const isHigh = priorityElement.classList.contains('high');
                const isMedium = priorityElement.classList.contains('medium');
                const isLow = priorityElement.classList.contains('low');
                
                if (filter === 'high' && !isHigh) {
                    shouldShow = false;
                } else if (filter === 'medium' && !isMedium) {
                    shouldShow = false;
                } else if (filter === 'low' && !isLow) {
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
    updateVisibleEmergencyCounters();
    
    // Show no results message if needed
    showNoResultsMessage(visibleCount === 0);
}

function updateVisibleEmergencyCounters() {
    const visibleItems = document.querySelectorAll('.emergency-item:not([style*="display: none"])');
    const visibleHigh = document.querySelectorAll('.emergency-item:not([style*="display: none"]) .emergency-priority.high');
    const visibleMedium = document.querySelectorAll('.emergency-item:not([style*="display: none"]) .emergency-priority.medium');
    const visibleLow = document.querySelectorAll('.emergency-item:not([style*="display: none"]) .emergency-priority.low');
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = visibleItems.length;
        summaryValues[1].textContent = visibleHigh.length;
        summaryValues[2].textContent = visibleMedium.length + visibleLow.length;
    }
}

function showNoResultsMessage(show) {
    let noResultsMsg = document.querySelector('.no-results-message');
    
    if (show) {
        if (!noResultsMsg) {
            noResultsMsg = document.createElement('div');
            noResultsMsg.className = 'no-results-message';
            noResultsMsg.innerHTML = `
                <div class="no-emergency">
                    <i class="fas fa-search"></i>
                    <h3>Arama Sonucu Bulunamadı</h3>
                    <p>Arama kriterlerinize uygun acil durum kişisi bulunamadı.</p>
                </div>
            `;
            
            const emergencySections = document.querySelector('.emergency-sections');
            if (emergencySections) {
                emergencySections.appendChild(noResultsMsg);
            }
        }
        noResultsMsg.style.display = 'block';
    } else if (noResultsMsg) {
        noResultsMsg.style.display = 'none';
    }
}

function addEmergencyPriorityFeatures() {
    // Add emergency priority indicators
    addEmergencyPriorityIndicators();
    
    // Add priority-based monitoring
    addPriorityBasedMonitoring();
}

function addEmergencyPriorityIndicators() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const priorityElement = item.querySelector('.emergency-priority');
        
        if (priorityElement) {
            // Add priority change tracking
            const isHigh = priorityElement.classList.contains('high');
            const isMedium = priorityElement.classList.contains('medium');
            const isLow = priorityElement.classList.contains('low');
            
            if (isHigh) {
                // Add high priority indicator
                const highIndicator = document.createElement('i');
                highIndicator.className = 'fas fa-exclamation-triangle';
                highIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #dc3545;
                    font-size: 0.9rem;
                `;
                highIndicator.title = 'Yüksek öncelik - Aile üyesi';
                
                priorityElement.appendChild(highIndicator);
            } else if (isMedium) {
                // Add medium priority indicator
                const mediumIndicator = document.createElement('i');
                mediumIndicator.className = 'fas fa-user-friends';
                mediumIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #ffc107;
                    font-size: 0.9rem;
                `;
                mediumIndicator.title = 'Orta öncelik - Arkadaş/Dost';
                
                priorityElement.appendChild(mediumIndicator);
            } else if (isLow) {
                // Add low priority indicator
                const lowIndicator = document.createElement('i');
                lowIndicator.className = 'fas fa-user';
                lowIndicator.style.cssText = `
                    margin-left: 8px;
                    color: #6c757d;
                    font-size: 0.9rem;
                `;
                lowIndicator.title = 'Düşük öncelik - Diğer';
                
                priorityElement.appendChild(lowIndicator);
            }
        }
    });
}

function addPriorityBasedMonitoring() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const priorityElement = item.querySelector('.emergency-priority');
        const phoneElement = item.querySelector('.emergency-phone');
        const emailElement = item.querySelector('.emergency-email');
        
        if (priorityElement && phoneElement) {
            // Add contact validation for high priority contacts
            if (priorityElement.classList.contains('high')) {
                addContactValidation(item, phoneElement, emailElement);
            }
        }
    });
}

function addEmergencyContactFeatures() {
    // Add contact validation
    addContactValidationFeatures();
    
    // Add contact type monitoring
    addContactTypeMonitoring();
}

function addContactValidationFeatures() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const phoneElement = item.querySelector('.emergency-phone');
        const emailElement = item.querySelector('.emergency-email');
        
        if (phoneElement) {
            // Add phone validation
            addPhoneValidation(phoneElement);
        }
        
        if (emailElement) {
            // Add email validation
            addEmailValidation(emailElement);
        }
    });
}

function addPhoneValidation(phoneElement) {
    const phone = phoneElement.textContent;
    
    // Basic phone validation
    if (phone && phone !== 'Belirtilmemiş') {
        const phoneRegex = /^[\+]?[0-9\s\-\(\)]{10,}$/;
        const isValid = phoneRegex.test(phone);
        
        if (!isValid) {
            phoneElement.style.borderColor = '#dc3545';
            phoneElement.style.background = 'rgba(220, 53, 69, 0.1)';
            
            // Add validation warning
            const warning = document.createElement('span');
            warning.className = 'phone-validation-warning';
            warning.textContent = '⚠️ Geçersiz telefon formatı';
            warning.style.cssText = `
                color: #dc3545;
                font-size: 0.8rem;
                margin-top: 5px;
                display: block;
            `;
            
            phoneElement.parentNode.appendChild(warning);
        }
    }
}

function addEmailValidation(emailElement) {
    const email = emailElement.textContent;
    
    // Basic email validation
    if (email && email !== 'Belirtilmemiş') {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        const isValid = emailRegex.test(email);
        
        if (!isValid) {
            emailElement.style.borderColor = '#dc3545';
            emailElement.style.background = 'rgba(220, 53, 69, 0.1)';
            
            // Add validation warning
            const warning = document.createElement('span');
            warning.className = 'email-validation-warning';
            warning.textContent = '⚠️ Geçersiz e-posta formatı';
            warning.style.cssText = `
                color: #dc3545;
                font-size: 0.8rem;
                margin-top: 5px;
                display: block;
            `;
            
            emailElement.parentNode.appendChild(warning);
        }
    }
}

function addContactTypeMonitoring() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const phoneElement = item.querySelector('.emergency-phone');
        const emailElement = item.querySelector('.emergency-email');
        const addressElement = item.querySelector('.emergency-address');
        
        // Add contact completeness indicator
        let contactScore = 0;
        if (phoneElement && phoneElement.textContent !== 'Belirtilmemiş') contactScore++;
        if (emailElement && emailElement.textContent !== 'Belirtilmemiş') contactScore++;
        if (addressElement && addressElement.textContent !== 'Adres belirtilmemiş') contactScore++;
        
        // Add contact completeness badge
        if (contactScore >= 2) {
            addContactCompletenessBadge(item, 'complete');
        } else if (contactScore >= 1) {
            addContactCompletenessBadge(item, 'partial');
        } else {
            addContactCompletenessBadge(item, 'incomplete');
        }
    });
}

function addContactCompletenessBadge(item, status) {
    const header = item.querySelector('.emergency-header');
    if (header) {
        const badge = document.createElement('span');
        badge.className = `contact-completeness-badge ${status}`;
        
        let badgeText, badgeColor;
        switch (status) {
            case 'complete':
                badgeText = '✓ Tam';
                badgeColor = '#28a745';
                break;
            case 'partial':
                badgeText = '⚠ Kısmi';
                badgeColor = '#ffc107';
                break;
            case 'incomplete':
                badgeText = '✗ Eksik';
                badgeColor = '#dc3545';
                break;
        }
        
        badge.textContent = badgeText;
        badge.style.cssText = `
            background: ${badgeColor};
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 8px;
        `;
        
        header.appendChild(badge);
    }
}

function addEmergencyGuidelines() {
    // Add interactive guidelines
    const guidelineItems = document.querySelectorAll('.guideline-item');
    
    guidelineItems.forEach(item => {
        item.addEventListener('click', function() {
            // Add click effect
            this.style.transform = 'scale(0.95)';
            setTimeout(() => {
                this.style.transform = 'translateY(-2px)';
            }, 150);
        });
        
        // Add keyboard support
        item.setAttribute('tabindex', '0');
        item.setAttribute('role', 'button');
        item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
}

function addContactValidation(item, phoneElement, emailElement) {
    // This function is called for high priority contacts
    // Add additional validation or highlighting as needed
    
    if (phoneElement && phoneElement.textContent === 'Belirtilmemiş') {
        phoneElement.style.borderColor = '#dc3545';
        phoneElement.style.background = 'rgba(220, 53, 69, 0.1)';
        
        // Add critical warning for missing phone
        const criticalWarning = document.createElement('span');
        criticalWarning.className = 'critical-phone-warning';
        criticalWarning.textContent = '🚨 Kritik: Telefon numarası eksik!';
        criticalWarning.style.cssText = `
            color: #dc3545;
            font-size: 0.9rem;
            font-weight: 600;
            margin-top: 5px;
            display: block;
            animation: pulse 1s infinite;
        `;
        
        phoneElement.parentNode.appendChild(criticalWarning);
    }
}

function initializeEmergencyPriority() {
    // Add real-time priority updates
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const priorityElement = item.querySelector('.emergency-priority');
        
        if (priorityElement) {
            // Update priority display every hour
            setInterval(() => {
                updateEmergencyPriorityDisplay(item);
            }, 60 * 60 * 1000); // 1 hour
            
            // Initial update
            updateEmergencyPriorityDisplay(item);
        }
    });
}

function updateEmergencyPriorityDisplay(item) {
    const priorityElement = item.querySelector('.emergency-priority');
    
    if (priorityElement) {
        // Update priority classes based on current data
        const relationship = item.querySelector('.emergency-relationship')?.textContent || '';
        const isFamily = isFamilyMember(relationship);
        
        // Update priority class
        priorityElement.className = `emergency-priority ${isFamily ? 'high' : 'medium'}`;
        priorityElement.textContent = isFamily ? 'Yüksek Öncelik' : 'Orta Öncelik';
        
        // Update item class for styling
        item.className = `emergency-item ${isFamily ? 'high-priority' : 'medium-priority'}`;
    }
}

function isFamilyMember(relationship) {
    if (!relationship) return false;
    
    const familyKeywords = [
        'anne', 'baba', 'kardeş', 'eş', 'karı', 'koca', 'çocuk', 'oğul', 'kız',
        'dede', 'nine', 'amca', 'dayı', 'hala', 'teyze', 'yeğen', 'kuzen',
        'kayın', 'gelin', 'damat', 'enişte', 'yenge', 'baldız', 'elti'
    ];
    
    const relationshipLower = relationship.toLowerCase();
    return familyKeywords.some(keyword => relationshipLower.includes(keyword));
}

function addPriorityBasedStyling() {
    const emergencyItems = document.querySelectorAll('.emergency-item');
    
    emergencyItems.forEach(item => {
        const priorityElement = item.querySelector('.emergency-priority');
        
        if (priorityElement) {
            if (priorityElement.classList.contains('high')) {
                item.classList.add('high-priority');
            } else if (priorityElement.classList.contains('medium')) {
                item.classList.add('medium-priority');
            } else if (priorityElement.classList.contains('low')) {
                item.classList.add('low-priority');
            }
        }
    });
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
            border-color: #dc3545;
            box-shadow: 0 0 0 2px rgba(220, 53, 69, 0.2);
        }
        
        .filter-btn:hover {
            opacity: 0.8;
            transform: translateY(-1px);
        }
        
        .filter-btn:active {
            transform: translateY(0);
        }
        
        .emergency-priority i {
            transition: transform 0.3s ease;
        }
        
        .emergency-item:hover .emergency-priority i {
            transform: scale(1.1);
        }
        
        .contact-completeness-badge {
            transition: all 0.3s ease;
        }
        
        .emergency-item:hover .contact-completeness-badge {
            transform: scale(1.05);
        }
        
        .critical-phone-warning {
            transition: all 0.3s ease;
        }
        
        .guideline-item {
            transition: all 0.3s ease;
        }
        
        .guideline-item:hover {
            transform: translateY(-2px) scale(1.02);
        }
    `;
    document.head.appendChild(rippleStyle);
}

// Export functions for potential external use
window.EmergencyManager = {
    initEmergencySection,
    updateEmergencyCounters,
    filterEmergencyContacts,
    addSearchFunctionality,
    updateEmergencyPriorityDisplay,
    addEmergencyPriorityIndicators,
    addContactValidation,
    addEmergencyGuidelines
};
