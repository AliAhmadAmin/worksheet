<?php
/**
 * HR Management API
 * Handles Leave Applications, Approvals, Staff HR Profiles, and Automated Monthly Payroll
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/shift_late_helper.php';

$pdo = getDbConnection();
$dpAuthUser = dpRequireApiAuth($pdo);
$action = $_GET['action'] ?? $_POST['action'] ?? '';

$data = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $action = $data['action'] ?? $action;
}

$currentUserId = $_SESSION['user_id'] ?? ($data['employee_id'] ?? 1);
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
$isItAdminApi = ($currentUserRole === 'it_admin');
$currDeptNameLower = strtolower($currentUserObj['department_name'] ?? '');
$isHrDeptApi = !$isItAdminApi && (stripos($currDeptNameLower, 'hr') !== false || stripos($currDeptNameLower, 'human resource') !== false);
$isAdmin = !$isItAdminApi && ($currentUserRole === 'admin' || $currentUserRole === 'super_admin' || $currentUserRole === 'hr' || $isHrDeptApi);
$isHod = !$isAdmin && !$isItAdminApi && ($currentUserRole === 'hod' || $currentUserRole === 'deputy_hod' || stripos($currentUserObj['designation'] ?? '', 'HOD') !== false);
$canManageHr = !$isItAdminApi && ($isAdmin || (!empty($currentUserObj['can_manage_hr']) && !$isHod));
$userDeptId = (int)($currentUserObj['department_id'] ?? 0);

// Release PHP session lock immediately on read endpoints so parallel page API requests never block
if (in_array($action, [
    'get_overview', 'get_leaves', 'get_punch_day_snapshot', 'get_punch_corrections',
    'get_profiles', 'get_profile', 'get_loans', 'get_notices', 'get_fines',
    'get_show_cause_notices', 'get_payroll', 'get_claims'
], true) && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

/**
 * Ensure hr_leaves supports extended leave types (short_leave, half_day, alt_off, swapped_off),
 * fractional days_count (0.25, 0.50), leave_session, and reference_date.
 */
function ensureHrLeavesExtendedSchema(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM hr_leaves LIKE 'leave_type'")->fetch(PDO::FETCH_ASSOC);
        if ($col && stripos($col['Type'] ?? '', 'enum') !== false) {
            $pdo->exec("ALTER TABLE hr_leaves MODIFY COLUMN leave_type VARCHAR(50) DEFAULT 'casual'");
        }
    } catch (Throwable $e) {}
    try {
        $colD = $pdo->query("SHOW COLUMNS FROM hr_leaves LIKE 'days_count'")->fetch(PDO::FETCH_ASSOC);
        if ($colD && stripos($colD['Type'] ?? '', 'decimal(4,1)') !== false) {
            $pdo->exec("ALTER TABLE hr_leaves MODIFY COLUMN days_count DECIMAL(5,2) DEFAULT 1.00");
        }
    } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN leave_session VARCHAR(50) NULL AFTER days_count"); } catch (Throwable $e) {}
    try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN reference_date DATE NULL AFTER leave_session"); } catch (Throwable $e) {}
}

/**
 * Sync an approved HR leave (swapped_off, alt_off, short_leave, half_day) to daily_sheets
 * so Live Shift Roster, Detailed Attendance Report, and Shift Modal stay 100% in sync.
 */
function syncApprovedLeaveToDailySheets(PDO $pdo, array $leave, $actorId) {
    $syncTypes = ['swapped_off', 'alt_off', 'short_leave', 'half_day'];
    $lType = strtolower(trim($leave['leave_type'] ?? ''));
    if (!in_array($lType, $syncTypes, true)) return;

    $empId = (int)($leave['employee_id'] ?? 0);
    $startDate = $leave['start_date'] ?? '';
    $endDate = $leave['end_date'] ?? $startDate;
    if (!$empId || !$startDate) return;

    $labels = [
        'swapped_off' => 'Swapped Weekly Off',
        'alt_off'     => 'Alternate Day Off',
        'short_leave' => 'Short Leave',
        'half_day'    => 'Half Day Leave'
    ];
    $parts = [$labels[$lType]];
    if (!empty($leave['leave_session'])) {
        $parts[] = '(' . trim($leave['leave_session']) . ')';
    }
    if (!empty($leave['reference_date'])) {
        $refVerb = ($lType === 'swapped_off') ? 'with' : 'against';
        $parts[] = "({$refVerb} {$leave['reference_date']})";
    }
    $reasonClean = trim($leave['reason'] ?? '');
    $noteStr = implode(' ', $parts) . ($reasonClean !== '' ? ' — ' . $reasonClean : '');
    if (mb_strlen($noteStr) > 250) {
        $noteStr = mb_substr($noteStr, 0, 247) . '...';
    }

    try {
        $curr = new DateTime($startDate);
        $end = new DateTime($endDate ?: $startDate);
        $guard = 0;
        while ($curr <= $end && $guard < 60) {
            $dtStr = $curr->format('Y-m-d');
            $stmtFind = $pdo->prepare("SELECT id FROM daily_sheets WHERE employee_id = ? AND sheet_date = ? LIMIT 1");
            $stmtFind->execute([$empId, $dtStr]);
            $sheetId = $stmtFind->fetchColumn();

            if ($sheetId) {
                // Preserve existing check_in_time / check_out_time (vital for short_leave & half_day)
                $stmtUp = $pdo->prepare("
                    UPDATE daily_sheets
                    SET day_type = ?, holiday_reason = ?, holiday_marked_by = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmtUp->execute([$lType, $noteStr, $actorId ?: null, $sheetId]);
            } else {
                $stmtIn = $pdo->prepare("
                    INSERT INTO daily_sheets (employee_id, sheet_date, day_type, holiday_reason, holiday_marked_by, is_locked)
                    VALUES (?, ?, ?, ?, ?, 0)
                ");
                $stmtIn->execute([$empId, $dtStr, $lType, $noteStr, $actorId ?: null]);
            }

            $curr->modify('+1 day');
            $guard++;
        }
    } catch (Throwable $e) {
        error_log('[HR Leave->Attendance Sync] ' . $e->getMessage());
    }
}

/**
 * Revert daily_sheets day_type back to working when a synced leave is rejected, cancelled, or deleted.
 */
function revertLeaveFromDailySheets(PDO $pdo, array $leave) {
    $syncTypes = ['swapped_off', 'alt_off', 'short_leave', 'half_day'];
    $lType = strtolower(trim($leave['leave_type'] ?? ''));
    if (!in_array($lType, $syncTypes, true)) return;

    $empId = (int)($leave['employee_id'] ?? 0);
    $startDate = $leave['start_date'] ?? '';
    $endDate = $leave['end_date'] ?? $startDate;
    if (!$empId || !$startDate) return;

    try {
        $stmt = $pdo->prepare("
            UPDATE daily_sheets
            SET day_type = 'working', holiday_reason = NULL, holiday_marked_by = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE employee_id = ?
              AND sheet_date BETWEEN ? AND ?
              AND day_type = ?
        ");
        $stmt->execute([$empId, $startDate, $endDate ?: $startDate, $lType]);
    } catch (Throwable $e) {
        error_log('[HR Leave->Attendance Revert] ' . $e->getMessage());
    }
}

/**
 * Ensure hr_punch_corrections table exists (idempotent runtime safeguard).
 */
function ensureHrPunchCorrectionsTable(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS hr_punch_corrections (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id INT NOT NULL,
                correction_date DATE NOT NULL,
                correction_type VARCHAR(30) DEFAULT 'missed_out',
                requested_in_time VARCHAR(50) NULL,
                requested_out_time VARCHAR(50) NULL,
                existing_in_time VARCHAR(50) NULL,
                existing_out_time VARCHAR(50) NULL,
                reason TEXT NOT NULL,
                status VARCHAR(50) DEFAULT 'pending',
                hod_id INT NULL,
                hod_action_at DATETIME NULL,
                hod_notes TEXT NULL,
                action_by INT NULL,
                action_at DATETIME NULL,
                admin_notes TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
                INDEX idx_punch_emp_date (employee_id, correction_date),
                INDEX idx_punch_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {}
}

/**
 * Normalize a user-supplied time string (e.g. '18:30', '6:30 PM', '06:30 PM') to '06:30 PM'.
 */
function normalizePunchCorrectionTime($rawTime) {
    $raw = trim((string)$rawTime);
    if ($raw === '') return null;
    $ts = strtotime($raw);
    if ($ts === false) return null;
    return date('h:i A', $ts);
}

/**
 * Apply an approved Missed Punch Correction directly into daily_sheets,
 * recalculating duty hours (supporting overnight shifts) and late arrival status.
 */
function applyApprovedPunchCorrectionToSheet(PDO $pdo, array $req, $actorId, $actorName = 'HR') {
    $empId = (int)($req['employee_id'] ?? 0);
    $date = trim($req['correction_date'] ?? '');
    if (!$empId || !$date) return;

    $reqIn = normalizePunchCorrectionTime($req['requested_in_time'] ?? '');
    $reqOut = normalizePunchCorrectionTime($req['requested_out_time'] ?? '');
    $cType = strtolower(trim($req['correction_type'] ?? 'missed_out'));

    $stmtSheet = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ? LIMIT 1");
    $stmtSheet->execute([$empId, $date]);
    $sheet = $stmtSheet->fetch(PDO::FETCH_ASSOC);

    $finalIn = $sheet ? trim((string)($sheet['check_in_time'] ?? '')) : '';
    $finalOut = $sheet ? trim((string)($sheet['check_out_time'] ?? '')) : '';

    if ($reqIn && in_array($cType, ['missed_in', 'both', 'time_adjustment'], true)) {
        $finalIn = $reqIn;
    }
    if ($reqOut && in_array($cType, ['missed_out', 'both', 'time_adjustment'], true)) {
        $finalOut = $reqOut;
    }

    // Compute duty seconds & formatted HH:MM:SS
    $dutySeconds = $sheet ? (int)($sheet['total_duty_seconds'] ?? 0) : 0;
    $dutyFormatted = $sheet ? ($sheet['total_duty_hours'] ?? null) : null;
    if ($finalIn !== '' && $finalOut !== '') {
        $inTs = strtotime($date . ' ' . $finalIn);
        $outTs = strtotime($date . ' ' . $finalOut);
        if ($inTs && $outTs) {
            if ($outTs >= $inTs) {
                $dutySeconds = $outTs - $inTs;
            } else {
                $inH = (int)date('H', $inTs);
                $outH = (int)date('H', $outTs);
                if ($inH >= 11 && $outH < 12) {
                    $dutySeconds = ($outTs + 86400) - $inTs;
                } else {
                    $dutySeconds = 0;
                }
            }
            $h = floor($dutySeconds / 3600);
            $m = floor(($dutySeconds % 3600) / 60);
            $s = $dutySeconds % 60;
            $dutyFormatted = sprintf('%02d:%02d:%02d', $h, $m, $s);
        }
    }

    // Re-evaluate late arrival if check-in exists and helper is loaded
    $isLate = $sheet ? (int)($sheet['is_late'] ?? 0) : 0;
    $lateMinutes = $sheet ? (int)($sheet['late_minutes'] ?? 0) : 0;
    $effShift = $sheet ? ($sheet['effective_shift_timing'] ?? null) : null;
    if ($finalIn !== '' && function_exists('resolveEffectiveShiftAndLate')) {
        try {
            $lateInfo = resolveEffectiveShiftAndLate($pdo, $empId, $date, $finalIn);
            if ($lateInfo) {
                $isLate = (int)$lateInfo['is_late'];
                $lateMinutes = (int)$lateInfo['late_minutes'];
                $effShift = $lateInfo['effective_shift_timing'];
            }
        } catch (Throwable $e) {}
    }

    $isLocked = ($finalOut !== '') ? 1 : ($sheet ? (int)($sheet['is_locked'] ?? 0) : 0);
    $auditNote = "[Punch Correction #" . (int)($req['id'] ?? 0) . " Approved by {$actorName}] "
        . ($finalIn !== '' ? "In: {$finalIn}" : '')
        . ($finalIn !== '' && $finalOut !== '' ? ' | ' : '')
        . ($finalOut !== '' ? "Out: {$finalOut}" : '');

    if ($sheet) {
        $stmtUp = $pdo->prepare("
            UPDATE daily_sheets
            SET check_in_time = ?,
                check_out_time = ?,
                total_duty_hours = ?,
                total_duty_seconds = ?,
                is_late = ?,
                late_minutes = ?,
                effective_shift_timing = ?,
                is_locked = ?,
                locked_at = IF(? = 1, COALESCE(locked_at, CURRENT_TIMESTAMP), locked_at),
                remarks = CONCAT(COALESCE(remarks, ''), IF(remarks IS NULL OR remarks = '', '', '\n'), ?),
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmtUp->execute([
            $finalIn !== '' ? $finalIn : null,
            $finalOut !== '' ? $finalOut : null,
            $dutyFormatted,
            $dutySeconds,
            $isLate,
            $lateMinutes,
            $effShift,
            $isLocked,
            $isLocked,
            $auditNote,
            $sheet['id']
        ]);
    } else {
        $stmtIn = $pdo->prepare("
            INSERT INTO daily_sheets
                (employee_id, sheet_date, check_in_time, check_out_time, total_duty_hours, total_duty_seconds,
                 is_late, late_minutes, effective_shift_timing, day_type, is_locked, locked_at, remarks)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, 'working', ?, IF(? = 1, CURRENT_TIMESTAMP, NULL), ?)
        ");
        $stmtIn->execute([
            $empId,
            $date,
            $finalIn !== '' ? $finalIn : null,
            $finalOut !== '' ? $finalOut : null,
            $dutyFormatted,
            $dutySeconds,
            $isLate,
            $lateMinutes,
            $effShift,
            $isLocked,
            $isLocked,
            $auditNote
        ]);
    }
}

/**
 * Self-healing auto-sync for Advance Salary & Loans against Payroll disbursement cycles.
 * Salaries for month M are transferred around the 7th–10th of month M+1:
 *  - On day 1–10 of month C, payroll month (C - 1) is still pending transfer; months <= (C - 2) are settled.
 *  - On day 11+ of month C, payroll month (C - 1) has been disbursed; months <= (C - 1) are settled.
 * Also honors any explicitly paid month in hr_payroll immediately.
 */
function autoSyncLoansWithPayrollCycle(PDO $pdo) {
    static $synced = false;
    if ($synced) return;
    $synced = true;

    try {
        $stmtActive = $pdo->query("
            SELECT id, employee_id, request_type, amount, repayment_months, monthly_deduction, deduction_start_month, paid_amount, status
            FROM hr_loans
            WHERE status IN ('approved', 'active')
        ");
        $activeLoans = $stmtActive ? $stmtActive->fetchAll(PDO::FETCH_ASSOC) : [];
        if (empty($activeLoans)) return;

        // Fetch explicitly paid payroll months keyed by employee_id
        $paidMonthsByEmp = [];
        try {
            $stmtPaidPay = $pdo->query("SELECT employee_id, salary_month FROM hr_payroll WHERE payment_status = 'paid'");
            foreach ($stmtPaidPay->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                $paidMonthsByEmp[(int)$pr['employee_id']][$pr['salary_month']] = true;
            }
        } catch (Throwable $e) {}

        // Latest calendar payroll month already disbursed (salaries transfer ~7th–10th of following month)
        $todayDay = (int)date('j');
        $firstOfThisMonth = date('Y-m-01');
        $latestSettledMonth = ($todayDay <= 10)
            ? date('Y-m', strtotime($firstOfThisMonth . ' -2 months'))
            : date('Y-m', strtotime($firstOfThisMonth . ' -1 month'));

        $stmtUpd = $pdo->prepare("UPDATE hr_loans SET paid_amount = ?, status = ? WHERE id = ?");

        foreach ($activeLoans as $ln) {
            $startMonth = trim($ln['deduction_start_month'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}$/', $startMonth)) continue;

            $totalAmt = (float)($ln['amount'] ?? 0);
            $months = max(1, (int)($ln['repayment_months'] ?? 1));
            $monthlyDed = (float)($ln['monthly_deduction'] ?? ($totalAmt / $months));
            $currPaid = (float)($ln['paid_amount'] ?? 0);
            $empId = (int)$ln['employee_id'];

            $settledMonths = 0;
            for ($i = 0; $i < $months; $i++) {
                $schedMonth = date('Y-m', strtotime($startMonth . '-01 +' . $i . ' months'));
                $isPaidInPayroll = !empty($paidMonthsByEmp[$empId][$schedMonth]);
                $isPastDisbursement = ($schedMonth <= $latestSettledMonth);
                if ($isPaidInPayroll || $isPastDisbursement) {
                    $settledMonths++;
                }
            }

            if ($settledMonths <= 0) continue;

            $computedPaid = ($settledMonths >= $months) ? $totalAmt : min($totalAmt, round($settledMonths * $monthlyDed, 2));
            $newPaid = max($currPaid, $computedPaid);
            $newStatus = ($newPaid >= ($totalAmt - 0.01)) ? 'repaid' : 'approved';

            if ($newStatus !== $ln['status'] || abs($newPaid - $currPaid) >= 0.01) {
                $stmtUpd->execute([round($newPaid, 2), $newStatus, (int)$ln['id']]);
            }
        }
    } catch (Throwable $e) {
        error_log('[HR AutoSync Loans] ' . $e->getMessage());
    }
}

switch ($action) {
    case 'get_overview':
        autoSyncLoansWithPayrollCycle($pdo);
        $selectedMonth = $_GET['month'] ?? date('Y-m');
        $todayDate = date('Y-m-d');

        // Total Pending Leaves (Awaiting HOD or HR review)
        if ($canManageHr) {
            $stmtPending = $pdo->query("SELECT COUNT(*) FROM hr_leaves WHERE status IN ('pending', 'approved_by_hod')");
            $pendingLeavesCount = (int)$stmtPending->fetchColumn();
        } elseif ($isHod) {
            $stmtPending = $pdo->prepare("
                SELECT COUNT(*) 
                FROM hr_leaves l 
                JOIN employees e ON l.employee_id = e.id 
                WHERE l.status = 'pending' AND e.department_id = ? AND l.employee_id != ?
            ");
            $stmtPending->execute([$userDeptId, $currentUserId]);
            $pendingLeavesCount = (int)$stmtPending->fetchColumn();
        } else {
            $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM hr_leaves WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
            $stmtPending->execute([$currentUserId]);
            $pendingLeavesCount = (int)$stmtPending->fetchColumn();
        }

        // Approved Leaves this month
        $stmtApprovedMonth = $pdo->prepare("SELECT COUNT(*) FROM hr_leaves WHERE status = 'approved' AND (DATE_FORMAT(start_date, '%Y-%m') = ? OR DATE_FORMAT(end_date, '%Y-%m') = ?)");
        $stmtApprovedMonth->execute([$selectedMonth, $selectedMonth]);
        $approvedThisMonthCount = (int)$stmtApprovedMonth->fetchColumn();

        // Active Staff Count
        $stmtActive = $pdo->query("SELECT COUNT(*) FROM employees WHERE is_active = 1");
        $activeStaffCount = (int)$stmtActive->fetchColumn();

        // Today's Checked-In Count & Late Arrivals Count
        $stmtTodayPresent = $pdo->prepare("SELECT COUNT(*) FROM daily_sheets WHERE sheet_date = ? AND (check_in_time IS NOT NULL OR total_duty_seconds > 0)");
        $stmtTodayPresent->execute([$todayDate]);
        $todayPresentCount = (int)$stmtTodayPresent->fetchColumn();

        $todayLateCount = 0;
        try {
            dpBackfillMissingLateCalculations($pdo, $todayDate, $todayDate);
            $stmtTodayLate = $pdo->prepare("SELECT COUNT(*) FROM daily_sheets WHERE sheet_date = ? AND check_in_time IS NOT NULL AND is_late = 1 AND (late_excused = 0 OR late_excused IS NULL)");
            $stmtTodayLate->execute([$todayDate]);
            $todayLateCount = (int)$stmtTodayLate->fetchColumn();
        } catch (Throwable $e) {}

        // Today's Staff On Leave
        $stmtOnLeave = $pdo->prepare("
            SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name
            FROM hr_leaves l
            JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE l.status = 'approved' AND ? BETWEEN l.start_date AND l.end_date
            ORDER BY e.name ASC
        ");
        $stmtOnLeave->execute([$todayDate]);
        $todayOnLeaveStaff = $stmtOnLeave->fetchAll();

        // Pending Leave Applications Queue (Top 6)
        if ($canManageHr) {
            $stmtPendingList = $pdo->query("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_leaves l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod')
                ORDER BY CASE l.status WHEN 'approved_by_hod' THEN 1 WHEN 'pending' THEN 2 ELSE 3 END, l.created_at ASC
                LIMIT 6
            ");
            $pendingLeavesList = $stmtPendingList->fetchAll();
        } elseif ($isHod) {
            $stmtPendingList = $pdo->prepare("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_leaves l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod') AND e.department_id = ?
                ORDER BY CASE l.status WHEN 'pending' THEN 1 WHEN 'approved_by_hod' THEN 2 ELSE 3 END, l.created_at ASC
                LIMIT 6
            ");
            $stmtPendingList->execute([$userDeptId]);
            $pendingLeavesList = $stmtPendingList->fetchAll();
        } else {
            $stmtPendingList = $pdo->prepare("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_leaves l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod') AND l.employee_id = ?
                ORDER BY l.created_at ASC
                LIMIT 6
            ");
            $stmtPendingList->execute([$currentUserId]);
            $pendingLeavesList = $stmtPendingList->fetchAll();
        }

        // Department Headcount Breakdown
        $stmtDeptBreakdown = $pdo->query("
            SELECT COALESCE(d.name, 'Others') as department_name, COUNT(e.id) as staff_count
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            WHERE e.is_active = 1
            GROUP BY d.name
            ORDER BY staff_count DESC
        ");
        $deptBreakdown = $stmtDeptBreakdown->fetchAll();

        // User's own leave balance
        $empId = $currentUserId;
        $stmtProfile = $pdo->prepare("SELECT * FROM hr_employee_profiles WHERE employee_id = ?");
        $stmtProfile->execute([$empId]);
        $profile = $stmtProfile->fetch();

        $annualQuota = $profile['annual_leave_quota'] ?? 14;
        $casualQuota = $profile['casual_leave_quota'] ?? 10;
        $sickQuota = $profile['sick_leave_quota'] ?? 8;

        // Count approved leaves taken this year
        $currentYear = date('Y');
        $stmtTaken = $pdo->prepare("
            SELECT leave_type, SUM(days_count) as total_days 
            FROM hr_leaves 
            WHERE employee_id = ? AND status = 'approved' AND YEAR(start_date) = ?
            GROUP BY leave_type
        ");
        $stmtTaken->execute([$empId, $currentYear]);
        $takenRows = $stmtTaken->fetchAll();
        $takenMap = ['annual' => 0, 'casual' => 0, 'sick' => 0, 'unpaid' => 0, 'other' => 0];
        foreach ($takenRows as $row) {
            $takenMap[$row['leave_type']] = (float)$row['total_days'];
        }

        // Pending Loan Requests
        if ($canManageHr) {
            $stmtPendingLoans = $pdo->query("SELECT COUNT(*) FROM hr_loans WHERE status IN ('pending', 'approved_by_hod')");
            $pendingLoansCount = (int)$stmtPendingLoans->fetchColumn();
        } elseif ($isHod) {
            $stmtPendingLoans = $pdo->prepare("
                SELECT COUNT(*) 
                FROM hr_loans l 
                JOIN employees e ON l.employee_id = e.id 
                WHERE l.status = 'pending' AND e.department_id = ? AND l.employee_id != ?
            ");
            $stmtPendingLoans->execute([$userDeptId, $currentUserId]);
            $pendingLoansCount = (int)$stmtPendingLoans->fetchColumn();
        } else {
            $stmtPendingLoans = $pdo->prepare("SELECT COUNT(*) FROM hr_loans WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
            $stmtPendingLoans->execute([$currentUserId]);
            $pendingLoansCount = (int)$stmtPendingLoans->fetchColumn();
        }

        // Active Approved Loans Total
        $stmtActiveLoans = $pdo->query("SELECT COUNT(*), COALESCE(SUM(amount - paid_amount), 0) as total_balance FROM hr_loans WHERE status = 'approved' AND paid_amount < amount");
        $activeLoanRow = $stmtActiveLoans->fetch() ?: ['COUNT(*)' => 0, 'total_balance' => 0];

        // Active Notices (Top 5)
        $stmtNotices = $pdo->query("
            SELECT n.*, e.name as posted_by_name, e.avatar as posted_by_avatar, d.name as target_department_name
            FROM hr_notices n
            JOIN employees e ON n.posted_by = e.id
            LEFT JOIN departments d ON n.target_department_id = d.id
            WHERE n.is_active = 1
            ORDER BY CASE n.priority WHEN 'urgent' THEN 1 WHEN 'holiday' THEN 2 ELSE 3 END, n.created_at DESC
            LIMIT 5
        ");
        $activeNotices = $stmtNotices->fetchAll();

        // Pending Loan Applications Queue (Top 6)
        if ($canManageHr) {
            $stmtPendingLoansList = $pdo->query("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_loans l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod')
                ORDER BY CASE l.status WHEN 'approved_by_hod' THEN 1 WHEN 'pending' THEN 2 ELSE 3 END, l.created_at ASC
                LIMIT 6
            ");
            $pendingLoansList = $stmtPendingLoansList->fetchAll();
        } elseif ($isHod) {
            $stmtPendingLoansList = $pdo->prepare("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_loans l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod') AND e.department_id = ?
                ORDER BY CASE l.status WHEN 'pending' THEN 1 WHEN 'approved_by_hod' THEN 2 ELSE 3 END, l.created_at ASC
                LIMIT 6
            ");
            $stmtPendingLoansList->execute([$userDeptId]);
            $pendingLoansList = $stmtPendingLoansList->fetchAll();
        } else {
            $stmtPendingLoansList = $pdo->prepare("
                SELECT l.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, h.name as hod_name
                FROM hr_loans l
                JOIN employees e ON l.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN employees h ON l.hod_id = h.id
                WHERE l.status IN ('pending', 'approved_by_hod') AND l.employee_id = ?
                ORDER BY l.created_at ASC
                LIMIT 6
            ");
            $stmtPendingLoansList->execute([$currentUserId]);
            $pendingLoansList = $stmtPendingLoansList->fetchAll();
        }

        // Department Attendance Breakdown for Today
        $stmtDeptAtt = $pdo->prepare("
            SELECT 
                COALESCE(d.id, 0) as department_id,
                COALESCE(d.name, 'General') as department_name,
                COUNT(DISTINCT e.id) as total_staff,
                COUNT(DISTINCT ds.employee_id) as present_staff
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN daily_sheets ds ON e.id = ds.employee_id AND ds.sheet_date = ? AND (ds.check_in_time IS NOT NULL OR ds.total_duty_seconds > 0)
            WHERE e.is_active = 1
            GROUP BY d.id, d.name
            ORDER BY present_staff DESC, total_staff DESC
        ");
        $stmtDeptAtt->execute([$todayDate]);
        $deptAttendanceStats = $stmtDeptAtt->fetchAll();

        // Pending Fuel, Travel & Food Claims (Count + Top 8 List)
        $pendingClaimsCount = 0;
        $pendingClaimsList = [];
        try {
            if ($canManageHr) {
                $pendingClaimsCount = (int)$pdo->query("SELECT COUNT(*) FROM hr_claims WHERE status = 'pending'")->fetchColumn();
                $stmtClaimsList = $pdo->query("
                    SELECT c.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name
                    FROM hr_claims c
                    JOIN employees e ON c.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    WHERE c.status = 'pending'
                    ORDER BY c.claim_date DESC, c.id DESC
                    LIMIT 8
                ");
                $pendingClaimsList = $stmtClaimsList ? $stmtClaimsList->fetchAll() : [];
            } elseif ($isHod) {
                $stmtCC = $pdo->prepare("SELECT COUNT(*) FROM hr_claims c JOIN employees e ON c.employee_id = e.id WHERE c.status = 'pending' AND e.department_id = ?");
                $stmtCC->execute([$userDeptId]);
                $pendingClaimsCount = (int)$stmtCC->fetchColumn();
                $stmtClaimsList = $pdo->prepare("
                    SELECT c.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name
                    FROM hr_claims c
                    JOIN employees e ON c.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    WHERE c.status = 'pending' AND e.department_id = ?
                    ORDER BY c.claim_date DESC, c.id DESC
                    LIMIT 8
                ");
                $stmtClaimsList->execute([$userDeptId]);
                $pendingClaimsList = $stmtClaimsList->fetchAll();
            }
        } catch (Throwable $e) {}

        // Monthly Fines Summary
        $monthFinesCount = 0;
        $monthFinesTotal = 0.0;
        try {
            $stmtMF = $pdo->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total_amt FROM hr_fines WHERE status = 'applied' AND salary_month = ?");
            $stmtMF->execute([date('Y-m')]);
            $mfRow = $stmtMF->fetch() ?: [];
            $monthFinesCount = (int)($mfRow['cnt'] ?? 0);
            $monthFinesTotal = (float)($mfRow['total_amt'] ?? 0);
        } catch (Throwable $e) {}

        // 7-Day Attendance & Punctuality Trend (last 7 calendar days including today)
        $trendStart = date('Y-m-d', strtotime('-6 days'));
        $trendMap = [];
        for ($i = 6; $i >= 0; $i--) {
            $dTs = strtotime("-{$i} days");
            $dKey = date('Y-m-d', $dTs);
            $trendMap[$dKey] = [
                'date' => $dKey,
                'day_label' => ($i === 0) ? 'Today' : date('D', $dTs),
                'short_date' => date('M j', $dTs),
                'on_time' => 0,
                'late' => 0,
                'on_leave' => 0,
                'present' => 0,
                'attendance_pct' => 0
            ];
        }

        try {
            $stmtTrendSheets = $pdo->prepare("
                SELECT sheet_date,
                       COUNT(DISTINCT employee_id) as present_cnt,
                       COUNT(DISTINCT CASE WHEN is_late = 1 AND (late_excused = 0 OR late_excused IS NULL) THEN employee_id END) as late_cnt
                FROM daily_sheets
                WHERE sheet_date BETWEEN ? AND ?
                  AND (check_in_time IS NOT NULL OR total_duty_seconds > 0)
                GROUP BY sheet_date
            ");
            $stmtTrendSheets->execute([$trendStart, $todayDate]);
            foreach ($stmtTrendSheets->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $dk = $tr['sheet_date'];
                if (isset($trendMap[$dk])) {
                    $pCnt = (int)$tr['present_cnt'];
                    $lCnt = min($pCnt, (int)$tr['late_cnt']);
                    $trendMap[$dk]['present'] = $pCnt;
                    $trendMap[$dk]['late'] = $lCnt;
                    $trendMap[$dk]['on_time'] = max(0, $pCnt - $lCnt);
                    $trendMap[$dk]['attendance_pct'] = $activeStaffCount > 0 ? (int)round(($pCnt / $activeStaffCount) * 100) : 0;
                }
            }

            $stmtTrendLeaves = $pdo->prepare("
                SELECT employee_id, start_date, end_date
                FROM hr_leaves
                WHERE status = 'approved'
                  AND end_date >= ?
                  AND start_date <= ?
            ");
            $stmtTrendLeaves->execute([$trendStart, $todayDate]);
            $leaveEmpByDay = [];
            foreach ($stmtTrendLeaves->fetchAll(PDO::FETCH_ASSOC) as $lv) {
                foreach ($trendMap as $dk => $_) {
                    if ($dk >= $lv['start_date'] && $dk <= $lv['end_date']) {
                        $leaveEmpByDay[$dk][(int)$lv['employee_id']] = true;
                    }
                }
            }
            foreach ($leaveEmpByDay as $dk => $emps) {
                $trendMap[$dk]['on_leave'] = count($emps);
            }
        } catch (Throwable $e) {}

        $attendanceTrend7d = array_values($trendMap);

        // Company-wide Approved Leaves taken this month
        $currentMonth = date('Y-m');
        $stmtCompanyLeavesMonth = $pdo->prepare("
            SELECT leave_type, SUM(days_count) as total_days
            FROM hr_leaves
            WHERE status = 'approved' AND (DATE_FORMAT(start_date, '%Y-%m') = ? OR DATE_FORMAT(end_date, '%Y-%m') = ?)
            GROUP BY leave_type
        ");
        $stmtCompanyLeavesMonth->execute([$currentMonth, $currentMonth]);
        $companyMonthLeavesRows = $stmtCompanyLeavesMonth->fetchAll();
        $companyLeaveStats = ['annual' => 0, 'casual' => 0, 'sick' => 0, 'unpaid' => 0, 'other' => 0, 'total_days' => 0];
        foreach ($companyMonthLeavesRows as $row) {
            $companyLeaveStats[$row['leave_type']] = (float)$row['total_days'];
            $companyLeaveStats['total_days'] += (float)$row['total_days'];
        }

        $todayOnLeaveCount = count($todayOnLeaveStaff);
        $todayOnTimeCount = max(0, $todayPresentCount - $todayLateCount);
        $todayAbsentCount = max(0, $activeStaffCount - $todayPresentCount - $todayOnLeaveCount);

        // Pending Missed Punch Corrections (Count + Top 12 List for Unified Approvals Inbox)
        $pendingPunchesCount = 0;
        $pendingPunchesList = [];
        try {
            ensureHrPunchCorrectionsTable($pdo);
            if ($canManageHr) {
                $pendingPunchesCount = (int)$pdo->query("SELECT COUNT(*) FROM hr_punch_corrections WHERE status IN ('pending', 'approved_by_hod')")->fetchColumn();
                $stmtPList = $pdo->query("
                    SELECT pc.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, d.id as department_id, h.name as hod_name
                    FROM hr_punch_corrections pc
                    JOIN employees e ON pc.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    LEFT JOIN employees h ON pc.hod_id = h.id
                    WHERE pc.status IN ('pending', 'approved_by_hod')
                    ORDER BY FIELD(pc.status, 'approved_by_hod', 'pending'), pc.created_at DESC
                    LIMIT 12
                ");
                $pendingPunchesList = $stmtPList->fetchAll(PDO::FETCH_ASSOC);
            } elseif ($isHod) {
                $stmtPCnt = $pdo->prepare("
                    SELECT COUNT(*) FROM hr_punch_corrections pc
                    JOIN employees e ON pc.employee_id = e.id
                    WHERE pc.status = 'pending' AND e.department_id = ? AND pc.employee_id != ?
                ");
                $stmtPCnt->execute([$userDeptId, $currentUserId]);
                $pendingPunchesCount = (int)$stmtPCnt->fetchColumn();

                $stmtPList = $pdo->prepare("
                    SELECT pc.*, e.name as employee_name, e.designation, e.avatar, d.name as department_name, d.id as department_id, h.name as hod_name
                    FROM hr_punch_corrections pc
                    JOIN employees e ON pc.employee_id = e.id
                    LEFT JOIN departments d ON e.department_id = d.id
                    LEFT JOIN employees h ON pc.hod_id = h.id
                    WHERE pc.status IN ('pending', 'approved_by_hod') AND (e.department_id = ? OR pc.employee_id = ?)
                    ORDER BY pc.created_at DESC
                    LIMIT 12
                ");
                $stmtPList->execute([$userDeptId, $currentUserId]);
                $pendingPunchesList = $stmtPList->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmtPCnt = $pdo->prepare("SELECT COUNT(*) FROM hr_punch_corrections WHERE status IN ('pending', 'approved_by_hod') AND employee_id = ?");
                $stmtPCnt->execute([$currentUserId]);
                $pendingPunchesCount = (int)$stmtPCnt->fetchColumn();
            }
        } catch (Throwable $e) {
            $pendingPunchesCount = 0;
            $pendingPunchesList = [];
        }

        // 5b. Operations & Media Pulse (TV handovers, active productions, and open tasks)
        $opsPulse = [
            'newsroom_pending' => 0,
            'programming_pending' => 0,
            'fresh_programs_active' => 0,
            'open_tasks' => 0,
            'media_queue_total' => 0
        ];
        try {
            $isSuperAdminOps = in_array($currentUserRole, ['super_admin', 'admin'], true);
            $isHodRoleOps = in_array($currentUserRole, ['hod', 'deputy_hod'], true);
            $isDigitalDeptOps = (stripos($currDeptNameLower, 'digital') !== false);
            $canViewAllHandoversOps = $isSuperAdminOps || $isHodRoleOps || $isDigitalDeptOps || $canManageHr || in_array($currentUserRole, ['manager', 'shift_supervisor', 'team_lead'], true);

            $countPendingDispatches = function (string $table) use ($pdo, $canViewAllHandoversOps, $currentUserId) {
                $whereScope = $canViewAllHandoversOps ? '' : ' AND sender_id = ?';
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
                if ($canViewAllHandoversOps) {
                    return (int)$pdo->query($sql)->fetchColumn();
                }
                $st = $pdo->prepare($sql);
                $st->execute([$currentUserId]);
                return (int)$st->fetchColumn();
            };

            try { $opsPulse['newsroom_pending'] = $countPendingDispatches('newsroom_dispatches'); } catch (Throwable $e) {}
            try { $opsPulse['programming_pending'] = $countPendingDispatches('programming_dispatches'); } catch (Throwable $e) {}
            $opsPulse['media_queue_total'] = $opsPulse['newsroom_pending'] + $opsPulse['programming_pending'];

            try {
                $fpWhere = [
                    "COALESCE(p.is_locked, 0) = 0",
                    "COALESCE(p.status, 'pending') != 'completed'",
                    "(SELECT COUNT(*) FROM program_stage_progress s WHERE s.program_id = p.id AND s.status IN ('done', 'approved')) < 13"
                ];
                $fpParams = [];
                if (!$isSuperAdminOps && !$isHodRoleOps && !$canManageHr) {
                    $fpWhere[] = "(p.anchor_id = ? OR p.producer_id = ? OR p.cameraman_id = ? OR p.id IN (SELECT program_id FROM digital_program_editors WHERE employee_id = ?))";
                    array_push($fpParams, $currentUserId, $currentUserId, $currentUserId, $currentUserId);
                }
                $stmtFp = $pdo->prepare("SELECT COUNT(*) FROM digital_fresh_programs p WHERE " . implode(' AND ', $fpWhere));
                $stmtFp->execute($fpParams);
                $opsPulse['fresh_programs_active'] = (int)$stmtFp->fetchColumn();
            } catch (Throwable $e) {}

            try {
                $canAssignOps = $isSuperAdminOps || $isHodRoleOps || !empty($currentUserObj['can_assign_tasks']);
                $canEditOps = $isSuperAdminOps || $isHodRoleOps || !empty($currentUserObj['can_edit_tasks']);
                $tWhere = "COALESCE(t.status, 'pending') != 'completed'";
                $tParams = [];
                if ($canAssignOps || $canEditOps) {
                    if (!$isSuperAdminOps) {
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
                $stmtTasks = $pdo->prepare("SELECT COUNT(*) FROM tasks t LEFT JOIN employees e ON t.assigned_to = e.id WHERE {$tWhere}");
                $stmtTasks->execute($tParams);
                $opsPulse['open_tasks'] = (int)$stmtTasks->fetchColumn();
            } catch (Throwable $e) {}
        } catch (Throwable $e) {}

        $pendingApprovalsTotal = $pendingLeavesCount + $pendingLoansCount + $pendingClaimsCount + $pendingPunchesCount;

        echo json_encode([
            'success' => true,
            'overview' => [
                'pending_leaves' => $pendingLeavesCount,
                'approved_this_month' => $approvedThisMonthCount,
                'pending_loans' => $pendingLoansCount,
                'pending_claims' => $pendingClaimsCount,
                'pending_punch_corrections' => $pendingPunchesCount,
                'pending_approvals_total' => $pendingApprovalsTotal,
                'ops_pulse' => $opsPulse,
                'active_loans_count' => (int)$activeLoanRow['COUNT(*)'],
                'active_loans_balance' => (float)$activeLoanRow['total_balance'],
                'month_fines_count' => $monthFinesCount,
                'month_fines_total' => $monthFinesTotal,
                'active_staff' => $activeStaffCount,
                'today_present_count' => $todayPresentCount,
                'today_on_time_count' => $todayOnTimeCount,
                'today_late_count' => $todayLateCount,
                'today_absent_count' => $todayAbsentCount,
                'today_on_leave_count' => $todayOnLeaveCount,
                'today_on_leave_staff' => $todayOnLeaveStaff,
                'attendance_trend_7d' => $attendanceTrend7d,
                'pending_leaves_list' => $pendingLeavesList,
                'pending_loans_list' => $pendingLoansList,
                'pending_claims_list' => $pendingClaimsList,
                'pending_punch_corrections_list' => $pendingPunchesList,
                'active_notices' => $activeNotices,
                'department_breakdown' => $deptBreakdown,
                'department_attendance_stats' => $deptAttendanceStats,
                'company_leave_stats' => $companyLeaveStats,
                'current_month_name' => date('F Y'),
                'user_leave_balance' => [
                    'annual_total' => $annualQuota,
                    'annual_taken' => $takenMap['annual'],
                    'annual_remaining' => max(0, $annualQuota - $takenMap['annual']),
                    'casual_total' => $casualQuota,
                    'casual_taken' => $takenMap['casual'],
                    'casual_remaining' => max(0, $casualQuota - $takenMap['casual']),
                    'sick_total' => $sickQuota,
                    'sick_taken' => $takenMap['sick'],
                    'sick_remaining' => max(0, $sickQuota - $takenMap['sick']),
                    'unpaid_taken' => $takenMap['unpaid']
                ]
            ]
        ]);
        break;

    case 'get_leaves':
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? null;
        $typeFilter = $_GET['leave_type'] ?? null;
        $dateFrom = !empty($_GET['date_from']) ? $_GET['date_from'] : null;
        $dateTo = !empty($_GET['date_to']) ? $_GET['date_to'] : null;

        $sql = "
            SELECT l.*, 
                   e.name as employee_name, 
                   e.designation as employee_designation,
                   e.avatar as employee_avatar,
                   d.name as department_name,
                   d.id as department_id,
                   a.name as action_by_name,
                   h.name as hod_name
            FROM hr_leaves l
            JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees a ON l.action_by = a.id
            LEFT JOIN employees h ON l.hod_id = h.id
            WHERE 1=1
        ";
        $params = [];

        if ($canManageHr) {
            // HR can see all or filter by specific employee
            if ($empFilter) {
                $sql .= " AND l.employee_id = ?";
                $params[] = $empFilter;
            }
        } elseif ($isHod) {
            // HOD can see leaves from their department OR their own leaves
            if ($empFilter) {
                $sql .= " AND l.employee_id = ? AND (e.department_id = ? OR l.employee_id = ?)";
                $params[] = $empFilter;
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            } else {
                $sql .= " AND (e.department_id = ? OR l.employee_id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } else {
            // Regular employee can only see their own leaves
            $sql .= " AND l.employee_id = ?";
            $params[] = $currentUserId;
        }

        if ($statusFilter && $statusFilter !== 'all') {
            $sql .= " AND l.status = ?";
            $params[] = $statusFilter;
        }

        if ($typeFilter && $typeFilter !== 'all') {
            $sql .= " AND l.leave_type = ?";
            $params[] = $typeFilter;
        }

        if ($dateFrom) {
            $sql .= " AND (l.end_date >= ? OR l.start_date >= ?)";
            $params[] = $dateFrom;
            $params[] = $dateFrom;
        }

        if ($dateTo) {
            $sql .= " AND (l.start_date <= ? OR l.end_date <= ?)";
            $params[] = $dateTo;
            $params[] = $dateTo;
        }

        $sql .= " ORDER BY CASE l.status WHEN 'pending' THEN 1 WHEN 'approved_by_hod' THEN 2 WHEN 'approved' THEN 3 ELSE 4 END, l.start_date DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $leaves = $stmt->fetchAll();

        echo json_encode([
            'success' => true, 
            'leaves' => $leaves,
            'current_user' => [
                'id' => $currentUserId,
                'role' => $currentUserRole,
                'is_hod' => $isHod,
                'can_manage_hr' => $canManageHr,
                'department_id' => $userDeptId
            ]
        ]);
        break;

    case 'apply_leave':
        ensureHrLeavesExtendedSchema($pdo);
        $empId = $canManageHr ? (int)($data['employee_id'] ?? $currentUserId) : $currentUserId;
        $allowedTypes = ['casual', 'sick', 'annual', 'short_leave', 'half_day', 'alt_off', 'swapped_off', 'unpaid', 'other'];
        $rawType = strtolower(trim($data['leave_type'] ?? 'casual'));
        $leaveType = in_array($rawType, $allowedTypes, true) ? $rawType : 'casual';
        $startDate = trim($data['start_date'] ?? '');
        $endDate = trim($data['end_date'] ?? $startDate);
        $leaveSession = trim($data['leave_session'] ?? '') ?: null;
        $referenceDate = trim($data['reference_date'] ?? '') ?: null;
        $reason = trim($data['reason'] ?? '');

        if (!$startDate) {
            echo json_encode(['success' => false, 'message' => 'Start date is required.']);
            exit;
        }
        if (!$reason) {
            echo json_encode(['success' => false, 'message' => 'Reason for leave is required.']);
            exit;
        }

        // Single-day partial leave types always lock end_date to start_date
        if (in_array($leaveType, ['short_leave', 'half_day'], true)) {
            $endDate = $startDate;
        }

        // Calculate days
        $startDt = new DateTime($startDate);
        $endDt = new DateTime($endDate);
        if ($endDt < $startDt) {
            echo json_encode(['success' => false, 'message' => 'End date cannot be before start date.']);
            exit;
        }

        if ($leaveType === 'short_leave') {
            $daysCount = 0.25;
        } elseif ($leaveType === 'half_day') {
            $daysCount = 0.50;
        } else {
            $interval = $startDt->diff($endDt);
            $daysCount = (float)($interval->days + 1);
        }

        // Validate reference_date format if provided
        if ($referenceDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $referenceDate)) {
            $referenceDate = null;
        }

        $initialStatus = ($canManageHr && isset($data['auto_approve']) && $data['auto_approve']) ? 'approved' : 'pending';
        $actionBy = ($initialStatus === 'approved') ? $currentUserId : null;
        $actionAt = ($initialStatus === 'approved') ? date('Y-m-d H:i:s') : null;

        $stmt = $pdo->prepare("
            INSERT INTO hr_leaves (employee_id, leave_type, start_date, end_date, days_count, leave_session, reference_date, reason, status, action_by, action_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$empId, $leaveType, $startDate, $endDate, $daysCount, $leaveSession, $referenceDate, $reason, $initialStatus, $actionBy, $actionAt]);

        if ($initialStatus === 'approved') {
            syncApprovedLeaveToDailySheets($pdo, [
                'employee_id' => $empId,
                'leave_type' => $leaveType,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'leave_session' => $leaveSession,
                'reference_date' => $referenceDate,
                'reason' => $reason
            ], $currentUserId);
        }

        $syncedMsg = ($initialStatus === 'approved' && in_array($leaveType, ['swapped_off', 'alt_off', 'short_leave', 'half_day'], true))
            ? ' & synced to Attendance!'
            : '.';

        echo json_encode([
            'success' => true,
            'message' => ($initialStatus === 'approved')
                ? "Leave recorded and approved successfully{$syncedMsg}"
                : 'Leave application submitted successfully. Forwarded to HOD for initial approval.'
        ]);
        break;

    case 'update_leave_status':
        ensureHrLeavesExtendedSchema($pdo);
        $leaveId = (int)($data['leave_id'] ?? 0);
        $targetStatus = $data['status'] ?? '';
        $notes = trim($data['admin_notes'] ?? ($data['hod_notes'] ?? ''));

        if (!$leaveId) {
            echo json_encode(['success' => false, 'message' => 'Leave application ID is required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("
            SELECT l.*, e.department_id, e.name as employee_name 
            FROM hr_leaves l 
            JOIN employees e ON l.employee_id = e.id 
            WHERE l.id = ?
        ");
        $stmtCheck->execute([$leaveId]);
        $leave = $stmtCheck->fetch();

        if (!$leave) {
            echo json_encode(['success' => false, 'message' => 'Leave record not found.']);
            exit;
        }

        $isDeptHod = ($isHod && (int)$leave['department_id'] === $userDeptId);

        if (!$canManageHr && !$isDeptHod) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to approve/reject this leave.']);
            exit;
        }

        // HOD Approval Workflow
        if ($targetStatus === 'approved_by_hod') {
            if (!$isDeptHod && !$canManageHr) {
                echo json_encode(['success' => false, 'message' => 'Only Department HOD can endorse this initial approval.']);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE hr_leaves 
                SET status = 'approved_by_hod', hod_id = ?, hod_action_at = NOW(), hod_notes = ? 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $leaveId]);

            echo json_encode([
                'success' => true, 
                'message' => "Leave approved by HOD. Forwarded to HR for final approval.",
                'status' => 'approved_by_hod'
            ]);
            break;
        }

        // HR Final Approval
        if ($targetStatus === 'approved') {
            if (!$canManageHr) {
                echo json_encode(['success' => false, 'message' => 'Access Denied: Only HR Department can grant final leave approval.']);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE hr_leaves 
                SET status = 'approved', action_by = ?, action_at = NOW(), admin_notes = COALESCE(NULLIF(?, ''), admin_notes) 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $leaveId]);

            syncApprovedLeaveToDailySheets($pdo, $leave, $currentUserId);

            echo json_encode([
                'success' => true, 
                'message' => "Leave application granted final approval by HR & synced to Attendance.",
                'status' => 'approved'
            ]);
            break;
        }

        // Rejection by HOD or HR
        if ($targetStatus === 'rejected') {
            if ($isDeptHod && !$canManageHr) {
                // HOD rejection
                $stmt = $pdo->prepare("
                    UPDATE hr_leaves 
                    SET status = 'rejected', hod_id = ?, hod_action_at = NOW(), hod_notes = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$currentUserId, $notes, $leaveId]);
                $msg = "Leave application rejected by HOD.";
            } else {
                // HR rejection
                $stmt = $pdo->prepare("
                    UPDATE hr_leaves 
                    SET status = 'rejected', action_by = ?, action_at = NOW(), admin_notes = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$currentUserId, $notes, $leaveId]);
                $msg = "Leave application rejected by HR.";
            }

            if (($leave['status'] ?? '') === 'approved') {
                revertLeaveFromDailySheets($pdo, $leave);
            }

            echo json_encode(['success' => true, 'message' => $msg, 'status' => 'rejected']);
            break;
        }

        // Fallback for resetting / cancelling
        if (in_array($targetStatus, ['pending', 'cancelled'])) {
            if (!$canManageHr && $leave['employee_id'] != $currentUserId) {
                echo json_encode(['success' => false, 'message' => 'Access denied.']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE hr_leaves SET status = ?, admin_notes = ? WHERE id = ?");
            $stmt->execute([$targetStatus, $notes, $leaveId]);
            if (($leave['status'] ?? '') === 'approved') {
                revertLeaveFromDailySheets($pdo, $leave);
            }
            echo json_encode(['success' => true, 'message' => "Leave marked as {$targetStatus}."]);
            break;
        }

        echo json_encode(['success' => false, 'message' => 'Invalid status provided.']);
        break;

    case 'delete_leave':
        $leaveId = (int)($data['leave_id'] ?? 0);
        
        $stmtCheck = $pdo->prepare("SELECT * FROM hr_leaves WHERE id = ?");
        $stmtCheck->execute([$leaveId]);
        $leave = $stmtCheck->fetch();

        if (!$leave) {
            echo json_encode(['success' => false, 'message' => 'Leave record not found.']);
            exit;
        }

        if (!$canManageHr && $leave['employee_id'] != $currentUserId) {
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }

        if (!$canManageHr && !in_array($leave['status'], ['pending', 'approved_by_hod'])) {
            echo json_encode(['success' => false, 'message' => 'Only pending leave applications can be cancelled.']);
            exit;
        }

        $stmtDel = $pdo->prepare("DELETE FROM hr_leaves WHERE id = ?");
        $stmtDel->execute([$leaveId]);

        if (($leave['status'] ?? '') === 'approved') {
            revertLeaveFromDailySheets($pdo, $leave);
        }

        echo json_encode(['success' => true, 'message' => 'Leave application removed successfully.']);
        break;

    // ================= MISSED PUNCH & ATTENDANCE CORRECTION REQUESTS =================
    case 'get_punch_day_snapshot':
        $empId = $canManageHr ? (int)($_GET['employee_id'] ?? $currentUserId) : $currentUserId;
        $date = trim($_GET['date'] ?? date('Y-m-d'));
        $stmtSnap = $pdo->prepare("
            SELECT id, sheet_date, check_in_time, check_out_time, total_duty_hours, day_type, is_locked, biometric_in_time, biometric_out_time
            FROM daily_sheets
            WHERE employee_id = ? AND sheet_date = ?
            LIMIT 1
        ");
        $stmtSnap->execute([$empId, $date]);
        $snap = $stmtSnap->fetch(PDO::FETCH_ASSOC) ?: null;
        echo json_encode(['success' => true, 'snapshot' => $snap]);
        break;

    case 'get_punch_corrections':
        ensureHrPunchCorrectionsTable($pdo);
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? null;
        $typeFilter = $_GET['correction_type'] ?? null;
        $dateFrom = !empty($_GET['date_from']) ? $_GET['date_from'] : null;
        $dateTo = !empty($_GET['date_to']) ? $_GET['date_to'] : null;

        $sql = "
            SELECT pc.*,
                   e.name as employee_name,
                   COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                   e.designation as employee_designation,
                   e.avatar as employee_avatar,
                   d.name as department_name,
                   d.id as department_id,
                   a.name as action_by_name,
                   h.name as hod_name
            FROM hr_punch_corrections pc
            JOIN employees e ON pc.employee_id = e.id
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees a ON pc.action_by = a.id
            LEFT JOIN employees h ON pc.hod_id = h.id
            WHERE 1=1
        ";
        $params = [];

        if ($canManageHr) {
            if ($empFilter) {
                $sql .= " AND pc.employee_id = ?";
                $params[] = $empFilter;
            }
        } elseif ($isHod) {
            if ($empFilter) {
                $sql .= " AND pc.employee_id = ? AND (e.department_id = ? OR pc.employee_id = ?)";
                $params[] = $empFilter;
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            } else {
                $sql .= " AND (e.department_id = ? OR pc.employee_id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } else {
            $sql .= " AND pc.employee_id = ?";
            $params[] = $currentUserId;
        }

        if ($statusFilter && $statusFilter !== 'all') {
            $sql .= " AND pc.status = ?";
            $params[] = $statusFilter;
        }
        if ($typeFilter && $typeFilter !== 'all') {
            $sql .= " AND pc.correction_type = ?";
            $params[] = $typeFilter;
        }
        if ($dateFrom) {
            $sql .= " AND pc.correction_date >= ?";
            $params[] = $dateFrom;
        }
        if ($dateTo) {
            $sql .= " AND pc.correction_date <= ?";
            $params[] = $dateTo;
        }

        $sql .= " ORDER BY CASE pc.status WHEN 'pending' THEN 1 WHEN 'approved_by_hod' THEN 2 WHEN 'approved' THEN 3 ELSE 4 END, pc.correction_date DESC, pc.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'corrections' => $rows,
            'current_user' => [
                'id' => $currentUserId,
                'role' => $currentUserRole,
                'is_hod' => $isHod,
                'can_manage_hr' => $canManageHr,
                'department_id' => $userDeptId
            ]
        ]);
        break;

    case 'apply_punch_correction':
        ensureHrPunchCorrectionsTable($pdo);
        $empId = $canManageHr ? (int)($data['employee_id'] ?? $currentUserId) : $currentUserId;
        $corrDate = trim($data['correction_date'] ?? '');
        $allowedTypes = ['missed_out', 'missed_in', 'both', 'time_adjustment'];
        $rawType = strtolower(trim($data['correction_type'] ?? 'missed_out'));
        $corrType = in_array($rawType, $allowedTypes, true) ? $rawType : 'missed_out';
        $reqIn = normalizePunchCorrectionTime($data['requested_in_time'] ?? '');
        $reqOut = normalizePunchCorrectionTime($data['requested_out_time'] ?? '');
        $reason = trim($data['reason'] ?? '');

        if (!$corrDate || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $corrDate)) {
            echo json_encode(['success' => false, 'message' => 'Valid attendance date is required.']);
            exit;
        }
        if ($corrDate > date('Y-m-d')) {
            echo json_encode(['success' => false, 'message' => 'Cannot request punch correction for a future date.']);
            exit;
        }
        if ($corrType === 'missed_out' && !$reqOut) {
            echo json_encode(['success' => false, 'message' => 'Please enter the requested Check-Out time.']);
            exit;
        }
        if ($corrType === 'missed_in' && !$reqIn) {
            echo json_encode(['success' => false, 'message' => 'Please enter the requested Check-In time.']);
            exit;
        }
        if ($corrType === 'both' && (!$reqIn || !$reqOut)) {
            echo json_encode(['success' => false, 'message' => 'Please enter both Check-In and Check-Out times.']);
            exit;
        }
        if ($corrType === 'time_adjustment' && !$reqIn && !$reqOut) {
            echo json_encode(['success' => false, 'message' => 'Please enter at least one corrected time (Check-In or Check-Out).']);
            exit;
        }
        if (!$reason) {
            echo json_encode(['success' => false, 'message' => 'Please provide a brief reason for the missed punch.']);
            exit;
        }

        // Prevent duplicate active pending request for the same employee & date
        $stmtDup = $pdo->prepare("
            SELECT id FROM hr_punch_corrections
            WHERE employee_id = ? AND correction_date = ? AND status IN ('pending', 'approved_by_hod')
            LIMIT 1
        ");
        $stmtDup->execute([$empId, $corrDate]);
        if ($stmtDup->fetchColumn()) {
            echo json_encode(['success' => false, 'message' => 'A pending punch correction request already exists for this date.']);
            exit;
        }

        // Capture existing daily_sheets times for before/after audit comparison
        $stmtEx = $pdo->prepare("SELECT check_in_time, check_out_time FROM daily_sheets WHERE employee_id = ? AND sheet_date = ? LIMIT 1");
        $stmtEx->execute([$empId, $corrDate]);
        $exRow = $stmtEx->fetch(PDO::FETCH_ASSOC) ?: [];
        $existingIn = !empty($exRow['check_in_time']) ? trim($exRow['check_in_time']) : null;
        $existingOut = !empty($exRow['check_out_time']) ? trim($exRow['check_out_time']) : null;

        $initialStatus = ($canManageHr && !empty($data['auto_approve'])) ? 'approved' : 'pending';
        $actionBy = ($initialStatus === 'approved') ? $currentUserId : null;
        $actionAt = ($initialStatus === 'approved') ? date('Y-m-d H:i:s') : null;

        $stmt = $pdo->prepare("
            INSERT INTO hr_punch_corrections
                (employee_id, correction_date, correction_type, requested_in_time, requested_out_time, existing_in_time, existing_out_time, reason, status, action_by, action_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$empId, $corrDate, $corrType, $reqIn, $reqOut, $existingIn, $existingOut, $reason, $initialStatus, $actionBy, $actionAt]);
        $newId = (int)$pdo->lastInsertId();

        if ($initialStatus === 'approved') {
            applyApprovedPunchCorrectionToSheet($pdo, [
                'id' => $newId,
                'employee_id' => $empId,
                'correction_date' => $corrDate,
                'correction_type' => $corrType,
                'requested_in_time' => $reqIn,
                'requested_out_time' => $reqOut
            ], $currentUserId, $currentUserObj['name'] ?? 'HR');
        }

        echo json_encode([
            'success' => true,
            'message' => ($initialStatus === 'approved')
                ? 'Punch correction approved & Attendance updated automatically!'
                : 'Missed punch correction request submitted. Forwarded to HOD for endorsement.'
        ]);
        break;

    case 'update_punch_correction_status':
        ensureHrPunchCorrectionsTable($pdo);
        $reqId = (int)($data['correction_id'] ?? 0);
        $targetStatus = trim($data['status'] ?? '');
        $notes = trim($data['admin_notes'] ?? ($data['hod_notes'] ?? ''));

        if (!$reqId) {
            echo json_encode(['success' => false, 'message' => 'Correction request ID is required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("
            SELECT pc.*, e.department_id, e.name as employee_name
            FROM hr_punch_corrections pc
            JOIN employees e ON pc.employee_id = e.id
            WHERE pc.id = ?
        ");
        $stmtCheck->execute([$reqId]);
        $req = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            echo json_encode(['success' => false, 'message' => 'Punch correction request not found.']);
            exit;
        }

        $isDeptHod = ($isHod && (int)$req['department_id'] === $userDeptId);
        if (!$canManageHr && !$isDeptHod) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to act on this request.']);
            exit;
        }

        if ($targetStatus === 'approved_by_hod') {
            $stmt = $pdo->prepare("UPDATE hr_punch_corrections SET status = 'approved_by_hod', hod_id = ?, hod_action_at = NOW(), hod_notes = ? WHERE id = ?");
            $stmt->execute([$currentUserId, $notes, $reqId]);
            echo json_encode(['success' => true, 'message' => 'Punch correction endorsed by HOD. Forwarded to HR for final approval.', 'status' => 'approved_by_hod']);
            break;
        }

        if ($targetStatus === 'approved') {
            if (!$canManageHr) {
                echo json_encode(['success' => false, 'message' => 'Access Denied: Only HR Department can grant final approval.']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE hr_punch_corrections SET status = 'approved', action_by = ?, action_at = NOW(), admin_notes = COALESCE(NULLIF(?, ''), admin_notes) WHERE id = ?");
            $stmt->execute([$currentUserId, $notes, $reqId]);

            applyApprovedPunchCorrectionToSheet($pdo, $req, $currentUserId, $currentUserObj['name'] ?? 'HR');

            echo json_encode(['success' => true, 'message' => 'Punch correction approved by HR & synced to Attendance!', 'status' => 'approved']);
            break;
        }

        if ($targetStatus === 'rejected') {
            if ($isDeptHod && !$canManageHr) {
                $stmt = $pdo->prepare("UPDATE hr_punch_corrections SET status = 'rejected', hod_id = ?, hod_action_at = NOW(), hod_notes = ? WHERE id = ?");
                $stmt->execute([$currentUserId, $notes, $reqId]);
                $msg = 'Punch correction rejected by HOD.';
            } else {
                $stmt = $pdo->prepare("UPDATE hr_punch_corrections SET status = 'rejected', action_by = ?, action_at = NOW(), admin_notes = ? WHERE id = ?");
                $stmt->execute([$currentUserId, $notes, $reqId]);
                $msg = 'Punch correction rejected by HR.';
            }
            echo json_encode(['success' => true, 'message' => $msg, 'status' => 'rejected']);
            break;
        }

        echo json_encode(['success' => false, 'message' => 'Invalid target status.']);
        break;

    case 'delete_punch_correction':
        ensureHrPunchCorrectionsTable($pdo);
        $reqId = (int)($data['correction_id'] ?? 0);
        $stmtCheck = $pdo->prepare("SELECT * FROM hr_punch_corrections WHERE id = ?");
        $stmtCheck->execute([$reqId]);
        $req = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            echo json_encode(['success' => false, 'message' => 'Request not found.']);
            exit;
        }
        if (!$canManageHr && (int)$req['employee_id'] !== (int)$currentUserId) {
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }
        if (!$canManageHr && !in_array($req['status'], ['pending', 'approved_by_hod'], true)) {
            echo json_encode(['success' => false, 'message' => 'Only pending correction requests can be cancelled.']);
            exit;
        }

        $pdo->prepare("DELETE FROM hr_punch_corrections WHERE id = ?")->execute([$reqId]);
        echo json_encode(['success' => true, 'message' => 'Punch correction request removed.']);
        break;

    case 'get_profiles':
        if (!$canManageHr) {
            $stmt = $pdo->prepare("
                SELECT e.id, e.name, e.email, e.role, e.designation, e.avatar, e.is_active,
                       d.name as department_name, t.name as team_name,
                       p.phone, p.cnic, p.joining_date, p.employment_type, p.basic_salary, p.hourly_rate,
                       p.emergency_contact, p.emergency_phone, p.address,
                       p.annual_leave_quota, p.casual_leave_quota, p.sick_leave_quota, p.notes
                FROM employees e
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN teams t ON e.team_id = t.id
                LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
                WHERE e.id = ?
            ");
            $stmt->execute([$currentUserId]);
            $profiles = $stmt->fetchAll();
            echo json_encode(['success' => true, 'profiles' => $profiles]);
            break;
        }
        $sql = "
            SELECT e.id, e.name, e.email, e.role, e.designation, e.avatar, e.is_active,
                   d.name as department_name, t.name as team_name,
                   p.phone, p.cnic, p.joining_date, p.employment_type, p.basic_salary, p.hourly_rate,
                   p.emergency_contact, p.emergency_phone, p.address,
                   p.annual_leave_quota, p.casual_leave_quota, p.sick_leave_quota, p.notes
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN teams t ON e.team_id = t.id
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            WHERE e.is_active = 1
            ORDER BY e.name ASC
        ";
        $stmt = $pdo->query($sql);
        $profiles = $stmt->fetchAll();

        echo json_encode(['success' => true, 'profiles' => $profiles]);
        break;

    case 'get_profile':
        $empId = (int)($_GET['employee_id'] ?? $currentUserId);
        if (!$canManageHr && $empId !== (int)$currentUserId) {
            $empId = $currentUserId;
        }

        $stmt = $pdo->prepare("
            SELECT e.id, e.name, e.email, e.role, e.designation, e.avatar, e.is_active,
                   d.name as department_name, t.name as team_name,
                   p.phone, p.cnic, p.joining_date, p.employment_type, p.basic_salary, p.hourly_rate,
                   p.emergency_contact, p.emergency_phone, p.address,
                   p.annual_leave_quota, p.casual_leave_quota, p.sick_leave_quota, p.notes
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN teams t ON e.team_id = t.id
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            WHERE e.id = ?
        ");
        $stmt->execute([$empId]);
        $profile = $stmt->fetch();

        echo json_encode(['success' => true, 'profile' => $profile]);
        break;

    case 'save_profile':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $empId = (int)($data['employee_id'] ?? 0);
        if (!$empId) {
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        $phone = trim($data['phone'] ?? '');
        $cnic = trim($data['cnic'] ?? '');
        $joiningDate = !empty($data['joining_date']) ? $data['joining_date'] : null;
        $employmentType = $data['employment_type'] ?? 'full_time';
        $basicSalary = (float)($data['basic_salary'] ?? 0.00);
        $hourlyRate = (float)($data['hourly_rate'] ?? 0.00);
        $emergencyContact = trim($data['emergency_contact'] ?? '');
        $emergencyPhone = trim($data['emergency_phone'] ?? '');
        $address = trim($data['address'] ?? '');
        $annualQuota = (int)($data['annual_leave_quota'] ?? 14);
        $casualQuota = (int)($data['casual_leave_quota'] ?? 10);
        $sickQuota = (int)($data['sick_leave_quota'] ?? 8);
        $notes = trim($data['notes'] ?? '');

        // Check if profile exists
        $stmtCheck = $pdo->prepare("SELECT id FROM hr_employee_profiles WHERE employee_id = ?");
        $stmtCheck->execute([$empId]);
        $exists = $stmtCheck->fetch();

        if ($exists) {
            $stmt = $pdo->prepare("
                UPDATE hr_employee_profiles 
                SET phone = ?, cnic = ?, joining_date = ?, employment_type = ?, basic_salary = ?, 
                    hourly_rate = ?, emergency_contact = ?, emergency_phone = ?, address = ?, 
                    annual_leave_quota = ?, casual_leave_quota = ?, sick_leave_quota = ?, notes = ?
                WHERE employee_id = ?
            ");
            $stmt->execute([
                $phone, $cnic, $joiningDate, $employmentType, $basicSalary, 
                $hourlyRate, $emergencyContact, $emergencyPhone, $address, 
                $annualQuota, $casualQuota, $sickQuota, $notes, $empId
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO hr_employee_profiles 
                (employee_id, phone, cnic, joining_date, employment_type, basic_salary, 
                 hourly_rate, emergency_contact, emergency_phone, address, 
                 annual_leave_quota, casual_leave_quota, sick_leave_quota, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $empId, $phone, $cnic, $joiningDate, $employmentType, $basicSalary, 
                $hourlyRate, $emergencyContact, $emergencyPhone, $address, 
                $annualQuota, $casualQuota, $sickQuota, $notes
            ]);
        }

        echo json_encode(['success' => true, 'message' => 'HR profile saved successfully.']);
        break;



    case 'get_loans':
        autoSyncLoansWithPayrollCycle($pdo);
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? null;
        $typeFilter = $_GET['request_type'] ?? null;
        $dateFrom = !empty($_GET['date_from']) ? $_GET['date_from'] : null;
        $dateTo = !empty($_GET['date_to']) ? $_GET['date_to'] : null;

        $sql = "
            SELECT l.*, 
                   CASE WHEN l.status IN ('repaid', 'waived') THEN 0.00 ELSE GREATEST(0.00, (l.amount - l.paid_amount)) END as remaining_amount,
                   e.name as employee_name, 
                   e.designation as employee_designation,
                   e.avatar as employee_avatar,
                   d.name as department_name,
                   d.id as department_id,
                   a.name as action_by_name,
                   h.name as hod_name
            FROM hr_loans l
            JOIN employees e ON l.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees a ON l.action_by = a.id
            LEFT JOIN employees h ON l.hod_id = h.id
            WHERE 1=1
        ";
        $params = [];

        if ($canManageHr) {
            if ($empFilter) {
                $sql .= " AND l.employee_id = ?";
                $params[] = $empFilter;
            }
        } elseif ($isHod) {
            // HOD can see loans from their department members OR their own loans
            if ($empFilter) {
                $sql .= " AND l.employee_id = ? AND (e.department_id = ? OR l.employee_id = ?)";
                $params[] = $empFilter;
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            } else {
                $sql .= " AND (e.department_id = ? OR l.employee_id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } else {
            $sql .= " AND l.employee_id = ?";
            $params[] = $currentUserId;
        }

        if ($statusFilter && $statusFilter !== 'all') {
            $sql .= " AND l.status = ?";
            $params[] = $statusFilter;
        }

        if ($typeFilter && $typeFilter !== 'all') {
            $sql .= " AND l.request_type = ?";
            $params[] = $typeFilter;
        }

        if ($dateFrom) {
            $sql .= " AND DATE(l.created_at) >= ?";
            $params[] = $dateFrom;
        }

        if ($dateTo) {
            $sql .= " AND DATE(l.created_at) <= ?";
            $params[] = $dateTo;
        }

        $sql .= " ORDER BY CASE l.status WHEN 'pending' THEN 1 WHEN 'approved_by_hod' THEN 2 WHEN 'approved' THEN 3 ELSE 4 END, l.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $loans = $stmt->fetchAll();

        echo json_encode([
            'success' => true, 
            'loans' => $loans,
            'current_user' => [
                'id' => $currentUserId,
                'role' => $currentUserRole,
                'is_hod' => $isHod,
                'can_manage_hr' => $canManageHr,
                'department_id' => $userDeptId
            ]
        ]);
        break;

    case 'apply_loan':
        $empId = ($canManageHr && $currentUserRole !== 'hod') ? (int)($data['employee_id'] ?? $currentUserId) : $currentUserId;
        $requestType = $data['request_type'] ?? 'advance_salary';
        $amount = (float)($data['amount'] ?? 0);
        $repaymentMonths = max(1, (int)($data['repayment_months'] ?? 1));
        $deductionStartMonth = !empty($data['deduction_start_month']) ? $data['deduction_start_month'] : date('Y-m');
        $reason = trim($data['reason'] ?? '');

        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Requested amount must be greater than zero.']);
            exit;
        }
        if (!$reason) {
            echo json_encode(['success' => false, 'message' => 'Please provide a reason or purpose for this request.']);
            exit;
        }

        $monthlyDeduction = round($amount / $repaymentMonths, 2);
        $isMainHrAdmin = ($canManageHr && $currentUserRole !== 'hod');
        $initialStatus = ($isMainHrAdmin && !empty($data['auto_approve'])) ? 'approved' : 'pending';
        $actionBy = ($initialStatus === 'approved') ? $currentUserId : null;
        $actionAt = ($initialStatus === 'approved') ? date('Y-m-d H:i:s') : null;

        $stmt = $pdo->prepare("
            INSERT INTO hr_loans 
                (employee_id, request_type, amount, repayment_months, monthly_deduction, deduction_start_month, paid_amount, reason, status, action_by, action_at)
            VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?, ?)
        ");
        $stmt->execute([$empId, $requestType, $amount, $repaymentMonths, $monthlyDeduction, $deductionStartMonth, $reason, $initialStatus, $actionBy, $actionAt]);

        echo json_encode([
            'success' => true,
            'message' => ($initialStatus === 'approved') ? 'Loan/Advance recorded and approved successfully.' : 'Loan/Advance request submitted successfully. Forwarded to HOD for initial endorsement.'
        ]);
        break;

    case 'update_loan_status':
        $loanId = (int)($data['loan_id'] ?? 0);
        $status = $data['status'] ?? '';
        $notes = trim($data['admin_notes'] ?? ($data['hod_notes'] ?? ''));
        $paidAmount = isset($data['paid_amount']) ? (float)$data['paid_amount'] : null;

        if (!$loanId) {
            echo json_encode(['success' => false, 'message' => 'Loan application ID is required.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("
            SELECT l.*, e.department_id, e.name as employee_name 
            FROM hr_loans l 
            JOIN employees e ON l.employee_id = e.id 
            WHERE l.id = ?
        ");
        $stmtCheck->execute([$loanId]);
        $loan = $stmtCheck->fetch();

        if (!$loan) {
            echo json_encode(['success' => false, 'message' => 'Loan record not found.']);
            exit;
        }

        $isDeptHod = ($isHod && (int)$loan['department_id'] === $userDeptId);

        if (!$canManageHr && !$isDeptHod) {
            echo json_encode(['success' => false, 'message' => 'Access Denied: You do not have permission to approve/reject this loan request.']);
            exit;
        }

        // HOD Approval Workflow
        if ($status === 'approved_by_hod') {
            if (!$isDeptHod && !$canManageHr) {
                echo json_encode(['success' => false, 'message' => 'Only Department HOD can endorse this initial approval.']);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = 'approved_by_hod', hod_id = ?, hod_action_at = NOW(), hod_notes = ? 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $loanId]);

            echo json_encode([
                'success' => true, 
                'message' => "Advance/Loan request approved by HOD. Forwarded to HR for final approval.",
                'status' => 'approved_by_hod'
            ]);
            break;
        }

        // HOD Rejection Workflow
        if ($status === 'rejected' && $isDeptHod && !$canManageHr) {
            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = 'rejected', hod_id = ?, hod_action_at = NOW(), hod_notes = ? 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $loanId]);

            echo json_encode([
                'success' => true, 
                'message' => "Advance/Loan request rejected by HOD.",
                'status' => 'rejected'
            ]);
            break;
        }

        // HR Final Approval & Management
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: HR Manager / Admin permission required for final loan approval.']);
            exit;
        }

        if (!in_array($status, ['approved', 'rejected', 'repaid', 'waived', 'pending', 'cancelled'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status provided.']);
            exit;
        }

        if ($status === 'waived') {
            $waiveNote = $notes !== '' ? $notes : 'Waived off by HR / Management';
            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = 'waived', admin_notes = ?, action_by = ?, action_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$waiveNote, $currentUserId, $loanId]);

            // Sync any unpaid draft payroll rows for this employee so waived deductions clear immediately
            try {
                $col = ($loan['request_type'] === 'advance_salary') ? 'advance_salary' : 'loan_deduction';
                $typeCond = ($loan['request_type'] === 'advance_salary') ? "request_type = 'advance_salary'" : "request_type != 'advance_salary'";
                $stmtSyncDraft = $pdo->prepare("
                    UPDATE hr_payroll pay
                    SET pay.{$col} = COALESCE((
                        SELECT SUM(l.monthly_deduction)
                        FROM hr_loans l
                        WHERE l.employee_id = pay.employee_id
                          AND l.status IN ('approved', 'active', 'repaid')
                          AND {$typeCond}
                          AND l.deduction_start_month <= pay.salary_month
                          AND PERIOD_DIFF(
                                CAST(REPLACE(pay.salary_month, '-', '') AS UNSIGNED),
                                CAST(REPLACE(l.deduction_start_month, '-', '') AS UNSIGNED)
                              ) < GREATEST(1, l.repayment_months)
                    ), 0.00)
                    WHERE pay.employee_id = ?
                      AND COALESCE(pay.payment_status, 'draft') != 'paid'
                      AND pay.salary_month >= ?
                ");
                $stmtSyncDraft->execute([$loan['employee_id'], $loan['deduction_start_month']]);
            } catch (Exception $e) {}
        } elseif ($status === 'repaid') {
            $newPaid = ($paidAmount !== null && $paidAmount > 0) ? $paidAmount : (float)$loan['amount'];
            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = 'repaid', paid_amount = ?, admin_notes = COALESCE(NULLIF(?, ''), admin_notes), action_by = ?, action_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$newPaid, $notes, $currentUserId, $loanId]);
        } elseif ($paidAmount !== null) {
            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = ?, admin_notes = COALESCE(NULLIF(?, ''), admin_notes), paid_amount = ?, action_by = ?, action_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$status, $notes, $paidAmount, $currentUserId, $loanId]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE hr_loans 
                SET status = ?, admin_notes = COALESCE(NULLIF(?, ''), admin_notes), action_by = ?, action_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$status, $notes, $currentUserId, $loanId]);
        }

        echo json_encode(['success' => true, 'message' => "Request marked as {$status}."]);
        break;

    case 'delete_loan':
        $loanId = (int)($data['loan_id'] ?? 0);
        $stmtCheck = $pdo->prepare("SELECT * FROM hr_loans WHERE id = ?");
        $stmtCheck->execute([$loanId]);
        $loan = $stmtCheck->fetch();

        if (!$loan) {
            echo json_encode(['success' => false, 'message' => 'Record not found.']);
            exit;
        }

        if (!$canManageHr && $loan['employee_id'] != $currentUserId) {
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }

        if (in_array($loan['status'], ['approved', 'repaid', 'waived'], true)) {
            echo json_encode(['success' => false, 'message' => 'Approved, settled, or waived financial records cannot be deleted for payroll audit integrity.']);
            exit;
        }

        if (!$canManageHr && !in_array($loan['status'], ['pending', 'approved_by_hod'], true)) {
            echo json_encode(['success' => false, 'message' => 'Only pending requests can be cancelled.']);
            exit;
        }

        $stmtDel = $pdo->prepare("DELETE FROM hr_loans WHERE id = ?");
        $stmtDel->execute([$loanId]);

        echo json_encode(['success' => true, 'message' => 'Request removed successfully.']);
        break;

    case 'get_notices':
        $sql = "
            SELECT n.*, 
                   e.name as posted_by_name, 
                   e.avatar as posted_by_avatar, 
                   d.name as target_department_name
            FROM hr_notices n
            JOIN employees e ON n.posted_by = e.id
            LEFT JOIN departments d ON n.target_department_id = d.id
            WHERE n.is_active = 1
            ORDER BY CASE n.priority WHEN 'urgent' THEN 1 WHEN 'holiday' THEN 2 ELSE 3 END, n.created_at DESC
        ";
        $stmt = $pdo->query($sql);
        $notices = $stmt->fetchAll();

        echo json_encode(['success' => true, 'notices' => $notices]);
        break;

    case 'save_notice':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: HR Manager / Admin permission required.']);
            exit;
        }

        $title = trim($data['title'] ?? ($_POST['title'] ?? ''));
        $message = trim($data['message'] ?? ($_POST['message'] ?? ''));
        $priority = $data['priority'] ?? ($_POST['priority'] ?? 'normal');
        $targetDeptId = !empty($data['target_department_id'] ?? ($_POST['target_department_id'] ?? null)) ? (int)($data['target_department_id'] ?? $_POST['target_department_id']) : null;

        if (!$title || !$message) {
            echo json_encode(['success' => false, 'message' => 'Title and announcement message are required.']);
            exit;
        }

        $attachmentPath = null;
        $attachmentName = null;

        // 1. Multipart file upload ($_FILES)
        if (!empty($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['attachment'];
            $origName = basename($file['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'zip'];

            if (!in_array($ext, $allowedExts)) {
                echo json_encode(['success' => false, 'message' => "Invalid attachment format .$ext. Allowed formats: PDF, DOC, DOCX, XLS, XLSX, JPG, PNG, WEBP, ZIP."]);
                exit;
            }

            if ($file['size'] > 25 * 1024 * 1024) {
                echo json_encode(['success' => false, 'message' => "Attachment is too large. Maximum size is 25MB."]);
                exit;
            }

            $mimeErr = dpValidateUploadedFileMime($file['tmp_name'], $ext);
            if ($mimeErr !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $mimeErr]);
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/notices/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $safeFilename = 'notice_' . uniqid() . '.' . $ext;
            $destPath = $uploadDir . $safeFilename;

            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                $attachmentPath = 'uploads/notices/' . $safeFilename;
                $attachmentName = $origName;
            }
        }
        // 2. Base64 attachment payload fallback (strict 10MB decoded cap)
        elseif (!empty($data['attachment_base64']) && !empty($data['attachment_name'])) {
            $base64Data = $data['attachment_base64'];
            $attachmentName = basename($data['attachment_name']);
            $ext = strtolower(pathinfo($attachmentName, PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp', 'txt', 'zip'];

            if (in_array($ext, $allowedExts)) {
                if (strpos($base64Data, ',') !== false) {
                    $base64Data = explode(',', $base64Data)[1];
                }
                $decoded = base64_decode($base64Data, true);
                if ($decoded !== false) {
                    if (strlen($decoded) > 10 * 1024 * 1024) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Attachment exceeds 10MB limit.']);
                        exit;
                    }
                    $uploadDir = __DIR__ . '/../uploads/notices/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $safeFilename = 'notice_' . uniqid() . '.' . $ext;
                    file_put_contents($uploadDir . $safeFilename, $decoded);
                    $attachmentPath = 'uploads/notices/' . $safeFilename;
                }
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO hr_notices (title, message, attachment_path, attachment_name, priority, target_department_id, posted_by, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $stmt->execute([$title, $message, $attachmentPath, $attachmentName, $priority, $targetDeptId, $currentUserId]);

        echo json_encode(['success' => true, 'message' => 'Announcement posted successfully.']);
        break;

    case 'delete_notice':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: HR Manager / Admin permission required.']);
            exit;
        }

        $noticeId = (int)($data['notice_id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE hr_notices SET is_active = 0 WHERE id = ?");
        $stmt->execute([$noticeId]);

        echo json_encode(['success' => true, 'message' => 'Notice archived successfully.']);
        break;

    case 'get_fines':
        $monthFilter = $_GET['month'] ?? '';
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? 'all';
        $catFilter = $_GET['fine_category'] ?? 'all';

        $sql = "
            SELECT f.*, 
                   e.name as employee_name, 
                   e.designation as employee_designation,
                   e.avatar as employee_avatar,
                   d.name as department_name,
                   i.name as issued_by_name,
                   a.name as action_by_name,
                   sc.title as show_cause_title
            FROM hr_fines f
            JOIN employees e ON f.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees i ON f.issued_by = i.id
            LEFT JOIN employees a ON f.action_by = a.id
            LEFT JOIN hr_show_cause_notices sc ON f.show_cause_id = sc.id
            WHERE 1=1
        ";
        $params = [];

        if (!$canManageHr && !$isHod) {
            $sql .= " AND f.employee_id = ?";
            $params[] = $currentUserId;
        } elseif ($isHod && !$canManageHr) {
            if ($empFilter) {
                $sql .= " AND f.employee_id = ? AND (e.department_id = ? OR f.employee_id = ?)";
                $params[] = $empFilter;
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            } else {
                $sql .= " AND (e.department_id = ? OR f.employee_id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } elseif ($empFilter) {
            $sql .= " AND f.employee_id = ?";
            $params[] = $empFilter;
        }

        if (!empty($monthFilter)) {
            $sql .= " AND f.salary_month = ?";
            $params[] = $monthFilter;
        }

        if (!empty($statusFilter) && $statusFilter !== 'all') {
            $sql .= " AND f.status = ?";
            $params[] = $statusFilter;
        }

        if (!empty($catFilter) && $catFilter !== 'all') {
            $sql .= " AND f.fine_category = ?";
            $params[] = $catFilter;
        }

        $sql .= " ORDER BY f.fine_date DESC, f.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $fines = $stmt->fetchAll();

        // Calculate summary stats
        $totalApplied = 0.00;
        $totalWaived = 0.00;
        $appliedCount = 0;
        $waivedCount = 0;

        foreach ($fines as $f) {
            if ($f['status'] === 'applied') {
                $totalApplied += (float)$f['amount'];
                $appliedCount++;
            } elseif ($f['status'] === 'waived') {
                $totalWaived += (float)$f['amount'];
                $waivedCount++;
            }
        }

        echo json_encode([
            'success' => true,
            'fines' => $fines,
            'stats' => [
                'total_fines' => count($fines),
                'applied_count' => $appliedCount,
                'waived_count' => $waivedCount,
                'total_applied_amount' => $totalApplied,
                'total_waived_amount' => $totalWaived
            ]
        ]);
        break;

    case 'get_show_cause_notices':
        $monthFilter = $_GET['month'] ?? '';
        $empFilter = $_GET['employee_id'] ?? null;
        $statusFilter = $_GET['status'] ?? 'all';
        $catFilter = $_GET['violation_category'] ?? 'all';

        $sql = "
            SELECT sc.*,
                   e.name as employee_name,
                   e.designation as employee_designation,
                   e.avatar as employee_avatar,
                   d.name as department_name,
                   ib.name as issued_by_name,
                   ab.name as action_by_name,
                   f.amount as fine_amount,
                   f.salary_month as fine_salary_month,
                   f.status as fine_status
            FROM hr_show_cause_notices sc
            JOIN employees e ON sc.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN employees ib ON sc.issued_by = ib.id
            LEFT JOIN employees ab ON sc.action_by = ab.id
            LEFT JOIN hr_fines f ON sc.fine_id = f.id
            WHERE 1=1
        ";
        $params = [];

        if (!$canManageHr && !$isHod) {
            $sql .= " AND sc.employee_id = ?";
            $params[] = $currentUserId;
        } elseif ($isHod && !$canManageHr) {
            if ($empFilter) {
                $sql .= " AND sc.employee_id = ? AND (e.department_id = ? OR sc.employee_id = ?)";
                $params[] = $empFilter;
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            } else {
                $sql .= " AND (e.department_id = ? OR sc.employee_id = ?)";
                $params[] = $userDeptId;
                $params[] = $currentUserId;
            }
        } elseif ($empFilter) {
            $sql .= " AND sc.employee_id = ?";
            $params[] = $empFilter;
        }

        if (!empty($monthFilter)) {
            $sql .= " AND (DATE_FORMAT(sc.notice_date, '%Y-%m') = ? OR DATE_FORMAT(sc.incident_date, '%Y-%m') = ?)";
            $params[] = $monthFilter;
            $params[] = $monthFilter;
        }

        if (!empty($statusFilter) && $statusFilter !== 'all') {
            $sql .= " AND sc.status = ?";
            $params[] = $statusFilter;
        }

        if (!empty($catFilter) && $catFilter !== 'all') {
            $sql .= " AND sc.violation_category = ?";
            $params[] = $catFilter;
        }

        $sql .= " ORDER BY sc.notice_date DESC, sc.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $notices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $pendingReplyCount = 0;
        $underReviewCount = 0;
        $satisfiedCount = 0;
        $fineIssuedCount = 0;

        foreach ($notices as $n) {
            if ($n['status'] === 'pending_reply') $pendingReplyCount++;
            elseif ($n['status'] === 'under_review') $underReviewCount++;
            elseif ($n['status'] === 'satisfied_closed') $satisfiedCount++;
            elseif ($n['status'] === 'fine_issued') $fineIssuedCount++;
        }

        echo json_encode([
            'success' => true,
            'notices' => $notices,
            'stats' => [
                'total_notices' => count($notices),
                'pending_reply_count' => $pendingReplyCount,
                'under_review_count' => $underReviewCount,
                'satisfied_count' => $satisfiedCount,
                'fine_issued_count' => $fineIssuedCount
            ]
        ]);
        break;

    case 'issue_show_cause':
        if (!$canManageHr && !$isHod) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Only Admins, HR and HODs can issue show cause notices.']);
            exit;
        }

        $empId = (int)($data['employee_id'] ?? 0);
        $incidentDate = !empty($data['incident_date']) ? $data['incident_date'] : date('Y-m-d');
        $noticeDate = !empty($data['notice_date']) ? $data['notice_date'] : date('Y-m-d');
        $deadlineDate = !empty($data['deadline_date']) ? $data['deadline_date'] : null;
        $violationCategory = $data['violation_category'] ?? 'sop_violation';
        $title = trim($data['title'] ?? '');
        $allegationDetails = trim($data['allegation_details'] ?? '');

        if ($empId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Please select an employee.']);
            exit;
        }
        if (!$title) {
            echo json_encode(['success' => false, 'message' => 'Please enter a notice subject / title.']);
            exit;
        }
        if (!$allegationDetails) {
            echo json_encode(['success' => false, 'message' => 'Please describe the allegation / incident details.']);
            exit;
        }

        // HOD validation: can only issue for departmental staff
        if ($isHod && !$canManageHr) {
            $stmtEmpCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtEmpCheck->execute([$empId]);
            $targetDeptId = (int)$stmtEmpCheck->fetchColumn();
            if ($targetDeptId !== $userDeptId) {
                echo json_encode(['success' => false, 'message' => 'HODs can only issue notices for staff in their own department.']);
                exit;
            }
        }

        $validCategories = ['late_arrival', 'unauthorized_absence', 'sop_violation', 'negligence', 'misconduct', 'other'];
        if (!in_array($violationCategory, $validCategories)) {
            $violationCategory = 'sop_violation';
        }

        $stmt = $pdo->prepare("
            INSERT INTO hr_show_cause_notices 
                (employee_id, issued_by, notice_date, incident_date, violation_category, title, allegation_details, deadline_date, status)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, 'pending_reply')
        ");
        $stmt->execute([$empId, $currentUserId, $noticeDate, $incidentDate, $violationCategory, $title, $allegationDetails, $deadlineDate]);

        echo json_encode(['success' => true, 'message' => 'Show Cause Notice issued to employee successfully.']);
        break;

    case 'submit_show_cause_reply':
        $noticeId = (int)($data['notice_id'] ?? ($_POST['notice_id'] ?? 0));
        $replyText = trim($data['employee_reply'] ?? ($_POST['employee_reply'] ?? ''));

        if ($noticeId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid notice ID.']);
            exit;
        }
        if (!$replyText) {
            echo json_encode(['success' => false, 'message' => 'Please provide your explanation / response.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT * FROM hr_show_cause_notices WHERE id = ?");
        $stmtCheck->execute([$noticeId]);
        $notice = $stmtCheck->fetch();

        if (!$notice) {
            echo json_encode(['success' => false, 'message' => 'Show Cause Notice not found.']);
            exit;
        }

        // Only the assigned employee or HR/Admin can submit reply
        if ($notice['employee_id'] != $currentUserId && !$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: You can only reply to your own show cause notice.']);
            exit;
        }

        $attachmentPath = null;
        $attachmentName = null;

        // Check file upload from $_FILES
        if (!empty($_FILES['reply_attachment']) && $_FILES['reply_attachment']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['reply_attachment'];
            $origName = basename($file['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'txt'];

            if (!in_array($ext, $allowedExts)) {
                echo json_encode(['success' => false, 'message' => "Invalid attachment format .$ext. Allowed: PDF, DOC, DOCX, XLS, JPG, PNG, WEBP."]);
                exit;
            }

            if ($file['size'] > 20 * 1024 * 1024) {
                echo json_encode(['success' => false, 'message' => 'Attachment exceeds 20MB limit.']);
                exit;
            }

            $mimeErr = dpValidateUploadedFileMime($file['tmp_name'], $ext);
            if ($mimeErr !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $mimeErr]);
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/showcause/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $safeFilename = 'reply_' . uniqid() . '.' . $ext;
            $destPath = $uploadDir . $safeFilename;

            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                $attachmentPath = 'uploads/showcause/' . $safeFilename;
                $attachmentName = $origName;
            }
        } elseif (!empty($data['reply_attachment_base64']) && !empty($data['reply_attachment_name'])) {
            $base64Data = $data['reply_attachment_base64'];
            $attachmentName = basename($data['reply_attachment_name']);
            $ext = strtolower(pathinfo($attachmentName, PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'txt'];

            if (in_array($ext, $allowedExts)) {
                if (strpos($base64Data, ',') !== false) {
                    $base64Data = explode(',', $base64Data)[1];
                }
                $decoded = base64_decode($base64Data, true);
                if ($decoded !== false) {
                    if (strlen($decoded) > 10 * 1024 * 1024) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Reply attachment exceeds 10MB limit.']);
                        exit;
                    }
                    $uploadDir = __DIR__ . '/../uploads/showcause/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $safeFilename = 'reply_' . uniqid() . '.' . $ext;
                    if (file_put_contents($uploadDir . $safeFilename, $decoded)) {
                        $attachmentPath = 'uploads/showcause/' . $safeFilename;
                    }
                }
            }
        }

        $stmt = $pdo->prepare("
            UPDATE hr_show_cause_notices 
            SET employee_reply = ?,
                reply_submitted_at = NOW(),
                reply_attachment_path = COALESCE(?, reply_attachment_path),
                reply_attachment_name = COALESCE(?, reply_attachment_name),
                status = 'under_review'
            WHERE id = ?
        ");
        $stmt->execute([$replyText, $attachmentPath, $attachmentName, $noticeId]);

        echo json_encode(['success' => true, 'message' => 'Response submitted successfully. Awaiting HR review.']);
        break;

    case 'decide_show_cause':
        if (!$canManageHr && !$isHod) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Only Admins, HR and HODs can decide show cause inquiries.']);
            exit;
        }

        $noticeId = (int)($data['notice_id'] ?? 0);
        $decision = $data['decision'] ?? ''; // 'satisfied' or 'fine_issued'
        $remarks = trim($data['decision_remarks'] ?? '');

        if ($noticeId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid notice ID.']);
            exit;
        }

        $stmtCheck = $pdo->prepare("SELECT * FROM hr_show_cause_notices WHERE id = ?");
        $stmtCheck->execute([$noticeId]);
        $notice = $stmtCheck->fetch();

        if (!$notice) {
            echo json_encode(['success' => false, 'message' => 'Show Cause Notice not found.']);
            exit;
        }

        if ($decision === 'satisfied') {
            // Satisfied with explanation -> close without penalty
            $stmt = $pdo->prepare("
                UPDATE hr_show_cause_notices 
                SET status = 'satisfied_closed',
                    decision_remarks = ?,
                    action_by = ?,
                    action_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$remarks ?: 'Explanation accepted. Case closed with no disciplinary deduction.', $currentUserId, $noticeId]);

            echo json_encode(['success' => true, 'message' => 'Explanation accepted. Show Cause Notice closed successfully.']);
            break;
        } elseif ($decision === 'fine_issued') {
            // Not satisfied -> issue fine
            $amount = (float)($data['fine_amount'] ?? 0);
            $salaryMonth = !empty($data['salary_month']) ? $data['salary_month'] : date('Y-m');
            $fineCategory = !empty($data['fine_category']) ? $data['fine_category'] : $notice['violation_category'];

            if ($amount <= 0) {
                echo json_encode(['success' => false, 'message' => 'Please enter a valid fine amount to impose.']);
                exit;
            }

            $fineReason = 'Show Cause Notice #' . $noticeId . ' (' . $notice['title'] . '): ' . ($remarks ?: 'Explanation not satisfactory.');

            // Insert into hr_fines
            $stmtFine = $pdo->prepare("
                INSERT INTO hr_fines 
                    (employee_id, fine_date, amount, fine_category, reason, salary_month, status, issued_by, show_cause_id)
                VALUES 
                    (?, CURDATE(), ?, ?, ?, ?, 'applied', ?, ?)
            ");
            $stmtFine->execute([
                $notice['employee_id'],
                $amount,
                $fineCategory,
                $fineReason,
                $salaryMonth,
                $currentUserId,
                $noticeId
            ]);
            $newFineId = (int)$pdo->lastInsertId();

            // Update show cause notice
            $stmt = $pdo->prepare("
                UPDATE hr_show_cause_notices 
                SET status = 'fine_issued',
                    fine_id = ?,
                    decision_remarks = ?,
                    action_by = ?,
                    action_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$newFineId, $remarks ?: 'Explanation rejected; fine penalty imposed.', $currentUserId, $noticeId]);

            echo json_encode(['success' => true, 'message' => 'Disciplinary fine issued and applied to payroll successfully.']);
            break;
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid decision option.']);
            exit;
        }
        break;

    case 'delete_show_cause':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $noticeId = (int)($data['notice_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM hr_show_cause_notices WHERE id = ?");
        $stmt->execute([$noticeId]);

        echo json_encode(['success' => true, 'message' => 'Show cause notice deleted successfully.']);
        break;

    case 'add_fine':
        if (!$canManageHr && !$isHod) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Only Admins, HR and HODs can issue fines.']);
            exit;
        }

        $empId = (int)($data['employee_id'] ?? 0);
        $amount = (float)($data['amount'] ?? 0);
        $fineDate = !empty($data['fine_date']) ? $data['fine_date'] : date('Y-m-d');
        $salaryMonth = !empty($data['salary_month']) ? $data['salary_month'] : date('Y-m', strtotime($fineDate));
        $fineCategory = $data['fine_category'] ?? 'sop_violation';
        $reason = trim($data['reason'] ?? '');
        $showCauseId = !empty($data['show_cause_id']) ? (int)$data['show_cause_id'] : null;

        if ($empId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Please select an employee.']);
            exit;
        }
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Fine amount must be greater than zero.']);
            exit;
        }
        if (!$reason) {
            echo json_encode(['success' => false, 'message' => 'Please describe the reason/incident for this penalty.']);
            exit;
        }

        // HOD validation: can only fine departmental staff
        if ($isHod && !$canManageHr) {
            $stmtEmpCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtEmpCheck->execute([$empId]);
            $targetDeptId = (int)$stmtEmpCheck->fetchColumn();
            if ($targetDeptId !== $userDeptId) {
                echo json_encode(['success' => false, 'message' => 'HODs can only issue disciplinary fines for staff in their own department.']);
                exit;
            }
        }

        $validCategories = ['late_arrival', 'unauthorized_absence', 'sop_violation', 'negligence', 'misconduct', 'other'];
        if (!in_array($fineCategory, $validCategories)) {
            $fineCategory = 'sop_violation';
        }

        $stmt = $pdo->prepare("
            INSERT INTO hr_fines 
                (employee_id, fine_date, amount, fine_category, reason, salary_month, status, issued_by, show_cause_id)
            VALUES 
                (?, ?, ?, ?, ?, ?, 'applied', ?, ?)
        ");
        $stmt->execute([$empId, $fineDate, $amount, $fineCategory, $reason, $salaryMonth, $currentUserId, $showCauseId]);
        $newFineId = (int)$pdo->lastInsertId();

        if ($showCauseId) {
            try {
                $stmtScUpdate = $pdo->prepare("
                    UPDATE hr_show_cause_notices 
                    SET status = 'fine_issued', fine_id = ?, decision_remarks = ?, action_by = ?, action_at = NOW()
                    WHERE id = ?
                ");
                $stmtScUpdate->execute([$newFineId, $reason, $currentUserId, $showCauseId]);
            } catch (Exception $e) {}
        }

        echo json_encode(['success' => true, 'message' => 'Disciplinary fine issued successfully.']);
        break;

    case 'update_fine_status':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $fineId = (int)($data['fine_id'] ?? 0);
        $status = $data['status'] ?? 'applied';
        $waivedReason = trim($data['waived_reason'] ?? '');

        if (!in_array($status, ['applied', 'waived'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid fine status.']);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE hr_fines 
            SET status = ?, waived_reason = ?, action_by = ?
            WHERE id = ?
        ");
        $stmt->execute([$status, $waivedReason, $currentUserId, $fineId]);

        $actionWord = ($status === 'waived') ? 'waived (forgiven)' : 're-applied';
        echo json_encode(['success' => true, 'message' => "Fine successfully {$actionWord}."]);
        break;

    case 'delete_fine':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $fineId = (int)($data['fine_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM hr_fines WHERE id = ?");
        $stmt->execute([$fineId]);

        echo json_encode(['success' => true, 'message' => 'Fine record removed successfully.']);
        break;

    case 'get_payroll':
        $month = $_GET['month'] ?? date('Y-m');
        $firstDay = $month . '-01';
        $lastDay = date('Y-m-t', strtotime($firstDay));

        $whereClauses = ["e.is_active = 1"];
        $params = [
            'month' => $month,
            'advMonth1' => $month,
            'advMonth2' => $month,
            'loanMonth1' => $month,
            'loanMonth2' => $month,
            'firstDay1' => $firstDay,
            'lastDay1' => $lastDay,
            'firstDay2' => $firstDay,
            'lastDay2' => $lastDay,
            'fineMonth' => $month,
            'claimsMonth' => $month
        ];

        if (!$canManageHr && !$isHod) {
            $whereClauses[] = "e.id = :curUser";
            $params['curUser'] = $currentUserId;
        } elseif ($isHod && !$canManageHr && $userDeptId > 0) {
            $whereClauses[] = "e.department_id = :deptId";
            $params['deptId'] = $userDeptId;
        }

        $whereSql = implode(' AND ', $whereClauses);

        $sql = "
            SELECT 
                e.id as employee_id,
                e.name as employee_name,
                e.department_id,
                e.designation,
                e.avatar,
                d.name as department_name,
                COALESCE(p.emp_code, CONCAT('DP-', LPAD(e.id, 3, '0'))) as emp_code,
                p.father_husband_name,
                p.cnic_no,
                p.bank_name,
                p.bank_account_no,
                p.fixed_allowance,
                p.joining_date,
                p.basic_salary as profile_salary,
                COALESCE(pay.basic_salary, p.basic_salary, 0.00) as basic_salary,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.fuel_allowance, 0.00)
                    ELSE GREATEST(COALESCE(pay.fuel_allowance, p.fixed_allowance, 0.00), COALESCE(clm.fuel_claims, 0.00))
                END as fuel_allowance,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.incentive, 0.00)
                    ELSE GREATEST(COALESCE(pay.incentive, 0.00), COALESCE(clm.incentive_claims, 0.00))
                END as incentive,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.food_bills, 0.00)
                    ELSE GREATEST(COALESCE(pay.food_bills, 0.00), COALESCE(clm.food_claims, 0.00))
                END as food_bills,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.bonus, 0.00)
                    ELSE GREATEST(COALESCE(pay.bonus, 0.00), COALESCE(clm.bonus_claims, 0.00))
                END as bonus,
                pay.bonus_reason,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.advance_salary, 0.00)
                    ELSE GREATEST(COALESCE(pay.advance_salary, 0.00), COALESCE(adv_ded.advance_salary, 0.00))
                END as advance_salary,
                CASE
                    WHEN pay.payment_status = 'paid' THEN COALESCE(pay.loan_deduction, 0.00)
                    ELSE GREATEST(COALESCE(pay.loan_deduction, 0.00), COALESCE(l_ded.loan_deduction, 0.00))
                END as loan_deduction,
                COALESCE(pay.fines, f_ded.fines, 0.00) as fines,
                COALESCE(pay.fine_reason, f_ded.fine_reason) as fine_reason,
                COALESCE(pay.wht_amount, 0.00) as wht_amount,
                COALESCE(pay.deductions, 0.00) as deductions,
                pay.deduction_reason,
                COALESCE(pay.paid_amount, 0.00) as paid_amount,
                COALESCE(pay.payable_amount, 0.00) as payable_amount,
                pay.form_no,
                pay.increment_remarks,
                COALESCE(pay.payment_status, 'draft') as payment_status,
                pay.payment_method,
                pay.payment_date,
                COALESCE(pay.working_days, 30) as working_days,
                COALESCE(att.present_days, pay.present_days, 0) as present_days,
                COALESCE(lv.paid_leaves, pay.approved_leaves, 0) as approved_leaves,
                COALESCE(lv.unpaid_leaves, pay.unpaid_leaves, 0) as unpaid_leaves,
                COALESCE(lv.total_leaves, (COALESCE(lv.paid_leaves, pay.approved_leaves, 0) + COALESCE(lv.unpaid_leaves, pay.unpaid_leaves, 0))) as total_leaves,
                pay.unpaid_leave_deduction,
                COALESCE(pay.total_duty_hours, ROUND(att.total_duty_hours, 1), 0.0) as total_duty_hours
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN hr_payroll pay ON e.id = pay.employee_id AND pay.salary_month = :month
            LEFT JOIN (
                SELECT 
                    employee_id,
                    SUM(CASE WHEN claim_type IN ('fuel', 'travel', 'mobile', 'other') THEN amount ELSE 0 END) as fuel_claims,
                    SUM(CASE WHEN claim_type = 'incentive' THEN amount ELSE 0 END) as incentive_claims,
                    SUM(CASE WHEN claim_type = 'food_bills' THEN amount ELSE 0 END) as food_claims,
                    SUM(CASE WHEN claim_type = 'bonus' THEN amount ELSE 0 END) as bonus_claims
                FROM hr_claims
                WHERE status IN ('approved', 'paid') AND salary_month = :claimsMonth
                GROUP BY employee_id
            ) clm ON e.id = clm.employee_id
            LEFT JOIN (
                SELECT employee_id, COUNT(DISTINCT sheet_date) as present_days, SUM(COALESCE(total_duty_seconds, 0) / 3600.0) as total_duty_hours
                FROM daily_sheets
                WHERE sheet_date >= :firstDay1 AND sheet_date <= :lastDay1 AND (check_in_time IS NOT NULL OR total_duty_seconds > 0)
                GROUP BY employee_id
            ) att ON e.id = att.employee_id
            LEFT JOIN (
                SELECT 
                    employee_id,
                    SUM(CASE WHEN leave_type IN ('annual', 'casual', 'sick') THEN days_count ELSE 0 END) as paid_leaves,
                    SUM(CASE WHEN leave_type = 'unpaid' THEN days_count ELSE 0 END) as unpaid_leaves,
                    SUM(days_count) as total_leaves
                FROM hr_leaves
                WHERE status = 'approved' AND start_date <= :lastDay2 AND end_date >= :firstDay2
                GROUP BY employee_id
            ) lv ON e.id = lv.employee_id
            LEFT JOIN (
                SELECT employee_id, SUM(monthly_deduction) as advance_salary
                FROM hr_loans
                WHERE status IN ('approved', 'active', 'repaid') 
                  AND request_type = 'advance_salary'
                  AND deduction_start_month <= :advMonth1
                  AND PERIOD_DIFF(CAST(REPLACE(:advMonth2, '-', '') AS UNSIGNED), CAST(REPLACE(deduction_start_month, '-', '') AS UNSIGNED)) < GREATEST(1, repayment_months)
                GROUP BY employee_id
            ) adv_ded ON e.id = adv_ded.employee_id
            LEFT JOIN (
                SELECT employee_id, SUM(monthly_deduction) as loan_deduction
                FROM hr_loans
                WHERE status IN ('approved', 'active', 'repaid') 
                  AND request_type != 'advance_salary'
                  AND deduction_start_month <= :loanMonth1
                  AND PERIOD_DIFF(CAST(REPLACE(:loanMonth2, '-', '') AS UNSIGNED), CAST(REPLACE(deduction_start_month, '-', '') AS UNSIGNED)) < GREATEST(1, repayment_months)
                GROUP BY employee_id
            ) l_ded ON e.id = l_ded.employee_id
            LEFT JOIN (
                SELECT employee_id, SUM(amount) as fines, GROUP_CONCAT(reason SEPARATOR '; ') as fine_reason
                FROM hr_fines
                WHERE status = 'applied' AND salary_month = :fineMonth
                GROUP BY employee_id
            ) f_ded ON e.id = f_ded.employee_id
            WHERE {$whereSql}
            ORDER BY e.name ASC
        ";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $payroll = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($payroll as &$p) {
                $basic = (float)$p['basic_salary'];
                $fuel = (float)$p['fuel_allowance'];
                $incentive = (float)$p['incentive'];
                $foodBills = (float)$p['food_bills'];
                $bonus = (float)$p['bonus'];
                $grossAdditions = $fuel + $incentive + $bonus;

                $advance = (float)$p['advance_salary'];
                $loan = (float)$p['loan_deduction'];
                $fines = (float)$p['fines'];
                $wht = (float)$p['wht_amount'];
                $deductions = (float)$p['deductions'];

                // Unpaid leave deduction computation
                $unpaidLeavesCount = (float)($p['unpaid_leaves'] ?? 0);
                if ($p['unpaid_leave_deduction'] !== null && $p['unpaid_leave_deduction'] !== '') {
                    $unpaidLeaveDeduction = (float)$p['unpaid_leave_deduction'];
                } else if ($unpaidLeavesCount > 0 && $basic > 0) {
                    $dailyRate = $basic / 30.0;
                    $unpaidLeaveDeduction = round($unpaidLeavesCount * $dailyRate, 2);
                } else {
                    $unpaidLeaveDeduction = 0.00;
                }
                $p['unpaid_leave_deduction'] = number_format($unpaidLeaveDeduction, 2, '.', '');

                $grossDeductions = $advance + $loan + $foodBills + $fines + $wht + $deductions + $unpaidLeaveDeduction;

                $netSalary = max(0, $basic + $grossAdditions - $grossDeductions);
                $p['net_salary'] = number_format($netSalary, 2, '.', '');
                
                $paidAmount = (float)$p['paid_amount'];
                $p['payable_amount'] = number_format(max(0, $netSalary - $paidAmount), 2, '.', '');
                $p['salary_month'] = $month;
            }

            echo json_encode(['success' => true, 'payroll' => $payroll, 'month' => $month]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error loading payroll: ' . $e->getMessage()]);
        }
        break;

    case 'save_payroll_item':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: HR/Admin permission required.']);
            exit;
        }

        $empId = (int)($data['employee_id'] ?? 0);
        $salaryMonth = $data['salary_month'] ?? date('Y-m');
        $workingDays = (int)($data['working_days'] ?? 30);
        $presentDays = (int)($data['present_days'] ?? 0);
        $approvedLeaves = (int)($data['approved_leaves'] ?? 0);
        $unpaidLeaves = (int)($data['unpaid_leaves'] ?? 0);
        $dutyHours = (float)($data['total_duty_hours'] ?? 0.0);

        $basicSalary = (float)($data['basic_salary'] ?? 0.0);
        $fuelAllowance = (float)($data['fuel_allowance'] ?? 0.0);
        $incentive = (float)($data['incentive'] ?? 0.0);
        $foodBills = (float)($data['food_bills'] ?? 0.0);
        $bonus = (float)($data['bonus'] ?? 0.0);
        $bonusReason = trim($data['bonus_reason'] ?? '');

        $advanceSalary = (float)($data['advance_salary'] ?? 0.0);
        $loanDeduction = (float)($data['loan_deduction'] ?? 0.0);
        $fines = (float)($data['fines'] ?? 0.0);
        $fineReason = trim($data['fine_reason'] ?? '');
        $whtAmount = (float)($data['wht_amount'] ?? 0.0);
        $deductions = (float)($data['deductions'] ?? 0.0);
        $deductionReason = trim($data['deduction_reason'] ?? '');

        $unpaidLeaveDeduction = (isset($data['unpaid_leave_deduction']) && $data['unpaid_leave_deduction'] !== '') ? (float)$data['unpaid_leave_deduction'] : 0.00;

        $grossAdditions = $fuelAllowance + $incentive + $bonus;
        $grossDeductions = $advanceSalary + $loanDeduction + $foodBills + $fines + $whtAmount + $deductions + $unpaidLeaveDeduction;
        $netSalary = max(0, $basicSalary + $grossAdditions - $grossDeductions);

        $paidAmount = (float)($data['paid_amount'] ?? 0.0);
        $payableAmount = max(0, $netSalary - $paidAmount);
        $formNo = trim($data['form_no'] ?? '');
        $incrementRemarks = trim($data['increment_remarks'] ?? '');
        $paymentStatus = in_array($data['payment_status'] ?? '', ['draft', 'approved', 'paid']) ? $data['payment_status'] : 'draft';
        $paymentMethod = trim($data['payment_method'] ?? 'Bank Transfer');
        $paymentDate = !empty($data['payment_date']) ? $data['payment_date'] : ($paymentStatus === 'paid' ? date('Y-m-d') : null);

        if ($empId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid employee ID.']);
            exit;
        }

        try {
            // Check if record exists
            $stmtCheck = $pdo->prepare("SELECT id FROM hr_payroll WHERE employee_id = ? AND salary_month = ?");
            $stmtCheck->execute([$empId, $salaryMonth]);
            $existingId = $stmtCheck->fetchColumn();

            if ($existingId) {
                $stmtUpdate = $pdo->prepare("
                    UPDATE hr_payroll SET
                        basic_salary = ?,
                        working_days = ?,
                        present_days = ?,
                        approved_leaves = ?,
                        unpaid_leaves = ?,
                        unpaid_leave_deduction = ?,
                        total_duty_hours = ?,
                        fuel_allowance = ?,
                        incentive = ?,
                        food_bills = ?,
                        bonus = ?,
                        bonus_reason = ?,
                        advance_salary = ?,
                        loan_deduction = ?,
                        fines = ?,
                        fine_reason = ?,
                        wht_amount = ?,
                        deductions = ?,
                        deduction_reason = ?,
                        net_salary = ?,
                        paid_amount = ?,
                        payable_amount = ?,
                        form_no = ?,
                        increment_remarks = ?,
                        payment_status = ?,
                        payment_method = ?,
                        payment_date = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmtUpdate->execute([
                    $basicSalary, $workingDays, $presentDays, $approvedLeaves, $unpaidLeaves, $unpaidLeaveDeduction, $dutyHours,
                    $fuelAllowance, $incentive, $foodBills, $bonus, $bonusReason,
                    $advanceSalary, $loanDeduction, $fines, $fineReason, $whtAmount, $deductions, $deductionReason,
                    $netSalary, $paidAmount, $payableAmount, $formNo, $incrementRemarks,
                    $paymentStatus, $paymentMethod, $paymentDate, $existingId
                ]);
            } else {
                $stmtInsert = $pdo->prepare("
                    INSERT INTO hr_payroll (
                        employee_id, salary_month, basic_salary, working_days, present_days,
                        approved_leaves, unpaid_leaves, unpaid_leave_deduction, total_duty_hours,
                        fuel_allowance, incentive, food_bills, bonus, bonus_reason,
                        advance_salary, loan_deduction, fines, fine_reason, wht_amount,
                        deductions, deduction_reason, net_salary, paid_amount, payable_amount,
                        form_no, increment_remarks, payment_status, payment_method, payment_date,
                        generated_by, created_at, updated_at
                    ) VALUES (
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, NOW(), NOW()
                    )
                ");
                $stmtInsert->execute([
                    $empId, $salaryMonth, $basicSalary, $workingDays, $presentDays,
                    $approvedLeaves, $unpaidLeaves, $unpaidLeaveDeduction, $dutyHours,
                    $fuelAllowance, $incentive, $foodBills, $bonus, $bonusReason,
                    $advanceSalary, $loanDeduction, $fines, $fineReason, $whtAmount,
                    $deductions, $deductionReason, $netSalary, $paidAmount, $payableAmount,
                    $formNo, $incrementRemarks, $paymentStatus, $paymentMethod, $paymentDate,
                    $currentUserId
                ]);
            }

            // When salary is disbursed / marked as paid, automatically settle advance salary and loan deductions
            if ($paymentStatus === 'paid') {
                // 1. Settle Advance Salary
                if ($advanceSalary > 0) {
                    $stmtAdv = $pdo->prepare("
                        SELECT id, amount, paid_amount 
                        FROM hr_loans 
                        WHERE employee_id = ? AND request_type = 'advance_salary' AND status IN ('approved', 'active')
                          AND deduction_start_month <= ?
                          AND PERIOD_DIFF(CAST(REPLACE(?, '-', '') AS UNSIGNED), CAST(REPLACE(deduction_start_month, '-', '') AS UNSIGNED)) < GREATEST(1, repayment_months)
                        ORDER BY id ASC
                    ");
                    $stmtAdv->execute([$empId, $salaryMonth, $salaryMonth]);
                    $advLoans = $stmtAdv->fetchAll();

                    $remainingToDeduct = $advanceSalary;
                    foreach ($advLoans as $al) {
                        if ($remainingToDeduct <= 0) break;
                        $loanBal = (float)$al['amount'] - (float)$al['paid_amount'];
                        if ($loanBal <= 0) continue;

                        $deductFromThis = min($loanBal, $remainingToDeduct);
                        $newPaidAmount = (float)$al['paid_amount'] + $deductFromThis;
                        $newStatus = ($newPaidAmount >= (float)$al['amount']) ? 'repaid' : 'approved';

                        $stmtUpd = $pdo->prepare("
                            UPDATE hr_loans 
                            SET paid_amount = ?, status = ?, action_at = NOW() 
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$newPaidAmount, $newStatus, $al['id']]);
                        $remainingToDeduct -= $deductFromThis;
                    }
                }

                // 2. Settle Monthly Loan Installment
                if ($loanDeduction > 0) {
                    $stmtLn = $pdo->prepare("
                        SELECT id, amount, paid_amount, monthly_deduction 
                        FROM hr_loans 
                        WHERE employee_id = ? AND request_type != 'advance_salary' AND status IN ('approved', 'active')
                          AND deduction_start_month <= ?
                          AND PERIOD_DIFF(CAST(REPLACE(?, '-', '') AS UNSIGNED), CAST(REPLACE(deduction_start_month, '-', '') AS UNSIGNED)) < GREATEST(1, repayment_months)
                        ORDER BY id ASC
                    ");
                    $stmtLn->execute([$empId, $salaryMonth, $salaryMonth]);
                    $regLoans = $stmtLn->fetchAll();

                    $remainingToDeduct = $loanDeduction;
                    foreach ($regLoans as $rl) {
                        if ($remainingToDeduct <= 0) break;
                        $loanBal = (float)$rl['amount'] - (float)$rl['paid_amount'];
                        if ($loanBal <= 0) continue;

                        $deductFromThis = min($loanBal, $remainingToDeduct);
                        $newPaidAmount = (float)$rl['paid_amount'] + $deductFromThis;
                        $newStatus = ($newPaidAmount >= (float)$rl['amount']) ? 'repaid' : 'approved';

                        $stmtUpd = $pdo->prepare("
                            UPDATE hr_loans 
                            SET paid_amount = ?, status = ?, action_at = NOW() 
                            WHERE id = ?
                        ");
                        $stmtUpd->execute([$newPaidAmount, $newStatus, $rl['id']]);
                        $remainingToDeduct -= $deductFromThis;
                    }
                }

                // 3. Auto-mark Approved Claims/Allowances (Fuel, Travel, Food Bills, Incentive, Bonus) as Paid with Salary
                $stmtClmPaid = $pdo->prepare("
                    UPDATE hr_claims 
                    SET status = 'paid', action_at = NOW(),
                        admin_notes = CONCAT(COALESCE(admin_notes, ''), IF(admin_notes IS NULL OR admin_notes = '', '', ' | '), '[Auto-marked Paid with Salary: ', ?, ']')
                    WHERE employee_id = ? AND salary_month = ? AND status = 'approved'
                ");
                $stmtClmPaid->execute([$salaryMonth, $empId, $salaryMonth]);
            }

            echo json_encode(['success' => true, 'message' => 'Payroll adjustments saved successfully.']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error saving payroll: ' . $e->getMessage()]);
        }
        break;

    case 'bulk_update_payroll_status':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: HR/Admin permission required.']);
            exit;
        }

        $salaryMonth = trim($data['salary_month'] ?? date('Y-m'));
        $paymentStatus = trim($data['payment_status'] ?? '');
        $items = $data['items'] ?? [];

        if (!in_array($paymentStatus, ['draft', 'approved', 'paid'], true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid payment status.']);
            exit;
        }
        if (!is_array($items) || count($items) === 0) {
            echo json_encode(['success' => false, 'message' => 'No staff records selected.']);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtCheck = $pdo->prepare("SELECT id, net_salary, payment_date FROM hr_payroll WHERE employee_id = ? AND salary_month = ?");
            $stmtUpdate = $pdo->prepare("
                UPDATE hr_payroll
                SET payment_status = ?,
                    paid_amount = ?,
                    payable_amount = ?,
                    payment_date = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmtInsert = $pdo->prepare("
                INSERT INTO hr_payroll (
                    employee_id, salary_month, basic_salary, working_days, present_days,
                    approved_leaves, unpaid_leaves, unpaid_leave_deduction, total_duty_hours,
                    fuel_allowance, incentive, food_bills, bonus, bonus_reason,
                    advance_salary, loan_deduction, fines, fine_reason, wht_amount,
                    deductions, deduction_reason, net_salary, paid_amount, payable_amount,
                    form_no, increment_remarks, payment_status, payment_method, payment_date,
                    generated_by, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, NOW(), NOW()
                )
            ");
            $stmtClmPaid = $pdo->prepare("
                UPDATE hr_claims
                SET status = 'paid', action_at = COALESCE(action_at, NOW())
                WHERE employee_id = ? AND salary_month = ? AND status = 'approved'
            ");

            $updatedCount = 0;
            $todayDate = date('Y-m-d');

            foreach ($items as $it) {
                $empId = (int)($it['employee_id'] ?? 0);
                if ($empId <= 0) continue;

                $basicSalary = (float)($it['basic_salary'] ?? 0.0);
                $fuelAllowance = (float)($it['fuel_allowance'] ?? 0.0);
                $incentive = (float)($it['incentive'] ?? 0.0);
                $foodBills = (float)($it['food_bills'] ?? 0.0);
                $bonus = (float)($it['bonus'] ?? 0.0);
                $advanceSalary = (float)($it['advance_salary'] ?? 0.0);
                $loanDeduction = (float)($it['loan_deduction'] ?? 0.0);
                $fines = (float)($it['fines'] ?? 0.0);
                $whtAmount = (float)($it['wht_amount'] ?? 0.0);
                $deductions = (float)($it['deductions'] ?? 0.0);
                $unpaidLeaveDed = (float)($it['unpaid_leave_deduction'] ?? 0.0);

                $netSalary = max(0, $basicSalary + ($fuelAllowance + $incentive + $bonus) - ($advanceSalary + $loanDeduction + $foodBills + $fines + $whtAmount + $deductions + $unpaidLeaveDed));
                $paidAmount = ($paymentStatus === 'paid') ? $netSalary : 0.00;
                $payableAmount = ($paymentStatus === 'paid') ? 0.00 : $netSalary;

                $stmtCheck->execute([$empId, $salaryMonth]);
                $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $effNet = (float)$existing['net_salary'] > 0 ? (float)$existing['net_salary'] : $netSalary;
                    $updPaid = ($paymentStatus === 'paid') ? $effNet : 0.00;
                    $updPayable = ($paymentStatus === 'paid') ? 0.00 : $effNet;
                    $payDate = ($paymentStatus === 'paid') ? ($existing['payment_date'] ?: $todayDate) : null;
                    $stmtUpdate->execute([$paymentStatus, $updPaid, $updPayable, $payDate, $existing['id']]);
                } else {
                    $payDate = ($paymentStatus === 'paid') ? $todayDate : null;
                    $payMethod = (stripos((string)($it['bank_name'] ?? ''), 'cash') !== false || stripos((string)($it['bank_account_no'] ?? ''), 'cash') !== false) ? 'Cash' : 'Bank Transfer';
                    $stmtInsert->execute([
                        $empId,
                        $salaryMonth,
                        $basicSalary,
                        (int)($it['working_days'] ?? 30),
                        (int)($it['present_days'] ?? 0),
                        (int)($it['approved_leaves'] ?? 0),
                        (int)($it['unpaid_leaves'] ?? 0),
                        $unpaidLeaveDed,
                        (float)($it['total_duty_hours'] ?? 0.0),
                        $fuelAllowance,
                        $incentive,
                        $foodBills,
                        $bonus,
                        trim($it['bonus_reason'] ?? ''),
                        $advanceSalary,
                        $loanDeduction,
                        $fines,
                        trim($it['fine_reason'] ?? ''),
                        $whtAmount,
                        $deductions,
                        trim($it['deduction_reason'] ?? ''),
                        $netSalary,
                        $paidAmount,
                        $payableAmount,
                        trim($it['form_no'] ?? ''),
                        trim($it['increment_remarks'] ?? ''),
                        $paymentStatus,
                        $payMethod,
                        $payDate,
                        $currentUserId
                    ]);
                }

                if ($paymentStatus === 'paid') {
                    $stmtClmPaid->execute([$empId, $salaryMonth]);
                }
                $updatedCount++;
            }

            $pdo->commit();

            if ($paymentStatus === 'paid') {
                autoSyncLoansWithPayrollCycle($pdo);
            }

            $label = $paymentStatus === 'paid' ? 'Paid' : ($paymentStatus === 'approved' ? 'Approved' : 'Draft');
            echo json_encode([
                'success' => true,
                'updated_count' => $updatedCount,
                'message' => "Updated {$updatedCount} payroll record(s) to {$label}."
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Database error updating payroll status: ' . $e->getMessage()]);
        }
        break;

    // ================= 7. FUEL, TRAVEL, FOOD & INCENTIVE CLAIMS =================
    case 'get_claims':
        // Self-healing Auto-Sync:
        // 1. Mark approved claims as paid when their salary month is marked paid in payroll
        // 2. Also auto-settle past disbursed salary months (aligned to 7th–10th salary disbursement calendar)
        try {
            $pdo->exec("
                UPDATE hr_claims c
                JOIN hr_payroll p ON c.employee_id = p.employee_id AND c.salary_month = p.salary_month
                SET c.status = 'paid', c.action_at = COALESCE(c.action_at, NOW())
                WHERE c.status = 'approved' AND p.payment_status = 'paid'
            ");
            $dayOfMonth = (int)date('j');
            $settledCutoffMonth = ($dayOfMonth >= 11)
                ? date('Y-m', strtotime('first day of -1 month'))
                : date('Y-m', strtotime('first day of -2 month'));
            $stmtCycle = $pdo->prepare("
                UPDATE hr_claims
                SET status = 'paid', action_at = COALESCE(action_at, NOW())
                WHERE status = 'approved' AND salary_month <= ?
            ");
            $stmtCycle->execute([$settledCutoffMonth]);
        } catch (\Exception $e) {
            // Non-blocking sync
        }

        $statusFilter = $_GET['status'] ?? 'all';
        $typeFilter = $_GET['claim_type'] ?? 'all';
        $monthFilter = $_GET['month'] ?? '';
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';
        $empFilter = (int)($_GET['employee_id'] ?? 0);

        $whereClauses = ["1=1"];
        $params = [];

        if (!$canManageHr && !$isHod) {
            $whereClauses[] = "c.employee_id = ?";
            $params[] = $currentUserId;
        } elseif ($isHod && !$canManageHr) {
            $whereClauses[] = "(c.employee_id = ? OR e.department_id = ?)";
            $params[] = $currentUserId;
            $params[] = $userDeptId;
        }

        if ($statusFilter !== 'all') {
            $whereClauses[] = "c.status = ?";
            $params[] = $statusFilter;
        }

        if ($typeFilter !== 'all') {
            $whereClauses[] = "c.claim_type = ?";
            $params[] = $typeFilter;
        }

        if ($monthFilter) {
            $whereClauses[] = "c.salary_month = ?";
            $params[] = $monthFilter;
        }

        if ($startDate) {
            $whereClauses[] = "c.claim_date >= ?";
            $params[] = $startDate;
        }

        if ($endDate) {
            $whereClauses[] = "c.claim_date <= ?";
            $params[] = $endDate;
        }

        if ($empFilter > 0 && ($canManageHr || $isHod)) {
            $whereClauses[] = "c.employee_id = ?";
            $params[] = $empFilter;
        }

        $whereSql = implode(' AND ', $whereClauses);

        $sql = "
            SELECT 
                c.*,
                e.name as employee_name,
                e.designation,
                e.avatar,
                d.name as department_name,
                COALESCE(p.emp_code, CONCAT('DP-', LPAD(e.id, 3, '0'))) as emp_code,
                act.name as action_by_name
            FROM hr_claims c
            JOIN employees e ON c.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN employees act ON c.action_by = act.id
            WHERE {$whereSql}
            ORDER BY c.claim_date DESC, c.id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $claims = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Summary calculations
        $totalFuel = 0.00;
        $totalFood = 0.00;
        $totalIncentive = 0.00;
        $pendingCount = 0;

        foreach ($claims as $clm) {
            $amt = (float)$clm['amount'];
            if ($clm['status'] === 'pending') {
                $pendingCount++;
            }
            if ($clm['status'] === 'approved' || $clm['status'] === 'paid') {
                if (in_array($clm['claim_type'], ['fuel', 'travel', 'mobile', 'other'])) {
                    $totalFuel += $amt;
                } elseif ($clm['claim_type'] === 'food_bills') {
                    $totalFood += $amt;
                } elseif (in_array($clm['claim_type'], ['incentive', 'bonus'])) {
                    $totalIncentive += $amt;
                }
            }
        }

        echo json_encode([
            'success' => true,
            'claims' => $claims,
            'stats' => [
                'total_claims' => count($claims),
                'pending_count' => $pendingCount,
                'total_fuel_amount' => $totalFuel,
                'total_food_amount' => $totalFood,
                'total_incentive_amount' => $totalIncentive
            ]
        ]);
        break;

    case 'add_claim':
        $isManager = $canManageHr || $isHod;
        $empId = (int)($data['employee_id'] ?? $currentUserId);
        $claimType = $data['claim_type'] ?? 'fuel';

        // Staff members can ONLY submit expense reimbursement claims for themselves
        if (!$isManager) {
            $empId = $currentUserId;
            if (in_array($claimType, ['incentive', 'bonus'])) {
                echo json_encode(['success' => false, 'message' => 'Staff members cannot self-assign incentives or bonuses.']);
                exit;
            }
        }

        $amount = (float)($data['amount'] ?? 0);
        $claimDate = !empty($data['claim_date']) ? $data['claim_date'] : date('Y-m-d');
        $salaryMonth = !empty($data['salary_month']) ? $data['salary_month'] : date('Y-m', strtotime($claimDate));
        $receiptNo = trim($data['receipt_no'] ?? '');
        $reason = trim($data['reason'] ?? '');
        $autoApprove = !empty($data['auto_approve']);

        if ($empId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Please select an employee.']);
            exit;
        }
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Amount must be greater than zero.']);
            exit;
        }
        if (!$reason) {
            echo json_encode(['success' => false, 'message' => 'Please provide the purpose, route, or reason for this claim.']);
            exit;
        }

        $validTypes = ['fuel', 'travel', 'mobile', 'incentive', 'food_bills', 'bonus', 'other'];
        if (!in_array($claimType, $validTypes)) {
            $claimType = 'fuel';
        }

        // Determine status
        $status = 'pending';
        $actionBy = null;
        $actionAt = null;

        if ($canManageHr || ($isHod && $autoApprove)) {
            $status = 'approved';
            $actionBy = $currentUserId;
            $actionAt = date('Y-m-d H:i:s');

            // If salary for this employee and month is already paid, directly mark as paid
            $stmtPayCheck = $pdo->prepare("SELECT payment_status FROM hr_payroll WHERE employee_id = ? AND salary_month = ?");
            $stmtPayCheck->execute([$empId, $salaryMonth]);
            $payRec = $stmtPayCheck->fetch();
            if ($payRec && $payRec['payment_status'] === 'paid') {
                $status = 'paid';
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO hr_claims 
                (employee_id, claim_type, amount, claim_date, salary_month, receipt_no, reason, status, action_by, action_at)
            VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $empId, $claimType, $amount, $claimDate, $salaryMonth, $receiptNo, $reason, $status, $actionBy, $actionAt
        ]);

        $statusMsg = ($status === 'approved') ? 'approved & recorded' : 'submitted for review';
        echo json_encode(['success' => true, 'message' => "Claim successfully {$statusMsg}."]);
        break;

    case 'update_claim_status':
        if (!$canManageHr && !$isHod) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $claimId = (int)($data['claim_id'] ?? 0);
        $status = $data['status'] ?? 'approved';
        $adminNotes = trim($data['admin_notes'] ?? '');

        if (!in_array($status, ['pending', 'approved', 'rejected', 'paid', 'waived'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid claim status.']);
            exit;
        }

        $stmtCheckClaim = $pdo->prepare("SELECT * FROM hr_claims WHERE id = ?");
        $stmtCheckClaim->execute([$claimId]);
        $claimRec = $stmtCheckClaim->fetch(PDO::FETCH_ASSOC);
        if (!$claimRec) {
            echo json_encode(['success' => false, 'message' => 'Claim record not found.']);
            exit;
        }

        if ($status === 'waived') {
            $waiveNote = $adminNotes !== '' ? $adminNotes : 'Waived off by HR / Management';
            $stmt = $pdo->prepare("
                UPDATE hr_claims 
                SET status = 'waived', admin_notes = ?, action_by = ?, action_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$waiveNote, $currentUserId, $claimId]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE hr_claims 
                SET status = ?, admin_notes = COALESCE(NULLIF(?, ''), admin_notes), action_by = ?, action_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $adminNotes, $currentUserId, $claimId]);
        }

        // Sync any unpaid draft payroll row for this employee & salary month immediately
        try {
            $stmtSyncPay = $pdo->prepare("
                UPDATE hr_payroll pay
                SET
                    pay.fuel_allowance = COALESCE((SELECT SUM(amount) FROM hr_claims WHERE employee_id = pay.employee_id AND salary_month = pay.salary_month AND status IN ('approved', 'paid') AND claim_type IN ('fuel', 'travel', 'mobile', 'other')), 0.00),
                    pay.incentive = COALESCE((SELECT SUM(amount) FROM hr_claims WHERE employee_id = pay.employee_id AND salary_month = pay.salary_month AND status IN ('approved', 'paid') AND claim_type = 'incentive'), 0.00),
                    pay.food_bills = COALESCE((SELECT SUM(amount) FROM hr_claims WHERE employee_id = pay.employee_id AND salary_month = pay.salary_month AND status IN ('approved', 'paid') AND claim_type = 'food_bills'), 0.00),
                    pay.bonus = COALESCE((SELECT SUM(amount) FROM hr_claims WHERE employee_id = pay.employee_id AND salary_month = pay.salary_month AND status IN ('approved', 'paid') AND claim_type = 'bonus'), 0.00)
                WHERE pay.employee_id = ?
                  AND pay.salary_month = ?
                  AND COALESCE(pay.payment_status, 'draft') != 'paid'
            ");
            $stmtSyncPay->execute([$claimRec['employee_id'], $claimRec['salary_month']]);
        } catch (Exception $e) {}

        echo json_encode(['success' => true, 'message' => "Claim marked as {$status}."]);
        break;

    case 'delete_claim':
        if (!$canManageHr) {
            echo json_encode(['success' => false, 'message' => 'Access denied: Admin/HR permission required.']);
            exit;
        }

        $claimId = (int)($data['claim_id'] ?? 0);
        $stmtCheckDel = $pdo->prepare("SELECT status FROM hr_claims WHERE id = ?");
        $stmtCheckDel->execute([$claimId]);
        $claimRow = $stmtCheckDel->fetch(PDO::FETCH_ASSOC);
        if (!$claimRow) {
            echo json_encode(['success' => false, 'message' => 'Record not found.']);
            exit;
        }
        if (in_array($claimRow['status'], ['approved', 'paid', 'waived'], true)) {
            echo json_encode(['success' => false, 'message' => 'Approved, settled, or waived payroll claims cannot be deleted for audit integrity.']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM hr_claims WHERE id = ?");
        $stmt->execute([$claimId]);

        echo json_encode(['success' => true, 'message' => 'Claim record deleted successfully.']);
        break;

    default:
        echo json_encode(['error' => 'Invalid or missing action in HR API']);
        break;
}

