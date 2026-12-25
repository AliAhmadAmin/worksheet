<?php
/**
 * Hourly Sheet API: Entries CRUD, Lock/Unlock, Print Data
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

$currentUserRole = $currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee');
$isSuperAdmin = ($currentUserRole === 'super_admin' || $currentUserRole === 'admin');
$isHod = ($currentUserRole === 'hod');
$canUnlock = $isSuperAdmin || $isHod || !empty($currentUserObj['can_unlock_sheets']);
$canInspect = $isSuperAdmin || $isHod || !empty($currentUserObj['can_inspect_sheets']) || !empty($currentUserObj['can_log_mistakes']);

if (in_array($action, ['get_sheet', 'get_day_summary', 'get_range_summary', 'print_sheet'])) {
    session_write_close();
}

switch ($action) {
    case 'get_sheet':
        $empId = (int)($_GET['employee_id'] ?? $currentUserId);
        $date = $_GET['date'] ?? date('Y-m-d');

        // Opportunistic biometric sync when viewing today's sheet
        if ($date === date('Y-m-d')) {
            try {
                // Fast check: if this employee has not checked in yet today, use a responsive 15s throttle
                // and wait up to 5s for any in-flight sync so employees immediately see their machine punch on login
                $stmtPreCheck = $pdo->prepare("SELECT check_in_time FROM daily_sheets WHERE employee_id = ? AND sheet_date = ? LIMIT 1");
                $stmtPreCheck->execute([$empId, $date]);
                $existingIn = $stmtPreCheck->fetchColumn();
                $needsImmediateCheckIn = empty($existingIn);

                require_once __DIR__ . '/../includes/ZKTecoAttendanceService.php';
                require_once __DIR__ . '/../includes/ZKTecoMdbService.php';
                $zkMdb = new ZKTecoMdbService($pdo);
                if ($needsImmediateCheckIn) {
                    $zkMdb->syncIncremental(false, 15, true);
                } else {
                    $zkMdb->syncIncremental(false);
                }
            } catch (Throwable $t) {}
        }

        // Fetch employee details
        $empStmt = $pdo->prepare("
            SELECT e.*, d.name as department_name, t.name as team_name 
            FROM employees e 
            LEFT JOIN departments d ON e.department_id = d.id 
            LEFT JOIN teams t ON e.team_id = t.id 
            WHERE e.id = ?
        ");
        $empStmt->execute([$empId]);
        $employee = $empStmt->fetch();

        if (!$employee) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found']);
            exit;
        }

        // HOD permission check: HOD can only access their own sheet or sheets of employees in their department
        $managedDeptIds = [];
        if ($isHod || !$isSuperAdmin) {
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
        }

        if ($isHod && $empId !== (int)$currentUserId && !$isSuperAdmin) {
            $targetDeptId = (int)($employee['department_id'] ?? 0);
            if (!in_array($targetDeptId, $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'HODs can only view worksheets for employees in their own department.']);
                exit;
            }
        }

        // Fetch or create daily sheet
        $sheetStmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $sheetStmt->execute([$empId, $date]);
        $sheet = $sheetStmt->fetch();

        // Self-heal: Sync biometric_in_time into check_in_time if check_in_time is missing
        if ($sheet && empty($sheet['check_in_time']) && !empty($sheet['biometric_in_time'])) {
            try {
                $pdo->prepare("UPDATE daily_sheets SET check_in_time = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$sheet['biometric_in_time'], $sheet['id']]);
                $sheet['check_in_time'] = $sheet['biometric_in_time'];
            } catch (Throwable $e) {}
        }

        // Self-heal: If check_in_time is still missing, check if a valid biometric check-in punch exists in zkteco_attendance_logs for this date
        if (!$sheet || empty($sheet['check_in_time'])) {
            try {
                $curSheetId = $sheet ? (int)$sheet['id'] : 0;
                $stmtFindIn = $pdo->prepare("
                    SELECT id, punch_time, punch_state, verify_type
                    FROM zkteco_attendance_logs
                    WHERE employee_id = ?
                      AND punch_date = ?
                      AND punch_state IN ('check_in', 'auto')
                      AND (remarks IS NULL OR remarks NOT LIKE '%Overnight%')
                      AND (
                          sheet_id IS NULL
                          OR sheet_id = ?
                          OR NOT EXISTS (
                              SELECT 1 FROM daily_sheets ds_other
                              WHERE ds_other.id = zkteco_attendance_logs.sheet_id
                                AND ds_other.sheet_date != ?
                          )
                      )
                    ORDER BY punch_time ASC
                    LIMIT 1
                ");
                $stmtFindIn->execute([$empId, $date, $curSheetId, $date]);
                $foundIn = $stmtFindIn->fetch(PDO::FETCH_ASSOC);

                if ($foundIn && !empty($foundIn['punch_time'])) {
                    $inTs = strtotime($foundIn['punch_time']);
                    $inFmt = $inTs ? date('h:i A', $inTs) : null;
                    if ($inFmt) {
                        if ($sheet) {
                            $pdo->prepare("
                                UPDATE daily_sheets
                                SET check_in_time = ?,
                                    biometric_in_time = COALESCE(NULLIF(biometric_in_time, ''), ?),
                                    updated_at = CURRENT_TIMESTAMP
                                WHERE id = ?
                            ")->execute([$inFmt, $inFmt, $sheet['id']]);
                            $sheet['check_in_time'] = $inFmt;
                            if (empty($sheet['biometric_in_time'])) $sheet['biometric_in_time'] = $inFmt;
                        } else {
                            $vType = $foundIn['verify_type'] ?: 'fingerprint';
                            $pdo->prepare("
                                INSERT INTO daily_sheets (employee_id, sheet_date, check_in_time, biometric_in_time, remarks, is_locked)
                                VALUES (?, ?, ?, ?, ?, 0)
                            ")->execute([$empId, $date, $inFmt, $inFmt, "[Biometric {$vType}] In at {$inFmt}"]);
                            $sheetStmt->execute([$empId, $date]);
                            $sheet = $sheetStmt->fetch();
                        }
                    }
                }
            } catch (Throwable $e) {}
        }

        // Self-heal: If check_out_time exists but is earlier than check_in_time on the same day (inverted/accidental checkout punch)
        if ($sheet && !empty($sheet['check_in_time']) && !empty($sheet['check_out_time'])) {
            $inTs = strtotime($date . ' ' . $sheet['check_in_time']);
            $outTs = strtotime($date . ' ' . $sheet['check_out_time']);
            if ($inTs && $outTs && $outTs < $inTs) {
                $inH = (int)date('H', $inTs);
                $outH = (int)date('H', $outTs);
                $isLegitOvernight = ($inH >= 11 && $outH < 12);
                if (!$isLegitOvernight) {
                    $pdo->prepare("
                        UPDATE daily_sheets 
                        SET check_out_time = NULL, 
                            biometric_out_time = NULL, 
                            biometric_duty_hours = NULL, 
                            biometric_duty_seconds = 0, 
                            total_duty_hours = NULL, 
                            total_duty_seconds = 0, 
                            is_locked = 0, 
                            locked_at = NULL 
                        WHERE id = ?
                    ")->execute([$sheet['id']]);

                    $sheet['check_out_time'] = null;
                    $sheet['biometric_out_time'] = null;
                    $sheet['biometric_duty_hours'] = null;
                    $sheet['biometric_duty_seconds'] = 0;
                    $sheet['total_duty_hours'] = null;
                    $sheet['total_duty_seconds'] = 0;
                    $sheet['is_locked'] = 0;
                    $sheet['locked_at'] = null;
                }
            }
        }

        // Auto-heal missing check_out_time from biometric logs if a valid checkout punch exists
        if ($sheet && !empty($sheet['check_in_time']) && empty($sheet['check_out_time'])) {
            try {
                $inTs = strtotime($date . ' ' . $sheet['check_in_time']);
                $nextDay = date('Y-m-d', strtotime($date . ' +1 day'));
                // Look for checkout punch between in_time and next day noon (12:00 PM)
                $stmtFindOut = $pdo->prepare("
                    SELECT punch_time, formatted_time 
                    FROM zkteco_attendance_logs 
                    WHERE employee_id = ? 
                      AND punch_time > ? 
                      AND punch_time <= ? 
                      AND punch_state IN ('check_out', 'auto') 
                    ORDER BY punch_time DESC 
                    LIMIT 1
                ");
                $stmtFindOut->execute([$empId, date('Y-m-d H:i:s', $inTs), $nextDay . ' 12:00:00']);
                $foundOut = $stmtFindOut->fetch(PDO::FETCH_ASSOC);

                if ($foundOut && !empty($foundOut['punch_time'])) {
                    $outTs = strtotime($foundOut['punch_time']);
                    $dutySec = max(0, $outTs - $inTs);
                    // Accidental double-punch guard: only treat as checkout if at least 5 minutes of duty elapsed
                    if ($dutySec >= 300) {
                        $h = floor($dutySec / 3600);
                        $m = floor(($dutySec % 3600) / 60);
                        $dutyFmt = sprintf('%02d:%02d:00', $h, $m);
                        $outFmt = date('h:i A', $outTs);

                        $pdo->prepare("
                            UPDATE daily_sheets 
                            SET check_out_time = ?, 
                                biometric_out_time = ?, 
                                biometric_duty_hours = ?, 
                                biometric_duty_seconds = ?, 
                                total_duty_hours = ?, 
                                total_duty_seconds = ?, 
                                is_locked = 1, 
                                locked_at = CURRENT_TIMESTAMP 
                            WHERE id = ?
                        ")->execute([$outFmt, $outFmt, $dutyFmt, $dutySec, $dutyFmt, $dutySec, $sheet['id']]);

                        $sheet['check_out_time'] = $outFmt;
                        $sheet['biometric_out_time'] = $outFmt;
                        $sheet['biometric_duty_hours'] = $dutyFmt;
                        $sheet['biometric_duty_seconds'] = $dutySec;
                        $sheet['total_duty_hours'] = $dutyFmt;
                        $sheet['total_duty_seconds'] = $dutySec;
                        $sheet['is_locked'] = 1;
                    }
                }
            } catch (Throwable $e) {}
        }

        $entries = [];
        if ($sheet) {
            $entriesStmt = $pdo->prepare("SELECT * FROM sheet_entries WHERE sheet_id = ? ORDER BY id ASC");
            $entriesStmt->execute([$sheet['id']]);
            $entries = $entriesStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($entries as &$entry) {
                if (!empty($entry['custom_data'])) {
                    $entry['custom_data'] = json_decode($entry['custom_data'], true) ?: [];
                } else {
                    $entry['custom_data'] = [];
                }
            }
            unset($entry);
        }

        // Fetch quality mistakes recorded for this sheet / employee on this date
        $sheetMistakes = [];
        $monthlyMistakesCount = 0;
        $yearlyMistakesCount = 0;
        try {
            $sheetIdVal = $sheet ? (int)$sheet['id'] : 0;
            $stmtSheetMistakes = $pdo->prepare("
                SELECT em.*, u.name as logged_by_name, u.role as logged_by_role 
                FROM employee_mistakes em 
                LEFT JOIN employees u ON em.logged_by = u.id 
                WHERE (em.sheet_id = ? AND ? > 0) OR (em.employee_id = ? AND em.mistake_date = ?)
                ORDER BY em.id ASC
            ");
            $stmtSheetMistakes->execute([$sheetIdVal, $sheetIdVal, $empId, $date]);
            $sheetMistakes = $stmtSheetMistakes->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // Monthly mistakes count
            $stmtMCount = $pdo->prepare("SELECT COUNT(*) FROM employee_mistakes WHERE employee_id = ? AND DATE_FORMAT(mistake_date, '%Y-%m') = ?");
            $stmtMCount->execute([$empId, date('Y-m', strtotime($date))]);
            $monthlyMistakesCount = (int)$stmtMCount->fetchColumn();

            // Yearly mistakes count
            $stmtYCount = $pdo->prepare("SELECT COUNT(*) FROM employee_mistakes WHERE employee_id = ? AND YEAR(mistake_date) = ?");
            $stmtYCount->execute([$empId, date('Y', strtotime($date))]);
            $yearlyMistakesCount = (int)$stmtYCount->fetchColumn();
        } catch (Exception $e) {}

        // Fetch dynamic columns for this employee's department
        $empDeptId = (int)($employee['department_id'] ?? 0);
        if ($empDeptId <= 0) $empDeptId = 2;

        require_once __DIR__ . '/../includes/worksheet_columns_helper.php';
        $columns = getDepartmentWorksheetColumns($pdo, $empDeptId, false);

        // Check if there is an active unclosed overnight shift from recent dates (e.g. checked in last night)
        $activeOvernightSheet = null;
        if ($date === date('Y-m-d') && (!$sheet || empty($sheet['check_in_time']))) {
            $yStmt = $pdo->prepare("
                SELECT * FROM daily_sheets 
                WHERE employee_id = ? 
                  AND check_in_time IS NOT NULL 
                  AND (check_out_time IS NULL OR check_out_time = '')
                  AND (is_locked = 0 OR is_locked IS NULL)
                  AND sheet_date < ?
                ORDER BY sheet_date DESC 
                LIMIT 1
            ");
            $yStmt->execute([$empId, $date]);
            $ySheet = $yStmt->fetch();
            if ($ySheet) {
                $inDateTime = strtotime($ySheet['sheet_date'] . ' ' . $ySheet['check_in_time']);
                if ($inDateTime && (time() - $inDateTime) <= 129600) { // within 36 hours
                    $activeOvernightSheet = $ySheet;
                }
            }
        }

        $isLocked = $sheet ? (int)$sheet['is_locked'] : 0;
        $isAdminOrHod = $isSuperAdmin || ($isHod && in_array((int)$employee['department_id'], $managedDeptIds, true));
        $isSelf = ($empId === (int)$currentUserId);
        $canManageOtherSheets = $isAdminOrHod || !empty($currentUserObj['can_unlock_sheets']);
        $canEditThisSheet = $isSelf ? ($isLocked === 0) : ($canManageOtherSheets && ($isLocked === 0 || $isAdminOrHod));
        $isReadOnlyInspection = (!$isSelf && !$canManageOtherSheets && $canInspect);

        // Calculate monthly off-days taken by this employee in the month of the selected date
        $monthPrefix = date('Y-m', strtotime($date));
        $stmtOffCount = $pdo->prepare("SELECT COUNT(*) FROM daily_sheets WHERE employee_id = ? AND sheet_date LIKE ? AND day_type = 'holiday'");
        $stmtOffCount->execute([$empId, "$monthPrefix%"]);
        $monthlyOffDaysTaken = (int)$stmtOffCount->fetchColumn();

        // Standard monthly off-days quota (default 4 for 24/7 rotational shifts)
        $monthlyOffDaysAllowed = isset($employee['monthly_off_days']) && (int)$employee['monthly_off_days'] > 0 
            ? (int)$employee['monthly_off_days'] 
            : 4;

        // Check if there is an approved HR leave for this date
        $approvedLeave = null;
        try {
            $stmtLeave = $pdo->prepare("
                SELECT id, leave_type, start_date, end_date, days_count, reason 
                FROM hr_leaves 
                WHERE employee_id = ? 
                  AND status = 'approved' 
                  AND ? BETWEEN start_date AND end_date 
                LIMIT 1
            ");
            $stmtLeave->execute([$empId, $date]);
            $approvedLeave = $stmtLeave->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            $approvedLeave = null;
        }

        // Query Duty Roster for this employee and month
        $rosterStmt = $pdo->prepare("
            SELECT * FROM duty_rosters 
            WHERE employee_id = ? AND roster_month = ?
            LIMIT 1
        ");
        $rosterStmt->execute([$empId, $monthPrefix]);
        $rosterEntry = $rosterStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $scheduledShift = $rosterEntry['shift_timing'] ?? null;
        $scheduledWeeklyOff = $rosterEntry['weekly_off'] ?? null;
        $isScheduledOff = false;

        if ($scheduledWeeklyOff) {
            $dayOfWeek = date('l', strtotime($date)); // e.g. 'Sunday', 'Saturday', 'Monday'
            if (strcasecmp($dayOfWeek, $scheduledWeeklyOff) === 0) {
                $isScheduledOff = true;
            } elseif (stripos($scheduledWeeklyOff, 'Once in Month') !== false && !empty($rosterEntry['off_dates_json'])) {
                $offDates = json_decode($rosterEntry['off_dates_json'], true) ?: [];
                if (in_array($date, $offDates, true)) {
                    $isScheduledOff = true;
                }
            }
        }

        // Apply date-specific temporary shift override if scheduled for this date
        try {
            $ovStmt = $pdo->prepare("
                SELECT shift_timing FROM duty_roster_overrides
                WHERE employee_id = ? AND ? BETWEEN start_date AND end_date
                ORDER BY id DESC LIMIT 1
            ");
            $ovStmt->execute([$empId, $date]);
            $ovShift = $ovStmt->fetchColumn();
            if (!empty($ovShift)) {
                $scheduledShift = trim($ovShift);
                if (strcasecmp($scheduledShift, 'OFF') === 0) {
                    $isScheduledOff = true;
                } else {
                    $isScheduledOff = false;
                }
            }
        } catch (Exception $e) {}

        // Determine effective day type:
        // If daily_sheets has an explicit day_type: use it.
        // Else if isScheduledOff and no active check-in exists: automatically default to holiday (rest day).
        $effectiveDayType = 'working';
        if ($sheet && !empty($sheet['day_type'])) {
            $effectiveDayType = $sheet['day_type'];
        } elseif ($isScheduledOff && (!$sheet || empty($sheet['check_in_time']))) {
            $effectiveDayType = 'holiday';
        }

        // Look up holiday marker employee name if set
        $holidayMarkerName = null;
        if ($sheet && !empty($sheet['holiday_marked_by'])) {
            try {
                $mStmt = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
                $mStmt->execute([(int)$sheet['holiday_marked_by']]);
                $holidayMarkerName = $mStmt->fetchColumn() ?: null;
            } catch (Exception $e) {
                $holidayMarkerName = null;
            }
        }

        // Look up Sub-HOD checker name if sheet is checked
        $subHodCheckedByName = null;
        if (!empty($sheet['sub_hod_checked_by'])) {
            try {
                $stName = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
                $stName->execute([(int)$sheet['sub_hod_checked_by']]);
                $subHodCheckedByName = $stName->fetchColumn() ?: null;
            } catch (Exception $e) {
                $subHodCheckedByName = null;
            }
        }

        // Look up HOD checker name if sheet is checked
        $hodCheckedByName = null;
        if (!empty($sheet['hod_checked_by'])) {
            try {
                $stName = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
                $stName->execute([(int)$sheet['hod_checked_by']]);
                $hodCheckedByName = $stName->fetchColumn() ?: null;
            } catch (Exception $e) {
                $hodCheckedByName = null;
            }
        }

        // Fetch department metadata, hierarchy & HOD verification settings
        $empDeptParentId = null;
        $empDeptHodId = null;
        $parentDeptName = null;
        $parentDeptHodId = null;
        $deptRequireCheck = 0;
        $deptBlockPrint = 0;

        try {
            $deptSettingsStmt = $pdo->prepare("
                SELECT d.id, d.name, d.parent_id, d.hod_id, d.require_hod_sheet_check, d.block_print_before_hod_check,
                       p.name as parent_name, p.hod_id as parent_hod_id, p.require_hod_sheet_check as parent_require_check, p.block_print_before_hod_check as parent_block_print
                FROM departments d
                LEFT JOIN departments p ON d.parent_id = p.id
                WHERE d.id = ?
            ");
            $deptSettingsStmt->execute([$empDeptId]);
            $deptSettings = $deptSettingsStmt->fetch(PDO::FETCH_ASSOC);
            if ($deptSettings) {
                $empDeptParentId = !empty($deptSettings['parent_id']) ? (int)$deptSettings['parent_id'] : null;
                $empDeptHodId = !empty($deptSettings['hod_id']) ? (int)$deptSettings['hod_id'] : null;
                $parentDeptName = $deptSettings['parent_name'] ?? null;
                $parentDeptHodId = !empty($deptSettings['parent_hod_id']) ? (int)$deptSettings['parent_hod_id'] : null;

                $deptRequireCheck = (int)($deptSettings['require_hod_sheet_check'] ?? $deptSettings['parent_require_check'] ?? 0);
                $deptBlockPrint = (int)($deptSettings['block_print_before_hod_check'] ?? $deptSettings['parent_block_print'] ?? 0);
            }
        } catch (Exception $e) {}

        // Determine if this worksheet requires Dual Approval:
        // Employee belongs to a child department (parent_id > 0) AND employee is not the Sub-HOD himself
        $isChildDept = ($empDeptParentId !== null && $empDeptParentId > 0);
        $isEmpTheSubHod = ($isChildDept && $empId === $empDeptHodId);
        $requiresDualApproval = ($isChildDept && !$isEmpTheSubHod);

        $isSubHodChecked = !empty($sheet['is_sub_hod_checked']) ? 1 : 0;
        $isHodChecked = !empty($sheet['is_hod_checked']) ? 1 : 0;

        // Permissions for current user (cannot verify self)
        $isSelfInspection = ($currentUserId === $empId);

        // Can mark Sub-HOD check:
        $canMarkSubHodCheck = false;
        if (!$isSelfInspection) {
            if ($isSuperAdmin) {
                $canMarkSubHodCheck = true;
            } elseif ($isChildDept && $currentUserId === $empDeptHodId) {
                $canMarkSubHodCheck = true;
            } elseif ($isHod && in_array($empDeptId, $managedDeptIds, true)) {
                $canMarkSubHodCheck = true;
            }
        }

        // Can mark Final HOD check:
        $canMarkFinalCheck = false;
        if (!$isSelfInspection) {
            if ($isSuperAdmin) {
                $canMarkFinalCheck = true;
            } elseif ($isChildDept) {
                // For child department, only Parent HOD (or admin) can give final approval!
                if ($parentDeptHodId && $currentUserId === $parentDeptHodId) {
                    $canMarkFinalCheck = true;
                } elseif ($isHod && in_array($empDeptParentId, $managedDeptIds, true)) {
                    $canMarkFinalCheck = true;
                }
            } else {
                // Standalone / parent department
                if ($empDeptHodId && $currentUserId === $empDeptHodId) {
                    $canMarkFinalCheck = true;
                } elseif ($isHod && in_array($empDeptId, $managedDeptIds, true)) {
                    $canMarkFinalCheck = true;
                }
            }
        }

        // Overall approval status
        if ($requiresDualApproval) {
            if ($isHodChecked === 1) {
                $overallApprovalStatus = 'fully_approved';
            } elseif ($isSubHodChecked === 1) {
                $overallApprovalStatus = 'sub_hod_approved';
            } else {
                $overallApprovalStatus = 'pending_sub_hod';
            }
        } else {
            if ($isHodChecked === 1) {
                $overallApprovalStatus = 'fully_approved';
            } else {
                $overallApprovalStatus = 'pending_hod';
            }
        }

        $canPrint = ($isHodChecked === 1) || ($deptBlockPrint === 0) || $isAdminOrHod;

        echo json_encode([
            'success' => true,
            'employee' => $employee,
            'sheet' => $sheet,
            'entries' => $entries,
            'columns' => $columns,
            'is_locked' => $isLocked,
            'requires_dual_approval' => $requiresDualApproval,
            'is_child_department' => $isChildDept,
            'is_sub_hod_employee' => $isEmpTheSubHod,
            'overall_approval_status' => $overallApprovalStatus,
            'is_sub_hod_checked' => $isSubHodChecked,
            'sub_hod_checked_by' => $sheet['sub_hod_checked_by'] ?? null,
            'sub_hod_checked_by_name' => $subHodCheckedByName,
            'sub_hod_checked_at' => !empty($sheet['sub_hod_checked_at']) ? date('d-M-Y h:i A', strtotime($sheet['sub_hod_checked_at'])) : null,
            'can_mark_sub_hod_check' => $canMarkSubHodCheck,
            'is_hod_checked' => $isHodChecked,
            'hod_checked_by' => $sheet['hod_checked_by'] ?? null,
            'hod_checked_by_name' => $hodCheckedByName,
            'hod_checked_at' => !empty($sheet['hod_checked_at']) ? date('d-M-Y h:i A', strtotime($sheet['hod_checked_at'])) : null,
            'can_mark_check' => ($canMarkFinalCheck || $canMarkSubHodCheck),
            'can_mark_final_check' => $canMarkFinalCheck,
            'parent_department_name' => $parentDeptName,
            'department_settings' => [
                'require_hod_sheet_check' => $deptRequireCheck,
                'block_print_before_hod_check' => $deptBlockPrint
            ],
            'can_print' => $canPrint,
            'active_overnight_sheet' => $activeOvernightSheet,
            'can_edit' => $canEditThisSheet,
            'can_edit_after_lock' => $isSelf ? ($isLocked === 0) : $canManageOtherSheets,
            'is_read_only_inspection' => $isReadOnlyInspection,
            'can_unlock' => $canUnlock,
            'mistakes' => $sheetMistakes,
            'monthly_mistakes_count' => $monthlyMistakesCount,
            'yearly_mistakes_count' => $yearlyMistakesCount,
            'monthly_off_days_taken' => $monthlyOffDaysTaken,
            'monthly_off_days_allowed' => $monthlyOffDaysAllowed,
            'approved_leave' => $approvedLeave,
            'holiday_marker_name' => $holidayMarkerName,
            'roster_entry' => $rosterEntry,
            'scheduled_shift' => $scheduledShift,
            'scheduled_weekly_off' => $scheduledWeeklyOff,
            'is_scheduled_off' => $isScheduledOff,
            'effective_day_type' => $effectiveDayType
        ]);
        break;
    case 'save_entries':
        $empId = (int)($data['employee_id'] ?? $currentUserId);
        $date = $data['date'] ?? date('Y-m-d');
        $entries = $data['entries'] ?? [];
        $remarks = $data['remarks'] ?? '';
        $workSummary = $data['work_summary'] ?? '';
        $checkInTime = $data['check_in_time'] ?? null;
        $checkOutTime = $data['check_out_time'] ?? null;

        // Fetch employee details
        $empCheck = $pdo->prepare("SELECT id, name, department_id FROM employees WHERE id = ?");
        $empCheck->execute([$empId]);
        $targetEmployee = $empCheck->fetch();
        $targetDeptId = $targetEmployee ? (int)$targetEmployee['department_id'] : 2;

        $isSelf = ($empId === (int)$currentUserId);

        // HOD permission check and managed department resolution
        $managedDeptIds = [];
        if ($isHod || !$isSuperAdmin) {
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
        }

        $isAdminOrHod = $isSuperAdmin || ($isHod && in_array($targetDeptId, $managedDeptIds, true));
        $canManageOtherSheets = $isAdminOrHod || !empty($currentUserObj['can_unlock_sheets']);

        // Inspect Other Sheets is view & print only; saving someone else's sheet requires lock/unlock access or HOD/Admin
        if (!$isSelf && !$canManageOtherSheets) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Inspection mode is read-only (view & print only). Permission to Lock & Unlock Sheets is required to modify or save entries.']);
            exit;
        }

        if ($isHod && !$isSelf && !$isSuperAdmin && !in_array($targetDeptId, $managedDeptIds, true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'HODs can only save worksheets for employees in their own department.']);
            exit;
        }

        // Check lock status
        $sheetStmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $sheetStmt->execute([$empId, $date]);
        $sheet = $sheetStmt->fetch();

        $isSheetLocked = $sheet && (int)$sheet['is_locked'] === 1;

        // Allow saving entries (especially links / post-checkout allowed fields) even when locked
        $pdo->beginTransaction();
        try {
            if (!$sheet) {
                $insertSheet = $pdo->prepare("
                    INSERT INTO daily_sheets (employee_id, sheet_date, check_in_time, check_out_time, remarks, work_summary, is_locked) 
                    VALUES (?, ?, ?, ?, ?, ?, 0)
                ");
                $insertSheet->execute([$empId, $date, $checkInTime, $checkOutTime, $remarks, $workSummary]);
                $sheetId = $pdo->lastInsertId();
                $prevRows = [];
            } else {
                $sheetId = $sheet['id'];

                // Fetch previous entries before any potential modification
                $stmtPrev = $pdo->prepare("SELECT * FROM sheet_entries WHERE sheet_id = ? ORDER BY id ASC");
                $stmtPrev->execute([$sheetId]);
                $prevRows = $stmtPrev->fetchAll(PDO::FETCH_ASSOC);

                $updateFields = ["remarks = ?", "work_summary = ?", "updated_at = CURRENT_TIMESTAMP"];
                $params = [$remarks, $workSummary];

                if ($checkInTime !== null && ($isSuperAdmin || !$sheet['is_locked'])) {
                    $updateFields[] = "check_in_time = ?";
                    $params[] = $checkInTime;
                }
                if ($checkOutTime !== null && $isSuperAdmin) {
                    $updateFields[] = "check_out_time = ?";
                    $params[] = $checkOutTime;
                }
                $params[] = $sheetId;

                $updateSheet = $pdo->prepare("UPDATE daily_sheets SET " . implode(', ', $updateFields) . " WHERE id = ?");
                $updateSheet->execute($params);
            }

            // Anti-Wipe Safeguard: Filter valid rows with content
            $validEntries = [];
            foreach ($entries as $row) {
                $tSlot = trim($row['time_slot'] ?? '');
                $tTitle = trim($row['title'] ?? '');
                $tRawLink = trim($row['link'] ?? '');
                $tLink = ($tRawLink === 'upload') ? '' : $tRawLink;
                $tCustom = $row['custom_data'] ?? [];
                if (!is_array($tCustom)) $tCustom = json_decode($tCustom, true) ?: [];
                $hasCust = false;
                if (!empty($tCustom)) {
                    foreach ($tCustom as $cv) {
                        if (trim((string)$cv) !== '') { $hasCust = true; break; }
                    }
                }
                if (!empty($tTitle) || !empty($tLink) || !empty($tSlot) || $hasCust) {
                    $validEntries[] = $row;
                }
            }

            // If an auto-save sends 0 valid entries while database already has logged rows, DO NOT wipe existing rows!
            $isAuto = !empty($data['is_auto']);
            if ($isAuto && empty($validEntries) && !empty($prevRows)) {
                $pdo->commit();
                echo json_encode([
                    'success' => true, 
                    'message' => 'Active entries preserved against empty auto-save race condition', 
                    'preserved' => true,
                    'sheet_id' => $sheetId
                ]);
                break;
            }

            // If locked and user is NOT admin/HOD, enforce post-checkout column editing rules
            $allowedPostLockKeys = [];
            if ($isSheetLocked && !$isAdminOrHod) {
                require_once __DIR__ . '/../includes/worksheet_columns_helper.php';
                $deptCols = getDepartmentWorksheetColumns($pdo, $targetDeptId, true);
                foreach ($deptCols as $dc) {
                    if (!empty($dc['editable_after_lock'])) {
                        $allowedPostLockKeys[$dc['column_key']] = true;
                    }
                }
            }

            // Delete old entries and insert updated set
            $delEntries = $pdo->prepare("DELETE FROM sheet_entries WHERE sheet_id = ?");
            $delEntries->execute([$sheetId]);

            $insEntry = $pdo->prepare("
                INSERT INTO sheet_entries (sheet_id, entry_type, time_slot, content_type, department, link, title, custom_data, count_val) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $idx = 0;
            foreach ($entries as $row) {
                // If locked and not admin/HOD, employee cannot create new rows beyond previously logged rows
                if ($isSheetLocked && !$isAdminOrHod) {
                    if ($idx >= count($prevRows)) {
                        break;
                    }
                }

                $prevRow = isset($prevRows[$idx]) ? $prevRows[$idx] : null;

                $entryType = (strtolower(trim($row['entry_type'] ?? 'work')) === 'break') ? 'break' : 'work';
                if ($isSheetLocked && !$isAdminOrHod && $prevRow) {
                    $entryType = (strtolower(trim($prevRow['entry_type'] ?? 'work')) === 'break') ? 'break' : 'work';
                }

                $timeSlot = trim($row['time_slot'] ?? '');
                $contentType = ($entryType === 'break') ? '' : trim($row['content_type'] ?? 'FB Videos');
                $department = ($entryType === 'break') ? '' : trim($row['department'] ?? 'Digital');
                $title = trim($row['title'] ?? '');
                $rawLink = ($entryType === 'break') ? '' : trim($row['link'] ?? '');
                $link = ($rawLink === 'upload') ? '' : $rawLink;

                // Extract custom column values
                $customData = ($entryType === 'break') ? [] : ($row['custom_data'] ?? []);
                if (!is_array($customData)) {
                    $customData = json_decode($customData, true) ?: [];
                }
                if ($entryType !== 'break') {
                    foreach ($row as $k => $v) {
                        if (!in_array($k, ['id', 'sheet_id', 'entry_type', 'time_slot', 'content_type', 'department', 'link', 'title', 'count_val', 'custom_data', 'created_at'])) {
                            $customData[$k] = $v;
                        }
                    }
                }

                // If locked and not admin, preserve previous values for columns that are NOT editable after lock
                if ($isSheetLocked && !$isAdminOrHod && $prevRow) {
                    if (!isset($allowedPostLockKeys['time_slot'])) {
                        $timeSlot = $prevRow['time_slot'];
                    }
                    if ($entryType === 'break') {
                        $contentType = '';
                        $department = '';
                        $link = '';
                        $title = $prevRow['title'];
                        $customData = [];
                    } else {
                        if (!isset($allowedPostLockKeys['content_type'])) {
                            $contentType = $prevRow['content_type'];
                        }
                        if (!isset($allowedPostLockKeys['department'])) {
                            $department = $prevRow['department'];
                        }
                        if (!isset($allowedPostLockKeys['title'])) {
                            $title = $prevRow['title'];
                        }
                        if (!isset($allowedPostLockKeys['link'])) {
                            $link = $prevRow['link'];
                        }

                        // For custom data, keep previous values for disallowed keys
                        $prevCustom = !empty($prevRow['custom_data']) ? json_decode($prevRow['custom_data'], true) : [];
                        if (is_array($prevCustom)) {
                            foreach ($prevCustom as $pk => $pv) {
                                if (!isset($allowedPostLockKeys[$pk])) {
                                    $customData[$pk] = $pv;
                                }
                            }
                        }
                    }
                }

                $hasCustomVal = false;
                if (!empty($customData)) {
                    foreach ($customData as $cv) {
                        if (trim((string)$cv) !== '') { $hasCustomVal = true; break; }
                    }
                }
                $customDataJson = !empty($customData) ? json_encode($customData) : null;

                // A valid row must have a description, link, time slot, or custom data
                if (empty($title) && empty($link) && empty($timeSlot) && !$hasCustomVal) {
                    $idx++;
                    continue; // skip completely blank rows
                }

                $countVal = ($entryType === 'break') ? 0 : 1; // Break rows never count as work output

                $insEntry->execute([$sheetId, $entryType, $timeSlot, $contentType, $department, $link, $title, $customDataJson, $countVal]);
                $idx++;
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Hourly sheet saved successfully', 'sheet_id' => $sheetId]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to save sheet: ' . $e->getMessage()]);
        }
        break;

    case 'toggle_lock':
        if (!$canUnlock) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You do not have permission to lock or unlock worksheets.']);
            exit;
        }

        $sheetId = (int)($data['sheet_id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        $date = $data['date'] ?? date('Y-m-d');
        $lockState = (int)($data['is_locked'] ?? 1);

        if ($isHod && !$isSuperAdmin) {
            $targetEmpId = $empId;
            if (!$targetEmpId && $sheetId) {
                $targetEmpId = (int)$pdo->query("SELECT employee_id FROM daily_sheets WHERE id = {$sheetId}")->fetchColumn();
            }
            if ($targetEmpId && $targetEmpId !== (int)$currentUserId) {
                $empCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
                $empCheck->execute([$targetEmpId]);
                $targetDeptId = (int)$empCheck->fetchColumn();

                $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
                $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);

                if (!in_array($targetDeptId, $managedDeptIds, true)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'HODs can only lock or unlock worksheets for employees in their own department.']);
                    exit;
                }
            }
        }

        if ($sheetId) {
            $stmt = $pdo->prepare("UPDATE daily_sheets SET is_locked = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$lockState, $sheetId]);
        } else if ($empId && $date) {
            $stmt = $pdo->prepare("UPDATE daily_sheets SET is_locked = ?, updated_at = CURRENT_TIMESTAMP WHERE employee_id = ? AND sheet_date = ?");
            $stmt->execute([$lockState, $empId, $date]);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing sheet identifier']);
            exit;
        }

        echo json_encode([
            'success' => true, 
            'is_locked' => $lockState,
            'message' => $lockState ? 'Sheet locked successfully' : 'Sheet unlocked successfully. Employee can now edit.'
        ]);
        break;

    case 'toggle_sub_hod_check':
        if (!$isSuperAdmin && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only Sub-HOD, Department Head, and Admins can verify as Sub-HOD.']);
            exit;
        }

        $sheetId = (int)($data['sheet_id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        $date = $data['date'] ?? date('Y-m-d');
        $checkState = isset($data['is_checked']) ? (int)$data['is_checked'] : 1;
        $notes = trim($data['notes'] ?? '');

        $targetEmpId = $empId;
        if (!$targetEmpId && $sheetId) {
            $targetEmpId = (int)$pdo->query("SELECT employee_id FROM daily_sheets WHERE id = {$sheetId}")->fetchColumn();
        }

        if ($targetEmpId && $targetEmpId === (int)$currentUserId && !$isSuperAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot verify your own worksheet.']);
            exit;
        }

        if ($isHod && !$isSuperAdmin && $targetEmpId) {
            $empCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $empCheck->execute([$targetEmpId]);
            $targetDeptId = (int)$empCheck->fetchColumn();

            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);

            if (!in_array($targetDeptId, $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'You do not have permission to verify worksheets for this department.']);
                exit;
            }
        }

        // Find or create sheet if it doesn't exist yet
        if (!$sheetId && $empId && $date) {
            $sCheck = $pdo->prepare("SELECT id FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
            $sCheck->execute([$empId, $date]);
            $sheetId = (int)$sCheck->fetchColumn();

            if (!$sheetId) {
                $sCreate = $pdo->prepare("INSERT INTO daily_sheets (employee_id, sheet_date, created_at) VALUES (?, ?, NOW())");
                $sCreate->execute([$empId, $date]);
                $sheetId = (int)$pdo->lastInsertId();
            }
        }

        if (!$sheetId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing sheet identifier']);
            exit;
        }

        $checkerName = $currentUserObj['name'] ?? 'Sub-HOD';

        if ($checkState === 1) {
            $stmt = $pdo->prepare("
                UPDATE daily_sheets 
                SET is_sub_hod_checked = 1, sub_hod_checked_by = ?, sub_hod_checked_at = NOW(), sub_hod_checked_notes = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $sheetId]);
            $msg = 'Worksheet successfully marked as Verified by Sub-HOD.';
        } else {
            $stmt = $pdo->prepare("
                UPDATE daily_sheets 
                SET is_sub_hod_checked = 0, sub_hod_checked_by = NULL, sub_hod_checked_at = NULL, sub_hod_checked_notes = NULL, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$sheetId]);
            $msg = 'Sub-HOD verification removed / reopened.';
        }

        echo json_encode([
            'success' => true,
            'is_sub_hod_checked' => $checkState,
            'sub_hod_checked_by' => ($checkState ? (int)$currentUserId : null),
            'sub_hod_checked_by_name' => ($checkState ? $checkerName : null),
            'sub_hod_checked_at' => ($checkState ? date('d-M-Y h:i A') : null),
            'message' => $msg
        ]);
        break;

    case 'toggle_hod_check':
        if (!$isSuperAdmin && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only Department Heads (HOD) and Admins can mark worksheets as approved.']);
            exit;
        }

        $sheetId = (int)($data['sheet_id'] ?? 0);
        $empId = (int)($data['employee_id'] ?? 0);
        $date = $data['date'] ?? date('Y-m-d');
        $checkState = isset($data['is_checked']) ? (int)$data['is_checked'] : 1;
        $notes = trim($data['notes'] ?? '');

        // Verify target employee department for HODs
        $targetEmpId = $empId;
        if (!$targetEmpId && $sheetId) {
            $targetEmpId = (int)$pdo->query("SELECT employee_id FROM daily_sheets WHERE id = {$sheetId}")->fetchColumn();
        }

        if ($targetEmpId && $targetEmpId === (int)$currentUserId && !$isSuperAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot approve your own worksheet.']);
            exit;
        }

        if ($isHod && !$isSuperAdmin && $targetEmpId) {
            $empCheck = $pdo->prepare("
                SELECT e.department_id, d.parent_id, d.hod_id, p.hod_id as parent_hod_id 
                FROM employees e 
                JOIN departments d ON e.department_id = d.id 
                LEFT JOIN departments p ON d.parent_id = p.id
                WHERE e.id = ?
            ");
            $empCheck->execute([$targetEmpId]);
            $deptInfo = $empCheck->fetch();
            $targetDeptId = (int)($deptInfo['department_id'] ?? 0);
            $parentId = !empty($deptInfo['parent_id']) ? (int)$deptInfo['parent_id'] : null;
            $parentHodId = !empty($deptInfo['parent_hod_id']) ? (int)$deptInfo['parent_hod_id'] : null;

            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);

            // If it's a child department: only Parent HOD can provide Final HOD Approval!
            if ($parentId !== null && $parentId > 0) {
                if ($currentUserId === (int)($deptInfo['hod_id'] ?? 0) && $currentUserId !== $parentHodId) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'As Sub-HOD, please use "Sub-HOD Verification". Final HOD Approval is reserved for the Parent Department Head.']);
                    exit;
                }
            }

            if (!in_array($targetDeptId, $managedDeptIds, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'HODs can only approve worksheets for employees in their own department.']);
                exit;
            }
        }

        // Find or create sheet if it doesn't exist yet
        if (!$sheetId && $empId && $date) {
            $sCheck = $pdo->prepare("SELECT id FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
            $sCheck->execute([$empId, $date]);
            $sheetId = (int)$sCheck->fetchColumn();

            if (!$sheetId) {
                $sCreate = $pdo->prepare("INSERT INTO daily_sheets (employee_id, sheet_date, created_at) VALUES (?, ?, NOW())");
                $sCreate->execute([$empId, $date]);
                $sheetId = (int)$pdo->lastInsertId();
            }
        }

        if (!$sheetId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing sheet identifier']);
            exit;
        }

        $checkerName = $currentUserObj['name'] ?? 'HOD';

        if ($checkState === 1) {
            $stmt = $pdo->prepare("
                UPDATE daily_sheets 
                SET is_hod_checked = 1, hod_checked_by = ?, hod_checked_at = NOW(), hod_checked_notes = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$currentUserId, $notes, $sheetId]);
            $msg = 'Worksheet successfully marked as Final Approved by HOD.';
        } else {
            $stmt = $pdo->prepare("
                UPDATE daily_sheets 
                SET is_hod_checked = 0, hod_checked_by = NULL, hod_checked_at = NULL, hod_checked_notes = NULL, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$sheetId]);
            $msg = 'Worksheet final approval removed / reopened.';
        }

        echo json_encode([
            'success' => true,
            'is_hod_checked' => $checkState,
            'hod_checked_by' => ($checkState ? (int)$currentUserId : null),
            'hod_checked_by_name' => ($checkState ? $checkerName : null),
            'hod_checked_at' => ($checkState ? date('d-M-Y h:i A') : null),
            'message' => $msg
        ]);
        break;

    case 'bulk_hod_check':
        if (!$isSuperAdmin && !$isHod) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Only Department Heads (HOD) and Admins can verify worksheets.']);
            exit;
        }

        $rawIds = $data['employee_ids'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = array_filter(array_map('intval', explode(',', $rawIds)));
        } elseif (is_array($rawIds)) {
            $rawIds = array_values(array_unique(array_filter(array_map('intval', $rawIds))));
        } else {
            $rawIds = [];
        }

        $date = $data['date'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $checkState = isset($data['is_checked']) ? (int)$data['is_checked'] : 1;

        if (empty($rawIds)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Please select at least one employee.']);
            exit;
        }

        $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
        $managedDeptIds = ($isHod && !$isSuperAdmin)
            ? getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId)
            : [];

        $empInfoStmt = $pdo->prepare("
            SELECT e.id, e.department_id, d.parent_id, d.hod_id, p.hod_id as parent_hod_id
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN departments p ON d.parent_id = p.id
            WHERE e.id = ?
        ");
        $findSheetStmt = $pdo->prepare("SELECT id FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $createSheetStmt = $pdo->prepare("INSERT INTO daily_sheets (employee_id, sheet_date, created_at) VALUES (?, ?, NOW())");
        $updHodOn = $pdo->prepare("UPDATE daily_sheets SET is_hod_checked = 1, hod_checked_by = ?, hod_checked_at = NOW(), updated_at = NOW() WHERE id = ?");
        $updHodOff = $pdo->prepare("UPDATE daily_sheets SET is_hod_checked = 0, hod_checked_by = NULL, hod_checked_at = NULL, updated_at = NOW() WHERE id = ?");
        $updSubOn = $pdo->prepare("UPDATE daily_sheets SET is_sub_hod_checked = 1, sub_hod_checked_by = ?, sub_hod_checked_at = NOW(), updated_at = NOW() WHERE id = ?");
        $updSubOff = $pdo->prepare("UPDATE daily_sheets SET is_sub_hod_checked = 0, sub_hod_checked_by = NULL, sub_hod_checked_at = NULL, updated_at = NOW() WHERE id = ?");

        $verifiedCount = 0;
        $skippedCount = 0;

        foreach ($rawIds as $targetEmpId) {
            if ($targetEmpId <= 0) continue;
            if ($targetEmpId === (int)$currentUserId && !$isSuperAdmin) {
                $skippedCount++;
                continue;
            }

            $empInfoStmt->execute([$targetEmpId]);
            $info = $empInfoStmt->fetch(PDO::FETCH_ASSOC);
            if (!$info) {
                $skippedCount++;
                continue;
            }

            $isSubMode = false;
            if ($isHod && !$isSuperAdmin) {
                $tDeptId = (int)($info['department_id'] ?? 0);
                if (!in_array($tDeptId, $managedDeptIds, true)) {
                    $skippedCount++;
                    continue;
                }
                $parentId = !empty($info['parent_id']) ? (int)$info['parent_id'] : 0;
                $parentHodId = !empty($info['parent_hod_id']) ? (int)$info['parent_hod_id'] : 0;
                if ($parentId > 0 && $currentUserId === (int)($info['hod_id'] ?? 0) && $currentUserId !== $parentHodId) {
                    $isSubMode = true;
                }
            }

            $findSheetStmt->execute([$targetEmpId, $date]);
            $sheetId = (int)$findSheetStmt->fetchColumn();
            if (!$sheetId) {
                $createSheetStmt->execute([$targetEmpId, $date]);
                $sheetId = (int)$pdo->lastInsertId();
            }

            if ($isSubMode) {
                if ($checkState === 1) {
                    $updSubOn->execute([$currentUserId, $sheetId]);
                } else {
                    $updSubOff->execute([$sheetId]);
                }
            } else {
                if ($checkState === 1) {
                    $updHodOn->execute([$currentUserId, $sheetId]);
                } else {
                    $updHodOff->execute([$sheetId]);
                }
            }
            $verifiedCount++;
        }

        echo json_encode([
            'success' => true,
            'verified_count' => $verifiedCount,
            'skipped_count' => $skippedCount,
            'message' => $verifiedCount > 0
                ? ($checkState === 1
                    ? "Verified {$verifiedCount} worksheet" . ($verifiedCount === 1 ? '' : 's') . " successfully."
                    : "Removed verification from {$verifiedCount} worksheet" . ($verifiedCount === 1 ? '' : 's') . ".")
                : 'No eligible worksheets were updated.'
        ]);
        break;

    case 'toggle_day_type':
        $empId = (int)($data['employee_id'] ?? $currentUserId);
        $date = $data['date'] ?? date('Y-m-d');
        $targetType = ($data['day_type'] ?? '') === 'holiday' ? 'holiday' : 'working';
        $reason = trim($data['reason'] ?? '');

        // Permission: User can mark their own sheet, or Super Admin, or HOD for their department
        $empCheck = $pdo->prepare("SELECT id, name, department_id FROM employees WHERE id = ?");
        $empCheck->execute([$empId]);
        $targetEmp = $empCheck->fetch();
        if (!$targetEmp) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Employee not found']);
            exit;
        }

        $canToggle = ($empId === (int)$currentUserId) || $isSuperAdmin;
        if (!$canToggle && $isHod) {
            $userDeptId = (int)($currentUserObj['department_id'] ?? 0);
            $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
            if (in_array((int)$targetEmp['department_id'], $managedDeptIds, true)) {
                $canToggle = true;
            }
        }

        if (!$canToggle) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized to update rest day status for this employee.']);
            exit;
        }

        // Fetch or create sheet
        $sheetStmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $sheetStmt->execute([$empId, $date]);
        $sheet = $sheetStmt->fetch();

        $defaultHolidayReason = 'Scheduled Rotational Day Off';

        if (!$sheet) {
            $ins = $pdo->prepare("
                INSERT INTO daily_sheets 
                    (employee_id, sheet_date, day_type, holiday_reason, holiday_marked_by, remarks, work_summary, is_locked)
                VALUES 
                    (?, ?, ?, ?, ?, '', '', 0)
            ");
            $ins->execute([
                $empId, 
                $date, 
                $targetType, 
                ($targetType === 'holiday' ? ($reason ?: $defaultHolidayReason) : null), 
                $currentUserId
            ]);
            $sheetId = $pdo->lastInsertId();
        } else {
            $sheetId = $sheet['id'];
            $upd = $pdo->prepare("
                UPDATE daily_sheets 
                SET day_type = ?, 
                    holiday_reason = ?, 
                    holiday_marked_by = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $upd->execute([
                $targetType,
                ($targetType === 'holiday' ? ($reason ?: ($sheet['holiday_reason'] ?: $defaultHolidayReason)) : null),
                $currentUserId,
                $sheetId
            ]);
        }

        // Return updated off-day count for the month
        $monthPrefix = date('Y-m', strtotime($date));
        $stmtOffCount = $pdo->prepare("SELECT COUNT(*) FROM daily_sheets WHERE employee_id = ? AND sheet_date LIKE ? AND day_type = 'holiday'");
        $stmtOffCount->execute([$empId, "$monthPrefix%"]);
        $monthlyOffDaysTaken = (int)$stmtOffCount->fetchColumn();

        echo json_encode([
            'success' => true,
            'message' => $targetType === 'holiday' 
                ? 'Date marked as Scheduled Day Off / Holiday.' 
                : 'Date reverted to regular working sheet.',
            'day_type' => $targetType,
            'monthly_off_days_taken' => $monthlyOffDaysTaken
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
