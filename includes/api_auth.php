<?php
/**
 * Centralized API Authentication, Active-Account & Same-Origin CSRF Guard
 * Include at the top of every private API endpoint after config/database.php.
 */

if (!function_exists('dpVerifySameOrigin')) {
    function dpVerifySameOrigin(): void {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        $serverHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($serverHost === '') {
            return;
        }
        $serverHostNoPort = preg_replace('/:\d+$/', '', $serverHost);

        $originHeader = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        $refererHeader = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        $checkUrl = $originHeader !== '' ? $originHeader : $refererHeader;

        if ($checkUrl === '' || $checkUrl === 'null') {
            return;
        }

        $parsedHost = strtolower((string)(parse_url($checkUrl, PHP_URL_HOST) ?? ''));
        if ($parsedHost !== '' && $parsedHost !== $serverHostNoPort) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'code' => 'CSRF_BLOCKED',
                'message' => 'Cross-origin request rejected.'
            ]);
            exit;
        }
    }
}

if (!function_exists('dpRequireApiAuth')) {
    function dpRequireApiAuth(PDO $pdo): array {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        dpVerifySameOrigin();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'code' => 'UNAUTHENTICATED',
                'message' => 'Authentication required. Please log in.'
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT id, name, email, role, designation, department_id, team_id,
                   is_active, deleted_at, COALESCE(can_login, 1) as can_login
            FROM employees
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $authRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$authRow ||
            (int)$authRow['is_active'] !== 1 ||
            !empty($authRow['deleted_at']) ||
            (int)$authRow['can_login'] !== 1
        ) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_destroy();
            }
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'code' => 'SESSION_REVOKED',
                'message' => 'Your session has expired or portal access has been disabled.'
            ]);
            exit;
        }

        return $authRow;
    }
}

if (!function_exists('dpValidateStrongPassword')) {
    /**
     * Enforces minimum password strength (8+ chars, at least 1 letter and 1 number).
     * Returns null when valid, or an error message string when weak.
     */
    function dpValidateStrongPassword(string $password): ?string {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Password must include at least one letter and one number.';
        }
        return null;
    }
}

if (!function_exists('dpLogSecurityAudit')) {
    /**
     * Lightweight, non-fatal immutable audit logger for critical HR & security events.
     */
    function dpLogSecurityAudit(
        PDO $pdo,
        ?int $actorId,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $details = null,
        ?string $actorName = null
    ): void {
        try {
            $ip = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')))[0]);
            if ($actorName === null && !empty($_SESSION['user_name'])) {
                $actorName = (string)$_SESSION['user_name'];
            }
            $stmt = $pdo->prepare("
                INSERT INTO security_audit_logs (actor_id, actor_name, action, target_type, target_id, details, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $actorId ?: null,
                $actorName ?: null,
                $action,
                $targetType,
                $targetId ?: null,
                $details,
                $ip !== '' ? substr($ip, 0, 64) : null
            ]);
        } catch (Throwable $e) {
            // Non-fatal so business operations never fail if audit table is unavailable
        }
    }
}
