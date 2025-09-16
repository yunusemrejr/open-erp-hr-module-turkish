<?php
/**
 * Personnel Hierarchy Management Class
 * Handles manager assignment and organizational hierarchy operations
 * Implements binary tree logic for manager relationships
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Logger.php';

class PersonnelHierarchy {
    private $pdo;
    private $logger;
    
    public function __construct() {
        $dbManager = DatabaseManager::getInstance();
        $this->pdo = $dbManager->getConnection('main');
        $this->logger = Logger::getInstance();
    }
    
    /**
     * Assign a manager to an employee
     * @param int $employeeId Employee ID
     * @param int $managerId Manager ID (must be actual employee)
     * @return bool Success status
     */
    public function assignManager($employeeId, $managerId) {
        try {
            // Validate the assignment
            if (!$this->validateManagerAssignment($employeeId, $managerId)) {
                return false;
            }
            
            // Update the manager assignment
            $stmt = $this->pdo->prepare("UPDATE personel SET manager_id = ? WHERE personelid = ?");
            $result = $stmt->execute([$managerId, $employeeId]);
            
            if ($result) {
                $this->logger->info("Manager assigned", [
                    'employee_id' => $employeeId,
                    'manager_id' => $managerId,
                    'action' => 'assign_manager'
                ]);
            }
            
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Error assigning manager", [
                'employee_id' => $employeeId,
                'manager_id' => $managerId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Remove manager assignment (set to NULL)
     * @param int $employeeId Employee ID
     * @return bool Success status
     */
    public function removeManager($employeeId) {
        try {
            $stmt = $this->pdo->prepare("UPDATE personel SET manager_id = NULL WHERE personelid = ?");
            $result = $stmt->execute([$employeeId]);
            
            if ($result) {
                $this->logger->info("Manager removed", [
                    'employee_id' => $employeeId,
                    'action' => 'remove_manager'
                ]);
            }
            
            return $result;
        } catch (Exception $e) {
            $this->logger->error("Error removing manager", [
                'employee_id' => $employeeId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Get direct manager of an employee
     * @param int $employeeId Employee ID
     * @return array|null Manager data or null
     */
    public function getManager($employeeId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT p.personelid, p.ad, p.soyad, p.freeentry, d.ad as departman_adi
                FROM personel p 
                LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
                WHERE p.personelid = (
                    SELECT manager_id FROM personel WHERE personelid = ?
                )
            ");
            $stmt->execute([$employeeId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $this->logger->error("Error getting manager", [
                'employee_id' => $employeeId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * Get all direct subordinates of a manager
     * @param int $managerId Manager ID
     * @return array List of subordinates
     */
    public function getSubordinates($managerId, $includeInactive = false) {
        try {
            $sql = "
                SELECT p.personelid, p.ad, p.soyad, p.freeentry, p.mevcut_calisma_durumu, d.ad as departman_adi
                FROM personel p 
                LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
                WHERE p.manager_id = ?
            ";
            
            if (!$includeInactive) {
                $sql .= " AND (p.mevcut_calisma_durumu = 'Çalışıyor' OR p.mevcut_calisma_durumu = 'Deneme Süresinde' OR p.mevcut_calisma_durumu IS NULL)";
            }
            
            $sql .= " ORDER BY p.ad, p.soyad";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$managerId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $this->logger->error("Error getting subordinates", [
                'manager_id' => $managerId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Get complete hierarchy tree for an employee (all levels up and down)
     * @param int $employeeId Employee ID
     * @return array Hierarchy tree structure
     */
    public function getHierarchy($employeeId) {
        try {
            $hierarchy = [
                'employee' => $this->getEmployeeData($employeeId),
                'manager' => $this->getManager($employeeId),
                'subordinates' => $this->getSubordinates($employeeId),
                'all_managers' => $this->getAllManagers($employeeId),
                'all_subordinates' => $this->getAllSubordinates($employeeId)
            ];
            
            return $hierarchy;
        } catch (Exception $e) {
            $this->logger->error("Error getting hierarchy", [
                'employee_id' => $employeeId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Get all managers in the chain (manager's manager, etc.)
     * @param int $employeeId Employee ID
     * @return array List of all managers up the chain
     */
    public function getAllManagers($employeeId) {
        $managers = [];
        $currentId = $employeeId;
        $visited = []; // Prevent infinite loops
        
        while ($currentId && !in_array($currentId, $visited)) {
            $visited[] = $currentId;
            $manager = $this->getManager($currentId);
            if ($manager) {
                $managers[] = $manager;
                $currentId = $manager['personelid'];
            } else {
                break;
            }
        }
        
        return $managers;
    }
    
    /**
     * Get all subordinates in the chain (recursive)
     * @param int $managerId Manager ID
     * @return array List of all subordinates
     */
    public function getAllSubordinates($managerId) {
        $allSubordinates = [];
        $directSubordinates = $this->getSubordinates($managerId);
        
        foreach ($directSubordinates as $subordinate) {
            $allSubordinates[] = $subordinate;
            $subordinateSubordinates = $this->getAllSubordinates($subordinate['personelid']);
            $allSubordinates = array_merge($allSubordinates, $subordinateSubordinates);
        }
        
        return $allSubordinates;
    }
    
    /**
     * Get complete organizational tree
     * @param bool $includeInactive Whether to include inactive employees
     * @return array Complete organizational hierarchy
     */
    public function getOrganizationalTree($includeInactive = false) {
        try {
            // Get all employees without managers (top-level)
            $sql = "
                SELECT p.personelid, p.ad, p.soyad, p.freeentry, p.mevcut_calisma_durumu, d.ad as departman_adi
                FROM personel p 
                LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
                WHERE p.manager_id IS NULL
            ";
            
            if (!$includeInactive) {
                $sql .= " AND (p.mevcut_calisma_durumu = 'Çalışıyor' OR p.mevcut_calisma_durumu = 'Deneme Süresinde' OR p.mevcut_calisma_durumu IS NULL)";
            }
            
            $sql .= " ORDER BY p.ad, p.soyad";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            $topLevel = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Build tree structure
            $tree = [];
            foreach ($topLevel as $employee) {
                $tree[] = $this->buildEmployeeNode($employee, $includeInactive);
            }
            
            return $tree;
        } catch (Exception $e) {
            $this->logger->error("Error getting organizational tree", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Build employee node with subordinates
     * @param array $employee Employee data
     * @param bool $includeInactive Whether to include inactive employees
     * @return array Employee node with subordinates
     */
    private function buildEmployeeNode($employee, $includeInactive = false) {
        $subordinates = $this->getSubordinates($employee['personelid'], $includeInactive);
        $employee['subordinates'] = [];
        
        foreach ($subordinates as $subordinate) {
            $employee['subordinates'][] = $this->buildEmployeeNode($subordinate, $includeInactive);
        }
        
        return $employee;
    }
    
    /**
     * Get employee data
     * @param int $employeeId Employee ID
     * @return array|null Employee data
     */
    private function getEmployeeData($employeeId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT p.personelid, p.ad, p.soyad, p.freeentry, d.ad as departman_adi
                FROM personel p 
                LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
                WHERE p.personelid = ?
            ");
            $stmt->execute([$employeeId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return null;
        }
    }
    
    /**
     * Validate manager assignment
     * @param int $employeeId Employee ID
     * @param int $managerId Manager ID
     * @return bool Validation result
     */
    public function validateManagerAssignment($employeeId, $managerId) {
        // Check if employee exists
        if (!$this->employeeExists($employeeId)) {
            $this->logger->warning("Employee does not exist", ['employee_id' => $employeeId]);
            return false;
        }
        
        // Check if manager exists
        if (!$this->employeeExists($managerId)) {
            $this->logger->warning("Manager does not exist", ['manager_id' => $managerId]);
            return false;
        }
        
        // Check for self-assignment
        if ($employeeId == $managerId) {
            $this->logger->warning("Cannot assign employee as their own manager", [
                'employee_id' => $employeeId
            ]);
            return false;
        }
        
        // Check for circular reference
        if ($this->wouldCreateCircularReference($employeeId, $managerId)) {
            $this->logger->warning("Assignment would create circular reference", [
                'employee_id' => $employeeId,
                'manager_id' => $managerId
            ]);
            return false;
        }
        
        return true;
    }
    
    /**
     * Check if employee exists
     * @param int $employeeId Employee ID
     * @return bool
     */
    private function employeeExists($employeeId) {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM personel WHERE personelid = ?");
        $stmt->execute([$employeeId]);
        return $stmt->fetchColumn() > 0;
    }
    
    /**
     * Check if assignment would create circular reference
     * @param int $employeeId Employee ID
     * @param int $managerId Manager ID
     * @return bool
     */
    private function wouldCreateCircularReference($employeeId, $managerId) {
        $currentId = $managerId;
        $visited = [];
        
        while ($currentId && !in_array($currentId, $visited)) {
            if ($currentId == $employeeId) {
                return true; // Circular reference detected
            }
            $visited[] = $currentId;
            
            $stmt = $this->pdo->prepare("SELECT manager_id FROM personel WHERE personelid = ?");
            $stmt->execute([$currentId]);
            $currentId = $stmt->fetchColumn();
        }
        
        return false;
    }
    
    /**
     * Get available managers for assignment (excluding current employee and their subordinates)
     * @param int $employeeId Employee ID
     * @return array Available managers
     */
    public function getAvailableManagers($employeeId) {
        try {
            // Get all employees except the current one and their subordinates
            $subordinateIds = array_column($this->getAllSubordinates($employeeId), 'personelid');
            $subordinateIds[] = $employeeId; // Include current employee
            
            $placeholders = str_repeat('?,', count($subordinateIds) - 1) . '?';
            $stmt = $this->pdo->prepare("
                SELECT p.personelid, p.ad, p.soyad, p.freeentry, d.ad as departman_adi
                FROM personel p 
                LEFT JOIN departman d ON d.departmanid = CAST(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.department_id')) AS UNSIGNED)
                WHERE p.personelid NOT IN ($placeholders)
                ORDER BY p.ad, p.soyad
            ");
            $stmt->execute($subordinateIds);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $this->logger->error("Error getting available managers", [
                'employee_id' => $employeeId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}
