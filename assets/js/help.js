/**
 * YUNUS ERP HR System - Help Page JavaScript
 * Minimal implementation for search and modal functionality
 */

document.addEventListener('DOMContentLoaded', function() {
    initializeHelpPage();
});

function initializeHelpPage() {
    // Initialize search functionality
    const searchInput = document.getElementById('help-search');
    if (searchInput) {
        let searchTimeout;

        // Add input event listener with 3-second debouncing
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                performSearch(searchInput.value.trim());
                // Re-focus the search input after search
                setTimeout(function() {
                    searchInput.focus();
                }, 10);
            }, 3000); // 3-second debounce to let user finish typing
        });

        // Add enter key support - immediate search on Enter
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchTimeout);
                performSearch(searchInput.value.trim());
                // Re-focus the search input after search
                setTimeout(function() {
                    searchInput.focus();
                }, 10);
            }
        });

        // Focus on search input if it's empty
        if (!searchInput.value.trim()) {
            searchInput.focus();
        }
    }

    // Initialize modal functionality
    const helpDetailModal = document.getElementById('helpDetailModal');
    if (helpDetailModal) {
        helpDetailModal.addEventListener('hidden.bs.modal', function() {
            // Clear modal content when closed
            document.getElementById('helpDetailContent').innerHTML = '';
        });
    }
}

function performSearch(query) {
    if (query.length === 0) {
        // If search is empty, reload the page without query parameters
        window.location.href = window.location.pathname;
        return;
    }

    // Update URL without page reload
    const url = new URL(window.location);
    url.searchParams.set('q', query);
    window.history.pushState({}, '', url);

    // Skip loading state - no visual indication

    // Perform AJAX search instead of page reload
    fetch(window.location.pathname + '?q=' + encodeURIComponent(query))
        .then(response => response.text())
        .then(html => {
            // Extract the main content from the response
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            // Replace the main content
            const newMain = doc.querySelector('main');
            const currentMain = document.querySelector('main');
            if (newMain && currentMain) {
                currentMain.innerHTML = newMain.innerHTML;
            }

            // Re-initialize search functionality for the new content
            initializeHelpPage();

            // Restore search input value and focus
            const searchInput = document.getElementById('help-search');
            if (searchInput) {
                searchInput.value = query;
                setTimeout(function() {
                    searchInput.focus();
                    // Set cursor to end of text
                    searchInput.setSelectionRange(query.length, query.length);
                }, 10);
            }
        })
        .catch(error => {
            console.error('Search failed:', error);
            // Fallback to page reload if AJAX fails
            window.location.reload();
        });
}

function showHelpDetail(helpId) {
    // Show loading in modal
    const modalContent = document.getElementById('helpDetailContent');
    modalContent.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Yükleniyor...</span>
            </div>
            <div class="mt-2 text-medium">Yardım içeriği yükleniyor...</div>
        </div>
    `;

    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('helpDetailModal'));
    modal.show();

    // Fetch help detail content
    fetchHelpDetail(helpId);
}

function fetchHelpDetail(helpId) {
    // Create AJAX request to get help detail
    const xhr = new XMLHttpRequest();
    xhr.open('GET', 'ajax/get_help_detail.php?id=' + encodeURIComponent(helpId), true);

    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                const response = JSON.parse(xhr.responseText);
                if (response.success) {
                    displayHelpDetail(response.data);
                } else {
                    showHelpDetailError(response.message || 'Yardım içeriği yüklenirken hata oluştu.');
                }
            } catch (e) {
                showHelpDetailError('Yardım içeriği işlenirken hata oluştu.');
            }
        } else {
            showHelpDetailError('Sunucu hatası: ' + xhr.status);
        }
    };

    xhr.onerror = function() {
        showHelpDetailError('Bağlantı hatası. Lütfen tekrar deneyin.');
    };

    xhr.send();
}

function displayHelpDetail(helpData) {
    const modalContent = document.getElementById('helpDetailContent');

    // Update modal title
    const modalTitle = document.getElementById('helpDetailModalLabel');
    if (modalTitle) {
        modalTitle.textContent = helpData.title || 'Yardım Detayı';
    }

    // Format content with proper HTML
    let contentHtml = `
        <div class="help-detail">
            <div class="mb-3">
                <span class="badge bg-primary">${helpData.category || 'Genel'}</span>
            </div>
            <div class="content">
                ${formatHelpContent(helpData.content)}
            </div>
    `;

    // Add keywords if available
    if (helpData.keywords) {
        contentHtml += `
            <div class="mt-3 pt-3 border-top">
                <small class="text-medium">
                    <strong>İlgili kelimeler:</strong> ${helpData.keywords}
                </small>
            </div>
        `;
    }

    contentHtml += '</div>';

    modalContent.innerHTML = contentHtml;
}

function formatHelpContent(content) {
    if (!content) return '';

    // Basic formatting - convert line breaks to paragraphs
    const paragraphs = content.split('\n\n').filter(p => p.trim());
    return paragraphs.map(p => `<p class="mb-2">${p.trim()}</p>`).join('');
}

function showHelpDetailError(message) {
    const modalContent = document.getElementById('helpDetailContent');
    modalContent.innerHTML = `
        <div class="alert alert-danger" role="alert">
            <i class="fa-solid fa-exclamation-triangle me-2" aria-hidden="true"></i>
            ${message}
        </div>
    `;
}

// Utility function for debounced search
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Add keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl/Cmd + K to focus search
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        const searchInput = document.getElementById('help-search');
        if (searchInput) {
            searchInput.focus();
            searchInput.select();
        }
    }

    // Escape to clear search
    if (e.key === 'Escape') {
        const searchInput = document.getElementById('help-search');
        if (searchInput && document.activeElement === searchInput) {
            searchInput.value = '';
            performSearch('');
        }
    }
});
