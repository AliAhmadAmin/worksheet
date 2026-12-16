<?php
/**
 * Discover Pakistan UHD TV - HR & People Operations Portal
 * Dedicated Department Workspace for Leave Management, Staff Profiles, and Monthly Payroll
 */
require_once __DIR__ . '/includes/auth_check.php';

// Ensure user has HR or Admin permissions (IT Admin is strictly blocked from HR Command Center)
$userRole = strtolower($authUser['role'] ?? '');
$deptName = strtolower($authUser['department_name'] ?? '');
$isGlobalAdmin = in_array($userRole, ['super_admin', 'admin']);
$isItAdmin = ($userRole === 'it_admin');
$isHrMember = !$isItAdmin && (in_array($userRole, ['hr']) || stripos($deptName, 'hr') !== false || stripos($deptName, 'human resource') !== false);
$canAccessHr = !$isItAdmin && ($isGlobalAdmin || $isHrMember || (!empty($authUser['can_manage_hr']) && !in_array($userRole, ['hod', 'deputy_hod'])));

if (!$canAccessHr) {
    header('Location: ' . ($isItAdmin ? 'attendance.php' : 'index.php'));
    exit;
}

$currentPage = 'hr';
$currentPortal = 'hr';
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['active_portal'] = 'hr';
}

// Page-specific script loading
$pageScripts = ['assets/js/hr.js'];

// 1. Header (HTML DocType, Head, Shared Styling)
require_once __DIR__ . '/includes/header.php';

// 2. Navigation Bar (Configured for HR Workspace with Portal Switcher)
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Dedicated HR Application Workspace Container -->
<main class="main-content">
    <?php
    // Core HR Management View (HR Dashboard, Leave Center, Monthly Payroll)
    require_once __DIR__ . '/views/tab_hr.php';
    ?>
</main>

<?php
// 3. Interactive Modals (Auth, HR Leave Form, Profile Editor, Payroll Editor)
require_once __DIR__ . '/views/modals.php';

// 4. Footer Scripts & Closing Tags
require_once __DIR__ . '/includes/footer.php';
?>
