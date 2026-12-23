<?php
/**
 * Tab / View: Fresh Programs & TV Production Pipeline
 * Unified Single Screen: Pre-Production (6) -> Shoot (1) -> Post-Production (6) -> Digital Clips/Reels
 */
$userRolePg = strtolower($authUser['role'] ?? '');
$isHodFresh = in_array($userRolePg, ['hod', 'deputy_hod', 'super_admin', 'admin', 'manager']);
$currentEmpId = (int)($authUser['id'] ?? 0);
?>
<section id="tab-fresh-programs" class="tab-section active">
    <!-- Hero Header Card -->
    <div class="worksheet-card" style="margin-bottom: 16px; border-top: 4px solid #10b981; padding: 16px 20px;">
        <div class="card-header-flex" style="flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between;">
            <div class="card-title-group">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 42px; height: 42px; border-radius: 12px; background: linear-gradient(135deg, rgba(16, 185, 129, 0.15), rgba(5, 150, 105, 0.25)); display: flex; align-items: center; justify-content: center; font-size: 21px; color: #10b981;">
                        🎬
                    </div>
                    <div>
                        <h2 style="font-size: 18px; font-weight: 800; color: var(--text-main); margin: 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            Fresh Programs &amp; Production Pipeline
                            <span style="font-size: 10.5px; font-weight: 700; background: rgba(16, 185, 129, 0.14); color: #059669; padding: 2px 9px; border-radius: 20px; text-transform: uppercase;">Pre-Prod • Shoot • Post • Digital</span>
                        </h2>
                        <p style="font-size: 12px; color: var(--text-muted); margin: 2px 0 0 0;">
                            Track every episode across 13 production stages, per-stage chat &amp; voice notes, automatic timeline, and Digital clips/reels.
                        </p>
                    </div>
                </div>
            </div>

            <div class="controls-group" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <?php if ($isHodFresh): ?>
                <button type="button" class="btn btn-primary" onclick="openAssignProgramModal()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; font-weight: 700; padding: 8px 15px; border-radius: 8px; font-size: 12.5px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.25);">
                    <span>➕</span> Add Program
                </button>
                <button type="button" class="btn btn-outline" onclick="triggerWeekRollover()" style="padding: 8px 13px; border-radius: 8px; font-size: 12.5px; font-weight: 700; color: #0284c7; border-color: rgba(2, 132, 199, 0.4); display: inline-flex; align-items: center; gap: 6px;" title="Roll over current week programs to next week with incremented episode numbers">
                    <span>🔁</span> Auto-Advance Week
                </button>
                <?php endif; ?>
                <button type="button" class="btn btn-outline" onclick="loadFreshPrograms(true)" style="padding: 8px 13px; border-radius: 8px; font-size: 12.5px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                    <span>🔄</span> Refresh
                </button>
            </div>
        </div>

        <!-- Pipeline KPI Cards -->
        <style>
            .fresh-kpi-card {
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                border-radius: var(--radius-md);
                padding: 11px 14px;
                cursor: pointer;
                transition: all 0.18s ease;
            }
            .fresh-kpi-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            }
            .fresh-kpi-card.active-card {
                box-shadow: 0 0 0 2px var(--primary, #10b981), 0 4px 14px rgba(16, 185, 129, 0.22) !important;
                transform: translateY(-2px);
            }
            .week-section-header {
                background: #ecfdf5 !important;
                color: #065f46 !important;
                padding: 9px 14px;
                font-weight: 800;
                font-size: 12.5px;
                letter-spacing: 0.7px;
                text-transform: uppercase;
                border-left: 5px solid #10b981 !important;
                border-top: 1px solid #d1fae5;
                border-bottom: 1px solid #d1fae5;
            }
            [data-theme="dark"] .week-section-header {
                background: rgba(16, 185, 129, 0.15) !important;
                color: #6ee7b7 !important;
                border-top: 1px solid rgba(16, 185, 129, 0.25);
                border-bottom: 1px solid rgba(16, 185, 129, 0.25);
            }
            .fresh-table-scroll {
                overflow-x: auto;
                scrollbar-width: thin;
                scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
                border-radius: 8px;
                border: 1px solid var(--border-color);
            }
            .fresh-table-scroll::-webkit-scrollbar {
                height: 7px;
            }
            .fresh-table-scroll::-webkit-scrollbar-track {
                background: transparent;
            }
            .fresh-table-scroll::-webkit-scrollbar-thumb {
                background: rgba(148, 163, 184, 0.45);
                border-radius: 99px;
            }
            .fresh-table-scroll::-webkit-scrollbar-thumb:hover {
                background: rgba(100, 116, 139, 0.65);
            }
            .fresh-prog-table {
                width: 100%;
                min-width: 880px;
                border-collapse: separate;
                border-spacing: 0;
                font-size: 12.5px;
            }
            .fresh-prog-table thead th {
                background: #1e3a5f;
                color: #ffffff;
                padding: 9px 11px;
                font-weight: 700;
                font-size: 11px;
                letter-spacing: 0.4px;
                text-transform: uppercase;
                white-space: nowrap;
            }
            .fresh-prog-table tbody tr.prog-data-row {
                transition: background 0.14s ease;
            }
            .fresh-prog-table tbody tr.prog-data-row td {
                padding: 9px 11px;
                border-bottom: 1px solid var(--border-color);
                vertical-align: middle;
                background: var(--bg-card);
            }
            .fresh-prog-table tbody tr.prog-data-row:hover td,
            .fresh-prog-table tbody tr.prog-data-row:hover td.col-sticky-prog {
                background: #f2fbf7;
            }
            [data-theme="dark"] .fresh-prog-table tbody tr.prog-data-row:hover td,
            [data-theme="dark"] .fresh-prog-table tbody tr.prog-data-row:hover td.col-sticky-prog {
                background: #152826;
            }
            .fresh-prog-table .col-sticky-prog {
                position: sticky;
                left: 0;
                z-index: 2;
                background: var(--bg-card);
                box-shadow: 2px 0 6px -2px rgba(0, 0, 0, 0.08);
            }
            .fresh-prog-table thead .col-sticky-prog {
                z-index: 4;
                background: #1e3a5f;
            }
            .fresh-filter-row {
                display: flex;
                gap: 7px;
                align-items: center;
                flex-wrap: nowrap;
                margin-bottom: 10px;
            }
            @media (max-width: 980px) {
                .fresh-filter-row { flex-wrap: wrap; }
            }
            .day-section-header {
                background: #f8fafc;
                border-left: 4px solid #3b82f6;
                padding: 6px 11px;
                font-weight: 800;
                font-size: 11px;
                color: #1e3a5f;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                border-bottom: 1px solid var(--border-color);
                position: sticky;
                left: 0;
                z-index: 2;
                white-space: nowrap;
            }
            .day-section-header-rest {
                background: #f8fafc;
                border-bottom: 1px solid var(--border-color);
            }
            [data-theme="dark"] .day-section-header {
                background: #162338;
                color: #93c5fd;
                border-left-color: #3b82f6;
            }
            [data-theme="dark"] .day-section-header-rest {
                background: #162338;
            }
            .region-badge {
                display: inline-flex;
                align-items: center;
                padding: 1px 7px;
                border-radius: 5px;
                font-size: 10px;
                font-weight: 800;
                letter-spacing: 0.4px;
            }
            .region-LHR { background: rgba(16, 185, 129, 0.14); color: #059669; border: 1px solid rgba(16, 185, 129, 0.3); }
            .region-KHI { background: rgba(59, 130, 246, 0.14); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.3); }
            .region-ISB { background: rgba(139, 92, 246, 0.14); color: #7c3aed; border: 1px solid rgba(139, 92, 246, 0.3); }
            .stage-progress-track {
                position: relative;
                width: 100%;
                height: 16px;
                background: rgba(148, 163, 184, 0.22);
                border-radius: 99px;
                overflow: hidden;
                margin-top: 6px;
            }
            .stage-progress-fill {
                height: 100%;
                border-radius: 99px;
                transition: width 0.25s ease;
            }
            .stage-progress-label {
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 10px;
                font-weight: 800;
                letter-spacing: 0.3px;
                pointer-events: none;
            }
            .btn-next-stage-quick {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                padding: 3px 9px;
                border-radius: 6px;
                font-size: 11px;
                font-weight: 700;
                border: 1px solid rgba(16, 185, 129, 0.45);
                background: rgba(16, 185, 129, 0.1);
                color: #059669;
                cursor: pointer;
                transition: all 0.15s ease;
                white-space: nowrap;
            }
            .btn-next-stage-quick:hover {
                background: #10b981;
                color: #ffffff;
                border-color: #10b981;
            }
            [data-theme="dark"] .btn-next-stage-quick {
                color: #6ee7b7;
                background: rgba(16, 185, 129, 0.16);
            }
            [data-theme="dark"] .btn-next-stage-quick:hover {
                background: #10b981;
                color: #ffffff;
            }

            /* === 2-Pane WhatsApp Production Workspace Modal === */
            .ws-modal-shell {
                max-width: 1140px;
                width: 96%;
                height: 82vh;
                max-height: 780px;
                display: flex;
                flex-direction: column;
                border-radius: 16px;
                overflow: hidden;
                box-shadow: 0 24px 60px rgba(0, 0, 0, 0.32);
                background: var(--bg-card);
                border: 1px solid var(--border-color);
            }
            .ws-modal-body {
                display: flex;
                flex: 1;
                min-height: 0;
                overflow: hidden;
            }
            .ws-stages-sidebar {
                width: 245px;
                flex-shrink: 0;
                border-right: 1px solid var(--border-color);
                background: var(--bg-card-elevated);
                overflow-y: auto;
                padding: 8px;
                display: flex;
                flex-direction: column;
                gap: 2px;
            }
            .ws-phase-heading {
                font-size: 9.5px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.7px;
                color: var(--text-muted);
                padding: 7px 8px 3px;
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            .ws-stage-item {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 6px 9px;
                border-radius: 8px;
                cursor: pointer;
                border: 1px solid transparent;
                transition: all 0.14s ease;
                text-align: left;
                width: 100%;
                background: transparent;
                color: var(--text-main);
            }
            .ws-stage-item:hover {
                background: rgba(16, 185, 129, 0.08);
            }
            .ws-stage-item.active {
                background: rgba(16, 185, 129, 0.14);
                border-color: rgba(16, 185, 129, 0.45);
                box-shadow: 0 1px 4px rgba(16, 185, 129, 0.12);
            }
            .ws-stage-dot {
                width: 19px;
                height: 19px;
                border-radius: 50%;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 10.5px;
                font-weight: 800;
                flex-shrink: 0;
            }
            .ws-stage-dot.st-pending { background: rgba(148, 163, 184, 0.18); color: var(--text-muted); }
            .ws-stage-dot.st-done { background: rgba(59, 130, 246, 0.16); color: #2563eb; }
            .ws-stage-dot.st-approved { background: #10b981; color: #ffffff; }
            .ws-stage-dot.st-revision { background: #ef4444; color: #ffffff; }

            .ws-chat-pane {
                flex: 1;
                display: flex;
                flex-direction: column;
                min-width: 0;
                min-height: 0;
                background: var(--bg-card);
            }
            .ws-stage-topbar {
                padding: 12px 18px;
                border-bottom: 1px solid var(--border-color);
                background: var(--bg-card);
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                flex-wrap: wrap;
                flex-shrink: 0;
            }
            .ws-pinned-content {
                padding: 10px 18px;
                border-bottom: 1px solid var(--border-color);
                background: rgba(16, 185, 129, 0.04);
                flex-shrink: 0;
            }
            .ws-chat-feed {
                flex: 1;
                overflow-y: auto;
                padding: 14px 18px;
                display: flex;
                flex-direction: column;
                gap: 10px;
                background-color: #efeae2;
                background-image: radial-gradient(rgba(0, 0, 0, 0.04) 1px, transparent 0);
                background-size: 18px 18px;
            }
            [data-theme="dark"] .ws-chat-feed {
                background-color: #0b141a;
                background-image: radial-gradient(rgba(255, 255, 255, 0.04) 1px, transparent 0);
            }
            .ws-msg-row {
                display: flex;
                flex-direction: column;
                max-width: 78%;
            }
            .ws-msg-row.mine {
                align-self: flex-end;
                align-items: flex-end;
            }
            .ws-msg-row.theirs {
                align-self: flex-start;
                align-items: flex-start;
            }
            .ws-msg-row.system {
                align-self: center;
                max-width: 88%;
                align-items: center;
            }
            .ws-system-pill {
                background: rgba(15, 23, 42, 0.08);
                color: #334155;
                font-size: 11px;
                font-weight: 700;
                padding: 4px 12px;
                border-radius: 99px;
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
            [data-theme="dark"] .ws-system-pill {
                background: rgba(255, 255, 255, 0.1);
                color: #cbd5e1;
            }
            .ws-bubble {
                padding: 8px 12px 6px;
                border-radius: 12px;
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
                position: relative;
                min-width: 145px;
                word-break: break-word;
            }
            .ws-bubble .ws-msg-del-btn {
                opacity: 0;
                transition: opacity 0.14s ease;
            }
            .ws-bubble:hover .ws-msg-del-btn {
                opacity: 0.7;
            }
            .ws-bubble .ws-msg-del-btn:hover {
                opacity: 1 !important;
            }
            .ws-date-divider {
                align-self: center;
                font-size: 10.5px;
                font-weight: 700;
                padding: 3px 11px;
                border-radius: 8px;
                background: rgba(255, 255, 255, 0.85);
                color: #475569;
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
                margin: 4px 0 2px;
            }
            [data-theme="dark"] .ws-date-divider {
                background: #182229;
                color: #94a3b8;
            }
            .ws-chat-textarea {
                flex: 1;
                min-height: 38px;
                max-height: 110px;
                resize: none;
                border-radius: 19px;
                padding: 8px 14px;
                font-size: 12.5px;
                line-height: 1.4;
                font-family: inherit;
                overflow-y: auto;
            }
            .ws-msg-row.mine .ws-bubble {
                background: #d9fdd3;
                color: #111b21;
                border-top-right-radius: 3px;
            }
            [data-theme="dark"] .ws-msg-row.mine .ws-bubble {
                background: #005c4b;
                color: #e9edef;
            }
            .ws-msg-row.theirs .ws-bubble {
                background: #ffffff;
                color: #111b21;
                border-top-left-radius: 3px;
            }
            [data-theme="dark"] .ws-msg-row.theirs .ws-bubble {
                background: #202c33;
                color: #e9edef;
            }
            .ws-composer {
                padding: 10px 14px;
                border-top: 1px solid var(--border-color);
                background: var(--bg-card-elevated);
                display: flex;
                align-items: center;
                gap: 8px;
                flex-shrink: 0;
            }
            .ws-rec-pulse {
                width: 10px;
                height: 10px;
                border-radius: 50%;
                background: #ef4444;
                animation: wsPulse 1s infinite;
            }
            @keyframes wsPulse {
                0%, 100% { opacity: 1; transform: scale(1); }
                50% { opacity: 0.4; transform: scale(1.25); }
            }
            .ws-view-tab {
                padding: 6px 13px;
                border-radius: 8px;
                border: 1px solid var(--border-color);
                background: var(--bg-card);
                color: var(--text-muted);
                font-size: 12px;
                font-weight: 700;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .ws-view-tab.active {
                background: #10b981;
                border-color: #10b981;
                color: #ffffff;
            }
            .ws-timeline-wrap {
                flex: 1;
                overflow-y: auto;
                padding: 18px 24px 24px;
                background: var(--bg-card);
            }
            /* Executive Snake / S-Curve Process Timeline */
            .snake-tl-board {
                position: relative;
                max-width: 1020px;
                margin: 0 auto;
                padding: 6px 34px 10px;
            }
            .snake-tl-row {
                position: relative;
                display: grid;
                grid-template-columns: repeat(5, 1fr);
                gap: 0;
                margin-bottom: 26px;
            }
            .snake-tl-row:last-child {
                margin-bottom: 0;
            }
            .snake-turn-right {
                position: absolute;
                right: -34px;
                top: 34px;
                width: 34px;
                height: calc(100% + 26px);
                pointer-events: none;
                overflow: visible;
                z-index: 1;
            }
            .snake-turn-left {
                position: absolute;
                left: -34px;
                top: 34px;
                width: 34px;
                height: calc(100% + 26px);
                pointer-events: none;
                overflow: visible;
                z-index: 1;
            }
            .snake-node {
                position: relative;
                display: flex;
                flex-direction: column;
                align-items: center;
                padding: 0 7px;
                cursor: pointer;
            }
            .snake-node-date {
                font-size: 11px;
                font-weight: 800;
                color: var(--text-main);
                margin-bottom: 6px;
                height: 16px;
                white-space: nowrap;
            }
            .snake-node-date.muted {
                color: var(--text-muted);
                font-weight: 600;
                opacity: 0.65;
            }
            .snake-node-track {
                position: relative;
                width: calc(100% + 14px);
                margin: 0 -7px;
                height: 28px;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .snake-line-left,
            .snake-line-right {
                position: absolute;
                top: 50%;
                height: 2px;
                background: #cbd5e1;
                transform: translateY(-50%);
                z-index: 1;
            }
            [data-theme="dark"] .snake-line-left,
            [data-theme="dark"] .snake-line-right {
                background: #334155;
            }
            .snake-line-left { left: 0; right: 50%; }
            .snake-line-right { left: 50%; right: 0; }
            .snake-line-done {
                background: #10b981 !important;
            }
            .snake-arrow-r::after {
                content: '▸';
                position: absolute;
                right: 12px;
                top: 50%;
                transform: translateY(-52%);
                font-size: 11px;
                color: #64748b;
                z-index: 2;
            }
            .snake-arrow-l::before {
                content: '◂';
                position: absolute;
                left: 12px;
                top: 50%;
                transform: translateY(-52%);
                font-size: 11px;
                color: #64748b;
                z-index: 2;
            }
            .snake-ring {
                position: relative;
                z-index: 3;
                width: 28px;
                height: 28px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 11px;
                font-weight: 800;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
                transition: transform 0.15s ease;
            }
            .snake-node:hover .snake-ring {
                transform: scale(1.12);
            }
            .snake-ring-core {
                width: 12px;
                height: 12px;
                border-radius: 50%;
                background: #0f172a;
                display: flex;
                align-items: center;
                justify-content: center;
                color: #ffffff;
                font-size: 8px;
            }
            .snake-stem {
                width: 2px;
                height: 16px;
                opacity: 0.7;
            }
            .snake-gap-pill {
                position: absolute;
                top: 48px;
                right: -14px;
                font-size: 9.5px;
                font-weight: 800;
                padding: 1px 6px;
                border-radius: 99px;
                background: var(--bg-card-elevated);
                border: 1px solid var(--border-color);
                color: var(--text-muted);
                z-index: 4;
                white-space: nowrap;
            }
            .snake-card {
                width: 100%;
                border-radius: 10px;
                padding: 8px 9px;
                background: var(--bg-card);
                border: 1.5px solid var(--border-color);
                text-align: center;
                transition: all 0.15s ease;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
            }
            .snake-node:hover .snake-card {
                transform: translateY(-2px);
                box-shadow: 0 6px 14px rgba(0, 0, 0, 0.09);
            }
            .snake-card-title {
                font-size: 11.5px;
                font-weight: 800;
                color: var(--text-main);
                line-height: 1.25;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .snake-card-sub {
                font-size: 10px;
                color: var(--text-muted);
                margin-top: 3px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .snake-status-chip {
                display: inline-block;
                margin-top: 4px;
                font-size: 9.5px;
                font-weight: 800;
                padding: 1px 7px;
                border-radius: 99px;
            }
            @media (max-width: 860px) {
                .snake-tl-board { padding: 6px 8px; }
                .snake-tl-row { grid-template-columns: repeat(2, 1fr); gap: 12px; }
                .snake-turn-right, .snake-turn-left, .snake-line-left, .snake-line-right, .snake-arrow-r::after, .snake-arrow-l::before { display: none; }
            }
            @media (max-width: 780px) {
                .ws-modal-body { flex-direction: column; }
                .ws-stages-sidebar { width: 100%; max-height: 170px; border-right: none; border-bottom: 1px solid var(--border-color); }
            }
        </style>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(135px, 1fr)); gap: 10px; margin-top: 15px;">
            <div id="card-kpi-total" class="fresh-kpi-card active-card" onclick="filterByPhaseKpi('all')" style="border-left: 4px solid #3b82f6;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">🎬 Total Programs</div>
                <div id="kpi-prog-total" style="font-size: 22px; font-weight: 800; color: #3b82f6; margin-top: 4px; line-height: 1;">0</div>
            </div>

            <div id="card-kpi-pre" class="fresh-kpi-card" onclick="filterByPhaseKpi('pre_production')" style="border-left: 4px solid #f59e0b;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">📝 Pre-Production</div>
                <div id="kpi-prog-pre" style="font-size: 22px; font-weight: 800; color: #f59e0b; margin-top: 4px; line-height: 1;">0</div>
            </div>

            <div id="card-kpi-shoot" class="fresh-kpi-card" onclick="filterByPhaseKpi('shoot')" style="border-left: 4px solid #ef4444;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">🎥 Shoot</div>
                <div id="kpi-prog-shoot" style="font-size: 22px; font-weight: 800; color: #ef4444; margin-top: 4px; line-height: 1;">0</div>
            </div>

            <div id="card-kpi-post" class="fresh-kpi-card" onclick="filterByPhaseKpi('post_production')" style="border-left: 4px solid #8b5cf6;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">✂️ Post-Production</div>
                <div id="kpi-prog-post" style="font-size: 22px; font-weight: 800; color: #8b5cf6; margin-top: 4px; line-height: 1;">0</div>
            </div>

            <div id="card-kpi-ready" class="fresh-kpi-card" onclick="filterByPhaseKpi('ready_digital')" style="border-left: 4px solid #10b981;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">📡 TX &amp; Digital</div>
                <div id="kpi-prog-ready" style="font-size: 22px; font-weight: 800; color: #10b981; margin-top: 4px; line-height: 1;">0</div>
            </div>

            <div class="fresh-kpi-card" style="border-left: 4px solid #ec4899; cursor: default;">
                <div style="font-size: 10.5px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.4px;">✂️ Clips / 📱 Reels</div>
                <div style="font-size: 20px; font-weight: 800; margin-top: 4px; line-height: 1; display: flex; align-items: baseline; gap: 6px;">
                    <span id="kpi-prog-clips" style="color: #ec4899;">0</span>
                    <span style="font-size: 13px; color: var(--text-muted); font-weight: 600;">/</span>
                    <span id="kpi-prog-reels" style="color: #06b6d4;">0</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Two-Column Interactive Layout -->
    <div style="display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap;">
        <!-- Left Sidebar: Interactive Month Calendar -->
        <div style="flex: 0 0 275px; width: 275px; display: flex; flex-direction: column; gap: 14px;">
            <div class="worksheet-card" style="padding: 15px; border-radius: var(--radius-md); background: var(--bg-card); border: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                    <button type="button" class="btn btn-outline" onclick="changeCalendarMonth(-1)" style="padding: 4px 8px; font-size: 11px; border-radius: 6px;" title="Previous Month">◀</button>
                    <span id="cal-month-title" style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">December 2026</span>
                    <button type="button" class="btn btn-outline" onclick="changeCalendarMonth(1)" style="padding: 4px 8px; font-size: 11px; border-radius: 6px;" title="Next Month">▶</button>
                </div>

                <div style="display: grid; grid-template-columns: repeat(7, 1fr); text-align: center; font-size: 10.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 6px;">
                    <div>Mo</div><div>Tu</div><div>We</div><div>Th</div><div>Fr</div><div>Sa</div><div>Su</div>
                </div>

                <div id="cal-days-grid" style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; text-align: center;"></div>

                <div style="display: flex; gap: 6px; margin-top: 12px;">
                    <button type="button" class="btn btn-outline" onclick="selectCalendarDate(getTodayDateStr())" style="flex: 1; padding: 6px 6px; font-size: 11px; font-weight: 700; border-radius: 6px; text-align: center;">Today</button>
                    <button type="button" class="btn btn-outline" onclick="selectCalendarMonth()" style="flex: 1; padding: 6px 6px; font-size: 11px; font-weight: 600; border-radius: 6px; text-align: center;">Month</button>
                    <button type="button" class="btn btn-outline" onclick="selectAllPrograms()" style="flex: 1; padding: 6px 6px; font-size: 11px; font-weight: 600; border-radius: 6px; text-align: center;">All Time</button>
                </div>
            </div>
        </div>

        <!-- Right Main Board: Unified Programs & Production Pipeline Table -->
        <div style="flex: 1; min-width: 600px; display: flex; flex-direction: column; gap: 14px;">
            <div class="worksheet-card" style="padding: 14px 16px; border-radius: var(--radius-md); background: var(--bg-card); border: 1px solid var(--border-color);">
                <!-- Single-Row Clean Filter Bar -->
                <div class="fresh-filter-row">
                    <input type="text" id="filter-search" class="input-control" placeholder="🔍 Search program, anchor, producer..." oninput="debounceSearch()" style="flex: 1; min-width: 145px; font-size: 12px; height: 34px; border-radius: 7px; padding: 5px 10px;">

                    <select id="filter-week" class="input-control" onchange="handleWeekDropdownChange(this.value)" style="font-size: 11.5px; height: 34px; border-radius: 7px; width: 158px; padding: 4px 7px; background: var(--bg-card); font-weight: 700; color: var(--text-main); flex-shrink: 0;"></select>

                    <select id="filter-region" class="input-control" onchange="loadFreshPrograms()" style="font-size: 11.5px; height: 34px; border-radius: 7px; width: 92px; padding: 4px 7px; background: var(--bg-card); font-weight: 600; flex-shrink: 0;">
                        <option value="all">All Cities</option>
                        <option value="LHR">LHR</option>
                        <option value="KHI">KHI</option>
                        <option value="ISB">ISB</option>
                    </select>

                    <select id="filter-phase" class="input-control" onchange="handlePhaseFilterChange(this.value)" style="font-size: 11.5px; height: 34px; border-radius: 7px; width: 126px; padding: 4px 7px; background: var(--bg-card); font-weight: 600; flex-shrink: 0;">
                        <option value="all">All Stages</option>
                        <option value="pre_production">Pre-Production</option>
                        <option value="shoot">Shoot</option>
                        <option value="post_production">Post-Production</option>
                        <option value="ready_digital">TX &amp; Digital</option>
                    </select>

                    <select id="filter-program" class="input-control" onchange="loadFreshPrograms()" style="font-size: 11.5px; height: 34px; border-radius: 7px; width: 126px; padding: 4px 7px; background: var(--bg-card); font-weight: 600; flex-shrink: 0;">
                        <option value="all">All Programs</option>
                    </select>
                </div>

                <!-- Executive Pipeline Table: Key Columns in Viewport + Sticky Program + Extra Columns on Smooth Scroll -->
                <div class="fresh-table-scroll">
                    <table class="fresh-prog-table">
                        <thead>
                            <tr>
                                <th class="col-sticky-prog" style="width: 1%; white-space: nowrap; text-align: left;">Program</th>
                                <th style="width: 1%; min-width: 215px; text-align: left;">Production Stage</th>
                                <th style="width: 1%; white-space: nowrap; text-align: left;">Anchor &amp; Producer</th>
                                <th style="width: 1%; white-space: nowrap; text-align: center;">Workspace</th>
                                <th style="width: 1%; white-space: nowrap; text-align: center;">Digital (Post-Edit)</th>
                                <th style="text-align: left; white-space: nowrap;">Air Date &amp; Notes</th>
                            </tr>
                        </thead>
                        <tbody id="fresh-programs-tbody">
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                    <div style="font-size: 24px; margin-bottom: 8px;">⏳</div>
                                    Loading fresh programs...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Modal: 2-Pane WhatsApp-Style Program Production Workspace (13 Stages + Chat + Voice + Auto Timeline) -->
<div id="modal-program-workspace" class="modal-overlay" style="display: none; z-index: 10300; align-items: center; justify-content: center; backdrop-filter: blur(3px);">
    <div class="ws-modal-shell">
        <!-- Workspace Header -->
        <div style="padding: 13px 18px; border-bottom: 1px solid var(--border-color); background: var(--bg-card-elevated); display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; flex-shrink: 0;">
            <div style="display: flex; align-items: center; gap: 11px; min-width: 0;">
                <div style="width: 38px; height: 38px; border-radius: 10px; background: linear-gradient(135deg, #10b981, #059669); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">🎬</div>
                <div style="min-width: 0;">
                    <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                        <h3 id="ws-prog-title" style="margin: 0; font-size: 15.5px; font-weight: 800; color: var(--text-main);">Program Name</h3>
                        <span id="ws-prog-ep" style="font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: rgba(59, 130, 246, 0.14); color: #2563eb;">Ep 1</span>
                        <span id="ws-prog-region" class="region-badge region-LHR">LHR</span>
                        <span id="ws-prog-format" style="font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 6px; background: var(--bg-card); border: 1px solid var(--border-color); color: var(--text-muted);">Studio</span>
                    </div>
                    <div id="ws-prog-people" style="font-size: 11.5px; color: var(--text-muted); margin-top: 3px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;"></div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap;">
                <span id="ws-prog-counter" style="font-size: 11.5px; font-weight: 800; padding: 4px 10px; border-radius: 99px; background: rgba(16, 185, 129, 0.14); color: #059669;">0/13 Done</span>
                <button type="button" id="ws-btn-tab-stages" class="ws-view-tab active" onclick="switchWorkspaceView('stages')">💬 Stages &amp; Chat</button>
                <button type="button" id="ws-btn-tab-timeline" class="ws-view-tab" onclick="switchWorkspaceView('timeline')">⏱️ Timeline</button>
                <div id="ws-prog-admin-actions" style="display: inline-flex; align-items: center; gap: 4px;"></div>
                <button type="button" onclick="closeProgramWorkspace()" style="background: transparent; border: none; font-size: 19px; cursor: pointer; color: var(--text-muted); padding: 4px 6px;">✕</button>
            </div>
        </div>

        <!-- View 1: 2-Pane Stages & WhatsApp Chat -->
        <div id="ws-view-stages" class="ws-modal-body">
            <!-- Left Pane: 13 Production Stages -->
            <div id="ws-stages-sidebar" class="ws-stages-sidebar"></div>

            <!-- Right Pane: Active Stage Details + WhatsApp Chat -->
            <div class="ws-chat-pane">
                <!-- Active Stage Topbar -->
                <div class="ws-stage-topbar">
                    <div style="min-width: 0;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span id="ws-active-stage-icon" style="font-size: 18px;">💡</span>
                            <h4 id="ws-active-stage-title" style="margin: 0; font-size: 14.5px; font-weight: 800; color: var(--text-main);">Topic</h4>
                            <span id="ws-active-stage-status" style="font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 99px;">Pending</span>
                        </div>
                        <div id="ws-active-stage-stamp" style="font-size: 11px; color: var(--text-muted); margin-top: 3px;">Not completed yet</div>
                    </div>
                    <div id="ws-active-stage-actions" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;"></div>
                </div>

                <!-- Legacy Pinned Note (shown only if stage already has old saved brief) -->
                <div id="ws-legacy-brief-bar" style="display: none; padding: 8px 18px; border-bottom: 1px solid var(--border-color); background: rgba(16, 185, 129, 0.05); font-size: 12px; color: var(--text-main); flex-shrink: 0;"></div>

                <!-- WhatsApp-Style Chat Feed (Topic, Research, Questions, Scripts, Voiceovers & Feedback) -->
                <div id="ws-stage-chat-feed" class="ws-chat-feed"></div>

                <!-- Bottom Composer Bar (Multiline Text + Attach File/Audio + Live Voice Recorder) -->
                <div id="ws-composer-normal" class="ws-composer" style="align-items: flex-end;">
                    <input type="file" id="ws-chat-file-input" style="display: none;" accept="audio/*,.webm,.ogg,.mp3,.m4a,.wav,.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt" onchange="handleStageFileSelected(this)">
                    <button type="button" id="ws-btn-attach" class="btn btn-outline" onclick="document.getElementById('ws-chat-file-input').click()" title="Attach audio, voiceover, PDF, script or image (max 5 MB)" style="padding: 7px 10px; height: 38px; border-radius: 50%; width: 38px; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">📎</button>
                    <textarea id="ws-chat-input" class="input-control ws-chat-textarea" rows="1" placeholder="Send topic, notes, or link... (Shift+Enter for new line)" oninput="autoGrowChatInput(this)" onkeydown="if(event.key==='Enter' && !event.shiftKey){ event.preventDefault(); sendStageTextMessage(); }"></textarea>
                    <button type="button" id="ws-btn-record" class="btn btn-outline" onclick="startVoiceRecording()" title="Record Voice Note (max 2 min)" style="padding: 7px 11px; border-radius: 50%; width: 38px; height: 38px; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; border-color: rgba(239, 68, 68, 0.4); color: #ef4444;">🎙️</button>
                    <button type="button" id="ws-btn-send" class="btn btn-primary" onclick="sendStageTextMessage()" style="padding: 7px 16px; height: 38px; border-radius: 20px; font-size: 12.5px; font-weight: 700; background: #10b981; border: none; flex-shrink: 0;">Send ➤</button>
                </div>

                <!-- Active Voice Recording Bar -->
                <div id="ws-composer-recording" class="ws-composer" style="display: none; background: rgba(239, 68, 68, 0.08); justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <span class="ws-rec-pulse"></span>
                        <span style="font-size: 12.5px; font-weight: 800; color: #dc2626;">Recording Voice Note</span>
                        <span id="ws-rec-timer" style="font-family: monospace; font-size: 13px; font-weight: 800; color: var(--text-main);">00:00</span>
                        <span style="font-size: 11px; color: var(--text-muted);">(Max 02:00)</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button type="button" class="btn btn-outline" onclick="cancelVoiceRecording()" style="padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 700; color: #dc2626; border-color: rgba(239, 68, 68, 0.4);">✕ Cancel</button>
                        <button type="button" class="btn btn-primary" onclick="stopAndSendVoiceRecording()" style="padding: 6px 15px; border-radius: 8px; font-size: 12px; font-weight: 700; background: #10b981; border: none;">➤ Send Voice</button>
                    </div>
                </div>

                <!-- Locked / Read-Only Notice -->
                <div id="ws-composer-locked" style="display: none; padding: 10px 16px; text-align: center; font-size: 12px; font-weight: 600; color: var(--text-muted); border-top: 1px solid var(--border-color); background: var(--bg-card-elevated);">
                    🔒 Read-only view for this episode.
                </div>
            </div>
        </div>

        <!-- View 2: Automatic Chronological Timeline -->
        <div id="ws-view-timeline" class="ws-timeline-wrap" style="display: none;"></div>
    </div>
</div>

<!-- Modal: View Program Instructions -->
<div id="modal-program-instructions" class="modal-overlay" style="display: none; z-index: 10250; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div class="modal-card" style="max-width: 500px; width: 92%; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 20px 40px rgba(0,0,0,0.25);">
        <div style="padding: 16px 22px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; background: var(--bg-card-elevated);">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 22px;">📝</span>
                <div>
                    <h3 id="instr-modal-title" style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main);">Program Instructions</h3>
                    <div id="instr-modal-subtitle" style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Episode # • Air Date</div>
                </div>
            </div>
            <button type="button" class="btn-modal-close" onclick="closeInstructionsModal()" style="background: transparent; border: none; font-size: 18px; cursor: pointer; color: var(--text-muted);">✕</button>
        </div>
        <div style="padding: 22px;">
            <div id="instr-modal-body" style="background: rgba(245, 158, 11, 0.08); border-left: 4px solid #f59e0b; border-radius: 6px; padding: 14px 16px; font-size: 13.5px; line-height: 1.5; color: var(--text-main); white-space: pre-wrap; word-break: break-word;"></div>
        </div>
        <div style="background: var(--bg-card-elevated); padding: 12px 22px; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
            <button type="button" class="btn btn-outline" onclick="closeInstructionsModal()" style="padding: 6px 18px; font-size: 12.5px; font-weight: 600; border-radius: 6px;">Close</button>
        </div>
    </div>
</div>

<!-- Popover Modal for Adding & Viewing Links (Clips / Reels) -->
<div id="fresh-prog-links-popover" class="modal-overlay" style="display: none; z-index: 10200; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div class="modal-card" style="max-width: 540px; width: 92%; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 20px 40px rgba(0,0,0,0.25);">
        <div style="padding: 16px 22px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; background: var(--bg-card-elevated);">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span id="popover-icon" style="font-size: 22px;">✂️</span>
                <div>
                    <h3 id="popover-title" style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main);">Clips for Program</h3>
                    <div id="popover-subtitle" style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Episode # • Air Date</div>
                </div>
            </div>
            <button type="button" class="btn-modal-close" onclick="closeLinksPopover()" style="background: transparent; border: none; font-size: 18px; cursor: pointer; color: var(--text-muted);">✕</button>
        </div>

        <div style="padding: 16px 22px; max-height: 290px; overflow-y: auto;">
            <div style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
                Saved Links (<span id="popover-links-count">0</span>)
            </div>
            <div id="popover-links-list" style="display: flex; flex-direction: column; gap: 8px;"></div>
        </div>

        <div id="popover-add-section" style="padding: 14px 22px 18px; border-top: 1px solid var(--border-color); background: var(--bg-card);">
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <input type="url" id="popover-link-url" class="input-control" placeholder="Paste YouTube, Drive, Facebook, or Instagram link..." style="font-size: 12.5px; height: 36px; border-radius: 6px;">
                <div style="display: flex; gap: 8px;">
                    <input type="text" id="popover-link-title" class="input-control" placeholder="Optional title or caption..." style="flex: 1; font-size: 12px; height: 34px; border-radius: 6px;">
                    <button type="button" class="btn btn-primary" onclick="submitNewLink()" style="padding: 6px 16px; font-size: 12.5px; font-weight: 700; border-radius: 6px; white-space: nowrap;">Save Link</button>
                </div>
            </div>
        </div>
        <div id="popover-locked-notice" style="display: none; padding: 12px 22px; background: rgba(239, 68, 68, 0.08); color: #dc2626; font-size: 12px; font-weight: 600; border-top: 1px solid rgba(239, 68, 68, 0.2); text-align: center;">
            🔒 Locked episode. Only HOD can modify links.
        </div>
    </div>
</div>

<!-- Modal: Add / Edit Fresh Program -->
<div id="modal-assign-fresh-program" class="modal-overlay" style="display: none; z-index: 10100;">
    <div class="modal-card" style="max-width: 620px; width: 94%; max-height: calc(100vh - 36px); display: flex; flex-direction: column; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 40px rgba(0,0,0,0.25); margin: auto;">
        <div class="modal-header" style="padding: 15px 22px; border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; background: var(--bg-card-elevated); flex-shrink: 0;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 21px;">🎬</span>
                <h3 id="modal-assign-title" style="margin: 0; font-size: 16px; font-weight: 800; color: var(--text-main);">Add Fresh Program</h3>
            </div>
            <button type="button" class="btn-modal-close" onclick="closeAssignProgramModal()" style="background: transparent; border: none; font-size: 18px; cursor: pointer; color: var(--text-muted);">✕</button>
        </div>

        <form id="form-assign-fresh-program" onsubmit="handleSaveProgram(event)" style="display: flex; flex-direction: column; flex: 1; min-height: 0; overflow: hidden; margin: 0;">
            <div class="modal-body" style="padding: 16px 22px; display: flex; flex-direction: column; gap: 12px; overflow-y: auto; flex: 1; min-height: 0;">
                <input type="hidden" id="assign-prog-id" value="">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">📅 Air Date *</label>
                        <input type="date" id="assign-prog-date" class="input-control" required style="width: 100%; font-size: 13px; height: 36px; border-radius: 6px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;"># Episode Number *</label>
                        <input type="text" id="assign-prog-episode" class="input-control" placeholder="e.g. Ep 12" required style="width: 100%; font-size: 13px; height: 36px; border-radius: 6px;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1.5fr 0.75fr 1fr; gap: 10px;">
                    <div class="staff-picker-wrap" id="program-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">📺 Program Name *</label>
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-name" class="input-control" placeholder="Search or add program..." autocomplete="off" required
                                onfocus="openProgramPicker()" oninput="filterProgramPicker(this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 28px;">
                            <button type="button" id="assign-prog-name-clear" onclick="clearProgramPicker()" title="Clear"
                                style="display: none; position: absolute; right: 6px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-name-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 35;"></div>
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🌍 Region</label>
                        <select id="assign-prog-region" class="input-control" style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; font-weight: 700;">
                            <option value="LHR">LHR</option>
                            <option value="KHI">KHI</option>
                            <option value="ISB">ISB</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎥 Format</label>
                        <select id="assign-prog-format" class="input-control" style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px;">
                            <option value="Studio">Studio</option>
                            <option value="Virtual Format">Virtual Format</option>
                            <option value="Outdoor">Outdoor</option>
                            <option value="Documentary">Documentary</option>
                            <option value="Hybrid">Hybrid</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="staff-picker-wrap" id="anchor-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎤 Program Anchor</label>
                        <input type="hidden" id="assign-prog-anchor" value="">
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-anchor-search" class="input-control" placeholder="Search anchor..." autocomplete="off"
                                onfocus="openStaffPicker('anchor')" oninput="filterStaffPicker('anchor', this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 28px;">
                            <button type="button" id="assign-prog-anchor-clear" onclick="clearStaffPicker('anchor')" title="Clear"
                                style="display: none; position: absolute; right: 6px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-anchor-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30;"></div>
                    </div>
                    <div class="staff-picker-wrap" id="producer-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎬 Program Producer</label>
                        <input type="hidden" id="assign-prog-producer" value="">
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-producer-search" class="input-control" placeholder="Search producer..." autocomplete="off"
                                onfocus="openStaffPicker('producer')" oninput="filterStaffPicker('producer', this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 28px;">
                            <button type="button" id="assign-prog-producer-clear" onclick="clearStaffPicker('producer')" title="Clear"
                                style="display: none; position: absolute; right: 6px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-producer-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30;"></div>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">👥 Digital Editors (Optional for Pre-Prod)</label>
                    <div id="assign-editors-container" style="max-height: 115px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 8px; padding: 7px; display: grid; grid-template-columns: 1fr 1fr; gap: 6px; background: var(--bg-card-elevated);"></div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🔗 Source / NAS Link</label>
                        <input type="text" id="assign-prog-source" class="input-control" placeholder="Drive, NAS, or Server path..." style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">📝 Notes / Instructions</label>
                        <input type="text" id="assign-prog-notes" class="input-control" placeholder="Quick instructions..." style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px;">
                    </div>
                </div>

                <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 8px; padding: 9px 12px; display: flex; align-items: center; gap: 9px;">
                    <input type="checkbox" id="assign-prog-recurring" checked style="width: 16px; height: 16px; cursor: pointer; accent-color: #10b981;">
                    <label for="assign-prog-recurring" style="font-size: 12.5px; font-weight: 700; color: var(--text-main); cursor: pointer; margin: 0;">
                        🔁 Weekly Standing Program (Auto-advance next week)
                    </label>
                </div>
            </div>

            <div class="modal-footer" style="padding: 12px 22px; border-top: 1px solid var(--border-color); background: var(--bg-card-elevated); display: flex; justify-content: flex-end; gap: 10px; flex-shrink: 0;">
                <button type="button" class="btn btn-outline" onclick="closeAssignProgramModal()" style="padding: 8px 18px; font-size: 13px; font-weight: 600; border-radius: 8px;">Cancel</button>
                <button type="submit" id="btn-save-assign" class="btn btn-primary" style="background: linear-gradient(135deg, #10b981, #059669); border: none; padding: 8px 22px; font-size: 13px; font-weight: 700; border-radius: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);">Save Program</button>
            </div>
        </form>
    </div>
</div>

<!-- Reusable Professional Confirmation / Prompt Modal (Replaces Native Browser confirm/prompt) -->
<div id="modal-fresh-dialog" class="modal-overlay" style="display: none; z-index: 10450; align-items: center; justify-content: center; backdrop-filter: blur(3px);">
    <div class="modal-card" style="max-width: 440px; width: 92%; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 24px 55px rgba(0,0,0,0.28); border: 1px solid var(--border-color);">
        <div style="padding: 16px 20px; border-bottom: 1px solid var(--border-color); background: var(--bg-card-elevated); display: flex; align-items: center; justify-content: space-between; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div id="fresh-dlg-icon" style="width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; background: rgba(16, 185, 129, 0.14); color: #059669;">🔁</div>
                <div>
                    <h3 id="fresh-dlg-title" style="margin: 0; font-size: 15px; font-weight: 800; color: var(--text-main);">Confirm Action</h3>
                    <div id="fresh-dlg-subtitle" style="font-size: 11px; color: var(--text-muted); margin-top: 1px; display: none;"></div>
                </div>
            </div>
            <button type="button" onclick="resolveFreshDialog(null)" style="background: transparent; border: none; font-size: 17px; cursor: pointer; color: var(--text-muted); padding: 2px 4px;">✕</button>
        </div>

        <div style="padding: 18px 20px; background: var(--bg-card);">
            <div id="fresh-dlg-message" style="font-size: 13px; line-height: 1.5; color: var(--text-main);"></div>
            <div id="fresh-dlg-highlight" style="display: none; margin-top: 12px; padding: 10px 12px; border-radius: 9px; background: var(--bg-card-elevated); border: 1px solid var(--border-color); font-size: 12px; color: var(--text-main);"></div>
            <div id="fresh-dlg-input-wrap" style="display: none; margin-top: 12px;">
                <textarea id="fresh-dlg-input" class="input-control" rows="2" placeholder="Optional note..." style="width: 100%; font-size: 12.5px; border-radius: 8px; resize: vertical;"></textarea>
            </div>
        </div>

        <div style="padding: 12px 20px; border-top: 1px solid var(--border-color); background: var(--bg-card-elevated); display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" id="fresh-dlg-cancel" class="btn btn-outline" onclick="resolveFreshDialog(null)" style="padding: 7px 16px; font-size: 12.5px; font-weight: 600; border-radius: 8px;">Cancel</button>
            <button type="button" id="fresh-dlg-confirm" class="btn btn-primary" onclick="confirmFreshDialog()" style="padding: 7px 18px; font-size: 12.5px; font-weight: 700; border-radius: 8px; border: none;">Confirm</button>
        </div>
    </div>
</div>
