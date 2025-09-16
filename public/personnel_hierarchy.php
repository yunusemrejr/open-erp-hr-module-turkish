<?php
/**
 * Personnel Hierarchy Management Page
 * Displays and manages organizational hierarchy
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/PersonnelHierarchy.php';
require_once __DIR__ . '/../includes/header.php';

$config = Config::getInstance();

session_start();

// Authentication check
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    $currentUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    $redirectUrl = $config->getAuthUrlWithParams(['redirect' => $currentUrl]);
    header('Location: ' . $redirectUrl);
    exit;
}

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$canViewHierarchy = $hasAdmin || in_array('view_hierarchy_hr', $permissions ?? []);
$canAssignManager = $hasAdmin || in_array('assign_manager_hr', $permissions ?? []);
$canEditHierarchy = $hasAdmin || in_array('edit_hierarchy_hr', $permissions ?? []);

if (!$canViewHierarchy) {
    header('Location: personnel_list.php');
    exit;
}

// Initialize hierarchy manager
$hierarchyManager = new PersonnelHierarchy();

// Handle manager assignment
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAssignManager) {
    if (isset($_POST['action']) && $_POST['action'] === 'assign_manager') {
        $employeeId = (int)$_POST['employee_id'];
        $managerId = !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null;
        
        if ($managerId) {
            if ($hierarchyManager->assignManager($employeeId, $managerId)) {
                $message = 'Yönetici başarıyla atandı.';
                $messageType = 'success';
            } else {
                $message = 'Yönetici atanırken bir hata oluştu.';
                $messageType = 'danger';
            }
        } else {
            if ($hierarchyManager->removeManager($employeeId)) {
                $message = 'Yönetici ataması kaldırıldı.';
                $messageType = 'success';
            } else {
                $message = 'Yönetici ataması kaldırılırken bir hata oluştu.';
                $messageType = 'danger';
            }
        }
    }
}

// Check if user wants to see inactive personnel
$showInactive = isset($_GET['show_inactive']) && $_GET['show_inactive'] === '1';

// Get organizational tree
$organizationalTree = $hierarchyManager->getOrganizationalTree($showInactive);

// Build header buttons
$header_buttons = [
    [
        'href' => 'personnel_list.php',
        'icon' => 'fa-arrow-left',
        'class' => 'btn btn-link text-light p-0 me-2',
        'title' => 'Personel listesine dön'
    ]
];

$right_content = build_header_content($header_buttons);

// Start page buffer
ob_start();
?>

<!-- Page Header -->
<div class="card mb-4" aria-label="Sayfa Başlığı">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h1 class="h4 mb-1">
                    <i class="fa-solid fa-sitemap me-2" aria-hidden="true"></i>
                    Organizasyon Hiyerarşisi
                </h1>
                <p class="mb-0">Personel yönetici atamaları ve organizasyon yapısı</p>
            </div>
            <div>
                <?php if (!$showInactive): ?>
                    <a href="?show_inactive=1" class="btn btn-outline-secondary">
                        <i class="fa-solid fa-eye me-1"></i>
                        Eski Personelleri de Göster
                    </a>
                <?php else: ?>
                    <a href="?" class="btn btn-outline-primary">
                        <i class="fa-solid fa-eye-slash me-1"></i>
                        Sadece Aktif Personelleri Göster
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
    <i class="fa-solid fa-<?= $messageType === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
</div>
<?php endif; ?>

<!-- Hierarchy Tree -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">
            <i class="fa-solid fa-sitemap me-2"></i>
            Organizasyon Ağacı
        </h5>
    </div>
    <div class="card-body">
        <?php if (empty($organizationalTree)): ?>
            <div class="text-center text-muted py-4">
                <i class="fa-solid fa-sitemap fa-3x mb-3"></i>
                <p>Henüz organizasyon hiyerarşisi oluşturulmamış.</p>
            </div>
        <?php else: ?>
            <div class="hierarchy-tree">
                <?php foreach ($organizationalTree as $employee): ?>
                    <?= renderEmployeeNode($employee, 0, $canAssignManager, $hierarchyManager) ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$showInactive): ?>
                <?php
                // Get count of inactive employees
                $inactiveTree = $hierarchyManager->getOrganizationalTree(true);
                $inactiveCount = 0;
                function countInactiveEmployees($employees) {
                    $count = 0;
                    foreach ($employees as $employee) {
                        $isInactive = isset($employee['mevcut_calisma_durumu']) && 
                                      $employee['mevcut_calisma_durumu'] !== 'Çalışıyor' && 
                                      $employee['mevcut_calisma_durumu'] !== 'Deneme Süresinde' && 
                                      !empty($employee['mevcut_calisma_durumu']);
                        if ($isInactive) $count++;
                        if (!empty($employee['subordinates'])) {
                            $count += countInactiveEmployees($employee['subordinates']);
                        }
                    }
                    return $count;
                }
                $inactiveCount = countInactiveEmployees($inactiveTree);
                ?>
                <?php if ($inactiveCount > 0): ?>
                    <div class="text-center mt-3">
                        <small class="text-muted">
                            <i class="fa-solid fa-info-circle me-1"></i>
                            <?= $inactiveCount ?> eski personel gizli. 
                            <a href="?show_inactive=1" class="text-primary">Göstermek için tıklayın</a>
                        </small>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Manager Assignment Modal -->
<?php if ($canAssignManager): ?>
<div class="modal fade" id="assignManagerModal" tabindex="-1" aria-labelledby="assignManagerModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="assignManagerModalLabel">Yönetici Ata</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="assign_manager">
                    <input type="hidden" name="employee_id" id="employee_id">
                    
                    <div class="mb-3">
                        <label for="employee_name" class="form-label">Personel</label>
                        <input type="text" class="form-control" id="employee_name" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label for="manager_id" class="form-label">Yönetici</label>
                        <select class="form-select" name="manager_id" id="manager_id">
                            <option value="">Yönetici yok</option>
                        </select>
                        <div class="form-text">Mevcut personel listesinden seçin</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Ata</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>


<script>
document.addEventListener('DOMContentLoaded', function() {
    // Handle assign manager button clicks
    document.querySelectorAll('.assign-manager-btn').forEach(button => {
        button.addEventListener('click', function() {
            const employeeId = this.dataset.employeeId;
            const employeeName = this.dataset.employeeName;
            
            document.getElementById('employee_id').value = employeeId;
            document.getElementById('employee_name').value = employeeName;
            
            // Load available managers
            loadAvailableManagers(employeeId);
            
            // Show modal
            new bootstrap.Modal(document.getElementById('assignManagerModal')).show();
        });
    });
    
    // Load available managers for assignment
    function loadAvailableManagers(employeeId) {
        fetch('personnel_hierarchy_api.php?action=get_available_managers&employee_id=' + employeeId)
            .then(response => response.json())
            .then(data => {
                const select = document.getElementById('manager_id');
                select.innerHTML = '<option value="">Yönetici yok</option>';
                
                data.forEach(manager => {
                    const option = document.createElement('option');
                    option.value = manager.personelid;
                    option.textContent = manager.ad + ' ' + manager.soyad + ' (' + (manager.departman_adi || 'Departman yok') + ')';
                    select.appendChild(option);
                });
            })
            .catch(error => {
                console.error('Error loading managers:', error);
            });
    }
    
    // Handle subordinates toggle - use event delegation for dynamically created elements
    document.addEventListener('click', function(e) {
        // Check if the clicked element or any of its parents is a subordinates-toggle button
        const button = e.target.closest('.subordinates-toggle');
        
        if (button) {
            console.log('Subordinates toggle button clicked');
            e.preventDefault(); // Prevent any default behavior
            e.stopPropagation(); // Stop event bubbling
            
            const icon = button.querySelector('i');
            
            // Debug the DOM structure
            console.log('Button parent:', button.parentElement);
            console.log('Button parent next sibling:', button.parentElement.nextElementSibling);
            console.log('Button parent next sibling classes:', button.parentElement.nextElementSibling ? button.parentElement.nextElementSibling.classList.toString() : 'null');
            
            // Find the subordinates div - try multiple approaches
            let subordinatesDiv = button.parentElement.nextElementSibling;
            
            // If not found as next sibling, search within the same parent container
            if (!subordinatesDiv || !subordinatesDiv.classList.contains('subordinates')) {
                const parentContainer = button.parentElement.parentElement;
                subordinatesDiv = parentContainer.querySelector('.subordinates');
            }
            
            // If still not found, search in the entire employee node
            if (!subordinatesDiv || !subordinatesDiv.classList.contains('subordinates')) {
                const employeeNode = button.closest('.employee-node');
                subordinatesDiv = employeeNode.querySelector('.subordinates');
            }
            
            console.log('Button:', button);
            console.log('Icon:', icon);
            console.log('Subordinates div:', subordinatesDiv);
            console.log('Subordinates div classes:', subordinatesDiv ? subordinatesDiv.classList.toString() : 'null');
            
            // Add null check to prevent errors
            if (subordinatesDiv && subordinatesDiv.classList.contains('subordinates') && icon) {
                console.log('All elements found, toggling...');
                if (subordinatesDiv.style.display === 'none' || subordinatesDiv.style.display === '') {
                    subordinatesDiv.style.display = 'block';
                    icon.className = 'fa-solid fa-chevron-down';
                    console.log('Showing subordinates');
                } else {
                    subordinatesDiv.style.display = 'none';
                    icon.className = 'fa-solid fa-chevron-right';
                    console.log('Hiding subordinates');
                }
            } else {
                console.log('Missing elements - subordinatesDiv:', !!subordinatesDiv, 'has subordinates class:', subordinatesDiv ? subordinatesDiv.classList.contains('subordinates') : false, 'icon:', !!icon);
            }
        }
    });
});
</script>

<?php
// Function to render employee node recursively
function renderEmployeeNode($employee, $level, $canAssignManager, $hierarchyManager) {
    $subordinates = $employee['subordinates'] ?? [];
    $hasSubordinates = !empty($subordinates);
    
    // Check if employee is inactive
    $isInactive = isset($employee['mevcut_calisma_durumu']) && 
                  $employee['mevcut_calisma_durumu'] !== 'Çalışıyor' && 
                  $employee['mevcut_calisma_durumu'] !== 'Deneme Süresinde' && 
                  !empty($employee['mevcut_calisma_durumu']);
    
    // Determine background and border classes based on level
    $bgClass = 'bg-pure-white';
    $borderClass = 'border-primary-blue';
    $marginClass = '';
    $opacityClass = $isInactive ? 'opacity-50' : '';
    
    if ($level === 0) {
        $bgClass = 'bg-light';
        $borderClass = 'border-primary-blue';
    } elseif ($level === 1) {
        $bgClass = 'bg-light';
        $borderClass = 'border-dark-navy';
        $marginClass = 'ms-4';
    } elseif ($level === 2) {
        $bgClass = 'bg-light';
        $borderClass = 'border-medium-gray';
        $marginClass = 'ms-5';
    } else {
        $bgClass = 'bg-light';
        $borderClass = 'border-light-gray';
        $marginClass = 'ms-5';
    }
    
    $html = '<div class="card mb-3 ' . $bgClass . ' ' . $borderClass . ' ' . $marginClass . ' ' . $opacityClass . '">';
    $html .= '<div class="card-body">';
    $html .= '<div class="d-flex justify-content-between align-items-center">';
    $html .= '<div class="employee-details">';
    $html .= '<h6 class="mb-1 text-dark-navy">' . htmlspecialchars($employee['ad'] . ' ' . $employee['soyad']) . '</h6>';
    $html .= '<small class="text-muted">' . htmlspecialchars($employee['departman_adi'] ?? 'Departman yok') . '</small>';
    
    // Add status badge for inactive employees
    if ($isInactive) {
        $html .= '<span class="badge bg-medium-gray text-pure-white ms-2">' . htmlspecialchars($employee['mevcut_calisma_durumu']) . '</span>';
    } else {
        $html .= '<span class="badge bg-primary-blue text-pure-white ms-2">Seviye ' . $level . '</span>';
    }
    
    $html .= '</div>';
    
    if ($canAssignManager) {
        $html .= '<div class="d-flex gap-2">';
        $html .= '<button type="button" class="btn btn-sm btn-outline-primary assign-manager-btn" ';
        $html .= 'data-employee-id="' . $employee['personelid'] . '" ';
        $html .= 'data-employee-name="' . htmlspecialchars($employee['ad'] . ' ' . $employee['soyad']) . '">';
        $html .= '<i class="fa-solid fa-user-plus me-1"></i>Yönetici Ata</button>';
        $html .= '</div>';
    }
    
    $html .= '</div>';
    
    if ($hasSubordinates) {
        $html .= '<div class="mt-3">';
        $html .= '<button class="btn btn-outline-secondary btn-sm subordinates-toggle" type="button">';
        $html .= '<i class="fa-solid fa-chevron-right me-1"></i>';
        $html .= '<span>' . count($subordinates) . ' alt personel</span>';
        $html .= '</button>';
        $html .= '<div class="subordinates mt-2" style="display: none;">';
        
        foreach ($subordinates as $subordinate) {
            $html .= renderEmployeeNode($subordinate, $level + 1, $canAssignManager, $hierarchyManager);
        }
        
        $html .= '</div>';
        $html .= '</div>';
    }
    
    $html .= '</div>';
    $html .= '</div>';
    
    return $html;
}

$content = ob_get_clean();

// Render the full page
render_full_page(
    'Organizasyon Hiyerarşisi',
    $content,
    true,
    'personnel_list.php',
    true,
    $right_content,
    'container-fluid'
);
?>
