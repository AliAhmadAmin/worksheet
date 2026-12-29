<?php
/**
 * OrbitSend WhatsApp Incoming Webhook Endpoint (Hardened for Live Production)
 *
 * Configure this URL in your OrbitSend Dashboard Webhook settings:
 * URL: https://your-domain/api/whatsapp_webhook.php?secret=YOUR_WEBHOOK_TOKEN
 * (or pass X-Webhook-Secret header matching webhook_token / ORBITSEND_WEBHOOK_SECRET)
 */

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/WhatsAppAttendanceService.php';

$service = new WhatsAppAttendanceService();
$settings = $service->getSettings();

// Minimal health ping on GET without leaking internal configuration
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    echo json_encode(['status' => 'ok']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Verify configured webhook secret token (fail closed on live domains if unset)
$expectedSecret = trim((string)($settings['webhook_token'] ?? (getenv('ORBITSEND_WEBHOOK_SECRET') ?: (getenv('WAPILOGIC_WEBHOOK_SECRET') ?: ''))));
$whHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$whIsLocal = (strpos($whHost, 'localhost') === 0 || strpos($whHost, '127.0.0.1') === 0 || PHP_SAPI === 'cli');
if ($expectedSecret === '' && !$whIsLocal) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Webhook secret is not configured.']);
    exit;
}
if ($expectedSecret !== '') {
    $providedSecret = trim((string)(
        $_SERVER['HTTP_X_WEBHOOK_SECRET']
        ?? $_GET['secret']
        ?? $_GET['token']
        ?? ''
    ));
    if ($providedSecret === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
        if (preg_match('/^Bearer\s+(.+)$/i', trim($_SERVER['HTTP_AUTHORIZATION']), $m)) {
            $providedSecret = trim($m[1]);
        }
    }
    if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid webhook signature.']);
        exit;
    }
}

try {
    $rawInput = file_get_contents('php://input');
    $payload = json_decode($rawInput, true);

    if (empty($payload)) {
        $payload = $_POST;
    }

    // Only write raw debug logs when explicitly enabled via APP_DEBUG=true in .env
    if (strtolower((string)(getenv('APP_DEBUG') ?: '')) === 'true') {
        @file_put_contents(
            __DIR__ . '/../scratch/webhook_requests.log',
            "[" . date('Y-m-d H:i:s') . "] METHOD: " . ($_SERVER['REQUEST_METHOD'] ?? 'POST') . " | BODY: " . ($rawInput ?: json_encode($_POST)) . "\n",
            FILE_APPEND
        );
    }

    if (empty($payload)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Empty webhook payload received.']);
        exit;
    }

    $result = $service->processIncomingMessage($payload);

    echo json_encode($result);
} catch (Throwable $e) {
    error_log('WhatsApp webhook error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Webhook processing error.'
    ]);
}
