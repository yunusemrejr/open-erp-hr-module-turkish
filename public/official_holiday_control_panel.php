<?php
/**
 * YUNUS ERP HR System - Official Holiday Control Panel
 * Manages national holidays and official holidays for leave calculations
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
    $employee_id = $_SESSION['employee_id'];
    $permissions = $_SESSION['permissions'];
    $user = $_SESSION['user'] ?? [];
    
    // Ensure user data is properly structured
    if (!isset($user['kullaniciadi'])) {
        $user['kullaniciadi'] = 'Kullanıcı';
    }
} else {
    // Not authenticated - redirect to login
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if user has holiday management permissions
if (!in_array('official_holiday_crud_control_access_hr', $permissions) && !in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo "<div class='alert alert-dark text-center p-4'>";
    echo "<h3>Erişim Reddedildi</h3>";
    echo "<p>Resmi tatil yönetimi izniniz bulunmamaktadır.</p>";
    echo "<p>Gerekli izin: <strong>official_holiday_crud_control_access_hr</strong></p>";
    echo "</div>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/Security.php';

$security = Security::getInstance();
$message = '';
$error = '';

// Create holidays table if it doesn't exist
try {
    $create_table_sql = "
    CREATE TABLE IF NOT EXISTS `official_holidays` (
        `holiday_id` int(11) NOT NULL AUTO_INCREMENT,
        `holiday_name` varchar(255) NOT NULL COMMENT 'Holiday name in Turkish',
        `holiday_date` date NOT NULL COMMENT 'Holiday date',
        `is_half_day` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Is this a half-day holiday (counted as full day)',
        `is_recurring` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Does this holiday recur annually',
        `description` text DEFAULT NULL COMMENT 'Holiday description',
        `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Is holiday active',
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        `created_by` int(11) DEFAULT NULL COMMENT 'User who created this record',
        `updated_by` int(11) DEFAULT NULL COMMENT 'User who last updated this record',
        `freeentry` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Extended JSON data field',
        PRIMARY KEY (`holiday_id`),
        UNIQUE KEY `unique_holiday_date` (`holiday_date`),
        KEY `idx_holiday_date` (`holiday_date`),
        KEY `idx_is_active` (`is_active`),
        KEY `idx_is_recurring` (`is_recurring`),
        KEY `idx_created_by` (`created_by`),
        KEY `idx_updated_by` (`updated_by`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci COMMENT='Official holidays for leave calculations'
    ";
    
    $pdo->exec($create_table_sql);
    
    // Insert default Turkish holidays for current year if table is empty
    $check_sql = "SELECT COUNT(*) FROM official_holidays";
    $holiday_count = $pdo->query($check_sql)->fetchColumn();
    
    if ($holiday_count == 0) {
        $current_year = date('Y');
        $default_holidays = [
            ['Yılbaşı', $current_year . '-01-01', 0, 1, 'Yeni Yıl'],
            ['Ulusal Egemenlik ve Çocuk Bayramı', $current_year . '-04-23', 0, 1, '23 Nisan Ulusal Egemenlik ve Çocuk Bayramı'],
            ['Emek ve Dayanışma Günü', $current_year . '-05-01', 0, 1, '1 Mayıs Emek ve Dayanışma Günü'],
            ['Atatürk\'ü Anma, Gençlik ve Spor Bayramı', $current_year . '-05-19', 0, 1, '19 Mayıs Atatürk\'ü Anma, Gençlik ve Spor Bayramı'],
            ['Demokrasi ve Milli Birlik Günü', $current_year . '-07-15', 0, 1, '15 Temmuz Demokrasi ve Milli Birlik Günü'],
            ['Zafer Bayramı', $current_year . '-08-30', 0, 1, '30 Ağustos Zafer Bayramı'],
            ['Cumhuriyet Bayramı', $current_year . '-10-29', 0, 1, '29 Ekim Cumhuriyet Bayramı'],
        ];
        
        $insert_sql = "INSERT INTO official_holidays (holiday_name, holiday_date, is_half_day, is_recurring, description, created_by) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($insert_sql);
        
        foreach ($default_holidays as $holiday) {
            $stmt->execute([
                $holiday[0], // holiday_name
                $holiday[1], // holiday_date
                $holiday[2], // is_half_day
                $holiday[3], // is_recurring
                $holiday[4], // description
                $employee_id  // created_by
            ]);
        }
        
        $message = "Tablo oluşturuldu.";
    }
} catch (Exception $e) {
    $error = "Veritabanı hatası: " . $e->getMessage();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check CSRF token without consuming it first
    $csrf_token = $_POST['csrf_token'] ?? '';
    $csrf_ok = false;
    
    if (isset($_SESSION['csrf_tokens']['holiday_management'])) {
        $storedToken = $_SESSION['csrf_tokens']['holiday_management'];
        $token_match = hash_equals($storedToken['token'], $csrf_token);
        $token_not_expired = time() <= $storedToken['expires'];
        
        if ($token_not_expired && $token_match) {
            $csrf_ok = true;
        }
        
        // Debug token details
        $debug_token_info = [
            'stored_token_length' => strlen($storedToken['token']),
            'received_token_length' => strlen($csrf_token),
            'tokens_match' => $token_match,
            'token_not_expired' => $token_not_expired,
            'stored_token_preview' => substr($storedToken['token'], 0, 8) . '...',
            'received_token_preview' => substr($csrf_token, 0, 8) . '...'
        ];
    }
    
    $interval_ok = true; // Temporarily disable interval check
    
    if (!$csrf_ok || !$interval_ok) {
        $debug_info = [
            'csrf_ok' => $csrf_ok,
            'interval_ok' => $interval_ok,
            'token_received' => !empty($csrf_token),
            'session_has_tokens' => isset($_SESSION['csrf_tokens']),
            'holiday_management_token_exists' => isset($_SESSION['csrf_tokens']['holiday_management']),
            'token_expired' => isset($_SESSION['csrf_tokens']['holiday_management']) ? (time() > $_SESSION['csrf_tokens']['holiday_management']['expires']) : 'N/A',
            'token_details' => $debug_token_info ?? 'No token details'
        ];
        $error = 'Güvenlik kontrolü başarısız. Debug: ' . json_encode($debug_info);
    } else {
        $action = $_POST['action'] ?? '';
        
        try {
            switch ($action) {
                case 'add_holiday':
                    $holiday_name = trim($_POST['holiday_name'] ?? '');
                    $holiday_date = $_POST['holiday_date'] ?? '';
                    $is_half_day = isset($_POST['is_half_day']) ? 1 : 0;
                    $is_recurring = isset($_POST['is_recurring']) ? 1 : 0;
                    $description = trim($_POST['description'] ?? '');
                    
                    if (empty($holiday_name) || empty($holiday_date)) {
                        $error = 'Tatil adı ve tarihi zorunludur.';
                        break;
                    }
                    
                    // Check if holiday already exists for this date
                    $check_sql = "SELECT holiday_id FROM official_holidays WHERE holiday_date = ?";
                    $check_stmt = $pdo->prepare($check_sql);
                    $check_stmt->execute([$holiday_date]);
                    
                    if ($check_stmt->fetchColumn()) {
                        $error = 'Bu tarih için zaten bir tatil kaydı bulunmaktadır.';
                        break;
                    }
                    
                    $insert_sql = "INSERT INTO official_holidays (holiday_name, holiday_date, is_half_day, is_recurring, description, created_by) VALUES (?, ?, ?, ?, ?, ?)";
                    $stmt = $pdo->prepare($insert_sql);
                    $stmt->execute([$holiday_name, $holiday_date, $is_half_day, $is_recurring, $description, $employee_id]);
                    
                    $message = "Eklendi.";
                    // Consume the CSRF token after successful operation
                    unset($_SESSION['csrf_tokens']['holiday_management']);
                    break;
                    
                case 'update_holiday':
                    $holiday_id = (int)($_POST['holiday_id'] ?? 0);
                    $holiday_name = trim($_POST['holiday_name'] ?? '');
                    $holiday_date = $_POST['holiday_date'] ?? '';
                    $is_half_day = isset($_POST['is_half_day']) ? 1 : 0;
                    $is_recurring = isset($_POST['is_recurring']) ? 1 : 0;
                    $description = trim($_POST['description'] ?? '');
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    
                    if (empty($holiday_name) || empty($holiday_date) || $holiday_id <= 0) {
                        $error = 'Geçersiz veri.';
                        break;
                    }
                    
                    // Check if another holiday exists for this date (excluding current record)
                    $check_sql = "SELECT holiday_id FROM official_holidays WHERE holiday_date = ? AND holiday_id != ?";
                    $check_stmt = $pdo->prepare($check_sql);
                    $check_stmt->execute([$holiday_date, $holiday_id]);
                    
                    if ($check_stmt->fetchColumn()) {
                        $error = 'Bu tarih için başka bir tatil kaydı bulunmaktadır.';
                        break;
                    }
                    
                    $update_sql = "UPDATE official_holidays SET holiday_name = ?, holiday_date = ?, is_half_day = ?, is_recurring = ?, description = ?, is_active = ?, updated_by = ? WHERE holiday_id = ?";
                    $stmt = $pdo->prepare($update_sql);
                    $stmt->execute([$holiday_name, $holiday_date, $is_half_day, $is_recurring, $description, $is_active, $employee_id, $holiday_id]);
                    
                    $message = "Güncellendi.";
                    // Consume the CSRF token after successful operation
                    unset($_SESSION['csrf_tokens']['holiday_management']);
                    break;
                    
                case 'delete_holiday':
                    $holiday_id = (int)($_POST['holiday_id'] ?? 0);
                    
                    if ($holiday_id <= 0) {
                        $error = 'Geçersiz tatil ID.';
                        break;
                    }
                    
                    $delete_sql = "DELETE FROM official_holidays WHERE holiday_id = ?";
                    $stmt = $pdo->prepare($delete_sql);
                    $stmt->execute([$holiday_id]);
                    
                    $message = "Silindi.";
                    // Consume the CSRF token after successful operation
                    unset($_SESSION['csrf_tokens']['holiday_management']);
                    break;
                    
                case 'toggle_holiday_status':
                    $holiday_id = (int)($_POST['holiday_id'] ?? 0);
                    
                    if ($holiday_id <= 0) {
                        $error = 'Geçersiz tatil ID.';
                        break;
                    }
                    
                    $toggle_sql = "UPDATE official_holidays SET is_active = NOT is_active, updated_by = ? WHERE holiday_id = ?";
                    $stmt = $pdo->prepare($toggle_sql);
                    $stmt->execute([$employee_id, $holiday_id]);
                    
                    $message = "Durum değiştirildi.";
                    // Consume the CSRF token after successful operation
                    unset($_SESSION['csrf_tokens']['holiday_management']);
                    break;
            }
        } catch (Exception $e) {
            $error = "İşlem hatası: " . $e->getMessage();
        }
    }
}

// Get all holidays
$holidays_sql = "
    SELECT 
        holiday_id,
        holiday_name,
        holiday_date,
        is_half_day,
        is_recurring,
        description,
        is_active,
        created_at,
        updated_at
    FROM official_holidays 
    ORDER BY holiday_date ASC
";
$holidays_stmt = $pdo->query($holidays_sql);
$holidays = $holidays_stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';

// Build header buttons
$header_buttons = [
    [
        'href' => 'izinler.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn-outline-light me-2',
        'title' => 'İzin Yönetimine Dön'
    ]
];

$right_content = build_header_content($header_buttons);

// Ensure CSRF token exists
if (!isset($_SESSION['csrf_tokens']['holiday_management'])) {
    $security->generateCSRFToken('holiday_management');
}

// Start output buffering for the body content
ob_start();
?>
        <!-- Messages -->
        <?php if ($message): ?>
        <div class="alert alert-success" role="alert"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- Add Holiday Form -->
        <div class="card bg-light border-primary mb-4">
            <div class="card-header bg-primary text-light">
                <h4 class="mb-0">
                    <i class="fa-solid fa-calendar-plus me-2"></i>
                    Yeni Resmi Tatil Ekle
                </h4>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_tokens']['holiday_management']['token'] ?? $security->generateCSRFToken('holiday_management')) ?>">
                    <input type="hidden" name="action" value="add_holiday">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="holiday_name" class="form-label">Tatil Adı</label>
                            <input type="text" class="form-control" id="holiday_name" name="holiday_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="holiday_date" class="form-label">Tatil Tarihi</label>
                            <input type="date" class="form-control" id="holiday_date" name="holiday_date" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_half_day" name="is_half_day">
                                <label class="form-check-label" for="is_half_day">Yarım Gün</label>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_recurring" name="is_recurring">
                                <label class="form-check-label" for="is_recurring">Yıllık Tekrarlanan</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="description" class="form-label">Açıklama</label>
                        <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Ekle</button>
                </form>
            </div>
        </div>

        <!-- Holidays List -->
        <div class="card bg-light border-primary">
            <div class="card-header bg-primary text-light">
                <h4 class="mb-0">
                    <i class="fa-solid fa-calendar-check me-2"></i>
                    Resmi Tatiller
                </h4>
            </div>
            <div class="card-body">
                <?php if (empty($holidays)): ?>
                    <div class="text-center py-4">
                        <p class="text-muted">Kayıt yok</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                <tr>
                                    <th>Tatil Adı</th>
                                    <th>Tarih</th>
                                    <th>Tür</th>
                                    <th>Tekrarlanan</th>
                                    <th>Durum</th>
                                    <th>Açıklama</th>
                                    <th>İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($holidays as $holiday): ?>
                                    <tr>
                                        <td>
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($holiday['holiday_name']) ?></span>
                                        </td>
                                        <td>
                                            <span class="text-dark"><?= date('d.m.Y', strtotime($holiday['holiday_date'])) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($holiday['is_half_day']): ?>
                                                <span class="badge bg-warning text-dark">Yarım Gün</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Tam Gün</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($holiday['is_recurring']): ?>
                                                <span class="badge bg-info">Yıllık</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Tek Seferlik</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($holiday['is_active']): ?>
                                                <span class="badge bg-success">Aktif</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Pasif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="text-muted"><?= htmlspecialchars($holiday['description'] ?: '-') ?></span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        onclick="editHoliday(<?= htmlspecialchars(json_encode($holiday)) ?>)"
                                                        title="Düzenle">
                                                    <i class="fa-solid fa-edit"></i>
                                                </button>
                                                
                                                <form method="POST" class="d-inline" 
                                                      onsubmit="return confirm('Durum değiştirilsin mi?')">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_tokens']['holiday_management']['token'] ?? $security->generateCSRFToken('holiday_management')) ?>">
                                                    <input type="hidden" name="action" value="toggle_holiday_status">
                                                    <input type="hidden" name="holiday_id" value="<?= $holiday['holiday_id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" 
                                                            title="<?= $holiday['is_active'] ? 'Pasif' : 'Aktif' ?>">
                                                        <i class="fa-solid fa-<?= $holiday['is_active'] ? 'pause' : 'play' ?>"></i>
                                                    </button>
                                                </form>
                                                
                                                <form method="POST" class="d-inline" 
                                                      onsubmit="return confirm('Silinsin mi?')">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_tokens']['holiday_management']['token'] ?? $security->generateCSRFToken('holiday_management')) ?>">
                                                    <input type="hidden" name="action" value="delete_holiday">
                                                    <input type="hidden" name="holiday_id" value="<?= $holiday['holiday_id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Sil">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <!-- Edit Holiday Modal -->
    <div class="modal fade" id="editHolidayModal" tabindex="-1" aria-labelledby="editHolidayModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editHolidayModalLabel">Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="editHolidayForm">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_tokens']['holiday_management']['token'] ?? $security->generateCSRFToken('holiday_management')) ?>">
                        <input type="hidden" name="action" value="update_holiday">
                        <input type="hidden" name="holiday_id" id="edit_holiday_id">
                        
                        <div class="mb-3">
                            <label for="edit_holiday_name" class="form-label">Tatil Adı</label>
                            <input type="text" class="form-control" id="edit_holiday_name" name="holiday_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_holiday_date" class="form-label">Tatil Tarihi</label>
                            <input type="date" class="form-control" id="edit_holiday_date" name="holiday_date" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="edit_is_half_day" name="is_half_day">
                                    <label class="form-check-label" for="edit_is_half_day">Yarım Gün</label>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="edit_is_recurring" name="is_recurring">
                                    <label class="form-check-label" for="edit_is_recurring">Yıllık Tekrarlanan</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">Aktif</label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_description" class="form-label">Açıklama</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-primary">Güncelle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <?php render_footer(); ?>
    
    <script>
        // Edit holiday function
        function editHoliday(holiday) {
            document.getElementById('edit_holiday_id').value = holiday.holiday_id;
            document.getElementById('edit_holiday_name').value = holiday.holiday_name;
            document.getElementById('edit_holiday_date').value = holiday.holiday_date;
            document.getElementById('edit_is_half_day').checked = holiday.is_half_day == 1;
            document.getElementById('edit_is_recurring').checked = holiday.is_recurring == 1;
            document.getElementById('edit_is_active').checked = holiday.is_active == 1;
            document.getElementById('edit_description').value = holiday.description || '';
            
            const modal = new bootstrap.Modal(document.getElementById('editHolidayModal'));
            modal.show();
        }
    </script>
<?php
$body_content = ob_get_clean();
render_full_page('Resmi Tatil Yönetimi - ERP HR', $body_content, true, 'izinler.php', true, $right_content, 'container');
?>
