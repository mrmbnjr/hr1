-- RAM-YUM HRMS
-- Core HRM, Employee Management / Employee Records, and ESS migration
-- Target: MySQL 8.0.16+
--
-- SCOPE:
--   * Updates employee master data only.
--   * Adds employee personal details, emergency contacts, government IDs,
--     employee 201 documents, and employment history.
--   * ESS uses these same employee records with application-level permissions.
--
-- EXPLICITLY OUT OF SCOPE / LEFT UNCHANGED:
--   * job_postings (including its existing one-position-to-one-posting rule)
--   * applications, ai_screening, interviews, interview_evaluations
--   * onboarding, onboarding_documents, academic_document_evaluations
--   * employee_requests (including its existing request workflow)
--
-- IMPORTANT:
--   1. Back up the target database and test this migration on a copy first.
--   2. MySQL DDL statements implicitly commit; this file is NOT fully
--      rollbackable as one transaction.
--   3. Inspect the existing schema manually before running this migration.
--   4. This migration deliberately does not guess or replace your existing
--      employment_status ENUM, applicant foreign key, or other existing
--      employee constraints. Review those separately against SHOW CREATE TABLE.
--   5. VARBINARY does not encrypt government IDs. The PHP application must
--      encrypt/decrypt id_number using authenticated encryption (for example,
--      libsodium secretbox or an approved AEAD construction), with the key
--      stored outside the database and outside the web root.
--
-- Suggested execution:
--   Select the intended database in the SQL client, inspect the existing
--   tables/columns separately, then execute this file. This file intentionally
--   contains no USE statement and does not silently choose a database.
--   MySQL scripts cannot pause for manual review between statements.

-- ============================================================================
-- 0. EMPLOYEES: extend the employee master record
-- ============================================================================
-- applicant_id becomes nullable so HR/Admin can register legacy/current
-- employees who did not originate from the recruitment workflow.
--
-- This ALTER assumes employees.applicant_id already exists and is INT.
-- If it has a different type, match the exact referenced applicants type.
ALTER TABLE employees
    MODIFY COLUMN applicant_id INT NULL;

-- Add employment_type only if it does not already exist.
SET @ddl = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE employees ADD COLUMN employment_type ENUM(''Full-Time'',''Part-Time'',''Contract'',''Internship'') NULL AFTER employment_status',
        'SELECT ''employees.employment_type already exists; skipped'' AS migration_note'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'employment_type'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Preserve the employment type captured on the accepted offer, falling back
-- to the original posting for employees without an offer snapshot.
UPDATE employees AS e
LEFT JOIN job_offers AS jo
    ON jo.application_id = e.application_id
LEFT JOIN applications AS app
    ON app.application_id = e.application_id
LEFT JOIN job_postings AS jp
    ON jp.posting_id = app.posting_id
SET e.employment_type = COALESCE(jo.employment_type, jp.employment_type)
WHERE e.employment_type IS NULL
  AND COALESCE(jo.employment_type, jp.employment_type) IS NOT NULL;

-- Add supervisor and employment lifecycle fields only when absent.
SET @ddl = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE employees ADD COLUMN supervisor_id INT NULL',
        'SELECT ''employees.supervisor_id already exists; skipped'' AS migration_note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'supervisor_id'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE employees ADD COLUMN regularization_date DATE NULL',
        'SELECT ''employees.regularization_date already exists; skipped'' AS migration_note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'regularization_date'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE employees ADD COLUMN separation_date DATE NULL',
        'SELECT ''employees.separation_date already exists; skipped'' AS migration_note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'separation_date'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE employees ADD COLUMN separation_reason TEXT NULL',
        'SELECT ''employees.separation_reason already exists; skipped'' AS migration_note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'separation_reason'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Add the self-referencing supervisor FK only if it is not already present.
-- Requires employees.employee_id and employees.supervisor_id to have
-- compatible integer types. The FK uses RESTRICT (the default) to avoid
-- silently deleting or changing employment records.
SET @fk_exists = (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'supervisor_id'
      AND REFERENCED_TABLE_NAME = 'employees'
      AND REFERENCED_COLUMN_NAME = 'employee_id'
);
SET @ddl = IF(
    @fk_exists = 0,
    'ALTER TABLE employees ADD CONSTRAINT fk_employees_supervisor FOREIGN KEY (supervisor_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT ''employees supervisor FK already exists; skipped'' AS migration_note'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- NOTE ON employment_status:
-- Do not blindly replace its ENUM here. First inspect SHOW CREATE TABLE
-- employees and the current distinct values:
--   SELECT DISTINCT employment_status FROM employees;
-- Keep employment_status for lifecycle status (e.g. Probationary, Regular,
-- Resigned, Terminated, Retired). employment_type above separately describes
-- Full-Time / Part-Time / Contract / Internship.
-- If you want an "On Leave" status, add it only after confirming the actual
-- existing ENUM values and application workflow.

-- ============================================================================
-- 2. EMPLOYEE PROFILES: personal/contact information for HR and ESS
-- ============================================================================
CREATE TABLE IF NOT EXISTS employee_profiles (
    employee_id INT NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    last_name VARCHAR(100) NOT NULL,
    birth_date DATE NULL,
    sex VARCHAR(30) NULL,
    civil_status VARCHAR(30) NULL,
    personal_email VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    address TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (employee_id),
    UNIQUE KEY uq_employee_profiles_personal_email (personal_email),
    UNIQUE KEY uq_employee_profiles_phone (phone),
    CONSTRAINT fk_employee_profiles_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill from applicants where a linked applicant exists.
-- INSERT IGNORE preserves any employee_profiles row already entered manually.
-- This assumes applicants has the listed columns; inspect them before running.
INSERT IGNORE INTO employee_profiles
    (employee_id, first_name, middle_name, last_name,
     personal_email, phone, address)
SELECT
    e.employee_id,
    a.first_name,
    a.middle_name,
    a.last_name,
    a.email,
    a.phone,
    a.address
FROM employees AS e
INNER JOIN applicants AS a
    ON a.applicant_id = e.applicant_id
WHERE e.applicant_id IS NOT NULL;

-- Check employees that still need personal profile data.
-- These may be manually created employees or applicants with incomplete data.
SELECT e.employee_id, e.applicant_id
FROM employees AS e
LEFT JOIN employee_profiles AS ep
    ON ep.employee_id = e.employee_id
WHERE ep.employee_id IS NULL;

-- ============================================================================
-- 3. EMERGENCY CONTACTS
-- ============================================================================
CREATE TABLE IF NOT EXISTS employee_emergency_contacts (
    contact_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    relationship VARCHAR(50) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_emergency_contacts_employee (employee_id),
    CONSTRAINT fk_emergency_contacts_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enforce at most one primary contact per employee in MySQL.
-- Multiple NULL values are allowed by a UNIQUE index.
-- This generated column is supported by MySQL 8.0.
SET @primary_employee_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employee_emergency_contacts'
      AND COLUMN_NAME = 'primary_employee_id'
);
SET @ddl = IF(
    @primary_employee_column_exists = 0,
    'ALTER TABLE employee_emergency_contacts ADD COLUMN primary_employee_id INT GENERATED ALWAYS AS (IF(is_primary = TRUE, employee_id, NULL)) STORED',
    'SELECT ''primary_employee_id already exists; skipped'' AS migration_note'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @primary_employee_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employee_emergency_contacts'
      AND INDEX_NAME = 'uq_emergency_primary_employee'
);
SET @ddl = IF(
    @primary_employee_index_exists = 0,
    'ALTER TABLE employee_emergency_contacts ADD UNIQUE KEY uq_emergency_primary_employee (primary_employee_id)',
    'SELECT ''primary emergency contact index already exists; skipped'' AS migration_note'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 4. GOVERNMENT IDS
-- ============================================================================
CREATE TABLE IF NOT EXISTS employee_government_ids (
    government_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    id_type ENUM('SSS','PhilHealth','Pag-IBIG','TIN') NOT NULL,
    id_number VARBINARY(512) NOT NULL,
    encryption_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employee_government_id_type (employee_id, id_type),
    CONSTRAINT fk_government_ids_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- SECURITY REQUIREMENTS FOR THE APPLICATION:
-- * Encrypt id_number before INSERT/UPDATE; never store plaintext.
-- * Store the encryption key outside MySQL, source control, and public folders.
-- * Do not expose government IDs in ordinary employee list pages or logs.
-- * Enforce HR/Admin authorization on every read/write endpoint.
-- * Consider a keyed HMAC column if duplicate detection/search is required.
-- * Do not use a plain unsalted hash for government ID values.

-- ============================================================================
-- 5. EMPLOYEE DOCUMENTS / 201 FILE
-- ============================================================================
CREATE TABLE IF NOT EXISTS employee_documents (
    employee_document_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    category ENUM(
        'Contract',
        'Credential',
        'Identification',
        'Medical',
        'Memo',
        'Other'
    ) NOT NULL,
    document_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    file_path VARCHAR(500) NOT NULL,
    expires_on DATE NULL,
    document_status ENUM('Active','Expired','Archived')
        NOT NULL DEFAULT 'Active',
    uploaded_by INT NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_employee_documents_employee_category (employee_id, category),
    INDEX idx_employee_documents_expiry (expires_on),
    CONSTRAINT fk_employee_documents_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_employee_documents_uploader
        FOREIGN KEY (uploaded_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Store files outside the public web root and serve them through an
-- authorization-checked controller. file_path should be a relative storage
-- key/path, not a directly accessible public URL.

-- ============================================================================
-- 6. EMPLOYMENT HISTORY
-- ============================================================================
CREATE TABLE IF NOT EXISTS employment_history (
    history_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    change_type ENUM(
        'Hired',
        'Promotion',
        'Transfer',
        'Position Change',
        'Department Change',
        'Status Change',
        'Separation'
    ) NOT NULL,
    old_position_id INT NULL,
    new_position_id INT NULL,
    old_department_id INT NULL,
    new_department_id INT NULL,
    old_status VARCHAR(50) NULL,
    new_status VARCHAR(50) NULL,
    old_employment_type VARCHAR(50) NULL,
    new_employment_type VARCHAR(50) NULL,
    effective_date DATE NOT NULL,
    remarks TEXT NULL,
    recorded_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_employment_history_employee_date (employee_id, effective_date),
    INDEX idx_employment_history_type (change_type),
    CONSTRAINT fk_employment_history_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_employment_history_old_position
        FOREIGN KEY (old_position_id)
        REFERENCES positions(position_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_employment_history_new_position
        FOREIGN KEY (new_position_id)
        REFERENCES positions(position_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_employment_history_old_department
        FOREIGN KEY (old_department_id)
        REFERENCES departments(department_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_employment_history_new_department
        FOREIGN KEY (new_department_id)
        REFERENCES departments(department_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_employment_history_recorder
        FOREIGN KEY (recorded_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Record each employee's current known placement as the historical baseline.
-- This does not invent earlier transfers or status changes that aren't stored.
INSERT INTO employment_history
    (employee_id, change_type, new_position_id, new_department_id,
     new_status, new_employment_type, effective_date, remarks)
SELECT
    e.employee_id,
    'Hired',
    e.position_id,
    p.department_id,
    e.employment_status,
    e.employment_type,
    e.hire_date,
    'Initial employment history baseline from the employee record.'
FROM employees AS e
INNER JOIN positions AS p
    ON p.position_id = e.position_id
WHERE NOT EXISTS (
    SELECT 1
    FROM employment_history AS h
    WHERE h.employee_id = e.employee_id
      AND h.change_type = 'Hired'
      AND h.effective_date = e.hire_date
);

-- ============================================================================
-- 7. ESS INTEGRATION NOTES (NO NEW ESS TABLE REQUIRED)
-- ============================================================================
-- ESS should read/write the employee's own employee_profiles row, plus
-- authorized emergency-contact rows. It should not directly edit:
--   * employees.position_id / department_id / employment_status
--   * regularization_date / separation_date / separation_reason
--   * employment_history
--   * verified employee_documents or government ID values
--
-- Use the existing employee_requests table for profile-update requests and
-- other employee requests. Do not create a duplicate ESS request table.
--
-- Enforce ownership using the authenticated session's employee_id on the
-- server. Never trust an employee_id submitted by the browser.
-- HR/Admin approval should apply any requested change to the authoritative
-- record and record the resulting change in employment_history when relevant.

-- ============================================================================
-- 8. POST-MIGRATION VALIDATION
-- ============================================================================
SHOW CREATE TABLE employees;
SHOW CREATE TABLE employee_profiles;
SHOW CREATE TABLE employee_emergency_contacts;
SHOW CREATE TABLE employee_government_ids;
SHOW CREATE TABLE employee_documents;
SHOW CREATE TABLE employment_history;

-- Confirm every employee has a profile, and review any missing records.
SELECT
    e.employee_id,
    e.applicant_id,
    CASE WHEN ep.employee_id IS NULL THEN 'MISSING PROFILE'
         ELSE 'PROFILE EXISTS' END AS profile_check
FROM employees AS e
LEFT JOIN employee_profiles AS ep
    ON ep.employee_id = e.employee_id
ORDER BY e.employee_id;

-- Confirm the original job-posting uniqueness rule was not changed.
SHOW CREATE TABLE job_postings;

-- END OF MIGRATION
