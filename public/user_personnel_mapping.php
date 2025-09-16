<?php
/**
 * YUNUS ERP HR System - User-Personnel Mapping Management
 * Allows HR admins to map users to personnel records
 */

// Load configuration first
require_once __DIR__ . '/../includes/Config.php';
$config = Config::getInstance();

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
    
    // Initialize logging after DB include below
} else {
    // Not authenticated - redirect to test auth simulator in development mode
    $currentUrl = '';
    if (isset($_SERVER['HTTP_HOST']) && isset($_SERVER['REQUEST_URI'])) {
        $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
                     '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    }
    
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    
    header('Location: ' . $redirectUrl);
    exit;
}

// Check if user has admin permissions
if (!in_array('Administrator', $permissions)) {
    http_response_code(403);
    echo "<!DOCTYPE html>
    <html lang='tr'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Erişim Reddedildi - YUNUS ERP HR</title>
        <script src='https://cdn.tailwindcss.com'></script>
    </head>
    <body>
        <div>
            <div>
                <div>
                    <i></i>
                </div>
                <h1>Erişim Reddedildi</h1>
                <p>Bu sayfaya erişim izniniz bulunmamaktadır.</p>
            </div>
            
            <div>
                <a href='dashboard.php'>
                    <i></i>
                    Dashboard'a Dön
                </a>
            </div>
        </div>
    </body>
    </html>";
    exit;
}

// Include required files
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('user_personnel_mapping');
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/functions.php';

// Handle form submissions
if ($_POST['action'] ?? '' === 'create_mapping') {
    $kullanici_id = (int)($_POST['kullanici_id'] ?? 0);
    $personelid = (int)($_POST['personelid'] ?? 0);
    
    if ($kullanici_id && $personelid) {
        try {
            $pdo = $dbManager->getConnection();
            
            // Check if mapping already exists
            $stmt = $pdo->prepare("SELECT mapping_id FROM user_personnel_mapping WHERE kullanici_id = ? AND personelid = ?");
            $stmt->execute([$kullanici_id, $personelid]);
            
            if (!$stmt->fetch()) {
                // Create new mapping
                $stmt = $pdo->prepare("INSERT INTO user_personnel_mapping (kullanici_id, personelid, mapped_by, notes) VALUES (?, ?, ?, ?)");
                $stmt->execute([$kullanici_id, $personelid, $user['kullaniciadi'] ?? 'admin', $_POST['notes'] ?? '']);
                $mapping_id = $pdo->lastInsertId();
                
                // Log CRUD operation
                log_form_submission('user_personnel_mapping', [
                    'action' => 'create_mapping',
                    'kullanici_id' => $kullanici_id,
                    'personelid' => $personelid
                ], 'success');
                log_db_operation('INSERT', 'user_personnel_mapping', $mapping_id, null, [
                    'kullanici_id' => $kullanici_id,
                    'personelid' => $personelid
                ]);
                log_user_action('USER_PERSONNEL_MAPPING_CREATE', [
                    'kullanici_id' => $kullanici_id,
                    'personelid' => $personelid
                ], 'user_personnel_mapping', $mapping_id, null, [
                    'kullanici_id' => $kullanici_id,
                    'personelid' => $personelid
                ]);
                
                // Update personnel record
                $stmt = $pdo->prepare("UPDATE personel SET associated_user_id = ? WHERE personelid = ?");
                $stmt->execute([$kullanici_id, $personelid]);
                
                $success_message = "Kullanıcı-personel eşleştirmesi başarıyla oluşturuldu.";
            } else {
                $error_message = "Bu eşleştirme zaten mevcut.";
            }
        } catch (Exception $e) {
            $error_message = "Hata: " . $e->getMessage();
            log_form_submission('user_personnel_mapping', [
                'action' => 'create_mapping',
                'kullanici_id' => $kullanici_id,
                'personelid' => $personelid
            ], 'error');
        }
    } else {
        $error_message = "Lütfen geçerli kullanıcı ve personel seçin.";
    }
}

if ($_POST['action'] ?? '' === 'delete_mapping') {
    $mapping_id = (int)($_POST['mapping_id'] ?? 0);
    
    if ($mapping_id) {
        try {
            $pdo = $dbManager->getConnection();
            
            // Get mapping details
            $stmt = $pdo->prepare("SELECT kullanici_id, personelid FROM user_personnel_mapping WHERE mapping_id = ?");
            $stmt->execute([$mapping_id]);
            $mapping = $stmt->fetch();
            
            if ($mapping) {
                // Delete mapping
                $stmt = $pdo->prepare("DELETE FROM user_personnel_mapping WHERE mapping_id = ?");
                $stmt->execute([$mapping_id]);
                
                // Update personnel record
                $stmt = $pdo->prepare("UPDATE personel SET associated_user_id = NULL WHERE personelid = ?");
                $stmt->execute([$mapping['personelid']]);
                
                $success_message = "Eşleştirme başarıyla silindi.";
                
                // Log CRUD operation
                log_form_submission('user_personnel_mapping', [
                    'action' => 'delete_mapping',
                    'mapping_id' => $mapping_id
                ], 'success');
                log_db_operation('DELETE', 'user_personnel_mapping', $mapping_id, [
                    'kullanici_id' => $mapping['kullanici_id'],
                    'personelid' => $mapping['personelid']
                ], null);
                log_user_action('USER_PERSONNEL_MAPPING_DELETE', [
                    'mapping_id' => $mapping_id
                ], 'user_personnel_mapping', $mapping_id, [
                    'kullanici_id' => $mapping['kullanici_id'],
                    'personelid' => $mapping['personelid']
                ], null);
            }
        } catch (Exception $e) {
            $error_message = "Hata: " . $e->getMessage();
            log_form_submission('user_personnel_mapping', [
                'action' => 'delete_mapping',
                'mapping_id' => $mapping_id
            ], 'error');
        }
    }
}

// Get data for display
try {
    $pdo = $dbManager->getConnection();
    
    // Get all users
    $users_stmt = $pdo->query("SELECT kullanici_id, kullanici_adi, email, active FROM kullanici WHERE active = 1 ORDER BY kullanici_adi");
    $users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all personnel
    $personnel_stmt = $pdo->query("SELECT personelid, sicil_no, ad, soyad, associated_user_id FROM personel ORDER BY ad, soyad");
    $personnel = $personnel_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get current mappings
    $mappings_stmt = $pdo->query("
        SELECT m.mapping_id, m.kullanici_id, m.personelid, m.mapped_at, m.mapped_by, m.notes,
               k.kullanici_adi, p.sicil_no, p.ad, p.soyad
        FROM user_personnel_mapping m
        JOIN kullanici k ON m.kullanici_id = k.kullanici_id
        JOIN personel p ON m.personelid = p.personelid
        WHERE m.is_active = 1
        ORDER BY m.mapped_at DESC
    ");
    $mappings = $mappings_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    $error_message = "Veritabanı hatası: " . $e->getMessage();
    $users = [];
    $personnel = [];
    $mappings = [];
}

// Build header buttons
$header_buttons = [
    [
        'href' => 'dashboard.php',
        'icon' => 'fa-home',
        'class' => 'secondary',
        'title' => 'Dashboard\'a dön'
    ]
];

$right_content = build_header_content($header_buttons);

// Start output buffering
ob_start();
?>
<!DOCTYPE html>
<html lang="tr">
<?php render_html_head('Kullanıcı-Personel Eşleştirme'); ?>
<body>
    <?php render_header('Kullanıcı-Personel Eşleştirme', 'dashboard.php', $right_content); ?>
    
    <main id="main-content">
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-check-circle"></i>
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-error">
                <i class="fa-solid fa-exclamation-triangle"></i>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>
        
        <!-- Create New Mapping -->
        <section>
            <header>
                <div>
                    <div>
                        <i class="fa-solid fa-link"></i>
                    </div>
                    <div>
                        <h2>Yeni Eşleştirme Oluştur</h2>
                        <p>Kullanıcı ve personel kayıtlarını eşleştirin</p>
                    </div>
                </div>
            </header>
            
            <form method="POST">
                <input type="hidden" name="action" value="create_mapping">
                
                <div class="grid">
                    <div>
                        <label for="kullanici_id">Kullanıcı</label>
                        <select name="kullanici_id" id="kullanici_id" required>
                            <option value="">Kullanıcı seçin...</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?= $user['kullanici_id'] ?>">
                                    <?= htmlspecialchars($user['kullanici_adi']) ?> (<?= htmlspecialchars($user['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label for="personelid">Personel</label>
                        <select name="personelid" id="personelid" required>
                            <option value="">Personel seçin...</option>
                            <?php foreach ($personnel as $p): ?>
                                <option value="<?= $p['personelid'] ?>" <?= $p['associated_user_id'] ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($p['ad'] . ' ' . $p['soyad']) ?> (<?= htmlspecialchars($p['sicil_no']) ?>)
                                    <?= $p['associated_user_id'] ? ' - Zaten eşleştirilmiş' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div>
                    <label for="notes">Notlar</label>
                    <textarea name="notes" id="notes" rows="3" placeholder="Eşleştirme hakkında notlar..."></textarea>
                </div>
                
                <button type="submit">
                    <i class="fa-solid fa-plus"></i>
                    Eşleştirme Oluştur
                </button>
            </form>
        </section>
        
        <!-- Current Mappings -->
        <section>
            <header>
                <div>
                    <div>
                        <i class="fa-solid fa-list"></i>
                    </div>
                    <div>
                        <h2>Mevcut Eşleştirmeler</h2>
                        <p>Sistemdeki kullanıcı-personel eşleştirmeleri</p>
                    </div>
                </div>
            </header>
            
            <?php if (empty($mappings)): ?>
                <div>
                    <div>
                        <i class="fa-solid fa-info-circle"></i>
                    </div>
                    <h3>Henüz eşleştirme yok</h3>
                    <p>Yukarıdaki formu kullanarak ilk eşleştirmeyi oluşturun.</p>
                </div>
            <?php else: ?>
                <div>
                    <table>
                        <thead>
                            <tr>
                                <th>Kullanıcı</th>
                                <th>Personel</th>
                                <th>Eşleştirme Tarihi</th>
                                <th>Eşleştiren</th>
                                <th>Notlar</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mappings as $mapping): ?>
                                <tr>
                                    <td>
                                        <div>
                                            <div><?= htmlspecialchars($mapping['kullanici_adi']) ?></div>
                                            <div>ID: <?= $mapping['kullanici_id'] ?></div>
                                        </div>
                                    </td>
                                    <td>
                                        <div>
                                            <div><?= htmlspecialchars($mapping['ad'] . ' ' . $mapping['soyad']) ?></div>
                                            <div><?= htmlspecialchars($mapping['sicil_no']) ?></div>
                                        </div>
                                    </td>
                                    <td><?= date('d.m.Y H:i', strtotime($mapping['mapped_at'])) ?></td>
                                    <td><?= htmlspecialchars($mapping['mapped_by']) ?></td>
                                    <td><?= htmlspecialchars($mapping['notes'] ?: '-') ?></td>
                                    <td>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Bu eşleştirmeyi silmek istediğinizden emin misiniz?')">
                                            <input type="hidden" name="action" value="delete_mapping">
                                            <input type="hidden" name="mapping_id" value="<?= $mapping['mapping_id'] ?>">
                                            <button type="submit" class="outline">
                                                <i class="fa-solid fa-trash"></i>
                                                Sil
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
<?php
$body_content = ob_get_clean();
render_full_page('Kullanıcı-Personel Eşleştirme', $body_content, true, true, 'dashboard.php', true, $right_content);
?> 