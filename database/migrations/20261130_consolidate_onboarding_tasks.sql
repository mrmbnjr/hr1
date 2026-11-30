-- Consolidate legacy onboarding phase tracking into onboarding_task_phases.

INSERT INTO onboarding_task_phases
    (onboarding_id, phase_number, phase_name, phase_description, status, unlocked_at, completed_at)
SELECT
    legacy.onboarding_id,
    legacy.phase_number,
    legacy.phase_name,
    legacy.phase_description,
    CASE legacy.status
        WHEN 'completed' THEN 'completed'
        WHEN 'in-progress' THEN 'in-progress'
        ELSE 'locked'
    END,
    CASE WHEN legacy.status IN ('in-progress', 'completed') THEN NOW() ELSE NULL END,
    legacy.completed_at
FROM onboarding_phases legacy
WHERE NOT EXISTS (
    SELECT 1
    FROM onboarding_task_phases existing
    WHERE existing.onboarding_id = legacy.onboarding_id
      AND existing.phase_number = legacy.phase_number
);

ALTER TABLE onboarding
    DROP COLUMN system_access_setup_completed,
    DROP COLUMN orientation_setup_completed,
    DROP COLUMN document_submission_completed,
    DROP COLUMN document_verification_completed;

DROP TABLE onboarding_phases;
