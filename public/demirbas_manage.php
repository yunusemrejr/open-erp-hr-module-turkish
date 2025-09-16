<?php
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/formVersionLogger.php';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/footer.php';

$config = Config::getInstance();

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

session_start();

// Permissions
$permissions = $_SESSION['permissions'] ?? [];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$can_update_department = $hasAdmin || in_array('edit_any_department_hr', $permissions ?? []);
$hasRestrictedDemirbexample_companyermission = in_array('can_add_a_new_demirbas_but_not_edit_or_delete_other_demirbas_if_not_created_by_same_user_hr', $permissions ?? []);

// Check if user has any demirbas access (prioritize higher permissions)
$hasAnyDemirbasAccess = $can_update_department || $hasRestrictedDemirbexample_companyermission;
if (!$hasAnyDemirbasAccess) {
  http_response_code(403);
  echo "<h1>Erişim Reddedildi</h1><p>Demirbaş yönetimi izniniz yok.</p>";
  exit;
}

// Get current user ID for ownership checks
$currentUserId = $_SESSION['kullanici_id'] ?? 0;

// DB
$dbManager = DatabaseManager::getInstance();
$pdo = $dbManager->getConnection('main');

// Load departments for dropdown
$departments = [];
try {
  $dept_query = $pdo->query("SELECT departmanid, ad, departman_kodu FROM departman ORDER BY ad ASC");
  $departments = $dept_query->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
  error_log('Department load error: ' . $e->getMessage());
}

// Input normalization and validation functions
function normalizeTextInput($input, $maxLength, $allowEmpty = true) {
  $input = trim($input);

  // Remove excessive whitespace
  $input = preg_replace('/\s+/', ' ', $input);

  // Apply length limit
  if (strlen($input) > $maxLength) {
    $input = substr($input, 0, $maxLength);
  }

  // Return empty string if input is empty and not allowed
  if (!$allowEmpty && empty($input)) {
    return '';
  }

  return $input;
}

function sanitizeSearchInput($input) {
  return normalizeTextInput($input, 100, true);
}

// Handle CRUD (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  try {
    if ($action === 'create' || $action === 'update') {
      // Apply standardized normalization with appropriate limits
      $ad = normalizeTextInput($_POST['ad'] ?? '', 255, false); // Required field
      $marka = normalizeTextInput($_POST['marka'] ?? '', 100, true);
      $model = normalizeTextInput($_POST['model'] ?? '', 100, true);
      $seri_no = normalizeTextInput($_POST['seri_no'] ?? '', 50, true);
      $alis_tarihi = trim($_POST['alis_tarihi'] ?? '');
      $durum = trim($_POST['durum'] ?? '');
      $departmanid = trim($_POST['departmanid'] ?? '');
      $notes = normalizeTextInput($_POST['freeentry_notes'] ?? '', 1000, true);
      
      // Store department info in freeentry
      $freeentry_data = [
        'notes' => mb_substr(strip_tags($notes), 0, 1000),
        'departmanid' => $departmanid ?: null,
        'department_name' => null
      ];
      
      // Get department name if department is selected
      if ($departmanid) {
        try {
          $dept_stmt = $pdo->prepare("SELECT ad FROM departman WHERE departmanid = ?");
          $dept_stmt->execute([$departmanid]);
          $dept_result = $dept_stmt->fetch(PDO::FETCH_ASSOC);
          if ($dept_result) {
            $freeentry_data['department_name'] = $dept_result['ad'];
          }
        } catch (Exception $e) {
          error_log('Department name fetch error: ' . $e->getMessage());
        }
      }
      
      $freeentry = json_encode($freeentry_data, JSON_UNESCAPED_UNICODE);

      if ($action === 'create') {
        // Check if user can create demirbas (prioritize higher permissions)
        if (!$hasAnyDemirbasAccess) {
          http_response_code(403);
          echo "<h1>Erişim Reddedildi</h1><p>Demirbaş oluşturma izniniz yok.</p>";
          exit;
        }
        
        $stmt = $pdo->prepare("INSERT INTO demirbas (ad, marka, model, seri_no, alis_tarihi, durum, freeentry, created_by) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$ad, $marka, $model, $seri_no, $alis_tarihi ?: null, $durum, $freeentry, $currentUserId]);

        $demirbasId = $pdo->lastInsertId();

        // Log form action for demirbas creation
        try {
          $newDemirbasData = [
            'ad' => $ad,
            'marka' => $marka,
            'model' => $model,
            'seri_no' => $seri_no,
            'alis_tarihi' => $alis_tarihi ?: null,
            'durum' => $durum,
            'freeentry' => $freeentry
          ];

          $additionalData = [
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'session_id' => session_id(),
            'demirbas_name' => $ad
          ];

          $formLogger->logCreate(
            'demirbas_manage',
            'demirbas',
            $demirbasId,
            $newDemirbasData,
            $additionalData
          );
        } catch (Exception $e) {
          error_log("Demirbaş creation logging failed: " . $e->getMessage());
        }
      } else { // update
        $id = (int)($_POST['demirbasid'] ?? 0);

        // Security check: verify user can modify this demirbas
        if (!$can_update_department) {
          // Only check ownership if user has restricted permission and no higher permissions
          if ($hasRestrictedDemirbexample_companyermission) {
            $ownershipStmt = $pdo->prepare("SELECT created_by FROM demirbas WHERE demirbasid = ?");
            $ownershipStmt->execute([$id]);
            $ownership = $ownershipStmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$ownership || (int)$ownership['created_by'] !== $currentUserId) {
              http_response_code(403);
              echo "<h1>Erişim Reddedildi</h1><p>Bu demirbaşı düzenleme izniniz yok.</p>";
              exit;
            }
          } else {
            http_response_code(403);
            echo "<h1>Erişim Reddedildi</h1><p>Demirbaş düzenleme izniniz yok.</p>";
            exit;
          }
        }

        // Capture old demirbas data for logging
        $oldStmt = $pdo->prepare("SELECT * FROM demirbas WHERE demirbasid = ? LIMIT 1");
        $oldStmt->execute([$id]);
        $oldDemirbasData = $oldStmt->fetch(PDO::FETCH_ASSOC);

        // First, check if there are multiple records with this ID
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM demirbas WHERE demirbasid = ?");
        $check_stmt->execute([$id]);
        $count_result = $check_stmt->fetch(PDO::FETCH_ASSOC);
        $record_count = $count_result['count'] ?? 0;

        if ($record_count > 1) {
          error_log("WARNING: Multiple demirbaş records found with ID $id (count: $record_count). This may cause data corruption.");
        }

        // Use a more specific WHERE clause to ensure we only update the intended record
        // We'll use a combination of ID and other unique fields to be safe
        $stmt = $pdo->prepare("UPDATE demirbas SET ad=?, marka=?, model=?, seri_no=?, alis_tarihi=?, durum=?, freeentry=? WHERE demirbasid=? AND ad=? AND marka=? AND model=? AND seri_no=?");

        // Get the original values to use in the WHERE clause
        $original_stmt = $pdo->prepare("SELECT ad, marka, model, seri_no FROM demirbas WHERE demirbasid = ? LIMIT 1");
        $original_stmt->execute([$id]);
        $original = $original_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($original) {
          $stmt->execute([
            $ad, $marka, $model, $seri_no, $alis_tarihi ?: null, $durum, $freeentry, 
            $id, 
            $original['ad'], $original['marka'], $original['model'], $original['seri_no']
          ]);
          
          $affected_rows = $stmt->rowCount();
          error_log("Updated demirbaş ID $id. Affected rows: $affected_rows");

          if ($affected_rows === 0) {
            error_log("ERROR: No rows were updated for demirbaş ID $id. This suggests a data mismatch.");
          } elseif ($affected_rows > 1) {
            error_log("ERROR: Multiple rows ($affected_rows) were updated for demirbaş ID $id. This indicates duplicate data.");
          }

          // Log form action for demirbas update
          try {
            $newDemirbasData = [
              'ad' => $ad,
              'marka' => $marka,
              'model' => $model,
              'seri_no' => $seri_no,
              'alis_tarihi' => $alis_tarihi ?: null,
              'durum' => $durum,
              'freeentry' => $freeentry
            ];

            $additionalData = [
              'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
              'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
              'session_id' => session_id(),
              'demirbas_id' => $id,
              'demirbas_name' => $ad,
              'affected_rows' => $affected_rows
            ];

            $formLogger->logUpdate(
              'demirbas_manage',
              'demirbas',
              $id,
              $oldDemirbasData,
              $newDemirbasData,
              $additionalData
            );
          } catch (Exception $e) {
            error_log("Demirbaş update logging failed: " . $e->getMessage());
          }
        } else {
          error_log("ERROR: Could not find original demirbaş record with ID $id for update");
        }
      }
    } elseif ($action === 'delete') {
      $id = (int)($_POST['demirbasid'] ?? 0);

      // Security check: verify user can delete this demirbas
      // Only users with full department permissions can delete (restricted users cannot delete)
      if (!$can_update_department) {
        http_response_code(403);
        echo "<h1>Erişim Reddedildi</h1><p>Demirbaş silme izniniz yok.</p>";
        exit;
      }

      // Capture old demirbas data for logging before deletion
      $oldStmt = $pdo->prepare("SELECT * FROM demirbas WHERE demirbasid = ? LIMIT 1");
      $oldStmt->execute([$id]);
      $oldDemirbasData = $oldStmt->fetch(PDO::FETCH_ASSOC);

      $pdo->prepare("DELETE FROM demirbas WHERE demirbasid=?")->execute([$id]);

      // Log form action for demirbas deletion
      try {
        $additionalData = [
          'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
          'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
          'session_id' => session_id(),
          'demirbas_id' => $id,
          'demirbas_name' => $oldDemirbasData['ad'] ?? 'Unknown'
        ];

        $formLogger->logDelete(
          'demirbas_manage',
          'demirbas',
          $id,
          $oldDemirbasData,
          $additionalData
        );
      } catch (Exception $e) {
        error_log("Demirbaş deletion logging failed: " . $e->getMessage());
      }
    }
  } catch (Exception $e) {
    error_log('Demirbaş CRUD error: ' . $e->getMessage());
  }
  header('Location: demirbas_manage.php');
  exit;
}

// Load list with optional filtering
$filter_departman = trim($_GET['filter_departman'] ?? '');
$filter_durum = trim($_GET['filter_durum'] ?? '');
$search_term = sanitizeSearchInput($_GET['search'] ?? '');

// First, let's check for duplicate demirbaş records
try {
  $duplicate_check = $pdo->query("SELECT demirbasid, ad, marka, model, COUNT(*) as count FROM demirbas GROUP BY demirbasid, ad, marka, model HAVING COUNT(*) > 1");
  $duplicates = $duplicate_check->fetchAll(PDO::FETCH_ASSOC);
  if (!empty($duplicates)) {
    error_log('Found duplicate demirbaş records: ' . json_encode($duplicates));
  }
  
  // Also check for duplicate IDs specifically
  $duplicate_id_check = $pdo->query("SELECT demirbasid, COUNT(*) as count FROM demirbas GROUP BY demirbasid HAVING COUNT(*) > 1");
  $duplicate_ids = $duplicate_id_check->fetchAll(PDO::FETCH_ASSOC);
  if (!empty($duplicate_ids)) {
    error_log('Found demirbaş records with duplicate IDs: ' . json_encode($duplicate_ids));
  }
} catch (Exception $e) {
  error_log('Duplicate check error: ' . $e->getMessage());
}

$demirbaslar = [];
try {
  $where_conditions = [];
  $params = [];
  
  if ($filter_departman) {
    $where_conditions[] = "JSON_EXTRACT(d.freeentry, '$.departmanid') = ?";
    $params[] = $filter_departman;
  }
  
  if ($filter_durum) {
    $where_conditions[] = "d.durum = ?";
    $params[] = $filter_durum;
  }
  
  if ($search_term) {
    $where_conditions[] = "(d.ad LIKE ? OR d.marka LIKE ? OR d.model LIKE ? OR d.seri_no LIKE ?)";
    $search_param = "%$search_term%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
  }
  
  $where_clause = $where_conditions ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
  $sql = "SELECT d.*, 
                 GROUP_CONCAT(
                   CASE 
                     WHEN z.iade_tarihi IS NULL AND z.personelid IS NOT NULL 
                     THEN CONCAT(p.ad, ' ', p.soyad)
                     ELSE NULL 
                   END 
                   SEPARATOR ', '
                 ) as current_users
          FROM demirbas d
          LEFT JOIN zimmet z ON d.demirbasid = z.demirbasid AND z.iade_tarihi IS NULL
          LEFT JOIN personel p ON z.personelid = p.personelid
          $where_clause 
          GROUP BY d.demirbasid, d.ad, d.marka, d.model, d.seri_no, d.alis_tarihi, d.durum, d.freeentry, d.created_by
          ORDER BY d.ad ASC";
  
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $demirbaslar = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  
} catch (Exception $e) {
  error_log('Demirbaş load error: ' . $e->getMessage());
}

ob_start();
?>
<div class="container-fluid">
  <!-- Filter Section -->
  <div class="card mb-4">
    <div class="card-header">
      <h3 class="mb-0">Filtreleme ve Arama</h3>
    </div>
    <div class="card-body">
      <form method="get" class="row g-3">
        <div class="col-md-3">
          <label for="filter_departman" class="form-label">Departman</label>
          <select name="filter_departman" id="filter_departman" class="form-select">
            <option value="">Tüm Departmanlar</option>
            <?php foreach ($departments as $dept): ?>
              <option value="<?= htmlspecialchars($dept['departmanid']) ?>" <?= $filter_departman == $dept['departmanid'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($dept['ad']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="col-md-3">
          <label for="filter_durum" class="form-label">Durum</label>
          <select name="filter_durum" id="filter_durum" class="form-select">
            <option value="">Tüm Durumlar</option>
            <option value="Aktif" <?= $filter_durum === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
            <option value="Pasif" <?= $filter_durum === 'Pasif' ? 'selected' : '' ?>>Pasif</option>
            <option value="Serviste" <?= $filter_durum === 'Serviste' ? 'selected' : '' ?>>Serviste</option>
          </select>
        </div>
        
        <div class="col-md-3">
          <label for="search" class="form-label">Arama</label>
          <input type="text" name="search" id="search" value="<?= htmlspecialchars($search_term) ?>" placeholder="Ad, marka, model, seri no..." maxlength="100" class="form-control">
          <div class="form-text text-muted">Maksimum 100 karakter</div>
        </div>
        
        <div class="col-md-3 d-flex align-items-end">
          <button type="submit" class="btn btn-primary me-2">
            <i class="fa-solid fa-search"></i> Filtrele
          </button>
          <a href="demirbas_manage.php" class="btn btn-secondary">
            <i class="fa-solid fa-times"></i> Temizle
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- Demirbas List -->
  <div class="card mb-4">
    <div class="card-header">
      <h3 class="mb-0">Demirbaş Listesi (<?= count($demirbaslar) ?> kayıt)</h3>
    </div>
    <div class="card-body">

      
      <div class="table-responsive">
        <table class="table table-striped table-hover">
          <thead>
            <tr>
              <th>ID</th>
              <th>Ad</th>
              <th>Marka</th>
              <th>Model</th>
              <th>Seri No</th>
              <th>Alış Tarihi</th>
              <th>Durum</th>
              <th>Departman</th>
              <th>Mevcut Kullanıcı(lar)</th>
              <th>Notlar</th>
              <th style="width: 200px;">İşlemler</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($demirbaslar as $d): 
              $fe = json_decode($d['freeentry'] ?? '{}', true) ?: [];
              $departman_name = $fe['department_name'] ?? null;
              $departman_id = $fe['departmanid'] ?? null;
              
              // Check if current user can modify this demirbas (prioritize higher permissions)
              // If user has full department permissions, they can edit/delete everything
              if ($can_update_department) {
                $canEdit = true;
                $canDelete = true;
              } else {
                // If user only has restricted permission, check ownership
                $canEdit = $hasRestrictedDemirbexample_companyermission && (int)($d['created_by'] ?? 0) === $currentUserId;
                $canDelete = false; // Restricted users cannot delete
              }
            ?>
            <tr data-demirbas-id="<?= $d['demirbasid'] ?>" 
                data-demirbas-ad="<?= htmlspecialchars($d['ad'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-marka="<?= htmlspecialchars($d['marka'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-model="<?= htmlspecialchars($d['model'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-seri-no="<?= htmlspecialchars($d['seri_no'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-alis-tarihi="<?= htmlspecialchars($d['alis_tarihi'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-durum="<?= htmlspecialchars($d['durum'] ?? '', ENT_QUOTES) ?>"
                data-demirbas-departman-id="<?= htmlspecialchars($departman_id ?? '', ENT_QUOTES) ?>"
                data-demirbas-notes="<?= htmlspecialchars($fe['notes'] ?? '', ENT_QUOTES) ?>">
              <td><?= htmlspecialchars($d['demirbasid']) ?></td>
              <td><strong><?= htmlspecialchars($d['ad'] ?? '') ?></strong></td>
              <td><?= htmlspecialchars($d['marka'] ?? '') ?></td>
              <td><?= htmlspecialchars($d['model'] ?? '') ?></td>
              <td><code><?= htmlspecialchars($d['seri_no'] ?? '') ?></code></td>
              <td><?= htmlspecialchars($d['alis_tarihi'] ?? '') ?></td>
              <td>
                <?php if ($d['durum']): ?>
                  <span class="badge bg-<?= strtolower($d['durum']) === 'aktif' ? 'primary' : (strtolower($d['durum']) === 'pasif' ? 'secondary' : 'warning') ?>"><?= htmlspecialchars($d['durum']) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($departman_name): ?>
                  <span class="badge bg-info"><?= htmlspecialchars($departman_name) ?></span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($d['current_users'])): ?>
                  <span class="badge bg-success"><?= htmlspecialchars($d['current_users']) ?></span>
                <?php else: ?>
                  <span class="text-muted">Atanmamış</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($fe['notes']): ?>
                  <div style="max-width: 200px; word-wrap: break-word;">
                    <?= htmlspecialchars($fe['notes']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($canEdit): ?>
                  <button type="button" class="btn btn-secondary btn-sm edit-btn" onclick="openEditForm(<?= $d['demirbasid'] ?>)">
                    <i class="fa-solid fa-edit"></i> Düzenle
                  </button>
                <?php endif; ?>
                <?php if ($canDelete): ?>
                  <button type="button" class="btn btn-outline-danger btn-sm mt-1" onclick="deleteDemirbas(<?= $d['demirbasid'] ?>, '<?= htmlspecialchars(addslashes($d['ad'] ?? '')) ?>')">
                    <i class="fa-solid fa-trash"></i> Sil
                  </button>
                <?php endif; ?>
                <?php if (!$canEdit && !$canDelete): ?>
                  <span class="text-muted">Sadece görüntüleme</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Add New Demirbas -->
  <div class="card">
    <div class="card-header">
      <h2 class="mb-0">Yeni Demirbaş Ekle</h2>
    </div>
    <div class="card-body">
      <form method="post" class="row g-3">
        <input type="hidden" name="action" value="create">
        
        <div class="col-md-6">
          <label for="ad" class="form-label">Ad *</label>
          <input type="text" id="ad" name="ad" required maxlength="255" class="form-control">
          <div class="form-text text-muted">Maksimum 255 karakter</div>
        </div>

        <div class="col-md-6">
          <label for="marka" class="form-label">Marka</label>
          <input type="text" id="marka" name="marka" maxlength="100" class="form-control">
          <div class="form-text text-muted">Maksimum 100 karakter</div>
        </div>

        <div class="col-md-6">
          <label for="model" class="form-label">Model</label>
          <input type="text" id="model" name="model" maxlength="100" class="form-control">
          <div class="form-text text-muted">Maksimum 100 karakter</div>
        </div>

        <div class="col-md-6">
          <label for="seri_no" class="form-label">Seri No</label>
          <input type="text" id="seri_no" name="seri_no" maxlength="50" class="form-control">
          <div class="form-text text-muted">Maksimum 50 karakter</div>
        </div>
        
        <div class="col-md-6">
          <label for="alis_tarihi" class="form-label">Alış Tarihi</label>
          <input type="date" id="alis_tarihi" name="alis_tarihi" class="form-control">
        </div>
        
        <div class="col-md-6">
          <label for="durum" class="form-label">Durum</label>
          <select id="durum" name="durum" class="form-select">
            <option value="">-- Seçiniz --</option>
            <option value="Aktif">Aktif</option>
            <option value="Pasif">Pasif</option>
            <option value="Serviste">Serviste</option>
          </select>
        </div>
        
        <div class="col-md-6">
          <label for="departmanid" class="form-label">Departman</label>
          <select id="departmanid" name="departmanid" class="form-select">
            <option value="">Departman Seçiniz</option>
            <?php foreach ($departments as $dept): ?>
              <option value="<?= htmlspecialchars($dept['departmanid']) ?>">
                <?= htmlspecialchars($dept['ad']) ?><?= $dept['departman_kodu'] ? ' (' . htmlspecialchars($dept['departman_kodu']) . ')' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="col-md-6">
          <label for="freeentry_notes" class="form-label">Notlar</label>
          <textarea id="freeentry_notes" name="freeentry_notes" maxlength="1000" placeholder="Maksimum 1000 karakter" class="form-control"></textarea>
          <div class="form-text" id="char-counter">0/1000</div>
        </div>
        
        <div class="col-12">
          <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-plus"></i> Demirbaş Ekle
          </button>
        </div>
      </form>
    </div>
  </div>
  
  <!-- Edit Modal Form -->
  <div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h3 class="modal-title">Demirbaş Düzenle</h3>
          <button type="button" class="btn-close" onclick="closeEditModal()"></button>
        </div>
        <form method="post" id="editForm">
          <div class="modal-body">
            <input type="hidden" name="demirbasid" id="edit_demirbasid">
            <input type="hidden" name="action" value="update">
            
            <div class="row g-3">
              <div class="col-md-6">
                <label for="edit_ad" class="form-label">Ad *</label>
                <input type="text" id="edit_ad" name="ad" required maxlength="255" class="form-control">
                <div class="form-text text-muted">Maksimum 255 karakter</div>
              </div>

              <div class="col-md-6">
                <label for="edit_marka" class="form-label">Marka</label>
                <input type="text" id="edit_marka" name="marka" maxlength="100" class="form-control">
                <div class="form-text text-muted">Maksimum 100 karakter</div>
              </div>

              <div class="col-md-6">
                <label for="edit_model" class="form-label">Model</label>
                <input type="text" id="edit_model" name="model" maxlength="100" class="form-control">
                <div class="form-text text-muted">Maksimum 100 karakter</div>
              </div>

              <div class="col-md-6">
                <label for="edit_seri_no" class="form-label">Seri No</label>
                <input type="text" id="edit_seri_no" name="seri_no" maxlength="50" class="form-control">
                <div class="form-text text-muted">Maksimum 50 karakter</div>
              </div>
              
              <div class="col-md-6">
                <label for="edit_alis_tarihi" class="form-label">Alış Tarihi</label>
                <input type="date" id="edit_alis_tarihi" name="alis_tarihi" class="form-control">
              </div>
              
              <div class="col-md-6">
                <label for="edit_durum" class="form-label">Durum</label>
                <select id="edit_durum" name="durum" class="form-select">
                  <option value="">-- Seçiniz --</option>
                  <option value="Aktif">Aktif</option>
                  <option value="Pasif">Pasif</option>
                  <option value="Serviste">Serviste</option>
                </select>
              </div>
              
              <div class="col-md-6">
                <label for="edit_departmanid" class="form-label">Departman</label>
                <select id="edit_departmanid" name="departmanid" class="form-select">
                  <option value="">Departman Seçiniz</option>
                  <?php foreach ($departments as $dept): ?>
                    <option value="<?= htmlspecialchars($dept['departmanid']) ?>">
                      <?= htmlspecialchars($dept['ad']) ?><?= $dept['departman_kodu'] ? ' (' . htmlspecialchars($dept['departman_kodu']) . ')' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              
              <div class="col-md-6">
                <label for="edit_freeentry_notes" class="form-label">Notlar</label>
                <textarea id="edit_freeentry_notes" name="freeentry_notes" maxlength="1000" class="form-control"></textarea>
                <div class="form-text" id="edit-char-counter">0/1000</div>
              </div>
            </div>
          </div>
          
          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">
              <i class="fa-solid fa-save"></i> Güncelle
            </button>
            <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
              <i class="fa-solid fa-times"></i> İptal
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
// Character counter functionality
document.addEventListener('DOMContentLoaded', function() {
  console.log('DOM loaded, checking demirbas management setup...');

  // Notes textarea counter (1000 chars)
  const notesTextarea = document.getElementById('freeentry_notes');
  const charCounter = document.getElementById('char-counter');

  if (notesTextarea && charCounter) {
    notesTextarea.addEventListener('input', function() {
      charCounter.textContent = this.value.length + '/1000';
    });
  }

  // Add character counters for create form inputs
  const createFormInputs = [
    { id: 'ad', maxLength: 255 },
    { id: 'marka', maxLength: 100 },
    { id: 'model', maxLength: 100 },
    { id: 'seri_no', maxLength: 50 },
    { id: 'search', maxLength: 100 }
  ];

  createFormInputs.forEach(({ id, maxLength }) => {
    const input = document.getElementById(id);
    if (input) {
      // Add input event listener for real-time counter
      input.addEventListener('input', function() {
        updateCharCounter(id, maxLength);
      });
      // Initialize counter on page load
      updateCharCounter(id, maxLength);
    }
  });
  
  // Check Bootstrap availability
  if (typeof bootstrap === 'undefined') {
    console.error('Bootstrap is not loaded! Modal functionality will not work.');
  } else {
    console.log('Bootstrap is available');
  }
  
  // Check modal element
  const modalElement = document.getElementById('editModal');
  if (modalElement) {
    console.log('Edit modal element found');
  } else {
    console.error('Edit modal element not found!');
  }
  
  // Test edit button click
  const editButtons = document.querySelectorAll('.edit-btn');
  console.log('Found edit buttons:', editButtons.length);
  
  editButtons.forEach((btn, index) => {
    console.log(`Edit button ${index}:`, btn);
    console.log(`Button onclick:`, btn.getAttribute('onclick'));
    console.log(`Button parent row:`, btn.closest('tr'));
    
    // Add click event listener for debugging
    btn.addEventListener('click', function(e) {
      console.log('Edit button clicked:', e.target);
      console.log('Button onclick attribute:', this.getAttribute('onclick'));
    });
  });
  
  // Check data attributes on rows
  const rows = document.querySelectorAll('tr[data-demirbas-id]');
  console.log('Rows with data-demirbas-id:', rows.length);
  rows.forEach((row, index) => {
    console.log(`Row ${index} data-demirbas-id:`, row.getAttribute('data-demirbas-id'));
  });
});

// Character counter function
function updateCharCounter(inputId, maxLength) {
  const input = document.getElementById(inputId);
  const counterId = inputId + '_counter';
  let counter = document.getElementById(counterId);

  // Create counter element if it doesn't exist
  if (!counter) {
    const inputElement = document.getElementById(inputId);
    if (inputElement) {
      counter = document.createElement('div');
      counter.id = counterId;
      counter.className = 'form-text text-muted';
      inputElement.parentNode.insertBefore(counter, inputElement.nextSibling);
    }
  }

  if (counter && input) {
    const currentLength = input.value.length;
    counter.textContent = currentLength + '/' + maxLength;

    // Add visual feedback for approaching limit
    if (currentLength > maxLength * 0.9) {
      counter.className = 'form-text text-warning';
    } else if (currentLength > maxLength * 0.8) {
      counter.className = 'form-text text-info';
    } else {
      counter.className = 'form-text text-muted';
    }
  }
}

// Modal functions
function openEditForm(demirbasId) {
  console.log('openEditForm called with ID:', demirbasId);
  
  // Additional client-side security check (prioritize higher permissions)
  const canEdit = <?= $can_update_department ? 'true' : 'false' ?>;
  const hasRestrictedPermission = <?= $hasRestrictedDemirbexample_companyermission ? 'true' : 'false' ?>;
  
  if (!canEdit && !hasRestrictedPermission) {
    alert('Demirbaş düzenleme izniniz yok.');
    return;
  }
  
  // If user has restricted permission but not full permission, check ownership
  if (!canEdit && hasRestrictedPermission) {
    // This will be handled by server-side ownership check
    // Client-side just allows the request to proceed
  }
  
  // Handle the case where demirbasId might be 0
  if (demirbasId === 0 || demirbasId === '0') {
    demirbasId = 0;
  }
  
  // Try to find the row using the data attribute
  let row = document.querySelector(`tr[data-demirbas-id="${demirbasId}"]`);
  
  // If not found, try alternative selector for ID 0
  if (!row && demirbasId === 0) {
    row = document.querySelector('tr[data-demirbas-id="0"]');
  }
  
  // If still not found, try to find by button onclick content
  if (!row) {
    const buttons = document.querySelectorAll('.edit-btn');
    for (let btn of buttons) {
      const onclick = btn.getAttribute('onclick');
      if (onclick && onclick.includes(`openEditForm(${demirbasId})`)) {
        row = btn.closest('tr');
        break;
      }
    }
  }
  
  console.log('Found row:', row);
  
  if (!row) {
    console.error('Row not found for demirbas ID:', demirbasId);
    alert('Demirbaş satırı bulunamadı. ID: ' + demirbasId);
    return;
  }
  
  try {
    // Get data from data attributes
    const demirbasData = {
      id: parseInt(row.getAttribute('data-demirbas-id')) || 0,
      ad: row.getAttribute('data-demirbas-ad') || '',
      marka: row.getAttribute('data-demirbas-marka') || '',
      model: row.getAttribute('data-demirbas-model') || '',
      seri_no: row.getAttribute('data-demirbas-seri-no') || '',
      alis_tarihi: row.getAttribute('data-demirbas-alis-tarihi') || '',
      durum: row.getAttribute('data-demirbas-durum') || '',
      departman_id: row.getAttribute('data-demirbas-departman-id') || '',
      notes: row.getAttribute('data-demirbas-notes') || ''
    };
    
    console.log('Demirbas data:', demirbasData);
    
    // Populate the form
    document.getElementById('edit_demirbasid').value = demirbasData.id;
    document.getElementById('edit_ad').value = demirbasData.ad;
    document.getElementById('edit_marka').value = demirbasData.marka;
    document.getElementById('edit_model').value = demirbasData.model;
    document.getElementById('edit_seri_no').value = demirbasData.seri_no;
    document.getElementById('edit_alis_tarihi').value = demirbasData.alis_tarihi;
    document.getElementById('edit_durum').value = demirbasData.durum;
    document.getElementById('edit_freeentry_notes').value = demirbasData.notes;

    // Set department if exists
    if (demirbasData.departman_id) {
      document.getElementById('edit_departmanid').value = demirbasData.departman_id;
    }

    // Initialize character counters for edit form
    const editFormInputs = [
      { id: 'edit_ad', maxLength: 255 },
      { id: 'edit_marka', maxLength: 100 },
      { id: 'edit_model', maxLength: 100 },
      { id: 'edit_seri_no', maxLength: 50 }
    ];

    editFormInputs.forEach(({ id, maxLength }) => {
      updateCharCounter(id, maxLength);
      // Add input event listener for edit form
      const input = document.getElementById(id);
      if (input) {
        input.addEventListener('input', function() {
          updateCharCounter(id, maxLength);
        });
      }
    });

    // Update notes character counter
    const charCounter = document.getElementById('edit-char-counter');
    if (charCounter) {
      charCounter.textContent = (demirbasData.notes || '').length + '/1000';
    }
    
    // Show modal
    console.log('Showing modal...');
    const modalElement = document.getElementById('editModal');
    if (modalElement) {
      const modal = new bootstrap.Modal(modalElement);
      modal.show();
      
      // Add character counter functionality for edit form
      const textarea = document.getElementById('edit_freeentry_notes');
      if (textarea) {
        // Remove existing listener to prevent duplicates
        textarea.removeEventListener('input', updateEditCharCounter);
        textarea.addEventListener('input', updateEditCharCounter);
      }
    } else {
      console.error('Modal element not found');
      alert('Modal açılamadı.');
    }
    
  } catch (error) {
    console.error('Error in openEditForm:', error);
    alert('Demirbaş verisi yüklenirken hata oluştu: ' + error.message);
  }
}

function updateEditCharCounter() {
  const charCounter = document.getElementById('edit-char-counter');
  const textarea = document.getElementById('edit_freeentry_notes');
  if (charCounter && textarea) {
    charCounter.textContent = textarea.value.length + '/1000';
  }
}

function closeEditModal() {
  try {
    const modalElement = document.getElementById('editModal');
    if (modalElement) {
      const modal = bootstrap.Modal.getInstance(modalElement);
      if (modal) {
        modal.hide();
      } else {
        // If no instance exists, try to create one and hide it
        const newModal = new bootstrap.Modal(modalElement);
        newModal.hide();
      }
    }

    // Reset form
    const form = document.getElementById('editForm');
    if (form) {
      form.reset();
    }

    // Reset character counters
    const editFormInputs = [
      { id: 'edit_ad', maxLength: 255 },
      { id: 'edit_marka', maxLength: 100 },
      { id: 'edit_model', maxLength: 100 },
      { id: 'edit_seri_no', maxLength: 50 }
    ];

    editFormInputs.forEach(({ id, maxLength }) => {
      const input = document.getElementById(id);
      if (input) {
        input.value = '';
        updateCharCounter(id, maxLength);
      }
    });

    // Reset notes counter
    const notesTextarea = document.getElementById('edit_freeentry_notes');
    const charCounter = document.getElementById('edit-char-counter');
    if (notesTextarea && charCounter) {
      notesTextarea.value = '';
      charCounter.textContent = '0/1000';
    }

  } catch (error) {
    console.error('Error closing modal:', error);
    // Fallback: hide modal manually
    const modalElement = document.getElementById('editModal');
    if (modalElement) {
      modalElement.style.display = 'none';
      modalElement.classList.remove('show');
      document.body.classList.remove('modal-open');
      const backdrop = document.querySelector('.modal-backdrop');
      if (backdrop) backdrop.remove();
    }
  }
}

// Delete confirmation
function deleteDemirbas(id, name) {
  // Additional client-side security check
  const canDelete = <?= $can_update_department ? 'true' : 'false' ?>;
  if (!canDelete) {
    alert('Demirbaş silme izniniz yok.');
    return;
  }
  
  if (confirm(`"${name}" adlı demirbaşı silmek istediğinizden emin misiniz?`)) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="demirbasid" value="${id}">
    `;
    document.body.appendChild(form);
    form.submit();
  }
}


</script>

<?php
$content = ob_get_clean();
render_full_page('Demirbaş Yönetimi', $content, true, 'departman_list.php', true, '', 'container');
?>


