<?php
/**
 * Discover Pakistan Portal - Notifications & PWA Web Push API
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/api_auth.php';
dpVerifySameOrigin();

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$sessionVersion = isset($_SESSION['session_version']) ? (int)$_SESSION['session_version'] : null;
if (!$currentUserId) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Release PHP session lock immediately before DB connection so parallel requests never block
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/notifications_helper.php';

$pdo = getDbConnection();
$stmtActive = $pdo->prepare("SELECT is_active, deleted_at, COALESCE(can_login, 1) AS can_login, COALESCE(session_version, 1) AS session_version FROM employees WHERE id = ? LIMIT 1");
$stmtActive->execute([$currentUserId]);
$uActive = $stmtActive->fetch(PDO::FETCH_ASSOC);
if (
    !$uActive ||
    (int)$uActive['is_active'] !== 1 ||
    !empty($uActive['deleted_at']) ||
    (int)$uActive['can_login'] !== 1 ||
    ($sessionVersion !== null && (int)$uActive['session_version'] !== $sessionVersion)
) {
    http_response_code(401);
    echo json_encode(['success' => false, 'code' => 'SESSION_REVOKED', 'message' => 'Session expired or access disabled']);
    exit;
}
dpEnsureNotificationsSchema($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$data = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    $data = is_array($decoded) ? $decoded : $_POST;
    $action = $data['action'] ?? $action;
}

switch ($action) {
    case 'list':
        $limit = min(50, max(5, (int)($_GET['limit'] ?? 25)));
        $stmt = $pdo->prepare("
            SELECT n.id, n.type, n.title, n.body, n.link_url, n.is_read, n.created_at,
                   a.name as actor_name
            FROM app_notifications n
            LEFT JOIN employees a ON n.actor_id = a.id
            WHERE n.user_id = ?
            ORDER BY n.id DESC
            LIMIT {$limit}
        ");
        $stmt->execute([$currentUserId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND is_read = 0");
        $stmtCnt->execute([$currentUserId]);
        $unread = (int)$stmtCnt->fetchColumn();

        $vapid = dpGetOrCreateVapidKeys($pdo);
        $stmtSub = $pdo->prepare("SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?");
        $stmtSub->execute([$currentUserId]);
        $hasPush = ((int)$stmtSub->fetchColumn()) > 0;

        $latestId = !empty($items) ? (int)$items[0]['id'] : 0;

        echo json_encode([
            'success' => true,
            'notifications' => $items,
            'unread_count' => $unread,
            'latest_id' => $latestId,
            'vapid_public_key' => $vapid ? $vapid['public_key'] : null,
            'has_push_subscription' => $hasPush,
            'push_supported' => (bool)$vapid
        ]);
        break;

    case 'unread_count':
        $afterId = (int)($_GET['after_id'] ?? 0);
        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND is_read = 0");
        $stmtCnt->execute([$currentUserId]);
        $unread = (int)$stmtCnt->fetchColumn();

        $newItems = [];
        $latestId = $afterId;
        if ($afterId > 0) {
            $stmtNew = $pdo->prepare("
                SELECT n.id, n.type, n.title, n.body, n.link_url, n.is_read, n.created_at,
                       a.name as actor_name
                FROM app_notifications n
                LEFT JOIN employees a ON n.actor_id = a.id
                WHERE n.user_id = ? AND n.id > ?
                ORDER BY n.id DESC
                LIMIT 5
            ");
            $stmtNew->execute([$currentUserId, $afterId]);
            $newItems = $stmtNew->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($newItems)) {
                $latestId = (int)$newItems[0]['id'];
            }
        } else {
            $stmtMax = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM app_notifications WHERE user_id = ?");
            $stmtMax->execute([$currentUserId]);
            $latestId = (int)$stmtMax->fetchColumn();
        }

        echo json_encode([
            'success' => true,
            'unread_count' => $unread,
            'latest_id' => $latestId,
            'new_items' => $newItems
        ]);
        break;

    case 'mark_read':
        $id = (int)($data['id'] ?? 0);
        $all = !empty($data['all']);
        if ($all) {
            $pdo->prepare("UPDATE app_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")->execute([$currentUserId]);
        } elseif ($id > 0) {
            $pdo->prepare("UPDATE app_notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([$id, $currentUserId]);
        }

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND is_read = 0");
        $stmtCnt->execute([$currentUserId]);
        echo json_encode(['success' => true, 'unread_count' => (int)$stmtCnt->fetchColumn()]);
        break;

    case 'delete':
        $id = (int)($data['id'] ?? 0);
        $clearRead = !empty($data['clear_read']);
        if ($clearRead) {
            $pdo->prepare("DELETE FROM app_notifications WHERE user_id = ? AND is_read = 1")->execute([$currentUserId]);
        } elseif ($id > 0) {
            $pdo->prepare("DELETE FROM app_notifications WHERE id = ? AND user_id = ?")->execute([$id, $currentUserId]);
        }
        echo json_encode(['success' => true]);
        break;

    case 'save_subscription':
        $endpoint = trim((string)($data['endpoint'] ?? ''));
        $p256dh = trim((string)($data['p256dh'] ?? ''));
        $auth = trim((string)($data['auth'] ?? ''));
        $ua = mb_strimwidth((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240, '');

        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            echo json_encode(['success' => false, 'message' => 'Invalid push subscription payload.']);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, user_agent)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                user_agent = VALUES(user_agent)
        ");
        $stmt->execute([$currentUserId, $endpoint, $p256dh, $auth, $ua]);

        echo json_encode(['success' => true, 'message' => 'Push notifications enabled on this device!']);
        break;

    case 'remove_subscription':
        $endpoint = trim((string)($data['endpoint'] ?? ''));
        if ($endpoint !== '') {
            $pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint = ? AND user_id = ?")->execute([$endpoint, $currentUserId]);
        } else {
            $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ?")->execute([$currentUserId]);
        }
        echo json_encode(['success' => true, 'message' => 'Push notifications disabled for this device.']);
        break;

    case 'test_push':
        $title = '🔔 Notifications Active!';
        $body = 'You will now receive live alerts for Fresh Programs, @mentions, approvals, and tasks.';
        $stmt = $pdo->prepare("INSERT INTO app_notifications (user_id, actor_id, type, title, body, link_url, is_read) VALUES (?, ?, 'system', ?, ?, 'fresh_programs.php', 0)");
        $stmt->execute([$currentUserId, $currentUserId, $title, $body]);

        $res = dpSendWebPushToUsers($pdo, [$currentUserId], [
            'title' => $title,
            'body' => $body,
            'url' => 'fresh_programs.php',
            'tag' => 'dp-test-push'
        ]);
        echo json_encode([
            'success' => true,
            'push_result' => $res,
            'message' => $res['sent'] > 0
                ? 'Test notification sent to your device!'
                : 'In-app notification created. (Push sends when browser push is enabled over HTTPS/localhost.)'
        ]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
