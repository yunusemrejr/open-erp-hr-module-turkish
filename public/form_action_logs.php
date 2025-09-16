<?php
/**
 * Form Action Logs - Comprehensive Form Activity Tracking
 * Displays all form actions with filtering, sorting, and search capabilities
 * Access restricted to users with full log access permissions
 */

session_start();
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';

$config = Config::getInstance();

// Authentication check - same as log.php
if (
    !isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true
) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$permissions = $_SESSION['permissions'];

// Check if user has log permissions (same as log.php)
if (!in_array('view_logs_page_in_full_hr', $permissions) && !in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo "<div class='alert alert-danger'>";
    echo "<h3>Erişim Reddedildi</h3>";
    echo "<p>Form işlem loglarını görüntüleme izniniz bulunmamaktadır.</p>";
    echo "<p>Gerekli izin: <strong>view_logs_page_in_full_hr</strong></p>";
    echo "</div>";
    exit;
}

// Input validation and sanitization functions
function sanitizeString($input, $maxLength = 255) {
    if (!is_string($input)) return '';
    $input = trim($input);
    $input = substr($input, 0, $maxLength);
    return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
}

function sanitizeDate($input) {
    if (empty($input)) return '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) return '';
    $inputDate = strtotime($input);
    $today = strtotime(date('Y-m-d'));
    if ($inputDate === false || $inputDate > $today) return '';
    return $input;
}

function sanitizeSelectValue($input, $allowedValues = []) {
    if (!is_string($input)) return '';
    $input = trim($input);
    if (empty($allowedValues)) return sanitizeString($input, 100);
    return in_array($input, $allowedValues) ? $input : '';
}

// Process and validate filter parameters
$date_from = sanitizeDate($_GET['date_from'] ?? '');
$date_to = sanitizeDate($_GET['date_to'] ?? '');
$action_type = sanitizeSelectValue($_GET['action_type'] ?? '', ['CREATE', 'UPDATE', 'DELETE', 'VIEW', 'SUBMIT', 'CANCEL']);
$page_name = sanitizeString($_GET['page_name'] ?? '', 255);
$form_name = sanitizeString($_GET['form_name'] ?? '', 255);
$search = sanitizeString($_GET['search'] ?? '', 255);
$sort_by = sanitizeSelectValue($_GET['sort_by'] ?? 'timestamp', ['timestamp', 'action_type', 'page_name', 'form_name', 'user_id', 'id']);
$sort_order = sanitizeSelectValue($_GET['sort_order'] ?? 'DESC', ['ASC', 'DESC']);
$quick_filter = sanitizeSelectValue($_GET['quick_filter'] ?? '', [
    'today', 'yesterday', 'last_7_days', 'last_30_days',
    'current_week', 'previous_week', 'current_month', 'previous_month'
]);

// Apply quick filters
if ($quick_filter) {
    switch ($quick_filter) {
        case 'today':
            $date_from = $date_to = date('Y-m-d');
            break;
        case 'yesterday':
            $date_from = $date_to = date('Y-m-d', strtotime('-1 day'));
            break;
        case 'last_7_days':
            $date_from = date('Y-m-d', strtotime('-7 days'));
            $date_to = date('Y-m-d');
            break;
        case 'last_30_days':
            $date_from = date('Y-m-d', strtotime('-30 days'));
            $date_to = date('Y-m-d');
            break;
        case 'current_week':
            $date_from = date('Y-m-d', strtotime('monday this week'));
            $date_to = date('Y-m-d', strtotime('sunday this week'));
            break;
        case 'previous_week':
            $date_from = date('Y-m-d', strtotime('monday last week'));
            $date_to = date('Y-m-d', strtotime('sunday last week'));
            break;
        case 'current_month':
            $date_from = date('Y-m-d', strtotime('first day of this month'));
            $date_to = date('Y-m-d', strtotime('last day of this month'));
            break;
        case 'previous_month':
            $date_from = date('Y-m-d', strtotime('first day of last month'));
            $date_to = date('Y-m-d', strtotime('last day of last month'));
            break;
    }
}

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

// Get statistics
$stats = $formLogger->getLogStatistics();

// Prepare filters for query
$filters = [
    'date_from' => $date_from,
    'date_to' => $date_to,
    'action_type' => $action_type,
    'page_name' => $page_name,
    'form_name' => $form_name,
    'search' => $search,
    'limit' => 100
];

// Get form logs
$logs = $formLogger->getFormLogs($filters);

// Get unique values for filter dropdowns
try {
    $pdo = DatabaseManager::getInstance()->getConnection();
    
    // Get unique action types
    $action_types_stmt = $pdo->query("SELECT DISTINCT action_type FROM form_version_logs ORDER BY action_type");
    $action_types = $action_types_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get unique page names
    $page_names_stmt = $pdo->query("SELECT DISTINCT page_name FROM form_version_logs ORDER BY page_name");
    $page_names = $page_names_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get unique form names
    $form_names_stmt = $pdo->query("SELECT DISTINCT form_name FROM form_version_logs ORDER BY form_name");
    $form_names = $form_names_stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (Exception $e) {
    error_log("Error fetching filter options: " . $e->getMessage());
    $action_types = $page_names = $form_names = [];
}

// Build header buttons
$header_buttons = [];
$header_buttons[] = [
    'href' => 'log.php',
    'icon' => 'fa-arrow-left',
    'class' => 'btn btn-outline-light btn-sm me-2',
    'title' => 'Sistem Loglarına Dön'
];
$header_buttons[] = [
    'href' => 'javascript:location.reload()',
    'icon' => 'fa-rotate',
    'class' => 'btn btn-outline-light btn-sm',
    'title' => 'Sayfayı Yenile'
];

$right_content = build_header_content($header_buttons);

// Start output buffering
ob_start();
?>

<!-- Statistics Cards -->
<section class="row g-3 mb-4" aria-label="Form Log İstatistikleri">
    <div class="col-md-3">
        <div class="card bg-primary text-white">
            <div class="card-body text-center">
                <i class="fa-solid fa-clipboard-list fa-2x mb-2"></i>
                <h5 class="card-title">Toplam Form İşlemi</h5>
                <h3 class="mb-0"><?= $stats['total_logs'] ?? 0 ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-info text-white">
            <div class="card-body text-center">
                <i class="fa-solid fa-clock fa-2x mb-2"></i>
                <h5 class="card-title">Son 24 Saat</h5>
                <h3 class="mb-0"><?= $stats['recent_logs'] ?? 0 ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-success text-white">
            <div class="card-body text-center">
                <i class="fa-solid fa-plus fa-2x mb-2"></i>
                <h5 class="card-title">Oluşturma İşlemleri</h5>
                <h3 class="mb-0">
                    <?php
                    $create_count = 0;
                    if (!empty($stats['action_breakdown'])) {
                        foreach ($stats['action_breakdown'] as $breakdown) {
                            if ($breakdown['action_type'] === 'CREATE') {
                                $create_count = $breakdown['count'];
                                break;
                            }
                        }
                    }
                    echo $create_count;
                    ?>
                </h3>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card bg-warning text-white">
            <div class="card-body text-center">
                <i class="fa-solid fa-edit fa-2x mb-2"></i>
                <h5 class="card-title">Düzenleme İşlemleri</h5>
                <h3 class="mb-0">
                    <?php
                    $update_count = 0;
                    if (!empty($stats['action_breakdown'])) {
                        foreach ($stats['action_breakdown'] as $breakdown) {
                            if ($breakdown['action_type'] === 'UPDATE') {
                                $update_count = $breakdown['count'];
                                break;
                            }
                        }
                    }
                    echo $update_count;
                    ?>
                </h3>
            </div>
        </div>
    </div>
</section>

<!-- Advanced Filters -->
<?php $filters_active = ($date_from || $date_to || $action_type || $page_name || $form_name || $search || !empty($quick_filter)); ?>
<section class="card mb-4" aria-label="Gelişmiş Filtreler">
    <div class="card-header bg-dark text-white">
        <h5 class="mb-0">
            <i class="fa-solid fa-sliders me-2"></i>
            Gelişmiş Filtreler
        </h5>
    </div>
    
    <div class="card-body">
        <form method="GET">
            <!-- Quick Filters -->
            <div class="mb-4">
                <h6 class="text-primary mb-3">
                    <i class="fa-solid fa-bolt me-2"></i>
                    Hızlı Filtreler
                </h6>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" name="quick_filter" value="today" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-day me-1"></i>
                        Bugün
                    </button>
                    <button type="submit" name="quick_filter" value="yesterday" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-minus me-1"></i>
                        Dün
                    </button>
                    <button type="submit" name="quick_filter" value="last_7_days" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-week me-1"></i>
                        Son 7 Gün
                    </button>
                    <button type="submit" name="quick_filter" value="last_30_days" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar me-1"></i>
                        Son 30 Gün
                    </button>
                    <button type="submit" name="quick_filter" value="current_week" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-week me-1"></i>
                        Bu Hafta
                    </button>
                    <button type="submit" name="quick_filter" value="previous_week" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-week me-1"></i>
                        Geçen Hafta
                    </button>
                    <button type="submit" name="quick_filter" value="current_month" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-alt me-1"></i>
                        Bu Ay
                    </button>
                    <button type="submit" name="quick_filter" value="previous_month" class="btn btn-outline-primary btn-sm">
                        <i class="fa-solid fa-calendar-alt me-1"></i>
                        Geçen Ay
                    </button>
                </div>
            </div>

            <!-- Advanced Filter Controls -->
            <div class="row g-3 mb-4">
                <!-- Date Range -->
                <div class="col-md-3">
                    <label class="form-label">Başlangıç Tarihi</label>
                    <input type="date"
                           name="date_from"
                           value="<?= htmlspecialchars($date_from) ?>"
                           class="form-control"
                           max="<?= date('Y-m-d') ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Bitiş Tarihi</label>
                    <input type="date"
                           name="date_to"
                           value="<?= htmlspecialchars($date_to) ?>"
                           class="form-control"
                           max="<?= date('Y-m-d') ?>">
                </div>
                
                <!-- Action Type Filter -->
                <div class="col-md-3">
                    <label class="form-label">İşlem Türü</label>
                    <select name="action_type" class="form-select">
                        <option value="">Tüm İşlemler</option>
                        <?php foreach ($action_types as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>" <?= $action_type === $type ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Page Name Filter -->
                <div class="col-md-3">
                    <label class="form-label">Sayfa Adı</label>
                    <select name="page_name" class="form-select">
                        <option value="">Tüm Sayfalar</option>
                        <?php foreach ($page_names as $page): ?>
                            <option value="<?= htmlspecialchars($page) ?>" <?= $page_name === $page ? 'selected' : '' ?>>
                                <?= htmlspecialchars($page) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <!-- Form Name Filter -->
                <div class="col-md-4">
                    <label class="form-label">Form Adı</label>
                    <select name="form_name" class="form-select">
                        <option value="">Tüm Formlar</option>
                        <?php foreach ($form_names as $form): ?>
                            <option value="<?= htmlspecialchars($form) ?>" <?= $form_name === $form ? 'selected' : '' ?>>
                                <?= htmlspecialchars($form) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Search -->
                <div class="col-md-4">
                    <label class="form-label">Arama</label>
                    <input type="text"
                           name="search"
                           value="<?= htmlspecialchars($search) ?>"
                           placeholder="Değer, sayfa veya form adında ara..."
                           class="form-control">
                </div>
                
                <!-- Sort Options -->
                <div class="col-md-2">
                    <label class="form-label">Sıralama</label>
                    <select name="sort_by" class="form-select">
                        <option value="timestamp" <?= $sort_by === 'timestamp' ? 'selected' : '' ?>>Tarih</option>
                        <option value="action_type" <?= $sort_by === 'action_type' ? 'selected' : '' ?>>İşlem Türü</option>
                        <option value="page_name" <?= $sort_by === 'page_name' ? 'selected' : '' ?>>Sayfa</option>
                        <option value="form_name" <?= $sort_by === 'form_name' ? 'selected' : '' ?>>Form</option>
                        <option value="user_id" <?= $sort_by === 'user_id' ? 'selected' : '' ?>>Kullanıcı ID</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Yön</label>
                    <select name="sort_order" class="form-select">
                        <option value="DESC" <?= $sort_order === 'DESC' ? 'selected' : '' ?>>Yeni → Eski</option>
                        <option value="ASC" <?= $sort_order === 'ASC' ? 'selected' : '' ?>>Eski → Yeni</option>
                    </select>
                </div>
            </div>

            <!-- Filter Actions -->
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-search me-1"></i>
                    Filtrele
                </button>
                
                <a href="form_action_logs.php" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-times me-1"></i>
                    Temizle
                </a>
            </div>

            <!-- Active Filters Display -->
            <?php if ($filters_active): ?>
                <div class="mt-3">
                    <h6 class="text-primary mb-2">
                        <i class="fa-solid fa-filter me-2"></i>
                        Aktif Filtreler
                    </h6>
                    <div class="d-flex flex-wrap gap-2">
                        <?php
                        $active_filters = [];
                        if ($date_from) $active_filters[] = "<span class='badge bg-primary'>Başlangıç: " . date('d.m.Y', strtotime($date_from)) . "</span>";
                        if ($date_to) $active_filters[] = "<span class='badge bg-primary'>Bitiş: " . date('d.m.Y', strtotime($date_to)) . "</span>";
                        if ($action_type) $active_filters[] = "<span class='badge bg-success'>İşlem: $action_type</span>";
                        if ($page_name) $active_filters[] = "<span class='badge bg-info'>Sayfa: $page_name</span>";
                        if ($form_name) $active_filters[] = "<span class='badge bg-warning text-dark'>Form: $form_name</span>";
                        if ($search) $active_filters[] = "<span class='badge bg-secondary'>Arama: $search</span>";
                        echo implode(' ', $active_filters);
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </form>
    </div>
</section>

<!-- Form Logs Table -->
<article class="card">
    <div class="card-header bg-dark text-white">
        <div class="d-flex align-items-center">
            <div class="me-3">
                <i class="fa-solid fa-clipboard-list fa-lg"></i>
            </div>
            <div>
                <h3 class="mb-1">Form İşlem Logları</h3>
                <p class="mb-0">
                    <?php if (count($logs) >= 100): ?>
                        İlk 100 sonuç gösteriliyor (Toplam: <?= count($logs) ?> kayıt)
                    <?php else: ?>
                        <?= count($logs) ?> kayıt gösteriliyor
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
    
    <?php if (empty($logs)): ?>
        <div class="card-body text-center py-5">
            <div class="mb-4">
                <i class="fa-solid fa-search fa-3x text-muted"></i>
            </div>
            <div class="mb-4">
                <h3>Sonuç bulunamadı</h3>
                <p class="text-muted">
                    Seçilen filtrelere uygun form işlem kaydı bulunamadı.
                </p>
            </div>
            <a href="form_action_logs.php" class="btn btn-outline-primary">
                <i class="fa-solid fa-times me-1"></i>
                Filtreleri Temizle
            </a>
        </div>
    <?php else: ?>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0">
                    <thead class="bg-primary text-white">
                        <tr>
                            <th>ID</th>
                            <th>Tarih/Saat</th>
                            <th>Kullanıcı</th>
                            <th>İşlem</th>
                            <th>Sayfa</th>
                            <th>Form</th>
                            <th>Kayıt ID</th>
                            <th>Değişiklik</th>
                            <th>IP Adresi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr class="log-row" data-log-id="<?= htmlspecialchars($log['id']) ?>" style="cursor: pointer;">
                                <td class="fw-bold"><?= htmlspecialchars($log['id']) ?></td>
                                <td>
                                    <div class="d-flex flex-column">
                                        <span class="fw-bold"><?= date('d.m.Y', strtotime($log['timestamp'])) ?></span>
                                        <small class="text-muted"><?= date('H:i:s', strtotime($log['timestamp'])) ?></small>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <i class="fa-solid fa-user text-primary me-2" aria-hidden="true"></i>
                                        <div>
                                            <div><?= htmlspecialchars($log['user_name'] ?? 'Bilinmeyen') ?></div>
                                            <small class="text-muted">ID: <?= htmlspecialchars($log['user_id']) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $action_class = '';
                                    $action_icon = '';
                                    switch ($log['action_type']) {
                                        case 'CREATE':
                                            $action_class = 'bg-success';
                                            $action_icon = 'fa-plus';
                                            break;
                                        case 'UPDATE':
                                            $action_class = 'bg-warning text-dark';
                                            $action_icon = 'fa-edit';
                                            break;
                                        case 'DELETE':
                                            $action_class = 'bg-danger';
                                            $action_icon = 'fa-trash';
                                            break;
                                        case 'SUBMIT':
                                            $action_class = 'bg-info';
                                            $action_icon = 'fa-paper-plane';
                                            break;
                                        case 'VIEW':
                                            $action_class = 'bg-secondary';
                                            $action_icon = 'fa-eye';
                                            break;
                                        case 'CANCEL':
                                            $action_class = 'bg-dark';
                                            $action_icon = 'fa-times';
                                            break;
                                        default:
                                            $action_class = 'bg-light text-dark';
                                            $action_icon = 'fa-question';
                                    }
                                    ?>
                                    <span class="badge <?= $action_class ?>">
                                        <i class="fa-solid <?= $action_icon ?> me-1"></i>
                                        <?= htmlspecialchars($log['action_type']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-dark"><?= htmlspecialchars($log['page_name']) ?></span>
                                </td>
                                <td>
                                    <span class="text-dark"><?= htmlspecialchars($log['form_name']) ?></span>
                                </td>
                                <td>
                                    <?php if ($log['record_id']): ?>
                                        <span class="badge bg-light text-dark"><?= htmlspecialchars($log['record_id']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($log['old_value'] . ' → ' . $log['new_value']) ?>">
                                        <?php if ($log['old_value'] && $log['new_value']): ?>
                                            <small class="text-muted"><?= htmlspecialchars(substr($log['old_value'], 0, 20)) ?>...</small>
                                            <br>
                                            <small class="text-success"><?= htmlspecialchars(substr($log['new_value'], 0, 20)) ?>...</small>
                                        <?php elseif ($log['new_value']): ?>
                                            <small class="text-success"><?= htmlspecialchars(substr($log['new_value'], 0, 40)) ?>...</small>
                                        <?php elseif ($log['old_value']): ?>
                                            <small class="text-danger"><?= htmlspecialchars(substr($log['old_value'], 0, 40)) ?>...</small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <small class="text-muted"><?= htmlspecialchars($log['ip_address']) ?></small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</article>

<!-- Log Detail Modal -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-labelledby="logDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="logDetailModalLabel">
                    <i class="fa-solid fa-info-circle me-2"></i>
                    Form İşlem Detayları
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="logDetailContent">
                <!-- Content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<!-- Custom styles -->
<style>
    /* Header button styling improvements */
    .btn-outline-light {
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: #fff;
        background-color: transparent;
        transition: all 0.2s ease-in-out;
    }

    .btn-outline-light:hover {
        background-color: rgba(255, 255, 255, 0.1);
        border-color: rgba(255, 255, 255, 0.5);
        color: #fff;
        transform: translateY(-1px);
    }

    .btn-outline-light:focus {
        box-shadow: 0 0 0 0.2rem rgba(255, 255, 255, 0.25);
    }

    .btn-outline-light:active {
        background-color: rgba(255, 255, 255, 0.2);
        transform: translateY(0);
    }

    /* Ensure proper spacing between header buttons */
    .navbar .btn {
        margin-left: 0.5rem;
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        line-height: 1.5;
        border-radius: 0.375rem;
    }

    .navbar .btn:first-child {
        margin-left: 0;
    }

    /* Icon spacing within buttons */
    .btn i {
        margin-right: 0.25rem;
    }

    /* Clickable row styling */
    .log-row:hover {
        background-color: rgba(0, 123, 255, 0.1) !important;
        transform: scale(1.01);
        transition: all 0.2s ease-in-out;
    }

    .log-row {
        transition: all 0.2s ease-in-out;
    }

    /* Modal content styling */
    .log-detail-section {
        margin-bottom: 1.5rem;
        padding: 1rem;
        background-color: #f8f9fa;
        border-radius: 0.375rem;
        border-left: 4px solid #007bff;
    }

    .log-detail-section h6 {
        color: #007bff;
        font-weight: 600;
        margin-bottom: 0.75rem;
    }

    .log-detail-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.5rem 0;
        border-bottom: 1px solid #e9ecef;
    }

    .log-detail-item:last-child {
        border-bottom: none;
    }

    .log-detail-label {
        font-weight: 600;
        color: #495057;
        min-width: 120px;
    }

    .log-detail-value {
        color: #212529;
        word-break: break-word;
        text-align: right;
        flex: 1;
        margin-left: 1rem;
    }

    .json-content {
        background-color: #f1f3f4;
        padding: 0.75rem;
        border-radius: 0.25rem;
        font-family: 'Courier New', monospace;
        font-size: 0.875rem;
        white-space: pre-wrap;
        max-height: 200px;
        overflow-y: auto;
    }

    .value-comparison {
        display: flex;
        gap: 1rem;
    }

    .value-old, .value-new {
        flex: 1;
        padding: 0.75rem;
        border-radius: 0.25rem;
    }

    .value-old {
        background-color: #fff3cd;
        border: 1px solid #ffeaa7;
    }

    .value-new {
        background-color: #d1edff;
        border: 1px solid #74c0fc;
    }

    .value-old-label, .value-new-label {
        font-weight: 600;
        margin-bottom: 0.5rem;
        font-size: 0.875rem;
    }

    .value-old-label {
        color: #856404;
    }

    .value-new-label {
        color: #004085;
    }
</style>

<!-- JavaScript for modal functionality -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Add click event listeners to log rows
    document.querySelectorAll('.log-row').forEach(row => {
        row.addEventListener('click', function() {
            const logId = this.getAttribute('data-log-id');
            showLogDetail(logId);
        });
    });
});

function showLogDetail(logId) {
    // Show loading state
    document.getElementById('logDetailContent').innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Yükleniyor...</span>
            </div>
            <p class="mt-2">Log detayları yükleniyor...</p>
        </div>
    `;

    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('logDetailModal'));
    modal.show();

    // Fetch log details via AJAX
    fetch(`ajax/get_log_detail.php?id=${logId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                displayLogDetail(data.log);
            } else {
                document.getElementById('logDetailContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fa-solid fa-exclamation-triangle me-2"></i>
                        Log detayları yüklenirken hata oluştu: ${data.error || 'Bilinmeyen hata'}
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('logDetailContent').innerHTML = `
                <div class="alert alert-danger">
                    <i class="fa-solid fa-exclamation-triangle me-2"></i>
                    Log detayları yüklenirken hata oluştu: ${error.message}
                </div>
            `;
        });
}

function displayLogDetail(log) {
    const content = `
        <div class="log-detail-section">
            <h6><i class="fa-solid fa-info-circle me-2"></i>Genel Bilgiler</h6>
            <div class="log-detail-item">
                <span class="log-detail-label">Log ID:</span>
                <span class="log-detail-value">${log.id}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Tarih/Saat:</span>
                <span class="log-detail-value">${formatDateTime(log.timestamp)}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">İşlem Türü:</span>
                <span class="log-detail-value">
                    <span class="badge ${getActionBadgeClass(log.action_type)}">
                        <i class="fa-solid ${getActionIcon(log.action_type)} me-1"></i>
                        ${log.action_type}
                    </span>
                </span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Sayfa:</span>
                <span class="log-detail-value">${log.page_name}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Form:</span>
                <span class="log-detail-value">${log.form_name}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Kayıt ID:</span>
                <span class="log-detail-value">${log.record_id || '-'}</span>
            </div>
        </div>

        <div class="log-detail-section">
            <h6><i class="fa-solid fa-user me-2"></i>Kullanıcı Bilgileri</h6>
            <div class="log-detail-item">
                <span class="log-detail-label">Kullanıcı ID:</span>
                <span class="log-detail-value">${log.user_id}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Kullanıcı Adı:</span>
                <span class="log-detail-value">${log.user_name || 'Bilinmeyen'}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Session ID:</span>
                <span class="log-detail-value">${log.session_id || '-'}</span>
            </div>
        </div>

        <div class="log-detail-section">
            <h6><i class="fa-solid fa-network-wired me-2"></i>Teknik Bilgiler</h6>
            <div class="log-detail-item">
                <span class="log-detail-label">IP Adresi:</span>
                <span class="log-detail-value">${log.ip_address}</span>
            </div>
            <div class="log-detail-item">
                <span class="log-detail-label">Tarayıcı:</span>
                <span class="log-detail-value">${log.user_agent || '-'}</span>
            </div>
        </div>

        ${log.old_value || log.new_value ? `
        <div class="log-detail-section">
            <h6><i class="fa-solid fa-exchange-alt me-2"></i>Değer Değişiklikleri</h6>
            ${log.old_value && log.new_value ? `
                <div class="value-comparison">
                    <div class="value-old">
                        <div class="value-old-label">Önceki Değer:</div>
                        <div>${escapeHtml(log.old_value)}</div>
                    </div>
                    <div class="value-new">
                        <div class="value-new-label">Yeni Değer:</div>
                        <div>${escapeHtml(log.new_value)}</div>
                    </div>
                </div>
            ` : `
                <div class="log-detail-item">
                    <span class="log-detail-label">${log.old_value ? 'Silinen Değer:' : 'Eklenen Değer:'}</span>
                    <span class="log-detail-value">${escapeHtml(log.old_value || log.new_value)}</span>
                </div>
            `}
        </div>
        ` : ''}

        ${log.old_values_json || log.new_values_json ? `
        <div class="log-detail-section">
            <h6><i class="fa-solid fa-code me-2"></i>JSON Verileri</h6>
            ${log.old_values_json ? `
                <div class="mb-3">
                    <strong>Önceki JSON:</strong>
                    <div class="json-content">${formatJson(log.old_values_json)}</div>
                </div>
            ` : ''}
            ${log.new_values_json ? `
                <div class="mb-3">
                    <strong>Yeni JSON:</strong>
                    <div class="json-content">${formatJson(log.new_values_json)}</div>
                </div>
            ` : ''}
        </div>
        ` : ''}

        ${log.additional_data ? `
        <div class="log-detail-section">
            <h6><i class="fa-solid fa-plus-circle me-2"></i>Ek Bilgiler</h6>
            <div class="json-content">${formatJson(log.additional_data)}</div>
        </div>
        ` : ''}
    `;

    document.getElementById('logDetailContent').innerHTML = content;
}

function formatDateTime(timestamp) {
    const date = new Date(timestamp);
    return date.toLocaleString('tr-TR', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
}

function getActionBadgeClass(actionType) {
    const classes = {
        'CREATE': 'bg-success',
        'UPDATE': 'bg-warning text-dark',
        'DELETE': 'bg-danger',
        'SUBMIT': 'bg-info',
        'VIEW': 'bg-secondary',
        'CANCEL': 'bg-dark'
    };
    return classes[actionType] || 'bg-light text-dark';
}

function getActionIcon(actionType) {
    const icons = {
        'CREATE': 'fa-plus',
        'UPDATE': 'fa-edit',
        'DELETE': 'fa-trash',
        'SUBMIT': 'fa-paper-plane',
        'VIEW': 'fa-eye',
        'CANCEL': 'fa-times'
    };
    return icons[actionType] || 'fa-question';
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatJson(jsonString) {
    try {
        const obj = JSON.parse(jsonString);
        return JSON.stringify(obj, null, 2);
    } catch (e) {
        return jsonString;
    }
}
</script>

<?php
$body_content = ob_get_clean();

render_full_page(
    'Form İşlem Logları',
    $body_content,
    true,
    'log.php',
    true,
    $right_content,
    'container',
    '',
    ''
);
?>
