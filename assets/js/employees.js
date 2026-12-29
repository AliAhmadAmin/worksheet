/**
 * Employee Management & Department/Team Organizational Hierarchy
 */

let currentEmployeeSubView = 'directory';

function switchEmployeeSubView(viewName) {
    currentEmployeeSubView = viewName;
    const dirSub = document.getElementById('emp-subview-directory');
    const deptSub = document.getElementById('emp-subview-departments');
    const btnDir = document.getElementById('btn-emp-subtab-directory');
    const btnDept = document.getElementById('btn-emp-subtab-departments');

    if (viewName === 'departments') {
        if (dirSub) dirSub.style.display = 'none';
        if (deptSub) deptSub.style.display = '';
        if (btnDir) btnDir.classList.remove('active');
        if (btnDept) btnDept.classList.add('active');
        renderDepartmentsView();
    } else {
        if (dirSub) dirSub.style.display = '';
        if (deptSub) deptSub.style.display = 'none';
        if (btnDir) btnDir.classList.add('active');
        if (btnDept) btnDept.classList.remove('active');
        applyDirectoryFilters();
    }

    renderEmployeeViewControls();
}

function renderEmployeeViewControls() {
    const controls = document.getElementById('emp-view-controls');
    if (!controls) return;

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItAdmin = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const itCanManageDir = isItAdmin && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isHr = !isItAdmin && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const canManage = isSuperAdmin || isHr || isHod || (AppState.currentUser && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10));

    // Only hide Departments & Deleted filter when IT Admin does NOT have Manage Employees & Directory enabled
    const btnDeptSub = document.getElementById('btn-emp-subtab-departments');
    if (btnDeptSub) {
        btnDeptSub.style.display = (isItAdmin && !itCanManageDir) ? 'none' : '';
    }
    const statusFilterEl = document.getElementById('emp-dir-filter-status');
    if (statusFilterEl) {
        const delOpt = statusFilterEl.querySelector('option[value="deleted"]');
        if (delOpt) delOpt.style.display = (isItAdmin && !itCanManageDir) ? 'none' : '';
    }

    controls.innerHTML = '';

    if (currentEmployeeSubView === 'directory') {
        if (canManage || isHr) {
            controls.innerHTML += `
                <button type="button" class="emp-primary-btn" onclick="openAddEmployeeModal()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <span>Add Employee</span>
                </button>
            `;
        }
    } else {
        if (isSuperAdmin || isHr || itCanManageDir) {
            controls.innerHTML += `
                <button type="button" class="emp-primary-btn" onclick="openAddDepartmentModal()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <span>Add Department</span>
                </button>
            `;
        }
        if (isSuperAdmin || isHr || isHod || itCanManageDir) {
            controls.innerHTML += `
                <button type="button" class="emp-act-btn emp-act-roles" style="height: 36px; padding: 0 13px; font-size: 12.5px;" onclick="openAddTeamModal()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <span>Add Team</span>
                </button>
            `;
        }
    }
}

async function loadEmployeeDirectory() {
    try {
        const res = await fetch('api/employees.php?action=list&include_inactive=1&include_deleted=1');
        const data = await res.json();

        if (!data.success) return;

        AppState.employees = data.employees || [];
        AppState.departments = data.departments || [];
        AppState.teams = data.teams || [];

        // Update counts (count active staff in current department/view)
        const totalBadge = document.getElementById('emp-total-badge');
        if (totalBadge) {
            const filterDept = document.getElementById('emp-dir-filter-dept');
            const deptId = filterDept?.value;
            const activeCount = (deptId
                ? (AppState.employees || []).filter(e => String(e.department_id) === String(deptId))
                : (AppState.employees || [])
            ).filter(e => e.is_active != 0).length;
            totalBadge.textContent = activeCount;
        }

        const deptBadge = document.getElementById('dept-total-badge');
        if (deptBadge) deptBadge.textContent = AppState.departments.length;

        populateDirectoryDeptFilter();

        if (currentEmployeeSubView === 'departments') {
            renderDepartmentsView();
        } else {
            applyDirectoryFilters();
        }

        renderEmployeeViewControls();
    } catch (err) {
        console.error("Error loading employee directory:", err);
    }
}

function populateDirectoryDeptFilter() {
    const filterDept = document.getElementById('emp-dir-filter-dept');
    if (!filterDept) return;

    const isGlobalAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const currentVal = filterDept.value;

    if (isGlobalAdmin || (isHod && (AppState.departments || []).length > 1)) {
        filterDept.innerHTML = '<option value="">' + (isGlobalAdmin ? 'All Departments' : 'All My Departments') + '</option>';
    } else {
        filterDept.innerHTML = '';
    }

    (AppState.departments || []).forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.id;
        opt.textContent = `${d.name} (${d.member_count || 0})`;
        filterDept.appendChild(opt);
    });

    if (currentVal && (AppState.departments || []).some(d => String(d.id) === String(currentVal))) {
        filterDept.value = currentVal;
    } else if (isHod && (AppState.departments || []).length === 1) {
        filterDept.value = AppState.departments[0].id;
        filterDept.disabled = true;
        filterDept.style.opacity = '0.85';
        filterDept.title = 'Restricted to your department';
    } else {
        filterDept.disabled = false;
        filterDept.style.opacity = '1';
    }
}

let _empDirGenderFilter = '';

function deriveEmpGender(emp) {
    if (!emp) return '';
    if (emp.gender === 'male' || emp.gender === 'female') return emp.gender;
    const sal = (emp.salutation || '').toLowerCase().trim();
    const rel = (emp.relation_type || '').toUpperCase().trim();
    if (sal === 'mr.' || sal === 'mr') return 'male';
    if (sal === 'ms.' || sal === 'ms' || sal === 'mrs.' || sal === 'mrs') return 'female';
    if (rel === 'S/O') return 'male';
    if (rel === 'D/O' || rel === 'W/O') return 'female';
    return '';
}

function toggleDirectoryGenderFilter(gender) {
    _empDirGenderFilter = (_empDirGenderFilter === gender) ? '' : gender;
    applyDirectoryFilters();
}
window.toggleDirectoryGenderFilter = toggleDirectoryGenderFilter;

function handleSalutationChange(mode) {
    const salEl = document.getElementById(`${mode}-emp-salutation`);
    const relEl = document.getElementById(`${mode}-emp-relation`);
    if (!salEl || !relEl) return;
    const sal = salEl.value;
    if (sal === 'Mr.') relEl.value = 'S/O';
    else if (sal === 'Ms.') relEl.value = 'D/O';
    else if (sal === 'Mrs.') relEl.value = 'W/O';
    handleRelationChange(mode);
}
window.handleSalutationChange = handleSalutationChange;

function handleRelationChange(mode) {
    const relEl = document.getElementById(`${mode}-emp-relation`);
    const lblEl = document.getElementById(`${mode}-emp-father-label`);
    if (!relEl || !lblEl) return;
    if (relEl.value === 'W/O') lblEl.textContent = "Husband's Name";
    else if (relEl.value === 'S/O' || relEl.value === 'D/O') lblEl.textContent = "Father's Name";
    else lblEl.textContent = 'Father / Husband Name';
}
window.handleRelationChange = handleRelationChange;

function resetDirectoryFilters() {
    const searchInput = document.getElementById('emp-dir-search');
    const deptSelect = document.getElementById('emp-dir-filter-dept');
    const statusSelect = document.getElementById('emp-dir-filter-status');
    const loginSelect = document.getElementById('emp-dir-filter-login');

    if (searchInput) searchInput.value = '';
    if (deptSelect) deptSelect.value = '';
    if (statusSelect) statusSelect.value = 'active';
    if (loginSelect) loginSelect.value = '';
    _empDirGenderFilter = '';

    applyDirectoryFilters();
}

function setDirectoryStatusFilter(val) {
    const statusSelect = document.getElementById('emp-dir-filter-status');
    if (!statusSelect) return;
    if (statusSelect.value === val) {
        statusSelect.value = 'active';
    } else {
        statusSelect.value = val;
    }
    applyDirectoryFilters();
}

function applyDirectoryFilters() {
    const deptId = document.getElementById('emp-dir-filter-dept')?.value;
    const statusVal = document.getElementById('emp-dir-filter-status')?.value || 'active';
    const loginStatus = document.getElementById('emp-dir-filter-login')?.value;
    const search = (document.getElementById('emp-dir-search')?.value || '').toLowerCase().trim();

    // Toggle reset button visibility
    const resetBtn = document.getElementById('emp-dir-reset-filters-btn');
    if (resetBtn) {
        const isFiltered = !!(deptId || (statusVal && statusVal !== 'active') || loginStatus || search || _empDirGenderFilter);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = AppState.employees || [];

    const isExEmployee = (e) => !e.deleted_at && e.is_active == 0 && e.employment_status && e.employment_status !== 'active';

    if (statusVal === 'active') {
        list = list.filter(e => !e.deleted_at && e.is_active != 0);
    } else if (statusVal === 'regular') {
        list = list.filter(e => !e.deleted_at && e.is_active != 0 && (e.employment_type || 'full_time') !== 'internship');
    } else if (statusVal === 'internship') {
        list = list.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'internship');
    } else if (statusVal === 'contract') {
        list = list.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'contract');
    } else if (statusVal === 'probation') {
        list = list.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'probation');
    } else if (statusVal === 'ex_employees') {
        list = list.filter(isExEmployee);
    } else if (statusVal === 'inactive') {
        list = list.filter(e => !e.deleted_at && e.is_active == 0 && !isExEmployee(e));
    } else if (statusVal === 'deleted') {
        list = list.filter(e => !!e.deleted_at);
    } else if (statusVal === 'all') {
        list = list.filter(e => !e.deleted_at);
    }

    if (deptId) {
        list = list.filter(e => String(e.department_id) === String(deptId));
    }

    if (loginStatus === 'login_enabled') {
        list = list.filter(e => e.can_login != 0);
    } else if (loginStatus === 'roster_only') {
        list = list.filter(e => e.can_login == 0);
    }

    // Live Male / Female counts for the current status & department view
    const maleCnt = list.filter(e => deriveEmpGender(e) === 'male').length;
    const femaleCnt = list.filter(e => deriveEmpGender(e) === 'female').length;
    const maleCntEl = document.getElementById('emp-cnt-male');
    const femaleCntEl = document.getElementById('emp-cnt-female');
    const maleBtn = document.getElementById('btn-emp-gender-male');
    const femaleBtn = document.getElementById('btn-emp-gender-female');
    if (maleCntEl) maleCntEl.textContent = maleCnt;
    if (femaleCntEl) femaleCntEl.textContent = femaleCnt;
    if (maleBtn) maleBtn.classList.toggle('active-male', _empDirGenderFilter === 'male');
    if (femaleBtn) femaleBtn.classList.toggle('active-female', _empDirGenderFilter === 'female');

    if (_empDirGenderFilter) {
        list = list.filter(e => deriveEmpGender(e) === _empDirGenderFilter);
    }

    if (search) {
        const cleanSearch = search.replace(/[^a-z0-9]/g, '');
        list = list.filter(e => {
            const name = (e.name || '').toLowerCase();
            const email = (e.email || '').toLowerCase();
            const desig = (e.designation || '').toLowerCase();
            const dept = (e.department_name || '').toLowerCase();
            const team = (e.team_name || '').toLowerCase();
            const role = (e.role || '').toLowerCase();
            const empCode = (e.emp_code || e.employee_code || '').toLowerCase();
            const autoCode = `dp-${String(e.id).padStart(3, '0')}`.toLowerCase();
            const cleanEmpCode = empCode.replace(/[^a-z0-9]/g, '');
            const cleanAutoCode = autoCode.replace(/[^a-z0-9]/g, '');

            return name.includes(search) ||
                email.includes(search) ||
                desig.includes(search) ||
                dept.includes(search) ||
                team.includes(search) ||
                role.includes(search) ||
                empCode.includes(search) ||
                autoCode.includes(search) ||
                (cleanSearch && cleanEmpCode.includes(cleanSearch)) ||
                (cleanSearch && cleanAutoCode.includes(cleanSearch));
        });
    }

    // Sync top pill badge to match active staff in currently selected department
    const totalBadge = document.getElementById('emp-total-badge');
    const inViewEmployees = deptId
        ? (AppState.employees || []).filter(e => String(e.department_id) === String(deptId))
        : (AppState.employees || []);
    const activeInView = inViewEmployees.filter(e => !e.deleted_at && e.is_active != 0);

    if (totalBadge) {
        totalBadge.textContent = activeInView.length;
    }

    // Dynamically update numbers in the Status / Personnel filter dropdown
    const statusSelect = document.getElementById('emp-dir-filter-status');
    if (statusSelect) {
        const activeCount = activeInView.length;
        const regularCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active != 0 && (e.employment_type || 'full_time') !== 'internship').length;
        const internCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'internship').length;
        const contractCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'contract').length;
        const probationCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active != 0 && e.employment_type === 'probation').length;
        const exEmpCount = inViewEmployees.filter(isExEmployee).length;
        const inactiveCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active == 0 && !isExEmployee(e)).length;
        const deletedCount = inViewEmployees.filter(e => !!e.deleted_at).length;
        const allCount = inViewEmployees.length;

        const updateOpt = (val, label) => {
            const opt = statusSelect.querySelector(`option[value="${val}"]`);
            if (opt) opt.textContent = label;
        };

        updateOpt('active', `Active Staff (${activeCount})`);
        updateOpt('regular', `Regular Staff (${regularCount})`);
        updateOpt('internship', `Internees (${internCount})`);
        updateOpt('contract', `Contractual (${contractCount})`);
        updateOpt('probation', `Probationary (${probationCount})`);
        updateOpt('ex_employees', `Ex-Employees (${exEmpCount})`);
        updateOpt('inactive', `Inactive (${inactiveCount})`);
        updateOpt('deleted', `Archived (${deletedCount})`);
        updateOpt('all', `All Staff (${allCount})`);
    }

    renderDirectoryTable(list);
}

function renderDirectoryTable(employees) {
    const tbody = document.getElementById('employee-directory-tbody');
    const mobileWrap = document.getElementById('employee-directory-mobile-cards');
    if (!tbody && !mobileWrap) return;

    if (tbody) tbody.innerHTML = '';
    if (mobileWrap) mobileWrap.innerHTML = '';

    if (!employees || employees.length === 0) {
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--text-muted); padding: 30px;">No employees match the current filter criteria.</td></tr>';
        }
        if (mobileWrap) {
            mobileWrap.innerHTML = '<div class="emp-m-empty">No employees match the current filter criteria.</div>';
        }
        return;
    }

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItAdmin = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const isHr = !isItAdmin && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;

    const desktopFrag = document.createDocumentFragment();
    const mobileFrag = document.createDocumentFragment();

    employees.forEach(emp => {
        const tr = document.createElement('tr');
        const isSelf = AppState.currentUser && AppState.currentUser.id === emp.id;
        const isDeleted = !!emp.deleted_at;
        const hasLogin = (emp.can_login != 0 && emp.can_login !== '0');
        const isActive = !isDeleted && (emp.is_active != 0 && emp.is_active !== '0');

        if (isDeleted) {
            tr.style.opacity = '0.72';
            tr.style.background = 'rgba(239, 68, 68, 0.03)';
        } else if (!isActive) {
            tr.style.opacity = '0.78';
            tr.style.background = 'rgba(0,0,0,0.015)';
        }

        const roleConfig = {
            super_admin: { label: 'Super Admin', bg: 'rgba(56, 189, 248, 0.14)', color: '#0284c7' },
            admin: { label: 'Super Admin', bg: 'rgba(56, 189, 248, 0.14)', color: '#0284c7' },
            hr: { label: 'HR Manager', bg: 'rgba(236, 72, 153, 0.14)', color: '#db2777' },
            it_admin: { label: 'IT Admin', bg: 'rgba(6, 182, 212, 0.14)', color: '#0891b2' },
            hod: { label: 'HOD', bg: 'rgba(245, 158, 11, 0.15)', color: '#d97706' },
            deputy_hod: { label: 'Deputy HOD', bg: 'rgba(217, 119, 6, 0.14)', color: '#b45309' },
            shift_supervisor: { label: 'Supervisor', bg: 'rgba(14, 165, 233, 0.14)', color: '#0284c7' },
            team_lead: { label: 'Team Lead', bg: 'rgba(16, 185, 129, 0.14)', color: '#059669' },
            coordinator: { label: 'Coordinator', bg: 'rgba(59, 130, 246, 0.14)', color: '#2563eb' },
            quality_auditor: { label: 'QA Auditor', bg: 'rgba(139, 92, 246, 0.14)', color: '#7c3aed' },
            employee: { label: 'Staff Member', bg: 'rgba(148, 163, 184, 0.15)', color: '#64748b' }
        };

        const isInternee = (emp.employment_type === 'internship');
        const roleMeta = roleConfig[emp.role] || roleConfig.employee;
        let roleBadge = hasLogin
            ? `<span class="user-role-tag" style="background: ${roleMeta.bg}; color: ${roleMeta.color}; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">${roleMeta.label}</span>`
            : `<span class="user-role-tag" style="background: rgba(148, 163, 184, 0.15); color: #64748b; padding: 3px 8px; border-radius: 6px; font-weight: 600; font-size: 11px; white-space: nowrap; display: inline-block;">Roster Only</span>`;

        if (isInternee) {
            roleBadge = `<span class="user-role-tag" style="background: rgba(147, 51, 234, 0.12); color: #9333ea; border: 1px solid rgba(147, 51, 234, 0.25); padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">Internee</span>`;
        } else if (emp.employment_type === 'contract') {
            roleBadge = `<span class="user-role-tag" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">Contract</span>`;
        }

        const initialChar = escapeHtml((emp.name || '?').charAt(0).toUpperCase());
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 34px; height: 34px; font-size: 12.5px; flex-shrink: 0;\\'>${initialChar}</div>';">`
            : `<div class="user-avatar" style="width: 34px; height: 34px; font-size: 12.5px; flex-shrink: 0;">${initialChar}</div>`;

        let statusBadge = '';
        const empStatusKey = (emp.employment_status || 'active').toLowerCase();
        const isExEmp = !isDeleted && !isActive && empStatusKey !== 'active';
        if (isDeleted) {
            const delDate = emp.deleted_at ? emp.deleted_at.substring(0, 10) : '';
            statusBadge = `<span class="badge" style="background: rgba(100, 116, 139, 0.14); color: #475569; border: 1px solid rgba(100, 116, 139, 0.28); font-size: 10px; font-weight: 700; white-space: nowrap;" title="Archived on ${delDate}">Archived</span>`;
        } else if (isExEmp) {
            const exitLabelMap = {
                resigned: 'Resigned',
                terminated: 'Terminated',
                contract_ended: 'Contract Ended',
                internship_completed: 'Internship Done',
                absconded: 'Absconded'
            };
            const exitLbl = exitLabelMap[empStatusKey] || 'Ex-Employee';
            const exitDateTxt = emp.exit_date ? ` • ${emp.exit_date}` : '';
            statusBadge = `<span class="lc-status-pill lc-status-${escapeHtml(empStatusKey)}" title="Left on ${escapeHtml(emp.exit_date || 'N/A')}">${escapeHtml(exitLbl)}${escapeHtml(exitDateTxt)}</span>`;
        } else if (!isActive) {
            statusBadge = `<span class="badge" style="background: #fee2e2; color: #dc2626; font-size: 10px; font-weight: 700; white-space: nowrap;">Deactivated</span>`;
        }

        const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));
        const empDeptId = parseInt(emp.department_id || 0, 10);
        const isManagedByHod = isHod && (empDeptId === userDeptId || managedDeptIds.includes(empDeptId));
        const itCanManageDir = isItAdmin && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
        const targetRoleLower = (emp.role || '').toLowerCase();
        const isProtectedFromIt = isItAdmin && !isSelf && (itCanManageDir ? ['super_admin', 'admin'].includes(targetRoleLower) : ['super_admin', 'admin', 'hr'].includes(targetRoleLower));
        const canItSupportThisEmp = isItAdmin && !isDeleted && !isProtectedFromIt;
        const canItManageThisEmp = itCanManageDir && !isProtectedFromIt;
        const canEditThisEmp = isSuperAdmin || isHr || isManagedByHod || canItManageThisEmp || canItSupportThisEmp;

        if (canEditThisEmp) {
            tr.style.cursor = 'pointer';
            tr.title = (isItAdmin && !itCanManageDir) ? 'Click row to manage login credentials, Biometric ID & WhatsApp number' : 'Click row to edit employee profile';
            tr.onclick = (e) => {
                if (e.target.closest('button') || e.target.closest('a') || e.target.closest('input') || e.target.closest('select')) return;
                openEditEmployeeModal(emp.id);
            };
        }

        const emailDisplay = emp.email
            ? `<div class="emp-email-txt">${escapeHtml(emp.email)}</div>`
            : `<span style="font-size: 11.5px; color: var(--text-muted); font-style: italic;">No login email</span>`;

        const empCodeText = emp.emp_code || `DP-${String(emp.id).padStart(3, '0')}`;
        const empCodeBadge = `<span class="emp-code-pill">${escapeHtml(empCodeText)}</span>`;
        const phoneVal = emp.phone || emp.whatsapp_number || '';
        const phoneDisplay = phoneVal
            ? `<div class="emp-phone-txt">${escapeHtml(phoneVal)}</div>`
            : `<div class="emp-phone-empty">No WhatsApp</div>`;

        const actionsHtml = isDeleted ? `
            ${(canEditThisEmp && (!isItAdmin || itCanManageDir)) ? `
                <button type="button" class="emp-act-btn emp-act-restore" onclick="event.stopPropagation(); restoreEmployee(${emp.id})" title="Restore Employee back to Active Staff">
                    Restore
                </button>
            ` : ''}
            ${isSuperAdmin ? `
                <button type="button" class="emp-act-btn emp-act-purge" onclick="event.stopPropagation(); permanentPurgeEmployee(${emp.id})" title="Permanently Purge Record from DB">
                    Purge
                </button>
            ` : ''}
        ` : `
            ${isProtectedFromIt ? `
                <span style="font-size: 10.5px; color: var(--text-muted); background: var(--bg-input); border: 1px solid var(--border-color); padding: 2px 7px; border-radius: 5px; font-weight: 600; white-space: nowrap;" title="Main Admin account is protected">Protected</span>
            ` : ''}
            ${((isSuperAdmin || isHr || isManagedByHod) && !isDeleted) ? `
                <button type="button" class="emp-act-btn emp-act-history" onclick="event.stopPropagation(); openEmployeeLifecycleModal(${emp.id})" title="Career History, Official Letters & Offboarding">
                    History
                </button>
            ` : ''}
            ${((isSuperAdmin || isManagedByHod) && hasLogin && isActive) ? `
                <button type="button" class="emp-act-btn emp-act-roles" onclick="event.stopPropagation(); openPermissionsModal(${emp.id})" title="Role & Access Delegation">
                    Roles
                </button>
            ` : ''}
            ${(isItAdmin && !itCanManageDir && canItSupportThisEmp) ? `
                <button type="button" class="emp-act-btn emp-act-support" onclick="event.stopPropagation(); openEditEmployeeModal(${emp.id})" title="Edit Login, Biometric ID & WhatsApp">
                    Support
                </button>
            ` : ''}
            ${(hasLogin && isActive && (isSuperAdmin || isHr || isManagedByHod || canItSupportThisEmp || canItManageThisEmp)) ? `
                <button type="button" class="emp-act-btn emp-act-pwd" onclick="event.stopPropagation(); openPasswordModal(${emp.id})" title="Change Password">
                    Pwd
                </button>
            ` : ''}
        `;

        if (tbody) {
            tr.innerHTML = `
                <td>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        ${avatarHtml}
                        <div style="min-width: 0;">
                            <div class="emp-name-line">
                                <strong>${escapeHtml(emp.name)}</strong>${isSelf ? '<span class="emp-you-tag">You</span>' : ''}
                            </div>
                            <div style="display: flex; align-items: center; gap: 5px; margin-top: 3px; flex-wrap: wrap;">
                                ${empCodeBadge}
                                ${statusBadge}
                            </div>
                        </div>
                    </div>
                </td>
                <td>
                    ${emailDisplay}
                    ${phoneDisplay}
                </td>
                <td>${roleBadge}</td>
                <td>
                    <div style="font-weight: 500; color: var(--text-main);">
                        ${escapeHtml(emp.designation || 'Staff')}
                    </div>
                </td>
                <td style="width: 165px; max-width: 165px; min-width: 140px; overflow: hidden;">
                    <div style="font-weight: 600; font-size: 12.5px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;" title="${escapeHtml(emp.department_name || 'General')}">
                        ${escapeHtml(emp.department_name || 'General')}
                    </div>
                </td>
                <td>
                    <div style="display: flex; align-items: center; gap: 6px; justify-content: flex-end; flex-wrap: nowrap;">
                        ${actionsHtml}
                    </div>
                </td>
            `;
            desktopFrag.appendChild(tr);
        }

        if (mobileWrap) {
            const card = document.createElement('div');
            card.className = 'emp-m-card' + (isDeleted ? ' is-deleted' : (!isActive ? ' is-inactive' : '')) + (canEditThisEmp ? ' is-clickable' : '');
            if (canEditThisEmp) {
                card.onclick = (e) => {
                    if (e.target.closest('button') || e.target.closest('a')) return;
                    openEditEmployeeModal(emp.id);
                };
            }

            const hasActions = actionsHtml.trim().length > 0;
            const deptLabel = escapeHtml(emp.department_name || 'General');
            const desigLabel = escapeHtml(emp.designation || 'Staff');

            card.innerHTML = `
                <div class="emp-m-top">
                    <div class="emp-m-person">
                        ${avatarHtml}
                        <div class="emp-m-identity">
                            <div class="emp-m-name-row">
                                <span class="emp-m-name">${escapeHtml(emp.name)}</span>
                                ${isSelf ? '<span class="emp-you-tag">You</span>' : ''}
                            </div>
                            <div class="emp-m-sub-row">
                                ${empCodeBadge}
                                ${statusBadge}
                            </div>
                        </div>
                    </div>
                    <div class="emp-m-role">${roleBadge}</div>
                </div>

                <div class="emp-m-meta">
                    <div class="emp-m-meta-line">
                        <span class="emp-m-desig">${desigLabel}</span>
                        <span class="emp-m-dot">·</span>
                        <span class="emp-m-dept">${deptLabel}</span>
                    </div>
                    <div class="emp-m-contact-line">
                        <span class="emp-m-email ${emp.email ? '' : 'is-empty'}">${emp.email ? escapeHtml(emp.email) : 'No login email'}</span>
                        ${phoneVal ? `<span class="emp-m-phone">${escapeHtml(phoneVal)}</span>` : ''}
                    </div>
                </div>

                ${hasActions ? `
                    <div class="emp-m-footer">
                        ${canEditThisEmp ? '<span class="emp-m-tap-hint">Tap card to edit</span>' : '<span></span>'}
                        <div class="emp-m-actions">${actionsHtml}</div>
                    </div>
                ` : ''}
            `;
            mobileFrag.appendChild(card);
        }
    });

    if (tbody) tbody.appendChild(desktopFrag);
    if (mobileWrap) mobileWrap.appendChild(mobileFrag);
}

// ==========================================
// DEPARTMENTS & TEAMS HIERARCHY VIEW
// ==========================================

function renderDepartmentsView() {
    const container = document.getElementById('departments-grid-container');
    if (!container) return;

    container.innerHTML = '';
    const allDepartments = AppState.departments || [];
    const deptSearchQ = (document.getElementById('dept-view-search')?.value || '').trim().toLowerCase();
    const departments = deptSearchQ
        ? allDepartments.filter(dept => {
            const deptTeams = (AppState.teams || []).filter(t => parseInt(t.department_id, 10) === parseInt(dept.id, 10));
            const hay = [
                dept.name || '',
                dept.parent_name || '',
                dept.hod_name || '',
                dept.description || '',
                ...deptTeams.map(t => t.name || '')
            ].join(' ').toLowerCase();
            return hay.includes(deptSearchQ);
        })
        : allDepartments;

    if (departments.length === 0) {
        if (deptSearchQ && allDepartments.length > 0) {
            container.innerHTML = `
                <div style="grid-column: 1 / -1; text-align: center; padding: 36px; background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                    <div style="font-size: 28px; margin-bottom: 6px;">🔍</div>
                    <h4 style="margin: 0 0 4px 0; color: var(--text-main);">No Matching Departments</h4>
                    <p style="margin: 0; font-size: 12.5px; color: var(--text-muted);">No departments, HODs, or teams match "${escapeHtml(deptSearchQ)}".</p>
                </div>
            `;
            return;
        }
        const canAddDept = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin' || AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
        container.innerHTML = `
            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; background: var(--bg-card-elevated); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
                <div style="font-size: 32px; margin-bottom: 8px;">🏢</div>
                <h4 style="margin: 0 0 6px 0; color: var(--text-main);">No Departments Created Yet</h4>
                <p style="margin: 0 0 16px 0; font-size: 13px; color: var(--text-muted);">HR Managers and Super Admins can add organizational departments.</p>
                ${canAddDept ? '<button type="button" class="btn btn-primary" onclick="openAddDepartmentModal()">➕ Create First Department</button>' : ''}
            </div>
        `;
        return;
    }

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItAdmin = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const itCanManageDir = isItAdmin && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isHr = !isItAdmin && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;

    const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));
    departments.forEach(dept => {
        const deptTeams = (AppState.teams || []).filter(t => parseInt(t.department_id, 10) === parseInt(dept.id, 10));
        const deptIdNum = parseInt(dept.id, 10);
        const isMyDept = isSuperAdmin || isHr || itCanManageDir || (isHod && (userDeptId === deptIdNum || managedDeptIds.includes(deptIdNum)));

        const card = document.createElement('div');
        card.className = 'worksheet-card dept-org-card';

        let hodContent = '';
        if (dept.hod_name) {
            const hodAvatar = dept.hod_avatar
                ? `<img src="${escapeHtml(dept.hod_avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 26px; height: 26px; font-size: 10px; flex-shrink: 0;\\'>${escapeHtml(dept.hod_name.charAt(0).toUpperCase())}</div>';">`
                : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 10px; flex-shrink: 0;">${escapeHtml(dept.hod_name.charAt(0).toUpperCase())}</div>`;

            hodContent = `
                <div class="dept-hod-box dept-hod-assigned">
                    ${hodAvatar}
                    <div class="dept-hod-text">
                        <span class="dept-hod-lbl">HOD:</span> <strong>${escapeHtml(dept.hod_name)}</strong>
                    </div>
                </div>
            `;
        } else {
            hodContent = `
                <div class="dept-hod-box dept-hod-empty">
                    <span>No HOD Appointed</span>
                </div>
            `;
        }

        let teamsChipsHtml = '';
        if (deptTeams.length > 0) {
            teamsChipsHtml = deptTeams.map(t =>
                `<span class="dept-team-chip">
                    <span>${escapeHtml(t.name)}</span>
                    <span class="dept-team-cnt">${t.member_count || 0}</span>
                </span>`
            ).join('');
        } else {
            teamsChipsHtml = `<span class="dept-teams-empty">No teams created yet</span>`;
        }

        card.innerHTML = `
            <div style="min-width: 0;">
                <div class="dept-card-head">
                    <div style="min-width: 0;">
                        <h4 class="dept-card-title">
                            <span>${escapeHtml(dept.name)}</span>
                            ${dept.parent_name ? `<span class="dept-rel-pill dept-rel-sub">Sub-Unit of ${escapeHtml(dept.parent_name)}</span>` : ''}
                            ${(!dept.parent_id && (dept.sub_dept_count || 0) > 0) ? `<span class="dept-rel-pill dept-rel-parent">Parent Division (${dept.sub_dept_count} Sub-Units)</span>` : ''}
                        </h4>
                        ${dept.description ? `<p class="dept-card-desc">${escapeHtml(dept.description)}</p>` : ''}
                    </div>
                    ${(isSuperAdmin || isHr || itCanManageDir) ? `
                        <div style="display: flex; gap: 4px; flex-shrink: 0;">
                            <button type="button" class="dept-icon-btn" onclick="openEditDepartmentModal(${dept.id})" title="Edit Department" aria-label="Edit Department">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            ${(dept.member_count == 0 && dept.team_count == 0) ? `
                                <button type="button" class="dept-icon-btn dept-icon-btn-del" onclick="deleteDepartment(${dept.id})" title="Remove Department" aria-label="Remove Department">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                </button>
                            ` : ''}
                        </div>
                    ` : ''}
                </div>

                <div style="margin-bottom: 11px;">
                    ${hodContent}
                </div>

                <div class="dept-stats-strip">
                    <span><strong>${dept.member_count || 0}</strong> Staff</span>
                    <span class="dept-stats-sep">•</span>
                    <span><strong>${dept.team_count || 0}</strong> Teams</span>
                </div>

                <div class="dept-teams-block">
                    <div class="dept-teams-label">Teams</div>
                    <div class="dept-teams-scroll">
                        ${teamsChipsHtml}
                    </div>
                </div>
            </div>

            <div class="dept-card-footer">
                <button type="button" class="emp-primary-btn dept-btn-manage" onclick="openDepartmentDrilldown(${dept.id})">
                    <span>Manage Teams &amp; Staff (${dept.team_count || 0})</span>
                </button>
                ${(isMyDept) ? `
                    <button type="button" class="emp-act-btn emp-act-roles dept-btn-addteam" onclick="openAddTeamModal(${dept.id})" title="Add new team to ${escapeHtml(dept.name)}">
                        + Team
                    </button>
                ` : ''}
            </div>
        `;

        container.appendChild(card);
    });
}

// ==========================================
// DEPARTMENT DRILLDOWN MODAL
// ==========================================

function openDepartmentDrilldown(deptId) {
    const dept = (AppState.departments || []).find(d => parseInt(d.id, 10) === parseInt(deptId, 10));
    if (!dept) {
        showToast("Department not found.", "error");
        return;
    }

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItAdmin = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const itCanManageDir = isItAdmin && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isHr = !isItAdmin && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;
    const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));
    const deptIdNum = parseInt(dept.id, 10);
    const canManageDept = isSuperAdmin || isHr || itCanManageDir || (isHod && (userDeptId === deptIdNum || managedDeptIds.includes(deptIdNum)));

    document.getElementById('drilldown-dept-name').textContent = dept.name;
    document.getElementById('drilldown-dept-meta').textContent = `${dept.hod_name ? 'HOD: ' + dept.hod_name : 'No HOD appointed'} • ${dept.description || 'Departmental operational roster'}`;

    const statsContainer = document.getElementById('drilldown-dept-stats');
    if (statsContainer) {
        statsContainer.innerHTML = `
            <div><span style="color: var(--text-muted); font-size: 11px;">TOTAL STAFF:</span> <strong style="color: var(--text-main); font-size: 14px; margin-left: 4px;">${dept.member_count || 0}</strong></div>
            <div><span style="color: var(--text-muted); font-size: 11px;">TEAMS:</span> <strong style="color: var(--primary); font-size: 14px; margin-left: 4px;">${dept.team_count || 0}</strong></div>
            <div><span style="color: var(--text-muted); font-size: 11px;">UNASSIGNED:</span> <strong style="color: ${dept.unassigned_count > 0 ? '#d97706' : '#16a34a'}; font-size: 14px; margin-left: 4px;">${dept.unassigned_count || 0}</strong></div>
        `;
    }

    const actionsBar = document.getElementById('drilldown-actions-bar');
    if (actionsBar) {
        actionsBar.innerHTML = '';
        if (canManageDept) {
            actionsBar.innerHTML += `
                <button type="button" class="btn btn-primary" style="font-size: 12px; font-weight: 700; padding: 6px 12px;" onclick="openAddTeamModal(${dept.id})">
                    ➕ Create New Team
                </button>
            `;
        }
    }

    const unassignedContainer = document.getElementById('drilldown-unassigned-container');
    const deptMembers = (AppState.employees || []).filter(e => parseInt(e.department_id, 10) === parseInt(dept.id, 10));
    const unassignedMembers = deptMembers.filter(e => !e.team_id || e.team_id == 0);
    const deptTeams = (AppState.teams || []).filter(t => parseInt(t.department_id, 10) === parseInt(dept.id, 10));

    if (unassignedMembers.length > 0) {
        unassignedContainer.style.display = '';
        unassignedContainer.innerHTML = `
            <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; padding: 12px 16px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                    <div style="font-size: 13px; font-weight: 700; color: #b45309; display: flex; align-items: center; gap: 6px;">
                        ⚠️ Unassigned Staff Members (${unassignedMembers.length})
                    </div>
                    <small style="color: #b45309; font-size: 11px;">Assign them to operational teams below</small>
                </div>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    ${unassignedMembers.map(emp => `
                        <div style="display: flex; align-items: center; justify-content: space-between; background: var(--bg-card-elevated); padding: 8px 12px; border-radius: 6px; border: 1px solid var(--border-color); flex-wrap: wrap; gap: 8px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div class="user-avatar" style="width: 28px; height: 28px; font-size: 11px;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>
                                <div>
                                    <strong style="font-size: 13px;">${escapeHtml(emp.name)}</strong>
                                    <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(emp.designation || 'Staff')} ${emp.email ? '• <code>' + escapeHtml(emp.email) + '</code>' : ''}</div>
                                </div>
                            </div>
                            ${canManageDept ? `
                                <div style="display: flex; align-items: center; gap: 6px;">
                                    <select class="input-control" style="font-size: 12px; padding: 4px 8px; width: auto;" onchange="assignEmployeeToTeam(${emp.id}, this.value, ${dept.id})">
                                        <option value="">➕ Assign to Team...</option>
                                        ${deptTeams.map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('')}
                                    </select>
                                </div>
                            ` : ''}
                        </div>
                    `).join('')}
                </div>
            </div>
        `;
    } else {
        unassignedContainer.style.display = 'none';
        unassignedContainer.innerHTML = '';
    }

    const teamsBadge = document.getElementById('drilldown-team-count-badge');
    if (teamsBadge) teamsBadge.textContent = `${deptTeams.length} Teams`;

    const teamsList = document.getElementById('drilldown-teams-list');
    if (teamsList) {
        teamsList.innerHTML = '';
        if (deptTeams.length === 0) {
            teamsList.innerHTML = `
                <div style="text-align: center; padding: 30px; background: var(--bg-card-elevated); border-radius: 8px; border: 1px dashed var(--border-color);">
                    <p style="color: var(--text-muted); margin: 0 0 10px 0; font-size: 13px;">No teams created in ${escapeHtml(dept.name)} yet.</p>
                    ${canManageDept ? `<button type="button" class="btn btn-primary" onclick="openAddTeamModal(${dept.id})">➕ Add First Team</button>` : ''}
                </div>
            `;
        } else {
            deptTeams.forEach(team => {
                const teamMembers = deptMembers.filter(e => parseInt(e.team_id, 10) === parseInt(team.id, 10));

                const teamBlock = document.createElement('div');
                teamBlock.style.background = 'var(--bg-card-elevated)';
                teamBlock.style.border = '1px solid var(--border-color)';
                teamBlock.style.borderRadius = '8px';
                teamBlock.style.padding = '14px 16px';

                let membersListHtml = '';
                if (teamMembers.length > 0) {
                    membersListHtml = teamMembers.map(emp => `
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; background: var(--bg-card); border-radius: 6px; border: 1px solid var(--border-color); flex-wrap: wrap; gap: 8px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div class="user-avatar" style="width: 26px; height: 26px; font-size: 11px;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>
                                <div>
                                    <strong style="font-size: 12.5px;">${escapeHtml(emp.name)}</strong>
                                    <small style="color: var(--text-muted); margin-left: 6px; font-size: 11px;">${escapeHtml(emp.designation || 'Member')}</small>
                                </div>
                            </div>
                            ${canManageDept ? `
                                <div style="display: flex; align-items: center; gap: 6px;">
                                    <select class="input-control" style="font-size: 11px; padding: 3px 6px; width: auto;" onchange="assignEmployeeToTeam(${emp.id}, this.value, ${dept.id})" title="Switch team">
                                        <option value="${team.id}" selected>Team: ${escapeHtml(team.name)}</option>
                                        <option value="">✕ Remove to Unassigned</option>
                                        ${deptTeams.filter(ot => ot.id !== team.id).map(ot => `<option value="${ot.id}">Move to: ${escapeHtml(ot.name)}</option>`).join('')}
                                    </select>
                                </div>
                            ` : ''}
                        </div>
                    `).join('');
                } else {
                    membersListHtml = `<div style="font-size: 12px; color: var(--text-muted); font-style: italic; padding: 6px 0;">No staff assigned to this team yet.</div>`;
                }

                teamBlock.innerHTML = `
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 15px; font-weight: 700; color: var(--text-main);">👥 ${escapeHtml(team.name)}</span>
                            <span class="badge" style="background: rgba(16, 185, 129, 0.12); color: #059669; font-size: 11px; font-weight: 700;">
                                ${teamMembers.length} Members
                            </span>
                            ${team.description ? `<span style="font-size: 11.5px; color: var(--text-muted); margin-left: 4px;">• ${escapeHtml(team.description)}</span>` : ''}
                        </div>
                        ${canManageDept ? `
                            <div style="display: flex; gap: 4px;">
                                <button type="button" class="btn btn-outline" style="padding: 2px 6px; font-size: 11px;" onclick="openEditTeamModal(${team.id})" title="Edit Team">✏️</button>
                                <button type="button" class="btn-icon-del" style="padding: 2px 6px; font-size: 11px;" onclick="deleteTeam(${team.id}, ${dept.id})" title="Remove Team">🗑️</button>
                            </div>
                        ` : ''}
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        ${membersListHtml}
                    </div>
                `;

                teamsList.appendChild(teamBlock);
            });
        }
    }

    openModal('department-drilldown-modal');
}

async function assignEmployeeToTeam(empId, teamId, deptIdToRefresh) {
    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'assign_team',
                employee_id: empId,
                team_id: teamId || null
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            await loadEmployeeDirectory();
            if (deptIdToRefresh) {
                openDepartmentDrilldown(deptIdToRefresh);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update team assignment.", "error");
    }
}

// ==========================================
// DEPARTMENT CRUD MODALS & HANDLERS
// ==========================================

// ==========================================
// SEARCHABLE HOD & PARENT DEPT DROPDOWNS (ADD & EDIT DEPT)
// ==========================================

function positionDeptFloatingMenu(btnEl, menuEl) {
    if (!btnEl || !menuEl) return;
    // Teleport to document.body so modal transform/overflow can never offset or clip position:fixed
    if (menuEl.parentElement !== document.body) {
        document.body.appendChild(menuEl);
    }
    menuEl.style.position = 'fixed';
    menuEl.style.zIndex = '12050';
    menuEl.style.visibility = 'hidden';
    menuEl.style.display = 'block';

    const rect = btnEl.getBoundingClientRect();
    const vpH = window.innerHeight || document.documentElement.clientHeight;
    const vpW = window.innerWidth || document.documentElement.clientWidth;

    const menuW = Math.min(rect.width, vpW - 24);
    menuEl.style.width = `${Math.round(menuW)}px`;

    const menuH = Math.min(menuEl.offsetHeight || 260, 280);
    const spaceBelow = vpH - rect.bottom - 12;
    const spaceAbove = rect.top - 12;

    let top;
    if (spaceBelow >= Math.min(menuH, 200) || spaceBelow >= spaceAbove) {
        top = rect.bottom + 6;
    } else {
        top = Math.max(12, rect.top - menuH - 6);
    }

    let left = rect.left;
    if (left + menuW > vpW - 12) left = Math.max(12, vpW - menuW - 12);

    menuEl.style.top = `${Math.round(top)}px`;
    menuEl.style.left = `${Math.round(left)}px`;
    menuEl.style.right = 'auto';
    menuEl.style.visibility = 'visible';
}

function closeAllDeptModalDropdowns() {
    [
        'add-dept-hod-dropdown-menu',
        'edit-dept-hod-dropdown-menu',
        'add-dept-parent-dropdown-menu',
        'edit-dept-parent-dropdown-menu',
        'perm-role-dropdown-menu'
    ].forEach(id => {
        const m = document.getElementById(id);
        if (m) m.style.display = 'none';
    });
    const permBtn = document.getElementById('perm-role-picker-btn');
    if (permBtn) permBtn.classList.remove('is-open');
}

function syncDeptHodTriggerDisplay(prefix, selectedHodId) {
    const labelSpan = document.getElementById(`${prefix}-dept-hod-selected-name`);
    const avatarBox = document.getElementById(`${prefix}-dept-hod-avatar`);
    const emp = (AppState.employees || []).find(e => e.id == selectedHodId);

    if (labelSpan) {
        if (emp) {
            labelSpan.textContent = `${emp.name}${emp.designation ? ' — ' + emp.designation : ''}`;
            labelSpan.classList.remove('is-placeholder');
        } else {
            labelSpan.textContent = 'No HOD appointed';
            labelSpan.classList.add('is-placeholder');
        }
    }
    if (avatarBox) {
        if (emp) {
            const initial = emp.name ? emp.name.charAt(0).toUpperCase() : 'H';
            avatarBox.style.display = 'inline-flex';
            avatarBox.innerHTML = emp.avatar
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`
                : `<span>${escapeHtml(initial)}</span>`;
        } else {
            avatarBox.style.display = 'none';
            avatarBox.innerHTML = '';
        }
    }
}

function renderDeptHodDropdownList(prefix, employees) {
    const list = document.getElementById(`${prefix}-dept-hod-dropdown-list`);
    if (!list) return;

    list.innerHTML = '';
    const currentVal = document.getElementById(`${prefix}-dept-hod`)?.value || '';
    const onSelect = (id) => (prefix === 'add' ? selectAddDeptHod(id) : selectEditDeptHod(id));

    // Option 1: No HOD
    const noneItem = document.createElement('div');
    noneItem.className = `dept-menu-item ${!currentVal ? 'selected' : ''}`;
    noneItem.onclick = () => onSelect('');
    noneItem.innerHTML = `
        <div class="dept-menu-avatar-none">—</div>
        <div class="dept-menu-item-text">
            <div class="dept-menu-item-name" style="color: var(--text-muted); font-style: italic; font-weight: 500;">No HOD appointed</div>
        </div>
        ${!currentVal ? '<span class="dept-menu-check">✓</span>' : ''}
    `;
    list.appendChild(noneItem);

    if (!employees || employees.length === 0) {
        list.innerHTML += '<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employee found</div>';
        return;
    }

    employees.forEach(emp => {
        const isSelected = currentVal == emp.id;
        const item = document.createElement('div');
        item.className = `dept-menu-item ${isSelected ? 'selected' : ''}`;
        item.onclick = () => onSelect(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : 'U';
        const avatarHtml = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" class="dept-menu-avatar-img" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div class=\\'dept-menu-avatar\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div class="dept-menu-avatar">${escapeHtml(avatarInitial)}</div>`;

        item.innerHTML = `
            ${avatarHtml}
            <div class="dept-menu-item-text">
                <div class="dept-menu-item-name">${escapeHtml(emp.name)}</div>
                <div class="dept-menu-item-sub">${escapeHtml(emp.designation || 'Staff')}</div>
            </div>
            ${isSelected ? '<span class="dept-menu-check">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function initAddDeptHodDropdown(selectedHodId = '') {
    const hiddenInput = document.getElementById('add-dept-hod');
    if (hiddenInput) hiddenInput.value = selectedHodId || '';
    syncDeptHodTriggerDisplay('add', selectedHodId);
    renderDeptHodDropdownList('add', AppState.employees || []);
}

function renderAddDeptHodDropdownList(employees) {
    renderDeptHodDropdownList('add', employees);
}

function filterAddDeptHodDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const list = AppState.employees || [];
    if (!q) {
        renderDeptHodDropdownList('add', list);
        return;
    }
    const filtered = list.filter(emp => {
        const name = (emp.name || '').toLowerCase();
        const email = (emp.email || '').toLowerCase();
        const desig = (emp.designation || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(emp.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return name.includes(q) || email.includes(q) || desig.includes(q) || dept.includes(q) ||
            code.includes(q) || autoCode.includes(q) ||
            (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ));
    });
    renderDeptHodDropdownList('add', filtered);
}

function toggleAddDeptHodDropdown() {
    const menu = document.getElementById('add-dept-hod-dropdown-menu');
    const btn = document.getElementById('add-dept-hod-dropdown-btn');
    const input = document.getElementById('add-dept-hod-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    closeAllDeptModalDropdowns();
    if (!isVisible) {
        if (input) input.value = '';
        filterAddDeptHodDropdown('');
        positionDeptFloatingMenu(btn, menu);
        if (input) setTimeout(() => input.focus(), 40);
    }
}

function selectAddDeptHod(empId) {
    closeAllDeptModalDropdowns();
    const hiddenInput = document.getElementById('add-dept-hod');
    if (hiddenInput) hiddenInput.value = empId;
    syncDeptHodTriggerDisplay('add', empId);
    renderDeptHodDropdownList('add', AppState.employees || []);
}

function initEditDeptHodDropdown(selectedHodId = '') {
    const hiddenInput = document.getElementById('edit-dept-hod');
    if (hiddenInput) hiddenInput.value = selectedHodId || '';
    syncDeptHodTriggerDisplay('edit', selectedHodId);
    renderDeptHodDropdownList('edit', AppState.employees || []);
}

function renderEditDeptHodDropdownList(employees) {
    renderDeptHodDropdownList('edit', employees);
}

function filterEditDeptHodDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const list = AppState.employees || [];
    if (!q) {
        renderDeptHodDropdownList('edit', list);
        return;
    }
    const filtered = list.filter(emp => {
        const name = (emp.name || '').toLowerCase();
        const email = (emp.email || '').toLowerCase();
        const desig = (emp.designation || '').toLowerCase();
        const dept = (emp.department_name || '').toLowerCase();
        const code = (emp.emp_code || emp.employee_code || '').toLowerCase();
        const autoCode = `dp-${String(emp.id).padStart(3, '0')}`.toLowerCase();
        const cleanCode = code.replace(/[^a-z0-9]/g, '');
        const cleanAuto = autoCode.replace(/[^a-z0-9]/g, '');

        return name.includes(q) || email.includes(q) || desig.includes(q) || dept.includes(q) ||
            code.includes(q) || autoCode.includes(q) ||
            (cleanQ && cleanCode.includes(cleanQ)) || (cleanQ && cleanAuto.includes(cleanQ));
    });
    renderDeptHodDropdownList('edit', filtered);
}

function toggleEditDeptHodDropdown() {
    const menu = document.getElementById('edit-dept-hod-dropdown-menu');
    const btn = document.getElementById('edit-dept-hod-dropdown-btn');
    const input = document.getElementById('edit-dept-hod-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    closeAllDeptModalDropdowns();
    if (!isVisible) {
        if (input) input.value = '';
        filterEditDeptHodDropdown('');
        positionDeptFloatingMenu(btn, menu);
        if (input) setTimeout(() => input.focus(), 40);
    }
}

function selectEditDeptHod(empId) {
    closeAllDeptModalDropdowns();
    const hiddenInput = document.getElementById('edit-dept-hod');
    if (hiddenInput) hiddenInput.value = empId;
    syncDeptHodTriggerDisplay('edit', empId);
    renderDeptHodDropdownList('edit', AppState.employees || []);
}

// Global click & Escape listener to close department/permissions floating dropdowns when clicking outside
document.addEventListener('click', (e) => {
    ['add', 'edit'].forEach(prefix => {
        const hWrap = document.getElementById(`${prefix}-dept-hod-search-wrapper`);
        const hMenu = document.getElementById(`${prefix}-dept-hod-dropdown-menu`);
        if (hWrap && hMenu && !hWrap.contains(e.target) && !hMenu.contains(e.target)) {
            hMenu.style.display = 'none';
        }
        const pWrap = document.getElementById(`${prefix}-dept-parent-search-wrapper`);
        const pMenu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
        if (pWrap && pMenu && !pWrap.contains(e.target) && !pMenu.contains(e.target)) {
            pMenu.style.display = 'none';
        }
    });
    const rWrap = document.getElementById('perm-role-picker-wrapper');
    const rMenu = document.getElementById('perm-role-dropdown-menu');
    if (rWrap && rMenu && !rWrap.contains(e.target) && !rMenu.contains(e.target)) {
        rMenu.style.display = 'none';
        const rBtn = document.getElementById('perm-role-picker-btn');
        if (rBtn) rBtn.classList.remove('is-open');
    }
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAllDeptModalDropdowns();
});
window.addEventListener('resize', closeAllDeptModalDropdowns);

let _deptParentOptionsCache = { add: [], edit: [] };

function initDeptParentDropdown(prefix, selectedParentId, excludeDeptId = null) {
    const hiddenInput = document.getElementById(`${prefix}-dept-parent`);
    const selectedLabel = document.getElementById(`${prefix}-dept-parent-selected-name`);
    const menu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
    const searchInput = document.getElementById(`${prefix}-dept-parent-search-input`);

    if (menu) menu.style.display = 'none';
    if (searchInput) searchInput.value = '';

    const options = [];
    (AppState.departments || []).forEach(d => {
        if (prefix === 'add') {
            if (!d.parent_id) options.push(d);
        } else {
            if (parseInt(d.id, 10) !== parseInt(excludeDeptId, 10) && parseInt(d.parent_id || 0, 10) !== parseInt(excludeDeptId, 10)) {
                options.push(d);
            }
        }
    });
    _deptParentOptionsCache[prefix] = options;

    const selIdStr = selectedParentId ? String(selectedParentId) : '';
    if (hiddenInput) hiddenInput.value = selIdStr;

    const matched = options.find(d => String(d.id) === selIdStr);
    if (selectedLabel) {
        selectedLabel.textContent = matched ? matched.name : 'None (Top-Level Department)';
    }

    renderDeptParentDropdownList(prefix, '');
}

function toggleDeptParentDropdown(prefix) {
    const menu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
    const btn = document.getElementById(`${prefix}-dept-parent-dropdown-btn`);
    const searchInput = document.getElementById(`${prefix}-dept-parent-search-input`);
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    closeAllDeptModalDropdowns();
    if (!isOpen) {
        if (searchInput) searchInput.value = '';
        renderDeptParentDropdownList(prefix, '');
        positionDeptFloatingMenu(btn, menu);
        if (searchInput) setTimeout(() => searchInput.focus(), 40);
    }
}

function filterDeptParentDropdown(prefix, query) {
    renderDeptParentDropdownList(prefix, query);
}

function renderDeptParentDropdownList(prefix, query = '') {
    const listEl = document.getElementById(`${prefix}-dept-parent-dropdown-list`);
    const currentVal = document.getElementById(`${prefix}-dept-parent`)?.value || '';
    if (!listEl) return;

    const q = (query || '').trim().toLowerCase();
    const options = _deptParentOptionsCache[prefix] || [];
    listEl.innerHTML = '';

    // Always include "None (Top-Level)" option when search is empty or matches
    if (!q || 'none top-level main department'.includes(q)) {
        const noneItem = document.createElement('div');
        const isSel = !currentVal;
        noneItem.className = `dept-menu-item ${isSel ? 'selected' : ''}`;
        noneItem.innerHTML = `<div class="dept-menu-item-text"><div class="dept-menu-item-name" style="color: ${isSel ? 'var(--primary)' : 'var(--text-muted)'};">None (Top-Level Department)</div></div>${isSel ? '<span class="dept-menu-check">✓</span>' : ''}`;
        noneItem.onclick = () => selectDeptParentOption(prefix, '', 'None (Top-Level Department)');
        listEl.appendChild(noneItem);
    }

    const filtered = options.filter(d => !q || (d.name || '').toLowerCase().includes(q) || (d.hod_name || '').toLowerCase().includes(q));

    if (filtered.length === 0 && q) {
        listEl.innerHTML += '<div style="padding: 10px; text-align: center; font-size: 12px; color: var(--text-muted); font-style: italic;">No matching departments found</div>';
        return;
    }

    filtered.forEach(d => {
        const isSel = String(d.id) === String(currentVal);
        const item = document.createElement('div');
        item.className = `dept-menu-item ${isSel ? 'selected' : ''}`;
        const subMeta = d.hod_name ? `<div class="dept-menu-item-sub">HOD: ${escapeHtml(d.hod_name)}</div>` : '';
        item.innerHTML = `<div class="dept-menu-item-text"><div class="dept-menu-item-name">${escapeHtml(d.name)}</div>${subMeta}</div>${isSel ? '<span class="dept-menu-check">✓</span>' : ''}`;
        item.onclick = () => selectDeptParentOption(prefix, String(d.id), d.name);
        listEl.appendChild(item);
    });
}

function selectDeptParentOption(prefix, deptId, labelText) {
    const hiddenInput = document.getElementById(`${prefix}-dept-parent`);
    const selectedLabel = document.getElementById(`${prefix}-dept-parent-selected-name`);
    const menu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
    if (hiddenInput) hiddenInput.value = deptId;
    if (selectedLabel) selectedLabel.textContent = labelText;
    if (menu) menu.style.display = 'none';
}

function openAddDepartmentModal() {
    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItCanManage = AppState.currentUser && AppState.currentUser.role === 'it_admin' && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isHr = AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
    if (!isSuperAdmin && !isHr && !isItCanManage) {
        showToast("Access Denied: Only Super Admin and HR can create departments. HODs can only create teams.", "error");
        return;
    }

    const form = document.getElementById('add-department-form');
    if (form) form.reset();

    // Populate searchable parent department dropdown
    initDeptParentDropdown('add', '', null);

    initAddDeptHodDropdown('');

    openModal('add-department-modal');
}

async function handleSaveDepartmentSubmit(e) {
    if (e) e.preventDefault();

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItCanManage = AppState.currentUser && AppState.currentUser.role === 'it_admin' && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isHr = AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
    if (!isSuperAdmin && !isHr && !isItCanManage) {
        showToast("Access Denied: Only Super Admin and HR can create departments. HODs can only create teams.", "error");
        return;
    }

    const name = document.getElementById('add-dept-name')?.value.trim();
    const parentId = document.getElementById('add-dept-parent')?.value;
    const description = document.getElementById('add-dept-description')?.value.trim();
    const hodId = document.getElementById('add-dept-hod')?.value;

    if (!name) {
        showToast("Department name is required.", "error");
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create_department',
                name,
                parent_id: parentId || null,
                description,
                hod_id: hodId || null
            })
        });
        const data = await res.json().catch(() => null);

        if (data && data.success) {
            showToast(data.message, "success");
            closeModal('add-department-modal');
            await loadEmployeeDirectory();
        } else {
            showToast((data && data.message) ? data.message : "Failed to create department. Please try again.", "error");
        }
    } catch (err) {
        console.error("Error creating department:", err);
        showToast("Network error creating department.", "error");
    }
}

function openEditDepartmentModal(deptId) {
    const dept = (AppState.departments || []).find(d => parseInt(d.id, 10) === parseInt(deptId, 10));
    if (!dept) return;

    document.getElementById('edit-dept-id').value = dept.id;
    document.getElementById('edit-dept-name').value = dept.name;
    document.getElementById('edit-dept-description').value = dept.description || '';

    // Populate searchable parent department dropdown
    initDeptParentDropdown('edit', dept.parent_id || '', deptId);

    initEditDeptHodDropdown(dept.hod_id || '');

    openModal('edit-department-modal');
}

async function handleEditDepartmentSubmit(e) {
    if (e) e.preventDefault();

    const id = document.getElementById('edit-dept-id')?.value;
    const name = document.getElementById('edit-dept-name')?.value.trim();
    const parentId = document.getElementById('edit-dept-parent')?.value;
    const description = document.getElementById('edit-dept-description')?.value.trim();
    const hodId = document.getElementById('edit-dept-hod')?.value;

    if (!id || !name) {
        showToast("Department name is required.", "error");
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_department',
                id,
                name,
                parent_id: parentId || null,
                description,
                hod_id: hodId || null
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('edit-department-modal');
            await loadEmployeeDirectory();
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update department.", "error");
    }
}

async function deleteDepartment(deptId) {
    const dept = (AppState.departments || []).find(d => parseInt(d.id, 10) === parseInt(deptId, 10));
    const deptName = dept ? dept.name : 'this department';

    const confirmed = await showConfirmDialog({
        title: "Delete Department",
        message: `Are you sure you want to remove ${deptName}?`,
        detail: "Associated teams and tracking configurations may also be affected.",
        confirmText: "Delete Department",
        cancelText: "Cancel",
        type: "danger",
        icon: "🏢"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_department',
                id: deptId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "info");
            await loadEmployeeDirectory();
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to delete department.", "error");
    }
}

// ==========================================
// TEAM CRUD MODALS & HANDLERS
// ==========================================

function openAddTeamModal(preselectedDeptId) {
    const form = document.getElementById('add-team-form');
    if (form) form.reset();

    const deptSelect = document.getElementById('add-team-dept');
    if (deptSelect) {
        deptSelect.innerHTML = '';
        const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
        const isHr = AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
        const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
        const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;
        const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));

        (AppState.departments || []).forEach(d => {
            const dId = parseInt(d.id, 10);
            if (isSuperAdmin || isHr || (isHod && managedDeptIds.includes(dId)) || dId === userDeptId) {
                const opt = document.createElement('option');
                opt.value = d.id;
                opt.textContent = d.parent_name ? `${d.name} (${d.parent_name} Sub-Unit)` : d.name;
                if (preselectedDeptId && dId === parseInt(preselectedDeptId, 10)) {
                    opt.selected = true;
                } else if (!preselectedDeptId && dId === userDeptId) {
                    opt.selected = true;
                }
                deptSelect.appendChild(opt);
            }
        });
    }

    openModal('add-team-modal');
}

async function handleSaveTeamSubmit(e) {
    if (e) e.preventDefault();

    const deptId = document.getElementById('add-team-dept')?.value;
    const name = document.getElementById('add-team-name')?.value.trim();
    const description = document.getElementById('add-team-description')?.value.trim();

    if (!name || !deptId) {
        showToast("Team name and parent department are required.", "error");
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create_team',
                department_id: deptId,
                name,
                description
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('add-team-modal');
            await loadEmployeeDirectory();

            const drilldownModal = document.getElementById('department-drilldown-modal');
            if (drilldownModal && drilldownModal.classList.contains('active')) {
                openDepartmentDrilldown(deptId);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to create team.", "error");
    }
}

function openEditTeamModal(teamId) {
    const team = (AppState.teams || []).find(t => parseInt(t.id, 10) === parseInt(teamId, 10));
    if (!team) return;

    document.getElementById('edit-team-id').value = team.id;
    document.getElementById('edit-team-name').value = team.name;
    document.getElementById('edit-team-description').value = team.description || '';

    const deptSelect = document.getElementById('edit-team-dept');
    if (deptSelect) {
        deptSelect.innerHTML = '';
        const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
        const isHr = AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
        const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
        const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;
        const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));

        (AppState.departments || []).forEach(d => {
            const dId = parseInt(d.id, 10);
            if (isSuperAdmin || isHr || (isHod && managedDeptIds.includes(dId)) || dId === userDeptId) {
                const opt = document.createElement('option');
                opt.value = d.id;
                opt.textContent = d.parent_name ? `${d.name} (${d.parent_name} Sub-Unit)` : d.name;
                if (dId === parseInt(team.department_id, 10)) {
                    opt.selected = true;
                }
                deptSelect.appendChild(opt);
            }
        });
    }

    openModal('edit-team-modal');
}

async function handleEditTeamSubmit(e) {
    if (e) e.preventDefault();

    const id = document.getElementById('edit-team-id')?.value;
    const deptId = document.getElementById('edit-team-dept')?.value;
    const name = document.getElementById('edit-team-name')?.value.trim();
    const description = document.getElementById('edit-team-description')?.value.trim();

    if (!id || !name) {
        showToast("Team name is required.", "error");
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_team',
                id,
                department_id: deptId,
                name,
                description
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('edit-team-modal');
            await loadEmployeeDirectory();

            const drilldownModal = document.getElementById('department-drilldown-modal');
            if (drilldownModal && drilldownModal.classList.contains('active')) {
                openDepartmentDrilldown(deptId);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update team.", "error");
    }
}

async function deleteTeam(teamId, deptId) {
    const team = (AppState.teams || []).find(t => parseInt(t.id, 10) === parseInt(teamId, 10));
    const teamName = team ? team.name : 'this team';

    const confirmed = await showConfirmDialog({
        title: "Delete Team",
        message: `Are you sure you want to remove team "${teamName}"?`,
        detail: "Assigned staff members will be reset to Unassigned.",
        confirmText: "Delete Team",
        cancelText: "Cancel",
        type: "danger",
        icon: "👥"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_team',
                id: teamId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "info");
            await loadEmployeeDirectory();
            if (deptId) {
                openDepartmentDrilldown(deptId);
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to delete team.", "error");
    }
}

// ==========================================
// DYNAMIC DEPT & TEAM SELECTOR POPULATOR
// ==========================================

function populateModalDeptTeamSelects(deptSelectId, teamSelectId, selectedDeptId, selectedTeamId) {
    const deptEl = document.getElementById(deptSelectId);
    const teamEl = document.getElementById(teamSelectId);

    if (deptEl) {
        deptEl.innerHTML = '<option value="">-- Select Department --</option>';
        (AppState.departments || []).forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.parent_name ? `🏢 ${d.name} (${d.parent_name} Sub-Unit)` : `🏢 ${d.name}`;
            if (selectedDeptId && parseInt(d.id, 10) === parseInt(selectedDeptId, 10)) {
                opt.selected = true;
            }
            deptEl.appendChild(opt);
        });

        deptEl.onchange = function () {
            filterModalTeamsByDepartment(this.value, teamSelectId, null);
        };
    }

    const initialDeptId = selectedDeptId || (deptEl ? deptEl.value : null);
    filterModalTeamsByDepartment(initialDeptId, teamSelectId, selectedTeamId);
}

function filterModalTeamsByDepartment(deptId, teamSelectId, selectedTeamId) {
    const teamEl = document.getElementById(teamSelectId);
    if (!teamEl) return;

    teamEl.innerHTML = '<option value="">-- Unassigned --</option>';

    if (!deptId) return;

    const filteredTeams = (AppState.teams || []).filter(t =>
        t.department_id && parseInt(t.department_id, 10) === parseInt(deptId, 10)
    );

    filteredTeams.forEach(t => {
        const opt = document.createElement('option');
        opt.value = t.id;
        opt.textContent = t.name;
        if (selectedTeamId && parseInt(t.id, 10) === parseInt(selectedTeamId, 10)) {
            opt.selected = true;
        }
        teamEl.appendChild(opt);
    });
}

// ==========================================
// LOGIN CREDENTIALS TOGGLE HELPER
// ==========================================

function syncWorksheetToggleForRole(prefix, roleVal) {
    const chk = document.getElementById(`${prefix}-emp-requires-worksheet`);
    if (!chk) return;
    const nonSheetRoles = ['super_admin', 'admin', 'hr', 'it_admin', 'hod'];
    chk.checked = !nonSheetRoles.includes(String(roleVal || 'employee').toLowerCase());
}

function toggleLoginCredentialsSection(prefix, isEnabled) {
    const fields = document.getElementById(`${prefix}-emp-login-fields`);
    const notice = document.getElementById(`${prefix}-emp-no-login-notice`);
    const emailReq = document.getElementById(`${prefix}-emp-email-required-mark`);
    const emailInput = document.getElementById(`${prefix}-emp-email`);
    const pwdInput = document.getElementById(`${prefix}-emp-password`);
    const roleSelect = document.getElementById(`${prefix}-emp-role`);
    const wsCheck = document.getElementById(`${prefix}-emp-requires-worksheet`);

    if (fields) fields.style.display = isEnabled ? 'block' : 'none';
    if (notice) notice.style.display = isEnabled ? 'none' : 'block';
    if (emailReq) emailReq.style.display = isEnabled ? 'inline' : 'none';
    if (emailInput) emailInput.required = !!isEnabled;
    if (pwdInput) {
        // Password is only required when creating a new employee with login enabled.
        // For editing existing employees, password is ALWAYS optional (leave blank to keep current password).
        pwdInput.required = (prefix === 'add' && !!isEnabled);
    }
    if (roleSelect && (!AppState.currentUser || AppState.currentUser.role !== 'hod')) {
        roleSelect.disabled = !isEnabled;
        roleSelect.style.opacity = isEnabled ? '1' : '0.6';
    }
    if (wsCheck && isEnabled && !wsCheck.dataset.explicitlyLoaded) {
        syncWorksheetToggleForRole(prefix, roleSelect ? roleSelect.value : 'employee');
    }
}

// Global Password Visibility Toggle
// Password visibility toggle is defined globally in app.js (togglePasswordInputVisibility)


// ==========================================
// EMPLOYEE CRUD MODALS & SUBMISSIONS
// ==========================================

async function handleAvatarFileSelect(input, previewId, base64HiddenId, mode = 'add') {
    const file = input.files[0];
    if (!file) return;

    if (file.size > 500 * 1024) {
        showToast("Profile image must be under 500 KB.", "error");
        input.value = '';
        return;
    }

    const applyPreview = (base64) => {
        const hiddenInput = document.getElementById(base64HiddenId);
        if (hiddenInput) hiddenInput.value = base64;
        const preview = document.getElementById(previewId);
        if (preview) {
            preview.innerHTML = '';
            preview.style.backgroundImage = `url(${base64})`;
            preview.style.backgroundSize = 'cover';
            preview.style.backgroundPosition = 'center center';
            preview.style.border = '2px solid var(--primary)';
        }
        const clearBtn = document.getElementById(`${mode}-emp-avatar-clear-btn`);
        if (clearBtn) clearBtn.style.display = 'inline-flex';
    };

    if (typeof window.compressAvatarImageFile === 'function') {
        try {
            const compressed = await window.compressAvatarImageFile(file, 320);
            applyPreview(compressed);
            return;
        } catch (e) {}
    }

    const reader = new FileReader();
    reader.onload = function (e) {
        applyPreview(e.target.result);
    };
    reader.readAsDataURL(file);
}

function clearAvatarPreview(mode = 'add') {
    const fileInput = document.getElementById(`${mode}-emp-avatar-file`);
    const hiddenInput = document.getElementById(`${mode}-emp-avatar-base64`);
    const preview = document.getElementById(`${mode}-emp-avatar-preview`);
    const clearBtn = document.getElementById(`${mode}-emp-avatar-clear-btn`);

    if (fileInput) fileInput.value = '';
    if (hiddenInput) hiddenInput.value = (mode === 'edit') ? '__REMOVE__' : '';
    if (clearBtn) clearBtn.style.display = 'none';

    if (preview) {
        preview.style.backgroundImage = 'none';
        preview.style.border = '';
        preview.innerHTML = `
            <svg class="emp-photo-ico" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            <span class="emp-photo-ph-lbl">Passport<br>Photo</span>
        `;
    }
}

// ==========================================
// Standardized Shift Timing & Policy Helpers
// ==========================================
function formatTime24to12(timeStr) {
    if (!timeStr) return '';
    const parts = timeStr.split(':');
    let h = parseInt(parts[0], 10);
    const m = parts[1] || '00';
    if (isNaN(h)) return '';
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12;
    if (h === 0) h = 12;
    return `${h}:${m} ${ampm}`;
}

function formatTime12to24(timeStr) {
    if (!timeStr) return '';
    const match = timeStr.trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i);
    if (!match) return '';
    let h = parseInt(match[1], 10);
    const m = match[2];
    const ampm = (match[3] || 'AM').toUpperCase();
    if (ampm === 'PM' && h < 12) h += 12;
    if (ampm === 'AM' && h === 12) h = 0;
    return `${String(h).padStart(2, '0')}:${m}`;
}

function handleEmploymentTypeChange(mode, val) {
    const prefix = mode === 'add' ? 'add-emp-' : 'edit-emp-';
    const annInput = document.getElementById(prefix + 'annual-quota');
    const casInput = document.getElementById(prefix + 'casual-quota');
    const sickInput = document.getElementById(prefix + 'sick-quota');
    if (val === 'internship') {
        if (annInput) annInput.value = 0;
        if (casInput) casInput.value = 0;
        if (sickInput) sickInput.value = 0;
    } else if (val === 'full_time') {
        if (annInput && parseInt(annInput.value, 10) === 0) annInput.value = 14;
        if (casInput && parseInt(casInput.value, 10) === 0) casInput.value = 10;
        if (sickInput && parseInt(sickInput.value, 10) === 0) sickInput.value = 8;
    }
}

function handleShiftTimingPresetChange(prefix) {
    const select = document.getElementById(`${prefix}-emp-shift-timing-select`);
    const customBox = document.getElementById(`${prefix}-emp-custom-timing-box`);
    const hiddenInput = document.getElementById(`${prefix}-emp-shift-timing`);
    const policySelect = document.getElementById(`${prefix}-emp-shift-policy`);
    if (!select || !hiddenInput) return;

    if (select.value === 'custom') {
        if (customBox) customBox.style.display = 'flex';
        syncCustomShiftTiming(prefix);
    } else if (select.value === 'Flexible Hours') {
        if (customBox) customBox.style.display = 'none';
        hiddenInput.value = 'Flexible Hours';
        if (policySelect && policySelect.value !== 'flexible') {
            policySelect.value = 'flexible';
        }
    } else {
        if (customBox) customBox.style.display = 'none';
        hiddenInput.value = select.value;
        if (policySelect && policySelect.value === 'flexible') {
            policySelect.value = 'fixed';
        }
    }
}

function syncCustomShiftTiming(prefix) {
    const startInput = document.getElementById(`${prefix}-emp-custom-start`);
    const endInput = document.getElementById(`${prefix}-emp-custom-end`);
    const hiddenInput = document.getElementById(`${prefix}-emp-shift-timing`);
    if (!startInput || !endInput || !hiddenInput) return;

    const startVal = startInput.value || '10:00';
    const endVal = endInput.value || '18:00';

    const start12 = formatTime24to12(startVal);
    const end12 = formatTime24to12(endVal);

    if (start12 && end12) {
        hiddenInput.value = `${start12} TO ${end12}`;
    }
}

function setShiftTimingDropdownValue(prefix, timingValue) {
    const select = document.getElementById(`${prefix}-emp-shift-timing-select`);
    const customBox = document.getElementById(`${prefix}-emp-custom-timing-box`);
    const hiddenInput = document.getElementById(`${prefix}-emp-shift-timing`);
    const startInput = document.getElementById(`${prefix}-emp-custom-start`);
    const endInput = document.getElementById(`${prefix}-emp-custom-end`);
    if (!select || !hiddenInput) return;

    const val = (timingValue || '').trim();
    hiddenInput.value = val || '10:00 AM TO 6:00 PM';

    if (!val || val === '10:00 AM TO 6:00 PM') {
        select.value = '10:00 AM TO 6:00 PM';
        if (customBox) customBox.style.display = 'none';
        return;
    }

    if (val.toLowerCase().includes('flex')) {
        select.value = 'Flexible Hours';
        if (customBox) customBox.style.display = 'none';
        return;
    }

    let found = false;
    for (let i = 0; i < select.options.length; i++) {
        const optVal = select.options[i].value;
        if (optVal.toLowerCase() === val.toLowerCase() || optVal.toUpperCase().replace(/\s+/g, ' ') === val.toUpperCase().replace(/\s+/g, ' ')) {
            select.value = optVal;
            found = true;
            break;
        }
    }

    if (found) {
        if (customBox) customBox.style.display = 'none';
    } else {
        select.value = 'custom';
        if (customBox) customBox.style.display = 'flex';

        const parts = val.split(/\s+(?:TO|-)\s+/i);
        if (parts.length === 2 && startInput && endInput) {
            const start24 = formatTime12to24(parts[0].trim());
            const end24 = formatTime12to24(parts[1].trim());
            if (start24) startInput.value = start24;
            if (end24) endInput.value = end24;
        }
    }
}

function handleShiftPolicyChange(prefix, policy) {
    const timingSelect = document.getElementById(`${prefix}-emp-shift-timing-select`);
    const hoursSelect = document.getElementById(`${prefix}-emp-shift-hours`);
    if (policy === 'flexible') {
        if (timingSelect) setShiftTimingDropdownValue(prefix, 'Flexible Hours');
        if (hoursSelect && hoursSelect.value === '8.0') hoursSelect.value = '0.0';
    } else {
        if (timingSelect && timingSelect.value === 'Flexible Hours') {
            setShiftTimingDropdownValue(prefix, '10:00 AM TO 6:00 PM');
        }
        if (hoursSelect && hoursSelect.value === '0.0') {
            hoursSelect.value = '8.0';
        }
    }
}

function openAddEmployeeModal() {
    document.getElementById('add-employee-form')?.reset();
    populateModalDeptTeamSelects('add-emp-dept', 'add-emp-team', null, null);

    const isHodUser = AppState.currentUser && AppState.currentUser.role === 'hod';
    const isItAdminUser = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isHr = !isItAdminUser && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
    const canManageSalary = (isSuperAdmin || isHr) && !isHodUser && !isItAdminUser;

    const addSalarySec = document.getElementById('add-emp-salary-section');
    if (addSalarySec) {
        addSalarySec.style.display = canManageSalary ? '' : 'none';
    }

    const addRoleSelect = document.getElementById('add-emp-role');
    if (addRoleSelect) {
        Array.from(addRoleSelect.options).forEach(opt => {
            if (opt.value === 'super_admin' || opt.value === 'hr') {
                opt.disabled = isItAdminUser;
                opt.style.display = isItAdminUser ? 'none' : '';
            }
        });
    }
    const addRoleBadge = document.getElementById('add-emp-role-badge');
    const addDeptSelect = document.getElementById('add-emp-dept');

    if (isHodUser) {
        if (addRoleSelect) {
            addRoleSelect.value = 'employee';
            addRoleSelect.style.display = 'none';
        }
        if (addRoleBadge) {
            addRoleBadge.style.display = 'flex';
            addRoleBadge.textContent = '👤 Staff Member';
        }
        if (addDeptSelect) {
            const currentFilterDept = document.getElementById('emp-dir-filter-dept')?.value;
            const defaultDeptId = (currentFilterDept && (AppState.departments || []).some(d => parseInt(d.id, 10) === parseInt(currentFilterDept, 10)))
                ? currentFilterDept
                : (AppState.currentUser.department_id || (AppState.departments[0] ? AppState.departments[0].id : ''));
            addDeptSelect.value = defaultDeptId;
            addDeptSelect.disabled = (AppState.departments || []).length <= 1;
            filterModalTeamsByDepartment(addDeptSelect.value, 'add-emp-team', null);
        }
    } else {
        if (addRoleSelect) {
            addRoleSelect.style.display = 'block';
            addRoleSelect.disabled = false;
        }
        if (addRoleBadge) {
            addRoleBadge.style.display = 'none';
        }
        if (addDeptSelect) {
            addDeptSelect.disabled = false;
        }
    }

    const canLoginCheck = document.getElementById('add-emp-can-login');
    if (canLoginCheck) canLoginCheck.checked = false;
    const addWsCheck = document.getElementById('add-emp-requires-worksheet');
    if (addWsCheck) {
        delete addWsCheck.dataset.explicitlyLoaded;
        addWsCheck.checked = true;
    }
    toggleLoginCredentialsSection('add', false);

    const addPwdInput = document.getElementById('add-emp-password');
    if (addPwdInput) {
        addPwdInput.value = '';
        addPwdInput.type = 'password';
    }
    updatePasswordStrengthUI('add-emp-password', 'add-emp-pwd-strength');
    const addEyeBtn = document.querySelector("#add-employee-modal .btn-eye-toggle");
    if (addEyeBtn && typeof DP_EYE_SHOW_SVG !== 'undefined') addEyeBtn.innerHTML = DP_EYE_SHOW_SVG;

    const desigInput = document.getElementById('add-emp-designation');
    if (desigInput) desigInput.value = '';

    const codeInput = document.getElementById('add-emp-code');
    if (codeInput) codeInput.value = '';

    const phoneInput = document.getElementById('add-emp-phone');
    if (phoneInput) phoneInput.value = '';

    const fatherInput = document.getElementById('add-emp-father-name');
    if (fatherInput) fatherInput.value = '';

    const cnicInput = document.getElementById('add-emp-cnic');
    if (cnicInput) cnicInput.value = '';

    const bankSelect = document.getElementById('add-emp-bank-name');
    if (bankSelect) bankSelect.value = 'UBL';

    const accountInput = document.getElementById('add-emp-bank-account');
    if (accountInput) accountInput.value = '';

    const fixedAllowInput = document.getElementById('add-emp-fixed-allowance');
    if (fixedAllowInput) fixedAllowInput.value = '';

    clearAvatarPreview('add');

    const shiftSelect = document.getElementById('add-emp-shift-hours');
    if (shiftSelect) shiftSelect.value = '8.0';

    const salaryInput = document.getElementById('add-emp-salary');
    if (salaryInput) salaryInput.value = '';

    const joinInput = document.getElementById('add-emp-joining-date');
    if (joinInput) joinInput.value = new Date().toISOString().slice(0, 10);

    const annInput = document.getElementById('add-emp-annual-quota');
    if (annInput) annInput.value = '14';

    const casInput = document.getElementById('add-emp-casual-quota');
    if (casInput) casInput.value = '10';

    const sickInput = document.getElementById('add-emp-sick-quota');
    if (sickInput) sickInput.value = '8';

    const offSelect = document.getElementById('add-emp-weekly-off');
    if (offSelect) offSelect.value = 'Sunday';

    const policySelect = document.getElementById('add-emp-shift-policy');
    if (policySelect) policySelect.value = 'fixed';

    const graceInput = document.getElementById('add-emp-late-grace');
    if (graceInput) graceInput.value = '15';

    setShiftTimingDropdownValue('add', '10:00 AM TO 6:00 PM');

    openModal('add-employee-modal');
}

async function handleAddEmployeeSubmit(e) {
    if (e) e.preventDefault();

    const name = document.getElementById('add-emp-name')?.value.trim();
    const canLogin = document.getElementById('add-emp-can-login')?.checked ? 1 : 0;
    const requiresWorksheet = canLogin ? (document.getElementById('add-emp-requires-worksheet')?.checked ? 1 : 0) : 0;
    const email = document.getElementById('add-emp-email')?.value.trim();
    const password = document.getElementById('add-emp-password')?.value.trim() || '';
    let role = document.getElementById('add-emp-role')?.value || 'employee';
    const designation = document.getElementById('add-emp-designation')?.value.trim() || '';
    let deptId = document.getElementById('add-emp-dept')?.value;

    if (AppState.currentUser && AppState.currentUser.role === 'hod') {
        role = 'employee';
        if (!deptId) deptId = AppState.currentUser.department_id;
    }
    const teamId = document.getElementById('add-emp-team')?.value;
    const avatar = document.getElementById('add-emp-avatar-base64')?.value || '';

    const shiftTiming = document.getElementById('add-emp-shift-timing')?.value.trim() || '10:00 AM TO 6:00 PM';
    const weeklyOff = document.getElementById('add-emp-weekly-off')?.value || 'Sunday';

    const empCode = document.getElementById('add-emp-code')?.value.trim();
    const phone = document.getElementById('add-emp-phone')?.value.trim();
    const salutation = document.getElementById('add-emp-salutation')?.value || '';
    const relationType = document.getElementById('add-emp-relation')?.value || '';
    const fatherName = document.getElementById('add-emp-father-name')?.value.trim();
    const cnic = document.getElementById('add-emp-cnic')?.value.trim();
    const bankName = document.getElementById('add-emp-bank-name')?.value || 'UBL';
    const bankAccount = document.getElementById('add-emp-bank-account')?.value.trim();
    const fixedAllowance = parseFloat(document.getElementById('add-emp-fixed-allowance')?.value || '0');

    const expectedHours = parseFloat(document.getElementById('add-emp-shift-hours')?.value || '8.0');
    const basicSalary = parseFloat(document.getElementById('add-emp-salary')?.value || '0');
    const joiningDate = document.getElementById('add-emp-joining-date')?.value || '';
    const employmentType = document.getElementById('add-emp-employment-type')?.value || 'full_time';
    const shiftPolicy = document.getElementById('add-emp-shift-policy')?.value || 'fixed';
    const lateGraceMinutes = parseInt(document.getElementById('add-emp-late-grace')?.value || '15', 10);
    const annualQuota = parseInt(document.getElementById('add-emp-annual-quota')?.value || (employmentType === 'internship' ? '0' : '14'), 10);
    const casualQuota = parseInt(document.getElementById('add-emp-casual-quota')?.value || (employmentType === 'internship' ? '0' : '10'), 10);
    const sickQuota = parseInt(document.getElementById('add-emp-sick-quota')?.value || (employmentType === 'internship' ? '0' : '8'), 10);

    if (!name) {
        showToast("Employee name is required.", "error");
        return;
    }

    if (canLogin && !email) {
        showToast("Official email address is required when portal login access is enabled.", "error");
        return;
    }

    if (canLogin) {
        if (!password || password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
            showToast("Password must be at least 8 characters with letters and numbers (or click Generate).", "error");
            document.getElementById('add-emp-password')?.focus();
            return;
        }
    }

    try {
        const isHodUser = AppState.currentUser && AppState.currentUser.role === 'hod';
        const isItAdminUser = AppState.currentUser && AppState.currentUser.role === 'it_admin';
        const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
        const isHr = !isItAdminUser && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
        const canManageSalary = (isSuperAdmin || isHr) && !isHodUser && !isItAdminUser;

        const payload = {
            action: 'create_employee',
            name,
            emp_code: empCode,
            phone: phone,
            whatsapp_number: phone,
            salutation: salutation,
            relation_type: relationType,
            father_husband_name: fatherName,
            cnic_no: cnic,
            can_login: canLogin,
            requires_worksheet: requiresWorksheet,
            email: email || null,
            password,
            role,
            designation,
            employment_type: employmentType,
            department_id: deptId,
            team_id: teamId || null,
            avatar,
            shift_timing: shiftTiming,
            weekly_off: weeklyOff,
            shift_policy: shiftPolicy,
            late_grace_minutes: lateGraceMinutes,
            expected_hours: expectedHours,
            joining_date: joiningDate,
            annual_leave_quota: annualQuota,
            casual_leave_quota: casualQuota,
            sick_leave_quota: sickQuota
        };

        if (canManageSalary) {
            payload.bank_name = bankName;
            payload.bank_account_no = bankAccount;
            payload.fixed_allowance = fixedAllowance;
            payload.basic_salary = basicSalary;
        }

        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('add-employee-modal');
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to create employee.", "error");
    }
}

function openEditEmployeeModal(empId) {
    const emp = AppState.employees.find(e => e.id == empId);
    if (!emp) return;

    populateModalDeptTeamSelects('edit-emp-dept', 'edit-emp-team', emp.department_id, emp.team_id);

    const hasLogin = (emp.can_login != 0 && emp.can_login !== '0');
    const canLoginCheck = document.getElementById('edit-emp-can-login');
    if (canLoginCheck) canLoginCheck.checked = hasLogin;
    const editWsCheck = document.getElementById('edit-emp-requires-worksheet');
    if (editWsCheck) {
        if (hasLogin) {
            editWsCheck.dataset.explicitlyLoaded = '1';
            editWsCheck.checked = (emp.requires_worksheet != 0 && emp.requires_worksheet !== '0');
        } else {
            delete editWsCheck.dataset.explicitlyLoaded;
            editWsCheck.checked = !['super_admin', 'admin', 'hr', 'it_admin', 'hod'].includes((emp.role || 'employee').toLowerCase());
        }
    }
    toggleLoginCredentialsSection('edit', hasLogin);

    document.getElementById('edit-emp-id').value = emp.id;
    document.getElementById('edit-emp-name').value = emp.name;
    document.getElementById('edit-emp-email').value = emp.email || '';
    const pwdInput = document.getElementById('edit-emp-password');
    if (pwdInput) {
        pwdInput.value = '';
        pwdInput.required = false;
        pwdInput.type = 'password';
    }
    const editEyeBtn = document.querySelector("#edit-employee-modal .btn-eye-toggle");
    if (editEyeBtn) editEyeBtn.innerHTML = '👁️';
    let editRole = emp.role || 'employee';
    if (editRole === 'admin') editRole = 'super_admin';

    const roleSelect = document.getElementById('edit-emp-role');
    const roleBadge = document.getElementById('edit-emp-role-badge');
    const deptSelect = document.getElementById('edit-emp-dept');
    const isHodUser = AppState.currentUser && AppState.currentUser.role === 'hod';
    const isItAdminUser = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const itCanManageDir = isItAdminUser && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
    const isItLimitedMode = isItAdminUser && !itCanManageDir;
    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isHr = !isItAdminUser && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
    const canManageSalary = (isSuperAdmin || isHr) && !isHodUser && !isItAdminUser;

    // Toggle Lightweight IT Support modal UI (only when Manage Employees & Directory is OFF) vs Full Directory Edit UI (Salary & Bank always hidden for IT)
    const modalTitleEl = document.getElementById('edit-emp-modal-title');
    const modalSubEl = document.getElementById('edit-emp-modal-subtitle');
    const identityTitleEl = document.getElementById('edit-emp-identity-title');
    const photoColEl = document.getElementById('edit-emp-photo-col');
    const fatherGroupEl = document.getElementById('edit-emp-father-group');
    const legalRowEl = document.getElementById('edit-emp-legal-row');
    const deptSecEl = document.getElementById('edit-emp-dept-section');
    const nameInputEl = document.getElementById('edit-emp-name');

    if (modalTitleEl) modalTitleEl.textContent = isItLimitedMode ? 'IT Account & Biometric Support' : 'Edit Employee';
    if (modalSubEl) modalSubEl.textContent = isItLimitedMode ? 'Update official login email, password, Employee Code, and WhatsApp number.' : (isItAdminUser ? 'Update staff profile, login credentials, department, and shift details.' : 'Update staff profile, role, department, shift, and bank details.');
    if (identityTitleEl) identityTitleEl.textContent = isItLimitedMode ? 'Staff Identity, Biometric ID & WhatsApp' : 'Identity & Legal Information';
    if (photoColEl) photoColEl.style.display = isItLimitedMode ? 'none' : 'flex';
    if (fatherGroupEl) fatherGroupEl.style.display = isItLimitedMode ? 'none' : '';
    if (legalRowEl) legalRowEl.style.display = isItLimitedMode ? 'none' : '';
    if (deptSecEl) deptSecEl.style.display = isItLimitedMode ? 'none' : '';
    if (nameInputEl) {
        nameInputEl.readOnly = isItLimitedMode;
        nameInputEl.style.opacity = isItLimitedMode ? '0.75' : '';
    }

    const editSalarySec = document.getElementById('edit-emp-salary-section');
    if (editSalarySec) {
        editSalarySec.style.display = canManageSalary ? '' : 'none';
    }

    const targetIsPrivileged = ['super_admin', 'admin', 'hr'].includes((emp.role || '').toLowerCase());
    if (roleSelect) {
        roleSelect.value = editRole;
        Array.from(roleSelect.options).forEach(opt => {
            if (opt.value === 'super_admin' || opt.value === 'hr') {
                opt.disabled = isItAdminUser;
                opt.style.display = isItAdminUser ? 'none' : '';
            }
        });
        if (isHodUser || isItLimitedMode || (isItAdminUser && targetIsPrivileged)) {
            roleSelect.style.display = 'none';
        } else {
            roleSelect.style.display = 'block';
            roleSelect.disabled = false;
        }
    }

    if (roleBadge) {
        if (isHodUser || isItLimitedMode || (isItAdminUser && targetIsPrivileged)) {
            roleBadge.style.display = 'flex';
            const roleName = roleSelect ? (roleSelect.options[roleSelect.selectedIndex]?.text || '👤 Staff Member') : '👤 Staff Member';
            roleBadge.textContent = roleName;
        } else {
            roleBadge.style.display = 'none';
        }
    }

    if (deptSelect) {
        deptSelect.disabled = isHodUser && (AppState.departments || []).length <= 1;
    }

    document.getElementById('edit-emp-designation').value = emp.designation || '';

    const empTypeSelect = document.getElementById('edit-emp-employment-type');
    if (empTypeSelect) {
        empTypeSelect.value = emp.employment_type || 'full_time';
    }

    const codeInput = document.getElementById('edit-emp-code');
    if (codeInput) codeInput.value = emp.emp_code || `DP-${String(emp.id).padStart(3, '0')}`;

    const phoneInput = document.getElementById('edit-emp-phone');
    if (phoneInput) phoneInput.value = emp.phone || emp.whatsapp_number || emp.profile_phone || '';

    const salSel = document.getElementById('edit-emp-salutation');
    if (salSel) salSel.value = emp.salutation || '';
    const relSel = document.getElementById('edit-emp-relation');
    if (relSel) relSel.value = emp.relation_type || '';
    handleRelationChange('edit');

    const fatherInput = document.getElementById('edit-emp-father-name');
    if (fatherInput) fatherInput.value = emp.father_husband_name || '';

    const cnicInput = document.getElementById('edit-emp-cnic');
    if (cnicInput) cnicInput.value = emp.cnic_no || '';

    const bankSelect = document.getElementById('edit-emp-bank-name');
    if (bankSelect) bankSelect.value = canManageSalary ? (emp.bank_name || 'UBL') : 'UBL';

    const accountInput = document.getElementById('edit-emp-bank-account');
    if (accountInput) accountInput.value = canManageSalary ? (emp.bank_account_no || '') : '';

    const fixedAllowInput = document.getElementById('edit-emp-fixed-allowance');
    if (fixedAllowInput) fixedAllowInput.value = (canManageSalary && emp.fixed_allowance && parseFloat(emp.fixed_allowance) > 0) ? parseFloat(emp.fixed_allowance) : '';

    const shiftSelect = document.getElementById('edit-emp-shift-hours');
    if (shiftSelect) {
        const empHours = emp.expected_hours !== undefined ? parseFloat(emp.expected_hours).toFixed(1) : '8.0';
        shiftSelect.value = empHours;
        if (!shiftSelect.value) shiftSelect.value = '8.0';
    }

    const salaryInput = document.getElementById('edit-emp-salary');
    if (salaryInput) {
        salaryInput.value = (canManageSalary && emp.basic_salary && parseFloat(emp.basic_salary) > 0) ? parseFloat(emp.basic_salary) : '';
    }

    const joinInput = document.getElementById('edit-emp-joining-date');
    if (joinInput) {
        joinInput.value = emp.joining_date || '';
    }

    const annInput = document.getElementById('edit-emp-annual-quota');
    if (annInput) annInput.value = emp.annual_leave_quota !== undefined ? emp.annual_leave_quota : 14;

    const casInput = document.getElementById('edit-emp-casual-quota');
    if (casInput) casInput.value = emp.casual_leave_quota !== undefined ? emp.casual_leave_quota : 10;

    const sickInput = document.getElementById('edit-emp-sick-quota');
    if (sickInput) sickInput.value = emp.sick_leave_quota !== undefined ? emp.sick_leave_quota : 8;

    const offSelect = document.getElementById('edit-emp-weekly-off');
    if (offSelect) offSelect.value = emp.weekly_off || 'Sunday';

    const policySelect = document.getElementById('edit-emp-shift-policy');
    if (policySelect) policySelect.value = emp.shift_policy || 'fixed';

    const graceInput = document.getElementById('edit-emp-late-grace');
    if (graceInput) graceInput.value = emp.late_grace_minutes !== undefined ? emp.late_grace_minutes : 15;

    setShiftTimingDropdownValue('edit', emp.shift_timing || '10:00 AM TO 6:00 PM');

    const statusSelect = document.getElementById('edit-emp-status');
    if (statusSelect) {
        statusSelect.value = (emp.is_active != 0 && emp.is_active !== '0') ? '1' : '0';
    }

    const prev = document.getElementById('edit-emp-avatar-preview');
    const hiddenBase64 = document.getElementById('edit-emp-avatar-base64');
    const fileInput = document.getElementById('edit-emp-avatar-file');
    const clearBtn = document.getElementById('edit-emp-avatar-clear-btn');
    if (fileInput) fileInput.value = '';
    if (hiddenBase64) hiddenBase64.value = '';

    if (prev) {
        if (emp.avatar) {
            prev.innerHTML = '';
            prev.style.backgroundImage = `url(${emp.avatar})`;
            prev.style.backgroundSize = 'cover';
            prev.style.backgroundPosition = 'center center';
            prev.style.border = '2px solid var(--primary)';
            if (clearBtn) clearBtn.style.display = 'inline-flex';
        } else {
            clearAvatarPreview('edit');
        }
    }

    const delBtn = document.getElementById('btn-modal-delete-emp');
    const isSelfEdit = AppState.currentUser && AppState.currentUser.id == emp.id;
    const isExEmpEdit = !emp.deleted_at && emp.is_active == 0 && emp.employment_status && emp.employment_status !== 'active';
    if (delBtn) {
        if (isItLimitedMode || isHodUser || (isSelfEdit && !emp.deleted_at)) {
            delBtn.style.display = 'none';
        } else if (emp.deleted_at) {
            delBtn.style.display = '';
            delBtn.className = 'emp-act-btn emp-act-restore emp-modal-del-btn';
            delBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg><span class="emp-modal-del-lbl">Restore Employee</span>';
            delBtn.style.color = '';
            delBtn.style.borderColor = '';
            delBtn.title = 'Restore this archived employee back to Active Staff';
            delBtn.setAttribute('aria-label', 'Restore Employee');
            delBtn.onclick = () => restoreEmployee(emp.id);
        } else if (isExEmpEdit) {
            delBtn.style.display = '';
            delBtn.className = 'emp-act-btn emp-act-restore emp-modal-del-btn';
            delBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg><span class="emp-modal-del-lbl">Exit &amp; Rehire</span>';
            delBtn.style.color = '';
            delBtn.style.borderColor = '';
            delBtn.title = 'View exit clearance or rehire employee';
            delBtn.setAttribute('aria-label', 'Exit and Rehire');
            delBtn.onclick = () => openLifecycleFromEditModal('offboarding');
        } else if (isSuperAdmin || isHr) {
            delBtn.style.display = '';
            delBtn.className = 'emp-act-btn emp-act-purge emp-modal-del-btn';
            delBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg><span class="emp-modal-del-lbl">Offboard Employee</span>';
            delBtn.style.color = '';
            delBtn.style.borderColor = '';
            delBtn.title = 'Offboard employee cleanly with exit clearance & Ex-Employees archive';
            delBtn.setAttribute('aria-label', 'Offboard Employee');
            delBtn.onclick = () => openLifecycleFromEditModal('offboarding');
        } else {
            delBtn.style.display = 'none';
        }
    }

    const lcBtn = document.getElementById('btn-modal-emp-lifecycle');
    if (lcBtn) {
        const canOpenLifecycle = (isSuperAdmin || isHr || isHodUser) && !emp.deleted_at;
        lcBtn.style.display = canOpenLifecycle ? 'inline-flex' : 'none';
    }

    const editPwdEl = document.getElementById('edit-emp-password');
    if (editPwdEl) {
        editPwdEl.value = '';
        editPwdEl.type = 'password';
    }
    updatePasswordStrengthUI('edit-emp-password', 'edit-emp-pwd-strength');

    openModal('edit-employee-modal');
}

async function handleEditEmployeeSubmit(e) {
    if (e) e.preventDefault();

    const id = document.getElementById('edit-emp-id')?.value;
    const name = document.getElementById('edit-emp-name')?.value.trim();
    const canLogin = document.getElementById('edit-emp-can-login')?.checked ? 1 : 0;
    const requiresWorksheet = canLogin ? (document.getElementById('edit-emp-requires-worksheet')?.checked ? 1 : 0) : 0;
    const email = document.getElementById('edit-emp-email')?.value.trim();
    let role = document.getElementById('edit-emp-role')?.value || 'employee';
    const designation = document.getElementById('edit-emp-designation')?.value.trim() || '';
    let deptId = document.getElementById('edit-emp-dept')?.value;

    if (AppState.currentUser && AppState.currentUser.role === 'hod') {
        const existingEmp = AppState.employees.find(e => e.id == id);
        role = existingEmp ? existingEmp.role : 'employee';
        if (!deptId) deptId = existingEmp ? existingEmp.department_id : (AppState.currentUser.department_id || deptId);
    }
    const teamId = document.getElementById('edit-emp-team')?.value;
    const avatar = document.getElementById('edit-emp-avatar-base64')?.value || '';
    const isActive = parseInt(document.getElementById('edit-emp-status')?.value || '1', 10);

    const shiftTiming = document.getElementById('edit-emp-shift-timing')?.value.trim() || '10:00 AM TO 6:00 PM';
    const weeklyOff = document.getElementById('edit-emp-weekly-off')?.value || 'Sunday';

    const empCode = document.getElementById('edit-emp-code')?.value.trim();
    const phone = document.getElementById('edit-emp-phone')?.value.trim();
    const salutation = document.getElementById('edit-emp-salutation')?.value || '';
    const relationType = document.getElementById('edit-emp-relation')?.value || '';
    const fatherName = document.getElementById('edit-emp-father-name')?.value.trim();
    const cnic = document.getElementById('edit-emp-cnic')?.value.trim();
    const bankName = document.getElementById('edit-emp-bank-name')?.value || 'UBL';
    const bankAccount = document.getElementById('edit-emp-bank-account')?.value.trim();
    const fixedAllowance = parseFloat(document.getElementById('edit-emp-fixed-allowance')?.value || '0');

    const expectedHours = parseFloat(document.getElementById('edit-emp-shift-hours')?.value || '8.0');
    const basicSalary = parseFloat(document.getElementById('edit-emp-salary')?.value || '0');
    const joiningDate = document.getElementById('edit-emp-joining-date')?.value || '';
    const employmentType = document.getElementById('edit-emp-employment-type')?.value || 'full_time';
    const shiftPolicy = document.getElementById('edit-emp-shift-policy')?.value || 'fixed';
    const lateGraceMinutes = parseInt(document.getElementById('edit-emp-late-grace')?.value || '15', 10);
    const annualQuota = parseInt(document.getElementById('edit-emp-annual-quota')?.value || (employmentType === 'internship' ? '0' : '14'), 10);
    const casualQuota = parseInt(document.getElementById('edit-emp-casual-quota')?.value || (employmentType === 'internship' ? '0' : '10'), 10);
    const sickQuota = parseInt(document.getElementById('edit-emp-sick-quota')?.value || (employmentType === 'internship' ? '0' : '8'), 10);

    if (!id || !name) {
        showToast("ID and employee name are required.", "error");
        return;
    }

    if (canLogin && !email) {
        showToast("Official email address is required when portal login access is enabled.", "error");
        return;
    }

    const editNewPwdVal = document.getElementById('edit-emp-password')?.value.trim() || '';
    if (editNewPwdVal && (editNewPwdVal.length < 8 || !/[A-Za-z]/.test(editNewPwdVal) || !/[0-9]/.test(editNewPwdVal))) {
        showToast("New password must be at least 8 characters with letters and numbers (or click Generate).", "error");
        document.getElementById('edit-emp-password')?.focus();
        return;
    }

    try {
        const isItAdminUser = AppState.currentUser && AppState.currentUser.role === 'it_admin';
        const itCanManageDir = isItAdminUser && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
        const isItLimitedMode = isItAdminUser && !itCanManageDir;
        const isHodUser = AppState.currentUser && AppState.currentUser.role === 'hod';
        const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
        const isHr = !isItAdminUser && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
        const canManageSalary = (isSuperAdmin || isHr) && !isHodUser && !isItAdminUser;

        const payload = isItLimitedMode ? {
            action: 'update_employee',
            id,
            emp_code: empCode,
            phone: phone,
            whatsapp_number: phone,
            can_login: canLogin,
            email: email || null
        } : {
            action: 'update_employee',
            id,
            name,
            emp_code: empCode,
            phone: phone,
            whatsapp_number: phone,
            salutation: salutation,
            relation_type: relationType,
            father_husband_name: fatherName,
            cnic_no: cnic,
            can_login: canLogin,
            requires_worksheet: requiresWorksheet,
            email: email || null,
            role,
            designation,
            employment_type: employmentType,
            department_id: deptId,
            team_id: teamId || null,
            shift_timing: shiftTiming,
            weekly_off: weeklyOff,
            shift_policy: shiftPolicy,
            late_grace_minutes: lateGraceMinutes,
            expected_hours: expectedHours,
            annual_leave_quota: annualQuota,
            casual_leave_quota: casualQuota,
            sick_leave_quota: sickQuota,
            is_active: isActive
        };

        if (canManageSalary && !isItLimitedMode) {
            payload.joining_date = joiningDate;
            payload.bank_name = bankName;
            payload.bank_account_no = bankAccount;
            payload.fixed_allowance = fixedAllowance;
            payload.basic_salary = basicSalary;
        }

        const newPassword = document.getElementById('edit-emp-password')?.value.trim();
        if (newPassword) {
            payload.password = newPassword;
        }

        if (avatar && !isItLimitedMode) payload.avatar = avatar;

        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('edit-employee-modal');
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update employee.", "error");
    }
}

function openPasswordModal(empId) {
    const emp = AppState.employees.find(e => e.id == empId);
    const empName = emp ? emp.name : 'Employee';
    document.getElementById('pwd-emp-id').value = empId;
    document.getElementById('pwd-emp-name-label').textContent = empName;
    document.getElementById('pwd-new-password').value = '';
    updatePasswordStrengthUI('pwd-new-password', 'pwd-modal-strength');
    openModal('password-modal');
}

async function handlePasswordSubmit(e) {
    if (e) e.preventDefault();

    const id = document.getElementById('pwd-emp-id')?.value;
    const password = document.getElementById('pwd-new-password')?.value.trim();

    if (!id || !password) {
        showToast("Please enter a new password.", "error");
        return;
    }
    if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
        showToast("Password must be at least 8 characters with letters and numbers (or click Generate).", "error");
        document.getElementById('pwd-new-password')?.focus();
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_password',
                id,
                password
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('password-modal');
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to update password.", "error");
    }
}

async function toggleEmployeeStatus(empId, newStatus) {
    const emp = (AppState.employees || []).find(e => e.id == empId);
    const empName = emp ? emp.name : 'this employee';
    const actionText = newStatus === 1 ? 'reactivate' : 'deactivate';

    const confirmed = await showConfirmDialog({
        title: newStatus === 1 ? "Reactivate Employee Account" : "Deactivate Employee Account",
        message: newStatus === 1
            ? `Reactivate account for ${empName}?`
            : `Deactivate account for ${empName}?`,
        detail: newStatus === 1
            ? "The employee will be restored to active status and will be permitted to log in."
            : "The employee will no longer be able to log in, but all historical records (payroll, sheets, loans, tasks) will remain intact.",
        confirmText: newStatus === 1 ? "Reactivate Account" : "Deactivate Account",
        cancelText: "Cancel",
        type: newStatus === 1 ? "success" : "warning",
        icon: newStatus === 1 ? "✅" : "⚠️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'toggle_status',
                id: empId,
                is_active: newStatus
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "info");
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
        } else {
            showToast(data.message || `Failed to ${actionText} employee.`, "error");
        }
    } catch (err) {
        showToast(`Failed to ${actionText} employee.`, "error");
    }
}

async function handleDeleteEmployeeFromModal() {
    const id = document.getElementById('edit-emp-id')?.value;
    if (!id) {
        showToast("No employee selected.", "error");
        return;
    }
    await deleteEmployee(id);
}

async function deleteEmployee(empId) {
    const emp = (AppState.employees || []).find(e => e.id == empId);
    const empName = emp ? emp.name : 'this employee';

    if (AppState.currentUser && AppState.currentUser.id == empId) {
        showToast("You cannot delete your own logged-in account.", "error");
        return;
    }

    const confirmed = await showConfirmDialog({
        title: "Archive Employee Record",
        message: `Move ${empName} (ID: ${empId}) to Archived?`,
        detail: "All historical worksheets, attendance logs, payroll, and career records remain permanently preserved and can be restored anytime. For staff leaving the company, use <strong>Offboard Employee</strong> instead.",
        confirmText: "Archive Record",
        cancelText: "Cancel",
        type: "danger"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_employee',
                id: empId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Employee ${empName} moved to archive.`, "success");
            closeModal('edit-employee-modal');
            closeModal('employee-lifecycle-modal');
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
            if (typeof loadPayroll === 'function') {
                loadPayroll();
            }
        } else {
            showToast(data.message || "Failed to delete employee.", "error");
        }
    } catch (err) {
        showToast("Network error deleting employee.", "error");
    }
}

async function restoreEmployee(empId) {
    const emp = (AppState.employees || []).find(e => e.id == empId);
    const empName = emp ? emp.name : 'this employee';

    const confirmed = await showConfirmDialog({
        title: "Restore Employee",
        message: `Restore ${empName} (ID: ${empId}) back to Active Staff?`,
        detail: "The employee will be restored to their active working status with all historical records, profiles, and attendance preserved.",
        confirmText: "♻️ Restore to Active Staff",
        cancelText: "Cancel",
        type: "primary",
        icon: "♻️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'restore_employee',
                id: empId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Employee ${empName} restored successfully.`, "success");
            closeModal('edit-employee-modal');
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
            if (typeof loadPayroll === 'function') {
                loadPayroll();
            }
        } else {
            showToast(data.message || "Failed to restore employee.", "error");
        }
    } catch (err) {
        showToast("Network error restoring employee.", "error");
    }
}

async function permanentPurgeEmployee(empId) {
    const emp = (AppState.employees || []).find(e => e.id == empId);
    const empName = emp ? emp.name : 'this employee';

    if (AppState.currentUser && AppState.currentUser.id == empId) {
        showToast("You cannot purge your own logged-in account.", "error");
        return;
    }

    const confirmed = await showConfirmDialog({
        title: "Permanently Purge Record",
        message: `PERMANENTLY erase ${empName} (ID: ${empId}) from database?`,
        detail: "<strong>⚠️ Irreversible Warning:</strong> This will completely purge the employee and all their linked daily sheets, worksheets, tasks, claims, and HR profiles from the database forever. Use this only for bogus/test records.",
        confirmText: "❌ Purge Permanently",
        cancelText: "Cancel",
        type: "danger",
        icon: "⚠️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_employee_permanent',
                id: empId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message || `Employee permanently purged.`, "success");
            closeModal('edit-employee-modal');
            await loadEmployeeDirectory();
            populateEmailSelectors();
            populateAdminEmployeeSelector();
            if (typeof loadPayroll === 'function') {
                loadPayroll();
            }
        } else {
            showToast(data.message || "Failed to purge employee.", "error");
        }
    } catch (err) {
        showToast("Network error purging employee.", "error");
    }
}

// ==========================================
// MY PROFILE & PERMISSIONS MODALS
// ==========================================
// My Profile Modal handlers live in assets/js/app.js so they work on every page.
// ==========================================

const PERM_ROLE_PRESETS = [
    { value: 'super_admin', label: 'Super Admin', desc: 'Full company-wide system & administrative control', color: '#0284c7', superOnly: true },
    { value: 'hr', label: 'HR Manager', desc: 'Manage HR, staff directory, attendance & payroll', color: '#db2777', superOnly: true },
    { value: 'it_admin', label: 'IT & Systems Admin', desc: 'ZKTeco, OrbitSend, live attendance & staff accounts', color: '#0891b2', superOnly: true },
    { value: 'hod', label: 'Head of Department (HOD)', desc: 'Manage department tasks, sheets & matrix reports', color: '#d97706', superOnly: false },
    { value: 'deputy_hod', label: 'Deputy HOD / Asst. Manager', desc: 'Assign tasks, unlock sheets & view reports', color: '#b45309', superOnly: false },
    { value: 'shift_supervisor', label: 'Shift Supervisor', desc: 'Live roster operations, assign tasks & unlock sheets', color: '#0284c7', superOnly: false },
    { value: 'team_lead', label: 'Team Lead / Supervisor', desc: 'Assign tasks & unlock team worksheets', color: '#059669', superOnly: false },
    { value: 'coordinator', label: 'Task Coordinator', desc: 'Create and coordinate tasks across teams', color: '#2563eb', superOnly: false },
    { value: 'quality_auditor', label: 'Quality Auditor', desc: 'Inspect sheets, log mistakes & view matrix reports', color: '#7c3aed', superOnly: false },
    { value: 'employee', label: 'Staff Member', desc: 'Standard creator with daily worksheet access', color: '#64748b', superOnly: false }
];

function syncPermRolePickerDisplay(roleValue) {
    const hiddenInput = document.getElementById('perm-role-select');
    const dotEl = document.getElementById('perm-role-picker-dot');
    const labelEl = document.getElementById('perm-role-picker-label');
    const subEl = document.getElementById('perm-role-picker-sub');

    let normalized = roleValue || 'employee';
    if (normalized === 'admin') normalized = 'super_admin';
    const meta = PERM_ROLE_PRESETS.find(p => p.value === normalized) || PERM_ROLE_PRESETS[PERM_ROLE_PRESETS.length - 1];

    if (hiddenInput) hiddenInput.value = meta.value;
    if (dotEl) dotEl.style.background = meta.color;
    if (labelEl) labelEl.textContent = meta.label;
    if (subEl) subEl.textContent = meta.desc;
}

function renderPermRoleDropdownList() {
    const listEl = document.getElementById('perm-role-dropdown-list');
    if (!listEl) return;

    const isSuper = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const currentVal = document.getElementById('perm-role-select')?.value || 'employee';

    const allowed = PERM_ROLE_PRESETS.filter(p => isSuper || !p.superOnly);
    listEl.innerHTML = allowed.map(p => {
        const isSel = p.value === currentVal;
        return `
            <div class="dept-menu-item perm-role-item ${isSel ? 'selected' : ''}" onclick="selectPermRolePreset('${p.value}')">
                <span class="perm-role-dot" style="background: ${p.color};"></span>
                <div class="dept-menu-item-text">
                    <div class="dept-menu-item-name">${escapeHtml(p.label)}</div>
                    <div class="dept-menu-item-sub">${escapeHtml(p.desc)}</div>
                </div>
                ${isSel ? '<span class="dept-menu-check">✓</span>' : ''}
            </div>
        `;
    }).join('');
}

function togglePermRoleDropdown(e) {
    if (e) e.stopPropagation();
    const menu = document.getElementById('perm-role-dropdown-menu');
    const btn = document.getElementById('perm-role-picker-btn');
    if (!menu || !btn) return;

    const isOpen = menu.style.display === 'block';
    closeAllDeptModalDropdowns();
    if (isOpen) return;

    renderPermRoleDropdownList();
    positionDeptFloatingMenu(btn, menu);
    btn.classList.add('is-open');
}

function selectPermRolePreset(roleValue) {
    syncPermRolePickerDisplay(roleValue);
    applyRolePreset(roleValue);
    closeAllDeptModalDropdowns();
}

function openPermissionsModal(empId) {
    const isSuper = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    if (!AppState.currentUser || (!isSuper && !isHod)) {
        showToast("Only Super Admin and HODs can delegate roles & permissions.", "error");
        return;
    }

    const emp = AppState.employees.find(e => e.id == empId);
    if (!emp) {
        showToast("Employee record not found.", "error");
        return;
    }

    closeAllDeptModalDropdowns();

    document.getElementById('perm-emp-id').value = emp.id;
    document.getElementById('perm-emp-name').textContent = emp.name;
    document.getElementById('perm-emp-meta').textContent = `${emp.designation || 'Staff'} · ${emp.department_name || 'General'} · ${emp.team_name || 'Unassigned'}`;

    const avatarEl = document.getElementById('perm-emp-avatar');
    if (avatarEl) {
        if (emp.avatar) {
            avatarEl.innerHTML = '';
            avatarEl.style.backgroundImage = `url(${emp.avatar})`;
            avatarEl.style.backgroundSize = 'cover';
            avatarEl.style.backgroundColor = 'transparent';
        } else {
            avatarEl.style.backgroundImage = 'none';
            avatarEl.style.backgroundColor = 'var(--primary)';
            avatarEl.style.color = '#ffffff';
            avatarEl.textContent = emp.name ? emp.name.charAt(0).toUpperCase() : 'U';
        }
    }

    let r = emp.role || 'employee';
    if (r === 'admin') r = 'super_admin';
    syncPermRolePickerDisplay(r);

    const isFullAccess = (emp.role === 'super_admin' || emp.role === 'admin' || emp.role === 'hr');

    document.getElementById('perm-can-assign-tasks').checked = !!parseInt(emp.can_assign_tasks || (isFullAccess ? 1 : 0));
    document.getElementById('perm-can-edit-tasks').checked = !!parseInt(emp.can_edit_tasks || (isFullAccess ? 1 : 0));
    document.getElementById('perm-can-unlock-sheets').checked = !!parseInt(emp.can_unlock_sheets || (isFullAccess ? 1 : 0));
    document.getElementById('perm-can-inspect-sheets').checked = !!parseInt(emp.can_inspect_sheets || (isFullAccess ? 1 : 0));
    const chkLogMistakes = document.getElementById('perm-can-log-mistakes');
    if (chkLogMistakes) {
        chkLogMistakes.checked = !!parseInt(emp.can_log_mistakes || (isFullAccess ? 1 : 0));
    }
    const chkPrintUnverified = document.getElementById('perm-can-print-unverified-sheets');
    if (chkPrintUnverified) {
        chkPrintUnverified.checked = !!parseInt(emp.can_print_unverified_sheets || (isFullAccess ? 1 : 0));
    }
    document.getElementById('perm-can-view-reports').checked = !!parseInt(emp.can_view_reports || (isFullAccess ? 1 : 0));
    document.getElementById('perm-can-view-attendance').checked = !!parseInt(emp.can_view_attendance || (isFullAccess ? 1 : 0));
    document.getElementById('perm-can-manage-employees').checked = !!parseInt(emp.can_manage_employees || (isFullAccess ? 1 : 0));

    const chkDispatchProg = document.getElementById('perm-can-dispatch-programming');
    if (chkDispatchProg) chkDispatchProg.checked = !!parseInt(emp.can_dispatch_programming || (isFullAccess ? 1 : 0));
    const chkDispatchNews = document.getElementById('perm-can-dispatch-newsroom');
    if (chkDispatchNews) chkDispatchNews.checked = !!parseInt(emp.can_dispatch_newsroom || (isFullAccess ? 1 : 0));
    const chkManageDocs = document.getElementById('perm-can-manage-documentaries');
    if (chkManageDocs) chkManageDocs.checked = !!parseInt(emp.can_manage_documentaries || (isFullAccess ? 1 : 0));
    const chkFreshProgs = document.getElementById('perm-can-access-fresh-programs');
    if (chkFreshProgs) chkFreshProgs.checked = !!parseInt(emp.can_access_fresh_programs || (isFullAccess ? 1 : 0));

    openModal('permissions-modal');
}

function applyRolePreset(roleValue) {
    const isAssign = document.getElementById('perm-can-assign-tasks');
    const isEdit = document.getElementById('perm-can-edit-tasks');
    const isUnlock = document.getElementById('perm-can-unlock-sheets');
    const isInspect = document.getElementById('perm-can-inspect-sheets');
    const isLogMistakes = document.getElementById('perm-can-log-mistakes');
    const isPrintUnverified = document.getElementById('perm-can-print-unverified-sheets');
    const isReports = document.getElementById('perm-can-view-reports');
    const isAttendance = document.getElementById('perm-can-view-attendance');
    const isManageEmp = document.getElementById('perm-can-manage-employees');

    if (roleValue === 'super_admin' || roleValue === 'admin' || roleValue === 'hr') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = true;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = true;
        if (isReports) isReports.checked = true;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = true;
        ['perm-can-dispatch-programming', 'perm-can-dispatch-newsroom', 'perm-can-manage-documentaries', 'perm-can-access-fresh-programs'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.checked = true;
        });
    } else if (roleValue === 'it_admin') {
        if (isAssign) isAssign.checked = false;
        if (isEdit) isEdit.checked = false;
        if (isUnlock) isUnlock.checked = false;
        if (isInspect) isInspect.checked = false;
        if (isLogMistakes) isLogMistakes.checked = false;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = false;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = true;
    } else if (roleValue === 'hod') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = true;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = true;
        if (isReports) isReports.checked = true;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = false;
    } else if (roleValue === 'deputy_hod') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = true;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = true;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = false;
    } else if (roleValue === 'shift_supervisor') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = true;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = false;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = false;
    } else if (roleValue === 'team_lead') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = true;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = false;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = false;
    } else if (roleValue === 'coordinator') {
        if (isAssign) isAssign.checked = true;
        if (isEdit) isEdit.checked = true;
        if (isUnlock) isUnlock.checked = false;
        if (isInspect) isInspect.checked = false;
        if (isLogMistakes) isLogMistakes.checked = false;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = false;
        if (isAttendance) isAttendance.checked = false;
        if (isManageEmp) isManageEmp.checked = false;
    } else if (roleValue === 'quality_auditor') {
        if (isAssign) isAssign.checked = false;
        if (isEdit) isEdit.checked = false;
        if (isUnlock) isUnlock.checked = false;
        if (isInspect) isInspect.checked = true;
        if (isLogMistakes) isLogMistakes.checked = true;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = true;
        if (isAttendance) isAttendance.checked = true;
        if (isManageEmp) isManageEmp.checked = false;
    } else {
        if (isAssign) isAssign.checked = false;
        if (isEdit) isEdit.checked = false;
        if (isUnlock) isUnlock.checked = false;
        if (isInspect) isInspect.checked = false;
        if (isLogMistakes) isLogMistakes.checked = false;
        if (isPrintUnverified) isPrintUnverified.checked = false;
        if (isReports) isReports.checked = false;
        if (isAttendance) isAttendance.checked = false;
        if (isManageEmp) isManageEmp.checked = false;
    }
}

async function handleSavePermissionsSubmit(e) {
    if (e) e.preventDefault();

    const empId = document.getElementById('perm-emp-id')?.value;
    const role = document.getElementById('perm-role-select')?.value;
    const canAssign = document.getElementById('perm-can-assign-tasks')?.checked ? 1 : 0;
    const canEdit = document.getElementById('perm-can-edit-tasks')?.checked ? 1 : 0;
    const canUnlock = document.getElementById('perm-can-unlock-sheets')?.checked ? 1 : 0;
    const canInspect = document.getElementById('perm-can-inspect-sheets')?.checked ? 1 : 0;
    const canLogMistakes = document.getElementById('perm-can-log-mistakes')?.checked ? 1 : 0;
    const canPrintUnverified = document.getElementById('perm-can-print-unverified-sheets')?.checked ? 1 : 0;
    const canReports = document.getElementById('perm-can-view-reports')?.checked ? 1 : 0;
    const canAttendance = document.getElementById('perm-can-view-attendance')?.checked ? 1 : 0;
    const canManageEmp = document.getElementById('perm-can-manage-employees')?.checked ? 1 : 0;
    const canDispatchProg = document.getElementById('perm-can-dispatch-programming')?.checked ? 1 : 0;
    const canDispatchNews = document.getElementById('perm-can-dispatch-newsroom')?.checked ? 1 : 0;
    const canManageDocs = document.getElementById('perm-can-manage-documentaries')?.checked ? 1 : 0;
    const canFreshProgs = document.getElementById('perm-can-access-fresh-programs')?.checked ? 1 : 0;

    if (!empId) {
        showToast("Employee ID missing.", "error");
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_permissions',
                id: empId,
                role: role,
                can_assign_tasks: canAssign,
                can_edit_tasks: canEdit,
                can_unlock_sheets: canUnlock,
                can_inspect_sheets: canInspect,
                can_log_mistakes: canLogMistakes,
                can_print_unverified_sheets: canPrintUnverified,
                can_view_reports: canReports,
                can_view_attendance: canAttendance,
                can_manage_employees: canManageEmp,
                can_dispatch_programming: canDispatchProg,
                can_dispatch_newsroom: canDispatchNews,
                can_manage_documentaries: canManageDocs,
                can_access_fresh_programs: canFreshProgs
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast(data.message, "success");
            closeModal('permissions-modal');
            await loadEmployeeDirectory();

            if (AppState.currentUser && AppState.currentUser.id == empId) {
                const userRes = await fetch('api/auth.php?action=current_user');
                const userData = await userRes.json();
                if (userData.success && userData.user) {
                    AppState.currentUser = userData.user;
                    renderUserBar();
                    loadUserData();
                }
            }
        } else {
            showToast(data.message, "error");
        }
    } catch (err) {
        showToast("Failed to save permissions.", "error");
    }
}

// ============================================================================
// EMPLOYEE LIFECYCLE: CAREER TIMELINE, OFFICIAL LETTERS & OFFBOARDING / REHIRE
// ============================================================================
let _lcState = {
    employeeId: null,
    data: null,
    activeTab: 'timeline',
    conductTouched: false
};

function openLifecycleFromEditModal(initialTab = 'timeline') {
    const empId = parseInt(document.getElementById('edit-emp-id')?.value || '0', 10);
    if (!empId) return;
    closeModal('edit-employee-modal');
    openEmployeeLifecycleModal(empId, initialTab || 'timeline');
}
window.openLifecycleFromEditModal = openLifecycleFromEditModal;

async function openEmployeeLifecycleModal(empId, initialTab = 'timeline') {
    _lcState.employeeId = parseInt(empId, 10);
    _lcState.activeTab = initialTab || 'timeline';
    _lcState.conductTouched = false;

    const loadingEl = document.getElementById('lc-loading-state');
    ['timeline', 'letters', 'offboarding'].forEach(t => {
        const p = document.getElementById(`lc-pane-${t}`);
        if (p) p.style.display = 'none';
    });
    if (loadingEl) loadingEl.style.display = 'block';

    // Quick preview header from AppState while fetching fresh lifecycle details
    const cachedEmp = (AppState.employees || []).find(e => e.id == empId);
    if (cachedEmp) {
        renderLifecycleHeader(cachedEmp);
    }

    openModal('employee-lifecycle-modal');
    await reloadEmployeeLifecycleData(initialTab);
}
window.openEmployeeLifecycleModal = openEmployeeLifecycleModal;

async function reloadEmployeeLifecycleData(targetTab) {
    const empId = _lcState.employeeId;
    if (!empId) return;

    try {
        const res = await fetch(`api/employees.php?action=get_lifecycle&employee_id=${encodeURIComponent(empId)}`);
        const data = await res.json();
        if (!data.success) {
            showToast(data.message || 'Could not load employee history.', 'error');
            closeModal('employee-lifecycle-modal');
            return;
        }

        _lcState.data = data;
        const canManage = !!(data.permissions && data.permissions.can_manage_lifecycle);
        const emp = data.employee || {};

        renderLifecycleHeader(emp);

        // Show/hide HR & Super Admin tabs
        const btnLetters = document.getElementById('lc-tab-btn-letters');
        const btnOffboard = document.getElementById('lc-tab-btn-offboarding');
        const btnAddEv = document.getElementById('lc-btn-toggle-add-event');
        if (btnLetters) btnLetters.style.display = canManage ? 'inline-flex' : 'none';
        if (btnOffboard) btnOffboard.style.display = canManage ? 'inline-flex' : 'none';
        if (btnAddEv) btnAddEv.style.display = canManage ? 'inline-flex' : 'none';

        const offLbl = document.getElementById('lc-tab-offboarding-lbl');
        const isOffboarded = (emp.employment_status && emp.employment_status !== 'active') || emp.is_active == 0;
        if (offLbl) offLbl.textContent = isOffboarded ? 'Exit & Rehire' : 'Offboarding & Exit';

        const cntTl = document.getElementById('lc-cnt-timeline');
        const cntLt = document.getElementById('lc-cnt-letters');
        if (cntTl) cntTl.textContent = (data.history || []).length;
        if (cntLt) cntLt.textContent = (data.letters || []).length;

        renderLifecycleTimeline(data.history || [], data.disciplinary || {}, canManage);
        if (canManage) {
            renderLifecycleLetters(emp, data.history || [], data.letters || [], data.default_signatory || {});
            renderLifecycleOffboarding(emp, data.clearance || {});
        }

        const loadingEl = document.getElementById('lc-loading-state');
        if (loadingEl) loadingEl.style.display = 'none';

        let nextTab = targetTab || _lcState.activeTab || 'timeline';
        if (!canManage && nextTab !== 'timeline') nextTab = 'timeline';
        switchLifecycleTab(nextTab);
    } catch (err) {
        console.error('Lifecycle load error:', err);
        showToast('Network error loading employee lifecycle data.', 'error');
    }
}

function switchLifecycleTab(tab) {
    _lcState.activeTab = tab;
    ['timeline', 'letters', 'offboarding'].forEach(t => {
        const btn = document.getElementById(`lc-tab-btn-${t}`);
        const pane = document.getElementById(`lc-pane-${t}`);
        if (btn) btn.classList.toggle('active', t === tab);
        if (pane) pane.style.display = (t === tab) ? 'block' : 'none';
    });
}
window.switchLifecycleTab = switchLifecycleTab;

function formatLifecycleDate(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr + 'T00:00:00');
    if (isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString('en-US', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatTenureDuration(startStr, endStr) {
    if (!startStr) return '';
    const start = new Date(startStr + 'T00:00:00');
    const end = endStr ? new Date(endStr + 'T00:00:00') : new Date();
    if (isNaN(start.getTime()) || isNaN(end.getTime()) || end < start) return '';

    let months = (end.getFullYear() - start.getFullYear()) * 12 + (end.getMonth() - start.getMonth());
    if (end.getDate() < start.getDate()) months = Math.max(0, months - 1);
    const yrs = Math.floor(months / 12);
    const remMos = months % 12;
    if (yrs > 0 && remMos > 0) return `${yrs} yr${yrs > 1 ? 's' : ''} ${remMos} mo${remMos > 1 ? 's' : ''}`;
    if (yrs > 0) return `${yrs} yr${yrs > 1 ? 's' : ''}`;
    if (remMos > 0) return `${remMos} mo${remMos > 1 ? 's' : ''}`;
    const days = Math.max(1, Math.round((end - start) / 86400000));
    return `${days} day${days > 1 ? 's' : ''}`;
}

function renderLifecycleHeader(emp) {
    const av = document.getElementById('lc-emp-avatar');
    const nameEl = document.getElementById('lc-emp-name');
    const codeEl = document.getElementById('lc-emp-code');
    const pillEl = document.getElementById('lc-emp-status-pill');
    const subEl = document.getElementById('lc-emp-sub');

    const initial = (emp.name || '?').charAt(0).toUpperCase();
    if (av) {
        av.innerHTML = emp.avatar
            ? `<img src="${escapeHtml(emp.avatar)}" alt="${escapeHtml(emp.name)}" onerror="this.remove();">`
            : escapeHtml(initial);
    }
    if (nameEl) nameEl.textContent = emp.name || 'Employee';
    if (codeEl) codeEl.textContent = emp.emp_code || `DP-${String(emp.id || 0).padStart(3, '0')}`;

    const stKey = (emp.employment_status || 'active').toLowerCase();
    const stLabels = {
        active: emp.is_active == 0 ? 'Deactivated' : 'Active',
        resigned: 'Resigned',
        terminated: 'Terminated',
        contract_ended: 'Contract Ended',
        internship_completed: 'Internship Completed',
        absconded: 'Absconded'
    };
    if (pillEl) {
        pillEl.className = `lc-status-pill lc-status-${stKey === 'active' && emp.is_active == 0 ? 'terminated' : stKey}`;
        pillEl.textContent = stLabels[stKey] || 'Active';
    }

    const parts = [];
    if (emp.designation) parts.push(emp.designation);
    if (emp.department_name) parts.push(emp.department_name);
    if (emp.joining_date) {
        const tenure = formatTenureDuration(emp.joining_date, emp.exit_date || null);
        parts.push(`Joined ${formatLifecycleDate(emp.joining_date)}${tenure ? ' (' + tenure + ')' : ''}`);
    }
    if (emp.exit_date) {
        parts.push(`Left ${formatLifecycleDate(emp.exit_date)}`);
    }
    if (subEl) subEl.textContent = parts.join(' • ') || 'Staff Record';
}

function renderLifecycleTimeline(history, disciplinary, canManage) {
    const discStrip = document.getElementById('lc-disciplinary-strip');
    if (discStrip) {
        const scCnt = disciplinary.show_cause_count || 0;
        const fnCnt = disciplinary.fines_count || 0;
        const fnTot = disciplinary.fines_total || 0;
        if (scCnt > 0 || fnCnt > 0) {
            const parts = [];
            if (scCnt > 0) parts.push(`${scCnt} Show Cause Notice${scCnt === 1 ? '' : 's'}`);
            if (fnCnt > 0) parts.push(`${fnCnt} Fine${fnCnt === 1 ? '' : 's'}${fnTot > 0 ? ` (PKR ${Number(fnTot).toLocaleString()})` : ''}`);
            discStrip.style.display = 'flex';
            discStrip.innerHTML = `
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span><strong>Disciplinary:</strong> ${parts.join(' • ')}</span>
            `;
        } else {
            discStrip.style.display = 'none';
        }
    }

    const listEl = document.getElementById('lc-timeline-list');
    if (!listEl) return;

    if (!history || history.length === 0) {
        listEl.innerHTML = `<div style="text-align: center; padding: 24px; color: var(--text-muted); font-size: 12.5px;">No career milestones recorded yet.</div>`;
        return;
    }

    const parseMoney = (val) => {
        if (!val) return null;
        const cleaned = String(val).replace(/[^0-9.\-]/g, '');
        const num = parseFloat(cleaned);
        return isNaN(num) ? null : num;
    };

    const boilerplateRemarks = new Set([
        'updated via staff directory',
        'recorded joining date',
        'profile created in portal'
    ]);

    listEl.innerHTML = history.map(item => {
        let typeKey = item.event_type || 'other';
        let titleText = item.title || 'Milestone';
        let isSalaryDecrease = false;
        let deltaHtml = '';

        // Smartly detect salary increase vs decrease (even for historical records)
        if (typeKey === 'increment' || typeKey === 'salary_revision') {
            const oldNum = parseMoney(item.old_value);
            const newNum = parseMoney(item.new_value);
            if (oldNum !== null && newNum !== null) {
                const diff = newNum - oldNum;
                if (diff < 0) {
                    isSalaryDecrease = true;
                    typeKey = 'salary_revision';
                    if (titleText.toLowerCase().includes('increment') || titleText.toLowerCase() === 'salary revision') {
                        titleText = 'Salary Decreased';
                    }
                    deltaHtml = `<span class="lc-diff-delta is-down">−PKR ${Math.abs(diff).toLocaleString()}</span>`;
                } else if (diff > 0) {
                    deltaHtml = `<span class="lc-diff-delta is-up">+PKR ${diff.toLocaleString()}</span>`;
                }
            }
        }

        const hasDiff = !!(item.old_value || item.new_value);
        const diffHtml = hasDiff ? `
            <div class="lc-tl-diff">
                ${item.old_value ? `<span class="lc-diff-old">${escapeHtml(item.old_value)}</span>` : ''}
                ${(item.old_value && item.new_value) ? `<span style="color: var(--text-muted); font-weight: 700;">→</span>` : ''}
                ${item.new_value ? `<span class="lc-diff-new${isSalaryDecrease ? ' is-down' : ''}">${escapeHtml(item.new_value)}</span>` : ''}
                ${deltaHtml}
            </div>
        ` : '';

        const hrTag = item.is_hr_only == 1 ? `<span class="lc-tl-hr-tag">HR Only</span>` : '';
        const canDel = canManage && !item.is_virtual && item.id > 0;
        const cleanRemark = (item.remarks || '').trim();
        const showRemark = cleanRemark && !boilerplateRemarks.has(cleanRemark.toLowerCase());

        return `
            <div class="lc-tl-item">
                <span class="lc-tl-dot lc-dot-${escapeHtml(typeKey)}"></span>
                <div class="lc-tl-top">
                    <div class="lc-tl-title-wrap">
                        <span class="lc-tl-title">${escapeHtml(titleText)}</span>
                        ${hrTag}
                    </div>
                    <div class="lc-tl-date-wrap">
                        <span>${escapeHtml(formatLifecycleDate(item.event_date))}</span>
                        ${canDel ? `<button type="button" class="lc-tl-del-btn" onclick="deleteHistoryMilestone(${item.id})" title="Delete milestone">✕</button>` : ''}
                    </div>
                </div>
                ${diffHtml}
                ${showRemark ? `<div class="lc-tl-remarks">${escapeHtml(cleanRemark)}</div>` : ''}
            </div>
        `;
    }).join('');
}

function toggleAddMilestoneForm(forceState) {
    const form = document.getElementById('lc-add-milestone-form');
    if (!form) return;
    const show = typeof forceState === 'boolean' ? forceState : (form.style.display === 'none');
    form.style.display = show ? 'block' : 'none';
    if (show) {
        const dEl = document.getElementById('lc-ev-date');
        if (dEl && !dEl.value) dEl.value = new Date().toISOString().split('T')[0];
        document.getElementById('lc-ev-title')?.focus();
    }
}
window.toggleAddMilestoneForm = toggleAddMilestoneForm;

async function handleAddHistoryMilestone(e) {
    if (e) e.preventDefault();
    const empId = _lcState.employeeId;
    if (!empId) return;

    const payload = {
        action: 'add_history_event',
        employee_id: empId,
        event_type: document.getElementById('lc-ev-type')?.value || 'other',
        event_date: document.getElementById('lc-ev-date')?.value || new Date().toISOString().split('T')[0],
        title: document.getElementById('lc-ev-title')?.value.trim() || '',
        old_value: document.getElementById('lc-ev-old')?.value.trim() || '',
        new_value: document.getElementById('lc-ev-new')?.value.trim() || '',
        remarks: document.getElementById('lc-ev-remarks')?.value.trim() || ''
    };

    if (!payload.title) {
        showToast('Please enter a milestone title.', 'error');
        return;
    }

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Milestone saved.', 'success');
            document.getElementById('lc-add-milestone-form')?.reset();
            toggleAddMilestoneForm(false);
            await reloadEmployeeLifecycleData('timeline');
        } else {
            showToast(data.message || 'Failed to save milestone.', 'error');
        }
    } catch (err) {
        showToast('Network error saving milestone.', 'error');
    }
}
window.handleAddHistoryMilestone = handleAddHistoryMilestone;

async function deleteHistoryMilestone(histId) {
    const ok = await showConfirmDialog({
        title: 'Remove Career Milestone',
        message: 'Remove this milestone from the employee timeline?',
        confirmText: 'Remove',
        cancelText: 'Cancel',
        type: 'danger'
    });
    if (!ok) return;
    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_history_event',
                id: histId,
                employee_id: _lcState.employeeId
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast('Milestone removed.', 'success');
            await reloadEmployeeLifecycleData('timeline');
        } else {
            showToast(data.message || 'Could not delete milestone.', 'error');
        }
    } catch (err) {
        showToast('Network error deleting milestone.', 'error');
    }
}
window.deleteHistoryMilestone = deleteHistoryMilestone;

function getDefaultConductRemark(letterType, empObj = null) {
    const g = deriveEmpGender(empObj || _lcState.data?.employee);
    const subj = g === 'male' ? 'he' : (g === 'female' ? 'she' : 'they');
    const poss = g === 'male' ? 'his' : (g === 'female' ? 'her' : 'their');
    const obj = g === 'male' ? 'him' : (g === 'female' ? 'her' : 'them');
    const haveVerb = (g === 'male' || g === 'female') ? 'has' : 'have';

    if (letterType === 'internship') {
        return `During the internship period, ${subj} demonstrated strong learning aptitude, teamwork, and commitment to assigned broadcast and digital tasks. We wish ${obj} great success in ${poss} future career.`;
    }
    if (letterType === 'relieving') {
        return `${subj.charAt(0).toUpperCase() + subj.slice(1)} ${haveVerb} completed all handover responsibilities and obtained clearance of all company assets and dues. We appreciate ${poss} contributions to Discover Pakistan UHD TV and wish ${obj} well in future endeavors.`;
    }
    return `During ${poss} tenure with Discover Pakistan UHD TV, ${subj} performed ${poss} duties with professionalism, dedication, and integrity. We wish ${obj} continued success in all future endeavors.`;
}

function handleLetterTypeChange(type) {
    document.querySelectorAll('#lc-letter-type-cards .lc-seg-item').forEach(card => {
        card.classList.toggle('active', card.getAttribute('data-type') === type);
    });
    const pref = type === 'internship' ? 'INT' : (type === 'relieving' ? 'REL' : 'EXP');
    const yr = (document.getElementById('lc-lt-issue')?.value || new Date().toISOString().split('T')[0]).substring(0, 4);
    const refPrev = document.getElementById('lc-letter-ref-preview');
    if (refPrev) refPrev.textContent = `Auto Ref: DP/HR/${pref}/${yr}/•••`;
    const conductEl = document.getElementById('lc-lt-conduct');
    if (conductEl && !_lcState.conductTouched) {
        conductEl.value = getDefaultConductRemark(type);
    }
}
window.handleLetterTypeChange = handleLetterTypeChange;

function renderLifecycleLetters(emp, history, letters, defaultSignatory) {
    const isIntern = (emp.employment_type === 'internship' || emp.employment_status === 'internship_completed');
    const defaultType = isIntern ? 'internship' : 'experience';

    const radio = document.querySelector(`input[name="lc_letter_type"][value="${defaultType}"]`);
    if (radio) radio.checked = true;
    handleLetterTypeChange(defaultType);

    const todayStr = new Date().toISOString().split('T')[0];
    const joinEl = document.getElementById('lc-lt-join');
    const exitEl = document.getElementById('lc-lt-exit');
    const issueEl = document.getElementById('lc-lt-issue');
    const desigEl = document.getElementById('lc-lt-desig');
    const deptEl = document.getElementById('lc-lt-dept');
    const conductEl = document.getElementById('lc-lt-conduct');
    const sigNameEl = document.getElementById('lc-lt-sig-name');
    const sigTitleEl = document.getElementById('lc-lt-sig-title');

    if (joinEl) joinEl.value = emp.joining_date || '';
    if (exitEl) exitEl.value = emp.exit_date || todayStr;
    if (issueEl) issueEl.value = todayStr;

    // Build career progression string if promotions exist
    const promos = (history || []).filter(h => h.event_type === 'promotion' && h.old_value && h.new_value).reverse();
    let desigSummary = emp.designation || 'Staff Member';
    if (promos.length > 0) {
        const firstRole = promos[0].old_value;
        const lastRole = emp.designation || promos[promos.length - 1].new_value;
        if (firstRole && lastRole && firstRole.toLowerCase() !== lastRole.toLowerCase()) {
            desigSummary = `${lastRole} (Joined as ${firstRole})`;
        }
    }
    if (desigEl) desigEl.value = desigSummary;
    if (deptEl) deptEl.value = emp.department_name || '';
    if (conductEl) {
        conductEl.value = getDefaultConductRemark(defaultType);
        conductEl.oninput = () => { _lcState.conductTouched = true; };
    }
    if (sigNameEl) sigNameEl.value = defaultSignatory.name || 'Director HR';
    if (sigTitleEl) sigTitleEl.value = defaultSignatory.title || 'Director HR / Legal';

    const archCnt = document.getElementById('lc-letters-archive-count');
    if (archCnt) archCnt.textContent = String(letters.length);

    const listEl = document.getElementById('lc-letters-list');
    if (!listEl) return;

    if (!letters || letters.length === 0) {
        listEl.innerHTML = `<div style="text-align: center; padding: 16px; color: var(--text-muted); font-size: 12px; border: 1px dashed var(--border-color); border-radius: 9px;">No letters issued yet.</div>`;
        return;
    }

    const ltNames = {
        experience: 'Experience Certificate',
        internship: 'Internship Certificate',
        relieving: 'Relieving & Clearance Letter'
    };

    listEl.innerHTML = letters.map(lt => `
        <div class="lc-letter-row">
            <div style="display: flex; flex-direction: column; gap: 3px; min-width: 0;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="lc-letter-ref">${escapeHtml(lt.ref_no)}</span>
                    <strong style="font-size: 12.5px; color: var(--text-main);">${escapeHtml(ltNames[lt.letter_type] || 'Official Letter')}</strong>
                </div>
                <div style="font-size: 11.5px; color: var(--text-muted);">
                    Issued ${escapeHtml(formatLifecycleDate(lt.issue_date))} • ${escapeHtml(lt.designation_summary || '')}${lt.issued_by_name ? ' • By ' + escapeHtml(lt.issued_by_name) : ''}
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 6px;">
                <button type="button" class="emp-act-btn emp-act-roles" onclick="reprintIssuedLetter(${lt.id})">Print / PDF</button>
                <button type="button" class="lc-tl-del-btn" onclick="deleteIssuedLetter(${lt.id})" title="Delete letter record">✕</button>
            </div>
        </div>
    `).join('');
}

async function handleGenerateEmployeeLetter(e) {
    if (e) e.preventDefault();
    const empId = _lcState.employeeId;
    if (!empId) return;

    const selectedType = document.querySelector('input[name="lc_letter_type"]:checked')?.value || 'experience';
    const payload = {
        action: 'issue_letter',
        employee_id: empId,
        letter_type: selectedType,
        joining_date: document.getElementById('lc-lt-join')?.value || '',
        exit_date: document.getElementById('lc-lt-exit')?.value || '',
        issue_date: document.getElementById('lc-lt-issue')?.value || new Date().toISOString().split('T')[0],
        designation_summary: document.getElementById('lc-lt-desig')?.value.trim() || '',
        department_name: document.getElementById('lc-lt-dept')?.value.trim() || '',
        conduct_remark: document.getElementById('lc-lt-conduct')?.value.trim() || '',
        signatory_name: document.getElementById('lc-lt-sig-name')?.value.trim() || '',
        signatory_title: document.getElementById('lc-lt-sig-title')?.value.trim() || ''
    };

    const btn = document.getElementById('lc-btn-issue-letter');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success && data.letter) {
            showToast(data.message || 'Letter generated.', 'success');
            printEmployeeLetter(data.letter, _lcState.data?.employee || {});
            await reloadEmployeeLifecycleData('letters');
        } else {
            showToast(data.message || 'Could not generate letter.', 'error');
        }
    } catch (err) {
        showToast('Network error generating letter.', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}
window.handleGenerateEmployeeLetter = handleGenerateEmployeeLetter;

function reprintIssuedLetter(letterId) {
    const lt = (_lcState.data?.letters || []).find(l => l.id == letterId);
    if (!lt) return;
    printEmployeeLetter(lt, _lcState.data?.employee || {});
}
window.reprintIssuedLetter = reprintIssuedLetter;

async function deleteIssuedLetter(letterId) {
    const ok = await showConfirmDialog({
        title: 'Delete Issued Letter',
        message: 'Delete this official letter record from the archive?',
        confirmText: 'Delete Record',
        cancelText: 'Cancel',
        type: 'danger'
    });
    if (!ok) return;
    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete_letter',
                id: letterId,
                employee_id: _lcState.employeeId
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast('Letter record deleted.', 'success');
            await reloadEmployeeLifecycleData('letters');
        } else {
            showToast(data.message || 'Could not delete letter.', 'error');
        }
    } catch (err) {
        showToast('Network error deleting letter.', 'error');
    }
}
window.deleteIssuedLetter = deleteIssuedLetter;

function printEmployeeLetter(letter, emp) {
    const esc = (s) => escapeHtml(String(s ?? ''));
    const ltType = letter.letter_type || 'experience';
    const headingMap = {
        experience: 'EXPERIENCE CERTIFICATE',
        internship: 'INTERNSHIP COMPLETION CERTIFICATE',
        relieving: 'RELIEVING & CLEARANCE CERTIFICATE'
    };
    const heading = headingMap[ltType] || 'SERVICE CERTIFICATE';

    const empName = emp.name || 'Employee';
    const salPrefix = emp.salutation ? `${emp.salutation} ` : '';
    const formalName = `${salPrefix}${empName}`;
    const relPrefix = emp.relation_type || 'S/O / D/O';
    const relRowLabel = emp.relation_type === 'W/O' ? "Husband's Name" : ((emp.relation_type === 'S/O' || emp.relation_type === 'D/O') ? "Father's Name" : 'Father / Husband Name');
    const g = deriveEmpGender(emp);
    const subj = g === 'male' ? 'he' : (g === 'female' ? 'she' : 'they');
    const poss = g === 'male' ? 'his' : (g === 'female' ? 'her' : 'their');

    const fatherLine = emp.father_husband_name ? `${esc(relPrefix)} <strong>${esc(emp.father_husband_name)}</strong>` : '';
    const cnicLine = emp.cnic_no ? `bearing CNIC No. <strong>${esc(emp.cnic_no)}</strong>` : '';
    const idClause = [fatherLine, cnicLine].filter(Boolean).join(', ');
    const empCode = emp.emp_code || `DP-${String(emp.id || 0).padStart(3, '0')}`;
    const joinFmt = formatLifecycleDate(letter.joining_date || emp.joining_date);
    const exitFmt = formatLifecycleDate(letter.exit_date || emp.exit_date);
    const issueFmt = formatLifecycleDate(letter.issue_date);
    const tenureTxt = formatTenureDuration(letter.joining_date || emp.joining_date, letter.exit_date || emp.exit_date);
    const desig = letter.designation_summary || emp.designation || 'Staff Member';
    const dept = letter.department_name || emp.department_name || 'Operations';
    const conduct = letter.conduct_remark || getDefaultConductRemark(ltType, emp);

    let bodyPara1 = '';
    if (ltType === 'internship') {
        bodyPara1 = `This is to certify that <strong>${esc(formalName)}</strong>${idClause ? ', ' + idClause + ',' : ''} successfully completed an internship with <strong>Discover Pakistan UHD TV</strong> in the <strong>${esc(dept)}</strong> department as <strong>${esc(desig)}</strong> from <strong>${esc(joinFmt)}</strong> to <strong>${esc(exitFmt)}</strong>${tenureTxt ? ' (' + esc(tenureTxt) + ')' : ''}.`;
    } else if (ltType === 'relieving') {
        bodyPara1 = `This is to confirm that <strong>${esc(formalName)}</strong>${idClause ? ', ' + idClause + ',' : ''} (Employee ID: <strong>${esc(empCode)}</strong>), who served at <strong>Discover Pakistan UHD TV</strong> as <strong>${esc(desig)}</strong> in the <strong>${esc(dept)}</strong> department from <strong>${esc(joinFmt)}</strong>, has been formally relieved from ${poss} duties effective close of business on <strong>${esc(exitFmt)}</strong>.`;
    } else {
        bodyPara1 = `This is to certify that <strong>${esc(formalName)}</strong>${idClause ? ', ' + idClause + ',' : ''} (Employee ID: <strong>${esc(empCode)}</strong>) was employed with <strong>Discover Pakistan UHD TV</strong> from <strong>${esc(joinFmt)}</strong> to <strong>${esc(exitFmt)}</strong>${tenureTxt ? ' (' + esc(tenureTxt) + ')' : ''}. During this service, ${subj} served in the <strong>${esc(dept)}</strong> department as <strong>${esc(desig)}</strong>.`;
    }

    const win = window.open('', '_blank', 'width=900,height=980');
    if (!win) {
        showToast('Popup blocked. Please allow popups to print official letters.', 'error');
        return;
    }

    win.document.write(`<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>${esc(heading)} — ${esc(empName)} (${esc(letter.ref_no)})</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Georgia', 'Segoe UI', serif;
            color: #0f172a;
            margin: 0;
            padding: 24px;
            background: #f1f5f9;
        }
        .sheet {
            max-width: 794px;
            min-height: 1060px;
            margin: 0 auto;
            background: #ffffff;
            padding: 44px 56px 40px;
            position: relative;
            display: flex;
            flex-direction: column;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
            border-top: 6px solid #00b300;
        }
        .lh-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 18px;
            border-bottom: 2px solid #0f2d4a;
            margin-bottom: 26px;
        }
        .lh-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .lh-brand img { height: 48px; }
        .lh-org {
            font-family: 'Segoe UI', Arial, sans-serif;
        }
        .lh-org h1 {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
            color: #0f2d4a;
            letter-spacing: 0.02em;
        }
        .lh-org p {
            margin: 2px 0 0;
            font-size: 11px;
            color: #475569;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            font-weight: 600;
        }
        .lh-meta {
            text-align: right;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 11.5px;
            color: #334155;
            line-height: 1.55;
        }
        .lh-ref {
            font-weight: 700;
            color: #0f2d4a;
        }
        .doc-title {
            text-align: center;
            margin: 18px 0 6px;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 18px;
            font-weight: 800;
            color: #0f2d4a;
            letter-spacing: 0.09em;
            text-transform: uppercase;
        }
        .doc-sub {
            text-align: center;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 12px;
            font-weight: 700;
            color: #008a00;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            margin-bottom: 28px;
        }
        .body-text {
            font-size: 14.5px;
            line-height: 1.85;
            text-align: justify;
            color: #1e293b;
            margin: 0 0 18px;
        }
        .details-box {
            margin: 22px 0 24px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow: hidden;
            font-family: 'Segoe UI', Arial, sans-serif;
        }
        .details-box table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .details-box td {
            padding: 9px 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .details-box tr:last-child td { border-bottom: none; }
        .details-box td.k {
            width: 34%;
            background: #f8fafc;
            font-weight: 700;
            color: #475569;
        }
        .details-box td.v {
            font-weight: 600;
            color: #0f172a;
        }
        .sig-block {
            margin-top: auto;
            padding-top: 52px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            font-family: 'Segoe UI', Arial, sans-serif;
        }
        .sig-left {
            min-width: 240px;
        }
        .sig-line {
            border-top: 1.5px solid #0f2d4a;
            padding-top: 8px;
            margin-top: 44px;
        }
        .sig-name {
            font-size: 14px;
            font-weight: 800;
            color: #0f2d4a;
        }
        .sig-title {
            font-size: 12px;
            color: #475569;
            margin-top: 2px;
        }
        .sig-org {
            font-size: 11.5px;
            font-weight: 700;
            color: #008a00;
            margin-top: 2px;
        }
        .stamp-box {
            width: 128px;
            height: 76px;
            border: 1.5px dashed #cbd5e1;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10.5px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 700;
        }
        .lh-footer {
            margin-top: 32px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 10.5px;
            color: #64748b;
        }
        @page {
            size: A4 portrait;
            margin: 0;
        }
        @media print {
            body { background: #ffffff; padding: 0; margin: 0; }
            .sheet { box-shadow: none; max-width: none; min-height: 296mm; padding: 16mm 18mm 14mm; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="lh-header">
            <div class="lh-brand">
                <img src="assets/img/logo.svg" alt="Discover Pakistan" onerror="this.style.display='none'">
                <div class="lh-org">
                    <h1>DISCOVER PAKISTAN UHD TV</h1>
                    <p>Human Resources &amp; Administration Department</p>
                </div>
            </div>
            <div class="lh-meta">
                <div class="lh-ref">Ref: ${esc(letter.ref_no)}</div>
                <div>Date: ${esc(issueFmt)}</div>
            </div>
        </div>

        <div class="doc-title">${esc(heading)}</div>
        <div class="doc-sub">To Whom It May Concern</div>

        <p class="body-text">${bodyPara1}</p>

        <div class="details-box">
            <table>
                <tr><td class="k">Employee Name</td><td class="v">${esc(formalName)}</td></tr>
                ${emp.father_husband_name ? `<tr><td class="k">${esc(relRowLabel)}</td><td class="v">${esc(emp.father_husband_name)}</td></tr>` : ''}
                ${emp.cnic_no ? `<tr><td class="k">CNIC Number</td><td class="v">${esc(emp.cnic_no)}</td></tr>` : ''}
                <tr><td class="k">Employee Code</td><td class="v">${esc(empCode)}</td></tr>
                <tr><td class="k">Designation / Role</td><td class="v">${esc(desig)}</td></tr>
                <tr><td class="k">Department</td><td class="v">${esc(dept)}</td></tr>
                <tr><td class="k">Period of Service</td><td class="v">${esc(joinFmt)} to ${esc(exitFmt)}${tenureTxt ? ' (' + esc(tenureTxt) + ')' : ''}</td></tr>
            </table>
        </div>

        <p class="body-text">${esc(conduct)}</p>

        <div class="sig-block">
            <div class="sig-left">
                <div class="sig-line">
                    <div class="sig-name">${esc(letter.signatory_name || 'Director HR')}</div>
                    <div class="sig-title">${esc(letter.signatory_title || 'Director HR / Legal')}</div>
                    <div class="sig-org">Discover Pakistan UHD TV</div>
                </div>
            </div>
            <div class="stamp-box">Company Stamp</div>
        </div>

        <div class="lh-footer">
            <span>Verification Reference: ${esc(letter.ref_no)}</span>
            <span>Discover Pakistan UHD TV • HR Records</span>
        </div>
    </div>
    <script>window.onload = function() { setTimeout(function() { window.print(); }, 250); };</script>
</body>
</html>`);
    win.document.close();
}

function renderLifecycleOffboarding(emp, clearance) {
    const banner = document.getElementById('lc-clearance-banner');
    if (banner) {
        const loansCnt = clearance.pending_loans_count || 0;
        const loansBal = clearance.pending_loans_balance || 0;
        const finesCnt = clearance.unpaid_fines_count || 0;
        const finesAmt = clearance.unpaid_fines_amount || 0;

        banner.innerHTML = `
            <div class="lc-clr-card ${loansBal > 0 ? 'is-warn' : 'is-clear'}">
                <div class="lc-clr-lbl">Pending Loans / Advances</div>
                <div class="lc-clr-val">${loansBal > 0 ? `PKR ${Number(loansBal).toLocaleString()} (${loansCnt} active)` : 'All Clear — PKR 0'}</div>
            </div>
            <div class="lc-clr-card ${finesAmt > 0 ? 'is-warn' : 'is-clear'}">
                <div class="lc-clr-lbl">Active Payroll Fines</div>
                <div class="lc-clr-val">${finesAmt > 0 ? `PKR ${Number(finesAmt).toLocaleString()} (${finesCnt} applied)` : 'All Clear — PKR 0'}</div>
            </div>
        `;
    }

    const isOffboarded = (emp.employment_status && emp.employment_status !== 'active') || emp.is_active == 0;
    const heading = document.getElementById('lc-offboard-heading');
    const desc = document.getElementById('lc-offboard-desc');
    const btnSub = document.getElementById('lc-btn-offboard-submit');
    const rehireForm = document.getElementById('lc-rehire-form');

    if (heading) heading.textContent = isOffboarded ? 'Exit & Clearance Record' : 'Offboard Employee';
    if (desc) {
        desc.textContent = isOffboarded
            ? 'This employee is currently archived in Ex-Employees. You can update clearance verification or generate official letters anytime.'
            : 'Revokes portal login and moves staff to Ex-Employees while keeping all attendance, payroll, and worksheet records permanently intact.';
    }
    if (btnSub) {
        btnSub.textContent = isOffboarded ? 'Update Exit & Clearance' : 'Confirm Offboarding';
        btnSub.className = isOffboarded ? 'emp-primary-btn lc-sm-btn' : 'lc-danger-btn';
    }
    if (rehireForm) {
        rehireForm.style.display = isOffboarded ? 'block' : 'none';
        if (isOffboarded) {
            const rhDate = document.getElementById('lc-rh-date');
            const rhDesig = document.getElementById('lc-rh-desig');
            const rhType = document.getElementById('lc-rh-type');
            if (rhDate) rhDate.value = new Date().toISOString().split('T')[0];
            if (rhDesig) rhDesig.value = emp.designation || '';
            if (rhType) rhType.value = emp.employment_type || 'full_time';
        }
    }

    const stEl = document.getElementById('lc-off-status');
    const dtEl = document.getElementById('lc-off-date');
    const rhEl = document.getElementById('lc-off-rehire');
    const rsEl = document.getElementById('lc-off-reason');
    const eqEl = document.getElementById('lc-clr-equipment');
    const smEl = document.getElementById('lc-clr-settlement');
    const ntEl = document.getElementById('lc-clr-notes');

    const defaultExitType = (emp.employment_status && emp.employment_status !== 'active')
        ? emp.employment_status
        : (emp.employment_type === 'internship' ? 'internship_completed' : 'resigned');

    if (stEl) stEl.value = defaultExitType;
    if (dtEl) dtEl.value = emp.exit_date || new Date().toISOString().split('T')[0];
    if (rhEl) rhEl.value = (emp.rehire_eligible == 0 || emp.rehire_eligible === '0') ? '0' : '1';
    if (rsEl) rsEl.value = emp.exit_reason || '';
    if (eqEl) eqEl.checked = emp.clearance_equipment == 1;
    if (smEl) smEl.checked = emp.clearance_settlement == 1;
    if (ntEl) ntEl.value = emp.clearance_notes || '';

    const archiveStrip = document.getElementById('lc-archive-strip');
    if (archiveStrip) {
        const isSelf = AppState.currentUser && AppState.currentUser.id == emp.id;
        archiveStrip.style.display = (!isSelf && !emp.deleted_at) ? 'flex' : 'none';
    }
}

async function handleArchiveEmployeeFromLifecycle() {
    if (!_lcState.employeeId) return;
    await deleteEmployee(_lcState.employeeId);
}
window.handleArchiveEmployeeFromLifecycle = handleArchiveEmployeeFromLifecycle;

async function handleOffboardEmployeeSubmit(e) {
    if (e) e.preventDefault();
    const emp = _lcState.data?.employee || {};
    const clearance = _lcState.data?.clearance || {};
    const isAlreadyOff = (emp.employment_status && emp.employment_status !== 'active') || emp.is_active == 0;
    if (!isAlreadyOff) {
        const duesWarnings = [];
        if ((clearance.pending_loans_balance || 0) > 0) {
            duesWarnings.push(`Pending Loan: PKR ${Number(clearance.pending_loans_balance).toLocaleString()}`);
        }
        if ((clearance.unpaid_fines_amount || 0) > 0) {
            duesWarnings.push(`Active Fines: PKR ${Number(clearance.unpaid_fines_amount).toLocaleString()}`);
        }
        const detailHtml = duesWarnings.length > 0
            ? `<strong style="color:#dc2626;">Pending Dues Alert:</strong> ${duesWarnings.join(' • ')}<br>Portal login will be disabled and all historical records remain preserved under <strong>Ex-Employees</strong>.`
            : 'Portal login will be disabled and this profile will move to <strong>Ex-Employees</strong>. All attendance, payroll, and worksheet records stay permanently intact.';

        const ok = await showConfirmDialog({
            title: 'Confirm Offboarding',
            message: `Offboard ${emp.name || 'this employee'} from Active Staff?`,
            detail: detailHtml,
            confirmText: 'Confirm Offboarding',
            cancelText: 'Cancel',
            type: 'danger'
        });
        if (!ok) return;
    }

    const payload = {
        action: 'offboard_employee',
        employee_id: _lcState.employeeId,
        employment_status: document.getElementById('lc-off-status')?.value || 'resigned',
        exit_date: document.getElementById('lc-off-date')?.value || new Date().toISOString().split('T')[0],
        rehire_eligible: document.getElementById('lc-off-rehire')?.value === '1' ? 1 : 0,
        exit_reason: document.getElementById('lc-off-reason')?.value.trim() || '',
        clearance_equipment: document.getElementById('lc-clr-equipment')?.checked ? 1 : 0,
        clearance_settlement: document.getElementById('lc-clr-settlement')?.checked ? 1 : 0,
        clearance_notes: document.getElementById('lc-clr-notes')?.value.trim() || ''
    };

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Employee offboarded.', 'success');
            await reloadEmployeeLifecycleData('offboarding');
            await loadEmployeeDirectory();
        } else {
            showToast(data.message || 'Failed to offboard employee.', 'error');
        }
    } catch (err) {
        showToast('Network error during offboarding.', 'error');
    }
}
window.handleOffboardEmployeeSubmit = handleOffboardEmployeeSubmit;

async function handleRehireEmployeeSubmit(e) {
    if (e) e.preventDefault();
    const emp = _lcState.data?.employee || {};
    const ok = await showConfirmDialog({
        title: 'Rehire Employee',
        message: `Restore ${emp.name || 'this ex-employee'} back into Active Staff?`,
        detail: 'Their previous tenure, exit record, and career timeline will stay preserved on the same profile.',
        confirmText: 'Rehire to Active Staff',
        cancelText: 'Cancel',
        type: 'success'
    });
    if (!ok) return;

    const payload = {
        action: 'rehire_employee',
        employee_id: _lcState.employeeId,
        rehire_date: document.getElementById('lc-rh-date')?.value || new Date().toISOString().split('T')[0],
        designation: document.getElementById('lc-rh-desig')?.value.trim() || '',
        employment_type: document.getElementById('lc-rh-type')?.value || 'full_time',
        remarks: document.getElementById('lc-rh-remarks')?.value.trim() || '',
        can_login: document.getElementById('lc-rh-login')?.checked ? 1 : 0
    };

    try {
        const res = await fetch('api/employees.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Employee rehired!', 'success');
            await reloadEmployeeLifecycleData('timeline');
            await loadEmployeeDirectory();
        } else {
            showToast(data.message || 'Failed to rehire employee.', 'error');
        }
    } catch (err) {
        showToast('Network error during rehire.', 'error');
    }
}
window.handleRehireEmployeeSubmit = handleRehireEmployeeSubmit;
