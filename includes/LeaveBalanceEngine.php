<?php
/**
 * YUNUS ERP HR System - Leave Balance Engine
 * Handles automatic leave balance calculations and yearly resets
 * Designed to run via cron job for automated leave management
 */

class LeaveBalanceEngine {
    private $pdo;
    private $logger;
    
    public function __construct($pdo, $logger = null) {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }
    
    /**
     * Main method to run the complete leave balance refresh process
     * This should be called via cron job
     */
    public function refreshLeaveBalances() {
        try {
            $this->log("Starting leave balance refresh process");
            
            // Step 1: Calculate and update entitled leave days for all personnel
            $entitledUpdated = $this->updateEntitledLeaveDays();
            $this->log("Updated entitled leave days for {$entitledUpdated} personnel");
            
            // Step 2: Handle year change detection and reset used leave counters
            $yearChangeCount = $this->handleYearChangeDetection();
            $this->log("Handled year change detection for {$yearChangeCount} personnel");
            
            // Step 3: Reset yearly used leave counters
            $resetCount = $this->resetYearlyUsedLeave();
            $this->log("Reset yearly used leave counters for {$resetCount} personnel");
            
            // Step 4: Update current leave balances
            $balanceUpdated = $this->updateCurrentLeaveBalances();
            $this->log("Updated current leave balances for {$balanceUpdated} personnel");
            
            $this->log("Leave balance refresh process completed successfully");
            return true;
            
        } catch (Exception $e) {
            $this->log("Error in leave balance refresh: " . $e->getMessage(), 'ERROR');
            return false;
        }
        }
    
    /**
     * Calculate and update entitled leave days only (without resetting yearly counters)
     * This method can be called independently for manual updates
     */
    public function calculateEntitledLeaveDaysOnly() {
        try {
            $this->log("Starting entitled leave days calculation only");
            
            // Step 1: Calculate and update entitled leave days for all personnel
            $entitledUpdated = $this->updateEntitledLeaveDays();
            $this->log("Updated entitled leave days for {$entitledUpdated} personnel");
            
            // Step 2: Update current leave balances based on new entitled days
            $balanceUpdated = $this->updateCurrentLeaveBalances();
            $this->log("Updated current leave balances for {$balanceUpdated} personnel");
            
            $this->log("Entitled leave days calculation completed successfully");
            return true;
            
        } catch (Exception $e) {
            $this->log("Error in entitled leave days calculation: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Reset yearly used leave counters only (without resetting yearly counters)
     * This method can be called independently for manual resets
     */
    public function resetYearlyUsedLeaveOnly() {
        try {
            $this->log("Starting yearly used leave reset only");
            
            // Step 1: Reset yearly used leave counters
            $resetCount = $this->resetYearlyUsedLeave();
            $this->log("Reset yearly used leave counters for {$resetCount} personnel");
            
            // Step 2: Update current leave balances based on existing entitled days
            $balanceUpdated = $this->updateCurrentLeaveBalances();
            $this->log("Updated current leave balances for {$balanceUpdated} personnel");
            
            $this->log("Yearly used leave reset completed successfully");
            return true;
            
        } catch (Exception $e) {
            $this->log("Error in yearly used leave reset: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Calculate entitled leave days based on seniority
     * Rules:
     * - 1-5 years (inclusive): 14 days
     * - 5-15 years: 20 days
     * - 15+ years: 26 days
     * - Only for full-time example_company employees
     */
    private function calculateEntitledLeaveDays($employmentStartDate, $isFullTime = true, $isexample_companyEmployee = true) {
        if (!$isFullTime || !$isexample_companyEmployee) {
            return 0; // Only full-time example_company employees get entitled leave
        }
        
        $startDate = new DateTime($employmentStartDate);
        $currentDate = new DateTime();
        $currentYear = (int)$currentDate->format('Y');
        
        // Calculate years of service
        $yearsOfService = $currentYear - (int)$startDate->format('Y');
        
        // Adjust for partial years (if started mid-year, count as full year)
        if ($startDate->format('m') <= 6) { // Started in first half of year
            $yearsOfService++;
        }
        
        // Determine entitled days based on seniority
        if ($yearsOfService >= 1 && $yearsOfService <= 5) {
            return 14;
        } elseif ($yearsOfService > 5 && $yearsOfService < 15) {
            return 20;
        } elseif ($yearsOfService >= 15) {
            return 26;
        } else {
            return 0; // Less than 1 year
        }
    }
    
    /**
     * Update entitled leave days for all personnel based on seniority
     */
    private function updateEntitledLeaveDays() {
        $updatedCount = 0;
        
        try {
            // Get all personnel with employment start dates from freeentry JSON
            $stmt = $this->pdo->prepare("
                SELECT 
                    p.personelid,
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.freeentry, '$.example_company_ise_giris_tarihi')), '') as employment_start_date,
                    COALESCE(JSON_EXTRACT(p.freeentry, '$.employment_type'), 'full_time') as employment_type,
                    COALESCE(JSON_EXTRACT(p.freeentry, '$.company'), 'example_company') as company
                FROM personel p
                WHERE p.personelid > 0
                ORDER BY p.personelid
            ");
            $stmt->execute();
            $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $this->log("Found " . count($personnel) . " personnel records to process");
            
            foreach ($personnel as $person) {
                $employmentStartDate = $person['employment_start_date'];
                $employmentType = $person['employment_type'];
                $company = $person['company'];
                
                // Skip if no employment start date
                if (empty($employmentStartDate) || $employmentStartDate === '0000-00-00') {
                    $this->log("Skipping personnel {$person['personelid']} - no employment start date in freeentry");
                    continue;
                }
                
                $isFullTime = ($employmentType === 'full_time');
                $isexample_companyEmployee = ($company === 'example_company');
                
                // Calculate entitled leave days
                $entitledDays = $this->calculateEntitledLeaveDays($employmentStartDate, $isFullTime, $isexample_companyEmployee);
                
                $this->log("Personnel {$person['personelid']}: Start date {$employmentStartDate}, Entitled days: {$entitledDays}");
                
                // Update the personnel record
                $currentFreeentry = $this->getCurrentFreeentry($person['personelid']);
                $currentFreeentry['entitled_leave_days'] = $entitledDays;
                $currentFreeentry['last_entitled_calculation'] = date('Y-m-d H:i:s');
                $currentFreeentry['employment_start_date'] = $employmentStartDate; // Store for future reference
                
                $this->updatePersonnelFreeentry($person['personelid'], $currentFreeentry);
                $updatedCount++;
            }
            
            $this->log("Successfully updated entitled leave days for {$updatedCount} personnel");
            
        } catch (Exception $e) {
            $this->log("Error updating entitled leave days: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
        
        return $updatedCount;
    }
    
    /**
     * Handle year change detection and reset used leave counters if new year detected
     * This method checks if the current year is different from the last reset year
     */
    private function handleYearChangeDetection() {
        $yearChangeCount = 0;
        $currentYear = (int)date('Y');
        
        try {
            // Get all personnel with their last yearly reset information
            $stmt = $this->pdo->prepare("
                SELECT 
                    personelid,
                    COALESCE(JSON_EXTRACT(freeentry, '$.last_yearly_reset'), '0') as last_reset_year,
                    COALESCE(JSON_EXTRACT(freeentry, '$.entitled_leave_days'), 0) as entitled_days
                FROM personel 
                WHERE personelid > 0
            ");
            $stmt->execute();
            $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($personnel as $person) {
                $personelId = $person['personelid'];
                $lastResetYear = (int)$person['last_reset_year'];
                $entitledDays = (int)$person['entitled_days'];
                
                // Check if this is a new year
                if ($lastResetYear < $currentYear) {
                    $this->log("Year change detected for personnel {$personelId}: {$lastResetYear} -> {$currentYear}");
                    
                    // Get current freeentry
                    $currentFreeentry = $this->getCurrentFreeentry($personelId);
                    
                    // Reset yearly counters for new year
                    $currentFreeentry['yearly_used_leave_reset_date'] = date('Y-m-d H:i:s');
                    $currentFreeentry['last_yearly_reset'] = $currentYear;
                    
                    // Clear old yearly counters
                    unset($currentFreeentry['yearly_used_leave']);
                    unset($currentFreeentry['yearly_used_leave_last_reset']);
                    
                    // Reset current leave balance to entitled days for new year
                    $currentFreeentry['izin_gunleri'] = $entitledDays;
                    $currentFreeentry['used_leave_days_current_year'] = 0;
                    $currentFreeentry['last_year_change_reset'] = date('Y-m-d H:i:s');
                    
                    // Update the personnel record
                    $this->updatePersonnelFreeentry($personelId, $currentFreeentry);
                    $yearChangeCount++;
                    
                    $this->log("Reset yearly counters for personnel {$personelId} for year {$currentYear}");
                }
            }
            
        } catch (Exception $e) {
            $this->log("Error handling year change detection: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
        
        return $yearChangeCount;
    }
    
    /**
     * Refresh leave calculations and detect year changes for manual operations
     * This method focuses on calculations and year detection without aggressive resets
     */
    public function refreshLeaveCalculationsAndYearDetection() {
        try {
            $this->log("Starting leave calculations refresh and year detection");
            
            // Step 1: Calculate and update entitled leave days for all personnel
            $entitledUpdated = $this->updateEntitledLeaveDays();
            $this->log("Updated entitled leave days for {$entitledUpdated} personnel");
            
            // Step 2: Handle year change detection and reset used leave if new year
            $yearChangeCount = $this->handleYearChangeDetection();
            $this->log("Handled year change detection for {$yearChangeCount} personnel");
            
            // Step 3: Update current leave balances based on new calculations
            $balanceUpdated = $this->updateCurrentLeaveBalances();
            $this->log("Updated current leave balances for {$balanceUpdated} personnel");
            
            $this->log("Leave calculations refresh and year detection completed successfully");
            return true;
            
        } catch (Exception $e) {
            $this->log("Error in leave calculations refresh: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Method specifically for cron jobs - handles automated leave balance management
     * This method is designed for scheduled execution and includes year change handling
     */
    public function runCronJobLeaveBalanceRefresh() {
        try {
            $this->log("Starting cron job leave balance refresh process");
            
            // Step 1: Calculate and update entitled leave days for all personnel
            $entitledUpdated = $this->updateEntitledLeaveDays();
            $this->log("Updated entitled leave days for {$entitledUpdated} personnel");
            
            // Step 2: Handle year change detection and reset used leave if new year
            $yearChangeCount = $this->handleYearChangeDetection();
            $this->log("Handled year change detection for {$yearChangeCount} personnel");
            
            // Step 3: Update current leave balances based on new calculations
            $balanceUpdated = $this->updateCurrentLeaveBalances();
            $this->log("Updated current leave balances for {$balanceUpdated} personnel");
            
            $this->log("Cron job leave balance refresh completed successfully");
            return true;
            
        } catch (Exception $e) {
            $this->log("Error in cron job leave balance refresh: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Reset yearly used leave counters for all personnel
     */
    private function resetYearlyUsedLeave() {
        $resetCount = 0;
        
        try {
            // Get all personnel
            $stmt = $this->pdo->prepare("SELECT personelid FROM personel WHERE personelid > 0");
            $stmt->execute();
            $personnel = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($personnel as $personelId) {
                $currentFreeentry = $this->getCurrentFreeentry($personelId);
                
                // Reset yearly counters
                $currentFreeentry['yearly_used_leave_reset_date'] = date('Y-m-d H:i:s');
                $currentFreeentry['last_yearly_reset'] = date('Y');
                
                // Clear any old yearly counters
                unset($currentFreeentry['yearly_used_leave']);
                unset($currentFreeentry['yearly_used_leave_last_reset']);
                
                $this->updatePersonnelFreeentry($personelId, $currentFreeentry);
                $resetCount++;
            }
            
        } catch (Exception $e) {
            $this->log("Error resetting yearly used leave: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
        
        return $resetCount;
    }
    
    /**
     * Update current leave balances based on entitled days and used days
     */
    private function updateCurrentLeaveBalances() {
        $updatedCount = 0;
        
        try {
            // Get all personnel with their entitled days
            $stmt = $this->pdo->prepare("
                SELECT 
                    personelid,
                    COALESCE(JSON_EXTRACT(freeentry, '$.entitled_leave_days'), 0) as entitled_days
                FROM personel 
                WHERE personelid > 0
            ");
            $stmt->execute();
            $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($personnel as $person) {
                $personelId = $person['personelid'];
                $entitledDays = (int)$person['entitled_days'];
                
                // Calculate used leave days for current year
                $usedDays = $this->calculateUsedLeaveDays($personelId);
                
                // Calculate remaining balance
                $remainingDays = $entitledDays - $usedDays;
                
                // Update the personnel record
                $currentFreeentry = $this->getCurrentFreeentry($personelId);
                $currentFreeentry['izin_gunleri'] = $remainingDays;
                $currentFreeentry['entitled_leave_days'] = $entitledDays;
                $currentFreeentry['used_leave_days_current_year'] = $usedDays;
                $currentFreeentry['last_balance_update'] = date('Y-m-d H:i:s');
                
                $this->updatePersonnelFreeentry($personelId, $currentFreeentry);
                $updatedCount++;
            }
            
        } catch (Exception $e) {
            $this->log("Error updating current leave balances: " . $e->getMessage(), 'ERROR');
            throw $e;
        }
        
        return $updatedCount;
    }
    
    /**
     * Calculate used leave days for a specific personnel in current year
     */
    private function calculateUsedLeaveDays($personelId) {
        try {
            $paidLeaveTypes = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
            $placeholders = implode(',', array_fill(0, count($paidLeaveTypes), '?'));
            
            $stmt = $this->pdo->prepare("
                SELECT COALESCE(SUM(toplam_gun), 0) 
                FROM izin 
                WHERE personelid = ? 
                AND izin_tipi IN ($placeholders) 
                AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.durum')) = 'Onaylandı' 
                AND YEAR(baslangic) = YEAR(CURDATE())
            ");
            
            $stmt->execute(array_merge([$personelId], $paidLeaveTypes));
            return (int)$stmt->fetchColumn() ?: 0;
            
        } catch (Exception $e) {
            $this->log("Error calculating used leave days for personnel {$personelId}: " . $e->getMessage(), 'ERROR');
            return 0;
        }
    }
    
    /**
     * Get current freeentry JSON for a personnel
     */
    private function getCurrentFreeentry($personelId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COALESCE(freeentry, '{}') as freeentry 
                FROM personel 
                WHERE personelid = ?
            ");
            $stmt->execute([$personelId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result && $result['freeentry']) {
                return json_decode($result['freeentry'], true) ?: [];
            }
            
            return [];
            
        } catch (Exception $e) {
            $this->log("Error getting freeentry for personnel {$personelId}: " . $e->getMessage(), 'ERROR');
            return [];
        }
    }
    
    /**
     * Update personnel freeentry JSON
     */
    private function updatePersonnelFreeentry($personelId, $freeentry) {
        try {
            $jsonData = json_encode($freeentry, JSON_UNESCAPED_UNICODE);
            
            $stmt = $this->pdo->prepare("
                UPDATE personel 
                SET freeentry = ? 
                WHERE personelid = ?
            ");
            
            return $stmt->execute([$jsonData, $personelId]);
            
        } catch (Exception $e) {
            $this->log("Error updating freeentry for personnel {$personelId}: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Log messages with timestamp
     */
    private function log($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
        
        if ($this->logger) {
            $this->logger->log($logMessage, $level);
        } else {
            // Write to file if no logger provided
            $logFile = __DIR__ . '/../logs/leave_balance_engine.log';
            file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
        }
        
        // Also output to console if running from CLI
        if (php_sapi_name() === 'cli') {
            echo $logMessage;
        }
    }
}

// CLI execution support
if (php_sapi_name() === 'cli') {
    require_once __DIR__ . '/Config.php';
    require_once __DIR__ . '/db.php';
    
    $config = Config::getInstance();
    global $pdo;
    
    $engine = new LeaveBalanceEngine($pdo);
    
    echo "YUNUS ERP HR Leave Balance Engine\n";
    echo "================================\n";
    
    $success = $engine->runCronJobLeaveBalanceRefresh();
    
    if ($success) {
        echo "\n✅ Leave balance refresh completed successfully\n";
        exit(0);
    } else {
        echo "\n❌ Leave balance refresh failed\n";
        exit(1);
    }
}
