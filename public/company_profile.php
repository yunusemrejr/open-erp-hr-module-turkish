<?php
/**
 * Company Profile Page
 * Displays company information and document access for example_company companies
 * Accessible via Identity icon from department listing page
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
    $permissions = $_SESSION['permissions'] ?? ($_SESSION['hub_permissions'] ?? []);
    error_log("Company profile access: Employee ID $employee_id authenticated successfully");
} else {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') .
                 '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $config = Config::getInstance();
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

// Derive capability flags from session permissions
$hasAdmin = in_array('Administrator', $permissions ?? []) || in_array('system_administrator', $permissions ?? []);
$canReadCompany = $hasAdmin || in_array('view_departments_list_hr', $permissions ?? []);
$canEditCompany = $hasAdmin || in_array('edit_company_profile', $permissions ?? []);
$canManageDocuments = $hasAdmin || in_array('manage_company_documents', $permissions ?? []);

// Check if user has company view permission
if (!$canReadCompany) {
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
                <p>Şirket profili görüntüleme izniniz bulunmamaktadır.</p>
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
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/functions.php';

log_page_access('company_profile');

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

// Get company ID from URL parameter or default to first company
$company_id = isset($_GET['company']) ? (int)$_GET['company'] : 0;

// Check if admin edit mode is requested
$edit_mode = isset($_GET['edit']) && $_GET['edit'] === '1' && ($canEditCompany || $canManageDocuments);
$action = isset($_GET['action']) ? $_GET['action'] : null;

// Header buttons for admin functionality
$header_buttons = [];
if ($canEditCompany || $canManageDocuments) {
    if ($edit_mode) {
        $header_buttons[] = [
            'href' => '?company=' . $company_id,
            'icon' => 'fa-eye',
            'class' => 'btn btn-sm text-light bg-transparent border-0',
            'title' => 'Görüntüleme moduna geç'
        ];
    } else {
        $header_buttons[] = [
            'href' => '?company=' . $company_id . '&edit=1',
            'icon' => 'fa-edit',
            'class' => 'btn btn-sm text-light bg-transparent border-0',
            'title' => 'Düzenleme moduna geç'
        ];
    }

    if ($canEditCompany) {
        $header_buttons[] = [
            'href' => '?company=' . $company_id . '&edit=1&action=create',
            'icon' => 'fa-plus',
            'class' => 'btn btn-sm text-light bg-transparent border-0',
            'title' => 'Yeni şirket oluştur'
        ];
    }
}

$right_content = '';
if (!empty($header_buttons)) {
    $right_content = build_header_content($header_buttons);
}

// Handle admin actions
$message = '';
$message_type = '';

if ($edit_mode && ($canEditCompany || $canManageDocuments)) {
    try {
        $dbManager = DatabaseManager::getInstance();
        $pdo = $dbManager->getConnection('main');

        // Input normalization and validation function
        function normalizeAndValidateInput($input, $maxLength, $fieldName = '') {
            // Trim whitespace
            $normalized = trim($input);

            // Remove excessive whitespace (multiple spaces, tabs, newlines)
            $normalized = preg_replace('/\s+/', ' ', $normalized);

            // Check length
            if (mb_strlen($normalized) > $maxLength) {
                throw new Exception("{$fieldName} alanı maksimum {$maxLength} karakter olabilir. Mevcut: " . mb_strlen($normalized) . " karakter.");
            }

            // Basic XSS protection (additional to existing htmlspecialchars)
            $normalized = filter_var($normalized, FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);

            return $normalized;
        }

        // Handle company creation/update
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $post_action = $_POST['action'];

            if ($post_action === 'update_company' && $canEditCompany) {
                $company_id = (int)$_POST['company_id'];

                // Capture old company data for logging
                $oldCompanyStmt = $pdo->prepare('SELECT * FROM company_profile WHERE company_id = ?');
                $oldCompanyStmt->execute([$company_id]);
                $oldCompanyData = $oldCompanyStmt->fetch(PDO::FETCH_ASSOC);

                $update_data = [
                    'company_name' => normalizeAndValidateInput($_POST['company_name'] ?? '', 100, 'Şirket Adı'),
                    'short_name' => normalizeAndValidateInput($_POST['short_name'] ?? '', 50, 'Kısa Adı'),
                    'trade_registry_number' => normalizeAndValidateInput($_POST['trade_registry_number'] ?? '', 50, 'Ticaret Sicil No'),
                    'tax_number' => normalizeAndValidateInput($_POST['tax_number'] ?? '', 20, 'Vergi Numarası'),
                    'mersis_number' => normalizeAndValidateInput($_POST['mersis_number'] ?? '', 20, 'MERSİS'),
                    'tax_office' => normalizeAndValidateInput($_POST['tax_office'] ?? '', 100, 'Vergi Dairesi'),
                    'chamber_of_commerce' => normalizeAndValidateInput($_POST['chamber_of_commerce'] ?? '', 100, 'Ticaret Odası'),
                    'registered_address' => normalizeAndValidateInput($_POST['registered_address'] ?? '', 500, 'Kayıtlı Adres'),
                    'founders_partners' => normalizeAndValidateInput($_POST['founders_partners'] ?? '', 500, 'Kurucu ve Ortaklar'),
                    'signature_circular' => normalizeAndValidateInput($_POST['signature_circular'] ?? '', 500, 'İmza Sirküleri'),
                    'notes' => normalizeAndValidateInput($_POST['notes'] ?? '', 1000, 'Notlar'),
                    'updated_by' => $employee_id
                ];

                if ($company_id > 0) {
                    // Update existing company
                    $set_parts = [];
                    $params = [];
                    foreach ($update_data as $field => $value) {
                        $set_parts[] = "$field = ?";
                        $params[] = $value;
                    }
                    $params[] = $company_id;

                    $stmt = $pdo->prepare("UPDATE company_profile SET " . implode(', ', $set_parts) . " WHERE company_id = ?");
                    $stmt->execute($params);

                    $message = 'Şirket bilgileri başarıyla güncellendi.';
                    $message_type = 'success';

                    // Log form action for company update
                    try {
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'company_id' => $company_id,
                            'company_name' => $update_data['company_name']
                        ];

                        $formLogger->logUpdate(
                            'company_profile',
                            'company_profile',
                            $company_id,
                            $oldCompanyData,
                            $update_data,
                            $additionalData
                        );
                    } catch (Exception $e) {
                        error_log("Company profile update logging failed: " . $e->getMessage());
                    }
                } else {
                    // Create new company
                    $fields = array_keys($update_data);
                    $placeholders = array_fill(0, count($fields), '?');
                    $stmt = $pdo->prepare("INSERT INTO company_profile (" . implode(', ', $fields) . ", created_at, created_by) VALUES (" . implode(', ', $placeholders) . ", NOW(), ?)");
                    $params = array_values($update_data);
                    $params[] = $employee_id;
                    $stmt->execute($params);

                    $message = 'Yeni şirket başarıyla oluşturuldu.';
                    $message_type = 'success';
                    $company_id = $pdo->lastInsertId();

                    // Log form action for company creation
                    try {
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'company_id' => $company_id,
                            'company_name' => $update_data['company_name']
                        ];

                        $formLogger->logCreate(
                            'company_profile',
                            'company_profile',
                            $company_id,
                            $update_data,
                            $additionalData
                        );
                    } catch (Exception $e) {
                        error_log("Company profile creation logging failed: " . $e->getMessage());
                    }
                }

                // Log the action
                error_log("Company profile updated - Employee: $employee_id, Company ID: $company_id");

            } elseif ($post_action === 'delete_company' && $canEditCompany && isset($_POST['company_id'])) {
                $delete_id = (int)$_POST['company_id'];

                // Check if company has documents
                $check_stmt = $pdo->prepare("SELECT COUNT(*) as doc_count FROM company_documents WHERE company_id = ?");
                $check_stmt->execute([$delete_id]);
                $doc_count = $check_stmt->fetch()['doc_count'];

                if ($doc_count > 0) {
                    $message = 'Şirket silinemez! Önce tüm belgeleri silmelisiniz.';
                    $message_type = 'danger';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM company_profile WHERE company_id = ?");
                    $stmt->execute([$delete_id]);

                    $message = 'Şirket başarıyla silindi.';
                    $message_type = 'success';
                }

            }             elseif ($post_action === 'upload_document' && $canManageDocuments) {
                $company_id = (int)$_POST['company_id'];
                $document_type = trim($_POST['document_type'] ?? '');
                $custom_document_type = trim($_POST['custom_document_type'] ?? '');

                // Use custom document type if provided
                if (!empty($custom_document_type)) {
                    $document_type = normalizeAndValidateInput($custom_document_type, 50, 'Özel Belge Türü');
                }

                $document_name = normalizeAndValidateInput($_POST['document_name'] ?? '', 100, 'Belge Adı');
                $description = normalizeAndValidateInput($_POST['description'] ?? '', 500, 'Açıklama');

                // Debug file upload
                error_log("=== FILE UPLOAD DEBUG START ===");
                error_log("File upload debug - FILES array: " . print_r($_FILES, true));
                error_log("File upload debug - POST array: " . print_r($_POST, true));
                error_log("File upload debug - REQUEST_METHOD: " . $_SERVER['REQUEST_METHOD']);
                error_log("File upload debug - CONTENT_TYPE: " . ($_SERVER['CONTENT_TYPE'] ?? 'Not set'));

                if (isset($_FILES['document_file'])) {
                    error_log("document_file details:");
                    error_log("- name: " . ($_FILES['document_file']['name'] ?? 'Not set'));
                    error_log("- type: " . ($_FILES['document_file']['type'] ?? 'Not set'));
                    error_log("- tmp_name: " . ($_FILES['document_file']['tmp_name'] ?? 'Not set'));
                    error_log("- error: " . ($_FILES['document_file']['error'] ?? 'Not set'));
                    error_log("- size: " . ($_FILES['document_file']['size'] ?? 'Not set'));
                } else {
                    error_log("document_file is NOT set in FILES array!");
                }
                error_log("=== FILE UPLOAD DEBUG END ===");

                if (!isset($_FILES['document_file'])) {
                    throw new Exception('Dosya yükleme hatası: Dosya seçilmedi. Lütfen dosya seçtiğinizden emin olun.');
                }

                $upload_error = $_FILES['document_file']['error'];
                if ($upload_error !== UPLOAD_ERR_OK) {
                    $error_messages = [
                        UPLOAD_ERR_INI_SIZE => 'Dosya boyutu PHP ayarlarındaki maksimum değeri aşıyor.',
                        UPLOAD_ERR_FORM_SIZE => 'Dosya boyutu form limitini aşıyor.',
                        UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi.',
                        UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
                        UPLOAD_ERR_NO_TMP_DIR => 'Geçici dizin bulunamadı.',
                        UPLOAD_ERR_CANT_WRITE => 'Dosya diske yazılamadı.',
                        UPLOAD_ERR_EXTENSION => 'PHP uzantısı dosyayı durdurdu.'
                    ];
                    $error_message = isset($error_messages[$upload_error]) ? $error_messages[$upload_error] : 'Bilinmeyen dosya yükleme hatası.';
                    throw new Exception('Dosya yükleme hatası: ' . $error_message);
                }

                $file = $_FILES['document_file'];
                $allowed_types = ['application/pdf'];
                $max_size = 10 * 1024 * 1024; // 10MB

                if (!in_array($file['type'], $allowed_types)) {
                    throw new Exception('Sadece PDF dosyaları kabul edilir.');
                }

                if ($file['size'] > $max_size) {
                    throw new Exception('Dosya boyutu 10MB\'dan büyük olamaz.');
                }

                // Define upload paths
                $upload_base_dir = realpath(__DIR__ . '/../uploads/') ?: __DIR__ . '/../uploads/';
                $upload_company_docs_dir = $upload_base_dir . DIRECTORY_SEPARATOR . 'company_docs' . DIRECTORY_SEPARATOR;

                // Ensure paths end with directory separator
                $upload_base_dir = rtrim($upload_base_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                $upload_company_docs_dir = rtrim($upload_company_docs_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

                // Verify uploads directory exists and is writable
                if (!is_dir($upload_base_dir)) {
                    if (!mkdir($upload_base_dir, 0755, true)) {
                        throw new Exception('Ana yükleme dizini oluşturulamadı. Lütfen sistem yöneticisi ile iletişime geçin.');
                    }
                }
                if (!is_writable($upload_base_dir)) {
                    throw new Exception('Ana yükleme dizini yazılabilir değil. Lütfen sistem yöneticisi ile iletişime geçin.');
                }
                if (!is_dir($upload_company_docs_dir)) {
                    if (!mkdir($upload_company_docs_dir, 0755, true)) {
                        throw new Exception('Şirket belgeleri dizini oluşturulamadı.');
                    }
                }

                // Generate unique filename with proper extension
                $original_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                // Ensure it's always .pdf regardless of original extension
                $file_extension = 'pdf';
                $unique_filename = uniqid('company_doc_') . '.' . $file_extension;

                // Define paths
                $relative_file_path = 'uploads/company_docs/' . $unique_filename;
                $absolute_file_path = $upload_company_docs_dir . $unique_filename;

                // Verify the target directory is writable
                if (!is_writable($upload_company_docs_dir)) {
                    throw new Exception('Yükleme dizini yazılabilir değil. Lütfen sistem yöneticisi ile iletişime geçin.');
                }

                // Move uploaded file to final destination
                if (!move_uploaded_file($file['tmp_name'], $absolute_file_path)) {
                    $upload_error = error_get_last();
                    error_log("File upload failed: " . ($upload_error ? $upload_error['message'] : 'Unknown error'));
                    throw new Exception('Dosya yüklenirken hata oluştu. Lütfen tekrar deneyin.');
                }

                // Verify file was uploaded successfully
                if (!file_exists($absolute_file_path)) {
                    throw new Exception('Dosya yükleme doğrulaması başarısız oldu.');
                }

                // Log successful upload with additional details
                error_log("PDF uploaded successfully: {$absolute_file_path}, Size: {$file['size']} bytes, Company: {$company_id}, Type: {$document_type}, User: {$employee_id}");

                // Insert document record with proper paths
                $stmt = $pdo->prepare("
                    INSERT INTO company_documents
                    (company_id, document_type, document_name, file_name, file_path, file_size, mime_type, description, uploaded_by, upload_date)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $company_id,
                    $document_type,
                    $document_name,
                    $unique_filename,
                    $relative_file_path,
                    $file['size'],
                    $file['type'],
                    $description,
                    $employee_id
                ]);

                $message = 'Belge başarıyla yüklendi.';
                $message_type = 'success';

                // Log form action for document upload
                try {
                    $documentData = [
                        'company_id' => $company_id,
                        'document_type' => $document_type,
                        'document_name' => $document_name,
                        'file_name' => $unique_filename,
                        'file_path' => $relative_file_path,
                        'file_size' => $file['size'],
                        'mime_type' => $file['type'],
                        'description' => $description,
                        'uploaded_by' => $employee_id
                    ];

                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'company_id' => $company_id,
                        'document_name' => $document_name
                    ];

                    $formLogger->logCreate(
                        'company_profile',
                        'company_documents',
                        $pdo->lastInsertId(),
                        $documentData,
                        $additionalData
                    );
                } catch (Exception $e) {
                    error_log("Company document upload logging failed: " . $e->getMessage());
                }

            } elseif ($post_action === 'update_document' && $canManageDocuments && isset($_POST['document_id'])) {
                $document_id = (int)$_POST['document_id'];
                $document_name = normalizeAndValidateInput($_POST['document_name'] ?? '', 100, 'Belge Adı');
                $description = normalizeAndValidateInput($_POST['description'] ?? '', 500, 'Açıklama');

                // Get existing document info for logging
                $stmt = $pdo->prepare("SELECT * FROM company_documents WHERE document_id = ? AND company_id = ?");
                $stmt->execute([$document_id, $company_id]);
                $oldDocumentData = $stmt->fetch();
                $existing_document = $oldDocumentData;

                if (!$existing_document) {
                    throw new Exception('Belge bulunamadı.');
                }

                // Handle file replacement if new file is uploaded
                $file_updated = false;
                if (isset($_FILES['replace_file']) && $_FILES['replace_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                    if ($_FILES['replace_file']['error'] !== UPLOAD_ERR_OK) {
                        $upload_error = $_FILES['replace_file']['error'];
                        $error_messages = [
                            UPLOAD_ERR_INI_SIZE => 'Dosya boyutu PHP ayarlarındaki maksimum değeri aşıyor.',
                            UPLOAD_ERR_FORM_SIZE => 'Dosya boyutu form limitini aşıyor.',
                            UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi.',
                            UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
                            UPLOAD_ERR_NO_TMP_DIR => 'Geçici dizin bulunamadı.',
                            UPLOAD_ERR_CANT_WRITE => 'Dosya diske yazılamadı.',
                            UPLOAD_ERR_EXTENSION => 'PHP uzantısı dosyayı durdurdu.'
                        ];
                        $error_message = isset($error_messages[$upload_error]) ? $error_messages[$upload_error] : 'Bilinmeyen dosya yükleme hatası.';
                        throw new Exception('Dosya yükleme hatası: ' . $error_message);
                    }

                    $new_file = $_FILES['replace_file'];
                    $allowed_types = ['application/pdf'];
                    $max_size = 10 * 1024 * 1024; // 10MB

                    if (!in_array($new_file['type'], $allowed_types)) {
                        throw new Exception('Sadece PDF dosyaları kabul edilir.');
                    }

                    if ($new_file['size'] > $max_size) {
                        throw new Exception('Dosya boyutu 10MB\'dan büyük olamaz.');
                    }

                    // Delete old file
                    $old_file_path = __DIR__ . '/../' . $existing_document['file_path'];
                    if (file_exists($old_file_path)) {
                        unlink($old_file_path);
                    }

                    // Upload new file
                    $upload_company_docs_dir = realpath(__DIR__ . '/../uploads/') ?: __DIR__ . '/../uploads/';
                    $upload_company_docs_dir = rtrim($upload_company_docs_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'company_docs' . DIRECTORY_SEPARATOR;

                    // Verify uploads directory exists and is writable
                    if (!is_dir($upload_company_docs_dir)) {
                        if (!mkdir($upload_company_docs_dir, 0755, true)) {
                            throw new Exception('Şirket belgeleri dizini oluşturulamadı. Lütfen sistem yöneticisi ile iletişime geçin.');
                        }
                    }
                    if (!is_writable($upload_company_docs_dir)) {
                        throw new Exception('Şirket belgeleri dizini yazılabilir değil. Lütfen sistem yöneticisi ile iletişime geçin.');
                    }

                    $unique_filename = uniqid('company_doc_') . '.pdf';
                    $new_file_path = $upload_company_docs_dir . $unique_filename;

                    if (!move_uploaded_file($new_file['tmp_name'], $new_file_path)) {
                        throw new Exception('Yeni dosya yüklenirken hata oluştu.');
                    }

                    $file_updated = true;
                    $existing_document['file_name'] = $unique_filename;
                    $existing_document['file_path'] = 'uploads/company_docs/' . $unique_filename;
                    $existing_document['file_size'] = $new_file['size'];
                    $existing_document['mime_type'] = $new_file['type'];
                }

                // Update document information
                $stmt = $pdo->prepare("
                    UPDATE company_documents
                    SET document_name = ?, description = ?, file_name = ?, file_path = ?, file_size = ?, mime_type = ?
                    WHERE document_id = ?
                ");
                $stmt->execute([
                    $document_name ?: $existing_document['document_name'],
                    $description,
                    $existing_document['file_name'],
                    $existing_document['file_path'],
                    $existing_document['file_size'],
                    $existing_document['mime_type'],
                    $document_id
                ]);

                $message = $file_updated ? 'Belge başarıyla güncellendi ve değiştirildi.' : 'Belge bilgileri başarıyla güncellendi.';
                $message_type = 'success';

                // Log form action for document update
                try {
                    $newDocumentData = [
                        'document_name' => $document_name ?: $existing_document['document_name'],
                        'description' => $description,
                        'file_name' => $existing_document['file_name'],
                        'file_path' => $existing_document['file_path'],
                        'file_size' => $existing_document['file_size'],
                        'mime_type' => $existing_document['mime_type']
                    ];

                    $additionalData = [
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                        'session_id' => session_id(),
                        'company_id' => $company_id,
                        'document_id' => $document_id,
                        'document_name' => $document_name ?: $existing_document['document_name'],
                        'file_updated' => $file_updated
                    ];

                    $formLogger->logUpdate(
                        'company_profile',
                        'company_documents',
                        $document_id,
                        $oldDocumentData,
                        $newDocumentData,
                        $additionalData
                    );
                } catch (Exception $e) {
                    error_log("Company document update logging failed: " . $e->getMessage());
                }

                error_log("Document updated - ID: {$document_id}, User: {$employee_id}, FileUpdated: " . ($file_updated ? 'Yes' : 'No'));

            } elseif ($post_action === 'delete_document' && $canManageDocuments && isset($_POST['document_id'])) {
                $document_id = (int)$_POST['document_id'];

                // Get document info before deletion for logging
                $stmt = $pdo->prepare("SELECT * FROM company_documents WHERE document_id = ?");
                $stmt->execute([$document_id]);
                $oldDocumentData = $stmt->fetch();
                $document = $oldDocumentData;

                if ($document) {
                    // Construct absolute path for file deletion
                    $full_path = __DIR__ . '/../' . $document['file_path'];

                    // Validate path is within uploads directory for security
                    $real_path = realpath($full_path);
                    $uploads_dir = realpath(__DIR__ . '/../uploads/');

                    if ($real_path && strpos($real_path, $uploads_dir) === 0) {
                        // Delete physical file if it exists
                        if (file_exists($full_path)) {
                            if (unlink($full_path)) {
                                error_log("Document file deleted successfully: {$full_path}");
                            } else {
                                error_log("Failed to delete document file: {$full_path}");
                            }
                        } else {
                            error_log("Document file not found for deletion: {$full_path}");
                        }
                    } else {
                        error_log("Security violation: Attempted to delete file outside uploads directory: {$full_path}");
                    }

                    // Delete database record
                    $stmt = $pdo->prepare("DELETE FROM company_documents WHERE document_id = ?");
                    $stmt->execute([$document_id]);

                    $message = 'Belge başarıyla silindi.';
                    $message_type = 'success';

                    // Log form action for document deletion
                    try {
                        $additionalData = [
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                            'session_id' => session_id(),
                            'company_id' => $company_id,
                            'document_id' => $document_id,
                            'document_name' => $oldDocumentData['document_name'],
                            'file_deleted' => file_exists($full_path) ? 'no' : 'yes' // File was already deleted above
                        ];

                        $formLogger->logDelete(
                            'company_profile',
                            'company_documents',
                            $document_id,
                            $oldDocumentData,
                            $additionalData
                        );
                    } catch (Exception $e) {
                        error_log("Company document deletion logging failed: " . $e->getMessage());
                    }
                } else {
                    $message = 'Belge bulunamadı.';
                    $message_type = 'warning';
                }
            }
        }

    } catch (Exception $e) {
        error_log("Company profile admin action error: " . $e->getMessage());
        $message = 'İşlem sırasında hata oluştu: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Get company data
$companies = [];
$selected_company = null;
$company_documents = [];

try {
    $dbManager = DatabaseManager::getInstance();
    $pdo = $dbManager->getConnection('main');

    // Get all active companies with YUNUS ERP HR first
    $stmt = $pdo->query('SELECT * FROM company_profile WHERE is_active = 1 ORDER BY 
        CASE 
            WHEN company_name LIKE "%YUNUS ERP HR%" THEN 0 
            ELSE 1 
        END, 
        company_name');
    $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get existing custom document types for the current company
    $existing_document_types = [];
    if ($company_id > 0) {
        try {
            $stmt = $pdo->prepare('SELECT DISTINCT document_type FROM company_documents WHERE company_id = ? AND is_active = 1');
            $stmt->execute([$company_id]);
            $existing_types = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($existing_types as $type) {
                if (!in_array($type, ['signature_circular', 'articles_of_association', 'tax_certificate', 'other'])) {
                    $existing_document_types[$type] = ucwords(str_replace(['_', '-'], ' ', $type));
                }
            }
        } catch (Exception $e) {
            error_log("Error fetching existing document types: " . $e->getMessage());
        }
    }

    // If specific company requested, get it
    if ($company_id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM company_profile WHERE company_id = ? AND is_active = 1');
        $stmt->execute([$company_id]);
        $selected_company = $stmt->fetch(PDO::FETCH_ASSOC);
    } elseif (!empty($companies)) {
        // Default to first company
        $selected_company = $companies[0];
        $company_id = $selected_company['company_id'];
    }

    // Get documents for selected company
    if ($selected_company) {
        $stmt = $pdo->prepare('
            SELECT * FROM company_documents
            WHERE company_id = ? AND is_active = 1
            ORDER BY document_type, document_name
        ');
        $stmt->execute([$company_id]);
        $company_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (Exception $e) {
    error_log("Database error in company profile: " . $e->getMessage());
    $companies = [];
    $selected_company = null;
    $company_documents = [];
}

// Build the main content
ob_start();
?>
<div class="container-fluid">
    <!-- Message Display -->
    <?php if (!empty($message)): ?>
    <div class="row mb-3">
        <div class="col-12">
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                <i class="fa-solid fa-<?= $message_type === 'success' ? 'check-circle' : ($message_type === 'danger' ? 'exclamation-triangle' : 'info-circle') ?> me-2"></i>
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Edit Mode Indicator -->
    <?php if ($edit_mode): ?>
    <div class="row mb-3">
        <div class="col-12">
            <div class="alert alert-warning">
                <i class="fa-solid fa-edit me-2"></i>
                <strong>Düzenleme Modu:</strong> Şirket bilgilerini ve belgeleri düzenleyebilirsiniz.
                <a href="?company=<?= $company_id ?>" class="btn btn-sm btn-outline-secondary ms-2">
                    <i class="fa-solid fa-eye me-1"></i>Görüntüleme Moduna Geç
                </a>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <!-- Header Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1">
                        <i class="fa-solid fa-building text-primary me-2"></i>
                        Şirket Profilleri
                    </h2>
                    <p class="text-muted mb-0">example_company Grubu şirket bilgileri ve doküman erişimi</p>
                </div>
                <div class="text-end">
                    <span class="badge bg-primary fs-6 px-3 py-2">
                        <?= count($companies) ?> Şirket
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Company Selection -->
    <?php if (count($companies) > 1): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light">
                <div class="card-body">
                    <h5 class="card-title">
                        <i class="fa-solid fa-list text-primary me-2"></i>
                        Şirket Seçimi
                    </h5>
                    <div class="row">
                        <?php foreach ($companies as $company): ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 <?= $selected_company && $selected_company['company_id'] == $company['company_id'] ? 'border-primary' : '' ?>">
                                <div class="card-body">
                                    <h6 class="card-title">
                                        <i class="fa-solid fa-building text-primary me-2"></i>
                                        <?= htmlspecialchars($company['company_name']) ?>
                                    </h6>
                                    <p class="card-text small text-muted mb-3">
                                        <?= htmlspecialchars($company['short_name'] ?? $company['company_name']) ?>
                                    </p>
                                    <a href="?company=<?= $company['company_id'] ?>"
                                       class="btn btn-outline-primary btn-sm">
                                        <i class="fa-solid fa-eye me-1"></i>
                                        Görüntüle
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Company Details -->
    <?php if ($selected_company): ?>
    <div class="row">
        <div class="col-lg-8">
            <!-- Company Information Card -->
            <div class="card bg-light text-dark mb-4">
                <div class="card-header bg-primary text-light">
                    <h5 class="card-title mb-0">
                        <i class="fa-solid fa-info-circle me-2"></i>
                        <?= htmlspecialchars($selected_company['company_name']) ?> - Şirket Bilgileri
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($edit_mode && $canEditCompany): ?>
                        <!-- Company Edit Form -->
                        <form method="POST" enctype="multipart/form-data" class="mb-4">
                            <input type="hidden" name="action" value="update_company">
                            <input type="hidden" name="company_id" value="<?= $selected_company['company_id'] ?>">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Şirket Adı:</label>
                                        <input type="text" class="form-control" name="company_name" value="<?= htmlspecialchars($selected_company['company_name']) ?>" maxlength="100" required>
                                        <small class="text-muted">Maksimum 100 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Kısa Adı:</label>
                                        <input type="text" class="form-control" name="short_name" value="<?= htmlspecialchars($selected_company['short_name'] ?? '') ?>" maxlength="50">
                                        <small class="text-muted">Maksimum 50 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Ticaret Sicil No:</label>
                                        <input type="text" class="form-control" name="trade_registry_number" value="<?= htmlspecialchars($selected_company['trade_registry_number'] ?? '') ?>" maxlength="50">
                                        <small class="text-muted">Maksimum 50 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Vergi Numarası:</label>
                                        <input type="text" class="form-control" name="tax_number" value="<?= htmlspecialchars($selected_company['tax_number'] ?? '') ?>" maxlength="20">
                                        <small class="text-muted">Maksimum 20 karakter</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">MERSİS:</label>
                                        <input type="text" class="form-control" name="mersis_number" value="<?= htmlspecialchars($selected_company['mersis_number'] ?? '') ?>" maxlength="20">
                                        <small class="text-muted">Maksimum 20 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Vergi Dairesi:</label>
                                        <input type="text" class="form-control" name="tax_office" value="<?= htmlspecialchars($selected_company['tax_office'] ?? '') ?>" maxlength="100">
                                        <small class="text-muted">Maksimum 100 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Ticaret Odası:</label>
                                        <input type="text" class="form-control" name="chamber_of_commerce" value="<?= htmlspecialchars($selected_company['chamber_of_commerce'] ?? '') ?>" maxlength="100">
                                        <small class="text-muted">Maksimum 100 karakter</small>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Kayıtlı Adres:</label>
                                        <textarea class="form-control" name="registered_address" id="registered_address" rows="2" maxlength="500"><?= htmlspecialchars($selected_company['registered_address'] ?? '') ?></textarea>
                                        <small class="text-muted">Maksimum 500 karakter</small>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Kurucu ve Ortaklar:</label>
                                        <textarea class="form-control" name="founders_partners" rows="2" maxlength="500"><?= htmlspecialchars($selected_company['founders_partners'] ?? '') ?></textarea>
                                        <small class="text-muted">Maksimum 500 karakter</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">İmza Sirküleri:</label>
                                        <textarea class="form-control" name="signature_circular" rows="2" maxlength="500"><?= htmlspecialchars($selected_company['signature_circular'] ?? '') ?></textarea>
                                        <small class="text-muted">Maksimum 500 karakter</small>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Notlar:</label>
                                <textarea class="form-control" name="notes" rows="2" maxlength="1000"><?= htmlspecialchars($selected_company['notes'] ?? '') ?></textarea>
                                <small class="text-muted">Maksimum 1000 karakter</small>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-save me-1"></i>Kaydet
                                </button>
                                <a href="?company=<?= $company_id ?>" class="btn btn-secondary">
                                    <i class="fa-solid fa-times me-1"></i>İptal
                                </a>
                                <?php if ($companies > 1): ?>
                                <button type="button" class="btn btn-danger ms-auto" onclick="confirmDeleteCompany(<?= $selected_company['company_id'] ?>, '<?= htmlspecialchars($selected_company['company_name']) ?>')">
                                    <i class="fa-solid fa-trash me-1"></i>Şirketi Sil
                                </button>
                                <?php endif; ?>
                            </div>
                        </form>
                    <?php else: ?>
                        <!-- Company View Mode -->
                    <div class="row">
                        <div class="col-md-6">
                            <dl class="row">
                                <dt class="col-sm-5">Şirket Adı:</dt>
                                <dd class="col-sm-7 fw-medium"><?= htmlspecialchars($selected_company['company_name']) ?></dd>

                                <dt class="col-sm-5">Kısa Adı:</dt>
                                <dd class="col-sm-7"><?= htmlspecialchars($selected_company['short_name'] ?: '-') ?></dd>

                                <dt class="col-sm-5">Ticaret Sicil No:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['trade_registry_number']): ?>
                                        <code><?= htmlspecialchars($selected_company['trade_registry_number']) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>

                                <dt class="col-sm-5">Vergi Numarası:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['tax_number']): ?>
                                        <code><?= htmlspecialchars($selected_company['tax_number']) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>
                            </dl>
                        </div>
                        <div class="col-md-6">
                            <dl class="row">
                                <dt class="col-sm-5">MERSİS:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['mersis_number']): ?>
                                        <code><?= htmlspecialchars($selected_company['mersis_number']) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>

                                <dt class="col-sm-5">Vergi Dairesi:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['tax_office']): ?>
                                        <?= htmlspecialchars($selected_company['tax_office']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>

                                <dt class="col-sm-5">Ticaret Odası:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['chamber_of_commerce']): ?>
                                        <?= htmlspecialchars($selected_company['chamber_of_commerce']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>

                                <dt class="col-sm-5">Kayıtlı Adres:</dt>
                                <dd class="col-sm-7">
                                    <?php if ($selected_company['registered_address']): ?>
                                        <small class="text-muted">
                                            <?= nl2br(htmlspecialchars($selected_company['registered_address'])) ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </dd>
                            </dl>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Additional Information -->
                    <?php if ($selected_company['founders_partners'] || $selected_company['signature_circular'] || $selected_company['notes']): ?>
                    <hr>
                    <div class="row">
                        <?php if ($selected_company['founders_partners']): ?>
                        <div class="col-md-6">
                            <h6 class="text-primary mb-2">
                                <i class="fa-solid fa-users me-1"></i>
                                Kurucu ve Ortaklar
                            </h6>
                            <p class="small mb-0">
                                <?= nl2br(htmlspecialchars($selected_company['founders_partners'])) ?>
                            </p>
                        </div>
                        <?php endif; ?>

                        <?php if ($selected_company['signature_circular']): ?>
                        <div class="col-md-6">
                            <h6 class="text-primary mb-2">
                                <i class="fa-solid fa-signature me-1"></i>
                                İmza Sirküleri
                            </h6>
                            <p class="small mb-0">
                                <?= nl2br(htmlspecialchars($selected_company['signature_circular'])) ?>
                            </p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($selected_company['notes']): ?>
                    <hr>
                    <div class="row">
                        <div class="col-12">
                            <h6 class="text-primary mb-2">
                                <i class="fa-solid fa-sticky-note me-1"></i>
                                Notlar
                            </h6>
                            <p class="small mb-0">
                                <?= nl2br(htmlspecialchars($selected_company['notes'])) ?>
                            </p>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <!-- Company Documents Card -->
            <div class="card bg-light text-dark">
                <div class="card-header bg-primary text-light">
                    <div class="d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">
                        <i class="fa-solid fa-file-pdf me-2"></i>
                        Şirket Dokümanları
                    </h5>
                        <?php if ($edit_mode && $canManageDocuments): ?>
                        <small class="badge bg-warning text-dark">
                            <i class="fa-solid fa-shield-alt me-1"></i>
                            Yönetici Yetkileri Aktif
                        </small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($edit_mode && $canManageDocuments): ?>
                        <!-- Document Upload Form with Drag & Drop -->
                        <form method="POST" enctype="multipart/form-data" class="mb-4 border-bottom pb-4" id="upload-form" novalidate>
                            <input type="hidden" name="action" value="upload_document">
                            <input type="hidden" name="company_id" value="<?= $company_id ?>">
                            <h6 class="text-primary mb-3">
                                <i class="fa-solid fa-upload me-2"></i>
                                Yeni Belge Yükle
                            </h6>

                            <!-- File Input (Hidden) - Remove required to prevent browser validation conflicts -->
                            <input type="file" id="document-file-input" class="d-none" name="document_file" accept=".pdf">

                            <!-- Drag & Drop Zone -->
                            <div class="mb-3">
                                <label class="form-label">PDF Dosyası:</label>
                                <div id="drag-drop-zone" class="border border-primary border-dashed rounded p-4 text-center bg-light"
                                     style="cursor: pointer; transition: all 0.3s ease;">
                                    <i class="fa-solid fa-cloud-upload-alt fa-3x text-primary mb-3"></i>
                                    <p class="mb-2">
                                        <strong>PDF dosyasını buraya sürükleyin</strong><br>
                                        <small class="text-muted">veya tıklayarak dosya seçin</small>
                                    </p>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="document.getElementById('document-file-input').click()">
                                        <i class="fa-solid fa-folder-open me-1"></i>Dosya Seç
                                    </button>
                                </div>
                                <small class="text-muted">Maksimum 10MB, sadece PDF dosyaları</small>
                                <div id="file-info" class="mt-2 d-none">
                                    <small class="text-success">
                                        <i class="fa-solid fa-check-circle me-1"></i>
                                        <span id="selected-file-name"></span>
                                        (<span id="selected-file-size"></span>)
                                    </small>
                                </div>

                                <!-- Hidden status indicator - Remove name to prevent validation issues -->
                                <input type="hidden" id="file-selection-status" value="none" disabled>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Belge Türü:</label>
                                        <div class="input-group">
                                            <select class="form-select" name="document_type" id="document-type-select" required>
                                                <option value="">Seçiniz veya yeni ekleyin...</option>
                                                <option value="signature_circular">İmza Sirküleri</option>
                                                <option value="articles_of_association">Ana Sözleşme</option>
                                                <option value="tax_certificate">Vergi Belgesi</option>
                                                <option value="other">Diğer</option>
                                                <?php foreach ($existing_document_types as $type_key => $type_label): ?>
                                                <option value="<?= htmlspecialchars($type_key) ?>" data-custom="true">
                                                    <?= htmlspecialchars($type_label) ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-outline-secondary" type="button" id="add-new-type-btn"
                                                    title="Yeni belge türü ekle">
                                                <i class="fa-solid fa-plus"></i>
                                            </button>
                                        </div>
                                        <!-- Hidden input for custom document type -->
                                        <input type="hidden" name="custom_document_type" id="custom-document-type" maxlength="50">
                                    </div>

                                    <!-- New Document Type Modal -->
                                    <div class="modal fade" id="newDocumentTypeModal" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Yeni Belge Türü Ekle</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label">Belge Türü Adı:</label>
                                                        <input type="text" class="form-control" id="new-document-type-name"
                                                               placeholder="Örn: Denetim Raporu" maxlength="50" required>
                                                        <small class="text-muted">Türkçe karakterler kullanabilirsiniz (Maksimum 50 karakter)</small>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">İngilizce Adı (Opsiyonel):</label>
                                                        <input type="text" class="form-control" id="new-document-type-english"
                                                               placeholder="Örn: Audit Report" maxlength="50">
                                                        <small class="text-muted">İngilizce sistem adı (boş bırakılabilir, Maksimum 50 karakter)</small>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                                    <button type="button" class="btn btn-primary" id="save-new-type-btn">
                                                        <i class="fa-solid fa-save me-1"></i>Kaydet
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Belge Adı:</label>
                                        <input type="text" class="form-control" name="document_name" id="document-name-input"
                                               placeholder="Örn: İmza Sirküleri 2024" maxlength="100" required>
                                        <small class="text-muted" id="auto-name-hint" style="display: none;">
                                            İpucu: Dosya adı otomatik olarak doldurulabilir
                                        </small>
                                        <small class="text-muted">Maksimum 100 karakter</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Açıklama:</label>
                                        <textarea class="form-control" name="description" id="document-description"
                                                  rows="4" maxlength="500" placeholder="Belge hakkında kısa açıklama"></textarea>
                                        <small class="text-muted">Maksimum 500 karakter</small>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-success" id="upload-btn" onclick="handleFormSubmission()">
                                    <i class="fa-solid fa-upload me-1"></i>Belge Yükle
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <!-- Edit Document Modal -->
                    <?php if ($edit_mode && $canManageDocuments): ?>
                    <div class="modal fade" id="editDocumentModal" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        <i class="fa-solid fa-edit me-2"></i>
                                        Belgeyi Düzenle
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="modal-body">
                                        <input type="hidden" name="action" value="update_document">
                                        <input type="hidden" name="document_id" id="edit-document-id">

                                        <div class="mb-3">
                                            <label class="form-label">Belge Adı:</label>
                                            <input type="text" class="form-control" name="document_name" id="edit-document-name" maxlength="100" required>
                                            <small class="text-muted">Maksimum 100 karakter</small>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Açıklama:</label>
                                            <textarea class="form-control" name="description" id="edit-document-description" rows="3" maxlength="500"></textarea>
                                            <small class="text-muted">Maksimum 500 karakter</small>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Yeni PDF Dosyası (Opsiyonel):</label>
                                            <input type="file" class="form-control" name="replace_file" accept=".pdf">
                                            <small class="text-muted">Mevcut dosyayı değiştirmek için yeni PDF yükleyin. Boş bırakırsanız sadece bilgiler güncellenir.</small>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                            <i class="fa-solid fa-times me-1"></i>İptal
                                        </button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fa-solid fa-save me-1"></i>Güncelle
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (empty($company_documents)): ?>
                        <div class="text-center py-4">
                            <i class="fa-solid fa-file-pdf fa-3x text-secondary mb-3"></i>
                            <p class="text-muted">Henüz doküman yüklenmemiş</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php
                            $document_types = [
                                'signature_circular' => ['icon' => 'fa-signature', 'label' => 'İmza Sirküleri'],
                                'articles_of_association' => ['icon' => 'fa-file-contract', 'label' => 'Ana Sözleşme'],
                                'tax_certificate' => ['icon' => 'fa-file-invoice-dollar', 'label' => 'Vergi Belgesi'],
                                'other' => ['icon' => 'fa-file-pdf', 'label' => 'Diğer']
                            ];

                            // Function to get document type info
                            function getDocumentTypeInfo($doc_type, $document_types) {
                                // Check if it's a predefined type
                                if (isset($document_types[$doc_type])) {
                                    return $document_types[$doc_type];
                                }

                                // For custom types, create a dynamic label
                                $custom_label = ucwords(str_replace(['_', '-'], ' ', $doc_type));
                                return [
                                    'icon' => 'fa-file-pdf',
                                    'label' => $custom_label
                                ];
                            }

                            foreach ($company_documents as $document):
                                $doc_type = $document['document_type'];
                                $type_info = getDocumentTypeInfo($doc_type, $document_types);
                            ?>
                            <div class="list-group-item px-0">
                                <div class="d-flex align-items-center">
                                    <div class="flex-shrink-0 me-3">
                                        <i class="fa-solid <?= $type_info['icon'] ?> text-primary fa-lg"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1">
                                            <a href="company_document_download.php?id=<?= $document['document_id'] ?>&company=<?= $company_id ?>"
                                               class="text-decoration-none text-primary"
                                               target="_blank"
                                               title="Dokümanı indir">
                                                <?= htmlspecialchars($document['document_name']) ?>
                                                <i class="fa-solid fa-external-link-alt ms-1 small"></i>
                                            </a>
                                        </h6>
                                        <small class="text-muted">
                                            <i class="fa-solid fa-tag me-1"></i>
                                            <?= $type_info['label'] ?>
                                            <?php if ($document['description']): ?>
                                                <br>
                                                <i class="fa-solid fa-info-circle me-1"></i>
                                                <?= htmlspecialchars($document['description']) ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                    <?php if ($edit_mode && $canManageDocuments): ?>
                                    <div class="flex-shrink-0">
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                    onclick="editDocument(<?= $document['document_id'] ?>, '<?= htmlspecialchars($document['document_name']) ?>', '<?= htmlspecialchars($document['description'] ?? '') ?>')"
                                                    title="Belgeyi düzenle">
                                                <i class="fa-solid fa-edit"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                    onclick="confirmDeleteDocument(<?= $document['document_id'] ?>, '<?= htmlspecialchars($document['document_name']) ?>')"
                                                    title="Belgeyi sil">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <!-- No companies found -->
    <div class="row">
        <div class="col-12">
            <div class="card bg-light text-dark">
                <div class="card-body text-center py-5">
                    <i class="fa-solid fa-building fa-4x text-secondary mb-3"></i>
                    <h3 class="text-secondary">Şirket bilgisi bulunamadı</h3>
                    <p class="text-muted">Henüz hiç şirket tanımlanmamış veya erişim izniniz bulunmuyor.</p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();

// Render the full page
render_full_page('Şirket Profilleri', $content, true, 'departman_list.php', true, $right_content, 'container', '', '');

// Add CSS for character counters and validation
?>
<style>
.character-counter {
    font-size: 0.75rem;
    display: block;
    margin-top: 0.25rem;
    font-weight: 500;
}

.was-validated .form-control:invalid {
    border-color: #dc3545;
}

.was-validated .form-control:valid {
    border-color: #198754;
}

.invalid-feedback {
    display: block;
    width: 100%;
    margin-top: 0.25rem;
    font-size: 0.875rem;
    color: #dc3545;
}

.form-control.is-invalid {
    border-color: #dc3545;
    padding-right: calc(1.5em + 0.75rem);
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath d='m5.8 4.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right calc(0.375em + 0.1875rem) center;
    background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
}

.form-control.is-valid {
    border-color: #198754;
    padding-right: calc(1.5em + 0.75rem);
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%23198754' d='m2.3 6.73 3.14-3.14c.4-.4 1.04-.4 1.44 0 .4.4.4 1.04 0 1.44L3.44 8.44c-.2.2-.5.2-.7 0L.7 5.88c-.4-.4-.4-1.04 0-1.44.4-.4 1.04-.4 1.44 0z'/%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right calc(0.375em + 0.1875rem) center;
    background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Character counter and validation functionality
    function initializeCharacterCounters() {
        // Company form fields
        const companyFields = [
            { id: 'company_name', max: 100 },
            { id: 'short_name', max: 50 },
            { id: 'trade_registry_number', max: 50 },
            { id: 'tax_number', max: 20 },
            { id: 'mersis_number', max: 20 },
            { id: 'tax_office', max: 100 },
            { id: 'chamber_of_commerce', max: 100 },
            { id: 'registered_address', max: 500 },
            { id: 'founders_partners', max: 500 },
            { id: 'signature_circular', max: 500 },
            { id: 'notes', max: 1000 }
        ];

        // Document form fields
        const documentFields = [
            { id: 'document-name-input', max: 100 },
            { id: 'document-description', max: 500 },
            { id: 'edit-document-name', max: 100 },
            { id: 'edit-document-description', max: 500 },
            { id: 'new-document-type-name', max: 50 },
            { id: 'new-document-type-english', max: 50 }
        ];

        // Initialize character counters for all fields
        [...companyFields, ...documentFields].forEach(field => {
            const element = document.getElementById(field.id);
            if (element) {
                // Create counter element
                const counter = document.createElement('small');
                counter.className = 'text-muted character-counter';
                counter.id = field.id + '-counter';
                counter.textContent = `0 / ${field.max} karakter`;

                // Insert counter after the input/textarea
                element.parentNode.insertBefore(counter, element.nextSibling);

                // Update counter on input
                element.addEventListener('input', function() {
                    updateCharacterCounter(this, field.max);
                    validateFieldLength(this, field.max);
                });

                // Initial count
                updateCharacterCounter(element, field.max);
            }
        });

        // Special handling for textarea fields
        document.querySelectorAll('textarea').forEach(textarea => {
            const maxLength = textarea.getAttribute('maxlength');
            if (maxLength) {
                textarea.addEventListener('input', function() {
                    // Prevent typing beyond max length
                    if (this.value.length > maxLength) {
                        this.value = this.value.substring(0, maxLength);
                    }
                });
            }
        });
    }

    function updateCharacterCounter(element, maxLength) {
        const counter = document.getElementById(element.id + '-counter');
        if (counter) {
            const currentLength = element.value.length;
            counter.textContent = `${currentLength} / ${maxLength} karakter`;

            // Color coding
            if (currentLength > maxLength * 0.9) {
                counter.className = 'text-danger character-counter';
            } else if (currentLength > maxLength * 0.8) {
                counter.className = 'text-warning character-counter';
            } else {
                counter.className = 'text-muted character-counter';
            }
        }
    }

    function validateFieldLength(element, maxLength) {
        const currentLength = element.value.length;

        // Remove existing validation classes
        element.classList.remove('is-invalid', 'is-valid');

        if (currentLength > maxLength) {
            element.classList.add('is-invalid');
            // Prevent further input
            element.value = element.value.substring(0, maxLength);
            updateCharacterCounter(element, maxLength);
        } else if (currentLength > 0) {
            element.classList.add('is-valid');
        }
    }

    // Enhanced form validation
    function enhanceFormValidation() {
        const forms = document.querySelectorAll('form');

        forms.forEach(form => {
            form.addEventListener('submit', function(e) {
                let isValid = true;
                const textInputs = form.querySelectorAll('input[type="text"], textarea');

                textInputs.forEach(input => {
                    const maxLength = input.getAttribute('maxlength');
                    if (maxLength && input.value.length > parseInt(maxLength)) {
                        isValid = false;
                        input.classList.add('is-invalid');

                        // Create or update error message
                        let errorMsg = input.parentNode.querySelector('.invalid-feedback');
                        if (!errorMsg) {
                            errorMsg = document.createElement('div');
                            errorMsg.className = 'invalid-feedback';
                            input.parentNode.appendChild(errorMsg);
                        }
                        errorMsg.textContent = `Bu alan maksimum ${maxLength} karakter olabilir.`;
                    }
                });

                if (!isValid) {
                    e.preventDefault();
                    alert('Lütfen form alanlarındaki karakter limitlerini kontrol edin.');
                }
            });
        });
    }

    // Initialize all enhancements
    initializeCharacterCounters();
    enhanceFormValidation();

    // Drag & Drop functionality
    const dragDropZone = document.getElementById('drag-drop-zone');
    const fileInput = document.getElementById('document-file-input');
    const fileInfo = document.getElementById('file-info');
    const selectedFileName = document.getElementById('selected-file-name');
    const selectedFileSize = document.getElementById('selected-file-size');
    const documentNameInput = document.getElementById('document-name-input');
    const autoNameHint = document.getElementById('auto-name-hint');

    if (dragDropZone && fileInput) {
        // Drag & Drop events
        dragDropZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            dragDropZone.classList.add('bg-primary', 'text-white');
            dragDropZone.classList.remove('bg-light');
        });

        dragDropZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            dragDropZone.classList.remove('bg-primary', 'text-white');
            dragDropZone.classList.add('bg-light');
        });

        dragDropZone.addEventListener('drop', function(e) {
            e.preventDefault();
            dragDropZone.classList.remove('bg-primary', 'text-white');
            dragDropZone.classList.add('bg-light');

            const files = e.dataTransfer.files;
            if (files.length > 0 && files[0].type === 'application/pdf') {
                fileInput.files = files;
                handleFileSelection(files[0]);
            } else {
                alert('Lütfen sadece PDF dosyası sürükleyin.');
            }
        });

        dragDropZone.addEventListener('click', function() {
            fileInput.click();
        });

        // File input change event
        fileInput.addEventListener('change', function() {
            console.log('=== FILE INPUT CHANGED ===');
            console.log('Files:', this.files);
            console.log('Files length:', this.files.length);
            console.log('Value:', this.value);

            if (this.files.length > 0) {
                console.log('✅ File selected, calling handleFileSelection');
                handleFileSelection(this.files[0]);
            } else {
                console.log('❌ File input cleared, calling clearFile');
                clearFile();
            }
        });

        // Monitor form for any changes that might affect file input
        const form = document.getElementById('upload-form');
        if (form) {
            // Prevent form reset that might clear file input
            form.addEventListener('reset', function(e) {
                console.log('Form reset prevented to maintain file selection');
                e.preventDefault();
                return false;
            });

            // Monitor for any changes that might affect file input
            form.addEventListener('input', function(e) {
                // Check if file is still selected when other fields change
                if (fileInput.files.length === 0 && document.getElementById('file-selection-status').value === 'selected') {
                    console.warn('File input was cleared unexpectedly');
                    clearFile();
                }
            });

            // Ensure file input maintains its state during form submission
            form.addEventListener('submit', function(e) {
                console.log('Form submit event triggered');
                // Let the custom handler manage the submission
                if (e.submitter && e.submitter.id === 'upload-btn') {
                    console.log('Custom submit handler will manage this');
                    e.preventDefault();
                    return false;
                }
            });
        }
    }

    function handleFileSelection(file) {
        if (file.type !== 'application/pdf') {
            alert('Lütfen sadece PDF dosyası seçin.');
            return;
        }

        if (file.size > 10 * 1024 * 1024) { // 10MB
            alert('Dosya boyutu 10MB\'dan büyük olamaz.');
            return;
        }

        // Display file information
        selectedFileName.textContent = file.name;
        selectedFileSize.textContent = formatFileSize(file.size);
        fileInfo.classList.remove('d-none');

        // Update status indicator
        const statusIndicator = document.getElementById('file-selection-status');
        if (statusIndicator) {
            statusIndicator.value = 'selected';
            console.log('Status indicator updated to: selected');
        }

        // Verify file input has the file
        console.log('File input files after setting:', fileInput.files);
        console.log('File input files length:', fileInput.files.length);

        // Auto-populate document name from file name (without extension)
        const baseName = file.name.replace(/\.pdf$/i, '');
        if (!documentNameInput.value || documentNameInput.value.trim() === '') {
            documentNameInput.value = baseName;
            autoNameHint.style.display = 'block';
        } else {
            autoNameHint.style.display = 'none';
        }

        // Update drag-drop zone appearance (file input is outside, so no need to preserve)
        dragDropZone.innerHTML = `
            <i class="fa-solid fa-file-pdf fa-3x text-success mb-3"></i>
            <p class="mb-2">
                <strong>Dosya Seçildi:</strong><br>
                ${file.name}<br>
                <small class="text-muted">${formatFileSize(file.size)}</small>
            </p>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="document.getElementById('document-file-input').click()">
                    <i class="fa-solid fa-folder-open me-1"></i>Değiştir
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearFile()">
                    <i class="fa-solid fa-times me-1"></i>Temizle
                </button>
            </div>
        `;

        // Add a persistent indicator
        dragDropZone.classList.add('border-success');
        dragDropZone.classList.remove('border-primary');

        console.log('File input files after update:', fileInput.files);
    }

    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    // Clear file function
    window.clearFile = function() {
        console.log('=== CLEARING FILE SELECTION ===');

        fileInput.value = '';
        fileInfo.classList.add('d-none');
        documentNameInput.value = '';
        autoNameHint.style.display = 'none';

        // Reset status indicator
        const statusIndicator = document.getElementById('file-selection-status');
        if (statusIndicator) {
            statusIndicator.value = 'none';
            console.log('Status indicator reset to: none');
        }

        console.log('File input cleared, files length:', fileInput.files.length);

        // Reset drag-drop zone styling
        dragDropZone.classList.remove('border-success');
        dragDropZone.classList.add('border-primary');

        // Reset drag-drop zone content (file input is outside now, so no need to preserve it)
        dragDropZone.innerHTML = `
            <i class="fa-solid fa-cloud-upload-alt fa-3x text-primary mb-3"></i>
            <p class="mb-2">
                <strong>PDF dosyasını buraya sürükleyin</strong><br>
                <small class="text-muted">veya tıklayarak dosya seçin</small>
            </p>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="document.getElementById('document-file-input').click()">
                <i class="fa-solid fa-folder-open me-1"></i>Dosya Seç
            </button>
        `;
    };

    // Document type management
    const addNewTypeBtn = document.getElementById('add-new-type-btn');
    const newDocumentTypeModal = new bootstrap.Modal(document.getElementById('newDocumentTypeModal'));
    const saveNewTypeBtn = document.getElementById('save-new-type-btn');
    const documentTypeSelect = document.getElementById('document-type-select');
    const customDocumentTypeInput = document.getElementById('custom-document-type');

    if (addNewTypeBtn) {
        addNewTypeBtn.addEventListener('click', function() {
            newDocumentTypeModal.show();
        });
    }

    if (saveNewTypeBtn) {
        saveNewTypeBtn.addEventListener('click', function() {
            const turkishName = document.getElementById('new-document-type-name').value.trim();
            const englishName = document.getElementById('new-document-type-english').value.trim();

            if (!turkishName) {
                alert('Lütfen belge türü adını girin.');
                return;
            }

            // Create a system-friendly name from Turkish or English name
            const systemName = englishName || turkishName.toLowerCase()
                .replace(/ğ/g, 'g')
                .replace(/ü/g, 'u')
                .replace(/ş/g, 's')
                .replace(/ı/g, 'i')
                .replace(/ö/g, 'o')
                .replace(/ç/g, 'c')
                .replace(/[^a-z0-9]/g, '_')
                .replace(/_+/g, '_')
                .replace(/^_|_$/g, '');

            // Check if this type already exists
            let alreadyExists = false;
            Array.from(documentTypeSelect.options).forEach(option => {
                if (option.value === systemName) {
                    alreadyExists = true;
                }
            });

            if (alreadyExists) {
                alert('Bu belge türü zaten mevcut.');
                return;
            }

            // Add new option to select
            const newOption = document.createElement('option');
            newOption.value = systemName;
            newOption.textContent = turkishName;
            newOption.setAttribute('data-custom', 'true');
            documentTypeSelect.appendChild(newOption);

            // Select the new option
            documentTypeSelect.value = systemName;
            customDocumentTypeInput.value = systemName;

            // Close modal and reset form
            newDocumentTypeModal.hide();
            document.getElementById('new-document-type-name').value = '';
            document.getElementById('new-document-type-english').value = '';

            // Show success message
            alert(`"${turkishName}" belge türü başarıyla eklendi.`);
        });
    }

    // Handle document type selection
    if (documentTypeSelect) {
        documentTypeSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const isCustom = selectedOption.getAttribute('data-custom') === 'true';

            if (isCustom) {
                customDocumentTypeInput.value = this.value;
            } else {
                customDocumentTypeInput.value = '';
            }
        });
    }

    // Document name auto-fill from file name
    if (documentNameInput) {
        documentNameInput.addEventListener('input', function() {
            if (fileInput.files.length > 0) {
                const fileName = fileInput.files[0].name.replace(/\.pdf$/i, '');
                if (this.value === fileName) {
                    autoNameHint.style.display = 'block';
                } else {
                    autoNameHint.style.display = 'none';
                }
            }
        });
    }

    // Confirmations
    window.confirmDeleteCompany = function(companyId, companyName) {
        if (confirm(`"${companyName}" şirketini silmek istediğinizden emin misiniz?\n\nBu işlem geri alınamaz ve şirketin tüm belgeleri de silinecektir.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete_company">
                <input type="hidden" name="company_id" value="${companyId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    };

    // Handle form submission with custom validation
    window.handleFormSubmission = function() {
        console.log('=== FORM SUBMISSION HANDLER STARTED ===');

        // Run validation first
        if (!validateUploadForm()) {
            console.log('❌ Validation failed, not submitting form');
            return false;
        }

        console.log('✅ Validation passed, submitting form');

        // Get the form and submit it
        const form = document.getElementById('upload-form');
        if (form) {
            // Ensure file input still has the file before submission
            const fileInput = document.getElementById('document-file-input');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                alert('Dosya seçimi kayboldu. Lütfen dosyayı tekrar seçin.');
                return false;
            }

            console.log('Submitting form with file:', fileInput.files[0]);
            form.submit();
        } else {
            console.error('Upload form not found');
            alert('Form bulunamadı. Lütfen sayfayı yenileyin.');
        }
    };

    // Validate upload form before submission
    window.validateUploadForm = function() {
        console.log('=== FORM VALIDATION STARTED ===');

        const fileInput = document.getElementById('document-file-input');
        const documentTypeSelect = document.getElementById('document-type-select');
        const documentNameInput = document.getElementById('document-name-input');

        console.log('File input element:', fileInput);
        console.log('File input exists:', !!fileInput);

        if (fileInput) {
            console.log('File input value:', fileInput.value);
            console.log('File input files:', fileInput.files);
            console.log('File input files length:', fileInput.files ? fileInput.files.length : 'undefined');
            console.log('File input type:', fileInput.type);
            console.log('File input name:', fileInput.name);
            console.log('File input id:', fileInput.id);
        }

        // Check status indicator first
        const statusIndicator = document.getElementById('file-selection-status');
        console.log('Status indicator element:', statusIndicator);
        console.log('Status indicator value:', statusIndicator ? statusIndicator.value : 'Not found');

        // Simplified validation - just check if file input has files
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            console.log('❌ NO FILE DETECTED - File input is empty');
            console.log('File input element:', fileInput);
            console.log('File input files:', fileInput ? fileInput.files : 'N/A');
            console.log('File input files length:', fileInput && fileInput.files ? fileInput.files.length : 'N/A');

            alert('Lütfen bir PDF dosyası seçin.');
            // Try to trigger file selection
            if (fileInput) {
                console.log('Triggering file input click');
                fileInput.click();
            }
            return false;
        }

        console.log('✅ FILE DETECTED - Files:', fileInput.files);
        console.log('File count:', fileInput.files.length);
        console.log('First file:', fileInput.files[0]);

        console.log('✅ FILE DETECTED - Continuing validation');

        // Check file type
        const file = fileInput.files[0];
        console.log('Selected file:', file);
        console.log('File type:', file.type);
        console.log('File size:', file.size);

        if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
            alert('Lütfen sadece PDF dosyası seçin.');
            fileInput.focus();
            return false;
        }

        // Check file size (10MB)
        if (file.size > 10 * 1024 * 1024) {
            alert('Dosya boyutu 10MB\'dan büyük olamaz.');
            fileInput.focus();
            return false;
        }

        // Check if document type is selected
        if (!documentTypeSelect || !documentTypeSelect.value) {
            alert('Lütfen belge türünü seçin.');
            documentTypeSelect.focus();
            return false;
        }

        // Check if document name is provided
        if (!documentNameInput || !documentNameInput.value.trim()) {
            alert('Lütfen belge adını girin.');
            documentNameInput.focus();
            return false;
        }

        // All validations passed
        console.log('✅ All validations passed');

        // Confirm upload
        const confirmed = confirm('Belgeyi yüklemek istediğinizden emin misiniz?\n\nDosya: ' + file.name + '\nBoyut: ' + (file.size / 1024 / 1024).toFixed(2) + ' MB');
        console.log('User confirmation:', confirmed ? 'Yes' : 'No');

        return confirmed;
    };

    // Edit document function
    window.editDocument = function(documentId, documentName, description) {
        document.getElementById('edit-document-id').value = documentId;
        document.getElementById('edit-document-name').value = documentName;
        document.getElementById('edit-document-description').value = description || '';

        const editModal = new bootstrap.Modal(document.getElementById('editDocumentModal'));
        editModal.show();
    };

    window.confirmDeleteDocument = function(documentId, documentName) {
        if (confirm(`"${documentName}" belgesini silmek istediğinizden emin misiniz?\n\nBu işlem geri alınamaz ve dosya kalıcı olarak silinecektir.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete_document">
                <input type="hidden" name="document_id" value="${documentId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    };
});
</script>
<?php
?>
