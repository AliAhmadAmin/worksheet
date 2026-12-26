<?php
/**
 * Attendance API: Check-in, Check-out, Live Duty Tracking & Status
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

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
$isSuperAdmin = ($currentUserRole === 'super_admin' || $currentUserRole === 'admin');
$isItAdmin = ($currentUserRole === 'it_admin');
$isHod = ($currentUserRole === 'hod');
$isHr = ($currentUserRole === 'hr' || (isset($currentUserObj['department_name']) && strtolower($currentUserObj['department_name']) === 'hr') || (!empty($currentUserObj['can_manage_hr']) && !in_array($currentUserRole, ['hod', 'employee', 'it_admin'])));
$hasGlobalAttendance = ($isSuperAdmin || $isHr);
$canViewAllAttendance = ($hasGlobalAttendance || $isItAdmin);
$userDeptId = (int)($currentUserObj['department_id'] ?? 0);
$managedDeptIds = $userDeptId > 0 ? [$userDeptId] : [];
if ($isHod) {
    $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
}

if (in_array($action, ['live_board', 'status', 'attendance_report', 'monthly_report', 'employee_report', 'summary', 'get_report', 'detailed_report'], true)) {
    session_write_close();
}

function formatDutyTime($seconds) {
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $secs = $seconds % 60;
    return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
}

function parseShiftStartTime($shiftStr) {
    if (empty($shiftStr)) return null;
    $parts = preg_split('/\s+(?:to|-)\s+/i', trim($shiftStr));
    if (!empty($parts[0])) {
        $ts = strtotime($parts[0]);
        if ($ts !== false) {
            return date('H:i:s', $ts);
        }
    }
    return null;
}

function resolveEffectiveShiftAndLate($pdo, $empId, $date, $checkInTimeStr, $customShiftTiming = null) {
    // 1. Fetch employee details
    $stmt = $pdo->prepare("SELECT shift_policy, late_grace_minutes, shift_timing FROM employees WHERE id = ?");
    $stmt->execute([$empId]);
    $emp = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $policy = $emp['shift_policy'] ?? 'fixed';
    $graceMinutes = isset($emp['late_grace_minutes']) ? max(0, (int)$emp['late_grace_minutes']) : 15;

    // Flexible hours: completely exempt from late tracking
    if ($policy === 'flexible') {
        return [
            'is_late' => 0,
            'late_minutes' => 0,
            'effective_shift_timing' => 'Flexible Hours',
            'shift_policy' => 'flexible'
        ];
    }

    // 2. Scheduled shift timing: check temporary date-range override first, then custom, then monthly duty roster, then employee default
    $hasExplicitOverride = false;
    $scheduledTiming = null;
    try {
        $stmtOv = $pdo->prepare("
            SELECT shift_timing FROM duty_roster_overrides
            WHERE employee_id = ? AND ? BETWEEN start_date AND end_date
            ORDER BY id DESC LIMIT 1
        ");
        $stmtOv->execute([$empId, $date]);
        $ovTiming = $stmtOv->fetchColumn();
        if (!empty($ovTiming)) {
            $scheduledTiming = trim($ovTiming);
            $hasExplicitOverride = true;
        }
    } catch (Exception $e) {}

    if (empty($scheduledTiming)) {
        $scheduledTiming = $customShiftTiming;
    }
    if (empty($scheduledTiming)) {
        $month = date('Y-m', strtotime($date));
        $stmtR = $pdo->prepare("SELECT shift_timing FROM duty_rosters WHERE employee_id = ? AND roster_month = ?");
        $stmtR->execute([$empId, $month]);
        $rosterTiming = $stmtR->fetchColumn();
        $scheduledTiming = !empty($rosterTiming) ? $rosterTiming : ($emp['shift_timing'] ?? '10:00 AM TO 6:00 PM');
    }

    if (stripos($scheduledTiming, 'flexible') !== false) {
        return [
            'is_late' => 0,
            'late_minutes' => 0,
            'effective_shift_timing' => $scheduledTiming,
            'shift_policy' => 'flexible'
        ];
    }

    $standardShifts = [
        ['timing' => '8:00 AM TO 4:00 PM',   'start' => '08:00:00'],
        ['timing' => '9:00 AM TO 5:00 PM',   'start' => '09:00:00'],
        ['timing' => '10:00 AM TO 6:00 PM',  'start' => '10:00:00'],
        ['timing' => '12:00 PM TO 8:00 PM',  'start' => '12:00:00'],
        ['timing' => '1:00 PM TO 9:00 PM',   'start' => '13:00:00'],
        ['timing' => '2:00 PM TO 10:00 PM',  'start' => '14:00:00'],
        ['timing' => '4:00 PM TO 12:00 AM',  'start' => '16:00:00'],
        ['timing' => '6:00 PM TO 2:00 AM',   'start' => '18:00:00'],
        ['timing' => '12:00 AM TO 8:00 AM',  'start' => '00:00:00']
    ];

    $checkInTs = strtotime($checkInTimeStr);
    if (!$checkInTs) {
        return [
            'is_late' => 0,
            'late_minutes' => 0,
            'effective_shift_timing' => $scheduledTiming,
            'shift_policy' => $policy
        ];
    }

    $effectiveTiming = $scheduledTiming;
    $scheduledStart = parseShiftStartTime($scheduledTiming) ?: '10:00:00';
    $scheduledStartTs = strtotime($scheduledStart);

    // If policy is rotational or if check-in time is far (> 3.5 hours) from scheduled start,
    // auto-detect if employee was called in for an alternative standard shift
    // (Skip auto-detection when an explicit date-range temporary shift override is active!)
    $scheduledDiff = abs($checkInTs - $scheduledStartTs);
    if (!$hasExplicitOverride && ($policy === 'rotational' || $scheduledDiff > 12600)) { // 3.5 hours
        $bestDist = PHP_INT_MAX;
        $bestShift = null;
        foreach ($standardShifts as $s) {
            $sTs = strtotime($s['start']);
            $dist = abs($checkInTs - $sTs);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $bestShift = $s;
            }
        }
        // If closest standard shift is significantly closer than scheduled shift, adopt it
        if ($bestShift && $bestDist < $scheduledDiff && $bestDist <= 7200) { // within 2 hours
            $effectiveTiming = $bestShift['timing'];
            $scheduledStart = $bestShift['start'];
            $scheduledStartTs = strtotime($scheduledStart);
        }
    }

    // Now calculate late status against effective shift start
    $diffSeconds = $checkInTs - $scheduledStartTs;
    $graceSeconds = $graceMinutes * 60;

    if ($diffSeconds > $graceSeconds) {
        $lateMins = (int)ceil($diffSeconds / 60);
        return [
            'is_late' => 1,
            'late_minutes' => $lateMins,
            'effective_shift_timing' => $effectiveTiming,
            'shift_policy' => $policy
        ];
    }

    return [
        'is_late' => 0,
        'late_minutes' => 0,
        'effective_shift_timing' => $effectiveTiming,
        'shift_policy' => $policy
    ];
}

switch ($action) {
    case 'status':
        $empId = (int)($_GET['employee_id'] ?? $currentUserId);
        $date = $_GET['date'] ?? date('Y-m-d');

        if ($empId !== (int)$currentUserId && !$canViewAllAttendance) {
            $stmtDeptCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtDeptCheck->execute([$empId]);
            $targetDept = (int)$stmtDeptCheck->fetchColumn();
            if (!in_array($targetDept, $managedDeptIds)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only view status of employees in your department.']);
                exit;
            }
        }

        $stmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $stmt->execute([$empId, $date]);
        $sheet = $stmt->fetch();

        // Get employee shift policy metadata
        $stmtEmp = $pdo->prepare("SELECT shift_policy, late_grace_minutes, shift_timing FROM employees WHERE id = ?");
        $stmtEmp->execute([$empId]);
        $empMeta = $stmtEmp->fetch(PDO::FETCH_ASSOC) ?: [];

        $isCheckedIn = false;
        $isCheckedOut = false;
        $elapsedSeconds = 0;

        if ($sheet && $sheet['check_in_time']) {
            $isCheckedIn = true;
            if ($sheet['check_out_time']) {
                $isCheckedOut = true;
                $elapsedSeconds = (int)$sheet['total_duty_seconds'];
            } else {
                // Calculate elapsed time from check in datetime to now (handles overnight shifts)
                $inDateTimeStr = $sheet['sheet_date'] . ' ' . $sheet['check_in_time'];
                $inTimestamp = strtotime($inDateTimeStr);
                if ($inTimestamp) {
                    $elapsedSeconds = max(0, time() - $inTimestamp);
                }
            }
        }

        echo json_encode([
            'success' => true,
            'sheet' => $sheet,
            'is_checked_in' => $isCheckedIn,
            'is_checked_out' => $isCheckedOut,
            'is_locked' => $sheet ? (int)$sheet['is_locked'] : 0,
            'is_late' => $sheet ? (int)$sheet['is_late'] : 0,
            'late_minutes' => $sheet ? (int)$sheet['late_minutes'] : 0,
            'late_excused' => $sheet ? (int)$sheet['late_excused'] : 0,
            'late_excused_reason' => $sheet['late_excused_reason'] ?? '',
            'effective_shift_timing' => $sheet['effective_shift_timing'] ?? ($empMeta['shift_timing'] ?? ''),
            'shift_policy' => $empMeta['shift_policy'] ?? 'fixed',
            'elapsed_seconds' => $elapsedSeconds,
            'elapsed_formatted' => formatDutyTime($elapsedSeconds)
        ]);
        break;

    case 'check_in':
        $empId = (int)($data['employee_id'] ?? $currentUserId);
        $date = $data['date'] ?? date('Y-m-d');
        $today = date('Y-m-d');
        $customTime = $data['time'] ?? date('h:i A');

        if ($empId !== (int)$currentUserId && !$hasGlobalAttendance) {
            $stmtDeptCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtDeptCheck->execute([$empId]);
            $targetDept = (int)$stmtDeptCheck->fetchColumn();
            if (!in_array($targetDept, $managedDeptIds)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only manage attendance for your own department.']);
                exit;
            }
        }

        // Prevent checking in for future or past dates unless super admin / HR
        if ($date !== $today && !$hasGlobalAttendance) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Live duty check-in is strictly allowed for today (' . $today . ') only. You cannot check in on past or future dates.']);
            exit;
        }

        // Check if sheet exists
        $stmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $stmt->execute([$empId, $date]);
        $sheet = $stmt->fetch();

        if ($sheet && $sheet['is_locked'] && !$hasGlobalAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'This sheet is locked after check-out. Contact HR or Admin to unlock.']);
            exit;
        }

        // Calculate intelligent shift matching and late arrival status
        $lateInfo = resolveEffectiveShiftAndLate($pdo, $empId, $date, $customTime);
        $isLate = (int)$lateInfo['is_late'];
        $lateMinutes = (int)$lateInfo['late_minutes'];
        $effShift = $lateInfo['effective_shift_timing'];

        if ($sheet) {
            $update = $pdo->prepare("UPDATE daily_sheets SET check_in_time = ?, check_out_time = NULL, total_duty_hours = NULL, total_duty_seconds = 0, is_late = ?, late_minutes = ?, effective_shift_timing = ?, is_locked = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $update->execute([$customTime, $isLate, $lateMinutes, $effShift, $sheet['id']]);
            $sheetId = $sheet['id'];
        } else {
            $insert = $pdo->prepare("INSERT INTO daily_sheets (employee_id, sheet_date, check_in_time, is_late, late_minutes, effective_shift_timing, is_locked) VALUES (?, ?, ?, ?, ?, ?, 0)");
            $insert->execute([$empId, $date, $customTime, $isLate, $lateMinutes, $effShift]);
            $sheetId = $pdo->lastInsertId();
        }

        echo json_encode([
            'success' => true,
            'message' => 'Checked in successfully at ' . $customTime . ($isLate ? " (⏱️ Late by {$lateMinutes} mins)" : ''),
            'sheet_id' => $sheetId,
            'check_in_time' => $customTime,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'effective_shift_timing' => $effShift
        ]);
        break;

    case 'check_out':
        $empId = (int)($data['employee_id'] ?? $currentUserId);
        $date = $data['date'] ?? date('Y-m-d');
        $today = date('Y-m-d');
        $customTime = $data['time'] ?? date('h:i A');

        if ($empId !== (int)$currentUserId && !$hasGlobalAttendance) {
            $stmtDeptCheck = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
            $stmtDeptCheck->execute([$empId]);
            $targetDept = (int)$stmtDeptCheck->fetchColumn();
            if (!in_array($targetDept, $managedDeptIds)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access denied: You can only manage attendance for your own department.']);
                exit;
            }
        }

        $stmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $stmt->execute([$empId, $date]);
        $sheet = $stmt->fetch();

        // Smart Overnight Shift Pairing:
        // If today's sheet doesn't have an active check-in, check if yesterday has an ongoing unclosed shift
        if ((!$sheet || empty($sheet['check_in_time'])) && $date === $today) {
            $prevDate = date('Y-m-d', strtotime('-1 day'));
            $stmtPrev = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
            $stmtPrev->execute([$empId, $prevDate]);
            $prevSheet = $stmtPrev->fetch();

            if ($prevSheet && !empty($prevSheet['check_in_time']) && empty($prevSheet['check_out_time']) && empty($prevSheet['is_locked'])) {
                $prevInDateTime = strtotime($prevSheet['sheet_date'] . ' ' . $prevSheet['check_in_time']);
                $nowTs = time();
                // If started within the last 24 hours (e.g. 6 PM yesterday, checking out early morning today)
                if ($prevInDateTime && ($nowTs - $prevInDateTime) >= 1800 && ($nowTs - $prevInDateTime) <= 86400) {
                    $sheet = $prevSheet;
                    $date = $prevDate;
                }
            }
        }

        // Check if this is an overnight shift started yesterday (e.g. 6PM to 2AM)
        $isOvernightShift = false;
        if ($sheet && !empty($sheet['check_in_time']) && empty($sheet['is_locked'])) {
            $inDateTime = strtotime($sheet['sheet_date'] . ' ' . $sheet['check_in_time']);
            // Allow check out if shift was started within the last 36 hours
            if ($inDateTime && (time() - $inDateTime) <= 129600) {
                $isOvernightShift = true;
            }
        }

        if ($date !== $today && !$isOvernightShift && !$hasGlobalAttendance) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Live duty check-out is only permitted for active ongoing shifts.']);
            exit;
        }

        if (!$sheet || empty($sheet['check_in_time'])) {
            if ($hasGlobalAttendance) {
                // Admin or HR can check out directly with default or provided check in time
                $defaultIn = $data['check_in_time'] ?? '09:00 AM';
                $checkInTs = strtotime($defaultIn);
                $checkOutTs = strtotime($customTime);
                $dutySeconds = ($checkInTs && $checkOutTs && $checkOutTs >= $checkInTs) ? ($checkOutTs - $checkInTs) : 0;
                $dutyFormatted = formatDutyTime($dutySeconds);

                if ($sheet) {
                    $update = $pdo->prepare("UPDATE daily_sheets SET check_in_time = ?, check_out_time = ?, total_duty_hours = ?, total_duty_seconds = ?, is_locked = 1, locked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $update->execute([$defaultIn, $customTime, $dutyFormatted, $dutySeconds, $sheet['id']]);
                } else {
                    $insert = $pdo->prepare("INSERT INTO daily_sheets (employee_id, sheet_date, check_in_time, check_out_time, total_duty_hours, total_duty_seconds, is_locked, locked_at) VALUES (?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP)");
                    $insert->execute([$empId, $date, $defaultIn, $customTime, $dutyFormatted, $dutySeconds]);
                }

                echo json_encode([
                    'success' => true,
                    'message' => 'Checked in at ' . $defaultIn . ' and checked out at ' . $customTime . '. Duty: ' . $dutyFormatted,
                    'check_in_time' => $defaultIn,
                    'check_out_time' => $customTime,
                    'total_duty_hours' => $dutyFormatted,
                    'is_locked' => 1
                ]);
                exit;
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Cannot check out before checking in!']);
                exit;
            }
        }

        if ($sheet['is_locked'] && !$hasGlobalAttendance) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Sheet is already checked out and locked.']);
            exit;
        }

        // Calculate duty hours accurately using full timestamps
        $inDateTime = strtotime($sheet['sheet_date'] . ' ' . $sheet['check_in_time']);
        $nowTs = time();
        $dutySeconds = 0;

        if ($inDateTime) {
            // When checking out from yesterday's sheet, outDateTime occurs on today
            $outDateTime = ($sheet['sheet_date'] !== $today) ? strtotime($today . ' ' . $customTime) : strtotime($sheet['sheet_date'] . ' ' . $customTime);
            if ($outDateTime && $outDateTime >= $inDateTime && ($outDateTime - $inDateTime) <= 129600) {
                $dutySeconds = $outDateTime - $inDateTime;
            } elseif ($nowTs >= $inDateTime && ($nowTs - $inDateTime) <= 129600) {
                $dutySeconds = $nowTs - $inDateTime;
            } else {
                $checkInTs = strtotime($sheet['check_in_time']);
                $checkOutTs = strtotime($customTime);
                if ($checkInTs && $checkOutTs) {
                    if ($checkOutTs >= $checkInTs) {
                        $dutySeconds = $checkOutTs - $checkInTs;
                    } else {
                        // Inverted punch or genuine overnight shift
                        $inH = (int)date('H', $checkInTs);
                        $outH = (int)date('H', $checkOutTs);
                        if ($inH >= 11 && $outH < 12) {
                            // Genuine overnight shift (e.g. 6 PM to 2 AM next day)
                            $dutySeconds = ($checkOutTs + 86400) - $checkInTs;
                        } else {
                            // Accidental early checkout punch before checkin on same day
                            $dutySeconds = 0;
                        }
                    }
                }
            }
        }
        $dutyFormatted = formatDutyTime($dutySeconds);

        $update = $pdo->prepare("UPDATE daily_sheets SET check_out_time = ?, total_duty_hours = ?, total_duty_seconds = ?, is_locked = 1, locked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $update->execute([$customTime, $dutyFormatted, $dutySeconds, $sheet['id']]);

        echo json_encode([
            'success' => true,
            'message' => 'Checked out successfully at ' . $customTime . ' (Duty: ' . $dutyFormatted . '). Sheet is locked.',
            'check_out_time' => $customTime,
            'total_duty_hours' => $dutyFormatted,
            'is_locked' => 1
        ]);
        break;

    case 'admin_set_shift':
        $empId = (int)($data['employee_id'] ?? 0);
        $date = $data['date'] ?? date('Y-m-d');
        $inTime = trim($data['check_in_time'] ?? '');
        $outTime = trim($data['check_out_time'] ?? '');
        $dayType = isset($data['day_type']) && in_array($data['day_type'], ['working', 'short_leave', 'half_day', 'swapped_off', 'alt_off', 'holiday', 'absent'], true)
            ? $data['day_type'] 
            : null;
        $holidayReason = isset($data['holiday_reason']) ? trim($data['holiday_reason']) : null;

        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Fetch employee department to check HOD permission scope
        $stmtEmpDept = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
        $stmtEmpDept->execute([$empId]);
        $targetDeptId = (int)$stmtEmpDept->fetchColumn();

        $canSetShift = $hasGlobalAttendance || ($isHod && in_array($targetDeptId, $managedDeptIds, true));
        if (!$canSetShift) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized: You can only adjust shift attendance for employees in your department.']);
            exit;
        }

        // Calculate duty hours if both provided
        $dutySeconds = 0;
        $dutyFormatted = null;

        if ($dayType === 'absent') {
            $inTime = '';
            $outTime = '';
        } else {
            if (!empty($inTime)) {
                $inTs = strtotime($inTime);
                if ($inTs !== false) {
                    $inTime = date('h:i A', $inTs);
                }
            }
            if (!empty($outTime)) {
                $outTs = strtotime($outTime);
                if ($outTs !== false) {
                    $outTime = date('h:i A', $outTs);
                }
            }
            if (!empty($inTime) && !empty($outTime)) {
                $inTs = strtotime($inTime);
                $outTs = strtotime($outTime);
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
                    $dutyFormatted = formatDutyTime($dutySeconds);
                }
            }
        }

        $stmt = $pdo->prepare("SELECT * FROM daily_sheets WHERE employee_id = ? AND sheet_date = ?");
        $stmt->execute([$empId, $date]);
        $sheet = $stmt->fetch();

        $isLocked = isset($data['is_locked']) ? (int)$data['is_locked'] : ($sheet ? (int)$sheet['is_locked'] : 0);
        // If check_out_time is explicitly cleared (empty), ensure sheet is unlocked so employee can work
        if (empty($outTime)) {
            $isLocked = 0;
        }

        // Effective day type logic
        $effectiveDayType = $dayType !== null ? $dayType : ($sheet['day_type'] ?? 'working');
        $effectiveReason = $holidayReason !== null ? $holidayReason : ($sheet['holiday_reason'] ?? null);

        // Resolve shift and late status
        $lateInfo = !empty($inTime) ? resolveEffectiveShiftAndLate($pdo, $empId, $date, $inTime) : null;
        $isLate = $lateInfo ? (int)$lateInfo['is_late'] : 0;
        $lateMinutes = $lateInfo ? (int)$lateInfo['late_minutes'] : 0;
        $effShift = $lateInfo ? $lateInfo['effective_shift_timing'] : ($sheet['effective_shift_timing'] ?? null);

        $lateExcused = isset($data['late_excused']) ? (int)$data['late_excused'] : ($sheet ? (int)$sheet['late_excused'] : 0);
        $lateExcusedReason = isset($data['late_excused_reason']) ? trim($data['late_excused_reason']) : ($sheet['late_excused_reason'] ?? null);

        if ($sheet) {
            $syncBioOut = !empty($outTime) ? $outTime : null;
            $update = $pdo->prepare("
                UPDATE daily_sheets 
                SET check_in_time = ?, check_out_time = ?, biometric_out_time = ?, total_duty_hours = ?, total_duty_seconds = ?, 
                    is_late = ?, late_minutes = ?, late_excused = ?, late_excused_reason = ?, effective_shift_timing = ?,
                    day_type = ?, holiday_reason = ?, holiday_marked_by = ?, is_locked = ?, updated_at = CURRENT_TIMESTAMP 
                WHERE id = ?
            ");
            $update->execute([
                !empty($inTime) ? $inTime : null,
                !empty($outTime) ? $outTime : null,
                $syncBioOut,
                $dutyFormatted,
                $dutySeconds,
                $isLate,
                $lateMinutes,
                $lateExcused,
                $lateExcusedReason,
                $effShift,
                $effectiveDayType,
                !empty($effectiveReason) ? $effectiveReason : null,
                $currentUserId,
                $isLocked,
                $sheet['id']
            ]);
            $sheetId = $sheet['id'];
        } else {
            $insert = $pdo->prepare("
                INSERT INTO daily_sheets (employee_id, sheet_date, check_in_time, check_out_time, total_duty_hours, total_duty_seconds, is_late, late_minutes, late_excused, late_excused_reason, effective_shift_timing, day_type, holiday_reason, holiday_marked_by, is_locked) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert->execute([
                $empId,
                $date,
                !empty($inTime) ? $inTime : null,
                !empty($outTime) ? $outTime : null,
                $dutyFormatted,
                $dutySeconds,
                $isLate,
                $lateMinutes,
                $lateExcused,
                $lateExcusedReason,
                $effShift,
                $effectiveDayType,
                !empty($effectiveReason) ? $effectiveReason : null,
                $currentUserId,
                $isLocked
            ]);
            $sheetId = $pdo->lastInsertId();
        }

        echo json_encode([
            'success' => true,
            'message' => 'Shift attendance updated successfully.',
            'sheet_id' => $sheetId,
            'check_in_time' => $inTime,
            'check_out_time' => $outTime,
            'total_duty_hours' => $dutyFormatted,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'late_excused' => $lateExcused,
            'effective_shift_timing' => $effShift,
            'day_type' => $effectiveDayType,
            'holiday_reason' => $effectiveReason,
            'is_locked' => $isLocked
        ]);
        break;

    case 'excuse_late':
        $empId = (int)($data['employee_id'] ?? 0);
        $date = $data['date'] ?? date('Y-m-d');
        $reason = trim($data['reason'] ?? 'Approved by supervisor / Shift swap');

        if (!$empId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Employee ID is required.']);
            exit;
        }

        // Check HOD or Admin permission
        $stmtEmpDept = $pdo->prepare("SELECT department_id FROM employees WHERE id = ?");
        $stmtEmpDept->execute([$empId]);
        $targetDeptId = (int)$stmtEmpDept->fetchColumn();

        $canExcuse = $hasGlobalAttendance || ($isHod && in_array($targetDeptId, $managedDeptIds, true));
        if (!$canExcuse) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Unauthorized: Only Admin or HOD can excuse late arrivals.']);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE daily_sheets SET late_excused = 1, late_excused_by = ?, late_excused_reason = ? WHERE employee_id = ? AND sheet_date = ?");
        $stmt->execute([$currentUserId, $reason, $empId, $date]);

        echo json_encode([
            'success' => true,
            'message' => 'Late arrival excused successfully.',
            'late_excused' => 1,
            'late_excused_reason' => $reason
        ]);
        break;

    case 'live_board':
        $date = $_GET['date'] ?? date('Y-m-d');

        // Run heavy biometric sync / heal only when explicitly requested (e.g. Refresh Roster button);
        // background ZKTeco heartbeat already keeps today's punches synced without blocking initial page paint.
        if (!empty($_GET['sync']) || !empty($_GET['force'])) {
            try {
                require_once __DIR__ . '/../includes/ZKTecoAttendanceService.php';
                require_once __DIR__ . '/../includes/ZKTecoMdbService.php';
                $zkService = new ZKTecoAttendanceService($pdo);
                $zkService->healOrphanMorningCheckouts();
                $mdbService = new ZKTecoMdbService($pdo);
                $forceSync = !empty($_GET['force']);
                $mdbService->syncIncremental($forceSync);
            } catch (Throwable $t) {
                // Non-blocking failover
            }
        }

        if (!empty($_GET['force'])) {
            try {
                $pdo->exec("
                    UPDATE daily_sheets 
                    SET check_out_time = NULL, 
                        total_duty_hours = NULL, 
                        total_duty_seconds = 0, 
                        is_locked = 0, 
                        remarks = TRIM(REPLACE(remarks, '[System Auto-Closed]', ''))
                    WHERE remarks LIKE '%[System Auto-Closed]%'
                ");
            } catch (Throwable $e) {}
        }
        $deptFilter = isset($_GET['department_id']) && $_GET['department_id'] !== '' && $_GET['department_id'] !== 'all' ? (int)$_GET['department_id'] : null;

        $whereClauses = ["e.is_active = 1"];
        $params = [$date];

        if (!$canViewAllAttendance && !empty($managedDeptIds)) {
            $inDepts = implode(',', array_fill(0, count($managedDeptIds), '?'));
            $whereClauses[] = "e.department_id IN ($inDepts)";
            foreach ($managedDeptIds as $md) {
                $params[] = $md;
            }
        } else if ($deptFilter) {
            $whereClauses[] = "e.department_id = ?";
            $params[] = $deptFilter;
        }

        $whereSql = "WHERE " . implode(' AND ', $whereClauses);

        $sql = "
            SELECT 
                e.id as employee_id,
                e.name,
                COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                e.designation,
                e.role,
                COALESCE(e.can_login, 1) as can_login,
                COALESCE(e.requires_worksheet, 1) as requires_worksheet,
                e.avatar,
                e.department_id,
                e.shift_timing,
                e.weekly_off,
                e.shift_policy,
                e.late_grace_minutes,
                d.name as department_name,
                d.require_hod_sheet_check,
                t.name as team_name,
                s.id as sheet_id,
                s.check_in_time,
                s.check_out_time,
                s.total_duty_hours,
                s.is_locked,
                s.is_late,
                s.late_minutes,
                s.late_excused,
                s.late_excused_by,
                s.late_excused_reason,
                s.effective_shift_timing,
                s.is_hod_checked,
                s.hod_checked_by,
                s.hod_checked_at,
                s.hod_checked_notes,
                s.day_type,
                s.holiday_reason,
                s.biometric_in_time,
                s.biometric_out_time,
                s.biometric_duty_hours,
                s.biometric_duty_seconds,
                s.whatsapp_in_time,
                s.whatsapp_out_time,
                s.whatsapp_duty_hours,
                s.whatsapp_duty_seconds,
                s.remarks,
                (SELECT COUNT(*) FROM sheet_entries se WHERE se.sheet_id = s.id AND COALESCE(se.entry_type, 'work') != 'break') as total_entries
            FROM employees e
            LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN teams t ON e.team_id = t.id
            LEFT JOIN daily_sheets s ON e.id = s.employee_id AND s.sheet_date = ?
            {$whereSql}
            ORDER BY 
                CASE e.role 
                    WHEN 'super_admin' THEN 1 
                    WHEN 'admin' THEN 1 
                    WHEN 'hr' THEN 2 
                    WHEN 'hod' THEN 3 
                    WHEN 'deputy_hod' THEN 4 
                    WHEN 'shift_supervisor' THEN 5 
                    WHEN 'team_lead' THEN 6 
                    WHEN 'coordinator' THEN 7 
                    WHEN 'quality_auditor' THEN 8 
                    ELSE 9 
                END,
                d.id ASC, t.id ASC, e.name ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $stats = [
            'total_employees' => count($rows),
            'checked_in' => 0,
            'checked_out' => 0,
            'missing_out' => 0,
            'day_off' => 0,
            'not_arrived' => 0,
            'late_count' => 0,
            'sheets_checked' => 0,
            'sheets_verified' => 0,
            'sheets_pending' => 0,
            'sheets_not_checked' => 0,
            'sheets_empty' => 0
        ];

        // Fetch approved HR leaves active on this date for O(1) lookup on Live Shift Roster
        $liveLeavesByEmp = [];
        try {
            $stmtLiveLv = $pdo->prepare("
                SELECT employee_id, leave_type, reason, days_count
                FROM hr_leaves
                WHERE status = 'approved'
                  AND ? BETWEEN start_date AND end_date
            ");
            $stmtLiveLv->execute([$date]);
            foreach ($stmtLiveLv->fetchAll(PDO::FETCH_ASSOC) as $lvRow) {
                $liveLeavesByEmp[(int)$lvRow['employee_id']] = $lvRow;
            }
        } catch (Throwable $e) {
            $liveLeavesByEmp = [];
        }

        // Fetch active month's duty rosters & date-range overrides for O(1) Weekly Off lookup
        $liveRostersByEmp = [];
        $liveOverridesByEmp = [];
        $targetMonthPrefix = substr($date, 0, 7);
        $targetDayOfWeek = date('l', strtotime($date));
        try {
            $stmtLiveRoster = $pdo->prepare("
                SELECT employee_id, weekly_off, shift_timing, off_dates_json
                FROM duty_rosters
                WHERE roster_month = ?
            ");
            $stmtLiveRoster->execute([$targetMonthPrefix]);
            foreach ($stmtLiveRoster->fetchAll(PDO::FETCH_ASSOC) as $rRow) {
                $liveRostersByEmp[(int)$rRow['employee_id']] = $rRow;
            }
        } catch (Throwable $e) {}

        try {
            $stmtLiveOv = $pdo->prepare("
                SELECT employee_id, shift_timing
                FROM duty_roster_overrides
                WHERE ? BETWEEN start_date AND end_date
                ORDER BY id ASC
            ");
            $stmtLiveOv->execute([$date]);
            foreach ($stmtLiveOv->fetchAll(PDO::FETCH_ASSOC) as $ovRow) {
                $liveOverridesByEmp[(int)$ovRow['employee_id']] = trim($ovRow['shift_timing'] ?? '');
            }
        } catch (Throwable $e) {}

        // Detect active overnight shifts started yesterday that are still ongoing today
        $activeOvernightShifts = [];
        if ($date === date('Y-m-d')) {
            $prevDate = date('Y-m-d', strtotime('-1 day'));
            $stmtPrevOpen = $pdo->prepare("
                SELECT id, employee_id, sheet_date, check_in_time, biometric_in_time, whatsapp_in_time, is_late, late_minutes, late_excused, late_excused_reason
                FROM daily_sheets 
                WHERE sheet_date = ? 
                  AND check_in_time IS NOT NULL AND check_in_time != ''
                  AND (check_out_time IS NULL OR check_out_time = '')
                  AND (is_locked = 0 OR is_locked IS NULL)
            ");
            $stmtPrevOpen->execute([$prevDate]);
            $nowTs = time();
            foreach ($stmtPrevOpen->fetchAll(PDO::FETCH_ASSOC) as $os) {
                $inTs = strtotime($os['sheet_date'] . ' ' . $os['check_in_time']);
                if ($inTs && ($nowTs - $inTs) >= 1800 && ($nowTs - $inTs) <= 64800) {
                    $activeOvernightShifts[(int)$os['employee_id']] = $os;
                }
            }
        }

        foreach ($rows as &$r) {
            // Self-heal inverted punches on today's live roster (accidental early checkout punch before checkin)
            if ($date === date('Y-m-d') && !empty($r['check_in_time']) && !empty($r['check_out_time'])) {
                $cInTs = strtotime($date . ' ' . $r['check_in_time']);
                $cOutTs = strtotime($date . ' ' . $r['check_out_time']);
                if ($cInTs && $cOutTs && $cOutTs < $cInTs) {
                    $inH = (int)date('H', $cInTs);
                    $outH = (int)date('H', $cOutTs);
                    if (!($inH >= 11 && $outH < 12)) {
                        // Inverted punch on same day! Clear checkout and restore to active on-duty
                        $r['check_out_time'] = null;
                        $r['total_duty_hours'] = null;
                        $r['is_locked'] = 0;

                        if (!empty($r['sheet_id'])) {
                            try {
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
                                ")->execute([$r['sheet_id']]);
                            } catch (Throwable $e) {}
                        }
                    }
                }
            }

            // Track late arrivals
            if (!empty($r['check_in_time']) && !empty($r['is_late']) && empty($r['late_excused'])) {
                $stats['late_count']++;
            }

            // Auto-calculate duty hours across midnight if check_out_time exists but duty hours are empty
            if (!empty($r['check_in_time']) && !empty($r['check_out_time']) && (empty($r['total_duty_hours']) || $r['total_duty_hours'] === '-')) {
                $cInTs = strtotime($date . ' ' . $r['check_in_time']);
                $cOutTs = strtotime($date . ' ' . $r['check_out_time']);
                if ($cOutTs < $cInTs) {
                    $inH = (int)date('H', $cInTs);
                    $outH = (int)date('H', $cOutTs);
                    if ($inH >= 11 && $outH < 12) {
                        $cOutTs = strtotime($date . ' ' . $r['check_out_time'] . ' +1 day');
                    } else {
                        $cOutTs = $cInTs;
                    }
                }
                $dutySec = max(0, $cOutTs - $cInTs);
                $h = floor($dutySec / 3600);
                $m = floor(($dutySec % 3600) / 60);
                $r['total_duty_hours'] = sprintf('%02d:%02d:00', $h, $m);
            }

            $liveLv = $liveLeavesByEmp[(int)$r['employee_id']] ?? null;
            $liveLvType = $liveLv ? strtolower(trim($liveLv['leave_type'] ?? '')) : '';
            $r['leave_type'] = $liveLvType ?: null;
            $r['leave_reason'] = $liveLv ? ($liveLv['reason'] ?? null) : null;

            $rowDayType = strtolower(trim($r['day_type'] ?? ''));
            $isRowSwapped = ($rowDayType === 'swapped_off' || $liveLvType === 'swapped_off');
            $isRowAltOff = ($rowDayType === 'alt_off' || $liveLvType === 'alt_off');
            $isRowShortLeave = ($rowDayType === 'short_leave' || $liveLvType === 'short_leave');
            $isRowHalfDay = ($rowDayType === 'half_day' || $liveLvType === 'half_day');
            $isRowFullLeave = ($liveLvType !== '' && !in_array($liveLvType, ['swapped_off', 'alt_off', 'short_leave', 'half_day'], true));

            // Resolve scheduled weekly off from monthly duty roster, employee profile, or date-range override
            $empIdInt = (int)$r['employee_id'];
            $empRosterRow = $liveRostersByEmp[$empIdInt] ?? null;
            $scheduledWeeklyOff = !empty($empRosterRow['weekly_off'])
                ? trim($empRosterRow['weekly_off'])
                : (!empty($r['weekly_off']) ? trim($r['weekly_off']) : 'Sunday');
            $empOffDates = !empty($empRosterRow['off_dates_json'])
                ? (json_decode($empRosterRow['off_dates_json'], true) ?: [])
                : [];

            $isEmpWeeklyOff = false;
            if (strcasecmp($targetDayOfWeek, $scheduledWeeklyOff) === 0) {
                $isEmpWeeklyOff = true;
            } elseif (stripos($scheduledWeeklyOff, $targetDayOfWeek) !== false) {
                // Supports multi-day weekly offs like "Friday & Saturday" or "Saturday & Sunday"
                $isEmpWeeklyOff = true;
            } elseif (stripos($scheduledWeeklyOff, 'Once in Month') !== false && in_array($date, $empOffDates, true)) {
                $isEmpWeeklyOff = true;
            }

            if (isset($liveOverridesByEmp[$empIdInt]) && $liveOverridesByEmp[$empIdInt] !== '') {
                $isEmpWeeklyOff = (strcasecmp($liveOverridesByEmp[$empIdInt], 'OFF') === 0);
            }
            $r['scheduled_weekly_off'] = $scheduledWeeklyOff;
            $r['is_weekly_off'] = $isEmpWeeklyOff ? 1 : 0;

            $r['partial_leave_type'] = $isRowShortLeave ? 'short_leave' : ($isRowHalfDay ? 'half_day' : null);

            if ($rowDayType === 'holiday' || $rowDayType === 'day_off') {
                $r['status'] = 'holiday';
                $stats['day_off']++;
            } else if ($isRowSwapped && empty($r['check_in_time'])) {
                $r['status'] = 'swapped_off';
                $stats['day_off']++;
            } else if ($isRowAltOff && empty($r['check_in_time'])) {
                $r['status'] = 'alt_off';
                $stats['day_off']++;
            } else if ($isRowFullLeave && empty($r['check_in_time'])) {
                $r['status'] = 'on_leave';
                $stats['day_off']++;
            } else if (!empty($r['check_in_time'])) {
                if (!empty($r['check_out_time'])) {
                    $r['status'] = 'checked_out';
                    $stats['checked_out']++;
                } else {
                    // Check if shift is still active or employee forgot to checkout
                    $cInTs = strtotime($date . ' ' . $r['check_in_time']);
                    $elapsedSec = $cInTs ? (time() - $cInTs) : 0;

                    // If shift date is in the past, or shift has exceeded 16 hours without checkout:
                    $isPastDate = ($date < date('Y-m-d'));
                    $nowHour = (int)date('H');
                    $cInHour = $cInTs ? (int)date('H', $cInTs) : 0;
                    // Overnight window from yesterday is ONLY active right now if today is the day after AND it's currently still morning (< 12:00 PM) AND check-in was evening/night (>= 16:00)
                    $isOvernightWindow = ($date === date('Y-m-d', strtotime('-1 day')) && $nowHour < 12 && $cInHour >= 16 && $elapsedSec <= 16 * 3600);

                    if (($isPastDate && !$isOvernightWindow) || $elapsedSec > 16 * 3600) {
                        $r['status'] = 'missing_out';
                        $r['is_missing_out'] = 1;
                        $stats['missing_out'] = ($stats['missing_out'] ?? 0) + 1;
                    } else {
                        $r['status'] = 'working';
                        $stats['checked_in']++;
                    }
                }
            } else if (isset($activeOvernightShifts[$empIdInt])) {
                // Employee is actively on duty in an overnight shift started yesterday
                $os = $activeOvernightShifts[$empIdInt];
                $r['sheet_id'] = $os['id'];
                $r['check_in_time'] = $os['check_in_time'];
                $r['biometric_in_time'] = $os['biometric_in_time'];
                $r['whatsapp_in_time'] = $os['whatsapp_in_time'];
                $r['status'] = 'working';
                $r['is_overnight'] = 1;
                $stats['checked_in']++;
            } else if ($isRowShortLeave) {
                $r['status'] = 'short_leave';
                $stats['day_off']++;
            } else if ($isRowHalfDay) {
                $r['status'] = 'half_day';
                $stats['day_off']++;
            } else if ($isEmpWeeklyOff && $rowDayType !== 'absent') {
                $r['status'] = 'weekly_off';
                $stats['day_off']++;
            } else {
                if ($date === date('Y-m-d')) {
                    $r['status'] = 'not_arrived';
                } else {
                    $r['status'] = 'absent';
                }
                $stats['not_arrived']++;
            }

            $needsWorksheet = ((int)($r['can_login'] ?? 1) === 1 && (int)($r['requires_worksheet'] ?? 1) === 1);
            $r['requires_worksheet'] = $needsWorksheet ? 1 : 0;

            $isChecked = !empty($r['is_hod_checked']);
            if (!$needsWorksheet) {
                $r['sheet_status'] = 'not_required';
            } elseif ($isChecked) {
                $r['sheet_status'] = 'checked';
                $stats['sheets_checked']++;
                $stats['sheets_verified']++;
            } elseif ($r['status'] === 'checked_out') {
                // When employee checks out, show as pending check
                $r['sheet_status'] = 'pending';
                $stats['sheets_pending']++;
            } elseif ($r['status'] === 'working') {
                $r['sheet_status'] = 'working';
                $stats['sheets_empty']++;
            } elseif ($r['status'] === 'missing_out') {
                $r['sheet_status'] = 'missing_out';
                $stats['sheets_not_checked']++;
            } else {
                $r['sheet_status'] = 'not_checked';
                $stats['sheets_not_checked']++;
                $stats['sheets_empty']++;
            }
        }

        // Determine if HOD checked system is enabled for this view
        $hasHodCheckEnabled = false;
        if (!empty($deptFilter) && $deptFilter !== 'all') {
            $stmtD = $pdo->prepare("SELECT require_hod_sheet_check FROM departments WHERE id = ?");
            $stmtD->execute([(int)$deptFilter]);
            $deptCheckVal = $stmtD->fetchColumn();
            if ($deptCheckVal !== false) {
                $hasHodCheckEnabled = ((int)$deptCheckVal === 1);
            }
        } elseif ($isHod && !empty($managedDeptIds)) {
            $inD = implode(',', array_map('intval', $managedDeptIds));
            $deptCheckVal = $pdo->query("SELECT MAX(require_hod_sheet_check) FROM departments WHERE id IN ($inD)")->fetchColumn();
            $hasHodCheckEnabled = ((int)$deptCheckVal === 1);
        } else {
            foreach ($rows as $r) {
                if (!empty($r['require_hod_sheet_check'])) {
                    $hasHodCheckEnabled = true;
                    break;
                }
            }
        }

        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success' => true,
            'date' => $date,
            'stats' => $stats,
            'has_hod_check_enabled' => $hasHodCheckEnabled,
            'employees' => $rows
        ]);
        exit;

    case 'attendance_report':
        try {
            $rawMonth = !empty($_GET['month']) ? trim($_GET['month']) : date('Y-m');
            $rawStart = !empty($_GET['start_date']) ? trim($_GET['start_date']) : '';
            $rawEnd = !empty($_GET['end_date']) ? trim($_GET['end_date']) : '';

            if (!empty($rawStart) && !empty($rawEnd)) {
                $startDate = $rawStart;
                $endDate = $rawEnd;
            } elseif (!empty($rawStart)) {
                $startDate = $rawStart;
                $endDate = date('Y-m-t', strtotime($startDate));
            } elseif (!empty($rawEnd)) {
                $endDate = $rawEnd;
                $startDate = substr($endDate, 0, 7) . '-01';
            } else {
                $startDate = $rawMonth . '-01';
                $endDate = date('Y-m-t', strtotime($startDate));
            }

            // Ensure valid chronological ordering
            if (strtotime($startDate) > strtotime($endDate)) {
                $tmp = $startDate;
                $startDate = $endDate;
                $endDate = $tmp;
            }

            $empIdFilter = isset($_GET['employee_id']) && $_GET['employee_id'] !== '' && $_GET['employee_id'] !== 'all' ? (int)$_GET['employee_id'] : null;
            $deptFilter = isset($_GET['department_id']) && $_GET['department_id'] !== '' && $_GET['department_id'] !== 'all' ? (int)$_GET['department_id'] : null;
            $rawStandardParam = $_GET['standard_hours'] ?? 'auto';

            $whereClauses = ["e.is_active = 1"];
            $params = [];

            if (!$canViewAllAttendance && !empty($managedDeptIds)) {
                $inDepts = implode(',', array_fill(0, count($managedDeptIds), '?'));
                $whereClauses[] = "e.department_id IN ($inDepts)";
                foreach ($managedDeptIds as $md) {
                    $params[] = $md;
                }
            } else if ($deptFilter) {
                $whereClauses[] = "e.department_id = ?";
                $params[] = $deptFilter;
            }

            if ($empIdFilter) {
                $whereClauses[] = "e.id = ?";
                $params[] = $empIdFilter;
            }

            $whereSql = "WHERE " . implode(' AND ', $whereClauses);

            $empStmt = $pdo->prepare("
                SELECT e.id, e.name, e.email, e.designation, e.role, e.avatar, e.department_id, e.weekly_off, e.created_at,
                       e.shift_timing, e.late_grace_minutes,
                       COALESCE(e.shift_policy, 'fixed') as emp_shift_policy,
                       p.joining_date,
                       COALESCE(p.expected_hours, 8.0) as expected_hours,
                       COALESCE(p.shift_policy, 'standard_8h') as shift_policy,
                       d.name as department_name, t.name as team_name
                FROM employees e
                LEFT JOIN hr_employee_profiles p ON e.id = p.employee_id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN teams t ON e.team_id = t.id
                {$whereSql}
                ORDER BY 
                    CASE e.role 
                        WHEN 'super_admin' THEN 1 
                        WHEN 'admin' THEN 1 
                        WHEN 'hr' THEN 2 
                        WHEN 'hod' THEN 3 
                        WHEN 'deputy_hod' THEN 4 
                        WHEN 'shift_supervisor' THEN 5 
                        WHEN 'team_lead' THEN 6 
                        WHEN 'coordinator' THEN 7 
                        WHEN 'quality_auditor' THEN 8 
                        ELSE 9 
                    END,
                    d.id ASC, e.name ASC
            ");
            $empStmt->execute($params);
            $employees = $empStmt->fetchAll();

            $includeDetails = isset($_GET['include_details']) && ($_GET['include_details'] === '1' || $_GET['include_details'] === 'true');
            $isSingleEmployee = ($empIdFilter !== null);
            $needDetails = ($isSingleEmployee || $includeDetails);

            // Fetch duty rosters for months in the report period to respect employee scheduled weekly off
            $startMonth = date('Y-m', strtotime($startDate));
            $endMonth = date('Y-m', strtotime($endDate));
            $periodMonths = array_unique([$startMonth, $endMonth]);
            $inRosterPlaceholders = implode(',', array_fill(0, count($periodMonths), '?'));
            $rosterParams = $periodMonths;
            $rosterSql = "
                SELECT employee_id, roster_month, weekly_off, shift_timing, off_dates_json 
                FROM duty_rosters 
                WHERE roster_month IN ($inRosterPlaceholders)
            ";
            if ($empIdFilter) {
                $rosterSql .= " AND employee_id = ?";
                $rosterParams[] = $empIdFilter;
            }
            $rostersByEmpAndMonth = [];
            try {
                $rosterStmt = $pdo->prepare($rosterSql);
                $rosterStmt->execute($rosterParams);
                while ($rost = $rosterStmt->fetch(PDO::FETCH_ASSOC)) {
                    $rostersByEmpAndMonth[$rost['employee_id']][$rost['roster_month']] = $rost;
                }
            } catch (Exception $e) {
                $rostersByEmpAndMonth = [];
            }

            // Fetch temporary date-range shift overrides overlapping this period
            $overridesByEmp = [];
            try {
                $ovSql = "
                    SELECT employee_id, start_date, end_date, shift_timing, reason
                    FROM duty_roster_overrides
                    WHERE start_date <= ? AND end_date >= ?
                ";
                $ovParams = [$endDate, $startDate];
                if ($empIdFilter) {
                    $ovSql .= " AND employee_id = ?";
                    $ovParams[] = $empIdFilter;
                }
                $ovSql .= " ORDER BY id ASC";
                $ovStmt = $pdo->prepare($ovSql);
                $ovStmt->execute($ovParams);
                while ($ov = $ovStmt->fetch(PDO::FETCH_ASSOC)) {
                    $overridesByEmp[(int)$ov['employee_id']][] = $ov;
                }
            } catch (Exception $e) {
                $overridesByEmp = [];
            }

            // Fetch daily sheets for this date range with lean columns (avoid heavy subquery)
            $sheetSql = "
                SELECT ds.id, ds.employee_id, ds.sheet_date, ds.check_in_time, ds.check_out_time, 
                       ds.total_duty_seconds, ds.is_locked, ds.work_summary, ds.remarks,
                       ds.day_type, ds.holiday_reason,
                       ds.is_late, ds.late_minutes, ds.late_excused, ds.late_excused_by, ds.late_excused_reason, ds.effective_shift_timing,
                       ds.biometric_in_time, ds.biometric_out_time, ds.biometric_duty_hours, ds.biometric_duty_seconds,
                       ds.whatsapp_in_time, ds.whatsapp_out_time, ds.whatsapp_duty_hours, ds.whatsapp_duty_seconds
                FROM daily_sheets ds
                WHERE ds.sheet_date BETWEEN ? AND ?
            ";
            $sheetParams = [$startDate, $endDate];
            if ($empIdFilter) {
                $sheetSql .= " AND ds.employee_id = ?";
                $sheetParams[] = $empIdFilter;
            }
            $sheetStmt = $pdo->prepare($sheetSql);
            $sheetStmt->execute($sheetParams);
            $allSheets = $sheetStmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Group sheets by employee_id and date for O(1) lookup
            $sheetsByEmp = [];
            foreach ($allSheets as $sh) {
                $sheetsByEmp[$sh['employee_id']][$sh['sheet_date']] = $sh;
            }

            // Fetch all approved leaves and index by employee_id for O(1) employee lookup
            $leavesByEmp = [];
            try {
                $leaveSql = "
                    SELECT employee_id, start_date, end_date, leave_type, reason, leave_session, reference_date 
                    FROM hr_leaves 
                    WHERE status = 'approved' 
                      AND ((start_date BETWEEN ? AND ?) OR (end_date BETWEEN ? AND ?) OR (start_date <= ? AND end_date >= ?))
                ";
                $leaveParams = [$startDate, $endDate, $startDate, $endDate, $startDate, $endDate];
                if ($empIdFilter) {
                    $leaveSql .= " AND employee_id = ?";
                    $leaveParams[] = $empIdFilter;
                }
                try {
                    $leaveStmt = $pdo->prepare($leaveSql);
                    $leaveStmt->execute($leaveParams);
                } catch (Exception $colEx) {
                    // Fallback if extended columns not yet migrated
                    $leaveSqlFallback = str_replace(', leave_session, reference_date', '', $leaveSql);
                    $leaveStmt = $pdo->prepare($leaveSqlFallback);
                    $leaveStmt->execute($leaveParams);
                }
                while ($lv = $leaveStmt->fetch(PDO::FETCH_ASSOC)) {
                    $leavesByEmp[$lv['employee_id']][] = $lv;
                }
            } catch (Exception $e) {
                $leavesByEmp = [];
            }

            // Fetch mistakes within the evaluation window
            $mistakesByEmpAndDate = [];
            $mistakesCountByEmp = [];
            try {
                $mSql = "
                    SELECT id, employee_id, mistake_date, category, severity, title 
                    FROM employee_mistakes 
                    WHERE mistake_date BETWEEN ? AND ?
                ";
                $mParams = [$startDate, $endDate];
                if ($empIdFilter) {
                    $mSql .= " AND employee_id = ?";
                    $mParams[] = $empIdFilter;
                }
                $mStmt = $pdo->prepare($mSql);
                $mStmt->execute($mParams);
                while ($mRow = $mStmt->fetch(PDO::FETCH_ASSOC)) {
                    $eId = (int)$mRow['employee_id'];
                    $mDate = $mRow['mistake_date'];
                    $mistakesByEmpAndDate[$eId][$mDate][] = $mRow;
                    $mistakesCountByEmp[$eId] = ($mistakesCountByEmp[$eId] ?? 0) + 1;
                }
            } catch (Exception $e) {}

            // Generate list of days between startDate and endDate
            $periodDates = [];
            $currDate = $startDate;
            $today = date('Y-m-d');
            while (strtotime($currDate) <= strtotime($endDate)) {
                $periodDates[] = [
                    'date' => $currDate,
                    'day' => date('l', strtotime($currDate)),
                    'day_num' => (int)date('d', strtotime($currDate)),
                    'is_future' => ($currDate > $today),
                    'is_today' => ($currDate === $today),
                    'is_past' => ($currDate < $today)
                ];
                $currDate = date('Y-m-d', strtotime($currDate . ' +1 day'));
            }

            $reportData = [];
            $grandTotals = [
                'total_employees' => count($employees),
                'total_days_evaluated' => count($periodDates),
                'total_present_full' => 0,
                'total_short_leaves' => 0,
                'total_half_leaves' => 0,
                'total_approved_leaves' => 0,
                'total_absences' => 0,
                'total_late_days' => 0,
                'total_late_minutes' => 0,
                'total_late_excused_days' => 0,
                'total_duty_seconds' => 0,
                'total_duty_hours' => 0,
                'total_expected_hours' => 0,
                'total_mistakes' => array_sum($mistakesCountByEmp)
            ];

            foreach ($employees as $emp) {
                $empId = (int)$emp['id'];
                $empExpectedHours = isset($emp['expected_hours']) ? (float)$emp['expected_hours'] : 8.0;

                // Determine effective daily shift hours
                $isOpenFlexible = ($rawStandardParam === 'open' || ($rawStandardParam === 'auto' && $empExpectedHours <= 0.0));
                $shiftHours = $isOpenFlexible ? 0.0 : (($rawStandardParam !== 'auto' && is_numeric($rawStandardParam)) ? (float)$rawStandardParam : $empExpectedHours);

                $empRecords = [];
                $empSummary = [
                    'full_days' => 0,
                    'short_leaves' => 0,
                    'half_leaves' => 0,
                    'incomplete' => 0,
                    'approved_leaves' => 0,
                    'absences' => 0,
                    'late_days' => 0,
                    'late_minutes' => 0,
                    'late_excused_days' => 0,
                    'total_duty_seconds' => 0,
                    'total_duty_hours' => 0,
                    'expected_duty_hours' => 0,
                    'working_days_count' => 0,
                    'is_flexible' => $isOpenFlexible,
                    'shift_hours' => $shiftHours,
                    'weekly_hours' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0],
                    'off_days_worked' => 0,
                    'alt_days_taken' => 0,
                    'comp_off_balance' => 0,
                    'total_mistakes' => $mistakesCountByEmp[$empId] ?? 0
                ];

                $empLeaves = $leavesByEmp[$empId] ?? [];

                // Resolve effective employee joining date (from HR profile or employee creation)
                $effectiveJoiningDate = null;
                if (!empty($emp['joining_date'])) {
                    $effectiveJoiningDate = $emp['joining_date'];
                    // If joining_date defaulted to 1st of the month, but employee was created later in that same month, use created_at date
                    if (!empty($emp['created_at'])) {
                        $createdDate = substr($emp['created_at'], 0, 10);
                        $monthStart = substr($createdDate, 0, 7) . '-01';
                        if ($effectiveJoiningDate === $monthStart && $createdDate > $monthStart) {
                            $effectiveJoiningDate = $createdDate;
                        }
                    }
                } elseif (!empty($emp['created_at'])) {
                    $effectiveJoiningDate = substr($emp['created_at'], 0, 10);
                }

                // Detect earliest active attendance/work date in the period or recorded sheets
                $earliestActivityDate = null;
                if (!empty($sheetsByEmp[$empId])) {
                    foreach ($sheetsByEmp[$empId] as $sDt => $sRow) {
                        $hasAct = !empty($sRow['check_in_time']) || ((int)($sRow['total_duty_seconds'] ?? 0) > 0) || (!empty($sRow['day_type']) && $sRow['day_type'] !== 'absent');
                        if ($hasAct) {
                            if ($earliestActivityDate === null || $sDt < $earliestActivityDate) {
                                $earliestActivityDate = $sDt;
                            }
                        }
                    }
                }
                if (!empty($empLeaves)) {
                    foreach ($empLeaves as $lv) {
                        $lvStart = $lv['start_date'] ?? null;
                        if ($lvStart && ($earliestActivityDate === null || $lvStart < $earliestActivityDate)) {
                            $earliestActivityDate = $lvStart;
                        }
                    }
                }

                // If employee has logged activity or leaves earlier than their joining date / created_at date,
                // their effective joining date must be at least as early as that first active date.
                if ($earliestActivityDate !== null) {
                    if ($effectiveJoiningDate === null || $earliestActivityDate < $effectiveJoiningDate) {
                        $effectiveJoiningDate = $earliestActivityDate;
                    }
                }

                // Step 1: Pre-analyze all days in period to detect worked weekly off days and candidate rotation days
                $dayMetaMap = [];
                $workedOffDays = [];
                $unclockedDays = [];

                foreach ($periodDates as $d) {
                    $dt = $d['date'];
                    $monthPrefix = substr($dt, 0, 7);
                    $sheet = $sheetsByEmp[$empId][$dt] ?? null;

                    // Resolve employee weekly off from duty roster or employee profile
                    $empRoster = $rostersByEmpAndMonth[$empId][$monthPrefix] ?? null;
                    $scheduledWeeklyOff = !empty($empRoster['weekly_off']) 
                        ? trim($empRoster['weekly_off']) 
                        : (!empty($emp['weekly_off']) ? trim($emp['weekly_off']) : 'Sunday');
                    $scheduledShiftTiming = !empty($empRoster['shift_timing']) 
                        ? trim($empRoster['shift_timing']) 
                        : (!empty($emp['shift_timing']) ? trim($emp['shift_timing']) : '10:00 AM TO 6:00 PM');
                    $empOffDates = !empty($empRoster['off_dates_json']) 
                        ? (json_decode($empRoster['off_dates_json'], true) ?: []) 
                        : [];

                    $dayOfWeek = $d['day'];
                    $isEmpWeeklyOff = false;
                    if (strcasecmp($dayOfWeek, $scheduledWeeklyOff) === 0) {
                        $isEmpWeeklyOff = true;
                    } elseif (stripos($scheduledWeeklyOff, 'Once in Month') !== false && in_array($dt, $empOffDates, true)) {
                        $isEmpWeeklyOff = true;
                    }

                    // Apply date-specific temporary shift override if scheduled for this date
                    $hasShiftOverride = false;
                    $empOverrides = $overridesByEmp[$empId] ?? [];
                    if (!empty($empOverrides)) {
                        foreach ($empOverrides as $ovRow) {
                            if ($dt >= $ovRow['start_date'] && $dt <= $ovRow['end_date']) {
                                $ovShift = trim($ovRow['shift_timing']);
                                if ($ovShift !== '') {
                                    $scheduledShiftTiming = $ovShift;
                                    $hasShiftOverride = true;
                                    if (strcasecmp($ovShift, 'OFF') === 0) {
                                        $isEmpWeeklyOff = true;
                                    } else {
                                        $isEmpWeeklyOff = false;
                                    }
                                }
                            }
                        }
                    }

                    // Check if on approved leave (full-day, partial short/half, or rotated swapped/alt off)
                    $isOnLeave = false;
                    $leaveType = '';
                    $leaveReason = '';
                    $leaveSession = '';
                    $leaveRefDate = '';
                    if (!empty($empLeaves)) {
                        foreach ($empLeaves as $lv) {
                            if ($dt >= $lv['start_date'] && $dt <= $lv['end_date']) {
                                $isOnLeave = true;
                                $leaveType = strtolower(trim($lv['leave_type'] ?? ''));
                                $leaveReason = $lv['reason'] ?? '';
                                $leaveSession = $lv['leave_session'] ?? '';
                                $leaveRefDate = $lv['reference_date'] ?? '';
                                break;
                            }
                        }
                    }

                    $isPartialLeaveType = in_array($leaveType, ['short_leave', 'half_day'], true);
                    $isRotatedLeaveType = in_array($leaveType, ['swapped_off', 'alt_off'], true);
                    $isFullLeave = ($isOnLeave && !$isPartialLeaveType && !$isRotatedLeaveType);

                    $dutySeconds = $sheet ? (int)$sheet['total_duty_seconds'] : 0;
                    if ($sheet && empty($sheet['check_out_time']) && !empty($sheet['check_in_time']) && $dt === $today) {
                        $inTs = strtotime($dt . ' ' . $sheet['check_in_time']);
                        if ($inTs) $dutySeconds = max(0, time() - $inTs);
                    }
                    $dutyHours = round($dutySeconds / 3600, 2);

                    $explicitDayType = $sheet ? ($sheet['day_type'] ?? '') : '';
                    $holidayReason = $sheet ? ($sheet['holiday_reason'] ?? '') : '';
                    $isExplicitRest = in_array($explicitDayType, ['holiday', 'swapped_off', 'alt_off', 'day_off'], true) || $isRotatedLeaveType;
                    $isExplicitPartial = in_array($explicitDayType, ['short_leave', 'half_day'], true) || $isPartialLeaveType;
                    $isExplicitAbsent = ($explicitDayType === 'absent');

                    // Check if day is prior to employee's joining date (pre-employment)
                    // Rule: Can ONLY be pre-employment if strictly prior to effective joining date AND prior to their very first active date
                    $isPreEmployment = false;
                    if ($effectiveJoiningDate && $dt < $effectiveJoiningDate && ($earliestActivityDate === null || $dt < $earliestActivityDate)) {
                        if ($dutySeconds == 0 && empty($sheet['check_in_time']) && !$isOnLeave && !$isExplicitAbsent) {
                            $isPreEmployment = true;
                        }
                    }

                    if ($d['is_past']) {
                        if ($isEmpWeeklyOff && $dutyHours >= 1.0) {
                            $workedOffDays[] = [
                                'date' => $dt,
                                'duty_hours' => $dutyHours,
                                'day' => $dayOfWeek,
                                'ts' => strtotime($dt)
                            ];
                        } elseif (!$isEmpWeeklyOff && !$isExplicitRest && !$isExplicitPartial && !$isFullLeave && $dutySeconds == 0 && empty($sheet['check_in_time']) && !$isPreEmployment) {
                            $unclockedDays[] = [
                                'date' => $dt,
                                'day' => $dayOfWeek,
                                'ts' => strtotime($dt)
                            ];
                        }
                    } elseif ($d['is_today'] && $isEmpWeeklyOff && $dutyHours >= 1.0) {
                        $workedOffDays[] = [
                            'date' => $dt,
                            'duty_hours' => $dutyHours,
                            'day' => $dayOfWeek,
                            'ts' => strtotime($dt)
                        ];
                    }

                    $dayMetaMap[$dt] = [
                        'sheet' => $sheet,
                        'is_weekly_off' => $isEmpWeeklyOff,
                        'scheduled_weekly_off' => $scheduledWeeklyOff,
                        'scheduled_shift_timing' => $scheduledShiftTiming,
                        'has_shift_override' => $hasShiftOverride,
                        'is_on_leave' => $isOnLeave,
                        'is_full_leave' => $isFullLeave,
                        'leave_type' => $leaveType,
                        'leave_reason' => $leaveReason,
                        'leave_session' => $leaveSession,
                        'leave_ref_date' => $leaveRefDate,
                        'duty_seconds' => $dutySeconds,
                        'duty_hours' => $dutyHours,
                        'explicit_day_type' => $explicitDayType,
                        'holiday_reason' => $holidayReason,
                        'is_pre_employment' => $isPreEmployment
                    ];
                }

                // Step 2: Auto-pair unclocked days with worked weekly off days within +/- 6 days (same weekly rotation)
                $autoSwappedMap = [];
                $pairedWorkedOffMap = [];

                foreach ($workedOffDays as $wItem) {
                    $wDate = $wItem['date'];
                    $wDay = $wItem['day'];
                    $wTs = $wItem['ts'];

                    $bestUDate = null;
                    $bestUDay = null;
                    $minDiff = 999999;
                    foreach ($unclockedDays as $uItem) {
                        $uDate = $uItem['date'];
                        if (isset($autoSwappedMap[$uDate])) continue;
                        $diff = abs(($uItem['ts'] - $wTs) / 86400);
                        if ($diff <= 6 && $diff < $minDiff) {
                            $minDiff = $diff;
                            $bestUDate = $uDate;
                            $bestUDay = $uItem['day'];
                        }
                    }

                    if ($bestUDate) {
                        $autoSwappedMap[$bestUDate] = [
                            'swapped_with_date' => $wDate,
                            'swapped_with_day' => $wDay,
                            'note' => "Rotated weekly off with {$wDay} ({$wDate})"
                        ];
                        $pairedWorkedOffMap[$wDate] = [
                            'swapped_with_date' => $bestUDate,
                            'swapped_with_day' => $bestUDay,
                            'note' => "Rotated with {$bestUDay} ({$bestUDate})"
                        ];
                    }
                }

                // Step 3: Evaluate each day with awareness of rotated off days and comp off
                foreach ($periodDates as $d) {
                    $dt = $d['date'];
                    $meta = $dayMetaMap[$dt];
                    $sheet = $meta['sheet'];
                    $isEmpWeeklyOff = $meta['is_weekly_off'];
                    $scheduledWeeklyOff = $meta['scheduled_weekly_off'];
                    $isOnLeave = $meta['is_on_leave'];
                    $isFullLeave = $meta['is_full_leave'] ?? false;
                    $leaveType = $meta['leave_type'];
                    $leaveReason = $meta['leave_reason'];
                    $leaveSession = $meta['leave_session'] ?? '';
                    $leaveRefDate = $meta['leave_ref_date'] ?? '';
                    $dutySeconds = $meta['duty_seconds'];
                    $dutyHours = $meta['duty_hours'];
                    $explicitDayType = $meta['explicit_day_type'];
                    $holidayReason = $meta['holiday_reason'];

                    $isPreEmployment = $meta['is_pre_employment'] ?? false;

                    $isSwappedOff = ($explicitDayType === 'swapped_off') || ($leaveType === 'swapped_off') || isset($autoSwappedMap[$dt]);
                    $isAltOff = ($explicitDayType === 'alt_off') || ($leaveType === 'alt_off');
                    $isApprovedShortLeave = ($explicitDayType === 'short_leave') || ($leaveType === 'short_leave');
                    $isApprovedHalfDay = ($explicitDayType === 'half_day') || ($leaveType === 'half_day');
                    $isExplicitHoliday = ($explicitDayType === 'holiday' || $explicitDayType === 'day_off');

                    $isDayOff = ($isExplicitHoliday || $isSwappedOff || $isAltOff);
                    $isRestDay = ($isEmpWeeklyOff || $isDayOff);

                    $isOffDayWorked = ($isEmpWeeklyOff && $dutyHours >= 1.0);
                    if ($isOffDayWorked && !$d['is_future']) {
                        $empSummary['off_days_worked']++;
                    }
                    if (($isSwappedOff || $isAltOff) && !$d['is_future']) {
                        $empSummary['alt_days_taken']++;
                    }

                    $weekNum = min(6, (int)ceil($d['day_num'] / 7));
                    $fullThreshold = max(1.0, $shiftHours - 0.5);
                    $shortThreshold = max(1.0, round($shiftHours * 0.65, 1));
                    $halfThreshold = max(0.5, round($shiftHours * 0.35, 1));

                    $hasCheckIn = !empty($sheet['check_in_time']);
                    $hasCheckOut = !empty($sheet['check_out_time']);

                    $isLateDay = $sheet ? (int)($sheet['is_late'] ?? 0) : 0;
                    $lateMinutesDay = $sheet ? (int)($sheet['late_minutes'] ?? 0) : 0;
                    $lateExcusedDay = $sheet ? (int)($sheet['late_excused'] ?? 0) : 0;
                    $lateExcusedByDay = $sheet['late_excused_by'] ?? null;
                    $lateExcusedReasonDay = $sheet['late_excused_reason'] ?? '';
                    $effShiftDay = $sheet['effective_shift_timing'] ?? null;

                    // Dynamically evaluate late status if check-in exists and either uncalculated, overridden, or sheet has null/outdated effective shift
                    $dayScheduledShift = $meta['scheduled_shift_timing'] ?? $scheduledShiftTiming;
                    $dayHasOverride = !empty($meta['has_shift_override']);
                    if ($sheet && $hasCheckIn && (empty($effShiftDay) || ($dayHasOverride && $effShiftDay !== $dayScheduledShift && empty($lateExcusedDay)) || ($isLateDay === 0 && empty($lateExcusedDay)))) {
                        $evalLate = resolveEffectiveShiftAndLate($pdo, $empId, $dt, $sheet['check_in_time'], $dayScheduledShift);
                        if ($evalLate) {
                            $isLateDay = (int)$evalLate['is_late'];
                            $lateMinutesDay = (int)$evalLate['late_minutes'];
                            $effShiftDay = $evalLate['effective_shift_timing'];
                            // Persist so database and future queries are always aligned
                            try {
                                $stmtUpLate = $pdo->prepare("UPDATE daily_sheets SET is_late = ?, late_minutes = ?, effective_shift_timing = ? WHERE id = ?");
                                $stmtUpLate->execute([$isLateDay, $lateMinutesDay, $effShiftDay, $sheet['id']]);
                            } catch (Exception $e) {}
                        }
                    }

                    if (!$d['is_future'] && $isLateDay) {
                        if ($lateExcusedDay) {
                            $empSummary['late_excused_days']++;
                            $grandTotals['total_late_excused_days']++;
                        } else {
                            $empSummary['late_days']++;
                            $empSummary['late_minutes'] += $lateMinutesDay;
                            $grandTotals['total_late_days']++;
                            $grandTotals['total_late_minutes'] += $lateMinutesDay;
                        }
                    }

                    if (!$d['is_future']) {
                        $empSummary['total_duty_seconds'] += $dutySeconds;
                        $empSummary['total_duty_hours'] += $dutyHours;
                        $empSummary['weekly_hours'][$weekNum] += $dutyHours;

                        // Adjust expected shift hours fairly for approved Short Leave (-2h) or Half Day (-50%)
                        $dayExpectedShiftHours = $shiftHours;
                        if ($isApprovedHalfDay) {
                            $dayExpectedShiftHours = round($shiftHours * 0.5, 2);
                        } elseif ($isApprovedShortLeave) {
                            $dayExpectedShiftHours = max(0, round($shiftHours - min(2.0, $shiftHours * 0.25), 2));
                        }

                        if ($d['is_past']) {
                            if (!$isPreEmployment) {
                                $empSummary['working_days_count']++;
                                if (!$isOpenFlexible && !$isRestDay && !$isFullLeave) {
                                    $empSummary['expected_duty_hours'] += $dayExpectedShiftHours;
                                }
                            }
                        } elseif ($d['is_today']) {
                            if ($hasCheckOut) {
                                $empSummary['working_days_count']++;
                                if (!$isOpenFlexible && !$isRestDay && !$isFullLeave) {
                                    $empSummary['expected_duty_hours'] += $dayExpectedShiftHours;
                                }
                            } elseif ($hasCheckIn) {
                                $empSummary['working_days_count']++;
                                if (!$isOpenFlexible && !$isRestDay && !$isFullLeave && $dutyHours >= $fullThreshold) {
                                    $empSummary['expected_duty_hours'] += $dayExpectedShiftHours;
                                }
                            }
                        }
                    }

                    $swappedNote = '';
                    if ($isSwappedOff) {
                        $refSuffix = $leaveRefDate ? " (Swapped with {$leaveRefDate})" : '';
                        $swappedNote = $holidayReason ?: (($leaveReason ? $leaveReason . $refSuffix : '') ?: (isset($autoSwappedMap[$dt]) ? $autoSwappedMap[$dt]['note'] : 'Rotated Weekly Off'));
                    } elseif ($isAltOff) {
                        $refSuffix = $leaveRefDate ? " (Against {$leaveRefDate})" : '';
                        $swappedNote = $holidayReason ?: (($leaveReason ? $leaveReason . $refSuffix : '') ?: 'Alternate Day Off');
                    }

                    // Dynamic Classification Rules
                    if ($d['is_future']) {
                        $status = 'upcoming';
                        $statusLabel = 'Upcoming';
                        $badgeClass = 'badge-upcoming';
                    } elseif ($isExplicitAbsent) {
                        $status = 'absent';
                        $statusLabel = '🔴 Absent';
                        $badgeClass = 'badge-absent';
                        $empSummary['absences']++;
                        $grandTotals['total_absences']++;
                    } elseif ($isPreEmployment) {
                        $status = 'not_joined';
                        $statusLabel = '⚪ Not Joined Yet';
                        $badgeClass = 'badge-upcoming';
                        if (!isset($empSummary['not_joined_days'])) $empSummary['not_joined_days'] = 0;
                        $empSummary['not_joined_days']++;
                    } elseif ($isFullLeave) {
                        $status = 'approved_leave';
                        $statusLabel = '🌴 ' . ucfirst($leaveType) . ' Leave';
                        $badgeClass = 'badge-leave';
                        $empSummary['approved_leaves']++;
                        $grandTotals['total_approved_leaves']++;
                    } elseif ($isSwappedOff) {
                        $status = 'swapped_off';
                        $statusLabel = '🔄 Swapped Weekly Off';
                        $badgeClass = 'badge-swapped-off';
                    } elseif ($isAltOff) {
                        $status = 'alt_off';
                        $statusLabel = '⭐ Alternate Day Off';
                        $badgeClass = 'badge-alt-off';
                    } elseif ($isApprovedHalfDay) {
                        $status = 'half_leave';
                        $sessLabel = $leaveSession ? " • {$leaveSession}" : '';
                        $statusLabel = "🟠 Half Day{$sessLabel}";
                        $badgeClass = 'badge-half-leave';
                        $empSummary['half_leaves']++;
                        $grandTotals['total_half_leaves']++;
                    } elseif ($isApprovedShortLeave) {
                        $status = 'short_leave';
                        $sessLabel = $leaveSession ? " • {$leaveSession}" : '';
                        $statusLabel = "🟡 Short Leave{$sessLabel}";
                        $badgeClass = 'badge-short-leave';
                        $empSummary['short_leaves']++;
                        $grandTotals['total_short_leaves']++;
                    } elseif ($isDayOff) {
                        $status = 'day_off';
                        $statusLabel = '🏖️ Day Off';
                        $badgeClass = 'badge-holiday';
                        if (!isset($empSummary['day_offs'])) $empSummary['day_offs'] = 0;
                        $empSummary['day_offs']++;
                        if (!isset($grandTotals['total_day_offs'])) $grandTotals['total_day_offs'] = 0;
                        $grandTotals['total_day_offs']++;
                    } elseif ($isOpenFlexible) {
                        // Open / Flexible Shift (No fixed threshold)
                        if ($dutyHours > 0) {
                            $status = 'full_day';
                            $statusLabel = $isOffDayWorked ? '🟢 Shift Logged (Off Worked ⭐)' : '🟢 Shift Logged';
                            $badgeClass = 'badge-present';
                            $empSummary['full_days']++;
                            $grandTotals['total_present_full']++;
                        } elseif ($hasCheckIn && !$hasCheckOut && !$d['is_today']) {
                            $status = 'missing_out';
                            $statusLabel = '⚠️ Missing Out';
                            $badgeClass = 'badge-missing-out';
                            $empSummary['incomplete']++;
                            $grandTotals['total_absences']++;
                        } elseif ($isEmpWeeklyOff) {
                            $status = 'weekend';
                            $statusLabel = 'Weekly Off';
                            $badgeClass = 'badge-weekend';
                        } elseif ($d['is_today']) {
                            $status = 'today_pending';
                            $statusLabel = '⏳ Shift Pending';
                            $badgeClass = 'badge-today-pending';
                        } else {
                            $status = 'absent';
                            $statusLabel = '⚪ Off Duty';
                            $badgeClass = 'badge-absent';
                        }
                    } else {
                        // Fixed Shift Evaluation
                        if ($dutyHours >= $fullThreshold) {
                            $status = 'full_day';
                            $statusLabel = '🟢 Full Day';
                            $badgeClass = 'badge-present';
                            $empSummary['full_days']++;
                            $grandTotals['total_present_full']++;
                        } elseif ($dutyHours >= $shortThreshold) {
                            if ($d['is_today'] && !$hasCheckOut) {
                                $status = 'working';
                                $statusLabel = '🟢 Working (' . formatDutyTime($dutySeconds) . ')';
                                $badgeClass = 'badge-present';
                                $empSummary['full_days']++;
                                $grandTotals['total_present_full']++;
                            } else {
                                $status = 'short_leave';
                                $statusLabel = '🟡 Short Leave';
                                $badgeClass = 'badge-short-leave';
                                $empSummary['short_leaves']++;
                                $grandTotals['total_short_leaves']++;
                            }
                        } elseif ($dutyHours >= $halfThreshold) {
                            if ($d['is_today'] && !$hasCheckOut) {
                                $status = 'working';
                                $statusLabel = '🟢 Working (' . formatDutyTime($dutySeconds) . ')';
                                $badgeClass = 'badge-present';
                                $empSummary['full_days']++;
                                $grandTotals['total_present_full']++;
                            } else {
                                $status = 'half_leave';
                                $statusLabel = '🟠 Half Day';
                                $badgeClass = 'badge-half-leave';
                                $empSummary['half_leaves']++;
                                $grandTotals['total_half_leaves']++;
                            }
                        } elseif ($dutyHours > 0) {
                            if ($d['is_today'] && !$hasCheckOut) {
                                $status = 'working';
                                $statusLabel = '🟢 Working (' . formatDutyTime($dutySeconds) . ')';
                                $badgeClass = 'badge-present';
                                $empSummary['full_days']++;
                                $grandTotals['total_present_full']++;
                            } else {
                                $status = 'incomplete';
                                $statusLabel = '🔴 Incomplete';
                                $badgeClass = 'badge-incomplete';
                                $empSummary['incomplete']++;
                                $grandTotals['total_absences']++;
                            }
                        } elseif ($hasCheckIn && !$hasCheckOut && !$d['is_today']) {
                            $status = 'missing_out';
                            $statusLabel = '⚠️ Missing Out';
                            $badgeClass = 'badge-missing-out';
                            $empSummary['incomplete']++;
                            $grandTotals['total_absences']++;
                        } elseif ($isEmpWeeklyOff) {
                            $status = 'weekend';
                            $statusLabel = 'Weekly Off';
                            $badgeClass = 'badge-weekend';
                        } elseif ($d['is_today']) {
                            $status = 'today_pending';
                            $statusLabel = '⏳ Shift Pending';
                            $badgeClass = 'badge-today-pending';
                        } else {
                            $status = 'absent';
                            $statusLabel = '🔴 Absent';
                            $badgeClass = 'badge-absent';
                            $empSummary['absences']++;
                            $grandTotals['total_absences']++;
                        }
                    }

                    if ($needDetails) {
                        $empRecords[] = [
                            'date' => $dt,
                            'day' => $d['day'],
                            'day_num' => $d['day_num'],
                            'is_weekend' => $isEmpWeeklyOff,
                            'scheduled_weekly_off' => $scheduledWeeklyOff,
                            'is_future' => $d['is_future'],
                            'is_today' => $d['is_today'],
                            'check_in' => $sheet['check_in_time'] ?? null,
                            'check_out' => $sheet['check_out_time'] ?? null,
                            'biometric_in' => $sheet['biometric_in_time'] ?? null,
                            'biometric_out' => $sheet['biometric_out_time'] ?? null,
                            'biometric_duty' => $sheet['biometric_duty_hours'] ?? null,
                            'whatsapp_in' => $sheet['whatsapp_in_time'] ?? null,
                            'whatsapp_out' => $sheet['whatsapp_out_time'] ?? null,
                            'whatsapp_duty' => $sheet['whatsapp_duty_hours'] ?? null,
                            'duty_seconds' => $dutySeconds,
                            'duty_hours' => $dutyHours,
                            'duty_formatted' => $dutySeconds > 0 ? formatDutyTime($dutySeconds) : '-',
                            'status' => $status,
                            'status_label' => $statusLabel,
                            'badge_class' => $badgeClass,
                            'is_locked' => $sheet ? (int)$sheet['is_locked'] : 0,
                            'leave_type' => $leaveType,
                            'leave_reason' => $leaveReason,
                            'leave_session' => $leaveSession,
                            'leave_reference_date' => $leaveRefDate,
                            'day_type' => $explicitDayType,
                            'holiday_reason' => $holidayReason,
                            'is_off_day_worked' => $isOffDayWorked,
                            'is_swapped_off' => $isSwappedOff,
                            'is_alt_off' => $isAltOff,
                            'swapped_note' => $swappedNote,
                            'swapped_with_date' => $leaveRefDate ?: ($autoSwappedMap[$dt]['swapped_with_date'] ?? ($pairedWorkedOffMap[$dt]['swapped_with_date'] ?? null)),
                            'is_late' => $isLateDay,
                            'late_minutes' => $lateMinutesDay,
                            'late_excused' => $lateExcusedDay,
                            'late_excused_by' => $lateExcusedByDay,
                            'late_excused_reason' => $lateExcusedReasonDay,
                            'effective_shift_timing' => $effShiftDay,
                            'work_summary' => $sheet['work_summary'] ?? '',
                            'remarks' => $sheet['remarks'] ?? '',
                            'mistakes' => $mistakesByEmpAndDate[$empId][$dt] ?? [],
                            'mistakes_count' => count($mistakesByEmpAndDate[$empId][$dt] ?? [])
                        ];
                    }
                }

                // Summary calculations
                $activeWeeks = array_filter($empSummary['weekly_hours']);
                $empSummary['avg_weekly_hours'] = count($activeWeeks) > 0 
                    ? round(array_sum($activeWeeks) / count($activeWeeks), 1) 
                    : 0;
                $empSummary['duty_formatted'] = formatDutyTime($empSummary['total_duty_seconds']);
                $empSummary['hour_balance'] = round($empSummary['total_duty_hours'] - $empSummary['expected_duty_hours'], 1);
                $empSummary['comp_off_balance'] = $empSummary['off_days_worked'] - $empSummary['alt_days_taken'];

                $grandTotals['total_duty_seconds'] += $empSummary['total_duty_seconds'];
                $grandTotals['total_duty_hours'] += $empSummary['total_duty_hours'];
                $grandTotals['total_expected_hours'] += $empSummary['expected_duty_hours'];

                $empItem = [
                    'employee' => $emp,
                    'summary' => $empSummary
                ];
                if ($needDetails) {
                    $empItem['daily_records'] = $empRecords;
                }

                $reportData[] = $empItem;
            }

            $grandTotals['total_duty_formatted'] = formatDutyTime($grandTotals['total_duty_seconds']);

            echo json_encode([
                'success' => true,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'standard_hours' => $rawStandardParam,
                'grand_totals' => $grandTotals,
                'period_dates' => $periodDates,
                'report_data' => $reportData
            ]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Attendance calculation error: ' . $e->getMessage()
            ]);
        }
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
