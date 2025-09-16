<?php
require_once __DIR__.'/../includes/Config.php';
session_start();

if(empty($_SESSION['employee_id'])||empty($_SESSION['permissions'])||empty($_SESSION['loggedIn'])||empty($_SESSION['authenticated'])||!$_SESSION['loggedIn']||!$_SESSION['authenticated']){
  $u=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on'?'https':'http').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
  header('Location: '.Config::getInstance()->getAuthUrlWithParams(['redirect'=>$u])); exit;
}

$employee_id=$_SESSION['employee_id']; $permissions=$_SESSION['permissions'];
$user=$_SESSION['user']??['kullaniciadi'=>'Kullanıcı']; 
$user['kullaniciadi']=$user['kullaniciadi']??'Kullanıcı';
error_log("HR Control Center access: Employee ID $employee_id authenticated successfully");

$required=['view_hr_control_center_hr','Administrator','system_administrator'];
if(!array_intersect($required,$permissions)){
  header('Location: dashboard.php'); exit;
}

foreach(['db','auth','LoggingWrapper','formVersionLogger','functions','header','footer'] as $inc){
  require_once __DIR__."/../includes/$inc.php";
}

$logger=Logger::getInstance();
$pdo=DatabaseManager::getInstance()->getConnection();

// Initialize form logger
$formLogger = FormVersionLogger::getInstance();

$message=$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['action']??'';
  switch($action){
    case 'create_user_personnel_mapping':
      if(($uid=(int)($_POST['kullanici_id']??0))&&($pid=(int)($_POST['personelid']??0))){
        try{
          // Validate and normalize notes input
          $notesValidation = validate_text_input($_POST['notes'] ?? '', [
            'maxLength' => 250,
            'allowEmpty' => true,
            'fieldName' => 'Notlar'
          ]);

          if (!$notesValidation['valid']) {
            $error = $notesValidation['error'];
            break;
          }

          $normalizedNotes = $notesValidation['normalized'];

          $stmt=$pdo->prepare("SELECT 1 FROM user_personnel_mapping WHERE kullanici_id=? AND personelid=?");
          $stmt->execute([$uid,$pid]);
          $exists=$stmt->fetch();
          if($exists){
            $error='Bu eşleştirme zaten mevcut.';
          }else{
            $uStmt=$pdo->prepare("SELECT personelid FROM personel WHERE associated_user_id=? LIMIT 1");
            $uStmt->execute([$uid]);
            $existing=$uStmt->fetch(PDO::FETCH_ASSOC);
            if($existing){
              $error='Kullanıcı zaten başka bir personel ile eşleştirilmiş.';
              break;
            }

            // Use normalized notes in the database insertion
            $pdo->prepare("INSERT INTO user_personnel_mapping (kullanici_id,personelid,mapped_by,notes) VALUES (?,?,?,?)")->execute([$uid,$pid,$user['kullaniciadi'],$normalizedNotes]);
            $pdo->prepare("UPDATE personel SET associated_user_id=? WHERE personelid=?")->execute([$uid,$pid]);

            // Log form action for user-personnel mapping creation
            try {
                $mappingId = $pdo->lastInsertId();
                $newMappingData = [
                    'kullanici_id' => $uid,
                    'personelid' => $pid,
                    'mapped_by' => $user['kullaniciadi'],
                    'notes' => $normalizedNotes
                ];

                $additionalData = [
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'session_id' => session_id(),
                    'mapping_id' => $mappingId,
                    'user_id' => $uid,
                    'personnel_id' => $pid
                ];

                $formLogger->logCreate(
                    'hr_control_center',
                    'user_personnel_mapping',
                    $mappingId,
                    $newMappingData,
                    $additionalData
                );
            } catch (Exception $e) {
                error_log("User-personnel mapping creation logging failed: " . $e->getMessage());
            }

            $message='Kullanıcı-personel eşleştirmesi başarıyla oluşturuldu.';
          }
        }catch(Exception $e){
          $error='Eşleştirme oluşturma hatası: '.$e->getMessage();
        }
      }else{
        $error='Lütfen geçerli kullanıcı ve personel seçin.';
      }
      break;
    case 'delete_user_personnel_mapping':
      if($mid=(int)($_POST['mapping_id']??0)){
        try{
          // Capture old mapping data for logging before deletion
          $oldStmt=$pdo->prepare("SELECT * FROM user_personnel_mapping WHERE mapping_id=?");
          $oldStmt->execute([$mid]);
          $oldMappingData=$oldStmt->fetch();

          $stmt=$pdo->prepare("SELECT personelid FROM user_personnel_mapping WHERE mapping_id=?");
          $stmt->execute([$mid]);
          $mapping=$stmt->fetch();
          if($mapping){
            $pdo->prepare("DELETE FROM user_personnel_mapping WHERE mapping_id=?")->execute([$mid]);
            $pdo->prepare("UPDATE personel SET associated_user_id=NULL WHERE personelid=?")->execute([$mapping['personelid']]);

            // Log form action for user-personnel mapping deletion
            try {
                $additionalData = [
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'session_id' => session_id(),
                    'mapping_id' => $mid,
                    'user_id' => $oldMappingData['kullanici_id'] ?? null,
                    'personnel_id' => $oldMappingData['personelid'] ?? null
                ];

                $formLogger->logDelete(
                    'hr_control_center',
                    'user_personnel_mapping',
                    $mid,
                    $oldMappingData,
                    $additionalData
                );
            } catch (Exception $e) {
                error_log("User-personnel mapping deletion logging failed: " . $e->getMessage());
            }

            $message='Eşleştirme başarıyla silindi.';
          }else{
            $error='Eşleştirme bulunamadı.';
          }
        }catch(Exception $e){
          $error='Eşleştirme silme hatası: '.$e->getMessage();
        }
      }else{
        $error='Geçersiz eşleştirme ID.';
      }
      break;
    default:
      break;
  }
}

try{
  $personnelList=$pdo->query("SELECT personelid,ad,soyad,freeentry FROM personel ORDER BY ad,soyad")->fetchAll(PDO::FETCH_ASSOC);
  array_walk($personnelList,function(&$p){$p['departmanid']=json_decode($p['freeentry'],true)['department_id']??null;unset($p['freeentry']);});
}catch(Exception $e){$personnelList=[];}
try{
  $usersList=$pdo->query("SELECT kullanici_id,kullanici_adi,email FROM kullanici ORDER BY kullanici_adi")->fetchAll(PDO::FETCH_ASSOC);
}catch(Exception $e){$usersList=[];}
try{
  $colExists=$pdo->query("SHOW COLUMNS FROM personel LIKE 'associated_user_id'")->rowCount()>0;
  $personnelMappingList=$pdo->query(
    $colExists?
    "SELECT personelid,sicil_no,ad,soyad,associated_user_id FROM personel ORDER BY ad,soyad":
    "SELECT personelid,sicil_no,ad,soyad FROM personel ORDER BY ad,soyad"
  )->fetchAll(PDO::FETCH_ASSOC);
      foreach($personnelMappingList as &$p){
      if(!empty($p['sicil_no'])){
        $dec=decrypt_sensitive_string($p['sicil_no']);
        if($dec!==null){$p['sicil_no']=$dec;}
      }
    }
    unset($p); // CRITICAL: Fix PHP reference binding bug - prevents last element corruption
}catch(Exception $e){$colExists=false;$personnelMappingList=[];}
if(!$colExists){
  array_walk($personnelMappingList,function(&$p){$p['associated_user_id']=null;});
  error_log("associated_user_id column does not exist in personel table. Please run setup_user_personnel_mapping.sql");
}
try{
  $tableExists=$pdo->query("SHOW TABLES LIKE 'user_personnel_mapping'")->rowCount()>0;
  if($tableExists){
    // Get ALL active mappings without artificial range restrictions
    $rawMappingsList=$pdo->query("SELECT m.mapping_id,m.kullanici_id,m.personelid,m.notes,k.kullanici_adi,p.sicil_no,p.ad,p.soyad FROM user_personnel_mapping m INNER JOIN kullanici k ON m.kullanici_id=k.kullanici_id INNER JOIN personel p ON m.personelid=p.personelid WHERE m.is_active=1 AND k.active=1 ORDER BY m.mapping_id DESC")->fetchAll(PDO::FETCH_ASSOC);
    
    // Robust deduplication: check for duplicates by multiple criteria
    $mappingsList = [];
    $seenMappingIds = [];
    $seenKullaniciPersonel = []; // Track kullanici_id + personelid combinations
    
    foreach($rawMappingsList as $m) {
        $mappingId = $m['mapping_id'];
        $kullaniciId = $m['kullanici_id'];
        $personelId = $m['personelid'];
        $uniqueKey = $kullaniciId . '_' . $personelId;
        
        // Skip if we've already seen this mapping_id (primary key should be unique)
        if (in_array($mappingId, $seenMappingIds)) {
            continue;
        }
        
        // Skip if we've already seen this kullanici_id + personelid combination
        if (in_array($uniqueKey, $seenKullaniciPersonel)) {
            continue;
        }
        
        $mappingsList[] = $m;
        $seenMappingIds[] = $mappingId;
        $seenKullaniciPersonel[] = $uniqueKey;
    }
    
    // Log deduplication results for verification
    if (count($rawMappingsList) !== count($mappingsList)) {
        error_log("HR Control Center: Deduplication applied - Raw: " . count($rawMappingsList) . ", Final: " . count($mappingsList));
    }
    foreach($mappingsList as &$m){
      if(!empty($m['sicil_no'])){
        $dec=decrypt_sensitive_string($m['sicil_no']);
        if($dec!==null){$m['sicil_no']=$dec;}
      }
    }
    unset($m); // CRITICAL: Fix PHP reference binding bug - prevents last element corruption
    // All valid mappings are now included - no artificial filtering needed
  }else{$mappingsList=[];}
}catch(Exception $e){$tableExists=false;$mappingsList=[];}
if(!$tableExists){
  error_log("User-Personnel Mapping table does not exist yet. Please run setup_user_personnel_mapping.sql");
}
try{
  $departments=$pdo->query("SELECT departmanid,ad FROM departman ORDER BY ad")->fetchAll(PDO::FETCH_ASSOC);
}catch(Exception $e){$departments=[];}
$right_content='';

try {
    ob_start();
?>

<!-- Messages -->
<?php if ($message): ?>
<div class="alert alert-success d-flex align-items-center" role="alert">
    <i class="fa-solid fa-check-circle me-2"></i>
    <?= htmlspecialchars($message) ?>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger d-flex align-items-center" role="alert">
    <i class="fa-solid fa-exclamation-triangle me-2"></i>
    <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<!-- User-Personnel Mapping Management -->
<div class="container-fluid py-4">
  <!-- Create Mapping -->
  <div class="card mb-4 shadow-sm">
    <div class="card-header bg-dark text-light d-flex justify-content-between align-items-center" style="cursor:pointer" onclick="toggleSection('createMapping')">
      <h5 class="mb-0"><i class="fa-solid fa-plus-circle me-2"></i>Yeni Kullanıcı-Personel Eşleştirmesi</h5>
      <i class="fa-solid fa-chevron-down" id="createMappingIcon"></i>
    </div>
    <div class="card-body" id="createMapping">
      <form method="POST">
        <input type="hidden" name="action" value="create_user_personnel_mapping">
        <div class="row g-3">
          <div class="col-md-4">
            <label for="kullanici_id" class="form-label fw-bold">Kullanıcı</label>
            <select id="kullanici_id" name="kullanici_id" class="form-select" required>
              <option value="">Kullanıcı Seçin</option>
              <?php foreach($usersList as $u):?>
                <option value="<?= $u['kullanici_id'] ?>"><?= htmlspecialchars($u['kullanici_adi']) ?> (<?= htmlspecialchars($u['email']) ?>)</option>
              <?php endforeach;?>
            </select>
          </div>
          <div class="col-md-4">
            <label for="personelid" class="form-label fw-bold">Personel</label>
            <select id="personelid" name="personelid" class="form-select" required>
              <option value="">Personel Seçin</option>
              <?php foreach($personnelMappingList as $p)if(!$p['associated_user_id']):?>
                <option value="<?= $p['personelid'] ?>">
                  <?= htmlspecialchars($p['ad'].' '.$p['soyad']) ?> (<?= htmlspecialchars($p['sicil_no']) ?>)
                </option>
              <?php endif;?>
            </select>
          </div>
          <div class="col-md-4">
            <label for="notes" class="form-label fw-bold">Notlar</label>
            <input type="text" id="notes" name="notes" class="form-control" placeholder="Eşleştirme hakkında notlar" maxlength="250" data-max-length="250">
            <div class="form-text">
              <small class="text-muted character-count">
                <span id="notes-count">0</span>/250 karakter
              </small>
            </div>
          </div>
        </div>
        <div class="mt-3">
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-link me-2"></i>Eşleştirme Oluştur</button>
        </div>
      </form>
    </div>
  </div>
  <!-- Current Mappings -->
  <div class="card mb-4 shadow-sm">
    <div class="card-header bg-dark text-light d-flex justify-content-between align-items-center" style="cursor:pointer" onclick="toggleSection('currentMappings')">
      <h5 class="mb-0"><i class="fa-solid fa-list me-2"></i>Mevcut Kullanıcı-Personel Eşleştirmeleri</h5>
      <i class="fa-solid fa-chevron-down" id="currentMappingsIcon"></i>
    </div>
    <div class="card-body" id="currentMappings">
      <div class="mb-3">
        <label for="mappingSearch" class="form-label fw-bold"><i class="fa-solid fa-search me-2"></i>Arama</label>
        <input type="text" id="mappingSearch" class="form-control" placeholder="Kullanıcı adı, personel adı veya sicil numarasına göre ara..." maxlength="100" data-max-length="100">
        <div class="form-text">
          <small class="text-muted character-count">
            <span id="search-count">0</span>/100 karakter
          </small>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-striped table-hover" id="mappingsTable">
          <thead class="table-dark">
            <tr>
              <th>Kullanıcı</th><th>Personel</th><th>SGK No</th><th>Notlar</th><th class="text-center" style="width:100px">İşlemler</th>
            </tr>
          </thead>
          <tbody>
            <?php if($mappingsList): $c=0; foreach($mappingsList as $i=>$m): $c++;?>
              <tr data-mapping-id="<?= $m['mapping_id'] ?>" data-row-index="<?= $i ?>">
                <td><i class="fa-solid fa-user me-2 text-primary"></i><?= htmlspecialchars($m['kullanici_adi']) ?>
                  <small class="text-muted d-block">ID: <?= $m['mapping_id']?></small>
                </td>
                <td><i class="fa-solid fa-id-badge me-2 text-secondary"></i><?= htmlspecialchars($m['ad'].' '.$m['soyad']) ?>
                  <small class="text-muted d-block">Personel ID: <?= $m['personelid']?></small>
                </td>
                <td><?= htmlspecialchars($m['sicil_no']) ?></td>
                <td><?= htmlspecialchars($m['notes']??'-') ?></td>
                <td class="text-center">
                  <form method="POST" class="d-inline" onsubmit="return confirm('Bu eşleştirmeyi silmek istediğinizden emin misiniz?')">
                    <input type="hidden" name="action" value="delete_user_personnel_mapping">
                    <input type="hidden" name="mapping_id" value="<?= $m['mapping_id'] ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Eşleştirmeyi sil"><i class="fa-solid fa-trash"></i></button>
                  </form>
                </td>
              </tr>
            <?php endforeach;?>
            <?php else: ?>
              <tr><td colspan="5"><div class="text-center py-5 text-muted">
                <i class="fa-solid fa-link fa-3x mb-3"></i>
                <h5>Henüz kullanıcı-personel eşleştirmesi yapılmamış</h5>
              </div></td></tr>
            <?php endif;?>
          </tbody>
        </table>
      </div>
      <div class="mt-3 pt-3 border-top">
        <p class="text-muted mb-0"><i class="fa-solid fa-info-circle me-2"></i>Toplam: <?=count($mappingsList)?> eşleştirme</p>
      </div>
    </div>
  </div>
  <!-- Personnel Overview -->
  <div class="card mb-4 shadow-sm">
    <div class="card-header bg-dark text-light d-flex justify-content-between align-items-center" style="cursor:pointer" onclick="toggleSection('personnelOverview')">
      <h5 class="mb-0"><i class="fa-solid fa-users me-2"></i>Personel Genel Bakış</h5>
      <i class="fa-solid fa-chevron-down" id="personnelOverviewIcon"></i>
    </div>
    <div class="card-body" id="personnelOverview">
      <div class="row g-3">
        <div class="col-md-4">
          <div class="card border-0 bg-light">
            <div class="card-body text-center">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <h6 class="text-muted mb-1">Toplam Personel</h6>
                  <h2 class="text-primary mb-0"><?=count($personnelList)?></h2>
                </div>
                <i class="fa-solid fa-users fa-2x text-primary opacity-75"></i>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="card border-0 bg-light">
            <div class="card-body text-center">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <h6 class="text-muted mb-1">Eşleştirilmiş</h6>
                  <h2 class="text-primary mb-0"><?=count($mappingsList)?></h2>
                </div>
                <i class="fa-solid fa-link fa-2x text-primary opacity-75"></i>
              </div>
            </div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="card border-0 bg-light">
            <div class="card-body text-center">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <h6 class="text-muted mb-1">Eşleştirilmemiş</h6>
                  <h2 class="text-secondary mb-0"><?=count($personnelList)-count($mappingsList)?></h2>
                </div>
                <i class="fa-solid fa-user-times fa-2x text-secondary opacity-75"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
// Input validation and character counting functions
function updateCharacterCount(inputId, countId, maxLength) {
  const input = document.getElementById(inputId);
  const counter = document.getElementById(countId);
  const value = input.value;

  // Update counter
  counter.textContent = value.length;

  // Change counter color based on usage
  const percentage = (value.length / maxLength) * 100;
  if (percentage >= 90) {
    counter.parentElement.className = 'text-danger';
  } else if (percentage >= 75) {
    counter.parentElement.className = 'text-warning';
  } else {
    counter.parentElement.className = 'text-muted';
  }
}

function validateInput(inputId, maxLength) {
  const input = document.getElementById(inputId);
  const value = input.value;

  // Check for dangerous characters
  if (/[<>'";\\]/.test(value)) {
    input.setCustomValidity('Geçersiz karakterler kullanılamaz: < > \' " ; \\');
    return false;
  }

  // Check length
  if (value.length > maxLength) {
    input.setCustomValidity(`Maksimum ${maxLength} karakter aşılmamalıdır`);
    return false;
  }

  input.setCustomValidity('');
  return true;
}

// Initialize character counters
document.addEventListener('DOMContentLoaded', () => {
  // Initialize sections
  ['createMapping','currentMappings','personnelOverview'].forEach(id => {
    const s = document.getElementById(id);
    if (s) s.classList.add('d-none');
  });

  // Setup notes input validation
  const notesInput = document.getElementById('notes');
  if (notesInput) {
    const maxLength = parseInt(notesInput.getAttribute('data-max-length')) || 250;

    // Initial count
    updateCharacterCount('notes', 'notes-count', maxLength);

    // Real-time validation
    notesInput.addEventListener('input', function() {
      updateCharacterCount('notes', 'notes-count', maxLength);
      validateInput('notes', maxLength);
    });

    notesInput.addEventListener('blur', function() {
      validateInput('notes', maxLength);
    });
  }

  // Setup search input validation
  const searchInput = document.getElementById('mappingSearch');
  if (searchInput) {
    const maxLength = parseInt(searchInput.getAttribute('data-max-length')) || 100;

    // Initial count
    updateCharacterCount('mappingSearch', 'search-count', maxLength);

    // Real-time validation and search
    searchInput.addEventListener('input', function() {
      updateCharacterCount('mappingSearch', 'search-count', maxLength);
      validateInput('mappingSearch', maxLength);

      // Perform search
      const v = normalizeSearchInput(this.value.toLowerCase());
      const rows = document.querySelectorAll('#mappingsTable tbody tr');
      rows.forEach((r) => {
        const t = r.textContent.toLowerCase();
        r.style.display = t.includes(v) ? '' : 'none';
      });
    });

    searchInput.addEventListener('blur', function() {
      validateInput('mappingSearch', maxLength);
    });
  }
});

// Enhanced search with Turkish character normalization
function normalizeSearchInput(input) {
  return input
    .replace(/ı/g, 'i')
    .replace(/ğ/g, 'g')
    .replace(/ü/g, 'u')
    .replace(/ş/g, 's')
    .replace(/ö/g, 'o')
    .replace(/ç/g, 'c')
    .replace(/İ/g, 'i')
    .replace(/Ğ/g, 'g')
    .replace(/Ü/g, 'u')
    .replace(/Ş/g, 's')
    .replace(/Ö/g, 'o')
    .replace(/Ç/g, 'c')
    .toLowerCase();
}

function toggleSection(id){
  const s=document.getElementById(id),i=document.getElementById(id+'Icon'),
  sh=s.classList.toggle('d-none')?0:1;
  i.classList.toggle('fa-chevron-up',sh);
  i.classList.toggle('fa-chevron-down',!sh);
}

// Form validation before submission
document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('form[method="POST"]');
  if (form) {
    form.addEventListener('submit', function(e) {
      const notesInput = document.getElementById('notes');
      if (notesInput && !validateInput('notes', 250)) {
        e.preventDefault();
        notesInput.focus();
        return false;
      }
    });
  }
});
</script>

<?php
$content = ob_get_clean();
} catch (Exception $e) {
    $content = '<div class="alert error"><i class="fa-solid fa-exclamation-triangle"></i>İçerik oluşturulurken hata oluştu.</div>';
}
render_full_page('Kullanıcı Eşleştirme',$content,true,'dashboard.php',true,$right_content,'container-fluid','','');
?> 