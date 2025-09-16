/**
 * Personnel Detail Military Section JavaScript
 * Handles interactive functionality for military service information
 */

(function() {
    'use strict';

    // DOM Ready
    document.addEventListener('DOMContentLoaded', function() {
        initializeMilitarySection();
    });

    /**
     * Initialize the military section
     */
    function initializeMilitarySection() {
        console.log('Initializing Military Section...');
        
        // Add event listeners
        addEventListeners();
        
        // Initialize tooltips if available
        initializeTooltips();
        
        // Add smooth scrolling for navigation
        addSmoothScrolling();
        
        // Initialize status badge animations
        initializeStatusBadges();
    }

    /**
     * Add event listeners to interactive elements
     */
    function addEventListeners() {
        // Add click handlers for military records
        const militaryRecords = document.querySelectorAll('.military-record');
        militaryRecords.forEach(record => {
            record.addEventListener('click', function(e) {
                // Don't trigger if clicking on interactive elements
                if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON' || 
                    e.target.closest('.btn') || e.target.closest('a')) {
                    return;
                }
                
                // Toggle record expansion
                toggleRecordExpansion(this);
            });
        });

        // Add keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                // Close any expanded records
                closeAllExpandedRecords();
            }
        });
    }

    /**
     * Toggle record expansion
     */
    function toggleRecordExpansion(record) {
        const isExpanded = record.classList.contains('expanded');
        
        if (isExpanded) {
            record.classList.remove('expanded');
            record.style.maxHeight = null;
        } else {
            // Close other expanded records first
            closeAllExpandedRecords();
            
            // Expand this record
            record.classList.add('expanded');
            const content = record.querySelector('.record-content');
            if (content) {
                record.style.maxHeight = record.scrollHeight + 'px';
            }
        }
    }

    /**
     * Close all expanded records
     */
    function closeAllExpandedRecords() {
        const expandedRecords = document.querySelectorAll('.military-record.expanded');
        expandedRecords.forEach(record => {
            record.classList.remove('expanded');
            record.style.maxHeight = null;
        });
    }

    /**
     * Initialize tooltips for better UX
     */
    function initializeTooltips() {
        // Check if tooltip library is available
        if (typeof tippy !== 'undefined') {
            const tooltipElements = document.querySelectorAll('[data-tooltip]');
            tooltipElements.forEach(element => {
                tippy(element, {
                    content: element.getAttribute('data-tooltip'),
                    placement: 'top',
                    animation: 'scale',
                    duration: [200, 150]
                });
            });
        }
    }

    /**
     * Add smooth scrolling for navigation
     */
    function addSmoothScrolling() {
        const links = document.querySelectorAll('a[href^="#"]');
        links.forEach(link => {
            link.addEventListener('click', function(e) {
                const href = this.getAttribute('href');
                if (href.startsWith('#')) {
                    e.preventDefault();
                    const target = document.querySelector(href);
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                }
            });
        });
    }

    /**
     * Initialize status badge animations
     */
    function initializeStatusBadges() {
        const statusBadges = document.querySelectorAll('.status-badge');
        statusBadges.forEach(badge => {
            // Add pulse animation for certain statuses
            const status = badge.textContent.trim().toLowerCase();
            if (status === 'tecilli' || status === 'beklemede') {
                badge.classList.add('pulse');
            }
            
            // Add hover effect
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05)';
            });
            
            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });
    }

    /**
     * Export military data to CSV
     */
    function exportToCSV() {
        const militaryRecords = document.querySelectorAll('.military-record');
        if (militaryRecords.length === 0) {
            alert('No military records to export');
            return;
        }

        let csvContent = 'data:text/csv;charset=utf-8,';
        csvContent += 'Record,Status,Start Date,End Date,Duty Location,Rank,Postponement Date,Description,Notes\n';

        militaryRecords.forEach((record, index) => {
            const status = record.querySelector('.status-badge')?.textContent.trim() || '';
            const startDate = getFieldValue(record, 'Başlama Tarihi') || '';
            const endDate = getFieldValue(record, 'Bitiş Tarihi') || '';
            const dutyLocation = getFieldValue(record, 'Görev Yeri') || '';
            const rank = getFieldValue(record, 'Rütbe') || '';
            const postponementDate = getFieldValue(record, 'Tecil Tarihi') || '';
            const description = getFieldValue(record, 'Açıklama') || '';
            const notes = getFieldValue(record, 'Notlar') || '';

            const row = [
                `Record ${index + 1}`,
                `"${status}"`,
                `"${startDate}"`,
                `"${endDate}"`,
                `"${dutyLocation}"`,
                `"${rank}"`,
                `"${postponementDate}"`,
                `"${description}"`,
                `"${notes}"`
            ].join(',');

            csvContent += row + '\n';
        });

        const encodedUri = encodeURI(csvContent);
        const link = document.createElement('a');
        link.setAttribute('href', encodedUri);
        link.setAttribute('download', `military_records_${new Date().toISOString().split('T')[0]}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    /**
     * Get field value from record
     */
    function getFieldValue(record, fieldLabel) {
        const label = record.querySelector(`label:contains("${fieldLabel}")`);
        if (label) {
            const span = label.nextElementSibling;
            return span ? span.textContent.trim() : '';
        }
        return '';
    }

    /**
     * Print military section
     */
    function printMilitarySection() {
        window.print();
    }

    /**
     * Search/filter military records
     */
    function filterMilitaryRecords(searchTerm) {
        const records = document.querySelectorAll('.military-record');
        const searchLower = searchTerm.toLowerCase();

        records.forEach(record => {
            const text = record.textContent.toLowerCase();
            const isVisible = text.includes(searchLower);
            record.style.display = isVisible ? 'block' : 'none';
        });

        // Show/hide no results message
        const visibleRecords = document.querySelectorAll('.military-record[style*="block"], .military-record:not([style*="none"])');
        const noDataElement = document.querySelector('.no-data');
        if (noDataElement) {
            noDataElement.style.display = visibleRecords.length === 0 ? 'block' : 'none';
        }
    }

    /**
     * Sort military records by date
     */
    function sortMilitaryRecords(sortBy = 'startDate') {
        const recordsContainer = document.querySelector('.military-records');
        const records = Array.from(recordsContainer.querySelectorAll('.military-record'));

        records.sort((a, b) => {
            let dateA, dateB;

            switch (sortBy) {
                case 'startDate':
                    dateA = new Date(getFieldValue(a, 'Başlama Tarihi') || '1900-01-01');
                    dateB = new Date(getFieldValue(b, 'Başlama Tarihi') || '1900-01-01');
                    break;
                case 'endDate':
                    dateA = new Date(getFieldValue(a, 'Bitiş Tarihi') || '1900-01-01');
                    dateB = new Date(getFieldValue(b, 'Bitiş Tarihi') || '1900-01-01');
                    break;
                default:
                    return 0;
            }

            return dateA - dateB;
        });

        // Reorder records in DOM
        records.forEach(record => {
            recordsContainer.appendChild(record);
        });
    }

    // Expose functions to global scope for external use
    window.MilitarySection = {
        exportToCSV,
        printMilitarySection,
        filterMilitaryRecords,
        sortMilitaryRecords,
        toggleRecordExpansion,
        closeAllExpandedRecords
    };

    // Add CSS for animations
    const style = document.createElement('style');
    style.textContent = `
        .military-record {
            transition: max-height 0.3s ease-in-out;
            overflow: hidden;
        }
        
        .military-record.expanded {
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        
        .status-badge.pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
        
        .military-record:hover {
            cursor: pointer;
        }
        
        .military-record:hover .record-header {
            background: linear-gradient(135deg, #5a6fd8 0%, #6a4190 100%);
        }
    `;
    document.head.appendChild(style);

})();
