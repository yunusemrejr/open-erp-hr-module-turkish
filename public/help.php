<?php
/**
 * YUNUS ERP HR System - Help Page
 * Dynamic help system with permission-based content
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Define development mode constant
if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Start session
session_start();

// Reliable session authentication check
if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    // User is properly authenticated
    $employee_id = $_SESSION['employee_id'];
    $personnel_id = $_SESSION['personel_id'] ?? $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];

    // Log session values accessed in help page
    error_log("[HELP_PAGE] Session values accessed:");
    error_log("[HELP_PAGE] - SESSION employee_id: " . ($_SESSION['employee_id'] ?? 'null'));
    error_log("[HELP_PAGE] - SESSION personel_id: " . ($_SESSION['personel_id'] ?? 'null'));
    error_log("[HELP_PAGE] - SESSION kullanici_id: " . ($_SESSION['kullanici_id'] ?? 'null'));
    error_log("[HELP_PAGE] - Variable employee_id: $employee_id");
    error_log("[HELP_PAGE] - Variable personnel_id: $personnel_id");
    error_log("[HELP_PAGE] - User kullanici_id: " . ($user['kullanici_id'] ?? 'null'));

    // Ensure user data is properly structured
    if (!isset($user['kullaniciadi'])) {
        $user['kullaniciadi'] = $user['kullanici_adi'] ?? 'Kullanıcı';
    }

    // Log successful authentication check
    error_log("Help page access: Employee ID $employee_id authenticated successfully");
} else {
    // Not authenticated - redirect to login
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') .
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

    // Use configuration-based authentication URL
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);

    header('Location: ' . $redirectUrl);
    exit;
}

// Load required includes for logging functions
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';

// Check if user has any HR permissions
if (empty($permissions)) {
    // Log permission denial for audit trail
    log_unauthorized_access('help', 'access', 'No HR permissions found - empty permissions array', [
        'user_permissions' => $permissions,
        'page' => 'help.php',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // No HR permissions - show access denied
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
        <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
        <style>
            :root {
                --primary-blue: #456a95;
                --dark-navy: #1c202a;
                --medium-gray: #323941;
                --light-gray: #dbdbdb;
                --pure-white: #fefffe;
            }
            body { background-color: var(--light-gray) !important; }
            .text-primary { color: var(--primary-blue) !important; }
            .text-dark { color: var(--dark-navy) !important; }
            .text-medium { color: var(--medium-gray) !important; }
            .bg-primary { background-color: var(--primary-blue) !important; }
            .bg-dark { background-color: var(--dark-navy) !important; }
            .bg-light { background-color: var(--pure-white) !important; }
            .btn-primary { background-color: var(--primary-blue) !important; border-color: var(--primary-blue) !important; color: var(--pure-white) !important; }
        </style>
    </head>
    <body>
        <main class='container py-4'>
            <div class='row justify-content-center'>
                <div class='col-12 col-md-8 col-lg-6'>
                    <div class='card border-0 shadow-primary bg-light'>
                        <div class='card-header bg-dark text-light'>
                            <h5 class='card-title mb-0'>
                                <i class='fa-solid fa-ban text-light me-2' aria-hidden='true'></i>
                                Erişim Reddedildi
                            </h5>
                        </div>
                        <div class='card-body text-center py-5'>
                            <i class='fa-solid fa-ban text-primary fa-3x mb-3' aria-hidden='true'></i>
                            <h3 class='h5 text-dark mb-3'>HR sistemine erişim izniniz bulunmamaktadır</h3>
                            <p class='text-medium mb-4'>Bu sayfayı görüntülemek için gerekli izinlere sahip değilsiniz.</p>
                            <a href='dashboard.php' class='btn btn-primary'>
                                <i class='fa-solid fa-home text-light me-2' aria-hidden='true'></i>
                                Ana Sayfaya Dön
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </body>
    </html>";
    exit;
}

// Include required files
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/footer.php';

// Initialize database manager
$dbManager = DatabaseManager::getInstance();

// Log help page access
log_page_access('help', [
    'employee_id' => $employee_id,
    'permissions_count' => count($permissions)
]);

// Function to get help content based on user permissions
function get_help_content($permissions) {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection();

    try {
        // Get all active help content
        $stmt = $pdo->prepare("SELECT * FROM help WHERE is_active = 1 ORDER BY display_order ASC, title ASC");
        $stmt->execute();
        $all_help = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filtered_help = [];

        foreach ($all_help as $help_item) {
            $required_permissions = json_decode($help_item['required_permissions'], true);

            if (is_array($required_permissions)) {
                // Special handling for leave approval help content
                if ($help_item['title'] === 'Bekleyen İzinler Nasıl Onaylanır?') {
                    // Allow users with view permission to see help, but they won't see action buttons
                    $has_permission = in_array('view_bekleyen_izinler_list_hr', $permissions) ||
                                    in_array('approve_bekleyen_izinler_of_anyone_hr', $permissions) ||
                                    in_array('Administrator', $permissions);
                } else {
                    // Check if user has any of the required permissions for other content
                    $has_permission = false;
                    foreach ($required_permissions as $req_perm) {
                        if (in_array($req_perm, $permissions) || in_array('Administrator', $permissions)) {
                            $has_permission = true;
                            break;
                        }
                    }
                }

                if ($has_permission) {
                    $filtered_help[] = $help_item;
                }
            } else {
                // If no specific permissions required, show to all users with HR access
                $filtered_help[] = $help_item;
            }
        }

        return $filtered_help;

    } catch (Exception $e) {
        error_log("Help content retrieval error: " . $e->getMessage());
        return [];
    }
}

// Function to get page URL for help content
function get_help_page_url($help_item) {
    $title = $help_item['title']; // Keep original case for exact matching

    // Log function call
    error_log("[HELP_PAGE_URL] get_help_page_url called for title: '$title'");

    // Map help titles to actual page URLs (exact title matching only)
    $page_mappings = [
        'İzin Talebi Nasıl Yapılır?' => 'izin_talep.php',
        'Bekleyen İzinler Nasıl Onaylanır?' => 'bekleyen_izinler.php',
        'Personel Listesi Nasıl Kullanılır?' => 'personnel_list.php',
        'İzin Durumu ve Bakiyeleri Nasıl Yönetilir?' => 'izinler.php',
        'Yeni Personel Nasıl Eklenir?' => 'personnel_create.php',
        'Departman Yönetimi Nasıl Yapılır?' => 'departman_list.php',
        'İzin Günleri Nasıl Düzenlenir?' => 'izinler.php',
        'Kullanıcı Bilgileri Nasıl Görüntülenir?' => 'kullanici_bilgileri.php',
        'Dashboard Nasıl Kullanılır?' => 'dashboard.php',
        'Sistem Logları Nasıl Görüntülenir?' => 'log.php',
        'HR Kontrol Merkezi Nasıl Kullanılır?' => 'hr_control_center.php',
        'Personel Bilgileri Nasıl Görüntülenir?' => 'personnel_detail_sections.php?id=' . (isset($_SESSION['personel_id']) ? $_SESSION['personel_id'] : $employee_id),
        'Personel Bilgileri Nasıl Düzenlenir?' => 'personnel_detail_sections.php?id=' . (isset($_SESSION['personel_id']) ? $_SESSION['personel_id'] : $employee_id),
        'Form Aksiyon Logları Nedir Ne Nasıl Görüntülenir?' => 'form_action_logs.php',
        'Normal Loglar ve Form Aksiyon Logları Arasındaki Farklar Nelerdir?' => 'log.php',
        'Şirket Kimlik Bilgileri Nasıl Düzenlenir?' => 'company_profile.php',
        'Demirbaşlar Nasıl Düzenlenir?' => 'demirbas_manage.php',
        'Personel Zimmeti Nedir Nasıl Eklenir?' => 'personnel_list.php',
        'Resmi Tatiller Nasıl Yönetilir?' => 'official_holiday_control_panel.php',
        'Organizasyon Hiyerarşisi Nasıl Yönetilir?' => 'personnel_hierarchy.php'
    ];

    // Exact title matching only - no partial matches
    if (isset($page_mappings[$title])) {
        $url = $page_mappings[$title];
        error_log("[HELP_PAGE_URL] URL found for '$title': $url");
        return $url;
    }

    error_log("[HELP_PAGE_URL] No URL mapping found for title: '$title'");
    return null; // No matching page found
}

// Function to search help content
function search_help_content($query, $permissions) {
    $all_help = get_help_content($permissions);

    if (empty($query)) {
        return $all_help;
    }

    $results = [];
    $search_terms = explode(' ', strtolower($query));

    foreach ($all_help as $help_item) {
        $score = 0;
        $title_lower = strtolower($help_item['title']);
        $content_lower = strtolower($help_item['content']);
        $keywords_lower = strtolower($help_item['keywords'] ?? '');
        $category_lower = strtolower($help_item['category'] ?? '');

        foreach ($search_terms as $term) {
            $term = trim($term);
            if (empty($term)) continue;

            // Title matches (highest weight)
            if (strpos($title_lower, $term) !== false) {
                $score += 10;
            }

            // Keywords matches (high weight)
            if (strpos($keywords_lower, $term) !== false) {
                $score += 8;
            }

            // Content matches (medium weight)
            if (strpos($content_lower, $term) !== false) {
                $score += 5;
            }

            // Category matches (low weight)
            if (strpos($category_lower, $term) !== false) {
                $score += 3;
            }
        }

        if ($score > 0) {
            $help_item['search_score'] = $score;
            $results[] = $help_item;
        }
    }

    // Sort by search score (highest first)
    usort($results, function($a, $b) {
        return $b['search_score'] <=> $a['search_score'];
    });

    return $results;
}

// Get search query if provided
$search_query = $_GET['q'] ?? '';
$help_content = search_help_content($search_query, $permissions);

// Build header content
$right_content = build_header_content([], true);

// Build the main content
ob_start();
?>

<main class="container py-4">
    <!-- Help Page Header -->
    <div class="row justify-content-center mb-5">
        <div class="col-12 col-md-8 col-lg-6 text-center">
            <h1 class="display-4 fw-bold text-dark mb-3">
                <i class="fa-solid fa-question-circle text-primary me-3" aria-hidden="true"></i>
                Size Nasıl Yardımcı Olabilirim?
            </h1>
            <p class="lead text-muted mb-4">İstediğiniz konuda yardım almak için arama yapın veya kategorilere göz atın.</p>

            <!-- Search Form -->
            <form method="GET" action="help.php" class="mb-4">
                <div class="input-group input-group-lg">
                    <input type="text"
                           name="q"
                           id="help-search"
                           class="form-control"
                           placeholder="Arama yapmak için yazın..."
                           value="<?= htmlspecialchars($search_query) ?>"
                           autocomplete="off"
                           aria-label="Yardım ara">
                    <button class="btn btn-primary" type="submit" aria-label="Ara">
                        <i class="fa-solid fa-search text-light" aria-hidden="true"></i>
                        <span class="ms-2 d-none d-sm-inline">Ara</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Search Results or Help Content -->
    <?php if (!empty($search_query)): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <h2 class="h4 text-dark mb-0">
                        <i class="fa-solid fa-search text-primary me-2" aria-hidden="true"></i>
                        "<?= htmlspecialchars($search_query) ?>" için arama sonuçları
                    </h2>
                    <a href="help.php" class="btn btn-outline-medium btn-sm">
                        <i class="fa-solid fa-times text-medium me-1" aria-hidden="true"></i>
                        Temizle
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Help Content -->
    <?php if (empty($help_content)): ?>
        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 text-center">
                <div class="card border-0 shadow-primary bg-light">
                    <div class="card-body py-5">
                        <i class="fa-solid fa-search text-medium fa-3x mb-3" aria-hidden="true"></i>
                        <h3 class="h5 text-muted mb-2">
                            <?php if (!empty($search_query)): ?>
                                Arama sonucu bulunamadı
                            <?php else: ?>
                                Yardım içeriği yükleniyor...
                            <?php endif; ?>
                        </h3>
                        <p class="text-muted mb-0">
                            <?php if (!empty($search_query)): ?>
                                Farklı anahtar kelimelerle tekrar deneyebilirsiniz.
                            <?php else: ?>
                                Lütfen bekleyin, yardım içeriği hazırlanıyor.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php
            $categories = [];
            foreach ($help_content as $item) {
                $category = $item['category'] ?? 'Genel';
                if (!isset($categories[$category])) {
                    $categories[$category] = [];
                }
                $categories[$category][] = $item;
            }

            foreach ($categories as $category_name => $category_items):
            ?>
                <div class="col-12">
                    <h3 class="h5 text-dark mb-3 border-bottom pb-2">
                        <i class="fa-solid fa-folder text-primary me-2" aria-hidden="true"></i>
                        <?= htmlspecialchars($category_name) ?>
                    </h3>

                    <div class="row g-3">
                        <?php foreach ($category_items as $item): ?>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="card h-100 border-0 shadow-primary bg-light">
                                    <div class="card-body">
                                        <h5 class="card-title h6 text-dark mb-2">
                                            <?= htmlspecialchars($item['title']) ?>
                                        </h5>
                                        <p class="card-text text-medium small mb-0">
                                            <?php
                                                $excerpt = $item['content'] ?? '';
                                                $excerpt = mb_substr($excerpt, 0, 120, 'UTF-8');
                                                echo htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8');
                                            ?>
                                            <?php if (strlen($item['content']) > 120): ?>
                                                ...
                                            <?php endif; ?>
                                        </p>
                                        <div class="mt-2">
                                            <small class="text-warning">
                                                <i class="fa-solid fa-triangle-exclamation me-1" style="color: #ffc107;"></i>
                                                Bahsi geçen bazı özellikler her kullanıcıda aktif olmayabilir
                                            </small>
                                        </div>
                                    </div>
                                    <div class="card-footer bg-light border-0 pt-0">
                                        <div class="d-flex justify-content-between align-items-center gap-2">
                                            <button class="btn btn-link btn-sm p-0 text-decoration-none text-primary"
                                                    onclick="showHelpDetail(<?= $item['help_id'] ?>)">
                                                <i class="fa-solid fa-info-circle text-primary me-1" aria-hidden="true"></i>
                                                Detayları Gör
                                            </button>
                                            <?php
                                            $page_url = get_help_page_url($item);
                                            if ($page_url): ?>
                                                <a href="<?= htmlspecialchars($page_url) ?>"
                                                   class="btn btn-primary btn-sm ms-auto">
                                                    <i class="fa-solid fa-arrow-right text-light me-1" aria-hidden="true"></i>
                                                    Oraya Git
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<!-- Help Detail Modal -->
<div class="modal fade" id="helpDetailModal" tabindex="-1" aria-labelledby="helpDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-light">
                <h5 class="modal-title" id="helpDetailModalLabel">Yardım Detayı</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body bg-light" id="helpDetailContent">
                <!-- Content will be loaded here -->
            </div>
            <div class="modal-footer bg-medium">
                <button type="button" class="btn btn-outline-dark text-dark" data-bs-dismiss="modal">
                    <i class="fa-solid fa-times text-dark me-1" aria-hidden="true"></i>
                    Kapat
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();

// Use the unified render_full_page function
try {
    render_full_page(
        'Yardım - İnsan Kaynakları Modülü',
        $content,
        true,   // show_header
        'dashboard.php', // back_link
        true,   // show_logout
        $right_content,
        'container-fluid',
        '<script src="' . htmlspecialchars($config->getAssetUrl('js/help.js')) . '" defer></script>', // additional_js
        ''      // additional_css
    );

} catch (Exception $e) {
    error_log("Help page render error: " . $e->getMessage());

    // Fallback display
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Yardım Sayfası Hatası - YUNUS ERP HR</title>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
        <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
        <style>
            :root {
                --primary-blue: #456a95;
                --dark-navy: #1c202a;
                --medium-gray: #323941;
                --light-gray: #dbdbdb;
                --pure-white: #fefffe;
            }
            body { background-color: var(--light-gray) !important; }
            .text-primary { color: var(--primary-blue) !important; }
            .text-dark { color: var(--dark-navy) !important; }
            .text-medium { color: var(--medium-gray) !important; }
            .bg-primary { background-color: var(--primary-blue) !important; }
            .bg-dark { background-color: var(--dark-navy) !important; }
            .bg-light { background-color: var(--pure-white) !important; }
            .btn-primary { background-color: var(--primary-blue) !important; border-color: var(--primary-blue) !important; color: var(--pure-white) !important; }
        </style>
    </head>
    <body>
        <main class='container py-4'>
            <div class='row justify-content-center'>
                <div class='col-12 col-md-8 col-lg-6'>
                    <div class='card border-0 shadow-primary bg-light'>
                        <div class='card-header bg-dark text-light'>
                            <h5 class='card-title mb-0'>
                                <i class='fa-solid fa-exclamation-triangle text-light me-2' aria-hidden='true'></i>
                                Yardım Sayfası Hatası
                            </h5>
                        </div>
                        <div class='card-body text-center py-5'>
                            <i class='fa-solid fa-exclamation-triangle text-primary fa-3x mb-3' aria-hidden='true'></i>
                            <h3 class='h5 text-dark mb-3'>Yardım sayfası yüklenirken bir hata oluştu</h3>
                            <p class='text-medium mb-4'>Lütfen tekrar deneyin veya sistem yöneticisi ile iletişime geçin.</p>
                            <a href='help.php' class='btn btn-primary'>
                                <i class='fa-solid fa-redo text-light me-2' aria-hidden='true'></i>
                                Tekrar Dene
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </body>
    </html>";
}
?>
