<?php
/**
 * YUNUS ERP HR System - Leave Calculator
 * Handles complex leave calculations including Saturday deductions and national holidays
 */

class LeaveCalculator {
    private $pdo;
    private $holidays_cache = [];
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Calculate total leave days with Saturday deductions and holiday exclusions
     * 
     * @param string $start_date Start date (Y-m-d format)
     * @param string $end_date End date (Y-m-d format)
     * @param bool $include_saturday_deduction Whether to apply Saturday deduction rules
     * @return array Calculation result with details
     */
    public function calculateLeaveDays($start_date, $end_date, $include_saturday_deduction = true) {
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        
        // Basic calculation
        $total_days = $end->diff($start)->days + 1;
        
        // Get national holidays in the date range
        $holidays = $this->getHolidaysInRange($start_date, $end_date);
        $holiday_days = count($holidays);
        
        // Calculate working days (excluding weekends and holidays)
        $working_days = $this->calculateWorkingDays($start_date, $end_date, $holidays);
        
        // Calculate Saturday deductions if applicable
        $saturday_deductions = 0;
        if ($include_saturday_deduction && $total_days > 2) {
            $saturday_deductions = $this->calculateSaturdayDeductions($start_date, $end_date);
        }
        
        // Final calculation
        $final_days = $total_days - $holiday_days - $saturday_deductions;
        
        return [
            'total_days' => $total_days,
            'holiday_days' => $holiday_days,
            'working_days' => $working_days,
            'saturday_deductions' => $saturday_deductions,
            'final_days' => $final_days,
            'holidays' => $holidays,
            'calculation_details' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'includes_saturday_deduction' => $include_saturday_deduction,
                'total_days_requested' => $total_days,
                'national_holidays_excluded' => $holiday_days,
                'saturday_days_deducted' => $saturday_deductions,
                'final_leave_days' => $final_days
            ]
        ];
    }
    
    /**
     * Get national holidays within a date range
     */
    private function getHolidaysInRange($start_date, $end_date) {
        if (!empty($this->holidays_cache)) {
            return $this->filterHolidaysInRange($this->holidays_cache, $start_date, $end_date);
        }
        
        try {
            $sql = "
                SELECT holiday_name, holiday_date, is_half_day, is_recurring, description
                FROM official_holidays 
                WHERE is_active = 1 
                AND (
                    (holiday_date BETWEEN ? AND ?) OR
                    (is_recurring = 1 AND 
                     MONTH(holiday_date) = MONTH(?) AND 
                     DAY(holiday_date) = DAY(?) AND
                     YEAR(holiday_date) != YEAR(?))
                )
                ORDER BY holiday_date ASC
            ";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$start_date, $end_date, $start_date, $start_date, $start_date]);
            
            $holidays = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Cache the results
            $this->holidays_cache = $holidays;
            
            return $this->filterHolidaysInRange($holidays, $start_date, $end_date);
            
        } catch (Exception $e) {
            error_log("Error fetching holidays: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Filter holidays to only include those within the date range
     */
    private function filterHolidaysInRange($holidays, $start_date, $end_date) {
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $filtered = [];
        
        foreach ($holidays as $holiday) {
            $holiday_date = new DateTime($holiday['holiday_date']);
            
            // Check if holiday falls within the range
            if ($holiday_date >= $start && $holiday_date <= $end) {
                $filtered[] = $holiday;
            }
        }
        
        return $filtered;
    }
    
    /**
     * Calculate working days excluding weekends and holidays
     */
    private function calculateWorkingDays($start_date, $end_date, $holidays) {
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $working_days = 0;
        
        // Create array of holiday dates for quick lookup
        $holiday_dates = [];
        foreach ($holidays as $holiday) {
            $holiday_dates[] = $holiday['holiday_date'];
        }
        
        $current = clone $start;
        while ($current <= $end) {
            $day_of_week = $current->format('N'); // 1 = Monday, 7 = Sunday
            $date_string = $current->format('Y-m-d');
            
            // Count as working day if it's not weekend and not a holiday
            if ($day_of_week < 6 && !in_array($date_string, $holiday_dates)) {
                $working_days++;
            }
            
            $current->add(new DateInterval('P1D'));
        }
        
        return $working_days;
    }
    
    /**
     * Calculate Saturday deductions based on Labor Law rules
     * Rule: If leave includes Monday or Friday and exceeds 2 days, 
     * the corresponding Saturday is deducted from leave entitlement
     */
    private function calculateSaturdayDeductions($start_date, $end_date) {
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $total_days = $end->diff($start)->days + 1;
        
        // Only apply if leave exceeds 2 days
        if ($total_days <= 2) {
            return 0;
        }
        
        $deductions = 0;
        $current = clone $start;
        
        // Check each week in the leave period
        while ($current <= $end) {
            $week_start = clone $current;
            $week_start->modify('monday this week');
            $week_end = clone $week_start;
            $week_end->modify('friday this week');
            
            // Check if this week is included in the leave period
            if ($week_start <= $end && $week_end >= $start) {
                $monday_included = ($start <= $week_start && $week_start <= $end);
                $friday_included = ($start <= $week_end && $week_end <= $end);
                
                // If either Monday or Friday is included, add Saturday deduction
                if ($monday_included || $friday_included) {
                    $saturday = clone $week_start;
                    $saturday->modify('saturday this week');
                    
                    // Only add deduction if Saturday is within the leave period
                    if ($saturday >= $start && $saturday <= $end) {
                        $deductions++;
                    }
                }
            }
            
            // Move to next week
            $current->modify('+1 week');
        }
        
        return $deductions;
    }
    
    /**
     * Get detailed breakdown of leave calculation for display
     */
    public function getCalculationBreakdown($start_date, $end_date, $include_saturday_deduction = true) {
        $result = $this->calculateLeaveDays($start_date, $end_date, $include_saturday_deduction);
        
        $breakdown = [
            'summary' => [
                'total_days_requested' => $result['total_days'],
                'national_holidays_excluded' => $result['holiday_days'],
                'saturday_deductions_applied' => $result['saturday_deductions'],
                'final_leave_days' => $result['final_days']
            ],
            'details' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'date_range' => $result['total_days'] . ' gün',
                'includes_weekends' => $this->includesWeekends($start_date, $end_date),
                'includes_holidays' => $result['holiday_days'] > 0,
                'saturday_deduction_applied' => $include_saturday_deduction && $result['saturday_deductions'] > 0
            ],
            'holidays' => $result['holidays'],
            'calculation_formula' => $this->getCalculationFormula($result)
        ];
        
        return $breakdown;
    }
    
    /**
     * Check if the date range includes weekends
     */
    private function includesWeekends($start_date, $end_date) {
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        
        $current = clone $start;
        while ($current <= $end) {
            $day_of_week = $current->format('N');
            if ($day_of_week >= 6) { // Saturday = 6, Sunday = 7
                return true;
            }
            $current->add(new DateInterval('P1D'));
        }
        
        return false;
    }
    
    /**
     * Get human-readable calculation formula
     */
    private function getCalculationFormula($result) {
        $formula = "Toplam gün: {$result['total_days']}";
        
        if ($result['holiday_days'] > 0) {
            $formula .= " - Resmi tatiller: {$result['holiday_days']}";
        }
        
        if ($result['saturday_deductions'] > 0) {
            $formula .= " - Cumartesi kesintileri: {$result['saturday_deductions']}";
        }
        
        $formula .= " = {$result['final_days']} gün";
        
        return $formula;
    }
    
    /**
     * Validate leave request against employee's available days
     */
    public function validateLeaveRequest($personel_id, $start_date, $end_date, $leave_type) {
        try {
            // Get employee's leave balance
            $stmt = $this->pdo->prepare("
                SELECT COALESCE(JSON_EXTRACT(freeentry, '$.izin_gunleri'), 0) as available_days 
                FROM personel 
                WHERE personelid = ?
            ");
            $stmt->execute([$personel_id]);
            $leave_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $available_days = (int)($leave_data['available_days'] ?? 0);
            
            // Calculate required days
            $calculation = $this->calculateLeaveDays($start_date, $end_date, true);
            $required_days = $calculation['final_days'];
            
            // Check if it's a paid leave type
            $paid_types = ['Yıllık İzin', 'Mazeret İzni', 'Evlilik İzni', 'Ölüm İzni'];
            $is_paid = in_array($leave_type, $paid_types, true);
            
            if ($is_paid) {
                // Get used leave days for this year
                $stmt = $this->pdo->prepare("
                    SELECT COALESCE(SUM(i.toplam_gun), 0) 
                    FROM izin i 
                    WHERE i.personelid = ? 
                    AND i.izin_tipi IN (?, ?, ?, ?) 
                    AND JSON_UNQUOTE(JSON_EXTRACT(i.freeentry, '$.durum')) = 'Onaylandı' 
                    AND YEAR(i.baslangic) = YEAR(CURDATE())
                ");
                $stmt->execute([$personel_id, ...$paid_types]);
                $used_days = (int)$stmt->fetchColumn() ?: 0;
                
                $actual_available = $available_days - $used_days;
                $balance_after_request = $actual_available - $required_days;
                
                return [
                    'valid' => $balance_after_request >= -10, // Allow up to -10 days
                    'available_days' => $available_days,
                    'used_days' => $used_days,
                    'actual_available' => $actual_available,
                    'required_days' => $required_days,
                    'balance_after_request' => $balance_after_request,
                    'warning' => $balance_after_request < 0,
                    'calculation' => $calculation
                ];
            } else {
                // For unpaid leave, check against 30-day limit
                $stmt = $this->pdo->prepare("
                    SELECT COALESCE(SUM(toplam_gun), 0) 
                    FROM izin 
                    WHERE personelid = ? 
                    AND izin_tipi NOT IN (?, ?, ?, ?) 
                    AND JSON_UNQUOTE(JSON_EXTRACT(freeentry, '$.durum')) = 'Onaylandı' 
                    AND YEAR(baslangic) = YEAR(CURDATE())
                ");
                $stmt->execute([$personel_id, ...$paid_types]);
                $used_unpaid = (int)$stmt->fetchColumn() ?: 0;
                
                $max_unpaid = 30;
                $remaining_unpaid = $max_unpaid - $used_unpaid;
                
                return [
                    'valid' => $remaining_unpaid >= $required_days,
                    'max_unpaid' => $max_unpaid,
                    'used_unpaid' => $used_unpaid,
                    'remaining_unpaid' => $remaining_unpaid,
                    'required_days' => $required_days,
                    'warning' => $remaining_unpaid < $required_days,
                    'calculation' => $calculation
                ];
            }
            
        } catch (Exception $e) {
            error_log("Error validating leave request: " . $e->getMessage());
            return [
                'valid' => false,
                'error' => 'Hesaplama hatası: ' . $e->getMessage()
            ];
        }
    }
}
