<?php
/**
 * News Room & Digital Content Handover API
 * Real-time story dispatching, breaking news media path tracking, and multi-channel publishing workflow
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

$pdo = getDbConnection();
$dpAuthUser = dpRequireApiAuth($pdo);
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

$data = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

$currentUserId = (int)$dpAuthUser['id'];
$stmtUserCheck = $pdo->prepare("
    SELECT e.*, d.name as department_name, t.name as team_name 
    FROM employees e 
    LEFT JOIN departments d ON e.department_id = d.id 
    LEFT JOIN teams t ON e.team_id = t.id 
    WHERE e.id = ?
");
$stmtUserCheck->execute([$currentUserId]);
$currentUserObj = $stmtUserCheck->fetch() ?: [];

$currentUserRole = strtolower($currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee'));
$userDeptName = strtolower($currentUserObj['department_name'] ?? '');
$userDesignation = strtolower($currentUserObj['designation'] ?? '');

$isAdmin = in_array($currentUserRole, ['super_admin', 'admin', 'manager']);
$isDigital = (stripos($userDeptName, 'digital') !== false);
$isNews = (stripos($userDeptName, 'news') !== false);
$hasNewsDispatchPerm = !empty($currentUserObj['can_dispatch_newsroom']);
$canManageDigital = ($isAdmin || $isDigital);
$isDigitalHod = ($isDigital && (
    in_array($currentUserRole, ['hod', 'deputy_hod'], true) ||
    stripos($userDesignation, 'hod') !== false ||
    stripos($userDesignation, 'head') !== false
));
$canAddLinksOnce = ($isAdmin || $isDigital || $isNews || $hasNewsDispatchPerm);
$canUpdateExistingLinks = ($isAdmin || $isDigitalHod);

$isElevated = ($isAdmin || $currentUserRole === 'hod' || $currentUserRole === 'deputy_hod' || stripos($userDesignation, 'director') !== false || stripos($userDesignation, 'hod') !== false || stripos($userDesignation, 'head') !== false);
$isSupervisorRole = in_array($currentUserRole, ['super_admin', 'admin', 'manager', 'hr', 'hod', 'deputy_hod', 'shift_supervisor', 'team_lead'], true);
$canViewAllDispatches = ($isAdmin || $isDigital || $isSupervisorRole || $isElevated);
$isPureDigital = ($isDigital && !$isNews && !$hasNewsDispatchPerm && !in_array($currentUserRole, ['super_admin', 'admin']));
$canDispatchNews = $hasNewsDispatchPerm || (!$isPureDigital && ($isNews || in_array($currentUserRole, ['super_admin', 'admin'])));

// Restrict access: strictly News Room, Digital Media, explicit Dispatch Newsroom permission, or Admins
if (!$isAdmin && !$isDigital && !$isNews && !$hasNewsDispatchPerm) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied: News Handover is restricted to authorized News Room and Digital staff.']);
    exit;
}

// Auto-publish any scheduled dispatches that have reached their scheduled time
if (function_exists('autoPublishScheduledDispatches')) {
    autoPublishScheduledDispatches($pdo, 'newsroom_dispatches');
}

// Release session lock on read actions to allow parallel requests without locking
if (in_array($action, ['list', 'get_meta'])) {
    session_write_close();
}

switch ($action) {
    case 'list':
        $dateFrom = $_GET['date_from'] ?? null;
        $dateTo = $_GET['date_to'] ?? null;
        $date = $_GET['date'] ?? null;
        $month = $_GET['month'] ?? null;
        $channel = $_GET['channel'] ?? 'all';
        $status = $_GET['status'] ?? 'all';
        $search = trim($_GET['search'] ?? '');

        // If date is passed instead of date_from/to, use it as both
        if (!empty($date) && empty($dateFrom) && empty($dateTo)) {
            $dateFrom = $date;
            $dateTo = $date;
        }

        $whereClauses = ["1=1"];
        $params = [];

        // Individual senders strictly see only their own dispatches
        if (!$canViewAllDispatches) {
            $whereClauses[] = "nd.sender_id = ?";
            $params[] = (int)$currentUserId;
        }

        if (!empty($dateFrom) && !empty($dateTo)) {
            $whereClauses[] = "nd.dispatch_date BETWEEN ? AND ?";
            $params[] = $dateFrom;
            $params[] = $dateTo;
        } elseif (!empty($dateFrom)) {
            $whereClauses[] = "nd.dispatch_date >= ?";
            $params[] = $dateFrom;
        } elseif (!empty($dateTo)) {
            $whereClauses[] = "nd.dispatch_date <= ?";
            $params[] = $dateTo;
        } elseif (!empty($month)) {
            $whereClauses[] = "DATE_FORMAT(nd.dispatch_date, '%Y-%m') = ?";
            $params[] = $month;
        }

        if ($channel !== 'all' && !empty($channel)) {
            $whereClauses[] = "nd.channel = ?";
            $params[] = $channel;
        }

        if ($status !== 'all' && !empty($status)) {
            if ($status === 'pending' || $status === 'Pending') {
                // Strictly Unclaimed Pending stories
                $whereClauses[] = "(
                    (
                        ((nd.channel != 'Pakistan Today' AND (nd.moved_to_pt = 0 OR nd.moved_to_pt IS NULL))
                         AND (nd.dp_status IS NULL OR nd.dp_status = '' OR nd.dp_status = 'Pending')
                         AND nd.dp_status NOT IN ('In Progress', 'Scheduled', 'Published', 'Published on PT', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                        OR
                        ((nd.channel = 'Pakistan Today' OR nd.channel = 'All Channels' OR nd.channel = 'Both' OR nd.moved_to_pt = 1)
                         AND (nd.pt_status IS NULL OR nd.pt_status = '' OR nd.pt_status = 'Pending')
                         AND nd.pt_status NOT IN ('In Progress', 'Scheduled', 'Published', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                    )
                    AND (nd.dp_status != 'Published' AND nd.pt_status != 'Published' AND nd.dp_status != 'Published on PT')
                )";
            } elseif ($status === 'In Progress' || $status === 'in_progress') {
                $whereClauses[] = "(
                    (nd.dp_status = 'In Progress' OR nd.pt_status = 'In Progress')
                    AND nd.dp_status NOT IN ('Published', 'Published on PT', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected')
                    AND nd.pt_status NOT IN ('Published', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected')
                )";
            } elseif ($status === 'Scheduled' || $status === 'scheduled') {
                $whereClauses[] = "(
                    (nd.dp_status = 'Scheduled' OR nd.pt_status = 'Scheduled')
                    AND nd.dp_status NOT IN ('Published', 'Published on PT', 'Expire', 'Rejected')
                    AND nd.pt_status NOT IN ('Published', 'Expire', 'Rejected')
                )";
            } elseif ($status === 'published') {
                $whereClauses[] = "(nd.dp_status = 'Published' OR nd.pt_status = 'Published' OR nd.dp_status = 'Published on PT')";
            } elseif ($status === 'published_dp') {
                $whereClauses[] = "(
                    (nd.dp_status = 'Published' OR nd.pt_status = 'Published') 
                    AND ((nd.channel != 'Pakistan Today' AND (nd.moved_to_pt = 0 OR nd.moved_to_pt IS NULL)) OR nd.channel = 'All Channels' OR nd.channel = 'Both')
                )";
            } elseif ($status === 'published_pt') {
                $whereClauses[] = "(
                    nd.pt_status = 'Published' OR nd.dp_status = 'Published on PT' OR (nd.dp_status = 'Published' AND (nd.channel = 'Pakistan Today' OR nd.moved_to_pt = 1))
                )";
            } elseif ($status === 'Move to PT') {
                $whereClauses[] = "(nd.moved_to_pt = 1 OR nd.dp_status = 'Move to PT' OR nd.pt_status = 'Move to PT')";
            } elseif ($status === 'Correction' || $status === 'corrections') {
                $whereClauses[] = "(nd.dp_status IN ('Correction', 'Violation') OR nd.pt_status IN ('Correction', 'Violation'))";
            } elseif ($status === 'issues') {
                $whereClauses[] = "(nd.dp_status IN ('Violation', 'Correction', 'Expire', 'Rejected') OR nd.pt_status IN ('Violation', 'Correction', 'Expire', 'Rejected'))";
            } else {
                $whereClauses[] = "(nd.dp_status = ? OR nd.pt_status = ?)";
                $params[] = $status;
                $params[] = $status;
            }
        }

        if (!empty($search)) {
            $whereClauses[] = "(nd.title LIKE ? OR nd.path_whatsapp LIKE ? OR nd.sender_name LIKE ? OR nd.publisher_name LIKE ? OR nd.remarks LIKE ?)";
            $searchParam = "%$search%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
        }

        $whereSql = implode(' AND ', $whereClauses);

        $stmt = $pdo->prepare("
            SELECT nd.*,
                   se.avatar as sender_avatar,
                   pe.avatar as publisher_avatar
            FROM newsroom_dispatches nd
            LEFT JOIN employees se ON nd.sender_id = se.id
            LEFT JOIN employees pe ON nd.publisher_id = pe.id
            WHERE {$whereSql}
            ORDER BY nd.dispatch_date DESC, nd.id DESC
        ");
        $stmt->execute($params);
        $dispatches = $stmt->fetchAll();

        // Summary Stats query scoped to the exact Date Range, Channel, and User Scope
        $statsWhereClauses = ["1=1"];
        $statsParams = [];

        if (!$canViewAllDispatches) {
            $statsWhereClauses[] = "nd.sender_id = ?";
            $statsParams[] = (int)$currentUserId;
        }

        if (!empty($dateFrom) && !empty($dateTo)) {
            $statsWhereClauses[] = "nd.dispatch_date BETWEEN ? AND ?";
            $statsParams[] = $dateFrom;
            $statsParams[] = $dateTo;
        } elseif (!empty($dateFrom)) {
            $statsWhereClauses[] = "nd.dispatch_date >= ?";
            $statsParams[] = $dateFrom;
        } elseif (!empty($dateTo)) {
            $statsWhereClauses[] = "nd.dispatch_date <= ?";
            $statsParams[] = $dateTo;
        } elseif (!empty($month)) {
            $statsWhereClauses[] = "DATE_FORMAT(nd.dispatch_date, '%Y-%m') = ?";
            $statsParams[] = $month;
        }

        if ($channel !== 'all' && !empty($channel)) {
            $statsWhereClauses[] = "nd.channel = ?";
            $statsParams[] = $channel;
        }

        $statsWhereSql = implode(' AND ', $statsWhereClauses);

        $statsStmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_dispatches,
                COALESCE(SUM(CASE 
                    WHEN (dp_status = 'Published' OR pt_status = 'Published') 
                     AND ((channel != 'Pakistan Today' AND (moved_to_pt = 0 OR moved_to_pt IS NULL)) OR channel = 'All Channels' OR channel = 'Both') 
                    THEN 1 ELSE 0 END), 0) as dp_published,
                COALESCE(SUM(CASE 
                    WHEN (pt_status = 'Published' OR dp_status = 'Published on PT' OR (dp_status = 'Published' AND (channel = 'Pakistan Today' OR moved_to_pt = 1))) 
                    THEN 1 ELSE 0 END), 0) as pt_published,
                COALESCE(SUM(CASE 
                    WHEN moved_to_pt = 1 OR dp_status = 'Move to PT' OR pt_status = 'Move to PT' 
                    THEN 1 ELSE 0 END), 0) as moved_to_pt_count,
                COALESCE(SUM(CASE WHEN dp_status IN ('Correction', 'Violation') OR pt_status IN ('Correction', 'Violation') THEN 1 ELSE 0 END), 0) as total_corrections,
                COALESCE(SUM(CASE 
                    WHEN (
                        ((channel != 'Pakistan Today' AND (moved_to_pt = 0 OR moved_to_pt IS NULL))
                         AND (dp_status IS NULL OR dp_status = '' OR dp_status = 'Pending')
                         AND dp_status NOT IN ('In Progress', 'Scheduled', 'Published', 'Published on PT', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                        OR
                        ((channel = 'Pakistan Today' OR channel = 'All Channels' OR channel = 'Both' OR moved_to_pt = 1)
                         AND (pt_status IS NULL OR pt_status = '' OR pt_status = 'Pending')
                         AND pt_status NOT IN ('In Progress', 'Scheduled', 'Published', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                    )
                    AND (dp_status != 'Published' AND pt_status != 'Published' AND dp_status != 'Published on PT')
                    THEN 1 ELSE 0 END), 0) as pending_count,
                COALESCE(SUM(CASE 
                    WHEN (dp_status = 'In Progress' OR pt_status = 'In Progress')
                     AND (dp_status NOT IN ('Published', 'Published on PT', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                     AND (pt_status NOT IN ('Published', 'Move to PT', 'Correction', 'Violation', 'Expire', 'Rejected'))
                    THEN 1 ELSE 0 END), 0) as in_progress_count,
                COALESCE(SUM(CASE 
                    WHEN (dp_status = 'Scheduled' OR pt_status = 'Scheduled')
                     AND (dp_status NOT IN ('Published', 'Published on PT', 'Expire', 'Rejected'))
                     AND (pt_status NOT IN ('Published', 'Expire', 'Rejected'))
                    THEN 1 ELSE 0 END), 0) as scheduled_count
            FROM newsroom_dispatches nd
            WHERE {$statsWhereSql}
        ");
        $statsStmt->execute($statsParams);
        $rawStats = $statsStmt->fetch() ?: [];
        $pendingCount = (int)($rawStats['pending_count'] ?? 0);
        $inProgressCount = (int)($rawStats['in_progress_count'] ?? 0);
        $scheduledCount = (int)($rawStats['scheduled_count'] ?? 0);

        $stats = [
            'total_dispatches' => (int)($rawStats['total_dispatches'] ?? 0),
            'dp_published' => (int)($rawStats['dp_published'] ?? 0),
            'pt_published' => (int)($rawStats['pt_published'] ?? 0),
            'moved_to_pt_count' => (int)($rawStats['moved_to_pt_count'] ?? 0),
            'total_corrections' => (int)($rawStats['total_corrections'] ?? 0),
            'pending_count' => $pendingCount,
            'in_progress_count' => $inProgressCount,
            'scheduled_count' => $scheduledCount,
            'pending_queue' => ($pendingCount + $inProgressCount + $scheduledCount)
        ];

        echo json_encode([
            'success' => true,
            'stats' => $stats,
            'dispatches' => $dispatches,
            'current_user' => [
                'id' => $currentUserObj['id'] ?? 0,
                'name' => $currentUserObj['name'] ?? 'Staff',
                'role' => $currentUserRole,
                'department' => $currentUserObj['department_name'] ?? '',
                'can_manage_digital' => $canManageDigital,
                'can_dispatch' => $canDispatchNews,
                'can_add_links' => $canAddLinksOnce,
                'can_update_links' => $canUpdateExistingLinks,
                'can_view_all' => $canViewAllDispatches,
                'can_export_csv' => $canViewAllDispatches,
                'is_hod' => $isElevated
            ]
        ]);
        break;

    case 'create':
        if (!$canDispatchNews) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access Denied: Digital department cannot dispatch news. Only News Room team can dispatch stories.']);
            exit;
        }

        $title = trim($data['title'] ?? '');
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'News title/slug is required.']);
            exit;
        }

        $dispatchDate = !empty($data['dispatch_date']) ? $data['dispatch_date'] : date('Y-m-d');
        $pathWhatsapp = trim($data['path_whatsapp'] ?? '');
        $channel = trim($data['channel'] ?? 'Discover Pakistan');
        
        $isElevated = ($isAdmin || $currentUserRole === 'hod' || stripos($currentUserObj['designation'] ?? '', 'Director') !== false || stripos($currentUserObj['designation'] ?? '', 'HOD') !== false);

        if (!$isElevated) {
            $senderId = $currentUserId ?: null;
            $senderName = $currentUserObj['name'] ?? 'News Producer';
        } else {
            $senderId = !empty($data['sender_id']) ? (int)$data['sender_id'] : ($currentUserId ?: null);
            $senderName = trim($data['sender_name'] ?? '');
            if (empty($senderName) && $senderId) {
                $stmtS = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
                $stmtS->execute([$senderId]);
                $senderName = $stmtS->fetchColumn() ?: ($currentUserObj['name'] ?? 'News Producer');
            }
        }

        if (empty($senderId) || (int)$senderId <= 0) {
            $senderId = null;
        }

        $dispatchTime = !empty($data['dispatch_time']) ? trim($data['dispatch_time']) : date('h:i:s A');
        $link = trim($data['link'] ?? '');
        $ptLink = trim($data['pt_link'] ?? '');

        // Channel-aware initial status assignment
        $initDpStatus = '';
        $initPtStatus = '';
        if ($channel === 'Discover Pakistan') {
            $initDpStatus = '';
            $initPtStatus = 'N/A';
        } elseif ($channel === 'Pakistan Today') {
            $initDpStatus = 'N/A';
            $initPtStatus = '';
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO newsroom_dispatches 
                (dispatch_date, title, path_whatsapp, channel, sender_id, sender_name, dispatch_time, link, pt_link, dp_status, pt_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$dispatchDate, $title, $pathWhatsapp, $channel, $senderId, $senderName, $dispatchTime, $link, $ptLink, $initDpStatus, $initPtStatus]);
            $newId = $pdo->lastInsertId();

            echo json_encode([
                'success' => true,
                'message' => 'News content dispatched to Digital Department successfully.',
                'id' => $newId
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Database error dispatching story: ' . $e->getMessage()
            ]);
        }
        break;

    case 'update_status':
        if (!$canManageDigital) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access Denied: News Room department staff cannot change publishing statuses.'
            ]);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dispatch ID is required.']);
            exit;
        }

        $stmtGet = $pdo->prepare("SELECT * FROM newsroom_dispatches WHERE id = ?");
        $stmtGet->execute([$id]);
        $dispatch = $stmtGet->fetch();

        if (!$dispatch) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Dispatch record not found.']);
            exit;
        }

        $nowFormatted = date('h:i:s A');
        $movedToPt = (int)($dispatch['moved_to_pt'] ?? 0);
        if (isset($data['moved_to_pt'])) {
            $movedToPt = (int)$data['moved_to_pt'];
        }

        $scheduledAt = !empty($data['scheduled_at']) ? trim($data['scheduled_at']) : ($dispatch['scheduled_at'] ?? null);
        $scheduledAtSql = null;
        if (!empty($scheduledAt)) {
            $ts = strtotime($scheduledAt);
            if ($ts !== false) {
                $scheduledAtSql = date('Y-m-d H:i:s', $ts);
            }
        }

        $dpStatus = isset($data['dp_status']) ? trim($data['dp_status']) : $dispatch['dp_status'];
        $dpTime = isset($data['dp_time']) ? trim($data['dp_time']) : $dispatch['dp_time'];
        $ptStatus = isset($data['pt_status']) ? trim($data['pt_status']) : $dispatch['pt_status'];
        $ptTime = isset($data['pt_time']) ? trim($data['pt_time']) : $dispatch['pt_time'];
        $publisherId = !empty($data['publisher_id']) ? (int)$data['publisher_id'] : ($dispatch['publisher_id'] ?: ($currentUserId ?: null));
        $publisherName = isset($data['publisher_name']) ? trim($data['publisher_name']) : $dispatch['publisher_name'];
        $remarks = isset($data['remarks']) ? trim($data['remarks']) : $dispatch['remarks'];
        $rating = isset($data['rating']) ? trim($data['rating']) : $dispatch['rating'];
        $existingDpLink = trim($dispatch['link'] ?? '');
        $existingPtLink = trim($dispatch['pt_link'] ?? '');
        $link = isset($data['link']) ? trim($data['link']) : $existingDpLink;
        $ptLink = isset($data['pt_link']) ? trim($data['pt_link']) : $existingPtLink;
        if (!$canUpdateExistingLinks) {
            if ($existingDpLink !== '') $link = $existingDpLink;
            if ($existingPtLink !== '') $ptLink = $existingPtLink;
        }

        // If unified 'status' parameter is passed from the single status dropdown
        if (isset($data['status'])) {
            $unifiedStatus = trim($data['status']);
            if ($unifiedStatus === 'Move to PT') {
                $movedToPt = 1;
                $dpStatus = 'Move to PT';
                $ptStatus = 'Move to PT';
                if (empty($dpTime)) $dpTime = $nowFormatted;
                $scheduledAtSql = null;
            } elseif ($unifiedStatus === 'Scheduled') {
                if (empty($scheduledAtSql)) {
                    $scheduledAtSql = date('Y-m-d H:i:s', strtotime('+1 hour'));
                }
                $schedTimeFormatted = date('h:i:s A', strtotime($scheduledAtSql));
                if ($dispatch['channel'] === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = 'Scheduled';
                    $ptTime = $schedTimeFormatted;
                    $dpStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                } elseif ($dispatch['channel'] === 'All Channels' || $dispatch['channel'] === 'Both') {
                    $dpStatus = 'Scheduled';
                    $ptStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                    $ptTime = $schedTimeFormatted;
                } else {
                    $dpStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                    $ptStatus = 'N/A';
                }
            } elseif ($unifiedStatus === 'Published') {
                $scheduledAtSql = null;
                if ($dispatch['channel'] === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = 'Published';
                    $ptTime = $nowFormatted;
                    $dpStatus = 'Published on PT';
                    $dpTime = $nowFormatted;
                } elseif ($dispatch['channel'] === 'All Channels' || $dispatch['channel'] === 'Both') {
                    $dpStatus = 'Published';
                    $dpTime = $nowFormatted;
                    $ptStatus = 'Published';
                    $ptTime = $nowFormatted;
                } else {
                    $dpStatus = 'Published';
                    $dpTime = $nowFormatted;
                    $ptStatus = 'N/A';
                }
            } else {
                $scheduledAtSql = null;
                if ($dispatch['channel'] === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = $unifiedStatus;
                    if ($unifiedStatus !== 'Pending' && empty($ptTime)) $ptTime = $nowFormatted;
                } else {
                    $dpStatus = $unifiedStatus;
                    if ($unifiedStatus !== 'Pending' && empty($dpTime)) $dpTime = $nowFormatted;
                }
            }
        } else {
            // Auto-sync status: When published on PT, automatically mark DP status as 'Published on PT'
            if ($ptStatus === 'Published' || $ptStatus === 'Published on PT') {
                $scheduledAtSql = null;
                if (empty($dpStatus) || $dpStatus === 'Pending' || $dpStatus === 'Move to PT' || $dpStatus === 'N/A') {
                    $dpStatus = 'Published on PT';
                    if (empty($dpTime)) $dpTime = $nowFormatted;
                }
            } elseif ($dpStatus === 'Published on PT') {
                $scheduledAtSql = null;
                if (empty($ptStatus) || $ptStatus === 'Pending' || $ptStatus === 'N/A') {
                    $ptStatus = 'Published';
                    if (empty($ptTime)) $ptTime = $nowFormatted;
                }
            } elseif ($dpStatus === 'Published') {
                $scheduledAtSql = null;
                if ($dispatch['channel'] === 'Discover Pakistan' && (empty($ptStatus) || $ptStatus === 'Pending')) {
                    $ptStatus = 'N/A';
                }
            } elseif ($dpStatus === 'Scheduled' || $ptStatus === 'Scheduled') {
                if (empty($scheduledAtSql)) {
                    $scheduledAtSql = date('Y-m-d H:i:s', strtotime('+1 hour'));
                }
            } else {
                $scheduledAtSql = null;
            }
            if (!empty($dpStatus) && $dpStatus !== $dispatch['dp_status'] && empty($dpTime)) {
                $dpTime = $nowFormatted;
            }
            if (!empty($ptStatus) && $ptStatus !== $dispatch['pt_status'] && empty($ptTime)) {
                $ptTime = $nowFormatted;
            }
        }

        if (empty($publisherName) && $publisherId) {
            $stmtP = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
            $stmtP->execute([$publisherId]);
            $publisherName = $stmtP->fetchColumn() ?: ($currentUserObj['name'] ?? 'Digital Member');
        }

        $stmtUpdate = $pdo->prepare("
            UPDATE newsroom_dispatches
            SET dp_status = ?, dp_time = ?, pt_status = ?, pt_time = ?, moved_to_pt = ?,
                scheduled_at = ?, publisher_id = ?, publisher_name = ?, remarks = ?, rating = ?, link = ?, pt_link = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmtUpdate->execute([$dpStatus, $dpTime, $ptStatus, $ptTime, $movedToPt, $scheduledAtSql, $publisherId, $publisherName, $remarks, $rating, $link, $ptLink, $id]);

        // Recalculate stats for live response
        $statsStmt = $pdo->query("
            SELECT 
                COUNT(*) as total_dispatches,
                COALESCE(SUM(CASE 
                    WHEN (dp_status = 'Published' OR pt_status = 'Published') 
                     AND ((channel != 'Pakistan Today' AND (moved_to_pt = 0 OR moved_to_pt IS NULL)) OR channel = 'All Channels' OR channel = 'Both') 
                    THEN 1 ELSE 0 END), 0) as dp_published,
                COALESCE(SUM(CASE 
                    WHEN (pt_status = 'Published' OR dp_status = 'Published on PT' OR (dp_status = 'Published' AND (channel = 'Pakistan Today' OR moved_to_pt = 1))) 
                    THEN 1 ELSE 0 END), 0) as pt_published,
                COALESCE(SUM(CASE 
                    WHEN moved_to_pt = 1 OR dp_status = 'Move to PT' OR pt_status = 'Move to PT' 
                    THEN 1 ELSE 0 END), 0) as moved_to_pt_count,
                COALESCE(SUM(CASE WHEN dp_status IN ('Correction', 'Violation') OR pt_status IN ('Correction', 'Violation') THEN 1 ELSE 0 END), 0) as total_corrections,
                COALESCE(SUM(CASE 
                    WHEN (dp_status NOT IN ('Published', 'Published on PT', 'Expire', 'Rejected', 'N/A') AND pt_status NOT IN ('Published', 'Expire', 'Rejected', 'N/A'))
                    THEN 1 ELSE 0 END), 0) as pending_queue
            FROM newsroom_dispatches
        ");
        $liveStats = $statsStmt->fetch();

        echo json_encode([
            'success' => true,
            'message' => 'Digital publishing status updated successfully.',
            'dp_status' => $dpStatus,
            'dp_time' => $dpTime,
            'pt_status' => $ptStatus,
            'pt_time' => $ptTime,
            'moved_to_pt' => $movedToPt,
            'publisher_name' => $publisherName,
            'link' => $link,
            'pt_link' => $ptLink,
            'stats' => $liveStats
        ]);
        break;

    case 'update_link':
    case 'update_links':
        if (!$canAddLinksOnce) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to add links.']);
            exit;
        }
        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dispatch ID is required.']);
            exit;
        }

        $stmtCurr = $pdo->prepare("SELECT link, pt_link FROM newsroom_dispatches WHERE id = ?");
        $stmtCurr->execute([$id]);
        $existingRow = $stmtCurr->fetch(PDO::FETCH_ASSOC);
        if (!$existingRow) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Story dispatch record not found.']);
            exit;
        }

        $existingDp = trim($existingRow['link'] ?? '');
        $existingPt = trim($existingRow['pt_link'] ?? '');

        if ($action === 'update_links' || (array_key_exists('link', $data) && array_key_exists('pt_link', $data))) {
            $newDp = trim($data['link'] ?? '');
            $newPt = trim($data['pt_link'] ?? '');

            if ($existingDp !== '' && $newDp !== $existingDp && !$canUpdateExistingLinks) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Discover Pakistan link is already added. Only Digital HOD can update existing links.']);
                exit;
            }
            if ($existingPt !== '' && $newPt !== $existingPt && !$canUpdateExistingLinks) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Pakistan Today link is already added. Only Digital HOD can update existing links.']);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE newsroom_dispatches SET link = ?, pt_link = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$newDp, $newPt, $id]);
            echo json_encode([
                'success' => true,
                'message' => 'Published story links saved successfully.',
                'link' => $newDp,
                'pt_link' => $newPt
            ]);
        } else {
            $field = ($data['field'] ?? 'link') === 'pt_link' ? 'pt_link' : 'link';
            $val = trim($data['link'] ?? ($data['val'] ?? ''));
            $existingVal = ($field === 'pt_link') ? $existingPt : $existingDp;

            if ($existingVal !== '' && $val !== $existingVal && !$canUpdateExistingLinks) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'This link is already added. Only Digital HOD can update existing links.']);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE newsroom_dispatches SET {$field} = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$val, $id]);
            echo json_encode(['success' => true, 'message' => 'Story link saved successfully.', 'field' => $field, 'val' => $val]);
        }
        break;

    case 'claim_story':
        if (!$canManageDigital) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access Denied: Only Digital department staff or Admins can claim stories.']);
            exit;
        }
        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dispatch ID is required.']);
            exit;
        }
        $pubId = $currentUserObj['id'] ?? null;
        $pubName = $currentUserObj['name'] ?? 'Digital Member';
        $stmtClaim = $pdo->prepare("
            UPDATE newsroom_dispatches
            SET publisher_id = ?,
                publisher_name = ?,
                dp_status = CASE 
                    WHEN dp_status IS NULL OR dp_status = '' OR dp_status = 'Pending' 
                    THEN 'In Progress' 
                    ELSE dp_status 
                END,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmtClaim->execute([$pubId, $pubName, $id]);
        echo json_encode([
            'success' => true,
            'message' => 'Story claimed by ' . $pubName . '!',
            'publisher_id' => $pubId,
            'publisher_name' => $pubName
        ]);
        break;

    case 'update_dispatch':
        if (!$canManageDigital) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access Denied: News Room employees cannot edit dispatch records once sent.'
            ]);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dispatch ID is required.']);
            exit;
        }

        $title = trim($data['title'] ?? '');
        $pathWhatsapp = trim($data['path_whatsapp'] ?? '');
        $channel = trim($data['channel'] ?? 'Discover Pakistan');
        $dispatchDate = !empty($data['dispatch_date']) ? $data['dispatch_date'] : date('Y-m-d');
        $senderId = !empty($data['sender_id']) ? (int)$data['sender_id'] : null;
        $senderName = trim($data['sender_name'] ?? '');
        $dispatchTime = trim($data['dispatch_time'] ?? '');
        $stmtOldLinks = $pdo->prepare("SELECT link, pt_link FROM newsroom_dispatches WHERE id = ?");
        $stmtOldLinks->execute([$id]);
        $oldLinksRow = $stmtOldLinks->fetch(PDO::FETCH_ASSOC) ?: [];
        $existingDpLink = trim($oldLinksRow['link'] ?? '');
        $existingPtLink = trim($oldLinksRow['pt_link'] ?? '');

        $link = trim($data['link'] ?? '');
        $ptLink = trim($data['pt_link'] ?? '');
        if (!$canUpdateExistingLinks) {
            if ($existingDpLink !== '') $link = $existingDpLink;
            if ($existingPtLink !== '') $ptLink = $existingPtLink;
        }
        $dpStatus = trim($data['dp_status'] ?? '');
        $dpTime = trim($data['dp_time'] ?? '');
        $ptStatus = trim($data['pt_status'] ?? '');
        $ptTime = trim($data['pt_time'] ?? '');
        $publisherId = !empty($data['publisher_id']) ? (int)$data['publisher_id'] : null;
        $remarks = trim($data['remarks'] ?? '');
        $rating = trim($data['rating'] ?? '');
        $movedToPt = isset($data['moved_to_pt']) ? (int)$data['moved_to_pt'] : 0;
        $scheduledAt = !empty($data['scheduled_at']) ? trim($data['scheduled_at']) : null;
        $scheduledAtSql = null;
        if (!empty($scheduledAt)) {
            $ts = strtotime($scheduledAt);
            if ($ts !== false) {
                $scheduledAtSql = date('Y-m-d H:i:s', $ts);
            }
        }

        if (isset($data['status'])) {
            $unifiedStatus = trim($data['status']);
            if ($unifiedStatus === 'Move to PT') {
                $movedToPt = 1;
                $dpStatus = 'Move to PT';
                $ptStatus = 'Move to PT';
                $scheduledAtSql = null;
            } elseif ($unifiedStatus === 'Scheduled') {
                if (empty($scheduledAtSql)) {
                    $scheduledAtSql = date('Y-m-d H:i:s', strtotime('+1 hour'));
                }
                $schedTimeFormatted = date('h:i:s A', strtotime($scheduledAtSql));
                if ($channel === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = 'Scheduled';
                    $ptTime = $schedTimeFormatted;
                    $dpStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                } elseif ($channel === 'All Channels' || $channel === 'Both') {
                    $dpStatus = 'Scheduled';
                    $ptStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                    $ptTime = $schedTimeFormatted;
                } else {
                    $dpStatus = 'Scheduled';
                    $dpTime = $schedTimeFormatted;
                    $ptStatus = 'N/A';
                }
            } elseif ($unifiedStatus === 'Published') {
                $scheduledAtSql = null;
                if ($channel === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = 'Published';
                    $dpStatus = 'Published on PT';
                } elseif ($channel === 'All Channels' || $channel === 'Both') {
                    $dpStatus = 'Published';
                    $ptStatus = 'Published';
                } else {
                    $dpStatus = 'Published';
                    $ptStatus = 'N/A';
                }
            } else {
                $scheduledAtSql = null;
                if ($channel === 'Pakistan Today' || $movedToPt === 1) {
                    $ptStatus = $unifiedStatus;
                } else {
                    $dpStatus = $unifiedStatus;
                }
            }
        }

        $stmt = $pdo->prepare("
            UPDATE newsroom_dispatches
            SET title = ?, path_whatsapp = ?, channel = ?, dispatch_date = ?,
                sender_id = ?, sender_name = ?, dispatch_time = ?, link = ?, pt_link = ?,
                dp_status = ?, dp_time = ?, pt_status = ?, pt_time = ?, moved_to_pt = ?,
                scheduled_at = ?, publisher_id = ?, remarks = ?, rating = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            $title, $pathWhatsapp, $channel, $dispatchDate,
            $senderId, $senderName, $dispatchTime, $link, $ptLink,
            $dpStatus, $dpTime, $ptStatus, $ptTime, $movedToPt,
            $scheduledAtSql, $publisherId, $remarks, $rating, $id
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'News dispatch and publishing entry updated successfully.'
        ]);
        break;

    case 'delete':
        if (!$isAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access Denied: Only administrators can delete records.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Dispatch ID is required.']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM newsroom_dispatches WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode([
            'success' => true,
            'message' => 'News dispatch record deleted successfully.'
        ]);
        break;

    case 'get_meta':
        // Fetch News Room staff (Senders)
        $stmtSenders = $pdo->query("
            SELECT e.id, e.name, e.designation, d.name as department_name 
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1 
              AND (d.name LIKE '%News%' OR COALESCE(e.can_dispatch_newsroom, 0) = 1 OR e.role IN ('admin', 'super_admin'))
            ORDER BY e.name ASC
        ");
        $senders = $stmtSenders->fetchAll();

        if (empty($senders)) {
            $senders = $pdo->query("SELECT id, name, designation FROM employees WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
        }

        // Fetch Digital staff (Publishers)
        $stmtPublishers = $pdo->query("
            SELECT e.id, e.name, e.designation, d.name as department_name 
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1 
              AND (d.name LIKE '%Digital%' OR e.role IN ('admin', 'super_admin'))
            ORDER BY e.name ASC
        ");
        $publishers = $stmtPublishers->fetchAll();

        if (empty($publishers)) {
            $publishers = $pdo->query("SELECT id, name, designation FROM employees WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
        }

        $dpStatuses = [
            ['value' => 'In Progress', 'label' => '⚡ In Progress', 'bg' => '#d97706', 'color' => '#ffffff'],
            ['value' => 'Scheduled', 'label' => '🕒 Scheduled', 'bg' => '#0284c7', 'color' => '#ffffff'],
            ['value' => 'Published', 'label' => 'Published', 'bg' => '#16a34a', 'color' => '#ffffff'],
            ['value' => 'Violation', 'label' => 'Violation', 'bg' => '#dc2626', 'color' => '#ffffff'],
            ['value' => 'Correction', 'label' => 'Correction', 'bg' => '#2563eb', 'color' => '#ffffff'],
            ['value' => 'Move to PT', 'label' => 'Move to PT', 'bg' => '#7f1d1d', 'color' => '#ffffff'],
            ['value' => 'Published on PT', 'label' => 'Published on PT', 'bg' => '#15803d', 'color' => '#ffffff'],
            ['value' => 'Expire', 'label' => 'Expire', 'bg' => '#b91c1c', 'color' => '#ffffff'],
            ['value' => 'Rejected', 'label' => 'Rejected', 'bg' => '#78350f', 'color' => '#ffffff']
        ];

        $ptStatuses = [
            ['value' => 'In Progress', 'label' => '⚡ In Progress', 'bg' => '#d97706', 'color' => '#ffffff'],
            ['value' => 'Scheduled', 'label' => '🕒 Scheduled', 'bg' => '#0284c7', 'color' => '#ffffff'],
            ['value' => 'Published', 'label' => 'Published', 'bg' => '#16a34a', 'color' => '#ffffff'],
            ['value' => 'Violation', 'label' => 'Violation', 'bg' => '#dc2626', 'color' => '#ffffff'],
            ['value' => 'Correction', 'label' => 'Correction', 'bg' => '#2563eb', 'color' => '#ffffff'],
            ['value' => 'Expire', 'label' => 'Expire', 'bg' => '#b91c1c', 'color' => '#ffffff'],
            ['value' => 'Rejected', 'label' => 'Rejected', 'bg' => '#78350f', 'color' => '#ffffff']
        ];

        $channels = ['Discover Pakistan', 'Pakistan Today', 'All Channels'];

        echo json_encode([
            'success' => true,
            'senders' => $senders,
            'publishers' => $publishers,
            'dp_statuses' => $dpStatuses,
            'pt_statuses' => $ptStatuses,
            'channels' => $channels
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action.']);
        break;
}
