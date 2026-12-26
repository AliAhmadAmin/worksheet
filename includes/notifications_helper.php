<?php
/**
 * Discover Pakistan Portal - Central In-App Notifications & PWA Web Push Helper
 * Zero-bloat, indexed DB tables + non-blocking Web Push delivery
 */
require_once __DIR__ . '/web_push.php';

function dpEnsureNotificationsSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    $stampFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dp_ws_notif_schema_' . md5((defined('DB_HOST') ? DB_HOST : '') . '|' . (defined('DB_NAME') ? DB_NAME : '') . '|' . __FILE__ . '|' . (int)@filemtime(__FILE__)) . '.done';
    if (is_file($stampFile)) {
        return;
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS app_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                actor_id INT NULL,
                type VARCHAR(40) NOT NULL DEFAULT 'info',
                title VARCHAR(200) NOT NULL,
                body VARCHAR(500) NULL,
                link_url VARCHAR(300) NOT NULL DEFAULT 'index.php',
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_notif_user_read (user_id, is_read, id),
                INDEX idx_notif_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS push_subscriptions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                endpoint VARCHAR(500) NOT NULL,
                p256dh VARCHAR(255) NOT NULL,
                auth VARCHAR(255) NOT NULL,
                user_agent VARCHAR(255) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_push_endpoint (endpoint(255)),
                INDEX idx_push_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        @file_put_contents($stampFile, date('c'));
    } catch (Exception $e) {
        // Non-fatal
    }
}

/**
 * Create in-app notification(s) and deliver PWA Web Push to subscribed devices
 */
function dpCreateNotification(PDO $pdo, array $recipientIds, int $actorId, string $type, string $title, string $body = '', string $linkUrl = 'index.php', bool $sendPush = true) {
    dpEnsureNotificationsSchema($pdo);

    $cleanIds = [];
    foreach ($recipientIds as $rid) {
        $rid = (int)$rid;
        if ($rid > 0 && $rid !== $actorId) {
            $cleanIds[$rid] = $rid;
        }
    }
    $cleanIds = array_values($cleanIds);
    if (empty($cleanIds)) return 0;

    $title = mb_strimwidth(trim($title), 0, 195, '…');
    $body = mb_strimwidth(trim($body), 0, 490, '…');
    $linkUrl = mb_strimwidth(trim($linkUrl ?: 'index.php'), 0, 295, '');

    try {
        $stmt = $pdo->prepare("
            INSERT INTO app_notifications (user_id, actor_id, type, title, body, link_url, is_read)
            VALUES (?, ?, ?, ?, ?, ?, 0)
        ");
        foreach ($cleanIds as $uid) {
            $stmt->execute([$uid, $actorId ?: null, $type, $title, $body !== '' ? $body : null, $linkUrl]);
        }
    } catch (Exception $e) {
        return 0;
    }

    if ($sendPush) {
        try {
            dpSendWebPushToUsers($pdo, $cleanIds, [
                'title' => $title,
                'body' => $body,
                'url' => $linkUrl,
                'tag' => 'dp-' . $type . '-' . md5($linkUrl)
            ]);
        } catch (Exception $e) {
            // Non-fatal: in-app notification is already saved
        }
    }

    return count($cleanIds);
}

/**
 * Extract employee IDs mentioned via "@Employee Name" in a chat message
 */
function dpExtractMentionedUserIds(PDO $pdo, string $text) {
    if (strpos($text, '@') === false) return [];
    try {
        $rows = $pdo->query("SELECT id, name FROM employees WHERE is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
        $ids = [];
        $lowerText = mb_strtolower($text);
        foreach ($rows as $r) {
            $name = trim((string)($r['name'] ?? ''));
            if ($name === '') continue;
            if (mb_stripos($lowerText, '@' . mb_strtolower($name)) !== false) {
                $ids[] = (int)$r['id'];
            }
        }
        return array_values(array_unique($ids));
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Fetch active HOD / Admin user IDs for program review notifications
 */
function dpGetProgramApproverIds(PDO $pdo) {
    try {
        $stmt = $pdo->query("
            SELECT e.id
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1
              AND (
                  LOWER(e.role) IN ('super_admin', 'admin')
                  OR (LOWER(e.role) IN ('hod', 'deputy_hod') AND LOWER(COALESCE(d.name, '')) REGEXP 'program|production|digital|broadcast')
              )
        ");
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {
        return [];
    }
}
