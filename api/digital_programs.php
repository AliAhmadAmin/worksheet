<?php
/**
 * Discover Pakistan UHD TV - Fresh Programs & Broadcast Production Pipeline API
 * 13-Stage Production Workflow (Pre-Prod, Shoot, Post-Prod), Auto Timeline,
 * WhatsApp-Style Per-Stage Chat + Voice Notes, and Digital Clips/Reels Breakdown
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();

// Parse action cleanly for GET, JSON POST, and multipart/form-data POST (voice/file uploads)
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$data = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $rawInput = file_get_contents('php://input');
        $data = json_decode($rawInput, true) ?? [];
    } else {
        $data = $_POST;
        if (empty($data)) {
            $rawInput = file_get_contents('php://input');
            $decoded = json_decode($rawInput, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
    }
    $action = $data['action'] ?? $action;
}

$currentUserId = (int)($_SESSION['user_id'] ?? ($data['employee_id'] ?? 0));
if (!$currentUserId) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Please log in to continue.']);
    exit;
}

/**
 * Exact 13 Broadcast Production Stages
 */
function getProgramStagesMeta() {
    return [
        // Phase 1: Pre-Production (6)
        ['key' => 'topic', 'label' => 'Topic', 'short' => 'Topic', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '💡', 'placeholder' => 'Enter episode topic, angle, or working title...'],
        ['key' => 'research', 'label' => 'Research', 'short' => 'Research', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '🔍', 'placeholder' => 'Add research notes, facts, guest profile, or reference links...'],
        ['key' => 'questionnaires', 'label' => 'Questionnaires', 'short' => 'Questions', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '❓', 'placeholder' => 'List interview questions & talking points for the Anchor...'],
        ['key' => 'intro', 'label' => 'Intro', 'short' => 'Intro', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '🎬', 'placeholder' => 'Write opening intro script / hook...'],
        ['key' => 'extro', 'label' => 'Extro', 'short' => 'Extro', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '🎞️', 'placeholder' => 'Write closing extro script / sign-off...'],
        ['key' => 'coordination', 'label' => 'Coordination', 'short' => 'Coordination', 'phase' => 'pre_production', 'phase_label' => 'Pre-Production', 'icon' => '📞', 'placeholder' => 'Guest confirmations, studio booking, crew & logistics notes...'],
        // Phase 2: Shoot (1)
        ['key' => 'shoot', 'label' => 'Shoot', 'short' => 'Shoot', 'phase' => 'shoot', 'phase_label' => 'Shoot', 'icon' => '🎥', 'placeholder' => 'Shoot location, camera notes, recording status & remarks...'],
        // Phase 3: Post-Production (6)
        ['key' => 'data_copy', 'label' => 'Data Copy / Verify', 'short' => 'Data Copy', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '💾', 'placeholder' => 'NAS / Archive folder path and card verification status...'],
        ['key' => 'edit', 'label' => 'Edit', 'short' => 'Edit', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '✂️', 'placeholder' => 'Rough cut / assembly edit status & editor notes...'],
        ['key' => 'promo', 'label' => 'Promo', 'short' => 'Promo', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '📢', 'placeholder' => 'Promo cut details, duration & file path...'],
        ['key' => 'final_edit', 'label' => 'Episode Final Edit', 'short' => 'Final Edit', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '🎞️', 'placeholder' => 'Final master edit, graphics, sound mix & color grading notes...'],
        ['key' => 'preview', 'label' => 'Preview', 'short' => 'Preview', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '👁️', 'placeholder' => 'Preview link / QC check notes for HOD approval...'],
        ['key' => 'copy_transmission_digital', 'label' => 'Copy to Transmission & Digital', 'short' => 'TX & Digital', 'phase' => 'post_production', 'phase_label' => 'Post-Production', 'icon' => '📡', 'placeholder' => 'Final TX server path & Digital handover confirmation...']
    ];
}

function getStageMetaByKey($stageKey) {
    foreach (getProgramStagesMeta() as $st) {
        if ($st['key'] === $stageKey) return $st;
    }
    return null;
}

/**
 * Idempotent Auto-Migration for 13-Stage Pipeline, Region/Format/Anchor/Producer & Stage Chat
 */
function ensureProgramPipelineSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM digital_fresh_programs")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('region', $cols, true)) {
            $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN region VARCHAR(20) NOT NULL DEFAULT 'LHR' AFTER episode_no");
        }
        if (!in_array('format_type', $cols, true)) {
            $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN format_type VARCHAR(50) NOT NULL DEFAULT 'Studio' AFTER region");
        }
        if (!in_array('anchor_id', $cols, true)) {
            $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN anchor_id INT NULL AFTER format_type");
        }
        if (!in_array('producer_id', $cols, true)) {
            $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN producer_id INT NULL AFTER anchor_id");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS program_stage_progress (
                id INT AUTO_INCREMENT PRIMARY KEY,
                program_id INT NOT NULL,
                stage_key VARCHAR(40) NOT NULL,
                status ENUM('pending','done','revision','approved') NOT NULL DEFAULT 'pending',
                content_text TEXT NULL,
                content_link VARCHAR(500) NULL,
                completed_by INT NULL,
                completed_at DATETIME NULL,
                approved_by INT NULL,
                approved_at DATETIME NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_prog_stage (program_id, stage_key),
                INDEX idx_prog_stage_prog (program_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS program_stage_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                program_id INT NOT NULL,
                stage_key VARCHAR(40) NOT NULL,
                sender_id INT NOT NULL,
                message_type ENUM('text','voice','file','system') NOT NULL DEFAULT 'text',
                message_text TEXT NULL,
                media_path VARCHAR(500) NULL,
                media_name VARCHAR(255) NULL,
                media_duration_sec INT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_prog_stage_msg (program_id, stage_key, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Exception $e) {
        // Non-fatal if DB user has restricted DDL after initial migration
    }
}

ensureProgramPipelineSchema($pdo);

// Fetch user profile & roles
$stmtUser = $pdo->prepare("
    SELECT e.*, d.name as department_name, t.name as team_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN teams t ON e.team_id = t.id
    WHERE e.id = ?
");
$stmtUser->execute([$currentUserId]);
$currentUser = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];

$userRole = strtolower($currentUser['role'] ?? 'employee');
$userDeptName = strtolower($currentUser['department_name'] ?? '');
$userDesig = strtolower($currentUser['designation'] ?? '');
$userDeptId = (int)($currentUser['department_id'] ?? 0);

$isGlobalAdmin = in_array($userRole, ['super_admin', 'admin', 'manager']);
$isHod = ($isGlobalAdmin || in_array($userRole, ['hod', 'deputy_hod']));
$isDigitalMember = (stripos($userDeptName, 'digital') !== false || $isGlobalAdmin);
$isProductionStaff = (
    $isGlobalAdmin || $isHod ||
    preg_match('/program|production|news|creative|studio|broadcast|archive/i', $userDeptName) ||
    preg_match('/producer|anchor|host|director|editor|research/i', $userDesig)
);

/**
 * Helper: format duration between two timestamps cleanly
 */
function formatElapsedBetween($startTs, $endTs) {
    $diff = $endTs - $startTs;
    if ($diff <= 0) return 'Same moment';
    if ($diff < 60) return $diff . 's';
    if ($diff < 3600) return floor($diff / 60) . 'm';
    if ($diff < 86400) {
        $h = floor($diff / 3600);
        $m = floor(($diff % 3600) / 60);
        return $m > 0 ? "{$h}h {$m}m" : "{$h}h";
    }
    $d = floor($diff / 86400);
    $h = floor(($diff % 86400) / 3600);
    return $h > 0 ? "{$d}d {$h}h" : "{$d}d";
}

/**
 * Compute stage summary & current phase for a program
 */
function computeStageSummary($stageRowsByKey) {
    $stagesMeta = getProgramStagesMeta();
    $total = count($stagesMeta);
    $doneCount = 0;
    $approvedCount = 0;
    $preDone = 0;
    $shootDone = 0;
    $postDone = 0;
    $hasRevision = false;
    $revisionStageKey = null;
    $revisionStageLabel = null;
    $nextStageKey = null;
    $nextStageLabel = null;
    $nextStagePhase = null;
    $compact = [];

    foreach ($stagesMeta as $st) {
        $k = $st['key'];
        $status = $stageRowsByKey[$k]['status'] ?? 'pending';
        $compact[$k] = $status;

        $isDone = ($status === 'done' || $status === 'approved');
        if ($isDone) {
            $doneCount++;
            if ($st['phase'] === 'pre_production') $preDone++;
            elseif ($st['phase'] === 'shoot') $shootDone++;
            elseif ($st['phase'] === 'post_production') $postDone++;
        }
        if ($status === 'approved') {
            $approvedCount++;
        }
        if ($status === 'revision' && !$hasRevision) {
            $hasRevision = true;
            $revisionStageKey = $k;
            $revisionStageLabel = $st['label'];
        }
        if (!$isDone && $nextStageKey === null) {
            $nextStageKey = $k;
            $nextStageLabel = $st['label'];
            $nextStagePhase = $st['phase'];
        }
    }

    // Determine current high-level phase
    $txStatus = $compact['copy_transmission_digital'] ?? 'pending';
    if ($doneCount >= $total || $txStatus === 'done' || $txStatus === 'approved') {
        $currentPhase = 'ready_digital';
    } elseif ($postDone > 0 || $shootDone > 0) {
        $currentPhase = 'post_production';
    } elseif ($preDone >= 6) {
        $currentPhase = 'shoot';
    } else {
        $currentPhase = 'pre_production';
    }

    return [
        'stages_total' => $total,
        'stages_done_count' => $doneCount,
        'stages_approved_count' => $approvedCount,
        'pre_done' => $preDone,
        'pre_total' => 6,
        'shoot_done' => $shootDone,
        'shoot_total' => 1,
        'post_done' => $postDone,
        'post_total' => 6,
        'has_revision' => $hasRevision,
        'revision_stage_key' => $revisionStageKey,
        'revision_stage_label' => $revisionStageLabel,
        'next_stage_key' => $nextStageKey,
        'next_stage_label' => $nextStageLabel,
        'next_stage_phase' => $nextStagePhase,
        'current_phase' => $currentPhase,
        'stages_compact' => $compact
    ];
}

/**
 * Evaluate permissions for a specific program
 */
function getProgramPermissions($prog, $currentUserId, $isHod, $isAssignedEditor, $isProductionStaff) {
    $isLocked = (int)($prog['is_locked'] ?? 0) === 1;
    $isAnchor = !empty($prog['anchor_id']) && (int)$prog['anchor_id'] === $currentUserId;
    $isProducer = !empty($prog['producer_id']) && (int)$prog['producer_id'] === $currentUserId;

    return [
        'can_manage' => $isHod,
        'can_approve' => $isHod,
        'is_anchor' => $isAnchor,
        'is_producer' => $isProducer,
        'is_assigned_to_me' => $isAssignedEditor,
        'can_work' => $isLocked ? $isHod : ($isHod || $isAssignedEditor),
        'can_update_pre_prod' => $isLocked ? $isHod : ($isHod || $isProducer || $isAnchor),
        'can_update_post_prod' => $isLocked ? $isHod : ($isHod || $isProducer),
        'can_chat' => $isLocked ? $isHod : ($isHod || $isProducer || $isAnchor || $isAssignedEditor || $isProductionStaff)
    ];
}

/**
 * Increment Episode Number smartly
 */
function incrementEpisodeNumber($ep) {
    $ep = trim((string)$ep);
    if ($ep === '') return '1';
    if (is_numeric($ep)) return (string)((int)$ep + 1);

    if (preg_match('/^(.*?)(\d+)$/', $ep, $matches)) {
        $prefix = $matches[1];
        $num = (int)$matches[2];
        $padLen = strlen($matches[2]);
        $newNum = str_pad($num + 1, $padLen, '0', STR_PAD_LEFT);
        return $prefix . $newNum;
    }

    if (preg_match('/^(\d+)(\s*[a-zA-Z]*)$/', $ep, $matches)) {
        $num = (int)$matches[1];
        $suffix = $matches[2];
        return ($num + 1) . $suffix;
    }

    if (preg_match('/\d+/', $ep, $m)) {
        return preg_replace('/\d+/', (int)$m[0] + 1, $ep, 1);
    }

    return $ep . ' (Next)';
}

/**
 * Auto-roll over a recurring program to next week (+7 days)
 * Preserves region, format_type, anchor_id, producer_id, and digital editors
 */
function autoRollOverProgram($pdo, $progId, $currentUserId) {
    $stmt = $pdo->prepare("SELECT * FROM digital_fresh_programs WHERE id = ?");
    $stmt->execute([$progId]);
    $prog = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$prog || (int)($prog['is_recurring'] ?? 1) !== 1) {
        return null;
    }

    $currentDate = $prog['program_date'];
    $nextDate = date('Y-m-d', strtotime($currentDate . ' +7 days'));
    $nextDay = date('l', strtotime($nextDate));
    $nextEp = incrementEpisodeNumber($prog['episode_no']);

    $stmtChk = $pdo->prepare("SELECT id FROM digital_fresh_programs WHERE program_name = ? AND program_date = ?");
    $stmtChk->execute([$prog['program_name'], $nextDate]);
    $existingId = $stmtChk->fetchColumn();

    if ($existingId) {
        return (int)$existingId;
    }

    $stmtIns = $pdo->prepare("
        INSERT INTO digital_fresh_programs (
            program_date, program_name, episode_no, region, format_type, anchor_id, producer_id,
            source_url, status, is_locked, notes, assigned_by, broadcast_day, is_recurring
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0, ?, ?, ?, 1)
    ");
    $stmtIns->execute([
        $nextDate,
        $prog['program_name'],
        $nextEp,
        $prog['region'] ?? 'LHR',
        $prog['format_type'] ?? 'Studio',
        !empty($prog['anchor_id']) ? (int)$prog['anchor_id'] : null,
        !empty($prog['producer_id']) ? (int)$prog['producer_id'] : null,
        $prog['source_url'] ?? null,
        $prog['notes'] ?? null,
        $currentUserId,
        $nextDay
    ]);
    $newProgId = (int)$pdo->lastInsertId();

    $stmtEds = $pdo->prepare("SELECT employee_id FROM digital_program_editors WHERE program_id = ?");
    $stmtEds->execute([$progId]);
    $editorIds = $stmtEds->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($editorIds)) {
        $stmtInsEd = $pdo->prepare("INSERT IGNORE INTO digital_program_editors (program_id, employee_id) VALUES (?, ?)");
        foreach ($editorIds as $eid) {
            $stmtInsEd->execute([$newProgId, $eid]);
        }
    }

    return [
        'id' => $newProgId,
        'date' => $nextDate,
        'episode_no' => $nextEp,
        'program_name' => $prog['program_name'],
        'day' => $nextDay
    ];
}

switch ($action) {
    case 'list':
        $date = $_GET['date'] ?? null;
        $dateFrom = $_GET['date_from'] ?? null;
        $dateTo = $_GET['date_to'] ?? null;
        $month = $_GET['month'] ?? null;
        $status = $_GET['status'] ?? 'all';
        $region = trim($_GET['region'] ?? 'all');
        $phaseFilter = trim($_GET['phase'] ?? 'all');
        $programName = trim($_GET['program_name'] ?? 'all');
        $editorId = !empty($_GET['editor_id']) ? (int)$_GET['editor_id'] : null;
        $search = trim($_GET['search'] ?? '');

        $where = ["1=1"];
        $params = [];

        if (!empty($date)) {
            $where[] = "p.program_date = ?";
            $params[] = $date;
        } elseif (!empty($dateFrom) && !empty($dateTo)) {
            $where[] = "p.program_date BETWEEN ? AND ?";
            $params[] = $dateFrom;
            $params[] = $dateTo;
        } elseif (!empty($month)) {
            $where[] = "p.program_date LIKE ?";
            $params[] = "{$month}%";
        }

        if ($status !== 'all' && in_array($status, ['pending', 'in_progress', 'completed'])) {
            $where[] = "p.status = ?";
            $params[] = $status;
        }

        if ($region !== '' && $region !== 'all') {
            $where[] = "p.region = ?";
            $params[] = $region;
        }

        if ($programName !== '' && $programName !== 'all') {
            $where[] = "p.program_name = ?";
            $params[] = $programName;
        }

        if ($editorId) {
            $where[] = "p.id IN (SELECT program_id FROM digital_program_editors WHERE employee_id = ?)";
            $params[] = $editorId;
        }

        if ($search !== '') {
            $where[] = "(
                p.program_name LIKE ?
                OR p.episode_no LIKE ?
                OR p.notes LIKE ?
                OR p.region LIKE ?
                OR p.format_type LIKE ?
                OR anc.name LIKE ?
                OR prd.name LIKE ?
                OR p.id IN (SELECT dpe.program_id FROM digital_program_editors dpe JOIN employees e ON dpe.employee_id = e.id WHERE e.name LIKE ?)
            )";
            $s = "%{$search}%";
            for ($i = 0; $i < 8; $i++) $params[] = $s;
        }

        $sql = "
            SELECT p.*,
                   u.name as assigned_by_name,
                   anc.name as anchor_name,
                   anc.avatar as anchor_avatar,
                   prd.name as producer_name,
                   prd.avatar as producer_avatar,
                   (SELECT COUNT(*) FROM digital_program_links WHERE program_id = p.id AND link_type = 'clip') as clips_count,
                   (SELECT COUNT(*) FROM digital_program_links WHERE program_id = p.id AND link_type = 'reel') as reels_count
            FROM digital_fresh_programs p
            LEFT JOIN employees u ON p.assigned_by = u.id
            LEFT JOIN employees anc ON p.anchor_id = anc.id
            LEFT JOIN employees prd ON p.producer_id = prd.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY p.program_date ASC, p.id ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $programs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtProgNames = $pdo->query("SELECT DISTINCT program_name FROM digital_fresh_programs WHERE program_name IS NOT NULL AND program_name != '' ORDER BY program_name ASC");
        $allProgramNames = $stmtProgNames->fetchAll(PDO::FETCH_COLUMN);

        $emptyStats = [
            'total' => 0,
            'pre_production' => 0,
            'shoot' => 0,
            'post_production' => 0,
            'ready_digital' => 0,
            'pending' => 0,
            'in_progress' => 0,
            'completed' => 0,
            'clips' => 0,
            'reels' => 0
        ];

        if (empty($programs)) {
            echo json_encode([
                'success' => true,
                'programs' => [],
                'stats' => $emptyStats,
                'is_hod' => $isHod,
                'current_user_id' => $currentUserId,
                'program_names' => $allProgramNames,
                'stages_meta' => getProgramStagesMeta()
            ]);
            exit;
        }

        $progIds = array_column($programs, 'id');
        $placeholders = implode(',', array_fill(0, count($progIds), '?'));

        // Batch 1: Assigned Digital Editors
        $stmtEditors = $pdo->prepare("
            SELECT pe.program_id, e.id, e.name, e.designation, e.avatar, e.emp_code
            FROM digital_program_editors pe
            JOIN employees e ON pe.employee_id = e.id
            WHERE pe.program_id IN ($placeholders)
            ORDER BY e.name ASC
        ");
        $stmtEditors->execute($progIds);
        $editorsMap = [];
        foreach ($stmtEditors->fetchAll(PDO::FETCH_ASSOC) as $ed) {
            $editorsMap[$ed['program_id']][] = [
                'id' => (int)$ed['id'],
                'name' => $ed['name'],
                'designation' => $ed['designation'],
                'avatar' => $ed['avatar'],
                'emp_code' => $ed['emp_code']
            ];
        }

        // Batch 2: Clips & Reels Links
        $stmtLinks = $pdo->prepare("
            SELECT l.*, e.name as added_by_name
            FROM digital_program_links l
            LEFT JOIN employees e ON l.added_by = e.id
            WHERE l.program_id IN ($placeholders)
            ORDER BY l.id ASC
        ");
        $stmtLinks->execute($progIds);
        $linksMap = [];
        foreach ($stmtLinks->fetchAll(PDO::FETCH_ASSOC) as $lk) {
            $type = $lk['link_type'] === 'reel' ? 'reels' : 'clips';
            $linksMap[$lk['program_id']][$type][] = [
                'id' => (int)$lk['id'],
                'type' => $lk['link_type'],
                'url' => $lk['url'],
                'title' => $lk['title'],
                'added_by' => (int)$lk['added_by'],
                'added_by_name' => $lk['added_by_name'] ?: 'Team Member',
                'created_at' => $lk['created_at']
            ];
        }

        // Batch 3: 13-Stage Progress
        $stmtStages = $pdo->prepare("
            SELECT program_id, stage_key, status, completed_at, approved_at
            FROM program_stage_progress
            WHERE program_id IN ($placeholders)
        ");
        $stmtStages->execute($progIds);
        $stagesMap = [];
        foreach ($stmtStages->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $stagesMap[$sr['program_id']][$sr['stage_key']] = $sr;
        }

        // Batch 4: Stage Chat & Voice Counts
        $stmtMsgCounts = $pdo->prepare("
            SELECT program_id,
                   COUNT(*) as total_msgs,
                   SUM(CASE WHEN message_type = 'voice' THEN 1 ELSE 0 END) as voice_msgs,
                   SUM(CASE WHEN message_type != 'system' THEN 1 ELSE 0 END) as user_msgs
            FROM program_stage_messages
            WHERE program_id IN ($placeholders)
            GROUP BY program_id
        ");
        $stmtMsgCounts->execute($progIds);
        $msgCountMap = [];
        foreach ($stmtMsgCounts->fetchAll(PDO::FETCH_ASSOC) as $mc) {
            $msgCountMap[$mc['program_id']] = [
                'total' => (int)$mc['total_msgs'],
                'voice' => (int)$mc['voice_msgs'],
                'user' => (int)$mc['user_msgs']
            ];
        }

        $stats = $emptyStats;
        $filteredPrograms = [];

        foreach ($programs as $prog) {
            $pid = (int)$prog['id'];
            $prog['id'] = $pid;
            $prog['is_locked'] = (int)$prog['is_locked'];
            $prog['region'] = $prog['region'] ?: 'LHR';
            $prog['format_type'] = $prog['format_type'] ?: 'Studio';
            $prog['anchor_id'] = !empty($prog['anchor_id']) ? (int)$prog['anchor_id'] : null;
            $prog['producer_id'] = !empty($prog['producer_id']) ? (int)$prog['producer_id'] : null;
            $prog['clips_count'] = (int)$prog['clips_count'];
            $prog['reels_count'] = (int)$prog['reels_count'];
            $prog['editors'] = $editorsMap[$pid] ?? [];
            $prog['clips'] = $linksMap[$pid]['clips'] ?? [];
            $prog['reels'] = $linksMap[$pid]['reels'] ?? [];

            $summary = computeStageSummary($stagesMap[$pid] ?? []);
            $prog = array_merge($prog, $summary);

            $mc = $msgCountMap[$pid] ?? ['total' => 0, 'voice' => 0, 'user' => 0];
            $prog['messages_count'] = $mc['user'];
            $prog['voice_count'] = $mc['voice'];

            // Tally KPI stats BEFORE applying phase filter so KPI cards always show complete counts for the current date/region scope
            $stats['total']++;
            if ($prog['current_phase'] === 'ready_digital') $stats['ready_digital']++;
            elseif ($prog['current_phase'] === 'post_production') $stats['post_production']++;
            elseif ($prog['current_phase'] === 'shoot') $stats['shoot']++;
            else $stats['pre_production']++;

            if ($prog['status'] === 'completed') $stats['completed']++;
            elseif ($prog['status'] === 'in_progress') $stats['in_progress']++;
            else $stats['pending']++;

            $stats['clips'] += $prog['clips_count'];
            $stats['reels'] += $prog['reels_count'];

            // Apply phase filter if active
            if ($phaseFilter !== '' && $phaseFilter !== 'all' && $prog['current_phase'] !== $phaseFilter) {
                continue;
            }

            $isAssignedEditor = false;
            foreach ($prog['editors'] as $ed) {
                if ($ed['id'] === $currentUserId) {
                    $isAssignedEditor = true;
                    break;
                }
            }

            $perms = getProgramPermissions($prog, $currentUserId, $isHod, $isAssignedEditor, $isProductionStaff);
            $prog = array_merge($prog, $perms);

            // Can current user click 1-click "Mark Next Stage Done"?
            $canAdvanceNext = false;
            if ($prog['next_stage_key']) {
                if ($prog['next_stage_phase'] === 'post_production') {
                    $canAdvanceNext = $perms['can_update_post_prod'];
                } else {
                    $canAdvanceNext = $perms['can_update_pre_prod'];
                }
            }
            $prog['can_advance_next'] = $canAdvanceNext;

            $filteredPrograms[] = $prog;
        }

        echo json_encode([
            'success' => true,
            'programs' => $filteredPrograms,
            'stats' => $stats,
            'is_hod' => $isHod,
            'current_user_id' => $currentUserId,
            'program_names' => $allProgramNames,
            'stages_meta' => getProgramStagesMeta()
        ]);
        break;

    case 'calendar_counts':
        $month = $_GET['month'] ?? date('Y-m');
        $stmt = $pdo->prepare("
            SELECT program_date,
                   COUNT(*) as total,
                   SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                   SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                   SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
            FROM digital_fresh_programs
            WHERE program_date LIKE ?
            GROUP BY program_date
        ");
        $stmt->execute(["{$month}%"]);
        $days = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $calendarData = [];
        foreach ($days as $d) {
            $calendarData[$d['program_date']] = [
                'total' => (int)$d['total'],
                'completed' => (int)$d['completed'],
                'in_progress' => (int)$d['in_progress'],
                'pending' => (int)$d['pending']
            ];
        }

        echo json_encode([
            'success' => true,
            'month' => $month,
            'days' => $calendarData
        ]);
        break;

    case 'get_workspace':
        $progId = (int)($_GET['program_id'] ?? $data['program_id'] ?? 0);
        if (!$progId) {
            echo json_encode(['success' => false, 'message' => 'Invalid program ID.']);
            exit;
        }

        $stmtProg = $pdo->prepare("
            SELECT p.*,
                   u.name as assigned_by_name,
                   anc.name as anchor_name, anc.avatar as anchor_avatar, anc.designation as anchor_designation,
                   prd.name as producer_name, prd.avatar as producer_avatar, prd.designation as producer_designation
            FROM digital_fresh_programs p
            LEFT JOIN employees u ON p.assigned_by = u.id
            LEFT JOIN employees anc ON p.anchor_id = anc.id
            LEFT JOIN employees prd ON p.producer_id = prd.id
            WHERE p.id = ?
        ");
        $stmtProg->execute([$progId]);
        $prog = $stmtProg->fetch(PDO::FETCH_ASSOC);

        if (!$prog) {
            echo json_encode(['success' => false, 'message' => 'Program not found.']);
            exit;
        }

        $prog['id'] = (int)$prog['id'];
        $prog['is_locked'] = (int)$prog['is_locked'];
        $prog['region'] = $prog['region'] ?: 'LHR';
        $prog['format_type'] = $prog['format_type'] ?: 'Studio';
        $prog['anchor_id'] = !empty($prog['anchor_id']) ? (int)$prog['anchor_id'] : null;
        $prog['producer_id'] = !empty($prog['producer_id']) ? (int)$prog['producer_id'] : null;

        // Assigned Digital Editors
        $stmtEd = $pdo->prepare("
            SELECT e.id, e.name, e.designation, e.avatar
            FROM digital_program_editors pe
            JOIN employees e ON pe.employee_id = e.id
            WHERE pe.program_id = ?
            ORDER BY e.name ASC
        ");
        $stmtEd->execute([$progId]);
        $editors = $stmtEd->fetchAll(PDO::FETCH_ASSOC);
        $isAssignedEditor = false;
        foreach ($editors as $ed) {
            if ((int)$ed['id'] === $currentUserId) {
                $isAssignedEditor = true;
                break;
            }
        }
        $prog['editors'] = $editors;
        $perms = getProgramPermissions($prog, $currentUserId, $isHod, $isAssignedEditor, $isProductionStaff);
        $prog = array_merge($prog, $perms);

        // Fetch all stage progress rows
        $stmtSt = $pdo->prepare("
            SELECT sp.*,
                   cb.name as completed_by_name,
                   ab.name as approved_by_name
            FROM program_stage_progress sp
            LEFT JOIN employees cb ON sp.completed_by = cb.id
            LEFT JOIN employees ab ON sp.approved_by = ab.id
            WHERE sp.program_id = ?
        ");
        $stmtSt->execute([$progId]);
        $stageRowsByKey = [];
        foreach ($stmtSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $stageRowsByKey[$sr['stage_key']] = $sr;
        }

        // Fetch all stage messages
        $stmtMsgs = $pdo->prepare("
            SELECT m.*,
                   e.name as sender_name,
                   e.avatar as sender_avatar,
                   e.role as sender_role,
                   e.designation as sender_designation
            FROM program_stage_messages m
            LEFT JOIN employees e ON m.sender_id = e.id
            WHERE m.program_id = ?
            ORDER BY m.id ASC
        ");
        $stmtMsgs->execute([$progId]);
        $allMsgs = $stmtMsgs->fetchAll(PDO::FETCH_ASSOC);

        $messagesByStage = [];
        $stageMsgStats = [];
        foreach ($allMsgs as $m) {
            $sk = $m['stage_key'];
            $m['id'] = (int)$m['id'];
            $m['sender_id'] = (int)$m['sender_id'];
            $m['media_duration_sec'] = $m['media_duration_sec'] !== null ? (int)$m['media_duration_sec'] : null;
            $m['is_mine'] = ($m['sender_id'] === $currentUserId);
            $m['can_delete'] = ($m['message_type'] !== 'system') && ($isHod || ($m['is_mine'] && !$prog['is_locked']));
            $messagesByStage[$sk][] = $m;

            if (!isset($stageMsgStats[$sk])) {
                $stageMsgStats[$sk] = ['user' => 0, 'voice' => 0, 'total' => 0];
            }
            $stageMsgStats[$sk]['total']++;
            if ($m['message_type'] !== 'system') $stageMsgStats[$sk]['user']++;
            if ($m['message_type'] === 'voice') $stageMsgStats[$sk]['voice']++;
        }

        // Merge stages metadata with DB state
        $stagesMeta = getProgramStagesMeta();
        $stages = [];
        foreach ($stagesMeta as $meta) {
            $k = $meta['key'];
            $row = $stageRowsByKey[$k] ?? null;
            $canUpdateThis = ($meta['phase'] === 'post_production') ? $perms['can_update_post_prod'] : $perms['can_update_pre_prod'];
            $stages[] = array_merge($meta, [
                'status' => $row['status'] ?? 'pending',
                'content_text' => $row['content_text'] ?? '',
                'content_link' => $row['content_link'] ?? '',
                'completed_by' => !empty($row['completed_by']) ? (int)$row['completed_by'] : null,
                'completed_by_name' => $row['completed_by_name'] ?? null,
                'completed_at' => $row['completed_at'] ?? null,
                'approved_by' => !empty($row['approved_by']) ? (int)$row['approved_by'] : null,
                'approved_by_name' => $row['approved_by_name'] ?? null,
                'approved_at' => $row['approved_at'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
                'messages_count' => $stageMsgStats[$k]['user'] ?? 0,
                'voice_count' => $stageMsgStats[$k]['voice'] ?? 0,
                'can_update' => $canUpdateThis
            ]);
        }

        $summary = computeStageSummary($stageRowsByKey);
        $prog = array_merge($prog, $summary);

        // Build Automatic Chronological Timeline
        $timelineEvents = [];
        if (!empty($prog['created_at'])) {
            $timelineEvents[] = [
                'ts' => strtotime($prog['created_at']),
                'datetime' => $prog['created_at'],
                'type' => 'created',
                'icon' => '🎬',
                'stage_key' => null,
                'stage_label' => 'Episode Scheduled',
                'phase_label' => 'Setup',
                'actor' => $prog['assigned_by_name'] ?: 'Management',
                'detail' => "{$prog['program_name']} ({$prog['episode_no']}) • {$prog['region']} • {$prog['format_type']}"
            ];
        }

        foreach ($stages as $st) {
            if (!empty($st['completed_at'])) {
                $timelineEvents[] = [
                    'ts' => strtotime($st['completed_at']),
                    'datetime' => $st['completed_at'],
                    'type' => 'done',
                    'icon' => $st['icon'],
                    'stage_key' => $st['key'],
                    'stage_label' => $st['label'],
                    'phase_label' => $st['phase_label'],
                    'actor' => $st['completed_by_name'] ?: 'Team Member',
                    'detail' => 'Completed ' . $st['label'] . ($st['content_text'] ? ' — ' . mb_strimwidth(trim($st['content_text']), 0, 90, '...') : '')
                ];
            }
            if (!empty($st['approved_at'])) {
                $timelineEvents[] = [
                    'ts' => strtotime($st['approved_at']),
                    'datetime' => $st['approved_at'],
                    'type' => 'approved',
                    'icon' => '✅',
                    'stage_key' => $st['key'],
                    'stage_label' => $st['label'],
                    'phase_label' => $st['phase_label'],
                    'actor' => $st['approved_by_name'] ?: 'HOD',
                    'detail' => 'Approved ' . $st['label']
                ];
            }
        }

        // Also include revision system events so the timeline reflects back-and-forth accurately
        foreach ($allMsgs as $m) {
            if ($m['message_type'] === 'system' && stripos($m['message_text'] ?? '', 'revision') !== false) {
                $meta = getStageMetaByKey($m['stage_key']);
                $timelineEvents[] = [
                    'ts' => strtotime($m['created_at']),
                    'datetime' => $m['created_at'],
                    'type' => 'revision',
                    'icon' => '🔁',
                    'stage_key' => $m['stage_key'],
                    'stage_label' => $meta ? $meta['label'] : $m['stage_key'],
                    'phase_label' => $meta ? $meta['phase_label'] : '',
                    'actor' => $m['sender_name'] ?: 'HOD',
                    'detail' => $m['message_text']
                ];
            }
        }

        usort($timelineEvents, function ($a, $b) {
            return $a['ts'] <=> $b['ts'];
        });

        $prevTs = null;
        foreach ($timelineEvents as &$ev) {
            $ev['elapsed_label'] = ($prevTs !== null) ? ('+' . formatElapsedBetween($prevTs, $ev['ts'])) : 'Start';
            $prevTs = $ev['ts'];
            unset($ev['ts']);
        }

        echo json_encode([
            'success' => true,
            'program' => $prog,
            'stages' => $stages,
            'messages_by_stage' => $messagesByStage,
            'timeline' => $timelineEvents,
            'current_user_id' => $currentUserId
        ]);
        break;

    case 'update_stage':
        $progId = (int)($data['program_id'] ?? 0);
        $stageKey = trim($data['stage_key'] ?? '');
        $newStatus = isset($data['status']) ? trim($data['status']) : null;
        $hasContentText = array_key_exists('content_text', $data);
        $hasContentLink = array_key_exists('content_link', $data);
        $contentText = $hasContentText ? trim((string)$data['content_text']) : null;
        $contentLink = $hasContentLink ? trim((string)$data['content_link']) : null;
        $note = trim((string)($data['note'] ?? ''));

        $stageMeta = getStageMetaByKey($stageKey);
        if (!$progId || !$stageMeta) {
            echo json_encode(['success' => false, 'message' => 'Invalid program or stage.']);
            exit;
        }

        if ($newStatus !== null && !in_array($newStatus, ['pending', 'done', 'revision', 'approved'], true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid stage status.']);
            exit;
        }

        $stmtProg = $pdo->prepare("SELECT * FROM digital_fresh_programs WHERE id = ?");
        $stmtProg->execute([$progId]);
        $prog = $stmtProg->fetch(PDO::FETCH_ASSOC);
        if (!$prog) {
            echo json_encode(['success' => false, 'message' => 'Program not found.']);
            exit;
        }

        $stmtEd = $pdo->prepare("SELECT 1 FROM digital_program_editors WHERE program_id = ? AND employee_id = ?");
        $stmtEd->execute([$progId, $currentUserId]);
        $isAssignedEditor = (bool)$stmtEd->fetchColumn();
        $perms = getProgramPermissions($prog, $currentUserId, $isHod, $isAssignedEditor, $isProductionStaff);

        if ((int)$prog['is_locked'] === 1 && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'This episode is locked. Only HOD/Admin can modify stages.']);
            exit;
        }

        // Approval / Revision strictly HOD or Admin
        if (in_array($newStatus, ['approved', 'revision'], true) && !$perms['can_approve']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HOD or Admin can approve or request revisions.']);
            exit;
        }

        // Stage update check (Producer = all stages, Anchor = pre-prod & shoot, HOD = all)
        $canUpdateThis = ($stageMeta['phase'] === 'post_production') ? $perms['can_update_post_prod'] : $perms['can_update_pre_prod'];
        if (!$canUpdateThis) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to update this stage.']);
            exit;
        }

        // Load existing row if any
        $stmtExisting = $pdo->prepare("SELECT * FROM program_stage_progress WHERE program_id = ? AND stage_key = ?");
        $stmtExisting->execute([$progId, $stageKey]);
        $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC);

        $finalStatus = $newStatus !== null ? $newStatus : ($existing['status'] ?? 'pending');
        $finalContent = $hasContentText ? $contentText : ($existing['content_text'] ?? null);
        $finalLink = $hasContentLink ? $contentLink : ($existing['content_link'] ?? null);

        $completedBy = $existing['completed_by'] ?? null;
        $completedAt = $existing['completed_at'] ?? null;
        $approvedBy = $existing['approved_by'] ?? null;
        $approvedAt = $existing['approved_at'] ?? null;
        $now = date('Y-m-d H:i:s');

        $statusChanged = ($newStatus !== null && $newStatus !== ($existing['status'] ?? 'pending'));

        if ($finalStatus === 'done') {
            $completedBy = $currentUserId;
            $completedAt = $now;
            $approvedBy = null;
            $approvedAt = null;
        } elseif ($finalStatus === 'approved') {
            if (!$completedAt) {
                $completedBy = $currentUserId;
                $completedAt = $now;
            }
            $approvedBy = $currentUserId;
            $approvedAt = $now;
        } elseif ($finalStatus === 'revision') {
            $approvedBy = null;
            $approvedAt = null;
        } elseif ($finalStatus === 'pending') {
            $completedBy = null;
            $completedAt = null;
            $approvedBy = null;
            $approvedAt = null;
        }

        $stmtUpsert = $pdo->prepare("
            INSERT INTO program_stage_progress (
                program_id, stage_key, status, content_text, content_link,
                completed_by, completed_at, approved_by, approved_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                content_text = VALUES(content_text),
                content_link = VALUES(content_link),
                completed_by = VALUES(completed_by),
                completed_at = VALUES(completed_at),
                approved_by = VALUES(approved_by),
                approved_at = VALUES(approved_at)
        ");
        $stmtUpsert->execute([
            $progId, $stageKey, $finalStatus, $finalContent, $finalLink,
            $completedBy, $completedAt, $approvedBy, $approvedAt
        ]);

        // Auto-move parent program from pending -> in_progress once production begins
        if ($prog['status'] === 'pending' && ($finalStatus === 'done' || $finalStatus === 'approved' || ($finalContent !== null && $finalContent !== ''))) {
            $pdo->prepare("UPDATE digital_fresh_programs SET status = 'in_progress' WHERE id = ? AND status = 'pending'")->execute([$progId]);
        }

        // Insert concise automatic system log into stage chat when status changes
        $systemMsg = null;
        if ($statusChanged) {
            $sysText = '';
            if ($finalStatus === 'done') {
                $sysText = "Marked {$stageMeta['label']} as Done";
            } elseif ($finalStatus === 'approved') {
                $sysText = "Approved {$stageMeta['label']}";
            } elseif ($finalStatus === 'revision') {
                $sysText = "Requested revision on {$stageMeta['label']}" . ($note !== '' ? ": {$note}" : '');
            } else {
                $sysText = "Reset {$stageMeta['label']} to Pending";
            }

            $stmtSys = $pdo->prepare("
                INSERT INTO program_stage_messages (program_id, stage_key, sender_id, message_type, message_text)
                VALUES (?, ?, ?, 'system', ?)
            ");
            $stmtSys->execute([$progId, $stageKey, $currentUserId, $sysText]);
            $systemMsg = [
                'id' => (int)$pdo->lastInsertId(),
                'program_id' => $progId,
                'stage_key' => $stageKey,
                'sender_id' => $currentUserId,
                'sender_name' => $currentUser['name'] ?? 'Team Member',
                'message_type' => 'system',
                'message_text' => $sysText,
                'created_at' => $now
            ];
        }

        echo json_encode([
            'success' => true,
            'message' => $statusChanged ? "{$stageMeta['label']} updated to " . ucfirst($finalStatus) . "." : "{$stageMeta['label']} notes saved.",
            'stage_key' => $stageKey,
            'status' => $finalStatus,
            'completed_at' => $completedAt,
            'approved_at' => $approvedAt,
            'system_message' => $systemMsg
        ]);
        break;

    case 'send_stage_message':
        $progId = (int)($data['program_id'] ?? 0);
        $stageKey = trim($data['stage_key'] ?? '');
        $msgText = trim((string)($data['message_text'] ?? ''));
        $durationSec = isset($data['media_duration_sec']) && $data['media_duration_sec'] !== '' ? max(0, (int)$data['media_duration_sec']) : null;

        $stageMeta = getStageMetaByKey($stageKey);
        if (!$progId || !$stageMeta) {
            echo json_encode(['success' => false, 'message' => 'Invalid program or stage.']);
            exit;
        }

        $stmtProg = $pdo->prepare("SELECT * FROM digital_fresh_programs WHERE id = ?");
        $stmtProg->execute([$progId]);
        $prog = $stmtProg->fetch(PDO::FETCH_ASSOC);
        if (!$prog) {
            echo json_encode(['success' => false, 'message' => 'Program not found.']);
            exit;
        }

        $stmtEd = $pdo->prepare("SELECT 1 FROM digital_program_editors WHERE program_id = ? AND employee_id = ?");
        $stmtEd->execute([$progId, $currentUserId]);
        $isAssignedEditor = (bool)$stmtEd->fetchColumn();
        $perms = getProgramPermissions($prog, $currentUserId, $isHod, $isAssignedEditor, $isProductionStaff);

        if (!$perms['can_chat']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => $prog['is_locked'] ? 'Episode is locked. Only HOD can post messages.' : 'You do not have permission to post in this stage chat.']);
            exit;
        }

        $msgType = 'text';
        $mediaPath = null;
        $mediaName = null;

        if (!empty($_FILES['media_file']) && ($_FILES['media_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['media_file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                echo json_encode(['success' => false, 'message' => 'File upload failed (error code ' . $file['error'] . ').']);
                exit;
            }

            $maxBytes = 5 * 1024 * 1024; // 5 MB cap keeps storage & playback lightweight
            if ($file['size'] > $maxBytes) {
                echo json_encode(['success' => false, 'message' => 'File is too large. Maximum allowed size is 5 MB.']);
                exit;
            }

            $origName = basename($file['name'] ?: 'attachment');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $audioExts = ['webm', 'ogg', 'mp3', 'm4a', 'wav', 'aac', 'opus'];
            $fileExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'txt', 'xlsx', 'csv'];

            if (in_array($ext, $audioExts, true)) {
                $msgType = 'voice';
            } elseif (in_array($ext, $fileExts, true)) {
                $msgType = 'file';
            } else {
                echo json_encode(['success' => false, 'message' => 'Unsupported file format. Allowed: Audio (webm, ogg, mp3, m4a, wav), PDF, Images, Word/Text.']);
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/program_media';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $htaccessPath = $uploadDir . '/.htaccess';
            if (!file_exists($htaccessPath)) {
                @file_put_contents($htaccessPath, "php_flag engine off\nOptions -Indexes\n");
            }

            $safeStage = preg_replace('/[^a-z0-9_]/', '', strtolower($stageKey));
            $uniqueFile = sprintf('prog_%d_%s_%d_%s.%s', $progId, $safeStage, time(), bin2hex(random_bytes(4)), $ext);
            $destPath = $uploadDir . '/' . $uniqueFile;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                echo json_encode(['success' => false, 'message' => 'Failed to save uploaded media file.']);
                exit;
            }

            $mediaPath = 'uploads/program_media/' . $uniqueFile;
            $mediaName = $origName;
        }

        if ($msgText === '' && $mediaPath === null) {
            echo json_encode(['success' => false, 'message' => 'Please type a message, record a voice note, or attach a file.']);
            exit;
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO program_stage_messages (
                program_id, stage_key, sender_id, message_type, message_text,
                media_path, media_name, media_duration_sec
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtIns->execute([
            $progId, $stageKey, $currentUserId, $msgType,
            $msgText !== '' ? $msgText : null,
            $mediaPath, $mediaName, $durationSec
        ]);
        $newId = (int)$pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => [
                'id' => $newId,
                'program_id' => $progId,
                'stage_key' => $stageKey,
                'sender_id' => $currentUserId,
                'sender_name' => $currentUser['name'] ?? 'Team Member',
                'sender_avatar' => $currentUser['avatar'] ?? null,
                'sender_role' => $currentUser['role'] ?? 'employee',
                'sender_designation' => $currentUser['designation'] ?? '',
                'message_type' => $msgType,
                'message_text' => $msgText !== '' ? $msgText : null,
                'media_path' => $mediaPath,
                'media_name' => $mediaName,
                'media_duration_sec' => $durationSec,
                'created_at' => date('Y-m-d H:i:s'),
                'is_mine' => true,
                'can_delete' => true
            ]
        ]);
        break;

    case 'delete_stage_message':
        $msgId = (int)($data['message_id'] ?? 0);
        if (!$msgId) {
            echo json_encode(['success' => false, 'message' => 'Invalid message ID.']);
            exit;
        }

        $stmtM = $pdo->prepare("
            SELECT m.*, p.is_locked
            FROM program_stage_messages m
            JOIN digital_fresh_programs p ON m.program_id = p.id
            WHERE m.id = ?
        ");
        $stmtM->execute([$msgId]);
        $msg = $stmtM->fetch(PDO::FETCH_ASSOC);
        if (!$msg) {
            echo json_encode(['success' => false, 'message' => 'Message not found.']);
            exit;
        }
        if ($msg['message_type'] === 'system') {
            echo json_encode(['success' => false, 'message' => 'System timeline logs cannot be deleted.']);
            exit;
        }
        if ((int)$msg['is_locked'] === 1 && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Program is locked.']);
            exit;
        }
        if (!$isHod && (int)$msg['sender_id'] !== $currentUserId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You can only delete your own messages.']);
            exit;
        }

        if (!empty($msg['media_path']) && strpos($msg['media_path'], 'uploads/program_media/') === 0) {
            $fullPath = __DIR__ . '/../' . $msg['media_path'];
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        $pdo->prepare("DELETE FROM program_stage_messages WHERE id = ?")->execute([$msgId]);

        echo json_encode(['success' => true, 'message' => 'Message deleted.']);
        break;

    case 'save_program':
        if (!$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Permission Denied: Only HOD or Administrator can assign or edit programs.']);
            exit;
        }

        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $progDate = trim($data['program_date'] ?? date('Y-m-d'));
        $progName = trim($data['program_name'] ?? '');
        $episodeNo = trim($data['episode_no'] ?? '');
        $region = strtoupper(trim($data['region'] ?? 'LHR'));
        if (!in_array($region, ['LHR', 'KHI', 'ISB'], true)) $region = 'LHR';
        $formatType = trim($data['format_type'] ?? 'Studio');
        if ($formatType === '') $formatType = 'Studio';
        $anchorId = !empty($data['anchor_id']) ? (int)$data['anchor_id'] : null;
        $producerId = !empty($data['producer_id']) ? (int)$data['producer_id'] : null;
        $sourceUrl = trim($data['source_url'] ?? '');
        $notes = trim($data['notes'] ?? '');
        $isRecurring = isset($data['is_recurring']) ? (int)$data['is_recurring'] : 1;
        $broadcastDay = date('l', strtotime($progDate));
        $editorIds = is_array($data['editor_ids'] ?? null) ? array_map('intval', $data['editor_ids']) : [];

        if (empty($progName)) {
            echo json_encode(['success' => false, 'message' => 'Program Name is required.']);
            exit;
        }
        if (empty($episodeNo)) {
            echo json_encode(['success' => false, 'message' => 'Episode # is required.']);
            exit;
        }

        if ($id > 0) {
            $stmtUp = $pdo->prepare("
                UPDATE digital_fresh_programs
                SET program_date = ?, program_name = ?, episode_no = ?, region = ?, format_type = ?,
                    anchor_id = ?, producer_id = ?, source_url = ?, notes = ?, broadcast_day = ?, is_recurring = ?
                WHERE id = ?
            ");
            $stmtUp->execute([$progDate, $progName, $episodeNo, $region, $formatType, $anchorId, $producerId, $sourceUrl, $notes, $broadcastDay, $isRecurring, $id]);
            $progId = $id;
        } else {
            $stmtIns = $pdo->prepare("
                INSERT INTO digital_fresh_programs (
                    program_date, program_name, episode_no, region, format_type, anchor_id, producer_id,
                    source_url, status, is_locked, notes, assigned_by, broadcast_day, is_recurring
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0, ?, ?, ?, ?)
            ");
            $stmtIns->execute([$progDate, $progName, $episodeNo, $region, $formatType, $anchorId, $producerId, $sourceUrl, $notes, $currentUserId, $broadcastDay, $isRecurring]);
            $progId = (int)$pdo->lastInsertId();
        }

        // Sync Digital Editors (optional so programs can start in Pre-Production)
        $pdo->prepare("DELETE FROM digital_program_editors WHERE program_id = ?")->execute([$progId]);
        if (!empty($editorIds)) {
            $stmtEditorIns = $pdo->prepare("INSERT IGNORE INTO digital_program_editors (program_id, employee_id) VALUES (?, ?)");
            foreach ($editorIds as $eid) {
                if ($eid > 0) {
                    $stmtEditorIns->execute([$progId, $eid]);
                }
            }
        }

        echo json_encode([
            'success' => true,
            'message' => $id > 0 ? 'Program updated successfully!' : 'Program scheduled successfully!',
            'program_id' => $progId
        ]);
        break;

    case 'update_status':
        $progId = (int)($data['id'] ?? 0);
        $newStatus = trim($data['status'] ?? '');

        if (!$progId || !in_array($newStatus, ['pending', 'in_progress', 'completed'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid program ID or status.']);
            exit;
        }

        $stmtChk = $pdo->prepare("SELECT * FROM digital_fresh_programs WHERE id = ?");
        $stmtChk->execute([$progId]);
        $prog = $stmtChk->fetch(PDO::FETCH_ASSOC);

        if (!$prog) {
            echo json_encode(['success' => false, 'message' => 'Program not found.']);
            exit;
        }

        $stmtAssigned = $pdo->prepare("SELECT 1 FROM digital_program_editors WHERE program_id = ? AND employee_id = ?");
        $stmtAssigned->execute([$progId, $currentUserId]);
        $isAssigned = (bool)$stmtAssigned->fetchColumn();

        if (!$isHod && !$isAssigned) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You are not assigned to this program.']);
            exit;
        }

        if ((int)$prog['is_locked'] === 1 && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'This program is completed and locked. Only HOD can unlock or modify it.']);
            exit;
        }

        $isLocked = ($newStatus === 'completed') ? 1 : 0;

        $stmtUp = $pdo->prepare("UPDATE digital_fresh_programs SET status = ?, is_locked = ? WHERE id = ?");
        $stmtUp->execute([$newStatus, $isLocked, $progId]);

        $rolloverInfo = null;
        if ($newStatus === 'completed' && (int)($prog['is_recurring'] ?? 1) === 1) {
            $rolloverResult = autoRollOverProgram($pdo, $progId, $currentUserId);
            if (is_array($rolloverResult)) {
                $rolloverInfo = $rolloverResult;
            }
        }

        echo json_encode([
            'success' => true,
            'message' => "Program status updated to " . ucfirst(str_replace('_', ' ', $newStatus)) . ($isLocked ? ' (Program Locked 🔒)' : '') . ($rolloverInfo ? " • Next week's episode ({$rolloverInfo['episode_no']}) auto-scheduled for {$rolloverInfo['date']} ({$rolloverInfo['day']})!" : ''),
            'status' => $newStatus,
            'is_locked' => $isLocked,
            'rollover' => $rolloverInfo
        ]);
        break;

    case 'rollover_week':
        if (!$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HOD or Administrator can roll over week schedule.']);
            exit;
        }

        $dateFrom = trim($data['date_from'] ?? '');
        $dateTo = trim($data['date_to'] ?? '');

        if (empty($dateFrom) || empty($dateTo)) {
            echo json_encode(['success' => false, 'message' => 'Valid week date range is required.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT id FROM digital_fresh_programs
            WHERE program_date BETWEEN ? AND ? AND is_recurring = 1
            ORDER BY program_date ASC
        ");
        $stmt->execute([$dateFrom, $dateTo]);
        $programs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $created = [];
        foreach ($programs as $p) {
            $res = autoRollOverProgram($pdo, $p['id'], $currentUserId);
            if (is_array($res)) {
                $created[] = $res;
            }
        }

        $count = count($created);
        echo json_encode([
            'success' => true,
            'message' => $count > 0 ? "Successfully auto-advanced {$count} program(s) to next week with incremented episode numbers!" : "All recurring programs for next week are already up-to-date.",
            'created_count' => $count,
            'episodes' => $created
        ]);
        break;

    case 'toggle_lock':
        if (!$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HOD or Administrator can lock/unlock programs.']);
            exit;
        }

        $progId = (int)($data['id'] ?? 0);
        $lockVal = !empty($data['is_locked']) ? 1 : 0;

        $stmtUp = $pdo->prepare("UPDATE digital_fresh_programs SET is_locked = ? WHERE id = ?");
        $stmtUp->execute([$lockVal, $progId]);

        echo json_encode([
            'success' => true,
            'message' => $lockVal ? 'Program locked successfully.' : 'Program unlocked successfully.',
            'is_locked' => $lockVal
        ]);
        break;

    case 'add_link':
        $progId = (int)($data['program_id'] ?? 0);
        $linkType = trim($data['link_type'] ?? 'clip');
        $url = trim($data['url'] ?? '');
        $title = trim($data['title'] ?? '');

        if (!$progId || empty($url) || !in_array($linkType, ['clip', 'reel'])) {
            echo json_encode(['success' => false, 'message' => 'Please provide a valid program ID, URL, and link type.']);
            exit;
        }

        $stmtChk = $pdo->prepare("SELECT * FROM digital_fresh_programs WHERE id = ?");
        $stmtChk->execute([$progId]);
        $prog = $stmtChk->fetch(PDO::FETCH_ASSOC);

        if (!$prog) {
            echo json_encode(['success' => false, 'message' => 'Program not found.']);
            exit;
        }

        if ((int)$prog['is_locked'] === 1 && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Program is locked. Only HOD can modify locked programs.']);
            exit;
        }

        $stmtAssigned = $pdo->prepare("SELECT 1 FROM digital_program_editors WHERE program_id = ? AND employee_id = ?");
        $stmtAssigned->execute([$progId, $currentUserId]);
        $isAssigned = (bool)$stmtAssigned->fetchColumn();

        if (!$isHod && !$isAssigned) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You are not assigned to edit this program.']);
            exit;
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO digital_program_links (program_id, link_type, added_by, url, title)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtIns->execute([$progId, $linkType, $currentUserId, $url, $title]);
        $newLinkId = (int)$pdo->lastInsertId();

        $stmtLinks = $pdo->prepare("
            SELECT l.*, e.name as added_by_name
            FROM digital_program_links l
            LEFT JOIN employees e ON l.added_by = e.id
            WHERE l.program_id = ? AND l.link_type = ?
            ORDER BY l.id ASC
        ");
        $stmtLinks->execute([$progId, $linkType]);
        $links = $stmtLinks->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'message' => ucfirst($linkType) . ' link added successfully!',
            'link_id' => $newLinkId,
            'count' => count($links),
            'links' => $links
        ]);
        break;

    case 'delete_link':
        $linkId = (int)($data['link_id'] ?? 0);
        if (!$linkId) {
            echo json_encode(['success' => false, 'message' => 'Invalid link ID.']);
            exit;
        }

        $stmtLink = $pdo->prepare("SELECT l.*, p.is_locked FROM digital_program_links l JOIN digital_fresh_programs p ON l.program_id = p.id WHERE l.id = ?");
        $stmtLink->execute([$linkId]);
        $link = $stmtLink->fetch(PDO::FETCH_ASSOC);

        if (!$link) {
            echo json_encode(['success' => false, 'message' => 'Link not found.']);
            exit;
        }

        if ((int)$link['is_locked'] === 1 && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Program is locked. Only HOD can delete links.']);
            exit;
        }

        if (!$isHod && (int)$link['added_by'] !== $currentUserId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You can only delete links that you added.']);
            exit;
        }

        $progId = (int)$link['program_id'];
        $linkType = $link['link_type'];

        $pdo->prepare("DELETE FROM digital_program_links WHERE id = ?")->execute([$linkId]);

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM digital_program_links WHERE program_id = ? AND link_type = ?");
        $stmtCount->execute([$progId, $linkType]);
        $newCount = (int)$stmtCount->fetchColumn();

        echo json_encode([
            'success' => true,
            'message' => ucfirst($linkType) . ' link removed.',
            'count' => $newCount
        ]);
        break;

    case 'delete_program':
        if (!$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HOD or Administrator can delete programs.']);
            exit;
        }

        $progId = (int)($data['id'] ?? 0);
        if (!$progId) {
            echo json_encode(['success' => false, 'message' => 'Invalid program ID.']);
            exit;
        }

        // Remove uploaded media files for this program
        $stmtMedia = $pdo->prepare("SELECT media_path FROM program_stage_messages WHERE program_id = ? AND media_path IS NOT NULL");
        $stmtMedia->execute([$progId]);
        foreach ($stmtMedia->fetchAll(PDO::FETCH_COLUMN) as $mp) {
            if (strpos($mp, 'uploads/program_media/') === 0) {
                $fullPath = __DIR__ . '/../' . $mp;
                if (is_file($fullPath)) @unlink($fullPath);
            }
        }

        $pdo->prepare("DELETE FROM program_stage_messages WHERE program_id = ?")->execute([$progId]);
        $pdo->prepare("DELETE FROM program_stage_progress WHERE program_id = ?")->execute([$progId]);
        $pdo->prepare("DELETE FROM digital_program_links WHERE program_id = ?")->execute([$progId]);
        $pdo->prepare("DELETE FROM digital_program_editors WHERE program_id = ?")->execute([$progId]);
        $pdo->prepare("DELETE FROM digital_fresh_programs WHERE id = ?")->execute([$progId]);

        echo json_encode([
            'success' => true,
            'message' => 'Program deleted successfully.'
        ]);
        break;

    case 'get_editors':
        // Digital editors list
        $sql = "
            SELECT DISTINCT e.id, e.name, e.designation, e.avatar, e.emp_code, d.name as department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1
              AND (
                  LOWER(d.name) LIKE '%digital%'
                  OR e.id IN (
                      SELECT ed.employee_id
                      FROM employee_departments ed
                      JOIN departments d2 ON ed.department_id = d2.id
                      WHERE LOWER(d2.name) LIKE '%digital%'
                  )
              )
            ORDER BY e.name ASC
        ";
        $editors = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        if (empty($editors) && $isHod) {
            $editors = $pdo->query("SELECT id, name, designation, avatar, emp_code FROM employees WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        }

        // All active staff for Program Anchor & Producer dropdowns
        $allStaff = $pdo->query("
            SELECT e.id, e.name, e.designation, e.avatar, e.emp_code, d.name as department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1
            ORDER BY e.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'editors' => $editors,
            'all_staff' => $allStaff
        ]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid API action.']);
        break;
}
