<?php
/**
 * Master Data & Employee Management API (CRUD + Password Updates)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

$data = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

$currentUserId = $_SESSION['user_id'] ?? 0;
$stmtUserCheck = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
$stmtUserCheck->execute([$currentUserId]);
$currentUserObj = $stmtUserCheck->fetch() ?: [];

$currentUserRole = strtolower($currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee'));
$isSuperAdmin = ($currentUserRole === 'super_admin' || $currentUserRole === 'admin');
$isItAdmin = ($currentUserRole === 'it_admin');
$isHod = ($currentUserRole === 'hod');
$isHr = ($currentUserRole === 'hr' || (isset($currentUserObj['department_name']) && strtolower($currentUserObj['department_name']) === 'hr') || (!empty($currentUserObj['can_manage_hr']) && !in_array($currentUserRole, ['hod', 'it_admin'])));
$canManageEmp = $isSuperAdmin || $isHr || !empty($currentUserObj['can_manage_employees']);
$canManageSalary = ($isSuperAdmin || $isHr) && !$isHod && !$isItAdmin;

$userDeptId = (int)($currentUserObj['department_id'] ?? 0);
$managedDeptIds = $userDeptId > 0 ? [$userDeptId] : [];
if ($isHod) {
    $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
}

if (in_array($action, ['list', 'get'])) {
    session_write_close();
}

switch ($action) {
    case 'list':
    case 'get_all':
        $requestedDeptId = isset($_GET['department_id']) ? (int)$_GET['department_id'] : null;
        $statusFilter = $_GET['status'] ?? null;
        $includeInactive = isset($_GET['include_inactive']) && ($_GET['include_inactive'] === '1' || $_GET['include_inactive'] === 'true');
        $includeDeleted = isset($_GET['include_deleted']) && ($_GET['include_deleted'] === '1' || $_GET['include_deleted'] === 'true');

        $whereClauses = [];
        $params = [];

        if ($statusFilter === 'deleted') {
            $whereClauses[] = "e.deleted_at IS NOT NULL";
        } else {
            if (!$includeDeleted && $statusFilter !== 'all_with_deleted') {
                $whereClauses[] = "e.deleted_at IS NULL";
            }
            if (!$includeInactive && $statusFilter !== 'all' && $statusFilter !== 'all_with_deleted') {
                if ($statusFilter === 'inactive') {
                    $whereClauses[] = "e.is_active = 0";
                } else {
                    $whereClauses[] = "e.is_active = 1";
                }
            }
        }

        if ($isHod) {
            // HODs are strictly restricted to their own department (and any child sub-departments they manage)
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);

            if (!empty($managedDeptIds)) {
                $placeholders = implode(',', array_fill(0, count($managedDeptIds), '?'));
                $whereClauses[] = "(e.department_id IN ($placeholders) OR e.id = ?)";
                foreach ($managedDeptIds as $dId) {
                    $params[] = $dId;
                }
                $params[] = $currentUserId;
            } else {
                $whereClauses[] = "e.id = ?";
                $params[] = $currentUserId;
            }
        } else if (!$isSuperAdmin && !$isHr && !$isItAdmin) {
            // Regular employees are restricted to their own department
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            if ($userDeptId > 0) {
                $whereClauses[] = "(e.department_id = ? OR e.id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } else if ($requestedDeptId) {
            $whereClauses[] = "e.department_id = ?";
            $params[] = $requestedDeptId;
        }

        $whereSql = !empty($whereClauses) ? implode(' AND ', $whereClauses) : '1=1';

        $stmt = $pdo->prepare("
            SELECT e.*,
                   CASE 
                       WHEN e.employment_type IS NOT NULL AND e.employment_type != '' THEN e.employment_type
                       WHEN p.employment_type IS NOT NULL AND p.employment_type != '' THEN p.employment_type
                       WHEN e.designation LIKE '%intern%' OR e.designation LIKE '%trainee%' THEN 'internship'
                       ELSE 'full_time'
                   END as employment_type,
                   COALESCE(e.shift_policy, p.shift_policy, 'fixed') as shift_policy,
                   COALESCE(e.late_grace_minutes, 15) as late_grace_minutes,
                   COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                   p.father_husband_name, p.cnic_no, p.bank_name, p.bank_account_no, p.fixed_allowance,
                   p.basic_salary, p.hourly_rate, p.expected_hours, p.joining_date,
                   p.annual_leave_quota, p.casual_leave_quota, p.sick_leave_quota,
                   d.name as department_name, t.name as team_name 
            FROM employees e 
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN departments d ON e.department_id = d.id 
            LEFT JOIN teams t ON e.team_id = t.id 
            WHERE {$whereSql}
            ORDER BY 
                CASE e.role 
                    WHEN 'super_admin' THEN 1 
                    WHEN 'admin' THEN 1 
                    WHEN 'hr' THEN 2 
                    WHEN 'it_admin' THEN 3 
                    WHEN 'hod' THEN 4 
                    WHEN 'deputy_hod' THEN 5 
                    WHEN 'shift_supervisor' THEN 6 
                    WHEN 'team_lead' THEN 7 
                    WHEN 'coordinator' THEN 8 
                    WHEN 'quality_auditor' THEN 9 
                    ELSE 10 
                END, 
                t.id ASC, e.name ASC
        ");
        $stmt->execute($params);
        $employees = $stmt->fetchAll();

        // Strip password hashes & protect confidential salary/bank disbursal data
        $canAccessSalary = $canManageSalary;
        foreach ($employees as &$emp) {
            unset($emp['password_hash']);
            if (!$canAccessSalary) {
                // Strictly protect Salary, Allowances & Bank Disbursal (HR / Main Admin only)
                unset($emp['basic_salary']);
                unset($emp['hourly_rate']);
                unset($emp['fixed_allowance']);
                unset($emp['bank_name']);
                unset($emp['bank_account_no']);
                if ($isItAdmin) {
                    unset($emp['joining_date']);
                }
            }
        }
        unset($emp);

        // Attach shared departments to employees
        if (!empty($employees)) {
            $empIds = array_column($employees, 'id');
            $empPlaceholders = implode(',', array_fill(0, count($empIds), '?'));
            $sharedStmt = $pdo->prepare("
                SELECT ed.employee_id, ed.department_id, d.name as department_name 
                FROM employee_departments ed 
                JOIN departments d ON ed.department_id = d.id 
                WHERE ed.employee_id IN ($empPlaceholders)
            ");
            $sharedStmt->execute($empIds);
            $sharedRows = $sharedStmt->fetchAll();
            $sharedMap = [];
            foreach ($sharedRows as $sr) {
                $sharedMap[$sr['employee_id']][] = [
                    'id' => (int)$sr['department_id'],
                    'name' => $sr['department_name']
                ];
            }
            foreach ($employees as &$emp) {
                $emp['shared_departments'] = $sharedMap[$emp['id']] ?? [];
                $emp['shared_dept_ids'] = array_column($emp['shared_departments'], 'id');
                if ($isHod && !empty($managedDeptIds)) {
                    $isPrimary = in_array((int)$emp['department_id'], $managedDeptIds, true);
                    $emp['is_shared_resource'] = !$isPrimary;
                } else {
                    $emp['is_shared_resource'] = false;
                }
            }
            unset($emp);
        }

        $deptWhere = "WHERE d.is_active = 1";
        $deptParams = [];
        if ($isHod) {
            if (!empty($managedDeptIds)) {
                $deptPlaceholders = implode(',', array_fill(0, count($managedDeptIds), '?'));
                $deptWhere .= " AND d.id IN ($deptPlaceholders)";
                $deptParams = $managedDeptIds;
            } else {
                $deptWhere .= " AND 1=0";
            }
        }

        // Pre-aggregate department & team counts in 3 lightweight GROUP BY queries instead of 5 correlated subqueries
        $subDeptCounts = [];
        foreach ($pdo->query("SELECT parent_id, COUNT(*) AS cnt FROM departments WHERE is_active = 1 AND parent_id IS NOT NULL GROUP BY parent_id")->fetchAll() as $r) {
            $subDeptCounts[(int)$r['parent_id']] = (int)$r['cnt'];
        }
        $deptTeamCounts = [];
        foreach ($pdo->query("SELECT department_id, COUNT(*) AS cnt FROM teams WHERE department_id IS NOT NULL GROUP BY department_id")->fetchAll() as $r) {
            $deptTeamCounts[(int)$r['department_id']] = (int)$r['cnt'];
        }
        $deptMemberCounts = [];
        $deptUnassignedCounts = [];
        $teamMemberCounts = [];
        foreach ($pdo->query("SELECT department_id, team_id, COUNT(*) AS cnt FROM employees WHERE is_active = 1 GROUP BY department_id, team_id")->fetchAll() as $r) {
            $dId = (int)($r['department_id'] ?? 0);
            $tId = (int)($r['team_id'] ?? 0);
            $c = (int)$r['cnt'];
            if ($dId > 0) {
                $deptMemberCounts[$dId] = ($deptMemberCounts[$dId] ?? 0) + $c;
                if ($tId <= 0) {
                    $deptUnassignedCounts[$dId] = ($deptUnassignedCounts[$dId] ?? 0) + $c;
                }
            }
            if ($tId > 0) {
                $teamMemberCounts[$tId] = ($teamMemberCounts[$tId] ?? 0) + $c;
            }
        }

        $stmtDept = $pdo->prepare("
            SELECT d.*, 
                   p.name as parent_name,
                   h.name as hod_name, h.email as hod_email, h.avatar as hod_avatar
            FROM departments d
            LEFT JOIN departments p ON d.parent_id = p.id
            LEFT JOIN employees h ON d.hod_id = h.id
            {$deptWhere}
            ORDER BY COALESCE(d.parent_id, d.id) ASC, d.parent_id ASC, d.name ASC
        ");
        $stmtDept->execute($deptParams);
        $departments = $stmtDept->fetchAll();
        foreach ($departments as &$dept) {
            $dId = (int)$dept['id'];
            $dept['sub_dept_count'] = $subDeptCounts[$dId] ?? 0;
            $dept['team_count'] = $deptTeamCounts[$dId] ?? 0;
            $dept['member_count'] = $deptMemberCounts[$dId] ?? 0;
            $dept['unassigned_count'] = $deptUnassignedCounts[$dId] ?? 0;
        }
        unset($dept);

        $teamsWhere = "";
        $teamsParams = [];
        if ($isHod) {
            if (!empty($managedDeptIds)) {
                $teamPlaceholders = implode(',', array_fill(0, count($managedDeptIds), '?'));
                $teamsWhere = "WHERE t.department_id IN ($teamPlaceholders)";
                $teamsParams = $managedDeptIds;
            } else {
                $teamsWhere = "WHERE 1=0";
            }
        }

        $stmtTeams = $pdo->prepare("
            SELECT t.*,
                   d.name as department_name
            FROM teams t
            LEFT JOIN departments d ON t.department_id = d.id
            {$teamsWhere}
            ORDER BY t.department_id ASC, t.name ASC
        ");
        $stmtTeams->execute($teamsParams);
        $teams = $stmtTeams->fetchAll();
        foreach ($teams as &$tm) {
            $tm['member_count'] = $teamMemberCounts[(int)$tm['id']] ?? 0;
        }
        unset($tm);

        $contentTypes = $pdo->query("SELECT * FROM content_types ORDER BY id ASC")->fetchAll();

        echo json_encode([
            'success' => true,
            'employees' => $employees,
            'departments' => $departments,
            'teams' => $teams,
            'content_types' => $contentTypes
        ]);
        break;

    case 'update_permissions':
        $targetId = (int)($data['id'] ?? 0);
        $role = trim($data['role'] ?? 'employee');

        // Check authorization: Super Admin OR HOD managing this employee's department
        $isHodForTarget = false;
        if ($isHod && $targetId > 0) {
            $stmtTargetDept = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtTargetDept->execute([$targetId]);
            $tDeptId = (int)$stmtTargetDept->fetchColumn();
            $isHodForTarget = in_array($tDeptId, $managedDeptIds, true);
        }

        if (!$isSuperAdmin && !$isHodForTarget) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized: Only Super Admin or Department HOD can modify organizational roles and permissions.']);
            exit;
        }

        // HODs cannot promote anyone to super_admin, hr, or it_admin
        if (!$isSuperAdmin && in_array($role, ['super_admin', 'admin', 'hr', 'it_admin'], true)) {
            $role = 'employee';
        }

        $canAssignTasks = !empty($data['can_assign_tasks']) ? 1 : 0;
        $canEditTasks = !empty($data['can_edit_tasks']) ? 1 : 0;
        $canUnlockSheets = !empty($data['can_unlock_sheets']) ? 1 : 0;
        $canInspectSheets = !empty($data['can_inspect_sheets']) ? 1 : 0;
        $canLogMistakes = !empty($data['can_log_mistakes']) ? 1 : 0;
        $canPrintUnverifiedSheets = !empty($data['can_print_unverified_sheets']) ? 1 : 0;
        $canViewReports = !empty($data['can_view_reports']) ? 1 : 0;
        $canViewAttendance = !empty($data['can_view_attendance']) ? 1 : 0;
        $canManageEmployees = !empty($data['can_manage_employees']) ? 1 : 0;
        $canDispatchProgramming = !empty($data['can_dispatch_programming']) ? 1 : 0;
        $canDispatchNewsroom = !empty($data['can_dispatch_newsroom']) ? 1 : 0;
        $canManageDocumentaries = !empty($data['can_manage_documentaries']) ? 1 : 0;
        $canAccessFreshPrograms = !empty($data['can_access_fresh_programs']) ? 1 : 0;

        if (!$targetId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Prevent accidental self-demotion lockout of Super Admin
        if ($targetId === $currentUserId && $role !== 'super_admin' && $role !== 'admin') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot remove Super Admin permissions from your own account.']);
            exit;
        }

        // If target is made Super Admin or HR, enable all capabilities
        if ($role === 'super_admin' || $role === 'admin' || $role === 'hr') {
            $canAssignTasks = 1;
            $canEditTasks = 1;
            $canUnlockSheets = 1;
            $canInspectSheets = 1;
            $canLogMistakes = 1;
            $canPrintUnverifiedSheets = 1;
            $canViewReports = 1;
            $canViewAttendance = 1;
            $canManageEmployees = 1;
            $canDispatchProgramming = 1;
            $canDispatchNewsroom = 1;
            $canManageDocumentaries = 1;
            $canAccessFreshPrograms = 1;
        }

        $stmt = $pdo->prepare("
            UPDATE employees 
            SET role = ?, can_assign_tasks = ?, can_edit_tasks = ?, can_unlock_sheets = ?, 
                can_inspect_sheets = ?, can_log_mistakes = ?, can_print_unverified_sheets = ?, can_view_reports = ?, can_view_attendance = ?, 
                can_manage_employees = ?, can_dispatch_programming = ?, can_dispatch_newsroom = ?, can_manage_documentaries = ?, can_access_fresh_programs = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $role, $canAssignTasks, $canEditTasks, $canUnlockSheets,
            $canInspectSheets, $canLogMistakes, $canPrintUnverifiedSheets, $canViewReports, $canViewAttendance,
            $canManageEmployees, $canDispatchProgramming, $canDispatchNewsroom, $canManageDocumentaries, $canAccessFreshPrograms,
            $targetId
        ]);

        // If updating self, refresh session role
        if ($targetId === $currentUserId) {
            $_SESSION['role'] = $role;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Role & permissions updated successfully!'
        ]);
        break;

    case 'create_employee':
        if (!$canManageEmp && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required.']);
            exit;
        }

        $name = trim($data['name'] ?? '');
        $canLogin = !empty($data['can_login']) ? 1 : 0;
        $email = !empty(trim($data['email'] ?? '')) ? trim($data['email']) : null;
        $password = trim($data['password'] ?? 'DiscoverPakistan123');
        $role = $canLogin ? ($data['role'] ?? 'employee') : 'employee';
        $designation = trim($data['designation'] ?? '');
        $deptId = (!empty($data['department_id']) && (int)$data['department_id'] > 0) ? (int)$data['department_id'] : null;
        $teamId = (!empty($data['team_id']) && (int)$data['team_id'] > 0) ? (int)$data['team_id'] : null;
        $avatar = trim($data['avatar'] ?? '');

        if ($isHod) {
            // HOD can add staff to their own department, but role is strictly employee (Staff Member)
            $role = 'employee';
            if (empty($deptId) || !in_array($deptId, $managedDeptIds, true)) {
                $deptId = !empty($managedDeptIds) ? $managedDeptIds[0] : $userDeptId;
            }
        }

        // Only Main Admin / HR can assign privileged roles or set Salary, Allowances & Bank Disbursal
        if (!$isSuperAdmin && !$isHr && in_array($role, ['super_admin', 'admin', 'hr'], true)) {
            $role = 'employee';
        }
        if (!$canManageSalary) {
            $data['bank_name'] = 'UBL';
            $data['bank_account_no'] = '';
            $data['fixed_allowance'] = 0.0;
            $data['basic_salary'] = 0.0;
        }

        $empCode = trim($data['emp_code'] ?? '');
        $phone = trim($data['phone'] ?? ($data['whatsapp_number'] ?? ''));
        $fatherHusbandName = trim($data['father_husband_name'] ?? '');
        $cnicNo = trim($data['cnic_no'] ?? '');
        $bankName = trim($data['bank_name'] ?? 'UBL');
        $bankAccountNo = trim($data['bank_account_no'] ?? '');
        $fixedAllowance = isset($data['fixed_allowance']) ? (float)$data['fixed_allowance'] : 0.0;

        $expectedHours = isset($data['expected_hours']) ? (float)$data['expected_hours'] : 8.0;
        $shiftPolicy = trim($data['shift_policy'] ?? ($expectedHours == 0.0 ? 'open_flexible' : 'standard_' . intval($expectedHours) . 'h'));
        $basicSalary = isset($data['basic_salary']) ? (float)$data['basic_salary'] : 0.0;
        $joiningDate = !empty($data['joining_date']) ? $data['joining_date'] : date('Y-m-d');
        $annualQuota = isset($data['annual_leave_quota']) ? (int)$data['annual_leave_quota'] : 14;
        $annualQuota = isset($data['annual_leave_quota']) ? (int)$data['annual_leave_quota'] : 14;
        $casualQuota = isset($data['casual_leave_quota']) ? (int)$data['casual_leave_quota'] : 10;
        $sickQuota = isset($data['sick_leave_quota']) ? (int)$data['sick_leave_quota'] : 8;

        $employmentType = trim($data['employment_type'] ?? '');
        if (empty($employmentType)) {
            if (stripos($designation, 'intern') !== false || stripos($designation, 'trainee') !== false) {
                $employmentType = 'internship';
            } else {
                $employmentType = 'full_time';
            }
        }
        if ($employmentType === 'internship') {
            if (!isset($data['annual_leave_quota'])) $annualQuota = 0;
            if (!isset($data['casual_leave_quota'])) $casualQuota = 0;
            if (!isset($data['sick_leave_quota'])) $sickQuota = 0;
        }

        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee name is required.']);
            exit;
        }

        if ($canLogin && empty($email)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Official email address is required when portal login access is enabled.']);
            exit;
        }

        // Handle Base64 avatar upload (strict 500 KB max)
        if (!empty($avatar) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $avatar, $type)) {
            $dataImg = substr($avatar, strpos($avatar, ',') + 1);
            $dataImg = base64_decode($dataImg);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                $filename = 'avatar_' . uniqid() . '.' . $ext;
                file_put_contents($uploadDir . $filename, $dataImg);
                $avatar = 'uploads/avatars/' . $filename;
            }
        }

        // Check if email already exists
        if (!empty($email)) {
            $check = $pdo->prepare("SELECT id FROM employees WHERE LOWER(email) = LOWER(?)");
            $check->execute([$email]);
            if ($check->fetch()) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'An employee with this email address already exists.']);
                exit;
            }
        }

        $shiftTiming = trim($data['shift_timing'] ?? '10:00 AM TO 6:00 PM');
        $weeklyOff = trim($data['weekly_off'] ?? 'Sunday');
        $shiftPolicy = trim($data['shift_policy'] ?? 'fixed');
        $lateGraceMinutes = isset($data['late_grace_minutes']) ? max(0, (int)$data['late_grace_minutes']) : 15;
        $nonSheetRoles = ['super_admin', 'admin', 'hr', 'it_admin', 'hod'];
        if (!$canLogin) {
            $requiresWorksheet = 0;
        } elseif (isset($data['requires_worksheet'])) {
            $requiresWorksheet = !empty($data['requires_worksheet']) ? 1 : 0;
        } else {
            $requiresWorksheet = in_array(strtolower($role), $nonSheetRoles, true) ? 0 : 1;
        }

        $passwordHash = $canLogin ? password_hash($password, PASSWORD_DEFAULT) : null;
        $stmt = $pdo->prepare("INSERT INTO employees (name, email, password_hash, role, designation, department_id, team_id, avatar, can_login, requires_worksheet, is_active, phone, whatsapp_number, emp_code, shift_timing, weekly_off, shift_policy, late_grace_minutes, employment_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $email, $passwordHash, $role, $designation, $deptId, $teamId, $avatar, $canLogin, $requiresWorksheet, $phone, $phone, $empCode, $shiftTiming, $weeklyOff, $shiftPolicy, $lateGraceMinutes, $employmentType]);
        $newEmpId = $pdo->lastInsertId();

        // Default employee code if empty
        if (empty($empCode)) {
            $empCode = 'DP-' . str_pad($newEmpId, 3, '0', STR_PAD_LEFT);
            $pdo->prepare("UPDATE employees SET emp_code = ? WHERE id = ?")->execute([$empCode, $newEmpId]);
        }

        // Link shared departments
        if (!empty($data['shared_department_ids']) && is_array($data['shared_department_ids'])) {
            $stmtInsShared = $pdo->prepare("INSERT IGNORE INTO employee_departments (employee_id, department_id, can_receive_tasks) VALUES (?, ?, 1)");
            foreach ($data['shared_department_ids'] as $sDeptId) {
                $sDeptId = (int)$sDeptId;
                if ($sDeptId > 0 && $sDeptId !== $deptId) {
                    $stmtInsShared->execute([$newEmpId, $sDeptId]);
                }
            }
        }

        // Create initial HR profile
        $stmtProf = $pdo->prepare("
            INSERT INTO hr_employee_profiles (employee_id, emp_code, phone, whatsapp_number, father_husband_name, cnic_no, bank_name, bank_account_no, fixed_allowance, basic_salary, expected_hours, shift_policy, joining_date, annual_leave_quota, casual_leave_quota, sick_leave_quota, employment_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtProf->execute([$newEmpId, $empCode, $phone, $phone, $fatherHusbandName, $cnicNo, $bankName, $bankAccountNo, $fixedAllowance, $basicSalary, $expectedHours, $shiftPolicy, $joiningDate, $annualQuota, $casualQuota, $sickQuota, $employmentType]);

        // Auto-sync into active monthly duty roster
        if ($deptId) {
            $currMonth = date('Y-m');
            $syncRoster = $pdo->prepare("
                INSERT INTO duty_rosters (department_id, roster_month, employee_id, designation, shift_timing, weekly_off, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    department_id = VALUES(department_id),
                    designation = VALUES(designation),
                    shift_timing = VALUES(shift_timing),
                    weekly_off = VALUES(weekly_off)
            ");
            $syncRoster->execute([$deptId, $currMonth, $newEmpId, $designation, $shiftTiming, $weeklyOff, $currentUserId]);
        }

        $loginMsg = $canLogin ? "with portal login enabled" : "as profile/roster only (no login)";
        echo json_encode(['success' => true, 'message' => "Employee {$name} ({$empCode}) added successfully {$loginMsg}!", 'id' => $newEmpId]);
        break;

    case 'update_profile':
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'You must be logged in to update your profile.']);
            exit;
        }

        $name = trim($data['name'] ?? '');
        $email = trim($data['email'] ?? '');
        $designation = trim($data['designation'] ?? '');
        $avatar = trim($data['avatar'] ?? '');
        $avatarAction = $data['avatar_action'] ?? 'keep'; // 'keep', 'update', 'remove'
        $password = trim($data['password'] ?? '');

        if (empty($name) || empty($email)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Full name and email address are required.']);
            exit;
        }

        // Validate email uniqueness against other accounts
        $check = $pdo->prepare("SELECT id FROM employees WHERE LOWER(email) = LOWER(?) AND id != ?");
        $check->execute([$email, $userId]);
        if ($check->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'This email address is already in use by another employee account.']);
            exit;
        }

        // Fetch current user details
        $stmtCurr = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
        $stmtCurr->execute([$userId]);
        $currentUserData = $stmtCurr->fetch();

        if (!$currentUserData) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee account not found.']);
            exit;
        }

        $finalAvatar = $currentUserData['avatar'];

        if ($avatarAction === 'remove') {
            $finalAvatar = null;
        } elseif (!empty($avatar) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $avatar, $type)) {
            $dataImg = substr($avatar, strpos($avatar, ',') + 1);
            $dataImg = base64_decode($dataImg);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                $filename = 'avatar_' . $userId . '_' . uniqid() . '.' . $ext;
                file_put_contents($uploadDir . $filename, $dataImg);
                $finalAvatar = 'uploads/avatars/' . $filename;
            }
        }

        // Build update query
        if (!empty($password)) {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                UPDATE employees 
                SET name = ?, email = ?, designation = ?, avatar = ?, password_hash = ?
                WHERE id = ?
            ");
            $stmt->execute([$name, $email, $designation, $finalAvatar, $passwordHash, $userId]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE employees 
                SET name = ?, email = ?, designation = ?, avatar = ?
                WHERE id = ?
            ");
            $stmt->execute([$name, $email, $designation, $finalAvatar, $userId]);
        }

        // Update session variables
        $_SESSION['user_name'] = $name;
        $_SESSION['email'] = $email;

        // Return updated user object
        $stmtUpdated = $pdo->prepare("
            SELECT e.id, e.name, e.email, e.role, e.designation, e.department_id, e.team_id, e.avatar, e.is_active,
                   d.name as department_name, t.name as team_name 
            FROM employees e 
            LEFT JOIN departments d ON e.department_id = d.id 
            LEFT JOIN teams t ON e.team_id = t.id 
            WHERE e.id = ?
        ");
        $stmtUpdated->execute([$userId]);
        $updatedUser = $stmtUpdated->fetch();

        echo json_encode([
            'success' => true,
            'message' => 'Your profile has been updated successfully!',
            'user' => $updatedUser
        ]);
        break;

    case 'update_employee':
        if (!$canManageEmp && !$isHod && !$isItAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required.']);
            exit;
        }

        // Lightweight IT Support branch ONLY when IT Admin does NOT have 'Manage Employees & Directory' checked.
        // When 'Manage Employees & Directory' IS enabled, IT Admin uses the full update flow below with Salary/Bank strictly protected.
        if ($isItAdmin && !$canManageEmp) {
            $id = (int)($data['id'] ?? 0);
            if (!$id) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
                exit;
            }

            $stmtTarget = $pdo->prepare("SELECT id, name, role, deleted_at FROM employees WHERE id = ?");
            $stmtTarget->execute([$id]);
            $targetEmp = $stmtTarget->fetch(PDO::FETCH_ASSOC);
            if (!$targetEmp) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Employee not found.']);
                exit;
            }
            if (!empty($targetEmp['deleted_at'])) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'IT Support cannot edit archived/deleted staff records.']);
                exit;
            }

            $targetRole = strtolower($targetEmp['role'] ?? 'employee');
            if ($id !== (int)$currentUserId && in_array($targetRole, ['super_admin', 'admin', 'hr'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: IT Support cannot modify Super Admin or HR accounts.']);
                exit;
            }

            $canLogin = !empty($data['can_login']) ? 1 : 0;
            $email = !empty(trim($data['email'] ?? '')) ? trim($data['email']) : null;
            $empCode = trim($data['emp_code'] ?? '');
            $phone = trim($data['phone'] ?? ($data['whatsapp_number'] ?? ''));

            if ($canLogin && empty($email)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Official email address is required when portal login access is enabled.']);
                exit;
            }

            if (!empty($email)) {
                $check = $pdo->prepare("SELECT id FROM employees WHERE LOWER(email) = LOWER(?) AND id != ?");
                $check->execute([$email, $id]);
                if ($check->fetch()) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'This email is already in use by another employee.']);
                    exit;
                }
            }

            $stmtIt = $pdo->prepare("UPDATE employees SET email = ?, can_login = ?, emp_code = ?, phone = ?, whatsapp_number = ? WHERE id = ?");
            $stmtIt->execute([$email, $canLogin, $empCode, $phone, $phone, $id]);

            if (!empty($data['password'])) {
                $newPwdHash = password_hash(trim($data['password']), PASSWORD_DEFAULT);
                $stmtPwd = $pdo->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
                $stmtPwd->execute([$newPwdHash, $id]);
            }

            // Safely sync ONLY emp_code & phone/whatsapp in hr_employee_profiles without touching salary/bank/CNIC
            $stmtProfIt = $pdo->prepare("
                INSERT INTO hr_employee_profiles (employee_id, emp_code, phone, whatsapp_number)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    emp_code = VALUES(emp_code),
                    phone = VALUES(phone),
                    whatsapp_number = VALUES(whatsapp_number)
            ");
            $stmtProfIt->execute([$id, $empCode, $phone, $phone]);

            if ((int)($_SESSION['user_id'] ?? 0) === $id) {
                $_SESSION['email'] = $email;
            }

            echo json_encode(['success' => true, 'message' => "IT account & device ID settings updated for {$targetEmp['name']}!"]);
            break;
        }

        $id = (int)($data['id'] ?? 0);
        $name = trim($data['name'] ?? '');
        $canLogin = !empty($data['can_login']) ? 1 : 0;
        $email = !empty(trim($data['email'] ?? '')) ? trim($data['email']) : null;
        $role = $canLogin ? ($data['role'] ?? 'employee') : 'employee';
        $designation = trim($data['designation'] ?? '');
        $deptId = (!empty($data['department_id']) && (int)$data['department_id'] > 0) ? (int)$data['department_id'] : null;
        $teamId = (!empty($data['team_id']) && (int)$data['team_id'] > 0) ? (int)$data['team_id'] : null;
        $avatar = trim($data['avatar'] ?? '');

        if ($isHod) {
            // HOD can only edit employees within their managed departments
            $stmtTarget = $pdo->prepare("SELECT department_id, role FROM employees WHERE id = ?");
            $stmtTarget->execute([$id]);
            $targetEmp = $stmtTarget->fetch(PDO::FETCH_ASSOC);

            if (!$targetEmp || !in_array((int)$targetEmp['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only edit employees in your managed departments.']);
                exit;
            }

            // HOD cannot reassign or change organizational role! Strictly preserve existing role
            $role = $targetEmp['role'] ?: 'employee';

            // HOD can assign employee between their managed departments (e.g. parent and sub-department)
            if (empty($deptId) || !in_array((int)$deptId, $managedDeptIds, true)) {
                $deptId = (int)$targetEmp['department_id'];
            } else {
                $deptId = (int)$deptId;
            }

            // HOD cannot view or edit salary, allowances, or bank details! Preserve existing values from database
            $stmtCurrProf = $pdo->prepare("SELECT basic_salary, fixed_allowance, bank_name, bank_account_no, joining_date FROM hr_employee_profiles WHERE employee_id = ?");
            $stmtCurrProf->execute([$id]);
            $currProf = $stmtCurrProf->fetch(PDO::FETCH_ASSOC);
            if ($currProf) {
                $data['basic_salary'] = isset($currProf['basic_salary']) ? (float)$currProf['basic_salary'] : 0.0;
                $data['fixed_allowance'] = isset($currProf['fixed_allowance']) ? (float)$currProf['fixed_allowance'] : 0.0;
                $data['bank_name'] = $currProf['bank_name'] ?: 'UBL';
                $data['bank_account_no'] = $currProf['bank_account_no'] ?: '';
            }
        } elseif (!$canManageSalary) {
            // IT Admin (with Manage Employees & Directory) or other non-HR/non-Main-Admin managers:
            // Cannot modify Super Admin accounts, cannot assign Super Admin/HR roles, and CANNOT view/overwrite Salary, Allowances & Bank Disbursal!
            $stmtTarget = $pdo->prepare("SELECT role FROM employees WHERE id = ?");
            $stmtTarget->execute([$id]);
            $targetEmp = $stmtTarget->fetch(PDO::FETCH_ASSOC);
            $targetRole = strtolower($targetEmp['role'] ?? 'employee');
            if ($id !== (int)$currentUserId && in_array($targetRole, ['super_admin', 'admin'], true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: Only Super Admin can modify Main Admin accounts.']);
                exit;
            }
            if (in_array($targetRole, ['super_admin', 'admin', 'hr'], true)) {
                $role = $targetRole;
            } elseif (in_array(strtolower($role), ['super_admin', 'admin', 'hr'], true)) {
                $role = $targetRole ?: 'employee';
            }

            $stmtCurrProf = $pdo->prepare("SELECT basic_salary, fixed_allowance, bank_name, bank_account_no, joining_date FROM hr_employee_profiles WHERE employee_id = ?");
            $stmtCurrProf->execute([$id]);
            $currProf = $stmtCurrProf->fetch(PDO::FETCH_ASSOC);
            if ($currProf) {
                $data['basic_salary'] = isset($currProf['basic_salary']) ? (float)$currProf['basic_salary'] : 0.0;
                $data['fixed_allowance'] = isset($currProf['fixed_allowance']) ? (float)$currProf['fixed_allowance'] : 0.0;
                $data['bank_name'] = $currProf['bank_name'] ?: 'UBL';
                $data['bank_account_no'] = $currProf['bank_account_no'] ?: '';
                if (!empty($currProf['joining_date'])) {
                    $data['joining_date'] = $currProf['joining_date'];
                }
            } else {
                $data['basic_salary'] = 0.0;
                $data['fixed_allowance'] = 0.0;
                $data['bank_name'] = 'UBL';
                $data['bank_account_no'] = '';
            }
        }

        $empCode = trim($data['emp_code'] ?? '');
        $phone = trim($data['phone'] ?? ($data['whatsapp_number'] ?? ''));
        $fatherHusbandName = trim($data['father_husband_name'] ?? '');
        $cnicNo = trim($data['cnic_no'] ?? '');
        $bankName = trim($data['bank_name'] ?? 'UBL');
        $bankAccountNo = trim($data['bank_account_no'] ?? '');
        $fixedAllowance = isset($data['fixed_allowance']) ? (float)$data['fixed_allowance'] : 0.0;

        $expectedHours = isset($data['expected_hours']) ? (float)$data['expected_hours'] : 8.0;
        $shiftPolicy = trim($data['shift_policy'] ?? ($expectedHours == 0.0 ? 'open_flexible' : 'standard_' . intval($expectedHours) . 'h'));
        $basicSalary = isset($data['basic_salary']) ? (float)$data['basic_salary'] : 0.0;
        $joiningDate = !empty($data['joining_date']) ? $data['joining_date'] : null;
        $annualQuota = isset($data['annual_leave_quota']) ? (int)$data['annual_leave_quota'] : 14;
        $annualQuota = isset($data['annual_leave_quota']) ? (int)$data['annual_leave_quota'] : 14;
        $casualQuota = isset($data['casual_leave_quota']) ? (int)$data['casual_leave_quota'] : 10;
        $sickQuota = isset($data['sick_leave_quota']) ? (int)$data['sick_leave_quota'] : 8;

        $employmentType = trim($data['employment_type'] ?? '');
        if (empty($employmentType)) {
            if (stripos($designation, 'intern') !== false || stripos($designation, 'trainee') !== false) {
                $employmentType = 'internship';
            } else {
                $employmentType = 'full_time';
            }
        }
        if ($employmentType === 'internship') {
            if (!isset($data['annual_leave_quota'])) $annualQuota = 0;
            if (!isset($data['casual_leave_quota'])) $casualQuota = 0;
            if (!isset($data['sick_leave_quota'])) $sickQuota = 0;
        }

        if (!$id || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID and name are required.']);
            exit;
        }

        if ($canLogin && empty($email)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Official email address is required when portal login access is enabled.']);
            exit;
        }

        // Handle Base64 avatar upload (strict 500 KB max)
        if (!empty($avatar) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $avatar, $type)) {
            $dataImg = substr($avatar, strpos($avatar, ',') + 1);
            $dataImg = base64_decode($dataImg);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                $filename = 'avatar_' . uniqid() . '.' . $ext;
                file_put_contents($uploadDir . $filename, $dataImg);
                $avatar = 'uploads/avatars/' . $filename;
            }
        }

        // Check email uniqueness for other users
        if (!empty($email)) {
            $check = $pdo->prepare("SELECT id FROM employees WHERE LOWER(email) = LOWER(?) AND id != ?");
            $check->execute([$email, $id]);
            if ($check->fetch()) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This email is already in use by another employee.']);
                exit;
            }
        }

        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;
        if (($_SESSION['user_id'] ?? 0) === $id && $isActive === 0) {
            $isActive = 1;
        }

        $shiftTiming = trim($data['shift_timing'] ?? '');
        $weeklyOff = trim($data['weekly_off'] ?? '');
        $shiftPolicy = trim($data['shift_policy'] ?? 'fixed');
        $lateGraceMinutes = isset($data['late_grace_minutes']) ? max(0, (int)$data['late_grace_minutes']) : 15;
        $nonSheetRolesUpd = ['super_admin', 'admin', 'hr', 'it_admin', 'hod'];
        if (!$canLogin) {
            $requiresWorksheet = 0;
        } elseif (isset($data['requires_worksheet'])) {
            $requiresWorksheet = !empty($data['requires_worksheet']) ? 1 : 0;
        } else {
            $requiresWorksheet = in_array(strtolower($role), $nonSheetRolesUpd, true) ? 0 : 1;
        }

        if ($avatar === '__REMOVE__') {
            $stmt = $pdo->prepare("UPDATE employees SET name = ?, email = ?, role = ?, designation = ?, department_id = ?, team_id = ?, avatar = NULL, can_login = ?, requires_worksheet = ?, is_active = ?, phone = ?, whatsapp_number = ?, emp_code = ?, shift_timing = COALESCE(NULLIF(?, ''), shift_timing), weekly_off = COALESCE(NULLIF(?, ''), weekly_off), shift_policy = ?, late_grace_minutes = ?, employment_type = ? WHERE id = ?");
            $stmt->execute([$name, $email, $role, $designation, $deptId, $teamId, $canLogin, $requiresWorksheet, $isActive, $phone, $phone, $empCode, $shiftTiming, $weeklyOff, $shiftPolicy, $lateGraceMinutes, $employmentType, $id]);
        } elseif (!empty($avatar)) {
            $stmt = $pdo->prepare("UPDATE employees SET name = ?, email = ?, role = ?, designation = ?, department_id = ?, team_id = ?, avatar = ?, can_login = ?, requires_worksheet = ?, is_active = ?, phone = ?, whatsapp_number = ?, emp_code = ?, shift_timing = COALESCE(NULLIF(?, ''), shift_timing), weekly_off = COALESCE(NULLIF(?, ''), weekly_off), shift_policy = ?, late_grace_minutes = ?, employment_type = ? WHERE id = ?");
            $stmt->execute([$name, $email, $role, $designation, $deptId, $teamId, $avatar, $canLogin, $requiresWorksheet, $isActive, $phone, $phone, $empCode, $shiftTiming, $weeklyOff, $shiftPolicy, $lateGraceMinutes, $employmentType, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE employees SET name = ?, email = ?, role = ?, designation = ?, department_id = ?, team_id = ?, can_login = ?, requires_worksheet = ?, is_active = ?, phone = ?, whatsapp_number = ?, emp_code = ?, shift_timing = COALESCE(NULLIF(?, ''), shift_timing), weekly_off = COALESCE(NULLIF(?, ''), weekly_off), shift_policy = ?, late_grace_minutes = ?, employment_type = ? WHERE id = ?");
            $stmt->execute([$name, $email, $role, $designation, $deptId, $teamId, $canLogin, $requiresWorksheet, $isActive, $phone, $phone, $empCode, $shiftTiming, $weeklyOff, $shiftPolicy, $lateGraceMinutes, $employmentType, $id]);
        }

        // Update password if specified
        if (!empty($data['password'])) {
            $newPwdHash = password_hash(trim($data['password']), PASSWORD_DEFAULT);
            $stmtPwd = $pdo->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
            $stmtPwd->execute([$newPwdHash, $id]);
        }

        // Auto-sync into active monthly duty roster
        if ($deptId && (!empty($shiftTiming) || !empty($weeklyOff) || !empty($designation))) {
            $currMonth = date('Y-m');
            $syncRoster = $pdo->prepare("
                INSERT INTO duty_rosters (department_id, roster_month, employee_id, designation, shift_timing, weekly_off, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    department_id = VALUES(department_id),
                    designation = VALUES(designation),
                    shift_timing = VALUES(shift_timing),
                    weekly_off = VALUES(weekly_off)
            ");
            $syncRoster->execute([$deptId, $currMonth, $id, $designation, $shiftTiming ?: '10:00 AM TO 6:00 PM', $weeklyOff ?: 'Sunday', $currentUserId]);
        }

        // Update / Insert into hr_employee_profiles
        $stmtProf = $pdo->prepare("
            INSERT INTO hr_employee_profiles (employee_id, emp_code, phone, whatsapp_number, father_husband_name, cnic_no, bank_name, bank_account_no, fixed_allowance, basic_salary, expected_hours, shift_policy, joining_date, annual_leave_quota, casual_leave_quota, sick_leave_quota, employment_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                emp_code = VALUES(emp_code),
                phone = VALUES(phone),
                whatsapp_number = VALUES(whatsapp_number),
                father_husband_name = VALUES(father_husband_name),
                cnic_no = VALUES(cnic_no),
                bank_name = VALUES(bank_name),
                bank_account_no = VALUES(bank_account_no),
                fixed_allowance = VALUES(fixed_allowance),
                basic_salary = VALUES(basic_salary),
                expected_hours = VALUES(expected_hours),
                shift_policy = VALUES(shift_policy),
                joining_date = COALESCE(VALUES(joining_date), joining_date),
                annual_leave_quota = VALUES(annual_leave_quota),
                casual_leave_quota = VALUES(casual_leave_quota),
                sick_leave_quota = VALUES(sick_leave_quota),
                employment_type = VALUES(employment_type)
        ");
        $stmtProf->execute([$id, $empCode, $phone, $phone, $fatherHusbandName, $cnicNo, $bankName, $bankAccountNo, $fixedAllowance, $basicSalary, $expectedHours, $shiftPolicy, $joiningDate, $annualQuota, $casualQuota, $sickQuota, $employmentType]);

        // Sync shared departments for cross-department task assignments
        if (isset($data['shared_department_ids']) && is_array($data['shared_department_ids'])) {
            $pdo->prepare("DELETE FROM employee_departments WHERE employee_id = ?")->execute([$id]);
            $stmtInsShared = $pdo->prepare("INSERT IGNORE INTO employee_departments (employee_id, department_id, can_receive_tasks) VALUES (?, ?, 1)");
            foreach ($data['shared_department_ids'] as $sDeptId) {
                $sDeptId = (int)$sDeptId;
                if ($sDeptId > 0 && $sDeptId !== $deptId) {
                    $stmtInsShared->execute([$id, $sDeptId]);
                }
            }
        }

        // If updated user is current session user, update session name/role
        if (($_SESSION['user_id'] ?? 0) === $id) {
            $_SESSION['user_name'] = $name;
            $_SESSION['role'] = $role;
            $_SESSION['email'] = $email;
        }

        echo json_encode(['success' => true, 'message' => "Employee {$name} details & shift settings updated successfully!"]);
        break;

    case 'create_department':
        if (!$isSuperAdmin && !$isHr && !($isItAdmin && $canManageEmp)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required to create departments. HODs can only create teams.']);
            exit;
        }

        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $hodId = (!empty($data['hod_id']) && (int)$data['hod_id'] > 0) ? (int)$data['hod_id'] : null;
        $parentId = (!empty($data['parent_id']) && (int)$data['parent_id'] > 0) ? (int)$data['parent_id'] : null;

        if (empty($name)) {
            echo json_encode(['success' => false, 'message' => 'Department name is required.']);
            exit;
        }

        try {
            // Check if department name already exists (either active or inactive)
            $stmtCheck = $pdo->prepare("SELECT id, is_active FROM departments WHERE LOWER(name) = LOWER(?)");
            $stmtCheck->execute([$name]);
            $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                if ((int)$existing['is_active'] === 1) {
                    echo json_encode(['success' => false, 'message' => "A department named '{$name}' already exists."]);
                    exit;
                } else {
                    // Reactivate previously archived/deleted department
                    $stmtReactivate = $pdo->prepare("UPDATE departments SET is_active = 1, description = ?, hod_id = ?, parent_id = ? WHERE id = ?");
                    $stmtReactivate->execute([$description, $hodId, $parentId, $existing['id']]);
                    $newDeptId = (int)$existing['id'];
                }
            } else {
                $stmtInsert = $pdo->prepare("INSERT INTO departments (name, description, hod_id, parent_id, is_active) VALUES (?, ?, ?, ?, 1)");
                $stmtInsert->execute([$name, $description, $hodId, $parentId]);
                $newDeptId = (int)$pdo->lastInsertId();
            }

            if ($hodId && $newDeptId) {
                $stmtUpdateHod = $pdo->prepare("UPDATE employees SET role = 'hod', department_id = COALESCE(department_id, ?) WHERE id = ?");
                $stmtUpdateHod->execute([$newDeptId, $hodId]);
            }

            echo json_encode([
                'success' => true,
                'message' => "Department '{$name}' created successfully!",
                'id' => $newDeptId
            ]);
        } catch (Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => "Database error creating department: " . $e->getMessage()
            ]);
        }
        break;

    case 'update_department':
        if (!$isSuperAdmin && !$isHr && !($isItAdmin && $canManageEmp)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required to update departments.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $hodId = (!empty($data['hod_id']) && (int)$data['hod_id'] > 0) ? (int)$data['hod_id'] : null;
        $parentId = (!empty($data['parent_id']) && (int)$data['parent_id'] > 0) ? (int)$data['parent_id'] : null;

        // Prevent self-parenting
        if ($parentId === $id) {
            $parentId = null;
        }

        if (!$id || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Department ID and name are required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT id FROM departments WHERE LOWER(name) = LOWER(?) AND id != ? AND is_active = 1");
        $stmtCheck->execute([$name, $id]);
        if ($stmtCheck->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Another department is already using the name '{$name}'."]);
            exit;
        }

        $stmtUpdate = $pdo->prepare("UPDATE departments SET name = ?, description = ?, hod_id = ?, parent_id = ? WHERE id = ?");
        $stmtUpdate->execute([$name, $description, $hodId, $parentId, $id]);

        if ($hodId) {
            $stmtUpdateHod = $pdo->prepare("UPDATE employees SET role = 'hod', department_id = COALESCE(department_id, ?) WHERE id = ?");
            $stmtUpdateHod->execute([$id, $hodId]);
        }

        echo json_encode([
            'success' => true,
            'message' => "Department '{$name}' updated successfully!"
        ]);
        break;

    case 'delete_department':
        if (!$isSuperAdmin && !$isHr && !($isItAdmin && $canManageEmp)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Department ID is required.']);
            exit;
        }

        // Soft delete department
        $stmt = $pdo->prepare("UPDATE departments SET is_active = 0 WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode([
            'success' => true,
            'message' => 'Department removed successfully.'
        ]);
        break;

    case 'create_team':
        $deptId = (int)($data['department_id'] ?? 0);
        $userDeptId = (int)($currentUserObj['department_id'] ?? 0);

        // HOD can create teams for their managed departments; Super Admin/HR can create for any department
        if (!$isSuperAdmin && !$isHr && !$canManageEmp) {
            if (!$isHod || !in_array($deptId, $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Unauthorized: HODs can only create teams within their managed departments.']);
                exit;
            }
        }

        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');

        if (empty($name) || !$deptId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Team name and department are required.']);
            exit;
        }

        // Check duplicate team name in this department
        $stmtCheck = $pdo->prepare("SELECT id FROM teams WHERE LOWER(name) = LOWER(?) AND department_id = ?");
        $stmtCheck->execute([$name, $deptId]);
        if ($stmtCheck->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "A team named '{$name}' already exists in this department."]);
            exit;
        }

        $stmtInsert = $pdo->prepare("INSERT INTO teams (name, department_id, description) VALUES (?, ?, ?)");
        $stmtInsert->execute([$name, $deptId, $description]);
        $newTeamId = (int)$pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => "Team '{$name}' created successfully!",
            'id' => $newTeamId
        ]);
        break;

    case 'update_team':
        $teamId = (int)($data['id'] ?? 0);
        $deptId = (int)($data['department_id'] ?? 0);
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $userDeptId = (int)($currentUserObj['department_id'] ?? 0);

        if (!$teamId || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Team ID and name are required.']);
            exit;
        }

        // Fetch existing team
        $stmtFetch = $pdo->prepare("SELECT * FROM teams WHERE id = ?");
        $stmtFetch->execute([$teamId]);
        $existingTeam = $stmtFetch->fetch();
        if (!$existingTeam) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Team not found.']);
            exit;
        }

        if (!$isSuperAdmin && !$isHr && !$canManageEmp) {
            if (!$isHod || !in_array((int)$existingTeam['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Unauthorized: You can only edit teams in your managed departments.']);
                exit;
            }
        }

        $targetDeptId = ($deptId > 0 && in_array($deptId, $managedDeptIds, true)) ? $deptId : (int)$existingTeam['department_id'];

        $stmtUpdate = $pdo->prepare("UPDATE teams SET name = ?, department_id = ?, description = ? WHERE id = ?");
        $stmtUpdate->execute([$name, $targetDeptId, $description, $teamId]);

        echo json_encode([
            'success' => true,
            'message' => "Team '{$name}' updated successfully!"
        ]);
        break;

    case 'delete_team':
        $teamId = (int)($data['id'] ?? 0);
        $userDeptId = (int)($currentUserObj['department_id'] ?? 0);

        if (!$teamId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Team ID is required.']);
            exit;
        }

        $stmtFetch = $pdo->prepare("SELECT * FROM teams WHERE id = ?");
        $stmtFetch->execute([$teamId]);
        $existingTeam = $stmtFetch->fetch();
        if (!$existingTeam) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Team not found.']);
            exit;
        }

        if (!$isSuperAdmin && !$isHr && !$canManageEmp) {
            if (!$isHod || !in_array((int)$existingTeam['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Unauthorized: You can only delete teams in your managed departments.']);
                exit;
            }
        }

        // Set team_id to NULL for all employees in this team
        $pdo->prepare("UPDATE employees SET team_id = NULL WHERE team_id = ?")->execute([$teamId]);

        // Delete team
        $pdo->prepare("DELETE FROM teams WHERE id = ?")->execute([$teamId]);

        echo json_encode([
            'success' => true,
            'message' => "Team deleted successfully. Member assignments have been reset to unassigned."
        ]);
        break;

    case 'assign_team':
        $empId = (int)($data['employee_id'] ?? 0);
        $teamId = (!empty($data['team_id']) && (int)$data['team_id'] > 0) ? (int)$data['team_id'] : null;
        $userDeptId = (int)($currentUserObj['department_id'] ?? 0);

        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Fetch target employee
        $stmtTarget = $pdo->prepare("SELECT id, name, department_id, team_id FROM employees WHERE id = ?");
        $stmtTarget->execute([$empId]);
        $targetEmp = $stmtTarget->fetch();
        if (!$targetEmp) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }

        // Check HOD department boundary
        if (!$isSuperAdmin && !$isHr && !$canManageEmp) {
            if (!$isHod || !in_array((int)$targetEmp['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Unauthorized: HOD can only assign team members within their managed departments.']);
                exit;
            }
        }

        // If assigning to a team, verify team exists and matches department
        if ($teamId) {
            $stmtTeam = $pdo->prepare("SELECT id, name, department_id FROM teams WHERE id = ?");
            $stmtTeam->execute([$teamId]);
            $targetTeam = $stmtTeam->fetch();
            if (!$targetTeam) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Team not found.']);
                exit;
            }
            // If HOD, team must belong to their managed depts
            if ($isHod && !$isSuperAdmin && !$isHr && !in_array((int)$targetTeam['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Cannot assign employee to a team outside your managed departments.']);
                exit;
            }
        }

        $stmtAssign = $pdo->prepare("UPDATE employees SET team_id = ? WHERE id = ?");
        $stmtAssign->execute([$teamId, $empId]);

        $teamLabel = $teamId ? "assigned to team successfully!" : "marked as Unassigned (General).";
        echo json_encode([
            'success' => true,
            'message' => "{$targetEmp['name']} {$teamLabel}"
        ]);
        break;

    case 'update_password':
        $id = (int)($data['id'] ?? 0);
        $newPassword = trim($data['password'] ?? '');

        if (!$id || empty($newPassword)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID and new password are required.']);
            exit;
        }

        if (!$isSuperAdmin && !$isHr) {
            if ($isItAdmin) {
                // IT Admin can reset passwords across departments EXCEPT Super Admin / Admin / HR accounts
                $stmtTarget = $pdo->prepare("SELECT role FROM employees WHERE id = ?");
                $stmtTarget->execute([$id]);
                $targetRole = strtolower((string)$stmtTarget->fetchColumn());
                if ($id !== (int)$currentUserId && in_array($targetRole, ['super_admin', 'admin', 'hr'], true)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Access denied: IT Support cannot reset passwords for Super Admin or HR accounts.']);
                    exit;
                }
            } elseif ($isHod) {
                // If HOD, verify target employee belongs to HOD's managed departments
                $stmtTarget = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
                $stmtTarget->execute([$id]);
                $targetDeptId = (int)$stmtTarget->fetchColumn();
                if (!$targetDeptId || !in_array($targetDeptId, $managedDeptIds, true)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Unauthorized: You can only update passwords for employees in your department.']);
                    exit;
                }
            } else {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Super Admin, HR, IT Admin, or HOD authorization required.']);
                exit;
            }
        }

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
        $stmt->execute([$passwordHash, $id]);

        echo json_encode(['success' => true, 'message' => 'Password updated successfully!']);
        break;

    case 'toggle_status':
    case 'deactivate_employee':
        if (!$canManageEmp && !$isSuperAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin or HR authorization required.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);
        $newStatus = isset($data['is_active']) ? (int)$data['is_active'] : 0;

        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Prevent admin from deactivating themselves
        if (($_SESSION['user_id'] ?? 0) === $id && $newStatus === 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot deactivate your own account.']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE employees SET is_active = ? WHERE id = ?");
        $stmt->execute([$newStatus, $id]);

        $msg = $newStatus === 1 ? 'Employee account reactivated successfully.' : 'Employee account deactivated successfully.';
        echo json_encode(['success' => true, 'message' => $msg]);
        break;

    case 'delete_employee':
        if (!$canManageEmp && !$isSuperAdmin && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin, HR, or HOD authorization required.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Prevent user from deleting themselves
        if (($_SESSION['user_id'] ?? 0) === $id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot delete your own logged-in account.']);
            exit;
        }

        // Fetch employee info first to verify
        $stmtCheck = $pdo->prepare("SELECT id, name, role, department_id FROM employees WHERE id = ?");
        $stmtCheck->execute([$id]);
        $empToDelete = $stmtCheck->fetch();

        if (!$empToDelete) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }

        // HOD restriction check
        if ($isHod) {
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
            if (!in_array((int)$empToDelete['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only delete employees in your managed departments.']);
                exit;
            }
        }

        if ($empToDelete['role'] === 'super_admin' && !$isSuperAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only Super Admin can delete Super Admin accounts.']);
            exit;
        }

        // SOFT DELETE: Preserve all historical worksheets, attendance, and tasks safely!
        $stmtDel = $pdo->prepare("UPDATE employees SET deleted_at = NOW(), is_active = 0, can_login = 0 WHERE id = ?");
        $stmtDel->execute([$id]);

        // If they were HOD of any department, unassign them
        try {
            $pdo->prepare("UPDATE departments SET hod_id = NULL WHERE hod_id = ?")->execute([$id]);
        } catch (Exception $e) {}

        echo json_encode([
            'success' => true,
            'message' => 'Employee "' . $empToDelete['name'] . '" moved to Deleted / Archive. All historical records, worksheets, and attendance have been safely preserved and can be restored anytime.'
        ]);
        break;

    case 'restore_employee':
        if (!$canManageEmp && !$isSuperAdmin && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin, HR, or HOD authorization required.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT id, name, role, department_id FROM employees WHERE id = ?");
        $stmtCheck->execute([$id]);
        $empToRestore = $stmtCheck->fetch();

        if (!$empToRestore) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }

        if ($isHod) {
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
            if (!in_array((int)$empToRestore['department_id'], $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only restore employees in your managed departments.']);
                exit;
            }
        }

        // RESTORE: clear deleted_at, reactivate
        $stmtRest = $pdo->prepare("UPDATE employees SET deleted_at = NULL, is_active = 1 WHERE id = ?");
        $stmtRest->execute([$id]);

        echo json_encode([
            'success' => true,
            'message' => 'Employee "' . $empToRestore['name'] . '" has been successfully restored to Active Staff!'
        ]);
        break;

    case 'delete_employee_permanent':
        if (!$isSuperAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Super Admin authorization required for permanent record purge.']);
            exit;
        }

        $id = (int)($data['id'] ?? 0);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        if (($_SESSION['user_id'] ?? 0) === $id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot purge your own logged-in account.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT id, name, role FROM employees WHERE id = ?");
        $stmtCheck->execute([$id]);
        $empToDelete = $stmtCheck->fetch();

        if (!$empToDelete) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found or already purged.']);
            exit;
        }

        $pdo->beginTransaction();
        try {
            try { $pdo->exec("SET FOREIGN_KEY_CHECKS = 0"); } catch (Exception $e) {}

            try { $pdo->prepare("UPDATE departments SET hod_id = NULL WHERE hod_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("UPDATE tasks SET assigned_to = NULL WHERE assigned_to = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("UPDATE tasks SET created_by = NULL WHERE created_by = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("UPDATE tasks SET approved_by = NULL WHERE approved_by = ?")->execute([$id]); } catch (Exception $e) {}

            try {
                $sheetStmt = $pdo->prepare("SELECT id FROM daily_sheets WHERE employee_id = ?");
                $sheetStmt->execute([$id]);
                $sIds = $sheetStmt->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($sIds)) {
                    $placeholders = implode(',', array_fill(0, count($sIds), '?'));
                    $pdo->prepare("DELETE FROM sheet_entries WHERE sheet_id IN ($placeholders)")->execute($sIds);
                }
                $pdo->prepare("DELETE FROM daily_sheets WHERE employee_id = ?")->execute([$id]);
            } catch (Exception $e) {}

            try { $pdo->prepare("DELETE FROM hr_claims WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM hr_fines WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM hr_loans WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM hr_leaves WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM hr_payroll WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM hr_employee_profiles WHERE employee_id = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM programming_dispatches WHERE submitted_by = ?")->execute([$id]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM newsroom_dispatches WHERE submitted_by = ?")->execute([$id]); } catch (Exception $e) {}

            $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);

            try { $pdo->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Exception $e) {}
            $pdo->commit();

            echo json_encode([
                'success' => true,
                'message' => 'Employee "' . $empToDelete['name'] . '" permanently purged.'
            ]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            try { $pdo->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Exception $e2) {}
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        break;

    case 'save_shared_departments':
        if (!$canManageEmp && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Authorization required.']);
            exit;
        }
        $empId = (int)($data['employee_id'] ?? 0);
        $sharedDeptIds = $data['department_ids'] ?? [];
        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID required.']);
            exit;
        }
        $pdo->prepare("DELETE FROM employee_departments WHERE employee_id = ?")->execute([$empId]);
        if (!empty($sharedDeptIds) && is_array($sharedDeptIds)) {
            $stmtIns = $pdo->prepare("INSERT IGNORE INTO employee_departments (employee_id, department_id, can_receive_tasks) VALUES (?, ?, 1)");
            foreach ($sharedDeptIds as $dId) {
                $dId = (int)$dId;
                if ($dId > 0) {
                    $stmtIns->execute([$empId, $dId]);
                }
            }
        }
        echo json_encode(['success' => true, 'message' => 'Shared departments updated successfully.']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
