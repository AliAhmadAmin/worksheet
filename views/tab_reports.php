        <!-- TAB 3: MATRIX REPORTS & ANALYTICS -->
        <section id="tab-reports" class="tab-section <?= (($currentPage ?? '') === 'reports' || !isset($currentPage)) ? 'active' : '' ?>">
            <!-- Executive Header, Filters & Compact KPI Strip -->
            <div class="report-header-banner" style="display: block; padding: 18px 20px; margin-bottom: 16px;">
                <!-- Top Title & Primary Action -->
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px;">
                    <div class="card-title-group" style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); display: flex; align-items: center; justify-content: center; font-size: 19px; flex-shrink: 0;">📊</div>
                        <div>
                            <h3 style="margin: 0; font-size: 17px; font-weight: 800; color: var(--text-main);">Production &amp; Content Analytics Matrix</h3>
                            <p style="margin: 2px 0 0; font-size: 12px; color: var(--text-muted);">Department output, employee performance, tasks completed, and daily worksheet reports.</p>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button type="button" class="btn btn-primary" onclick="printMatrixReport()" style="padding: 8px 16px; font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; border-radius: 8px;">
                            <span>🖨️</span> <span>Print Report</span>
                        </button>
                    </div>
                </div>

                <!-- Single-Row Filter Bar: Department -> Employee -> Quick Presets -> Date Range -->
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; background: var(--bg-card-elevated); padding: 8px 10px; border-radius: var(--radius-md); border: 1px solid var(--border-color); margin-bottom: 14px;">
                    <select id="matrix-dept-filter" class="input-control" onchange="handleMatrixDeptChange()" style="font-size: 12.5px; font-weight: 600; min-width: 170px; max-width: 210px; height: 36px; padding: 0 10px;">
                        <option value="all">🏢 All Departments</option>
                    </select>

                    <!-- Searchable Employee Filter Dropdown -->
                    <div class="searchable-dropdown-wrapper" id="matrix-emp-search-wrapper" style="position: relative; min-width: 205px; flex: 1; max-width: 260px;">
                        <button type="button" id="matrix-emp-dropdown-btn" class="input-control" onclick="toggleMatrixEmpDropdown(event)" style="width: 100%; height: 36px; padding: 0 10px; font-size: 12.5px; font-weight: 600; background: var(--bg-card); display: flex; align-items: center; justify-content: space-between; gap: 6px; text-align: left; cursor: pointer;">
                            <span id="matrix-emp-selected-label" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">👤 All Employees</span>
                            <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▾</span>
                        </button>
                        <input type="hidden" id="matrix-emp-filter" value="all">
                        <div id="matrix-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 5px); left: 0; right: 0; min-width: 250px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16); z-index: 1100; padding: 7px;">
                            <input type="text" id="matrix-emp-search-input" class="input-control" placeholder="🔍 Search employee name or code..." oninput="filterMatrixEmpList(this.value)" onclick="event.stopPropagation()" autocomplete="off" style="width: 100%; padding: 6px 9px; font-size: 12px; margin-bottom: 6px;">
                            <div id="matrix-emp-dropdown-list" style="max-height: 220px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                <!-- Populated via reports.js -->
                            </div>
                        </div>
                    </div>

                    <!-- Quick Date Presets -->
                    <div style="display: inline-flex; align-items: center; gap: 3px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 3px; height: 36px; box-sizing: border-box;">
                        <button type="button" id="btn-mat-range-today" class="btn btn-outline" onclick="setMatrixDatePreset('today')" style="padding: 3px 9px; font-size: 11.5px; font-weight: 700; border: none; height: 28px; border-radius: 6px;">Today</button>
                        <button type="button" id="btn-mat-range-7d" class="btn btn-primary" onclick="setMatrixDatePreset('7d')" style="padding: 3px 9px; font-size: 11.5px; font-weight: 700; border: none; height: 28px; border-radius: 6px;">7 Days</button>
                        <button type="button" id="btn-mat-range-month" class="btn btn-outline" onclick="setMatrixDatePreset('month')" style="padding: 3px 9px; font-size: 11.5px; font-weight: 700; border: none; height: 28px; border-radius: 6px;">This Month</button>
                    </div>

                    <!-- Compact Date Range -->
                    <div style="display: inline-flex; align-items: center; gap: 4px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 0 8px; height: 36px; box-sizing: border-box;">
                        <span style="font-size: 11.5px; color: var(--text-muted);">📅</span>
                        <input type="date" id="report-start-date" class="input-control" value="<?= date('Y-m-d', strtotime('-7 days')) ?>" onchange="handleMatrixCustomDateChange()" style="border: none; background: transparent; padding: 2px 3px; font-size: 12px; width: 118px; height: 32px;">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">–</span>
                        <input type="date" id="report-end-date" class="input-control" value="<?= date('Y-m-d') ?>" onchange="handleMatrixCustomDateChange()" style="border: none; background: transparent; padding: 2px 3px; font-size: 12px; width: 118px; height: 32px;">
                    </div>

                    <button type="button" class="btn btn-outline" onclick="loadReports()" style="height: 36px; padding: 0 11px; font-size: 12px; font-weight: 700;" title="Refresh report">
                        🔄
                    </button>
                    <button type="button" id="matrix-reset-emp-btn" class="btn btn-outline" onclick="clearMatrixEmployeeFilter()" style="display: none; height: 36px; padding: 0 10px; font-size: 11.5px; font-weight: 700; color: #dc2626; border-color: rgba(220, 38, 38, 0.3);" title="Reset employee filter">
                        ✕ All Staff
                    </button>
                </div>

                <!-- Compact Executive KPI Strip -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 10px;">
                    <div style="background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.22); border-radius: 10px; padding: 11px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div>
                            <div style="font-size: 10px; font-weight: 800; color: #059669; text-transform: uppercase; letter-spacing: 0.4px;">Content Output</div>
                            <div id="matrix-kpi-content" style="font-size: 21px; font-weight: 800; color: #059669; line-height: 1.2; margin-top: 2px;">0</div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">Worksheet units</div>
                        </div>
                        <div style="width: 36px; height: 36px; border-radius: 9px; background: rgba(16, 185, 129, 0.14); display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0;">📊</div>
                    </div>

                    <div style="background: rgba(37, 99, 235, 0.06); border: 1px solid rgba(37, 99, 235, 0.22); border-radius: 10px; padding: 11px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div>
                            <div style="font-size: 10px; font-weight: 800; color: #2563eb; text-transform: uppercase; letter-spacing: 0.4px;">Tasks Completed</div>
                            <div id="matrix-kpi-tasks-done" style="font-size: 21px; font-weight: 800; color: #2563eb; line-height: 1.2; margin-top: 2px;">0 / 0</div>
                            <div id="matrix-kpi-tasks-sub" style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">0 In Progress • 0 Pending</div>
                        </div>
                        <div style="width: 36px; height: 36px; border-radius: 9px; background: rgba(37, 99, 235, 0.14); display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0;">🎯</div>
                    </div>

                    <div style="background: rgba(139, 92, 246, 0.06); border: 1px solid rgba(139, 92, 246, 0.22); border-radius: 10px; padding: 11px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div>
                            <div style="font-size: 10px; font-weight: 800; color: #7c3aed; text-transform: uppercase; letter-spacing: 0.4px;">Sheet Entries</div>
                            <div id="matrix-kpi-sheet-entries" style="font-size: 21px; font-weight: 800; color: #7c3aed; line-height: 1.2; margin-top: 2px;">0</div>
                            <div id="matrix-kpi-sheets-count" style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">0 daily sheets logged</div>
                        </div>
                        <div style="width: 36px; height: 36px; border-radius: 9px; background: rgba(139, 92, 246, 0.14); display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0;">📝</div>
                    </div>

                    <div style="background: rgba(245, 158, 11, 0.06); border: 1px solid rgba(245, 158, 11, 0.22); border-radius: 10px; padding: 11px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div>
                            <div style="font-size: 10px; font-weight: 800; color: #d97706; text-transform: uppercase; letter-spacing: 0.4px;">Duty Hours</div>
                            <div id="matrix-kpi-duty-hours" style="font-size: 21px; font-weight: 800; color: #d97706; line-height: 1.2; margin-top: 2px;">0 hrs</div>
                            <div id="matrix-kpi-active-emps" style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">0 active staff</div>
                        </div>
                        <div style="width: 36px; height: 36px; border-radius: 9px; background: rgba(245, 158, 11, 0.14); display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0;">⏱️</div>
                    </div>
                </div>
            </div>

            <!-- Selected Employee Spotlight Bar (shown automatically when filtering by 1 employee) -->
            <div id="matrix-selected-emp-banner" style="display: none; background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(37, 99, 235, 0.06)); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: var(--radius-lg); padding: 12px 18px; margin-bottom: 16px; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div id="matrix-sel-emp-avatar" class="user-avatar" style="width: 40px; height: 40px; font-size: 16px; font-weight: 800; flex-shrink: 0;">👤</div>
                    <div>
                        <div id="matrix-sel-emp-name" style="font-size: 15px; font-weight: 800; color: var(--text-main);">Employee Name</div>
                        <div id="matrix-sel-emp-meta" style="font-size: 12px; color: var(--text-muted);">Designation • Department</div>
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <button type="button" class="btn btn-outline" onclick="clearMatrixEmployeeFilter()" style="padding: 6px 12px; font-size: 12px; font-weight: 700;">← All Staff</button>
                    <button type="button" class="btn btn-primary" onclick="printMatrixReport()" style="padding: 6px 14px; font-size: 12px; font-weight: 700;">🖨️ Print Employee Report</button>
                </div>
            </div>

            <!-- Clean Sub-View Switcher (Matrix Overview vs Detailed Entries Log) -->
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <div style="display: inline-flex; gap: 4px; background: var(--bg-card); padding: 4px; border-radius: 10px; border: 1px solid var(--border-color); box-shadow: var(--shadow-sm);">
                    <button type="button" id="btn-mat-view-overview" class="btn btn-primary" onclick="switchMatrixMainView('overview')" style="padding: 6px 15px; font-size: 12.5px; font-weight: 700; border: none; border-radius: 7px;">
                        📊 Performance Matrix
                    </button>
                    <button type="button" id="btn-mat-view-entries" class="btn btn-outline" onclick="switchMatrixMainView('entries')" style="padding: 6px 15px; font-size: 12.5px; font-weight: 700; border: none; border-radius: 7px;">
                        📋 Tasks &amp; WorkSheet Log <span id="mat-view-entries-badge" style="margin-left: 5px; font-size: 11px; padding: 1px 6px; border-radius: 10px; background: rgba(16, 185, 129, 0.15); color: #059669; font-weight: 800;">0</span>
                    </button>
                </div>

                <!-- Active-Only Toggle for Employee Breakdown -->
                <div id="matrix-active-only-wrap" style="display: inline-flex; align-items: center; gap: 6px; background: var(--bg-card); padding: 5px 11px; border-radius: 8px; border: 1px solid var(--border-color); font-size: 12px; font-weight: 600; color: var(--text-main);">
                    <input type="checkbox" id="matrix-active-only-chk" onchange="toggleMatrixActiveOnly()" style="cursor: pointer; accent-color: var(--primary); width: 15px; height: 15px;">
                    <label for="matrix-active-only-chk" style="cursor: pointer; margin: 0; user-select: none;">Hide zero-activity staff</label>
                </div>
            </div>

            <!-- VIEW 1: PERFORMANCE MATRIX (Department Content Matrix + Employee Breakdown) -->
            <div id="matrix-view-overview">
                <!-- Matrix 1: Department Content Matrix -->
                <div class="matrix-card" style="padding: 18px 20px; margin-bottom: 16px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                        <div>
                            <h4 style="margin: 0; font-size: 15.5px; font-weight: 800;">Department Content Matrix</h4>
                            <span style="font-size: 11.5px; color: var(--text-muted);">Tracking desks × Content types</span>
                        </div>
                        <?php if (in_array($authUser['role'] ?? '', ['admin', 'super_admin', 'hod'])): ?>
                        <button type="button" class="btn btn-outline" style="padding: 5px 12px; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" onclick="openTrackingOptionsModal()">
                            ⚙️ Customize Matrix Options
                        </button>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="matrix-table">
                            <thead id="matrix-dept-thead">
                                <!-- Dynamic columns -->
                            </thead>
                            <tbody id="matrix-dept-tbody">
                                <!-- Dynamic rows & totals -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Matrix 2: Department & Employee Performance Breakdown -->
                <div class="matrix-card" style="padding: 18px 20px; margin-bottom: 16px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                        <div>
                            <h4 style="margin: 0; font-size: 15.5px; font-weight: 800;">Department &amp; Employee Performance Breakdown</h4>
                            <span style="font-size: 11.5px; color: var(--text-muted);">Click any employee to view their Tasks &amp; WorkSheet report</span>
                        </div>
                        <span id="matrix-emp-shown-count" style="font-size: 11.5px; font-weight: 700; color: var(--text-muted); background: var(--bg-card-elevated); padding: 3px 9px; border-radius: 6px; border: 1px solid var(--border-color);">0 staff</span>
                    </div>
                    <div class="table-responsive">
                        <table class="matrix-table">
                            <thead id="matrix-employee-thead">
                                <!-- Dynamic columns -->
                            </thead>
                            <tbody id="matrix-employee-tbody">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- VIEW 2: DETAILED COMBINED WORK LOG (Tasks + Daily WorkSheet Entries) -->
            <div id="matrix-view-entries" style="display: none;">
                <div class="matrix-card" id="matrix-combined-log-card" style="padding: 18px 20px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                        <div>
                            <h4 id="matrix-combined-log-title" style="margin: 0; font-size: 15.5px; font-weight: 800;">📋 Detailed Work Entries (Tasks &amp; WorkSheet)</h4>
                            <span id="matrix-combined-log-subtitle" style="font-size: 11.5px; color: var(--text-muted);">All tasks and daily worksheet entries included when printing this report.</span>
                        </div>
                        <div style="display: inline-flex; gap: 4px; background: var(--bg-input); padding: 3px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                            <button type="button" id="btn-mat-log-all" class="btn btn-primary" onclick="switchMatrixLogTab('all')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">All (<span id="mat-log-cnt-all">0</span>)</button>
                            <button type="button" id="btn-mat-log-tasks" class="btn btn-outline" onclick="switchMatrixLogTab('tasks')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">🎯 Tasks (<span id="mat-log-cnt-tasks">0</span>)</button>
                            <button type="button" id="btn-mat-log-sheets" class="btn btn-outline" onclick="switchMatrixLogTab('sheets')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">📝 WorkSheet (<span id="mat-log-cnt-sheets">0</span>)</button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="interactive-table" style="font-size: 12.5px;">
                            <thead>
                                <tr>
                                    <th style="width: 110px;">Date / Time</th>
                                    <th style="width: 95px;">Source</th>
                                    <th id="mat-log-th-emp" style="width: 155px;">Employee</th>
                                    <th style="width: 140px;">Dept / Type</th>
                                    <th>Work Details / Task Title</th>
                                    <th style="width: 115px; text-align: center;">Status / Qty</th>
                                </tr>
                            </thead>
                            <tbody id="matrix-combined-log-tbody">
                                <tr><td colspan="6" style="text-align: center; padding: 24px; color: var(--text-muted);">Loading entries...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
