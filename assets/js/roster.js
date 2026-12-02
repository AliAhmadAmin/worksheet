/**
 * Duty Roster Management & Temporary Date-Range Shift Overrides
 * Discover Pakistan UHD TV Network
 */

let currentRosterData = null;

function formatRosterOverrideRange(startDate, endDate) {
    const fmt = (iso) => {
        if (!iso) return '';
        const [y, m, d] = iso.split('-').map(Number);
        const dt = new Date(y, m - 1, d);
        if (isNaN(dt.getTime())) return iso;
        return dt.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
    };
    if (!startDate) return '';
    if (!endDate || startDate === endDate) return fmt(startDate);
    return `${fmt(startDate)} – ${fmt(endDate)}`;
}

async function loadDutyRoster() {
    const monthPicker = document.getElementById('roster-month-picker');
    const deptSelect = document.getElementById('roster-dept-select');
    const container = document.getElementById('roster-tables-container');
    const searchInput = document.getElementById('roster-staff-search');

    const month = monthPicker ? monthPicker.value : new Date().toISOString().slice(0, 7);
    const deptId = deptSelect ? deptSelect.value : 2;
    if (searchInput) searchInput.value = '';

    if (container) {
        container.innerHTML = `
            <div style="text-align: center; padding: 40px; color: var(--text-muted);">
                <div class="spinner" style="margin: 0 auto 12px; width: 28px; height: 28px; border: 3px solid rgba(16, 185, 129, 0.2); border-top-color: #10b981; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>
                <p style="margin: 0; font-size: 13px;">Loading duty roster for ${escapeHtml(month)}...</p>
            </div>
        `;
    }

    try {
        const res = await fetch(`api/roster.php?action=get_roster&month=${encodeURIComponent(month)}&department_id=${encodeURIComponent(deptId)}`);
        const json = await res.json();

        if (!json.success) {
            if (container) {
                container.innerHTML = `<div class="alert alert-danger" style="margin: 20px;">${escapeHtml(json.message || 'Failed to load roster.')}</div>`;
            }
            return;
        }

        currentRosterData = json;
        renderDutyRoster(json);
    } catch (err) {
        console.error('Failed to load duty roster:', err);
        if (container) {
            container.innerHTML = `<div class="alert alert-danger" style="margin: 20px;">Network error loading duty roster. Please try again.</div>`;
        }
    }
}

function renderDutyRoster(data) {
    const container = document.getElementById('roster-tables-container');
    const docTitle = document.getElementById('roster-document-title');
    const metaSubtitle = document.getElementById('roster-meta-subtitle');
    const hodSigTitle = document.getElementById('roster-hod-sig-title');
    const offsChip = document.getElementById('roster-configured-offs-chip');

    if (!container) return;

    const [year, monthNum] = (data.month || '').split('-');
    const monthDate = new Date(parseInt(year, 10), parseInt(monthNum, 10) - 1, 1);
    const monthName = !isNaN(monthDate.getTime())
        ? monthDate.toLocaleString('en-US', { month: 'short' }).toUpperCase()
        : data.month;

    let deptNameUpper = (data.department_name || 'DEPARTMENT').toUpperCase();
    if (deptNameUpper === 'DIGITAL MEDIA') deptNameUpper = 'DIGITAL';

    const items = data.items || [];
    const overrides = data.overrides || [];

    if (docTitle) {
        docTitle.textContent = `${deptNameUpper} DUTY ROSTER (${monthName} ${year})`;
    }
    if (metaSubtitle) {
        metaSubtitle.textContent = `Official Monthly Shift Timings & Weekly Off Allocations • ${items.length} Team Member${items.length === 1 ? '' : 's'}${overrides.length > 0 ? ` • ${overrides.length} Temp Override${overrides.length === 1 ? '' : 's'}` : ''}`;
    }
    if (hodSigTitle) {
        hodSigTitle.textContent = `HOD ${(data.department_name || 'DEPARTMENT').toUpperCase()}`;
    }

    // Group items by team & calculate KPIs
    const teamGroups = {};
    let morningCount = 0;
    let afternoonCount = 0;
    let nightCount = 0;

    items.forEach(item => {
        const tName = item.team_name || 'General Staff';
        if (!teamGroups[tName]) teamGroups[tName] = [];
        teamGroups[tName].push(item);

        const shiftStr = (item.shift_timing || '').toUpperCase();
        if (shiftStr.includes('OFF')) {
            // OFF
        } else if (shiftStr.includes('10:00 PM') || shiftStr.includes('11:00 PM') || shiftStr.includes('12:00 AM TO') || shiftStr.startsWith('12:00 AM')) {
            nightCount++;
        } else if (shiftStr.includes('AM TO') || shiftStr.startsWith('8:') || shiftStr.startsWith('9:') || shiftStr.startsWith('10:') || shiftStr.startsWith('08:') || shiftStr.startsWith('09:')) {
            morningCount++;
        } else {
            afternoonCount++;
        }
    });

    const configuredOffsCount = items.filter(i => i.weekly_off).length;
    const totalStaffEl = document.getElementById('stat-total-staff');
    const mornEl = document.getElementById('stat-morning-shifts');
    const aftEl = document.getElementById('stat-afternoon-shifts');
    const nightEl = document.getElementById('stat-night-shifts');
    const ovStatEl = document.getElementById('stat-temp-overrides');

    if (totalStaffEl) totalStaffEl.textContent = items.length;
    if (mornEl) mornEl.textContent = morningCount;
    if (aftEl) aftEl.textContent = afternoonCount;
    if (nightEl) nightEl.textContent = nightCount;
    if (ovStatEl) ovStatEl.textContent = overrides.length;
    if (offsChip) offsChip.textContent = `${configuredOffsCount} weekly off${configuredOffsCount === 1 ? '' : 's'} set`;

    const shiftPresets = [
        '8:00 AM TO 4:00 PM',
        '9:00 AM TO 5:00 PM',
        '10:00 AM TO 6:00 PM',
        '12:00 PM TO 8:00 PM',
        '1:00 PM TO 9:00 PM',
        '2:00 PM TO 10:00 PM',
        '2:00 PM TO 12:00 AM',
        '3:00 PM TO 11:00 PM',
        '4:00 PM TO 12:00 AM',
        '6:00 PM TO 2:00 AM',
        '10:00 PM TO 6:00 AM',
        '11:00 PM TO 7:00 AM',
        '12:00 AM TO 8:00 AM',
        'Flexible Hours',
        'OFF'
    ];

    const weeklyOffOptions = [
        'Sunday',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
        'Once in Month',
        'Friday & Saturday',
        'Saturday & Sunday'
    ];

    const canEdit = Boolean(data.can_edit);
    let html = '';
    let overallSr = 1;

    if (items.length === 0) {
        html = `
            <div style="text-align: center; padding: 40px 20px; color: var(--text-muted); border: 1px dashed var(--border-color); border-radius: var(--radius-md);">
                <div style="font-size: 30px; margin-bottom: 8px;">📅</div>
                <div style="font-weight: 700; font-size: 14px; color: var(--text-main);">No Active Staff Found in This Department</div>
                <div style="font-size: 12px; margin-top: 4px;">Select another department from the dropdown above to view or edit its roster.</div>
            </div>
        `;
    } else {
        for (const [teamName, teamMembers] of Object.entries(teamGroups)) {
            html += `
                <div class="roster-team-block" style="margin-bottom: 20px;">
                    <div style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-left: 4px solid var(--primary); padding: 7px 14px; font-weight: 800; font-size: 12.5px; color: var(--text-main); text-transform: uppercase; letter-spacing: 0.45px; border-radius: 6px; margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between;">
                        <span>👥 ${escapeHtml(teamName)}</span>
                        <span style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: none;">${teamMembers.length} staff</span>
                    </div>

                    <div class="table-responsive">
                        <table class="interactive-table roster-table" style="width: 100%; margin: 0;">
                            <thead>
                                <tr>
                                    <th style="width: 44px; text-align: center;">Sr.</th>
                                    <th style="width: 24%; min-width: 175px;">Employee</th>
                                    <th style="width: 19%; min-width: 145px;">Designation</th>
                                    <th style="width: 29%; min-width: 215px;">Monthly Shift Timing</th>
                                    <th style="width: 17%; min-width: 140px;">Weekly Off</th>
                                    ${canEdit ? `<th class="no-print" style="width: 11%; min-width: 105px; text-align: center;">Temp Shift</th>` : ''}
                                </tr>
                            </thead>
                            <tbody>
            `;

            teamMembers.forEach(emp => {
                const currentShift = emp.shift_timing || '10:00 AM TO 6:00 PM';
                const currentOff = emp.weekly_off || 'Sunday';
                const empOverrides = emp.overrides || [];
                const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
                const avatarHtml = emp.avatar
                    ? `<img src="${escapeHtml(emp.avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width:28px;height:28px;font-size:11px;flex-shrink:0;\\'>${escapeHtml(initial)}</div>';">`
                    : `<div class="user-avatar" style="width: 28px; height: 28px; font-size: 11px; flex-shrink: 0;">${escapeHtml(initial)}</div>`;
                const codeChip = emp.emp_code
                    ? `<span style="font-size: 10px; font-weight: 700; color: var(--primary); background: rgba(16, 185, 129, 0.1); padding: 1px 5px; border-radius: 4px; margin-left: 5px;">${escapeHtml(emp.emp_code)}</span>`
                    : '';

                const overridesBadgesHtml = empOverrides.length > 0 ? `
                    <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px;">
                        ${empOverrides.map(ov => {
                            const rangeLabel = formatRosterOverrideRange(ov.start_date, ov.end_date);
                            const tip = ov.reason ? `${rangeLabel}: ${ov.shift_timing} — ${ov.reason}` : `${rangeLabel}: ${ov.shift_timing}`;
                            return `
                                <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 10px; font-size: 10.5px; font-weight: 700; background: rgba(124, 58, 237, 0.09); color: #6d28d9; border: 1px solid rgba(124, 58, 237, 0.25);" title="${escapeHtml(tip)}">
                                    <span ${canEdit ? `style="cursor: pointer;" onclick="openShiftOverrideModal(${emp.employee_id}, ${ov.id})"` : ''}>🔄 ${escapeHtml(rangeLabel)}: <b>${escapeHtml(ov.shift_timing)}</b></span>
                                    ${canEdit ? `<button type="button" class="no-print" onclick="deleteShiftOverride(${ov.id})" style="background: none; border: none; color: #dc2626; cursor: pointer; font-weight: 800; padding: 0 2px; line-height: 1; font-size: 12px;" title="Remove temporary shift">&times;</button>` : ''}
                                </span>
                            `;
                        }).join('')}
                    </div>
                ` : '';

                const searchIndex = `${emp.name || ''} ${emp.emp_code || ''} ${emp.designation || ''} ${currentShift} ${currentOff} ${teamName}`.toLowerCase();

                html += `
                    <tr class="roster-row" data-emp-id="${emp.employee_id}" data-team-id="${emp.team_id || 0}" data-notes="${escapeHtml(emp.notes || '')}" data-search="${escapeHtml(searchIndex)}">
                        <td style="text-align: center; font-weight: 700; color: var(--text-muted); font-size: 12px;">
                            ${overallSr++}
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                ${avatarHtml}
                                <div style="font-weight: 700; font-size: 13px; color: var(--text-main); white-space: nowrap;">
                                    ${escapeHtml(emp.name)}${codeChip}
                                </div>
                            </div>
                        </td>
                        <td>
                            ${canEdit ? `
                                <input type="text" class="input-control roster-desig-input" value="${escapeHtml(emp.designation || '')}" style="padding: 5px 9px; font-size: 12px; width: 100%;" placeholder="Designation">
                            ` : `
                                <span style="font-size: 12.5px; color: var(--text-muted);">${escapeHtml(emp.designation || 'Staff')}</span>
                            `}
                        </td>
                        <td>
                            ${canEdit ? `
                                <input type="text" class="input-control roster-shift-input" list="shift-preset-list" value="${escapeHtml(currentShift)}" style="padding: 5px 9px; font-size: 12px; font-weight: 700; width: 100%;" placeholder="e.g. 10:00 AM TO 6:00 PM">
                            ` : `
                                <span style="display: inline-block; background: rgba(14, 165, 233, 0.1); color: #0284c7; border: 1px solid rgba(14, 165, 233, 0.25); font-weight: 700; font-size: 11.5px; padding: 3px 8px; border-radius: 10px;">
                                    ⏱️ ${escapeHtml(currentShift)}
                                </span>
                            `}
                            ${overridesBadgesHtml}
                        </td>
                        <td>
                            ${canEdit ? `
                                <select class="input-control roster-off-select" style="padding: 5px 9px; font-size: 12px; font-weight: 600; width: 100%;">
                                    ${weeklyOffOptions.map(opt => `
                                        <option value="${escapeHtml(opt)}" ${opt.toLowerCase() === currentOff.toLowerCase() ? 'selected' : ''}>
                                            ${escapeHtml(opt)}
                                        </option>
                                    `).join('')}
                                </select>
                            ` : `
                                <span style="display: inline-block; background: rgba(16, 185, 129, 0.1); color: #059669; border: 1px solid rgba(16, 185, 129, 0.25); font-weight: 700; font-size: 11.5px; padding: 3px 8px; border-radius: 10px;">
                                    🏖️ ${escapeHtml(currentOff)}
                                </span>
                            `}
                        </td>
                        ${canEdit ? `
                            <td class="no-print" style="text-align: center; white-space: nowrap;">
                                <button type="button" class="btn btn-outline" style="padding: 4px 9px; font-size: 11px; font-weight: 700; color: #7c3aed; border-color: rgba(124, 58, 237, 0.35); background: rgba(124, 58, 237, 0.05); white-space: nowrap;" onclick="openShiftOverrideModal(${emp.employee_id})" title="Schedule temporary 1–2 day shift for ${escapeHtml(emp.name)}">
                                    🔄 + Shift
                                </button>
                            </td>
                        ` : ''}
                    </tr>
                `;
            });

            html += `
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }
    }

    html += `
        <datalist id="shift-preset-list">
            ${shiftPresets.map(s => `<option value="${escapeHtml(s)}"></option>`).join('')}
        </datalist>
    `;

    container.innerHTML = html;
    renderRosterOverridesSummary(overrides, canEdit);
}

function renderRosterOverridesSummary(overrides, canEdit) {
    const box = document.getElementById('roster-overrides-summary-container');
    if (!box) return;

    if (!overrides || overrides.length === 0) {
        if (canEdit) {
            box.style.display = 'block';
            box.innerHTML = `
                <div class="no-print" style="padding: 11px 15px; background: rgba(124, 58, 237, 0.04); border: 1px dashed rgba(124, 58, 237, 0.28); border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                    <div style="font-size: 12px; color: var(--text-muted);">
                        <b style="color: #6d28d9;">🔄 Temporary Shift Overrides:</b> Need an employee on a different timing for 1–2 days (e.g. Sat–Sun <b>8:00 AM TO 4:00 PM</b>) without changing their monthly roster?
                    </div>
                    <button type="button" class="btn btn-outline" style="padding: 5px 11px; font-size: 11.5px; font-weight: 700; color: #7c3aed; border-color: rgba(124, 58, 237, 0.4); background: var(--bg-card);" onclick="openShiftOverrideModal()">
                        + Schedule Temp Shift
                    </button>
                </div>
            `;
        } else {
            box.style.display = 'none';
            box.innerHTML = '';
        }
        return;
    }

    box.style.display = 'block';
    box.innerHTML = `
        <div style="border: 1px solid rgba(124, 58, 237, 0.25); border-radius: var(--radius-md); overflow: hidden; background: var(--bg-card);">
            <div style="background: rgba(124, 58, 237, 0.07); padding: 8px 14px; border-bottom: 1px solid rgba(124, 58, 237, 0.18); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                <span style="font-size: 12px; font-weight: 800; color: #6d28d9; text-transform: uppercase; letter-spacing: 0.4px;">
                    🔄 Temporary Date-Specific Shift Overrides (${overrides.length})
                </span>
                <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">Auto-synced with Attendance &amp; Late Calculation</span>
            </div>
            <div class="table-responsive">
                <table class="interactive-table" style="width: 100%; margin: 0; font-size: 12.5px;">
                    <thead>
                        <tr>
                            <th style="width: 24%;">Employee</th>
                            <th style="width: 22%;">Effective Dates</th>
                            <th style="width: 20%;">Temporary Shift</th>
                            <th style="width: 24%;">Reason / Note</th>
                            ${canEdit ? `<th class="no-print" style="width: 10%; text-align: center;">Action</th>` : ''}
                        </tr>
                    </thead>
                    <tbody>
                        ${overrides.map(ov => `
                            <tr>
                                <td style="font-weight: 700; color: var(--text-main);">
                                    ${escapeHtml(ov.employee_name || 'Employee')}
                                    ${ov.employee_designation ? `<div style="font-size: 11px; font-weight: 500; color: var(--text-muted);">${escapeHtml(ov.employee_designation)}</div>` : ''}
                                </td>
                                <td style="font-weight: 700; color: #6d28d9; white-space: nowrap;">
                                    ${escapeHtml(formatRosterOverrideRange(ov.start_date, ov.end_date))}
                                    <div style="font-size: 10.5px; font-weight: 500; color: var(--text-muted);">${escapeHtml(ov.start_date)}${ov.end_date && ov.end_date !== ov.start_date ? ' → ' + escapeHtml(ov.end_date) : ''}</div>
                                </td>
                                <td>
                                    <span style="display: inline-block; padding: 3px 8px; border-radius: 10px; font-size: 11px; font-weight: 700; background: rgba(124, 58, 237, 0.1); color: #6d28d9; border: 1px solid rgba(124, 58, 237, 0.25); white-space: nowrap;">
                                        ⏱️ ${escapeHtml(ov.shift_timing)}
                                    </span>
                                </td>
                                <td style="font-size: 12px; color: var(--text-muted);">${escapeHtml(ov.reason || '—')}</td>
                                ${canEdit ? `
                                    <td class="no-print" style="text-align: center; white-space: nowrap;">
                                        <button type="button" class="btn btn-outline" style="padding: 3px 7px; font-size: 11px; font-weight: 600; margin-right: 4px;" onclick="openShiftOverrideModal(${ov.employee_id}, ${ov.id})" title="Edit override">✏️</button>
                                        <button type="button" class="btn-icon-del" style="padding: 3px 6px;" onclick="deleteShiftOverride(${ov.id})" title="Remove override">🗑️</button>
                                    </td>
                                ` : ''}
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

function filterRosterRows(query) {
    const q = String(query || '').toLowerCase().trim();
    const blocks = document.querySelectorAll('.roster-team-block');
    blocks.forEach(block => {
        const rows = block.querySelectorAll('.roster-row');
        let visibleInBlock = 0;
        rows.forEach(row => {
            const hay = row.getAttribute('data-search') || '';
            const match = !q || hay.includes(q);
            row.style.display = match ? '' : 'none';
            if (match) visibleInBlock++;
        });
        block.style.display = visibleInBlock > 0 ? '' : 'none';
    });
}
window.filterRosterRows = filterRosterRows;

// ===== Searchable Employee Picker for Temp Shift Override Modal =====
function renderRosterOvEmpDropdownList(searchQuery = '') {
    const listEl = document.getElementById('roster-ov-emp-dropdown-list');
    if (!listEl) return;

    const employees = (currentRosterData && currentRosterData.items) ? currentRosterData.items : [];
    const selectedId = String(document.getElementById('roster-ov-emp-id')?.value || '');
    const q = String(searchQuery || '').toLowerCase().trim();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');

    const matches = employees.filter(emp => {
        if (!q) return true;
        const name = (emp.name || '').toLowerCase();
        const code = (emp.emp_code || '').toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const desig = (emp.designation || '').toLowerCase();
        const team = (emp.team_name || '').toLowerCase();
        return name.includes(q) || code.includes(q) || (cleanQ && cleanCode.includes(cleanQ)) || desig.includes(q) || team.includes(q);
    });

    if (matches.length === 0) {
        listEl.innerHTML = `<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching staff in this department</div>`;
        return;
    }

    listEl.innerHTML = '';
    matches.slice(0, 80).forEach(emp => {
        const isSelected = String(emp.employee_id) === selectedId;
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
                <div style="font-size: 11px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(emp.designation || 'Staff')} • Usual: ${escapeHtml(emp.shift_timing || '10:00 AM TO 6:00 PM')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-weight: 800; font-size: 13px;">✓</span>' : ''}
        `;
        item.onclick = () => selectRosterOvEmployee(emp.employee_id, true);
        listEl.appendChild(item);
    });
}

function selectRosterOvEmployee(empId, closeMenu = true) {
    const hiddenInput = document.getElementById('roster-ov-emp-id');
    const selectedLabel = document.getElementById('roster-ov-emp-selected-name');
    const avatarEl = document.getElementById('roster-ov-emp-avatar');
    const usualEl = document.getElementById('roster-ov-usual-shift');
    const menu = document.getElementById('roster-ov-emp-dropdown-menu');

    const employees = (currentRosterData && currentRosterData.items) ? currentRosterData.items : [];
    const emp = employees.find(e => String(e.employee_id) === String(empId)) || null;

    if (hiddenInput) hiddenInput.value = emp ? emp.employee_id : '';
    if (selectedLabel) {
        if (emp) {
            const codePart = emp.emp_code ? `[${emp.emp_code}] ` : '';
            selectedLabel.textContent = `${codePart}${emp.name} (${emp.designation || 'Staff'})`;
        } else {
            selectedLabel.textContent = '-- Select Employee --';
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
    if (usualEl) {
        if (emp) {
            usualEl.style.display = 'block';
            usualEl.innerHTML = `Usual monthly schedule: <b>${escapeHtml(emp.shift_timing || '10:00 AM TO 6:00 PM')}</b> (Off: <b>${escapeHtml(emp.weekly_off || 'Sunday')}</b>)`;
        } else {
            usualEl.style.display = 'none';
        }
    }
    if (closeMenu && menu) menu.style.display = 'none';
}

function toggleRosterOvEmpDropdown() {
    const menu = document.getElementById('roster-ov-emp-dropdown-menu');
    const input = document.getElementById('roster-ov-emp-search-input');
    if (!menu) return;
    if (menu.style.display === 'block') {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            renderRosterOvEmpDropdownList('');
            setTimeout(() => input.focus(), 30);
        }
    }
}

function filterRosterOvEmpDropdown(val) {
    renderRosterOvEmpDropdownList(val);
}

window.toggleRosterOvEmpDropdown = toggleRosterOvEmpDropdown;
window.filterRosterOvEmpDropdown = filterRosterOvEmpDropdown;
window.selectRosterOvEmployee = selectRosterOvEmployee;

if (!window._rosterOvOutsideClickBound) {
    window._rosterOvOutsideClickBound = true;
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('roster-ov-emp-search-wrapper');
        const menu = document.getElementById('roster-ov-emp-dropdown-menu');
        if (wrapper && menu && menu.style.display === 'block' && !wrapper.contains(e.target)) {
            menu.style.display = 'none';
        }
    });
}

function _toIsoDate(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function applyRosterOverrideQuickDates(mode) {
    const startEl = document.getElementById('roster-ov-start-date');
    const endEl = document.getElementById('roster-ov-end-date');
    if (!startEl || !endEl) return;

    const now = new Date();
    let s = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    let e = new Date(s);

    if (mode === 'tomorrow') {
        s.setDate(s.getDate() + 1);
        e = new Date(s);
    } else if (mode === 'weekend') {
        const dow = s.getDay();
        const daysToSat = (6 - dow + 7) % 7;
        s.setDate(s.getDate() + daysToSat);
        e = new Date(s);
        e.setDate(e.getDate() + 1);
    } else if (mode === 'next2') {
        s.setDate(s.getDate() + 1);
        e = new Date(s);
        e.setDate(e.getDate() + 1);
    }

    startEl.value = _toIsoDate(s);
    endEl.value = _toIsoDate(e);
}
window.applyRosterOverrideQuickDates = applyRosterOverrideQuickDates;

function syncRosterOverrideEndDate() {
    const startEl = document.getElementById('roster-ov-start-date');
    const endEl = document.getElementById('roster-ov-end-date');
    if (startEl && endEl && (!endEl.value || endEl.value < startEl.value)) {
        endEl.value = startEl.value;
    }
}
window.syncRosterOverrideEndDate = syncRosterOverrideEndDate;

function setRosterOverrideShift(shiftStr) {
    const el = document.getElementById('roster-ov-shift');
    if (el) el.value = shiftStr;
}
window.setRosterOverrideShift = setRosterOverrideShift;

function openShiftOverrideModal(empId = null, overrideId = null) {
    if (!currentRosterData || !currentRosterData.items || currentRosterData.items.length === 0) {
        if (typeof showToast === 'function') showToast('No staff loaded for this department.', 'error');
        return;
    }

    const idEl = document.getElementById('roster-ov-id');
    const titleEl = document.getElementById('roster-ov-modal-title');
    const startEl = document.getElementById('roster-ov-start-date');
    const endEl = document.getElementById('roster-ov-end-date');
    const shiftEl = document.getElementById('roster-ov-shift');
    const reasonEl = document.getElementById('roster-ov-reason');
    const menu = document.getElementById('roster-ov-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    let existingOv = null;
    if (overrideId && currentRosterData.overrides) {
        existingOv = currentRosterData.overrides.find(o => String(o.id) === String(overrideId)) || null;
    }

    if (existingOv) {
        if (idEl) idEl.value = existingOv.id;
        if (titleEl) titleEl.innerHTML = '✏️ Edit Temporary Shift Override';
        selectRosterOvEmployee(existingOv.employee_id, false);
        if (startEl) startEl.value = existingOv.start_date;
        if (endEl) endEl.value = existingOv.end_date;
        if (shiftEl) shiftEl.value = existingOv.shift_timing;
        if (reasonEl) reasonEl.value = existingOv.reason || '';
    } else {
        if (idEl) idEl.value = '';
        if (titleEl) titleEl.innerHTML = '🔄 Temporary Shift Override';
        const targetEmpId = empId || currentRosterData.items[0].employee_id;
        selectRosterOvEmployee(targetEmpId, false);
        applyRosterOverrideQuickDates('tomorrow');
        if (shiftEl) shiftEl.value = '8:00 AM TO 4:00 PM';
        if (reasonEl) reasonEl.value = '';
    }

    renderRosterOvEmpDropdownList('');
    openModal('roster-override-modal');
}
window.openShiftOverrideModal = openShiftOverrideModal;

async function handleSaveShiftOverride(e) {
    if (e) e.preventDefault();
    if (!currentRosterData) return;

    const overrideId = document.getElementById('roster-ov-id')?.value || '';
    const empId = document.getElementById('roster-ov-emp-id')?.value || '';
    const startDate = document.getElementById('roster-ov-start-date')?.value || '';
    const endDate = document.getElementById('roster-ov-end-date')?.value || '';
    const shiftTiming = document.getElementById('roster-ov-shift')?.value.trim() || '';
    const reason = document.getElementById('roster-ov-reason')?.value.trim() || '';

    if (!empId || !startDate || !endDate || !shiftTiming) {
        if (typeof showToast === 'function') showToast('Please select an employee, date range, and shift timing.', 'error');
        return;
    }
    if (endDate < startDate) {
        if (typeof showToast === 'function') showToast('To Date cannot be earlier than From Date.', 'error');
        return;
    }

    const submitBtn = document.getElementById('roster-ov-submit-btn');
    const origText = submitBtn ? submitBtn.innerHTML : '💾 Save Temp Shift';
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '⏳ Saving...';
    }

    try {
        const res = await fetch('api/roster.php?action=save_override', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                override_id: overrideId ? parseInt(overrideId, 10) : 0,
                department_id: currentRosterData.department_id,
                employee_id: parseInt(empId, 10),
                start_date: startDate,
                end_date: endDate,
                shift_timing: shiftTiming,
                reason: reason
            })
        });
        const json = await res.json();
        if (json.success) {
            if (typeof showToast === 'function') showToast(json.message || 'Temporary shift saved!', 'success');
            closeModal('roster-override-modal');
            loadDutyRoster();
        } else {
            if (typeof showToast === 'function') showToast(json.message || 'Failed to save shift override.', 'error');
        }
    } catch (err) {
        console.error('Error saving shift override:', err);
        if (typeof showToast === 'function') showToast('Network error saving temporary shift.', 'error');
    } finally {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origText;
        }
    }
}
window.handleSaveShiftOverride = handleSaveShiftOverride;

async function deleteShiftOverride(overrideId) {
    if (!overrideId) return;
    if (!confirm('Remove this temporary shift override? Attendance on those dates will revert to the regular monthly shift.')) {
        return;
    }

    try {
        const res = await fetch('api/roster.php?action=delete_override', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ override_id: overrideId })
        });
        const json = await res.json();
        if (json.success) {
            if (typeof showToast === 'function') showToast('Temporary shift override removed.', 'success');
            loadDutyRoster();
        } else {
            if (typeof showToast === 'function') showToast(json.message || 'Could not remove override.', 'error');
        }
    } catch (err) {
        console.error('Error deleting override:', err);
        if (typeof showToast === 'function') showToast('Network error removing shift override.', 'error');
    }
}
window.deleteShiftOverride = deleteShiftOverride;

// ===== Monthly Roster Save & Copy =====
async function saveDutyRoster() {
    if (!currentRosterData) return;

    const btnSave = document.getElementById('btn-save-roster');
    const originalText = btnSave ? btnSave.innerHTML : '💾 Save Roster';
    if (btnSave) {
        btnSave.disabled = true;
        btnSave.innerHTML = '⏳ Saving...';
    }

    const rows = document.querySelectorAll('.roster-row');
    const items = [];

    rows.forEach(row => {
        const empId = parseInt(row.getAttribute('data-emp-id'), 10);
        const desigInput = row.querySelector('.roster-desig-input');
        const shiftInput = row.querySelector('.roster-shift-input');
        const offSelect = row.querySelector('.roster-off-select');

        items.push({
            employee_id: empId,
            designation: desigInput ? desigInput.value.trim() : '',
            shift_timing: shiftInput ? shiftInput.value.trim() : '10:00 AM TO 6:00 PM',
            weekly_off: offSelect ? offSelect.value.trim() : 'Sunday',
            notes: row.getAttribute('data-notes') || ''
        });
    });

    try {
        const res = await fetch('api/roster.php?action=save_roster', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                month: currentRosterData.month,
                department_id: currentRosterData.department_id,
                items: items
            })
        });

        const json = await res.json();
        if (json.success) {
            if (typeof showToast === 'function') {
                showToast(`✅ Duty Roster for ${currentRosterData.month} saved! (${json.saved_count} staff)`, 'success');
            } else {
                alert('✅ Duty Roster saved successfully!');
            }
            loadDutyRoster();
        } else {
            alert('Failed to save roster: ' + (json.message || 'Unknown error'));
        }
    } catch (err) {
        console.error('Error saving roster:', err);
        alert('Network error while saving roster.');
    } finally {
        if (btnSave) {
            btnSave.disabled = false;
            btnSave.innerHTML = originalText;
        }
    }
}

async function copyPreviousMonthRoster() {
    if (!currentRosterData) return;

    const targetMonth = currentRosterData.month;
    const prevMonth = currentRosterData.prev_month;

    if (!confirm(`Roll forward the roster schedule from ${prevMonth} to ${targetMonth}? Existing monthly entries for ${targetMonth} will be updated.`)) {
        return;
    }

    try {
        const res = await fetch('api/roster.php?action=copy_previous', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                target_month: targetMonth,
                department_id: currentRosterData.department_id
            })
        });

        const json = await res.json();
        if (json.success) {
            if (typeof showToast === 'function') {
                showToast(`✅ Copied ${json.copied_count} staff schedules from ${json.from_month}!`, 'success');
            } else {
                alert('✅ Roster copied from previous month!');
            }
            loadDutyRoster();
        } else {
            alert('Could not copy roster: ' + (json.message || 'No previous roster found'));
        }
    } catch (err) {
        console.error('Error copying roster:', err);
        alert('Network error while copying roster.');
    }
}

function printOfficialDutyRoster() {
    window.print();
}
