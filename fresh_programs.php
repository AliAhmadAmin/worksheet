<?php
/**
 * Discover Pakistan UHD TV - Fresh Programs & Production Pipeline Portal
 * Unified TV Broadcast Production (Pre-Prod, Shoot, Post-Prod), Stage Chat & Voice Notes, and Digital Breakdown
 */
require_once __DIR__ . '/includes/auth_check.php';

$userRolePg = strtolower($authUser['role'] ?? '');
$deptNamePg = strtolower($authUser['department_name'] ?? '');
$parentDeptPg = strtolower($authUser['parent_dept_name'] ?? '');
$desigPg = strtolower($authUser['designation'] ?? '');
$userIdPg = (int)($authUser['id'] ?? 0);

$isGlobalAdminPg = in_array($userRolePg, ['super_admin', 'admin', 'manager']);
$isHrMemberPg = ($userRolePg === 'hr' || stripos($deptNamePg, 'hr') !== false || !empty($authUser['can_manage_hr']));
$isHodPg = in_array($userRolePg, ['hod', 'deputy_hod']);

$allowedDeptKeywords = ['digital', 'program', 'production', 'news', 'creative', 'archive', 'studio', 'camera', 'broadcast', 'transmission', 'edit', 'content'];
$isDeptAllowedPg = false;
foreach ($allowedDeptKeywords as $kw) {
    if (stripos($deptNamePg, $kw) !== false || stripos($parentDeptPg, $kw) !== false || stripos($desigPg, $kw) !== false) {
        $isDeptAllowedPg = true;
        break;
    }
}
if (preg_match('/anchor|producer|host|director|researcher|script|editor/i', $desigPg)) {
    $isDeptAllowedPg = true;
}

$hasFreshProgPerm = !empty($authUser['can_access_fresh_programs']) || !empty($authUser['can_dispatch_programming']);
$canAccess = $isGlobalAdminPg || $isHrMemberPg || $isHodPg || $isDeptAllowedPg || $hasFreshProgPerm;

// Also allow any staff member explicitly assigned as Anchor, Producer, or Digital Editor on a program
if (!$canAccess && $userIdPg > 0) {
    try {
        $pdoCheck = getDbConnection();
        $stmtChkEd = $pdoCheck->prepare("SELECT 1 FROM digital_program_editors WHERE employee_id = ? LIMIT 1");
        $stmtChkEd->execute([$userIdPg]);
        if ($stmtChkEd->fetchColumn()) {
            $canAccess = true;
        } else {
            $colsChk = $pdoCheck->query("SHOW COLUMNS FROM digital_fresh_programs LIKE 'anchor_id'")->fetchAll();
            if (!empty($colsChk)) {
                $hasCamCol = !empty($pdoCheck->query("SHOW COLUMNS FROM digital_fresh_programs LIKE 'cameraman_id'")->fetchAll());
                $sqlRole = $hasCamCol
                    ? "SELECT 1 FROM digital_fresh_programs WHERE anchor_id = ? OR producer_id = ? OR cameraman_id = ? LIMIT 1"
                    : "SELECT 1 FROM digital_fresh_programs WHERE anchor_id = ? OR producer_id = ? LIMIT 1";
                $stmtChkRole = $pdoCheck->prepare($sqlRole);
                $stmtChkRole->execute($hasCamCol ? [$userIdPg, $userIdPg, $userIdPg] : [$userIdPg, $userIdPg]);
                if ($stmtChkRole->fetchColumn()) {
                    $canAccess = true;
                }
            }
        }
    } catch (Exception $e) {
        // Ignore schema check errors on first load
    }
}

if (!$canAccess) {
    header('Location: index.php');
    exit;
}

$currentPage = 'fresh_programs';
// Let includes/navbar.php choose the user's appropriate sidebar portal (Super Admin, Programming, Digital, etc.)

$pageScripts = ['assets/js/fresh_programs.js'];

// 1. Header (HTML DocType, Head, Shared Styling)
require_once __DIR__ . '/includes/header.php';

// 2. Navigation Bar
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Dedicated Fresh Programs Application Workspace Container -->
<main class="main-content">
    <?php
    // Modular Feature Views
    require_once __DIR__ . '/views/tab_fresh_programs.php';
    ?>
</main>

<?php
// 3. Interactive Modals
require_once __DIR__ . '/views/modals.php';

// 4. Page Scripts & Dynamic Loaders
require_once __DIR__ . '/includes/footer.php';
?>
