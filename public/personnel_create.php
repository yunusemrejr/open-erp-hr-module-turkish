<?php
/**
 * Personnel Creation Page
 * Creates a new personnel record with minimal information and redirects to edit page
 */

require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

// Start session immediately (like personnel_list.php does)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    error_log("Session started in personnel_create.php, ID: " . session_id());
    error_log("Initial session variables count: " . count($_SESSION ?? []));
    if (!empty($_SESSION)) {
        error_log("Initial session keys: " . implode(', ', array_keys($_SESSION)));
    }
}

// Configure session cookie parameters after config is loaded
if (isset($_SERVER['HTTP_HOST']) && session_status() === PHP_SESSION_ACTIVE) {
    $domain = $_SERVER['HTTP_HOST'];
    // Remove port if present
    if (strpos($domain, ':') !== false) {
        $domain = substr($domain, 0, strpos($domain, ':'));
    }

    $sessionName = $config->get('SESSION_COOKIE_NAME', 'YUNUS_ERP_HR_session');
    if (session_name() !== $sessionName) {
        // Note: session_name() can only be set before session_start(), but we can still check it
        error_log("Session name mismatch: current=" . session_name() . ", expected=" . $sessionName);
    }

    $cookie_params = session_get_cookie_params();
    if ($cookie_params['domain'] !== $domain ||
        $cookie_params['lifetime'] != $config->getInt('SESSION_LIFETIME', $cookie_params['lifetime']) ||
        $cookie_params['secure'] != $config->getBool('SESSION_SECURE', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
        $cookie_params['httponly'] != $config->getBool('SESSION_HTTPONLY', true) ||
        $cookie_params['samesite'] !== $config->get('SESSION_SAMESITE', 'Lax')) {

        // Update cookie parameters
        session_set_cookie_params([
            'lifetime' => $config->getInt('SESSION_LIFETIME', $cookie_params['lifetime']),
            'path' => '/',
            'domain' => $domain,
            'secure' => $config->getBool('SESSION_SECURE', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'),
            'httponly' => $config->getBool('SESSION_HTTPONLY', true),
            'samesite' => $config->get('SESSION_SAMESITE', 'Lax')
        ]);

        error_log("Updated session cookie parameters");
    }
}

// Now include other dependencies after session is started
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/Security.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/header.php';

$security = Security::getInstance();

// Debug config loading
if (DEVELOPMENT_MODE) {
    error_log("Config debug:");
    error_log("AUTH_MODE: " . $config->get('AUTH_MODE', 'NOT_SET'));
    error_log("APP_ENV: " . $config->get('APP_ENV', 'NOT_SET'));
    error_log("DEVELOPMENT_MODE: " . $config->getBool('DEVELOPMENT_MODE', false));
}

// Debug session state
if (DEVELOPMENT_MODE) {
    error_log("Personnel create session debug:");
    error_log("Session status: " . session_status());
    error_log("Session ID: " . session_id());
    error_log("Session name: " . session_name());
    error_log("Session cookie params: " . print_r(session_get_cookie_params(), true));
    error_log("Session variables count: " . count($_SESSION ?? []));
    error_log("Session variables: " . print_r($_SESSION, true));

    // Check specific auth variables
    $auth_vars = ['employee_id', 'permissions', 'loggedIn', 'authenticated'];
    foreach ($auth_vars as $var) {
        error_log("$var: " . (isset($_SESSION[$var]) ? var_export($_SESSION[$var], true) : 'NOT SET'));
    }
}

// Enhanced debugging for production (only log, no display)
error_log("Personnel create session debug:");
error_log("Session status: " . session_status());
error_log("Session ID: " . session_id());
error_log("Session name: " . session_name());
error_log("Session variables count: " . count($_SESSION ?? []));

// Check specific auth variables
$auth_vars = ['employee_id', 'permissions', 'loggedIn', 'authenticated'];
foreach ($auth_vars as $var) {
    error_log("$var: " . (isset($_SESSION[$var]) ? var_export($_SESSION[$var], true) : 'NOT SET'));
}

// Debug current URL and referer
$currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
    . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
error_log("Current URL: " . $currentUrl);
error_log("HTTP Referer: " . ($_SERVER['HTTP_REFERER'] ?? 'NOT SET'));

// Debug session save path and other session info
error_log("Session save path: " . session_save_path());
error_log("Session module name: " . session_module_name());
error_log("Session cache limiter: " . session_cache_limiter());
error_log("Session cache expire: " . session_cache_expire());

// Check if session file exists (for file-based sessions)
$sessionFile = session_save_path() . '/sess_' . session_id();
if (file_exists($sessionFile)) {
    error_log("Session file exists: YES, size: " . filesize($sessionFile) . " bytes");
    error_log("Session file modified: " . date('Y-m-d H:i:s', filemtime($sessionFile)));

    // Try to read the session file contents (first 200 chars to see what's stored)
    $fileContents = file_get_contents($sessionFile);
    if ($fileContents !== false) {
        error_log("Session file contents (first 200 chars): " . substr($fileContents, 0, 200));
    } else {
        error_log("Could not read session file contents");
    }
} else {
    error_log("Session file exists: NO");
    error_log("Expected session file path: " . $sessionFile);
}

// Force session regeneration if needed (sometimes helps with session issues)
if (DEVELOPMENT_MODE && isset($_GET['regenerate'])) {
    session_regenerate_id(true);
    error_log("Session regenerated for debugging");
}

// Register shutdown function to debug session saving
register_shutdown_function(function() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        error_log("Session still active at shutdown, ID: " . session_id());
        $sessionFile = session_save_path() . '/sess_' . session_id();
        if (file_exists($sessionFile)) {
            $fileSize = filesize($sessionFile);
            $fileMtime = date('Y-m-d H:i:s', filemtime($sessionFile));
            error_log("Session file at shutdown: size={$fileSize} bytes, modified={$fileMtime}");
        }
    } else {
        error_log("Session not active at shutdown");
    }
});

// Enhanced authentication check with fallback mechanisms
$authenticated = false;
$employee_id = null;
$permissions = [];
$can_create = false;

if (
    isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
    $_SESSION['loggedIn'] === true &&
    $_SESSION['authenticated'] === true
) {
    $authenticated = true;
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $hasAdmin = in_array('Administrator', $permissions ?? []);
    $can_create = $hasAdmin || in_array('create_new_personnel_hr', $permissions ?? []);
} else {
    // Fallback: Check if we have partial session data that might indicate a corrupted session
    $hexample_companyartialSession = isset($_SESSION['employee_id']) || isset($_SESSION['permissions']) ||
                        isset($_SESSION['loggedIn']) || isset($_SESSION['authenticated']);

    if ($hexample_companyartialSession) {
        error_log("Partial session detected - attempting session recovery");

        // Try to reconstruct missing session variables if possible
        if (isset($_SESSION['employee_id']) && !isset($_SESSION['permissions'])) {
            // If we have employee_id but no permissions, try to get permissions from database
            try {
                $pdo = DatabaseManager::getInstance()->getConnection();
                $stmt = $pdo->prepare("SELECT freeentry FROM personel WHERE personelid = ?");
                $stmt->execute([$_SESSION['employee_id']]);
                $personelData = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($personelData && !empty($personelData['freeentry'])) {
                    $freeentry = json_decode($personelData['freeentry'], true);
                    if (isset($freeentry['permissions'])) {
                        $_SESSION['permissions'] = $freeentry['permissions'];
                        error_log("Recovered permissions from database");
                    }
                }
            } catch (Exception $e) {
                error_log("Failed to recover permissions from database: " . $e->getMessage());
            }
        }

        // Re-check authentication after recovery attempt
        if (
            isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) &&
            $_SESSION['loggedIn'] === true &&
            $_SESSION['authenticated'] === true
        ) {
            $authenticated = true;
            $employee_id = $_SESSION['employee_id'];
            $permissions = $_SESSION['permissions'];
            $hasAdmin = in_array('Administrator', $permissions ?? []);
            $can_create = $hasAdmin || in_array('create_new_personnel_hr', $permissions ?? []);
            error_log("Session recovery successful");
        }
    }
}

// Debug output
if (DEVELOPMENT_MODE) {
    error_log("Personnel create auth check:");
    error_log("Authenticated: " . ($authenticated ? 'YES' : 'NO'));
    error_log("Employee ID: " . ($employee_id ?? 'NULL'));
    error_log("Can create: " . ($can_create ? 'YES' : 'NO'));
    error_log("Has Admin: " . (isset($hasAdmin) ? ($hasAdmin ? 'YES' : 'NO') : 'NOT CHECKED'));
    error_log("Permissions count: " . count($permissions));
    error_log("Permissions: " . print_r($permissions, true));
}

// Enhanced auth debugging (always log in production)
error_log("Personnel create auth check:");
error_log("Authenticated: " . ($authenticated ? 'YES' : 'NO'));
error_log("Employee ID: " . ($employee_id ?? 'NULL'));
error_log("Can create: " . ($can_create ? 'YES' : 'NO'));
error_log("Permissions count: " . count($permissions));

// Debug session cookie information
$cookieName = $config->get('SESSION_COOKIE_NAME', 'YUNUS_ERP_HR_session');
error_log("Session cookie name: " . $cookieName);
error_log("Session cookie exists: " . (isset($_COOKIE[$cookieName]) ? 'YES' : 'NO'));
if (isset($_COOKIE[$cookieName])) {
    error_log("Session cookie value: " . substr($_COOKIE[$cookieName], 0, 10) . '...');
}

// Debug authentication failure reasons
if (!$authenticated) {
    error_log("Authentication failed - detailed reasons:");
    error_log("employee_id set: " . (isset($_SESSION['employee_id']) ? 'YES' : 'NO'));
    error_log("permissions set: " . (isset($_SESSION['permissions']) ? 'YES' : 'NO'));
    error_log("loggedIn set: " . (isset($_SESSION['loggedIn']) ? 'YES' : 'NO'));
    error_log("authenticated set: " . (isset($_SESSION['authenticated']) ? 'YES' : 'NO'));

    if (isset($_SESSION['loggedIn'])) {
        error_log("loggedIn value: " . var_export($_SESSION['loggedIn'], true));
    }
    if (isset($_SESSION['authenticated'])) {
        error_log("authenticated value: " . var_export($_SESSION['authenticated'], true));
    }
}

if (!$authenticated) {
    error_log("Authentication failed - redirecting to auth service");

    // Check if this might be a session timeout or corruption issue
    $hasAnySessionData = !empty($_SESSION);
    $hasSessionCookie = isset($_COOKIE[$config->get('SESSION_COOKIE_NAME', 'YUNUS_ERP_HR_session')]);

    if ($hasSessionCookie && !$hasAnySessionData) {
        error_log("Session cookie exists but session data is empty - possible session corruption");
    } elseif ($hexample_companyartialSession) {
        error_log("Partial session data exists - possible session corruption");
    } else {
        error_log("No session data found - user likely not authenticated");
    }

    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);

    // Add additional debugging parameters to help diagnose the issue
    $debugParams = [];
    if ($hasSessionCookie) $debugParams['has_cookie'] = '1';
    if ($hasAnySessionData) $debugParams['has_session'] = '1';
    if ($hexample_companyartialSession) $debugParams['partial_session'] = '1';

    if (!empty($debugParams)) {
        $separator = strpos($redirectUrl, '?') !== false ? '&' : '?';
        $redirectUrl .= $separator . http_build_query($debugParams);
    }

    error_log("Redirecting to: " . $redirectUrl);
    header('Location: ' . $redirectUrl);
    exit;
}

if (!$can_create) {
    if (DEVELOPMENT_MODE) {
        error_log("No create permission - redirecting to personnel list");
    }
    header('Location: personnel_list.php');
    exit;
}

if (DEVELOPMENT_MODE) {
    error_log("Personnel create access granted for employee $employee_id");
}

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and validate inputs using standardized procedures
    $raw_ad = $_POST['ad'] ?? '';
    $raw_soyad = $_POST['soyad'] ?? '';

    // Security sanitization
    $ad = $security->sanitizeInput($raw_ad, 'string');
    $soyad = $security->sanitizeInput($raw_soyad, 'string');

    // Validate first name
    $ad_validation = validate_text_input($ad, [
        'minLength' => 1,
        'maxLength' => 100,
        'required' => true,
        'fieldName' => 'Ad',
        'pattern' => '/^[\p{L}\s\-\']+$/u' // Allow letters, spaces, hyphens, apostrophes, Unicode support
    ]);

    // Validate last name
    $soyad_validation = validate_text_input($soyad, [
        'minLength' => 1,
        'maxLength' => 100,
        'required' => true,
        'fieldName' => 'Soyad',
        'pattern' => '/^[\p{L}\s\-\']+$/u' // Allow letters, spaces, hyphens, apostrophes, Unicode support
    ]);

    // Check for validation errors
    if (!$ad_validation['valid']) {
        $error = $ad_validation['error'];
    } elseif (!$soyad_validation['valid']) {
        $error = $soyad_validation['error'];
    } else {
        // Use normalized inputs for database insertion
        $normalized_ad = $ad_validation['normalized'];
        $normalized_soyad = $soyad_validation['normalized'];

        try {
            $pdo = DatabaseManager::getInstance()->getConnection();

            // Additional server-side length validation
            if (mb_strlen($normalized_ad, 'UTF-8') > 100) {
                $error = 'Ad alanı en fazla 100 karakter olabilir.';
            } elseif (mb_strlen($normalized_soyad, 'UTF-8') > 100) {
                $error = 'Soyad alanı en fazla 100 karakter olabilir.';
            } else {
                // Create new personnel record with minimal information
                $stmt = $pdo->prepare("
                    INSERT INTO personel (ad, soyad, mevcut_calisma_durumu, createdat, freeentry)
                    VALUES (?, ?, 'Çalışıyor', NOW(), '{}')
                ");

                $stmt->execute([$normalized_ad, $normalized_soyad]);
                $new_personnel_id = $pdo->lastInsertId();

                if ($new_personnel_id) {
                    // Log the creation with sanitized data
                    error_log("Personnel created: ID {$new_personnel_id}, Name: {$normalized_ad} {$normalized_soyad}");

                    // Log form action using FormVersionLogger
                    try {
                        $formLogger = FormVersionLogger::getInstance();
                        $newValues = [
                            'ad' => $normalized_ad,
                            'soyad' => $normalized_soyad,
                            'mevcut_calisma_durumu' => 'Çalışıyor',
                            'createdat' => date('Y-m-d H:i:s')
                        ];
                        
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'form_data' => [
                                'raw_ad' => $raw_ad,
                                'raw_soyad' => $raw_soyad
                            ]
                        ];
                        
                        $formLogger->logCreate(
                            'personnel_create.php',
                            'personnel_creation_form',
                            $new_personnel_id,
                            $newValues,
                            $additionalData
                        );
                    } catch (Exception $e) {
                        error_log("FormVersionLogger error in personnel_create.php: " . $e->getMessage());
                    }

                    // Clear any output buffers to ensure clean redirect
                    if (ob_get_level()) {
                        ob_end_clean();
                    }

                    // Redirect to edit page with absolute path
                    $redirect_url = "personnel_edit_sections.php?id=" . $new_personnel_id;
                    header("Location: " . $redirect_url);
                    header("HTTP/1.1 302 Found");
                    exit();
                } else {
                    $error = 'Personel kaydı oluşturulamadı.';
                }
            }
        } catch (Exception $e) {
            error_log("Error creating personnel: " . $e->getMessage());
            $error = 'Personel kaydı oluşturulurken bir hata oluştu: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}

// Build header buttons
$header_buttons = [
    [
        'href' => 'personnel_list.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn btn-link text-light p-0 me-2',
        'title' => 'Personel listesine dön'
    ]
];

$right_content = build_header_content($header_buttons);

// Start page buffer
ob_start();
?>

<!-- Page Header -->
<div class="card mb-4" aria-label="Sayfa Başlığı">
    <div class="card-body">
        <h1 class="h4 mb-1">
            <i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i>
            Yeni Personel Ekle
        </h1>
        <p class="mb-0">Yeni personel kaydı oluşturun ve detayları daha sonra düzenleyin</p>
    </div>
    
    
    
    
    
    
    
    
    
</div>

<!-- Create Personnel Form -->
<div class="card mb-4" aria-label="Personel Oluşturma Formu">
    <div class="card-header bg-dark text-white">
        <h2 class="h5 mb-0">
            <i class="fa-solid fa-edit me-2" aria-hidden="true"></i>
            Personel Bilgileri
        </h2>
    </div>

    <div class="card-body">
        <?php if ($message): ?>
            <div class="alert alert-success d-flex align-items-center" role="alert">
                <i class="fa-solid fa-check-circle me-2" aria-hidden="true"></i>
                <div><?= htmlspecialchars($message) ?></div>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center" role="alert">
                <i class="fa-solid fa-exclamation-triangle me-2" aria-hidden="true"></i>
                <div><?= htmlspecialchars($error) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="ad" class="form-label">
                        <i class="fa-solid fa-user me-1" aria-hidden="true"></i>
                        Ad <span class="text-danger">*</span>
                    </label>
                    <input type="text"
                           id="ad"
                           name="ad"
                           value="<?= htmlspecialchars($_POST['ad'] ?? '') ?>"
                           placeholder="Personel adını girin"
                           required
                           maxlength="100"
                           pattern="^[\p{L}\s\-\']+$"
                           title="Sadece harfler, boşluklar, tire (-) ve kesme işareti (') kullanılabilir"
                           class="form-control"
                           oninput="this.setCustomValidity('')"
                           oninvalid="this.setCustomValidity('Sadece harfler, boşluklar, tire (-) ve kesme işareti (\') kullanılabilir')">
                    <div class="form-text">Personelin adı (zorunlu alan - sadece harfler, boşluklar, tire ve kesme işareti)</div>
                </div>

                <div class="col-md-6">
                    <label for="soyad" class="form-label">
                        <i class="fa-solid fa-user me-1" aria-hidden="true"></i>
                        Soyad <span class="text-danger">*</span>
                    </label>
                    <input type="text"
                           id="soyad"
                           name="soyad"
                           value="<?= htmlspecialchars($_POST['soyad'] ?? '') ?>"
                           placeholder="Personel soyadını girin"
                           required
                           maxlength="100"
                           pattern="^[\p{L}\s\-\']+$"
                           title="Sadece harfler, boşluklar, tire (-) ve kesme işareti (') kullanılabilir"
                           class="form-control"
                           oninput="this.setCustomValidity('')"
                           oninvalid="this.setCustomValidity('Sadece harfler, boşluklar, tire (-) ve kesme işareti (\') kullanılabilir')">
                    <div class="form-text">Personelin soyadı (zorunlu alan - sadece harfler, boşluklar, tire ve kesme işareti)</div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 mt-3">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>
                    Personel Oluştur
                </button>
                <a href="personnel_list.php" class="btn btn-secondary">
                    <i class="fa-solid fa-times me-1" aria-hidden="true"></i>
                    İptal
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Information Section (collapsible) -->
<div class="card" aria-label="Bilgilendirme">
    <div class="card-header bg-dark text-white">
        <button
            id="infoCollapseBtn"
            class="btn btn-link text-white text-decoration-none p-0 d-flex align-items-center"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#infoCollapse"
            aria-expanded="false"
            aria-controls="infoCollapse"
        >
            <i class="fa-solid fa-info-circle me-2" aria-hidden="true"></i>
            <span class="h6 mb-0">Bilgilendirme</span>
            <i class="fa-solid fa-chevron-down ms-2" aria-hidden="true"></i>
        </button>
    </div>
    <div id="infoCollapse" class="collapse" aria-labelledby="infoCollapseBtn">
        <div class="card-body">
            <p class="mb-2"><strong>Bu form sadece temel personel bilgilerini oluşturur:</strong></p>
            <ul class="mb-0">
                <li>Personel adı ve soyadı kaydedilir (standartlaştırılmış doğrulama ve normalizasyon uygulanır)</li>
                <li>Çalışma durumu "Çalışıyor" olarak ayarlanır</li>
                <li>Oluşturulma tarihi otomatik olarak eklenir</li>
                <li>Diğer tüm bilgiler boş bırakılır</li>
                <li>Personel herhangi bir kullanıcıya eşleştirilmez</li>
            </ul>
            <p class="mt-3 mb-0"><strong>Doğrulama Kuralları:</strong></p>
            <ul class="mb-0">
                <li>Ad ve soyad alanları zorunludur</li>
                <li>Maksimum 100 karakter uzunluğu</li>
                <li>Sadece harfler, boşluklar, tire (-) ve kesme işareti (') kabul edilir</li>
                <li>Güvenlik amacıyla özel karakterler filtrelenir</li>
            </ul>
            <p class="mt-3 mb-0"><strong>Sonraki adım:</strong> Personel oluşturulduktan sonra otomatik olarak düzenleme sayfasına yönlendirileceksiniz. Orada tüm detay bilgileri ekleyebilirsiniz.</p>
        </div>
    </div>
</div>



<?php
$content = ob_get_clean();

// Include the dedicated CSS file
$additional_css = '';

// Render the full page
render_full_page(
    'Yeni Personel Ekle',
    $content,
    true,
    'personnel_list.php',
    true,
    $right_content,
    'container',
    '',
    $additional_css
);
?>
