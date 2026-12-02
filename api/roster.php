<?php
/**
 * Duty Roster API: Monthly Rotational Schedules, Assigned Shift Timings & Weekly Offs
 */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();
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

$currentUserRole = strtolower($currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee'));
$isSuperAdmin = in_array($currentUserRole, ['super_admin', 'admin']);
$isHod = ($currentUserRole === 'hod');
$isHr = in_array($currentUserRole, ['hr']) || (!empty($currentUserObj['can_manage_hr']) && !$isHod);

// Dept permissions
$userDeptId = (int)($currentUserObj['department_id'] ?? 0);
$managedDeptIds = $userDeptId > 0 ? [$userDeptId] : [];
if ($isHod) {
    $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
}

// Ensure temporary shift overrides table exists safely on older databases
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS duty_roster_overrides (
            id INT AUTO_INCREMENT PRIMARY KEY,
            department_id INT NOT NULL,
            employee_id INT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            shift_timing VARCHAR(100) NOT NULL,
            reason VARCHAR(255) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_override_emp_dates (employee_id, start_date, end_date),
            INDEX idx_override_dept_dates (department_id, start_date, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Exception $e) {}

switch ($action) {
    case 'get_roster':
        $month = $_GET['month'] ?? date('Y-m');
        $deptId = (int)($_GET['department_id'] ?? ($userDeptId ?: 2));

        // Dept permission check
        if (!$isSuperAdmin && !$isHr && !in_array($deptId, $managedDeptIds, true) && $deptId !== $userDeptId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized to view roster for this department.']);
            exit;
        }

        $deptStmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
        $deptStmt->execute([$deptId]);
        $department = $deptStmt->fetch();

        // Fetch teams for this department
        $teamsStmt = $pdo->prepare("SELECT * FROM teams WHERE department_id = ? ORDER BY id ASC");
        $teamsStmt->execute([$deptId]);
        $teams = $teamsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch active employees for this department
        $empStmt = $pdo->prepare("
            SELECT e.id, e.name, e.designation, e.role, e.emp_code, e.avatar, e.team_id, t.name as team_name
            FROM employees e
            LEFT JOIN teams t ON e.team_id = t.id
            WHERE e.department_id = ? AND e.is_active = 1
            ORDER BY 
                CASE e.role WHEN 'hod' THEN 1 WHEN 'admin' THEN 2 WHEN 'team_lead' THEN 3 ELSE 4 END,
                t.id ASC, e.name ASC
        ");
        $empStmt->execute([$deptId]);
        $employees = $empStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch existing roster rows for this month & department
        $rosterStmt = $pdo->prepare("
            SELECT * FROM duty_rosters 
            WHERE department_id = ? AND roster_month = ?
        ");
        $rosterStmt->execute([$deptId, $month]);
        $existingRoster = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

        $rosterMap = [];
        foreach ($existingRoster as $r) {
            if (!empty($r['off_dates_json'])) {
                $r['off_dates'] = json_decode($r['off_dates_json'], true) ?: [];
            } else {
                $r['off_dates'] = [];
            }
            $rosterMap[$r['employee_id']] = $r;
        }

        // Check if previous month has records available to copy
        $prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
        $prevCountStmt = $pdo->prepare("SELECT COUNT(*) FROM duty_rosters WHERE department_id = ? AND roster_month = ?");
        $prevCountStmt->execute([$deptId, $prevMonth]);
        $hasPrevMonth = ((int)$prevCountStmt->fetchColumn() > 0);

        // Fetch temporary shift overrides overlapping this month for this department
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $overridesByEmp = [];
        $allOverrides = [];
        try {
            $ovStmt = $pdo->prepare("
                SELECT o.*, e.name as employee_name, e.designation as employee_designation, e.emp_code as employee_code, c.name as created_by_name
                FROM duty_roster_overrides o
                JOIN employees e ON o.employee_id = e.id
                LEFT JOIN employees c ON o.created_by = c.id
                WHERE (o.department_id = ? OR e.department_id = ?)
                  AND o.start_date <= ?
                  AND o.end_date >= ?
                ORDER BY o.start_date ASC, e.name ASC
            ");
            $ovStmt->execute([$deptId, $deptId, $monthEnd, $monthStart]);
            $allOverrides = $ovStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($allOverrides as $ov) {
                $overridesByEmp[(int)$ov['employee_id']][] = $ov;
            }
        } catch (Exception $e) {
            $allOverrides = [];
        }

        // Build composite list
        $items = [];
        foreach ($employees as $emp) {
            $eId = (int)$emp['id'];
            $rost = $rosterMap[$eId] ?? null;

            $items[] = [
                'employee_id' => $eId,
                'name' => $emp['name'],
                'emp_code' => $emp['emp_code'] ?? '',
                'designation' => $rost ? ($rost['designation'] ?: $emp['designation']) : ($emp['designation'] ?: 'Staff'),
                'team_id' => $emp['team_id'],
                'team_name' => $emp['team_name'] ?: 'General',
                'avatar' => $emp['avatar'],
                'shift_timing' => $rost ? $rost['shift_timing'] : (!empty($emp['shift_timing']) ? $emp['shift_timing'] : '10:00 AM TO 6:00 PM'),
                'weekly_off' => $rost ? $rost['weekly_off'] : (!empty($emp['weekly_off']) ? $emp['weekly_off'] : 'Sunday'),
                'off_dates' => $rost ? $rost['off_dates'] : [],
                'notes' => $rost ? ($rost['notes'] ?? '') : '',
                'overrides' => $overridesByEmp[$eId] ?? []
            ];
        }

        $canEdit = $isSuperAdmin || $isHr || (($isHod || !empty($currentUserObj['can_manage_roster'])) && in_array($deptId, $managedDeptIds, true));

        echo json_encode([
            'success' => true,
            'month' => $month,
            'department_id' => $deptId,
            'department_name' => $department['name'] ?? 'Department',
            'teams' => $teams,
            'items' => $items,
            'overrides' => $allOverrides,
            'has_roster' => !empty($existingRoster),
            'has_prev_month' => $hasPrevMonth,
            'prev_month' => $prevMonth,
            'can_edit' => $canEdit
        ]);
        break;

    case 'save_roster':
        $month = $data['month'] ?? date('Y-m');
        $deptId = (int)($data['department_id'] ?? ($userDeptId ?: 2));
        $items = $data['items'] ?? [];

        $canEdit = $isSuperAdmin || $isHr || (($isHod || !empty($currentUserObj['can_manage_roster'])) && in_array($deptId, $managedDeptIds, true));
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized to modify duty roster for this department.']);
            exit;
        }

        if (empty($items)) {
            echo json_encode(['success' => false, 'message' => 'No roster entries provided.']);
            exit;
        }

        $stmtUpsert = $pdo->prepare("
            INSERT INTO duty_rosters 
                (department_id, roster_month, employee_id, designation, shift_timing, weekly_off, off_dates_json, notes, created_by)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                designation = VALUES(designation),
                shift_timing = VALUES(shift_timing),
                weekly_off = VALUES(weekly_off),
                off_dates_json = VALUES(off_dates_json),
                notes = VALUES(notes),
                updated_at = CURRENT_TIMESTAMP
        ");

        $stmtSyncEmp = $pdo->prepare("
            UPDATE employees 
            SET shift_timing = ?, weekly_off = ?, designation = COALESCE(NULLIF(?, ''), designation)
            WHERE id = ?
        ");

        $pdo->beginTransaction();
        try {
            foreach ($items as $item) {
                $eId = (int)($item['employee_id'] ?? 0);
                if ($eId <= 0) continue;

                $desig = trim($item['designation'] ?? '');
                $timing = trim($item['shift_timing'] ?? '10:00 AM TO 6:00 PM');
                $weeklyOff = trim($item['weekly_off'] ?? 'Sunday');
                $offDates = !empty($item['off_dates']) ? json_encode($item['off_dates']) : null;
                $notes = trim($item['notes'] ?? '');

                $stmtUpsert->execute([
                    $deptId,
                    $month,
                    $eId,
                    $desig,
                    $timing,
                    $weeklyOff,
                    $offDates,
                    $notes,
                    $currentUserId
                ]);

                // Two-way sync: Update employee master record so both sides always stay identical
                $stmtSyncEmp->execute([$timing, $weeklyOff, $desig, $eId]);
            }
            $pdo->commit();

            echo json_encode([
                'success' => true,
                'saved_count' => count($items),
                'message' => "Duty Roster for {$month} saved successfully (" . count($items) . " employee schedules updated)."
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error saving roster: ' . $e->getMessage()]);
        }
        break;

    case 'copy_previous':
        $targetMonth = $data['target_month'] ?? date('Y-m');
        $deptId = (int)($data['department_id'] ?? ($userDeptId ?: 2));

        $canEdit = $isSuperAdmin || $isHr || (($isHod || !empty($currentUserObj['can_manage_roster'])) && in_array($deptId, $managedDeptIds, true));
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
            exit;
        }

        $prevMonth = date('Y-m', strtotime($targetMonth . '-01 -1 month'));

        $stmtPrev = $pdo->prepare("SELECT * FROM duty_rosters WHERE department_id = ? AND roster_month = ?");
        $stmtPrev->execute([$deptId, $prevMonth]);
        $prevRows = $stmtPrev->fetchAll(PDO::FETCH_ASSOC);

        if (empty($prevRows)) {
            echo json_encode(['success' => false, 'message' => "No duty roster found for previous month ({$prevMonth}) to copy."]);
            exit;
        }

        $stmtCopy = $pdo->prepare("
            INSERT INTO duty_rosters 
                (department_id, roster_month, employee_id, designation, shift_timing, weekly_off, off_dates_json, notes, created_by)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                designation = VALUES(designation),
                shift_timing = VALUES(shift_timing),
                weekly_off = VALUES(weekly_off),
                off_dates_json = VALUES(off_dates_json),
                notes = VALUES(notes),
                updated_at = CURRENT_TIMESTAMP
        ");

        $pdo->beginTransaction();
        try {
            $copied = 0;
            foreach ($prevRows as $row) {
                $stmtCopy->execute([
                    $deptId,
                    $targetMonth,
                    $row['employee_id'],
                    $row['designation'],
                    $row['shift_timing'],
                    $row['weekly_off'],
                    $row['off_dates_json'],
                    $row['notes'],
                    $currentUserId
                ]);
                $copied++;
            }
            $pdo->commit();

            echo json_encode([
                'success' => true,
                'copied_count' => $copied,
                'from_month' => $prevMonth,
                'message' => "Successfully copied {$copied} employee schedules from {$prevMonth} to {$targetMonth}."
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error copying roster: ' . $e->getMessage()]);
        }
        break;

    case 'save_override':
        $overrideId = (int)($data['override_id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        $deptId = (int)($data['department_id'] ?? 0);
        $startDate = trim($data['start_date'] ?? '');
        $endDate = trim($data['end_date'] ?? $startDate);
        $shiftTiming = trim($data['shift_timing'] ?? '');
        $reason = trim($data['reason'] ?? '');

        if ($empId <= 0 || !$startDate || !$endDate || !$shiftTiming) {
            echo json_encode(['success' => false, 'message' => 'Employee, start date, end date, and shift timing are required.']);
            exit;
        }
        if ($endDate < $startDate) {
            echo json_encode(['success' => false, 'message' => 'End date cannot be earlier than start date.']);
            exit;
        }

        // Resolve employee's department if not provided
        $stmtEmpDept = $pdo->prepare("SELECT department_id, name FROM employees WHERE id = ?");
        $stmtEmpDept->execute([$empId]);
        $empRow = $stmtEmpDept->fetch(PDO::FETCH_ASSOC);
        if (!$empRow) {
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }
        $targetDeptId = $deptId > 0 ? $deptId : (int)$empRow['department_id'];

        $canEdit = $isSuperAdmin || $isHr || (($isHod || !empty($currentUserObj['can_manage_roster'])) && in_array($targetDeptId, $managedDeptIds, true));
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized to add shift overrides for this department.']);
            exit;
        }

        try {
            if ($overrideId > 0) {
                $stmtUp = $pdo->prepare("
                    UPDATE duty_roster_overrides
                    SET employee_id = ?, department_id = ?, start_date = ?, end_date = ?, shift_timing = ?, reason = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmtUp->execute([$empId, $targetDeptId, $startDate, $endDate, $shiftTiming, $reason ?: null, $overrideId]);
            } else {
                $stmtIn = $pdo->prepare("
                    INSERT INTO duty_roster_overrides (department_id, employee_id, start_date, end_date, shift_timing, reason, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIn->execute([$targetDeptId, $empId, $startDate, $endDate, $shiftTiming, $reason ?: null, $currentUserId]);
                $overrideId = (int)$pdo->lastInsertId();
            }

            // Reset cached effective_shift_timing on existing daily_sheets in this range so Attendance re-evaluates late minutes
            try {
                $stmtReset = $pdo->prepare("
                    UPDATE daily_sheets
                    SET effective_shift_timing = NULL
                    WHERE employee_id = ? AND sheet_date BETWEEN ? AND ? AND COALESCE(late_excused, 0) = 0
                ");
                $stmtReset->execute([$empId, $startDate, $endDate]);
            } catch (Exception $e) {}

            $dateLabel = ($startDate === $endDate) ? $startDate : "{$startDate} to {$endDate}";
            echo json_encode([
                'success' => true,
                'override_id' => $overrideId,
                'message' => "Temporary shift ({$shiftTiming}) scheduled for {$empRow['name']} ({$dateLabel})."
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error saving shift override: ' . $e->getMessage()]);
        }
        break;

    case 'delete_override':
        $overrideId = (int)($data['override_id'] ?? 0);
        if ($overrideId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Override ID is required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT * FROM duty_roster_overrides WHERE id = ?");
        $stmtCheck->execute([$overrideId]);
        $ov = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        if (!$ov) {
            echo json_encode(['success' => false, 'message' => 'Shift override not found.']);
            exit;
        }

        $targetDeptId = (int)$ov['department_id'];
        $canEdit = $isSuperAdmin || $isHr || (($isHod || !empty($currentUserObj['can_manage_roster'])) && in_array($targetDeptId, $managedDeptIds, true));
        if (!$canEdit) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized to remove this shift override.']);
            exit;
        }

        try {
            $stmtDel = $pdo->prepare("DELETE FROM duty_roster_overrides WHERE id = ?");
            $stmtDel->execute([$overrideId]);

            // Reset cached effective_shift_timing so Attendance falls back to regular monthly roster
            try {
                $stmtReset = $pdo->prepare("
                    UPDATE daily_sheets
                    SET effective_shift_timing = NULL
                    WHERE employee_id = ? AND sheet_date BETWEEN ? AND ? AND COALESCE(late_excused, 0) = 0
                ");
                $stmtReset->execute([$ov['employee_id'], $ov['start_date'], $ov['end_date']]);
            } catch (Exception $e) {}

            echo json_encode(['success' => true, 'message' => 'Temporary shift override removed.']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error deleting shift override: ' . $e->getMessage()]);
        }
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
