/**
 * Discover Pakistan Portal - Lightweight PWA Service Worker
 * Enables Chrome/Edge/iOS Install App & Real Background Web Push Notifications
 * Note: Never caches dynamic PHP/API calls so live operational data is always fresh.
 */

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

// Minimal fetch pass-through (satisfies PWA installability without stale-cache issues)
self.addEventListener('fetch', (event) => {
    return;
});

// Handle Incoming Web Push Notification (works even when Chrome/app is closed!)
self.addEventListener('push', (event) => {
    let data = {
        title: 'Discover Pakistan Portal',
        body: 'You have a new update.',
        url: 'index.php',
        tag: 'dp-notification',
        icon: 'assets/img/icon-192.png',
        badge: 'assets/img/icon-192.png'
    };

    if (event.data) {
        try {
            const parsed = event.data.json();
            data = Object.assign(data, parsed || {});
        } catch (e) {
            data.body = event.data.text() || data.body;
        }
    }

    const options = {
        body: data.body || '',
        icon: data.icon || 'assets/img/icon-192.png',
        badge: data.badge || 'assets/img/icon-192.png',
        tag: data.tag || 'dp-notification',
        renotify: true,
        vibrate: [120, 60, 120],
        data: {
            url: data.url || 'index.php'
        }
    };

    event.waitUntil(self.registration.showNotification(data.title || 'Discover Pakistan Portal', options));
});

// Open or focus the exact deep-linked page/stage when the user taps a notification
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetRel = (event.notification.data && event.notification.data.url) ? event.notification.data.url : 'index.php';
    const targetUrl = new URL(targetRel, self.registration.scope).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
                    client.focus();
                    if ('navigate' in client) {
                        return client.navigate(targetUrl).catch(() => client);
                    }
                    return client;
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
        })
    );
});
