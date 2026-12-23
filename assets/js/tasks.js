/**
 * Task Assigner & Tracker: Dedicated Task Command Center & Employee Portal
 */

const TaskState = {
    currentView: 'team', // 'team' or 'list'
    currentScope: 'my_dept', // 'my_dept', 'assigned_by_me', 'all'
    currentPersonId: null,
    searchQuery: '',
    assignableEmployees: []
};

function switchTaskScope(scope) {
    TaskState.currentScope = scope;
    const btnMyTeam = document.getElementById('btn-task-scope-my-team');
    const btnOthers = document.getElementById('btn-task-scope-others');

    const buttons = [
        { el: btnMyTeam, id: 'my_dept' },
        { el: btnOthers, id: 'others' }
    ];

    buttons.forEach(b => {
        if (!b.el) return;
        if (b.id === scope) {
            b.el.className = 'btn btn-sm btn-primary';
            b.el.style.border = 'none';
        } else {
            b.el.className = 'btn btn-sm btn-outline';
            b.el.style.border = 'none';
        }
    });

    loadAssignedTasks();
}

function formatTaskDateTime(dateStr) {
    if (!dateStr) return null;
    try {
        const d = new Date(dateStr.replace(/-/g, '/'));
        if (isNaN(d.getTime())) return dateStr;
        
        const day = String(d.getDate()).padStart(2, '0');
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const month = months[d.getMonth()];
        const year = d.getFullYear();
        
        let hours = d.getHours();
        const minutes = String(d.getMinutes()).padStart(2, '0');
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12;
        const strHours = String(hours).padStart(2, '0');

        return `${day}-${month}-${year} ${strHours}:${minutes} ${ampm}`;
    } catch (e) {
        return dateStr;
    }
}

// Compact short date/time for concise table columns
function formatTaskDateTimeShort(dateStr) {
    if (!dateStr) return null;
    try {
        const d = new Date(dateStr.replace(/-/g, '/'));
        if (isNaN(d.getTime())) return { date: dateStr, time: '', full: dateStr };
        
        const day = String(d.getDate()).padStart(2, '0');
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const month = months[d.getMonth()];
        const year = d.getFullYear();
        
        let hours = d.getHours();
        const minutes = String(d.getMinutes()).padStart(2, '0');
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12;
        const strHours = String(hours).padStart(2, '0');

        return {
            date: `${day} ${month} ${year}`,
            time: `${strHours}:${minutes} ${ampm}`,
            full: `${day} ${month} ${year}, ${strHours}:${minutes} ${ampm}`
        };
    } catch (e) {
        return { date: dateStr, time: '', full: dateStr };
    }
}

// Clean and strip quotes from copied Windows paths (e.g. "C:\xampp\htdocs\Worksheet")
function sanitizePathString(str) {
    if (!str) return '';
    return String(str).replace(/^["']+|["']+$/g, '').trim();
}

// Smart Path / Link Renderer for Task Lists, Tables & Modals
function renderPathLinkHtml(rawLink, isCompact = false) {
    if (!rawLink) return '';
    const cleanLink = sanitizePathString(rawLink);
    if (!cleanLink) return '';

    const isWebUrl = cleanLink.startsWith('http://') || cleanLink.startsWith('https://');

    if (isWebUrl) {
        let hostLabel = 'Open Link';
        try {
            const u = new URL(cleanLink);
            hostLabel = u.hostname.replace(/^www\./, '');
            if (hostLabel.length > 26) hostLabel = hostLabel.slice(0, 24) + '…';
        } catch (e) {}
        return `
            <div style="display: inline-flex; align-items: center; gap: 4px; max-width: 100%; background: rgba(37, 99, 235, 0.07); border: 1px solid rgba(37, 99, 235, 0.22); border-radius: 6px; padding: 2px 4px 2px 8px;">
                <a href="${escapeHtml(cleanLink)}" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation();" style="font-size: 11.5px; display: inline-flex; align-items: center; gap: 4px; color: #2563eb; text-decoration: none; font-weight: 700; white-space: nowrap;" title="${escapeHtml(cleanLink)}">
                    🔗 <span>${escapeHtml(hostLabel)}</span> <span style="font-size: 10px; opacity: 0.7;">↗</span>
                </a>
                <button type="button" data-path="${escapeHtml(cleanLink)}" onclick="event.stopPropagation(); handleCopyButtonClick(this)" style="background: var(--bg-card); border: 1px solid rgba(37, 99, 235, 0.25); color: #2563eb; padding: 1px 6px; font-size: 10.5px; border-radius: 4px; font-weight: 700; cursor: pointer;" title="Copy link">📋</button>
            </div>
        `;
    } else {
        // Windows Local Path or Shared Network Drive (show compact readable tail + full path on hover)
        const fileUrl = 'file:///' + cleanLink.replace(/\\/g, '/');
        const parts = cleanLink.split(/[\\/]+/).filter(Boolean);
        const displayPath = parts.length > 3
            ? `${parts[0]}\\…\\${parts.slice(-2).join('\\')}`
            : cleanLink;
        return `
            <div style="display: inline-flex; align-items: center; gap: 6px; background: rgba(16, 185, 129, 0.07); border: 1px solid rgba(16, 185, 129, 0.26); border-radius: 6px; padding: 2px 4px 2px 8px; max-width: 100%;">
                <a href="${escapeHtml(fileUrl)}" target="_blank" data-path="${escapeHtml(cleanLink)}" onclick="handleLocalPathClick(event, this)" style="font-size: 11.5px; font-weight: 600; color: #047857; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: ${isCompact ? '170px' : '310px'}; cursor: pointer;" title="${escapeHtml(cleanLink)}">
                    📁 <span style="font-family: 'JetBrains Mono', monospace; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(displayPath)}</span>
                </a>
                <button type="button" data-path="${escapeHtml(cleanLink)}" style="background: var(--bg-card); border: 1px solid rgba(16, 185, 129, 0.35); color: #059669; padding: 1px 7px; font-size: 10.5px; border-radius: 4px; font-weight: 700; cursor: pointer; flex-shrink: 0; display: inline-flex; align-items: center; gap: 3px;" onclick="event.stopPropagation(); handleCopyButtonClick(this)" title="Copy full path: ${escapeHtml(cleanLink)}">
                    📋 <span>Copy</span>
                </button>
            </div>
        `;
    }
}

function handleCopyButtonClick(btn) {
    const raw = btn.getAttribute('data-path') || '';
    copyPathToClipboard(raw);
}

function handleLocalPathClick(e, linkEl) {
    const raw = linkEl.getAttribute('data-path') || '';
    copyPathToClipboard(raw);
}

function copyPathToClipboard(path) {
    const clean = sanitizePathString(path);
    if (!clean) return;

    let successful = false;

    // Fallback method via textarea (works 100% reliably in all browsers/localhost/HTTP/HTTPS)
    try {
        const textarea = document.createElement('textarea');
        textarea.value = clean;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        textarea.style.left = '-9999px';
        textarea.style.top = '-9999px';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        successful = document.execCommand('copy');
        document.body.removeChild(textarea);
    } catch (err) {
        successful = false;
    }

    if (successful) {
        showToast(`📋 Copied: ${clean}`, "success");
        return;
    }

    // Modern Clipboard API if available
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(clean).then(() => {
            showToast(`📋 Copied: ${clean}`, "success");
        }).catch(() => {
            if (typeof showPromptDialog === 'function') {
                showPromptDialog({
                    title: "Copy File / Directory Path",
                    message: "Select and copy the file path below (Ctrl+C):",
                    defaultValue: clean,
                    confirmText: "Close"
                });
            }
        });
    } else {
        if (typeof showPromptDialog === 'function') {
            showPromptDialog({
                title: "Copy File / Directory Path",
                message: "Select and copy the file path below (Ctrl+C):",
                defaultValue: clean,
                confirmText: "Close"
            });
        }
    }
}

function openOrCopyLocalPath(path, e) {
    const clean = sanitizePathString(path);
    copyPathToClipboard(clean);
}

function populateTaskDepartmentFilter() {
    const sel = document.getElementById('task-filter-dept');
    if (!sel) return;
    const depts = (typeof AppState !== 'undefined' && Array.isArray(AppState.departments)) ? AppState.departments : [];
    if (depts.length === 0) return;
    const curVal = sel.value;
    let html = '<option value="">🏢 All Departments</option>';
    depts.forEach(d => {
        const isSub = d.parent_id && parseInt(d.parent_id, 10) > 0;
        html += `<option value="${d.id}">${isSub ? '  ↳ ' : ''}${escapeHtml(d.name)}</option>`;
    });
    sel.innerHTML = html;
    if (curVal && Array.from(sel.options).some(o => o.value === curVal)) {
        sel.value = curVal;
    }
}
window.populateTaskDepartmentFilter = populateTaskDepartmentFilter;

async function loadAssignedTasks() {
    populateTaskDepartmentFilter();
    const listContainer = document.getElementById('employee-task-list');
    const adminTbody = document.getElementById('admin-tasks-tbody');
    const countBadge = document.getElementById('pending-task-badge');

    const statusFilter = document.getElementById('task-filter-status')?.value || '';
    const empFilter = document.getElementById('task-filter-emp')?.value || '';
    const deptFilter = document.getElementById('task-filter-dept')?.value || '';
    const dateFrom = document.getElementById('task-filter-from')?.value || '';
    const dateTo = document.getElementById('task-filter-to')?.value || '';
    const scopeVal = TaskState.currentScope || 'my_dept';

    // Synchronize active KPI card highlight
    highlightActiveTaskCard(statusFilter);

    let url = `api/tasks.php?action=get_tasks&scope=${encodeURIComponent(scopeVal)}`;
    if (statusFilter) url += `&status=${encodeURIComponent(statusFilter)}`;
    if (empFilter) url += `&employee_id=${encodeURIComponent(empFilter)}`;
    if (deptFilter) url += `&department_id=${encodeURIComponent(deptFilter)}`;
    if (dateFrom && dateTo) {
        url += `&date_from=${encodeURIComponent(dateFrom)}&date_to=${encodeURIComponent(dateTo)}`;
    } else if (dateFrom) {
        url += `&date_from=${encodeURIComponent(dateFrom)}`;
    } else if (dateTo) {
        url += `&date_to=${encodeURIComponent(dateTo)}`;
    }

    try {
        const res = await fetch(url);
        const data = await res.json();

        if (!data.success) return;

        const tasks = data.tasks || [];
        AppState.tasks = tasks;
        const pendingTasks = tasks.filter(t => t.status !== 'completed');

        const countBadges = [
            document.getElementById('pending-task-badge'),
            document.getElementById('pending-task-badge-nr'),
            document.getElementById('pending-task-badge-pg')
        ].filter(Boolean);
        countBadges.forEach(b => {
            b.textContent = pendingTasks.length;
            b.style.display = pendingTasks.length > 0 ? 'inline-block' : 'none';
        });

        // Render KPI counters on Task Assigner page using persistent API stats
        renderTaskMetrics(tasks, data.stats);

        // Render Employee Sidebar View on Worksheet tab
        if (listContainer) {
            listContainer.innerHTML = '';
            if (tasks.length === 0) {
                listContainer.innerHTML = '<div style="color: var(--text-dim); font-size: 13px; text-align: center; padding: 20px 0;">No tasks assigned to you currently.</div>';
            } else {
                tasks.forEach(t => {
                    listContainer.appendChild(createTaskCard(t));
                });
            }
        }

        // Render Dedicated Admin / Employee Task Table on Task Assigner tab
        if (adminTbody) {
            renderAdminTaskList(tasks);
        }

        // Render Team Members Task Dashboard (Grouped View)
        const teamTbody = document.getElementById('team-tasks-tbody');
        if (teamTbody) {
            renderTeamTaskDashboard(tasks);
        }

        // Auto-switch view for standard employees vs HOD/Admin:
        // Regular employees directly see their task list; HODs/Admins default to team dashboard
        const canAssign = AppState.currentUser && (
            AppState.currentUser.role === 'admin' || 
            AppState.currentUser.role === 'super_admin' || 
            AppState.currentUser.role === 'hod' || 
            hasPermission('can_assign_tasks') || 
            hasPermission('can_edit_tasks')
        );

        const viewTeam = document.getElementById('tasks-team-view');
        const viewList = document.getElementById('tasks-list-view');
        const thPerson = document.getElementById('th-task-person');
        const searchInput = document.getElementById('task-search-input');

        if (!canAssign) {
            TaskState.currentView = 'list';
            if (viewTeam) viewTeam.style.display = 'none';
            if (viewList) viewList.style.display = 'block';

            if (thPerson) thPerson.textContent = 'Assigned By';
            if (searchInput && searchInput.placeholder.includes('person')) {
                searchInput.placeholder = '🔍 Search task title, link, assigner...';
            }
        } else {
            if (thPerson) thPerson.textContent = 'Assigned To';
            if (TaskState.currentView === 'list') {
                if (viewTeam) viewTeam.style.display = 'none';
                if (viewList) viewList.style.display = 'block';
            } else {
                if (viewTeam) viewTeam.style.display = 'block';
                if (viewList) viewList.style.display = 'none';
            }
        }

        // Real-time refresh of person tasks modal if currently open
        if (TaskState.currentPersonId && document.getElementById('person-tasks-modal')?.classList.contains('active')) {
            refreshPersonTasksModal(TaskState.currentPersonId);
        }

    } catch (err) {
        console.error("Error loading tasks:", err);
    }
}

function renderTaskMetrics(tasks, stats = null) {
    const totalEl = document.getElementById('task-metric-total');
    const pendingEl = document.getElementById('task-metric-pending');
    const progressEl = document.getElementById('task-metric-progress');
    const completedEl = document.getElementById('task-metric-completed');

    if (!totalEl) return;

    let total, pending, progress, completed;
    if (stats && stats.total !== undefined) {
        total = stats.total || 0;
        pending = stats.pending || 0;
        progress = stats.in_progress || 0;
        completed = stats.completed || 0;
    } else {
        total = tasks.length;
        pending = tasks.filter(t => t.status === 'pending').length;
        progress = tasks.filter(t => t.status === 'in_progress').length;
        completed = tasks.filter(t => t.status === 'completed').length;
    }

    totalEl.textContent = total;
    if (pendingEl) pendingEl.textContent = pending;
    if (progressEl) progressEl.textContent = progress;
    if (completedEl) completedEl.textContent = completed;

    const dashTasks = document.getElementById('dash-stat-tasks');
    if (dashTasks) {
        dashTasks.textContent = `${pending + progress} Active`;
    }
}

// 🎯 Interactive KPI Card Clicking & Filter Synchronization
function filterTasksByCard(statusVal) {
    const statusSelect = document.getElementById('task-filter-status');
    if (!statusSelect) return;

    if (statusVal === 'all') {
        statusSelect.value = '';
    } else {
        // Toggle if already selected, or set to target
        if (statusSelect.value === statusVal) {
            statusSelect.value = '';
        } else {
            statusSelect.value = statusVal;
        }
    }

    highlightActiveTaskCard(statusSelect.value);
    loadAssignedTasks();
}

function handleTaskStatusDropdownChange() {
    const statusVal = document.getElementById('task-filter-status')?.value || '';
    highlightActiveTaskCard(statusVal);
    loadAssignedTasks();
}

function highlightActiveTaskCard(statusVal) {
    const allCards = document.querySelectorAll('.task-kpi-card');
    allCards.forEach(c => c.classList.remove('active-card'));

    let activeCardId = null;
    if (!statusVal || statusVal === 'all') {
        activeCardId = 'card-task-total';
    } else if (statusVal === 'pending') {
        activeCardId = 'card-task-pending';
    } else if (statusVal === 'in_progress') {
        activeCardId = 'card-task-progress';
    } else if (statusVal === 'completed') {
        activeCardId = 'card-task-completed';
    }

    if (activeCardId) {
        const el = document.getElementById(activeCardId);
        if (el) el.classList.add('active-card');
    }
}

function resetTaskFilters() {
    const searchInput = document.getElementById('task-search-input');
    if (searchInput) searchInput.value = '';
    TaskState.searchQuery = '';

    const fromEl = document.getElementById('task-filter-from');
    if (fromEl) fromEl.value = '';
    const toEl = document.getElementById('task-filter-to');
    if (toEl) toEl.value = '';

    const deptSelect = document.getElementById('task-filter-dept');
    if (deptSelect) deptSelect.value = '';

    const statusSelect = document.getElementById('task-filter-status');
    if (statusSelect) statusSelect.value = '';

    const empSelect = document.getElementById('task-filter-emp');
    if (empSelect) empSelect.value = '';
    const empLabel = document.getElementById('task-emp-dropdown-selected-name');
    if (empLabel) empLabel.textContent = 'All Employees';

    highlightActiveTaskCard('all');
    loadAssignedTasks();
}

function createTaskCard(task) {
    const card = document.createElement('div');
    card.className = `task-item-card status-${task.status}`;

    const isCompleted = task.status === 'completed';
    const assignedFormatted = formatTaskDateTime(task.created_at);
    const completedFormatted = formatTaskDateTime(task.completed_at);

    card.innerHTML = `
        <div class="task-header" style="justify-content: flex-end;">
            <select class="input-control" style="font-size: 11px; padding: 2px 6px; font-weight: 600;" onchange="updateTaskStatus(${task.id}, this.value)">
                <option value="pending" ${task.status === 'pending' ? 'selected' : ''}>⏳ Pending</option>
                <option value="in_progress" ${task.status === 'in_progress' ? 'selected' : ''}>⚡ In Progress</option>
                <option value="completed" ${task.status === 'completed' ? 'selected' : ''}>✅ Completed</option>
            </select>
        </div>
        <div class="task-title" style="${isCompleted ? 'text-decoration: line-through; opacity: 0.7;' : ''}">${escapeHtml(task.title)}</div>
        ${task.description ? `<div class="task-desc">${escapeHtml(task.description)}</div>` : ''}
        ${task.link ? `<div style="margin-top: 6px;">${renderPathLinkHtml(task.link, false)}</div>` : ''}
        
        <div style="font-size: 11.5px; color: var(--text-dim); margin-top: 6px; display: flex; flex-direction: column; gap: 3px;">
            ${assignedFormatted ? `<div>🕒 <strong style="color: var(--text-muted);">Assigned:</strong> ${escapeHtml(assignedFormatted)}</div>` : ''}
            ${isCompleted && completedFormatted ? `<div style="color: #10b981;">✅ <strong>Completed:</strong> ${escapeHtml(completedFormatted)}</div>` : ''}
        </div>

        <div class="task-footer-bar" style="margin-top: 10px; justify-content: flex-end;">
            <button type="button" class="btn-convert-task" onclick="convertTaskToSheetEntry(${task.id})">
                + Add to Sheet
            </button>
        </div>
    `;

    return card;
}

async function updateTaskStatus(taskId, newStatus) {
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_status',
                task_id: taskId,
                status: newStatus
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            await loadAssignedTasks();
            const vtm = document.getElementById('view-task-modal');
            if (vtm && vtm.classList.contains('active')) {
                openViewTaskModal(taskId);
            }
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Failed to update status", "error");
    }
}

// 1-Click Convert Task into Daily Worksheet Row
function convertTaskToSheetEntry(taskOrId) {
    let task = taskOrId;
    if (typeof taskOrId === 'number' || typeof taskOrId === 'string') {
        task = (AppState.tasks || []).find(t => t.id == taskOrId);
    }
    if (!task) return;

    if (AppState.isLocked && AppState.currentUser && AppState.currentUser.role !== 'admin') {
        showToast("Cannot add entries because today's sheet is locked.", "error");
        return;
    }

    const cleanLink = sanitizePathString(task.link);

    if (typeof addTableRow === 'function') {
        addTableRow({
            time_slot: '',
            content_type: '',
            department: '',
            link: cleanLink,
            title: task.title
        }, true);
        showToast(`Added "${task.title}" to your daily worksheet!`, 'success');
    } else {
        showToast("Daily worksheet table not initialized.", "error");
    }
}

// Helper: Format Date object to YYYY-MM-DD
function formatDateToYMD(d) {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Date Stepper Adjusters for Assign Modal
function adjustAssignDueDate(deltaDays) {
    const input = document.getElementById('assign-task-due-date');
    if (!input) return;
    const current = input.value ? new Date(input.value + 'T00:00:00') : new Date();
    current.setDate(current.getDate() + deltaDays);
    input.value = formatDateToYMD(current);
}

function setAssignDueDateToday() {
    const input = document.getElementById('assign-task-due-date');
    if (input) input.value = formatDateToYMD(new Date());
}

// Date Stepper Adjusters for Edit Modal
function adjustEditDueDate(deltaDays) {
    const input = document.getElementById('edit-task-due-date');
    if (!input) return;
    const current = input.value ? new Date(input.value + 'T00:00:00') : new Date();
    current.setDate(current.getDate() + deltaDays);
    input.value = formatDateToYMD(current);
}

function setEditDueDateToday() {
    const input = document.getElementById('edit-task-due-date');
    if (input) input.value = formatDateToYMD(new Date());
}

async function getAssignableEmployees() {
    if (TaskState.assignableEmployees && TaskState.assignableEmployees.length > 0) {
        return TaskState.assignableEmployees;
    }
    try {
        const res = await fetch('api/tasks.php?action=get_assignable_employees');
        const data = await res.json();
        if (data.success && Array.isArray(data.employees)) {
            TaskState.assignableEmployees = data.employees;
            return TaskState.assignableEmployees;
        }
    } catch (e) {
        console.error("Error loading assignable employees:", e);
    }
    return AppState.employees || [];
}

// Searchable Employee Dropdown for Assign Task Modal
function renderAssignTaskEmpDropdownList(employees) {
    const list = document.getElementById('assign-task-emp-dropdown-list');
    if (!list) return;

    const empSource = employees || TaskState.assignableEmployees || AppState.employees || [];
    list.innerHTML = '';
    if (!empSource || empSource.length === 0) {
        list.innerHTML = '<div style="padding: 10px; text-align: center; color: var(--text-muted); font-size: 12px;">No employee found</div>';
        return;
    }

    const currentVal = document.getElementById('assign-task-emp-select')?.value;

    empSource.forEach(emp => {
        const isSelected = currentVal == emp.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectAssignTaskEmpFromDropdown(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:26px;height:26px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 26px; height: 26px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const codeVal = emp.emp_code || emp.employee_code || '';
        const empCodeBadge = codeVal 
            ? `<span style="display: inline-block; background: rgba(59, 130, 246, 0.12); color: var(--primary); font-family: monospace; font-size: 10.5px; padding: 1px 5px; border-radius: 4px; font-weight: 700; margin-left: 6px;">${escapeHtml(codeVal)}</span>` 
            : '';

        const deptName = emp.department_name || emp.team_name || 'General';
        const deptBadge = `<span style="display: inline-block; background: rgba(59, 130, 246, 0.1); color: var(--primary); font-size: 10px; padding: 1px 6px; border-radius: 4px; font-weight: 700; margin-left: 6px; text-transform: uppercase;">🏢 ${escapeHtml(deptName)}</span>`;

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.2; display: flex; align-items: center; flex-wrap: wrap;">
                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(emp.name)}</span>
                    ${empCodeBadge}
                    ${deptBadge}
                </div>
                <div style="font-size: 11px; color: var(--text-muted); font-weight: normal; margin-top: 2px;">${escapeHtml(emp.designation || 'Staff')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 12px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterAssignTaskEmpDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const source = (TaskState.assignableEmployees && TaskState.assignableEmployees.length > 0)
        ? TaskState.assignableEmployees 
        : (AppState.employees || []);

    if (!q) {
        renderAssignTaskEmpDropdownList(source);
        return;
    }
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const filtered = source.filter(emp => {
        const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(emp.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return (emp.name && emp.name.toLowerCase().includes(q)) || 
            code.includes(q) || autoCode.includes(q) ||
            (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ)) ||
            (emp.designation && emp.designation.toLowerCase().includes(q)) ||
            (emp.department_name && emp.department_name.toLowerCase().includes(q)) ||
            (emp.email && emp.email.toLowerCase().includes(q)) ||
            (emp.phone && emp.phone.includes(q));
    });
    renderAssignTaskEmpDropdownList(filtered);
}

function toggleAssignTaskEmpDropdown() {
    const menu = document.getElementById('assign-task-emp-dropdown-menu');
    const input = document.getElementById('assign-task-emp-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        getAssignableEmployees().then(employees => {
            renderAssignTaskEmpDropdownList(employees);
            if (input) {
                input.value = '';
                setTimeout(() => input.focus(), 60);
            }
        });
    }
}

function selectAssignTaskEmpFromDropdown(empId) {
    const menu = document.getElementById('assign-task-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const hiddenInput = document.getElementById('assign-task-emp-select');
    if (hiddenInput) hiddenInput.value = empId;

    const source = (TaskState.assignableEmployees && TaskState.assignableEmployees.length > 0) 
        ? TaskState.assignableEmployees 
        : (AppState.employees || []);
    const emp = source.find(e => e.id == empId);
    const labelSpan = document.getElementById('assign-task-emp-selected-name');
    const avatarBox = document.getElementById('assign-task-emp-avatar');

    if (labelSpan && emp) {
        labelSpan.textContent = emp.name + (emp.department_name ? ` (${emp.department_name})` : '');
    }

    if (avatarBox && emp) {
        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        if (emp.avatar) {
            avatarBox.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`;
        } else {
            avatarBox.innerHTML = `<span>${escapeHtml(initial)}</span>`;
        }
    }

    renderAssignTaskEmpDropdownList(source);
}

// Searchable Employee Dropdown for Edit Task Modal
function renderEditTaskEmpDropdownList(employees) {
    const list = document.getElementById('edit-task-emp-dropdown-list');
    if (!list) return;

    list.innerHTML = '';
    if (!employees || employees.length === 0) {
        list.innerHTML = '<div style="padding: 10px; text-align: center; color: var(--text-muted); font-size: 12px;">No employee found</div>';
        return;
    }

    const currentVal = document.getElementById('edit-task-emp-select')?.value;

    employees.forEach(emp => {
        const isSelected = currentVal == emp.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectEditTaskEmpFromDropdown(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:26px;height:26px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 26px; height: 26px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.2;">${escapeHtml(emp.name)}</div>
                <div style="font-size: 11px; color: var(--text-muted); font-weight: normal;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.team_name || emp.department_name || 'Team')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 12px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterEditTaskEmpDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    if (!q) {
        renderEditTaskEmpDropdownList(AppState.employees);
        return;
    }
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const filtered = (AppState.employees || []).filter(emp => {
        const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(emp.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return emp.name.toLowerCase().includes(q) || 
            code.includes(q) || autoCode.includes(q) ||
            (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ)) ||
            (emp.email && emp.email.toLowerCase().includes(q)) ||
            (emp.team_name && emp.team_name.toLowerCase().includes(q)) ||
            (emp.department_name && emp.department_name.toLowerCase().includes(q));
    });
    renderEditTaskEmpDropdownList(filtered);
}

function toggleEditTaskEmpDropdown() {
    const menu = document.getElementById('edit-task-emp-dropdown-menu');
    const input = document.getElementById('edit-task-emp-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            filterEditTaskEmpDropdown('');
            setTimeout(() => input.focus(), 60);
        }
    }
}

function selectEditTaskEmpFromDropdown(empId) {
    const menu = document.getElementById('edit-task-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const hiddenInput = document.getElementById('edit-task-emp-select');
    if (hiddenInput) hiddenInput.value = empId;

    const emp = (AppState.employees || []).find(e => e.id == empId);
    const labelSpan = document.getElementById('edit-task-emp-selected-name');
    const avatarBox = document.getElementById('edit-task-emp-avatar');

    if (labelSpan && emp) {
        labelSpan.textContent = emp.name + (emp.is_shared_resource ? ` [Shared from ${emp.department_name || 'Other'}]` : '');
    }

    if (avatarBox && emp) {
        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        if (emp.avatar) {
            avatarBox.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`;
        } else {
            avatarBox.innerHTML = `<span>${escapeHtml(initial)}</span>`;
        }
    }

    renderEditTaskEmpDropdownList(AppState.employees);
}

function formatDateToDateTimeLocal(dateObj) {
    const d = dateObj instanceof Date ? dateObj : new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function toDateTimeLocalValue(rawStr, fallbackStr) {
    const src = (rawStr && /^\d{4}-\d{2}-\d{2}/.test(String(rawStr)))
        ? String(rawStr)
        : (fallbackStr ? String(fallbackStr) : '');
    if (!src) return formatDateToDateTimeLocal(new Date());
    const clean = src.trim().replace(' ', 'T');
    if (clean.length >= 16) return clean.substring(0, 16);
    if (clean.length === 10) return clean + 'T10:00';
    return formatDateToDateTimeLocal(new Date());
}

function setAssignTaskStartDate(offsetDays = 0) {
    const input = document.getElementById('assign-task-start-date');
    if (!input) return;
    const d = new Date();
    const delta = parseInt(offsetDays, 10) || 0;
    if (delta !== 0) {
        d.setDate(d.getDate() + delta);
        d.setHours(10, 0, 0, 0);
    }
    input.value = formatDateToDateTimeLocal(d);
}

// Admin Task Creation Modal & Actions
async function openAssignTaskModal(preSelectedEmpId = null) {
    const employees = await getAssignableEmployees();
    // Default to pre-selected employee or the currently inspected admin employee or the first available employee
    const defaultEmpId = preSelectedEmpId || AppState.adminSelectedEmpId || (employees && employees[0] ? employees[0].id : '');
    
    const hiddenInput = document.getElementById('assign-task-emp-select');
    if (hiddenInput) hiddenInput.value = defaultEmpId;

    const titleInput = document.getElementById('assign-task-title');
    if (titleInput) titleInput.value = '';

    const descInput = document.getElementById('assign-task-desc');
    if (descInput) descInput.value = '';

    const linkInput = document.getElementById('assign-task-link');
    if (linkInput) linkInput.value = '';

    const startInput = document.getElementById('assign-task-start-date');
    if (startInput) startInput.value = formatDateToDateTimeLocal(new Date());

    const dateInput = document.getElementById('assign-task-due-date');
    if (dateInput) dateInput.value = formatDateToYMD(new Date());

    if (defaultEmpId) {
        selectAssignTaskEmpFromDropdown(defaultEmpId);
    } else {
        const labelSpan = document.getElementById('assign-task-emp-selected-name');
        if (labelSpan) labelSpan.textContent = '-- Select Employee --';
        const avatarBox = document.getElementById('assign-task-emp-avatar');
        if (avatarBox) avatarBox.innerHTML = '👤';
    }

    renderAssignTaskEmpDropdownList(employees);
    clearTaskImageScan();
    openModal('assign-task-modal');
    setTimeout(() => titleInput?.focus(), 60);
}

async function handleCreateTaskSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('assign-task-emp-select')?.value;
    const title = document.getElementById('assign-task-title')?.value;
    const desc = document.getElementById('assign-task-desc')?.value;
    const rawLink = document.getElementById('assign-task-link')?.value || '';
    const cleanLink = sanitizePathString(rawLink);
    const startDate = document.getElementById('assign-task-start-date')?.value || formatDateToDateTimeLocal(new Date());
    const sendWa = 1;

    if (!empId || !title) {
        showToast("Please select an employee and enter a task title.", "error");
        return;
    }

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create_task',
                assigned_to: empId,
                title: title,
                description: desc,
                link: cleanLink,
                start_date: startDate,
                send_whatsapp: sendWa
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            closeModal('assign-task-modal');
            document.getElementById('assign-task-form')?.reset();
            clearTaskImageScan();
            await loadAssignedTasks();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Failed to assign task.", "error");
    }
}

// Admin Task Edit Modal & Action
function openEditTaskModal(taskId) {
    if (!hasPermission('can_edit_tasks')) {
        showToast("You do not have permission to edit tasks.", "error");
        return;
    }

    const task = (AppState.tasks || []).find(t => t.id == taskId);
    if (!task) {
        showToast("Task not found", "error");
        return;
    }

    // Pre-select employee in searchable dropdown
    selectEditTaskEmpFromDropdown(task.assigned_to);

    // Pre-fill inputs
    document.getElementById('edit-task-id').value = task.id;
    document.getElementById('edit-task-title').value = task.title || '';
    document.getElementById('edit-task-desc').value = task.description || '';
    document.getElementById('edit-task-link').value = sanitizePathString(task.link);
    document.getElementById('edit-task-status').value = task.status || 'pending';
    const editStartEl = document.getElementById('edit-task-start-date');
    if (editStartEl) {
        editStartEl.value = toDateTimeLocalValue(task.start_date, task.created_at);
    }

    // Set Timestamps Display
    const createdAtFormatted = formatTaskDateTime(task.created_at);
    const completedAtFormatted = formatTaskDateTime(task.completed_at);

    const createdEl = document.getElementById('edit-task-created-at-display');
    if (createdEl) {
        createdEl.textContent = createdAtFormatted || '—';
    }

    const completedEl = document.getElementById('edit-task-completed-at-display');
    if (completedEl) {
        if (task.status === 'completed' && completedAtFormatted) {
            completedEl.textContent = completedAtFormatted;
            completedEl.style.color = '#10b981';
        } else {
            completedEl.textContent = '— Not Completed (Pending)';
            completedEl.style.color = 'var(--text-dim)';
        }
    }

    renderEditTaskEmpDropdownList(AppState.employees);
    openModal('edit-task-modal');
}

async function handleEditTaskSubmit(e) {
    if (e) e.preventDefault();

    if (!hasPermission('can_edit_tasks')) {
        showToast("You do not have permission to edit tasks.", "error");
        return;
    }

    const taskId = document.getElementById('edit-task-id')?.value;
    const empId = document.getElementById('edit-task-emp-select')?.value;
    const title = document.getElementById('edit-task-title')?.value;
    const desc = document.getElementById('edit-task-desc')?.value;
    const rawLink = document.getElementById('edit-task-link')?.value || '';
    const cleanLink = sanitizePathString(rawLink);
    const status = document.getElementById('edit-task-status')?.value || 'pending';
    const startDate = document.getElementById('edit-task-start-date')?.value || '';

    if (!taskId || !empId || !title) {
        showToast("Please select an employee and enter a task title.", "error");
        return;
    }

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_task',
                task_id: taskId,
                assigned_to: empId,
                title: title,
                description: desc,
                link: cleanLink,
                start_date: startDate,
                status: status
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            closeModal('edit-task-modal');
            await loadAssignedTasks();
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast("Failed to update task.", "error");
    }
}

// View Full Task Details Modal
function openViewTaskModal(taskId) {
    const task = (AppState.tasks || []).find(t => t.id == taskId);
    if (!task) return;

    const titleEl = document.getElementById('view-task-title');
    const empEl = document.getElementById('view-task-emp-name');
    const statusBadgeEl = document.getElementById('view-task-status-badge');
    const waWrapEl = document.getElementById('view-task-wa-wrap');
    const descEl = document.getElementById('view-task-desc');
    const linkEl = document.getElementById('view-task-link');
    const linkSectionEl = document.getElementById('view-task-link-section');
    const startEl = document.getElementById('view-task-start-date');
    const createdEl = document.getElementById('view-task-created-at');
    const completedEl = document.getElementById('view-task-completed-at');
    const editBtn = document.getElementById('view-task-edit-btn');
    const deleteBtn = document.getElementById('view-task-delete-btn');

    if (titleEl) titleEl.textContent = task.title || '—';
    const empSub = [task.employee_designation || 'Staff', task.employee_dept_name || ''].filter(Boolean).join(' · ');
    if (empEl) empEl.innerHTML = `${escapeHtml(task.employee_name || 'Unassigned')}<div style="font-size: 11px; font-weight: 500; color: var(--text-muted); margin-top: 1px;">${escapeHtml(empSub)}</div>`;

    const statusBadges = {
        'pending': '<span class="status-badge pending" style="display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; background: rgba(234, 179, 8, 0.15); color: #ca8a04; border: 1px solid rgba(234, 179, 8, 0.35); padding: 4px 9px; border-radius: 99px; font-weight: 700; font-size: 11.5px;">⏳ Pending</span>',
        'in_progress': '<span class="status-badge progress" style="display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; background: rgba(59, 130, 246, 0.15); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.35); padding: 4px 9px; border-radius: 99px; font-weight: 700; font-size: 11.5px;">⚡ In Progress</span>',
        'completed': '<span class="status-badge completed" style="display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; background: rgba(16, 185, 129, 0.15); color: #059669; border: 1px solid rgba(16, 185, 129, 0.35); padding: 4px 9px; border-radius: 99px; font-weight: 700; font-size: 11.5px;">✅ Completed</span>'
    };
    if (statusBadgeEl) statusBadgeEl.innerHTML = statusBadges[task.status] || escapeHtml(task.status);

    const canAssignTask = hasPermission('can_assign_tasks') || (AppState.currentUser && ['admin', 'super_admin', 'hod'].includes(AppState.currentUser.role));
    if (waWrapEl) {
        if (canAssignTask) {
            waWrapEl.innerHTML = (task.whatsapp_sent == 1)
                ? `<button type="button" onclick="resendTaskWhatsApp(${task.id})" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; background: rgba(16, 185, 129, 0.12); border-color: rgba(16, 185, 129, 0.35); color: #059669; border-radius: 8px; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px;" title="${escapeHtml(task.whatsapp_status || 'Sent via WhatsApp — click to resend')}">💬 WA Sent</button>`
                : `<button type="button" onclick="resendTaskWhatsApp(${task.id})" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-color: rgba(16, 185, 129, 0.45); color: #059669; border-radius: 8px; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px;" title="Send WhatsApp notification now">💬 Send WA</button>`;
        } else {
            waWrapEl.innerHTML = '';
        }
    }

    if (descEl) descEl.textContent = task.description ? task.description : 'No description provided.';
    if (linkEl) {
        if (task.link) {
            linkEl.innerHTML = renderPathLinkHtml(task.link, false);
            if (linkSectionEl) linkSectionEl.style.display = 'block';
        } else {
            linkEl.innerHTML = '<span style="color: var(--text-dim); font-size: 12px;">No path or link attached</span>';
            if (linkSectionEl) linkSectionEl.style.display = 'none';
        }
    }

    const shortStart = formatTaskDateTimeShort(task.start_date || task.created_at);
    const shortCreated = formatTaskDateTimeShort(task.created_at);
    const shortCompleted = formatTaskDateTimeShort(task.completed_at);

    if (startEl) startEl.textContent = shortStart ? shortStart.full : '—';
    if (createdEl) createdEl.textContent = shortCreated ? shortCreated.full : '—';
    if (completedEl) {
        if (task.status === 'completed' && shortCompleted) {
            completedEl.textContent = shortCompleted.full;
            completedEl.style.color = '#10b981';
        } else {
            completedEl.textContent = 'Not yet';
            completedEl.style.color = 'var(--text-dim)';
        }
    }

    const canEditTask = hasPermission('can_edit_tasks');
    if (editBtn) {
        if (canEditTask) {
            editBtn.style.display = 'inline-flex';
            editBtn.onclick = () => {
                closeModal('view-task-modal');
                openEditTaskModal(task.id);
            };
        } else {
            editBtn.style.display = 'none';
        }
    }
    if (deleteBtn) {
        if (canEditTask) {
            deleteBtn.style.display = 'inline-flex';
            deleteBtn.onclick = async () => {
                closeModal('view-task-modal');
                await deleteTask(task.id);
            };
        } else {
            deleteBtn.style.display = 'none';
        }
    }

    openModal('view-task-modal');
}

function toggleMobileTaskDateFilters() {
    const wrap = document.getElementById('tasks-filter-dates-wrap');
    if (wrap) wrap.classList.toggle('open');
}
window.toggleMobileTaskDateFilters = toggleMobileTaskDateFilters;

function updateTaskDatesBtnIndicator() {
    const btn = document.getElementById('btn-mobile-task-dates');
    const fromVal = document.getElementById('task-filter-from')?.value || '';
    const toVal = document.getElementById('task-filter-to')?.value || '';
    if (btn) btn.classList.toggle('has-dates', Boolean(fromVal || toVal));
}
window.updateTaskDatesBtnIndicator = updateTaskDatesBtnIndicator;

function switchTasksView(view) {
    TaskState.currentView = view;
    const btnTeam = document.getElementById('btn-tasks-view-team');
    const btnList = document.getElementById('btn-tasks-view-list');
    const viewTeam = document.getElementById('tasks-team-view');
    const viewList = document.getElementById('tasks-list-view');

    if (view === 'team') {
        if (btnTeam) {
            btnTeam.className = 'btn btn-sm btn-primary';
            btnTeam.style.border = 'none';
        }
        if (btnList) {
            btnList.className = 'btn btn-sm btn-outline';
            btnList.style.border = 'none';
        }
        if (viewTeam) viewTeam.style.display = 'block';
        if (viewList) viewList.style.display = 'none';
        renderTeamTaskDashboard(AppState.tasks || []);
    } else {
        if (btnList) {
            btnList.className = 'btn btn-sm btn-primary';
            btnList.style.border = 'none';
        }
        if (btnTeam) {
            btnTeam.className = 'btn btn-sm btn-outline';
            btnTeam.style.border = 'none';
        }
        if (viewList) viewList.style.display = 'block';
        if (viewTeam) viewTeam.style.display = 'none';
        renderAdminTaskList(AppState.tasks || []);
    }
}

function handleTaskSearchInput(query) {
    TaskState.searchQuery = (query || '').trim().toLowerCase();
    if (TaskState.currentView === 'team') {
        renderTeamTaskDashboard(AppState.tasks || []);
    } else {
        renderAdminTaskList(AppState.tasks || []);
    }
}

function renderTeamTaskDashboard(tasks) {
    const tbody = document.getElementById('team-tasks-tbody');
    if (!tbody) return;

    tbody.innerHTML = '';

    // Merge relevant employees based on active scope
    const empMap = new Map();
    if (TaskState.currentScope === 'my_dept') {
        (AppState.employees || []).forEach(e => {
            // My Team strictly includes direct departmental staff (not external shared resources)
            if (!e.is_shared_resource) {
                empMap.set(String(e.id), { ...e });
            }
        });
    }

    (tasks || []).forEach(t => {
        if (t.assigned_to && !empMap.has(String(t.assigned_to))) {
            const foundEmp = (AppState.employees || []).find(e => String(e.id) === String(t.assigned_to));
            empMap.set(String(t.assigned_to), {
                id: t.assigned_to,
                name: t.employee_name || 'Staff Member',
                designation: t.employee_designation || (foundEmp ? foundEmp.designation : 'Staff'),
                employment_type: (foundEmp ? foundEmp.employment_type : 'full_time'),
                emp_code: t.employee_code || (foundEmp ? foundEmp.emp_code : ''),
                department_name: t.employee_dept_name || t.department_name || 'General',
                avatar: foundEmp ? foundEmp.avatar : null,
                is_shared_resource: false
            });
        }
    });

    let empList = Array.from(empMap.values());
    const statusFilter = document.getElementById('task-filter-status')?.value || '';
    const q = TaskState.searchQuery;

    // Calculate task counts & latest task timestamp per employee
    empList = empList.map(emp => {
        const empTasks = (tasks || []).filter(t => t.assigned_to == emp.id);
        const pending = empTasks.filter(t => t.status === 'pending').length;
        const progress = empTasks.filter(t => t.status === 'in_progress').length;
        const completed = empTasks.filter(t => t.status === 'completed').length;
        let latestTaskTs = 0;
        let latestTaskId = 0;
        empTasks.forEach(t => {
            const ts = t.created_at ? new Date(String(t.created_at).replace(' ', 'T')).getTime() : 0;
            const tid = parseInt(t.id || 0, 10);
            if (!isNaN(ts) && ts > latestTaskTs) latestTaskTs = ts;
            if (tid > latestTaskId) latestTaskId = tid;
        });
        return {
            ...emp,
            tasks: empTasks,
            totalCount: empTasks.length,
            pendingCount: pending,
            progressCount: progress,
            completedCount: completed,
            activeCount: pending + progress,
            latestTaskTs,
            latestTaskId
        };
    });

    // Only show team members who currently have assigned tasks (exclude members with 0 tasks)
    empList = empList.filter(e => e.totalCount > 0);

    // Filter by status if set
    if (statusFilter === 'pending') {
        empList = empList.filter(e => e.pendingCount > 0);
    } else if (statusFilter === 'in_progress') {
        empList = empList.filter(e => e.progressCount > 0);
    } else if (statusFilter === 'completed') {
        empList = empList.filter(e => e.completedCount > 0);
    }

    // Filter by search query
    if (q) {
        empList = empList.filter(e => {
            const code = (e.emp_code || '').toLowerCase();
            const hasTaskMatch = (e.tasks || []).some(t => (t.title && t.title.toLowerCase().includes(q)) || (t.description && t.description.toLowerCase().includes(q)));
            return (e.name && e.name.toLowerCase().includes(q)) ||
                   code.includes(q) ||
                   (e.designation && e.designation.toLowerCase().includes(q)) ||
                   (e.department_name && e.department_name.toLowerCase().includes(q)) ||
                   (e.is_shared_resource && 'shared'.includes(q)) ||
                   hasTaskMatch;
        });
    }

    // Sort: Latest assigned task first (newest top -> oldest bottom)
    empList.sort((a, b) => {
        if (b.latestTaskTs !== a.latestTaskTs) return b.latestTaskTs - a.latestTaskTs;
        if (b.latestTaskId !== a.latestTaskId) return b.latestTaskId - a.latestTaskId;
        return (a.name || '').localeCompare(b.name || '');
    });

    const mobTeam = document.getElementById('tasks-team-mobile-cards');
    if (mobTeam) mobTeam.innerHTML = '';

    if (empList.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: var(--text-dim); padding: 35px 20px;">No team members found matching your search or filters.</td></tr>';
        if (mobTeam) mobTeam.innerHTML = '<div style="text-align: center; color: var(--text-dim); padding: 30px 14px; font-size: 13px;">No team members found matching your search or filters.</div>';
        return;
    }

    empList.forEach(emp => {
        const tr = document.createElement('tr');
        tr.className = 'team-task-row';
        tr.style.cursor = 'pointer';
        tr.onclick = () => openPersonTasksModal(emp.id);
        tr.title = `Click to view all tasks for ${emp.name}`;

        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:32px;height:32px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(initial)}</div>';">`
            : `<div style="width: 32px; height: 32px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; flex-shrink: 0;">${escapeHtml(initial)}</div>`;

        const codeVal = emp.emp_code || '';
        const empCodeBadge = codeVal 
            ? `<span style="background: rgba(59, 130, 246, 0.12); color: var(--primary); font-family: monospace; font-size: 10px; padding: 1px 5px; border-radius: 4px; font-weight: 700;">${escapeHtml(codeVal)}</span>` 
            : '';

        const sharedBadge = emp.is_shared_resource 
            ? `<span style="background: rgba(245, 158, 11, 0.15); color: #d97706; border: 1px solid rgba(245, 158, 11, 0.3); font-size: 10px; padding: 1px 6px; border-radius: 4px; font-weight: 700; margin-left: 4px;">🏷️ Shared</span>` 
            : '';

        const isInternee = (emp.employment_type === 'internship') || 
            (emp.designation && (emp.designation.toLowerCase().includes('intern') || emp.designation.toLowerCase().includes('trainee')));

        tr.innerHTML = `
            <td>
                <div style="display: flex; align-items: center; gap: 10px;">
                    ${avatarHtml}
                    <div>
                        <div>
                            <strong style="color: var(--text-main); font-size: 13.5px;">${escapeHtml(emp.name)}</strong>
                        </div>
                        <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px; display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                            <span>${escapeHtml(emp.designation || 'Staff Member')}</span>
                            ${isInternee ? `<span style="background: rgba(147, 51, 234, 0.12); color: #9333ea; border: 1px solid rgba(147, 51, 234, 0.25); font-size: 10px; padding: 1px 6px; border-radius: 4px; font-weight: 700;">🎓 Internee</span>` : ''}
                        </div>
                    </div>
                </div>
            </td>
            <td>
                <span style="display: inline-block; background: rgba(59, 130, 246, 0.1); color: var(--primary); font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 4px; text-transform: uppercase;">
                    ${escapeHtml(emp.department_name || 'General')}
                </span>
                ${sharedBadge}
            </td>
            <td style="text-align: center;">
                <span style="display: inline-block; min-width: 26px; padding: 2px 8px; border-radius: 12px; font-size: 12.5px; font-weight: 800; background: ${emp.totalCount > 0 ? 'var(--bg-card-elevated)' : 'transparent'}; color: ${emp.totalCount > 0 ? 'var(--text-main)' : 'var(--text-dim)'}; border: 1px solid ${emp.totalCount > 0 ? 'var(--border-color)' : 'transparent'};">
                    ${emp.totalCount}
                </span>
            </td>
            <td style="text-align: center;">
                ${emp.pendingCount > 0 
                    ? `<span style="display: inline-flex; align-items: center; gap: 3px; font-weight: 700; font-size: 11.5px; padding: 3px 9px; border-radius: 12px; background: rgba(234, 179, 8, 0.15); color: #ca8a04; border: 1px solid rgba(234, 179, 8, 0.3);">⏳ ${emp.pendingCount}</span>`
                    : `<span style="color: var(--text-dim); font-size: 12px;">0</span>`}
            </td>
            <td style="text-align: center;">
                ${emp.progressCount > 0 
                    ? `<span style="display: inline-flex; align-items: center; gap: 3px; font-weight: 700; font-size: 11.5px; padding: 3px 9px; border-radius: 12px; background: rgba(59, 130, 246, 0.15); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.3);">⚡ ${emp.progressCount}</span>`
                    : `<span style="color: var(--text-dim); font-size: 12px;">0</span>`}
            </td>
            <td style="text-align: center;">
                ${emp.completedCount > 0 
                    ? `<span style="display: inline-flex; align-items: center; gap: 3px; font-weight: 700; font-size: 11.5px; padding: 3px 9px; border-radius: 12px; background: rgba(16, 185, 129, 0.15); color: #059669; border: 1px solid rgba(16, 185, 129, 0.3);">✅ ${emp.completedCount}</span>`
                    : `<span style="color: var(--text-dim); font-size: 12px;">0</span>`}
            </td>
            <td style="text-align: right;">
                <button type="button" class="btn btn-outline" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;" onclick="event.stopPropagation(); openPersonTasksModal(${emp.id})">
                    📋 View Tasks <span style="font-size: 10.5px; opacity: 0.8;">(${emp.totalCount})</span> →
                </button>
            </td>
        `;
        tbody.appendChild(tr);

        // Native Mobile Member Card
        if (mobTeam) {
            const card = document.createElement('div');
            card.className = 'tasks-mcard';
            card.style.cursor = 'pointer';
            card.onclick = () => openPersonTasksModal(emp.id);
            const metaLine = [emp.designation || 'Staff Member', emp.department_name || ''].filter(Boolean).join(' · ');
            card.innerHTML = `
                <div style="display: flex; align-items: center; gap: 10px;">
                    ${avatarHtml}
                    <div style="flex: 1; min-width: 0;">
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <strong style="color: var(--text-main); font-size: 14px; line-height: 1.2;">${escapeHtml(emp.name)}</strong>
                            ${isInternee ? `<span style="background: rgba(147, 51, 234, 0.12); color: #9333ea; font-size: 9.5px; padding: 1px 5px; border-radius: 4px; font-weight: 700;">🎓 Internee</span>` : ''}
                        </div>
                        <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            ${escapeHtml(metaLine)}
                        </div>
                    </div>
                    <span style="font-size: 18px; color: var(--text-muted); flex-shrink: 0;">›</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 10px; padding-top: 9px; border-top: 1px solid var(--border-color);">
                    <span class="tasks-mcard-stat" style="background: var(--bg-card-elevated); color: var(--text-main); border: 1px solid var(--border-color);">📋 ${emp.totalCount} Total</span>
                    ${emp.pendingCount > 0 ? `<span class="tasks-mcard-stat" style="background: rgba(234, 179, 8, 0.14); color: #ca8a04; border: 1px solid rgba(234, 179, 8, 0.3);">⏳ ${emp.pendingCount} Pending</span>` : ''}
                    ${emp.progressCount > 0 ? `<span class="tasks-mcard-stat" style="background: rgba(59, 130, 246, 0.14); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.3);">⚡ ${emp.progressCount} Active</span>` : ''}
                    ${emp.completedCount > 0 ? `<span class="tasks-mcard-stat" style="background: rgba(16, 185, 129, 0.14); color: #059669; border: 1px solid rgba(16, 185, 129, 0.3);">✅ ${emp.completedCount} Done</span>` : ''}
                </div>
            `;
            mobTeam.appendChild(card);
        }
    });
}

function openPersonTasksModal(empId) {
    TaskState.currentPersonId = empId;
    refreshPersonTasksModal(empId);
    openModal('person-tasks-modal');
}

function refreshPersonTasksModal(empId) {
    const nameEl = document.getElementById('person-tasks-name');
    const desigEl = document.getElementById('person-tasks-designation');
    const codeEl = document.getElementById('person-tasks-code-badge');
    const deptEl = document.getElementById('person-tasks-dept-badge');
    const avatarEl = document.getElementById('person-tasks-avatar');
    const kpiEl = document.getElementById('person-tasks-kpi-pills');
    const tbody = document.getElementById('person-tasks-tbody');
    const assignBtn = document.getElementById('btn-person-assign-task');

    if (!tbody) return;

    const allEmps = (TaskState.assignableEmployees && TaskState.assignableEmployees.length > 0)
        ? TaskState.assignableEmployees 
        : (AppState.employees || []);
    const emp = allEmps.find(e => e.id == empId) || {
        id: empId,
        name: 'Employee',
        designation: 'Staff',
        department_name: 'Production',
        emp_code: `DP-${empId}`
    };

    if (nameEl) nameEl.textContent = emp.name || 'Employee';
    if (desigEl) {
        const subParts = [emp.designation || 'Staff Member', emp.department_name || ''].filter(Boolean);
        desigEl.textContent = subParts.join(' · ');
    }
    if (codeEl) codeEl.style.display = 'none';
    if (deptEl) deptEl.style.display = 'none';
    if (avatarEl) {
        const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        if (emp.avatar) {
            avatarEl.innerHTML = `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`;
        } else {
            avatarEl.innerHTML = `<span>${escapeHtml(initial)}</span>`;
        }
    }

    if (assignBtn) {
        assignBtn.onclick = () => {
            closeModal('person-tasks-modal');
            openAssignTaskModal(empId);
        };
    }

    // Track current modal filter state
    window._personTasksModalEmpId = empId;
    window._personTasksModalEmpName = emp.name || 'Employee';
    if (window._personTasksModalStatusFilter === undefined || window._personTasksModalLastEmpId != empId) {
        window._personTasksModalStatusFilter = 'all';
        const sInput = document.getElementById('person-tasks-search-input');
        if (sInput) sInput.value = '';
    }
    window._personTasksModalLastEmpId = empId;

    // Filter tasks for this employee
    const allEmpTasks = (AppState.tasks || []).filter(t => t.assigned_to == empId);
    const total = allEmpTasks.length;
    const pending = allEmpTasks.filter(t => t.status === 'pending').length;
    const progress = allEmpTasks.filter(t => t.status === 'in_progress').length;
    const completed = allEmpTasks.filter(t => t.status === 'completed').length;

    const activeFilter = window._personTasksModalStatusFilter || 'all';
    if (kpiEl) {
        const pillStyle = (key, bg, activeBg, color) => {
            const isAct = activeFilter === key;
            return `cursor: pointer; border: 1px solid ${isAct ? activeBg : 'transparent'}; font-size: 11.5px; font-weight: 700; padding: 4px 10px; border-radius: 16px; background: ${isAct ? activeBg : bg}; color: ${isAct ? '#ffffff' : color}; transition: all 0.15s ease;`;
        };
        kpiEl.innerHTML = `
            <button type="button" onclick="setPersonTasksModalFilter('all')" style="${pillStyle('all', 'rgba(15, 23, 42, 0.06)', '#0f2d4a', 'var(--text-main)')}">All (${total})</button>
            <button type="button" onclick="setPersonTasksModalFilter('pending')" style="${pillStyle('pending', 'rgba(245, 158, 11, 0.14)', '#d97706', '#b45309')}">⏳ Pending (${pending})</button>
            <button type="button" onclick="setPersonTasksModalFilter('in_progress')" style="${pillStyle('in_progress', 'rgba(37, 99, 235, 0.12)', '#2563eb', '#1d4ed8')}">⚡ In Progress (${progress})</button>
            <button type="button" onclick="setPersonTasksModalFilter('completed')" style="${pillStyle('completed', 'rgba(16, 185, 129, 0.14)', '#059669', '#047857')}">✅ Completed (${completed})</button>
        `;
    }

    const searchQ = (document.getElementById('person-tasks-search-input')?.value || '').trim().toLowerCase();
    let visibleTasks = allEmpTasks;
    if (activeFilter !== 'all') {
        visibleTasks = visibleTasks.filter(t => t.status === activeFilter);
    }
    if (searchQ) {
        visibleTasks = visibleTasks.filter(t =>
            (t.title || '').toLowerCase().includes(searchQ) ||
            (t.description || '').toLowerCase().includes(searchQ) ||
            (t.link || '').toLowerCase().includes(searchQ)
        );
    }

    const canEdit = hasPermission('can_edit_tasks');
    const mobPerson = document.getElementById('person-tasks-mobile-cards');
    tbody.innerHTML = '';
    if (mobPerson) mobPerson.innerHTML = '';

    if (allEmpTasks.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: var(--text-dim); padding: 44px 20px;">No tasks assigned to <strong>${escapeHtml(emp.name)}</strong> currently. Click <strong>➕ Assign Task</strong> above to assign one.</td></tr>`;
        if (mobPerson) mobPerson.innerHTML = `<div style="text-align: center; color: var(--text-dim); padding: 36px 14px; font-size: 13px;">No tasks assigned to <strong>${escapeHtml(emp.name)}</strong> currently.</div>`;
        return;
    }

    if (visibleTasks.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: var(--text-dim); padding: 36px 20px;">No tasks match the current filter.</td></tr>`;
        if (mobPerson) mobPerson.innerHTML = `<div style="text-align: center; color: var(--text-dim); padding: 30px 14px; font-size: 13px;">No tasks match the current filter.</div>`;
        return;
    }

    const formatDurationTaken = (startStr, endStr) => {
        if (!startStr || !endStr) return '';
        const s = new Date(String(startStr).replace(' ', 'T'));
        const e = new Date(String(endStr).replace(' ', 'T'));
        if (isNaN(s.getTime()) || isNaN(e.getTime()) || e <= s) return '';
        const totalMins = Math.round((e - s) / 60000);
        if (totalMins < 60) return `${Math.max(1, totalMins)}m`;
        const hrs = Math.floor(totalMins / 60);
        const mins = totalMins % 60;
        if (hrs < 24) return mins > 0 ? `${hrs}h ${mins}m` : `${hrs}h`;
        const days = Math.floor(hrs / 24);
        const remHrs = hrs % 24;
        return remHrs > 0 ? `${days}d ${remHrs}h` : `${days}d`;
    };

    visibleTasks.forEach(t => {
        const tr = document.createElement('tr');
        const isCompleted = t.status === 'completed';
        const isInProgress = t.status === 'in_progress';
        const effectiveStart = t.start_date || t.created_at;
        const startShort = formatTaskDateTimeShort(effectiveStart);
        const completedShort = formatTaskDateTimeShort(t.completed_at);
        const durationStr = isCompleted ? formatDurationTaken(effectiveStart, t.completed_at) : '';
        const hasCustomStart = !!(t.start_date && t.created_at && String(t.start_date).substring(0, 16) !== String(t.created_at).substring(0, 16));

        if (isCompleted) {
            tr.style.background = 'rgba(16, 185, 129, 0.025)';
        }

        const waBadge = (t.whatsapp_sent == 1)
            ? `<span title="${escapeHtml(t.whatsapp_status || 'Sent via WhatsApp')}" style="color: #059669; font-size: 10.5px; font-weight: 700; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); padding: 3px 8px; border-radius: 6px; display: inline-flex; align-items: center; gap: 3px;">💬 Sent</span>`
            : `<button type="button" onclick="event.stopPropagation(); resendTaskWhatsApp(${t.id})" class="btn btn-outline" style="padding: 3px 8px; font-size: 10.5px; font-weight: 700; border-color: rgba(16, 185, 129, 0.4); color: #059669; border-radius: 6px; white-space: nowrap;" title="Send WhatsApp notification now">💬 WA</button>`;

        const statusSelectStyle = isCompleted
            ? 'background: rgba(16, 185, 129, 0.1); border-color: rgba(16, 185, 129, 0.35); color: #047857;'
            : (isInProgress
                ? 'background: rgba(37, 99, 235, 0.08); border-color: rgba(37, 99, 235, 0.35); color: #1d4ed8;'
                : 'background: rgba(245, 158, 11, 0.1); border-color: rgba(245, 158, 11, 0.38); color: #b45309;');

        const assignerName = t.assigner_name || 'Management';
        const assignerDept = t.assigner_dept_name || t.department_name || '';

        tr.innerHTML = `
            <td style="padding: 10px 12px 10px 18px; vertical-align: middle;">
                <div style="font-weight: 700; font-size: 13.5px; color: ${isCompleted ? '#64748b' : 'var(--text-main)'}; cursor: pointer; line-height: 1.35; ${isCompleted ? 'text-decoration: line-through;' : ''}" onclick="openViewTaskModal(${t.id})" title="Click to view complete details">
                    ${escapeHtml(t.title)}
                </div>
                ${t.description ? `
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.35; cursor: pointer;" onclick="openViewTaskModal(${t.id})" title="${escapeHtml(t.description)}">
                        ${escapeHtml(t.description)}
                    </div>
                ` : ''}
                ${t.link ? `<div style="margin-top: 5px;">${renderPathLinkHtml(t.link, false)}</div>` : ''}
            </td>
            <td style="white-space: nowrap; vertical-align: middle; padding: 10px 10px;">
                <div style="font-weight: 700; font-size: 12px; color: var(--text-main);">${escapeHtml(assignerName)}</div>
                ${assignerDept ? `<div style="font-size: 10.5px; color: var(--text-muted);">${escapeHtml(assignerDept)}</div>` : ''}
            </td>
            <td style="white-space: nowrap; vertical-align: middle; padding: 10px 10px;">
                ${startShort ? `
                    <div style="line-height: 1.3;">
                        <div style="font-weight: 700; font-size: 12px; color: ${hasCustomStart ? '#059669' : 'var(--text-main)'};">${escapeHtml(startShort.date)}</div>
                        <div style="font-size: 10.5px; color: var(--text-muted); font-family: 'JetBrains Mono', monospace;">${escapeHtml(startShort.time)}</div>
                    </div>
                ` : `<span style="color: var(--text-dim); font-size: 12px;">—</span>`}
            </td>
            <td style="white-space: nowrap; vertical-align: middle; padding: 10px 10px;">
                ${isCompleted && completedShort ? `
                    <div style="line-height: 1.3; color: #059669;">
                        <div style="font-weight: 700; font-size: 12px;">${escapeHtml(completedShort.date)}</div>
                        <div style="font-size: 10.5px; font-family: 'JetBrains Mono', monospace; opacity: 0.9;">${escapeHtml(completedShort.time)}</div>
                        ${durationStr ? `<span style="display: inline-block; margin-top: 2px; font-size: 10px; font-weight: 700; background: rgba(16, 185, 129, 0.12); color: #047857; padding: 1px 6px; border-radius: 4px;">⏱️ ${escapeHtml(durationStr)}</span>` : ''}
                    </div>
                ` : `
                    <span style="font-size: 12.5px; color: var(--text-dim); font-weight: 600;">—</span>
                `}
            </td>
            <td style="white-space: nowrap; vertical-align: middle; padding: 10px 8px;">
                <select class="input-control" style="font-size: 12px; padding: 4px 6px 4px 8px; font-weight: 700; width: 130px; min-width: 130px; height: 32px; border-radius: 7px; cursor: pointer; ${statusSelectStyle}" onchange="updateTaskStatus(${t.id}, this.value)">
                    <option value="pending" ${t.status === 'pending' ? 'selected' : ''}>⏳ Pending</option>
                    <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>⚡ In Progress</option>
                    <option value="completed" ${t.status === 'completed' ? 'selected' : ''}>✅ Completed</option>
                </select>
            </td>
            <td style="white-space: nowrap; vertical-align: middle; padding: 10px 18px 10px 8px;">
                <div style="display: flex; align-items: center; gap: 5px; justify-content: flex-end; white-space: nowrap;">
                    ${waBadge}
                    <button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11.5px; border-radius: 6px;" onclick="openViewTaskModal(${t.id})" title="View Details">
                        👁️
                    </button>
                </div>
            </td>
        `;
        tbody.appendChild(tr);

        // Native Mobile Card for Person's Tasks Modal
        if (mobPerson) {
            const card = document.createElement('div');
            card.className = 'tasks-mcard';
            if (isCompleted) card.style.background = 'rgba(16, 185, 129, 0.035)';
            card.innerHTML = `
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                    <div style="flex: 1; min-width: 0; cursor: pointer;" onclick="openViewTaskModal(${t.id})">
                        <div style="font-weight: 800; font-size: 13.5px; color: ${isCompleted ? '#64748b' : 'var(--text-main)'}; line-height: 1.35; ${isCompleted ? 'text-decoration: line-through;' : ''}">${escapeHtml(t.title)}</div>
                        ${t.description ? `<div style="font-size: 12px; color: var(--text-muted); margin-top: 3px; line-height: 1.38; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">${escapeHtml(t.description)}</div>` : ''}
                    </div>
                    <select class="input-control" style="font-size: 11.5px; padding: 3px 6px; font-weight: 700; width: 112px; height: 30px; border-radius: 7px; cursor: pointer; flex-shrink: 0; ${statusSelectStyle}" onchange="updateTaskStatus(${t.id}, this.value)">
                        <option value="pending" ${t.status === 'pending' ? 'selected' : ''}>⏳ Pending</option>
                        <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>⚡ Active</option>
                        <option value="completed" ${t.status === 'completed' ? 'selected' : ''}>✅ Done</option>
                    </select>
                </div>
                ${t.link ? `<div style="margin-top: 6px;">${renderPathLinkHtml(t.link, false)}</div>` : ''}
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 9px; padding-top: 8px; border-top: 1px solid var(--border-color);">
                    <div style="font-size: 11px; color: var(--text-muted); display: flex; flex-direction: column; gap: 2px;">
                        <span>By <strong style="color: var(--text-main);">${escapeHtml(assignerName)}</strong>${assignerDept ? ` · ${escapeHtml(assignerDept)}` : ''}</span>
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            ${startShort ? `<span style="color: ${hasCustomStart ? '#059669' : 'var(--text-muted)'}; font-weight: 700;">📅 ${escapeHtml(startShort.date)} · ${escapeHtml(startShort.time)}</span>` : ''}
                            ${isCompleted && durationStr ? `<span style="background: rgba(16, 185, 129, 0.12); color: #047857; font-weight: 700; padding: 1px 6px; border-radius: 4px;">⏱️ ${escapeHtml(durationStr)}</span>` : ''}
                        </div>
                    </div>
                    <div style="display: inline-flex; align-items: center; gap: 5px;">
                        <button type="button" class="btn btn-outline" style="padding: 4px 10px; font-size: 11.5px; font-weight: 700; border-radius: 7px;" onclick="openViewTaskModal(${t.id})" title="View Details">👁️ Details</button>
                    </div>
                </div>
            `;
            mobPerson.appendChild(card);
        }
    });
}

function setPersonTasksModalFilter(statusKey) {
    window._personTasksModalStatusFilter = statusKey || 'all';
    if (window._personTasksModalEmpId) {
        refreshPersonTasksModal(window._personTasksModalEmpId);
    }
}
window.setPersonTasksModalFilter = setPersonTasksModalFilter;

function filterPersonTasksModal() {
    if (window._personTasksModalEmpId) {
        refreshPersonTasksModal(window._personTasksModalEmpId);
    }
}
window.filterPersonTasksModal = filterPersonTasksModal;

function renderAdminTaskList(tasks) {
    const tbody = document.getElementById('admin-tasks-tbody');
    if (!tbody) return;

    const canEdit = hasPermission('can_edit_tasks');
    const canAssign = hasPermission('can_assign_tasks') || (AppState.currentUser && (
        AppState.currentUser.role === 'admin' || 
        AppState.currentUser.role === 'super_admin' || 
        AppState.currentUser.role === 'hod'
    ));

    const q = TaskState.searchQuery;
    let filteredTasks = tasks || [];
    if (q) {
        filteredTasks = filteredTasks.filter(t => 
            (t.title && t.title.toLowerCase().includes(q)) ||
            (t.description && t.description.toLowerCase().includes(q)) ||
            (t.employee_name && t.employee_name.toLowerCase().includes(q)) ||
            (t.employee_code && t.employee_code.toLowerCase().includes(q)) ||
            (t.assigner_name && t.assigner_name.toLowerCase().includes(q)) ||
            (t.assigner_dept_name && t.assigner_dept_name.toLowerCase().includes(q)) ||
            (t.department_name && t.department_name.toLowerCase().includes(q)) ||
            (t.link && t.link.toLowerCase().includes(q))
        );
    }

    const mobList = document.getElementById('tasks-list-mobile-cards');
    tbody.innerHTML = '';
    if (mobList) mobList.innerHTML = '';
    if (filteredTasks.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--text-dim); padding: 34px;">No assigned tasks matching your filters.</td></tr>';
        if (mobList) mobList.innerHTML = '<div style="text-align: center; color: var(--text-dim); padding: 30px 14px; font-size: 13px;">No assigned tasks matching your filters.</div>';
        return;
    }

    const formatDurationTakenList = (startStr, endStr) => {
        if (!startStr || !endStr) return '';
        const s = new Date(String(startStr).replace(' ', 'T'));
        const e = new Date(String(endStr).replace(' ', 'T'));
        if (isNaN(s.getTime()) || isNaN(e.getTime()) || e <= s) return '';
        const totalMins = Math.round((e - s) / 60000);
        if (totalMins < 60) return `${Math.max(1, totalMins)}m`;
        const hrs = Math.floor(totalMins / 60);
        const mins = totalMins % 60;
        if (hrs < 24) return mins > 0 ? `${hrs}h ${mins}m` : `${hrs}h`;
        const days = Math.floor(hrs / 24);
        const remHrs = hrs % 24;
        return remHrs > 0 ? `${days}d ${remHrs}h` : `${days}d`;
    };

    filteredTasks.forEach(t => {
        const tr = document.createElement('tr');
        const isCompleted = t.status === 'completed';
        const isInProgress = t.status === 'in_progress';
        const effectiveStart = t.start_date || t.created_at;
        const startShort = formatTaskDateTimeShort(effectiveStart);
        const completedShort = formatTaskDateTimeShort(t.completed_at);
        const durationStr = isCompleted ? formatDurationTakenList(effectiveStart, t.completed_at) : '';
        const hasCustomStart = !!(t.start_date && t.created_at && String(t.start_date).substring(0, 16) !== String(t.created_at).substring(0, 16));

        if (isCompleted) {
            tr.style.background = 'rgba(16, 185, 129, 0.025)';
        }

        const waBadge = (t.whatsapp_sent == 1)
            ? `<span title="${escapeHtml(t.whatsapp_status || 'Sent via WhatsApp')}" style="color: #059669; font-size: 10.5px; font-weight: 700; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); padding: 3px 8px; border-radius: 6px; display: inline-flex; align-items: center; gap: 3px;">💬 Sent</span>`
            : `<button type="button" onclick="event.stopPropagation(); resendTaskWhatsApp(${t.id})" class="btn btn-outline" style="padding: 3px 8px; font-size: 10.5px; font-weight: 700; border-color: rgba(16, 185, 129, 0.4); color: #059669; border-radius: 6px; white-space: nowrap;" title="Send WhatsApp notification now">💬 WA</button>`;

        const empDeptBadge = t.employee_dept_name
            ? `<div style="font-size: 11px; color: var(--text-muted); margin-top: 1px; white-space: nowrap;">${escapeHtml(t.employee_dept_name)}</div>`
            : '';

        const assignerBadge = t.assigner_name
            ? `<div style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px; white-space: nowrap;">By: <strong style="color: var(--text-main);">${escapeHtml(t.assigner_name)}</strong></div>`
            : '';

        const personColHtml = !canAssign ? `
            <div style="font-weight: 700; color: var(--text-main); font-size: 12.5px; white-space: nowrap;">${escapeHtml(t.assigner_name || 'Management')}</div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px; white-space: nowrap;">${escapeHtml(t.assigner_dept_name || t.department_name || 'Management')}</div>
        ` : `
            <div style="font-weight: 700; color: var(--text-main); font-size: 12.5px; white-space: nowrap;">${escapeHtml(t.employee_name || 'Unassigned')}</div>
            ${empDeptBadge}
            ${assignerBadge}
        `;

        const statusSelectStyle = isCompleted
            ? 'background: rgba(16, 185, 129, 0.1); border-color: rgba(16, 185, 129, 0.35); color: #047857;'
            : (isInProgress
                ? 'background: rgba(37, 99, 235, 0.08); border-color: rgba(37, 99, 235, 0.35); color: #1d4ed8;'
                : 'background: rgba(245, 158, 11, 0.1); border-color: rgba(245, 158, 11, 0.38); color: #b45309;');

        const actionsHtml = !canAssign ? `
            <div style="display: flex; align-items: center; gap: 5px; justify-content: flex-end; white-space: nowrap;">
                <button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11px; border-radius: 6px; display: inline-flex; align-items: center; gap: 3px;" onclick="openViewTaskModal(${t.id})" title="View Details">
                    👁️ View
                </button>
                <button type="button" class="btn btn-primary" onclick="convertTaskToSheetEntry(${t.id})" style="padding: 4px 9px; font-size: 11px; font-weight: 700; border-radius: 6px; white-space: nowrap;" title="Add task directly into today's worksheet">
                    + Add to Sheet
                </button>
            </div>
        ` : `
            <div style="display: flex; align-items: center; gap: 5px; justify-content: flex-end; white-space: nowrap;">
                ${waBadge}
                <button type="button" class="btn btn-outline" style="padding: 4px 8px; font-size: 11.5px; border-radius: 6px;" onclick="openViewTaskModal(${t.id})" title="View, Edit or Delete Task">
                    👁️
                </button>
            </div>
        `;

        tr.innerHTML = `
            <td style="vertical-align: middle; white-space: nowrap;">${personColHtml}</td>
            <td style="vertical-align: middle;">
                <div style="font-weight: 700; font-size: 13.5px; color: ${isCompleted ? '#64748b' : 'var(--text-main)'}; cursor: pointer; line-height: 1.35; ${isCompleted ? 'text-decoration: line-through;' : ''}" onclick="openViewTaskModal(${t.id})" title="Click to view complete details">
                    ${escapeHtml(t.title)}
                </div>
                ${t.description ? `
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4; cursor: pointer;" onclick="openViewTaskModal(${t.id})" title="${escapeHtml(t.description)}">
                        ${escapeHtml(t.description)}
                    </div>
                ` : ''}
                ${t.link ? `<div style="margin-top: 5px;">${renderPathLinkHtml(t.link, false)}</div>` : ''}
            </td>
            <td style="vertical-align: middle; white-space: nowrap;">
                ${startShort ? `
                    <div style="line-height: 1.3;">
                        <div style="font-weight: 700; font-size: 12px; color: ${hasCustomStart ? '#059669' : 'var(--text-main)'};">${escapeHtml(startShort.date)}</div>
                        <div style="font-size: 10.5px; color: var(--text-muted); font-family: 'JetBrains Mono', monospace;">${escapeHtml(startShort.time)}</div>
                    </div>
                ` : `<span style="color: var(--text-dim); font-size: 12px;">—</span>`}
            </td>
            <td style="vertical-align: middle; white-space: nowrap;">
                ${isCompleted && completedShort ? `
                    <div style="line-height: 1.3; color: #059669;">
                        <div style="font-weight: 700; font-size: 12px;">${escapeHtml(completedShort.date)}</div>
                        <div style="font-size: 10.5px; font-family: 'JetBrains Mono', monospace; opacity: 0.9;">${escapeHtml(completedShort.time)}</div>
                        ${durationStr ? `<span style="display: inline-block; margin-top: 2px; font-size: 10px; font-weight: 700; background: rgba(16, 185, 129, 0.12); color: #047857; padding: 1px 6px; border-radius: 4px;">⏱️ ${escapeHtml(durationStr)}</span>` : ''}
                    </div>
                ` : `
                    <span style="font-size: 12.5px; color: var(--text-dim); font-weight: 600;">—</span>
                `}
            </td>
            <td style="vertical-align: middle; white-space: nowrap;">
                <select class="input-control" style="font-size: 12px; padding: 4px 6px 4px 8px; font-weight: 700; width: 130px; min-width: 130px; height: 32px; border-radius: 7px; cursor: pointer; ${statusSelectStyle}" onchange="updateTaskStatus(${t.id}, this.value)">
                    <option value="pending" ${t.status === 'pending' ? 'selected' : ''}>⏳ Pending</option>
                    <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>⚡ In Progress</option>
                    <option value="completed" ${t.status === 'completed' ? 'selected' : ''}>✅ Completed</option>
                </select>
            </td>
            <td style="vertical-align: middle; white-space: nowrap;">${actionsHtml}</td>
        `;
        tbody.appendChild(tr);

        // Native Mobile Task Card
        if (mobList) {
            const card = document.createElement('div');
            card.className = 'tasks-mcard';
            if (isCompleted) card.style.background = 'rgba(16, 185, 129, 0.03)';
            const personLabel = !canAssign
                ? `By <strong>${escapeHtml(t.assigner_name || 'Management')}</strong>`
                : `<strong>${escapeHtml(t.employee_name || 'Unassigned')}</strong>`;
            const deptLabel = !canAssign
                ? (t.assigner_dept_name || t.department_name || '')
                : (t.employee_dept_name || '');
            card.innerHTML = `
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                    <div style="flex: 1; min-width: 0; cursor: pointer;" onclick="openViewTaskModal(${t.id})">
                        <div style="font-weight: 800; font-size: 13.5px; color: ${isCompleted ? '#64748b' : 'var(--text-main)'}; line-height: 1.35; ${isCompleted ? 'text-decoration: line-through;' : ''}">${escapeHtml(t.title)}</div>
                        <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            ${personLabel}${deptLabel ? ` · ${escapeHtml(deptLabel)}` : ''}
                        </div>
                    </div>
                    <select class="input-control" style="font-size: 11.5px; padding: 3px 6px; font-weight: 700; width: 116px; height: 30px; border-radius: 7px; cursor: pointer; flex-shrink: 0; ${statusSelectStyle}" onchange="updateTaskStatus(${t.id}, this.value)">
                        <option value="pending" ${t.status === 'pending' ? 'selected' : ''}>⏳ Pending</option>
                        <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>⚡ Active</option>
                        <option value="completed" ${t.status === 'completed' ? 'selected' : ''}>✅ Done</option>
                    </select>
                </div>
                ${t.description ? `<div style="font-size: 12px; color: var(--text-muted); margin-top: 6px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;" onclick="openViewTaskModal(${t.id})">${escapeHtml(t.description)}</div>` : ''}
                ${t.link ? `<div style="margin-top: 6px;">${renderPathLinkHtml(t.link, false)}</div>` : ''}
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 9px; padding-top: 8px; border-top: 1px solid var(--border-color);">
                    <div style="font-size: 11px; color: var(--text-muted); display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                        ${startShort ? `<span style="color: ${hasCustomStart ? '#059669' : 'var(--text-main)'}; font-weight: 700;">📅 ${escapeHtml(startShort.date)} · ${escapeHtml(startShort.time)}</span>` : ''}
                        ${isCompleted && durationStr ? `<span style="background: rgba(16, 185, 129, 0.12); color: #047857; font-weight: 700; padding: 1px 6px; border-radius: 4px;">⏱️ ${escapeHtml(durationStr)}</span>` : ''}
                    </div>
                    ${actionsHtml}
                </div>
            `;
            mobList.appendChild(card);
        }
    });
}

async function deleteTask(taskId) {
    if (!hasPermission('can_edit_tasks')) {
        showToast("You do not have permission to delete tasks.", "error");
        return;
    }

    const confirmed = await showConfirmDialog({
        title: "Delete Assigned Task",
        message: "Are you sure you want to permanently delete this assigned task?",
        detail: "This task assignment will be removed from the system.",
        confirmText: "Delete Task",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_task', task_id: taskId })
        });
        const data = await res.json();
        if (data.success) {
            showToast("Task deleted successfully", "info");
            await loadAssignedTasks();
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to delete task", "error");
    }
}

// Searchable Dropdown for Task Assigner Employee Filter
function populateTaskEmployeeFilter() {
    const select = document.getElementById('task-filter-emp');
    const selectedNameSpan = document.getElementById('task-emp-dropdown-selected-name');

    if (select) {
        select.innerHTML = '<option value="">All Employees</option>';
        AppState.employees.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            opt.textContent = emp.name;
            select.appendChild(opt);
        });
    }

    renderTaskEmpDropdownList(AppState.employees);

    if (selectedNameSpan && !AppState.taskFilterEmpId) {
        selectedNameSpan.textContent = 'All Employees';
    }
}

function renderTaskEmpDropdownList(employees) {
    const list = document.getElementById('task-emp-dropdown-list');
    if (!list) return;

    list.innerHTML = '';

    // "All Employees" default item
    const allSelected = !AppState.taskFilterEmpId;
    const allItem = document.createElement('div');
    allItem.className = `searchable-emp-item ${allSelected ? 'selected' : ''}`;
    allItem.style.cssText = `padding: 6px 8px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 12.5px; transition: background 0.15s; ${allSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
    allItem.onclick = () => selectTaskEmpFromDropdown('');
    allItem.innerHTML = `
        <div style="width: 24px; height: 24px; border-radius: 50%; background: #64748b; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">👥</div>
        <div style="flex-grow: 1;">
            <div style="color: var(--text-main); font-weight: 700;">All Employees</div>
        </div>
        ${allSelected ? '<span style="color: var(--primary); font-size: 12px; font-weight: 800;">✓</span>' : ''}
    `;
    list.appendChild(allItem);

    if (!employees || employees.length === 0) return;

    employees.forEach(emp => {
        const isSelected = AppState.taskFilterEmpId == emp.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 6px 8px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectTaskEmpFromDropdown(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 24px; height: 24px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:24px;height:24px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 24px; height: 24px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.2;">${escapeHtml(emp.name)}</div>
                <div style="font-size: 10.5px; color: var(--text-muted); font-weight: normal;">${escapeHtml(emp.team_name || emp.department_name || 'Staff')}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 12px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterTaskEmpDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    if (!q) {
        renderTaskEmpDropdownList(AppState.employees);
        return;
    }
    const filtered = AppState.employees.filter(emp => 
        emp.name.toLowerCase().includes(q) || 
        (emp.team_name && emp.team_name.toLowerCase().includes(q)) ||
        (emp.department_name && emp.department_name.toLowerCase().includes(q))
    );
    renderTaskEmpDropdownList(filtered);
}

function toggleTaskEmpDropdown() {
    const menu = document.getElementById('task-emp-dropdown-menu');
    const input = document.getElementById('task-emp-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            filterTaskEmpDropdown('');
            setTimeout(() => input.focus(), 60);
        }
    }
}

function selectTaskEmpFromDropdown(empId) {
    const menu = document.getElementById('task-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    AppState.taskFilterEmpId = empId ? parseInt(empId) : '';

    const select = document.getElementById('task-filter-emp');
    if (select) select.value = AppState.taskFilterEmpId;

    const selectedNameSpan = document.getElementById('task-emp-dropdown-selected-name');
    if (selectedNameSpan) {
        if (empId) {
            const currentEmp = AppState.employees.find(e => e.id == empId);
            selectedNameSpan.textContent = currentEmp ? currentEmp.name : 'All Employees';
        } else {
            selectedNameSpan.textContent = 'All Employees';
        }
    }

    renderTaskEmpDropdownList(AppState.employees);
    loadAssignedTasks();
}

// Global click outside listener to auto-close dropdowns
document.addEventListener('click', (e) => {
    // Task Filter Dropdown
    const filterWrapper = document.getElementById('task-emp-search-wrapper');
    const filterMenu = document.getElementById('task-emp-dropdown-menu');
    if (filterWrapper && filterMenu && !filterWrapper.contains(e.target)) {
        filterMenu.style.display = 'none';
    }

    // Assign Task Modal Dropdown
    const assignWrapper = document.getElementById('assign-task-emp-search-wrapper');
    const assignMenu = document.getElementById('assign-task-emp-dropdown-menu');
    if (assignWrapper && assignMenu && !assignWrapper.contains(e.target)) {
        assignMenu.style.display = 'none';
    }

    // Edit Task Modal Dropdown
    const editWrapper = document.getElementById('edit-task-emp-search-wrapper');
    const editMenu = document.getElementById('edit-task-emp-dropdown-menu');
    if (editWrapper && editMenu && !editWrapper.contains(e.target)) {
        editMenu.style.display = 'none';
    }
});

// ==========================================
// AI TASK IMAGE SCANNER & CLIPBOARD PASTE
// ==========================================

function handleTaskImageSelected(input) {
    if (!input || !input.files || !input.files[0]) return;
    const file = input.files[0];
    processTaskImageFile(file);
}

function processTaskImageFile(file) {
    if (!file || !file.type.startsWith('image/')) {
        showToast('Please select a valid image file.', 'error');
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        const base64 = e.target.result;
        const hiddenInput = document.getElementById('ai-task-image-base64');
        const previewImg = document.getElementById('ai-task-image-preview');
        const nameEl = document.getElementById('ai-task-image-name');
        const statusEl = document.getElementById('ai-task-scan-status');
        const wrapper = document.getElementById('ai-task-image-preview-wrapper');

        if (hiddenInput) hiddenInput.value = base64;
        if (previewImg) previewImg.src = base64;
        if (nameEl) nameEl.textContent = file.name || 'Screenshot.png';
        if (statusEl) {
            statusEl.textContent = 'Ready to read with AI ✨';
            statusEl.style.color = 'var(--text-muted)';
        }
        if (wrapper) wrapper.style.display = 'flex';

        // Auto-trigger scan for instant convenience!
        triggerAiTaskImageScan();
    };
    reader.readAsDataURL(file);
}

function clearTaskImageScan() {
    const fileInput = document.getElementById('ai-task-image-file');
    const hiddenInput = document.getElementById('ai-task-image-base64');
    const previewImg = document.getElementById('ai-task-image-preview');
    const wrapper = document.getElementById('ai-task-image-preview-wrapper');
    const statusEl = document.getElementById('ai-task-scan-status');

    if (fileInput) fileInput.value = '';
    if (hiddenInput) hiddenInput.value = '';
    if (previewImg) previewImg.src = '';
    if (statusEl) statusEl.textContent = 'Ready to scan with AI';
    if (wrapper) wrapper.style.display = 'none';
}

async function triggerAiTaskImageScan() {
    const base64 = document.getElementById('ai-task-image-base64')?.value;
    if (!base64) {
        showToast('Please upload or paste an image first.', 'warning');
        return;
    }

    const scanBtn = document.getElementById('ai-task-scan-btn');
    const btnText = document.getElementById('ai-task-scan-btn-text');
    const statusEl = document.getElementById('ai-task-scan-status');

    if (scanBtn) scanBtn.disabled = true;
    if (btnText) btnText.textContent = 'Scanning...';
    if (statusEl) {
        statusEl.textContent = 'AI is reading file paths & text...';
        statusEl.style.color = 'var(--primary)';
    }

    try {
        const contextText = document.getElementById('assign-task-title')?.value || '';
        const res = await fetch('api/hod_tasks_whatsapp.php?action=ai_read_task_image', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                image_base64: base64,
                context_text: contextText
            })
        });
        const data = await res.json();

        if (data.success && data.data) {
            const parsed = data.data;

            // Fill Path / Link
            if (parsed.file_or_folder_path) {
                const linkInput = document.getElementById('assign-task-link');
                if (linkInput) linkInput.value = parsed.file_or_folder_path;
            }

            // Fill Task Title
            if (parsed.task_title) {
                const titleInput = document.getElementById('assign-task-title');
                if (titleInput && (!titleInput.value || titleInput.value.trim() === '')) {
                    titleInput.value = parsed.task_title;
                }
            }

            // Fill Description
            if (parsed.description) {
                const descInput = document.getElementById('assign-task-desc');
                if (descInput) {
                    if (descInput.value && descInput.value.trim() !== '') {
                        descInput.value += '\n\n' + parsed.description;
                    } else {
                        descInput.value = parsed.description;
                    }
                }
            }

            // Match & select Employee if code detected (e.g. DP1114)
            if (parsed.matched_employee) {
                selectAssignTaskEmpFromDropdown(parsed.matched_employee.id);
                showToast(`🎯 Matched employee: ${parsed.matched_employee.name} (${parsed.matched_employee.emp_code || ''})!`, 'success');
            } else if (parsed.employee_code) {
                // Try searching in loaded employees
                const cleanCode = parsed.employee_code.replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
                const matched = (AppState.employees || []).find(e => {
                    const empC = (e.emp_code || e.employee_code || '').replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
                    return empC && empC === cleanCode;
                });
                if (matched) {
                    selectAssignTaskEmpFromDropdown(matched.id);
                    showToast(`🎯 Matched employee code: ${matched.name} (${parsed.employee_code})!`, 'success');
                }
            }

            if (statusEl) {
                statusEl.textContent = '✅ Analysis complete: Fields auto-filled!';
                statusEl.style.color = '#10b981';
            }
            showToast('AI successfully analyzed image & filled task fields!', 'success');
        } else {
            if (statusEl) {
                statusEl.textContent = '⚠️ ' + (data.message || 'AI could not read text from image');
                statusEl.style.color = '#ef4444';
            }
            showToast(data.message || 'AI analysis failed.', 'error');
        }
    } catch (err) {
        if (statusEl) {
            statusEl.textContent = '⚠️ Network error during AI analysis';
            statusEl.style.color = '#ef4444';
        }
        showToast('Error connecting to AI vision service.', 'error');
    } finally {
        if (scanBtn) scanBtn.disabled = false;
        if (btnText) btnText.textContent = 'Read with AI';
    }
}

// Global Clipboard Paste Listener for Screenshots (Ctrl+V)
window.addEventListener('paste', (e) => {
    const modal = document.getElementById('assign-task-modal');
    if (!modal || !modal.classList.contains('active')) return;

    const items = (e.clipboardData || e.originalEvent?.clipboardData)?.items;
    if (!items) return;

    for (let i = 0; i < items.length; i++) {
        if (items[i].type.indexOf('image') !== -1) {
            const blob = items[i].getAsFile();
            if (blob) {
                e.preventDefault();
                processTaskImageFile(blob);
                showToast('📷 Screenshot captured from clipboard! Analyzing with AI...', 'info');
                break;
            }
        }
    }
});

// ==========================================
// HOD WHATSAPP & AI SETTINGS MODAL
// ==========================================

async function openHodWhatsAppModal() {
    const modal = document.getElementById('hod-whatsapp-modal');
    if (!modal) return;

    openModal('hod-whatsapp-modal');

    try {
        const res = await fetch('api/hod_tasks_whatsapp.php?action=get_settings');
        const data = await res.json();
        if (data.success && data.settings) {
            const s = data.settings;
            const urlInput = document.getElementById('hod-wa-api-url');
            const secretInput = document.getElementById('hod-wa-api-secret');
            const uniqueInput = document.getElementById('hod-wa-unique-id');
            const autoSendCheckbox = document.getElementById('hod-wa-auto-send');
            const providerSelect = document.getElementById('hod-ai-provider');
            const aiKeyInput = document.getElementById('hod-ai-api-key');
            const webhookInput = document.getElementById('hod-wa-webhook-url');
            const testPhoneInput = document.getElementById('hod-wa-test-phone');

            if (urlInput) urlInput.value = s.api_url || 'https://app.orbitsend.com/api/send/whatsapp';
            if (secretInput) {
                secretInput.value = '';
                secretInput.placeholder = s.masked_secret || 'Enter OrbitSend Secret Key';
            }
            if (uniqueInput) uniqueInput.value = s.unique_id || '';
            if (autoSendCheckbox) autoSendCheckbox.checked = s.auto_send_on_assign != 0;
            if (providerSelect) providerSelect.value = s.ai_provider || 'auto';
            if (aiKeyInput) {
                aiKeyInput.value = '';
                aiKeyInput.placeholder = s.has_ai_key ? '•••••••••••• (Configured)' : 'Enter Google Gemini or OpenAI API Key';
            }
            if (webhookInput) webhookInput.value = data.webhook_url || '';
            if (testPhoneInput && !testPhoneInput.value && AppState.currentUser) {
                testPhoneInput.value = AppState.currentUser.phone || AppState.currentUser.whatsapp_number || '';
            }
        }
    } catch (err) {
        showToast('Failed to load WhatsApp & AI settings', 'error');
    }
}

async function handleHodWhatsAppSettingsSubmit(e) {
    if (e) e.preventDefault();

    const apiUrl = document.getElementById('hod-wa-api-url')?.value.trim();
    const apiSecret = document.getElementById('hod-wa-api-secret')?.value.trim();
    const uniqueId = document.getElementById('hod-wa-unique-id')?.value.trim();
    const autoSend = document.getElementById('hod-wa-auto-send')?.checked ? 1 : 0;
    const aiProvider = document.getElementById('hod-ai-provider')?.value || 'auto';
    const aiApiKey = document.getElementById('hod-ai-api-key')?.value.trim();

    try {
        const res = await fetch('api/hod_tasks_whatsapp.php?action=save_settings', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                api_url: apiUrl,
                api_secret: apiSecret,
                unique_id: uniqueId,
                auto_send_on_assign: autoSend,
                ai_provider: aiProvider,
                ai_api_key: aiApiKey
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            closeModal('hod-whatsapp-modal');
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast('Failed to save settings', 'error');
    }
}

async function testHodWhatsAppConnection() {
    const testPhone = document.getElementById('hod-wa-test-phone')?.value.trim();
    const apiSecret = document.getElementById('hod-wa-api-secret')?.value.trim();
    const uniqueId = document.getElementById('hod-wa-unique-id')?.value.trim();
    const btn = document.getElementById('hod-wa-test-btn');

    if (!testPhone) {
        showToast('Please enter a test phone number (e.g. 03001234567).', 'warning');
        return;
    }

    if (btn) btn.disabled = true;
    showToast('Sending test WhatsApp message via OrbitSend...', 'info');

    try {
        const res = await fetch('api/hod_tasks_whatsapp.php?action=test_connection', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                test_phone: testPhone,
                api_secret: apiSecret,
                unique_id: uniqueId
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast('Failed to test WhatsApp connection', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}

function copyHodWebhookUrl() {
    const input = document.getElementById('hod-wa-webhook-url');
    if (!input || !input.value) return;
    navigator.clipboard.writeText(input.value).then(() => {
        showToast('OrbitSend Webhook URL copied to clipboard!', 'success');
    }).catch(() => {
        input.select();
        document.execCommand('copy');
        showToast('Copied to clipboard!', 'success');
    });
}

async function resendTaskWhatsApp(taskId) {
    if (!taskId) return;
    showToast('Sending WhatsApp task notification...', 'info');

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'send_whatsapp',
                task_id: taskId
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            await loadAssignedTasks();
            const vtm = document.getElementById('view-task-modal');
            if (vtm && vtm.classList.contains('active')) {
                openViewTaskModal(taskId);
            }
        } else {
            showToast(data.message, 'error');
        }
    } catch (err) {
        showToast('Failed to dispatch WhatsApp notification', 'error');
    }
}
