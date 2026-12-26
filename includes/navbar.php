<?php
if (empty($currentPortal)) {
    $userRolePortal = strtolower($authUser['role'] ?? '');
    $userDeptPortal = strtolower($authUser['department_name'] ?? '');
    $userParentDeptPortal = strtolower($authUser['parent_dept_name'] ?? '');
    $isGlobalAdminPortal = in_array($userRolePortal, ['super_admin', 'admin']);

    if ($isGlobalAdminPortal) {
        $currentPortal = !empty($_SESSION['active_portal']) ? $_SESSION['active_portal'] : 'hr';
    } elseif ($userRolePortal === 'it_admin') {
        $currentPortal = 'it';
    } elseif ($userRolePortal === 'hr' || stripos($userDeptPortal, 'hr') !== false || stripos($userDeptPortal, 'human resource') !== false || (!empty($authUser['can_manage_hr']) && !in_array($userRolePortal, ['hod', 'deputy_hod']))) {
        $currentPortal = 'hr';
    } elseif (stripos($userDeptPortal, 'news') !== false || stripos($userParentDeptPortal, 'news') !== false) {
        $currentPortal = 'newsroom';
    } elseif (stripos($userDeptPortal, 'prog') !== false || stripos($userParentDeptPortal, 'prog') !== false) {
        $currentPortal = 'programming';
    } else {
        $currentPortal = 'digital';
    }
}

$navUserName = htmlspecialchars($authUser['name'] ?? 'Employee');
$navInitial = !empty($authUser['name']) ? strtoupper(mb_substr($authUser['name'], 0, 1)) : '👤';
$navRoleRaw = strtolower($authUser['role'] ?? 'employee');
$navDesigClean = trim($authUser['designation'] ?? '');
$navRoleMap = [
    'super_admin' => 'Super Admin',
    'admin' => 'Super Admin',
    'hr' => 'HR Manager',
    'it_admin' => 'IT Admin',
    'hod' => 'HOD / Manager',
    'deputy_hod' => 'Deputy HOD',
    'shift_supervisor' => 'Shift Supervisor',
    'team_lead' => 'Team Lead',
    'coordinator' => 'Coordinator',
    'quality_auditor' => 'Quality Auditor'
];
if (in_array($navRoleRaw, ['super_admin', 'admin'], true)) {
    $navRoleTag = 'Super Admin';
} elseif ($navDesigClean !== '') {
    $navRoleTag = htmlspecialchars($navDesigClean);
} else {
    $navRoleTag = $navRoleMap[$navRoleRaw] ?? 'Staff';
}
$navDesig = htmlspecialchars($navDesigClean ?: ($navRoleMap[$navRoleRaw] ?? 'Staff'));
$navAvatar = $authUser['avatar'] ?? null;
$navRoleClass = strtolower($authUser['role'] ?? 'employee');
$userRole = strtolower($authUser['role'] ?? '');
$navDeptLower = strtolower($authUser['department_name'] ?? '');
$isGlobalAdminNav = in_array($userRole, ['super_admin', 'admin']);
$isItAdminNav = ($userRole === 'it_admin');
$isHrNav = !$isItAdminNav && ($userRole === 'hr' || stripos($navDeptLower, 'hr') !== false || stripos($navDeptLower, 'human resource') !== false || (!empty($authUser['can_manage_hr']) && !in_array($userRole, ['hod', 'deputy_hod'])));
$isHodNav = in_array($userRole, ['hod', 'deputy_hod']);
$brandHomeUrl = ($isGlobalAdminNav || $isHrNav) ? 'hr.php' : (($isHodNav || $isItAdminNav) ? 'attendance.php' : 'index.php');
?>

<!-- Mobile Top Header Bar -->
<header class="mobile-top-bar">
    <div class="mobile-top-left">
        <button type="button" class="sidebar-toggle-btn" onclick="toggleMobileSidebar()" aria-label="Toggle Navigation Menu">
            <span class="toggle-bar"></span>
            <span class="toggle-bar"></span>
            <span class="toggle-bar"></span>
        </button>
        <a href="<?= $brandHomeUrl ?>" class="mobile-brand">
            <img src="assets/img/logo.svg" alt="Discover Pakistan UHD TV" class="mobile-brand-logo">
        </a>
    </div>
    <div class="mobile-top-right">
        <button type="button" class="btn-switcher dp-notif-trigger" onclick="toggleNotificationsPanel(event)" title="Notifications" style="position: relative;">
            <span>🔔</span>
            <span class="dp-notif-badge" style="display: none; position: absolute; top: -4px; right: -4px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 99px; background: #ef4444; color: #ffffff; font-size: 10px; font-weight: 800; align-items: center; justify-content: center; line-height: 1; border: 2px solid var(--bg-card);">0</span>
        </button>
        <button type="button" class="btn-switcher mobile-theme-btn" onclick="toggleThemeQuick()" title="Toggle Dark/Light Mode">
            <span class="theme-icon-indicator">🌙</span>
        </button>
        <div class="mobile-user-avatar" onclick="openMyProfileModal()" title="<?= $navUserName ?> (Click for profile)">
            <?php if ($navAvatar): ?>
                <img src="<?= htmlspecialchars($navAvatar) ?>" alt="<?= $navUserName ?>" onerror="this.outerHTML='<?= $navInitial ?>'">
            <?php else: ?>
                <?= $navInitial ?>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- Mobile Sidebar Backdrop Overlay -->
<div class="sidebar-backdrop" id="sidebar-backdrop" onclick="toggleMobileSidebar()"></div>

<!-- Main Application Sidebar -->
<aside class="app-sidebar" id="app-sidebar">
    <!-- Sidebar Header (Brand & Portal Selector) -->
    <div class="sidebar-header">
        <div class="sidebar-brand-wrapper">
            <a href="<?= $brandHomeUrl ?>" class="sidebar-brand-link">
                <img src="assets/img/logo.svg" alt="Discover Pakistan UHD TV" class="brand-logo-img">
            </a>
            <div style="display: inline-flex; align-items: center; gap: 4px;">
                <button type="button" class="dp-notif-trigger" onclick="toggleNotificationsPanel(event)" title="Notifications" style="position: relative; width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-card); color: var(--text-main); font-size: 14px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">
                    <span>🔔</span>
                    <span class="dp-notif-badge" style="display: none; position: absolute; top: -5px; right: -5px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 99px; background: #ef4444; color: #ffffff; font-size: 10px; font-weight: 800; align-items: center; justify-content: center; line-height: 1; border: 2px solid var(--bg-card);">0</span>
                </button>
                <button type="button" class="sidebar-close-btn" onclick="toggleMobileSidebar()" aria-label="Close sidebar">✕</button>
            </div>
        </div>

        <!-- Department Workspace Portal Switcher Dropdown (Super Admin / Global Admins Only) -->
        <?php 
        $userRole = strtolower($authUser['role'] ?? 'employee');
        $userDept = strtolower($authUser['department_name'] ?? '');
        $userParentDept = strtolower($authUser['parent_dept_name'] ?? '');
        $isGlobalAdmin = in_array($userRole, ['super_admin', 'admin']);
        $isItAdminRole = ($userRole === 'it_admin');
        $isHrRole = !$isItAdminRole && ($userRole === 'hr' || (stripos($userDept, 'hr') !== false && $userRole !== 'hod') || ($userRole === 'hod' && stripos($userDept, 'hr') !== false));
        $canSwitchPortals = $isGlobalAdmin;
        $isNewsDept = (stripos($userDept, 'news') !== false);
        $isProgDept = (stripos($userDept, 'prog') !== false);
        $isDigitalDept = (stripos($userDept, 'digital') !== false || stripos($userParentDept, 'digital') !== false);
        $userDesigNav = strtolower($authUser['designation'] ?? '');

        $hasProgDispatchPerm = !empty($authUser['can_dispatch_programming']);
        $hasNewsDispatchPerm = !empty($authUser['can_dispatch_newsroom']);
        $hasDocsPerm = !empty($authUser['can_manage_documentaries']);
        $hasFreshProgPerm = !empty($authUser['can_access_fresh_programs']) || $hasProgDispatchPerm;

        // Access permissions (department defaults + explicit per-user Media & Handover desk flags):
        $canViewNewsHandover = $isGlobalAdmin || $isHrRole || $isNewsDept || $isDigitalDept || $hasNewsDispatchPerm;
        $canViewProgHandover = $isGlobalAdmin || $isHrRole || $isProgDept || $isDigitalDept || $hasProgDispatchPerm;
        $canViewDocsDesk = $isGlobalAdmin || $isHrRole || $isProgDept || $isDigitalDept || $hasDocsPerm || in_array($userRole, ['hod', 'deputy_hod'], true);
        $canViewFreshPrograms = $isGlobalAdmin || $isHrRole || $isProgDept || $isDigitalDept || $isNewsDept || $hasFreshProgPerm || in_array($userRole, ['hod', 'deputy_hod'], true)
            || preg_match('/production|creative|archive|studio|camera|broadcast|transmission|edit|content/i', $userDept . ' ' . $userParentDept)
            || preg_match('/anchor|producer|host|director|researcher|script|editor/i', $userDesigNav);
        $canViewManagement = $isGlobalAdmin || $isHrRole || in_array($userRole, ['hod', 'deputy_hod']) || !empty($authUser['can_view_reports']) || !empty($authUser['can_view_attendance']) || !empty($authUser['can_manage_employees']);
        $isHodNav = in_array($userRole, ['hod', 'deputy_hod']);
        $userRequiresWorksheet = !isset($authUser['requires_worksheet']) || ((int)$authUser['requires_worksheet'] === 1);
        $canSeeWorksheetNav = $isGlobalAdmin || $isHrRole || $isHodNav || !empty($authUser['can_inspect_sheets']) || !empty($authUser['can_log_mistakes']) || $userRequiresWorksheet;
        ?>
        <?php if (!$isGlobalAdmin): ?>
        <div class="portal-switcher-wrapper static-portal" style="position: relative;">
            <div class="portal-switcher-btn" style="cursor: default; pointer-events: none;" title="<?= htmlspecialchars($authUser['department_name'] ?? 'Department') ?> Workspace">
                <span class="portal-icon"><?= $currentPortal === 'it' ? '🛠️' : ($currentPortal === 'hr' ? '💼' : ($currentPortal === 'newsroom' ? '📺' : ($currentPortal === 'programming' ? '📡' : '🎬'))) ?></span>
                <div class="portal-text-block">
                    <span class="portal-eyebrow"><?= $currentPortal === 'it' ? 'SYSTEMS' : 'DEPARTMENT' ?></span>
                    <span class="portal-name"><?= $currentPortal === 'it' ? 'IT &amp; Systems' : htmlspecialchars($authUser['department_name'] ?? ($currentPortal === 'hr' ? 'HR & People' : ($currentPortal === 'newsroom' ? 'News Room' : ($currentPortal === 'programming' ? 'Programming' : 'Digital Media')))) ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Navigation Menu Scrollable Area -->
    <nav class="sidebar-nav" id="app-sidebar-nav" data-portal="<?= htmlspecialchars($isGlobalAdmin ? 'super_admin' : $currentPortal) ?>">
    <?php if ($isGlobalAdmin): ?>
        <?php $activeNavPage = $currentPage ?? 'hr'; ?>
        <!-- Executive & HR Category (Daily Use) -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">EXECUTIVE &amp; HR</div>
            <a href="hr.php" class="nav-btn <?= ($activeNavPage === 'hr') ? 'active' : '' ?>" data-tab="tab-hr" data-route="hr">
                <span class="nav-icon">📊</span>
                <span class="nav-label">HR Dashboard</span>
            </a>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">👥</span>
                <span class="nav-label">Staff Attendance</span>
            </a>
        </div>

        <!-- Workspace & Operations Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">WORKSPACE &amp; OPS</div>
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <a href="reports.php" class="nav-btn <?= ($activeNavPage === 'reports') ? 'active' : '' ?>" data-tab="tab-reports" data-route="reports">
                <span class="nav-icon">📈</span>
                <span class="nav-label">Matrix Reports</span>
            </a>
        </div>

        <!-- Media & Handovers Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">MEDIA &amp; HANDOVERS</div>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
                <span class="nav-badge pending-fresh-programs-badge" style="display: none; background: #059669; color: #fff;">0</span>
            </a>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
                <span class="nav-badge pending-documentaries-badge" style="display: none; background: #6366f1; color: #fff;">0</span>
            </a>
        </div>

        <!-- Requests & Notices Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">REQUESTS &amp; NOTICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Requests</span>
                <span id="pending-leaves-badge" class="nav-badge badge-warning pending-leaves-badge" style="display: none; background: #ea580c; color: #fff;">0</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
                <span id="pending-punch-badge" class="nav-badge badge-warning pending-punch-badge" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
                <span id="pending-loans-badge" class="nav-badge badge-info pending-loans-badge" style="display: none; background: #0284c7; color: #fff;">0</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel &amp; Food</span>
                <span id="pending-claims-badge" class="nav-badge badge-info" style="display: none;">0</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary &amp; Fines</span>
            </a>
        </div>

        <!-- Administration & Finance (Periodic / Monthly) -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE &amp; FINANCE</div>
            <a href="roster.php" class="nav-btn <?= ($activeNavPage === 'roster') ? 'active' : '' ?>" data-tab="tab-roster" data-route="roster">
                <span class="nav-icon">📅</span>
                <span class="nav-label">Duty Roster</span>
            </a>
            <a href="payroll.php" class="nav-btn <?= ($activeNavPage === 'payroll') ? 'active' : '' ?>" data-tab="tab-hr-payroll" data-route="payroll">
                <span class="nav-icon">💰</span>
                <span class="nav-label">Payroll &amp; Salaries</span>
            </a>
            <a href="employees.php" class="nav-btn <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">📁</span>
                <span class="nav-label">Staff Directory</span>
            </a>
        </div>

    <?php elseif ($currentPortal === 'digital'): ?>
        <?php 
        $isHodNav = in_array($userRole, ['hod', 'deputy_hod']); 
        $activeNavPage = $currentPage ?? ($isHodNav ? 'attendance' : 'worksheet');
        ?>
        <!-- Workspace Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">WORKSPACE</div>
            <?php if ($isHodNav): ?>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Team Dashboard</span>
            </a>
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <?php elseif ($canSeeWorksheetNav): ?>
            <a href="index.php" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <?php if ($canViewNewsHandover): ?>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewProgHandover): ?>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewFreshPrograms): ?>
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
                <span class="nav-badge pending-fresh-programs-badge" style="display: none; background: #059669; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewDocsDesk): ?>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
                <span class="nav-badge pending-documentaries-badge" style="display: none; background: #6366f1; color: #fff;">0</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- People & Services Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE & SERVICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Portal</span>
                <span class="nav-badge badge-warning pending-leaves-badge" style="display: none; background: #ea580c; color: #fff;">0</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
                <span class="nav-badge badge-warning pending-punch-badge" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
                <span class="nav-badge badge-info pending-loans-badge" style="display: none; background: #0284c7; color: #fff;">0</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel & Food</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary & Fines</span>
            </a>
        </div>

        <!-- Department Management Category -->
        <div class="sidebar-nav-group admin-only" style="<?= $canViewManagement ? '' : 'display: none;' ?>">
            <div class="sidebar-nav-title">MANAGEMENT</div>
            <a href="roster.php" class="nav-btn admin-only <?= ($activeNavPage === 'roster') ? 'active' : '' ?>" data-tab="tab-roster" data-route="roster">
                <span class="nav-icon">📅</span>
                <span class="nav-label">Duty Roster</span>
            </a>
            <a href="reports.php" class="nav-btn admin-only <?= ($activeNavPage === 'reports') ? 'active' : '' ?>" data-tab="tab-reports" data-route="reports">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Matrix Reports</span>
            </a>
            <?php if (!$isHodNav): ?>
            <a href="attendance.php" class="nav-btn admin-only <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">👥</span>
                <span class="nav-label">Live Attendance</span>
            </a>
            <?php endif; ?>
            <a href="employees.php" class="nav-btn admin-only <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">⚙️</span>
                <span class="nav-label">Manage Staff</span>
            </a>
        </div>

    <?php elseif ($currentPortal === 'newsroom'): ?>
        <?php 
        $isHodNav = in_array($userRole, ['hod', 'deputy_hod']); 
        $activeNavPage = $currentPage ?? ($isHodNav ? 'attendance' : 'worksheet');
        ?>
        <!-- News Room Operations Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">WORKSPACE</div>
            <?php if ($isHodNav): ?>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Team Dashboard</span>
            </a>
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php else: ?>
            <?php if ($canSeeWorksheetNav): ?>
            <a href="index.php" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <?php endif; ?>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <?php if ($canViewProgHandover): ?>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewFreshPrograms): ?>
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
                <span class="nav-badge pending-fresh-programs-badge" style="display: none; background: #059669; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewDocsDesk): ?>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
                <span class="nav-badge pending-documentaries-badge" style="display: none; background: #6366f1; color: #fff;">0</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- People & Services Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE & SERVICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Portal</span>
                <span class="nav-badge badge-warning pending-leaves-badge" style="display: none; background: #ea580c; color: #fff;">0</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
                <span class="nav-badge badge-warning pending-punch-badge" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
                <span class="nav-badge badge-info pending-loans-badge" style="display: none; background: #0284c7; color: #fff;">0</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel & Food</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary & Fines</span>
            </a>
        </div>

        <!-- Department Management Category -->
        <div class="sidebar-nav-group admin-only" style="<?= $canViewManagement ? '' : 'display: none;' ?>">
            <div class="sidebar-nav-title">MANAGEMENT</div>
            <a href="roster.php" class="nav-btn admin-only <?= ($activeNavPage === 'roster') ? 'active' : '' ?>" data-tab="tab-roster" data-route="roster">
                <span class="nav-icon">📅</span>
                <span class="nav-label">Duty Roster</span>
            </a>
            <a href="reports.php" class="nav-btn admin-only <?= ($activeNavPage === 'reports') ? 'active' : '' ?>" data-tab="tab-reports" data-route="reports">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Matrix Reports</span>
            </a>
            <?php if (!$isHodNav): ?>
            <a href="attendance.php" class="nav-btn admin-only <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">👥</span>
                <span class="nav-label">Live Attendance</span>
            </a>
            <?php endif; ?>
            <a href="employees.php" class="nav-btn admin-only <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">⚙️</span>
                <span class="nav-label">Manage Staff</span>
            </a>
        </div>

    <?php elseif ($currentPortal === 'programming'): ?>
        <?php 
        $isHodNav = in_array($userRole, ['hod', 'deputy_hod']); 
        $activeNavPage = $currentPage ?? ($isHodNav ? 'attendance' : 'worksheet');
        ?>
        <!-- Programming Operations Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">WORKSPACE</div>
            <?php if ($isHodNav): ?>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Team Dashboard</span>
            </a>
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <?php if ($canViewProgHandover): ?>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php else: ?>
            <?php if ($canSeeWorksheetNav): ?>
            <a href="index.php" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewProgHandover): ?>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <?php if ($canViewNewsHandover): ?>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewFreshPrograms): ?>
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
                <span class="nav-badge pending-fresh-programs-badge" style="display: none; background: #059669; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewDocsDesk): ?>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
                <span class="nav-badge pending-documentaries-badge" style="display: none; background: #6366f1; color: #fff;">0</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- People & Services Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE & SERVICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Portal</span>
                <span class="nav-badge badge-warning pending-leaves-badge" style="display: none; background: #ea580c; color: #fff;">0</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
                <span class="nav-badge badge-warning pending-punch-badge" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
                <span class="nav-badge badge-info pending-loans-badge" style="display: none; background: #0284c7; color: #fff;">0</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel & Food</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary & Fines</span>
            </a>
        </div>

        <!-- Department Management Category -->
        <div class="sidebar-nav-group admin-only" style="<?= $canViewManagement ? '' : 'display: none;' ?>">
            <div class="sidebar-nav-title">MANAGEMENT</div>
            <a href="roster.php" class="nav-btn admin-only <?= ($activeNavPage === 'roster') ? 'active' : '' ?>" data-tab="tab-roster" data-route="roster">
                <span class="nav-icon">📅</span>
                <span class="nav-label">Duty Roster</span>
            </a>
            <a href="reports.php" class="nav-btn admin-only <?= ($activeNavPage === 'reports') ? 'active' : '' ?>" data-tab="tab-reports" data-route="reports">
                <span class="nav-icon">📊</span>
                <span class="nav-label">Matrix Reports</span>
            </a>
            <?php if (!$isHodNav): ?>
            <a href="attendance.php" class="nav-btn admin-only <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">👥</span>
                <span class="nav-label">Live Attendance</span>
            </a>
            <?php endif; ?>
            <a href="employees.php" class="nav-btn admin-only <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">⚙️</span>
                <span class="nav-label">Manage Staff</span>
            </a>
        </div>

    <?php elseif ($currentPortal === 'it'): ?>
        <?php $activeNavPage = $currentPage ?? 'attendance'; ?>
        <!-- IT & Systems Operations Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">IT &amp; SYSTEMS</div>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">📟</span>
                <span class="nav-label">Biometric &amp; Attendance</span>
            </a>
            <a href="employees.php" class="nav-btn <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">🔑</span>
                <span class="nav-label">Staff Accounts &amp; IDs</span>
            </a>
        </div>

        <!-- Personal Workspace Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">MY WORKSPACE</div>
            <?php if ($userRequiresWorksheet): ?>
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">My WorkSheet</span>
            </a>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">My Tasks</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
        </div>

        <!-- Personal People & Services Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE &amp; SERVICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Portal</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel &amp; Food</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary &amp; Fines</span>
            </a>
        </div>

    <?php elseif ($currentPortal === 'hr'): ?>
        <?php $activeNavPage = $currentPage ?? 'hr'; ?>
        <!-- Executive HR Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">EXECUTIVE</div>
            <a href="hr.php" class="nav-btn <?= ($activeNavPage === 'hr') ? 'active' : '' ?>" data-tab="tab-hr" data-route="hr">
                <span class="nav-icon">📊</span>
                <span class="nav-label">HR Dashboard</span>
            </a>
            <a href="roster.php" class="nav-btn <?= ($activeNavPage === 'roster') ? 'active' : '' ?>" data-tab="tab-roster" data-route="roster">
                <span class="nav-icon">📅</span>
                <span class="nav-label">Duty Roster</span>
            </a>
            <a href="attendance.php" class="nav-btn <?= ($activeNavPage === 'attendance') ? 'active' : '' ?>" data-tab="tab-attendance" data-route="attendance">
                <span class="nav-icon">👥</span>
                <span class="nav-label">Staff Attendance</span>
            </a>
        </div>

        <!-- Requests & Notices Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">REQUESTS & NOTICES</div>
            <a href="leaves.php" class="nav-btn <?= ($activeNavPage === 'leaves') ? 'active' : '' ?>" data-tab="tab-hr-leaves" data-route="leaves">
                <span class="nav-icon">🏖️</span>
                <span class="nav-label">Leave Requests</span>
                <span id="pending-leaves-badge" class="nav-badge badge-warning pending-leaves-badge" style="display: none; background: #ea580c; color: #fff;">0</span>
            </a>
            <a href="punch_corrections.php" class="nav-btn <?= ($activeNavPage === 'punch_corrections') ? 'active' : '' ?>" data-tab="tab-hr-punch-corrections" data-route="punch_corrections">
                <span class="nav-icon">⏱️</span>
                <span class="nav-label">Punch Corrections</span>
                <span id="pending-punch-badge" class="nav-badge badge-warning pending-punch-badge" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <a href="loans.php" class="nav-btn <?= ($activeNavPage === 'loans') ? 'active' : '' ?>" data-tab="tab-hr-loans" data-route="loans">
                <span class="nav-icon">💳</span>
                <span class="nav-label">Advance Salary</span>
                <span id="pending-loans-badge" class="nav-badge badge-info pending-loans-badge" style="display: none; background: #0284c7; color: #fff;">0</span>
            </a>
            <a href="claims.php" class="nav-btn <?= ($activeNavPage === 'claims') ? 'active' : '' ?>" data-tab="tab-hr-claims" data-route="claims">
                <span class="nav-icon">⛽</span>
                <span class="nav-label">Fuel, Travel & Food</span>
                <span id="pending-claims-badge" class="nav-badge badge-info" style="display: none;">0</span>
            </a>
            <a href="notices.php" class="nav-btn <?= ($activeNavPage === 'notices') ? 'active' : '' ?>" data-tab="tab-hr-notices" data-route="notices">
                <span class="nav-icon">📢</span>
                <span class="nav-label">Notice Board</span>
            </a>
            <a href="fines.php" class="nav-btn <?= ($activeNavPage === 'fines') ? 'active' : '' ?>" data-tab="tab-hr-fines" data-route="fines">
                <span class="nav-icon">⚠️</span>
                <span class="nav-label">Disciplinary & Fines</span>
            </a>
        </div>

        <!-- People & Payroll Category -->
        <div class="sidebar-nav-group">
            <div class="sidebar-nav-title">PEOPLE & FINANCE</div>
            <a href="payroll.php" class="nav-btn <?= ($activeNavPage === 'payroll') ? 'active' : '' ?>" data-tab="tab-hr-payroll" data-route="payroll">
                <span class="nav-icon">💰</span>
                <span class="nav-label">Payroll & Salaries</span>
            </a>
            <a href="employees.php" class="nav-btn admin-only <?= ($activeNavPage === 'employees') ? 'active' : '' ?>" data-tab="tab-employees" data-route="employees">
                <span class="nav-icon">📁</span>
                <span class="nav-label">Staff Directory</span>
            </a>
        </div>
    <?php endif; ?>
    </nav>

    <!-- Sidebar Footer: Single Slim Account Trigger (Opens Account Popover) -->
    <div class="sidebar-footer sb-footer-compact">
        <button type="button" class="sb-account-trigger" id="nav-user-badge" onclick="toggleAccountMenu(event)" title="Account, Settings & Theme" aria-haspopup="true" aria-expanded="false">
            <div id="nav-user-avatar" class="user-avatar sb-account-avatar">
                <?php if ($navAvatar): ?>
                    <img src="<?= htmlspecialchars($navAvatar) ?>" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;" alt="<?= $navUserName ?>" onerror="this.outerHTML='<?= $navInitial ?>'">
                <?php else: ?>
                    <?= $navInitial ?>
                <?php endif; ?>
            </div>
            <div class="user-info sb-account-info">
                <span id="nav-user-name" class="user-name" title="<?= $navUserName ?>"><?= $navUserName ?></span>
                <span id="nav-user-role" class="user-role-tag <?= $navRoleClass ?>"><?= $navRoleTag ?></span>
            </div>
            <svg class="sb-account-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="7 15 12 20 17 15"/><polyline points="7 9 12 4 17 9"/></svg>
        </button>
    </div>
</aside>

<!-- Floating Account Popover Menu (Profile & Settings, Theme, Sign Out) -->
<div id="sb-account-popover" class="sb-account-popover" style="display: none;" role="menu">
    <button type="button" class="sb-acct-item" onclick="closeAccountMenu(); openMyProfileModal();" role="menuitem">
        <span class="sb-acct-ico sb-acct-ico-profile">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        </span>
        <span class="sb-acct-label">Profile &amp; Settings</span>
    </button>

    <button type="button" id="theme-toggle-btn" class="sb-acct-item" role="menuitem">
        <span class="sb-acct-ico sb-acct-ico-theme theme-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </span>
        <span class="sb-acct-label theme-label">Dark Mode</span>
        <span id="sb-theme-pill" class="sb-theme-pill">Off</span>
    </button>

    <div class="sb-acct-divider"></div>

    <a href="logout.php" class="sb-acct-item sb-acct-logout" onclick="closeAccountMenu(); return handleLogout(event);" role="menuitem">
        <span class="sb-acct-ico sb-acct-ico-logout">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </span>
        <span class="sb-acct-label">Logout</span>
    </a>
</div>

<!-- Global In-App Notification Center + PWA Install & Web Push Controls -->
<div id="dp-notif-panel" class="dp-notif-panel" style="display: none;">
    <!-- 1. Clean Single Header -->
    <div class="dp-notif-hdr">
        <div class="dp-notif-hdr-left">
            <span class="dp-notif-title">Notifications</span>
            <span id="dp-notif-hdr-count" class="dp-notif-hdr-count" style="display: none;">0</span>
        </div>
        <div class="dp-notif-hdr-actions">
            <button type="button" id="dp-btn-toggle-sound" class="dp-notif-icon-btn" onclick="toggleNotifSound()" title="Notification sound: On">🔊</button>
            <button type="button" id="dp-btn-push-hdr" class="dp-notif-icon-btn dp-notif-icon-active" onclick="toggleBrowserPushNotifications()" title="Push alerts enabled (click to disable)" style="display: none;">🔔</button>
            <button type="button" class="dp-notif-icon-btn" onclick="closeNotificationsPanel()" title="Close" aria-label="Close notifications">✕</button>
        </div>
    </div>

    <!-- 2. Slim Filter & Quick Actions Bar -->
    <div class="dp-notif-bar">
        <div class="dp-notif-seg" role="tablist">
            <button type="button" id="dp-ntab-all" class="dp-notif-seg-btn active" onclick="setNotifFilter('all')">All</button>
            <button type="button" id="dp-ntab-unread" class="dp-notif-seg-btn" onclick="setNotifFilter('unread')">Unread</button>
        </div>
        <div class="dp-notif-bar-links">
            <button type="button" id="dp-btn-mark-all" class="dp-notif-link-btn" onclick="markAllNotificationsRead()">Mark all read</button>
            <span class="dp-notif-sep">·</span>
            <button type="button" class="dp-notif-link-btn muted" onclick="clearReadNotifications()" title="Remove read notifications">Clear read</button>
        </div>
    </div>

    <!-- 3. Notification Feed -->
    <div id="dp-notif-list" class="dp-notif-list">
        <div style="text-align: center; padding: 32px 16px; color: var(--text-muted); font-size: 12px;">Loading...</div>
    </div>

    <!-- 4. Smart Auto-Hiding Footer (Only visible when Push is off or PWA Install is available) -->
    <div id="dp-notif-footer" class="dp-notif-footer" style="display: none;">
        <button type="button" id="dp-btn-toggle-push" class="dp-notif-foot-btn" onclick="toggleBrowserPushNotifications()" style="display: none;">
            <span>🔔</span><span>Enable Push</span>
        </button>
        <button type="button" id="dp-btn-install-pwa" class="dp-notif-foot-btn primary" onclick="triggerPwaInstall()" style="display: none;">
            <span>📲</span><span>Install App</span>
        </button>
    </div>
    <div id="dp-push-hint" class="dp-notif-hint" style="display: none;"></div>
</div>
<style>
@keyframes dpBellRing {
    0%, 100% { transform: rotate(0deg); }
    20% { transform: rotate(15deg); }
    40% { transform: rotate(-13deg); }
    60% { transform: rotate(9deg); }
    80% { transform: rotate(-6deg); }
}
@keyframes dpNotifPop {
    from { opacity: 0; transform: translateY(-6px) scale(0.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.dp-bell-ringing > span:first-child {
    display: inline-block;
    animation: dpBellRing 0.55s ease;
}
.dp-notif-panel {
    position: fixed;
    top: 12px;
    left: 268px;
    width: 380px;
    max-width: calc(100vw - 24px);
    max-height: min(82vh, 580px);
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    box-shadow: 0 20px 50px -10px rgba(15, 23, 42, 0.22), 0 4px 14px rgba(15, 23, 42, 0.08);
    z-index: 10420;
    flex-direction: column;
    overflow: hidden;
    animation: dpNotifPop 0.14s ease-out;
}
.dp-notif-hdr {
    padding: 13px 14px 11px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    background: var(--bg-card);
}
.dp-notif-hdr-left {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.dp-notif-title {
    font-size: 14.5px;
    font-weight: 800;
    color: var(--text-main);
    letter-spacing: -0.01em;
}
.dp-notif-hdr-count {
    min-width: 20px;
    height: 19px;
    padding: 0 6px;
    border-radius: 99px;
    background: rgba(16, 185, 129, 0.14);
    color: #059669;
    font-size: 11px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.dp-notif-hdr-actions {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.dp-notif-icon-btn {
    width: 28px;
    height: 28px;
    border-radius: 8px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-muted);
    font-size: 13.5px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.12s ease, color 0.12s ease, border-color 0.12s ease;
}
.dp-notif-icon-btn:hover {
    background: var(--bg-card-elevated);
    color: var(--text-main);
    border-color: var(--border-color);
}
.dp-notif-icon-btn.dp-notif-icon-active {
    background: rgba(16, 185, 129, 0.1);
    color: #059669;
}
.dp-notif-bar {
    padding: 0 14px 10px 14px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    background: var(--bg-card);
}
.dp-notif-seg {
    display: inline-flex;
    align-items: center;
    padding: 2px;
    border-radius: 9px;
    background: var(--bg-card-elevated);
    border: 1px solid var(--border-color);
    gap: 2px;
}
.dp-notif-seg-btn {
    padding: 4px 10px;
    border-radius: 7px;
    border: none;
    background: transparent;
    color: var(--text-muted);
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.12s ease, color 0.12s ease, box-shadow 0.12s ease;
}
.dp-notif-seg-btn.active {
    background: var(--bg-card);
    color: var(--text-main);
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
}
.dp-notif-bar-links {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.dp-notif-link-btn {
    background: none;
    border: none;
    padding: 2px 3px;
    font-size: 11.5px;
    font-weight: 700;
    color: #059669;
    cursor: pointer;
    transition: opacity 0.12s ease;
}
.dp-notif-link-btn:hover {
    text-decoration: underline;
}
.dp-notif-link-btn.muted {
    color: var(--text-muted);
    font-weight: 600;
}
.dp-notif-sep {
    color: var(--border-color);
    font-size: 12px;
    user-select: none;
}
.dp-notif-list {
    flex: 1;
    overflow-y: auto;
    min-height: 120px;
    scrollbar-width: thin;
    scrollbar-color: rgba(148, 163, 184, 0.4) transparent;
}
.dp-notif-list::-webkit-scrollbar {
    width: 5px;
}
.dp-notif-list::-webkit-scrollbar-track {
    background: transparent;
}
.dp-notif-list::-webkit-scrollbar-thumb {
    background: rgba(148, 163, 184, 0.42);
    border-radius: 99px;
}
.dp-notif-list::-webkit-scrollbar-thumb:hover {
    background: rgba(148, 163, 184, 0.65);
}
.dp-notif-group-lbl {
    padding: 7px 14px 5px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--text-muted);
    background: var(--bg-card-elevated);
    border-bottom: 1px solid var(--border-color);
}
.dp-notif-row {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 11px 14px;
    border-bottom: 1px solid var(--border-color);
    border-left: 3px solid transparent;
    cursor: pointer;
    transition: background 0.12s ease;
}
.dp-notif-row:last-child {
    border-bottom: none;
}
.dp-notif-row.unread {
    background: rgba(16, 185, 129, 0.055);
    border-left-color: #10b981;
}
.dp-notif-row:hover {
    background: var(--bg-card-elevated);
}
.dp-notif-ava {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    font-weight: 800;
    flex-shrink: 0;
    margin-top: 1px;
}
.dp-notif-content {
    flex: 1;
    min-width: 0;
}
.dp-notif-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px;
}
.dp-notif-row-title {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-main);
    line-height: 1.35;
    word-break: break-word;
}
.dp-notif-row.unread .dp-notif-row-title {
    font-weight: 700;
}
.dp-notif-time-wrap {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex-shrink: 0;
    margin-top: 1px;
}
.dp-notif-time {
    font-size: 10.5px;
    font-weight: 600;
    color: var(--text-muted);
    white-space: nowrap;
}
.dp-notif-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
    flex-shrink: 0;
}
.dp-notif-body {
    font-size: 11.5px;
    color: var(--text-muted);
    margin-top: 2px;
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    word-break: break-word;
}
.dp-notif-footer {
    padding: 9px 14px;
    border-top: 1px solid var(--border-color);
    background: var(--bg-card-elevated);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.dp-notif-foot-btn {
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 7px 10px;
    border-radius: 9px;
    border: 1px solid var(--border-color);
    background: var(--bg-card);
    color: var(--text-main);
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.12s ease, border-color 0.12s ease;
}
.dp-notif-foot-btn:hover:not(:disabled) {
    border-color: #10b981;
    color: #059669;
}
.dp-notif-foot-btn.primary {
    border: none;
    background: linear-gradient(135deg, #10b981, #059669);
    color: #ffffff;
}
.dp-notif-foot-btn.primary:hover {
    filter: brightness(1.05);
    color: #ffffff;
}
.dp-notif-hint {
    padding: 7px 14px;
    font-size: 10.5px;
    color: var(--text-muted);
    background: rgba(245, 158, 11, 0.08);
    border-top: 1px solid var(--border-color);
    line-height: 1.35;
}
@media (max-width: 1024px) {
    .dp-notif-panel {
        left: auto !important;
        right: 12px !important;
        top: 58px !important;
        width: min(380px, calc(100vw - 24px));
    }
}
</style>
<script>
(function() {
    var nav = document.getElementById('app-sidebar-nav');
    if (!nav) return;
    var portal = nav.getAttribute('data-portal') || 'default';
    var storageKey = 'dp_sidebar_scroll_' + portal;

    // 1. Restore saved scroll position immediately before paint (no flash/jump)
    try {
        var saved = sessionStorage.getItem(storageKey);
        if (saved !== null) {
            var pos = parseInt(saved, 10);
            if (!isNaN(pos) && pos >= 0) {
                nav.scrollTop = pos;
            }
        }
    } catch (e) {}

    // 2. Ensure the active menu item is visible if reached from an external link/dashboard
    var activeItem = nav.querySelector('.nav-btn.active');
    if (activeItem) {
        var navRect = nav.getBoundingClientRect();
        var itemRect = activeItem.getBoundingClientRect();
        if (itemRect.top < navRect.top || itemRect.bottom > navRect.bottom) {
            activeItem.scrollIntoView({ block: 'nearest' });
        }
    }

    // 3. Persist scroll position on scroll & link click
    var saveScroll = function() {
        try {
            sessionStorage.setItem(storageKey, String(nav.scrollTop));
        } catch (e) {}
    };
    nav.addEventListener('scroll', saveScroll, { passive: true });
    nav.addEventListener('click', function(e) {
        if (e.target && e.target.closest('.nav-btn')) {
            saveScroll();
        }
    });
    window.addEventListener('pagehide', saveScroll);
})();
</script>
