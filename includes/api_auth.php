<?php
/**
 * Centralized API Authentication, Active-Account & Same-Origin CSRF Guard
 * Include at the top of every private API endpoint after config/database.php.
 */

if (!function_exists('dpGetCsrfToken')) {
    function dpGetCsrfToken(): string {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('dpVerifySameOrigin')) {
    function dpVerifySameOrigin(): void {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        $serverHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        $serverHostNoPort = $serverHost !== '' ? preg_replace('/:\d+$/', '', $serverHost) : '';

        $originHeader = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        $refererHeader = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        $checkUrl = $originHeader !== '' ? $originHeader : $refererHeader;

        // 1. If Origin or Referer is present, it MUST match this server host
        $hasValidSameOriginHeader = false;
        if ($checkUrl !== '' && $checkUrl !== 'null') {
            $parsedHost = strtolower((string)(parse_url($checkUrl, PHP_URL_HOST) ?? ''));
            if ($serverHostNoPort !== '' && $parsedHost !== '' && $parsedHost !== $serverHostNoPort) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'code' => 'CSRF_BLOCKED',
                    'message' => 'Cross-origin request rejected.'
                ]);
                exit;
            }
            if ($parsedHost !== '' && $parsedHost === $serverHostNoPort) {
                $hasValidSameOriginHeader = true;
            }
        }

        // 2. Per-session CSRF token validation (mandatory whenever sent, or whenever Origin/Referer are missing)
        $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
        $providedToken = trim((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf_token'] ?? '')));
        if ($sessionToken !== '' && !empty($_SESSION['user_id'])) {
            if ($providedToken !== '') {
                if (!hash_equals($sessionToken, $providedToken)) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => false,
                        'code' => 'CSRF_BLOCKED',
                        'message' => 'Invalid security token. Please refresh the page.'
                    ]);
                    exit;
                }
            } elseif (!$hasValidSameOriginHeader) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'code' => 'CSRF_BLOCKED',
                    'message' => 'Missing security token or origin header.'
                ]);
                exit;
            }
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
                   is_active, deleted_at, COALESCE(can_login, 1) as can_login,
                   COALESCE(session_version, 1) as session_version
            FROM employees
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $authRow = $stmt->fetch(PDO::FETCH_ASSOC);

        $sessVer = isset($_SESSION['session_version']) ? (int)$_SESSION['session_version'] : null;
        if ($authRow && $sessVer === null) {
            $_SESSION['session_version'] = (int)$authRow['session_version'];
            $sessVer = (int)$authRow['session_version'];
        }

        if (
            !$authRow ||
            (int)$authRow['is_active'] !== 1 ||
            !empty($authRow['deleted_at']) ||
            (int)$authRow['can_login'] !== 1 ||
            ($sessVer !== null && (int)$authRow['session_version'] !== $sessVer)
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

if (!function_exists('dpValidateUploadedFileMime')) {
    /**
     * Verifies an uploaded file's real MIME type (via finfo) matches its extension
     * and blocks disguised scripts/executables. Returns null if valid, or error string.
     */
    function dpValidateUploadedFileMime(string $filePath, string $ext): ?string {
        if (!function_exists('finfo_open') || !is_file($filePath)) {
            return null;
        }
        $ext = strtolower(trim($ext));
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            return null;
        }
        $mime = strtolower((string)@finfo_file($finfo, $filePath));
        @finfo_close($finfo);

        // Always reject executable / script MIME types regardless of extension
        $blockedMimes = [
            'text/x-php', 'application/x-php', 'application/x-httpd-php',
            'application/x-executable', 'application/x-dosexec', 'application/x-msdownload',
            'application/x-sh', 'text/x-shellscript', 'text/html', 'application/javascript', 'text/javascript'
        ];
        if (in_array($mime, $blockedMimes, true)) {
            return 'Blocked potentially unsafe file content.';
        }

        $allowedMap = [
            'jpg'  => ['image/jpeg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg'],
            'png'  => ['image/png'],
            'webp' => ['image/webp'],
            'pdf'  => ['application/pdf', 'application/x-pdf'],
            'txt'  => ['text/plain', 'inode/x-empty'],
            'csv'  => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
            'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
            'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream', 'application/cdfv2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream', 'application/cdfv2'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            'ppt'  => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/octet-stream', 'application/cdfv2'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
            'webm' => ['audio/webm', 'video/webm', 'application/octet-stream'],
            'ogg'  => ['audio/ogg', 'video/ogg', 'application/ogg'],
            'opus' => ['audio/opus', 'audio/ogg', 'application/ogg'],
            'mp3'  => ['audio/mpeg', 'audio/mp3', 'application/octet-stream'],
            'm4a'  => ['audio/mp4', 'audio/x-m4a', 'video/mp4', 'application/octet-stream'],
            'wav'  => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
            'aac'  => ['audio/aac', 'audio/x-aac', 'audio/mp4', 'application/octet-stream']
        ];

        if (isset($allowedMap[$ext]) && $mime !== '' && !in_array($mime, $allowedMap[$ext], true)) {
            return "File content does not match the .{$ext} file format.";
        }

        return null;
    }
}

if (!function_exists('dpValidateStrongPassword')) {
    /**
     * Enforces minimum password strength (8+ chars, at least 1 letter and 1 number).
     * Returns null when valid, or an error message string when weak.
     */
    function dpValidateStrongPassword(string $password): ?string {
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Password needs 8+ chars with letters & numbers.';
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
