/**
 * Core Application Manager: Authentication, State, Routing, Notifications, Live Duty Timer
 */

function getLocalDateString(d = new Date()) {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getNextDayString(fromStr = AppState.selectedDate) {
    const parts = (fromStr || getLocalDateString()).split('-');
    const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
    d.setDate(d.getDate() + 1);
    return getLocalDateString(d);
}

function getPrevDayString(fromStr = AppState.selectedDate) {
    const parts = (fromStr || getLocalDateString()).split('-');
    const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
    d.setDate(d.getDate() - 1);
    return getLocalDateString(d);
}

async function changeWorksheetDate(newDateStr) {
    if (!newDateStr) return;
    if (newDateStr === AppState.selectedDate) return;

    const prevDate = AppState.selectedDate || '';
    const dir = prevDate ? (newDateStr < prevDate ? -1 : 1) : 0;

    // Flush any pending auto-save on current date before changing to another date
    if (typeof flushPendingAutoSave === 'function') {
        try {
            await flushPendingAutoSave();
        } catch (e) {
            console.warn("Could not flush pending auto-save before date change:", e);
        }
    }

    AppState.isLoadingSheet = true;
    AppState.selectedDate = newDateStr;
    document.querySelectorAll('.worksheet-date-input').forEach(input => {
        if (input.value !== newDateStr) input.value = newDateStr;
    });

    const wsStepper = document.querySelector('#tab-worksheet .admin-ctrl-date, #tab-worksheet .worksheet-date-input');
    const wsTarget = document.querySelector('#tab-worksheet .table-responsive') || document.getElementById('tab-worksheet');
    if (typeof triggerDateTransition === 'function') {
        triggerDateTransition(wsTarget, wsStepper, dir);
    }

    try {
        await loadDailyWorksheet();
    } finally {
        AppState.isLoadingSheet = false;
        if (typeof finishDateTransition === 'function') {
            finishDateTransition(wsTarget);
        }
    }
}

function goToNextDay() {
    changeWorksheetDate(getNextDayString(AppState.selectedDate));
}

function goToPrevDay() {
    changeWorksheetDate(getPrevDayString(AppState.selectedDate));
}

function goToToday() {
    changeWorksheetDate(getLocalDateString());
}

function getInitialWorksheetDate() {
    try {
        const urlParams = new URLSearchParams(window.location.search);
        const qDate = urlParams.get('date') || urlParams.get('sheet_date');
        if (qDate && /^\d{4}-\d{2}-\d{2}$/.test(qDate)) {
            return qDate;
        }
        const sDate = sessionStorage.getItem('pending_inspect_date');
        if (sDate && /^\d{4}-\d{2}-\d{2}$/.test(sDate)) {
            return sDate;
        }
    } catch (e) {}
    return getLocalDateString();
}

function getInitialInspectedEmpId() {
    try {
        const urlParams = new URLSearchParams(window.location.search);
        const qEmp = urlParams.get('emp_id') || urlParams.get('employee_id');
        if (qEmp && !isNaN(parseInt(qEmp, 10))) {
            return parseInt(qEmp, 10);
        }
        const sEmp = sessionStorage.getItem('pending_inspect_emp_id');
        if (sEmp && !isNaN(parseInt(sEmp, 10))) {
            return parseInt(sEmp, 10);
        }
    } catch (e) {}
    return null;
}

const AppState = {
    currentUser: null,
    employees: [],
    departments: [],
    teams: [],
    contentTypes: [],
    selectedDate: getInitialWorksheetDate(),
    adminSelectedEmpId: getInitialInspectedEmpId(),
    currentSheet: null,
    currentEntries: [],
    isLocked: 0,
    timerInterval: null,
    elapsedSeconds: 0,
    isLoadingSheet: false,
    pendingAutoSaveDate: null,
    pendingAutoSaveEmpId: null
};

// Utility Toast Notifications
function showToast(message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    const icon = type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️';
    toast.innerHTML = `<span>${icon}</span> <span>${message}</span>`;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

// Professional replacement for native browser alert popups
window.alert = function(message) {
    if (typeof showToast === 'function') {
        showToast(String(message || ''), 'info');
    }
};

/**
 * Universal cross-browser clipboard copy helper.
 * Works seamlessly in both Secure Contexts (HTTPS, localhost) and Non-Secure Contexts (HTTP on local network IP/VM).
 */
function safeCopyToClipboard(text, successToastMsg = null) {
    if (!text && text !== 0) return Promise.resolve(false);
    const strText = String(text);

    // 1. Try modern Clipboard API if supported and within a secure context (HTTPS / localhost)
    if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        return navigator.clipboard.writeText(strText).then(() => {
            if (successToastMsg && typeof showToast === 'function') {
                showToast(successToastMsg, 'success');
            }
            return true;
        }).catch(() => {
            return fallbackExecCommandCopy(strText, successToastMsg);
        });
    }

    // 2. Fallback for non-secure contexts (e.g. local IP HTTP in VMs, LAN)
    return Promise.resolve(fallbackExecCommandCopy(strText, successToastMsg));
}

function fallbackExecCommandCopy(text, successToastMsg = null) {
    let success = false;
    try {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.style.position = 'fixed';
        textArea.style.top = '0';
        textArea.style.left = '-9999px';
        textArea.style.width = '2em';
        textArea.style.height = '2em';
        textArea.style.padding = '0';
        textArea.style.border = 'none';
        textArea.style.outline = 'none';
        textArea.style.boxShadow = 'none';
        textArea.style.background = 'transparent';
        textArea.setAttribute('readonly', '');
        document.body.appendChild(textArea);

        textArea.focus();
        textArea.select();
        textArea.setSelectionRange(0, text.length);

        success = document.execCommand('copy');
        document.body.removeChild(textArea);

        if (success && successToastMsg && typeof showToast === 'function') {
            showToast(successToastMsg, 'success');
        }
    } catch (err) {
        console.warn('Fallback copy command failed:', err);
    }

    if (!success) {
        try {
            window.prompt('Copy to clipboard (Ctrl+C, Enter):', text);
            success = true;
        } catch (e) {}
    }

    return success;
}

window.safeCopyToClipboard = safeCopyToClipboard;

// Professional Asynchronous Confirmation Dialog
function showConfirmDialog({
    title = 'Confirm Action',
    message = 'Are you sure you want to proceed?',
    detail = '',
    confirmText = 'Confirm',
    cancelText = 'Cancel',
    type = 'danger', // 'danger' | 'warning' | 'primary' | 'success' | 'info'
    icon = null
} = {}) {
    return new Promise((resolve) => {
        const modal = document.getElementById('app-confirm-dialog-modal');
        if (!modal) {
            resolve(window.confirm(message));
            return;
        }

        const titleEl = document.getElementById('app-confirm-title');
        const msgEl = document.getElementById('app-confirm-message');
        const subnoteEl = document.getElementById('app-confirm-subnote');
        const iconEl = document.getElementById('app-confirm-icon');
        const iconWrap = document.getElementById('app-confirm-icon-wrap');
        const cancelBtn = document.getElementById('app-confirm-cancel-btn');
        const proceedBtn = document.getElementById('app-confirm-proceed-btn');

        if (titleEl) titleEl.textContent = title;
        if (msgEl) msgEl.textContent = message;

        if (subnoteEl) {
            if (detail) {
                subnoteEl.style.display = 'block';
                subnoteEl.innerHTML = detail;
            } else {
                subnoteEl.style.display = 'none';
                subnoteEl.innerHTML = '';
            }
        }

        if (cancelBtn) cancelBtn.textContent = cancelText;
        if (proceedBtn) proceedBtn.textContent = confirmText;

        // Visual icon & button color styling
        let iconGlyph = icon;
        let iconBg = 'rgba(239, 68, 68, 0.12)';
        let iconBorder = 'rgba(239, 68, 68, 0.25)';
        let iconColor = '#ef4444';
        let btnClass = 'btn btn-danger';

        if (type === 'danger') {
            iconGlyph = iconGlyph || '⚠️';
            iconBg = 'rgba(239, 68, 68, 0.12)';
            iconBorder = 'rgba(239, 68, 68, 0.25)';
            iconColor = '#ef4444';
            btnClass = 'btn btn-danger';
        } else if (type === 'warning') {
            iconGlyph = iconGlyph || '🔔';
            iconBg = 'rgba(245, 158, 11, 0.12)';
            iconBorder = 'rgba(245, 158, 11, 0.25)';
            iconColor = '#f59e0b';
            btnClass = 'btn btn-primary';
        } else if (type === 'success') {
            iconGlyph = iconGlyph || '✅';
            iconBg = 'rgba(16, 185, 129, 0.12)';
            iconBorder = 'rgba(16, 185, 129, 0.25)';
            iconColor = '#10b981';
            btnClass = 'btn btn-primary';
        } else {
            iconGlyph = iconGlyph || 'ℹ️';
            iconBg = 'rgba(37, 99, 235, 0.12)';
            iconBorder = 'rgba(37, 99, 235, 0.25)';
            iconColor = '#2563eb';
            btnClass = 'btn btn-primary';
        }

        if (iconEl) iconEl.textContent = iconGlyph;
        if (iconWrap) {
            iconWrap.style.background = iconBg;
            iconWrap.style.borderColor = iconBorder;
            iconWrap.style.color = iconColor;
        }
        if (proceedBtn) proceedBtn.className = btnClass;

        let isHandled = false;

        const cleanup = (result) => {
            if (isHandled) return;
            isHandled = true;
            document.removeEventListener('keydown', keyHandler);
            closeModal('app-confirm-dialog-modal');
            resolve(result);
        };

        const keyHandler = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                cleanup(false);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                cleanup(true);
            }
        };

        if (cancelBtn) cancelBtn.onclick = () => cleanup(false);
        if (proceedBtn) proceedBtn.onclick = () => cleanup(true);

        document.addEventListener('keydown', keyHandler);
        openModal('app-confirm-dialog-modal');
        setTimeout(() => {
            if (proceedBtn) proceedBtn.focus();
        }, 50);
    });
}
window.showConfirmDialog = showConfirmDialog;

// Professional Asynchronous Prompt Dialog
function showPromptDialog({
    title = 'Input Required',
    message = 'Please provide details below:',
    placeholder = '',
    defaultValue = '',
    confirmText = 'Submit',
    cancelText = 'Cancel',
    required = false
} = {}) {
    return new Promise((resolve) => {
        const modal = document.getElementById('app-prompt-dialog-modal');
        if (!modal) {
            resolve(window.prompt(message, defaultValue));
            return;
        }

        const titleEl = document.getElementById('app-prompt-title');
        const msgEl = document.getElementById('app-prompt-message');
        const inputEl = document.getElementById('app-prompt-input');
        const cancelBtn = document.getElementById('app-prompt-cancel-btn');
        const submitBtn = document.getElementById('app-prompt-submit-btn');
        const closeBtn = document.getElementById('app-prompt-close-btn');

        if (titleEl) titleEl.textContent = title;
        if (msgEl) msgEl.textContent = message;
        if (inputEl) {
            inputEl.value = defaultValue || '';
            inputEl.placeholder = placeholder || '';
            inputEl.style.borderColor = '';
        }
        if (cancelBtn) cancelBtn.textContent = cancelText;
        if (submitBtn) submitBtn.textContent = confirmText;

        let isHandled = false;

        const cleanup = (result) => {
            if (isHandled) return;
            isHandled = true;
            document.removeEventListener('keydown', keyHandler);
            closeModal('app-prompt-dialog-modal');
            resolve(result);
        };

        const keyHandler = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                cleanup(null);
            }
        };

        if (cancelBtn) cancelBtn.onclick = () => cleanup(null);
        if (closeBtn) closeBtn.onclick = () => cleanup(null);
        if (submitBtn) {
            submitBtn.onclick = () => {
                const val = inputEl ? inputEl.value.trim() : '';
                if (required && !val) {
                    if (inputEl) {
                        inputEl.focus();
                        inputEl.style.borderColor = 'var(--danger)';
                    }
                    return;
                }
                cleanup(inputEl ? inputEl.value : '');
            };
        }

        document.addEventListener('keydown', keyHandler);
        openModal('app-prompt-dialog-modal');
        setTimeout(() => {
            if (inputEl) {
                inputEl.focus();
                inputEl.select();
            }
        }, 80);
    });
}
window.showPromptDialog = showPromptDialog;

function formatDuration(seconds) {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = Math.floor(seconds % 60);
    return `${h}:${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
}

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Initialize Application
async function initApp() {
    try {
        // Fast path: Immediately apply server-bootstrapped user state
        if (window.__INITIAL_USER__) {
            AppState.currentUser = window.__INITIAL_USER__;
            renderUserBar();
            applyRoleBasedVisibility(AppState.currentUser);
        }

        // Parallel fetch of master data and fallback auth check
        const masterPromise = fetch('api/employees.php?action=list')
            .then(res => res.json())
            .then(masterData => {
                if (masterData.success) {
                    AppState.employees = masterData.employees;
                    AppState.departments = masterData.departments;
                    AppState.teams = masterData.teams;
                    AppState.contentTypes = masterData.content_types;
                    populateEmailSelectors();
                }
            })
            .catch(err => console.error("Master data fetch error:", err));

        let userPromise;
        if (!AppState.currentUser) {
            userPromise = fetch('api/auth.php?action=current_user')
                .then(res => res.json())
                .then(userData => {
                    if (userData.success && userData.user) {
                        AppState.currentUser = userData.user;
                        renderUserBar();
                    } else {
                        window.location.href = 'login.php';
                    }
                });
        } else {
            userPromise = Promise.resolve();
        }

        await Promise.all([masterPromise, userPromise]);

        if (AppState.currentUser) {
            await loadUserData(false);
            initGlobalZKTecoHeartbeat();
        }

        setupTabNavigation();

    } catch (err) {
        console.error("App initialization failed:", err);
        showToast("Error connecting to server / database.", "error");
    }
}

// Universal ZKTeco Auto-Sync Heartbeat
// Keeps biometric punches continuously synced whenever ANY user is active on Worksheet
let _zktecoHeartbeatTimer = null;
function initGlobalZKTecoHeartbeat() {
    if (_zktecoHeartbeatTimer) return;

    function isWaitingForCheckInOnTodayWorksheet() {
        const wsTab = document.getElementById('tab-worksheet');
        if (!wsTab || !wsTab.classList.contains('active')) return false;
        const todayStr = (typeof getLocalDateString === 'function') ? getLocalDateString() : new Date().toISOString().split('T')[0];
        const curDate = AppState.selectedDate || AppState.currentDate || todayStr;
        if (curDate !== todayStr) return false;
        return !(AppState.currentSheet && AppState.currentSheet.check_in_time);
    }

    async function doHeartbeatPing() {
        if (!AppState.currentUser || document.hidden) return;
        const waitingForCheckIn = isWaitingForCheckInOnTodayWorksheet();
        try {
            const syncUrl = waitingForCheckIn
                ? 'api/zkteco_manage.php?action=trigger_auto_sync&quick=1'
                : 'api/zkteco_manage.php?action=trigger_auto_sync';
            const res = await fetch(syncUrl, {
                method: 'GET',
                cache: 'no-store'
            });
            const data = await res.json();

            const punchesApplied = !!(data && data.success && !data.skipped && data.stats && (data.stats.applied > 0 || data.stats.total_processed > 0));

            // 1. If on today's Worksheet tab and either new punches were applied OR user is waiting for their check-in punch
            // (even if another user triggered the sync a few seconds earlier), silently refresh attendance & live duty timer!
            const wsTabActive = document.getElementById('tab-worksheet')?.classList.contains('active');
            if (wsTabActive && (punchesApplied || waitingForCheckIn)) {
                const todayStr = (typeof getLocalDateString === 'function') ? getLocalDateString() : new Date().toISOString().split('T')[0];
                const curDate = AppState.selectedDate || AppState.currentDate || todayStr;
                if (curDate === todayStr) {
                    if (typeof refreshWorksheetAttendanceSilently === 'function') {
                        await refreshWorksheetAttendanceSilently();
                    } else if (typeof loadDailyWorksheet === 'function') {
                        await loadDailyWorksheet(false);
                    }
                }
            }

            if (data && data.success && !data.skipped) {
                // 2. If ZKTeco tab is currently active on screen, refresh its view
                if (typeof ZKTecoAtt !== 'undefined' && typeof ZKTecoAtt.loadLogs === 'function') {
                    ZKTecoAtt.loadLogs();
                    ZKTecoAtt.loadSettings();
                }
                // 3. If Live Attendance tab is currently active on screen, refresh live shift roster
                if (typeof loadLiveAttendance === 'function' && document.getElementById('tab-attendance')?.classList.contains('active')) {
                    loadLiveAttendance();
                }
            }
        } catch (e) {}
    }

    // Delay initial ping so critical page data loads first without contention;
    // run faster (5s) on Attendance/WorkSheet pages where live punches matter, 10s elsewhere
    const isPunchSensitivePage = !!(
        document.getElementById('tab-attendance')?.classList.contains('active') ||
        document.getElementById('tab-worksheet')?.classList.contains('active')
    );
    setTimeout(doHeartbeatPing, isPunchSensitivePage ? 5000 : 10000);
    // Recurring ping every 30s (server-side throttle safely respects interval & lock)
    _zktecoHeartbeatTimer = setInterval(doHeartbeatPing, 30000);
}

function updateLoginGreeting() {
    const titleEl = document.getElementById('login-greeting-title');
    if (!titleEl) return;
    const hour = new Date().getHours();
    if (hour >= 5 && hour < 12) {
        titleEl.textContent = 'Good morning, Superstar! ☀️';
    } else if (hour >= 12 && hour < 17) {
        titleEl.textContent = 'Good afternoon, Creator! 🚀';
    } else {
        titleEl.textContent = 'Welcome Back, Champion! ✨';
    }
}

function toggleLoginPasswordVisibility() {
    const passInput = document.getElementById('login-password');
    const eyeIcon = document.getElementById('login-password-eye-icon');
    if (!passInput) return;

    if (passInput.type === 'password') {
        passInput.type = 'text';
        if (eyeIcon) eyeIcon.textContent = '🙈';
    } else {
        passInput.type = 'password';
        if (eyeIcon) eyeIcon.textContent = '👁️';
    }
}

function populateEmailSelectors() {
    updateLoginGreeting();
    if (typeof populateTaskEmployeeFilter === 'function') {
        populateTaskEmployeeFilter();
    }
}

let selectedLoginWorkspace = (window.location.pathname.includes('hr.php')) ? 'hr' : 'digital';

function selectLoginWorkspace(ws) {
    selectedLoginWorkspace = ws;
    document.querySelectorAll('.login-dept-pill').forEach(pill => pill.classList.remove('active'));
    const targetPill = document.getElementById(`login-dept-pill-${ws}`);
    if (targetPill) targetPill.classList.add('active');
    const radio = document.getElementById(`login-ws-${ws}`);
    if (radio) radio.checked = true;
}

function togglePortalMenu() {
    const menu = document.getElementById('portal-dropdown-menu');
    if (menu) {
        menu.style.display = (menu.style.display === 'none' || !menu.style.display) ? 'flex' : 'none';
    }
}

function switchHodActiveDepartment(deptId, deptName) {
    const menu = document.getElementById('hod-dept-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const label = document.getElementById('current-active-dept-label');
    if (label) label.textContent = deptName;

    // Update active checkmarks in menu
    const menuItems = menu?.querySelectorAll('.portal-menu-item');
    if (menuItems) {
        menuItems.forEach(item => item.classList.remove('active'));
    }

    localStorage.setItem('active_hod_department_id', deptId);
    localStorage.setItem('active_hod_department_name', deptName);

    // Update Live Attendance Roster department filter if present
    const liveDeptFilter = document.getElementById('live-att-dept-filter');
    if (liveDeptFilter) {
        liveDeptFilter.value = deptId;
        if (typeof loadLiveAttendance === 'function') {
            loadLiveAttendance();
        }
    }

    // Update Timesheet Report filter if present
    const repDeptSelect = document.getElementById('report-dept-select');
    if (repDeptSelect) {
        repDeptSelect.value = (deptId === 'all') ? '' : deptId;
        if (typeof loadDetailedAttendanceReport === 'function') {
            loadDetailedAttendanceReport();
        }
    }

    // Update Duty Roster filter if present
    const rosterDeptSelect = document.getElementById('roster-dept-select');
    if (rosterDeptSelect) {
        rosterDeptSelect.value = (deptId === 'all') ? '' : deptId;
        if (typeof loadRosterGrid === 'function') {
            loadRosterGrid();
        }
    }

    // Update Staff Directory filter if present
    const empDeptFilter = document.getElementById('filter-dept');
    if (empDeptFilter) {
        empDeptFilter.value = (deptId === 'all') ? 'all' : deptId;
        if (typeof filterEmployees === 'function') {
            filterEmployees();
        }
    }

    // Notify any custom listeners
    window.dispatchEvent(new CustomEvent('departmentChanged', {
        detail: { department_id: deptId, department_name: deptName }
    }));

    if (typeof showToast === 'function') {
        showToast(`Switched active view to ${deptName}`, "info");
    }
}

// Global outside-click listener for portal dropdown
document.addEventListener('click', function(e) {
    const portalBtn = document.getElementById('portal-switcher-btn');
    const portalMenu = document.getElementById('portal-dropdown-menu');
    if (portalMenu && portalMenu.style.display !== 'none') {
        if (!portalMenu.contains(e.target) && !portalBtn?.contains(e.target)) {
            portalMenu.style.display = 'none';
        }
    }
});

async function handleLoginSubmit(e) {
    if (e) e.preventDefault();

    const email = document.getElementById('login-email')?.value.trim();
    const password = document.getElementById('login-password')?.value.trim();

    if (!email) {
        showToast("Email address is required.", "error");
        return;
    }
    if (!password) {
        showToast("Password is required.", "error");
        return;
    }

    try {
        const res = await fetch('api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login', email, password })
        });
        const data = await res.json();

        if (data.success && data.user) {
            AppState.currentUser = data.user;
            closeModal('login-modal');

            // Handle Remember My Email preference
            const rememberMe = document.getElementById('login-remember-me')?.checked;
            if (rememberMe) {
                localStorage.setItem('worksheet_remembered_email', email);
            } else {
                localStorage.removeItem('worksheet_remembered_email');
            }

            // Clear password field for security
            const passInput = document.getElementById('login-password');
            if (passInput) passInput.value = '';

            showToast(`Welcome back, ${data.user.name}!`, "success");

            // Redirect to appropriate workspace page if needed
            if (data.redirect_url) {
                window.location.href = data.redirect_url;
                return;
            }
            const isHrPage = window.location.pathname.includes('hr.php');
            if (selectedLoginWorkspace === 'hr' && !isHrPage) {
                window.location.href = 'hr.php';
                return;
            } else if (selectedLoginWorkspace === 'digital' && isHrPage) {
                window.location.href = 'index.php';
                return;
            }

            renderUserBar();
            loadUserData();
        } else {
            showToast(data.message || "Invalid credentials", "error");
        }
    } catch (err) {
        showToast("Login failed. Please verify MySQL database connection.", "error");
    }
}

async function handleLogout(e) {
    if (e) {
        e.preventDefault();
    }
    try {
        if (typeof saveLocalDraft === 'function') {
            saveLocalDraft();
        }
        if (typeof saveCurrentWorksheet === 'function') {
            await saveCurrentWorksheet(false, false);
        }
        await fetch('api/auth.php?action=logout');
    } catch (err) {}
    window.location.href = 'logout.php';
    return false;
}

function hasPermission(permKey) {
    if (!AppState.currentUser) return false;
    const r = (AppState.currentUser.role || '').toLowerCase();
    if (r === 'super_admin' || r === 'admin') return true;
    if (r === 'hod' || r === 'deputy_hod') {
        // HODs do not have global company-wide permissions
        if (permKey === 'can_manage_hr' || permKey === 'can_manage_all_departments') return false;
        return true;
    }
    return !!parseInt(AppState.currentUser[permKey] || 0);
}

function applyRoleBasedVisibility(user) {
    if (!user) return;
    const uRole = (user.role || '').toLowerCase();
    const isSuperAdmin = uRole === 'super_admin';
    const isItAdmin = uRole === 'it_admin';
    const isHod = uRole === 'hod' || uRole === 'deputy_hod' || uRole === 'admin';
    const isHr = !isItAdmin && (uRole === 'hr' || (user.department_name && user.department_name.toLowerCase().includes('hr')) || !!parseInt(user.can_manage_hr || 0)) && uRole !== 'hod';
    const canInspect = !isItAdmin && (isSuperAdmin || isHod || isHr || !!parseInt(user.can_inspect_sheets || 0));
    const canManage = isSuperAdmin || isHod || isHr || isItAdmin || !!parseInt(user.can_manage_employees || 0);
    const canAttendance = isSuperAdmin || isHod || isHr || isItAdmin || !!parseInt(user.can_view_attendance || 0);
    const canReports = !isItAdmin && (isSuperAdmin || isHod || isHr || !!parseInt(user.can_view_reports || 0));

    if (canInspect) {
        document.querySelectorAll('.admin-only').forEach(el => el.style.display = '');
        document.querySelectorAll('.employee-only').forEach(el => el.style.display = 'none');
    } else {
        document.querySelectorAll('.admin-only').forEach(el => el.style.display = 'none');
        document.querySelectorAll('.employee-only').forEach(el => el.style.display = '');
    }

    const hasAnyAdminAccess = canInspect || canAttendance || canManage || canReports;
    document.querySelectorAll('.sidebar-nav-group.admin-only').forEach(el => {
        el.style.display = hasAnyAdminAccess ? '' : 'none';
    });

    document.querySelectorAll('.nav-btn[data-tab="tab-attendance"]').forEach(el => el.style.display = canAttendance ? '' : 'none');
    document.querySelectorAll('.nav-btn[data-tab="tab-employees"]').forEach(el => el.style.display = canManage ? '' : 'none');
    document.querySelectorAll('.nav-btn[data-tab="tab-reports"]').forEach(el => el.style.display = canReports ? '' : 'none');
    document.querySelectorAll('.nav-btn[data-tab="tab-roster"]').forEach(el => el.style.display = (isSuperAdmin || isHod || isHr) ? '' : 'none');

    const uDept = (user.department_name || '').toLowerCase();
    const isGlobal = (uRole === 'super_admin' || uRole === 'admin');
    const isNews = uDept.includes('news');
    const isProg = uDept.includes('prog');
    const isDigital = uDept.includes('digital');
    const hasDispatchProg = !!parseInt(user.can_dispatch_programming || 0, 10);
    const hasDispatchNews = !!parseInt(user.can_dispatch_newsroom || 0, 10);

    const isDedicatedNewsroom = window.location.pathname.includes('newsroom');
    const isDedicatedProg = window.location.pathname.includes('programming');

    document.querySelectorAll('.nav-btn[data-tab="tab-newsroom"]').forEach(el => {
        el.style.display = (isDedicatedNewsroom || isGlobal || isHr || isNews || isDigital || hasDispatchNews) ? '' : 'none';
    });
    document.querySelectorAll('.nav-btn[data-tab="tab-programming"]').forEach(el => {
        el.style.display = (isDedicatedProg || isGlobal || isHr || isProg || isDigital || hasDispatchProg) ? '' : 'none';
    });

    const adminPortalSwitcher = document.querySelector('.portal-switcher-wrapper.admin-only');
    if (adminPortalSwitcher) {
        adminPortalSwitcher.style.display = isGlobal ? '' : 'none';
    }

    const hodSwitcher = document.getElementById('hod-dept-switcher-wrapper');
    if (hodSwitcher) {
        hodSwitcher.style.display = '';
    }
}

async function loadUserData(shouldLoadActiveTab = true) {
    if (!AppState.currentUser) return;

    applyRoleBasedVisibility(AppState.currentUser);

    const isSuperAdmin = AppState.currentUser.role === 'super_admin';
    const isItAdmin = AppState.currentUser.role === 'it_admin';
    const isHod = AppState.currentUser.role === 'hod' || AppState.currentUser.role === 'admin';
    const isHr = !isItAdmin && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || hasPermission('can_manage_hr')) && AppState.currentUser.role !== 'hod';
    const canInspect = !isItAdmin && (isSuperAdmin || isHod || isHr || hasPermission('can_inspect_sheets'));

    const urlParams = new URLSearchParams(window.location.search);
    const queryEmpId = urlParams.get('emp_id') || urlParams.get('employee_id');
    const queryDate = urlParams.get('date') || urlParams.get('sheet_date');

    let pendingEmpId = queryEmpId;
    let pendingDate = queryDate;
    try {
        if (!pendingEmpId) pendingEmpId = sessionStorage.getItem('pending_inspect_emp_id');
        if (!pendingDate) pendingDate = sessionStorage.getItem('pending_inspect_date');
        sessionStorage.removeItem('pending_inspect_emp_id');
        sessionStorage.removeItem('pending_inspect_date');
    } catch (e) {}

    if (pendingDate && /^\d{4}-\d{2}-\d{2}$/.test(pendingDate)) {
        AppState.selectedDate = pendingDate;
        document.querySelectorAll('.worksheet-date-input, #worksheet-date-picker').forEach(input => {
            input.value = pendingDate;
        });
    }

    if (canInspect) {
        const inspectable = getInspectableEmployees();

        if (pendingEmpId && inspectable.some(e => e.id == pendingEmpId)) {
            AppState.adminSelectedEmpId = parseInt(pendingEmpId, 10);
        } else if (AppState.adminSelectedEmpId && !inspectable.some(e => e.id == AppState.adminSelectedEmpId)) {
            AppState.adminSelectedEmpId = null;
        }

        if (!AppState.adminSelectedEmpId) {
            const firstStaff = inspectable.find(e => e.id !== AppState.currentUser.id && e.role !== 'super_admin');
            AppState.adminSelectedEmpId = firstStaff ? firstStaff.id : (inspectable[0] ? inspectable[0].id : AppState.currentUser.id);
        }

        populateAdminEmployeeSelector();
        if (typeof populateTaskEmployeeFilter === 'function') {
            populateTaskEmployeeFilter();
        }

        const adminSelect = document.getElementById('admin-employee-select');
        if (adminSelect && AppState.adminSelectedEmpId) adminSelect.value = AppState.adminSelectedEmpId;

        const currentSelectedEmp = inspectable.find(e => e.id == AppState.adminSelectedEmpId);
        const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
        if (selectedNameSpan && currentSelectedEmp) {
            selectedNameSpan.textContent = currentSelectedEmp.name + (currentSelectedEmp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
        }
    } else {
        AppState.adminSelectedEmpId = null;
    }

    if (shouldLoadActiveTab) {
        const activeTabId = getActiveTargetTabId();
        await navigateToTab(activeTabId, false);
    }

    // Asynchronously update badges without blocking UI rendering
    updateGlobalSidebarBadges();
}

let _badgesFetchInFlight = false;
let _badgesLastFetchTs = 0;

async function updateGlobalSidebarBadges(force = false) {
    const now = Date.now();
    if (_badgesFetchInFlight) return;
    if (!force && (now - _badgesLastFetchTs) < 2500) return;

    const setBadges = (els, count) => {
        const n = parseInt(count, 10) || 0;
        els.forEach(badge => {
            badge.textContent = n;
            badge.style.display = n > 0 ? 'inline-block' : 'none';
        });
    };

    const newsBadges = [document.getElementById('pending-news-badge'), document.getElementById('pending-news-badge-nr')].filter(Boolean);
    const progBadges = [document.getElementById('pending-programming-badge'), document.getElementById('pending-prog-badge-pg')].filter(Boolean);
    const freshBadges = Array.from(document.querySelectorAll('.pending-fresh-programs-badge'));
    const docBadges = Array.from(document.querySelectorAll('.pending-documentaries-badge'));
    const taskBadges = Array.from(document.querySelectorAll('#pending-task-badge'));
    const leaveBadges = Array.from(document.querySelectorAll('.pending-leaves-badge, #pending-leaves-badge'));
    const loanBadges = Array.from(document.querySelectorAll('.pending-loans-badge, #pending-loans-badge'));
    const punchBadges = Array.from(document.querySelectorAll('.pending-punch-badge, #pending-punch-badge'));

    const want = [];
    if (newsBadges.length > 0) want.push('newsroom');
    if (progBadges.length > 0) want.push('programming');
    if (freshBadges.length > 0) want.push('fresh_programs');
    if (docBadges.length > 0) want.push('documentaries');
    if (taskBadges.length > 0) want.push('tasks');
    if (leaveBadges.length > 0) want.push('leaves');
    if (loanBadges.length > 0) want.push('loans');
    if (punchBadges.length > 0) want.push('punches');

    if (want.length === 0) return;

    _badgesFetchInFlight = true;
    try {
        const res = await fetch(`api/badges.php?want=${encodeURIComponent(want.join(','))}`);
        const d = await res.json();
        if (d && d.success && d.badges) {
            _badgesLastFetchTs = Date.now();
            const b = d.badges;
            if (b.newsroom !== undefined) setBadges(newsBadges, b.newsroom);
            if (b.programming !== undefined) setBadges(progBadges, b.programming);
            if (b.fresh_programs !== undefined) setBadges(freshBadges, b.fresh_programs);
            if (b.documentaries !== undefined) setBadges(docBadges, b.documentaries);
            if (b.tasks !== undefined) setBadges(taskBadges, b.tasks);
            if (b.leaves !== undefined) setBadges(leaveBadges, b.leaves);
            if (b.loans !== undefined) setBadges(loanBadges, b.loans);
            if (b.punches !== undefined) setBadges(punchBadges, b.punches);
        }
    } catch (e) {
        // Silent fail for non-critical sidebar badges
    } finally {
        _badgesFetchInFlight = false;
    }
}

function getInspectableEmployees() {
    let list = (AppState.employees || []).filter(emp =>
        !emp.deleted_at &&
        emp.is_active != 0 &&
        emp.is_active !== '0' &&
        emp.can_login != 0 &&
        emp.can_login !== '0' &&
        emp.requires_worksheet != 0 &&
        emp.requires_worksheet !== '0'
    );
    const user = AppState.currentUser;
    if (!user) return list;

    const isGlobal = user.role === 'super_admin' || user.role === 'admin' || user.role === 'hr' || hasPermission('can_manage_hr');
    if (isGlobal) return list;

    if (user.role === 'hod' || hasPermission('can_inspect_sheets') || hasPermission('can_log_mistakes')) {
        const userDeptId = parseInt(user.department_id || 0, 10);
        const managedDeptIds = new Set();
        if (userDeptId > 0) managedDeptIds.add(userDeptId);

        // Include any department where user is HOD, and all child sub-departments of managed departments
        (AppState.departments || []).forEach(d => {
            const dId = parseInt(d.id, 10);
            const pId = parseInt(d.parent_id || 0, 10);
            const hId = parseInt(d.hod_id || 0, 10);
            if (hId === user.id) managedDeptIds.add(dId);
            if (pId > 0 && managedDeptIds.has(pId)) managedDeptIds.add(dId);
        });

        // Second pass for multi-tier sub-departments
        (AppState.departments || []).forEach(d => {
            const dId = parseInt(d.id, 10);
            const pId = parseInt(d.parent_id || 0, 10);
            if (pId > 0 && managedDeptIds.has(pId)) managedDeptIds.add(dId);
        });

        list = list.filter(emp => managedDeptIds.has(parseInt(emp.department_id || 0, 10)) || emp.id === user.id);
    }
    return list;
}

function populateAdminEmployeeSelector() {
    const select = document.getElementById('admin-employee-select');
    const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
    const inspectable = getInspectableEmployees();

    if (select) {
        select.innerHTML = '';
        inspectable.forEach(emp => {
            const opt = document.createElement('option');
            opt.value = emp.id;
            const deptTag = emp.department_name ? ` [${emp.department_name}]` : '';
            opt.textContent = emp.name + deptTag + (emp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
            if (AppState.adminSelectedEmpId == emp.id) {
                opt.selected = true;
            }
            select.appendChild(opt);
        });
    }

    renderAdminEmpDropdownList(inspectable);

    // Update selected employee label in dropdown button
    const currentSelectedEmp = inspectable.find(e => e.id == AppState.adminSelectedEmpId);
    if (selectedNameSpan && currentSelectedEmp) {
        selectedNameSpan.textContent = currentSelectedEmp.name + (currentSelectedEmp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
    }
}

function renderAdminEmpDropdownList(employees) {
    const list = document.getElementById('admin-emp-dropdown-list');
    if (!list) return;

    list.innerHTML = '';
    if (!employees || employees.length === 0) {
        list.innerHTML = '<div style="padding: 10px; text-align: center; color: var(--text-muted); font-size: 12px;">No employee found</div>';
        return;
    }

    employees.forEach(emp => {
        const isSelected = AppState.adminSelectedEmpId == emp.id;
        const isSelf = AppState.currentUser && emp.id === AppState.currentUser.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 6px 8px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectAdminEmpFromDropdown(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 24px; height: 24px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:24px;height:24px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 24px; height: 24px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        const roleBadge = isSelf 
            ? `<span style="font-size: 10px; background: rgba(59, 130, 246, 0.15); color: var(--primary); padding: 1px 6px; border-radius: 4px; font-weight: 700; margin-left: 6px;">My Sheet</span>`
            : '';

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.2; display: flex; align-items: center;">
                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(emp.name)}</span>
                    ${roleBadge}
                </div>
                <div style="font-size: 10.5px; color: var(--text-muted); font-weight: normal; display: flex; align-items: center; gap: 6px; margin-top: 1px;">
                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(emp.designation || 'Staff')}</span>
                </div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 12px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterAdminEmpDropdown(query) {
    const inspectable = getInspectableEmployees();
    const q = (query || '').trim().toLowerCase();
    if (!q) {
        renderAdminEmpDropdownList(inspectable);
        return;
    }
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const filtered = inspectable.filter(emp => {
        const name = (emp.name || '').toLowerCase();
        const team = (emp.team_name || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(emp.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return name.includes(q) || team.includes(q) || dept.includes(q) ||
               code.includes(q) || autoCode.includes(q) ||
               (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ));
    });
    renderAdminEmpDropdownList(filtered);
}

function toggleAdminEmpDropdown() {
    const menu = document.getElementById('admin-emp-dropdown-menu');
    const input = document.getElementById('admin-emp-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            filterAdminEmpDropdown('');
            setTimeout(() => input.focus(), 60);
        }
    }
}

async function selectAdminEmpFromDropdown(empId) {
    const menu = document.getElementById('admin-emp-dropdown-menu');
    if (menu) menu.style.display = 'none';

    if (AppState.adminSelectedEmpId === parseInt(empId)) return;

    if (typeof flushPendingAutoSave === 'function') {
        try {
            await flushPendingAutoSave();
        } catch (e) {}
    }

    const inspectable = getInspectableEmployees();
    const currentSelectedEmp = inspectable.find(e => e.id == empId);
    if (!currentSelectedEmp && AppState.currentUser && AppState.currentUser.role === 'hod') {
        showToast("HOD can only switch to employees within their own department.", "warning");
        return;
    }

    AppState.adminSelectedEmpId = parseInt(empId);

    const select = document.getElementById('admin-employee-select');
    if (select) select.value = empId;

    const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
    if (selectedNameSpan && currentSelectedEmp) {
        selectedNameSpan.textContent = currentSelectedEmp.name + (currentSelectedEmp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
    }

    renderAdminEmpDropdownList(inspectable);
    AppState.isLoadingSheet = true;
    try {
        await loadDailyWorksheet();
    } finally {
        AppState.isLoadingSheet = false;
    }
}

// Global click outside listener to auto-close dropdown
document.addEventListener('click', (e) => {
    const adminWrapper = document.getElementById('admin-emp-search-wrapper');
    const adminMenu = document.getElementById('admin-emp-dropdown-menu');
    if (adminWrapper && adminMenu && !adminWrapper.contains(e.target)) {
        adminMenu.style.display = 'none';
    }

    const repAttWrapper = document.getElementById('rep-att-emp-search-wrapper');
    const repAttMenu = document.getElementById('rep-att-emp-dropdown-menu');
    if (repAttWrapper && repAttMenu && !repAttWrapper.contains(e.target)) {
        repAttMenu.style.display = 'none';
    }

    const taskWrapper = document.getElementById('task-emp-search-wrapper');
    const taskMenu = document.getElementById('task-emp-dropdown-menu');
    if (taskWrapper && taskMenu && !taskWrapper.contains(e.target)) {
        taskMenu.style.display = 'none';
    }

    const loginWrapper = document.getElementById('login-emp-search-wrapper');
    const loginMenu = document.getElementById('login-emp-dropdown-menu');
    if (loginWrapper && loginMenu && !loginWrapper.contains(e.target)) {
        loginMenu.style.display = 'none';
    }

    const portalMenu = document.getElementById('portal-dropdown-menu');
    const portalBtn = document.getElementById('portal-switcher-btn');
    if (portalMenu && portalMenu.style.display !== 'none' && !portalMenu.contains(e.target) && !portalBtn?.contains(e.target)) {
        portalMenu.style.display = 'none';
    }
});

function renderUserBar() {
    const user = AppState.currentUser;
    if (!user) return;

    const roleLabels = {
        super_admin: 'SUPER ADMIN',
        admin: 'SUPER ADMIN',
        hr: 'HR MANAGER',
        it_admin: 'IT & SYSTEMS ADMIN',
        hod: 'HOD / MANAGER',
        deputy_hod: 'DEPUTY HOD',
        shift_supervisor: 'SHIFT SUPERVISOR',
        team_lead: 'TEAM LEAD',
        coordinator: 'COORDINATOR',
        quality_auditor: 'QUALITY AUDITOR',
        employee: 'STAFF MEMBER'
    };

    const roleTitle = roleLabels[user.role] || (user.role ? user.role.toUpperCase() : 'STAFF');
    const isSuperAdminRole = (user.role === 'super_admin' || user.role === 'admin');
    const desigClean = (user.designation || '').trim();
    document.getElementById('nav-user-name').textContent = user.name;
    const navRoleEl = document.getElementById('nav-user-role');
    if (navRoleEl) {
        navRoleEl.textContent = isSuperAdminRole
            ? 'Super Admin'
            : (desigClean || roleTitle);
        navRoleEl.title = desigClean || roleTitle;
        navRoleEl.className = `user-role-tag ${user.role}`;
    }

    const navAvatar = document.getElementById('nav-user-avatar');
    if (navAvatar) {
        if (user.avatar) {
            navAvatar.innerHTML = `<img src="${escapeHtml(user.avatar)}" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;" alt="${escapeHtml(user.name)}" onerror="this.outerHTML='${escapeHtml(user.name.charAt(0).toUpperCase())}';">`;
        } else {
            navAvatar.textContent = user.name.charAt(0).toUpperCase();
        }
    }

    // Dynamic Tab & Section Labeling
    const mainNavIcon = document.getElementById('main-nav-tab-icon');
    const navTabLabel = document.getElementById('main-nav-tab-label');
    const tasksNavIcon = document.getElementById('tasks-nav-tab-icon');
    const tasksNavLabel = document.getElementById('tasks-nav-tab-label');
    const wsHeading = document.getElementById('worksheet-title-heading');
    const wsDesc = document.getElementById('worksheet-title-desc');
    const sideHeading = document.getElementById('sidebar-tasks-heading');
    const sideDesc = document.getElementById('sidebar-tasks-desc');
    const tasksPageTitle = document.getElementById('tasks-page-title');
    const tasksPageDesc = document.getElementById('tasks-page-desc');

    const canInspect = hasPermission('can_inspect_sheets');
    const canAssign = user.role === 'admin' || hasPermission('can_assign_tasks');

    if (user.role === 'admin' || user.role === 'super_admin' || canInspect) {
        if (mainNavIcon) mainNavIcon.textContent = '📝';
        if (navTabLabel) navTabLabel.textContent = 'WorkSheets';
        if (wsHeading) wsHeading.textContent = 'Employee Worksheet Inspector & Live Editor';
        if (wsDesc) wsDesc.textContent = 'Reviewing, editing, and managing daily work entries for team members.';
        if (sideHeading) sideHeading.textContent = '🎯 Team Tasks & Quick Actions';
        if (sideDesc) sideDesc.textContent = 'Monitor team tasks or assign new tasks to creators.';
    } else {
        if (mainNavIcon) mainNavIcon.textContent = '📝';
        if (navTabLabel) navTabLabel.textContent = 'WorkSheets';
        if (wsHeading) wsHeading.textContent = 'Hourly Work Log Sheet';
        if (wsDesc) wsDesc.textContent = 'Record your work batches, content types, departments, and links.';
        if (sideHeading) sideHeading.textContent = '🎯 My Assigned Tasks';
        if (sideDesc) sideDesc.textContent = 'Tasks assigned exclusively to you. Click "+ Add to Sheet" when done.';
    }

    if (canAssign) {
        if (tasksNavIcon) tasksNavIcon.textContent = '🎯';
        if (tasksNavLabel) tasksNavLabel.textContent = 'Assign Task';
        if (tasksPageTitle) tasksPageTitle.textContent = '🎯 Assign Task Command Center';
        if (tasksPageDesc) tasksPageDesc.textContent = 'Assign specific tasks to individual team members, filter by status, and monitor real-time completion.';
    } else {
        if (tasksNavIcon) tasksNavIcon.textContent = '🎯';
        if (tasksNavLabel) tasksNavLabel.textContent = 'Assigned Tasks';
        if (tasksPageTitle) tasksPageTitle.textContent = '🎯 My Assigned Tasks';
        if (tasksPageDesc) tasksPageDesc.textContent = 'View your assigned tasks, access project paths/links, and track completion.';
    }

    // User Badge Interactivity: Opens My Profile & Settings for all users
    const userBadge = document.getElementById('nav-user-badge');
    if (userBadge) {
        userBadge.style.cursor = 'pointer';
        userBadge.title = 'Click to edit your profile, photo & settings';
    }

    // Sheet Hero Info
    const heroName = document.getElementById('hero-emp-name');
    if (heroName) heroName.textContent = user.name;

    const heroMeta = document.getElementById('hero-emp-meta');
    if (heroMeta) {
        const desig = (user.designation || 'Staff').trim();
        const dept = (user.department_name || '').trim();
        const parts = [desig];
        if (dept && dept.toLowerCase() !== desig.toLowerCase()) parts.push(dept);
        heroMeta.textContent = parts.join(' • ');
    }

    const heroAvatar = document.getElementById('hero-profile-avatar');
    if (heroAvatar) {
        if (user.avatar) {
            heroAvatar.innerHTML = `<img src="${escapeHtml(user.avatar)}" style="width: 100%; height: 100%; object-fit: cover;" alt="${escapeHtml(user.name)}" onerror="this.outerHTML='<span>${escapeHtml(user.name.charAt(0).toUpperCase())}</span>';">`;
        } else {
            heroAvatar.innerHTML = `<span>${escapeHtml(user.name.charAt(0).toUpperCase())}</span>`;
        }
    }
}

function handleUserBadgeClick() {
    if (typeof openMyProfileModal === 'function') {
        openMyProfileModal();
    }
}

function handleAdminSelectEmployee(empId) {
    const inspectable = getInspectableEmployees();
    const currentSelectedEmp = inspectable.find(e => e.id == empId);
    if (!currentSelectedEmp && AppState.currentUser && AppState.currentUser.role === 'hod') {
        showToast("HOD can only switch to employees within their own department.", "warning");
        return;
    }
    AppState.adminSelectedEmpId = parseInt(empId);
    const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
    if (selectedNameSpan && currentSelectedEmp) {
        selectedNameSpan.textContent = currentSelectedEmp.name + (currentSelectedEmp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
    }
    loadDailyWorksheet();
}

// Seamless one-click inspection from Attendance, Reports, Roster & Dashboard
function inspectEmployeeWorksheet(empId, date = null) {
    if (!empId) return;

    // Check if target worksheet tab/container exists on the current page (e.g. index.php)
    const worksheetTab = document.getElementById('tab-worksheet');

    if (!worksheetTab) {
        // We are on a standalone page (e.g. attendance.php, roster.php, reports.php, hr.php)
        try {
            sessionStorage.setItem('pending_inspect_emp_id', String(empId));
            if (date) {
                sessionStorage.setItem('pending_inspect_date', String(date));
            }
        } catch (e) {}

        let destUrl = `index.php?emp_id=${encodeURIComponent(empId)}`;
        if (date) {
            destUrl += `&date=${encodeURIComponent(date)}`;
        }
        destUrl += '#worksheet';
        window.location.href = destUrl;
        return;
    }

    // We are on index.php (the worksheet page)
    if (date) {
        AppState.selectedDate = date;
        document.querySelectorAll('.worksheet-date-input, #worksheet-date-picker').forEach(input => {
            input.value = date;
        });
    }

    AppState.adminSelectedEmpId = parseInt(empId, 10);
    const adminSelect = document.getElementById('admin-employee-select');
    if (adminSelect) adminSelect.value = empId;

    const inspectable = typeof getInspectableEmployees === 'function' ? getInspectableEmployees() : [];
    const currentSelectedEmp = inspectable.find(e => e.id == empId);
    const selectedNameSpan = document.getElementById('admin-emp-dropdown-selected-name');
    if (selectedNameSpan && currentSelectedEmp) {
        selectedNameSpan.textContent = currentSelectedEmp.name + (currentSelectedEmp.id === AppState.currentUser?.id ? ' (My Sheet)' : '');
    }

    navigateToTab('tab-worksheet', true);
    if (typeof loadDailyWorksheet === 'function') {
        loadDailyWorksheet();
    }

    // Smooth scroll to the live inspector
    setTimeout(() => {
        const inspector = document.getElementById('admin-inspector-header-container');
        if (inspector) {
            inspector.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }, 150);
}
window.inspectEmployeeWorksheet = inspectEmployeeWorksheet;


function toggleMobileSidebar() {
    document.body.classList.toggle('sidebar-open');
}

function closeMobileSidebar() {
    document.body.classList.remove('sidebar-open');
}

const PAGE_ROUTE_MAP = {
    'tab-worksheet': 'index.php',
    'tab-tasks': 'tasks.php',
    'tab-newsroom': 'newsroom.php',
    'tab-programming': 'programming.php',
    'tab-attendance': 'attendance.php',
    'tab-employees': 'employees.php',
    'tab-roster': 'roster.php',
    'tab-reports': 'reports.php',
    'tab-hr': 'hr.php',
    'tab-hr-leaves': 'leaves.php',
    'tab-leaves': 'leaves.php',
    'tab-hr-punch-corrections': 'punch_corrections.php',
    'tab-punch-corrections': 'punch_corrections.php',
    'tab-hr-loans': 'loans.php',
    'tab-loans': 'loans.php',
    'tab-hr-claims': 'claims.php',
    'tab-claims': 'claims.php',
    'tab-hr-notices': 'notices.php',
    'tab-notices': 'notices.php',
    'tab-hr-fines': 'fines.php',
    'tab-fines': 'fines.php',
    'tab-hr-payroll': 'payroll.php',
    'tab-payroll': 'payroll.php'
};

// Tab Navigation & URL Hash Routing
async function navigateToTab(tabId, updateHash = true) {
    if (AppState.currentUser) {
        const uRole = (AppState.currentUser.role || '').toLowerCase();
        const uDept = (AppState.currentUser.department_name || '').toLowerCase();
        const isGlobal = (uRole === 'super_admin' || uRole === 'admin');
        const isNews = uDept.includes('news');
        const isProg = uDept.includes('prog');
        const hasDispatchProg = !!parseInt(AppState.currentUser.can_dispatch_programming || 0, 10);
        const hasDispatchNews = !!parseInt(AppState.currentUser.can_dispatch_newsroom || 0, 10);

        if (tabId === 'tab-programming' && !isGlobal && isNews && !hasDispatchProg) {
            showToast("Programming Handover is not accessible to News Room.", "warning");
            navigateToTab('tab-newsroom', true);
            return;
        }
        if (tabId === 'tab-newsroom' && !isGlobal && isProg && !hasDispatchNews) {
            showToast("News Handover is not accessible to Programming.", "warning");
            navigateToTab('tab-programming', true);
            return;
        }
    }

    const normalizedTabId = tabId.startsWith('tab-') ? tabId : ('tab-' + tabId);
    const targetSection = document.getElementById(tabId) || document.getElementById(normalizedTabId);
    if (!targetSection) {
        const dest = PAGE_ROUTE_MAP[tabId] || PAGE_ROUTE_MAP[normalizedTabId];
        if (dest) {
            window.location.href = dest;
        }
        return;
    }

    closeMobileSidebar();

    const tabButtons = document.querySelectorAll('.nav-btn');
    tabButtons.forEach(b => {
        if (b.getAttribute('data-tab') === tabId) {
            b.classList.add('active');
            if (updateHash) {
                const route = b.getAttribute('data-route') || tabId.replace('tab-', '');
                history.replaceState(null, '', `#${route}`);
            }
        } else {
            b.classList.remove('active');
        }
    });

    document.querySelectorAll('.tab-section').forEach(sec => sec.classList.remove('active'));
    targetSection.classList.add('active');

    if (tabId === 'tab-worksheet') {
        if (typeof loadDailyWorksheet === 'function' && !AppState.isLoadingSheet) {
            await loadDailyWorksheet();
        }
    } else if (tabId === 'tab-reports') {
        loadReports();
    } else if (tabId === 'tab-roster') {
        if (typeof loadDutyRoster === 'function') loadDutyRoster();
    } else if (tabId === 'tab-attendance') {
        loadLiveAttendance();
    } else if (tabId === 'tab-hr') {
        if (typeof loadHrDashboard === 'function') loadHrDashboard();
    } else if (tabId === 'tab-hr-leaves') {
        if (typeof loadHrLeaves === 'function') loadHrLeaves();
    } else if (tabId === 'tab-hr-punch-corrections') {
        if (typeof loadHrPunchCorrections === 'function') loadHrPunchCorrections();
    } else if (tabId === 'tab-hr-loans') {
        if (typeof loadHrLoans === 'function') loadHrLoans();
    } else if (tabId === 'tab-hr-claims') {
        if (typeof loadHrClaims === 'function') loadHrClaims();
    } else if (tabId === 'tab-hr-notices') {
        if (typeof loadHrNotices === 'function') loadHrNotices();
    } else if (tabId === 'tab-hr-fines') {
        if (typeof refreshDisciplinaryCenter === 'function') refreshDisciplinaryCenter();
        else if (typeof loadHrFines === 'function') loadHrFines();
    } else if (tabId === 'tab-hr-payroll') {
        if (typeof loadHrPayroll === 'function') loadHrPayroll();
    } else if (tabId === 'tab-employees') {
        loadEmployeeDirectory();
    } else if (tabId === 'tab-tasks') {
        loadAssignedTasks();
    } else if (tabId === 'tab-newsroom') {
        if (typeof initNewsroomModule === 'function') initNewsroomModule();
        else if (typeof loadNewsroomDispatches === 'function') loadNewsroomDispatches();
    } else if (tabId === 'tab-programming') {
        if (typeof initProgrammingModule === 'function') initProgrammingModule();
        else if (typeof loadProgrammingDispatches === 'function') loadProgrammingDispatches();
    }
}

function getActiveTargetTabId() {
    const hash = window.location.hash.replace('#', '').trim();
    if (hash) {
        const matchedBtn = document.querySelector(`.nav-btn[data-route="${hash}"]`) || document.querySelector(`.nav-btn[data-tab="tab-${hash}"]`);
        if (matchedBtn) {
            return matchedBtn.getAttribute('data-tab');
        }
        const directSection = document.getElementById(`tab-${hash}`) || document.getElementById(hash);
        if (directSection && directSection.classList.contains('tab-section')) {
            return directSection.id;
        }
    }

    // Default: activate whichever tab button has .active on page render
    const defaultActiveBtn = document.querySelector('.nav-btn.active');
    if (defaultActiveBtn && defaultActiveBtn.getAttribute('data-tab')) {
        return defaultActiveBtn.getAttribute('data-tab');
    }

    const activeSection = document.querySelector('.tab-section.active');
    return activeSection ? activeSection.id : 'tab-worksheet';
}

function setupTabNavigation() {
    const tabButtons = document.querySelectorAll('.nav-btn');
    tabButtons.forEach(btn => {
        btn.addEventListener('click', (e) => {
            closeMobileSidebar();

            // Allow native behavior for modifier keys (Ctrl/Cmd/middle click for new tab)
            if (e.ctrlKey || e.metaKey || e.button === 1) return;

            const targetTab = btn.getAttribute('data-tab');
            const href = btn.getAttribute('href');

            // If the link has an explicit page URL that is different from current page, follow the URL!
            if (href && !href.startsWith('#')) {
                const currentFile = (window.location.pathname.split('/').pop() || 'index.php').split('?')[0];
                const targetFile = href.split('#')[0].split('?')[0];
                if (targetFile && targetFile !== currentFile) {
                    return; // Let browser follow href natively to the dedicated page!
                }
            }

            // If the target section exists in the current page DOM, switch smoothly without full reload
            if (targetTab) {
                const targetSection = document.getElementById(targetTab);
                if (targetSection) {
                    e.preventDefault();
                    navigateToTab(targetTab, true);
                    return;
                }
            }

            // If target is not on current page, allow standard link navigation or route using PAGE_ROUTE_MAP
            if (href && !href.startsWith('#')) {
                return; // Let browser follow href natively
            }

            if (targetTab && PAGE_ROUTE_MAP[targetTab]) {
                e.preventDefault();
                window.location.href = PAGE_ROUTE_MAP[targetTab];
            }
        });
    });

    // Auto-redirect if a hash was opened on a page that doesn't contain that section
    const hash = window.location.hash.replace('#', '').trim();
    if (hash) {
        const hashTargetId = `tab-${hash}`;
        const hrHashTargetId = `tab-hr-${hash}`;
        const targetSection = document.getElementById(hashTargetId) || document.getElementById(hrHashTargetId) || document.getElementById(hash);
        const routeDest = PAGE_ROUTE_MAP[hashTargetId] || PAGE_ROUTE_MAP[hrHashTargetId];
        if (!targetSection && routeDest) {
            window.location.replace(routeDest);
            return;
        }
    }

    // Handle browser hash navigation (initial load & back/forward history)
    function handleHashChange() {
        const targetTabId = getActiveTargetTabId();
        if (targetTabId) {
            navigateToTab(targetTabId, false);
        }
    }

    window.addEventListener('hashchange', handleHashChange);
    // Initial check on load
    handleHashChange();
}

let currentModalZIndex = 10000;
const activeModalStack = [];

function openModal(id) {
    const m = document.getElementById(id);
    if (!m) return;

    // Teleport modal to document.body so it is never trapped inside transformed or contained parent containers
    if (m.parentElement !== document.body) {
        document.body.appendChild(m);
    }

    currentModalZIndex += 10;
    m.style.zIndex = currentModalZIndex;
    m.classList.add('active');
    if (!activeModalStack.includes(id)) {
        activeModalStack.push(id);
    }
    document.body.classList.add('modal-open');
}

function closeModal(id) {
    const m = document.getElementById(id);
    if (!m) return;

    m.classList.remove('active');
    const idx = activeModalStack.indexOf(id);
    if (idx !== -1) {
        activeModalStack.splice(idx, 1);
    }
    if (activeModalStack.length === 0) {
        currentModalZIndex = 10000;
        document.body.classList.remove('modal-open');
    }
    setTimeout(() => {
        if (!m.classList.contains('active')) {
            m.style.zIndex = '';
        }
    }, 250);
}

function parseDateTime(dateStr, timeStr) {
    if (!dateStr || !timeStr) return null;
    let d = new Date(`${dateStr} ${timeStr}`);
    if (!isNaN(d.getTime())) return d;
    
    // Parse manual formats like 'HH:mm:ss', 'HH:mm', 'hh:mm A', etc.
    const match = timeStr.trim().match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)?$/i);
    if (match) {
        let [_, hour, minute, second, meridiem] = match;
        hour = parseInt(hour, 10);
        minute = parseInt(minute, 10);
        second = second ? parseInt(second, 10) : 0;
        if (meridiem) {
            if (meridiem.toUpperCase() === 'PM' && hour < 12) hour += 12;
            if (meridiem.toUpperCase() === 'AM' && hour === 12) hour = 0;
        }
        const [y, m, day] = dateStr.split('-').map(n => parseInt(n, 10));
        return new Date(y, m - 1, day, hour, minute, second);
    }
    return null;
}

function startLiveTimer(initialSeconds = 0, checkInTimeStr = null, shiftDateStr = null) {
    stopLiveTimer();
    
    let startTimestamp = null;
    if (shiftDateStr && checkInTimeStr) {
        const inDate = parseDateTime(shiftDateStr, checkInTimeStr);
        if (inDate && !isNaN(inDate.getTime())) {
            startTimestamp = inDate.getTime();
        }
    }
    
    if (!startTimestamp) {
        startTimestamp = Date.now() - (Math.max(0, initialSeconds) * 1000);
    }
    
    AppState.timerStartTimestamp = startTimestamp;

    const tick = () => {
        if (!AppState.timerStartTimestamp) return;
        const now = Date.now();
        const elapsed = Math.max(0, Math.floor((now - AppState.timerStartTimestamp) / 1000));
        AppState.elapsedSeconds = elapsed;
        const formatted = formatDuration(elapsed);
        const timerElem = document.getElementById('duty-timer-digits');
        if (timerElem) {
            timerElem.textContent = formatted;
        }
        const adminTimerElem = document.getElementById('admin-emp-duty-hours');
        if (adminTimerElem) {
            adminTimerElem.textContent = formatted;
        }
    };

    tick();
    AppState.timerInterval = setInterval(tick, 1000);
}

function stopLiveTimer() {
    if (AppState.timerInterval) {
        clearInterval(AppState.timerInterval);
        AppState.timerInterval = null;
    }
    AppState.timerStartTimestamp = null;
}

// Auto-resync timer immediately when switching tabs or focusing window
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && AppState.timerStartTimestamp) {
        const now = Date.now();
        const elapsed = Math.max(0, Math.floor((now - AppState.timerStartTimestamp) / 1000));
        AppState.elapsedSeconds = elapsed;
        const formatted = formatDuration(elapsed);
        const timerElem = document.getElementById('duty-timer-digits');
        if (timerElem) {
            timerElem.textContent = formatted;
        }
        const adminTimerElem = document.getElementById('admin-emp-duty-hours');
        if (adminTimerElem) {
            adminTimerElem.textContent = formatted;
        }
    }
});

window.addEventListener('focus', () => {
    if (AppState.timerStartTimestamp) {
        const now = Date.now();
        const elapsed = Math.max(0, Math.floor((now - AppState.timerStartTimestamp) / 1000));
        AppState.elapsedSeconds = elapsed;
        const formatted = formatDuration(elapsed);
        const timerElem = document.getElementById('duty-timer-digits');
        if (timerElem) {
            timerElem.textContent = formatted;
        }
        const adminTimerElem = document.getElementById('admin-emp-duty-hours');
        if (adminTimerElem) {
            adminTimerElem.textContent = formatted;
        }
    }
});

function closeAccountMenu() {
    const pop = document.getElementById('sb-account-popover');
    const trig = document.getElementById('nav-user-badge');
    if (pop) pop.style.display = 'none';
    if (trig) {
        trig.classList.remove('is-open');
        trig.setAttribute('aria-expanded', 'false');
    }
}

function toggleAccountMenu(ev) {
    if (ev) ev.stopPropagation();
    const pop = document.getElementById('sb-account-popover');
    const trig = document.getElementById('nav-user-badge');
    if (!pop || !trig) return;

    const isOpen = pop.style.display === 'block';
    if (isOpen) {
        closeAccountMenu();
        return;
    }

    if (pop.parentElement !== document.body) {
        document.body.appendChild(pop);
    }

    trig.classList.add('is-open');
    trig.setAttribute('aria-expanded', 'true');
    pop.style.visibility = 'hidden';
    pop.style.display = 'block';

    const rect = trig.getBoundingClientRect();
    const popW = Math.max(rect.width, 215);
    pop.style.width = `${Math.round(popW)}px`;
    const popH = pop.offsetHeight || 140;
    const vpW = window.innerWidth || document.documentElement.clientWidth;

    let top = rect.top - popH - 8;
    if (top < 12) top = rect.bottom + 8;
    let left = rect.left;
    if (left + popW > vpW - 12) left = Math.max(12, vpW - popW - 12);

    pop.style.top = `${Math.round(top)}px`;
    pop.style.left = `${Math.round(left)}px`;
    pop.style.visibility = 'visible';

    if (!window._sbAccountMenuBound) {
        window._sbAccountMenuBound = true;
        document.addEventListener('click', (e) => {
            const p = document.getElementById('sb-account-popover');
            if (!p || p.style.display !== 'block') return;
            if (!p.contains(e.target) && !e.target.closest('#nav-user-badge')) {
                closeAccountMenu();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAccountMenu();
        });
        window.addEventListener('resize', closeAccountMenu);
    }
}

function applyTheme(theme) {
    document.body.setAttribute('data-theme', theme);
    localStorage.setItem('worksheet_theme', theme);
    
    const isDark = theme === 'dark';
    const themeIcon = isDark ? '☀️' : '🌙';
    const themeBtn = document.getElementById('theme-toggle-btn');
    if (themeBtn) {
        const iconSpan = themeBtn.querySelector('.theme-icon');
        const labelSpan = themeBtn.querySelector('.theme-label');
        const pillSpan = document.getElementById('sb-theme-pill');
        if (themeBtn.classList.contains('sb-acct-item')) {
            if (iconSpan) {
                iconSpan.innerHTML = isDark
                    ? '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>'
                    : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
            }
            if (labelSpan) labelSpan.textContent = 'Dark Mode';
            if (pillSpan) {
                pillSpan.textContent = isDark ? 'On' : 'Off';
                pillSpan.classList.toggle('is-on', isDark);
            }
        } else {
            const themeLabel = isDark ? 'Light' : 'Dark';
            if (iconSpan) iconSpan.textContent = themeIcon;
            if (labelSpan) labelSpan.textContent = themeLabel;
            if (!iconSpan && !labelSpan) themeBtn.textContent = themeIcon;
        }
    }
    
    document.querySelectorAll('.theme-icon-indicator').forEach(el => {
        el.textContent = themeIcon;
    });
}

function toggleThemeQuick() {
    const currentTheme = document.body.getAttribute('data-theme') || 'light';
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    applyTheme(newTheme);
}

document.addEventListener('DOMContentLoaded', () => {
    // Ensure Light Mode by default unless user prefers dark
    const savedTheme = localStorage.getItem('worksheet_theme') || 'light';
    applyTheme(savedTheme);

    const themeBtn = document.getElementById('theme-toggle-btn');
    if (themeBtn) {
        themeBtn.addEventListener('click', toggleThemeQuick);
    }

    initApp();

    const dateInput = document.getElementById('worksheet-date-picker');
    if (dateInput) {
        dateInput.value = AppState.selectedDate;
        dateInput.addEventListener('change', (e) => {
            AppState.selectedDate = e.target.value;
            loadDailyWorksheet();
        });
    }

    // Keep session alive and refresh sidebar queue badges periodically (every 30s)
    setInterval(async () => {
        if (AppState.currentUser) {
            try {
                await fetch('api/auth.php?action=current_user');
            } catch (e) {}
            updateGlobalSidebarBadges();
        }
    }, 30000);

    // Save offline draft on window close / tab navigation
    window.addEventListener('beforeunload', () => {
        if (typeof saveLocalDraft === 'function') {
            saveLocalDraft();
        }
    });
});

// ==========================================================================
// Executive Hover Preview Reader (for Title, Remarks, and Long Cells)
// ==========================================================================
(function() {
    let previewCard = null;
    let showTimeout = null;
    let hideTimeout = null;
    let currentTrigger = null;

    function getOrCreateCard() {
        if (!previewCard) {
            previewCard = document.getElementById('app-hover-preview-card');
            if (!previewCard) {
                previewCard = document.createElement('div');
                previewCard.id = 'app-hover-preview-card';
                previewCard.innerHTML = `
                    <div class="preview-card-header">
                        <span class="preview-card-title" id="preview-card-title">📖 PREVIEW</span>
                        <button type="button" class="preview-card-copy-btn" id="preview-card-copy-btn" title="Copy full text to clipboard">
                            📋 Copy
                        </button>
                    </div>
                    <div class="preview-card-body" id="preview-card-body"></div>
                    <div class="preview-card-hint">
                        <span>💡 Full details</span>
                        <span id="preview-card-length" style="font-family: monospace; font-size: 10px;"></span>
                    </div>
                `;
                document.body.appendChild(previewCard);

                const copyBtn = previewCard.querySelector('#preview-card-copy-btn');
                if (copyBtn) {
                    copyBtn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        const body = previewCard.querySelector('#preview-card-body');
                        if (body && body.textContent) {
                            safeCopyToClipboard(body.textContent).then(() => {
                                copyBtn.innerHTML = '✅ Copied!';
                                copyBtn.style.background = 'rgba(22, 163, 74, 0.85)';
                                setTimeout(() => {
                                    copyBtn.innerHTML = '📋 Copy';
                                    copyBtn.style.background = '';
                                }, 1500);
                            });
                        }
                    });
                }

                previewCard.addEventListener('mouseenter', () => {
                    clearTimeout(hideTimeout);
                });
                previewCard.addEventListener('mouseleave', () => {
                    hidePreview();
                });
            }
        }
        return previewCard;
    }

    function showPreview(triggerEl) {
        currentTrigger = triggerEl;
        const text = triggerEl.getAttribute('data-preview-text') || '';
        const header = triggerEl.getAttribute('data-preview-header') || '📖 PREVIEW';
        const isHtml = triggerEl.getAttribute('data-preview-html') === 'true';
        if (!text || text.trim() === '' || text === '—') return;

        const card = getOrCreateCard();
        const titleEl = card.querySelector('#preview-card-title');
        const bodyEl = card.querySelector('#preview-card-body');
        const lenEl = card.querySelector('#preview-card-length');
        const copyBtn = card.querySelector('#preview-card-copy-btn');
        const hintEl = card.querySelector('.preview-card-hint');

        titleEl.textContent = header;

        if (isHtml) {
            bodyEl.classList.add('has-html');
            bodyEl.innerHTML = text;
            if (copyBtn) copyBtn.style.display = 'none';
            if (hintEl) hintEl.style.display = 'none';
        } else {
            bodyEl.classList.remove('has-html');
            bodyEl.textContent = text;
            if (copyBtn) copyBtn.style.display = 'inline-flex';
            if (hintEl) {
                hintEl.style.display = 'flex';
                lenEl.textContent = `${text.length} chars`;
            }
        }

        const rect = triggerEl.getBoundingClientRect();
        card.style.display = 'block';
        card.style.left = '-9999px';
        card.style.top = '-9999px';
        card.classList.add('is-visible');

        const cardRect = card.getBoundingClientRect();
        const cardWidth = cardRect.width;
        const cardHeight = cardRect.height;

        let left = rect.left + (rect.width / 2) - (cardWidth / 2);
        left = Math.max(12, Math.min(left, window.innerWidth - cardWidth - 16));

        let top = rect.top - cardHeight - 8;
        if (top < 12) {
            top = rect.bottom + 8;
        }
        if (top + cardHeight > window.innerHeight - 12) {
            top = Math.max(12, window.innerHeight - cardHeight - 12);
        }

        card.style.left = `${Math.round(left)}px`;
        card.style.top = `${Math.round(top)}px`;
    }

    function hidePreview() {
        clearTimeout(showTimeout);
        clearTimeout(hideTimeout);
        if (previewCard) {
            previewCard.classList.remove('is-visible');
        }
        currentTrigger = null;
    }

    document.addEventListener('mouseover', function(e) {
        const trigger = e.target.closest('.hover-preview-trigger');
        if (trigger) {
            clearTimeout(hideTimeout);
            clearTimeout(showTimeout);
            showTimeout = setTimeout(() => {
                showPreview(trigger);
            }, 80);
        }
    });

    document.addEventListener('mouseout', function(e) {
        const trigger = e.target.closest('.hover-preview-trigger');
        if (trigger) {
            clearTimeout(showTimeout);
            hideTimeout = setTimeout(() => {
                hidePreview();
            }, 180);
        }
    });

    window.addEventListener('scroll', hidePreview, true);
    window.addEventListener('resize', hidePreview);
})();

// ==========================================
// 👤 GLOBAL MY PROFILE & ACCOUNT SETTINGS MODAL
// ==========================================
function openMyProfileModal() {
    const user = AppState.currentUser || window.__INITIAL_USER__;
    if (!user) {
        showToast("Please log in first.", "error");
        return;
    }
    if (!AppState.currentUser) {
        AppState.currentUser = user;
    }

    const nameEl = document.getElementById('my-profile-name');
    const emailEl = document.getElementById('my-profile-email');
    const desigEl = document.getElementById('my-profile-designation');
    const deptTeamEl = document.getElementById('my-profile-dept-team');

    if (nameEl) nameEl.value = user.name || '';
    if (emailEl) emailEl.value = user.email || '';
    if (desigEl) desigEl.value = user.designation || '';
    if (deptTeamEl) deptTeamEl.value = `${user.department_name || 'General'} • ${user.team_name || 'Unassigned'}`;

    const newPwd = document.getElementById('my-profile-new-password');
    if (newPwd) {
        newPwd.value = '';
        newPwd.type = 'password';
        const eyeBtn = newPwd.parentElement?.querySelector('.btn-eye-toggle');
        if (eyeBtn) eyeBtn.innerHTML = DP_EYE_SHOW_SVG;
    }
    updatePasswordStrengthUI('my-profile-new-password', 'my-profile-pwd-strength');

    const hiddenBase64 = document.getElementById('my-profile-avatar-base64');
    const avatarAction = document.getElementById('my-profile-avatar-action');
    const fileInput = document.getElementById('my-profile-avatar-file');
    const preview = document.getElementById('my-profile-avatar-preview');

    if (hiddenBase64) hiddenBase64.value = '';
    if (avatarAction) avatarAction.value = 'keep';
    if (fileInput) fileInput.value = '';

    const removeBtn = document.getElementById('my-profile-avatar-remove-btn');
    const uploadLbl = document.getElementById('my-profile-avatar-upload-label');

    if (preview) {
        if (user.avatar) {
            preview.innerHTML = '';
            preview.style.backgroundImage = `url(${user.avatar})`;
            preview.style.backgroundSize = 'cover';
            preview.style.backgroundPosition = 'center';
        } else {
            preview.style.backgroundImage = 'none';
            preview.textContent = user.name ? user.name.charAt(0).toUpperCase() : '👤';
        }
    }
    if (removeBtn) removeBtn.style.display = user.avatar ? 'inline-flex' : 'none';
    if (uploadLbl) uploadLbl.textContent = user.avatar ? 'Change' : 'Upload';

    openModal('my-profile-modal');
}
window.openMyProfileModal = openMyProfileModal;

function compressAvatarImageFile(file, maxDim = 320) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(new Error('Failed to read image'));
        reader.onload = (ev) => {
            const img = new Image();
            img.onerror = () => resolve(ev.target.result);
            img.onload = () => {
                let w = img.width || maxDim;
                let h = img.height || maxDim;
                if (w > maxDim || h > maxDim) {
                    const ratio = Math.min(maxDim / w, maxDim / h);
                    w = Math.max(1, Math.round(w * ratio));
                    h = Math.max(1, Math.round(h * ratio));
                }
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, w, h);
                const out = canvas.toDataURL('image/jpeg', 0.84);
                resolve(out || ev.target.result);
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(file);
    });
}
window.compressAvatarImageFile = compressAvatarImageFile;

async function handleMyProfilePhotoSelect(input) {
    const file = input.files[0];
    if (!file) return;

    const maxBytes = 500 * 1024; // 500 KB max
    if (file.size > maxBytes) {
        showToast("Profile photo must be under 500 KB.", "error");
        input.value = '';
        return;
    }

    try {
        const base64 = await compressAvatarImageFile(file, 320);
        const hiddenInput = document.getElementById('my-profile-avatar-base64');
        const avatarAction = document.getElementById('my-profile-avatar-action');
        const preview = document.getElementById('my-profile-avatar-preview');

        if (hiddenInput) hiddenInput.value = base64;
        if (avatarAction) avatarAction.value = 'update';

        if (preview) {
            preview.innerHTML = '';
            preview.style.backgroundImage = `url(${base64})`;
            preview.style.backgroundSize = 'cover';
            preview.style.backgroundPosition = 'center';
        }
        const removeBtn = document.getElementById('my-profile-avatar-remove-btn');
        const uploadLbl = document.getElementById('my-profile-avatar-upload-label');
        if (removeBtn) removeBtn.style.display = 'inline-flex';
        if (uploadLbl) uploadLbl.textContent = 'Change';
    } catch (err) {
        showToast("Could not process selected photo.", "error");
        input.value = '';
    }
}
window.handleMyProfilePhotoSelect = handleMyProfilePhotoSelect;

function handleRemoveMyProfilePhoto() {
    const preview = document.getElementById('my-profile-avatar-preview');
    const hiddenBase64 = document.getElementById('my-profile-avatar-base64');
    const avatarAction = document.getElementById('my-profile-avatar-action');
    const fileInput = document.getElementById('my-profile-avatar-file');

    if (hiddenBase64) hiddenBase64.value = '';
    if (avatarAction) avatarAction.value = 'remove';
    if (fileInput) fileInput.value = '';

    if (preview) {
        preview.style.backgroundImage = 'none';
        const user = AppState.currentUser || window.__INITIAL_USER__;
        preview.textContent = user && user.name ? user.name.charAt(0).toUpperCase() : '👤';
    }
    const removeBtn = document.getElementById('my-profile-avatar-remove-btn');
    const uploadLbl = document.getElementById('my-profile-avatar-upload-label');
    if (removeBtn) removeBtn.style.display = 'none';
    if (uploadLbl) uploadLbl.textContent = 'Upload';
}
window.handleRemoveMyProfilePhoto = handleRemoveMyProfilePhoto;

async function handleMyProfileSubmit(e) {
    if (e) e.preventDefault();

    const name = document.getElementById('my-profile-name')?.value.trim();
    const email = document.getElementById('my-profile-email')?.value.trim();
    const designation = document.getElementById('my-profile-designation')?.value.trim();
    const avatar = document.getElementById('my-profile-avatar-base64')?.value || '';
    const avatarAction = document.getElementById('my-profile-avatar-action')?.value || 'keep';
    const newPassword = document.getElementById('my-profile-new-password')?.value.trim() || '';

    if (!name || !email) {
        showToast("Full name and email address are required.", "error");
        return;
    }

    if (newPassword) {
        if (newPassword.length < 8 || !/[A-Za-z]/.test(newPassword) || !/[0-9]/.test(newPassword)) {
            showToast("Password must be at least 8 characters with letters and numbers (or click Generate).", "error");
            document.getElementById('my-profile-new-password')?.focus();
            return;
        }
    }

    try {
        const payload = {
            action: 'update_profile',
            name: name,
            email: email,
            designation: designation,
            avatar: avatar,
            avatar_action: avatarAction
        };
        if (newPassword) {
            payload.password = newPassword;
        }

        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('my-profile-modal');

            if (data.user) {
                AppState.currentUser = data.user;
                if (Array.isArray(AppState.employees)) {
                    const idx = AppState.employees.findIndex(emp => emp.id == data.user.id);
                    if (idx !== -1) {
                        AppState.employees[idx] = { ...AppState.employees[idx], ...data.user };
                    }
                }
            }

            if (typeof renderUserBar === 'function') renderUserBar();
            if (typeof populateEmailSelectors === 'function') populateEmailSelectors();
            if (typeof populateAdminEmployeeSelector === 'function') {
                populateAdminEmployeeSelector();
            }
            if (typeof populateTaskEmployeeFilter === 'function') {
                populateTaskEmployeeFilter();
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update profile.", "error");
    }
}
window.handleMyProfileSubmit = handleMyProfileSubmit;

// ==========================================
// 🕒 GLOBAL DISPATCH SCHEDULE MODAL HANDLERS
// ==========================================
let _activeScheduleSelectEl = null;

function openScheduleDispatchModal(id, moduleType = 'newsroom', selectEl = null) {
    _activeScheduleSelectEl = selectEl;
    const modal = document.getElementById('schedule-dispatch-modal');
    if (!modal) return;

    let item = null;
    if (moduleType === 'newsroom' && typeof NewsState !== 'undefined' && NewsState.dispatches) {
        item = NewsState.dispatches.find(d => d.id == id);
    } else if (moduleType === 'programming' && typeof ProgState !== 'undefined' && ProgState.dispatches) {
        item = ProgState.dispatches.find(d => d.id == id);
    }

    const idInput = document.getElementById('schedule-dispatch-id');
    const typeInput = document.getElementById('schedule-dispatch-type');
    const revertInput = document.getElementById('schedule-dispatch-revert-val');

    if (idInput) idInput.value = id;
    if (typeInput) typeInput.value = moduleType;
    if (revertInput) revertInput.value = selectEl ? (selectEl.dataset.prevVal || selectEl.value || 'Pending') : '';

    const titleEl = document.getElementById('schedule-dispatch-title');
    const channelBadgeEl = document.getElementById('schedule-dispatch-channel-badge');
    const moduleBadgeEl = document.getElementById('schedule-dispatch-module-badge');
    const metaEl = document.getElementById('schedule-dispatch-meta');
    const datetimeInput = document.getElementById('schedule-dispatch-datetime');

    if (item) {
        if (titleEl) titleEl.textContent = item.title || 'Untitled Dispatch';
        if (moduleBadgeEl) moduleBadgeEl.textContent = (moduleType === 'newsroom') ? '📺 Newsroom Dispatch' : '📡 Programming Dispatch';
        if (metaEl) {
            metaEl.innerHTML = `<span>👤 ${escapeHtml(item.sender_name || 'Sender')}</span> • <span>📅 ${escapeHtml(item.dispatch_date || '')}</span>`;
        }
        if (channelBadgeEl) {
            const isPT = (item.channel === 'Pakistan Today' || item.moved_to_pt == 1);
            const isBoth = (item.channel === 'All Channels' || item.channel === 'Both');
            channelBadgeEl.innerHTML = isBoth 
                ? '<span style="background: rgba(99, 102, 241, 0.12); color: #6366f1; padding: 2px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🌐 Both</span>'
                : (isPT 
                    ? '<span style="background: rgba(220, 38, 38, 0.12); color: #dc2626; padding: 2px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🔴 Pakistan Today</span>'
                    : '<span style="background: rgba(22, 163, 74, 0.12); color: #16a34a; padding: 2px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🟢 Discover Pakistan</span>');
        }

        // Set initial datetime
        if (datetimeInput) {
            if (item.scheduled_at) {
                datetimeInput.value = item.scheduled_at.substring(0, 16).replace(' ', 'T');
            } else {
                // Default to +30 minutes rounded to nearest 5 minutes
                const defaultDate = new Date(Date.now() + 30 * 60 * 1000);
                defaultDate.setMinutes(Math.ceil(defaultDate.getMinutes() / 5) * 5);
                defaultDate.setSeconds(0);
                defaultDate.setMilliseconds(0);
                const localIso = new Date(defaultDate.getTime() - defaultDate.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
                datetimeInput.value = localIso;
            }
        }
    } else {
        if (titleEl) titleEl.textContent = `Dispatch #${id}`;
        if (datetimeInput && !datetimeInput.value) {
            const defaultDate = new Date(Date.now() + 30 * 60 * 1000);
            const localIso = new Date(defaultDate.getTime() - defaultDate.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
            datetimeInput.value = localIso;
        }
    }

    if (typeof openModal === 'function') {
        openModal('schedule-dispatch-modal');
    } else {
        modal.classList.add('active');
    }
}

function closeScheduleDispatchModal() {
    const revertVal = document.getElementById('schedule-dispatch-revert-val')?.value;
    if (_activeScheduleSelectEl && revertVal && revertVal !== 'Scheduled') {
        _activeScheduleSelectEl.value = revertVal;
    }
    _activeScheduleSelectEl = null;

    if (typeof closeModal === 'function') {
        closeModal('schedule-dispatch-modal');
    } else {
        document.getElementById('schedule-dispatch-modal')?.classList.remove('active');
    }
}

function setSchedulePreset(presetKey) {
    const datetimeInput = document.getElementById('schedule-dispatch-datetime');
    if (!datetimeInput) return;

    const now = new Date();
    let target = new Date();

    switch (presetKey) {
        case '15m':
            target = new Date(now.getTime() + 15 * 60 * 1000);
            break;
        case '30m':
            target = new Date(now.getTime() + 30 * 60 * 1000);
            break;
        case '1h':
            target = new Date(now.getTime() + 60 * 60 * 1000);
            break;
        case '2h':
            target = new Date(now.getTime() + 120 * 60 * 1000);
            break;
        case 'today_6pm':
            target.setHours(18, 0, 0, 0);
            if (target <= now) target.setDate(target.getDate() + 1);
            break;
        case 'today_9pm':
            target.setHours(21, 0, 0, 0);
            if (target <= now) target.setDate(target.getDate() + 1);
            break;
        case 'tomorrow_10am':
            target.setDate(target.getDate() + 1);
            target.setHours(10, 0, 0, 0);
            break;
        case 'tomorrow_2pm':
            target.setDate(target.getDate() + 1);
            target.setHours(14, 0, 0, 0);
            break;
    }

    const localIso = new Date(target.getTime() - target.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    datetimeInput.value = localIso;

    datetimeInput.style.transition = 'box-shadow 0.2s ease, border-color 0.2s ease';
    datetimeInput.style.boxShadow = '0 0 0 3px rgba(2, 132, 199, 0.35)';
    setTimeout(() => {
        datetimeInput.style.boxShadow = 'none';
    }, 400);
}

async function handleConfirmScheduleDispatch(event) {
    if (event && event.preventDefault) event.preventDefault();

    const id = document.getElementById('schedule-dispatch-id')?.value;
    const moduleType = document.getElementById('schedule-dispatch-type')?.value || 'newsroom';
    const datetimeVal = document.getElementById('schedule-dispatch-datetime')?.value;

    if (!id || !datetimeVal) {
        if (typeof showToast === 'function') showToast("Please pick a valid scheduled date & time.", "warning");
        return;
    }

    const apiUrl = (moduleType === 'programming') ? 'api/programming.php' : 'api/newsroom.php';
    const submitBtn = document.getElementById('btn-submit-schedule-dispatch');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>⏳</span> Scheduling...';
    }

    try {
        const payload = {
            action: 'update_status',
            id: id,
            status: 'Scheduled',
            scheduled_at: datetimeVal
        };

        const res = await fetch(apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            _activeScheduleSelectEl = null; // Do not revert
            const d = new Date(datetimeVal);
            const formattedTime = d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
            if (typeof showToast === 'function') {
                showToast(`Story scheduled to publish at ${formattedTime}!`, "success");
            }
            if (typeof closeModal === 'function') {
                closeModal('schedule-dispatch-modal');
            } else {
                document.getElementById('schedule-dispatch-modal')?.classList.remove('active');
            }

            if (moduleType === 'programming' && typeof loadProgrammingDispatches === 'function') {
                loadProgrammingDispatches();
            } else if (typeof loadNewsroomDispatches === 'function') {
                loadNewsroomDispatches();
            }
        } else {
            if (typeof showToast === 'function') {
                showToast(data.message || "Failed to schedule story.", "error");
            }
        }
    } catch (err) {
        console.error("Error scheduling dispatch:", err);
        if (typeof showToast === 'function') {
            showToast("Network error scheduling story.", "error");
        }
    } finally {
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<span>🕒</span> Confirm & Schedule';
        }
    }
}

function formatScheduledDisplay(scheduledAt, fallbackTime) {
    if (scheduledAt) {
        try {
            const dt = new Date(scheduledAt.replace(' ', 'T'));
            if (!isNaN(dt.getTime())) {
                const now = new Date();
                const isToday = dt.toDateString() === now.toDateString();
                const timeStr = dt.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
                if (isToday) {
                    return timeStr;
                }
                const dateStr = dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                return `${dateStr}, ${timeStr}`;
            }
        } catch (e) {}
    }
    return fallbackTime || 'Scheduled';
}


// ============================================================
// DATE CHANGE MICRO-TRANSITIONS & KEYBOARD NAVIGATION
// ============================================================
window.triggerDateTransition = function(targetEl, stepperEl, dir = 0) {
    if (stepperEl) {
        stepperEl.classList.remove('dp-date-pulse');
        void stepperEl.offsetWidth;
        stepperEl.classList.add('dp-date-pulse');
        clearTimeout(stepperEl._dpPulseTimer);
        stepperEl._dpPulseTimer = setTimeout(() => stepperEl.classList.remove('dp-date-pulse'), 280);
    }
    if (targetEl) {
        targetEl.dataset.dpDateDir = dir < 0 ? 'prev' : (dir > 0 ? 'next' : 'jump');
        targetEl.classList.remove('dp-date-enter-prev', 'dp-date-enter-next', 'dp-date-enter-fade');
        targetEl.classList.add('dp-date-loading');
    }
};

window.finishDateTransition = function(targetEl) {
    if (!targetEl) return;
    const wasLoading = targetEl.classList.contains('dp-date-loading');
    const dir = targetEl.dataset.dpDateDir || '';
    targetEl.classList.remove('dp-date-loading', 'dp-date-enter-prev', 'dp-date-enter-next', 'dp-date-enter-fade');
    if (!wasLoading && !dir) return;

    const animClass = dir === 'prev' ? 'dp-date-enter-prev' : (dir === 'next' ? 'dp-date-enter-next' : 'dp-date-enter-fade');
    delete targetEl.dataset.dpDateDir;
    void targetEl.offsetWidth;
    targetEl.classList.add(animClass);
    clearTimeout(targetEl._dpAnimTimer);
    targetEl._dpAnimTimer = setTimeout(() => targetEl.classList.remove(animClass), 240);
};

// ============================================================
// KEYBOARD DATE NAVIGATION (ArrowLeft / ArrowRight)
// ============================================================
(function initKeyboardDateNavigation() {
    let lastStepTs = 0;

    function isElVisible(el) {
        if (!el) return false;
        const style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetParent !== null;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;

        // 1. Never hijack arrows while typing or focused inside any form control / editable field
        const target = e.target;
        if (target) {
            const tag = (target.tagName || '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable) {
                return;
            }
            if (target.closest('[contenteditable="true"]')) return;
        }

        // 2. Skip if any modal dialog or open floating menu/panel is active
        if (document.querySelector('.modal-overlay.active')) return;
        const openMenus = ['#admin-emp-dropdown-menu', '#rep-att-emp-dropdown-menu', '#ws-actions-menu', '#dp-notif-panel'];
        if (openMenus.some(sel => isElVisible(document.querySelector(sel)))) return;

        // 3. Light throttle so holding a key never floods API endpoints
        const now = Date.now();
        if (now - lastStepTs < 140) return;

        const dir = e.key === 'ArrowLeft' ? -1 : 1;

        // 4a. Attendance Page (all 4 sub-tabs)
        const attSection = document.getElementById('tab-attendance');
        if (attSection && attSection.classList.contains('active') && isElVisible(attSection)) {
            if (isElVisible(document.getElementById('att-view-live-section')) && typeof stepLiveDate === 'function') {
                e.preventDefault();
                lastStepTs = now;
                stepLiveDate(dir);
                return;
            }
            if (isElVisible(document.getElementById('att-view-report-section')) && typeof stepRepAttMonth === 'function') {
                e.preventDefault();
                lastStepTs = now;
                stepRepAttMonth(dir);
                return;
            }
            if (isElVisible(document.getElementById('att-view-whatsapp-section')) && typeof WhatsAppAtt !== 'undefined' && typeof WhatsAppAtt.stepDate === 'function') {
                e.preventDefault();
                lastStepTs = now;
                WhatsAppAtt.stepDate(dir);
                return;
            }
            if (isElVisible(document.getElementById('att-view-zkteco-section')) && typeof ZKTecoAtt !== 'undefined' && typeof ZKTecoAtt.stepDate === 'function') {
                e.preventDefault();
                lastStepTs = now;
                ZKTecoAtt.stepDate(dir);
                return;
            }
        }

        // 4b. Daily WorkSheet Page
        const wsSection = document.getElementById('tab-worksheet');
        if (wsSection && wsSection.classList.contains('active') && isElVisible(wsSection)) {
            if (dir < 0 && typeof goToPrevDay === 'function') {
                e.preventDefault();
                lastStepTs = now;
                goToPrevDay();
            } else if (dir > 0 && typeof goToNextDay === 'function') {
                e.preventDefault();
                lastStepTs = now;
                goToNextDay();
            }
        }
    });
})();

/**
 * Global Keyboard Navigation for All Searchable Dropdown Menus
 * Supports ArrowDown, ArrowUp (with smooth auto-scroll), Enter (select), and Escape (close).
 */
(function initSearchableDropdownKeyboardNav() {
    if (window.__dpSearchDropdownKbBound) return;
    window.__dpSearchDropdownKbBound = true;

    const isMenuVisible = (el) => {
        if (!el) return false;
        const st = window.getComputedStyle(el);
        return st.display !== 'none' && st.visibility !== 'hidden' && el.offsetParent !== null;
    };

    const getOpenMenu = (target) => {
        const direct = target && target.closest ? target.closest('.searchable-dropdown-menu') : null;
        if (direct && isMenuVisible(direct)) return direct;
        const menus = document.querySelectorAll('.searchable-dropdown-menu');
        for (let i = menus.length - 1; i >= 0; i--) {
            if (isMenuVisible(menus[i])) return menus[i];
        }
        return null;
    };

    const getSelectableItems = (menu) => {
        if (!menu) return [];
        const listContainer = menu.querySelector('[id$="-dropdown-list"], .dept-menu-list') || menu;
        const candidates = listContainer.querySelectorAll('.searchable-emp-item, .dept-option-item, button, [onclick]');
        let items = Array.from(candidates).filter(el => {
            if (el.tagName === 'INPUT') return false;
            const st = window.getComputedStyle(el);
            return st.display !== 'none' && st.visibility !== 'hidden' && el.offsetParent !== null;
        });
        if (items.length === 0 && listContainer !== menu) {
            items = Array.from(listContainer.children).filter(el => {
                const st = window.getComputedStyle(el);
                return st.display !== 'none' && el.offsetParent !== null && (el.onclick || el.getAttribute('onclick') || el.style.cursor === 'pointer');
            });
        }
        return items;
    };

    const setActiveItem = (menu, items, idx) => {
        items.forEach(it => it.classList.remove('kb-active'));
        if (idx >= 0 && idx < items.length) {
            const target = items[idx];
            target.classList.add('kb-active');
            target.scrollIntoView({ block: 'nearest' });
        }
    };

    document.addEventListener('keydown', (e) => {
        if (!['ArrowDown', 'ArrowUp', 'Enter', 'Escape'].includes(e.key)) return;
        const menu = getOpenMenu(e.target);
        if (!menu) return;

        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            menu.style.display = 'none';
            const wrapper = menu.closest('.searchable-dropdown-wrapper') || menu.parentElement;
            const trigger = wrapper ? wrapper.querySelector('button[id$="-dropdown-btn"], button') : null;
            if (trigger) trigger.focus();
            return;
        }

        const items = getSelectableItems(menu);
        if (items.length === 0) return;

        let curIdx = items.findIndex(it => it.classList.contains('kb-active'));

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            e.stopPropagation();
            if (curIdx === -1) {
                const selIdx = items.findIndex(it => it.classList.contains('selected') || it.classList.contains('is-selected'));
                curIdx = selIdx >= 0 ? (selIdx + 1) % items.length : 0;
            } else {
                curIdx = (curIdx + 1) % items.length;
            }
            setActiveItem(menu, items, curIdx);
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            e.stopPropagation();
            if (curIdx === -1) {
                const selIdx = items.findIndex(it => it.classList.contains('selected') || it.classList.contains('is-selected'));
                curIdx = selIdx > 0 ? selIdx - 1 : items.length - 1;
            } else {
                curIdx = (curIdx - 1 + items.length) % items.length;
            }
            setActiveItem(menu, items, curIdx);
            return;
        }

        if (e.key === 'Enter') {
            e.preventDefault();
            e.stopPropagation();
            const chosen = curIdx >= 0 ? items[curIdx] : items[0];
            if (chosen) chosen.click();
        }
    }, true);

    // Sync keyboard highlight cleanly when hovering with mouse
    document.addEventListener('mouseover', (e) => {
        const menu = e.target && e.target.closest ? e.target.closest('.searchable-dropdown-menu') : null;
        if (!menu || !isMenuVisible(menu)) return;
        const item = e.target.closest('.searchable-emp-item, .dept-option-item');
        if (!item) return;
        menu.querySelectorAll('.kb-active').forEach(el => {
            if (el !== item) el.classList.remove('kb-active');
        });
        item.classList.add('kb-active');
    });

    // Reset scroll position to top when filtering via search input
    document.addEventListener('input', (e) => {
        const menu = e.target && e.target.closest ? e.target.closest('.searchable-dropdown-menu') : null;
        if (!menu) return;
        const listEl = menu.querySelector('[id$="-dropdown-list"], .dept-menu-list');
        if (listEl) listEl.scrollTop = 0;
    });
})();

// ============================================================================
// GLOBAL PASSWORD AUTO-GENERATOR, COPY & LIVE STRENGTH METER (ALL PAGES)
// ============================================================================
const DP_EYE_SHOW_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const DP_EYE_HIDE_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

function togglePasswordInputVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        if (btn) btn.innerHTML = DP_EYE_HIDE_SVG;
    } else {
        input.type = 'password';
        if (btn) btn.innerHTML = DP_EYE_SHOW_SVG;
    }
}
window.togglePasswordInputVisibility = togglePasswordInputVisibility;

function evaluatePasswordStrength(pwd) {
    if (!pwd) return { level: 0, label: '' };
    const hasLetter = /[A-Za-z]/.test(pwd);
    const hasUpper = /[A-Z]/.test(pwd);
    const hasLower = /[a-z]/.test(pwd);
    const hasNum = /[0-9]/.test(pwd);
    const hasSym = /[^A-Za-z0-9]/.test(pwd);

    if (pwd.length < 8 || !hasLetter || !hasNum) {
        return { level: 1, label: 'Weak' };
    }
    if ((pwd.length >= 10 && hasUpper && hasLower && hasNum && hasSym) || (pwd.length >= 12 && hasUpper && hasLower && hasNum)) {
        return { level: 4, label: 'Strong' };
    }
    if (hasUpper && hasLower && hasNum) {
        return { level: 3, label: 'Good' };
    }
    return { level: 2, label: 'Fair' };
}

function updatePasswordStrengthUI(inputId, meterId) {
    const inp = document.getElementById(inputId);
    const meter = document.getElementById(meterId);
    const copyBtn = document.getElementById(`${inputId}-copy-btn`);
    const val = inp ? inp.value : '';

    if (copyBtn) copyBtn.style.display = val.length > 0 ? 'inline-block' : 'none';
    if (!meter) return;

    if (!val) {
        meter.style.display = 'none';
        meter.innerHTML = '';
        meter.className = 'pwd-strength-wrap';
        return;
    }

    const { level, label } = evaluatePasswordStrength(val);
    meter.style.display = 'flex';
    meter.className = `pwd-strength-wrap pwd-lvl-${level}`;
    meter.innerHTML = `
        <div class="pwd-strength-bars">
            <span class="pwd-strength-bar"></span>
            <span class="pwd-strength-bar"></span>
            <span class="pwd-strength-bar"></span>
            <span class="pwd-strength-bar"></span>
        </div>
        <span class="pwd-strength-lbl">${label}</span>
    `;
}
window.updatePasswordStrengthUI = updatePasswordStrengthUI;

function updateMyProfilePwdMatch() {
    const p1 = document.getElementById('my-profile-new-password')?.value || '';
    const p2 = document.getElementById('my-profile-confirm-password')?.value || '';
    const matchEl = document.getElementById('my-profile-pwd-match');
    if (!matchEl) return;

    if (!p1 && !p2) {
        matchEl.style.display = 'none';
        matchEl.textContent = '';
        return;
    }
    if (!p2) {
        matchEl.style.display = 'none';
        return;
    }
    matchEl.style.display = 'block';
    if (p1 === p2) {
        matchEl.style.color = '#008a00';
        matchEl.textContent = '✓ Passwords match';
    } else {
        matchEl.style.color = '#dc2626';
        matchEl.textContent = '✕ Passwords do not match';
    }
}
window.updateMyProfilePwdMatch = updateMyProfilePwdMatch;

function autoGenerateEmployeePassword(inputId, meterId, confirmInputId) {
    const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    const lower = 'abcdefghijkmnpqrstuvwxyz';
    const digits = '23456789';
    const syms = '@#$%&*!';
    const all = upper + lower + digits + syms;

    const randInt = (max) => {
        if (window.crypto && window.crypto.getRandomValues) {
            const arr = new Uint32Array(1);
            window.crypto.getRandomValues(arr);
            return arr[0] % max;
        }
        return Math.floor(Math.random() * max);
    };

    const chars = [
        upper[randInt(upper.length)],
        upper[randInt(upper.length)],
        lower[randInt(lower.length)],
        lower[randInt(lower.length)],
        digits[randInt(digits.length)],
        digits[randInt(digits.length)],
        syms[randInt(syms.length)]
    ];
    while (chars.length < 12) {
        chars.push(all[randInt(all.length)]);
    }
    for (let i = chars.length - 1; i > 0; i--) {
        const j = randInt(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }
    const generated = chars.join('');

    const revealField = (el) => {
        if (!el) return;
        el.value = generated;
        if (el.type === 'password') {
            el.type = 'text';
            const eyeBtn = el.parentElement?.querySelector('.btn-eye-toggle');
            if (eyeBtn) eyeBtn.innerHTML = DP_EYE_HIDE_SVG;
        }
    };

    const inp = document.getElementById(inputId);
    revealField(inp);
    if (confirmInputId) {
        revealField(document.getElementById(confirmInputId));
    }
    if (inp) inp.focus();
    updatePasswordStrengthUI(inputId, meterId);
    showToast('Strong password generated — click Copy to save.', 'success');
}
window.autoGenerateEmployeePassword = autoGenerateEmployeePassword;

function copyEmployeePassword(inputId, btnEl) {
    const inp = document.getElementById(inputId);
    const val = inp ? inp.value : '';
    if (!val) return;
    const markCopied = () => {
        showToast('Password copied to clipboard.', 'success');
        const targetBtn = btnEl || document.getElementById(`${inputId}-copy-btn`);
        if (targetBtn) {
            const orig = targetBtn.textContent;
            targetBtn.textContent = '✓ Copied';
            setTimeout(() => { targetBtn.textContent = orig; }, 1800);
        }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(val).then(markCopied).catch(() => {
            inp.select();
            document.execCommand('copy');
            markCopied();
        });
    } else {
        inp.select();
        document.execCommand('copy');
        markCopied();
    }
}
window.copyEmployeePassword = copyEmployeePassword;
