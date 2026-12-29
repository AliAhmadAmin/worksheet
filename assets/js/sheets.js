/**
 * Hourly Worksheet Logic: Dynamic Rows, Check-in/out, Lock Enforcement & Print Trigger
 */

const defaultContentTypes = ['YT Videos', 'FB Videos', 'Reel', 'Post Card', 'Podcast'];
const defaultDepartments = ['News Room', 'Digital', 'Programming', 'Documentary', 'Others'];

const defaultWorksheetColumns = [
    { id: 'c1', column_key: 'time_slot', column_label: 'Time Slot', column_type: 'time', is_core: 1, is_visible: 1, sort_order: 1 },
    { id: 'c2', column_key: 'content_type', column_label: 'Content Type', column_type: 'select', is_core: 1, is_visible: 1, sort_order: 2 },
    { id: 'c3', column_key: 'department', column_label: 'Department', column_type: 'select', is_core: 1, is_visible: 1, sort_order: 3 },
    { id: 'c4', column_key: 'link', column_label: 'Link / Upload', column_type: 'link', is_core: 1, is_visible: 1, sort_order: 4 },
    { id: 'c5', column_key: 'title', column_label: 'Work Description / Title', column_type: 'text', is_core: 1, is_visible: 1, sort_order: 5 }
];

function formatApprovalDateTime(raw) {
    if (!raw) return '';
    const s = String(raw).trim();
    const m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!m) return s;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const mon = months[Math.max(0, Math.min(11, parseInt(m[2], 10) - 1))];
    const day = parseInt(m[3], 10);
    const yr = m[1];
    if (m[4] === undefined) return `${mon} ${day}, ${yr}`;
    let hr = parseInt(m[4], 10);
    const ampm = hr >= 12 ? 'PM' : 'AM';
    hr = hr % 12 || 12;
    return `${mon} ${day}, ${yr} · ${String(hr).padStart(2, '0')}:${m[5]} ${ampm}`;
}

function attachWsChipPopover(el, config) {
    if (!el) return;
    el.removeAttribute('title');
    if (!config) {
        el._wsPopConfig = null;
        el.classList.remove('ws-chip-has-pop');
        return;
    }
    el._wsPopConfig = config;
    el.classList.add('ws-chip-has-pop');

    if (el._wsPopBound) return;
    el._wsPopBound = true;

    const getPopoverEl = () => {
        let pop = document.getElementById('ws-approval-popover');
        if (!pop) {
            pop = document.createElement('div');
            pop.id = 'ws-approval-popover';
            pop.className = 'ws-approval-popover';
            document.body.appendChild(pop);
        }
        return pop;
    };

    const showPop = () => {
        const cfg = el._wsPopConfig;
        if (!cfg) return;
        const pop = getPopoverEl();
        const rowsHtml = (cfg.rows || []).filter(r => r && r.value).map(r => `
            <div class="ws-ap-row">
                <span class="ws-ap-lbl">${escapeHtml(r.label)}</span>
                <span class="ws-ap-val">${escapeHtml(r.value)}</span>
            </div>
        `).join('');

        pop.innerHTML = `
            <div class="ws-ap-head">
                <span class="ws-ap-dot" style="background: ${cfg.dot || '#10b981'};"></span>
                <span>${escapeHtml(cfg.title || 'Status')}</span>
            </div>
            ${rowsHtml ? `<div class="ws-ap-meta">${rowsHtml}</div>` : ''}
            ${cfg.note ? `<div class="ws-ap-note" style="${rowsHtml ? 'margin-top:6px;' : ''}">${escapeHtml(cfg.note)}</div>` : ''}
        `;

        pop.classList.remove('is-open');
        pop.style.left = '-9999px';
        pop.style.top = '-9999px';
        pop.style.display = 'block';

        const rect = el.getBoundingClientRect();
        const popRect = pop.getBoundingClientRect();
        let left = rect.left + (rect.width / 2) - (popRect.width / 2);
        left = Math.max(12, Math.min(window.innerWidth - popRect.width - 12, left));
        let top = rect.bottom + 8;
        if (top + popRect.height > window.innerHeight - 12) {
            top = rect.top - popRect.height - 8;
        }
        pop.style.left = `${Math.round(left)}px`;
        pop.style.top = `${Math.round(top)}px`;
        requestAnimationFrame(() => pop.classList.add('is-open'));
    };

    const hidePop = () => {
        const pop = document.getElementById('ws-approval-popover');
        if (pop) pop.classList.remove('is-open');
    };

    el.addEventListener('mouseenter', showPop);
    el.addEventListener('mouseleave', hidePop);
    el.addEventListener('focus', showPop);
    el.addEventListener('blur', hidePop);
}

function getVisibleWorksheetColumns() {
    if (AppState.worksheetColumns && Array.isArray(AppState.worksheetColumns) && AppState.worksheetColumns.length > 0) {
        return AppState.worksheetColumns.filter(c => parseInt(c.is_visible) === 1).sort((a, b) => parseInt(a.sort_order) - parseInt(b.sort_order));
    }
    return defaultWorksheetColumns;
}

async function loadWorksheetColumns(deptId, forceReload = false) {
    if (!deptId) {
        deptId = AppState.currentUser ? AppState.currentUser.department_id : 2;
    }
    deptId = parseInt(deptId) || 2;

    if (!forceReload && AppState.worksheetColumns && AppState.worksheetColumnsDeptId === deptId) {
        return AppState.worksheetColumns;
    }

    try {
        const res = await fetch(`api/worksheet_columns.php?action=get&all=1&department_id=${deptId}`);
        const data = await res.json();
        if (data.success) {
            AppState.worksheetColumns = data.columns || [];
            AppState.worksheetColumnsDeptId = deptId;
            AppState.worksheetColumnsCanManage = data.can_manage;
            return AppState.worksheetColumns;
        }
    } catch (err) {
        console.error("Failed to load worksheet columns:", err);
    }
    return defaultWorksheetColumns;
}


function getAvailableContentTypes() {
    if (AppState.trackingOptions && Array.isArray(AppState.trackingOptions.content_types) && AppState.trackingOptions.content_types.length > 0) {
        return AppState.trackingOptions.content_types.map(c => typeof c === 'string' ? c : c.name);
    }
    return defaultContentTypes;
}

function getAvailableTrackingDepts() {
    if (AppState.trackingOptions && Array.isArray(AppState.trackingOptions.tracking_departments) && AppState.trackingOptions.tracking_departments.length > 0) {
        return AppState.trackingOptions.tracking_departments.map(d => typeof d === 'string' ? d : d.name);
    }
    return defaultDepartments;
}

async function loadTrackingOptions(deptId, forceReload = false) {
    if (!deptId) {
        deptId = AppState.currentUser ? AppState.currentUser.department_id : 2;
    }
    deptId = parseInt(deptId) || 2;

    if (!forceReload && AppState.trackingOptions && AppState.trackingOptionsDeptId === deptId) {
        return AppState.trackingOptions;
    }

    try {
        const res = await fetch(`api/tracking_options.php?action=get&department_id=${deptId}`);
        const data = await res.json();
        if (data.success) {
            AppState.trackingOptions = {
                content_types: data.content_types || [],
                tracking_departments: data.tracking_departments || []
            };
            AppState.trackingOptionsDeptId = deptId;
            AppState.trackingOptionsCanManage = data.can_manage;
            AppState.trackingOptionsDeptName = data.department_name;
            return AppState.trackingOptions;
        }
    } catch (err) {
        console.error("Failed to load tracking options:", err);
    }
    return null;
}

function refreshWorksheetDropdowns() {
    const rows = document.querySelectorAll('#worksheet-table-body tr.sheet-entry-row');
    if (rows.length === 0) return;

    const availTypes = getAvailableContentTypes();
    const availDepts = getAvailableTrackingDepts();

    rows.forEach(row => {
        const typeSelect = row.querySelector('.select-content-type');
        const deptSelect = row.querySelector('.select-dept');

        if (typeSelect) {
            const currentVal = typeSelect.value;
            let typeOptions = `<option value="">-- Select Content Type --</option>`;
            let found = false;
            availTypes.forEach(t => {
                const isSel = (t.toLowerCase() === (currentVal || '').toLowerCase());
                if (isSel) found = true;
                typeOptions += `<option value="${escapeHtml(t)}" ${isSel ? 'selected' : ''}>${escapeHtml(t)}</option>`;
            });
            if (currentVal && !found) {
                typeOptions += `<option value="${escapeHtml(currentVal)}" selected>${escapeHtml(currentVal)} (Custom)</option>`;
            }
            typeSelect.innerHTML = typeOptions;
            if (currentVal) typeSelect.value = currentVal;
        }

        if (deptSelect) {
            const currentVal = deptSelect.value;
            let deptOptions = `<option value="">-- Select Department --</option>`;
            let found = false;
            availDepts.forEach(d => {
                const isSel = (d.toLowerCase() === (currentVal || '').toLowerCase());
                if (isSel) found = true;
                deptOptions += `<option value="${escapeHtml(d)}" ${isSel ? 'selected' : ''}>${escapeHtml(d)}</option>`;
            });
            if (currentVal && !found) {
                deptOptions += `<option value="${escapeHtml(currentVal)}" selected>${escapeHtml(currentVal)} (Custom)</option>`;
            }
            deptSelect.innerHTML = deptOptions;
            if (currentVal) deptSelect.value = currentVal;
        }
    });
}


const defaultTimeSlots = [
    '07:00 AM to 08:00 AM',
    '07:30 AM to 09:00 AM',
    '08:00 AM to 09:00 AM',
    '09:00 AM to 10:00 AM',
    '09:00 AM to 10:30 AM',
    '10:00 AM to 11:30 AM',
    '11:00 AM to 12:00 PM',
    '11:30 AM to 01:00 PM',
    '11:30 AM to 01:30 PM',
    '01:00 PM to 02:00 PM',
    '01:30 PM to 03:00 PM',
    '02:00 PM to 03:00 PM',
    '03:00 PM to 04:00 PM',
    '03:00 PM to 04:30 PM',
    '04:00 PM to 05:00 PM',
    '04:30 PM to 06:00 PM',
    '05:00 PM to 06:00 PM',
    '06:00 PM to 07:00 PM',
    '06:00 PM to 07:30 PM',
    '07:00 PM to 08:00 PM',
    '07:30 PM to 09:00 PM',
    '08:00 PM to 09:00 PM',
    '08:00 PM to 09:30 PM',
    '09:00 PM to 10:00 PM',
    '09:00 PM to 10:30 PM',
    '10:00 PM to 11:00 PM',
    '10:30 PM to 12:00 AM',
    '11:00 PM to 12:00 AM',
    '12:00 AM to 01:30 AM',
    '01:30 AM to 03:00 AM',
    '03:00 AM to 04:30 AM',
    '04:30 AM to 06:00 AM',
    '06:00 AM to 07:30 AM'
];

function isViewingOtherEmployee() {
    return !!(AppState.adminSelectedEmpId && AppState.adminSelectedEmpId != AppState.currentUser?.id);
}

function canManageInspectedSheet() {
    if (!AppState.currentUser) return false;
    const role = AppState.currentUser.role;
    if (role === 'admin' || role === 'super_admin' || role === 'hod') {
        return true;
    }
    return hasPermission('can_unlock_sheets');
}

function canMarkHodChecked() {
    if (!AppState.currentUser) return false;
    const role = AppState.currentUser.role;
    return (role === 'admin' || role === 'super_admin' || role === 'hod');
}

function getActiveWorksheetEmpId() {
    const isElevated = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_inspect_sheets') ||
        hasPermission('can_unlock_sheets')
    );
    if (isElevated && AppState.adminSelectedEmpId) {
        return AppState.adminSelectedEmpId;
    }
    return AppState.currentUser ? AppState.currentUser.id : 2;
}

async function loadDailyWorksheet(allowOvernightRedirect = true) {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;

    // Keep date picker inputs in sync
    document.querySelectorAll('.worksheet-date-input').forEach(input => {
        if (input.value !== date) input.value = date;
    });

    AppState.isLoadingSheet = true;
    const wsTabEl = document.getElementById('tab-worksheet');
    try {
        // Kick off tracking options in parallel with get_sheet to avoid sequential waterfall delay
        const knownEmp = (AppState.employees || []).find(e => e.id == empId);
        const preDeptId = knownEmp?.department_id || AppState.currentUser?.department_id || 2;
        const preTrackingPromise = loadTrackingOptions(preDeptId);

        const res = await fetch(`api/sheets.php?action=get_sheet&employee_id=${empId}&date=${date}`);
        const data = await res.json();

        if (!data.success) {
            showToast(data.message || "Failed to load worksheet", "error");
            return;
        }

        AppState.currentSheet = data.sheet;
        AppState.currentSheetEmployee = data.employee || null;
        AppState.lastSheetMeta = data;
        AppState.currentEntries = data.entries || [];
        AppState.currentSheetMistakes = data.mistakes || [];
        AppState.viewingEmployeeId = empId;
        AppState.viewingEmployeeName = (data.employee && data.employee.name) ? data.employee.name : '';
        AppState.currentDate = date;
        AppState.isLocked = data.is_locked;
        AppState.departmentSettings = data.department_settings || {};
        AppState.isHodChecked = data.is_hod_checked || 0;
        AppState.hodCheckedByName = data.hod_checked_by_name || null;
        AppState.hodCheckedAt = data.hod_checked_at || null;
        AppState.canPrint = data.can_print;
        AppState.isReadOnlyInspection = !!data.is_read_only_inspection || (isViewingOtherEmployee() && !canManageInspectedSheet());
        AppState.canMarkCheck = !!data.can_mark_check && canMarkHodChecked();
        AppState.canUnlock = !!data.can_unlock && hasPermission('can_unlock_sheets');

        const deptId = (data.employee && data.employee.department_id) ? data.employee.department_id : (AppState.currentUser?.department_id || 2);
        if (data.columns && data.columns.length > 0) {
            AppState.worksheetColumns = data.columns;
            AppState.worksheetColumnsDeptId = deptId;
        } else {
            await loadWorksheetColumns(deptId);
        }

        // Render hero, lock badge & holiday view immediately before waiting on tracking options
        renderWorksheetHero(data.sheet, data.employee, data);
        renderWorksheetSummary(data.sheet);
        updateLockBadge(data.is_locked, data.can_edit);
        renderHolidayView(data);

        if (parseInt(deptId, 10) === parseInt(preDeptId, 10)) {
            await preTrackingPromise;
        } else {
            await loadTrackingOptions(deptId);
        }

        renderWorksheetTable(data.entries, data.can_edit);

        // Update save indicator with this sheet's specific saved status & timestamp
        if (data.is_locked) {
            const timeStr = data.sheet?.updated_at ? formatShortTime(data.sheet.updated_at) : '';
            updateSaveIndicator('neutral', timeStr ? `🔒 Locked (Saved ${timeStr})` : '🔒 Sheet Locked');
        } else if (data.sheet && data.sheet.updated_at) {
            const timeStr = formatShortTime(data.sheet.updated_at);
            updateSaveIndicator('saved', `Last saved: ${timeStr}`);
        } else {
            updateSaveIndicator('neutral', 'Auto-save ready');
        }

        // Draft Recovery Banner
        const draftBanner = document.getElementById('worksheet-draft-banner');

        if (!data.entries || data.entries.length === 0) {
            const draft = getLocalDraft(empId, date);
            if (draft && draft.entries && draft.entries.length > 0) {
                if (draftBanner) {
                    const timeStr = draft.timestamp ? new Date(draft.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : 'recently';
                    const timeEl = document.getElementById('draft-banner-time');
                    if (timeEl) timeEl.textContent = `${timeStr} (${draft.entries.length} unsaved rows)`;
                    draftBanner.style.display = 'flex';
                }
            } else if (draftBanner) {
                draftBanner.style.display = 'none';
            }
        } else {
            if (draftBanner) draftBanner.style.display = 'none';
            // Sync current saved entries to local cache
            saveLocalDraft();
        }

    } catch (err) {
        console.error("Error loading worksheet:", err);
        showToast("Error retrieving worksheet data.", "error");
    } finally {
        AppState.isLoadingSheet = false;
        if (wsTabEl) wsTabEl.classList.remove('ws-initial-loading');
    }
}

/**
 * Lightweight background attendance refresh for the currently open worksheet.
 * Updates check-in/check-out time, late badge, and starts/stops the live duty timer
 * WITHOUT wiping any unsaved rows the employee is currently typing.
 */
async function refreshWorksheetAttendanceSilently() {
    if (AppState.isLoadingSheet) return;
    const wsTab = document.getElementById('tab-worksheet');
    if (!wsTab || !wsTab.classList.contains('active')) return;

    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate || AppState.currentDate || (typeof getLocalDateString === 'function' ? getLocalDateString() : '');
    if (!empId || !date) return;

    try {
        const res = await fetch(`api/attendance.php?action=status&employee_id=${encodeURIComponent(empId)}&date=${encodeURIComponent(date)}`, {
            cache: 'no-store'
        });
        const statusData = await res.json();
        if (!statusData || !statusData.success || !statusData.sheet) return;

        // Ensure user hasn't switched employee or date while request was in flight
        if (getActiveWorksheetEmpId() != empId || (AppState.selectedDate || AppState.currentDate) !== date) return;

        const prev = AppState.currentSheet || {};
        const next = statusData.sheet;

        const inChanged = (prev.check_in_time || '') !== (next.check_in_time || '');
        const outChanged = (prev.check_out_time || '') !== (next.check_out_time || '');
        const lockChanged = parseInt(prev.is_locked || 0, 10) !== parseInt(next.is_locked || 0, 10);

        if (inChanged || outChanged || lockChanged) {
            AppState.currentSheet = Object.assign({}, prev, next);
            AppState.isLocked = parseInt(next.is_locked || 0, 10);
            const empData = AppState.currentSheetEmployee || AppState.currentUser;
            renderWorksheetHero(AppState.currentSheet, empData, AppState.lastSheetMeta || null);
            updateLockBadge(AppState.isLocked, AppState.lastSheetMeta ? AppState.lastSheetMeta.can_edit : (AppState.isLocked === 0));

            if (inChanged && next.check_in_time && !prev.check_in_time && typeof showToast === 'function') {
                showToast(`✅ Biometric Check-In synced (${next.check_in_time}) — duty timer started!`, 'success');
            }
            if (lockChanged && AppState.isLocked === 1) {
                loadDailyWorksheet(false);
            }
        }
    } catch (e) {
        // Silent background check
    }
}
window.refreshWorksheetAttendanceSilently = refreshWorksheetAttendanceSilently;

function renderWorksheetHero(sheet, empData, data = null) {
    const isElevated = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_inspect_sheets') ||
        hasPermission('can_unlock_sheets')
    );

    if (isElevated && empData) {
        // Update Admin Hero Inspector View
        const avatarEl = document.getElementById('admin-viewed-emp-avatar');
        const desigEl = document.getElementById('admin-meta-designation');
        const deptEl = document.getElementById('admin-meta-dept');
        const teamEl = document.getElementById('admin-meta-team');
        const inEl = document.getElementById('admin-meta-in');
        const outEl = document.getElementById('admin-meta-out');
        const dutyHoursEl = document.getElementById('admin-emp-duty-hours');
        const select = document.getElementById('admin-employee-select');

        if (avatarEl) {
            if (empData.avatar) {
                avatarEl.innerHTML = `<img src="${escapeHtml(empData.avatar)}" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(empData.name)}" onerror="this.onerror=null; this.parentElement.textContent='${escapeHtml(empData.name ? empData.name.charAt(0).toUpperCase() : '👤')}';">`;
            } else {
                avatarEl.textContent = empData.name ? empData.name.charAt(0).toUpperCase() : '👤';
            }
        }

        if (desigEl) desigEl.textContent = empData.designation || 'Staff';
        if (deptEl) deptEl.textContent = empData.department_name || 'Digital';
        if (teamEl) teamEl.textContent = empData.team_name || 'General';

        // Display scheduled roster timing alongside actual in/out
        const schedShift = data?.scheduled_shift || null;
        if (inEl) {
            inEl.textContent = sheet?.check_in_time || '--:--';
            if (schedShift) {
                inEl.title = `Scheduled Shift: ${schedShift}. Actual Punch-In: ${sheet?.check_in_time || 'Pending arrival'}`;
            }
        }
        if (outEl) outEl.textContent = sheet?.check_out_time || '--:--';

        // Render Inspector Late Arrival / Shift Status Badge
        const lateBadgeEl = document.getElementById('admin-meta-late-badge');
        if (lateBadgeEl) {
            const fmtLateDur = (mins) => {
                const m = parseInt(mins, 10) || 0;
                if (m >= 60) {
                    const h = Math.floor(m / 60);
                    const r = m % 60;
                    return r > 0 ? `${h}h ${r}m` : `${h}h`;
                }
                return `${m}m`;
            };
            lateBadgeEl.onclick = null;
            lateBadgeEl.style.cursor = 'default';
            if (!sheet?.check_in_time) {
                lateBadgeEl.style.display = 'none';
            } else if (empData.shift_policy === 'flexible') {
                lateBadgeEl.style.display = 'inline-flex';
                lateBadgeEl.className = 'badge ws-late-pill';
                lateBadgeEl.style.background = 'rgba(59, 130, 246, 0.12)';
                lateBadgeEl.style.color = '#2563eb';
                lateBadgeEl.textContent = 'Flexible';
                lateBadgeEl.title = 'Flexible hours: exempt from lateness tracking';
            } else if (sheet.is_late == 1) {
                const durLabel = fmtLateDur(sheet.late_minutes);
                lateBadgeEl.style.display = 'inline-flex';
                if (sheet.late_excused == 1) {
                    lateBadgeEl.className = 'badge ws-late-pill';
                    lateBadgeEl.style.background = 'rgba(16, 185, 129, 0.12)';
                    lateBadgeEl.style.color = '#059669';
                    lateBadgeEl.textContent = `✓ Excused (${durLabel})`;
                    lateBadgeEl.title = `Late excused: ${sheet.late_excused_reason || 'Approved'}`;
                } else {
                    lateBadgeEl.className = 'badge ws-late-pill ws-late-pill-clickable';
                    lateBadgeEl.style.background = 'rgba(239, 68, 68, 0.12)';
                    lateBadgeEl.style.color = '#dc2626';
                    lateBadgeEl.textContent = `Late ${durLabel}`;
                    const canExcuse = !(isViewingOtherEmployee() && !canManageInspectedSheet());
                    if (canExcuse) {
                        lateBadgeEl.style.cursor = 'pointer';
                        lateBadgeEl.title = `Arrived late by ${durLabel} (Shift: ${sheet.effective_shift_timing || schedShift || 'Standard'}). Click to excuse late arrival.`;
                        lateBadgeEl.onclick = () => handleExcuseLate(empData.id, AppState.selectedDate, empData.name, sheet.late_minutes);
                    } else {
                        lateBadgeEl.title = `Shift: ${sheet.effective_shift_timing || schedShift || 'Standard'}. Arrived late by ${durLabel}.`;
                    }
                }
            } else {
                lateBadgeEl.style.display = 'inline-flex';
                lateBadgeEl.className = 'badge ws-late-pill';
                lateBadgeEl.style.background = 'rgba(16, 185, 129, 0.12)';
                lateBadgeEl.style.color = '#059669';
                lateBadgeEl.textContent = '✓ On Time';
                lateBadgeEl.title = `On time for shift: ${sheet.effective_shift_timing || schedShift || 'Scheduled'}`;
            }
        }

        // Update Quality Mistakes Badge
        const mistakesBadge = document.getElementById('admin-meta-mistakes-count');
        if (mistakesBadge) {
            const mCount = Array.isArray(data?.mistakes) ? data.mistakes.length : 0;
            const mMonth = data?.monthly_mistakes_count || 0;
            mistakesBadge.textContent = `${mCount} (Month: ${mMonth})`;
            if (mCount > 0) {
                mistakesBadge.style.background = '#fee2e2';
                mistakesBadge.style.color = '#dc2626';
            } else if (mMonth > 0) {
                mistakesBadge.style.background = '#fef3c7';
                mistakesBadge.style.color = '#b45309';
            } else {
                mistakesBadge.style.background = 'rgba(245, 158, 11, 0.15)';
                mistakesBadge.style.color = '#d97706';
            }
        }

        const checkIn = sheet ? sheet.check_in_time : null;
        const checkOut = sheet ? sheet.check_out_time : null;
        const isLocked = sheet ? (parseInt(sheet.is_locked) === 1) : false;

        const todayStr = getLocalDateString();
        const prevDayStr = (typeof getPrevDayString === 'function') ? getPrevDayString(todayStr) : null;
        const isToday = (AppState.selectedDate === todayStr);
        const isYesterday = (AppState.selectedDate === prevDayStr);
        const isFuture = (AppState.selectedDate > todayStr);
        const isOvernightActive = isYesterday && checkIn && !checkOut && !isLocked;

        // Active duty live counter for inspected employee (Today or Overnight Shift)
        if ((isToday || isOvernightActive) && checkIn && !checkOut && !isLocked && !isFuture) {
            const inDate = parseDateTime(AppState.selectedDate, checkIn);
            const now = new Date();
            const diffSecs = (inDate && !isNaN(inDate.getTime())) ? Math.max(0, Math.floor((now - inDate) / 1000)) : 0;
            startLiveTimer(diffSecs, checkIn, AppState.selectedDate);
        } else {
            stopLiveTimer();
            if (dutyHoursEl) {
                dutyHoursEl.textContent = sheet?.total_duty_hours || '0:00:00';
            }
        }

        if (select && AppState.adminSelectedEmpId) {
            select.value = AppState.adminSelectedEmpId;
        }

        const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
        if (selectedNameSpan && empData) {
            selectedNameSpan.textContent = empData.name;
        }

        // Update Admin Check-in / Check-out button states (Conditional & Single Source of Truth)
        const btnAdminCheckIn = document.getElementById('admin-btn-check-in');
        const btnAdminCheckOut = document.getElementById('admin-btn-check-out');
        const adminAttendanceGroup = btnAdminCheckIn ? btnAdminCheckIn.closest('.admin-ctrl-attendance') : null;
        const adminHolidayBtn = document.getElementById('admin-btn-toggle-holiday');
        const adminEditShiftBtn = document.getElementById('admin-btn-edit-shift');

        const isOther = isViewingOtherEmployee();
        const canManage = canManageInspectedSheet();
        const isReadOnlyInspection = isOther && !canManage;
        const canCheck = canMarkHodChecked();

        if (isReadOnlyInspection) {
            // Read-only inspection mode: hide attendance punches, shift edit and holiday toggle
            if (btnAdminCheckIn) btnAdminCheckIn.style.display = 'none';
            if (btnAdminCheckOut) btnAdminCheckOut.style.display = 'none';
            if (adminAttendanceGroup) adminAttendanceGroup.style.display = 'none';
            if (adminHolidayBtn) adminHolidayBtn.style.display = 'none';
            if (adminEditShiftBtn) adminEditShiftBtn.style.display = 'none';
        } else {
            if (adminHolidayBtn) adminHolidayBtn.style.display = '';
            if (adminEditShiftBtn) adminEditShiftBtn.style.display = '';

            if (checkIn && checkOut) {
                // Shift is completed: hide attendance punch buttons from top controls
                if (btnAdminCheckIn) btnAdminCheckIn.style.display = 'none';
                if (btnAdminCheckOut) btnAdminCheckOut.style.display = 'none';
                if (adminAttendanceGroup) adminAttendanceGroup.style.display = 'none';
            } else if (checkIn && !checkOut) {
                // Shift in progress: hide Check In, show Check Out
                if (adminAttendanceGroup) adminAttendanceGroup.style.display = 'inline-flex';
                if (btnAdminCheckIn) btnAdminCheckIn.style.display = 'none';
                if (btnAdminCheckOut) {
                    btnAdminCheckOut.style.display = 'inline-flex';
                    btnAdminCheckOut.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg><span>Check Out</span>';
                    btnAdminCheckOut.title = 'Record Check-Out and lock sheet for this employee';
                    btnAdminCheckOut.className = 'btn btn-danger ws-btn-checkout';
                }
            } else {
                // Fresh day: not checked in -> show Check In, hide Check Out
                if (adminAttendanceGroup) adminAttendanceGroup.style.display = 'inline-flex';
                if (btnAdminCheckIn) {
                    btnAdminCheckIn.style.display = 'inline-flex';
                    btnAdminCheckIn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg><span>Check In</span>';
                    btnAdminCheckIn.title = 'Record Check-In for this employee';
                    btnAdminCheckIn.className = 'btn btn-success ws-btn-checkin';
                }
                if (btnAdminCheckOut) btnAdminCheckOut.style.display = 'none';
            }
        }

        // Update HOD Verification Buttons and Header Appearance in Inspector
        const btnSubHodCheck = document.getElementById('admin-btn-sub-hod-check');
        const btnSubHodCheckText = document.getElementById('admin-btn-sub-hod-check-text');
        const subHodBadge = document.getElementById('admin-sub-hod-badge');
        const btnHodCheck = document.getElementById('admin-btn-hod-check');
        const btnHodCheckText = document.getElementById('admin-btn-hod-check-text');
        const verifiedHeaderBadge = document.getElementById('admin-verified-header-badge');
        const inspectorSubtitle = document.getElementById('admin-inspector-subtitle');
        const inspectorBox = document.getElementById('admin-inspector-box');

        const requiresDualApproval = !!data?.requires_dual_approval;
        const isSubHodChecked = parseInt(sheet?.is_sub_hod_checked || data?.is_sub_hod_checked) === 1;
        const isHodChecked = parseInt(sheet?.is_hod_checked || data?.is_hod_checked) === 1;
        const deptSettings = data?.department_settings || {};
        const requireCheck = parseInt(deptSettings.require_hod_sheet_check) === 1;
        const subCheckerName = data?.sub_hod_checked_by_name || 'Sub-HOD';
        const subCheckedAt = data?.sub_hod_checked_at || '';
        const checkerName = data?.hod_checked_by_name || 'HOD';
        const checkedAt = data?.hod_checked_at || '';
        const canMarkSubHod = !!data?.can_mark_sub_hod_check;
        const canMarkFinal = !!data?.can_mark_final_check;

        if (requiresDualApproval) {
            // 1. Sub-HOD Verification Button
            if (btnSubHodCheck) {
                if (canMarkSubHod) {
                    btnSubHodCheck.style.display = 'inline-flex';
                    if (isSubHodChecked) {
                        btnSubHodCheck.className = 'btn btn-outline';
                        btnSubHodCheck.style.borderColor = '#10b981';
                        btnSubHodCheck.style.color = '#10b981';
                        btnSubHodCheck.innerHTML = '<span>↩️</span> <span>Reopen Sub-HOD</span>';
                        btnSubHodCheck.title = `Verified by ${subCheckerName} on ${subCheckedAt}. Click to reopen.`;
                    } else {
                        btnSubHodCheck.className = 'btn btn-outline';
                        btnSubHodCheck.style.borderColor = '#0284c7';
                        btnSubHodCheck.style.color = '#0284c7';
                        btnSubHodCheck.innerHTML = '<span>📝</span> <span>Sub-HOD Verify</span>';
                        btnSubHodCheck.title = 'Inspect entries and mark as Verified by Sub-HOD';
                    }
                } else {
                    btnSubHodCheck.style.display = 'none';
                }
            }

            // 2. Final Parent HOD Approval Button
            if (btnHodCheck) {
                if (canMarkFinal) {
                    btnHodCheck.style.display = 'inline-flex';
                    if (isHodChecked) {
                        btnHodCheck.className = 'btn btn-outline';
                        btnHodCheck.style.borderColor = '#d97706';
                        btnHodCheck.style.color = '#d97706';
                        btnHodCheck.innerHTML = '<span>↩️</span> <span>Reopen Final HOD</span>';
                        btnHodCheck.title = `Approved by ${checkerName} on ${checkedAt}. Click to reopen.`;
                    } else {
                        btnHodCheck.className = 'btn btn-success';
                        btnHodCheck.style.borderColor = '';
                        btnHodCheck.style.color = '';
                        btnHodCheck.innerHTML = '<span>⭐</span> <span>Final HOD Approval</span>';
                        btnHodCheck.title = isSubHodChecked ? 'Grant final corporate approval for this verified sheet' : 'Final approval (Sub-HOD check still pending)';
                    }
                } else {
                    btnHodCheck.style.display = 'none';
                }
            }

            // 3. Status Badges in Inspector Header
            if (subHodBadge) {
                if (isHodChecked && !isSubHodChecked) {
                    subHodBadge.style.display = 'none';
                    attachWsChipPopover(subHodBadge, null);
                } else {
                    subHodBadge.style.display = 'inline-flex';
                    if (isSubHodChecked) {
                        subHodBadge.className = 'badge badge-hod-checked';
                        subHodBadge.textContent = '✓ Sub-HOD Verified';
                        attachWsChipPopover(subHodBadge, {
                            title: 'Sub-HOD Verified',
                            dot: '#10b981',
                            rows: [
                                { label: 'Verified by', value: subCheckerName || 'Sub-HOD' },
                                { label: 'Time', value: formatApprovalDateTime(subCheckedAt) }
                            ]
                        });
                    } else {
                        subHodBadge.className = 'badge badge-hod-pending';
                        subHodBadge.textContent = 'Pending Sub-HOD';
                        attachWsChipPopover(subHodBadge, {
                            title: 'Pending Sub-HOD Review',
                            dot: '#f59e0b',
                            note: 'Awaiting verification by unit Sub-HOD.'
                        });
                    }
                }
            }

            if (verifiedHeaderBadge) {
                verifiedHeaderBadge.style.display = 'inline-flex';
                if (isHodChecked) {
                    verifiedHeaderBadge.className = 'badge badge-hod-checked';
                    verifiedHeaderBadge.style.background = 'rgba(16, 185, 129, 0.12)';
                    verifiedHeaderBadge.style.color = '#047857';
                    verifiedHeaderBadge.style.border = '1px solid rgba(16, 185, 129, 0.35)';
                    verifiedHeaderBadge.textContent = '✓ Approved';
                    attachWsChipPopover(verifiedHeaderBadge, {
                        title: 'Approved · HR Ready',
                        dot: '#059669',
                        rows: [
                            { label: 'Approved by', value: checkerName || 'Parent HOD' },
                            { label: 'Time', value: formatApprovalDateTime(checkedAt) }
                        ]
                    });
                } else if (isSubHodChecked) {
                    verifiedHeaderBadge.className = 'badge';
                    verifiedHeaderBadge.style.background = 'rgba(245, 158, 11, 0.12)';
                    verifiedHeaderBadge.style.color = '#b45309';
                    verifiedHeaderBadge.style.border = '1px solid rgba(245, 158, 11, 0.35)';
                    verifiedHeaderBadge.textContent = 'Awaiting Parent HOD';
                    attachWsChipPopover(verifiedHeaderBadge, {
                        title: 'Awaiting Final Approval',
                        dot: '#f59e0b',
                        note: 'Sub-HOD verified. Awaiting final sign-off from Parent HOD.'
                    });
                } else {
                    verifiedHeaderBadge.className = 'badge badge-hod-pending';
                    verifiedHeaderBadge.style.background = '';
                    verifiedHeaderBadge.style.color = '';
                    verifiedHeaderBadge.style.border = '';
                    verifiedHeaderBadge.textContent = 'Unverified';
                    attachWsChipPopover(verifiedHeaderBadge, {
                        title: 'Not Yet Verified',
                        dot: '#f59e0b',
                        note: 'Worksheet has not been reviewed by HOD yet.'
                    });
                }
            }

            if (inspectorSubtitle) {
                inspectorSubtitle.style.display = 'block';
                if (isHodChecked) {
                    inspectorSubtitle.innerHTML = `★ <strong style="color: #047857;">Dual Approval Complete</strong>: Verified by ${escapeHtml(subCheckerName)} & Final Approved by ${escapeHtml(checkerName)}${checkedAt ? ` on ${escapeHtml(checkedAt)}` : ''}. Ready for HR.`;
                } else if (isSubHodChecked) {
                    inspectorSubtitle.innerHTML = `📝 <strong style="color: #0284c7;">Sub-HOD Verified</strong> by ${escapeHtml(subCheckerName)}. <em>Awaiting Final Parent HOD Approval.</em>`;
                } else {
                    inspectorSubtitle.innerHTML = `⏳ <strong style="color: #ea580c;">Pending Verification</strong>: Sub-HOD review required before final sign-off.`;
                }
            }

            if (inspectorBox) {
                if (isHodChecked) {
                    inspectorBox.classList.add('is-verified');
                } else {
                    inspectorBox.classList.remove('is-verified');
                }
            }
        } else {
            // Single-tier approval department
            if (btnSubHodCheck) btnSubHodCheck.style.display = 'none';
            if (subHodBadge) subHodBadge.style.display = 'none';

            if (btnHodCheck && btnHodCheckText) {
                if (canCheck && requireCheck) {
                    btnHodCheck.style.display = 'inline-flex';
                    if (isHodChecked) {
                        btnHodCheck.className = 'btn btn-outline';
                        btnHodCheck.style.borderColor = '#10b981';
                        btnHodCheck.style.color = '#10b981';
                        btnHodCheck.innerHTML = '<span>↩️</span> <span id="admin-btn-hod-check-text">Reopen Review</span>';
                        btnHodCheck.title = `Worksheet checked by ${checkerName} on ${checkedAt}. Click to reopen review.`;
                    } else {
                        btnHodCheck.className = 'btn btn-success';
                        btnHodCheck.style.borderColor = '';
                        btnHodCheck.style.color = '';
                        btnHodCheck.innerHTML = '<span>✅</span> <span id="admin-btn-hod-check-text">Mark Checked</span>';
                        btnHodCheck.title = 'Review entries and mark sheet as Checked by HOD';
                    }
                } else {
                    btnHodCheck.style.display = 'none';
                }
            }

            if (requireCheck && isHodChecked) {
                if (verifiedHeaderBadge) {
                    verifiedHeaderBadge.style.display = 'inline-flex';
                    verifiedHeaderBadge.className = 'badge badge-hod-checked';
                    verifiedHeaderBadge.style.background = '';
                    verifiedHeaderBadge.style.color = '';
                    verifiedHeaderBadge.style.border = '';
                    verifiedHeaderBadge.textContent = '✅ Checked by HOD';
                    verifiedHeaderBadge.title = `Checked & verified by ${checkerName} on ${checkedAt}`;
                }
                if (inspectorSubtitle) {
                    inspectorSubtitle.style.display = 'block';
                    inspectorSubtitle.innerHTML = `✅ <strong style="color: #10b981;">Checked & Approved</strong> by ${escapeHtml(checkerName)}${checkedAt ? ` on ${escapeHtml(checkedAt)}` : ''}. Ready for printing with official seal.`;
                }
                if (inspectorBox) {
                    inspectorBox.classList.add('is-verified');
                }
            } else if (requireCheck && !isHodChecked) {
                if (verifiedHeaderBadge) {
                    verifiedHeaderBadge.style.display = 'inline-flex';
                    verifiedHeaderBadge.className = 'badge badge-hod-pending';
                    verifiedHeaderBadge.style.background = '';
                    verifiedHeaderBadge.style.color = '';
                    verifiedHeaderBadge.style.border = '';
                    verifiedHeaderBadge.textContent = '⚠️ Not Verified';
                    verifiedHeaderBadge.title = 'Urgent: This worksheet is not verified by HOD yet.';
                }
                if (inspectorSubtitle) {
                    if (isReadOnlyInspection) {
                        inspectorSubtitle.style.display = 'block';
                        inspectorSubtitle.innerHTML = `👁️ <strong style="color: var(--primary);">Inspection Mode</strong>: Read-only access (view &amp; print).`;
                    } else {
                        inspectorSubtitle.style.display = 'none';
                        inspectorSubtitle.textContent = '';
                    }
                }
                if (inspectorBox) {
                    inspectorBox.classList.remove('is-verified');
                }
            } else {
                if (verifiedHeaderBadge) {
                    verifiedHeaderBadge.style.display = 'none';
                    verifiedHeaderBadge.className = 'badge';
                    verifiedHeaderBadge.textContent = '';
                }
                if (inspectorSubtitle) {
                    if (isReadOnlyInspection) {
                        inspectorSubtitle.style.display = 'block';
                        inspectorSubtitle.innerHTML = `👁️ <strong style="color: var(--primary);">Inspection Mode</strong>: Read-only access (view &amp; print).`;
                    } else {
                        inspectorSubtitle.style.display = 'none';
                        inspectorSubtitle.textContent = '';
                    }
                }
                if (inspectorBox) {
                    inspectorBox.classList.remove('is-verified');
                }
            }
        }

        // Inspector Print Button State
        const btnAdminPrint = document.getElementById('admin-btn-print');
        const canBypassHodCheckAdmin = hasPermission('can_print_unverified_sheets');
        const blockPrintAdmin = requireCheck && (parseInt(deptSettings.block_print_before_hod_check) === 1);

        if (btnAdminPrint) {
            if (!canBypassHodCheckAdmin && blockPrintAdmin && !isHodChecked) {
                btnAdminPrint.innerHTML = '🔒 Print';
                btnAdminPrint.title = 'Print Restricted: Worksheet must be verified by HOD before printing.';
                btnAdminPrint.style.opacity = '0.75';
            } else {
                btnAdminPrint.innerHTML = '🖨️ Print';
                btnAdminPrint.title = 'Print official hourly worksheet';
                btnAdminPrint.style.opacity = '1';
            }
        }

    } else {
        // Update Employee Personal Shift Hero
        const checkInTimeEl = document.getElementById('hero-checkin-time');
        const checkOutTimeEl = document.getElementById('hero-checkout-time');
        const btnCheckIn = document.getElementById('btn-check-in');
        const btnCheckOut = document.getElementById('btn-check-out');
        const btnSelfHoliday = document.getElementById('btn-self-holiday');
        const completedChip = document.getElementById('hero-shift-completed-chip');
        const nextDayBanner = document.getElementById('hero-next-day-bar');
        const shiftDateLabel = document.getElementById('hero-shift-date-label');

        if (shiftDateLabel) {
            shiftDateLabel.textContent = AppState.selectedDate;
        }

        const checkIn = sheet ? sheet.check_in_time : null;
        const checkOut = sheet ? sheet.check_out_time : null;

        if (checkInTimeEl) checkInTimeEl.textContent = checkIn || '--:--';
        if (checkOutTimeEl) checkOutTimeEl.textContent = checkOut || '--:--';

        // Render Employee Late Arrival / Shift Status Pill
        const heroLatePill = document.getElementById('hero-late-pill');
        if (heroLatePill) {
            const userPolicy = data?.employee?.shift_policy || AppState?.currentUser?.shift_policy || 'fixed';
            if (!checkIn) {
                heroLatePill.style.display = 'none';
            } else if (userPolicy === 'flexible') {
                heroLatePill.style.display = 'inline-flex';
                heroLatePill.style.background = 'rgba(59, 130, 246, 0.12)';
                heroLatePill.style.color = '#3b82f6';
                heroLatePill.style.borderColor = 'rgba(59, 130, 246, 0.25)';
                heroLatePill.textContent = '🟢 Flexible Hours';
                heroLatePill.title = 'Flexible hours: exempt from lateness tracking';
            } else if (sheet && sheet.is_late == 1) {
                heroLatePill.style.display = 'inline-flex';
                if (sheet.late_excused == 1) {
                    heroLatePill.style.background = 'rgba(16, 185, 129, 0.12)';
                    heroLatePill.style.color = '#10b981';
                    heroLatePill.style.borderColor = 'rgba(16, 185, 129, 0.25)';
                    heroLatePill.textContent = `✓ Late Excused (${sheet.late_minutes}m)`;
                    heroLatePill.title = `Late arrival excused: ${sheet.late_excused_reason || 'Approved'}`;
                } else {
                    heroLatePill.style.background = 'rgba(239, 68, 68, 0.12)';
                    heroLatePill.style.color = '#ef4444';
                    heroLatePill.style.borderColor = 'rgba(239, 68, 68, 0.25)';
                    heroLatePill.textContent = `⏱️ Late by ${sheet.late_minutes}m`;
                    heroLatePill.title = `Shift: ${sheet.effective_shift_timing || 'Standard'}. Arrived late by ${sheet.late_minutes} minutes.`;
                }
            } else {
                heroLatePill.style.display = 'inline-flex';
                heroLatePill.style.background = 'rgba(16, 185, 129, 0.12)';
                heroLatePill.style.color = '#10b981';
                heroLatePill.style.borderColor = 'rgba(16, 185, 129, 0.25)';
                heroLatePill.textContent = '✓ On Time';
                heroLatePill.title = `On time for shift: ${sheet?.effective_shift_timing || 'Scheduled'}`;
            }
        }

        // Update Employee HOD Verification Badge & Print Button State
        const empSubHodBadge = document.getElementById('employee-sub-hod-check-badge');
        const empHodBadge = document.getElementById('employee-hod-check-badge');
        const empPrintBtn = document.getElementById('btn-employee-print-sheet');

        const requiresDualApproval = !!data?.requires_dual_approval;
        const isSubHodChecked = parseInt(sheet?.is_sub_hod_checked || data?.is_sub_hod_checked) === 1;
        const isHodChecked = parseInt(sheet?.is_hod_checked || data?.is_hod_checked) === 1;
        const deptSettings = data?.department_settings || {};
        const requireCheck = parseInt(deptSettings.require_hod_sheet_check) === 1;
        const blockPrint = requireCheck && (parseInt(deptSettings.block_print_before_hod_check) === 1);
        const canBypassHodCheckEmp = hasPermission('can_print_unverified_sheets');

        if (requiresDualApproval) {
            if (empSubHodBadge) {
                if (isHodChecked) {
                    empSubHodBadge.style.display = 'none';
                    attachWsChipPopover(empSubHodBadge, null);
                } else {
                    empSubHodBadge.style.display = 'inline-flex';
                    if (isSubHodChecked) {
                        empSubHodBadge.className = 'shift-chip';
                        empSubHodBadge.style.background = 'rgba(16, 185, 129, 0.1)';
                        empSubHodBadge.style.color = '#059669';
                        empSubHodBadge.style.border = '1px solid rgba(16, 185, 129, 0.3)';
                        empSubHodBadge.textContent = '✓ Sub-HOD Verified';
                        attachWsChipPopover(empSubHodBadge, {
                            title: 'Sub-HOD Verified',
                            dot: '#10b981',
                            rows: [
                                { label: 'Verified by', value: data?.sub_hod_checked_by_name || 'Sub-HOD' },
                                { label: 'Time', value: formatApprovalDateTime(data?.sub_hod_checked_at) }
                            ]
                        });
                    } else {
                        empSubHodBadge.className = 'shift-chip';
                        empSubHodBadge.style.background = 'rgba(245, 158, 11, 0.1)';
                        empSubHodBadge.style.color = '#b45309';
                        empSubHodBadge.style.border = '1px solid rgba(245, 158, 11, 0.3)';
                        empSubHodBadge.textContent = 'Pending Sub-HOD';
                        attachWsChipPopover(empSubHodBadge, {
                            title: 'Pending Sub-HOD Review',
                            dot: '#f59e0b',
                            note: 'Awaiting review and verification by your unit Sub-HOD.'
                        });
                    }
                }
            }

            if (empHodBadge) {
                if (isHodChecked) {
                    empHodBadge.style.display = 'inline-flex';
                    empHodBadge.className = 'shift-chip';
                    empHodBadge.style.background = 'rgba(16, 185, 129, 0.12)';
                    empHodBadge.style.color = '#047857';
                    empHodBadge.style.border = '1px solid rgba(16, 185, 129, 0.35)';
                    empHodBadge.textContent = '✓ Approved';
                    attachWsChipPopover(empHodBadge, {
                        title: 'Sheet Approved · HR Ready',
                        dot: '#059669',
                        rows: [
                            { label: 'Approved by', value: data?.hod_checked_by_name || 'Parent HOD' },
                            { label: 'Time', value: formatApprovalDateTime(data?.hod_checked_at) }
                        ]
                    });
                } else if (isSubHodChecked) {
                    empHodBadge.style.display = 'inline-flex';
                    empHodBadge.className = 'shift-chip';
                    empHodBadge.style.background = 'rgba(245, 158, 11, 0.12)';
                    empHodBadge.style.color = '#b45309';
                    empHodBadge.style.border = '1px solid rgba(245, 158, 11, 0.35)';
                    empHodBadge.textContent = 'Awaiting Parent HOD';
                    attachWsChipPopover(empHodBadge, {
                        title: 'Awaiting Parent HOD',
                        dot: '#f59e0b',
                        note: 'Verified by Sub-HOD. Awaiting final Parent HOD sign-off.'
                    });
                } else {
                    empHodBadge.style.display = 'none';
                    attachWsChipPopover(empHodBadge, null);
                }
            }
        } else {
            if (empSubHodBadge) {
                empSubHodBadge.style.display = 'none';
                attachWsChipPopover(empSubHodBadge, null);
            }

            if (empHodBadge) {
                if (requireCheck && isHodChecked) {
                    empHodBadge.style.display = 'inline-flex';
                    empHodBadge.className = 'shift-chip';
                    empHodBadge.style.background = 'rgba(16, 185, 129, 0.12)';
                    empHodBadge.style.color = '#047857';
                    empHodBadge.style.border = '1px solid rgba(16, 185, 129, 0.35)';
                    empHodBadge.textContent = '✓ HOD Verified';
                    attachWsChipPopover(empHodBadge, {
                        title: 'HOD Verified',
                        dot: '#059669',
                        rows: [
                            { label: 'Verified by', value: data?.hod_checked_by_name || 'HOD' },
                            { label: 'Time', value: formatApprovalDateTime(data?.hod_checked_at) }
                        ]
                    });
                } else if (requireCheck && !isHodChecked) {
                    empHodBadge.style.display = 'inline-flex';
                    empHodBadge.className = 'shift-chip';
                    empHodBadge.style.background = 'rgba(245, 158, 11, 0.12)';
                    empHodBadge.style.color = '#b45309';
                    empHodBadge.style.border = '1px solid rgba(245, 158, 11, 0.35)';
                    empHodBadge.textContent = 'Pending HOD';
                    attachWsChipPopover(empHodBadge, {
                        title: 'Pending HOD Review',
                        dot: '#f59e0b',
                        note: 'Awaiting review and verification by Head of Department.'
                    });
                } else {
                    empHodBadge.style.display = 'none';
                    empHodBadge.className = 'badge';
                    empHodBadge.textContent = '';
                    attachWsChipPopover(empHodBadge, null);
                }
            }
        }

        if (empPrintBtn) {
            const printSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>';
            const lockSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
            if (!canBypassHodCheckEmp && blockPrint && !isHodChecked) {
                empPrintBtn.innerHTML = `${lockSvg}<span>Print</span>`;
                empPrintBtn.className = 'btn btn-outline';
                empPrintBtn.style.opacity = '0.75';
                empPrintBtn.title = 'Print Restricted: Your worksheet must be verified and marked checked by your HOD before printing.';
            } else {
                empPrintBtn.innerHTML = `${printSvg}<span>Print</span>`;
                empPrintBtn.className = 'btn btn-outline';
                empPrintBtn.style.opacity = '1';
                empPrintBtn.title = 'Print official hourly worksheet';
            }
        }

        // Scheduled Shift tooltip on In/Out punch chip (clean top bar, no extra pill clutter)
        const schedShift = data?.scheduled_shift || null;
        const heroPunchChip = document.getElementById('hero-punch-chip');
        if (heroPunchChip) {
            heroPunchChip.title = schedShift ? `Scheduled Shift: ${schedShift}` : 'Today\'s Check-In and Check-Out times';
        }

        // Date status calculation
        const todayStr = getLocalDateString();
        const isToday = (AppState.selectedDate === todayStr);
        const isFuture = (AppState.selectedDate > todayStr);
        const isPast = (AppState.selectedDate < todayStr);
        const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hod' || hasPermission('can_inspect_sheets'));

        const timerElem = document.getElementById('duty-timer-digits');

        // Check if this is an active overnight shift from yesterday (check-in exists and not checked out/locked)
        const isOvernightActive = checkIn && !checkOut && (!sheet || !sheet.is_locked);

        if (isFuture && !isAdmin) {
            // Future dates: completely disable live check-in/out
            stopLiveTimer();
            if (timerElem) timerElem.textContent = '0:00:00';
            if (btnCheckIn) {
                btnCheckIn.style.display = 'none';
                btnCheckIn.disabled = true;
                btnCheckIn.title = "Live check-in is not allowed for future dates.";
            }
            if (btnCheckOut) {
                btnCheckOut.style.display = 'none';
                btnCheckOut.disabled = true;
                btnCheckOut.title = "";
            }
            if (btnSelfHoliday) btnSelfHoliday.style.display = 'none';
            if (completedChip) completedChip.style.display = 'none';
            if (nextDayBanner) nextDayBanner.style.display = 'none';
        } else if (isPast && !isOvernightActive && !isAdmin) {
            // Past dates with completed shift: show completed duty time
            stopLiveTimer();
            if (timerElem) timerElem.textContent = sheet ? (sheet.total_duty_hours || '0:00:00') : '0:00:00';
            if (btnCheckIn) {
                btnCheckIn.style.display = 'none';
                btnCheckIn.disabled = true;
                btnCheckIn.title = "Past date live check-in is closed.";
            }
            if (btnCheckOut) {
                btnCheckOut.style.display = 'none';
                btnCheckOut.disabled = true;
                btnCheckOut.title = "";
            }
            if (btnSelfHoliday) btnSelfHoliday.style.display = 'none';
            if (checkIn && checkOut) {
                if (completedChip) completedChip.style.display = 'inline-flex';
            } else {
                if (completedChip) completedChip.style.display = 'none';
            }
            if (nextDayBanner) nextDayBanner.style.display = 'none';
        } else {
            // Today OR Active Overnight Shift from yesterday (or Admin override)
            if (checkIn && !checkOut) {
                // Active duty: user checked in -> Check-in disappears, Check-out comes!
                const inDate = parseDateTime(AppState.selectedDate, checkIn);
                const now = new Date();
                const diffSecs = (inDate && !isNaN(inDate.getTime())) ? Math.max(0, Math.floor((now - inDate) / 1000)) : 0;
                startLiveTimer(diffSecs, checkIn, AppState.selectedDate);

                if (btnCheckIn) {
                    btnCheckIn.style.display = 'none';
                    btnCheckIn.disabled = true;
                    btnCheckIn.title = isPast ? "Active Night Shift in progress." : "Currently active on duty.";
                }
                if (btnCheckOut) {
                    btnCheckOut.style.display = 'inline-flex';
                    btnCheckOut.disabled = false;
                    btnCheckOut.title = isPast ? "Click to finish your night shift and lock sheet" : "Click to finish shift and submit sheet";
                }
                if (btnSelfHoliday) btnSelfHoliday.style.display = 'none';
                if (completedChip) completedChip.style.display = 'none';
                if (nextDayBanner) nextDayBanner.style.display = 'none';
            } else if (checkIn && checkOut) {
                // Completed duty: after checkout, both Check-In and Check-Out disappear!
                stopLiveTimer();
                if (timerElem) timerElem.textContent = sheet.total_duty_hours || '0:00:00';

                if (btnCheckIn) {
                    btnCheckIn.style.display = 'none';
                    btnCheckIn.disabled = true;
                    btnCheckIn.title = "Shift completed.";
                }
                if (btnCheckOut) {
                    btnCheckOut.style.display = 'none';
                    btnCheckOut.disabled = true;
                }
                if (btnSelfHoliday) btnSelfHoliday.style.display = 'none';
                if (completedChip) completedChip.style.display = 'inline-flex';
                if (nextDayBanner) nextDayBanner.style.display = isToday ? 'flex' : 'none';
            } else {
                // Fresh day today: user did not check in -> Check-in button shows, Check-out disappears!
                stopLiveTimer();
                if (timerElem) timerElem.textContent = '0:00:00';

                if (btnCheckIn) {
                    btnCheckIn.style.display = 'inline-flex';
                    btnCheckIn.disabled = false;
                    btnCheckIn.title = "Click to Check In for today";
                }
                if (btnCheckOut) {
                    btnCheckOut.style.display = 'none';
                    btnCheckOut.disabled = true;
                }
                if (btnSelfHoliday) btnSelfHoliday.style.display = 'inline-flex';
                if (completedChip) completedChip.style.display = 'none';
                if (nextDayBanner) nextDayBanner.style.display = 'none';
            }
        }
    }
}

function updateLockBadge(isLocked, canEdit) {
    const adminLockBadge = document.getElementById('sheet-lock-badge');
    const empLockBadge = document.getElementById('employee-sheet-lock-badge');
    const adminLockCtrl = document.getElementById('admin-unlock-btn');

    const badgeText = isLocked ? '🔒 Locked' : '🔓 Active';
    const badgeClass = isLocked ? 'badge-lock locked' : 'badge-lock unlocked';

    const allowedCols = (AppState.worksheetColumns || []).filter(c => c.is_visible && (c.editable_after_lock === 1 || c.editable_after_lock === '1')).map(c => c.column_label);
    const postLockHint = allowedCols.length > 0
        ? `Post-checkout editing permitted for: ${allowedCols.join(', ')}`
        : 'Worksheet is completely locked.';

    if (adminLockBadge) {
        if (adminLockBadge.classList.contains('ws-status-dot-badge')) {
            adminLockBadge.className = `ws-status-dot-badge ${isLocked ? 'locked' : 'unlocked'}`;
            adminLockBadge.innerHTML = `<span class="ws-dot"></span>${isLocked ? 'Locked' : 'Active'}`;
        } else {
            adminLockBadge.className = badgeClass;
            adminLockBadge.innerHTML = badgeText;
        }
        adminLockBadge.title = isLocked ? postLockHint : 'Sheet is active and unlocked';
    }
    if (empLockBadge) {
        empLockBadge.className = badgeClass;
        empLockBadge.innerHTML = badgeText;
        if (isLocked) empLockBadge.title = postLockHint;
    }

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;

    if (adminLockCtrl) {
        if (!hasPermission('can_unlock_sheets')) {
            adminLockCtrl.style.display = 'none';
        } else {
            const isMenuItem = adminLockCtrl.classList.contains('ws-action-menu-item');
            adminLockCtrl.style.display = isMenuItem ? 'flex' : 'inline-flex';
            if (isMenuItem) {
                const lbl = adminLockCtrl.querySelector('.ws-am-label');
                const sub = adminLockCtrl.querySelector('.ws-am-sub');
                const ico = adminLockCtrl.querySelector('.ws-am-ico');
                if (lbl) lbl.textContent = isLocked ? 'Unlock Sheet' : 'Lock Sheet';
                if (sub) sub.textContent = isLocked ? 'Allow employee edits' : 'Freeze employee edits';
                if (ico) {
                    ico.innerHTML = isLocked
                        ? '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 9.9-1"></path></svg>'
                        : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
                }
                adminLockCtrl.classList.toggle('is-unlock', !!isLocked);
            } else {
                adminLockCtrl.textContent = isLocked ? 'Unlock Sheet' : 'Lock Sheet';
                adminLockCtrl.className = isLocked ? 'btn btn-success' : 'btn btn-outline';
            }
        }
    }

    const btnLogMistake = document.getElementById('admin-btn-log-mistake');
    if (btnLogMistake) {
        btnLogMistake.style.display = 'none';
    }

    // Save button stays enabled so employees can paste/save links even when sheet is locked!
    const btnSave = document.getElementById('btn-save-sheet');
    if (btnSave) {
        if (isReadOnlyInspection) {
            btnSave.disabled = true;
            btnSave.style.display = 'none';
        } else {
            btnSave.disabled = false;
            btnSave.style.display = '';
            const saveSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>';
            if (isLocked && AppState.currentUser?.role !== 'admin' && AppState.currentUser?.role !== 'super_admin') {
                btnSave.innerHTML = `${saveSvg}<span>Save Links</span>`;
                btnSave.title = 'Save your added links/updates to this locked sheet';
            } else {
                btnSave.innerHTML = `${saveSvg}<span>Save Sheet</span>`;
                btnSave.title = 'Save all entries';
            }
        }
    }

    const btnAddRow = document.getElementById('btn-add-row');
    const btnAddRowBottom = document.getElementById('btn-add-row-bottom');
    const btnAddBreak = document.getElementById('btn-add-break');
    const btnAddBreakBottom = document.getElementById('btn-add-break-bottom');

    const syncAddButtons = (btn, defaultTitle) => {
        if (!btn) return;
        if (isReadOnlyInspection || !canEdit) {
            btn.disabled = true;
            btn.style.display = 'none';
            btn.title = isReadOnlyInspection
                ? "Inspection mode is read-only. Adding new rows is disabled."
                : "Worksheet is locked after checkout.";
        } else {
            btn.style.display = '';
            btn.disabled = false;
            btn.title = defaultTitle;
        }
    };

    syncAddButtons(btnAddRow, "Add a new work row");
    syncAddButtons(btnAddRowBottom, "Add a new work row at the bottom");
    syncAddButtons(btnAddBreak, "Log a prayer, lunch, tea, or downtime break");
    syncAddButtons(btnAddBreakBottom, "Add a break or downtime strip (Jumma, Lunch, Tea, or custom)");
}

function renderWorksheetTable(entries, canEdit) {
    const thead = document.getElementById('worksheet-table-head');
    const tbody = document.getElementById('worksheet-table-body');
    if (!tbody) return;

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;

    const visibleCols = getVisibleWorksheetColumns();
    const isAdmin = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_unlock_sheets')
    );
    const isLocked = !!(AppState.isLocked && !isAdmin);
    const effectiveCanEdit = canEdit && !isReadOnlyInspection;

    // Dynamically render table headers matching HOD custom order & labels
    if (thead) {
        thead.innerHTML = `
            <tr>
                ${visibleCols.map(col => {
            let w = 'auto';
            let minW = '120px';
            if (col.column_key === 'time_slot') { w = '16%'; minW = '150px'; }
            else if (col.column_key === 'content_type') { w = '15%'; minW = '145px'; }
            else if (col.column_key === 'department') { w = '15%'; minW = '145px'; }
            else if (col.column_key === 'link') { w = '18%'; minW = '160px'; }
            else if (col.column_key === 'title') { w = '26%'; minW = '190px'; }
            const isPostLock = !isReadOnlyInspection && isLocked && (col.editable_after_lock === 1 || col.editable_after_lock === '1');
            const headerBadge = isPostLock ? ' <span style="font-size: 10px; color: var(--success); font-weight: 700;">(Editable)</span>' : '';
            return `<th class="col-${escapeHtml(col.column_key)}" style="width: ${w}; min-width: ${minW};">${escapeHtml(col.column_label)}${headerBadge}</th>`;
        }).join('')}
                <th class="col-action" style="width: 4%; min-width: 45px; text-align: center;">Action</th>
            </tr>
        `;
    }

    tbody.innerHTML = '';
    const colCount = visibleCols.length + 1;

    if (!entries || entries.length === 0) {
        if (effectiveCanEdit && !isLocked) {
            addTableRow({}, effectiveCanEdit);
            addTableRow({}, effectiveCanEdit);
            addTableRow({}, effectiveCanEdit);
        } else {
            tbody.innerHTML = `<tr><td colspan="${colCount}" style="text-align: center; color: var(--text-muted); padding: 20px;">No entries logged for this date.</td></tr>`;
        }
    } else {
        entries.forEach(entry => {
            addTableRow(entry, effectiveCanEdit);
        });
    }

    setupWorksheetAutoSaveListeners();
}

// Helper to calculate consecutive next hour slot for adding rows seamlessly
function getSuggestedNextTimeSlot() {
    const rows = document.querySelectorAll('#worksheet-table-body tr.sheet-entry-row');
    if (rows.length === 0) return '';
    const lastRow = rows[rows.length - 1];
    const timeInput = lastRow.querySelector('.input-time');
    if (!timeInput || !timeInput.value.trim()) return '';

    const prevSlot = timeInput.value.trim();
    const match = prevSlot.match(/^(\d{1,2}(?::\d{1,2})?)\s*(AM|PM)?\s*(?:to|-)\s*(\d{1,2}(?::\d{1,2})?)\s*(AM|PM)?$/i);
    if (match) {
        const sTime = match[1];
        const eTime = match[3];
        const sHour = parseInt(sTime.split(':')[0], 10);
        const parts = eTime.split(':');
        let h = parseInt(parts[0], 10);
        const m = parts[1] || '00';

        // Accurately infer meridiem when previous slot omitted AM/PM (e.g. "10:18 to 11:18")
        let inferredStartAmpm = null;
        const ciRaw = AppState.currentSheet?.check_in_time || '';
        const ci24 = ciRaw.match(/^(\d{1,2}):(\d{2})/);
        if (!match[2] && !match[4]) {
            if (ci24 && !/am|pm/i.test(ciRaw)) {
                const ciH = parseInt(ci24[1], 10);
                inferredStartAmpm = ciH >= 12 ? 'PM' : 'AM';
            } else {
                inferredStartAmpm = (sHour >= 7 && sHour <= 11) ? 'AM' : 'PM';
            }
        }

        const sAmpm = (match[2] || inferredStartAmpm || 'PM').toUpperCase();
        let eAmpm;
        if (match[4]) {
            eAmpm = match[4].toUpperCase();
        } else if (match[2]) {
            eAmpm = (sHour < 12 && h === 12) ? (sAmpm === 'AM' ? 'PM' : 'AM') : sAmpm;
        } else {
            // No AM/PM on either side: flip across 12 (e.g. 11:57 AM -> 12:57 PM)
            eAmpm = (sHour < 12 && h === 12) ? (sAmpm === 'AM' ? 'PM' : 'AM') : sAmpm;
        }

        if (!isNaN(h)) {
            let nextH = h + 1;
            let nextAmpm = eAmpm;
            if (nextH === 12) {
                nextAmpm = (eAmpm === 'AM') ? 'PM' : 'AM';
            } else if (nextH > 12) {
                nextH = 1;
            }
            const nextEndStr = (parts.length > 1) ? `${String(nextH).padStart(2, '0')}:${m}` : `${nextH}:00`;
            return `${eTime} to ${nextEndStr} ${nextAmpm}`;
        }
    }
    return '';
}

function closeAdminActionsMenu() {
    const menu = document.getElementById('admin-ws-actions-menu');
    if (menu) menu.style.display = 'none';
    const trigger = document.getElementById('admin-btn-actions-menu');
    if (trigger) trigger.classList.remove('is-open');
}

function toggleAdminActionsMenu(btnEl, ev) {
    if (ev) ev.stopPropagation();
    const menu = document.getElementById('admin-ws-actions-menu');
    if (!menu || !btnEl) return;

    if (menu.style.display === 'block') {
        closeAdminActionsMenu();
        return;
    }

    closeBreakPresetMenu();
    btnEl.classList.add('is-open');
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    const rect = btnEl.getBoundingClientRect();
    const menuRect = menu.getBoundingClientRect();
    const vpW = window.innerWidth || document.documentElement.clientWidth;
    const vpH = window.innerHeight || document.documentElement.clientHeight;

    let top = rect.bottom + 6;
    if (top + menuRect.height > vpH - 12) {
        top = Math.max(12, rect.top - menuRect.height - 6);
    }

    let left = rect.right - menuRect.width;
    if (left < 12) left = 12;
    if (left + menuRect.width > vpW - 12) {
        left = Math.max(12, vpW - menuRect.width - 12);
    }

    menu.style.top = `${Math.round(top)}px`;
    menu.style.left = `${Math.round(left)}px`;
    menu.style.visibility = 'visible';

    if (!window._wsAdminActionsMenuBound) {
        window._wsAdminActionsMenuBound = true;
        document.addEventListener('click', (e) => {
            const m = document.getElementById('admin-ws-actions-menu');
            if (!m || m.style.display !== 'block') return;
            if (!m.contains(e.target) && !e.target.closest('#admin-btn-actions-menu')) {
                closeAdminActionsMenu();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAdminActionsMenu();
        });
        window.addEventListener('scroll', closeAdminActionsMenu, true);
    }
}

function closeBreakPresetMenu() {
    const menu = document.getElementById('ws-break-preset-menu');
    if (menu) menu.style.display = 'none';
}

function toggleBreakPresetMenu(btnEl, ev) {
    if (ev) ev.stopPropagation();
    const menu = document.getElementById('ws-break-preset-menu');
    if (!menu || !btnEl) return;

    if (btnEl.disabled) return;

    const isOpen = menu.style.display === 'block';
    if (isOpen && menu._anchorBtn === btnEl) {
        closeBreakPresetMenu();
        return;
    }

    menu._anchorBtn = btnEl;
    menu.style.visibility = 'hidden';
    menu.style.display = 'block';

    const rect = btnEl.getBoundingClientRect();
    const menuRect = menu.getBoundingClientRect();
    const vpW = window.innerWidth || document.documentElement.clientWidth;
    const vpH = window.innerHeight || document.documentElement.clientHeight;

    // Prefer opening above the bottom button and below the top button if space permits
    let top = rect.top - menuRect.height - 8;
    if (top < 12) {
        top = rect.bottom + 8;
    }
    if (top + menuRect.height > vpH - 12) {
        top = Math.max(12, vpH - menuRect.height - 12);
    }

    let left = rect.left;
    if (left + menuRect.width > vpW - 12) {
        left = Math.max(12, vpW - menuRect.width - 12);
    }

    menu.style.top = `${Math.round(top)}px`;
    menu.style.left = `${Math.round(left)}px`;
    menu.style.visibility = 'visible';

    if (!window._wsBreakMenuBound) {
        window._wsBreakMenuBound = true;
        document.addEventListener('click', (e) => {
            const m = document.getElementById('ws-break-preset-menu');
            if (!m || m.style.display !== 'block') return;
            if (!m.contains(e.target) && !e.target.closest('#btn-add-break, #btn-add-break-bottom')) {
                closeBreakPresetMenu();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeBreakPresetMenu();
        });
        window.addEventListener('scroll', closeBreakPresetMenu, true);
    }
}

function addNewBreakRow(presetLabel = '', focusLabel = false) {
    closeBreakPresetMenu();
    const tbody = document.getElementById('worksheet-table-body');
    if (!tbody) return;

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;

    if (isReadOnlyInspection) {
        showToast("Inspection mode is read-only (view & print only). Adding breaks is disabled.", "warning");
        return;
    }

    const isAdmin = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_unlock_sheets')
    );
    const canEdit = isAdmin || !AppState.isLocked;

    if (!canEdit) {
        showToast("Worksheet is locked after checkout. Adding new entries is disabled.", "warning");
        return;
    }

    const suggestedTimeSlot = getSuggestedNextTimeSlot();

    addTableRow({
        entry_type: 'break',
        time_slot: suggestedTimeSlot,
        content_type: '',
        department: '',
        link: '',
        title: presetLabel
    }, canEdit, focusLabel ? 'label' : 'auto');

    triggerAutoSave(300);
}

function addTableRow(data = {}, canEdit = true, focusNew = false) {
    const tbody = document.getElementById('worksheet-table-body');
    if (!tbody) return;

    // Remove empty placeholder row if present
    const emptyPlaceholder = tbody.querySelector('tr:not(.sheet-entry-row)');
    if (emptyPlaceholder) emptyPlaceholder.remove();

    const isBreakRow = (String(data.entry_type || '').toLowerCase() === 'break');
    const row = document.createElement('tr');
    row.className = isBreakRow ? 'sheet-entry-row sheet-break-row' : 'sheet-entry-row';
    row.dataset.entryType = isBreakRow ? 'break' : 'work';

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;

    const visibleCols = getVisibleWorksheetColumns();
    const isAdmin = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_unlock_sheets')
    );
    const isLocked = !!(AppState.isLocked && !isAdmin);
    const customData = data.custom_data || {};

    let cellsHtml = '';

    if (isBreakRow) {
        const isEditableBreak = !isReadOnlyInspection && canEdit && !isLocked;
        const disabledAttr = isEditableBreak ? '' : 'disabled';
        const titleHint = isReadOnlyInspection
            ? ' title="Read-only view in Employee Inspector"'
            : (isLocked ? ' title="Locked (Duty checkout finalized)"' : '');

        const timeVal = data.time_slot || '';
        const breakText = data.title || '';
        const hasTimeCol = visibleCols.some(c => c.column_key === 'time_slot' || c.column_type === 'time');
        const spanCols = Math.max(1, visibleCols.length - (hasTimeCol ? 1 : 0));

        if (hasTimeCol) {
            cellsHtml += `
                <td class="col-time-slot" data-col="time_slot">
                    <input type="text" class="input-time input-control input-sheet-field ws-break-time-input" data-key="time_slot" placeholder="e.g. 01:00 to 02:15 PM" value="${escapeHtml(timeVal)}" style="width: 100%; font-weight: 600;" ${disabledAttr}${titleHint}>
                </td>
            `;
        }

        cellsHtml += `
            <td colspan="${spanCols}" class="col-break-banner" data-col="title">
                <div class="ws-break-banner-inner">
                    <span class="ws-break-pill">BREAK</span>
                    <input type="text" class="input-title input-break-label input-control input-sheet-field" data-key="title" autocomplete="off" placeholder="Enter break reason..." value="${escapeHtml(breakText)}" ${disabledAttr}${titleHint}>
                </div>
            </td>
        `;

        cellsHtml += `
            <td class="col-action" style="text-align: center; white-space: nowrap;">
                ${isEditableBreak ? '<button type="button" class="btn-icon-del" onclick="removeTableRow(this)" title="Delete Break Row">🗑️</button>' : (isLocked ? '<span style="color: var(--text-dim); font-size: 11px;" title="Rows cannot be deleted after shift checkout">🔒</span>' : (isReadOnlyInspection ? '<span style="color: var(--text-dim); font-size: 11px;" title="Read-only view">👁️</span>' : ''))}
            </td>
        `;

        row.innerHTML = cellsHtml;
        tbody.appendChild(row);

        if (focusNew) {
            setTimeout(() => {
                const labelInput = row.querySelector('.input-break-label');
                const timeInput = row.querySelector('.input-time');
                let targetInput = labelInput;
                if (focusNew !== 'label' && timeInput && !timeInput.value.trim()) {
                    targetInput = timeInput;
                }
                if (targetInput && !targetInput.disabled) {
                    targetInput.focus();
                    targetInput.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }, 50);
        }
        return;
    }

    visibleCols.forEach(col => {
        const key = col.column_key;
        const type = col.column_type;
        const label = col.column_label;

        // Check if this column is permitted to be edited after checkout
        const isPostLockEditable = isLocked && (col.editable_after_lock === 1 || col.editable_after_lock === '1');
        const isColEditable = !isReadOnlyInspection && (canEdit || isPostLockEditable);
        const disabledAttr = isColEditable ? '' : 'disabled';
        const postLockStyle = isPostLockEditable ? 'border-color: rgba(16, 185, 129, 0.6); box-shadow: 0 0 0 1px rgba(16, 185, 129, 0.15);' : '';
        const postLockTitle = isReadOnlyInspection
            ? ' title="Read-only view in Employee Inspector"'
            : (isPostLockEditable ? ' title="Editable after checkout (post-duty update permitted)"' : (isLocked ? ' title="Locked (Duty checkout finalized)"' : ''));

        // Extract value
        let val = '';
        if (key === 'time_slot') val = data.time_slot || '';
        else if (key === 'content_type') val = data.content_type || '';
        else if (key === 'department') val = data.department || '';
        else if (key === 'link') {
            const rawL = data.link || '';
            val = (rawL === 'upload' ? '' : rawL);
        }
        else if (key === 'title') val = data.title || '';
        else {
            val = customData[key] !== undefined ? customData[key] : (data[key] || '');
        }

        if (key === 'time_slot' || type === 'time') {
            cellsHtml += `
                <td class="col-time-slot" data-col="${escapeHtml(key)}">
                    <input type="text" class="input-time input-control input-sheet-field" data-key="${escapeHtml(key)}" placeholder="e.g. 5:00 to 6:00 AM" value="${escapeHtml(val)}" style="width: 100%; font-weight: 600; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                </td>
            `;
        } else if (key === 'content_type') {
            const availTypes = getAvailableContentTypes();
            let typeOptions = `<option value="" ${!val ? 'selected' : ''}>-- Select ${escapeHtml(label)} --</option>`;
            let typeFound = false;
            availTypes.forEach(t => {
                const isSel = (t.toLowerCase() === val.toLowerCase());
                if (isSel) typeFound = true;
                typeOptions += `<option value="${escapeHtml(t)}" ${isSel ? 'selected' : ''}>${escapeHtml(t)}</option>`;
            });
            if (val && !typeFound) {
                typeOptions += `<option value="${escapeHtml(val)}" selected>${escapeHtml(val)} (Custom)</option>`;
            }
            cellsHtml += `
                <td class="col-content-type" data-col="${escapeHtml(key)}">
                    <select class="select-content-type input-control input-sheet-field" data-key="${escapeHtml(key)}" style="width: 100%; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                        ${typeOptions}
                    </select>
                </td>
            `;
        } else if (key === 'department') {
            const availDepts = getAvailableTrackingDepts();
            let deptOptions = `<option value="" ${!val ? 'selected' : ''}>-- Select ${escapeHtml(label)} --</option>`;
            let deptFound = false;
            availDepts.forEach(d => {
                const isSel = (d.toLowerCase() === val.toLowerCase());
                if (isSel) deptFound = true;
                deptOptions += `<option value="${escapeHtml(d)}" ${isSel ? 'selected' : ''}>${escapeHtml(d)}</option>`;
            });
            if (val && !deptFound) {
                deptOptions += `<option value="${escapeHtml(val)}" selected>${escapeHtml(val)} (Custom)</option>`;
            }
            cellsHtml += `
                <td class="col-department" data-col="${escapeHtml(key)}">
                    <select class="select-dept input-control input-sheet-field" data-key="${escapeHtml(key)}" style="width: 100%; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                        ${deptOptions}
                    </select>
                </td>
            `;
        } else if (type === 'select') {
            const opts = Array.isArray(col.options) ? col.options : [];
            let optHtml = `<option value="" ${!val ? 'selected' : ''}>-- Select ${escapeHtml(label)} --</option>`;
            opts.forEach(op => {
                const isSel = (String(op).toLowerCase() === String(val).toLowerCase());
                optHtml += `<option value="${escapeHtml(op)}" ${isSel ? 'selected' : ''}>${escapeHtml(op)}</option>`;
            });
            if (val && !opts.some(o => String(o).toLowerCase() === String(val).toLowerCase())) {
                optHtml += `<option value="${escapeHtml(val)}" selected>${escapeHtml(val)}</option>`;
            }
            cellsHtml += `
                <td class="col-custom-select" data-col="${escapeHtml(key)}">
                    <select class="input-control input-sheet-field" data-key="${escapeHtml(key)}" style="width: 100%; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                        ${optHtml}
                    </select>
                </td>
            `;
        } else if (type === 'link' || key === 'link') {
            cellsHtml += `
                <td class="col-link" data-col="${escapeHtml(key)}">
                    <input type="text" class="input-link input-control input-sheet-field" data-key="${escapeHtml(key)}" placeholder="Paste link or drive URL..." value="${escapeHtml(val)}" style="width: 100%; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                </td>
            `;
        } else if (type === 'number') {
            cellsHtml += `
                <td class="col-number" data-col="${escapeHtml(key)}">
                    <input type="number" class="input-control input-sheet-field" data-key="${escapeHtml(key)}" placeholder="0" value="${escapeHtml(val)}" style="width: 100%; font-weight: 600; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                </td>
            `;
        } else {
            // Default text input
            cellsHtml += `
                <td class="col-description" data-col="${escapeHtml(key)}">
                    <input type="text" class="input-title input-control input-sheet-field" data-key="${escapeHtml(key)}" placeholder="${escapeHtml(label)}..." value="${escapeHtml(val)}" style="width: 100%; ${postLockStyle}" ${disabledAttr}${postLockTitle}>
                </td>
            `;
        }
    });

    // Action column with row-level quality mistake button for supervisors
    const rowEntryId = data?.id || null;
    let mistakeBtnHtml = '';
    const canLogMistakes = hasPermission('can_log_mistakes');
    if (canLogMistakes && rowEntryId) {
        const rowMistakes = (Array.isArray(AppState.currentSheetMistakes))
            ? AppState.currentSheetMistakes.filter(m => m.entry_id == rowEntryId)
            : [];
        const hasMistake = rowMistakes.length > 0;
        mistakeBtnHtml = `
            <button type="button" class="btn-icon" style="padding: 2px 6px; font-size: 11px; margin-right: 4px; border-radius: 6px; cursor: pointer; ${hasMistake ? 'background: #fee2e2; border: 1px solid #f87171; color: #dc2626;' : 'background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.25); color: #d97706;'}" onclick="openAddMistakeModal(${rowEntryId})" title="${hasMistake ? `${rowMistakes.length} Mistake(s) logged on this row. Click to view/add.` : 'Log mistake for this task row'}">
                ⚠️${hasMistake ? `<span style="font-weight: 800; font-size: 10px; margin-left: 2px;">${rowMistakes.length}</span>` : ''}
            </button>
        `;
    }

    cellsHtml += `
        <td class="col-action" style="text-align: center; white-space: nowrap;">
            ${mistakeBtnHtml}
            ${(!isReadOnlyInspection && canEdit && !isLocked) ? '<button type="button" class="btn-icon-del" onclick="removeTableRow(this)" title="Delete Row">🗑️</button>' : (isLocked ? '<span style="color: var(--text-dim); font-size: 11px;" title="Rows cannot be deleted after shift checkout">🔒</span>' : (isReadOnlyInspection ? '<span style="color: var(--text-dim); font-size: 11px;" title="Read-only view">👁️</span>' : ''))}
        </td>
    `;

    row.innerHTML = cellsHtml;
    tbody.appendChild(row);

    if (focusNew) {
        setTimeout(() => {
            const firstInput = row.querySelector('.input-sheet-field');
            if (firstInput) {
                firstInput.focus();
                firstInput.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }, 50);
    }
}

// Add a new row directly below the last row
function addNewRowBelow() {
    const tbody = document.getElementById('worksheet-table-body');
    if (!tbody) return;

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;

    if (isReadOnlyInspection) {
        showToast("Inspection mode is read-only (view & print only). Adding rows is disabled.", "warning");
        return;
    }

    const isAdmin = AppState.currentUser && (
        AppState.currentUser.role === 'admin' ||
        AppState.currentUser.role === 'super_admin' ||
        AppState.currentUser.role === 'hod' ||
        hasPermission('can_unlock_sheets')
    );
    const canEdit = isAdmin || !AppState.isLocked;

    if (!canEdit) {
        showToast("Worksheet is locked after checkout. Adding new rows is disabled.", "warning");
        return;
    }

    const suggestedTimeSlot = getSuggestedNextTimeSlot();

    addTableRow({
        time_slot: suggestedTimeSlot,
        content_type: '',
        department: '',
        link: '',
        title: ''
    }, canEdit, true);

    // Auto-save the new row immediately
    triggerAutoSave(300);
}

function removeTableRow(btn) {
    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    if (isOther && !canManage) {
        showToast("Inspection mode is read-only. Deleting rows is disabled.", "warning");
        return;
    }

    const row = btn.closest('tr');
    if (row) {
        row.remove();
        triggerAutoSave(200);
    }
}

// Auto-Save Management & Indicators
function formatShortTime(dateStr) {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr.replace(' ', 'T'));
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    } catch (e) {
        return dateStr;
    }
}

let autoSaveTimer = null;

function updateSaveIndicator(status, text) {
    const iconEl = document.getElementById('save-indicator-icon');
    const textEl = document.getElementById('save-indicator-text');
    if (!textEl) return;

    if (status === 'saving') {
        if (iconEl) iconEl.textContent = '💾';
        textEl.textContent = text || 'Saving changes...';
        textEl.style.color = 'var(--primary)';
    } else if (status === 'saved') {
        if (iconEl) iconEl.textContent = '✅';
        textEl.textContent = text || `Auto-saved at ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
        textEl.style.color = '#10b981';
    } else if (status === 'error') {
        if (iconEl) iconEl.textContent = '⚠️';
        textEl.textContent = text || 'Saved locally in browser';
        textEl.style.color = '#f59e0b';
    } else {
        if (iconEl) iconEl.textContent = '☁️';
        textEl.textContent = text || 'Auto-save ready';
        textEl.style.color = 'var(--text-muted)';
    }
}

// Local Draft & Offline Protection Helpers
function getDraftStorageKey(empId, date) {
    return `worksheet_draft_${empId || 1}_${date || getLocalDateString()}`;
}

function saveLocalDraft() {
    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    if (isOther && !canManage) return; // Do not overwrite drafts in read-only inspection mode

    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    if (!empId || !date) return;

    const rows = document.querySelectorAll('#worksheet-table-body tr.sheet-entry-row');
    const entries = [];
    rows.forEach(r => {
        const isBreak = r.dataset.entryType === 'break';
        const entry = {
            entry_type: isBreak ? 'break' : 'work',
            time_slot: '',
            content_type: '',
            department: '',
            link: '',
            title: '',
            count_val: isBreak ? 0 : 1,
            custom_data: {}
        };
        const fields = r.querySelectorAll('.input-sheet-field');
        if (fields.length > 0) {
            fields.forEach(f => {
                const k = f.getAttribute('data-key');
                const v = f.value || '';
                if (k === 'time_slot') entry.time_slot = v;
                else if (k === 'content_type') entry.content_type = isBreak ? '' : v;
                else if (k === 'department') entry.department = isBreak ? '' : v;
                else if (k === 'link') entry.link = isBreak ? '' : (v === 'upload' ? '' : v);
                else if (k === 'title') entry.title = v;
                else if (!isBreak) {
                    entry.custom_data[k] = v;
                    entry[k] = v;
                }
            });
        } else {
            entry.time_slot = r.querySelector('.input-time')?.value || '';
            entry.content_type = isBreak ? '' : (r.querySelector('.select-content-type')?.value || '');
            entry.department = isBreak ? '' : (r.querySelector('.select-dept')?.value || '');
            const rawLink = isBreak ? '' : (r.querySelector('.input-link')?.value || '');
            entry.link = (rawLink === 'upload' ? '' : rawLink);
            entry.title = r.querySelector('.input-title')?.value || '';
        }

        const hasCore = entry.title.trim() || entry.time_slot.trim() || entry.link.trim();
        const hasCustom = Object.values(entry.custom_data).some(x => String(x).trim() !== '');

        if (hasCore || hasCustom) {
            entries.push(entry);
        }
    });

    const workSummary = document.getElementById('worksheet-work-summary')?.value || '';
    const remarks = document.getElementById('worksheet-remarks')?.value || '';

    try {
        const draft = {
            entries,
            work_summary: workSummary,
            remarks: remarks,
            timestamp: Date.now()
        };
        localStorage.setItem(getDraftStorageKey(empId, date), JSON.stringify(draft));
    } catch (e) {
        console.warn("Could not save local draft:", e);
    }
}

function getLocalDraft(empId, date) {
    try {
        const raw = localStorage.getItem(getDraftStorageKey(empId, date));
        if (!raw) return null;
        return JSON.parse(raw);
    } catch (e) {
        return null;
    }
}

function clearLocalDraft(empId, date) {
    try {
        localStorage.removeItem(getDraftStorageKey(empId, date));
    } catch (e) { }
}

function restoreLocalDraft() {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const draft = getLocalDraft(empId, date);
    if (!draft || !draft.entries || draft.entries.length === 0) {
        showToast("No offline draft entries found to restore.", "info");
        return;
    }

    renderWorksheetTable(draft.entries, true);
    if (draft.work_summary !== undefined) {
        const summaryEl = document.getElementById('worksheet-work-summary');
        if (summaryEl) summaryEl.value = draft.work_summary;
    }
    if (draft.remarks !== undefined) {
        const remarksEl = document.getElementById('worksheet-remarks');
        if (remarksEl) remarksEl.value = draft.remarks;
    }

    const banner = document.getElementById('worksheet-draft-banner');
    if (banner) banner.style.display = 'none';

    showToast("Draft entries restored! Syncing to database...", "success");
    saveCurrentWorksheet(true);
}

function discardLocalDraft() {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    clearLocalDraft(empId, date);
    const banner = document.getElementById('worksheet-draft-banner');
    if (banner) banner.style.display = 'none';
    showToast("Offline draft dismissed.", "info");
}

async function flushPendingAutoSave() {
    if (autoSaveTimer) {
        clearTimeout(autoSaveTimer);
        autoSaveTimer = null;
        if (AppState.pendingAutoSaveDate) {
            const pDate = AppState.pendingAutoSaveDate;
            const pEmp = AppState.pendingAutoSaveEmpId;
            AppState.pendingAutoSaveDate = null;
            AppState.pendingAutoSaveEmpId = null;
            try {
                await saveCurrentWorksheet(false, true, pDate, pEmp);
            } catch (e) {
                console.warn("Could not flush pending auto-save:", e);
            }
        }
    }
}

function triggerAutoSave(delayMs = 700) {
    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    if (isOther && !canManage) return; // Do not auto-save in read-only inspection mode
    if (AppState.isLoadingSheet) return; // Do not auto-save while sheet is in the middle of loading

    // Lock the date and employee ID to this edit action
    AppState.pendingAutoSaveDate = AppState.selectedDate;
    AppState.pendingAutoSaveEmpId = getActiveWorksheetEmpId();

    // 1. Instantly write to browser local storage on every single keystroke (Zero data loss guarantee)
    saveLocalDraft();

    updateSaveIndicator('saving', 'Saving changes...');
    if (autoSaveTimer) clearTimeout(autoSaveTimer);

    const lockedDate = AppState.pendingAutoSaveDate;
    const lockedEmpId = AppState.pendingAutoSaveEmpId;

    autoSaveTimer = setTimeout(async () => {
        try {
            await saveCurrentWorksheet(false, true, lockedDate, lockedEmpId);
        } catch (e) {
            updateSaveIndicator('error', 'Saved offline in browser');
        }
    }, delayMs);
}

function setupWorksheetAutoSaveListeners() {
    const tbody = document.getElementById('worksheet-table-body');
    if (tbody && !tbody._hasAutoSaveListeners) {
        tbody._hasAutoSaveListeners = true;

        tbody.addEventListener('input', (e) => {
            if (e.target.matches('.input-sheet-field, .input-time, .input-link, .input-title')) {
                triggerAutoSave(700);
            }
        });

        tbody.addEventListener('change', (e) => {
            if (e.target.matches('.input-sheet-field, .select-content-type, .select-dept, select')) {
                triggerAutoSave(200);
            }
        });
    }

    const summaryInput = document.getElementById('worksheet-work-summary');
    const remarksInput = document.getElementById('worksheet-remarks');

    if (summaryInput && !summaryInput._hasAutoSave) {
        summaryInput._hasAutoSave = true;
        summaryInput.addEventListener('input', () => triggerAutoSave(800));
    }
    if (remarksInput && !remarksInput._hasAutoSave) {
        remarksInput._hasAutoSave = true;
        remarksInput.addEventListener('input', () => triggerAutoSave(800));
    }
}

function renderWorksheetSummary(sheet) {
    const summaryInput = document.getElementById('worksheet-work-summary');
    const remarksInput = document.getElementById('worksheet-remarks');

    // Protect active typing in summary or remarks from being blown away on reload
    if (summaryInput && document.activeElement !== summaryInput) {
        summaryInput.value = sheet ? (sheet.work_summary || '') : '';
    }
    if (remarksInput && document.activeElement !== remarksInput) {
        remarksInput.value = sheet ? (sheet.remarks || '') : '';
    }

    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    const isReadOnlyInspection = isOther && !canManage;
    const isLocked = !!(AppState.isLocked && !canManage);

    const isDisabledSummary = isReadOnlyInspection || isLocked;
    if (summaryInput) {
        summaryInput.disabled = isDisabledSummary;
        if (isReadOnlyInspection) summaryInput.title = "Read-only inspection mode";
    }
    const autoCalcBtn = document.getElementById('btn-auto-calc-summary');
    if (autoCalcBtn) {
        autoCalcBtn.style.display = isDisabledSummary ? 'none' : 'inline-flex';
    }
    if (remarksInput) {
        remarksInput.disabled = isDisabledSummary;
        if (isReadOnlyInspection) remarksInput.title = "Read-only inspection mode";
    }
}

// Auto-calculate accurate work summary counts from logged table entries (matches Matrix Reports counting)
function autoCalculateWorkSummary() {
    const rows = document.querySelectorAll('#worksheet-table-body tr.sheet-entry-row');
    const summaryInput = document.getElementById('worksheet-work-summary');
    if (!summaryInput) return;

    if (summaryInput.disabled) {
        showToast("Work summary is locked for this sheet.", "warning");
        return;
    }

    const isStrictBreakTitle = (txt) => {
        const s = (txt || '').trim().toLowerCase();
        if (!s) return false;
        return /^(lunch|tea|coffee|namaz|prayer|dinner|short)?\s*(break|lunch|namaz|prayer)$/.test(s);
    };

    const parsedRows = [];
    rows.forEach(r => {
        if (r.dataset.entryType === 'break') return;

        let dept = '';
        let type = '';
        let title = '';
        let link = '';
        let customQty = null;
        let firstCustomCategory = '';
        let hasCustomWork = false;

        const fields = r.querySelectorAll('.input-sheet-field');
        if (fields.length > 0) {
            fields.forEach(f => {
                const k = (f.getAttribute('data-key') || '').trim();
                const v = (f.value || '').trim();
                if (k === 'time_slot') return;
                if (k === 'department') dept = v;
                else if (k === 'content_type') type = v;
                else if (k === 'title') title = v;
                else if (k === 'link') link = (v === 'upload' ? '' : v);
                else if (v !== '') {
                    hasCustomWork = true;
                    const kl = k.toLowerCase();
                    if ((kl === 'qty' || kl === 'quantity' || kl === 'count' || kl === 'count_val') && /^\d+$/.test(v)) {
                        const qn = parseInt(v, 10);
                        if (qn > 0 && qn <= 500) customQty = qn;
                    } else if (!firstCustomCategory && f.tagName === 'SELECT') {
                        firstCustomCategory = v;
                    }
                }
            });
        } else {
            dept = (r.querySelector('.select-dept')?.value || '').trim();
            type = (r.querySelector('.select-content-type')?.value || '').trim();
            title = (r.querySelector('.input-title')?.value || '').trim();
            const rawLink = (r.querySelector('.input-link')?.value || '').trim();
            link = (rawLink === 'upload' ? '' : rawLink);
        }

        // Skip empty rows (ignore rows that only have time_slot)
        const hasAnyWork = !!(title || link || hasCustomWork);
        if (!hasAnyWork) return;

        // Skip pure break rows (never falsely skips "Breaking News" etc.)
        if (!link && !hasCustomWork && isStrictBreakTitle(title)) return;

        // Matches backend api/sheets.php & Matrix Reports: 1 work entry = 1 item (unless explicit qty/count column)
        const count = customQty !== null ? customQty : 1;

        parsedRows.push({
            dept,
            type: type || firstCustomCategory,
            count
        });
    });

    if (parsedRows.length === 0) {
        showToast("No logged work entries found to calculate summary.", "info");
        return;
    }

    const totalItems = parsedRows.reduce((acc, item) => acc + item.count, 0);
    const hasAnyDept = parsedRows.some(p => p.dept !== '');
    const hasAnyType = parsedRows.some(p => p.type !== '');

    const sections = [];

    if (hasAnyDept && hasAnyType) {
        const deptCounts = {};
        parsedRows.forEach(p => {
            const dKey = p.dept || 'General';
            const tKey = p.type || 'Other';
            if (!deptCounts[dKey]) deptCounts[dKey] = {};
            deptCounts[dKey][tKey] = (deptCounts[dKey][tKey] || 0) + p.count;
        });
        for (const [dName, typesObj] of Object.entries(deptCounts)) {
            const parts = Object.entries(typesObj).map(([t, cnt]) => `${t}: ${cnt}`).join(', ');
            sections.push(`${dName} (${parts})`);
        }
        sections.push(`Total: ${totalItems}`);
    } else if (hasAnyType) {
        const typeCounts = {};
        parsedRows.forEach(p => {
            const tKey = p.type || 'Other';
            typeCounts[tKey] = (typeCounts[tKey] || 0) + p.count;
        });
        const parts = Object.entries(typeCounts).map(([t, cnt]) => `${t}: ${cnt}`).join(', ');
        sections.push(parts);
        sections.push(`Total: ${totalItems}`);
    } else if (hasAnyDept) {
        const deptCounts = {};
        parsedRows.forEach(p => {
            const dKey = p.dept || 'General';
            deptCounts[dKey] = (deptCounts[dKey] || 0) + p.count;
        });
        const parts = Object.entries(deptCounts).map(([d, cnt]) => `${d}: ${cnt}`).join(', ');
        sections.push(parts);
        sections.push(`Total: ${totalItems}`);
    } else {
        sections.push(`Completed Activities: ${totalItems}`);
    }

    summaryInput.value = sections.join(' | ');
    triggerAutoSave(300);
    showToast(`Summary calculated (${totalItems} ${totalItems === 1 ? 'entry' : 'entries'}).`, "success");
}

// Employee Check-In Action
async function handleCheckIn() {
    const todayStr = getLocalDateString();
    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hod');
    if (AppState.selectedDate !== todayStr && !isAdmin) {
        showToast(`Check-In is only permitted on Today's date (${todayStr}).`, "error");
        return;
    }

    const empId = AppState.currentUser ? AppState.currentUser.id : 1;
    const nowTime = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'check_in',
                employee_id: empId,
                date: AppState.selectedDate,
                time: nowTime
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            await loadDailyWorksheet();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Check-in failed.", "error");
    }
}

// Employee Check-Out Action (Supports Overnight / Cross-Midnight Shifts)
async function handleCheckOut() {
    const todayStr = getLocalDateString();
    const isAdmin = AppState.currentUser && (AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'hod');
    const isOngoingShift = AppState.currentSheet && AppState.currentSheet.check_in_time && !AppState.currentSheet.check_out_time && (!AppState.currentSheet.is_locked);

    // Allow check-out if it is an active ongoing shift (e.g. night shift started yesterday) or if viewing today
    if (!isOngoingShift && AppState.selectedDate !== todayStr && !isAdmin) {
        showToast(`Check-Out is only permitted for active ongoing shifts or today's date (${todayStr}).`, "error");
        return;
    }

    const confirmed = await showConfirmDialog({
        title: "Confirm Duty Shift Check-Out",
        message: "Are you sure you want to check out now?",
        detail: "<strong>Notice:</strong> Your duty hours and logged entries will be finalized for this shift, and the worksheet will be <strong>LOCKED</strong>.",
        confirmText: "Check Out",
        cancelText: "Keep Working",
        type: "danger",
        icon: "⏱️"
    });
    if (!confirmed) return;

    const empId = AppState.currentUser ? AppState.currentUser.id : 1;
    const nowTime = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    // First auto-save current rows
    await saveCurrentWorksheet(false, true);

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'check_out',
                employee_id: empId,
                date: AppState.selectedDate,
                time: nowTime
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || "Checked out successfully! Sheet is locked.", 'success');
            await loadDailyWorksheet(false);
        } else {
            showToast(data.message || "Check-out failed.", 'error');
        }
    } catch (err) {
        showToast("Check-out failed.", "error");
    }
}

// Admin Direct Check-In Action for Selected Employee
async function handleAdminCheckIn() {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const nowTime = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const empName = document.getElementById('admin-emp-dropdown-selected-name')?.textContent || 'Employee';

    // If already checked in, give choice to update now or open shift editor
    if (AppState.currentSheet && AppState.currentSheet.check_in_time) {
        const updateNow = await showConfirmDialog({
            title: "Shift Already Checked In",
            message: `${empName} is currently recorded as checked in at ${AppState.currentSheet.check_in_time}.`,
            detail: `Would you like to overwrite check-in time with <strong>NOW (${nowTime})</strong>, or open the custom Shift Editor instead?`,
            confirmText: `Update to NOW (${nowTime})`,
            cancelText: "Open Shift Editor",
            type: "warning",
            icon: "🔄"
        });
        if (!updateNow) {
            openAdminShiftModal();
            return;
        }
    }

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'check_in',
                employee_id: empId,
                date: date,
                time: nowTime
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || `Checked in ${empName} successfully at ${nowTime}`, 'success');
            await loadDailyWorksheet();
            if (typeof loadLiveAttendance === 'function') loadLiveAttendance();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Admin check-in failed.", "error");
    }
}

// Admin Direct Check-Out Action for Selected Employee
async function handleAdminCheckOut() {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const nowTime = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const empName = document.getElementById('admin-emp-dropdown-selected-name')?.textContent || 'Employee';

    if (!AppState.currentSheet || !AppState.currentSheet.check_in_time) {
        // No check-in record: offer to open shift editor or auto check-in
        const openEditor = await showConfirmDialog({
            title: "Check-In Record Missing",
            message: `${empName} has not checked in yet for ${date}.`,
            detail: "Would you like to open the Shift Editor to specify both Check-In and Check-Out times?",
            confirmText: "Open Shift Editor",
            cancelText: "Cancel",
            type: "warning",
            icon: "⚠️"
        });
        if (openEditor) {
            openAdminShiftModal();
        }
        return;
    }

    const confirmed = await showConfirmDialog({
        title: "Confirm Admin Check-Out",
        message: `Check out ${empName} for ${date} at ${nowTime}?`,
        detail: "This will calculate total duty hours and lock the worksheet for this shift.",
        confirmText: "Check Out",
        cancelText: "Cancel",
        type: "danger",
        icon: "⏱️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'check_out',
                employee_id: empId,
                date: date,
                time: nowTime
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || `Checked out ${empName} successfully.`, 'success');
            await loadDailyWorksheet();
            if (typeof loadLiveAttendance === 'function') loadLiveAttendance();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Admin check-out failed.", "error");
    }
}

// Open Detailed Shift & Duty Modal for Admin / HR
function openAdminShiftModal(empId, date, empName, desig, dept, inTime, outTime, isLocked, dayType, holidayReason, isSwappedOff, swappedWithDate, isLate, lateMinutes, lateExcused, lateExcusedReason, effShift) {
    if (!empId) empId = getActiveWorksheetEmpId();
    if (!date) date = AppState.selectedDate || new Date().toISOString().split('T')[0];
    if (!empName) empName = document.getElementById('admin-emp-dropdown-selected-name')?.textContent || 'Employee';
    if (!desig) desig = document.getElementById('admin-meta-designation')?.textContent || 'Staff';
    if (!dept) dept = document.getElementById('admin-meta-dept')?.textContent || 'Digital';

    const empIdInput = document.getElementById('admin-shift-emp-id');
    const dateInput = document.getElementById('admin-shift-date');
    const nameLabel = document.getElementById('admin-shift-modal-emp-name');
    const metaLabel = document.getElementById('admin-shift-modal-meta');
    const dateLabel = document.getElementById('admin-shift-modal-date-label');
    const avatarEl = document.getElementById('admin-shift-modal-avatar');

    if (empIdInput) empIdInput.value = empId;
    if (dateInput) dateInput.value = date;
    if (nameLabel) nameLabel.textContent = empName;
    if (metaLabel) metaLabel.textContent = `${desig} • ${dept}`;
    if (dateLabel) dateLabel.textContent = date;

    const currentIn = inTime !== undefined ? inTime : (AppState.currentSheet ? (AppState.currentSheet.check_in_time || '') : '');
    const currentOut = outTime !== undefined ? outTime : (AppState.currentSheet ? (AppState.currentSheet.check_out_time || '') : '');

    const inInput = document.getElementById('admin-shift-in-time');
    const outInput = document.getElementById('admin-shift-out-time');

    const fmt12 = (val) => {
        if (!val) return '';
        val = String(val).trim();
        if (/am|pm/i.test(val)) return val;
        const m = val.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
        if (!m) return val;
        let h = parseInt(m[1], 10);
        const mins = m[2];
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12;
        if (h === 0) h = 12;
        return `${h < 10 ? '0' + h : h}:${mins} ${ampm}`;
    };

    if (inInput) inInput.value = currentIn ? fmt12(currentIn) : '';
    if (outInput) outInput.value = currentOut ? fmt12(currentOut) : '';

    window._modalEffShift = effShift || '';

    // Day schedule type & notes
    const dayTypeSelect = document.getElementById('admin-shift-day-type');
    const reasonInput = document.getElementById('admin-shift-holiday-reason');

    let effectiveType = 'working';
    if (dayType && ['short_leave', 'half_day', 'swapped_off', 'alt_off', 'holiday', 'absent'].includes(dayType)) {
        effectiveType = dayType;
    } else if (isSwappedOff) {
        effectiveType = 'swapped_off';
    }

    if (dayTypeSelect) {
        dayTypeSelect.value = effectiveType;
    }

    let defaultReason = holidayReason || '';
    if (!defaultReason && isSwappedOff && swappedWithDate) {
        defaultReason = `Swapped with ${swappedWithDate} (HOD approved)`;
    }
    if (reasonInput) {
        reasonInput.value = defaultReason;
    }

    // Late arrival and excusal section
    const lateBadge = document.getElementById('admin-shift-late-badge');
    const excuseToggle = document.getElementById('admin-shift-late-excuse-toggle');
    const excuseReasonBox = document.getElementById('admin-shift-late-reason-box');
    const excuseReasonInput = document.getElementById('admin-shift-late-excuse-reason');

    let effectiveIsLate = isLate !== undefined ? parseInt(isLate, 10) : (AppState.currentSheet ? parseInt(AppState.currentSheet.is_late || 0, 10) : 0);
    let effectiveLateMins = lateMinutes !== undefined ? parseInt(lateMinutes, 10) : (AppState.currentSheet ? parseInt(AppState.currentSheet.late_minutes || 0, 10) : 0);
    const effectiveExcused = lateExcused !== undefined ? parseInt(lateExcused, 10) : (AppState.currentSheet ? parseInt(AppState.currentSheet.late_excused || 0, 10) : 0);
    const effectiveExcusedReason = lateExcusedReason !== undefined ? lateExcusedReason : (AppState.currentSheet ? (AppState.currentSheet.late_excused_reason || '') : '');

    // Dynamic on-the-fly late calculation if shift timing is available and check-in time is entered
    if (inInput && inInput.value) {
        const parseMins = (tStr) => {
            if (!tStr) return null;
            const mat = tStr.trim().match(/^(\d{1,2}):(\d{2})(?:\s*(AM|PM))?$/i);
            if (!mat) return null;
            let hr = parseInt(mat[1], 10);
            const mn = parseInt(mat[2], 10);
            const ap = (mat[3] || '').toUpperCase();
            if (ap === 'PM' && hr < 12) hr += 12;
            if (ap === 'AM' && hr === 12) hr = 0;
            return hr * 60 + mn;
        };

        const inMins = parseMins(inInput.value);
        if (inMins !== null && window._modalEffShift) {
            const shiftParts = window._modalEffShift.split(/\s+(?:to|-)\s+/i);
            const startMins = parseMins(shiftParts[0]);
            if (startMins !== null) {
                const diff = inMins - startMins;
                if (diff > 15) {
                    effectiveIsLate = 1;
                    effectiveLateMins = diff;
                } else {
                    effectiveIsLate = 0;
                    effectiveLateMins = 0;
                }
            }
        }
    }

    if (lateBadge) {
        if (effectiveIsLate === 1) {
            lateBadge.style.display = 'inline-flex';
            if (effectiveExcused) {
                lateBadge.style.background = 'rgba(16, 185, 129, 0.12)';
                lateBadge.style.color = '#059669';
                lateBadge.style.border = '1px solid rgba(16, 185, 129, 0.25)';
                lateBadge.textContent = 'Excused';
            } else {
                lateBadge.style.background = 'rgba(239, 68, 68, 0.12)';
                lateBadge.style.color = '#dc2626';
                lateBadge.style.border = '1px solid rgba(239, 68, 68, 0.22)';
                const lateDurStr = (window.formatLateDuration ? window.formatLateDuration(effectiveLateMins) : `${effectiveLateMins}m`);
                lateBadge.textContent = `Late ${lateDurStr}`;
            }
        } else if (currentIn) {
            lateBadge.style.display = 'inline-flex';
            lateBadge.style.background = 'rgba(16, 185, 129, 0.12)';
            lateBadge.style.color = '#059669';
            lateBadge.style.border = '1px solid rgba(16, 185, 129, 0.25)';
            lateBadge.textContent = 'On Time';
        } else {
            lateBadge.style.display = 'none';
        }
    }

    // Attach real-time input listener to check-in time field
    if (inInput && !inInput._hasLateListener) {
        inInput._hasLateListener = true;
        inInput.addEventListener('input', function() {
            updateAdminShiftModalLateLive();
        });
    }

    if (excuseToggle) {
        excuseToggle.checked = Boolean(effectiveExcused);
    }
    if (excuseReasonBox) {
        excuseReasonBox.style.display = effectiveExcused ? 'block' : 'none';
    }
    if (excuseReasonInput) {
        excuseReasonInput.value = effectiveExcusedReason || '';
    }

    handleAdminShiftDayTypeChange();

    if (avatarEl) {
        avatarEl.textContent = empName ? empName.charAt(0).toUpperCase() : '👤';
    }

    openModal('admin-shift-modal');
}

function toggleAdminShiftExcuseReason(checked) {
    const box = document.getElementById('admin-shift-late-reason-box');
    if (box) box.style.display = checked ? 'block' : 'none';
    if (checked) {
        document.getElementById('admin-shift-late-excuse-reason')?.focus();
    }
    updateAdminShiftModalLateLive();
}

function updateAdminShiftModalLateLive() {
    const inInput = document.getElementById('admin-shift-in-time');
    const lateBadge = document.getElementById('admin-shift-late-badge');
    const excuseToggle = document.getElementById('admin-shift-late-excuse-toggle');
    if (!inInput || !lateBadge) return;

    const inVal = inInput.value.trim();
    if (!inVal) {
        lateBadge.style.display = 'none';
        return;
    }

    const parseMins = (tStr) => {
        if (!tStr) return null;
        const mat = tStr.trim().match(/^(\d{1,2}):(\d{2})(?:\s*(AM|PM))?$/i);
        if (!mat) return null;
        let hr = parseInt(mat[1], 10);
        const mn = parseInt(mat[2], 10);
        const ap = (mat[3] || '').toUpperCase();
        if (ap === 'PM' && hr < 12) hr += 12;
        if (ap === 'AM' && hr === 12) hr = 0;
        return hr * 60 + mn;
    };

    const inMins = parseMins(inVal);
    if (inMins === null) return;

    let effShiftTiming = window._modalEffShift || '';
    let startMins = 600; // default 10:00 AM
    if (effShiftTiming) {
        const shiftParts = effShiftTiming.split(/\s+(?:to|-)\s+/i);
        const p = parseMins(shiftParts[0]);
        if (p !== null) startMins = p;
    }

    const diff = inMins - startMins;
    const isLate = diff > 15;
    const lateMins = isLate ? diff : 0;
    const isExcused = excuseToggle ? excuseToggle.checked : false;

    lateBadge.style.display = 'inline-flex';
    if (isLate) {
        if (isExcused) {
            lateBadge.style.background = 'rgba(16, 185, 129, 0.12)';
            lateBadge.style.color = '#059669';
            lateBadge.style.border = '1px solid rgba(16, 185, 129, 0.25)';
            lateBadge.textContent = 'Excused';
        } else {
            lateBadge.style.background = 'rgba(239, 68, 68, 0.12)';
            lateBadge.style.color = '#dc2626';
            lateBadge.style.border = '1px solid rgba(239, 68, 68, 0.22)';
            const lateDurStr = (window.formatLateDuration ? window.formatLateDuration(lateMins) : `${lateMins}m`);
            lateBadge.textContent = `Late ${lateDurStr}`;
        }
    } else {
        lateBadge.style.background = 'rgba(16, 185, 129, 0.12)';
        lateBadge.style.color = '#059669';
        lateBadge.style.border = '1px solid rgba(16, 185, 129, 0.25)';
        lateBadge.textContent = 'On Time';
    }
}

// Day Type Selector Handler in Admin Shift Modal
function handleAdminShiftDayTypeChange() {
    const dayType = document.getElementById('admin-shift-day-type')?.value || 'working';
    const reasonGroup = document.getElementById('admin-shift-reason-group');
    const reasonLabel = document.getElementById('admin-shift-reason-label');
    const reasonHint = document.getElementById('admin-shift-reason-hint');
    const reasonInput = document.getElementById('admin-shift-holiday-reason');
    const timesSection = document.getElementById('admin-shift-times-section');
    const inInput = document.getElementById('admin-shift-in-time');
    const outInput = document.getElementById('admin-shift-out-time');

    const isOffType = (dayType === 'swapped_off' || dayType === 'alt_off' || dayType === 'holiday');
    const isPartialLeave = (dayType === 'short_leave' || dayType === 'half_day');
    const isAbsent = (dayType === 'absent');

    if (reasonGroup) {
        reasonGroup.style.display = (isOffType || isPartialLeave || isAbsent) ? 'block' : 'none';
        if (reasonLabel) {
            if (isAbsent) reasonLabel.textContent = 'Absent Reason / Remarks (Optional)';
            else if (isPartialLeave) reasonLabel.textContent = (dayType === 'short_leave') ? 'Short Leave Notes / Timing' : 'Half Day Session / Notes';
            else reasonLabel.textContent = 'Swap / Day Off Notes & Reference';
        }
        if (reasonHint) {
            if (isAbsent) reasonHint.textContent = 'Optional remarks (e.g. Uninformed leave, Sick without notice, etc.)';
            else if (isPartialLeave) reasonHint.textContent = 'Check-in & Check-out times remain active for the worked portion of the shift.';
            else reasonHint.textContent = 'Reference date worked or HOD rotation approval reason.';
        }
        if (reasonInput) {
            if (isAbsent) reasonInput.placeholder = 'e.g. Unexcused absence / Informed absence';
            else if (isPartialLeave) reasonInput.placeholder = (dayType === 'short_leave') ? 'e.g. Left 2 hours early (HR/HOD approved)' : 'e.g. Second half off (HR approved)';
            else reasonInput.placeholder = 'e.g. Swapped with Saturday (HOD approved)';
        }
    }

    if (timesSection) {
        if (isAbsent) {
            timesSection.style.display = 'none';
            if (inInput) inInput.value = '';
            if (outInput) outInput.value = '';
        } else {
            timesSection.style.display = 'block';
            timesSection.style.opacity = isOffType ? '0.65' : '1.0';
        }
    }
}

// Preset helper for shift time inputs in modal
function setShiftTimePreset(type, val) {
    let finalVal = val;
    if (val === 'now') {
        finalVal = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    if (type === 'in') {
        const inInput = document.getElementById('admin-shift-in-time');
        if (inInput) {
            inInput.value = finalVal;
            updateAdminShiftModalLateLive();
        }
    } else if (type === 'out') {
        const outInput = document.getElementById('admin-shift-out-time');
        if (outInput) {
            outInput.value = finalVal;
        }
    }
}

// Save Shift Form Submit for Admin
async function handleAdminSaveShiftSubmit(e) {
    if (e) e.preventDefault();
    const empId = document.getElementById('admin-shift-emp-id')?.value || getActiveWorksheetEmpId();
    const date = document.getElementById('admin-shift-date')?.value || AppState.selectedDate;
    const dayType = document.getElementById('admin-shift-day-type')?.value || 'working';
    let inTime = document.getElementById('admin-shift-in-time')?.value.trim() || '';
    let outTime = document.getElementById('admin-shift-out-time')?.value.trim() || '';
    if (dayType === 'absent') {
        inTime = '';
        outTime = '';
    }
    const holidayReason = document.getElementById('admin-shift-holiday-reason')?.value.trim() || '';
    const lateExcused = document.getElementById('admin-shift-late-excuse-toggle')?.checked ? 1 : 0;
    const lateExcusedReason = document.getElementById('admin-shift-late-excuse-reason')?.value.trim() || '';

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'admin_set_shift',
                employee_id: empId,
                date: date,
                check_in_time: inTime,
                check_out_time: outTime,
                day_type: dayType,
                holiday_reason: holidayReason,
                late_excused: lateExcused,
                late_excused_reason: lateExcusedReason
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || "Shift schedule and attendance saved successfully.", "success");
            closeModal('admin-shift-modal');
            if (typeof loadDailyWorksheet === 'function' && document.getElementById('worksheet-table-body')) {
                await loadDailyWorksheet();
            }
            if (typeof loadLiveAttendance === 'function') loadLiveAttendance();
            if (typeof loadAttendanceReport === 'function') {
                const repEmpId = document.getElementById('rep-att-emp-select')?.value || empId;
                loadAttendanceReport(repEmpId);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to save shift attendance.", "error");
    }
}

// Reset / Clear Shift for Admin
async function handleAdminClearShift() {
    const empId = document.getElementById('admin-shift-emp-id')?.value || getActiveWorksheetEmpId();
    const date = document.getElementById('admin-shift-date')?.value || AppState.selectedDate;
    const empName = document.getElementById('admin-shift-modal-emp-name')?.textContent || 'Employee';

    const confirmed = await showConfirmDialog({
        title: "Reset Shift Records",
        message: `Clear attendance shift records for ${empName} on ${date}?`,
        detail: "This will remove the Check-In and Check-Out timestamps and unlock the daily worksheet.",
        confirmText: "Reset Shift",
        cancelText: "Cancel",
        type: "danger",
        icon: "🔄"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/attendance.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'admin_set_shift',
                employee_id: empId,
                date: date,
                check_in_time: '',
                check_out_time: '',
                is_locked: 0
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast("Shift cleared successfully.", "info");
            closeModal('admin-shift-modal');
            if (typeof loadDailyWorksheet === 'function' && document.getElementById('worksheet-table-body')) {
                await loadDailyWorksheet();
            }
            if (typeof loadLiveAttendance === 'function') loadLiveAttendance();
            if (typeof loadAttendanceReport === 'function') {
                const repEmpId = document.getElementById('rep-att-emp-select')?.value || empId;
                loadAttendanceReport(repEmpId);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to clear shift.", "error");
    }
}

// Save Current Worksheet Entries (Admin can save for any employee; Employee can save their own)
async function saveCurrentWorksheet(notify = true, isAuto = false, explicitDate = null, explicitEmpId = null) {
    const isOther = isViewingOtherEmployee();
    const canManage = canManageInspectedSheet();
    if (isOther && !canManage) {
        if (notify && !isAuto) {
            showToast("Inspection mode is read-only (view & print only).", "warning");
        }
        return;
    }

    if (AppState.isLoadingSheet && isAuto) {
        return; // Never auto-save while sheet is in the middle of loading/re-rendering
    }

    const empId = explicitEmpId || AppState.pendingAutoSaveEmpId || getActiveWorksheetEmpId();
    const date = explicitDate || AppState.pendingAutoSaveDate || AppState.selectedDate;

    // Reset pending auto save state
    AppState.pendingAutoSaveDate = null;
    AppState.pendingAutoSaveEmpId = null;

    const rows = document.querySelectorAll('#worksheet-table-body tr.sheet-entry-row');
    const entries = [];

    rows.forEach(r => {
        const isBreak = r.dataset.entryType === 'break';
        const entry = {
            entry_type: isBreak ? 'break' : 'work',
            time_slot: '',
            content_type: '',
            department: '',
            link: '',
            title: '',
            count_val: isBreak ? 0 : 1,
            custom_data: {}
        };

        const fields = r.querySelectorAll('.input-sheet-field');
        if (fields.length > 0) {
            fields.forEach(f => {
                const k = f.getAttribute('data-key');
                const v = f.value || '';
                if (k === 'time_slot') entry.time_slot = v;
                else if (k === 'content_type') entry.content_type = isBreak ? '' : v;
                else if (k === 'department') entry.department = isBreak ? '' : v;
                else if (k === 'link') entry.link = isBreak ? '' : (v === 'upload' ? '' : v);
                else if (k === 'title') entry.title = v;
                else if (!isBreak) {
                    entry.custom_data[k] = v;
                    entry[k] = v;
                }
            });
        } else {
            entry.time_slot = r.querySelector('.input-time')?.value || '';
            entry.content_type = isBreak ? '' : (r.querySelector('.select-content-type')?.value || '');
            entry.department = isBreak ? '' : (r.querySelector('.select-dept')?.value || '');
            const rawLink = isBreak ? '' : (r.querySelector('.input-link')?.value || '');
            entry.link = (rawLink === 'upload' ? '' : rawLink);
            entry.title = r.querySelector('.input-title')?.value || '';
        }

        const hasCore = entry.title.trim() || entry.time_slot.trim() || entry.link.trim();
        const hasCustom = Object.values(entry.custom_data).some(x => String(x).trim() !== '');

        if (hasCore || hasCustom) {
            entries.push(entry);
        }
    });

    const workSummary = document.getElementById('worksheet-work-summary')?.value || '';
    const remarks = document.getElementById('worksheet-remarks')?.value || '';

    try {
        const res = await fetch('api/sheets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'save_entries',
                is_auto: isAuto ? 1 : 0,
                employee_id: empId,
                date: date,
                entries: entries,
                work_summary: workSummary,
                remarks: remarks
            })
        });
        const data = await res.json();

        if (data.success) {
            // Only update indicator if user is still viewing this exact date
            if (date === AppState.selectedDate) {
                updateSaveIndicator('saved');
            }
            if (typeof loadReports === 'function') {
                loadReports();
            }
            if (notify) {
                showToast("Worksheet saved successfully!", "success");
                if (date === AppState.selectedDate) {
                    await loadDailyWorksheet();
                }
            } else if (!isAuto) {
                if (date === AppState.selectedDate) {
                    await loadDailyWorksheet();
                }
            }
        } else {
            if (date === AppState.selectedDate) {
                updateSaveIndicator('error', data.message || 'Auto-save error');
            }
            if (notify) showToast(data.message, "error");
        }
    } catch (err) {
        if (date === AppState.selectedDate) {
            updateSaveIndicator('error', 'Network error on save');
        }
        if (notify) showToast("Failed to save worksheet.", "error");
    }
}

// Admin/Supervisor Lock/Unlock Toggle for the inspected employee sheet
async function toggleSheetLock() {
    if (!hasPermission('can_unlock_sheets')) {
        showToast("You do not have permission to lock or unlock worksheets.", "error");
        return;
    }

    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const newLockState = AppState.isLocked ? 0 : 1;

    try {
        const res = await fetch('api/sheets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_lock',
                employee_id: empId,
                date: date,
                is_locked: newLockState
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'info');
            await loadDailyWorksheet();
            if (typeof loadLiveAttendance === 'function') loadLiveAttendance();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Error updating lock status.", "error");
    }
}

// Print Current Day Sheet (Direct Print: Opens system print dialog directly)
let isPrintingSheet = false;

function triggerPrintSheet() {
    if (isPrintingSheet) return;

    // Check if department enforces HOD check before printing
    const canBypassHodCheck = hasPermission('can_print_unverified_sheets');
    const isHodChecked = parseInt(AppState.currentSheet?.is_hod_checked) === 1;
    const blockPrint = parseInt(AppState.departmentSettings?.block_print_before_hod_check) === 1 || parseInt(AppState.departmentSettings?.require_hod_sheet_check) === 1;

    if (!canBypassHodCheck && blockPrint && !isHodChecked) {
        showToast("⚠️ Sheet must be verified by HOD before printing.", "error");
        if (typeof openConfirmDialog === 'function') {
            openConfirmDialog({
                title: 'HOD Verification Required',
                message: 'This department requires HOD verification before printing.\n\nThe worksheet must be inspected and marked "Checked" by the Head of Department (HOD) before it can be printed, or you must have the "Print Unverified Sheets" delegated capability.',
                icon: '🔒',
                confirmText: 'Understood',
                confirmClass: 'btn-primary',
                showCancel: false,
                onConfirm: () => { }
            });
        }
        return;
    }

    isPrintingSheet = true;
    setTimeout(() => { isPrintingSheet = false; }, 2000);

    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const printUrl = `print.php?employee_id=${empId}&date=${date}`;

    let printIframe = document.getElementById('direct-print-frame');
    if (printIframe) {
        printIframe.remove();
    }

    printIframe = document.createElement('iframe');
    printIframe.id = 'direct-print-frame';
    printIframe.style.position = 'fixed';
    printIframe.style.right = '0';
    printIframe.style.bottom = '0';
    printIframe.style.width = '0';
    printIframe.style.height = '0';
    printIframe.style.border = 'none';
    printIframe.style.visibility = 'hidden';

    printIframe.onload = function () {
        setTimeout(() => {
            try {
                printIframe.contentWindow.focus();
                printIframe.contentWindow.print();
            } catch (err) {
                window.open(printUrl, '_blank');
            }
        }, 150);
    };

    document.body.appendChild(printIframe);
    printIframe.src = printUrl;
}

async function handleToggleSubHodCheckSheet() {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const sheetId = AppState.currentSheet?.id || 0;
    const currentChecked = parseInt(AppState.currentSheet?.is_sub_hod_checked || 0) === 1;
    const nextState = currentChecked ? 0 : 1;

    const btn = document.getElementById('admin-btn-sub-hod-check');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('api/sheets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_sub_hod_check',
                sheet_id: sheetId,
                employee_id: empId,
                date: date,
                is_checked: nextState
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, 'success');
            await loadDailyWorksheet(false);
        } else {
            showToast(data.message || 'Failed to update Sub-HOD verification', 'error');
        }
    } catch (err) {
        console.error('Error toggling Sub-HOD check:', err);
        showToast('Error communicating with server.', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}
window.handleToggleSubHodCheckSheet = handleToggleSubHodCheckSheet;

async function handleToggleHodCheckSheet() {
    if (!canMarkHodChecked()) {
        showToast("Only Head of Department (HOD) and Admins can mark worksheets as checked.", "error");
        return;
    }

    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const sheetId = AppState.currentSheet?.id || 0;
    const currentChecked = parseInt(AppState.currentSheet?.is_hod_checked || 0) === 1;
    const nextState = currentChecked ? 0 : 1;

    const btn = document.getElementById('admin-btn-hod-check');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('api/sheets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_hod_check',
                sheet_id: sheetId,
                employee_id: empId,
                date: date,
                is_checked: nextState
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, 'success');
            await loadDailyWorksheet(false);
        } else {
            showToast(data.message || 'Failed to update check status', 'error');
        }
    } catch (err) {
        console.error('Error toggling HOD check:', err);
        showToast('Error communicating with server.', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

/**
 * Flexible Rotational Holiday & Day Off Management
 */
function renderHolidayView(data) {
    const holidayCard = document.getElementById('worksheet-holiday-card');
    const contentWrapper = document.getElementById('worksheet-content-wrapper');
    const btnSelfHoliday = document.getElementById('btn-self-holiday');
    const btnAdminHoliday = document.getElementById('admin-btn-toggle-holiday');

    if (!holidayCard || !contentWrapper) return;

    const sheet = data.sheet || {};
    const isHoliday = (data.effective_day_type === 'holiday' || (sheet.day_type === 'holiday'));
    const approvedLeave = data.approved_leave;

    const cardIcon = document.getElementById('holiday-card-icon');
    const cardBadge = document.getElementById('holiday-card-badge');
    const cardTitle = document.getElementById('holiday-card-title');
    const cardSubtitle = document.getElementById('holiday-card-subtitle');
    const cardDateLabel = document.getElementById('holiday-card-date-label');
    const cardDetailLabel = document.getElementById('holiday-card-detail-label');

    // Date display string
    const selectedDateObj = new Date(AppState.selectedDate + 'T00:00:00');
    const dateFormatted = !isNaN(selectedDateObj.getTime())
        ? selectedDateObj.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })
        : AppState.selectedDate;

    if (cardDateLabel) cardDateLabel.textContent = dateFormatted;

    if (isHoliday) {
        // Scheduled Rest Day
        holidayCard.style.display = 'block';
        contentWrapper.style.display = 'none';

        if (cardIcon) cardIcon.textContent = '🏖️';
        if (cardBadge) {
            cardBadge.textContent = '🏖️ Day Off';
            cardBadge.style.background = 'rgba(139, 92, 246, 0.15)';
            cardBadge.style.color = '#8b5cf6';
        }
        if (cardTitle) cardTitle.textContent = `${data.employee?.name || 'Employee'} is on Day Off`;
        if (cardSubtitle) cardSubtitle.textContent = 'Scheduled rest day. No worksheet required today.';

        if (cardDetailLabel) {
            cardDetailLabel.textContent = data.scheduled_weekly_off ? `Weekly Off (${data.scheduled_weekly_off})` : 'Weekly Off';
            cardDetailLabel.style.color = '#8b5cf6';
        }

        // Update button text
        if (btnSelfHoliday) {
            btnSelfHoliday.style.display = 'inline-flex';
            btnSelfHoliday.innerHTML = '↩️ Work Day';
            btnSelfHoliday.className = 'btn btn-outline';
            btnSelfHoliday.title = 'Switch back to regular working day';
        }
        if (btnAdminHoliday) {
            const isMenuItem = btnAdminHoliday.classList.contains('ws-action-menu-item');
            if (isMenuItem) {
                const lbl = btnAdminHoliday.querySelector('.ws-am-label');
                const sub = btnAdminHoliday.querySelector('.ws-am-sub');
                if (lbl) lbl.textContent = 'Switch to Work Day';
                if (sub) sub.textContent = 'Restore regular shift';
            } else {
                btnAdminHoliday.textContent = '↩️ Work Day';
                btnAdminHoliday.className = 'btn btn-outline';
            }
            btnAdminHoliday.title = 'Switch back to regular working day';
        }
        const heroCheckIn = document.getElementById('btn-check-in');
        const heroCheckOut = document.getElementById('btn-check-out');
        const heroCompleted = document.getElementById('hero-shift-completed-chip');
        if (heroCheckIn) heroCheckIn.style.display = 'none';
        if (heroCheckOut) heroCheckOut.style.display = 'none';
        if (heroCompleted) heroCompleted.style.display = 'none';
    } else if (approvedLeave) {
        // Approved Official HR Leave (Sick, Casual, Annual)
        holidayCard.style.display = 'block';
        contentWrapper.style.display = 'none';

        if (cardIcon) cardIcon.textContent = '🌴';
        const leaveTypeName = (approvedLeave.leave_type || 'Leave').toUpperCase();
        if (cardBadge) {
            cardBadge.textContent = `🏖️ ${leaveTypeName} Leave`;
            cardBadge.style.background = 'rgba(16, 185, 129, 0.15)';
            cardBadge.style.color = '#10b981';
        }
        if (cardTitle) cardTitle.textContent = `${data.employee?.name || 'Employee'} is on Leave`;
        if (cardSubtitle) cardSubtitle.textContent = `HR Approved (${approvedLeave.days_count || 1} day). No worksheet required today.`;
        if (cardDetailLabel) {
            cardDetailLabel.textContent = `Approved Leave (${approvedLeave.start_date || ''} - ${approvedLeave.end_date || ''})`;
            cardDetailLabel.style.color = '#10b981';
        }

        if (btnSelfHoliday) {
            btnSelfHoliday.style.display = 'inline-flex';
            btnSelfHoliday.innerHTML = '🏖️ On Leave';
            btnSelfHoliday.disabled = true;
        }
        if (btnAdminHoliday) {
            const isMenuItem = btnAdminHoliday.classList.contains('ws-action-menu-item');
            if (isMenuItem) {
                const lbl = btnAdminHoliday.querySelector('.ws-am-label');
                const sub = btnAdminHoliday.querySelector('.ws-am-sub');
                if (lbl) lbl.textContent = 'On Approved Leave';
                if (sub) sub.textContent = 'Managed via HR leave';
            } else {
                btnAdminHoliday.textContent = '🏖️ On Leave';
            }
            btnAdminHoliday.disabled = true;
        }
        const heroCheckIn = document.getElementById('btn-check-in');
        const heroCheckOut = document.getElementById('btn-check-out');
        const heroCompleted = document.getElementById('hero-shift-completed-chip');
        if (heroCheckIn) heroCheckIn.style.display = 'none';
        if (heroCheckOut) heroCheckOut.style.display = 'none';
        if (heroCompleted) heroCompleted.style.display = 'none';
    } else {
        // Normal Working Day
        holidayCard.style.display = 'none';
        contentWrapper.style.display = 'block';

        if (btnSelfHoliday) {
            btnSelfHoliday.innerHTML = '🏖️ Day Off';
            btnSelfHoliday.disabled = false;
            btnSelfHoliday.className = 'btn btn-outline';
            btnSelfHoliday.title = 'Self-Check: Mark this date as your scheduled Day Off / Holiday';
        }
        if (btnAdminHoliday) {
            const isMenuItem = btnAdminHoliday.classList.contains('ws-action-menu-item');
            if (isMenuItem) {
                const lbl = btnAdminHoliday.querySelector('.ws-am-label');
                const sub = btnAdminHoliday.querySelector('.ws-am-sub');
                if (lbl) lbl.textContent = 'Mark Day Off';
                if (sub) sub.textContent = 'Rotational rest day';
            } else {
                btnAdminHoliday.textContent = '🏖️ Day Off';
                btnAdminHoliday.className = 'btn btn-outline';
            }
            btnAdminHoliday.disabled = false;
            btnAdminHoliday.title = 'Mark this date as employee\'s rotational Day Off / Holiday';
        }
    }
}

function handleShowOvertimeTable() {
    const contentWrapper = document.getElementById('worksheet-content-wrapper');
    if (contentWrapper) {
        contentWrapper.style.display = 'block';
        contentWrapper.scrollIntoView({ behavior: 'smooth' });
        showToast('Worksheet opened for overtime / extra work entry.', 'info');
    }
}

async function handleToggleHoliday(forcedState = null) {
    const empId = getActiveWorksheetEmpId();
    const date = AppState.selectedDate;
    const currentSheet = AppState.currentSheet || {};
    const isCurrentlyHoliday = (currentSheet.day_type === 'holiday');

    let targetType = 'holiday';
    if (forcedState === 'working' || (forcedState === null && isCurrentlyHoliday)) {
        targetType = 'working';
    }

    const empName = (AppState.currentUser && AppState.currentUser.id === empId)
        ? 'your schedule'
        : (document.getElementById('admin-emp-dropdown-selected-name')?.textContent || 'this employee');

    const actionText = targetType === 'holiday'
        ? `Mark ${empName} as on Day Off / Holiday for ${date}?`
        : `Switch ${empName} back to a regular working day for ${date}?`;

    const confirmed = await showConfirmDialog({
        title: targetType === 'holiday' ? '🏖️ Confirm Day Off / Holiday' : '💼 Switch to Working Day',
        message: actionText,
        detail: targetType === 'holiday'
            ? 'This will register as an official rest day in attendance without penalizing duty hours or deducting from HR leaves.'
            : 'The worksheet table will be restored for normal hourly task logging and shift check-in.',
        confirmText: targetType === 'holiday' ? 'Mark Day Off' : 'Switch to Work Day',
        type: targetType === 'holiday' ? 'primary' : 'warning',
        icon: targetType === 'holiday' ? '🏖️' : '💼'
    });

    if (!confirmed) return;

    try {
        const res = await fetch('api/sheets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_day_type',
                employee_id: empId,
                date: date,
                day_type: targetType,
                reason: targetType === 'holiday' ? 'Scheduled Rotational Day Off' : ''
            })
        });

        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            await loadDailyWorksheet();
        } else {
            showToast(data.message || 'Failed to update rest day status.', 'error');
        }
    } catch (err) {
        console.error('Failed to toggle holiday:', err);
        showToast('Error updating holiday status.', 'error');
    }
}


