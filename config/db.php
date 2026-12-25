<?php
// Central Database Configuration
require_once __DIR__ . '/env.php';

/**
 * Get Database Connection
 */
function getDB() {
    static $conn;
    if ($conn === NULL) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // Enable exceptions
        try {
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $conn->set_charset("utf8mb4");
            
            // Execute automatic self-healing DB migrator to sync schemas on live deployment
            runAutoMigrator($conn);
            
        } catch (mysqli_sql_exception $e) {
            // Log error instead of displaying to user
            error_log($e->getMessage());
            die("Database connection error. Please try again later.");
        }
    }
    return $conn;
}

/**
 * Self-healing automatic database schema migrator
 */
function runAutoMigrator($conn) {
    // Fast-path lock: run schema migrations once per version instead of on every HTTP request
    $schema_version = '2026_12_25_v2';
    $lock_dir = __DIR__ . '/../logs';
    $lock_file = $lock_dir . '/.schema_lock_' . $schema_version;
    if (is_file($lock_file)) {
        return;
    }

    try {
        // Disable strict reports temporarily to query columns safely
        $driver = new mysqli_driver();
        $prev_report = $driver->report_mode;
        $driver->report_mode = MYSQLI_REPORT_OFF;

        // 0. Ensure FCM Notification tables exist unconditionally
        $conn->query("CREATE TABLE IF NOT EXISTS fcm_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(255) NOT NULL UNIQUE,
            device_type VARCHAR(50) DEFAULT 'android',
            app_version VARCHAR(20) DEFAULT '1.0.0',
            parent_id INT(11) DEFAULT NULL,
            student_id INT(11) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_token (token),
            INDEX idx_parent (parent_id),
            INDEX idx_student (student_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Ensure parent_id and student_id exist in fcm_tokens if table was created previously
        $chkP = $conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'parent_id'");
        if ($chkP && $chkP->num_rows == 0) {
            $conn->query("ALTER TABLE fcm_tokens ADD COLUMN parent_id INT(11) NULL AFTER app_version, ADD INDEX (parent_id)");
        }
        $chkS = $conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'student_id'");
        if ($chkS && $chkS->num_rows == 0) {
            $conn->query("ALTER TABLE fcm_tokens ADD COLUMN student_id INT(11) NULL AFTER parent_id, ADD INDEX (student_id)");
        }

        $conn->query("CREATE TABLE IF NOT EXISTS notification_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            image VARCHAR(500) DEFAULT NULL,
            url VARCHAR(500) DEFAULT NULL,
            category VARCHAR(50) DEFAULT 'General',
            target_audience VARCHAR(50) DEFAULT 'All Users',
            sent_count INT DEFAULT 0,
            failed_count INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Ensure teacher invoices & payment installments tables exist
        $conn->query("CREATE TABLE IF NOT EXISTS teacher_invoice_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            teacher_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payment_date DATE NOT NULL,
            payment_method VARCHAR(50) DEFAULT 'Cash',
            notes VARCHAR(255) DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_inv (invoice_id),
            INDEX idx_tchr (teacher_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $chkInvPaid = $conn->query("SHOW COLUMNS FROM teacher_invoices LIKE 'paid_amount'");
        if ($chkInvPaid && $chkInvPaid->num_rows == 0) {
            $conn->query("ALTER TABLE teacher_invoices ADD COLUMN paid_amount DECIMAL(10,2) DEFAULT 0.00 AFTER amount");
        }
        $chkInvDate = $conn->query("SHOW COLUMNS FROM teacher_invoices LIKE 'paid_date'");
        if ($chkInvDate && $chkInvDate->num_rows == 0) {
            $conn->query("ALTER TABLE teacher_invoices ADD COLUMN paid_date DATE DEFAULT NULL AFTER paid_amount");
        }

        // Ensure teachers password & department exist
        $chkTchrPass = $conn->query("SHOW COLUMNS FROM teachers LIKE 'password'");
        if ($chkTchrPass && $chkTchrPass->num_rows == 0) {
            $conn->query("ALTER TABLE teachers ADD COLUMN password VARCHAR(255) NULL AFTER phone");
        }
        $chkTchrDept = $conn->query("SHOW COLUMNS FROM teachers LIKE 'department'");
        if ($chkTchrDept && $chkTchrDept->num_rows == 0) {
            $conn->query("ALTER TABLE teachers ADD COLUMN department VARCHAR(100) DEFAULT NULL AFTER password");
        }

        // Ensure teacher attendance table exists
        $conn->query("CREATE TABLE IF NOT EXISTS teacher_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacher_id INT NOT NULL,
            date DATE NOT NULL,
            status ENUM('present', 'absent', 'half_day', 'on_leave') NOT NULL DEFAULT 'present',
            remarks VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_teacher_date (teacher_id, date),
            INDEX idx_teacher (teacher_id),
            INDEX idx_date (date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");


        // 1. Check and upgrade Parent and Billing ledgers
        $check = $conn->query("SHOW COLUMNS FROM students LIKE 'parent_id'");
        if ($check && $check->num_rows == 0) {
            // Create parents table
            $conn->query("CREATE TABLE IF NOT EXISTS parents (
                id INT AUTO_INCREMENT PRIMARY KEY,
                parent_name VARCHAR(150) NOT NULL,
                email VARCHAR(150) UNIQUE NOT NULL,
                password VARCHAR(255) NOT NULL,
                phone VARCHAR(20) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Add parent_id column
            $conn->query("ALTER TABLE students ADD COLUMN parent_id INT NULL AFTER id");
            
            // Add foreign key constraint
            $conn->query("ALTER TABLE students ADD CONSTRAINT fk_student_parent FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE SET NULL");
            
            // Create fees_generated table
            $conn->query("CREATE TABLE IF NOT EXISTS fees_generated (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                month_for VARCHAR(255) NOT NULL,
                billing_date DATE NOT NULL,
                remark TEXT DEFAULT NULL,
                status ENUM('unpaid', 'paid') DEFAULT 'unpaid',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX(student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Auto upgrade column sizes if legacy varchar(20) exists
            $checkMonthFor = $conn->query("SHOW COLUMNS FROM fees_generated LIKE 'month_for'");
            if ($checkMonthFor && $mf_row = $checkMonthFor->fetch_assoc()) {
                if (stripos($mf_row['Type'], 'varchar(20)') !== false) {
                    $conn->query("ALTER TABLE fees_generated MODIFY month_for VARCHAR(255) NOT NULL");
                    $conn->query("ALTER TABLE fees_generated MODIFY remark TEXT DEFAULT NULL");
                }
            }
            
            // Create support_tickets table
            $conn->query("CREATE TABLE IF NOT EXISTS support_tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                parent_id INT NOT NULL,
                student_id INT DEFAULT NULL,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                status ENUM('open', 'resolved', 'closed') DEFAULT 'open',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX(parent_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Create notifications table if not exists
            $conn->query("CREATE TABLE IF NOT EXISTS notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                url VARCHAR(500) DEFAULT NULL,
                status TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_status_id (status, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            // Seed settings defaults for SMTP
            $smtp_settings = [
                'smtp_host' => '',
                'smtp_port' => '',
                'smtp_username' => '',
                'smtp_password' => '',
                'smtp_encryption' => 'tls'
            ];
            foreach ($smtp_settings as $k => $v) {
                $checkSetting = $conn->query("SELECT id FROM settings WHERE setting_key = '" . $conn->real_escape_string($k) . "'");
                if ($checkSetting && $checkSetting->num_rows == 0) {
                    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, category) VALUES (?, ?, 'mail')");
                    $stmt->bind_param("ss", $k, $v);
                    $stmt->execute();
                }
            }
        }
        
        // 2. Check and upgrade Visitor tracking schemas
        $checkVisitor = $conn->query("SHOW TABLES LIKE 'site_visitors'");
        if ($checkVisitor && $checkVisitor->num_rows == 0) {
            // Create site_visitors table
            $conn->query("CREATE TABLE IF NOT EXISTS site_visitors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL,
                user_agent VARCHAR(255) DEFAULT NULL,
                referrer VARCHAR(512) DEFAULT NULL,
                page_visited VARCHAR(255) NOT NULL,
                user_role VARCHAR(50) DEFAULT 'guest',
                user_id INT DEFAULT NULL,
                parent_id INT DEFAULT NULL,
                visited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Create activity_logs table
            $conn->query("CREATE TABLE IF NOT EXISTS activity_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_role VARCHAR(50) NOT NULL,
                user_id INT DEFAULT NULL,
                username VARCHAR(100) DEFAULT NULL,
                action_type VARCHAR(100) NOT NULL,
                action_details TEXT DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }
        
        // 3. Check and upgrade Scholar Mode column
        $checkScholar = $conn->query("SHOW COLUMNS FROM students LIKE 'scholar_mode'");
        if ($checkScholar && $checkScholar->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN scholar_mode ENUM('Day Scholar', 'Hostler') DEFAULT 'Day Scholar' AFTER class_admitted");
        }
        
        $checkAcademicGroup = $conn->query("SHOW COLUMNS FROM students LIKE 'academic_group'");
        if ($checkAcademicGroup && $checkAcademicGroup->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN academic_group VARCHAR(50) DEFAULT 'Group A' AFTER scholar_mode");
        }
        
        // 4. Add student registration number and photo upload
        $checkRegNo = $conn->query("SHOW COLUMNS FROM students LIKE 'reg_no'");
        if ($checkRegNo && $checkRegNo->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN reg_no VARCHAR(20) NULL AFTER id");
        }
        $checkOldRegNo = $conn->query("SHOW COLUMNS FROM students LIKE 'old_reg_no'");
        if ($checkOldRegNo && $checkOldRegNo->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN old_reg_no VARCHAR(30) NULL AFTER reg_no");
        }
        $checkPhoto = $conn->query("SHOW COLUMNS FROM students LIKE 'photo'");
        if ($checkPhoto && $checkPhoto->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN photo VARCHAR(255) NULL");
        }
        $checkTestPaper = $conn->query("SHOW COLUMNS FROM students LIKE 'admission_test_paper'");
        if ($checkTestPaper && $checkTestPaper->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN admission_test_paper VARCHAR(255) NULL AFTER photo");
        }
        
        $checkDiscount = $conn->query("SHOW COLUMNS FROM students LIKE 'monthly_discount'");
        if ($checkDiscount && $checkDiscount->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN monthly_discount DECIMAL(10,2) DEFAULT 0.00 AFTER scholar_mode");
        }
        
        $checkBaseFee = $conn->query("SHOW COLUMNS FROM students LIKE 'base_fee'");
        if ($checkBaseFee && $checkBaseFee->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN base_fee DECIMAL(10,2) DEFAULT 0.00 AFTER monthly_discount");
            $conn->query("ALTER TABLE students ADD COLUMN last_billed_date DATE NULL AFTER base_fee");
        }

        // 4b. Add recurring addons and daily expenses tables
        $conn->query("CREATE TABLE IF NOT EXISTS student_addons (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            addon_name VARCHAR(100) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $conn->query("CREATE TABLE IF NOT EXISTS student_expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            item_name VARCHAR(255) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            expense_date DATE NOT NULL,
            status ENUM('unbilled', 'billed') DEFAULT 'unbilled',
            billed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        
        // 5. Add student personal/demographic fields
        $checkDob = $conn->query("SHOW COLUMNS FROM students LIKE 'dob'");
        if ($checkDob && $checkDob->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN dob DATE NULL");
            $conn->query("ALTER TABLE students ADD COLUMN gender ENUM('Male','Female','Other') NULL");
            $conn->query("ALTER TABLE students ADD COLUMN home_address TEXT NULL");
            $conn->query("ALTER TABLE students ADD COLUMN city VARCHAR(100) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN state VARCHAR(100) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN zip_code VARCHAR(10) NULL");
        }

        $checkStatusCol = $conn->query("SHOW COLUMNS FROM students LIKE 'status'");
        if ($checkStatusCol && $checkStatusCol->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN status ENUM('active','inactive') DEFAULT 'active' AFTER scholar_mode");
        }
        
        // 6. Add guardian/emergency/medical fields
        $checkGuardianRel = $conn->query("SHOW COLUMNS FROM students LIKE 'guardian_relationship'");
        if ($checkGuardianRel && $checkGuardianRel->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN guardian_relationship VARCHAR(50) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN guardian_email VARCHAR(150) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN guardian_address TEXT NULL");
            
            $conn->query("ALTER TABLE students ADD COLUMN emergency_contact_name VARCHAR(150) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN emergency_relationship VARCHAR(50) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN emergency_phone VARCHAR(20) NULL");
            
            $conn->query("ALTER TABLE students ADD COLUMN has_allergies TINYINT(1) DEFAULT 0");
            $conn->query("ALTER TABLE students ADD COLUMN allergies_detail TEXT NULL");
            $conn->query("ALTER TABLE students ADD COLUMN has_medical_condition TINYINT(1) DEFAULT 0");
            $conn->query("ALTER TABLE students ADD COLUMN medical_condition_detail TEXT NULL");
            $conn->query("ALTER TABLE students ADD COLUMN physician_name VARCHAR(150) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN physician_phone VARCHAR(20) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN insurance_provider VARCHAR(100) NULL");
            $conn->query("ALTER TABLE students ADD COLUMN insurance_policy VARCHAR(100) NULL");
        }

        // 7. Site Settings Table
        $checkSettings = $conn->query("SHOW TABLES LIKE 'site_settings'");
        if ($checkSettings && $checkSettings->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS site_settings (
                setting_key VARCHAR(100) PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Seed default fee settings
            $conn->query("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES 
                ('fee_day_scholar', '3000'),
                ('fee_hostler', '5000')
            ");
        }
        
        // 7. Expand admissions table with full offline form fields
        $checkAdmDob = $conn->query("SHOW COLUMNS FROM admissions LIKE 'city'");
        if ($checkAdmDob && $checkAdmDob->num_rows == 0) {
            $conn->query("ALTER TABLE admissions ADD COLUMN city VARCHAR(100) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN state VARCHAR(100) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN zip_code VARCHAR(10) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN guardian_relationship VARCHAR(50) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN guardian_address TEXT NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN emergency_contact_name VARCHAR(150) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN emergency_relationship VARCHAR(50) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN emergency_phone VARCHAR(20) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN has_allergies TINYINT(1) DEFAULT 0");
            $conn->query("ALTER TABLE admissions ADD COLUMN allergies_detail TEXT NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN has_medical_condition TINYINT(1) DEFAULT 0");
            $conn->query("ALTER TABLE admissions ADD COLUMN medical_condition_detail TEXT NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN physician_name VARCHAR(150) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN physician_phone VARCHAR(20) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN insurance_provider VARCHAR(150) NULL");
            $conn->query("ALTER TABLE admissions ADD COLUMN insurance_policy VARCHAR(100) NULL");
        }
        
        // 8. Required Documents tracking schemas
        $checkDocs = $conn->query("SHOW TABLES LIKE 'document_types'");
        if ($checkDocs && $checkDocs->num_rows == 0) {
            // Create document_types table
            $conn->query("CREATE TABLE IF NOT EXISTS document_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                is_required TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Create student_documents table
            $conn->query("CREATE TABLE IF NOT EXISTS student_documents (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                document_type_id INT NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
                uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX(student_id),
                INDEX(document_type_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            
            // Seed some default document types
            $conn->query("INSERT INTO document_types (name, is_required) VALUES ('Aadhar Card', 1), ('Transfer Certificate (TC)', 1), ('Birth Certificate', 1), ('Previous Year Marksheet', 0)");
        }
        
        // 9. Teacher Management System
        $checkTeachers = $conn->query("SHOW TABLES LIKE 'teachers'");
        if ($checkTeachers && $checkTeachers->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS teachers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                email VARCHAR(150) UNIQUE NOT NULL,
                phone VARCHAR(20) DEFAULT NULL,
                department VARCHAR(100) DEFAULT NULL,
                designation VARCHAR(100) DEFAULT NULL,
                join_date DATE NULL,
                salary DECIMAL(10,2) DEFAULT 0.00,
                photo VARCHAR(255) NULL,
                status ENUM('active', 'inactive') DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }
            
        $checkTeacherExpenses = $conn->query("SHOW TABLES LIKE 'teacher_expenses'");
        if ($checkTeacherExpenses && $checkTeacherExpenses->num_rows == 0) {
            $conn->query("
                CREATE TABLE teacher_expenses (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    teacher_id INT NOT NULL,
                    invoice_id INT NULL,
                    expense_type VARCHAR(150) NOT NULL,
                    amount DECIMAL(10,2) NOT NULL,
                    expense_date DATE NOT NULL,
                    description TEXT,
                    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } else {
            // Check if invoice_id column exists
            $checkCol = $conn->query("SHOW COLUMNS FROM teacher_expenses LIKE 'invoice_id'");
            if ($checkCol && $checkCol->num_rows == 0) {
                $conn->query("ALTER TABLE teacher_expenses ADD COLUMN invoice_id INT NULL AFTER teacher_id");
            }
        }
        
        $checkTeacherInvoices = $conn->query("SHOW TABLES LIKE 'teacher_invoices'");
        if ($checkTeacherInvoices && $checkTeacherInvoices->num_rows == 0) {
            $conn->query("CREATE TABLE teacher_invoices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                teacher_id INT NOT NULL,
                invoice_number VARCHAR(50) UNIQUE NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                month_for VARCHAR(20) NULL,
                issue_date DATE NOT NULL,
                due_date DATE NULL,
                status ENUM('unpaid', 'paid') DEFAULT 'unpaid',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }
        
        // Check and add paid_amount column to teacher_invoices
        $checkPaidAmt = $conn->query("SHOW COLUMNS FROM teacher_invoices LIKE 'paid_amount'");
        if ($checkPaidAmt && $checkPaidAmt->num_rows == 0) {
            $conn->query("ALTER TABLE teacher_invoices ADD COLUMN paid_amount DECIMAL(10,2) DEFAULT 0.00 AFTER amount");
        }

        // 10. YouTube Videos & Gallery Tables
        $conn->query("CREATE TABLE IF NOT EXISTS youtube_videos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            video_url VARCHAR(500) NOT NULL,
            youtube_id VARCHAR(100) NOT NULL,
            thumbnail_url VARCHAR(500) DEFAULT NULL,
            category VARCHAR(100) DEFAULT 'Campus Life',
            description TEXT DEFAULT NULL,
            status TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $conn->query("CREATE TABLE IF NOT EXISTS gallery (
            id INT AUTO_INCREMENT PRIMARY KEY,
            image_path VARCHAR(255) NOT NULL,
            caption VARCHAR(255) NOT NULL,
            category VARCHAR(100) DEFAULT 'General',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $checkGalCat = $conn->query("SHOW COLUMNS FROM gallery LIKE 'category'");
        if ($checkGalCat && $checkGalCat->num_rows == 0) {
            $conn->query("ALTER TABLE gallery ADD COLUMN category VARCHAR(100) DEFAULT 'General' AFTER caption");
        }

        // 11. Security Amount, Registration Fee, Admission Fee columns for students
        $checkSecurity = $conn->query("SHOW COLUMNS FROM students LIKE 'security_amount'");
        if ($checkSecurity && $checkSecurity->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN security_amount DECIMAL(10,2) DEFAULT 0.00 AFTER base_fee");
        }
        $checkRegFee = $conn->query("SHOW COLUMNS FROM students LIKE 'registration_fee'");
        if ($checkRegFee && $checkRegFee->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN registration_fee DECIMAL(10,2) DEFAULT 0.00 AFTER security_amount");
        }
        $checkAdmFee = $conn->query("SHOW COLUMNS FROM students LIKE 'admission_fee'");
        if ($checkAdmFee && $checkAdmFee->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN admission_fee DECIMAL(10,2) DEFAULT 0.00 AFTER registration_fee");
        }
        $checkAdvFee = $conn->query("SHOW COLUMNS FROM students LIKE 'advance_amount'");
        if ($checkAdvFee && $checkAdvFee->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN advance_amount DECIMAL(10,2) DEFAULT 0.00 AFTER admission_fee");
        }

        // Create in-built portal notifications table
        $conn->query("
            CREATE TABLE IF NOT EXISTS portal_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                parent_id INT NULL,
                student_id INT NULL,
                type VARCHAR(50) NOT NULL DEFAULT 'notice',
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                icon VARCHAR(50) DEFAULT 'fa-bell',
                target_url VARCHAR(255) NOT NULL,
                badge_color VARCHAR(30) DEFAULT '#4f46e5',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_parent (parent_id),
                INDEX idx_type (type),
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        // Create notification read tracking table
        $conn->query("
            CREATE TABLE IF NOT EXISTS notification_reads (
                id INT AUTO_INCREMENT PRIMARY KEY,
                notification_id INT NOT NULL,
                parent_id INT NOT NULL,
                read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_user_read (notification_id, parent_id),
                INDEX idx_parent_read (parent_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        // Auto-seed Firebase Service Account into settings table if file exists
        $saFile = __DIR__ . '/service-account.json';
        if (file_exists($saFile)) {
            $checkSaSetting = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key = 'firebase_service_account_json'");
            if (!$checkSaSetting || $checkSaSetting->num_rows == 0 || empty($checkSaSetting->fetch_assoc()['setting_value'])) {
                $rawSa = file_get_contents($saFile);
                if (!empty($rawSa)) {
                    $escSa = $conn->real_escape_string($rawSa);
                    $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('firebase_service_account_json', '$escSa') ON DUPLICATE KEY UPDATE setting_value = '$escSa'");
                }
            }
        }

        // 13. Ensure schools (Entrance Coaching Programs) table exists with full management fields
        $conn->query("CREATE TABLE IF NOT EXISTS schools (
            id INT AUTO_INCREMENT PRIMARY KEY,
            school_name VARCHAR(150) NOT NULL,
            description VARCHAR(255) NULL,
            icon VARCHAR(50) DEFAULT 'fas fa-graduation-cap',
            badge_text VARCHAR(50) NULL,
            sort_order INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $checkSchoolDesc = $conn->query("SHOW COLUMNS FROM schools LIKE 'description'");
        if ($checkSchoolDesc && $checkSchoolDesc->num_rows == 0) {
            $conn->query("ALTER TABLE schools ADD COLUMN description VARCHAR(255) NULL AFTER school_name");
        }
        $checkSchoolIcon = $conn->query("SHOW COLUMNS FROM schools LIKE 'icon'");
        if ($checkSchoolIcon && $checkSchoolIcon->num_rows == 0) {
            $conn->query("ALTER TABLE schools ADD COLUMN icon VARCHAR(50) DEFAULT 'fas fa-graduation-cap' AFTER description");
        }
        $checkSchoolBadge = $conn->query("SHOW COLUMNS FROM schools LIKE 'badge_text'");
        if ($checkSchoolBadge && $checkSchoolBadge->num_rows == 0) {
            $conn->query("ALTER TABLE schools ADD COLUMN badge_text VARCHAR(50) NULL AFTER icon");
        }
        $checkSchoolSort = $conn->query("SHOW COLUMNS FROM schools LIKE 'sort_order'");
        $checkSchoolActive = $conn->query("SHOW COLUMNS FROM schools LIKE 'is_active'");
        if ($checkSchoolActive && $checkSchoolActive->num_rows == 0) {
            $conn->query("ALTER TABLE schools ADD COLUMN is_active TINYINT(1) DEFAULT 1 AFTER sort_order");
        }
        // Update any empty or NULL descriptions to default batch tag
        $conn->query("UPDATE schools SET description = 'Class 6 / Entrance Batch' WHERE description IS NULL OR TRIM(description) = ''");

        // Seed default coaching programs if table is empty
        $countSchools = $conn->query("SELECT COUNT(*) as c FROM schools");
        if ($countSchools && (int)$countSchools->fetch_assoc()['c'] == 0) {
            $default_programs = [
                ["Netarhat Residential", "Class 6 Entrance Batch", "fas fa-graduation-cap", "State Premier", 1],
                ["Sainik School (AISSEE)", "All India Sainik School", "fas fa-shield-alt", "National Merit", 2],
                ["Navodaya Vidyalaya", "JNVST Entrance Batch", "fas fa-award", "Top Selection", 3],
                ["Simultala Residential", "State Merit Batch", "fas fa-book-reader", "Merit Program", 4],
                ["BHU CHS Entrance", "Banaras Hindu University", "fas fa-university", "Central School", 5],
                ["Rashtriya Military School", "RMS Entrance Batch", "fas fa-medal", "Defense Wings", 6]
            ];
            $p_stmt = $conn->prepare("INSERT INTO schools (school_name, description, icon, badge_text, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            foreach ($default_programs as $dp) {
                $p_stmt->bind_param("ssssi", $dp[0], $dp[1], $dp[2], $dp[3], $dp[4]);
                $p_stmt->execute();
            }
        }

        // Keep settings and site_settings synchronized
        $syncRes = $conn->query("SELECT setting_key, setting_value FROM settings");
        if ($syncRes) {
            while ($sRow = $syncRes->fetch_assoc()) {
                $sKey = $conn->real_escape_string($sRow['setting_key']);
                $sVal = $conn->real_escape_string($sRow['setting_value'] ?? '');
                $conn->query("INSERT INTO site_settings (setting_key, setting_value) VALUES ('$sKey', '$sVal') ON DUPLICATE KEY UPDATE setting_value = '$sVal'");
            }
        }
        
        // Ensure inquiries table has full contact query and attachment fields
        $checkInqEmail = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'email'");
        if ($checkInqEmail && $checkInqEmail->num_rows == 0) {
            $conn->query("ALTER TABLE inquiries ADD COLUMN email VARCHAR(150) NULL AFTER parent_phone");
        }
        $checkInqSub = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'subject'");
        if ($checkInqSub && $checkInqSub->num_rows == 0) {
            $conn->query("ALTER TABLE inquiries ADD COLUMN subject VARCHAR(255) NULL AFTER target_exam");
        }
        $checkInqMsg = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'message'");
        if ($checkInqMsg && $checkInqMsg->num_rows == 0) {
            $conn->query("ALTER TABLE inquiries ADD COLUMN message TEXT NULL AFTER subject");
        }
        $checkInqAttach = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'attachment'");
        if ($checkInqAttach && $checkInqAttach->num_rows == 0) {
            $conn->query("ALTER TABLE inquiries ADD COLUMN attachment VARCHAR(255) NULL AFTER message");
        }
        $checkInqType = $conn->query("SHOW COLUMNS FROM inquiries LIKE 'inquiry_type'");
        if ($checkInqType && $checkInqType->num_rows == 0) {
            $conn->query("ALTER TABLE inquiries ADD COLUMN inquiry_type VARCHAR(100) DEFAULT 'General' AFTER attachment");
        }

        // 14. Academic Syllabus Cards Table & Auto-Seeding
        $conn->query("CREATE TABLE IF NOT EXISTS syllabus_cards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            group_key VARCHAR(20) NOT NULL UNIQUE,
            title VARCHAR(150) NOT NULL,
            subtitle VARCHAR(255) NULL,
            badge_text VARCHAR(50) DEFAULT 'Syllabus',
            icon VARCHAR(50) DEFAULT 'fas fa-book',
            accent_color VARCHAR(30) DEFAULT '#2563eb',
            overview TEXT NULL,
            subjects_json LONGTEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $countSyllabus = $conn->query("SELECT COUNT(*) as c FROM syllabus_cards");
        if ($countSyllabus && (int)$countSyllabus->fetch_assoc()['c'] == 0) {
            $grpA_subjects = [
                ["subject_name" => "Primary Arithmetic & Mathematics", "icon" => "fas fa-calculator", "topics" => ["Number System, Place Value & Expansion", "Basic Operations: Addition, Subtraction, Multiplication & Division", "Fractional Numbers & Decimal Notation", "LCM & HCF Essentials", "Basic Geometry: Lines, Angles, Shapes & Perimeter"]],
                ["subject_name" => "Mental Ability & Visual Reasoning", "icon" => "fas fa-brain", "topics" => ["Figure Matching & Odd-One-Out", "Pattern Completion & Series Continuation", "Analogy & Spatial Visualization", "Embedded Figures & Mirror Images"]],
                ["subject_name" => "Hindi & English Language Skills", "icon" => "fas fa-font", "topics" => ["Unseen Passages & Comprehension (अपठित गद्यांश)", "Vyakaran: Sangya, Sarvanam, Kriya, Visheshan", "Synonyms & Antonyms (पर्यायवाची व विलोम)", "Basic English Vocabulary & Spellings"]],
                ["subject_name" => "General Awareness & EVS", "icon" => "fas fa-globe-asia", "topics" => ["Our Environment, Plants & Animals", "Human Body, Health & Hygiene", "Basic Geography, Seasons & Directions", "Notable Personalities & National Symbols"]]
            ];

            $grpB_subjects = [
                ["subject_name" => "Advanced Arithmetic & Quantitative Aptitude", "icon" => "fas fa-square-root-variable", "topics" => ["Factors, Multiples & Prime Factorization", "Fractions, Decimals & Simplification (BODMAS)", "Unitary Method, Ratio & Proportion", "Percentage, Profit & Loss", "Simple Interest & Average Calculation", "Area, Perimeter & Volume of Basic Solids"]],
                ["subject_name" => "Logical & Analytical Reasoning", "icon" => "fas fa-puzzle-piece", "topics" => ["Coding-Decoding & Alphabet Series", "Direction Sense & Blood Relations", "Ranking & Seating Arrangement", "Figure Matrix, Folding & Paper Cutting"]],
                ["subject_name" => "Comprehensive Hindi & English Grammar", "icon" => "fas fa-book-open-reader", "topics" => ["Complex Passage Comprehension & Inference", "Hindi Vyakaran: Sandhi, Samas, Muhavare, Lokoktiyan", "English Grammar: Tenses, Prepositions, Articles, Parts of Speech", "Idioms, One-word Substitutions & Correct Usage"]],
                ["subject_name" => "General Science & Social Studies", "icon" => "fas fa-atom", "topics" => ["Matter, Force, Energy & Work", "Solar System, Earth & Natural Phenomena", "Indian History Essentials & Freedom Movement", "Indian Constitution & Basic Civics"]]
            ];

            $grpC_subjects = [
                ["subject_name" => "AISSEE & RMS Standard Mathematics", "icon" => "fas fa-calculator", "topics" => ["Square Roots & Cube Roots", "Exponents, Powers & Algebraic Expressions", "Ratio, Proportion, Speed, Time & Distance", "Work & Time Problems", "Compound Interest & Profit-Loss Applications", "Coordinate Geometry & Mensuration (2D/3D Surface Area & Volume)"]],
                ["subject_name" => "Intelligence & Logical Aptitude", "icon" => "fas fa-lightbulb", "topics" => ["Mathematical Reasoning & Syllogism", "Classification, Venn Diagrams & Logical Sequences", "Data Sufficiency & Analytical Puzzles", "Non-Verbal Cube & Dice Reasoning"]],
                ["subject_name" => "English Language & Grammar Mastery", "icon" => "fas fa-language", "topics" => ["Active/Passive Voice & Direct/Indirect Speech", "Subject-Verb Agreement & Error Spotting", "Reading Comprehension & Critical Passages", "Vocabulary: Synonyms, Antonyms, Analogies & Phrasal Verbs"]],
                ["subject_name" => "General Knowledge, Science & Defense Studies", "icon" => "fas fa-shield-halved", "topics" => ["Indian Armed Forces, Ranks & Defense History", "Physics & Chemistry Fundamentals", "Biological Sciences & Ecosystems", "Static GK, International Organizations & Current Affairs"]]
            ];

            $grpD_subjects = [
                ["subject_name" => "Netarhat Dual-Pattern Mathematics (Obj + Subj)", "icon" => "fas fa-pen-ruler", "topics" => ["Subjective Step-by-Step Problem Solving", "Number Theory, Divisibility Rules & Remainder Theorem", "Commercial Mathematics & Financial Arithmetic", "Advanced Mensuration & Geometric Proofs", "Algebraic Equations & Problem Modeling"]],
                ["subject_name" => "Advanced Mental Ability & Mental Math", "icon" => "fas fa-head-side-brain", "topics" => ["Speed Math & Mental Calculation Drills", "Complex Pattern Recognition & Number Puzzles", "Logical Deduction & Assertion-Reasoning", "Spatial Reasoning & Diagrammatic Logic"]],
                ["subject_name" => "Hindi Sahitya & Vyakaran (नेतरहाट विशेष)", "icon" => "fas fa-feather-pointed", "topics" => ["Hindi Vyakaran: Chhand, Rasa, Alankar Basics", "Subjective Nibandh Lekhan (निबंध लेखन)", "Patra Lekhan (पत्र लेखन) & Precise Writing", "Hindi Literature, Authors & Classic Works"]],
                ["subject_name" => "General Science & Bihar Special Studies", "icon" => "fas fa-flask-vial", "topics" => ["Physics, Chemistry & Biology Concept Deep Dive", "Bihar History, Geography, Culture & Heritage", "Environmental Science & Sustainability", "Current Scientific Innovations & National Affairs"]]
            ];

            $default_syllabus = [
                [
                    "group_key" => "Group A",
                    "title" => "Group A - Primary Foundation",
                    "subtitle" => "Class 3rd & 4th Entrance Prep",
                    "badge_text" => "Foundation Batch",
                    "icon" => "fas fa-cubes",
                    "accent_color" => "#2563eb",
                    "overview" => "Comprehensive foundational coaching designed for young scholars preparing for Netarhat & Sainik School junior entrance exams.",
                    "subjects_json" => json_encode($grpA_subjects, JSON_UNESCAPED_UNICODE)
                ],
                [
                    "group_key" => "Group B",
                    "title" => "Group B - Middle Competitive",
                    "subtitle" => "Class 5th & 6th Entrance Special",
                    "badge_text" => "Standard Merit",
                    "icon" => "fas fa-microscope",
                    "accent_color" => "#059669",
                    "overview" => "Core academic syllabus focused on high-scoring entrance tests for JNVST Navodaya Vidyalaya, Sainik School AISSEE, and Simultala.",
                    "subjects_json" => json_encode($grpB_subjects, JSON_UNESCAPED_UNICODE)
                ],
                [
                    "group_key" => "Group C",
                    "title" => "Group C - Sainik & RMS Entrance",
                    "subtitle" => "All India Sainik & Military School",
                    "badge_text" => "Defense Wing",
                    "icon" => "fas fa-shield-alt",
                    "accent_color" => "#7c3aed",
                    "overview" => "Specialized test syllabus for All India Sainik School Entrance Examination (AISSEE) and Rashtriya Military School (RMS).",
                    "subjects_json" => json_encode($grpC_subjects, JSON_UNESCAPED_UNICODE)
                ],
                [
                    "group_key" => "Group D",
                    "title" => "Group D - Netarhat & Simultala Special",
                    "subtitle" => "State Residential Premier Merit",
                    "badge_text" => "Super Merit Batch",
                    "icon" => "fas fa-crown",
                    "accent_color" => "#d97706",
                    "overview" => "Advanced subjective and objective dual-pattern syllabus tailored for Netarhat Residential School & Simultala Awasiya Vidyalaya entrance.",
                    "subjects_json" => json_encode($grpD_subjects, JSON_UNESCAPED_UNICODE)
                ]
            ];

            $s_stmt = $conn->prepare("INSERT INTO syllabus_cards (group_key, title, subtitle, badge_text, icon, accent_color, overview, subjects_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($default_syllabus as $ds) {
                $s_stmt->bind_param("ssssssss", $ds['group_key'], $ds['title'], $ds['subtitle'], $ds['badge_text'], $ds['icon'], $ds['accent_color'], $ds['overview'], $ds['subjects_json']);
                $s_stmt->execute();
            }
        }

        // 15. Ensure all existing and future student and admission names are converted to UPPERCASE
        $conn->query("UPDATE students SET name = UPPER(TRIM(name)) WHERE name IS NOT NULL AND name != UPPER(TRIM(name))");
        $conn->query("UPDATE admissions SET student_name = UPPER(TRIM(student_name)) WHERE student_name IS NOT NULL AND student_name != UPPER(TRIM(student_name))");

        // 16. Ensure fees_generated has invoice_no column and all records have format INV<YY><MM><XXXX> (e.g. INV26090001)
        $checkInvNo = $conn->query("SHOW COLUMNS FROM fees_generated LIKE 'invoice_no'");
        if ($checkInvNo && $checkInvNo->num_rows == 0) {
            $conn->query("ALTER TABLE fees_generated ADD COLUMN invoice_no VARCHAR(50) NULL AFTER id");
            $conn->query("ALTER TABLE fees_generated ADD INDEX idx_invoice_no (invoice_no)");
        }
        $unnum_res = $conn->query("SELECT id, billing_date FROM fees_generated WHERE invoice_no IS NULL OR invoice_no = '' OR invoice_no LIKE 'ABSS%' ORDER BY id ASC");
        if ($unnum_res && $unnum_res->num_rows > 0) {
            while ($un = $unnum_res->fetch_assoc()) {
                $ym = date('ym', strtotime(!empty($un['billing_date']) ? $un['billing_date'] : date('Y-m-d')));
                $inv_seq = str_pad($un['id'], 4, '0', STR_PAD_LEFT);
                $new_inv = 'INV' . $ym . $inv_seq;
                $conn->query("UPDATE fees_generated SET invoice_no = '$new_inv' WHERE id = " . (int)$un['id']);
            }
        }

        // 17. One-Time Production Dues Reconciler & Inactive Student Sync (v4 Clean Remarks)
        $chkDuesClean = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'dues_cleanup_20260930_v4'");
        if (!$chkDuesClean || $chkDuesClean->num_rows == 0) {
            // Set inactive students
            $inactive_ids = [7, 8, 18, 19, 24, 32, 37, 41];
            $conn->query("UPDATE students SET status = 'inactive' WHERE id IN (" . implode(',', $inactive_ids) . ")");

            // Restore exact dump balance for all active bills (net of previous payments)
            $active_bill_balances = [
                31  => 15410.00, // Sudrashan Kumar
                42  => 8370.00,  // Yuvraj Kumar
                105 => 7500.00,  // RUPALI KUMARI
                104 => 7300.00,  // RADHIKA KUMARI
                40  => 6024.00,  // Neha Kumari
                41  => 6000.00,  // Anshu Kumar
                83  => 4775.00,  // Suraj Kumar
                79  => 4662.00,  // Satyam Kumar (verified balance)
                90  => 4530.00,  // Khushi Priya
                47  => 4105.00,  // Raushani Kumari
                72  => 4036.00,  // SASHIKANT KUMAR
                68  => 3122.00,  // HARSH KUMAR
                53  => 2710.00,  // Ayush Raj
                48  => 2100.00,  // Saloni Kumari
                106 => 1250.00,  // VIRAJ KUMAR
                44  => 1148.00,  // Kunal Kumar
                45  => 1100.00,  // HIMANSHU KUMAR
                58  => 1012.00,  // Pari Kumari
                38  => 620.00,   // Newton Raj
                101 => 250.00,   // Sashi Kumar
                67  => 46.00,    // Haipi Kumar
                98  => 20.00,    // Aditya Chandan
                99  => 20.00,    // SAGAR KUMAR
                100 => 20.00     // Rishi Kumar
            ];

            foreach ($active_bill_balances as $b_id => $b_amt) {
                $conn->query("UPDATE fees_generated SET amount = $b_amt, status = 'unpaid' WHERE id = $b_id");
            }

            // Restore clean original remarks without duplicates
            $clean_remarks = [
                79 => "Manual Bill. Tution Fee [May 2026]: ₹1,750.00 | Tution Fee [June 2026]: ₹3,500.00 | Tution Fee [July 2026]: ₹3,500.00 | Tution Fee [August 2026]: ₹3,500.00 | Medicine (Expense): ₹292.00 | Payment received on 2026-08-25 (-₹4,900.00) (Rcpt #49) | Hostler Fee: ₹3,500.00 (September 2026) | Payment received on 2026-08-30 (-₹3,250.00) (Rcpt #56) | Medicine (Expense): ₹20.00 | Hindusthan Olympiad-2026 (Expense): ₹250.00 | Payment received on 2026-09-21 (-₹3,500.00) (Rcpt #89)",
                41 => "Manual Bill. Tution Fee [July 2026]: ₹2,100.00 | Tution Fee [August 2026]: ₹3,000.00 | Payment received on 2026-08-06 (-₹2,000.00) | Hostler Fee: ₹3,000.00 (September 2026) | Fee rebate/waiver on 2026-07-25 (-₹100.00) (Rebate #6)",
                44 => "Manual Bill. Tution Fee [July 2026]: ₹1,100.00 | Tution Fee [August 2026]: ₹3,500.00 | Payment received on 2026-08-08 (-₹3,500.00) | Medicine (Expense): ₹48.00 | Hostler Fee: ₹3,500.00 (September 2026) | Partial payment of ₹3,500.00 on 2026-09-09 (Rcpt #72)",
                45 => "Manual Bill. Tution Fee [July 2026]: ₹1,100.00 | Tution Fee [August 2026]: ₹3,000.00 | Payment received on 2026-08-08 (-₹3,000.00) | Hostler Fee: ₹3,000.00 (September 2026) | Partial payment of ₹3,000.00 on 2026-09-07 (Rcpt #73)",
                53 => "Manual Bill. Tution Fee [July 2026]: ₹1,665.00 | Tution Fee [August 2026]: ₹3,500.00 | Payment received on 2026-08-15 (-₹3,100.00) | Medicine + Pen + Copy (Expense): ₹210.00 | Hostler Fee: ₹3,500.00 (September 2026) | Partial payment of ₹3,000.00 on 2026-09-08 (Rcpt #75) | Medicine (Expense): ₹20.00 | Fee rebate/waiver on 2026-09-21 (-₹85.00) (Rebate #4)",
                70 => "Manual Bill. Tution Fee [August 2026]: ₹1,000.00 | Registration Fee [August 2026]: ₹500.00",
                83 => "Manual Bill. Tution Fee [July 2026]: ₹1,350.00 | Tution Fee [August 2026]: ₹3,200.00 | Hostler Fee: ₹3,200.00 (September 2026) | Medicine+pen (Expense): ₹225.00 | | Payment received on 2026-09-05 (-₹3,100.00) | Payment received on 2026-09-05 (-₹100.00) (Rcpt #88)",
                87 => "Daily Expense. Internet + Medicine + Pen (Expense): ₹270.00 | Hostler Fee: ₹3,000.00 (September 2026) | Payment received on 2026-09-02 (-₹270.00)",
                88 => "Daily Expense. Medicine (Expense): ₹50.00 | Hostler Fee: ₹3,000.00 (September 2026) | Payment received on 2026-09-02 (-₹50.00)"
            ];
            foreach ($clean_remarks as $cbid => $cbrem) {
                $conn->query("UPDATE fees_generated SET remark = '" . $conn->real_escape_string($cbrem) . "' WHERE id = $cbid");
            }

            // Update Kishu Raj Bill #103 with gateway (₹4,100) and cash (₹4,000) deductions
            $kishu_rem = "Manual Bill. Tution Fee [October 2026]: ₹3,000.00 | Reg. Fees [October 2026]: ₹1,100.00 | Security/Caution Money [September 2026]: ₹5,000.00 | Payment received via Online (Razorpay: pay_Th1TtqbEZsZeaz) on 2026-09-27 (-₹4,100.00) (Rcpt #95) | Payment received via Cash on 2026-09-30 (-₹2,000.00) (Rcpt #98) | Payment received via Cash on 2026-09-30 (-₹1,000.00) (Rcpt #99) | Payment received via Cash on 2026-09-30 (-₹1,000.00) (Rcpt #100)";
            $conn->query("UPDATE fees_generated SET amount = 1000.00, status = 'unpaid', remark = '" . $conn->real_escape_string($kishu_rem) . "' WHERE id = 103");
            $conn->query("UPDATE fees_generated SET amount = 0.00, status = 'paid' WHERE id IN (95, 107)");

            // Clean any 0-balance unpaid bills
            $conn->query("UPDATE fees_generated SET status = 'paid' WHERE amount <= 0 AND status = 'unpaid'");

            // Record migration done
            $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('dues_cleanup_20260930_v4', '1') ON DUPLICATE KEY UPDATE setting_value = '1'");
        }

        // 18. Ensure counselors table exists & initialize default counselor & module settings
        $conn->query("CREATE TABLE IF NOT EXISTS counselors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            phone VARCHAR(20) NOT NULL,
            password VARCHAR(255) NOT NULL,
            designation VARCHAR(100) DEFAULT 'Admission Counselor',
            permissions TEXT DEFAULT NULL,
            status ENUM('active','inactive') DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_email (email),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Ensure default counselor permissions setting exists in settings table
        $chkCounselorPerm = $conn->query("SELECT setting_value FROM settings WHERE setting_key = 'counselor_default_modules'");
        if (!$chkCounselorPerm || $chkCounselorPerm->num_rows == 0) {
            $default_modules = json_encode(['inquiries', 'admissions', 'students', 'visitors', 'tickets', 'notices']);
            $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('counselor_default_modules', '$default_modules')");
        }

        // Seed a default counselor if none exist
        $chkCounselorCount = $conn->query("SELECT COUNT(*) as cnt FROM counselors");
        if ($chkCounselorCount) {
            $c_cnt = (int)($chkCounselorCount->fetch_assoc()['cnt'] ?? 0);
            if ($c_cnt === 0) {
                $c_name = 'Primary Counselor';
                $c_email = 'counselor@abss.com';
                $c_phone = '9876543210';
                $c_pass = password_hash('counselor123', PASSWORD_DEFAULT);
                $c_desig = 'Senior Admission Counselor';
                $c_perms = json_encode(['inquiries', 'admissions', 'students', 'visitors', 'tickets', 'notices']);
                $c_stmt = $conn->prepare("INSERT INTO counselors (name, email, phone, password, designation, permissions, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                if ($c_stmt) {
                    $c_stmt->bind_param("ssssss", $c_name, $c_email, $c_phone, $c_pass, $c_desig, $c_perms);
                    $c_stmt->execute();
                    $c_stmt->close();
                }
            }
        }

                // 19. Student Call Logs & Follow-up Calling System Table
        $conn->query("CREATE TABLE IF NOT EXISTS student_call_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            caller_type VARCHAR(50) DEFAULT 'counselor',
            caller_id INT DEFAULT NULL,
            caller_name VARCHAR(150) DEFAULT '',
            phone_dialed VARCHAR(50) DEFAULT '',
            call_outcome VARCHAR(100) DEFAULT 'Answered',
            call_duration VARCHAR(50) DEFAULT '',
            remark TEXT NOT NULL,
            suggestions VARCHAR(255) DEFAULT '',
            followup_date DATE DEFAULT NULL,
            followup_time VARCHAR(20) DEFAULT NULL,
            followup_status ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_student_id (student_id),
            INDEX idx_followup_date (followup_date),
            INDEX idx_caller_id (caller_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");


        // 20. IP Threat Detection & Auto-Blocking Tables
        $checkIpThreat = $conn->query("SHOW TABLES LIKE 'ip_threat_log'");
        if ($checkIpThreat && $checkIpThreat->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS ip_threat_log (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL,
                request_uri VARCHAR(500) NOT NULL,
                user_agent VARCHAR(500) DEFAULT '',
                request_method VARCHAR(10) DEFAULT 'GET',
                is_suspicious TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ip_time (ip_address, created_at),
                INDEX idx_suspicious (is_suspicious, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS ip_blocked (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL UNIQUE,
                reason VARCHAR(255) DEFAULT 'Automated: Rapid URL scanning detected',
                blocked_by ENUM('auto','admin') DEFAULT 'auto',
                admin_id INT DEFAULT NULL,
                blocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at TIMESTAMP NOT NULL DEFAULT '2026-01-01 00:00:00',
                unblocked_at TIMESTAMP NULL,
                is_active TINYINT(1) DEFAULT 1,
                unique_urls_count INT DEFAULT 0,
                INDEX idx_ip_active (ip_address, is_active),
                INDEX idx_expires (expires_at, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS ip_whitelist (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL UNIQUE,
                label VARCHAR(150) DEFAULT 'Trusted IP',
                added_by INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ip (ip_address)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('ip_firewall_migration_v1', '1') ON DUPLICATE KEY UPDATE setting_value='1'");
        }

        // 21. Add Admit Card column to students table
        $checkAdmitCard = $conn->query("SHOW COLUMNS FROM students LIKE 'admit_card'");
        if ($checkAdmitCard && $checkAdmitCard->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN admit_card VARCHAR(255) NULL AFTER admission_test_paper");
        }

        // 22. Gateway Webhook Logs Table for Zero-Drop Payment Reliability
        $checkWebhookTable = $conn->query("SHOW TABLES LIKE 'gateway_webhook_logs'");
        if ($checkWebhookTable && $checkWebhookTable->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS gateway_webhook_logs (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                event_id VARCHAR(100) NOT NULL UNIQUE,
                event_type VARCHAR(100) NOT NULL,
                payment_id VARCHAR(100) DEFAULT NULL,
                order_id VARCHAR(100) DEFAULT NULL,
                bill_id INT DEFAULT NULL,
                amount DECIMAL(10,2) NOT NULL,
                payload LONGTEXT,
                status ENUM('processed', 'ignored', 'failed') DEFAULT 'processed',
                error_message TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pay_id (payment_id),
                INDEX idx_bill_id (bill_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }

        // 23. SEO-Friendly Blog & Articles System
        $checkBlogsTable = $conn->query("SHOW TABLES LIKE 'blogs'");
        if ($checkBlogsTable && $checkBlogsTable->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS blogs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(255) NOT NULL UNIQUE,
                category VARCHAR(100) DEFAULT 'Exam Tips',
                excerpt TEXT NULL,
                content LONGTEXT NOT NULL,
                featured_image VARCHAR(255) NULL,
                image_alt VARCHAR(255) NULL,
                author_name VARCHAR(120) DEFAULT 'ABSS Editorial Team',
                reading_time INT DEFAULT 3,
                meta_title VARCHAR(255) NULL,
                meta_description VARCHAR(320) NULL,
                meta_keywords VARCHAR(255) NULL,
                status ENUM('published', 'draft') DEFAULT 'published',
                views INT DEFAULT 0,
                published_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_status_pub (status, published_at),
                INDEX idx_category (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }

        // 24. Blog Automation Standalone Panel Users
        $checkBlogUsers = $conn->query("SHOW TABLES LIKE 'blog_automation_users'");
        if ($checkBlogUsers && $checkBlogUsers->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS blog_automation_users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(100) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                full_name VARCHAR(120) DEFAULT 'Blog Automation Manager',
                last_login TIMESTAMP NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $default_user = 'blogadmin';
            $default_pass_hash = password_hash('AbssBlog@2026', PASSWORD_DEFAULT);
            $default_name = 'ABSS Blog Automation';
            $u_stmt = $conn->prepare("INSERT INTO blog_automation_users (username, password_hash, full_name) VALUES (?, ?, ?)");
            $u_stmt->bind_param("sss", $default_user, $default_pass_hash, $default_name);
            $u_stmt->execute();
            $u_stmt->close();

            $cron_key = bin2hex(random_bytes(16));
            $conn->query("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('ai_blog_cron_key', '" . $conn->real_escape_string($cron_key) . "')");
        }

        // 25. Blog Categories Table
        $checkBlogCats = $conn->query("SHOW TABLES LIKE 'blog_categories'");
        if ($checkBlogCats && $checkBlogCats->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS blog_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL UNIQUE,
                slug VARCHAR(120) NOT NULL UNIQUE,
                description VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $seed_cats = ['Exam Tips', 'Netarhat Guide', 'Sainik School', 'Navodaya Vidyalaya', 'Simultala', 'Campus News', 'Parenting & Study'];
            $c_stmt = $conn->prepare("INSERT IGNORE INTO blog_categories (name, slug) VALUES (?, ?)");
            foreach ($seed_cats as $cat_name) {
                $cat_slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($cat_name)), '-');
                $c_stmt->bind_param("ss", $cat_name, $cat_slug);
                $c_stmt->execute();
            }
            $c_stmt->close();
        }

        // 26. PYQ (Previous Year Questions) & Paid Download Orders
        $checkPyqs = $conn->query("SHOW TABLES LIKE 'pyqs'");
        if ($checkPyqs && $checkPyqs->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS pyqs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                exam_name VARCHAR(120) NOT NULL,
                exam_year INT NOT NULL,
                class_level VARCHAR(60) DEFAULT 'Class 6',
                subject VARCHAR(100) DEFAULT 'Full Paper',
                description TEXT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_size VARCHAR(40) NULL,
                is_paid TINYINT(1) DEFAULT 0,
                price DECIMAL(10,2) DEFAULT 0.00,
                downloads INT DEFAULT 0,
                status ENUM('active', 'inactive') DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_exam_year (exam_name, exam_year),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS pyq_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                pyq_id INT NOT NULL,
                buyer_name VARCHAR(120) NOT NULL,
                buyer_phone VARCHAR(20) NOT NULL,
                buyer_email VARCHAR(150) NULL,
                amount DECIMAL(10,2) NOT NULL,
                razorpay_order_id VARCHAR(120) NULL,
                razorpay_payment_id VARCHAR(120) NULL,
                download_token VARCHAR(64) NOT NULL UNIQUE,
                status ENUM('pending', 'paid', 'failed') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_token (download_token),
                INDEX idx_pyq_status (pyq_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }

        // 27. Teacher Educational Details PDF Columns
        $checkTeacherEduPdf = $conn->query("SHOW COLUMNS FROM teachers LIKE 'educational_details_pdf'");
        if ($checkTeacherEduPdf && $checkTeacherEduPdf->num_rows == 0) {
            $conn->query("ALTER TABLE teachers ADD COLUMN educational_details_pdf VARCHAR(255) NULL AFTER photo, ADD COLUMN educational_pdf_uploaded_at TIMESTAMP NULL AFTER educational_details_pdf");
        }

        // 28. Teacher Resume & Bank Passbook PDF Columns
        $checkTeacherResumePdf = $conn->query("SHOW COLUMNS FROM teachers LIKE 'resume_pdf'");
        if ($checkTeacherResumePdf && $checkTeacherResumePdf->num_rows == 0) {
            $conn->query("ALTER TABLE teachers ADD COLUMN resume_pdf VARCHAR(255) NULL AFTER educational_pdf_uploaded_at, ADD COLUMN passbook_pdf VARCHAR(255) NULL AFTER resume_pdf");
        }

        // 29. Teacher Documents Review Status & Remark Columns
        $checkTeacherDocsReview = $conn->query("SHOW COLUMNS FROM teachers LIKE 'docs_review_status'");
        if ($checkTeacherDocsReview && $checkTeacherDocsReview->num_rows == 0) {
            $conn->query("ALTER TABLE teachers ADD COLUMN docs_review_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending' AFTER passbook_pdf, ADD COLUMN docs_review_remark VARCHAR(255) NULL AFTER docs_review_status");
        }

        // 30. Weekly Student Progress, Parent Tasks & Teacher Reminder Notifications
        $checkWeeklyProgress = $conn->query("SHOW TABLES LIKE 'weekly_progress'");
        if ($checkWeeklyProgress && $checkWeeklyProgress->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS weekly_progress (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                academic_group VARCHAR(100) NULL,
                submitted_by_role ENUM('admin', 'teacher') DEFAULT 'teacher',
                submitted_by_id INT NOT NULL,
                submitted_by_name VARCHAR(120) NULL,
                week_label VARCHAR(80) NULL,
                subject_progress_json LONGTEXT NOT NULL,
                parent_task TEXT NULL,
                parent_task_completed TINYINT(1) DEFAULT 0,
                parent_task_completed_at TIMESTAMP NULL,
                parent_note VARCHAR(255) NULL,
                entry_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_student_entry (student_id, entry_date),
                INDEX idx_task_done (student_id, parent_task_completed)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS teacher_notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                teacher_id INT NOT NULL,
                title VARCHAR(200) NOT NULL,
                message TEXT NOT NULL,
                target_url VARCHAR(255) DEFAULT 'weekly_progress',
                is_read TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_teacher_read (teacher_id, is_read)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        }

        // 31. Teacher Assigned Task Highlight & Completion Reply Columns
        $checkTaskCols = $conn->query("SHOW COLUMNS FROM teacher_notifications LIKE 'is_highlighted'");
        if ($checkTaskCols && $checkTaskCols->num_rows == 0) {
            $conn->query("ALTER TABLE teacher_notifications
                ADD COLUMN is_highlighted TINYINT(1) DEFAULT 0 AFTER is_read,
                ADD COLUMN teacher_reply TEXT NULL AFTER is_highlighted,
                ADD COLUMN completed_at DATETIME NULL AFTER teacher_reply,
                ADD COLUMN assigned_by VARCHAR(100) NULL AFTER completed_at");
        }

        // 32. Multi-Tenant SaaS Control Tables & Branch/School Isolation (Imamganj = Tenant #1)
        $checkSaasTenants = $conn->query("SHOW TABLES LIKE 'saas_tenants'");
        if ($checkSaasTenants && $checkSaasTenants->num_rows == 0) {
            $conn->query("CREATE TABLE IF NOT EXISTS saas_plans (
                id INT AUTO_INCREMENT PRIMARY KEY,
                plan_name VARCHAR(80) NOT NULL,
                price_monthly DECIMAL(10,2) DEFAULT 0.00,
                price_yearly DECIMAL(10,2) DEFAULT 0.00,
                max_students INT DEFAULT 1000,
                max_staff INT DEFAULT 100,
                features_json TEXT NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS saas_tenants (
                id INT AUTO_INCREMENT PRIMARY KEY,
                school_code VARCHAR(30) NOT NULL UNIQUE,
                school_name VARCHAR(180) NOT NULL,
                branch_name VARCHAR(120) NOT NULL DEFAULT 'Main Branch',
                tagline VARCHAR(255) DEFAULT 'Strong Foundation | Competitive Preparation | Holistic Development',
                slug VARCHAR(100) NOT NULL UNIQUE,
                custom_domain VARCHAR(180) NULL,
                principal_name VARCHAR(120) DEFAULT 'Principal',
                email VARCHAR(150) NULL,
                phone VARCHAR(40) NULL,
                address VARCHAR(255) NULL,
                logo_path VARCHAR(255) NULL,
                campus_banner_path VARCHAR(255) NULL,
                primary_color VARCHAR(20) DEFAULT '#7c3aed',
                sidebar_color VARCHAR(20) DEFAULT '#161d52',
                plan_id INT NOT NULL DEFAULT 1,
                subscription_status ENUM('trial','active','suspended','expired') DEFAULT 'active',
                trial_ends_at DATE NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS tenant_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT NOT NULL DEFAULT 1,
                setting_key VARCHAR(120) NOT NULL,
                setting_value TEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_tenant_setting (tenant_id, setting_key),
                INDEX idx_tenant_id (tenant_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS academic_sessions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT NOT NULL DEFAULT 1,
                session_label VARCHAR(40) NOT NULL,
                start_date DATE NULL,
                end_date DATE NULL,
                is_current TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_tenant_session (tenant_id, is_current)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS saas_super_admins (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                username VARCHAR(80) NOT NULL UNIQUE,
                email VARCHAR(150) NULL,
                password VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $conn->query("CREATE TABLE IF NOT EXISTS hostel_allocations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tenant_id INT NOT NULL DEFAULT 1,
                student_id INT NOT NULL,
                hostel_block VARCHAR(80) DEFAULT 'Block A',
                room_no VARCHAR(40) NOT NULL,
                bed_no VARCHAR(30) NULL,
                warden_name VARCHAR(120) NULL,
                mess_plan VARCHAR(80) DEFAULT 'Standard Veg & Milk',
                status ENUM('active','vacated') DEFAULT 'active',
                assigned_at DATE NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_tenant_hostel (tenant_id, status),
                INDEX idx_student_hostel (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            // Seed Default SaaS Plans
            $p_cnt = $conn->query("SELECT COUNT(*) AS c FROM saas_plans")->fetch_assoc()['c'] ?? 0;
            if ((int)$p_cnt === 0) {
                $pro_feat = json_encode(['hostel' => true, 'competitive_prep' => true, 'online_payments' => true, 'whatsapp' => true, 'blog_cms' => true, 'pyq_store' => true, 'mobile_app' => true]);
                $growth_feat = json_encode(['hostel' => false, 'competitive_prep' => true, 'online_payments' => true, 'whatsapp' => true, 'blog_cms' => true, 'pyq_store' => false, 'mobile_app' => true]);
                $starter_feat = json_encode(['hostel' => false, 'competitive_prep' => false, 'online_payments' => false, 'whatsapp' => false, 'blog_cms' => false, 'pyq_store' => false, 'mobile_app' => false]);

                $sp = $conn->prepare("INSERT INTO saas_plans (plan_name, price_monthly, price_yearly, max_students, max_staff, features_json, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
                $plans_seed = [
                    ['Residential Pro', 2999.00, 29990.00, 5000, 250, $pro_feat],
                    ['Growth Academy', 1499.00, 14990.00, 1500, 80, $growth_feat],
                    ['Starter School', 699.00, 6990.00, 400, 30, $starter_feat],
                ];
                foreach ($plans_seed as $ps) {
                    $sp->bind_param("sddiis", $ps[0], $ps[1], $ps[2], $ps[3], $ps[4], $ps[5]);
                    $sp->execute();
                }
                $sp->close();
            }

            // Seed Tenant #1 = Existing Data Preserved as Imamganj Branch
            $t_cnt = $conn->query("SELECT COUNT(*) AS c FROM saas_tenants")->fetch_assoc()['c'] ?? 0;
            if ((int)$t_cnt === 0) {
                $conn->query("INSERT INTO saas_tenants (id, school_code, school_name, branch_name, tagline, slug, principal_name, address, logo_path, plan_id, subscription_status) VALUES (
                    1,
                    'ABSS-IMG',
                    'ABSS Foundation & Competitive Academy',
                    'Imamganj',
                    'Strong Foundation | Competitive Preparation | Holistic Development',
                    'imamganj',
                    'Suman Sir',
                    'Lok Kala Bhawan, Gewalganj, Imamganj, Gaya, Bihar 824206',
                    'assets/logo.png',
                    1,
                    'active'
                )");
            }

            // Seed Academic Sessions for Imamganj Branch (Tenant #1)
            $as_cnt = $conn->query("SELECT COUNT(*) AS c FROM academic_sessions WHERE tenant_id = 1")->fetch_assoc()['c'] ?? 0;
            if ((int)$as_cnt === 0) {
                $conn->query("INSERT INTO academic_sessions (tenant_id, session_label, start_date, end_date, is_current) VALUES
                    (1, '2026 - 27', '2026-04-01', '2027-03-31', 1),
                    (1, '2027 - 28', '2027-04-01', '2028-03-31', 0)");
            }
        }

        // Backfill tenant_id INT NOT NULL DEFAULT 1 across all tenant-scoped tables safely
        $tenant_tables = [
            'users', 'students', 'parents', 'admissions', 'attendance', 'results', 'schools',
            'syllabus_cards', 'weekly_progress', 'student_addons', 'student_expenses',
            'student_documents', 'document_types', 'student_call_logs',
            'fees_generated', 'fee_payments', 'fee_rebates', 'gateway_webhook_logs',
            'teachers', 'teacher_attendance', 'teacher_expenses', 'teacher_invoices',
            'teacher_invoice_payments', 'teacher_notifications', 'counselors',
            'notices', 'portal_notifications', 'notification_reads', 'notifications',
            'support_tickets', 'inquiries', 'gallery', 'youtube_videos',
            'blogs', 'blog_categories', 'blog_automation_users', 'pyqs', 'pyq_orders',
            'fcm_tokens', 'notification_history', 'activity_logs', 'site_visitors'
        ];
        foreach ($tenant_tables as $tbl) {
            $tbl_exists = $conn->query("SHOW TABLES LIKE '$tbl'");
            if ($tbl_exists && $tbl_exists->num_rows > 0) {
                $col_exists = $conn->query("SHOW COLUMNS FROM `$tbl` LIKE 'tenant_id'");
                if ($col_exists && $col_exists->num_rows == 0) {
                    $conn->query("ALTER TABLE `$tbl` ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD INDEX idx_tenant (tenant_id)");
                }
            }
        }

        // Enhance students with residence_type for Hostellers vs Day Scholars KPI if missing
        $chkStudRes = $conn->query("SHOW COLUMNS FROM students LIKE 'residence_type'");
        if ($chkStudRes && $chkStudRes->num_rows == 0) {
            $conn->query("ALTER TABLE students ADD COLUMN residence_type ENUM('hosteller', 'day_scholar') NOT NULL DEFAULT 'hosteller' AFTER status");
        }

        // Enhance users with full_name and email for Multi-School Principal/Admin profiles
        $chkUserFull = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
        if ($chkUserFull && $chkUserFull->num_rows == 0) {
            $conn->query("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL AFTER role");
        }
        $chkUserEmail = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
        if ($chkUserEmail && $chkUserEmail->num_rows == 0) {
            $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(150) NULL AFTER full_name");
        }

        // SaaS Registration Approval -> Demo Trial -> Hold -> Payment / Auto-Delete Lifecycle
        $chkSaasTable = $conn->query("SHOW TABLES LIKE 'saas_tenants'");
        if ($chkSaasTable && $chkSaasTable->num_rows > 0) {
            $colSub = $conn->query("SHOW COLUMNS FROM saas_tenants LIKE 'subscription_status'");
            if ($colSub && ($colSubRow = $colSub->fetch_assoc())) {
                $colType = strtolower((string)($colSubRow['Type'] ?? ''));
                if (strpos($colType, "'pending'") === false || strpos($colType, "'hold'") === false) {
                    $conn->query("ALTER TABLE saas_tenants MODIFY COLUMN subscription_status ENUM('pending','trial','active','hold','suspended','expired') DEFAULT 'pending'");
                }
            }
            $saasExtraCols = [
                'approved_at' => "ALTER TABLE saas_tenants ADD COLUMN approved_at DATETIME NULL AFTER trial_ends_at",
                'hold_started_at' => "ALTER TABLE saas_tenants ADD COLUMN hold_started_at DATE NULL AFTER approved_at",
                'paid_at' => "ALTER TABLE saas_tenants ADD COLUMN paid_at DATETIME NULL AFTER hold_started_at",
                'payment_amount' => "ALTER TABLE saas_tenants ADD COLUMN payment_amount DECIMAL(10,2) NULL AFTER paid_at",
                'payment_ref' => "ALTER TABLE saas_tenants ADD COLUMN payment_ref VARCHAR(120) NULL AFTER payment_amount",
                'school_email' => "ALTER TABLE saas_tenants ADD COLUMN school_email VARCHAR(150) NULL",
                'reg_certificate_path' => "ALTER TABLE saas_tenants ADD COLUMN reg_certificate_path VARCHAR(255) NULL",
                'school_pan_path' => "ALTER TABLE saas_tenants ADD COLUMN school_pan_path VARCHAR(255) NULL",
                'school_passbook_path' => "ALTER TABLE saas_tenants ADD COLUMN school_passbook_path VARCHAR(255) NULL",
                'school_photos_path' => "ALTER TABLE saas_tenants ADD COLUMN school_photos_path VARCHAR(255) NULL",
                'principal_designation' => "ALTER TABLE saas_tenants ADD COLUMN principal_designation VARCHAR(100) NULL",
                'principal_address' => "ALTER TABLE saas_tenants ADD COLUMN principal_address VARCHAR(255) NULL",
                'principal_mobile' => "ALTER TABLE saas_tenants ADD COLUMN principal_mobile VARCHAR(40) NULL",
                'principal_email' => "ALTER TABLE saas_tenants ADD COLUMN principal_email VARCHAR(150) NULL",
                'principal_photo_path' => "ALTER TABLE saas_tenants ADD COLUMN principal_photo_path VARCHAR(255) NULL",
                'principal_aadhaar_path' => "ALTER TABLE saas_tenants ADD COLUMN principal_aadhaar_path VARCHAR(255) NULL",
                'principal_pan_path' => "ALTER TABLE saas_tenants ADD COLUMN principal_pan_path VARCHAR(255) NULL",
                'state_code' => "ALTER TABLE saas_tenants ADD COLUMN state_code VARCHAR(10) NULL DEFAULT 'BR' AFTER address",
            ];
            foreach ($saasExtraCols as $cName => $cSql) {
                $chkC = $conn->query("SHOW COLUMNS FROM saas_tenants LIKE '$cName'");
                if ($chkC && $chkC->num_rows == 0) {
                    $conn->query($cSql);
                }
            }
        }

        $conn->query("CREATE TABLE IF NOT EXISTS saas_archived_contacts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            school_code VARCHAR(30) NULL,
            school_name VARCHAR(180) NOT NULL,
            branch_name VARCHAR(120) NULL,
            principal_name VARCHAR(120) NULL,
            email VARCHAR(150) NULL,
            phone VARCHAR(40) NULL,
            address VARCHAR(255) NULL,
            registered_at DATETIME NULL,
            trial_ended_at DATE NULL,
            notes TEXT NULL,
            deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $conn->query("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
            ('saas_trial_days', '5'),
            ('saas_activation_amount', '4999'),
            ('saas_delete_after_days', '15')");

        // Super Admin Managed Dashboard Banner Slider
        $conn->query("CREATE TABLE IF NOT EXISTS dashboard_banners (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            subtitle VARCHAR(255) NULL,
            badge_text VARCHAR(80) NULL,
            cta_label VARCHAR(80) NULL,
            cta_url VARCHAR(255) NULL,
            image_path VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Multi-Branch FCM Token Role Tagging (supports branch-isolated Parent & Teacher push)
        $chkFcmTbl = $conn->query("SHOW TABLES LIKE 'fcm_tokens'");
        if ($chkFcmTbl && $chkFcmTbl->num_rows > 0) {
            $chkFcmTeacher = $conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'teacher_id'");
            if ($chkFcmTeacher && $chkFcmTeacher->num_rows == 0) {
                $conn->query("ALTER TABLE fcm_tokens ADD COLUMN teacher_id INT NULL AFTER student_id");
            }
            $chkFcmRole = $conn->query("SHOW COLUMNS FROM fcm_tokens LIKE 'user_role'");
            if ($chkFcmRole && $chkFcmRole->num_rows == 0) {
                $conn->query("ALTER TABLE fcm_tokens ADD COLUMN user_role VARCHAR(20) NOT NULL DEFAULT 'parent' AFTER teacher_id");
            }
        }

        // Super Admin Shared Study Material (PDFs, ToolKits, Videos)
        $conn->query("CREATE TABLE IF NOT EXISTS study_resources (
            id INT AUTO_INCREMENT PRIMARY KEY,
            resource_type ENUM('pdf', 'toolkit', 'video') NOT NULL DEFAULT 'pdf',
            title VARCHAR(200) NOT NULL,
            description TEXT NULL,
            target_school VARCHAR(120) NULL,
            target_group VARCHAR(60) NULL,
            subject VARCHAR(100) NULL,
            file_path VARCHAR(255) NULL,
            external_url VARCHAR(500) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sr_type_active (resource_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Super Admin Marketing Kit (Images with Dynamic Poster Placement, Videos, Audio + Drive Links)
        $conn->query("CREATE TABLE IF NOT EXISTS marketing_resources (
            id INT AUTO_INCREMENT PRIMARY KEY,
            resource_type ENUM('image', 'video', 'audio') NOT NULL DEFAULT 'image',
            title VARCHAR(200) NOT NULL,
            description TEXT NULL,
            target_school VARCHAR(120) NULL,
            file_path VARCHAR(255) NULL,
            drive_link VARCHAR(500) NULL,
            poster_config TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mk_type_active (resource_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Composite index for branch-scoped results queries
        $chkResIdx = $conn->query("SHOW INDEX FROM results WHERE Key_name = 'idx_results_tenant_exam_date'");
        if ($chkResIdx && $chkResIdx->num_rows == 0) {
            $conn->query("ALTER TABLE results ADD INDEX idx_results_tenant_exam_date (tenant_id, exam_date)");
        }

        // Restore MySQLi reporting mode
        $driver->report_mode = $prev_report;

        // Write migration lock file so subsequent requests skip schema checks
        if (!is_dir($lock_dir)) {
            @mkdir($lock_dir, 0755, true);
        }
        @file_put_contents($lock_file, date('c'));
        
    } catch (Exception $e) {
        error_log("AutoMigrator Error: " . $e->getMessage());
    }
}

/**
 * Fetch all settings into an associative array (settings table takes precedence)
 * Includes in-memory static caching to prevent redundant queries during request execution.
 */
function getAllSettings($force_refresh = false) {
    static $cached_by_tenant = [];
    $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
    if (isset($cached_by_tenant[$tid]) && !$force_refresh) {
        return $cached_by_tenant[$tid];
    }

    $conn = getDB();
    $settings = [];
    
    // 1. Fetch from site_settings table (global / Tenant #1 legacy fallback)
    $result2 = $conn->query("SELECT setting_key, setting_value FROM site_settings");
    if ($result2) {
        while ($row = $result2->fetch_assoc()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }

    // 2. Fetch from settings table (global / Tenant #1 authority)
    $result = $conn->query("SELECT setting_key, setting_value FROM settings");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }

    // 3. Determine branch payment gateway mode (0 = Own Razorpay [Default], 1 = Global Platform Gateway)
    $use_global_gw = 0;
    if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'saas_tenants')) {
        $tq = $conn->prepare("SELECT use_global_gateway FROM saas_tenants WHERE id = ? LIMIT 1");
        if ($tq) {
            $tq->bind_param("i", $tid);
            $tq->execute();
            $tr = $tq->get_result()->fetch_assoc();
            if ($tr) {
                $use_global_gw = (int)($tr['use_global_gateway'] ?? 0);
            }
            $tq->close();
        }
    }

    $gw_keys = [
        'active_payment_gateway', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret',
        'cashfree_env', 'cashfree_app_id', 'cashfree_secret_key'
    ];
    if ($use_global_gw === 0) {
        // Branch uses its own Razorpay: do not inherit global gateway keys
        foreach ($gw_keys as $gk) {
            unset($settings[$gk]);
        }
        $settings['active_payment_gateway'] = 'razorpay';
    }

    // 4. Overlay tenant-specific overrides from tenant_settings
    if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'tenant_settings')) {
        $stmt = $conn->prepare("SELECT setting_key, setting_value FROM tenant_settings WHERE tenant_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $tid);
            $stmt->execute();
            $res_t = $stmt->get_result();
            while ($row = $res_t->fetch_assoc()) {
                if ($use_global_gw === 1 && in_array($row['setting_key'], $gw_keys, true)) {
                    continue; // Super Admin forced Global Gateway for this branch
                }
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            $stmt->close();
        }
    }
    
    $cached_by_tenant[$tid] = $settings;
    return $cached_by_tenant[$tid];
}

/**
 * Retrieve a specific setting value by key with optional fallback
 */
function getSetting($key, $default = '') {
    $settings = getAllSettings();
    return isset($settings[$key]) ? $settings[$key] : $default;
}

/**
 * Save or update a setting (tenant-scoped; Tenant #1 also syncs legacy tables)
 */
function saveSetting($key, $val) {
    $conn = getDB();
    $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
    $str_val = is_string($val) ? trim($val) : (is_array($val) ? json_encode($val) : (string)$val);

    if (function_exists('get_saas_table_exists') && get_saas_table_exists($conn, 'tenant_settings')) {
        $stmt = $conn->prepare("INSERT INTO tenant_settings (tenant_id, setting_key, setting_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        if ($stmt) {
            $stmt->bind_param("iss", $tid, $key, $str_val);
            $stmt->execute();
            $stmt->close();
        }
    }

    $is_branch_gw_key = in_array((string)$key, ['active_payment_gateway', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret'], true);
    if ($tid === 1 && !$is_branch_gw_key) {
        $esc_key = $conn->real_escape_string($key);
        $esc_val = $conn->real_escape_string($str_val);
        $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('$esc_key', '$esc_val') ON DUPLICATE KEY UPDATE setting_value = '$esc_val'");
        $conn->query("INSERT INTO site_settings (setting_key, setting_value) VALUES ('$esc_key', '$esc_val') ON DUPLICATE KEY UPDATE setting_value = '$esc_val'");
    }

    // Invalidate in-memory cache so fresh setting is returned immediately
    getAllSettings(true);
}

// Auto-load Multi-Tenant SaaS Helper System
require_once __DIR__ . '/../includes/tenant_helper.php';

// Auto-load Visitor Tracking and Activity Logging System
require_once __DIR__ . '/../includes/tracker_helper.php';

// Auto-load In-Built Web Notifications System
require_once __DIR__ . '/../includes/notification_helper.php';

// Auto-load Late Fine Management System
require_once __DIR__ . '/../includes/fine_helper.php';

// Auto-load IP Security Firewall & Rapid Scanning Blocker
if (file_exists(__DIR__ . '/../security/firewall.php')) {
    require_once __DIR__ . '/../security/firewall.php';
}

/**
 * Generate Next Formatted Invoice Number: INV<YY><MM><XXXX> (e.g. INV26090001)
 */
function generate_invoice_number($billing_date = null, $conn = null) {
    if (!$conn) {
        $conn = getDB();
    }
    $b_date = !empty($billing_date) ? $billing_date : date('Y-m-d');
    $prefix = 'INV' . date('ym', strtotime($b_date));
    
    // Find the highest existing invoice number starting with this prefix
    $stmt = $conn->prepare("SELECT invoice_no FROM fees_generated WHERE invoice_no LIKE CONCAT(?, '%') ORDER BY invoice_no DESC LIMIT 1");
    $stmt->bind_param("s", $prefix);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($res && $row = $res->fetch_assoc()) {
        $last_seq = (int)substr($row['invoice_no'], 7);
        $next_seq = $last_seq + 1;
    } else {
        $next_seq = 1;
    }
    
    return $prefix . str_pad($next_seq, 4, '0', STR_PAD_LEFT);
}

/**
 * Safely format and return an invoice number for display (Fallback-safe)
 */
function get_invoice_no($bill) {
    if (!empty($bill['invoice_no'])) {
        return $bill['invoice_no'];
    }
    $b_date = !empty($bill['billing_date']) ? $bill['billing_date'] : (!empty($bill['created_at']) ? $bill['created_at'] : date('Y-m-d'));
    $ym = date('ym', strtotime($b_date));
    $id = isset($bill['id']) ? (int)$bill['id'] : 1;
    return 'INV' . $ym . str_pad($id, 4, '0', STR_PAD_LEFT);
}

/**
 * Auto-reconcile student fees and payments to ensure zero mismatch between fee_payments and fees_generated.
 * Guarantees every payment is correctly allocated and tagged in fees_generated with exact receipt ID.
 */
function reconcile_student_fee_ledger($student_id, $conn = null) {
    if (!$conn) {
        $conn = getDB();
    }
    $sid = (int)$student_id;
    if ($sid <= 0) return false;

    // Fetch all payments for this student
    $pq = $conn->prepare("SELECT id, amount, payment_date, payment_method, month_for FROM fee_payments WHERE student_id = ? ORDER BY id ASC");
    $pq->bind_param("i", $sid);
    $pq->execute();
    $payments = $pq->get_result();

    while ($p = $payments->fetch_assoc()) {
        $pid = (int)$p['id'];
        $p_amt = (float)$p['amount'];
        $p_date = $p['payment_date'];
        $rcpt_tag = "%Rcpt #" . $pid . "%";

        // Check if this payment is already tagged on any bill
        $check_q = $conn->prepare("SELECT id FROM fees_generated WHERE student_id = ? AND remark LIKE ?");
        $check_q->bind_param("is", $sid, $rcpt_tag);
        $check_q->execute();
        $is_tagged = ($check_q->get_result()->num_rows > 0);
        $check_q->close();

        if (!$is_tagged) {
            // Find the most appropriate unpaid bill (matching month_for first, or oldest unpaid bill)
            $clean_month = trim(explode('(', $p['month_for'])[0]);
            $clean_month_like = "%" . $clean_month . "%";
            
            $target_bill = null;
            $tb_q = $conn->prepare("SELECT id, amount, remark, status FROM fees_generated WHERE student_id = ? AND month_for LIKE ? AND status = 'unpaid' ORDER BY id ASC LIMIT 1");
            $tb_q->bind_param("is", $sid, $clean_month_like);
            $tb_q->execute();
            $target_bill = $tb_q->get_result()->fetch_assoc();
            $tb_q->close();

            if (!$target_bill) {
                // Fallback to oldest unpaid bill
                $tb_q2 = $conn->prepare("SELECT id, amount, remark, status FROM fees_generated WHERE student_id = ? AND status = 'unpaid' ORDER BY billing_date ASC, id ASC LIMIT 1");
                $tb_q2->bind_param("i", $sid);
                $tb_q2->execute();
                $target_bill = $tb_q2->get_result()->fetch_assoc();
                $tb_q2->close();
            }

            if ($target_bill) {
                $tb_id = (int)$target_bill['id'];
                $curr_amt = (float)$target_bill['amount'];
                $new_bal = max(0, $curr_amt - $p_amt);
                $mode_short = (stripos($p['payment_method'], 'online') !== false || stripos($p['payment_method'], 'razorpay') !== false || stripos($p['payment_method'], 'upi') !== false) ? 'Online' : (stripos($p['payment_method'], 'cash') !== false ? 'Cash' : $p['payment_method']);
                $append_tag = " | Payment received via $mode_short on $p_date (-₹" . number_format($p_amt, 2) . ") (Rcpt #$pid)";
                $new_rem = trim($target_bill['remark']) . $append_tag;

                $new_st = ($new_bal <= 0) ? 'paid' : 'unpaid';
                $up_stmt = $conn->prepare("UPDATE fees_generated SET amount = ?, status = ?, remark = ? WHERE id = ?");
                $up_stmt->bind_param("dssi", $new_bal, $new_st, $new_rem, $tb_id);
                $up_stmt->execute();
                $up_stmt->close();
            }
        }
    }

    // Safety cleanup: Any bills with amount <= 0 should be marked paid
    $conn->query("UPDATE fees_generated SET status = 'paid', amount = 0.00 WHERE student_id = $sid AND amount <= 0 AND status = 'unpaid'");

    return true;
}
?>
