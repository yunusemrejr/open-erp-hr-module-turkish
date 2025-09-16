<?php
/**
 * Get Certificates API
 * Returns certificate data for a given personnel ID
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/LoggingWrapper.php';

// Set headers for JSON response
header('Content-Type: application/json');

try {
    // Check if user is authenticated
    session_start();
    if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Yetkilendirme gerekli']);
        exit;
    }

    // Get personnel ID from request
    $personnel_id = $_GET['personnel_id'] ?? null;
    if (!$personnel_id || !is_numeric($personnel_id)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Geçersiz personel ID']);
        exit;
    }

    // Get database connection
    $pdo = DatabaseManager::getInstance()->getConnection();

    // Get certificates for the personnel
    $stmt = $pdo->prepare('
        SELECT sertifikaid, personelid, ad, kurum, verilis_tarihi, bitis_tarihi, dosya_yolu
        FROM sertifika 
        WHERE personelid = ? 
        ORDER BY verilis_tarihi DESC
    ');
    $stmt->execute([$personnel_id]);
    $certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Return success response
    echo json_encode([
        'success' => true,
        'certificates' => $certificates
    ]);

} catch (Exception $e) {
    // Log error
    error_log("Get certificates error: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => 'Sunucu hatası: ' . $e->getMessage()
    ]);
}
?>