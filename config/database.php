<?php
/**
 * Database Configuration and Auto-Bootstrapper for MySQL
 * Uses environment variables (.env) with secure fallbacks.
 */

// Load .env if present
if (file_exists(__DIR__ . '/../.env')) {
    $envLines = @file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($envKey, $envVal) = explode('=', $line, 2);
            $envKey = trim($envKey);
            $envVal = trim($envVal, " \t\n\r\0\x0B\"'");
            if (!array_key_exists($envKey, $_SERVER) && !array_key_exists($envKey, $_ENV)) {
                putenv("{$envKey}={$envVal}");
                $_ENV[$envKey] = $envVal;
                $_SERVER[$envKey] = $envVal;
            }
        }
    }
}

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'worksheet');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
date_default_timezone_set('Asia/Karachi');

// Production error hardening: never leak stack traces or SQL errors on live domains
$dpHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$dpIsLocal = (strpos($dpHost, 'localhost') === 0 || strpos($dpHost, '127.0.0.1') === 0 || PHP_SAPI === 'cli');
if (!$dpIsLocal) {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');
}

// Configure hardened persistent session lifetime (7 days) with reverse-proxy & HTTPS support
if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.gc_maxlifetime', 604800); // 7 days
    @ini_set('session.cookie_lifetime', 604800); // 7 days
    
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && $_SERVER['HTTP_FRONT_END_HTTPS'] !== 'off');

    session_set_cookie_params([
        'lifetime' => 604800,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function getDbConnection() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => true
    ];

    $isLocalDb = in_array(strtolower(DB_HOST), ['localhost', '127.0.0.1'], true);
    $passwordsToTry = $isLocalDb ? array_unique([DB_PASS, '', 'root']) : [DB_PASS];
    $lastException = null;

    // Fast path: Try connecting directly to existing database
    foreach ($passwordsToTry as $pass) {
        try {
            $pdo = new PDO($dsn, DB_USER, $pass, $options);
            if ($pdo) {
                try {
                    $pdo->exec("SET time_zone = '+05:00'");
                } catch (Throwable $tz) {}
                migratePermissionsSchema($pdo);
                return $pdo;
            }
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    // Fallback path: Database might not exist yet or needs bootstrap
    foreach ($passwordsToTry as $pass) {
        try {
            $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            if ($pdo) {
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `" . DB_NAME . "`");
                $check = $pdo->query("SHOW TABLES LIKE 'employees'")->fetch();
                if (!$check) {
                    initDatabaseSchema($pdo);
                    seedInitialData($pdo);
                } else {
                    migratePermissionsSchema($pdo);
                }
                return $pdo;
            }
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    http_response_code(500);
    header('Content-Type: application/json');
    $errHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $showDetail = (strpos($errHost, 'localhost') === 0 || strpos($errHost, '127.0.0.1') === 0 || PHP_SAPI === 'cli');
    echo json_encode([
        'error' => $showDetail
            ? ('MySQL Database connection failed: ' . ($lastException ? $lastException->getMessage() : 'Unknown error'))
            : 'Service temporarily unavailable. Please contact IT support.'
    ]);
    exit;
}

function migratePermissionsSchema($pdo) {
    static $migrated = false;
    if ($migrated) return;
    $migrated = true;

    // Skip heavy DDL migrations once completed for this exact database.php version & DB.
    // Re-runs automatically whenever config/database.php is updated (deploy/pull).
    $stampDir = rtrim(sys_get_temp_dir(), '/\\');
    $stampKey = md5(DB_HOST . '|' . DB_NAME . '|' . __FILE__ . '|' . (int)@filemtime(__FILE__) . '|' . (int)@filesize(__FILE__));
    $stampFile = $stampDir . DIRECTORY_SEPARATOR . 'dp_ws_schema_' . $stampKey . '.done';
    if (is_file($stampFile)) {
        return;
    }

    try {
        // Change role column to VARCHAR(50) if needed to support custom roles
        $pdo->exec("ALTER TABLE employees MODIFY COLUMN role VARCHAR(50) DEFAULT 'employee'");
        try { $pdo->exec("ALTER TABLE employees MODIFY COLUMN email VARCHAR(191) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees MODIFY COLUMN password_hash VARCHAR(255) NULL"); } catch (Exception $e) {}

        // Add granular permission flags and active status if not exists
        $columns = [
            'is_active' => "TINYINT DEFAULT 1",
            'can_login' => "TINYINT DEFAULT 1",
            'can_assign_tasks' => "TINYINT DEFAULT 0",
            'can_edit_tasks' => "TINYINT DEFAULT 0",
            'can_unlock_sheets' => "TINYINT DEFAULT 0",
            'can_inspect_sheets' => "TINYINT DEFAULT 0",
            'can_log_mistakes' => "TINYINT DEFAULT 0",
            'can_print_unverified_sheets' => "TINYINT DEFAULT 0",
            'can_view_reports' => "TINYINT DEFAULT 0",
            'can_view_attendance' => "TINYINT DEFAULT 0",
            'can_manage_employees' => "TINYINT DEFAULT 0",
            'can_manage_hr' => "TINYINT DEFAULT 0",
            'can_dispatch_programming' => "TINYINT(1) NOT NULL DEFAULT 0",
            'can_dispatch_newsroom' => "TINYINT(1) NOT NULL DEFAULT 0",
            'can_manage_documentaries' => "TINYINT(1) NOT NULL DEFAULT 0",
            'can_access_fresh_programs' => "TINYINT(1) NOT NULL DEFAULT 0"
        ];

        $newlyAddedMediaPerms = false;
        foreach ($columns as $col => $def) {
            $colCheck = $pdo->query("SHOW COLUMNS FROM employees LIKE '$col'")->fetch();
            if (!$colCheck) {
                $pdo->exec("ALTER TABLE employees ADD COLUMN $col $def");
                if ($col === 'can_dispatch_programming') {
                    $newlyAddedMediaPerms = true;
                }
            }
        }

        // One-time smart backfill when Media & Handover desk permissions are first introduced:
        // - Producers in Programming / Production (excluding News Room) get Dispatch Programming + File Documentaries
        // - Direct Programming staff get Dispatch Programming + File Documentaries
        // - Direct News Room staff get Dispatch Newsroom
        if ($newlyAddedMediaPerms) {
            try {
                $pdo->exec("
                    UPDATE employees e
                    LEFT JOIN departments d ON e.department_id = d.id
                    SET e.can_dispatch_programming = 1,
                        e.can_manage_documentaries = 1,
                        e.can_access_fresh_programs = 1
                    WHERE LOWER(COALESCE(d.name, '')) LIKE '%prog%'
                       OR (
                           LOWER(COALESCE(e.designation, '')) LIKE '%producer%'
                           AND LOWER(COALESCE(d.name, '')) NOT LIKE '%news%'
                           AND LOWER(COALESCE(e.designation, '')) NOT LIKE '%news%'
                       )
                ");
                $pdo->exec("
                    UPDATE employees e
                    LEFT JOIN departments d ON e.department_id = d.id
                    SET e.can_dispatch_newsroom = 1
                    WHERE LOWER(COALESCE(d.name, '')) LIKE '%news%'
                ");
            } catch (Exception $e) {}
        }

        try {
            $pdo->exec("UPDATE employees SET is_active = 1 WHERE is_active IS NULL");
            $pdo->exec("UPDATE employees SET can_login = 1 WHERE can_login IS NULL");
        } catch (Exception $e) {}

        // Add requires_worksheet flag with smart one-time backfill (Roster-Only & HOD/Admin/HR/IT default OFF)
        try {
            $reqWsCheck = $pdo->query("SHOW COLUMNS FROM employees LIKE 'requires_worksheet'")->fetch();
            if (!$reqWsCheck) {
                $pdo->exec("ALTER TABLE employees ADD COLUMN requires_worksheet TINYINT(1) NOT NULL DEFAULT 1");
                $pdo->exec("UPDATE employees SET requires_worksheet = 0 WHERE COALESCE(can_login, 1) = 0 OR LOWER(COALESCE(role, 'employee')) IN ('super_admin', 'admin', 'hr', 'it_admin', 'hod')");
            }
        } catch (Exception $e) {}

        // Check and add link column to tasks table if missing
        $taskLinkCheck = $pdo->query("SHOW COLUMNS FROM tasks LIKE 'link'")->fetch();
        if (!$taskLinkCheck) {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN link TEXT AFTER description");
        }

        // Add day_type & holiday tracking to daily_sheets for flexible rotational rest days
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN day_type VARCHAR(50) DEFAULT 'working' AFTER is_locked"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN holiday_reason VARCHAR(255) NULL AFTER day_type"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN holiday_marked_by INT NULL AFTER holiday_reason"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN monthly_off_days INT DEFAULT 4"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN shift_timing VARCHAR(100) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN weekly_off VARCHAR(50) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN shift_policy VARCHAR(50) DEFAULT 'fixed'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN late_grace_minutes INT DEFAULT 15"); } catch (Exception $e) {}

        // Shift late tracking and excusal schema for daily_sheets
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN is_late TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN late_minutes INT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN late_excused TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN late_excused_by INT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN late_excused_reason VARCHAR(255) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN effective_shift_timing VARCHAR(100) NULL"); } catch (Exception $e) {}

        // One-time auto-backfill of late status for existing sheets that have check_in_time but missing effective_shift_timing
        try {
            $uncalculatedSheets = $pdo->query("
                SELECT ds.id, ds.employee_id, ds.sheet_date, ds.check_in_time, ds.is_late, ds.late_excused,
                       e.shift_timing, e.shift_policy, e.late_grace_minutes
                FROM daily_sheets ds
                JOIN employees e ON ds.employee_id = e.id
                WHERE ds.check_in_time IS NOT NULL 
                  AND ds.check_in_time != ''
                  AND (ds.effective_shift_timing IS NULL OR ds.effective_shift_timing = '')
                LIMIT 500
            ")->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($uncalculatedSheets)) {
                $upStmt = $pdo->prepare("UPDATE daily_sheets SET is_late = ?, late_minutes = ?, effective_shift_timing = ? WHERE id = ?");
                foreach ($uncalculatedSheets as $ush) {
                    $cIn = trim($ush['check_in_time']);
                    $cInTs = strtotime($cIn);
                    if (!$cInTs) continue;

                    $empPolicy = $ush['shift_policy'] ?? 'fixed';
                    $grace = isset($ush['late_grace_minutes']) ? max(0, (int)$ush['late_grace_minutes']) : 15;
                    $timing = !empty($ush['shift_timing']) ? $ush['shift_timing'] : '10:00 AM TO 6:00 PM';

                    if ($empPolicy === 'flexible') {
                        $upStmt->execute([0, 0, 'Flexible Hours', $ush['id']]);
                        continue;
                    }

                    $parts = preg_split('/\s+(?:to|-)\s+/i', trim($timing));
                    $startTs = !empty($parts[0]) ? strtotime($parts[0]) : strtotime('10:00:00');
                    if (!$startTs) $startTs = strtotime('10:00:00');

                    $diffFromSched = abs($cInTs - $startTs);
                    $effTiming = $timing;
                    if ($empPolicy === 'rotational' || $diffFromSched > 12600) {
                        $stdShifts = [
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
                        $bestD = PHP_INT_MAX;
                        $bestS = null;
                        foreach ($stdShifts as $st) {
                            $dist = abs($cInTs - strtotime($st['start']));
                            if ($dist < $bestD) {
                                $bestD = $dist;
                                $bestS = $st;
                            }
                        }
                        if ($bestS && $bestD < $diffFromSched && $bestD <= 7200) {
                            $effTiming = $bestS['timing'];
                            $startTs = strtotime($bestS['start']);
                        }
                    }

                    $diffSec = $cInTs - $startTs;
                    $graceSec = $grace * 60;
                    $isLate = ($diffSec > $graceSec) ? 1 : 0;
                    $lateMins = $isLate ? (int)ceil($diffSec / 60) : 0;

                    $upStmt->execute([$isLate, $lateMins, $effTiming, $ush['id']]);
                }
            }
        } catch (Exception $e) {}


        // HOD Verification and Digital Sign-off Schema for Daily Sheets
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN is_hod_checked TINYINT DEFAULT 0 AFTER is_locked"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN hod_checked_by INT NULL AFTER is_hod_checked"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN hod_checked_at DATETIME NULL AFTER hod_checked_by"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN hod_checked_notes VARCHAR(255) NULL AFTER hod_checked_at"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD INDEX idx_sheet_hod_checked (is_hod_checked)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN is_sub_hod_checked TINYINT DEFAULT 0 AFTER is_locked"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN sub_hod_checked_by INT NULL AFTER is_sub_hod_checked"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN sub_hod_checked_at DATETIME NULL AFTER sub_hod_checked_by"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD COLUMN sub_hod_checked_notes VARCHAR(255) NULL AFTER sub_hod_checked_at"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE daily_sheets ADD INDEX idx_sheet_sub_hod_checked (is_sub_hod_checked)"); } catch (Exception $e) {}

        // Department-level HOD verification & print restriction settings
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN require_hod_sheet_check TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN block_print_before_hod_check TINYINT DEFAULT 0"); } catch (Exception $e) {}

        // Duty Rosters Table for Monthly Scheduled Shifts & Weekly Offs
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS duty_rosters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            department_id INT NOT NULL,
            roster_month VARCHAR(7) NOT NULL,
            employee_id INT NOT NULL,
            designation VARCHAR(150) NULL,
            shift_timing VARCHAR(100) NOT NULL,
            weekly_off VARCHAR(50) NOT NULL,
            off_dates_json TEXT NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_emp_month (employee_id, roster_month),
            INDEX idx_dept_month (department_id, roster_month),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Temporary Date-Range Shift Overrides (e.g. special 2-day timing like Sat-Sun 8:00 AM TO 4:00 PM)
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
            INDEX idx_override_dept_dates (department_id, start_date, end_date),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Ensure all admin accounts have full permissions enabled (1)
        $pdo->exec("
            UPDATE employees 
            SET can_assign_tasks = 1, can_edit_tasks = 1, can_unlock_sheets = 1, 
                can_inspect_sheets = 1, can_log_mistakes = 1, can_print_unverified_sheets = 1, can_view_reports = 1, can_view_attendance = 1, 
                can_manage_employees = 1, can_manage_hr = 1 
            WHERE role = 'admin'
        ");

        // Create HR Management tables if they don't exist
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_leaves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            leave_type VARCHAR(50) DEFAULT 'casual',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days_count DECIMAL(5,2) DEFAULT 1.00,
            leave_session VARCHAR(50) NULL,
            reference_date DATE NULL,
            reason TEXT NOT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            hod_id INT NULL,
            hod_action_at DATETIME NULL,
            hod_notes TEXT,
            admin_notes TEXT,
            action_by INT NULL,
            action_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (action_by) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("ALTER TABLE hr_leaves MODIFY COLUMN status VARCHAR(50) DEFAULT 'pending'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves MODIFY COLUMN leave_type VARCHAR(50) DEFAULT 'casual'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves MODIFY COLUMN days_count DECIMAL(5,2) DEFAULT 1.00"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN hod_id INT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN hod_action_at DATETIME NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN hod_notes TEXT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN leave_session VARCHAR(50) NULL AFTER days_count"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE hr_leaves ADD COLUMN reference_date DATE NULL AFTER leave_session"); } catch (Exception $e) {}

        // Missed Punch & Attendance Correction Requests Table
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_employee_profiles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL UNIQUE,
            phone VARCHAR(50),
            cnic VARCHAR(50),
            joining_date DATE,
            employment_type ENUM('full_time', 'part_time', 'contract', 'internship', 'probation') DEFAULT 'full_time',
            basic_salary DECIMAL(10,2) DEFAULT 0.00,
            hourly_rate DECIMAL(8,2) DEFAULT 0.00,
            emergency_contact VARCHAR(100),
            emergency_phone VARCHAR(50),
            address TEXT,
            annual_leave_quota INT DEFAULT 14,
            casual_leave_quota INT DEFAULT 10,
            sick_leave_quota INT DEFAULT 8,
            expected_hours DECIMAL(4,1) DEFAULT 8.0,
            shift_policy VARCHAR(50) DEFAULT 'standard_8h',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try {
            $pdo->exec("ALTER TABLE hr_employee_profiles ADD COLUMN expected_hours DECIMAL(4,1) DEFAULT 8.0");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE hr_employee_profiles ADD COLUMN shift_policy VARCHAR(50) DEFAULT 'standard_8h'");
        } catch (Exception $e) {}

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_payroll (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            salary_month VARCHAR(7) NOT NULL,
            basic_salary DECIMAL(10,2) DEFAULT 0.00,
            working_days INT DEFAULT 30,
            present_days INT DEFAULT 0,
            approved_leaves INT DEFAULT 0,
            unpaid_leaves INT DEFAULT 0,
            late_days INT DEFAULT 0,
            total_duty_hours DECIMAL(6,2) DEFAULT 0.00,
            bonus DECIMAL(10,2) DEFAULT 0.00,
            deductions DECIMAL(10,2) DEFAULT 0.00,
            deduction_reason TEXT,
            bonus_reason TEXT,
            net_salary DECIMAL(10,2) NOT NULL,
            payment_status ENUM('draft', 'approved', 'paid') DEFAULT 'draft',
            payment_date DATE NULL,
            payment_method VARCHAR(50) DEFAULT 'Bank Transfer',
            generated_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_emp_month (employee_id, salary_month),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (generated_by) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_loans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            request_type ENUM('advance_salary', 'emergency_loan', 'medical_aid') DEFAULT 'advance_salary',
            amount DECIMAL(10,2) NOT NULL,
            repayment_months INT DEFAULT 1,
            monthly_deduction DECIMAL(10,2) NOT NULL,
            deduction_start_month VARCHAR(7) NOT NULL,
            paid_amount DECIMAL(10,2) DEFAULT 0.00,
            reason TEXT NOT NULL,
            status ENUM('pending', 'approved', 'rejected', 'repaid', 'cancelled') DEFAULT 'pending',
            admin_notes TEXT,
            action_by INT NULL,
            action_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (action_by) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try {
            $pdo->exec("ALTER TABLE hr_loans MODIFY COLUMN status VARCHAR(50) DEFAULT 'pending'");
            $pdo->exec("ALTER TABLE hr_loans ADD COLUMN hod_id INT NULL");
            $pdo->exec("ALTER TABLE hr_loans ADD COLUMN hod_action_at DATETIME NULL");
            $pdo->exec("ALTER TABLE hr_loans ADD COLUMN hod_notes TEXT NULL");
        } catch (Exception $e) {}

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_notices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            priority ENUM('normal', 'urgent', 'holiday', 'event') DEFAULT 'normal',
            target_department_id INT NULL,
            posted_by INT NOT NULL,
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (posted_by) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (target_department_id) REFERENCES departments(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_fines (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            fine_date DATE NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            fine_category ENUM('late_arrival', 'unauthorized_absence', 'sop_violation', 'negligence', 'misconduct', 'other') DEFAULT 'sop_violation',
            reason TEXT NOT NULL,
            salary_month VARCHAR(7) NOT NULL,
            status ENUM('applied', 'waived') DEFAULT 'applied',
            waived_reason TEXT NULL,
            issued_by INT NULL,
            action_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (issued_by) REFERENCES employees(id) ON DELETE SET NULL,
            FOREIGN KEY (action_by) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_claims (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            claim_type VARCHAR(50) DEFAULT 'fuel',
            amount DECIMAL(10,2) NOT NULL,
            claim_date DATE NOT NULL,
            salary_month VARCHAR(7) NOT NULL,
            receipt_no VARCHAR(100) NULL,
            reason TEXT NULL,
            description TEXT NULL,
            route_details TEXT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            admin_notes TEXT NULL,
            action_by INT NULL,
            action_at DATETIME NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (action_by) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_show_cause_notices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            issued_by INT NOT NULL,
            notice_date DATE NOT NULL,
            incident_date DATE NOT NULL,
            violation_category ENUM('late_arrival', 'unauthorized_absence', 'sop_violation', 'negligence', 'misconduct', 'other') DEFAULT 'sop_violation',
            title VARCHAR(255) NOT NULL,
            allegation_details TEXT NOT NULL,
            deadline_date DATE NULL,
            employee_reply TEXT NULL,
            reply_submitted_at DATETIME NULL,
            reply_attachment_path VARCHAR(255) NULL,
            reply_attachment_name VARCHAR(255) NULL,
            status ENUM('pending_reply', 'under_review', 'satisfied_closed', 'fine_issued') DEFAULT 'pending_reply',
            decision_remarks TEXT NULL,
            action_by INT NULL,
            action_at DATETIME NULL,
            fine_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (issued_by) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try {
            $pdo->exec("ALTER TABLE hr_fines ADD COLUMN show_cause_id INT NULL");
        } catch (Exception $e) {}

        try {
            $pdo->exec("ALTER TABLE hr_payroll ADD COLUMN fines DECIMAL(10,2) DEFAULT 0.00");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE hr_payroll ADD COLUMN fine_reason TEXT NULL");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE hr_payroll ADD COLUMN unpaid_leave_deduction DECIMAL(10,2) DEFAULT 0.00");
        } catch (Exception $e) {}

        ensureDepartmentAndTeamsSchema($pdo);
        ensureDetailedPayrollSchema($pdo);

        // Employee Lifecycle: Offboarding fields, Salutation/Gender, Career History Timeline & Official Letters
        $lifecycleCols = [
            "salutation VARCHAR(15) NULL",
            "relation_type VARCHAR(10) NULL",
            "gender VARCHAR(15) NULL",
            "employment_status VARCHAR(30) DEFAULT 'active'",
            "exit_date DATE NULL",
            "exit_reason TEXT NULL",
            "rehire_eligible TINYINT(1) DEFAULT 1",
            "clearance_equipment TINYINT(1) DEFAULT 0",
            "clearance_settlement TINYINT(1) DEFAULT 0",
            "clearance_notes TEXT NULL",
            "offboarded_by INT NULL",
            "offboarded_at DATETIME NULL"
        ];
        foreach ($lifecycleCols as $colDef) {
            try { $pdo->exec("ALTER TABLE hr_employee_profiles ADD COLUMN {$colDef}"); } catch (Exception $e) {}
        }

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_employee_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            event_type VARCHAR(40) NOT NULL DEFAULT 'other',
            event_date DATE NOT NULL,
            title VARCHAR(191) NOT NULL,
            old_value VARCHAR(255) NULL,
            new_value VARCHAR(255) NULL,
            remarks TEXT NULL,
            is_hr_only TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hist_emp_date (employee_id, event_date, id),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS auth_login_attempts (
            attempt_key VARCHAR(64) PRIMARY KEY,
            failed_count INT NOT NULL DEFAULT 0,
            locked_until INT NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Ensure session_version column exists on employees for instant cross-device session revocation
        try {
            $chkSessVer = $pdo->query("SHOW COLUMNS FROM employees LIKE 'session_version'")->fetch();
            if (!$chkSessVer) {
                $pdo->exec("ALTER TABLE employees ADD COLUMN session_version INT NOT NULL DEFAULT 1");
            }
        } catch (Throwable $e) {}

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS security_audit_logs (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            actor_id INT NULL,
            actor_name VARCHAR(150) NULL,
            action VARCHAR(80) NOT NULL,
            target_type VARCHAR(50) NULL,
            target_id INT NULL,
            details TEXT NULL,
            ip_address VARCHAR(64) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_created (created_at),
            INDEX idx_audit_action_target (action, target_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hr_employee_letters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            letter_type VARCHAR(30) NOT NULL DEFAULT 'experience',
            ref_no VARCHAR(80) NOT NULL,
            issue_date DATE NOT NULL,
            joining_date DATE NULL,
            exit_date DATE NULL,
            designation_summary VARCHAR(255) NULL,
            department_name VARCHAR(150) NULL,
            conduct_remark TEXT NULL,
            signatory_name VARCHAR(120) NULL,
            signatory_title VARCHAR(120) NULL,
            issued_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_letters_emp (employee_id, created_at),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS programming_dispatches (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dispatch_date DATE NOT NULL,
            title VARCHAR(255) NOT NULL,
            path_whatsapp TEXT,
            channel VARCHAR(100) DEFAULT 'Discover Pakistan',
            sender_id INT NULL,
            sender_name VARCHAR(150),
            dispatch_time VARCHAR(50),
            link TEXT,
            pt_link TEXT NULL,
            dp_status VARCHAR(50) DEFAULT '',
            dp_time VARCHAR(50),
            pt_status VARCHAR(50) DEFAULT '',
            moved_to_pt TINYINT(1) DEFAULT 0,
            pt_time VARCHAR(50),
            scheduled_at DATETIME NULL,
            publisher_id INT NULL,
            publisher_name VARCHAR(150),
            remarks TEXT,
            rating VARCHAR(50),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (sender_id) REFERENCES employees(id) ON DELETE SET NULL,
            FOREIGN KEY (publisher_id) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS newsroom_dispatches (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dispatch_date DATE NOT NULL,
            title VARCHAR(255) NOT NULL,
            path_whatsapp TEXT,
            channel VARCHAR(100) DEFAULT 'Discover Pakistan',
            sender_id INT NULL,
            sender_name VARCHAR(150),
            dispatch_time VARCHAR(50),
            link TEXT,
            pt_link TEXT NULL,
            dp_status VARCHAR(50) DEFAULT '',
            dp_time VARCHAR(50),
            pt_status VARCHAR(50) DEFAULT '',
            moved_to_pt TINYINT(1) DEFAULT 0,
            pt_time VARCHAR(50),
            scheduled_at DATETIME NULL,
            publisher_id INT NULL,
            publisher_name VARCHAR(150),
            remarks TEXT,
            rating VARCHAR(50),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (sender_id) REFERENCES employees(id) ON DELETE SET NULL,
            FOREIGN KEY (publisher_id) REFERENCES employees(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Seed Programming & News Room Departments & Teams if missing
        $pdo->exec("INSERT IGNORE INTO departments (name) VALUES ('Programming')");
        $pdo->exec("INSERT IGNORE INTO departments (name) VALUES ('Archive')");
        $pdo->exec("INSERT IGNORE INTO departments (name) VALUES ('News Room')");
        $pdo->exec("INSERT IGNORE INTO teams (name) VALUES ('Programming Team')");
        $pdo->exec("INSERT IGNORE INTO teams (name) VALUES ('Archive Team')");
        $pdo->exec("INSERT IGNORE INTO teams (name) VALUES ('News Team')");

        // Auto-sync status for items published on PT where DP status was pending
        $pdo->exec("
            UPDATE programming_dispatches 
            SET dp_status = 'Published on PT' 
            WHERE (pt_status = 'Published' OR pt_status = 'Published on PT') 
              AND (dp_status = '' OR dp_status IS NULL OR dp_status = 'Pending')
        ");
        $pdo->exec("
            UPDATE newsroom_dispatches 
            SET dp_status = 'Published on PT' 
            WHERE (pt_status = 'Published' OR pt_status = 'Published on PT') 
              AND (dp_status = '' OR dp_status IS NULL OR dp_status = 'Pending')
        ");

        // Ensure pt_link and moved_to_pt columns exist in dispatches
        try {
            $pdo->exec("ALTER TABLE newsroom_dispatches ADD COLUMN pt_link TEXT NULL AFTER link");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE programming_dispatches ADD COLUMN pt_link TEXT NULL AFTER link");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE newsroom_dispatches ADD COLUMN moved_to_pt TINYINT(1) DEFAULT 0 AFTER pt_status");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE programming_dispatches ADD COLUMN moved_to_pt TINYINT(1) DEFAULT 0 AFTER pt_status");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE newsroom_dispatches ADD COLUMN scheduled_at DATETIME NULL AFTER pt_time");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE programming_dispatches ADD COLUMN scheduled_at DATETIME NULL AFTER pt_time");
        } catch (Exception $e) {}

        // Multi-Department Staff Assignment Schema (Shared Resources across departments)
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS employee_departments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            department_id INT NOT NULL,
            can_receive_tasks TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_emp_dept (employee_id, department_id),
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Ensure tasks table has department_id for strict departmental isolation
        try {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN department_id INT NULL AFTER department");
        } catch (Exception $e) {}
        try {
            $pdo->exec("ALTER TABLE tasks ADD INDEX idx_task_dept_id (department_id)");
        } catch (Exception $e) {}
        try {
            $pdo->exec("
                UPDATE tasks t 
                JOIN departments d ON LOWER(TRIM(t.department)) = LOWER(TRIM(d.name))
                SET t.department_id = d.id
                WHERE t.department_id IS NULL OR t.department_id = 0
            ");
        } catch (Exception $e) {}

        // Fix legacy tasks where department previously defaulted to 'Digital' but the assigned employee belongs to another department and is NOT shared with Digital
        try {
            $pdo->exec("
                UPDATE tasks t
                JOIN employees e ON t.assigned_to = e.id
                JOIN departments d ON e.department_id = d.id
                LEFT JOIN employee_departments ed ON ed.employee_id = e.id AND ed.department_id = t.department_id
                SET t.department_id = e.department_id,
                    t.department = d.name
                WHERE t.department_id = 2 
                  AND e.department_id IS NOT NULL 
                  AND e.department_id > 0 
                  AND e.department_id != 2 
                  AND ed.id IS NULL
            ");
        } catch (Exception $e) {}

        // Auto-seed default hr_employee_profiles for any existing employees missing a profile without altering data
        $pdo->exec("
            INSERT IGNORE INTO hr_employee_profiles (employee_id, joining_date, employment_type, basic_salary, expected_hours, shift_policy, annual_leave_quota, casual_leave_quota, sick_leave_quota)
            SELECT id, CURDATE(), 'full_time', 0.00, 8.0, 'standard_8h', 14, 10, 8
            FROM employees
            WHERE id NOT IN (SELECT employee_id FROM hr_employee_profiles)
        ");

        // WhatsApp Attendance Integration Schema
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS whatsapp_attendance_settings (
            id INT PRIMARY KEY,
            api_url VARCHAR(255) DEFAULT 'https://app.orbitsend.com/api/send/whatsapp',
            api_secret VARCHAR(255) NULL,
            unique_id VARCHAR(255) NULL,
            group_jid VARCHAR(255) NULL,
            webhook_token VARCHAR(255) NULL,
            ai_provider VARCHAR(50) DEFAULT 'auto',
            ai_api_key VARCHAR(255) NULL,
            is_enabled TINYINT DEFAULT 1,
            auto_reply TINYINT DEFAULT 0,
            default_shift_start VARCHAR(50) DEFAULT '09:00 AM',
            default_shift_end VARCHAR(50) DEFAULT '06:00 PM',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("ALTER TABLE whatsapp_attendance_settings ADD COLUMN api_url VARCHAR(255) DEFAULT 'https://app.orbitsend.com/api/send/whatsapp'"); } catch (Exception $e) {}
        try { $pdo->exec("UPDATE whatsapp_attendance_settings SET api_url = REPLACE(api_url, 'wapilogic.com', 'app.orbitsend.com') WHERE api_url LIKE '%wapilogic.com%'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE whatsapp_attendance_settings ADD COLUMN ai_provider VARCHAR(50) DEFAULT 'auto'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE whatsapp_attendance_settings ADD COLUMN ai_api_key VARCHAR(255) NULL"); } catch (Exception $e) {}

        // Seed default settings row if not present
        $defaultApiUrl = str_ireplace('wapilogic.com', 'app.orbitsend.com', getenv('ORBITSEND_API_URL') ?: (getenv('WAPILOGIC_API_URL') ?: 'https://app.orbitsend.com/api/send/whatsapp'));
        $defaultSecret = getenv('ORBITSEND_SECRET') ?: (getenv('WAPILOGIC_SECRET') ?: '');
        $defaultWebhook = getenv('ORBITSEND_WEBHOOK_SECRET') ?: (getenv('WAPILOGIC_WEBHOOK_SECRET') ?: '');
        $defaultUnique = getenv('ORBITSEND_ACCOUNT') ?: (getenv('WAPILOGIC_ACCOUNT') ?: '');

        $stmtSeed = $pdo->prepare("
            INSERT INTO whatsapp_attendance_settings 
                (id, api_url, api_secret, webhook_token, unique_id, is_enabled, auto_reply) 
            VALUES 
                (1, ?, ?, ?, ?, 1, 0)
            ON DUPLICATE KEY UPDATE
                api_url = COALESCE(NULLIF(api_url, ''), VALUES(api_url)),
                api_secret = COALESCE(NULLIF(api_secret, ''), VALUES(api_secret)),
                webhook_token = COALESCE(NULLIF(webhook_token, ''), VALUES(webhook_token)),
                unique_id = COALESCE(NULLIF(unique_id, ''), VALUES(unique_id))
        ");
        $stmtSeed->execute([$defaultApiUrl, $defaultSecret, $defaultWebhook, $defaultUnique]);

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS whatsapp_attendance_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            message_id VARCHAR(255) NULL,
            sender_phone VARCHAR(100) NULL,
            sender_name VARCHAR(150) NULL,
            group_jid VARCHAR(255) NULL,
            employee_id INT NULL,
            raw_message TEXT NULL,
            parsed_action ENUM('check_in', 'check_out', 'leaving_early', 'short_leave', 'unknown') DEFAULT 'unknown',
            extracted_time VARCHAR(50) NULL,
            action_date DATE NOT NULL,
            sheet_id INT NULL,
            status ENUM('applied', 'ignored', 'unmatched', 'duplicate') DEFAULT 'applied',
            remarks TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL,
            FOREIGN KEY (sheet_id) REFERENCES daily_sheets(id) ON DELETE SET NULL,
            INDEX idx_phone (sender_phone),
            INDEX idx_date (action_date),
            INDEX idx_emp (employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("ALTER TABLE hr_employee_profiles ADD COLUMN whatsapp_number VARCHAR(50) NULL AFTER phone"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN whatsapp_number VARCHAR(50) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN phone VARCHAR(50) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN emp_code VARCHAR(50) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE whatsapp_attendance_logs MODIFY COLUMN parsed_action VARCHAR(50) DEFAULT 'unknown'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE whatsapp_attendance_logs MODIFY COLUMN status VARCHAR(50) DEFAULT 'applied'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE whatsapp_attendance_logs ADD COLUMN task_id INT NULL"); } catch (Exception $e) {}

        // HOD WhatsApp Gateway & AI Configuration Schema
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS hod_whatsapp_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hod_id INT NOT NULL UNIQUE,
            department_id INT NULL,
            api_url VARCHAR(255) DEFAULT 'https://app.orbitsend.com/api/send/whatsapp',
            api_secret VARCHAR(255) NULL,
            unique_id VARCHAR(255) NULL,
            webhook_token VARCHAR(255) NULL,
            ai_provider VARCHAR(50) DEFAULT 'auto',
            ai_api_key VARCHAR(255) NULL,
            is_enabled TINYINT DEFAULT 1,
            auto_send_on_assign TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_hod (hod_id),
            INDEX idx_dept (department_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("UPDATE hod_whatsapp_settings SET api_url = REPLACE(api_url, 'wapilogic.com', 'app.orbitsend.com') WHERE api_url LIKE '%wapilogic.com%'"); } catch (Exception $e) {}

        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN whatsapp_sent TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN whatsapp_status VARCHAR(100) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN task_image VARCHAR(255) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN emp_code VARCHAR(50) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN start_date DATETIME NULL AFTER created_at"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE tasks MODIFY COLUMN start_date DATETIME NULL"); } catch (Exception $e) {}

        // Digital Team: Fresh Programs & Episode Breakdown Pipeline
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS digital_fresh_programs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                program_date DATE NOT NULL,
                program_name VARCHAR(255) NOT NULL,
                episode_no VARCHAR(100) NOT NULL,
                source_url TEXT NULL,
                status ENUM('pending', 'in_progress', 'completed') DEFAULT 'pending',
                is_locked TINYINT(1) DEFAULT 0,
                notes TEXT NULL,
                assigned_by INT NULL,
                broadcast_day VARCHAR(20) NULL,
                is_recurring TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_prog_date (program_date),
                INDEX idx_prog_status (status),
                INDEX idx_prog_locked (is_locked)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS digital_program_editors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                program_id INT NOT NULL,
                employee_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_prog_editor (program_id, employee_id),
                INDEX idx_editor_prog (program_id),
                INDEX idx_editor_emp (employee_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS digital_program_links (
                id INT AUTO_INCREMENT PRIMARY KEY,
                program_id INT NOT NULL,
                link_type ENUM('clip', 'reel') NOT NULL,
                added_by INT NOT NULL,
                url TEXT NOT NULL,
                title VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_link_prog_type (program_id, link_type),
                INDEX idx_link_added_by (added_by)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        try { $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN broadcast_day VARCHAR(20) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE digital_fresh_programs ADD COLUMN is_recurring TINYINT(1) DEFAULT 1"); } catch (Exception $e) {}

        @file_put_contents($stampFile, date('c'));
    } catch (Exception $e) {
        // Ignore if already migrated
    }
}

function ensureDepartmentAndTeamsSchema($pdo) {
    try {
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS departments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) UNIQUE NOT NULL,
            description TEXT NULL,
            hod_id INT NULL,
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("ALTER TABLE departments ADD COLUMN parent_id INT NULL AFTER name"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD INDEX idx_dept_parent_id (parent_id)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN description TEXT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN hod_id INT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN is_active TINYINT DEFAULT 1"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN require_hod_sheet_check TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN block_print_before_hod_check TINYINT DEFAULT 0"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE departments ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP"); } catch (Exception $e) {}

        $pdo->exec("
        CREATE TABLE IF NOT EXISTS teams (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            department_id INT NULL,
            description TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try { $pdo->exec("ALTER TABLE teams ADD COLUMN department_id INT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE teams ADD COLUMN description TEXT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE teams ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP"); } catch (Exception $e) {}

        // Customizable tracking options (content types & tracking departments) per department
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS department_tracking_options (
            id INT AUTO_INCREMENT PRIMARY KEY,
            department_id INT NOT NULL,
            option_type ENUM('content_type', 'tracking_dept') NOT NULL,
            option_name VARCHAR(100) NOT NULL,
            sort_order INT DEFAULT 0,
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dept_type (department_id, option_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Dynamic worksheet columns per department
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS department_worksheet_columns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            department_id INT NOT NULL,
            column_key VARCHAR(64) NOT NULL,
            column_label VARCHAR(100) NOT NULL,
            column_type ENUM('text', 'select', 'link', 'number', 'time') NOT NULL DEFAULT 'text',
            options_json TEXT NULL,
            sort_order INT DEFAULT 0,
            is_visible TINYINT DEFAULT 1,
            is_core TINYINT DEFAULT 0,
            editable_after_lock TINYINT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dept_cols (department_id, is_visible, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_mistakes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            sheet_id INT NULL,
            entry_id INT NULL,
            mistake_date DATE NOT NULL,
            category VARCHAR(100) NOT NULL,
            severity ENUM('minor', 'moderate', 'critical') DEFAULT 'minor',
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            logged_by INT NOT NULL,
            status ENUM('logged', 'acknowledged', 'resolved') DEFAULT 'logged',
            penalty_points INT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_mistake_emp (employee_id, mistake_date),
            INDEX idx_mistake_date (mistake_date),
            INDEX idx_mistake_sheet (sheet_id),
            INDEX idx_mistake_entry (entry_id),
            INDEX idx_mistake_logged_by (logged_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Documentaries Desk: Programming Submissions & Digital Social Links Collaboration
        $pdo->exec("CREATE TABLE IF NOT EXISTS documentaries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sr_no VARCHAR(50) NULL,
            title VARCHAR(500) NOT NULL,
            topic_guest TEXT NULL,
            doc_type ENUM('Full', 'Half', 'Short') NOT NULL DEFAULT 'Full',
            doc_date DATE NOT NULL,
            doc_time VARCHAR(50) NULL,
            city VARCHAR(100) DEFAULT 'Lahore',
            producer_id INT NULL,
            producer_name VARCHAR(150) NULL,
            youtube_url VARCHAR(1000) NULL,
            facebook_url VARCHAR(1000) NULL,
            filed_by INT NULL,
            digital_updated_by INT NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_doc_date (doc_date),
            INDEX idx_doc_type (doc_type),
            INDEX idx_producer (producer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        try {
            $checkCD = $pdo->query("SHOW COLUMNS FROM sheet_entries LIKE 'custom_data'")->fetch();
            if (!$checkCD) {
                $pdo->exec("ALTER TABLE sheet_entries ADD COLUMN custom_data LONGTEXT NULL AFTER title");
            }
        } catch (Exception $e) {}

        try {
            $checkET = $pdo->query("SHOW COLUMNS FROM sheet_entries LIKE 'entry_type'")->fetch();
            if (!$checkET) {
                $pdo->exec("ALTER TABLE sheet_entries ADD COLUMN entry_type VARCHAR(20) NOT NULL DEFAULT 'work' AFTER sheet_id");
            }
        } catch (Exception $e) {}

        try {
            $checkEAL = $pdo->query("SHOW COLUMNS FROM department_worksheet_columns LIKE 'editable_after_lock'")->fetch();
            if (!$checkEAL) {
                $pdo->exec("ALTER TABLE department_worksheet_columns ADD COLUMN editable_after_lock TINYINT DEFAULT 0 AFTER is_core");
                $pdo->exec("UPDATE department_worksheet_columns SET editable_after_lock = 1 WHERE column_key = 'link'");
            }
        } catch (Exception $e) {}

        // Allow staff without login accounts & distinguish employment types (Regular vs Internees)
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN can_login TINYINT DEFAULT 1"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN employment_type VARCHAR(50) DEFAULT 'full_time'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees MODIFY COLUMN email VARCHAR(191) NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE employees MODIFY COLUMN password_hash VARCHAR(255) NULL"); } catch (Exception $e) {}

        // Link default teams to departments if not linked yet
        $deptMap = $pdo->query("SELECT name, id FROM departments")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!empty($deptMap)) {
            $digitalId = $deptMap['Digital'] ?? null;
            $newsId = $deptMap['News Room'] ?? null;
            $progId = $deptMap['Programming'] ?? null;
            $othersId = $deptMap['Others'] ?? null;

            if ($digitalId) {
                $pdo->exec("UPDATE teams SET department_id = $digitalId WHERE department_id IS NULL AND name IN ('Admin', 'Facebook Team', 'Image Posting Team', 'YouTube Team', 'Digital NLEs', 'Team YouTube Shorts', 'Internees')");
            }
            if ($newsId) {
                $pdo->exec("UPDATE teams SET department_id = $newsId WHERE department_id IS NULL AND name IN ('Pakistan Today News', 'News Team')");
            }
            if ($progId) {
                $pdo->exec("UPDATE teams SET department_id = $progId WHERE department_id IS NULL AND name IN ('Programming Team', 'Archive Team')");
            }
            if ($othersId) {
                $pdo->exec("UPDATE teams SET department_id = $othersId WHERE department_id IS NULL AND name IN ('Web Developer')");
            }

            // Sync HODs into departments if hod_id is currently NULL
            $hods = $pdo->query("SELECT id, name, department_id FROM employees WHERE role = 'hod' AND department_id IS NOT NULL")->fetchAll();
            foreach ($hods as $h) {
                $pdo->prepare("UPDATE departments SET hod_id = ? WHERE id = ? AND hod_id IS NULL")->execute([$h['id'], $h['department_id']]);
            }
        }
    } catch (Exception $e) {
        // Ignore
    }
}

function ensureDetailedPayrollSchema($pdo) {
    try {
        // 1. Extend hr_employee_profiles with legal/bank master columns
        $profileCols = [
            "emp_code VARCHAR(50) NULL",
            "father_husband_name VARCHAR(191) NULL",
            "cnic_no VARCHAR(50) NULL",
            "bank_name VARCHAR(100) DEFAULT 'UBL'",
            "bank_account_no VARCHAR(100) NULL",
            "fixed_allowance DECIMAL(10,2) DEFAULT 0.00"
        ];
        foreach ($profileCols as $col) {
            try { $pdo->exec("ALTER TABLE hr_employee_profiles ADD COLUMN {$col}"); } catch (Exception $e) {}
        }

        // 2. Extend hr_payroll with comprehensive calculation & disbursement columns
        $payrollCols = [
            "fuel_allowance DECIMAL(10,2) DEFAULT 0.00",
            "incentive DECIMAL(10,2) DEFAULT 0.00",
            "food_bills DECIMAL(10,2) DEFAULT 0.00",
            "advance_salary DECIMAL(10,2) DEFAULT 0.00",
            "loan_deduction DECIMAL(10,2) DEFAULT 0.00",
            "wht_amount DECIMAL(10,2) DEFAULT 0.00",
            "form_no VARCHAR(50) NULL",
            "increment_remarks TEXT NULL",
            "paid_amount DECIMAL(10,2) DEFAULT 0.00",
            "payable_amount DECIMAL(10,2) DEFAULT 0.00"
        ];
        foreach ($payrollCols as $col) {
            try { $pdo->exec("ALTER TABLE hr_payroll ADD COLUMN {$col}"); } catch (Exception $e) {}
        }
    } catch (Exception $e) {
        // Ignore
    }
}

function initDatabaseSchema($pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS departments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) UNIQUE NOT NULL,
        description TEXT NULL,
        hod_id INT NULL,
        is_active TINYINT DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS teams (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) UNIQUE NOT NULL,
        department_id INT NULL,
        description TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS content_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) UNIQUE NOT NULL,
        icon VARCHAR(50) DEFAULT 'file-text'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS employees (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        email VARCHAR(191) UNIQUE NULL,
        password_hash VARCHAR(255) NULL,
        role VARCHAR(50) DEFAULT 'employee',
        designation VARCHAR(150) DEFAULT 'Staff',
        emp_code VARCHAR(50) NULL,
        phone VARCHAR(50) NULL,
        whatsapp_number VARCHAR(50) NULL,
        department_id INT NULL,
        team_id INT NULL,
        avatar VARCHAR(255) NULL,
        can_login TINYINT DEFAULT 1,
        can_assign_tasks TINYINT DEFAULT 0,
        can_edit_tasks TINYINT DEFAULT 0,
        can_unlock_sheets TINYINT DEFAULT 0,
        can_inspect_sheets TINYINT DEFAULT 0,
        can_log_mistakes TINYINT DEFAULT 0,
        can_view_reports TINYINT DEFAULT 0,
        can_view_attendance TINYINT DEFAULT 0,
        can_manage_employees TINYINT DEFAULT 0,
        can_manage_hr TINYINT DEFAULT 0,
        is_active TINYINT DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
        FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS daily_sheets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        sheet_date DATE NOT NULL,
        check_in_time VARCHAR(50),
        check_out_time VARCHAR(50),
        total_duty_hours VARCHAR(50),
        total_duty_seconds INT DEFAULT 0,
        remarks TEXT,
        work_summary TEXT,
        is_locked TINYINT DEFAULT 0,
        locked_at DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_emp_date (employee_id, sheet_date),
        FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS sheet_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sheet_id INT NOT NULL,
        entry_type VARCHAR(20) NOT NULL DEFAULT 'work',
        time_slot VARCHAR(100) NOT NULL,
        content_type VARCHAR(100) NOT NULL,
        department VARCHAR(100) NOT NULL,
        link VARCHAR(255),
        title TEXT NOT NULL,
        custom_data LONGTEXT NULL,
        count_val INT DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (sheet_id) REFERENCES daily_sheets(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assigned_by INT NOT NULL,
        assigned_to INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        link TEXT,
        content_type VARCHAR(100),
        department VARCHAR(100),
        priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
        status ENUM('pending', 'in_progress', 'completed') DEFAULT 'pending',
        due_date DATE,
        completed_at DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (assigned_by) REFERENCES employees(id) ON DELETE CASCADE,
        FOREIGN KEY (assigned_to) REFERENCES employees(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function seedInitialData($pdo) {
    // 1. Default Departments
    $departments = ['News Room', 'Digital', 'Programming', 'Archive', 'HR', 'Management', 'Others'];
    $stmtDept = $pdo->prepare("INSERT IGNORE INTO departments (name) VALUES (?)");
    foreach ($departments as $dept) {
        $stmtDept->execute([$dept]);
    }

    // 2. Default Content Types
    $contentTypes = ['Reel', 'YT Videos', 'Post Card', 'FB Videos', 'Podcast', 'Documentary', 'News Story'];
    $stmtContent = $pdo->prepare("INSERT IGNORE INTO content_types (name) VALUES (?)");
    foreach ($contentTypes as $type) {
        $stmtContent->execute([$type]);
    }

    // 3. Default Super Admin account if no employees exist in DB
    $empCount = (int)$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn();
    if ($empCount === 0) {
        $adminPassHash = password_hash('Admin@12345', PASSWORD_DEFAULT);
        $stmtAdmin = $pdo->prepare("
            INSERT INTO employees (name, email, password_hash, role, designation, can_login, can_assign_tasks, can_edit_tasks, can_unlock_sheets, can_inspect_sheets, can_view_reports, can_view_attendance, can_manage_employees, can_manage_hr, is_active)
            VALUES (?, ?, ?, 'super_admin', 'Administrator', 1, 1, 1, 1, 1, 1, 1, 1, 1, 1)
        ");
        $stmtAdmin->execute(['System Administrator', 'admin@discoverpakistan.tv', $adminPassHash]);
    }
}

/**
 * Retrieve all department IDs managed by a user (including child sub-departments).
 * If user is HOD of a parent department (e.g. Programming), all child sub-departments
 * (e.g. Archive, NLE, Bureaus) are automatically included.
 */
function getHodManagedDepartmentIds($pdo, $userId, $userDeptId = 0) {
    $deptIds = ($userDeptId > 0) ? [(int)$userDeptId] : [];

    if (!empty($userId)) {
        // Departments where user is direct HOD
        $stmt = $pdo->prepare("SELECT id FROM departments WHERE hod_id = ? AND is_active = 1");
        $stmt->execute([(int)$userId]);
        $direct = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($direct)) {
            $deptIds = array_merge($deptIds, array_map('intval', $direct));
        }
    }

    $deptIds = array_values(array_unique(array_filter($deptIds)));

    // Recursively resolve all child sub-departments (parent_id)
    $toCheck = $deptIds;
    while (!empty($toCheck)) {
        $placeholders = implode(',', array_fill(0, count($toCheck), '?'));
        $stmtChild = $pdo->prepare("SELECT id FROM departments WHERE parent_id IN ($placeholders) AND is_active = 1");
        $stmtChild->execute($toCheck);
        $newChildren = $stmtChild->fetchAll(PDO::FETCH_COLUMN);
        $newFound = [];
        foreach ($newChildren as $cid) {
            $cid = (int)$cid;
            if (!in_array($cid, $deptIds, true)) {
                $deptIds[] = $cid;
                $newFound[] = $cid;
            }
        }
        $toCheck = $newFound;
    }

    return array_values(array_unique(array_filter($deptIds)));
}

/**
 * Auto-publish scheduled dispatches where scheduled_at <= NOW().
 * Automatically transitions status to 'Published' (or 'Published on PT' for PT),
 * and sets dp_time / pt_time to the scheduled time.
 */
function autoPublishScheduledDispatches(PDO $pdo, string $tableName = 'both') {
    $tables = ($tableName === 'both') ? ['newsroom_dispatches', 'programming_dispatches'] : [$tableName];
    
    foreach ($tables as $tbl) {
        if (!in_array($tbl, ['newsroom_dispatches', 'programming_dispatches'], true)) {
            continue;
        }

        try {
            // 1. Pakistan Today channel or moved_to_pt = 1
            $pdo->exec("
                UPDATE {$tbl}
                SET pt_status = 'Published',
                    dp_status = 'Published on PT',
                    pt_time = COALESCE(DATE_FORMAT(scheduled_at, '%h:%i:%s %p'), DATE_FORMAT(NOW(), '%h:%i:%s %p')),
                    dp_time = COALESCE(DATE_FORMAT(scheduled_at, '%h:%i:%s %p'), DATE_FORMAT(NOW(), '%h:%i:%s %p')),
                    updated_at = CURRENT_TIMESTAMP
                WHERE (dp_status = 'Scheduled' OR pt_status = 'Scheduled')
                  AND scheduled_at IS NOT NULL
                  AND scheduled_at <= NOW()
                  AND (channel = 'Pakistan Today' OR moved_to_pt = 1)
            ");

            // 2. Both channels (All Channels or Both)
            $pdo->exec("
                UPDATE {$tbl}
                SET dp_status = 'Published',
                    pt_status = 'Published',
                    dp_time = COALESCE(DATE_FORMAT(scheduled_at, '%h:%i:%s %p'), DATE_FORMAT(NOW(), '%h:%i:%s %p')),
                    pt_time = COALESCE(DATE_FORMAT(scheduled_at, '%h:%i:%s %p'), DATE_FORMAT(NOW(), '%h:%i:%s %p')),
                    updated_at = CURRENT_TIMESTAMP
                WHERE (dp_status = 'Scheduled' OR pt_status = 'Scheduled')
                  AND scheduled_at IS NOT NULL
                  AND scheduled_at <= NOW()
                  AND (channel = 'All Channels' OR channel = 'Both')
            ");

            // 3. Discover Pakistan channel
            $pdo->exec("
                UPDATE {$tbl}
                SET dp_status = 'Published',
                    pt_status = 'N/A',
                    dp_time = COALESCE(DATE_FORMAT(scheduled_at, '%h:%i:%s %p'), DATE_FORMAT(NOW(), '%h:%i:%s %p')),
                    updated_at = CURRENT_TIMESTAMP
                WHERE (dp_status = 'Scheduled' OR pt_status = 'Scheduled')
                  AND scheduled_at IS NOT NULL
                  AND scheduled_at <= NOW()
                  AND channel != 'Pakistan Today'
                  AND channel != 'All Channels'
                  AND channel != 'Both'
                  AND (moved_to_pt = 0 OR moved_to_pt IS NULL)
            ");
        } catch (Exception $e) {
            // Silently ignore if column does not exist yet during migration
        }
    }
}
