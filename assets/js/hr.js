/**
 * HR Management Module: Leaves, Advance/Loans, Notices, Staff HR Records, and Automated Payroll
 */

let HrState = {
    overview: null,
    leaves: [],
    leavesFiltered: [],
    leavesPage: 1,
    leavesPageSize: 15,
    loans: [],
    loansFiltered: [],
    loansPage: 1,
    loansPageSize: 15,
    claims: [],
    claimsFiltered: [],
    claimsPage: 1,
    claimsPageSize: 15,
    punches: [],
    punchesFiltered: [],
    punchesPage: 1,
    punchesPageSize: 15,
    notices: [],
    fines: [],
    profiles: [],
    payroll: [],
    payrollFiltered: [],
    payrollPage: 1,
    payrollPageSize: 25,
    currentSubTab: 'leaves',
    selectedMonth: new Date().toISOString().slice(0, 7)
};

function renderGenericHrPagination({
    containerId,
    totalItems,
    currentPage,
    pageSize,
    onPageChange,
    onPageSizeChange
}) {
    const container = document.getElementById(containerId);
    if (!container) return;

    if (totalItems <= 0) {
        container.innerHTML = '';
        container.style.display = 'none';
        return;
    }
    container.style.display = 'flex';

    const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
    const safePage = Math.min(Math.max(1, currentPage), totalPages);
    const startItem = (safePage - 1) * pageSize + 1;
    const endItem = Math.min(safePage * pageSize, totalItems);

    let html = `
        <div style="display: flex; align-items: center; gap: 10px; font-size: 12.5px; color: var(--text-muted); flex-wrap: wrap;">
            <span>Showing <strong style="color: var(--text-main);">${startItem}-${endItem}</strong> of <strong style="color: var(--text-main);">${totalItems}</strong> records</span>
            <div style="display: inline-flex; align-items: center; gap: 4px; margin-left: 6px;">
                <label style="font-size: 11.5px;">Rows per page:</label>
                <select class="input-control" style="padding: 2px 8px; font-size: 11.5px; width: auto; height: 26px; border-radius: 4px;" onchange="${onPageSizeChange}(parseInt(this.value))">
                    <option value="10" ${pageSize === 10 ? 'selected' : ''}>10</option>
                    <option value="15" ${pageSize === 15 ? 'selected' : ''}>15</option>
                    <option value="25" ${pageSize === 25 ? 'selected' : ''}>25</option>
                    <option value="50" ${pageSize === 50 ? 'selected' : ''}>50</option>
                </select>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 5px;">
            <button type="button" class="btn btn-outline" style="padding: 4px 10px; font-size: 11.5px; border-radius: var(--radius-sm); font-weight: 600;" 
                ${safePage <= 1 ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : `onclick="${onPageChange}(${safePage - 1})"`}>
                ‹ Previous
            </button>
            <span style="font-size: 12px; font-weight: 700; color: var(--text-main); padding: 0 8px;">
                Page ${safePage} of ${totalPages}
            </span>
            <button type="button" class="btn btn-outline" style="padding: 4px 10px; font-size: 11.5px; border-radius: var(--radius-sm); font-weight: 600;" 
                ${safePage >= totalPages ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : `onclick="${onPageChange}(${safePage + 1})"`}>
                Next ›
            </button>
        </div>
    `;

    container.innerHTML = html;
}

async function loadHrDashboard() {
    const monthInput = document.getElementById('hr-payroll-month');
    if (monthInput && !monthInput.value) {
        monthInput.value = HrState.selectedMonth;
    }
    const finesMonthInput = document.getElementById('hr-fines-month-filter');
    if (finesMonthInput && !finesMonthInput.value) {
        finesMonthInput.value = HrState.selectedMonth;
    }

    populateHrEmployeeDropdowns();
    await fetchHrOverview();
    
    // Auto load current view if active
    if (document.getElementById('tab-hr-leaves')?.classList.contains('active')) {
        await loadHrLeaves();
    } else if (document.getElementById('tab-hr-punch-corrections')?.classList.contains('active')) {
        await loadHrPunchCorrections();
    } else if (document.getElementById('tab-hr-loans')?.classList.contains('active')) {
        await loadHrLoans();
    } else if (document.getElementById('tab-hr-notices')?.classList.contains('active')) {
        await loadHrNotices();
    } else if (document.getElementById('tab-hr-fines')?.classList.contains('active')) {
        await refreshDisciplinaryCenter();
    } else if (document.getElementById('tab-hr-payroll')?.classList.contains('active')) {
        await loadHrPayroll();
    }
}

function refreshHrData() {
    showToast("Refreshing HR records...", "info");
    _hrOverviewLastTs = 0;
    loadHrDashboard();
}

let _hrOverviewInFlightMonth = null;
let _hrOverviewLastMonth = null;
let _hrOverviewLastTs = 0;

async function fetchHrOverview(force = false) {
    const month = document.getElementById('hr-payroll-month')?.value || HrState.selectedMonth;
    if (!force) {
        if (_hrOverviewInFlightMonth === month) return;
        if (_hrOverviewLastMonth === month && (Date.now() - _hrOverviewLastTs) < 1200 && HrState.overview) return;
    }
    _hrOverviewInFlightMonth = month;
    const hrTabEl = document.getElementById('tab-hr');

    try {
        const res = await fetch(`api/hr.php?action=get_overview&month=${month}`);
        const data = await res.json();

        if (data.success && data.overview) {
            _hrOverviewLastMonth = month;
            _hrOverviewLastTs = Date.now();
            HrState.overview = data.overview;
            const ov = data.overview;

            // 1. Executive Top KPI Cards (5 Non-Repetitive Metrics)
            const totalStaffEl = document.getElementById('hr-dash-total-staff');
            const todayPresentEl = document.getElementById('hr-dash-today-present');
            const presentPctEl = document.getElementById('hr-dash-present-pct');
            const todayLatePillEl = document.getElementById('hr-dash-today-late-pill');
            const pendingApprovalsEl = document.getElementById('hr-dash-pending-approvals');
            const mediaQueueEl = document.getElementById('hr-dash-media-queue');
            const openTasksEl = document.getElementById('hr-dash-open-tasks');
            const todayLateEl = document.getElementById('hr-dash-today-late');
            const todayOnLeaveEl = document.getElementById('hr-dash-today-on-leave');
            const pendingLeavesEl = document.getElementById('hr-dash-pending-leaves');
            const pendingLoansEl = document.getElementById('hr-dash-pending-loans');

            const activeStaffNum = parseInt(ov.active_staff) || 0;
            const presentNum = parseInt(ov.today_present_count) || 0;
            const lateNum = parseInt(ov.today_late_count) || 0;
            const presentPct = activeStaffNum > 0 ? Math.round((presentNum / activeStaffNum) * 100) : 0;
            const totalPendingApprovals = (ov.pending_approvals_total !== undefined)
                ? (parseInt(ov.pending_approvals_total) || 0)
                : ((parseInt(ov.pending_leaves) || 0) + (parseInt(ov.pending_loans) || 0) + (parseInt(ov.pending_claims) || 0) + (parseInt(ov.pending_punch_corrections) || 0));
            const opsPulse = ov.ops_pulse || {};
            const mediaQueueTotal = (opsPulse.media_queue_total !== undefined)
                ? (parseInt(opsPulse.media_queue_total) || 0)
                : ((parseInt(opsPulse.newsroom_pending) || 0) + (parseInt(opsPulse.programming_pending) || 0));

            if (totalStaffEl) totalStaffEl.textContent = activeStaffNum;
            if (todayPresentEl) todayPresentEl.textContent = presentNum;
            if (presentPctEl) presentPctEl.textContent = `${presentPct}%`;
            if (todayLatePillEl) {
                todayLatePillEl.textContent = `${lateNum} Late`;
                todayLatePillEl.style.display = lateNum > 0 ? 'inline-block' : 'none';
            }
            if (pendingApprovalsEl) pendingApprovalsEl.textContent = totalPendingApprovals;
            if (mediaQueueEl) mediaQueueEl.textContent = mediaQueueTotal;
            if (openTasksEl) openTasksEl.textContent = parseInt(opsPulse.open_tasks) || 0;
            if (todayLateEl) todayLateEl.textContent = lateNum;
            if (todayOnLeaveEl) todayOnLeaveEl.textContent = ov.today_on_leave_count || 0;
            if (pendingLeavesEl) pendingLeavesEl.textContent = ov.pending_leaves || 0;
            if (pendingLoansEl) pendingLoansEl.textContent = ov.pending_loans || 0;

            // Update Approvals Inbox tab counters
            const inboxLeavesBadge = document.getElementById('hr-inbox-badge-leaves');
            const inboxLoansBadge = document.getElementById('hr-inbox-badge-loans');
            const inboxClaimsBadge = document.getElementById('hr-inbox-badge-claims');
            const inboxPunchesBadge = document.getElementById('hr-inbox-badge-punches');
            if (inboxLeavesBadge) inboxLeavesBadge.textContent = ov.pending_leaves || 0;
            if (inboxLoansBadge) inboxLoansBadge.textContent = ov.pending_loans || 0;
            if (inboxClaimsBadge) inboxClaimsBadge.textContent = ov.pending_claims || 0;
            if (inboxPunchesBadge) inboxPunchesBadge.textContent = ov.pending_punch_corrections || 0;

            // Update Monthly HR Snapshot (Active Loans & Monthly Fines)
            const activeLoansBalEl = document.getElementById('hr-dash-active-loans-bal');
            const activeLoansCntEl = document.getElementById('hr-dash-active-loans-cnt');
            const monthFinesAmtEl = document.getElementById('hr-dash-month-fines-amt');
            const monthFinesCntEl = document.getElementById('hr-dash-month-fines-cnt');
            if (activeLoansBalEl) activeLoansBalEl.textContent = `PKR ${Math.round(parseFloat(ov.active_loans_balance || 0)).toLocaleString('en-US')}`;
            if (activeLoansCntEl) activeLoansCntEl.textContent = `${ov.active_loans_count || 0} active plan${(ov.active_loans_count || 0) === 1 ? '' : 's'}`;
            if (monthFinesAmtEl) monthFinesAmtEl.textContent = `PKR ${Math.round(parseFloat(ov.month_fines_total || 0)).toLocaleString('en-US')}`;
            if (monthFinesCntEl) monthFinesCntEl.textContent = `${ov.month_fines_count || 0} penalt${(ov.month_fines_count || 0) === 1 ? 'y' : 'ies'}`;

            // Update pending badge in navbar for both main portal and HR portal
            const navLeavesBadges = Array.from(document.querySelectorAll('.pending-leaves-badge, #pending-leaves-badge'));
            const leaveCount = parseInt(ov.pending_leaves) || 0;
            navLeavesBadges.forEach(badge => {
                badge.textContent = leaveCount;
                badge.style.display = leaveCount > 0 ? 'inline-block' : 'none';
            });

            const navLoansBadges = Array.from(document.querySelectorAll('.pending-loans-badge, #pending-loans-badge'));
            const loanCount = parseInt(ov.pending_loans) || 0;
            navLoansBadges.forEach(badge => {
                badge.textContent = loanCount;
                badge.style.display = loanCount > 0 ? 'inline-block' : 'none';
            });

            const navClaimsBadges = Array.from(document.querySelectorAll('.pending-claims-badge, #pending-claims-badge'));
            const claimsCount = parseInt(ov.pending_claims) || 0;
            navClaimsBadges.forEach(badge => {
                badge.textContent = claimsCount;
                badge.style.display = claimsCount > 0 ? 'inline-block' : 'none';
            });

            const navPunchBadges = Array.from(document.querySelectorAll('.pending-punch-badge, #pending-punch-badge'));
            const punchCount = parseInt(ov.pending_punch_corrections) || 0;
            navPunchBadges.forEach(badge => {
                badge.textContent = punchCount;
                badge.style.display = punchCount > 0 ? 'inline-block' : 'none';
            });

            // 2. Company-Wide Monthly Leave Analytics
            const compLeaves = ov.company_leave_stats || {};
            const compCas = document.getElementById('hr-dash-company-casual');
            const compSick = document.getElementById('hr-dash-company-sick');
            const compAnn = document.getElementById('hr-dash-company-annual');
            const compTotal = document.getElementById('hr-dash-company-total-days');
            const monthLabel = document.getElementById('hr-dash-leave-month-label');

            if (compCas) compCas.textContent = compLeaves.casual || 0;
            if (compSick) compSick.textContent = compLeaves.sick || 0;
            if (compAnn) compAnn.textContent = compLeaves.annual || 0;
            if (compTotal) compTotal.textContent = `${compLeaves.total_days || 0}d`;
            if (monthLabel && ov.current_month_name) monthLabel.textContent = ov.current_month_name;

            // 2b. Render Visual Charts, Operations Pulse & Proportion Bars
            renderHr7DayTrendChart(ov.attendance_trend_7d || [], activeStaffNum);
            renderHrOperationsPulse(ov.ops_pulse || {});
            renderHrWorkforceDonut(ov);
            renderHrFooterVisuals(ov);

            // 3. Render Dashboard Pending Queues (Unified Inbox)
            renderDashboardPendingQueue(ov.pending_leaves_list || []);
            renderDashboardPendingLoansQueue(ov.pending_loans_list || []);
            renderDashboardPendingClaimsQueue(ov.pending_claims_list || []);
            renderDashboardPendingPunchesQueue(ov.pending_punch_corrections_list || []);

            // 4. Render Today's On-Leave Staff
            renderDashboardOnLeaveRoster(ov.today_on_leave_staff || []);

            // 5. Render Active Company Notices Widget
            renderDashboardNoticesWidget(ov.active_notices || []);

            // 6. Render Department Attendance Breakdown
            HrState.lastDeptAttendanceStats = ov.department_attendance_stats || [];
            renderDashboardDeptAttendance(HrState.lastDeptAttendanceStats);
        }
    } catch (err) {
        console.error("Failed to fetch HR overview:", err);
    } finally {
        if (_hrOverviewInFlightMonth === month) {
            _hrOverviewInFlightMonth = null;
        }
        if (hrTabEl) hrTabEl.classList.remove('hr-initial-loading');
    }
}

// Start fetching HR Command Center data immediately on DOMContentLoaded (parallel with initApp master data)
document.addEventListener('DOMContentLoaded', () => {
    const hrTab = document.getElementById('tab-hr');
    if (hrTab && hrTab.classList.contains('active')) {
        fetchHrOverview();
    }
});

function getHrDashboardRoleFlags() {
    const currentUser = HrState.currentUser || AppState.currentUser || window.__INITIAL_USER__ || {};
    const roleLower = String(currentUser.role || '').toLowerCase();
    const deptLower = String(currentUser.department_name || '').toLowerCase();
    const isItAdmin = (roleLower === 'it_admin');
    const isAdmin = !isItAdmin && (
        roleLower === 'super_admin' ||
        roleLower === 'admin' ||
        roleLower === 'hr' ||
        deptLower.includes('hr') ||
        deptLower.includes('human resource') ||
        (!!currentUser.can_manage_hr && !['hod', 'deputy_hod'].includes(roleLower))
    );
    const isHodOnly = !isAdmin && !isItAdmin && (currentUser.is_hod === true || roleLower === 'hod' || roleLower === 'deputy_hod');
    return {
        currentUser,
        isAdmin,
        isHodOnly,
        currentUserId: currentUser.id || 0,
        userDeptId: currentUser.department_id || (AppState.currentUser ? AppState.currentUser.department_id : 0)
    };
}

function getHrLeaveTypeMeta(leaveType) {
    const key = String(leaveType || 'other').toLowerCase().trim();
    const map = {
        annual:      { label: '🏖️ Annual',       fullLabel: '🏖️ Annual Leave',       bg: 'rgba(59, 130, 246, 0.1)',  color: '#2563eb', border: 'rgba(59, 130, 246, 0.3)' },
        casual:      { label: '🌴 Casual',       fullLabel: '🌴 Casual Leave',       bg: 'rgba(16, 185, 129, 0.1)',  color: '#059669', border: 'rgba(16, 185, 129, 0.3)' },
        sick:        { label: '🩺 Sick',         fullLabel: '🩺 Sick Leave',         bg: 'rgba(245, 158, 11, 0.1)',  color: '#d97706', border: 'rgba(245, 158, 11, 0.3)' },
        short_leave: { label: '⏱️ Short Leave',        fullLabel: '⏱️ Short Leave',        bg: 'rgba(245, 158, 11, 0.12)', color: '#b45309', border: 'rgba(245, 158, 11, 0.35)' },
        half_day:    { label: '🌓 Half Day Leave',     fullLabel: '🌓 Half Day Leave',     bg: 'rgba(249, 115, 22, 0.12)', color: '#ea580c', border: 'rgba(249, 115, 22, 0.35)' },
        alt_off:     { label: '⭐ Alternate Day Off',  fullLabel: '⭐ Alternate Day Off',  bg: 'rgba(234, 179, 8, 0.14)',  color: '#a16207', border: 'rgba(234, 179, 8, 0.38)' },
        swapped_off: { label: '🔄 Swapped Weekly Off', fullLabel: '🔄 Swapped Weekly Off', bg: 'rgba(139, 92, 246, 0.12)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.35)' },
        unpaid:      { label: '🚫 Unpaid',       fullLabel: '🚫 Unpaid Leave',       bg: 'rgba(239, 68, 68, 0.1)',   color: '#dc2626', border: 'rgba(239, 68, 68, 0.3)' },
        other:       { label: '📝 Other',        fullLabel: '📝 Other Leave',        bg: 'rgba(107, 114, 128, 0.1)', color: '#6b7280', border: 'rgba(107, 114, 128, 0.3)' }
    };
    return map[key] || { label: `📝 ${key.replace(/_/g, ' ')}`, fullLabel: `${key.replace(/_/g, ' ').toUpperCase()}`, bg: 'rgba(107, 114, 128, 0.1)', color: '#6b7280', border: 'rgba(107, 114, 128, 0.3)' };
}

function formatLeaveDaysBadge(daysCount, leaveType) {
    const n = parseFloat(daysCount);
    if (leaveType === 'short_leave') return '0.25d';
    if (leaveType === 'half_day') return '0.5d';
    if (isNaN(n)) return '1d';
    return (Number.isInteger(n) ? String(n) : String(Number(n.toFixed(2)))) + 'd';
}

function switchHrInboxTab(tabKey) {
    const tabs = ['leaves', 'loans', 'claims', 'punches'];
    const paneMap = {
        leaves:  { elId: 'hr-dash-pending-list', href: 'leaves.php', label: 'View All Leaves →', cols: ['Employee', 'Leave Type', 'Date & Duration', 'Reason', 'Action'] },
        loans:   { elId: 'hr-dash-pending-loans-list', href: 'loans.php', label: 'View All Loans →', cols: ['Employee', 'Request Type', 'Amount & Plan', 'Reason', 'Action'] },
        claims:  { elId: 'hr-dash-pending-claims-list', href: 'claims.php', label: 'View All Claims →', cols: ['Employee', 'Category', 'Amount & Date', 'Details', 'Action'] },
        punches: { elId: 'hr-dash-pending-punches-list', href: 'punch_corrections.php', label: 'View All Corrections →', cols: ['Employee', 'Correction Type', 'Date & Time', 'Reason', 'Action'] }
    };

    tabs.forEach(t => {
        const btn = document.getElementById(`hr-inbox-tab-${t}`);
        const pane = document.getElementById(paneMap[t].elId);
        if (btn) btn.classList.toggle('active', t === tabKey);
        if (pane) pane.style.display = (t === tabKey) ? 'flex' : 'none';
    });

    const cfg = paneMap[tabKey];
    if (cfg && cfg.cols) {
        cfg.cols.forEach((colName, idx) => {
            const thEl = document.getElementById(`hr-inbox-th-${idx + 1}`);
            if (thEl) thEl.textContent = colName;
        });
    }

    const viewAllLink = document.getElementById('hr-inbox-view-all-link');
    if (viewAllLink && cfg) {
        viewAllLink.href = cfg.href;
        viewAllLink.textContent = cfg.label;
    }
}
window.switchHrInboxTab = switchHrInboxTab;

function renderDashboardPendingQueue(pendingList) {
    const container = document.getElementById('hr-dash-pending-list');
    if (!container) return;

    if (!pendingList || pendingList.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 22px 15px; color: var(--text-muted); background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                <span style="font-size: 20px;">✨</span>
                <div style="font-weight: 700; font-size: 13px; margin-top: 2px; color: var(--text-main);">No Pending Leave Requests</div>
                <div style="font-size: 11px; color: var(--text-muted);">All employee leave applications are currently processed.</div>
            </div>
        `;
        return;
    }

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();

    let html = '';
    pendingList.forEach(l => {
        const avatarInitial = l.employee_name ? l.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = l.avatar
            ? `<img src="${escapeHtml(l.avatar)}" style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(l.employee_name)}">`
            : `<div class="user-avatar" style="width: 34px; height: 34px; font-size: 13px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const isHodForDept = (isHodOnly && l.department_id && l.department_id == userDeptId && l.employee_id != currentUserId);

        let actionBtnHtml = '';
        if (isAdmin) {
            actionBtnHtml = `
                <div class="hr-inbox-actions">
                    <button type="button" class="hr-btn-approve" onclick="handleLeaveAction(${l.id}, 'approved')" title="Direct HR Approval (1-Click)">✓ Approve</button>
                    <button type="button" class="hr-btn-reject" onclick="handleLeaveAction(${l.id}, 'rejected')" title="Reject Leave">✕ Reject</button>
                </div>
            `;
        } else if (l.status === 'approved_by_hod') {
            actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #0284c7; font-weight: 700; white-space: nowrap;">Awaiting HR Approval</span>`;
        } else if (l.status === 'pending') {
            if (isHodForDept) {
                actionBtnHtml = `
                    <div class="hr-inbox-actions">
                        <button type="button" class="hr-btn-approve" onclick="handleLeaveAction(${l.id}, 'approved_by_hod')" title="Endorse Leave (Forward to HR)">✓ Endorse</button>
                        <button type="button" class="hr-btn-reject" onclick="handleLeaveAction(${l.id}, 'rejected')" title="Reject Leave">✕ Reject</button>
                    </div>
                `;
            } else {
                actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #f59e0b; font-weight: 700; white-space: nowrap;">In Review by HOD</span>`;
            }
        }

        const lvMeta = getHrLeaveTypeMeta(l.leave_type);
        const dateRangeTxt = `${escapeHtml(l.start_date)}${l.end_date !== l.start_date ? ' → ' + escapeHtml(l.end_date) : ''}`;
        const subMetaParts = [];
        if (l.leave_session) subMetaParts.push(`<span style="color: #d97706; font-weight: 600;">${escapeHtml(l.leave_session)}</span>`);
        if (l.reference_date) subMetaParts.push(`<span style="color: #7c3aed; font-weight: 600;">${l.leave_type === 'swapped_off' ? 'With ' : 'Against '}${escapeHtml(l.reference_date)}</span>`);
        html += `
            <div class="hr-inbox-row">
                <div class="hr-inbox-person">
                    ${avatarHtml}
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(l.employee_name)}</div>
                        <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(l.designation || 'Staff')} · ${escapeHtml(l.department_name || 'General')}</div>
                    </div>
                </div>

                <div class="hr-inbox-cell">
                    <span style="display: inline-block; font-size: 11.5px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: ${lvMeta.bg}; color: ${lvMeta.color}; border: 1px solid ${lvMeta.border};">${lvMeta.fullLabel}</span>
                    ${l.hod_name ? `<div style="font-size: 10.5px; color: #0284c7; margin-top: 3px; font-weight: 700;" title="Endorsed by ${escapeHtml(l.hod_name)}">✓ Endorsed by HOD</div>` : ''}
                </div>

                <div class="hr-inbox-cell">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main); font-variant-numeric: tabular-nums;">${dateRangeTxt}</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px; font-weight: 600;">${formatLeaveDaysBadge(l.days_count, l.leave_type)}${subMetaParts.length ? ' · ' + subMetaParts.join(' · ') : ''}</div>
                </div>

                <div class="hr-inbox-cell" style="font-size: 12px; color: var(--text-muted); line-height: 1.4; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(l.reason || '')}">
                    ${escapeHtml(l.reason || '—')}
                </div>

                <div class="hr-inbox-cell" style="display: flex; justify-content: flex-end;">
                    ${actionBtnHtml}
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

function renderDashboardPendingLoansQueue(loanList) {
    const container = document.getElementById('hr-dash-pending-loans-list');
    if (!container) return;

    if (!loanList || loanList.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 22px 15px; color: var(--text-muted); background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                <span style="font-size: 20px;">💳</span>
                <div style="font-weight: 700; font-size: 13px; margin-top: 2px; color: var(--text-main);">No Pending Loan Requests</div>
                <div style="font-size: 11px; color: var(--text-muted);">No advance salary or emergency aid requests awaiting review.</div>
            </div>
        `;
        return;
    }

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();

    let html = '';
    loanList.forEach(l => {
        const avatarInitial = l.employee_name ? l.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = l.avatar
            ? `<img src="${escapeHtml(l.avatar)}" style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(l.employee_name)}">`
            : `<div class="user-avatar" style="width: 34px; height: 34px; font-size: 13px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const typeTitle = l.request_type === 'advance_salary' ? '💵 Advance Salary' : (l.request_type === 'emergency_loan' ? '🚨 Emergency Loan' : '🩺 Medical Aid');
        const isHodForDept = (isHodOnly && l.department_id && l.department_id == userDeptId && l.employee_id != currentUserId);

        let actionBtnHtml = '';
        if (isAdmin) {
            actionBtnHtml = `
                <div class="hr-inbox-actions">
                    <button type="button" class="hr-btn-approve" onclick="handleLoanAction(${l.id}, 'approved')" title="Direct HR Approval (1-Click)">✓ Approve</button>
                    <button type="button" class="hr-btn-reject" onclick="handleLoanAction(${l.id}, 'rejected')" title="Reject Loan">✕ Reject</button>
                </div>
            `;
        } else if (l.status === 'approved_by_hod') {
            actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #0284c7; font-weight: 700;">Awaiting HR Approval</span>`;
        } else if (l.status === 'pending') {
            if (isHodForDept) {
                actionBtnHtml = `
                    <div class="hr-inbox-actions">
                        <button type="button" class="hr-btn-approve" onclick="handleLoanAction(${l.id}, 'approved_by_hod')" title="Endorse Loan (Forward to HR)">✓ Endorse</button>
                        <button type="button" class="hr-btn-reject" onclick="handleLoanAction(${l.id}, 'rejected')" title="Reject Loan">✕ Reject</button>
                    </div>
                `;
            } else {
                actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #f59e0b; font-weight: 700;">In Review by HOD</span>`;
            }
        }

        html += `
            <div class="hr-inbox-row">
                <div class="hr-inbox-person">
                    ${avatarHtml}
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(l.employee_name)}</div>
                        <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(l.designation || 'Staff')} · ${escapeHtml(l.department_name || 'General')}</div>
                    </div>
                </div>

                <div class="hr-inbox-cell">
                    <span style="display: inline-block; font-size: 11.5px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: rgba(139, 92, 246, 0.1); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.28);">${typeTitle}</span>
                    ${l.hod_name ? `<div style="font-size: 10.5px; color: #0284c7; margin-top: 3px; font-weight: 700;" title="Endorsed by ${escapeHtml(l.hod_name)}">✓ Endorsed by HOD</div>` : ''}
                </div>

                <div class="hr-inbox-cell">
                    <div style="font-size: 12.5px; font-weight: 800; color: #7c3aed; font-variant-numeric: tabular-nums;">PKR ${Math.round(parseFloat(l.amount || 0)).toLocaleString('en-US')}</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px; font-variant-numeric: tabular-nums;">${l.repayment_months} mo @ PKR ${Math.round(parseFloat(l.monthly_deduction || 0)).toLocaleString('en-US')}/mo</div>
                </div>

                <div class="hr-inbox-cell" style="font-size: 12px; color: var(--text-muted); line-height: 1.4; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(l.reason || '')}">
                    ${escapeHtml(l.reason || '—')}
                </div>

                <div class="hr-inbox-cell" style="display: flex; justify-content: flex-end;">
                    ${actionBtnHtml}
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

function renderDashboardPendingClaimsQueue(claimsList) {
    const container = document.getElementById('hr-dash-pending-claims-list');
    if (!container) return;

    if (!claimsList || claimsList.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 22px 15px; color: var(--text-muted); background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                <span style="font-size: 20px;">⛽</span>
                <div style="font-weight: 700; font-size: 13px; margin-top: 2px; color: var(--text-main);">No Pending Fuel / Food Claims</div>
                <div style="font-size: 11px; color: var(--text-muted);">All expense reimbursement claims are currently processed.</div>
            </div>
        `;
        return;
    }

    const { isAdmin, isHodOnly } = getHrDashboardRoleFlags();
    const canAct = isAdmin || isHodOnly;
    const typeLabels = {
        fuel: '⛽ Fuel',
        travel: '🚗 Travel',
        food_bills: '🍽️ Food Bills',
        mobile: '📱 Mobile',
        incentive: '🏆 Incentive',
        bonus: '🎁 Bonus',
        other: '🧾 Other'
    };

    let html = '';
    claimsList.forEach(c => {
        const avatarInitial = c.employee_name ? c.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = c.avatar
            ? `<img src="${escapeHtml(c.avatar)}" style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(c.employee_name)}">`
            : `<div class="user-avatar" style="width: 34px; height: 34px; font-size: 13px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const typeLabel = typeLabels[c.claim_type] || '🧾 Expense';
        const actionBtnHtml = canAct ? `
            <div class="hr-inbox-actions">
                <button type="button" class="hr-btn-approve" onclick="handleDashboardClaimAction(${c.id}, 'approved')" title="Approve Claim">✓ Approve</button>
                <button type="button" class="hr-btn-reject" onclick="handleDashboardClaimAction(${c.id}, 'rejected')" title="Reject Claim">✕ Reject</button>
            </div>
        ` : `<span class="hr-inbox-status-only" style="font-size: 11px; color: #f59e0b; font-weight: 700;">Pending Review</span>`;

        html += `
            <div class="hr-inbox-row">
                <div class="hr-inbox-person">
                    ${avatarHtml}
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(c.employee_name)}</div>
                        <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(c.designation || 'Staff')} · ${escapeHtml(c.department_name || 'General')}</div>
                    </div>
                </div>

                <div class="hr-inbox-cell">
                    <span style="display: inline-block; font-size: 11.5px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: rgba(16, 185, 129, 0.1); color: #059669; border: 1px solid rgba(16, 185, 129, 0.28);">${typeLabel}</span>
                </div>

                <div class="hr-inbox-cell">
                    <div style="font-size: 12.5px; font-weight: 800; color: #059669; font-variant-numeric: tabular-nums;">PKR ${Math.round(parseFloat(c.amount || 0)).toLocaleString('en-US')}</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px; font-variant-numeric: tabular-nums;">${escapeHtml(c.claim_date || '')}</div>
                </div>

                <div class="hr-inbox-cell" style="font-size: 12px; color: var(--text-muted); line-height: 1.4; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(c.reason || '')}">
                    ${escapeHtml(c.reason || '—')}
                </div>

                <div class="hr-inbox-cell" style="display: flex; justify-content: flex-end;">
                    ${actionBtnHtml}
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

async function handleDashboardClaimAction(claimId, status) {
    let notes = '';
    if (status === 'rejected') {
        const input = await showPromptDialog({
            title: "Reject Expense Claim",
            message: "Please enter a brief reason for rejecting this claim (optional):",
            placeholder: "e.g., Missing receipt...",
            confirmText: "Reject Claim",
            required: false,
            icon: "❌"
        });
        if (input === null) return;
        notes = input;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_claim_status',
                claim_id: claimId,
                status: status,
                admin_notes: notes
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || `Claim ${status}!`, "success");
            fetchHrOverview();
        } else {
            showToast(data.message || "Failed to update claim.", "error");
        }
    } catch (e) {
        showToast("Network error updating claim.", "error");
    }
}
window.handleDashboardClaimAction = handleDashboardClaimAction;

function renderHr7DayTrendChart(trendData, activeStaff) {
    const container = document.getElementById('hr-chart-7d-trend');
    const avgPill = document.getElementById('hr-chart-7d-avg-pill');
    if (!container) return;

    if (!trendData || trendData.length === 0) {
        container.innerHTML = '<div style="height: 100%; display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 12px;">No attendance trend data yet.</div>';
        return;
    }

    const activeDays = trendData.filter(d => (d.present || 0) > 0);
    const avgBase = activeDays.length > 0 ? activeDays : trendData;
    const avgPct = Math.round(avgBase.reduce((acc, d) => acc + (parseInt(d.attendance_pct) || 0), 0) / avgBase.length);
    if (avgPill) avgPill.textContent = `7d Avg: ${avgPct}%`;

    const maxStack = Math.max(10, ...trendData.map(d => (parseInt(d.on_time) || 0) + (parseInt(d.late) || 0) + (parseInt(d.on_leave) || 0)));
    const stepRaw = maxStack / 4;
    const niceStep = stepRaw <= 5 ? 5 : stepRaw <= 10 ? 10 : stepRaw <= 25 ? 25 : stepRaw <= 50 ? 50 : Math.ceil(stepRaw / 25) * 25;
    const yMax = niceStep * 4;

    const containerW = Math.max(420, Math.round(container.clientWidth || 620));
    const W = containerW;
    const H = 205;
    const padL = 36;
    const padR = 46;
    const padT = 24;
    const padB = 36;
    const plotW = W - padL - padR;
    const plotH = H - padT - padB;
    const slotW = plotW / trendData.length;
    const barW = Math.min(32, Math.max(18, Math.round(slotW * 0.38)));

    const roundedTopPath = (x, y, w, h, r) => {
        const rad = Math.min(r, w / 2, h);
        return `M${x.toFixed(1)},${(y + h).toFixed(1)} L${x.toFixed(1)},${(y + rad).toFixed(1)} Q${x.toFixed(1)},${y.toFixed(1)} ${(x + rad).toFixed(1)},${y.toFixed(1)} L${(x + w - rad).toFixed(1)},${y.toFixed(1)} Q${(x + w).toFixed(1)},${y.toFixed(1)} ${(x + w).toFixed(1)},${(y + rad).toFixed(1)} L${(x + w).toFixed(1)},${(y + h).toFixed(1)} Z`;
    };

    let gridHtml = '';
    const steps = 4;
    for (let i = 0; i <= steps; i++) {
        const yVal = niceStep * i;
        const yPos = padT + plotH - (plotH * (i / steps));
        gridHtml += `
            <line x1="${padL}" y1="${yPos.toFixed(1)}" x2="${W - padR}" y2="${yPos.toFixed(1)}"
                  stroke="${i === 0 ? 'rgba(148, 163, 184, 0.35)' : 'rgba(148, 163, 184, 0.16)'}"
                  stroke-width="${i === 0 ? '1.1' : '1'}"
                  stroke-dasharray="${i === 0 ? '0' : '3 3'}" />
            <text x="${padL - 9}" y="${(yPos + 3.5).toFixed(1)}" text-anchor="end"
                  fill="var(--text-dim, #94a3b8)" font-size="10.5" font-weight="600">${yVal}</text>
        `;
    }

    let clipDefs = '';
    let barsHtml = '';
    let sumPresent = 0;
    let activeCount = 0;

    trendData.forEach((d, idx) => {
        const cx = padL + slotW * idx + slotW / 2;
        const bx = cx - barW / 2;
        const onTime = parseInt(d.on_time) || 0;
        const late = parseInt(d.late) || 0;
        const onLeave = parseInt(d.on_leave) || 0;
        const present = parseInt(d.present) || 0;
        const totalStacked = onTime + late + onLeave;
        const pct = parseInt(d.attendance_pct) || 0;

        if (present > 0) {
            sumPresent += present;
            activeCount++;
        }

        const totalH = (totalStacked / yMax) * plotH;
        const hOnTime = (onTime / yMax) * plotH;
        const hLate = (late / yMax) * plotH;
        const hLeave = (onLeave / yMax) * plotH;

        const baseBottom = padT + plotH;
        const topY = baseBottom - totalH;
        const yOnTime = baseBottom - hOnTime;
        const yLate = yOnTime - hLate;
        const yLeave = yLate - hLeave;

        const clipId = `hr-bar-clip-${idx}`;
        if (totalH > 0) {
            clipDefs += `<clipPath id="${clipId}"><path d="${roundedTopPath(bx, topY, barW, totalH, 6)}" /></clipPath>`;
        }

        const isToday = d.day_label === 'Today';
        const tipPayload = encodeURIComponent(JSON.stringify({
            date: d.date,
            label: `${d.day_label}, ${d.short_date}`,
            onTime, late, onLeave, present, pct, activeStaff
        }));

        // Subtle 1.5px white divider between segments so stack reads as one sharp column
        const sepLate = (hOnTime > 0 && hLate > 0) ? `<line x1="${bx.toFixed(1)}" y1="${yOnTime.toFixed(1)}" x2="${(bx + barW).toFixed(1)}" y2="${yOnTime.toFixed(1)}" stroke="var(--bg-card, #ffffff)" stroke-width="1.6" />` : '';
        const sepLeave = ((hOnTime > 0 || hLate > 0) && hLeave > 0) ? `<line x1="${bx.toFixed(1)}" y1="${yLate.toFixed(1)}" x2="${(bx + barW).toFixed(1)}" y2="${yLate.toFixed(1)}" stroke="var(--bg-card, #ffffff)" stroke-width="1.6" />` : '';

        barsHtml += `
            <g class="hr-svg-bar-group"
               onclick="window.location.href='attendance.php'"
               onmouseenter="showHrTrendTooltip(event, '${tipPayload}')"
               onmousemove="showHrTrendTooltip(event, '${tipPayload}')"
               onmouseleave="hideHrTrendTooltip()">
                <rect class="hr-svg-bar-bg"
                      x="${(cx - slotW * 0.42).toFixed(1)}" y="${(padT - 4).toFixed(1)}"
                      width="${(slotW * 0.84).toFixed(1)}" height="${(plotH + 4).toFixed(1)}"
                      rx="8" fill="${isToday ? 'rgba(16, 185, 129, 0.055)' : 'transparent'}" />
                ${totalStacked === 0 ? `<rect x="${bx.toFixed(1)}" y="${(baseBottom - 3).toFixed(1)}" width="${barW.toFixed(1)}" height="3" rx="1.5" fill="rgba(148,163,184,0.28)" />` : `
                    <g clip-path="url(#${clipId})">
                        ${hOnTime > 0 ? `<rect x="${bx.toFixed(1)}" y="${yOnTime.toFixed(1)}" width="${barW.toFixed(1)}" height="${(hOnTime + 0.5).toFixed(1)}" fill="url(#hrGradOnTime)" />` : ''}
                        ${hLate > 0 ? `<rect x="${bx.toFixed(1)}" y="${yLate.toFixed(1)}" width="${barW.toFixed(1)}" height="${(hLate + 0.5).toFixed(1)}" fill="url(#hrGradLate)" />` : ''}
                        ${hLeave > 0 ? `<rect x="${bx.toFixed(1)}" y="${yLeave.toFixed(1)}" width="${barW.toFixed(1)}" height="${(hLeave + 0.5).toFixed(1)}" fill="url(#hrGradLeave)" />` : ''}
                        ${sepLate}
                        ${sepLeave}
                    </g>
                `}
                ${totalStacked > 0 ? `<text x="${cx.toFixed(1)}" y="${Math.max(14, topY - 7).toFixed(1)}" text-anchor="middle" fill="${isToday ? '#059669' : 'var(--text-main, #1e293b)'}" font-size="11" font-weight="800">${present}</text>` : ''}
                <text x="${cx.toFixed(1)}" y="${(H - 17).toFixed(1)}" text-anchor="middle" fill="${isToday ? '#059669' : 'var(--text-main, #334155)'}" font-size="11" font-weight="${isToday ? '800' : '700'}">${escapeHtml(d.day_label)}</text>
                <text x="${cx.toFixed(1)}" y="${(H - 4).toFixed(1)}" text-anchor="middle" fill="var(--text-dim, #94a3b8)" font-size="9.5" font-weight="600">${escapeHtml(d.short_date)}</text>
            </g>
        `;
    });

    const avgPresent = activeCount > 0 ? Math.round(sumPresent / activeCount) : 0;
    const avgY = padT + plotH - (avgPresent / yMax) * plotH;
    const avgLineHtml = avgPresent > 0 ? `
        <g style="pointer-events: none;">
            <line x1="${padL}" y1="${avgY.toFixed(1)}" x2="${W - padR}" y2="${avgY.toFixed(1)}"
                  stroke="#64748b" stroke-width="1.2" stroke-dasharray="4 4" opacity="0.5" />
            <rect x="${(W - padR + 4).toFixed(1)}" y="${(avgY - 8.5).toFixed(1)}" width="38" height="17" rx="5"
                  fill="var(--bg-card-elevated, #f1f5f9)" stroke="rgba(100, 116, 139, 0.25)" stroke-width="1" />
            <text x="${(W - padR + 23).toFixed(1)}" y="${(avgY + 3.2).toFixed(1)}" text-anchor="middle"
                  fill="var(--text-muted, #64748b)" font-size="9.5" font-weight="700">Avg ${avgPresent}</text>
        </g>
    ` : '';

    container.innerHTML = `
        <svg viewBox="0 0 ${W} ${H}" width="100%" height="${H}" style="overflow: visible; display: block;">
            <defs>
                <linearGradient id="hrGradOnTime" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#10b981" />
                    <stop offset="100%" stop-color="#059669" />
                </linearGradient>
                <linearGradient id="hrGradLate" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#fb7185" />
                    <stop offset="100%" stop-color="#f43f5e" />
                </linearGradient>
                <linearGradient id="hrGradLeave" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#60a5fa" />
                    <stop offset="100%" stop-color="#3b82f6" />
                </linearGradient>
                ${clipDefs}
            </defs>
            ${gridHtml}
            ${barsHtml}
            ${avgLineHtml}
        </svg>
    `;
}

function showHrTrendTooltip(evt, encodedPayload) {
    const tip = document.getElementById('hr-chart-7d-tooltip');
    const wrap = document.getElementById('hr-chart-7d-wrapper');
    if (!tip || !wrap) return;

    try {
        const d = JSON.parse(decodeURIComponent(encodedPayload));
        tip.innerHTML = `
            <div style="font-weight: 800; margin-bottom: 4px; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.12); padding-bottom: 3px;">${escapeHtml(d.label)} • ${d.pct}%</div>
            <div style="display: flex; justify-content: space-between; gap: 14px;"><span style="color: #34d399;">● On-Time</span><strong>${d.onTime}</strong></div>
            <div style="display: flex; justify-content: space-between; gap: 14px;"><span style="color: #f87171;">● Late</span><strong>${d.late}</strong></div>
            <div style="display: flex; justify-content: space-between; gap: 14px;"><span style="color: #60a5fa;">● On Leave</span><strong>${d.onLeave}</strong></div>
            <div style="display: flex; justify-content: space-between; gap: 14px; margin-top: 3px; padding-top: 3px; border-top: 1px solid rgba(255,255,255,0.12);"><span style="color: #cbd5e1;">Total Present</span><strong>${d.present} / ${d.activeStaff || 0}</strong></div>
        `;
        const rect = wrap.getBoundingClientRect();
        const x = Math.min(Math.max(70, evt.clientX - rect.left), rect.width - 70);
        const y = Math.max(55, evt.clientY - rect.top - 10);
        tip.style.left = `${x}px`;
        tip.style.top = `${y}px`;
        tip.style.opacity = '1';
    } catch (e) {}
}
window.showHrTrendTooltip = showHrTrendTooltip;

function hideHrTrendTooltip() {
    const tip = document.getElementById('hr-chart-7d-tooltip');
    if (tip) tip.style.opacity = '0';
}
window.hideHrTrendTooltip = hideHrTrendTooltip;

function renderHrOperationsPulse(ops) {
    const container = document.getElementById('hr-ops-pulse-list');
    if (!container) return;

    const items = [
        {
            href: 'newsroom.php',
            label: 'Newsroom Handovers',
            sub: 'Pending digital queue',
            count: parseInt(ops.newsroom_pending) || 0,
            iconBg: 'rgba(239, 68, 68, 0.12)',
            iconColor: '#dc2626',
            badgeBg: 'rgba(239, 68, 68, 0.12)',
            badgeColor: '#dc2626',
            svg: '<rect x="2" y="7" width="20" height="15" rx="2" ry="2"/><polyline points="17 2 12 7 7 2"/>'
        },
        {
            href: 'programming.php',
            label: 'Programming Handovers',
            sub: 'Pending show uploads',
            count: parseInt(ops.programming_pending) || 0,
            iconBg: 'rgba(245, 158, 11, 0.14)',
            iconColor: '#d97706',
            badgeBg: 'rgba(245, 158, 11, 0.14)',
            badgeColor: '#b45309',
            svg: '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>'
        },
        {
            href: 'fresh_programs.php',
            label: 'Fresh Programs',
            sub: 'Active in production',
            count: parseInt(ops.fresh_programs_active) || 0,
            iconBg: 'rgba(16, 185, 129, 0.12)',
            iconColor: '#059669',
            badgeBg: 'rgba(16, 185, 129, 0.12)',
            badgeColor: '#059669',
            svg: '<rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/>'
        },
        {
            href: 'tasks.php',
            label: 'Open Tasks',
            sub: 'Pending & in progress',
            count: parseInt(ops.open_tasks) || 0,
            iconBg: 'rgba(139, 92, 246, 0.12)',
            iconColor: '#7c3aed',
            badgeBg: 'rgba(139, 92, 246, 0.12)',
            badgeColor: '#7c3aed',
            svg: '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>'
        }
    ];

    container.innerHTML = items.map(item => {
        const badgeStyle = item.count > 0
            ? `background: ${item.badgeBg}; color: ${item.badgeColor};`
            : `background: rgba(148, 163, 184, 0.14); color: var(--text-muted);`;
        return `
            <a href="${item.href}" class="hr-ops-pulse-row">
                <div style="display: flex; align-items: center; gap: 11px; min-width: 0;">
                    <span class="hr-ops-pulse-icon" style="background: ${item.iconBg}; color: ${item.iconColor};">
                        <svg viewBox="0 0 24 24">${item.svg}</svg>
                    </span>
                    <div style="min-width: 0;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${item.label}</div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">${item.sub}</div>
                    </div>
                </div>
                <div style="display: inline-flex; align-items: center; gap: 8px; flex-shrink: 0;">
                    <span class="hr-ops-pulse-badge" style="${badgeStyle}">${item.count}</span>
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--text-muted); opacity: 0.65;"><polyline points="9 18 15 12 9 6"/></svg>
                </div>
            </a>
        `;
    }).join('');
}

function renderHrWorkforceDonut(ov) {
    const container = document.getElementById('hr-chart-workforce-donut');
    if (!container) return;

    const total = Math.max(1, parseInt(ov.active_staff) || 0);
    const present = parseInt(ov.today_present_count) || 0;
    const late = parseInt(ov.today_late_count) || 0;
    const onTime = (ov.today_on_time_count !== undefined) ? parseInt(ov.today_on_time_count) : Math.max(0, present - late);
    const onLeave = parseInt(ov.today_on_leave_count) || 0;
    const absent = (ov.today_absent_count !== undefined) ? parseInt(ov.today_absent_count) : Math.max(0, total - present - onLeave);
    const pct = Math.round((present / total) * 100);

    const r = 48;
    const C = 2 * Math.PI * r;
    const segments = [
        { val: onTime, color: '#10b981' },
        { val: late, color: '#ef4444' },
        { val: onLeave, color: '#3b82f6' },
        { val: absent, color: 'rgba(148, 163, 184, 0.25)' }
    ];

    let offset = 0;
    let circlesHtml = '';
    segments.forEach(seg => {
        if (seg.val <= 0) return;
        const len = (seg.val / total) * C;
        circlesHtml += `
            <circle cx="66" cy="66" r="${r}" fill="none" stroke="${seg.color}" stroke-width="15"
                stroke-dasharray="${len.toFixed(2)} ${(C - len).toFixed(2)}"
                stroke-dashoffset="${(-offset).toFixed(2)}"
                transform="rotate(-90 66 66)"
                style="transition: stroke-dasharray 0.5s ease;" />
        `;
        offset += len;
    });

    container.innerHTML = `
        <div style="position: relative; width: 132px; height: 132px; flex-shrink: 0;">
            <svg viewBox="0 0 132 132" width="132" height="132">
                <circle cx="66" cy="66" r="${r}" fill="none" stroke="rgba(148, 163, 184, 0.14)" stroke-width="15" />
                ${circlesHtml}
            </svg>
            <div style="position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; pointer-events: none;">
                <span style="font-size: 22px; font-weight: 800; color: var(--text-main); line-height: 1;">${pct}%</span>
                <span style="font-size: 10px; font-weight: 700; color: var(--text-muted); margin-top: 2px;">${present} / ${ov.active_staff || 0}</span>
            </div>
        </div>
        <div style="flex: 1; display: flex; flex-direction: column; gap: 3px; min-width: 0;">
            <a href="attendance.php" class="hr-donut-legend-row">
                <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #10b981;"></span> On-Time</span>
                <strong style="color: #10b981;">${onTime}</strong>
            </a>
            <a href="attendance.php?filter=late" class="hr-donut-legend-row">
                <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #ef4444;"></span> Late</span>
                <strong style="color: #ef4444;">${late}</strong>
            </a>
            <a href="leaves.php" class="hr-donut-legend-row">
                <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #3b82f6;"></span> On Leave</span>
                <strong style="color: #3b82f6;">${onLeave}</strong>
            </a>
            <a href="attendance.php?filter=absent" class="hr-donut-legend-row">
                <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #94a3b8;"></span> Absent / Pending</span>
                <strong style="color: var(--text-muted);">${absent}</strong>
            </a>
        </div>
    `;
}

function renderHrFooterVisuals(ov) {
    // 1. Segmented Leave Utilization Bar
    const leaveBar = document.getElementById('hr-leave-segmented-bar');
    if (leaveBar) {
        const comp = ov.company_leave_stats || {};
        const c = parseFloat(comp.casual) || 0;
        const s = parseFloat(comp.sick) || 0;
        const a = parseFloat(comp.annual) || 0;
        const sum = c + s + a;
        if (sum > 0) {
            leaveBar.innerHTML = `
                ${c > 0 ? `<div style="width: ${(c / sum) * 100}%; background: #10b981;" title="Casual: ${c}d"></div>` : ''}
                ${s > 0 ? `<div style="width: ${(s / sum) * 100}%; background: #f59e0b;" title="Sick: ${s}d"></div>` : ''}
                ${a > 0 ? `<div style="width: ${(a / sum) * 100}%; background: #3b82f6;" title="Annual: ${a}d"></div>` : ''}
            `;
        } else {
            leaveBar.innerHTML = `<div style="width: 100%; background: rgba(148, 163, 184, 0.16);"></div>`;
        }
    }

    // 2. Loans vs Fines Proportion Bar
    const finBar = document.getElementById('hr-finance-split-bar');
    if (finBar) {
        const loansBal = parseFloat(ov.active_loans_balance) || 0;
        const finesAmt = parseFloat(ov.month_fines_total) || 0;
        const sum = loansBal + finesAmt;
        if (sum > 0) {
            finBar.innerHTML = `
                ${loansBal > 0 ? `<div style="width: ${(loansBal / sum) * 100}%; background: #8b5cf6;" title="Active Loans: PKR ${Math.round(loansBal).toLocaleString('en-US')}"></div>` : ''}
                ${finesAmt > 0 ? `<div style="width: ${(finesAmt / sum) * 100}%; background: #ef4444;" title="Month Fines: PKR ${Math.round(finesAmt).toLocaleString('en-US')}"></div>` : ''}
            `;
        } else {
            finBar.innerHTML = `<div style="width: 100%; background: rgba(148, 163, 184, 0.16);"></div>`;
        }
    }
}

function renderDashboardOnLeaveRoster(onLeaveList) {
    const container = document.getElementById('hr-dash-onleave-list');
    const badge = document.getElementById('hr-dash-onleave-badge');
    if (!container) return;

    const count = (onLeaveList || []).length;
    if (badge) {
        badge.textContent = `${count} today`;
        badge.style.color = count > 0 ? '#3b82f6' : '#10b981';
    }

    if (!onLeaveList || count === 0) {
        container.innerHTML = `<span style="font-size: 11.5px; color: var(--text-muted);">🟢 Full team expected today</span>`;
        return;
    }

    let html = '';
    onLeaveList.forEach(m => {
        const avatarInitial = m.employee_name ? m.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = m.avatar
            ? `<img src="${escapeHtml(m.avatar)}" style="width: 20px; height: 20px; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(m.employee_name)}">`
            : `<span style="width: 20px; height: 20px; border-radius: 50%; background: #3b82f6; color: #fff; font-size: 9.5px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;">${escapeHtml(avatarInitial)}</span>`;

        html += `
            <span style="display: inline-flex; align-items: center; gap: 5px; padding: 3px 8px 3px 4px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: 20px; font-size: 11px; font-weight: 700; color: var(--text-main);" title="${escapeHtml(m.department_name || 'General')} • ${escapeHtml(m.leave_type)} until ${escapeHtml(m.end_date)}">
                ${avatarHtml}
                <span>${escapeHtml(m.employee_name)}</span>
            </span>
        `;
    });

    container.innerHTML = html;
}

function renderDashboardNoticesWidget(notices) {
    const container = document.getElementById('hr-dash-notices-list');
    if (!container) return;

    if (!notices || notices.length === 0) {
        container.innerHTML = `
            <div style="flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 14px 12px; text-align: center; background: rgba(148, 163, 184, 0.05); border: 1px dashed var(--border-color); border-radius: 10px;">
                <span style="width: 34px; height: 34px; border-radius: 50%; background: rgba(239, 68, 68, 0.09); color: #dc2626; display: inline-flex; align-items: center; justify-content: center;">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                </span>
                <div style="font-size: 12px; font-weight: 600; color: var(--text-muted);">No active announcements yet</div>
                <button type="button" class="btn btn-outline admin-only" style="font-size: 11px; padding: 4px 11px; font-weight: 700; border-radius: 7px;" onclick="openCreateNoticeModal()">+ Post Announcement</button>
            </div>
        `;
        return;
    }

    const priorityBadges = {
        urgent: { label: '🚨 Urgent', bg: 'rgba(239, 68, 68, 0.12)', color: '#ef4444' },
        holiday: { label: '🎉 Holiday', bg: 'rgba(16, 185, 129, 0.12)', color: '#10b981' },
        event: { label: '🏆 Event', bg: 'rgba(139, 92, 246, 0.12)', color: '#8b5cf6' },
        normal: { label: '📢 Notice', bg: 'rgba(59, 130, 246, 0.12)', color: '#3b82f6' }
    };

    let html = '';
    notices.forEach(n => {
        const badge = priorityBadges[n.priority] || priorityBadges.normal;
        html += `
            <div style="padding: 10px 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-sm); border-left: 3px solid ${badge.color};">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 3px;">
                    <span style="font-weight: 800; font-size: 12.5px; color: var(--text-main);">${escapeHtml(n.title)}</span>
                    <span style="font-size: 10.5px; font-weight: 700; color: ${badge.color}; background: ${badge.bg}; padding: 1px 6px; border-radius: 4px;">
                        ${badge.label}
                    </span>
                </div>
                <div style="font-size: 11.5px; color: var(--text-muted); line-height: 1.4;">
                    ${escapeHtml(n.message)}
                </div>
                ${n.attachment_path ? `
                <div style="margin-top: 5px;">
                    <a href="${escapeHtml(n.attachment_path)}" target="_blank" download="${escapeHtml(n.attachment_name || 'attachment')}" style="display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 700; color: var(--primary); text-decoration: none;">
                        <span>📎</span> ${escapeHtml(n.attachment_name || 'View Attachment')}
                    </a>
                </div>
                ` : ''}
                <div style="font-size: 10px; color: var(--text-dim); margin-top: 4px;">
                    Posted by ${escapeHtml(n.posted_by_name || 'Admin')} • ${escapeHtml(n.created_at?.slice(0, 10) || '')}
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

let _hrDeptChartMode = 'active';
function setHrDeptChartMode(mode) {
    _hrDeptChartMode = mode === 'all' ? 'all' : 'active';
    const btnActive = document.getElementById('hr-dept-mode-active');
    const btnAll = document.getElementById('hr-dept-mode-all');
    if (btnActive) btnActive.classList.toggle('active', _hrDeptChartMode === 'active');
    if (btnAll) btnAll.classList.toggle('active', _hrDeptChartMode === 'all');
    renderDashboardDeptAttendance(HrState.lastDeptAttendanceStats || []);
}
window.setHrDeptChartMode = setHrDeptChartMode;

function renderDashboardDeptAttendance(deptList) {
    const container = document.getElementById('hr-dash-dept-attendance-list');
    if (!container) return;

    if (!deptList || deptList.length === 0) {
        container.innerHTML = '<div style="font-size: 12px; color: var(--text-muted); padding: 12px; text-align: center;">No department attendance records available.</div>';
        return;
    }

    let listToShow = deptList;
    if (_hrDeptChartMode === 'active') {
        const activeOnly = deptList.filter(d => (parseInt(d.present_staff) || 0) > 0);
        // If early morning and nobody has checked in yet, show top 8 largest departments so chart isn't empty
        listToShow = activeOnly.length > 0 ? activeOnly : deptList.slice(0, 8);
    }

    let html = '';
    listToShow.forEach(d => {
        const total = parseInt(d.total_staff) || 0;
        const present = parseInt(d.present_staff) || 0;
        const pct = total > 0 ? Math.round((present / total) * 100) : 0;
        const color = pct >= 75 ? '#059669' : (pct >= 40 ? '#d97706' : (pct > 0 ? '#dc2626' : '#94a3b8'));
        const barBg = pct >= 75
            ? 'linear-gradient(90deg, #10b981, #34d399)'
            : (pct >= 40
                ? 'linear-gradient(90deg, #f59e0b, #fbbf24)'
                : (pct > 0 ? 'linear-gradient(90deg, #ef4444, #fb7185)' : '#cbd5e1'));

        const deptIdVal = parseInt(d.department_id) || 0;
        const clickHref = deptIdVal > 0 ? `attendance.php?dept_id=${deptIdVal}` : 'attendance.php';
        html += `
            <div class="hr-dept-row" onclick="window.location.href='${clickHref}'" title="Click to inspect ${escapeHtml(d.department_name)} live roster">
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 11.5px; font-weight: 700; margin-bottom: 5px; gap: 8px;">
                    <span style="color: var(--text-main); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(d.department_name)}</span>
                    <span style="color: ${color}; white-space: nowrap; font-variant-numeric: tabular-nums;">${present}/${total} <span style="opacity: 0.85;">(${pct}%)</span></span>
                </div>
                <div style="width: 100%; height: 7px; background: rgba(148, 163, 184, 0.16); border-radius: 6px; overflow: hidden;">
                    <div style="width: ${Math.max(pct > 0 ? 4 : 0, pct)}%; height: 100%; background: ${barBg}; border-radius: 6px; transition: width 0.4s ease;"></div>
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

async function populateHrEmployeeDropdowns() {
    if (!AppState.employees || AppState.employees.length === 0) {
        try {
            const res = await fetch('api/employees.php?action=list');
            const data = await res.json();
            if (data && data.success && data.employees) {
                AppState.employees = data.employees;
                AppState.departments = data.departments || [];
                AppState.teams = data.teams || [];
            }
        } catch (e) {
            console.error("Error fetching employees for dropdowns:", e);
        }
    }

    const employees = AppState.employees || [];

    // Filter dropdown in Leaves table
    const leaveFilter = document.getElementById('hr-leave-emp-filter');
    if (leaveFilter) {
        const currentVal = leaveFilter.value;
        leaveFilter.innerHTML = '<option value="">All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            leaveFilter.appendChild(opt);
        });
        leaveFilter.value = currentVal;
    }

    // Filter dropdown in Loans table
    const loanFilter = document.getElementById('hr-loan-emp-filter');
    if (loanFilter) {
        const currentVal = loanFilter.value;
        loanFilter.innerHTML = '<option value="">All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            loanFilter.appendChild(opt);
        });
        loanFilter.value = currentVal;
    }

    // Modal employee picker for Leaves (searchable combobox)
    const modalLeaveEmpInput = document.getElementById('hr-leave-form-emp-id');
    if (modalLeaveEmpInput) {
        if (modalLeaveEmpInput.tagName === 'SELECT') {
            const currentVal = modalLeaveEmpInput.value;
            modalLeaveEmpInput.innerHTML = '';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
                if (currentVal ? emp.id == currentVal : (AppState.currentUser && emp.id == AppState.currentUser.id)) {
                    opt.selected = true;
                }
                modalLeaveEmpInput.appendChild(opt);
            });
        } else {
            const defaultEmpId = modalLeaveEmpInput.value || (AppState.currentUser ? AppState.currentUser.id : (employees[0]?.id || ''));
            if (defaultEmpId) {
                selectHrLeaveEmployee(defaultEmpId, false);
            }
            renderHrLeaveEmpDropdownList('');
        }
    }

    // Modal employee picker for Loans (searchable combobox)
    const modalLoanEmpInput = document.getElementById('hr-loan-form-emp-id');
    if (modalLoanEmpInput) {
        if (modalLoanEmpInput.tagName === 'SELECT') {
            const currentVal = modalLoanEmpInput.value;
            modalLoanEmpInput.innerHTML = '';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
                if (currentVal ? emp.id == currentVal : (AppState.currentUser && emp.id == AppState.currentUser.id)) {
                    opt.selected = true;
                }
                modalLoanEmpInput.appendChild(opt);
            });
        } else {
            const defaultEmpId = modalLoanEmpInput.value || (AppState.currentUser ? AppState.currentUser.id : (employees[0]?.id || ''));
            if (defaultEmpId) {
                selectHrLoanEmployee(defaultEmpId, false);
            }
            renderHrLoanEmpDropdownList('');
        }
    }

    // Target department select for Notices
    const noticeDeptSelect = document.getElementById('hr-notice-target-dept');
    if (noticeDeptSelect && AppState.departments) {
        noticeDeptSelect.innerHTML = '<option value="">🏢 All Departments</option>';
        AppState.departments.forEach(dept => {
            const opt = document.createElement('option');
            opt.value = dept.id;
            opt.textContent = dept.name;
            noticeDeptSelect.appendChild(opt);
        });
    }

    // Filter dropdown in Fines table
    const finesFilter = document.getElementById('hr-fines-emp-filter');
    if (finesFilter) {
        const currentVal = finesFilter.value;
        finesFilter.innerHTML = '<option value="">All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            finesFilter.appendChild(opt);
        });
        finesFilter.value = currentVal;
    }

    // Modal employee picker for Fines (searchable combobox)
    const modalFineEmpInput = document.getElementById('hr-fine-form-emp-id');
    if (modalFineEmpInput) {
        if (modalFineEmpInput.tagName === 'SELECT') {
            const currentVal = modalFineEmpInput.value;
            modalFineEmpInput.innerHTML = '';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
                if (currentVal ? emp.id == currentVal : (AppState.currentUser && emp.id == AppState.currentUser.id)) {
                    opt.selected = true;
                }
                modalFineEmpInput.appendChild(opt);
            });
        } else {
            const defaultEmpId = modalFineEmpInput.value || (employees[0]?.id || '');
            if (defaultEmpId) selectHrFineEmployee(defaultEmpId, false);
            renderHrFineEmpDropdownList('');
        }
    }

    // Filter dropdown in Show Cause table
    const scFilter = document.getElementById('hr-sc-emp-filter');
    if (scFilter) {
        const currentVal = scFilter.value;
        scFilter.innerHTML = '<option value="">All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            scFilter.appendChild(opt);
        });
        scFilter.value = currentVal;
    }

    // Modal employee picker for Show Cause (searchable combobox)
    const modalScEmpInput = document.getElementById('hr-sc-form-emp-id');
    if (modalScEmpInput) {
        if (modalScEmpInput.tagName === 'SELECT') {
            const currentVal = modalScEmpInput.value;
            modalScEmpInput.innerHTML = '';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
                if (currentVal ? emp.id == currentVal : (AppState.currentUser && emp.id == AppState.currentUser.id)) {
                    opt.selected = true;
                }
                modalScEmpInput.appendChild(opt);
            });
        } else {
            const defaultEmpId = modalScEmpInput.value || (employees[0]?.id || '');
            if (defaultEmpId) selectHrScEmployee(defaultEmpId, false);
            renderHrScEmpDropdownList('');
        }
    }

    // Filter dropdown in Claims table
    const claimsFilter = document.getElementById('hr-claims-emp-filter');
    if (claimsFilter) {
        const currentVal = claimsFilter.value;
        claimsFilter.innerHTML = '<option value="">All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            claimsFilter.appendChild(opt);
        });
        claimsFilter.value = currentVal;
    }

    // Modal employee picker for Claims (searchable combobox)
    const modalClaimEmpInput = document.getElementById('hr-claim-form-emp-id');
    if (modalClaimEmpInput) {
        if (modalClaimEmpInput.tagName === 'SELECT') {
            const currentVal = modalClaimEmpInput.value;
            modalClaimEmpInput.innerHTML = '';
            employees.forEach(emp => {
                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
                if (currentVal ? emp.id == currentVal : (AppState.currentUser && emp.id == AppState.currentUser.id)) {
                    opt.selected = true;
                }
                modalClaimEmpInput.appendChild(opt);
            });
        } else {
            const defaultEmpId = modalClaimEmpInput.value || (AppState.currentUser ? AppState.currentUser.id : (employees[0]?.id || ''));
            if (defaultEmpId) selectHrClaimEmployee(defaultEmpId, false);
            renderHrClaimEmpDropdownList('');
        }
    }

    // Filter dropdown in Punch Corrections table
    const punchEmpFilter = document.getElementById('hr-punch-emp-filter');
    if (punchEmpFilter) {
        const currentVal = punchEmpFilter.value;
        punchEmpFilter.innerHTML = '<option value="">👤 All Employees</option>';
        employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'})`;
            punchEmpFilter.appendChild(opt);
        });
        punchEmpFilter.value = currentVal;
    }

    // Modal employee picker for Punch Corrections (searchable combobox)
    const modalPunchEmpInput = document.getElementById('hr-punch-form-emp-id');
    if (modalPunchEmpInput) {
        const defaultEmpId = modalPunchEmpInput.value || (AppState.currentUser ? AppState.currentUser.id : (employees[0]?.id || ''));
        if (defaultEmpId && typeof selectHrPunchEmployee === 'function') {
            selectHrPunchEmployee(defaultEmpId, false, false);
        }
        if (typeof renderHrPunchEmpDropdownList === 'function') {
            renderHrPunchEmpDropdownList('');
        }
    }

    // Populate Department filters across all HR subtabs
    const deptDropdownIds = [
        'hr-leave-dept-filter',
        'hr-punch-dept-filter',
        'hr-loan-dept-filter',
        'hr-claims-dept-filter',
        'hr-notice-dept-filter',
        'hr-sc-dept-filter',
        'hr-fines-dept-filter'
    ];
    deptDropdownIds.forEach(id => {
        const el = document.getElementById(id);
        if (el && AppState.departments) {
            const currentVal = el.value;
            el.innerHTML = '<option value="">🏢 All Departments</option>';
            AppState.departments.forEach(dept => {
                const opt = document.createElement('option');
                opt.value = dept.name;
                opt.textContent = `🏢 ${dept.name}`;
                el.appendChild(opt);
            });
            if (currentVal) el.value = currentVal;
        }
    });
}

// ================= 1. LEAVE MANAGEMENT =================

async function loadHrLeaves() {
    const tbody = document.getElementById('hr-leaves-table-body');
    if (!tbody) return;
    populateHrEmployeeDropdowns();

    const statusFilter = document.getElementById('hr-leave-status-filter')?.value || 'all';
    const typeFilter = document.getElementById('hr-leave-type-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-leave-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-leave-date-from')?.value || '';
    const dateTo = document.getElementById('hr-leave-date-to')?.value || '';

    let url = `api/hr.php?action=get_leaves&status=${encodeURIComponent(statusFilter)}&leave_type=${encodeURIComponent(typeFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;
    if (dateFrom) url += `&date_from=${encodeURIComponent(dateFrom)}`;
    if (dateTo) url += `&date_to=${encodeURIComponent(dateTo)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (data.success) {
            HrState.leaves = data.leaves || [];
            HrState.currentUser = data.current_user || {};

            // Adjust dropdown filter labels based on role
            const u = HrState.currentUser || AppState.currentUser || {};
            const isHodUser = (u.is_hod === true || u.role === 'hod' || (u.designation && (u.designation.includes('HOD') || u.designation.includes('Director'))));
            const isAdminUser = !isHodUser && !!(u.can_manage_hr || u.role === 'admin' || u.role === 'super_admin' || u.role === 'hr');
            const statusSelect = document.getElementById('hr-leave-status-filter');
            if (statusSelect) {
                const pendingOpt = statusSelect.querySelector('option[value="pending"]');
                const hodOpt = statusSelect.querySelector('option[value="approved_by_hod"]');
                if (pendingOpt) {
                    pendingOpt.textContent = isHodUser ? '⏳ Pending' : '⏳ Pending HOD';
                }
                if (hodOpt) {
                    hodOpt.textContent = isHodUser ? '🟡 Sent to HR' : '🟡 Approved by HOD';
                }
            }

            applyLeavesClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading leaves')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading leave records.</td></tr>`;
    }
}

function clearLeaveDates() {
    if (document.getElementById('hr-leave-date-from')) document.getElementById('hr-leave-date-from').value = '';
    if (document.getElementById('hr-leave-date-to')) document.getElementById('hr-leave-date-to').value = '';
    const clearBtn = document.getElementById('hr-leave-date-clear-btn');
    if (clearBtn) clearBtn.style.display = 'none';
    loadHrLeaves();
}

function applyLeavesClientFilters() {
    const search = (document.getElementById('hr-leave-search')?.value || '').toLowerCase().trim();
    const dept = (document.getElementById('hr-leave-dept-filter')?.value || '').toLowerCase().trim();
    const status = document.getElementById('hr-leave-status-filter')?.value || 'all';
    const type = document.getElementById('hr-leave-type-filter')?.value || 'all';
    const empId = document.getElementById('hr-leave-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-leave-date-from')?.value || '';
    const dateTo = document.getElementById('hr-leave-date-to')?.value || '';

    // Show/hide date clear button
    const clearDateBtn = document.getElementById('hr-leave-date-clear-btn');
    if (clearDateBtn) {
        clearDateBtn.style.display = (dateFrom || dateTo) ? 'inline-block' : 'none';
    }

    // Show/hide reset button
    const resetBtn = document.getElementById('hr-leave-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || (status !== 'all' && status !== '') || type !== 'all' || dateFrom || dateTo);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.leaves || [];

    if (dept) {
        list = list.filter(l => {
            const dName = (l.department_name || '').toLowerCase();
            return dName === dept || (l.department_id && String(l.department_id) === dept);
        });
    }

    if (dateFrom) {
        list = list.filter(l => (l.end_date >= dateFrom || l.start_date >= dateFrom));
    }

    if (dateTo) {
        list = list.filter(l => (l.start_date <= dateTo || l.end_date <= dateTo));
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(l => {
            const empCode = (l.emp_code || '').toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            return (l.employee_name && l.employee_name.toLowerCase().includes(search)) ||
                   (empCode && empCode.includes(search)) ||
                   (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                   (l.leave_type && l.leave_type.toLowerCase().includes(search)) ||
                   (l.reason && l.reason.toLowerCase().includes(search)) ||
                   (l.department_name && l.department_name.toLowerCase().includes(search)) ||
                   (l.status && l.status.toLowerCase().includes(search));
        });
    }

    renderLeavesTable(list, true);
}

function resetLeavesFilters() {
    if (document.getElementById('hr-leave-search')) document.getElementById('hr-leave-search').value = '';
    if (document.getElementById('hr-leave-dept-filter')) document.getElementById('hr-leave-dept-filter').value = '';
    if (document.getElementById('hr-leave-status-filter')) document.getElementById('hr-leave-status-filter').value = 'all';
    if (document.getElementById('hr-leave-type-filter')) document.getElementById('hr-leave-type-filter').value = 'all';
    if (document.getElementById('hr-leave-emp-filter')) document.getElementById('hr-leave-emp-filter').value = '';
    if (document.getElementById('hr-leave-date-from')) document.getElementById('hr-leave-date-from').value = '';
    if (document.getElementById('hr-leave-date-to')) document.getElementById('hr-leave-date-to').value = '';
    const clearBtn = document.getElementById('hr-leave-date-clear-btn');
    if (clearBtn) clearBtn.style.display = 'none';
    loadHrLeaves();
}

function renderLeavesTable(leaves, resetPage = false) {
    const tbody = document.getElementById('hr-leaves-table-body');
    const countLabel = document.getElementById('hr-leaves-count-label');
    if (!tbody) return;

    HrState.leavesFiltered = leaves || [];
    if (resetPage) {
        HrState.leavesPage = 1;
    }

    if (countLabel) {
        countLabel.textContent = `Showing ${leaves ? leaves.length : 0} request(s)`;
    }

    if (!leaves || leaves.length === 0) {
        renderGenericHrPagination({
            containerId: 'hr-leaves-pagination',
            totalItems: 0,
            currentPage: 1,
            pageSize: HrState.leavesPageSize || 15,
            onPageChange: 'changeLeavesPage',
            onPageSizeChange: 'changeLeavesPageSize'
        });
        tbody.innerHTML = `
            <tr>
                <td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                    <div style="font-size: 32px; margin-bottom: 8px;">🌴</div>
                    <div style="font-weight: 700; font-size: 14px;">No leave applications found</div>
                    <div style="font-size: 12px; margin-top: 4px;">Click "+ Apply for Leave" above to submit a new request.</div>
                </td>
            </tr>
        `;
        return;
    }

    const pageSize = HrState.leavesPageSize || 15;
    const totalPages = Math.max(1, Math.ceil(leaves.length / pageSize));
    if (HrState.leavesPage > totalPages) HrState.leavesPage = totalPages;
    if (HrState.leavesPage < 1) HrState.leavesPage = 1;

    const startIdx = (HrState.leavesPage - 1) * pageSize;
    const pagedLeaves = leaves.slice(startIdx, startIdx + pageSize);

    renderGenericHrPagination({
        containerId: 'hr-leaves-pagination',
        totalItems: leaves.length,
        currentPage: HrState.leavesPage,
        pageSize: pageSize,
        onPageChange: 'changeLeavesPage',
        onPageSizeChange: 'changeLeavesPageSize'
    });

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();

    const statusBadges = {
        pending: { label: isHodOnly ? '⏳ Pending' : '⏳ Pending HOD', bg: 'rgba(245, 158, 11, 0.12)', color: '#f59e0b', border: 'rgba(245, 158, 11, 0.35)' },
        approved_by_hod: { label: isHodOnly ? '🟡 Sent to HR' : '🟡 Awaiting HR', bg: 'rgba(14, 165, 233, 0.12)', color: '#0284c7', border: 'rgba(14, 165, 233, 0.35)' },
        approved: { label: isHodOnly ? '✅ Approved' : '✅ Approved by HR', bg: 'rgba(16, 185, 129, 0.12)', color: '#10b981', border: 'rgba(16, 185, 129, 0.35)' },
        rejected: { label: '❌ Rejected', bg: 'rgba(239, 68, 68, 0.12)', color: '#ef4444', border: 'rgba(239, 68, 68, 0.35)' },
        cancelled: { label: '🚫 Cancelled', bg: 'rgba(107, 114, 128, 0.12)', color: '#6b7280', border: 'rgba(107, 114, 128, 0.35)' }
    };

    let html = '';
    pagedLeaves.forEach(l => {
        const typeBadge = getHrLeaveTypeMeta(l.leave_type);
        const statBadge = statusBadges[l.status] || statusBadges.pending;

        const avatarInitial = l.employee_name ? l.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = l.employee_avatar
            ? `<img src="${escapeHtml(l.employee_avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(l.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:28px;height:28px;font-size:12px;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 12px;">${escapeHtml(avatarInitial)}</div>`;

        const isDeptStaff = (l.department_id && l.department_id == userDeptId);

        let actionHtml = '';
        if (isAdmin) {
            if (l.status === 'approved_by_hod') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'approved')" title="Grant Final HR Approval">✓ HR</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'rejected')" title="Reject Leave">✕ Reject</button>
                    </div>
                `;
            } else if (l.status === 'pending') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'approved')" title="Direct HR Approval (1-Click)">✓ HR</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'rejected')" title="Reject Leave">✕ Reject</button>
                    </div>
                `;
            } else {
                actionHtml = `
                    <div style="display: inline-flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; white-space: nowrap;" onclick="handleLeaveAction(${l.id}, '${l.status === 'approved' ? 'rejected' : 'approved'}')" title="Toggle Approval">
                            Toggle
                        </button>
                        <button type="button" class="btn-icon-del" style="padding: 3px 6px; white-space: nowrap;" onclick="handleDeleteLeave(${l.id})" title="Delete record">🗑️</button>
                    </div>
                `;
            }
        } else if (isHodOnly && isDeptStaff && l.employee_id != currentUserId) {
            if (l.status === 'pending') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'approved_by_hod')" title="Approve Leave (Forward to HR)">✓ Approve</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLeaveAction(${l.id}, 'rejected')" title="Reject Leave">✕ Reject</button>
                    </div>
                `;
            } else if (l.status === 'approved_by_hod') {
                actionHtml = `<span style="color: #0284c7; font-size: 11px; font-weight: 700; white-space: nowrap;">✓ Awaiting HR Approval</span>`;
            } else if (l.status === 'approved') {
                actionHtml = `<span style="color: #10b981; font-size: 11px; font-weight: 700; white-space: nowrap;">✅ Final Approved</span>`;
            } else {
                actionHtml = `<span style="color: var(--text-muted); font-size: 11px; white-space: nowrap;">Completed</span>`;
            }
        } else if (l.employee_id == currentUserId && (l.status === 'pending' || l.status === 'approved_by_hod')) {
            actionHtml = `
                <button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; color: #ef4444; border-color: #ef4444; white-space: nowrap;" onclick="handleDeleteLeave(${l.id})" title="Cancel Application">
                    Cancel
                </button>
            `;
        } else {
            actionHtml = `<span style="color: var(--text-muted); font-size: 11px; white-space: nowrap;">Completed</span>`;
        }

        let hodLeaveInfoHtml = '';
        if (l.hod_name && ['approved_by_hod', 'approved', 'rejected'].includes(l.status)) {
            hodLeaveInfoHtml = `<div style="font-size: 10.5px; color: #0284c7; margin-top: 3px; font-weight: 600;" title="Endorsed by ${escapeHtml(l.hod_name)}">✓ Endorsed by HOD</div>`;
        }

        html += `
            <tr>
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main);">${escapeHtml(l.employee_name)}</div>
                            <div style="font-size: 11.5px; color: var(--text-muted);">${escapeHtml(l.employee_designation || 'Staff')} • ${escapeHtml(l.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 12px; font-size: 11.5px; font-weight: 700; white-space: nowrap; background: ${typeBadge.bg}; color: ${typeBadge.color}; border: 1px solid ${typeBadge.border};">
                        ${typeBadge.label}
                    </span>
                </td>
                <td>
                    <div style="font-weight: 600; font-size: 12.5px; white-space: nowrap;">${escapeHtml(l.start_date)} ${l.end_date !== l.start_date ? 'to ' + escapeHtml(l.end_date) : ''}</div>
                    ${l.leave_session ? `<div style="font-size: 11px; color: #d97706; font-weight: 600; margin-top: 2px;">🕒 ${escapeHtml(l.leave_session)}</div>` : ''}
                    ${l.reference_date ? `<div style="font-size: 11px; color: #7c3aed; font-weight: 600; margin-top: 2px;">${l.leave_type === 'swapped_off' ? '🔄 With:' : '⭐ Against:'} ${escapeHtml(l.reference_date)}</div>` : ''}
                </td>
                <td style="text-align: center; font-weight: 700; font-size: 13px;">
                    ${formatLeaveDaysBadge(l.days_count, l.leave_type)}
                </td>
                <td>
                    <div style="font-size: 12.5px; color: var(--text-main);">${escapeHtml(l.reason)}</div>
                    ${hodLeaveInfoHtml}
                    ${l.admin_notes ? `<div style="font-size: 11px; color: #6366f1; margin-top: 2px;"><b>HR note:</b> ${escapeHtml(l.admin_notes)}</div>` : ''}
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; gap: 4px; padding: 4px 10px; border-radius: 12px; font-size: 11.5px; font-weight: 700; white-space: nowrap; background: ${statBadge.bg}; color: ${statBadge.color}; border: 1px solid ${statBadge.border};" title="${l.status === 'approved_by_hod' ? 'Endorsed by HOD (' + (l.hod_name || 'HOD') + ') - Pending HR Final Approval' : ''}">
                        ${statBadge.label}
                    </span>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    ${actionHtml}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

window.changeLeavesPage = function(page) {
    HrState.leavesPage = page;
    renderLeavesTable(HrState.leavesFiltered || HrState.leaves, false);
};

window.changeLeavesPageSize = function(size) {
    HrState.leavesPageSize = size;
    HrState.leavesPage = 1;
    renderLeavesTable(HrState.leavesFiltered || HrState.leaves, false);
};

// Searchable Employee Picker for Apply Leave Modal
function renderHrLeaveEmpDropdownList(searchQuery = '') {
    const listEl = document.getElementById('hr-leave-emp-dropdown-list');
    if (!listEl) return;

    const employees = AppState.employees || [];
    const selectedId = String(document.getElementById('hr-leave-form-emp-id')?.value || '');
    const q = String(searchQuery || '').toLowerCase().trim();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');

    const matches = employees.filter(emp => {
        if (!q) return true;
        const name = (emp.name || '').toLowerCase();
        const code = (emp.emp_code || '').toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const desig = (emp.designation || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        return name.includes(q) || code.includes(q) || (cleanQ && cleanCode.includes(cleanQ)) || desig.includes(q) || dept.includes(q);
    });

    if (matches.length === 0) {
        listEl.innerHTML = `<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employees found</div>`;
        return;
    }

    listEl.innerHTML = '';
    matches.slice(0, 80).forEach(emp => {
        const isSelected = String(emp.id) === selectedId;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = 'display: flex; align-items: center; gap: 9px; padding: 7px 10px; border-radius: 7px; cursor: pointer; font-size: 12.5px;';

        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">`
            : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 11px; flex-shrink: 0;">${escapeHtml(initial)}</div>`;
        const codeChip = emp.emp_code ? `<span style="font-size: 10px; font-weight: 700; color: var(--primary); background: rgba(16, 185, 129, 0.1); padding: 1px 5px; border-radius: 4px; margin-left: 4px;">${escapeHtml(emp.emp_code)}</span>` : '';

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}${codeChip}</div>
                <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-weight: 800; font-size: 13px;">✓</span>' : ''}
        `;
        item.onclick = () => selectHrLeaveEmployee(emp.id, true);
        listEl.appendChild(item);
    });
}

function selectHrLeaveEmployee(empId, closeMenu = true) {
    const hiddenInput = document.getElementById('hr-leave-form-emp-id');
    const selectedLabel = document.getElementById('hr-leave-emp-selected-name');
    const avatarEl = document.getElementById('hr-leave-emp-avatar');
    const menu = document.getElementById('hr-leave-emp-dropdown-menu');

    const employees = AppState.employees || [];
    const emp = employees.find(e => String(e.id) === String(empId)) || null;

    if (hiddenInput) hiddenInput.value = emp ? emp.id : (empId || '');
    if (selectedLabel) {
        if (emp) {
            selectedLabel.textContent = `${emp.name}${emp.designation ? ' — ' + emp.designation : ''}`;
        } else {
            selectedLabel.textContent = 'Select employee...';
        }
    }
    if (avatarEl) {
        if (emp && emp.avatar) {
            avatarEl.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}">`;
        } else if (emp && emp.name) {
            avatarEl.textContent = emp.name.charAt(0).toUpperCase();
        } else {
            avatarEl.textContent = '👤';
        }
    }
    if (closeMenu && menu) {
        menu.style.display = 'none';
    }
}

function toggleHrLeaveEmpDropdown() {
    const menu = document.getElementById('hr-leave-emp-dropdown-menu');
    const input = document.getElementById('hr-leave-emp-search-input');
    if (!menu) return;

    const isOpen = menu.style.display === 'block';
    if (isOpen) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            renderHrLeaveEmpDropdownList('');
            setTimeout(() => input.focus(), 30);
        }
    }
}

function filterHrLeaveEmpDropdown(val) {
    renderHrLeaveEmpDropdownList(val);
}

window.toggleHrLeaveEmpDropdown = toggleHrLeaveEmpDropdown;
window.filterHrLeaveEmpDropdown = filterHrLeaveEmpDropdown;
window.selectHrLeaveEmployee = selectHrLeaveEmployee;

if (!window._hrLeaveEmpOutsideClickBound) {
    window._hrLeaveEmpOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('hr-leave-emp-search-wrapper');
        const menu = document.getElementById('hr-leave-emp-dropdown-menu');
        if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
            menu.style.display = 'none';
        }
    });
}

function onLeaveFormTypeChange() {
    const leaveType = document.getElementById('hr-leave-form-type')?.value || 'casual';
    const sessionGroup = document.getElementById('hr-leave-form-session-group');
    const sessionLabel = document.getElementById('hr-leave-form-session-label');
    const sessionSelect = document.getElementById('hr-leave-form-session');
    const refGroup = document.getElementById('hr-leave-form-ref-date-group');
    const refLabel = document.getElementById('hr-leave-form-ref-date-label');
    const refHint = document.getElementById('hr-leave-form-ref-date-hint');
    const startLabel = document.getElementById('hr-leave-form-start-label');
    const endGroup = document.getElementById('hr-leave-form-end-date-group');
    const startInput = document.getElementById('hr-leave-form-start-date');
    const endInput = document.getElementById('hr-leave-form-end-date');

    const isPartial = (leaveType === 'short_leave' || leaveType === 'half_day');
    const isRotated = (leaveType === 'alt_off' || leaveType === 'swapped_off');

    if (sessionGroup && sessionSelect) {
        if (leaveType === 'short_leave') {
            sessionGroup.style.display = 'block';
            if (sessionLabel) sessionLabel.textContent = '⏱️ Short Leave Timing';
            sessionSelect.innerHTML = `
                <option value="First 2 Hours (Late Arrival)">First 2 Hours (Late Arrival)</option>
                <option value="Last 2 Hours (Early Departure)">Last 2 Hours (Early Departure)</option>
                <option value="Mid-Shift (2 Hours)">Mid-Shift (2 Hours)</option>
                <option value="Custom Timing">Custom Timing (Mention in Notes)</option>
            `;
        } else if (leaveType === 'half_day') {
            sessionGroup.style.display = 'block';
            if (sessionLabel) sessionLabel.textContent = '🌓 Half Day Session';
            sessionSelect.innerHTML = `
                <option value="First Half (Morning)">First Half (Morning)</option>
                <option value="Second Half (Afternoon)">Second Half (Afternoon)</option>
            `;
        } else {
            sessionGroup.style.display = 'none';
            sessionSelect.innerHTML = '';
        }
    }

    if (refGroup) {
        if (leaveType === 'alt_off') {
            refGroup.style.display = 'block';
            if (refLabel) refLabel.textContent = '⭐ Against Worked Off-Day Date (Optional)';
            if (refHint) refHint.textContent = 'Select the extra weekly off / holiday date worked to claim this Alternate Day Off (auto-links to Attendance).';
        } else if (leaveType === 'swapped_off') {
            refGroup.style.display = 'block';
            if (refLabel) refLabel.textContent = '🔄 Swapped With Weekly Off Date (Optional)';
            if (refHint) refHint.textContent = 'Select the scheduled weekly off date being worked instead (auto-links to Attendance).';
        } else {
            refGroup.style.display = 'none';
        }
    }

    if (isPartial) {
        if (startLabel) startLabel.textContent = 'Leave Date';
        if (endGroup) {
            endGroup.style.opacity = '0.55';
        }
        if (startInput && endInput) {
            endInput.value = startInput.value;
            endInput.readOnly = true;
        }
    } else {
        if (startLabel) startLabel.textContent = isRotated ? 'Off Date' : 'Start Date';
        if (endGroup) {
            endGroup.style.opacity = '1';
        }
        if (endInput) {
            endInput.readOnly = false;
            if (isRotated && startInput) {
                endInput.value = startInput.value;
            }
        }
    }

    calculateLeaveFormDays();
}
window.onLeaveFormTypeChange = onLeaveFormTypeChange;

function onLeaveFormStartDateChange() {
    const leaveType = document.getElementById('hr-leave-form-type')?.value || 'casual';
    const startInput = document.getElementById('hr-leave-form-start-date');
    const endInput = document.getElementById('hr-leave-form-end-date');
    if (startInput && endInput) {
        if (leaveType === 'short_leave' || leaveType === 'half_day' || leaveType === 'alt_off' || leaveType === 'swapped_off' || !endInput.value || endInput.value < startInput.value) {
            endInput.value = startInput.value;
        }
    }
    calculateLeaveFormDays();
}
window.onLeaveFormStartDateChange = onLeaveFormStartDateChange;

async function openApplyLeaveModal() {
    await populateHrEmployeeDropdowns();
    const today = getLocalDateString();
    const typeSelect = document.getElementById('hr-leave-form-type');
    const startInput = document.getElementById('hr-leave-form-start-date');
    const endInput = document.getElementById('hr-leave-form-end-date');
    const refInput = document.getElementById('hr-leave-form-ref-date');
    const reasonInput = document.getElementById('hr-leave-form-reason');
    const autoApproveInput = document.getElementById('hr-leave-form-auto-approve');
    const autoApproveWrapper = document.getElementById('hr-leave-form-auto-approve-wrapper');
    const empWrapper = document.getElementById('hr-leave-form-emp-wrapper');
    const menu = document.getElementById('hr-leave-emp-dropdown-menu');

    if (typeSelect) typeSelect.value = 'casual';
    if (startInput) startInput.value = today;
    if (endInput) endInput.value = today;
    if (refInput) refInput.value = '';
    if (reasonInput) reasonInput.value = '';
    if (autoApproveInput) autoApproveInput.checked = false;
    if (menu) menu.style.display = 'none';

    const { isAdmin, currentUser } = getHrDashboardRoleFlags();

    if (autoApproveWrapper) {
        autoApproveWrapper.style.display = isAdmin ? 'block' : 'none';
    }
    if (empWrapper) {
        empWrapper.style.display = isAdmin ? 'block' : 'none';
    }
    if (currentUser && currentUser.id) {
        selectHrLeaveEmployee(currentUser.id, true);
    }

    onLeaveFormTypeChange();
    openModal('hr-apply-leave-modal');
}

function calculateLeaveFormDays() {
    const leaveType = document.getElementById('hr-leave-form-type')?.value || 'casual';
    const sVal = document.getElementById('hr-leave-form-start-date')?.value;
    const eVal = document.getElementById('hr-leave-form-end-date')?.value || sVal;
    const label = document.getElementById('hr-leave-form-calculated-days');
    if (!sVal || !label) return;

    if (leaveType === 'short_leave') {
        label.innerHTML = `<span>⏱️ Short Leave</span><span style="font-size: 11px; opacity: 0.85;">Syncs to Attendance</span>`;
        label.style.color = '#b45309';
        return;
    }
    if (leaveType === 'half_day') {
        label.innerHTML = `<span>🌓 Half Day Leave</span><span style="font-size: 11px; opacity: 0.85;">Syncs to Attendance</span>`;
        label.style.color = '#ea580c';
        return;
    }

    const s = new Date(sVal);
    const e = new Date(eVal);
    if (e < s) {
        label.textContent = "⚠️ End date cannot be before start date.";
        label.style.color = '#ef4444';
        return;
    }

    const diffTime = Math.abs(e - s);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
    const syncHint = (leaveType === 'alt_off' || leaveType === 'swapped_off')
        ? `<span style="font-size: 11px; opacity: 0.85;">Syncs to Attendance</span>`
        : '';
    label.innerHTML = `<span>Duration: ${diffDays} Day(s)</span>${syncHint}`;
    label.style.color = (leaveType === 'swapped_off') ? '#7c3aed' : ((leaveType === 'alt_off') ? '#a16207' : 'var(--primary)');
}

async function handleApplyLeaveSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('hr-leave-form-emp-id')?.value || AppState.currentUser?.id;
    const leaveType = document.getElementById('hr-leave-form-type')?.value || 'casual';
    const startDate = document.getElementById('hr-leave-form-start-date')?.value;
    const isPartial = (leaveType === 'short_leave' || leaveType === 'half_day');
    const endDate = isPartial ? startDate : (document.getElementById('hr-leave-form-end-date')?.value || startDate);
    const leaveSession = isPartial ? (document.getElementById('hr-leave-form-session')?.value || '') : '';
    const referenceDate = (leaveType === 'alt_off' || leaveType === 'swapped_off')
        ? (document.getElementById('hr-leave-form-ref-date')?.value || '')
        : '';
    const reason = document.getElementById('hr-leave-form-reason')?.value.trim();
    const autoApprove = document.getElementById('hr-leave-form-auto-approve')?.checked ? 1 : 0;

    if (!empId) {
        showToast("Please select an employee.", "error");
        return;
    }
    if (!startDate || !reason) {
        showToast("Please fill in all required fields.", "error");
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'apply_leave',
                employee_id: empId,
                leave_type: leaveType,
                start_date: startDate,
                end_date: endDate,
                leave_session: leaveSession,
                reference_date: referenceDate,
                reason: reason,
                auto_approve: autoApprove
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Leave application submitted successfully.", "success");
            closeModal('hr-apply-leave-modal');
            await fetchHrOverview();
            await loadHrLeaves();
        } else {
            showToast(data.message || "Failed to submit leave.", "error");
        }
    } catch (err) {
        showToast("Network error submitting leave.", "error");
    }
}

async function handleLeaveAction(leaveId, status) {
    let notes = '';
    if (status === 'rejected') {
        const input = await showPromptDialog({
            title: "Reject Leave Application",
            message: "Please state the reason for rejecting this leave application:",
            placeholder: "e.g. Workload requirements, overlapping team leaves...",
            confirmText: "Reject Leave"
        });
        if (input === null) return;
        notes = input;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_leave_status',
                leave_id: leaveId,
                status: status,
                admin_notes: notes,
                hod_notes: notes
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Leave application updated.`, "success");
            await fetchHrOverview();
            await loadHrLeaves();
            if (typeof updateGlobalSidebarBadges === 'function') updateGlobalSidebarBadges();
        } else {
            showToast(data.message || "Failed to update leave status.", "error");
        }
    } catch (err) {
        showToast("Network error updating leave status.", "error");
    }
}

async function handleDeleteLeave(leaveId) {
    const confirmed = await showConfirmDialog({
        title: "Cancel Leave Application",
        message: "Are you sure you want to cancel and remove this leave record?",
        detail: "This application will be removed from HR leave logs.",
        confirmText: "Remove Leave",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_leave', leave_id: leaveId })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Leave application removed.", "info");
            await fetchHrOverview();
            await loadHrLeaves();
        } else {
            showToast(data.message || "Failed to delete leave.", "error");
        }
    } catch (err) {
        showToast("Network error deleting leave.", "error");
    }
}


// ================= 2. SALARY ADVANCE & EMERGENCY LOANS =================

async function loadHrLoans() {
    const tbody = document.getElementById('hr-loans-table-body');
    if (!tbody) return;
    populateHrEmployeeDropdowns();

    const statusFilter = document.getElementById('hr-loan-status-filter')?.value || 'all';
    const typeFilter = document.getElementById('hr-loan-type-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-loan-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-loan-date-from')?.value || '';
    const dateTo = document.getElementById('hr-loan-date-to')?.value || '';

    let url = `api/hr.php?action=get_loans&status=${encodeURIComponent(statusFilter)}&request_type=${encodeURIComponent(typeFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;
    if (dateFrom) url += `&date_from=${encodeURIComponent(dateFrom)}`;
    if (dateTo) url += `&date_to=${encodeURIComponent(dateTo)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (data.success) {
            HrState.loans = data.loans || [];
            if (data.current_user) {
                HrState.currentUser = data.current_user;
            }

            // Adjust dropdown filter labels based on role
            const u = HrState.currentUser || AppState.currentUser || {};
            const isHodUser = (u.is_hod === true || u.role === 'hod' || (u.designation && (u.designation.includes('HOD') || u.designation.includes('Director'))));
            const isAdminUser = !isHodUser && !!(u.can_manage_hr || u.role === 'admin' || u.role === 'super_admin' || u.role === 'hr');
            const statusSelect = document.getElementById('hr-loan-status-filter');
            if (statusSelect) {
                const pendingOpt = statusSelect.querySelector('option[value="pending"]');
                const hodOpt = statusSelect.querySelector('option[value="approved_by_hod"]');
                if (pendingOpt) {
                    pendingOpt.textContent = isHodUser ? '⏳ Pending' : '⏳ Pending HOD';
                }
                if (hodOpt) {
                    hodOpt.textContent = isHodUser ? '🟡 Sent to HR' : '🟡 Approved by HOD';
                }
            }

            applyLoansClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading loan records')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading loan records.</td></tr>`;
    }
}

function clearLoanDates() {
    if (document.getElementById('hr-loan-date-from')) document.getElementById('hr-loan-date-from').value = '';
    if (document.getElementById('hr-loan-date-to')) document.getElementById('hr-loan-date-to').value = '';
    const clearBtn = document.getElementById('hr-loan-date-clear-btn');
    if (clearBtn) clearBtn.style.display = 'none';
    loadHrLoans();
}

function applyLoansClientFilters() {
    const search = (document.getElementById('hr-loan-search')?.value || '').toLowerCase().trim();
    const dept = (document.getElementById('hr-loan-dept-filter')?.value || '').toLowerCase().trim();
    const status = document.getElementById('hr-loan-status-filter')?.value || 'all';
    const type = document.getElementById('hr-loan-type-filter')?.value || 'all';
    const empId = document.getElementById('hr-loan-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-loan-date-from')?.value || '';
    const dateTo = document.getElementById('hr-loan-date-to')?.value || '';

    const clearDateBtn = document.getElementById('hr-loan-date-clear-btn');
    if (clearDateBtn) {
        clearDateBtn.style.display = (dateFrom || dateTo) ? 'inline-block' : 'none';
    }

    const resetBtn = document.getElementById('hr-loan-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || (status !== 'all' && status !== '') || type !== 'all' || dateFrom || dateTo);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.loans || [];

    if (dept) {
        list = list.filter(l => {
            const dName = (l.department_name || '').toLowerCase();
            return dName === dept || (l.department_id && String(l.department_id) === dept);
        });
    }

    if (dateFrom) {
        list = list.filter(l => {
            const createdDate = (l.created_at || '').slice(0, 10);
            return createdDate >= dateFrom || (l.deduction_start_month && l.deduction_start_month >= dateFrom.slice(0, 7));
        });
    }

    if (dateTo) {
        list = list.filter(l => {
            const createdDate = (l.created_at || '').slice(0, 10);
            return createdDate <= dateTo || (l.deduction_start_month && l.deduction_start_month <= dateTo.slice(0, 7));
        });
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(l => {
            const empCode = (l.emp_code || '').toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            return (l.employee_name && l.employee_name.toLowerCase().includes(search)) ||
                   (empCode && empCode.includes(search)) ||
                   (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                   (l.request_type && l.request_type.toLowerCase().includes(search)) ||
                   (l.reason && l.reason.toLowerCase().includes(search)) ||
                   (l.department_name && l.department_name.toLowerCase().includes(search)) ||
                   (l.status && l.status.toLowerCase().includes(search)) ||
                   (l.amount && String(l.amount).includes(search));
        });
    }

    renderLoansTable(list, true);
}

function resetLoansFilters() {
    if (document.getElementById('hr-loan-search')) document.getElementById('hr-loan-search').value = '';
    if (document.getElementById('hr-loan-dept-filter')) document.getElementById('hr-loan-dept-filter').value = '';
    if (document.getElementById('hr-loan-status-filter')) document.getElementById('hr-loan-status-filter').value = 'all';
    if (document.getElementById('hr-loan-type-filter')) document.getElementById('hr-loan-type-filter').value = 'all';
    if (document.getElementById('hr-loan-emp-filter')) document.getElementById('hr-loan-emp-filter').value = '';
    if (document.getElementById('hr-loan-date-from')) document.getElementById('hr-loan-date-from').value = '';
    if (document.getElementById('hr-loan-date-to')) document.getElementById('hr-loan-date-to').value = '';
    const clearBtn = document.getElementById('hr-loan-date-clear-btn');
    if (clearBtn) clearBtn.style.display = 'none';
    loadHrLoans();
}

function renderLoansTable(loans, resetPage = false) {
    const tbody = document.getElementById('hr-loans-table-body');
    const countLabel = document.getElementById('hr-loans-count-label');
    if (!tbody) return;

    HrState.loansFiltered = loans || [];
    if (resetPage) {
        HrState.loansPage = 1;
    }

    if (countLabel) {
        countLabel.textContent = `Showing ${loans ? loans.length : 0} loan record(s)`;
    }

    if (!loans || loans.length === 0) {
        renderGenericHrPagination({
            containerId: 'hr-loans-pagination',
            totalItems: 0,
            currentPage: 1,
            pageSize: HrState.loansPageSize || 15,
            onPageChange: 'changeLoansPage',
            onPageSizeChange: 'changeLoansPageSize'
        });
        tbody.innerHTML = `
            <tr>
                <td colspan="7" style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                    <div style="font-size: 32px; margin-bottom: 8px;">💳</div>
                    <div style="font-weight: 700; font-size: 14px;">No loan or advance requests found</div>
                    <div style="font-size: 12px; margin-top: 4px;">Click "+ Request Advance / Loan" above to create an application.</div>
                </td>
            </tr>
        `;
        return;
    }

    const pageSize = HrState.loansPageSize || 15;
    const totalPages = Math.max(1, Math.ceil(loans.length / pageSize));
    if (HrState.loansPage > totalPages) HrState.loansPage = totalPages;
    if (HrState.loansPage < 1) HrState.loansPage = 1;

    const startIdx = (HrState.loansPage - 1) * pageSize;
    const pagedLoans = loans.slice(startIdx, startIdx + pageSize);

    renderGenericHrPagination({
        containerId: 'hr-loans-pagination',
        totalItems: loans.length,
        currentPage: HrState.loansPage,
        pageSize: pageSize,
        onPageChange: 'changeLoansPage',
        onPageSizeChange: 'changeLoansPageSize'
    });

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();

    const loanTypeBadges = {
        advance_salary: { label: '💵 Advance Salary', bg: 'rgba(14, 165, 233, 0.1)', color: '#0ea5e9', border: 'rgba(14, 165, 233, 0.3)' },
        emergency_loan: { label: '🚨 Emergency Loan', bg: 'rgba(139, 92, 246, 0.1)', color: '#8b5cf6', border: 'rgba(139, 92, 246, 0.3)' },
        medical_aid: { label: '🩺 Medical Aid', bg: 'rgba(16, 185, 129, 0.1)', color: '#10b981', border: 'rgba(16, 185, 129, 0.3)' }
    };

    const statusBadges = {
        pending: { label: isHodOnly ? '⏳ Pending' : '⏳ Pending HOD', bg: 'rgba(245, 158, 11, 0.12)', color: '#f59e0b', border: 'rgba(245, 158, 11, 0.35)' },
        approved_by_hod: { label: isHodOnly ? '🟡 Sent to HR' : '🟡 Awaiting HR', bg: 'rgba(14, 165, 233, 0.12)', color: '#0284c7', border: 'rgba(14, 165, 233, 0.35)' },
        approved: { label: '✅ Approved', bg: 'rgba(16, 185, 129, 0.12)', color: '#059669', border: 'rgba(16, 185, 129, 0.35)' },
        repaid: { label: '✅ Approved', bg: 'rgba(16, 185, 129, 0.12)', color: '#059669', border: 'rgba(16, 185, 129, 0.35)' },
        waived: { label: '🎁 Waived Off', bg: 'rgba(139, 92, 246, 0.12)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.35)' },
        rejected: { label: '❌ Rejected', bg: 'rgba(239, 68, 68, 0.12)', color: '#ef4444', border: 'rgba(239, 68, 68, 0.35)' },
        cancelled: { label: '🚫 Cancelled', bg: 'rgba(107, 114, 128, 0.12)', color: '#6b7280', border: 'rgba(107, 114, 128, 0.35)' }
    };

    let html = '';
    pagedLoans.forEach(l => {
        const typeBadge = loanTypeBadges[l.request_type] || loanTypeBadges.advance_salary;
        const statBadge = statusBadges[l.status] || statusBadges.pending;

        const avatarInitial = l.employee_name ? l.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = l.employee_avatar
            ? `<img src="${escapeHtml(l.employee_avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(l.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:28px;height:28px;font-size:12px;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 12px;">${escapeHtml(avatarInitial)}</div>`;

        const isDeptStaff = (l.department_id && l.department_id == userDeptId);

        let actionHtml = '';
        if (isAdmin) {
            if (l.status === 'approved_by_hod') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'approved')" title="Grant Final HR Approval">✓ HR</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'rejected')" title="Reject Loan">✕ Reject</button>
                    </div>
                `;
            } else if (l.status === 'pending') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'approved')" title="Direct HR Approval (1-Click)">✓ HR</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'rejected')" title="Reject Loan">✕ Reject</button>
                    </div>
                `;
            } else if (l.status === 'approved') {
                actionHtml = `
                    <button type="button" class="btn btn-outline" style="padding: 3px 9px; font-size: 11px; font-weight: 700; color: #7c3aed; border-color: rgba(139, 92, 246, 0.38); background: rgba(139, 92, 246, 0.06); white-space: nowrap;" onclick="handleLoanAction(${l.id}, 'waived')" title="Waive off remaining balance (stops payroll deduction)">
                        Waive Off
                    </button>
                `;
            } else if (l.status === 'repaid' || l.status === 'waived') {
                actionHtml = `<span style="color: var(--text-muted); font-size: 11px; font-weight: 600; white-space: nowrap;" title="Protected financial payroll record">🔒 Locked</span>`;
            } else {
                actionHtml = `
                    <button type="button" class="btn-icon-del" style="padding: 3px 6px; white-space: nowrap;" onclick="handleDeleteLoan(${l.id})" title="Delete rejected/cancelled request">🗑️</button>
                `;
            }
        } else if (isHodOnly && isDeptStaff && l.employee_id != currentUserId) {
            if (l.status === 'pending') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'approved_by_hod')" title="Approve Loan (Forward to HR)">✓ Approve</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; line-height: 1.2;" onclick="handleLoanAction(${l.id}, 'rejected')" title="Reject Loan">✕ Reject</button>
                    </div>
                `;
            } else if (l.status === 'approved_by_hod') {
                actionHtml = `<span style="color: #0284c7; font-size: 11px; font-weight: 700; white-space: nowrap;">✓ Awaiting HR Approval</span>`;
            } else if (l.status === 'approved') {
                actionHtml = `<span style="color: #10b981; font-size: 11px; font-weight: 700; white-space: nowrap;">✅ Final Approved</span>`;
            } else {
                actionHtml = `<span style="color: var(--text-muted); font-size: 11px; white-space: nowrap;">Completed</span>`;
            }
        } else if (l.employee_id == currentUserId && (l.status === 'pending' || l.status === 'approved_by_hod')) {
            actionHtml = `
                <button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; color: #ef4444; border-color: #ef4444; white-space: nowrap;" onclick="handleDeleteLoan(${l.id})" title="Cancel Request">
                    Cancel
                </button>
            `;
        } else {
            actionHtml = `<span style="color: var(--text-muted); font-size: 11px; white-space: nowrap;">Completed</span>`;
        }

        let hodLoanInfoHtml = '';
        if (l.hod_name && ['approved_by_hod', 'approved', 'repaid', 'waived', 'rejected'].includes(l.status)) {
            hodLoanInfoHtml = `<div style="font-size: 10.5px; color: #0284c7; margin-top: 2px; font-weight: 600;" title="Endorsed by ${escapeHtml(l.hod_name)}">✓ Endorsed by HOD</div>`;
        }

        const totalAmt = parseFloat(l.amount || 0);
        const paidAmt = parseFloat(l.paid_amount || 0);
        const remAmt = Math.max(0, parseFloat(l.remaining_amount || 0));
        const repMonths = parseInt(l.repayment_months || 1, 10);
        const isSingleMonth = (repMonths <= 1);
        const pctPaid = totalAmt > 0 ? Math.min(100, Math.round((paidAmt / totalAmt) * 100)) : 0;

        let payrollDedHtml = '';
        if (l.status === 'waived') {
            payrollDedHtml = `
                <div style="font-weight: 700; font-size: 12px; color: #7c3aed; white-space: nowrap;">Waived Off</div>
                <div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap;">No payroll deduction</div>
            `;
        } else if (isSingleMonth) {
            payrollDedHtml = `
                <div style="font-weight: 700; font-size: 12px; color: var(--text-main); white-space: nowrap;">${escapeHtml(l.deduction_start_month || '-')} Payroll</div>
                <div style="font-size: 10.5px; color: ${l.status === 'repaid' ? '#059669' : 'var(--text-muted)'}; font-weight: 600; white-space: nowrap;">${l.status === 'repaid' ? '✓ Settled' : 'Full deduction'}</div>
            `;
        } else {
            payrollDedHtml = `
                <div style="font-weight: 700; font-size: 12px; color: var(--text-main); white-space: nowrap;">${repMonths} Mo × PKR ${Math.round(parseFloat(l.monthly_deduction || 0)).toLocaleString('en-US')}</div>
                <div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap;">Starts: <b style="color: var(--primary);">${escapeHtml(l.deduction_start_month || '-')}</b>${l.status === 'approved' ? ` • Rem: PKR ${Math.round(remAmt).toLocaleString('en-US')}` : (l.status === 'repaid' ? ' • ✓ Settled' : '')}</div>
                ${(l.status === 'approved' || l.status === 'repaid') ? `
                <div style="width: 110px; height: 5px; background: rgba(148, 163, 184, 0.22); border-radius: 4px; overflow: hidden; margin-top: 4px;" title="Deducted: PKR ${Math.round(paidAmt).toLocaleString('en-US')} / PKR ${Math.round(totalAmt).toLocaleString('en-US')} (${pctPaid}%)">
                    <div style="width: ${pctPaid}%; height: 100%; background: ${pctPaid >= 100 ? '#10b981' : '#3b82f6'};"></div>
                </div>` : ''}
            `;
        }

        html += `
            <tr>
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main);">${escapeHtml(l.employee_name)}</div>
                            <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(l.employee_designation || 'Staff')} • ${escapeHtml(l.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <span style="display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 11.5px; font-weight: 700; white-space: nowrap; background: ${typeBadge.bg}; color: ${typeBadge.color}; border: 1px solid ${typeBadge.border || 'transparent'};">
                        ${typeBadge.label}
                    </span>
                </td>
                <td style="font-weight: 800; font-size: 13.5px; color: var(--text-main); white-space: nowrap; font-variant-numeric: tabular-nums;">
                    PKR ${Math.round(totalAmt).toLocaleString('en-US')}
                </td>
                <td>${payrollDedHtml}</td>
                <td>
                    <div style="font-size: 12px; color: var(--text-main);">${escapeHtml(l.reason)}</div>
                    ${hodLoanInfoHtml}
                    ${l.admin_notes ? `<div style="font-size: 10.5px; color: #6366f1; margin-top: 2px;"><b>HR note:</b> ${escapeHtml(l.admin_notes)}</div>` : ''}
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: ${statBadge.bg}; color: ${statBadge.color}; border: 1px solid ${statBadge.border || 'transparent'};" title="${l.status === 'approved_by_hod' ? 'Endorsed by HOD (' + (l.hod_name || 'HOD') + ') - Pending HR Final Approval' : ''}">
                        ${statBadge.label}
                    </span>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    ${actionHtml}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

window.changeLoansPage = function(page) {
    HrState.loansPage = page;
    renderLoansTable(HrState.loansFiltered || HrState.loans, false);
};

window.changeLoansPageSize = function(size) {
    HrState.loansPageSize = size;
    HrState.loansPage = 1;
    renderLoansTable(HrState.loansFiltered || HrState.loans, false);
};

// Searchable Employee Picker for Apply Loan / Advance Modal
function renderHrLoanEmpDropdownList(searchQuery = '') {
    const listEl = document.getElementById('hr-loan-emp-dropdown-list');
    if (!listEl) return;

    const employees = AppState.employees || [];
    const selectedId = String(document.getElementById('hr-loan-form-emp-id')?.value || '');
    const q = String(searchQuery || '').toLowerCase().trim();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');

    const matches = employees.filter(emp => {
        if (!q) return true;
        const name = (emp.name || '').toLowerCase();
        const code = (emp.emp_code || '').toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const desig = (emp.designation || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        return name.includes(q) || code.includes(q) || (cleanQ && cleanCode.includes(cleanQ)) || desig.includes(q) || dept.includes(q);
    });

    if (matches.length === 0) {
        listEl.innerHTML = `<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employees found</div>`;
        return;
    }

    listEl.innerHTML = '';
    matches.slice(0, 80).forEach(emp => {
        const isSelected = String(emp.id) === selectedId;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = 'display: flex; align-items: center; gap: 9px; padding: 7px 10px; border-radius: 7px; cursor: pointer; font-size: 12.5px;';

        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">`
            : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 11px; flex-shrink: 0;">${escapeHtml(initial)}</div>`;
        const codeChip = emp.emp_code ? `<span style="font-size: 10px; font-weight: 700; color: var(--primary); background: rgba(16, 185, 129, 0.1); padding: 1px 5px; border-radius: 4px; margin-left: 4px;">${escapeHtml(emp.emp_code)}</span>` : '';

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}${codeChip}</div>
                <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-weight: 800; font-size: 13px;">✓</span>' : ''}
        `;
        item.onclick = () => selectHrLoanEmployee(emp.id, true);
        listEl.appendChild(item);
    });
}

function selectHrLoanEmployee(empId, closeMenu = true) {
    const hiddenInput = document.getElementById('hr-loan-form-emp-id');
    const selectedLabel = document.getElementById('hr-loan-emp-selected-name');
    const avatarEl = document.getElementById('hr-loan-emp-avatar');
    const menu = document.getElementById('hr-loan-emp-dropdown-menu');

    const employees = AppState.employees || [];
    const emp = employees.find(e => String(e.id) === String(empId)) || null;

    if (hiddenInput) hiddenInput.value = emp ? emp.id : (empId || '');
    if (selectedLabel) {
        if (emp) {
            selectedLabel.textContent = `${emp.name}${emp.designation ? ' — ' + emp.designation : ''}`;
        } else {
            selectedLabel.textContent = 'Select employee...';
        }
    }
    if (avatarEl) {
        if (emp && emp.avatar) {
            avatarEl.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}">`;
        } else if (emp && emp.name) {
            avatarEl.textContent = emp.name.charAt(0).toUpperCase();
        } else {
            avatarEl.textContent = '👤';
        }
    }
    if (closeMenu && menu) {
        menu.style.display = 'none';
    }
}

function toggleHrLoanEmpDropdown() {
    const menu = document.getElementById('hr-loan-emp-dropdown-menu');
    const input = document.getElementById('hr-loan-emp-search-input');
    if (!menu) return;

    const isOpen = menu.style.display === 'block';
    if (isOpen) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            renderHrLoanEmpDropdownList('');
            setTimeout(() => input.focus(), 30);
        }
    }
}

function filterHrLoanEmpDropdown(val) {
    renderHrLoanEmpDropdownList(val);
}

window.toggleHrLoanEmpDropdown = toggleHrLoanEmpDropdown;
window.filterHrLoanEmpDropdown = filterHrLoanEmpDropdown;
window.selectHrLoanEmployee = selectHrLoanEmployee;

if (!window._hrLoanEmpOutsideClickBound) {
    window._hrLoanEmpOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('hr-loan-emp-search-wrapper');
        const menu = document.getElementById('hr-loan-emp-dropdown-menu');
        if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
            menu.style.display = 'none';
        }
    });
}

function onLoanFormTypeChange() {
    const typeEl = document.getElementById('hr-loan-form-type');
    const monthsEl = document.getElementById('hr-loan-form-months');
    if (!typeEl || !monthsEl) return;

    const currentUser = AppState.currentUser || {};
    const isMainHrAdmin = (currentUser.role === 'super_admin' || currentUser.role === 'admin' || (currentUser.can_manage_hr && currentUser.role !== 'hod')) && currentUser.role !== 'hod';

    if (typeEl.value === 'advance_salary') {
        if (isMainHrAdmin) {
            monthsEl.disabled = false;
        } else {
            monthsEl.value = '1';
            monthsEl.disabled = true;
        }
    } else {
        monthsEl.disabled = false;
    }
    calculateLoanFormDeduction();
}
window.onLoanFormTypeChange = onLoanFormTypeChange;

async function openApplyLoanModal() {
    await populateHrEmployeeDropdowns();
    const now = new Date();
    const defaultSalaryMonth = now.toISOString().slice(0, 7);
    const startMonthInput = document.getElementById('hr-loan-form-start-month');
    const typeSelect = document.getElementById('hr-loan-form-type');
    const monthsSelect = document.getElementById('hr-loan-form-months');
    const amountInput = document.getElementById('hr-loan-form-amount');
    const reasonInput = document.getElementById('hr-loan-form-reason');
    const autoApproveInput = document.getElementById('hr-loan-form-auto-approve');
    const autoApproveWrapper = document.getElementById('hr-loan-form-auto-approve-wrapper');
    const empWrapper = document.getElementById('hr-loan-form-emp-wrapper');
    const empMenu = document.getElementById('hr-loan-emp-dropdown-menu');

    if (empMenu) empMenu.style.display = 'none';
    if (typeSelect) typeSelect.value = 'advance_salary';
    if (monthsSelect) monthsSelect.value = '1';
    if (startMonthInput) startMonthInput.value = defaultSalaryMonth;
    if (amountInput) amountInput.value = '';
    if (reasonInput) reasonInput.value = '';
    if (autoApproveInput) autoApproveInput.checked = false;

    // Strict HR Admin check: ONLY main HR / Super Admin (NOT HOD, NOT regular Employee)
    const currentUser = AppState.currentUser || {};
    const isMainHrAdmin = (currentUser.role === 'super_admin' || currentUser.role === 'admin' || (currentUser.can_manage_hr && currentUser.role !== 'hod')) && currentUser.role !== 'hod';

    if (autoApproveWrapper) {
        autoApproveWrapper.style.display = isMainHrAdmin ? 'block' : 'none';
    }
    if (empWrapper) {
        empWrapper.style.display = isMainHrAdmin ? 'block' : 'none';
    }
    if (currentUser.id) {
        selectHrLoanEmployee(currentUser.id, false);
    }

    onLoanFormTypeChange();
    calculateLoanFormDeduction();
    openModal('hr-apply-loan-modal');
}

function calculateLoanFormDeduction() {
    const amount = parseFloat(document.getElementById('hr-loan-form-amount')?.value) || 0;
    const months = parseInt(document.getElementById('hr-loan-form-months')?.value) || 1;
    const monthly = Math.round(amount / months);

    const labelEl = document.getElementById('hr-loan-form-monthly-label');
    const display = document.getElementById('hr-loan-form-monthly-display');
    if (labelEl) {
        labelEl.textContent = months > 1 ? `Monthly Installment (${months} Mos)` : 'Payroll Deduction (1-Time)';
    }
    if (display) {
        display.textContent = months > 1
            ? `PKR ${monthly.toLocaleString()} / mo`
            : `PKR ${Math.round(amount).toLocaleString()}`;
    }
}

async function handleApplyLoanSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('hr-loan-form-emp-id')?.value || AppState.currentUser?.id;
    const reqType = document.getElementById('hr-loan-form-type')?.value || 'advance_salary';
    const amount = parseFloat(document.getElementById('hr-loan-form-amount')?.value) || 0;
    const months = parseInt(document.getElementById('hr-loan-form-months')?.value) || 1;
    const startMonth = document.getElementById('hr-loan-form-start-month')?.value;
    const reason = document.getElementById('hr-loan-form-reason')?.value.trim();
    const autoApprove = document.getElementById('hr-loan-form-auto-approve')?.checked ? 1 : 0;

    if (amount <= 0 || !reason) {
        showToast("Please enter a valid requested amount and reason.", "error");
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'apply_loan',
                employee_id: empId,
                request_type: reqType,
                amount: amount,
                repayment_months: months,
                deduction_start_month: startMonth,
                reason: reason,
                auto_approve: autoApprove
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Advance/Loan application submitted successfully.", "success");
            closeModal('hr-apply-loan-modal');
            await fetchHrOverview();
            await loadHrLoans();
        } else {
            showToast(data.message || "Failed to submit request.", "error");
        }
    } catch (err) {
        showToast("Network error submitting request.", "error");
    }
}

async function handleLoanAction(loanId, status) {
    let adminNotes = '';
    let paidAmount = null;

    if (status === 'rejected') {
        const input = await showPromptDialog({
            title: "Reject Loan / Advance Request",
            message: "Please state the reason for rejecting this request (optional):",
            placeholder: "e.g. Existing open loan balance, policy cap...",
            confirmText: "Reject Request"
        });
        if (input === null) return;
        adminNotes = input;
    } else if (status === 'waived') {
        const input = await showPromptDialog({
            title: "Waive Off Advance / Loan",
            message: "Waiving off will stop payroll deductions for this request immediately. Add an optional note:",
            placeholder: "e.g. Waived off by Management / Medical relief...",
            confirmText: "Confirm Waive Off"
        });
        if (input === null) return;
        adminNotes = input;
    } else if (status === 'repaid') {
        const item = (HrState.loans || []).find(x => x.id == loanId);
        if (item) {
            paidAmount = parseFloat(item.amount || 0);
        }
        const confirmed = await showConfirmDialog({
            title: "Mark Loan as Fully Repaid",
            message: "Are you sure you want to mark this loan as fully repaid?",
            detail: "This will update the remaining balance to zero and mark the loan as settled.",
            confirmText: "Mark Repaid",
            cancelText: "Cancel",
            type: "success",
            icon: "✅"
        });
        if (!confirmed) return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_loan_status',
                loan_id: loanId,
                status: status,
                admin_notes: adminNotes,
                hod_notes: adminNotes,
                paid_amount: paidAmount
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Request updated successfully.`, "success");
            await fetchHrOverview();
            await loadHrLoans();
        } else {
            showToast(data.message || "Failed to update request.", "error");
        }
    } catch (err) {
        showToast("Network error updating request.", "error");
    }
}

async function handleDeleteLoan(loanId) {
    const confirmed = await showConfirmDialog({
        title: "Cancel Loan Application",
        message: "Are you sure you want to cancel and remove this loan application?",
        detail: "This entry will be permanently removed from company loan logs.",
        confirmText: "Remove Application",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_loan', loan_id: loanId })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Loan application removed.", "info");
            await fetchHrOverview();
            await loadHrLoans();
        } else {
            showToast(data.message || "Failed to delete request.", "error");
        }
    } catch (err) {
        showToast("Network error deleting request.", "error");
    }
}


// ================= 3. FUEL, TRAVEL, FOOD & INCENTIVE CLAIMS =================

function stepClaimsMonth(delta) {
    const inp = document.getElementById('hr-claims-month-filter');
    if (!inp) return;
    const val = inp.value || new Date().toISOString().slice(0, 7);
    const parts = val.split('-');
    const dt = new Date(parseInt(parts[0], 10), (parseInt(parts[1], 10) - 1) + delta, 1);
    const nextYm = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`;
    inp.value = nextYm;
    loadHrClaims();
}
window.stepClaimsMonth = stepClaimsMonth;

function clearClaimsSearch() {
    const inp = document.getElementById('hr-claims-search');
    if (inp) inp.value = '';
    applyClaimsClientFilters();
}
window.clearClaimsSearch = clearClaimsSearch;

async function loadHrClaims() {
    const tbody = document.getElementById('hr-claims-table-body');
    const tableWrap = document.getElementById('hr-claims-table-wrap');
    if (!tbody) return;
    populateHrEmployeeDropdowns();

    if (tableWrap) tableWrap.classList.add('dp-date-loading');

    const typeFilter = document.getElementById('hr-claims-type-filter')?.value || 'all';
    const monthFilter = document.getElementById('hr-claims-month-filter')?.value || '';
    const dateFrom = document.getElementById('hr-claims-date-from')?.value || '';
    const dateTo = document.getElementById('hr-claims-date-to')?.value || '';
    const statusFilter = document.getElementById('hr-claims-status-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-claims-emp-filter')?.value || '';

    let url = `api/hr.php?action=get_claims&claim_type=${encodeURIComponent(typeFilter)}&status=${encodeURIComponent(statusFilter)}`;
    if (monthFilter) url += `&month=${encodeURIComponent(monthFilter)}`;
    if (dateFrom) url += `&start_date=${encodeURIComponent(dateFrom)}`;
    if (dateTo) url += `&end_date=${encodeURIComponent(dateTo)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (data.success) {
            HrState.claims = data.claims || [];

            const stats = data.stats || {};
            const fuelEl = document.getElementById('hr-claims-total-fuel');
            const foodEl = document.getElementById('hr-claims-total-food');
            const incEl = document.getElementById('hr-claims-total-incentive');
            const pendEl = document.getElementById('hr-claims-total-pending');

            if (fuelEl) fuelEl.textContent = `PKR ${Math.round(stats.total_fuel_amount || 0).toLocaleString('en-US')}`;
            if (foodEl) foodEl.textContent = `PKR ${Math.round(stats.total_food_amount || 0).toLocaleString('en-US')}`;
            if (incEl) incEl.textContent = `PKR ${Math.round(stats.total_incentive_amount || 0).toLocaleString('en-US')}`;
            if (pendEl) pendEl.textContent = String(stats.pending_count || 0);

            applyClaimsClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading claims')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading claims.</td></tr>`;
    } finally {
        if (tableWrap) tableWrap.classList.remove('dp-date-loading');
    }
}

function clearClaimsDates() {
    if (document.getElementById('hr-claims-date-from')) document.getElementById('hr-claims-date-from').value = '';
    if (document.getElementById('hr-claims-date-to')) document.getElementById('hr-claims-date-to').value = '';
    loadHrClaims();
}

function applyClaimsClientFilters() {
    const search = (document.getElementById('hr-claims-search')?.value || '').toLowerCase().trim();
    const dept = (document.getElementById('hr-claims-dept-filter')?.value || '').toLowerCase().trim();
    const type = document.getElementById('hr-claims-type-filter')?.value || 'all';
    const status = document.getElementById('hr-claims-status-filter')?.value || 'all';
    const month = document.getElementById('hr-claims-month-filter')?.value || '';
    const dateFrom = document.getElementById('hr-claims-date-from')?.value || '';
    const dateTo = document.getElementById('hr-claims-date-to')?.value || '';
    const empId = document.getElementById('hr-claims-emp-filter')?.value || '';

    const clrSearchBtn = document.getElementById('hr-claims-search-clear');
    if (clrSearchBtn) clrSearchBtn.style.display = search ? 'inline-flex' : 'none';

    const currentMonth = new Date().toISOString().slice(0, 7);
    const resetBtn = document.getElementById('hr-claims-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || dateFrom || dateTo || type !== 'all' || status !== 'all' || (month && month !== currentMonth));
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.claims || [];

    if (dept) {
        list = list.filter(c => {
            const dName = (c.department_name || '').toLowerCase();
            return dName === dept || (c.department_id && String(c.department_id) === dept);
        });
    }

    if (dateFrom) {
        list = list.filter(c => c.claim_date && c.claim_date >= dateFrom);
    }
    if (dateTo) {
        list = list.filter(c => c.claim_date && c.claim_date <= dateTo);
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(c => {
            const empCode = (c.emp_code || '').toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            return (c.employee_name && c.employee_name.toLowerCase().includes(search)) ||
                   (empCode && empCode.includes(search)) ||
                   (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                   (c.claim_type && c.claim_type.toLowerCase().includes(search)) ||
                   (c.reason && c.reason.toLowerCase().includes(search)) ||
                   (c.description && c.description.toLowerCase().includes(search)) ||
                   (c.receipt_no && c.receipt_no.toLowerCase().includes(search)) ||
                   (c.route_details && c.route_details.toLowerCase().includes(search)) ||
                   (c.department_name && c.department_name.toLowerCase().includes(search)) ||
                   (c.status && c.status.toLowerCase().includes(search)) ||
                   (c.amount && String(c.amount).includes(search));
        });
    }

    renderHrClaimsTable(list, true);
}

function resetClaimsFilters() {
    const currentMonth = new Date().toISOString().slice(0, 7);
    if (document.getElementById('hr-claims-search')) document.getElementById('hr-claims-search').value = '';
    if (document.getElementById('hr-claims-dept-filter')) document.getElementById('hr-claims-dept-filter').value = '';
    if (document.getElementById('hr-claims-type-filter')) document.getElementById('hr-claims-type-filter').value = 'all';
    if (document.getElementById('hr-claims-status-filter')) document.getElementById('hr-claims-status-filter').value = 'all';
    if (document.getElementById('hr-claims-month-filter')) document.getElementById('hr-claims-month-filter').value = currentMonth;
    if (document.getElementById('hr-claims-date-from')) document.getElementById('hr-claims-date-from').value = '';
    if (document.getElementById('hr-claims-date-to')) document.getElementById('hr-claims-date-to').value = '';
    if (document.getElementById('hr-claims-emp-filter')) document.getElementById('hr-claims-emp-filter').value = '';
    loadHrClaims();
}

function renderHrClaimsTable(claims, resetPage = false) {
    const tbody = document.getElementById('hr-claims-table-body');
    const countLabel = document.getElementById('hr-claims-count-label');
    if (!tbody) return;

    HrState.claimsFiltered = claims || [];
    if (resetPage) {
        HrState.claimsPage = 1;
    }

    if (countLabel) {
        countLabel.textContent = `Showing ${claims ? claims.length : 0} claim(s)`;
    }

    const isManager = AppState.currentUser && (
        AppState.currentUser.role === 'admin' || 
        AppState.currentUser.role === 'super_admin' || 
        AppState.currentUser.role === 'hr' || 
        AppState.currentUser.role === 'hod' || 
        !!(AppState.currentUser.can_manage_hr)
    );

    if (!claims || claims.length === 0) {
        renderGenericHrPagination({
            containerId: 'hr-claims-pagination',
            totalItems: 0,
            currentPage: 1,
            pageSize: HrState.claimsPageSize || 15,
            onPageChange: 'changeClaimsPage',
            onPageSizeChange: 'changeClaimsPageSize'
        });
        tbody.innerHTML = `
            <tr>
                <td colspan="7" style="text-align: center; padding: 42px 20px; color: var(--text-muted);">
                    <div style="width: 44px; height: 44px; margin: 0 auto 10px; border-radius: 50%; background: var(--bg-card-elevated); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; color: var(--text-muted);">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </div>
                    <div style="font-weight: 700; font-size: 13.5px; color: var(--text-main);">No allowances or claims found</div>
                </td>
            </tr>
        `;
        return;
    }

    const pageSize = HrState.claimsPageSize || 15;
    const totalPages = Math.max(1, Math.ceil(claims.length / pageSize));
    if (HrState.claimsPage > totalPages) HrState.claimsPage = totalPages;
    if (HrState.claimsPage < 1) HrState.claimsPage = 1;

    const startIdx = (HrState.claimsPage - 1) * pageSize;
    const pagedClaims = claims.slice(startIdx, startIdx + pageSize);

    renderGenericHrPagination({
        containerId: 'hr-claims-pagination',
        totalItems: claims.length,
        currentPage: HrState.claimsPage,
        pageSize: pageSize,
        onPageChange: 'changeClaimsPage',
        onPageSizeChange: 'changeClaimsPageSize'
    });

    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hr' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));

    const typeBadges = {
        fuel: { label: 'Fuel / Mileage', bg: 'rgba(14, 165, 233, 0.1)', color: '#0284c7', border: 'rgba(14, 165, 233, 0.25)', isDeduction: false },
        travel: { label: 'Travel / Trip', bg: 'rgba(59, 130, 246, 0.1)', color: '#2563eb', border: 'rgba(59, 130, 246, 0.25)', isDeduction: false },
        mobile: { label: 'Mobile / Net', bg: 'rgba(100, 116, 139, 0.1)', color: '#475569', border: 'rgba(100, 116, 139, 0.25)', isDeduction: false },
        food_bills: { label: 'Food Bill (CTS)', bg: 'rgba(239, 68, 68, 0.1)', color: '#dc2626', border: 'rgba(239, 68, 68, 0.28)', isDeduction: true },
        incentive: { label: 'Incentive', bg: 'rgba(139, 92, 246, 0.1)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.25)', isDeduction: false },
        bonus: { label: 'Special Bonus', bg: 'rgba(236, 72, 153, 0.1)', color: '#db2777', border: 'rgba(236, 72, 153, 0.25)', isDeduction: false },
        other: { label: 'Other Allowance', bg: 'rgba(100, 116, 139, 0.1)', color: '#475569', border: 'rgba(100, 116, 139, 0.25)', isDeduction: false }
    };

    const statusBadges = {
        pending: { label: 'Pending', bg: 'rgba(245, 158, 11, 0.12)', color: '#b45309', border: 'rgba(245, 158, 11, 0.3)' },
        approved: { label: 'Approved', bg: 'rgba(0, 179, 0, 0.1)', color: '#008a00', border: 'rgba(0, 179, 0, 0.28)' },
        paid: { label: 'Settled', bg: 'rgba(0, 179, 0, 0.1)', color: '#008a00', border: 'rgba(0, 179, 0, 0.28)' },
        waived: { label: 'Waived', bg: 'rgba(139, 92, 246, 0.1)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.28)' },
        rejected: { label: 'Rejected', bg: 'rgba(239, 68, 68, 0.1)', color: '#dc2626', border: 'rgba(239, 68, 68, 0.28)' }
    };

    let html = '';
    pagedClaims.forEach(c => {
        const typeBadge = typeBadges[c.claim_type] || typeBadges.other;
        const statBadge = statusBadges[c.status] || statusBadges.pending;
        const isDeduction = Boolean(typeBadge.isDeduction);
        const isWaived = c.status === 'waived';
        const isSettled = c.status === 'paid';

        const avatarInitial = c.employee_name ? c.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = c.avatar
            ? `<img src="${escapeHtml(c.avatar)}" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(c.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:30px;height:30px;font-size:12px;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 30px; height: 30px; font-size: 12px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        let actionHtml = '';
        if (isAdmin || (AppState.currentUser && AppState.currentUser.role === 'hod')) {
            if (c.status === 'pending') {
                actionHtml = `
                    <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap;" onclick="handleUpdateClaimStatus(${c.id}, 'approved')" title="Approve & Sync to Payroll">✓ Approve</button>
                    <button type="button" class="btn btn-danger" style="padding: 4px 8px; font-size: 11px; border-radius: 4px; font-weight: 700; white-space: nowrap;" onclick="handleUpdateClaimStatus(${c.id}, 'rejected')" title="Reject Claim">✕</button>
                `;
            } else if (c.status === 'approved') {
                actionHtml = `
                    <button type="button" class="btn btn-outline" style="padding: 3px 9px; font-size: 11px; font-weight: 700; color: #7c3aed; border-color: rgba(139, 92, 246, 0.38); background: rgba(139, 92, 246, 0.06); white-space: nowrap;" onclick="handleUpdateClaimStatus(${c.id}, 'waived')" title="Waive off & remove from unpaid payroll">
                        Waive Off
                    </button>
                `;
            } else if (c.status === 'paid' || c.status === 'waived') {
                actionHtml = `<span style="color: var(--text-muted); font-size: 11px; font-weight: 600; white-space: nowrap;" title="Protected payroll audit record">Locked</span>`;
            } else {
                actionHtml = `
                    <button type="button" class="btn-icon-del" style="padding: 3px 6px;" onclick="handleDeleteClaim(${c.id})" title="Delete rejected claim">🗑️</button>
                `;
            }
        } else {
            actionHtml = `<span style="font-size: 11px; color: var(--text-muted);">${isSettled ? '✓ Settled' : statBadge.label}</span>`;
        }

        const sign = isDeduction ? '−' : '+';
        const amtColor = isWaived ? '#6b7280' : (isDeduction ? '#dc2626' : '#059669');
        const impactTag = isWaived
            ? `<div style="font-size: 10.5px; color: #7c3aed; font-weight: 600;">Excluded</div>`
            : (isDeduction
                ? `<div style="font-size: 10.5px; color: #dc2626; font-weight: 600;">CTS Deduct</div>`
                : `<div style="font-size: 10.5px; color: #059669; font-weight: 600;">Salary Add</div>`);

        html += `
            <tr style="${isWaived ? 'opacity: 0.72; background: rgba(107, 114, 128, 0.03);' : ''}">
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main); display: flex; align-items: center; gap: 5px;">
                                ${escapeHtml(c.employee_name)}
                                ${c.emp_code ? `<span style="font-size: 10px; background: rgba(16, 185, 129, 0.1); color: var(--primary); padding: 1px 5px; border-radius: 4px; font-weight: 700;">${escapeHtml(c.emp_code)}</span>` : ''}
                            </div>
                            <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(c.designation || 'Staff')} • ${escapeHtml(c.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <span style="display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: ${typeBadge.bg}; color: ${typeBadge.color}; border: 1px solid ${typeBadge.border};">
                        ${typeBadge.label}
                    </span>
                    ${c.receipt_no ? `<div style="font-size: 10.5px; color: var(--text-muted); margin-top: 3px;">📄 ${escapeHtml(c.receipt_no)}</div>` : ''}
                </td>
                <td style="white-space: nowrap; font-variant-numeric: tabular-nums;">
                    <div style="font-weight: 800; font-size: 13.5px; color: ${amtColor}; ${isWaived ? 'text-decoration: line-through;' : ''}">
                        ${sign} PKR ${Math.round(parseFloat(c.amount || 0)).toLocaleString('en-US')}
                    </div>
                    ${impactTag}
                </td>
                <td style="white-space: nowrap;">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main);">${escapeHtml(c.salary_month)} Payroll</div>
                    <div style="font-size: 10.5px; color: ${isSettled ? '#059669' : 'var(--text-muted)'}; font-weight: ${isSettled ? '700' : '500'}; margin-top: 1px;">
                        ${isSettled ? '✓ Settled' : escapeHtml(c.claim_date)}
                    </div>
                </td>
                <td>
                    <div style="font-size: 12px; color: var(--text-main); line-height: 1.4;">${escapeHtml(c.reason)}</div>
                    ${c.admin_notes && c.status !== 'paid' ? `<div style="font-size: 10.5px; color: #6366f1; margin-top: 2px;"><b>Note:</b> ${escapeHtml(c.admin_notes)}</div>` : ''}
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    <span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; background: ${statBadge.bg}; color: ${statBadge.color}; border: 1px solid ${statBadge.border};">
                        ${statBadge.label}
                    </span>
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    <div style="display: inline-flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                        ${actionHtml}
                    </div>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

window.changeClaimsPage = function(page) {
    HrState.claimsPage = page;
    renderHrClaimsTable(HrState.claimsFiltered || HrState.claims, false);
};

window.changeClaimsPageSize = function(size) {
    HrState.claimsPageSize = size;
    HrState.claimsPage = 1;
    renderHrClaimsTable(HrState.claimsFiltered || HrState.claims, false);
};

// Searchable Employee Picker for Add Allowance / CTS Food Bill Modal
function renderHrClaimEmpDropdownList(q = '') { _renderDisciplinaryEmpList('hr-claim', 'hr-claim-form-emp-id', selectHrClaimEmployee, q); }
function selectHrClaimEmployee(empId, closeMenu = true) { _selectDisciplinaryEmp('hr-claim', 'hr-claim-form-emp-id', empId, closeMenu); }
function toggleHrClaimEmpDropdown() { _toggleDisciplinaryEmpDropdown('hr-claim', renderHrClaimEmpDropdownList); }
function filterHrClaimEmpDropdown(val) { renderHrClaimEmpDropdownList(val); }

window.toggleHrClaimEmpDropdown = toggleHrClaimEmpDropdown;
window.filterHrClaimEmpDropdown = filterHrClaimEmpDropdown;
window.selectHrClaimEmployee = selectHrClaimEmployee;

if (!window._hrClaimEmpOutsideClickBound) {
    window._hrClaimEmpOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('hr-claim-emp-search-wrapper');
        const menu = document.getElementById('hr-claim-emp-dropdown-menu');
        if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
            menu.style.display = 'none';
        }
    });
}

function updateClaimPayrollImpactHint() {
    const typeVal = document.getElementById('hr-claim-form-type')?.value || 'fuel';
    const hintEl = document.getElementById('hr-claim-payroll-impact-hint');
    const amountEl = document.getElementById('hr-claim-form-amount');
    const dateLbl = document.getElementById('hr-claim-form-date-lbl');
    const receiptWrap = document.getElementById('hr-claim-form-receipt-wrap');
    const receiptLbl = document.getElementById('hr-claim-form-receipt-lbl');
    const receiptInp = document.getElementById('hr-claim-form-receipt');
    const reasonLbl = document.getElementById('hr-claim-form-reason-lbl');
    const reasonInp = document.getElementById('hr-claim-form-reason');

    const cfgMap = {
        fuel: {
            isDeduct: false,
            dateLbl: 'Expense Date',
            showReceipt: true,
            receiptLbl: 'Route / Fuel Slip #',
            receiptPh: 'e.g. Office to Studio / Slip #9821',
            reasonLbl: 'Trip / Fuel Details',
            reasonPh: 'Trip purpose, vehicle, or mileage details...'
        },
        travel: {
            isDeduct: false,
            dateLbl: 'Travel Date',
            showReceipt: true,
            receiptLbl: 'Destination / Ticket #',
            receiptPh: 'e.g. Lahore – Islamabad / Ticket #412',
            reasonLbl: 'Travel Purpose',
            reasonPh: 'Assignment, city coverage, or travel notes...'
        },
        mobile: {
            isDeduct: false,
            dateLbl: 'Billing Date',
            showReceipt: true,
            receiptLbl: 'Bill / Invoice #',
            receiptPh: 'e.g. Jazz / PTCL Bill #...',
            reasonLbl: 'Package Details',
            reasonPh: 'Monthly mobile package or internet note...'
        },
        food_bills: {
            isDeduct: true,
            dateLbl: 'Bill Date',
            showReceipt: true,
            receiptLbl: 'Canteen Slip #',
            receiptPh: 'e.g. CTS Slip #204',
            reasonLbl: 'CTS Bill Notes',
            reasonPh: 'Canteen meal / tea bill details...'
        },
        incentive: {
            isDeduct: false,
            dateLbl: 'Award Date',
            showReceipt: false,
            reasonLbl: 'Reason / Achievement',
            reasonPh: 'e.g. Outstanding ratings / monthly performance award...'
        },
        bonus: {
            isDeduct: false,
            dateLbl: 'Award Date',
            showReceipt: false,
            reasonLbl: 'Bonus Reason',
            reasonPh: 'e.g. Special project completion / management bonus...'
        },
        other: {
            isDeduct: false,
            dateLbl: 'Date',
            showReceipt: true,
            receiptLbl: 'Reference #',
            receiptPh: 'Slip or reference number...',
            reasonLbl: 'Details',
            reasonPh: 'Brief note for this allowance...'
        }
    };

    const cfg = cfgMap[typeVal] || cfgMap.other;

    if (hintEl) {
        if (cfg.isDeduct) {
            hintEl.style.background = 'rgba(239, 68, 68, 0.1)';
            hintEl.style.borderColor = 'rgba(239, 68, 68, 0.28)';
            hintEl.style.color = '#dc2626';
            hintEl.textContent = '− CTS Deduct';
        } else {
            hintEl.style.background = 'rgba(0, 179, 0, 0.1)';
            hintEl.style.borderColor = 'rgba(0, 179, 0, 0.25)';
            hintEl.style.color = '#008a00';
            hintEl.textContent = '+ Salary Add';
        }
    }
    if (amountEl) {
        amountEl.style.color = cfg.isDeduct ? '#dc2626' : '#008a00';
    }
    if (dateLbl) dateLbl.textContent = cfg.dateLbl;
    if (receiptWrap) {
        receiptWrap.style.display = cfg.showReceipt ? '' : 'none';
        if (!cfg.showReceipt && receiptInp) receiptInp.value = '';
    }
    if (cfg.showReceipt && receiptLbl) {
        receiptLbl.innerHTML = `${cfg.receiptLbl} <span style="font-weight: 500; text-transform: none; opacity: 0.75;">(Optional)</span>`;
    }
    if (cfg.showReceipt && receiptInp) receiptInp.placeholder = cfg.receiptPh;
    if (reasonLbl) reasonLbl.textContent = cfg.reasonLbl;
    if (reasonInp) reasonInp.placeholder = cfg.reasonPh;
}
window.updateClaimPayrollImpactHint = updateClaimPayrollImpactHint;

async function openAddClaimModal() {
    await populateHrEmployeeDropdowns();
    const today = new Date().toISOString().slice(0, 10);
    const month = today.slice(0, 7);

    const currentUser = AppState.currentUser || {};
    const isManager = currentUser.role === 'super_admin' || currentUser.role === 'admin' || currentUser.role === 'hr' || currentUser.role === 'hod' || !!(currentUser.can_manage_hr);

    const empWrapper = document.getElementById('hr-claim-form-emp-wrapper');
    const empMenu = document.getElementById('hr-claim-emp-dropdown-menu');
    const autoApproveWrapper = document.getElementById('hr-claim-form-auto-approve-wrapper');
    const autoApproveInput = document.getElementById('hr-claim-form-auto-approve');
    const modalTitle = document.getElementById('hr-claim-modal-title');
    const submitBtn = document.getElementById('hr-claim-modal-submit-btn');
    const typeSelect = document.getElementById('hr-claim-form-type');

    if (empMenu) empMenu.style.display = 'none';
    if (empWrapper) {
        empWrapper.style.display = isManager ? 'block' : 'none';
    }
    if (currentUser.id) {
        selectHrClaimEmployee(currentUser.id, false);
    }
    if (autoApproveWrapper) {
        autoApproveWrapper.style.display = isManager ? 'block' : 'none';
    }
    if (autoApproveInput) {
        autoApproveInput.checked = isManager;
    }
    if (modalTitle) {
        modalTitle.textContent = isManager ? "Add Allowance / CTS Bill" : "Submit Expense Claim";
    }
    if (submitBtn) {
        submitBtn.textContent = isManager ? "Save & Sync" : "Submit Claim";
    }

    if (typeSelect) {
        const incentiveOpt = typeSelect.querySelector('option[value="incentive"]');
        const bonusOpt = typeSelect.querySelector('option[value="bonus"]');
        if (incentiveOpt) incentiveOpt.style.display = isManager ? '' : 'none';
        if (bonusOpt) bonusOpt.style.display = isManager ? '' : 'none';
        if (!isManager && (typeSelect.value === 'incentive' || typeSelect.value === 'bonus')) {
            typeSelect.value = 'fuel';
        }
    }

    const dateInput = document.getElementById('hr-claim-form-date');
    const monthInput = document.getElementById('hr-claim-form-month');
    const amountInput = document.getElementById('hr-claim-form-amount');
    const receiptInput = document.getElementById('hr-claim-form-receipt');
    const reasonInput = document.getElementById('hr-claim-form-reason');

    if (dateInput) dateInput.value = today;
    if (monthInput) monthInput.value = month;
    if (amountInput) amountInput.value = '';
    if (receiptInput) receiptInput.value = '';
    if (reasonInput) reasonInput.value = '';

    updateClaimPayrollImpactHint();
    openModal('hr-add-claim-modal');
}

function updateClaimFormSalaryMonth() {
    const dateVal = document.getElementById('hr-claim-form-date')?.value;
    if (dateVal) {
        const monthInput = document.getElementById('hr-claim-form-month');
        if (monthInput) monthInput.value = dateVal.slice(0, 7);
    }
}

async function handleSaveClaimSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('hr-claim-form-emp-id')?.value;
    const claimType = document.getElementById('hr-claim-form-type')?.value || 'fuel';
    const amount = parseFloat(document.getElementById('hr-claim-form-amount')?.value) || 0;
    const claimDate = document.getElementById('hr-claim-form-date')?.value;
    const salaryMonth = document.getElementById('hr-claim-form-month')?.value;
    const receiptNo = document.getElementById('hr-claim-form-receipt')?.value.trim();
    const reason = document.getElementById('hr-claim-form-reason')?.value.trim();
    const autoApprove = document.getElementById('hr-claim-form-auto-approve')?.checked ? 1 : 0;

    if (!empId || amount <= 0 || !reason) {
        showToast("Please enter employee, valid amount, and purpose description.", "error");
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'add_claim',
                employee_id: empId,
                claim_type: claimType,
                amount: amount,
                claim_date: claimDate,
                salary_month: salaryMonth,
                receipt_no: receiptNo,
                reason: reason,
                auto_approve: autoApprove
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Allowance / Claim recorded successfully.", "success");
            closeModal('hr-add-claim-modal');
            await loadHrClaims();
            // If payroll tab is active, refresh payroll too
            if (typeof loadHrPayroll === 'function') loadHrPayroll();
        } else {
            showToast(data.message || "Failed to record claim.", "error");
        }
    } catch (err) {
        showToast("Network error submitting claim.", "error");
    }
}

async function handleUpdateClaimStatus(claimId, status) {
    let adminNotes = '';
    if (status === 'rejected') {
        const input = await showPromptDialog({
            title: "Reject Allowance / Claim",
            message: "Please state the reason for rejecting this claim (optional):",
            placeholder: "e.g. Exceeded policy cap, missing receipt...",
            confirmText: "Reject Claim"
        });
        if (input === null) return;
        adminNotes = input;
    } else if (status === 'waived') {
        const input = await showPromptDialog({
            title: "Waive Off Entry",
            message: "Waiving off will remove this entry from unpaid Payroll immediately. Add an optional note:",
            placeholder: "e.g. Waived by Management / Entered in error",
            confirmText: "Confirm Waive Off"
        });
        if (input === null) return;
        adminNotes = input;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_claim_status',
                claim_id: claimId,
                status: status,
                admin_notes: adminNotes
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Claim status updated to ${status}.`, "success");
            await loadHrClaims();
            if (typeof loadHrPayroll === 'function') loadHrPayroll();
        } else {
            showToast(data.message || "Failed to update claim status.", "error");
        }
    } catch (err) {
        showToast("Network error updating claim status.", "error");
    }
}

async function handleDeleteClaim(claimId) {
    const confirmed = await showConfirmDialog({
        title: "Delete Allowance / Claim",
        message: "Are you sure you want to delete this allowance / claim entry?",
        detail: "This entry will be deleted and will no longer be considered in payroll calculations.",
        confirmText: "Delete Entry",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_claim', claim_id: claimId })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Claim entry deleted.", "info");
            await loadHrClaims();
            if (typeof loadHrPayroll === 'function') loadHrPayroll();
        } else {
            showToast(data.message || "Failed to delete claim.", "error");
        }
    } catch (err) {
        showToast("Network error deleting claim.", "error");
    }
}



// ================= 3. COMPANY NOTICE BOARD =================

async function loadHrNotices() {
    const feed = document.getElementById('hr-notices-feed');
    if (!feed) return;

    try {
        const res = await fetch('api/hr.php?action=get_notices');
        const data = await res.json();

        if (data.success) {
            HrState.notices = data.notices || [];
            applyNoticesClientFilters();
        } else {
            feed.innerHTML = `<div style="text-align: center; color: #ef4444; padding: 30px; grid-column: 1 / -1;">${escapeHtml(data.message || 'Error loading notices')}</div>`;
        }
    } catch (err) {
        feed.innerHTML = `<div style="text-align: center; color: #ef4444; padding: 30px; grid-column: 1 / -1;">Network error loading notices.</div>`;
    }
}

function applyNoticesClientFilters() {
    const search = (document.getElementById('hr-notice-search')?.value || '').toLowerCase().trim();
    const dept = (document.getElementById('hr-notice-dept-filter')?.value || '').toLowerCase().trim();
    const priority = document.getElementById('hr-notice-priority-filter')?.value || 'all';

    const resetBtn = document.getElementById('hr-notice-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || priority !== 'all');
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.notices || [];

    if (priority && priority !== 'all') {
        list = list.filter(n => (n.priority || '').toLowerCase() === priority.toLowerCase());
    }

    if (dept) {
        list = list.filter(n => {
            const dName = (n.target_department_name || '').toLowerCase();
            return !n.target_department_id || dName === dept || String(n.target_department_id) === dept;
        });
    }

    if (search) {
        list = list.filter(n => {
            return (n.title && n.title.toLowerCase().includes(search)) ||
                   (n.message && n.message.toLowerCase().includes(search)) ||
                   (n.posted_by_name && n.posted_by_name.toLowerCase().includes(search));
        });
    }

    const countLabel = document.getElementById('hr-notices-count-label');
    if (countLabel) {
        countLabel.textContent = `Showing ${list.length} notice(s)`;
    }

    renderNoticesFeed(list);
}

function resetNoticesFilters() {
    if (document.getElementById('hr-notice-search')) document.getElementById('hr-notice-search').value = '';
    if (document.getElementById('hr-notice-dept-filter')) document.getElementById('hr-notice-dept-filter').value = '';
    if (document.getElementById('hr-notice-priority-filter')) document.getElementById('hr-notice-priority-filter').value = 'all';
    applyNoticesClientFilters();
}

function renderNoticesFeed(notices) {
    const feed = document.getElementById('hr-notices-feed');
    if (!feed) return;

    if (!notices || notices.length === 0) {
        feed.innerHTML = `
            <div style="text-align: center; padding: 60px 20px; color: var(--text-muted); grid-column: 1 / -1; width: 100%;">
                <div style="font-size: 42px; margin-bottom: 12px;">📢</div>
                <div style="font-weight: 800; font-size: 17px; color: var(--text-main);">No Company Notices Posted</div>
                <div style="font-size: 13px; color: var(--text-muted); margin-top: 6px;">Click "+ Post Announcement" above to broadcast a new update.</div>
            </div>
        `;
        return;
    }

    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));

    const priorityThemes = {
        urgent: { label: '🚨 Urgent / Important', bg: 'rgba(239, 68, 68, 0.08)', border: '#ef4444', text: '#ef4444' },
        holiday: { label: '🎉 Holiday Schedule', bg: 'rgba(16, 185, 129, 0.08)', border: '#10b981', text: '#10b981' },
        event: { label: '🏆 Company Event', bg: 'rgba(139, 92, 246, 0.08)', border: '#8b5cf6', text: '#8b5cf6' },
        normal: { label: '📢 General Notice', bg: 'rgba(14, 165, 233, 0.08)', border: '#0ea5e9', text: '#0ea5e9' }
    };

    let html = '';
    notices.forEach(n => {
        const theme = priorityThemes[n.priority] || priorityThemes.normal;
        const hasAttach = !!n.attachment_path;
        const isPdf = hasAttach && (n.attachment_path.toLowerCase().endsWith('.pdf') || (n.attachment_name && n.attachment_name.toLowerCase().endsWith('.pdf')));
        const isImg = hasAttach && (n.attachment_path.match(/\.(jpg|jpeg|png|webp|gif)$/i) || (n.attachment_name && n.attachment_name.match(/\.(jpg|jpeg|png|webp|gif)$/i)));
        const attachIcon = isPdf ? '📕' : (isImg ? '🖼️' : '📄');

        html += `
            <div class="worksheet-card" style="border-left: 4px solid ${theme.border}; background: var(--bg-card); display: flex; flex-direction: column; justify-content: space-between; border-radius: var(--radius-md); box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 10px;">
                        <span style="font-size: 11px; font-weight: 800; color: ${theme.text}; background: ${theme.bg}; padding: 3px 8px; border-radius: 4px;">
                            ${theme.label}
                        </span>
                        ${n.target_department_name ? `<span style="font-size: 11.5px; color: var(--text-muted); font-weight: 600;">🏢 ${escapeHtml(n.target_department_name)}</span>` : '<span style="font-size: 11.5px; color: var(--text-muted); font-weight: 600;">🏢 All Departments</span>'}
                    </div>

                    <h3 style="font-size: 16px; font-weight: 800; color: var(--text-main); margin-bottom: 8px; line-height: 1.35;">
                        ${escapeHtml(n.title)}
                    </h3>

                    <p style="font-size: 13px; color: var(--text-muted); line-height: 1.55; white-space: pre-line; margin-bottom: 12px;">
                        ${escapeHtml(n.message)}
                    </p>

                    ${hasAttach ? `
                    <div style="margin-top: 10px; margin-bottom: 14px; padding: 10px 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px; overflow: hidden; min-width: 0;">
                            <span style="font-size: 20px; flex-shrink: 0;">${attachIcon}</span>
                            <div style="overflow: hidden; min-width: 0;">
                                <div style="font-size: 12.5px; font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    ${escapeHtml(n.attachment_name || 'Official Attachment')}
                                </div>
                                <div style="font-size: 11px; color: var(--text-muted);">${isPdf ? 'PDF Document' : (isImg ? 'Image Attachment' : 'Attached File')}</div>
                            </div>
                        </div>
                        <a href="${escapeHtml(n.attachment_path)}" target="_blank" download="${escapeHtml(n.attachment_name || 'attachment')}" class="btn btn-outline" style="padding: 5px 11px; font-size: 11.5px; font-weight: 700; text-decoration: none; white-space: nowrap; flex-shrink: 0; display: inline-flex; align-items: center; gap: 5px;" title="Download Attachment">
                            <span>⬇️</span> Download
                        </a>
                    </div>
                    ` : ''}
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 10px; margin-top: auto; font-size: 11.5px; color: var(--text-dim);">
                    <div>
                        Posted by <b>${escapeHtml(n.posted_by_name || 'Admin')}</b> • ${escapeHtml(n.created_at || '')}
                    </div>
                    ${isAdmin ? `
                    <button type="button" class="btn-icon-del" style="padding: 3px 6px;" onclick="handleDeleteNotice(${n.id})" title="Archive Notice">🗑️</button>
                    ` : ''}
                </div>
            </div>
        `;
    });

    feed.innerHTML = html;
}

function handleNoticeFileSelected(input) {
    const display = document.getElementById('hr-notice-file-display');
    const info = document.getElementById('hr-notice-file-info');
    if (!input.files || input.files.length === 0) {
        if (display) {
            display.innerHTML = `
                <span style="font-size: 20px; display: block; margin-bottom: 4px;">📄</span>
                <span style="font-size: 12.5px; font-weight: 700; color: var(--primary);">Choose File (PDF, DOCX, Images)</span>
                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Max 25MB • Circulars, policies, memos</div>
            `;
        }
        if (info) info.textContent = 'Optional';
        return;
    }

    const file = input.files[0];
    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
    const isPdf = file.name.toLowerCase().endsWith('.pdf');
    const icon = isPdf ? '📕' : (file.type && file.type.startsWith('image/') ? '🖼️' : '📄');

    if (display) {
        display.innerHTML = `
            <div style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                <span style="font-size: 22px;">${icon}</span>
                <div style="text-align: left; max-width: 280px; overflow: hidden;">
                    <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(file.name)}</div>
                    <div style="font-size: 11px; color: var(--text-muted);">${sizeMb} MB</div>
                </div>
                <button type="button" class="btn btn-outline" style="margin-left: 8px; padding: 3px 8px; font-size: 11px; color: #ef4444;" onclick="event.stopPropagation(); clearNoticeAttachment();">✕ Remove</button>
            </div>
        `;
    }
    if (info) info.textContent = `Attached: ${file.name}`;
}

function clearNoticeAttachment() {
    const input = document.getElementById('hr-notice-file');
    if (input) input.value = '';
    handleNoticeFileSelected(input || { files: [] });
}

function openCreateNoticeModal() {
    populateHrEmployeeDropdowns();
    document.getElementById('hr-notice-title').value = '';
    document.getElementById('hr-notice-message').value = '';
    document.getElementById('hr-notice-priority').value = 'normal';
    clearNoticeAttachment();
    openModal('hr-create-notice-modal');
}

async function handleSaveNoticeSubmit(e) {
    if (e) e.preventDefault();

    const title = document.getElementById('hr-notice-title')?.value.trim();
    const message = document.getElementById('hr-notice-message')?.value.trim();
    const priority = document.getElementById('hr-notice-priority')?.value || 'normal';
    const targetDeptId = document.getElementById('hr-notice-target-dept')?.value;
    const fileInput = document.getElementById('hr-notice-file');

    if (!title || !message) {
        showToast("Please enter title and announcement content.", "error");
        return;
    }

    const formData = new FormData();
    formData.append('action', 'save_notice');
    formData.append('title', title);
    formData.append('message', message);
    formData.append('priority', priority);
    if (targetDeptId) formData.append('target_department_id', targetDeptId);

    if (fileInput && fileInput.files && fileInput.files[0]) {
        formData.append('attachment', fileInput.files[0]);
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            showToast("Announcement broadcasted successfully.", "success");
            closeModal('hr-create-notice-modal');
            await fetchHrOverview();
            await loadHrNotices();
        } else {
            showToast(data.message || "Failed to post notice.", "error");
        }
    } catch (err) {
        showToast("Network error broadcasting notice.", "error");
    }
}

async function handleDeleteNotice(noticeId) {
    const confirmed = await showConfirmDialog({
        title: "Archive Company Notice",
        message: "Are you sure you want to archive this notice?",
        detail: "The notice will no longer be active on employee notice boards.",
        confirmText: "Archive Notice",
        cancelText: "Cancel",
        type: "warning",
        icon: "📢"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_notice', notice_id: noticeId })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Notice archived.", "info");
            await fetchHrOverview();
            await loadHrNotices();
        } else {
            showToast(data.message || "Failed to archive notice.", "error");
        }
    } catch (err) {
        showToast("Network error archiving notice.", "error");
    }
}


// ================= 4. DISCIPLINARY & SHOW CAUSE INQUIRY CENTER =================

function switchDisciplinarySubView(view) {
    HrState.disciplinarySubTab = view || 'showcause';
    const scView = document.getElementById('hr-disc-view-showcause');
    const finesView = document.getElementById('hr-disc-view-fines');
    const btnSc = document.getElementById('hr-disc-tab-btn-showcause');
    const btnFines = document.getElementById('hr-disc-tab-btn-fines');
    const scCountChip = document.getElementById('hr-sc-count-label');
    const finesCountChip = document.getElementById('hr-fines-count-label');
    const scBadge = document.getElementById('hr-sc-pending-badge');
    const finesBadge = document.getElementById('hr-fines-count-badge');

    if (view === 'fines') {
        if (scView) scView.style.display = 'none';
        if (finesView) finesView.style.display = 'block';
        if (scCountChip) scCountChip.style.display = 'none';
        if (finesCountChip) finesCountChip.style.display = 'inline-flex';

        if (btnSc) {
            btnSc.style.background = 'transparent';
            btnSc.style.color = 'var(--text-muted)';
            btnSc.style.boxShadow = 'none';
        }
        if (scBadge) {
            scBadge.style.background = 'rgba(148, 163, 184, 0.18)';
            scBadge.style.color = 'var(--text-muted)';
        }
        if (btnFines) {
            btnFines.style.background = '#dc2626';
            btnFines.style.color = '#ffffff';
            btnFines.style.boxShadow = '0 1px 2px rgba(220, 38, 38, 0.28)';
        }
        if (finesBadge) {
            finesBadge.style.background = 'rgba(255,255,255,0.28)';
            finesBadge.style.color = '#ffffff';
        }
        loadHrFines();
    } else {
        if (scView) scView.style.display = 'block';
        if (finesView) finesView.style.display = 'none';
        if (scCountChip) scCountChip.style.display = 'inline-flex';
        if (finesCountChip) finesCountChip.style.display = 'none';

        if (btnSc) {
            btnSc.style.background = '#d97706';
            btnSc.style.color = '#ffffff';
            btnSc.style.boxShadow = '0 1px 2px rgba(217, 119, 6, 0.28)';
        }
        if (scBadge) {
            scBadge.style.background = 'rgba(255,255,255,0.28)';
            scBadge.style.color = '#ffffff';
        }
        if (btnFines) {
            btnFines.style.background = 'transparent';
            btnFines.style.color = 'var(--text-muted)';
            btnFines.style.boxShadow = 'none';
        }
        if (finesBadge) {
            finesBadge.style.background = 'rgba(148, 163, 184, 0.18)';
            finesBadge.style.color = 'var(--text-muted)';
        }
        loadHrShowCauseNotices();
    }
}

// Reusable Searchable Employee Picker Helpers for Show Cause & Direct Fine Modals
function _renderDisciplinaryEmpList(prefix, hiddenId, selectFn, searchQuery = '') {
    const listEl = document.getElementById(`${prefix}-emp-dropdown-list`);
    if (!listEl) return;

    const employees = AppState.employees || [];
    const selectedId = String(document.getElementById(hiddenId)?.value || '');
    const q = String(searchQuery || '').toLowerCase().trim();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');

    const matches = employees.filter(emp => {
        if (!q) return true;
        const name = (emp.name || '').toLowerCase();
        const code = (emp.emp_code || '').toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const desig = (emp.designation || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        return name.includes(q) || code.includes(q) || (cleanQ && cleanCode.includes(cleanQ)) || desig.includes(q) || dept.includes(q);
    });

    if (matches.length === 0) {
        listEl.innerHTML = `<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employees found</div>`;
        return;
    }

    listEl.innerHTML = '';
    matches.slice(0, 80).forEach(emp => {
        const isSelected = String(emp.id) === selectedId;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = 'display: flex; align-items: center; gap: 9px; padding: 7px 10px; border-radius: 7px; cursor: pointer; font-size: 12.5px;';

        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">`
            : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 11px; flex-shrink: 0;">${escapeHtml(initial)}</div>`;
        const codeChip = emp.emp_code ? `<span style="font-size: 10px; font-weight: 700; color: var(--primary); background: rgba(16, 185, 129, 0.1); padding: 1px 5px; border-radius: 4px; margin-left: 4px;">${escapeHtml(emp.emp_code)}</span>` : '';

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}${codeChip}</div>
                <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-weight: 800; font-size: 13px;">✓</span>' : ''}
        `;
        item.onclick = () => selectFn(emp.id, true);
        listEl.appendChild(item);
    });
}

function _selectDisciplinaryEmp(prefix, hiddenId, empId, closeMenu = true) {
    const hiddenInput = document.getElementById(hiddenId);
    const selectedLabel = document.getElementById(`${prefix}-emp-selected-name`);
    const avatarEl = document.getElementById(`${prefix}-emp-avatar`);
    const menu = document.getElementById(`${prefix}-emp-dropdown-menu`);

    const employees = AppState.employees || [];
    const emp = employees.find(e => String(e.id) === String(empId)) || null;

    if (hiddenInput) hiddenInput.value = emp ? emp.id : (empId || '');
    if (selectedLabel) {
        if (emp) {
            selectedLabel.textContent = `${emp.name}${emp.designation ? ' — ' + emp.designation : ''}`;
        } else {
            selectedLabel.textContent = 'Select employee...';
        }
    }
    if (avatarEl) {
        if (emp && emp.avatar) {
            avatarEl.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}">`;
        } else if (emp && emp.name) {
            avatarEl.textContent = emp.name.charAt(0).toUpperCase();
        } else {
            avatarEl.textContent = '👤';
        }
    }
    if (closeMenu && menu) menu.style.display = 'none';
}

function _toggleDisciplinaryEmpDropdown(prefix, renderFn) {
    const menu = document.getElementById(`${prefix}-emp-dropdown-menu`);
    const input = document.getElementById(`${prefix}-emp-search-input`);
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    if (isOpen) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            renderFn('');
            setTimeout(() => input.focus(), 30);
        }
    }
}

function renderHrScEmpDropdownList(q = '') { _renderDisciplinaryEmpList('hr-sc', 'hr-sc-form-emp-id', selectHrScEmployee, q); }
function selectHrScEmployee(empId, closeMenu = true) { _selectDisciplinaryEmp('hr-sc', 'hr-sc-form-emp-id', empId, closeMenu); }
function toggleHrScEmpDropdown() { _toggleDisciplinaryEmpDropdown('hr-sc', renderHrScEmpDropdownList); }
function filterHrScEmpDropdown(val) { renderHrScEmpDropdownList(val); }

function renderHrFineEmpDropdownList(q = '') { _renderDisciplinaryEmpList('hr-fine', 'hr-fine-form-emp-id', selectHrFineEmployee, q); }
function selectHrFineEmployee(empId, closeMenu = true) { _selectDisciplinaryEmp('hr-fine', 'hr-fine-form-emp-id', empId, closeMenu); }
function toggleHrFineEmpDropdown() { _toggleDisciplinaryEmpDropdown('hr-fine', renderHrFineEmpDropdownList); }
function filterHrFineEmpDropdown(val) { renderHrFineEmpDropdownList(val); }

window.toggleHrScEmpDropdown = toggleHrScEmpDropdown;
window.filterHrScEmpDropdown = filterHrScEmpDropdown;
window.selectHrScEmployee = selectHrScEmployee;
window.toggleHrFineEmpDropdown = toggleHrFineEmpDropdown;
window.filterHrFineEmpDropdown = filterHrFineEmpDropdown;
window.selectHrFineEmployee = selectHrFineEmployee;

if (!window._hrDisciplinaryEmpOutsideClickBound) {
    window._hrDisciplinaryEmpOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        ['hr-sc', 'hr-fine'].forEach(prefix => {
            const wrapper = document.getElementById(`${prefix}-emp-search-wrapper`);
            const menu = document.getElementById(`${prefix}-emp-dropdown-menu`);
            if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
                menu.style.display = 'none';
            }
        });
    });
}

async function refreshDisciplinaryCenter() {
    await Promise.all([loadHrShowCauseNotices(), loadHrFines()]);
}

function stepDiscMonth(view, delta) {
    const inputId = view === 'fines' ? 'hr-fines-month-filter' : 'hr-sc-month-filter';
    const input = document.getElementById(inputId);
    if (!input) return;
    const val = input.value || new Date().toISOString().slice(0, 7);
    const [y, m] = val.split('-').map(Number);
    const d = new Date(y, (m - 1) + delta, 1);
    input.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    const wrap = document.getElementById(view === 'fines' ? 'hr-fines-table-wrap' : 'hr-sc-table-wrap');
    if (typeof triggerDateTransition === 'function' && wrap) {
        triggerDateTransition(wrap, input.closest('.att-date-stepper'), delta);
    }
    if (view === 'fines') loadHrFines();
    else loadHrShowCauseNotices();
}
window.stepDiscMonth = stepDiscMonth;

function clearShowCauseSearch() {
    const el = document.getElementById('hr-sc-search');
    if (el) { el.value = ''; el.focus(); }
    applyShowCauseClientFilters();
}
window.clearShowCauseSearch = clearShowCauseSearch;

function clearFinesSearch() {
    const el = document.getElementById('hr-fines-search');
    if (el) { el.value = ''; el.focus(); }
    applyFinesClientFilters();
}
window.clearFinesSearch = clearFinesSearch;

async function loadHrShowCauseNotices() {
    const tbody = document.getElementById('hr-sc-table-body');
    if (!tbody) return;
    const tableWrap = document.getElementById('hr-sc-table-wrap');
    if (tableWrap && HrState.showCauseNotices && !tbody.querySelector('.ws-skel-row')) {
        tableWrap.classList.add('dp-date-loading');
    }

    const monthFilter = document.getElementById('hr-sc-month-filter')?.value || '';
    const statusFilter = document.getElementById('hr-sc-status-filter')?.value || 'all';
    const catFilter = document.getElementById('hr-sc-cat-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-sc-emp-filter')?.value || '';

    let url = `api/hr.php?action=get_show_cause_notices&status=${encodeURIComponent(statusFilter)}&violation_category=${encodeURIComponent(catFilter)}`;
    if (monthFilter) url += `&month=${encodeURIComponent(monthFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (data.success) {
            HrState.showCauseNotices = data.notices || [];

            const stats = data.stats || {};
            const statTotalEl = document.getElementById('hr-sc-stat-total');
            const statSubEl = document.getElementById('hr-sc-stat-sub');
            const pendingBadgeEl = document.getElementById('hr-sc-pending-badge');

            if (statTotalEl) statTotalEl.textContent = `${stats.total_notices || 0}`;
            if (statSubEl) statSubEl.textContent = `${stats.pending_reply_count || 0} awaiting reply · ${stats.under_review_count || 0} under review`;
            if (pendingBadgeEl) pendingBadgeEl.textContent = `${(stats.pending_reply_count || 0) + (stats.under_review_count || 0)}`;

            applyShowCauseClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading notices')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading show cause notices.</td></tr>`;
    } finally {
        if (typeof finishDateTransition === 'function' && tableWrap) finishDateTransition(tableWrap);
        else if (tableWrap) tableWrap.classList.remove('dp-date-loading');
    }
}

function applyShowCauseClientFilters() {
    const searchEl = document.getElementById('hr-sc-search');
    const search = (searchEl?.value || '').toLowerCase().trim();
    const clearBtn = document.getElementById('hr-sc-search-clear');
    if (clearBtn) clearBtn.style.display = (searchEl && searchEl.value.length > 0) ? 'inline-flex' : 'none';
    const dept = (document.getElementById('hr-sc-dept-filter')?.value || '').toLowerCase().trim();
    const status = document.getElementById('hr-sc-status-filter')?.value || 'all';
    const cat = document.getElementById('hr-sc-cat-filter')?.value || 'all';
    const month = document.getElementById('hr-sc-month-filter')?.value || '';
    const empId = document.getElementById('hr-sc-emp-filter')?.value || '';

    const currentMonth = new Date().toISOString().slice(0, 7);
    const resetBtn = document.getElementById('hr-sc-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || status !== 'all' || cat !== 'all' || (month && month !== currentMonth));
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.showCauseNotices || [];

    if (dept) {
        list = list.filter(n => {
            const dName = (n.department_name || '').toLowerCase();
            return dName === dept || (n.department_id && String(n.department_id) === dept);
        });
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(n => {
            const empCode = (n.emp_code || '').toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            return (n.employee_name && n.employee_name.toLowerCase().includes(search)) ||
                   (empCode && empCode.includes(search)) ||
                   (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                   (n.title && n.title.toLowerCase().includes(search)) ||
                   (n.allegation_details && n.allegation_details.toLowerCase().includes(search)) ||
                   (n.employee_reply && n.employee_reply.toLowerCase().includes(search)) ||
                   (n.violation_category && n.violation_category.toLowerCase().includes(search)) ||
                   (n.status && n.status.toLowerCase().includes(search));
        });
    }

    renderShowCauseTable(list);
}

function resetShowCauseFilters() {
    const currentMonth = new Date().toISOString().slice(0, 7);
    if (document.getElementById('hr-sc-search')) document.getElementById('hr-sc-search').value = '';
    if (document.getElementById('hr-sc-dept-filter')) document.getElementById('hr-sc-dept-filter').value = '';
    if (document.getElementById('hr-sc-status-filter')) document.getElementById('hr-sc-status-filter').value = 'all';
    if (document.getElementById('hr-sc-cat-filter')) document.getElementById('hr-sc-cat-filter').value = 'all';
    if (document.getElementById('hr-sc-month-filter')) document.getElementById('hr-sc-month-filter').value = currentMonth;
    if (document.getElementById('hr-sc-emp-filter')) document.getElementById('hr-sc-emp-filter').value = '';
    loadHrShowCauseNotices();
}

function formatInquiryContent(text) {
    if (!text) return '';
    let str = String(text);
    // Escape HTML first to prevent XSS
    str = escapeHtml(str);
    // Markdown bold: **bold** or __bold__
    str = str.replace(/\*\*(.*?)\*\*/g, '<strong style="font-weight: 700; color: inherit;">$1</strong>');
    str = str.replace(/__(.*?)__/g, '<strong style="font-weight: 700; color: inherit;">$1</strong>');
    // Markdown italics: *italic* or _italic_
    str = str.replace(/(^|[^\*])\*([^\*\n]+)\*([^\*]|$)/g, '$1<em>$2</em>$3');
    return str;
}

function renderShowCauseTable(notices) {
    const tbody = document.getElementById('hr-sc-table-body');
    const countLabel = document.getElementById('hr-sc-count-label');
    if (!tbody) return;

    if (countLabel) {
        countLabel.textContent = `Showing ${notices.length} notice(s)`;
    }

    const currentUserId = AppState.currentUser ? AppState.currentUser.id : null;
    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));
    const isHod = AppState.currentUser && (AppState.currentUser.role === 'hod' || (AppState.currentUser.designation && AppState.currentUser.designation.toLowerCase().includes('hod')));
    const canManage = (isAdmin || isHod);

    if (!notices || notices.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="disc-empty-state">
                    <div class="disc-empty-ico">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    </div>
                    <div style="font-weight: 700; font-size: 13.5px; color: var(--text-main);">No Show Cause Notices</div>
                </td>
            </tr>
        `;
        return;
    }

    const categoryBadges = {
        late_arrival: { label: '⏱️ Late Arrival', bg: 'rgba(245, 158, 11, 0.12)', color: '#b45309', border: 'rgba(245, 158, 11, 0.25)' },
        unauthorized_absence: { label: '🚫 Absence', bg: 'rgba(239, 68, 68, 0.1)', color: '#dc2626', border: 'rgba(239, 68, 68, 0.25)' },
        sop_violation: { label: '⚠️ Policy Breach', bg: 'rgba(139, 92, 246, 0.1)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.25)' },
        negligence: { label: '⚠️ Negligence', bg: 'rgba(249, 115, 22, 0.1)', color: '#c2410c', border: 'rgba(249, 115, 22, 0.25)' },
        misconduct: { label: '🛑 Misconduct', bg: 'rgba(220, 38, 38, 0.1)', color: '#b91c1c', border: 'rgba(220, 38, 38, 0.28)' },
        other: { label: '📝 Incident', bg: 'rgba(100, 116, 139, 0.1)', color: '#475569', border: 'rgba(100, 116, 139, 0.25)' }
    };

    let html = '';
    notices.forEach(n => {
        const catBadge = categoryBadges[n.violation_category] || categoryBadges.sop_violation;
        const avatarInitial = n.employee_name ? n.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = n.employee_avatar
            ? `<img src="${escapeHtml(n.employee_avatar)}" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(n.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:30px;height:30px;font-size:12px;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 30px; height: 30px; font-size: 12px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        // Crisp bordered status badge
        let statusBadge = '';
        if (n.status === 'pending_reply') {
            statusBadge = `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: rgba(245, 158, 11, 0.12); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.3);">⏳ Awaiting Reply</span>`;
        } else if (n.status === 'under_review') {
            statusBadge = `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: rgba(37, 99, 235, 0.1); color: #1d4ed8; border: 1px solid rgba(37, 99, 235, 0.25);">🔍 Under Review</span>`;
        } else if (n.status === 'satisfied_closed') {
            statusBadge = `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: rgba(16, 185, 129, 0.12); color: #047857; border: 1px solid rgba(16, 185, 129, 0.3);">✅ Cleared</span>`;
        } else if (n.status === 'fine_issued') {
            statusBadge = `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: rgba(239, 68, 68, 0.1); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.28);">⚖️ Fine PKR ${Math.round(parseFloat(n.fine_amount || 0)).toLocaleString('en-US')}</span>`;
        }

        // Employee explanation column preview
        let replyHtml = '';
        if (n.employee_reply) {
            replyHtml = `
                <div style="font-size: 11.5px; color: var(--text-main); line-height: 1.4; white-space: pre-line; word-break: break-word; max-height: 48px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(n.employee_reply)}">
                    ${formatInquiryContent(n.employee_reply)}
                </div>
            `;
            if (n.reply_attachment_path) {
                replyHtml += `
                    <div style="margin-top: 4px;">
                        <a href="${escapeHtml(n.reply_attachment_path)}" target="_blank" download style="display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 700; color: #2563eb; text-decoration: none; background: rgba(37, 99, 235, 0.08); border: 1px solid rgba(37, 99, 235, 0.2); padding: 1px 6px; border-radius: 4px;">
                            📎 ${escapeHtml(n.reply_attachment_name || 'Proof')}
                        </a>
                    </div>
                `;
            }
        } else {
            replyHtml = `<span style="color: var(--text-muted); font-size: 11.5px; font-style: italic;">Pending response</span>`;
        }

        // Combined Dates & Deadline cell
        const isOverdue = n.deadline_date && n.status === 'pending_reply' && new Date(n.deadline_date) < new Date(new Date().toDateString());
        const datesHtml = `
            <div style="font-size: 12px; font-weight: 700; color: var(--text-main); white-space: nowrap;">${escapeHtml(n.notice_date || '-')}</div>
            <div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap; margin-top: 1px;">Incident: ${escapeHtml(n.incident_date || '-')}</div>
            ${n.deadline_date ? `<div style="font-size: 10.5px; font-weight: 700; color: ${isOverdue ? '#dc2626' : '#0284c7'}; white-space: nowrap; margin-top: 2px;">Due: ${escapeHtml(n.deadline_date)}${isOverdue ? ' ⚠️' : ''}</div>` : ''}
        `;

        // Actions
        const isMyNotice = (currentUserId && n.employee_id == currentUserId);
        let buttons = [];

        if (n.status === 'pending_reply' && (isMyNotice || canManage)) {
            buttons.push(`
                <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 700; color: #2563eb; border-color: rgba(37, 99, 235, 0.35); background: rgba(37, 99, 235, 0.06); white-space: nowrap;" onclick="openShowCauseReplyModal(${n.id})" title="Submit employee explanation">
                    ✍️ Reply
                </button>
            `);
        }

        if (n.status === 'under_review' && canManage) {
            buttons.push(`
                <button type="button" class="btn" style="padding: 3px 8px; font-size: 11px; font-weight: 700; background: #d97706; color: #fff; border: 1px solid #b45309; white-space: nowrap;" onclick="openShowCauseDecideModal(${n.id})" title="Review response and decide">
                    ⚖️ Decide
                </button>
            `);
        }

        buttons.push(`
            <button type="button" class="btn btn-outline" style="padding: 3px 7px; font-size: 11px; white-space: nowrap;" onclick="viewShowCauseDetails(${n.id})" title="View full inquiry record">
                👁️
            </button>
        `);

        if (isAdmin && n.status === 'pending_reply') {
            buttons.push(`
                <button type="button" class="btn-icon-del" style="padding: 3px 6px;" onclick="handleDeleteShowCause(${n.id})" title="Delete pending inquiry">🗑️</button>
            `);
        }

        const actionHtml = `<div style="display: inline-flex; gap: 4px; justify-content: center; align-items: center; flex-wrap: nowrap;">${buttons.join('')}</div>`;

        html += `
            <tr>
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main);">${escapeHtml(n.employee_name)}</div>
                            <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(n.employee_designation || 'Staff')} • ${escapeHtml(n.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <span style="display: inline-block; padding: 2px 7px; border-radius: 10px; font-size: 10.5px; font-weight: 700; background: ${catBadge.bg}; color: ${catBadge.color}; border: 1px solid ${catBadge.border}; margin-bottom: 3px;">
                        ${catBadge.label}
                    </span>
                    <div style="font-size: 12.5px; font-weight: 700; color: var(--text-main); line-height: 1.3;">${escapeHtml(n.title)}</div>
                    <div style="font-size: 11.5px; color: var(--text-muted); line-height: 1.35; margin-top: 2px; max-height: 34px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(n.allegation_details)}">
                        ${formatInquiryContent(n.allegation_details)}
                    </div>
                </td>
                <td>${datesHtml}</td>
                <td>${replyHtml}</td>
                <td style="text-align: center; white-space: nowrap;">${statusBadge}</td>
                <td style="text-align: center; white-space: nowrap;">${actionHtml}</td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

async function openIssueShowCauseModal() {
    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));
    const isHod = AppState.currentUser && (AppState.currentUser.role === 'hod' || (AppState.currentUser.designation && AppState.currentUser.designation.toLowerCase().includes('hod')));
    if (!isAdmin && !isHod) {
        showToast("Access denied: Only Admins, HR and HODs can issue show cause notices.", "error");
        return;
    }

    await populateHrEmployeeDropdowns();
    const scMenu = document.getElementById('hr-sc-emp-dropdown-menu');
    if (scMenu) scMenu.style.display = 'none';

    const today = new Date().toISOString().slice(0, 10);
    const deadlineDefault = new Date(Date.now() + 2 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);

    const noticeDateInput = document.getElementById('hr-sc-form-notice-date');
    const incidentDateInput = document.getElementById('hr-sc-form-incident-date');
    const deadlineInput = document.getElementById('hr-sc-form-deadline');
    const titleInput = document.getElementById('hr-sc-form-title');
    const detailsInput = document.getElementById('hr-sc-form-details');
    const catInput = document.getElementById('hr-sc-form-category');

    if (noticeDateInput) noticeDateInput.value = today;
    if (incidentDateInput) incidentDateInput.value = today;
    if (deadlineInput) deadlineInput.value = deadlineDefault;
    if (titleInput) titleInput.value = '';
    if (detailsInput) detailsInput.value = '';
    if (catInput) catInput.value = 'sop_violation';

    openModal('hr-issue-showcause-modal');
}

async function handleIssueShowCauseSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('hr-sc-form-emp-id')?.value;
    const noticeDate = document.getElementById('hr-sc-form-notice-date')?.value;
    const incidentDate = document.getElementById('hr-sc-form-incident-date')?.value;
    const deadlineDate = document.getElementById('hr-sc-form-deadline')?.value;
    const category = document.getElementById('hr-sc-form-category')?.value;
    const title = document.getElementById('hr-sc-form-title')?.value.trim();
    const details = document.getElementById('hr-sc-form-details')?.value.trim();

    if (!empId) {
        showToast("Please select an employee.", "error");
        return;
    }
    if (!title) {
        showToast("Please enter a notice subject / title.", "error");
        return;
    }
    if (!details) {
        showToast("Please provide allegation / incident details.", "error");
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'issue_show_cause',
                employee_id: empId,
                notice_date: noticeDate,
                incident_date: incidentDate,
                deadline_date: deadlineDate,
                violation_category: category,
                title: title,
                allegation_details: details
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Show Cause Notice issued successfully.", "success");
            closeModal('hr-issue-showcause-modal');
            await loadHrShowCauseNotices();
        } else {
            showToast(data.message || "Failed to issue show cause notice.", "error");
        }
    } catch (err) {
        showToast("Network error issuing show cause notice.", "error");
    }
}

function openShowCauseReplyModal(noticeId) {
    const notice = (HrState.showCauseNotices || []).find(n => n.id == noticeId);
    if (!notice) {
        showToast("Notice not found.", "error");
        return;
    }

    const idInput = document.getElementById('hr-reply-sc-notice-id');
    const summaryBox = document.getElementById('hr-reply-sc-summary-box');
    const replyInput = document.getElementById('hr-reply-sc-text');
    const fileInput = document.getElementById('hr-reply-sc-file');

    if (idInput) idInput.value = notice.id;
    if (replyInput) replyInput.value = notice.employee_reply || '';
    if (fileInput) fileInput.value = '';

    if (summaryBox) {
        summaryBox.innerHTML = `
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 8px;">
                <div>
                    <div style="font-size: 13.5px; font-weight: 800; color: #92400e;">${escapeHtml(notice.title)}</div>
                    <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">
                        <b>Employee:</b> ${escapeHtml(notice.employee_name)} • <b>Issued:</b> ${escapeHtml(notice.notice_date)} • <b>Incident:</b> ${escapeHtml(notice.incident_date)}
                    </div>
                </div>
                <div style="text-align: right; font-size: 11px; white-space: nowrap;">
                    <span style="font-weight: 800; color: #dc2626;">Deadline: ${escapeHtml(notice.deadline_date || 'Open')}</span>
                </div>
            </div>
            <div style="font-size: 12px; color: var(--text-main); background: var(--bg-card); padding: 9px 12px; border-radius: 6px; border: 1px solid rgba(217, 119, 6, 0.25); border-left: 3px solid #d97706;">
                <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 4px;">Allegation &amp; Charge</div>
                <div style="line-height: 1.5; white-space: pre-line; word-break: break-word;">${formatInquiryContent((notice.allegation_details || '').trim())}</div>
            </div>
        `;
    }

    openModal('hr-reply-showcause-modal');
}

async function handleSubmitShowCauseReply(e) {
    if (e) e.preventDefault();

    const noticeId = document.getElementById('hr-reply-sc-notice-id')?.value;
    const replyText = document.getElementById('hr-reply-sc-text')?.value.trim();
    const fileInput = document.getElementById('hr-reply-sc-file');

    if (!noticeId) {
        showToast("Invalid notice ID.", "error");
        return;
    }
    if (!replyText) {
        showToast("Please provide your written explanation.", "error");
        return;
    }

    const formData = new FormData();
    formData.append('action', 'submit_show_cause_reply');
    formData.append('notice_id', noticeId);
    formData.append('employee_reply', replyText);

    if (fileInput && fileInput.files && fileInput.files[0]) {
        formData.append('reply_attachment', fileInput.files[0]);
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (data.success) {
            showToast("Explanation response submitted successfully.", "success");
            closeModal('hr-reply-showcause-modal');
            await loadHrShowCauseNotices();
        } else {
            showToast(data.message || "Failed to submit response.", "error");
        }
    } catch (err) {
        showToast("Network error submitting response.", "error");
    }
}

function openShowCauseDecideModal(noticeId) {
    const notice = (HrState.showCauseNotices || []).find(n => n.id == noticeId);
    if (!notice) {
        showToast("Notice not found.", "error");
        return;
    }

    const idInput = document.getElementById('hr-decide-sc-notice-id');
    const summaryBox = document.getElementById('hr-decide-sc-summary-box');
    const remarksInput = document.getElementById('hr-decide-sc-remarks');
    const fineAmountInput = document.getElementById('hr-decide-sc-fine-amount');
    const fineMonthInput = document.getElementById('hr-decide-sc-fine-month');
    const fineCatInput = document.getElementById('hr-decide-sc-fine-cat');

    if (idInput) idInput.value = notice.id;
    if (remarksInput) remarksInput.value = '';
    if (fineAmountInput) fineAmountInput.value = '';
    if (fineMonthInput) fineMonthInput.value = new Date().toISOString().slice(0, 7);
    if (fineCatInput) fineCatInput.value = notice.violation_category || 'sop_violation';

    // Reset radio to 'satisfied'
    const radios = document.getElementsByName('hr_sc_decision');
    for (let r of radios) {
        if (r.value === 'satisfied') r.checked = true;
    }
    toggleDecisionFineInputs();

    if (summaryBox) {
        summaryBox.innerHTML = `
            <div style="margin-bottom: 9px;">
                <div style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">${escapeHtml(notice.title)}</div>
                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">
                    <b>Employee:</b> ${escapeHtml(notice.employee_name)} (${escapeHtml(notice.department_name || 'General')}) • <b>Incident Date:</b> ${escapeHtml(notice.incident_date)}
                </div>
            </div>
            <div style="font-size: 12px; color: var(--text-main); background: var(--bg-card); padding: 9px 12px; border-radius: 6px; border: 1px solid var(--border-color); border-left: 3px solid #d97706; margin-bottom: 8px;">
                <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 4px;">Allegation</div>
                <div style="line-height: 1.5; white-space: pre-line; word-break: break-word;">${formatInquiryContent((notice.allegation_details || '').trim())}</div>
            </div>
            <div style="font-size: 12px; color: var(--text-main); background: rgba(37, 99, 235, 0.05); padding: 9px 12px; border-radius: 6px; border: 1px solid rgba(37, 99, 235, 0.2); border-left: 3px solid #2563eb;">
                <div style="font-size: 11px; font-weight: 800; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 4px;">Employee Explanation</div>
                <div style="line-height: 1.5; white-space: pre-line; word-break: break-word;">${notice.employee_reply ? formatInquiryContent(notice.employee_reply.trim()) : '<i style="color: var(--text-muted);">No written explanation provided.</i>'}</div>
                ${notice.reply_attachment_path ? `
                    <div style="margin-top: 8px; padding-top: 6px; border-top: 1px dashed rgba(37, 99, 235, 0.28);">
                        <a href="${escapeHtml(notice.reply_attachment_path)}" target="_blank" download style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700; color: #2563eb; text-decoration: none;">
                            📎 View / Download Proof: ${escapeHtml(notice.reply_attachment_name || 'Attachment')}
                        </a>
                    </div>
                ` : ''}
            </div>
        `;
    }

    openModal('hr-decide-showcause-modal');
}

function toggleDecisionFineInputs() {
    let selectedVal = 'satisfied';
    const radios = document.getElementsByName('hr_sc_decision');
    for (let r of radios) {
        if (r.checked) selectedVal = r.value;
    }

    const fineSection = document.getElementById('hr-decide-sc-fine-section');
    const submitBtn = document.getElementById('hr-decide-sc-submit-btn');

    if (selectedVal === 'fine_issued') {
        if (fineSection) fineSection.style.display = 'block';
        if (submitBtn) {
            submitBtn.style.background = '#dc2626';
            submitBtn.style.borderColor = '#dc2626';
            submitBtn.textContent = '⚖️ Confirm & Impose Fine';
        }
    } else {
        if (fineSection) fineSection.style.display = 'none';
        if (submitBtn) {
            submitBtn.style.background = '#10b981';
            submitBtn.style.borderColor = '#10b981';
            submitBtn.textContent = '✅ Accept Explanation & Close';
        }
    }
}

async function handleShowCauseDecisionSubmit(e) {
    if (e) e.preventDefault();

    const noticeId = document.getElementById('hr-decide-sc-notice-id')?.value;
    let decision = 'satisfied';
    const radios = document.getElementsByName('hr_sc_decision');
    for (let r of radios) {
        if (r.checked) decision = r.value;
    }

    const remarks = document.getElementById('hr-decide-sc-remarks')?.value.trim();
    const fineAmount = document.getElementById('hr-decide-sc-fine-amount')?.value;
    const fineMonth = document.getElementById('hr-decide-sc-fine-month')?.value;
    const fineCategory = document.getElementById('hr-decide-sc-fine-cat')?.value;

    if (!noticeId) {
        showToast("Invalid notice ID.", "error");
        return;
    }

    if (decision === 'fine_issued') {
        if (!fineAmount || parseFloat(fineAmount) <= 0) {
            showToast("Please enter a valid fine amount to impose.", "error");
            return;
        }
        if (!fineMonth) {
            showToast("Please select the salary deduction month.", "error");
            return;
        }
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'decide_show_cause',
                notice_id: noticeId,
                decision: decision,
                decision_remarks: remarks,
                fine_amount: fineAmount,
                salary_month: fineMonth,
                fine_category: fineCategory
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Decision recorded successfully.", "success");
            closeModal('hr-decide-showcause-modal');
            await refreshDisciplinaryCenter();
            if (document.getElementById('tab-hr-payroll')?.classList.contains('active')) {
                await loadHrPayroll();
            }
        } else {
            showToast(data.message || "Failed to record decision.", "error");
        }
    } catch (err) {
        showToast("Network error recording decision.", "error");
    }
}

function viewShowCauseDetails(noticeId) {
    const notice = (HrState.showCauseNotices || []).find(n => n.id == noticeId);
    if (!notice) {
        showToast("Notice record not found.", "error");
        return;
    }

    const container = document.getElementById('hr-view-showcause-content');
    if (!container) return;

    let statusHtml = '';
    if (notice.status === 'pending_reply') {
        statusHtml = `<span style="background: rgba(217, 119, 6, 0.15); color: #d97706; padding: 4px 10px; border-radius: 12px; font-weight: 800; font-size: 12px;">⏳ Awaiting Employee Response</span>`;
    } else if (notice.status === 'under_review') {
        statusHtml = `<span style="background: rgba(37, 99, 235, 0.15); color: #2563eb; padding: 4px 10px; border-radius: 12px; font-weight: 800; font-size: 12px;">🔍 Explanation Submitted (Under Review)</span>`;
    } else if (notice.status === 'satisfied_closed') {
        statusHtml = `<span style="background: rgba(16, 185, 129, 0.15); color: #10b981; padding: 4px 10px; border-radius: 12px; font-weight: 800; font-size: 12px;">🟢 Explanation Accepted (No Penalty)</span>`;
    } else if (notice.status === 'fine_issued') {
        statusHtml = `<span style="background: rgba(239, 68, 68, 0.15); color: #ef4444; padding: 4px 10px; border-radius: 12px; font-weight: 800; font-size: 12px;">🔴 Disciplinary Fine Imposed (PKR ${Math.round(parseFloat(notice.fine_amount || 0)).toLocaleString('en-US')})</span>`;
    }

    container.innerHTML = `
        <div style="border-bottom: 2px solid var(--border-color); padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <h4 style="font-size: 16px; font-weight: 800; margin: 0; color: var(--text-main);">${escapeHtml(notice.title)}</h4>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px;">
                    Notice #${notice.id} • Issued on ${escapeHtml(notice.notice_date)} • Incident: ${escapeHtml(notice.incident_date)}
                </div>
            </div>
            <div>
                ${statusHtml}
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; background: var(--bg-card-elevated); padding: 12px 14px; border-radius: var(--radius-sm); border: 1px solid var(--border-color); font-size: 12.5px;">
            <div><b>Staff Member:</b> ${escapeHtml(notice.employee_name)}</div>
            <div><b>Department:</b> ${escapeHtml(notice.department_name || 'General')}</div>
            <div><b>Issued By:</b> ${escapeHtml(notice.issued_by_name || 'HR')}</div>
            <div><b>Explanation Deadline:</b> ${escapeHtml(notice.deadline_date || 'N/A')}</div>
        </div>

        <div style="margin-bottom: 14px;">
            <div style="font-size: 11px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; display: flex; align-items: center; gap: 6px;">
                <span>⚠️</span>
                <span>Allegation &amp; Charge Details</span>
            </div>
            <div style="padding: 11px 14px; background: rgba(245, 158, 11, 0.05); border: 1px solid rgba(245, 158, 11, 0.25); border-left: 3px solid #f59e0b; border-radius: 8px; font-size: 12.5px; line-height: 1.55; color: var(--text-main); font-family: inherit;">
                <div style="white-space: pre-line; word-break: break-word;">${formatInquiryContent((notice.allegation_details || '').trim())}</div>
            </div>
        </div>

        <div style="margin-bottom: 14px;">
            <div style="font-size: 11px; font-weight: 800; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                <span style="display: flex; align-items: center; gap: 6px;">
                    <span>✍️</span>
                    <span>Employee Explanation &amp; Defense</span>
                </span>
                <span style="font-weight: 600; font-size: 11px; text-transform: none; color: var(--text-muted);">${notice.reply_submitted_at ? 'Submitted: ' + escapeHtml(notice.reply_submitted_at) : ''}</span>
            </div>
            <div style="padding: 11px 14px; background: rgba(37, 99, 235, 0.05); border: 1px solid rgba(37, 99, 235, 0.25); border-left: 3px solid #2563eb; border-radius: 8px; font-size: 12.5px; line-height: 1.55; color: var(--text-main); font-family: inherit;">
                <div style="white-space: pre-line; word-break: break-word;">${notice.employee_reply ? formatInquiryContent(notice.employee_reply.trim()) : '<span style="color: var(--text-muted); font-style: italic;">No response submitted yet.</span>'}</div>
                ${notice.reply_attachment_path ? `
                    <div style="margin-top: 10px; padding-top: 8px; border-top: 1px dashed rgba(37, 99, 235, 0.28);">
                        <a href="${escapeHtml(notice.reply_attachment_path)}" target="_blank" download style="display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; color: #2563eb; text-decoration: none; background: rgba(37, 99, 235, 0.08); border: 1px solid rgba(37, 99, 235, 0.2); padding: 4px 10px; border-radius: 6px;">
                            📎 Attached Proof: ${escapeHtml(notice.reply_attachment_name || 'Download Proof')}
                        </a>
                    </div>
                ` : ''}
            </div>
        </div>

        ${notice.decision_remarks || notice.action_at ? `
            <div style="margin-bottom: 12px;">
                <div style="font-size: 11px; font-weight: 800; color: ${notice.status === 'fine_issued' ? '#dc2626' : '#059669'}; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; display: flex; align-items: center; gap: 6px;">
                    <span>⚖️</span>
                    <span>Inquiry Finding &amp; Final Decision</span>
                </div>
                <div style="padding: 11px 14px; background: ${notice.status === 'fine_issued' ? 'rgba(239, 68, 68, 0.06)' : 'rgba(16, 185, 129, 0.06)'}; border: 1px solid ${notice.status === 'fine_issued' ? 'rgba(239, 68, 68, 0.25)' : 'rgba(16, 185, 129, 0.25)'}; border-left: 3px solid ${notice.status === 'fine_issued' ? '#ef4444' : '#10b981'}; border-radius: 8px; font-size: 12.5px; line-height: 1.55; color: var(--text-main); font-family: inherit;">
                    <div style="white-space: pre-line; word-break: break-word;">${formatInquiryContent((notice.decision_remarks || 'Case reviewed and concluded.').trim())}</div>
                    ${notice.fine_amount ? `
                        <div style="margin-top: 8px; padding: 7px 11px; background: rgba(239, 68, 68, 0.1); border-radius: 6px; font-weight: 800; color: #dc2626; font-size: 12px;">
                            Deduction Applied: PKR ${Math.round(parseFloat(notice.fine_amount)).toLocaleString('en-US')} (Salary Month: ${escapeHtml(notice.fine_salary_month || 'N/A')})
                        </div>
                    ` : ''}
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 6px;">
                        Decided by <b>${escapeHtml(notice.action_by_name || 'Management')}</b> on ${escapeHtml(notice.action_at || 'N/A')}
                    </div>
                </div>
            </div>
        ` : ''}
    `;

    openModal('hr-view-showcause-modal');
}

function printShowCauseRecord() {
    const content = document.getElementById('hr-view-showcause-content');
    if (!content) return;
    const printWindow = window.open('', '', 'width=850,height=750');
    printWindow.document.write(`
        <html>
            <head>
                <title>Show Cause Inquiry Record</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; padding: 30px; color: #1e293b; line-height: 1.6; }
                    h4 { margin-top: 0; }
                    div { word-break: break-word; }
                </style>
            </head>
            <body>
                <h2 style="margin-top:0; border-bottom: 2px solid #333; padding-bottom: 8px;">Internal Disciplinary Inquiry Summary</h2>
                ${content.innerHTML}
                <div style="margin-top: 50px; display: flex; justify-content: space-between; font-size: 12px; page-break-inside: avoid;">
                    <div><b>Employee Signature:</b> ___________________________</div>
                    <div><b>HR / Authority Signature:</b> ___________________________</div>
                </div>
            </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.focus();
    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 250);
}

async function handleDeleteShowCause(noticeId) {
    const confirmed = await showConfirmDialog({
        title: "Delete Show Cause Notice",
        message: "Are you sure you want to permanently delete this show cause notice?",
        detail: "The notice, hearing date, and any submitted explanations will be removed.",
        confirmText: "Delete Notice",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_show_cause', notice_id: noticeId })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Show cause notice deleted.", "info");
            await loadHrShowCauseNotices();
        } else {
            showToast(data.message || "Failed to delete notice.", "error");
        }
    } catch (err) {
        showToast("Network error deleting notice.", "error");
    }
}

// ----------------- Fines & Penalties -----------------

async function loadHrFines() {
    const tbody = document.getElementById('hr-fines-table-body');
    if (!tbody) return;
    const tableWrap = document.getElementById('hr-fines-table-wrap');
    if (tableWrap && HrState.fines && !tbody.querySelector('.ws-skel-row')) {
        tableWrap.classList.add('dp-date-loading');
    }

    const monthFilter = document.getElementById('hr-fines-month-filter')?.value || '';
    const statusFilter = document.getElementById('hr-fines-status-filter')?.value || 'all';
    const catFilter = document.getElementById('hr-fines-cat-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-fines-emp-filter')?.value || '';

    let url = `api/hr.php?action=get_fines&status=${encodeURIComponent(statusFilter)}&fine_category=${encodeURIComponent(catFilter)}`;
    if (monthFilter) url += `&month=${encodeURIComponent(monthFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (data.success) {
            HrState.fines = data.fines || [];
            
            // Update stats
            const stats = data.stats || {};
            const appliedAmtEl = document.getElementById('hr-fines-total-applied-amount');
            const appliedCntEl = document.getElementById('hr-fines-total-applied-count');
            const waivedAmtEl = document.getElementById('hr-fines-total-waived-amount');
            const waivedCntEl = document.getElementById('hr-fines-total-waived-count');
            const totalCntEl = document.getElementById('hr-fines-total-count');

            if (appliedAmtEl) appliedAmtEl.textContent = `PKR ${Math.round(parseFloat(stats.total_applied_amount || 0)).toLocaleString('en-US')}`;
            if (appliedCntEl) appliedCntEl.textContent = `${stats.applied_count || 0} penalties applied to payroll`;
            if (waivedAmtEl) waivedAmtEl.textContent = `PKR ${Math.round(parseFloat(stats.total_waived_amount || 0)).toLocaleString('en-US')}`;
            if (waivedCntEl) waivedCntEl.textContent = `${stats.waived_count || 0} forgiven penalties`;
            if (totalCntEl) totalCntEl.textContent = `${stats.total_fines || 0}`;

            applyFinesClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading fines')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading fines.</td></tr>`;
    } finally {
        if (typeof finishDateTransition === 'function' && tableWrap) finishDateTransition(tableWrap);
        else if (tableWrap) tableWrap.classList.remove('dp-date-loading');
    }
}

function applyFinesClientFilters() {
    const searchEl = document.getElementById('hr-fines-search');
    const search = (searchEl?.value || '').toLowerCase().trim();
    const clearBtn = document.getElementById('hr-fines-search-clear');
    if (clearBtn) clearBtn.style.display = (searchEl && searchEl.value.length > 0) ? 'inline-flex' : 'none';
    const dept = (document.getElementById('hr-fines-dept-filter')?.value || '').toLowerCase().trim();
    const status = document.getElementById('hr-fines-status-filter')?.value || 'all';
    const cat = document.getElementById('hr-fines-cat-filter')?.value || 'all';
    const month = document.getElementById('hr-fines-month-filter')?.value || '';
    const empId = document.getElementById('hr-fines-emp-filter')?.value || '';

    const currentMonth = new Date().toISOString().slice(0, 7);
    const resetBtn = document.getElementById('hr-fines-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || status !== 'applied' || cat !== 'all' || (month && month !== currentMonth));
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.fines || [];

    if (dept) {
        list = list.filter(f => {
            const dName = (f.department_name || '').toLowerCase();
            return dName === dept || (f.department_id && String(f.department_id) === dept);
        });
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(f => {
            const empCode = (f.emp_code || '').toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            return (f.employee_name && f.employee_name.toLowerCase().includes(search)) ||
                   (empCode && empCode.includes(search)) ||
                   (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                   (f.reason && f.reason.toLowerCase().includes(search)) ||
                   (f.fine_category && f.fine_category.toLowerCase().includes(search)) ||
                   (f.department_name && f.department_name.toLowerCase().includes(search)) ||
                   (f.status && f.status.toLowerCase().includes(search)) ||
                   (f.amount && String(f.amount).includes(search));
        });
    }

    renderFinesTable(list);
}

function resetFinesFilters() {
    const currentMonth = new Date().toISOString().slice(0, 7);
    if (document.getElementById('hr-fines-search')) document.getElementById('hr-fines-search').value = '';
    if (document.getElementById('hr-fines-dept-filter')) document.getElementById('hr-fines-dept-filter').value = '';
    if (document.getElementById('hr-fines-status-filter')) document.getElementById('hr-fines-status-filter').value = 'applied';
    if (document.getElementById('hr-fines-cat-filter')) document.getElementById('hr-fines-cat-filter').value = 'all';
    if (document.getElementById('hr-fines-month-filter')) document.getElementById('hr-fines-month-filter').value = currentMonth;
    if (document.getElementById('hr-fines-emp-filter')) document.getElementById('hr-fines-emp-filter').value = '';
    loadHrFines();
}

function renderFinesTable(fines) {
    const tbody = document.getElementById('hr-fines-table-body');
    const countLabel = document.getElementById('hr-fines-count-label');
    const finesCountBadge = document.getElementById('hr-fines-count-badge');
    if (!tbody) return;

    if (countLabel) {
        countLabel.textContent = `Showing ${fines.length} fine record(s)`;
    }
    if (finesCountBadge) {
        finesCountBadge.textContent = fines.length;
    }

    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));
    const isHod = AppState.currentUser && (AppState.currentUser.role === 'hod' || (AppState.currentUser.designation && AppState.currentUser.designation.toLowerCase().includes('hod')));
    const canManage = (isAdmin || isHod);

    if (!fines || fines.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="disc-empty-state">
                    <div class="disc-empty-ico">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </div>
                    <div style="font-weight: 700; font-size: 13.5px; color: var(--text-main);">No Fines Found</div>
                </td>
            </tr>
        `;
        return;
    }

    const categoryBadges = {
        late_arrival: { label: '⏱️ Late Arrival', bg: 'rgba(245, 158, 11, 0.12)', color: '#b45309', border: 'rgba(245, 158, 11, 0.25)' },
        unauthorized_absence: { label: '🚫 Absence', bg: 'rgba(239, 68, 68, 0.1)', color: '#dc2626', border: 'rgba(239, 68, 68, 0.25)' },
        sop_violation: { label: '⚠️ Policy Breach', bg: 'rgba(139, 92, 246, 0.1)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.25)' },
        negligence: { label: '⚠️ Negligence', bg: 'rgba(249, 115, 22, 0.1)', color: '#c2410c', border: 'rgba(249, 115, 22, 0.25)' },
        misconduct: { label: '🛑 Misconduct', bg: 'rgba(220, 38, 38, 0.1)', color: '#b91c1c', border: 'rgba(220, 38, 38, 0.28)' },
        other: { label: '📝 Disciplinary Note', bg: 'rgba(100, 116, 139, 0.1)', color: '#475569', border: 'rgba(100, 116, 139, 0.25)' }
    };

    let html = '';
    fines.forEach(f => {
        const catBadge = categoryBadges[f.fine_category] || categoryBadges.sop_violation;
        const isWaived = f.status === 'waived';

        const avatarInitial = f.employee_name ? f.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = f.employee_avatar
            ? `<img src="${escapeHtml(f.employee_avatar)}" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(f.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:30px;height:30px;font-size:12px;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 30px; height: 30px; font-size: 12px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        let actionHtml = '';
        if (isAdmin) {
            if (isWaived) {
                actionHtml = `
                    <button type="button" class="btn btn-outline" style="padding: 3px 9px; font-size: 11px; font-weight: 700; color: #dc2626; border-color: rgba(220, 38, 38, 0.35); background: rgba(220, 38, 38, 0.05); white-space: nowrap;" onclick="handleFineAction(${f.id}, 'applied')" title="Re-apply Fine to Payroll">
                        Re-Apply
                    </button>
                `;
            } else {
                actionHtml = `
                    <button type="button" class="btn btn-outline" style="padding: 3px 9px; font-size: 11px; font-weight: 700; color: #7c3aed; border-color: rgba(139, 92, 246, 0.38); background: rgba(139, 92, 246, 0.06); white-space: nowrap;" onclick="handleFineAction(${f.id}, 'waived')" title="Waive off fine (removes from payroll)">
                        Waive Off
                    </button>
                `;
            }
        } else {
            actionHtml = `<span style="color: var(--text-muted); font-size: 11px;">View Only</span>`;
        }

        html += `
            <tr style="${isWaived ? 'opacity: 0.7; background: rgba(107, 114, 128, 0.03);' : ''}">
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main);">${escapeHtml(f.employee_name)}</div>
                            <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(f.employee_designation || 'Staff')} • ${escapeHtml(f.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap; margin-bottom: 3px;">
                        <span style="display: inline-block; padding: 2px 7px; border-radius: 10px; font-size: 10.5px; font-weight: 700; background: ${catBadge.bg}; color: ${catBadge.color}; border: 1px solid ${catBadge.border};">
                            ${catBadge.label}
                        </span>
                        ${f.show_cause_id ? `<span style="display: inline-block; font-size: 10px; font-weight: 700; background: rgba(217, 119, 6, 0.12); color: #b45309; padding: 1px 6px; border-radius: 4px;">📜 Inquiry</span>` : ''}
                    </div>
                    <div style="font-size: 12px; color: var(--text-main); font-weight: 500; line-height: 1.4;">${escapeHtml(f.reason)}</div>
                    ${f.waived_reason ? `<div style="font-size: 10.5px; color: #059669; margin-top: 2px;"><b>Waived:</b> ${escapeHtml(f.waived_reason)}</div>` : ''}
                </td>
                <td>
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main); white-space: nowrap;">${escapeHtml(f.salary_month)} Payroll</div>
                    <div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap; margin-top: 1px;">Incident: ${escapeHtml(f.fine_date)}</div>
                </td>
                <td style="font-weight: 800; font-size: 13.5px; white-space: nowrap; font-variant-numeric: tabular-nums; color: ${isWaived ? '#6b7280; text-decoration: line-through;' : '#dc2626;'}">
                    PKR ${Math.round(parseFloat(f.amount || 0)).toLocaleString('en-US')}
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    ${isWaived 
                        ? `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; background: rgba(139, 92, 246, 0.1); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.28);">🎁 Waived Off</span>`
                        : `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; background: rgba(239, 68, 68, 0.1); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.28);">⚖️ Applied</span>`
                    }
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    ${actionHtml}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

async function openIssueFineModal() {
    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));
    const isHod = AppState.currentUser && (AppState.currentUser.role === 'hod' || (AppState.currentUser.designation && AppState.currentUser.designation.toLowerCase().includes('hod')));
    if (!isAdmin && !isHod) {
        showToast("Access denied: Only Admins, HR and HODs can issue direct fines.", "error");
        return;
    }

    await populateHrEmployeeDropdowns();
    const fineMenu = document.getElementById('hr-fine-emp-dropdown-menu');
    if (fineMenu) fineMenu.style.display = 'none';
    const today = new Date().toISOString().slice(0, 10);
    const currentMonth = today.slice(0, 7);

    const dateInput = document.getElementById('hr-fine-form-date');
    const monthInput = document.getElementById('hr-fine-form-month');
    const amountInput = document.getElementById('hr-fine-form-amount');
    const reasonInput = document.getElementById('hr-fine-form-reason');
    const catInput = document.getElementById('hr-fine-form-category');

    if (dateInput) dateInput.value = today;
    if (monthInput) monthInput.value = currentMonth;
    if (amountInput) amountInput.value = '';
    if (reasonInput) reasonInput.value = '';
    if (catInput) catInput.value = 'sop_violation';

    openModal('hr-issue-fine-modal');
}

function updateFineFormSalaryMonth() {
    const dateVal = document.getElementById('hr-fine-form-date')?.value;
    const monthInput = document.getElementById('hr-fine-form-month');
    if (dateVal && monthInput) {
        monthInput.value = dateVal.slice(0, 7);
    }
}

async function handleIssueFineSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('hr-fine-form-emp-id')?.value;
    const fineDate = document.getElementById('hr-fine-form-date')?.value;
    const salaryMonth = document.getElementById('hr-fine-form-month')?.value;
    const fineCategory = document.getElementById('hr-fine-form-category')?.value;
    const amount = document.getElementById('hr-fine-form-amount')?.value;
    const reason = document.getElementById('hr-fine-form-reason')?.value.trim();

    if (!empId) {
        showToast("Please select an employee.", "error");
        return;
    }
    if (!amount || parseFloat(amount) <= 0) {
        showToast("Please enter a valid fine amount.", "error");
        return;
    }
    if (!reason) {
        showToast("Please provide incident details / violation reason.", "error");
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'add_fine',
                employee_id: empId,
                fine_date: fineDate,
                salary_month: salaryMonth,
                fine_category: fineCategory,
                amount: amount,
                reason: reason
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Disciplinary fine issued successfully.", "success");
            closeModal('hr-issue-fine-modal');
            await loadHrFines();
            if (document.getElementById('tab-hr-payroll')?.classList.contains('active')) {
                await loadHrPayroll();
            }
        } else {
            showToast(data.message || "Failed to issue fine.", "error");
        }
    } catch (err) {
        showToast("Network error issuing fine.", "error");
    }
}

async function handleFineAction(fineId, status) {
    let waivedReason = '';
    if (status === 'waived') {
        const input = await showPromptDialog({
            title: "Waive / Forgive Fine",
            message: "State reason for waiving or forgiving this penalty (optional):",
            defaultValue: "Waived upon managerial review",
            confirmText: "Waive Fine"
        });
        if (input === null) return;
        waivedReason = input;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_fine_status',
                fine_id: fineId,
                status: status,
                waived_reason: waivedReason
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || "Fine status updated.", "success");
            await loadHrFines();
            if (document.getElementById('tab-hr-payroll')?.classList.contains('active')) {
                await loadHrPayroll();
            }
        } else {
            showToast(data.message || "Failed to update fine.", "error");
        }
    } catch (err) {
        showToast("Network error updating fine status.", "error");
    }
}

async function handleDeleteFine(fineId) {
    const confirmed = await showConfirmDialog({
        title: "Delete Fine Record",
        message: "Are you sure you want to delete this fine record permanently?",
        detail: "This deduction will be removed and will not be applied to payroll.",
        confirmText: "Delete Fine",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_fine', fine_id: fineId })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Fine record removed.", "info");
            await loadHrFines();
            if (document.getElementById('tab-hr-payroll')?.classList.contains('active')) {
                await loadHrPayroll();
            }
        } else {
            showToast(data.message || "Failed to delete fine record.", "error");
        }
    } catch (err) {
        showToast("Network error deleting fine.", "error");
    }
}


// ================= 5. MONTHLY PAYROLL & SALARIES =================

async function loadHrPayroll() {
    const tbody = document.getElementById('hr-payroll-table-body');
    if (!tbody) return;

    const currentYearMonth = new Date().toISOString().slice(0, 7);
    const monthInput = document.getElementById('hr-payroll-month');
    if (monthInput && !monthInput.value) {
        monthInput.value = HrState.selectedMonth || currentYearMonth;
    }
    const month = monthInput?.value || HrState.selectedMonth || currentYearMonth;

    try {
        const res = await fetch(`api/hr.php?action=get_payroll&month=${encodeURIComponent(month)}`);
        const data = await res.json();

        if (data.success) {
            HrState.payroll = data.payroll || [];
            if (HrState.payrollSelectedIds) HrState.payrollSelectedIds.clear();
            populatePayrollDeptFilter();
            applyPayrollFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="10" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading payroll')}</td></tr>`;
            updatePayrollSummaryStats([]);
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="10" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading payroll records.</td></tr>`;
        updatePayrollSummaryStats([]);
    }
}

function populatePayrollDeptFilter() {
    const filterDept = document.getElementById('hr-payroll-filter-dept');
    if (!filterDept) return;

    const currentVal = filterDept.value;
    filterDept.innerHTML = '<option value="">🏢 All Departments</option>';

    // Collect distinct departments from HrState.payroll
    const depts = new Map();
    (HrState.payroll || []).forEach(p => {
        if (p.department_name) {
            depts.set(p.department_name, (depts.get(p.department_name) || 0) + 1);
        }
    });

    depts.forEach((count, name) => {
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = `🏢 ${name} (${count})`;
        filterDept.appendChild(opt);
    });

    if (currentVal) filterDept.value = currentVal;
}

function resetPayrollFilters() {
    if (document.getElementById('hr-payroll-search')) document.getElementById('hr-payroll-search').value = '';
    if (document.getElementById('hr-payroll-filter-dept')) document.getElementById('hr-payroll-filter-dept').value = '';
    if (document.getElementById('hr-payroll-filter-status')) document.getElementById('hr-payroll-filter-status').value = '';
    if (document.getElementById('hr-payroll-filter-bank')) document.getElementById('hr-payroll-filter-bank').value = '';
    applyPayrollFilters();
}

function updatePayrollSummaryStats(list) {
    let totalGross = 0;
    let totalDeductions = 0;
    let totalNet = 0;

    (list || []).forEach(p => {
        const gross = parseFloat(p.basic_salary || 0) + parseFloat(p.fuel_allowance || 0) + parseFloat(p.incentive || 0) + parseFloat(p.bonus || 0);
        const deductions = parseFloat(p.advance_salary || 0) + parseFloat(p.loan_deduction || 0) + parseFloat(p.food_bills || 0) + parseFloat(p.fines || 0) + parseFloat(p.wht_amount || 0) + parseFloat(p.deductions || 0) + parseFloat(p.unpaid_leave_deduction || 0);
        const net = parseFloat(p.net_salary || 0);

        totalGross += gross;
        totalDeductions += deductions;
        totalNet += net;
    });

    const empCountEl = document.getElementById('payroll-stat-total-emp');
    const grossEl = document.getElementById('payroll-stat-total-gross');
    const dedEl = document.getElementById('payroll-stat-total-deductions');
    const netEl = document.getElementById('payroll-stat-total-net');

    if (empCountEl) empCountEl.textContent = (list || []).length;
    if (grossEl) grossEl.textContent = `PKR ${Math.round(totalGross).toLocaleString('en-US')}`;
    if (dedEl) dedEl.textContent = `PKR ${Math.round(totalDeductions).toLocaleString('en-US')}`;
    if (netEl) netEl.textContent = `PKR ${Math.round(totalNet).toLocaleString('en-US')}`;
}

function applyPayrollFilters() {
    const search = (document.getElementById('hr-payroll-search')?.value || '').toLowerCase().trim();
    const deptName = document.getElementById('hr-payroll-filter-dept')?.value;
    const paymentStatus = document.getElementById('hr-payroll-filter-status')?.value;
    const bankFilter = document.getElementById('hr-payroll-filter-bank')?.value;

    // Toggle reset button visibility
    const resetBtn = document.getElementById('hr-payroll-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || deptName || paymentStatus || bankFilter);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.payroll || [];

    if (deptName) {
        list = list.filter(p => (p.department_name || '').toLowerCase() === deptName.toLowerCase());
    }

    if (paymentStatus) {
        list = list.filter(p => (p.payment_status || 'draft') === paymentStatus);
    }

    if (bankFilter) {
        if (bankFilter === 'Cash') {
            list = list.filter(p => {
                const b = (p.bank_name || '').toLowerCase();
                const acc = (p.bank_account_no || '').toLowerCase();
                return b === 'cash' || acc.includes('cash');
            });
        } else {
            list = list.filter(p => (p.bank_name || '').toLowerCase().includes(bankFilter.toLowerCase()));
        }
    }

    if (search) {
        list = list.filter(p => 
            (p.employee_name || '').toLowerCase().includes(search) ||
            (p.emp_code || '').toLowerCase().includes(search) ||
            (p.cnic_no || '').toLowerCase().includes(search) ||
            (p.father_husband_name || '').toLowerCase().includes(search) ||
            (p.designation || '').toLowerCase().includes(search) ||
            (p.department_name || '').toLowerCase().includes(search) ||
            (p.bank_name || '').toLowerCase().includes(search) ||
            (p.bank_account_no || '').toLowerCase().includes(search) ||
            (p.form_no || '').toLowerCase().includes(search)
        );
    }

    updatePayrollSummaryStats(list);
    renderHrPayrollTable(list, true);
}

function renderHrPayrollTable(payroll, resetPage = false) {
    const tbody = document.getElementById('hr-payroll-table-body');
    if (!tbody) return;

    if (!HrState.payrollSelectedIds) {
        HrState.payrollSelectedIds = new Set();
    }

    HrState.payrollFiltered = payroll || [];
    if (resetPage) {
        HrState.payrollPage = 1;
    }

    if (!payroll || payroll.length === 0) {
        renderGenericHrPagination({
            containerId: 'hr-payroll-pagination',
            totalItems: 0,
            currentPage: 1,
            pageSize: HrState.payrollPageSize || 25,
            onPageChange: 'changePayrollPage',
            onPageSizeChange: 'changePayrollPageSize'
        });
        tbody.innerHTML = `<tr><td colspan="10" style="text-align: center; padding: 36px; color: var(--text-muted);">No staff records found for selected month.</td></tr>`;
        updatePayrollBulkBarUI();
        return;
    }

    const pageSize = HrState.payrollPageSize || 25;
    const totalPages = Math.max(1, Math.ceil(payroll.length / pageSize));
    if (HrState.payrollPage > totalPages) HrState.payrollPage = totalPages;
    if (HrState.payrollPage < 1) HrState.payrollPage = 1;

    const startIdx = (HrState.payrollPage - 1) * pageSize;
    const pagedPayroll = payroll.slice(startIdx, startIdx + pageSize);
    HrState.payrollCurrentPageItems = pagedPayroll;

    renderGenericHrPagination({
        containerId: 'hr-payroll-pagination',
        totalItems: payroll.length,
        currentPage: HrState.payrollPage,
        pageSize: pageSize,
        onPageChange: 'changePayrollPage',
        onPageSizeChange: 'changePayrollPageSize'
    });

    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hr' || (AppState.currentUser.can_manage_hr && AppState.currentUser.role !== 'hod'));

    const statusBadges = {
        draft: { label: '⏳ Draft', bg: 'rgba(100, 116, 139, 0.1)', color: '#475569', border: 'rgba(100, 116, 139, 0.28)' },
        approved: { label: '🔵 Approved', bg: 'rgba(37, 99, 235, 0.1)', color: '#1d4ed8', border: 'rgba(37, 99, 235, 0.28)' },
        paid: { label: '✅ Paid', bg: 'rgba(16, 185, 129, 0.12)', color: '#047857', border: 'rgba(16, 185, 129, 0.32)' }
    };

    let html = '';
    pagedPayroll.forEach(p => {
        const curStatus = p.payment_status || 'draft';
        const stBadge = statusBadges[curStatus] || statusBadges.draft;
        const isChecked = HrState.payrollSelectedIds.has(String(p.employee_id));
        const avatarInitial = p.employee_name ? p.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = p.avatar
            ? `<img src="${escapeHtml(p.avatar)}" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(p.employee_name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:30px;height:30px;font-size:12px;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="user-avatar" style="width: 30px; height: 30px; font-size: 12px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const empCode = p.emp_code || `DP-${String(p.employee_id).padStart(3, '0')}`;

        // Leaves cell
        const paidLeaves = parseFloat(p.approved_leaves || 0);
        const unpaidLeaves = parseFloat(p.unpaid_leaves || 0);
        const unpaidDeduction = parseFloat(p.unpaid_leave_deduction || 0);

        let leavesHtml = '<span style="color: var(--text-muted); font-size: 11.5px;">0</span>';
        if (paidLeaves > 0 || unpaidLeaves > 0) {
            let unpaidLabel = '';
            if (unpaidLeaves > 0) {
                unpaidLabel = unpaidDeduction > 0
                    ? `<div style="font-weight: 700; color: #dc2626; font-size: 10.5px; white-space: nowrap;">${unpaidLeaves} Unpaid</div>`
                    : `<div style="font-weight: 700; color: #059669; font-size: 10.5px; white-space: nowrap;" title="Unpaid Leave Excused (0 PKR)">${unpaidLeaves} Excused</div>`;
            }
            leavesHtml = `
                ${paidLeaves > 0 ? `<div style="font-weight: 700; color: #059669; font-size: 11px; white-space: nowrap;">${paidLeaves} Paid</div>` : ''}
                ${unpaidLabel}
            `;
        }

        // Additions (+) cell: Fuel/Travel + Incentive + Bonus
        const fuelAmt = parseFloat(p.fuel_allowance || 0);
        const incAmt = parseFloat(p.incentive || 0);
        const bonusAmt = parseFloat(p.bonus || 0);
        const totalAdditions = fuelAmt + incAmt + bonusAmt;

        let additionsHtml = '<span style="color: var(--text-muted); font-size: 12px;">—</span>';
        if (totalAdditions > 0) {
            const addParts = [];
            if (fuelAmt > 0) addParts.push(`Fuel: ${Math.round(fuelAmt).toLocaleString('en-US')}`);
            if (incAmt > 0) addParts.push(`Inc: ${Math.round(incAmt).toLocaleString('en-US')}`);
            if (bonusAmt > 0) addParts.push(`Bonus: ${Math.round(bonusAmt).toLocaleString('en-US')}`);
            additionsHtml = `
                <div style="font-size: 12.5px; font-weight: 700; color: #059669; white-space: nowrap; font-variant-numeric: tabular-nums;">+ PKR ${Math.round(totalAdditions).toLocaleString('en-US')}</div>
                <div style="font-size: 10px; color: var(--text-muted); margin-top: 1px;">${addParts.join(' • ')}</div>
            `;
        }

        // Deductions (−) cell: Advance + Loan + CTS Food + Fines + WHT + Unpaid Leave + Other
        const advAmt = parseFloat(p.advance_salary || 0);
        const loanAmt = parseFloat(p.loan_deduction || 0);
        const foodAmt = parseFloat(p.food_bills || 0);
        const fineAmt = parseFloat(p.fines || 0);
        const whtAmt = parseFloat(p.wht_amount || 0);
        const otherDedAmt = parseFloat(p.deductions || 0);
        const totalDeductions = advAmt + loanAmt + foodAmt + fineAmt + whtAmt + unpaidDeduction + otherDedAmt;

        let deductionsHtml = '<span style="color: var(--text-muted); font-size: 12px;">—</span>';
        if (totalDeductions > 0) {
            const dedParts = [];
            if (advAmt > 0) dedParts.push(`Adv: ${Math.round(advAmt).toLocaleString('en-US')}`);
            if (loanAmt > 0) dedParts.push(`Loan: ${Math.round(loanAmt).toLocaleString('en-US')}`);
            if (foodAmt > 0) dedParts.push(`CTS: ${Math.round(foodAmt).toLocaleString('en-US')}`);
            if (fineAmt > 0) dedParts.push(`Fine: ${Math.round(fineAmt).toLocaleString('en-US')}`);
            if (whtAmt > 0) dedParts.push(`WHT: ${Math.round(whtAmt).toLocaleString('en-US')}`);
            if (unpaidDeduction > 0) dedParts.push(`Unpaid: ${Math.round(unpaidDeduction).toLocaleString('en-US')}`);
            if (otherDedAmt > 0) dedParts.push(`Other: ${Math.round(otherDedAmt).toLocaleString('en-US')}`);
            deductionsHtml = `
                <div style="font-size: 12.5px; font-weight: 700; color: #dc2626; white-space: nowrap; font-variant-numeric: tabular-nums;">− PKR ${Math.round(totalDeductions).toLocaleString('en-US')}</div>
                <div style="font-size: 10px; color: var(--text-muted); margin-top: 1px; line-height: 1.35;">${dedParts.join(' • ')}</div>
            `;
        }

        const cnicTip = [
            p.father_husband_name ? `S/O / D/O: ${p.father_husband_name}` : '',
            p.cnic_no ? `CNIC: ${p.cnic_no}` : ''
        ].filter(Boolean).join(' • ');

        const statusCellHtml = isAdmin
            ? `<select class="payroll-inline-status-select" onclick="event.stopPropagation()" onchange="event.stopPropagation(); inlineUpdatePayrollStatus(${p.employee_id}, this.value, this)" style="padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 700; cursor: pointer; background: ${stBadge.bg}; color: ${stBadge.color}; border: 1px solid ${stBadge.border}; outline: none;">
                    <option value="draft" ${curStatus === 'draft' ? 'selected' : ''}>⏳ Draft</option>
                    <option value="approved" ${curStatus === 'approved' ? 'selected' : ''}>🔵 Approved</option>
                    <option value="paid" ${curStatus === 'paid' ? 'selected' : ''}>✅ Paid</option>
               </select>`
            : `<span style="display: inline-block; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; background: ${stBadge.bg}; color: ${stBadge.color}; border: 1px solid ${stBadge.border};">${stBadge.label}</span>`;

        html += `
            <tr ${isAdmin ? `onclick="openEditPayrollModalById(${p.employee_id})"` : ''} style="${isAdmin ? 'cursor: pointer;' : ''}${isChecked ? ' background: rgba(16, 185, 129, 0.06);' : ''}" title="${isAdmin ? 'Click row to adjust payroll & deductions' : ''}">
                <td style="text-align: center;" onclick="event.stopPropagation()">
                    ${isAdmin ? `<input type="checkbox" class="payroll-row-checkbox" data-emp-id="${p.employee_id}" ${isChecked ? 'checked' : ''} onchange="togglePayrollRowSelection(${p.employee_id}, this.checked)" style="cursor: pointer; width: 15px; height: 15px; accent-color: var(--primary);">` : ''}
                </td>
                <td title="${escapeHtml(cnicTip)}">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div style="min-width: 0;">
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main); display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                                <span>${escapeHtml(p.employee_name)}</span>
                                <span style="font-size: 10px; background: rgba(16, 185, 129, 0.1); color: var(--primary); padding: 1px 5px; border-radius: 4px; font-weight: 700;">${escapeHtml(empCode)}</span>
                            </div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">${escapeHtml(p.designation || 'Staff')} • ${escapeHtml(p.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td style="font-size: 12.5px; font-weight: 700; color: var(--text-main); white-space: nowrap; font-variant-numeric: tabular-nums;">
                    PKR ${Math.round(parseFloat(p.basic_salary || 0)).toLocaleString('en-US')}
                </td>
                <td>${additionsHtml}</td>
                <td>${deductionsHtml}</td>
                <td style="text-align: center;">${leavesHtml}</td>
                <td style="white-space: nowrap; font-variant-numeric: tabular-nums;">
                    <div style="font-size: 13.5px; font-weight: 800; color: #059669;">PKR ${Math.round(parseFloat(p.net_salary || 0)).toLocaleString('en-US')}</div>
                    ${parseFloat(p.paid_amount || 0) > 0 && curStatus !== 'paid' ? `<div style="font-size: 10px; color: #2563eb; font-weight: 600;">Paid: PKR ${Math.round(parseFloat(p.paid_amount)).toLocaleString('en-US')}</div>` : ''}
                </td>
                <td style="white-space: nowrap;" title="${escapeHtml(p.bank_account_no || 'Cash')}">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main);">🏦 ${escapeHtml(p.bank_name || 'Cash')}</div>
                    ${p.form_no ? `<div style="font-size: 10px; color: var(--primary); font-weight: 600;">Form #${escapeHtml(p.form_no)}</div>` : (p.bank_account_no && p.bank_account_no.toLowerCase() !== 'cash' ? `<div style="font-size: 10px; color: var(--text-muted); font-family: monospace;">••••${escapeHtml(String(p.bank_account_no).slice(-4))}</div>` : '')}
                </td>
                <td style="text-align: center; white-space: nowrap;" onclick="event.stopPropagation()">
                    ${statusCellHtml}
                </td>
                <td style="text-align: right; white-space: nowrap;">
                    <div style="display: inline-flex; gap: 4px; justify-content: flex-end;">
                        ${isAdmin ? `<button type="button" class="btn btn-outline" style="padding: 3px 7px; font-size: 11px;" onclick="event.stopPropagation(); openEditPayrollModalById(${p.employee_id})" title="Adjust payroll item">✏️</button>` : ''}
                        <button type="button" class="btn btn-outline" style="padding: 3px 7px; font-size: 11px;" onclick='event.stopPropagation(); printSalarySlip(HrState.payroll.find(x => x.employee_id == ${p.employee_id}))' title="Print Detailed Pay Slip">🖨️</button>
                    </div>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
    updatePayrollBulkBarUI();
}

function updatePayrollBulkBarUI() {
    if (!HrState.payrollSelectedIds) HrState.payrollSelectedIds = new Set();
    const count = HrState.payrollSelectedIds.size;
    const bulkBar = document.getElementById('hr-payroll-bulk-bar');
    const countEl = document.getElementById('hr-payroll-bulk-count');
    const selectAllPageCb = document.getElementById('hr-payroll-select-all');
    const selectAllFilteredBtn = document.getElementById('hr-payroll-select-all-filtered-btn');

    if (bulkBar) bulkBar.style.display = count > 0 ? 'flex' : 'none';
    if (countEl) countEl.textContent = `${count} employee${count === 1 ? '' : 's'} selected`;

    const pageItems = HrState.payrollCurrentPageItems || [];
    const filteredTotal = (HrState.payrollFiltered || []).length;

    if (selectAllPageCb) {
        if (pageItems.length === 0) {
            selectAllPageCb.checked = false;
            selectAllPageCb.indeterminate = false;
        } else {
            const pageSelectedCount = pageItems.filter(it => HrState.payrollSelectedIds.has(String(it.employee_id))).length;
            selectAllPageCb.checked = (pageSelectedCount === pageItems.length);
            selectAllPageCb.indeterminate = (pageSelectedCount > 0 && pageSelectedCount < pageItems.length);
        }
    }

    if (selectAllFilteredBtn) {
        if (count > 0 && filteredTotal > count) {
            selectAllFilteredBtn.style.display = 'inline-flex';
            selectAllFilteredBtn.textContent = `Select all ${filteredTotal} matching`;
        } else {
            selectAllFilteredBtn.style.display = 'none';
        }
    }
}

function togglePayrollRowSelection(empId, checked) {
    if (!HrState.payrollSelectedIds) HrState.payrollSelectedIds = new Set();
    if (checked) {
        HrState.payrollSelectedIds.add(String(empId));
    } else {
        HrState.payrollSelectedIds.delete(String(empId));
    }
    const cb = document.querySelector(`.payroll-row-checkbox[data-emp-id="${empId}"]`);
    if (cb && cb.closest('tr')) {
        cb.closest('tr').style.background = checked ? 'rgba(16, 185, 129, 0.06)' : '';
    }
    updatePayrollBulkBarUI();
}
window.togglePayrollRowSelection = togglePayrollRowSelection;

function togglePayrollSelectAllPage(checked) {
    if (!HrState.payrollSelectedIds) HrState.payrollSelectedIds = new Set();
    const pageItems = HrState.payrollCurrentPageItems || [];
    pageItems.forEach(p => {
        if (checked) HrState.payrollSelectedIds.add(String(p.employee_id));
        else HrState.payrollSelectedIds.delete(String(p.employee_id));
    });
    renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
}
window.togglePayrollSelectAllPage = togglePayrollSelectAllPage;

function selectAllFilteredPayrollRows() {
    if (!HrState.payrollSelectedIds) HrState.payrollSelectedIds = new Set();
    (HrState.payrollFiltered || []).forEach(p => {
        HrState.payrollSelectedIds.add(String(p.employee_id));
    });
    renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
}
window.selectAllFilteredPayrollRows = selectAllFilteredPayrollRows;

function clearPayrollSelection() {
    if (HrState.payrollSelectedIds) HrState.payrollSelectedIds.clear();
    renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
}
window.clearPayrollSelection = clearPayrollSelection;

async function inlineUpdatePayrollStatus(empId, newStatus, selectEl) {
    const item = (HrState.payroll || []).find(p => String(p.employee_id) === String(empId));
    if (!item) return;

    const prevStatus = item.payment_status || 'draft';
    const month = document.getElementById('hr-payroll-month')?.value || item.salary_month || new Date().toISOString().slice(0, 7);

    if (selectEl) selectEl.disabled = true;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'bulk_update_payroll_status',
                salary_month: month,
                payment_status: newStatus,
                items: [item]
            })
        });
        const data = await res.json();
        if (data.success) {
            const todayIso = new Date().toISOString().slice(0, 10);
            item.payment_status = newStatus;
            item.paid_amount = (newStatus === 'paid') ? item.net_salary : '0.00';
            item.payable_amount = (newStatus === 'paid') ? '0.00' : item.net_salary;
            item.payment_date = (newStatus === 'paid') ? (item.payment_date || todayIso) : '';
            showToast(`${item.employee_name} marked as ${newStatus.toUpperCase()}.`, 'success');
            renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
        } else {
            if (selectEl) selectEl.value = prevStatus;
            showToast(data.message || 'Failed to update status.', 'error');
        }
    } catch (err) {
        if (selectEl) selectEl.value = prevStatus;
        showToast('Network error updating payroll status.', 'error');
    } finally {
        if (selectEl) selectEl.disabled = false;
    }
}
window.inlineUpdatePayrollStatus = inlineUpdatePayrollStatus;

async function bulkUpdatePayrollStatus(newStatus) {
    if (!HrState.payrollSelectedIds || HrState.payrollSelectedIds.size === 0) {
        showToast('Please select at least one employee.', 'error');
        return;
    }

    const selectedItems = (HrState.payroll || []).filter(p => HrState.payrollSelectedIds.has(String(p.employee_id)));
    if (selectedItems.length === 0) return;

    const label = newStatus === 'paid' ? 'Paid ✅' : (newStatus === 'approved' ? 'Approved 🔵' : 'Draft ⏳');
    const confirmMsg = newStatus === 'paid'
        ? `Mark ${selectedItems.length} selected employee(s) as Paid for ${selectedItems[0].salary_month || ''}? This will also settle their approved advances, loans & claims for this month.`
        : `Update ${selectedItems.length} selected employee(s) to ${label}?`;

    if (!confirm(confirmMsg)) return;

    const month = document.getElementById('hr-payroll-month')?.value || selectedItems[0].salary_month || new Date().toISOString().slice(0, 7);

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'bulk_update_payroll_status',
                salary_month: month,
                payment_status: newStatus,
                items: selectedItems
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || `Updated ${selectedItems.length} payroll record(s).`, 'success');
            HrState.payrollSelectedIds.clear();
            await loadHrPayroll();
        } else {
            showToast(data.message || 'Bulk update failed.', 'error');
        }
    } catch (err) {
        showToast('Network error during bulk payroll update.', 'error');
    }
}
window.bulkUpdatePayrollStatus = bulkUpdatePayrollStatus;

window.changePayrollPage = function(page) {
    HrState.payrollPage = page;
    renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
};

window.changePayrollPageSize = function(size) {
    HrState.payrollPageSize = size;
    HrState.payrollPage = 1;
    renderHrPayrollTable(HrState.payrollFiltered || HrState.payroll, false);
};

function openEditPayrollModalById(empId) {
    const item = (HrState.payroll || []).find(p => p.employee_id == empId);
    if (item) {
        openEditPayrollModal(item);
    }
}

function openEditPayrollModal(item) {
    document.getElementById('edit-pr-employee-id').value = item.employee_id;
    document.getElementById('edit-pr-salary-month').value = item.salary_month;
    document.getElementById('edit-pr-working-days').value = item.working_days || 30;
    document.getElementById('edit-pr-present-days').value = item.present_days || 0;
    document.getElementById('edit-pr-approved-leaves').value = item.approved_leaves || 0;
    document.getElementById('edit-pr-unpaid-leaves').value = item.unpaid_leaves || 0;
    document.getElementById('edit-pr-duty-hours').value = item.total_duty_hours || 0;

    const empCode = item.emp_code || `DP-${String(item.employee_id).padStart(3, '0')}`;
    const empDispEl = document.getElementById('edit-pr-emp-display');
    const metaDispEl = document.getElementById('edit-pr-meta-display');
    const monthDispEl = document.getElementById('edit-pr-month-display');
    const daysDispEl = document.getElementById('edit-pr-days-display');
    if (empDispEl) empDispEl.textContent = `${item.employee_name} (${empCode})`;
    if (metaDispEl) metaDispEl.textContent = `${item.designation || 'Staff'} • ${item.department_name || 'General'} | Bank: ${item.bank_name || 'UBL'} (${item.bank_account_no || 'Cash'}) | CNIC: ${item.cnic_no || 'N/A'}`;
    if (monthDispEl) monthDispEl.textContent = `Month: ${item.salary_month}`;
    if (daysDispEl) daysDispEl.textContent = `${item.working_days || 30} Days (${item.present_days || 0} Present, ${item.approved_leaves || 0} Paid Leaves, ${item.unpaid_leaves || 0} Unpaid Leaves, ${item.total_duty_hours || 0}h Duty)`;

    const fmtPayNum = (val) => {
        const n = parseFloat(val || 0);
        return n > 0 ? String(Number(n.toFixed(2))) : '';
    };

    document.getElementById('edit-pr-basic-salary').value = fmtPayNum(item.basic_salary);
    document.getElementById('edit-pr-fuel').value = fmtPayNum(item.fuel_allowance);
    document.getElementById('edit-pr-incentive').value = fmtPayNum(item.incentive);
    document.getElementById('edit-pr-food-bills').value = fmtPayNum(item.food_bills);
    document.getElementById('edit-pr-bonus').value = fmtPayNum(item.bonus);
    document.getElementById('edit-pr-bonus-reason').value = item.bonus_reason || '';

    // Calculate / populate unpaid leave deduction
    const basic = parseFloat(item.basic_salary || 0);
    const unpaidLeaves = parseFloat(item.unpaid_leaves || 0);
    const dailyRate = basic > 0 ? (basic / 30.0) : 0;
    const autoUnpaidDed = unpaidLeaves > 0 ? (Math.round((unpaidLeaves * dailyRate) * 100) / 100) : 0;

    let unpaidDedVal = autoUnpaidDed;
    let isWaived = false;
    if (item.unpaid_leave_deduction !== null && item.unpaid_leave_deduction !== undefined && item.unpaid_leave_deduction !== '') {
        unpaidDedVal = parseFloat(item.unpaid_leave_deduction);
        if (unpaidDedVal === 0 && unpaidLeaves > 0) {
            isWaived = true;
        }
    }
    const unpaidInput = document.getElementById('edit-pr-unpaid-deduction');
    if (unpaidInput) {
        unpaidInput.value = fmtPayNum(unpaidDedVal);
        unpaidInput.dataset.autoAmount = autoUnpaidDed.toFixed(2);
    }

    const waiveCheckbox = document.getElementById('edit-pr-waive-unpaid');
    if (waiveCheckbox) {
        waiveCheckbox.checked = isWaived;
    }

    const labelEl = document.getElementById('edit-pr-unpaid-label');
    if (labelEl) {
        labelEl.textContent = unpaidLeaves > 0 ? `Unpaid Leaves (${unpaidLeaves})` : 'Unpaid Leaves (0)';
    }

    document.getElementById('edit-pr-advance').value = fmtPayNum(item.advance_salary);
    document.getElementById('edit-pr-loan').value = fmtPayNum(item.loan_deduction);
    document.getElementById('edit-pr-wht').value = fmtPayNum(item.wht_amount);
    document.getElementById('edit-pr-fines').value = fmtPayNum(item.fines);
    document.getElementById('edit-pr-fine-reason').value = item.fine_reason || '';
    document.getElementById('edit-pr-deductions').value = fmtPayNum(item.deductions);
    document.getElementById('edit-pr-deduction-reason').value = item.deduction_reason || '';

    const formNoEl = document.getElementById('edit-pr-form-no');
    if (formNoEl) formNoEl.value = item.form_no || '';
    document.getElementById('edit-pr-paid-amount').value = fmtPayNum(item.paid_amount);
    document.getElementById('edit-pr-payment-method').value = item.payment_method || 'Bank Transfer';
    document.getElementById('edit-pr-payment-status').value = item.payment_status || 'draft';
    const todayIso = new Date().toISOString().slice(0, 10);
    document.getElementById('edit-pr-payment-date').value = item.payment_date || (item.payment_status === 'paid' ? todayIso : '');
    document.getElementById('edit-pr-remarks').value = item.increment_remarks || '';

    calculatePayrollModalTotals();
    openModal('edit-payroll-modal');
}

function onPayrollModalStatusChange() {
    const status = document.getElementById('edit-pr-payment-status')?.value || 'draft';
    const dateInput = document.getElementById('edit-pr-payment-date');
    const paidInput = document.getElementById('edit-pr-paid-amount');

    if (status === 'paid') {
        const todayIso = new Date().toISOString().slice(0, 10);
        if (dateInput && !dateInput.value) {
            dateInput.value = todayIso;
        }
        if (paidInput && !(parseFloat(paidInput.value) > 0)) {
            const basic = parseFloat(document.getElementById('edit-pr-basic-salary')?.value) || 0;
            const fuel = parseFloat(document.getElementById('edit-pr-fuel')?.value) || 0;
            const inc = parseFloat(document.getElementById('edit-pr-incentive')?.value) || 0;
            const bonus = parseFloat(document.getElementById('edit-pr-bonus')?.value) || 0;
            const unpaid = parseFloat(document.getElementById('edit-pr-unpaid-deduction')?.value) || 0;
            const adv = parseFloat(document.getElementById('edit-pr-advance')?.value) || 0;
            const loan = parseFloat(document.getElementById('edit-pr-loan')?.value) || 0;
            const food = parseFloat(document.getElementById('edit-pr-food-bills')?.value) || 0;
            const wht = parseFloat(document.getElementById('edit-pr-wht')?.value) || 0;
            const fines = parseFloat(document.getElementById('edit-pr-fines')?.value) || 0;
            const other = parseFloat(document.getElementById('edit-pr-deductions')?.value) || 0;
            const net = Math.max(0, basic + fuel + inc + bonus - (unpaid + adv + loan + food + wht + fines + other));
            if (net > 0) paidInput.value = String(Number(net.toFixed(2)));
        }
    } else if (status === 'draft') {
        if (dateInput) dateInput.value = '';
    }
    calculatePayrollModalTotals();
}
window.onPayrollModalStatusChange = onPayrollModalStatusChange;

function toggleWaiveUnpaidDeduction() {
    const waiveCheckbox = document.getElementById('edit-pr-waive-unpaid');
    const input = document.getElementById('edit-pr-unpaid-deduction');
    if (!input || !waiveCheckbox) return;

    if (waiveCheckbox.checked) {
        input.value = '';
    } else {
        const autoAmt = parseFloat(input.dataset.autoAmount || 0);
        input.value = autoAmt > 0 ? String(Number(autoAmt.toFixed(2))) : '';
    }
    calculatePayrollModalTotals();
}

function handleUnpaidDeductionManualInput() {
    const input = document.getElementById('edit-pr-unpaid-deduction');
    const waiveCheckbox = document.getElementById('edit-pr-waive-unpaid');
    if (!input || !waiveCheckbox) return;

    const val = parseFloat(input.value) || 0;
    const unpaidLeaves = parseFloat(document.getElementById('edit-pr-unpaid-leaves')?.value) || 0;

    if (val === 0 && unpaidLeaves > 0) {
        waiveCheckbox.checked = true;
    } else {
        waiveCheckbox.checked = false;
    }
    calculatePayrollModalTotals();
}

function calculatePayrollModalTotals() {
    const basic = parseFloat(document.getElementById('edit-pr-basic-salary')?.value) || 0;
    const fuel = parseFloat(document.getElementById('edit-pr-fuel')?.value) || 0;
    const incentive = parseFloat(document.getElementById('edit-pr-incentive')?.value) || 0;
    const bonus = parseFloat(document.getElementById('edit-pr-bonus')?.value) || 0;

    const unpaidDed = parseFloat(document.getElementById('edit-pr-unpaid-deduction')?.value) || 0;
    const advance = parseFloat(document.getElementById('edit-pr-advance')?.value) || 0;
    const loan = parseFloat(document.getElementById('edit-pr-loan')?.value) || 0;
    const food = parseFloat(document.getElementById('edit-pr-food-bills')?.value) || 0;
    const wht = parseFloat(document.getElementById('edit-pr-wht')?.value) || 0;
    const fines = parseFloat(document.getElementById('edit-pr-fines')?.value) || 0;
    const otherDed = parseFloat(document.getElementById('edit-pr-deductions')?.value) || 0;

    const paid = parseFloat(document.getElementById('edit-pr-paid-amount')?.value) || 0;

    const totalAdditions = fuel + incentive + bonus;
    const totalDeductions = advance + loan + food + wht + fines + unpaidDed + otherDed;
    const netSalary = Math.max(0, basic + totalAdditions - totalDeductions);
    const payable = Math.max(0, netSalary - paid);

    const addEl = document.getElementById('modal-calc-additions');
    if (addEl) addEl.textContent = `PKR ${totalAdditions.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;

    const dedEl = document.getElementById('modal-calc-deductions');
    if (dedEl) dedEl.textContent = `PKR ${totalDeductions.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;

    const netEl = document.getElementById('modal-calc-net');
    if (netEl) netEl.textContent = `PKR ${netSalary.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;

    const payEl = document.getElementById('modal-calc-payable');
    if (payEl) payEl.textContent = `PKR ${payable.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
}

async function handleSavePayrollItem(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('edit-pr-employee-id')?.value;
    const month = document.getElementById('edit-pr-salary-month')?.value;
    const workingDays = document.getElementById('edit-pr-working-days')?.value;
    const presentDays = document.getElementById('edit-pr-present-days')?.value;
    const approvedLeaves = document.getElementById('edit-pr-approved-leaves')?.value;
    const unpaidLeaves = document.getElementById('edit-pr-unpaid-leaves')?.value;
    const dutyHours = document.getElementById('edit-pr-duty-hours')?.value;

    const basicSalary = document.getElementById('edit-pr-basic-salary')?.value;
    const fuelAllowance = document.getElementById('edit-pr-fuel')?.value;
    const incentive = document.getElementById('edit-pr-incentive')?.value;
    const foodBills = document.getElementById('edit-pr-food-bills')?.value;
    const bonus = document.getElementById('edit-pr-bonus')?.value;
    const bonusReason = document.getElementById('edit-pr-bonus-reason')?.value.trim();

    const unpaidLeaveDeduction = document.getElementById('edit-pr-unpaid-deduction')?.value;
    const advanceSalary = document.getElementById('edit-pr-advance')?.value;
    const loanDeduction = document.getElementById('edit-pr-loan')?.value;
    const whtAmount = document.getElementById('edit-pr-wht')?.value;
    const fines = document.getElementById('edit-pr-fines')?.value;
    const fineReason = document.getElementById('edit-pr-fine-reason')?.value.trim();
    const deductions = document.getElementById('edit-pr-deductions')?.value;
    const deductionReason = document.getElementById('edit-pr-deduction-reason')?.value.trim();

    const formNo = document.getElementById('edit-pr-form-no')?.value.trim();
    const paidAmount = document.getElementById('edit-pr-paid-amount')?.value;
    const paymentMethod = document.getElementById('edit-pr-payment-method')?.value;
    const paymentStatus = document.getElementById('edit-pr-payment-status')?.value;
    const paymentDate = document.getElementById('edit-pr-payment-date')?.value;
    const incrementRemarks = document.getElementById('edit-pr-remarks')?.value.trim();

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'save_payroll_item',
                employee_id: empId,
                salary_month: month,
                working_days: workingDays,
                present_days: presentDays,
                approved_leaves: approvedLeaves,
                unpaid_leaves: unpaidLeaves,
                unpaid_leave_deduction: unpaidLeaveDeduction,
                total_duty_hours: dutyHours,
                basic_salary: basicSalary,
                fuel_allowance: fuelAllowance,
                incentive: incentive,
                food_bills: foodBills,
                bonus: bonus,
                bonus_reason: bonusReason,
                advance_salary: advanceSalary,
                loan_deduction: loanDeduction,
                fines: fines,
                fine_reason: fineReason,
                wht_amount: whtAmount,
                deductions: deductions,
                deduction_reason: deductionReason,
                form_no: formNo,
                paid_amount: paidAmount,
                payment_method: paymentMethod,
                payment_status: paymentStatus,
                payment_date: paymentDate,
                increment_remarks: incrementRemarks
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Payroll record & breakdown saved successfully!", "success");
            closeModal('edit-payroll-modal');
            await loadHrPayroll();
        } else {
            showToast(data.message || "Failed to save payroll record.", "error");
        }
    } catch (err) {
        showToast("Network error saving payroll adjustments.", "error");
    }
}

function printSalarySlip(item) {
    const printWindow = window.open('', '_blank', 'width=840,height=960');
    if (!printWindow) {
        showToast("Please allow popups to view and print salary slips.", "error");
        return;
    }

    const monthName = new Date(item.salary_month + '-01').toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    const empCode = item.emp_code || `DP-${String(item.employee_id).padStart(3, '0')}`;

    const basicSalary = parseFloat(item.basic_salary || 0);
    const fuel = parseFloat(item.fuel_allowance || 0);
    const incentive = parseFloat(item.incentive || 0);
    const bonus = parseFloat(item.bonus || 0);

    const unpaidDed = parseFloat(item.unpaid_leave_deduction || 0);
    const unpaidLeaves = parseFloat(item.unpaid_leaves || 0);
    const advance = parseFloat(item.advance_salary || 0);
    const loan = parseFloat(item.loan_deduction || 0);
    const foodBills = parseFloat(item.food_bills || 0);
    const fines = parseFloat(item.fines || 0);
    const wht = parseFloat(item.wht_amount || 0);
    const deductions = parseFloat(item.deductions || 0);

    const totalAdditions = fuel + incentive + bonus;
    const totalDeductions = advance + loan + foodBills + fines + wht + unpaidDed + deductions;
    const netSalary = Math.max(0, basicSalary + totalAdditions - totalDeductions);
    const paidAmount = parseFloat(item.paid_amount || 0);
    const payableAmount = Math.max(0, netSalary - paidAmount);

    const slipHtml = `
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Salary Pay Slip - ${escapeHtml(item.employee_name)} (${escapeHtml(empCode)}) - ${monthName}</title>
        <style>
            * { box-sizing: border-box; font-family: 'Segoe UI', Arial, sans-serif; margin: 0; padding: 0; }
            body { padding: 30px; color: #0f172a; background: #fff; }
            .slip-card { max-width: 760px; margin: 0 auto; border: 2px solid #0f172a; padding: 25px 30px; border-radius: 8px; }
            .header { text-align: center; border-bottom: 2px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 18px; }
            .header h1 { font-size: 24px; text-transform: uppercase; letter-spacing: 1px; color: #0284c7; font-weight: 800; }
            .header p { font-size: 13px; color: #64748b; margin-top: 3px; font-weight: 600; }
            .badge-month { display: inline-block; background: #f1f5f9; padding: 4px 16px; border-radius: 20px; font-weight: 700; font-size: 13px; margin-top: 8px; border: 1px solid #cbd5e1; color: #0369a1; }
            
            .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; }
            .meta-box { background: #f8fafc; padding: 12px 14px; border-radius: 6px; border: 1px solid #e2e8f0; }
            .meta-row { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 12.5px; }
            .meta-label { color: #64748b; font-weight: 600; }
            .meta-val { font-weight: 700; color: #0f172a; }

            .table-split { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; }
            .table-box { width: 100%; border-collapse: collapse; }
            .table-box th, .table-box td { border: 1px solid #cbd5e1; padding: 8px 12px; font-size: 12.5px; }
            .table-box th { background: #f1f5f9; font-weight: 700; text-align: left; }
            .table-box td.amount { text-align: right; font-weight: 700; }
            
            .net-box { background: #ecfdf5; border: 2px solid #10b981; padding: 14px 20px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
            .net-title { font-size: 15px; font-weight: 800; color: #065f46; }
            .net-amount { font-size: 22px; font-weight: 800; color: #047857; }

            .remarks-box { background: #fefce8; border: 1px dashed #ca8a04; border-radius: 6px; padding: 8px 12px; font-size: 12px; color: #854d0e; margin-bottom: 24px; }
            
            .sig-row { display: flex; justify-content: space-between; margin-top: 45px; padding: 0 15px; }
            .sig-line { width: 190px; border-top: 1.5px solid #475569; text-align: center; padding-top: 6px; font-size: 11.5px; font-weight: 700; color: #475569; }
            
            @page {
                size: A4 portrait;
                margin: 0;
            }
            @media print {
                body { padding: 10mm 12mm; margin: 0; }
                .slip-card { border: none; padding: 0; }
                .no-print { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="slip-card">
            <div class="header">
                <h1>Discover Pakistan HD TV</h1>
                <p>Digital Media & Satellite Operations • Official Monthly Salary Slip</p>
                <div class="badge-month">Salary Month: ${monthName} ${item.form_no ? `• Form #${escapeHtml(item.form_no)}` : ''}</div>
            </div>

            <div class="meta-grid">
                <div class="meta-box">
                    <div class="meta-row"><span class="meta-label">Employee Code:</span><span class="meta-val">${escapeHtml(empCode)}</span></div>
                    <div class="meta-row"><span class="meta-label">Employee Name:</span><span class="meta-val">${escapeHtml(item.employee_name)}</span></div>
                    <div class="meta-row"><span class="meta-label">Father / Husband:</span><span class="meta-val">${escapeHtml(item.father_husband_name || '--')}</span></div>
                    <div class="meta-row"><span class="meta-label">CNIC Number:</span><span class="meta-val">${escapeHtml(item.cnic_no || '--')}</span></div>
                    <div class="meta-row"><span class="meta-label">Designation:</span><span class="meta-val">${escapeHtml(item.designation || 'Staff Member')}</span></div>
                    <div class="meta-row"><span class="meta-label">Department:</span><span class="meta-val">${escapeHtml(item.department_name || 'General')}</span></div>
                </div>
                <div class="meta-box">
                    <div class="meta-row"><span class="meta-label">Joining Date:</span><span class="meta-val">${escapeHtml(item.joining_date || '--')}</span></div>
                    <div class="meta-row"><span class="meta-label">Working / Present:</span><span class="meta-val">${item.present_days} / ${item.working_days} Days</span></div>
                    <div class="meta-row"><span class="meta-label">Leaves:</span><span class="meta-val">${item.approved_leaves || 0} Paid, ${item.unpaid_leaves || 0} Unpaid</span></div>
                    <div class="meta-row"><span class="meta-label">Duty Hours:</span><span class="meta-val">${item.total_duty_hours || 0} Hours</span></div>
                    <div class="meta-row"><span class="meta-label">Bank Name:</span><span class="meta-val">${escapeHtml(item.bank_name || 'UBL')}</span></div>
                    <div class="meta-row"><span class="meta-label">Account / IBAN:</span><span class="meta-val">${escapeHtml(item.bank_account_no || 'Cash / Direct')}</span></div>
                </div>
            </div>

            <div class="table-split">
                <!-- Earnings -->
                <table class="table-box">
                    <thead>
                        <tr>
                            <th>➕ Earnings & Allowances</th>
                            <th style="width: 35%; text-align: right;">Amount (PKR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Basic / Gross Salary</td>
                            <td class="amount">${Math.round(basicSalary).toLocaleString('en-US')}</td>
                        </tr>
                        ${fuel > 0 ? `
                        <tr>
                            <td>Fuel / Travel / Mobile Allowance</td>
                            <td class="amount" style="color: #0284c7;">+${Math.round(fuel).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${incentive > 0 ? `
                        <tr>
                            <td>Incentive / Performance</td>
                            <td class="amount" style="color: #059669;">+${Math.round(incentive).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${bonus > 0 ? `
                        <tr>
                            <td>Bonus ${item.bonus_reason ? `(${escapeHtml(item.bonus_reason)})` : ''}</td>
                            <td class="amount" style="color: #059669;">+${Math.round(bonus).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td>Total Gross Earnings</td>
                            <td class="amount" style="color: #059669;">PKR ${Math.round(basicSalary + totalAdditions).toLocaleString('en-US')}</td>
                        </tr>
                    </tbody>
                </table>

                <!-- Deductions -->
                <table class="table-box">
                    <thead>
                        <tr>
                            <th>➖ Deductions & Taxes</th>
                            <th style="width: 35%; text-align: right;">Amount (PKR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${unpaidDed > 0 ? `
                        <tr>
                            <td>Unpaid Leave Deduction (${unpaidLeaves} day${unpaidLeaves > 1 ? 's' : ''})</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(unpaidDed).toLocaleString('en-US')}</td>
                        </tr>` : (unpaidLeaves > 0 ? `
                        <tr>
                            <td>Unpaid Leaves (${unpaidLeaves} day${unpaidLeaves > 1 ? 's' : ''})</td>
                            <td class="amount" style="color: #059669;">Excused / 0</td>
                        </tr>` : '')}
                        ${advance > 0 ? `
                        <tr>
                            <td>Advance Salary Deduction</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(advance).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${loan > 0 ? `
                        <tr>
                            <td>Loan Installment</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(loan).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${foodBills > 0 ? `
                        <tr>
                            <td>Canteen Food Bills / Mess</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(foodBills).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${fines > 0 ? `
                        <tr>
                            <td>Disciplinary Fines ${item.fine_reason ? `(${escapeHtml(item.fine_reason)})` : ''}</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(fines).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${wht > 0 ? `
                        <tr>
                            <td>WHT / Income Tax</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(wht).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${deductions > 0 ? `
                        <tr>
                            <td>Other Deductions ${item.deduction_reason ? `(${escapeHtml(item.deduction_reason)})` : ''}</td>
                            <td class="amount" style="color: #dc2626;">-${Math.round(deductions).toLocaleString('en-US')}</td>
                        </tr>` : ''}
                        ${totalDeductions === 0 ? `
                        <tr>
                            <td colspan="2" style="text-align: center; color: #64748b; font-style: italic;">No deductions applied</td>
                        </tr>` : ''}
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td>Total Deductions</td>
                            <td class="amount" style="color: #dc2626;">PKR ${Math.round(totalDeductions).toLocaleString('en-US')}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="net-box">
                <div>
                    <div class="net-title">TOTAL NET SALARY:</div>
                    <div style="font-size: 12px; color: #065f46; margin-top: 2px;">
                        Payment Mode: ${escapeHtml(item.payment_method || 'Bank Transfer')} ${paidAmount > 0 ? `• Disbursed: PKR ${Math.round(paidAmount).toLocaleString('en-US')}` : ''}
                    </div>
                </div>
                <div class="net-amount">PKR ${Math.round(netSalary).toLocaleString('en-US')}</div>
            </div>

            ${item.increment_remarks ? `
            <div class="remarks-box">
                <strong>📝 Salary Remarks / Audit Note:</strong> ${escapeHtml(item.increment_remarks)}
            </div>` : ''}

            <div class="sig-row">
                <div class="sig-line">Employee Signature</div>
                <div class="sig-line">HR Manager</div>
                <div class="sig-line">Accounts & Finance Director</div>
            </div>
        </div>

        <script>
            window.addEventListener('load', function() {
                setTimeout(function() { window.print(); }, 250);
            });
        </script>
    </body>
    </html>
    `;

    printWindow.document.open();
    printWindow.document.write(slipHtml);
    printWindow.document.close();
}

/**
 * Export full monthly payroll sheet to CSV / Excel
 */
function exportPayrollCSV() {
    let payroll = HrState.payroll || [];
    if (!payroll || payroll.length === 0) {
        showToast("No payroll records available for the selected month to export.", "warning");
        return;
    }

    const search = (document.getElementById('hr-payroll-search')?.value || '').toLowerCase().trim();
    const deptName = document.getElementById('hr-payroll-filter-dept')?.value;
    const paymentStatus = document.getElementById('hr-payroll-filter-status')?.value;
    const bankFilter = document.getElementById('hr-payroll-filter-bank')?.value;

    if (search || deptName || paymentStatus || bankFilter) {
        if (deptName) {
            payroll = payroll.filter(p => (p.department_name || '').toLowerCase() === deptName.toLowerCase());
        }
        if (paymentStatus) {
            payroll = payroll.filter(p => (p.payment_status || 'draft') === paymentStatus);
        }
        if (bankFilter) {
            if (bankFilter === 'Cash') {
                payroll = payroll.filter(p => {
                    const b = (p.bank_name || '').toLowerCase();
                    const acc = (p.bank_account_no || '').toLowerCase();
                    return b === 'cash' || acc.includes('cash');
                });
            } else {
                payroll = payroll.filter(p => (p.bank_name || '').toLowerCase().includes(bankFilter.toLowerCase()));
            }
        }
        if (search) {
            payroll = payroll.filter(p => 
                (p.employee_name || '').toLowerCase().includes(search) ||
                (p.emp_code || '').toLowerCase().includes(search) ||
                (p.cnic_no || '').toLowerCase().includes(search) ||
                (p.father_husband_name || '').toLowerCase().includes(search) ||
                (p.designation || '').toLowerCase().includes(search) ||
                (p.department_name || '').toLowerCase().includes(search) ||
                (p.bank_name || '').toLowerCase().includes(search) ||
                (p.bank_account_no || '').toLowerCase().includes(search) ||
                (p.form_no || '').toLowerCase().includes(search)
            );
        }
    }

    const month = document.getElementById('hr-payroll-month')?.value || HrState.selectedMonth || 'current';

    const headers = [
        "EMPLOYEE CODE",
        "NAME",
        "DESIGNATION",
        "DEPARTMENT",
        "FATHER / HUSBAND NAME",
        "CNIC NO.",
        "DATE OF JOINING",
        "GROSS SALARY",
        "PAID LEAVES",
        "UNPAID LEAVES",
        "UNPAID LEAVE DEDUCTION",
        "FUEL / TRAV. / MOBILE",
        "INCENTIVE",
        "BONUS",
        "TOTAL ADDITIONS",
        "ADVANCE SALARY",
        "LOAN DEDUCTION",
        "CANTEEN FOOD BILLS",
        "FINES",
        "WHT TAX",
        "OTHER DEDUCTIONS",
        "TOTAL DEDUCTIONS",
        "NET SALARY",
        "SALARY PAID",
        "SALARY PAYABLE",
        "FORM #",
        "BANK NAME",
        "BANK ACCOUNT / IBAN",
        "PAYMENT STATUS",
        "SALARY INCREMENT / AUDIT REMARKS"
    ];

    const escapeCsvValue = (val) => {
        if (val === null || val === undefined) return '""';
        const str = String(val).replace(/"/g, '""');
        return `"${str}"`;
    };

    const rows = [headers.join(',')];

    payroll.forEach(p => {
        const empCode = p.emp_code || `DP-${String(p.employee_id).padStart(3, '0')}`;
        const basic = parseFloat(p.basic_salary || 0);
        const fuel = parseFloat(p.fuel_allowance || 0);
        const incentive = parseFloat(p.incentive || 0);
        const bonus = parseFloat(p.bonus || 0);
        const totalAdditions = fuel + incentive + bonus;

        const unpaidDed = parseFloat(p.unpaid_leave_deduction || 0);
        const advance = parseFloat(p.advance_salary || 0);
        const loan = parseFloat(p.loan_deduction || 0);
        const foodBills = parseFloat(p.food_bills || 0);
        const fines = parseFloat(p.fines || 0);
        const wht = parseFloat(p.wht_amount || 0);
        const deductions = parseFloat(p.deductions || 0);
        const totalDeductions = advance + loan + foodBills + fines + wht + unpaidDed + deductions;

        const netSalary = parseFloat(p.net_salary || (basic + totalAdditions - totalDeductions));
        const paidAmount = parseFloat(p.paid_amount || 0);
        const payableAmount = parseFloat(p.payable_amount || Math.max(0, netSalary - paidAmount));

        const row = [
            escapeCsvValue(empCode),
            escapeCsvValue(p.employee_name || ''),
            escapeCsvValue(p.designation || ''),
            escapeCsvValue(p.department_name || ''),
            escapeCsvValue(p.father_husband_name || ''),
            escapeCsvValue(p.cnic_no || ''),
            escapeCsvValue(p.joining_date || ''),
            escapeCsvValue(basic.toFixed(2)),
            escapeCsvValue(p.approved_leaves || 0),
            escapeCsvValue(p.unpaid_leaves || 0),
            escapeCsvValue(unpaidDed.toFixed(2)),
            escapeCsvValue(fuel.toFixed(2)),
            escapeCsvValue(incentive.toFixed(2)),
            escapeCsvValue(bonus.toFixed(2)),
            escapeCsvValue(totalAdditions.toFixed(2)),
            escapeCsvValue(advance.toFixed(2)),
            escapeCsvValue(loan.toFixed(2)),
            escapeCsvValue(foodBills.toFixed(2)),
            escapeCsvValue(fines.toFixed(2)),
            escapeCsvValue(wht.toFixed(2)),
            escapeCsvValue(deductions.toFixed(2)),
            escapeCsvValue(totalDeductions.toFixed(2)),
            escapeCsvValue(netSalary.toFixed(2)),
            escapeCsvValue(paidAmount.toFixed(2)),
            escapeCsvValue(payableAmount.toFixed(2)),
            escapeCsvValue(p.form_no || ''),
            escapeCsvValue(p.bank_name || ''),
            escapeCsvValue(p.bank_account_no || ''),
            escapeCsvValue((p.payment_status || 'draft').toUpperCase()),
            escapeCsvValue(p.increment_remarks || '')
        ];

        rows.push(row.join(','));
    });

    const csvContent = "\uFEFF" + rows.join("\r\n");
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.setAttribute("href", url);
    link.setAttribute("download", `payroll_sheet_${month}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
    showToast(`Payroll sheet exported successfully for ${month}!`, "success");
}


// ================= 8. MISSED PUNCH & ATTENDANCE CORRECTION REQUESTS =================

function getPunchCorrectionTypeMeta(cType) {
    const key = String(cType || 'missed_out').toLowerCase().trim();
    const map = {
        missed_out:      { label: '⚠️ Missed Check-Out', bg: 'rgba(245, 158, 11, 0.12)', color: '#b45309', border: 'rgba(245, 158, 11, 0.35)' },
        missed_in:       { label: '🟢 Missed Check-In',  bg: 'rgba(16, 185, 129, 0.12)', color: '#059669', border: 'rgba(16, 185, 129, 0.35)' },
        both:            { label: '🔄 Both In & Out',    bg: 'rgba(139, 92, 246, 0.12)', color: '#7c3aed', border: 'rgba(139, 92, 246, 0.35)' },
        time_adjustment: { label: '✏️ Time Adjustment',  bg: 'rgba(59, 130, 246, 0.12)', color: '#2563eb', border: 'rgba(59, 130, 246, 0.35)' }
    };
    return map[key] || map.missed_out;
}

function renderDashboardPendingPunchesQueue(punchesList) {
    const container = document.getElementById('hr-dash-pending-punches-list');
    if (!container) return;

    if (!punchesList || punchesList.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 22px 15px; color: var(--text-muted); background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                <span style="font-size: 20px;">⏱️</span>
                <div style="font-weight: 700; font-size: 13px; margin-top: 2px; color: var(--text-main);">No Pending Punch Corrections</div>
                <div style="font-size: 11px; color: var(--text-muted);">All missed biometric punch requests are processed.</div>
            </div>
        `;
        return;
    }

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();
    let html = '';

    punchesList.forEach(p => {
        const avatarInitial = p.employee_name ? p.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = p.avatar
            ? `<img src="${escapeHtml(p.avatar)}" style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(p.employee_name)}">`
            : `<div class="user-avatar" style="width: 34px; height: 34px; font-size: 13px; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const isHodForDept = (isHodOnly && p.department_id && p.department_id == userDeptId && p.employee_id != currentUserId);
        let actionBtnHtml = '';
        if (isAdmin) {
            actionBtnHtml = `
                <div class="hr-inbox-actions">
                    <button type="button" class="hr-btn-approve" onclick="handlePunchAction(${p.id}, 'approved')" title="Approve & Sync to Attendance">✓ Approve</button>
                    <button type="button" class="hr-btn-reject" onclick="handlePunchAction(${p.id}, 'rejected')" title="Reject Request">✕ Reject</button>
                </div>
            `;
        } else if (p.status === 'approved_by_hod') {
            actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #0284c7; font-weight: 700; white-space: nowrap;">Awaiting HR</span>`;
        } else if (p.status === 'pending') {
            if (isHodForDept) {
                actionBtnHtml = `
                    <div class="hr-inbox-actions">
                        <button type="button" class="hr-btn-approve" onclick="handlePunchAction(${p.id}, 'approved_by_hod')" title="Endorse & Forward to HR">✓ Endorse</button>
                        <button type="button" class="hr-btn-reject" onclick="handlePunchAction(${p.id}, 'rejected')" title="Reject Request">✕ Reject</button>
                    </div>
                `;
            } else {
                actionBtnHtml = `<span class="hr-inbox-status-only" style="font-size: 11px; color: #f59e0b; font-weight: 700; white-space: nowrap;">Pending HOD</span>`;
            }
        }

        const tMeta = getPunchCorrectionTypeMeta(p.correction_type);
        const timeParts = [];
        if (p.requested_in_time) timeParts.push(`In: <b>${escapeHtml(p.requested_in_time)}</b>`);
        if (p.requested_out_time) timeParts.push(`Out: <b>${escapeHtml(p.requested_out_time)}</b>`);

        html += `
            <div class="hr-inbox-row">
                <div class="hr-inbox-person">
                    ${avatarHtml}
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(p.employee_name)}</div>
                        <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(p.designation || 'Staff')} · ${escapeHtml(p.department_name || 'General')}</div>
                    </div>
                </div>

                <div class="hr-inbox-cell">
                    <span style="display: inline-block; font-size: 11.5px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: ${tMeta.bg}; color: ${tMeta.color}; border: 1px solid ${tMeta.border};">${tMeta.label}</span>
                    ${p.hod_name ? `<div style="font-size: 10.5px; color: #0284c7; margin-top: 3px; font-weight: 700;" title="Endorsed by ${escapeHtml(p.hod_name)}">✓ Endorsed by HOD</div>` : ''}
                </div>

                <div class="hr-inbox-cell">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main); font-variant-numeric: tabular-nums;">${escapeHtml(p.correction_date)}</div>
                    <div style="font-size: 11px; color: var(--primary); margin-top: 2px; font-weight: 700;">${timeParts.join(' | ')}</div>
                </div>

                <div class="hr-inbox-cell" style="font-size: 12px; color: var(--text-muted); line-height: 1.4; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="${escapeHtml(p.reason || '')}">
                    ${escapeHtml(p.reason || '—')}
                </div>

                <div class="hr-inbox-cell" style="display: flex; justify-content: flex-end;">
                    ${actionBtnHtml}
                </div>
            </div>
        `;
    });

    container.innerHTML = html;
}

async function loadHrPunchCorrections() {
    const tbody = document.getElementById('hr-punch-table-body');
    if (!tbody) return;
    populateHrEmployeeDropdowns();

    const statusFilter = document.getElementById('hr-punch-status-filter')?.value || 'all';
    const typeFilter = document.getElementById('hr-punch-type-filter')?.value || 'all';
    const empFilter = document.getElementById('hr-punch-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-punch-date-from')?.value || '';
    const dateTo = document.getElementById('hr-punch-date-to')?.value || '';

    let url = `api/hr.php?action=get_punch_corrections&status=${encodeURIComponent(statusFilter)}&correction_type=${encodeURIComponent(typeFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;
    if (dateFrom) url += `&date_from=${encodeURIComponent(dateFrom)}`;
    if (dateTo) url += `&date_to=${encodeURIComponent(dateTo)}`;

    try {
        const res = await fetch(url);
        const data = await res.json();
        if (data.success) {
            HrState.punches = data.corrections || [];
            if (data.current_user) HrState.currentUser = data.current_user;

            // Update 4 Summary KPIs
            const all = HrState.punches;
            const kPend = document.getElementById('hr-punch-kpi-pending');
            const kHod = document.getElementById('hr-punch-kpi-hod');
            const kApp = document.getElementById('hr-punch-kpi-approved');
            const kRej = document.getElementById('hr-punch-kpi-rejected');
            if (kPend) kPend.textContent = all.filter(x => x.status === 'pending').length;
            if (kHod) kHod.textContent = all.filter(x => x.status === 'approved_by_hod').length;
            if (kApp) kApp.textContent = all.filter(x => x.status === 'approved').length;
            if (kRej) kRej.textContent = all.filter(x => x.status === 'rejected').length;

            applyPunchClientFilters();
        } else {
            tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading punch corrections.')}</td></tr>`;
        }
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading punch corrections.</td></tr>`;
    }
}

function applyPunchClientFilters() {
    const search = (document.getElementById('hr-punch-search')?.value || '').toLowerCase().trim();
    const dept = (document.getElementById('hr-punch-dept-filter')?.value || '').toLowerCase().trim();
    const status = document.getElementById('hr-punch-status-filter')?.value || 'all';
    const type = document.getElementById('hr-punch-type-filter')?.value || 'all';
    const empId = document.getElementById('hr-punch-emp-filter')?.value || '';
    const dateFrom = document.getElementById('hr-punch-date-from')?.value || '';
    const dateTo = document.getElementById('hr-punch-date-to')?.value || '';

    const clearDateBtn = document.getElementById('hr-punch-date-clear-btn');
    if (clearDateBtn) clearDateBtn.style.display = (dateFrom || dateTo) ? 'inline-block' : 'none';

    const resetBtn = document.getElementById('hr-punch-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(search || dept || empId || (status !== 'all' && status !== '') || type !== 'all' || dateFrom || dateTo);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = HrState.punches || [];
    if (dept) {
        list = list.filter(p => (p.department_name || '').toLowerCase() === dept || String(p.department_id) === dept);
    }
    if (search) {
        const cleanQ = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(p => {
            const code = (p.emp_code || '').toLowerCase();
            const cleanCode = code.replace(/[^a-z0-9]/g, '');
            return (p.employee_name || '').toLowerCase().includes(search) ||
                   code.includes(search) ||
                   (cleanQ && cleanCode.includes(cleanQ)) ||
                   (p.reason || '').toLowerCase().includes(search) ||
                   (p.department_name || '').toLowerCase().includes(search) ||
                   (p.correction_date || '').includes(search);
        });
    }

    renderPunchCorrectionsTable(list, true);
}

function clearPunchDates() {
    if (document.getElementById('hr-punch-date-from')) document.getElementById('hr-punch-date-from').value = '';
    if (document.getElementById('hr-punch-date-to')) document.getElementById('hr-punch-date-to').value = '';
    loadHrPunchCorrections();
}

function resetPunchFilters() {
    if (document.getElementById('hr-punch-search')) document.getElementById('hr-punch-search').value = '';
    if (document.getElementById('hr-punch-dept-filter')) document.getElementById('hr-punch-dept-filter').value = '';
    if (document.getElementById('hr-punch-status-filter')) document.getElementById('hr-punch-status-filter').value = 'all';
    if (document.getElementById('hr-punch-type-filter')) document.getElementById('hr-punch-type-filter').value = 'all';
    if (document.getElementById('hr-punch-emp-filter')) document.getElementById('hr-punch-emp-filter').value = '';
    if (document.getElementById('hr-punch-date-from')) document.getElementById('hr-punch-date-from').value = '';
    if (document.getElementById('hr-punch-date-to')) document.getElementById('hr-punch-date-to').value = '';
    loadHrPunchCorrections();
}

function renderPunchCorrectionsTable(items, resetPage = false) {
    const tbody = document.getElementById('hr-punch-table-body');
    const countLabel = document.getElementById('hr-punch-count-label');
    if (!tbody) return;

    HrState.punchesFiltered = items || [];
    if (resetPage) HrState.punchesPage = 1;
    if (countLabel) countLabel.textContent = `Showing ${items.length} request${items.length === 1 ? '' : 's'}`;

    if (!items || items.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; padding: 36px; color: var(--text-muted);">No missed punch correction requests found.</td></tr>`;
        renderGenericHrPagination({ containerId: 'hr-punch-pagination', totalItems: 0, currentPage: 1, pageSize: HrState.punchesPageSize, onPageChange: 'changePunchesPage', onPageSizeChange: 'changePunchesPageSize' });
        return;
    }

    const pageSize = HrState.punchesPageSize || 15;
    const totalPages = Math.max(1, Math.ceil(items.length / pageSize));
    if (HrState.punchesPage > totalPages) HrState.punchesPage = totalPages;
    if (HrState.punchesPage < 1) HrState.punchesPage = 1;
    const paged = items.slice((HrState.punchesPage - 1) * pageSize, HrState.punchesPage * pageSize);

    renderGenericHrPagination({
        containerId: 'hr-punch-pagination',
        totalItems: items.length,
        currentPage: HrState.punchesPage,
        pageSize: pageSize,
        onPageChange: 'changePunchesPage',
        onPageSizeChange: 'changePunchesPageSize'
    });

    const { isAdmin, isHodOnly, currentUserId, userDeptId } = getHrDashboardRoleFlags();
    const statusBadges = {
        pending:         { label: isHodOnly ? '⏳ Pending' : '⏳ Pending HOD', bg: 'rgba(245, 158, 11, 0.12)', color: '#d97706', border: 'rgba(245, 158, 11, 0.35)' },
        approved_by_hod: { label: isHodOnly ? '🟡 Sent to HR' : '🟡 Awaiting HR', bg: 'rgba(14, 165, 233, 0.12)', color: '#0284c7', border: 'rgba(14, 165, 233, 0.35)' },
        approved:        { label: '✅ Approved & Synced', bg: 'rgba(16, 185, 129, 0.12)', color: '#059669', border: 'rgba(16, 185, 129, 0.35)' },
        rejected:        { label: '❌ Rejected', bg: 'rgba(239, 68, 68, 0.12)', color: '#dc2626', border: 'rgba(239, 68, 68, 0.35)' }
    };

    let html = '';
    paged.forEach(p => {
        const tMeta = getPunchCorrectionTypeMeta(p.correction_type);
        const sBadge = statusBadges[p.status] || statusBadges.pending;
        const avatarInitial = p.employee_name ? p.employee_name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = p.employee_avatar
            ? `<img src="${escapeHtml(p.employee_avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover;" alt="">`
            : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 12px;">${escapeHtml(avatarInitial)}</div>`;

        // Build clean Before → After times diff
        let timesHtml = '';
        if (p.requested_in_time) {
            timesHtml += `<div style="font-size: 11.5px; white-space: nowrap;"><span style="color: var(--text-muted); font-weight: 700;">In:</span> <span style="color: var(--text-dim); text-decoration: ${p.existing_in_time ? 'line-through' : 'none'};">${escapeHtml(p.existing_in_time || 'Missing')}</span> → <strong style="color: #059669;">${escapeHtml(p.requested_in_time)}</strong></div>`;
        }
        if (p.requested_out_time) {
            timesHtml += `<div style="font-size: 11.5px; white-space: nowrap; margin-top: 2px;"><span style="color: var(--text-muted); font-weight: 700;">Out:</span> <span style="color: var(--text-dim); text-decoration: ${p.existing_out_time ? 'line-through' : 'none'};">${escapeHtml(p.existing_out_time || 'Missing')}</span> → <strong style="color: #2563eb;">${escapeHtml(p.requested_out_time)}</strong></div>`;
        }

        const isDeptStaff = (p.department_id && p.department_id == userDeptId);
        let actionHtml = '';
        if (isAdmin) {
            if (p.status === 'pending' || p.status === 'approved_by_hod') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; font-weight: 700;" onclick="handlePunchAction(${p.id}, 'approved')" title="Approve & Sync to Attendance">✓ HR</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; font-weight: 700;" onclick="handlePunchAction(${p.id}, 'rejected')" title="Reject">✕ Reject</button>
                    </div>
                `;
            } else {
                actionHtml = `<button type="button" class="btn-icon-del" style="padding: 3px 6px;" onclick="handleDeletePunch(${p.id})" title="Delete record">🗑️</button>`;
            }
        } else if (isHodOnly && isDeptStaff && p.employee_id != currentUserId) {
            if (p.status === 'pending') {
                actionHtml = `
                    <div style="display: inline-flex; gap: 5px; justify-content: center; align-items: center;">
                        <button type="button" class="btn btn-success" style="padding: 4px 9px; font-size: 11px; font-weight: 700;" onclick="handlePunchAction(${p.id}, 'approved_by_hod')" title="Endorse & Forward to HR">✓ Endorse</button>
                        <button type="button" class="btn btn-danger" style="padding: 4px 9px; font-size: 11px; font-weight: 700;" onclick="handlePunchAction(${p.id}, 'rejected')" title="Reject">✕ Reject</button>
                    </div>
                `;
            } else {
                actionHtml = `<span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">${p.status === 'approved' ? '✅ Synced' : (p.status === 'approved_by_hod' ? '✓ Sent to HR' : 'Closed')}</span>`;
            }
        } else if (p.employee_id == currentUserId && (p.status === 'pending' || p.status === 'approved_by_hod')) {
            actionHtml = `<button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; color: #ef4444; border-color: #ef4444;" onclick="handleDeletePunch(${p.id})">Cancel</button>`;
        } else {
            actionHtml = `<span style="font-size: 11px; color: var(--text-muted);">Completed</span>`;
        }

        html += `
            <tr>
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text-main);">${escapeHtml(p.employee_name)}</div>
                            <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(p.employee_designation || 'Staff')} • ${escapeHtml(p.department_name || 'General')}</div>
                        </div>
                    </div>
                </td>
                <td style="font-weight: 700; font-size: 12.5px; white-space: nowrap;">${escapeHtml(p.correction_date)}</td>
                <td>
                    <span style="display: inline-flex; align-items: center; padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap; background: ${tMeta.bg}; color: ${tMeta.color}; border: 1px solid ${tMeta.border};">${tMeta.label}</span>
                </td>
                <td>${timesHtml || '<span style="color: var(--text-dim);">-</span>'}</td>
                <td>
                    <div style="font-size: 12px; color: var(--text-main);">${escapeHtml(p.reason)}</div>
                    ${p.hod_name ? `<div style="font-size: 10.5px; color: #0284c7; margin-top: 2px; font-weight: 600;" title="Endorsed by ${escapeHtml(p.hod_name)}">✓ Endorsed by HOD</div>` : ''}
                    ${p.admin_notes ? `<div style="font-size: 10.5px; color: #6366f1; margin-top: 2px;"><b>HR:</b> ${escapeHtml(p.admin_notes)}</div>` : ''}
                </td>
                <td style="text-align: center; white-space: nowrap;">
                    <span style="display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; background: ${sBadge.bg}; color: ${sBadge.color}; border: 1px solid ${sBadge.border};">${sBadge.label}</span>
                </td>
                <td style="text-align: center; white-space: nowrap;">${actionHtml}</td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

window.changePunchesPage = function(page) {
    HrState.punchesPage = page;
    renderPunchCorrectionsTable(HrState.punchesFiltered || HrState.punches, false);
};
window.changePunchesPageSize = function(size) {
    HrState.punchesPageSize = size;
    HrState.punchesPage = 1;
    renderPunchCorrectionsTable(HrState.punchesFiltered || HrState.punches, false);
};

// Searchable Employee Picker for Punch Correction Modal
function renderHrPunchEmpDropdownList(searchQuery = '') {
    const listEl = document.getElementById('hr-punch-emp-dropdown-list');
    if (!listEl) return;
    const employees = AppState.employees || [];
    const selectedId = String(document.getElementById('hr-punch-form-emp-id')?.value || '');
    const q = String(searchQuery || '').toLowerCase().trim();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');

    const matches = employees.filter(emp => {
        if (!q) return true;
        const name = (emp.name || '').toLowerCase();
        const code = (emp.emp_code || '').toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        return name.includes(q) || code.includes(q) || (cleanQ && cleanCode.includes(cleanQ)) || (emp.designation || '').toLowerCase().includes(q) || (emp.department_name || '').toLowerCase().includes(q);
    });

    if (matches.length === 0) {
        listEl.innerHTML = `<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employees found</div>`;
        return;
    }

    listEl.innerHTML = '';
    matches.slice(0, 80).forEach(emp => {
        const isSelected = String(emp.id) === selectedId;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = 'display: flex; align-items: center; gap: 9px; padding: 7px 10px; border-radius: 7px; cursor: pointer; font-size: 12.5px;';
        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">`
            : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 11px; flex-shrink: 0;">${escapeHtml(initial)}</div>`;
        const codeChip = emp.emp_code ? `<span style="font-size: 10px; font-weight: 700; color: var(--primary); background: rgba(16, 185, 129, 0.1); padding: 1px 5px; border-radius: 4px; margin-left: 4px;">${escapeHtml(emp.emp_code)}</span>` : '';

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}${codeChip}</div>
                <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-weight: 800; font-size: 13px;">✓</span>' : ''}
        `;
        item.onclick = () => selectHrPunchEmployee(emp.id, true, true);
        listEl.appendChild(item);
    });
}

function selectHrPunchEmployee(empId, closeMenu = true, refreshSnap = true) {
    const hiddenInput = document.getElementById('hr-punch-form-emp-id');
    const selectedLabel = document.getElementById('hr-punch-emp-selected-name');
    const avatarEl = document.getElementById('hr-punch-emp-avatar');
    const menu = document.getElementById('hr-punch-emp-dropdown-menu');

    const emp = (AppState.employees || []).find(e => String(e.id) === String(empId)) || null;
    if (hiddenInput) hiddenInput.value = emp ? emp.id : (empId || '');
    if (selectedLabel) {
        selectedLabel.textContent = emp ? `${emp.emp_code ? '[' + emp.emp_code + '] ' : ''}${emp.name} (${emp.designation || 'Staff'})` : '-- Select Employee --';
    }
    if (avatarEl) {
        if (emp && emp.avatar) avatarEl.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="">`;
        else avatarEl.textContent = (emp && emp.name) ? emp.name.charAt(0).toUpperCase() : '👤';
    }
    if (closeMenu && menu) menu.style.display = 'none';
    if (refreshSnap) fetchPunchDaySnapshot();
}

function toggleHrPunchEmpDropdown() {
    const menu = document.getElementById('hr-punch-emp-dropdown-menu');
    const input = document.getElementById('hr-punch-emp-search-input');
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    if (isOpen) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            renderHrPunchEmpDropdownList('');
            setTimeout(() => input.focus(), 30);
        }
    }
}

function filterHrPunchEmpDropdown(val) {
    renderHrPunchEmpDropdownList(val);
}

if (!window._hrPunchEmpOutsideClickBound) {
    window._hrPunchEmpOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('hr-punch-emp-search-wrapper');
        const menu = document.getElementById('hr-punch-emp-dropdown-menu');
        if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
            menu.style.display = 'none';
        }
    });
}

function setPunchFormTimePreset(field, hhmm) {
    const el = document.getElementById(field === 'in' ? 'hr-punch-form-in-time' : 'hr-punch-form-out-time');
    if (el) el.value = hhmm;
}

function onPunchFormTypeChange() {
    const cType = document.getElementById('hr-punch-form-type')?.value || 'missed_out';
    const inGroup = document.getElementById('hr-punch-in-group');
    const outGroup = document.getElementById('hr-punch-out-group');
    const inInput = document.getElementById('hr-punch-form-in-time');
    const outInput = document.getElementById('hr-punch-form-out-time');

    if (inGroup) {
        const showIn = (cType === 'missed_in' || cType === 'both' || cType === 'time_adjustment');
        inGroup.style.display = showIn ? 'block' : 'none';
        if (inInput) inInput.required = (cType === 'missed_in' || cType === 'both');
    }
    if (outGroup) {
        const showOut = (cType === 'missed_out' || cType === 'both' || cType === 'time_adjustment');
        outGroup.style.display = showOut ? 'block' : 'none';
        if (outInput) outInput.required = (cType === 'missed_out' || cType === 'both');
    }
}

async function fetchPunchDaySnapshot() {
    const box = document.getElementById('hr-punch-snapshot-box');
    const dateVal = document.getElementById('hr-punch-form-date')?.value;
    const empId = document.getElementById('hr-punch-form-emp-id')?.value || AppState.currentUser?.id || '';
    if (!box || !dateVal) return;

    box.innerHTML = `<span style="color: var(--text-muted); font-weight: 600;">Checking attendance record for ${escapeHtml(dateVal)}...</span>`;
    try {
        const res = await fetch(`api/hr.php?action=get_punch_day_snapshot&employee_id=${encodeURIComponent(empId)}&date=${encodeURIComponent(dateVal)}`);
        const data = await res.json();
        const s = data.snapshot;
        if (!s || (!s.check_in_time && !s.check_out_time)) {
            box.innerHTML = `
                <span style="color: #dc2626; font-weight: 700;">⚪ No punch recorded on ${escapeHtml(dateVal)}</span>
                <span style="font-size: 11px; color: var(--text-muted);">Both Check-In &amp; Check-Out are empty</span>
            `;
        } else {
            const inTxt = s.check_in_time ? `<strong style="color: #059669;">${escapeHtml(s.check_in_time)}</strong>` : `<strong style="color: #d97706;">⚠️ Missing</strong>`;
            const outTxt = s.check_out_time ? `<strong style="color: #2563eb;">${escapeHtml(s.check_out_time)}</strong>` : `<strong style="color: #d97706;">⚠️ Missing</strong>`;
            box.innerHTML = `
                <span style="font-weight: 700; color: var(--text-main);">Recorded (${escapeHtml(dateVal)}):</span>
                <span>In: ${inTxt} &nbsp;•&nbsp; Out: ${outTxt}${s.total_duty_hours ? ' &nbsp;•&nbsp; Duty: <b>' + escapeHtml(s.total_duty_hours) + '</b>' : ''}</span>
            `;
        }
    } catch (e) {
        box.innerHTML = `<span style="color: var(--text-muted);">Could not load current punch snapshot.</span>`;
    }
}

async function openApplyPunchModal(prefillDate = null, prefillType = 'missed_out') {
    await populateHrEmployeeDropdowns();
    const { isAdmin, currentUser } = getHrDashboardRoleFlags();

    // Default to yesterday if no prefillDate (most missed checkouts are realized the next day)
    const d = new Date();
    d.setDate(d.getDate() - 1);
    const defaultDate = prefillDate || `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    const dateInput = document.getElementById('hr-punch-form-date');
    const typeSelect = document.getElementById('hr-punch-form-type');
    const inInput = document.getElementById('hr-punch-form-in-time');
    const outInput = document.getElementById('hr-punch-form-out-time');
    const reasonInput = document.getElementById('hr-punch-form-reason');
    const autoAppWrap = document.getElementById('hr-punch-form-auto-approve-wrapper');
    const autoAppInput = document.getElementById('hr-punch-form-auto-approve');
    const empWrap = document.getElementById('hr-punch-form-emp-wrapper');

    if (dateInput) dateInput.value = defaultDate;
    if (typeSelect) typeSelect.value = prefillType || 'missed_out';
    if (inInput) inInput.value = '';
    if (outInput) outInput.value = '';
    if (reasonInput) reasonInput.value = '';
    if (autoAppInput) autoAppInput.checked = false;
    if (autoAppWrap) autoAppWrap.style.display = isAdmin ? 'block' : 'none';
    if (empWrap) empWrap.style.display = isAdmin ? 'block' : 'none';

    if (currentUser && currentUser.id) {
        selectHrPunchEmployee(currentUser.id, true, false);
    }

    onPunchFormTypeChange();
    openModal('hr-punch-correction-modal');
    fetchPunchDaySnapshot();
}

async function handleApplyPunchSubmit(e) {
    if (e) e.preventDefault();
    const empId = document.getElementById('hr-punch-form-emp-id')?.value || AppState.currentUser?.id;
    const correctionDate = document.getElementById('hr-punch-form-date')?.value;
    const correctionType = document.getElementById('hr-punch-form-type')?.value || 'missed_out';
    const inTime = document.getElementById('hr-punch-form-in-time')?.value || '';
    const outTime = document.getElementById('hr-punch-form-out-time')?.value || '';
    const reason = (document.getElementById('hr-punch-form-reason')?.value || '').trim();
    const autoApprove = document.getElementById('hr-punch-form-auto-approve')?.checked ? 1 : 0;

    if (!correctionDate || !reason) {
        showToast('Please select a date and provide a reason.', 'error');
        return;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'apply_punch_correction',
                employee_id: empId,
                correction_date: correctionDate,
                correction_type: correctionType,
                requested_in_time: inTime,
                requested_out_time: outTime,
                reason: reason,
                auto_approve: autoApprove
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Punch correction submitted!', 'success');
            closeModal('hr-punch-correction-modal');
            await fetchHrOverview();
            await loadHrPunchCorrections();
            if (typeof updateGlobalSidebarBadges === 'function') updateGlobalSidebarBadges();
        } else {
            showToast(data.message || 'Failed to submit request.', 'error');
        }
    } catch (err) {
        showToast('Network error submitting punch correction.', 'error');
    }
}

async function handlePunchAction(correctionId, status) {
    let notes = '';
    if (status === 'rejected') {
        const input = await showPromptDialog({
            title: 'Reject Punch Correction',
            message: 'Please provide a brief reason for rejecting this correction request:',
            placeholder: 'e.g. Shift timing mismatch, no worksheet activity found...',
            confirmText: 'Reject Request'
        });
        if (input === null) return;
        notes = input;
    }

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_punch_correction_status',
                correction_id: correctionId,
                status: status,
                admin_notes: notes,
                hod_notes: notes
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Punch correction updated!', 'success');
            await fetchHrOverview();
            await loadHrPunchCorrections();
            if (typeof updateGlobalSidebarBadges === 'function') updateGlobalSidebarBadges();
        } else {
            showToast(data.message || 'Failed to update punch correction.', 'error');
        }
    } catch (err) {
        showToast('Network error updating punch correction.', 'error');
    }
}

async function handleDeletePunch(correctionId) {
    const confirmed = await showConfirmDialog({
        title: 'Remove Punch Correction Request',
        message: 'Are you sure you want to remove this punch correction request?',
        confirmText: 'Remove',
        cancelText: 'Cancel',
        type: 'danger',
        icon: '🗑️'
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/hr.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_punch_correction', correction_id: correctionId })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Removed.', 'info');
            await fetchHrOverview();
            await loadHrPunchCorrections();
            if (typeof updateGlobalSidebarBadges === 'function') updateGlobalSidebarBadges();
        } else {
            showToast(data.message || 'Failed to delete.', 'error');
        }
    } catch (err) {
        showToast('Network error removing request.', 'error');
    }
}

window.loadHrPunchCorrections = loadHrPunchCorrections;
window.applyPunchClientFilters = applyPunchClientFilters;
window.clearPunchDates = clearPunchDates;
window.resetPunchFilters = resetPunchFilters;
window.openApplyPunchModal = openApplyPunchModal;
window.handleApplyPunchSubmit = handleApplyPunchSubmit;
window.handlePunchAction = handlePunchAction;
window.handleDeletePunch = handleDeletePunch;
window.onPunchFormTypeChange = onPunchFormTypeChange;
window.fetchPunchDaySnapshot = fetchPunchDaySnapshot;
window.setPunchFormTimePreset = setPunchFormTimePreset;
window.toggleHrPunchEmpDropdown = toggleHrPunchEmpDropdown;
window.filterHrPunchEmpDropdown = filterHrPunchEmpDropdown;
window.selectHrPunchEmployee = selectHrPunchEmployee;


