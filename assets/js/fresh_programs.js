/**
 * Discover Pakistan UHD TV - Fresh Programs & Broadcast Production Pipeline Controller
 * Single Unified Screen: 13-Stage Production (Pre-Prod, Shoot, Post-Prod), Auto Timeline,
 * WhatsApp-Style Per-Stage Chat + Voice Notes, and Digital Clips/Reels Breakdown
 */

(function () {
    let currentMonth = new Date().toISOString().substring(0, 7); // 'YYYY-MM'
    let selectedDate = null;
    let selectedWeek = null;
    let selectedRegion = 'all';
    let selectedPhase = 'all';
    let selectedProgram = 'all';
    let searchQuery = '';
    let isViewMonth = true;
    let isViewAll = false;

    let allPrograms = [];
    let allProgramNames = [];
    const DEFAULT_PROGRAM_NAMES = [
        'Discover Pakistan Morning',
        'Food Trail',
        'Wanderers',
        'History of Lahore',
        'Flavors of Pakistan',
        'Northern Tales',
        'Wild Frontiers',
        'Discovering Heritage',
        'Culture & Colors',
        'Docu Discovery'
    ];
    let allEditors = [];
    let allStaff = [];
    let calendarCounts = {};
    let searchTimeout = null;
    let isHod = false;
    let currentUserId = 0;

    // Clips/Reels Popover State
    let activePopoverProgId = null;
    let activePopoverType = 'clip';

    // 2-Pane Production Workspace State
    let wsProgramId = null;
    let wsData = null;
    let wsActiveStageKey = 'topic';
    let wsActiveView = 'stages'; // 'stages' | 'timeline'
    let wsBriefExpanded = false;
    let wsReplyToMsg = null;
    let wsPendingFile = null;
    let wsPendingThumbUrl = null;
    let wsLastMessageId = 0;
    let wsPollTimer = null;
    let wsPollBusy = false;
    let wsMentionMatches = [];
    let wsMentionIdx = 0;
    let wsMentionStartPos = -1;

    // Live Voice Recorder State
    let mediaRecorder = null;
    let audioStream = null;
    let recordedChunks = [];
    let recTimerInterval = null;
    let recSeconds = 0;
    let recCancelled = false;
    const MAX_VOICE_SECONDS = 120; // 2-minute cap keeps voice notes ultra-light (~250-400 KB)

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getTodayDateStr() {
        return new Date().toISOString().substring(0, 10);
    }
    window.getTodayDateStr = getTodayDateStr;

    function getCurrentWeekNum() {
        const todayDay = new Date().getDate();
        if (todayDay <= 7) return 1;
        if (todayDay <= 14) return 2;
        if (todayDay <= 21) return 3;
        if (todayDay <= 28) return 4;
        return 5;
    }

    function getWeekDateRange(monthStr, weekNum) {
        const [yearStr, monthNumStr] = monthStr.split('-');
        const y = parseInt(yearStr, 10);
        const m = parseInt(monthNumStr, 10);
        const totalDays = new Date(y, m, 0).getDate();

        let startDay = 1;
        let endDay = 7;
        if (weekNum === 1) { startDay = 1; endDay = 7; }
        else if (weekNum === 2) { startDay = 8; endDay = 14; }
        else if (weekNum === 3) { startDay = 15; endDay = 21; }
        else if (weekNum === 4) { startDay = 22; endDay = 28; }
        else { startDay = 29; endDay = totalDays; }

        const sStr = `${monthStr}-${String(startDay).padStart(2, '0')}`;
        const eStr = `${monthStr}-${String(endDay).padStart(2, '0')}`;
        return { startDay, endDay, totalDays, startDate: sStr, endDate: eStr };
    }

    function formatShortDate(dateStr) {
        if (!dateStr) return '';
        try {
            const d = new Date(dateStr + 'T00:00:00');
            return d.toLocaleDateString('en-US', { day: 'numeric', month: 'short' });
        } catch (e) {
            return dateStr;
        }
    }

    function formatFriendlyDate(dateStr) {
        if (!dateStr) return '';
        try {
            const d = new Date(dateStr + 'T00:00:00');
            return d.toLocaleDateString('en-US', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
        } catch (e) {
            return dateStr;
        }
    }

    function formatDateTimeShort(dtStr) {
        if (!dtStr) return '';
        try {
            const d = new Date(dtStr.replace(' ', 'T'));
            if (isNaN(d.getTime())) return dtStr;
            return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) + ', ' +
                d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
        } catch (e) {
            return dtStr;
        }
    }

    function formatDurationMMSS(secs) {
        const s = Math.max(0, parseInt(secs || 0, 10));
        const m = Math.floor(s / 60);
        const rem = s % 60;
        return `${String(m).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
    }

    function showToastMsg(msg, isError = false) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, isError ? 'error' : 'success');
            return;
        }
        if (isError) alert(msg);
    }

    // Reusable Professional In-App Dialog (replaces browser confirm/prompt)
    let freshDialogResolver = null;
    let freshDialogHasInput = false;

    function openFreshDialog(opts = {}) {
        return new Promise((resolve) => {
            freshDialogResolver = resolve;
            freshDialogHasInput = !!opts.input;

            const toneMap = {
                primary: { iconBg: 'rgba(16, 185, 129, 0.14)', iconCol: '#059669', btnBg: 'linear-gradient(135deg, #10b981, #059669)' },
                info:    { iconBg: 'rgba(2, 132, 199, 0.14)',  iconCol: '#0284c7', btnBg: 'linear-gradient(135deg, #0284c7, #0369a1)' },
                danger:  { iconBg: 'rgba(239, 68, 68, 0.14)',  iconCol: '#dc2626', btnBg: 'linear-gradient(135deg, #ef4444, #dc2626)' }
            };
            const tone = toneMap[opts.tone || 'primary'] || toneMap.primary;

            const iconEl = document.getElementById('fresh-dlg-icon');
            iconEl.textContent = opts.icon || '✨';
            iconEl.style.background = tone.iconBg;
            iconEl.style.color = tone.iconCol;

            document.getElementById('fresh-dlg-title').textContent = opts.title || 'Confirm Action';
            const subEl = document.getElementById('fresh-dlg-subtitle');
            if (opts.subtitle) {
                subEl.textContent = opts.subtitle;
                subEl.style.display = 'block';
            } else {
                subEl.style.display = 'none';
            }

            document.getElementById('fresh-dlg-message').innerHTML = opts.messageHtml || escapeHtml(opts.message || '');

            const hlEl = document.getElementById('fresh-dlg-highlight');
            if (opts.highlightHtml) {
                hlEl.innerHTML = opts.highlightHtml;
                hlEl.style.display = 'block';
            } else {
                hlEl.style.display = 'none';
            }

            const inWrap = document.getElementById('fresh-dlg-input-wrap');
            const inEl = document.getElementById('fresh-dlg-input');
            if (opts.input) {
                inWrap.style.display = 'block';
                inEl.value = opts.inputDefault || '';
                inEl.placeholder = opts.inputPlaceholder || 'Enter note...';
                setTimeout(() => inEl.focus(), 50);
            } else {
                inWrap.style.display = 'none';
            }

            const okBtn = document.getElementById('fresh-dlg-confirm');
            okBtn.textContent = opts.confirmText || 'Confirm';
            okBtn.style.background = tone.btnBg;
            okBtn.style.color = '#ffffff';

            const modal = document.getElementById('modal-fresh-dialog');
            if (modal) {
                modal.classList.add('active');
                modal.style.display = 'flex';
            }
        });
    }

    window.resolveFreshDialog = function (val) {
        const modal = document.getElementById('modal-fresh-dialog');
        if (modal) {
            modal.classList.remove('active');
            modal.style.display = 'none';
        }
        if (freshDialogResolver) {
            const fn = freshDialogResolver;
            freshDialogResolver = null;
            fn(val);
        }
    };

    window.confirmFreshDialog = function () {
        if (freshDialogHasInput) {
            const val = document.getElementById('fresh-dlg-input')?.value || '';
            resolveFreshDialog(val);
        } else {
            resolveFreshDialog(true);
        }
    };

    // Initialize on DOM Ready (+ handle deep-links from notifications e.g. ?open_prog=7&stage=research)
    document.addEventListener('DOMContentLoaded', async () => {
        renderWeekSelectorBar();
        await Promise.all([
            loadFreshPrograms(),
            loadCalendarMonthData(),
            loadStaffAndEditors()
        ]);

        const params = new URLSearchParams(window.location.search);
        const openProgId = parseInt(params.get('open_prog') || '0', 10);
        const openStageKey = params.get('stage') || null;
        if (openProgId > 0) {
            openProgramWorkspace(openProgId, openStageKey);
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }
    });

    // 1. Fetch Digital Editors & All Staff (for Anchor/Producer)
    async function loadStaffAndEditors() {
        try {
            const res = await fetch('api/digital_programs.php?action=get_editors');
            const data = await res.json();
            if (data.success) {
                allEditors = data.editors || [];
                allStaff = data.all_staff || allEditors;
                populateModalEditors(allEditors);
                populateStaffSelects(allStaff);
            }
        } catch (e) {
            console.error('Failed to load staff list:', e);
        }
    }

    function populateStaffSelects(staffList) {
        // Rendered dynamically in searchable dropdown menus when opened/filtered
        renderStaffPickerMenu('anchor', '');
        renderStaffPickerMenu('producer', '');
        renderStaffPickerMenu('cameraman', '');
    }

    function renderStaffPickerMenu(role, query) {
        const menu = document.getElementById(`assign-prog-${role}-menu`);
        const hiddenEl = document.getElementById(`assign-prog-${role}`);
        if (!menu) return;

        const q = (query || '').trim().toLowerCase();
        const selectedId = hiddenEl ? String(hiddenEl.value || '') : '';
        const matches = allStaff.filter(s => {
            if (!q) return true;
            const hay = `${s.name || ''} ${s.designation || ''} ${s.department_name || ''} ${s.emp_code || ''}`.toLowerCase();
            return hay.includes(q);
        });

        if (matches.length === 0) {
            menu.innerHTML = `<div style="padding: 10px 12px; font-size: 12px; color: var(--text-muted); text-align: center;">No matching staff</div>`;
            return;
        }

        menu.innerHTML = matches.slice(0, 60).map(s => {
            const isSel = String(s.id) === selectedId;
            const sub = [s.designation, s.department_name].filter(Boolean).join(' • ');
            return `
                <div onmousedown="selectStaffPicker('${role}', ${s.id})"
                    style="padding: 7px 10px; cursor: pointer; border-bottom: 1px solid var(--border-color); background: ${isSel ? 'rgba(16, 185, 129, 0.12)' : 'transparent'}; display: flex; flex-direction: column; gap: 1px;"
                    onmouseover="this.style.background='rgba(16, 185, 129, 0.1)'"
                    onmouseout="this.style.background='${isSel ? 'rgba(16, 185, 129, 0.12)' : 'transparent'}'">
                    <div style="font-size: 12px; font-weight: 700; color: var(--text-main); display: flex; justify-content: space-between; align-items: center;">
                        <span>${escapeHtml(s.name)}</span>
                        ${isSel ? '<span style="color: #10b981; font-size: 11px;">✔</span>' : ''}
                    </div>
                    ${sub ? `<div style="font-size: 10.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(sub)}</div>` : ''}
                </div>
            `;
        }).join('');
    }

    function setStaffPickerValue(role, staffId, fallbackName = '') {
        const hiddenEl = document.getElementById(`assign-prog-${role}`);
        const searchEl = document.getElementById(`assign-prog-${role}-search`);
        const clearBtn = document.getElementById(`assign-prog-${role}-clear`);
        const idNum = staffId ? parseInt(staffId, 10) : 0;

        if (!idNum) {
            if (hiddenEl) hiddenEl.value = '';
            if (searchEl) searchEl.value = '';
            if (clearBtn) clearBtn.style.display = 'none';
            return;
        }

        const found = allStaff.find(s => parseInt(s.id, 10) === idNum);
        const label = found ? found.name : (fallbackName || '');
        if (hiddenEl) hiddenEl.value = String(idNum);
        if (searchEl) searchEl.value = label;
        if (clearBtn) clearBtn.style.display = label ? 'inline-flex' : 'none';
    }

    window.openStaffPicker = function (role) {
        const progMenu = document.getElementById('assign-prog-name-menu');
        if (progMenu) progMenu.style.display = 'none';
        ['anchor', 'producer', 'cameraman'].forEach(r => {
            if (r !== role) {
                const m = document.getElementById(`assign-prog-${r}-menu`);
                if (m) m.style.display = 'none';
            }
        });

        const menu = document.getElementById(`assign-prog-${role}-menu`);
        const searchEl = document.getElementById(`assign-prog-${role}-search`);
        if (!menu) return;
        // Show full list when opening with an already-selected name so user can switch easily
        const hiddenEl = document.getElementById(`assign-prog-${role}`);
        const found = hiddenEl && hiddenEl.value ? allStaff.find(s => String(s.id) === String(hiddenEl.value)) : null;
        const query = (found && searchEl && searchEl.value === found.name) ? '' : (searchEl ? searchEl.value : '');
        renderStaffPickerMenu(role, query);
        menu.style.display = 'block';
    };

    window.filterStaffPicker = function (role, val) {
        const hiddenEl = document.getElementById(`assign-prog-${role}`);
        const clearBtn = document.getElementById(`assign-prog-${role}-clear`);
        if (hiddenEl) hiddenEl.value = '';
        if (clearBtn) clearBtn.style.display = val ? 'inline-flex' : 'none';
        renderStaffPickerMenu(role, val);
        const menu = document.getElementById(`assign-prog-${role}-menu`);
        if (menu) menu.style.display = 'block';
    };

    window.selectStaffPicker = function (role, staffId) {
        setStaffPickerValue(role, staffId);
        const menu = document.getElementById(`assign-prog-${role}-menu`);
        if (menu) menu.style.display = 'none';
    };

    window.clearStaffPicker = function (role) {
        setStaffPickerValue(role, null);
        renderStaffPickerMenu(role, '');
        const searchEl = document.getElementById(`assign-prog-${role}-search`);
        if (searchEl) searchEl.focus();
    };

    // Searchable Program Name Picker (mirrors Anchor & Producer pickers + supports adding new program names)
    function getCombinedProgramNames() {
        const map = new Map();
        (allProgramNames || []).forEach(n => {
            const trimmed = String(n || '').trim();
            if (trimmed) map.set(trimmed.toLowerCase(), trimmed);
        });
        DEFAULT_PROGRAM_NAMES.forEach(n => {
            if (!map.has(n.toLowerCase())) map.set(n.toLowerCase(), n);
        });
        return Array.from(map.values()).sort((a, b) => a.localeCompare(b));
    }

    function renderProgramPickerMenu(query) {
        const menu = document.getElementById('assign-prog-name-menu');
        const inputEl = document.getElementById('assign-prog-name');
        if (!menu) return;

        const q = (query || '').trim();
        const qLower = q.toLowerCase();
        const curVal = (inputEl?.value || '').trim();
        const list = getCombinedProgramNames();
        const matches = list.filter(name => !qLower || name.toLowerCase().includes(qLower));
        const hasExact = q && list.some(name => name.toLowerCase() === qLower);

        let html = matches.slice(0, 60).map(name => {
            const isSel = name.toLowerCase() === curVal.toLowerCase();
            const safeJs = name.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
            return `
                <div onmousedown="selectProgramPicker('${safeJs}')"
                    style="padding: 7px 10px; cursor: pointer; border-bottom: 1px solid var(--border-color); background: ${isSel ? 'rgba(16, 185, 129, 0.12)' : 'transparent'}; display: flex; justify-content: space-between; align-items: center; font-size: 12px; font-weight: 700; color: var(--text-main);"
                    onmouseover="this.style.background='rgba(16, 185, 129, 0.1)'"
                    onmouseout="this.style.background='${isSel ? 'rgba(16, 185, 129, 0.12)' : 'transparent'}'">
                    <span>📺 ${escapeHtml(name)}</span>
                    ${isSel ? '<span style="color: #10b981; font-size: 11px;">✔</span>' : ''}
                </div>
            `;
        }).join('');

        if (q && !hasExact) {
            const safeJs = q.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
            html += `
                <div onmousedown="selectProgramPicker('${safeJs}')"
                    style="padding: 8px 10px; cursor: pointer; background: rgba(16, 185, 129, 0.08); font-size: 12px; font-weight: 700; color: #059669; display: flex; align-items: center; gap: 6px;">
                    <span>➕</span> Use "${escapeHtml(q)}"
                </div>
            `;
        }

        if (!html) {
            html = `<div style="padding: 10px 12px; font-size: 12px; color: var(--text-muted); text-align: center;">Type a program name...</div>`;
        }
        menu.innerHTML = html;
    }

    function setProgramPickerValue(name) {
        const inputEl = document.getElementById('assign-prog-name');
        const clearBtn = document.getElementById('assign-prog-name-clear');
        const val = (name || '').trim();
        if (inputEl) inputEl.value = val;
        if (clearBtn) clearBtn.style.display = val ? 'inline-flex' : 'none';
    }

    window.openProgramPicker = function () {
        ['anchor', 'producer', 'cameraman'].forEach(r => {
            const m = document.getElementById(`assign-prog-${r}-menu`);
            if (m) m.style.display = 'none';
        });
        const menu = document.getElementById('assign-prog-name-menu');
        const inputEl = document.getElementById('assign-prog-name');
        if (!menu) return;
        const cur = (inputEl?.value || '').trim();
        const isExisting = getCombinedProgramNames().some(n => n.toLowerCase() === cur.toLowerCase());
        renderProgramPickerMenu(isExisting ? '' : cur);
        menu.style.display = 'block';
    };

    window.filterProgramPicker = function (val) {
        const clearBtn = document.getElementById('assign-prog-name-clear');
        if (clearBtn) clearBtn.style.display = val ? 'inline-flex' : 'none';
        renderProgramPickerMenu(val);
        const menu = document.getElementById('assign-prog-name-menu');
        if (menu) menu.style.display = 'block';
    };

    window.selectProgramPicker = function (name) {
        setProgramPickerValue(name);
        const menu = document.getElementById('assign-prog-name-menu');
        if (menu) menu.style.display = 'none';
    };

    window.clearProgramPicker = function () {
        setProgramPickerValue('');
        renderProgramPickerMenu('');
        const inputEl = document.getElementById('assign-prog-name');
        if (inputEl) inputEl.focus();
    };

    function populateModalEditors(editors, selectedIds = []) {
        const container = document.getElementById('assign-editors-container');
        if (!container) return;

        if (!editors || editors.length === 0) {
            container.innerHTML = '<div style="color: var(--text-muted); font-size: 12px; padding: 8px;">No digital editors found.</div>';
            return;
        }

        let html = '';
        editors.forEach(ed => {
            const isChecked = selectedIds.includes(parseInt(ed.id, 10));
            const initial = (ed.name || 'E').substring(0, 1).toUpperCase();
            const avatarHtml = ed.avatar
                ? `<img src="${escapeHtml(ed.avatar)}" style="width: 22px; height: 22px; border-radius: 50%; object-fit: cover;">`
                : `<div style="width: 22px; height: 22px; border-radius: 50%; background: #3b82f6; color: #fff; font-size: 10px; font-weight: 700; display: flex; align-items: center; justify-content: center;">${initial}</div>`;

            html += `
                <label class="editor-select-chip ${isChecked ? 'selected' : ''}" style="display: flex; align-items: center; gap: 7px; padding: 5px 8px; border-radius: 7px; border: 1px solid ${isChecked ? '#10b981' : 'var(--border-color)'}; background: ${isChecked ? 'rgba(16, 185, 129, 0.08)' : 'var(--bg-card)'}; cursor: pointer; user-select: none;">
                    <input type="checkbox" name="assign_editors[]" value="${ed.id}" ${isChecked ? 'checked' : ''} onchange="toggleEditorChip(this)" style="display: none;">
                    ${avatarHtml}
                    <div style="flex: 1; min-width: 0;">
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(ed.name)}</div>
                    </div>
                    <span class="chip-check" style="font-size: 13px; color: #10b981; display: ${isChecked ? 'inline' : 'none'};">✔</span>
                </label>
            `;
        });
        container.innerHTML = html;
    }

    window.toggleEditorChip = function (checkbox) {
        const chip = checkbox.closest('.editor-select-chip');
        const checkIcon = chip.querySelector('.chip-check');
        if (checkbox.checked) {
            chip.classList.add('selected');
            chip.style.borderColor = '#10b981';
            chip.style.background = 'rgba(16, 185, 129, 0.08)';
            if (checkIcon) checkIcon.style.display = 'inline';
        } else {
            chip.classList.remove('selected');
            chip.style.borderColor = 'var(--border-color)';
            chip.style.background = 'var(--bg-card)';
            if (checkIcon) checkIcon.style.display = 'none';
        }
    };

    // 2. Calendar Operations
    async function loadCalendarMonthData() {
        try {
            const res = await fetch(`api/digital_programs.php?action=calendar_counts&month=${currentMonth}`);
            const data = await res.json();
            if (data.success) {
                calendarCounts = data.days || {};
            }
        } catch (e) {
            console.error('Failed to load calendar counts:', e);
        }
        renderCalendar();
    }

    function renderWeekSelectorBar() {
        const select = document.getElementById('filter-week');
        if (!select) return;

        const [yearStr, monthNumStr] = currentMonth.split('-');
        const y = parseInt(yearStr, 10);
        const m = parseInt(monthNumStr, 10);
        const totalDays = new Date(y, m, 0).getDate();
        const monthShort = new Date(y, m - 1, 1).toLocaleString('en-US', { month: 'short' });
        const curWeek = getCurrentWeekNum();
        const isCurrentMonth = (currentMonth === new Date().toISOString().substring(0, 7));
        const maxWeeks = totalDays > 28 ? 5 : 4;

        let html = '';
        if (selectedDate) {
            html += `<option value="date_${selectedDate}" selected>📍 Date: ${selectedDate}</option>`;
        }
        html += `<option value="month" ${(!selectedDate && isViewMonth) ? 'selected' : ''}>📆 Month (${monthShort})</option>`;
        let isCurrentWeekSelected = false;
        for (let w = 1; w <= maxWeeks; w++) {
            const range = getWeekDateRange(currentMonth, w);
            const isCur = (isCurrentMonth && curWeek === w);
            const isSel = (!selectedDate && !isViewMonth && !isViewAll && selectedWeek === w);
            if (isCur && isSel) isCurrentWeekSelected = true;
            const curStyle = isCur ? ' style="color: #059669; font-weight: 700; background: #ecfdf5;"' : '';
            html += `<option value="week_${w}"${curStyle} ${isSel ? 'selected' : ''}>${isCur ? '🟢' : '📅'} Week ${w} (${monthShort} ${range.startDay}–${range.endDay})</option>`;
        }
        html += `<option value="all" ${(!selectedDate && isViewAll) ? 'selected' : ''}>⭐ All Time</option>`;
        select.innerHTML = html;

        if (isCurrentWeekSelected) {
            select.style.borderColor = '#10b981';
            select.style.background = 'rgba(16, 185, 129, 0.1)';
            select.style.color = '#059669';
        } else {
            select.style.borderColor = '';
            select.style.background = 'var(--bg-card)';
            select.style.color = 'var(--text-main)';
        }
    }

    window.handleWeekDropdownChange = function (val) {
        if (!val) return;
        if (val.startsWith('week_')) selectWeek(parseInt(val.replace('week_', ''), 10));
        else if (val === 'month') selectCalendarMonth();
        else if (val === 'all') selectAllPrograms();
        else if (val.startsWith('date_')) selectCalendarDate(val.replace('date_', ''));
    };

    function renderCalendar() {
        const titleEl = document.getElementById('cal-month-title');
        const gridEl = document.getElementById('cal-days-grid');
        if (!gridEl) return;

        const [yearStr, monthStr] = currentMonth.split('-');
        const year = parseInt(yearStr, 10);
        const month = parseInt(monthStr, 10) - 1;
        const dateObj = new Date(year, month, 1);
        if (titleEl) titleEl.textContent = dateObj.toLocaleString('en-US', { month: 'long', year: 'numeric' });

        const firstDayIndex = (dateObj.getDay() + 6) % 7;
        const totalDays = new Date(year, month + 1, 0).getDate();
        const todayStr = getTodayDateStr();
        const activeWeekRange = (selectedWeek && !selectedDate && !isViewMonth && !isViewAll)
            ? getWeekDateRange(currentMonth, selectedWeek) : null;

        let html = '';
        for (let i = 0; i < firstDayIndex; i++) {
            html += `<div style="padding: 6px; opacity: 0.2;"></div>`;
        }
        for (let day = 1; day <= totalDays; day++) {
            const dayStr = String(day).padStart(2, '0');
            const fullDateStr = `${currentMonth}-${dayStr}`;
            const isSelected = (!isViewMonth && !isViewAll && selectedDate === fullDateStr);
            const inActiveWeek = activeWeekRange && (day >= activeWeekRange.startDay && day <= activeWeekRange.endDay);
            const isToday = (fullDateStr === todayStr);

            const dayStats = calendarCounts[fullDateStr];
            let dotHtml = '';
            if (dayStats && dayStats.total > 0) {
                const dotColor = (dayStats.completed === dayStats.total) ? '#10b981' : '#f59e0b';
                dotHtml = `<span style="position: absolute; bottom: 2px; left: 50%; transform: translateX(-50%); width: 5px; height: 5px; border-radius: 50%; background: ${dotColor};"></span>`;
            }

            let bgStyle = 'transparent';
            let textColor = 'var(--text-main)';
            let borderStyle = '1px solid transparent';
            if (isSelected) { bgStyle = 'linear-gradient(135deg, #10b981, #059669)'; textColor = '#ffffff'; }
            else if (inActiveWeek) { bgStyle = 'rgba(16, 185, 129, 0.14)'; textColor = '#047857'; borderStyle = '1px solid rgba(16, 185, 129, 0.35)'; }
            else if (isToday) { borderStyle = '1px solid #10b981'; textColor = '#10b981'; bgStyle = 'rgba(16, 185, 129, 0.06)'; }

            html += `
                <div onclick="selectCalendarDate('${fullDateStr}')" style="position: relative; padding: 7px 2px; border-radius: 6px; cursor: pointer; background: ${bgStyle}; color: ${textColor}; border: ${borderStyle}; font-size: 11.5px; font-weight: ${isSelected || inActiveWeek || isToday ? '700' : '500'}; transition: all 0.15s ease;" title="${dayStats ? dayStats.total + ' programs' : 'No programs'}">
                    ${day}
                    ${dotHtml}
                </div>
            `;
        }
        gridEl.innerHTML = html;
    }

    window.changeCalendarMonth = function (offset) {
        const [y, m] = currentMonth.split('-').map(Number);
        const newDate = new Date(y, m - 1 + offset, 1);
        currentMonth = `${newDate.getFullYear()}-${String(newDate.getMonth() + 1).padStart(2, '0')}`;
        renderWeekSelectorBar();
        loadCalendarMonthData();
        loadFreshPrograms();
    };

    window.selectWeek = function (w) {
        selectedWeek = w; selectedDate = null; isViewMonth = false; isViewAll = false;
        renderWeekSelectorBar(); renderCalendar(); loadFreshPrograms();
    };

    window.selectCalendarDate = function (dateStr) {
        selectedDate = dateStr; selectedWeek = null; isViewMonth = false; isViewAll = false;
        closeMobileCalendar();
        renderWeekSelectorBar(); renderCalendar(); loadFreshPrograms();
    };

    window.selectCalendarMonth = function () {
        isViewMonth = true; isViewAll = false; selectedDate = null; selectedWeek = null;
        closeMobileCalendar();
        renderWeekSelectorBar(); renderCalendar(); loadFreshPrograms();
    };

    window.selectAllPrograms = function () {
        isViewAll = true; isViewMonth = false; selectedDate = null; selectedWeek = null;
        closeMobileCalendar();
        renderWeekSelectorBar(); renderCalendar(); loadFreshPrograms();
    };

    window.handlePhaseFilterChange = function (val) {
        selectedPhase = val || 'all';
        loadFreshPrograms();
    };

    window.filterByPhaseKpi = function (phase) {
        selectedPhase = phase || 'all';
        const sel = document.getElementById('filter-phase');
        if (sel) sel.value = selectedPhase;
        loadFreshPrograms();
    };

    // 3. Load Fresh Programs Board
    async function loadFreshPrograms() {
        const tbody = document.getElementById('fresh-programs-tbody');
        if (!tbody) return;

        selectedRegion = document.getElementById('filter-region')?.value || 'all';
        selectedPhase = document.getElementById('filter-phase')?.value || 'all';
        selectedProgram = document.getElementById('filter-program')?.value || 'all';

        let url = `api/digital_programs.php?action=list&region=${encodeURIComponent(selectedRegion)}&phase=${encodeURIComponent(selectedPhase)}`;
        if (selectedProgram !== 'all') url += `&program_name=${encodeURIComponent(selectedProgram)}`;

        if (isViewAll) {
            // no date filter
        } else if (isViewMonth) {
            url += `&month=${encodeURIComponent(currentMonth)}`;
        } else if (selectedWeek) {
            const range = getWeekDateRange(currentMonth, selectedWeek);
            url += `&date_from=${encodeURIComponent(range.startDate)}&date_to=${encodeURIComponent(range.endDate)}`;
        } else {
            const d = selectedDate || getTodayDateStr();
            url += `&date=${encodeURIComponent(d)}`;
        }

        if (searchQuery) url += `&search=${encodeURIComponent(searchQuery)}`;

        const fpTabEl = document.getElementById('tab-fresh-programs');
        try {
            const res = await fetch(url);
            const data = await res.json();
            if (!data.success) {
                tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #dc2626; padding: 30px;">${escapeHtml(data.message || 'Error loading programs')}</td></tr>`;
                return;
            }

            allPrograms = data.programs || [];
            isHod = !!data.is_hod;
            currentUserId = parseInt(data.current_user_id || 0, 10);
            if (data.program_names) {
                allProgramNames = data.program_names;
                populateProgramFilters(allProgramNames);
            }
            updateKpiStats(data.stats || {});
            renderProgramsTable(allPrograms);
        } catch (e) {
            console.error('Failed to load fresh programs:', e);
            tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #dc2626; padding: 30px;">Network error loading programs. Please retry.</td></tr>`;
        } finally {
            if (fpTabEl) fpTabEl.classList.remove('fp-initial-loading');
        }
    }
    window.loadFreshPrograms = loadFreshPrograms;

    function populateProgramFilters(names) {
        if (!Array.isArray(names)) return;
        const filterSelect = document.getElementById('filter-program');
        if (filterSelect) {
            const curVal = selectedProgram || filterSelect.value || 'all';
            let html = '<option value="all">All Programs</option>';
            names.forEach(n => {
                html += `<option value="${escapeHtml(n)}" ${n === curVal ? 'selected' : ''}>${escapeHtml(n)}</option>`;
            });
            filterSelect.innerHTML = html;
        }
        const datalist = document.getElementById('program-names-list');
        if (datalist) {
            datalist.innerHTML = names.map(n => `<option value="${escapeHtml(n)}">`).join('');
        }
    }

    function updateKpiStats(stats) {
        const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        setTxt('kpi-prog-total', stats.total || 0);
        setTxt('kpi-prog-pre', stats.pre_production || 0);
        setTxt('kpi-prog-shoot', stats.shoot || 0);
        setTxt('kpi-prog-post', stats.post_production || 0);
        setTxt('kpi-prog-ready', stats.ready_digital || 0);
        setTxt('kpi-prog-clips', stats.clips || 0);
        setTxt('kpi-prog-reels', stats.reels || 0);

        document.querySelectorAll('.fresh-kpi-card').forEach(c => c.classList.remove('active-card'));
        const map = {
            all: 'card-kpi-total',
            pre_production: 'card-kpi-pre',
            shoot: 'card-kpi-shoot',
            post_production: 'card-kpi-post',
            ready_digital: 'card-kpi-ready'
        };
        document.getElementById(map[selectedPhase] || 'card-kpi-total')?.classList.add('active-card');
    }

    window.closeMobileCalendar = function () {
        const cal = document.getElementById('fp-calendar-sidebar');
        const btn = document.getElementById('btn-fp-toggle-cal');
        if (cal) cal.classList.remove('cal-open-mobile');
        if (btn) {
            btn.style.background = '';
            btn.style.borderColor = '';
            btn.style.color = '';
        }
    };

    window.toggleMobileCalendar = function () {
        const cal = document.getElementById('fp-calendar-sidebar');
        const btn = document.getElementById('btn-fp-toggle-cal');
        if (!cal) return;
        const isOpen = cal.classList.toggle('cal-open-mobile');
        if (btn) {
            btn.style.background = isOpen ? 'rgba(16, 185, 129, 0.14)' : '';
            btn.style.borderColor = isOpen ? '#10b981' : '';
            btn.style.color = isOpen ? '#059669' : '';
        }
    };

    window.setWorkspaceMobilePane = function (pane) {
        const el = document.getElementById('ws-view-stages');
        if (!el) return;
        if (pane === 'stages') {
            el.classList.remove('ws-mob-chat');
            el.classList.add('ws-mob-stages');
        } else {
            el.classList.remove('ws-mob-stages');
            el.classList.add('ws-mob-chat');
        }
    };

    // 4. Render Executive Pipeline Table (Desktop) + Native Episode Cards (Mobile)
    function renderProgramsTable(programs) {
        const tbody = document.getElementById('fresh-programs-tbody');
        const mobileBox = document.getElementById('fresh-programs-mobile-cards');
        if (!tbody) return;

        if (programs.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" style="text-align: center; padding: 48px 20px; color: var(--text-muted);">
                        <div style="font-size: 30px; margin-bottom: 8px;">🎬</div>
                        <div style="font-size: 14px; font-weight: 700; color: var(--text-main);">No fresh programs found</div>
                        <div style="font-size: 12px; margin-top: 4px;">Click "➕ Add Program" to schedule an episode.</div>
                    </td>
                </tr>
            `;
            if (mobileBox) {
                mobileBox.innerHTML = `
                    <div style="text-align: center; padding: 36px 14px; color: var(--text-muted);">
                        <div style="font-size: 28px; margin-bottom: 6px;">🎬</div>
                        <div style="font-size: 13.5px; font-weight: 700; color: var(--text-main);">No fresh programs found</div>
                    </div>
                `;
            }
            return;
        }

        const groups = {};
        programs.forEach(prog => {
            const d = prog.program_date;
            if (!groups[d]) groups[d] = [];
            groups[d].push(prog);
        });

        const sortedDates = Object.keys(groups).sort();
        let html = '';
        let mobHtml = '';

        sortedDates.forEach(dateStr => {
            const dayProgs = groups[dateStr];
            const dateObj = new Date(dateStr + 'T00:00:00');
            const dayName = dateObj.toLocaleDateString('en-US', { weekday: 'short', day: 'numeric', month: 'short' });

            html += `
                <tr>
                    <td class="day-section-header">
                        📅 ${escapeHtml(dayName)} <span style="font-weight: 600; opacity: 0.65; margin-left: 5px;">(${dayProgs.length})</span>
                    </td>
                    <td colspan="5" class="day-section-header-rest"></td>
                </tr>
            `;
            mobHtml += `<div class="fp-mob-day-hdr">📅 ${escapeHtml(dayName)} (${dayProgs.length})</div>`;

            dayProgs.forEach(prog => {
                const region = prog.region || 'LHR';
                const formatType = prog.format_type || 'Studio';
                const doneCnt = parseInt(prog.stages_done_count || 0, 10);
                const totalStages = parseInt(prog.stages_total || 13, 10);
                const pct = Math.round((doneCnt / totalStages) * 100);

                let phaseLabel = 'Pre-Prod';
                let barColor = '#f59e0b';
                let pillBg = 'rgba(245, 158, 11, 0.14)';
                let pillCol = '#d97706';

                if (prog.has_revision) {
                    phaseLabel = '🔁 Revision';
                    barColor = '#ef4444'; pillBg = 'rgba(239, 68, 68, 0.14)'; pillCol = '#dc2626';
                } else if (prog.current_phase === 'ready_digital') {
                    phaseLabel = '📡 TX & Digital';
                    barColor = '#10b981'; pillBg = 'rgba(16, 185, 129, 0.14)'; pillCol = '#059669';
                } else if (prog.current_phase === 'post_production') {
                    phaseLabel = '✂️ Editing / Post';
                    barColor = '#8b5cf6'; pillBg = 'rgba(139, 92, 246, 0.14)'; pillCol = '#7c3aed';
                } else if (prog.current_phase === 'shoot') {
                    phaseLabel = '🎥 Shoot';
                    barColor = '#ef4444'; pillBg = 'rgba(239, 68, 68, 0.14)'; pillCol = '#dc2626';
                } else {
                    phaseLabel = '📝 Pre-Prod';
                }

                // Safe Next-Stage shortcut pill (opens Workspace directly on that stage; never mutates status by misclick)
                let nextLineHtml = '';
                if (prog.next_stage_key && prog.next_stage_label) {
                    nextLineHtml = `
                        <button type="button" class="btn-next-stage-quick" onclick="openProgramWorkspace(${prog.id}, '${escapeHtml(prog.next_stage_key)}')" title="Open ${escapeHtml(prog.next_stage_label)} in Workspace">
                            → ${escapeHtml(prog.next_stage_label)}
                        </button>
                    `;
                } else {
                    nextLineHtml = `<span style="font-size: 11px; color: #059669; font-weight: 700;">✅ Complete</span>`;
                }

                // Team (Anchor & Producer) dedicated clean cell
                let teamLines = [];
                if (prog.anchor_name) {
                    teamLines.push(`<div style="display: flex; align-items: center; gap: 5px; font-size: 12px; color: var(--text-main);"><span style="opacity: 0.75;">🎤</span><span style="font-weight: 600;">${escapeHtml(prog.anchor_name)}</span></div>`);
                }
                if (prog.producer_name) {
                    teamLines.push(`<div style="display: flex; align-items: center; gap: 5px; font-size: 11.5px; color: var(--text-muted); margin-top: 2px;"><span style="opacity: 0.75;">🎬</span><span>${escapeHtml(prog.producer_name)}</span></div>`);
                }
                if (prog.cameraman_name) {
                    teamLines.push(`<div style="display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--text-muted); margin-top: 2px;"><span style="opacity: 0.75;">🎥</span><span>${escapeHtml(prog.cameraman_name)}</span></div>`);
                }
                const teamHtml = teamLines.length
                    ? teamLines.join('')
                    : `<span style="font-size: 11.5px; color: var(--text-muted); opacity: 0.7;">— Unassigned</span>`;

                // Digital Role activates once program reaches Editing / Post-Production (or already has Clips/Reels/Digital activity)
                const isDigitalActive = (
                    prog.current_phase === 'post_production' ||
                    prog.current_phase === 'ready_digital' ||
                    prog.clips_count > 0 ||
                    prog.reels_count > 0 ||
                    prog.status === 'completed'
                );

                let digitalHtml = '';
                if (!isDigitalActive) {
                    const waitLabel = prog.current_phase === 'shoot' ? '⏳ After Shoot' : '— Awaiting Edit';
                    digitalHtml = `<span style="display: inline-block; font-size: 11px; font-weight: 600; color: var(--text-muted); background: var(--bg-card-elevated); border: 1px dashed var(--border-color); padding: 4px 10px; border-radius: 99px;">${waitLabel}</span>`;
                } else {
                    const stColors = {
                        pending: { bg: 'rgba(245, 158, 11, 0.14)', color: '#d97706', label: 'Pending' },
                        in_progress: { bg: 'rgba(139, 92, 246, 0.14)', color: '#7c3aed', label: 'Editing' },
                        completed: { bg: 'rgba(16, 185, 129, 0.14)', color: '#059669', label: '🔒 Done' }
                    };
                    const sc = stColors[prog.status] || stColors.pending;
                    const statusHtml = prog.can_work
                        ? `<select onchange="handleStatusChange(${prog.id}, this.value)" style="font-size: 11px; font-weight: 700; padding: 3px 7px; border-radius: 99px; border: 1px solid ${sc.color}44; background: ${sc.bg}; color: ${sc.color}; cursor: pointer; outline: none;">
                               <option value="pending" ${prog.status === 'pending' ? 'selected' : ''}>Pending</option>
                               <option value="in_progress" ${prog.status === 'in_progress' ? 'selected' : ''}>Editing</option>
                               <option value="completed" ${prog.status === 'completed' ? 'selected' : ''}>Done</option>
                           </select>`
                        : `<span style="display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 99px; background: ${sc.bg}; color: ${sc.color};">${sc.label}</span>`;

                    const clipsBtn = `<button type="button" onclick="openLinksPopover(${prog.id}, 'clip')" style="padding: 2px 7px; border-radius: 6px; border: 1px solid rgba(236, 72, 153, 0.35); background: rgba(236, 72, 153, 0.08); color: #db2777; font-size: 11px; font-weight: 700; cursor: pointer;" title="Clips">✂️ ${prog.clips_count}</button>`;
                    const reelsBtn = `<button type="button" onclick="openLinksPopover(${prog.id}, 'reel')" style="padding: 2px 7px; border-radius: 6px; border: 1px solid rgba(6, 182, 212, 0.35); background: rgba(6, 182, 212, 0.08); color: #0891b2; font-size: 11px; font-weight: 700; cursor: pointer;" title="Reels">📱 ${prog.reels_count}</button>`;
                    const editorsSub = (prog.editors && prog.editors.length)
                        ? `<div style="font-size: 10.5px; color: var(--text-muted); margin-top: 4px;">👥 ${escapeHtml(prog.editors.map(e => e.name.split(' ')[0]).join(', '))}</div>`
                        : '';

                    digitalHtml = `
                        <div style="display: inline-flex; align-items: center; justify-content: center; gap: 5px; flex-wrap: nowrap;">
                            ${clipsBtn}
                            ${reelsBtn}
                            ${statusHtml}
                        </div>
                        ${editorsSub}
                    `;
                }

                // Air Date & Notes / Source cell (on scroll)
                let extraLinks = [];
                if (prog.source_url) {
                    const isHttp = /^https?:\/\//i.test(prog.source_url);
                    extraLinks.push(isHttp
                        ? `<a href="${escapeHtml(prog.source_url)}" target="_blank" rel="noopener" style="font-size: 11px; color: #2563eb; text-decoration: none; font-weight: 700;">🔗 Source</a>`
                        : `<button type="button" onclick="copyTextQuick('${escapeHtml(prog.source_url)}')" style="background: none; border: none; padding: 0; font-size: 11px; color: #2563eb; font-weight: 700; cursor: pointer;">📁 NAS</button>`);
                }
                if (prog.notes) {
                    extraLinks.push(`<button type="button" onclick="showProgramInstructions(${prog.id})" style="background: none; border: none; padding: 0; font-size: 11px; color: #d97706; font-weight: 700; cursor: pointer;">📝 Note</button>`);
                }

                const msgCnt = parseInt(prog.messages_count || 0, 10);
                const openLabel = msgCnt > 0 ? `💬 Open (${msgCnt})` : '💬 Open';

                html += `
                    <tr class="prog-data-row">
                        <td class="col-sticky-prog" style="white-space: nowrap;">
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: nowrap;">
                                <a href="javascript:void(0)" onclick="openProgramWorkspace(${prog.id}, '${escapeHtml(prog.next_stage_key || 'topic')}')" style="font-weight: 800; font-size: 13px; color: var(--text-main); text-decoration: none;">
                                    ${escapeHtml(prog.program_name)}
                                </a>
                                <span style="font-size: 10.5px; font-weight: 700; background: rgba(59, 130, 246, 0.12); color: #2563eb; padding: 1px 7px; border-radius: 5px;">${escapeHtml(prog.episode_no)}</span>
                                ${prog.is_locked ? '<span title="Locked" style="font-size: 11px;">🔒</span>' : ''}
                            </div>
                            <div style="display: flex; align-items: center; gap: 6px; margin-top: 3px;">
                                <span class="region-badge region-${escapeHtml(region)}">${escapeHtml(region)}</span>
                                <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">${escapeHtml(formatType)}</span>
                            </div>
                        </td>
                        <td style="white-space: nowrap;">
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: nowrap;">
                                <span style="font-size: 10.5px; font-weight: 800; padding: 3px 8px; border-radius: 99px; background: ${pillBg}; color: ${pillCol}; white-space: nowrap;">${phaseLabel}</span>
                                ${nextLineHtml}
                            </div>
                            <div class="stage-progress-track">
                                <div class="stage-progress-fill" style="width: ${pct}%; background: ${barColor};"></div>
                                <span class="stage-progress-label" style="color: ${pct >= 55 ? '#ffffff' : 'var(--text-main)'};">${doneCnt}/${totalStages}</span>
                            </div>
                        </td>
                        <td style="white-space: nowrap;">${teamHtml}</td>
                        <td style="text-align: center; white-space: nowrap;">
                            <button type="button" onclick="openProgramWorkspace(${prog.id}, '${escapeHtml(prog.next_stage_key || 'topic')}')" class="btn btn-primary" style="padding: 6px 13px; font-size: 11.5px; font-weight: 700; border-radius: 8px; background: #10b981; border: none; white-space: nowrap;">
                                ${openLabel}
                            </button>
                        </td>
                        <td style="text-align: center; white-space: nowrap;">${digitalHtml}</td>
                        <td style="text-align: center; white-space: nowrap;">
                            ${prog.air_time
                                ? `<span style="display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; font-weight: 700; color: #059669; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); padding: 3px 9px; border-radius: 999px;"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>${escapeHtml(formatAirTime12h(prog.air_time))}</span>`
                                : `<span style="font-size: 12px; color: var(--text-dim);">—</span>`}
                            ${extraLinks.length ? `<div style="font-size: 11px; margin-top: 4px;">${extraLinks.join(' ')}</div>` : ''}
                        </td>
                    </tr>
                `;

                // Mobile Native Card HTML
                mobHtml += `
                    <div class="fp-mob-card">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                            <div style="min-width: 0;">
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <a href="javascript:void(0)" onclick="openProgramWorkspace(${prog.id}, '${escapeHtml(prog.next_stage_key || 'topic')}')" style="font-weight: 800; font-size: 14px; color: var(--text-main); text-decoration: none;">${escapeHtml(prog.program_name)}</a>
                                    <span style="font-size: 10.5px; font-weight: 700; background: rgba(59, 130, 246, 0.12); color: #2563eb; padding: 1px 7px; border-radius: 5px;">${escapeHtml(prog.episode_no)}</span>
                                    ${prog.is_locked ? '<span style="font-size: 11px;">🔒</span>' : ''}
                                </div>
                                <div style="display: flex; align-items: center; gap: 6px; margin-top: 4px; flex-wrap: wrap;">
                                    <span class="region-badge region-${escapeHtml(region)}">${escapeHtml(region)}</span>
                                    <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">${escapeHtml(formatType)}</span>
                                    ${prog.air_time ? `<span style="font-size: 10.5px; font-weight: 700; color: #059669; background: rgba(16, 185, 129, 0.12); padding: 1px 6px; border-radius: 5px;">🕒 ${escapeHtml(formatAirTime12h(prog.air_time))}</span>` : ''}
                                </div>
                            </div>
                            <button type="button" onclick="openProgramWorkspace(${prog.id}, '${escapeHtml(prog.next_stage_key || 'topic')}')" class="btn btn-primary" style="padding: 7px 13px; font-size: 12px; font-weight: 700; border-radius: 8px; background: #10b981; border: none; white-space: nowrap; flex-shrink: 0;">
                                ${openLabel}
                            </button>
                        </div>

                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 11.5px; color: var(--text-muted);">
                            ${prog.anchor_name ? `<span>🎤 <strong style="color: var(--text-main);">${escapeHtml(prog.anchor_name)}</strong></span>` : ''}
                            ${prog.producer_name ? `<span>🎬 <strong style="color: var(--text-main);">${escapeHtml(prog.producer_name)}</strong></span>` : ''}
                            ${prog.cameraman_name ? `<span>🎥 <strong style="color: var(--text-main);">${escapeHtml(prog.cameraman_name)}</strong></span>` : ''}
                        </div>

                        <div>
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <span style="font-size: 10.5px; font-weight: 800; padding: 3px 8px; border-radius: 99px; background: ${pillBg}; color: ${pillCol};">${phaseLabel}</span>
                                ${nextLineHtml}
                            </div>
                            <div class="stage-progress-track">
                                <div class="stage-progress-fill" style="width: ${pct}%; background: ${barColor};"></div>
                                <span class="stage-progress-label" style="color: ${pct >= 55 ? '#ffffff' : 'var(--text-main)'};">${doneCnt}/${totalStages}</span>
                            </div>
                        </div>

                        ${isDigitalActive ? `<div style="padding-top: 8px; border-top: 1px dashed var(--border-color); display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;"><span style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Digital</span><div>${digitalHtml}</div></div>` : ''}
                    </div>
                `;
            });
        });

        tbody.innerHTML = html;
        if (mobileBox) mobileBox.innerHTML = mobHtml;
    }

    window.copyTextQuick = function (txt) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(txt).then(() => showToastMsg('Path copied!'));
        } else {
            prompt('Copy path:', txt);
        }
    };

    // 5. Quick 1-Click Stage Advance Directly From Main Board
    window.quickMarkStageDone = async function (progId, stageKey, stageLabel) {
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'update_stage',
                    program_id: progId,
                    stage_key: stageKey,
                    status: 'done'
                })
            });
            const data = await res.json();
            if (data.success) {
                showToastMsg(`✅ ${stageLabel} marked Done!`);
                await loadFreshPrograms();
            } else {
                showToastMsg(data.message || 'Could not update stage.', true);
            }
        } catch (e) {
            console.error(e);
            showToastMsg('Network error updating stage.', true);
        }
    };

    // =========================================================================
    // 6. 2-PANE WHATSAPP-STYLE PRODUCTION WORKSPACE MODAL (STAGES + CHAT + VOICE + TIMELINE)
    // =========================================================================
    window.openProgramWorkspace = async function (progId, focusStageKey = null) {
        wsProgramId = progId;
        wsActiveView = 'stages';
        wsBriefExpanded = false;
        setWorkspaceMobilePane('chat');

        const modal = document.getElementById('modal-program-workspace');
        if (modal) {
            modal.classList.add('active');
            modal.style.display = 'flex';
        }
        document.body.classList.add('modal-open');

        document.getElementById('ws-stages-sidebar').innerHTML = '<div style="padding: 20px; text-align: center; color: var(--text-muted); font-size: 12px;">⏳ Loading stages...</div>';
        document.getElementById('ws-stage-chat-feed').innerHTML = '';

        await refreshWorkspaceData(focusStageKey);
    };

    window.closeProgramWorkspace = function () {
        stopWorkspacePolling();
        cancelVoiceRecording();
        cancelStageReply();
        clearPendingAttachment();
        hideMentionPopup();
        wsProgramId = null;
        wsData = null;
        wsLastMessageId = 0;
        const modal = document.getElementById('modal-program-workspace');
        if (modal) {
            modal.classList.remove('active');
            modal.style.display = 'none';
        }
        document.body.classList.remove('modal-open');
    };

    function startWorkspacePolling() {
        stopWorkspacePolling();
        // Ultra-lightweight 12s delta poll — skips whenever tab is hidden or request already in flight
        wsPollTimer = setInterval(async () => {
            if (!wsProgramId || !wsData || document.hidden || wsPollBusy) return;
            wsPollBusy = true;
            try {
                const res = await fetch(`api/digital_programs.php?action=poll_stage_messages&program_id=${wsProgramId}&after_id=${wsLastMessageId}`);
                const data = await res.json();
                if (!data.success || !wsData) return;

                let needsStatusRefresh = false;
                const statusMap = data.stage_statuses || {};
                for (const st of (wsData.stages || [])) {
                    const srvSt = statusMap[st.key] || 'pending';
                    if (srvSt !== st.status) {
                        needsStatusRefresh = true;
                        break;
                    }
                }

                if (needsStatusRefresh) {
                    await refreshWorkspaceData(wsActiveStageKey);
                    loadFreshPrograms();
                    return;
                }

                const newMsgs = data.new_messages || [];
                const readsChanged = data.stage_reads && JSON.stringify(data.stage_reads) !== JSON.stringify(wsData.stage_reads || {});
                if (readsChanged) {
                    wsData.stage_reads = data.stage_reads;
                }

                if (newMsgs.length > 0) {
                    wsLastMessageId = Math.max(wsLastMessageId, parseInt(data.last_message_id || 0, 10));
                    let activeStageTouched = false;
                    newMsgs.forEach(m => {
                        if (!wsData.messages_by_stage) wsData.messages_by_stage = {};
                        if (!wsData.messages_by_stage[m.stage_key]) wsData.messages_by_stage[m.stage_key] = [];
                        if (!wsData.messages_by_stage[m.stage_key].some(ex => ex.id === m.id)) {
                            wsData.messages_by_stage[m.stage_key].push(m);
                            const stObj = wsData.stages.find(s => s.key === m.stage_key);
                            if (stObj && m.message_type !== 'system') {
                                stObj.messages_count = (stObj.messages_count || 0) + 1;
                                if (m.message_type === 'voice') stObj.voice_count = (stObj.voice_count || 0) + 1;
                                if (m.stage_key !== wsActiveStageKey && m.sender_id !== currentUserId) stObj.has_unread = true;
                            }
                            if (m.stage_key === wsActiveStageKey) activeStageTouched = true;
                        }
                    });
                    renderWorkspaceSidebar();
                    if (activeStageTouched) {
                        renderStageChatFeed(wsActiveStageKey);
                        markActiveStageRead();
                    }
                } else if (readsChanged) {
                    renderStageChatFeed(wsActiveStageKey);
                }
            } catch (e) {
                // Silent network glitch during background poll
            } finally {
                wsPollBusy = false;
            }
        }, 12000);
    }

    function stopWorkspacePolling() {
        if (wsPollTimer) {
            clearInterval(wsPollTimer);
            wsPollTimer = null;
        }
        wsPollBusy = false;
    }

    async function refreshWorkspaceData(preferredStageKey = null) {
        if (!wsProgramId) return;
        try {
            const res = await fetch(`api/digital_programs.php?action=get_workspace&program_id=${wsProgramId}`);
            const data = await res.json();
            if (!data.success) {
                showToastMsg(data.message || 'Failed to load workspace.', true);
                closeProgramWorkspace();
                return;
            }
            wsData = data;
            wsLastMessageId = parseInt(data.last_message_id || 0, 10);
            currentUserId = parseInt(data.current_user_id || currentUserId, 10);

            if (preferredStageKey && data.stages.some(s => s.key === preferredStageKey)) {
                wsActiveStageKey = preferredStageKey;
            } else if (!wsActiveStageKey || !data.stages.some(s => s.key === wsActiveStageKey)) {
                wsActiveStageKey = data.program.next_stage_key || 'topic';
            }

            renderWorkspaceHeader();
            renderWorkspaceSidebar();
            renderActiveStagePane();
            renderWorkspaceTimeline();
            applyWorkspaceViewMode();
            markActiveStageRead();
            startWorkspacePolling();
        } catch (e) {
            console.error('Workspace load error:', e);
            showToastMsg('Network error loading workspace.', true);
        }
    }

    window.toggleWorkspaceInfoPopover = function (e) {
        if (e) e.stopPropagation();
        const wrap = document.getElementById('ws-info-wrap');
        if (wrap) wrap.classList.toggle('open');
    };

    function renderWorkspaceHeader() {
        const p = wsData.program;
        document.getElementById('ws-prog-title').textContent = p.program_name || 'Program';
        const counterEl = document.getElementById('ws-prog-counter');
        if (counterEl) counterEl.textContent = `${p.stages_done_count}/${p.stages_total} Done`;

        // Populate sleek Episode Details Popover (hover on desktop, tap on mobile)
        const popEl = document.getElementById('ws-info-popover');
        if (popEl) {
            const rows = [
                ['# Episode', `<span style="background: rgba(59,130,246,0.14); color: #2563eb; padding: 1px 7px; border-radius: 5px;">${escapeHtml(p.episode_no || '—')}</span>`],
                ['🌍 City / Format', `<span class="region-badge region-${escapeHtml(p.region || 'LHR')}">${escapeHtml(p.region || 'LHR')}</span> <span style="margin-left: 4px;">${escapeHtml(p.format_type || 'Studio')}</span>`],
                ['📅 Air Date & Time', escapeHtml((formatFriendlyDate(p.program_date) || '—') + (p.air_time ? ' • ' + formatAirTime12h(p.air_time) : ''))],
                ['🎤 Anchor', escapeHtml(p.anchor_name || '—')],
                ['🎬 Producer', escapeHtml(p.producer_name || '—')],
                ['🎥 Cameraman', escapeHtml(p.cameraman_name || '—')]
            ];
            if (p.editors && p.editors.length) {
                rows.push(['👥 Digital', escapeHtml(p.editors.map(e => e.name).join(', '))]);
            }
            if (wsData.participants && wsData.participants.length) {
                rows.push(['🔒 Chat Members', `<span style="font-size: 11px; color: #059669;">${wsData.participants.length} related staff</span>`]);
            }
            if (p.source_url) {
                const isHttp = /^https?:\/\//i.test(p.source_url);
                rows.push(['🔗 Source', isHttp
                    ? `<a href="${escapeHtml(p.source_url)}" target="_blank" rel="noopener" style="color: #2563eb; text-decoration: none;">Open Link ↗</a>`
                    : `<button type="button" onclick="copyTextQuick('${escapeHtml(p.source_url)}')" style="background: none; border: none; padding: 0; color: #059669; font-weight: 700; cursor: pointer; font-size: 11.5px;">📁 Copy NAS Path</button>`]);
            }
            if (p.notes) {
                rows.push(['📝 Notes', escapeHtml(p.notes)]);
            }
            popEl.innerHTML = rows.map(([lbl, val]) => `
                <div class="ws-info-row">
                    <span class="ws-info-lbl">${lbl}</span>
                    <span class="ws-info-val">${val}</span>
                </div>
            `).join('');
        }

    window.toggleWorkspaceMoreMenu = function (e) {
        if (e) e.stopPropagation();
        const wrap = document.getElementById('ws-mob-more-wrap');
        if (wrap) wrap.classList.toggle('open');
    };

    window.toggleWorkspaceTimelineMobile = function () {
        if (window.innerWidth <= 768) {
            switchWorkspaceView(wsActiveView === 'timeline' ? 'stages' : 'timeline');
        } else {
            switchWorkspaceView('timeline');
        }
    };

    // Admin Edit / Lock / Delete actions cleanly inside Workspace header (Desktop buttons + Mobile ⋮ menu)
        const adminBox = document.getElementById('ws-prog-admin-actions');
        const mobMoreWrap = document.getElementById('ws-mob-more-wrap');
        const mobMoreMenu = document.getElementById('ws-mob-more-menu');
        if (adminBox) {
            if (p.can_manage) {
                adminBox.innerHTML = `
                    <button type="button" onclick="closeProgramWorkspace(); openAssignProgramModal(${p.id})" class="btn btn-outline" style="padding: 5px 8px; font-size: 12px; border-radius: 7px;" title="Edit Program">✏️</button>
                    <button type="button" onclick="toggleProgramLock(${p.id}, ${p.is_locked ? 0 : 1}, true)" class="btn btn-outline" style="padding: 5px 8px; font-size: 12px; border-radius: 7px;" title="${p.is_locked ? 'Unlock Program' : 'Lock Program'}">${p.is_locked ? '🔓' : '🔒'}</button>
                    <button type="button" onclick="deleteProgram(${p.id}, true)" class="btn btn-outline" style="padding: 5px 8px; font-size: 12px; border-radius: 7px; color: #dc2626;" title="Delete Program">🗑️</button>
                `;
                if (mobMoreMenu) {
                    mobMoreMenu.innerHTML = `
                        <button type="button" class="ws-mob-more-item" onclick="document.getElementById('ws-mob-more-wrap').classList.remove('open'); closeProgramWorkspace(); openAssignProgramModal(${p.id})">✏️ Edit Program</button>
                        <button type="button" class="ws-mob-more-item" onclick="document.getElementById('ws-mob-more-wrap').classList.remove('open'); toggleProgramLock(${p.id}, ${p.is_locked ? 0 : 1}, true)">${p.is_locked ? '🔓 Unlock Episode' : '🔒 Lock Episode'}</button>
                        <button type="button" class="ws-mob-more-item danger" onclick="document.getElementById('ws-mob-more-wrap').classList.remove('open'); deleteProgram(${p.id}, true)">🗑️ Delete Episode</button>
                    `;
                }
                if (mobMoreWrap) mobMoreWrap.style.visibility = 'visible';
            } else {
                adminBox.innerHTML = '';
                if (mobMoreMenu) mobMoreMenu.innerHTML = '';
                if (mobMoreWrap) mobMoreWrap.style.visibility = 'hidden';
            }
        }
    }

    window.switchWorkspaceView = function (view) {
        wsActiveView = view;
        applyWorkspaceViewMode();
    };

    function applyWorkspaceViewMode() {
        const stagesEl = document.getElementById('ws-view-stages');
        const tlEl = document.getElementById('ws-view-timeline');
        const btnStages = document.getElementById('ws-btn-tab-stages');
        const btnTl = document.getElementById('ws-btn-tab-timeline');

        if (wsActiveView === 'timeline') {
            stagesEl.style.display = 'none';
            tlEl.style.display = 'block';
            btnStages.classList.remove('active');
            btnTl.classList.add('active');
            if (window.innerWidth <= 768) btnTl.textContent = '💬 Chat';
            else btnTl.textContent = '⏱️ Timeline';
        } else {
            stagesEl.style.display = 'flex';
            tlEl.style.display = 'none';
            btnStages.classList.add('active');
            btnTl.classList.remove('active');
            btnTl.textContent = '⏱️ Timeline';
        }
    }

    function renderWorkspaceSidebar() {
        const sidebar = document.getElementById('ws-stages-sidebar');
        if (!sidebar || !wsData) return;

        const phases = [
            { id: 'pre_production', label: 'PRE-PRODUCTION', count: `${wsData.program.pre_done}/${wsData.program.pre_total}` },
            { id: 'shoot', label: 'SHOOT', count: `${wsData.program.shoot_done}/${wsData.program.shoot_total}` },
            { id: 'post_production', label: 'POST-PRODUCTION', count: `${wsData.program.post_done}/${wsData.program.post_total}` }
        ];

        const dotIcons = { pending: '○', done: '✓', approved: '✔', revision: '!' };
        let html = `
            <div class="ws-mob-stages-bar">
                <span style="font-size: 12.5px; font-weight: 800; color: var(--text-main);">Stages (${wsData.program.stages_done_count}/${wsData.program.stages_total})</span>
                <button type="button" onclick="setWorkspaceMobilePane('chat')" style="width: 28px; height: 28px; border-radius: 7px; border: 1px solid var(--border-color); background: var(--bg-card); color: var(--text-muted); font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; line-height: 1;" title="Close Stages">✕</button>
            </div>
        `;

        phases.forEach(ph => {
            html += `<div class="ws-phase-heading"><span>${ph.label}</span><span>${ph.count}</span></div>`;
            wsData.stages.filter(s => s.phase === ph.id).forEach(st => {
                const isActive = (st.key === wsActiveStageKey);
                const dotIcon = dotIcons[st.status] || '○';
                const dateStamp = st.approved_at ? formatShortDate(st.approved_at.substring(0, 10))
                    : (st.completed_at ? formatShortDate(st.completed_at.substring(0, 10)) : '');
                const badgeCnt = st.messages_count > 0
                    ? `<span style="font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 99px; background: ${st.voice_count > 0 ? 'rgba(16,185,129,0.16)' : 'rgba(148,163,184,0.2)'}; color: ${st.voice_count > 0 ? '#059669' : 'var(--text-muted)'};">${st.messages_count}${st.voice_count > 0 ? '🎙' : ''}</span>`
                    : '';

                const unreadDot = st.has_unread && !isActive ? `<span class="ws-stage-unread-dot" title="Unread messages"></span>` : '';
                html += `
                    <button type="button" class="ws-stage-item ${isActive ? 'active' : ''}" onclick="selectWorkspaceStage('${st.key}')">
                        <span class="ws-stage-dot st-${st.status}">${dotIcon}</span>
                        <div style="flex: 1; min-width: 0;">
                            <div style="font-size: 12.5px; font-weight: ${isActive || st.has_unread ? '800' : '700'}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(st.label)}</div>
                            ${dateStamp ? `<div style="font-size: 10px; color: var(--text-muted);">${escapeHtml(dateStamp)}</div>` : ''}
                        </div>
                        ${unreadDot}
                        ${badgeCnt}
                    </button>
                `;
            });
        });

        sidebar.innerHTML = html;
    }

    window.selectWorkspaceStage = function (stageKey) {
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            cancelVoiceRecording();
        }
        cancelStageReply();
        clearPendingAttachment();
        hideMentionPopup();
        wsActiveStageKey = stageKey;
        wsBriefExpanded = false;
        const stObj = wsData?.stages?.find(s => s.key === stageKey);
        if (stObj) stObj.has_unread = false;
        renderWorkspaceSidebar();
        renderActiveStagePane();
        setWorkspaceMobilePane('chat');
        markActiveStageRead();
    };

    // === Lightweight Per-Stage Read Receipts & Seen/Not Seen Computation ===
    async function markActiveStageRead() {
        if (!wsProgramId || !wsActiveStageKey || !wsData) return;
        const msgs = (wsData.messages_by_stage && wsData.messages_by_stage[wsActiveStageKey]) || [];
        if (msgs.length === 0) return;
        const maxId = parseInt(msgs[msgs.length - 1].id || 0, 10);
        if (!maxId) return;

        // Avoid redundant POST if already marked up to maxId
        const reads = (wsData.stage_reads && wsData.stage_reads[wsActiveStageKey]) || [];
        const myRec = reads.find(r => r.user_id === currentUserId);
        if (myRec && myRec.last_read_msg_id >= maxId) return;

        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'mark_stage_read',
                    program_id: wsProgramId,
                    stage_key: wsActiveStageKey,
                    last_read_msg_id: maxId
                })
            });
            const data = await res.json();
            if (data.success && data.stage_reads && wsData) {
                wsData.stage_reads = data.stage_reads;
                const stObj = wsData.stages.find(s => s.key === wsActiveStageKey);
                if (stObj) stObj.has_unread = false;
            }
        } catch (e) {}
    }

    function computeMessageSeenStats(msg, stageKey) {
        const participants = (wsData && wsData.participants) || [];
        const reads = (wsData && wsData.stage_reads && wsData.stage_reads[stageKey]) || [];
        const readMap = {};
        reads.forEach(r => { readMap[r.user_id] = r; });

        const seenBy = [];
        const notSeenBy = [];

        participants.forEach(p => {
            if (p.id === msg.sender_id) return; // Exclude the sender themselves
            const rec = readMap[p.id];
            if (rec && rec.last_read_msg_id >= msg.id) {
                seenBy.push({ ...p, read_at: rec.read_at });
            } else {
                notSeenBy.push(p);
            }
        });

        return { seenBy, notSeenBy, totalOthers: seenBy.length + notSeenBy.length };
    }

    window.openMessageSeenModal = function (msgId) {
        closeAllBubbleMenus();
        if (!wsData) return;
        const msgs = (wsData.messages_by_stage && wsData.messages_by_stage[wsActiveStageKey]) || [];
        const msg = msgs.find(m => m.id === msgId);
        if (!msg) return;

        const { seenBy, notSeenBy } = computeMessageSeenStats(msg, wsActiveStageKey);
        const previewEl = document.getElementById('msg-seen-preview');
        const listsEl = document.getElementById('msg-seen-lists');

        if (previewEl) {
            previewEl.innerHTML = `
                <div style="font-size: 11px; font-weight: 800; color: #059669;">${escapeHtml(msg.sender_name || 'Staff')} • ${formatDateTimeShort(msg.created_at)}</div>
                <div style="margin-top: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(getReplyPreviewSnippet(msg) || 'Message')}</div>
            `;
        }

        const renderPersonRow = (p, timeTxt) => `
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 8px; border-radius: 8px; background: var(--bg-card-elevated); border: 1px solid var(--border-color);">
                <div style="min-width: 0;">
                    <div style="font-size: 12.5px; font-weight: 700; color: var(--text-main);">${escapeHtml(p.name)}</div>
                    <div style="font-size: 10.5px; color: var(--text-muted);">${escapeHtml(p.role_label || 'Participant')}</div>
                </div>
                <div style="font-size: 10.5px; font-weight: 700; color: ${timeTxt ? '#059669' : 'var(--text-muted)'}; white-space: nowrap;">
                    ${timeTxt || 'Pending'}
                </div>
            </div>
        `;

        let html = `
            <div>
                <div style="font-size: 11px; font-weight: 800; color: #059669; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;">
                    ✅ Seen by (${seenBy.length})
                </div>
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    ${seenBy.length ? seenBy.map(p => renderPersonRow(p, formatDateTimeShort(p.read_at))).join('') : '<div style="font-size: 12px; color: var(--text-muted); padding: 4px 2px;">Not seen by anyone yet.</div>'}
                </div>
            </div>
            <div>
                <div style="font-size: 11px; font-weight: 800; color: #d97706; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px;">
                    ⏳ Not seen yet (${notSeenBy.length})
                </div>
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    ${notSeenBy.length ? notSeenBy.map(p => renderPersonRow(p, '')).join('') : '<div style="font-size: 12px; color: #059669; font-weight: 600; padding: 4px 2px;">Everyone has seen this message!</div>'}
                </div>
            </div>
        `;

        if (listsEl) listsEl.innerHTML = html;
        const modal = document.getElementById('modal-msg-seen-info');
        if (modal) { modal.classList.add('active'); modal.style.display = 'flex'; }
    };

    window.closeMessageSeenModal = function () {
        const modal = document.getElementById('modal-msg-seen-info');
        if (modal) { modal.classList.remove('active'); modal.style.display = 'none'; }
    };

    function renderActiveStagePane() {
        if (!wsData) return;
        const st = wsData.stages.find(s => s.key === wsActiveStageKey) || wsData.stages[0];
        if (!st) return;

        const prog = wsData.program;

        // Topbar Info
        document.getElementById('ws-active-stage-icon').textContent = st.icon || '📌';
        document.getElementById('ws-active-stage-title').textContent = st.label;

        const stBadgeMap = {
            pending: { bg: 'rgba(148, 163, 184, 0.18)', color: 'var(--text-muted)', text: '⬜ Pending' },
            done: { bg: 'rgba(59, 130, 246, 0.15)', color: '#2563eb', text: '📝 Submitted / Done' },
            approved: { bg: 'rgba(16, 185, 129, 0.16)', color: '#059669', text: '✅ Approved' },
            revision: { bg: 'rgba(239, 68, 68, 0.15)', color: '#dc2626', text: '🔁 Revision Needed' }
        };
        const sb = stBadgeMap[st.status] || stBadgeMap.pending;
        const statusEl = document.getElementById('ws-active-stage-status');
        statusEl.textContent = sb.text;
        statusEl.style.background = sb.bg;
        statusEl.style.color = sb.color;

        // Stage Action Buttons
        let actHtml = '';
        if (st.can_update) {
            if (st.status !== 'done' && st.status !== 'approved') {
                actHtml += `<button type="button" class="btn btn-primary" onclick="updateWorkspaceStageStatus('done')" style="padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 7px; background: #2563eb; border: none;">✓ Mark Done</button>`;
            } else if (st.status === 'done') {
                actHtml += `<button type="button" class="btn btn-outline" onclick="updateWorkspaceStageStatus('pending')" style="padding: 5px 10px; font-size: 11px; font-weight: 700; border-radius: 7px;">↩️ Reopen</button>`;
            }
        }
        if (prog.can_approve) {
            if (st.status !== 'approved') {
                actHtml += `<button type="button" class="btn btn-primary" onclick="updateWorkspaceStageStatus('approved')" style="padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 7px; background: #10b981; border: none;">✅ Approve</button>`;
            }
            if (st.status !== 'revision') {
                actHtml += `<button type="button" class="btn btn-outline" onclick="requestStageRevision()" style="padding: 5px 11px; font-size: 11.5px; font-weight: 700; border-radius: 7px; color: #dc2626; border-color: rgba(239,68,68,0.4);">🔁 Revision</button>`;
            }
        }
        document.getElementById('ws-active-stage-actions').innerHTML = actHtml;

        // Legacy brief bar (only shown if stage already had old saved brief text/link; new submissions go directly into chat)
        const legacyBar = document.getElementById('ws-legacy-brief-bar');
        if (legacyBar) {
            const hasLegacy = Boolean((st.content_text && st.content_text.trim()) || (st.content_link && st.content_link.trim()));
            if (hasLegacy) {
                let bHtml = `<span style="font-weight: 800; color: #059669; margin-right: 6px;">📌 ${escapeHtml(st.label)}:</span>`;
                if (st.content_text) bHtml += `<span>${escapeHtml(st.content_text)}</span>`;
                if (st.content_link) {
                    const isHttp = /^https?:\/\//i.test(st.content_link);
                    bHtml += isHttp
                        ? ` <a href="${escapeHtml(st.content_link)}" target="_blank" rel="noopener" style="color: #2563eb; font-weight: 700; text-decoration: none;">🔗 Open Link</a>`
                        : ` <button type="button" onclick="copyTextQuick('${escapeHtml(st.content_link)}')" style="border: 1px solid var(--border-color); background: var(--bg-card); color: #059669; font-weight: 700; border-radius: 5px; padding: 1px 6px; font-size: 11px; cursor: pointer;">📁 Copy Path</button>`;
                }
                legacyBar.innerHTML = bHtml;
                legacyBar.style.display = 'block';
            } else {
                legacyBar.style.display = 'none';
            }
        }

        // Keep chat input placeholder clean and minimal
        const chatIn = document.getElementById('ws-chat-input');
        if (chatIn) {
            chatIn.placeholder = 'Type a message...';
            autoGrowChatInput(chatIn);
        }

        // Composer Permissions (Auto-Lock when stage is Approved!)
        const compNormal = document.getElementById('ws-composer-normal');
        const compRec = document.getElementById('ws-composer-recording');
        const compLocked = document.getElementById('ws-composer-locked');
        const stageApproved = (st.status === 'approved');
        if (stageApproved) {
            cancelStageReply();
            clearPendingAttachment();
            hideMentionPopup();
            compNormal.style.display = 'none';
            compRec.style.display = 'none';
            compLocked.style.display = 'block';
            compLocked.innerHTML = prog.can_approve
                ? '🔒 Stage Approved &amp; Locked <span style="font-weight: 500; opacity: 0.8;">• Click Revision to reopen</span>'
                : '🔒 Stage Approved &amp; Locked';
        } else if (prog.can_chat) {
            compNormal.style.display = 'flex';
            compRec.style.display = 'none';
            compLocked.style.display = 'none';
        } else {
            compNormal.style.display = 'none';
            compRec.style.display = 'none';
            compLocked.style.display = 'block';
            compLocked.textContent = '🔒 Read-only view for this episode.';
        }

        renderStageChatFeed(st.key);
    }

    // === @Mention Autocomplete & Chat Input Handling ===
    function getMentionCandidates() {
        const map = new Map();
        const add = (name, role) => {
            const clean = String(name || '').trim();
            if (!clean) return;
            const k = clean.toLowerCase();
            if (!map.has(k)) map.set(k, { name: clean, role: role || '', priority: role ? 1 : 2 });
        };
        if (wsData && wsData.program) {
            add(wsData.program.anchor_name, 'Anchor');
            add(wsData.program.producer_name, 'Producer');
            add(wsData.program.cameraman_name, 'Cameraman');
            (wsData.program.editors || []).forEach(e => add(e.name, 'Digital'));
        }
        (allStaff || []).forEach(s => add(s.name, s.designation || s.department_name || ''));
        return Array.from(map.values());
    }

    window.handleChatInputChange = function (el) {
        autoGrowChatInput(el);
        const val = el.value || '';
        const cursor = el.selectionStart || 0;
        const before = val.slice(0, cursor);
        const match = before.match(/(?:^|\s)@([a-zA-Z0-9 ._-]{0,25})$/);
        if (!match) {
            hideMentionPopup();
            return;
        }
        const query = match[1].toLowerCase().trim();
        wsMentionStartPos = cursor - match[1].length - 1;
        const candidates = getMentionCandidates().filter(c => !query || c.name.toLowerCase().includes(query)).slice(0, 6);
        if (candidates.length === 0) {
            hideMentionPopup();
            return;
        }
        wsMentionMatches = candidates;
        wsMentionIdx = 0;
        renderMentionPopup();
    };

    function renderMentionPopup() {
        const pop = document.getElementById('ws-mention-popup');
        if (!pop) return;
        pop.innerHTML = wsMentionMatches.map((c, i) => `
            <div class="ws-mention-item ${i === wsMentionIdx ? 'active' : ''}" onmousedown="event.preventDefault(); applyMentionSelection(${i})">
                <strong style="color: var(--text-main);">@${escapeHtml(c.name)}</strong>
                ${c.role ? `<span style="font-size: 10.5px; color: var(--text-muted);">${escapeHtml(c.role)}</span>` : ''}
            </div>
        `).join('');
        pop.style.display = 'block';
    }

    function hideMentionPopup() {
        wsMentionMatches = [];
        wsMentionStartPos = -1;
        const pop = document.getElementById('ws-mention-popup');
        if (pop) pop.style.display = 'none';
    }

    window.applyMentionSelection = function (idx) {
        const c = wsMentionMatches[idx];
        const el = document.getElementById('ws-chat-input');
        if (!c || !el || wsMentionStartPos < 0) { hideMentionPopup(); return; }
        const val = el.value || '';
        const cursor = el.selectionStart || val.length;
        const inserted = `@${c.name} `;
        el.value = val.slice(0, wsMentionStartPos) + inserted + val.slice(cursor);
        const newPos = wsMentionStartPos + inserted.length;
        el.setSelectionRange(newPos, newPos);
        hideMentionPopup();
        autoGrowChatInput(el);
        el.focus();
    };

    window.toggleChatFormatToolbar = function () {
        const bar = document.getElementById('ws-fmt-toolbar');
        const btn = document.getElementById('ws-btn-fmt-toggle');
        if (!bar) return;
        const isOpen = bar.classList.toggle('open');
        if (btn) btn.classList.toggle('active', isOpen);
        document.getElementById('ws-chat-input')?.focus();
    };

    window.applyChatFormat = function (type) {
        const el = document.getElementById('ws-chat-input');
        if (!el) return;
        const val = el.value || '';
        const start = el.selectionStart ?? val.length;
        const end = el.selectionEnd ?? val.length;
        const sel = val.slice(start, end);

        let inserted = '';
        let cursorStart = start;
        let cursorEnd = end;

        if (type === 'heading' || type === 'bullet') {
            const prefix = type === 'heading' ? '# ' : '• ';
            if (sel) {
                inserted = sel.split('\n').map(line => (line.trim() ? prefix + line : line)).join('\n');
                cursorStart = start;
                cursorEnd = start + inserted.length;
            } else {
                const needNl = start > 0 && val[start - 1] !== '\n';
                inserted = (needNl ? '\n' : '') + prefix;
                cursorStart = cursorEnd = start + inserted.length;
            }
        } else {
            const wraps = {
                bold: ['*', '*'],
                italic: ['_', '_'],
                underline: ['__', '__'],
                strike: ['~', '~']
            };
            const [open, close] = wraps[type] || ['*', '*'];
            if (sel) {
                inserted = open + sel + close;
                cursorStart = start + open.length;
                cursorEnd = cursorStart + sel.length;
            } else {
                const placeholder = type === 'bold' ? 'bold text' : (type === 'italic' ? 'italic text' : (type === 'underline' ? 'underlined text' : 'text'));
                inserted = open + placeholder + close;
                cursorStart = start + open.length;
                cursorEnd = cursorStart + placeholder.length;
            }
        }

        el.value = val.slice(0, start) + inserted + val.slice(end);
        el.focus();
        el.setSelectionRange(cursorStart, cursorEnd);
        autoGrowChatInput(el);
    };

    window.handleChatInputPaste = function (e) {
        const html = e.clipboardData?.getData('text/html');
        if (!html || !/<(b|strong|u|i|em|h[1-6]|li|p|div|br)\b/i.test(html)) return;
        try {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            // Convert rich DOM nodes cleanly into WhatsApp/Markdown formatting while preserving line breaks
            const walk = (node) => {
                if (node.nodeType === 3) return node.nodeValue || '';
                if (node.nodeType !== 1) return '';
                const tag = node.tagName.toLowerCase();
                if (tag === 'script' || tag === 'style') return '';
                if (tag === 'br') return '\n';
                let inner = Array.from(node.childNodes).map(walk).join('');
                if (tag === 'b' || tag === 'strong') {
                    const t = inner.trim();
                    return t ? `**${t}**` + (inner.endsWith(' ') ? ' ' : '') : '';
                }
                if (tag === 'u') {
                    const t = inner.trim();
                    return t ? `__${t}__` + (inner.endsWith(' ') ? ' ' : '') : '';
                }
                if (tag === 'i' || tag === 'em') {
                    const t = inner.trim();
                    return t ? `_${t}_` + (inner.endsWith(' ') ? ' ' : '') : '';
                }
                if (/^h[1-6]$/.test(tag)) {
                    const t = inner.trim().replace(/^\*+|\*+$/g, '');
                    return t ? `\n# ${t}\n` : '';
                }
                if (tag === 'li') {
                    const t = inner.trim();
                    return t ? `\n• ${t}` : '';
                }
                if (tag === 'p' || tag === 'div' || tag === 'blockquote') {
                    const t = inner.trim();
                    return t ? `${t}\n` : '';
                }
                return inner;
            };
            const converted = walk(doc.body).replace(/\n{3,}/g, '\n\n').trim();
            if (!converted) return;
            e.preventDefault();
            const el = e.target;
            const start = el.selectionStart ?? el.value.length;
            const end = el.selectionEnd ?? el.value.length;
            el.value = el.value.slice(0, start) + converted + el.value.slice(end);
            const pos = start + converted.length;
            el.setSelectionRange(pos, pos);
            autoGrowChatInput(el);
        } catch (err) {
            // Fall back to default plain text paste
        }
    };

    window.handleChatInputKeydown = function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.altKey) {
            const k = (e.key || '').toLowerCase();
            if (k === 'b') { e.preventDefault(); applyChatFormat('bold'); return; }
            if (k === 'i') { e.preventDefault(); applyChatFormat('italic'); return; }
            if (k === 'u') { e.preventDefault(); applyChatFormat('underline'); return; }
        }
        if (wsMentionMatches.length > 0) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                wsMentionIdx = (wsMentionIdx + 1) % wsMentionMatches.length;
                renderMentionPopup();
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                wsMentionIdx = (wsMentionIdx - 1 + wsMentionMatches.length) % wsMentionMatches.length;
                renderMentionPopup();
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                applyMentionSelection(wsMentionIdx);
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                hideMentionPopup();
                return;
            }
        }
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendStageTextMessage();
        }
    };

    // === Quoted Reply Helpers ===
    function getReplyPreviewSnippet(msgObj) {
        if (!msgObj) return '';
        const txt = (msgObj.message_text || msgObj.reply_text || '').trim();
        const type = msgObj.message_type || msgObj.reply_type || 'text';
        const mediaName = msgObj.media_name || msgObj.reply_media_name || '';
        if (type === 'voice') return txt ? `🎙️ Voice — ${txt}` : '🎙️ Voice Note';
        if (type === 'file') {
            const isImg = /\.(jpg|jpeg|png|webp)$/i.test(mediaName || msgObj.media_path || '');
            return isImg ? (txt ? `📷 Photo — ${txt}` : '📷 Photo') : (txt ? `📄 ${mediaName} — ${txt}` : `📄 ${mediaName || 'Attachment'}`);
        }
        return txt.length > 90 ? txt.slice(0, 90) + '…' : txt;
    }

    window.startStageReply = function (msgId) {
        closeAllBubbleMenus();
        const msgs = (wsData && wsData.messages_by_stage && wsData.messages_by_stage[wsActiveStageKey]) || [];
        const target = msgs.find(m => m.id === msgId);
        if (!target) return;
        wsReplyToMsg = target;
        const strip = document.getElementById('ws-reply-strip');
        document.getElementById('ws-reply-strip-sender').textContent = `Replying to ${target.sender_name || 'Team Member'}`;
        document.getElementById('ws-reply-strip-text').textContent = getReplyPreviewSnippet(target);
        if (strip) strip.style.display = 'flex';
        document.getElementById('ws-chat-input')?.focus();
    };

    window.cancelStageReply = function () {
        wsReplyToMsg = null;
        const strip = document.getElementById('ws-reply-strip');
        if (strip) strip.style.display = 'none';
    };

    window.jumpToQuotedMessage = function (msgId) {
        const el = document.getElementById(`ws-msg-${msgId}`);
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.add('ws-msg-flash');
        setTimeout(() => el.classList.remove('ws-msg-flash'), 1400);
    };

    window.toggleBubbleMenu = function (e, msgId) {
        if (e) e.stopPropagation();
        const wrap = document.getElementById(`ws-bmenu-${msgId}`);
        if (!wrap) return;
        const wasOpen = wrap.classList.contains('open');
        closeAllBubbleMenus();
        if (!wasOpen) wrap.classList.add('open');
    };

    function closeAllBubbleMenus() {
        document.querySelectorAll('.ws-bubble-menu-wrap.open').forEach(el => el.classList.remove('open'));
    }

    // === Staged Attachment Preview Before Sending ===
    window.clearPendingAttachment = function () {
        wsPendingFile = null;
        if (wsPendingThumbUrl) {
            URL.revokeObjectURL(wsPendingThumbUrl);
            wsPendingThumbUrl = null;
        }
        const strip = document.getElementById('ws-attach-strip');
        if (strip) strip.style.display = 'none';
        const fileIn = document.getElementById('ws-chat-file-input');
        if (fileIn) fileIn.value = '';
    };

    window.autoGrowChatInput = function (el) {
        if (!el) return;
        if (!el.value || !el.value.length) {
            el.style.height = '38px';
            el.style.overflowY = 'hidden';
            return;
        }
        el.style.height = '0px';
        const nextH = Math.max(38, Math.min(el.scrollHeight + 2, 110));
        el.style.height = nextH + 'px';
        el.style.overflowY = el.scrollHeight > 110 ? 'auto' : 'hidden';
    };

    function formatTimeOnly(dtStr) {
        if (!dtStr) return '';
        try {
            const d = new Date(dtStr.replace(' ', 'T'));
            if (isNaN(d.getTime())) return dtStr;
            return d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true });
        } catch (e) {
            return dtStr;
        }
    }

    function formatDateDivider(dtStr) {
        if (!dtStr) return '';
        try {
            const d = new Date(dtStr.replace(' ', 'T'));
            if (isNaN(d.getTime())) return '';
            const today = new Date();
            const isSameDay = (a, b) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
            if (isSameDay(d, today)) return 'Today';
            const yest = new Date(today);
            yest.setDate(yest.getDate() - 1);
            if (isSameDay(d, yest)) return 'Yesterday';
            return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
        } catch (e) {
            return '';
        }
    }

    // Auto-linkify URLs, NAS UNC paths, @mentions, and safe WhatsApp/Markdown rich formatting
    function formatChatMessageBody(rawText) {
        const escaped = escapeHtml(rawText || '');
        const tokens = [];
        const hold = (htmlStr) => {
            const idx = tokens.length;
            tokens.push(htmlStr);
            return `\u0000TOK${idx}\u0000`;
        };

        // 1. Protect URLs with clickable links
        let out = escaped.replace(/(https?:\/\/[^\s<]+)/gi, (url) => {
            return hold(`<a href="${url}" target="_blank" rel="noopener" style="color: #0284c7; text-decoration: underline; font-weight: 600;">${url}</a>`);
        });

        // 2. Protect Windows NAS paths (\\server\share\...) with 1-click Copy chips
        out = out.replace(/(\\\\[A-Za-z0-9._-]+\\[^\n<]+)/g, (nasPath) => {
            const safeJs = nasPath.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
            return hold(`<span style="display: inline-flex; align-items: center; gap: 5px; background: rgba(15,23,42,0.07); padding: 2px 7px; border-radius: 6px; font-family: monospace; font-size: 11.5px; margin: 2px 0;">📁 ${nasPath} <button type="button" onclick="copyTextQuick('${safeJs}')" style="border: none; background: #10b981; color: #fff; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 4px; cursor: pointer;">Copy</button></span>`);
        });

        // 3. Protect inline `code`
        out = out.replace(/`([^`\n]+)`/g, (_, code) => hold(`<code class="ws-md-code">${code}</code>`));

        // 4. Inline rich formatting (Bold **text** or *text*, Underline __text__, Italic _text_, Strike ~text~)
        out = out.replace(/\*\*([^\n*]+?)\*\*/g, '<strong>$1</strong>');
        out = out.replace(/(^|[\s(>])\*([^\s*](?:[^*\n]*?[^\s*])?)\*(?=[\s.,!?;:)<]|$)/g, '$1<strong>$2</strong>');
        out = out.replace(/__([^\n_]+?)__/g, '<u>$1</u>');
        out = out.replace(/(^|[\s(>])_([^\s_](?:[^_\n]*?[^\s_])?)_(?=[\s.,!?;:)<]|$)/g, '$1<em>$2</em>');
        out = out.replace(/~([^\n~]+?)~/g, '<del>$1</del>');

        // 5. Line-level Headings (# Title) and Bullet lists (• item / - item)
        const lines = out.split('\n');
        const renderedLines = lines.map(line => {
            const hMatch = line.match(/^\s*#{1,3}\s+(.+)$/);
            if (hMatch) {
                return `<div class="ws-md-h">${hMatch[1]}</div>`;
            }
            const bMatch = line.match(/^\s*(?:•|-|\*)\s+(.+)$/);
            if (bMatch) {
                return `<div class="ws-md-li"><span class="ws-md-bullet">•</span><span>${bMatch[1]}</span></div>`;
            }
            return line;
        });
        out = renderedLines.join('\n').replace(/<\/div>\n/g, '</div>');

        // 6. Highlight @Mentions (exact known staff names first)
        const knownNames = getMentionCandidates().map(c => c.name).filter(Boolean).sort((a, b) => b.length - a.length);
        if (knownNames.length > 0) {
            const escapedNames = knownNames.map(n => escapeHtml(n).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
            const nameRegex = new RegExp(`@(${escapedNames.join('|')})(?![A-Za-z0-9_])`, 'gi');
            out = out.replace(nameRegex, '<span class="ws-mention-tag">@$1</span>');
        }

        // 7. Restore protected URL / NAS / code tokens
        out = out.replace(/\u0000TOK(\d+)\u0000/g, (_, idx) => tokens[Number(idx)] || '');
        return out;
    }

    window.updateWorkspaceStageStatus = async function (newStatus, note = '') {
        if (!wsProgramId || !wsActiveStageKey) return;
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'update_stage',
                    program_id: wsProgramId,
                    stage_key: wsActiveStageKey,
                    status: newStatus,
                    note: note
                })
            });
            const data = await res.json();
            if (data.success) {
                showToastMsg(data.message || 'Stage updated.');
                await refreshWorkspaceData(wsActiveStageKey);
                loadFreshPrograms();
            } else {
                showToastMsg(data.message || 'Could not update stage.', true);
            }
        } catch (e) {
            console.error(e);
            showToastMsg('Network error updating stage.', true);
        }
    };

    window.requestStageRevision = async function () {
        const reason = await openFreshDialog({
            icon: '🔁',
            tone: 'danger',
            title: 'Request Revision',
            subtitle: 'Stage will return to Revision Needed',
            message: 'Add feedback for the producer / anchor (optional):',
            input: true,
            inputPlaceholder: 'e.g. Please refine questions 3 & 4 or improve audio level...',
            confirmText: 'Send for Revision'
        });
        if (reason === null) return;
        updateWorkspaceStageStatus('revision', reason.trim());
    };

    function renderStageChatFeed(stageKey) {
        const feed = document.getElementById('ws-stage-chat-feed');
        if (!feed || !wsData) return;

        const msgs = (wsData.messages_by_stage && wsData.messages_by_stage[stageKey]) || [];
        if (msgs.length === 0) {
            const st = wsData.stages.find(s => s.key === stageKey);
            feed.innerHTML = `
                <div style="margin: auto; text-align: center; padding: 24px 18px; max-width: 350px; background: var(--bg-card); border-radius: 14px; border: 1px solid var(--border-color); box-shadow: 0 2px 10px rgba(0,0,0,0.06);">
                    <div style="font-size: 28px; margin-bottom: 6px;">${st ? st.icon : '💬'}</div>
                    <div style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">${escapeHtml(st ? st.label : 'Stage')}</div>
                    <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 4px; line-height: 1.45;">
                        ${escapeHtml(st?.placeholder || 'Send text, links, voice notes, or attachments directly in this chat.')}
                    </div>
                </div>
            `;
            return;
        }

        let html = '';
        let lastDateKey = '';

        msgs.forEach(m => {
            const dateKey = (m.created_at || '').substring(0, 10);
            if (dateKey && dateKey !== lastDateKey) {
                lastDateKey = dateKey;
                html += `<div class="ws-date-divider">${escapeHtml(formatDateDivider(m.created_at))}</div>`;
            }

            if (m.message_type === 'system') {
                const txt = m.message_text || '';
                let sysBg = 'rgba(59, 130, 246, 0.13)';
                let sysCol = '#1d4ed8';
                let sysIcon = '📝';
                if (/approved/i.test(txt)) { sysBg = 'rgba(16, 185, 129, 0.15)'; sysCol = '#047857'; sysIcon = '✅'; }
                else if (/revision/i.test(txt)) { sysBg = 'rgba(239, 68, 68, 0.14)'; sysCol = '#b91c1c'; sysIcon = '🔁'; }
                else if (/pending|reset/i.test(txt)) { sysBg = 'rgba(148, 163, 184, 0.2)'; sysCol = '#475569'; sysIcon = '↩️'; }

                html += `
                    <div class="ws-msg-row system">
                        <div class="ws-system-pill" style="background: ${sysBg}; color: ${sysCol};">
                            <span>${sysIcon}</span>
                            <span><strong>${escapeHtml(m.sender_name || 'System')}</strong> ${escapeHtml(txt)}</span>
                            <span style="opacity: 0.7; font-weight: 600;">${formatTimeOnly(m.created_at)}</span>
                        </div>
                    </div>
                `;
                return;
            }

            const rowClass = m.is_mine ? 'mine' : 'theirs';
            const roleTag = m.sender_designation || (m.sender_role ? m.sender_role.toUpperCase() : '');

            let mediaHtml = '';
            if (m.message_type === 'voice' && m.media_path) {
                const durPill = m.media_duration_sec ? `<span style="font-size: 10.5px; font-weight: 700; opacity: 0.75;">🎙️ ${formatDurationMMSS(m.media_duration_sec)}</span>` : `<span style="font-size: 10.5px; font-weight: 700; opacity: 0.75;">🎙️ Voice / Audio</span>`;
                mediaHtml = `
                    <div style="margin-top: 4px; display: flex; flex-direction: column; gap: 4px;">
                        ${durPill}
                        <audio controls preload="none" src="${escapeHtml(m.media_path)}" style="height: 34px; max-width: 260px; width: 100%;"></audio>
                    </div>
                `;
            } else if (m.message_type === 'file' && m.media_path) {
                const isImg = /\.(jpg|jpeg|png|webp)$/i.test(m.media_path);
                if (isImg) {
                    const safeUrl = escapeHtml(m.media_path).replace(/'/g, "\\'");
                    const safeName = escapeHtml(m.media_name || 'Image').replace(/'/g, "\\'");
                    mediaHtml = `
                        <div style="margin-top: 5px;">
                            <img src="${escapeHtml(m.media_path)}" alt="${escapeHtml(m.media_name || 'Image')}" onclick="openChatImageLightbox('${safeUrl}', '${safeName}')" style="max-width: 240px; max-height: 180px; border-radius: 8px; display: block; object-fit: cover; cursor: zoom-in;" title="Click to preview">
                        </div>
                    `;
                } else {
                    mediaHtml = `
                        <a href="${escapeHtml(m.media_path)}" target="_blank" rel="noopener" style="margin-top: 5px; display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 8px; background: rgba(0,0,0,0.06); color: inherit; text-decoration: none; font-size: 12px; font-weight: 700;">
                            📄 ${escapeHtml(m.media_name || 'Download Attachment')}
                        </a>
                    `;
                }
            }

            const activeStObj = wsData.stages.find(s => s.key === stageKey);
            const canReplyHere = Boolean(wsData.program?.can_chat && activeStObj?.status !== 'approved');

            // Quoted Reply Card inside bubble
            let quoteHtml = '';
            if (m.reply_to_id) {
                const repSnippet = getReplyPreviewSnippet({
                    reply_text: m.reply_text,
                    reply_type: m.reply_type,
                    reply_media_name: m.reply_media_name
                }) || 'Original message';
                quoteHtml = `
                    <div class="ws-quote-box" onclick="jumpToQuotedMessage(${m.reply_to_id})" title="Jump to message">
                        <div style="font-size: 10.5px; font-weight: 800; color: #059669;">${escapeHtml(m.reply_sender_name || 'Team Member')}</div>
                        <div style="opacity: 0.8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 240px;">${escapeHtml(repSnippet)}</div>
                    </div>
                `;
            }

            const textHtml = m.message_text
                ? `<div style="font-size: 13px; line-height: 1.45; white-space: pre-wrap; margin-top: 2px;">${formatChatMessageBody(m.message_text)}</div>`
                : '';

            // WhatsApp Seen / Not Seen Ticks (clickable for full Seen / Not Seen list)
            const seenStats = computeMessageSeenStats(m, stageKey);
            let tickHtml = '';
            if (seenStats.totalOthers > 0) {
                let tickIcon = '✓';
                let tickCls = '';
                let tickTitle = `Sent • Not seen yet (${seenStats.notSeenBy.length} pending)`;
                if (seenStats.seenBy.length === seenStats.totalOthers) {
                    tickIcon = '✓✓';
                    tickCls = 'ws-tick-all';
                    tickTitle = `Seen by all (${seenStats.seenBy.length}) — Click for details`;
                } else if (seenStats.seenBy.length > 0) {
                    tickIcon = '✓✓';
                    tickTitle = `Seen by ${seenStats.seenBy.length}/${seenStats.totalOthers} — Click for details`;
                }
                tickHtml = `<button type="button" class="ws-tick-btn ${tickCls}" onclick="openMessageSeenModal(${m.id})" title="${escapeHtml(tickTitle)}">${tickIcon}</button>`;
            }

            // Mobile + Desktop friendly WhatsApp corner action menu (Reply / Seen Info / Delete)
            let menuItems = '';
            if (canReplyHere) {
                menuItems += `<button type="button" onclick="startStageReply(${m.id})">↩️ Reply</button>`;
            }
            if (seenStats.totalOthers > 0) {
                menuItems += `<button type="button" onclick="openMessageSeenModal(${m.id})">👁️ Seen (${seenStats.seenBy.length}/${seenStats.totalOthers})</button>`;
            }
            if (m.can_delete) {
                menuItems += `<button type="button" class="danger" onclick="closeAllBubbleMenus(); deleteStageMessage(${m.id})">🗑️ Delete</button>`;
            }
            const bubbleMenuHtml = menuItems ? `
                <div id="ws-bmenu-${m.id}" class="ws-bubble-menu-wrap">
                    <button type="button" class="ws-bubble-menu-btn" onclick="toggleBubbleMenu(event, ${m.id})" title="Message actions">▾</button>
                    <div class="ws-bubble-dropdown" onclick="event.stopPropagation()">${menuItems}</div>
                </div>
            ` : '';

            html += `
                <div id="ws-msg-${m.id}" class="ws-msg-row ${rowClass}">
                    <div class="ws-bubble">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 2px;">
                            <div style="font-size: 11px; font-weight: 800; color: ${m.is_mine ? '#047857' : '#2563eb'};">
                                ${escapeHtml(m.sender_name || 'Team Member')}
                                ${roleTag ? `<span style="font-weight: 600; opacity: 0.65; font-size: 10px; margin-left: 4px;">• ${escapeHtml(roleTag)}</span>` : ''}
                            </div>
                            ${bubbleMenuHtml}
                        </div>
                        ${quoteHtml}
                        ${mediaHtml}
                        ${textHtml}
                        <div style="font-size: 10px; opacity: 0.72; text-align: right; margin-top: 3px; display: flex; align-items: center; justify-content: flex-end; gap: 2px;">
                            <span>${formatTimeOnly(m.created_at)}</span>
                            ${tickHtml}
                        </div>
                    </div>
                </div>
            `;
        });

        feed.innerHTML = html;
        feed.scrollTop = feed.scrollHeight;
    }

    // Send Text Message (and/or Staged File Attachment + Optional Quoted Reply)
    window.sendStageTextMessage = async function () {
        if (!wsProgramId || !wsActiveStageKey) return;
        const input = document.getElementById('ws-chat-input');
        const text = (input.value || '').trim();
        if (!text && !wsPendingFile) return;

        const btn = document.getElementById('ws-btn-send');
        btn.disabled = true;
        hideMentionPopup();

        try {
            let res;
            if (wsPendingFile) {
                const formData = new FormData();
                formData.append('action', 'send_stage_message');
                formData.append('program_id', String(wsProgramId));
                formData.append('stage_key', wsActiveStageKey);
                if (text) formData.append('message_text', text);
                if (wsReplyToMsg) formData.append('reply_to_id', String(wsReplyToMsg.id));
                formData.append('media_file', wsPendingFile);
                res = await fetch('api/digital_programs.php', { method: 'POST', body: formData });
            } else {
                res = await fetch('api/digital_programs.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'send_stage_message',
                        program_id: wsProgramId,
                        stage_key: wsActiveStageKey,
                        message_text: text,
                        reply_to_id: wsReplyToMsg ? wsReplyToMsg.id : null
                    })
                });
            }
            const data = await res.json();
            if (data.success && data.message) {
                input.value = '';
                autoGrowChatInput(input);
                cancelStageReply();
                clearPendingAttachment();
                appendMessageToLocalWorkspace(data.message);
            } else {
                showToastMsg(data.message || 'Could not send message.', true);
            }
        } catch (e) {
            console.error(e);
            showToastMsg('Network error sending message.', true);
        } finally {
            btn.disabled = false;
            input.focus();
        }
    };

    // Stage File / Image / Audio Attachment Preview Before Sending (allows optional caption)
    window.handleStageFileSelected = function (inputEl) {
        const file = inputEl.files && inputEl.files[0];
        if (!file || !wsProgramId || !wsActiveStageKey) return;

        if (file.size > 5 * 1024 * 1024) {
            showToastMsg('File is larger than 5 MB. Please upload a smaller file.', true);
            inputEl.value = '';
            return;
        }

        clearPendingAttachment();
        wsPendingFile = file;

        const strip = document.getElementById('ws-attach-strip');
        const thumb = document.getElementById('ws-attach-thumb');
        const nameEl = document.getElementById('ws-attach-name');
        const sizeEl = document.getElementById('ws-attach-size');

        const kb = file.size < 1024 * 1024
            ? `${Math.max(1, Math.round(file.size / 1024))} KB`
            : `${(file.size / (1024 * 1024)).toFixed(1)} MB`;

        if (nameEl) nameEl.textContent = file.name;
        if (sizeEl) sizeEl.textContent = `${kb} • Add optional caption and press Send`;

        if (thumb) {
            if (/^image\//i.test(file.type)) {
                wsPendingThumbUrl = URL.createObjectURL(file);
                thumb.innerHTML = `<img src="${wsPendingThumbUrl}" style="width: 100%; height: 100%; object-fit: cover;">`;
            } else if (/^audio\//i.test(file.type) || /\.(webm|ogg|mp3|m4a|wav|aac|opus)$/i.test(file.name)) {
                thumb.textContent = '🎙️';
            } else {
                thumb.textContent = '📄';
            }
        }

        if (strip) strip.style.display = 'flex';
        document.getElementById('ws-chat-input')?.focus();
    };

    // Live Browser Voice Note Recorder (Lightweight Opus .webm, 2-min max cap)
    window.startVoiceRecording = async function () {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
            alert('Live mic recording requires HTTPS or localhost in your browser.\n\nTip: You can still upload any recorded voice note/voiceover using the 📎 attach button!');
            return;
        }

        try {
            audioStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch (err) {
            alert('Microphone access was denied or unavailable. You can still attach audio files using the 📎 button.');
            return;
        }

        const mimeCandidates = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/webm', 'audio/mp4'];
        let chosenMime = '';
        for (const m of mimeCandidates) {
            if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(m)) {
                chosenMime = m;
                break;
            }
        }

        recordedChunks = [];
        recSeconds = 0;
        recCancelled = false;

        try {
            const opts = chosenMime ? { mimeType: chosenMime, audioBitsPerSecond: 32000 } : { audioBitsPerSecond: 32000 };
            mediaRecorder = new MediaRecorder(audioStream, opts);
        } catch (e) {
            mediaRecorder = new MediaRecorder(audioStream);
        }

        mediaRecorder.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) recordedChunks.push(ev.data);
        };

        mediaRecorder.onstop = async () => {
            cleanupAudioStream();
            if (recCancelled || recordedChunks.length === 0) return;

            const mimeType = mediaRecorder.mimeType || chosenMime || 'audio/webm';
            const ext = mimeType.includes('ogg') ? 'ogg' : (mimeType.includes('mp4') ? 'm4a' : 'webm');
            const blob = new Blob(recordedChunks, { type: mimeType });
            const durationToSave = Math.max(1, recSeconds);

            await uploadRecordedVoiceBlob(blob, ext, durationToSave);
        };

        mediaRecorder.start(250);
        document.getElementById('ws-composer-normal').style.display = 'none';
        document.getElementById('ws-composer-recording').style.display = 'flex';
        document.getElementById('ws-rec-timer').textContent = '00:00';

        recTimerInterval = setInterval(() => {
            recSeconds++;
            const timerEl = document.getElementById('ws-rec-timer');
            if (timerEl) timerEl.textContent = formatDurationMMSS(recSeconds);
            if (recSeconds >= MAX_VOICE_SECONDS) {
                stopAndSendVoiceRecording();
            }
        }, 1000);
    };

    function cleanupAudioStream() {
        if (recTimerInterval) {
            clearInterval(recTimerInterval);
            recTimerInterval = null;
        }
        if (audioStream) {
            audioStream.getTracks().forEach(t => t.stop());
            audioStream = null;
        }
        const compNormal = document.getElementById('ws-composer-normal');
        const compRec = document.getElementById('ws-composer-recording');
        if (compRec) compRec.style.display = 'none';
        if (compNormal && wsData && wsData.program && wsData.program.can_chat) {
            compNormal.style.display = 'flex';
        }
    }

    window.cancelVoiceRecording = function () {
        recCancelled = true;
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            mediaRecorder.stop();
        } else {
            cleanupAudioStream();
        }
    };

    window.stopAndSendVoiceRecording = function () {
        recCancelled = false;
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            mediaRecorder.stop();
        }
    };

    async function uploadRecordedVoiceBlob(blob, ext, durationSec) {
        if (!wsProgramId || !wsActiveStageKey) return;
        const formData = new FormData();
        formData.append('action', 'send_stage_message');
        formData.append('program_id', String(wsProgramId));
        formData.append('stage_key', wsActiveStageKey);
        if (wsReplyToMsg) formData.append('reply_to_id', String(wsReplyToMsg.id));
        formData.append('media_duration_sec', String(durationSec));
        formData.append('media_file', blob, `voice_note_${Date.now()}.${ext}`);

        try {
            const res = await fetch('api/digital_programs.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success && data.message) {
                cancelStageReply();
                appendMessageToLocalWorkspace(data.message);
                showToastMsg('🎙️ Voice note sent!');
            } else {
                showToastMsg(data.message || 'Failed to upload voice note.', true);
            }
        } catch (e) {
            console.error(e);
            showToastMsg('Network error uploading voice note.', true);
        }
    }

    function appendMessageToLocalWorkspace(msg) {
        if (!wsData) return;
        if (msg.id && msg.id > wsLastMessageId) wsLastMessageId = msg.id;
        if (!wsData.messages_by_stage) wsData.messages_by_stage = {};
        if (!wsData.messages_by_stage[msg.stage_key]) wsData.messages_by_stage[msg.stage_key] = [];
        if (!wsData.messages_by_stage[msg.stage_key].some(ex => ex.id === msg.id)) {
            wsData.messages_by_stage[msg.stage_key].push(msg);
            const st = wsData.stages.find(s => s.key === msg.stage_key);
            if (st && msg.message_type !== 'system') {
                st.messages_count = (st.messages_count || 0) + 1;
                if (msg.message_type === 'voice') st.voice_count = (st.voice_count || 0) + 1;
            }
        }
        renderWorkspaceSidebar();
        renderStageChatFeed(wsActiveStageKey);
        loadFreshPrograms();
    }

    window.deleteStageMessage = async function (msgId) {
        const ok = await openFreshDialog({
            icon: '🗑️',
            tone: 'danger',
            title: 'Delete Message',
            message: 'Are you sure you want to remove this message from the stage chat?',
            confirmText: 'Delete'
        });
        if (!ok) return;
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete_stage_message', message_id: msgId })
            });
            const data = await res.json();
            if (data.success) {
                await refreshWorkspaceData(wsActiveStageKey);
                loadFreshPrograms();
            } else {
                showToastMsg(data.message || 'Could not delete message.', true);
            }
        } catch (e) {
            console.error(e);
        }
    };

    function formatGapShort(ms) {
        const sec = Math.floor(ms / 1000);
        if (sec <= 0) return '—';
        if (sec < 60) return `+${sec}s`;
        const min = Math.floor(sec / 60);
        if (min < 60) return `+${min}m`;
        const hr = Math.floor(min / 60);
        const remMin = min % 60;
        if (hr < 24) return remMin > 0 ? `+${hr}h ${remMin}m` : `+${hr}h`;
        const d = Math.floor(hr / 24);
        const remHr = hr % 24;
        return remHr > 0 ? `+${d}d ${remHr}h` : `+${d}d`;
    }

    window.jumpToStageFromTimeline = function (stageKey) {
        wsActiveStageKey = stageKey;
        wsActiveView = 'stages';
        wsBriefExpanded = false;
        renderWorkspaceSidebar();
        renderActiveStagePane();
        setWorkspaceMobilePane('chat');
        applyWorkspaceViewMode();
    };

    // Executive Winding S-Curve Process Diagram Timeline (13 Stages in 3 Clean Snake Rows)
    function renderWorkspaceTimeline() {
        const container = document.getElementById('ws-view-timeline');
        if (!container || !wsData) return;

        const prog = wsData.program || {};
        const stages = wsData.stages || [];

        const parseTs = (dt) => {
            if (!dt) return null;
            const t = new Date(dt.replace(' ', 'T')).getTime();
            return isNaN(t) ? null : t;
        };

        const createdTs = parseTs(prog.created_at);
        const latestTs = stages.reduce((max, s) => {
            const t = parseTs(s.approved_at || s.completed_at || s.updated_at);
            return (t && (!max || t > max)) ? t : max;
        }, createdTs);

        const totalElapsed = (createdTs && latestTs && latestTs > createdTs)
            ? formatGapShort(latestTs - createdTs).replace(/^\+/, '')
            : 'Just started';

        // Compute elapsed gap from previous completed milestone in stage order
        let prevTs = createdTs;
        const enriched = stages.map((st, idx) => {
            const ts = parseTs(st.approved_at || st.completed_at || (st.status === 'revision' ? st.updated_at : null));
            let gap = '';
            if (ts && prevTs) {
                const g = formatGapShort(ts - prevTs);
                gap = g !== '—' ? g : '';
                if (ts > prevTs) prevTs = ts;
            } else if (ts) {
                prevTs = ts;
            }
            return { ...st, stepNo: idx + 1, _ts: ts, _gap: gap };
        });

        const statusStyle = {
            approved: { ring: '#10b981', border: '#10b981', chipBg: 'rgba(16,185,129,0.14)', chipCol: '#059669', label: 'Approved', core: '✓' },
            done:     { ring: '#3b82f6', border: '#3b82f6', chipBg: 'rgba(59,130,246,0.14)', chipCol: '#2563eb', label: 'Done', core: '✓' },
            revision: { ring: '#ef4444', border: '#ef4444', chipBg: 'rgba(239,68,68,0.14)', chipCol: '#dc2626', label: 'Revision', core: '!' },
            pending:  { ring: '#cbd5e1', border: 'var(--border-color)', chipBg: 'rgba(148,163,184,0.14)', chipCol: 'var(--text-muted)', label: 'Pending', core: '' }
        };

        // 3 Snake Rows (5 cols each so nodes align vertically):
        // Row 1 (L->R): steps 1..5
        // Row 2 (R->L): steps 6..10 (displayed visually right-to-left: 10, 9, 8, 7, 6)
        // Row 3 (L->R): steps 11..13
        const row1 = enriched.slice(0, 5);
        const row2Logical = enriched.slice(5, 10); // 6,7,8,9,10
        const row2Display = [...row2Logical].reverse(); // visual cols 1..5 -> 10,9,8,7,6
        const row3 = enriched.slice(10, 13);

        const renderNode = (st, opts = {}) => {
            const sty = statusStyle[st.status] || statusStyle.pending;
            const isDoneOrApp = (st.status === 'done' || st.status === 'approved');
            const dateTop = st.approved_at
                ? formatDateTimeShort(st.approved_at)
                : (st.completed_at ? formatDateTimeShort(st.completed_at)
                    : (st.status === 'revision' && st.updated_at ? formatDateTimeShort(st.updated_at) : `Step ${st.stepNo}`));

            const actorName = st.approved_by_name || st.completed_by_name || (st.status === 'revision' ? 'HOD Feedback' : 'Not started');
            const shortDate = dateTop.replace(/, /g, ' • ');

            const leftLine = opts.hasLeft
                ? `<span class="snake-line-left ${opts.leftActive ? 'snake-line-done' : ''}"></span>`
                : '';
            const rightLine = opts.hasRight
                ? `<span class="snake-line-right ${opts.rightActive ? 'snake-line-done' : ''}"></span>`
                : '';
            const arrowCls = opts.arrowDir === 'right' ? 'snake-arrow-r' : (opts.arrowDir === 'left' ? 'snake-arrow-l' : '');

            return `
                <div class="snake-node" onclick="jumpToStageFromTimeline('${st.key}')" title="Click to open ${escapeHtml(st.label)} stage">
                    <div class="snake-node-date ${st.status === 'pending' ? 'muted' : ''}">${escapeHtml(shortDate)}</div>
                    <div class="snake-node-track ${arrowCls}">
                        ${leftLine}
                        ${rightLine}
                        <div class="snake-ring" style="background: ${sty.ring};">
                            <span class="snake-ring-core" style="background: ${st.status === 'pending' ? '#64748b' : '#0f172a'};">${sty.core || st.stepNo}</span>
                        </div>
                    </div>
                    <div class="snake-stem" style="background: ${sty.ring};"></div>
                    <div class="snake-card" style="border-color: ${sty.border};">
                        <div class="snake-card-title">${st.icon || ''} ${escapeHtml(st.short || st.label)}</div>
                        <div class="snake-card-sub">${escapeHtml(actorName)}</div>
                        <div style="display: flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap;">
                            <span class="snake-status-chip" style="background: ${sty.chipBg}; color: ${sty.chipCol};">${sty.label}</span>
                            ${st._gap ? `<span class="snake-status-chip" style="background: rgba(15,23,42,0.06); color: var(--text-muted);">${escapeHtml(st._gap)}</span>` : ''}
                        </div>
                    </div>
                </div>
            `;
        };

        const isCompleted = (s) => s && (s.status === 'done' || s.status === 'approved');

        // Row 1 HTML (L -> R)
        const r1Html = row1.map((st, i) => renderNode(st, {
            hasLeft: i > 0,
            leftActive: i > 0 && isCompleted(row1[i - 1]) && isCompleted(st),
            hasRight: true, // last node connects to right U-turn arc
            rightActive: isCompleted(st),
            arrowDir: i < row1.length - 1 ? 'right' : ''
        })).join('');

        // Right U-Turn SVG connecting Row 1 Col 5 -> Row 2 Col 5
        const turnRightActive = isCompleted(row1[row1.length - 1]) && isCompleted(row2Logical[0]);
        const turnRightColor = turnRightActive ? '#10b981' : '#94a3b8';
        const turnRightSvg = `
            <svg class="snake-turn-right" viewBox="0 0 36 160" preserveAspectRatio="none">
                <path d="M 0 2 C 34 2, 34 158, 4 158" fill="none" stroke="${turnRightColor}" stroke-width="2" />
                <polygon points="0,158 8,153 8,163" fill="${turnRightColor}" />
            </svg>
        `;

        // Row 2 HTML (Visual Left..Right is Steps 10, 9, 8, 7, 6 — flow goes Right -> Left!)
        const r2Html = row2Display.map((st, visIdx) => {
            const nextInFlow = visIdx > 0 ? row2Display[visIdx - 1] : null; // visually to the left
            const prevInFlow = visIdx < row2Display.length - 1 ? row2Display[visIdx + 1] : row1[row1.length - 1];
            return renderNode(st, {
                hasLeft: true, // col 0 connects to left U-turn arc
                leftActive: isCompleted(st) && (nextInFlow ? isCompleted(nextInFlow) : isCompleted(row3[0])),
                hasRight: true, // col 4 connects to right U-turn arc
                rightActive: isCompleted(prevInFlow) && isCompleted(st),
                arrowDir: visIdx > 0 ? 'left' : ''
            });
        }).join('');

        // Left U-Turn SVG connecting Row 2 Col 1 (step 10) -> Row 3 Col 1 (step 11)
        const turnLeftActive = isCompleted(row2Logical[row2Logical.length - 1]) && isCompleted(row3[0]);
        const turnLeftColor = turnLeftActive ? '#10b981' : '#94a3b8';
        const turnLeftSvg = `
            <svg class="snake-turn-left" viewBox="0 0 36 160" preserveAspectRatio="none">
                <path d="M 36 2 C 2 2, 2 158, 32 158" fill="none" stroke="${turnLeftColor}" stroke-width="2" />
                <polygon points="36,158 28,153 28,163" fill="${turnLeftColor}" />
            </svg>
        `;

        // Row 3 HTML (L -> R, steps 11, 12, 13)
        const r3Html = row3.map((st, i) => renderNode(st, {
            hasLeft: true, // col 0 receives from left U-turn arc
            leftActive: i === 0 ? turnLeftActive : (isCompleted(row3[i - 1]) && isCompleted(st)),
            hasRight: i < row3.length - 1,
            rightActive: i < row3.length - 1 && isCompleted(st) && isCompleted(row3[i + 1]),
            arrowDir: i < row3.length - 1 ? 'right' : ''
        })).join('');

        container.innerHTML = `
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; padding: 9px 14px; border-radius: 10px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); font-size: 12px;">
                <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                    <span>🎬 Scheduled: <strong>${formatDateTimeShort(prog.created_at) || '—'}</strong>${prog.assigned_by_name ? ` by <strong>${escapeHtml(prog.assigned_by_name)}</strong>` : ''}</span>
                    <span>✅ Approved: <strong>${prog.stages_approved_count || 0}/${prog.stages_total || 13}</strong></span>
                </div>
                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; font-size: 11px;">
                    <span><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#10b981;margin-right:4px;"></span>Approved</span>
                    <span><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#3b82f6;margin-right:4px;"></span>Done</span>
                    <span><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#ef4444;margin-right:4px;"></span>Revision</span>
                    <span><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#cbd5e1;margin-right:4px;"></span>Pending</span>
                    <span style="font-weight: 800; color: #059669;">⏱️ ${escapeHtml(totalElapsed)}</span>
                </div>
            </div>
            <div class="snake-tl-board">
                <div class="snake-tl-row">
                    ${r1Html}
                    ${turnRightSvg}
                </div>
                <div class="snake-tl-row snake-tl-row-rtl">
                    ${r2Html}
                    ${turnLeftSvg}
                </div>
                <div class="snake-tl-row">
                    ${r3Html}
                </div>
            </div>
        `;
    }

    // =========================================================================
    // 7. DIGITAL STATUS, LOCKING, CLIPS/REELS POPOVER & ADD/EDIT PROGRAM MODAL
    // =========================================================================
    window.handleStatusChange = async function (progId, newStatus) {
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_status', id: progId, status: newStatus })
            });
            const data = await res.json();
            if (data.success) {
                showToastMsg(data.message);
                await loadCalendarMonthData();
                await loadFreshPrograms();
            } else {
                alert(data.message || 'Failed to update status.');
                await loadFreshPrograms();
            }
        } catch (e) {
            console.error(e);
        }
    };

    window.toggleProgramLock = async function (progId, lockVal, fromWorkspace = false) {
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'toggle_lock', id: progId, is_locked: lockVal })
            });
            const data = await res.json();
            if (data.success) {
                showToastMsg(data.message);
                await loadFreshPrograms();
                if (fromWorkspace && wsProgramId === progId) await refreshWorkspaceData(wsActiveStageKey);
            } else {
                alert(data.message || 'Failed to change lock.');
            }
        } catch (e) {
            console.error(e);
        }
    };

    window.deleteProgram = async function (progId, fromWorkspace = false) {
        const prog = allPrograms.find(p => p.id === progId);
        const ok = await openFreshDialog({
            icon: '🗑️',
            tone: 'danger',
            title: 'Delete Program Episode',
            subtitle: prog ? `${prog.program_name} (${prog.episode_no})` : '',
            message: 'This will permanently delete the episode, all 13 stage records, chat messages, voice notes, and digital links.',
            confirmText: 'Delete Episode'
        });
        if (!ok) return;
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete_program', id: progId })
            });
            const data = await res.json();
            if (data.success) {
                if (fromWorkspace) closeProgramWorkspace();
                showToastMsg('Program deleted.');
                await loadCalendarMonthData();
                await loadFreshPrograms();
            } else {
                alert(data.message || 'Failed to delete program.');
            }
        } catch (e) {
            console.error(e);
        }
    };

    // Clips & Reels Links Popover
    window.openLinksPopover = function (progId, type) {
        const prog = allPrograms.find(p => p.id === progId);
        if (!prog) return;
        activePopoverProgId = progId;
        activePopoverType = type;

        document.getElementById('popover-icon').textContent = type === 'reel' ? '📱' : '✂️';
        document.getElementById('popover-title').textContent = `${type === 'reel' ? 'Reels' : 'Clips'} — ${prog.program_name}`;
        document.getElementById('popover-subtitle').textContent = `${prog.episode_no} • ${formatFriendlyDate(prog.program_date)}`;

        const links = type === 'reel' ? (prog.reels || []) : (prog.clips || []);
        renderPopoverLinksList(links, prog.can_work);

        document.getElementById('popover-add-section').style.display = prog.can_work ? 'block' : 'none';
        document.getElementById('popover-locked-notice').style.display = (!prog.can_work && prog.is_locked) ? 'block' : 'none';
        document.getElementById('popover-link-url').value = '';
        document.getElementById('popover-link-title').value = '';

        const modal = document.getElementById('fresh-prog-links-popover');
        if (modal) { modal.classList.add('active'); modal.style.display = 'flex'; }
        document.body.classList.add('modal-open');
    };

    function renderPopoverLinksList(links, canWork) {
        const listEl = document.getElementById('popover-links-list');
        document.getElementById('popover-links-count').textContent = links.length;
        if (!links.length) {
            listEl.innerHTML = `<div style="text-align: center; padding: 18px; color: var(--text-muted); font-size: 12px;">No links added yet.</div>`;
            return;
        }
        listEl.innerHTML = links.map((lk, idx) => `
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-card-elevated);">
                <div style="min-width: 0; flex: 1;">
                    <a href="${escapeHtml(lk.url)}" target="_blank" rel="noopener" style="font-size: 12.5px; font-weight: 700; color: #2563eb; text-decoration: none; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        ${idx + 1}. ${escapeHtml(lk.title || lk.url)}
                    </a>
                    <div style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;">By ${escapeHtml(lk.added_by_name || 'Staff')}</div>
                </div>
                ${canWork ? `<button type="button" onclick="deletePopoverLink(${lk.id})" style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 13px;" title="Remove">🗑️</button>` : ''}
            </div>
        `).join('');
    }

    window.closeLinksPopover = function () {
        const modal = document.getElementById('fresh-prog-links-popover');
        if (modal) { modal.classList.remove('active'); modal.style.display = 'none'; }
        document.body.classList.remove('modal-open');
    };

    window.submitNewLink = async function () {
        const url = document.getElementById('popover-link-url').value.trim();
        const title = document.getElementById('popover-link-title').value.trim();
        if (!url) { alert('Please paste a valid URL.'); return; }

        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'add_link',
                    program_id: activePopoverProgId,
                    link_type: activePopoverType,
                    url: url,
                    title: title
                })
            });
            const data = await res.json();
            if (data.success) {
                document.getElementById('popover-link-url').value = '';
                document.getElementById('popover-link-title').value = '';
                await loadFreshPrograms();
                const updatedProg = allPrograms.find(p => p.id === activePopoverProgId);
                if (updatedProg) {
                    const links = activePopoverType === 'reel' ? (updatedProg.reels || []) : (updatedProg.clips || []);
                    renderPopoverLinksList(links, updatedProg.can_work);
                }
            } else {
                alert(data.message || 'Failed to add link.');
            }
        } catch (e) {
            console.error(e);
        }
    };

    window.deletePopoverLink = async function (linkId) {
        const ok = await openFreshDialog({
            icon: '🗑️',
            tone: 'danger',
            title: 'Remove Link',
            message: 'Remove this saved clip/reel link from the episode?',
            confirmText: 'Remove'
        });
        if (!ok) return;
        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete_link', link_id: linkId })
            });
            const data = await res.json();
            if (data.success) {
                await loadFreshPrograms();
                const updatedProg = allPrograms.find(p => p.id === activePopoverProgId);
                if (updatedProg) {
                    const links = activePopoverType === 'reel' ? (updatedProg.reels || []) : (updatedProg.clips || []);
                    renderPopoverLinksList(links, updatedProg.can_work);
                }
            } else {
                alert(data.message || 'Failed to delete link.');
            }
        } catch (e) {
            console.error(e);
        }
    };

    // Add / Edit Program Modal
    function formatAirTime12h(hhmm) {
        if (!hhmm) return '';
        const m = String(hhmm).trim().match(/^(\d{1,2}):(\d{2})/);
        if (!m) return String(hhmm);
        let h = parseInt(m[1], 10);
        const min = m[2];
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return `${h}:${min} ${ampm}`;
    }

    function buildAirDateTimeLocal(dateStr, airTimeStr) {
        const d = (dateStr && /^\d{4}-\d{2}-\d{2}/.test(String(dateStr)))
            ? String(dateStr).substring(0, 10)
            : getTodayDateStr();
        if (airTimeStr && /^\d{2}:\d{2}/.test(String(airTimeStr))) {
            return `${d}T${String(airTimeStr).substring(0, 5)}`;
        }
        const now = new Date();
        const hh = String(now.getHours()).padStart(2, '0');
        const mm = String(now.getMinutes()).padStart(2, '0');
        return `${d}T${hh}:${mm}`;
    }

    window.openAssignProgramModal = function (progId = null) {
        const titleEl = document.getElementById('modal-assign-title');
        const idEl = document.getElementById('assign-prog-id');
        const dateEl = document.getElementById('assign-prog-date');
        const nameEl = document.getElementById('assign-prog-name');
        const epEl = document.getElementById('assign-prog-episode');
        const regionEl = document.getElementById('assign-prog-region');
        const formatEl = document.getElementById('assign-prog-format');
        const anchorEl = document.getElementById('assign-prog-anchor');
        const producerEl = document.getElementById('assign-prog-producer');
        const sourceEl = document.getElementById('assign-prog-source');
        const notesEl = document.getElementById('assign-prog-notes');
        const recEl = document.getElementById('assign-prog-recurring');

        if (progId) {
            const prog = allPrograms.find(p => p.id === progId);
            if (!prog) return;
            titleEl.textContent = 'Edit Fresh Program';
            idEl.value = prog.id;
            dateEl.value = buildAirDateTimeLocal(prog.program_date, prog.air_time);
            setProgramPickerValue(prog.program_name || '');
            epEl.value = prog.episode_no || '';
            if (regionEl) regionEl.value = prog.region || 'LHR';
            if (formatEl) formatEl.value = prog.format_type || 'Studio';
            setStaffPickerValue('anchor', prog.anchor_id, prog.anchor_name || '');
            setStaffPickerValue('producer', prog.producer_id, prog.producer_name || '');
            setStaffPickerValue('cameraman', prog.cameraman_id, prog.cameraman_name || '');
            sourceEl.value = prog.source_url || '';
            notesEl.value = prog.notes || '';
            if (recEl) recEl.checked = parseInt(prog.is_recurring ?? 1, 10) === 1;
            populateModalEditors(allEditors, (prog.editors || []).map(e => parseInt(e.id, 10)));
        } else {
            titleEl.textContent = 'Add Fresh Program';
            idEl.value = '';
            dateEl.value = buildAirDateTimeLocal(selectedDate || getTodayDateStr(), '');
            setProgramPickerValue('');
            epEl.value = '';
            if (regionEl) regionEl.value = 'LHR';
            if (formatEl) formatEl.value = 'Studio';
            setStaffPickerValue('anchor', null);
            setStaffPickerValue('producer', null);
            setStaffPickerValue('cameraman', null);
            sourceEl.value = '';
            notesEl.value = '';
            if (recEl) recEl.checked = true;
            populateModalEditors(allEditors, []);
        }

        const modal = document.getElementById('modal-assign-fresh-program');
        if (modal) { modal.classList.add('active'); modal.style.display = 'flex'; }
        document.body.classList.add('modal-open');
    };

    window.closeAssignProgramModal = function () {
        const modal = document.getElementById('modal-assign-fresh-program');
        if (modal) { modal.classList.remove('active'); modal.style.display = 'none'; }
        document.body.classList.remove('modal-open');
    };

    window.handleSaveProgram = async function (e) {
        e.preventDefault();

        const id = document.getElementById('assign-prog-id').value;
        const rawProgDateTime = document.getElementById('assign-prog-date').value || '';
        const [progDatePart, airTimePart] = rawProgDateTime.includes('T')
            ? rawProgDateTime.split('T')
            : [rawProgDateTime, ''];
        const progDate = progDatePart || getTodayDateStr();
        const airTime = airTimePart ? airTimePart.substring(0, 5) : '';
        const progName = document.getElementById('assign-prog-name').value.trim();
        const episodeNo = document.getElementById('assign-prog-episode').value.trim();
        const region = document.getElementById('assign-prog-region')?.value || 'LHR';
        const formatType = document.getElementById('assign-prog-format')?.value || 'Studio';
        const anchorId = document.getElementById('assign-prog-anchor')?.value || '';
        const producerId = document.getElementById('assign-prog-producer')?.value || '';
        const cameramanId = document.getElementById('assign-prog-cameraman')?.value || '';
        const sourceUrl = document.getElementById('assign-prog-source').value.trim();
        const notes = document.getElementById('assign-prog-notes').value.trim();
        const isRecurring = document.getElementById('assign-prog-recurring')?.checked ? 1 : 0;

        const checkedEditors = Array.from(document.querySelectorAll('input[name="assign_editors[]"]:checked'))
            .map(cb => parseInt(cb.value, 10));

        const submitBtn = document.getElementById('btn-save-assign');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Saving...';

        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'save_program',
                    id: id ? parseInt(id, 10) : 0,
                    program_date: progDate,
                    air_time: airTime,
                    program_name: progName,
                    episode_no: episodeNo,
                    region: region,
                    format_type: formatType,
                    anchor_id: anchorId ? parseInt(anchorId, 10) : null,
                    producer_id: producerId ? parseInt(producerId, 10) : null,
                    cameraman_id: cameramanId ? parseInt(cameramanId, 10) : null,
                    source_url: sourceUrl,
                    notes: notes,
                    is_recurring: isRecurring,
                    editor_ids: checkedEditors
                })
            });
            const data = await res.json();
            if (data.success) {
                closeAssignProgramModal();
                showToastMsg(data.message || 'Program saved!');
                await loadCalendarMonthData();
                await loadFreshPrograms();
            } else {
                alert(data.message || 'Failed to save program.');
            }
        } catch (e) {
            console.error('Save program error:', e);
            alert('Network error saving program.');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Save Program';
        }
    };

    window.triggerWeekRollover = async function () {
        let range = null;
        if (selectedWeek) {
            range = getWeekDateRange(currentMonth, selectedWeek);
        } else if (selectedDate) {
            const d = new Date(selectedDate + 'T00:00:00');
            const w = Math.floor((d.getDate() - 1) / 7) + 1;
            range = getWeekDateRange(selectedDate.substring(0, 7), w);
        } else {
            range = getWeekDateRange(currentMonth, getCurrentWeekNum());
        }

        if (!range) return;
        const nextStart = new Date(range.startDate + 'T00:00:00');
        nextStart.setDate(nextStart.getDate() + 7);
        const nextEnd = new Date(range.endDate + 'T00:00:00');
        nextEnd.setDate(nextEnd.getDate() + 7);
        const fmt = (d) => d.toLocaleDateString('en-US', { day: 'numeric', month: 'short' });

        const ok = await openFreshDialog({
            icon: '🔁',
            tone: 'info',
            title: 'Auto-Advance Weekly Schedule',
            subtitle: 'Roll over standing programs to next week',
            message: 'Recurring programs in the selected week will be copied to next week with Episode # incremented by 1 (preserving Region, Format, Anchor, Producer & Editors).',
            highlightHtml: `
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <div>
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: var(--text-muted);">From Week</div>
                        <div style="font-weight: 800; margin-top: 2px;">${formatShortDate(range.startDate)} – ${formatShortDate(range.endDate)}</div>
                    </div>
                    <div style="font-size: 16px; color: #0284c7; font-weight: 800;">→</div>
                    <div style="text-align: right;">
                        <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: var(--text-muted);">To Next Week (+7 Days)</div>
                        <div style="font-weight: 800; color: #059669; margin-top: 2px;">${fmt(nextStart)} – ${fmt(nextEnd)}</div>
                    </div>
                </div>
            `,
            confirmText: 'Advance Week'
        });
        if (!ok) return;

        try {
            const res = await fetch('api/digital_programs.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'rollover_week', date_from: range.startDate, date_to: range.endDate })
            });
            const data = await res.json();
            if (data.success) {
                showToastMsg(data.message);
                await loadCalendarMonthData();
                await loadFreshPrograms();
            } else {
                alert(data.message || 'Failed to roll over schedule.');
            }
        } catch (e) {
            console.error(e);
        }
    };

    window.debounceSearch = function () {
        if (searchTimeout) clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            searchQuery = document.getElementById('filter-search')?.value.trim() || '';
            loadFreshPrograms();
        }, 280);
    };

    window.showProgramInstructions = function (progId) {
        const prog = allPrograms.find(p => p.id === progId);
        if (!prog) return;
        document.getElementById('instr-modal-title').textContent = prog.program_name;
        document.getElementById('instr-modal-subtitle').textContent = `${prog.episode_no} • ${formatFriendlyDate(prog.program_date)}`;
        document.getElementById('instr-modal-body').textContent = prog.notes || 'No instructions.';
        const modal = document.getElementById('modal-program-instructions');
        if (modal) { modal.classList.add('active'); modal.style.display = 'flex'; }
        document.body.classList.add('modal-open');
    };

    window.closeInstructionsModal = function () {
        const modal = document.getElementById('modal-program-instructions');
        if (modal) { modal.classList.remove('active'); modal.style.display = 'none'; }
        document.body.classList.remove('modal-open');
    };

    window.openChatImageLightbox = function (src, caption) {
        const modal = document.getElementById('modal-chat-image-lightbox');
        const img = document.getElementById('lightbox-img-el');
        const cap = document.getElementById('lightbox-img-caption');
        const dl = document.getElementById('lightbox-img-download');
        if (!modal || !img) return;
        img.src = src;
        if (cap) cap.textContent = caption || 'Image Preview';
        if (dl) { dl.href = src; dl.setAttribute('download', caption || 'image'); }
        modal.classList.add('active');
        modal.style.display = 'flex';
    };

    window.closeChatImageLightbox = function () {
        const modal = document.getElementById('modal-chat-image-lightbox');
        if (modal) { modal.classList.remove('active'); modal.style.display = 'none'; }
    };

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const lb = document.getElementById('modal-chat-image-lightbox');
            if (lb && lb.style.display === 'flex') closeChatImageLightbox();
            const seenModal = document.getElementById('modal-msg-seen-info');
            if (seenModal && seenModal.style.display === 'flex') closeMessageSeenModal();
        }
    });

    // Close modals, bubble menus & searchable pickers on backdrop/outside click
    document.addEventListener('mousedown', (e) => {
        if (!e.target.closest('.ws-bubble-menu-wrap')) {
            closeAllBubbleMenus();
        }
        if (!e.target.closest('#ws-mention-popup') && e.target.id !== 'ws-chat-input') {
            hideMentionPopup();
        }
        if (!e.target.closest('#ws-info-wrap')) {
            document.getElementById('ws-info-wrap')?.classList.remove('open');
        }
        if (!e.target.closest('#ws-mob-more-wrap')) {
            document.getElementById('ws-mob-more-wrap')?.classList.remove('open');
        }
        if (!e.target.closest('#program-picker-wrap')) {
            const m = document.getElementById('assign-prog-name-menu');
            if (m) m.style.display = 'none';
        }
        if (!e.target.closest('#anchor-picker-wrap')) {
            const m = document.getElementById('assign-prog-anchor-menu');
            if (m) m.style.display = 'none';
        }
        if (!e.target.closest('#producer-picker-wrap')) {
            const m = document.getElementById('assign-prog-producer-menu');
            if (m) m.style.display = 'none';
        }
        if (!e.target.closest('#cameraman-picker-wrap')) {
            const m = document.getElementById('assign-prog-cameraman-menu');
            if (m) m.style.display = 'none';
        }
        if (e.target === document.getElementById('modal-fresh-dialog')) resolveFreshDialog(null);
        if (e.target === document.getElementById('modal-assign-fresh-program')) closeAssignProgramModal();
        if (e.target === document.getElementById('fresh-prog-links-popover')) closeLinksPopover();
        if (e.target === document.getElementById('modal-program-instructions')) closeInstructionsModal();
        if (e.target === document.getElementById('modal-program-workspace')) closeProgramWorkspace();
    });
})();
