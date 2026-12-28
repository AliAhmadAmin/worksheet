        <!-- TAB 5: EMPLOYEE & DEPARTMENT HIERARCHY MANAGEMENT -->
        <section id="tab-employees" class="tab-section <?= (($currentPage ?? '') === 'employees' || !isset($currentPage)) ? 'active' : '' ?>">
            <div class="worksheet-card emp-dir-card">
                <!-- Sub-Navigation Switcher & Primary Action -->
                <div class="emp-dir-header">
                    <div class="emp-subtabs" role="tablist">
                        <button type="button" id="btn-emp-subtab-directory" class="emp-subtab active" onclick="switchEmployeeSubView('directory')">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <span class="emp-tab-label-full">Staff Directory</span>
                            <span class="emp-tab-label-short">Staff</span>
                            <span id="emp-total-badge" class="emp-subtab-count">0</span>
                        </button>
                        <button type="button" id="btn-emp-subtab-departments" class="emp-subtab" onclick="switchEmployeeSubView('departments')">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg>
                            <span class="emp-tab-label-full">Departments &amp; Teams</span>
                            <span class="emp-tab-label-short">Departments</span>
                            <span id="dept-total-badge" class="emp-subtab-count">0</span>
                        </button>
                    </div>

                    <!-- Header Action Buttons -->
                    <div class="controls-group emp-header-actions" id="emp-view-controls">
                        <!-- Populated dynamically based on active subview and role -->
                    </div>
                </div>

                <!-- SUBVIEW 1: STAFF DIRECTORY -->
                <div id="emp-subview-directory">
                    <div class="emp-filter-bar">
                        <!-- Left: Search Box -->
                        <div class="emp-search-wrap">
                            <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" id="emp-dir-search" class="input-control emp-search-input" placeholder="Search name, code, email, role..." oninput="applyDirectoryFilters()" autocomplete="off">
                        </div>

                        <!-- Right: Compact Filter Dropdowns, Gender Quick Pills & Reset -->
                        <div class="emp-filter-selects">
                            <div class="emp-gender-pills" id="emp-gender-pills" title="Click to filter by gender">
                                <button type="button" id="btn-emp-gender-male" class="emp-g-pill" onclick="toggleDirectoryGenderFilter('male')">
                                    <span class="emp-g-dot is-male"></span>Male <strong id="emp-cnt-male">0</strong>
                                </button>
                                <button type="button" id="btn-emp-gender-female" class="emp-g-pill" onclick="toggleDirectoryGenderFilter('female')">
                                    <span class="emp-g-dot is-female"></span>Female <strong id="emp-cnt-female">0</strong>
                                </button>
                            </div>

                            <select id="emp-dir-filter-dept" class="input-control emp-filter-select" onchange="applyDirectoryFilters()">
                                <option value="">All Departments</option>
                            </select>

                            <select id="emp-dir-filter-status" class="input-control emp-filter-select" onchange="applyDirectoryFilters()">
                                <option value="active">Active Staff</option>
                                <option value="regular">Regular Staff</option>
                                <option value="internship">Internees / Trainees</option>
                                <option value="contract">Contractual Staff</option>
                                <option value="probation">Probationary Staff</option>
                                <option value="ex_employees">Ex-Employees / Alumni</option>
                                <option value="inactive">Inactive</option>
                                <option value="deleted">Archived</option>
                                <option value="all">All Staff</option>
                            </select>

                            <select id="emp-dir-filter-login" class="input-control emp-filter-select" onchange="applyDirectoryFilters()">
                                <option value="">All Access</option>
                                <option value="login_enabled">Login Enabled</option>
                                <option value="roster_only">Roster Only</option>
                            </select>

                            <button type="button" id="emp-dir-reset-filters-btn" class="emp-act-btn emp-act-neutral" style="display: none; height: 36px; padding: 0 11px;" onclick="resetDirectoryFilters()" title="Reset all filters">
                                ↺ Reset
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive emp-dir-table-wrap">
                        <table class="interactive-table emp-dir-table">
                            <thead>
                                <tr>
                                    <th style="width: 24%;">Employee</th>
                                    <th style="width: 21%;">Official Email</th>
                                    <th style="width: 15%;">Role &amp; Access</th>
                                    <th style="width: 18%;">Designation</th>
                                    <th style="width: 165px; max-width: 165px;">Department</th>
                                    <th style="width: 175px; text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="employee-directory-tbody">
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 90%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 84%;"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 94%;"></div></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Native Mobile Staff Cards (<= 768px) -->
                    <div id="employee-directory-mobile-cards" class="emp-mobile-cards">
                        <div class="emp-m-card emp-m-skel"><div class="ws-skel-bar" style="width: 65%; height: 14px;"></div><div class="ws-skel-bar" style="width: 92%; height: 11px; margin-top: 10px;"></div></div>
                        <div class="emp-m-card emp-m-skel"><div class="ws-skel-bar" style="width: 58%; height: 14px;"></div><div class="ws-skel-bar" style="width: 85%; height: 11px; margin-top: 10px;"></div></div>
                        <div class="emp-m-card emp-m-skel"><div class="ws-skel-bar" style="width: 72%; height: 14px;"></div><div class="ws-skel-bar" style="width: 88%; height: 11px; margin-top: 10px;"></div></div>
                    </div>
                </div>

                <!-- SUBVIEW 2: DEPARTMENTS & TEAMS HIERARCHY -->
                <div id="emp-subview-departments" style="display: none;">
                    <div class="dept-subview-banner">
                        <div class="dept-subview-banner-text">
                            <h4>Departmental Organization &amp; HOD Team Control</h4>
                            <p>Manage company departments, assigned HODs, and departmental teams.</p>
                        </div>
                        <div class="emp-search-wrap dept-subview-search">
                            <svg class="emp-search-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" id="dept-view-search" class="input-control emp-search-input" placeholder="Search department, HOD, or team..." oninput="renderDepartmentsView()" autocomplete="off">
                        </div>
                    </div>

                    <div id="departments-grid-container" class="dept-org-grid">
                        <!-- Populated via employees.js renderDepartmentsView() -->
                    </div>
                </div>
            </div>
        </section>
