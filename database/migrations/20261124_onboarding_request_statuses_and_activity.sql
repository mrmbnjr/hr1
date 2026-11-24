-- ==========================================================
-- Explicit onboarding request statuses and activity log
--
-- Replaces the "Pending + submitted_at" convention with four
-- explicit states:
--
--     Requested  -> HR created the request, employee has not replied
--     Submitted  -> employee replied, HR has not reviewed it
--     Approved   -> HR accepted the submission
--     Rejected   -> HR returned the submission to the employee
--
-- The ENUM is widened first so no stored value is lost, existing
-- rows are mapped, then it is narrowed to the final four values.
-- ==========================================================

-- 1) Widen the ENUM with both old and new values.
ALTER TABLE onboarding_documents
    MODIFY COLUMN status
        ENUM('Pending','Requested','Submitted','Approved','Rejected')
        NULL DEFAULT 'Requested';

-- 2) Map old rows to the explicit vocabulary.
UPDATE onboarding_documents
SET status = 'Requested'
WHERE status IS NULL OR status = 'Pending' AND submitted_at IS NULL;

UPDATE onboarding_documents
SET status = 'Submitted'
WHERE status = 'Pending' AND submitted_at IS NOT NULL;

-- 3) Narrow to the final statuses and make the value explicit.
ALTER TABLE onboarding_documents
    MODIFY COLUMN status
        ENUM('Requested','Submitted','Approved','Rejected')
        NOT NULL DEFAULT 'Requested';

-- 4) Onboarding activity log.
CREATE TABLE IF NOT EXISTS onboarding_activity (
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
