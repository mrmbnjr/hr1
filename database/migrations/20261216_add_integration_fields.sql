-- HR1 employment integration fields and read-only attendance cache.
-- Apply once to the HR1 database. Branch Management remains authoritative;
-- central_branch_id is populated by that subsystem and is never created here.

ALTER TABLE employees
    ADD COLUMN central_branch_id VARCHAR(64) NULL AFTER employee_number;

CREATE TABLE hr2_attendance_records (
    source_attendance_id BIGINT NOT NULL PRIMARY KEY,
    hr1_employee_id INT NOT NULL,
    hr2_employee_id VARCHAR(30) NOT NULL,
    attendance_date DATE NOT NULL,
    time_in TIME NULL,
    break_in TIME NULL,
    break_end TIME NULL,
    time_out TIME NULL,
    total_hours DECIMAL(8,2) NULL,
    status VARCHAR(50) NULL,
    is_ob TINYINT(1) NOT NULL DEFAULT 0,
    ob_reason TEXT NULL,
    ot_hours DECIMAL(8,2) NULL,
    source_created_at DATETIME NULL,
    source_updated_at DATETIME NULL,
    synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_hr2_attendance_employee_date (hr1_employee_id, attendance_date),
    KEY idx_hr2_attendance_employee_date (hr1_employee_id, attendance_date),
    CONSTRAINT fk_hr2_attendance_hr1_employee
        FOREIGN KEY (hr1_employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
