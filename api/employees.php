<?php
/**
 * Master Data & Employee Management API (CRUD + Password Updates)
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
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

$currentUserId = (int)$dpAuthUser['id'];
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

if (in_array($action, ['list', 'get', 'get_lifecycle'])) {
    session_write_close();
}

function dpLogEmployeeHistory(
    PDO $pdo,
    int $empId,
    string $eventType,
    string $eventDate,
    string $title,
    ?string $oldVal = null,
    ?string $newVal = null,
    ?string $remarks = null,
    int $isHrOnly = 0,
    ?int $createdBy = null
): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO hr_employee_history
                (employee_id, event_type, event_date, title, old_value, new_value, remarks, is_hr_only, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $empId,
            $eventType,
            $eventDate ?: date('Y-m-d'),
            $title,
            $oldVal,
            $newVal,
            $remarks,
            $isHrOnly ? 1 : 0,
            $createdBy ?: null
        ]);
    } catch (Throwable $e) {
        // Non-fatal so employee saves never fail
    }
}

function dpFormatEmploymentTypeLabel(?string $type): string {
    $map = [
        'full_time' => 'Full-Time',
        'part_time' => 'Part-Time',
        'contract' => 'Contractual',
        'internship' => 'Internship',
        'probation' => 'Probation'
    ];
    $key = strtolower(trim((string)$type));
    return $map[$key] ?? ($type ? ucwords(str_replace('_', ' ', $type)) : 'Full-Time');
}

function dpDeriveGender(?string $salutation, ?string $relationType): ?string {
    $sal = strtolower(trim((string)$salutation));
    $rel = strtoupper(trim((string)$relationType));
    if ($sal === 'mr.' || $sal === 'mr') return 'male';
    if ($sal === 'ms.' || $sal === 'ms' || $sal === 'mrs.' || $sal === 'mrs' || $sal === 'miss') return 'female';
    if ($rel === 'S/O') return 'male';
    if ($rel === 'D/O' || $rel === 'W/O') return 'female';
    return null;
}

function dpFormatExitStatusLabel(?string $status): string {
    $map = [
        'active' => 'Active',
        'resigned' => 'Resigned',
        'terminated' => 'Terminated',
        'contract_ended' => 'Contract Ended',
        'internship_completed' => 'Internship Completed',
        'absconded' => 'Absconded'
    ];
    $key = strtolower(trim((string)$status));
    return $map[$key] ?? ucwords(str_replace('_', ' ', $key ?: 'active'));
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
                   p.salutation, p.relation_type, p.gender,
                   p.father_husband_name, p.cnic_no, p.bank_name, p.bank_account_no, p.fixed_allowance,
                   p.basic_salary, p.hourly_rate, p.expected_hours, p.joining_date,
                   p.annual_leave_quota, p.casual_leave_quota, p.sick_leave_quota,
                   COALESCE(NULLIF(p.employment_status, ''), 'active') as employment_status,
                   p.exit_date, p.exit_reason,
                   COALESCE(p.rehire_eligible, 1) as rehire_eligible,
                   COALESCE(p.clearance_equipment, 0) as clearance_equipment,
                   COALESCE(p.clearance_settlement, 0) as clearance_settlement,
                   p.clearance_notes,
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

        // Strip password hashes & protect confidential salary/bank/PII data
        $canAccessSalary = $canManageSalary;
        $canAccessPii = ($isSuperAdmin || $isHr);
        foreach ($employees as &$emp) {
            unset($emp['password_hash']);
            $isSelfRow = ((int)($emp['id'] ?? 0) === (int)$currentUserId);
            if (!$canAccessSalary) {
                // Strictly protect Salary, Allowances & Bank Disbursal (HR / Main Admin only)
                unset($emp['basic_salary']);
                unset($emp['hourly_rate']);
                unset($emp['fixed_allowance']);
                unset($emp['bank_name']);
                unset($emp['bank_account_no']);
                unset($emp['exit_reason']);
                unset($emp['clearance_notes']);
                if ($isItAdmin) {
                    unset($emp['joining_date']);
                }
            }
            if (!$canAccessPii && !$isSelfRow) {
                // Protect personal CNIC, family info & contact PII from regular staff / peers
                unset($emp['cnic_no']);
                unset($emp['father_husband_name']);
                unset($emp['emergency_contact']);
                unset($emp['emergency_phone']);
                unset($emp['address']);
                if (!$isItAdmin && !$isHod) {
                    unset($emp['phone']);
                    unset($emp['whatsapp_phone']);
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

        // HODs cannot promote anyone to super_admin, hr, or it_admin, nor grant cross-dept employee management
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
        if (!$isSuperAdmin && !$isHr) {
            $stmtCurManage = $pdo->prepare("SELECT COALESCE(can_manage_employees, 0) FROM employees WHERE id = ?");
            $stmtCurManage->execute([$targetId]);
            $canManageEmployees = (int)$stmtCurManage->fetchColumn();
        }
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

        dpLogSecurityAudit($pdo, $currentUserId, 'permissions_updated', 'employee', $targetId, "Role={$role}");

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
        $password = trim($data['password'] ?? '');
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
        $salutation = trim($data['salutation'] ?? '') ?: null;
        $relationType = trim($data['relation_type'] ?? '') ?: null;
        $gender = dpDeriveGender($salutation, $relationType);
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

        if ($canLogin) {
            $pwdErr = dpValidateStrongPassword($password);
            if ($pwdErr !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $pwdErr]);
                exit;
            }
        }

        // Handle Base64 avatar upload (strict 500 KB max + real image byte verification)
        if (!empty($avatar) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $avatar, $type)) {
            $dataImg = substr($avatar, strpos($avatar, ',') + 1);
            $dataImg = base64_decode($dataImg, true);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                if (@getimagesizefromstring($dataImg) === false) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Invalid image file uploaded.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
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
            INSERT INTO hr_employee_profiles (employee_id, emp_code, phone, whatsapp_number, salutation, relation_type, gender, father_husband_name, cnic_no, bank_name, bank_account_no, fixed_allowance, basic_salary, expected_hours, shift_policy, joining_date, annual_leave_quota, casual_leave_quota, sick_leave_quota, employment_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtProf->execute([$newEmpId, $empCode, $phone, $phone, $salutation, $relationType, $gender, $fatherHusbandName, $cnicNo, $bankName, $bankAccountNo, $fixedAllowance, $basicSalary, $expectedHours, $shiftPolicy, $joiningDate, $annualQuota, $casualQuota, $sickQuota, $employmentType]);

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

        // Auto-log initial Joining milestone in Career Timeline
        $joinDeptName = '';
        if ($deptId) {
            try {
                $stmtDN = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
                $stmtDN->execute([$deptId]);
                $joinDeptName = (string)($stmtDN->fetchColumn() ?: '');
            } catch (Throwable $e) {}
        }
        $joinSummary = trim(($designation ?: 'Staff') . ($joinDeptName ? ' • ' . $joinDeptName : ''));
        dpLogEmployeeHistory(
            $pdo,
            (int)$newEmpId,
            'joined',
            $joiningDate ?: date('Y-m-d'),
            'Joined',
            null,
            $joinSummary,
            dpFormatEmploymentTypeLabel($employmentType),
            0,
            $currentUserId
        );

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
            $dataImg = base64_decode($dataImg, true);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                if (@getimagesizefromstring($dataImg) === false) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Invalid image file uploaded.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
                $filename = 'avatar_' . $userId . '_' . uniqid() . '.' . $ext;
                file_put_contents($uploadDir . $filename, $dataImg);
                $finalAvatar = 'uploads/avatars/' . $filename;
            }
        }

        // Build update query
        if (!empty($password)) {
            $pwdErr = dpValidateStrongPassword($password);
            if ($pwdErr !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $pwdErr]);
                exit;
            }
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                UPDATE employees 
                SET name = ?, email = ?, designation = ?, avatar = ?, password_hash = ?,
                    session_version = COALESCE(session_version, 1) + 1
                WHERE id = ?
            ");
            $stmt->execute([$name, $email, $designation, $finalAvatar, $passwordHash, $userId]);
            $newVer = (int)$pdo->query("SELECT COALESCE(session_version, 1) FROM employees WHERE id = " . (int)$userId)->fetchColumn();
            $_SESSION['session_version'] = $newVer;
            dpLogSecurityAudit($pdo, (int)$userId, 'password_changed', 'employee', (int)$userId, 'Self profile password update');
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
                $stmtPwd = $pdo->prepare("UPDATE employees SET password_hash = ?, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
                $stmtPwd->execute([$newPwdHash, $id]);
                if ((int)$id === (int)$currentUserId) {
                    $_SESSION['session_version'] = (int)$pdo->query("SELECT COALESCE(session_version, 1) FROM employees WHERE id = " . (int)$id)->fetchColumn();
                }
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
        $salutation = trim($data['salutation'] ?? '') ?: null;
        $relationType = trim($data['relation_type'] ?? '') ?: null;
        $gender = dpDeriveGender($salutation, $relationType);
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

        if (!empty($data['password'])) {
            $pwdErr = dpValidateStrongPassword(trim($data['password']));
            if ($pwdErr !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $pwdErr]);
                exit;
            }
        }

        // Handle Base64 avatar upload (strict 500 KB max + real image byte verification)
        if (!empty($avatar) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $avatar, $type)) {
            $dataImg = substr($avatar, strpos($avatar, ',') + 1);
            $dataImg = base64_decode($dataImg, true);
            if ($dataImg !== false) {
                if (strlen($dataImg) > 500 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Profile photo must be under 500 KB.']);
                    exit;
                }
                if (@getimagesizefromstring($dataImg) === false) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Invalid image file uploaded.']);
                    exit;
                }
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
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

        // Snapshot previous employee attributes for automatic Career History tracking
        $prevEmpSnap = null;
        try {
            $stmtPrev = $pdo->prepare("
                SELECT e.designation, e.department_id, e.employment_type,
                       d.name as department_name,
                       p.basic_salary, p.employment_type as profile_emp_type
                FROM employees e
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
                WHERE e.id = ?
            ");
            $stmtPrev->execute([$id]);
            $prevEmpSnap = $stmtPrev->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {}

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
            $stmtPwd = $pdo->prepare("UPDATE employees SET password_hash = ?, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
            $stmtPwd->execute([$newPwdHash, $id]);
            if ((int)$id === (int)$currentUserId) {
                $_SESSION['session_version'] = (int)$pdo->query("SELECT COALESCE(session_version, 1) FROM employees WHERE id = " . (int)$id)->fetchColumn();
            }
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
            INSERT INTO hr_employee_profiles (employee_id, emp_code, phone, whatsapp_number, salutation, relation_type, gender, father_husband_name, cnic_no, bank_name, bank_account_no, fixed_allowance, basic_salary, expected_hours, shift_policy, joining_date, annual_leave_quota, casual_leave_quota, sick_leave_quota, employment_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                emp_code = VALUES(emp_code),
                phone = VALUES(phone),
                whatsapp_number = VALUES(whatsapp_number),
                salutation = VALUES(salutation),
                relation_type = VALUES(relation_type),
                gender = VALUES(gender),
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
        $stmtProf->execute([$id, $empCode, $phone, $phone, $salutation, $relationType, $gender, $fatherHusbandName, $cnicNo, $bankName, $bankAccountNo, $fixedAllowance, $basicSalary, $expectedHours, $shiftPolicy, $joiningDate, $annualQuota, $casualQuota, $sickQuota, $employmentType]);

        // Auto-log meaningful Career Timeline changes (Designation, Department, Employment Type, Salary)
        if ($prevEmpSnap) {
            $todayHist = date('Y-m-d');
            $oldDesig = trim((string)($prevEmpSnap['designation'] ?? ''));
            $newDesig = trim((string)$designation);
            if ($oldDesig !== '' && $newDesig !== '' && strcasecmp($oldDesig, $newDesig) !== 0) {
                dpLogEmployeeHistory(
                    $pdo,
                    (int)$id,
                    'promotion',
                    $todayHist,
                    'Designation Changed',
                    $oldDesig,
                    $newDesig,
                    null,
                    0,
                    $currentUserId
                );
            }

            $oldDeptId = (int)($prevEmpSnap['department_id'] ?? 0);
            $newDeptId = (int)($deptId ?? 0);
            if ($oldDeptId > 0 && $newDeptId > 0 && $oldDeptId !== $newDeptId) {
                $oldDeptName = $prevEmpSnap['department_name'] ?: ('Dept #' . $oldDeptId);
                $newDeptName = 'Dept #' . $newDeptId;
                try {
                    $stmtND = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
                    $stmtND->execute([$newDeptId]);
                    $fetchedND = $stmtND->fetchColumn();
                    if ($fetchedND) $newDeptName = $fetchedND;
                } catch (Throwable $e) {}
                dpLogEmployeeHistory(
                    $pdo,
                    (int)$id,
                    'transfer',
                    $todayHist,
                    'Department Transfer',
                    $oldDeptName,
                    $newDeptName,
                    null,
                    0,
                    $currentUserId
                );
            }

            $oldType = strtolower(trim((string)($prevEmpSnap['employment_type'] ?: $prevEmpSnap['profile_emp_type'] ?: 'full_time')));
            $newType = strtolower(trim((string)$employmentType));
            if ($oldType !== '' && $newType !== '' && $oldType !== $newType) {
                dpLogEmployeeHistory(
                    $pdo,
                    (int)$id,
                    'status_change',
                    $todayHist,
                    'Employment Status Updated',
                    dpFormatEmploymentTypeLabel($oldType),
                    dpFormatEmploymentTypeLabel($newType),
                    null,
                    0,
                    $currentUserId
                );
            }

            if ($canManageSalary && isset($data['basic_salary'])) {
                $oldSal = (float)($prevEmpSnap['basic_salary'] ?? 0);
                $newSal = (float)$basicSalary;
                if ($oldSal > 0 && $newSal > 0 && abs($newSal - $oldSal) >= 1) {
                    $isIncrease = $newSal > $oldSal;
                    $salType = $isIncrease ? 'increment' : 'salary_revision';
                    $salTitle = $isIncrease ? 'Salary Increment' : 'Salary Decreased';
                    dpLogEmployeeHistory(
                        $pdo,
                        (int)$id,
                        $salType,
                        $todayHist,
                        $salTitle,
                        'PKR ' . number_format($oldSal, 0),
                        'PKR ' . number_format($newSal, 0),
                        null,
                        1,
                        $currentUserId
                    );
                    dpLogSecurityAudit($pdo, $currentUserId, 'salary_updated', 'employee', (int)$id, "PKR " . number_format($oldSal, 0) . " -> PKR " . number_format($newSal, 0));
                }
            }
        }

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

        $pwdErr = dpValidateStrongPassword($newPassword);
        if ($pwdErr !== null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $pwdErr]);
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
        $stmt = $pdo->prepare("UPDATE employees SET password_hash = ?, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
        $stmt->execute([$passwordHash, $id]);
        if ((int)$id === (int)$currentUserId) {
            $_SESSION['session_version'] = (int)$pdo->query("SELECT COALESCE(session_version, 1) FROM employees WHERE id = " . (int)$id)->fetchColumn();
        }

        dpLogSecurityAudit($pdo, $currentUserId, 'password_changed', 'employee', $id, 'Admin/HR/IT password reset');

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

        $stmt = $pdo->prepare("UPDATE employees SET is_active = ?, session_version = COALESCE(session_version, 1) + 1 WHERE id = ?");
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

    case 'get_lifecycle':
        $empId = (int)($_GET['employee_id'] ?? $data['employee_id'] ?? 0);
        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }
        if (!$canManageSalary && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR, Super Admin, or Department HOD can view employee history.']);
            exit;
        }

        $stmtE = $pdo->prepare("
            SELECT e.id, e.name, e.email, e.role, e.designation, e.department_id, e.team_id,
                   e.avatar, e.can_login, e.is_active, e.deleted_at, e.created_at,
                   COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                   COALESCE(NULLIF(e.employment_type, ''), NULLIF(p.employment_type, ''), 'full_time') as employment_type,
                   COALESCE(NULLIF(p.employment_status, ''), 'active') as employment_status,
                   p.joining_date, p.exit_date, p.exit_reason,
                   COALESCE(p.rehire_eligible, 1) as rehire_eligible,
                   COALESCE(p.clearance_equipment, 0) as clearance_equipment,
                   COALESCE(p.clearance_settlement, 0) as clearance_settlement,
                   p.clearance_notes, p.offboarded_at,
                   p.salutation, p.relation_type, p.gender,
                   p.father_husband_name, p.cnic_no, p.phone, p.basic_salary,
                   d.name as department_name, t.name as team_name
            FROM employees e
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN teams t ON e.team_id = t.id
            WHERE e.id = ?
        ");
        $stmtE->execute([$empId]);
        $empRow = $stmtE->fetch(PDO::FETCH_ASSOC);
        if (!$empRow) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }

        if ($isHod && !$canManageSalary && !in_array((int)$empRow['department_id'], $managedDeptIds, true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You can only view history for staff in your managed department(s).']);
            exit;
        }

        if (!$canManageSalary) {
            unset($empRow['basic_salary'], $empRow['exit_reason'], $empRow['clearance_notes']);
        }

        // Fetch Career Timeline
        $histWhere = $canManageSalary ? "h.employee_id = ?" : "h.employee_id = ? AND h.is_hr_only = 0";
        $stmtH = $pdo->prepare("
            SELECT h.*, cb.name as created_by_name
            FROM hr_employee_history h
            LEFT JOIN employees cb ON h.created_by = cb.id
            WHERE {$histWhere}
            ORDER BY h.event_date DESC, h.id DESC
        ");
        $stmtH->execute([$empId]);
        $history = $stmtH->fetchAll(PDO::FETCH_ASSOC);

        // Ensure a baseline 'joined' milestone is visible when joining_date or created_at exists
        $hasJoinedEvent = false;
        foreach ($history as $hrItem) {
            if (($hrItem['event_type'] ?? '') === 'joined') {
                $hasJoinedEvent = true;
                break;
            }
        }
        if (!$hasJoinedEvent) {
            $joinDateFallback = !empty($empRow['joining_date'])
                ? $empRow['joining_date']
                : (!empty($empRow['created_at']) ? substr($empRow['created_at'], 0, 10) : date('Y-m-d'));
            $history[] = [
                'id' => 0,
                'employee_id' => $empId,
                'event_type' => 'joined',
                'event_date' => $joinDateFallback,
                'title' => 'Joined',
                'old_value' => null,
                'new_value' => trim(($empRow['designation'] ?: 'Staff') . (!empty($empRow['department_name']) ? ' • ' . $empRow['department_name'] : '')),
                'remarks' => null,
                'is_hr_only' => 0,
                'created_by_name' => 'System',
                'is_virtual' => 1
            ];
        }

        // Disciplinary & Fines track record summary
        $disciplinary = ['show_cause_count' => 0, 'fines_count' => 0, 'fines_total' => 0.0, 'items' => []];
        try {
            $stmtSC = $pdo->prepare("
                SELECT id, notice_date as event_date, title, status, violation_category
                FROM hr_show_cause_notices
                WHERE employee_id = ?
                ORDER BY notice_date DESC LIMIT 10
            ");
            $stmtSC->execute([$empId]);
            $scRows = $stmtSC->fetchAll(PDO::FETCH_ASSOC);
            $disciplinary['show_cause_count'] = count($scRows);
            foreach ($scRows as $sc) {
                $disciplinary['items'][] = [
                    'kind' => 'show_cause',
                    'date' => $sc['event_date'],
                    'title' => $sc['title'],
                    'status' => $sc['status'],
                    'category' => $sc['violation_category']
                ];
            }

            $stmtFN = $pdo->prepare("
                SELECT id, fine_date, amount, fine_category, reason, status
                FROM hr_fines
                WHERE employee_id = ?
                ORDER BY fine_date DESC LIMIT 10
            ");
            $stmtFN->execute([$empId]);
            $fnRows = $stmtFN->fetchAll(PDO::FETCH_ASSOC);
            $disciplinary['fines_count'] = count($fnRows);
            foreach ($fnRows as $fn) {
                if (($fn['status'] ?? '') === 'applied') {
                    $disciplinary['fines_total'] += (float)$fn['amount'];
                }
                $disciplinary['items'][] = [
                    'kind' => 'fine',
                    'date' => $fn['fine_date'],
                    'title' => 'Fine: PKR ' . number_format((float)$fn['amount'], 0) . ' — ' . ($fn['reason'] ?: ucfirst(str_replace('_', ' ', $fn['fine_category']))),
                    'status' => $fn['status'],
                    'category' => $fn['fine_category']
                ];
            }
            usort($disciplinary['items'], function ($a, $b) {
                return strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''));
            });
        } catch (Throwable $e) {}

        // Live Clearance Check (Loans + Applied Fines) & Issued Letters (HR & Super Admin only)
        $clearance = [
            'pending_loans_count' => 0,
            'pending_loans_balance' => 0.0,
            'unpaid_fines_count' => 0,
            'unpaid_fines_amount' => 0.0
        ];
        $letters = [];
        $defaultSignatory = [
            'name' => 'Human Resources',
            'title' => 'Director HR / Legal'
        ];
        if (!empty($currentUserObj['designation']) && stripos($currentUserObj['designation'], 'hr') !== false) {
            $defaultSignatory = [
                'name' => $currentUserObj['name'],
                'title' => $currentUserObj['designation']
            ];
        }

        if ($canManageSalary) {
            try {
                $stmtLn = $pdo->prepare("
                    SELECT COUNT(*) as cnt, COALESCE(SUM(GREATEST(amount - COALESCE(paid_amount, 0), 0)), 0) as bal
                    FROM hr_loans
                    WHERE employee_id = ? AND status IN ('approved', 'active') AND (amount - COALESCE(paid_amount, 0)) > 0
                ");
                $stmtLn->execute([$empId]);
                $lnRow = $stmtLn->fetch(PDO::FETCH_ASSOC);
                if ($lnRow) {
                    $clearance['pending_loans_count'] = (int)$lnRow['cnt'];
                    $clearance['pending_loans_balance'] = round((float)$lnRow['bal'], 2);
                }

                $stmtUnF = $pdo->prepare("
                    SELECT COUNT(*) as cnt, COALESCE(SUM(amount), 0) as amt
                    FROM hr_fines
                    WHERE employee_id = ? AND status = 'applied' AND salary_month >= ?
                ");
                $stmtUnF->execute([$empId, date('Y-m')]);
                $unfRow = $stmtUnF->fetch(PDO::FETCH_ASSOC);
                if ($unfRow) {
                    $clearance['unpaid_fines_count'] = (int)$unfRow['cnt'];
                    $clearance['unpaid_fines_amount'] = round((float)$unfRow['amt'], 2);
                }
            } catch (Throwable $e) {}

            try {
                $stmtLt = $pdo->prepare("
                    SELECT l.*, ib.name as issued_by_name
                    FROM hr_employee_letters l
                    LEFT JOIN employees ib ON l.issued_by = ib.id
                    WHERE l.employee_id = ?
                    ORDER BY l.issue_date DESC, l.id DESC
                ");
                $stmtLt->execute([$empId]);
                $letters = $stmtLt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}

            // Prefer HR Director / HR Manager as default signatory on formal letters
            try {
                $stmtHrSig = $pdo->query("
                    SELECT name, designation FROM employees
                    WHERE deleted_at IS NULL AND is_active = 1
                      AND (LOWER(designation) LIKE '%director hr%' OR LOWER(designation) LIKE '%hr manager%' OR LOWER(designation) LIKE '%human resource%' OR role = 'hr')
                    ORDER BY CASE WHEN LOWER(designation) LIKE '%director hr%' THEN 1 WHEN LOWER(designation) LIKE '%hr manager%' THEN 2 ELSE 3 END, id ASC
                    LIMIT 1
                ")->fetch(PDO::FETCH_ASSOC);
                if ($stmtHrSig && !empty($stmtHrSig['name'])) {
                    $defaultSignatory = [
                        'name' => $stmtHrSig['name'],
                        'title' => $stmtHrSig['designation'] ?: 'Director HR / Legal'
                    ];
                }
            } catch (Throwable $e) {}
        }

        echo json_encode([
            'success' => true,
            'employee' => $empRow,
            'history' => $history,
            'disciplinary' => $disciplinary,
            'clearance' => $clearance,
            'letters' => $letters,
            'default_signatory' => $defaultSignatory,
            'permissions' => [
                'can_manage_lifecycle' => $canManageSalary
            ]
        ]);
        break;

    case 'add_history_event':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can add career history milestones.']);
            exit;
        }
        $empId = (int)($data['employee_id'] ?? 0);
        $eventType = trim($data['event_type'] ?? 'other');
        $allowedTypes = ['joined', 'promotion', 'increment', 'salary_revision', 'transfer', 'status_change', 'appreciation', 'warning', 'offboarded', 'rehired', 'other'];
        if (!in_array($eventType, $allowedTypes, true)) $eventType = 'other';
        $eventDate = trim($data['event_date'] ?? date('Y-m-d'));
        $title = trim($data['title'] ?? '');
        $oldVal = trim($data['old_value'] ?? '') ?: null;
        $newVal = trim($data['new_value'] ?? '') ?: null;
        $remarks = trim($data['remarks'] ?? '') ?: null;
        $isHrOnly = in_array($eventType, ['increment', 'salary_revision'], true) ? 1 : (!empty($data['is_hr_only']) ? 1 : 0);

        if (!$empId || $title === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID and milestone title are required.']);
            exit;
        }

        dpLogEmployeeHistory($pdo, $empId, $eventType, $eventDate, $title, $oldVal, $newVal, $remarks, $isHrOnly, $currentUserId);
        echo json_encode(['success' => true, 'message' => 'Career milestone added to timeline.']);
        break;

    case 'delete_history_event':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can remove career history records.']);
            exit;
        }
        $histId = (int)($data['id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        if (!$histId || !$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid milestone ID.']);
            exit;
        }
        $pdo->prepare("DELETE FROM hr_employee_history WHERE id = ? AND employee_id = ?")->execute([$histId, $empId]);
        echo json_encode(['success' => true, 'message' => 'Milestone removed.']);
        break;

    case 'offboard_employee':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can offboard an employee.']);
            exit;
        }
        $empId = (int)($data['employee_id'] ?? 0);
        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }
        if ($empId === $currentUserId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot offboard your own active account.']);
            exit;
        }

        $allowedExitStatuses = ['resigned', 'terminated', 'contract_ended', 'internship_completed', 'absconded'];
        $exitStatus = trim($data['employment_status'] ?? 'resigned');
        if (!in_array($exitStatus, $allowedExitStatuses, true)) $exitStatus = 'resigned';

        $exitDate = !empty($data['exit_date']) ? trim($data['exit_date']) : date('Y-m-d');
        $exitReason = trim($data['exit_reason'] ?? '') ?: null;
        $rehireEligible = isset($data['rehire_eligible']) ? (!empty($data['rehire_eligible']) ? 1 : 0) : 1;
        $clrEquip = !empty($data['clearance_equipment']) ? 1 : 0;
        $clrSettle = !empty($data['clearance_settlement']) ? 1 : 0;
        $clrNotes = trim($data['clearance_notes'] ?? '') ?: null;

        $stmtCheckPrev = $pdo->prepare("
            SELECT e.name, e.is_active, COALESCE(p.employment_status, 'active') as prev_status, p.exit_date as prev_exit_date
            FROM employees e
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            WHERE e.id = ?
        ");
        $stmtCheckPrev->execute([$empId]);
        $prevTarget = $stmtCheckPrev->fetch(PDO::FETCH_ASSOC);
        if (!$prevTarget) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }

        $pdo->prepare("UPDATE employees SET is_active = 0, can_login = 0, requires_worksheet = 0, deleted_at = NULL WHERE id = ?")
            ->execute([$empId]);

        $pdo->prepare("
            INSERT INTO hr_employee_profiles (employee_id, employment_status, exit_date, exit_reason, rehire_eligible, clearance_equipment, clearance_settlement, clearance_notes, offboarded_by, offboarded_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                employment_status = VALUES(employment_status),
                exit_date = VALUES(exit_date),
                exit_reason = VALUES(exit_reason),
                rehire_eligible = VALUES(rehire_eligible),
                clearance_equipment = VALUES(clearance_equipment),
                clearance_settlement = VALUES(clearance_settlement),
                clearance_notes = VALUES(clearance_notes),
                offboarded_by = COALESCE(offboarded_by, VALUES(offboarded_by)),
                offboarded_at = COALESCE(offboarded_at, NOW())
        ")->execute([$empId, $exitStatus, $exitDate, $exitReason, $rehireEligible, $clrEquip, $clrSettle, $clrNotes, $currentUserId]);

        $wasAlreadyOffboarded = ($prevTarget['prev_status'] !== 'active' && (int)$prevTarget['is_active'] === 0);
        if (!$wasAlreadyOffboarded || $prevTarget['prev_status'] !== $exitStatus || $prevTarget['prev_exit_date'] !== $exitDate) {
            $statusLabel = dpFormatExitStatusLabel($exitStatus);
            $rehireTxt = $rehireEligible ? 'Eligible for Rehire' : 'Not Eligible for Rehire';
            $histRemark = trim(($exitReason ? $exitReason . ' • ' : '') . $rehireTxt);
            dpLogEmployeeHistory(
                $pdo,
                $empId,
                'offboarded',
                $exitDate,
                "Separated — {$statusLabel}",
                'Active',
                $statusLabel,
                $histRemark,
                0,
                $currentUserId
            );
        }

        dpLogSecurityAudit($pdo, $currentUserId, 'employee_offboarded', 'employee', $empId, "Status={$exitStatus}, ExitDate={$exitDate}");

        echo json_encode([
            'success' => true,
            'message' => $wasAlreadyOffboarded
                ? "Exit & clearance details updated for {$prevTarget['name']}."
                : "{$prevTarget['name']} offboarded cleanly ({$exitStatus}). Portal access revoked and historical records preserved."
        ]);
        break;

    case 'rehire_employee':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can rehire an ex-employee.']);
            exit;
        }
        $empId = (int)($data['employee_id'] ?? 0);
        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        $rehireDate = !empty($data['rehire_date']) ? trim($data['rehire_date']) : date('Y-m-d');
        $newDesig = trim($data['designation'] ?? '');
        $newDeptId = !empty($data['department_id']) ? (int)$data['department_id'] : 0;
        $newEmpType = trim($data['employment_type'] ?? '');
        $enableLogin = !empty($data['can_login']) ? 1 : 0;
        $rehireRemarks = trim($data['remarks'] ?? '') ?: 'Rehired into Active Staff';

        $stmtTarget = $pdo->prepare("SELECT name, designation, email FROM employees WHERE id = ?");
        $stmtTarget->execute([$empId]);
        $tRow = $stmtTarget->fetch(PDO::FETCH_ASSOC);
        if (!$tRow) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found.']);
            exit;
        }
        if ($enableLogin && empty($tRow['email'])) {
            $enableLogin = 0;
        }

        $pdo->prepare("
            UPDATE employees
            SET is_active = 1,
                deleted_at = NULL,
                can_login = ?,
                designation = COALESCE(NULLIF(?, ''), designation),
                department_id = COALESCE(NULLIF(?, 0), department_id),
                employment_type = COALESCE(NULLIF(?, ''), employment_type)
            WHERE id = ?
        ")->execute([$enableLogin, $newDesig, $newDeptId, $newEmpType, $empId]);

        $pdo->prepare("
            INSERT INTO hr_employee_profiles (employee_id, employment_status, exit_date, offboarded_at)
            VALUES (?, 'active', NULL, NULL)
            ON DUPLICATE KEY UPDATE
                employment_status = 'active',
                exit_date = NULL,
                offboarded_at = NULL,
                employment_type = COALESCE(NULLIF(?, ''), employment_type)
        ")->execute([$empId, $newEmpType]);

        dpLogEmployeeHistory(
            $pdo,
            $empId,
            'rehired',
            $rehireDate,
            'Rehired to Active Staff',
            'Ex-Employee',
            $newDesig ?: ($tRow['designation'] ?: 'Active'),
            $rehireRemarks,
            0,
            $currentUserId
        );

        dpLogSecurityAudit($pdo, $currentUserId, 'employee_rehired', 'employee', $empId, "RehireDate={$rehireDate}");

        echo json_encode([
            'success' => true,
            'message' => "{$tRow['name']} has been rehired back into Active Staff with full previous history preserved."
        ]);
        break;

    case 'issue_letter':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can generate official HR letters.']);
            exit;
        }
        $empId = (int)($data['employee_id'] ?? 0);
        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        $letterType = trim($data['letter_type'] ?? 'experience');
        if (!in_array($letterType, ['experience', 'internship', 'relieving'], true)) $letterType = 'experience';

        $issueDate = !empty($data['issue_date']) ? trim($data['issue_date']) : date('Y-m-d');
        $joiningDate = !empty($data['joining_date']) ? trim($data['joining_date']) : null;
        $exitDate = !empty($data['exit_date']) ? trim($data['exit_date']) : null;
        $designationSummary = trim($data['designation_summary'] ?? '');
        $departmentName = trim($data['department_name'] ?? '');
        $conductRemark = trim($data['conduct_remark'] ?? '');
        $signatoryName = trim($data['signatory_name'] ?? '') ?: ($currentUserObj['name'] ?? 'Director HR');
        $signatoryTitle = trim($data['signatory_title'] ?? '') ?: ($currentUserObj['designation'] ?: 'Director HR / Legal');

        $typePrefix = $letterType === 'internship' ? 'INT' : ($letterType === 'relieving' ? 'REL' : 'EXP');
        $yearStr = date('Y', strtotime($issueDate) ?: time());
        $stmtSeq = $pdo->prepare("SELECT COUNT(*) FROM hr_employee_letters WHERE letter_type = ? AND YEAR(issue_date) = ?");
        $stmtSeq->execute([$letterType, $yearStr]);
        $nextSeq = (int)$stmtSeq->fetchColumn() + 1;
        $refNo = sprintf('DP/HR/%s/%s/%03d', $typePrefix, $yearStr, $nextSeq);

        $stmtInsL = $pdo->prepare("
            INSERT INTO hr_employee_letters
                (employee_id, letter_type, ref_no, issue_date, joining_date, exit_date, designation_summary, department_name, conduct_remark, signatory_name, signatory_title, issued_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtInsL->execute([
            $empId, $letterType, $refNo, $issueDate, $joiningDate, $exitDate,
            $designationSummary, $departmentName, $conductRemark,
            $signatoryName, $signatoryTitle, $currentUserId
        ]);
        $letterId = (int)$pdo->lastInsertId();

        $stmtFetchL = $pdo->prepare("SELECT l.*, ib.name as issued_by_name FROM hr_employee_letters l LEFT JOIN employees ib ON l.issued_by = ib.id WHERE l.id = ?");
        $stmtFetchL->execute([$letterId]);
        $savedLetter = $stmtFetchL->fetch(PDO::FETCH_ASSOC);

        dpLogSecurityAudit($pdo, $currentUserId, 'letter_issued', 'employee', $empId, "Type={$letterType}, Ref={$refNo}");

        echo json_encode([
            'success' => true,
            'message' => "Official letter generated ({$refNo}).",
            'letter' => $savedLetter
        ]);
        break;

    case 'delete_letter':
        if (!$canManageSalary) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only HR or Super Admin can delete letter records.']);
            exit;
        }
        $letterId = (int)($data['id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        if (!$letterId || !$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid letter ID.']);
            exit;
        }
        $pdo->prepare("DELETE FROM hr_employee_letters WHERE id = ? AND employee_id = ?")->execute([$letterId, $empId]);
        echo json_encode(['success' => true, 'message' => 'Letter record deleted.']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
