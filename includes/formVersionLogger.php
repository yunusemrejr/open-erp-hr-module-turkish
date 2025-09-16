<?php
/**
 * Form Version Logger
 * Comprehensive logging system for form actions with before/after values
 * Tracks all form interactions including create, update, delete operations
 */

class FormVersionLogger {
    private static $instance = null;
    private $pdo;
    private $isEnabled = true;
    
    private function __construct() {
        try {
            $this->pdo = DatabaseManager::getInstance()->getConnection();
        } catch (Exception $e) {
            error_log("FormVersionLogger: Database connection failed - " . $e->getMessage());
            $this->isEnabled = false;
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Log form action with before/after values
     */
    public function logFormAction($params = []) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            // Validate required parameters
            $required = ['action_type', 'page_name', 'form_name'];
            foreach ($required as $field) {
                if (!isset($params[$field]) || empty($params[$field])) {
                    error_log("FormVersionLogger: Missing required parameter: $field");
                    return false;
                }
            }
            
            // Get user information from session - prioritize kullanici_id for proper username resolution
            $user_id = $_SESSION['user']['kullanici_id'] ?? $_SESSION['employee_id'] ?? 0;
            if ($user_id <= 0) {
                error_log("FormVersionLogger: Invalid user ID: $user_id");
                return false;
            }
            
            // Prepare log data
            $logData = [
                'user_id' => $user_id,
                'action_type' => $params['action_type'],
                'page_name' => $params['page_name'],
                'form_name' => $params['form_name'],
                'record_id' => $params['record_id'] ?? null,
                'field_name' => $params['field_name'] ?? null,
                'old_value' => $params['old_value'] ?? null,
                'new_value' => $params['new_value'] ?? null,
                'old_values_json' => isset($params['old_values']) ? json_encode($params['old_values']) : null,
                'new_values_json' => isset($params['new_values']) ? json_encode($params['new_values']) : null,
                'ip_address' => $this->getClientIP(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'session_id' => session_id(),
                'additional_data' => isset($params['additional_data']) ? json_encode($params['additional_data']) : null
            ];
            
            // Insert log entry
            $sql = "INSERT INTO form_version_logs (
                user_id, action_type, page_name, form_name, record_id, field_name,
                old_value, new_value, old_values_json, new_values_json,
                ip_address, user_agent, session_id, additional_data
            ) VALUES (
                :user_id, :action_type, :page_name, :form_name, :record_id, :field_name,
                :old_value, :new_value, :old_values_json, :new_values_json,
                :ip_address, :user_agent, :session_id, :additional_data
            )";
            
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute($logData);
            
            if ($result) {
                $logId = $this->pdo->lastInsertId();
                error_log("FormVersionLogger: Logged action ID $logId for user $user_id - {$params['action_type']} on {$params['page_name']}");
                return $logId;
            } else {
                error_log("FormVersionLogger: Failed to insert log entry");
                return false;
            }
            
        } catch (Exception $e) {
            error_log("FormVersionLogger: Error logging form action - " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Log form creation action
     */
    public function logCreate($pageName, $formName, $recordId, $newValues, $additionalData = []) {
        return $this->logFormAction([
            'action_type' => 'CREATE',
            'page_name' => $pageName,
            'form_name' => $formName,
            'record_id' => $recordId,
            'new_values' => $newValues,
            'additional_data' => $additionalData
        ]);
    }
    
    /**
     * Log form update action
     */
    public function logUpdate($pageName, $formName, $recordId, $oldValues, $newValues, $additionalData = []) {
        return $this->logFormAction([
            'action_type' => 'UPDATE',
            'page_name' => $pageName,
            'form_name' => $formName,
            'record_id' => $recordId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'additional_data' => $additionalData
        ]);
    }
    
    /**
     * Log form deletion action
     */
    public function logDelete($pageName, $formName, $recordId, $oldValues, $additionalData = []) {
        return $this->logFormAction([
            'action_type' => 'DELETE',
            'page_name' => $pageName,
            'form_name' => $formName,
            'record_id' => $recordId,
            'old_values' => $oldValues,
            'additional_data' => $additionalData
        ]);
    }
    
    /**
     * Log form submission action
     */
    public function logSubmit($pageName, $formName, $recordId = null, $formData = [], $additionalData = []) {
        return $this->logFormAction([
            'action_type' => 'SUBMIT',
            'page_name' => $pageName,
            'form_name' => $formName,
            'record_id' => $recordId,
            'new_values' => $formData,
            'additional_data' => $additionalData
        ]);
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP() {
        $ipKeys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Get form logs with filtering
     */
    public function getFormLogs($filters = []) {
        if (!$this->isEnabled) {
            return [];
        }
        
        try {
            $whereConditions = [];
            $params = [];
            
            // Apply filters
            if (!empty($filters['user_id'])) {
                $whereConditions[] = "fvl.user_id = :user_id";
                $params['user_id'] = $filters['user_id'];
            }
            
            if (!empty($filters['action_type'])) {
                $whereConditions[] = "fvl.action_type = :action_type";
                $params['action_type'] = $filters['action_type'];
            }
            
            if (!empty($filters['page_name'])) {
                $whereConditions[] = "fvl.page_name LIKE :page_name";
                $params['page_name'] = '%' . $filters['page_name'] . '%';
            }
            
            if (!empty($filters['form_name'])) {
                $whereConditions[] = "fvl.form_name LIKE :form_name";
                $params['form_name'] = '%' . $filters['form_name'] . '%';
            }
            
            if (!empty($filters['date_from'])) {
                $whereConditions[] = "DATE(fvl.timestamp) >= :date_from";
                $params['date_from'] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $whereConditions[] = "DATE(fvl.timestamp) <= :date_to";
                $params['date_to'] = $filters['date_to'];
            }
            
            if (!empty($filters['search'])) {
                $whereConditions[] = "(fvl.old_value LIKE :search OR fvl.new_value LIKE :search OR fvl.page_name LIKE :search OR fvl.form_name LIKE :search)";
                $params['search'] = '%' . $filters['search'] . '%';
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            // Build query with user information
            $sql = "SELECT 
                fvl.*,
                COALESCE(k.kullanici_adi, CONCAT(p.ad, ' ', p.soyad), CONCAT('User #', fvl.user_id)) as user_name,
                p.ad as personnel_first_name,
                p.soyad as personnel_last_name
            FROM form_version_logs fvl
            LEFT JOIN kullanici k ON k.kullanici_id = fvl.user_id
            LEFT JOIN personel p ON p.personelid = fvl.user_id OR JSON_EXTRACT(p.freeentry, '$.kullanici_id') = fvl.user_id
            $whereClause
            ORDER BY fvl.timestamp DESC";
            
            // Add limit if specified
            if (!empty($filters['limit'])) {
                $sql .= " LIMIT " . (int)$filters['limit'];
            }
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("FormVersionLogger: Error fetching form logs - " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get log statistics
     */
    public function getLogStatistics() {
        if (!$this->isEnabled) {
            return [];
        }
        
        try {
            $stats = [];
            
            // Total logs
            $stmt = $this->pdo->query("SELECT COUNT(*) as total FROM form_version_logs");
            $stats['total_logs'] = $stmt->fetchColumn();
            
            // Recent logs (last 24 hours)
            $stmt = $this->pdo->query("SELECT COUNT(*) as recent FROM form_version_logs WHERE timestamp > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
            $stats['recent_logs'] = $stmt->fetchColumn();
            
            // Action type breakdown
            $stmt = $this->pdo->query("SELECT action_type, COUNT(*) as count FROM form_version_logs GROUP BY action_type ORDER BY count DESC");
            $stats['action_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Page breakdown
            $stmt = $this->pdo->query("SELECT page_name, COUNT(*) as count FROM form_version_logs GROUP BY page_name ORDER BY count DESC LIMIT 10");
            $stats['page_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("FormVersionLogger: Error fetching statistics - " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Clean old logs (optional maintenance function)
     */
    public function cleanOldLogs($daysToKeep = 365) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            $sql = "DELETE FROM form_version_logs WHERE timestamp < DATE_SUB(NOW(), INTERVAL ? DAY)";
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([$daysToKeep]);
            
            if ($result) {
                $deletedCount = $stmt->rowCount();
                error_log("FormVersionLogger: Cleaned $deletedCount old log entries");
                return $deletedCount;
            }
            
            return false;
            
        } catch (Exception $e) {
            error_log("FormVersionLogger: Error cleaning old logs - " . $e->getMessage());
            return false;
        }
    }
}
