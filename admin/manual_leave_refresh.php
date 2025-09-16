<?php
/**
 * YUNUS ERP HR System - Manual Leave Balance Refresh
 * 
 * This script allows administrators to manually trigger the leave balance refresh process
 * It focuses on refreshing calculations and year detection, not resetting data
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

// Start session
session_start();

// Check authentication
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    
    header('Location: ../login.php');
    exit;
}

// Check permissions
$permissions = $_SESSION['permissions'];
if (!in_array('Administrator', $permissions) && !in_array('add_new_izin_days_for_anyone_hr', $permissions)) {
    http_response_code(403);
    echo "<div class='alert alert-danger text-center p-4'>";
    echo "<h3>Erişim Reddedildi</h3>";
    echo "<p>Bu sayfaya erişim izniniz bulunmamaktadır.</p>";
    echo "</div>";
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LeaveBalanceEngine.php';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';

$message = '';
$error = '';
$refreshResult = null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        global $pdo;
        
        // Verify PDO connection is available
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new Exception("Database connection not available. Please check your configuration.");
        }
        
        $engine = new LeaveBalanceEngine($pdo);
        
        switch ($_POST['action']) {
            case 'refresh_calculations':
                $refreshResult = $engine->refreshLeaveCalculationsAndYearDetection();
                if ($refreshResult) {
                    $message = "İzin hesaplamaları ve yıl tespiti başarıyla güncellendi!";
                } else {
                    $error = "İzin hesaplama güncelleme işlemi başarısız oldu.";
                }
                break;
                
            case 'update_entitled_days':
                $refreshResult = $engine->calculateEntitledLeaveDaysOnly();
                if ($refreshResult) {
                    $message = "Hak edilen izin günleri başarıyla hesaplandı ve güncellendi!";
                } else {
                    $error = "Hak edilen izin günleri hesaplama işlemi başarısız oldu.";
                }
                break;
        }
        
    } catch (Exception $e) {
        $error = "Hata oluştu: " . $e->getMessage();
        
        // Add debugging information in development mode
        if (defined('DEVELOPMENT_MODE') && DEVELOPMENT_MODE) {
            $error .= " (File: " . $e->getFile() . ", Line: " . $e->getLine() . ")";
        }
    }
}

// Build header buttons
$header_buttons = [
    [
        'href' => '../izinler.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn-outline-light me-2',
        'title' => 'İzin listesine dön'
    ]
];

$right_content = build_header_content($header_buttons);

// Start output buffering
ob_start();
?>
<!DOCTYPE html>
<html lang="tr">
<?php render_html_head('Manuel İzin Hesaplama Yenileme'); ?>
<body>
    <?php render_header('Manuel İzin Hesaplama Yenileme', '../dashboard.php', $right_content); ?>
    
    <main id="main-content" class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                <div class="card bg-light border-primary">
                    <div class="card-header bg-primary text-light">
                        <h3 class="mb-0">
                            <i class="fa-solid fa-calculator me-2"></i>
                            Manuel İzin Hesaplama Yenileme
                        </h3>
                    </div>
                    
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fa-solid fa-check-circle me-2"></i>
                                <?= htmlspecialchars($message) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fa-solid fa-exclamation-triangle me-2"></i>
                                <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card border-info">
                                    <div class="card-header bg-info text-light">
                                        <h5 class="mb-0">
                                            <i class="fa-solid fa-cogs me-2"></i>
                                            İzin Hesaplama İşlemleri
                                        </h5>
                                    </div>
                                    <div class="card-body">
                                        <form method="POST" class="d-grid gap-3">
                                            <div class="d-grid">
                                                <button type="submit" name="action" value="refresh_calculations" 
                                                        class="btn btn-primary btn-lg">
                                                    <i class="fa-solid fa-sync-alt me-2"></i>
                                                    Hesaplamaları ve Yıl Tespitini Yenile
                                                </button>
                                            </div>
                                            
                                            <div class="d-grid">
                                                <button type="submit" name="action" value="update_entitled_days" 
                                                        class="btn btn-outline-info">
                                                    <i class="fa-solid fa-calculator me-2"></i>
                                                    Sadece Hak Edilen İzin Günlerini Güncelle
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="card border-secondary">
                                    <div class="card-header bg-secondary text-light">
                                        <h5 class="mb-0">
                                            <i class="fa-solid fa-info-circle me-2"></i>
                                            Bilgi
                                        </h5>
                                    </div>
                                    <div class="card-body">
                                        <h6>İzin Hesaplama Yenileme İşlemi:</h6>
                                        <ul class="list-unstyled">
                                            <li><i class="fa-solid fa-check text-success me-2"></i>Hak edilen izin günlerini kıdem bazında hesaplar</li>
                                            <li><i class="fa-solid fa-check text-success me-2"></i>Yeni yıl tespiti yapar</li>
                                            <li><i class="fa-solid fa-check text-success me-2"></i>Yeni yılda kullanılan izin sayaçlarını sıfırlar</li>
                                            <li><i class="fa-solid fa-check text-success me-2"></i>Mevcut izin bakiyelerini günceller</li>
                                        </ul>
                                        
                                        <h6 class="mt-3">Kıdem Kuralları:</h6>
                                        <ul class="list-unstyled">
                                            <li><i class="fa-solid fa-calendar text-info me-2"></i>1-5 yıl: 14 gün</li>
                                            <li><i class="fa-solid fa-calendar text-info me-2"></i>5-15 yıl: 20 gün</li>
                                            <li><i class="fa-solid fa-calendar text-info me-2"></i>15+ yıl: 26 gün</li>
                                        </ul>
                                        
                                        <div class="alert alert-info mt-3">
                                            <i class="fa-solid fa-info-circle me-2"></i>
                                            <strong>Not:</strong> Bu işlem tüm personel için çalışır ve veritabanında değişiklik yapar.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($refreshResult !== null): ?>
                            <div class="mt-4">
                                <div class="card border-<?= $refreshResult ? 'success' : 'danger' ?>">
                                    <div class="card-header bg-<?= $refreshResult ? 'success' : 'danger' ?> text-light">
                                        <h5 class="mb-0">
                                            <i class="fa-solid fa-<?= $refreshResult ? 'check-circle' : 'times-circle' ?> me-2"></i>
                                            İşlem Sonucu
                                        </h5>
                                    </div>
                                    <div class="card-body">
                                        <?php if ($refreshResult): ?>
                                            <div class="text-success">
                                                <i class="fa-solid fa-check-circle fa-2x mb-2"></i>
                                                <h4>İşlem Başarılı!</h4>
                                                <p>İzin hesaplama yenileme işlemi başarıyla tamamlandı.</p>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-danger">
                                                <i class="fa-solid fa-times-circle fa-2x mb-2"></i>
                                                <h4>İşlem Başarısız!</h4>
                                                <p>İzin hesaplama yenileme işlemi sırasında bir hata oluştu.</p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php render_footer(); ?>
</body>
</html>
<?php
$content = ob_get_clean();
echo $content;
?>
