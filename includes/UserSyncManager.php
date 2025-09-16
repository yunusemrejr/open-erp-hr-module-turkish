<?php
/**
 * User Synchronization Manager
 * Handles automatic synchronization of users from session data to ERP kullanici table
 * 
 * @author example_company ERP Team
 * @version 1.0
 */

class UserSyncManager {
    private $pdo;
    private $logger;

    public function __construct($pdo, $logger = null) {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }

    /**
     * Sync user from session data to ERP kullanici table
     * This is called when someone accesses the ERP via init.php with a valid token
     */
    public function syncUserFromSession($employeeId, $employeeData, $permissions) {
        try {
            // Check if user already exists in kullanici table
            $existingUser = $this->getUserByEmployeeId($employeeId);
            
            if ($existingUser) {
                // Update existing user
                return $this->updateExistingUser($existingUser['kullanici_id'], $employeeId, $employeeData, $permissions);
            } else {
                // Create new user
                return $this->createNewUser($employeeId, $employeeData, $permissions);
            }
        } catch (Exception $e) {
            $this->logError("Error syncing user from session: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get user by employee ID
     */
    private function getUserByEmployeeId($employeeId) {
        try {
            // First try exact JSON pattern match for quoted string
            $stmt = $this->pdo->prepare("
                SELECT * FROM kullanici 
                WHERE freeentry LIKE ?
            ");
            $stmt->execute(["%\"employee_id\":\"$employeeId\"%"]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                // Verify it's actually the right employee_id by parsing JSON
                $freeentry = json_decode($result['freeentry'], true);
                if ($freeentry && isset($freeentry['employee_id']) && 
                    (string)$freeentry['employee_id'] === (string)$employeeId) {
                    return $result;
                }
            }
            
            // Try exact JSON pattern match for numeric value
            $stmt = $this->pdo->prepare("
                SELECT * FROM kullanici 
                WHERE freeentry LIKE ?
            ");
            $stmt->execute(["%\"employee_id\":$employeeId,%"]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                // Verify it's actually the right employee_id by parsing JSON
                $freeentry = json_decode($result['freeentry'], true);
                if ($freeentry && isset($freeentry['employee_id']) && 
                    (string)$freeentry['employee_id'] === (string)$employeeId) {
                    return $result;
                }
            }
            
            // Final fallback: get all users with freeentry and check each one manually
            $stmt = $this->pdo->prepare("
                SELECT * FROM kullanici 
                WHERE freeentry IS NOT NULL AND freeentry != ''
            ");
            $stmt->execute();
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($users as $user) {
                $freeentry = json_decode($user['freeentry'], true);
                if ($freeentry && isset($freeentry['employee_id']) && 
                    (string)$freeentry['employee_id'] === (string)$employeeId) {
                    return $user;
                }
            }
            
            return null;
            
        } catch (Exception $e) {
            $this->logError("Error getting user by employee ID: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Create new user in kullanici table
     */
    private function createNewUser($employeeId, $employeeData, $permissions) {
        try {
            $kullaniciAdi = $employeeData['ad'] . ' ' . $employeeData['soyad'];
            $email = $this->generateEmailFromName($employeeData);
            $rol = implode(',', $permissions);
            
            // Create freeentry data
            $freeentry = json_encode([
                'employee_id' => $employeeId,
                'sync_source' => 'session_data',
                'sync_date' => date('Y-m-d H:i:s'),
                'session_data' => [
                    'sicil_no' => $employeeData['sicil_no'] ?? null,
                    'cinsiyet' => $employeeData['cinsiyet'] ?? null,
                    'dogum_tarihi' => $employeeData['dogum_tarihi'] ?? null,
                    'medeni_durum' => $employeeData['medeni_durum'] ?? null,
                    'kan_grubu' => $employeeData['kan_grubu'] ?? null,
                    'mevcut_calisma_durumu' => $employeeData['mevcut_calisma_durumu'] ?? null
                ],
                'permissions' => $permissions,
                'last_sync' => date('Y-m-d H:i:s')
            ]);

            $stmt = $this->pdo->prepare("
                INSERT INTO kullanici (
                    kullanici_adi, 
                    email, 
                    active, 
                    rol, 
                    last_login, 
                    freeentry
                ) VALUES (?, ?, 1, ?, NOW(), ?)
            ");
            
            $result = $stmt->execute([$kullaniciAdi, $email, $rol, $freeentry]);
            
            if ($result) {
                $kullaniciId = $this->pdo->lastInsertId();
                $this->logInfo("New user created via sync", [
                    'kullanici_id' => $kullaniciId,
                    'employee_id' => $employeeId,
                    'kullanici_adi' => $kullaniciAdi
                ]);
                return $kullaniciId;
            }
            
            return false;
        } catch (Exception $e) {
            $this->logError("Error creating new user: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Update existing user in kullanici table
     */
    private function updateExistingUser($kullaniciId, $employeeId, $employeeData, $permissions) {
        try {
            $kullaniciAdi = $employeeData['ad'] . ' ' . $employeeData['soyad'];
            $email = $this->generateEmailFromName($employeeData);
            
            // Get existing user data to preserve ERP permissions
            $stmt = $this->pdo->prepare("SELECT rol, freeentry, kullanici_adi FROM kullanici WHERE kullanici_id = ?");
            $stmt->execute([$kullaniciId]);
            $existingUser = $stmt->fetch();
            
            // Preserve existing ERP rol (don't overwrite with HUB permissions)
            $existingRol = $existingUser['rol'] ?? '';
            
            // Preserve existing good name if it's not a generic stub
            $existingName = $existingUser['kullanici_adi'] ?? '';
            if (!empty($existingName) && 
                !preg_match('/^Kullanıcı\s+\d+$/', $existingName) && 
                $existingName !== 'Test User') {
                $kullaniciAdi = $existingName; // Keep the good name
            }
            
            $existingFreeentry = $existingUser['freeentry'] ?? '';
            $existingData = json_decode($existingFreeentry, true) ?: [];
            $existingData['last_sync'] = date('Y-m-d H:i:s');
            $existingData['hub_permissions'] = $permissions; // Store HUB permissions separately
            $existingData['session_data'] = [
                'sicil_no' => $employeeData['sicil_no'] ?? null,
                'cinsiyet' => $employeeData['cinsiyet'] ?? null,
                'dogum_tarihi' => $employeeData['dogum_tarihi'] ?? null,
                'medeni_durum' => $employeeData['medeni_durum'] ?? null,
                'kan_grubu' => $employeeData['kan_grubu'] ?? null,
                'mevcut_calisma_durumu' => $employeeData['mevcut_calisma_durumu'] ?? null
            ];
            
            $updatedFreeentry = json_encode($existingData);

            // Don't update rol column - preserve existing ERP permissions
            $stmt = $this->pdo->prepare("
                UPDATE kullanici 
                SET kullanici_adi = ?, 
                    email = ?, 
                    last_login = NOW(), 
                    freeentry = ?
                WHERE kullanici_id = ?
            ");
            
            $result = $stmt->execute([$kullaniciAdi, $email, $updatedFreeentry, $kullaniciId]);
            
            if ($result) {
                $this->logInfo("User updated via sync (preserving ERP permissions)", [
                    'kullanici_id' => $kullaniciId,
                    'employee_id' => $employeeId,
                    'kullanici_adi' => $kullaniciAdi,
                    'preserved_rol' => $existingRol
                ]);
                return $kullaniciId;
            }
            
            return false;
        } catch (Exception $e) {
            $this->logError("Error updating existing user: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate email from employee name
     */
    private function generateEmailFromName($employeeData) {
        $firstName = strtolower(trim($employeeData['ad'] ?? ''));
        $lastName = strtolower(trim($employeeData['soyad'] ?? ''));
        
        // Remove Turkish characters and spaces
        $firstName = $this->normalizeTurkishChars($firstName);
        $lastName = $this->normalizeTurkishChars($lastName);
        
        if (empty($firstName) && empty($lastName)) {
            return null;
        }
        
        if (empty($firstName)) {
            return $lastName . '@YUNUSERPHR.com';
        }
        
        if (empty($lastName)) {
            return $firstName . '@YUNUSERPHR.com';
        }
        
        return $firstName . '.' . $lastName . '@YUNUSERPHR.com';
    }

    /**
     * Normalize Turkish characters to ASCII
     */
    private function normalizeTurkishChars($text) {
        $turkish = ['ç', 'ğ', 'ı', 'ö', 'ş', 'ü', 'Ç', 'Ğ', 'I', 'İ', 'Ö', 'Ş', 'Ü'];
        $english = ['c', 'g', 'i', 'o', 's', 'u', 'C', 'G', 'I', 'I', 'O', 'S', 'U'];
        
        $text = str_replace($turkish, $english, $text);
        $text = preg_replace('/[^a-zA-Z0-9]/', '', $text);
        
        return $text;
    }

    /**
     * Get sync status for a user
     */
    public function getSyncStatus($employeeId) {
        try {
            $user = $this->getUserByEmployeeId($employeeId);
            
            if (!$user) {
                return [
                    'synced' => false,
                    'message' => 'User not found in ERP system'
                ];
            }
            
            $freeentry = json_decode($user['freeentry'], true) ?: [];
            $lastSync = $freeentry['last_sync'] ?? null;
            
            return [
                'synced' => true,
                'kullanici_id' => $user['kullanici_id'],
                'kullanici_adi' => $user['kullanici_adi'],
                'last_sync' => $lastSync,
                'sync_source' => $freeentry['sync_source'] ?? 'unknown'
            ];
        } catch (Exception $e) {
            $this->logError("Error getting sync status: " . $e->getMessage());
            return [
                'synced' => false,
                'message' => 'Error checking sync status'
            ];
        }
    }

    /**
     * Note: syncAllUsers() method removed as we only work with session data
     * We don't have direct access to personnel tables - only session-based sync is available
     */

    /**
     * Log info message
     */
    private function logInfo($message, $context = []) {
        if ($this->logger) {
            $this->logger->info($message, $context);
        } else {
            error_log("UserSyncManager INFO: $message - " . json_encode($context));
        }
    }

    /**
     * Log error message
     */
    private function logError($message) {
        if ($this->logger) {
            $this->logger->error($message);
        } else {
            error_log("UserSyncManager ERROR: $message");
        }
    }
}
?> 