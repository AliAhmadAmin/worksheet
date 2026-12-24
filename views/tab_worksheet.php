        <!-- TAB 1: DASHBOARD / HOURLY WORKSHEET (DEDICATED PAGE) -->
        <?php
        $userRoleWs = strtolower($authUser['role'] ?? '');
        $canInspectWs = in_array($userRoleWs, ['super_admin', 'admin', 'hod']) || !empty($authUser['can_inspect_sheets']) || !empty($authUser['can_log_mistakes']);
        $isHodWs = in_array($userRoleWs, ['hod', 'deputy_hod']);
        $isWsInitiallyActive = (($currentPage ?? '') === 'worksheet' || (!$isHodWs && ($currentPortal ?? '') === 'digital'));
        ?>
        <section id="tab-worksheet" class="tab-section <?= $isWsInitiallyActive ? 'active ws-initial-loading' : '' ?>">
            <!-- EMPLOYEE PERSONAL SHIFT HERO (Hidden for Admin) -->
            <!-- EMPLOYEE PERSONAL SHIFT HERO (Hidden for Admin) -->
            <div id="hero-employee-container" class="shift-hero-card employee-only" style="<?= $canInspectWs ? 'display: none;' : '' ?>">
                <!-- Left: Profile Info, Shift Meta & Status Chips -->
                <div class="shift-left-meta">
                    <div id="hero-profile-avatar" class="meta-profile-circle" onclick="openMyProfileModal()" style="cursor: pointer; overflow: hidden; display: flex; align-items: center; justify-content: center; position: relative;" title="Click to edit profile & photo">
                        <?php if (!empty($authUser['avatar'])): ?>
                            <img src="<?= htmlspecialchars($authUser['avatar']) ?>" style="width: 100%; height: 100%; object-fit: cover;" alt="<?= htmlspecialchars($authUser['name']) ?>" onerror="this.outerHTML='<span id=\'hero-profile-avatar-char\'>👤</span>';">
                        <?php else: ?>
                            <span id="hero-profile-avatar-char"><?= htmlspecialchars(strtoupper(substr($authUser['name'] ?? 'U', 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="shift-details">
                        <div class="shift-details-top">
                            <h2 id="hero-emp-name"><?= htmlspecialchars($authUser['name'] ?? 'Employee Name') ?></h2>
                            <span class="hero-dot-separator">•</span>
                            <span id="hero-emp-meta" class="hero-meta-subtitle"><?= htmlspecialchars(($authUser['designation'] ?? 'Staff') . ' • ' . ($authUser['department_name'] ?? 'Digital') . ' • ' . ($authUser['team_name'] ?? 'Team')) ?></span>
                        </div>
                        <div class="shift-meta-chips-row">
                            <span class="shift-chip shift-chip-punch">
                                🕒 In: <strong id="hero-checkin-time" style="color: #0284c7;">--:--</strong> • Out: <strong id="hero-checkout-time" style="color: #ea580c;">--:--</strong>
                            </span>
                            <span id="hero-roster-pill" class="shift-chip" style="display: none; background: rgba(168, 85, 247, 0.12); color: #c084fc; border-color: rgba(168, 85, 247, 0.25);">
                                📅 Shift: <span id="hero-roster-shift-text">--</span>
                            </span>
                            <span id="hero-late-pill" class="shift-chip" style="display: none;"></span>
                            <span id="employee-sheet-lock-badge" class="badge-lock unlocked">🔓 Active</span>
                            <span id="employee-sub-hod-check-badge" class="badge" style="display: none;"></span>
                            <span id="employee-hod-check-badge" class="badge" style="display: none;"></span>
                        </div>
                    </div>
                </div>

                <!-- Right: Duty Hours Timer + Action Buttons Toolbar -->
                <div class="shift-right-controls">
                    <div class="shift-compact-timer" title="My Live Duty Hours for today's shift">
                        <span class="timer-indicator"></span>
                        <div class="timer-text-group">
                            <span class="timer-label">Duty Hours</span>
                            <span id="duty-timer-digits" class="timer-digits">0:00:00</span>
                        </div>
                    </div>

                    <div class="shift-actions">
                        <span id="hero-shift-completed-chip" class="shift-chip shift-chip-completed" style="display: none;">
                            ✓ Shift Completed
                        </span>
                        <button type="button" id="btn-self-holiday" class="btn btn-outline" style="border-color: #8b5cf6; color: #8b5cf6; font-weight: 700;" onclick="handleToggleHoliday()" title="Self-Check: Mark this date as your scheduled Day Off / Holiday">
                            🏖️ Day Off
                        </button>
                        <button type="button" id="btn-check-in" class="btn btn-success ws-btn-checkin" onclick="handleCheckIn()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                            <span>Check In</span>
                        </button>
                        <button type="button" id="btn-check-out" class="btn btn-danger ws-btn-checkout" style="display: none;" onclick="handleCheckOut()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            <span>Check Out</span>
                        </button>
                        <button type="button" id="btn-employee-print-sheet" class="btn btn-primary" onclick="triggerPrintSheet()">
                            🖨️ Print Sheet
                        </button>
                    </div>
                </div>

                <!-- Next Day Check-In Transition Banner (Shows when current date is checked out) -->
                <div id="hero-next-day-bar" style="display: none; width: 100%; margin-top: 10px; padding: 10px 14px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: var(--radius-md); align-items: center; justify-content: space-between; font-size: 12.5px; flex-wrap: wrap; gap: 8px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 15px;">✅</span>
                        <span><strong>Shift completed & locked for <span id="hero-shift-date-label">Today</span>.</strong> Ready for next day check-in.</span>
                    </div>
                    <button type="button" class="btn btn-outline" style="padding: 4px 12px; font-size: 11.5px; font-weight: 700; border-color: var(--primary);" onclick="goToNextDay()">
                        ⏭️ Advance to Next Day
                    </button>
                </div>
            </div>

            <!-- Main Worksheet Area (Full Width) -->
            <div class="worksheet-card">
                <!-- ADMIN INTEGRATED INSPECTOR & CONTROLLER HEADER -->
                <div class="admin-only" id="admin-inspector-header-container" style="<?= $canInspectWs ? '' : 'display: none;' ?>; border-bottom: 1px solid var(--border-color); padding-bottom: 14px; margin-bottom: 14px; transition: all 0.3s ease;">
                    <div class="ws-inspector-topbar">
                        <div class="ws-inspector-title-col">
                            <div class="ws-inspector-title-row">
                                <h3 id="admin-inspector-title" class="ws-inspector-heading">Daily WorkSheet</h3>
                                <span id="admin-sub-hod-badge" class="badge" style="display: none; font-size: 11px; padding: 3px 10px; border-radius: 20px;"></span>
                                <span id="admin-verified-header-badge" class="badge" style="display: none; font-size: 11px; padding: 3px 10px; border-radius: 20px;"></span>
                            </div>
                            <p id="admin-inspector-subtitle" class="ws-inspector-sub" style="display: none;"></p>
                        </div>

                        <div class="ws-duty-status-pill" title="Selected employee duty hours & lock status">
                            <span id="sheet-lock-badge" class="ws-status-dot-badge unlocked"><span class="ws-dot"></span>--</span>
                            <span class="ws-duty-divider"></span>
                            <div class="ws-duty-metric">
                                <span class="ws-duty-lbl">Duty Hours</span>
                                <span id="admin-emp-duty-hours" class="ws-duty-val">--:--:--</span>
                            </div>
                        </div>
                    </div>

                    <!-- Center-Aligned Inspector Showcase Box -->
                    <div id="admin-inspector-box" class="admin-inspector-box">
                        <!-- Top Row: Clustered Responsive Groups (Seamless single row on 90%/desktop, elegant wrapping on 100%/laptops/mobile) -->
                        <div class="admin-inspector-controls-row">
                            <!-- Group 1: Avatar & Employee Selector -->
                            <div class="admin-ctrl-group admin-ctrl-emp">
                                <div id="admin-viewed-emp-avatar" class="admin-inspector-avatar"></div>
                                
                                <!-- Searchable Employee Combobox Wrapper -->
                                <div class="searchable-dropdown-wrapper" id="admin-emp-search-wrapper" style="position: relative; display: inline-block;">
                                    <button type="button" id="admin-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13.5px; padding: 7px 12px; min-width: 140px; width: auto; max-width: 210px; border-color: var(--primary); background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleAdminEmpDropdown()">
                                        <span id="admin-emp-dropdown-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Loading...</span>
                                        <span style="font-size: 10px; color: var(--text-muted);">▼</span>
                                    </button>

                                    <!-- Hidden select to preserve background synchronization -->
                                    <select id="admin-employee-select" style="display: none;" onchange="handleAdminSelectEmployee(this.value)">
                                        <!-- Populated dynamically -->
                                    </select>

                                    <!-- Floating Search Dropdown Menu -->
                                    <div id="admin-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; min-width: 250px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1050; padding: 8px; text-align: left;">
                                        <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                            <input type="text" id="admin-emp-search-input" class="input-control" placeholder="🔍 Search employee..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterAdminEmpDropdown(this.value)" autocomplete="off">
                                        </div>
                                        <div id="admin-emp-dropdown-list" style="max-height: 220px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                            <!-- Populated dynamically -->
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Group 2: Date Navigation -->
                            <?php $wsInitDate = !empty($_GET['date']) ? htmlspecialchars($_GET['date']) : (!empty($_GET['sheet_date']) ? htmlspecialchars($_GET['sheet_date']) : date('Y-m-d')); ?>
                            <div class="admin-ctrl-group admin-ctrl-date">
                                <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 12px;" onclick="goToPrevDay()" title="Previous Day">◀</button>
                                <input type="date" id="worksheet-date-picker" class="input-control worksheet-date-input" value="<?= $wsInitDate ?>" style="padding: 6px 10px; font-weight: 600;" onchange="changeWorksheetDate(this.value)">
                                <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 12px;" onclick="goToNextDay()" title="Next Day">▶</button>
                            </div>

                            <!-- Group 3: Admin Live Attendance Controls (hidden until real shift state loads) -->
                            <div class="admin-ctrl-group admin-ctrl-attendance" style="display: none;">
                                <button type="button" id="admin-btn-check-in" class="btn btn-success ws-btn-checkin" style="display: none; padding: 6px 13px; font-size: 12px; font-weight: 700;" onclick="handleAdminCheckIn()" title="Record Check-In for this employee">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                                    <span>Check In</span>
                                </button>
                                <button type="button" id="admin-btn-check-out" class="btn btn-danger ws-btn-checkout" style="display: none; padding: 6px 13px; font-size: 12px; font-weight: 700;" onclick="handleAdminCheckOut()" title="Record Check-Out and complete shift for this employee">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                    <span>Check Out</span>
                                </button>
                            </div>

                            <!-- Group 4: Sheet Actions -->
                            <div class="admin-ctrl-group admin-ctrl-actions">
                                <button type="button" id="admin-btn-log-mistake" class="btn btn-outline" style="display: none; padding: 6px 13px; font-size: 12px; font-weight: 700; border-color: #f59e0b; color: #d97706;" onclick="openAddMistakeModal()" title="Log a Quality Mistake or Defect for this Employee">
                                    <span>⚠️</span> Log Mistake
                                </button>
                                <button type="button" id="admin-btn-sub-hod-check" class="btn btn-outline" style="padding: 6px 13px; font-size: 12px; font-weight: 700; display: none; align-items: center; gap: 5px;" onclick="handleToggleSubHodCheckSheet()" title="Mark this worksheet as Verified by Sub-HOD">
                                    <span>📝</span> <span id="admin-btn-sub-hod-check-text">Sub-HOD Verify</span>
                                </button>
                                <button type="button" id="admin-btn-hod-check" class="btn btn-success" style="padding: 6px 13px; font-size: 12px; font-weight: 700; display: none; align-items: center; gap: 5px;" onclick="handleToggleHodCheckSheet()" title="Mark this worksheet as Approved by Parent HOD">
                                    <span>⭐</span> <span id="admin-btn-hod-check-text">HOD Approval</span>
                                </button>
                                <button type="button" id="admin-btn-print" class="btn btn-outline" style="padding: 6px 12px; font-size: 12px;" onclick="triggerPrintSheet()">
                                    🖨️ Print
                                </button>
                                <button type="button" id="admin-btn-actions-menu" class="btn btn-outline ws-btn-actions" style="padding: 6px 12px; font-size: 12px; font-weight: 700;" onclick="toggleAdminActionsMenu(this, event)" title="Sheet Actions (Day Off, Lock/Unlock, Options)">
                                    <span>Actions</span>
                                    <svg class="ws-actions-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Floating Sheet Actions Menu -->
                        <div id="admin-ws-actions-menu" class="ws-actions-dropdown-menu" style="display: none;" role="menu">
                            <button type="button" id="admin-btn-edit-shift" class="ws-action-menu-item ws-action-shift" onclick="closeAdminActionsMenu(); openAdminShiftModal();" title="Manually edit or backdate shift check-in and check-out times">
                                <span class="ws-am-ico">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                </span>
                                <span class="ws-am-text">
                                    <span class="ws-am-label">Edit Shift</span>
                                    <span class="ws-am-sub">In/Out times &amp; late excuse</span>
                                </span>
                            </button>
                            <button type="button" id="admin-btn-toggle-holiday" class="ws-action-menu-item ws-action-holiday" onclick="closeAdminActionsMenu(); handleToggleHoliday();" title="Mark this date as employee's rotational Day Off / Holiday">
                                <span class="ws-am-ico">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="m9 16 2 2 4-4"></path></svg>
                                </span>
                                <span class="ws-am-text">
                                    <span class="ws-am-label">Mark Day Off</span>
                                    <span class="ws-am-sub">Rotational rest day</span>
                                </span>
                            </button>
                            <button type="button" id="admin-unlock-btn" class="ws-action-menu-item ws-action-lock" onclick="closeAdminActionsMenu(); toggleSheetLock();">
                                <span class="ws-am-ico">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                </span>
                                <span class="ws-am-text">
                                    <span class="ws-am-label">Lock Sheet</span>
                                    <span class="ws-am-sub">Freeze employee edits</span>
                                </span>
                            </button>
                            <div class="ws-actions-divider"></div>
                            <button type="button" id="admin-btn-options" class="ws-action-menu-item ws-action-options" onclick="closeAdminActionsMenu(); openTrackingOptionsModal();" title="Customize Content Types & Tracking Departments">
                                <span class="ws-am-ico">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
                                </span>
                                <span class="ws-am-text">
                                    <span class="ws-am-label">Worksheet Options</span>
                                    <span class="ws-am-sub">Columns &amp; content types</span>
                                </span>
                            </button>
                        </div>

                        <!-- Below Selection: Dedicated Line for Designation, Department & Shift -->
                        <div id="admin-viewed-emp-meta-container" class="admin-inspector-meta-bar">
                            <span class="admin-inspector-meta-item">💼 <span><strong>Designation:</strong> <span id="admin-meta-designation" style="color: var(--text-main); font-weight: 600;">—</span></span></span>
                            <span class="meta-separator" style="color: var(--border-color);">|</span>
                            <span class="admin-inspector-meta-item">🏢 <span><strong>Department:</strong> <span id="admin-meta-dept" style="color: var(--text-main); font-weight: 600;">—</span></span></span>
                            <span class="meta-separator" style="color: var(--border-color);">|</span>
                            <span class="admin-inspector-meta-item">🕒 <span><strong>Shift:</strong> In: <strong id="admin-meta-in" style="color: #0284c7;">--:--</strong> • Out: <strong id="admin-meta-out" style="color: #ea580c;">--:--</strong></span> <span id="admin-meta-late-badge" style="display: none; margin-left: 6px;"></span></span>
                            <span class="meta-separator" style="display: none; color: var(--border-color);">|</span>
                            <span class="admin-inspector-meta-item" style="display: none; cursor: pointer;" onclick="openMistakesModal()" title="Click to view all mistakes for this employee">
                                <span>⚠️ <strong>Mistakes:</strong> <span id="admin-meta-mistakes-count" class="badge" style="background: rgba(245, 158, 11, 0.15); color: #d97706; padding: 2px 8px; border-radius: 10px; font-weight: 800;">0</span></span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- EMPLOYEE REGULAR HEADER -->
                <div class="employee-only">
                    <div class="card-header-flex">
                        <div class="card-title-group">
                            <h3 id="worksheet-title-heading">Hourly Work Log Sheet</h3>
                            <p id="worksheet-title-desc">Record your work batches, content types, departments, and links.</p>
                        </div>

                        <div class="controls-group">
                            <div style="display: flex; align-items: center; gap: 4px; flex-wrap: wrap;">
                                <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 12px;" onclick="goToPrevDay()" title="Previous Day">◀</button>
                                <input type="date" class="input-control worksheet-date-input" value="<?= $wsInitDate ?>" style="padding: 6px 10px;" onchange="changeWorksheetDate(this.value)">
                                <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 12px;" onclick="goToNextDay()" title="Next Day">▶</button>
                                <button type="button" class="btn btn-outline" style="padding: 6px 10px; font-size: 11.5px;" onclick="goToToday()" title="Jump to Today">Today</button>
                            </div>
                            <button type="button" id="btn-add-row" class="btn btn-outline" onclick="addNewRowBelow()">
                                ➕ Add Row
                            </button>
                            <button type="button" id="btn-add-break" class="btn btn-outline ws-btn-break" onclick="toggleBreakPresetMenu(this, event)" title="Log a prayer, lunch, tea, or downtime break (excluded from work output counts)">
                                + Break
                            </button>
                            <?php if (in_array($authUser['role'] ?? '', ['admin', 'super_admin', 'hod'])): ?>
                            <button type="button" class="btn btn-outline" style="padding: 6px 12px; font-size: 12px;" onclick="openTrackingOptionsModal()" title="Customize Content Types & Tracking Departments">
                                ⚙️ Options
                            </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-primary" onclick="saveCurrentWorksheet(true)">
                                💾 Save Sheet
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Offline Draft Recovery Notification Banner -->
                <div id="worksheet-draft-banner" style="display: none; margin-bottom: 14px; padding: 12px 16px; background: rgba(59, 130, 246, 0.12); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: var(--radius-md); align-items: center; justify-content: space-between; font-size: 13px; flex-wrap: wrap; gap: 10px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 18px;">💾</span>
                        <span><strong>Unsaved Offline Draft Found:</strong> We detected unsynced entries saved locally in your browser for this date (<span id="draft-banner-time">recent</span>).</span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn btn-primary" style="padding: 4px 12px; font-size: 12px; font-weight: 700;" onclick="restoreLocalDraft()">
                            ⚡ Restore My Entries
                        </button>
                        <button type="button" class="btn btn-outline" style="padding: 4px 10px; font-size: 12px;" onclick="discardLocalDraft()">
                            Dismiss
                        </button>
                    </div>
                </div>

                <!-- Dedicated Holiday & Approved Leave Rest Day View -->
                <div id="worksheet-holiday-card" style="display: none; padding: 28px 20px; text-align: center; background: radial-gradient(circle at 50% 0%, rgba(139, 92, 246, 0.08), transparent 70%), var(--bg-card-elevated); border: 1.5px dashed rgba(139, 92, 246, 0.35); border-radius: var(--radius-xl); margin: 16px 0 22px;">
                    <div style="width: 58px; height: 58px; margin: 0 auto 12px; background: rgba(139, 92, 246, 0.12); border: 2px solid rgba(139, 92, 246, 0.25); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 26px;">
                        <span id="holiday-card-icon">🏖️</span>
                    </div>
                    <div id="holiday-card-badge" style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 14px; border-radius: 20px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; background: rgba(139, 92, 246, 0.15); color: #8b5cf6; margin-bottom: 8px;">
                        🏖️ Day Off
                    </div>
                    <h2 id="holiday-card-title" style="font-size: 20px; font-weight: 800; color: var(--text-main); margin-bottom: 6px;">
                        Day Off
                    </h2>
                    <p id="holiday-card-subtitle" style="font-size: 13.5px; color: var(--text-muted); max-width: 500px; margin: 0 auto 16px; line-height: 1.5;">
                        Scheduled rest day. No worksheet required today.
                    </p>

                    <!-- Simple Date & Off Tag -->
                    <div style="display: inline-flex; align-items: center; gap: 10px; background: var(--bg-card); border: 1px solid var(--border-color); padding: 6px 16px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-bottom: 18px; box-shadow: var(--shadow-sm); flex-wrap: wrap; justify-content: center;">
                        <span id="holiday-card-date-label">Today</span>
                        <span style="color: var(--border-color);">•</span>
                        <span id="holiday-card-detail-label" style="color: #8b5cf6; font-weight: 700;">Weekly Off</span>
                    </div>

                    <!-- Action Controls -->
                    <div style="display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-outline" style="border-color: #8b5cf6; color: #8b5cf6; font-weight: 700; padding: 7px 18px; font-size: 12.5px;" onclick="handleToggleHoliday('working')">
                            ↩️ Switch to Work Day
                        </button>
                        <button type="button" class="btn btn-primary" style="padding: 7px 18px; font-weight: 700; font-size: 12.5px;" onclick="handleShowOvertimeTable()">
                            📝 Log Work Anyway
                        </button>
                    </div>
                </div>

                <!-- Regular Worksheet Content Wrapper (Table, Add Row, Summary) -->
                <div id="worksheet-content-wrapper">
                    <!-- Worksheet Table -->
                    <div class="table-responsive">
                        <table class="interactive-table">
                            <thead id="worksheet-table-head">
                                <tr>
                                    <th class="col-time-slot" style="width: 18%; min-width: 160px;">Time Slot</th>
                                    <th class="col-content-type" style="width: 15%; min-width: 150px;">Content Type</th>
                                    <th class="col-department" style="width: 15%; min-width: 150px;">Department</th>
                                    <th class="col-link" style="width: 20%; min-width: 170px;">Link / Upload</th>
                                    <th class="col-description" style="width: 28%; min-width: 210px;">Work Description / Title</th>
                                    <th class="col-action" style="width: 4%; min-width: 45px; text-align: center;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="worksheet-table-body">
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar"></div></td></tr>
                                <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 82%;"></div></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Action Bar Below Last Row: Prominent + Add Row, + Add Break & Auto-Save status -->
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 10px; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <button type="button" id="btn-add-row-bottom" class="btn btn-outline" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 700; font-size: 13px; border-style: dashed; border-width: 1.5px; padding: 8px 20px; border-color: var(--primary); color: var(--primary); background: rgba(59, 130, 246, 0.05); border-radius: var(--radius-md); cursor: pointer; transition: all 0.2s ease;" onclick="addNewRowBelow()" title="Add a new work row at the bottom">
                                ➕ Add Row
                            </button>
                            <button type="button" id="btn-add-break-bottom" class="btn btn-outline ws-btn-break-bottom" onclick="toggleBreakPresetMenu(this, event)" title="Add a break or downtime strip (Jumma, Lunch, Tea, Power/Net, or custom note)">
                                + Add Break <span style="font-size: 10px; opacity: 0.8;">▾</span>
                            </button>
                        </div>

                        <div id="worksheet-save-indicator" style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--text-muted); background: var(--bg-card-elevated); padding: 6px 14px; border-radius: 20px; border: 1px solid var(--border-color);">
                            <span id="save-indicator-icon" style="font-size: 14px;">☁️</span>
                            <span id="save-indicator-text">Auto-save ready</span>
                        </div>
                    </div>

                    <!-- Floating Quick Break Preset Menu (Positioned cleanly on click) -->
                    <div id="ws-break-preset-menu" class="ws-break-menu" style="display: none;" role="menu">
                        <button type="button" class="ws-break-menu-item" onclick="addNewBreakRow('Jumma Prayer', false)">
                            <span>Jumma Prayer</span>
                        </button>
                        <button type="button" class="ws-break-menu-item" onclick="addNewBreakRow('Lunch Break', false)">
                            <span>Lunch Break</span>
                        </button>
                        <button type="button" class="ws-break-menu-item" onclick="addNewBreakRow('Jumma Prayer + Lunch Break', false)">
                            <span>Jumma + Lunch Break</span>
                        </button>
                        <button type="button" class="ws-break-menu-item" onclick="addNewBreakRow('Tea / Prayer Break', false)">
                            <span>Tea / Prayer Break</span>
                        </button>
                        <button type="button" class="ws-break-menu-item" onclick="addNewBreakRow('Power / Internet Issue', false)">
                            <span>Power / Internet Issue</span>
                        </button>
                        <div class="ws-break-menu-divider"></div>
                        <button type="button" class="ws-break-menu-item ws-break-menu-custom" onclick="addNewBreakRow('', true)">
                            <span>Custom Break / Note...</span>
                        </button>
                    </div>

                    <!-- Summary & Remarks Grid -->
                    <div class="form-split-grid">
                        <div class="form-group">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                                <label class="form-label" style="margin-bottom: 0;">Work Summary</label>
                                <button type="button" class="btn btn-sm btn-outline" style="font-size: 11.5px; font-weight: 600; padding: 3px 10px; border-radius: 6px; display: inline-flex; align-items: center; gap: 4px; border-color: var(--primary); color: var(--primary);" onclick="autoCalculateWorkSummary()" title="Auto-calculate counts from logged work entries">
                                    ⚡ Auto-Calculate Summary
                                </button>
                            </div>
                            <textarea id="worksheet-work-summary" class="form-textarea" placeholder="Overall summary of the day's completed tasks..."></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Remarks</label>
                            <textarea id="worksheet-remarks" class="form-textarea" placeholder="Any special remarks or blockers..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </section>
