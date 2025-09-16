<?php
/**
 * Centralized Permission Helpers
 * Single source of truth for permission checks backed by session data
 * Only uses externally provided permissions (no internal permission system)
 */

// Include security logging
require_once __DIR__ . '/SecurityLogger.php';

/**
 * Return session permissions array
 */
function get_session_permissions(): array {
    return isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])
        ? $_SESSION['permissions']
        : [];
}

/**
 * Check if current user has a specific permission string
 */
function hexample_companyermission(string $permission): bool {
    $perms = get_session_permissions();

    if (!in_array($permission, $perms, true)) {
        // Log permission denial
        log_permission_denial($permission, 'permission_check', [
            'available_permissions' => $perms,
            'permission_count' => count($perms)
        ]);
        return false;
    }

    return true;
}

/**
 * Check if current user has any of the given permissions
 */
function hasAny(array $permissions): bool {
    $perms = get_session_permissions();
    foreach ($permissions as $p) {
        if (in_array($p, $perms, true)) return true;
    }
    return false;
}

/**
 * Check if current user has all of the given permissions
 */
function hasAll(array $permissions): bool {
    $perms = get_session_permissions();
    foreach ($permissions as $p) {
        if (!in_array($p, $perms, true)) return false;
    }
    return true;
}

/**
 * System admin check
 */
function isSystemAdmin(): bool {
    $perms = get_session_permissions();
    return in_array('Administrator', $perms, true) || in_array('system_administrator', $perms, true);
}

/**
 * ERP module permission check - comprehensive external permission system
 */
function hasErpPermission(string $module, string $action): bool {
    $perms = get_session_permissions();

    // Direct permission check without internal mapping
    $permission = $action . '_' . $module . '_hr';

    // Handle special cases for Turkish module names
    if ($module === 'personel') {
        $permission = $action . '_personnel_hr';
    } elseif ($module === 'departman') {
        $permission = $action . '_department_hr';
    }

    if (!in_array($permission, $perms, true) && !isSystemAdmin()) {
        // Log permission denial
        log_permission_denial($permission, $module, [
            'action' => $action,
            'module' => $module,
            'available_permissions' => $perms,
            'is_system_admin' => isSystemAdmin()
        ]);
        return false;
    }

    return true;
}

/**
 * Check if user has personnel management permissions
 */
function hexample_companyersonnelPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_personnel_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has department management permissions
 */
function hasDepartmentPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_department_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has leave management permissions
 */
function hasLeavePermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_izin_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has log management permissions
 */
function hasLogPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_log_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has demirbas management permissions
 */
function hasDemirbexample_companyermission(string $action): bool {
    $perms = get_session_permissions();
    
    // Check for full demirbas management permission (existing) - HIGHEST PRIORITY
    $fullPermission = $action . '_department_hr'; // demirbas uses department permissions currently
    $hasFullPermission = in_array($fullPermission, $perms, true) || isSystemAdmin();
    
    // If user has full permission, they can do everything (no restrictions)
    if ($hasFullPermission) {
        return true;
    }
    
    // Check for restricted demirbas permission - ONLY if no higher permissions
    $restrictedPermission = 'can_add_a_new_demirbas_but_not_edit_or_delete_other_demirbas_if_not_created_by_same_user_hr';
    $hasRestrictedPermission = in_array($restrictedPermission, $perms, true);
    
    // If user has only restricted permission, they can only create and view
    if ($hasRestrictedPermission) {
        return in_array($action, ['create', 'view'], true);
    }
    
    return false;
}

/**
 * Check if user can edit/delete a specific demirbas (ownership check)
 */
function canModifyDemirbas(int $demirbasId, int $currentUserId): bool {
    $perms = get_session_permissions();
    
    // System admin can modify any demirbas - HIGHEST PRIORITY
    if (isSystemAdmin()) {
        return true;
    }
    
    // Check if user has full demirbas management permission - HIGH PRIORITY
    $hasFullPermission = in_array('edit_any_department_hr', $perms, true);
    if ($hasFullPermission) {
        return true;
    }
    
    // Check if user has restricted permission and owns the demirbas - ONLY if no higher permissions
    $restrictedPermission = 'can_add_a_new_demirbas_but_not_edit_or_delete_other_demirbas_if_not_created_by_same_user_hr';
    if (in_array($restrictedPermission, $perms, true)) {
        // Check ownership in database
        try {
            $dbManager = DatabaseManager::getInstance();
            $pdo = $dbManager->getConnection('main');
            
            $stmt = $pdo->prepare("SELECT created_by FROM demirbas WHERE demirbasid = ?");
            $stmt->execute([$demirbasId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result && (int)$result['created_by'] === $currentUserId;
        } catch (Exception $e) {
            error_log('Demirbas ownership check error: ' . $e->getMessage());
            return false;
        }
    }
    
    return false;
}

/**
 * Check if user has system administration permissions
 */
function hasSystemPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_system_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has reporting permissions
 */
function hasReportingPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_report_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Check if user has integration permissions
 */
function hasIntegrationPermission(string $action): bool {
    $perms = get_session_permissions();
    
    $permission = $action . '_integration_hr';
    return in_array($permission, $perms, true) || isSystemAdmin();
}

/**
 * Get all available permissions for the system
 * ONLY these 52 permissions are allowed - no fallbacks or alternatives
 */
function getAllAvailablePermissions(): array {
    return [
        'Administrator',
        'system_administrator',
        
        // Dashboard
        'view_dashboard_hr',
        'view_sensitive_analytics_hr',
        
        // Personnel Management
        'view_personnel_list_hr',
        'view_my_personnel_details_hr',
        'view_others_personnel_details_hr',
        'create_new_personnel_hr',
        'edit_any_personnel_hr',
        'edit_my_personnel_hr',
        'delete_any_personnel_hr',
        'delete_my_personnel_hr',
        
        // Department Management
        'view_departments_list_hr',
        'view_department_details_hr',
        'create_new_department_hr',
        'edit_any_department_hr',
        'delete_any_department_hr',
        'manage_company_documents',
        'edit_company_profile',
        
        // Leave Management
        'view_personnel_izin_durumu_list_hr',
        'add_new_izin_days_for_myself_hr',
        'add_new_izin_days_for_anyone_hr',
        'edit_izin_days_for_myself_hr',
        'edit_izin_days_for_anyone_hr',
        'reset_izin_days_for_myself_hr',
        'reset_izin_days_for_anyone_hr',
        'make_izin_talebi_your_my_user_hr',
        'make_izin_talebi_for_any_user_hr',
        
        // Pending Leave Management
        'view_bekleyen_izinler_list_hr',
        'view_only_my_bekleyen_izinler_list_hr',
        'approve_bekleyen_izinler_of_anyone_hr',
        'reject_bekleyen_izinler_of_anyone_hr',
        
        // Log Management
        'view_logs_page_in_full_hr',
        'view_logs_page_for_only_my_user_hr',
        'delete_my_own_logs_hr',
        'delete_others_logs_hr',
        
        // HR Control Center
        'view_hr_control_center_hr',
        'view_current_personel_eslestirmeleri_in_hr_control_center_hr',
        'add_new_personel_eslestirmeleri_for_anyone_in_hr_control_center_hr',
        'add_new_personel_eslestirmeleri_for_my_user_in_hr_control_center_hr',
        'delete_anyones_personel_eslestirmeleri_in_hr_control_center_hr',
        
        // Demirbas Management
        'can_add_a_new_demirbas_but_not_edit_or_delete_other_demirbas_if_not_created_by_same_user_hr',
        
        // Hierarchy Management
        'view_hierarchy_hr',
        'assign_manager_hr',
        'edit_hierarchy_hr',
        
        //HR user match with personnel
        'delete_my_users_personel_eslestirmeleri_in_hr_control_center_hr'
    ];
}

?>


