-- Move legacy onboarding document requests and submissions into the task workflow.
-- Uploaded files remain in storage/uploads/assigned-requests and are served through
-- the task download endpoint during and after this migration.

ALTER TABLE onboarding_task_submissions
    MODIFY COLUMN submitted_by INT NULL;

ALTER TABLE onboarding_tasks
    ADD COLUMN legacy_document_id INT NULL;

INSERT INTO onboarding_task_phases
    (onboarding_id, phase_number, phase_name, phase_description, status, unlocked_at, completed_at)
SELECT
    documents.onboarding_id,
    1,
    'Migrated Requests',
    'Tasks migrated from legacy onboarding document requests.',
    CASE
        WHEN SUM(documents.status <> 'Approved') > 0 THEN 'in-progress'
        ELSE 'completed'
    END,
    CASE
        WHEN SUM(documents.status <> 'Approved') > 0 THEN NOW()
        ELSE NULL
    END,
    CASE
        WHEN SUM(documents.status <> 'Approved') = 0 THEN NOW()
        ELSE NULL
    END
FROM onboarding_documents documents
WHERE NOT EXISTS (
    SELECT 1
    FROM onboarding_task_phases existing_phase
    WHERE existing_phase.onboarding_id = documents.onboarding_id
)
GROUP BY documents.onboarding_id;

INSERT INTO onboarding_task_phases
    (onboarding_id, phase_number, phase_name, phase_description, status, unlocked_at)
SELECT
    documents.onboarding_id,
    COALESCE(MAX(existing_phase.phase_number), 0) + 1,
    'Migrated Requests',
    'Tasks migrated from legacy onboarding document requests.',
    'in-progress',
    NOW()
FROM onboarding_documents documents
LEFT JOIN onboarding_task_phases existing_phase
    ON existing_phase.onboarding_id = documents.onboarding_id
WHERE documents.status IN ('Requested', 'Submitted', 'Rejected')
GROUP BY documents.onboarding_id
HAVING SUM(existing_phase.status = 'in-progress') = 0;

INSERT INTO onboarding_tasks (
    onboarding_id,
    task_phase_id,
    title,
    instructions,
    task_type,
    assigned_to,
    verified_by,
    is_required,
    due_date,
    allowed_file_types,
    max_file_size_mb,
    status,
    reviewer_remarks,
    completed_at,
    created_by,
    created_at,
    legacy_document_id
)
SELECT
    documents.onboarding_id,
    (
        SELECT phase.task_phase_id
        FROM onboarding_task_phases phase
        WHERE phase.onboarding_id = documents.onboarding_id
        ORDER BY
            (phase.status = 'in-progress') DESC,
            phase.phase_number DESC
        LIMIT 1
    ),
    LEFT(documents.document_name, 180),
    NULLIF(
        CONCAT_WS(
            '\n\n',
            NULLIF(CONCAT('Request type: ', documents.request_type), 'Request type: '),
            NULLIF(CONCAT('Priority: ', documents.priority), 'Priority: '),
            NULLIF(documents.instruction, '')
        ),
        ''
    ),
    CASE documents.action_type
        WHEN 'response' THEN 'Form / Information'
        WHEN 'confirmation' THEN 'Acknowledgment'
        ELSE 'Document Upload'
    END,
    'New Hire',
    'HR Staff',
    TRUE,
    documents.due_date,
    CASE
        WHEN documents.action_type = 'document' THEN 'pdf,doc,docx'
        ELSE NULL
    END,
    CASE
        WHEN documents.action_type = 'document' THEN 5
        ELSE NULL
    END,
    CASE documents.status
        WHEN 'Submitted' THEN 'submitted'
        WHEN 'Approved' THEN 'completed'
        WHEN 'Rejected' THEN 'needs-revision'
        ELSE 'not-started'
    END,
    documents.remarks,
    CASE
        WHEN documents.status = 'Approved'
            THEN COALESCE(documents.reviewed_at, documents.submitted_at)
        ELSE NULL
    END,
    documents.assigned_by,
    documents.created_at,
    documents.document_id
FROM onboarding_documents documents;

INSERT INTO onboarding_task_submissions (
    task_id,
    submitted_by,
    response_text,
    file_path,
    original_filename,
    submitted_at,
    reviewed_by,
    reviewed_at,
    review_result,
    reviewer_remarks
)
SELECT
    task.task_id,
    submitter.user_id,
    documents.response_text,
    CASE
        WHEN documents.file_path IS NULL OR documents.file_path = '' THEN NULL
        ELSE CONCAT(
            'storage/uploads/assigned-requests/',
            TRIM(LEADING '/' FROM documents.file_path)
        )
    END,
    CASE
        WHEN documents.file_path IS NULL OR documents.file_path = ''
            THEN NULL
        ELSE documents.document_name
    END,
    COALESCE(documents.submitted_at, documents.created_at),
    documents.reviewed_by,
    documents.reviewed_at,
    CASE documents.status
        WHEN 'Approved' THEN 'Approved'
        WHEN 'Rejected' THEN 'Needs Revision'
        ELSE NULL
    END,
    documents.remarks
FROM onboarding_documents documents
INNER JOIN onboarding_tasks task
    ON task.legacy_document_id = documents.document_id
LEFT JOIN users submitter
    ON submitter.employee_id = documents.employee_id
WHERE documents.status IN ('Submitted', 'Approved', 'Rejected')
    OR documents.submitted_at IS NOT NULL
    OR documents.file_path IS NOT NULL
    OR documents.response_text IS NOT NULL;

ALTER TABLE onboarding_activity
    ADD COLUMN task_id INT NULL AFTER onboarding_id;

UPDATE onboarding_activity activity
INNER JOIN onboarding_tasks task
    ON task.legacy_document_id = activity.document_id
SET activity.task_id = task.task_id
WHERE activity.document_id IS NOT NULL;

ALTER TABLE onboarding_activity
    DROP FOREIGN KEY onboarding_activity_ibfk_2,
    DROP INDEX idx_onboarding_activity_document,
    DROP COLUMN document_id,
    ADD INDEX idx_onboarding_activity_task (task_id),
    ADD CONSTRAINT fk_onboarding_activity_task
        FOREIGN KEY (task_id)
        REFERENCES onboarding_tasks(task_id)
        ON DELETE SET NULL;

DROP TABLE onboarding_documents;

ALTER TABLE onboarding_tasks
    DROP COLUMN legacy_document_id;
