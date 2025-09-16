<?php

/**
 * YUNUS ERP HR System - Unified Footer Component
 * Minimal, elegant footer for ALL pages - No code duplication
 * Uses Bootstrap 5 classes only - No custom CSS
 */

/**
 * Render unified footer for ALL pages
 * Minimal, consistent footer with no code duplication
 * Uses Bootstrap 5 classes only - No custom CSS
 */
function render_footer($show_links = false) {
    ?>
    <footer class="border-top py-3" style="background-color: #1c202a; border-color: #456a95 !important;">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <div class="d-flex flex-column flex-md-row align-items-center gap-2">
                        <span class="text-light fw-bold">
                            <i class="fa-solid fa-building me-1" aria-hidden="true"></i>
                            YUNUS ERP HR Modülü
                        </span>&nbsp;&nbsp;
                        <span class="text-light small">
                            <i class="fa-solid fa-copyright me-1" aria-hidden="true"></i>
                            <?= date('Y') ?> YUNUS ERP HR
                        </span>
                    </div>
                </div>
 
            </div>
        </div>
    </footer>
    <?php
}
?>
