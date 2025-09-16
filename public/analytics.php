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
if(!in_array('view_sensitive_analytics_hr',$p)&&!in_array('Administrator',$p)){
  http_response_code(403);
  echo "<!DOCTYPE html>
  <html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Erişim Reddedildi - YUNUS ERP HR</title>
  <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'>
  <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css'>
  <link rel='stylesheet' href='../assets/css/palette.css'></head>
  <body><main class='container'><article class='card'><header><hgroup><h1><i class='fa-solid fa-ban' aria-hidden='true'></i> Erişim Reddedildi</h1>
  <p>Analitik verilerine erişim izniniz bulunmamaktadır.</p></hgroup></header><div class='action-buttons'><a href='dashboard.php' role='button' class='btn btn-primary'>
  <i class='fa-solid fa-arrow-left' aria-hidden='true'></i> Dashboard'a Dön</a></div></article></main></body></html>";exit;
}
require_once __DIR__.'/../includes/header.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/LoggingWrapper.php';
require_once __DIR__.'/../includes/footer.php';
$db=DatabaseManager::getInstance();
log_page_access('analytics',['employee_id'=>$eid,'description'=>'Analytics page accessed']);
$right_content=build_header_content([],1);
// Check if logged-in user is a test account
$current_user_is_test = false;
try {
    // First try to get email from session user data
    if (!empty($_SESSION['user']['email'] ?? null)) {
        $current_user_is_test = stripos($_SESSION['user']['email'], 'test.bot') !== false;
    } else {
        // Fallback: look up user by employee_id in user_personnel_mapping or personel table
        $user_stmt = $db->prepare("
            SELECT k.email
            FROM kullanici k
            LEFT JOIN user_personnel_mapping upm ON k.kullanici_id = upm.kullanici_id
            WHERE upm.personelid = ? AND upm.is_active = 1
            UNION
            SELECT k.email
            FROM kullanici k
            INNER JOIN personel p ON k.kullanici_id = p.associated_user_id
            WHERE p.personelid = ?
        ");
        $user_stmt->execute([$eid, $eid]);
        $current_user = $user_stmt->fetch(PDO::FETCH_ASSOC);
        $current_user_is_test = $current_user && stripos($current_user['email'] ?? '', 'test.bot') !== false;
    }
} catch (Exception $e) {
    error_log("Error checking if current user is test account: " . $e->getMessage());
}

// Build filtering condition - exclude test.bot personnel unless current user is also test
$personnel_email_filter = $current_user_is_test ? "" : "AND (JSON_EXTRACT(p.freeentry, '$.mail_adres') IS NULL OR JSON_EXTRACT(p.freeentry, '$.mail_adres') NOT LIKE '%test.bot%') AND (i.kisisel_mail IS NULL OR i.kisisel_mail NOT LIKE '%test.bot%')";

try{
  error_log("Analytics: Starting main analytics queries");

  // Fixed personnel stats query - removed non-existent 'aktif' column, used correct gender values, exclude test.bot users and personnel emails
  error_log("Analytics: Starting personnel stats query");
  $personnelStats=$db->executeQuery("SELECT COUNT(*) total_personnel,
COUNT(CASE WHEN p.cinsiyet='Erkek' THEN 1 END) male_count,
COUNT(CASE WHEN p.cinsiyet='Kadın' THEN 1 END) female_count,
COUNT(CASE WHEN p.medeni_durum='Evli' THEN 1 END) married_count,
COUNT(CASE WHEN p.medeni_durum='Bekar' THEN 1 END) single_count,
AVG(CASE WHEN p.dogum_tarihi IS NOT NULL THEN YEAR(CURDATE())-YEAR(p.dogum_tarihi) ELSE NULL END) avg_age,
COUNT(CASE WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)<30 THEN 1 END) under_30,
COUNT(CASE WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi) BETWEEN 30 AND 50 THEN 1 END) age_30_50,
COUNT(CASE WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)>50 THEN 1 END) over_50
FROM personel p
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}")->fetch(PDO::FETCH_ASSOC);
  error_log("Analytics: Personnel stats query successful");
  
  // Fixed department stats query - using JSON extraction for department_id from freeentry, exclude test.bot users and personnel emails
  error_log("Analytics: Starting department stats query");
  try {
    $deptStats=$db->executeQuery("SELECT d.ad departman_adi,
COUNT(p.personelid) personnel_count,
AVG(CASE WHEN p.dogum_tarihi IS NOT NULL THEN YEAR(CURDATE())-YEAR(p.dogum_tarihi) ELSE NULL END) avg_age,
AVG(
    CASE
        WHEN p.example_company_entry_date IS NOT NULL AND p.example_company_entry_date != '' THEN
            CASE
                WHEN p.example_company_exit_date IS NOT NULL AND p.example_company_exit_date != '' THEN
                    DATEDIFF(p.example_company_exit_date, p.example_company_entry_date) / 365.25
                ELSE
                    DATEDIFF(CURDATE(), p.example_company_entry_date) / 365.25
            END
        ELSE NULL
    END
) avg_seniority
FROM departman d
LEFT JOIN (
    SELECT p.personelid, p.dogum_tarihi, p.createdat, p.freeentry, p.associated_user_id,
    CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED) as dept_id,
    JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.example_company_ise_giris_tarihi')) as example_company_entry_date,
    JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.example_company_isten_cikis_tarihi')) as example_company_exit_date
    FROM personel p
    LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
    LEFT JOIN iletisim i ON p.personelid = i.personelid
    WHERE p.mevcut_calisma_durumu='Çalışıyor'
    AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
    {$personnel_email_filter}
) p ON p.dept_id=d.departmanid
GROUP BY d.departmanid,d.ad ORDER BY personnel_count DESC")->fetchAll(PDO::FETCH_ASSOC);

    error_log("Analytics: Department stats query successful, found " . count($deptStats) . " records");

    // Debug logging for example_company experience calculation
    foreach($deptStats as $dept) {
      $deptName = $dept['departman_adi'] ?? 'Unknown';
      $personnelCount = $dept['personnel_count'] ?? 0;
      $avgSeniority = $dept['avg_seniority'];

      if ($avgSeniority !== null) {
        error_log("Analytics: Department '{$deptName}' - Personnel: {$personnelCount} - Avg example_company Experience: " . number_format($avgSeniority, 2) . " years");
      } else {
        error_log("Analytics: Department '{$deptName}' - Personnel: {$personnelCount} - Avg example_company Experience: NULL (no valid example_company entry dates found)");
      }
    }

    // Additional debug: Check if any personnel have example_company dates
    try {
      $example_companyCheck = $db->executeQuery("SELECT COUNT(*) as total_with_example_company FROM personel
        WHERE mevcut_calisma_durumu='Çalışıyor'
        AND JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi') IS NOT NULL
        AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.example_company_ise_giris_tarihi')) != ''")->fetch(PDO::FETCH_ASSOC);

      error_log("Analytics: Total personnel with example_company entry dates: " . ($example_companyCheck['total_with_example_company'] ?? 0));
    } catch (Exception $e) {
      error_log("Analytics: Error checking example_company dates: " . $e->getMessage());
    }

  } catch (Exception $e) {
    error_log("Analytics: Department stats query failed: " . $e->getMessage());
    error_log("Analytics: Department stats query failed trace: " . $e->getTraceAsString());
    $deptStats = [];
  }
  
  // Fixed leave stats query - corrected column names and JSON parsing for status, exclude test.bot users and personnel emails
  error_log("Analytics: Starting leave stats query");
  $leaveStats=$db->executeQuery("SELECT COUNT(*) total_requests,
COUNT(CASE WHEN JSON_EXTRACT(iz.freeentry,'$.durum')='Onaylandı' THEN 1 END) approved_count,
COUNT(CASE WHEN JSON_EXTRACT(iz.freeentry,'$.durum')='Beklemede' THEN 1 END) pending_count,
COUNT(CASE WHEN JSON_EXTRACT(iz.freeentry,'$.durum')='Reddedildi' THEN 1 END) rejected_count,
AVG(CASE WHEN iz.bitis IS NOT NULL AND iz.baslangic IS NOT NULL THEN DATEDIFF(iz.bitis,iz.baslangic) ELSE NULL END) avg_duration
FROM izin iz
INNER JOIN personel p ON iz.personelid = p.personelid
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE YEAR(iz.baslangic)=YEAR(CURDATE()) AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}")->fetch(PDO::FETCH_ASSOC);
  error_log("Analytics: Leave stats query successful");
  
  // Fixed asset stats query - removed non-existent 'kategori' column
  error_log("Analytics: Starting asset stats query");
  $assetStats=$db->executeQuery("SELECT COUNT(*) total_assets,
COUNT(CASE WHEN durum='Aktif' THEN 1 END) active_assets,
COUNT(CASE WHEN durum='Pasif' THEN 1 END) inactive_assets 
FROM demirbas")->fetch(PDO::FETCH_ASSOC);
  error_log("Analytics: Asset stats query successful");
  
  // Fixed seniority data query - removed non-existent columns, used available data, exclude test.bot users and personnel emails
  error_log("Analytics: Starting seniority data query");
  $seniorityData=$db->executeQuery("SELECT p.ad,p.soyad,p.sicil_no,p.createdat,
DATEDIFF(CURDATE(),p.createdat)/365.25 seniority_years
FROM personel p
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}
ORDER BY seniority_years DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
  error_log("Analytics: Seniority data query successful, found " . count($seniorityData) . " records");
  
  // Decrypt sicil numbers for display in seniority data
  foreach($seniorityData as &$person) {
    if (!empty($person['sicil_no'])) {
      try {
        $decrypted_sicil = decrypt_sensitive_string($person['sicil_no']);
        if ($decrypted_sicil !== null) {
          $person['sicil_no'] = $decrypted_sicil;
        }
      } catch (Exception $e) {
        // Keep encrypted value if decryption fails
        error_log("Failed to decrypt sicil_no for personnel: " . $e->getMessage());
      }
    }
  }
  
  // Fixed age distribution query - removed non-existent 'aktif' column, exclude test.bot users and personnel emails
  error_log("Analytics: Starting age distribution query");
  $ageDistribution=$db->executeQuery("SELECT
CASE WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)<25 THEN '18-24'
WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)<35 THEN '25-34'
WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)<45 THEN '35-44'
WHEN YEAR(CURDATE())-YEAR(p.dogum_tarihi)<55 THEN '45-54'
ELSE '55+' END age_group,
COUNT(*) count
FROM personel p
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}
GROUP BY age_group ORDER BY MIN(YEAR(CURDATE())-YEAR(p.dogum_tarihi))")->fetchAll(PDO::FETCH_ASSOC);
  error_log("Analytics: Age distribution query successful, found " . count($ageDistribution) . " records");
  
  error_log("Analytics: All main queries completed successfully");
}catch(Exception $e){
  error_log("Analytics data fetch error: ".$e->getMessage());
  error_log("Analytics data fetch error trace: ".$e->getTraceAsString());
  $personnelStats=$deptStats=$leaveStats=$assetStats=$seniorityData=$ageDistribution=[];
}
ob_start();
?>
<main class="container" id="main-content">
  <!-- Analytics Header -->
  <section class="mb-4" aria-label="Analitik Başlığı"><div class="row"><div class="col-12"><div class="d-flex justify-content-between align-items-center"><h1 class="h2 mb-0"><i class="fa-solid fa-chart-line text-primary me-2" aria-hidden="true"></i>HR Analitik Merkezi</h1><a href="dashboard.php" class="btn btn-outline-primary"><i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Dashboard'a Dön</a></div><p class="text-muted mt-2">Personel ve departman performans analizleri</p></div></div></section>
  <section class="row g-4 mb-4" aria-label="Ana Performans Göstergeleri">
    <div class="col-12 col-md-6 col-lg-3"><div class="card border-0 shadow-medium h-100"><div class="card-body text-center"><div class="display-4 text-primary mb-2"><?=number_format($personnelStats['total_personnel']??0)?></div><h6 class="card-title text-dark">Toplam Personel</h6><small class="text-muted">Aktif çalışanlar</small></div></div></div>
    <div class="col-12 col-md-6 col-lg-3"><div class="card border-0 shadow-medium h-100"><div class="card-body text-center"><div class="row mb-2"><div class="col-6"><div class="display-6 text-primary mb-1"><?=$personnelStats['male_count']??0?></div><small class="text-muted">Erkek</small></div><div class="col-6"><div class="display-6 text-primary mb-1"><?=$personnelStats['female_count']??0?></div><small class="text-muted">Kadın</small></div></div><h6 class="card-title text-dark">Cinsiyet Dağılımı</h6></div></div></div>
    <div class="col-12 col-md-6 col-lg-3"><div class="card border-0 shadow-medium h-100"><div class="card-body text-center"><div class="display-6 text-primary mb-2"><?=round($personnelStats['avg_age']??0,1)?></div><h6 class="card-title text-dark">Ortalama Yaş</h6><small class="text-muted">Yıl</small></div></div></div>
    <div class="col-12 col-md-6 col-lg-3"><div class="card border-0 shadow-medium h-100"><div class="card-body text-center"><?php $t=$leaveStats['total_requests']??0;$r=$t>0?round(($leaveStats['approved_count']??0)/$t*100,1):0;?><div class="display-6 text-primary mb-2">%<?=$r?></div><h6 class="card-title text-dark">İzin Onay Oranı</h6><small class="text-muted">Bu yıl</small></div></div></div>
  </section>
  <section class="row g-4" aria-label="Detaylı Analiz Bölümleri">
    <div class="col-12 col-lg-6"><div class="card border-0 shadow-medium h-100"><div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-users me-2" aria-hidden="true"></i>Personel Demografisi</h5></div><div class="card-body">
      <div class="mb-3"><h6 class="text-dark">Yaş Dağılımı</h6>
        <?php foreach($ageDistribution as $age):?><div class="d-flex justify-content-between align-items-center mb-2"><span class="text-muted"><?=$age['age_group']?></span><div class="progress flex-grow-1 mx-3" style="height:8px;"><?php $m=max(array_column($ageDistribution,'count'));$v=$m>0?$age['count']/$m*100:0;?><div class="progress-bar" style="width:<?=$v?>%"></div></div><span class="text-dark fw-bold"><?=$age['count']?></span></div><?php endforeach;?>
      </div>
      <div class="mb-3"><h6 class="text-dark">Medeni Durum</h6><div class="row text-center"><div class="col-6"><div class="text-primary fw-bold"><?=$personnelStats['married_count']??0?></div><small class="text-muted">Evli</small></div><div class="col-6"><div class="text-primary fw-bold"><?=$personnelStats['single_count']??0?></div><small class="text-muted">Bekar</small></div></div></div>
    </div></div></div>
    <div class="col-12 col-lg-6"><div class="card border-0 shadow-medium h-100"><div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-building me-2" aria-hidden="true"></i>Departman Analizi</h5></div><div class="card-body"><div class="table-responsive"><table class="table table-sm"><thead><tr><th class="text-light">Departman</th><th class="text-light">Personel</th><th class="text-light">Ort. Yaş</th><th class="text-light">example_company Ort. Kıdem</th></tr></thead><tbody><?php foreach(array_slice($deptStats,0,5) as $d):?><tr><td class="text-dark"><?=htmlspecialchars($d['departman_adi'])?></td><td class="text-primary fw-bold"><?=$d['personnel_count']?></td><td class="text-muted"><?php $age = $d['avg_age']; echo $age !== null ? round($age, 1) : '-'; ?></td><td class="text-muted"><?php $seniority = $d['avg_seniority']; echo $seniority !== null ? round($seniority, 1) . ' yıl' : '-'; ?></td></tr><?php endforeach;?></tbody></table></div></div></div></div>
    <div class="col-12"><div class="card border-0 shadow-medium"><div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-calendar-days me-2" aria-hidden="true"></i>İzin Analizi</h5></div><div class="card-body"><div class="row g-3"><div class="col-md-3 text-center"><div class="text-primary fw-bold fs-4"><?=$leaveStats['total_requests']??0?></div><small class="text-muted">Toplam Talep</small></div><div class="col-md-3 text-center"><div class="text-primary fw-bold fs-4"><?=$leaveStats['approved_count']??0?></div><small class="text-muted">Onaylanan</small></div><div class="col-md-3 text-center"><div class="text-muted fw-bold fs-4"><?=$leaveStats['pending_count']??0?></div><small class="text-muted">Bekleyen</small></div><div class="col-md-3 text-center"><div class="text-muted fw-bold fs-4"><?=round($leaveStats['avg_duration']??0,1)?></div><small class="text-muted">Ort. Süre (gün)</small></div></div></div></div></div>
  </section>
  <!-- Other sections below: ACCORDION and Tables. Section minimized: looped blocks, try-catch blocks not unrolled -->
  <section class="row g-4 mt-4" aria-label="Detaylı Veri Bölümleri">
    <div class="col-12"><div class="card border-0 shadow-medium"><div class="card-header"><h5 class="mb-0"><i class="fa-solid fa-list me-2" aria-hidden="true"></i>Detaylı Personel Bilgileri</h5></div><div class="card-body"><div class="accordion" id="personnelDetailsAccordion">
      <?php
      // Registry Numbers - Fixed query to match actual schema using JSON extraction, exclude test.bot users and personnel emails
      try{
        $r=$db->executeQuery("SELECT p.ad,p.soyad,p.sicil_no,d.ad departman_adi,p.createdat
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        
        // Decrypt sicil numbers for display in registry data
        if ($r) {
          foreach($r as &$person) {
            if (!empty($person['sicil_no'])) {
              try {
                $decrypted_sicil = decrypt_sensitive_string($person['sicil_no']);
                if ($decrypted_sicil !== null) {
                  $person['sicil_no'] = $decrypted_sicil;
                }
              } catch (Exception $e) {
                // Keep encrypted value if decryption fails
                error_log("Failed to decrypt sicil_no for personnel: " . $e->getMessage());
              }
            }
          }
        }
      }catch(Exception $e){$r=[];}
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="registryNumbers"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseRegistry" aria-expanded="false" aria-controls="collapseRegistry"><i class="fa-solid fa-id-card me-2 text-primary" aria-hidden="true"></i>Bütün Personel SGK/Sigorta Numaraları</button></h2><div id="collapseRegistry" class="accordion-collapse collapse" aria-labelledby="registryNumbers" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">SGK No</th><th class="text-light">Departman</th><th class="text-light">İşe Başlama</th></tr></thead><tbody><?php if($r)foreach($r as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['sicil_no'])?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td><td class="text-muted"><?=$x['createdat']?date('d.m.Y',strtotime($x['createdat'])):'-'?></td></tr><?php endforeach; if(!$r):?><tr><td colspan="4" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // TC Kimlik Numaraları - exclude test.bot users and personnel emails
      try{
        error_log("Analytics: Starting TC Kimlik query");
        $tcData=$db->executeQuery("SELECT p.ad,p.soyad,p.tc_kimlik_no,d.ad departman_adi,p.createdat
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
LEFT JOIN kullanici k ON p.associated_user_id = k.kullanici_id
LEFT JOIN iletisim i ON p.personelid = i.personelid
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND p.tc_kimlik_no IS NOT NULL AND (k.email IS NULL OR k.email NOT LIKE '%test.bot%')
{$personnel_email_filter}
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: TC Kimlik query successful, found " . count($tcData) . " records");
        
        // Decrypt TC numbers
        if ($tcData) {
          foreach($tcData as &$person) {
            if (!empty($person['tc_kimlik_no'])) {
              try {
                $decrypted_tc = decrypt_sensitive_string($person['tc_kimlik_no']);
                if ($decrypted_tc !== null) {
                  $person['tc_kimlik_no'] = $decrypted_tc;
                }
              } catch (Exception $e) {
                error_log("Failed to decrypt tc_kimlik_no for personnel: " . $e->getMessage());
              }
            }
          }
        }
      }catch(Exception $e){
        error_log("Analytics: TC Kimlik query failed: " . $e->getMessage());
        error_log("Analytics: TC Kimlik query failed with trace: " . $e->getTraceAsString());
        $tcData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="tcNumbers"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTc" aria-expanded="false" aria-controls="collapseTc"><i class="fa-solid fa-id-card me-2 text-primary" aria-hidden="true"></i>Bütün Personel TC Kimlik Numaraları</button></h2><div id="collapseTc" class="accordion-collapse collapse" aria-labelledby="tcNumbers" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">TC Kimlik No</th><th class="text-light">Departman</th><th class="text-light">İşe Başlama</th></tr></thead><tbody><?php if($tcData)foreach($tcData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['tc_kimlik_no'])?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td><td class="text-muted"><?=$x['createdat']?date('d.m.Y',strtotime($x['createdat'])):'-'?></td></tr><?php endforeach; if(!$tcData):?><tr><td colspan="4" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // Pasaport Numaraları
      try{
        error_log("Analytics: Starting Pasaport query");
        $pasaportData=$db->executeQuery("SELECT p.ad,p.soyad,ps.pasaport_no,ps.duzenleme_tarihi,ps.gecerlilik_tarihi,ps.veren_makam,d.ad departman_adi 
FROM personel p 
LEFT JOIN pasaport ps ON p.personelid=ps.personelid 
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED) 
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND ps.pasaport_no IS NOT NULL AND ps.pasaport_no!='' 
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Pasaport query successful, found " . count($pasaportData) . " records");
        
        // Decrypt passport numbers
        if ($pasaportData) {
          foreach($pasaportData as &$person) {
            if (!empty($person['pasaport_no'])) {
              try {
                $decrypted_pasaport = decrypt_sensitive_string($person['pasaport_no']);
                if ($decrypted_pasaport !== null) {
                  $person['pasaport_no'] = $decrypted_pasaport;
                }
              } catch (Exception $e) {
                error_log("Failed to decrypt pasaport_no for personnel: " . $e->getMessage());
              }
            }
          }
        }
      }catch(Exception $e){
        error_log("Analytics: Pasaport query failed: " . $e->getMessage());
        error_log("Analytics: Pasaport query failed with trace: " . $e->getTraceAsString());
        $pasaportData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="pasaportNumbers"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePasaport" aria-expanded="false" aria-controls="collapsePasaport"><i class="fa-solid fa-passport me-2 text-primary" aria-hidden="true"></i>Bütün Personel Pasaport Numaraları</button></h2><div id="collapsePasaport" class="accordion-collapse collapse" aria-labelledby="pasaportNumbers" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Pasaport No</th><th class="text-light">Düzenleme Tarihi</th><th class="text-light">Geçerlilik Tarihi</th><th class="text-light">Veren Makam</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($pasaportData)foreach($pasaportData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['pasaport_no'])?></td><td class="text-muted"><?=$x['duzenleme_tarihi']?date('d.m.Y',strtotime($x['duzenleme_tarihi'])):'-'?></td><td class="text-muted"><?=$x['gecerlilik_tarihi']?date('d.m.Y',strtotime($x['gecerlilik_tarihi'])):'-'?></td><td class="text-muted"><?=htmlspecialchars($x['veren_makam'])?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$pasaportData):?><tr><td colspan="6" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // İlçeler
      try{
        error_log("Analytics: Starting İlçeler query");
        $ilceData=$db->executeQuery("SELECT a.ilce,COUNT(DISTINCT p.personelid) personel_sayisi 
FROM adres a 
JOIN personel p ON a.personelid=p.personelid 
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND a.ilce IS NOT NULL AND a.ilce!='' 
GROUP BY a.ilce 
ORDER BY personel_sayisi DESC 
LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: İlçeler query successful, found " . count($ilceData) . " records");
      }catch(Exception $e){
        error_log("Analytics: İlçeler query failed: " . $e->getMessage());
        error_log("Analytics: İlçeler query failed with trace: " . $e->getTraceAsString());
        $ilceData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="ilceData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseIlce" aria-expanded="false" aria-controls="collapseIlce"><i class="fa-solid fa-map-marker-alt me-2 text-primary" aria-hidden="true"></i>Bütün Personel İlçeleri</button></h2><div id="collapseIlce" class="accordion-collapse collapse" aria-labelledby="ilceData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">İlçe</th><th class="text-light">Personel Sayısı</th></tr></thead><tbody><?php if($ilceData)foreach($ilceData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ilce'])?></td><td class="text-primary fw-bold"><?=$x['personel_sayisi']?></td></tr><?php endforeach; if(!$ilceData):?><tr><td colspan="2" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // Kredi Kartı Detayları
      try{
        error_log("Analytics: Starting Kredi Kartı query");
        $krediKartData=$db->executeQuery("SELECT p.ad,p.soyad,kk.banka_adi,kk.kart_tipi,
CONCAT(LPAD(kk.son_kullanma_ay,2,'0'),'/',kk.son_kullanma_yil) as son_kullanma_tarihi,
kk.kart_adi,d.ad departman_adi
FROM personel p 
INNER JOIN kredi_karti kk ON p.personelid=kk.personelid AND kk.aktif=1
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED) 
WHERE p.mevcut_calisma_durumu='Çalışıyor' 
ORDER BY p.ad,p.soyad,kk.created_at DESC
LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Kredi Kartı query successful, found " . count($krediKartData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Kredi Kartı query failed: " . $e->getMessage());
        error_log("Analytics: Kredi Kartı query failed with trace: " . $e->getTraceAsString());
        $krediKartData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="krediKartData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseKrediKart" aria-expanded="false" aria-controls="collapseKrediKart"><i class="fa-solid fa-credit-card me-2 text-primary" aria-hidden="true"></i>Bütün Personel Kredi Kartı Detayları</button></h2><div id="collapseKrediKart" class="accordion-collapse collapse" aria-labelledby="krediKartData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Banka</th><th class="text-light">Kart Tipi</th><th class="text-light">Son Kullanma</th><th class="text-light">Kart Adı</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($krediKartData)foreach($krediKartData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['banka_adi']??'Belirtilmemiş')?></td><td class="text-muted"><?=htmlspecialchars($x['kart_tipi']??'Belirtilmemiş')?></td><td class="text-warning fw-bold"><?=$x['son_kullanma_tarihi']??'-'?></td><td class="text-info"><?=htmlspecialchars($x['kart_adi']??'Belirtilmemiş')?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$krediKartData):?><tr><td colspan="6" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // Demirbaş Sayıları
      try{
        error_log("Analytics: Starting Demirbaş query");
        
        // Debug: Check zimmet table structure first
        try {
          $debugZimmet = $db->executeQuery("SELECT COUNT(*) as total_zimmet FROM zimmet")->fetch(PDO::FETCH_ASSOC);
          error_log("Analytics: Zimmet table has " . $debugZimmet['total_zimmet'] . " total records");
          
          $debugActiveZimmet = $db->executeQuery("SELECT COUNT(*) as active_zimmet FROM zimmet WHERE iade_tarihi IS NULL")->fetch(PDO::FETCH_ASSOC);
          error_log("Analytics: Active zimmet (iade_tarihi IS NULL) has " . $debugActiveZimmet['active_zimmet'] . " records");
          
          $debugPersonnelZimmet = $db->executeQuery("SELECT COUNT(DISTINCT personelid) as personnel_with_zimmet FROM zimmet")->fetch(PDO::FETCH_ASSOC);
          error_log("Analytics: Personnel with zimmet: " . $debugPersonnelZimmet['personnel_with_zimmet'] . " unique personnel");
        } catch (Exception $e) {
          error_log("Analytics: Debug zimmet query failed: " . $e->getMessage());
        }
        
        $demirbasData=$db->executeQuery("SELECT p.ad,p.soyad,COUNT(z.zimmetid) demirbas_sayisi,d.ad departman_adi
FROM personel p 
LEFT JOIN zimmet z ON p.personelid=z.personelid 
LEFT JOIN demirbas db ON z.demirbasid=db.demirbasid 
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED) 
WHERE p.mevcut_calisma_durumu='Çalışıyor' 
GROUP BY p.personelid,p.ad,p.soyad,d.ad 
ORDER BY demirbas_sayisi DESC,p.ad,p.soyad 
LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Demirbaş query successful, found " . count($demirbasData) . " records");
        
        // Debug: Log some sample data to see what's happening
        if ($demirbasData) {
          error_log("Analytics: Demirbaş sample data - First 3 records:");
          for ($i = 0; $i < min(3, count($demirbasData)); $i++) {
            error_log("Analytics: " . $demirbasData[$i]['ad'] . " " . $demirbasData[$i]['soyad'] . " - Assets: " . $demirbasData[$i]['demirbas_sayisi']);
          }
        }
      }catch(Exception $e){
        error_log("Analytics: Demirbaş query failed: " . $e->getMessage());
        error_log("Analytics: Demirbaş query failed with trace: " . $e->getTraceAsString());
        $demirbasData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="demirbasData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDemirbas" aria-expanded="false" aria-controls="collapseDemirbas"><i class="fa-solid fa-laptop me-2 text-primary" aria-hidden="true"></i>Bütün Personel Demirbaş Sayıları</button></h2><div id="collapseDemirbas" class="accordion-collapse collapse" aria-labelledby="demirbasData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Demirbaş Sayısı</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($demirbasData)foreach($demirbasData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=$x['demirbas_sayisi']?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$demirbasData):?><tr><td colspan="3" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
      
      <?php
      // Kan Grupları
      try{
        error_log("Analytics: Starting Kan Grupları query");
        $kanGrupData=$db->executeQuery("SELECT p.ad,p.soyad,p.kan_grubu,d.ad departman_adi
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND p.kan_grubu IS NOT NULL AND p.kan_grubu!=''
ORDER BY p.kan_grubu, p.ad, p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Kan Grupları query successful, found " . count($kanGrupData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Kan Grupları query failed: " . $e->getMessage());
        error_log("Analytics: Kan Grupları query failed with trace: " . $e->getTraceAsString());
        $kanGrupData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="kanGrupData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseKanGrup" aria-expanded="false" aria-controls="collapseKanGrup"><i class="fa-solid fa-tint me-2 text-primary" aria-hidden="true"></i>Bütün Personel Kan Grupları</button></h2><div id="collapseKanGrup" class="accordion-collapse collapse" aria-labelledby="kanGrupData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Kan Grubu</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($kanGrupData)foreach($kanGrupData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?php
$kan_grup=$x['kan_grubu']??'';
$color='text-danger';
if(strpos($kan_grup,'A+')!==false)$color='text-success';
elseif(strpos($kan_grup,'A-')!==false)$color='text-info';
elseif(strpos($kan_grup,'B+')!==false)$color='text-warning';
elseif(strpos($kan_grup,'B-')!==false)$color='text-primary';
elseif(strpos($kan_grup,'AB+')!==false)$color='text-secondary';
elseif(strpos($kan_grup,'AB-')!==false)$color='text-dark';
elseif(strpos($kan_grup,'0+')!==false||strpos($kan_grup,'O+')!==false)$color='text-success';
elseif(strpos($kan_grup,'0-')!==false||strpos($kan_grup,'O-')!==false)$color='text-danger';
echo '<span class="'.$color.'">'.htmlspecialchars($kan_grup).'</span>';
?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$kanGrupData):?><tr><td colspan="3" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Şirket Hatları Listesi
      try{
        error_log("Analytics: Starting Şirket Hatları query");
        $sirketHatData=$db->executeQuery("SELECT p.ad,p.soyad,
JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.sirket_hatti_var_mi')) as sirket_hatti_var_mi,
JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.sirket_cep_no')) as sirket_cep_no,
d.ad departman_adi
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor'
AND (JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.sirket_hatti_var_mi')) = 'Evet'
     OR JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.sirket_cep_no')) IS NOT NULL)
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Şirket Hatları query successful, found " . count($sirketHatData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Şirket Hatları query failed: " . $e->getMessage());
        error_log("Analytics: Şirket Hatları query failed with trace: " . $e->getTraceAsString());
        $sirketHatData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="sirketHatData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSirketHat" aria-expanded="false" aria-controls="collapseSirketHat"><i class="fa-solid fa-mobile-screen-button me-2 text-primary" aria-hidden="true"></i>Şirket Hatları Listesi</button></h2><div id="collapseSirketHat" class="accordion-collapse collapse" aria-labelledby="sirketHatData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Şirket Hattı Var Mı</th><th class="text-light">Şirket Telefon No</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($sirketHatData)foreach($sirketHatData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?php
$hat_var_mi=$x['sirket_hatti_var_mi']??'Hayır';
$color='text-danger';
if($hat_var_mi=='Evet')$color='text-success';
elseif($hat_var_mi=='Hayır')$color='text-muted';
echo '<span class="'.$color.'">'.htmlspecialchars($hat_var_mi).'</span>';
?></td><td class="text-info fw-bold"><?php
$tel=$x['sirket_cep_no']??'Belirtilmemiş';
if($tel!='Belirtilmemiş' && !empty($tel)){
  echo '<i class="fa-solid fa-phone me-1"></i>'.htmlspecialchars($tel);
}else{
  echo '<span class="text-muted">Belirtilmemiş</span>';
}
?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$sirketHatData):?><tr><td colspan="4" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Personel Maaş Hesapları (Şirket IBAN'ları)
      try{
        error_log("Analytics: Starting Personel Maaş Hesapları query");
        $maasHesapData=$db->executeQuery("SELECT p.ad,p.soyad,
JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.iban_hesap_no')) as iban_hesap_no,
d.ad departman_adi
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor'
AND JSON_EXTRACT(p.freeentry,'$.iban_hesap_no') IS NOT NULL
AND JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.iban_hesap_no')) != ''
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

        // Decrypt company IBAN numbers for display
        foreach($maasHesapData as &$person) {
          // Decrypt company IBAN from personel.freeentry JSON
          if (!empty($person['iban_hesap_no'])) {
            try {
              $decrypted_company_iban = decrypt_sensitive_string($person['iban_hesap_no']);
              if ($decrypted_company_iban !== null) {
                $person['iban_hesap_no'] = $decrypted_company_iban;
              }
            } catch (Exception $e) {
              error_log("Failed to decrypt company IBAN for personnel: " . $e->getMessage());
              $person['iban_hesap_no'] = '***DECRYPTION_FAILED***';
            }
          }
        }

        error_log("Analytics: Personel Maaş Hesapları query successful, found " . count($maasHesapData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Personel Maaş Hesapları query failed: " . $e->getMessage());
        error_log("Analytics: Personel Maaş Hesapları query failed with trace: " . $e->getTraceAsString());
        $maasHesapData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="maasHesapData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMaasHesap" aria-expanded="false" aria-controls="collapseMaasHesap"><i class="fa-solid fa-money-bill-wave me-2 text-primary" aria-hidden="true"></i>Personel Maaş Hesapları</button></h2><div id="collapseMaasHesap" class="accordion-collapse collapse" aria-labelledby="maasHesapData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Şirket IBAN Numarası</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($maasHesapData)foreach($maasHesapData as $x):?><tr><td class="text-dark fw-bold"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary"><?php
$iban = $x['iban_hesap_no'] ?? 'Belirtilmemiş';
if($iban != 'Belirtilmemiş' && !empty($iban) && $iban != '***DECRYPTION_FAILED***'){
  // Format IBAN for better readability
  $iban_formatted = wordwrap($iban, 4, ' ', true);
  echo '<code class="text-primary">' . htmlspecialchars($iban_formatted) . '</code>';
}elseif($iban == '***DECRYPTION_FAILED***'){
  echo '<span class="text-danger"><i class="fa-solid fa-exclamation-triangle me-1"></i>Şifreleme Hatası</span>';
}else{
  echo '<span class="text-muted">Belirtilmemiş</span>';
}
?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$maasHesapData):?><tr><td colspan="3" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Askerlik Durumu
      try{
        error_log("Analytics: Starting Askerlik query");
        $askerlikData=$db->executeQuery("SELECT p.ad,p.soyad,a.askerlik_durumu,a.tecil_tarihi,d.ad departman_adi
FROM personel p
LEFT JOIN askerlik a ON p.personelid=a.personelid
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor'
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Askerlik query successful, found " . count($askerlikData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Askerlik query failed: " . $e->getMessage());
        error_log("Analytics: Askerlik query failed with trace: " . $e->getTraceAsString());
        $askerlikData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="askerlikData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAskerlik" aria-expanded="false" aria-controls="collapseAskerlik"><i class="fa-solid fa-flag me-2 text-primary" aria-hidden="true"></i>Bütün Personel Askerlik Durumu</button></h2><div id="collapseAskerlik" class="accordion-collapse collapse" aria-labelledby="askerlikData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Askerlik Durumu</th><th class="text-light">Tecil Tarihi</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($askerlikData)foreach($askerlikData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?php
$durum=$x['askerlik_durumu']??'Belirtilmemiş';
$color='text-muted';
if($durum=='Tamamlandı')$color='text-success';
elseif($durum=='Muaf')$color='text-info';
elseif($durum=='Tecilli')$color='text-warning';
elseif($durum=='Yapılacak')$color='text-danger';
echo '<span class="'.$color.'">'.htmlspecialchars($durum).'</span>';
?></td><td class="text-muted"><?=$x['tecil_tarihi']?date('d.m.Y',strtotime($x['tecil_tarihi'])):'-'?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$askerlikData):?><tr><td colspan="4" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Eğitim Seviyesi Dağılımı
      try{
        error_log("Analytics: Starting Eğitim query");
        $egitimStats=$db->executeQuery("SELECT JSON_EXTRACT(p.freeentry,'$.egitimler') as egitimler,p.ad,p.soyad,d.ad departman_adi
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND JSON_EXTRACT(p.freeentry,'$.egitimler') IS NOT NULL
ORDER BY p.ad,p.soyad LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

        $educationLevels = [];
        foreach($egitimStats as $person) {
          $egitimler = json_decode($person['egitimler'], true);
          if(is_array($egitimler)) {
            foreach($egitimler as $egitim) {
              $level = $egitim['egitim_seviyesi'] ?? 'Belirtilmemiş';
              $school = $egitim['okul_adi'] ?? 'Belirtilmemiş';
              $department = $egitim['bolum'] ?? 'Belirtilmemiş';
              $graduation = $egitim['mezuniyet_tarihi'] ?? null;

              $key = $level;
              if(!isset($educationLevels[$key])) {
                $educationLevels[$key] = ['count' => 0, 'details' => []];
              }
              $educationLevels[$key]['count']++;
              $educationLevels[$key]['details'][] = [
                'name' => $person['ad'] . ' ' . $person['soyad'],
                'school' => $school,
                'department' => $department,
                'graduation' => $graduation,
                'dept' => $person['departman_adi']
              ];
            }
          }
        }
        error_log("Analytics: Eğitim query successful, found " . count($educationLevels) . " education levels");
      }catch(Exception $e){
        error_log("Analytics: Eğitim query failed: " . $e->getMessage());
        error_log("Analytics: Eğitim query failed with trace: " . $e->getTraceAsString());
        $educationLevels=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="egitimData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseEgitim" aria-expanded="false" aria-controls="collapseEgitim"><i class="fa-solid fa-graduation-cap me-2 text-primary" aria-hidden="true"></i>Eğitim Seviyesi Dağılımı</button></h2><div id="collapseEgitim" class="accordion-collapse collapse" aria-labelledby="egitimData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Eğitim Seviyesi</th><th class="text-light">Personel Sayısı</th><th class="text-light">Detaylar</th></tr></thead><tbody><?php if($educationLevels)foreach($educationLevels as $level => $data):?><tr><td class="text-dark fw-bold"><?=htmlspecialchars($level)?></td><td class="text-primary fw-bold"><?=$data['count']?></td><td class="text-muted"><small><?php
$details = array_slice($data['details'], 0, 3);
foreach($details as $detail) {
  echo htmlspecialchars($detail['name']) . ' (' . htmlspecialchars($detail['school']) . ')';
  if(count($details) > 1) echo '<br>';
}
if(count($data['details']) > 3) echo '<em>... ve ' . (count($data['details']) - 3) . ' kişi daha</em>';
?></small></td></tr><?php endforeach; if(!$educationLevels):?><tr><td colspan="3" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>


      <?php
      // Dil Yetkinlikleri
      try{
        error_log("Analytics: Starting Dil query");
        $dilData=$db->executeQuery("SELECT p.ad,p.soyad,d.dil,d.seviye,d.freeentry,
JSON_UNQUOTE(JSON_EXTRACT(d.freeentry,'$.sertifika')) as sertifika,
dept.ad departman_adi
FROM personel p
INNER JOIN dil d ON p.personelid=d.personelid
LEFT JOIN departman dept ON dept.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor'
ORDER BY p.ad,p.soyad,d.dil LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Dil query successful, found " . count($dilData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Dil query failed: " . $e->getMessage());
        error_log("Analytics: Dil query failed with trace: " . $e->getTraceAsString());
        $dilData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="dilData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDil" aria-expanded="false" aria-controls="collapseDil"><i class="fa-solid fa-language me-2 text-primary" aria-hidden="true"></i>Bütün Personel Dil Yetkinlikleri</button></h2><div id="collapseDil" class="accordion-collapse collapse" aria-labelledby="dilData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Dil</th><th class="text-light">Seviye</th><th class="text-light">Sertifika</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($dilData)foreach($dilData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['dil'])?></td><td class="text-info"><?php
$seviye=$x['seviye']??'';
$color='text-muted';
if(strpos(strtolower($seviye),'ileri')!==false||strpos(strtolower($seviye),'advanced')!==false||strpos(strtolower($seviye),'çok iyi')!==false)$color='text-success';
elseif(strpos(strtolower($seviye),'orta')!==false||strpos(strtolower($seviye),'intermediate')!==false||strpos(strtolower($seviye),'iyi')!==false)$color='text-warning';
elseif(strpos(strtolower($seviye),'baslangic')!==false||strpos(strtolower($seviye),'beginner')!==false)$color='text-danger';
echo '<span class="'.$color.'">'.htmlspecialchars($seviye).'</span>';
?></td><td class="text-warning"><?=htmlspecialchars($x['sertifika']??'Belirtilmemiş')?></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$dilData):?><tr><td colspan="5" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Çalışma Türü Dağılımı
      try{
        error_log("Analytics: Starting Çalışma Türü query");
        $calismaTuruData=$db->executeQuery("SELECT JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.calisma_sekli')) as calisma_sekli,
COUNT(*) personel_sayisi
FROM personel p
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND JSON_EXTRACT(p.freeentry,'$.calisma_sekli') IS NOT NULL
AND JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.calisma_sekli')) != ''
GROUP BY JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.calisma_sekli'))
ORDER BY personel_sayisi DESC")->fetchAll(PDO::FETCH_ASSOC);
        error_log("Analytics: Çalışma Türü query successful, found " . count($calismaTuruData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Çalışma Türü query failed: " . $e->getMessage());
        error_log("Analytics: Çalışma Türü query failed with trace: " . $e->getTraceAsString());
        $calismaTuruData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="calismaTuruData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCalismaTuru" aria-expanded="false" aria-controls="collapseCalismaTuru"><i class="fa-solid fa-briefcase me-2 text-primary" aria-hidden="true"></i>Çalışma Türü Dağılımı</button></h2><div id="collapseCalismaTuru" class="accordion-collapse collapse" aria-labelledby="calismaTuruData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Çalışma Türü</th><th class="text-light">Personel Sayısı</th></tr></thead><tbody><?php if($calismaTuruData)foreach($calismaTuruData as $x):?><tr><td class="text-dark fw-bold"><?=htmlspecialchars($x['calisma_sekli']??'Belirtilmemiş')?></td><td class="text-primary fw-bold"><?=$x['personel_sayisi']?></td></tr><?php endforeach; if(!$calismaTuruData):?><tr><td colspan="2" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>

      <?php
      // Acil Durum İletişim Bilgileri
      try{
        error_log("Analytics: Starting Acil Durum query");
        $acilDurumData=$db->executeQuery("SELECT p.ad,p.soyad,p.freeentry,d.ad departman_adi
FROM personel p
LEFT JOIN departman d ON d.departmanid=CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry,'$.department_id')) AS UNSIGNED)
WHERE p.mevcut_calisma_durumu='Çalışıyor' AND JSON_EXTRACT(p.freeentry,'$.acil_durum_data') IS NOT NULL
ORDER BY p.ad,p.soyad LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);

        // Process emergency contact data from JSON
        foreach($acilDurumData as &$person) {
          $freeentry = json_decode($person['freeentry'], true);
          $acilData = $freeentry['acil_durum_data'] ?? [];
          if(is_array($acilData) && !empty($acilData)) {
            $firstContact = $acilData[0]; // Get first emergency contact
            $person['acil_kisi_adi'] = $firstContact['ad_soyad'] ?? 'Belirtilmemiş';
            $person['yakinlik'] = $firstContact['yakinlik'] ?? 'Belirtilmemiş';
            $person['acil_telefon'] = $firstContact['telefon'] ?? 'Belirtilmemiş';
            $person['acil_adres'] = $firstContact['adres'] ?? 'Belirtilmemiş';
          } else {
            $person['acil_kisi_adi'] = 'Belirtilmemiş';
            $person['yakinlik'] = 'Belirtilmemiş';
            $person['acil_telefon'] = 'Belirtilmemiş';
            $person['acil_adres'] = 'Belirtilmemiş';
          }
          unset($person['freeentry']); // Remove freeentry from display
        }

        error_log("Analytics: Acil Durum query successful, found " . count($acilDurumData) . " records");
      }catch(Exception $e){
        error_log("Analytics: Acil Durum query failed: " . $e->getMessage());
        error_log("Analytics: Acil Durum query failed with trace: " . $e->getTraceAsString());
        $acilDurumData=[];
      }
      ?>
      <div class="accordion-item border-0 mb-2"><h2 class="accordion-header" id="acilDurumData"><button class="accordion-button collapsed bg-light text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAcilDurum" aria-expanded="false" aria-controls="collapseAcilDurum"><i class="fa-solid fa-phone me-2 text-primary" aria-hidden="true"></i>Acil Durum İletişim Bilgileri</button></h2><div id="collapseAcilDurum" class="accordion-collapse collapse" aria-labelledby="acilDurumData" data-bs-parent="#personnelDetailsAccordion"><div class="accordion-body"><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th class="text-light">Ad Soyad</th><th class="text-light">Acil Kişi</th><th class="text-light">Yakınlık</th><th class="text-light">Telefon</th><th class="text-light">Adres</th><th class="text-light">Departman</th></tr></thead><tbody><?php if($acilDurumData)foreach($acilDurumData as $x):?><tr><td class="text-dark"><?=htmlspecialchars($x['ad'].' '.$x['soyad'])?></td><td class="text-primary fw-bold"><?=htmlspecialchars($x['acil_kisi_adi']??'Belirtilmemiş')?></td><td class="text-info"><?=htmlspecialchars($x['yakinlik']??'Belirtilmemiş')?></td><td class="text-success fw-bold"><?=htmlspecialchars($x['acil_telefon']??'Belirtilmemiş')?></td><td class="text-muted"><small><?=htmlspecialchars(substr($x['acil_adres']??'Belirtilmemiş',0,50)).(strlen($x['acil_adres']??'')>50?'...':'')?></small></td><td class="text-muted"><?=htmlspecialchars($x['departman_adi']??'Belirtilmemiş')?></td></tr><?php endforeach; if(!$acilDurumData):?><tr><td colspan="6" class="text-muted">Veri yüklenirken hata oluştu</td></tr><?php endif;?></tbody></table></div></div></div></div>
</div></div></div>
  </section>
  
  <!-- User Behavior Analytics Button -->
  <?php if(in_array('view_sensitive_user_statistics_hr', $p) || in_array('Administrator', $p)): ?>
  <div class="text-center mb-5 mt-4">
    <a href="user_behavior_analytics.php" class="btn btn-primary btn-lg">
      <i class="fa-solid fa-user me-2" aria-hidden="true"></i>
      Kullanıcı Davranış Analitikleri
    </a>
  </div>
  <?php endif; ?>
</main>
<?php
error_log("Analytics: Accordion section rendering completed successfully");
?>
<script>
document.addEventListener('DOMContentLoaded',function(){console.log('Analytics page loaded successfully');});
</script>
<?php
$content=ob_get_clean();
log_user_action('PAGE_RENDER',['page'=>'analytics','description'=>'Analytics page content prepared']);
try{
  render_full_page('HR Analitik Merkezi',$content,1,'dashboard.php',1,$right_content,'container','','');
  log_user_action('PAGE_RENDER_SUCCESS',['page'=>'analytics','description'=>'Analytics page rendered successfully']);
}catch(Exception $e){
  error_log("Analytics render error: ".$e->getMessage());
  echo "<!DOCTYPE html><html lang='tr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Analytics Error - YUNUS ERP HR</title><link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' integrity='sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH' crossorigin='anonymous'><link rel='stylesheet' href='../assets/css/palette.css'></head><body><main class='container'><article class='card'><header><hgroup><h1><i class='fa-solid fa-exclamation-triangle' aria-hidden='true'></i> Analytics Hatası</h1><p>Analytics sayfası yüklenirken bir hata oluştu. Lütfen tekrar deneyin.</p></hgroup></header><div class='action-buttons'><a href='analytics.php' role='button' class='btn btn-primary'><i class='fa-solid fa-redo' aria-hidden='true'></i> Tekrar Dene</a></div></article></main></body></html>";
}
?>
