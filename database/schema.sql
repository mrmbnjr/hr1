CREATE TABLE roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_code VARCHAR(30) UNIQUE NOT NULL,
    role_name VARCHAR(100) NOT NULL
);

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NULL UNIQUE,
    role_id INT NOT NULL,

    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    email_verified_at DATETIME NULL,
    password VARCHAR(255) NOT NULL,

    status ENUM('Active', 'Inactive') DEFAULT 'Active',
    must_change_password BOOLEAN DEFAULT TRUE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (role_id)
        REFERENCES roles(role_id)
);

CREATE TABLE login_otps (
    otp_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_login_otps_user_active (user_id, used_at),
    INDEX idx_login_otps_expires (expires_at),

    FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
);

CREATE TABLE password_reset_codes (
    reset_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_password_reset_codes_user_active (user_id, used_at),
    INDEX idx_password_reset_codes_expires (expires_at),

    FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
);

CREATE TABLE password_reset_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    identifier VARCHAR(150) NOT NULL,
    contact VARCHAR(150) NOT NULL,
    message TEXT NULL,
    status ENUM('Pending', 'Approved', 'Rejected', 'Completed') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    resolved_by INT NULL,

    INDEX idx_password_reset_requests_status (status, created_at),

    FOREIGN KEY (resolved_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
);

CREATE TABLE departments (
    department_id INT AUTO_INCREMENT PRIMARY KEY,
    department_name VARCHAR(100) UNIQUE NOT NULL,

    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE positions (
    position_id INT AUTO_INCREMENT PRIMARY KEY,

    department_id INT NOT NULL,
    role_id INT NOT NULL,

    position_name VARCHAR(150) NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (department_id)
        REFERENCES departments(department_id),

    FOREIGN KEY (role_id)
        REFERENCES roles(role_id)
);

CREATE TABLE job_postings (
    posting_id INT AUTO_INCREMENT PRIMARY KEY,

    position_id INT NOT NULL,

    title VARCHAR(150) NOT NULL,
    description TEXT,
    requirements TEXT,

    -- Compensation range shown to applicants, e.g. "PHP 20,000 - 25,000".
    salary_range VARCHAR(100) NULL,

    -- Newline-separated benefits entered by HR. NULL until confirmed.
    benefits TEXT NULL,

    academic_document_required BOOLEAN NOT NULL DEFAULT FALSE,

    employment_type ENUM(
        'Full-Time',
        'Part-Time',
        'Contract',
        'Internship'
    ) NOT NULL,

    vacancies INT DEFAULT 1,

    max_applicants INT UNSIGNED NOT NULL DEFAULT 100,

    status ENUM(
        'Open',
        'Closed'
    ) DEFAULT 'Open',

    -- Set when the posting transitions to 'Closed'. Drives the application
    -- retention window (see ApplicationRetentionService).
    closed_at DATETIME NULL,

    application_token VARCHAR(64) UNIQUE NULL,

    application_deadline DATE NOT NULL,

    created_by INT NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_job_postings_position (position_id),

    FOREIGN KEY (position_id)
        REFERENCES positions(position_id),

    FOREIGN KEY (created_by)
        REFERENCES users(user_id)
);

CREATE TABLE applicants (
    applicant_id INT AUTO_INCREMENT PRIMARY KEY,

    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    last_name VARCHAR(100) NOT NULL,

    email VARCHAR(150) UNIQUE NOT NULL,
    phone VARCHAR(30) UNIQUE NOT NULL,

    address TEXT,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE applications (
    application_id INT AUTO_INCREMENT PRIMARY KEY,

    applicant_id INT NOT NULL,
    posting_id INT NOT NULL,

    resume_file VARCHAR(255) NOT NULL,
    cover_letter_file VARCHAR(255),
    academic_document_file VARCHAR(255),

    application_status ENUM(
        'Submitted',
        'Under Review',
        'Interview',
        'Selection',
        'Offer',
        'Hired',
        'Rejected',
        'Withdrawn'
    ) DEFAULT 'Submitted',

    status_updated_at DATETIME NULL,

    rejected_at DATETIME NULL,

    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE (applicant_id, posting_id),

    FOREIGN KEY (applicant_id)
        REFERENCES applicants(applicant_id),

    FOREIGN KEY (posting_id)
        REFERENCES job_postings(posting_id)
);

CREATE TABLE application_validations (
    validation_id INT AUTO_INCREMENT PRIMARY KEY,

    submission_reference VARCHAR(30) NOT NULL UNIQUE,

    application_id INT NULL UNIQUE,
    posting_id INT NOT NULL,

    applicant_name VARCHAR(300) NOT NULL,
    applicant_email VARCHAR(150) NOT NULL,
    ip_address VARCHAR(45) NULL,

    validation_status ENUM(
        'PROCESSING',
        'VALID',
        'REVIEW',
        'INVALID'
    ) NOT NULL,

    identity_status ENUM(
        'Consistent',
        'Minor Differences',
        'Conflict',
        'Unverifiable',
        'Not Checked'
    ) NOT NULL DEFAULT 'Not Checked',

    education_status ENUM(
        'Consistent',
        'Minor Differences',
        'Conflict',
        'Unverifiable',
        'Not Checked'
    ) NOT NULL DEFAULT 'Not Checked',

    experience_status ENUM(
        'Consistent',
        'Minor Differences',
        'Conflict',
        'Unverifiable',
        'Not Checked'
    ) NOT NULL DEFAULT 'Not Checked',

    credential_status ENUM(
        'Consistent',
        'Minor Differences',
        'Conflict',
        'Unverifiable',
        'Not Checked'
    ) NOT NULL DEFAULT 'Not Checked',

    consistency_score DECIMAL(5,2) NULL,
    findings JSON,
    validation_summary TEXT,
    ai_model VARCHAR(100) NULL,
    processed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_validations_email (applicant_email, processed_at),
    INDEX idx_validations_ip (ip_address, processed_at),
    INDEX idx_validations_status (validation_status, processed_at),

    CONSTRAINT fk_validations_application
        FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_validations_posting
        FOREIGN KEY (posting_id)
        REFERENCES job_postings(posting_id)
        ON DELETE CASCADE
);

CREATE TABLE ai_screening (
    screening_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL UNIQUE,

    overall_score DECIMAL(5,2) NOT NULL,

    skills_score DECIMAL(5,2) NOT NULL,
    experience_score DECIMAL(5,2) NOT NULL,
    education_score DECIMAL(5,2) NOT NULL,
    keyword_score DECIMAL(5,2) NOT NULL,

    recommendation ENUM(
        'Highly Recommended',
        'Recommended',
        'Consider',
        'Not Recommended'
    ) NOT NULL,

    extracted_skills TEXT,

    strengths JSON,
    concerns JSON,

    ai_summary TEXT,

    processed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE
);

CREATE TABLE interviews (
    interview_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL,
    interviewer_id INT NOT NULL,

    round_type ENUM('Interview', 'Assessment') NOT NULL DEFAULT 'Interview',

    interview_type ENUM(
        'Phone',
        'Online',
        'Face-to-Face'
    ) NOT NULL,

    interview_date DATETIME NOT NULL,

    location VARCHAR(255),

    remarks TEXT,

    result ENUM(
        'Pending',
        'Completed',
        'Passed',
        'Failed'
    ) DEFAULT 'Pending',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id),

    FOREIGN KEY (interviewer_id)
        REFERENCES users(user_id)
);

CREATE TABLE interview_evaluations (
    evaluation_id INT AUTO_INCREMENT PRIMARY KEY,

    interview_id INT NOT NULL,
    evaluator_id INT NOT NULL,

    evaluator_role VARCHAR(30),

    technical_skills TINYINT NOT NULL,
    communication TINYINT NOT NULL,
    problem_solving TINYINT NOT NULL,
    culture_fit TINYINT NOT NULL,

    strengths TEXT,
    weaknesses TEXT,
    remarks TEXT,

    recommendation ENUM(
        'Recommend',
        'Further Assessment',
        'Do Not Recommend'
    ) NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (interview_id)
        REFERENCES interviews(interview_id)
        ON DELETE CASCADE,

    FOREIGN KEY (evaluator_id)
        REFERENCES users(user_id)
);

CREATE TABLE hiring_requirements (
    requirement_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL,

    stage ENUM('Selection', 'Pre-employment') NOT NULL,
    requirement_type ENUM(
        'Credential',
        'Reference',
        'Background Check',
        'Medical',
        'Document',
        'Other'
    ) NOT NULL,

    status ENUM(
        'Pending',
        'Cleared',
        'Failed'
    ) DEFAULT 'Pending',

    notes TEXT,

    verified_by INT NULL,
    verified_at DATETIME NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE,

    FOREIGN KEY (verified_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
);

CREATE TABLE job_offers (
    offer_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL UNIQUE,

    offered_position VARCHAR(150) NOT NULL,
    offered_salary DECIMAL(10, 2) NOT NULL,
    employment_type ENUM(
        'Full-Time',
        'Part-Time',
        'Contract',
        'Internship'
    ) NOT NULL,

    start_date DATE NOT NULL,
    terms TEXT,

    status ENUM(
        'Draft',
        'Sent',
        'Accepted',
        'Declined'
    ) DEFAULT 'Draft',

    offer_expires_on DATE NULL,

    prepared_by INT NULL,
    sent_at DATETIME NULL,
    responded_at DATETIME NULL,
    response_note TEXT,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE,

    FOREIGN KEY (prepared_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
);

CREATE TABLE application_timeline (
    event_id BIGINT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL,

    from_status VARCHAR(30) NULL,
    to_status VARCHAR(30) NULL,

    action VARCHAR(150) NOT NULL,

    actor_user_id INT NULL,
    note TEXT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE,

    FOREIGN KEY (actor_user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL,

    INDEX idx_application_timeline_application (application_id, created_at)
);

CREATE TABLE onboarding (
    onboarding_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT UNIQUE,

    orientation_date DATE,

    started_at DATE,
    completed_at DATE,

    onboarding_status ENUM(
        'Pending',
        'In Progress',
        'Completed',
        'Overdue'
    ) DEFAULT 'Pending',

    remarks TEXT,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
);

CREATE TABLE onboarding_documents (
    document_id INT AUTO_INCREMENT PRIMARY KEY,

    onboarding_id INT NOT NULL,
    employee_id INT NULL,

    document_name VARCHAR(150) NOT NULL,
    instruction VARCHAR(255),
    file_path VARCHAR(255),
    remarks TEXT NULL,

    status ENUM(
        'Requested',
        'Submitted',
        'Approved',
        'Rejected'
    ) NOT NULL DEFAULT 'Requested',

    -- Request workflow extensions
    request_type VARCHAR(100) NULL,
    priority ENUM('Normal', 'High', 'Urgent') NOT NULL DEFAULT 'Normal',
    due_date DATE NULL,
    assigned_by INT NULL,
    action_type ENUM('document', 'response', 'confirmation') NOT NULL DEFAULT 'document',

    -- Employee submission
    response_text TEXT NULL,
    submission_file_size INT UNSIGNED NULL,
    submission_mime VARCHAR(120) NULL,
    submitted_at TIMESTAMP NULL DEFAULT NULL,

    -- HR review
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_onboarding_documents_employee (employee_id, status),
    INDEX idx_onboarding_documents_due (due_date),

    FOREIGN KEY (onboarding_id)
        REFERENCES onboarding(onboarding_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_onboarding_documents_assigned_by
        FOREIGN KEY (assigned_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL,

    CONSTRAINT fk_onboarding_documents_reviewed_by
        FOREIGN KEY (reviewed_by)
        REFERENCES users(user_id)
        ON DELETE SET NULL
);

CREATE TABLE onboarding_activity (
    activity_id INT AUTO_INCREMENT PRIMARY KEY,

    onboarding_id INT NOT NULL,
    document_id INT NULL,

    actor VARCHAR(150) NOT NULL,
    action VARCHAR(100) NOT NULL,
    remarks TEXT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_onboarding_activity_onboarding (onboarding_id, created_at),
    INDEX idx_onboarding_activity_document (document_id),

    FOREIGN KEY (onboarding_id)
        REFERENCES onboarding(onboarding_id)
        ON DELETE CASCADE,

    FOREIGN KEY (document_id)
        REFERENCES onboarding_documents(document_id)
        ON DELETE SET NULL
);

CREATE TABLE onboarding_templates (
    template_id INT AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(150) NOT NULL,
    position_id INT NULL,
    is_default BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_onboarding_templates_position (position_id, is_active),
    FOREIGN KEY (position_id) REFERENCES positions(position_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

CREATE TABLE onboarding_template_phases (
    template_phase_id INT AUTO_INCREMENT PRIMARY KEY,
    template_id INT NOT NULL,
    phase_number TINYINT UNSIGNED NOT NULL,
    phase_name VARCHAR(100) NOT NULL,
    phase_description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_onboarding_template_phase (template_id, phase_number),
    FOREIGN KEY (template_id) REFERENCES onboarding_templates(template_id) ON DELETE CASCADE
);

CREATE TABLE onboarding_template_tasks (
    template_task_id INT AUTO_INCREMENT PRIMARY KEY,
    template_phase_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    instructions TEXT NULL,
    task_type ENUM(
        'Document Upload',
        'Form / Information',
        'Acknowledgment',
        'Orientation / Event',
        'Training',
        'Quiz / Assessment',
        'Account Setup',
        'HR / Internal Action',
        'Evaluation'
    ) NOT NULL DEFAULT 'Form / Information',
    assigned_to ENUM('New Hire', 'HR Staff', 'Manager') NOT NULL DEFAULT 'New Hire',
    assigned_user_id INT NULL,
    verified_by ENUM('HR Staff', 'Manager', 'Automatic') NOT NULL DEFAULT 'HR Staff',
    is_required BOOLEAN NOT NULL DEFAULT TRUE,
    due_days_offset INT NULL,
    resource_url VARCHAR(500) NULL,
    allowed_file_types VARCHAR(255) NULL,
    max_file_size_mb SMALLINT UNSIGNED NULL,
    schedule_at DATETIME NULL,
    location VARCHAR(180) NULL,
    facilitator VARCHAR(150) NULL,
    passing_score TINYINT UNSIGNED NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    prerequisite_template_task_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_onboarding_template_tasks_phase (template_phase_id, sort_order),
    FOREIGN KEY (template_phase_id) REFERENCES onboarding_template_phases(template_phase_id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (prerequisite_template_task_id) REFERENCES onboarding_template_tasks(template_task_id) ON DELETE SET NULL
);

CREATE TABLE onboarding_task_phases (
    task_phase_id INT AUTO_INCREMENT PRIMARY KEY,
    onboarding_id INT NOT NULL,
    phase_number TINYINT UNSIGNED NOT NULL,
    phase_name VARCHAR(100) NOT NULL,
    phase_description TEXT NULL,
    status ENUM('locked', 'in-progress', 'completed') NOT NULL DEFAULT 'locked',
    unlock_reason TEXT NULL,
    unlocked_by INT NULL,
    unlocked_at DATETIME NULL,
    completed_at DATETIME NULL,
    UNIQUE KEY uq_onboarding_task_phase (onboarding_id, phase_number),
    FOREIGN KEY (onboarding_id) REFERENCES onboarding(onboarding_id) ON DELETE CASCADE,
    FOREIGN KEY (unlocked_by) REFERENCES users(user_id) ON DELETE SET NULL
);

CREATE TABLE onboarding_tasks (
    task_id INT AUTO_INCREMENT PRIMARY KEY,
    onboarding_id INT NOT NULL,
    task_phase_id INT NOT NULL,
    template_task_id INT NULL,
    title VARCHAR(180) NOT NULL,
    instructions TEXT NULL,
    task_type ENUM(
        'Document Upload',
        'Form / Information',
        'Acknowledgment',
        'Orientation / Event',
        'Training',
        'Quiz / Assessment',
        'Account Setup',
        'HR / Internal Action',
        'Evaluation'
    ) NOT NULL DEFAULT 'Form / Information',
    assigned_to ENUM('New Hire', 'HR Staff', 'Manager') NOT NULL DEFAULT 'New Hire',
    assigned_user_id INT NULL,
    verified_by ENUM('HR Staff', 'Manager', 'Automatic') NOT NULL DEFAULT 'HR Staff',
    is_required BOOLEAN NOT NULL DEFAULT TRUE,
    due_date DATE NULL,
    resource_url VARCHAR(500) NULL,
    allowed_file_types VARCHAR(255) NULL,
    max_file_size_mb SMALLINT UNSIGNED NULL,
    schedule_at DATETIME NULL,
    location VARCHAR(180) NULL,
    facilitator VARCHAR(150) NULL,
    passing_score TINYINT UNSIGNED NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    prerequisite_task_id INT NULL,
    status ENUM('locked', 'not-started', 'in-progress', 'submitted', 'needs-revision', 'completed', 'waived')
        NOT NULL DEFAULT 'locked',
    is_removed BOOLEAN NOT NULL DEFAULT FALSE,
    reviewer_remarks TEXT NULL,
    waiver_reason TEXT NULL,
    completed_at DATETIME NULL,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_onboarding_tasks_onboarding (onboarding_id, status),
    INDEX idx_onboarding_tasks_assigned (assigned_user_id, status),
    INDEX idx_onboarding_tasks_due (due_date, status),
    FOREIGN KEY (onboarding_id) REFERENCES onboarding(onboarding_id) ON DELETE CASCADE,
    FOREIGN KEY (task_phase_id) REFERENCES onboarding_task_phases(task_phase_id) ON DELETE CASCADE,
    FOREIGN KEY (template_task_id) REFERENCES onboarding_template_tasks(template_task_id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (prerequisite_task_id) REFERENCES onboarding_tasks(task_id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

CREATE TABLE onboarding_task_submissions (
    submission_id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    submitted_by INT NOT NULL,
    response_text TEXT NULL,
    file_path VARCHAR(500) NULL,
    original_filename VARCHAR(255) NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    review_result ENUM('Approved', 'Needs Revision') NULL,
    reviewer_remarks TEXT NULL,
    INDEX idx_onboarding_task_submissions_task (task_id, submitted_at),
    FOREIGN KEY (task_id) REFERENCES onboarding_tasks(task_id) ON DELETE CASCADE,
    FOREIGN KEY (submitted_by) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL
);

CREATE TABLE employees (
    employee_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT UNIQUE,
    applicant_id INT NULL UNIQUE,

    employee_number VARCHAR(30) UNIQUE,

    position_id INT NOT NULL,
    supervisor_id INT NULL,

    hire_date DATE NOT NULL,

    employment_status ENUM(
        'Probationary',
        'Regular',
        'Contract'
    ) DEFAULT 'Probationary',

    employment_type ENUM(
        'Full-Time',
        'Part-Time',
        'Contract',
        'Internship'
    ) NULL,

    regularization_date DATE NULL,
    separation_date DATE NULL,
    separation_reason TEXT NULL,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id),

    FOREIGN KEY (applicant_id)
        REFERENCES applicants(applicant_id),

    FOREIGN KEY (position_id)
        REFERENCES positions(position_id),

    CONSTRAINT fk_employees_supervisor
        FOREIGN KEY (supervisor_id)
        REFERENCES employees(employee_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
);

CREATE TABLE employee_profiles (
    employee_id INT NOT NULL PRIMARY KEY,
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
    UNIQUE KEY uq_employee_profiles_personal_email (personal_email),
    UNIQUE KEY uq_employee_profiles_phone (phone),
    CONSTRAINT fk_employee_profiles_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_emergency_contacts (
    contact_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    relationship VARCHAR(50) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    primary_employee_id INT GENERATED ALWAYS AS (
        IF(is_primary = TRUE, employee_id, NULL)
    ) STORED,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_emergency_contacts_employee (employee_id),
    UNIQUE KEY uq_emergency_primary_employee (primary_employee_id),
    CONSTRAINT fk_emergency_contacts_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_government_ids (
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

CREATE TABLE employee_documents (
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

CREATE TABLE employment_history (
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

CREATE TABLE employee_number_sequence (
    sequence_id TINYINT UNSIGNED PRIMARY KEY,
    next_number INT UNSIGNED NOT NULL
);

INSERT INTO employee_number_sequence (sequence_id, next_number)
VALUES (1, 1);

ALTER TABLE users
ADD CONSTRAINT fk_users_employee
FOREIGN KEY (employee_id)
REFERENCES employees(employee_id);

ALTER TABLE onboarding_documents
ADD CONSTRAINT fk_onboarding_documents_employee
FOREIGN KEY (employee_id)
REFERENCES employees(employee_id)
ON DELETE SET NULL;

CREATE TABLE activity_logs (
    activity_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    employee_id INT NULL,
    action VARCHAR(150) NOT NULL,
    page VARCHAR(100) NULL,
    request_method VARCHAR(10) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_activity_employee_created (employee_id, created_at),
    INDEX idx_activity_user_created (user_id, created_at),

    FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL,

    FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id)
        ON DELETE SET NULL
);

CREATE TABLE employee_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,

    employee_id INT NOT NULL,

    request_type ENUM(
        'Certificate of Employment',
        'Document Request',
        'Profile Update',
        'Payroll Concern',
        'Employment Concern',
        'Other'
    ) NOT NULL,

    subject VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,

    status ENUM(
        'Pending',
        'Approved',
        'Rejected',
        'Completed'
    ) DEFAULT 'Pending',

    hr_remarks TEXT,

    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    resolved_at TIMESTAMP NULL,

    resolved_by INT NULL,

    FOREIGN KEY (employee_id)
        REFERENCES employees(employee_id),

    FOREIGN KEY (resolved_by)
        REFERENCES users(user_id)
);

CREATE TABLE academic_document_evaluations (
    evaluation_id INT AUTO_INCREMENT PRIMARY KEY,

    application_id INT NOT NULL,

    file_name VARCHAR(255) NOT NULL,
    original_file_name VARCHAR(255) NOT NULL,

    is_primary BOOLEAN NOT NULL DEFAULT FALSE,

    evaluation_status ENUM(
        'Pending',
        'Processing',
        'Evaluated',
        'Failed'
    ) NOT NULL DEFAULT 'Pending',

    document_valid BOOLEAN NOT NULL DEFAULT FALSE,
    confidence_score DECIMAL(5,2) NOT NULL DEFAULT 0,

    document_type VARCHAR(150),
    institution VARCHAR(255),
    degree VARCHAR(255),
    field_of_study VARCHAR(255),
    graduation_year VARCHAR(20),

    extracted_details JSON,
    concerns JSON,

    ai_summary TEXT,

    processed_at TIMESTAMP NULL DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_academic_evaluations_primary (
        application_id,
        is_primary
    ),

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id)
        ON DELETE CASCADE
);
