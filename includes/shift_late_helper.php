<?php
/**
 * Shared Shift Timing & Late Arrival Calculator
 * Single source of truth used by Web Attendance, ZKTeco Biometric Sync,
 * WhatsApp Attendance, Live Roster, Detailed Reports, and HR Overview.
 */

if (!function_exists('dpParseShiftStartTime')) {
    function dpParseShiftStartTime($shiftStr) {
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
}

if (!function_exists('dpResolveEffectiveShiftAndLate')) {
    function dpResolveEffectiveShiftAndLate(PDO $pdo, int $empId, string $date, string $checkInTimeStr, ?string $customShiftTiming = null): array {
        $stmt = $pdo->prepare("SELECT shift_policy, late_grace_minutes, shift_timing FROM employees WHERE id = ?");
        $stmt->execute([$empId]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $policy = $emp['shift_policy'] ?? 'fixed';
        $graceMinutes = isset($emp['late_grace_minutes']) ? max(0, (int)$emp['late_grace_minutes']) : 15;

        if ($policy === 'flexible') {
            return [
                'is_late' => 0,
                'late_minutes' => 0,
                'effective_shift_timing' => 'Flexible Hours',
                'shift_policy' => 'flexible'
            ];
        }

        // 1. Temporary date-range override > custom > monthly duty roster > employee default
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
        } catch (Throwable $e) {}

        if (empty($scheduledTiming) && !empty($customShiftTiming)) {
            $scheduledTiming = trim($customShiftTiming);
        }
        if (empty($scheduledTiming)) {
            $month = date('Y-m', strtotime($date));
            try {
                $stmtR = $pdo->prepare("SELECT shift_timing FROM duty_rosters WHERE employee_id = ? AND roster_month = ?");
                $stmtR->execute([$empId, $month]);
                $rosterTiming = $stmtR->fetchColumn();
                if (!empty($rosterTiming)) {
                    $scheduledTiming = trim($rosterTiming);
                }
            } catch (Throwable $e) {}
        }
        if (empty($scheduledTiming)) {
            $scheduledTiming = !empty($emp['shift_timing']) ? trim($emp['shift_timing']) : '10:00 AM TO 6:00 PM';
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
        $scheduledStart = dpParseShiftStartTime($scheduledTiming) ?: '10:00:00';
        $scheduledStartTs = strtotime($scheduledStart);

        $scheduledDiff = abs($checkInTs - $scheduledStartTs);
        if (!$hasExplicitOverride && ($policy === 'rotational' || $scheduledDiff > 12600)) {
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
            if ($bestShift && $bestDist < $scheduledDiff && $bestDist <= 7200) {
                $effectiveTiming = $bestShift['timing'];
                $scheduledStart = $bestShift['start'];
                $scheduledStartTs = strtotime($scheduledStart);
            }
        }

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
}

if (!function_exists('dpBackfillMissingLateCalculations')) {
    /**
     * Ultra-fast self-healing backfill for any daily_sheets that have check_in_time
     * but missing effective_shift_timing (e.g. historical biometric/WhatsApp punches).
     * When 0 rows are missing, executes one lightweight indexed check (< 1ms).
     */
    function dpBackfillMissingLateCalculations(PDO $pdo, ?string $startDate = null, ?string $endDate = null): int {
        try {
            $where = "check_in_time IS NOT NULL AND check_in_time != '' AND (effective_shift_timing IS NULL OR effective_shift_timing = '')";
            $params = [];
            if ($startDate && $endDate) {
                $where .= " AND sheet_date BETWEEN ? AND ?";
                $params[] = $startDate;
                $params[] = $endDate;
            } elseif ($startDate) {
                $where .= " AND sheet_date = ?";
                $params[] = $startDate;
            }

            $stmt = $pdo->prepare("SELECT id, employee_id, sheet_date, check_in_time FROM daily_sheets WHERE {$where} LIMIT 500");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) {
                return 0;
            }

            $upStmt = $pdo->prepare("UPDATE daily_sheets SET is_late = ?, late_minutes = ?, effective_shift_timing = ? WHERE id = ?");
            $fixed = 0;
            foreach ($rows as $row) {
                $info = dpResolveEffectiveShiftAndLate($pdo, (int)$row['employee_id'], $row['sheet_date'], $row['check_in_time']);
                $upStmt->execute([
                    (int)$info['is_late'],
                    (int)$info['late_minutes'],
                    $info['effective_shift_timing'],
                    (int)$row['id']
                ]);
                $fixed++;
            }
            return $fixed;
        } catch (Throwable $e) {
            return 0;
        }
    }
}
