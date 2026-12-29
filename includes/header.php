<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#059669">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="DP Portal">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="assets/img/icon-192.png">
    <meta name="csrf-token" content="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <title>WorkSheet Pro - Hourly Work & Task Management System</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <script>
        window.__INITIAL_USER__ = <?= !empty($authUser) ? json_encode($authUser) : 'null' ?>;
        window.__INITIAL_DATE__ = "<?= date('Y-m-d') ?>";
        window.__CSRF_TOKEN__ = "<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>";
        (function () {
            const token = window.__CSRF_TOKEN__;
            if (!token) return;
            const origFetch = window.fetch;
            if (typeof origFetch === 'function') {
                window.fetch = function (input, init) {
                    const method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
                    if (method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS') {
                        const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
                        const isSameOrigin = !/^https?:\/\//i.test(url) || url.indexOf(window.location.origin) === 0;
                        if (isSameOrigin) {
                            init = Object.assign({}, init || {});
                            const headers = new Headers(init.headers || (input && input.headers) || {});
                            if (!headers.has('X-CSRF-Token')) {
                                headers.set('X-CSRF-Token', token);
                            }
                            init.headers = headers;
                        }
                    }
                    return origFetch.call(this, input, init);
                };
            }
            if (window.XMLHttpRequest) {
                const origOpen = XMLHttpRequest.prototype.open;
                const origSend = XMLHttpRequest.prototype.send;
                XMLHttpRequest.prototype.open = function (method, url) {
                    this.__dpMethod = String(method || 'GET').toUpperCase();
                    this.__dpUrl = String(url || '');
                    return origOpen.apply(this, arguments);
                };
                XMLHttpRequest.prototype.send = function () {
                    const m = this.__dpMethod || 'GET';
                    const u = this.__dpUrl || '';
                    if (m !== 'GET' && m !== 'HEAD' && m !== 'OPTIONS' && (!/^https?:\/\//i.test(u) || u.indexOf(window.location.origin) === 0)) {
                        try { this.setRequestHeader('X-CSRF-Token', token); } catch (e) {}
                    }
                    return origSend.apply(this, arguments);
                };
            }
        })();
    </script>
</head>
<body>
