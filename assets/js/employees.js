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
        if (btnDir) { btnDir.className = 'btn btn-outline'; }
        if (btnDept) { btnDept.className = 'btn btn-primary'; }
        renderDepartmentsView();
    } else {
        if (dirSub) dirSub.style.display = '';
        if (deptSub) deptSub.style.display = 'none';
        if (btnDir) { btnDir.className = 'btn btn-primary'; }
        if (btnDept) { btnDept.className = 'btn btn-outline'; }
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
                <button type="button" class="btn btn-primary" onclick="openAddEmployeeModal()">
                    ➕ Add New Employee
                </button>
            `;
        }
        controls.innerHTML += `
            <button type="button" class="btn btn-outline" onclick="loadEmployeeDirectory()">
                🔄 Refresh
            </button>
        `;
    } else {
        if (isSuperAdmin || isHr || itCanManageDir) {
            controls.innerHTML += `
                <button type="button" class="btn btn-primary" onclick="openAddDepartmentModal()" style="background: #2563eb; border-color: #2563eb;">
                    🏢 Add Department
                </button>
            `;
        }
        if (isSuperAdmin || isHr || isHod || itCanManageDir) {
            controls.innerHTML += `
                <button type="button" class="btn btn-outline" onclick="openAddTeamModal()" style="border-color: #10b981; color: #059669; font-weight: 700;">
                    👥 Add Team
                </button>
            `;
        }
        controls.innerHTML += `
            <button type="button" class="btn btn-outline" onclick="loadEmployeeDirectory()">
                🔄 Refresh Hierarchy
            </button>
        `;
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
        filterDept.innerHTML = '<option value="">🏢 ' + (isGlobalAdmin ? 'All Departments' : 'All My Departments') + '</option>';
    } else {
        filterDept.innerHTML = '';
    }

    (AppState.departments || []).forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.id;
        opt.textContent = `🏢 ${d.name} (${d.member_count || 0})`;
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

function resetDirectoryFilters() {
    const searchInput = document.getElementById('emp-dir-search');
    const deptSelect = document.getElementById('emp-dir-filter-dept');
    const statusSelect = document.getElementById('emp-dir-filter-status');
    const loginSelect = document.getElementById('emp-dir-filter-login');

    if (searchInput) searchInput.value = '';
    if (deptSelect) deptSelect.value = '';
    if (statusSelect) statusSelect.value = 'active';
    if (loginSelect) loginSelect.value = '';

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
        const isFiltered = !!(deptId || (statusVal && statusVal !== 'active') || loginStatus || search);
        resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';
    }

    let list = AppState.employees || [];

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
    } else if (statusVal === 'inactive') {
        list = list.filter(e => !e.deleted_at && e.is_active == 0);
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
        const inactiveCount = inViewEmployees.filter(e => !e.deleted_at && e.is_active == 0).length;
        const deletedCount = inViewEmployees.filter(e => !!e.deleted_at).length;
        const allCount = inViewEmployees.length;

        const updateOpt = (val, label) => {
            const opt = statusSelect.querySelector(`option[value="${val}"]`);
            if (opt) opt.textContent = label;
        };

        updateOpt('active', `🟢 Active Staff (${activeCount})`);
        updateOpt('regular', `💼 Regular Staff (${regularCount})`);
        updateOpt('internship', `🎓 Internees (${internCount})`);
        updateOpt('contract', `📄 Contractual Staff (${contractCount})`);
        updateOpt('probation', `⏳ Probationary Staff (${probationCount})`);
        updateOpt('inactive', `⛔ Deactivated (${inactiveCount})`);
        updateOpt('deleted', `🗑️ Deleted (${deletedCount})`);
        updateOpt('all', `👥 All Staff (${allCount})`);
    }

    renderDirectoryTable(list);
}

function renderDirectoryTable(employees) {
    const tbody = document.getElementById('employee-directory-tbody');
    if (!tbody) return;

    tbody.innerHTML = '';
    if (!employees || employees.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--text-muted); padding: 30px;">No employees match the current filter criteria.</td></tr>';
        return;
    }

    const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
    const isItAdmin = AppState.currentUser && AppState.currentUser.role === 'it_admin';
    const isHr = !isItAdmin && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr'));
    const isHod = AppState.currentUser && AppState.currentUser.role === 'hod';
    const userDeptId = AppState.currentUser ? parseInt(AppState.currentUser.department_id || 0, 10) : 0;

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
            super_admin: { label: '👑 Super Admin', bg: 'rgba(56, 189, 248, 0.15)', color: '#0284c7' },
            admin: { label: '👑 Super Admin', bg: 'rgba(56, 189, 248, 0.15)', color: '#0284c7' },
            hr: { label: '👥 HR Manager', bg: 'rgba(236, 72, 153, 0.15)', color: '#db2777' },
            it_admin: { label: '🛠️ IT Admin', bg: 'rgba(6, 182, 212, 0.15)', color: '#0891b2' },
            hod: { label: '🏢 HOD / Manager', bg: 'rgba(245, 158, 11, 0.15)', color: '#d97706' },
            deputy_hod: { label: '📋 Deputy HOD', bg: 'rgba(217, 119, 6, 0.15)', color: '#b45309' },
            shift_supervisor: { label: '🛡️ Supervisor', bg: 'rgba(14, 165, 233, 0.15)', color: '#0284c7' },
            team_lead: { label: '⭐ Team Lead', bg: 'rgba(16, 185, 129, 0.15)', color: '#059669' },
            coordinator: { label: '🎯 Coordinator', bg: 'rgba(59, 130, 246, 0.15)', color: '#2563eb' },
            quality_auditor: { label: '🔍 Quality Auditor', bg: 'rgba(139, 92, 246, 0.15)', color: '#7c3aed' },
            employee: { label: '👤 Staff Member', bg: 'rgba(148, 163, 184, 0.15)', color: '#64748b' }
        };

        const isInternee = (emp.employment_type === 'internship');
        const roleMeta = roleConfig[emp.role] || roleConfig.employee;
        let roleBadge = hasLogin
            ? `<span class="user-role-tag" style="background: ${roleMeta.bg}; color: ${roleMeta.color}; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">${roleMeta.label}</span>`
            : `<span class="user-role-tag" style="background: rgba(148, 163, 184, 0.15); color: #64748b; padding: 3px 8px; border-radius: 6px; font-weight: 600; font-size: 11px; white-space: nowrap; display: inline-block;">👤 Roster Only</span>`;

        if (isInternee) {
            roleBadge = `<span class="user-role-tag" style="background: rgba(147, 51, 234, 0.12); color: #9333ea; border: 1px solid rgba(147, 51, 234, 0.25); padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">🎓 INTERNEE</span>`;
        } else if (emp.employment_type === 'contract') {
            roleBadge = `<span class="user-role-tag" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px; white-space: nowrap; display: inline-block;">📄 CONTRACT</span>`;
        }

        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 32px; height: 32px; font-size: 12px;\\'>${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>';">`
            : `<div class="user-avatar" style="width: 32px; height: 32px; font-size: 12px; flex-shrink: 0;">${escapeHtml(emp.name.charAt(0).toUpperCase())}</div>`;

        const isFlexible = (emp.shift_policy === 'open_flexible' || parseFloat(emp.expected_hours || 8) === 0);
        const shiftBadge = isFlexible
            ? `<span style="display: inline-block; font-size: 10.5px; color: #0369a1; background: #e0f2fe; padding: 2px 6px; border-radius: 4px; font-weight: 600; white-space: nowrap;">🌐 Flexible (Open)</span>`
            : `<span style="display: inline-block; font-size: 10.5px; color: #475569; background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-weight: 600; white-space: nowrap;">⏱️ ${parseFloat(emp.expected_hours || 8)}h Shift</span>`;

        let statusBadge = '';
        if (isDeleted) {
            const delDate = emp.deleted_at ? emp.deleted_at.substring(0, 10) : '';
            statusBadge = `<span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.3); font-size: 10px; font-weight: 700; white-space: nowrap;" title="Archived on ${delDate}">🗑️ Deleted</span>`;
        } else if (!isActive) {
            statusBadge = `<span class="badge" style="background: #fee2e2; color: #dc2626; font-size: 10px; font-weight: 700; white-space: nowrap;">⛔ Deactivated</span>`;
        }

        let teamHtml = '';
        const managedDeptIds = (AppState.departments || []).map(d => parseInt(d.id, 10));
        const empDeptId = parseInt(emp.department_id || 0, 10);
        const isManagedByHod = isHod && (empDeptId === userDeptId || managedDeptIds.includes(empDeptId));
        const itCanManageDir = isItAdmin && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
        const targetRoleLower = (emp.role || '').toLowerCase();
        const isProtectedFromIt = isItAdmin && !isSelf && (itCanManageDir ? ['super_admin', 'admin'].includes(targetRoleLower) : ['super_admin', 'admin', 'hr'].includes(targetRoleLower));
        const canItSupportThisEmp = isItAdmin && !isDeleted && !isProtectedFromIt;
        const canItManageThisEmp = itCanManageDir && !isProtectedFromIt;
        const canAssignThisEmp = isSuperAdmin || isHr || isManagedByHod || canItManageThisEmp;
        const canEditThisEmp = isSuperAdmin || isHr || isManagedByHod || canItManageThisEmp || canItSupportThisEmp;

        if (canEditThisEmp) {
            tr.style.cursor = 'pointer';
            tr.title = (isItAdmin && !itCanManageDir) ? 'Click row to manage login credentials, Biometric ID & WhatsApp number' : 'Click row to edit employee profile';
            tr.onclick = (e) => {
                if (e.target.closest('button') || e.target.closest('a') || e.target.closest('input') || e.target.closest('select')) return;
                openEditEmployeeModal(emp.id);
            };
        }

        if (emp.team_name) {
            teamHtml = `<span style="font-size: 11px; color: var(--text-muted); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; max-width: 100%;">👥 ${escapeHtml(emp.team_name)}</span>`;
        } else {
            teamHtml = `
                <span style="display: inline-flex; align-items: center; gap: 3px; font-size: 10.5px; color: #b45309; background: #fef3c7; padding: 1px 6px; border-radius: 4px; font-weight: 700; white-space: nowrap;">
                    ⚠️ Unassigned
                </span>
            `;
        }

        const emailDisplay = emp.email 
            ? `<code style="font-size: 12px; color: var(--text-muted);">${escapeHtml(emp.email)}</code>`
            : `<span style="font-size: 11.5px; color: var(--text-muted); font-style: italic;">No login email</span>`;

        const empCodeBadge = `<span style="font-family: monospace; font-size: 10.5px; font-weight: 700; color: var(--primary); background: rgba(59,130,246,0.1); padding: 1px 5px; border-radius: 4px; margin-left: 5px;">${escapeHtml(emp.emp_code || `DP-${String(emp.id).padStart(3, '0')}`)}</span>`;
        const phoneDisplay = (emp.phone || emp.whatsapp_number)
            ? `<div style="font-size: 11px; color: #16a34a; font-weight: 600; margin-top: 3px; display: flex; align-items: center; gap: 3px;">📱 <span>${escapeHtml(emp.phone || emp.whatsapp_number)}</span></div>`
            : `<div style="font-size: 10px; color: #94a3b8; margin-top: 2px;">📱 No WhatsApp</div>`;

        tr.innerHTML = `
            <td>
                <div style="display: flex; align-items: center; gap: 10px;">
                    ${avatarHtml}
                    <div>
                        <div style="display: flex; align-items: center;">
                            <strong>${escapeHtml(emp.name)}</strong>${empCodeBadge} ${isSelf ? '<small style="color: var(--primary); font-weight: 700; margin-left: 4px;">(You)</small>' : ''}
                        </div>
                        <div style="display: flex; align-items: center; gap: 4px; margin-top: 3px; flex-wrap: wrap;">
                            ${shiftBadge}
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
                <div style="font-weight: 500;">
                    ${escapeHtml(emp.designation || 'Staff')}
                    ${isInternee ? `<span style="background: rgba(147, 51, 234, 0.12); color: #9333ea; border: 1px solid rgba(147, 51, 234, 0.25); font-size: 10px; padding: 1px 6px; border-radius: 4px; font-weight: 700; margin-left: 4px;">🎓 Internee</span>` : ''}
                </div>
            </td>
            <td style="width: 170px; max-width: 170px; min-width: 150px; overflow: hidden;">
                <div style="font-weight: 600; font-size: 12.5px; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;" title="${escapeHtml(emp.department_name || 'General')}">
                    🏢 ${escapeHtml(emp.department_name || 'General')}
                </div>
            </td>
            <td>
                <div style="display: flex; align-items: center; gap: 5px; justify-content: flex-end; flex-wrap: nowrap;">
                    ${isDeleted ? `
                        ${(canEditThisEmp && (!isItAdmin || itCanManageDir)) ? `
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 700; border-color: rgba(16, 185, 129, 0.4); color: #059669; white-space: nowrap;" onclick="event.stopPropagation(); restoreEmployee(${emp.id})" title="Restore Employee back to Active Staff">
                                ♻️ Restore
                            </button>
                        ` : ''}
                        ${isSuperAdmin ? `
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 700; border-color: rgba(220, 38, 38, 0.4); color: #dc2626; white-space: nowrap;" onclick="event.stopPropagation(); permanentPurgeEmployee(${emp.id})" title="Permanently Purge Record from DB">
                                ❌ Purge
                            </button>
                        ` : ''}
                    ` : `
                        ${isProtectedFromIt ? `
                            <span style="font-size: 10.5px; color: var(--text-muted); background: var(--bg-input); border: 1px solid var(--border-color); padding: 2px 7px; border-radius: 5px; font-weight: 600; white-space: nowrap;" title="Main Admin account is protected">🔒 Protected</span>
                        ` : ''}
                        ${((isSuperAdmin || isManagedByHod) && hasLogin && isActive) ? `
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 700; border-color: rgba(59, 130, 246, 0.4); color: var(--primary); white-space: nowrap;" onclick="event.stopPropagation(); openPermissionsModal(${emp.id})" title="Role & Access Delegation">
                                🛡️ Roles
                            </button>
                        ` : ''}
                        ${(isItAdmin && !itCanManageDir && canItSupportThisEmp) ? `
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 700; border-color: rgba(6, 182, 212, 0.4); color: #0891b2; white-space: nowrap;" onclick="event.stopPropagation(); openEditEmployeeModal(${emp.id})" title="Edit Login, Biometric ID & WhatsApp">
                                🛠️ Support
                            </button>
                        ` : ''}
                        ${(hasLogin && isActive && (isSuperAdmin || isHr || isManagedByHod || canItSupportThisEmp || canItManageThisEmp)) ? `
                            <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; white-space: nowrap;" onclick="event.stopPropagation(); openPasswordModal(${emp.id})" title="Change Password">
                                🔑 Pwd
                            </button>
                        ` : ''}
                    `}
                </div>
            </td>
        `;
        tbody.appendChild(tr);
    });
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
        card.className = 'worksheet-card';
        card.style.margin = '0';
        card.style.padding = '18px';
        card.style.display = 'flex';
        card.style.flexDirection = 'column';
        card.style.justifyContent = 'space-between';
        card.style.border = isMyDept ? '1px solid rgba(37, 99, 235, 0.4)' : '1px solid var(--border-color)';
        card.style.boxShadow = isMyDept ? '0 4px 14px rgba(37, 99, 235, 0.08)' : 'none';

        let hodContent = '';
        if (dept.hod_name) {
            const hodAvatar = dept.hod_avatar
                ? `<img src="${escapeHtml(dept.hod_avatar)}" style="width: 26px; height: 26px; border-radius: 50%; object-fit: cover;" onerror="this.outerHTML='<div class=\\'user-avatar\\' style=\\'width: 26px; height: 26px; font-size: 10px;\\'>${escapeHtml(dept.hod_name.charAt(0).toUpperCase())}</div>';">`
                : `<div class="user-avatar" style="width: 26px; height: 26px; font-size: 10px;">${escapeHtml(dept.hod_name.charAt(0).toUpperCase())}</div>`;

            hodContent = `
                <div style="display: flex; align-items: center; gap: 8px; background: rgba(245, 158, 11, 0.08); padding: 6px 10px; border-radius: 6px; border: 1px solid rgba(245, 158, 11, 0.2);">
                    ${hodAvatar}
                    <div style="font-size: 12px; line-height: 1.2;">
                        <span style="color: #b45309; font-weight: 700;">HOD:</span> <strong>${escapeHtml(dept.hod_name)}</strong>
                    </div>
                </div>
            `;
        } else {
            hodContent = `
                <div style="font-size: 12px; color: var(--text-muted); background: var(--bg-card-elevated); padding: 6px 10px; border-radius: 6px; border: 1px dashed var(--border-color);">
                    👤 <em>No HOD Appointed</em>
                </div>
            `;
        }

        let teamsChipsHtml = '';
        if (deptTeams.length > 0) {
            teamsChipsHtml = deptTeams.slice(0, 4).map(t => 
                `<span style="display: inline-block; font-size: 11px; background: var(--bg-card-elevated); color: var(--text-main); border: 1px solid var(--border-color); padding: 3px 8px; border-radius: 5px; font-weight: 500;">
                    👥 ${escapeHtml(t.name)} <small style="color: var(--text-muted); font-weight: 700;">(${t.member_count || 0})</small>
                </span>`
            ).join('');
            if (deptTeams.length > 4) {
                teamsChipsHtml += `<span style="font-size: 11px; color: var(--primary); font-weight: 600; padding: 3px 4px;">+${deptTeams.length - 4} more</span>`;
            }
        } else {
            teamsChipsHtml = `<span style="font-size: 11.5px; color: var(--text-muted); font-style: italic;">No teams created yet.</span>`;
        }

        const unassignedBadge = dept.unassigned_count > 0
            ? `<span style="display: inline-block; font-size: 11px; color: #b45309; background: #fef3c7; padding: 2px 7px; border-radius: 4px; font-weight: 700;">⚠️ ${dept.unassigned_count} Unassigned</span>`
            : `<span style="display: inline-block; font-size: 11px; color: #16a34a; background: #dcfce7; padding: 2px 7px; border-radius: 4px; font-weight: 600;">✓ All Assigned</span>`;

        card.innerHTML = `
            <div>
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px;">
                    <div>
                        <h4 style="margin: 0; font-size: 16px; color: var(--text-main); font-weight: 700; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            🏢 ${escapeHtml(dept.name)}
                            ${dept.parent_name ? `<span style="font-size: 10.5px; background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); padding: 2px 7px; border-radius: 4px; font-weight: 700;">Sub-Unit of ${escapeHtml(dept.parent_name)}</span>` : ''}
                            ${(!dept.parent_id && (dept.sub_dept_count || 0) > 0) ? `<span style="font-size: 10.5px; background: rgba(139, 92, 246, 0.12); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.25); padding: 2px 7px; border-radius: 4px; font-weight: 700;">🏢 Parent Division (${dept.sub_dept_count} Sub-Units)</span>` : ''}
                        </h4>
                        ${dept.description ? `<p style="margin: 3px 0 0 0; font-size: 12px; color: var(--text-muted);">${escapeHtml(dept.description)}</p>` : ''}
                    </div>
                    ${(isSuperAdmin || isHr || itCanManageDir) ? `
                        <div style="display: flex; gap: 4px;">
                            <button type="button" class="btn btn-outline" style="padding: 2px 7px; font-size: 11px;" onclick="openEditDepartmentModal(${dept.id})" title="Edit Department">✏️</button>
                            ${(dept.member_count == 0 && dept.team_count == 0) ? `
                                <button type="button" class="btn-icon-del" style="padding: 2px 7px; font-size: 11px;" onclick="deleteDepartment(${dept.id})" title="Remove Department">🗑️</button>
                            ` : ''}
                        </div>
                    ` : ''}
                </div>

                <div style="margin-bottom: 12px;">
                    ${hodContent}
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; background: var(--bg-card-elevated); border-radius: 6px; margin-bottom: 12px; font-size: 12px;">
                    <div>
                        <strong>${dept.member_count || 0}</strong> <span style="color: var(--text-muted);">Staff</span>
                        <span style="margin: 0 5px; color: var(--border-color);">|</span>
                        <strong>${dept.team_count || 0}</strong> <span style="color: var(--text-muted);">Teams</span>
                    </div>
                    <div>${unassignedBadge}</div>
                </div>

                <div style="margin-bottom: 14px;">
                    <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); margin-bottom: 6px; text-transform: uppercase;">Teams:</div>
                    <div style="display: flex; flex-wrap: wrap; gap: 5px; align-items: center;">
                        ${teamsChipsHtml}
                    </div>
                </div>
            </div>

            <div style="border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 6px; display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                <button type="button" class="btn btn-primary" style="flex: 1; font-size: 12px; font-weight: 700; padding: 6px 12px;" onclick="openDepartmentDrilldown(${dept.id})">
                    🔍 Manage Teams & Staff (${dept.team_count || 0})
                </button>
                ${(isMyDept) ? `
                    <button type="button" class="btn btn-outline" style="font-size: 12px; font-weight: 700; padding: 6px 10px; color: #059669; border-color: #10b981;" onclick="openAddTeamModal(${dept.id})" title="Add new team to ${escapeHtml(dept.name)}">
                        ➕ Team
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
// SEARCHABLE HOD DROPDOWNS (ADD & EDIT DEPT)
// ==========================================

function initAddDeptHodDropdown(selectedHodId = '') {
    const hiddenInput = document.getElementById('add-dept-hod');
    const labelSpan = document.getElementById('add-dept-hod-selected-name');
    const avatarBox = document.getElementById('add-dept-hod-avatar');

    if (hiddenInput) hiddenInput.value = selectedHodId || '';

    const emp = (AppState.employees || []).find(e => e.id == selectedHodId);
    if (labelSpan) {
        labelSpan.textContent = emp ? `${emp.name} (${emp.designation || emp.department_name || 'Staff'})` : '-- No HOD Appointed Yet --';
    }
    if (avatarBox) {
        if (emp) {
            const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
            avatarBox.innerHTML = emp.avatar 
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`
                : `<span>${escapeHtml(initial)}</span>`;
        } else {
            avatarBox.innerHTML = '👤';
        }
    }

    renderAddDeptHodDropdownList(AppState.employees || []);
}

function renderAddDeptHodDropdownList(employees) {
    const list = document.getElementById('add-dept-hod-dropdown-list');
    if (!list) return;

    list.innerHTML = '';
    const currentVal = document.getElementById('add-dept-hod')?.value || '';

    // Option 1: No HOD
    const noneItem = document.createElement('div');
    noneItem.className = `searchable-emp-item ${!currentVal ? 'selected' : ''}`;
    noneItem.style.cssText = `padding: 8px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; font-size: 12.5px; transition: background 0.15s; ${!currentVal ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
    noneItem.onclick = () => selectAddDeptHod('');
    noneItem.innerHTML = `
        <div style="width: 28px; height: 28px; border-radius: 50%; background: var(--bg-card-elevated); border: 1px dashed var(--border-color); color: var(--text-muted); display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0;">—</div>
        <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
            <div style="color: var(--text-muted); font-style: italic;">-- No HOD Appointed Yet --</div>
        </div>
        ${!currentVal ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
    `;
    list.appendChild(noneItem);

    if (!employees || employees.length === 0) {
        list.innerHTML += '<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employee found</div>';
        return;
    }

    employees.forEach(emp => {
        const isSelected = currentVal == emp.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectAddDeptHod(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:28px;height:28px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 28px; height: 28px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.25; font-weight: ${isSelected ? '700' : '600'};">${escapeHtml(emp.name)}</div>
                <div style="font-size: 11px; color: var(--text-muted); font-weight: normal;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')} ${emp.email ? '• ' + escapeHtml(emp.email) : ''}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterAddDeptHodDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const list = AppState.employees || [];
    if (!q) {
        renderAddDeptHodDropdownList(list);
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
    renderAddDeptHodDropdownList(filtered);
}

function toggleAddDeptHodDropdown() {
    const menu = document.getElementById('add-dept-hod-dropdown-menu');
    const input = document.getElementById('add-dept-hod-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            filterAddDeptHodDropdown('');
            setTimeout(() => input.focus(), 60);
        }
    }
}

function selectAddDeptHod(empId) {
    const menu = document.getElementById('add-dept-hod-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const hiddenInput = document.getElementById('add-dept-hod');
    if (hiddenInput) hiddenInput.value = empId;

    const labelSpan = document.getElementById('add-dept-hod-selected-name');
    const avatarBox = document.getElementById('add-dept-hod-avatar');
    const emp = (AppState.employees || []).find(e => e.id == empId);

    if (labelSpan) {
        labelSpan.textContent = emp ? `${emp.name} (${emp.designation || emp.department_name || 'Staff'})` : '-- No HOD Appointed Yet --';
    }
    if (avatarBox) {
        if (emp) {
            const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
            avatarBox.innerHTML = emp.avatar 
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`
                : `<span>${escapeHtml(initial)}</span>`;
        } else {
            avatarBox.innerHTML = '👤';
        }
    }

    renderAddDeptHodDropdownList(AppState.employees || []);
}

function initEditDeptHodDropdown(selectedHodId = '') {
    const hiddenInput = document.getElementById('edit-dept-hod');
    const labelSpan = document.getElementById('edit-dept-hod-selected-name');
    const avatarBox = document.getElementById('edit-dept-hod-avatar');

    if (hiddenInput) hiddenInput.value = selectedHodId || '';

    const emp = (AppState.employees || []).find(e => e.id == selectedHodId);
    if (labelSpan) {
        labelSpan.textContent = emp ? `${emp.name} (${emp.designation || emp.department_name || 'Staff'})` : '-- No HOD Appointed Yet --';
    }
    if (avatarBox) {
        if (emp) {
            const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
            avatarBox.innerHTML = emp.avatar 
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`
                : `<span>${escapeHtml(initial)}</span>`;
        } else {
            avatarBox.innerHTML = '👤';
        }
    }

    renderEditDeptHodDropdownList(AppState.employees || []);
}

function renderEditDeptHodDropdownList(employees) {
    const list = document.getElementById('edit-dept-hod-dropdown-list');
    if (!list) return;

    list.innerHTML = '';
    const currentVal = document.getElementById('edit-dept-hod')?.value || '';

    // Default option: No HOD
    const noneItem = document.createElement('div');
    noneItem.className = `searchable-emp-item ${!currentVal ? 'selected' : ''}`;
    noneItem.style.cssText = `padding: 8px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; font-size: 12.5px; transition: background 0.15s; ${!currentVal ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
    noneItem.onclick = () => selectEditDeptHod('');
    noneItem.innerHTML = `
        <div style="width: 28px; height: 28px; border-radius: 50%; background: var(--bg-card-elevated); border: 1px dashed var(--border-color); color: var(--text-muted); display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0;">—</div>
        <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
            <div style="color: var(--text-muted); font-style: italic;">-- No HOD Appointed Yet --</div>
        </div>
        ${!currentVal ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
    `;
    list.appendChild(noneItem);

    if (!employees || employees.length === 0) {
        list.innerHTML += '<div style="padding: 12px; text-align: center; color: var(--text-muted); font-size: 12px;">No matching employee found</div>';
        return;
    }

    employees.forEach(emp => {
        const isSelected = currentVal == emp.id;
        const item = document.createElement('div');
        item.className = `searchable-emp-item ${isSelected ? 'selected' : ''}`;
        item.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; display: flex; align-items: center; gap: 10px; font-size: 12.5px; transition: background 0.15s; ${isSelected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 700;' : ''}`;
        item.onclick = () => selectEditDeptHod(emp.id);

        const avatarInitial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        const avatarHtml = emp.avatar 
            ? `<img src="${escapeHtml(emp.avatar)}" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex-shrink: 0;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<div style=\\'width:28px;height:28px;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;\\'>${escapeHtml(avatarInitial)}</div>';">`
            : `<div style="width: 28px; height: 28px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex-shrink: 0;">${escapeHtml(avatarInitial)}</div>`;

        item.innerHTML = `
            ${avatarHtml}
            <div style="flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                <div style="color: var(--text-main); line-height: 1.25; font-weight: ${isSelected ? '700' : '600'};">${escapeHtml(emp.name)}</div>
                <div style="font-size: 11px; color: var(--text-muted); font-weight: normal;">${escapeHtml(emp.designation || 'Staff')} • ${escapeHtml(emp.department_name || 'General')} ${emp.email ? '• ' + escapeHtml(emp.email) : ''}</div>
            </div>
            ${isSelected ? '<span style="color: var(--primary); font-size: 13px; font-weight: 800;">✓</span>' : ''}
        `;
        list.appendChild(item);
    });
}

function filterEditDeptHodDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const list = AppState.employees || [];
    if (!q) {
        renderEditDeptHodDropdownList(list);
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
    renderEditDeptHodDropdownList(filtered);
}

function toggleEditDeptHodDropdown() {
    const menu = document.getElementById('edit-dept-hod-dropdown-menu');
    const input = document.getElementById('edit-dept-hod-search-input');
    if (!menu) return;

    const isVisible = menu.style.display === 'block';
    if (isVisible) {
        menu.style.display = 'none';
    } else {
        menu.style.display = 'block';
        if (input) {
            input.value = '';
            filterEditDeptHodDropdown('');
            setTimeout(() => input.focus(), 60);
        }
    }
}

function selectEditDeptHod(empId) {
    const menu = document.getElementById('edit-dept-hod-dropdown-menu');
    if (menu) menu.style.display = 'none';

    const hiddenInput = document.getElementById('edit-dept-hod');
    if (hiddenInput) hiddenInput.value = empId;

    const labelSpan = document.getElementById('edit-dept-hod-selected-name');
    const avatarBox = document.getElementById('edit-dept-hod-avatar');
    const emp = (AppState.employees || []).find(e => e.id == empId);

    if (labelSpan) {
        labelSpan.textContent = emp ? `${emp.name} (${emp.designation || emp.department_name || 'Staff'})` : '-- No HOD Appointed Yet --';
    }
    if (avatarBox) {
        if (emp) {
            const initial = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
            avatarBox.innerHTML = emp.avatar 
                ? `<img src="${escapeHtml(emp.avatar)}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" alt="${escapeHtml(emp.name)}" onerror="this.onerror=null; this.outerHTML='<span>${escapeHtml(initial)}</span>';">`
                : `<span>${escapeHtml(initial)}</span>`;
        } else {
            avatarBox.innerHTML = '👤';
        }
    }

    renderEditDeptHodDropdownList(AppState.employees || []);
}

// Global click listener to close HOD searchable dropdowns when clicking outside
document.addEventListener('click', (e) => {
    const addDeptWrapper = document.getElementById('add-dept-hod-search-wrapper');
    const addDeptMenu = document.getElementById('add-dept-hod-dropdown-menu');
    if (addDeptWrapper && addDeptMenu && !addDeptWrapper.contains(e.target)) {
        addDeptMenu.style.display = 'none';
    }

    const editDeptWrapper = document.getElementById('edit-dept-hod-search-wrapper');
    const editDeptMenu = document.getElementById('edit-dept-hod-dropdown-menu');
    if (editDeptWrapper && editDeptMenu && !editDeptWrapper.contains(e.target)) {
        editDeptMenu.style.display = 'none';
    }

    ['add', 'edit'].forEach(prefix => {
        const pWrap = document.getElementById(`${prefix}-dept-parent-search-wrapper`);
        const pMenu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
        if (pWrap && pMenu && !pWrap.contains(e.target)) {
            pMenu.style.display = 'none';
        }
    });
});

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
        selectedLabel.textContent = matched ? `🏢 ${matched.name}` : '🏢 None (Top-Level Department)';
    }

    renderDeptParentDropdownList(prefix, '');
}

function toggleDeptParentDropdown(prefix) {
    const menu = document.getElementById(`${prefix}-dept-parent-dropdown-menu`);
    const searchInput = document.getElementById(`${prefix}-dept-parent-search-input`);
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    menu.style.display = isOpen ? 'none' : 'block';
    if (!isOpen) {
        if (searchInput) {
            searchInput.value = '';
            renderDeptParentDropdownList(prefix, '');
            setTimeout(() => searchInput.focus(), 30);
        }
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
        noneItem.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; font-size: 12.5px; font-weight: ${isSel ? '700' : '600'}; color: ${isSel ? 'var(--primary)' : 'var(--text-muted)'}; background: ${isSel ? 'rgba(16, 185, 129, 0.1)' : 'transparent'}; display: flex; align-items: center; justify-content: space-between;`;
        noneItem.innerHTML = `<span>🏢 None (Top-Level Department)</span>${isSel ? '<span>✓</span>' : ''}`;
        noneItem.onmouseenter = () => { if (!isSel) noneItem.style.background = 'var(--bg-input)'; };
        noneItem.onmouseleave = () => { if (!isSel) noneItem.style.background = 'transparent'; };
        noneItem.onclick = () => selectDeptParentOption(prefix, '', '🏢 None (Top-Level Department)');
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
        item.style.cssText = `padding: 7px 10px; border-radius: var(--radius-md); cursor: pointer; font-size: 12.5px; font-weight: ${isSel ? '700' : '600'}; color: ${isSel ? 'var(--primary)' : 'var(--text-main)'}; background: ${isSel ? 'rgba(16, 185, 129, 0.1)' : 'transparent'}; display: flex; align-items: center; justify-content: space-between; gap: 8px;`;
        const subMeta = d.hod_name ? `<small style="font-size: 10.5px; color: var(--text-muted); font-weight: 500;">HOD: ${escapeHtml(d.hod_name)}</small>` : '';
        item.innerHTML = `<div style="display: flex; flex-direction: column; min-width: 0;"><span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">🏢 ${escapeHtml(d.name)}</span>${subMeta}</div>${isSel ? '<span style="color: var(--primary); font-weight: 800;">✓</span>' : ''}`;
        item.onmouseenter = () => { if (!isSel) item.style.background = 'var(--bg-input)'; };
        item.onmouseleave = () => { if (!isSel) item.style.background = 'transparent'; };
        item.onclick = () => selectDeptParentOption(prefix, String(d.id), `🏢 ${d.name}`);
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

        deptEl.onchange = function() {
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

function toggleLoginCredentialsSection(prefix, isEnabled) {
    const fields = document.getElementById(`${prefix}-emp-login-fields`);
    const notice = document.getElementById(`${prefix}-emp-no-login-notice`);
    const emailReq = document.getElementById(`${prefix}-emp-email-required-mark`);
    const emailInput = document.getElementById(`${prefix}-emp-email`);
    const pwdInput = document.getElementById(`${prefix}-emp-password`);
    const roleSelect = document.getElementById(`${prefix}-emp-role`);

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
}

// Global Password Visibility Toggle
function togglePasswordInputVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        if (btn) btn.innerHTML = '🙈';
    } else {
        input.type = 'password';
        if (btn) btn.innerHTML = '👁️';
    }
}
window.togglePasswordInputVisibility = togglePasswordInputVisibility;


// ==========================================
// EMPLOYEE CRUD MODALS & SUBMISSIONS
// ==========================================

function handleAvatarFileSelect(input, previewId, base64HiddenId, mode = 'add') {
    const file = input.files[0];
    if (!file) return;

    if (file.size > 5 * 1024 * 1024) {
        showToast("Image size must be under 5MB.", "error");
        input.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        const base64 = e.target.result;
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
        preview.style.border = '2px dashed #94a3b8';
        preview.innerHTML = `
            <div style="font-size: 32px; color: var(--text-muted); line-height: 1;">📷</div>
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); margin-top: 6px; text-align: center; line-height: 1.2;">Passport Size<br>Photo</div>
            <div style="font-size: 10px; color: var(--primary); margin-top: 4px; font-weight: 700;">${mode === 'edit' ? 'Click to change' : 'Click to upload'}</div>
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
    toggleLoginCredentialsSection('add', false);

    const addPwdInput = document.getElementById('add-emp-password');
    if (addPwdInput) {
        addPwdInput.value = 'DiscoverPakistan123';
        addPwdInput.type = 'password';
    }
    const addEyeBtn = document.querySelector("#add-employee-modal .btn-eye-toggle");
    if (addEyeBtn) addEyeBtn.innerHTML = '👁️';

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
    const email = document.getElementById('add-emp-email')?.value.trim();
    const password = document.getElementById('add-emp-password')?.value.trim() || 'DiscoverPakistan123';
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
            father_husband_name: fatherName,
            cnic_no: cnic,
            can_login: canLogin,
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

    if (modalTitleEl) modalTitleEl.textContent = isItLimitedMode ? '🛠️ IT Account & Biometric ID Support' : '✏️ Edit Employee Details';
    if (modalSubEl) modalSubEl.textContent = isItLimitedMode ? 'Update official login email, password, Employee Code, and WhatsApp number.' : (isItAdminUser ? 'Update staff profile, login credentials, department, and shift details.' : 'Update staff master profile, bank info, role, department, salary, and leave quotas.');
    if (identityTitleEl) identityTitleEl.textContent = isItLimitedMode ? '📟 Staff Identity, Biometric ID & WhatsApp' : '📋 Identity & Legal Information';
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

    // Populate Shared Departments Multi-Select Dropdown
    populateEditSharedDeptsDropdown(emp.department_id, emp.shared_dept_ids || []);
    closeEditSharedDeptsDropdown();

    document.getElementById('edit-emp-designation').value = emp.designation || '';

    const empTypeSelect = document.getElementById('edit-emp-employment-type');
    if (empTypeSelect) {
        empTypeSelect.value = emp.employment_type || 'full_time';
    }

    const codeInput = document.getElementById('edit-emp-code');
    if (codeInput) codeInput.value = emp.emp_code || `DP-${String(emp.id).padStart(3, '0')}`;

    const phoneInput = document.getElementById('edit-emp-phone');
    if (phoneInput) phoneInput.value = emp.phone || emp.whatsapp_number || emp.profile_phone || '';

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
    if (delBtn) {
        if (isItLimitedMode) {
            delBtn.style.display = 'none';
        } else if (emp.deleted_at) {
            delBtn.style.display = '';
            delBtn.innerHTML = '♻️ Restore Employee';
            delBtn.style.color = '#059669';
            delBtn.style.borderColor = 'rgba(16, 185, 129, 0.4)';
            delBtn.title = 'Restore this employee back to Active Staff';
            delBtn.onclick = () => restoreEmployee(emp.id);
        } else {
            delBtn.style.display = '';
            delBtn.innerHTML = '🗑️ Delete Employee';
            delBtn.style.color = '#dc2626';
            delBtn.style.borderColor = 'rgba(220, 38, 38, 0.4)';
            delBtn.title = 'Archive / Delete employee (preserves historical worksheets & records)';
            delBtn.onclick = () => handleDeleteEmployeeFromModal();
        }
    }

    openModal('edit-employee-modal');
}

async function handleEditEmployeeSubmit(e) {
    if (e) e.preventDefault();

    const id = document.getElementById('edit-emp-id')?.value;
    const name = document.getElementById('edit-emp-name')?.value.trim();
    const canLogin = document.getElementById('edit-emp-can-login')?.checked ? 1 : 0;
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

    try {
        const isItAdminUser = AppState.currentUser && AppState.currentUser.role === 'it_admin';
        const itCanManageDir = isItAdminUser && !!parseInt(AppState.currentUser.can_manage_employees || 0, 10);
        const isItLimitedMode = isItAdminUser && !itCanManageDir;
        const isHodUser = AppState.currentUser && AppState.currentUser.role === 'hod';
        const isSuperAdmin = AppState.currentUser && (AppState.currentUser.role === 'super_admin' || AppState.currentUser.role === 'admin');
        const isHr = !isItAdminUser && AppState.currentUser && (AppState.currentUser.role === 'hr' || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase() === 'hr') || AppState.currentUser.can_manage_hr);
        const canManageSalary = (isSuperAdmin || isHr) && !isHodUser && !isItAdminUser;

        const sharedDeptCheckboxes = document.querySelectorAll('.edit-emp-shared-dept-chk:checked');
        const sharedDeptIds = Array.from(sharedDeptCheckboxes).map(c => parseInt(c.value, 10)).filter(v => v > 0);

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
            father_husband_name: fatherName,
            cnic_no: cnic,
            can_login: canLogin,
            email: email || null,
            role,
            designation,
            employment_type: employmentType,
            department_id: deptId,
            shared_department_ids: sharedDeptIds,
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
        title: "Delete / Archive Employee",
        message: `Move ${empName} (ID: ${empId}) to Deleted / Archive?`,
        detail: "<strong>Enterprise Standard:</strong> In compliance with HR best practices, the employee record will be archived. All historical daily worksheets, attendance logs, tasks, and claims are completely preserved and can be restored at any time.",
        confirmText: "🗑️ Move to Deleted Staff",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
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

    document.getElementById('perm-emp-id').value = emp.id;
    document.getElementById('perm-emp-name').textContent = emp.name;
    document.getElementById('perm-emp-meta').textContent = `${emp.designation || 'Staff'} • ${emp.department_name || 'General'} • ${emp.team_name || 'Unassigned'}`;

    const avatarEl = document.getElementById('perm-emp-avatar');
    if (avatarEl) {
        if (emp.avatar) {
            avatarEl.innerHTML = '';
            avatarEl.style.backgroundImage = `url(${emp.avatar})`;
            avatarEl.style.backgroundSize = 'cover';
        } else {
            avatarEl.style.backgroundImage = 'none';
            avatarEl.textContent = emp.name ? emp.name.charAt(0).toUpperCase() : '👤';
        }
    }

    const roleSelect = document.getElementById('perm-role-select');
    if (roleSelect) {
        let r = emp.role || 'employee';
        if (r === 'admin') r = 'super_admin';
        roleSelect.value = r;

        // If current user is HOD (not super admin), restrict options so they cannot promote to Super Admin, HR, or IT Admin
        Array.from(roleSelect.options).forEach(opt => {
            if (opt.value === 'super_admin' || opt.value === 'hr' || opt.value === 'it_admin') {
                opt.disabled = !isSuper;
                opt.style.display = isSuper ? '' : 'none';
            }
        });
    }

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
                can_manage_employees: canManageEmp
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

// ==========================================
// SHARED / CROSS-DEPARTMENT MULTI-SELECT DROPDOWN
// ==========================================

function populateEditSharedDeptsDropdown(primaryDeptId, selectedIds = []) {
    const container = document.getElementById('edit-emp-shared-depts-container');
    const searchInput = document.getElementById('edit-emp-shared-depts-search');
    if (searchInput) searchInput.value = '';
    if (!container) return;

    const selectedSet = new Set((selectedIds || []).map(id => parseInt(id, 10)));
    container.innerHTML = '';

    (AppState.departments || []).forEach(d => {
        if (parseInt(d.id, 10) === parseInt(primaryDeptId, 10)) return;
        const isChecked = selectedSet.has(parseInt(d.id, 10));
        const lbl = document.createElement('label');
        lbl.className = 'shared-dept-dropdown-option';
        lbl.setAttribute('data-name', (d.name || '').toLowerCase());
        lbl.style.cssText = 'display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-radius: var(--radius-sm); cursor: pointer; font-size: 12.5px; font-weight: 600; color: var(--text-main); user-select: none; transition: background 0.12s ease;';
        lbl.onmouseenter = () => { lbl.style.background = 'var(--bg-card-elevated)'; };
        lbl.onmouseleave = () => { lbl.style.background = 'transparent'; };
        lbl.innerHTML = `<input type="checkbox" class="edit-emp-shared-dept-chk" value="${d.id}" data-label="${escapeHtml(d.name)}" ${isChecked ? 'checked' : ''} onchange="updateEditSharedDeptsSummary()" style="cursor: pointer; accent-color: var(--primary); width: 15px; height: 15px;"> <span style="flex: 1;">${escapeHtml(d.name)}</span>`;
        container.appendChild(lbl);
    });

    if (container.children.length === 0) {
        container.innerHTML = '<div style="padding: 10px; text-align: center; font-size: 12px; color: var(--text-muted); font-style: italic;">No other departments available</div>';
    }

    updateEditSharedDeptsSummary();
}

function updateEditSharedDeptsSummary() {
    const summaryEl = document.getElementById('edit-emp-shared-depts-summary');
    const countEl = document.getElementById('edit-emp-shared-depts-count');
    const checked = Array.from(document.querySelectorAll('.edit-emp-shared-dept-chk:checked'));

    if (countEl) {
        countEl.textContent = `${checked.length} selected`;
    }
    if (!summaryEl) return;

    if (checked.length === 0) {
        summaryEl.innerHTML = '<span style="color: var(--text-muted); font-size: 12.5px;">None</span>';
        return;
    }

    const firstChk = checked[0];
    const firstLabel = firstChk.getAttribute('data-label') || firstChk.nextElementSibling?.textContent || '';
    let html = `<span style="display: inline-flex; align-items: center; gap: 4px; background: rgba(16, 185, 129, 0.12); color: #047857; border: 1px solid rgba(16, 185, 129, 0.3); padding: 2px 6px; border-radius: 5px; font-size: 11px; font-weight: 700; line-height: 1.3; max-width: ${checked.length > 1 ? '115px' : '100%'}; overflow: hidden;"><span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(firstLabel)}</span><span onclick="removeEditSharedDept(event, ${parseInt(firstChk.value, 10)})" style="cursor: pointer; font-weight: 800; opacity: 0.75; flex-shrink: 0;" title="Remove">×</span></span>`;

    if (checked.length > 1) {
        html += `<span style="display: inline-flex; align-items: center; background: var(--bg-card-elevated); color: var(--text-muted); border: 1px solid var(--border-color); padding: 2px 6px; border-radius: 5px; font-size: 11px; font-weight: 700; flex-shrink: 0;">+${checked.length - 1}</span>`;
    }

    summaryEl.innerHTML = html;
}

function toggleEditSharedDeptsDropdown(e) {
    if (e) e.stopPropagation();
    const menu = document.getElementById('edit-emp-shared-depts-menu');
    const chevron = document.getElementById('edit-emp-shared-depts-chevron');
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    menu.style.display = isOpen ? 'none' : 'block';
    if (chevron) chevron.style.transform = isOpen ? '' : 'rotate(180deg)';
    if (!isOpen) {
        const searchInput = document.getElementById('edit-emp-shared-depts-search');
        if (searchInput) setTimeout(() => searchInput.focus(), 30);
    }
}

function closeEditSharedDeptsDropdown() {
    const menu = document.getElementById('edit-emp-shared-depts-menu');
    const chevron = document.getElementById('edit-emp-shared-depts-chevron');
    if (menu) menu.style.display = 'none';
    if (chevron) chevron.style.transform = '';
}

function filterEditSharedDeptsList(query) {
    const q = (query || '').trim().toLowerCase();
    document.querySelectorAll('#edit-emp-shared-depts-container .shared-dept-dropdown-option').forEach(opt => {
        const name = opt.getAttribute('data-name') || '';
        opt.style.display = (!q || name.includes(q)) ? 'flex' : 'none';
    });
}

function clearEditSharedDepts(e) {
    if (e) e.stopPropagation();
    document.querySelectorAll('.edit-emp-shared-dept-chk:checked').forEach(chk => {
        chk.checked = false;
    });
    updateEditSharedDeptsSummary();
}

function removeEditSharedDept(e, deptId) {
    if (e) e.stopPropagation();
    const chk = document.querySelector(`.edit-emp-shared-dept-chk[value="${deptId}"]`);
    if (chk) {
        chk.checked = false;
        updateEditSharedDeptsSummary();
    }
}

document.addEventListener('click', (e) => {
    const wrapper = document.getElementById('edit-emp-shared-depts-wrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        closeEditSharedDeptsDropdown();
    }
});

// Keep shared department list synced if Primary Department changes in Edit modal
document.addEventListener('change', (e) => {
    if (e.target && e.target.id === 'edit-emp-dept') {
        const currentlyChecked = Array.from(document.querySelectorAll('.edit-emp-shared-dept-chk:checked')).map(c => parseInt(c.value, 10));
        populateEditSharedDeptsDropdown(e.target.value, currentlyChecked);
    }
});
