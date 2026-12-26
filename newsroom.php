<?php
/**
 * Discover Pakistan UHD TV - News Room & Broadcast Operations Portal
 * Dedicated Story Handover Pipeline, Ticker & Bulletin Dispatch, and Multi-Channel Digital Publishing
 */
require_once __DIR__ . '/includes/auth_check.php';

$userRoleNr = strtolower($authUser['role'] ?? '');
$deptNameNr = strtolower($authUser['department_name'] ?? '');
$isGlobalAdminNr = in_array($userRoleNr, ['super_admin', 'admin']);
$isHrMemberNr = ($userRoleNr === 'hr' || stripos($deptNameNr, 'hr') !== false || !empty($authUser['can_manage_hr']));
$isNewsMemberNr = (stripos($deptNameNr, 'news') !== false);
$isDigitalMemberNr = (stripos($deptNameNr, 'digital') !== false);
$hasNewsDispatchPerm = !empty($authUser['can_dispatch_newsroom']);
$canAccessNewsroom = $isGlobalAdminNr || $isHrMemberNr || $isNewsMemberNr || $isDigitalMemberNr || $hasNewsDispatchPerm;

if (!$canAccessNewsroom) {
    header('Location: index.php');
    exit;
}

$currentPage = 'newsroom';
$currentPortal = 'newsroom';
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['active_portal'] = 'newsroom';
}

// Page-specific script loading
$pageScripts = ['assets/js/newsroom.js'];

// 1. Header (HTML DocType, Head, Shared Styling)
require_once __DIR__ . '/includes/header.php';

// 2. Navigation Bar (Configured for News Room Workspace with Portal Switcher)
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Dedicated News Room Application Workspace Container -->
<main class="main-content">
    <?php
    // Modular Feature Views
    require_once __DIR__ . '/views/tab_newsroom.php';
    ?>
</main>

<?php
// 3. Interactive Modals
require_once __DIR__ . '/views/modals.php';

// 4. Page Scripts & Dynamic Loaders
require_once __DIR__ . '/includes/footer.php';
?>
