<?php
/**
 * Tab / View: Fresh Programs & TV Production Pipeline
 * Unified Single Screen: Pre-Production (6) -> Shoot (1) -> Post-Production (6) -> Digital Clips/Reels
 */
$userRolePg = strtolower($authUser['role'] ?? '');
$isHodFresh = in_array($userRolePg, ['hod', 'deputy_hod', 'super_admin', 'admin', 'manager']);
$currentEmpId = (int)($authUser['id'] ?? 0);
?>
<section id="tab-fresh-programs" class="tab-section active fp-initial-loading">
    <!-- Hero Header Card -->
    <div class="worksheet-card" style="margin-bottom: 16px; border-top: 4px solid #10b981; padding: 16px 20px;">
        <div class="card-header-flex" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between;">
            <div class="card-title-group" style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 38px; height: 38px; border-radius: 10px; background: linear-gradient(135deg, rgba(16, 185, 129, 0.15), rgba(5, 150, 105, 0.25)); display: flex; align-items: center; justify-content: center; font-size: 19px; color: #10b981; flex-shrink: 0;">
                    🎬
                </div>
                <h2 style="font-size: 18px; font-weight: 800; color: var(--text-main); margin: 0;">
                    Fresh Programs &amp; Production Pipeline
                </h2>
            </div>

            <?php if ($isHodFresh): ?>
            <div class="controls-group" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <button type="button" class="btn btn-primary" onclick="openAssignProgramModal()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; font-weight: 700; padding: 8px 15px; border-radius: 8px; font-size: 12.5px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.25);">
                    <span>➕</span> Add Program
                </button>
                <button type="button" class="btn btn-outline" onclick="triggerWeekRollover()" style="padding: 8px 13px; border-radius: 8px; font-size: 12.5px; font-weight: 700; color: #0284c7; border-color: rgba(2, 132, 199, 0.4); display: inline-flex; align-items: center; gap: 6px;" title="Roll over current week programs to next week with incremented episode numbers">
                    <span>🔁</span> Auto-Advance Week
                </button>
            </div>
            <?php endif; ?>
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
            /* Fresh Programs Initial Shimmer Skeleton (zero fake-zero flash) */
            #tab-fresh-programs.fp-initial-loading .fresh-kpi-card > div:last-child,
            #tab-fresh-programs.fp-initial-loading .fresh-kpi-card > div:last-child span {
                color: transparent !important;
                user-select: none;
            }
            #tab-fresh-programs.fp-initial-loading .fresh-kpi-card > div:last-child {
                position: relative;
                width: 46px;
                height: 22px;
                border-radius: 6px;
                background: linear-gradient(90deg, rgba(148, 163, 184, 0.16) 25%, rgba(148, 163, 184, 0.32) 50%, rgba(148, 163, 184, 0.16) 75%);
                background-size: 200% 100%;
                animation: wsShimmerPulse 1.4s ease-in-out infinite;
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
                min-width: 150px;
                word-break: break-word;
            }
            .ws-msg-flash .ws-bubble {
                box-shadow: 0 0 0 2.5px #10b981, 0 4px 16px rgba(16, 185, 129, 0.32) !important;
                transition: box-shadow 0.3s ease;
            }
            .ws-bubble-menu-wrap {
                position: relative;
                flex-shrink: 0;
            }
            .ws-bubble-menu-btn {
                width: 22px;
                height: 22px;
                border-radius: 50%;
                border: none;
                background: transparent;
                color: inherit;
                opacity: 0.45;
                font-size: 12px;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 0;
                transition: all 0.14s ease;
            }
            .ws-bubble:hover .ws-bubble-menu-btn,
            .ws-bubble-menu-wrap.open .ws-bubble-menu-btn {
                opacity: 0.9;
                background: rgba(0, 0, 0, 0.06);
            }
            .ws-bubble-dropdown {
                display: none;
                position: absolute;
                top: calc(100% + 2px);
                right: 0;
                min-width: 118px;
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 9px;
                box-shadow: 0 10px 26px rgba(0, 0, 0, 0.22);
                padding: 4px;
                z-index: 40;
            }
            .ws-msg-row.theirs .ws-bubble-dropdown {
                right: auto;
                left: 0;
            }
            .ws-bubble-menu-wrap.open .ws-bubble-dropdown {
                display: flex;
                flex-direction: column;
                gap: 2px;
            }
            .ws-bubble-dropdown button {
                display: flex;
                align-items: center;
                gap: 7px;
                width: 100%;
                padding: 6px 9px;
                border: none;
                background: transparent;
                color: var(--text-main);
                font-size: 12px;
                font-weight: 600;
                border-radius: 6px;
                cursor: pointer;
                text-align: left;
                white-space: nowrap;
            }
            .ws-bubble-dropdown button:hover {
                background: var(--bg-card-elevated);
            }
            .ws-bubble-dropdown button.danger {
                color: #dc2626;
            }
            .ws-quote-box {
                border-left: 3px solid #10b981;
                background: rgba(0, 0, 0, 0.05);
                border-radius: 6px;
                padding: 5px 8px;
                margin: 3px 0 5px;
                cursor: pointer;
                font-size: 11.5px;
                line-height: 1.3;
            }
            [data-theme="dark"] .ws-quote-box {
                background: rgba(255, 255, 255, 0.08);
            }
            .ws-stage-unread-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: #10b981;
                flex-shrink: 0;
                box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2);
            }
            .ws-tick-btn {
                background: none;
                border: none;
                padding: 0 2px;
                margin-left: 3px;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: -1.5px;
                cursor: pointer;
                color: inherit;
                opacity: 0.72;
                vertical-align: middle;
                line-height: 1;
            }
            .ws-tick-btn:hover {
                opacity: 1;
            }
            .ws-tick-btn.ws-tick-all {
                color: #0284c7;
                opacity: 1;
            }
            [data-theme="dark"] .ws-tick-btn.ws-tick-all {
                color: #38bdf8;
            }
            .ws-mention-tag {
                display: inline;
                color: #0284c7;
                font-weight: 800;
                background: rgba(2, 132, 199, 0.1);
                padding: 0 4px;
                border-radius: 4px;
            }
            [data-theme="dark"] .ws-mention-tag {
                color: #7dd3fc;
                background: rgba(125, 211, 252, 0.14);
            }
            .ws-md-h {
                font-size: 14.5px;
                font-weight: 800;
                color: var(--text-main);
                line-height: 1.3;
                margin: 3px 0 4px;
                padding-bottom: 3px;
                border-bottom: 1px solid rgba(16, 185, 129, 0.25);
            }
            .ws-md-li {
                display: flex;
                align-items: flex-start;
                gap: 6px;
                padding-left: 2px;
                margin: 1px 0;
            }
            .ws-md-bullet {
                color: #059669;
                font-weight: 900;
                flex-shrink: 0;
            }
            .ws-md-code {
                background: rgba(15, 23, 42, 0.08);
                padding: 1px 5px;
                border-radius: 4px;
                font-family: 'JetBrains Mono', monospace;
                font-size: 11.5px;
            }
            .ws-fmt-bar {
                display: none;
                align-items: center;
                justify-content: space-between;
                gap: 6px;
                padding: 5px 12px;
                background: var(--bg-card-elevated);
                border-top: 1px solid var(--border-color);
            }
            .ws-fmt-bar.open {
                display: flex;
            }
            .ws-fmt-btn {
                min-width: 28px;
                height: 26px;
                padding: 0 7px;
                border-radius: 6px;
                border: 1px solid var(--border-color);
                background: var(--bg-card);
                color: var(--text-main);
                font-size: 12px;
                font-weight: 700;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                transition: background 0.12s ease, border-color 0.12s ease, color 0.12s ease;
            }
            .ws-fmt-btn:hover {
                border-color: #10b981;
                color: #059669;
                background: rgba(16, 185, 129, 0.08);
            }
            #ws-btn-fmt-toggle.active {
                background: rgba(16, 185, 129, 0.14);
                border-color: #10b981;
                color: #059669;
            }
            @media (max-width: 640px) {
                .ws-fmt-hint { display: none; }
            }
            .ws-composer-tray {
                position: relative;
                flex-shrink: 0;
                background: var(--bg-card-elevated);
            }
            .ws-reply-strip,
            .ws-attach-strip {
                display: none;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 7px 14px;
                border-top: 1px solid var(--border-color);
                background: var(--bg-card);
                font-size: 12px;
            }
            .ws-reply-strip-inner {
                border-left: 3px solid #10b981;
                padding-left: 8px;
                min-width: 0;
                flex: 1;
            }
            .ws-mention-popup {
                display: none;
                position: absolute;
                left: 12px;
                right: 12px;
                bottom: 100%;
                margin-bottom: 4px;
                max-width: 320px;
                max-height: 210px;
                overflow-y: auto;
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 10px;
                box-shadow: 0 12px 28px rgba(0, 0, 0, 0.22);
                padding: 4px;
                z-index: 50;
            }
            .ws-mention-item {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                padding: 7px 10px;
                border-radius: 7px;
                cursor: pointer;
                font-size: 12px;
            }
            .ws-mention-item:hover,
            .ws-mention-item.active {
                background: rgba(16, 185, 129, 0.12);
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
                height: 38px;
                min-height: 38px;
                max-height: 110px;
                resize: none;
                border-radius: 19px;
                padding: 8px 14px;
                font-size: 12.5px;
                line-height: 1.4;
                font-family: inherit;
                overflow-y: hidden;
                box-sizing: border-box;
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
            /* === Responsive Desktop + Native Mobile Layout === */
            .fp-kpi-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
                gap: 10px;
                margin-top: 15px;
            }
            .fp-main-layout {
                display: flex;
                gap: 16px;
                align-items: flex-start;
                flex-wrap: wrap;
            }
            .fp-cal-col {
                flex: 0 0 275px;
                width: 275px;
                display: flex;
                flex-direction: column;
                gap: 14px;
            }
            .fp-board-col {
                flex: 1;
                min-width: 0;
                display: flex;
                flex-direction: column;
                gap: 14px;
            }
            .fp-mobile-cal-btn {
                display: none;
            }
            .fp-mobile-cards {
                display: none;
            }
            .ws-mob-drawer-backdrop {
                display: none;
            }
            .ws-mob-stages-bar {
                display: none;
            }
            .ws-mobile-back-btn {
                display: none;
                align-items: center;
                gap: 4px;
                padding: 5px 10px;
                border-radius: 8px;
                border: 1px solid var(--border-color);
                background: var(--bg-card-elevated);
                color: var(--text-main);
                font-size: 12px;
                font-weight: 700;
                cursor: pointer;
                flex-shrink: 0;
            }
            .ws-info-wrap {
                position: relative;
                display: inline-flex;
                align-items: center;
            }
            .ws-info-btn {
                width: 24px;
                height: 24px;
                border-radius: 50%;
                border: 1px solid var(--border-color);
                background: var(--bg-card);
                color: var(--text-muted);
                font-size: 12px;
                font-weight: 800;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                transition: all 0.14s ease;
                padding: 0;
            }
            .ws-info-btn:hover,
            .ws-info-wrap.open .ws-info-btn {
                border-color: #10b981;
                color: #059669;
                background: rgba(16, 185, 129, 0.1);
            }
            .ws-info-popover {
                display: none;
                position: absolute;
                top: calc(100% + 8px);
                left: 0;
                width: 290px;
                max-width: 84vw;
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                box-shadow: 0 14px 36px rgba(0, 0, 0, 0.22);
                padding: 12px 14px;
                z-index: 60;
                font-size: 12px;
                color: var(--text-main);
            }
            .ws-info-wrap.open .ws-info-popover {
                display: block;
            }
            @media (hover: hover) {
                .ws-info-wrap:hover .ws-info-popover {
                    display: block;
                }
            }
            .ws-info-row {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 10px;
                padding: 5px 0;
                border-bottom: 1px solid var(--border-color);
            }
            .ws-info-row:last-child {
                border-bottom: none;
                padding-bottom: 0;
            }
            .ws-info-lbl {
                color: var(--text-muted);
                font-weight: 600;
                font-size: 11px;
                white-space: nowrap;
            }
            .ws-info-val {
                font-weight: 700;
                text-align: right;
                color: var(--text-main);
                word-break: break-word;
            }
            .ws-mob-more-wrap {
                display: none;
                position: relative;
            }
            .ws-mob-more-menu {
                display: none;
                position: absolute;
                right: 0;
                top: calc(100% + 6px);
                min-width: 165px;
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 10px;
                box-shadow: 0 12px 30px rgba(0, 0, 0, 0.22);
                padding: 5px;
                z-index: 70;
            }
            .ws-mob-more-wrap.open .ws-mob-more-menu {
                display: flex;
                flex-direction: column;
                gap: 2px;
            }
            .ws-mob-more-item {
                display: flex;
                align-items: center;
                gap: 8px;
                width: 100%;
                padding: 8px 10px;
                border: none;
                background: transparent;
                color: var(--text-main);
                font-size: 12.5px;
                font-weight: 600;
                border-radius: 7px;
                cursor: pointer;
                text-align: left;
            }
            .ws-mob-more-item:hover {
                background: var(--bg-card-elevated);
            }
            .ws-mob-more-item.danger {
                color: #dc2626;
            }
            .ws-header-bar {
                padding: 10px 16px;
                border-bottom: 1px solid var(--border-color);
                background: var(--bg-card-elevated);
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                flex-wrap: wrap;
                flex-shrink: 0;
            }
            .fp-form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
            .fp-form-grid-3 { display: grid; grid-template-columns: 1.5fr 0.75fr 1fr; gap: 10px; }
            .fp-form-grid-3-eq { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }

            /* Mobile Episode Cards */
            .fp-mob-day-hdr {
                font-size: 11px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #1e3a5f;
                background: #f1f5f9;
                border-left: 4px solid #3b82f6;
                padding: 6px 10px;
                border-radius: 6px;
                margin: 10px 0 8px;
            }
            [data-theme="dark"] .fp-mob-day-hdr {
                background: #162338;
                color: #93c5fd;
            }
            .fp-mob-card {
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                padding: 12px;
                margin-bottom: 10px;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
                display: flex;
                flex-direction: column;
                gap: 9px;
            }

            /* Mobile Vertical Timeline (<= 860px) */
            @media (max-width: 860px) {
                .snake-tl-board { padding: 4px 4px 12px; }
                .snake-tl-row {
                    display: flex;
                    flex-direction: column;
                    gap: 10px;
                    margin-bottom: 10px;
                }
                .snake-tl-row.snake-tl-row-rtl {
                    flex-direction: column-reverse;
                }
                .snake-turn-right, .snake-turn-left, .snake-line-left, .snake-line-right, .snake-arrow-r::after, .snake-arrow-l::before, .snake-stem {
                    display: none !important;
                }
                .snake-node {
                    flex-direction: row;
                    align-items: center;
                    gap: 10px;
                    padding: 0;
                    width: 100%;
                }
                .snake-node-date { display: none; }
                .snake-node-track {
                    width: 30px;
                    margin: 0;
                    flex-shrink: 0;
                }
                .snake-card {
                    text-align: left;
                    padding: 9px 12px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                }
            }

            .fp-cal-mobile-close {
                display: none;
            }
            .fp-filter-scroll {
                display: flex;
                align-items: center;
                gap: 7px;
                flex-shrink: 0;
            }
            /* Tablet & Phone Breakpoint (<= 900px) */
            @media (max-width: 900px) {
                .fp-main-layout { flex-direction: column; }
                .fp-cal-col {
                    display: none;
                }
                .fp-cal-col.cal-open-mobile {
                    display: flex !important;
                    position: fixed;
                    inset: 0;
                    width: 100vw;
                    height: 100dvh;
                    background: rgba(15, 23, 42, 0.55);
                    backdrop-filter: blur(2px);
                    z-index: 10220;
                    align-items: center;
                    justify-content: center;
                    padding: 16px;
                }
                .fp-cal-col.cal-open-mobile > .worksheet-card {
                    width: 100%;
                    max-width: 340px;
                    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.32);
                    border-radius: 16px !important;
                    padding: 16px !important;
                }
                .fp-cal-col.cal-open-mobile .fp-cal-mobile-close {
                    display: inline-flex;
                }
                .fp-board-col { width: 100%; }
                .fp-mobile-cal-btn { display: inline-flex; }
            }

            /* Phone Optimization (<= 768px) */
            @media (max-width: 768px) {
                #tab-fresh-programs .worksheet-card {
                    padding: 13px 13px !important;
                }
                #tab-fresh-programs .card-header-flex .controls-group {
                    width: 100%;
                }
                #tab-fresh-programs .card-header-flex .controls-group > button {
                    flex: 1;
                    justify-content: center;
                    padding: 8px 10px !important;
                    font-size: 12px !important;
                }
                .fp-kpi-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 8px;
                    margin-top: 12px;
                }
                .fp-kpi-grid .fresh-kpi-card {
                    min-width: 0;
                    padding: 9px 10px;
                }
                .fp-kpi-grid .fresh-kpi-card > div:first-child {
                    font-size: 10px !important;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }
                .fp-kpi-grid .fresh-kpi-card > div:last-child {
                    font-size: 19px !important;
                }
                .fp-board-col,
                .fp-board-col > .worksheet-card {
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                    box-sizing: border-box;
                }
                .fresh-filter-row {
                    display: flex;
                    flex-direction: column;
                    align-items: stretch;
                    gap: 8px;
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                }
                .fresh-filter-row #filter-search {
                    width: 100% !important;
                    box-sizing: border-box;
                    font-size: 14px !important;
                    height: 38px !important;
                }
                .fp-filter-scroll {
                    display: flex;
                    flex-wrap: nowrap;
                    flex-shrink: 1;
                    width: 100%;
                    max-width: 100%;
                    min-width: 0;
                    overflow-x: auto;
                    overflow-y: hidden;
                    gap: 7px;
                    padding-bottom: 5px;
                    -webkit-overflow-scrolling: touch;
                    touch-action: pan-x;
                    scrollbar-width: thin;
                    scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
                }
                .fp-filter-scroll::-webkit-scrollbar {
                    height: 4px;
                }
                .fp-filter-scroll::-webkit-scrollbar-thumb {
                    background: rgba(148, 163, 184, 0.45);
                    border-radius: 99px;
                }
                .fp-filter-scroll select,
                .fp-filter-scroll .fp-mobile-cal-btn {
                    width: auto !important;
                    min-width: max-content !important;
                    flex: 0 0 auto;
                    height: 34px !important;
                    font-size: 12px !important;
                    padding: 4px 10px !important;
                    border-radius: 99px !important;
                }
                .fresh-table-scroll { display: none; }
                .fp-mobile-cards { display: block; }

                /* Full-Screen Native WhatsApp Workspace Modal */
                #modal-program-workspace {
                    padding: 0 !important;
                }
                .ws-modal-shell {
                    position: relative;
                    width: 100vw !important;
                    max-width: 100vw !important;
                    height: 100vh !important;
                    height: 100dvh !important;
                    max-height: 100dvh !important;
                    border-radius: 0 !important;
                    border: none !important;
                }
                .ws-header-bar {
                    padding: 9px 12px;
                    gap: 6px;
                    flex-wrap: nowrap !important;
                }
                .ws-header-bar .ws-prog-avatar-box {
                    display: none !important;
                }
                .ws-header-bar #ws-prog-counter {
                    display: none !important;
                }
                .ws-header-bar #ws-btn-tab-stages {
                    display: none !important;
                }
                .ws-header-bar #ws-prog-admin-actions {
                    display: none !important;
                }
                .ws-mob-more-wrap {
                    display: inline-flex !important;
                }
                .ws-info-popover {
                    position: fixed !important;
                    left: 12px !important;
                    right: 12px !important;
                    top: 52px !important;
                    width: auto !important;
                    max-width: none !important;
                }
                .ws-view-tab {
                    padding: 5px 9px;
                    font-size: 11.5px;
                    white-space: nowrap;
                }
                .ws-mobile-back-btn {
                    display: inline-flex;
                    padding: 4px 8px;
                    font-size: 13px;
                    line-height: 1;
                }
                .ws-mobile-back-btn .ws-back-txt {
                    display: none;
                }
                .ws-mob-stages-bar {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    margin: 0 -10px 6px;
                    padding: 12px 12px 10px;
                    border-bottom: 1px solid var(--border-color);
                    position: sticky;
                    top: 0;
                    background: var(--bg-card-elevated);
                    z-index: 10;
                    flex-shrink: 0;
                }
                .ws-stage-topbar {
                    padding: 8px 11px;
                    gap: 6px;
                    flex-wrap: nowrap;
                }
                #ws-active-stage-title {
                    font-size: 13.5px !important;
                }
                #ws-active-stage-status {
                    font-size: 10px !important;
                    padding: 2px 7px !important;
                }
                .ws-modal-body {
                    position: static;
                    flex-direction: row;
                    overflow: hidden;
                }
                .ws-chat-pane {
                    width: 100%;
                    display: flex !important;
                }
                /* Full-Height Off-Canvas Slide-Over Stages Drawer on Mobile */
                .ws-mob-drawer-backdrop {
                    position: absolute;
                    inset: 0;
                    background: rgba(15, 23, 42, 0.5);
                    backdrop-filter: blur(1px);
                    z-index: 80;
                    display: none;
                }
                #ws-view-stages.ws-mob-stages .ws-mob-drawer-backdrop {
                    display: block;
                }
                .ws-stages-sidebar {
                    position: absolute;
                    top: 0;
                    bottom: 0;
                    left: 0;
                    width: 78%;
                    max-width: 285px;
                    z-index: 85;
                    background: var(--bg-card-elevated);
                    border-right: 1px solid var(--border-color);
                    box-shadow: 8px 0 28px rgba(0, 0, 0, 0.24);
                    padding: 0 10px 14px;
                    display: flex !important;
                    transform: translateX(-105%);
                    transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
                }
                #ws-view-stages.ws-mob-stages .ws-stages-sidebar {
                    transform: translateX(0);
                }
                .ws-stage-item {
                    padding: 9px 10px;
                }
                .ws-chat-feed {
                    padding: 10px 12px;
                }
                .ws-msg-row {
                    max-width: 88%;
                }
                .ws-composer {
                    padding: 8px 10px calc(8px + env(safe-area-inset-bottom, 0px));
                    gap: 6px;
                }
                .ws-chat-textarea {
                    font-size: 16px !important; /* Prevents iOS Safari zoom on input focus */
                    padding: 7px 12px;
                }
                #ws-btn-send .ws-send-label { display: none; }
                #ws-btn-send {
                    width: 40px;
                    height: 40px !important;
                    padding: 0 !important;
                    border-radius: 50% !important;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                }
                .ws-timeline-wrap {
                    padding: 12px 12px 20px;
                }
                .fp-form-grid-2,
                .fp-form-grid-3,
                .fp-form-grid-3-eq {
                    grid-template-columns: 1fr !important;
                }
                #assign-editors-container {
                    grid-template-columns: 1fr !important;
                }
            }
        </style>

        <div class="fp-kpi-grid">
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
    <div class="fp-main-layout">
        <!-- Left Sidebar: Interactive Month Calendar (Popup Modal on Mobile) -->
        <div id="fp-calendar-sidebar" class="fp-cal-col" onclick="if(event.target===this) closeMobileCalendar()">
            <div class="worksheet-card" style="padding: 15px; border-radius: var(--radius-md); background: var(--bg-card); border: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; gap: 6px;">
                    <button type="button" class="btn btn-outline" onclick="changeCalendarMonth(-1)" style="padding: 4px 8px; font-size: 11px; border-radius: 6px;" title="Previous Month">◀</button>
                    <span id="cal-month-title" style="font-size: 13.5px; font-weight: 800; color: var(--text-main);">December 2026</span>
                    <div style="display: inline-flex; align-items: center; gap: 4px;">
                        <button type="button" class="btn btn-outline" onclick="changeCalendarMonth(1)" style="padding: 4px 8px; font-size: 11px; border-radius: 6px;" title="Next Month">▶</button>
                        <button type="button" class="btn btn-outline fp-cal-mobile-close" onclick="closeMobileCalendar()" style="padding: 4px 8px; font-size: 12px; border-radius: 6px; color: var(--text-muted);" title="Close Calendar">✕</button>
                    </div>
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

        <!-- Right Main Board: Unified Programs & Production Pipeline Table / Mobile Cards -->
        <div class="fp-board-col">
            <div class="worksheet-card" style="padding: 14px 16px; border-radius: var(--radius-md); background: var(--bg-card); border: 1px solid var(--border-color);">
                <!-- Single-Row Clean Filter Bar (Horizontal Scroll Chips on Mobile) -->
                <div class="fresh-filter-row">
                    <input type="text" id="filter-search" class="input-control" placeholder="🔍 Search program, anchor, producer..." oninput="debounceSearch()" style="flex: 1; min-width: 145px; font-size: 12px; height: 34px; border-radius: 7px; padding: 5px 10px;">

                    <div class="fp-filter-scroll">
                        <button type="button" id="btn-fp-toggle-cal" class="btn btn-outline fp-mobile-cal-btn" onclick="toggleMobileCalendar()" style="height: 34px; border-radius: 7px; font-size: 12px; font-weight: 700; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;">
                            📅 Calendar
                        </button>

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
                                <th style="width: 1%; text-align: center; white-space: nowrap;">Air Time</th>
                            </tr>
                        </thead>
                        <tbody id="fresh-programs-tbody">
                            <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar"></div></td></tr>
                            <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 90%;"></div></td></tr>
                            <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 84%;"></div></td></tr>
                            <tr class="ws-skel-row"><td colspan="6"><div class="ws-skel-bar" style="width: 94%;"></div></td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Native Episode Cards (shown on <= 768px) -->
                <div id="fresh-programs-mobile-cards" class="fp-mobile-cards">
                    <div class="fp-mcard" style="padding: 12px;"><div class="ws-skel-bar" style="width: 62%; margin-bottom: 10px;"></div><div class="ws-skel-bar" style="height: 44px;"></div></div>
                    <div class="fp-mcard" style="padding: 12px;"><div class="ws-skel-bar" style="width: 54%; margin-bottom: 10px;"></div><div class="ws-skel-bar" style="height: 44px;"></div></div>
                    <div class="fp-mcard" style="padding: 12px;"><div class="ws-skel-bar" style="width: 68%; margin-bottom: 10px;"></div><div class="ws-skel-bar" style="height: 44px;"></div></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Modal: 2-Pane WhatsApp-Style Program Production Workspace (13 Stages + Chat + Voice + Auto Timeline) -->
<div id="modal-program-workspace" class="modal-overlay" style="display: none; z-index: 10300; align-items: center; justify-content: center; backdrop-filter: blur(3px);">
    <div class="ws-modal-shell">
        <!-- Workspace Header (Ultra-Clean Single Bar + Info Popover) -->
        <div class="ws-header-bar">
            <div style="display: flex; align-items: center; gap: 9px; min-width: 0;">
                <div class="ws-prog-avatar-box" style="width: 34px; height: 34px; border-radius: 9px; background: linear-gradient(135deg, #10b981, #059669); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;">🎬</div>
                <h3 id="ws-prog-title" style="margin: 0; font-size: 15.5px; font-weight: 800; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Program Name</h3>
                <div id="ws-info-wrap" class="ws-info-wrap">
                    <button type="button" class="ws-info-btn" onclick="toggleWorkspaceInfoPopover(event)" title="Episode Details" aria-label="Episode Details">i</button>
                    <div id="ws-info-popover" class="ws-info-popover" onclick="event.stopPropagation()"></div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                <span id="ws-prog-counter" style="font-size: 11.5px; font-weight: 800; padding: 4px 10px; border-radius: 99px; background: rgba(16, 185, 129, 0.14); color: #059669;">0/13 Done</span>
                <button type="button" id="ws-btn-tab-stages" class="ws-view-tab active" onclick="switchWorkspaceView('stages')">💬 Stages</button>
                <button type="button" id="ws-btn-tab-timeline" class="ws-view-tab" onclick="toggleWorkspaceTimelineMobile()">⏱️ Timeline</button>
                <div id="ws-prog-admin-actions" style="display: inline-flex; align-items: center; gap: 4px;"></div>
                <div id="ws-mob-more-wrap" class="ws-mob-more-wrap">
                    <button type="button" onclick="toggleWorkspaceMoreMenu(event)" style="width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-card); color: var(--text-main); font-size: 15px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;" title="More options">⋮</button>
                    <div id="ws-mob-more-menu" class="ws-mob-more-menu" onclick="event.stopPropagation()"></div>
                </div>
                <button type="button" onclick="closeProgramWorkspace()" style="background: transparent; border: none; font-size: 19px; cursor: pointer; color: var(--text-muted); padding: 4px 4px; line-height: 1;">✕</button>
            </div>
        </div>

        <!-- View 1: 2-Pane Stages & WhatsApp Chat (Off-canvas slide-over drawer on mobile) -->
        <div id="ws-view-stages" class="ws-modal-body ws-mob-chat">
            <!-- Mobile Off-Canvas Backdrop -->
            <div class="ws-mob-drawer-backdrop" onclick="setWorkspaceMobilePane('chat')"></div>

            <!-- Left Pane: 13 Production Stages -->
            <div id="ws-stages-sidebar" class="ws-stages-sidebar"></div>

            <!-- Right Pane: Active Stage Details + WhatsApp Chat -->
            <div class="ws-chat-pane">
                <!-- Active Stage Topbar -->
                <div class="ws-stage-topbar">
                    <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                        <button type="button" class="ws-mobile-back-btn" onclick="setWorkspaceMobilePane('stages')" title="Open Stages Menu">☰</button>
                        <div style="display: flex; align-items: center; gap: 7px; flex-wrap: wrap; min-width: 0;">
                            <span id="ws-active-stage-icon" style="font-size: 17px;">💡</span>
                            <h4 id="ws-active-stage-title" style="margin: 0; font-size: 14.5px; font-weight: 800; color: var(--text-main);">Topic</h4>
                            <span id="ws-active-stage-status" style="font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 99px;">Pending</span>
                        </div>
                    </div>
                    <div id="ws-active-stage-actions" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;"></div>
                </div>

                <!-- Legacy Pinned Note (shown only if stage already has old saved brief) -->
                <div id="ws-legacy-brief-bar" style="display: none; padding: 8px 18px; border-bottom: 1px solid var(--border-color); background: rgba(16, 185, 129, 0.05); font-size: 12px; color: var(--text-main); flex-shrink: 0;"></div>

                <!-- WhatsApp-Style Chat Feed (Topic, Research, Questions, Scripts, Voiceovers & Feedback) -->
                <div id="ws-stage-chat-feed" class="ws-chat-feed"></div>

                <!-- Bottom Composer Tray (Reply Strip + Attachment Preview + @Mention Popup + Composer) -->
                <div class="ws-composer-tray">
                    <!-- @Mention Autocomplete Popup -->
                    <div id="ws-mention-popup" class="ws-mention-popup"></div>

                    <!-- Quoted Reply Preview Strip -->
                    <div id="ws-reply-strip" class="ws-reply-strip">
                        <div class="ws-reply-strip-inner">
                            <div id="ws-reply-strip-sender" style="font-size: 11px; font-weight: 800; color: #059669;">Replying to...</div>
                            <div id="ws-reply-strip-text" style="font-size: 11.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                        </div>
                        <button type="button" onclick="cancelStageReply()" style="background: none; border: none; color: var(--text-muted); font-size: 15px; cursor: pointer; padding: 2px 6px;" title="Cancel reply">✕</button>
                    </div>

                    <!-- Staged Attachment Preview Strip (Optional Caption Before Sending) -->
                    <div id="ws-attach-strip" class="ws-attach-strip">
                        <div style="display: flex; align-items: center; gap: 9px; min-width: 0; flex: 1;">
                            <div id="ws-attach-thumb" style="width: 38px; height: 38px; border-radius: 7px; overflow: hidden; background: var(--bg-card-elevated); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; border: 1px solid var(--border-color);">📄</div>
                            <div style="min-width: 0; flex: 1;">
                                <div id="ws-attach-name" style="font-size: 12px; font-weight: 700; color: var(--text-main); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">file.jpg</div>
                                <div id="ws-attach-size" style="font-size: 10.5px; color: var(--text-muted);">Ready to send • Add optional caption below</div>
                            </div>
                        </div>
                        <button type="button" onclick="clearPendingAttachment()" style="background: none; border: none; color: #dc2626; font-size: 15px; cursor: pointer; padding: 2px 6px;" title="Remove attachment">✕</button>
                    </div>

                    <!-- Toggleable Rich Formatting Toolbar (Heading, Bold, Italic, Underline, Strike, Bullet) -->
                    <div id="ws-fmt-toolbar" class="ws-fmt-bar">
                        <div style="display: inline-flex; align-items: center; gap: 4px; flex-wrap: wrap;">
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('heading')" title="Heading (# text)">H</button>
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('bold')" title="Bold (Ctrl+B)" style="font-weight: 900;">B</button>
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('italic')" title="Italic (Ctrl+I)" style="font-style: italic;">I</button>
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('underline')" title="Underline (Ctrl+U)" style="text-decoration: underline;">U</button>
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('strike')" title="Strikethrough (~text~)" style="text-decoration: line-through;">S</button>
                            <button type="button" class="ws-fmt-btn" onclick="applyChatFormat('bullet')" title="Bullet List (• item)">• List</button>
                        </div>
                        <span class="ws-fmt-hint" style="font-size: 10.5px; color: var(--text-muted);">Ctrl+B / I / U · Shift+Enter new line</span>
                    </div>

                    <!-- Bottom Composer Bar (Multiline Text + Attach File/Audio + Live Voice Recorder) -->
                    <div id="ws-composer-normal" class="ws-composer" style="align-items: flex-end;">
                        <input type="file" id="ws-chat-file-input" style="display: none;" accept="audio/*,.webm,.ogg,.mp3,.m4a,.wav,.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt" onchange="handleStageFileSelected(this)">
                        <button type="button" id="ws-btn-attach" class="btn btn-outline" onclick="document.getElementById('ws-chat-file-input').click()" title="Attach audio, voiceover, PDF, script or image (max 5 MB)" style="padding: 7px 10px; height: 38px; border-radius: 50%; width: 38px; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">📎</button>
                        <button type="button" id="ws-btn-fmt-toggle" class="btn btn-outline" onclick="toggleChatFormatToolbar()" title="Formatting (Heading, Bold, Italic, Underline, List)" style="padding: 0; height: 38px; border-radius: 50%; width: 34px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; flex-shrink: 0;">Aa</button>
                        <textarea id="ws-chat-input" class="input-control ws-chat-textarea" rows="1" placeholder="Type a message..." oninput="handleChatInputChange(this)" oncut="setTimeout(() => autoGrowChatInput(this), 0)" onkeydown="handleChatInputKeydown(event)" onpaste="handleChatInputPaste(event); setTimeout(() => autoGrowChatInput(this), 0);"></textarea>
                        <button type="button" id="ws-btn-record" class="btn btn-outline" onclick="startVoiceRecording()" title="Record Voice Note (max 2 min)" style="padding: 7px 11px; border-radius: 50%; width: 38px; height: 38px; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; border-color: rgba(239, 68, 68, 0.4); color: #ef4444;">🎙️</button>
                        <button type="button" id="ws-btn-send" class="btn btn-primary" onclick="sendStageTextMessage()" style="padding: 7px 16px; height: 38px; border-radius: 20px; font-size: 12.5px; font-weight: 700; background: #10b981; border: none; flex-shrink: 0;"><span class="ws-send-label">Send </span>➤</button>
                    </div>

                    <!-- Active Voice Recording Bar -->
                    <div id="ws-composer-recording" class="ws-composer" style="display: none; background: rgba(239, 68, 68, 0.08); justify-content: space-between;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span class="ws-rec-pulse"></span>
                            <span style="font-size: 12.5px; font-weight: 800; color: #dc2626;">Recording Voice</span>
                            <span id="ws-rec-timer" style="font-family: monospace; font-size: 13px; font-weight: 800; color: var(--text-main);">00:00</span>
                            <span style="font-size: 11px; color: var(--text-muted);">(Max 02:00)</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <button type="button" class="btn btn-outline" onclick="cancelVoiceRecording()" style="padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 700; color: #dc2626; border-color: rgba(239, 68, 68, 0.4);">✕ Cancel</button>
                            <button type="button" class="btn btn-primary" onclick="stopAndSendVoiceRecording()" style="padding: 6px 15px; border-radius: 8px; font-size: 12px; font-weight: 700; background: #10b981; border: none;">➤ Send</button>
                        </div>
                    </div>

                    <!-- Locked / Approved Stage Notice -->
                    <div id="ws-composer-locked" style="display: none; padding: 11px 16px; text-align: center; font-size: 12px; font-weight: 700; color: var(--text-muted); border-top: 1px solid var(--border-color); background: var(--bg-card-elevated);">
                        🔒 Stage Approved &amp; Locked
                    </div>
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

                <div class="fp-form-grid-2">
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">📅 Air Date &amp; Time *</label>
                        <input type="datetime-local" id="assign-prog-date" class="input-control" required style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; font-weight: 600;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;"># Episode Number *</label>
                        <input type="text" id="assign-prog-episode" class="input-control" placeholder="e.g. Ep 12" required style="width: 100%; font-size: 13px; height: 36px; border-radius: 6px;">
                    </div>
                </div>

                <div class="fp-form-grid-3">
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

                <div class="fp-form-grid-3-eq">
                    <div class="staff-picker-wrap" id="anchor-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎤 Anchor</label>
                        <input type="hidden" id="assign-prog-anchor" value="">
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-anchor-search" class="input-control" placeholder="Search anchor..." autocomplete="off"
                                onfocus="openStaffPicker('anchor')" oninput="filterStaffPicker('anchor', this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 26px;">
                            <button type="button" id="assign-prog-anchor-clear" onclick="clearStaffPicker('anchor')" title="Clear"
                                style="display: none; position: absolute; right: 5px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-anchor-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30;"></div>
                    </div>
                    <div class="staff-picker-wrap" id="producer-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎬 Producer</label>
                        <input type="hidden" id="assign-prog-producer" value="">
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-producer-search" class="input-control" placeholder="Search producer..." autocomplete="off"
                                onfocus="openStaffPicker('producer')" oninput="filterStaffPicker('producer', this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 26px;">
                            <button type="button" id="assign-prog-producer-clear" onclick="clearStaffPicker('producer')" title="Clear"
                                style="display: none; position: absolute; right: 5px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-producer-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30;"></div>
                    </div>
                    <div class="staff-picker-wrap" id="cameraman-picker-wrap" style="position: relative;">
                        <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">🎥 Cameraman</label>
                        <input type="hidden" id="assign-prog-cameraman" value="">
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="assign-prog-cameraman-search" class="input-control" placeholder="Search cameraman..." autocomplete="off"
                                onfocus="openStaffPicker('cameraman')" oninput="filterStaffPicker('cameraman', this.value)"
                                style="width: 100%; font-size: 12.5px; height: 36px; border-radius: 6px; padding-right: 26px;">
                            <button type="button" id="assign-prog-cameraman-clear" onclick="clearStaffPicker('cameraman')" title="Clear"
                                style="display: none; position: absolute; right: 5px; background: none; border: none; color: var(--text-muted); font-size: 13px; cursor: pointer; padding: 2px 4px;">✕</button>
                        </div>
                        <div id="assign-prog-cameraman-menu" style="display: none; position: absolute; left: 0; right: 0; top: 100%; margin-top: 3px; max-height: 190px; overflow-y: auto; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30;"></div>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 11.5px; font-weight: 700; color: var(--text-muted); margin-bottom: 4px;">👥 Digital Editors (Optional for Pre-Prod)</label>
                    <div id="assign-editors-container" style="max-height: 115px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 8px; padding: 7px; display: grid; grid-template-columns: 1fr 1fr; gap: 6px; background: var(--bg-card-elevated);"></div>
                </div>

                <div class="fp-form-grid-2">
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

<!-- WhatsApp-Style Message Seen / Not Seen Info Modal -->
<div id="modal-msg-seen-info" class="modal-overlay" style="display: none; z-index: 10480; align-items: center; justify-content: center; backdrop-filter: blur(2px);" onclick="if(event.target===this) closeMessageSeenModal()">
    <div class="modal-card" style="max-width: 400px; width: 92%; max-height: 80vh; display: flex; flex-direction: column; border-radius: 16px; padding: 0; overflow: hidden; box-shadow: 0 24px 55px rgba(0,0,0,0.28); border: 1px solid var(--border-color);">
        <div style="padding: 13px 18px; border-bottom: 1px solid var(--border-color); background: var(--bg-card-elevated); display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 16px; color: #0284c7; font-weight: 800;">✓✓</span>
                <h3 style="margin: 0; font-size: 14.5px; font-weight: 800; color: var(--text-main);">Message Seen Info</h3>
            </div>
            <button type="button" onclick="closeMessageSeenModal()" style="background: none; border: none; font-size: 17px; color: var(--text-muted); cursor: pointer;">✕</button>
        </div>
        <div id="msg-seen-preview" style="padding: 10px 16px; background: rgba(16, 185, 129, 0.06); border-bottom: 1px solid var(--border-color); font-size: 12px; color: var(--text-main);"></div>
        <div id="msg-seen-lists" style="padding: 12px 16px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 12px;"></div>
    </div>
</div>

<!-- WhatsApp-Style In-App Image Preview Lightbox -->
<div id="modal-chat-image-lightbox" class="modal-overlay" style="display: none; z-index: 10500; align-items: center; justify-content: center; background: rgba(10, 15, 25, 0.88); backdrop-filter: blur(4px); padding: 16px;" onclick="if(event.target===this) closeChatImageLightbox()">
    <div style="position: relative; max-width: 92vw; max-height: 90vh; display: flex; flex-direction: column; align-items: center; gap: 10px;">
        <div style="width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 14px; color: #f8fafc;">
            <span id="lightbox-img-caption" style="font-size: 13px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Image Preview</span>
            <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                <a id="lightbox-img-download" href="#" download style="padding: 5px 12px; border-radius: 8px; background: rgba(255,255,255,0.14); color: #ffffff; text-decoration: none; font-size: 12px; font-weight: 700;">⬇️ Download</a>
                <button type="button" onclick="closeChatImageLightbox()" style="width: 32px; height: 32px; border-radius: 50%; border: none; background: rgba(255,255,255,0.16); color: #ffffff; font-size: 16px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">✕</button>
            </div>
        </div>
        <img id="lightbox-img-el" src="" alt="Preview" style="max-width: 90vw; max-height: 80vh; border-radius: 10px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); object-fit: contain; background: #0f172a;">
    </div>
</div>
