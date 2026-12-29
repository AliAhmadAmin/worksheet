<?php
/**
 * Authentication API: Hardened Email & Password Login
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

dpVerifySameOrigin();

$pdo = getDbConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$data = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

function dpGetLoginRateState(PDO $pdo, string $key): array {
    try {
        $stmt = $pdo->prepare("SELECT failed_count, locked_until FROM auth_login_attempts WHERE attempt_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return ['count' => (int)$row['failed_count'], 'locked_until' => (int)$row['locked_until']];
        }
    } catch (Throwable $e) {}
    return ['count' => 0, 'locked_until' => 0];
}

function dpRecordFailedLogin(PDO $pdo, string $key, int $prevCount, int $maxAttempts = 5): int {
    $nextCount = $prevCount + 1;
    $lockedUntil = 0;
    if ($nextCount >= $maxAttempts) {
        $lockedUntil = time() + (15 * 60); // 15-minute lockout
        $nextCount = 0;
    }
    try {
        $pdo->prepare("
            INSERT INTO auth_login_attempts (attempt_key, failed_count, locked_until)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE failed_count = VALUES(failed_count), locked_until = VALUES(locked_until)
        ")->execute([$key, $nextCount, $lockedUntil]);
    } catch (Throwable $e) {}
    return $lockedUntil;
}

function dpClearFailedLogin(PDO $pdo, string $key): void {
    try {
        $pdo->prepare("DELETE FROM auth_login_attempts WHERE attempt_key = ?")->execute([$key]);
    } catch (Throwable $e) {}
}

switch ($action) {
    case 'login':
        $email = trim($data['email'] ?? '');
        $password = trim($data['password'] ?? '');

        if (empty($email)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Email address is required to log in.']);
            exit;
        }

        if (empty($password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Password is required.']);
            exit;
        }

        // DB-backed brute-force rate limit using unspoofable REMOTE_ADDR + secondary email-wide bucket
        $clientIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        $emailLower = strtolower($email);
        $rateLimitKey = hash('sha256', $clientIp . '|' . $emailLower);
        $emailRateKey = hash('sha256', 'email|' . $emailLower);
        $attempts = dpGetLoginRateState($pdo, $rateLimitKey);
        $emailAttempts = dpGetLoginRateState($pdo, $emailRateKey);
        $activeLockedUntil = max($attempts['locked_until'], $emailAttempts['locked_until']);

        if ($activeLockedUntil > time()) {
            $retryAfter = max(1, $activeLockedUntil - time());
            $remaining = (int)ceil($retryAfter / 60);
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'locked' => true,
                'retry_after' => $retryAfter,
                'locked_until' => $activeLockedUntil,
                'message' => "Too many failed login attempts. Please wait {$remaining} minute(s) before trying again."
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT e.*, COALESCE(e.session_version, 1) as session_version, d.name as department_name, t.name as team_name 
            FROM employees e 
            LEFT JOIN departments d ON e.department_id = d.id 
            LEFT JOIN teams t ON e.team_id = t.id 
            WHERE LOWER(e.email) = LOWER(?) AND e.is_active = 1 AND e.deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Uniform failure message to prevent account/email enumeration
        $isValid = ($user && !empty($user['password_hash']) && password_verify($password, $user['password_hash']));

        if (!$isValid) {
            $ipLockedUntil = dpRecordFailedLogin($pdo, $rateLimitKey, $attempts['count'], 5);
            $emailLockedUntil = dpRecordFailedLogin($pdo, $emailRateKey, $emailAttempts['count'], 10);
            $newLockedUntil = max($ipLockedUntil, $emailLockedUntil);
            if ($newLockedUntil > time()) {
                dpLogSecurityAudit($pdo, null, 'login_locked', 'auth', null, "Email={$email}");
                $retryAfter = max(1, $newLockedUntil - time());
                $remaining = (int)ceil($retryAfter / 60);
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'locked' => true,
                    'retry_after' => $retryAfter,
                    'locked_until' => $newLockedUntil,
                    'message' => "Too many failed login attempts. Please wait {$remaining} minute(s) before trying again."
                ]);
                exit;
            }
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid email or password. Please check your credentials.']);
            exit;
        }

        if (isset($user['can_login']) && (int)$user['can_login'] === 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Portal login access is disabled for this staff profile.']);
            exit;
        }

        // Reset rate-limiting on success
        dpClearFailedLogin($pdo, $rateLimitKey);
        dpClearFailedLogin($pdo, $emailRateKey);

        // Regenerate Session ID to prevent Session Fixation Attacks
        session_regenerate_id(true);

        // Reset any stale portal state from previous sessions
        unset($_SESSION['active_portal']);

        // Login success - populate session + session_version + fresh CSRF token
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['department_id'] = $user['department_id'] ?? 0;
        $_SESSION['session_version'] = (int)($user['session_version'] ?? 1);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $userRole = strtolower($user['role'] ?? '');
        $deptLower = strtolower($user['department_name'] ?? '');
        $isHrDept = (stripos($deptLower, 'hr') !== false || stripos($deptLower, 'human resource') !== false);
        $isHrUser = ($userRole === 'hr' || $isHrDept || (!empty($user['can_manage_hr']) && !in_array($userRole, ['hod', 'deputy_hod'])));

        // Initialize active portal accurately based on role and department
        if ($userRole === 'super_admin' || $userRole === 'admin' || $isHrUser) {
            $_SESSION['active_portal'] = 'hr';
        } elseif (stripos($deptLower, 'news') !== false) {
            $_SESSION['active_portal'] = 'newsroom';
        } elseif (stripos($deptLower, 'prog') !== false) {
            $_SESSION['active_portal'] = 'programming';
        } else {
            $_SESSION['active_portal'] = 'digital';
        }

        // Determine destination landing dashboard
        $redirectUrl = 'index.php';
        if ($_SESSION['active_portal'] === 'hr') {
            $redirectUrl = 'hr.php';
        } elseif (in_array($userRole, ['hod', 'deputy_hod'])) {
            $redirectUrl = 'attendance.php';
        }

        // Remove sensitive fields from output
        unset($user['password_hash']);

        dpLogSecurityAudit($pdo, (int)$user['id'], 'login_success', 'auth', (int)$user['id'], "Role={$user['role']}", $user['name']);

        echo json_encode([
            'success' => true,
            'message' => 'Login successful',
            'user' => $user,
            'redirect_url' => $redirectUrl
        ]);
        break;

    case 'current_user':
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            echo json_encode(['success' => false, 'logged_in' => false, 'message' => 'Authentication required']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT e.*, COALESCE(e.session_version, 1) as session_version, d.name as department_name, t.name as team_name 
            FROM employees e 
            LEFT JOIN departments d ON e.department_id = d.id 
            LEFT JOIN teams t ON e.team_id = t.id 
            WHERE e.id = ? AND e.is_active = 1 AND e.deleted_at IS NULL AND COALESCE(e.can_login, 1) = 1
        ");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        $sessVer = isset($_SESSION['session_version']) ? (int)$_SESSION['session_version'] : null;
        if ($user && ($sessVer === null || (int)$user['session_version'] === $sessVer)) {
            if ($sessVer === null) {
                $_SESSION['session_version'] = (int)$user['session_version'];
            }
            unset($user['password_hash']);
            echo json_encode(['success' => true, 'logged_in' => true, 'user' => $user]);
        } else {
            session_unset();
            session_destroy();
            echo json_encode(['success' => false, 'logged_in' => false, 'message' => 'Session expired']);
        }
        break;

    case 'logout':
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }
        session_destroy();
        echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
