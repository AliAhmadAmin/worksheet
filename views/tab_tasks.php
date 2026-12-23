        <!-- TAB 2: DEDICATED FULL-PAGE ASSIGN TASK COMMAND CENTER -->
        <section id="tab-tasks" class="tab-section <?= (($currentPage ?? '') === 'tasks' || !isset($currentPage)) ? 'active' : '' ?>">
            <style>
                .task-kpi-card {
                    cursor: pointer;
                    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
                    user-select: none;
                }
                .task-kpi-card:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
                }
                .task-kpi-card.active-card {
                    box-shadow: 0 0 0 2.5px var(--primary, #10b981), 0 4px 14px rgba(0,0,0,0.12);
                    transform: translateY(-2px);
                }
                .tasks-kpi-grid {
                    display: grid;
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                    gap: 12px;
                    margin-bottom: 16px;
                }
                .tasks-filter-toolbar {
                    background: var(--bg-card-elevated);
                    border: 1px solid var(--border-color);
                    border-radius: 12px;
                    padding: 12px 14px;
                    margin-bottom: 16px;
                }
                .tasks-filter-row {
                    display: flex;
                    align-items: flex-end;
                    flex-wrap: wrap;
                    gap: 10px;
                }
                .tasks-filter-search { flex: 1; min-width: 190px; }
                .tasks-filter-dept { flex: 0 0 185px; }
                .tasks-filter-dates-wrap { display: flex; align-items: flex-end; gap: 10px; }
                .tasks-filter-date-col { flex: 0 0 142px; }
                .tasks-filter-view { flex: 0 0 auto; }
                .tasks-filter-lbl {
                    display: block;
                    font-size: 10.5px;
                    font-weight: 800;
                    color: var(--text-muted);
                    text-transform: uppercase;
                    letter-spacing: 0.04em;
                    margin-bottom: 4px;
                }
                .tasks-mobile-date-btn { display: none; }
                .tasks-mobile-cards { display: none; }
                .tasks-mcard {
                    background: var(--bg-card);
                    border: 1px solid var(--border-color);
                    border-radius: 12px;
                    padding: 12px 13px;
                    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
                    transition: border-color 0.15s ease, transform 0.12s ease;
                }
                .tasks-mcard:active { transform: scale(0.992); }
                .tasks-mcard-stat {
                    display: inline-flex;
                    align-items: center;
                    gap: 4px;
                    padding: 3px 8px;
                    border-radius: 99px;
                    font-size: 11px;
                    font-weight: 700;
                    white-space: nowrap;
                }
                @media (max-width: 900px) {
                    .tasks-kpi-grid {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                        gap: 9px;
                        margin-bottom: 12px;
                    }
                }
                @media (max-width: 768px) {
                    #tab-tasks .worksheet-card {
                        padding: 14px 12px !important;
                    }
                    .tasks-header-bar {
                        flex-direction: column !important;
                        align-items: stretch !important;
                        gap: 10px !important;
                        margin-bottom: 12px !important;
                    }
                    #tasks-page-title {
                        font-size: 16px !important;
                    }
                    #tasks-page-desc {
                        display: none !important;
                    }
                    .tasks-header-actions {
                        width: 100%;
                        display: grid !important;
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                        gap: 8px !important;
                    }
                    .tasks-header-actions .btn {
                        width: 100%;
                        justify-content: center;
                        padding: 8px 10px !important;
                        font-size: 12px !important;
                        border-radius: 9px !important;
                    }
                    .task-kpi-card {
                        padding: 10px 12px !important;
                    }
                    .task-kpi-card span {
                        font-size: 10px !important;
                    }
                    .task-kpi-card h3 {
                        font-size: 20px !important;
                    }
                    .tasks-filter-toolbar {
                        padding: 10px;
                        margin-bottom: 12px;
                    }
                    .tasks-filter-row {
                        display: grid;
                        grid-template-columns: minmax(0, 1fr);
                        gap: 8px;
                    }
                    .tasks-filter-lbl {
                        display: none;
                    }
                    .tasks-filter-search {
                        min-width: 0;
                        display: flex;
                        align-items: center;
                        gap: 7px;
                    }
                    .tasks-filter-search .input-control {
                        flex: 1;
                        min-width: 0;
                        border-radius: 9px !important;
                    }
                    .tasks-mobile-date-btn {
                        display: inline-flex;
                        align-items: center;
                        gap: 5px;
                        height: 38px;
                        padding: 0 11px;
                        border-radius: 9px;
                        border: 1px solid var(--border-color);
                        background: var(--bg-card);
                        color: var(--text-main);
                        font-size: 12px;
                        font-weight: 700;
                        cursor: pointer;
                        white-space: nowrap;
                        flex-shrink: 0;
                        position: relative;
                    }
                    .tasks-mobile-date-btn.has-dates {
                        border-color: #10b981;
                        background: rgba(16, 185, 129, 0.1);
                        color: #059669;
                    }
                    .tasks-filter-dates-wrap {
                        display: none;
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                        gap: 8px;
                    }
                    .tasks-filter-dates-wrap.open {
                        display: grid;
                    }
                    .tasks-filter-dates-wrap .tasks-filter-lbl {
                        display: block;
                        font-size: 10px;
                        margin-bottom: 3px;
                    }
                    .tasks-filter-date-col {
                        flex: unset;
                        min-width: 0;
                    }
                    .tasks-filter-date-col .input-control {
                        width: 100%;
                        min-width: 0;
                        box-sizing: border-box;
                        padding: 0 8px !important;
                        font-size: 12px !important;
                        border-radius: 9px !important;
                    }
                    .tasks-filter-dept {
                        flex: unset;
                        width: 100%;
                    }
                    .tasks-filter-dept .input-control {
                        border-radius: 9px !important;
                    }
                    .tasks-filter-view {
                        width: 100%;
                    }
                    .tasks-view-seg {
                        width: 100% !important;
                        display: grid !important;
                        grid-template-columns: 1fr 1fr;
                        border-radius: 9px !important;
                    }
                    .tasks-view-seg .btn {
                        width: 100%;
                        justify-content: center;
                        border-radius: 7px !important;
                    }
                    .tasks-desktop-table {
                        display: none !important;
                    }
                    .tasks-mobile-cards {
                        display: flex;
                        flex-direction: column;
                        gap: 9px;
                    }
                }
            </style>

            <div class="worksheet-card">
                <!-- Header with Title and Primary Actions -->
                <div class="card-header-flex tasks-header-bar" style="flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; margin-bottom: 16px;">
                    <div class="card-title-group">
                        <h3 id="tasks-page-title" style="display: flex; align-items: center; gap: 8px; margin: 0; font-size: 18px; font-weight: 800;">
                            <span>🎯</span> <span>Assign Task Command Center</span>
                        </h3>
                        <p id="tasks-page-desc" style="margin: 3px 0 0 0; font-size: 12.5px; color: var(--text-muted);">Assign specific tasks to individual team members, filter by status and date range, and monitor real-time completion.</p>
                    </div>

                    <div class="controls-group tasks-header-actions" style="display: flex; align-items: center; gap: 10px;">
                        <button type="button" class="btn btn-outline admin-only" onclick="openHodWhatsAppModal()" title="Configure your personal OrbitSend WhatsApp credentials & AI Vision" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; font-size: 12.5px; padding: 7px 13px; border-radius: 6px;">
                            <span>💬</span> <span>WhatsApp & AI</span>
                        </button>

                        <button type="button" class="btn btn-primary admin-only" onclick="openAssignTaskModal()" style="font-weight: 700; font-size: 12.5px; padding: 7px 16px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px;">
                            ➕ Assign New Task
                        </button>
                    </div>
                </div>

                <!-- Interactive KPI Metrics Cards -->
                <div class="tasks-kpi-grid">
                    <div id="card-task-total" class="task-kpi-card" onclick="filterTasksByCard('all')" style="background: var(--bg-card-elevated); padding: 14px 16px; border-radius: var(--radius-md); border: 1px solid var(--border-color); border-left: 4px solid var(--primary, #3b82f6);" title="Click to view all tasks">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">📋 TOTAL TASKS</span>
                        <h3 id="task-metric-total" style="font-size: 24px; font-weight: 800; color: var(--primary, #3b82f6); margin: 4px 0 0 0; line-height: 1;">0</h3>
                    </div>
                    <div id="card-task-pending" class="task-kpi-card" onclick="filterTasksByCard('pending')" style="background: var(--bg-card-elevated); padding: 14px 16px; border-radius: var(--radius-md); border: 1px solid var(--border-color); border-left: 4px solid #eab308;" title="Click to filter Pending tasks">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">⏳ PENDING</span>
                        <h3 id="task-metric-pending" style="font-size: 24px; font-weight: 800; color: #eab308; margin: 4px 0 0 0; line-height: 1;">0</h3>
                    </div>
                    <div id="card-task-progress" class="task-kpi-card" onclick="filterTasksByCard('in_progress')" style="background: var(--bg-card-elevated); padding: 14px 16px; border-radius: var(--radius-md); border: 1px solid var(--border-color); border-left: 4px solid #6366f1;" title="Click to filter In Progress tasks">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">⚡ IN PROGRESS</span>
                        <h3 id="task-metric-progress" style="font-size: 24px; font-weight: 800; color: #6366f1; margin: 4px 0 0 0; line-height: 1;">0</h3>
                    </div>
                    <div id="card-task-completed" class="task-kpi-card" onclick="filterTasksByCard('completed')" style="background: var(--bg-card-elevated); padding: 14px 16px; border-radius: var(--radius-md); border: 1px solid var(--border-color); border-left: 4px solid #10b981;" title="Click to filter Completed tasks">
                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">✅ COMPLETED</span>
                        <h3 id="task-metric-completed" style="font-size: 24px; font-weight: 800; color: #10b981; margin: 4px 0 0 0; line-height: 1;">0</h3>
                    </div>
                </div>

                <!-- Dedicated Filters & Search Toolbar -->
                <div class="tasks-filter-toolbar">
                    <div class="tasks-filter-row">
                        <!-- Live Search Input (+ Mobile Date Filter Toggle) -->
                        <div class="tasks-filter-search">
                            <label class="tasks-filter-lbl">🔍 Search</label>
                            <input type="text" id="task-search-input" class="input-control" placeholder="Search person, code, title..." oninput="handleTaskSearchInput(this.value)" style="padding: 7px 11px; font-size: 12.5px; height: 38px; border-radius: 6px; width: 100%;">
                            <button type="button" id="btn-mobile-task-dates" class="tasks-mobile-date-btn" onclick="toggleMobileTaskDateFilters()">
                                <span>📅</span><span>Dates</span>
                            </button>
                        </div>

                        <!-- Department Filter -->
                        <div class="admin-only tasks-filter-dept">
                            <label class="tasks-filter-lbl">🏢 Department</label>
                            <select id="task-filter-dept" class="input-control" onchange="loadAssignedTasks()" style="font-size: 12.5px; font-weight: 600; padding: 0 10px; height: 38px; border-radius: 6px; width: 100%;">
                                <option value="">🏢 All Departments</option>
                            </select>
                        </div>

                        <!-- Date Range (Inline on desktop, collapsible 2-col drawer on mobile) -->
                        <div id="tasks-filter-dates-wrap" class="tasks-filter-dates-wrap">
                            <div class="tasks-filter-date-col">
                                <label class="tasks-filter-lbl">📅 Date From</label>
                                <input type="date" id="task-filter-from" class="input-control" value="" style="font-size: 12.5px; padding: 7px 10px; height: 38px; border-radius: 6px; width: 100%;" onchange="updateTaskDatesBtnIndicator(); loadAssignedTasks();">
                            </div>
                            <div class="tasks-filter-date-col">
                                <label class="tasks-filter-lbl">📅 Date To</label>
                                <input type="date" id="task-filter-to" class="input-control" value="" style="font-size: 12.5px; padding: 7px 10px; height: 38px; border-radius: 6px; width: 100%;" onchange="updateTaskDatesBtnIndicator(); loadAssignedTasks();">
                            </div>
                        </div>

                        <!-- Hidden inputs for state preservation (status filter driven by KPI cards) -->
                        <input type="hidden" id="task-filter-status" value="">
                        <input type="hidden" id="task-filter-emp" value="">

                        <!-- View Toggle: By Member vs Task List -->
                        <div class="admin-only tasks-filter-view">
                            <label class="tasks-filter-lbl">👁️ View</label>
                            <div class="tasks-view-seg" style="display: inline-flex; background: var(--bg-card); padding: 3px; border-radius: 6px; border: 1px solid var(--border-color); gap: 2px; height: 38px; align-items: center;">
                                <button type="button" id="btn-tasks-view-team" class="btn btn-sm btn-primary" onclick="switchTasksView('team')" style="padding: 5px 12px; font-size: 12px; font-weight: 700; border-radius: 4px; border: none; height: 30px;">
                                    👥 By Member
                                </button>
                                <button type="button" id="btn-tasks-view-list" class="btn btn-sm btn-outline" onclick="switchTasksView('list')" style="padding: 5px 12px; font-size: 12px; font-weight: 700; border-radius: 4px; border: none; height: 30px;">
                                    📋 Task List
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- VIEW 1: Team Members Dashboard (Grouped by Person - Default) -->
                <div id="tasks-team-view">
                    <div class="table-responsive tasks-desktop-table">
                        <table class="interactive-table">
                            <thead>
                                <tr>
                                    <th style="width: 28%;">Team Member</th>
                                    <th style="width: 14%;">Department</th>
                                    <th style="width: 10%; text-align: center;">Total Tasks</th>
                                    <th style="width: 11%; text-align: center;">Pending</th>
                                    <th style="width: 11%; text-align: center;">In Progress</th>
                                    <th style="width: 11%; text-align: center;">Completed</th>
                                    <th style="width: 15%; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="team-tasks-tbody">
                                <!-- Populated via tasks.js -->
                            </tbody>
                        </table>
                    </div>
                    <div id="tasks-team-mobile-cards" class="tasks-mobile-cards">
                        <!-- Native Mobile Member Cards populated via tasks.js -->
                    </div>
                </div>

                <!-- VIEW 2: All Tasks Flat Table -->
                <div id="tasks-list-view" style="display: none;">
                    <div class="table-responsive tasks-desktop-table">
                        <table class="interactive-table">
                            <thead>
                                <tr>
                                    <th style="width: 1%; white-space: nowrap; min-width: 175px;" id="th-task-person">Assigned To</th>
                                    <th style="text-align: left;">Task &amp; Details</th>
                                    <th style="width: 1%; white-space: nowrap;">Start Date</th>
                                    <th style="width: 1%; white-space: nowrap;">Completed</th>
                                    <th style="width: 1%; white-space: nowrap;">Status</th>
                                    <th style="width: 1%; white-space: nowrap; text-align: right;" id="th-task-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="admin-tasks-tbody">
                                <!-- Populated via tasks.js -->
                            </tbody>
                        </table>
                    </div>
                    <div id="tasks-list-mobile-cards" class="tasks-mobile-cards">
                        <!-- Native Mobile Task Cards populated via tasks.js -->
                    </div>
                </div>
            </div>
        </section>
