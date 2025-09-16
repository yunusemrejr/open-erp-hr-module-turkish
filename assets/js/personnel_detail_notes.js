/**
 * Personnel Detail Notes Section JavaScript
 * Handles interactive features and animations for the notes section
 */
document.addEventListener('DOMContentLoaded', function() {
    initNotesSection();
    addSmoothScrolling();
    addNoteItemHoverEffects();
    addAccessibilityFeatures();
    addResponsiveBehavior();
    addNotesFeatures();
    addNotesGuidelines();
});

function initNotesSection() {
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
    
    // Update notes counters
    updateNotesCounters();
    
    // Add ripple styles
    addRippleStyles();
    
    // Initialize notes display
    initializeNotesDisplay();
    
    // Add notes enhancement features
    addNotesEnhancementFeatures();
}

function updateNotesCounters() {
    const noteItems = document.querySelectorAll('.note-item');
    const totalNotes = noteItems.length;
    
    // Update summary values if they exist
    const summaryValues = document.querySelectorAll('.summary-value');
    if (summaryValues.length >= 3) {
        summaryValues[0].textContent = totalNotes;
        
        // Calculate total characters and words
        let totalChars = 0;
        let totalWords = 0;
        
        noteItems.forEach(item => {
            const noteText = item.querySelector('.note-text');
            if (noteText) {
                const text = noteText.textContent;
                totalChars += text.length;
                totalWords += text.trim().split(/\s+/).filter(word => word.length > 0).length;
            }
        });
        
        summaryValues[1].textContent = totalChars;
        summaryValues[2].textContent = totalWords;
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

function addNoteItemHoverEffects() {
    const noteItems = document.querySelectorAll('.note-item');
    
    noteItems.forEach(item => {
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
        item.setAttribute('aria-label', 'Not detayları');
    });
}

function addAccessibilityFeatures() {
    // Add ARIA labels
    const noteItems = document.querySelectorAll('.note-item');
    noteItems.forEach((item, index) => {
        const noteType = item.querySelector('.note-type')?.textContent || `Not ${index + 1}`;
        const noteText = item.querySelector('.note-text')?.textContent || '';
        const preview = noteText.length > 50 ? noteText.substring(0, 50) + '...' : noteText;
        item.setAttribute('aria-label', `${noteType} - ${preview}`);
    });
    
    // Add keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Tab') {
            // Add focus indicators
            document.querySelectorAll(':focus').forEach(element => {
                element.style.outline = '2px solid #6f42c1';
                element.style.outlineOffset = '2px';
            });
        }
    });
    
    // Add focus indicators
    document.querySelectorAll('button, a, [tabindex]').forEach(element => {
        element.addEventListener('focus', function() {
            this.style.outline = '2px solid #6f42c1';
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
        { href: '#notes-sections', text: 'Ana içeriğe geç' },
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
            background: #6f42c1;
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

function addNotesFeatures() {
    // Add notes enhancement features
    addNotesEnhancementFeatures();
    
    // Add notes type monitoring
    addNotesTypeMonitoring();
}

function addNotesEnhancementFeatures() {
    const noteItems = document.querySelectorAll('.note-item');
    
    noteItems.forEach(item => {
        const noteText = item.querySelector('.note-text');
        const noteType = item.querySelector('.note-type');
        
        if (noteText && noteType) {
            // Add text enhancement features
            addTextEnhancement(noteText);
            
            // Add note type indicators
            addNoteTypeIndicators(item, noteType);
        }
    });
}

function addTextEnhancement(noteText) {
    const text = noteText.textContent;
    
    // Add paragraph breaks for better readability
    if (text.includes('\n')) {
        const formattedText = text.split('\n').map(line => 
            line.trim() ? `<p>${line.trim()}</p>` : '<br>'
        ).join('');
        noteText.innerHTML = formattedText;
    }
    
    // Add word highlighting for important terms
    const importantTerms = ['önemli', 'dikkat', 'uyarı', 'kritik', 'acil', 'özel'];
    importantTerms.forEach(term => {
        if (text.toLowerCase().includes(term.toLowerCase())) {
            const regex = new RegExp(`(${term})`, 'gi');
            noteText.innerHTML = noteText.innerHTML.replace(regex, '<mark>$1</mark>');
        }
    });
}

function addNoteTypeIndicators(item, noteType) {
    const typeText = noteType.textContent;
    
    // Add type-specific styling
    if (typeText.includes('Genel')) {
        item.classList.add('general-note');
        addNoteTypeIcon(item, '📝');
    } else if (typeText.includes('Ek Bilgiler')) {
        item.classList.add('additional-info');
        addNoteTypeIcon(item, 'ℹ️');
    } else if (typeText.includes('Özel Durumlar')) {
        item.classList.add('special-situations');
        addNoteTypeIcon(item, '⚠️');
    }
}

function addNoteTypeIcon(item, icon) {
    const header = item.querySelector('.note-header');
    if (header) {
        const iconSpan = document.createElement('span');
        iconSpan.className = 'note-type-icon';
        iconSpan.textContent = icon;
        iconSpan.style.cssText = `
            font-size: 1.2rem;
            margin-right: 8px;
            opacity: 0.8;
        `;
        
        header.insertBefore(iconSpan, header.firstChild);
    }
}

function addNotesTypeMonitoring() {
    const noteItems = document.querySelectorAll('.note-item');
    
    noteItems.forEach(item => {
        const noteText = item.querySelector('.note-text');
        const noteStats = item.querySelector('.note-stats');
        
        if (noteText && noteStats) {
            // Add real-time stats updates
            addRealTimeStats(noteText, noteStats);
            
            // Add text analysis
            addTextAnalysis(noteText, item);
        }
    });
}

function addRealTimeStats(noteText, noteStats) {
    const updateStats = () => {
        const text = noteText.textContent;
        const charCount = noteStats.querySelector('.char-count');
        const wordCount = noteStats.querySelector('.word-count');
        const lineCount = noteStats.querySelector('.line-count');
        
        if (charCount) {
            charCount.textContent = `${text.length} karakter`;
        }
        if (wordCount) {
            const words = text.trim().split(/\s+/).filter(word => word.length > 0);
            wordCount.textContent = `${words.length} kelime`;
        }
        if (lineCount) {
            const lines = text.split('\n').filter(line => line.trim().length > 0);
            lineCount.textContent = `${lines.length} satır`;
        }
    };
    
    // Update stats on content change
    const observer = new MutationObserver(updateStats);
    observer.observe(noteText, { childList: true, characterData: true, subtree: true });
    
    // Initial update
    updateStats();
}

function addTextAnalysis(noteText, item) {
    const text = noteText.textContent;
    
    // Add readability score
    const readabilityScore = calculateReadability(text);
    addReadabilityIndicator(item, readabilityScore);
    
    // Add sentiment analysis
    const sentiment = analyzeSentiment(text);
    addSentimentIndicator(item, sentiment);
}

function calculateReadability(text) {
    const sentences = text.split(/[.!?]+/).filter(s => s.trim().length > 0);
    const words = text.trim().split(/\s+/).filter(word => word.length > 0);
    const syllables = countSyllables(text);
    
    if (sentences.length === 0 || words.length === 0) return 0;
    
    // Simple Flesch Reading Ease calculation
    const avgSentenceLength = words.length / sentences.length;
    const avgSyllablesPerWord = syllables / words.length;
    
    return Math.max(0, Math.min(100, 206.835 - (1.015 * avgSentenceLength) - (84.6 * avgSyllablesPerWord)));
}

function countSyllables(text) {
    // Simple syllable counting for Turkish
    const vowels = 'aeıioöuüAEIİOÖUÜ';
    let count = 0;
    let prevChar = '';
    
    for (let char of text) {
        if (vowels.includes(char) && !vowels.includes(prevChar)) {
            count++;
        }
        prevChar = char;
    }
    
    return Math.max(1, count);
}

function addReadabilityIndicator(item, score) {
    const header = item.querySelector('.note-header');
    if (header) {
        const indicator = document.createElement('span');
        indicator.className = 'readability-indicator';
        
        let level, color;
        if (score >= 80) {
            level = 'Kolay';
            color = '#28a745';
        } else if (score >= 60) {
            level = 'Orta';
            color = '#ffc107';
        } else {
            level = 'Zor';
            color = '#dc3545';
        }
        
        indicator.textContent = `📖 ${level}`;
        indicator.style.cssText = `
            background: ${color};
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 8px;
        `;
        
        header.appendChild(indicator);
    }
}

function analyzeSentiment(text) {
    const positiveWords = ['iyi', 'güzel', 'mükemmel', 'harika', 'başarılı', 'olumlu', 'iyi', 'güzel'];
    const negativeWords = ['kötü', 'kötü', 'problem', 'sorun', 'zor', 'olumsuz', 'kötü', 'kötü'];
    
    const positiveCount = positiveWords.filter(word => 
        text.toLowerCase().includes(word.toLowerCase())
    ).length;
    
    const negativeCount = negativeWords.filter(word => 
        text.toLowerCase().includes(word.toLowerCase())
    ).length;
    
    if (positiveCount > negativeCount) return 'positive';
    if (negativeCount > positiveCount) return 'negative';
    return 'neutral';
}

function addSentimentIndicator(item, sentiment) {
    const header = item.querySelector('.note-header');
    if (header) {
        const indicator = document.createElement('span');
        indicator.className = `sentiment-indicator ${sentiment}`;
        
        let icon, text, color;
        switch (sentiment) {
            case 'positive':
                icon = '😊';
                text = 'Pozitif';
                color = '#28a745';
                break;
            case 'negative':
                icon = '😔';
                text = 'Negatif';
                color = '#dc3545';
                break;
            default:
                icon = '😐';
                text = 'Nötr';
                color = '#6c757d';
        }
        
        indicator.textContent = `${icon} ${text}`;
        indicator.style.cssText = `
            background: ${color};
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 8px;
        `;
        
        header.appendChild(indicator);
    }
}

function addNotesGuidelines() {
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

function initializeNotesDisplay() {
    // Add real-time notes updates
    const noteItems = document.querySelectorAll('.note-item');
    
    noteItems.forEach(item => {
        const noteText = item.querySelector('.note-text');
        
        if (noteText) {
            // Update display every hour
            setInterval(() => {
                updateNotesDisplay(item);
            }, 60 * 60 * 1000); // 1 hour
            
            // Initial update
            updateNotesDisplay(item);
        }
    });
}

function updateNotesDisplay(item) {
    const noteText = item.querySelector('.note-text');
    const noteStats = item.querySelector('.note-stats');
    
    if (noteText && noteStats) {
        // Update stats
        const text = noteText.textContent;
        const charCount = noteStats.querySelector('.char-count');
        const wordCount = noteStats.querySelector('.word-count');
        const lineCount = noteStats.querySelector('.line-count');
        
        if (charCount) charCount.textContent = `${text.length} karakter`;
        if (wordCount) {
            const words = text.trim().split(/\s+/).filter(word => word.length > 0);
            wordCount.textContent = `${words.length} kelime`;
        }
        if (lineCount) {
            const lines = text.split('\n').filter(line => line.trim().length > 0);
            lineCount.textContent = `${lines.length} satır`;
        }
    }
}

function addRippleStyles() {
    const rippleStyle = document.createElement('style');
    rippleStyle.textContent = `
        .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(111, 66, 193, 0.6);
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
        
        .note-item {
            transition: all 0.3s ease;
        }
        
        .note-item:hover .note-header i {
            transform: scale(1.1);
        }
        
        .note-type {
            transition: all 0.3s ease;
        }
        
        .note-item:hover .note-type {
            color: #5a32a3;
        }
        
        .note-stats span {
            transition: all 0.3s ease;
        }
        
        .note-item:hover .note-stats span {
            transform: translateY(-2px);
        }
        
        .guideline-item {
            transition: all 0.3s ease;
        }
        
        .guideline-item:hover {
            transform: translateY(-2px) scale(1.02);
        }
        
        .readability-indicator,
        .sentiment-indicator {
            transition: all 0.3s ease;
        }
        
        .note-item:hover .readability-indicator,
        .note-item:hover .sentiment-indicator {
            transform: scale(1.05);
        }
        
        mark {
            background: #fff3cd;
            color: #856404;
            padding: 2px 4px;
            border-radius: 4px;
            font-weight: 600;
        }
        
        .note-text p {
            margin: 8px 0;
        }
        
        .note-text p:first-child {
            margin-top: 0;
        }
        
        .note-text p:last-child {
            margin-bottom: 0;
        }
    `;
    document.head.appendChild(rippleStyle);
}

// Export functions for potential external use
window.NotesManager = {
    initNotesSection,
    updateNotesCounters,
    addNotesFeatures,
    addNotesGuidelines,
    updateNotesDisplay,
    addTextEnhancement,
    addNoteTypeIndicators
};
