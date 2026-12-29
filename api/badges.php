<?php
/**
 * Unified Lightweight Sidebar Badge Counter API
 * Replaces 6+ separate heavy list/overview fetches (including 1MB+ newsroom list)
 * with ONE fast ~250-byte JSON response using pure COUNT(*) queries.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$sessionVersion = isset($_SESSION['session_version']) ? (int)$_SESSION['session_version'] : null;
if (!$currentUserId) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Release PHP session lock immediately so parallel page requests never block
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDbConnection();

    // Parse requested badge keys (if omitted, return all)
    $wantParam = trim($_GET['want'] ?? '');
    $wantSet = $wantParam !== ''
        ? array_flip(array_filter(array_map('trim', explode(',', $wantParam))))
        : null;
    $wants = function ($key) use ($wantSet) {
        return $wantSet === null || isset($wantSet[$key]);
    };

    // Fetch minimal user context once & enforce active account + session version
    $stmtU = $pdo->prepare("
        SELECT e.id, e.role, e.department_id, e.can_assign_tasks, e.can_edit_tasks, e.can_manage_hr,
               e.is_active, e.deleted_at, COALESCE(e.can_login, 1) AS can_login,
               COALESCE(e.session_version, 1) AS session_version,
               d.name AS department_name
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        WHERE e.id = ?
    ");
    $stmtU->execute([$currentUserId]);
    $u = $stmtU->fetch(PDO::FETCH_ASSOC) ?: [];

    if (
        empty($u) ||
        (int)$u['is_active'] !== 1 ||
        !empty($u['deleted_at']) ||
        (int)$u['can_login'] !== 1 ||
        ($sessionVersion !== null && (int)$u['session_version'] !== $sessionVersion)
    ) {
        http_response_code(401);
        echo json_encode(['success' => false, 'code' => 'SESSION_REVOKED', 'message' => 'Session expired or access disabled']);
        exit;
    }

    $userRole = strtolower($u['role'] ?? 'employee');
    $deptName = strtolower($u['department_name'] ?? '');
    $userDeptId = (int)($u['department_id'] ?? 0);

    $isSuperAdmin = in_array($userRole, ['super_admin', 'admin'], true);
    $isItAdmin = ($userRole === 'it_admin');
    $isHod = in_array($userRole, ['hod', 'deputy_hod'], true);
    $isHodOrAdmin = ($isSuperAdmin || $isHod);
    $isDigitalDept = (stripos($deptName, 'digital') !== false);
    $canManageHr = !$isItAdmin && ($isSuperAdmin || $userRole === 'hr' || stripos($deptName, 'hr') !== false || (!empty($u['can_manage_hr']) && !$isHod));
    $canViewAllHandovers = $isSuperAdmin || $isHod || $isDigitalDept || $canManageHr || in_array($userRole, ['manager', 'shift_supervisor', 'team_lead'], true);

    $badges = [];

    $pendingDispatchCountSql = function (string $table) use ($pdo, $canViewAllHandovers, $currentUserId) {
        $whereScope = $canViewAllHandovers ? '' : ' AND sender_id = ?';
        $sql = "
            SELECT COALESCE(SUM(CASE
                WHEN (
                    ((channel != 'Pakistan Today' AND (moved_to_pt = 0 OR moved_to_pt IS NULL))
                     AND (dp_status IS NULL OR dp_status = '' OR dp_status = 'Pending')
                     AND COALESCE(dp_status, '') NOT IN ('In Progress', 'Scheduled', 'Published', 'Published on PT', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                    OR
                    ((channel = 'Pakistan Today' OR channel = 'All Channels' OR channel = 'Both' OR moved_to_pt = 1)
                     AND (pt_status IS NULL OR pt_status = '' OR pt_status = 'Pending')
                     AND COALESCE(pt_status, '') NOT IN ('In Progress', 'Scheduled', 'Published', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                )
                AND COALESCE(dp_status, '') != 'Published'
                AND COALESCE(pt_status, '') != 'Published'
                AND COALESCE(dp_status, '') != 'Published on PT'
                THEN 1 ELSE 0 END), 0)
            FROM {$table}
            WHERE 1=1{$whereScope}
        ";
        if ($canViewAllHandovers) {
            return (int)$pdo->query($sql)->fetchColumn();
        }
        $st = $pdo->prepare($sql);
        $st->execute([$currentUserId]);
        return (int)$st->fetchColumn();
    };

    // 1. Newsroom Pending Queue (matches exact pending_count formula in api/newsroom.php)
    if ($wants('newsroom')) {
        try {
            $badges['newsroom'] = $pendingDispatchCountSql('newsroom_dispatches');
        } catch (Throwable $e) {
            $badges['newsroom'] = 0;
        }
    }

    // 2. Programming Pending Queue (matches exact pending_count formula in api/programming.php)
    if ($wants('programming')) {
        try {
            $badges['programming'] = $pendingDispatchCountSql('programming_dispatches');
        } catch (Throwable $e) {
            $badges['programming'] = 0;
        }
    }

    // 3. Fresh Programs Active Production Count
    if ($wants('fresh_programs')) {
        try {
            $bWhere = [
                "COALESCE(p.is_locked, 0) = 0",
                "COALESCE(p.status, 'pending') != 'completed'",
                "(SELECT COUNT(*) FROM program_stage_progress s WHERE s.program_id = p.id AND s.status IN ('done', 'approved')) < 13"
            ];
            $bParams = [];
            if (!$isHodOrAdmin) {
                $bWhere[] = "(p.anchor_id = ? OR p.producer_id = ? OR p.cameraman_id = ? OR p.id IN (SELECT program_id FROM digital_program_editors WHERE employee_id = ?))";
                array_push($bParams, $currentUserId, $currentUserId, $currentUserId, $currentUserId);
            }
            $stmtFp = $pdo->prepare("SELECT COUNT(*) FROM digital_fresh_programs p WHERE " . implode(' AND ', $bWhere));
            $stmtFp->execute($bParams);
            $badges['fresh_programs'] = (int)$stmtFp->fetchColumn();
        } catch (Throwable $e) {
            $badges['fresh_programs'] = 0;
        }
    }

    // 4. Documentaries Pending Digital Upload Count
    if ($wants('documentaries')) {
        try {
            $badges['documentaries'] = (int)$pdo->query("
                SELECT COALESCE(SUM(CASE WHEN (youtube_url IS NULL OR TRIM(youtube_url) = '') OR (facebook_url IS NULL OR TRIM(facebook_url) = '') THEN 1 ELSE 0 END), 0)
                FROM documentaries
            ")->fetchColumn();
        } catch (Throwable $e) {
            $badges['documentaries'] = 0;
        }
    }

    // 5. Pending Tasks Count
    if ($wants('tasks')) {
        try {
            $canAssign = $isSuperAdmin || $isHod || !empty($u['can_assign_tasks']);
            $canEdit = $isSuperAdmin || $isHod || !empty($u['can_edit_tasks']);
            $tWhere = "COALESCE(t.status, 'pending') != 'completed'";
            $tParams = [];

            if ($canAssign || $canEdit) {
                if (!$isSuperAdmin) {
                    $directDeptIds = [];
                    if ($userDeptId > 0) $directDeptIds[] = $userDeptId;
                    if (function_exists('getHodManagedDepartmentIds')) {
                        $managed = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
                        if (!empty($managed)) $directDeptIds = $managed;
                    }
                    $directDeptIds = array_values(array_unique(array_filter(array_map('intval', $directDeptIds))));
                    if (!empty($directDeptIds)) {
                        $ph = implode(',', array_fill(0, count($directDeptIds), '?'));
                        $tWhere .= " AND (e.department_id IN ($ph) OR (t.department_id IN ($ph) AND (t.assigned_to = 0 OR t.assigned_to IS NULL)) OR t.assigned_by = ?)";
                        foreach ($directDeptIds as $dId) $tParams[] = $dId;
                        foreach ($directDeptIds as $dId) $tParams[] = $dId;
                        $tParams[] = $currentUserId;
                    }
                }
            } else {
                $tWhere .= " AND t.assigned_to = ?";
                $tParams[] = $currentUserId;
            }

            $stmtT = $pdo->prepare("SELECT COUNT(*) FROM tasks t LEFT JOIN employees e ON t.assigned_to = e.id WHERE {$tWhere}");
            $stmtT->execute($tParams);
            $badges['tasks'] = (int)$stmtT->fetchColumn();
        } catch (Throwable $e) {
            $badges['tasks'] = 0;
        }
    }

    // 6. Pending HR Leaves, Loans & Punch Corrections (replaces duplicate hr.php?action=get_overview!)
    if ($wants('leaves')) {
        try {
            if ($canManageHr) {
                $badges['leaves'] = (int)$pdo->query("SELECT COUNT(*) FROM hr_leaves WHERE status IN ('pending', 'approved_by_hod')")->fetchColumn();
            } elseif ($isHod) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_leaves l JOIN employees e ON l.employee_id = e.id WHERE l.status = 'pending' AND e.department_id = ? AND l.employee_id != ?");
                $st->execute([$userDeptId, $currentUserId]);
                $badges['leaves'] = (int)$st->fetchColumn();
            } else {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_leaves WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
                $st->execute([$currentUserId]);
                $badges['leaves'] = (int)$st->fetchColumn();
            }
        } catch (Throwable $e) {
            $badges['leaves'] = 0;
        }
    }

    if ($wants('loans')) {
        try {
            if ($canManageHr) {
                $badges['loans'] = (int)$pdo->query("SELECT COUNT(*) FROM hr_loans WHERE status IN ('pending', 'approved_by_hod')")->fetchColumn();
            } elseif ($isHod) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_loans l JOIN employees e ON l.employee_id = e.id WHERE l.status = 'pending' AND e.department_id = ? AND l.employee_id != ?");
                $st->execute([$userDeptId, $currentUserId]);
                $badges['loans'] = (int)$st->fetchColumn();
            } else {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_loans WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
                $st->execute([$currentUserId]);
                $badges['loans'] = (int)$st->fetchColumn();
            }
        } catch (Throwable $e) {
            $badges['loans'] = 0;
        }
    }

    if ($wants('punches')) {
        try {
            if ($canManageHr) {
                $badges['punches'] = (int)$pdo->query("SELECT COUNT(*) FROM hr_punch_corrections WHERE status IN ('pending', 'approved_by_hod')")->fetchColumn();
            } elseif ($isHod) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_punch_corrections pc JOIN employees e ON pc.employee_id = e.id WHERE pc.status = 'pending' AND e.department_id = ? AND pc.employee_id != ?");
                $st->execute([$userDeptId, $currentUserId]);
                $badges['punches'] = (int)$st->fetchColumn();
            } else {
                $st = $pdo->prepare("SELECT COUNT(*) FROM hr_punch_corrections WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
                $st->execute([$currentUserId]);
                $badges['punches'] = (int)$st->fetchColumn();
            }
        } catch (Throwable $e) {
            $badges['punches'] = 0;
        }
    }

    echo json_encode(['success' => true, 'badges' => $badges]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load badges']);
}
