/**
 * Reports & Matrix Analytics: Replicating Google Sheets Cross-Tabulation & Performance Rosters
 */

function formatTimeTo12h(timeStr) {
    if (!timeStr) return '';
    timeStr = String(timeStr).trim();
    if (!timeStr || timeStr === '-') return '-';
    if (/am|pm/i.test(timeStr)) {
        return timeStr;
    }
    const m = timeStr.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
    if (!m) return timeStr;
    let h = parseInt(m[1], 10);
    const mins = m[2];
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12;
    if (h === 0) h = 12;
    const hStr = h < 10 ? '0' + h : '' + h;
    return `${hStr}:${mins} ${ampm}`;
}
window.formatTimeTo12h = formatTimeTo12h;

function formatLateDuration(minutes) {
    minutes = parseInt(minutes, 10) || 0;
    if (minutes <= 0) return '0m';
    if (minutes < 60) return `${minutes}m`;
    const hrs = Math.floor(minutes / 60);
    const mins = minutes % 60;
    return mins > 0 ? `${hrs}h ${mins}m` : `${hrs}h`;
}
window.formatLateDuration = formatLateDuration;

function formatDutyHM(formattedStr, secondsOpt) {
    if (typeof secondsOpt === 'number' && !isNaN(secondsOpt)) {
        if (secondsOpt <= 0) return '—';
        const totalMins = Math.floor(secondsOpt / 60);
        const h = Math.floor(totalMins / 60);
        const m = totalMins % 60;
        return `${h}h ${String(m).padStart(2, '0')}m`;
    }
    const raw = String(formattedStr || '').trim();
    if (!raw || raw === '-' || raw === '—') return '—';
    const parts = raw.split(':');
    if (parts.length >= 2) {
        const h = parseInt(parts[0], 10) || 0;
        const m = parseInt(parts[1], 10) || 0;
        if (h === 0 && m === 0) return '0h 00m';
        return `${h}h ${String(m).padStart(2, '0')}m`;
    }
    return raw;
}
window.formatDutyHM = formatDutyHM;

let _matrixLastReportData = null;
let _matrixLogActiveTab = 'all';
let _matrixMainView = 'overview';
let _matrixLogOffset = 0;
let _matrixLogHasMore = false;
let _matrixLogLoading = false;
let _matrixLogDirty = true;
let _matrixLogReqSeq = 0;
let _matrixLogSearchTimer = null;
let _matrixLogObserver = null;
let _matrixLogShownCount = 0;
let _matrixLogActiveTotal = 0;

function setMatrixDatePreset(preset) {
    const startEl = document.getElementById('report-start-date');
    const endEl = document.getElementById('report-end-date');
    const today = new Date();
    const fmt = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const endStr = fmt(today);
    let startStr = endStr;

    if (preset === '7d') {
        const s = new Date(today.getTime() - 7 * 86400000);
        startStr = fmt(s);
    } else if (preset === 'month') {
        startStr = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-01`;
    }

    if (startEl) startEl.value = startStr;
    if (endEl) endEl.value = endStr;

    ['today', '7d', 'month'].forEach(p => {
        const btn = document.getElementById(`btn-mat-range-${p}`);
        if (btn) btn.className = (p === preset) ? 'btn btn-primary' : 'btn btn-outline';
    });

    loadReports();
}
window.setMatrixDatePreset = setMatrixDatePreset;

function handleMatrixCustomDateChange() {
    ['today', '7d', 'month'].forEach(p => {
        const btn = document.getElementById(`btn-mat-range-${p}`);
        if (btn) btn.className = 'btn btn-outline';
    });
    loadReports();
}
window.handleMatrixCustomDateChange = handleMatrixCustomDateChange;

function switchMatrixMainView(view) {
    _matrixMainView = (view === 'entries' || view === 'programs') ? view : 'overview';
    const ov = document.getElementById('matrix-view-overview');
    const pr = document.getElementById('matrix-view-programs');
    const en = document.getElementById('matrix-view-entries');
    const bOv = document.getElementById('btn-mat-view-overview');
    const bPr = document.getElementById('btn-mat-view-programs');
    const bEn = document.getElementById('btn-mat-view-entries');

    if (ov) ov.style.display = (_matrixMainView === 'overview') ? '' : 'none';
    if (pr) pr.style.display = (_matrixMainView === 'programs') ? '' : 'none';
    if (en) en.style.display = (_matrixMainView === 'entries') ? '' : 'none';
    if (bOv) bOv.className = (_matrixMainView === 'overview') ? 'btn btn-primary' : 'btn btn-outline';
    if (bPr) bPr.className = (_matrixMainView === 'programs') ? 'btn btn-primary' : 'btn btn-outline';
    if (bEn) bEn.className = (_matrixMainView === 'entries') ? 'btn btn-primary' : 'btn btn-outline';

    const styleBadge = (id, active) => {
        const b = document.getElementById(id);
        if (!b) return;
        b.style.background = active ? 'rgba(255, 255, 255, 0.25)' : 'rgba(16, 185, 129, 0.15)';
        b.style.color = active ? '#ffffff' : '#059669';
    };
    styleBadge('mat-view-programs-badge', _matrixMainView === 'programs');
    styleBadge('mat-view-entries-badge', _matrixMainView === 'entries');

    const printLbl = document.getElementById('btn-print-matrix-label');
    if (printLbl) {
        printLbl.textContent = _matrixMainView === 'programs'
            ? 'Print Programs'
            : (_matrixMainView === 'entries' ? 'Print Log' : 'Print Matrix');
    }

    if (_matrixMainView === 'entries') {
        initMatrixLogScrollObserver();
        if (_matrixLogDirty) {
            loadMatrixWorkLogPage(true);
        }
    }
}
window.switchMatrixMainView = switchMatrixMainView;

function handleMatrixActivityFilterChange() {
    if (_matrixLastReportData) {
        renderEmployeeBreakdown(_matrixLastReportData);
    }
}
window.handleMatrixActivityFilterChange = handleMatrixActivityFilterChange;
window.toggleMatrixActiveOnly = handleMatrixActivityFilterChange;

function populateMatrixDeptFilter() {
    const sel = document.getElementById('matrix-dept-filter');
    if (!sel) return;

    const depts = (typeof AppState !== 'undefined' && AppState.departments && AppState.departments.length > 0)
        ? AppState.departments
        : [];

    const currentVal = sel.value;
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const allLabel = isHod ? '🏢 All Managed Units' : '🏢 All Departments';

    let html = `<option value="all">${allLabel}</option>`;
    depts.forEach(d => {
        const isSub = d.parent_id && parseInt(d.parent_id, 10) > 0;
        const prefix = isSub ? '  ↳ ' : '';
        html += `<option value="${d.id}">${prefix}${escapeHtml(d.name)}</option>`;
    });

    sel.innerHTML = html;
    if (currentVal && Array.from(sel.options).some(o => o.value === currentVal)) {
        sel.value = currentVal;
    }

    populateMatrixEmpFilter();
}
window.populateMatrixDeptFilter = populateMatrixDeptFilter;

function getMatrixScopedEmployees() {
    const deptVal = document.getElementById('matrix-dept-filter')?.value || 'all';
    const allEmps = (typeof AppState !== 'undefined' && Array.isArray(AppState.employees)) ? AppState.employees : [];
    return allEmps.filter(e => {
        if (e.deleted_at) return false;
        if (e.is_active === 0 || e.is_active === '0') return false;
        if (deptVal !== 'all' && String(e.department_id) !== String(deptVal)) return false;
        return true;
    }).sort((a, b) => (a.name || '').localeCompare(b.name || ''));
}

function populateMatrixEmpFilter(query = '') {
    const listEl = document.getElementById('matrix-emp-dropdown-list');
    const hiddenEl = document.getElementById('matrix-emp-filter');
    const labelEl = document.getElementById('matrix-emp-selected-label');
    const resetBtn = document.getElementById('matrix-reset-emp-btn');
    if (!listEl || !hiddenEl) return;

    const scoped = getMatrixScopedEmployees();
    let currentVal = hiddenEl.value || 'all';

    // If selected employee doesn't belong to newly chosen department, reset to 'all'
    if (currentVal !== 'all' && !scoped.some(e => String(e.id) === String(currentVal))) {
        currentVal = 'all';
        hiddenEl.value = 'all';
        if (labelEl) labelEl.textContent = '👤 All Employees';
    }
    if (resetBtn) resetBtn.style.display = (currentVal !== 'all') ? '' : 'none';

    const q = (query || '').trim().toLowerCase();
    listEl.innerHTML = '';

    if (!q || 'all employees'.includes(q)) {
        const isSel = currentVal === 'all';
        const allItem = document.createElement('div');
        allItem.style.cssText = `padding: 6px 9px; border-radius: var(--radius-sm); cursor: pointer; font-size: 12.5px; font-weight: ${isSel ? '700' : '600'}; color: ${isSel ? 'var(--primary)' : 'var(--text-main)'}; background: ${isSel ? 'rgba(16, 185, 129, 0.1)' : 'transparent'}; display: flex; align-items: center; justify-content: space-between;`;
        allItem.innerHTML = `<span>👤 All Employees (${scoped.length})</span>${isSel ? '<span>✓</span>' : ''}`;
        allItem.onmouseenter = () => { if (!isSel) allItem.style.background = 'var(--bg-card-elevated)'; };
        allItem.onmouseleave = () => { if (!isSel) allItem.style.background = 'transparent'; };
        allItem.onclick = () => selectMatrixEmployee('all', '👤 All Employees');
        listEl.appendChild(allItem);
    }

    const filtered = scoped.filter(e => {
        if (!q) return true;
        const hay = `${e.name || ''} ${e.emp_code || ''} ${e.designation || ''} ${e.department_name || ''}`.toLowerCase();
        return hay.includes(q);
    });

    if (filtered.length === 0) {
        listEl.innerHTML += '<div style="padding: 10px; text-align: center; font-size: 12px; color: var(--text-muted); font-style: italic;">No matching employees</div>';
        return;
    }

    filtered.forEach(e => {
        const isSel = String(e.id) === String(currentVal);
        const item = document.createElement('div');
        item.style.cssText = `padding: 6px 9px; border-radius: var(--radius-sm); cursor: pointer; font-size: 12.5px; font-weight: ${isSel ? '700' : '600'}; color: ${isSel ? 'var(--primary)' : 'var(--text-main)'}; background: ${isSel ? 'rgba(16, 185, 129, 0.1)' : 'transparent'}; display: flex; align-items: center; justify-content: space-between; gap: 6px;`;
        const codeTag = e.emp_code ? ` <small style="color: var(--primary); font-family: monospace;">${escapeHtml(e.emp_code)}</small>` : '';
        const meta = [e.designation, e.department_name].filter(Boolean).join(' • ');
        item.innerHTML = `<div style="min-width: 0;"><div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(e.name)}${codeTag}</div>${meta ? `<div style="font-size: 10.5px; color: var(--text-muted); font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(meta)}</div>` : ''}</div>${isSel ? '<span style="color: var(--primary); font-weight: 800;">✓</span>' : ''}`;
        item.onmouseenter = () => { if (!isSel) item.style.background = 'var(--bg-card-elevated)'; };
        item.onmouseleave = () => { if (!isSel) item.style.background = 'transparent'; };
        item.onclick = () => selectMatrixEmployee(String(e.id), `👤 ${e.name}`);
        listEl.appendChild(item);
    });
}
window.populateMatrixEmpFilter = populateMatrixEmpFilter;

function toggleMatrixEmpDropdown(e) {
    if (e) e.stopPropagation();
    const menu = document.getElementById('matrix-emp-dropdown-menu');
    const searchInput = document.getElementById('matrix-emp-search-input');
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    menu.style.display = isOpen ? 'none' : 'block';
    if (!isOpen) {
        if (searchInput) searchInput.value = '';
        populateMatrixEmpFilter('');
        if (searchInput) setTimeout(() => searchInput.focus(), 30);
    }
}
window.toggleMatrixEmpDropdown = toggleMatrixEmpDropdown;

function filterMatrixEmpList(query) {
    populateMatrixEmpFilter(query);
}
window.filterMatrixEmpList = filterMatrixEmpList;

function selectMatrixEmployee(empId, labelText) {
    const hiddenEl = document.getElementById('matrix-emp-filter');
    const labelEl = document.getElementById('matrix-emp-selected-label');
    const menu = document.getElementById('matrix-emp-dropdown-menu');
    const resetBtn = document.getElementById('matrix-reset-emp-btn');
    if (hiddenEl) hiddenEl.value = empId || 'all';
    if (labelEl) labelEl.textContent = labelText || '👤 All Employees';
    if (menu) menu.style.display = 'none';
    if (resetBtn) resetBtn.style.display = (empId && empId !== 'all') ? '' : 'none';
    loadReports();
}
window.selectMatrixEmployee = selectMatrixEmployee;

function clearMatrixEmployeeFilter() {
    selectMatrixEmployee('all', '👤 All Employees');
}
window.clearMatrixEmployeeFilter = clearMatrixEmployeeFilter;

function handleMatrixDeptChange() {
    const hiddenEl = document.getElementById('matrix-emp-filter');
    const labelEl = document.getElementById('matrix-emp-selected-label');
    if (hiddenEl) hiddenEl.value = 'all';
    if (labelEl) labelEl.textContent = '👤 All Employees';
    populateMatrixEmpFilter('');
    loadReports();
}
window.handleMatrixDeptChange = handleMatrixDeptChange;

document.addEventListener('click', (e) => {
    const wrap = document.getElementById('matrix-emp-search-wrapper');
    const menu = document.getElementById('matrix-emp-dropdown-menu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.style.display = 'none';
    }
});

async function loadReports() {
    const deptSelect = document.getElementById('matrix-dept-filter');
    if (deptSelect && deptSelect.options.length <= 1) {
        populateMatrixDeptFilter();
    } else {
        populateMatrixEmpFilter();
    }
    const deptVal = deptSelect?.value || 'all';
    const empVal = document.getElementById('matrix-emp-filter')?.value || 'all';
    const startDate = document.getElementById('report-start-date')?.value || new Date(Date.now() - 7 * 86400000).toISOString().split('T')[0];
    const endDate = document.getElementById('report-end-date')?.value || new Date().toISOString().split('T')[0];

    try {
        const res = await fetch(`api/reports.php?action=matrix&department_id=${encodeURIComponent(deptVal)}&employee_id=${encodeURIComponent(empVal)}&start_date=${startDate}&end_date=${endDate}`);
        const data = await res.json();

        if (!data.success) {
            showToast("Failed to load reports.", "error");
            return;
        }

        _matrixLastReportData = data;
        renderMatrixKpis(data);
        renderSelectedEmployeeBanner(data);
        renderDepartmentMatrix(data);
        renderEmployeeBreakdown(data);
        renderProgramsMatrix(data);
        renderCombinedWorkLog(data);
        renderDutyStats(data.duty_summary);

    } catch (err) {
        console.error("Error loading reports:", err);
    }
}

function renderSelectedEmployeeBanner(data) {
    const banner = document.getElementById('matrix-selected-emp-banner');
    if (!banner) return;
    const emp = data.selected_employee;
    if (!emp) {
        banner.style.display = 'none';
        return;
    }
    banner.style.display = 'flex';
    const av = document.getElementById('matrix-sel-emp-avatar');
    const nm = document.getElementById('matrix-sel-emp-name');
    const mt = document.getElementById('matrix-sel-emp-meta');
    if (av) av.textContent = (emp.employee_name || '?').charAt(0).toUpperCase();
    if (nm) nm.textContent = `${emp.employee_name}${emp.emp_code ? ' (' + emp.emp_code + ')' : ''}`;
    if (mt) mt.textContent = [emp.designation, emp.department_name, emp.team_name].filter(Boolean).join(' • ');
}

function renderMatrixKpis(data) {
    const contentEl = document.getElementById('matrix-kpi-content');
    const tasksDoneEl = document.getElementById('matrix-kpi-tasks-done');
    const tasksSubEl = document.getElementById('matrix-kpi-tasks-sub');
    const sheetEntriesEl = document.getElementById('matrix-kpi-sheet-entries');
    const sheetsCountEl = document.getElementById('matrix-kpi-sheets-count');
    const dutyHoursEl = document.getElementById('matrix-kpi-duty-hours');
    const activeEmpsEl = document.getElementById('matrix-kpi-active-emps');

    const ts = data.tasks_summary || { total: 0, completed: 0, in_progress: 0, pending: 0 };
    const ds = data.duty_summary || { active_employees: 0, total_sheets: 0, total_hours: 0 };
    const dc = data.detailed_counts || {};
    const entriesCount = (dc.sheets_total !== undefined) ? dc.sheets_total : (data.detailed_sheet_entries || []).length;

    if (contentEl) contentEl.textContent = Number(data.grand_total || 0).toLocaleString();
    if (tasksDoneEl) tasksDoneEl.textContent = `${ts.completed} / ${ts.total}`;
    if (tasksSubEl) tasksSubEl.textContent = `${ts.in_progress} In Progress • ${ts.pending} Pending`;
    if (sheetEntriesEl) sheetEntriesEl.textContent = Number(entriesCount).toLocaleString();
    if (sheetsCountEl) sheetsCountEl.textContent = `${ds.total_sheets} daily sheet${ds.total_sheets === 1 ? '' : 's'} logged`;
    if (dutyHoursEl) dutyHoursEl.textContent = `${ds.total_hours} hrs`;
    if (activeEmpsEl) activeEmpsEl.textContent = `${ds.active_employees} active staff`;
}

// Render Matrix 1: Department vs Content Type
function renderDepartmentMatrix(data) {
    const thead = document.getElementById('matrix-dept-thead');
    const tbody = document.getElementById('matrix-dept-tbody');
    if (!thead || !tbody) return;

    const contentTypes = data.content_types || ['Reels', 'YT Videos', 'Post Cards', 'FB Videos', 'Podcast'];

    thead.innerHTML = `
        <tr>
            <th class="col-dept">Departments</th>
            ${contentTypes.map(ct => `<th>${escapeHtml(ct)}</th>`).join('')}
            <th class="col-total">Total</th>
        </tr>
    `;

    tbody.innerHTML = '';
    const deptRows = data.department_matrix || [];

    deptRows.forEach(dept => {
        const tr = document.createElement('tr');
        const countsHtml = contentTypes.map(ct => `<td>${dept.counts[ct] || 0}</td>`).join('');
        tr.innerHTML = `
            <td class="cell-dept-name">${escapeHtml(dept.department)}</td>
            ${countsHtml}
            <td class="cell-row-total">${dept.row_total || 0}</td>
        `;
        tbody.appendChild(tr);
    });

    const totalsRow = document.createElement('tr');
    totalsRow.className = 'row-column-totals';
    const colTotalsHtml = contentTypes.map(ct => `<td>${data.column_totals[ct] || 0}</td>`).join('');
    totalsRow.innerHTML = `
        <td>Total</td>
        ${colTotalsHtml}
        <td class="cell-grand-total">${data.grand_total || 0}</td>
    `;
    tbody.appendChild(totalsRow);

    const dashContent = document.getElementById('dash-stat-content');
    if (dashContent) {
        const totalVal = data.grand_total || 0;
        dashContent.textContent = `${Number(totalVal).toLocaleString()} Units`;
    }
}

// Render Matrix 2: Team & Employee Performance Breakdown (Tasks Done instead of Mistakes)
function renderEmployeeBreakdown(data) {
    const thead = document.getElementById('matrix-employee-thead');
    const tbody = document.getElementById('matrix-employee-tbody');
    if (!thead || !tbody) return;

    const contentTypes = data.content_types || ['Reels', 'YT Videos', 'Post Cards', 'FB Videos', 'Podcast'];

    thead.innerHTML = `
        <tr>
            <th style="width: 1%; white-space: nowrap; text-align: left;">Department</th>
            <th style="text-align: left; white-space: nowrap;">Employee Name</th>
            ${contentTypes.map(ct => `<th>${escapeHtml(ct)}</th>`).join('')}
            <th class="col-total" style="white-space: nowrap;">Sheet Total</th>
            <th style="white-space: nowrap; text-align: center; background: #1d4ed8; color: #ffffff;">🎯 Tasks Done</th>
            <th style="white-space: nowrap; text-align: center; background: #0f766e; color: #ffffff;">🎬 Programs</th>
        </tr>
    `;

    tbody.innerHTML = '';
    const allEmps = data.employee_breakdown || [];
    const activityMode = document.getElementById('matrix-emp-activity-filter')?.value || 'all';
    const hasActivity = (e) => (e.total || 0) > 0 || (e.tasks_total || 0) > 0 || (e.programs_total || 0) > 0;
    const emps = activityMode === 'active'
        ? allEmps.filter(hasActivity)
        : (activityMode === 'zero' ? allEmps.filter(e => !hasActivity(e)) : allEmps);

    const shownCountEl = document.getElementById('matrix-emp-shown-count');
    if (shownCountEl) {
        if (activityMode === 'active') {
            shownCountEl.textContent = `${emps.length} active of ${allEmps.length}`;
        } else if (activityMode === 'zero') {
            shownCountEl.textContent = `${emps.length} zero activity of ${allEmps.length}`;
        } else {
            shownCountEl.textContent = `${emps.length} staff`;
        }
    }
    const colTotals = {};
    contentTypes.forEach(ct => colTotals[ct] = 0);
    let grandTotal = 0;
    let totalTasksDone = 0;
    let totalTasksAll = 0;
    let totalProgsDone = 0;
    let totalProgsAll = 0;

    if (emps.length === 0) {
        const emptyMsg = activityMode === 'zero'
            ? 'Great! Every staff member in this scope has recorded activity.'
            : 'No staff activity recorded in this date range.';
        tbody.innerHTML = `<tr><td colspan="${contentTypes.length + 5}" style="text-align: center; padding: 24px; color: var(--text-muted);">${emptyMsg}</td></tr>`;
        return;
    }

    emps.forEach(emp => {
        const tr = document.createElement('tr');
        const countsHtml = contentTypes.map(ct => {
            const val = emp.counts[ct] || 0;
            colTotals[ct] += val;
            return `<td>${val}</td>`;
        }).join('');
        grandTotal += (emp.total || 0);

        const tDone = parseInt(emp.tasks_completed || 0, 10);
        const tTotal = parseInt(emp.tasks_total || 0, 10);
        const tProg = parseInt(emp.tasks_in_progress || 0, 10);
        const tPend = parseInt(emp.tasks_pending || 0, 10);
        totalTasksDone += tDone;
        totalTasksAll += tTotal;

        const pDone = parseInt(emp.programs_completed || 0, 10);
        const pTotal = parseInt(emp.programs_total || 0, 10);
        const pAvg = emp.programs_avg_label && emp.programs_avg_label !== '—' ? emp.programs_avg_label : '';
        const pRoles = Array.isArray(emp.program_roles) && emp.program_roles.length ? emp.program_roles.join('/') : '';
        totalProgsDone += pDone;
        totalProgsAll += pTotal;

        const taskBadge = (tTotal > 0)
            ? `<span class="badge" style="background: ${tDone > 0 ? 'rgba(16, 185, 129, 0.14)' : 'rgba(37, 99, 235, 0.1)'}; color: ${tDone > 0 ? '#059669' : '#2563eb'}; border: 1px solid ${tDone > 0 ? 'rgba(16, 185, 129, 0.3)' : 'rgba(37, 99, 235, 0.25)'}; font-weight: 800; padding: 3px 9px; border-radius: 12px; font-size: 11.5px; white-space: nowrap;" title="${tDone} Completed • ${tProg} In Progress • ${tPend} Pending">✅ ${tDone} / ${tTotal}</span>`
            : `<span style="color: #94a3b8; font-size: 12px;">0</span>`;

        const progBadge = (pTotal > 0)
            ? `<div style="display: inline-flex; flex-direction: column; align-items: center; gap: 2px;">
                   <span class="badge" style="background: rgba(15, 118, 110, 0.12); color: #0f766e; border: 1px solid rgba(15, 118, 110, 0.28); font-weight: 800; padding: 2px 8px; border-radius: 12px; font-size: 11.5px; white-space: nowrap;" title="${pRoles ? pRoles + ' • ' : ''}${pDone} Completed of ${pTotal} episodes">🎬 ${pDone} / ${pTotal}</span>
                   ${pAvg ? `<span style="font-size: 10px; color: var(--text-muted); font-weight: 700; white-space: nowrap;">⏱ ${escapeHtml(pAvg)}</span>` : ''}
               </div>`
            : `<span style="color: #94a3b8; font-size: 12px;">0</span>`;

        const safeName = escapeHtml(emp.employee_name);
        tr.innerHTML = `
            <td style="text-align: left; font-weight: 600; white-space: nowrap;">${escapeHtml(emp.department_name || 'General')}</td>
            <td style="text-align: left; white-space: nowrap;">
                <a href="javascript:void(0)" onclick="selectMatrixEmployee('${emp.employee_id}', '👤 ${safeName.replace(/'/g, "\\'")}')" style="font-weight: 700; color: var(--text-main); text-decoration: none;" title="Click to filter full report for ${safeName}">${safeName}</a>
            </td>
            ${countsHtml}
            <td class="cell-row-total">${emp.total || 0}</td>
            <td style="text-align: center;">${taskBadge}</td>
            <td style="text-align: center;">${progBadge}</td>
        `;
        tbody.appendChild(tr);
    });

    const totalsRow = document.createElement('tr');
    totalsRow.className = 'row-column-totals';
    const colTotalsHtml = contentTypes.map(ct => `<td>${colTotals[ct]}</td>`).join('');
    totalsRow.innerHTML = `
        <td colspan="2" style="font-weight: 800; text-align: left; padding-left: 14px;">Total</td>
        ${colTotalsHtml}
        <td class="cell-grand-total">${grandTotal}</td>
        <td style="text-align: center; font-weight: 800; color: #059669;">${totalTasksDone} / ${totalTasksAll}</td>
        <td style="text-align: center; font-weight: 800; color: #0f766e;">${(data.program_summary?.ready_digital || 0)} / ${(data.program_summary?.total || 0)}</td>
    `;
    tbody.appendChild(totalsRow);
}

function renderProgramsMatrix(data) {
    const tbody = document.getElementById('matrix-programs-tbody');
    const titleEl = document.getElementById('matrix-programs-title');
    const subEl = document.getElementById('matrix-programs-subtitle');
    const pillsEl = document.getElementById('matrix-programs-summary-pills');
    const badgeEl = document.getElementById('mat-view-programs-badge');
    if (!tbody) return;

    const progs = data.program_matrix || [];
    const ps = data.program_summary || { total: 0, pre_production: 0, shoot: 0, post_production: 0, ready_digital: 0, clips: 0, reels: 0, avg_turnaround_label: '—' };
    const selEmp = data.selected_employee;

    if (badgeEl) badgeEl.textContent = progs.length;
    if (titleEl) {
        titleEl.textContent = selEmp
            ? `🎬 Programs Matrix — ${selEmp.employee_name}`
            : '🎬 Program Production Matrix';
    }
    if (subEl) {
        subEl.textContent = `${progs.length} episode(s) from ${data.start_date} to ${data.end_date} • Avg Turnaround: ${ps.avg_turnaround_label || '—'}`;
    }
    if (pillsEl) {
        pillsEl.innerHTML = `
            <span class="badge" style="background: rgba(59,130,246,0.12); color: #2563eb; font-weight: 700; padding: 4px 9px; border-radius: 99px; font-size: 11px;">Total: ${ps.total}</span>
            <span class="badge" style="background: rgba(245,158,11,0.14); color: #d97706; font-weight: 700; padding: 4px 9px; border-radius: 99px; font-size: 11px;">Pre-Prod: ${ps.pre_production}</span>
            <span class="badge" style="background: rgba(239,68,68,0.13); color: #dc2626; font-weight: 700; padding: 4px 9px; border-radius: 99px; font-size: 11px;">Shoot: ${ps.shoot}</span>
            <span class="badge" style="background: rgba(139,92,246,0.13); color: #7c3aed; font-weight: 700; padding: 4px 9px; border-radius: 99px; font-size: 11px;">Post: ${ps.post_production}</span>
            <span class="badge" style="background: rgba(16,185,129,0.14); color: #059669; font-weight: 700; padding: 4px 9px; border-radius: 99px; font-size: 11px;">TX &amp; Digital: ${ps.ready_digital}</span>
            <span class="badge" style="background: rgba(15,118,110,0.14); color: #0f766e; font-weight: 800; padding: 4px 9px; border-radius: 99px; font-size: 11px;">⏱ Avg: ${escapeHtml(ps.avg_turnaround_label || '—')}</span>
        `;
    }

    if (progs.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 28px; color: var(--text-muted);">No programs recorded for this scope and date range.</td></tr>`;
        return;
    }

    const phaseMeta = {
        pre_production: { label: 'Pre-Prod', bg: 'rgba(245,158,11,0.14)', col: '#d97706' },
        shoot: { label: 'Shoot', bg: 'rgba(239,68,68,0.14)', col: '#dc2626' },
        post_production: { label: 'Post-Prod', bg: 'rgba(139,92,246,0.14)', col: '#7c3aed' },
        ready_digital: { label: 'TX & Digital', bg: 'rgba(16,185,129,0.14)', col: '#059669' }
    };

    tbody.innerHTML = progs.map(p => {
        const pm = phaseMeta[p.current_phase] || phaseMeta.pre_production;
        const people = [];
        if (p.anchor_name) people.push(`<div>🎤 <strong>${escapeHtml(p.anchor_name)}</strong></div>`);
        if (p.producer_name) people.push(`<div style="color: var(--text-muted);">🎬 ${escapeHtml(p.producer_name)}</div>`);
        const roleTag = p.role_for_selected ? ` <span style="font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 6px; background: rgba(16,185,129,0.14); color: #059669;">${escapeHtml(p.role_for_selected)}</span>` : '';

        return `
            <tr>
                <td style="white-space: nowrap; font-weight: 700;">${escapeHtml(p.program_date)}</td>
                <td>
                    <strong>${escapeHtml(p.program_name)}</strong>
                    <span style="font-size: 10.5px; font-weight: 700; background: rgba(59,130,246,0.12); color: #2563eb; padding: 1px 6px; border-radius: 5px; margin-left: 5px;">${escapeHtml(p.episode_no)}</span>
                    ${roleTag}
                </td>
                <td style="white-space: nowrap;">
                    <span style="font-size: 10.5px; font-weight: 800; padding: 1px 6px; border-radius: 5px; background: rgba(16,185,129,0.12); color: #059669;">${escapeHtml(p.region)}</span>
                    <span style="font-size: 11.5px; color: var(--text-muted); margin-left: 4px;">${escapeHtml(p.format_type)}</span>
                </td>
                <td style="font-size: 11.5px; white-space: nowrap;">${people.join('') || '<span style="color: var(--text-muted);">—</span>'}</td>
                <td style="text-align: center; white-space: nowrap;">
                    <span class="badge" style="background: ${pm.bg}; color: ${pm.col}; font-weight: 800; font-size: 11px; padding: 2px 8px; border-radius: 99px;">${pm.label} • ${p.stages_done}/${p.stages_total}</span>
                </td>
                <td style="text-align: center; font-weight: 700; color: ${p.revisions_count > 0 ? '#dc2626' : 'var(--text-muted)'};">${p.revisions_count || 0}</td>
                <td style="text-align: center; font-weight: 800; color: #0f766e; white-space: nowrap;">${escapeHtml(p.time_taken_label || '—')}</td>
                <td style="text-align: center; white-space: nowrap; font-weight: 700;">
                    <span style="color: #db2777;">✂️ ${p.clips_count || 0}</span> / <span style="color: #0891b2;">📱 ${p.reels_count || 0}</span>
                </td>
            </tr>
        `;
    }).join('');
}

function syncMatrixLogSubFilterVisibility() {
    const typeSel = document.getElementById('mat-log-type-filter');
    const statusSel = document.getElementById('mat-log-status-filter');
    if (_matrixLogActiveTab === 'tasks') {
        if (typeSel) { typeSel.style.display = 'none'; typeSel.value = ''; }
        if (statusSel) statusSel.style.display = '';
    } else if (_matrixLogActiveTab === 'sheets') {
        if (typeSel) typeSel.style.display = '';
        if (statusSel) { statusSel.style.display = 'none'; statusSel.value = ''; }
    } else {
        if (typeSel) typeSel.style.display = '';
        if (statusSel) { statusSel.style.display = 'none'; statusSel.value = ''; }
    }
}

function switchMatrixLogTab(tab) {
    _matrixLogActiveTab = tab || 'all';
    ['all', 'tasks', 'sheets'].forEach(t => {
        const btn = document.getElementById(`btn-mat-log-${t}`);
        if (btn) btn.className = (t === _matrixLogActiveTab) ? 'btn btn-primary' : 'btn btn-outline';
    });
    syncMatrixLogSubFilterVisibility();
    loadMatrixWorkLogPage(true);
}
window.switchMatrixLogTab = switchMatrixLogTab;

function handleMatrixLogSearchInput(val) {
    const clr = document.getElementById('mat-log-search-clear');
    if (clr) clr.style.display = (val && val.trim()) ? 'inline-block' : 'none';
    if (_matrixLogSearchTimer) clearTimeout(_matrixLogSearchTimer);
    _matrixLogSearchTimer = setTimeout(() => {
        loadMatrixWorkLogPage(true);
    }, 280);
}
window.handleMatrixLogSearchInput = handleMatrixLogSearchInput;

function clearMatrixLogSearch() {
    const inp = document.getElementById('mat-log-search-input');
    const clr = document.getElementById('mat-log-search-clear');
    if (inp) inp.value = '';
    if (clr) clr.style.display = 'none';
    loadMatrixWorkLogPage(true);
}
window.clearMatrixLogSearch = clearMatrixLogSearch;

function handleMatrixLogSubFilterChange() {
    loadMatrixWorkLogPage(true);
}
window.handleMatrixLogSubFilterChange = handleMatrixLogSubFilterChange;

function initMatrixLogScrollObserver() {
    const sentinel = document.getElementById('matrix-log-sentinel');
    if (!sentinel || _matrixLogObserver || !('IntersectionObserver' in window)) return;
    _matrixLogObserver = new IntersectionObserver((entries) => {
        if (!entries.some(e => e.isIntersecting)) return;
        if (_matrixMainView !== 'entries') return;
        if (_matrixLogHasMore && !_matrixLogLoading) {
            loadMatrixWorkLogPage(false);
        }
    }, { root: null, rootMargin: '260px 0px' });
    _matrixLogObserver.observe(sentinel);
}

function renderMatrixLogRowHtml(item, isSingleEmp) {
    if (item.item_type === 'task') {
        const dateStr = (item.display_date || '').substring(0, 10);
        const st = (item.status_val || 'pending').toLowerCase();
        const stBadge = st === 'completed'
            ? '<span class="badge" style="background: rgba(16, 185, 129, 0.14); color: #059669; font-weight: 700; font-size: 11px;">✅ Completed</span>'
            : (st === 'in_progress'
                ? '<span class="badge" style="background: rgba(59, 130, 246, 0.14); color: #2563eb; font-weight: 700; font-size: 11px;">⚡ In Progress</span>'
                : '<span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #d97706; font-weight: 700; font-size: 11px;">⏳ Pending</span>');
        const linkHtml = item.link_url ? `<div style="margin-top: 3px;"><a href="${escapeHtml(item.link_url)}" target="_blank" rel="noopener" style="font-size: 11px; color: var(--primary); word-break: break-all;">🔗 ${escapeHtml(item.link_url.length > 60 ? item.link_url.slice(0, 60) + '…' : item.link_url)}</a></div>` : '';
        const descHtml = item.desc_text ? `<div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">${escapeHtml(item.desc_text)}</div>` : '';
        const timeMeta = item.display_time ? `<div style="font-size: 10.5px; color: var(--text-muted);">${escapeHtml(item.display_time)}</div>` : '';
        return `
            <tr>
                <td style="white-space: nowrap;"><strong>${escapeHtml(dateStr)}</strong>${timeMeta}</td>
                <td><span class="badge" style="background: rgba(37, 99, 235, 0.12); color: #2563eb; font-weight: 700; font-size: 11px;">🎯 Task</span></td>
                ${isSingleEmp ? '' : `<td style="font-weight: 600;">${escapeHtml(item.employee_name || '')}</td>`}
                <td>
                    <div style="font-weight: 600; font-size: 12px;">${escapeHtml(item.dept_label || '-')}</div>
                    <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(item.type_label || 'Task')}</div>
                </td>
                <td><strong>${escapeHtml(item.title_text || '')}</strong>${descHtml}${linkHtml}</td>
                <td style="text-align: center;">${stBadge}</td>
            </tr>
        `;
    } else {
        const titleHtml = (item.title_text && String(item.title_text).trim())
            ? `<div>${escapeHtml(item.title_text)}</div>`
            : '';
        const linkHtml = item.link_url ? `<div style="${titleHtml ? 'margin-top: 3px;' : ''}"><a href="${escapeHtml(item.link_url)}" target="_blank" rel="noopener" style="font-size: 11px; color: var(--primary); word-break: break-all;">🔗 ${escapeHtml(item.link_url.length > 60 ? item.link_url.slice(0, 60) + '…' : item.link_url)}</a></div>` : '';
        return `
            <tr>
                <td style="white-space: nowrap;"><strong>${escapeHtml(item.display_date || '')}</strong><div style="font-size: 10.5px; color: var(--text-muted);">${escapeHtml(item.display_time || '')}</div></td>
                <td><span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 700; font-size: 11px;">📝 Sheet</span></td>
                ${isSingleEmp ? '' : `<td style="font-weight: 600;">${escapeHtml(item.employee_name || '')}</td>`}
                <td>
                    <div style="font-weight: 600; font-size: 12px;">${escapeHtml(item.dept_label || '-')}</div>
                    <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(item.type_label || 'Entry')}</div>
                </td>
                <td>${titleHtml}${linkHtml || (!titleHtml ? '<span style="color: var(--text-muted);">—</span>' : '')}</td>
                <td style="text-align: center;"><span class="badge" style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); color: var(--text-main); font-weight: 700; font-size: 11px;">Qty: ${parseInt(item.qty_val || 1, 10)}</span></td>
            </tr>
        `;
    }
}

function updateMatrixLogFooter() {
    const footer = document.getElementById('matrix-log-footer');
    const subEl = document.getElementById('matrix-combined-log-subtitle');
    const data = _matrixLastReportData;
    if (subEl && data) {
        subEl.textContent = `Showing ${_matrixLogShownCount.toLocaleString()} of ${_matrixLogActiveTotal.toLocaleString()} matching entr${_matrixLogActiveTotal === 1 ? 'y' : 'ies'} (${data.start_date} to ${data.end_date}).`;
    }
    if (!footer) return;
    if (_matrixLogLoading) {
        footer.style.display = 'flex';
        footer.innerHTML = `<span style="font-weight: 600; color: var(--primary);">⏳ Loading more entries...</span>`;
        return;
    }
    if (_matrixLogActiveTotal === 0) {
        footer.style.display = 'none';
        footer.innerHTML = '';
        return;
    }
    footer.style.display = 'flex';
    if (_matrixLogHasMore) {
        const rem = Math.max(0, _matrixLogActiveTotal - _matrixLogShownCount);
        footer.innerHTML = `
            <span>Loaded <strong>${_matrixLogShownCount.toLocaleString()}</strong> of <strong>${_matrixLogActiveTotal.toLocaleString()}</strong></span>
            <button type="button" class="btn btn-outline" onclick="loadMatrixWorkLogPage(false)" style="padding: 4px 12px; font-size: 11.5px; font-weight: 700; border-radius: 8px;">Load next ${Math.min(50, rem)} ↓</button>
        `;
    } else {
        footer.innerHTML = `<span style="color: #059669; font-weight: 700;">✓ All ${_matrixLogActiveTotal.toLocaleString()} entries loaded</span>`;
    }
}

async function loadMatrixWorkLogPage(reset = true) {
    const tbody = document.getElementById('matrix-combined-log-tbody');
    if (!tbody || !_matrixLastReportData) return;
    if (_matrixLogLoading && !reset) return;

    const data = _matrixLastReportData;
    const isSingleEmp = !!data.filter_employee_id;
    const reqId = ++_matrixLogReqSeq;

    if (reset) {
        _matrixLogOffset = 0;
        _matrixLogShownCount = 0;
        _matrixLogHasMore = false;
        _matrixLogDirty = false;
        tbody.innerHTML = `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="text-align: center; padding: 26px; color: var(--text-muted);">Loading entries...</td></tr>`;
    }

    _matrixLogLoading = true;
    updateMatrixLogFooter();

    const deptId = document.getElementById('matrix-dept-filter')?.value || 'all';
    const empId = document.getElementById('matrix-emp-filter')?.value || 'all';
    const search = (document.getElementById('mat-log-search-input')?.value || '').trim();
    const contentType = document.getElementById('mat-log-type-filter')?.value || '';
    const taskStatus = document.getElementById('mat-log-status-filter')?.value || '';

    const params = new URLSearchParams({
        action: 'work_log_page',
        start_date: data.start_date || '',
        end_date: data.end_date || '',
        department_id: deptId,
        employee_id: empId,
        source: _matrixLogActiveTab,
        offset: String(_matrixLogOffset),
        limit: '50'
    });
    if (search) params.set('search', search);
    if (contentType) params.set('content_type', contentType);
    if (taskStatus) params.set('task_status', taskStatus);

    try {
        const res = await fetch(`api/reports.php?${params.toString()}`);
        const json = await res.json();
        if (reqId !== _matrixLogReqSeq) return; // Stale request ignored

        if (!json.success) {
            if (reset) tbody.innerHTML = `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="text-align: center; padding: 24px; color: #dc2626;">Could not load entries.</td></tr>`;
            _matrixLogHasMore = false;
            return;
        }

        const items = json.items || [];
        const counts = json.counts || {};
        _matrixLogActiveTotal = Number(counts.active_total ?? 0);
        _matrixLogOffset = Number(json.next_offset ?? (_matrixLogOffset + items.length));
        _matrixLogHasMore = !!json.has_more;

        const cntAll = document.getElementById('mat-log-cnt-all');
        const cntTasks = document.getElementById('mat-log-cnt-tasks');
        const cntSheets = document.getElementById('mat-log-cnt-sheets');
        if (cntAll && counts.all !== undefined) cntAll.textContent = Number(counts.all).toLocaleString();
        if (cntTasks && counts.tasks !== undefined) cntTasks.textContent = Number(counts.tasks).toLocaleString();
        if (cntSheets && counts.sheets !== undefined) cntSheets.textContent = Number(counts.sheets).toLocaleString();

        if (reset) tbody.innerHTML = '';

        if (items.length === 0 && _matrixLogShownCount === 0) {
            tbody.innerHTML = `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="text-align: center; padding: 28px; color: var(--text-muted);">No matching tasks or worksheet entries found.</td></tr>`;
        } else if (items.length > 0) {
            const rowsHtml = items.map(it => renderMatrixLogRowHtml(it, isSingleEmp)).join('');
            tbody.insertAdjacentHTML('beforeend', rowsHtml);
            _matrixLogShownCount += items.length;
        }
    } catch (err) {
        if (reqId !== _matrixLogReqSeq) return;
        console.error('Work log page error:', err);
        if (reset) tbody.innerHTML = `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="text-align: center; padding: 24px; color: #dc2626;">Network error loading entries.</td></tr>`;
        _matrixLogHasMore = false;
    } finally {
        if (reqId === _matrixLogReqSeq) {
            _matrixLogLoading = false;
            updateMatrixLogFooter();
        }
    }
}
window.loadMatrixWorkLogPage = loadMatrixWorkLogPage;

function renderCombinedWorkLog(data) {
    const titleEl = document.getElementById('matrix-combined-log-title');
    const subEl = document.getElementById('matrix-combined-log-subtitle');
    const thEmp = document.getElementById('mat-log-th-emp');
    const cntAll = document.getElementById('mat-log-cnt-all');
    const cntTasks = document.getElementById('mat-log-cnt-tasks');
    const cntSheets = document.getElementById('mat-log-cnt-sheets');
    const viewBadge = document.getElementById('mat-view-entries-badge');
    const typeSel = document.getElementById('mat-log-type-filter');

    const dc = data.detailed_counts || {};
    const trueTasksTotal = (dc.tasks_total !== undefined) ? Number(dc.tasks_total) : (data.detailed_tasks || []).length;
    const trueSheetsTotal = (dc.sheets_total !== undefined) ? Number(dc.sheets_total) : (data.detailed_sheet_entries || []).length;
    const trueCombinedTotal = trueTasksTotal + trueSheetsTotal;
    const isSingleEmp = !!data.filter_employee_id;

    if (cntTasks) cntTasks.textContent = trueTasksTotal.toLocaleString();
    if (cntSheets) cntSheets.textContent = trueSheetsTotal.toLocaleString();
    if (cntAll) cntAll.textContent = trueCombinedTotal.toLocaleString();
    if (viewBadge) viewBadge.textContent = trueCombinedTotal.toLocaleString();

    if (titleEl) {
        titleEl.textContent = isSingleEmp && data.selected_employee
            ? `📋 Work Report: ${data.selected_employee.employee_name} (Tasks & WorkSheet Entries)`
            : '📋 Detailed Work Entries (Tasks & WorkSheet)';
    }
    if (subEl) {
        subEl.textContent = `${trueCombinedTotal.toLocaleString()} total entr${trueCombinedTotal === 1 ? 'y' : 'ies'} (${trueTasksTotal.toLocaleString()} tasks, ${trueSheetsTotal.toLocaleString()} worksheet) from ${data.start_date} to ${data.end_date}.`;
    }
    if (thEmp) {
        thEmp.style.display = isSingleEmp ? 'none' : '';
    }

    // Populate Content Type dropdown from current report's configured content types
    if (typeSel) {
        const prevVal = typeSel.value;
        const cTypes = Array.isArray(data.content_types) ? data.content_types : [];
        typeSel.innerHTML = '<option value="">📂 All Content Types</option>' +
            cTypes.map(ct => `<option value="${escapeHtml(ct)}">${escapeHtml(ct)}</option>`).join('');
        if (prevVal && cTypes.includes(prevVal)) {
            typeSel.value = prevVal;
        }
    }

    syncMatrixLogSubFilterVisibility();
    initMatrixLogScrollObserver();
    _matrixLogDirty = true;

    // Only fetch rows immediately if the user is currently viewing the Log tab (lazy-loads otherwise!)
    if (_matrixMainView === 'entries') {
        loadMatrixWorkLogPage(true);
    }
}

function printMatrixReport() {
    const data = _matrixLastReportData;
    if (!data) {
        showToast("Please wait for the report to load first.", "info");
        return;
    }

    const activeView = _matrixMainView || 'overview';
    const activeLogTab = _matrixLogActiveTab || 'all';

    const deptSel = document.getElementById('matrix-dept-filter');
    const deptLabel = deptSel ? (deptSel.options[deptSel.selectedIndex]?.text || 'All Departments').replace(/^🏢\s*/, '') : 'All Departments';
    const selEmp = data.selected_employee;
    const scopeTitle = selEmp
        ? `${selEmp.employee_name}${selEmp.emp_code ? ' (' + selEmp.emp_code + ')' : ''}${selEmp.designation ? ' — ' + selEmp.designation : ''}`
        : deptLabel;

    let reportLabel = 'Department & Team Matrix Report';
    if (activeView === 'programs') {
        reportLabel = 'Programs Production Matrix Report';
    } else if (activeView === 'entries') {
        reportLabel = activeLogTab === 'tasks'
            ? 'Tasks Report'
            : (activeLogTab === 'sheets' ? 'Daily WorkSheet Log' : 'Tasks & WorkSheet Log');
    }

    const scopeSub = selEmp
        ? `${selEmp.department_name || deptLabel} • ${selEmp.team_name || 'General'} — ${reportLabel}`
        : reportLabel;

    const contentTypes = data.content_types || [];
    const ts = data.tasks_summary || { total: 0, completed: 0, in_progress: 0, pending: 0 };
    const ps = data.program_summary || { total: 0, pre_production: 0, shoot: 0, post_production: 0, ready_digital: 0, clips: 0, reels: 0, avg_turnaround_label: '—' };
    const progsPrint = data.program_matrix || [];
    const tasks = data.detailed_tasks || [];
    const sheets = data.detailed_sheet_entries || [];
    const allEmpsPrint = data.employee_breakdown || [];
    const activityModePrint = document.getElementById('matrix-emp-activity-filter')?.value || 'all';
    const hasActivityPrint = (e) => (e.total || 0) > 0 || (e.tasks_total || 0) > 0 || (e.programs_total || 0) > 0;
    const emps = activityModePrint === 'active'
        ? allEmpsPrint.filter(hasActivityPrint)
        : (activityModePrint === 'zero' ? allEmpsPrint.filter(e => !hasActivityPrint(e)) : allEmpsPrint);
    const deptRows = data.department_matrix || [];
    const isSingleEmp = !!selEmp;

    const esc = (s) => escapeHtml(String(s ?? ''));

    // Build only the sections matching the active tab
    let secNum = 0;
    const nextSec = () => ++secNum;
    let bodySectionsHtml = '';

    if (activeView === 'overview') {
        const deptMatrixRowsHtml = deptRows.map(d => `
            <tr>
                <td style="text-align:left; font-weight:700;">${esc(d.department)}</td>
                ${contentTypes.map(ct => `<td>${d.counts[ct] || 0}</td>`).join('')}
                <td style="font-weight:800; background:#ecfdf5; color:#047857;">${d.row_total || 0}</td>
            </tr>
        `).join('');

        if (!isSingleEmp || (data.grand_total || 0) > 0) {
            bodySectionsHtml += `
                <h2>${nextSec()}. Department Content Matrix</h2>
                <table>
                    <thead>
                        <tr>
                            <th style="text-align:left;">Department</th>
                            ${contentTypes.map(ct => `<th>${esc(ct)}</th>`).join('')}
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${deptMatrixRowsHtml}
                        <tr class="tot-row">
                            <td style="text-align:left;">Total</td>
                            ${contentTypes.map(ct => `<td>${data.column_totals[ct] || 0}</td>`).join('')}
                            <td style="color:#047857;">${data.grand_total || 0}</td>
                        </tr>
                    </tbody>
                </table>
            `;
        } else {
            bodySectionsHtml += `
                <h2>${nextSec()}. Department Content Matrix</h2>
                <table><tbody><tr><td style="color:#64748b; padding:16px;">No matrix content output recorded in this period.</td></tr></tbody></table>
            `;
        }

        if (!isSingleEmp) {
            let empColTotals = {};
            contentTypes.forEach(ct => empColTotals[ct] = 0);
            let empSheetTotal = 0, empTDone = 0, empTAll = 0;
            const empRowsHtml = emps.map(e => {
                const cCells = contentTypes.map(ct => {
                    const v = e.counts[ct] || 0;
                    empColTotals[ct] += v;
                    return `<td>${v}</td>`;
                }).join('');
                empSheetTotal += (e.total || 0);
                empTDone += (e.tasks_completed || 0);
                empTAll += (e.tasks_total || 0);
                return `
                    <tr>
                        <td style="text-align:left; white-space:nowrap;">${esc(e.department_name || 'General')}</td>
                        <td style="text-align:left; font-weight:700; white-space:nowrap;">${esc(e.employee_name)}</td>
                        ${cCells}
                        <td style="font-weight:800; background:#ecfdf5; color:#047857;">${e.total || 0}</td>
                        <td style="font-weight:800; color:#1d4ed8;">${e.tasks_completed || 0} / ${e.tasks_total || 0}</td>
                        <td style="font-weight:800; color:#0f766e;">${e.programs_total > 0 ? `${e.programs_completed || 0}/${e.programs_total}${e.programs_avg_label && e.programs_avg_label !== '—' ? ' (' + esc(e.programs_avg_label) + ')' : ''}` : '0'}</td>
                    </tr>
                `;
            }).join('');

            bodySectionsHtml += `
                <h2>${nextSec()}. Department &amp; Employee Performance Breakdown</h2>
                <table>
                    <thead>
                        <tr>
                            <th style="width:1%; white-space:nowrap; text-align:left;">Department</th>
                            <th style="text-align:left; white-space:nowrap;">Employee Name</th>
                            ${contentTypes.map(ct => `<th>${esc(ct)}</th>`).join('')}
                            <th style="background:#059669; color:#fff; white-space:nowrap;">Sheet Total</th>
                            <th style="background:#1d4ed8; color:#fff; white-space:nowrap;">Tasks Done</th>
                            <th style="background:#0f766e; color:#fff; white-space:nowrap;">Programs</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${empRowsHtml}
                        <tr class="tot-row">
                            <td colspan="2" style="text-align:left;">Total</td>
                            ${contentTypes.map(ct => `<td>${empColTotals[ct] || 0}</td>`).join('')}
                            <td style="color:#047857;">${empSheetTotal}</td>
                            <td style="color:#1d4ed8;">${empTDone} / ${empTAll}</td>
                            <td style="color:#0f766e;">${ps.ready_digital} / ${ps.total}</td>
                        </tr>
                    </tbody>
                </table>
            `;
        }
    } else if (activeView === 'programs') {
        const progPhaseLabel = { pre_production: 'Pre-Prod', shoot: 'Shoot', post_production: 'Post-Prod', ready_digital: 'TX & Digital' };
        const progRowsHtml = progsPrint.length > 0 ? progsPrint.map(p => `
            <tr>
                <td style="white-space:nowrap;">${esc(p.program_date)}</td>
                <td style="text-align:left; font-weight:700;">${esc(p.program_name)} (${esc(p.episode_no)})${p.role_for_selected ? ' — ' + esc(p.role_for_selected) : ''}</td>
                <td style="white-space:nowrap;">${esc(p.region)} • ${esc(p.format_type)}</td>
                <td style="text-align:left;">${p.anchor_name ? 'Anchor: ' + esc(p.anchor_name) : ''}${p.anchor_name && p.producer_name ? '<br>' : ''}${p.producer_name ? 'Producer: ' + esc(p.producer_name) : ''}</td>
                <td style="white-space:nowrap; font-weight:700;">${progPhaseLabel[p.current_phase] || 'Pre-Prod'} (${p.stages_done}/${p.stages_total})</td>
                <td>${p.revisions_count || 0}</td>
                <td style="font-weight:800; color:#0f766e; white-space:nowrap;">${esc(p.time_taken_label || '—')}</td>
                <td style="white-space:nowrap;">${p.clips_count || 0} / ${p.reels_count || 0}</td>
            </tr>
        `).join('') : `<tr><td colspan="8" style="color:#64748b; padding:16px;">No programs recorded in this date range.</td></tr>`;

        bodySectionsHtml += `
            <h2>${nextSec()}. Programs Production Matrix (${progsPrint.length} Episodes • ${ps.ready_digital} Ready • Avg Time: ${esc(ps.avg_turnaround_label || '—')})</h2>
            <table>
                <thead>
                    <tr>
                        <th style="width:1%; white-space:nowrap;">Air Date</th>
                        <th style="text-align:left;">Program &amp; Ep</th>
                        <th>City / Format</th>
                        <th style="text-align:left;">Anchor / Producer</th>
                        <th>Stage</th>
                        <th>Revisions</th>
                        <th>Time Taken</th>
                        <th>Clips / Reels</th>
                    </tr>
                </thead>
                <tbody>${progRowsHtml}</tbody>
            </table>
        `;
    } else if (activeView === 'entries') {
        if (activeLogTab === 'all' || activeLogTab === 'tasks') {
            const tasksRowsHtml = tasks.length > 0 ? tasks.map((tk, idx) => {
                const st = (tk.status || 'pending').toLowerCase();
                const stLabel = st === 'completed' ? 'Completed' : (st === 'in_progress' ? 'In Progress' : 'Pending');
                const stColor = st === 'completed' ? '#047857' : (st === 'in_progress' ? '#1d4ed8' : '#b45309');
                const dateStr = (tk.completed_at || tk.created_at || '').substring(0, 10);
                return `
                    <tr>
                        <td>${idx + 1}</td>
                        <td style="white-space:nowrap;">${esc(dateStr)}</td>
                        ${isSingleEmp ? '' : `<td style="text-align:left; font-weight:600;">${esc(tk.employee_name)}</td>`}
                        <td style="text-align:left;">
                            <strong>${esc(tk.title)}</strong>
                            ${tk.description ? `<div style="font-size:10.5px; color:#475569; margin-top:2px;">${esc(tk.description)}</div>` : ''}
                            ${tk.link ? `<div style="font-size:10px; color:#0369a1; word-break:break-all; margin-top:2px;">${esc(tk.link)}</div>` : ''}
                        </td>
                        <td style="text-align:left;">${esc(tk.department || '-')}<br><span style="font-size:10px; color:#64748b;">${esc(tk.content_type || 'Task')}</span></td>
                        <td style="font-weight:700; color:${stColor};">${stLabel}</td>
                    </tr>
                `;
            }).join('') : `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="color:#64748b; padding:14px;">No tasks recorded in this date range.</td></tr>`;

            bodySectionsHtml += `
                <h2>${nextSec()}. Tasks Report (${tasks.length} Total • ${ts.completed} Completed)</h2>
                <table>
                    <thead>
                        <tr>
                            <th style="width:34px;">#</th>
                            <th style="width:88px;">Date</th>
                            ${isSingleEmp ? '' : '<th style="width:130px; text-align:left;">Employee</th>'}
                            <th style="text-align:left;">Task Title &amp; Details</th>
                            <th style="width:125px; text-align:left;">Dept / Type</th>
                            <th style="width:85px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>${tasksRowsHtml}</tbody>
                </table>
            `;
        }

        if (activeLogTab === 'all' || activeLogTab === 'sheets') {
            const sheetsRowsHtml = sheets.length > 0 ? sheets.map((sh, idx) => `
                <tr>
                    <td>${idx + 1}</td>
                    <td style="white-space:nowrap;">${esc(sh.sheet_date)}<div style="font-size:10px; color:#64748b;">${esc(sh.time_slot)}</div></td>
                    ${isSingleEmp ? '' : `<td style="text-align:left; font-weight:600;">${esc(sh.employee_name)}</td>`}
                    <td style="text-align:left;">
                        ${esc(sh.title)}
                        ${sh.link ? `<div style="font-size:10px; color:#0369a1; word-break:break-all; margin-top:2px;">${esc(sh.link)}</div>` : ''}
                    </td>
                    <td style="text-align:left;">${esc(sh.department || '-')}<br><span style="font-size:10px; color:#64748b;">${esc(sh.content_type || '-')}</span></td>
                    <td style="font-weight:700;">${parseInt(sh.count_val || 1, 10)}</td>
                </tr>
            `).join('') : `<tr><td colspan="${isSingleEmp ? 5 : 6}" style="color:#64748b; padding:14px;">No worksheet entries recorded in this date range.</td></tr>`;

            bodySectionsHtml += `
                <h2>${nextSec()}. Daily WorkSheet Entries (${sheets.length} Entries)</h2>
                <table>
                    <thead>
                        <tr>
                            <th style="width:34px;">#</th>
                            <th style="width:110px;">Date &amp; Slot</th>
                            ${isSingleEmp ? '' : '<th style="width:130px; text-align:left;">Employee</th>'}
                            <th style="text-align:left;">Work Title / Link</th>
                            <th style="width:125px; text-align:left;">Dept / Type</th>
                            <th style="width:52px;">Qty</th>
                        </tr>
                    </thead>
                    <tbody>${sheetsRowsHtml}</tbody>
                </table>
            `;
        }
    }

    const win = window.open('', '_blank', 'width=1050,height=800');
    if (!win) {
        showToast("Popup blocked. Please allow popups to print the report.", "error");
        return;
    }

    win.document.write(`<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>${esc(reportLabel)} — ${esc(scopeTitle)}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 20px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #059669; padding-bottom: 12px; margin-bottom: 14px; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .brand img { height: 38px; }
        .title h1 { margin: 0; font-size: 18px; color: #0f172a; }
        .title p { margin: 2px 0 0; font-size: 12px; color: #475569; }
        .meta { text-align: right; font-size: 11.5px; color: #475569; }
        h2 { font-size: 14px; margin: 16px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #e2e8f0; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 11.5px; }
        th { background: #0f2d4a; color: #fff; padding: 7px 8px; text-align: center; font-weight: 700; border: 1px solid #0f2d4a; }
        td { padding: 6px 8px; border: 1px solid #e2e8f0; text-align: center; vertical-align: top; }
        tr:nth-child(even) td { background: #f8fafc; }
        .tot-row td { background: #ecfdf5 !important; font-weight: 800; border-top: 2px solid #059669; }
        .footer { margin-top: 24px; padding-top: 10px; border-top: 1px solid #cbd5e1; display: flex; justify-content: space-between; font-size: 11px; color: #64748b; }
        @page {
            size: A4 portrait;
            margin: 0;
        }
        @media print {
            body { margin: 0; padding: 10mm 12mm; }
            .no-print { display: none; }
            h2 { page-break-after: avoid; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">
            <img src="assets/img/logo.svg" alt="Discover Pakistan" onerror="this.style.display='none'">
            <div class="title">
                <h1>${esc(scopeTitle)}</h1>
                <p>${esc(scopeSub)}</p>
            </div>
        </div>
        <div class="meta">
            <div><strong>Period:</strong> ${esc(data.start_date)} to ${esc(data.end_date)}</div>
            <div><strong>Generated:</strong> ${new Date().toLocaleString()}</div>
        </div>
    </div>

    ${bodySectionsHtml}

    <div class="footer">
        <span>Discover Pakistan UHD TV — Automated Operations &amp; Performance Matrix</span>
        <span>Verified By: ___________________________</span>
    </div>

    <script>window.onload = function() { setTimeout(function() { window.print(); }, 250); };</script>
</body>
</html>`);
    win.document.close();
}
window.printMatrixReport = printMatrixReport;

function renderDutyStats(summary) {
    if (!summary) return;
    const hoursEl = document.getElementById('stat-total-hours');
    const sheetsEl = document.getElementById('stat-total-sheets');
    const empsEl = document.getElementById('stat-active-emps');

    if (hoursEl) hoursEl.textContent = summary.total_hours + ' hrs';
    if (sheetsEl) sheetsEl.textContent = summary.total_sheets;
    if (empsEl) empsEl.textContent = summary.active_employees;
}

// Export CSV trigger
function exportReportCSV() {
    const deptVal = document.getElementById('matrix-dept-filter')?.value || 'all';
    const empVal = document.getElementById('matrix-emp-filter')?.value || 'all';
    const startDate = document.getElementById('report-start-date')?.value || new Date(Date.now() - 7 * 86400000).toISOString().split('T')[0];
    const endDate = document.getElementById('report-end-date')?.value || new Date().toISOString().split('T')[0];
    window.location.href = `api/reports.php?action=export_csv&department_id=${encodeURIComponent(deptVal)}&employee_id=${encodeURIComponent(empVal)}&start_date=${startDate}&end_date=${endDate}`;
}

// Live Attendance Board & Timesheet Analytics System
let currentAttReportData = null;

function switchAttendanceView(mode, skipLoad = false) {
    const liveSec = document.getElementById('att-view-live-section');
    const repSec = document.getElementById('att-view-report-section');
    const waSec = document.getElementById('att-view-whatsapp-section');
    const zkSec = document.getElementById('att-view-zkteco-section');

    const btnLive = document.getElementById('btn-att-view-live');
    const btnReport = document.getElementById('btn-att-view-report');
    const btnWa = document.getElementById('btn-att-view-whatsapp');
    const btnZk = document.getElementById('btn-att-view-zkteco');

    if (liveSec) liveSec.style.display = (mode === 'live') ? 'block' : 'none';
    if (repSec) repSec.style.display = (mode === 'report') ? 'block' : 'none';
    if (waSec) waSec.style.display = (mode === 'whatsapp') ? 'block' : 'none';
    if (zkSec) zkSec.style.display = (mode === 'zkteco') ? 'block' : 'none';

    [
        { el: btnLive, active: mode === 'live' },
        { el: btnReport, active: mode === 'report' },
        { el: btnWa, active: mode === 'whatsapp' },
        { el: btnZk, active: mode === 'zkteco' }
    ].forEach(b => {
        if (b.el) {
            if (b.active) {
                b.el.className = 'btn btn-primary';
                b.el.style.color = '#ffffff';
                b.el.style.background = 'var(--primary)';
                b.el.style.boxShadow = '0 2px 8px rgba(0, 0, 0, 0.15)';
            } else {
                b.el.className = 'btn btn-outline';
                b.el.style.color = 'var(--text-main)';
                b.el.style.background = 'transparent';
                b.el.style.boxShadow = 'none';
            }
        }
    });

    if (skipLoad) return;

    if (mode === 'live' && typeof loadLiveAttendance === 'function') {
        // Keep cached roster visible instantly; only silently refresh if stale (> 15s) or not yet loaded
        if (!currentLiveAttendanceData || (Date.now() - (_liveAttendanceLastTs || 0)) > 15000) {
            loadLiveAttendance(false);
        }
    } else if (mode === 'report') {
        populateAttendanceReportEmployees();
        loadAttendanceReport();
    } else if (mode === 'whatsapp' && typeof WhatsAppAtt !== 'undefined') {
        WhatsAppAtt.init();
    } else if (mode === 'zkteco' && typeof ZKTecoAtt !== 'undefined') {
        ZKTecoAtt.init();
    }
}

/**
 * Jump directly from Live Shift Roster to an employee's Detailed Attendance Report & Timesheet.
 */
function openEmployeeDetailedAttendance(empId, targetDate = '') {
    if (!empId) return;
    switchAttendanceView('report', true);

    // Align report month with the date currently viewed on the live roster
    const monthInput = document.getElementById('rep-att-month-select');
    if (monthInput && targetDate && /^\d{4}-\d{2}-\d{2}$/.test(targetDate)) {
        monthInput.value = targetDate.slice(0, 7);
    }

    // Clear any custom range so the full monthly timesheet for that employee displays cleanly
    const startInput = document.getElementById('rep-att-start-date');
    const endInput = document.getElementById('rep-att-end-date');
    if (startInput) startInput.value = '';
    if (endInput) endInput.value = '';

    // Ensure department filter doesn't hide the clicked employee
    const deptSelect = document.getElementById('rep-att-dept-select');
    if (deptSelect && !deptSelect.disabled) {
        deptSelect.value = 'all';
    }

    populateAttendanceReportEmployees();
    selectRepAttEmpFromDropdown(empId);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
window.openEmployeeDetailedAttendance = openEmployeeDetailedAttendance;

// Live Attendance Board for Admin & HR (State & Interactive Filter)
let currentLiveAttendanceEmployees = [];
let currentLiveAttendanceFilter = 'all';
let currentLiveAttendanceData = null;

// Filter Live Roster Table on KPI Card Click
function filterLiveRosterCards(filterName) {
    if (currentLiveAttendanceFilter === filterName && filterName !== 'all') {
        currentLiveAttendanceFilter = 'all';
    } else {
        currentLiveAttendanceFilter = filterName;
    }
    renderLiveAttendanceTable();
}

function updateLiveCardActiveStates(activeFilter) {
    const cardMap = {
        'all': 'card-stat-total',
        'working': 'card-stat-working',
        'checked_out': 'card-stat-out',
        'missing_out': 'card-stat-missing',
        'absent': 'card-stat-absent-box',
        'late': 'card-stat-late',
        'checked': 'card-stat-checked',
        'pending': 'card-stat-pending'
    };

    Object.values(cardMap).forEach(cardId => {
        const el = document.getElementById(cardId);
        if (el) el.classList.remove('active-filter');
    });

    const activeId = cardMap[activeFilter];
    if (activeId) {
        const activeEl = document.getElementById(activeId);
        if (activeEl) activeEl.classList.add('active-filter');
    }
}

let currentLiveRosterSort = (typeof localStorage !== 'undefined' && localStorage.getItem('live_att_sort')) || 'active_first';
let selectedLiveRosterIds = new Set();
let lastRenderedLiveRosterEmployees = [];
let _lastLiveRosterSelectionContext = '';

function toggleLiveRowSelect(empId, checked) {
    const id = parseInt(empId, 10);
    if (!id) return;
    if (checked) {
        selectedLiveRosterIds.add(id);
    } else {
        selectedLiveRosterIds.delete(id);
    }
    const row = document.querySelector(`tr[data-live-emp-id="${id}"]`);
    if (row) row.classList.toggle('att-row-selected', !!checked);
    const card = document.querySelector(`.att-mcard[data-live-emp-id="${id}"]`);
    if (card) card.classList.toggle('att-row-selected', !!checked);
    updateLiveBulkBar();
}

function isLiveEmpWorksheetRequired(emp) {
    if (!emp) return false;
    return emp.requires_worksheet != 0 && emp.requires_worksheet !== '0' && emp.sheet_status !== 'not_required';
}

function hasLiveEmpPrintableSheet(emp) {
    if (!isLiveEmpWorksheetRequired(emp)) return false;
    return !!(
        emp.check_in_time ||
        parseInt(emp.total_entries || 0, 10) > 0 ||
        emp.is_hod_checked == 1 ||
        emp.is_hod_checked === '1' ||
        ['working', 'checked_out', 'missing_out'].includes(emp.status)
    );
}

function toggleLiveSelectAll(checked) {
    (lastRenderedLiveRosterEmployees || []).forEach(emp => {
        if (!hasLiveEmpPrintableSheet(emp)) return;
        const id = parseInt(emp.employee_id || emp.id, 10);
        if (!id) return;
        if (checked) {
            selectedLiveRosterIds.add(id);
        } else {
            selectedLiveRosterIds.delete(id);
        }
    });
    document.querySelectorAll('.att-row-item-check:not(:disabled)').forEach(cb => {
        const id = parseInt(cb.dataset.empId, 10);
        const isSel = selectedLiveRosterIds.has(id);
        cb.checked = isSel;
        const row = cb.closest('tr, .att-mcard');
        if (row) row.classList.toggle('att-row-selected', isSel);
    });
    updateLiveBulkBar();
}

function selectLivePresentOnly() {
    selectedLiveRosterIds.clear();
    let count = 0;
    (lastRenderedLiveRosterEmployees || []).forEach(emp => {
        if (!hasLiveEmpPrintableSheet(emp)) return;
        const id = parseInt(emp.employee_id || emp.id, 10);
        if (id) {
            selectedLiveRosterIds.add(id);
            count++;
        }
    });
    document.querySelectorAll('.att-row-item-check:not(:disabled)').forEach(cb => {
        const id = parseInt(cb.dataset.empId, 10);
        const isSel = selectedLiveRosterIds.has(id);
        cb.checked = isSel;
        const row = cb.closest('tr, .att-mcard');
        if (row) row.classList.toggle('att-row-selected', isSel);
    });
    updateLiveBulkBar();
    if (count === 0) {
        showToast('No present worksheet staff found in the current view.', 'info');
    }
}

function clearLiveRosterSelection() {
    selectedLiveRosterIds.clear();
    document.querySelectorAll('.att-row-item-check').forEach(cb => {
        cb.checked = false;
        const row = cb.closest('tr, .att-mcard');
        if (row) row.classList.remove('att-row-selected');
    });
    updateLiveBulkBar();
}

function updateLiveBulkBar() {
    const bar = document.getElementById('live-roster-bulk-bar');
    const countPill = document.getElementById('live-bulk-count-pill');
    const printLbl = document.getElementById('live-bulk-print-label');
    const selectAllCb = document.getElementById('live-att-select-all');

    const visibleIds = (lastRenderedLiveRosterEmployees || [])
        .filter(e => hasLiveEmpPrintableSheet(e))
        .map(e => parseInt(e.employee_id || e.id, 10))
        .filter(Boolean);
    const totalSelected = selectedLiveRosterIds.size;
    const visibleSelectedCount = visibleIds.filter(id => selectedLiveRosterIds.has(id)).length;

    if (selectAllCb) {
        selectAllCb.checked = visibleIds.length > 0 && visibleSelectedCount === visibleIds.length;
        selectAllCb.indeterminate = visibleSelectedCount > 0 && visibleSelectedCount < visibleIds.length;
    }

    if (bar) {
        bar.style.display = totalSelected > 0 ? 'flex' : 'none';
    }
    if (countPill) {
        countPill.textContent = `${totalSelected} selected`;
    }
    if (printLbl) {
        printLbl.textContent = `Print Selected (${totalSelected})`;
    }
}

function printSingleLiveSheet(empId, dateStr) {
    const targetDate = dateStr || document.getElementById('attendance-board-date')?.value || new Date().toISOString().split('T')[0];
    window.open(`print.php?employee_id=${encodeURIComponent(empId)}&date=${encodeURIComponent(targetDate)}`, '_blank');
}

function bulkPrintSelectedSheets() {
    if (selectedLiveRosterIds.size === 0) {
        showToast('Please select at least one employee to print.', 'warning');
        return;
    }
    const targetDate = document.getElementById('attendance-board-date')?.value || new Date().toISOString().split('T')[0];

    // Preserve exact visible sort order, followed by any off-filter selected IDs
    const orderedIds = [];
    const seen = new Set();
    (lastRenderedLiveRosterEmployees || []).forEach(emp => {
        const id = parseInt(emp.employee_id || emp.id, 10);
        if (selectedLiveRosterIds.has(id) && !seen.has(id)) {
            orderedIds.push(id);
            seen.add(id);
        }
    });
    selectedLiveRosterIds.forEach(id => {
        if (!seen.has(id)) orderedIds.push(id);
    });

    // Submit via hidden POST form to _blank so large batches never hit URL length limits
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'print.php';
    form.target = '_blank';
    form.style.display = 'none';

    const idsInput = document.createElement('input');
    idsInput.type = 'hidden';
    idsInput.name = 'employee_ids';
    idsInput.value = orderedIds.join(',');
    form.appendChild(idsInput);

    const dateInput = document.createElement('input');
    dateInput.type = 'hidden';
    dateInput.name = 'date';
    dateInput.value = targetDate;
    form.appendChild(dateInput);

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

function clearLiveRosterSearch() {
    const searchInput = document.getElementById('live-att-search');
    const clearBtn = document.getElementById('live-att-search-clear');
    if (searchInput) {
        searchInput.value = '';
        searchInput.focus();
    }
    if (clearBtn) {
        clearBtn.style.display = 'none';
    }
    renderLiveAttendanceTable();
}

function handleLiveRosterSortChange(val) {
    currentLiveRosterSort = val || 'active_first';
    try { localStorage.setItem('live_att_sort', currentLiveRosterSort); } catch (e) {}
    renderLiveAttendanceTable();
}

function parseAttTimeToSeconds(tStr) {
    if (!tStr) return -1;
    const s = String(tStr).trim();
    const m24 = s.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
    if (m24) {
        return parseInt(m24[1], 10) * 3600 + parseInt(m24[2], 10) * 60 + parseInt(m24[3] || '0', 10);
    }
    const m12 = s.match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
    if (m12) {
        let h = parseInt(m12[1], 10) % 12;
        if (m12[3].toUpperCase() === 'PM') h += 12;
        return h * 3600 + parseInt(m12[2], 10) * 60;
    }
    return -1;
}

function sortLiveRosterList(list, sortMode) {
    if (!Array.isArray(list) || list.length <= 1 || sortMode === 'hierarchy') return list;
    const arr = list.slice();

    const statusRank = (e) => {
        if (e.status === 'working') return 1;
        if (e.status === 'missing_out') return 2;
        if (e.status === 'checked_out') return 3;
        if (e.status === 'not_arrived') return 4;
        if (e.status === 'absent') return 5;
        if (['short_leave', 'half_day', 'on_leave'].includes(e.status)) return 6;
        return 7; // holiday, swapped_off, alt_off
    };

    if (sortMode === 'active_first') {
        arr.sort((a, b) => {
            const ra = statusRank(a);
            const rb = statusRank(b);
            if (ra !== rb) return ra - rb;
            // Inside active/checked-out, show latest check-in first
            const ta = parseAttTimeToSeconds(a.check_in_time);
            const tb = parseAttTimeToSeconds(b.check_in_time);
            if (ta !== tb) return tb - ta;
            return (a.name || '').localeCompare(b.name || '');
        });
    } else if (sortMode === 'latest_in') {
        arr.sort((a, b) => {
            const ta = parseAttTimeToSeconds(a.check_in_time);
            const tb = parseAttTimeToSeconds(b.check_in_time);
            if (ta !== tb) return tb - ta;
            return (a.name || '').localeCompare(b.name || '');
        });
    } else if (sortMode === 'earliest_in') {
        arr.sort((a, b) => {
            const ta = parseAttTimeToSeconds(a.check_in_time);
            const tb = parseAttTimeToSeconds(b.check_in_time);
            const ha = ta >= 0 ? ta : 999999;
            const hb = tb >= 0 ? tb : 999999;
            if (ha !== hb) return ha - hb;
            return (a.name || '').localeCompare(b.name || '');
        });
    } else if (sortMode === 'late_first') {
        arr.sort((a, b) => {
            const la = (a.is_late == 1 && !a.late_excused && a.check_in_time) ? (parseInt(a.late_minutes || 1, 10)) : -1;
            const lb = (b.is_late == 1 && !b.late_excused && b.check_in_time) ? (parseInt(b.late_minutes || 1, 10)) : -1;
            if (la !== lb) return lb - la;
            const ra = statusRank(a);
            const rb = statusRank(b);
            if (ra !== rb) return ra - rb;
            return (a.name || '').localeCompare(b.name || '');
        });
    } else if (sortMode === 'name_asc') {
        arr.sort((a, b) => (a.name || '').localeCompare(b.name || ''));
    }
    return arr;
}

function renderLiveAttendanceTable() {
    const tbody = document.getElementById('live-attendance-tbody');
    if (!tbody || !currentLiveAttendanceData) return;

    const sortSel = document.getElementById('live-att-sort');
    if (sortSel && sortSel.value !== currentLiveRosterSort) {
        sortSel.value = currentLiveRosterSort;
    }

    updateLiveCardActiveStates(currentLiveAttendanceFilter);

    const showHodCheck = (currentLiveAttendanceData.has_hod_check_enabled !== undefined) ? !!currentLiveAttendanceData.has_hod_check_enabled : true;
    const targetDate = document.getElementById('attendance-board-date')?.value || new Date().toISOString().split('T')[0];

    const todayBtn = document.getElementById('btn-live-today');
    if (todayBtn) {
        const localToday = new Date();
        const todayStr = `${localToday.getFullYear()}-${String(localToday.getMonth() + 1).padStart(2, '0')}-${String(localToday.getDate()).padStart(2, '0')}`;
        todayBtn.classList.toggle('is-today', targetDate === todayStr);
    }

    let filteredEmployees = currentLiveAttendanceEmployees || [];
    if (currentLiveAttendanceFilter === 'working') {
        filteredEmployees = filteredEmployees.filter(e => e.status === 'working');
    } else if (currentLiveAttendanceFilter === 'checked_out') {
        filteredEmployees = filteredEmployees.filter(e => e.status === 'checked_out');
    } else if (currentLiveAttendanceFilter === 'missing_out') {
        filteredEmployees = filteredEmployees.filter(e => e.status === 'missing_out');
    } else if (currentLiveAttendanceFilter === 'absent') {
        filteredEmployees = filteredEmployees.filter(e => ['not_arrived', 'absent', 'holiday', 'weekly_off', 'on_leave', 'swapped_off', 'alt_off', 'short_leave', 'half_day'].includes(e.status));
    } else if (currentLiveAttendanceFilter === 'late') {
        filteredEmployees = filteredEmployees.filter(e => (e.is_late == 1 && !e.late_excused && e.check_in_time));
    } else if (currentLiveAttendanceFilter === 'checked') {
        filteredEmployees = filteredEmployees.filter(e => isLiveEmpWorksheetRequired(e) && (e.is_hod_checked == 1 || e.sheet_status === 'checked'));
    } else if (currentLiveAttendanceFilter === 'pending') {
        filteredEmployees = filteredEmployees.filter(e => isLiveEmpWorksheetRequired(e) && (e.sheet_status === 'pending' || (e.status === 'checked_out' && !e.is_hod_checked)));
    }

    // Search Filter by Name, Employee Code, Designation, Department
    const searchInput = document.getElementById('live-att-search');
    const search = (searchInput?.value || '').toLowerCase().trim();
    const clearBtn = document.getElementById('live-att-search-clear');
    if (clearBtn) {
        clearBtn.style.display = search ? 'inline-flex' : 'none';
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        filteredEmployees = filteredEmployees.filter(e => {
            const name = (e.name || '').toLowerCase();
            const desig = (e.designation || '').toLowerCase();
            const dept = (e.department_name || '').toLowerCase();
            const team = (e.team_name || '').toLowerCase();
            const empCode = (e.emp_code || e.employee_code || '').toLowerCase();
            const autoCode = `dp-${String(e.employee_id || e.id).padStart(3, '0')}`.toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            const cleanAutoCode = autoCode.replace(/[^a-z0-9]/g, '');

            return name.includes(search) ||
                desig.includes(search) ||
                dept.includes(search) ||
                team.includes(search) ||
                empCode.includes(search) ||
                autoCode.includes(search) ||
                (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                (cleanSearch && cleanAutoCode.includes(cleanSearch));
        });
    }

    // Apply selected Live Roster sort
    filteredEmployees = sortLiveRosterList(filteredEmployees, currentLiveRosterSort);
    lastRenderedLiveRosterEmployees = filteredEmployees;

    const mobCards = document.getElementById('live-attendance-mobile-cards');
    tbody.innerHTML = '';
    if (mobCards) mobCards.innerHTML = '';
    if (filteredEmployees.length === 0) {
        updateLiveBulkBar();
        const colSpan = showHodCheck ? 8 : 7;
        const filterNames = {
            'all': 'All Staff',
            'working': 'On Duty',
            'checked_out': 'Checked Out',
            'missing_out': 'Missing Checkout',
            'absent': 'Absent / Off',
            'late': 'Late Arrivals',
            'checked': 'Verified',
            'pending': 'Pending Verify'
        };
        const fLabel = filterNames[currentLiveAttendanceFilter] || currentLiveAttendanceFilter;
        const msg = search
            ? `No staff matching "<strong>${escapeHtml(search)}</strong>" found in ${escapeHtml(fLabel)}.`
            : `No staff records found for filter "<strong>${escapeHtml(fLabel)}</strong>"`;
        const resetAction = search ? `clearLiveRosterSearch()` : `filterLiveRosterCards('all')`;
        const resetLabel = search ? `Clear Search` : `Show All Staff`;

        tbody.innerHTML = `<tr><td colspan="${colSpan}" style="text-align: center; color: var(--text-muted); padding: 35px 20px;">
            <div style="font-size: 14px; font-weight: 700; margin-bottom: 6px;">${msg}</div>
            <button type="button" class="btn btn-outline" style="font-size: 11px; padding: 4px 10px; margin-top: 6px;" onclick="${resetAction}">${resetLabel}</button>
        </td></tr>`;
        if (mobCards) {
            mobCards.innerHTML = `<div style="text-align: center; color: var(--text-muted); padding: 28px 14px;">
                <div style="font-size: 13px; font-weight: 700; margin-bottom: 6px;">${msg}</div>
                <button type="button" class="btn btn-outline" style="font-size: 11.5px; padding: 5px 12px; margin-top: 4px;" onclick="${resetAction}">${resetLabel}</button>
            </div>`;
        }
        return;
    }

    const isSuperOrHr = AppState.currentUser && (
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'hr' ||
        (AppState.currentUser.department_name && (
            AppState.currentUser.department_name.toLowerCase().includes('hr') ||
            AppState.currentUser.department_name.toLowerCase().includes('human resource')
        )) ||
        (hasPermission('can_manage_hr') && !['hod', 'deputy_hod'].includes(AppState.currentUser.role))
    );

    const canAdjustShift = isSuperOrHr || (AppState.currentUser && AppState.currentUser.role === 'hod');

    const canInspect = AppState.currentUser && (
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_inspect_sheets') ||
        hasPermission('can_log_mistakes')
    );

    filteredEmployees.forEach(emp => {
        const tr = document.createElement('tr');

        let statusBadge = '';
        const partialPill = emp.partial_leave_type === 'short_leave'
            ? `<span class="badge" style="background: rgba(245, 158, 11, 0.14); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.35); font-size: 9.5px; font-weight: 700; padding: 2px 6px; border-radius: 10px; margin-left: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Approved Short Leave')}">⏱️ Short</span>`
            : (emp.partial_leave_type === 'half_day'
                ? `<span class="badge" style="background: rgba(249, 115, 22, 0.14); color: #ea580c; border: 1px solid rgba(249, 115, 22, 0.35); font-size: 9.5px; font-weight: 700; padding: 2px 6px; border-radius: 10px; margin-left: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Approved Half Day')}">🌓 Half Day</span>`
                : '');

        if (emp.status === 'holiday') {
            statusBadge = `<span class="attendance-status-pill holiday" style="background: rgba(139, 92, 246, 0.14); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.3); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || 'Scheduled Day Off')}">🏖️ Day Off</span>`;
        } else if (emp.status === 'weekly_off') {
            statusBadge = `<span class="attendance-status-pill weekly-off" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.28); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="Scheduled Weekly Off (${escapeHtml(emp.scheduled_weekly_off || 'Roster')})">Weekly Off</span>`;
        } else if (emp.status === 'swapped_off') {
            statusBadge = `<span class="attendance-status-pill" style="background: rgba(139, 92, 246, 0.14); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.35); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Swapped Weekly Off')}">🔄 Swapped Weekly Off</span>`;
        } else if (emp.status === 'alt_off') {
            statusBadge = `<span class="attendance-status-pill" style="background: rgba(234, 179, 8, 0.16); color: #a16207; border: 1px solid rgba(234, 179, 8, 0.4); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Alternate Day Off')}">⭐ Alternate Day Off</span>`;
        } else if (emp.status === 'on_leave') {
            const lvLabel = emp.leave_type ? (emp.leave_type.charAt(0).toUpperCase() + emp.leave_type.slice(1)) : 'Approved';
            statusBadge = `<span class="attendance-status-pill" style="background: rgba(59, 130, 246, 0.14); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.35); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.leave_reason || 'Approved HR Leave')}">🌴 ${escapeHtml(lvLabel)} Leave</span>`;
        } else if (emp.status === 'short_leave') {
            statusBadge = `<span class="attendance-status-pill" style="background: rgba(245, 158, 11, 0.14); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.35); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Short Leave')}">⏱️ Short Leave</span>`;
        } else if (emp.status === 'half_day') {
            statusBadge = `<span class="attendance-status-pill" style="background: rgba(249, 115, 22, 0.14); color: #ea580c; border: 1px solid rgba(249, 115, 22, 0.35); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="${escapeHtml(emp.holiday_reason || emp.leave_reason || 'Half Day Leave')}">🌓 Half Day Leave</span>`;
        } else if (emp.status === 'working') {
            statusBadge = `<span class="attendance-status-pill working" style="white-space: nowrap; font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">🟢 On Duty</span>${partialPill}`;
        } else if (emp.status === 'checked_out') {
            statusBadge = `<span class="attendance-status-pill checked_out" style="white-space: nowrap; font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">🔵 Checked Out</span>${partialPill}`;
        } else if (emp.status === 'missing_out') {
            statusBadge = `<span class="attendance-status-pill missing-out" style="background: rgba(245, 158, 11, 0.15); color: #d97706; border: 1px solid rgba(245, 158, 11, 0.4); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;" title="Employee checked in but forgot to punch/checkout. Click ⏱️ to adjust.">⚠️ Missing Out</span>${partialPill}`;
        } else if (emp.status === 'not_arrived') {
            statusBadge = '<span class="attendance-status-pill not-arrived" style="background: rgba(245, 158, 11, 0.12); color: #d97706; border: 1px solid rgba(245, 158, 11, 0.3); font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;">⏳ Shift Pending</span>';
        } else {
            statusBadge = '<span class="attendance-status-pill absent" style="white-space: nowrap; font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">🔴 Absent</span>';
        }

        let sheetBadge = '';
        const needsWorksheet = isLiveEmpWorksheetRequired(emp);
        const hasSheetActivity = hasLiveEmpPrintableSheet(emp);
        const isHodChecked = (emp.is_hod_checked == 1 || emp.is_hod_checked === '1');

        if (!needsWorksheet) {
            sheetBadge = `<span style="color: var(--text-dim); font-size: 11px; opacity: 0.65; white-space: nowrap;" title="Daily worksheet not required (Roster-only / Management)">—</span>`;
        } else if (!hasSheetActivity) {
            sheetBadge = `<span style="color: var(--text-dim); font-size: 11px; opacity: 0.72; white-space: nowrap;" title="No check-in or worksheet entries recorded for this date">No Sheet</span>`;
        } else if (isHodChecked) {
            sheetBadge = `<span class="badge badge-hod-checked" title="Verified by HOD at ${escapeHtml(emp.hod_checked_at || '')}">✅ Verified</span>`;
        } else if (emp.status === 'missing_out') {
            sheetBadge = `<span class="badge" style="background: rgba(239, 68, 68, 0.1); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.3); font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 12px; display: inline-flex; align-items: center; gap: 3px; white-space: nowrap;" title="Shift unclosed (missing checkout). Requires HOD/Admin review.">⚠️ Unclosed Shift</span>`;
        } else if (emp.status === 'checked_out' || emp.sheet_status === 'pending') {
            sheetBadge = `<span class="badge badge-hod-pending" title="Shift completed and checked out, urgent: not verified yet">⚠️ Pending Verify</span>`;
        } else if (emp.status === 'working' || emp.check_in_time) {
            sheetBadge = `<span style="color: var(--text-muted); font-size: 11px; display: inline-flex; align-items: center; gap: 3px; white-space: nowrap;" title="Working / On Duty">📝 In Progress</span>`;
        } else {
            sheetBadge = `<span style="color: var(--text-muted); font-size: 11px; display: inline-flex; align-items: center; gap: 3px; white-space: nowrap;" title="Entries logged remotely without check-in">📝 Logged</span>`;
        }

        const sheetStatusTd = showHodCheck ? `<td class="att-col-sheet">${sheetBadge}</td>` : '';

        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 30px; height: 30px; font-size: 11px;\\'>${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>';">`
            : `<div class="user-avatar" style="width: 30px; height: 30px; font-size: 11px; flex-shrink: 0;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>`;

        let lateBadge = '';
        if (emp.check_in_time) {
            if (emp.shift_policy === 'flexible') {
                lateBadge = `<span class="att-time-subbadge att-sub-flex" title="Flexible hours policy (exempt from lateness)">Flex</span>`;
            } else if (emp.is_late == 1) {
                if (emp.late_excused == 1) {
                    lateBadge = `<span class="att-time-subbadge att-sub-ok" title="Late excused: ${escapeHtml(emp.late_excused_reason || 'Approved')}">✓ Excused (${emp.late_minutes}m)</span>`;
                } else {
                    lateBadge = `<span class="att-time-subbadge att-sub-late" title="${emp.late_minutes}m late (Shift: ${escapeHtml(emp.effective_shift_timing || emp.shift_timing || 'Standard')})">Late ${emp.late_minutes}m</span>`;
                }
            } else {
                lateBadge = `<span class="att-time-subbadge att-sub-ok" title="On time for shift: ${escapeHtml(emp.effective_shift_timing || emp.shift_timing || 'Standard')}">✓ On Time</span>`;
            }
        }

        let overnightBadge = '';
        if (emp.is_overnight) {
            overnightBadge = `<span class="att-time-subbadge att-sub-overnight" title="Active Overnight Shift started yesterday">Overnight</span>`;
        }

        const canExcuseLate = (isSuperOrHr || (AppState.currentUser && AppState.currentUser.role === 'hod')) && (emp.is_late == 1 && !emp.late_excused && emp.check_in_time);

        let sourcesInBadge = '';
        if (emp.biometric_in_time && emp.biometric_in_time !== emp.check_in_time) {
            sourcesInBadge += `<div style="font-size: 10px; color: #0284c7; font-weight: 600;" title="Biometric Check-In">📟 ${escapeHtml(emp.biometric_in_time)}</div>`;
        }
        if (emp.whatsapp_in_time && emp.whatsapp_in_time !== emp.check_in_time) {
            sourcesInBadge += `<div style="font-size: 10px; color: #16a34a; font-weight: 600;" title="WhatsApp Check-In">💬 ${escapeHtml(emp.whatsapp_in_time)}</div>`;
        }

        let sourcesOutBadge = '';
        if (emp.biometric_out_time && emp.biometric_out_time !== emp.check_out_time) {
            sourcesOutBadge += `<div style="font-size: 10px; color: #0284c7; font-weight: 600;" title="Biometric Check-Out">📟 ${escapeHtml(emp.biometric_out_time)}</div>`;
        }
        if (emp.whatsapp_out_time && emp.whatsapp_out_time !== emp.check_out_time) {
            sourcesOutBadge += `<div style="font-size: 10px; color: #16a34a; font-weight: 600;" title="WhatsApp Check-Out">💬 ${escapeHtml(emp.whatsapp_out_time)}</div>`;
        }

        const isMissingOut = (emp.status === 'missing_out');
        const outDisplay = emp.check_out_time
            ? `<code style="font-size: 12px; font-weight: 700; color: #3b82f6;">${escapeHtml(emp.check_out_time)}</code>`
            : (isMissingOut
                ? `<span style="font-size: 11px; font-weight: 700; color: #d97706;" title="No checkout punch recorded">⚠️ Missing</span>`
                : `<code style="font-size: 12px; font-weight: 700; color: var(--text-dim);">-</code>`);

        const dutyDisplay = (emp.total_duty_hours && emp.total_duty_hours !== '-')
            ? `<strong style="font-size: 13px; color: var(--text-main);">${escapeHtml(emp.total_duty_hours)}</strong>`
            : (isMissingOut
                ? `<span style="font-size: 11px; font-weight: 700; color: #d97706;" title="Employee forgot to checkout. Duty hours not counted.">⚠️ Missing Out</span>`
                : `<strong style="font-size: 13px; color: var(--text-dim);">-</strong>`);

        const nameClickAction = isSuperOrHr
            ? `openEmployeeDetailedAttendance(${emp.employee_id}, '${targetDate}')`
            : ((canInspect && hasSheetActivity) ? `inspectEmployeeWorksheet(${emp.employee_id}, '${targetDate}')` : '');
        const nameClickTitle = isSuperOrHr
            ? `Click to view ${escapeHtml(emp.name)}'s Detailed Attendance & Timesheet`
            : ((canInspect && hasSheetActivity) ? `Click to inspect ${escapeHtml(emp.name)}'s worksheet` : '');

        const empIdNum = parseInt(emp.employee_id || emp.id, 10);
        const isRowSelected = hasSheetActivity && selectedLiveRosterIds.has(empIdNum);
        if (!hasSheetActivity && selectedLiveRosterIds.has(empIdNum)) {
            selectedLiveRosterIds.delete(empIdNum);
        }
        tr.dataset.liveEmpId = empIdNum;
        if (isRowSelected) tr.classList.add('att-row-selected');

        const canPrintDirect = !!(
            (AppState.currentUser && ['super_admin', 'admin', 'hod'].includes((AppState.currentUser.role || '').toLowerCase())) ||
            hasPermission('can_print_unverified_sheets') ||
            isHodChecked
        );

        const actionsBtnsHtml = `
            ${(canInspect && hasSheetActivity) ? `
                <button type="button" class="att-act-btn att-act-inspect" onclick="inspectEmployeeWorksheet(${emp.employee_id}, '${targetDate}')" title="Inspect & Verify Worksheet">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span>Inspect</span>
                </button>
            ` : ''}
            ${(canInspect && hasSheetActivity) ? `
                <button type="button" class="att-act-btn att-act-print" ${canPrintDirect ? `onclick="printSingleLiveSheet(${emp.employee_id}, '${targetDate}')" title="Print Worksheet"` : 'disabled title="Requires HOD Verification before printing"'} aria-label="Print Worksheet">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                </button>
            ` : ''}
            ${canAdjustShift ? `
                <button type="button" class="att-act-btn ${isMissingOut ? 'att-act-fixout' : 'att-act-shift'}" onclick="openAdminShiftModal(${emp.employee_id}, '${targetDate}', '${escapeHtml(emp.name)}', '${escapeHtml(emp.designation || 'Staff')}', '${escapeHtml(emp.department_name || 'Digital')}', '${emp.check_in_time || ''}', '${emp.check_out_time || ''}', ${emp.is_locked ? 1 : 0}, '${escapeHtml(emp.day_type || emp.partial_leave_type || (emp.status === 'swapped_off' ? 'swapped_off' : (emp.status === 'alt_off' ? 'alt_off' : '')))}', '${escapeHtml(emp.holiday_reason || emp.leave_reason || '')}', ${emp.status === 'swapped_off' ? 1 : 0}, '', ${emp.is_late || 0}, ${emp.late_minutes || 0}, ${emp.late_excused || 0}, '${escapeHtml(emp.late_excused_reason || '')}', '${escapeHtml(emp.effective_shift_timing || emp.shift_timing || '')}')" title="${isMissingOut ? 'Missing Checkout — Click to fix departure time or excuse late' : 'Edit Shift Times, Day Status & Late Excuse'}" aria-label="Edit Shift">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    ${isMissingOut ? '<span>Fix Out</span>' : ''}
                </button>
            ` : ''}
        `;

        const outAndDutyTds = (emp.status === 'checked_out' && emp.check_out_time)
            ? `
                <td class="att-col-out">
                    <div class="att-time-stack">
                        <code style="font-size: 12px; font-weight: 700; color: #3b82f6; line-height: 1.2;">${escapeHtml(emp.check_out_time)}</code>
                        ${partialPill ? `<div class="att-time-badges">${partialPill}</div>` : ''}
                        ${sourcesOutBadge}
                    </div>
                </td>
                <td class="att-col-hrs">${dutyDisplay}</td>
            `
            : `
                <td colspan="2" class="att-col-merged">
                    ${statusBadge}
                </td>
            `;

        const rowCheckboxHtml = hasSheetActivity
            ? `<input type="checkbox" class="att-row-check att-row-item-check" data-emp-id="${empIdNum}" ${isRowSelected ? 'checked' : ''} onchange="toggleLiveRowSelect(${empIdNum}, this.checked)" aria-label="Select ${escapeHtml(emp.name)}">`
            : `<input type="checkbox" class="att-row-check att-row-item-check" disabled style="opacity: 0.28; cursor: not-allowed;" title="${needsWorksheet ? 'No worksheet for this date' : 'Daily worksheet not required'}" aria-label="No worksheet">`;

        tr.innerHTML = `
            <td class="att-sel-col">
                ${rowCheckboxHtml}
            </td>
            <td class="att-col-emp">
                <div style="display: flex; align-items: center; gap: 8px; min-width: 0; ${nameClickAction ? 'cursor: pointer;' : ''}" ${nameClickAction ? `onclick="${nameClickAction}"` : ''} title="${nameClickTitle}">
                    ${avatarHtml}
                    <div style="min-width: 0;">
                        <strong style="color: var(--text-main); font-size: 13px; display: block; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}</strong>
                        <div style="font-size: 11px; color: var(--text-dim); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')}</div>
                    </div>
                </div>
            </td>
            <td class="att-col-dept"><span class="user-role-tag att-dept-pill" title="${escapeHtml(emp.department_name || 'Digital')}">${escapeHtml(emp.department_name || 'Digital')}</span></td>
            <td class="att-col-in">
                <div class="att-time-stack">
                    <code style="font-size: 12px; font-weight: 700; color: ${emp.check_in_time ? '#10b981' : 'var(--text-dim)'}; line-height: 1.2;">${escapeHtml(emp.check_in_time || '-')}</code>
                    ${(lateBadge || overnightBadge) ? `<div class="att-time-badges">${lateBadge}${overnightBadge}</div>` : ''}
                    ${sourcesInBadge}
                </div>
            </td>
            ${outAndDutyTds}
            ${sheetStatusTd}
            <td class="att-col-act">
                <div style="display: flex; align-items: center; justify-content: flex-end; gap: 5px;">
                    ${actionsBtnsHtml}
                </div>
            </td>
        `;
        tbody.appendChild(tr);

        // Native Mobile Staff Attendance Card
        if (mobCards) {
            const mSub = [emp.designation || 'Staff', emp.department_name || ''].filter(Boolean).join(' · ');
            const card = document.createElement('div');
            card.className = 'att-mcard' + (isRowSelected ? ' att-row-selected' : '');
            card.dataset.liveEmpId = empIdNum;
            card.innerHTML = `
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                    <div style="display: flex; align-items: center; gap: 9px; min-width: 0; flex: 1;">
                        ${hasSheetActivity ? rowCheckboxHtml : ''}
                        <div style="display: flex; align-items: center; gap: 9px; min-width: 0; flex: 1; ${nameClickAction ? 'cursor: pointer;' : ''}" ${nameClickAction ? `onclick="${nameClickAction}"` : ''}>
                            ${avatarHtml}
                            <div style="min-width: 0; flex: 1;">
                                <div style="font-weight: 800; font-size: 13.5px; color: var(--text-main); line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}</div>
                                <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(mSub)}</div>
                            </div>
                        </div>
                    </div>
                    <div style="flex-shrink: 0;">${statusBadge}</div>
                </div>
                <div class="att-mcard-times">
                    <div class="att-mcard-tcol">
                        <div class="att-mcard-tlbl">Check In</div>
                        <div class="att-mcard-tval" style="color: ${emp.check_in_time ? '#059669' : 'var(--text-dim)'}; font-family: 'JetBrains Mono', monospace;">${escapeHtml(emp.check_in_time || '—')}</div>
                    </div>
                    <div class="att-mcard-tcol">
                        <div class="att-mcard-tlbl">Check Out</div>
                        <div class="att-mcard-tval" style="font-family: 'JetBrains Mono', monospace;">${outDisplay}</div>
                    </div>
                    <div class="att-mcard-tcol">
                        <div class="att-mcard-tlbl">Hours</div>
                        <div class="att-mcard-tval">${dutyDisplay}</div>
                    </div>
                </div>
                ${(lateBadge || overnightBadge) ? `<div style="margin-top: 6px; display: flex; align-items: center; gap: 4px; flex-wrap: wrap;">${lateBadge}${overnightBadge}</div>` : ''}
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border-color);">
                    <div>${showHodCheck ? sheetBadge : ''}</div>
                    <div style="display: inline-flex; align-items: center; gap: 5px; flex-wrap: wrap;">${actionsBtnsHtml}</div>
                </div>
            `;
            mobCards.appendChild(card);
        }
    });

    updateLiveBulkBar();
}

async function refreshLiveAttendance() {
    const btn = document.getElementById('btn-refresh-live-roster');
    const syncSvg = '<svg class="att-sync-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>';
    if (btn) {
        btn.disabled = true;
        btn.classList.add('is-syncing');
        btn.innerHTML = `${syncSvg}<span class="att-refresh-txt">Syncing...</span>`;
    }
    try {
        await loadLiveAttendance(true);
        showToast('Live roster refreshed & synced with latest biometric punches!', 'success');
    } catch (e) {
        showToast('Error syncing roster: ' + e.message, 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.classList.remove('is-syncing');
            btn.innerHTML = `${syncSvg}<span class="att-refresh-txt">Refresh Roster</span>`;
        }
    }
}

let _liveRosterPoller = null;
function startLiveRosterPoller() {
    if (_liveRosterPoller) clearInterval(_liveRosterPoller);
    _liveRosterPoller = setInterval(async () => {
        const liveSec = document.getElementById('att-view-live-section');
        const isLiveVisible = !liveSec || liveSec.style.display !== 'none';
        const isTabActive = document.getElementById('tab-attendance')?.classList.contains('active') || window.location.pathname.includes('attendance.php');
        
        if (isLiveVisible && isTabActive && !document.hidden) {
            try {
                // Background sync ping (non-blocking)
                fetch('api/zkteco_manage.php?action=trigger_auto_sync').catch(() => {});
            } catch (e) {}
            await loadLiveAttendance(false);
        }
    }, 15000); // Live real-time refresh every 15 seconds
}

let _liveAttendanceUrlParamsApplied = false;
let _liveAttendanceInFlightKey = null;
let _liveAttendanceLastKey = null;
let _liveAttendanceLastTs = 0;

async function loadLiveAttendance(forceSync = false) {
    const tbody = document.getElementById('live-attendance-tbody');
    if (!tbody) return;

    // Apply deep-link URL query filters once on initial page load (e.g. ?filter=late or ?dept_id=2)
    if (!_liveAttendanceUrlParamsApplied) {
        _liveAttendanceUrlParamsApplied = true;
        try {
            const params = new URLSearchParams(window.location.search);
            const urlFilter = params.get('filter');
            const urlDeptId = params.get('dept_id') || params.get('department_id');
            if (urlFilter && ['all', 'working', 'checked_out', 'missing_out', 'absent', 'late', 'checked', 'pending'].includes(urlFilter)) {
                currentLiveAttendanceFilter = urlFilter;
            }
            if (urlDeptId) {
                const deptEl = document.getElementById('live-att-dept-filter');
                if (deptEl && !deptEl.disabled && Array.from(deptEl.options).some(o => o.value == urlDeptId)) {
                    deptEl.value = urlDeptId;
                }
            }
        } catch (e) {}
    }

    const targetDate = document.getElementById('attendance-board-date')?.value || new Date().toISOString().split('T')[0];
    const deptFilter = document.getElementById('live-att-dept-filter')?.value || 'all';
    const reqKey = `${targetDate}|${deptFilter}`;

    // Clear selected rows only when switching date or department (keep selection across poller/verify refresh)
    if (_lastLiveRosterSelectionContext && _lastLiveRosterSelectionContext !== reqKey) {
        selectedLiveRosterIds.clear();
    }
    _lastLiveRosterSelectionContext = reqKey;

    // Deduplicate overlapping initial calls (DOMContentLoaded + navigateToTab)
    if (!forceSync) {
        if (_liveAttendanceInFlightKey === reqKey) return;
        if (_liveAttendanceLastKey === reqKey && (Date.now() - _liveAttendanceLastTs) < 1200 && currentLiveAttendanceData) return;
    }
    _liveAttendanceInFlightKey = reqKey;

    let url = `api/attendance.php?action=live_board&date=${targetDate}`;
    if (deptFilter !== 'all') {
        url += `&department_id=${encodeURIComponent(deptFilter)}`;
    }
    if (forceSync) {
        url += `&sync=1&force=1`;
    }

    const liveSection = document.getElementById('att-view-live-section');
    const liveAnimTarget = document.querySelector('#att-view-live-section .att-live-desktop-table')?.offsetParent
        ? document.querySelector('#att-view-live-section .att-live-desktop-table')
        : document.getElementById('live-attendance-mobile-cards');
    const isDateChange = _liveAttendanceLastKey && _liveAttendanceLastKey.split('|')[0] !== targetDate;
    if (isDateChange && typeof triggerDateTransition === 'function' && liveAnimTarget && !liveAnimTarget.classList.contains('dp-date-loading')) {
        const prevDt = _liveAttendanceLastKey.split('|')[0];
        const dir = targetDate < prevDt ? -1 : 1;
        triggerDateTransition(liveAnimTarget, document.querySelector('#att-view-live-section .att-date-stepper'), dir);
    }
    try {
        const res = await fetch(url);
        const data = await res.json();

        if (!data.success) return;

        _liveAttendanceLastKey = reqKey;
        _liveAttendanceLastTs = Date.now();
        currentLiveAttendanceData = data;
        currentLiveAttendanceEmployees = data.employees || [];

        // Render stats badges
        const totalEl = document.getElementById('att-stat-total');
        const workingEl = document.getElementById('att-stat-working');
        const outEl = document.getElementById('att-stat-out');
        const missingEl = document.getElementById('att-stat-missing');
        const absentEl = document.getElementById('att-stat-absent');
        const lateEl = document.getElementById('att-stat-late');
        const checkedEl = document.getElementById('att-stat-checked') || document.getElementById('att-stat-verified');
        const pendingEl = document.getElementById('att-stat-pending');

        if (totalEl) totalEl.textContent = data.stats.total_employees;
        if (workingEl) workingEl.textContent = data.stats.checked_in;
        if (outEl) outEl.textContent = data.stats.checked_out;
        if (missingEl) missingEl.textContent = data.stats.missing_out || 0;
        if (absentEl) absentEl.textContent = (data.stats.not_arrived || 0) + (data.stats.day_off || 0);
        if (lateEl) lateEl.textContent = data.stats.late_count || 0;
        if (checkedEl) checkedEl.textContent = data.stats.sheets_checked ?? (data.stats.sheets_verified || 0);
        if (pendingEl) pendingEl.textContent = data.stats.sheets_pending || 0;

        const cardMissing = document.getElementById('card-stat-missing');
        if (cardMissing) {
            const mCount = Number(data.stats.missing_out || 0);
            if (mCount > 0) {
                cardMissing.style.borderColor = 'rgba(245, 158, 11, 0.6)';
                cardMissing.style.background = 'rgba(245, 158, 11, 0.08)';
            } else {
                cardMissing.style.borderColor = 'var(--border-color)';
                cardMissing.style.background = 'var(--bg-card-elevated)';
            }
        }

        const dashTeam = document.getElementById('dash-stat-team');
        if (dashTeam) dashTeam.textContent = `${data.stats.total_employees} Employees`;
        const dashWorking = document.getElementById('dash-stat-working');
        if (dashWorking) dashWorking.textContent = `${data.stats.checked_in} Working`;

        const showHodCheck = (data.has_hod_check_enabled !== undefined) ? !!data.has_hod_check_enabled : true;

        const cardChecked = document.getElementById('card-stat-checked');
        const cardPending = document.getElementById('card-stat-pending');
        const thSheetStatus = document.getElementById('th-live-sheet-status');

        if (cardChecked) cardChecked.style.display = showHodCheck ? 'flex' : 'none';
        if (cardPending) cardPending.style.display = showHodCheck ? 'flex' : 'none';
        if (thSheetStatus) thSheetStatus.style.display = showHodCheck ? '' : 'none';

        renderLiveAttendanceTable();

    } catch (err) {
        console.error("Error loading live attendance:", err);
    } finally {
        if (_liveAttendanceInFlightKey === reqKey) {
            _liveAttendanceInFlightKey = null;
        }
        if (liveSection) liveSection.classList.remove('att-initial-loading');
        if (typeof finishDateTransition === 'function') {
            finishDateTransition(document.querySelector('#att-view-live-section .att-live-desktop-table'));
            finishDateTransition(document.getElementById('live-attendance-mobile-cards'));
        }
    }
}

// Populate Departments Dropdown dynamically from AppState or API
async function populateAttendanceDepartments() {
    const liveDept = document.getElementById('live-att-dept-filter');
    const repDept = document.getElementById('rep-att-dept-select');
    if (!liveDept && !repDept) return;

    let depts = (typeof AppState !== 'undefined' && AppState.departments) ? AppState.departments : [];
    if (!depts || depts.length === 0) {
        try {
            const res = await fetch('api/employees.php?action=list');
            const data = await res.json();
            if (data.departments && data.departments.length > 0) {
                depts = data.departments;
                if (typeof AppState !== 'undefined') AppState.departments = depts;
            }
        } catch (e) { }
    }

    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const isGlobalAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');

    if (depts && depts.length > 0) {
        [liveDept, repDept].forEach(sel => {
            if (!sel) return;
            let opts = '';
            if (isGlobalAdmin) {
                opts += '<option value="all">All Departments</option>';
            }
            depts.forEach(d => {
                opts += `<option value="${d.id}">${escapeHtml(d.name)}</option>`;
            });
            sel.innerHTML = opts;
            if (isHod || !isGlobalAdmin) {
                sel.value = depts[0].id;
                if (depts.length <= 1) {
                    sel.disabled = true;
                    sel.style.opacity = '0.85';
                    sel.title = 'Restricted to your department';
                }
            } else {
                const cur = sel.value || 'all';
                if (cur && Array.from(sel.options).some(o => o.value === cur)) {
                    sel.value = cur;
                }
            }
        });
    }
}

// Populate & Render Searchable Employee Dropdown for Attendance Report
function populateAttendanceReportEmployees() {
    populateAttendanceDepartments();
    const select = document.getElementById('rep-att-emp-select');
    if (!select) return;

    const currentVal = select.value || 'all';
    select.innerHTML = '<option value="all">👥 All Employees Summary</option>';

    const allKnown = (AppState.employees && AppState.employees.length > 0)
        ? AppState.employees
        : ((currentAttReportData && currentAttReportData.report_data) ? currentAttReportData.report_data.map(r => r.employee) : []);

    if (allKnown && allKnown.length > 0) {
        allKnown.forEach(emp => {
            if (!emp) return;
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = `${emp.name} (${emp.designation || 'Staff'} • ${emp.department_name || 'Digital'})`;
            select.appendChild(opt);
        });
    }

    if (currentVal && Array.from(select.options).some(o => o.value == currentVal)) {
        select.value = currentVal;
    }

    renderRepAttEmpDropdownList(allKnown || []);
}

function renderRepAttEmpDropdownList(list) {
    const container = document.getElementById('rep-att-emp-dropdown-list');
    if (!container) return;

    const currentVal = document.getElementById('rep-att-emp-select')?.value || 'all';
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';

    let html = `
        <div class="dropdown-emp-item ${currentVal === 'all' ? 'active' : ''}" onclick="selectRepAttEmpFromDropdown('all')" style="padding: 8px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; transition: all 0.15s; background: ${currentVal === 'all' ? 'rgba(0, 179, 0, 0.1)' : 'transparent'};">
            <div style="width: 28px; height: 28px; border-radius: 50%; background: var(--bg-card); border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0;">👥</div>
            <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 700; font-size: 12.5px; color: ${currentVal === 'all' ? 'var(--primary)' : 'var(--text-main)'};">All Employees Summary</div>
                <div style="font-size: 10.5px; color: var(--text-muted);">${isHod ? 'Department staff attendance overview' : 'Company-wide attendance overview'}</div>
            </div>
            ${currentVal === 'all' ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
        </div>
    `;

    if (list && list.length > 0) {
        list.forEach(emp => {
            const isSelected = currentVal == emp.id;
            const avatarHtml = emp.avatar
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 28px; height: 28px; font-size: 11px;\\'>${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>';">`
                : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 11px; flex-shrink: 0;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>`;

            html += `
                <div class="dropdown-emp-item ${isSelected ? 'active' : ''}" onclick="selectRepAttEmpFromDropdown(${emp.id})" style="padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; transition: all 0.15s; background: ${isSelected ? 'rgba(0, 179, 0, 0.1)' : 'transparent'};">
                    ${avatarHtml}
                    <div style="flex: 1; min-width: 0;">
                        <div style="font-weight: 700; font-size: 12.5px; color: ${isSelected ? 'var(--primary)' : 'var(--text-main)'}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: flex; align-items: center;">
                            <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(emp.name)}</span>
                            <span style="font-family: monospace; font-size: 10px; font-weight: 700; color: #0284c7; background: rgba(2, 132, 199, 0.1); padding: 1px 4px; border-radius: 3px; margin-left: 5px;">${escapeHtml(emp.emp_code || `DP-${String(emp.id).padStart(3, '0')}`)}</span>
                        </div>
                        <div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'Digital')}</div>
                    </div>
                    ${isSelected ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
                </div>
            `;
        });
    } else {
        html += '<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 11.5px;">No matching employees found</div>';
    }

    container.innerHTML = html;
}

function openRepAttEmpDropdown() {
    const menu = document.getElementById('rep-att-emp-dropdown-menu');
    const input = document.getElementById('rep-att-search-input');
    if (!menu) return;
    menu.style.display = 'block';
    const currentEmpVal = document.getElementById('rep-att-emp-select')?.value || 'all';
    // If an employee is already selected, select the text so typing immediately searches, and show full list
    if (currentEmpVal !== 'all') {
        if (input) input.select();
        filterRepAttEmpDropdown('');
    } else {
        filterRepAttEmpDropdown(input?.value || '');
    }
}

function handleRepAttSearchInput(query) {
    const clearBtn = document.getElementById('rep-att-search-clear');
    if (clearBtn) {
        clearBtn.style.display = (query && query.trim()) ? 'inline-flex' : 'none';
    }
    const menu = document.getElementById('rep-att-emp-dropdown-menu');
    if (menu) menu.style.display = 'block';

    filterRepAttEmpDropdown(query);

    // Live-filter the All Employees Summary matrix just like Live Shift Roster
    const currentEmpVal = document.getElementById('rep-att-emp-select')?.value || 'all';
    if (currentEmpVal === 'all' && currentAttReportData) {
        renderMultiEmployeeAttendanceMatrix(currentAttReportData);
    }
}

function clearRepAttSearch() {
    const input = document.getElementById('rep-att-search-input');
    const clearBtn = document.getElementById('rep-att-search-clear');
    const menu = document.getElementById('rep-att-emp-dropdown-menu');
    if (input) {
        input.value = '';
        input.focus();
    }
    if (clearBtn) clearBtn.style.display = 'none';
    if (menu) menu.style.display = 'none';

    const currentEmpVal = document.getElementById('rep-att-emp-select')?.value || 'all';
    if (currentEmpVal !== 'all') {
        selectRepAttEmpFromDropdown('all');
    } else if (currentAttReportData) {
        renderMultiEmployeeAttendanceMatrix(currentAttReportData);
    }
}

function toggleRepAttEmpDropdown() {
    const menu = document.getElementById('rep-att-emp-dropdown-menu');
    if (!menu) return;
    if (menu.style.display === 'block') {
        menu.style.display = 'none';
    } else {
        openRepAttEmpDropdown();
    }
}

function filterRepAttEmpDropdown(query) {
    const q = (query || '').toLowerCase().trim();
    if (!q) {
        renderRepAttEmpDropdownList(AppState.employees || []);
        return;
    }

    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const filtered = (AppState.employees || []).filter(e => {
        const name = (e.name || '').toLowerCase();
        const desig = (e.designation || '').toLowerCase();
        const dept = (e.department_name || '').toLowerCase();
        const email = (e.email || '').toLowerCase();
        const code = (e.emp_code || e.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(e.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return name.includes(q) || desig.includes(q) || dept.includes(q) || email.includes(q) ||
            code.includes(q) || autoCode.includes(q) ||
            (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ));
    });
    renderRepAttEmpDropdownList(filtered);
}

function selectRepAttEmpFromDropdown(empId) {
    const menu = document.getElementById('rep-att-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const select = document.getElementById('rep-att-emp-select');
    if (select) {
        if (empId !== 'all') {
            let opt = Array.from(select.options).find(o => o.value == empId);
            if (!opt) {
                opt = document.createElement('option');
                opt.value = empId;
                opt.textContent = `Employee #${empId}`;
                select.appendChild(opt);
            }
            select.value = empId;
        } else {
            select.value = 'all';
        }
    }

    const allKnown = [
        ...(AppState.employees || []),
        ...((currentAttReportData && currentAttReportData.report_data) ? currentAttReportData.report_data.map(r => r.employee) : [])
    ];
    const currentSelectedEmp = allKnown.find(e => e && e.id == empId);

    // Sync unified search input & clear button (matching Live Shift Roster style)
    const searchInput = document.getElementById('rep-att-search-input');
    const clearBtn = document.getElementById('rep-att-search-clear');
    if (searchInput) {
        if (empId === 'all') {
            searchInput.value = '';
            if (clearBtn) clearBtn.style.display = 'none';
        } else if (currentSelectedEmp) {
            searchInput.value = currentSelectedEmp.name;
            if (clearBtn) clearBtn.style.display = 'inline-block';
            const opt = select?.querySelector(`option[value="${empId}"]`);
            if (opt) opt.textContent = `${currentSelectedEmp.name} (${currentSelectedEmp.designation || 'Staff'})`;
        } else {
            searchInput.value = `Employee #${empId}`;
            if (clearBtn) clearBtn.style.display = 'inline-block';
        }
    }

    renderRepAttEmpDropdownList(AppState.employees || []);
    loadAttendanceReport(empId);
}

const _attReportCache = new Map();
let _attReportAbortCtrl = null;
let _attReportLastMode = null;

function buildAttReportSkeletonHtml(isSingleEmployee = false) {
    if (isSingleEmployee) {
        const rows = Array.from({ length: 8 }, (_, i) => `
            <tr class="ws-skel-row">
                <td><div class="ws-skel-bar" style="width: ${72 + (i % 3) * 8}%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 64%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 58%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 58%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 54%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 68%;"></div></td>
                <td><div class="ws-skel-bar" style="width: 80%;"></div></td>
            </tr>
        `).join('');
        return `
            <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow-sm);">
                <div style="padding: 14px 18px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                        <div class="ws-skel-bar" style="width: 38px; height: 38px; border-radius: 50%; flex-shrink: 0;"></div>
                        <div style="flex: 1; max-width: 240px;">
                            <div class="ws-skel-bar" style="width: 72%; height: 14px; margin-bottom: 6px;"></div>
                            <div class="ws-skel-bar" style="width: 48%; height: 11px;"></div>
                        </div>
                    </div>
                    <div class="ws-skel-bar" style="width: 110px; height: 30px; border-radius: 8px;"></div>
                </div>
                <div class="table-responsive">
                    <table class="interactive-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Check In</th>
                                <th>Check Out</th>
                                <th>Duty Hours</th>
                                <th>Shift</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        `;
    }

    const widths = [88, 76, 92, 82, 70, 90, 78, 84];
    const rows = widths.map((w) => `
        <tr class="ws-skel-row">
            <td>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div class="ws-skel-bar" style="width: 34px; height: 34px; border-radius: 50%; flex-shrink: 0;"></div>
                    <div style="flex: 1; min-width: 110px;">
                        <div class="ws-skel-bar" style="width: ${w}%; height: 13px; margin-bottom: 5px;"></div>
                        <div class="ws-skel-bar" style="width: ${Math.max(45, w - 28)}%; height: 10px;"></div>
                    </div>
                </div>
            </td>
            <td><div class="ws-skel-bar" style="width: 96px; height: 20px; border-radius: 999px;"></div></td>
            <td><div class="ws-skel-bar" style="width: 26px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 22px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 22px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 22px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 22px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 38px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 64px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 48px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 48px; height: 14px; margin: 0 auto;"></div></td>
            <td><div class="ws-skel-bar" style="width: 58px; height: 26px; border-radius: 999px; margin-left: auto;"></div></td>
        </tr>
    `).join('');

    return `
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow-sm);">
            <div style="padding: 13px 18px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                <div class="ws-skel-bar" style="width: 210px; height: 16px;"></div>
                <div class="ws-skel-bar" style="width: 250px; height: 12px;"></div>
            </div>
            <div class="table-responsive att-rep-desktop-table">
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
                    <tbody>${rows}</tbody>
                </table>
            </div>
            <div class="att-live-mobile-cards" style="padding: 10px;">
                <div class="att-mcard"><div class="ws-skel-bar" style="width: 60%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
                <div class="att-mcard"><div class="ws-skel-bar" style="width: 55%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
                <div class="att-mcard"><div class="ws-skel-bar" style="width: 68%; margin-bottom: 8px;"></div><div class="ws-skel-bar" style="height: 36px;"></div></div>
            </div>
        </div>
    `;
}

// Generate Detailed Attendance Timesheet & Reports
async function loadAttendanceReport(targetEmpId = null, forceRefresh = false) {
    const container = document.getElementById('rep-att-table-container');
    const kpisGrid = document.getElementById('rep-att-kpis-grid');
    if (!container) return;

    let empSelect = targetEmpId !== null ? targetEmpId : (document.getElementById('rep-att-emp-select')?.value || 'all');
    if (!empSelect || empSelect === '') empSelect = 'all';

    const deptSelect = document.getElementById('rep-att-dept-select')?.value || 'all';
    const monthSelect = document.getElementById('rep-att-month-select')?.value || new Date().toISOString().slice(0, 7);
    const startDate = document.getElementById('rep-att-start-date')?.value || '';
    const endDate = document.getElementById('rep-att-end-date')?.value || '';
    const standardHours = document.getElementById('rep-att-standard-hours')?.value || 'auto';
    const isSingle = (empSelect !== 'all');
    const viewMode = isSingle ? 'single' : 'all';

    const clearDatesBtn = document.getElementById('rep-att-clear-dates-btn');
    if (clearDatesBtn) {
        clearDatesBtn.style.display = (startDate || endDate) ? 'inline-flex' : 'none';
    }

    let url = `api/attendance.php?action=attendance_report&month=${encodeURIComponent(monthSelect)}&standard_hours=${encodeURIComponent(standardHours)}`;
    if (startDate) url += `&start_date=${encodeURIComponent(startDate)}`;
    if (endDate) url += `&end_date=${encodeURIComponent(endDate)}`;
    if (isSingle) {
        url += `&employee_id=${encodeURIComponent(empSelect)}`;
    } else if (deptSelect !== 'all') {
        url += `&department_id=${encodeURIComponent(deptSelect)}`;
    }

    const renderData = (data) => {
        currentAttReportData = data;
        _attReportLastMode = viewMode;

        const indicator = document.getElementById('rep-att-filter-indicator');
        if (indicator && data.start_date && data.end_date) {
            const daysCount = data.period_dates ? data.period_dates.length : '';
            indicator.innerHTML = `<span>🗓️ <strong>${escapeHtml(data.start_date)}</strong> to <strong>${escapeHtml(data.end_date)}</strong></span> <span style="background: var(--bg-card); border: 1px solid var(--border-color); padding: 1px 6px; border-radius: 10px; font-size: 10px; font-weight: 800; color: var(--primary);">${daysCount} Days</span>`;
        }

        if (isSingle) {
            if (data.report_data && data.report_data.length > 0) {
                renderSingleEmployeeTimesheet(data.report_data[0], data);
            } else {
                if (kpisGrid) { kpisGrid.innerHTML = ''; kpisGrid.style.display = 'none'; }
                container.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: var(--text-muted); background: var(--bg-card); border-radius: var(--radius-lg); border: 1px solid var(--border-color); margin-top: 10px;">
                        <p style="font-size: 14px; margin-bottom: 12px; font-weight: 600;">No attendance records found for this employee in the selected month.</p>
                        <button type="button" class="btn btn-outline" onclick="resetToAllStaffReport()">← Back to All Staff</button>
                    </div>
                `;
            }
        } else {
            if (kpisGrid) { kpisGrid.innerHTML = ''; kpisGrid.style.display = 'none'; }
            renderMultiEmployeeAttendanceMatrix(data);
        }
    };

    // Instant render from 45s cache if available (0ms tab switch / Back to All Staff)
    const cached = !forceRefresh ? _attReportCache.get(url) : null;
    if (cached && (Date.now() - cached.ts) < 45000) {
        renderData(cached.data);
        if (typeof finishDateTransition === 'function') finishDateTransition(container);
        // Fresh enough (< 15s) — no network fetch needed
        if ((Date.now() - cached.ts) < 15000) return;
    } else {
        // Keep existing table visible with top shimmer bar when stepping months in same view mode;
        // otherwise render structured skeleton matching the target layout
        const hasRenderedTable = container.querySelector('table.interactive-table') && !container.querySelector('.ws-skel-row');
        if (hasRenderedTable && _attReportLastMode === viewMode) {
            container.classList.add('dp-date-loading');
        } else {
            if (kpisGrid) {
                kpisGrid.innerHTML = '';
                kpisGrid.style.display = 'none';
            }
            container.innerHTML = buildAttReportSkeletonHtml(isSingle);
        }
    }

    // Cancel any previous in-flight report request on rapid month/employee changes
    if (_attReportAbortCtrl) {
        try { _attReportAbortCtrl.abort(); } catch (e) {}
    }
    const ctrl = new AbortController();
    _attReportAbortCtrl = ctrl;

    try {
        const res = await fetch(url, { signal: ctrl.signal });
        const text = await res.text();
        if (ctrl.signal.aborted) return;

        let data;
        try {
            data = JSON.parse(text);
        } catch (parseErr) {
            console.error("Server output:", text);
            container.innerHTML = `<div style="text-align: center; padding: 30px; color: #ef4444;">Server error: ${escapeHtml(text.slice(0, 200))}</div>`;
            return;
        }

        if (!data.success) {
            container.innerHTML = `<div style="text-align: center; padding: 30px; color: #ef4444;">${escapeHtml(data.message || 'Failed to load report.')}</div>`;
            return;
        }

        _attReportCache.set(url, { ts: Date.now(), data });
        if (_attReportCache.size > 16) {
            const oldestKey = _attReportCache.keys().next().value;
            _attReportCache.delete(oldestKey);
        }

        renderData(data);
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        console.error("Error generating attendance report:", err);
        container.innerHTML = `<div style="text-align: center; padding: 30px; color: #ef4444;">Error generating attendance report: ${escapeHtml(err.message || 'Network error')}</div>`;
    } finally {
        if (_attReportAbortCtrl === ctrl) {
            _attReportAbortCtrl = null;
        }
        if (typeof finishDateTransition === 'function') {
            finishDateTransition(container);
        } else {
            container.classList.remove('dp-date-loading');
        }
    }
}

// Handler when Month Selector changes
function handleRepAttMonthChange() {
    const startInput = document.getElementById('rep-att-start-date');
    const endInput = document.getElementById('rep-att-end-date');
    const clearBtn = document.getElementById('rep-att-clear-dates-btn');
    if (startInput) startInput.value = '';
    if (endInput) {
        endInput.value = '';
        endInput.removeAttribute('min');
    }
    if (clearBtn) clearBtn.style.display = 'none';
    const repContainer = document.getElementById('rep-att-table-container');
    if (typeof triggerDateTransition === 'function' && repContainer && !repContainer.classList.contains('dp-date-loading')) {
        triggerDateTransition(repContainer, document.querySelector('#att-view-report-section .att-date-stepper'), 0);
    }
    loadAttendanceReport();
}

// Step Month Forward or Backward
function stepRepAttMonth(delta) {
    const monthInput = document.getElementById('rep-att-month-select');
    if (!monthInput) return;
    let currVal = monthInput.value || new Date().toISOString().slice(0, 7);
    const parts = currVal.split('-');
    let y = parseInt(parts[0], 10);
    let m = parseInt(parts[1], 10) - 1; // 0-based

    m += delta;
    const d = new Date(y, m, 1);
    const newMonthStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    monthInput.value = newMonthStr;
    if (typeof triggerDateTransition === 'function') {
        triggerDateTransition(
            document.getElementById('rep-att-table-container'),
            document.querySelector('#att-view-report-section .att-date-stepper'),
            delta
        );
    }
    handleRepAttMonthChange();
}

// Jump to Current Month
function jumpRepAttMonthCurrent() {
    const monthInput = document.getElementById('rep-att-month-select');
    if (!monthInput) return;
    monthInput.value = new Date().toISOString().slice(0, 7);
    handleRepAttMonthChange();
}

// Custom Date Range Input Change Handler
function handleRepAttCustomDateChange() {
    const startInput = document.getElementById('rep-att-start-date');
    const endInput = document.getElementById('rep-att-end-date');
    const clearBtn = document.getElementById('rep-att-clear-dates-btn');
    const monthInput = document.getElementById('rep-att-month-select');

    const sVal = startInput?.value || '';
    const eVal = endInput?.value || '';

    if (clearBtn) {
        clearBtn.style.display = (sVal || eVal) ? 'inline-flex' : 'none';
    }

    if (sVal) {
        if (monthInput) monthInput.value = sVal.slice(0, 7);
        if (endInput) endInput.min = sVal;
    }

    // If both dates are selected or cleared, reload automatically
    if ((sVal && eVal) || (!sVal && !eVal)) {
        loadAttendanceReport();
    }
}

// Set Quick Date Range Presets
function setRepAttDatePreset(preset) {
    const monthInput = document.getElementById('rep-att-month-select');
    const startInput = document.getElementById('rep-att-start-date');
    const endInput = document.getElementById('rep-att-end-date');
    const clearBtn = document.getElementById('rep-att-clear-dates-btn');

    const monthStr = monthInput?.value || new Date().toISOString().slice(0, 7);
    const parts = monthStr.split('-');
    const y = parseInt(parts[0], 10);
    const m = parseInt(parts[1], 10); // 1-based
    const lastDay = new Date(y, m, 0).getDate();

    if (preset === 'first_half') {
        if (startInput) startInput.value = `${monthStr}-01`;
        if (endInput) endInput.value = `${monthStr}-15`;
    } else if (preset === 'second_half') {
        if (startInput) startInput.value = `${monthStr}-16`;
        if (endInput) endInput.value = `${monthStr}-${String(lastDay).padStart(2, '0')}`;
    }

    if (clearBtn) clearBtn.style.display = 'inline-block';
    loadAttendanceReport();
}

// Clear Custom Date Range
function clearRepAttDates() {
    const startInput = document.getElementById('rep-att-start-date');
    const endInput = document.getElementById('rep-att-end-date');
    if (startInput) startInput.value = '';
    if (endInput) {
        endInput.value = '';
        endInput.removeAttribute('min');
    }
    const clearDatesBtn = document.getElementById('rep-att-clear-dates-btn');
    if (clearDatesBtn) clearDatesBtn.style.display = 'none';
    loadAttendanceReport();
}

function toggleMobileRepAttRange() {
    const el = document.getElementById('rep-att-range-pill');
    if (el) el.classList.toggle('open');
}
window.toggleMobileRepAttRange = toggleMobileRepAttRange;

function updateRepAttRangeIndicator() {
    const btn = document.getElementById('btn-rep-att-range-toggle');
    const s = document.getElementById('rep-att-start-date')?.value || '';
    const e = document.getElementById('rep-att-end-date')?.value || '';
    if (btn) btn.classList.toggle('has-range', Boolean(s || e));
}
window.updateRepAttRangeIndicator = updateRepAttRangeIndicator;

// Render Single Employee Detailed Day-by-Day Timesheet (Clean & Executive UI)
function renderSingleEmployeeTimesheet(item, globalData) {
    const container = document.getElementById('rep-att-table-container');
    if (!container) return;

    const emp = item.employee;
    const sum = item.summary;
    const records = item.daily_records;

    const avatarHtml = emp.avatar
        ? `<img src="${escapeHtml(emp.avatar)}" style="width: 42px; height: 42px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border-color); flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 42px; height: 42px; font-size: 15px; font-weight: 800;\\'>${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>';">`
        : `<div class="user-avatar" style="width: 42px; height: 42px; font-size: 15px; font-weight: 800; flex-shrink: 0;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>`;

    // Conditional Comp-Off Bank strip (only shown when employee worked an off day or took an alternate off)
    let compOffBarHtml = '';
    if (sum.off_days_worked > 0 || sum.alt_days_taken > 0) {
        const compBal = sum.comp_off_balance || 0;
        compOffBarHtml = `
            <div class="att-ts-comp-bar">
                <span style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted);">Comp-Off Bank:</span>
                <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; background: rgba(245, 158, 11, 0.1); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.28); border-radius: 6px; font-size: 11px; font-weight: 700;" title="Days worked on scheduled weekly off / rest days">
                    Off Days Worked: <strong>${sum.off_days_worked}</strong>
                </span>
                <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; background: rgba(139, 92, 246, 0.1); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.28); border-radius: 6px; font-size: 11px; font-weight: 700;" title="Rotated weekly days off or compensatory days taken">
                    Swapped / Alt Off: <strong>${sum.alt_days_taken}</strong>
                </span>
                <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; background: ${compBal >= 0 ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)'}; color: ${compBal >= 0 ? '#059669' : '#dc2626'}; border: 1px solid ${compBal >= 0 ? 'rgba(16, 185, 129, 0.28)' : 'rgba(239, 68, 68, 0.28)'}; border-radius: 6px; font-size: 11px; font-weight: 700;" title="Extra off-days worked minus alternate days taken">
                    Balance: <strong>${compBal >= 0 ? '+' : ''}${compBal}</strong>
                </span>
            </div>
        `;
    }

    const svgClock = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
    const svgAlert = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
    const svgCheck = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
    const svgBack = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>';

    const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    let rowsHtml = '';
    let mobileCardsHtml = '';
    records.forEach(r => {
        let fullDay = r.day;
        if (r.date) {
            const parts = r.date.split('-');
            if (parts.length === 3) {
                const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                fullDay = dayNames[d.getDay()];
            }
        }

        let badgeStyle = 'background: rgba(148, 163, 184, 0.12); color: #64748b; border: 1px solid rgba(148, 163, 184, 0.25);';
        let dotColor = '#94a3b8';
        if (r.status === 'full_day' || r.status === 'working') {
            badgeStyle = 'background: rgba(16, 185, 129, 0.1); color: #059669; border: 1px solid rgba(16, 185, 129, 0.28); font-weight: 700;';
            dotColor = '#10b981';
        } else if (r.status === 'short_leave') {
            badgeStyle = 'background: rgba(245, 158, 11, 0.1); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.28); font-weight: 700;';
            dotColor = '#f59e0b';
        } else if (r.status === 'half_leave') {
            badgeStyle = 'background: rgba(249, 115, 22, 0.1); color: #c2410c; border: 1px solid rgba(249, 115, 22, 0.28); font-weight: 700;';
            dotColor = '#f97316';
        } else if (r.status === 'approved_leave') {
            badgeStyle = 'background: rgba(59, 130, 246, 0.1); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.28); font-weight: 700;';
            dotColor = '#3b82f6';
        } else if (r.status === 'today_pending') {
            badgeStyle = 'background: rgba(245, 158, 11, 0.1); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.28); font-weight: 700;';
            dotColor = '#f59e0b';
        } else if (r.status === 'incomplete' || r.status === 'absent') {
            badgeStyle = 'background: rgba(239, 68, 68, 0.09); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.24); font-weight: 600;';
            dotColor = '#ef4444';
        } else if (r.status === 'not_joined') {
            badgeStyle = 'background: rgba(148, 163, 184, 0.1); color: #64748b; border: 1px solid rgba(148, 163, 184, 0.22); font-weight: 600;';
            dotColor = '#94a3b8';
        }

        const rowBg = r.is_weekend ? 'style="background: rgba(15, 23, 42, 0.018);"' : '';

        const isLeaveDay = (r.status === 'approved_leave');
        const isSwappedOff = (r.status === 'swapped_off' || r.is_swapped_off);
        const isAltOff = (r.status === 'alt_off' || r.is_alt_off);
        const isDayOff = (r.status === 'day_off' || r.status === 'holiday' || isSwappedOff || isAltOff);
        const isWeekendOff = (r.is_weekend && !r.check_in && !r.check_out && !isSwappedOff && !isAltOff && r.status !== 'short_leave' && r.status !== 'half_leave');
        const isMergedDay = (isLeaveDay || isDayOff || isWeekendOff);

        const inferredDayType = r.day_type || (isSwappedOff ? 'swapped_off' : (isAltOff ? 'alt_off' : (r.status === 'short_leave' ? 'short_leave' : (r.status === 'half_leave' ? 'half_day' : (r.status === 'absent' ? 'absent' : '')))));
        const adjustArgs = `${emp.id}, '${r.date}', '${escapeHtml(emp.name)}', '${escapeHtml(emp.designation || 'Staff')}', '${escapeHtml(emp.department_name || 'Digital')}', '${r.check_in || ''}', '${r.check_out || ''}', ${r.is_locked ? 1 : 0}, '${inferredDayType}', '${escapeHtml(r.holiday_reason || r.swapped_note || r.leave_reason || '')}', ${isSwappedOff ? 1 : 0}, '${escapeHtml(r.swapped_with_date || '')}', ${r.is_late || 0}, ${r.late_minutes || 0}, ${r.late_excused || 0}, '${escapeHtml(r.late_excused_reason || '')}', '${escapeHtml(r.effective_shift_timing || '')}'`;

        if (isMergedDay) {
            let mergedContentHtml = '';
            if (isLeaveDay) {
                const lType = (r.leave_type || 'Leave').toUpperCase();
                const reasonStr = r.leave_reason ? ` · ${escapeHtml(r.leave_reason)}` : ' · HR Approved';
                mergedContentHtml = `<span style="background: rgba(59, 130, 246, 0.1); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.28); font-weight: 700; padding: 3px 12px; border-radius: 6px; font-size: 11.5px; display: inline-flex; align-items: center; gap: 6px;"><span class="att-ts-dot" style="background:#3b82f6;"></span>${lType} LEAVE${reasonStr}</span>`;
            } else if (isSwappedOff) {
                const noteText = r.swapped_note ? ` · ${escapeHtml(r.swapped_note)}` : '';
                mergedContentHtml = `<span style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.3); font-weight: 700; padding: 3px 12px; border-radius: 6px; font-size: 11.5px; display: inline-flex; align-items: center; gap: 6px;"><span class="att-ts-dot" style="background:#7c3aed;"></span>Swapped Weekly Off${noteText}</span>`;
            } else if (isAltOff) {
                const noteText = r.swapped_note ? ` · ${escapeHtml(r.swapped_note)}` : '';
                mergedContentHtml = `<span style="background: rgba(245, 158, 11, 0.1); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.3); font-weight: 700; padding: 3px 12px; border-radius: 6px; font-size: 11.5px; display: inline-flex; align-items: center; gap: 6px;"><span class="att-ts-dot" style="background:#f59e0b;"></span>Alternate Day Off${noteText}</span>`;
            } else if (r.status === 'day_off' || r.status === 'holiday') {
                mergedContentHtml = `<span style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.28); font-weight: 700; padding: 3px 12px; border-radius: 6px; font-size: 11.5px; display: inline-flex; align-items: center; gap: 6px;"><span class="att-ts-dot" style="background:#8b5cf6;"></span>Scheduled Day Off</span>`;
            } else if (isWeekendOff) {
                mergedContentHtml = `<span style="background: rgba(139, 92, 246, 0.08); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.22); font-weight: 600; padding: 3px 12px; border-radius: 999px; font-size: 11px;">Weekly Off</span>`;
            }

            rowsHtml += `
                <tr ${rowBg}>
                    <td style="white-space: nowrap;">
                        <a href="javascript:void(0)" class="att-ts-date-link" onclick="inspectEmployeeWorksheet(${emp.id}, '${r.date}')" title="Inspect Worksheet for ${r.date}">${r.date}</a>
                        <span style="font-size: 11px; color: ${r.is_weekend ? '#d97706' : 'var(--text-muted)'}; font-weight: 500; margin-left: 5px;">${escapeHtml(fullDay)}</span>
                    </td>
                    <td colspan="4" style="text-align: center; padding: 8px;">
                        ${mergedContentHtml}
                    </td>
                    <td style="text-align: right;">
                        <button type="button" class="att-ts-row-act" onclick="openAdminShiftModal(${adjustArgs})" title="Adjust or Add Remarks to Shift Record">
                            ${svgClock}<span>Adjust</span>
                        </button>
                    </td>
                </tr>
            `;

            mobileCardsHtml += `
                <div class="att-mcard" style="padding: 10px 12px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                    <div style="min-width: 0; flex: 1;">
                        <a href="javascript:void(0)" class="att-ts-date-link" onclick="inspectEmployeeWorksheet(${emp.id}, '${r.date}')">${r.date} <span style="font-size: 11px; color: ${r.is_weekend ? '#d97706' : 'var(--text-muted)'}; font-weight: 500;">${escapeHtml(fullDay.slice(0, 3))}</span></a>
                        <div style="margin-top: 4px;">${mergedContentHtml}</div>
                    </div>
                    <button type="button" class="att-ts-row-act att-ts-row-act-icon" onclick="openAdminShiftModal(${adjustArgs})" title="Adjust Shift">${svgClock}</button>
                </div>
            `;
        } else {
            let cleanStatusText = (r.status_label || 'Scheduled').replace(/^[^\w]+/, '').replace(/\s*\([^)]*\)/g, '').trim();
            if (r.status === 'full_day') cleanStatusText = 'Full Day';
            else if (r.status === 'working') cleanStatusText = (r.status_label || 'Working').replace(/^[^\w]+/, '').trim();
            else if (r.status === 'short_leave') cleanStatusText = r.leave_session ? `Short Leave (${r.leave_session})` : 'Short Leave';
            else if (r.status === 'half_leave') cleanStatusText = r.leave_session ? `Half Day (${r.leave_session})` : 'Half Day';
            else if (r.status === 'today_pending') cleanStatusText = 'Shift Pending';
            else if (r.status === 'incomplete') cleanStatusText = 'Incomplete';
            else if (r.status === 'absent') cleanStatusText = 'Absent';
            else if (r.status === 'not_joined') cleanStatusText = 'Not Joined Yet';

            const offWorkedPill = r.is_off_day_worked
                ? `<span style="background: rgba(245, 158, 11, 0.12); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.3); font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 5px; margin-left: 4px; white-space: nowrap;" title="Worked on scheduled weekly off / rest day (Earned compensatory day off credit)">Off Worked</span>`
                : '';

            const mistakesPill = (r.mistakes_count > 0)
                ? `<span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.3); font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 5px; margin-left: 4px; cursor: pointer; white-space: nowrap; display: inline-flex; align-items: center; gap: 3px;" onclick="openMistakesModal(${emp.id}, '${escapeHtml(emp.name)}', null, null, '${r.date}', '${r.date}')" title="${r.mistakes_count} quality mistake(s) logged on this date. Click to view.">${svgAlert} ${r.mistakes_count}</span>`
                : '';

            let latePillHtml = '';
            if (r.check_in) {
                if (r.is_late) {
                    if (r.late_excused) {
                        latePillHtml = `<span class="badge" style="background: rgba(16, 185, 129, 0.1); color: #059669; border: 1px solid rgba(16, 185, 129, 0.28); font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 4px; margin-left: 6px; cursor: pointer;" onclick="openAdminShiftModal(${adjustArgs})" title="Late arrival excused by ${escapeHtml(r.late_excused_by || 'Admin')}: ${escapeHtml(r.late_excused_reason || 'Approved')}">Excused</span>`;
                    } else {
                        latePillHtml = `<span class="badge" style="background: rgba(244, 63, 94, 0.1); color: #e11d48; border: 1px solid rgba(244, 63, 94, 0.28); font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 4px; margin-left: 6px; cursor: pointer;" onclick="openAdminShiftModal(${adjustArgs})" title="Late arrival by ${r.late_minutes} minutes (${formatLateDuration(r.late_minutes)}) from shift timing (${escapeHtml(r.effective_shift_timing || '')}). Click to excuse or adjust.">Late ${formatLateDuration(r.late_minutes)}</span>`;
                    }
                } else {
                    latePillHtml = `<span class="badge" style="background: rgba(16, 185, 129, 0.08); color: #059669; font-size: 10px; font-weight: 600; padding: 1px 5px; border-radius: 4px; margin-left: 6px;">On Time</span>`;
                }
            }

            rowsHtml += `
                <tr ${rowBg}>
                    <td style="white-space: nowrap;">
                        <a href="javascript:void(0)" class="att-ts-date-link" onclick="inspectEmployeeWorksheet(${emp.id}, '${r.date}')" title="Inspect Worksheet for ${r.date}">${r.date}</a>
                        <span style="font-size: 11px; color: ${r.is_weekend ? '#d97706' : 'var(--text-muted)'}; font-weight: 500; margin-left: 5px;">${escapeHtml(fullDay)}</span>
                    </td>
                    <td>
                        <div style="display: flex; flex-direction: column;">
                            <div style="display: flex; align-items: center;">
                                <code style="font-size: 12px; color: ${r.check_in ? '#059669' : 'var(--text-dim)'}; font-weight: 700;">${r.check_in ? formatTimeTo12h(r.check_in) : '—'}</code>
                                ${latePillHtml}
                            </div>
                            ${r.biometric_in && r.biometric_in !== r.check_in ? `<span style="font-size: 10px; color: #0284c7; font-weight: 600;" title="Biometric Check-In">Bio: ${escapeHtml(r.biometric_in)}</span>` : ''}
                            ${r.whatsapp_in && r.whatsapp_in !== r.check_in ? `<span style="font-size: 10px; color: #16a34a; font-weight: 600;" title="WhatsApp Check-In">WA: ${escapeHtml(r.whatsapp_in)}</span>` : ''}
                        </div>
                    </td>
                    <td>
                        <div style="display: flex; flex-direction: column;">
                            <code style="font-size: 12px; color: ${r.check_out ? '#2563eb' : 'var(--text-dim)'}; font-weight: 700;">${r.check_out ? formatTimeTo12h(r.check_out) : '—'}</code>
                            ${r.biometric_out && r.biometric_out !== r.check_out ? `<span style="font-size: 10px; color: #0284c7; font-weight: 600;" title="Biometric Check-Out">Bio: ${escapeHtml(r.biometric_out)}</span>` : ''}
                            ${r.whatsapp_out && r.whatsapp_out !== r.check_out ? `<span style="font-size: 10px; color: #16a34a; font-weight: 600;" title="WhatsApp Check-Out">WA: ${escapeHtml(r.whatsapp_out)}</span>` : ''}
                        </div>
                    </td>
                    <td><strong style="font-size: 12.5px; color: ${r.duty_seconds > 0 ? 'var(--text-main)' : 'var(--text-dim)'}; font-variant-numeric: tabular-nums;">${formatDutyHM(r.duty_formatted, r.duty_seconds)}</strong></td>
                    <td style="white-space: nowrap;">
                        <span style="padding: 3px 9px; border-radius: 999px; font-size: 11px; display: inline-flex; align-items: center; gap: 5px; ${badgeStyle}">
                            <span class="att-ts-dot" style="background: ${dotColor};"></span>
                            ${escapeHtml(cleanStatusText)}
                        </span>
                        ${offWorkedPill}
                        ${mistakesPill}
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                        <div style="display: inline-flex; align-items: center; gap: 5px;">
                            <button type="button" class="att-ts-row-act att-ts-row-act-icon att-ts-row-act-warn" onclick="openAddMistakeModal(null, ${emp.id}, '${r.date}')" title="Log Quality Mistake for this Date">
                                ${svgAlert}
                            </button>
                            ${r.is_late && !r.late_excused ? `
                                <button type="button" class="att-ts-row-act att-ts-row-act-ok" onclick="handleExcuseLateQuick(${emp.id}, '${r.date}')" title="1-Click Excuse Late Arrival">
                                    ${svgCheck}<span>Excuse</span>
                                </button>
                            ` : ''}
                            <button type="button" class="att-ts-row-act" onclick="openAdminShiftModal(${adjustArgs})" title="Adjust or Add Remarks to Shift Record">
                                ${svgClock}<span>Adjust</span>
                            </button>
                        </div>
                    </td>
                </tr>
            `;

            mobileCardsHtml += `
                <div class="att-mcard">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                        <a href="javascript:void(0)" class="att-ts-date-link" onclick="inspectEmployeeWorksheet(${emp.id}, '${r.date}')">
                            ${r.date} <span style="font-size: 11px; color: ${r.is_weekend ? '#d97706' : 'var(--text-muted)'}; font-weight: 500;">${escapeHtml(fullDay.slice(0, 3))}</span>
                        </a>
                        <span style="padding: 3px 8px; border-radius: 999px; font-size: 10.5px; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; ${badgeStyle}"><span class="att-ts-dot" style="background: ${dotColor};"></span>${escapeHtml(cleanStatusText)}</span>
                    </div>
                    <div class="att-mcard-times">
                        <div class="att-mcard-tcol">
                            <div class="att-mcard-tlbl">In</div>
                            <div class="att-mcard-tval" style="color: ${r.check_in ? '#059669' : 'var(--text-dim)'}; font-family: 'JetBrains Mono', monospace;">${r.check_in ? formatTimeTo12h(r.check_in) : '—'}</div>
                        </div>
                        <div class="att-mcard-tcol">
                            <div class="att-mcard-tlbl">Out</div>
                            <div class="att-mcard-tval" style="color: ${r.check_out ? '#2563eb' : 'var(--text-dim)'}; font-family: 'JetBrains Mono', monospace;">${r.check_out ? formatTimeTo12h(r.check_out) : '—'}</div>
                        </div>
                        <div class="att-mcard-tcol">
                            <div class="att-mcard-tlbl">Hours</div>
                            <div class="att-mcard-tval" style="color: ${r.duty_seconds > 0 ? 'var(--text-main)' : 'var(--text-dim)'}; font-variant-numeric: tabular-nums;">${formatDutyHM(r.duty_formatted, r.duty_seconds)}</div>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap; margin-top: 8px; padding-top: 7px; border-top: 1px solid var(--border-color);">
                        <div style="display: flex; align-items: center; gap: 4px; flex-wrap: wrap;">${latePillHtml}${offWorkedPill}${mistakesPill}</div>
                        <div style="display: inline-flex; align-items: center; gap: 4px;">
                            <button type="button" class="att-ts-row-act att-ts-row-act-icon att-ts-row-act-warn" onclick="openAddMistakeModal(null, ${emp.id}, '${r.date}')" title="Log Mistake">${svgAlert}</button>
                            ${r.is_late && !r.late_excused ? `<button type="button" class="att-ts-row-act att-ts-row-act-ok" onclick="handleExcuseLateQuick(${emp.id}, '${r.date}')">${svgCheck}<span>Excuse</span></button>` : ''}
                            <button type="button" class="att-ts-row-act" onclick="openAdminShiftModal(${adjustArgs})">${svgClock}<span>Adjust</span></button>
                        </div>
                    </div>
                </div>
            `;
        }
    });

    const isOvertime = sum.hour_balance >= 0;
    const balanceColor = isOvertime ? '#059669' : '#dc2626';
    const balanceText = `${isOvertime ? '+' : ''}${sum.hour_balance}h`;
    const absentsTotal = (sum.absences || 0) + (sum.incomplete || 0);
    const shortHalfCount = (sum.short_leaves || 0) + (sum.half_leaves || 0);
    const desigStr = (emp.designation || '').trim();
    const deptStr = (emp.department_name || '').trim();
    const showDesigPill = desigStr && desigStr.toLowerCase() !== deptStr.toLowerCase();
    const mistakesTotal = sum.total_mistakes || 0;

    container.innerHTML = `
        <div class="att-ts-card">
            <!-- Employee Profile & Action Bar -->
            <div class="att-ts-header">
                <div class="att-ts-identity">
                    ${avatarHtml}
                    <div style="min-width: 0;">
                        <div class="att-ts-name-row">
                            <h3 class="att-ts-name">${escapeHtml(emp.name)}</h3>
                            ${deptStr ? `<span class="att-ts-pill att-ts-pill-dept">${escapeHtml(deptStr)}</span>` : ''}
                            ${showDesigPill ? `<span class="att-ts-pill att-ts-pill-desig">${escapeHtml(desigStr)}</span>` : ''}
                        </div>
                        <div class="att-ts-sub">
                            ${escapeHtml(emp.email || '')}
                        </div>
                    </div>
                </div>

                <div class="att-ts-header-actions">
                    <button type="button" class="att-ts-btn ${mistakesTotal > 0 ? 'att-ts-btn-danger' : ''}" onclick="openMistakesModal(${emp.id}, '${escapeHtml(emp.name)}', AppState.selectedMonth, AppState.selectedYear)" title="View employee mistake history">
                        ${svgAlert}
                        <span>Mistakes: <strong>${mistakesTotal}</strong></span>
                    </button>
                    <button type="button" class="att-ts-btn" onclick="resetToAllStaffReport()">
                        ${svgBack}
                        <span>Back to All Staff</span>
                    </button>
                </div>
            </div>

            <!-- Executive KPI Summary Grid -->
            <div class="att-ts-kpi-grid">
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Total Duty</span>
                    <span class="att-ts-kpi-val" style="color: var(--primary);">${formatDutyHM(sum.duty_formatted)}</span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Expected</span>
                    <span class="att-ts-kpi-val" style="color: var(--text-muted);">${sum.expected_duty_hours} <span class="att-ts-kpi-sub">hrs</span></span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Hour Balance</span>
                    <span class="att-ts-kpi-val" style="color: ${balanceColor};">${balanceText}</span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Full Days</span>
                    <span class="att-ts-kpi-val" style="color: #059669;">${sum.full_days}</span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Short / Half</span>
                    <span class="att-ts-kpi-val" style="color: ${shortHalfCount > 0 ? '#d97706' : 'var(--text-muted)'};">
                        ${sum.short_leaves || 0} <span class="att-ts-kpi-sub">/</span> ${sum.half_leaves || 0}
                    </span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Leaves / Absent</span>
                    <span class="att-ts-kpi-val">
                        <span style="color: ${(sum.approved_leaves || 0) > 0 ? '#2563eb' : 'var(--text-muted)'};">${sum.approved_leaves || 0}</span>
                        <span class="att-ts-kpi-sub">/</span>
                        <span style="color: ${absentsTotal > 0 ? '#dc2626' : 'var(--text-muted)'};">${absentsTotal}</span>
                    </span>
                </div>
                <div class="att-ts-kpi">
                    <span class="att-ts-kpi-lbl">Lates</span>
                    <span class="att-ts-kpi-val" style="color: ${(sum.late_days || 0) > 0 ? '#e11d48' : 'var(--text-muted)'};">
                        ${sum.late_days || 0}
                        ${(sum.late_minutes || 0) > 0 ? `<span class="att-ts-kpi-sub">(${formatLateDuration(sum.late_minutes)})</span>` : ''}
                        ${(sum.late_excused_days || 0) > 0 ? `<span class="att-ts-kpi-sub" style="color:#059669;">· ${sum.late_excused_days} exc</span>` : ''}
                    </span>
                </div>
            </div>

            ${compOffBarHtml}

            <!-- Timesheet Table (Desktop) + Native Mobile Cards -->
            <div class="table-responsive att-rep-desktop-table">
                <table class="interactive-table" style="margin-bottom: 0;">
                    <thead>
                        <tr>
                            <th>Date / Day</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Duty Hours</th>
                            <th>Shift Status</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rowsHtml}
                    </tbody>
                </table>
            </div>
            <div class="att-rep-mobile-cards">
                ${mobileCardsHtml}
            </div>
        </div>
    `;
}

// Render Multi-Employee Company-Wide Attendance Summary Matrix
function renderMultiEmployeeAttendanceMatrix(data) {
    const container = document.getElementById('rep-att-table-container');
    if (!container) return;

    const searchQuery = (document.getElementById('rep-att-search-input')?.value || '').toLowerCase().trim();
    let list = data.report_data || [];

    if (searchQuery) {
        const cleanQ = searchQuery.replace(/[^a-z0-9]/g, '');
        list = list.filter(item => {
            const emp = item.employee || {};
            const name = (emp.name || '').toLowerCase();
            const desig = (emp.designation || '').toLowerCase();
            const dept = (emp.department_name || '').toLowerCase();
            const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
            const autoCode = `dp-${String(emp.id || '').padStart(3, '0')}`.toLowerCase();
            const cleanCode = code.replace(/[^a-z0-9]/g, '');
            const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');
            return name.includes(searchQuery) || desig.includes(searchQuery) || dept.includes(searchQuery) ||
                code.includes(searchQuery) || autoCode.includes(searchQuery) ||
                (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ));
        });
    }

    if (list.length === 0) {
        container.innerHTML = `<div style="text-align: center; padding: 40px; color: var(--text-muted);">
            <div style="font-size: 13.5px; font-weight: 700; margin-bottom: 6px;">${searchQuery ? `No employee matching "<strong>${escapeHtml(searchQuery)}</strong>" found.` : 'No employee records found matching current filters.'}</div>
            ${searchQuery ? '<button type="button" class="btn btn-outline" style="font-size: 11px; padding: 4px 10px; margin-top: 6px;" onclick="clearRepAttSearch()">Clear Search</button>' : ''}
        </div>`;
        return;
    }

    let rowsHtml = '';
    let mobileCardsHtml = '';
    list.forEach(item => {
        const emp = item.employee;
        const sum = item.summary;

        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 28px; height: 28px; font-size: 11px;\\'>${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>';">`
            : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 11px; flex-shrink: 0;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>`;

        rowsHtml += `
            <tr onclick="selectEmployeeForReport(${emp.id})" style="cursor: pointer; transition: background 0.15s ease;" title="Click to view detailed monthly timesheet for ${escapeHtml(emp.name)}">
                <td>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        ${avatarHtml}
                        <div>
                            <strong style="font-size: 13px; color: var(--text-main);">${escapeHtml(emp.name)}</strong>
                            <div style="font-size: 11px; color: var(--text-dim);">${escapeHtml(emp.designation || 'Staff')}</div>
                        </div>
                    </div>
                </td>
                <td><span class="user-role-tag" style="background: rgba(59, 130, 246, 0.1); color: var(--primary); padding: 2px 7px; border-radius: 4px; font-size: 11px;">${escapeHtml(emp.department_name || 'Digital')}</span></td>
                <td><strong style="color: #10b981; font-size: 13px;">${sum.full_days}</strong></td>
                <td><strong style="color: #f59e0b; font-size: 13px;">${sum.short_leaves}</strong></td>
                <td><strong style="color: #f97316; font-size: 13px;">${sum.half_leaves}</strong></td>
                <td><strong style="color: #3b82f6; font-size: 13px;">${sum.approved_leaves}</strong></td>
                <td><strong style="color: #ef4444; font-size: 13px;">${sum.absences + sum.incomplete}</strong></td>
                <td><strong style="color: ${sum.late_days > 0 ? '#f43f5e' : 'var(--text-muted)'}; font-size: 13px;">${sum.late_days || 0}</strong></td>
                <td><strong style="color: var(--primary); font-size: 13px; font-variant-numeric: tabular-nums;">${formatDutyHM(sum.duty_formatted)}</strong></td>
                <td><span style="font-size: 12px; color: var(--text-muted);">${sum.expected_duty_hours} hrs</span></td>
                <td>
                    <strong style="font-size: 12.5px; color: ${sum.hour_balance >= 0 ? '#10b981' : '#ef4444'};">
                        ${sum.hour_balance >= 0 ? '+' + sum.hour_balance : sum.hour_balance}h
                    </strong>
                </td>
                <td style="text-align: right;">
                    <button type="button" class="att-ts-row-act" onclick="event.stopPropagation(); selectEmployeeForReport(${emp.id})">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <span>View</span>
                    </button>
                </td>
            </tr>
        `;

        const mSub = [emp.designation || 'Staff', emp.department_name || ''].filter(Boolean).join(' · ');
        const absCount = (sum.absences || 0) + (sum.incomplete || 0);
        const balSign = sum.hour_balance >= 0 ? '+' : '';
        const balCol = sum.hour_balance >= 0 ? '#059669' : '#dc2626';
        mobileCardsHtml += `
            <div class="att-mcard" onclick="selectEmployeeForReport(${emp.id})" style="cursor: pointer;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                    <div style="display: flex; align-items: center; gap: 9px; min-width: 0; flex: 1;">
                        ${avatarHtml}
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-weight: 800; font-size: 13.5px; color: var(--text-main); line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.name)}</div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(mSub)}</div>
                        </div>
                    </div>
                    <div style="text-align: right; flex-shrink: 0; display: flex; align-items: center; gap: 7px;">
                        <div>
                            <div style="font-size: 13px; font-weight: 800; color: var(--primary); line-height: 1.15; font-variant-numeric: tabular-nums;">${formatDutyHM(sum.duty_formatted)}</div>
                            <div style="font-size: 10.5px; font-weight: 700; color: ${balCol};">${balSign}${sum.hour_balance}h</div>
                        </div>
                        <span style="font-size: 16px; color: var(--text-muted);">›</span>
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap; margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border-color); font-size: 11px; font-weight: 700;">
                    <span style="padding: 2px 7px; border-radius: 99px; background: rgba(16, 185, 129, 0.12); color: #059669;">✅ ${sum.full_days} Full</span>
                    ${sum.short_leaves > 0 ? `<span style="padding: 2px 7px; border-radius: 99px; background: rgba(245, 158, 11, 0.14); color: #b45309;">⏳ ${sum.short_leaves} Short</span>` : ''}
                    ${sum.half_leaves > 0 ? `<span style="padding: 2px 7px; border-radius: 99px; background: rgba(249, 115, 22, 0.14); color: #c2410c;">🌓 ${sum.half_leaves} Half</span>` : ''}
                    ${sum.approved_leaves > 0 ? `<span style="padding: 2px 7px; border-radius: 99px; background: rgba(59, 130, 246, 0.12); color: #2563eb;">🌴 ${sum.approved_leaves} Leave</span>` : ''}
                    ${absCount > 0 ? `<span style="padding: 2px 7px; border-radius: 99px; background: rgba(239, 68, 68, 0.12); color: #dc2626;">🔴 ${absCount} Abs</span>` : ''}
                    ${(sum.late_days || 0) > 0 ? `<span style="padding: 2px 7px; border-radius: 99px; background: rgba(244, 63, 94, 0.12); color: #e11d48;">⏱️ ${sum.late_days} Late</span>` : ''}
                </div>
            </div>
        `;
    });

    container.innerHTML = `
        <div style="background: var(--bg-card); border-radius: var(--radius-lg); border: 1px solid var(--border-color); overflow: hidden;">
            <div style="padding: 12px 14px; background: var(--bg-card-elevated); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px;">
                <h4 style="margin: 0; font-size: 13.5px; font-weight: 800; color: var(--text-main);">
                    🏢 Staff Attendance Summary (${list.length}${list.length !== data.report_data.length ? ' / ' + data.report_data.length : ''})
                </h4>
                <small class="att-rep-hint" style="color: var(--primary); font-size: 11.5px; font-weight: 600;">👆 Click any employee row or "View" to open their full monthly timesheet</small>
            </div>
            <div class="table-responsive att-rep-desktop-table">
                <table class="interactive-table" style="margin-bottom: 0;">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th title="Full Duty Shifts">Full</th>
                            <th title="Short Duty Shifts (~6h)">Short (6h)</th>
                            <th title="Half Duty Shifts (~4h)">Half (4h)</th>
                            <th title="Official Approved Leaves">Leaves</th>
                            <th title="Absences / Minimal Duty">Absent</th>
                            <th title="Late Arrivals count and minutes">Lates</th>
                            <th>Duty Hours</th>
                            <th>Expected</th>
                            <th>Balance</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rowsHtml}
                    </tbody>
                </table>
            </div>
            <div class="att-rep-mobile-cards">
                ${mobileCardsHtml}
            </div>
        </div>
    `;
}

async function handleExcuseLateQuick(empId, date) {
    const reason = await showExcuseLateModal({ date });
    if (reason === null) return;

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'excuse_late',
                employee_id: empId,
                date: date,
                reason: reason.trim() || 'Approved by HOD'
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || "Late arrival excused successfully.", "success");
            loadAttendanceReport(empId);
            if (typeof loadDailyWorksheet === 'function' && document.getElementById('worksheet-table-body')) {
                loadDailyWorksheet(false);
            }
        } else {
            showToast(data.message || "Failed to excuse late.", "error");
        }
    } catch (err) {
        showToast("Error connecting to server.", "error");
    }
}

function selectEmployeeForReport(empId) {
    selectRepAttEmpFromDropdown(empId);
}

function resetToAllStaffReport() {
    selectRepAttEmpFromDropdown('all');
}

// Export Report as CSV
function exportAttendanceReportCsv() {
    if (!currentAttReportData || !currentAttReportData.report_data || currentAttReportData.report_data.length === 0) {
        showToast("Please generate an attendance report first.", "error");
        return;
    }

    const data = currentAttReportData;
    let csvContent = "data:text/csv;charset=utf-8,";
    const hasDailyRecords = data.report_data[0].daily_records && data.report_data[0].daily_records.length > 0;

    if (hasDailyRecords) {
        // Detailed Timesheet CSV
        csvContent += "Employee Name,Email,Designation,Department,Date,Day,Check In,Check Out,Duty Hours,Status,Is Late,Late Minutes,Late Excused,Mistakes,Leave Reason / Remarks\n";

        data.report_data.forEach(item => {
            const emp = item.employee;
            (item.daily_records || []).forEach(r => {
                let note = r.remarks || '';
                if (r.status === 'approved_leave') {
                    note = (r.leave_type ? r.leave_type.toUpperCase() + ' LEAVE: ' : 'APPROVED LEAVE: ') + (r.leave_reason || 'Approved by HR');
                } else if (!note) {
                    note = r.status_label;
                }

                const lateStatusStr = r.is_late ? (r.late_excused ? 'Excused' : 'Yes') : 'No';
                const row = [
                    `"${(emp.name || '').replace(/"/g, '""')}"`,
                    `"${(emp.email || '').replace(/"/g, '""')}"`,
                    `"${(emp.designation || 'Staff').replace(/"/g, '""')}"`,
                    `"${(emp.department_name || 'Digital').replace(/"/g, '""')}"`,
                    `"${r.date}"`,
                    `"${r.day}"`,
                    `"${r.check_in ? formatTimeTo12h(r.check_in) : ''}"`,
                    `"${r.check_out ? formatTimeTo12h(r.check_out) : ''}"`,
                    `"${formatDutyHM(r.duty_formatted, r.duty_seconds)}"`,
                    `"${(r.status_label || '').replace(/"/g, '""')}"`,
                    `"${r.is_late ? 'Yes' : 'No'}"`,
                    `"${r.late_minutes || 0}"`,
                    `"${r.late_excused ? 'Yes' : 'No'}"`,
                    `"${r.mistakes_count || 0}"`,
                    `"${note.replace(/"/g, '""')}"`
                ];
                csvContent += row.join(",") + "\n";
            });
        });
    } else {
        // Company-Wide Summary Matrix CSV
        csvContent += "Employee Name,Email,Designation,Department,Full Shifts,Short Shifts (6h),Half Shifts (4h),Approved Leaves,Absent Days,Late Arrivals,Late Minutes,Duty Hours,Expected Hours,Balance Hours,Mistakes\n";

        data.report_data.forEach(item => {
            const emp = item.employee;
            const sum = item.summary;
            const row = [
                `"${(emp.name || '').replace(/"/g, '""')}"`,
                `"${(emp.email || '').replace(/"/g, '""')}"`,
                `"${(emp.designation || 'Staff').replace(/"/g, '""')}"`,
                `"${(emp.department_name || 'Digital').replace(/"/g, '""')}"`,
                `"${sum.full_days}"`,
                `"${sum.short_leaves}"`,
                `"${sum.half_leaves}"`,
                `"${sum.approved_leaves}"`,
                `"${sum.absences + sum.incomplete}"`,
                `"${sum.late_days || 0}"`,
                `"${sum.late_minutes || 0}"`,
                `"${formatDutyHM(sum.duty_formatted)}"`,
                `"${sum.expected_duty_hours} hrs"`,
                `"${sum.hour_balance >= 0 ? '+' + sum.hour_balance : sum.hour_balance}h"`,
                `"${sum.total_mistakes || 0}"`
            ];
            csvContent += row.join(",") + "\n";
        });
    }

    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", hasDailyRecords
        ? `attendance_timesheet_${data.start_date}_to_${data.end_date}.csv`
        : `attendance_summary_${data.start_date}_to_${data.end_date}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    showToast("Attendance CSV exported successfully!", "success");
}

// Print Timesheet Report (Executive Publication-Grade Print Format)
function printAttendanceReport() {
    const data = currentAttReportData;
    if (!data || !data.report_data || data.report_data.length === 0) {
        showToast("Please generate or select an attendance report first.", "error");
        return;
    }

    const isSingleEmployee = data.report_data.length === 1;
    const nowStr = new Date().toLocaleString('en-US', {
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit', hour12: true
    });

    const logoSvg = `
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 520 180" style="height: 48px; width: auto; max-width: 170px;">
            <rect x="25" y="25" width="48" height="100" fill="#00b300" rx="2" />
            <text x="95" y="68" font-family="'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="52" fill="#00b300" letter-spacing="1">DISCOVER</text>
            <text x="95" y="122" font-family="'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="52" fill="#00b300" letter-spacing="1">PAKISTAN</text>
            <text x="365" y="152" font-family="'Segoe UI', Roboto, Helvetica, Arial, sans-serif" font-weight="900" font-size="24" fill="#1e293b" letter-spacing="0.5">UHD TV</text>
        </svg>
    `;

    let reportBodyHtml = '';
    let centerHeading = 'Staff Attendance & Duty Report';

    if (isSingleEmployee) {
        const item = data.report_data[0];
        const emp = item.employee;
        const sum = item.summary;
        const records = item.daily_records || [];
        centerHeading = `${emp.name} - Attendance Report`;

        const isOvertime = sum.hour_balance >= 0;
        const balanceColor = isOvertime ? '#059669' : '#dc2626';
        const balanceText = `${isOvertime ? '+' : ''}${sum.hour_balance} hrs`;

        let rowsHtml = '';
        records.forEach((r, idx) => {
            const rowClass = r.is_weekend ? 'weekend-row' : (idx % 2 === 0 ? 'even-row' : 'odd-row');

            // Ensure full weekday name (e.g. Monday, Tuesday)
            const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            let fullDay = r.day;
            if (r.date) {
                const parts = r.date.split('-');
                if (parts.length === 3) {
                    const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
                    fullDay = dayNames[d.getDay()];
                }
            }

            const isLeaveDay = (r.status === 'approved_leave');
            const isSwappedOffP = (r.status === 'swapped_off' || r.is_swapped_off);
            const isAltOffP = (r.status === 'alt_off' || r.is_alt_off);
            const isDayOff = (r.status === 'day_off' || r.status === 'holiday' || isSwappedOffP || isAltOffP);
            const isWeekendOff = (r.is_weekend && !r.check_in && !r.check_out && !isSwappedOffP && !isAltOffP && r.status !== 'short_leave' && r.status !== 'half_leave');
            const isMergedDay = (isLeaveDay || isDayOff || isWeekendOff);

            if (isMergedDay) {
                let mergedContentHtml = '';
                let mergedStyle = '';
                if (isLeaveDay) {
                    const lType = (r.leave_type || 'Leave').toUpperCase();
                    const reasonStr = r.leave_reason ? ` • ${escapeHtml(r.leave_reason)}` : ' (HR Approved)';
                    mergedContentHtml = `<span class="status-badge badge-leave" style="font-size: 11px; padding: 3px 12px;">🌴 ${lType} LEAVE${reasonStr}</span>`;
                    mergedStyle = 'background: #eff6ff;';
                } else if (isSwappedOffP) {
                    const noteStr = r.swapped_note ? ` • ${escapeHtml(r.swapped_note)}` : '';
                    mergedContentHtml = `<span class="status-badge badge-holiday" style="font-size: 11px; padding: 3px 12px;">🔄 Swapped Weekly Off${noteStr}</span>`;
                    mergedStyle = 'background: #f5f3ff;';
                } else if (isAltOffP) {
                    const noteStr = r.swapped_note ? ` • ${escapeHtml(r.swapped_note)}` : '';
                    mergedContentHtml = `<span class="status-badge badge-short" style="font-size: 11px; padding: 3px 12px;">⭐ Alternate Day Off${noteStr}</span>`;
                    mergedStyle = 'background: #fffbeb;';
                } else if (isDayOff) {
                    mergedContentHtml = `<span class="status-badge badge-holiday" style="font-size: 11px; padding: 3px 12px;">🏖️ Scheduled Day Off (Duty Roster)</span>`;
                    mergedStyle = 'background: #faf5ff;';
                } else if (isWeekendOff) {
                    mergedContentHtml = `<span style="color: #d97706; font-weight: 700; font-size: 11px;">Weekly Off</span>`;
                    mergedStyle = 'background: #fffbeb;';
                }

                rowsHtml += `
                    <tr class="${rowClass}">
                        <td style="text-align: center; font-weight: 700;">${idx + 1}</td>
                        <td style="white-space: nowrap; font-weight: 700;">${r.date}</td>
                        <td style="text-align: center; color: ${r.is_weekend ? '#d97706' : '#475569'}; font-weight: 600;">${escapeHtml(fullDay)}</td>
                        <td colspan="4" style="text-align: center; ${mergedStyle}">
                            ${mergedContentHtml}
                        </td>
                    </tr>
                `;
            } else {
                let cleanStatusText = (r.status_label || 'Scheduled').replace(/\s*\([^)]*\)/g, '').trim();
                let statusClass = 'text-muted';
                if (r.status === 'full_day') {
                    cleanStatusText = '● Full Day';
                    statusClass = 'badge-full';
                } else if (r.status === 'working') {
                    cleanStatusText = '● Working';
                    statusClass = 'badge-full';
                } else if (r.status === 'short_leave') {
                    cleanStatusText = '● Short Leave';
                    statusClass = 'badge-short';
                } else if (r.status === 'half_leave') {
                    cleanStatusText = '● Half Day';
                    statusClass = 'badge-half';
                } else if (r.status === 'today_pending') {
                    cleanStatusText = '⏳ Shift Pending';
                    statusClass = 'badge-pending';
                } else if (r.status === 'incomplete') {
                    cleanStatusText = '● Incomplete';
                    statusClass = 'badge-absent';
                } else if (r.status === 'absent') {
                    cleanStatusText = '● Absent';
                    statusClass = 'badge-absent';
                }

                rowsHtml += `
                    <tr class="${rowClass}">
                        <td style="text-align: center; font-weight: 700;">${idx + 1}</td>
                        <td style="white-space: nowrap; font-weight: 700;">${r.date}</td>
                        <td style="text-align: center; color: ${r.is_weekend ? '#d97706' : '#475569'}; font-weight: 600;">${escapeHtml(fullDay)}</td>
                        <td style="text-align: center;">
                            <span style="font-family: monospace; font-weight: 700; color: ${r.is_late && !r.late_excused ? '#b91c1c' : (r.check_in ? '#059669' : '#94a3b8')};">${r.check_in ? formatTimeTo12h(r.check_in) : '-'}</span>
                            ${r.is_late ? (r.late_excused
                        ? `<div style="font-size: 8.5px; color: #059669; font-weight: 700;">Excused</div>`
                        : `<div style="font-size: 8.5px; color: #b91c1c; font-weight: 700;">Late (${formatLateDuration(r.late_minutes)})</div>`)
                        : ''}
                        </td>
                        <td style="text-align: center; font-family: monospace; font-weight: 700; color: ${r.check_out ? '#2563eb' : '#94a3b8'};">${r.check_out ? formatTimeTo12h(r.check_out) : '-'}</td>
                        <td style="text-align: center; font-weight: 700;">${formatDutyHM(r.duty_formatted, r.duty_seconds)}</td>
                        <td style="text-align: center;"><span class="status-badge ${statusClass}">${escapeHtml(cleanStatusText)}</span></td>
                    </tr>
                `;
            }
        });

        const totalDutyHoursNum = (typeof sum.total_duty_hours === 'number')
            ? (Number.isInteger(sum.total_duty_hours) ? sum.total_duty_hours : sum.total_duty_hours.toFixed(1))
            : (parseFloat(sum.total_duty_hours || 0).toFixed(1));
        const totalDutyHoursStr = `${totalDutyHoursNum} hrs`;

        reportBodyHtml = `
            <!-- Employee Info Header Card (Single Row) -->
            <div class="meta-card">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">Designation:</td>
                        <td class="meta-value"><strong>${escapeHtml(emp.designation || 'Staff')}</strong></td>
                        <td class="meta-label">Department:</td>
                        <td class="meta-value"><strong>${escapeHtml(emp.department_name || 'Digital')}</strong></td>
                        <td class="meta-label">Report Period:</td>
                        <td class="meta-value" style="white-space: nowrap;"><strong>${escapeHtml(data.start_date)} to ${escapeHtml(data.end_date)}</strong></td>
                    </tr>
                    <tr>
                        <td class="meta-label">Shift Timing:</td>
                        <td class="meta-value"><strong>${escapeHtml(emp.shift_timing || '10:00 AM TO 6:00 PM')}</strong></td>
                        <td class="meta-label">Attendance Policy:</td>
                        <td class="meta-value"><strong>${emp.shift_policy === 'flexible' ? 'Flexible Hours (Exempt)' : (emp.shift_policy === 'rotational' ? 'Rotational Shift' : 'Fixed Roster')}</strong></td>
                        <td class="meta-label">Grace Buffer:</td>
                        <td class="meta-value"><strong>${emp.shift_policy === 'flexible' ? 'N/A (Exempt)' : (emp.late_grace_minutes || 15) + ' Mins'}</strong></td>
                    </tr>
                </table>
            </div>

            <!-- Executive Metric Summary Grid -->
            <div class="kpi-container">
                <div class="kpi-box">
                    <div class="kpi-title">TOTAL DUTY</div>
                    <div class="kpi-val" style="color: #00b300;">${totalDutyHoursStr}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">FULL SHIFTS</div>
                    <div class="kpi-val" style="color: #059669;">${sum.full_days}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">SHORT / HALF</div>
                    <div class="kpi-val" style="color: #d97706;">${sum.short_leaves} / ${sum.half_leaves}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">LEAVES</div>
                    <div class="kpi-val" style="color: #2563eb;">${sum.approved_leaves}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">ABSENTS</div>
                    <div class="kpi-val" style="color: #dc2626;">${(sum.absences || 0) + (sum.incomplete || 0)}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">LATE ARRIVALS</div>
                    <div class="kpi-val" style="color: ${sum.late_days > 0 ? '#b91c1c' : '#64748b'};">${sum.late_days || 0}</div>
                    <div class="kpi-sub">${sum.late_minutes || 0}m ${(sum.late_excused_days || 0) > 0 ? `• ${sum.late_excused_days} Excused` : ''}</div>
                </div>
                <div class="kpi-box">
                    <div class="kpi-title">HOURLY BALANCE</div>
                    <div class="kpi-val" style="color: ${balanceColor};">${balanceText}</div>
                </div>
            </div>

            <!-- Day-by-Day Detailed Log -->
            <h4 class="section-title">DAILY ATTENDANCE & DUTY LOG</h4>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 32px; text-align: center;">#</th>
                        <th style="width: 95px;">Date</th>
                        <th style="width: 105px; text-align: center;">Day</th>
                        <th style="width: 85px; text-align: center;">Check In</th>
                        <th style="width: 85px; text-align: center;">Check Out</th>
                        <th style="width: 90px; text-align: center;">Duty Hours</th>
                        <th style="width: 110px; text-align: center;">Shift Status</th>
                    </tr>
                </thead>
                <tbody>
                    ${rowsHtml}
                </tbody>
            </table>
        `;
    } else {
        // Multi-Employee Summary Matrix
        let rowsHtml = '';
        data.report_data.forEach((item, idx) => {
            const emp = item.employee;
            const sum = item.summary;
            const isOvertime = sum.hour_balance >= 0;
            const balanceColor = isOvertime ? '#059669' : '#dc2626';

            rowsHtml += `
                <tr class="${idx % 2 === 0 ? 'even-row' : 'odd-row'}">
                    <td style="text-align: center; font-weight: 700;">${idx + 1}</td>
                    <td>
                        <strong>${escapeHtml(emp.name)}</strong>
                        <div style="font-size: 10px; color: #64748b;">${escapeHtml(emp.email)}</div>
                    </td>
                    <td>${escapeHtml(emp.designation || 'Staff')}</td>
                    <td>${escapeHtml(emp.department_name || 'Digital')}</td>
                    <td style="text-align: center; font-weight: 700; color: #059669;">${sum.full_days}</td>
                    <td style="text-align: center; font-weight: 700; color: #d97706;">${sum.short_leaves}</td>
                    <td style="text-align: center; font-weight: 700; color: #ea580c;">${sum.half_leaves}</td>
                    <td style="text-align: center; font-weight: 700; color: #2563eb;">${sum.approved_leaves}</td>
                    <td style="text-align: center; font-weight: 700; color: #dc2626;">${sum.absences + sum.incomplete}</td>
                    <td style="text-align: center; font-weight: 700; color: ${sum.late_days > 0 ? '#b91c1c' : '#64748b'};">${sum.late_days || 0}</td>
                    <td style="text-align: center; font-weight: 800; color: #00b300;">${formatDutyHM(sum.duty_formatted)}</td>
                    <td style="text-align: center; font-weight: 800; color: ${balanceColor};">
                        ${isOvertime ? '+' : ''}${sum.hour_balance}h
                    </td>
                </tr>
            `;
        });

        reportBodyHtml = `
            <div class="meta-card">
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">Department:</td>
                        <td class="meta-value"><strong>All Departments / Company-Wide</strong></td>
                        <td class="meta-label">Total Staff Count:</td>
                        <td class="meta-value"><strong>${data.report_data.length} Employees</strong></td>
                    </tr>
                    <tr>
                        <td class="meta-label">Report Period:</td>
                        <td class="meta-value">${escapeHtml(data.start_date)} to ${escapeHtml(data.end_date)}</td>
                        <td class="meta-label">Standard Shift:</td>
                        <td class="meta-value">${data.standard_hours} Hours / Day</td>
                    </tr>
                </table>
            </div>

            <h4 class="section-title">COMPANY-WIDE STAFF ATTENDANCE SUMMARY</h4>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 30px; text-align: center;">#</th>
                        <th>Employee</th>
                        <th>Designation</th>
                        <th>Department</th>
                        <th style="text-align: center;">Full</th>
                        <th style="text-align: center;">Short</th>
                        <th style="text-align: center;">Half</th>
                        <th style="text-align: center;">Leaves</th>
                        <th style="text-align: center;">Absent</th>
                        <th style="text-align: center;">Lates</th>
                        <th style="text-align: center;">Duty Hours</th>
                        <th style="text-align: center;">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    ${rowsHtml}
                </tbody>
            </table>
        `;
    }

    const printDocumentHtml = `
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Attendance Timesheet Report - Discover Pakistan</title>
            <style>
                @page {
                    size: A4 portrait;
                    margin: 0;
                }
                * {
                    box-sizing: border-box;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }
                body {
                    font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
                    font-size: 11.5px;
                    line-height: 1.4;
                    color: #0f172a;
                    background: #ffffff;
                    margin: 0;
                    padding: 10mm 12mm;
                }
                .report-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding-bottom: 8px;
                    border-bottom: 3px solid #00b300;
                    margin-bottom: 12px;
                }
                .header-logo-col {
                    flex: 0 0 170px;
                }
                .header-center-col {
                    flex: 1;
                    text-align: center;
                    padding: 0 10px;
                }
                .report-center-heading {
                    margin: 0;
                    font-size: 17px;
                    font-weight: 900;
                    color: #0f172a;
                    letter-spacing: -0.2px;
                }
                .doc-meta {
                    flex: 0 0 170px;
                    text-align: right;
                }
                .doc-badge {
                    display: inline-block;
                    background: #00b300;
                    color: #ffffff;
                    font-size: 10px;
                    font-weight: 800;
                    padding: 3px 8px;
                    border-radius: 4px;
                    letter-spacing: 0.5px;
                    text-transform: uppercase;
                    margin-bottom: 4px;
                }
                .meta-card {
                    background: #f8fafc;
                    border: 1px solid #e2e8f0;
                    border-radius: 6px;
                    padding: 7px 12px;
                    margin-bottom: 12px;
                }
                .meta-table {
                    width: 100%;
                    border-collapse: collapse;
                }
                .meta-table td {
                    padding: 3px 6px;
                    font-size: 11.5px;
                }
                .meta-label {
                    color: #64748b;
                    font-weight: 700;
                    white-space: nowrap;
                    width: 1%;
                }
                .meta-value {
                    color: #0f172a;
                    padding-right: 20px;
                }
                .kpi-container {
                    display: grid;
                    grid-template-columns: repeat(7, 1fr);
                    gap: 6px;
                    margin-bottom: 12px;
                }
                .kpi-box {
                    background: #f8fafc;
                    border: 1px solid #e2e8f0;
                    border-radius: 6px;
                    padding: 8px 6px;
                    text-align: center;
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    align-items: center;
                }
                .kpi-title {
                    font-size: 9px;
                    font-weight: 800;
                    color: #64748b;
                    text-transform: uppercase;
                    letter-spacing: 0.3px;
                    margin-bottom: 3px;
                }
                .kpi-val {
                    font-size: 15.5px;
                    font-weight: 900;
                    margin: 0;
                }
                .kpi-sub {
                    font-size: 9.5px;
                    color: #64748b;
                }
                .weekly-bar {
                    background: #f1f5f9;
                    border: 1px solid #e2e8f0;
                    border-radius: 6px;
                    padding: 6px 10px;
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    flex-wrap: wrap;
                    margin-bottom: 14px;
                }
                .weekly-chip {
                    display: inline-block;
                    background: #ffffff;
                    border: 1px solid #cbd5e1;
                    border-radius: 4px;
                    padding: 2px 6px;
                    font-size: 10.5px;
                    color: #334155;
                }
                .section-title {
                    margin: 0 0 8px;
                    font-size: 12px;
                    font-weight: 800;
                    color: #1e293b;
                    letter-spacing: 0.3px;
                    text-transform: uppercase;
                }
                .data-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 11px;
                    margin-bottom: 20px;
                }
                .data-table th {
                    background: #0f172a;
                    color: #ffffff;
                    font-weight: 700;
                    padding: 6px 8px;
                    border: 1px solid #0f172a;
                    text-align: left;
                    font-size: 10.5px;
                    text-transform: uppercase;
                    letter-spacing: 0.3px;
                }
                .data-table td {
                    padding: 5px 8px;
                    border: 1px solid #e2e8f0;
                    color: #1e293b;
                }
                .even-row { background: #ffffff; }
                .odd-row { background: #f8fafc; }
                .weekend-row { background: #fffbeb; }
                .status-badge {
                    display: inline-block;
                    padding: 2px 6px;
                    border-radius: 4px;
                    font-size: 10px;
                    font-weight: 700;
                    text-align: center;
                }
                .badge-full { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
                .badge-short { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
                .badge-half { background: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; }
                .badge-leave { background: #dbeafe; color: #1d4ed8; border: 1px solid #93c5fd; }
                .badge-holiday { background: #ede9fe; color: #6d28d9; border: 1px solid #c4b5fd; }
                .badge-absent { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
                .badge-pending { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
                .text-muted { color: #64748b; }
                
                /* Sign-off Block */
                .signature-section {
                    margin-top: 25px;
                    padding-top: 15px;
                    border-top: 1px dashed #cbd5e1;
                    display: flex;
                    justify-content: space-between;
                    page-break-inside: avoid;
                }
                .signature-box {
                    width: 30%;
                    text-align: center;
                }
                .sig-line {
                    border-bottom: 1.5px solid #334155;
                    height: 38px;
                    margin-bottom: 6px;
                }
                .sig-title {
                    font-size: 11px;
                    font-weight: 800;
                    color: #0f172a;
                }
                .sig-sub {
                    font-size: 9.5px;
                    color: #64748b;
                }
                .report-footer {
                    margin-top: 20px;
                    padding-top: 8px;
                    border-top: 1px solid #e2e8f0;
                    display: flex;
                    justify-content: space-between;
                    font-size: 9.5px;
                    color: #94a3b8;
                    page-break-inside: avoid;
                }
            </style>
        </head>
        <body>
            <!-- Official Header -->
            <div class="report-header">
                <div class="header-logo-col">
                    ${logoSvg}
                </div>
                <div class="header-center-col">
                    <h2 class="report-center-heading">${escapeHtml(centerHeading)}</h2>
                </div>
                <div class="doc-meta">
                    <span class="doc-badge">Official HR Report</span>
                    <div style="font-size: 10.5px; color: #475569; font-weight: 600; margin-top: 2px;">
                       <strong>${nowStr}</strong>
                    </div>
                </div>
            </div>

            <!-- Report Body -->
            ${reportBodyHtml}

            <!-- Formal Sign-Off Section -->
            <div class="signature-section">
                <div class="signature-box">
                    <div class="sig-line"></div>
                    <div class="sig-title">Employee Signature</div>
                    <div class="sig-sub">Verification & Acknowledgement</div>
                </div>
                <div class="signature-box">
                    <div class="sig-line"></div>
                    <div class="sig-title">Head of Department (HOD)</div>
                    <div class="sig-sub">Departmental Review & Sign-off</div>
                </div>
                <div class="signature-box">
                    <div class="sig-line"></div>
                    <div class="sig-title">HR & Admin Division</div>
                    <div class="sig-sub">Official Seal & Approval</div>
                </div>
            </div>

            <!-- Footer Note -->
            <div class="report-footer">
                <div>Discover Pakistan UHD TV HR Portal • Automated Timesheet System</div>
                <div>Confidential Document • Page 1 of 1</div>
            </div>
        </body>
        </html>
    `;

    // Render in hidden iframe for silent, high-definition print preview
    let printIframe = document.getElementById('att-print-iframe');
    if (!printIframe) {
        printIframe = document.createElement('iframe');
        printIframe.id = 'att-print-iframe';
        printIframe.style.position = 'fixed';
        printIframe.style.right = '0';
        printIframe.style.bottom = '0';
        printIframe.style.width = '0';
        printIframe.style.height = '0';
        printIframe.style.border = '0';
        document.body.appendChild(printIframe);
    }

    const doc = printIframe.contentWindow.document;
    doc.open();
    doc.write(printDocumentHtml);
    doc.close();

    setTimeout(() => {
        printIframe.contentWindow.focus();
        printIframe.contentWindow.print();
    }, 250);
}

function viewEmployeeSheet(empId, date) {
    if (typeof inspectEmployeeWorksheet === 'function') {
        inspectEmployeeWorksheet(empId, date);
        return;
    }

    if (AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hr' || AppState.currentUser.role === 'hod' || hasPermission('can_inspect_sheets'))) {
        AppState.adminSelectedEmpId = parseInt(empId);
        if (date) AppState.selectedDate = date;
        const dateInput = document.getElementById('worksheet-date-picker');
        if (dateInput && date) dateInput.value = date;

        const select = document.getElementById('admin-employee-select');
        if (select) select.value = empId;

        loadDailyWorksheet();
    } else {
        switchEmployeeByEmail(empId);
    }

    // Switch to worksheet tab
    const wsTabBtn = document.querySelector('[data-tab="tab-worksheet"]');
    if (wsTabBtn) wsTabBtn.click();
}

/**
 * -------------------------------------------------------------
 * Department Tracking Options & Worksheet Column Builder Handlers
 * -------------------------------------------------------------
 */

let currentTrackingModalDeptId = null;
let currentTrackingModalActiveTab = 'cols';

async function openTrackingOptionsModal(deptId = null) {
    if (!deptId) {
        const matrixDept = document.getElementById('matrix-dept-filter')?.value;
        if (matrixDept && matrixDept !== 'all' && parseInt(matrixDept, 10) > 0) {
            deptId = parseInt(matrixDept, 10);
        } else if (AppState.worksheetColumnsDeptId) {
            deptId = AppState.worksheetColumnsDeptId;
        } else if (AppState.trackingOptionsDeptId) {
            deptId = AppState.trackingOptionsDeptId;
        } else if (AppState.currentUser && AppState.currentUser.department_id) {
            deptId = AppState.currentUser.department_id;
        } else {
            deptId = 2; // Default Digital
        }
    }
    currentTrackingModalDeptId = parseInt(deptId) || 2;

    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin');
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const availableDepts = (AppState.departments && AppState.departments.length > 0) ? AppState.departments : [];
    const adminPickerRow = document.getElementById('tracking-admin-dept-picker-row');
    const adminDeptSelect = document.getElementById('tracking-admin-dept-select');

    if ((isAdmin || (isHod && availableDepts.length > 1)) && adminPickerRow && adminDeptSelect) {
        adminPickerRow.style.display = 'flex';
        adminDeptSelect.innerHTML = availableDepts.map(d =>
            `<option value="${d.id}" ${parseInt(d.id, 10) === currentTrackingModalDeptId ? 'selected' : ''}>${d.parent_id ? '  ↳ ' : ''}${escapeHtml(d.name)}</option>`
        ).join('');
    } else if (adminPickerRow) {
        adminPickerRow.style.display = 'none';
    }

    openModal('tracking-options-modal');
    switchTrackingModalTab(currentTrackingModalActiveTab || 'cols');
    await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
    await loadTrackingOptionsModalData(currentTrackingModalDeptId);
}

function switchTrackingModalTab(tabKey) {
    currentTrackingModalActiveTab = tabKey;

    const btnCols = document.getElementById('tab-btn-worksheet-cols');
    const btnTypes = document.getElementById('tab-btn-content-types');
    const btnDepts = document.getElementById('tab-btn-tracking-depts');
    const btnHodSettings = document.getElementById('tab-btn-hod-settings');

    const secCols = document.getElementById('tracking-tab-section-cols');
    const secTypes = document.getElementById('tracking-tab-section-content-types');
    const secDepts = document.getElementById('tracking-tab-section-tracking-depts');
    const secHodSettings = document.getElementById('tracking-tab-section-hod-settings');

    // Reset button states
    [btnCols, btnTypes, btnDepts, btnHodSettings].forEach(b => {
        if (b) {
            b.className = 'btn btn-outline tracking-modal-tab-btn';
            b.style.fontWeight = '600';
        }
    });

    // Hide all sections first
    if (secCols) secCols.style.display = 'none';
    if (secTypes) secTypes.style.display = 'none';
    if (secDepts) secDepts.style.display = 'none';
    if (secHodSettings) secHodSettings.style.display = 'none';

    if (tabKey === 'cols') {
        if (btnCols) { btnCols.className = 'btn btn-primary tracking-modal-tab-btn'; btnCols.style.fontWeight = '700'; }
        if (secCols) secCols.style.display = 'flex';
        loadWorksheetColumnsModalData(currentTrackingModalDeptId);
    } else if (tabKey === 'content_types') {
        if (btnTypes) { btnTypes.className = 'btn btn-primary tracking-modal-tab-btn'; btnTypes.style.fontWeight = '700'; }
        if (secTypes) secTypes.style.display = 'flex';
        loadTrackingOptionsModalData(currentTrackingModalDeptId);
    } else if (tabKey === 'tracking_depts') {
        if (btnDepts) { btnDepts.className = 'btn btn-primary tracking-modal-tab-btn'; btnDepts.style.fontWeight = '700'; }
        if (secDepts) secDepts.style.display = 'flex';
        loadTrackingOptionsModalData(currentTrackingModalDeptId);
    } else if (tabKey === 'hod_settings') {
        if (btnHodSettings) { btnHodSettings.className = 'btn btn-primary tracking-modal-tab-btn'; btnHodSettings.style.fontWeight = '700'; }
        if (secHodSettings) secHodSettings.style.display = 'flex';
        loadHodSettingsModalData(currentTrackingModalDeptId);
    }
}

function toggleNewColumnOptionsInput(colType) {
    const row = document.getElementById('new-col-options-row');
    if (row) {
        row.style.display = (colType === 'select') ? 'block' : 'none';
    }
}

async function handleTrackingDeptSwitch(deptId) {
    currentTrackingModalDeptId = parseInt(deptId) || 2;
    await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
    await loadTrackingOptionsModalData(currentTrackingModalDeptId);
    await loadHodSettingsModalData(currentTrackingModalDeptId);
}

async function loadHodSettingsModalData(deptId) {
    const deptLabel = document.getElementById('hod-settings-dept-label');
    const hodLabel = document.getElementById('hod-settings-assigned-hod');
    const previewHodName = document.getElementById('preview-hod-name');
    const chkRequire = document.getElementById('setting-require-hod-check');
    const chkBlock = document.getElementById('setting-block-print-before-check');

    try {
        const res = await fetch(`api/tracking_options.php?action=get&department_id=${deptId}`);
        const data = await res.json();
        if (!data.success) return;

        if (deptLabel) deptLabel.textContent = data.department_name || 'Department';
        const hodSettings = data.hod_settings || {};
        const hodName = hodSettings.hod_name || 'HOD';

        if (hodLabel) hodLabel.textContent = `HOD: ${hodName}`;
        if (previewHodName) previewHodName.textContent = hodName;

        if (chkRequire) chkRequire.checked = (parseInt(hodSettings.require_hod_sheet_check) === 1);
        if (chkBlock) chkBlock.checked = (parseInt(hodSettings.block_print_before_hod_check) === 1);

    } catch (err) {
        console.error('Error loading HOD settings:', err);
    }
}

function handleHodCheckSettingChange(chk) {
    const chkBlock = document.getElementById('setting-block-print-before-check');
    if (!chk.checked && chkBlock) {
        chkBlock.checked = false;
    }
}

async function saveHodVerificationSettings() {
    const deptId = currentTrackingModalDeptId || (AppState.currentUser?.department_id || 2);
    const chkRequire = document.getElementById('setting-require-hod-check');
    const chkBlock = document.getElementById('setting-block-print-before-check');

    const requireCheck = chkRequire && chkRequire.checked ? 1 : 0;
    const blockPrint = chkBlock && chkBlock.checked ? 1 : 0;

    try {
        const res = await fetch('api/tracking_options.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'save_hod_settings',
                department_id: deptId,
                require_hod_sheet_check: requireCheck,
                block_print_before_hod_check: blockPrint
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast('Department verification & print rules saved successfully!', 'success');
            // Refresh active sheet so any print block / badges update immediately
            if (typeof loadSheetData === 'function') {
                const curEmpId = getActiveWorksheetEmpId();
                const curDate = AppState.selectedDate;
                loadSheetData(curEmpId, curDate);
            }
        } else {
            showToast(data.message || 'Failed to save settings', 'error');
        }
    } catch (err) {
        console.error('Error saving HOD settings:', err);
        showToast('Error communicating with server.', 'error');
    }
}

// ---------------------------------------------------------------------
// WORKSHEET COLUMNS BUILDER CRUD & REORDER
// ---------------------------------------------------------------------

function renderColumnTypeBadge(type) {
    if (type === 'select') return '<span class="badge" style="background: rgba(147, 51, 234, 0.1); color: #9333ea; font-size: 11px;">🔽 Dropdown</span>';
    if (type === 'link') return '<span class="badge" style="background: rgba(14, 165, 233, 0.1); color: #0284c7; font-size: 11px;">🔗 Link/URL</span>';
    if (type === 'number') return '<span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #d97706; font-size: 11px;">🔢 Number</span>';
    if (type === 'time') return '<span class="badge" style="background: rgba(16, 185, 129, 0.1); color: #059669; font-size: 11px;">🕒 Time</span>';
    return '<span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; font-size: 11px;">📝 Text</span>';
}

async function loadWorksheetColumnsModalData(deptId) {
    const listContainer = document.getElementById('worksheet-columns-list');
    const countBadge = document.getElementById('worksheet-columns-count-badge');
    const badge = document.getElementById('tracking-modal-dept-badge');

    if (listContainer) listContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 15px; font-size: 12px;">Loading columns...</div>';

    try {
        const res = await fetch(`api/worksheet_columns.php?action=get&all=1&department_id=${deptId}`);
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to load columns', 'error');
            return;
        }

        if (badge) badge.textContent = data.department_name || 'Department';

        const cols = data.columns || [];
        AppState.worksheetColumns = cols;
        AppState.worksheetColumnsDeptId = deptId;

        const visibleCount = cols.filter(c => c.is_visible).length;
        if (countBadge) countBadge.textContent = `${visibleCount} Active Columns (${cols.length} total)`;

        if (listContainer) {
            if (cols.length === 0) {
                listContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 15px; font-size: 12px;">No columns found. Resetting defaults...</div>';
            } else {
                listContainer.innerHTML = cols.map((col, idx) => `
                    <div class="worksheet-col-row" data-id="${col.id}" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); opacity: ${col.is_visible ? '1' : '0.55'}; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 280px; flex-wrap: wrap;">
                            <span class="badge" style="font-size: 11px; background: var(--primary); color: #fff; min-width: 22px; text-align: center;">#${idx + 1}</span>
                            ${renderColumnTypeBadge(col.column_type)}
                            <input type="text" class="input-control" value="${escapeHtml(col.column_label)}" style="flex: 1; min-width: 130px; max-width: 260px; font-weight: 700; font-size: 12.5px; padding: 4px 8px;" onkeydown="if(event.key==='Enter'){event.preventDefault();handleRenameWorksheetColumn(${col.id}, this.value, '${escapeHtml(col.column_label)}');}" onblur="handleRenameWorksheetColumn(${col.id}, this.value, '${escapeHtml(col.column_label)}')">
                            ${col.is_core ? '<span style="font-size: 10px; color: var(--text-muted); background: rgba(0,0,0,0.05); padding: 2px 6px; border-radius: 4px;">System</span>' : '<span style="font-size: 10px; color: var(--primary); background: var(--primary-light); padding: 2px 6px; border-radius: 4px;">Custom</span>'}
                            ${col.column_type === 'select' && !col.is_core ? `
                                <input type="text" class="input-control" placeholder="Choices: A, B, C" value="${escapeHtml((col.options || []).join(', '))}" style="flex: 1; min-width: 140px; font-size: 11.5px; padding: 4px 8px;" title="Comma-separated dropdown choices" onchange="handleUpdateColumnOptions(${col.id}, this.value)">
                            ` : ''}
                        </div>
                        <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                            <button type="button" 
                                    class="btn btn-outline" 
                                    style="padding: 3px 8px; font-size: 11px; font-weight: 700; ${col.editable_after_lock ? 'color: var(--success); border-color: rgba(16, 185, 129, 0.4); background: rgba(16, 185, 129, 0.08);' : 'color: var(--text-muted); border-color: var(--border-color);'}" 
                                    onclick="handleToggleWorksheetColumnPostLock(${col.id}, ${col.editable_after_lock ? 0 : 1})" 
                                    title="Toggle whether employees can edit this field after shift checkout (e.g. adding story URLs once published)">
                                ${col.editable_after_lock ? '🔓 Post-Checkout: Editable' : '🔒 Post-Checkout: Locked'}
                            </button>
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="handleMoveWorksheetColumn(${col.id}, 'left')" title="Move column Left (earlier)">◀ Left</button>
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="handleMoveWorksheetColumn(${col.id}, 'right')" title="Move column Right (later)">▶ Right</button>
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="handleToggleWorksheetColumnVisibility(${col.id}, ${col.is_visible ? 0 : 1})" title="${col.is_visible ? 'Hide column from worksheet' : 'Show column in worksheet'}">
                                ${col.is_visible ? '👁️ Hide' : '🚫 Show'}
                            </button>
                            ${!col.is_core ? `
                                <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; color: var(--danger, #ef4444); border-color: rgba(239,68,68,0.25);" onclick="handleDeleteWorksheetColumn(${col.id}, '${escapeHtml(col.column_label)}')" title="Delete custom column">🗑️</button>
                            ` : ''}
                        </div>
                    </div>
                `).join('');
            }
        }
    } catch (err) {
        console.error("Error loading columns data:", err);
        showToast("Error retrieving worksheet columns", "error");
    }
}

async function handleToggleWorksheetColumnPostLock(id, newState) {
    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_editable_after_lock',
                id: id,
                editable_after_lock: newState
            })
        });
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Failed to update rule', 'error');
            return;
        }

        showToast(data.message || 'Updated post-checkout rule', 'success');
        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hod' || hasPermission('can_inspect_sheets'));
            renderWorksheetTable(AppState.currentEntries || [], isAdmin || !AppState.isLocked);
        }
    } catch (err) {
        console.error("Error updating post-lock status:", err);
        showToast("Error updating post-lock status", "error");
    }
}
window.handleToggleWorksheetColumnPostLock = handleToggleWorksheetColumnPostLock;

async function handleWorksheetColumnAddSubmit(event) {
    if (event) event.preventDefault();

    const labelInput = document.getElementById('new-col-label');
    const typeSelect = document.getElementById('new-col-type');
    const optionsInput = document.getElementById('new-col-options-input');
    const editableAfterLockCheckbox = document.getElementById('new-col-editable-after-lock');

    if (!labelInput) return;
    const label = labelInput.value.trim();
    if (!label) {
        showToast("Please enter a column name", "warning");
        return;
    }

    const colType = typeSelect ? typeSelect.value : 'text';
    const options = (colType === 'select' && optionsInput) ? optionsInput.value.trim() : '';
    const editableAfterLock = (editableAfterLockCheckbox && editableAfterLockCheckbox.checked) ? 1 : 0;

    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'add',
                department_id: currentTrackingModalDeptId,
                column_label: label,
                column_type: colType,
                options: options,
                editable_after_lock: editableAfterLock
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to add column', 'error');
            return;
        }

        labelInput.value = '';
        if (optionsInput) optionsInput.value = '';
        if (editableAfterLockCheckbox) editableAfterLockCheckbox.checked = false;
        showToast(`Added column "${label}" successfully!`, 'success');

        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hod' || hasPermission('can_inspect_sheets'));
            renderWorksheetTable(AppState.currentEntries || [], isAdmin || !AppState.isLocked);
        }
    } catch (err) {
        console.error("Error adding column:", err);
        showToast("Error adding column", "error");
    }
}

async function handleRenameWorksheetColumn(id, newLabel, oldLabel) {
    const trimmed = (newLabel || '').trim();
    if (!trimmed || trimmed === oldLabel) return;

    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update',
                id: id,
                column_label: trimmed
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to rename column', 'error');
            return;
        }

        showToast(`Renamed column to "${trimmed}"`, 'success');
        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            renderWorksheetTable(AppState.currentEntries || [], true);
        }
    } catch (err) {
        console.error("Error renaming column:", err);
        showToast("Error renaming column", "error");
    }
}

async function handleUpdateColumnOptions(id, optionsStr) {
    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update',
                id: id,
                options: optionsStr
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast("Dropdown options updated", "success");
            await loadWorksheetColumns(currentTrackingModalDeptId, true);
            if (typeof renderWorksheetTable === 'function') {
                renderWorksheetTable(AppState.currentEntries || [], true);
            }
        }
    } catch (err) {
        console.error("Error updating options:", err);
    }
}

async function handleMoveWorksheetColumn(id, direction) {
    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'move',
                id: id,
                direction: direction
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Could not move column', 'error');
            return;
        }

        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            renderWorksheetTable(AppState.currentEntries || [], true);
        }
    } catch (err) {
        console.error("Error moving column:", err);
        showToast("Error moving column", "error");
    }
}

async function handleToggleWorksheetColumnVisibility(id, newVis) {
    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update',
                id: id,
                is_visible: newVis
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to update visibility', 'error');
            return;
        }

        showToast(newVis ? 'Column shown in worksheet' : 'Column hidden from worksheet', 'info');
        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            renderWorksheetTable(AppState.currentEntries || [], true);
        }
    } catch (err) {
        console.error("Error toggling column visibility:", err);
        showToast("Error updating visibility", "error");
    }
}

async function handleDeleteWorksheetColumn(id, label) {
    const confirmed = await showConfirmDialog({
        title: "Delete Custom Column",
        message: `Permanently delete custom column "${label}"?`,
        detail: "This column will no longer appear in worksheet tables for this department.",
        confirmText: "Delete Column",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/worksheet_columns.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete',
                id: id
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to delete column', 'error');
            return;
        }

        showToast(`Column "${label}" deleted`, 'success');
        await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
        await loadWorksheetColumns(currentTrackingModalDeptId, true);
        if (typeof renderWorksheetTable === 'function') {
            renderWorksheetTable(AppState.currentEntries || [], true);
        }
    } catch (err) {
        console.error("Error deleting column:", err);
        showToast("Error deleting column", "error");
    }
}

async function handleResetActiveTrackingTabDefaults() {
    if (currentTrackingModalActiveTab === 'cols') {
        const confirmed = await showConfirmDialog({
            title: "Reset Column Configuration",
            message: "Reset Worksheet Columns for this department to standard system defaults?",
            detail: "Custom column labels and ordering will be restored to default values.",
            confirmText: "Reset Columns",
            cancelText: "Cancel",
            type: "warning",
            icon: "🔄"
        });
        if (!confirmed) return;
        try {
            const res = await fetch('api/worksheet_columns.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'reset_defaults',
                    department_id: currentTrackingModalDeptId
                })
            });
            const data = await res.json();
            if (data.success) {
                showToast("Worksheet columns reset to defaults", "success");
                await loadWorksheetColumnsModalData(currentTrackingModalDeptId);
                await loadWorksheetColumns(currentTrackingModalDeptId, true);
                if (typeof renderWorksheetTable === 'function') {
                    renderWorksheetTable(AppState.currentEntries || [], true);
                }
            }
        } catch (e) {
            showToast("Failed to reset columns", "error");
        }
    } else {
        const confirmed = await showConfirmDialog({
            title: "Reset Tracking Options",
            message: "Reset Content Types and Tracking Desks for this department to system defaults?",
            detail: "Existing past entries will remain intact, and options list will revert to defaults.",
            confirmText: "Reset Options",
            cancelText: "Cancel",
            type: "warning",
            icon: "🔄"
        });
        if (!confirmed) return;
        try {
            const res = await fetch('api/tracking_options.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'reset_defaults',
                    department_id: currentTrackingModalDeptId
                })
            });
            const data = await res.json();
            if (data.success) {
                showToast("Tracking options reset to defaults", "success");
                await loadTrackingOptionsModalData(currentTrackingModalDeptId);
                await loadTrackingOptions(currentTrackingModalDeptId, true);
                refreshWorksheetDropdowns();
                loadReports();
            }
        } catch (e) {
            showToast("Failed to reset tracking options", "error");
        }
    }
}

// ---------------------------------------------------------------------
// CONTENT TYPES & TRACKING DESKS CRUD
// ---------------------------------------------------------------------

async function loadTrackingOptionsModalData(deptId) {
    const ctContainer = document.getElementById('tracking-content-types-list');
    const tdContainer = document.getElementById('tracking-depts-list');
    const badge = document.getElementById('tracking-modal-dept-badge');
    const ctCountBadge = document.getElementById('content-types-count-badge');
    const tdCountBadge = document.getElementById('tracking-depts-count-badge');

    if (ctContainer) ctContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 15px; font-size: 12px;">Loading...</div>';
    if (tdContainer) tdContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 15px; font-size: 12px;">Loading...</div>';

    try {
        const res = await fetch(`api/tracking_options.php?action=get&department_id=${deptId}`);
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to load tracking options', 'error');
            return;
        }

        if (badge) badge.textContent = data.department_name || 'Department';

        // Render Content Types
        const contentTypes = data.content_types || [];
        if (ctCountBadge) ctCountBadge.textContent = `${contentTypes.length} items`;
        if (ctContainer) {
            if (contentTypes.length === 0) {
                ctContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 16px; font-size: 12px;">No content types configured yet. Add one above!</div>';
            } else {
                ctContainer.innerHTML = contentTypes.map(item => `
                    <div class="tracking-item-row" data-id="${item.id}" style="display: flex; align-items: center; gap: 8px; padding: 7px 10px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                        <span style="font-size: 13px; color: var(--text-muted); user-select: none;">🎬</span>
                        <input type="text" class="input-control tracking-item-input" value="${escapeHtml(item.name)}" style="flex: 1; padding: 4px 8px; font-size: 12.5px; font-weight: 600;" onkeydown="if(event.key==='Enter'){event.preventDefault();handleTrackingOptionRename(${item.id}, this.value, '${escapeHtml(item.name)}');}">
                        <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="handleTrackingOptionRename(${item.id}, this.previousElementSibling.value, '${escapeHtml(item.name)}')" title="Save rename">💾 Save</button>
                        <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; color: var(--danger, #ef4444); border-color: rgba(239,68,68,0.25);" onclick="handleTrackingOptionDelete(${item.id}, '${escapeHtml(item.name)}')" title="Delete this option">🗑️</button>
                    </div>
                `).join('');
            }
        }

        // Render Tracking Departments / Desks
        const trackingDepts = data.tracking_departments || [];
        if (tdCountBadge) tdCountBadge.textContent = `${trackingDepts.length} items`;
        if (tdContainer) {
            if (trackingDepts.length === 0) {
                tdContainer.innerHTML = '<div style="text-align: center; color: var(--text-muted); padding: 16px; font-size: 12px;">No tracking desks configured yet. Add one above!</div>';
            } else {
                tdContainer.innerHTML = trackingDepts.map(item => `
                    <div class="tracking-item-row" data-id="${item.id}" style="display: flex; align-items: center; gap: 8px; padding: 7px 10px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                        <span style="font-size: 13px; color: var(--text-muted); user-select: none;">🏢</span>
                        <input type="text" class="input-control tracking-item-input" value="${escapeHtml(item.name)}" style="flex: 1; padding: 4px 8px; font-size: 12.5px; font-weight: 600;" onkeydown="if(event.key==='Enter'){event.preventDefault();handleTrackingOptionRename(${item.id}, this.value, '${escapeHtml(item.name)}');}">
                        <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="handleTrackingOptionRename(${item.id}, this.previousElementSibling.value, '${escapeHtml(item.name)}')" title="Save rename">💾 Save</button>
                        <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; color: var(--danger, #ef4444); border-color: rgba(239,68,68,0.25);" onclick="handleTrackingOptionDelete(${item.id}, '${escapeHtml(item.name)}')" title="Delete this option">🗑️</button>
                    </div>
                `).join('');
            }
        }

    } catch (err) {
        console.error("Error loading tracking options data:", err);
        showToast("Error retrieving tracking options", "error");
    }
}

async function handleTrackingOptionAddSubmit(event, optionType) {
    if (event) event.preventDefault();
    const inputId = (optionType === 'content_type') ? 'new-content-type-name' : 'new-tracking-dept-name';
    const input = document.getElementById(inputId);
    if (!input) return;

    const name = input.value.trim();
    if (!name) {
        showToast("Please enter an option name", "warning");
        return;
    }

    try {
        const res = await fetch('api/tracking_options.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'add',
                department_id: currentTrackingModalDeptId,
                option_type: optionType,
                option_name: name
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to add option', 'error');
            return;
        }

        input.value = '';
        showToast(`Added "${name}" successfully`, 'success');

        await loadTrackingOptionsModalData(currentTrackingModalDeptId);
        await loadTrackingOptions(currentTrackingModalDeptId, true);
        refreshWorksheetDropdowns();
        loadReports();
    } catch (err) {
        console.error("Error adding tracking option:", err);
        showToast("Error adding tracking option", "error");
    }
}

async function handleTrackingOptionRename(id, newName, oldName) {
    const trimmed = (newName || '').trim();
    if (!trimmed) {
        showToast("Option name cannot be empty", "warning");
        return;
    }
    if (trimmed.toLowerCase() === (oldName || '').toLowerCase()) {
        return; // No change
    }

    try {
        const res = await fetch('api/tracking_options.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update',
                id: id,
                option_name: trimmed,
                update_entries: true
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to update option', 'error');
            return;
        }

        const histMsg = data.history_updated_rows > 0 ? ` (${data.history_updated_rows} past entries synced)` : '';
        showToast(`Renamed to "${trimmed}"${histMsg}`, 'success');

        await loadTrackingOptionsModalData(currentTrackingModalDeptId);
        await loadTrackingOptions(currentTrackingModalDeptId, true);
        refreshWorksheetDropdowns();
        loadReports();
    } catch (err) {
        console.error("Error renaming tracking option:", err);
        showToast("Error renaming tracking option", "error");
    }
}

async function handleTrackingOptionDelete(id, name) {
    const confirmed = await showConfirmDialog({
        title: "Remove Tracking Option",
        message: `Remove "${name}" from tracking options?`,
        detail: "Existing past worksheet rows will remain unaffected.",
        confirmText: "Remove Option",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/tracking_options.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete',
                id: id
            })
        });
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || 'Failed to delete option', 'error');
            return;
        }

        showToast(`Removed "${name}" from tracking options`, 'success');

        await loadTrackingOptionsModalData(currentTrackingModalDeptId);
        await loadTrackingOptions(currentTrackingModalDeptId, true);
        refreshWorksheetDropdowns();
        loadReports();
    } catch (err) {
        console.error("Error deleting tracking option:", err);
        showToast("Error deleting tracking option", "error");
    }
}

function showExcuseLateModal({ empName = '', lateMinutes = 0, date = '' } = {}) {
    return new Promise((resolve) => {
        const existing = document.getElementById('excuse-late-dialog-overlay');
        if (existing) existing.remove();

        const m = parseInt(lateMinutes, 10) || 0;
        const durStr = m >= 60
            ? (m % 60 > 0 ? `${Math.floor(m / 60)}h ${m % 60}m` : `${Math.floor(m / 60)}h`)
            : (m > 0 ? `${m}m` : '');

        const metaParts = [];
        if (empName) metaParts.push(`<strong>${escapeHtml(empName)}</strong>`);
        if (durStr) metaParts.push(`<span style="color:#dc2626;font-weight:700;">Late ${escapeHtml(durStr)}</span>`);
        if (date) metaParts.push(`<span>${escapeHtml(date)}</span>`);

        const overlay = document.createElement('div');
        overlay.id = 'excuse-late-dialog-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;z-index:10060;background:rgba(15,23,42,0.48);backdrop-filter:blur(3px);display:flex;align-items:center;justify-content:center;padding:16px;';

        overlay.innerHTML = `
            <div role="dialog" aria-modal="true" style="width:100%;max-width:410px;background:var(--bg-card,#ffffff);border:1px solid var(--border-color,#e2e8f0);border-radius:14px;box-shadow:0 20px 45px rgba(15,23,42,0.22);overflow:hidden;animation:wsBreakMenuFade 0.14s ease-out;">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div style="font-size:15px;font-weight:800;color:var(--text-main,#0f172a);">Excuse Late Arrival</div>
                    <button type="button" id="excuse-late-close-x" style="background:transparent;border:none;color:var(--text-muted,#64748b);font-size:18px;line-height:1;cursor:pointer;padding:2px 6px;border-radius:6px;" aria-label="Close">&times;</button>
                </div>
                <form id="excuse-late-dialog-form" style="padding:16px 18px 18px;">
                    ${metaParts.length ? `<div style="font-size:12.5px;color:var(--text-muted,#64748b);margin-bottom:12px;display:flex;align-items:center;flex-wrap:wrap;gap:6px;">${metaParts.join('<span style="opacity:0.45;">•</span>')}</div>` : ''}
                    <input type="text" id="excuse-late-reason-input" class="input-control" autocomplete="off" placeholder="Type excuse here..." value="" style="width:100%;padding:10px 12px;font-size:13px;border-radius:9px;" />
                    <div style="display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:16px;">
                        <button type="button" id="excuse-late-cancel-btn" class="btn btn-outline" style="padding:7px 14px;font-size:12.5px;font-weight:600;">Cancel</button>
                        <button type="submit" class="btn btn-success" style="padding:7px 16px;font-size:12.5px;font-weight:700;">Excuse Late</button>
                    </div>
                </form>
            </div>
        `;

        document.body.appendChild(overlay);
        const inputEl = overlay.querySelector('#excuse-late-reason-input');
        const formEl = overlay.querySelector('#excuse-late-dialog-form');

        let settled = false;
        const cleanup = (val) => {
            if (settled) return;
            settled = true;
            document.removeEventListener('keydown', onKey);
            overlay.remove();
            resolve(val);
        };
        const onKey = (e) => {
            if (e.key === 'Escape') cleanup(null);
        };
        document.addEventListener('keydown', onKey);

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) cleanup(null);
        });
        overlay.querySelector('#excuse-late-close-x').addEventListener('click', () => cleanup(null));
        overlay.querySelector('#excuse-late-cancel-btn').addEventListener('click', () => cleanup(null));
        formEl.addEventListener('submit', (e) => {
            e.preventDefault();
            cleanup(inputEl ? inputEl.value : '');
        });

        setTimeout(() => {
            if (inputEl) inputEl.focus();
        }, 30);
    });
}
window.showExcuseLateModal = showExcuseLateModal;

async function handleExcuseLate(empId, date, empName, lateMinutes) {
    const reason = await showExcuseLateModal({ empName, lateMinutes, date });
    if (reason === null) return;

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'excuse_late',
                employee_id: empId,
                date: date,
                reason: reason.trim() || 'Approved by supervisor'
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Late arrival excused for ${empName}!`, "success");
            if (typeof loadLiveAttendance === 'function' && document.getElementById('live-attendance-tbody')) {
                loadLiveAttendance();
            }
            if (typeof loadDailyWorksheet === 'function' && document.getElementById('worksheet-table-body')) {
                loadDailyWorksheet(false);
            }
        } else {
            showToast(data.message || "Failed to excuse late arrival.", "error");
        }
    } catch (e) {
        showToast("Error updating attendance status.", "error");
    }
}

// Auto-initialize live attendance and background live poller
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('live-attendance-tbody')) {
        loadLiveAttendance(false);
        startLiveRosterPoller();
    }
});


