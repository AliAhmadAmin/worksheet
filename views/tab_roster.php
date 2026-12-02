<?php
/**
 * Tab: Duty Roster Management View
 * Monthly pre-assigned shift timings, rotational weekly offs & temporary date-range shift overrides
 * Discover Pakistan UHD TV Network
 */
$userRoleRoster = strtolower($authUser['role'] ?? '');
$isSuperAdminRoster = in_array($userRoleRoster, ['super_admin', 'admin']);
$isHrRoster = in_array($userRoleRoster, ['hr']) || (!empty($authUser['can_manage_hr']) && $userRoleRoster !== 'hod');
$isHodRoster = ($userRoleRoster === 'hod');
$isHodOrAdminRoster = in_array($userRoleRoster, ['super_admin', 'admin', 'hod', 'hr']) || !empty($authUser['can_manage_roster']);
$currentMonth = date('Y-m');

$userDeptIdRoster = (int)($authUser['department_id'] ?? 0);
$rosterDepartments = [];

if ($isSuperAdminRoster || $isHrRoster) {
    $rosterDeptsStmt = $pdo->query("SELECT id, name FROM departments ORDER BY name ASC");
    $rosterDepartments = $rosterDeptsStmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($isHodRoster) {
    $rosterDeptsStmt = $pdo->prepare("SELECT id, name FROM departments WHERE id = ? OR hod_id = ? ORDER BY name ASC");
    $rosterDeptsStmt->execute([$userDeptIdRoster, $authUser['id']]);
    $rosterDepartments = $rosterDeptsStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $rosterDeptsStmt = $pdo->prepare("SELECT id, name FROM departments WHERE id = ?");
    $rosterDeptsStmt->execute([$userDeptIdRoster]);
    $rosterDepartments = $rosterDeptsStmt->fetchAll(PDO::FETCH_ASSOC);
}

if (empty($rosterDepartments) && $userDeptIdRoster > 0) {
    $rosterDepartments = [['id' => $userDeptIdRoster, 'name' => $authUser['department_name'] ?? 'My Department']];
}

$selectedRosterDeptId = $userDeptIdRoster;
$deptMatchFound = false;
foreach ($rosterDepartments as $rd) {
    if ((int)$rd['id'] === $userDeptIdRoster) {
        $deptMatchFound = true;
        break;
    }
}
if (!$deptMatchFound && !empty($rosterDepartments)) {
    $selectedRosterDeptId = (int)$rosterDepartments[0]['id'];
}
?>
<section id="tab-roster" class="tab-section <?= (($currentPage ?? '') === 'roster' || !isset($currentPage)) ? 'active' : '' ?>">
    <div class="worksheet-container">
        <!-- Executive Header, Controls & KPI Strip Card -->
        <div class="worksheet-card no-print" style="margin-bottom: 16px; padding: 16px 20px;">
            <!-- Row 1: Single-Row Executive Header -->
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="flex: 1 1 260px; min-width: 0;">
                    <h2 style="margin: 0 0 2px; font-size: 17px; font-weight: 800; color: var(--text-main); display: flex; align-items: center; gap: 8px; letter-spacing: -0.2px;">
                        <span>📅</span>
                        <span>Department Duty Roster</span>
                    </h2>
                    <p style="margin: 0; font-size: 12px; color: var(--text-muted);">
                        Monthly shift timings, rotational weekly offs, and date-specific temporary shift overrides.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;">
                    <?php if ($isHodOrAdminRoster): ?>
                    <button type="button" class="btn" onclick="openShiftOverrideModal()" style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 13px; font-size: 12.5px; font-weight: 700; background: #7c3aed; color: #ffffff; border: 1px solid #6d28d9; border-radius: var(--radius-md); box-shadow: 0 1px 2px rgba(124, 58, 237, 0.25);" title="Schedule a temporary shift timing for specific dates (e.g. Sat-Sun 8 AM to 4 PM)">
                        🔄 + Temp Shift
                    </button>
                    <button type="button" class="btn btn-outline" onclick="copyPreviousMonthRoster()" style="padding: 7px 12px; font-size: 12.5px; font-weight: 600;" title="Roll forward previous month's schedule to selected month">
                        📋 Copy Last Month
                    </button>
                    <button type="button" class="btn btn-primary" onclick="saveDutyRoster()" id="btn-save-roster" style="padding: 7px 14px; font-size: 12.5px; font-weight: 700;">
                        💾 Save Roster
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline" onclick="printOfficialDutyRoster()" style="padding: 7px 12px; font-size: 12.5px; font-weight: 600;" title="Print official signed duty roster">
                        🖨️ Print
                    </button>
                </div>
            </div>

            <!-- Row 2: Clean Filter & Selection Bar -->
            <div class="modern-filter-toolbar" style="margin-top: 14px; margin-bottom: 14px;">
                <div class="filter-row-primary">
                    <div class="filter-search-wrap">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="roster-staff-search" placeholder="Search staff by name, code, designation, or shift..." oninput="filterRosterRows(this.value)">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">📅 Month:</span>
                        <input type="month" id="roster-month-picker" value="<?= $currentMonth ?>" onchange="loadDutyRoster()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 8px; font-size: 12px; font-weight: 700; color: var(--text-main); cursor: pointer; width: 150px;">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">🏢 Dept:</span>
                        <select id="roster-dept-select" onchange="loadDutyRoster()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 10px; font-size: 12px; font-weight: 700; color: var(--text-main); cursor: pointer; min-width: 155px;">
                            <?php foreach ($rosterDepartments as $rd): ?>
                                <option value="<?= (int)$rd['id'] ?>" <?= ((int)$rd['id'] === $selectedRosterDeptId) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($rd['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Row 3: Executive Light-Tinted KPI Strip -->
            <div id="roster-quick-stats" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 11px;">
                <div style="padding: 11px 14px; background: linear-gradient(180deg, rgba(15, 23, 42, 0.04) 0%, rgba(255, 255, 255, 0.7) 100%); border-radius: var(--radius-md); border: 1px solid var(--border-color); border-top: 3px solid #334155;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">Total Staff</span>
                        <span style="font-size: 13px;">👥</span>
                    </div>
                    <div id="stat-total-staff" style="font-size: 20px; font-weight: 800; color: var(--text-main); margin-top: 2px; font-variant-numeric: tabular-nums;">0</div>
                </div>

                <div style="padding: 11px 14px; background: linear-gradient(180deg, rgba(14, 165, 233, 0.07) 0%, rgba(255, 255, 255, 0.7) 100%); border-radius: var(--radius-md); border: 1px solid rgba(14, 165, 233, 0.22); border-top: 3px solid #0284c7;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #0369a1; text-transform: uppercase; letter-spacing: 0.4px;">Morning / Day</span>
                        <span style="font-size: 13px;">☀️</span>
                    </div>
                    <div id="stat-morning-shifts" style="font-size: 20px; font-weight: 800; color: #0284c7; margin-top: 2px; font-variant-numeric: tabular-nums;">0</div>
                </div>

                <div style="padding: 11px 14px; background: linear-gradient(180deg, rgba(245, 158, 11, 0.08) 0%, rgba(255, 255, 255, 0.7) 100%); border-radius: var(--radius-md); border: 1px solid rgba(245, 158, 11, 0.24); border-top: 3px solid #d97706;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.4px;">Afternoon / Eve</span>
                        <span style="font-size: 13px;">🌆</span>
                    </div>
                    <div id="stat-afternoon-shifts" style="font-size: 20px; font-weight: 800; color: #d97706; margin-top: 2px; font-variant-numeric: tabular-nums;">0</div>
                </div>

                <div style="padding: 11px 14px; background: linear-gradient(180deg, rgba(16, 185, 129, 0.07) 0%, rgba(255, 255, 255, 0.7) 100%); border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.22); border-top: 3px solid #059669;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.4px;">Night / Late</span>
                        <span style="font-size: 13px;">🌙</span>
                    </div>
                    <div id="stat-night-shifts" style="font-size: 20px; font-weight: 800; color: #059669; margin-top: 2px; font-variant-numeric: tabular-nums;">0</div>
                </div>

                <div style="padding: 11px 14px; background: linear-gradient(180deg, rgba(124, 58, 237, 0.08) 0%, rgba(255, 255, 255, 0.7) 100%); border-radius: var(--radius-md); border: 1px solid rgba(124, 58, 237, 0.24); border-top: 3px solid #7c3aed;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #6d28d9; text-transform: uppercase; letter-spacing: 0.4px;">Temp Overrides</span>
                        <span style="font-size: 13px;">🔄</span>
                    </div>
                    <div id="stat-temp-overrides" style="font-size: 20px; font-weight: 800; color: #7c3aed; margin-top: 2px; font-variant-numeric: tabular-nums;">0</div>
                </div>
            </div>
        </div>

        <!-- Roster Grid / Printable Document Container -->
        <div id="roster-document-container" class="worksheet-card" style="padding: 22px 24px; position: relative;">
            <!-- Printable Header (Visible on print and on-screen header) -->
            <div id="roster-printable-header" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; border-bottom: 2px solid var(--border-color); padding-bottom: 14px;">
                <div class="roster-header-logo" style="flex: 0 0 170px; text-align: left;">
                    <img src="assets/img/logo.svg" alt="Discover Pakistan UHD TV" class="roster-brand-logo" style="height: 44px; width: auto; max-width: 170px; object-fit: contain; display: block;">
                </div>
                <div class="roster-header-center" style="flex: 1; text-align: center; padding: 0 10px;">
                    <h2 id="roster-document-title" style="font-size: 17px; font-weight: 800; color: #059669; margin: 0; text-transform: uppercase; letter-spacing: 0.7px;">
                        DEPARTMENT DUTY ROSTER (<?= strtoupper(date('M Y')) ?>)
                    </h2>
                    <p id="roster-meta-subtitle" style="font-size: 12px; color: var(--text-muted); margin: 3px 0 0; font-weight: 600;">
                        Official Monthly Shift Timings &amp; Weekly Off Allocations • 0 Team Members
                    </p>
                </div>
                <div class="roster-header-spacer" style="flex: 0 0 170px; text-align: right;">
                    <span id="roster-configured-offs-chip" class="filter-count-chip no-print" style="font-size: 11px;">0 offs set</span>
                </div>
            </div>

            <!-- Dynamic Roster Tables rendered by JS -->
            <div id="roster-tables-container">
                <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                    <span style="font-size: 24px;">⏳</span>
                    <p>Loading duty roster...</p>
                </div>
            </div>

            <!-- Active Temporary Shift Overrides Summary Block (Rendered dynamically when overrides exist) -->
            <div id="roster-overrides-summary-container" style="display: none; margin-top: 22px;"></div>

            <!-- Official Signatures Block (For physical printout & HOD sign-off) -->
            <div id="roster-signature-block" style="margin-top: 40px; padding-top: 26px; border-top: 1px dashed var(--border-color); display: flex; justify-content: space-between; align-items: flex-end; padding-left: 36px; padding-right: 36px;">
                <div style="text-align: center; min-width: 210px;">
                    <div style="border-bottom: 1.5px solid var(--text-main); width: 100%; margin-bottom: 7px;"></div>
                    <div id="roster-hod-sig-title" style="font-weight: 800; font-size: 12.5px; color: var(--text-main);">HOD <?= strtoupper(htmlspecialchars($authUser['department_name'] ?? 'DEPARTMENT')) ?></div>
                    <div style="font-size: 11px; color: var(--text-muted);">Discover Pakistan UHD TV</div>
                </div>

                <div style="text-align: center; min-width: 210px;">
                    <div style="border-bottom: 1.5px solid var(--text-main); width: 100%; margin-bottom: 7px;"></div>
                    <div style="font-weight: 800; font-size: 12.5px; color: var(--text-main);">HEAD OF HR</div>
                    <div style="font-size: 11px; color: var(--text-muted);">Discover Pakistan UHD TV</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Temporary Date-Range Shift Override Modal -->
<div id="roster-override-modal" class="modal-overlay no-print">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 class="modal-title" id="roster-ov-modal-title" style="display: flex; align-items: center; gap: 8px;">🔄 Temporary Shift Override</h3>
            <button type="button" class="modal-close" onclick="closeModal('roster-override-modal')">&times;</button>
        </div>
        <form id="roster-override-form" onsubmit="handleSaveShiftOverride(event)">
            <input type="hidden" id="roster-ov-id" value="">
            <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
                <!-- Searchable Employee Picker -->
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="roster-ov-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="roster-ov-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="roster-ov-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleRosterOvEmpDropdown()">
                                <span id="roster-ov-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="roster-ov-emp-id" value="">

                            <div id="roster-ov-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="roster-ov-emp-search-input" class="input-control" placeholder="🔍 Search employee by Name, Code, Designation..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterRosterOvEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="roster-ov-emp-dropdown-list" style="max-height: 200px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;"></div>
                            </div>
                        </div>
                    </div>
                    <div id="roster-ov-usual-shift" style="font-size: 11px; color: var(--text-muted); margin-top: 4px; display: none;"></div>
                </div>

                <!-- Quick Date Chips -->
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 10px;">
                    <span style="font-size: 11px; font-weight: 700; color: var(--text-muted);">Quick Dates:</span>
                    <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px; font-weight: 600;" onclick="applyRosterOverrideQuickDates('today')">Today</button>
                    <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px; font-weight: 600;" onclick="applyRosterOverrideQuickDates('tomorrow')">Tomorrow</button>
                    <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px; font-weight: 600; color: #7c3aed; border-color: rgba(124, 58, 237, 0.35); background: rgba(124, 58, 237, 0.05);" onclick="applyRosterOverrideQuickDates('weekend')">Coming Sat–Sun</button>
                    <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px; font-weight: 600;" onclick="applyRosterOverrideQuickDates('next2')">Next 2 Days</button>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">From Date *</label>
                        <input type="date" id="roster-ov-start-date" class="input-control" style="width: 100%; font-weight: 600;" required onchange="syncRosterOverrideEndDate()">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">To Date *</label>
                        <input type="date" id="roster-ov-end-date" class="input-control" style="width: 100%; font-weight: 600;" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Temporary Shift Timing *</label>
                    <input type="text" id="roster-ov-shift" list="shift-preset-list" class="input-control" placeholder="e.g. 8:00 AM TO 4:00 PM" style="width: 100%; font-weight: 700;" required>
                    <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-top: 6px;">
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('8:00 AM TO 4:00 PM')">8 AM – 4 PM</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('9:00 AM TO 5:00 PM')">9 AM – 5 PM</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('10:00 AM TO 6:00 PM')">10 AM – 6 PM</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('2:00 PM TO 10:00 PM')">2 PM – 10 PM</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('4:00 PM TO 12:00 AM')">4 PM – 12 AM</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 10.5px; font-weight: 600;" onclick="setRosterOverrideShift('OFF')">OFF</button>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label class="form-label" style="font-weight: 700;">Reason / Coverage Note (Optional)</label>
                    <input type="text" id="roster-ov-reason" class="input-control" placeholder="e.g. Weekend Live Show / Special Transmission Coverage" style="width: 100%;">
                </div>

                <div style="padding: 8px 11px; background: rgba(124, 58, 237, 0.06); border: 1px solid rgba(124, 58, 237, 0.22); border-radius: var(--radius-sm); font-size: 11.5px; color: var(--text-muted); line-height: 1.45;">
                    ⚡ <b>Auto-synced with Attendance:</b> On the selected dates, check-in &amp; late arrival will be calculated against this temporary shift — then automatically return to the employee's normal monthly shift afterward.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('roster-override-modal')">Cancel</button>
                <button type="submit" id="roster-ov-submit-btn" class="btn btn-primary" style="background: #7c3aed; border-color: #6d28d9;">💾 Save Temp Shift</button>
            </div>
        </form>
    </div>
</div>
