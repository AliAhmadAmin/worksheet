<?php
// Load departments from DB dynamically
$deptList = [];
$userRoleAtt = strtolower($authUser['role'] ?? 'employee');
$isGlobalAdminAtt = in_array($userRoleAtt, ['super_admin', 'admin']);
$isItAdminAtt = ($userRoleAtt === 'it_admin');
$canSeeTechTabsAtt = $isGlobalAdminAtt || $isItAdminAtt;
$canSeeAllDeptsAtt = $isGlobalAdminAtt || $isItAdminAtt;
$userDeptIdAtt = (int)($authUser['department_id'] ?? 0);

try {
    $dbAtt = function_exists('getDbConnection') ? getDbConnection() : null;
    if ($dbAtt) {
        $stmtDepts = $dbAtt->query("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC");
        $allDepts = $stmtDepts->fetchAll(PDO::FETCH_ASSOC);

        if (!$canSeeAllDeptsAtt && $userRoleAtt === 'hod') {
            $managedIds = getHodManagedDepartmentIds($dbAtt, (int)($authUser['id'] ?? 0), $userDeptIdAtt);
            $deptList = array_values(array_filter($allDepts, function($d) use ($managedIds) {
                return in_array((int)$d['id'], $managedIds);
            }));
        } else {
            $deptList = $allDepts;
        }
    }
} catch (Exception $e) {}
?>
        <!-- TAB 4: STAFF ATTENDANCE & TIMESHEET REPORTS (ADMIN / HR / HOD) -->
        <?php
        $isHodAttSection = in_array($userRoleAtt, ['hod', 'deputy_hod']);
        ?>
        <section id="tab-attendance" class="tab-section <?= (($currentPage ?? '') === 'attendance' || ($isHodAttSection && ($currentPortal ?? '') !== 'hr')) ? 'active' : '' ?>">
            <style>
                .att-tab-short { display: none; }
                .att-live-mobile-cards { display: none; }
                .att-mcard {
                    background: var(--bg-card);
                    border: 1px solid var(--border-color);
                    border-radius: 12px;
                    padding: 11px 12px;
                    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
                }
                .att-mcard-times {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 6px;
                    margin-top: 9px;
                    padding: 7px 8px;
                    background: var(--bg-card-elevated);
                    border: 1px solid var(--border-color);
                    border-radius: 9px;
                }
                .att-mcard-tcol { min-width: 0; }
                .att-mcard-tlbl {
                    font-size: 9.5px;
                    font-weight: 800;
                    color: var(--text-muted);
                    text-transform: uppercase;
                    letter-spacing: 0.04em;
                }
                .att-mcard-tval {
                    font-size: 12px;
                    font-weight: 700;
                    margin-top: 2px;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }
                @media (min-width: 769px) {
                    .att-live-row1, .att-live-row2 { display: contents !important; }
                    #btn-refresh-live-roster { order: 99; margin-left: auto; }
                }
                @media (max-width: 768px) {
                    #tab-attendance .worksheet-card {
                        padding: 12px 10px !important;
                        overflow: hidden;
                    }
                    .att-header-bar {
                        flex-direction: column !important;
                        align-items: stretch !important;
                        gap: 10px !important;
                        padding-bottom: 10px !important;
                        margin-bottom: 11px !important;
                    }
                    .att-header-sub { display: none !important; }
                    .att-header-title { font-size: 16px !important; }
                    .att-view-switcher {
                        width: 100% !important;
                        max-width: 100% !important;
                        min-width: 0 !important;
                        flex-wrap: nowrap !important;
                        overflow-x: auto !important;
                        overflow-y: hidden !important;
                        -webkit-overflow-scrolling: touch;
                        touch-action: pan-x;
                        scrollbar-width: none;
                        box-sizing: border-box;
                    }
                    .att-view-switcher::-webkit-scrollbar { display: none; }
                    .att-view-switcher .btn {
                        flex-shrink: 0;
                        white-space: nowrap;
                        padding: 6px 11px !important;
                        font-size: 11.5px !important;
                    }
                    .att-tab-long { display: none; }
                    .att-tab-short { display: inline; }

                    /* Live Roster Compact Filter Bar on Mobile */
                    .att-live-filter-bar {
                        padding: 9px 10px !important;
                        margin-bottom: 10px !important;
                        gap: 8px !important;
                        flex-direction: column !important;
                        align-items: stretch !important;
                    }
                    .att-live-filter-left {
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr);
                        gap: 7px !important;
                        width: 100%;
                    }
                    .att-live-row1 {
                        display: flex !important;
                        align-items: center;
                        gap: 6px;
                        width: 100%;
                    }
                    .att-date-pill {
                        flex: 1;
                        min-width: 0;
                        justify-content: space-between;
                    }
                    .att-date-pill input[type="date"] {
                        width: 100% !important;
                        min-width: 0 !important;
                        text-align: center;
                    }
                    .att-refresh-txt { display: none; }
                    #btn-refresh-live-roster {
                        padding: 0 11px !important;
                        height: 36px !important;
                        flex-shrink: 0;
                    }
                    .att-live-row2 {
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                        gap: 7px;
                        width: 100%;
                    }
                    .att-live-search-wrap {
                        grid-column: 1 / -1;
                        width: 100% !important;
                        max-width: 100% !important;
                        min-width: 0;
                    }
                    #live-att-search {
                        width: 100% !important;
                        height: 35px;
                        box-sizing: border-box;
                    }
                    #live-att-dept-filter,
                    #live-att-sort {
                        max-width: 100% !important;
                        width: 100% !important;
                        height: 35px;
                        box-sizing: border-box;
                    }

                    /* Horizontal Scrollable Compact KPI Strip */
                    .att-kpi-grid {
                        display: flex !important;
                        flex-wrap: nowrap !important;
                        overflow-x: auto !important;
                        overflow-y: hidden !important;
                        -webkit-overflow-scrolling: touch;
                        touch-action: pan-x;
                        scrollbar-width: none;
                        gap: 7px !important;
                        margin-bottom: 11px !important;
                        width: 100%;
                        max-width: 100%;
                        min-width: 0;
                        padding-bottom: 2px;
                    }
                    .att-kpi-grid::-webkit-scrollbar { display: none; }
                    .att-kpi-grid .live-kpi-card {
                        flex: 0 0 auto;
                        min-width: 108px;
                        padding: 7px 10px !important;
                        gap: 8px;
                    }
                    .att-kpi-grid .live-kpi-card h3 {
                        font-size: 16px !important;
                    }
                    .att-kpi-grid .live-kpi-card > span {
                        font-size: 15px !important;
                    }

                    /* Swap Desktop Table for Native Mobile Cards */
                    .att-live-desktop-table { display: none !important; }
                    .att-live-mobile-cards {
                        display: flex;
                        flex-direction: column;
                        gap: 9px;
                    }

                    /* Detailed Report Filter Bar on Mobile */
                    .att-report-filter-bar {
                        padding: 9px 10px !important;
                        gap: 8px !important;
                        flex-direction: column !important;
                        align-items: stretch !important;
                    }
                    .att-rep-left {
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr);
                        gap: 8px !important;
                        width: 100%;
                    }
                    .att-rep-row1 {
                        display: flex !important;
                        align-items: center;
                        gap: 6px;
                        width: 100%;
                    }
                    .att-rep-month-pill {
                        flex: 1;
                        min-width: 0;
                        justify-content: space-between;
                    }
                    .att-rep-month-pill input[type="month"] {
                        width: 100% !important;
                        min-width: 0 !important;
                        text-align: center;
                    }
                    .att-rep-actions {
                        display: inline-flex !important;
                        gap: 5px !important;
                        flex-shrink: 0;
                    }
                    .att-rep-act-txt { display: none; }
                    .att-rep-actions .btn {
                        padding: 6px 9px !important;
                        height: 34px;
                    }
                    .att-rep-row2 {
                        display: flex !important;
                        align-items: center;
                        gap: 6px;
                        width: 100%;
                    }
                    #rep-att-emp-search-wrapper {
                        flex: 1 !important;
                        min-width: 0 !important;
                        width: auto !important;
                    }
                    #rep-att-search-input {
                        width: 100% !important;
                        height: 34px;
                        box-sizing: border-box;
                    }
                    .att-rep-range-toggle {
                        display: inline-flex !important;
                        align-items: center;
                        gap: 4px;
                        height: 34px;
                        padding: 0 10px;
                        border-radius: 8px;
                        border: 1px solid var(--border-color);
                        background: var(--bg-card);
                        color: var(--text-main);
                        font-size: 11.5px;
                        font-weight: 700;
                        cursor: pointer;
                        white-space: nowrap;
                        flex-shrink: 0;
                    }
                    .att-rep-range-toggle.has-range {
                        border-color: #10b981;
                        background: rgba(16, 185, 129, 0.1);
                        color: #059669;
                    }
                    .att-rep-range-pill {
                        display: none !important;
                        width: 100%;
                        box-sizing: border-box;
                        padding: 6px 8px !important;
                        justify-content: space-between;
                    }
                    .att-rep-range-pill.open {
                        display: flex !important;
                    }
                    .att-rep-range-pill input[type="date"] {
                        flex: 1;
                        min-width: 0;
                        width: auto !important;
                    }
                    #rep-att-kpis-grid {
                        display: flex !important;
                        flex-wrap: nowrap !important;
                        overflow-x: auto !important;
                        touch-action: pan-x;
                        scrollbar-width: none;
                        gap: 8px !important;
                        margin-bottom: 12px !important;
                    }
                    #rep-att-kpis-grid::-webkit-scrollbar { display: none; }
                    #rep-att-kpis-grid > div {
                        flex: 0 0 auto;
                        min-width: 128px;
                        padding: 9px 11px !important;
                    }
                    .att-rep-desktop-table { display: none !important; }
                    .att-rep-mobile-cards {
                        display: flex !important;
                        flex-direction: column;
                        gap: 9px;
                        padding: 10px !important;
                        background: var(--bg-card-elevated);
                    }
                    .att-rep-hint { display: none !important; }
                    .att-rep-metrics-strip {
                        flex-wrap: nowrap !important;
                        overflow-x: auto !important;
                        touch-action: pan-x;
                        scrollbar-width: none;
                        padding: 9px 12px !important;
                        gap: 6px !important;
                    }
                    .att-rep-metrics-strip::-webkit-scrollbar { display: none; }
                    .att-rep-metrics-strip > div {
                        flex-wrap: nowrap !important;
                        flex-shrink: 0;
                    }

                    /* WhatsApp & ZKTeco Tabs Mobile Optimization */
                    .att-stream-hdr {
                        flex-direction: column !important;
                        align-items: stretch !important;
                        gap: 9px !important;
                        margin-bottom: 10px !important;
                    }
                    .att-stream-hdr p { display: none !important; }
                    .att-stream-hdr-btns {
                        display: grid !important;
                        grid-template-columns: repeat(3, minmax(0, 1fr));
                        gap: 6px !important;
                        width: 100%;
                    }
                    .att-stream-hdr-btns.zk-btns {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }
                    .att-stream-hdr-btns .btn {
                        width: 100%;
                        justify-content: center;
                        padding: 7px 6px !important;
                        font-size: 11px !important;
                        white-space: nowrap;
                    }
                    .att-stream-kpis {
                        display: flex !important;
                        flex-wrap: nowrap !important;
                        overflow-x: auto !important;
                        overflow-y: hidden !important;
                        -webkit-overflow-scrolling: touch;
                        touch-action: pan-x;
                        scrollbar-width: none;
                        gap: 7px !important;
                        margin-bottom: 10px !important;
                        width: 100%;
                        max-width: 100%;
                        min-width: 0;
                        padding-bottom: 2px;
                    }
                    .att-stream-kpis::-webkit-scrollbar { display: none; }
                    .att-stream-kpis > div {
                        flex: 0 0 auto;
                        min-width: 110px;
                        padding: 7px 10px !important;
                        gap: 8px;
                    }
                    .att-stream-filter {
                        padding: 9px 10px !important;
                        margin-bottom: 10px !important;
                        flex-direction: column !important;
                        align-items: stretch !important;
                        gap: 8px !important;
                    }
                    .att-stream-filter-left {
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr);
                        gap: 7px !important;
                        width: 100%;
                    }
                    .att-stream-date-row {
                        display: flex !important;
                        align-items: center;
                        gap: 5px;
                        width: 100%;
                    }
                    .att-stream-date-pill {
                        flex: 1;
                        min-width: 0;
                        justify-content: space-between;
                    }
                    .att-stream-date-pill input[type="date"] {
                        width: 100% !important;
                        min-width: 0 !important;
                        text-align: center;
                    }
                    .att-stream-search-wrap {
                        min-width: 0 !important;
                        max-width: 100% !important;
                        width: 100% !important;
                    }
                    .att-stream-select-row {
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                        gap: 7px;
                        width: 100%;
                    }
                    .att-stream-select-row .input-control {
                        max-width: 100% !important;
                        width: 100% !important;
                        height: 34px;
                        box-sizing: border-box;
                    }
                    .att-stream-filter-right {
                        width: 100%;
                        justify-content: space-between !important;
                        padding-top: 6px;
                        border-top: 1px solid var(--border-color);
                    }
                    #zk-devices-list {
                        grid-template-columns: minmax(0, 1fr) !important;
                    }
                    .att-stream-desktop-table { display: none !important; }
                    .att-stream-mobile-cards {
                        display: flex !important;
                        flex-direction: column;
                        gap: 9px;
                    }

                    /* Responsive Attendance Modals (WA & ZK) */
                    #wa-settings-modal .modal-card,
                    #wa-sim-modal .modal-card,
                    #zk-setup-modal .modal-card,
                    #zk-sim-modal .modal-card,
                    #zk-mdb-modal .modal-card {
                        width: 100% !important;
                        max-width: calc(100vw - 20px) !important;
                        max-height: calc(100dvh - 20px) !important;
                        overflow-x: hidden !important;
                    }
                    #wa-settings-modal .modal-body,
                    #wa-sim-modal .modal-body,
                    #zk-setup-modal .modal-body,
                    #zk-sim-modal .modal-body,
                    #zk-mdb-modal .modal-body {
                        padding: 14px !important;
                        overflow-x: hidden !important;
                    }
                    #wa-settings-modal [style*="grid-template-columns"],
                    #wa-sim-modal [style*="grid-template-columns"],
                    #zk-setup-modal [style*="grid-template-columns"],
                    #zk-sim-modal [style*="grid-template-columns"],
                    #zk-mdb-modal [style*="grid-template-columns: 1fr 1fr"] {
                        grid-template-columns: minmax(0, 1fr) !important;
                    }
                }
                .att-stream-mobile-cards { display: none; }
                @media (min-width: 769px) {
                    .att-stream-date-row, .att-stream-select-row { display: contents !important; }
                }
                .att-rep-range-toggle { display: none; }
                .att-rep-mobile-cards { display: none; }
                @media (min-width: 769px) {
                    .att-rep-row1, .att-rep-row2 { display: contents !important; }
                    .att-rep-actions { order: 99; margin-left: auto; }
                }
            </style>
            <div class="worksheet-card">
                <!-- Header with View Mode Switcher -->
                <div class="card-header-flex att-header-bar" style="flex-wrap: wrap; gap: 12px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-bottom: 16px;">
                    <div class="card-title-group">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 20px;">👥</span>
                            <div>
                                <h3 class="att-header-title" style="margin: 0; font-size: 17px; font-weight: 800;">Staff Attendance &amp; Duty Timesheet</h3>
                                <p class="att-header-sub" style="margin: 2px 0 0; font-size: 12px; color: var(--text-muted);">
                                    Track staff shifts, daily duty hours, leave records, and monthly timesheets.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- View Mode Switcher Buttons -->
                    <div class="att-view-switcher" style="display: flex; background: var(--bg-input); padding: 3px; border-radius: var(--radius-lg); border: 1px solid var(--border-color); gap: 4px; flex-wrap: wrap;">
                        <button type="button" id="btn-att-view-live" class="btn btn-primary" style="padding: 6px 14px; font-size: 12px; font-weight: 700; border-radius: var(--radius-md); border: none;" onclick="switchAttendanceView('live')">
                            🔴 <span class="att-tab-long">Live Shift Roster</span><span class="att-tab-short">Live Roster</span>
                        </button>
                        <button type="button" id="btn-att-view-report" class="btn btn-outline" style="padding: 6px 14px; font-size: 12px; font-weight: 700; border-radius: var(--radius-md); border: none;" onclick="switchAttendanceView('report')">
                            📊 <span class="att-tab-long">Detailed Attendance Report &amp; Timesheet</span><span class="att-tab-short">Timesheet</span>
                        </button>
                        <?php if ($canSeeTechTabsAtt): ?>
                        <button type="button" id="btn-att-view-whatsapp" class="btn btn-outline" style="padding: 6px 14px; font-size: 12px; font-weight: 700; border-radius: var(--radius-md); border: none;" onclick="switchAttendanceView('whatsapp')">
                            💬 <span class="att-tab-long">WhatsApp Group Attendance &amp; OrbitSend</span><span class="att-tab-short">WhatsApp</span>
                        </button>
                        <button type="button" id="btn-att-view-zkteco" class="btn btn-outline" style="padding: 6px 14px; font-size: 12px; font-weight: 700; border-radius: var(--radius-md); border: none;" onclick="switchAttendanceView('zkteco')">
                            📟 <span class="att-tab-long">ZKTeco Biometric Devices</span><span class="att-tab-short">ZKTeco</span>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ================= VIEW 1: LIVE ATTENDANCE ROSTER ================= -->
                <div id="att-view-live-section" class="att-initial-loading">
                    <!-- Clean Unified Filter & Sort Toolbar for Live Roster -->
                    <div class="att-live-filter-bar att-toolbar-clean">
                        <div class="att-live-filter-left att-toolbar-group">
                            <div class="att-live-row1">
                                <!-- Date Stepper Widget -->
                                <div class="att-date-pill att-date-stepper">
                                    <button type="button" class="att-step-btn" onclick="stepLiveDate(-1)" title="Previous Day (←)" aria-label="Previous Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                                    </button>
                                    <input type="date" id="attendance-board-date" class="att-date-input" value="<?= date('Y-m-d') ?>" onchange="loadLiveAttendance()">
                                    <button type="button" class="att-step-btn" onclick="stepLiveDate(1)" title="Next Day (→)" aria-label="Next Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                                    </button>
                                </div>
                                <button type="button" id="btn-live-today" class="att-today-btn" onclick="jumpLiveDateToday()" title="Jump to Today">Today</button>
                                <button type="button" id="btn-refresh-live-roster" class="emp-primary-btn att-sync-btn" onclick="refreshLiveAttendance()" title="Refresh & sync biometric punches">
                                    <svg class="att-sync-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                    <span class="att-refresh-txt">Refresh Roster</span>
                                </button>
                            </div>

                            <div class="att-live-row2">
                                <!-- Live Roster Employee & Code Search Box -->
                                <div class="att-live-search-wrap emp-search-wrap">
                                    <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="live-att-search" class="input-control emp-search-input att-toolbar-search" placeholder="Search name, code, role..." oninput="renderLiveAttendanceTable()" autocomplete="off">
                                    <button type="button" id="live-att-search-clear" class="att-search-clear" onclick="clearLiveRosterSearch()" style="display: none;" title="Clear search" aria-label="Clear search">✕</button>
                                </div>

                                <!-- Dynamic Department Filter -->
                                <select id="live-att-dept-filter" class="input-control emp-filter-select att-toolbar-select" onchange="loadLiveAttendance()" <?= (!$canSeeAllDeptsAtt && count($deptList) <= 1) ? 'disabled title="Restricted to your department"' : '' ?>>
                                    <?php if ($canSeeAllDeptsAtt || count($deptList) > 1): ?>
                                        <option value="all">All <?= $canSeeAllDeptsAtt ? 'Departments' : 'My Units' ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($deptList as $d): ?>
                                        <option value="<?= htmlspecialchars($d['id']) ?>"><?= htmlspecialchars($d['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <!-- Sort Selector -->
                                <select id="live-att-sort" class="input-control emp-filter-select att-toolbar-select" onchange="handleLiveRosterSortChange(this.value)" title="Sort employees">
                                    <option value="active_first">Sort: Active First</option>
                                    <option value="latest_in">Sort: Latest Check-In</option>
                                    <option value="earliest_in">Sort: Earliest Check-In</option>
                                    <option value="late_first">Sort: Late First</option>
                                    <option value="hierarchy">Sort: Role &amp; Dept</option>
                                    <option value="name_asc">Sort: Name (A–Z)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Live KPI Badges -->
                    <div class="att-kpi-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-bottom: 14px;">
                        <div id="card-stat-total" class="live-kpi-card" onclick="filterLiveRosterCards('all')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to show all staff">
                            <div>
                                <span style="font-size: 9.5px; color: var(--text-muted); font-weight: 800; text-transform: uppercase;">TOTAL STAFF</span>
                                <h3 id="att-stat-total" style="font-size: 18px; color: var(--primary); margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">👥</span>
                        </div>
                        <div id="card-stat-working" class="live-kpi-card" onclick="filterLiveRosterCards('working')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by On Duty staff">
                            <div>
                                <span style="font-size: 9.5px; color: #10b981; font-weight: 800; text-transform: uppercase;">ON DUTY</span>
                                <h3 id="att-stat-working" style="font-size: 18px; color: #10b981; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">🟢</span>
                        </div>
                        <div id="card-stat-out" class="live-kpi-card" onclick="filterLiveRosterCards('checked_out')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by Checked Out staff">
                            <div>
                                <span style="font-size: 9.5px; color: #3b82f6; font-weight: 800; text-transform: uppercase;">CHECKED OUT</span>
                                <h3 id="att-stat-out" style="font-size: 18px; color: #3b82f6; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">🔵</span>
                        </div>
                        <div id="card-stat-missing" class="live-kpi-card" onclick="filterLiveRosterCards('missing_out')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter staff who forgot to checkout (missing punches)">
                            <div>
                                <span style="font-size: 9.5px; color: #d97706; font-weight: 800; text-transform: uppercase;">⚠️ MISSING OUT</span>
                                <h3 id="att-stat-missing" style="font-size: 18px; color: #d97706; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">⚠️</span>
                        </div>
                        <div id="card-stat-absent-box" class="live-kpi-card" onclick="filterLiveRosterCards('absent')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by Shift Pending / Absent staff">
                            <div>
                                <span style="font-size: 9.5px; color: var(--text-muted); font-weight: 800; text-transform: uppercase;">ABSENT / OFF</span>
                                <h3 id="att-stat-absent" style="font-size: 18px; color: #94a3b8; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">⚪</span>
                        </div>
                        <div id="card-stat-late" class="live-kpi-card" onclick="filterLiveRosterCards('late')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid rgba(239, 68, 68, 0.35); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by Late Arrivals today">
                            <div>
                                <span style="font-size: 9.5px; color: #ef4444; font-weight: 800; text-transform: uppercase;">⏱️ LATE TODAY</span>
                                <h3 id="att-stat-late" style="font-size: 18px; color: #ef4444; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">⏱️</span>
                        </div>
                        <div id="card-stat-checked" class="live-kpi-card" onclick="filterLiveRosterCards('checked')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.3); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by Checked worksheets">
                            <div>
                                <span style="font-size: 9.5px; color: #059669; font-weight: 800; text-transform: uppercase;">✅ Verified</span>
                                <h3 id="att-stat-checked" style="font-size: 18px; color: #10b981; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">✓</span>
                        </div>
                        <div id="card-stat-pending" class="live-kpi-card" onclick="filterLiveRosterCards('pending')" style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid rgba(245, 158, 11, 0.35); display: flex; align-items: center; justify-content: space-between; cursor: pointer; transition: all 0.2s ease;" title="Click to filter by Pending Check worksheets">
                            <div>
                                <span style="font-size: 9.5px; color: #d97706; font-weight: 800; text-transform: uppercase;">⚡ Pending Verify</span>
                                <h3 id="att-stat-pending" style="font-size: 18px; color: #f59e0b; margin: 2px 0 0; font-weight: 800; line-height: 1.1;">0</h3>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">⚡</span>
                        </div>
                    </div>

                    <!-- Contextual Bulk Action Bar (Shown when 1+ staff selected) -->
                    <div id="live-roster-bulk-bar" class="att-bulk-bar" style="display: none;">
                        <div class="att-bulk-left">
                            <span id="live-bulk-count-pill" class="att-bulk-count-pill">0 selected</span>
                            <button type="button" class="att-bulk-link-btn" onclick="selectLivePresentOnly()" title="Select only visible staff who checked in or logged work">Select Present Only</button>
                            <button type="button" class="att-bulk-link-btn att-bulk-clear" onclick="clearLiveRosterSelection()">Clear</button>
                        </div>
                        <div class="att-bulk-right">
                            <button type="button" id="btn-live-bulk-print" class="emp-primary-btn att-bulk-print-btn" onclick="bulkPrintSelectedSheets()" title="Print all selected worksheets in one combined A4 document">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                <span id="live-bulk-print-label">Print Selected</span>
                            </button>
                        </div>
                    </div>

                    <!-- Live Roster Table (Desktop) + Native Mobile Cards -->
                    <div class="table-responsive att-live-desktop-table">
                        <table class="interactive-table att-live-table">
                            <thead>
                                <tr>
                                    <th class="att-sel-col">
                                        <input type="checkbox" id="live-att-select-all" class="att-row-check" onchange="toggleLiveSelectAll(this.checked)" title="Select / deselect all visible staff" aria-label="Select all visible staff">
                                    </th>
                                    <th class="att-col-emp">Employee Name</th>
                                    <th class="att-col-dept">Department</th>
                                    <th class="att-col-in">Check In</th>
                                    <th class="att-col-out">Check Out</th>
                                    <th class="att-col-hrs">Duty Hours</th>
                                    <th id="th-live-sheet-status" class="att-col-sheet">Sheet Status</th>
                                    <th class="att-col-act">Action</th>
                                </tr>
                            </thead>
                            <tbody id="live-attendance-tbody">
                                <tr class="ws-skel-row"><td colspan="8"><div class="ws-skel-bar"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="8"><div class="ws-skel-bar" style="width: 92%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="8"><div class="ws-skel-bar" style="width: 86%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="8"><div class="ws-skel-bar" style="width: 95%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="8"><div class="ws-skel-bar" style="width: 78%;"></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div id="live-attendance-mobile-cards" class="att-live-mobile-cards">
                        <div class="att-mcard"><div class="ws-skel-bar" style="width: 60%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
                        <div class="att-mcard"><div class="ws-skel-bar" style="width: 55%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
                        <div class="att-mcard"><div class="ws-skel-bar" style="width: 65%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
                    </div>
                </div>

                <!-- ================= VIEW 2: DETAILED ATTENDANCE TIMESHEET & REPORTS ================= -->
                <div id="att-view-report-section" style="display: none;">
                    <!-- Unified Filter Bar (Matching Live Shift Roster Style) -->
                    <div class="att-report-filter-bar att-toolbar-clean">
                        <div class="att-rep-left att-toolbar-group">
                            <div class="att-rep-row1" style="display: inline-flex; align-items: center; gap: 8px;">
                                <!-- Month Stepper Pill -->
                                <div class="att-rep-month-pill att-date-stepper">
                                    <button type="button" class="att-step-btn" onclick="stepRepAttMonth(-1)" title="Previous Month (←)" aria-label="Previous Month">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                                    </button>
                                    <input type="month" id="rep-att-month-select" class="att-date-input" value="<?= date('Y-m') ?>" onchange="handleRepAttMonthChange()" style="width: 136px;" title="Select Month">
                                    <button type="button" class="att-step-btn" onclick="stepRepAttMonth(1)" title="Next Month (→)" aria-label="Next Month">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                                    </button>
                                </div>

                                <!-- Action Buttons (Right on Desktop, Row 1 on Mobile) -->
                                <div class="att-rep-actions" style="display: flex; gap: 6px; align-items: center; flex-shrink: 0;">
                                    <button type="button" class="emp-act-btn emp-act-roles att-toolbar-act-btn" onclick="exportAttendanceReportCsv()" title="Export Current Report to CSV">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        <span class="att-rep-act-txt">CSV</span>
                                    </button>
                                    <button type="button" class="emp-primary-btn att-sync-btn" onclick="printAttendanceReport()" title="Print Formatted Monthly Timesheet">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                        <span class="att-rep-act-txt">Print</span>
                                    </button>
                                </div>
                            </div>

                            <div class="att-rep-row2" style="display: inline-flex; align-items: center; gap: 8px;">
                                <!-- Employee & Code Search Box (Matches Live Shift Roster + Quick Picker) -->
                                <div class="searchable-dropdown-wrapper emp-search-wrap" id="rep-att-emp-search-wrapper" style="position: relative; width: 235px; max-width: 260px;">
                                    <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="rep-att-search-input" class="input-control emp-search-input att-toolbar-search" placeholder="Search name, dept, code..." onfocus="openRepAttEmpDropdown()" oninput="handleRepAttSearchInput(this.value)" autocomplete="off">
                                    <button type="button" id="rep-att-search-clear" class="att-search-clear" onclick="clearRepAttSearch()" style="display: none;" title="Clear search & show all staff" aria-label="Clear search">✕</button>

                                    <select id="rep-att-emp-select" style="display: none;" onchange="loadAttendanceReport()">
                                        <option value="all">All Employees Summary</option>
                                    </select>

                                    <!-- Floating Employee Quick-Select Menu -->
                                    <div id="rep-att-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 4px); left: 0; min-width: 260px; width: 100%; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); box-shadow: var(--shadow-lg); z-index: 1050; padding: 6px; text-align: left;">
                                        <div id="rep-att-emp-dropdown-list" style="max-height: 240px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                            <!-- Populated dynamically via reports.js -->
                                        </div>
                                    </div>
                                </div>

                                <button type="button" id="btn-rep-att-range-toggle" class="att-rep-range-toggle" onclick="toggleMobileRepAttRange()" title="Filter custom date range">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <span>Range</span>
                                </button>
                            </div>

                            <!-- Compact Custom Date Range Filter (Inline on Desktop, Collapsible on Mobile) -->
                            <div id="rep-att-range-pill" class="att-rep-range-pill att-range-pill-clean">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="color: var(--text-muted); flex-shrink: 0;"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                <input type="date" id="rep-att-start-date" class="att-date-input" style="width: 112px; font-size: 11.5px; font-weight: 600;" title="From Date" onchange="updateRepAttRangeIndicator(); handleRepAttCustomDateChange();">
                                <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">to</span>
                                <input type="date" id="rep-att-end-date" class="att-date-input" style="width: 112px; font-size: 11.5px; font-weight: 600;" title="To Date" onchange="updateRepAttRangeIndicator(); handleRepAttCustomDateChange();">
                                <button type="button" id="rep-att-clear-dates-btn" class="att-range-clear-btn" style="display: none;" onclick="clearRepAttDates(); updateRepAttRangeIndicator();" title="Clear custom dates and show full month" aria-label="Clear custom dates">✕</button>
                            </div>
                        </div>
                    </div>

                    <!-- Attendance Summary KPI Cards -->
                    <div id="rep-att-kpis-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 20px;">
                        <!-- Rendered dynamically -->
                    </div>

                    <!-- Report Table Container -->
                    <div id="rep-att-table-container">
                        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow-sm);">
                            <div style="padding: 13px 18px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                                <div class="ws-skel-bar" style="width: 210px; height: 16px;"></div>
                                <div class="ws-skel-bar" style="width: 240px; height: 12px;"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="interactive-table">
                                    <thead>
                                        <tr>
                                            <th>Employee</th>
                                            <th>Department</th>
                                            <th>Full</th>
                                            <th>Short (6h)</th>
                                            <th>Half (4h)</th>
                                            <th>Leaves</th>
                                            <th>Absent</th>
                                            <th>Lates</th>
                                            <th>Duty Hours</th>
                                            <th>Expected</th>
                                            <th>Balance</th>
                                            <th style="text-align: right;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="ws-skel-row"><td colspan="12"><div class="ws-skel-bar"></div></td></tr>
                                        <tr class="ws-skel-row"><td colspan="12"><div class="ws-skel-bar" style="width: 92%;"></div></td></tr>
                                        <tr class="ws-skel-row"><td colspan="12"><div class="ws-skel-bar" style="width: 86%;"></div></td></tr>
                                        <tr class="ws-skel-row"><td colspan="12"><div class="ws-skel-bar" style="width: 94%;"></div></td></tr>
                                        <tr class="ws-skel-row"><td colspan="12"><div class="ws-skel-bar" style="width: 80%;"></div></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>


                <!-- ================= VIEW 3: WHATSAPP GROUP ATTENDANCE & ORBITSEND ================= -->
                <div id="att-view-whatsapp-section" style="display: none;">
                    
                    <!-- Compact Top Action Bar -->
                    <div class="att-stream-hdr" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                        <div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 8px;">
                                <span style="display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #10b981; box-shadow: 0 0 8px #10b981;"></span>
                                WhatsApp Group Attendance Stream
                            </h4>
                            <p style="margin: 2px 0 0; font-size: 11.5px; color: var(--text-muted);">
                                Live Check-ins, Check-outs & Early Leaves via OrbitSend webhook gateway.
                            </p>
                        </div>

                        <div class="att-stream-hdr-btns" style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                            <button type="button" class="emp-act-btn att-toolbar-act-btn att-btn-sim" onclick="openModal('wa-sim-modal')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                <span>Simulator</span>
                            </button>
                            <button type="button" class="emp-act-btn emp-act-roles att-toolbar-act-btn" onclick="openModal('wa-settings-modal')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                                <span>Setup</span>
                            </button>
                            <button type="button" class="emp-primary-btn att-sync-btn" onclick="WhatsAppAtt.loadLogs()">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                <span>Refresh</span>
                            </button>
                        </div>
                    </div>

                    <!-- Smart Compact KPI Pills -->
                    <div class="att-stream-kpis" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-bottom: 14px;">
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 9.5px; color: var(--text-muted); font-weight: 800; text-transform: uppercase;">MESSAGES</div>
                                <div id="wa-stat-total" style="font-size: 18px; color: var(--primary); font-weight: 800; line-height: 1.1;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">💬</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 9.5px; color: #10b981; font-weight: 800; text-transform: uppercase;">CHECKED IN</div>
                                <div id="wa-stat-in" style="font-size: 18px; color: #10b981; font-weight: 800; line-height: 1.1;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">🟢</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 9.5px; color: #3b82f6; font-weight: 800; text-transform: uppercase;">CHECKED OUT</div>
                                <div id="wa-stat-out" style="font-size: 18px; color: #3b82f6; font-weight: 800; line-height: 1.1;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">🔵</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 9.5px; color: #f59e0b; font-weight: 800; text-transform: uppercase;">EARLY LEAVES</div>
                                <div id="wa-stat-early" style="font-size: 18px; color: #f59e0b; font-weight: 800; line-height: 1.1;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">⚠️</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 9.5px; color: #ef4444; font-weight: 800; text-transform: uppercase;">UNMATCHED</div>
                                <div id="wa-stat-unmatched" style="font-size: 18px; color: #ef4444; font-weight: 800; line-height: 1.1;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.8;">❓</span>
                        </div>
                    </div>

                    <!-- Smart Single-Line Compact Filter Bar -->
                    <div class="att-stream-filter att-toolbar-clean">
                        
                        <!-- Left Group: Date & Filters -->
                        <div class="att-stream-filter-left att-toolbar-group">
                            <div class="att-stream-date-row" style="display: inline-flex; align-items: center; gap: 6px;">
                                <!-- Date Stepper Widget -->
                                <div class="att-stream-date-pill att-date-stepper">
                                    <button type="button" class="att-step-btn" onclick="WhatsAppAtt.stepDate(-1)" title="Previous Day (←)" aria-label="Previous Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                                    </button>
                                    <input type="date" id="wa-logs-date-filter" class="att-date-input" value="<?= date('Y-m-d') ?>" onchange="WhatsAppAtt.onDateChange()">
                                    <button type="button" class="att-step-btn" onclick="WhatsAppAtt.stepDate(1)" title="Next Day (→)" aria-label="Next Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                                    </button>
                                </div>

                                <button type="button" class="att-today-btn" onclick="WhatsAppAtt.jumpToday()" title="Jump to Today">Today</button>

                                <button type="button" id="wa-btn-all-dates" class="att-today-btn" onclick="WhatsAppAtt.toggleAllDates()" title="Show all dates">All</button>
                            </div>

                            <!-- Instant Search Box (with inline clear) -->
                            <div class="att-stream-search-wrap emp-search-wrap" style="min-width: 185px; max-width: 245px; flex: 1;">
                                <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                <input type="text" id="wa-logs-search-filter" class="input-control emp-search-input att-toolbar-search" placeholder="Search name, code, msg..." oninput="WhatsAppAtt.onSearchInput(this.value)" autocomplete="off">
                                <button type="button" id="wa-logs-search-clear" class="att-search-clear" onclick="WhatsAppAtt.clearSearch()" style="display: none;" title="Clear search" aria-label="Clear search">✕</button>
                            </div>

                            <div class="att-stream-select-row" style="display: inline-flex; align-items: center; gap: 6px;">
                                <!-- Action Filter Dropdown -->
                                <select id="wa-logs-action-filter" class="input-control emp-filter-select" style="max-width: 150px;" onchange="WhatsAppAtt.loadLogs()">
                                    <option value="all">All Actions</option>
                                    <option value="check_in">Check In</option>
                                    <option value="check_out">Check Out</option>
                                    <option value="task_assigned">Task Assigned</option>
                                    <option value="field_visit">Field Visit</option>
                                    <option value="back_in_office">Back in Office</option>
                                    <option value="leave_notice">Leave Notice</option>
                                    <option value="leaving_early">Early Leave</option>
                                    <option value="short_leave">Short Leave</option>
                                    <option value="unknown">Chat / Noise</option>
                                </select>

                                <!-- Status Filter Dropdown -->
                                <select id="wa-logs-status-filter" class="input-control emp-filter-select" style="max-width: 135px;" onchange="WhatsAppAtt.loadLogs()">
                                    <option value="all">All Statuses</option>
                                    <option value="applied">Applied</option>
                                    <option value="unmatched">Unmatched</option>
                                    <option value="ignored">Ignored</option>
                                </select>
                            </div>

                        </div>

                        <!-- Right Group: Counter & Reset -->
                        <div class="att-stream-filter-right" style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                            <span id="wa-filter-count-badge" style="font-size: 11.5px; color: var(--text-muted); font-weight: 600; white-space: nowrap;">
                                Showing activity logs
                            </span>
                            <button type="button" class="att-today-btn" onclick="WhatsAppAtt.resetFilters()" title="Reset all filters">
                                ↺ Reset
                            </button>
                        </div>

                    </div>

                    <!-- Live Stream Table (Desktop) + Native Mobile Cards -->
                    <div class="table-responsive att-stream-desktop-table">
                        <table class="interactive-table">
                            <thead>
                                <tr>
                                    <th>Logged At</th>
                                    <th>Sender / Staff</th>
                                    <th>Parsed Action</th>
                                    <th>Extracted Time</th>
                                    <th>Raw WhatsApp Message & Remarks</th>
                                    <th style="text-align: center;">Status</th>
                                </tr>
                            </thead>
                            <tbody id="wa-logs-tbody">
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 90%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 78%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 86%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 72%;"></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div id="wa-logs-mobile-cards" class="att-stream-mobile-cards">
                        <!-- Native Mobile WhatsApp Log Cards populated via whatsapp_attendance.js -->
                    </div>

                </div>

                <!-- ================= VIEW 4: ZKTECO BIOMETRIC ATTENDANCE STREAM ================= -->
                <div id="att-view-zkteco-section" style="display: none;">
                    <!-- Connected Devices Banner & Action Bar -->
                    <div class="att-stream-hdr" style="background: var(--bg-card-elevated); padding: 10px 14px; border-radius: var(--radius-md); border: 1px solid var(--border-color); margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; box-shadow: var(--shadow-sm);">
                        <div>
                            <h4 style="margin: 0; font-size: 14px; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 6px;">
                                <span style="color: #059669;">●</span> ZKTeco Biometric Real-Time Stream
                            </h4>
                            <p style="margin: 2px 0 0; font-size: 11.5px; color: var(--text-muted);">
                                Instant Fingerprint & Face Recognition punches via ADMS Cloud Push Protocol.
                            </p>
                        </div>
                        <div class="att-stream-hdr-btns zk-btns" style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <button type="button" class="emp-act-btn att-toolbar-act-btn" onclick="ZKTecoAtt.openMdbModal()">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                                <span>.MDB Import</span>
                            </button>
                            <button type="button" class="emp-act-btn att-toolbar-act-btn att-btn-sim" onclick="ZKTecoAtt.openSimModal()">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                <span>Simulator</span>
                            </button>
                            <button type="button" class="emp-act-btn emp-act-roles att-toolbar-act-btn" onclick="ZKTecoAtt.openSetupModal()">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                                <span>ADMS Setup</span>
                            </button>
                            <button type="button" id="zk-btn-refresh-stream" class="emp-primary-btn att-sync-btn" onclick="ZKTecoAtt.refreshStream()">
                                <svg class="att-sync-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                <span>Refresh</span>
                            </button>
                        </div>
                    </div>

                    <!-- Connected Devices List -->
                    <div id="zk-devices-list" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 10px; margin-bottom: 14px;">
                        <!-- Populated dynamically by ZKTecoAtt.renderDevices() -->
                    </div>

                    <!-- Biometric Punch Stats KPI Badges -->
                    <div class="att-stream-kpis" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-bottom: 14px;">
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Total Punches</div>
                                <div id="zk-stat-total" style="font-size: 18px; font-weight: 900; color: #059669; line-height: 1.2;">0</div>
                            </div>
                            <span style="font-size: 18px;">👆</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Applied</div>
                                <div id="zk-stat-applied" style="font-size: 18px; font-weight: 900; color: #059669; line-height: 1.2;">0</div>
                            </div>
                            <span style="font-size: 18px; color: #059669;">●</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Unmatched</div>
                                <div id="zk-stat-unmatched" style="font-size: 18px; font-weight: 900; color: #dc2626; line-height: 1.2;">0</div>
                            </div>
                            <span style="font-size: 18px; color: #dc2626;">⚠️</span>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 8px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
                            <div>
                                <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Duplicates</div>
                                <div id="zk-stat-duplicate" style="font-size: 18px; font-weight: 900; color: var(--text-muted); line-height: 1.2;">0</div>
                            </div>
                            <span style="font-size: 18px; opacity: 0.6;">⚪</span>
                        </div>
                    </div>

                    <!-- Filter Controls Bar -->
                    <div class="att-stream-filter att-toolbar-clean" style="margin-bottom: 12px;">
                        <div class="att-stream-filter-left att-toolbar-group">
                            <div class="att-stream-date-row" style="display: inline-flex; align-items: center; gap: 6px;">
                                <!-- Date Stepper -->
                                <div class="att-stream-date-pill att-date-stepper">
                                    <button type="button" class="att-step-btn" onclick="ZKTecoAtt.stepDate(-1)" title="Previous Day (←)" aria-label="Previous Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                                    </button>
                                    <input type="date" id="zk-logs-date-filter" class="att-date-input" value="<?= date('Y-m-d') ?>" onchange="ZKTecoAtt.onDateChange()">
                                    <button type="button" class="att-step-btn" onclick="ZKTecoAtt.stepDate(1)" title="Next Day (→)" aria-label="Next Day">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                                    </button>
                                </div>

                                <button type="button" class="att-today-btn" onclick="ZKTecoAtt.jumpToday()" title="Jump to Today">Today</button>
                                <button type="button" id="zk-btn-all-dates" class="att-today-btn" onclick="ZKTecoAtt.toggleAllDates()" title="Show All Dates">All</button>
                            </div>

                            <div class="att-stream-select-row" style="display: inline-flex; align-items: center; gap: 6px;">
                                <!-- Search Input (with inline clear) -->
                                <div class="emp-search-wrap" style="min-width: 175px; max-width: 225px; flex: 1;">
                                    <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input type="text" id="zk-logs-search-filter" class="input-control emp-search-input att-toolbar-search" placeholder="PIN, name, code..." oninput="ZKTecoAtt.onSearchInput(this.value)" autocomplete="off">
                                    <button type="button" id="zk-logs-search-clear" class="att-search-clear" onclick="ZKTecoAtt.clearSearch()" style="display: none;" title="Clear search" aria-label="Clear search">✕</button>
                                </div>

                                <!-- Status Filter -->
                                <select id="zk-logs-status-filter" class="input-control emp-filter-select" onchange="ZKTecoAtt.loadLogs()" style="max-width: 140px;">
                                    <option value="all">All Statuses</option>
                                    <option value="applied">Applied</option>
                                    <option value="unmatched">Unmatched</option>
                                    <option value="duplicate">Duplicates</option>
                                </select>
                            </div>
                        </div>

                        <div class="att-stream-filter-right" style="display: flex; align-items: center; gap: 8px;">
                            <span id="zk-logs-count-badge" style="font-size: 11.5px; color: var(--text-muted); font-weight: 600;">Showing activity logs</span>
                            <button type="button" class="att-today-btn" onclick="ZKTecoAtt.resetFilters()">↺ Reset</button>
                        </div>
                    </div>

                    <!-- Biometric Logs Table (Desktop) + Native Mobile Cards -->
                    <div class="table-responsive att-stream-desktop-table">
                        <table class="interactive-table">
                            <thead>
                                <tr>
                                    <th style="width: 110px;">Punch Time</th>
                                    <th style="width: 220px;">Employee / PIN</th>
                                    <th style="width: 130px;">Punch State</th>
                                    <th style="width: 140px;">Verification</th>
                                    <th>Remarks &amp; Sheet Record</th>
                                    <th style="text-align: center; width: 100px;">Status</th>
                                </tr>
                            </thead>
                            <tbody id="zk-logs-tbody">
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 92%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 80%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 86%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 74%;"></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div id="zk-logs-mobile-cards" class="att-stream-mobile-cards">
                        <!-- Native Mobile Biometric Punch Cards populated dynamically by ZKTecoAtt.renderLogsTable() -->
                    </div>
                </div>

            </div>
        </section>

        <!-- ================= MODAL: ORBITSEND SETTINGS ================= -->
        <div id="wa-settings-modal" class="modal-overlay">
            <div class="modal-card" style="max-width: 620px;">
                <div class="modal-header">
                    <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">
                        <span>⚙️</span> OrbitSend WhatsApp Gateway & AI Configuration
                    </h3>
                    <button type="button" class="modal-close" onclick="closeModal('wa-settings-modal')">&times;</button>
                </div>
                <form id="wa-settings-form" autocomplete="off" onsubmit="WhatsAppAtt.saveSettings(event)">
                    <div class="modal-body" style="gap: 14px;">
                        
                        <!-- Webhook URL Box -->
                        <div style="background: rgba(16, 185, 129, 0.08); padding: 12px 14px; border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.25);">
                            <label style="font-size: 11px; font-weight: 800; color: #059669; text-transform: uppercase; display: block; margin-bottom: 4px;">
                                🔗 OrbitSend Webhook URL (Copy & paste into OrbitSend Webhooks)
                            </label>
                            <div style="display: flex; gap: 6px;">
                                <input type="text" id="wa-webhook-url" class="input-control" readonly style="flex: 1; font-family: monospace; font-size: 11.5px; background: #fff; font-weight: 600;" autocomplete="off">
                                <button type="button" class="btn btn-primary" style="padding: 5px 12px; font-size: 11.5px;" onclick="WhatsAppAtt.copyWebhookUrl()">📋 Copy</button>
                            </div>
                        </div>

                        <!-- OrbitSend API Configuration Section -->
                        <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="font-size: 12px; font-weight: 700; color: var(--text-main); display: flex; align-items: center; gap: 6px;">
                                📡 OrbitSend API Connection
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label" style="font-size: 11px;">OrbitSend API URL</label>
                                <input type="text" id="wa-api-url" class="input-control" placeholder="https://app.orbitsend.com/api/send/whatsapp" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                            </div>

                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="font-size: 11px;">OrbitSend Secret Key</label>
                                    <input type="password" id="wa-api-secret" class="input-control" placeholder="Enter API Secret" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                                </div>
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="font-size: 11px;">Webhook Secret Token</label>
                                    <input type="password" id="wa-webhook-secret" class="input-control" placeholder="Enter Webhook Secret" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                                </div>
                            </div>

                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="font-size: 11px;">OrbitSend Account / Unique ID</label>
                                    <input type="text" id="wa-unique-id" class="input-control" placeholder="e.g. WHATSAPP_ACCOUNT_UNIQUE_ID" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                                </div>
                                <div class="form-group" style="margin-bottom: 0;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2px;">
                                        <label class="form-label" style="font-size: 11px; margin-bottom: 0;">Target WhatsApp Group JID</label>
                                        <button type="button" class="btn btn-outline" style="font-size: 10px; padding: 1px 6px; line-height: 1.2;" onclick="WhatsAppAtt.fetchGroupsFromOrbitSend()" title="Auto-load groups from OrbitSend">🔄 Fetch Groups</button>
                                    </div>
                                    <input type="text" id="wa-group-jid" class="input-control" placeholder="e.g. 12036304... or leave empty for all" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                                </div>
                            </div>
                        </div>

                        <!-- AI Configuration Section -->
                        <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="font-size: 12px; font-weight: 700; color: var(--text-main); display: flex; align-items: center; gap: 6px;">
                                🤖 AI Attendance Parser (Optional)
                            </div>
                            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 10px;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="font-size: 11px;">AI Provider</label>
                                    <select id="wa-ai-provider" class="input-control" style="font-size: 12px;">
                                        <option value="auto">⚡ Auto (Fast NLP)</option>
                                        <option value="gemini">✨ Google Gemini</option>
                                        <option value="openai">🧠 OpenAI GPT</option>
                                    </select>
                                </div>
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label class="form-label" style="font-size: 11px;">AI API Key</label>
                                    <input type="password" id="wa-ai-api-key" class="input-control" placeholder="Enter Gemini or OpenAI API Key" style="width: 100%; font-family: monospace; font-size: 12px;" autocomplete="off">
                                </div>
                            </div>
                            <small style="font-size: 10.5px; color: var(--text-muted);">Auto-NLP runs instantly locally. Adding an AI key enables deep Roman Urdu/conversational text understanding.</small>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 10px 12px; background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12px; cursor: pointer; font-weight: 700;">
                                    <input type="checkbox" id="wa-is-enabled" checked>
                                    Enable WhatsApp Attendance
                                </label>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12px; cursor: pointer;">
                                    <input type="checkbox" id="wa-auto-reply">
                                    Send Confirmation Reply
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline" onclick="closeModal('wa-settings-modal')">Cancel</button>
                        <button type="submit" class="btn btn-primary">💾 Save Configuration</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: TEST SIMULATOR ================= -->
        <div id="wa-sim-modal" class="modal-overlay">
            <div class="modal-card" style="max-width: 520px;">
                <div class="modal-header">
                    <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">
                        <span>🧪</span> WhatsApp Attendance Test Simulator
                    </h3>
                    <button type="button" class="modal-close" onclick="closeModal('wa-sim-modal')">&times;</button>
                </div>
                <form id="wa-sim-form" onsubmit="WhatsAppAtt.runSimulator(event)">
                    <div class="modal-body">
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label">Employee / Sender</label>
                            <select id="wa-sim-employee" class="input-control" style="width: 100%;">
                                <!-- Populated dynamically -->
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                            <div class="form-group">
                                <label class="form-label">Sender Phone Number</label>
                                <input type="text" id="wa-sim-phone" class="input-control" placeholder="03001234567" style="width: 100%;">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Simulation Date</label>
                                <input type="date" id="wa-sim-date" class="input-control" value="<?= date('Y-m-d') ?>" style="width: 100%;">
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label">Simulated WhatsApp Message Text</label>
                            <input type="text" id="wa-sim-message" class="input-control" placeholder="e.g. in at 4:46 OR Going to Lahore Organic Village OR unable to join" style="width: 100%; font-weight: 700;" required>
                            <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-top: 8px;">
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='in at 4:46'">🟢 "in at 4:46"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='Going to Lahore Organic Village for shoot'">🚗 "Going to Lahore Organic Village"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='Back in office'">🏢 "Back in office"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='Respected HR Unable to join office because some emergency at home already informed HOD'">🌴 "Emergency Leave (Informed HOD)"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='Respected HR, Today I am on alternate leave against 6-9-2026. Informed Sir Ghulam Abbas.'">🌴 "Alternate Leave (Against 6-9-2026)"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='leaving early at 5:00 pm due to emergency'">⚠️ "Leaving early"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="document.getElementById('wa-sim-message').value='out'">🔵 "out"</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; opacity: 0.7;" onclick="document.getElementById('wa-sim-message').value='Good morning everyone! Have a great day.'">⚪ "Good morning (Noise)"</button>
                            </div>
                        </div>

                        <div id="wa-sim-result-box" style="display: none; padding: 12px; border-radius: var(--radius-md); background: var(--bg-card-elevated); border: 1px solid var(--border-color); margin-top: 14px;">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline" onclick="closeModal('wa-sim-modal')">Close</button>
                        <button type="submit" class="btn btn-primary">⚡ Parse & Apply Attendance</button>
                    </div>
                </form>
            </div>
        </div>



        <!-- ================= MODAL: ZKTECO ADMS SETUP ================= -->
        <div id="zk-setup-modal" class="modal-overlay">
            <div class="modal-card" style="max-width: 600px;">
                <div class="modal-header">
                    <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">
                        <span>⚙️</span> ZKTeco ADMS Cloud Server Configuration
                    </h3>
                    <button type="button" class="modal-close" onclick="closeModal('zk-setup-modal')">&times;</button>
                </div>
                <div class="modal-body" style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: var(--radius-md); padding: 12px 14px;">
                        <div style="font-weight: 800; font-size: 12.5px; color: #059669; margin-bottom: 4px;">
                            📌 How to Connect Physical ZKTeco Machine
                        </div>
                        <ol style="margin: 0; padding-left: 18px; font-size: 11.5px; color: var(--text-main); line-height: 1.6;">
                            <li>On the ZKTeco device, press <b>Menu</b> ➔ <b>Comm.</b> ➔ <b>Cloud Server / ADMS Settings</b>.</li>
                            <li>Set <b>Enable Domain Name</b> to <b>OFF</b> (for Local IP) or <b>ON</b> (for Cloud Domain).</li>
                            <li>Enter the <b>Server IP / Address</b> and <b>Server Port</b> listed below.</li>
                            <li>Save and restart device. The device will show a 🌐 globe / cloud icon when online.</li>
                        </ol>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div style="background: var(--bg-card-elevated); padding: 10px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Server Address / Local IP</div>
                            <div id="zk-setup-local-ip" style="font-size: 15px; font-weight: 800; color: var(--text-main); font-family: monospace; margin-top: 2px;">192.168.1.X</div>
                        </div>
                        <div style="background: var(--bg-card-elevated); padding: 10px 12px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Server Port</div>
                            <div id="zk-setup-port" style="font-size: 15px; font-weight: 800; color: var(--text-main); font-family: monospace; margin-top: 2px;">80</div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-size: 11px; font-weight: 700;">
                            🔗 ADMS Push Endpoint URL
                        </label>
                        <div style="display: flex; gap: 6px;">
                            <div id="zk-setup-url" style="flex: 1; font-family: monospace; font-size: 11.5px; background: var(--bg-card-elevated); padding: 7px 10px; border-radius: var(--radius-sm); border: 1px solid var(--border-color); font-weight: 600; word-break: break-all;">
                                http://localhost/Worksheet/iclock/cdata.php
                            </div>
                            <button type="button" class="btn btn-primary" style="padding: 5px 12px; font-size: 11.5px;" onclick="ZKTecoAtt.copyAdmsUrl()">📋 Copy</button>
                        </div>
                    </div>

                    <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 10px 12px;">
                        <div style="font-size: 11.5px; font-weight: 800; color: var(--text-main); margin-bottom: 4px;">👤 Employee PIN Mapping</div>
                        <div style="font-size: 11px; color: var(--text-muted); line-height: 1.5;">
                            When enrolling users on the machine, set the <b>User ID / PIN</b> to the Employee ID (e.g. <code>25</code>) or Employee Code (e.g. <code>DP-025</code>). Our system automatically matches punches to their profile.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" onclick="closeModal('zk-setup-modal')">Done</button>
                </div>
            </div>
        </div>

        <!-- ================= MODAL: ZKTECO PUNCH SIMULATOR ================= -->
        <div id="zk-sim-modal" class="modal-overlay">
            <div class="modal-card" style="max-width: 520px;">
                <div class="modal-header">
                    <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">
                        <span>🧪</span> Biometric Punch Simulator
                    </h3>
                    <button type="button" class="modal-close" onclick="closeModal('zk-sim-modal')">&times;</button>
                </div>
                <form id="zk-sim-form" onsubmit="ZKTecoAtt.runSimulator(event)">
                    <div class="modal-body">
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label">Select Employee</label>
                            <select id="zk-sim-employee" class="input-control" style="width: 100%;">
                                <!-- Populated dynamically -->
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                            <div class="form-group">
                                <label class="form-label">User PIN / Employee Code</label>
                                <input type="text" id="zk-sim-pin" class="input-control" placeholder="e.g. 25 or DP-025" style="width: 100%; font-weight: 700;" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Verification Type</label>
                                <select id="zk-sim-verify-type" class="input-control" style="width: 100%;">
                                    <option value="fingerprint">👆 Fingerprint</option>
                                    <option value="face">👤 Face Recognition</option>
                                    <option value="card">💳 RFID Card</option>
                                    <option value="password">🔢 Password</option>
                                </select>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                            <div class="form-group">
                                <label class="form-label">Punch State Mode</label>
                                <select id="zk-sim-state" class="input-control" style="width: 100%;">
                                    <option value="auto">⚡ Smart Auto (In/Out)</option>
                                    <option value="check_in">🟢 Explicit Check In</option>
                                    <option value="check_out">🔵 Explicit Check Out</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Simulation Date</label>
                                <input type="date" id="zk-sim-date" class="input-control" value="<?= date('Y-m-d') ?>" style="width: 100%;">
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label">Simulation Time (HH:MM)</label>
                            <input type="time" id="zk-sim-time" class="input-control" value="<?= date('H:i') ?>" style="width: 100%; font-weight: 700;">
                        </div>

                        <div id="zk-sim-result-box" style="display: none; padding: 12px; border-radius: var(--radius-md); background: var(--bg-card-elevated); border: 1px solid var(--border-color); margin-top: 14px;">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline" onclick="closeModal('zk-sim-modal')">Close</button>
                        <button type="submit" class="btn btn-primary">⚡ Punch Biometric</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ================= MODAL: ZKTECO ACCESS .MDB DATABASE IMPORT ================= -->
        <div id="zk-mdb-modal" class="modal-overlay">
            <div class="modal-card" style="max-width: 600px;">
                <div class="modal-header">
                    <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">
                        <span>📂</span> Import Punches from ZKTeco (.MDB File)
                    </h3>
                    <button type="button" class="modal-close" onclick="closeModal('zk-mdb-modal')">&times;</button>
                </div>
                <div class="modal-body" style="max-height: 80vh; overflow-y: auto;">
                    <p style="font-size: 12px; color: var(--text-muted); margin: 0 0 14px; line-height: 1.5;">
                        Directly read biometric logs from ZKTime / Attendance Management software Access database (<code>attBackup.mdb</code> or <code>att2000.mdb</code>). Punches will be mapped to employees and recorded into their daily duty timesheets.
                    </p>

                    <!-- Source Selection Tabs -->
                    <div style="display: flex; gap: 8px; margin-bottom: 14px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                        <button type="button" id="zk-mdb-tab-local" class="btn btn-primary" style="flex: 1; padding: 6px 10px; font-size: 12px; font-weight: 700;" onclick="ZKTecoAtt.switchMdbTab('local')">
                            🖥️ Local / Server File Path
                        </button>
                        <button type="button" id="zk-mdb-tab-upload" class="btn btn-outline" style="flex: 1; padding: 6px 10px; font-size: 12px; font-weight: 700;" onclick="ZKTecoAtt.switchMdbTab('upload')">
                            📤 Upload .MDB File
                        </button>
                    </div>

                    <!-- Tab 1: Local Path -->
                    <div id="zk-mdb-pane-local">
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label" style="font-size: 11.5px; font-weight: 700;">
                                .MDB File Full Path or Network Shared Path
                            </label>
                            <input type="text" id="zk-mdb-path-input" class="input-control" placeholder="\\10.0.0.x\share\attBackup.mdb or C:\ZKTeco\attBackup.mdb" style="width: 100%; font-family: monospace; font-size: 12px;">
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">
                                Enter local path (e.g. <code>C:\ZKTeco\attBackup.mdb</code>) or network shared folder path (e.g. <code>\\10.0.0.50\shared\attBackup.mdb</code>).
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Upload File -->
                    <div id="zk-mdb-pane-upload" style="display: none;">
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label class="form-label" style="font-size: 11.5px; font-weight: 700;">
                                Choose .MDB / .ACCDB File from your computer / Shared Folder
                            </label>
                            <input type="file" id="zk-mdb-file-input" class="input-control" accept=".mdb,.accdb" onchange="ZKTecoAtt.onMdbFileSelected()" style="width: 100%; padding: 7px;">
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">
                                Browse to your shared folder and select <code>attBackup.mdb</code> or <code>att2000.mdb</code>.
                            </div>
                        </div>
                    </div>

                    <!-- Date Filtering Controls -->
                    <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 12px; margin-bottom: 14px;">
                        <div style="font-size: 11.5px; font-weight: 800; color: var(--text-main); margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center;">
                            <span>🗓️ Manual Date Range Import (Optional)</span>
                            <div style="display: flex; gap: 4px;">
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="ZKTecoAtt.setMdbDatePreset('today')">Today</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="ZKTecoAtt.setMdbDatePreset('month')">This Month</button>
                                <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px;" onclick="ZKTecoAtt.setMdbDatePreset('all')">All Time</button>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 8px;">
                            <div>
                                <label style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 3px;">Start Date</label>
                                <input type="date" id="zk-mdb-start-date" class="input-control" style="width: 100%; font-size: 12px;">
                            </div>
                            <div>
                                <label style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 3px;">End Date</label>
                                <input type="date" id="zk-mdb-end-date" class="input-control" style="width: 100%; font-size: 12px;">
                            </div>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                            <label style="font-size: 11px; color: var(--text-muted); display: flex; align-items: center; gap: 6px; cursor: pointer;">
                                <input type="checkbox" id="zk-mdb-save-default" checked>
                                Remember file path as default
                            </label>
                            <div style="display: flex; align-items: center; gap: 6px;">
                                <span style="font-size: 11px; color: var(--text-muted);">Batch limit:</span>
                                <select id="zk-mdb-limit" class="input-control" style="font-size: 11px; padding: 3px 6px;">
                                    <option value="1000">1,000</option>
                                    <option value="5000" selected>5,000</option>
                                    <option value="10000">10,000</option>
                                    <option value="0">All</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Automated Background Sync Configuration Card -->
                    <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 12px; margin-bottom: 14px;">
                        <div style="font-size: 11.5px; font-weight: 800; color: var(--text-main); margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
                            <span style="display: flex; align-items: center; gap: 6px;">
                                <span>⚡</span> Automated Background Sync Schedule
                            </span>
                            <span id="zk-auto-sync-status-pill" style="font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: rgba(5,150,105,0.12); color: #059669;">
                                Enabled
                            </span>
                        </div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 10px; line-height: 1.4;">
                            Worksheet automatically checks your shared <code>attBackup.mdb</code> for new punches at your chosen interval without manual clicking.
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; align-items: center; margin-bottom: 10px;">
                            <div>
                                <label style="font-size: 11px; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">Sync Interval</label>
                                <select id="zk-mdb-sync-interval" class="input-control" style="width: 100%; font-size: 11.5px; font-weight: 700;">
                                    <option value="1" selected>Every 1 Minute (Fastest Safe)</option>
                                    <option value="2">Every 2 Minutes</option>
                                    <option value="5">Every 5 Minutes</option>
                                    <option value="10">Every 10 Minutes</option>
                                    <option value="15">Every 15 Minutes</option>
                                    <option value="30">Every 30 Minutes</option>
                                    <option value="60">Every 60 Minutes (1 Hour)</option>
                                </select>
                            </div>
                            <div>
                                <label style="font-size: 11px; font-weight: 700; color: var(--text-muted); display: block; margin-bottom: 4px;">Background Auto-Sync</label>
                                <div style="display: flex; gap: 6px; align-items: center; margin-top: 6px;">
                                    <label style="font-size: 11.5px; color: var(--text-main); display: flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600;">
                                        <input type="checkbox" id="zk-mdb-auto-sync-toggle" checked onchange="ZKTecoAtt.toggleAutoSyncUI()">
                                        Enable Auto-Sync
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; background: var(--bg-card); padding: 8px 10px; border-radius: var(--radius-sm); border: 1px solid var(--border-color); font-size: 11px;">
                            <div>
                                <span style="color: var(--text-muted);">Last Sync:</span>
                                <b id="zk-mdb-last-sync-time" style="color: var(--text-main); margin-left: 4px;">Never</b>
                                <div id="zk-mdb-last-sync-status" style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;"></div>
                            </div>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 10.5px; font-weight: 700;" onclick="ZKTecoAtt.saveAutoSyncSettings()">
                                    💾 Save Schedule
                                </button>
                                <button type="button" id="zk-sync-now-btn" class="btn btn-outline" style="padding: 3px 8px; font-size: 10.5px; font-weight: 700; color: #059669; border-color: rgba(5,150,105,0.4);" onclick="ZKTecoAtt.triggerSyncNow()">
                                    ⚡ Sync Now
                                </button>
                            </div>
                        </div>

                        <!-- Windows Background Service & 24/7 Sync Details -->
                        <div style="margin-top: 10px; font-size: 11px; color: var(--text-muted); line-height: 1.45;">
                            <div style="background: rgba(59, 130, 246, 0.06); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: var(--radius-sm); padding: 8px 10px; margin-bottom: 6px;">
                                <strong>💡 How Auto-Sync Operates:</strong>
                                <ul style="margin: 4px 0 0 16px; padding: 0;">
                                    <li><strong>Web Auto-Sync (Active):</strong> Automatically syncs punches every minute whenever any staff member or admin is working in Worksheet.</li>
                                    <li><strong>24/7 Overnight Sync (Unattended):</strong> To keep syncing uninterrupted when all computers and browsers are closed at night, run the 1-click batch script on the server.</li>
                                </ul>
                            </div>
                            <details style="cursor: pointer;">
                                <summary style="font-weight: 700; color: #2563eb;">🖥️ Run 24/7 Unattended on Server (When all browsers are closed)</summary>
                                <div style="margin-top: 6px; padding: 8px 10px; background: var(--bg-card); border-radius: var(--radius-sm); border: 1px solid var(--border-color); font-size: 10.5px;">
                                    <div style="font-weight: 700; color: #059669; margin-bottom: 4px;">Option A: 1-Click Startup Daemon (Easiest & Most Reliable)</div>
                                    <div style="color: var(--text-muted); margin-bottom: 4px;">Double-click this file on the server. It adds an invisible runner to Windows Startup that loops every 60 seconds 24/7:</div>
                                    <code style="display: block; padding: 4px 6px; background: rgba(0,0,0,0.05); border-radius: 4px; font-size: 10px; word-break: break-all; margin-bottom: 8px;">C:\xampp\htdocs\Worksheet\cron\install_startup_daemon.bat</code>
                                    
                                    <div style="font-weight: 700; margin-bottom: 4px;">Option B: Windows Task Scheduler</div>
                                    <div style="color: var(--text-muted); margin-bottom: 4px;">Right-click and Run as Administrator on the server:</div>
                                    <code style="display: block; padding: 4px 6px; background: rgba(0,0,0,0.05); border-radius: 4px; font-size: 10px; word-break: break-all; margin-bottom: 8px;">C:\xampp\htdocs\Worksheet\cron\install_task.bat</code>

                                    <div style="font-weight: 700; margin-bottom: 4px;">Option C: Run Right Now in Background (Immediate)</div>
                                    <div style="color: var(--text-muted); margin-bottom: 4px;">Double-click to start invisible 24/7 background loop immediately:</div>
                                    <code style="display: block; padding: 4px 6px; background: rgba(0,0,0,0.05); border-radius: 4px; font-size: 10px; word-break: break-all; margin-bottom: 8px;">C:\xampp\htdocs\Worksheet\cron\start_daemon_247.vbs</code>

                                    <div style="background: rgba(234, 88, 12, 0.08); border: 1px solid rgba(234, 88, 12, 0.3); border-radius: 4px; padding: 6px 8px; margin-top: 6px; color: #c2410c;">
                                        <strong>⚠️ Server Sleep Setting:</strong> In Windows Settings &rarr; <i>Power &amp; battery</i>, set <b>"Sleep: Never"</b> so the server PC does not go to sleep at night when employees leave.
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>

                    <!-- Inspection / Stats Result Card -->
                    <div id="zk-mdb-stats-card" style="display: none; background: rgba(5, 150, 105, 0.08); border: 1px solid #10b981; border-radius: var(--radius-md); padding: 12px; margin-bottom: 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <div style="font-size: 12px; font-weight: 800; color: #059669; display: flex; align-items: center; gap: 6px;">
                                <span>✅</span> Database Validated Successfully
                            </div>
                            <span id="zk-mdb-method-badge" style="font-size: 10px; font-weight: 700; background: #059669; color: #fff; padding: 2px 7px; border-radius: 10px;">Windows ADODB</span>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; text-align: center;">
                            <div style="background: var(--bg-card-elevated); padding: 6px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                                <div style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Total Punches</div>
                                <div id="zk-mdb-stat-punches" style="font-size: 15px; font-weight: 900; color: var(--text-main);">0</div>
                            </div>
                            <div style="background: var(--bg-card-elevated); padding: 6px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                                <div style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Total Users</div>
                                <div id="zk-mdb-stat-users" style="font-size: 15px; font-weight: 900; color: var(--text-main);">0</div>
                            </div>
                            <div style="background: var(--bg-card-elevated); padding: 6px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                                <div style="font-size: 10px; color: var(--text-muted); text-transform: uppercase;">Date Range</div>
                                <div id="zk-mdb-stat-dates" style="font-size: 10.5px; font-weight: 800; color: var(--text-main); margin-top: 3px;">N/A</div>
                            </div>
                        </div>
                    </div>

                    <!-- Progress / Status Spinner -->
                    <div id="zk-mdb-progress-box" style="display: none; padding: 14px; text-align: center; background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px solid var(--border-color); margin-bottom: 14px;">
                        <div style="display: inline-block; width: 22px; height: 22px; border: 3px solid rgba(5,150,105,0.2); border-top-color: #059669; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>
                        <div id="zk-mdb-progress-msg" style="font-size: 12px; font-weight: 700; color: var(--text-main); margin-top: 8px;">
                            Reading database records...
                        </div>
                    </div>

                    <!-- Import Summary Alert -->
                    <div id="zk-mdb-summary-box" style="display: none; padding: 12px; border-radius: var(--radius-md); margin-bottom: 14px;"></div>
                </div>
                <div class="modal-footer" style="display: flex; justify-content: space-between; align-items: center;">
                    <button type="button" class="btn btn-outline" onclick="closeModal('zk-mdb-modal')">Close</button>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" id="zk-mdb-test-btn" class="btn btn-outline" style="font-weight: 700;" onclick="ZKTecoAtt.testMdbConnection()">
                            🔍 Test & Inspect
                        </button>
                        <button type="button" id="zk-mdb-import-btn" class="btn btn-primary" style="font-weight: 700;" onclick="ZKTecoAtt.executeMdbImport()">
                            🚀 Start Import
                        </button>
                    </div>
                </div>
            </div>
        </div>


