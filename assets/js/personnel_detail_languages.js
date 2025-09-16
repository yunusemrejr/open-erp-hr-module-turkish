/**
 * Personnel Detail Languages JavaScript
 * Handles interactive functionality for the languages detail view
 */

document.addEventListener('DOMContentLoaded', function() {
    'use strict';
    
    // Initialize the page
    initLanguagesPage();
    
    // Add smooth scrolling for anchor links
    addSmoothScrolling();
    
    // Add print functionality
    addPrintFunctionality();
    
    // Add language level tooltips
    addLanguageLevelTooltips();
});

/**
 * Initialize the languages page
 */
function initLanguagesPage() {
    console.log('Languages page initialized');
    
    // Add loading states to buttons
    const buttons = document.querySelectorAll('.btn');
    buttons.forEach(button => {
        button.addEventListener('click', function() {
            if (this.type !== 'submit') {
                this.classList.add('loading');
                setTimeout(() => {
                    this.classList.remove('loading');
                }, 1000);
            }
        });
    });
    
    // Add hover effects to language cards
    const languageCards = document.querySelectorAll('.language-card');
    languageCards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-2px)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
}

/**
 * Add smooth scrolling for anchor links
 */
function addSmoothScrolling() {
    const links = document.querySelectorAll('a[href^="#"]');
    links.forEach(link => {
        link.addEventListener('click', function(e) {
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

/**
 * Add print functionality
 */
function addPrintFunctionality() {
    // Add print button if not exists
    const printBtn = document.createElement('button');
    printBtn.className = 'btn btn-outline print-btn';
    printBtn.innerHTML = '<i class="fas fa-print"></i> Yazdır';
    printBtn.addEventListener('click', function() {
        window.print();
    });
    
    // Insert print button before navigation actions
    const navActions = document.querySelector('.navigation-actions');
    if (navActions) {
        navActions.insertBefore(printBtn, navActions.firstChild);
    }
}

/**
 * Add language level tooltips
 */
function addLanguageLevelTooltips() {
    const languageLevels = document.querySelectorAll('.language-level');
    
    languageLevels.forEach(level => {
        const tooltip = document.createElement('div');
        tooltip.className = 'tooltip';
        tooltip.textContent = getLevelDescription(level.textContent.trim());
        
        level.addEventListener('mouseenter', function() {
            this.appendChild(tooltip);
            tooltip.style.display = 'block';
        });
        
        level.addEventListener('mouseleave', function() {
            if (tooltip.parentNode) {
                tooltip.parentNode.removeChild(tooltip);
            }
        });
    });
}

/**
 * Get description for language level
 */
function getLevelDescription(level) {
    const descriptions = {
        'Başlangıç': 'Temel kelime ve basit cümleler kurabilir',
        'Orta': 'Günlük konuşmaları anlayabilir ve katılabilir',
        'İyi': 'Karmaşık konuları anlayabilir ve tartışabilir',
        'Çok İyi': 'Akıcı konuşabilir, nüansları anlayabilir',
        'İleri': 'Profesyonel seviyede kullanabilir',
        'Anadil': 'Ana dil seviyesinde'
    };
    
    return descriptions[level] || 'Seviye bilgisi mevcut değil';
}

/**
 * Add CSS for tooltips
 */
function addTooltipStyles() {
    if (!document.getElementById('tooltip-styles')) {
        const style = document.createElement('style');
        style.id = 'tooltip-styles';
        style.textContent = `
            .tooltip {
                position: absolute;
                background: rgba(0, 0, 0, 0.8);
                color: white;
                padding: 8px 12px;
                border-radius: 4px;
                font-size: 0.8rem;
                white-space: nowrap;
                z-index: 1000;
                top: -40px;
                left: 50%;
                transform: translateX(-50%);
                display: none;
            }
            
            .tooltip::after {
                content: '';
                position: absolute;
                top: 100%;
                left: 50%;
                margin-left: -5px;
                border-width: 5px;
                border-style: solid;
                border-color: rgba(0, 0, 0, 0.8) transparent transparent transparent;
            }
            
            .btn.loading {
                position: relative;
                color: transparent;
            }
            
            .btn.loading::after {
                content: '';
                position: absolute;
                width: 16px;
                height: 16px;
                top: 50%;
                left: 50%;
                margin-left: -8px;
                margin-top: -8px;
                border: 2px solid transparent;
                border-top: 2px solid currentColor;
                border-radius: 50%;
                animation: spin 1s linear infinite;
            }
            
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            
            .print-btn {
                display: none;
            }
            
            @media print {
                .print-btn {
                    display: none !important;
                }
            }
        `;
        document.head.appendChild(style);
    }
}

// Add tooltip styles when page loads
document.addEventListener('DOMContentLoaded', addTooltipStyles);

/**
 * Export languages data to JSON
 */
function exportLanguagesData() {
    const languageCards = document.querySelectorAll('.language-card');
    const languagesData = [];
    
    languageCards.forEach(card => {
        const languageName = card.querySelector('.language-name')?.textContent?.trim();
        const languageLevel = card.querySelector('.language-level')?.textContent?.trim();
        const certificate = card.querySelector('.language-certificate span')?.textContent?.trim();
        const description = card.querySelector('.language-description span')?.textContent?.trim();
        
        if (languageName) {
            languagesData.push({
                dil: languageName,
                seviye: languageLevel || '',
                sertifika: certificate || '',
                aciklama: description || ''
            });
        }
    });
    
    if (languagesData.length > 0) {
        const dataStr = JSON.stringify(languagesData, null, 2);
        const dataBlob = new Blob([dataStr], { type: 'application/json' });
        const url = URL.createObjectURL(dataBlob);
        
        const link = document.createElement('a');
        link.href = url;
        link.download = 'languages_data.json';
        link.click();
        
        URL.revokeObjectURL(url);
    }
}

/**
 * Search/filter languages
 */
function filterLanguages(searchTerm) {
    const languageCards = document.querySelectorAll('.language-card');
    const searchTermLower = searchTerm.toLowerCase();
    
    languageCards.forEach(card => {
        const languageName = card.querySelector('.language-name')?.textContent?.toLowerCase() || '';
        const languageLevel = card.querySelector('.language-level')?.textContent?.toLowerCase() || '';
        
        if (languageName.includes(searchTermLower) || languageLevel.includes(searchTermLower)) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

// Add search functionality if search input exists
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.querySelector('#language-search');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            filterLanguages(this.value);
        });
    }
});

// Export functions to global scope for potential use
window.LanguagesModule = {
    exportData: exportLanguagesData,
    filterLanguages: filterLanguages,
    getLevelDescription: getLevelDescription
};
