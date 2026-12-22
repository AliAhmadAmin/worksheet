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
$navRoleTag = strtoupper($authUser['role'] ?? 'EMPLOYEE');
$navDesig = htmlspecialchars($authUser['designation'] ?? ($authUser['role'] ?? 'Staff'));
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
            <button type="button" class="sidebar-close-btn" onclick="toggleMobileSidebar()" aria-label="Close sidebar">✕</button>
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
        $isNewsDept = (stripos($userDept, 'news') !== false || stripos($userParentDept, 'news') !== false);
        $isProgDept = (stripos($userDept, 'prog') !== false || stripos($userParentDept, 'prog') !== false);
        $isDigitalDept = (stripos($userDept, 'digital') !== false || (!$isNewsDept && !$isProgDept && !$isHrRole));

        // Access permissions:
        // - News Handover: visible to News Room, Digital Media, HR, or Global Admin (Programming cannot see)
        $canViewNewsHandover = $isGlobalAdmin || $isHrRole || ($isNewsDept && !$isProgDept) || $isDigitalDept;

        // - Program Handover: visible to Programming, Digital Media, HR, or Global Admin (News Room cannot see)
        $canViewProgHandover = $isGlobalAdmin || $isHrRole || ($isProgDept && !$isNewsDept) || $isDigitalDept;
        $canViewManagement = $isGlobalAdmin || $isHrRole || in_array($userRole, ['hod', 'deputy_hod']) || !empty($authUser['can_view_reports']) || !empty($authUser['can_view_attendance']) || !empty($authUser['can_manage_employees']);
        $isHodNav = in_array($userRole, ['hod', 'deputy_hod']);
        ?>
        <?php if ($isGlobalAdmin): ?>
        <div class="portal-switcher-wrapper static-portal" style="position: relative;">
            <div class="portal-switcher-btn" style="cursor: default; pointer-events: none;" title="Super Admin — Full Company-Wide Access">
                <span class="portal-icon">👑</span>
                <div class="portal-text-block">
                    <span class="portal-eyebrow">SUPER ADMIN</span>
                    <span class="portal-name">All Modules</span>
                </div>
            </div>
        </div>
        <?php else: ?>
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
            </a>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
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
            <?php else: ?>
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
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
            </a>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
            </a>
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
                <span class="nav-label">Dispatch News</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php else: ?>
            <a href="index.php" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <a href="newsroom.php" class="nav-btn <?= ($activeNavPage === 'newsroom') ? 'active' : '' ?>" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Dispatch News</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <?php if ($canViewProgHandover): ?>
            <a href="programming.php" class="nav-btn" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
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
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Dispatch Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php else: ?>
            <a href="index.php" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">WorkSheets</span>
            </a>
            <a href="programming.php" class="nav-btn <?= ($activeNavPage === 'programming') ? 'active' : '' ?>" data-tab="tab-programming" data-route="programming">
                <span class="nav-icon">📡</span>
                <span class="nav-label">Dispatch Programming</span>
                <span id="pending-programming-badge" class="nav-badge badge-warning" style="display: none; background: #d97706; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <a href="tasks.php" class="nav-btn <?= ($activeNavPage === 'tasks') ? 'active' : '' ?>" data-tab="tab-tasks" data-route="tasks">
                <span class="nav-icon" id="tasks-nav-tab-icon">🎯</span>
                <span class="nav-label" id="tasks-nav-tab-label">Assign Task</span>
                <span id="pending-task-badge" class="nav-badge" style="display: none;">0</span>
            </a>
            <?php if ($canViewNewsHandover): ?>
            <a href="newsroom.php" class="nav-btn" data-tab="tab-newsroom" data-route="newsroom">
                <span class="nav-icon">📺</span>
                <span class="nav-label">Newsroom</span>
                <span id="pending-news-badge" class="nav-badge badge-warning" style="display: none; background: #dc2626; color: #fff;">0</span>
            </a>
            <?php endif; ?>
            <a href="fresh_programs.php" class="nav-btn <?= ($activeNavPage === 'fresh_programs') ? 'active' : '' ?>" data-tab="tab-fresh-programs" data-route="fresh_programs">
                <span class="nav-icon">🎬</span>
                <span class="nav-label">Fresh Programs</span>
            </a>
            <a href="documentaries.php" class="nav-btn <?= ($activeNavPage === 'documentaries') ? 'active' : '' ?>" data-tab="tab-documentaries" data-route="documentaries">
                <span class="nav-icon">📽️</span>
                <span class="nav-label">Documentaries</span>
            </a>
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
            <a href="index.php?tab=worksheet" class="nav-btn <?= ($activeNavPage === 'worksheet') ? 'active' : '' ?>" data-tab="tab-worksheet" data-route="worksheet">
                <span class="nav-icon" id="main-nav-tab-icon">📝</span>
                <span class="nav-label" id="main-nav-tab-label">My WorkSheet</span>
            </a>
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

    <!-- Sidebar Footer: Profile Badge & Action Bar -->
    <div class="sidebar-footer">
        <!-- User Profile Card -->
        <div class="user-badge-container" id="nav-user-badge" onclick="openMyProfileModal()" title="Click to view & edit your profile">
            <div id="nav-user-avatar" class="user-avatar">
                <?php if ($navAvatar): ?>
                    <img src="<?= htmlspecialchars($navAvatar) ?>" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;" alt="<?= $navUserName ?>" onerror="this.outerHTML='<?= $navInitial ?>'">
                <?php else: ?>
                    <?= $navInitial ?>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <span id="nav-user-name" class="user-name" title="<?= $navUserName ?>"><?= $navUserName ?></span>
                <span id="nav-user-role" class="user-role-tag <?= $navRoleClass ?>"><?= $navRoleTag ?></span>
            </div>
            <span class="user-profile-arrow" title="Profile Settings">⚙️</span>
        </div>

        <!-- Sidebar Action Footer (Theme Switcher + Logout) -->
        <div class="sidebar-bottom-actions">
            <button type="button" id="theme-toggle-btn" class="sidebar-action-btn" title="Toggle Dark/Light Mode">
                <span class="theme-icon">🌙</span>
                <span class="theme-label">Theme</span>
            </button>
            <a href="logout.php" class="sidebar-action-btn logout-btn" onclick="return handleLogout(event)" title="Log out of session">
                <span class="action-icon">🚪</span>
                <span class="action-label">Logout</span>
            </a>
        </div>
    </div>
</aside>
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
