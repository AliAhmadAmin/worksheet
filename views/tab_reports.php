        <!-- TAB 3: MATRIX REPORTS & ANALYTICS -->
        <section id="tab-reports" class="tab-section <?= (($currentPage ?? '') === 'reports' || !isset($currentPage)) ? 'active' : '' ?>">
            <!-- Executive Header & Single-Row Filter Bar -->
            <div class="report-header-banner" style="display: block; padding: 16px 20px; margin-bottom: 14px;">
                <!-- Top Title -->
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                    <div class="card-title-group" style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.25); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">📊</div>
                        <div>
                            <h3 style="margin: 0; font-size: 16.5px; font-weight: 800; color: var(--text-main);">Production &amp; Content Analytics Matrix</h3>
                            <p style="margin: 2px 0 0; font-size: 12px; color: var(--text-muted);">Department output, employee performance, tasks completed, and daily worksheet reports.</p>
                        </div>
                    </div>
                </div>

                <!-- Single-Row Filter Bar: Department -> Employee -> Quick Presets -> Date Range -> Refresh -> Print Report -->
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; background: var(--bg-card-elevated); padding: 8px 10px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                    <select id="matrix-dept-filter" class="input-control" onchange="handleMatrixDeptChange()" style="font-size: 12.5px; font-weight: 600; min-width: 165px; max-width: 205px; height: 36px; padding: 0 10px;">
                        <option value="all">🏢 All Departments</option>
                    </select>

                    <!-- Searchable Employee Filter Dropdown -->
                    <div class="searchable-dropdown-wrapper" id="matrix-emp-search-wrapper" style="position: relative; min-width: 195px; flex: 1; max-width: 245px;">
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
                        <input type="date" id="report-start-date" class="input-control" value="<?= date('Y-m-d', strtotime('-7 days')) ?>" onchange="handleMatrixCustomDateChange()" style="border: none; background: transparent; padding: 2px 3px; font-size: 12px; width: 116px; height: 32px;">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 600;">–</span>
                        <input type="date" id="report-end-date" class="input-control" value="<?= date('Y-m-d') ?>" onchange="handleMatrixCustomDateChange()" style="border: none; background: transparent; padding: 2px 3px; font-size: 12px; width: 116px; height: 32px;">
                    </div>

                    <button type="button" id="btn-print-matrix-report" class="btn btn-primary" onclick="printMatrixReport()" style="margin-left: auto; height: 36px; padding: 0 14px; font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; border-radius: 8px; white-space: nowrap;">
                        <span>🖨️</span> <span id="btn-print-matrix-label">Print Matrix</span>
                    </button>
                </div>
            </div>

            <!-- Clean Sub-View Switcher (Performance Matrix | Programs Matrix | Detailed Work Log) -->
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <div style="display: inline-flex; gap: 4px; background: var(--bg-card); padding: 4px; border-radius: 10px; border: 1px solid var(--border-color); box-shadow: var(--shadow-sm); flex-wrap: wrap;">
                    <button type="button" id="btn-mat-view-overview" class="btn btn-primary" onclick="switchMatrixMainView('overview')" style="padding: 6px 15px; font-size: 12.5px; font-weight: 700; border: none; border-radius: 7px;">
                        📊 Performance Matrix
                    </button>
                    <button type="button" id="btn-mat-view-programs" class="btn btn-outline" onclick="switchMatrixMainView('programs')" style="padding: 6px 15px; font-size: 12.5px; font-weight: 700; border: none; border-radius: 7px;">
                        🎬 Programs Matrix <span id="mat-view-programs-badge" style="margin-left: 5px; font-size: 11px; padding: 1px 6px; border-radius: 10px; background: rgba(16, 185, 129, 0.15); color: #059669; font-weight: 800;">0</span>
                    </button>
                    <button type="button" id="btn-mat-view-entries" class="btn btn-outline" onclick="switchMatrixMainView('entries')" style="padding: 6px 15px; font-size: 12.5px; font-weight: 700; border: none; border-radius: 7px;">
                        📋 Tasks &amp; WorkSheet Log <span id="mat-view-entries-badge" style="margin-left: 5px; font-size: 11px; padding: 1px 6px; border-radius: 10px; background: rgba(16, 185, 129, 0.15); color: #059669; font-weight: 800;">0</span>
                    </button>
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
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                        <div>
                            <h4 style="margin: 0; font-size: 15.5px; font-weight: 800;">Department &amp; Employee Performance Breakdown</h4>
                            <span style="font-size: 11.5px; color: var(--text-muted);">Click any employee to view their Tasks &amp; WorkSheet report</span>
                        </div>
                        <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <select id="matrix-emp-activity-filter" class="input-control" onchange="handleMatrixActivityFilterChange()" style="height: 32px; padding: 0 10px; font-size: 12px; font-weight: 600; border-radius: 7px; min-width: 155px;">
                                <option value="all">👥 All Staff</option>
                                <option value="active">✅ With Activity</option>
                                <option value="zero">⚪ Zero Activity</option>
                            </select>
                            <span id="matrix-emp-shown-count" style="font-size: 11.5px; font-weight: 700; color: var(--text-muted); background: var(--bg-card-elevated); padding: 5px 10px; border-radius: 7px; border: 1px solid var(--border-color); white-space: nowrap;">0 staff</span>
                        </div>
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

            <!-- VIEW 2: PROGRAMS PRODUCTION MATRIX (Department / Individual Anchor, Producer, Host) -->
            <div id="matrix-view-programs" style="display: none;">
                <div class="matrix-card" style="padding: 18px 20px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                        <div>
                            <h4 id="matrix-programs-title" style="margin: 0; font-size: 15.5px; font-weight: 800;">🎬 Program Production Matrix</h4>
                            <span id="matrix-programs-subtitle" style="font-size: 11.5px; color: var(--text-muted);">Episode count, stage progress, revisions, and turnaround time by department or individual Anchor / Producer.</span>
                        </div>
                        <div id="matrix-programs-summary-pills" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;"></div>
                    </div>
                    <div class="table-responsive">
                        <table class="interactive-table" style="font-size: 12.5px;">
                            <thead>
                                <tr>
                                    <th style="width: 100px; white-space: nowrap;">Air Date</th>
                                    <th>Program &amp; Episode</th>
                                    <th style="white-space: nowrap;">City / Format</th>
                                    <th style="white-space: nowrap;">Anchor &amp; Producer</th>
                                    <th style="white-space: nowrap; text-align: center;">Stage (13)</th>
                                    <th style="white-space: nowrap; text-align: center;">Revisions</th>
                                    <th style="white-space: nowrap; text-align: center;">⏱️ Time Taken</th>
                                    <th style="white-space: nowrap; text-align: center;">Clips / Reels</th>
                                </tr>
                            </thead>
                            <tbody id="matrix-programs-tbody">
                                <tr><td colspan="8" style="text-align: center; padding: 26px; color: var(--text-muted);">Loading programs...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- VIEW 3: DETAILED COMBINED WORK LOG (Tasks + Daily WorkSheet Entries — Load-on-Scroll + Search & Filters) -->
            <div id="matrix-view-entries" style="display: none;">
                <style>
                    .mat-log-toolbar {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        flex-wrap: wrap;
                        gap: 10px;
                        margin-bottom: 12px;
                    }
                    .mat-log-controls {
                        display: flex;
                        align-items: center;
                        gap: 8px;
                        flex-wrap: wrap;
                        padding: 9px 12px;
                        background: var(--bg-card-elevated);
                        border: 1px solid var(--border-color);
                        border-radius: 10px;
                        margin-bottom: 12px;
                    }
                    .mat-log-search-wrap {
                        position: relative;
                        flex: 1;
                        min-width: 200px;
                        display: flex;
                        align-items: center;
                    }
                    .mat-log-search-wrap input {
                        width: 100%;
                        height: 34px;
                        padding: 0 28px 0 10px;
                        font-size: 12.5px;
                        border-radius: 8px;
                        background: var(--bg-card);
                    }
                    .mat-log-subfilter {
                        height: 34px;
                        padding: 0 10px;
                        font-size: 12px;
                        font-weight: 600;
                        border-radius: 8px;
                        background: var(--bg-card);
                        min-width: 150px;
                    }
                    .mat-log-footer {
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        gap: 10px;
                        padding: 14px 12px 4px;
                        font-size: 12px;
                        color: var(--text-muted);
                    }
                    @media (max-width: 768px) {
                        #matrix-combined-log-card { padding: 12px !important; }
                        .mat-log-controls { flex-direction: column; align-items: stretch; padding: 9px; }
                        .mat-log-search-wrap { min-width: 0; width: 100%; }
                        .mat-log-subfilter { width: 100%; }
                        .mat-log-source-pills { width: 100%; display: grid !important; grid-template-columns: repeat(3, minmax(0, 1fr)); }
                        .mat-log-source-pills button { padding: 6px 4px !important; font-size: 11px !important; text-align: center; justify-content: center; }
                    }
                </style>
                <div class="matrix-card" id="matrix-combined-log-card" style="padding: 18px 20px;">
                    <div class="mat-log-toolbar">
                        <div>
                            <h4 id="matrix-combined-log-title" style="margin: 0; font-size: 15.5px; font-weight: 800;">📋 Detailed Work Entries (Tasks &amp; WorkSheet)</h4>
                            <span id="matrix-combined-log-subtitle" style="font-size: 11.5px; color: var(--text-muted);">Scroll to load more entries automatically.</span>
                        </div>
                        <div class="mat-log-source-pills" style="display: inline-flex; gap: 4px; background: var(--bg-input); padding: 3px; border-radius: var(--radius-md); border: 1px solid var(--border-color);">
                            <button type="button" id="btn-mat-log-all" class="btn btn-primary" onclick="switchMatrixLogTab('all')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">All (<span id="mat-log-cnt-all">0</span>)</button>
                            <button type="button" id="btn-mat-log-tasks" class="btn btn-outline" onclick="switchMatrixLogTab('tasks')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">🎯 Tasks (<span id="mat-log-cnt-tasks">0</span>)</button>
                            <button type="button" id="btn-mat-log-sheets" class="btn btn-outline" onclick="switchMatrixLogTab('sheets')" style="padding: 4px 11px; font-size: 11.5px; font-weight: 700; border: none;">📝 WorkSheet (<span id="mat-log-cnt-sheets">0</span>)</button>
                        </div>
                    </div>

                    <!-- Inline Search & Smart Type/Status Filter Bar -->
                    <div class="mat-log-controls">
                        <div class="mat-log-search-wrap">
                            <input type="text" id="mat-log-search-input" class="input-control" placeholder="🔍 Search title, link, employee, department..." oninput="handleMatrixLogSearchInput(this.value)" autocomplete="off">
                            <button type="button" id="mat-log-search-clear" onclick="clearMatrixLogSearch()" style="display: none; position: absolute; right: 7px; background: transparent; border: none; font-size: 12px; cursor: pointer; color: var(--text-muted); line-height: 1;" title="Clear search">✕</button>
                        </div>
                        <select id="mat-log-type-filter" class="input-control mat-log-subfilter" onchange="handleMatrixLogSubFilterChange()" title="Filter by WorkSheet Content Type">
                            <option value="">📂 All Content Types</option>
                        </select>
                        <select id="mat-log-status-filter" class="input-control mat-log-subfilter" onchange="handleMatrixLogSubFilterChange()" style="display: none;" title="Filter by Task Status">
                            <option value="">⚡ All Task Statuses</option>
                            <option value="completed">✅ Completed</option>
                            <option value="in_progress">⚡ In Progress</option>
                            <option value="pending">⏳ Pending</option>
                        </select>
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

                    <!-- Infinite Scroll Sentinel & Load More Footer -->
                    <div id="matrix-log-sentinel" style="height: 2px; width: 100%;"></div>
                    <div id="matrix-log-footer" class="mat-log-footer" style="display: none;"></div>
                </div>
            </div>
        </section>
