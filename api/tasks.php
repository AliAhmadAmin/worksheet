<?php
/**
 * Task Assigner API: Admin Assignment & Employee Task Management
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/notifications_helper.php';
require_once __DIR__ . '/../includes/HodWhatsAppService.php';

$pdo = getDbConnection();
try { $pdo->exec("ALTER TABLE tasks ADD COLUMN start_date DATETIME NULL AFTER created_at"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE tasks MODIFY COLUMN start_date DATETIME NULL"); } catch (Exception $e) {}

function parseTaskStartDateTime($raw, $fallbackNow = true) {
    $raw = trim((string)$raw);
    if ($raw !== '') {
        $norm = str_replace('T', ' ', $raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $norm)) {
            return strlen($norm) === 16 ? ($norm . ':00') : $norm;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $norm)) {
            return $norm . ' ' . date('H:i:s');
        }
    }
    return $fallbackNow ? date('Y-m-d H:i:s') : null;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

$data = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

$currentUserId = $_SESSION['user_id'] ?? ($data['employee_id'] ?? 1);
$stmtUserCheck = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
$stmtUserCheck->execute([$currentUserId]);
$currentUserObj = $stmtUserCheck->fetch() ?: [];

$currentUserRole = $currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee');
$isSuperAdmin = ($currentUserRole === 'super_admin' || $currentUserRole === 'admin');
$isHod = ($currentUserRole === 'hod');
$canAssign = $isSuperAdmin || $isHod || !empty($currentUserObj['can_assign_tasks']);
$canEdit = $isSuperAdmin || $isHod || !empty($currentUserObj['can_edit_tasks']);
$userDeptId = (int)($currentUserObj['department_id'] ?? 0);

// For task assigning and viewing, each HOD strictly manages tasks for their own direct department(s)
// (Child sub-departments under parent departments have their own respective HODs and isolated task silos)
$directDeptIds = ($userDeptId > 0) ? [$userDeptId] : [];
if (!empty($currentUserId)) {
    $stmtDirect = $pdo->prepare("SELECT id FROM departments WHERE hod_id = ? AND is_active = 1");
    $stmtDirect->execute([(int)$currentUserId]);
    $directDepts = $stmtDirect->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($directDepts)) {
        $directDeptIds = array_merge($directDeptIds, array_map('intval', $directDepts));
    }
}
$directDeptIds = array_values(array_unique(array_filter($directDeptIds)));

if (in_array($action, ['get_tasks', 'get_task_details', 'get_assignable_employees', 'badge_count'])) {
    session_write_close();
}

switch ($action) {
    case 'badge_count':
        $bWhere = "COALESCE(t.status, 'pending') != 'completed'";
        $bParams = [];
        if ($canAssign || $canEdit) {
            if (!$isSuperAdmin && !empty($directDeptIds)) {
                $ph = implode(',', array_fill(0, count($directDeptIds), '?'));
                $bWhere .= " AND (e.department_id IN ($ph) OR (t.department_id IN ($ph) AND (t.assigned_to = 0 OR t.assigned_to IS NULL)) OR t.assigned_by = ?)";
                foreach ($directDeptIds as $dId) { $bParams[] = $dId; }
                foreach ($directDeptIds as $dId) { $bParams[] = $dId; }
                $bParams[] = $currentUserId;
            }
        } else {
            $bWhere .= " AND t.assigned_to = ?";
            $bParams[] = $currentUserId;
        }
        $stmtTb = $pdo->prepare("SELECT COUNT(*) FROM tasks t LEFT JOIN employees e ON t.assigned_to = e.id WHERE {$bWhere}");
        $stmtTb->execute($bParams);
        echo json_encode(['success' => true, 'pending_count' => (int)$stmtTb->fetchColumn()]);
        break;

    case 'get_assignable_employees':
        // Return all active organization employees for company-wide cross-department task assignment
        $stmt = $pdo->query("
            SELECT e.id, e.name, e.designation, e.emp_code, e.department_id, e.avatar,
                   COALESCE(d.name, 'General') as department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1
            ORDER BY d.name ASC, e.name ASC
        ");
        $assignable = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'employees' => $assignable]);
        break;

    case 'get_tasks':
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? null;
        $deptFilter = $_GET['department_id'] ?? null;
        $scope = $_GET['scope'] ?? 'my_dept'; // 'my_dept', 'assigned_by_me', 'all'
        $dateFrom = $_GET['date_from'] ?? null;
        $dateTo = $_GET['date_to'] ?? null;
        $search = trim($_GET['search'] ?? '');

        if ($canAssign || $canEdit) {
            $baseWhere = "1=1";
            $baseParams = [];

            // Scope Filtering:
            // - 'others': Tasks assigned by this HOD to members OUTSIDE their primary departmental team
            // - 'my_dept': ALL tasks belonging to this HOD's direct departmental team members
            if ($scope === 'others') {
                if (!$isSuperAdmin && !empty($directDeptIds)) {
                    $placeholders = implode(',', array_fill(0, count($directDeptIds), '?'));
                    $baseWhere .= " AND t.assigned_by = ? 
                              AND (e.department_id NOT IN ($placeholders) OR e.department_id IS NULL)";
                    $baseParams[] = $currentUserId;
                    foreach ($directDeptIds as $dId) { $baseParams[] = $dId; }
                } else {
                    $baseWhere .= " AND t.assigned_by = ?";
                    $baseParams[] = $currentUserId;
                }
            } elseif (!$isSuperAdmin && !empty($directDeptIds)) {
                $placeholders = implode(',', array_fill(0, count($directDeptIds), '?'));
                $baseWhere .= " AND (
                    e.department_id IN ($placeholders) 
                    OR (t.department_id IN ($placeholders) AND (t.assigned_to = 0 OR t.assigned_to IS NULL))
                    OR t.assigned_by = ?
                )";
                foreach ($directDeptIds as $dId) { $baseParams[] = $dId; }
                foreach ($directDeptIds as $dId) { $baseParams[] = $dId; }
                $baseParams[] = $currentUserId;
            }

            if (!empty($deptFilter) && $deptFilter !== 'all') {
                $baseWhere .= " AND (e.department_id = ? OR t.department_id = ?)";
                $baseParams[] = (int)$deptFilter;
                $baseParams[] = (int)$deptFilter;
            }

            if ($empFilter) {
                $baseWhere .= " AND t.assigned_to = ?";
                $baseParams[] = $empFilter;
            }

            if (!empty($dateFrom) && !empty($dateTo)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) BETWEEN ? AND ?";
                $baseParams[] = $dateFrom;
                $baseParams[] = $dateTo;
            } elseif (!empty($dateFrom)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) >= ?";
                $baseParams[] = $dateFrom;
            } elseif (!empty($dateTo)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) <= ?";
                $baseParams[] = $dateTo;
            }

            if (!empty($search)) {
                $baseWhere .= " AND (t.title LIKE ? OR t.description LIKE ? OR e.name LIKE ? OR e.emp_code LIKE ? OR e.designation LIKE ?)";
                $searchWild = "%$search%";
                $baseParams[] = $searchWild;
                $baseParams[] = $searchWild;
                $baseParams[] = $searchWild;
                $baseParams[] = $searchWild;
                $baseParams[] = $searchWild;
            }

            // Summary Stats across the current scope/date range
            $statsStmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    COALESCE(SUM(CASE WHEN t.status = 'pending' THEN 1 ELSE 0 END), 0) as pending,
                    COALESCE(SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress,
                    COALESCE(SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END), 0) as completed
                FROM tasks t
                LEFT JOIN employees e ON t.assigned_to = e.id
                WHERE {$baseWhere}
            ");
            $statsStmt->execute($baseParams);
            $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];

            // Filtered tasks query
            $taskWhere = $baseWhere;
            $taskParams = $baseParams;
            if ($statusFilter) {
                $taskWhere .= " AND t.status = ?";
                $taskParams[] = $statusFilter;
            }

            $sql = "
                SELECT t.*, 
                       COALESCE(e.name, 'Unassigned') as employee_name, 
                       COALESCE(e.designation, 'Staff') as employee_designation,
                       COALESCE(e.emp_code, t.emp_code, '') as employee_code,
                       COALESCE(e.whatsapp_number, e.phone, '') as employee_phone,
                       COALESCE(edep.name, 'General') as employee_dept_name,
                       COALESCE(a.name, 'Admin') as assigner_name,
                       COALESCE(adep.name, 'Management') as assigner_dept_name,
                       COALESCE(d.name, t.department, 'Production') as department_name
                FROM tasks t
                LEFT JOIN employees e ON t.assigned_to = e.id
                LEFT JOIN departments edep ON e.department_id = edep.id
                LEFT JOIN employees a ON t.assigned_by = a.id
                LEFT JOIN departments adep ON a.department_id = adep.id
                LEFT JOIN departments d ON t.department_id = d.id
                WHERE {$taskWhere}
                ORDER BY t.created_at DESC, t.id DESC
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($taskParams);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            // Employee view: ONLY tasks assigned to this employee (from any HOD / department across the organization)
            $baseWhere = "t.assigned_to = ?";
            $baseParams = [$currentUserId];

            if (!empty($dateFrom) && !empty($dateTo)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) BETWEEN ? AND ?";
                $baseParams[] = $dateFrom;
                $baseParams[] = $dateTo;
            } elseif (!empty($dateFrom)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) >= ?";
                $baseParams[] = $dateFrom;
            } elseif (!empty($dateTo)) {
                $baseWhere .= " AND DATE(COALESCE(t.start_date, t.created_at)) <= ?";
                $baseParams[] = $dateTo;
            }

            if (!empty($search)) {
                $baseWhere .= " AND (t.title LIKE ? OR t.description LIKE ?)";
                $searchWild = "%$search%";
                $baseParams[] = $searchWild;
                $baseParams[] = $searchWild;
            }

            $statsStmt = $pdo->prepare("
                SELECT 
                    COUNT(*) as total,
                    COALESCE(SUM(CASE WHEN t.status = 'pending' THEN 1 ELSE 0 END), 0) as pending,
                    COALESCE(SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress,
                    COALESCE(SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END), 0) as completed
                FROM tasks t
                WHERE {$baseWhere}
            ");
            $statsStmt->execute($baseParams);
            $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];

            $taskWhere = $baseWhere;
            $taskParams = $baseParams;
            if ($statusFilter) {
                $taskWhere .= " AND t.status = ?";
                $taskParams[] = $statusFilter;
            }

            $sql = "
                SELECT t.*, 
                       COALESCE(e.name, 'Unassigned') as employee_name, 
                       COALESCE(e.emp_code, t.emp_code, '') as employee_code,
                       COALESCE(edep.name, 'General') as employee_dept_name,
                       COALESCE(a.name, 'Admin') as assigner_name,
                       COALESCE(adep.name, 'Management') as assigner_dept_name,
                       COALESCE(d.name, t.department, 'Production') as department_name
                FROM tasks t
                LEFT JOIN employees e ON t.assigned_to = e.id
                LEFT JOIN departments edep ON e.department_id = edep.id
                LEFT JOIN employees a ON t.assigned_by = a.id
                LEFT JOIN departments adep ON a.department_id = adep.id
                LEFT JOIN departments d ON t.department_id = d.id
                WHERE {$taskWhere}
                ORDER BY t.created_at DESC, t.id DESC
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($taskParams);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        echo json_encode([
            'success' => true,
            'tasks' => $tasks,
            'stats' => [
                'total' => (int)($stats['total'] ?? 0),
                'pending' => (int)($stats['pending'] ?? 0),
                'in_progress' => (int)($stats['in_progress'] ?? 0),
                'completed' => (int)($stats['completed'] ?? 0)
            ]
        ]);
        break;

    case 'create_task':
        if (!$canAssign) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to assign tasks.']);
            exit;
        }

        $assignedTo = (int)($data['assigned_to'] ?? 0);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $rawLink = trim($data['link'] ?? '');
        // Automatically strip surrounding quotes (e.g. from Windows "Copy as path" -> "C:\path")
        $link = trim($rawLink, " \t\n\r\0\x0B\"'");
        $contentType = trim($data['content_type'] ?? 'General');
        $priority = $data['priority'] ?? 'medium';
        $startDate = parseTaskStartDateTime($data['start_date'] ?? '', true);
        $dueDate = !empty($data['due_date']) ? $data['due_date'] : null;
        $sendWhatsApp = isset($data['send_whatsapp']) ? (bool)$data['send_whatsapp'] : true;

        if (!$assignedTo || empty($title)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee and task title are required.']);
            exit;
        }

        // Fetch employee details (primary department & code)
        $checkEmp = $pdo->prepare("SELECT department_id, emp_code FROM employees WHERE id = ?");
        $checkEmp->execute([$assignedTo]);
        $empInfo = $checkEmp->fetch(PDO::FETCH_ASSOC);
        if (!$empInfo) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Selected employee was not found.']);
            exit;
        }
        $targetDeptId = (int)($empInfo['department_id'] ?? 0);
        $empCode = $empInfo['emp_code'] ?? '';

        // Company-wide cross-department task assignment:
        // Any authorized assigner can assign tasks to any employee across the entire organization.
        // By default, task belongs to the assigning department (e.g. Digital HOD requests a graphic from Creative Designer),
        // or to the explicitly selected department.
        if (!empty($data['department_id'])) {
            $taskDeptId = (int)$data['department_id'];
        } else {
            $taskDeptId = $userDeptId > 0 ? $userDeptId : (!empty($directDeptIds) ? $directDeptIds[0] : ($targetDeptId > 0 ? $targetDeptId : 1));
        }

        $stmtDeptName = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
        $stmtDeptName->execute([$taskDeptId]);
        $deptName = $stmtDeptName->fetchColumn() ?: ($currentUserObj['department_name'] ?? 'Production');
        $department = !empty($data['department']) ? trim($data['department']) : $deptName;

        $stmt = $pdo->prepare("
            INSERT INTO tasks (assigned_by, assigned_to, title, description, link, content_type, department, department_id, priority, status, start_date, due_date, emp_code) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)
        ");
        $stmt->execute([$currentUserId, $assignedTo, $title, $description, $link, $contentType, $department, $taskDeptId, $priority, $startDate, $dueDate, $empCode]);
        $newTaskId = (int)$pdo->lastInsertId();

        // In-App + PWA Push Notification to Assignee
        if ($assignedTo > 0) {
            $assignerName = $currentUserObj['name'] ?? ($_SESSION['user_name'] ?? 'HOD');
            $startLabel = date('d M, h:i A', strtotime($startDate));
            dpCreateNotification(
                $pdo,
                [$assignedTo],
                $currentUserId,
                'task_assigned',
                "🎯 New Task: {$title}",
                "Assigned by {$assignerName} • Start {$startLabel}" . ($dueDate ? " • Due {$dueDate}" : ''),
                "tasks.php"
            );
        }

        $waResult = null;
        if ($sendWhatsApp) {
            $waService = new HodWhatsAppService($pdo);
            $hodWaCfg = $waService->getSettings($currentUserId);
            if (!isset($hodWaCfg['auto_send_on_assign']) || (int)$hodWaCfg['auto_send_on_assign'] !== 0) {
                $waResult = $waService->sendTaskWhatsAppNotification($newTaskId, $currentUserId);
            }
        }

        $msg = 'Task assigned successfully.';
        if ($waResult && !empty($waResult['success'])) {
            $msg .= ' ' . $waResult['message'];
        }

        echo json_encode([
            'success' => true, 
            'message' => $msg, 
            'task_id' => $newTaskId,
            'whatsapp_result' => $waResult
        ]);
        break;

    case 'send_whatsapp':
        if (!$canAssign) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to send task notifications.']);
            exit;
        }

        $taskId = (int)($data['task_id'] ?? 0);
        if (!$taskId) {
            echo json_encode(['success' => false, 'message' => 'Task ID is required.']);
            exit;
        }

        $waService = new HodWhatsAppService($pdo);
        $res = $waService->sendTaskWhatsAppNotification($taskId, $currentUserId);
        echo json_encode($res);
        break;

    case 'update_status':
        $taskId = (int)($data['task_id'] ?? 0);
        $newStatus = $data['status'] ?? 'pending';

        if (!in_array($newStatus, ['pending', 'in_progress', 'completed'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            exit;
        }

        // Verify task owner if employee
        if (!$isSuperAdmin && !$canEdit) {
            $check = $pdo->prepare("SELECT id FROM tasks WHERE id = ? AND assigned_to = ?");
            $check->execute([$taskId, $currentUserId]);
            if (!$check->fetch()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'You do not have permission to update this task.']);
                exit;
            }
        }

        $completedAt = ($newStatus === 'completed') ? date('Y-m-d H:i:s') : null;
        $stmt = $pdo->prepare("UPDATE tasks SET status = ?, completed_at = ? WHERE id = ?");
        $stmt->execute([$newStatus, $completedAt, $taskId]);

        echo json_encode(['success' => true, 'message' => 'Task status updated to ' . $newStatus]);
        break;

    case 'update_task':
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to edit tasks.']);
            exit;
        }

        $taskId = (int)($data['task_id'] ?? 0);
        $assignedTo = (int)($data['assigned_to'] ?? 0);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $rawLink = trim($data['link'] ?? '');
        // Automatically strip surrounding quotes
        $link = trim($rawLink, " \t\n\r\0\x0B\"'");
        $contentType = trim($data['content_type'] ?? 'General');
        $priority = $data['priority'] ?? 'medium';
        $status = $data['status'] ?? 'pending';
        $startDate = parseTaskStartDateTime($data['start_date'] ?? '', false);
        $dueDate = !empty($data['due_date']) ? $data['due_date'] : null;

        if (!$taskId || !$assignedTo || empty($title)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Task ID, assigned employee, and title are required.']);
            exit;
        }

        // Fetch current status to check completed_at
        $checkStmt = $pdo->prepare("SELECT status, completed_at, assigned_by, department_id, department, start_date, created_at FROM tasks WHERE id = ?");
        $checkStmt->execute([$taskId]);
        $currentTask = $checkStmt->fetch();

        if (!$currentTask) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Task not found.']);
            exit;
        }

        $department = !empty($data['department']) ? trim($data['department']) : ($currentTask['department'] ?? 'General');

        // Strict HOD isolation: Only allow editing tasks created by this user or belonging to their department
        if (!$isSuperAdmin) {
            $isAssignedByMe = ((int)$currentTask['assigned_by'] === $currentUserId);
            $isMyDeptTask = (!empty($directDeptIds) && in_array((int)$currentTask['department_id'], $directDeptIds, true));
            if (!$isAssignedByMe && !$isMyDeptTask) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access Denied: You can only edit tasks created by your department.']);
                exit;
            }
        }

        $completedAt = $currentTask['completed_at'];
        if ($status === 'completed' && !$completedAt) {
            $completedAt = date('Y-m-d H:i:s');
        } elseif ($status !== 'completed') {
            $completedAt = null;
        }

        $finalStartDate = $startDate ?: ($currentTask['start_date'] ?: ($currentTask['created_at'] ?: date('Y-m-d H:i:s')));

        $stmt = $pdo->prepare("
            UPDATE tasks 
            SET assigned_to = ?, title = ?, description = ?, link = ?, content_type = ?, department = ?, priority = ?, status = ?, start_date = ?, due_date = ?, completed_at = ?
            WHERE id = ?
        ");
        $stmt->execute([$assignedTo, $title, $description, $link, $contentType, $department, $priority, $status, $finalStartDate, $dueDate, $completedAt, $taskId]);

        echo json_encode(['success' => true, 'message' => 'Task updated successfully.']);
        break;

    case 'delete_task':
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to delete tasks.']);
            exit;
        }

        $taskId = (int)($data['task_id'] ?? 0);

        if (!$isSuperAdmin) {
            $checkStmt = $pdo->prepare("SELECT assigned_by, department_id FROM tasks WHERE id = ?");
            $checkStmt->execute([$taskId]);
            $currentTask = $checkStmt->fetch();
            if (!$currentTask) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Task not found.']);
                exit;
            }
            $isAssignedByMe = ((int)$currentTask['assigned_by'] === $currentUserId);
            $isMyDeptTask = (!empty($directDeptIds) && in_array((int)$currentTask['department_id'], $directDeptIds, true));
            if (!$isAssignedByMe && !$isMyDeptTask) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access Denied: You can only delete tasks created by your department.']);
                exit;
            }
        }

        $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ?");
        $stmt->execute([$taskId]);

        echo json_encode(['success' => true, 'message' => 'Task deleted successfully.']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
