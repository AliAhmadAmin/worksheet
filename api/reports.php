<?php
/**
 * Reports & Matrix Analytics API
 * Replicates and enhances the exact Google Sheet cross-tabulation reports
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!headers_sent()) {
    header('Content-Type: application/json');
}
require_once __DIR__ . '/../config/database.php';

$pdo = getDbConnection();
$action = $_GET['action'] ?? 'matrix';

$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

$currentUserId = $_SESSION['user_id'] ?? 0;
$stmtUserCheck = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
$stmtUserCheck->execute([$currentUserId]);
$currentUserObj = $stmtUserCheck->fetch() ?: [];
$currentUserRole = $currentUserObj['role'] ?? ($_SESSION['role'] ?? 'employee');
$isSuperAdmin = ($currentUserRole === 'super_admin' || $currentUserRole === 'admin');
$isHod = ($currentUserRole === 'hod');
$userDeptId = (int)($currentUserObj['department_id'] ?? 0);

$managedDeptIds = $userDeptId > 0 ? [$userDeptId] : [];
if ($isHod) {
    $managedDeptIds = getHodManagedDepartmentIds($pdo, $currentUserId, $userDeptId);
}

// Helper to normalize content types for matching columns
function normalizeMatrixContentType($cType) {
    $t = strtolower(trim($cType ?? ''));
    if ($t === 'reel' || $t === 'reels' || str_contains($t, 'reel')) return 'Reels';
    if ($t === 'yt videos' || $t === 'yt video' || $t === 'youtube' || str_contains($t, 'yt') || str_contains($t, 'youtube')) return 'YT Videos';
    if ($t === 'post card' || $t === 'post cards' || $t === 'postcard' || str_contains($t, 'card') || str_contains($t, 'post')) return 'Post Cards';
    if ($t === 'fb videos' || $t === 'fb video' || $t === 'facebook' || str_contains($t, 'fb') || str_contains($t, 'facebook')) return 'FB Videos';
    if ($t === 'podcast' || $t === 'podcasts' || str_contains($t, 'podcast')) return 'Podcast';
    return 'Others';
}

switch ($action) {
    case 'matrix':
        // Determine target department & optional employee filter
        $reqDept = $_GET['department_id'] ?? 'all';
        $reqEmp = $_GET['employee_id'] ?? 'all';
        $filterDeptId = null;
        $filterEmpId = null;

        if ($reqDept !== 'all' && (int)$reqDept > 0) {
            $reqDeptId = (int)$reqDept;
            if ($isSuperAdmin || in_array($reqDeptId, $managedDeptIds)) {
                $filterDeptId = $reqDeptId;
            }
        }

        if ($reqEmp !== 'all' && (int)$reqEmp > 0) {
            $candEmpId = (int)$reqEmp;
            $stmtChkE = $pdo->prepare("SELECT id, name, designation, emp_code, department_id FROM employees WHERE id = ?");
            $stmtChkE->execute([$candEmpId]);
            $candEmp = $stmtChkE->fetch(PDO::FETCH_ASSOC);
            if ($candEmp && ($isSuperAdmin || in_array((int)$candEmp['department_id'], $managedDeptIds, true) || $candEmpId === (int)$currentUserId)) {
                $filterEmpId = $candEmpId;
                if (!$filterDeptId && !empty($candEmp['department_id'])) {
                    $targetDeptId = (int)$candEmp['department_id'];
                }
            }
        }

        if ($filterDeptId) {
            $targetDeptId = $filterDeptId;
        } elseif (empty($targetDeptId)) {
            $targetDeptId = (!empty($managedDeptIds)) ? $managedDeptIds[0] : (isset($_GET['department_id']) && (int)$_GET['department_id'] > 0 ? (int)$_GET['department_id'] : $userDeptId);
        }
        if ($targetDeptId <= 0) $targetDeptId = 2;

        // 1. Fetch configured Tracking Departments (Rows) & Content Types (Columns) for this department
        $trackingDepts = [];
        try {
            $stmtTD = $pdo->prepare("
                SELECT option_name 
                FROM department_tracking_options 
                WHERE department_id = ? AND option_type = 'tracking_dept' AND is_active = 1 
                ORDER BY sort_order ASC, id ASC
            ");
            $stmtTD->execute([$targetDeptId]);
            $trackingDepts = $stmtTD->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {}

        if (empty($trackingDepts)) {
            $trackingDepts = ['Digital', 'News Room', 'Programming', 'Documentary', 'Others'];
        }

        $contentTypes = [];
        try {
            $stmtCT = $pdo->prepare("
                SELECT option_name 
                FROM department_tracking_options 
                WHERE department_id = ? AND option_type = 'content_type' AND is_active = 1 
                ORDER BY sort_order ASC, id ASC
            ");
            $stmtCT->execute([$targetDeptId]);
            $contentTypes = $stmtCT->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {}

        if (empty($contentTypes)) {
            $contentTypes = ['Reels', 'YT Videos', 'Post Cards', 'FB Videos', 'Podcast'];
        }

        // 2. Query all entries in the date range
        $sql = "
            SELECT 
                se.department,
                se.content_type,
                SUM(COALESCE(se.count_val, 1)) as total_count
            FROM sheet_entries se
            JOIN daily_sheets ds ON se.sheet_id = ds.id
            JOIN employees e ON ds.employee_id = e.id
            WHERE ds.sheet_date BETWEEN ? AND ?
        ";
        $sqlParams = [$startDate, $endDate];
        if ($filterEmpId) {
            $sql .= " AND e.id = ?";
            $sqlParams[] = $filterEmpId;
        } elseif ($filterDeptId) {
            $sql .= " AND e.department_id = ?";
            $sqlParams[] = $filterDeptId;
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $inD = implode(',', array_fill(0, count($managedDeptIds), '?'));
            $sql .= " AND e.department_id IN ($inD)";
            foreach ($managedDeptIds as $md) {
                $sqlParams[] = $md;
            }
        }
        $sql .= " GROUP BY se.department, se.content_type";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($sqlParams);
        $rawRows = $stmt->fetchAll();

        // Dynamically include any existing raw tracking departments or content types from entries
        foreach ($rawRows as $r) {
            $rDept = trim($r['department'] ?? '');
            if ($rDept !== '' && stripos($rDept, 'Select Depart') === false) {
                $foundDept = false;
                foreach ($trackingDepts as $td) {
                    if (strcasecmp($td, $rDept) === 0) { $foundDept = true; break; }
                }
                if (!$foundDept) { $trackingDepts[] = $rDept; }
            }

            $rType = trim($r['content_type'] ?? '');
            if ($rType !== '' && stripos($rType, 'Select Content') === false) {
                $foundType = false;
                foreach ($contentTypes as $ct) {
                    if (strcasecmp($ct, $rType) === 0) { $foundType = true; break; }
                }
                if (!$foundType) { $contentTypes[] = $rType; }
            }
        }

        // 3. Build Department Matrix
        $deptMatrix = [];
        $colTotals = array_fill_keys($contentTypes, 0);
        $grandTotal = 0;

        foreach ($trackingDepts as $dept) {
            $deptMatrix[$dept] = [
                'department' => $dept,
                'counts' => array_fill_keys($contentTypes, 0),
                'row_total' => 0
            ];
        }

        foreach ($rawRows as $r) {
            $rawCol = trim($r['content_type'] ?? '');
            if ($rawCol === '' || stripos($rawCol, 'Select Content') !== false) {
                continue; // Do not count entries with no content type
            }

            $matchedCol = null;
            foreach ($contentTypes as $c) {
                if (strcasecmp($c, $rawCol) === 0) {
                    $matchedCol = $c;
                    break;
                }
            }
            if (!$matchedCol) {
                continue; // Skip unrecognized content types
            }

            $rawDept = trim($r['department'] ?? '');
            if ($rawDept === '' || stripos($rawDept, 'Select Depart') !== false) {
                $rawDept = 'Others';
            }
            $matchedDept = 'Others';
            foreach ($trackingDepts as $d) {
                if (strcasecmp($d, $rawDept) === 0) {
                    $matchedDept = $d;
                    break;
                }
            }

            $count = (int)$r['total_count'];
            if ($count <= 0) continue;

            if (!isset($deptMatrix[$matchedDept])) {
                $deptMatrix[$matchedDept] = [
                    'department' => $matchedDept,
                    'counts' => array_fill_keys($contentTypes, 0),
                    'row_total' => 0
                ];
            }

            if (!isset($deptMatrix[$matchedDept]['counts'][$matchedCol])) {
                $deptMatrix[$matchedDept]['counts'][$matchedCol] = 0;
            }
            $deptMatrix[$matchedDept]['counts'][$matchedCol] += $count;
            $deptMatrix[$matchedDept]['row_total'] += $count;

            if (!isset($colTotals[$matchedCol])) {
                $colTotals[$matchedCol] = 0;
            }
            $colTotals[$matchedCol] += $count;
            $grandTotal += $count;
        }

        // 4. Build Team & Employee Breakdown
        if ($filterEmpId) {
            $empWhere = "WHERE e.is_active = 1 AND e.id = " . intval($filterEmpId);
        } elseif ($filterDeptId) {
            $empWhere = "WHERE e.is_active = 1 AND e.department_id = " . intval($filterDeptId);
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $inDStr = implode(',', array_map('intval', $managedDeptIds));
            $empWhere = "WHERE e.is_active = 1 AND e.department_id IN ({$inDStr})";
        } else {
            $empWhere = "WHERE e.is_active = 1";
        }

        $empSql = "
            SELECT 
                t.name as team_name,
                e.id as employee_id,
                e.name as employee_name,
                se.content_type,
                SUM(COALESCE(se.count_val, 1)) as total_count
            FROM employees e
            LEFT JOIN teams t ON e.team_id = t.id
            LEFT JOIN daily_sheets ds ON ds.employee_id = e.id AND ds.sheet_date BETWEEN ? AND ?
            LEFT JOIN sheet_entries se ON se.sheet_id = ds.id
            {$empWhere}
            GROUP BY t.name, e.id, e.name, se.content_type
            ORDER BY t.id ASC, e.name ASC
        ";
        $empStmt = $pdo->prepare($empSql);
        $empStmt->execute([$startDate, $endDate]);
        $empRaw = $empStmt->fetchAll();

        $empMap = [];

        // Pre-initialize active employees for this scope
        $allEmps = $pdo->query("
            SELECT e.id, e.name, e.designation, COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                   d.name as department_name, t.name as team_name
            FROM employees e
            LEFT JOIN hr_employee_profiles p ON p.employee_id = e.id
            LEFT JOIN departments d ON e.department_id = d.id
            LEFT JOIN teams t ON e.team_id = t.id
            {$empWhere}
            ORDER BY COALESCE(d.name, 'ZZZ') ASC, e.name ASC
        ")->fetchAll();
        foreach ($allEmps as $emp) {
            $empMap[$emp['id']] = [
                'employee_id' => (int)$emp['id'],
                'emp_code' => $emp['emp_code'] ?? '',
                'designation' => $emp['designation'] ?? '',
                'department_name' => $emp['department_name'] ?? 'General',
                'team_name' => $emp['team_name'] ?? 'General',
                'employee_name' => $emp['name'],
                'counts' => array_fill_keys($contentTypes, 0),
                'total' => 0,
                'tasks_total' => 0,
                'tasks_completed' => 0,
                'tasks_in_progress' => 0,
                'tasks_pending' => 0
            ];
        }

        // Query Tasks performance & detailed task entries in date range
        $tasksSummary = ['total' => 0, 'completed' => 0, 'in_progress' => 0, 'pending' => 0];
        $detailedTasks = [];
        try {
            $taskLimit = $filterEmpId ? 1000 : 400;
            $stmtTasks = $pdo->prepare("
                SELECT tk.id, tk.assigned_to, tk.title, tk.description, tk.link, tk.content_type, tk.department,
                       tk.priority, tk.status, tk.due_date, tk.completed_at, tk.created_at,
                       e.name as employee_name, COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                       d.name as employee_department, tm.name as team_name,
                       ab.name as assigned_by_name
                FROM tasks tk
                JOIN employees e ON tk.assigned_to = e.id
                LEFT JOIN hr_employee_profiles p ON p.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN teams tm ON e.team_id = tm.id
                LEFT JOIN employees ab ON tk.assigned_by = ab.id
                {$empWhere}
                  AND (
                      DATE(tk.created_at) BETWEEN ? AND ?
                      OR (tk.completed_at IS NOT NULL AND DATE(tk.completed_at) BETWEEN ? AND ?)
                  )
                ORDER BY COALESCE(tk.completed_at, tk.created_at) DESC, tk.id DESC
                LIMIT {$taskLimit}
            ");
            $stmtTasks->execute([$startDate, $endDate, $startDate, $endDate]);
            $detailedTasks = $stmtTasks->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($detailedTasks as $tk) {
                $eId = (int)$tk['assigned_to'];
                $st = strtolower($tk['status'] ?? 'pending');
                $tasksSummary['total']++;
                if ($st === 'completed') $tasksSummary['completed']++;
                elseif ($st === 'in_progress') $tasksSummary['in_progress']++;
                else $tasksSummary['pending']++;

                if (isset($empMap[$eId])) {
                    $empMap[$eId]['tasks_total']++;
                    if ($st === 'completed') $empMap[$eId]['tasks_completed']++;
                    elseif ($st === 'in_progress') $empMap[$eId]['tasks_in_progress']++;
                    else $empMap[$eId]['tasks_pending']++;
                }
            }
        } catch (Exception $e) {}

        // Query Detailed WorkSheet Entries in date range (exclude empty draft rows & include custom_data fallback)
        $detailedSheetEntries = [];
        try {
            $sheetLimit = $filterEmpId ? 1000 : 400;
            $stmtEntries = $pdo->prepare("
                SELECT se.id, ds.sheet_date, se.time_slot, se.content_type, se.department, se.title, se.link,
                       se.custom_data, COALESCE(se.count_val, 1) as count_val, se.created_at,
                       e.id as employee_id, e.name as employee_name,
                       COALESCE(NULLIF(p.emp_code, ''), NULLIF(e.emp_code, '')) as emp_code,
                       d.name as employee_department, tm.name as team_name
                FROM sheet_entries se
                JOIN daily_sheets ds ON se.sheet_id = ds.id
                JOIN employees e ON ds.employee_id = e.id
                LEFT JOIN hr_employee_profiles p ON p.employee_id = e.id
                LEFT JOIN departments d ON e.department_id = d.id
                LEFT JOIN teams tm ON e.team_id = tm.id
                {$empWhere}
                  AND ds.sheet_date BETWEEN ? AND ?
                  AND (
                      TRIM(COALESCE(se.title, '')) != ''
                      OR TRIM(COALESCE(se.link, '')) != ''
                      OR (se.custom_data IS NOT NULL AND TRIM(se.custom_data) NOT IN ('', '{}', '[]', 'null'))
                  )
                ORDER BY ds.sheet_date DESC, se.id DESC
                LIMIT {$sheetLimit}
            ");
            $stmtEntries->execute([$startDate, $endDate]);
            $rawSheetEntries = $stmtEntries->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rawSheetEntries as $seRow) {
                $titleVal = trim((string)($seRow['title'] ?? ''));
                $linkVal = trim((string)($seRow['link'] ?? ''));
                if ($titleVal === '' && !empty($seRow['custom_data'])) {
                    $cd = json_decode($seRow['custom_data'], true);
                    if (is_array($cd)) {
                        $parts = [];
                        foreach ($cd as $ck => $cv) {
                            $cvStr = is_scalar($cv) ? trim((string)$cv) : '';
                            if ($cvStr !== '') {
                                $parts[] = ucwords(str_replace('_', ' ', (string)$ck)) . ': ' . $cvStr;
                            }
                        }
                        $titleVal = implode(' • ', $parts);
                    }
                }
                if ($titleVal === '' && $linkVal === '') {
                    continue; // Skip blank rows with empty custom_data objects
                }
                $seRow['title'] = $titleVal;
                unset($seRow['custom_data']);
                $detailedSheetEntries[] = $seRow;
            }
        } catch (Exception $e) {}

        foreach ($empRaw as $r) {
            $empId = $r['employee_id'];
            $cType = trim($r['content_type'] ?? '');
            $count = (int)$r['total_count'];

            if ($cType === '' || stripos($cType, 'Select Content') !== false || $count <= 0) continue;

            $matchedCol = null;
            foreach ($contentTypes as $c) {
                if (strcasecmp($c, $cType) === 0) {
                    $matchedCol = $c;
                    break;
                }
            }
            if (!$matchedCol) continue;

            if (!isset($empMap[$empId]['counts'][$matchedCol])) {
                $empMap[$empId]['counts'][$matchedCol] = 0;
            }
            $empMap[$empId]['counts'][$matchedCol] += $count;
            $empMap[$empId]['total'] += $count;
        }

        // Summary Duty Hours
        $dutySql = "
            SELECT 
                COUNT(DISTINCT ds.employee_id) as active_employees,
                SUM(ds.total_duty_seconds) as total_seconds,
                COUNT(ds.id) as total_sheets
            FROM daily_sheets ds
            JOIN employees e ON ds.employee_id = e.id
            WHERE ds.sheet_date BETWEEN ? AND ?
        ";
        $dutyParams = [$startDate, $endDate];
        if ($filterEmpId) {
            $dutySql .= " AND e.id = ?";
            $dutyParams[] = $filterEmpId;
        } elseif ($filterDeptId) {
            $dutySql .= " AND e.department_id = ?";
            $dutyParams[] = $filterDeptId;
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $inD = implode(',', array_fill(0, count($managedDeptIds), '?'));
            $dutySql .= " AND e.department_id IN ($inD)";
            foreach ($managedDeptIds as $md) {
                $dutyParams[] = $md;
            }
        }
        $dutyStmt = $pdo->prepare($dutySql);
        $dutyStmt->execute($dutyParams);
        $dutySummary = $dutyStmt->fetch();

        // Total all-time content count in entire database
        if ($filterDeptId) {
            $allTimeStmt = $pdo->prepare("
                SELECT COALESCE(SUM(se.count_val), COUNT(*)) 
                FROM sheet_entries se
                JOIN daily_sheets ds ON se.sheet_id = ds.id
                JOIN employees e ON ds.employee_id = e.id
                WHERE e.department_id = ?
            ");
            $allTimeStmt->execute([$filterDeptId]);
            $allTimeContent = (int)$allTimeStmt->fetchColumn();
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $inD = implode(',', array_fill(0, count($managedDeptIds), '?'));
            $allTimeStmt = $pdo->prepare("
                SELECT COALESCE(SUM(se.count_val), COUNT(*)) 
                FROM sheet_entries se
                JOIN daily_sheets ds ON se.sheet_id = ds.id
                JOIN employees e ON ds.employee_id = e.id
                WHERE e.department_id IN ($inD)
            ");
            $allTimeStmt->execute($managedDeptIds);
            $allTimeContent = (int)$allTimeStmt->fetchColumn();
        } else {
            $allTimeContent = (int)$pdo->query("SELECT COALESCE(SUM(count_val), COUNT(*)) FROM sheet_entries")->fetchColumn();
        }

        echo json_encode([
            'success' => true,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'target_department_id' => $targetDeptId,
            'filter_department_id' => $filterDeptId,
            'filter_employee_id' => $filterEmpId,
            'selected_employee' => ($filterEmpId && isset($empMap[$filterEmpId])) ? $empMap[$filterEmpId] : null,
            'content_types' => $contentTypes,
            'department_matrix' => array_values($deptMatrix),
            'column_totals' => $colTotals,
            'grand_total' => $grandTotal,
            'all_time_content' => $allTimeContent,
            'tasks_summary' => $tasksSummary,
            'employee_breakdown' => array_values($empMap),
            'detailed_tasks' => $detailedTasks,
            'detailed_sheet_entries' => $detailedSheetEntries,
            'duty_summary' => [
                'active_employees' => (int)($dutySummary['active_employees'] ?? 0),
                'total_sheets' => (int)($dutySummary['total_sheets'] ?? 0),
                'total_hours' => round(($dutySummary['total_seconds'] ?? 0) / 3600, 1)
            ]
        ]);
        break;

    case 'export_csv':
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=worksheet_report_' . $startDate . '_to_' . $endDate . '.csv');
        $output = fopen('php://output', 'w');

        $reqDept = $_GET['department_id'] ?? 'all';
        $reqEmp = $_GET['employee_id'] ?? 'all';
        $filterDeptId = null;
        $filterEmpId = null;
        if ($reqDept !== 'all' && (int)$reqDept > 0) {
            $reqDeptId = (int)$reqDept;
            if ($isSuperAdmin || in_array($reqDeptId, $managedDeptIds)) {
                $filterDeptId = $reqDeptId;
            }
        }
        if ($reqEmp !== 'all' && (int)$reqEmp > 0) {
            $candEmpId = (int)$reqEmp;
            $stmtChkE = $pdo->prepare("SELECT id, department_id FROM employees WHERE id = ?");
            $stmtChkE->execute([$candEmpId]);
            $candEmp = $stmtChkE->fetch(PDO::FETCH_ASSOC);
            if ($candEmp && ($isSuperAdmin || in_array((int)$candEmp['department_id'], $managedDeptIds, true) || $candEmpId === (int)$currentUserId)) {
                $filterEmpId = $candEmpId;
            }
        }

        if ($filterDeptId) {
            $targetDeptId = $filterDeptId;
        } else {
            $targetDeptId = (!empty($managedDeptIds)) ? $managedDeptIds[0] : (isset($_GET['department_id']) && (int)$_GET['department_id'] > 0 ? (int)$_GET['department_id'] : $userDeptId);
        }
        if ($targetDeptId <= 0) $targetDeptId = 2;

        $trackingDepts = [];
        try {
            $stmtTD = $pdo->prepare("SELECT option_name FROM department_tracking_options WHERE department_id = ? AND option_type = 'tracking_dept' AND is_active = 1 ORDER BY sort_order ASC, id ASC");
            $stmtTD->execute([$targetDeptId]);
            $trackingDepts = $stmtTD->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {}
        if (empty($trackingDepts)) $trackingDepts = ['Digital', 'News Room', 'Programming', 'Documentary', 'Others'];

        $contentTypes = [];
        try {
            $stmtCT = $pdo->prepare("SELECT option_name FROM department_tracking_options WHERE department_id = ? AND option_type = 'content_type' AND is_active = 1 ORDER BY sort_order ASC, id ASC");
            $stmtCT->execute([$targetDeptId]);
            $contentTypes = $stmtCT->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {}
        if (empty($contentTypes)) $contentTypes = ['Reels', 'YT Videos', 'Post Cards', 'FB Videos', 'Podcast'];

        $deptSql = "
            SELECT 
                se.department,
                se.content_type,
                SUM(COALESCE(se.count_val, 1)) as total_count
            FROM sheet_entries se
            JOIN daily_sheets ds ON se.sheet_id = ds.id
            JOIN employees e ON ds.employee_id = e.id
            WHERE ds.sheet_date BETWEEN ? AND ?
        ";
        $deptSqlParams = [$startDate, $endDate];
        if ($filterEmpId) {
            $deptSql .= " AND e.id = ?";
            $deptSqlParams[] = $filterEmpId;
        } elseif ($filterDeptId) {
            $deptSql .= " AND e.department_id = ?";
            $deptSqlParams[] = $filterDeptId;
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $inD = implode(',', array_fill(0, count($managedDeptIds), '?'));
            $deptSql .= " AND e.department_id IN ($inD)";
            foreach ($managedDeptIds as $md) {
                $deptSqlParams[] = $md;
            }
        }
        $deptSql .= " GROUP BY se.department, se.content_type";
        $stmt = $pdo->prepare($deptSql);
        $stmt->execute($deptSqlParams);
        $rawRows = $stmt->fetchAll();

        foreach ($rawRows as $r) {
            $rDept = trim($r['department'] ?? '');
            if ($rDept !== '') {
                $foundDept = false;
                foreach ($trackingDepts as $td) {
                    if (strcasecmp($td, $rDept) === 0) { $foundDept = true; break; }
                }
                if (!$foundDept) { $trackingDepts[] = $rDept; }
            }

            $rType = trim($r['content_type'] ?? '');
            if ($rType !== '') {
                $foundType = false;
                foreach ($contentTypes as $ct) {
                    if (strcasecmp($ct, $rType) === 0) { $foundType = true; break; }
                }
                if (!$foundType) { $contentTypes[] = $rType; }
            }
        }

        // CSV Header
        fputcsv($output, ['Report: Department Content Matrix', 'Start Date: ' . $startDate, 'End Date: ' . $endDate]);
        fputcsv($output, array_merge(['Tracking Department'], $contentTypes, ['Total']));

        $matrix = [];
        foreach ($trackingDepts as $dept) {
            $matrix[$dept] = array_fill_keys($contentTypes, 0);
        }

        $deptColTotals = array_fill_keys($contentTypes, 0);
        $deptGrandTotal = 0;

        foreach ($rawRows as $r) {
            $rawCol = trim($r['content_type'] ?? '');
            if ($rawCol === '' || stripos($rawCol, 'Select Content') !== false) {
                continue;
            }
            $matchedCol = null;
            foreach ($contentTypes as $c) {
                if (strcasecmp($c, $rawCol) === 0) {
                    $matchedCol = $c;
                    break;
                }
            }
            if (!$matchedCol) continue;

            $rawDept = trim($r['department'] ?? '');
            if ($rawDept === '' || stripos($rawDept, 'Select Depart') !== false) {
                $rawDept = 'Others';
            }
            $matchedDept = 'Others';
            foreach ($trackingDepts as $d) {
                if (strcasecmp($d, $rawDept) === 0) {
                    $matchedDept = $d;
                    break;
                }
            }

            $count = (int)$r['total_count'];
            if ($count <= 0) continue;

            if (!isset($matrix[$matchedDept][$matchedCol])) {
                $matrix[$matchedDept][$matchedCol] = 0;
            }
            $matrix[$matchedDept][$matchedCol] += $count;
            $deptColTotals[$matchedCol] += $count;
            $deptGrandTotal += $count;
        }

        foreach ($matrix as $dept => $vals) {
            $rowTot = array_sum($vals);
            fputcsv($output, array_merge([$dept], array_values($vals), [$rowTot]));
        }
        fputcsv($output, array_merge(['Total'], array_values($deptColTotals), [$deptGrandTotal]));

        fputcsv($output, []);
        fputcsv($output, ['Team & Employee Performance Breakdown']);
        fputcsv($output, array_merge(['Team', 'Employee Name'], $contentTypes, ['Sheet Total', 'Tasks Done', 'Total Tasks']));

        if ($filterEmpId) {
            $empExportWhere = "WHERE e.is_active = 1 AND e.id = " . intval($filterEmpId);
        } elseif ($filterDeptId) {
            $empExportWhere = "WHERE e.is_active = 1 AND e.department_id = " . intval($filterDeptId);
        } elseif (!$isSuperAdmin && !empty($managedDeptIds)) {
            $empExportWhere = "WHERE e.is_active = 1 AND e.department_id IN (" . implode(',', array_map('intval', $managedDeptIds)) . ")";
        } else {
            $empExportWhere = "WHERE e.is_active = 1";
        }

        // Query tasks count per employee for CSV
        $exportTasksMap = [];
        $totalExportTasksDone = 0;
        $totalExportTasksAll = 0;
        $csvTasksList = [];
        try {
            $tExpStmt = $pdo->prepare("
                SELECT tk.id, tk.assigned_to, tk.title, tk.content_type, tk.department, tk.priority, tk.status,
                       tk.due_date, tk.completed_at, tk.created_at, tk.link, e.name as employee_name
                FROM tasks tk
                JOIN employees e ON tk.assigned_to = e.id
                {$empExportWhere}
                  AND (DATE(tk.created_at) BETWEEN ? AND ? OR (tk.completed_at IS NOT NULL AND DATE(tk.completed_at) BETWEEN ? AND ?))
                ORDER BY COALESCE(tk.completed_at, tk.created_at) DESC
            ");
            $tExpStmt->execute([$startDate, $endDate, $startDate, $endDate]);
            $csvTasksList = $tExpStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($csvTasksList as $tk) {
                $eName = $tk['employee_name'];
                if (!isset($exportTasksMap[$eName])) {
                    $exportTasksMap[$eName] = ['done' => 0, 'total' => 0];
                }
                $exportTasksMap[$eName]['total']++;
                $totalExportTasksAll++;
                if (strtolower($tk['status'] ?? '') === 'completed') {
                    $exportTasksMap[$eName]['done']++;
                    $totalExportTasksDone++;
                }
            }
        } catch (Exception $e) {}

        $empSql = "
            SELECT 
                t.name as team_name,
                e.name as employee_name,
                se.content_type,
                SUM(COALESCE(se.count_val, 1)) as total_count
            FROM employees e
            LEFT JOIN teams t ON e.team_id = t.id
            LEFT JOIN daily_sheets ds ON ds.employee_id = e.id AND ds.sheet_date BETWEEN ? AND ?
            LEFT JOIN sheet_entries se ON se.sheet_id = ds.id
            {$empExportWhere}
            GROUP BY t.name, e.name, se.content_type
            ORDER BY t.id ASC, e.name ASC
        ";
        $empStmt = $pdo->prepare($empSql);
        $empStmt->execute([$startDate, $endDate]);
        $empRows = $empStmt->fetchAll();

        $emps = [];
        $empColTotals = array_fill_keys($contentTypes, 0);
        $empGrandTotal = 0;

        // Pre-populate all employees in scope so task-only employees also appear
        $allScopeEmps = $pdo->query("SELECT e.name as employee_name, COALESCE(t.name, 'General') as team_name FROM employees e LEFT JOIN teams t ON e.team_id = t.id {$empExportWhere} ORDER BY t.id ASC, e.name ASC")->fetchAll();
        foreach ($allScopeEmps as $seRow) {
            $k = $seRow['team_name'] . '|' . $seRow['employee_name'];
            $emps[$k] = [
                'team' => $seRow['team_name'],
                'name' => $seRow['employee_name'],
                'counts' => array_fill_keys($contentTypes, 0)
            ];
        }

        foreach ($empRows as $r) {
            $cType = trim($r['content_type'] ?? '');
            $count = (int)$r['total_count'];
            if ($cType === '' || stripos($cType, 'Select Content') !== false || $count <= 0) continue;

            $matchedCol = null;
            foreach ($contentTypes as $c) {
                if (strcasecmp($c, $cType) === 0) {
                    $matchedCol = $c;
                    break;
                }
            }
            if (!$matchedCol) continue;

            $key = ($r['team_name'] ?? 'General') . '|' . $r['employee_name'];
            if (!isset($emps[$key])) {
                $emps[$key] = [
                    'team' => $r['team_name'] ?? 'General',
                    'name' => $r['employee_name'],
                    'counts' => array_fill_keys($contentTypes, 0)
                ];
            }
            $emps[$key]['counts'][$matchedCol] += $count;
            $empColTotals[$matchedCol] += $count;
            $empGrandTotal += $count;
        }

        foreach ($emps as $e) {
            $tot = array_sum($e['counts']);
            $tDone = $exportTasksMap[$e['name']]['done'] ?? 0;
            $tAll = $exportTasksMap[$e['name']]['total'] ?? 0;
            fputcsv($output, array_merge([$e['team'], $e['name']], array_values($e['counts']), [$tot, $tDone, $tAll]));
        }
        fputcsv($output, array_merge(['Total', ''], array_values($empColTotals), [$empGrandTotal, $totalExportTasksDone, $totalExportTasksAll]));

        // Append Detailed Tasks
        if (!empty($csvTasksList)) {
            fputcsv($output, []);
            fputcsv($output, ['Detailed Tasks (' . count($csvTasksList) . ')']);
            fputcsv($output, ['Date', 'Employee', 'Task Title', 'Department', 'Content Type', 'Status', 'Completed At', 'Link']);
            foreach ($csvTasksList as $tk) {
                fputcsv($output, [
                    substr((string)($tk['created_at'] ?? ''), 0, 10),
                    $tk['employee_name'] ?? '',
                    $tk['title'] ?? '',
                    $tk['department'] ?? '',
                    $tk['content_type'] ?? '',
                    ucfirst(str_replace('_', ' ', $tk['status'] ?? 'pending')),
                    $tk['completed_at'] ?? '',
                    $tk['link'] ?? ''
                ]);
            }
        }

        // Append Detailed WorkSheet Entries
        try {
            $stmtCsvSheets = $pdo->prepare("
                SELECT ds.sheet_date, se.time_slot, e.name as employee_name, se.department, se.content_type, se.title, COALESCE(se.count_val, 1) as count_val, se.link
                FROM sheet_entries se
                JOIN daily_sheets ds ON se.sheet_id = ds.id
                JOIN employees e ON ds.employee_id = e.id
                {$empExportWhere} AND ds.sheet_date BETWEEN ? AND ?
                ORDER BY ds.sheet_date DESC, se.id DESC
            ");
            $stmtCsvSheets->execute([$startDate, $endDate]);
            $csvSheetList = $stmtCsvSheets->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!empty($csvSheetList)) {
                fputcsv($output, []);
                fputcsv($output, ['Detailed WorkSheet Entries (' . count($csvSheetList) . ')']);
                fputcsv($output, ['Date', 'Time Slot', 'Employee', 'Department', 'Content Type', 'Title / Work', 'Count', 'Link']);
                foreach ($csvSheetList as $sh) {
                    fputcsv($output, [
                        $sh['sheet_date'] ?? '',
                        $sh['time_slot'] ?? '',
                        $sh['employee_name'] ?? '',
                        $sh['department'] ?? '',
                        $sh['content_type'] ?? '',
                        $sh['title'] ?? '',
                        $sh['count_val'] ?? 1,
                        $sh['link'] ?? ''
                    ]);
                }
            }
        } catch (Exception $e) {}

        fclose($output);
        exit;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
