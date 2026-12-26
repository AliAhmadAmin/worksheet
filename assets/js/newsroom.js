/**
 * News Room & Digital Handover Management Module
 * Real-time story dispatching, media path clipboard copying, and live digital publishing matrix
 */

let NewsState = {
    dispatches: [],
    stats: {},
    senders: [],
    publishers: [],
    dpStatuses: [],
    ptStatuses: [],
    channels: [],
    selectedDate: '',
    selectedMonth: '',
    selectedChannel: 'all',
    selectedStatus: 'all',
    searchQuery: '',
    searchTimeout: null,
    currentEditId: null,
    canManageDigital: false
};

// Auto-initialize when tab is loaded or page opened
let newsroomIsInitializing = false;
let newsroomIsInitialized = false;
let newsAutoRefreshInterval = null;
let newsAutoRefreshCountdown = 30;
let newsAutoRefreshActive = true;

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('tab-newsroom')) {
        initNewsroomModule();
    }
});

async function initNewsroomModule(force = false) {
    if (!force && (newsroomIsInitializing || newsroomIsInitialized)) return;
    newsroomIsInitializing = true;
    try {
        await Promise.all([
            fetchNewsMetadata(),
            loadNewsroomDispatches()
        ]);
        newsroomIsInitialized = true;
    } finally {
        newsroomIsInitializing = false;
    }
}

async function fetchNewsMetadata() {
    try {
        const res = await fetch('api/newsroom.php?action=get_meta');
        const data = await res.json();
        if (data.success) {
            NewsState.senders = data.senders || [];
            NewsState.publishers = data.publishers || [];
            NewsState.dpStatuses = data.dp_statuses || [];
            NewsState.ptStatuses = data.pt_statuses || [];
            NewsState.channels = data.channels || [];

            populateNewsDropdowns();
        }
    } catch (err) {
        console.error("Error fetching newsroom metadata:", err);
    }
}

function populateNewsDropdowns() {
    const senderSelect = document.getElementById('news-dispatch-sender');
    if (senderSelect) {
        senderSelect.innerHTML = NewsState.senders.map(s => `
            <option value="${s.id}">${escapeHtml(s.name)} (${escapeHtml(s.designation || 'News Member')})</option>
        `).join('');

        if (AppState.currentUser && AppState.currentUser.id) {
            const match = NewsState.senders.find(s => s.id === AppState.currentUser.id);
            if (match) senderSelect.value = match.id;
        }
    }

    const publisherSelect = document.getElementById('edit-news-publisher');
    if (publisherSelect) {
        publisherSelect.innerHTML = `<option value="">-- Select Publisher --</option>` + NewsState.publishers.map(p => `
            <option value="${p.id}">${escapeHtml(p.name)} (${escapeHtml(p.designation || 'Digital Lead')})</option>
        `).join('');
    }
}

let _newsFetchAbortCtrl = null;
let _newsHasLoadedOnce = false;

async function loadNewsroomDispatches(isSilent = false) {
    const tbody = document.getElementById('news-matrix-tbody');
    if (!tbody) return;
    const tableWrap = tbody.closest('.table-responsive');

    const fromVal = document.getElementById('news-filter-from')?.value || '';
    const toVal = document.getElementById('news-filter-to')?.value || '';

    let url = 'api/newsroom.php?action=list';
    if (fromVal && toVal) {
        url += `&date_from=${encodeURIComponent(fromVal)}&date_to=${encodeURIComponent(toVal)}`;
    } else if (fromVal) {
        url += `&date_from=${encodeURIComponent(fromVal)}`;
    } else if (toVal) {
        url += `&date_to=${encodeURIComponent(toVal)}`;
    }

    const channelVal = document.getElementById('news-filter-channel')?.value || 'all';
    if (channelVal !== 'all') url += `&channel=${encodeURIComponent(channelVal)}`;

    const statusVal = document.getElementById('news-filter-status')?.value || 'all';
    if (statusVal !== 'all') url += `&status=${encodeURIComponent(statusVal)}`;

    const searchVal = document.getElementById('news-search-input')?.value.trim() || '';
    if (searchVal) url += `&search=${encodeURIComponent(searchVal)}`;

    // Sync active KPI card style
    highlightActiveNewsCard(statusVal);

    if (!isSilent && _newsHasLoadedOnce && tableWrap) {
        tableWrap.classList.add('dp-date-loading');
    }

    if (!isSilent && _newsFetchAbortCtrl) {
        try { _newsFetchAbortCtrl.abort(); } catch (e) {}
    }
    const ctrl = new AbortController();
    if (!isSilent) _newsFetchAbortCtrl = ctrl;

    try {
        const res = await fetch(url, { signal: ctrl.signal });
        const data = await res.json();
        if (ctrl.signal.aborted) return;

        if (!data.success) {
            if (!isSilent) tbody.innerHTML = `<tr><td colspan="12" style="text-align: center; color: #ef4444; padding: 25px;">${escapeHtml(data.message || 'Error loading news records.')}</td></tr>`;
            return;
        }

        _newsHasLoadedOnce = true;
        NewsState.dispatches = data.dispatches || [];
        NewsState.stats = data.stats || {};
        NewsState.currentUser = data.current_user || {};
        NewsState.canManageDigital = (data.current_user && data.current_user.can_manage_digital === true);
        NewsState.canDispatch = (data.current_user && data.current_user.can_dispatch === true);
        NewsState.canAddLinks = (data.current_user && data.current_user.can_add_links === true);
        NewsState.canUpdateLinks = (data.current_user && data.current_user.can_update_links === true);

        // Control Dispatch Button: Newsroom team & Admins can dispatch; pure Digital cannot!
        const btnDispatch = document.getElementById('btn-open-news-dispatch');
        if (btnDispatch) {
            const canDispatch = (data.current_user && data.current_user.can_dispatch !== false);
            btnDispatch.style.display = canDispatch ? 'inline-flex' : 'none';
        }
        const btnExportCsv = document.getElementById('btn-export-news-csv');
        if (btnExportCsv) {
            btnExportCsv.style.display = (data.current_user && data.current_user.can_export_csv === true) ? 'inline-flex' : 'none';
        }

        updateNewsKpis(data.stats);
        renderNewsroomMatrix(NewsState.dispatches);
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        console.error("Error loading newsroom records:", err);
        if (!isSilent) tbody.innerHTML = `<tr><td colspan="12" style="text-align: center; color: #ef4444; padding: 25px;">Network error loading news dispatch pipeline.</td></tr>`;
    } finally {
        if (_newsFetchAbortCtrl === ctrl) _newsFetchAbortCtrl = null;
        if (tableWrap) tableWrap.classList.remove('dp-date-loading');
    }
}

function updateNewsKpis(stats) {
    if (!stats) return;
    const elTotal = document.getElementById('news-stat-total');
    const elDp = document.getElementById('news-stat-dp');
    const elPt = document.getElementById('news-stat-pt');
    const elMovePt = document.getElementById('news-stat-move-pt');
    const elCorr = document.getElementById('news-stat-corrections');
    const elPend = document.getElementById('news-stat-pending');
    const elProg = document.getElementById('news-stat-inprogress');
    const elSched = document.getElementById('news-stat-scheduled');

    if (elTotal) elTotal.textContent = stats.total_dispatches || 0;
    if (elDp) elDp.textContent = stats.dp_published || 0;
    if (elPt) elPt.textContent = stats.pt_published || 0;
    if (elMovePt) elMovePt.textContent = stats.moved_to_pt_count || 0;
    if (elCorr) elCorr.textContent = stats.total_corrections || 0;
    if (elPend) elPend.textContent = (stats.pending_count !== undefined) ? stats.pending_count : (stats.pending_queue || 0);
    if (elProg) elProg.textContent = stats.in_progress_count || 0;
    if (elSched) elSched.textContent = stats.scheduled_count || 0;

    // Update sidebar badge for News Handover
    const newsBadges = [document.getElementById('pending-news-badge'), document.getElementById('pending-news-badge-nr')].filter(Boolean);
    const count = parseInt(stats.pending_count !== undefined ? stats.pending_count : stats.pending_queue) || 0;
    newsBadges.forEach(badge => {
        badge.textContent = count;
        badge.style.display = count > 0 ? 'inline-block' : 'none';
    });
}

function getNewsStatusBadgeStyle(status, isPT = false, isBoth = false) {
    if (status === 'Published') {
        if (isBoth) return { bg: 'rgba(99, 102, 241, 0.12)', border: '1px solid rgba(99, 102, 241, 0.3)', color: '#4f46e5', label: '● Published (Both)' };
        if (isPT) return { bg: 'rgba(220, 38, 38, 0.12)', border: '1px solid rgba(220, 38, 38, 0.3)', color: '#dc2626', label: '● Published (PT)' };
        return { bg: 'rgba(22, 163, 74, 0.12)', border: '1px solid rgba(22, 163, 74, 0.3)', color: '#16a34a', label: '● Published (DP)' };
    }
    const map = {
        'In Progress': { bg: 'rgba(217, 119, 6, 0.12)', border: '1px solid rgba(217, 119, 6, 0.3)', color: '#b45309', label: '⚡ In Progress' },
        'Scheduled': { bg: 'rgba(2, 132, 199, 0.12)', border: '1px solid rgba(2, 132, 199, 0.3)', color: '#0284c7', label: '🕒 Scheduled' },
        'Move to PT': { bg: 'rgba(180, 83, 9, 0.12)', border: '1px solid rgba(180, 83, 9, 0.3)', color: '#92400e', label: '➔ Move to PT' },
        'Violation': { bg: 'rgba(220, 38, 38, 0.12)', border: '1px solid rgba(220, 38, 38, 0.3)', color: '#dc2626', label: '● Violation' },
        'Correction': { bg: 'rgba(37, 99, 235, 0.12)', border: '1px solid rgba(37, 99, 235, 0.3)', color: '#2563eb', label: '● Correction' },
        'Expire': { bg: 'rgba(100, 116, 139, 0.12)', border: '1px solid rgba(100, 116, 139, 0.3)', color: '#475569', label: '● Expire' },
        'Rejected': { bg: 'rgba(71, 85, 105, 0.12)', border: '1px solid rgba(71, 85, 105, 0.3)', color: '#334155', label: '● Rejected' },
        'Pending': { bg: 'rgba(148, 163, 184, 0.12)', border: '1px solid rgba(148, 163, 184, 0.25)', color: '#64748b', label: '⏳ Pending' },
        'N/A': { bg: 'rgba(100, 116, 139, 0.08)', border: '1px solid rgba(100, 116, 139, 0.2)', color: '#94a3b8', label: '— N/A' }
    };
    return map[status] || { bg: 'rgba(148, 163, 184, 0.12)', border: '1px solid rgba(148, 163, 184, 0.25)', color: '#64748b', label: status || '⏳ Pending' };
}

function renderNewsroomMatrix(dispatches) {
    const tbody = document.getElementById('news-matrix-tbody');
    if (!tbody) return;

    if (!dispatches || dispatches.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="13" style="text-align: center; padding: 45px 20px; color: var(--text-muted);">
                    <div style="font-size: 32px; margin-bottom: 8px;">📺</div>
                    <div style="font-weight: 700; font-size: 15px; color: var(--text-main);">No News Dispatches Found</div>
                    <div style="font-size: 12.5px; margin-top: 3px;">Click "➕ Dispatch New Story" above to send new news packages to Digital.</div>
                </td>
            </tr>
        `;
        return;
    }

    const canManage = (NewsState.canManageDigital === true) || (AppState.currentUser && (['admin', 'super_admin'].includes(AppState.currentUser.role) || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase().includes('digital'))));
    const canAddLinks = (NewsState.canAddLinks === true) || canManage;
    const canUpdateLinks = (NewsState.canUpdateLinks === true);

    let html = '';
    dispatches.forEach((d, idx) => {
        const isMovedToPt = (d.moved_to_pt == 1 || d.dp_status === 'Move to PT' || d.pt_status === 'Move to PT');
        const isPTChannel = (d.channel === 'Pakistan Today' || isMovedToPt);
        const isBothChannel = (d.channel === 'All Channels' || d.channel === 'Both');

        let currentStatus = 'Pending';
        if (d.pt_status === 'Published' || d.dp_status === 'Published on PT' || d.dp_status === 'Published') {
            currentStatus = 'Published';
        } else if (isMovedToPt) {
            currentStatus = 'Move to PT';
        } else if (d.dp_status === 'Scheduled' || d.pt_status === 'Scheduled') {
            currentStatus = 'Scheduled';
        } else if (d.dp_status === 'In Progress' || d.pt_status === 'In Progress') {
            currentStatus = 'In Progress';
        } else if (d.dp_status === 'Correction' || d.pt_status === 'Correction') {
            currentStatus = 'Correction';
        } else if (d.dp_status === 'Violation' || d.pt_status === 'Violation') {
            currentStatus = 'Violation';
        } else if (d.dp_status === 'Expire' || d.pt_status === 'Expire') {
            currentStatus = 'Expire';
        } else if (d.dp_status === 'Rejected' || d.pt_status === 'Rejected') {
            currentStatus = 'Rejected';
        } else {
            currentStatus = d.dp_status || d.pt_status || 'Pending';
        }

        const isPublished = (currentStatus === 'Published');
        const publishTime = d.pt_time || d.dp_time || '-';

        // Executive Row background & border highlight
        let rowBg = idx % 2 === 0 ? 'transparent' : 'rgba(0,0,0,0.015)';
        let rowBorderLeft = 'none';

        if (isPublished) {
            if (isBothChannel) {
                // Both: elegant indigo/violet tint
                rowBg = 'rgba(99, 102, 241, 0.055)';
                rowBorderLeft = '4px solid #6366f1';
            } else if (isPTChannel) {
                // Pakistan Today: elegant soft red/rose tint
                rowBg = 'rgba(220, 38, 38, 0.055)';
                rowBorderLeft = '4px solid #dc2626';
            } else {
                // Discover Pakistan: elegant soft emerald/green tint
                rowBg = 'rgba(22, 163, 74, 0.055)';
                rowBorderLeft = '4px solid #16a34a';
            }
        } else if (isMovedToPt) {
            // Moved to PT: soft warm amber tint
            rowBg = 'rgba(245, 158, 11, 0.055)';
            rowBorderLeft = '4px solid #f59e0b';
        } else if (currentStatus === 'Scheduled') {
            // Scheduled: clean sky blue tint
            rowBg = 'rgba(2, 132, 199, 0.05)';
            rowBorderLeft = '4px solid #0284c7';
        }

        const statusStyle = getNewsStatusBadgeStyle(currentStatus, isPTChannel, isBothChannel);

        const channelBadge = isBothChannel
            ? `<span style="background: rgba(99, 102, 241, 0.12); color: #6366f1; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🌐 Both</span>`
            : (d.channel === 'Pakistan Today'
                ? `<span style="background: rgba(220, 38, 38, 0.12); color: #dc2626; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🔴 PT</span>`
                : `<span style="background: rgba(22, 163, 74, 0.12); color: #16a34a; padding: 3px 8px; border-radius: 6px; font-weight: 700; font-size: 11px;">🟢 DP</span>`);

        const dateFormatted = d.dispatch_date ? new Date(d.dispatch_date + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '-';

        let ratingHtml = '-';
        if (d.rating) {
            ratingHtml = `<span style="color: #f59e0b; font-weight: 700; font-size: 12px;" title="${escapeHtml(d.rating)}/5">⭐ ${escapeHtml(d.rating)}</span>`;
        }

        const hasDpLink = Boolean(d.link && d.link.trim());
        const hasPtLink = Boolean(d.pt_link && d.pt_link.trim());
        const hasAnyLink = hasDpLink || hasPtLink;

        let linksCellHtml = '';
        if (hasAnyLink) {
            let pillsHtml = '';
            if (hasDpLink && hasPtLink) {
                pillsHtml = `
                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 4px; background: rgba(99, 102, 241, 0.12); color: #6366f1; font-weight: 700; font-size: 11px; border: 1px solid rgba(99, 102, 241, 0.25);">
                        🌐 2 Links
                    </span>
                `;
            } else if (hasDpLink) {
                pillsHtml = `
                    <span style="display: inline-flex; align-items: center; gap: 3px; padding: 2px 7px; border-radius: 4px; background: rgba(22, 163, 74, 0.12); color: #16a34a; font-weight: 700; font-size: 11px; border: 1px solid rgba(22, 163, 74, 0.25);">
                        🔗 DP Link
                    </span>
                `;
            } else {
                pillsHtml = `
                    <span style="display: inline-flex; align-items: center; gap: 3px; padding: 2px 7px; border-radius: 4px; background: rgba(220, 38, 38, 0.12); color: #dc2626; font-weight: 700; font-size: 11px; border: 1px solid rgba(220, 38, 38, 0.25);">
                        🔗 PT Link
                    </span>
                `;
            }

            let popoverItems = '<div class="preview-links-container">';
            if (hasDpLink) {
                const escapedDp = escapeHtml(d.link.trim());
                popoverItems += `<div class="preview-link-row dp-theme"><div class="preview-link-top"><span class="preview-link-label" style="color:#4ade80;">🟢 Discover Pakistan</span><div class="preview-link-actions"><button type="button" class="preview-card-copy-btn" onclick="safeCopyToClipboard('${escapedDp.replace(/'/g, "\\'")}'); this.textContent='✅ Copied!'; setTimeout(()=>this.textContent='📋 Copy', 1500);" title="Copy DP link">📋 Copy</button><a href="${escapedDp}" target="_blank" rel="noopener noreferrer" style="background:rgba(22,163,74,0.85);border:1px solid rgba(74,222,128,0.5);color:#fff;font-size:10.5px;font-weight:600;padding:2px 8px;border-radius:4px;text-decoration:none;display:inline-flex;align-items:center;gap:2px;">Open ↗</a></div></div><div class="preview-link-url" title="${escapedDp}">${escapedDp}</div></div>`;
            }
            if (hasPtLink) {
                const escapedPt = escapeHtml(d.pt_link.trim());
                popoverItems += `<div class="preview-link-row pt-theme"><div class="preview-link-top"><span class="preview-link-label" style="color:#f87171;">🔴 Pakistan Today</span><div class="preview-link-actions"><button type="button" class="preview-card-copy-btn" onclick="safeCopyToClipboard('${escapedPt.replace(/'/g, "\\'")}'); this.textContent='✅ Copied!'; setTimeout(()=>this.textContent='📋 Copy', 1500);" title="Copy PT link">📋 Copy</button><a href="${escapedPt}" target="_blank" rel="noopener noreferrer" style="background:rgba(220,38,38,0.85);border:1px solid rgba(248,113,113,0.5);color:#fff;font-size:10.5px;font-weight:600;padding:2px 8px;border-radius:4px;text-decoration:none;display:inline-flex;align-items:center;gap:2px;">Open ↗</a></div></div><div class="preview-link-url" title="${escapedPt}">${escapedPt}</div></div>`;
            }
            const canAddRemaining = canAddLinks && (!hasDpLink || !hasPtLink);
            if (canUpdateLinks) {
                popoverItems += `<div style="text-align:right;padding-top:2px;"><button type="button" onclick="openNewsLinksModal(${d.id})" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.2);color:#cbd5e1;font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:4px;cursor:pointer;">✏️ Update Links</button></div>`;
            } else if (canAddRemaining) {
                const missingLabel = !hasDpLink ? 'DP' : 'PT';
                popoverItems += `<div style="text-align:right;padding-top:2px;"><button type="button" onclick="openNewsLinksModal(${d.id})" style="background:rgba(22,163,74,0.2);border:1px solid rgba(74,222,128,0.45);color:#86efac;font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:4px;cursor:pointer;">+ Add ${missingLabel} Link</button></div>`;
            }
            popoverItems += '</div>';

            const inlineLinkActionBtn = canUpdateLinks
                ? `<button type="button" onclick="openNewsLinksModal(${d.id})" style="background: transparent; border: none; cursor: pointer; font-size: 11px; color: var(--text-muted); padding: 1px 3px; line-height: 1;" title="Update Published Links (Digital HOD)">✏️</button>`
                : (canAddRemaining
                    ? `<button type="button" onclick="openNewsLinksModal(${d.id})" style="background: transparent; border: 1px dashed var(--border-color); cursor: pointer; font-size: 10px; font-weight: 700; color: var(--text-muted); padding: 1px 5px; border-radius: 4px; line-height: 1.2;" title="Add remaining ${!hasDpLink ? 'DP' : 'PT'} link">+</button>`
                    : '');

            linksCellHtml = `
                <div style="display: inline-flex; align-items: center; gap: 4px;">
                    <div class="hover-preview-trigger" data-preview-header="🔗 Published Story Links" data-preview-html="true" data-preview-text="${escapeHtml(popoverItems)}" style="cursor: pointer; display: inline-flex;">
                        ${pillsHtml}
                    </div>
                    ${inlineLinkActionBtn}
                </div>
            `;
        } else {
            if (canAddLinks) {
                linksCellHtml = `
                    <button type="button" onclick="openNewsLinksModal(${d.id})" class="btn-add-link-quick" title="Add DP or PT publishing link" style="background: transparent; border: 1px dashed var(--border-color); color: var(--text-muted); font-size: 10.5px; font-weight: 600; padding: 2px 7px; border-radius: 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 3px;">
                        + Add Link
                    </button>
                `;
            } else {
                linksCellHtml = `<span style="color: var(--text-dim); font-size: 12px;">—</span>`;
            }
        }

        const senderAvatar = d.sender_avatar 
            ? `<img src="${escapeHtml(d.sender_avatar)}" style="width: 22px; height: 22px; border-radius: 50%; object-fit: cover;" alt="">`
            : `<span style="width: 22px; height: 22px; border-radius: 50%; background: #dc2626; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700;">${(d.sender_name || 'N').charAt(0).toUpperCase()}</span>`;

        const pubAvatar = d.publisher_avatar 
            ? `<img src="${escapeHtml(d.publisher_avatar)}" style="width: 22px; height: 22px; border-radius: 50%; object-fit: cover;" alt="">`
            : `<span style="width: 22px; height: 22px; border-radius: 50%; background: #15803d; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700;">${(d.publisher_name || 'D').charAt(0).toUpperCase()}</span>`;

        const isClaimable = canManage && (!d.publisher_id || !d.publisher_name || d.publisher_name === '—');
        const publisherHtml = isClaimable ? `
            <button type="button" class="btn-claim-story" onclick="claimNewsStory(${d.id})" title="Claim this story to your name and start digital production">
                ⚡ Claim
            </button>
        ` : `
            <span style="font-size: 12px; font-weight: 600; color: var(--text-main);">${escapeHtml(d.publisher_name || '—')}</span>
        `;

        const statusHtml = canManage 
            ? `
                <select class="news-status-select" data-prev-val="${escapeHtml(currentStatus)}" style="background: ${statusStyle.bg}; color: ${statusStyle.color}; border: ${statusStyle.border}; font-weight: 700;" onfocus="this.dataset.prevVal = this.value" onchange="handleNewsStatusSelectChangeQuick(event, ${d.id}, this)" title="Change Publishing Status">
                    <option value="Pending" ${currentStatus === 'Pending' ? 'selected' : ''}>⏳ Pending</option>
                    <option value="In Progress" ${currentStatus === 'In Progress' ? 'selected' : ''}>⚡ In Progress</option>
                    <option value="Scheduled" ${currentStatus === 'Scheduled' ? 'selected' : ''}>🕒 Scheduled</option>
                    <option value="Published" ${currentStatus === 'Published' ? 'selected' : ''}>● ${isPTChannel ? 'Published (PT)' : (isBothChannel ? 'Published (Both)' : 'Published (DP)')}</option>
                    <option value="Move to PT" ${currentStatus === 'Move to PT' ? 'selected' : ''}>➔ Move to PT</option>
                    <option value="Violation" ${currentStatus === 'Violation' ? 'selected' : ''}>● Violation</option>
                    <option value="Correction" ${currentStatus === 'Correction' ? 'selected' : ''}>● Correction</option>
                    <option value="Expire" ${currentStatus === 'Expire' ? 'selected' : ''}>● Expire</option>
                    <option value="Rejected" ${currentStatus === 'Rejected' ? 'selected' : ''}>● Rejected</option>
                </select>
            `
            : `
                <span class="news-status-pill" style="background: ${statusStyle.bg}; color: ${statusStyle.color}; border: ${statusStyle.border};" title="Publishing status is managed by Digital Department">
                    ${escapeHtml(statusStyle.label)}
                </span>
            `;

        const actionHtml = canManage
            ? `
                <button type="button" class="btn btn-outline" style="padding: 3px 8px; font-size: 11px; font-weight: 600;" onclick="openEditNewsDispatchModal(${d.id})" title="Edit Publishing & Handover Record">
                    ✏️ Edit
                </button>
            `
            : `
                <span style="color: var(--text-dim); font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px;" title="Dispatched to Digital Department">
                    🔒 Dispatched
                </span>
            `;

        html += `
            <tr style="border-bottom: 1px solid var(--border-color); background: ${rowBg}; border-left: ${rowBorderLeft};">
                <!-- 1. Date -->
                <td style="font-size: 11.5px; font-weight: 600; color: var(--text-muted); white-space: nowrap;">
                    ${escapeHtml(dateFormatted)}
                </td>

                <!-- 2. Title / Slug -->
                <td style="font-weight: 700; color: var(--text-main); font-size: 12.5px;">
                    <div class="hover-preview-trigger" data-preview-header="📰 Title / Slug" data-preview-text="${escapeHtml(d.title)}" style="max-width: 175px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        ${escapeHtml(d.title)}
                    </div>
                </td>

                <!-- 3. Path / WhatsApp (with Copy Button) -->
                <td>
                    <div style="display: flex; align-items: center; gap: 4px; max-width: 125px;">
                        <code style="font-size: 10.5px; font-family: monospace; color: var(--text-muted); background: var(--bg-input); padding: 2px 4px; border-radius: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 90px;" title="${escapeHtml(d.path_whatsapp || '')}">
                            ${escapeHtml(d.path_whatsapp || '—')}
                        </code>
                        ${d.path_whatsapp ? `
                            <button type="button" class="btn-icon" style="padding: 1px 4px; font-size: 10px; background: transparent; border: 1px solid var(--border-color); border-radius: 3px; cursor: pointer; flex-shrink: 0;" onclick="copyNewsPath(event, '${escapeHtml(d.path_whatsapp).replace(/'/g, "\\'")}')" title="Copy Path">
                                📋
                            </button>
                        ` : ''}
                    </div>
                </td>

                <!-- 4. Channel -->
                <td style="text-align: center; white-space: nowrap; padding: 6px 4px;">
                    ${channelBadge}
                </td>

                <!-- 5. News Sender & Dispatch Time -->
                <td style="white-space: nowrap; padding: 6px 6px;">
                    <div style="display: flex; flex-direction: column; line-height: 1.2;">
                        <span style="font-size: 12px; font-weight: 700; color: var(--text-main);">${escapeHtml(d.sender_name || 'News Producer')}</span>
                        <span style="font-size: 10px; font-family: monospace; color: var(--text-dim); margin-top: 1px;">
                            🕒 ${escapeHtml(d.dispatch_time || '-')}
                        </span>
                    </div>
                </td>

                <!-- 6. Links (Combined DP & PT Links with Interactive Hover Card) -->
                <td style="text-align: center; vertical-align: middle; white-space: nowrap; border-right: 3px solid rgba(0,0,0,0.2);">
                    ${linksCellHtml}
                </td>

                <!-- 7. Publishing Status -->
                <td>
                    ${statusHtml}
                </td>

                <!-- 8. Publishing Time -->
                <td style="text-align: center; white-space: nowrap; padding: 6px 4px;">
                    ${currentStatus === 'Scheduled' ? `
                        <button type="button" class="btn-scheduled-time-pill" onclick="openScheduleDispatchModal(${d.id}, 'newsroom')" title="Scheduled for ${escapeHtml(formatScheduledDisplay(d.scheduled_at, publishTime))}. Click to adjust schedule." style="background: rgba(2, 132, 199, 0.12); border: 1px dashed rgba(2, 132, 199, 0.45); color: #0284c7; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 5px; cursor: ${canManage ? 'pointer' : 'default'}; display: inline-flex; align-items: center; gap: 4px;">
                            🕒 ${escapeHtml(formatScheduledDisplay(d.scheduled_at, publishTime))}
                        </button>
                    ` : `
                        <span style="font-size: 11px; font-family: monospace; color: ${publishTime !== '-' ? 'var(--text-main, #334155)' : 'var(--text-dim)'}; font-weight: 600;">
                            ${escapeHtml(publishTime)}
                        </span>
                    `}
                </td>

                <!-- 9. Digital Publisher / Claim Action -->
                <td style="white-space: nowrap;">
                    ${publisherHtml}
                </td>

                <!-- 10. Remarks -->
                <td>
                    ${d.remarks && d.remarks.trim() !== '' && d.remarks.trim() !== '—' ? `
                        <div class="hover-preview-trigger" data-preview-header="💬 Digital Remarks" data-preview-text="${escapeHtml(d.remarks)}" ${canManage ? `onclick="openEditNewsDispatchModal(${d.id})"` : ''} style="font-size: 11.5px; color: var(--text-muted); max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: pointer;">
                            ${escapeHtml(d.remarks)}
                        </div>
                    ` : (canManage ? `
                        <button type="button" onclick="openEditNewsDispatchModal(${d.id})" style="background: transparent; border: none; color: var(--text-dim); font-size: 11.5px; cursor: pointer;" title="Click to add remarks">
                            + Remarks
                        </button>
                    ` : `<span style="color: var(--text-dim); font-size: 11.5px;">—</span>`)}
                </td>

                <!-- 11. Rating -->
                <td style="text-align: center; white-space: nowrap;">
                    ${canManage ? `
                        <span style="cursor: pointer;" onclick="openEditNewsDispatchModal(${d.id})" title="Click to set/change rating">
                            ${ratingHtml}
                        </span>
                    ` : ratingHtml}
                </td>

                <!-- 12. Action -->
                <td style="text-align: center; white-space: nowrap;">
                    ${actionHtml}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

// ⚡ 1-Click Story Claim for Digital Desk
async function claimNewsStory(id) {
    if (!id) return;
    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'claim_story', id: id })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || "Story claimed successfully!", "success");
            loadNewsroomDispatches(true);
        } else {
            showToast(data.message || "Failed to claim story.", "error");
        }
    } catch (err) {
        console.error("Error claiming story:", err);
        showToast("Network error claiming story.", "error");
    }
}

// 📋 Clipboard Path Copying
function copyNewsPath(event, text) {
    if (event && typeof event.stopPropagation === 'function') event.stopPropagation();
    if (!text && text !== 0) return;

    if (typeof safeCopyToClipboard === 'function') {
        safeCopyToClipboard(text, "📋 Network Path copied to clipboard!");
        return;
    }

    // Direct fallback if app.js helper not present
    if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(text).then(() => {
            if (typeof showToast === 'function') showToast("📋 Network Path copied to clipboard!", "success");
        }).catch(() => fallbackNewsCopy(text));
    } else {
        fallbackNewsCopy(text);
    }
}

function fallbackNewsCopy(text) {
    try {
        const el = document.createElement('textarea');
        el.value = text;
        el.style.position = 'fixed';
        el.style.top = '0';
        el.style.left = '-9999px';
        el.setAttribute('readonly', '');
        document.body.appendChild(el);
        el.focus();
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);
        if (ok && typeof showToast === 'function') {
            showToast("📋 Network Path copied to clipboard!", "success");
        }
    } catch (e) {
        window.prompt('Copy path (Ctrl+C, Enter):', text);
    }
}

// 🕒 Handle dropdown status selection (triggers modal if 'Scheduled' selected)
function handleNewsStatusSelectChangeQuick(event, id, selectEl) {
    if (!selectEl) return;
    const val = selectEl.value;
    if (val === 'Scheduled') {
        openScheduleDispatchModal(id, 'newsroom', selectEl);
    } else {
        selectEl.dataset.prevVal = val;
        quickUpdateNewsStatus(id, 'status', val);
    }
}

// ⚡ Quick Status Update
async function quickUpdateNewsStatus(id, field, value) {
    try {
        const payload = {
            action: 'update_status',
            id: id,
            [field]: value
        };

        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            showToast("Publishing status updated.", "success");
            loadNewsroomDispatches();
            if (typeof updateGlobalSidebarBadges === 'function') updateGlobalSidebarBadges();
        } else {
            showToast(data.message || "Failed to update status", "error");
        }
    } catch (err) {
        showToast("Status update failed.", "error");
    }
}

// 🔗 1-Click / OnChange Quick Update for Published Story Link (DP or PT)
async function quickUpdateNewsLink(id, field, value) {
    if (!id) return;
    let updateField = 'link';
    let updateVal = value;
    if (typeof field === 'string' && (field === 'link' || field === 'pt_link')) {
        updateField = field;
    } else if (typeof field === 'string') {
        updateVal = field;
    }

    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_link',
                id: id,
                field: updateField,
                val: (updateVal || '').trim()
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(`Story ${updateField === 'pt_link' ? 'PT' : 'DP'} link saved.`, "success");
            // Update in-memory item
            const item = NewsState.dispatches.find(d => d.id == id);
            if (item) {
                if (updateField === 'pt_link') item.pt_link = (updateVal || '').trim();
                else item.link = (updateVal || '').trim();
                renderNewsroomMatrix(NewsState.dispatches);
            }
        } else {
            showToast(data.message || "Failed to save link", "error");
        }
    } catch (err) {
        showToast("Network error saving story link.", "error");
    }
}

// ➕ Open News Dispatch Modal
function openNewsDispatchModal() {
    const form = document.getElementById('dispatch-news-form');
    if (form) form.reset();

    const dateInput = document.getElementById('news-dispatch-date');
    if (dateInput) dateInput.value = new Date().toISOString().split('T')[0];

    const timeInput = document.getElementById('news-dispatch-time');
    if (timeInput) timeInput.value = new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

    // Handle sender selection: hidden for regular employee, visible for HOD/Admin
    const user = NewsState.currentUser || AppState.currentUser || {};
    const isElevated = (NewsState.currentUser && NewsState.currentUser.is_hod === true) 
        || (user && ['hod', 'admin', 'super_admin'].includes(user.role)) 
        || (user && user.designation && (user.designation.toLowerCase().includes('hod') || user.designation.toLowerCase().includes('head') || user.designation.toLowerCase().includes('director') || user.designation.toLowerCase().includes('manager')));

    const senderGroup = document.getElementById('news-sender-group');
    const senderSelect = document.getElementById('news-dispatch-sender');
    const senderHidden = document.getElementById('news-dispatch-sender-id');

    if (senderHidden) {
        senderHidden.value = user.id || '';
    }

    if (senderGroup) {
        senderGroup.style.display = isElevated ? 'block' : 'none';
        if (isElevated && senderSelect && user.id) {
            senderSelect.value = user.id;
        }
    }

    openModal('dispatch-news-modal');
}

// 🚀 Handle New Story Submission
async function handleNewsDispatchSubmit(event) {
    event.preventDefault();

    const title = document.getElementById('news-dispatch-title')?.value.trim();
    const path = document.getElementById('news-dispatch-path')?.value.trim();
    const channel = document.getElementById('news-dispatch-channel')?.value;
    
    const senderSelect = document.getElementById('news-dispatch-sender');
    const senderHidden = document.getElementById('news-dispatch-sender-id');
    const user = NewsState.currentUser || AppState.currentUser || {};
    const isElevated = (NewsState.currentUser && NewsState.currentUser.is_hod === true) 
        || (user && ['hod', 'admin', 'super_admin'].includes(user.role));

    let senderId = null;
    if (isElevated && senderSelect && senderSelect.value) {
        senderId = senderSelect.value;
    } else if (senderHidden && senderHidden.value) {
        senderId = senderHidden.value;
    } else {
        senderId = user.id || null;
    }

    const now = new Date();
    const autoDate = now.toISOString().split('T')[0];
    const autoTime = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

    const date = document.getElementById('news-dispatch-date')?.value || autoDate;
    const time = document.getElementById('news-dispatch-time')?.value?.trim() || autoTime;
    const link = document.getElementById('news-dispatch-link')?.value.trim();

    if (!title) {
        showToast("Story title is required.", "error");
        return;
    }

    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'create',
                title: title,
                path_whatsapp: path,
                channel: channel,
                sender_id: senderId,
                dispatch_date: date,
                dispatch_time: time,
                link: link
            })
        });

        const rawText = await res.text();
        let data = null;
        try {
            data = JSON.parse(rawText);
        } catch (parseErr) {
            console.error("Non-JSON server response:", rawText);
            if (res.status === 401 || res.status === 403) {
                showToast("Session expired or permission denied. Please refresh the page and log in again.", "error");
            } else {
                showToast(`Server returned an error (${res.status}). Please refresh and try again.`, "error");
            }
            return;
        }

        if (data.success) {
            showToast(data.message, "success");
            closeModal('dispatch-news-modal');
            loadNewsroomDispatches();
        } else {
            showToast(data.message || "Dispatch failed.", "error");
        }
    } catch (err) {
        console.error("Dispatch story fetch error:", err);
        showToast("Cannot connect to Worksheet server. Please check your network connection.", "error");
    }
}

// ✏️ Open Full Edit Modal
function openEditNewsDispatchModal(id) {
    const canManage = (NewsState.canManageDigital === true) || (AppState.currentUser && (['admin', 'super_admin'].includes(AppState.currentUser.role) || (AppState.currentUser.department_name && AppState.currentUser.department_name.toLowerCase().includes('digital'))));
    const canAddLinks = (NewsState.canAddLinks === true) || canManage;
    const canUpdateLinks = (NewsState.canUpdateLinks === true);
    if (!canManage) {
        showToast("Access Denied: News Room staff cannot edit records once dispatched to Digital.", "warning");
        return;
    }

    const item = NewsState.dispatches.find(d => d.id === id);
    if (!item) return;

    NewsState.currentEditId = id;

    document.getElementById('edit-news-id').value = item.id;
    document.getElementById('edit-news-title').value = item.title || '';
    document.getElementById('edit-news-channel').value = item.channel || 'Discover Pakistan';
    document.getElementById('edit-news-path').value = item.path_whatsapp || '';
    document.getElementById('edit-news-date').value = item.dispatch_date || '';
    document.getElementById('edit-news-sender').value = item.sender_name || '';
    document.getElementById('edit-news-time').value = item.dispatch_time || '';

    const isMovedToPt = (item.moved_to_pt == 1 || item.dp_status === 'Move to PT' || item.pt_status === 'Move to PT');
    const chkMoved = document.getElementById('edit-news-moved-to-pt');
    if (chkMoved) chkMoved.checked = isMovedToPt;

    let modalStatus = 'Pending';
    if (item.pt_status === 'Published' || item.dp_status === 'Published on PT' || item.dp_status === 'Published') {
        modalStatus = 'Published';
    } else if (isMovedToPt) {
        modalStatus = 'Move to PT';
    } else if (item.dp_status === 'Scheduled' || item.pt_status === 'Scheduled') {
        modalStatus = 'Scheduled';
    } else if (item.dp_status === 'In Progress' || item.pt_status === 'In Progress') {
        modalStatus = 'In Progress';
    } else if (item.dp_status === 'Correction' || item.pt_status === 'Correction') {
        modalStatus = 'Correction';
    } else if (item.dp_status === 'Violation' || item.pt_status === 'Violation') {
        modalStatus = 'Violation';
    } else if (item.dp_status === 'Expire' || item.pt_status === 'Expire') {
        modalStatus = 'Expire';
    } else if (item.dp_status === 'Rejected' || item.pt_status === 'Rejected') {
        modalStatus = 'Rejected';
    } else {
        modalStatus = item.dp_status || item.pt_status || 'Pending';
    }

    const statusSel = document.getElementById('edit-news-status');
    if (statusSel) statusSel.value = modalStatus;

    const pubTimeInput = document.getElementById('edit-news-publish-time');
    if (pubTimeInput) pubTimeInput.value = item.pt_time || item.dp_time || '';

    if (document.getElementById('edit-news-dp-status')) document.getElementById('edit-news-dp-status').value = item.dp_status || '';
    if (document.getElementById('edit-news-dp-time')) document.getElementById('edit-news-dp-time').value = item.dp_time || '';
    if (document.getElementById('edit-news-pt-status')) document.getElementById('edit-news-pt-status').value = item.pt_status || '';
    if (document.getElementById('edit-news-pt-time')) document.getElementById('edit-news-pt-time').value = item.pt_time || '';
    document.getElementById('edit-news-publisher').value = item.publisher_id || '';
    document.getElementById('edit-news-rating').value = item.rating || '';
    document.getElementById('edit-news-remarks').value = item.remarks || '';

    const canUpdateExisting = (NewsState.canUpdateLinks === true);
    const linkInput = document.getElementById('edit-news-link');
    if (linkInput) {
        linkInput.value = item.link || '';
        const dpLocked = !canUpdateExisting && Boolean(item.link && item.link.trim());
        linkInput.readOnly = dpLocked;
        linkInput.style.opacity = dpLocked ? '0.72' : '1';
        linkInput.title = dpLocked ? 'Link already added — only Digital HOD can update existing links' : '';
    }
    updateEditNewsLinkButton(item.link || '', 'edit-news-link-btn');

    const ptLinkInput = document.getElementById('edit-news-pt-link');
    if (ptLinkInput) {
        ptLinkInput.value = item.pt_link || '';
        const ptLocked = !canUpdateExisting && Boolean(item.pt_link && item.pt_link.trim());
        ptLinkInput.readOnly = ptLocked;
        ptLinkInput.style.opacity = ptLocked ? '0.72' : '1';
        ptLinkInput.title = ptLocked ? 'Link already added — only Digital HOD can update existing links' : '';
    }
    updateEditNewsLinkButton(item.pt_link || '', 'edit-news-pt-link-btn');

    // Handle Scheduled Date & Time field
    const schedInput = document.getElementById('edit-news-scheduled-at');
    const schedWrap = document.getElementById('edit-news-scheduled-wrap');
    if (schedInput) {
        if (item.scheduled_at) {
            schedInput.value = item.scheduled_at.substring(0, 16).replace(' ', 'T');
        } else {
            schedInput.value = '';
        }
    }
    if (schedWrap) {
        schedWrap.style.display = (modalStatus === 'Scheduled') ? 'block' : 'none';
    }

    openModal('edit-news-dispatch-modal');
}

function toggleEditNewsScheduleInput(status) {
    const wrap = document.getElementById('edit-news-scheduled-wrap');
    if (!wrap) return;
    if (status === 'Scheduled') {
        wrap.style.display = 'block';
        const input = document.getElementById('edit-news-scheduled-at');
        if (input && !input.value) {
            const defaultDate = new Date(Date.now() + 30 * 60 * 1000);
            const localIso = new Date(defaultDate.getTime() - defaultDate.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
            input.value = localIso;
        }
    } else {
        wrap.style.display = 'none';
    }
}

function updateEditNewsLinkButton(val, btnId = 'edit-news-link-btn') {
    const btn = document.getElementById(btnId);
    if (!btn) return;
    const clean = (val || '').trim();
    if (clean) {
        btn.href = clean;
        btn.style.display = 'inline-flex';
    } else {
        btn.style.display = 'none';
    }
}

function handleNewsModalDpStatusChange(status) {
    const timeInput = document.getElementById('edit-news-dp-time');
    if (timeInput && status && !timeInput.value) {
        timeInput.value = new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
}

function handleNewsModalPtStatusChange(status) {
    const timeInput = document.getElementById('edit-news-pt-time');
    if (timeInput && status && !timeInput.value) {
        timeInput.value = new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    if (status === 'Published') {
        const dpSelect = document.getElementById('edit-news-dp-status');
        if (dpSelect && (!dpSelect.value || dpSelect.value === 'Pending' || dpSelect.value === 'Move to PT')) {
            dpSelect.value = 'Published on PT';
            const dpTime = document.getElementById('edit-news-dp-time');
            if (dpTime && !dpTime.value) {
                dpTime.value = new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            }
        }
    }
}

// 💾 Save Edit Changes
async function handleEditNewsSubmit(event) {
    event.preventDefault();
    const id = document.getElementById('edit-news-id')?.value;
    if (!id) return;

    const payload = {
        action: 'update_dispatch',
        id: id,
        title: document.getElementById('edit-news-title')?.value.trim(),
        channel: document.getElementById('edit-news-channel')?.value,
        path_whatsapp: document.getElementById('edit-news-path')?.value.trim(),
        dispatch_date: document.getElementById('edit-news-date')?.value,
        dispatch_time: document.getElementById('edit-news-time')?.value.trim(),
        link: document.getElementById('edit-news-link')?.value.trim(),
        pt_link: document.getElementById('edit-news-pt-link')?.value.trim(),
        status: document.getElementById('edit-news-status')?.value || '',
        scheduled_at: document.getElementById('edit-news-scheduled-at')?.value || '',
        publish_time: document.getElementById('edit-news-publish-time')?.value.trim() || '',
        moved_to_pt: document.getElementById('edit-news-moved-to-pt')?.checked ? 1 : 0,
        dp_status: document.getElementById('edit-news-dp-status')?.value || '',
        dp_time: document.getElementById('edit-news-dp-time')?.value.trim() || '',
        pt_status: document.getElementById('edit-news-pt-status')?.value || '',
        pt_time: document.getElementById('edit-news-pt-time')?.value.trim() || '',
        publisher_id: document.getElementById('edit-news-publisher')?.value,
        rating: document.getElementById('edit-news-rating')?.value,
        remarks: document.getElementById('edit-news-remarks')?.value.trim()
    };

    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.success) {
            showToast("Record updated successfully.", "success");
            closeModal('edit-news-dispatch-modal');
            loadNewsroomDispatches();
        } else {
            showToast(data.message || "Failed to update record.", "error");
        }
    } catch (err) {
        showToast("Network error updating dispatch record.", "error");
    }
}

// 🗑️ Delete Story Dispatch
async function deleteNewsDispatch() {
    if (!NewsState.currentEditId) return;
    const confirmed = await showConfirmDialog({
        title: "Delete News Dispatch",
        message: "Are you sure you want to permanently delete this news dispatch record?",
        detail: "This dispatch entry will be removed from News Handover.",
        confirmText: "Delete Dispatch",
        cancelText: "Cancel",
        type: "danger",
        icon: "🗑️"
    });
    if (!confirmed) return;

    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete',
                id: NewsState.currentEditId
            })
        });
        const data = await res.json();

        if (data.success) {
            showToast("Record deleted successfully.", "success");
            closeModal('edit-news-dispatch-modal');
            loadNewsroomDispatches();
        } else {
            showToast(data.message || "Failed to delete record.", "error");
        }
    } catch (err) {
        showToast("Error deleting record.", "error");
    }
}

// 🔍 Filter Controls & Interactive KPI Card Clicking
function filterNewsByCard(cardType) {
    const statusSelect = document.getElementById('news-filter-status');
    const channelSelect = document.getElementById('news-filter-channel');
    if (!statusSelect) return;

    if (cardType === 'all') {
        statusSelect.value = 'all';
    } else if (cardType === 'published_dp') {
        statusSelect.value = 'published_dp';
    } else if (cardType === 'published_pt') {
        statusSelect.value = 'published_pt';
    } else if (cardType === 'Move to PT') {
        statusSelect.value = 'Move to PT';
    } else if (cardType === 'Correction') {
        statusSelect.value = 'Correction';
    } else if (cardType === 'Pending' || cardType === 'pending') {
        statusSelect.value = 'Pending';
    } else if (cardType === 'In Progress' || cardType === 'in_progress') {
        statusSelect.value = 'In Progress';
    } else if (cardType === 'Scheduled' || cardType === 'scheduled') {
        statusSelect.value = 'Scheduled';
    }

    highlightActiveNewsCard(statusSelect.value);
    loadNewsroomDispatches();
}

function handleNewsStatusSelectChange() {
    const statusVal = document.getElementById('news-filter-status')?.value || 'all';
    highlightActiveNewsCard(statusVal);
    loadNewsroomDispatches();
}

function highlightActiveNewsCard(statusVal) {
    const allCards = document.querySelectorAll('.news-kpi-card');
    allCards.forEach(c => c.classList.remove('active-card'));

    let activeCardId = null;
    if (statusVal === 'all') activeCardId = 'card-news-stat-total';
    else if (statusVal === 'published_dp') activeCardId = 'card-news-stat-dp';
    else if (statusVal === 'published_pt') activeCardId = 'card-news-stat-pt';
    else if (statusVal === 'Move to PT') activeCardId = 'card-news-stat-move-pt';
    else if (statusVal === 'Correction' || statusVal === 'Violation') activeCardId = 'card-news-stat-corrections';
    else if (statusVal === 'Pending' || statusVal === 'pending') activeCardId = 'card-news-stat-pending';
    else if (statusVal === 'In Progress' || statusVal === 'in_progress') activeCardId = 'card-news-stat-inprogress';
    else if (statusVal === 'Scheduled' || statusVal === 'scheduled') activeCardId = 'card-news-stat-scheduled';

    if (activeCardId) {
        const el = document.getElementById(activeCardId);
        if (el) el.classList.add('active-card');
    }
}

function debounceNewsSearch() {
    clearTimeout(NewsState.searchTimeout);
    NewsState.searchTimeout = setTimeout(() => {
        loadNewsroomDispatches();
    }, 300);
}

function resetNewsFilters() {
    const fromEl = document.getElementById('news-filter-from');
    if (fromEl) fromEl.value = '';
    const toEl = document.getElementById('news-filter-to');
    if (toEl) toEl.value = '';
    const cEl = document.getElementById('news-filter-channel');
    if (cEl) cEl.value = 'all';
    const sEl = document.getElementById('news-filter-status');
    if (sEl) sEl.value = 'all';
    const qEl = document.getElementById('news-search-input');
    if (qEl) qEl.value = '';

    highlightActiveNewsCard('all');
    loadNewsroomDispatches();
}

// 📊 Export to CSV
function exportNewsroomCsv() {
    if (!NewsState.dispatches || NewsState.dispatches.length === 0) {
        showToast("No records available to export.", "warning");
        return;
    }

    const headers = [
        "ID", "Date", "Title", "Path_WhatsApp", "Channel",
        "Sender", "Dispatch_Time", "DP_Link", "PT_Link", "Status", "Publish_Time",
        "Publisher", "Remarks", "Rating"
    ];

    const rows = NewsState.dispatches.map(d => {
        const isMovedToPt = (d.moved_to_pt == 1 || d.dp_status === 'Move to PT' || d.pt_status === 'Move to PT');
        let status = 'Pending';
        if (d.pt_status === 'Published' || d.dp_status === 'Published on PT' || d.dp_status === 'Published') {
            status = 'Published';
        } else if (isMovedToPt) {
            status = 'Move to PT';
        } else if (d.dp_status === 'Scheduled' || d.pt_status === 'Scheduled') {
            status = 'Scheduled';
        } else if (d.dp_status === 'In Progress' || d.pt_status === 'In Progress') {
            status = 'In Progress';
        } else {
            status = d.dp_status || d.pt_status || 'Pending';
        }
        const pubTime = d.pt_time || d.dp_time || '';

        return [
            d.id,
            `"${(d.dispatch_date || '').replace(/"/g, '""')}"`,
            `"${(d.title || '').replace(/"/g, '""')}"`,
            `"${(d.path_whatsapp || '').replace(/"/g, '""')}"`,
            `"${(d.channel || '').replace(/"/g, '""')}"`,
            `"${(d.sender_name || '').replace(/"/g, '""')}"`,
            `"${(d.dispatch_time || '').replace(/"/g, '""')}"`,
            `"${(d.link || '').replace(/"/g, '""')}"`,
            `"${(d.pt_link || '').replace(/"/g, '""')}"`,
            `"${status}"`,
            `"${pubTime.replace(/"/g, '""')}"`,
            `"${(d.publisher_name || '').replace(/"/g, '""')}"`,
            `"${(d.remarks || '').replace(/"/g, '""')}"`,
            `"${(d.rating || '').replace(/"/g, '""')}"`
        ];
    });

    const csvContent = "data:text/csv;charset=utf-8,\uFEFF" + [headers.join(","), ...rows.map(r => r.join(","))].join("\n");
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", `NewsRoom_Digital_Handover_${new Date().toISOString().split('T')[0]}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    showToast("📊 CSV file exported successfully!", "success");
}

// 🖨️ Print Report
function printNewsroomReport() {
    window.print();
}

// 🔗 Elegant Quick Published Links Modal (Add Once for News Room & Digital; Update for Digital HOD/Admin)
function openNewsLinksModal(id) {
    const item = NewsState.dispatches.find(d => d.id == id);
    if (!item) return;

    const hoverTip = document.getElementById('global-hover-preview');
    if (hoverTip) hoverTip.style.display = 'none';

    const canUpdate = (NewsState.canUpdateLinks === true);
    const dpVal = (item.link || '').trim();
    const ptVal = (item.pt_link || '').trim();
    const dpLocked = !canUpdate && Boolean(dpVal);
    const ptLocked = !canUpdate && Boolean(ptVal);

    const idEl = document.getElementById('news-quick-links-id');
    const titleEl = document.getElementById('news-quick-links-title');
    const headingEl = document.getElementById('news-quick-links-heading');
    const dpInput = document.getElementById('news-quick-link-dp');
    const ptInput = document.getElementById('news-quick-link-pt');
    const dpLockPill = document.getElementById('news-quick-link-dp-lock');
    const ptLockPill = document.getElementById('news-quick-link-pt-lock');
    const permNote = document.getElementById('news-quick-links-perm-note');
    const saveBtn = document.getElementById('btn-save-news-quick-links');

    if (idEl) idEl.value = item.id;
    if (titleEl) titleEl.textContent = item.title || 'News Story';
    if (headingEl) {
        headingEl.textContent = canUpdate ? 'Update Published Story Links' : ((dpVal || ptVal) ? 'Add Remaining Story Link' : 'Add Published Story Links');
    }

    if (dpInput) {
        dpInput.value = dpVal;
        dpInput.readOnly = dpLocked;
        dpInput.style.opacity = dpLocked ? '0.72' : '1';
        dpInput.style.cursor = dpLocked ? 'not-allowed' : '';
    }
    if (ptInput) {
        ptInput.value = ptVal;
        ptInput.readOnly = ptLocked;
        ptInput.style.opacity = ptLocked ? '0.72' : '1';
        ptInput.style.cursor = ptLocked ? 'not-allowed' : '';
    }
    if (dpLockPill) dpLockPill.style.display = dpLocked ? 'inline-flex' : 'none';
    if (ptLockPill) ptLockPill.style.display = ptLocked ? 'inline-flex' : 'none';
    if (permNote) permNote.style.display = canUpdate ? 'none' : 'block';
    if (saveBtn) saveBtn.style.display = (dpLocked && ptLocked) ? 'none' : 'inline-flex';

    updateEditNewsLinkButton(dpVal, 'news-quick-link-dp-open');
    updateEditNewsLinkButton(ptVal, 'news-quick-link-pt-open');

    openModal('modal-news-quick-links');
    setTimeout(() => {
        if (dpInput && !dpLocked && !dpVal) dpInput.focus();
        else if (ptInput && !ptLocked && !ptVal) ptInput.focus();
    }, 60);
}

function closeNewsLinksModal() {
    closeModal('modal-news-quick-links');
}

async function submitNewsLinksForm(e) {
    if (e) e.preventDefault();
    const id = parseInt(document.getElementById('news-quick-links-id')?.value || '0', 10);
    if (!id) return;

    const dpVal = (document.getElementById('news-quick-link-dp')?.value || '').trim();
    const ptVal = (document.getElementById('news-quick-link-pt')?.value || '').trim();
    const saveBtn = document.getElementById('btn-save-news-quick-links');

    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.textContent = '⏳ Saving...';
    }

    try {
        const res = await fetch('api/newsroom.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update_links',
                id: id,
                link: dpVal,
                pt_link: ptVal
            })
        });
        const data = await res.json();
        if (data.success) {
            showToast(data.message || 'Published story links saved successfully!', 'success');
            const item = NewsState.dispatches.find(d => d.id == id);
            if (item) {
                item.link = data.link !== undefined ? data.link : dpVal;
                item.pt_link = data.pt_link !== undefined ? data.pt_link : ptVal;
            }
            renderNewsroomMatrix(NewsState.dispatches);
            closeNewsLinksModal();
        } else {
            showToast(data.message || 'Failed to save links.', 'error');
        }
    } catch (err) {
        showToast('Network error saving links.', 'error');
    } finally {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = '💾 Save Links';
        }
    }
}

window.openNewsLinksModal = openNewsLinksModal;
window.closeNewsLinksModal = closeNewsLinksModal;
window.submitNewsLinksForm = submitNewsLinksForm;

// 🕒 Real-time client checker for due scheduled news posts
setInterval(() => {
    if (!NewsState.dispatches || NewsState.dispatches.length === 0) return;
    const now = new Date();
    const hasDueScheduled = NewsState.dispatches.some(d => {
        const isSched = (d.dp_status === 'Scheduled' || d.pt_status === 'Scheduled');
        if (!isSched || !d.scheduled_at) return false;
        const schedTime = new Date(d.scheduled_at.replace(' ', 'T'));
        return schedTime <= now;
    });
    if (hasDueScheduled) {
        loadNewsroomDispatches(true);
    }
}, 30000);
