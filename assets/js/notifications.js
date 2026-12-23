/**
 * Discover Pakistan Portal - Global In-App Notifications, PWA Install & Web Push Controller
 * Lightweight 25s active-tab polling + Service Worker + VAPID Web Push
 */

(function () {
    let notifPanelOpen = false;
    let notifLatestId = 0;
    let notifUnreadCount = 0;
    let notifPollTimer = null;
    let notifPollBusy = false;
    let vapidPublicKey = null;
    let pushSubscribed = false;
    let swRegistration = null;
    let deferredInstallPrompt = null;
    let notifFilterMode = 'all'; // 'all' | 'unread'
    let cachedNotifItems = [];
    let audioCtx = null;
    const basePageTitle = document.title;
    let soundEnabled = (localStorage.getItem('dp_notif_sound') !== '0');

    // Synthesize a clean, pleasant 2-tone crystal chime via Web Audio API (0 KB overhead, no MP3 needed)
    function unlockAudioCtx() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return null;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
            return audioCtx;
        } catch (e) {
            return null;
        }
    }

    function playNotificationChime(force = false) {
        if (!force && !soundEnabled) return;
        const ctx = unlockAudioCtx();
        if (!ctx || ctx.state !== 'running') return;
        try {
            const now = ctx.currentTime;
            // Two soft harmonic tones (A5 -> D6) with gentle envelope
            const playTone = (freq, startOffset, dur, peak) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + startOffset);
                gain.gain.setValueAtTime(0.0001, now + startOffset);
                gain.gain.exponentialRampToValueAtTime(peak, now + startOffset + 0.015);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + startOffset + dur);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + startOffset);
                osc.stop(now + startOffset + dur + 0.02);
            };
            playTone(880, 0, 0.16, 0.14);
            playTone(1174.66, 0.09, 0.24, 0.13);
        } catch (e) {
            // Silent if browser hasn't unlocked audio yet
        }
    }

    function triggerBellRingAnim() {
        document.querySelectorAll('.dp-notif-trigger').forEach(btn => {
            btn.classList.remove('dp-bell-ringing');
            void btn.offsetWidth;
            btn.classList.add('dp-bell-ringing');
        });
    }

    function updateSoundToggleUi() {
        const btn = document.getElementById('dp-btn-toggle-sound');
        if (!btn) return;
        btn.textContent = soundEnabled ? '🔊' : '🔇';
        btn.title = soundEnabled ? 'Sound alerts: On (click to mute)' : 'Sound alerts: Muted (click to unmute)';
        btn.classList.toggle('dp-notif-icon-active', soundEnabled);
    }

    window.toggleNotifSound = function () {
        soundEnabled = !soundEnabled;
        localStorage.setItem('dp_notif_sound', soundEnabled ? '1' : '0');
        updateSoundToggleUi();
        if (soundEnabled) {
            unlockAudioCtx();
            setTimeout(() => playNotificationChime(true), 40);
        }
    };

    window.setNotifFilter = function (mode) {
        notifFilterMode = (mode === 'unread') ? 'unread' : 'all';
        const bAll = document.getElementById('dp-ntab-all');
        const bUn = document.getElementById('dp-ntab-unread');
        if (bAll && bUn) {
            bAll.classList.toggle('active', notifFilterMode === 'all');
            bUn.classList.toggle('active', notifFilterMode === 'unread');
        }
        renderNotificationItems(cachedNotifItems);
    };

    window.clearReadNotifications = async function () {
        try {
            await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', clear_read: true })
            });
            loadNotificationsList();
        } catch (e) {}
    };

    function escNotif(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function stripLeadingEmoji(str) {
        if (!str) return '';
        // Strip leading emoji/symbol icons since the left badge already renders the category icon
        return String(str).replace(/^[\s\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{2300}-\u{23FF}\u{FE0F}\u{200D}]+/u, '').trim() || String(str);
    }

    function timeAgoLabel(dtStr) {
        if (!dtStr) return '';
        const t = new Date(dtStr.replace(' ', 'T')).getTime();
        if (isNaN(t)) return dtStr;
        const diffSec = Math.max(0, Math.floor((Date.now() - t) / 1000));
        if (diffSec < 45) return 'Now';
        if (diffSec < 3600) return `${Math.floor(diffSec / 60)}m`;
        if (diffSec < 86400) return `${Math.floor(diffSec / 3600)}h`;
        const days = Math.floor(diffSec / 86400);
        if (days < 7) return `${days}d`;
        return new Date(t).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
    }

    function isTodayStr(dtStr) {
        if (!dtStr) return false;
        const d = new Date(dtStr.replace(' ', 'T'));
        if (isNaN(d.getTime())) return false;
        const now = new Date();
        return d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth() && d.getDate() === now.getDate();
    }

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    function typeIconMeta(type) {
        const map = {
            stage_revision: { icon: '🔁', bg: 'rgba(239,68,68,0.14)', col: '#dc2626' },
            stage_approved: { icon: '✅', bg: 'rgba(16,185,129,0.14)', col: '#059669' },
            stage_done:     { icon: '📝', bg: 'rgba(59,130,246,0.14)', col: '#2563eb' },
            ready_digital:  { icon: '📡', bg: 'rgba(16,185,129,0.16)', col: '#059669' },
            mention:        { icon: '@',  bg: 'rgba(2,132,199,0.15)',  col: '#0284c7' },
            reply:          { icon: '↩️', bg: 'rgba(139,92,246,0.14)', col: '#7c3aed' },
            stage_chat:     { icon: '💬', bg: 'rgba(16,185,129,0.12)', col: '#059669' },
            program_assigned: { icon: '🎬', bg: 'rgba(16,185,129,0.14)', col: '#059669' },
            task_assigned:  { icon: '🎯', bg: 'rgba(37,99,235,0.14)',  col: '#1d4ed8' }
        };
        return map[type] || { icon: '🔔', bg: 'rgba(148,163,184,0.18)', col: '#475569' };
    }

    function updateBadgeCounts(cnt) {
        notifUnreadCount = Math.max(0, parseInt(cnt || 0, 10));
        document.querySelectorAll('.dp-notif-badge').forEach(b => {
            if (notifUnreadCount > 0) {
                b.textContent = notifUnreadCount > 99 ? '99+' : String(notifUnreadCount);
                b.style.display = 'inline-flex';
            } else {
                b.style.display = 'none';
            }
        });
        const hdrCount = document.getElementById('dp-notif-hdr-count');
        if (hdrCount) {
            hdrCount.textContent = notifUnreadCount > 99 ? '99+' : String(notifUnreadCount);
            hdrCount.style.display = notifUnreadCount > 0 ? 'inline-flex' : 'none';
        }
        const markAllBtn = document.getElementById('dp-btn-mark-all');
        if (markAllBtn) {
            markAllBtn.style.opacity = notifUnreadCount > 0 ? '1' : '0.45';
            markAllBtn.style.pointerEvents = notifUnreadCount > 0 ? 'auto' : 'none';
        }
        // Update browser tab title with live unread count (like WhatsApp Web / Slack)
        document.title = notifUnreadCount > 0 ? `(${notifUnreadCount}) ${basePageTitle}` : basePageTitle;
        const bUn = document.getElementById('dp-ntab-unread');
        if (bUn) bUn.textContent = notifUnreadCount > 0 ? `Unread (${notifUnreadCount})` : 'Unread';
    }

    function showLiveNotifToast(item) {
        if (!item) return;
        let stack = document.getElementById('dp-notif-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'dp-notif-toast-stack';
            stack.style.cssText = 'position: fixed; bottom: 18px; right: 18px; z-index: 10600; display: flex; flex-direction: column; gap: 8px; max-width: 340px; width: calc(100vw - 32px); pointer-events: none;';
            document.body.appendChild(stack);
        }

        const meta = typeIconMeta(item.type);
        const cleanTitle = stripLeadingEmoji(item.title);
        const card = document.createElement('div');
        card.style.cssText = 'pointer-events: auto; cursor: pointer; display: flex; align-items: flex-start; gap: 10px; padding: 11px 13px; border-radius: 12px; background: var(--bg-card); border: 1px solid var(--border-color); border-left: 4px solid #10b981; box-shadow: 0 12px 32px rgba(0,0,0,0.22); transition: opacity 0.25s ease, transform 0.25s ease;';
        card.innerHTML = `
            <div style="width: 32px; height: 32px; border-radius: 9px; background: ${meta.bg}; color: ${meta.col}; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex-shrink: 0;">${meta.icon}</div>
            <div style="flex: 1; min-width: 0;">
                <div style="font-size: 12.5px; font-weight: 700; color: var(--text-main); line-height: 1.35;">${escNotif(cleanTitle)}</div>
                ${item.body ? `<div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">${escNotif(item.body)}</div>` : ''}
            </div>
            <button type="button" onclick="event.stopPropagation(); this.parentElement.remove();" style="background: none; border: none; color: var(--text-muted); font-size: 14px; cursor: pointer; padding: 0 2px;">✕</button>
        `;
        card.onclick = () => openNotificationItem(item.id, item.link_url);
        stack.appendChild(card);

        setTimeout(() => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(8px)';
            setTimeout(() => card.remove(), 260);
        }, 6500);
    }

    async function loadNotificationsList() {
        const listEl = document.getElementById('dp-notif-list');
        if (!listEl) return;

        try {
            const res = await fetch('api/notifications.php?action=list&limit=30');
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            vapidPublicKey = data.vapid_public_key || null;
            notifLatestId = Math.max(notifLatestId, parseInt(data.latest_id || 0, 10));
            updateBadgeCounts(data.unread_count || 0);
            updatePushStatusUi(data.has_push_subscription);
            updateSoundToggleUi();

            cachedNotifItems = data.notifications || [];
            renderNotificationItems(cachedNotifItems);
        } catch (e) {
            // silent
        }
    }

    function renderNotificationItems(items) {
        const listEl = document.getElementById('dp-notif-list');
        if (!listEl) return;

        const filtered = notifFilterMode === 'unread'
            ? (items || []).filter(n => parseInt(n.is_read || 0, 10) === 0)
            : (items || []);

        if (filtered.length === 0) {
            listEl.innerHTML = `
                <div style="text-align: center; padding: 40px 20px; color: var(--text-muted);">
                    <div style="width: 44px; height: 44px; margin: 0 auto 10px; border-radius: 12px; background: var(--bg-card-elevated); display: flex; align-items: center; justify-content: center; font-size: 20px;">🔔</div>
                    <div style="font-size: 13px; font-weight: 700; color: var(--text-main);">${notifFilterMode === 'unread' ? 'No unread notifications' : 'All caught up'}</div>
                    <div style="font-size: 11.5px; margin-top: 3px; line-height: 1.4;">Mentions, approvals, revisions &amp; tasks will appear here.</div>
                </div>
            `;
            return;
        }

        const todayItems = [];
        const earlierItems = [];
        filtered.forEach(n => {
            if (isTodayStr(n.created_at)) todayItems.push(n);
            else earlierItems.push(n);
        });
        const showGroups = todayItems.length > 0 && earlierItems.length > 0;

        const renderRow = (n) => {
            const meta = typeIconMeta(n.type);
            const unread = parseInt(n.is_read || 0, 10) === 0;
            const cleanTitle = stripLeadingEmoji(n.title);
            const safeUrl = escNotif(n.link_url || 'index.php').replace(/'/g, "\\'");
            return `
                <div class="dp-notif-row ${unread ? 'unread' : ''}" onclick="openNotificationItem(${n.id}, '${safeUrl}')">
                    <div class="dp-notif-ava" style="background: ${meta.bg}; color: ${meta.col};">${meta.icon}</div>
                    <div class="dp-notif-content">
                        <div class="dp-notif-top">
                            <div class="dp-notif-row-title">${escNotif(cleanTitle)}</div>
                            <div class="dp-notif-time-wrap">
                                <span class="dp-notif-time">${timeAgoLabel(n.created_at)}</span>
                                ${unread ? '<span class="dp-notif-dot"></span>' : ''}
                            </div>
                        </div>
                        ${n.body ? `<div class="dp-notif-body">${escNotif(n.body)}</div>` : ''}
                    </div>
                </div>
            `;
        };

        let html = '';
        if (showGroups) {
            html += `<div class="dp-notif-group-lbl">Today</div>` + todayItems.map(renderRow).join('');
            html += `<div class="dp-notif-group-lbl">Earlier</div>` + earlierItems.map(renderRow).join('');
        } else {
            html = filtered.map(renderRow).join('');
        }
        listEl.innerHTML = html;
    }

    async function pollUnreadNotifications() {
        if (document.hidden || notifPollBusy || !window.__INITIAL_USER__) return;
        notifPollBusy = true;
        try {
            const res = await fetch(`api/notifications.php?action=unread_count&after_id=${notifLatestId}`);
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            const prevLatest = notifLatestId;
            notifLatestId = Math.max(notifLatestId, parseInt(data.latest_id || 0, 10));
            updateBadgeCounts(data.unread_count || 0);

            const newItems = data.new_items || [];
            if (prevLatest > 0 && newItems.length > 0) {
                const newest = newItems[0];
                playNotificationChime();
                triggerBellRingAnim();
                showLiveNotifToast(newest);
                // If user is in another tab and browser Notification permission is granted (and not already receiving push), show native OS banner
                if (document.hidden && !pushSubscribed && 'Notification' in window && Notification.permission === 'granted') {
                    try {
                        const osNotif = new Notification(newest.title || 'Discover Pakistan Portal', {
                            body: newest.body || '',
                            icon: 'assets/img/icon-192.png',
                            tag: 'dp-live-' + newest.id
                        });
                        osNotif.onclick = () => {
                            window.focus();
                            openNotificationItem(newest.id, newest.link_url);
                        };
                    } catch (e) {}
                }
                if (notifPanelOpen) loadNotificationsList();
            }
        } catch (e) {
            // silent
        } finally {
            notifPollBusy = false;
        }
    }

    window.toggleNotificationsPanel = function (e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('dp-notif-panel');
        if (!panel) return;
        notifPanelOpen = !notifPanelOpen;
        panel.style.display = notifPanelOpen ? 'flex' : 'none';
        if (notifPanelOpen) {
            loadNotificationsList();
        }
    };

    window.closeNotificationsPanel = function () {
        const panel = document.getElementById('dp-notif-panel');
        if (panel) panel.style.display = 'none';
        notifPanelOpen = false;
    };

    window.openNotificationItem = async function (notifId, linkUrl) {
        try {
            await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_read', id: notifId })
            });
        } catch (e) {}

        closeNotificationsPanel();
        const target = linkUrl || 'index.php';

        // If already on fresh_programs.php and link has open_prog, open workspace directly without reload!
        if (window.location.pathname.endsWith('fresh_programs.php') && target.includes('open_prog=') && typeof window.openProgramWorkspace === 'function') {
            try {
                const u = new URL(target, window.location.href);
                const pid = parseInt(u.searchParams.get('open_prog') || '0', 10);
                const stKey = u.searchParams.get('stage') || null;
                if (pid > 0) {
                    window.openProgramWorkspace(pid, stKey);
                    pollUnreadNotifications();
                    return;
                }
            } catch (e) {}
        }

        window.location.href = target;
    };

    window.markAllNotificationsRead = async function () {
        try {
            const res = await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_read', all: true })
            });
            const data = await res.json();
            if (data.success) {
                updateBadgeCounts(0);
                loadNotificationsList();
            }
        } catch (e) {}
    };

    // === PWA Service Worker & Web Push Registration ===
    function isSecureForPush() {
        return (window.isSecureContext || location.hostname === 'localhost' || location.hostname === '127.0.0.1');
    }

    async function initPwaAndPush() {
        if (!('serviceWorker' in navigator) || !isSecureForPush()) {
            updatePushStatusUi(false);
            return;
        }
        try {
            swRegistration = await navigator.serviceWorker.register('./sw.js', { scope: './' });
            if ('PushManager' in window) {
                const existingSub = await swRegistration.pushManager.getSubscription();
                pushSubscribed = !!existingSub;
                updatePushStatusUi(pushSubscribed);
            }
        } catch (e) {
            // Non-fatal on HTTP LAN
        }
    }

    function syncNotifFooterVisibility() {
        const footer = document.getElementById('dp-notif-footer');
        const pushBtn = document.getElementById('dp-btn-toggle-push');
        const installBtn = document.getElementById('dp-btn-install-pwa');
        if (!footer) return;
        const showPush = pushBtn && pushBtn.style.display !== 'none';
        const showInstall = installBtn && installBtn.style.display !== 'none';
        footer.style.display = (showPush || showInstall) ? 'flex' : 'none';
    }

    function updatePushStatusUi(isSubscribedFromServer) {
        const btn = document.getElementById('dp-btn-toggle-push');
        const hdrBtn = document.getElementById('dp-btn-push-hdr');
        const hint = document.getElementById('dp-push-hint');
        if (!btn) return;

        const supported = ('serviceWorker' in navigator) && ('PushManager' in window) && ('Notification' in window) && isSecureForPush();
        if (!supported) {
            if (hdrBtn) hdrBtn.style.display = 'none';
            btn.style.display = 'inline-flex';
            btn.innerHTML = '<span>🔒</span><span>Push Needs HTTPS</span>';
            btn.disabled = true;
            btn.style.opacity = '0.65';
            if (hint) {
                hint.style.display = 'block';
                hint.textContent = 'In-app bell works now. Lock-screen PWA Push activates automatically over HTTPS or localhost.';
            }
            syncNotifFooterVisibility();
            return;
        }

        if (Notification.permission === 'denied') {
            if (hdrBtn) hdrBtn.style.display = 'none';
            btn.style.display = 'inline-flex';
            btn.innerHTML = '<span>🔕</span><span>Push Blocked</span>';
            btn.disabled = false;
            btn.style.opacity = '1';
            if (hint) {
                hint.style.display = 'block';
                hint.textContent = 'Notifications are blocked in Chrome site settings. Click the lock icon in the address bar to allow.';
            }
            syncNotifFooterVisibility();
            return;
        }

        if (pushSubscribed) {
            // Hide footer CTA once enabled; keep subtle active bell toggle in header to disable anytime
            btn.style.display = 'none';
            if (hdrBtn) hdrBtn.style.display = 'inline-flex';
            if (hint) hint.style.display = 'none';
        } else {
            if (hdrBtn) hdrBtn.style.display = 'none';
            btn.style.display = 'inline-flex';
            btn.disabled = false;
            btn.style.opacity = '1';
            btn.innerHTML = '<span>🔔</span><span>Enable Push</span>';
            if (hint) hint.style.display = 'none';
        }
        syncNotifFooterVisibility();
    }

    window.toggleBrowserPushNotifications = async function () {
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !isSecureForPush()) {
            alert('Browser Push Notifications require HTTPS or localhost.');
            return;
        }

        if (!swRegistration) {
            swRegistration = await navigator.serviceWorker.register('./sw.js', { scope: './' });
        }

        const existing = await swRegistration.pushManager.getSubscription();
        if (existing) {
            // Unsubscribe
            const endpoint = existing.endpoint;
            await existing.unsubscribe();
            await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'remove_subscription', endpoint })
            });
            pushSubscribed = false;
            updatePushStatusUi(false);
            if (typeof window.showToast === 'function') window.showToast('Push notifications disabled on this device.');
            return;
        }

        // Request permission
        const perm = await Notification.requestPermission();
        if (perm !== 'granted') {
            updatePushStatusUi(false);
            alert('Please allow notifications in your browser to receive lock-screen alerts.');
            return;
        }

        if (!vapidPublicKey) {
            const res = await fetch('api/notifications.php?action=list&limit=1');
            const d = await res.json();
            vapidPublicKey = d.vapid_public_key || null;
        }
        if (!vapidPublicKey) {
            alert('Server VAPID key could not be initialized. Check OpenSSL configuration.');
            return;
        }

        try {
            const sub = await swRegistration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(vapidPublicKey)
            });
            const subJson = sub.toJSON();
            const res = await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'save_subscription',
                    endpoint: subJson.endpoint,
                    p256dh: subJson.keys?.p256dh || '',
                    auth: subJson.keys?.auth || ''
                })
            });
            const data = await res.json();
            if (data.success) {
                pushSubscribed = true;
                updatePushStatusUi(true);
                if (typeof window.showToast === 'function') window.showToast('🔔 Push notifications enabled!');
                // Fire quick confirmation test push
                fetch('api/notifications.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'test_push' })
                }).then(() => loadNotificationsList());
            } else {
                alert(data.message || 'Could not save push subscription.');
            }
        } catch (err) {
            console.error('Push subscribe error:', err);
            alert('Could not enable push notifications on this browser.');
        }
    };

    // === Chrome / Edge / Android "Install App" Prompt ===
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredInstallPrompt = e;
        const btn = document.getElementById('dp-btn-install-pwa');
        if (btn) btn.style.display = 'inline-flex';
        syncNotifFooterVisibility();
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        const btn = document.getElementById('dp-btn-install-pwa');
        if (btn) btn.style.display = 'none';
        syncNotifFooterVisibility();
    });

    window.triggerPwaInstall = async function () {
        if (!deferredInstallPrompt) return;
        deferredInstallPrompt.prompt();
        const choice = await deferredInstallPrompt.userChoice;
        if (choice && choice.outcome === 'accepted') {
            deferredInstallPrompt = null;
            const btn = document.getElementById('dp-btn-install-pwa');
            if (btn) btn.style.display = 'none';
            syncNotifFooterVisibility();
        }
    };

    // Close notification dropdown on outside click or Escape
    document.addEventListener('mousedown', (e) => {
        if (!notifPanelOpen) return;
        const panel = document.getElementById('dp-notif-panel');
        if (panel && !panel.contains(e.target) && !e.target.closest('.dp-notif-trigger')) {
            closeNotificationsPanel();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && notifPanelOpen) closeNotificationsPanel();
    });

    // Unlock Web Audio cleanly on first user interaction so notification chime always plays
    ['click', 'touchstart', 'keydown'].forEach(evt => {
        document.addEventListener(evt, unlockAudioCtx, { once: true, passive: true });
    });

    document.addEventListener('DOMContentLoaded', () => {
        if (!window.__INITIAL_USER__) return;
        updateSoundToggleUi();
        initPwaAndPush();
        pollUnreadNotifications();
        // Lightweight 25s poll (automatically skips when tab is hidden)
        notifPollTimer = setInterval(pollUnreadNotifications, 25000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) pollUnreadNotifications();
        });
    });
})();
