<?php
/**
 * YUNUS ERP HR System - Personel Delete Endpoint
 * Securely deletes personnel and all related records.
 */
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
$config = Config::getInstance();

if (!defined('DEVELOPMENT_MODE')) {
    define('DEVELOPMENT_MODE', $config->getBool('DEVELOPMENT_MODE', false));
}

session_start();

// == Authentication & Permission check ==
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true
) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_delete_any = $hasAdmin || in_array('delete_any_personnel_hr', $permissions ?? []);
$can_edit_self = in_array('edit_my_personnel_hr', $permissions ?? []);

// Check if this is a self-deletion attempt
$employee_id = $_SESSION['employee_id'];
$is_self_deletion = false;

if ($can_edit_self && !$can_delete_any) {
    // Check if the user is trying to delete their own record
    // Check user_personnel_mapping to see if employee_id (kullanici_id) maps to personnel_id
    $pdo_check = DatabaseManager::getInstance()->getConnection();
    $stmt_check = $pdo_check->prepare("
        SELECT COUNT(*) as count
        FROM user_personnel_mapping
        WHERE kullanici_id = ? AND personelid = ? AND is_active = 1
    ");
    $stmt_check->execute([$employee_id, $id]);
    $mapping_result = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if ($mapping_result && $mapping_result['count'] > 0) {
        $is_self_deletion = true;
    }
}

// Determine if user can delete this record
$can_delete = $can_delete_any && !$is_self_deletion;

if (!$can_delete) {
    http_response_code(403);
    if ($is_self_deletion) {
        echo "<h1>Erişim Reddedildi</h1><p>Kendi personel kaydınızı silemezsiniz. Sistem yöneticisi ile iletişime geçin.</p>";
    } else {
        echo "<h1>Erişim Reddedildi</h1><p>Personel silme izniniz yok.</p>";
    }
    exit;
}

// == Validate input ==
$id = isset($_POST['personnel_id']) ? (int)$_POST['personnel_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
if ($id <= 0) {
    error_log("Invalid personnel ID provided for deletion: " . $id);
    echo "<div class='alert alert-danger'>Geçersiz personel ID.</div><a href='personnel_list.php' class='btn btn-primary mt-3'>Listeye dön</a>";
    exit;
}

// == CSRF Protection ==
require_once __DIR__ . '/../includes/Security.php';
$security = Security::getInstance();
$csrf_token = $_POST['csrf_token'] ?? '';

if (!$security->validateCSRFToken($csrf_token, 'delete_personnel')) {
    error_log("CSRF token validation failed for personnel deletion - Personnel ID: {$id}, User: {$_SESSION['employee_id']}");
    echo "<div class='alert alert-danger'>Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyip tekrar deneyin.</div><a href='personnel_list.php' class='btn btn-primary mt-3'>Listeye dön</a>";
    exit;
}

// == Delete logic ==
require_once __DIR__ . '/../includes/db.php';

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');
    $pdo->beginTransaction();

    // Check if person exists
    $stmt = $pdo->prepare("SELECT * FROM personel WHERE personelid = ?");
    $stmt->execute([$id]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$exists) {
        echo "<div class='error'>Personel kaydı bulunamadı.</div><a href='personnel_list.php'>Listeye dön</a>";
        $pdo->rollBack();
        exit;
    }

    // Get personnel name for logging
    $personnel_name = $exists['ad'] . ' ' . $exists['soyad'];
    
    // Prepare old values for logging before deletion
    $oldValues = [
        'personelid' => $exists['personelid'],
        'ad' => $exists['ad'],
        'soyad' => $exists['soyad'],
        'mevcut_calisma_durumu' => $exists['mevcut_calisma_durumu'],
        'createdat' => $exists['createdat'],
        'freeentry' => $exists['freeentry']
    ];

    // Delete related records in correct order (child tables first)
    $related_tables = [
        'sertifika',
        'isgecmisi',
        'egitim',
        'dil',
        'adres',
        'iletisim',
        'askerlik',
        'pasaport',
        'kredi_karti',
        'yanhak',
        'zimmet',
        'izin'
    ];

    $deleted_counts = [];
    foreach ($related_tables as $table) {
        try {
            $stmt = $pdo->prepare("DELETE FROM {$table} WHERE personelid = ?");
            $stmt->execute([$id]);
            $deleted_counts[$table] = $stmt->rowCount();
        } catch (Exception $e) {
            error_log("Error deleting from {$table} for personnel ID {$id}: " . $e->getMessage());
            // Continue with other tables even if one fails
        }
    }

    // Delete from user_personnel_mapping if exists
    try {
        $stmt = $pdo->prepare("DELETE FROM user_personnel_mapping WHERE personelid = ?");
        $stmt->execute([$id]);
        $deleted_counts['user_personnel_mapping'] = $stmt->rowCount();
    } catch (Exception $e) {
        // Table might not exist, continue
    }

    // Delete main personnel row
    $stmt = $pdo->prepare("DELETE FROM personel WHERE personelid = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        throw new Exception("Personnel record could not be deleted");
    }

    $pdo->commit();

    // Log successful deletion
    error_log("Personnel deleted successfully: ID {$id}, Name: {$personnel_name}, User: {$_SESSION['employee_id']}, Related records deleted: " . json_encode($deleted_counts));

    // Log form action using FormVersionLogger
    try {
        $formLogger = FormVersionLogger::getInstance();
        $additionalData = [
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'session_id' => session_id(),
            'deleted_related_records' => $deleted_counts,
            'csrf_token_used' => $csrf_token
        ];
        
        $formLogger->logDelete(
            'personnel_delete.php',
            'personnel_deletion_form',
            $id,
            $oldValues,
            $additionalData
        );
    } catch (Exception $e) {
        error_log("FormVersionLogger error in personnel_delete.php: " . $e->getMessage());
    }

    echo "<div class='alert alert-success'>
        <i class='fas fa-check-circle me-2'></i>
        <strong>Başarılı:</strong> Personel ve tüm ilişkili kayıtlar kalıcı olarak silindi.
        <br><a href='personnel_list.php' class='btn btn-primary mt-3'>Personel Listesine Dön</a>
    </div>";
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();

    // Log error details for debugging but don't expose to user
    error_log("Personnel deletion failed: ID {$id}, User: {$_SESSION['employee_id']}, Error: " . $e->getMessage());

    echo "<div class='alert alert-danger'>
        <i class='fas fa-exclamation-triangle me-2'></i>
        <strong>Hata:</strong> Silme işlemi gerçekleştirilemedi. Sistem yöneticisi ile iletişime geçin.
        <br><a href='personnel_list.php' class='btn btn-primary mt-3'>Personel Listesine Dön</a>
    </div>";
    exit;
}
?>
