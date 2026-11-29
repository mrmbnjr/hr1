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
    CONSTRAINT fk_onboarding_templates_position
        FOREIGN KEY (position_id) REFERENCES positions(position_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_templates_created_by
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
    CONSTRAINT fk_onboarding_template_phases_template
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
    CONSTRAINT fk_onboarding_template_tasks_phase
        FOREIGN KEY (template_phase_id) REFERENCES onboarding_template_phases(template_phase_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_template_tasks_assigned_user
        FOREIGN KEY (assigned_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_onboarding_template_tasks_prerequisite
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
    CONSTRAINT fk_onboarding_task_phases_onboarding
        FOREIGN KEY (onboarding_id) REFERENCES onboarding(onboarding_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_task_phases_unlocked_by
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
    CONSTRAINT fk_onboarding_tasks_onboarding
        FOREIGN KEY (onboarding_id) REFERENCES onboarding(onboarding_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_tasks_phase
        FOREIGN KEY (task_phase_id) REFERENCES onboarding_task_phases(task_phase_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_tasks_template_task
        FOREIGN KEY (template_task_id) REFERENCES onboarding_template_tasks(template_task_id) ON DELETE SET NULL,
    CONSTRAINT fk_onboarding_tasks_assigned_user
        FOREIGN KEY (assigned_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_onboarding_tasks_prerequisite
        FOREIGN KEY (prerequisite_task_id) REFERENCES onboarding_tasks(task_id) ON DELETE SET NULL,
    CONSTRAINT fk_onboarding_tasks_created_by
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
    CONSTRAINT fk_onboarding_task_submissions_task
        FOREIGN KEY (task_id) REFERENCES onboarding_tasks(task_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_task_submissions_submitter
        FOREIGN KEY (submitted_by) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_onboarding_task_submissions_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL
);

INSERT INTO onboarding_templates (template_name, is_default)
VALUES ('Standard Onboarding', TRUE);

SET @default_template_id = LAST_INSERT_ID();

INSERT INTO onboarding_template_phases
    (template_id, phase_number, phase_name, phase_description)
VALUES
    (@default_template_id, 1, 'Pre-boarding', 'Complete the essential steps before your first day.'),
    (@default_template_id, 2, 'Orientation', 'Get familiar with the team, workplace, and policies.'),
    (@default_template_id, 3, 'Account and Work Setup', 'Set up the accounts and tools needed for your role.'),
    (@default_template_id, 4, 'Role-based Training', 'Complete required safety and position-specific training.'),
    (@default_template_id, 5, 'Evaluation and Completion', 'Complete the final review and onboarding feedback.');

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Activate your account and change your temporary password',
       'Sign in using the account details provided and set a secure password.',
       'Account Setup', 'New Hire', 'HR Staff', TRUE, 0, 1
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 1;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Complete personal information and emergency contact',
       'Review your profile and provide current contact information.',
       'Form / Information', 'New Hire', 'HR Staff', TRUE, 0, 2
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 1;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Upload employment requirements',
       'Upload the documents requested by HR. Your submission will be reviewed.',
       'Document Upload', 'New Hire', 'HR Staff', TRUE, 0, 3
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 1;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Verify requirements and prepare uniform and ID',
       'Review submitted requirements and prepare the new hire materials.',
       'HR / Internal Action', 'HR Staff', 'HR Staff', TRUE, 0, 4
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 1;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Attend company orientation',
       'Attend the scheduled company orientation. Contact HR if you need to reschedule.',
       'Orientation / Event', 'New Hire', 'HR Staff', TRUE, NULL, 1
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 2;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Read and acknowledge the employee handbook',
       'Read the linked handbook and confirm that you have reviewed it.',
       'Acknowledgment', 'New Hire', 'Automatic', TRUE, NULL, 2
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 2;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Complete ESS profile and attendance setup',
       'Complete your employee self-service profile and attendance registration.',
       'Account Setup', 'New Hire', 'HR Staff', TRUE, NULL, 1
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 3;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Grant role-based system access',
       'Provide the system access required for the employee position.',
       'HR / Internal Action', 'HR Staff', 'HR Staff', TRUE, NULL, 2
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 3;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Complete workplace and food safety training',
       'Complete the required workplace and food safety training.',
       'Training', 'New Hire', 'Manager', TRUE, NULL, 1
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 4;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Shadow your assigned trainer',
       'Work with your assigned trainer and review the position-specific tasks.',
       'Training', 'New Hire', 'Manager', FALSE, NULL, 2
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 4;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Conduct the performance check and final onboarding review',
       'Manager submits the performance check; HR completes the final review.',
       'Evaluation', 'Manager', 'Manager', TRUE, NULL, 1
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 5;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Complete the final HR review and mark onboarding complete',
       'Review the checklist and mark onboarding complete after all required tasks are done.',
       'HR / Internal Action', 'HR Staff', 'HR Staff', TRUE, NULL, 2
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 5;

INSERT INTO onboarding_template_tasks
    (template_phase_id, title, instructions, task_type, assigned_to, verified_by, is_required, due_days_offset, sort_order)
SELECT template_phase_id, 'Submit onboarding feedback',
       'Share feedback about your onboarding experience.',
       'Form / Information', 'New Hire', 'HR Staff', FALSE, NULL, 3
FROM onboarding_template_phases WHERE template_id = @default_template_id AND phase_number = 5;

INSERT INTO onboarding_task_phases
    (onboarding_id, phase_number, phase_name, phase_description, status, unlocked_at)
SELECT o.onboarding_id, p.phase_number, p.phase_name, p.phase_description,
       IF(p.phase_number = 1, 'in-progress', 'locked'),
       IF(p.phase_number = 1, NOW(), NULL)
FROM onboarding o
INNER JOIN employees e ON e.application_id = o.application_id
INNER JOIN onboarding_template_phases p ON p.template_id = @default_template_id
WHERE NOT EXISTS (
    SELECT 1 FROM onboarding_task_phases current_phase
    WHERE current_phase.onboarding_id = o.onboarding_id
) AND o.onboarding_status <> 'Completed';

INSERT INTO onboarding_tasks
    (onboarding_id, task_phase_id, template_task_id, title, instructions, task_type, assigned_to,
     assigned_user_id, verified_by, is_required, due_date, resource_url, allowed_file_types,
     max_file_size_mb, schedule_at, location, facilitator, passing_score, sort_order, status)
SELECT o.onboarding_id, instance_phase.task_phase_id, template_task.template_task_id,
       template_task.title, template_task.instructions, template_task.task_type,
       template_task.assigned_to, template_task.assigned_user_id, template_task.verified_by,
       template_task.is_required,
       CASE WHEN template_task.due_days_offset IS NULL THEN NULL
            ELSE DATE_ADD(e.hire_date, INTERVAL template_task.due_days_offset DAY) END,
       template_task.resource_url, template_task.allowed_file_types, template_task.max_file_size_mb,
       template_task.schedule_at, template_task.location, template_task.facilitator,
       template_task.passing_score, template_task.sort_order,
       IF(instance_phase.status = 'in-progress', 'not-started', 'locked')
FROM onboarding o
INNER JOIN employees e ON e.application_id = o.application_id
INNER JOIN onboarding_task_phases instance_phase ON instance_phase.onboarding_id = o.onboarding_id
INNER JOIN onboarding_template_phases template_phase
    ON template_phase.template_id = @default_template_id
    AND template_phase.phase_number = instance_phase.phase_number
INNER JOIN onboarding_template_tasks template_task
    ON template_task.template_phase_id = template_phase.template_phase_id
WHERE NOT EXISTS (
    SELECT 1 FROM onboarding_tasks current_task
    WHERE current_task.onboarding_id = o.onboarding_id
);
