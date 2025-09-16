<?php
require_once __DIR__.'/../includes/Config.php';
$c=Config::getInstance();
defined('DEVELOPMENT_MODE')||define('DEVELOPMENT_MODE',$c->getBool('DEVELOPMENT_MODE',0));
session_start();
if(empty($_SESSION['employee_id'])||empty($_SESSION['permissions'])||empty($_SESSION['loggedIn'])||empty($_SESSION['authenticated'])||!$_SESSION['loggedIn']||!$_SESSION['authenticated']){
  $u=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on'?'https':'http').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
  header('Location: '.$c->getAuthUrlWithParams(['redirect'=>$u]));exit;
}
$eid=$_SESSION['employee_id'];
$p=$_SESSION['permissions'];
$u=$_SESSION['user']??[];

// Check for both analytics permission and the new sensitive user statistics permission
if((!in_array('view_sensitive_analytics_hr',$p)&&!in_array('Administrator',$p)) || (!in_array('view_sensitive_user_statistics_hr',$p)&&!in_array('Administrator',$p))){
  http_response_code(403);
  echo "<!DOCTYPE html>
  <html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Erişim Reddedildi - YUNUS ERP HR</title>
  <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
  <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
  <link rel='stylesheet' href='../assets/css/palette.css'></head>
  <body><main class='container'><article class='card'><header><hgroup><h1><i class='fa-solid fa-ban' aria-hidden='true'></i> Erişim Reddedildi</h1>
  <p>Kullanıcı davranış analitik verilerine erişim izniniz bulunmamaktadır.</p></group></header><div class='action-buttons'><a href='analytics.php' role='button' class='btn btn-primary'>
  <i class='fa-solid fa-arrow-left' aria-hidden='true'></i> Analytics'e Dön</a></div></article></main></body></html>";exit;
}

require_once __DIR__.'/../includes/header.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/LoggingWrapper.php';
require_once __DIR__.'/../includes/footer.php';

$db=DatabaseManager::getInstance();
log_page_access('user_behavior_analytics',['employee_id'=>$eid,'description'=>'User behavior analytics page accessed']);

$right_content=build_header_content([],1);

// Get date range parameters
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // Default to first day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-d'); // Default to today
$granularity = $_GET['granularity'] ?? 'days'; // days, hours, months

// Validate date range
$start_timestamp = strtotime($start_date);
$end_timestamp = strtotime($end_date);
if($start_timestamp > $end_timestamp) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-d');
}

try {
    // Get user activity data
    $user_activity_data = [];
    $form_action_data = [];
    $text_length_data = [];
    $login_frequency_data = [];
    
    // User activity time spent analysis - Show all personnel with their activity data
    $activity_query = "
        SELECT 
            COALESCE(upm.kullanici_id, 0) as user_id,
            COALESCE(p.ad, k.kullanici_adi, CONCAT('Personel ', p.personelid)) as first_name,
            COALESCE(p.soyad, '') as last_name,
            COALESCE(COUNT(DISTINCT DATE(ual.created_at)), 0) as active_days,
            COALESCE(COUNT(ual.id), 0) as total_actions,
            COALESCE(MIN(ual.created_at), 'N/A') as first_activity,
            COALESCE(MAX(ual.created_at), 'N/A') as last_activity,
            COALESCE(ROUND(AVG(TIMESTAMPDIFF(MINUTE, 
                (SELECT MAX(ual2.created_at) 
                 FROM user_audit_log ual2 
                 WHERE ual2.user_id = ual.user_id 
                 AND ual2.created_at < ual.created_at 
                 AND ual2.action IN ('PAGE_ACCESS', 'FORM_SUBMISSION', 'DATABASE_OPERATION')), 
                ual.created_at)), 1), 0) as avg_session_gap_minutes
        FROM personel p
        LEFT JOIN user_personnel_mapping upm ON p.personelid = upm.personelid AND upm.is_active = 1
        LEFT JOIN kullanici k ON upm.kullanici_id = k.kullanici_id
        LEFT JOIN user_audit_log ual ON upm.kullanici_id = ual.user_id 
            AND ual.created_at BETWEEN ? AND ?
            AND ual.action IN ('PAGE_ACCESS', 'FORM_SUBMISSION', 'DATABASE_OPERATION')
        WHERE p.mevcut_calisma_durumu = 'Çalışıyor'
        AND (p.ad NOT LIKE '%test%' AND p.soyad NOT LIKE '%test%')
        AND (k.email IS NULL OR k.email NOT LIKE '%test%')
        GROUP BY p.personelid, p.ad, p.soyad, k.kullanici_adi, upm.kullanici_id
        ORDER BY total_actions DESC, p.ad ASC
        LIMIT 50
    ";
    
    $stmt = $db->executeQuery($activity_query, [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
    $user_activity_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Form action frequency analysis
    $form_query = "
        SELECT 
            fvl.user_id,
            COALESCE(p.ad, k.kullanici_adi, CONCAT('Kullanıcı ', fvl.user_id)) as first_name,
            COALESCE(p.soyad, '') as last_name,
            fvl.page_name,
            fvl.form_name,
            fvl.action_type,
            COUNT(*) as action_count,
            AVG(LENGTH(fvl.new_value)) as avg_text_length
        FROM form_version_logs fvl
        LEFT JOIN kullanici k ON fvl.user_id = k.kullanici_id
        LEFT JOIN user_personnel_mapping upm ON k.kullanici_id = upm.kullanici_id AND upm.is_active = 1
        LEFT JOIN personel p ON upm.personelid = p.personelid
        WHERE fvl.timestamp BETWEEN ? AND ?
        AND (k.email IS NULL OR k.email NOT LIKE '%test%')
        AND (p.ad IS NULL OR (p.ad NOT LIKE '%test%' AND p.soyad NOT LIKE '%test%'))
        GROUP BY fvl.user_id, p.ad, p.soyad, k.kullanici_adi, fvl.page_name, fvl.form_name, fvl.action_type
        ORDER BY action_count DESC
        LIMIT 100
    ";
    
    $stmt = $db->executeQuery($form_query, [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
    $form_action_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Text length analysis - Show all personnel with their text data
    $text_query = "
        SELECT 
            COALESCE(upm.kullanici_id, 0) as user_id,
            COALESCE(p.ad, k.kullanici_adi, CONCAT('Personel ', p.personelid)) as first_name,
            COALESCE(p.soyad, '') as last_name,
            COALESCE(AVG(LENGTH(fvl.new_value)), 0) as avg_text_length,
            COALESCE(MAX(LENGTH(fvl.new_value)), 0) as max_text_length,
            COALESCE(MIN(LENGTH(fvl.new_value)), 0) as min_text_length,
            COALESCE(COUNT(fvl.id), 0) as text_entries
        FROM personel p
        LEFT JOIN user_personnel_mapping upm ON p.personelid = upm.personelid AND upm.is_active = 1
        LEFT JOIN kullanici k ON upm.kullanici_id = k.kullanici_id
        LEFT JOIN form_version_logs fvl ON upm.kullanici_id = fvl.user_id 
            AND fvl.timestamp BETWEEN ? AND ?
            AND fvl.new_value IS NOT NULL
            AND LENGTH(fvl.new_value) > 0
        WHERE p.mevcut_calisma_durumu = 'Çalışıyor'
        AND (p.ad NOT LIKE '%test%' AND p.soyad NOT LIKE '%test%')
        AND (k.email IS NULL OR k.email NOT LIKE '%test%')
        GROUP BY p.personelid, p.ad, p.soyad, k.kullanici_adi, upm.kullanici_id
        ORDER BY avg_text_length DESC, p.ad ASC
        LIMIT 30
    ";
    
    $stmt = $db->executeQuery($text_query, [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
    $text_length_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Login frequency analysis - Show all personnel with their login data
    $login_query = "
        SELECT 
            COALESCE(upm.kullanici_id, 0) as user_id,
            COALESCE(p.ad, k.kullanici_adi, CONCAT('Personel ', p.personelid)) as first_name,
            COALESCE(p.soyad, '') as last_name,
            COALESCE(COUNT(DISTINCT DATE(ual.created_at)), 0) as login_days,
            COALESCE(COUNT(ual.id), 0) as total_logins,
            COALESCE(MIN(ual.created_at), 'N/A') as first_login,
            COALESCE(MAX(ual.created_at), 'N/A') as last_login
        FROM personel p
        LEFT JOIN user_personnel_mapping upm ON p.personelid = upm.personelid AND upm.is_active = 1
        LEFT JOIN kullanici k ON upm.kullanici_id = k.kullanici_id
        LEFT JOIN user_audit_log ual ON upm.kullanici_id = ual.user_id 
            AND ual.created_at BETWEEN ? AND ?
            AND ual.action = 'PAGE_ACCESS'
        WHERE p.mevcut_calisma_durumu = 'Çalışıyor'
        AND (p.ad NOT LIKE '%test%' AND p.soyad NOT LIKE '%test%')
        AND (k.email IS NULL OR k.email NOT LIKE '%test%')
        GROUP BY p.personelid, p.ad, p.soyad, k.kullanici_adi, upm.kullanici_id
        ORDER BY total_logins DESC, p.ad ASC
        LIMIT 30
    ";
    
    $stmt = $db->executeQuery($login_query, [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
    $login_frequency_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("User Behavior Analytics Error: " . $e->getMessage());
    $user_activity_data = [];
    $form_action_data = [];
    $text_length_data = [];
    $login_frequency_data = [];
}

ob_start();
?>
<main class="container" id="main-content">
    <!-- Header Section -->
    <section class="mb-4" aria-label="Kullanıcı Davranış Analitik Başlığı">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <h1 class="h2 mb-0">
                        <i class="fa-solid fa-chart-line text-primary me-2" aria-hidden="true"></i>Kullanıcı Davranış Analitik Merkezi
                    </h1>
                    <a href="analytics.php" class="btn btn-outline-primary">
                        <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Analytics'e Dön
                    </a>
                </div>
                <p class="text-muted mt-2">Kullanıcı aktivite analizleri ve davranış istatistikleri</p>
            </div>
        </div>
    </section>

    <!-- Date Range Filter -->
    <section class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-filter me-2"></i>Filtre Ayarları</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label for="start_date" class="form-label">Başlangıç Tarihi</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="end_date" class="form-label">Bitiş Tarihi</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="granularity" class="form-label">Zaman Dilimi</label>
                            <select class="form-select" id="granularity" name="granularity">
                                <option value="hours" <?= $granularity === 'hours' ? 'selected' : '' ?>>Saatlik</option>
                                <option value="days" <?= $granularity === 'days' ? 'selected' : '' ?>>Günlük</option>
                                <option value="months" <?= $granularity === 'months' ? 'selected' : '' ?>>Aylık</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-search me-2"></i>Filtrele
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Charts Section -->
    <section class="row g-4 mb-4">
        <!-- User Activity Chart -->
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-users me-2"></i>En Aktif Kullanıcılar</h5>
                </div>
                <div class="card-body">
                    <div id="userActivityChart" class="chart-container"></div>
                </div>
            </div>
        </div>

        <!-- Form Actions Chart -->
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-file-pen me-2"></i>Form İşlemleri</h5>
                </div>
                <div class="card-body">
                    <div id="formActionsChart" class="chart-container"></div>
                </div>
            </div>
        </div>

        <!-- Text Length Analysis -->
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-keyboard me-2"></i>Metin Uzunluğu Analizi</h5>
                </div>
                <div class="card-body">
                    <div id="textLengthChart" class="chart-container"></div>
                </div>
            </div>
        </div>

        <!-- Login Frequency -->
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-sign-in-alt me-2"></i>Giriş Sıklığı</h5>
                </div>
                <div class="card-body">
                    <div id="loginFrequencyChart" class="chart-container"></div>
                </div>
            </div>
        </div>
    </section>

    <!-- Data Tables Section -->
    <section class="row g-4">
        <!-- User Activity Table -->
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-table me-2"></i>Detaylı Kullanıcı Aktivite Verileri</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                <tr>
                                    <th>Kullanıcı</th>
                                    <th>Aktif Günler</th>
                                    <th>Toplam İşlem</th>
                                    <th>İlk Aktivite</th>
                                    <th>Son Aktivite</th>
                                    <th>Ortalama Oturum Aralığı (dk)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($user_activity_data as $user): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></strong></td>
                                    <td><span class="badge bg-info"><?= $user['active_days'] ?></span></td>
                                    <td><span class="badge bg-success"><?= $user['total_actions'] ?></span></td>
                                    <td><?= $user['first_activity'] === 'N/A' ? 'Hiç aktivite yok' : date('d.m.Y H:i', strtotime($user['first_activity'])) ?></td>
                                    <td><?= $user['last_activity'] === 'N/A' ? 'Hiç aktivite yok' : date('d.m.Y H:i', strtotime($user['last_activity'])) ?></td>
                                    <td><?= $user['total_actions'] > 0 ? round($user['avg_session_gap_minutes'] ?? 0, 1) : 'N/A' ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Additional Data Tables Section -->
    <section class="row g-4 mt-4">
        <!-- Form Actions Table -->
        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-file-pen me-2"></i>Form İşlem Detayları</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                <tr>
                                    <th>Sayfa</th>
                                    <th>İşlem Türü</th>
                                    <th>İşlem Sayısı</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($form_action_data as $action): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($action['page_name'] ?? 'Bilinmeyen') ?></strong></td>
                                    <td><span class="badge bg-info"><?= htmlspecialchars($action['action_type'] ?? 'N/A') ?></span></td>
                                    <td><span class="badge bg-success"><?= $action['action_count'] ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Text Length Analysis Table -->
        <div class="col-12 col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-keyboard me-2"></i>Metin Uzunluğu Analizi</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                <tr>
                                    <th>Kullanıcı</th>
                                    <th>Ortalama Metin Uzunluğu</th>
                                    <th>Toplam İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($text_length_data as $user): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></strong></td>
                                    <td><span class="badge bg-warning"><?= $user['text_entries'] > 0 ? round($user['avg_text_length'] ?? 0, 1) . ' karakter' : 'Veri yok' ?></span></td>
                                    <td><span class="badge bg-info"><?= $user['text_entries'] ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Login Frequency Table -->
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fa-solid fa-sign-in-alt me-2"></i>Giriş Sıklığı Detayları</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="bg-primary text-light">
                                <tr>
                                    <th>Kullanıcı</th>
                                    <th>Toplam Giriş</th>
                                    <th>İlk Giriş</th>
                                    <th>Son Giriş</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($login_frequency_data as $user): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></strong></td>
                                    <td><span class="badge bg-success"><?= $user['total_logins'] ?></span></td>
                                    <td><?= $user['first_login'] === 'N/A' ? 'Hiç giriş yok' : date('d.m.Y H:i', strtotime($user['first_login'])) ?></td>
                                    <td><?= $user['last_login'] === 'N/A' ? 'Hiç giriş yok' : date('d.m.Y H:i', strtotime($user['last_login'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- Simple CSS-based Charts -->
<style>
.chart-container {
    position: relative;
    height: 300px;
    margin: 20px 0;
}

.bar-chart {
    display: flex;
    align-items: end;
    height: 250px;
    gap: 5px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 8px;
}

.bar {
    flex: 1;
    background: linear-gradient(to top, #456a95, #5a7ba8);
    border-radius: 4px 4px 0 0;
    position: relative;
    min-height: 20px;
    transition: all 0.3s ease;
}

.bar:hover {
    background: linear-gradient(to top, #3a5a7f, #4f6b94);
    transform: scaleY(1.05);
}

.bar-label {
    position: absolute;
    bottom: -25px;
    left: 50%;
    transform: translateX(-50%);
    font-size: 10px;
    color: #666;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 80px;
}

.bar-value {
    position: absolute;
    top: -20px;
    left: 50%;
    transform: translateX(-50%);
    font-size: 11px;
    font-weight: bold;
    color: #456a95;
}

.progress-chart {
    margin: 10px 0;
}

.progress-item {
    display: flex;
    align-items: center;
    margin: 8px 0;
}

.progress-label {
    min-width: 120px;
    font-size: 12px;
    color: #666;
}

.progress-bar-custom {
    flex: 1;
    height: 20px;
    background: #e9ecef;
    border-radius: 10px;
    margin: 0 10px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #456a95, #5a7ba8);
    border-radius: 10px;
    transition: width 0.3s ease;
}

.progress-value {
    min-width: 40px;
    text-align: right;
    font-size: 12px;
    font-weight: bold;
    color: #456a95;
}

.line-chart {
    position: relative;
    height: 250px;
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
}

.line-point {
    position: absolute;
    width: 8px;
    height: 8px;
    background: #456a95;
    border-radius: 50%;
    border: 2px solid white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.line-connector {
    position: absolute;
    height: 2px;
    background: #456a95;
    opacity: 0.6;
}

.doughnut-chart {
    position: relative;
    width: 200px;
    height: 200px;
    margin: 0 auto;
}

.doughnut-slice {
    position: absolute;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    clip: rect(0, 100px, 100px, 50px);
}

.chart-legend {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    margin-top: 20px;
    gap: 15px;
}

.legend-item {
    display: flex;
    align-items: center;
    font-size: 12px;
}

.legend-color {
    width: 12px;
    height: 12px;
    border-radius: 2px;
    margin-right: 5px;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log('User Behavior Analytics: Starting chart rendering...');
    
    // User Activity Chart
    const userActivityData = <?= json_encode(array_slice($user_activity_data, 0, 10)) ?>;
    const userActivityContainer = document.getElementById('userActivityChart');
    console.log('User Activity Data:', userActivityData);
    
    if (userActivityData && userActivityData.length > 0) {
        const maxValue = Math.max(...userActivityData.map(user => parseInt(user.total_actions) || 0));
        console.log('Max value for user activity:', maxValue);
        
        userActivityContainer.innerHTML = '<div class="bar-chart"></div>';
        const barChart = userActivityContainer.querySelector('.bar-chart');
        
        userActivityData.forEach(user => {
            const bar = document.createElement('div');
            bar.className = 'bar';
            const height = ((parseInt(user.total_actions) || 0) / maxValue) * 200;
            bar.style.height = height + 'px';
            
            const label = document.createElement('div');
            label.className = 'bar-label';
            label.textContent = (user.first_name || '') + ' ' + (user.last_name || '');
            
            const value = document.createElement('div');
            value.className = 'bar-value';
            value.textContent = user.total_actions;
            
            bar.appendChild(label);
            bar.appendChild(value);
            barChart.appendChild(bar);
        });
    } else {
        userActivityContainer.innerHTML = '<div class="text-center text-muted p-4"><i class="fa-solid fa-chart-bar fa-3x mb-3"></i><p>Bu dönemde kullanıcı aktivite verisi bulunamadı.</p></div>';
    }

    // Form Actions Chart
    const formActionsData = <?= json_encode(array_slice($form_action_data, 0, 10)) ?>;
    const formActionsContainer = document.getElementById('formActionsChart');
    console.log('Form Actions Data:', formActionsData);
    
    if (formActionsData && formActionsData.length > 0) {
        const colors = ['#456a95', '#1c202a', '#323941', '#dbdbdb', '#fefffe'];
        let total = formActionsData.reduce((sum, action) => sum + (parseInt(action.action_count) || 0), 0);
        console.log('Total form actions:', total);
        
        formActionsContainer.innerHTML = '<div class="progress-chart"></div><div class="chart-legend"></div>';
        const progressChart = formActionsContainer.querySelector('.progress-chart');
        const legend = formActionsContainer.querySelector('.chart-legend');
        
        formActionsData.forEach((action, index) => {
            const progressItem = document.createElement('div');
            progressItem.className = 'progress-item';
            
            const label = document.createElement('div');
            label.className = 'progress-label';
            label.textContent = action.page_name + ' - ' + action.action_type;
            
            const progressBar = document.createElement('div');
            progressBar.className = 'progress-bar-custom';
            
            const progressFill = document.createElement('div');
            progressFill.className = 'progress-fill';
            progressFill.style.width = ((parseInt(action.action_count) || 0) / total * 100) + '%';
            progressFill.style.background = `linear-gradient(90deg, ${colors[index % colors.length]}, ${colors[index % colors.length]}dd)`;
            
            const value = document.createElement('div');
            value.className = 'progress-value';
            value.textContent = action.action_count;
            
            progressBar.appendChild(progressFill);
            progressItem.appendChild(label);
            progressItem.appendChild(progressBar);
            progressItem.appendChild(value);
            progressChart.appendChild(progressItem);
            
            // Legend item
            const legendItem = document.createElement('div');
            legendItem.className = 'legend-item';
            legendItem.innerHTML = `<div class="legend-color" style="background: ${colors[index % colors.length]}"></div>${action.page_name}`;
            legend.appendChild(legendItem);
        });
    } else {
        formActionsContainer.innerHTML = '<div class="text-center text-muted p-4"><i class="fa-solid fa-file-pen fa-3x mb-3"></i><p>Bu dönemde form işlem verisi bulunamadı.</p></div>';
    }

    // Text Length Chart
    const textLengthData = <?= json_encode(array_slice($text_length_data, 0, 10)) ?>;
    const textLengthContainer = document.getElementById('textLengthChart');
    console.log('Text Length Data:', textLengthData);
    
    if (textLengthData && textLengthData.length > 0) {
        const maxValue = Math.max(...textLengthData.map(user => parseFloat(user.avg_text_length) || 0));
        const minValue = Math.min(...textLengthData.map(user => parseFloat(user.avg_text_length) || 0));
        const range = maxValue - minValue;
        console.log('Text length range:', minValue, 'to', maxValue);
        
        textLengthContainer.innerHTML = '<div class="line-chart"></div>';
        const lineChart = textLengthContainer.querySelector('.line-chart');
        
        textLengthData.forEach((user, index) => {
            const x = (index / (textLengthData.length - 1)) * 200;
            const y = 200 - ((parseFloat(user.avg_text_length) - minValue) / range) * 180;
            
            const point = document.createElement('div');
            point.className = 'line-point';
            point.style.left = x + 'px';
            point.style.top = y + 'px';
            point.title = `${user.first_name} ${user.last_name}: ${Math.round(user.avg_text_length)}`;
            lineChart.appendChild(point);
            
            if (index > 0) {
                const prevUser = textLengthData[index - 1];
                const prevX = ((index - 1) / (textLengthData.length - 1)) * 200;
                const prevY = 200 - ((parseFloat(prevUser.avg_text_length) - minValue) / range) * 180;
                
                const connector = document.createElement('div');
                connector.className = 'line-connector';
                const length = Math.sqrt(Math.pow(x - prevX, 2) + Math.pow(y - prevY, 2));
                const angle = Math.atan2(y - prevY, x - prevX) * 180 / Math.PI;
                
                connector.style.left = prevX + 'px';
                connector.style.top = prevY + 'px';
                connector.style.width = length + 'px';
                connector.style.transform = `rotate(${angle}deg)`;
                lineChart.appendChild(connector);
            }
        });
    } else {
        textLengthContainer.innerHTML = '<div class="text-center text-muted p-4"><i class="fa-solid fa-keyboard fa-3x mb-3"></i><p>Bu dönemde metin uzunluğu verisi bulunamadı.</p></div>';
    }

    // Login Frequency Chart
    const loginFrequencyData = <?= json_encode(array_slice($login_frequency_data, 0, 10)) ?>;
    const loginFrequencyContainer = document.getElementById('loginFrequencyChart');
    console.log('Login Frequency Data:', loginFrequencyData);
    
    if (loginFrequencyData && loginFrequencyData.length > 0) {
        const maxValue = Math.max(...loginFrequencyData.map(user => parseInt(user.total_logins) || 0));
        console.log('Max login frequency:', maxValue);
        
        loginFrequencyContainer.innerHTML = '<div class="bar-chart"></div>';
        const barChart = loginFrequencyContainer.querySelector('.bar-chart');
        
        loginFrequencyData.forEach(user => {
            const bar = document.createElement('div');
            bar.className = 'bar';
            const height = ((parseInt(user.total_logins) || 0) / maxValue) * 200;
            bar.style.height = height + 'px';
            bar.style.background = 'linear-gradient(to top, #1c202a, #323941)';
            
            const label = document.createElement('div');
            label.className = 'bar-label';
            label.textContent = (user.first_name || '') + ' ' + (user.last_name || '');
            
            const value = document.createElement('div');
            value.className = 'bar-value';
            value.textContent = user.total_logins;
            value.style.color = '#1c202a';
            
            bar.appendChild(label);
            bar.appendChild(value);
            barChart.appendChild(bar);
        });
    } else {
        loginFrequencyContainer.innerHTML = '<div class="text-center text-muted p-4"><i class="fa-solid fa-sign-in-alt fa-3x mb-3"></i><p>Bu dönemde giriş sıklığı verisi bulunamadı.</p></div>';
    }
    
    console.log('User Behavior Analytics: Chart rendering completed.');
});
</script>

<?php
$content=ob_get_clean();
log_user_action('PAGE_RENDER',['page'=>'user_behavior_analytics','description'=>'User behavior analytics page content prepared']);
try{
  render_full_page('Kullanıcı Davranış Analitik Merkezi',$content,1,'analytics.php',1,$right_content,'container','','');
  log_user_action('PAGE_RENDER_SUCCESS',['page'=>'user_behavior_analytics','description'=>'User behavior analytics page rendered successfully']);
}catch(Exception $e){
  error_log("User Behavior Analytics render error: ".$e->getMessage());
  echo "<!DOCTYPE html><html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Analytics Error - YUNUS ERP HR</title><link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'><link rel='stylesheet' href='../assets/css/palette.css'></head><body><main class='container'><article class='card'><header><hgroup><h1><i class='fa-solid fa-exclamation-triangle' aria-hidden='true'></i> Analytics Hatası</h1><p>Kullanıcı davranış analitik sayfası yüklenirken bir hata oluştu. Lütfen tekrar deneyin.</p></group></header><div class='action-buttons'><a href='user_behavior_analytics.php' role='button' class='btn btn-primary'><i class='fa-solid fa-redo' aria-hidden='true'></i> Tekrar Dene</a></div></article></main></body></html>";
}
?>
