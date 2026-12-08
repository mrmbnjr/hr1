-- Let self-attested onboarding tasks complete on submission.
--
-- Tasks the candidate finishes on their own (policy acknowledgments, employee
-- record forms, account/password setup, self-reported training) no longer need
-- a per-hire HR approval, so they are marked "Automatic". Uploads, assessments,
-- orientation events and staff actions keep their reviewer.
--
-- Only tasks still waiting on the candidate are switched, and only those still
-- on the default "HR Staff" routing: anything already submitted, completed or
-- waived keeps its current reviewer, and a deliberate Manager choice is kept.

UPDATE onboarding_template_tasks
SET verified_by = 'Automatic'
WHERE task_type IN ('Acknowledgment', 'Form / Information', 'Account Setup', 'Training')
  AND verified_by = 'HR Staff';

UPDATE onboarding_tasks
SET verified_by = 'Automatic'
WHERE task_type IN ('Acknowledgment', 'Form / Information', 'Account Setup', 'Training')
  AND verified_by = 'HR Staff'
  AND status IN ('locked', 'not-started', 'in-progress', 'needs-revision')
  AND is_removed = FALSE;
