<?php
/**
 * YUNUS ERP HR System - Entry Point
 * Redirects to the proper login page for security
 */



// Get the current protocol and host
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$basePath = dirname($_SERVER['SCRIPT_NAME']);

// Construct the redirect URL
$redirectUrl = $protocol . '://' . $host . $basePath . '/public/login.php';

// Perform redirect
header('Location: ' . $redirectUrl);
exit;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>YUNUS ERP HR System</title>
    
    
    
</head>
<body>
    <div>
        <div>
            <!-- Logo -->
            <div>
                <img src="assets/images/example_companylogo.png" alt="example_company Logo">
                <h1>YUNUS ERP HR</h1>
                <p>İnsan Kaynakları Yönetim Sistemi</p>
            </div>
            
            <!-- Loading Animation -->
            <div>
                <div>
                    <i></i>
                </div>
                <p>Giriş sayfasına yönlendiriliyorsunuz...</p>
            </div>
            
            <!-- Manual Redirect Button -->
            <div>
                <a href="<?php echo $redirectUrl; ?>">
                    <i></i>
                    Giriş Yap
                </a>
                
                <div>
                    <div>
                        <i></i>
                        <span>Otomatik yönlendirme 2 saniye içinde...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Auto-redirect after 2 seconds if header redirect didn't work
        setTimeout(function() {
            window.location.href = '<?php echo $redirectUrl; ?>';
        }, 2000);
    </script>
</body>
</html> 