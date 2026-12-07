CREATE TABLE IF NOT EXISTS organizations (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(150) NOT NULL, category VARCHAR(60) NOT NULL, owner_name VARCHAR(150) NOT NULL,
 address TEXT, phone VARCHAR(40), email VARCHAR(200), gstin VARCHAR(30),
 logo_id BIGINT UNSIGNED NULL, is_demo BOOLEAN NOT NULL DEFAULT FALSE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS organization_settings (
 organization_id BIGINT UNSIGNED PRIMARY KEY,
 currency CHAR(3) NOT NULL DEFAULT 'INR', timezone VARCHAR(80) NOT NULL DEFAULT 'Asia/Kolkata',
 fiscal_start TINYINT UNSIGNED NOT NULL DEFAULT 4, workdays VARCHAR(14) NOT NULL DEFAULT '1,2,3,4,5,6',
 standard_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 480, attendance_policy VARCHAR(30) NOT NULL DEFAULT 'recorded',
 payroll_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly', proration VARCHAR(20) NOT NULL DEFAULT 'scheduled',
 overtime_percent INT UNSIGNED NOT NULL DEFAULT 150, paid_hourly_leave BOOLEAN NOT NULL DEFAULT TRUE,
 invoice_prefix VARCHAR(15) NOT NULL DEFAULT 'INV', quote_prefix VARCHAR(15) NOT NULL DEFAULT 'QUO',
 invoice_sequence INT UNSIGNED NOT NULL DEFAULT 0, quote_sequence INT UNSIGNED NOT NULL DEFAULT 0,
 default_tax_bps INT UNSIGNED NOT NULL DEFAULT 0, accent CHAR(7) NOT NULL DEFAULT '#4F46E5',
 template VARCHAR(30) NOT NULL DEFAULT 'modern', payment_instructions TEXT, invoice_terms TEXT, invoice_footer TEXT,
 date_format VARCHAR(20) NOT NULL DEFAULT 'd M Y', expense_approval BOOLEAN NOT NULL DEFAULT FALSE,
 signature_id BIGINT UNSIGNED NULL,
 FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, name VARCHAR(150) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, session_version INT UNSIGNED NOT NULL DEFAULT 1,
 theme VARCHAR(12) NOT NULL DEFAULT 'light', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS roles (id VARCHAR(24) PRIMARY KEY, label VARCHAR(60) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS permissions (id VARCHAR(40) PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS role_permissions (
 role_id VARCHAR(24) NOT NULL, permission_id VARCHAR(40) NOT NULL,
 PRIMARY KEY (role_id,permission_id), FOREIGN KEY (role_id) REFERENCES roles(id), FOREIGN KEY (permission_id) REFERENCES permissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS departments (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, description TEXT, head_id BIGINT UNSIGNED NULL,
 archived_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,code), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS designations (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, archived_at DATETIME NULL,
 UNIQUE (organization_id,id), UNIQUE (organization_id,name), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shifts (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL,
 break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0, grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 standard_minutes SMALLINT UNSIGNED NOT NULL, overtime_enabled BOOLEAN NOT NULL DEFAULT TRUE,
 workdays VARCHAR(14) NOT NULL, archived_at DATETIME NULL,
 UNIQUE (organization_id,id), UNIQUE (organization_id,name), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employees (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(30) NOT NULL, full_name VARCHAR(150) NOT NULL, joining_date DATE NOT NULL, end_date DATE,
 email VARCHAR(200), phone VARCHAR(40), address TEXT, department_id BIGINT UNSIGNED NULL,
 designation_id BIGINT UNSIGNED NULL, manager_id BIGINT UNSIGNED NULL,
 employment_type VARCHAR(25) NOT NULL, employment_status VARCHAR(25) NOT NULL DEFAULT 'active',
 archived_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 photo_id BIGINT UNSIGNED NULL,
 UNIQUE (organization_id,id), UNIQUE (organization_id,code), INDEX (organization_id,department_id,employment_status),
 FOREIGN KEY (organization_id) REFERENCES organizations(id),
 FOREIGN KEY (organization_id,department_id) REFERENCES departments(organization_id,id),
 FOREIGN KEY (organization_id,designation_id) REFERENCES designations(organization_id,id),
 FOREIGN KEY (organization_id,manager_id) REFERENCES employees(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS organization_memberships (
 organization_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, role_id VARCHAR(24) NOT NULL,
 employee_id BIGINT UNSIGNED NULL, active BOOLEAN NOT NULL DEFAULT TRUE,
 PRIMARY KEY (organization_id,user_id), UNIQUE (organization_id,employee_id), INDEX (user_id,active),
 FOREIGN KEY (organization_id) REFERENCES organizations(id), FOREIGN KEY (user_id) REFERENCES users(id),
 FOREIGN KEY (role_id) REFERENCES roles(id), FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS files (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 disk_key CHAR(40) NOT NULL UNIQUE, filename VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL,
 bytes INT UNSIGNED NOT NULL, sha256 CHAR(64) NOT NULL, purpose VARCHAR(30) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employee_documents (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, file_id BIGINT UNSIGNED NOT NULL, label VARCHAR(150) NOT NULL,
 UNIQUE (organization_id,id),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id),
 FOREIGN KEY (organization_id,file_id) REFERENCES files(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shift_assignments (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, shift_id BIGINT UNSIGNED NOT NULL, effective_on DATE NOT NULL,
 UNIQUE (organization_id,employee_id,effective_on),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id),
 FOREIGN KEY (organization_id,shift_id) REFERENCES shifts(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attendance (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, work_date DATE NOT NULL, status VARCHAR(24) NOT NULL,
 check_in DATETIME NULL, check_out DATETIME NULL, worked_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 overtime_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0, late_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 early_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0, approved BOOLEAN NOT NULL DEFAULT TRUE,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,employee_id,work_date), INDEX (organization_id,work_date,status),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attendance_adjustments (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, attendance_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NULL, reason VARCHAR(250) NOT NULL, previous_data JSON, new_data JSON NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (organization_id,attendance_id) REFERENCES attendance(organization_id,id),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS holidays (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(150) NOT NULL, holiday_date DATE NOT NULL, archived_at DATETIME NULL,
 UNIQUE (organization_id,holiday_date), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leave_types (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, paid BOOLEAN NOT NULL DEFAULT TRUE, annual_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 archived_at DATETIME NULL, UNIQUE (organization_id,id), UNIQUE (organization_id,name),
 FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leave_balances (
 organization_id BIGINT UNSIGNED NOT NULL, employee_id BIGINT UNSIGNED NOT NULL, leave_type_id BIGINT UNSIGNED NOT NULL,
 balance_year SMALLINT UNSIGNED NOT NULL, allocated_days SMALLINT UNSIGNED NOT NULL,
 PRIMARY KEY (organization_id,employee_id,leave_type_id,balance_year),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id),
 FOREIGN KEY (organization_id,leave_type_id) REFERENCES leave_types(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leave_requests (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, leave_type_id BIGINT UNSIGNED NOT NULL,
 starts_on DATE NOT NULL, ends_on DATE NOT NULL, scheduled_days SMALLINT UNSIGNED NOT NULL, paid BOOLEAN NOT NULL,
 reason VARCHAR(500) NOT NULL, review_reason VARCHAR(500), status VARCHAR(24) NOT NULL DEFAULT 'pending',
 review_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (organization_id,employee_id,starts_on,ends_on), INDEX (organization_id,status,starts_on),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id),
 FOREIGN KEY (organization_id,leave_type_id) REFERENCES leave_types(organization_id,id),
 FOREIGN KEY (review_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS salary_structures (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL, effective_on DATE NOT NULL, salary_type VARCHAR(15) NOT NULL,
 rate_minor BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,employee_id,effective_on),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS salary_components (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 salary_structure_id BIGINT UNSIGNED NOT NULL, label VARCHAR(100) NOT NULL,
 kind VARCHAR(16) NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (organization_id,salary_structure_id) REFERENCES salary_structures(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payroll_runs (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 period DATE NOT NULL, status VARCHAR(24) NOT NULL, currency CHAR(3) NOT NULL,
 created_by BIGINT UNSIGNED NULL, approved_by BIGINT UNSIGNED NULL, approved_at DATETIME NULL, paid_at DATETIME NULL,
 notes TEXT, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,period), INDEX (organization_id,status),
 FOREIGN KEY (organization_id) REFERENCES organizations(id), FOREIGN KEY (created_by) REFERENCES users(id), FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payroll_entries (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 payroll_run_id BIGINT UNSIGNED NOT NULL, employee_id BIGINT UNSIGNED NOT NULL,
 employee_code VARCHAR(30) NOT NULL, employee_name VARCHAR(150) NOT NULL, department_name VARCHAR(100), designation_name VARCHAR(100),
 salary_type VARCHAR(15) NOT NULL, rate_minor BIGINT UNSIGNED NOT NULL, scheduled_days SMALLINT UNSIGNED NOT NULL,
 payable_half_days SMALLINT UNSIGNED NOT NULL, payable_minutes INT UNSIGNED NOT NULL, overtime_minutes INT UNSIGNED NOT NULL,
 gross_minor BIGINT UNSIGNED NOT NULL, deductions_minor BIGINT UNSIGNED NOT NULL, net_minor BIGINT UNSIGNED NOT NULL,
 attendance_snapshot JSON NOT NULL, policy_snapshot JSON NOT NULL,
 UNIQUE (organization_id,id), UNIQUE (organization_id,payroll_run_id,employee_id),
 FOREIGN KEY (organization_id,payroll_run_id) REFERENCES payroll_runs(organization_id,id),
 FOREIGN KEY (organization_id,employee_id) REFERENCES employees(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payroll_entry_components (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, payroll_entry_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(16) NOT NULL, label VARCHAR(100) NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, reason VARCHAR(250),
 FOREIGN KEY (organization_id,payroll_entry_id) REFERENCES payroll_entries(organization_id,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payslips (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, payroll_entry_id BIGINT UNSIGNED NOT NULL,
 issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE (organization_id,payroll_entry_id),
 FOREIGN KEY (organization_id,payroll_entry_id) REFERENCES payroll_entries(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(30) NOT NULL, name VARCHAR(150) NOT NULL, contact VARCHAR(150), phone VARCHAR(40),
 email VARCHAR(200), billing_address TEXT, shipping_address TEXT, gstin VARCHAR(30), payment_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
 opening_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, archived_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,code), INDEX (organization_id,name),
 FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quotations (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL, number VARCHAR(40) NULL, document_date DATE NOT NULL, due_date DATE NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft', currency CHAR(3) NOT NULL, notes TEXT, terms TEXT,
 subtotal_minor BIGINT UNSIGNED NOT NULL, tax_minor BIGINT UNSIGNED NOT NULL, total_minor BIGINT UNSIGNED NOT NULL,
 customer_snapshot JSON, organization_snapshot JSON,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,number), INDEX (organization_id,document_date,status),
 FOREIGN KEY (organization_id,customer_id) REFERENCES customers(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS invoices (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL, quotation_id BIGINT UNSIGNED NULL, number VARCHAR(40) NULL, document_date DATE NOT NULL, due_date DATE NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft', currency CHAR(3) NOT NULL, notes TEXT, terms TEXT, cancel_reason VARCHAR(250),
 subtotal_minor BIGINT UNSIGNED NOT NULL, tax_minor BIGINT UNSIGNED NOT NULL, total_minor BIGINT UNSIGNED NOT NULL,
 paid_minor BIGINT UNSIGNED NOT NULL DEFAULT 0, customer_snapshot JSON, organization_snapshot JSON,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE (organization_id,id), UNIQUE (organization_id,number), UNIQUE (organization_id,quotation_id),
 INDEX (organization_id,document_date,status), INDEX (organization_id,due_date,status),
 FOREIGN KEY (organization_id,customer_id) REFERENCES customers(organization_id,id),
 FOREIGN KEY (organization_id,quotation_id) REFERENCES quotations(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS invoice_items (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL,
 position_no SMALLINT UNSIGNED NOT NULL, description VARCHAR(500) NOT NULL, unit VARCHAR(25) NOT NULL,
 quantity_milli INT UNSIGNED NOT NULL, price_minor BIGINT UNSIGNED NOT NULL, discount_bps INT UNSIGNED NOT NULL, tax_bps INT UNSIGNED NOT NULL,
 subtotal_minor BIGINT UNSIGNED NOT NULL, tax_minor BIGINT UNSIGNED NOT NULL, total_minor BIGINT UNSIGNED NOT NULL,
 UNIQUE (organization_id,invoice_id,position_no),
 FOREIGN KEY (organization_id,invoice_id) REFERENCES invoices(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quotation_items (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, quotation_id BIGINT UNSIGNED NOT NULL,
 position_no SMALLINT UNSIGNED NOT NULL, description VARCHAR(500) NOT NULL, unit VARCHAR(25) NOT NULL,
 quantity_milli INT UNSIGNED NOT NULL, price_minor BIGINT UNSIGNED NOT NULL, discount_bps INT UNSIGNED NOT NULL, tax_bps INT UNSIGNED NOT NULL,
 subtotal_minor BIGINT UNSIGNED NOT NULL, tax_minor BIGINT UNSIGNED NOT NULL, total_minor BIGINT UNSIGNED NOT NULL,
 UNIQUE (organization_id,quotation_id,position_no),
 FOREIGN KEY (organization_id,quotation_id) REFERENCES quotations(organization_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, paid_on DATE NOT NULL, method VARCHAR(20) NOT NULL,
 reference VARCHAR(100) NULL, reversed_at DATETIME NULL, reverse_reason VARCHAR(250), created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,request_key), UNIQUE (organization_id,invoice_id,reference), INDEX (organization_id,paid_on,reversed_at),
 FOREIGN KEY (organization_id,invoice_id) REFERENCES invoices(organization_id,id), FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expense_categories (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, payroll_related BOOLEAN NOT NULL DEFAULT FALSE, archived_at DATETIME NULL,
 UNIQUE (organization_id,id), UNIQUE (organization_id,name), FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expenses (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(200) NOT NULL, amount_minor BIGINT UNSIGNED NOT NULL, expense_date DATE NOT NULL,
 method VARCHAR(20) NOT NULL, description TEXT, reference VARCHAR(100), file_id BIGINT UNSIGNED NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'approved', created_by BIGINT UNSIGNED NULL, archived_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (organization_id,expense_date,status),
 FOREIGN KEY (organization_id,category_id) REFERENCES expense_categories(organization_id,id),
 FOREIGN KEY (organization_id,file_id) REFERENCES files(organization_id,id), FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(150), title VARCHAR(175) NOT NULL, body VARCHAR(350) NOT NULL,
 link VARCHAR(200), read_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (organization_id,user_id,event_key), INDEX (organization_id,user_id,read_at),
 FOREIGN KEY (organization_id,user_id) REFERENCES organization_memberships(organization_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NULL, action VARCHAR(80) NOT NULL, resource VARCHAR(60) NOT NULL, resource_id BIGINT UNSIGNED NULL,
 details JSON, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (organization_id,created_at), FOREIGN KEY (organization_id) REFERENCES organizations(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
 token_hash CHAR(64) PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL,
 FOREIGN KEY (user_id) REFERENCES users(id), INDEX (user_id,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, key_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL,
 successful BOOLEAN NOT NULL DEFAULT FALSE, user_id BIGINT UNSIGNED NULL, attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (key_hash,attempted_at), INDEX (ip_hash,attempted_at), INDEX (user_id,attempted_at),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS backups (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, organization_id BIGINT UNSIGNED NOT NULL, file_id BIGINT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (organization_id,file_id) REFERENCES files(organization_id,id), FOREIGN KEY (created_by) REFERENCES users(id),
 INDEX (organization_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS installation_lock (
 id TINYINT PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO installation_lock (id) VALUES (1);
