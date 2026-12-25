<?php
/**
 * Professional HR & People Operations Command Center
 * Executive views for HR Dashboard, Leave Requests, Advance/Loans, Notices, and Monthly Payroll
 */
$activeHrTab = $currentPage ?? 'hr';
?>

<?php if ($activeHrTab === 'hr'): ?>
<!-- ================= 1. HR EXECUTIVE DASHBOARD (VISUAL-FIRST) ================= -->
<section id="tab-hr" class="tab-section active hr-initial-loading">
    <style>
        .hr-exec-panel {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 4px 12px rgba(15, 23, 42, 0.02);
        }
        .hr-sec-icon {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .hr-sec-icon svg {
            width: 15px;
            height: 15px;
            stroke-width: 2.1;
            fill: none;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .hr-kpi-card {
            position: relative;
            padding: 13px 14px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            cursor: pointer;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            user-select: none;
            overflow: hidden;
        }
        .hr-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }
        .hr-kpi-card.kpi-slate  { background: linear-gradient(145deg, rgba(100, 116, 139, 0.07) 0%, rgba(100, 116, 139, 0.02) 100%); border-color: rgba(100, 116, 139, 0.22); }
        .hr-kpi-card.kpi-green  { background: linear-gradient(145deg, rgba(16, 185, 129, 0.09) 0%, rgba(16, 185, 129, 0.02) 100%); border-color: rgba(16, 185, 129, 0.25); }
        .hr-kpi-card.kpi-rose   { background: linear-gradient(145deg, rgba(239, 68, 68, 0.08) 0%, rgba(239, 68, 68, 0.02) 100%); border-color: rgba(239, 68, 68, 0.24); }
        .hr-kpi-card.kpi-blue   { background: linear-gradient(145deg, rgba(59, 130, 246, 0.08) 0%, rgba(59, 130, 246, 0.02) 100%); border-color: rgba(59, 130, 246, 0.24); }
        .hr-kpi-card.kpi-amber  { background: linear-gradient(145deg, rgba(245, 158, 11, 0.09) 0%, rgba(245, 158, 11, 0.02) 100%); border-color: rgba(245, 158, 11, 0.26); }
        .hr-kpi-card.kpi-violet { background: linear-gradient(145deg, rgba(139, 92, 246, 0.08) 0%, rgba(139, 92, 246, 0.02) 100%); border-color: rgba(139, 92, 246, 0.24); }
        .hr-kpi-card.kpi-slate:hover  { border-color: #64748b; }
        .hr-kpi-card.kpi-green:hover  { border-color: #10b981; }
        .hr-kpi-card.kpi-rose:hover   { border-color: #ef4444; }
        .hr-kpi-card.kpi-blue:hover   { border-color: #3b82f6; }
        .hr-kpi-card.kpi-amber:hover  { border-color: #f59e0b; }
        .hr-kpi-card.kpi-violet:hover { border-color: #8b5cf6; }

        .hr-kpi-icon {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .hr-kpi-icon svg {
            width: 15px;
            height: 15px;
            stroke-width: 2.1;
            fill: none;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .hr-kpi-val {
            font-size: 24px;
            font-weight: 800;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
            letter-spacing: -0.4px;
        }
        .hr-pill-tabs {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            background: var(--bg-card-elevated);
            padding: 3px;
            border-radius: 9px;
            border: 1px solid var(--border-color);
            flex-wrap: wrap;
        }
        .hr-inbox-tab {
            border: none;
            background: transparent;
            color: var(--text-muted);
            font-size: 11.5px;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 7px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
        }
        .hr-inbox-tab:hover {
            color: var(--text-main);
            background: rgba(148, 163, 184, 0.12);
        }
        .hr-inbox-tab.active {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(0, 179, 0, 0.22);
        }
        .hr-inbox-tab .tab-count {
            font-size: 10px;
            font-weight: 800;
            padding: 1px 6px;
            border-radius: 10px;
            background: rgba(148, 163, 184, 0.18);
            color: inherit;
            font-variant-numeric: tabular-nums;
        }
        .hr-inbox-tab.active .tab-count {
            background: rgba(255, 255, 255, 0.26);
            color: #ffffff;
        }
        .hr-inbox-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 11px 12px;
            gap: 12px;
            flex-wrap: wrap;
            border-bottom: 1px solid var(--border-color);
            border-radius: 8px;
            transition: background 0.14s ease;
        }
        .hr-inbox-row:last-child {
            border-bottom: none;
        }
        .hr-inbox-row:hover {
            background: rgba(148, 163, 184, 0.07);
        }
        .hr-btn-approve {
            padding: 5px 11px;
            font-size: 11px;
            font-weight: 700;
            border-radius: 7px;
            border: 1px solid rgba(16, 185, 129, 0.35);
            background: #10b981;
            color: #ffffff;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
            transition: all 0.15s ease;
        }
        .hr-btn-approve:hover {
            background: #059669;
            box-shadow: 0 3px 8px rgba(16, 185, 129, 0.28);
        }
        .hr-btn-reject {
            padding: 5px 10px;
            font-size: 11px;
            font-weight: 700;
            border-radius: 7px;
            border: 1px solid rgba(239, 68, 68, 0.32);
            background: rgba(239, 68, 68, 0.07);
            color: #dc2626;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
            transition: all 0.15s ease;
        }
        .hr-btn-reject:hover {
            background: #ef4444;
            color: #ffffff;
            border-color: #ef4444;
            box-shadow: 0 3px 8px rgba(239, 68, 68, 0.25);
        }
        .hr-dept-row {
            padding: 7px 9px;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.14s ease;
        }
        .hr-dept-row:hover {
            background: rgba(148, 163, 184, 0.09);
        }
        .hr-donut-legend-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 6px 9px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--text-main);
            transition: background 0.14s ease;
            font-size: 12px;
            font-variant-numeric: tabular-nums;
        }
        .hr-donut-legend-row:hover {
            background: rgba(148, 163, 184, 0.09);
        }
        .hr-mini-tile {
            padding: 10px 12px;
            border-radius: 10px;
            text-decoration: none;
            display: block;
            transition: transform 0.14s ease, border-color 0.14s ease;
        }
        .hr-mini-tile:hover {
            transform: translateY(-1px);
        }
        .hr-leave-pill-stat {
            flex: 1;
            padding: 7px 8px;
            border-radius: 9px;
            text-align: center;
            font-variant-numeric: tabular-nums;
        }
        .hr-chart-tooltip {
            position: absolute;
            pointer-events: none;
            background: #0f172a;
            color: #f8fafc;
            padding: 8px 11px;
            border-radius: 9px;
            font-size: 11px;
            line-height: 1.45;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
            z-index: 30;
            opacity: 0;
            transform: translate(-50%, -100%);
            transition: opacity 0.12s ease;
            white-space: nowrap;
        }
        .hr-svg-bar-group {
            cursor: pointer;
        }
        .hr-svg-bar-group:hover .hr-svg-bar-bg {
            fill: rgba(148, 163, 184, 0.1);
        }
        @media (max-width: 1120px) {
            .hr-analytics-grid,
            .hr-ops-grid,
            .hr-footer-grid {
                grid-template-columns: 1fr !important;
            }
        }
        /* Approvals Inbox Clean Structure & Mobile Card Layout */
        .hr-inbox-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }
        .hr-inbox-head-left {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
            min-width: 0;
        }
        .hr-inbox-title-wrap {
            display: inline-flex;
            align-items: center;
            gap: 9px;
        }
        .hr-inbox-view-all {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--primary);
            text-decoration: none;
            white-space: nowrap;
        }
        .hr-inbox-view-all:hover {
            text-decoration: underline;
        }
        .hr-inbox-person {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 175px;
            max-width: 215px;
        }
        .hr-inbox-details {
            flex: 1;
            min-width: 155px;
        }
        .hr-inbox-actions {
            display: inline-flex;
            gap: 6px;
            align-items: center;
            flex-wrap: nowrap;
            flex-shrink: 0;
        }
        .hr-btn-approve {
            border-color: var(--primary);
            background: var(--primary);
        }
        .hr-btn-approve:hover {
            background: var(--primary-hover);
            border-color: var(--primary-hover);
            box-shadow: 0 3px 8px var(--primary-glow);
        }
        @media (max-width: 768px) {
            .hr-inbox-panel {
                padding: 13px 12px !important;
            }
            .hr-inbox-header {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                align-items: center;
                gap: 9px 8px;
                padding-bottom: 10px;
                margin-bottom: 10px;
            }
            .hr-inbox-head-left {
                display: contents;
            }
            .hr-inbox-title-wrap {
                grid-column: 1;
                grid-row: 1;
                min-width: 0;
            }
            .hr-inbox-view-all {
                grid-column: 2;
                grid-row: 1;
                font-size: 12px;
            }
            .hr-inbox-header .hr-pill-tabs {
                grid-column: 1 / -1;
                grid-row: 2;
                width: 100%;
                display: flex;
                flex-wrap: nowrap;
                overflow-x: auto;
                overflow-y: hidden;
                -webkit-overflow-scrolling: touch;
                touch-action: pan-x;
                scrollbar-width: none;
                gap: 3px;
                padding: 3px;
                box-sizing: border-box;
            }
            .hr-inbox-header .hr-pill-tabs::-webkit-scrollbar {
                display: none;
            }
            .hr-inbox-header .hr-inbox-tab {
                flex: 1 0 auto;
                justify-content: center;
                padding: 6px 9px;
                font-size: 11.5px;
                white-space: nowrap;
            }
            .hr-inbox-pane {
                gap: 9px !important;
                max-height: 430px !important;
                padding-right: 0 !important;
            }
            .hr-inbox-row {
                flex-direction: column;
                align-items: stretch;
                gap: 9px;
                padding: 11px 12px;
                border: 1px solid var(--border-color) !important;
                border-radius: 12px;
                background: var(--bg-card);
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            }
            .hr-inbox-row:last-child {
                border-bottom: 1px solid var(--border-color) !important;
            }
            .hr-inbox-person {
                min-width: 0;
                max-width: 100%;
                width: 100%;
            }
            .hr-inbox-details {
                min-width: 0;
                width: 100%;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: 9px;
                padding: 8px 10px;
                box-sizing: border-box;
            }
            .hr-inbox-meta-sep {
                display: none;
            }
            .hr-inbox-actions {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: 8px;
                width: 100%;
            }
            .hr-inbox-actions .hr-btn-approve,
            .hr-inbox-actions .hr-btn-reject {
                width: 100%;
                height: 35px;
                justify-content: center;
                font-size: 12px;
                border-radius: 8px;
            }
            .hr-inbox-status-only {
                display: block;
                width: 100%;
                text-align: center;
                padding: 6px 10px;
                background: var(--bg-card-elevated);
                border-radius: 8px;
            }
        }
        /* HR Dashboard Initial Shimmer Skeleton (zero fake-zero flash) */
        #tab-hr.hr-initial-loading .hr-kpi-val,
        #tab-hr.hr-initial-loading #hr-dash-present-pct,
        #tab-hr.hr-initial-loading #hr-chart-7d-avg-pill {
            color: transparent !important;
            background: linear-gradient(90deg, rgba(148, 163, 184, 0.16) 25%, rgba(148, 163, 184, 0.32) 50%, rgba(148, 163, 184, 0.16) 75%) !important;
            background-size: 200% 100% !important;
            border-color: transparent !important;
            border-radius: 6px;
            min-width: 38px;
            display: inline-block;
            animation: wsShimmerPulse 1.4s ease-in-out infinite;
            user-select: none;
        }
    </style>

    <div class="worksheet-container">

        <!-- Executive Command Header & Soft-Tinted Clickable KPI Strip -->
        <div class="worksheet-card hr-exec-panel" style="margin-bottom: 16px; padding: 16px 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span class="hr-sec-icon" style="width: 34px; height: 34px; border-radius: 10px; background: rgba(16, 185, 129, 0.12); color: #059669;">
                        <svg viewBox="0 0 24 24" style="width: 18px; height: 18px;"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M2 13h20"/></svg>
                    </span>
                    <h2 style="font-size: 18.5px; font-weight: 800; color: var(--text-main); margin: 0; letter-spacing: -0.3px;">
                        HR Command Center
                    </h2>
                    <span style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700; color: #059669; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.22); padding: 3px 10px; border-radius: 20px;">
                        <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        <?= date('D, M j, Y') ?>
                    </span>
                </div>

                <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-primary" onclick="openAddClaimModal()" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700; padding: 6px 13px; font-size: 11.5px; border-radius: 8px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Claim
                    </button>
                    <button type="button" class="btn btn-outline" onclick="openCreateNoticeModal()" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700; padding: 6px 12px; font-size: 11.5px; border-radius: 8px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                        Notice
                    </button>
                    <button type="button" class="btn btn-outline" onclick="openIssueFineModal()" style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700; padding: 6px 12px; font-size: 11.5px; border-radius: 8px; color: #dc2626; border-color: rgba(239, 68, 68, 0.3); background: rgba(239, 68, 68, 0.05);">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        Fine
                    </button>
                    <button type="button" class="btn btn-outline" onclick="refreshHrData()" style="padding: 6px 9px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;" title="Refresh Dashboard">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                    </button>
                </div>
            </div>

            <!-- 6 Soft-Tinted Clickable KPI Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 11px; margin-top: 15px;">
                <a href="employees.php" class="hr-kpi-card kpi-slate" title="Open Staff Directory">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.45px;">Total Staff</span>
                        <span class="hr-kpi-icon" style="background: rgba(100, 116, 139, 0.14); color: #475569;">
                            <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    </div>
                    <div class="hr-kpi-val" style="color: var(--text-main); margin-top: 8px;" id="hr-dash-total-staff">0</div>
                </a>

                <a href="attendance.php" class="hr-kpi-card kpi-green" title="Open Live Shift Roster">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #059669; text-transform: uppercase; letter-spacing: 0.45px;">Present Today</span>
                        <span class="hr-kpi-icon" style="background: rgba(16, 185, 129, 0.16); color: #059669;">
                            <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </span>
                    </div>
                    <div style="display: flex; align-items: baseline; gap: 7px; margin-top: 8px;">
                        <span class="hr-kpi-val" style="color: #059669;" id="hr-dash-today-present">0</span>
                        <span id="hr-dash-present-pct" style="font-size: 11px; font-weight: 800; color: #059669; background: rgba(16, 185, 129, 0.16); padding: 1px 7px; border-radius: 10px;">0%</span>
                    </div>
                </a>

                <a href="attendance.php?filter=late" class="hr-kpi-card kpi-rose" title="View Late Arrivals Today">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #dc2626; text-transform: uppercase; letter-spacing: 0.45px;">Late Today</span>
                        <span class="hr-kpi-icon" style="background: rgba(239, 68, 68, 0.15); color: #dc2626;">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </span>
                    </div>
                    <div class="hr-kpi-val" style="color: #dc2626; margin-top: 8px;" id="hr-dash-today-late">0</div>
                </a>

                <a href="leaves.php" class="hr-kpi-card kpi-blue" title="View Approved Leaves">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #2563eb; text-transform: uppercase; letter-spacing: 0.45px;">On Leave</span>
                        <span class="hr-kpi-icon" style="background: rgba(59, 130, 246, 0.15); color: #2563eb;">
                            <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        </span>
                    </div>
                    <div class="hr-kpi-val" style="color: #2563eb; margin-top: 8px;" id="hr-dash-today-on-leave">0</div>
                </a>

                <a href="leaves.php" class="hr-kpi-card kpi-amber" title="Review Pending Leaves">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.45px;">Pending Leaves</span>
                        <span class="hr-kpi-icon" style="background: rgba(245, 158, 11, 0.17); color: #b45309;">
                            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        </span>
                    </div>
                    <div class="hr-kpi-val" style="color: #d97706; margin-top: 8px;" id="hr-dash-pending-leaves">0</div>
                </a>

                <a href="loans.php" class="hr-kpi-card kpi-violet" title="Review Pending Loans">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #7c3aed; text-transform: uppercase; letter-spacing: 0.45px;">Pending Loans</span>
                        <span class="hr-kpi-icon" style="background: rgba(139, 92, 246, 0.16); color: #7c3aed;">
                            <svg viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                        </span>
                    </div>
                    <div class="hr-kpi-val" style="color: #7c3aed; margin-top: 8px;" id="hr-dash-pending-loans">0</div>
                </a>
            </div>
        </div>

        <!-- ROW 1: HERO VISUAL ANALYTICS (7-Day Attendance Graph + Workforce Donut) -->
        <div class="hr-analytics-grid" style="display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(305px, 1fr); gap: 16px; margin-bottom: 16px; align-items: stretch;">

            <!-- Chart 1: 7-Day Attendance & Punctuality Trend -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 9px;">
                        <span class="hr-sec-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                            <svg viewBox="0 0 24 24"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                        </span>
                        <h3 style="font-size: 14.5px; font-weight: 800; color: var(--text-main); margin: 0;">7-Day Attendance Trend</h3>
                        <span id="hr-chart-7d-avg-pill" style="font-size: 10.5px; font-weight: 700; color: #059669; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.2); padding: 2px 8px; border-radius: 10px;">7d Avg: 0%</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 12px; font-size: 11px; font-weight: 600; color: var(--text-muted);">
                        <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #10b981; display: inline-block;"></span> On-Time</span>
                        <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #f43f5e; display: inline-block;"></span> Late</span>
                        <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 8px; height: 8px; border-radius: 50%; background: #3b82f6; display: inline-block;"></span> Leave</span>
                    </div>
                </div>

                <div style="position: relative; width: 100%; min-height: 205px;" id="hr-chart-7d-wrapper">
                    <div id="hr-chart-7d-trend" style="width: 100%; height: 205px;">
                        <div style="height: 100%; display: flex; align-items: flex-end; gap: 14px; padding: 18px 12px 10px;">
                            <div class="ws-skel-bar" style="height: 55%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 78%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 66%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 85%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 72%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 48%; flex: 1; border-radius: 8px;"></div>
                            <div class="ws-skel-bar" style="height: 80%; flex: 1; border-radius: 8px;"></div>
                        </div>
                    </div>
                    <div id="hr-chart-7d-tooltip" class="hr-chart-tooltip"></div>
                </div>
            </div>

            <!-- Chart 2: Today's Workforce Pulse Donut -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 9px;">
                        <span class="hr-sec-icon" style="background: rgba(59, 130, 246, 0.12); color: #2563eb;">
                            <svg viewBox="0 0 24 24"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>
                        </span>
                        <h3 style="font-size: 14.5px; font-weight: 800; color: var(--text-main); margin: 0;">Today's Workforce Pulse</h3>
                    </div>
                    <a href="attendance.php" style="font-size: 11px; font-weight: 700; color: var(--primary); text-decoration: none;">Live Roster →</a>
                </div>

                <div id="hr-chart-workforce-donut" style="display: flex; align-items: center; gap: 16px; flex: 1;">
                    <div class="ws-skel-bar" style="width: 132px; height: 132px; border-radius: 50%; flex-shrink: 0;"></div>
                    <div style="flex: 1; display: flex; flex-direction: column; gap: 10px;">
                        <div class="ws-skel-bar" style="height: 14px; width: 90%;"></div>
                        <div class="ws-skel-bar" style="height: 14px; width: 78%;"></div>
                        <div class="ws-skel-bar" style="height: 14px; width: 84%;"></div>
                        <div class="ws-skel-bar" style="height: 14px; width: 70%;"></div>
                    </div>
                </div>
            </div>

        </div>

        <!-- ROW 2: OPERATIONS (Approvals Inbox + Department Attendance Bar Chart) -->
        <div class="hr-ops-grid" style="display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(310px, 1fr); gap: 16px; margin-bottom: 16px; align-items: start;">

            <!-- Unified Approvals Inbox -->
            <div class="worksheet-card hr-exec-panel hr-inbox-panel" style="padding: 16px 18px;">
                <div class="hr-inbox-header">
                    <div class="hr-inbox-head-left">
                        <div class="hr-inbox-title-wrap">
                            <span class="hr-sec-icon" style="background: rgba(245, 158, 11, 0.14); color: #d97706;">
                                <svg viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                            </span>
                            <h3 style="font-size: 14.5px; font-weight: 800; color: var(--text-main); margin: 0;">Approvals Inbox</h3>
                        </div>
                        <div class="hr-pill-tabs">
                            <button type="button" id="hr-inbox-tab-leaves" class="hr-inbox-tab active" onclick="switchHrInboxTab('leaves')">
                                <span>Leaves</span>
                                <span id="hr-inbox-badge-leaves" class="tab-count">0</span>
                            </button>
                            <button type="button" id="hr-inbox-tab-loans" class="hr-inbox-tab" onclick="switchHrInboxTab('loans')">
                                <span>Loans</span>
                                <span id="hr-inbox-badge-loans" class="tab-count">0</span>
                            </button>
                            <button type="button" id="hr-inbox-tab-claims" class="hr-inbox-tab" onclick="switchHrInboxTab('claims')">
                                <span>Claims</span>
                                <span id="hr-inbox-badge-claims" class="tab-count">0</span>
                            </button>
                            <button type="button" id="hr-inbox-tab-punches" class="hr-inbox-tab" onclick="switchHrInboxTab('punches')">
                                <span>Punches</span>
                                <span id="hr-inbox-badge-punches" class="tab-count">0</span>
                            </button>
                        </div>
                    </div>
                    <a id="hr-inbox-view-all-link" href="leaves.php" class="hr-inbox-view-all">
                        View All →
                    </a>
                </div>

                <!-- Pane 1: Pending Leaves -->
                <div id="hr-dash-pending-list" class="hr-inbox-pane" style="display: flex; flex-direction: column; gap: 2px; max-height: 295px; overflow-y: auto; padding-right: 2px;">
                    <div style="text-align: center; padding: 24px; color: var(--text-muted); font-size: 12px;">Loading pending requests...</div>
                </div>

                <!-- Pane 2: Pending Advances & Loans -->
                <div id="hr-dash-pending-loans-list" class="hr-inbox-pane" style="display: none; flex-direction: column; gap: 2px; max-height: 295px; overflow-y: auto; padding-right: 2px;">
                    <div style="text-align: center; padding: 24px; color: var(--text-muted); font-size: 12px;">Loading loan requests...</div>
                </div>

                <!-- Pane 3: Pending Fuel & Food Claims -->
                <div id="hr-dash-pending-claims-list" class="hr-inbox-pane" style="display: none; flex-direction: column; gap: 2px; max-height: 295px; overflow-y: auto; padding-right: 2px;">
                    <div style="text-align: center; padding: 24px; color: var(--text-muted); font-size: 12px;">Loading pending claims...</div>
                </div>

                <!-- Pane 4: Pending Missed Punch Corrections -->
                <div id="hr-dash-pending-punches-list" class="hr-inbox-pane" style="display: none; flex-direction: column; gap: 2px; max-height: 295px; overflow-y: auto; padding-right: 2px;">
                    <div style="text-align: center; padding: 24px; color: var(--text-muted); font-size: 12px;">Loading punch correction requests...</div>
                </div>
            </div>

            <!-- Department Attendance Horizontal Bar Chart -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                    <div style="display: flex; align-items: center; gap: 9px;">
                        <span class="hr-sec-icon" style="background: rgba(99, 102, 241, 0.12); color: #4f46e5;">
                            <svg viewBox="0 0 24 24"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/><path d="M9 18v.01"/></svg>
                        </span>
                        <h3 style="font-size: 14.5px; font-weight: 800; color: var(--text-main); margin: 0;">Department Attendance</h3>
                    </div>
                    <div class="hr-pill-tabs" style="padding: 2px;">
                        <button type="button" id="hr-dept-mode-active" class="hr-inbox-tab active" style="padding: 3px 8px; font-size: 10.5px;" onclick="setHrDeptChartMode('active')">Active</button>
                        <button type="button" id="hr-dept-mode-all" class="hr-inbox-tab" style="padding: 3px 8px; font-size: 10.5px;" onclick="setHrDeptChartMode('all')">All</button>
                    </div>
                </div>

                <div id="hr-dash-dept-attendance-list" style="display: flex; flex-direction: column; gap: 4px; max-height: 295px; overflow-y: auto; padding-right: 4px;">
                    <!-- Populated dynamically -->
                </div>
            </div>

        </div>

        <!-- ROW 3: COMPACT 3-CARD EXECUTIVE INSIGHTS FOOTER -->
        <div class="hr-footer-grid" style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: stretch;">

            <!-- Card 1: Leave Utilization Bar + Today's On-Leave Chips -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px; display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span class="hr-sec-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M9 16l2 2 4-4"/></svg>
                            </span>
                            <h3 style="font-size: 14px; font-weight: 800; color: var(--text-main); margin: 0;">Leave Analytics</h3>
                        </div>
                        <span id="hr-dash-leave-month-label" style="font-size: 10.5px; font-weight: 700; color: #059669; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.2); padding: 2px 8px; border-radius: 10px;"><?= date('F Y') ?></span>
                    </div>

                    <!-- Segmented Visual Bar -->
                    <div id="hr-leave-segmented-bar" style="width: 100%; height: 8px; border-radius: 6px; background: var(--bg-card-elevated); overflow: hidden; display: flex; margin-bottom: 12px;"></div>

                    <!-- Soft-Tinted Leave Micro-Tiles -->
                    <div style="display: flex; gap: 7px; margin-bottom: 12px;">
                        <div class="hr-leave-pill-stat" style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.2);">
                            <div style="font-size: 14px; font-weight: 800; color: #059669;" id="hr-dash-company-casual">0</div>
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); margin-top: 1px;">Casual</div>
                        </div>
                        <div class="hr-leave-pill-stat" style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.22);">
                            <div style="font-size: 14px; font-weight: 800; color: #d97706;" id="hr-dash-company-sick">0</div>
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); margin-top: 1px;">Sick</div>
                        </div>
                        <div class="hr-leave-pill-stat" style="background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.2);">
                            <div style="font-size: 14px; font-weight: 800; color: #2563eb;" id="hr-dash-company-annual">0</div>
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); margin-top: 1px;">Annual</div>
                        </div>
                        <div class="hr-leave-pill-stat" style="background: rgba(100, 116, 139, 0.08); border: 1px solid rgba(100, 116, 139, 0.2);">
                            <div style="font-size: 14px; font-weight: 800; color: var(--text-main);" id="hr-dash-company-total-days">0d</div>
                            <div style="font-size: 10px; font-weight: 700; color: var(--text-muted); margin-top: 1px;">Total</div>
                        </div>
                    </div>
                </div>

                <div style="padding-top: 10px; border-top: 1px dashed var(--border-color);">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <span style="font-size: 10px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">On Leave Today</span>
                        <span id="hr-dash-onleave-badge" style="font-size: 10.5px; font-weight: 700; color: #059669;">0 today</span>
                    </div>
                    <div id="hr-dash-onleave-list" style="display: flex; flex-wrap: wrap; gap: 6px;"></div>
                </div>
            </div>

            <!-- Card 2: Financial Pulse (Active Loans vs Monthly Fines) -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px; display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span class="hr-sec-icon" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed;">
                                <svg viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                            </span>
                            <h3 style="font-size: 14px; font-weight: 800; color: var(--text-main); margin: 0;">Loans &amp; Fines Pulse</h3>
                        </div>
                        <a href="payroll.php" style="font-size: 11px; font-weight: 700; color: var(--primary); text-decoration: none;">Payroll →</a>
                    </div>

                    <!-- Visual Proportion Split Bar -->
                    <div id="hr-finance-split-bar" style="width: 100%; height: 8px; border-radius: 6px; background: var(--bg-card-elevated); overflow: hidden; display: flex; margin-bottom: 12px;"></div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 9px;">
                        <a href="loans.php" class="hr-mini-tile" style="background: linear-gradient(145deg, rgba(139, 92, 246, 0.09) 0%, rgba(139, 92, 246, 0.02) 100%); border: 1px solid rgba(139, 92, 246, 0.24);">
                            <div style="font-size: 10px; font-weight: 800; color: #7c3aed; text-transform: uppercase; letter-spacing: 0.4px;">Active Loans</div>
                            <div id="hr-dash-active-loans-bal" style="font-size: 16px; font-weight: 800; color: var(--text-main); margin-top: 5px; font-variant-numeric: tabular-nums;">PKR 0</div>
                            <div id="hr-dash-active-loans-cnt" style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;">0 active plans</div>
                        </a>
                        <a href="fines.php" class="hr-mini-tile" style="background: linear-gradient(145deg, rgba(239, 68, 68, 0.08) 0%, rgba(239, 68, 68, 0.02) 100%); border: 1px solid rgba(239, 68, 68, 0.24);">
                            <div style="font-size: 10px; font-weight: 800; color: #dc2626; text-transform: uppercase; letter-spacing: 0.4px;">Month Fines</div>
                            <div id="hr-dash-month-fines-amt" style="font-size: 16px; font-weight: 800; color: var(--text-main); margin-top: 5px; font-variant-numeric: tabular-nums;">PKR 0</div>
                            <div id="hr-dash-month-fines-cnt" style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;">0 penalties</div>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Card 3: Notice Board & Alerts -->
            <div class="worksheet-card hr-exec-panel" style="padding: 16px 18px; display: flex; flex-direction: column;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="hr-sec-icon" style="background: rgba(239, 68, 68, 0.11); color: #dc2626;">
                            <svg viewBox="0 0 24 24"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                        </span>
                        <h3 style="font-size: 14px; font-weight: 800; color: var(--text-main); margin: 0;">Notice Board</h3>
                    </div>
                    <button type="button" class="btn btn-outline admin-only" style="font-size: 10.5px; padding: 3px 9px; font-weight: 700; border-radius: 7px;" onclick="openCreateNoticeModal()">+ Post</button>
                </div>

                <div id="hr-dash-notices-list" style="display: flex; flex-direction: column; gap: 7px; max-height: 155px; overflow-y: auto; flex: 1;">
                    <div style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 14px;">Loading...</div>
                </div>
            </div>

        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'leaves'): ?>
<!-- ================= 2. DEDICATED LEAVE MANAGEMENT CENTER ================= -->
<section id="tab-hr-leaves" class="tab-section active">
    <div class="worksheet-container">
        
        <div class="worksheet-card" style="margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 800; color: var(--text-main); margin-bottom: 2px;">
                        🏖️ Leave Applications & Approval Center
                    </h2>
                    <p style="color: var(--text-muted); font-size: 12.5px; margin: 0;">
                        Review, approve, reject, or submit employee leave requests.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 10px;">
                    <button type="button" class="btn btn-primary" onclick="openApplyLeaveModal()" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                        + Apply for Leave
                    </button>
                    <button type="button" class="btn btn-outline" onclick="loadHrLeaves()" title="Reload table">
                        🔄 Refresh
                    </button>
                </div>
            </div>
        </div>

        <div class="worksheet-card">
            <!-- Modern Responsive Filter Toolbar -->
            <div class="modern-filter-toolbar">
                <!-- Row 1: Search, Date Range & Actions -->
                <div class="filter-row-primary">
                    <div class="filter-search-wrap">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="hr-leave-search" placeholder="Search employee, reason, notes..." oninput="applyLeavesClientFilters()">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">📅 Dates:</span>
                        <input type="date" id="hr-leave-date-from" title="From Date" onchange="loadHrLeaves()" oninput="applyLeavesClientFilters()">
                        <span class="date-sep">to</span>
                        <input type="date" id="hr-leave-date-to" title="To Date" onchange="loadHrLeaves()" oninput="applyLeavesClientFilters()">
                        <button type="button" id="hr-leave-date-clear-btn" class="date-clear-btn" style="display: none;" onclick="clearLeaveDates()" title="Clear dates">✕</button>
                    </div>

                    <div class="filter-toolbar-actions">
                        <button type="button" id="hr-leave-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetLeavesFilters()" title="Reset all filters">
                            ↺ Reset
                        </button>
                        <span id="hr-leaves-count-label" class="filter-count-chip">
                            Showing 0 request(s)
                        </span>
                    </div>
                </div>

                <!-- Row 2: Secondary Dropdown Filters -->
                <div class="filter-row-secondary">
                    <select id="hr-leave-dept-filter" onchange="applyLeavesClientFilters()">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-leave-status-filter" onchange="loadHrLeaves()">
                        <option value="all" selected>All Statuses</option>
                        <option value="pending">⏳ Pending</option>
                        <option value="approved_by_hod">🟡 Approved by HOD</option>
                        <option value="approved">✅ Approved</option>
                        <option value="rejected">❌ Rejected</option>
                        <option value="cancelled">🚫 Cancelled</option>
                    </select>

                    <select id="hr-leave-type-filter" onchange="loadHrLeaves()">
                        <option value="all">🌴 All Leave Types</option>
                        <option value="casual">🌴 Casual Leave</option>
                        <option value="sick">🩺 Sick Leave</option>
                        <option value="annual">🏖️ Annual Leave</option>
                        <option value="short_leave">⏱️ Short Leave</option>
                        <option value="half_day">🌓 Half Day Leave</option>
                        <option value="alt_off">⭐ Alternate Day Off</option>
                        <option value="swapped_off">🔄 Swapped Weekly Off</option>
                        <option value="unpaid">🚫 Unpaid Leave</option>
                        <option value="other">📝 Other</option>
                    </select>

                    <select id="hr-leave-emp-filter" class="admin-only" onchange="loadHrLeaves()">
                        <option value="">👤 All Employees</option>
                    </select>
                </div>
            </div>

            <!-- Leaves Table -->
            <div class="table-responsive">
                <table class="interactive-table">
                    <thead>
                        <tr>
                            <th style="width: 20%; min-width: 170px;">Employee</th>
                            <th style="width: 11%; min-width: 100px;">Leave Type</th>
                            <th style="width: 16%; min-width: 130px;">Date Range</th>
                            <th style="width: 6%; min-width: 55px; text-align: center;">Days</th>
                            <th style="width: 23%; min-width: 160px;">Reason & Notes</th>
                            <th style="width: 12%; min-width: 130px; text-align: center; white-space: nowrap;">Status</th>
                            <th style="width: 12%; min-width: 140px; text-align: center; white-space: nowrap;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="hr-leaves-table-body">
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Loading leave applications...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Leaves Table Pagination Footer -->
            <div id="hr-leaves-pagination" class="table-pagination-footer" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid var(--border-color); flex-wrap: wrap; gap: 10px; background: var(--bg-card-elevated, #fafafa); border-radius: 0 0 var(--radius-md, 8px) var(--radius-md, 8px);"></div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'loans'): ?>
<!-- ================= 3. DEDICATED SALARY ADVANCE & LOANS CENTER ================= -->
<section id="tab-hr-loans" class="tab-section active">
    <div class="worksheet-container">
        
        <div class="worksheet-card" style="margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 800; color: var(--text-main); margin-bottom: 2px;">
                        💳 Salary Advance & Emergency Loan Management
                    </h2>
                    <p style="color: var(--text-muted); font-size: 12.5px; margin: 0;">
                        Apply for salary advances, approve loan applications, and manage automated monthly payroll deductions.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 10px;">
                    <button type="button" class="btn btn-primary" onclick="openApplyLoanModal()" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                        + Request Advance / Loan
                    </button>
                    <button type="button" class="btn btn-outline" onclick="loadHrLoans()" title="Reload table">
                        🔄 Refresh
                    </button>
                </div>
            </div>
        </div>

        <div class="worksheet-card">
            <!-- Modern Responsive Filter Toolbar -->
            <div class="modern-filter-toolbar">
                <!-- Row 1: Search, Date Range & Actions -->
                <div class="filter-row-primary">
                    <div class="filter-search-wrap">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="hr-loan-search" placeholder="Search employee, reason, amount..." oninput="applyLoansClientFilters()">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">📅 Dates:</span>
                        <input type="date" id="hr-loan-date-from" title="From Date" onchange="loadHrLoans()" oninput="applyLoansClientFilters()">
                        <span class="date-sep">to</span>
                        <input type="date" id="hr-loan-date-to" title="To Date" onchange="loadHrLoans()" oninput="applyLoansClientFilters()">
                        <button type="button" id="hr-loan-date-clear-btn" class="date-clear-btn" style="display: none;" onclick="clearLoanDates()" title="Clear dates">✕</button>
                    </div>

                    <div class="filter-toolbar-actions">
                        <button type="button" id="hr-loan-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetLoansFilters()" title="Reset all filters">
                            ↺ Reset
                        </button>
                        <span id="hr-loans-count-label" class="filter-count-chip">
                            Showing 0 loan record(s)
                        </span>
                    </div>
                </div>

                <!-- Row 2: Secondary Dropdown Filters -->
                <div class="filter-row-secondary">
                    <select id="hr-loan-dept-filter" onchange="applyLoansClientFilters()">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-loan-status-filter" onchange="loadHrLoans()">
                        <option value="all" selected>All Statuses</option>
                        <option value="pending">⏳ Pending HOD</option>
                        <option value="approved_by_hod">🟡 Awaiting HR</option>
                        <option value="approved">✅ Approved</option>
                        <option value="repaid">✅ Settled</option>
                        <option value="waived">🎁 Waived Off</option>
                        <option value="rejected">❌ Rejected</option>
                        <option value="cancelled">🚫 Cancelled</option>
                    </select>

                    <select id="hr-loan-type-filter" onchange="loadHrLoans()">
                        <option value="all">💳 All Request Types</option>
                        <option value="advance_salary">💵 Advance Salary</option>
                        <option value="emergency_loan">🚨 Emergency Loan</option>
                        <option value="medical_aid">🩺 Medical Aid</option>
                    </select>

                    <select id="hr-loan-emp-filter" class="admin-only" onchange="loadHrLoans()">
                        <option value="">👤 All Employees</option>
                    </select>
                </div>
            </div>

            <!-- Loans Table -->
            <div class="table-responsive">
                <table class="interactive-table">
                    <thead>
                        <tr>
                            <th style="width: 21%; min-width: 165px;">Employee</th>
                            <th style="width: 12%; min-width: 115px;">Type</th>
                            <th style="width: 11%; min-width: 95px; font-weight: 800;">Amount</th>
                            <th style="width: 17%; min-width: 140px;">Payroll Deduction</th>
                            <th style="width: 19%; min-width: 145px;">Reason &amp; Notes</th>
                            <th style="width: 11%; min-width: 115px; text-align: center;">Status</th>
                            <th style="width: 9%; min-width: 95px; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="hr-loans-table-body">
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Loading loan records...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Loans Table Pagination Footer -->
            <div id="hr-loans-pagination" class="table-pagination-footer" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid var(--border-color); flex-wrap: wrap; gap: 10px; background: var(--bg-card-elevated, #fafafa); border-radius: 0 0 var(--radius-md, 8px) var(--radius-md, 8px);"></div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'claims'): ?>
<?php
$canManageClaims = !empty($authUser) && (
    in_array($authUser['role'] ?? '', ['super_admin', 'admin', 'hod', 'deputy_hod', 'hr']) ||
    !empty($authUser['can_manage_hr'])
);
?>
<!-- ================= 3. FUEL, TRAVEL, CTS FOOD & ALLOWANCES ================= -->
<section id="tab-hr-claims" class="tab-section active">
    <div class="worksheet-container">

        <div class="worksheet-card" style="margin-bottom: 16px; padding: 16px 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="flex: 1 1 280px; min-width: 0;">
                    <h2 style="font-size: 17px; font-weight: 800; color: var(--text-main); margin: 0 0 2px; display: flex; align-items: center; gap: 8px; letter-spacing: -0.2px;">
                        <span>⛽</span>
                        <span class="admin-only" style="<?= $canManageClaims ? '' : 'display: none;' ?>">Fuel, Travel, CTS Food &amp; Allowances</span>
                        <span class="employee-only" style="<?= $canManageClaims ? 'display: none;' : '' ?>">My Allowances, Claims &amp; CTS Food Bills</span>
                    </h2>
                    <p class="admin-only" style="color: var(--text-muted); font-size: 12px; margin: 0; <?= $canManageClaims ? '' : 'display: none;' ?>">
                        Approved allowances add automatically to Payroll; Food Bills (CTS) deduct automatically from salary.
                    </p>
                    <p class="employee-only" style="color: var(--text-muted); font-size: 12px; margin: 0; <?= $canManageClaims ? 'display: none;' : '' ?>">
                        Submit fuel/travel claims and view your CTS food deductions synced with monthly payroll.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;">
                    <button type="button" class="btn btn-primary" onclick="openAddClaimModal()" style="display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; font-size: 12.5px; font-weight: 700;">
                        <span class="admin-only" style="<?= $canManageClaims ? '' : 'display: none;' ?>">+ Add Allowance / CTS Bill</span>
                        <span class="employee-only" style="<?= $canManageClaims ? 'display: none;' : '' ?>">+ Submit Expense Claim</span>
                    </button>
                    <button type="button" class="btn btn-outline" onclick="loadHrClaims()" style="padding: 7px 12px; font-size: 12.5px; font-weight: 600;" title="Reload claims">
                        🔄 Refresh
                    </button>
                </div>
            </div>

            <!-- Executive Light-Tinted KPI Strip -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 12px; margin-top: 14px;">
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(14, 165, 233, 0.08) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(14, 165, 233, 0.22); border-top: 3px solid #0284c7;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #0369a1; text-transform: uppercase; letter-spacing: 0.4px;">Fuel &amp; Travel (+ Add)</span>
                        <span style="font-size: 14px;">⛽</span>
                    </div>
                    <div id="hr-claims-total-fuel" style="font-size: 20px; font-weight: 800; color: #0284c7; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Added to monthly payroll</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(239, 68, 68, 0.07) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(239, 68, 68, 0.22); border-top: 3px solid #dc2626;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b91c1c; text-transform: uppercase; letter-spacing: 0.4px;">Food Bills — CTS (- Deduct)</span>
                        <span style="font-size: 14px;">🍽️</span>
                    </div>
                    <div id="hr-claims-total-food" style="font-size: 20px; font-weight: 800; color: #dc2626; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Charge to Salary deductions</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(139, 92, 246, 0.08) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(139, 92, 246, 0.22); border-top: 3px solid #7c3aed;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #6d28d9; text-transform: uppercase; letter-spacing: 0.4px;">Incentives &amp; Bonus (+ Add)</span>
                        <span style="font-size: 14px;">🏆</span>
                    </div>
                    <div id="hr-claims-total-incentive" style="font-size: 20px; font-weight: 800; color: #7c3aed; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Performance rewards added</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(245, 158, 11, 0.08) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(245, 158, 11, 0.24); border-top: 3px solid #d97706;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.4px;">Pending Review</span>
                        <span style="font-size: 14px;">⏳</span>
                    </div>
                    <div id="hr-claims-total-pending" style="font-size: 20px; font-weight: 800; color: #d97706; margin-top: 3px; font-variant-numeric: tabular-nums;">0 Claims</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Awaiting HR approval</div>
                </div>
            </div>
        </div>

        <div class="worksheet-card">
            <!-- Modern Responsive Filter Toolbar -->
            <div class="modern-filter-toolbar">
                <!-- Row 1: Search, Month/Date Range & Actions -->
                <div class="filter-row-primary">
                    <div class="filter-search-wrap">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="hr-claims-search" placeholder="<?= $canManageClaims ? 'Search employee, category, receipt, route, notes...' : 'Search category, receipt, route, notes...' ?>" oninput="applyClaimsClientFilters()">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">📅 Salary Month:</span>
                        <input type="month" id="hr-claims-month-filter" value="<?php echo date('Y-m'); ?>" onchange="loadHrClaims()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 7px; font-size: 12px; font-weight: 600; color: var(--text-main); cursor: pointer; width: 145px;">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">🗓️ Dates:</span>
                        <input type="date" id="hr-claims-date-from" title="From Date" onchange="loadHrClaims()" oninput="applyClaimsClientFilters()">
                        <span class="date-sep">to</span>
                        <input type="date" id="hr-claims-date-to" title="To Date" onchange="loadHrClaims()" oninput="applyClaimsClientFilters()">
                        <button type="button" id="hr-claims-date-clear-btn" class="date-clear-btn" style="display: none;" onclick="clearClaimsDates()" title="Clear dates">✕</button>
                    </div>

                    <div class="filter-toolbar-actions">
                        <button type="button" id="hr-claims-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetClaimsFilters()" title="Reset all filters">
                            ↺ Reset
                        </button>
                        <span id="hr-claims-count-label" class="filter-count-chip">
                            Showing 0 claim(s)
                        </span>
                    </div>
                </div>

                <!-- Row 2: Secondary Dropdown Filters -->
                <div class="filter-row-secondary">
                    <select id="hr-claims-dept-filter" class="admin-only" style="<?= $canManageClaims ? '' : 'display: none;' ?>" onchange="applyClaimsClientFilters()">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-claims-type-filter" onchange="loadHrClaims()">
                        <option value="all">⛽ All Types</option>
                        <option value="fuel">⛽ Fuel &amp; Mileage (+)</option>
                        <option value="travel">✈️ Travel / Trip (+)</option>
                        <option value="mobile">📱 Mobile / Internet (+)</option>
                        <option value="food_bills">🍽️ Food Bill — CTS (-)</option>
                        <option value="incentive" class="admin-only">🏆 Incentive (+)</option>
                        <option value="bonus" class="admin-only">🎁 Special Bonus (+)</option>
                        <option value="other">📝 Other Allowance (+)</option>
                    </select>

                    <select id="hr-claims-status-filter" onchange="loadHrClaims()">
                        <option value="all" selected>All Statuses</option>
                        <option value="pending">⏳ Pending Review</option>
                        <option value="approved">✅ Approved</option>
                        <option value="paid">✅ Settled in Payroll</option>
                        <option value="waived">🎁 Waived Off</option>
                        <option value="rejected">❌ Rejected</option>
                    </select>

                    <select id="hr-claims-emp-filter" class="admin-only" onchange="loadHrClaims()">
                        <option value="">👤 All Employees</option>
                    </select>
                </div>
            </div>

            <!-- Claims Table -->
            <div class="table-responsive">
                <table class="interactive-table">
                    <thead>
                        <tr>
                            <th style="width: 22%; min-width: 170px;">Employee</th>
                            <th style="width: 15%; min-width: 135px;">Category</th>
                            <th style="width: 13%; min-width: 110px; font-weight: 800;">Payroll Impact</th>
                            <th style="width: 13%; min-width: 115px;">Date &amp; Salary Month</th>
                            <th style="width: 19%; min-width: 155px;">Details / Receipt</th>
                            <th style="width: 9%; min-width: 95px; text-align: center;">Status</th>
                            <th style="width: 9%; min-width: 95px; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="hr-claims-table-body">
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Loading allowance and claim records...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Claims Table Pagination Footer -->
            <div id="hr-claims-pagination" class="table-pagination-footer" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid var(--border-color); flex-wrap: wrap; gap: 10px; background: var(--bg-card-elevated, #fafafa); border-radius: 0 0 var(--radius-md, 8px) var(--radius-md, 8px);"></div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'notices'): ?>
<!-- ================= 4. DEDICATED COMPANY NOTICE BOARD ================= -->
<section id="tab-hr-notices" class="tab-section active">
    <div class="worksheet-container">
        
        <div class="worksheet-card" style="margin-bottom: 20px;">
            <!-- Notice Board Header (Properly closed flex row) -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 18px; border-bottom: 1px solid var(--border-color); padding-bottom: 14px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="font-size: 26px;">📢</div>
                    <div>
                        <h2 style="font-size: 19px; font-weight: 800; color: var(--text-main); margin: 0 0 2px 0;">
                            Company Notice Board & Broadcasts
                        </h2>
                        <p style="color: var(--text-muted); font-size: 12.5px; margin: 0;">
                            Official announcements, policy circulars, urgent alerts, and event updates.
                        </p>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 10px;">
                    <button type="button" class="btn btn-primary admin-only" onclick="openCreateNoticeModal()" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                        + Post Announcement
                    </button>
                    <button type="button" class="btn btn-outline" onclick="loadHrNotices()" title="Reload notices">
                        🔄 Refresh
                    </button>
                </div>
            </div>

            <!-- Unified Filter Toolbar (Full width) -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; background: var(--bg-card-elevated); padding: 12px 16px; border-radius: var(--radius-md); border: 1px solid var(--border-color); width: 100%;">
                <!-- Search Box -->
                <div style="position: relative; flex: 1; min-width: 240px; max-width: 360px;">
                    <input type="text" id="hr-notice-search" class="input-control" placeholder="🔍 Search notices, announcements..." style="width: 100%; padding: 8px 14px; font-size: 12.5px; border-radius: var(--radius-md);" oninput="applyNoticesClientFilters()">
                </div>

                <!-- Dropdown Filter Pills -->
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; justify-content: flex-end;">
                    <select id="hr-notice-dept-filter" class="input-control" style="width: auto; padding: 8px 12px; font-size: 12px; font-weight: 600; border-radius: var(--radius-md);" onchange="applyNoticesClientFilters()">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-notice-priority-filter" class="input-control" style="width: auto; padding: 8px 12px; font-size: 12px; font-weight: 600; border-radius: var(--radius-md);" onchange="applyNoticesClientFilters()">
                        <option value="all">📢 All Priorities</option>
                        <option value="urgent">🚨 Urgent / Important</option>
                        <option value="holiday">🎉 Holiday Schedule</option>
                        <option value="event">🏆 Company Event</option>
                        <option value="normal">📢 General Notice</option>
                    </select>

                    <button type="button" id="hr-notice-reset-filters-btn" class="btn btn-outline" style="padding: 8px 12px; font-size: 12px; font-weight: 600; border-radius: var(--radius-md); display: none; color: var(--text-muted);" onclick="resetNoticesFilters()" title="Reset all filters">
                        ↺ Reset
                    </button>
                    
                    <span style="font-size: 12px; color: var(--text-muted); font-weight: 600; padding-left: 4px;" id="hr-notices-count-label">
                        Showing 0 notices
                    </span>
                </div>
            </div>

            <!-- Feed Grid (Full width across card) -->
            <div id="hr-notices-feed" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 16px; width: 100%;">
                <div style="text-align: center; padding: 50px 20px; color: var(--text-muted); grid-column: 1 / -1; width: 100%;">
                    Loading company notices...
                </div>
            </div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'fines'): ?>
<!-- ================= 5. DEDICATED DISCIPLINARY FINES & PENALTIES ================= -->
<section id="tab-hr-fines" class="tab-section active">
    <div class="worksheet-container">
        <?php
        $canIssueDisciplinary = !empty($authUser) && (
            in_array($authUser['role'] ?? '', ['super_admin', 'admin', 'hod', 'deputy_hod', 'hr']) ||
            !empty($authUser['can_manage_hr']) ||
            !empty($authUser['can_manage_employees'])
        );
        ?>

        <!-- Executive Header & KPI Strip Card -->
        <div class="worksheet-card" style="margin-bottom: 16px; padding: 16px 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="flex: 1 1 280px; min-width: 0;">
                    <h2 style="font-size: 17px; font-weight: 800; color: var(--text-main); margin: 0 0 2px; display: flex; align-items: center; gap: 8px; letter-spacing: -0.2px;">
                        <span>⚠️</span>
                        <span class="admin-only" style="<?= $canIssueDisciplinary ? '' : 'display: none;' ?>">Disciplinary &amp; Show Cause Center</span>
                        <span class="employee-only" style="<?= $canIssueDisciplinary ? 'display: none;' : '' ?>">My Disciplinary &amp; Show Cause Notices</span>
                    </h2>
                    <p class="admin-only" style="color: var(--text-muted); font-size: 12px; margin: 0; <?= $canIssueDisciplinary ? '' : 'display: none;' ?>">
                        Issue show cause notices, review explanations, and manage payroll fine deductions.
                    </p>
                    <p class="employee-only" style="color: var(--text-muted); font-size: 12px; margin: 0; <?= $canIssueDisciplinary ? 'display: none;' : '' ?>">
                        Review show cause notices issued to you, submit explanations, and track disciplinary records.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;">
                    <button type="button" class="btn admin-only" onclick="openIssueShowCauseModal()" style="display: <?= $canIssueDisciplinary ? 'inline-flex' : 'none' ?>; align-items: center; gap: 6px; padding: 7px 13px; font-size: 12.5px; font-weight: 700; background: #d97706; color: #ffffff; border: 1px solid #b45309; border-radius: var(--radius-md); box-shadow: 0 1px 2px rgba(217, 119, 6, 0.25);">
                        📜 Show Cause Notice
                    </button>
                    <button type="button" class="btn btn-primary admin-only" onclick="openIssueFineModal()" style="display: <?= $canIssueDisciplinary ? 'inline-flex' : 'none' ?>; align-items: center; gap: 6px; padding: 7px 13px; font-size: 12.5px; font-weight: 700;">
                        + Direct Fine
                    </button>
                    <button type="button" class="btn btn-outline" onclick="refreshDisciplinaryCenter()" style="padding: 7px 12px; font-size: 12.5px; font-weight: 600;" title="Refresh All Disciplinary Records">
                        🔄 Refresh
                    </button>
                </div>
            </div>

            <!-- Executive Light-Tinted KPI Strip -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 12px; margin-top: 14px;">
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(245, 158, 11, 0.08) 0%, rgba(255, 255, 255, 0.6) 100%); border-radius: var(--radius-md); border: 1px solid rgba(245, 158, 11, 0.22); border-top: 3px solid #d97706;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b45309; text-transform: uppercase; letter-spacing: 0.45px;">Show Cause Inquiries</span>
                        <span style="font-size: 14px;">📜</span>
                    </div>
                    <div id="hr-sc-stat-total" style="font-size: 20px; font-weight: 800; color: #92400e; margin-top: 3px; line-height: 1.2; font-variant-numeric: tabular-nums;">0 Inquiries</div>
                    <div id="hr-sc-stat-sub" style="font-size: 11px; color: var(--text-muted); margin-top: 3px; font-weight: 500;">0 pending employee reply</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(239, 68, 68, 0.07) 0%, rgba(255, 255, 255, 0.6) 100%); border-radius: var(--radius-md); border: 1px solid rgba(239, 68, 68, 0.22); border-top: 3px solid #dc2626;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b91c1c; text-transform: uppercase; letter-spacing: 0.45px;">Active Fine Deductions</span>
                        <span style="font-size: 14px;">⚖️</span>
                    </div>
                    <div id="hr-fines-total-applied-amount" style="font-size: 20px; font-weight: 800; color: #dc2626; margin-top: 3px; line-height: 1.2; font-variant-numeric: tabular-nums;">PKR 0</div>
                    <div id="hr-fines-total-applied-count" style="font-size: 11px; color: var(--text-muted); margin-top: 3px; font-weight: 500;">0 penalties applied to payroll</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(16, 185, 129, 0.07) 0%, rgba(255, 255, 255, 0.6) 100%); border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.22); border-top: 3px solid #059669;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.45px;">Waived / Cleared</span>
                        <span style="font-size: 14px;">✅</span>
                    </div>
                    <div id="hr-fines-total-waived-amount" style="font-size: 20px; font-weight: 800; color: #059669; margin-top: 3px; line-height: 1.2; font-variant-numeric: tabular-nums;">PKR 0</div>
                    <div id="hr-fines-total-waived-count" style="font-size: 11px; color: var(--text-muted); margin-top: 3px; font-weight: 500;">0 forgiven penalties</div>
                </div>

                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(59, 130, 246, 0.07) 0%, rgba(255, 255, 255, 0.6) 100%); border-radius: var(--radius-md); border: 1px solid rgba(59, 130, 246, 0.22); border-top: 3px solid #2563eb;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.45px;">Total Records</span>
                        <span style="font-size: 14px;">📋</span>
                    </div>
                    <div id="hr-fines-total-count" style="font-size: 20px; font-weight: 800; color: #2563eb; margin-top: 3px; line-height: 1.2; font-variant-numeric: tabular-nums;">0 Records</div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 3px; font-weight: 500;">Logged incidents &amp; inquiries</div>
                </div>
            </div>
        </div>

        <!-- Disciplinary Center Tabs & Tables Card -->
        <div class="worksheet-card">
            <!-- Clean Sub-Tab Header + Active Count Pill -->
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-bottom: 14px;">
                <div style="display: inline-flex; background: var(--bg-card-elevated); padding: 3px; border-radius: var(--radius-md); border: 1px solid var(--border-color); gap: 4px;">
                    <button type="button" id="hr-disc-tab-btn-showcause" class="btn btn-primary" onclick="switchDisciplinarySubView('showcause')" style="font-weight: 700; font-size: 12px; border-radius: var(--radius-sm); padding: 6px 14px; border: none; background: #d97706; color: #ffffff; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 1px 2px rgba(217, 119, 6, 0.28);">
                        📜 Show Cause Notices
                        <span id="hr-sc-pending-badge" style="background: rgba(255,255,255,0.28); color: #fff; padding: 1px 6px; border-radius: 10px; font-size: 10.5px; font-weight: 800;">0</span>
                    </button>
                    <button type="button" id="hr-disc-tab-btn-fines" class="btn btn-outline" onclick="switchDisciplinarySubView('fines')" style="font-weight: 600; font-size: 12px; border-radius: var(--radius-sm); padding: 6px 14px; border: 1px solid transparent; background: transparent; color: var(--text-muted); cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px;">
                        ⚠️ Fines &amp; Deductions
                        <span id="hr-fines-count-badge" style="background: rgba(148, 163, 184, 0.18); color: var(--text-muted); padding: 1px 6px; border-radius: 10px; font-size: 10.5px; font-weight: 700;">0</span>
                    </button>
                </div>

                <div style="display: flex; align-items: center; gap: 8px;">
                    <span id="hr-sc-count-label" class="filter-count-chip">Showing 0 notice(s)</span>
                    <span id="hr-fines-count-label" class="filter-count-chip" style="display: none;">Showing 0 fine record(s)</span>
                </div>
            </div>

            <!-- SUBVIEW 1: SHOW CAUSE NOTICES & INQUIRIES -->
            <div id="hr-disc-view-showcause">
                <!-- Clean 2-Row Filter Toolbar (matches Leaves & Loans pages) -->
                <div class="modern-filter-toolbar">
                    <div class="filter-row-primary">
                        <div class="filter-search-wrap">
                            <span class="search-icon">🔍</span>
                            <input type="text" id="hr-sc-search" placeholder="Search employee, notice title, allegation..." oninput="applyShowCauseClientFilters()">
                        </div>

                        <div class="filter-date-group">
                            <span class="date-label">📅 Month:</span>
                            <input type="month" id="hr-sc-month-filter" value="<?php echo date('Y-m'); ?>" onchange="loadHrShowCauseNotices()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 7px; font-size: 12px; font-weight: 600; color: var(--text-main); cursor: pointer; width: 145px;">
                        </div>

                        <div class="filter-toolbar-actions">
                            <button type="button" id="hr-sc-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetShowCauseFilters()" title="Reset all filters">
                                ↺ Reset
                            </button>
                        </div>
                    </div>

                    <div class="filter-row-secondary">
                        <select id="hr-sc-dept-filter" class="admin-only" style="<?= $canIssueDisciplinary ? '' : 'display: none;' ?>" onchange="applyShowCauseClientFilters()">
                            <option value="">🏢 All Departments</option>
                        </select>

                        <select id="hr-sc-status-filter" onchange="loadHrShowCauseNotices()">
                            <option value="all" selected>All Inquiry Statuses</option>
                            <option value="pending_reply">⏳ Awaiting Reply</option>
                            <option value="under_review">🔍 Under Review</option>
                            <option value="satisfied_closed">✅ Explanation Accepted</option>
                            <option value="fine_issued">⚖️ Fine Imposed</option>
                        </select>

                        <select id="hr-sc-cat-filter" onchange="loadHrShowCauseNotices()">
                            <option value="all">⚠️ All Violations</option>
                            <option value="late_arrival">⏱️ Late Arrival</option>
                            <option value="unauthorized_absence">🚫 Unauthorized Absence</option>
                            <option value="sop_violation">⚠️ Policy / SOP Breach</option>
                            <option value="negligence">⚠️ Negligence / Damage</option>
                            <option value="misconduct">🛑 Misconduct</option>
                            <option value="other">📝 Other Reason</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="interactive-table">
                        <thead>
                            <tr>
                                <th style="width: 20%; min-width: 165px;">Employee</th>
                                <th style="width: 26%; min-width: 200px;">Violation &amp; Allegation</th>
                                <th style="width: 13%; min-width: 115px;">Dates &amp; Deadline</th>
                                <th style="width: 18%; min-width: 145px;">Employee Explanation</th>
                                <th style="width: 12%; min-width: 115px; text-align: center;">Status</th>
                                <th style="width: 11%; min-width: 105px; text-align: center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="hr-sc-table-body">
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                    Loading show cause notices...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- SUBVIEW 2: DIRECT FINES & DEDUCTIONS -->
            <div id="hr-disc-view-fines" style="display: none;">
                <!-- Clean 2-Row Filter Toolbar (matches Leaves & Loans pages) -->
                <div class="modern-filter-toolbar">
                    <div class="filter-row-primary">
                        <div class="filter-search-wrap">
                            <span class="search-icon">🔍</span>
                            <input type="text" id="hr-fines-search" placeholder="Search employee, violation, reason..." oninput="applyFinesClientFilters()">
                        </div>

                        <div class="filter-date-group">
                            <span class="date-label">📅 Month:</span>
                            <input type="month" id="hr-fines-month-filter" value="<?php echo date('Y-m'); ?>" onchange="loadHrFines()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 7px; font-size: 12px; font-weight: 600; color: var(--text-main); cursor: pointer; width: 145px;">
                        </div>

                        <div class="filter-toolbar-actions">
                            <button type="button" id="hr-fines-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetFinesFilters()" title="Reset all filters">
                                ↺ Reset
                            </button>
                        </div>
                    </div>

                    <div class="filter-row-secondary">
                        <select id="hr-fines-dept-filter" class="admin-only" style="<?= $canIssueDisciplinary ? '' : 'display: none;' ?>" onchange="applyFinesClientFilters()">
                            <option value="">🏢 All Departments</option>
                        </select>

                        <select id="hr-fines-status-filter" onchange="loadHrFines()">
                            <option value="all" selected>All Fine Statuses</option>
                            <option value="applied">⚖️ Applied to Payroll</option>
                            <option value="waived">✅ Waived Off</option>
                        </select>

                        <select id="hr-fines-cat-filter" onchange="loadHrFines()">
                            <option value="all">⚠️ All Violations</option>
                            <option value="late_arrival">⏱️ Late Arrival</option>
                            <option value="unauthorized_absence">🚫 Unauthorized Absence</option>
                            <option value="sop_violation">⚠️ Policy / SOP Breach</option>
                            <option value="negligence">⚠️ Negligence / Damage</option>
                            <option value="misconduct">🛑 Misconduct</option>
                            <option value="other">📝 Other Reason</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="interactive-table">
                        <thead>
                            <tr>
                                <th style="width: 21%; min-width: 165px;">Employee</th>
                                <th style="width: 29%; min-width: 210px;">Violation &amp; Details</th>
                                <th style="width: 14%; min-width: 115px;">Date &amp; Payroll</th>
                                <th style="width: 12%; min-width: 100px; font-weight: 800;">Fine Amount</th>
                                <th style="width: 11%; min-width: 95px; text-align: center;">Status</th>
                                <th style="width: 13%; min-width: 105px; text-align: center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="hr-fines-table-body">
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                    Loading disciplinary fine records...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'payroll'): ?>
<!-- ================= 6. DEDICATED MONTHLY PAYROLL & SALARIES ================= -->
<section id="tab-hr-payroll" class="tab-section active">
    <div class="worksheet-container">

        <div class="worksheet-card" style="margin-bottom: 16px; padding: 16px 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="flex: 1 1 280px; min-width: 0;">
                    <h2 style="font-size: 17px; font-weight: 800; color: var(--text-main); margin: 0 0 2px; display: flex; align-items: center; gap: 8px; letter-spacing: -0.2px;">
                        <span>💰</span>
                        <span>Monthly Payroll &amp; Compensation</span>
                    </h2>
                    <p style="color: var(--text-muted); font-size: 12px; margin: 0;">
                        Auto-calculated from attendance, approved leaves, allowances, CTS food bills, advance/loans &amp; fines.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0;">
                    <div class="filter-date-group" style="margin: 0;">
                        <span class="date-label">📅 Month:</span>
                        <input type="month" id="hr-payroll-month" value="<?php echo date('Y-m'); ?>" onchange="loadHrPayroll()" style="background: var(--bg-input); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 4px 8px; font-size: 12.5px; font-weight: 700; color: var(--text-main); cursor: pointer; width: 150px;">
                    </div>
                    <button type="button" class="btn btn-outline" onclick="loadHrPayroll()" title="Recalculate payroll" style="padding: 7px 12px; font-size: 12.5px; font-weight: 600;">
                        🔄 Recalculate
                    </button>
                    <button type="button" class="btn btn-primary" onclick="exportPayrollCSV()" style="padding: 7px 13px; font-size: 12.5px; font-weight: 700;" title="Export complete monthly payroll sheet to CSV / Excel">
                        📊 Export CSV
                    </button>
                </div>
            </div>

            <!-- Executive Light-Tinted KPI Strip -->
            <div id="payroll-summary-bar" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 12px; margin-top: 14px; margin-bottom: 14px;">
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(15, 23, 42, 0.04) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid var(--border-color); border-top: 3px solid #334155;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">Total Staff</span>
                        <span style="font-size: 14px;">👥</span>
                    </div>
                    <div id="payroll-stat-total-emp" style="font-size: 20px; font-weight: 800; color: var(--text-main); margin-top: 3px; font-variant-numeric: tabular-nums;">0</div>
                </div>
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(37, 99, 235, 0.07) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(37, 99, 235, 0.22); border-top: 3px solid #2563eb;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.4px;">Total Gross Pay</span>
                        <span style="font-size: 14px;">💼</span>
                    </div>
                    <div id="payroll-stat-total-gross" style="font-size: 20px; font-weight: 800; color: #1e3a8a; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                </div>
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(239, 68, 68, 0.07) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(239, 68, 68, 0.22); border-top: 3px solid #dc2626;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #b91c1c; text-transform: uppercase; letter-spacing: 0.4px;">Total Deductions</span>
                        <span style="font-size: 14px;">📉</span>
                    </div>
                    <div id="payroll-stat-total-deductions" style="font-size: 20px; font-weight: 800; color: #dc2626; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                </div>
                <div style="padding: 12px 15px; background: linear-gradient(180deg, rgba(16, 185, 129, 0.08) 0%, rgba(255, 255, 255, 0.65) 100%); border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.24); border-top: 3px solid #059669;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <span style="font-size: 10.5px; font-weight: 800; color: #047857; text-transform: uppercase; letter-spacing: 0.4px;">Net Payout</span>
                        <span style="font-size: 14px;">💰</span>
                    </div>
                    <div id="payroll-stat-total-net" style="font-size: 20px; font-weight: 800; color: #059669; margin-top: 3px; font-variant-numeric: tabular-nums;">PKR 0</div>
                </div>
            </div>

            <!-- Unified Single-Row Filter Toolbar -->
            <div class="modern-filter-toolbar" style="margin-bottom: 0; padding: 9px 12px;">
                <div class="filter-row-primary" style="gap: 8px; flex-wrap: wrap;">
                    <div class="filter-search-wrap" style="flex: 1.4 1 220px; min-width: 200px;">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="hr-payroll-search" placeholder="Search staff, code, CNIC, designation, bank..." oninput="applyPayrollFilters()">
                    </div>

                    <select id="hr-payroll-filter-dept" onchange="applyPayrollFilters()" style="flex: 0 1 180px; min-width: 145px; height: 34px; padding: 0 10px; font-size: 12px; font-weight: 600; color: var(--text-main); background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); cursor: pointer;">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-payroll-filter-status" onchange="applyPayrollFilters()" style="flex: 0 1 170px; min-width: 140px; height: 34px; padding: 0 10px; font-size: 12px; font-weight: 600; color: var(--text-main); background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); cursor: pointer;">
                        <option value="">💳 All Payment Status</option>
                        <option value="draft">⏳ Draft</option>
                        <option value="approved">🔵 Approved</option>
                        <option value="paid">✅ Paid</option>
                    </select>

                    <select id="hr-payroll-filter-bank" onchange="applyPayrollFilters()" style="flex: 0 1 160px; min-width: 135px; height: 34px; padding: 0 10px; font-size: 12px; font-weight: 600; color: var(--text-main); background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-md); cursor: pointer;">
                        <option value="">🏦 All Banks / Cash</option>
                        <option value="UBL">🏦 UBL</option>
                        <option value="Meezan Bank">🏦 Meezan</option>
                        <option value="HBL">🏦 HBL</option>
                        <option value="MCB">🏦 MCB</option>
                        <option value="Allied Bank">🏦 Allied</option>
                        <option value="Bank Alfalah">🏦 Alfalah</option>
                        <option value="Faysal Bank">🏦 Faysal</option>
                        <option value="Cash">💵 Cash</option>
                    </select>

                    <button type="button" id="hr-payroll-reset-filters-btn" class="btn btn-outline" style="height: 34px; padding: 0 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05); flex-shrink: 0;" onclick="resetPayrollFilters()" title="Reset all filters">
                        ↺ Reset
                    </button>
                </div>
            </div>
        </div>

        <div class="worksheet-card">
            <!-- Bulk Selection Action Bar (Reveals cleanly when 1+ rows checked) -->
            <div id="hr-payroll-bulk-bar" style="display: none; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding: 9px 14px; margin-bottom: 12px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: var(--radius-md);">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span id="hr-payroll-bulk-count" style="font-size: 12.5px; font-weight: 800; color: #047857;">0 selected</span>
                    <button type="button" id="hr-payroll-select-all-filtered-btn" class="btn btn-outline" style="display: none; padding: 3px 9px; font-size: 11px; font-weight: 700; color: #0284c7; border-color: rgba(2, 132, 199, 0.35); background: var(--bg-card);" onclick="selectAllFilteredPayrollRows()">
                        Select all matching
                    </button>
                </div>
                <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-primary" style="padding: 5px 12px; font-size: 11.5px; font-weight: 700;" onclick="bulkUpdatePayrollStatus('paid')">
                        ✅ Mark Paid
                    </button>
                    <button type="button" class="btn btn-outline" style="padding: 5px 11px; font-size: 11.5px; font-weight: 700; color: #1d4ed8; border-color: rgba(37, 99, 235, 0.35); background: var(--bg-card);" onclick="bulkUpdatePayrollStatus('approved')">
                        🔵 Mark Approved
                    </button>
                    <button type="button" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 600; color: var(--text-muted); background: var(--bg-card);" onclick="bulkUpdatePayrollStatus('draft')">
                        ⏳ Set Draft
                    </button>
                    <button type="button" class="btn btn-outline" style="padding: 5px 9px; font-size: 11.5px; font-weight: 600; color: #dc2626; border-color: rgba(220, 38, 38, 0.3); background: var(--bg-card);" onclick="clearPayrollSelection()">
                        ✕ Clear
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="interactive-table">
                    <thead>
                        <tr>
                            <th style="width: 36px; text-align: center;">
                                <input type="checkbox" id="hr-payroll-select-all" title="Select all on this page" onchange="togglePayrollSelectAllPage(this.checked)" style="cursor: pointer; width: 15px; height: 15px; accent-color: var(--primary);">
                            </th>
                            <th style="width: 22%; min-width: 175px;">Employee</th>
                            <th style="width: 11%; min-width: 98px;">Gross Salary</th>
                            <th style="width: 12%; min-width: 95px;">Additions (+)</th>
                            <th style="width: 14%; min-width: 115px;">Deductions (−)</th>
                            <th style="width: 7%; min-width: 65px; text-align: center;" title="Approved Paid & Unpaid Leaves">Leaves</th>
                            <th style="width: 11%; min-width: 100px; font-weight: 800;">Net Payout</th>
                            <th style="width: 9%; min-width: 90px;">Bank</th>
                            <th style="width: 10%; min-width: 112px; text-align: center;">Status</th>
                            <th style="width: 4%; min-width: 72px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="hr-payroll-table-body">
                        <tr>
                            <td colspan="10" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Select month to calculate payroll...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Payroll Table Pagination Footer -->
            <div id="hr-payroll-pagination" class="table-pagination-footer" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid var(--border-color); flex-wrap: wrap; gap: 10px; background: var(--bg-card-elevated, #fafafa); border-radius: 0 0 var(--radius-md, 8px) var(--radius-md, 8px);"></div>
        </div>

    </div>
</section>
<?php endif; ?>


<?php if ($activeHrTab === 'punch_corrections'): ?>
<!-- ================= 8. MISSED PUNCH & ATTENDANCE CORRECTION REQUESTS ================= -->
<section id="tab-hr-punch-corrections" class="tab-section active">
    <div class="worksheet-container">
        <?php
        $canManagePunchView = !empty($authUser) && (
            in_array($authUser['role'] ?? '', ['super_admin', 'admin', 'hod', 'deputy_hod', 'hr']) ||
            !empty($authUser['can_manage_hr'])
        );
        ?>

        <div class="worksheet-card" style="margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 style="font-size: 18px; font-weight: 800; color: var(--text-main); margin-bottom: 2px;">
                        ⏱️ Missed Punch &amp; Attendance Corrections
                    </h2>
                    <p style="color: var(--text-muted); font-size: 12.5px; margin: 0;">
                        Submit forgotten biometric check-in/check-out corrections. Approved requests update Attendance &amp; Duty Hours automatically.
                    </p>
                </div>

                <div style="display: flex; align-items: center; gap: 10px;">
                    <button type="button" class="btn btn-primary" onclick="openApplyPunchModal()" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                        + Request Punch Correction
                    </button>
                    <button type="button" class="btn btn-outline" onclick="loadHrPunchCorrections()" title="Reload requests">
                        🔄 Refresh
                    </button>
                </div>
            </div>

            <!-- 4 Summary KPI Tiles -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-top: 14px;">
                <div style="padding: 11px 14px; background: rgba(245, 158, 11, 0.08); border-radius: 10px; border: 1px solid rgba(245, 158, 11, 0.24);">
                    <div style="font-size: 10.5px; font-weight: 800; color: #b45309; text-transform: uppercase;">⏳ Pending HOD</div>
                    <div id="hr-punch-kpi-pending" style="font-size: 20px; font-weight: 800; color: #d97706; margin-top: 3px; font-variant-numeric: tabular-nums;">0</div>
                </div>
                <div style="padding: 11px 14px; background: rgba(14, 165, 233, 0.08); border-radius: 10px; border: 1px solid rgba(14, 165, 233, 0.24);">
                    <div style="font-size: 10.5px; font-weight: 800; color: #0284c7; text-transform: uppercase;">🟡 Awaiting HR</div>
                    <div id="hr-punch-kpi-hod" style="font-size: 20px; font-weight: 800; color: #0284c7; margin-top: 3px; font-variant-numeric: tabular-nums;">0</div>
                </div>
                <div style="padding: 11px 14px; background: rgba(16, 185, 129, 0.08); border-radius: 10px; border: 1px solid rgba(16, 185, 129, 0.24);">
                    <div style="font-size: 10.5px; font-weight: 800; color: #059669; text-transform: uppercase;">✅ Approved</div>
                    <div id="hr-punch-kpi-approved" style="font-size: 20px; font-weight: 800; color: #059669; margin-top: 3px; font-variant-numeric: tabular-nums;">0</div>
                </div>
                <div style="padding: 11px 14px; background: rgba(239, 68, 68, 0.08); border-radius: 10px; border: 1px solid rgba(239, 68, 68, 0.24);">
                    <div style="font-size: 10.5px; font-weight: 800; color: #dc2626; text-transform: uppercase;">❌ Rejected</div>
                    <div id="hr-punch-kpi-rejected" style="font-size: 20px; font-weight: 800; color: #dc2626; margin-top: 3px; font-variant-numeric: tabular-nums;">0</div>
                </div>
            </div>
        </div>

        <div class="worksheet-card">
            <!-- Filter Toolbar -->
            <div class="modern-filter-toolbar">
                <div class="filter-row-primary">
                    <div class="filter-search-wrap">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="hr-punch-search" placeholder="Search employee, code, reason, notes..." oninput="applyPunchClientFilters()">
                    </div>

                    <div class="filter-date-group">
                        <span class="date-label">📅 Dates:</span>
                        <input type="date" id="hr-punch-date-from" title="From Date" onchange="loadHrPunchCorrections()" oninput="applyPunchClientFilters()">
                        <span class="date-sep">to</span>
                        <input type="date" id="hr-punch-date-to" title="To Date" onchange="loadHrPunchCorrections()" oninput="applyPunchClientFilters()">
                        <button type="button" id="hr-punch-date-clear-btn" class="date-clear-btn" style="display: none;" onclick="clearPunchDates()" title="Clear dates">✕</button>
                    </div>

                    <div class="filter-toolbar-actions">
                        <button type="button" id="hr-punch-reset-filters-btn" class="btn btn-outline" style="padding: 5px 10px; font-size: 11.5px; font-weight: 700; border-radius: var(--radius-md); display: none; color: #ef4444; border-color: rgba(239, 68, 68, 0.4); background: rgba(239, 68, 68, 0.05);" onclick="resetPunchFilters()" title="Reset all filters">
                            ↺ Reset
                        </button>
                        <span id="hr-punch-count-label" class="filter-count-chip">
                            Showing 0 request(s)
                        </span>
                    </div>
                </div>

                <div class="filter-row-secondary">
                    <select id="hr-punch-dept-filter" class="admin-only" style="<?= $canManagePunchView ? '' : 'display: none;' ?>" onchange="applyPunchClientFilters()">
                        <option value="">🏢 All Departments</option>
                    </select>

                    <select id="hr-punch-status-filter" onchange="loadHrPunchCorrections()">
                        <option value="all" selected>All Statuses</option>
                        <option value="pending">⏳ Pending HOD</option>
                        <option value="approved_by_hod">🟡 Awaiting HR</option>
                        <option value="approved">✅ Approved</option>
                        <option value="rejected">❌ Rejected</option>
                    </select>

                    <select id="hr-punch-type-filter" onchange="loadHrPunchCorrections()">
                        <option value="all">⏱️ All Correction Types</option>
                        <option value="missed_out">⚠️ Missed Check-Out</option>
                        <option value="missed_in">🟢 Missed Check-In</option>
                        <option value="both">🔄 Both In &amp; Out</option>
                        <option value="time_adjustment">✏️ Time Adjustment</option>
                    </select>

                    <select id="hr-punch-emp-filter" class="admin-only" style="<?= $canManagePunchView ? '' : 'display: none;' ?>" onchange="loadHrPunchCorrections()">
                        <option value="">👤 All Employees</option>
                    </select>
                </div>
            </div>

            <!-- Punch Corrections Table -->
            <div class="table-responsive">
                <table class="interactive-table">
                    <thead>
                        <tr>
                            <th style="width: 20%; min-width: 170px;">Employee</th>
                            <th style="width: 11%; min-width: 100px;">Date</th>
                            <th style="width: 13%; min-width: 120px;">Correction Type</th>
                            <th style="width: 18%; min-width: 155px;">Recorded → Requested</th>
                            <th style="width: 18%; min-width: 145px;">Reason &amp; Notes</th>
                            <th style="width: 10%; min-width: 115px; text-align: center;">Status</th>
                            <th style="width: 10%; min-width: 125px; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="hr-punch-table-body">
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Loading punch correction requests...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div id="hr-punch-pagination" class="table-pagination-footer" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-top: 1px solid var(--border-color); flex-wrap: wrap; gap: 10px; background: var(--bg-card-elevated, #fafafa); border-radius: 0 0 var(--radius-md, 8px) var(--radius-md, 8px);"></div>
        </div>

    </div>
</section>
<?php endif; ?>


<!-- ================= MODALS FOR HR OPERATIONS ================= -->

<!-- 0. Missed Punch Correction Request Modal -->
<div id="hr-punch-correction-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 510px;">
        <div class="modal-header">
            <h3 class="modal-title">⏱️ Request Missed Punch Correction</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-punch-correction-modal')">&times;</button>
        </div>
        <form id="hr-punch-correction-form" onsubmit="handleApplyPunchSubmit(event)">
            <div class="modal-body" style="max-height: 76vh; overflow-y: auto;">
                <!-- Searchable Employee Picker (HR/Admin Only) -->
                <div id="hr-punch-form-emp-wrapper" class="form-group" style="margin-bottom: 14px; display: none;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-punch-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-punch-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-punch-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrPunchEmpDropdown()">
                                <span id="hr-punch-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-punch-form-emp-id" value="">

                            <div id="hr-punch-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-punch-emp-search-input" class="input-control" placeholder="🔍 Search employee by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrPunchEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-punch-emp-dropdown-list" style="max-height: 220px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Attendance Date *</label>
                        <input type="date" id="hr-punch-form-date" class="input-control" max="<?= date('Y-m-d') ?>" style="width: 100%; font-weight: 600;" required onchange="fetchPunchDaySnapshot()">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Correction Type *</label>
                        <select id="hr-punch-form-type" class="input-control" style="width: 100%; font-weight: 600;" required onchange="onPunchFormTypeChange()">
                            <option value="missed_out">⚠️ Missed Check-Out</option>
                            <option value="missed_in">🟢 Missed Check-In</option>
                            <option value="both">🔄 Missed Both In &amp; Out</option>
                            <option value="time_adjustment">✏️ Time Adjustment</option>
                        </select>
                    </div>
                </div>

                <!-- Live Current Attendance Snapshot Box -->
                <div id="hr-punch-snapshot-box" style="margin-bottom: 14px; padding: 9px 12px; border-radius: 9px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); font-size: 12px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <span style="color: var(--text-muted); font-weight: 600;">Checking existing attendance record...</span>
                </div>

                <!-- Requested Time Fields -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div id="hr-punch-in-group" class="form-group" style="margin-bottom: 0;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                            <label class="form-label" style="font-weight: 700; margin: 0;">Requested Check-In</label>
                            <div style="display: flex; gap: 4px;">
                                <button type="button" class="btn btn-outline" style="padding: 1px 6px; font-size: 10px;" onclick="setPunchFormTimePreset('in', '09:00')">9 AM</button>
                                <button type="button" class="btn btn-outline" style="padding: 1px 6px; font-size: 10px;" onclick="setPunchFormTimePreset('in', '10:00')">10 AM</button>
                            </div>
                        </div>
                        <input type="time" id="hr-punch-form-in-time" class="input-control" style="width: 100%; font-weight: 700;">
                    </div>

                    <div id="hr-punch-out-group" class="form-group" style="margin-bottom: 0;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                            <label class="form-label" style="font-weight: 700; margin: 0;">Requested Check-Out</label>
                            <div style="display: flex; gap: 4px;">
                                <button type="button" class="btn btn-outline" style="padding: 1px 6px; font-size: 10px;" onclick="setPunchFormTimePreset('out', '18:00')">6 PM</button>
                                <button type="button" class="btn btn-outline" style="padding: 1px 6px; font-size: 10px;" onclick="setPunchFormTimePreset('out', '19:00')">7 PM</button>
                            </div>
                        </div>
                        <input type="time" id="hr-punch-form-out-time" class="input-control" style="width: 100%; font-weight: 700;">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 700;">Reason / Explanation *</label>
                    <textarea id="hr-punch-form-reason" class="input-control" rows="3" placeholder="e.g. Forgot to punch out on biometric machine after completing shift, field shoot assignment..." style="width: 100%; resize: vertical;" required></textarea>
                </div>

                <div id="hr-punch-form-auto-approve-wrapper" class="form-group" style="margin-bottom: 6px; display: none;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" id="hr-punch-form-auto-approve" value="1">
                        <b>Directly approve &amp; update Attendance now</b>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-punch-correction-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<!-- 1. Apply Leave Modal -->
<div id="hr-apply-leave-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 510px;">
        <div class="modal-header">
            <h3 class="modal-title">🏖️ Apply for Leave</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-apply-leave-modal')">&times;</button>
        </div>
        <form id="hr-apply-leave-form" onsubmit="handleApplyLeaveSubmit(event)">
            <div class="modal-body" style="max-height: 76vh; overflow-y: auto;">
                <div id="hr-leave-form-emp-wrapper" class="form-group" style="margin-bottom: 14px; display: none;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-leave-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-leave-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-leave-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrLeaveEmpDropdown()">
                                <span id="hr-leave-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-leave-form-emp-id" value="">

                            <!-- Floating Search Dropdown Menu -->
                            <div id="hr-leave-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-leave-emp-search-input" class="input-control" placeholder="🔍 Search employee by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrLeaveEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-leave-emp-dropdown-list" style="max-height: 220px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                    <!-- Populated dynamically -->
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 700;">Leave Type</label>
                    <select id="hr-leave-form-type" class="input-control" style="width: 100%; font-weight: 600;" required onchange="onLeaveFormTypeChange()">
                        <option value="casual">🌴 Casual Leave</option>
                        <option value="sick">🩺 Sick Leave</option>
                        <option value="annual">🏖️ Annual Leave</option>
                        <option value="short_leave">⏱️ Short Leave</option>
                        <option value="half_day">🌓 Half Day Leave</option>
                        <option value="alt_off">⭐ Alternate Day Off</option>
                        <option value="swapped_off">🔄 Swapped Weekly Off</option>
                        <option value="unpaid">🚫 Unpaid Leave</option>
                        <option value="other">📝 Other</option>
                    </select>
                </div>

                <!-- Dynamic Session Selector (for Short Leave / Half Day) -->
                <div id="hr-leave-form-session-group" class="form-group" style="margin-bottom: 14px; display: none;">
                    <label id="hr-leave-form-session-label" class="form-label" style="font-weight: 700;">Leave Session / Timing</label>
                    <select id="hr-leave-form-session" class="input-control" style="width: 100%; font-weight: 600;">
                        <!-- Populated dynamically by onLeaveFormTypeChange() -->
                    </select>
                </div>

                <!-- Dynamic Reference Date (for Alternate Day Off / Swapped Weekly Off) -->
                <div id="hr-leave-form-ref-date-group" class="form-group" style="margin-bottom: 14px; display: none;">
                    <label id="hr-leave-form-ref-date-label" class="form-label" style="font-weight: 700;">Reference Worked / Swapped Date</label>
                    <input type="date" id="hr-leave-form-ref-date" class="input-control" style="width: 100%;">
                    <small id="hr-leave-form-ref-date-hint" style="display: block; font-size: 11px; color: var(--text-muted); margin-top: 4px;">Links this off-day to the extra day worked / rotated weekly off in Attendance.</small>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label id="hr-leave-form-start-label" class="form-label" style="font-weight: 700;">Start Date</label>
                        <input type="date" id="hr-leave-form-start-date" class="input-control" style="width: 100%;" required onchange="onLeaveFormStartDateChange()">
                    </div>
                    <div id="hr-leave-form-end-date-group" class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">End Date</label>
                        <input type="date" id="hr-leave-form-end-date" class="input-control" style="width: 100%;" required onchange="calculateLeaveFormDays()">
                    </div>
                </div>

                <div style="margin-bottom: 14px; font-size: 12.5px; color: var(--primary); font-weight: 700; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 7px 10px; border-radius: var(--radius-sm); background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.22);" id="hr-leave-form-calculated-days">
                    Duration: 1 Day(s)
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 700;">Reason / Notes</label>
                    <textarea id="hr-leave-form-reason" class="input-control" rows="3" placeholder="Explain the reason for leave request..." style="width: 100%; resize: vertical;" required></textarea>
                </div>

                <div id="hr-leave-form-auto-approve-wrapper" class="form-group" style="margin-bottom: 6px; display: none;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" id="hr-leave-form-auto-approve" value="1">
                        <b>Directly approve &amp; sync to Attendance</b>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-apply-leave-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Application</button>
            </div>
        </form>
    </div>
</div>

<!-- 2. Apply Advance / Loan Modal -->
<div id="hr-apply-loan-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 class="modal-title">💳 Request Salary Advance / Loan</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-apply-loan-modal')">&times;</button>
        </div>
        <form id="hr-apply-loan-form" onsubmit="handleApplyLoanSubmit(event)">
            <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
                <div id="hr-loan-form-emp-wrapper" class="form-group" style="margin-bottom: 12px; display: none;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-loan-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-loan-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-loan-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrLoanEmpDropdown()">
                                <span id="hr-loan-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-loan-form-emp-id" value="">

                            <!-- Floating Search Dropdown Menu -->
                            <div id="hr-loan-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-loan-emp-search-input" class="input-control" placeholder="🔍 Search by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrLoanEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-loan-emp-dropdown-list" style="max-height: 210px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;">
                                    <!-- Populated dynamically -->
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Request Type</label>
                        <select id="hr-loan-form-type" class="input-control" style="width: 100%; font-weight: 600;" required onchange="onLoanFormTypeChange()">
                            <option value="advance_salary">💵 Advance Salary</option>
                            <option value="emergency_loan">🚨 Emergency Loan</option>
                            <option value="medical_aid">🩺 Medical Aid</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Deduction Month</label>
                        <input type="month" id="hr-loan-form-start-month" class="input-control" style="width: 100%; font-weight: 700;" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Amount (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-loan-form-amount" class="input-control" placeholder="e.g. 25000" style="width: 100%; font-weight: 700;" required oninput="calculateLoanFormDeduction()">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Installments</label>
                        <select id="hr-loan-form-months" class="input-control" style="width: 100%; font-weight: 600;" onchange="calculateLoanFormDeduction()">
                            <option value="1">1 Month (Full)</option>
                            <option value="2">2 Months</option>
                            <option value="3">3 Months</option>
                            <option value="4">4 Months</option>
                            <option value="6">6 Months</option>
                            <option value="12">12 Months</option>
                        </select>
                    </div>
                </div>

                <div style="padding: 9px 13px; background: rgba(16, 185, 129, 0.07); border-radius: var(--radius-md); border: 1px solid rgba(16, 185, 129, 0.2); margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                    <div>
                        <div id="hr-loan-form-monthly-label" style="font-size: 12px; font-weight: 700; color: var(--text-main);">Payroll Deduction</div>
                        <div style="font-size: 11px; color: var(--text-muted);">Auto-deducts from Payroll once approved</div>
                    </div>
                    <span id="hr-loan-form-monthly-display" style="font-size: 15px; font-weight: 800; color: var(--primary); white-space: nowrap;">PKR 0</span>
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label class="form-label" style="font-weight: 700;">Reason / Purpose</label>
                    <textarea id="hr-loan-form-reason" class="input-control" rows="2" placeholder="Briefly explain the purpose of this request..." style="width: 100%; resize: vertical;" required></textarea>
                </div>

                <div id="hr-loan-form-auto-approve-wrapper" class="form-group" style="margin-bottom: 4px; display: none;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" id="hr-loan-form-auto-approve" value="1">
                        <b>Directly approve &amp; sync to Payroll</b>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-apply-loan-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<!-- 3. Create Notice Modal (Admin Only) -->
<div id="hr-create-notice-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 550px;">
        <div class="modal-header">
            <h3 class="modal-title">📢 Post Announcement / Notice</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-create-notice-modal')">&times;</button>
        </div>
        <form id="hr-create-notice-form" onsubmit="handleSaveNoticeSubmit(event)">
            <div class="modal-body">
                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Notice Title</label>
                    <input type="text" id="hr-notice-title" class="input-control" placeholder="e.g. Eid-ul-Fitr Holiday Schedule" style="width: 100%; font-weight: 700;" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div class="form-group">
                        <label class="form-label">Priority / Category</label>
                        <select id="hr-notice-priority" class="input-control" style="width: 100%; font-weight: 600;">
                            <option value="normal">Normal Announcement</option>
                            <option value="urgent">🚨 Urgent / Important</option>
                            <option value="holiday">🎉 Holiday / Office Closed</option>
                            <option value="event">🏆 Event / Company Activity</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Target Department</label>
                        <select id="hr-notice-target-dept" class="input-control" style="width: 100%;">
                            <option value="">🏢 All Departments</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label">Announcement Content</label>
                    <textarea id="hr-notice-message" class="input-control" rows="4" placeholder="Write the full message details for the workforce..." style="width: 100%; resize: vertical;" required></textarea>
                </div>

                <div class="form-group" style="margin-bottom: 6px;">
                    <label class="form-label" style="display: flex; justify-content: space-between; align-items: center;">
                        <span>📎 Attachment (PDF, Document, Image)</span>
                        <span id="hr-notice-file-info" style="font-size: 11px; color: var(--text-muted); font-weight: 600;">Optional</span>
                    </label>
                    <div style="border: 2px dashed var(--border-color); border-radius: var(--radius-md); padding: 14px; text-align: center; background: var(--bg-card-elevated); cursor: pointer; transition: border-color 0.2s;" onclick="document.getElementById('hr-notice-file').click()" id="hr-notice-dropzone">
                        <input type="file" id="hr-notice-file" style="display: none;" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp,.txt,.zip" onchange="handleNoticeFileSelected(this)">
                        <div id="hr-notice-file-display">
                            <span style="font-size: 20px; display: block; margin-bottom: 4px;">📄</span>
                            <span style="font-size: 12.5px; font-weight: 700; color: var(--primary);">Choose File (PDF, DOCX, Images)</span>
                            <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Max 25MB • Circulars, policies, memos</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-create-notice-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary" style="font-weight: 700;">📢 Broadcast Notice</button>
            </div>
        </form>
    </div>
</div>

<!-- 4. Edit Payroll Item Modal (Admin Only) -->
<div id="hr-edit-payroll-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 class="modal-title">💰 Edit Payroll Adjustments</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-edit-payroll-modal')">&times;</button>
        </div>
        <form id="hr-edit-payroll-form" onsubmit="handleSavePayrollItemSubmit(event)">
            <input type="hidden" id="hr-pay-emp-id">
            <input type="hidden" id="hr-pay-month">
            <div class="modal-body">
                <div style="padding: 10px; background: var(--bg-card-elevated); border-radius: var(--radius-md); margin-bottom: 14px;">
                    <div id="hr-pay-emp-name-display" style="font-weight: 700; font-size: 14px;">Employee Name</div>
                    <div id="hr-pay-month-display" style="font-size: 12px; color: var(--primary); font-weight: 600;">Month: 2026-09</div>
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label">Basic Salary (PKR)</label>
                    <input type="number" step="any" min="0" id="hr-pay-basic-salary" class="input-control" style="width: 100%; font-weight: 700;" required oninput="calculateModalNetSalary()">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group">
                        <label class="form-label">Bonus (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-pay-bonus" class="input-control" value="0.00" style="width: 100%; color: #10b981; font-weight: 700;" oninput="calculateModalNetSalary()">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size: 11px;">Bonus Reason</label>
                        <input type="text" id="hr-pay-bonus-reason" class="input-control" placeholder="e.g. Performance / Overtime" style="width: 100%;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group">
                        <label class="form-label">Deductions / Loans (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-pay-deductions" class="input-control" value="0.00" style="width: 100%; color: #ef4444; font-weight: 700;" oninput="calculateModalNetSalary()">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size: 11px;">Deduction Reason</label>
                        <input type="text" id="hr-pay-deduction-reason" class="input-control" placeholder="e.g. Loan repayment" style="width: 100%;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group">
                        <label class="form-label" style="color: #ef4444;">⚠️ Disciplinary Fines (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-pay-fines" class="input-control" value="0.00" style="width: 100%; color: #ef4444; font-weight: 700; border-color: rgba(239, 68, 68, 0.4);" oninput="calculateModalNetSalary()">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size: 11px; color: #ef4444;">Fine Reason / Notes</label>
                        <input type="text" id="hr-pay-fine-reason" class="input-control" placeholder="e.g. Late Arrival / Violation" style="width: 100%;">
                    </div>
                </div>

                <div style="padding: 10px 14px; background: rgba(16, 185, 129, 0.1); border-radius: var(--radius-sm); border: 1px solid rgba(16, 185, 129, 0.3); margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 13px; font-weight: 700; color: var(--text-main);">Computed Net Pay:</span>
                    <span id="hr-pay-net-salary-display" style="font-size: 16px; font-weight: 800; color: #10b981;">PKR 0.00</span>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                    <div class="form-group">
                        <label class="form-label">Payment Status</label>
                        <select id="hr-pay-status" class="input-control" style="width: 100%; font-weight: 600;">
                            <option value="draft">Draft</option>
                            <option value="approved">Approved</option>
                            <option value="paid">Paid</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Payment Method</label>
                        <input type="text" id="hr-pay-method" class="input-control" value="Bank Transfer" style="width: 100%;">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-edit-payroll-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary">💾 Save Payroll Item</button>
            </div>
        </form>
    </div>
</div>

<!-- 5. Issue Disciplinary Fine Modal -->
<div id="hr-issue-fine-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 class="modal-title">⚠️ Issue Direct Fine</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-issue-fine-modal')">&times;</button>
        </div>
        <form id="hr-issue-fine-form" onsubmit="handleIssueFineSubmit(event)">
            <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-fine-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-fine-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-fine-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrFineEmpDropdown()">
                                <span id="hr-fine-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-fine-form-emp-id" value="">

                            <div id="hr-fine-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-fine-emp-search-input" class="input-control" placeholder="🔍 Search by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrFineEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-fine-emp-dropdown-list" style="max-height: 210px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Incident Date</label>
                        <input type="date" id="hr-fine-form-date" class="input-control" style="width: 100%;" required onchange="updateFineFormSalaryMonth()">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Payroll Deduction Month</label>
                        <input type="month" id="hr-fine-form-month" class="input-control" style="width: 100%; font-weight: 700;" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Violation Category</label>
                        <select id="hr-fine-form-category" class="input-control" style="width: 100%; font-weight: 600;" required>
                            <option value="late_arrival">⏱️ Late Arrival</option>
                            <option value="unauthorized_absence">🚫 Unauthorized Absence</option>
                            <option value="sop_violation" selected>⚠️ Policy / SOP Breach</option>
                            <option value="negligence">⚠️ Negligence / Damage</option>
                            <option value="misconduct">🛑 Misconduct</option>
                            <option value="other">📝 Other Reason</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Fine Amount (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-fine-form-amount" class="input-control" placeholder="e.g. 1000" style="width: 100%; font-weight: 700; color: #dc2626;" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 6px;">
                    <label class="form-label" style="font-weight: 700;">Reason &amp; Incident Details</label>
                    <textarea id="hr-fine-form-reason" class="input-control" rows="3" placeholder="Explain the exact incident, policy breach, or disciplinary reason..." style="width: 100%; resize: vertical;" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-issue-fine-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: #dc2626; border-color: #dc2626;">⚠️ Issue Fine</button>
            </div>
        </form>
    </div>
</div>

<!-- 6. Add Fuel, Travel, CTS Food & Allowance Modal -->
<div id="hr-add-claim-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 520px;">
        <div class="modal-header">
            <h3 class="modal-title" id="hr-claim-modal-title">⛽ Add Allowance / CTS Food Bill</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-add-claim-modal')">&times;</button>
        </div>
        <form id="hr-add-claim-form" onsubmit="handleSaveClaimSubmit(event)">
            <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
                <div class="form-group" id="hr-claim-form-emp-wrapper" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-claim-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-claim-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-claim-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrClaimEmpDropdown()">
                                <span id="hr-claim-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-claim-form-emp-id" value="">

                            <div id="hr-claim-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-claim-emp-search-input" class="input-control" placeholder="🔍 Search by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrClaimEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-claim-emp-dropdown-list" style="max-height: 210px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Category</label>
                        <select id="hr-claim-form-type" class="input-control" style="width: 100%; font-weight: 600;" required onchange="updateClaimPayrollImpactHint()">
                            <option value="fuel" selected>⛽ Fuel / Mileage</option>
                            <option value="travel">✈️ Travel / Trip</option>
                            <option value="mobile">📱 Mobile / Internet</option>
                            <option value="food_bills">🍽️ Food Bill (CTS)</option>
                            <option value="incentive" class="admin-only">🏆 Performance Incentive</option>
                            <option value="bonus" class="admin-only">🎁 Special Bonus</option>
                            <option value="other">📝 Other Allowance</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Amount (PKR)</label>
                        <input type="number" step="any" min="0" id="hr-claim-form-amount" class="input-control" placeholder="e.g. 5000" style="width: 100%; font-weight: 700; color: #059669;" required>
                    </div>
                </div>

                <div id="hr-claim-payroll-impact-hint" style="padding: 8px 12px; border-radius: var(--radius-sm); background: rgba(16, 185, 129, 0.07); border: 1px solid rgba(16, 185, 129, 0.22); font-size: 11.5px; font-weight: 600; color: #047857; margin-bottom: 12px;">
                    ➕ <b>Payroll Addition:</b> Once approved, this amount adds automatically to the selected month's salary.
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Expense / Bill Date</label>
                        <input type="date" id="hr-claim-form-date" class="input-control" style="width: 100%;" required onchange="updateClaimFormSalaryMonth()">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Salary Month</label>
                        <input type="month" id="hr-claim-form-month" class="input-control" style="width: 100%; font-weight: 700;" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Receipt / Bill # / Route (Optional)</label>
                    <input type="text" id="hr-claim-form-receipt" class="input-control" placeholder="e.g. Slip #9821 / Canteen CTS / Lahore-Isb route" style="width: 100%;">
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label class="form-label" style="font-weight: 700;">Details / Remarks</label>
                    <textarea id="hr-claim-form-reason" class="input-control" rows="2" placeholder="Briefly describe the bill, trip, or allowance..." style="width: 100%; resize: vertical;" required></textarea>
                </div>

                <div class="admin-only" id="hr-claim-form-auto-approve-wrapper" style="margin-bottom: 4px;">
                    <label style="font-size: 12.5px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: var(--text-main);">
                        <input type="checkbox" id="hr-claim-form-auto-approve" value="1" checked>
                        <b>Directly approve &amp; sync to Payroll</b>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-add-claim-modal')">Cancel</button>
                <button type="submit" id="hr-claim-modal-submit-btn" class="btn btn-primary">💾 Save &amp; Sync</button>
            </div>
        </form>
    </div>
</div>

<!-- 6. Printable Pay Slip Modal -->
<div id="hr-payslip-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 650px;">
        <div class="modal-header">
            <h3 class="modal-title">📄 Official Salary Slip</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-payslip-modal')">&times;</button>
        </div>
        <div class="modal-body" id="hr-payslip-content" style="background: #ffffff; color: #0f172a; padding: 25px; border-radius: 8px;">
            <!-- Rendered Dynamically -->
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('hr-payslip-modal')">Close</button>
            <button type="button" class="btn btn-primary" onclick="printPaySlip()">🖨️ Print Slip</button>
        </div>
    </div>
</div>

<!-- ================= 7. SHOW CAUSE NOTICE MODALS ================= -->

<!-- Modal A: Issue Show Cause Notice Modal -->
<div id="hr-issue-showcause-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 540px;">
        <div class="modal-header">
            <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">📜 Issue Show Cause Notice</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-issue-showcause-modal')">&times;</button>
        </div>
        <form id="hr-issue-showcause-form" onsubmit="handleIssueShowCauseSubmit(event)">
            <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Employee</label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div id="hr-sc-emp-avatar" class="admin-inspector-avatar" style="width: 38px; height: 38px; font-size: 15px; flex-shrink: 0;">👤</div>
                        <div class="searchable-dropdown-wrapper" id="hr-sc-emp-search-wrapper" style="position: relative; flex: 1;">
                            <button type="button" id="hr-sc-emp-dropdown-btn" class="input-control" style="font-weight: 700; font-size: 13px; padding: 8px 12px; width: 100%; background: var(--bg-card); cursor: pointer; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left;" onclick="toggleHrScEmpDropdown()">
                                <span id="hr-sc-emp-selected-name" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">-- Select Employee --</span>
                                <span style="font-size: 10px; color: var(--text-muted); flex-shrink: 0;">▼</span>
                            </button>
                            <input type="hidden" id="hr-sc-form-emp-id" value="">

                            <div id="hr-sc-emp-dropdown-menu" class="searchable-dropdown-menu" style="display: none; position: absolute; top: calc(100% + 6px); left: 0; right: 0; background: var(--bg-card-elevated, var(--bg-card)); border: 1px solid var(--border-color); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); z-index: 1060; padding: 8px; text-align: left;">
                                <div style="padding-bottom: 6px; border-bottom: 1px solid var(--border-color); margin-bottom: 6px;">
                                    <input type="text" id="hr-sc-emp-search-input" class="input-control" placeholder="🔍 Search by Name, Code (DP-025), Dept..." style="width: 100%; padding: 6px 10px; font-size: 12.5px;" oninput="filterHrScEmpDropdown(this.value)" autocomplete="off">
                                </div>
                                <div id="hr-sc-emp-dropdown-list" style="max-height: 210px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Notice Date</label>
                        <input type="date" id="hr-sc-form-notice-date" class="input-control" style="width: 100%;" required>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Incident Date</label>
                        <input type="date" id="hr-sc-form-incident-date" class="input-control" style="width: 100%; font-weight: 600;" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Violation Category</label>
                        <select id="hr-sc-form-category" class="input-control" style="width: 100%; font-weight: 600;" required>
                            <option value="late_arrival">⏱️ Late Arrival</option>
                            <option value="unauthorized_absence">🚫 Unauthorized Absence</option>
                            <option value="sop_violation" selected>⚠️ Policy / SOP Breach</option>
                            <option value="negligence">⚠️ Negligence / Damage</option>
                            <option value="misconduct">🛑 Misconduct</option>
                            <option value="other">📝 Other Incident</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Reply Deadline</label>
                        <input type="date" id="hr-sc-form-deadline" class="input-control" style="width: 100%; font-weight: 600;" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Subject / Allegation Title</label>
                    <input type="text" id="hr-sc-form-title" class="input-control" placeholder="e.g. Explanation called regarding unannounced absence" style="width: 100%; font-weight: 600;" required>
                </div>

                <div class="form-group" style="margin-bottom: 6px;">
                    <label class="form-label" style="font-weight: 700;">Allegation &amp; Incident Details</label>
                    <textarea id="hr-sc-form-details" class="input-control" rows="3" placeholder="Detail the specific incident, policy breach, or negligence..." style="width: 100%; resize: vertical;" required></textarea>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">💡 Paragraphs are preserved. Use <b>**bold**</b> for emphasis.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-issue-showcause-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: #d97706; border-color: #d97706;">📜 Issue Notice</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal B: Submit Employee Response / Explanation Modal -->
<div id="hr-reply-showcause-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 560px;">
        <div class="modal-header">
            <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">✍️ Submit Show Cause Explanation</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-reply-showcause-modal')">&times;</button>
        </div>
        <form id="hr-reply-showcause-form" onsubmit="handleSubmitShowCauseReply(event)">
            <input type="hidden" id="hr-reply-sc-notice-id" value="">
            <div class="modal-body" style="max-height: 75vh; overflow-y: auto;">
                <!-- Summary of Allegation -->
                <div id="hr-reply-sc-summary-box" style="background: rgba(245, 158, 11, 0.06); border: 1px solid rgba(245, 158, 11, 0.22); border-radius: var(--radius-md); padding: 11px 13px; margin-bottom: 13px;">
                    <!-- Rendered Dynamically -->
                </div>

                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 700;">Employee Explanation / Justification *</label>
                    <textarea id="hr-reply-sc-text" class="input-control" rows="4" placeholder="State your clarification, circumstances, evidence, or defense..." style="width: 100%; resize: vertical;" required></textarea>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">💡 Paragraphs are preserved. Use <b>**bold**</b> for emphasis.</div>
                </div>

                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" style="font-weight: 700;">Supporting Evidence / Attachment (Optional)</label>
                    <input type="file" id="hr-reply-sc-file" class="input-control" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt" style="width: 100%; padding: 6px;">
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 3px;">Medical certificate, screenshot, gate pass, or signed letter (Max 20MB).</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-reply-showcause-modal')">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: #2563eb; border-color: #2563eb;">📤 Submit Explanation</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal C: Review & Disciplinary Decision Modal -->
<div id="hr-decide-showcause-modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 580px;">
        <div class="modal-header">
            <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">⚖️ Review &amp; Disciplinary Decision</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-decide-showcause-modal')">&times;</button>
        </div>
        <form id="hr-decide-showcause-form" onsubmit="handleShowCauseDecisionSubmit(event)">
            <input type="hidden" id="hr-decide-sc-notice-id" value="">
            <div class="modal-body" style="max-height: 75vh; overflow-y: auto;">
                <!-- Case Summary Review Box -->
                <div id="hr-decide-sc-summary-box" style="background: var(--bg-card-elevated); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 11px 13px; margin-bottom: 13px;">
                    <!-- Rendered Dynamically -->
                </div>

                <!-- Decision Toggle -->
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 800; font-size: 12px;">Management Inquiry Findings *</label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 6px;">
                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 9px 11px; background: rgba(16, 185, 129, 0.07); border: 1.5px solid rgba(16, 185, 129, 0.45); border-radius: var(--radius-md); cursor: pointer;">
                            <input type="radio" name="hr_sc_decision" value="satisfied" checked onchange="toggleDecisionFineInputs()" style="margin-top: 2px;">
                            <div>
                                <b style="color: #059669; font-size: 12.5px;">✅ Accept Explanation</b>
                                <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">Close inquiry with no fine penalty.</div>
                            </div>
                        </label>

                        <label style="display: flex; align-items: flex-start; gap: 8px; padding: 9px 11px; background: rgba(239, 68, 68, 0.06); border: 1.5px solid rgba(239, 68, 68, 0.45); border-radius: var(--radius-md); cursor: pointer;">
                            <input type="radio" name="hr_sc_decision" value="fine_issued" onchange="toggleDecisionFineInputs()" style="margin-top: 2px;">
                            <div>
                                <b style="color: #dc2626; font-size: 12.5px;">⚖️ Impose Fine</b>
                                <div style="font-size: 11px; color: var(--text-muted); margin-top: 1px;">Reject reply and deduct fine in payroll.</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Conditional Fine Imposition Section -->
                <div id="hr-decide-sc-fine-section" style="display: none; background: rgba(239, 68, 68, 0.04); border: 1px dashed rgba(239, 68, 68, 0.4); border-radius: var(--radius-md); padding: 12px; margin-bottom: 12px;">
                    <div style="font-size: 11px; font-weight: 800; color: #dc2626; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 8px;">
                        ⚠️ Payroll Fine Deduction Details
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" style="font-weight: 700;">Fine Amount (PKR) *</label>
                            <input type="number" step="any" min="0" id="hr-decide-sc-fine-amount" class="input-control" placeholder="e.g. 1500" style="width: 100%; font-weight: 800; color: #dc2626;">
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label class="form-label" style="font-weight: 700;">Deduction Month *</label>
                            <input type="month" id="hr-decide-sc-fine-month" class="input-control" style="width: 100%; font-weight: 600;" value="<?php echo date('Y-m'); ?>">
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-weight: 700;">Category</label>
                        <select id="hr-decide-sc-fine-cat" class="input-control" style="width: 100%; font-weight: 600;">
                            <option value="late_arrival">⏱️ Late Arrival</option>
                            <option value="unauthorized_absence">🚫 Unauthorized Absence</option>
                            <option value="sop_violation" selected>⚠️ Policy / SOP Breach</option>
                            <option value="negligence">⚠️ Negligence / Damage</option>
                            <option value="misconduct">🛑 Misconduct</option>
                            <option value="other">📝 Other</option>
                        </select>
                    </div>
                </div>

                <!-- Final Decision Remarks -->
                <div class="form-group" style="margin-bottom: 4px;">
                    <label class="form-label" style="font-weight: 700;">Official Decision Remarks</label>
                    <textarea id="hr-decide-sc-remarks" class="input-control" rows="2" placeholder="State findings, warning issued, or grounds for fine..." style="width: 100%; resize: vertical;"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('hr-decide-showcause-modal')">Cancel</button>
                <button type="submit" id="hr-decide-sc-submit-btn" class="btn btn-primary" style="background: #10b981; border-color: #10b981;">
                    ✅ Confirm Decision
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal D: View Full Show Cause Inquiry Record -->
<div id="hr-view-showcause-modal" class="modal-overlay">
    <div class="modal-card modal-card-lg" style="max-width: 640px;">
        <div class="modal-header">
            <h3 class="modal-title" style="display: flex; align-items: center; gap: 8px;">📜 Show Cause Inquiry Record</h3>
            <button type="button" class="modal-close" onclick="closeModal('hr-view-showcause-modal')">&times;</button>
        </div>
        <div class="modal-body" id="hr-view-showcause-content" style="padding: 18px 20px; max-height: 75vh; overflow-y: auto;">
            <!-- Rendered Dynamically -->
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('hr-view-showcause-modal')">Close</button>
            <button type="button" class="btn btn-primary" onclick="printShowCauseRecord()">🖨️ Print Inquiry Summary</button>
        </div>
    </div>
</div>

