<?php

/**
 * YUNUS ERP HR System - Unified Header Component
 * Completely rebuilt from scratch following strict CSS rules
 * Uses ONLY approved color palette: #456a95, #1c202a, #323941, #fefffe
 * No custom CSS - Bootstrap utilities + palette.css only
 */

// Ensure Config class is available
require_once __DIR__ . '/Config.php';

// Ensure Security class is available for CSP headers
require_once __DIR__ . '/Security.php';

// Ensure functions are available
require_once __DIR__ . '/functions.php';

/**
 * Build standardized header button with icon-only design
 * Uses only Bootstrap classes and palette colors
 */
function build_header_button($href, $icon, $class = 'btn btn-outline-secondary', $title = '') {
    if (empty($icon)) {
        $icon = 'fa-question-circle';
    }
    
    $icon_html = "<i class=\"fa-solid {$icon}\" aria-hidden=\"true\"></i>";
    $title_attr = $title ? " title=\"" . htmlspecialchars($title) . "\"" : '';
    
    return "<a href=\"" . htmlspecialchars($href) . "\" class=\"{$class}\"{$title_attr} aria-label=\"" . htmlspecialchars($title) . "\">" . 
           $icon_html . "</a>";
}

/**
 * Build standardized header action group
 */
function build_header_button_group($buttons, $group_class = 'd-flex align-items-center') {
    if (empty($buttons)) {
        return '';
    }
    
    $button_html = '';
    foreach ($buttons as $button) {
        $href = $button['href'] ?? '#';
        $icon = $button['icon'] ?? 'fa-question-circle';
        $class = $button['class'] ?? 'btn btn-outline-secondary';
        $title = $button['title'] ?? 'Button';
        
        $button_html .= build_header_button($href, $icon, $class, $title);
    }
    
    return "<div class=\"{$group_class}\" role=\"group\">{$button_html}</div>";
}

/**
 * Build standardized header content with user info and actions
 */
function build_header_content($buttons = [], $show_user_info = true) {
    $content = '';
    
    // Add action buttons if provided
    if (!empty($buttons)) {
        $content .= build_header_button_group($buttons);
    }
    
    return $content;
}

/**
 * Render the main header component
 */
function render_header($title, $back_link = '', $right_content = '', $show_logout = true) {
    $config = Config::getInstance();
    
    // Get current user information
    $user = $_SESSION['user'] ?? [];
    $employee = $_SESSION['employee'] ?? [];
    
    // Build display name
    $displayName = '';
    if (!empty($user['kullanici_adi'])) {
        $displayName = $user['kullanici_adi'];
    } elseif (!empty($employee['ad']) || !empty($employee['soyad'])) {
        $displayName = trim(($employee['ad'] ?? '') . ' ' . ($employee['soyad'] ?? ''));
    } else {
        $displayName = 'Kullanıcı';
    }
    
    // Determine user type
    $userType = 'Kullanıcı';
    $permissions = [];
    try {
        if (function_exists('get_user_permissions')) {
            $permissions = get_user_permissions();
        } else {
            $permissions = $_SESSION['permissions'] ?? [];
        }
    } catch (Exception $e) {
        $permissions = $_SESSION['permissions'] ?? [];
    }
    
    if (is_array($permissions)) {
        if (in_array('Administrator', $permissions) || 
            in_array('admin', array_map('strtolower', $permissions)) ||
            in_array('yönetici', $permissions)) {
            $userType = 'Yönetici';
        }
    }
    
    ?>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background-color: #1c202a;" role="navigation" aria-label="Ana navigasyon">
        <div class="container-fluid">
            <!-- Brand Section -->
            <div class="navbar-brand d-flex align-items-center">
                <?php if ($back_link): ?>
                    <a href="<?= htmlspecialchars($back_link) ?>" 
                       class="btn btn-outline-light btn-sm me-3"
                       aria-label="Önceki sayfaya dön"
                       title="Dashboard'a dön">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
                <span class="fw-bold text-light">example_company ERP</span>
            </div>
            
            <!-- Toggle button for mobile -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Collapsible content -->
            <div class="collapse navbar-collapse" id="navbarSupportedContent">
                <!-- Left side navigation -->
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item active">
                        <a class="nav-link text-light" href="dashboard.php">İnsan Kaynakları Modülü <span class="sr-only">(current)</span></a>
                    </li>
                </ul>
                
                <!-- Center section for custom buttons/content -->
                <?php if (!empty($right_content)): ?>
                    <div class="navbar-nav mx-auto">
                        <?= $right_content ?>
                    </div>
                <?php endif; ?>
                
                <!-- Right side user actions -->
                <div class="navbar-nav ms-auto align-items-center">
                    <!-- Help Button -->
                    <div class="nav-item me-3" id="help-icon-container">
                        <a href="help.php"
                           class="btn btn-outline-light btn-sm"
                           aria-label="Yardım"
                           title="Yardım"
                           style="display: inline-block !important; visibility: visible !important;">
                            <i class="fa-solid fa-question-circle" aria-hidden="true"></i>
                        </a>
                    </div>

                    <!-- User Info Dropdown -->
                    <div class="nav-item dropdown me-3">
                        <button class="btn btn-outline-light dropdown-toggle" 
                                type="button" 
                                id="userDropdown" 
                                data-bs-toggle="dropdown" 
                                aria-expanded="false">
                            <i class="fa-solid fa-user me-2" aria-hidden="true"></i>
                            <span class="d-none d-sm-inline"><?= htmlspecialchars($displayName) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" style="background-color: #323941; border-color: #456a95;" aria-labelledby="userDropdown">
                            <li><h6 class="dropdown-header text-light">Hoş geldiniz</h6></li>
                            <li><span class="dropdown-item-text fw-bold text-light"><?= htmlspecialchars($displayName) ?></span></li>
                            <li><span class="dropdown-item-text"><small class="text-light"><?= htmlspecialchars($userType) ?></small></span></li>
                            <li><hr class="dropdown-divider" style="border-color: #456a95;"></li>
                            <li><a class="dropdown-item text-light" href="../public/kullanici_bilgileri.php" style="color: #fefffe !important;"><i class="fa-solid fa-user-cog me-2"></i>Profil</a></li>
                        </ul>
                    </div>
                    
                    <!-- Logout Button -->
                    <?php if ($show_logout): ?>
                        <div class="nav-item me-3">
                            <button type="button"
                                    onclick="confirmLogout()"
                                    class="btn btn-outline-light btn-sm"
                                    aria-label="Sistemden çıkış yap"
                                    title="Çıkış yap"
                                    style="display: inline-block !important; visibility: visible !important; min-width: 80px;">
                                <i class="fa-solid fa-sign-out-alt" aria-hidden="true"></i>
                                <span class="ms-1" style="display: inline !important;">ÇIKIŞ</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <!-- Debug: Show when logout is disabled -->
                        <div class="nav-item me-3">
                            <span class="text-light">Logout disabled</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Logout Confirmation Script -->
    <script>
    function confirmLogout() {
        if (confirm('Çıkış yapmak istediğinizden emin misiniz?')) {
            // Clear analytics tooltip session storage on logout
            sessionStorage.removeItem('analytics_tooltip_shown');
            window.location.href = 'logout.php';
        }
    }

    // Help Icon Shine Effect Management
    document.addEventListener('DOMContentLoaded', function() {
        initializeHelpShine();
    });

    function initializeHelpShine() {
        // Only show help shine on dashboard.php
        if (!window.location.pathname.endsWith('dashboard.php')) {
            return;
        }
        const helpContainer = document.getElementById('help-icon-container');
        if (!helpContainer) {
            console.error('Help shine: Container not found!');
            return;
        }
   // Only show help shine on dashboard.php
   if ( window.location.pathname.endsWith('dashboard.php')) {
    helpContainer.classList.add('help-icon-shine');
        }
        // Add shine class immediately for testing
       

        // Trigger full shine effect after short delay
        setTimeout(function() {
            triggerHelpShine();
        }, 1000);

        // Check for session-based first visit trigger
        <?php if (isset($_SESSION['user']) && !isset($_SESSION['help_shine_shown'])): ?>
            triggerHelpShine();
            <?php $_SESSION['help_shine_shown'] = true; ?>
        <?php endif; ?>

        // Set up 5-minute auto-show timer
        setupAutoShineTimer();

        // Check if we should show based on localStorage timing
        checkLocalStorageTiming();
    }

    function triggerHelpShine() {
        const helpContainer = document.getElementById('help-icon-container');
        if (!helpContainer) {
            return;
        }

        // Add shine class
        helpContainer.classList.add('help-icon-shine');

        // Check if the icon element exists for fallback animation
        const iconElement = helpContainer.querySelector('.fa-question-circle');
        if (iconElement) {
            // FALLBACK: Direct JavaScript animation
            let scale = 1;
            let growing = true;
            const fallbackInterval = setInterval(function() {
                if (growing) {
                    scale += 0.1;
                    if (scale >= 1.5) growing = false;
                } else {
                    scale -= 0.1;
                    if (scale <= 1) {
                        growing = true;
                        scale = 1;
                    }
                }
                iconElement.style.transform = `scale(${scale})`;
                iconElement.style.color = scale > 1.2 ? '#ff0000' : '#ffc107';
            }, 100);

            // Stop fallback after 4 seconds
            setTimeout(function() {
                clearInterval(fallbackInterval);
                iconElement.style.transform = 'scale(1)';
                iconElement.style.color = '';
            }, 4000);
        }

        // Update localStorage timestamp
        localStorage.setItem('help_shine_last_shown', Date.now().toString());

        // Remove shine class after animation completes
        setTimeout(function() {
            helpContainer.classList.remove('help-icon-shine');
        }, 4000);
    }

    function setupAutoShineTimer() {
        // Check every minute for the 5-minute timer
        setInterval(function() {
            const lastShown = localStorage.getItem('help_shine_last_shown');
            if (lastShown) {
                const timeSinceLastShow = Date.now() - parseInt(lastShown);
                const fiveMinutes = 5 * 60 * 1000; // 5 minutes in milliseconds

                if (timeSinceLastShow >= fiveMinutes) {
                    triggerHelpShine();
                }
            } else {
                // First time ever - show immediately
                triggerHelpShine();
            }
        }, 60000); // Check every minute
    }

    function checkLocalStorageTiming() {
        const lastShown = localStorage.getItem('help_shine_last_shown');
        if (!lastShown) {
            // Never shown before - show immediately
            setTimeout(function() {
                triggerHelpShine();
            }, 1000); // Small delay to ensure page is loaded
        }
    }

    // Manual trigger function for testing/debugging
    window.triggerHelpShine = triggerHelpShine;

    // Debug functions
    window.debugHelpShine = function() {
        console.log('Help Shine Debug Info:');
        console.log('- Container exists:', !!document.getElementById('help-icon-container'));
        console.log('- Last shown timestamp:', localStorage.getItem('help_shine_last_shown'));
        console.log('- Time since last show:', localStorage.getItem('help_shine_last_shown') ?
            (Date.now() - parseInt(localStorage.getItem('help_shine_last_shown'))) / 1000 + ' seconds' : 'Never');
        console.log('- PHP Session user:', <?php echo isset($_SESSION['user']) ? 'true' : 'false'; ?>);
        console.log('- PHP Session shine shown:', <?php echo isset($_SESSION['help_shine_shown']) ? 'true' : 'false'; ?>);
    };

    window.resetHelpShine = function() {
        localStorage.removeItem('help_shine_last_shown');
        console.log('Help shine localStorage reset');
    };
    </script>
    <?php
}

/**
 * Render complete HTML head section
 * Follows strict CSS rules - only Bootstrap + palette.css
 */
function render_html_head($title, $additional_js = '', $additional_css = '') {
    $config = Config::getInstance();
    $security = Security::getInstance();
    
    // Only approved external stylesheets
    $favicon_url = $config->getAssetUrl('images/example_companylogo.png');
    
    ?>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="description" content="İnsan Kaynakları Modülü - <?= htmlspecialchars($title) ?>">
        <meta name="author" content="YUNUS ERP HR">
        <meta name="robots" content="noindex, nofollow">
        
        <title><?= htmlspecialchars($title) ?> - İnsan Kaynakları Modülü</title>
        
        <!-- Favicon -->
        <link rel="icon" type="image/png" href="<?= htmlspecialchars($favicon_url) ?>">
        
        <!-- FontAwesome Icons - ONLY approved icon set -->
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

        <!-- Bootstrap CSS - UI foundation -->
        <link rel="stylesheet" href="<?= htmlspecialchars($config->getAssetUrl('css/bootstrap.min.css')) ?>">
        
        <!-- ERP-HR Color Palette CSS - ONLY authorized custom stylesheet -->
        <link rel="stylesheet" href="<?= htmlspecialchars($config->getAssetUrl('css/palette.css')) ?>">
        
        <!-- Bootstrap Bundle JS -->
        <script src="<?= htmlspecialchars($config->getAssetUrl('js/bootstrap.bundle.min.js')) ?>" defer></script>
        
        <!-- Additional CSS and JS -->
        <?= $additional_css ?>
        <?= $additional_js ?>
    </head>
    <?php
}

/**
 * Render complete HTML page structure
 */
function render_full_page(
    $title,
    $content = '',
    $show_header = true,
    $back_link = '',
    $show_logout = true,
    $right_content = '',
    $main_class = 'container',
    $additional_js = '',
    $additional_css = ''
) {
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="tr">
    <?php render_html_head($title, $additional_js, $additional_css); ?>
    <body class="d-flex flex-column min-vh-100">
        <?php if ($show_header): ?>
            <?php render_header($title, $back_link, $right_content, $show_logout); ?>
        <?php endif; ?>

        <main id="main-content" class="<?= htmlspecialchars($main_class) ?> py-4 flex-grow-1">
            <?= $content ?>
        </main>

        <!-- Skip to main content link for accessibility -->
        <a href="#main-content" class="sr-only sr-only-focusable">
            Ana içeriğe geç
        </a>
        
        <?php 
        if (function_exists('render_footer')) {
            render_footer();
        }
        ?>
    </body>
    </html>
    <?php
    $html = ob_get_clean();
    echo $html;
}

/**
 * Backward compatibility wrappers
 */
function render_page($title, $back_link = '', $content = '', $show_logout = true, $additional_js = '', $additional_css = '') {
    render_full_page(
        $title,
        $content,
        true,
        $back_link,
        $show_logout,
        '',
        'container',
        $additional_js,
        $additional_css
    );
}

function render_html_structure($title, $body_content, $additional_js = '', $additional_css = '') {
    render_full_page(
        $title,
        $body_content,
        false,
        '',
        false,
        '',
        '',
        $additional_js,
        $additional_css
    );
}

?> 