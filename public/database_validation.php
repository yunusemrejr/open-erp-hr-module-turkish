<?php
session_start();
if (!isset($_SESSION['authenticated'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';
log_page_access('database_validation');

// Check if user is system administrator
if (!is_system_admin()) {
    header('HTTP/1.1 403 Forbidden');
    
    echo "<!DOCTYPE html>
<html lang='tr'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Erişim Reddedildi - ERP HR</title>
    <script src='https://cdn.tailwindcss.com'></script>
    
</head>
<body>
    <div>
        <div>
            <div>
                <i></i>
            </div>
            <h1>Erişim Reddedildi</h1>
            <p>Bu sayfaya erişmek için sistem yöneticisi yetkilerine sahip olmanız gerekir.</p>
            <p>Database validation sadece sistem yöneticileri tarafından kullanılabilir.</p>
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

$username = $_SESSION['user']['kullaniciadi'];
$message = '';
$validation_result = null;

// Handle actions
if ($_POST['action'] ?? '' === 'validate') {
    $validation_result = validate_user_data_consistency($username);
    $message = $validation_result['valid'] ? 
        "✅ Validation successful!" : 
        "❌ Validation failed: " . implode(', ', $validation_result['errors']);
    log_form_submission('database_validation', ['action' => 'validate', 'username' => $username], $validation_result['valid'] ? 'success' : 'error');
}

// Admin-only sync operations
if (in_array($_POST['action'] ?? '', ['sync_all_passwords', 'sync_all_2fa', 'sync_all_users'])) {
    if (!is_system_admin()) {
        $message = "❌ Access denied. Administrative privileges required for sync operations.";
    } else {
        $action = $_POST['action'];
        switch ($action) {
            case 'sync_all_passwords':
                $sync_result = sync_all_passwords_from_hub();
                $message = $sync_result['success'] ? 
                    "✅ " . $sync_result['message'] : 
                    "❌ " . $sync_result['message'];
                log_user_action('SYSTEM_EVENT', ['action' => 'sync_all_passwords', 'success' => $sync_result['success']]);
                break;
                
            case 'sync_all_2fa':
                $sync_result = sync_all_2fa_from_hub();
                $message = $sync_result['success'] ? 
                    "✅ " . $sync_result['message'] : 
                    "❌ " . $sync_result['message'];
                log_user_action('SYSTEM_EVENT', ['action' => 'sync_all_2fa', 'success' => $sync_result['success']]);
                break;
                
            case 'sync_all_users':
                $sync_result = sync_all_users_from_hub();
                $message = $sync_result['success'] ? 
                    "✅ " . $sync_result['message'] : 
                    "❌ " . $sync_result['message'];
                log_user_action('SYSTEM_EVENT', ['action' => 'sync_all_users', 'success' => $sync_result['success']]);
                break;
        }
    }
}

if ($_POST['action'] ?? '' === 'force_revalidate') {
    $validation_result = authenticate_user_with_validation($username);
    $message = $validation_result['valid'] ? 
        "✅ Re-validation successful!" : 
        "⚠️ Re-validation issues: " . implode(', ', $validation_result['errors']);
    log_form_submission('database_validation', ['action' => 'force_revalidate', 'username' => $username], $validation_result['valid'] ? 'success' : 'warning');
}

// Get current validation status
if (!$validation_result) {
    $validation_result = validate_user_data_consistency($username);
}

?><!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Validation - ERP HR</title>
    <script src="https://cdn.tailwindcss.com"></script>
    
</head>
<body>
    <!-- Navigation Header -->
    <nav>
        <div>
            <div>
                <div>
                    <a href="dashboard.php">
                        <i></i>
                        Dashboard'a Dön
                    </a>
                    <div></div>
                    <div>
                        <div>
                            <i></i>
                        </div>
                        <h1>Database Validation</h1>
                    </div>
                </div>
                
                <div>
                    <div>
                        <p>Kullanıcı</p>
                        <p><?= htmlspecialchars($username) ?></p>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div>
        <!-- Message Display -->
        <?php if ($message): ?>
            <div✅') !== false ? 'table-header-contrast border-blue-200 text-blue-contrast' : 'bg-blue-50 border-blue-200 text-blue-700' ?> border px-4 py-3 rounded-lg mb-6">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Validation Overview -->
        <div>
            <div>
                <div>
                    <i></i>
                </div>
                <div>
                    <h2>System Status & Validation</h2>
                    <p>Monitor system health and validate user authentication in consolidated database</p>
                </div>
            </div>
            
            <div>
                <h3>System Status Checks:</h3>
                <ul>
                    <li>• User authentication verification</li>
                    <li>• Database connection status</li>
                    <li>• User permissions validation</li>
                    <li>• System security status</li>
                </ul>
            </div>
        </div>

        <!-- Quick Actions -->
        <div>
            <!-- Validation Section -->
            <div>
                <h3>
                    <i></i>
                    System Validation
                </h3>
                <p>Verify user authentication and system health</p>
                
                <form method="POST">
                    <input type="hidden" name="action" value="validate">
                    <button type="submit">
                        <i></i>
                        Run Validation Check
                    </button>
                </form>
            </div>

            <!-- Admin Sync Tools -->
            <?php if (is_system_admin()): ?>
            <div>
                <h3>
                    <i></i>
                    IT Hub Sync Tools
                    <span>
                        Admin Only
                    </span>
                </h3>
                <p>Sync user data from IT Dijital Hub to Central Database</p>
                
                <div>
                    <form method="POST">
                        <input type="hidden" name="action" value="sync_all_passwords">
                        <button type="submit">
                            <i></i>
                            Sync All Passwords from IT Hub
                        </button>
                    </form>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="sync_all_2fa">
                        <button type="submit">
                            <i></i>
                            Sync All 2FA Secrets from IT Hub
                        </button>
                    </form>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="sync_all_users">
                        <button type="submit">
                            <i></i>
                            Sync All Users from IT Hub
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <!-- Regular User Info -->
            <?php if (!is_system_admin()): ?>
            <div>
                <h3>
                    <i></i>
                    System Information
                </h3>
                <p>Consolidated database system - all data in YUNUS_ERP_HR_CENTRAL</p>
                
                <div>
                    <div>
                        <div>
                            <div>
                                <i></i>
                            </div>
                            <div>
                                <h4>Database Consolidated</h4>
                                <p>System running on unified database</p>
                            </div>
                        </div>
                    </div>
                    
                    <div>
                        <div>
                            <div>
                                <i></i>
                            </div>
                            <div>
                                <h4>Secure Access</h4>
                                <p>Your permissions: <?= count(explode(',', $_SESSION['user']['rol'] ?? '')) ?> roles</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Validation Results -->
        <?php if ($validation_result): ?>
            <div>
                <h3>
                    <i></i>
                    Validation Results
                </h3>
                
                <div>
                    <!-- Overall Status -->
                    <divvalid'] ? 'table-header-contrast border-blue-200' : 'bg-blue-50 border-blue-200' ?> border rounded-lg p-4">
                        <div>
                            <divvalid'] ? 'bg-blue-100' : 'bg-blue-100' ?> rounded-full flex items-center justify-center">
                                <?php if ($validation_result['valid']): ?>
                                    <i></i>
                                <?php else: ?>
                                    <i></i>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4valid'] ? 'text-blue-heading' : 'text-blue-900' ?>">
                                    Overall Status
                                </h4>
                                <pvalid'] ? 'text-blue-contrast' : 'text-blue-700' ?>">
                                    <?= $validation_result['valid'] ? 'All checks passed' : 'Validation failed' ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Error Details -->
                    <div>
                        <?php if (!empty($validation_result['errors'])): ?>
                            <div>
                                <h4>Errors Found:</h4>
                                <ul>
                                    <?php foreach ($validation_result['errors'] as $error): ?>
                                        <li>
                                            <i></i>
                                            <?= htmlspecialchars($error) ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($validation_result['warnings'])): ?>
                            <div>
                                <h4>Warnings:</h4>
                                <ul>
                                    <?php foreach ($validation_result['warnings'] as $warning): ?>
                                        <li>
                                            <i></i>
                                            <?= htmlspecialchars($warning) ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html> 