<?php
/**
 * Personnel Hierarchy API Endpoint
 * Handles AJAX requests for hierarchy management
 */

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/PersonnelHierarchy.php';

$config = Config::getInstance();

session_start();

// Authentication check
if (!isset($_SESSION['employee_id'], $_SESSION['permissions'], $_SESSION['loggedIn'], $_SESSION['authenticated']) ||
    $_SESSION['loggedIn'] !== true || $_SESSION['authenticated'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$employee_id = $_SESSION['employee_id'];
$permissions = $_SESSION['permissions'];
$hasAdmin = in_array('Administrator', $permissions ?? []);
$canViewHierarchy = $hasAdmin || in_array('view_hierarchy_hr', $permissions ?? []);
$canAssignManager = $hasAdmin || in_array('assign_manager_hr', $permissions ?? []);

if (!$canViewHierarchy) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

// Set JSON header
header('Content-Type: application/json');

try {
    $hierarchyManager = new PersonnelHierarchy();
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_available_managers':
            if (!$canAssignManager) {
                throw new Exception('Permission denied');
            }
            
            $employeeId = (int)($_GET['employee_id'] ?? 0);
            if (!$employeeId) {
                throw new Exception('Employee ID required');
            }
            
            $managers = $hierarchyManager->getAvailableManagers($employeeId);
            echo json_encode($managers);
            break;
            
        case 'get_employee_hierarchy':
            $employeeId = (int)($_GET['employee_id'] ?? 0);
            if (!$employeeId) {
                throw new Exception('Employee ID required');
            }
            
            $hierarchy = $hierarchyManager->getHierarchy($employeeId);
            echo json_encode($hierarchy);
            break;
            
        case 'get_organizational_tree':
            $tree = $hierarchyManager->getOrganizationalTree();
            echo json_encode($tree);
            break;
            
        case 'assign_manager':
            if (!$canAssignManager) {
                throw new Exception('Permission denied');
            }
            
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method not allowed');
            }
            
            $employeeId = (int)($_POST['employee_id'] ?? 0);
            $managerId = !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null;
            
            if (!$employeeId) {
                throw new Exception('Employee ID required');
            }
            
            if ($managerId) {
                $result = $hierarchyManager->assignManager($employeeId, $managerId);
            } else {
                $result = $hierarchyManager->removeManager($employeeId);
            }
            
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Manager assignment updated']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update manager assignment']);
            }
            break;
            
        case 'validate_manager_assignment':
            if (!$canAssignManager) {
                throw new Exception('Permission denied');
            }
            
            $employeeId = (int)($_GET['employee_id'] ?? 0);
            $managerId = (int)($_GET['manager_id'] ?? 0);
            
            if (!$employeeId || !$managerId) {
                throw new Exception('Employee ID and Manager ID required');
            }
            
            $isValid = $hierarchyManager->validateManagerAssignment($employeeId, $managerId);
            echo json_encode(['valid' => $isValid]);
            break;
            
        default:
            throw new Exception('Invalid action');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
