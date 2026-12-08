<?php

namespace App\Models;

use Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;

class OnboardingTasks
{
    /**
     * Task types the candidate completes by themselves, so HR can accept the
     * submission automatically instead of reviewing it one by one.
     * Uploads, assessments, events and staff actions still need a person.
     */
    private const AUTO_VERIFIABLE_TYPES = [
        'Acknowledgment',
        'Form / Information',
        'Account Setup',
        'Training',
    ];

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function getOverview(): array
    {
        $stmt = $this->db->query("
            SELECT
                COUNT(DISTINCT CASE WHEN o.onboarding_status <> 'Completed' THEN o.onboarding_id END) AS active_hires,
                COUNT(DISTINCT CASE WHEN t.is_removed = FALSE AND t.status = 'submitted' THEN t.task_id END) AS pending_review,
                COUNT(DISTINCT CASE WHEN t.is_removed = FALSE AND t.status NOT IN ('completed', 'waived', 'locked')
                    AND t.due_date < CURDATE() THEN t.task_id END) AS overdue_tasks,
                COUNT(DISTINCT CASE WHEN o.onboarding_status = 'Completed' THEN o.onboarding_id END) AS completed_onboarding
            FROM onboarding o
            LEFT JOIN onboarding_tasks t ON t.onboarding_id = o.onboarding_id
        ");

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function getHireProgress(): array
    {
        return $this->db->query("
            SELECT
                o.onboarding_id,
                e.employee_id,
                e.position_id,
                e.hire_date,
                CONCAT_WS(' ', a.first_name, NULLIF(a.middle_name, ''), a.last_name) AS fullname,
                COALESCE(p.position_name, '—') AS position_name,
                COALESCE(phase.phase_name, 'Completed') AS current_phase,
                COUNT(CASE WHEN t.is_removed = FALSE THEN t.task_id END) AS task_count,
                SUM(t.is_removed = FALSE AND t.status IN ('completed', 'waived')) AS done_count,
                SUM(t.is_removed = FALSE AND t.status NOT IN ('completed', 'waived', 'locked') AND t.due_date < CURDATE()) AS overdue_count,
                o.onboarding_status
            FROM onboarding o
            LEFT JOIN employees e ON e.application_id = o.application_id
            LEFT JOIN applicants a ON a.applicant_id = e.applicant_id
            LEFT JOIN positions p ON p.position_id = e.position_id
            LEFT JOIN onboarding_task_phases phase
                ON phase.onboarding_id = o.onboarding_id AND phase.status = 'in-progress'
            LEFT JOIN onboarding_tasks t ON t.onboarding_id = o.onboarding_id
            GROUP BY o.onboarding_id, e.employee_id, e.position_id, e.hire_date,
                a.first_name, a.middle_name, a.last_name, p.position_name, phase.phase_name, o.onboarding_status
            ORDER BY o.onboarding_id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTaskQueue(?int $assignedUserId = null, ?string $role = null, ?string $status = null): array
    {
        $sql = "
            SELECT
                t.*,
                tp.phase_name,
                CONCAT_WS(' ', a.first_name, NULLIF(a.middle_name, ''), a.last_name) AS employee_name,
                e.employee_id,
                COALESCE(p.position_name, '—') AS position_name,
                (t.due_date IS NOT NULL AND t.due_date < CURDATE()
                    AND t.status NOT IN ('completed', 'waived', 'locked')) AS is_overdue
            FROM onboarding_tasks t
            INNER JOIN onboarding_task_phases tp ON tp.task_phase_id = t.task_phase_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            LEFT JOIN employees e ON e.application_id = o.application_id
            LEFT JOIN applicants a ON a.applicant_id = e.applicant_id
            LEFT JOIN positions p ON p.position_id = e.position_id
            WHERE 1 = 1
                AND t.is_removed = FALSE
        ";
        $params = [];

        if ($status === 'submitted') {
            if ($role === 'HR') {
                $sql .= " AND t.verified_by = 'HR Staff'";
            } elseif ($role === 'MGR') {
                $sql .= " AND t.verified_by = 'Manager'";
            }
        } elseif ($assignedUserId !== null && in_array($role, ['HR', 'MGR'], true)) {
            $assignedRole = $role === 'MGR' ? 'Manager' : 'HR Staff';
            $sql .= ' AND (t.assigned_user_id = ? OR (t.assigned_user_id IS NULL AND t.assigned_to = ?))';
            $params[] = $assignedUserId;
            $params[] = $assignedRole;
        } elseif ($role === 'ADMIN') {
            $sql .= " AND t.assigned_to IN ('HR Staff', 'Manager')";
        }

        if ($status !== null && $status !== '') {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }

        $sql .= " ORDER BY (t.status = 'submitted') DESC, t.due_date IS NULL, t.due_date ASC, tp.phase_number, t.sort_order, t.task_id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmployeeTasks(int $employeeId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                t.*,
                tp.phase_name,
                tp.phase_number,
                tp.phase_description,
                tp.status AS phase_status,
                (t.due_date IS NOT NULL AND t.due_date < CURDATE()
                    AND t.status NOT IN ('completed', 'waived', 'locked')) AS is_overdue,
                (
                    SELECT s.reviewer_remarks
                    FROM onboarding_task_submissions s
                    WHERE s.task_id = t.task_id
                    ORDER BY s.submitted_at DESC
                    LIMIT 1
                ) AS latest_remarks,
                (
                    SELECT COUNT(*)
                    FROM onboarding_task_submissions s
                    WHERE s.task_id = t.task_id
                ) AS submission_count,
                (
                    SELECT s.submission_id
                    FROM onboarding_task_submissions s
                    WHERE s.task_id = t.task_id
                    ORDER BY s.submitted_at DESC
                    LIMIT 1
                ) AS latest_submission_id,
                (
                    SELECT s.original_filename
                    FROM onboarding_task_submissions s
                    WHERE s.task_id = t.task_id
                    ORDER BY s.submitted_at DESC
                    LIMIT 1
                ) AS latest_filename
            FROM onboarding_tasks t
            INNER JOIN onboarding_task_phases tp ON tp.task_phase_id = t.task_phase_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE e.employee_id = ?
                AND t.is_removed = FALSE
            ORDER BY tp.phase_number, t.sort_order, t.task_id
        ");
        $stmt->execute([$employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmployeeTaskPhases(int $employeeId): array
    {
        $stmt = $this->db->prepare("
            SELECT phase.*
            FROM onboarding_task_phases phase
            INNER JOIN onboarding o ON o.onboarding_id = phase.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE e.employee_id = ?
            ORDER BY phase.phase_number
        ");
        $stmt->execute([$employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmployeeTaskHistory(int $employeeId): array
    {
        $stmt = $this->db->prepare("
            SELECT s.submission_id, s.task_id, s.submitted_at, s.review_result, s.reviewer_remarks, s.original_filename
            FROM onboarding_task_submissions s
            INNER JOIN onboarding_tasks t ON t.task_id = s.task_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE e.employee_id = ?
                AND t.is_removed = FALSE
            ORDER BY s.task_id, s.submitted_at DESC
        ");
        $stmt->execute([$employeeId]);
        $history = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $history[(int) $entry['task_id']][] = $entry;
        }

        return $history;
    }

    public function getOnboardingTasks(int $onboardingId): array
    {
        $stmt = $this->db->prepare("
            SELECT t.*, tp.phase_name,
                (t.due_date IS NOT NULL AND t.due_date < CURDATE()
                    AND t.status NOT IN ('completed', 'waived', 'locked')) AS is_overdue,
                (SELECT COUNT(*) FROM onboarding_task_submissions s WHERE s.task_id = t.task_id) AS submission_count
            FROM onboarding_tasks t
            INNER JOIN onboarding_task_phases tp ON tp.task_phase_id = t.task_phase_id
            WHERE t.onboarding_id = ? AND t.is_removed = FALSE
            ORDER BY tp.phase_number, t.sort_order, t.task_id
        ");
        $stmt->execute([$onboardingId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTemplates(): array
    {
        return $this->db->query("
            SELECT ot.*, p.position_name,
                (SELECT COUNT(*) FROM onboarding_template_phases op WHERE op.template_id = ot.template_id) AS phase_count,
                (SELECT COUNT(*) FROM onboarding_template_tasks ott
                    INNER JOIN onboarding_template_phases op ON op.template_phase_id = ott.template_phase_id
                    WHERE op.template_id = ot.template_id) AS task_count
            FROM onboarding_templates ot
            LEFT JOIN positions p ON p.position_id = ot.position_id
            WHERE ot.is_active = TRUE
            ORDER BY ot.is_default DESC, p.position_name, ot.template_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPositions(): array
    {
        return $this->db->query("
            SELECT position_id, position_name
            FROM positions
            ORDER BY position_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTemplate(int $templateId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM onboarding_templates WHERE template_id = ? AND is_active = TRUE');
        $stmt->execute([$templateId]);
        $template = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$template) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT op.*,
                (SELECT COUNT(*) FROM onboarding_template_tasks t WHERE t.template_phase_id = op.template_phase_id) AS task_count
            FROM onboarding_template_phases op
            WHERE op.template_id = ?
            ORDER BY op.phase_number
        ");
        $stmt->execute([$templateId]);
        $template['phases'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $this->db->prepare("
            SELECT t.*, p.phase_name
            FROM onboarding_template_tasks t
            INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
            WHERE p.template_id = ?
            ORDER BY p.phase_number, t.sort_order, t.template_task_id
        ");
        $stmt->execute([$templateId]);
        $template['tasks'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $template;
    }

    public function getAvailableStaff(): array
    {
        return $this->db->query("
            SELECT u.user_id, u.username, r.role_code
            FROM users u
            INNER JOIN roles r ON r.role_id = u.role_id
            WHERE u.status = 'Active' AND r.role_code IN ('ADMIN', 'HR', 'MGR')
            ORDER BY u.username
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createTemplate(string $name, ?int $positionId, int $createdBy): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            throw new RuntimeException('Enter a template name of 1 to 150 characters.');
        }

        $existing = $this->db->prepare($positionId === null
            ? 'SELECT 1 FROM onboarding_templates WHERE is_default = TRUE AND is_active = TRUE LIMIT 1'
            : 'SELECT 1 FROM onboarding_templates WHERE position_id = ? AND is_active = TRUE LIMIT 1');
        $existing->execute($positionId === null ? [] : [$positionId]);
        if ($existing->fetchColumn()) {
            throw new RuntimeException('An active template already exists for that position. Select it to edit its tasks.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO onboarding_templates (template_name, position_id, is_default, created_by)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$name, $positionId, $positionId === null, $createdBy]);

        return (int) $this->db->lastInsertId();
    }

    public function deactivateTemplate(int $templateId): void
    {
        $stmt = $this->db->prepare('SELECT is_default, is_active FROM onboarding_templates WHERE template_id = ?');
        $stmt->execute([$templateId]);
        $template = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$template || !(bool) $template['is_active']) {
            throw new RuntimeException('The selected task list is no longer available.');
        }
        if ((bool) $template['is_default']) {
            throw new RuntimeException('The All positions task list cannot be removed.');
        }

        $this->db->prepare('UPDATE onboarding_templates SET is_active = FALSE WHERE template_id = ?')
            ->execute([$templateId]);
    }

    public function addPhase(int $templateId, string $name, string $description): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Enter a phase name of 1 to 100 characters.');
        }

        $stmt = $this->db->prepare('SELECT COALESCE(MAX(phase_number), 0) + 1 FROM onboarding_template_phases WHERE template_id = ?');
        $stmt->execute([$templateId]);
        $number = (int) $stmt->fetchColumn();

        if ($number > 20) {
            throw new RuntimeException('A template can contain at most 20 phases.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO onboarding_template_phases (template_id, phase_number, phase_name, phase_description)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$templateId, $number, $name, trim($description) ?: null]);
    }

    public function updateTemplatePhase(int $templateId, int $phaseId, string $name, string $description): void
    {
        $name = trim($name);
        $description = trim($description);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Enter a phase name of 1 to 100 characters.');
        }

        $check = $this->db->prepare('SELECT 1 FROM onboarding_template_phases WHERE template_phase_id = ? AND template_id = ?');
        $check->execute([$phaseId, $templateId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('The selected phase could not be found in this task list.');
        }

        $stmt = $this->db->prepare('UPDATE onboarding_template_phases SET phase_name = ?, phase_description = ? WHERE template_phase_id = ? AND template_id = ?');
        $stmt->execute([$name, $description !== '' ? $description : null, $phaseId, $templateId]);
    }

    public function deleteTemplatePhase(int $templateId, int $phaseId): void
    {
        $this->db->beginTransaction();
        try {
            $phase = $this->db->prepare('SELECT template_phase_id FROM onboarding_template_phases WHERE template_phase_id = ? AND template_id = ? FOR UPDATE');
            $phase->execute([$phaseId, $templateId]);
            if (!$phase->fetchColumn()) {
                throw new RuntimeException('The selected phase could not be found in this task list.');
            }

            $taskCount = $this->db->prepare('SELECT COUNT(*) FROM onboarding_template_tasks WHERE template_phase_id = ?');
            $taskCount->execute([$phaseId]);
            if ((int) $taskCount->fetchColumn() > 0) {
                throw new RuntimeException('Delete the tasks in this phase before deleting the phase.');
            }

            $delete = $this->db->prepare('DELETE FROM onboarding_template_phases WHERE template_phase_id = ? AND template_id = ?');
            $delete->execute([$phaseId, $templateId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function saveTemplateTask(array $data, ?int $taskId = null): void
    {
        $allowedTypes = [
            'Document Upload', 'Form / Information', 'Acknowledgment', 'Orientation / Event',
            'Training', 'Quiz / Assessment', 'Account Setup', 'HR / Internal Action', 'Evaluation',
        ];
        $assignedRoles = ['New Hire', 'HR Staff', 'Manager'];
        $verifiers = ['HR Staff', 'Manager', 'Automatic'];
        $title = trim((string) ($data['title'] ?? ''));
        $phaseId = (int) ($data['template_phase_id'] ?? 0);
        $taskType = (string) ($data['task_type'] ?? '');
        $assignedTo = (string) ($data['assigned_to'] ?? '');
        $verifiedBy = (string) ($data['verified_by'] ?? '');
        $assignedUserId = (int) ($data['assigned_user_id'] ?? 0);
        $prerequisiteId = (int) ($data['prerequisite_template_task_id'] ?? 0);

        $templateId = (int) ($data['template_id'] ?? 0);
        if ($title === '' || mb_strlen($title) > 180 || $phaseId < 1 || $templateId < 1
            || !in_array($taskType, $allowedTypes, true)
            || !in_array($assignedTo, $assignedRoles, true)
            || !in_array($verifiedBy, $verifiers, true)) {
            throw new RuntimeException('Complete the required task fields with valid values.');
        }

        $phaseCheck = $this->db->prepare('SELECT 1 FROM onboarding_template_phases WHERE template_phase_id = ? AND template_id = ?');
        $phaseCheck->execute([$phaseId, $templateId]);
        if (!$phaseCheck->fetchColumn()) {
            throw new RuntimeException('The selected phase does not belong to this template.');
        }
        if ($taskId !== null) {
            $taskCheck = $this->db->prepare("
                SELECT 1 FROM onboarding_template_tasks t
                INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
                WHERE t.template_task_id = ? AND p.template_id = ?
            ");
            $taskCheck->execute([$taskId, $templateId]);
            if (!$taskCheck->fetchColumn()) {
                throw new RuntimeException('The selected task does not belong to this template.');
            }
        }
        if ($prerequisiteId > 0) {
            $prerequisiteCheck = $this->db->prepare("
                SELECT t.prerequisite_template_task_id
                FROM onboarding_template_tasks t
                INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
                WHERE t.template_task_id = ? AND p.template_id = ? AND p.template_phase_id = ?
            ");
            $prerequisiteCheck->execute([$prerequisiteId, $templateId, $phaseId]);
            $cursor = $prerequisiteCheck->fetchColumn();
            if ($cursor === false || $prerequisiteId === $taskId) {
                throw new RuntimeException('Choose a different prerequisite task from the same phase.');
            }
            $visited = [];
            while ($cursor !== null && $cursor !== false && (int) $cursor > 0) {
                $cursor = (int) $cursor;
                if ($cursor === $taskId || isset($visited[$cursor])) {
                    throw new RuntimeException('Task prerequisites cannot create a cycle.');
                }
                $visited[$cursor] = true;
                $next = $this->db->prepare('SELECT prerequisite_template_task_id FROM onboarding_template_tasks WHERE template_task_id = ?');
                $next->execute([$cursor]);
                $cursor = $next->fetchColumn();
            }
        }
        if ($verifiedBy === 'Automatic' && !in_array($taskType, self::AUTO_VERIFIABLE_TYPES, true)) {
            throw new RuntimeException('Only acknowledgments, forms, account setup, and training tasks can be completed automatically.');
        }
        if ($taskType === 'Acknowledgment' && $verifiedBy !== 'Automatic') {
            throw new RuntimeException('Acknowledgment tasks are completed when the candidate submits agreement.');
        }
        $this->validateAssignedUser($assignedTo, $assignedUserId);
        $resourceUrl = $this->resourceUrlOrNull((string) ($data['resource_url'] ?? ''));

        $dueOffset = trim((string) ($data['due_days_offset'] ?? ''));
        if ($dueOffset !== '' && (!preg_match('/^-?\d{1,4}$/', $dueOffset) || abs((int) $dueOffset) > 3650)) {
            throw new RuntimeException('Relative due dates must be between -3650 and 3650 days.');
        }

        $score = trim((string) ($data['passing_score'] ?? ''));
        if ($score !== '' && (!ctype_digit($score) || (int) $score > 100)) {
            throw new RuntimeException('Passing score must be between 0 and 100.');
        }
        if ($score !== '' && $taskType !== 'Quiz / Assessment') {
            throw new RuntimeException('Passing score applies only to quiz and assessment tasks.');
        }
        if ($taskType === 'Quiz / Assessment' && $score === '') {
            throw new RuntimeException('Set a passing score for quiz and assessment tasks.');
        }

        $fileSize = trim((string) ($data['max_file_size_mb'] ?? ''));
        if ($fileSize !== '' && (!ctype_digit($fileSize) || (int) $fileSize < 1 || (int) $fileSize > 100)) {
            throw new RuntimeException('Maximum upload size must be between 1 and 100 MB.');
        }

        $values = [
            $phaseId,
            $title,
            $prerequisiteId ?: null,
            trim((string) ($data['instructions'] ?? '')) ?: null,
            $taskType,
            $assignedTo,
            $assignedUserId ?: null,
            $verifiedBy,
            isset($data['is_required']) ? 1 : 0,
            $dueOffset === '' ? null : (int) $dueOffset,
            $resourceUrl,
            trim((string) ($data['allowed_file_types'] ?? '')) ?: null,
            $fileSize === '' ? null : (int) $fileSize,
            $this->dateTimeOrNull((string) ($data['schedule_at'] ?? '')),
            trim((string) ($data['location'] ?? '')) ?: null,
            trim((string) ($data['facilitator'] ?? '')) ?: null,
            $score === '' ? null : (int) $score,
        ];

        if ($taskId === null) {
            $sortStmt = $this->db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM onboarding_template_tasks WHERE template_phase_id = ?');
            $sortStmt->execute([$phaseId]);
            $sortOrder = (int) $sortStmt->fetchColumn();
            $stmt = $this->db->prepare("
                INSERT INTO onboarding_template_tasks
                    (template_phase_id, title, prerequisite_template_task_id, instructions, task_type, assigned_to, assigned_user_id, verified_by, is_required,
                     due_days_offset, resource_url, allowed_file_types, max_file_size_mb, schedule_at,
                     location, facilitator, passing_score, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute(array_merge($values, [$sortOrder]));
        } else {
            $stmt = $this->db->prepare("
                UPDATE onboarding_template_tasks
                SET template_phase_id = ?, title = ?, prerequisite_template_task_id = ?, instructions = ?, task_type = ?, assigned_to = ?,
                    assigned_user_id = ?, verified_by = ?, is_required = ?, due_days_offset = ?, resource_url = ?,
                    allowed_file_types = ?, max_file_size_mb = ?, schedule_at = ?, location = ?,
                    facilitator = ?, passing_score = ?
                WHERE template_task_id = ?
            ");
            $stmt->execute(array_merge($values, [$taskId]));
        }
    }

    public function deleteTemplateTask(int $taskId, int $templateId): void
    {
        $stmt = $this->db->prepare("
            DELETE t FROM onboarding_template_tasks t
            INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
            WHERE t.template_task_id = ? AND p.template_id = ?
        ");
        $stmt->execute([$taskId, $templateId]);
    }

    public function removeTask(int $taskId, int $onboardingId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                UPDATE onboarding_tasks
                SET is_removed = TRUE
                WHERE task_id = ? AND onboarding_id = ? AND is_removed = FALSE
            ");
            $stmt->execute([$taskId, $onboardingId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Task not found for this onboarding record.');
            }

            $this->db->prepare("
                UPDATE onboarding_tasks task
                INNER JOIN onboarding_task_phases phase ON phase.task_phase_id = task.task_phase_id
                SET task.prerequisite_task_id = NULL,
                    task.status = IF(phase.status = 'in-progress' AND task.status = 'locked', 'not-started', task.status)
                WHERE task.prerequisite_task_id = ? AND task.is_removed = FALSE
            ")->execute([$taskId]);
            $this->refreshProgress($onboardingId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function moveTemplateTask(int $taskId, int $templateId, string $direction): void
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new RuntimeException('Choose a valid task order action.');
        }
        $stmt = $this->db->prepare("
            SELECT t.template_phase_id, t.sort_order
            FROM onboarding_template_tasks t
            INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
            WHERE t.template_task_id = ? AND p.template_id = ?
        ");
        $stmt->execute([$taskId, $templateId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new RuntimeException('Task not found in this template.');
        }

        $operator = $direction === 'up' ? '<' : '>';
        $order = $direction === 'up' ? 'DESC' : 'ASC';
        $neighbor = $this->db->prepare("
            SELECT template_task_id, sort_order
            FROM onboarding_template_tasks
            WHERE template_phase_id = ? AND sort_order {$operator} ?
            ORDER BY sort_order {$order}, template_task_id {$order}
            LIMIT 1
        ");
        $neighbor->execute([(int) $task['template_phase_id'], (int) $task['sort_order']]);
        $other = $neighbor->fetch(PDO::FETCH_ASSOC);
        if (!$other) {
            return;
        }

        $this->db->beginTransaction();
        try {
            $update = $this->db->prepare('UPDATE onboarding_template_tasks SET sort_order = ? WHERE template_task_id = ?');
            $update->execute([(int) $other['sort_order'], $taskId]);
            $update->execute([(int) $task['sort_order'], (int) $other['template_task_id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function copyTemplateForNewHire(int $onboardingId, int $positionId, string $hireDate, ?int $forcedTemplateId = null): void
    {
        $check = $this->db->prepare('SELECT 1 FROM onboarding_task_phases WHERE onboarding_id = ? LIMIT 1');
        $check->execute([$onboardingId]);
        if ($check->fetchColumn()) {
            return;
        }

        if ($forcedTemplateId !== null) {
            $templateStmt = $this->db->prepare("
                SELECT template_id
                FROM onboarding_templates
                WHERE template_id = ? AND is_active = TRUE
                    AND (position_id = ? OR position_id IS NULL)
                LIMIT 1
            ");
            $templateStmt->execute([$forcedTemplateId, $positionId]);
        } else {
            $templateStmt = $this->db->prepare("
                SELECT template_id
                FROM onboarding_templates
                WHERE is_active = TRUE AND (position_id = ? OR (position_id IS NULL AND is_default = TRUE))
                ORDER BY (position_id = ?) DESC
                LIMIT 1
            ");
            $templateStmt->execute([$positionId, $positionId]);
        }
        $templateId = (int) $templateStmt->fetchColumn();
        if ($templateId < 1) {
            if ($forcedTemplateId !== null) {
                throw new RuntimeException('The selected template does not apply to this position.');
            }
            return;
        }

        $phaseStmt = $this->db->prepare("
            SELECT * FROM onboarding_template_phases
            WHERE template_id = ? ORDER BY phase_number
        ");
        $phaseStmt->execute([$templateId]);
        $phases = $phaseStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$phases) {
            if ($forcedTemplateId !== null) {
                throw new RuntimeException('The selected template does not contain any phases.');
            }
            return;
        }

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $phaseIds = [];
            $taskIds = [];
            foreach ($phases as $index => $phase) {
                $insertPhase = $this->db->prepare("
                    INSERT INTO onboarding_task_phases
                        (onboarding_id, phase_number, phase_name, phase_description, status, unlocked_at)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $phaseStatus = $index === 0 ? 'in-progress' : 'locked';
                $insertPhase->execute([
                    $onboardingId,
                    $phase['phase_number'],
                    $phase['phase_name'],
                    $phase['phase_description'],
                    $phaseStatus,
                    $index === 0 ? date('Y-m-d H:i:s') : null,
                ]);
                $phaseIds[(int) $phase['template_phase_id']] = (int) $this->db->lastInsertId();
            }

            $taskStmt = $this->db->prepare("
                SELECT t.*
                FROM onboarding_template_tasks t
                INNER JOIN onboarding_template_phases p ON p.template_phase_id = t.template_phase_id
                WHERE p.template_id = ?
                ORDER BY p.phase_number, t.sort_order, t.template_task_id
            ");
            $taskStmt->execute([$templateId]);
            $templates = $taskStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($templates as $task) {
                $phaseIndex = (int) $this->getPhaseNumber((int) $task['template_phase_id'], $phases) - 1;
                $phaseIsUnlocked = $phaseIndex === 0;
                $dueDate = null;
                if ($task['due_days_offset'] !== null) {
                    $dueDate = (new DateTimeImmutable($hireDate))
                        ->modify(((int) $task['due_days_offset'] >= 0 ? '+' : '') . (int) $task['due_days_offset'] . ' days')
                        ->format('Y-m-d');
                }

                $insertTask = $this->db->prepare("
                    INSERT INTO onboarding_tasks
                        (onboarding_id, task_phase_id, template_task_id, title, instructions, task_type,
                         assigned_to, assigned_user_id, verified_by, is_required, due_date, resource_url, allowed_file_types,
                         max_file_size_mb, schedule_at, location, facilitator, passing_score, sort_order, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insertTask->execute([
                    $onboardingId,
                    $phaseIds[(int) $task['template_phase_id']],
                    $task['template_task_id'],
                    $task['title'],
                    $task['instructions'],
                    $task['task_type'],
                    $task['assigned_to'],
                    $task['assigned_user_id'],
                    $task['verified_by'],
                    $task['is_required'],
                    $dueDate,
                    $task['resource_url'],
                    $task['allowed_file_types'],
                    $task['max_file_size_mb'],
                    $task['schedule_at'],
                    $task['location'],
                    $task['facilitator'],
                    $task['passing_score'],
                    $task['sort_order'],
                    $phaseIsUnlocked ? 'not-started' : 'locked',
                ]);
                $taskIds[(int) $task['template_task_id']] = (int) $this->db->lastInsertId();
            }

            foreach ($templates as $task) {
                $prerequisiteTemplateId = (int) ($task['prerequisite_template_task_id'] ?? 0);
                if ($prerequisiteTemplateId > 0 && isset($taskIds[$prerequisiteTemplateId])) {
                    $update = $this->db->prepare('UPDATE onboarding_tasks SET prerequisite_task_id = ? WHERE task_id = ?');
                    $update->execute([$taskIds[$prerequisiteTemplateId], $taskIds[(int) $task['template_task_id']]]);
                    $this->db->prepare("UPDATE onboarding_tasks SET status = 'locked' WHERE task_id = ?")
                        ->execute([$taskIds[(int) $task['template_task_id']]]);
                }
            }

            $this->refreshProgress($onboardingId);
            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function addCustomTask(int $onboardingId, array $data, int $actorId): void
    {
        $phaseId = (int) ($data['task_phase_id'] ?? 0);
        $title = trim((string) ($data['title'] ?? ''));
        $taskType = (string) ($data['task_type'] ?? 'Form / Information');
        $assignedTo = (string) ($data['assigned_to'] ?? 'New Hire');
        $verifiedBy = (string) ($data['verified_by'] ?? 'HR Staff');
        if ($phaseId < 1 || $title === '' || mb_strlen($title) > 180
            || !in_array($taskType, ['Document Upload', 'Form / Information', 'Acknowledgment', 'Orientation / Event', 'Training', 'Quiz / Assessment', 'Account Setup', 'HR / Internal Action', 'Evaluation'], true)
            || !in_array($assignedTo, ['New Hire', 'HR Staff', 'Manager'], true)
            || !in_array($verifiedBy, ['HR Staff', 'Manager', 'Automatic'], true)) {
            throw new RuntimeException('Complete the required task fields with valid values.');
        }
        if ($verifiedBy === 'Automatic' && !in_array($taskType, self::AUTO_VERIFIABLE_TYPES, true)) {
            throw new RuntimeException('Only acknowledgments, forms, account setup, and training tasks can be completed automatically.');
        }
        if ($taskType === 'Acknowledgment' && $verifiedBy !== 'Automatic') {
            throw new RuntimeException('Acknowledgment tasks are completed when the candidate submits agreement.');
        }

        $phase = $this->db->prepare("SELECT status FROM onboarding_task_phases WHERE task_phase_id = ? AND onboarding_id = ?");
        $phase->execute([$phaseId, $onboardingId]);
        $phaseStatus = $phase->fetchColumn();
        if ($phaseStatus === false) {
            throw new RuntimeException('The selected phase does not belong to this hire.');
        }
        if ($phaseStatus === 'completed') {
            throw new RuntimeException('Add custom tasks to an active or upcoming phase, not a completed phase.');
        }

        $assignedUserId = (int) ($data['assigned_user_id'] ?? 0);
        $this->validateAssignedUser($assignedTo, $assignedUserId);
        $dueDate = trim((string) ($data['due_date'] ?? ''));
        if ($dueDate !== '' && !$this->isValidDate($dueDate)) {
            throw new RuntimeException('Enter a valid due date.');
        }
        $resourceUrl = $this->resourceUrlOrNull((string) ($data['resource_url'] ?? ''));
        $passingScore = trim((string) ($data['passing_score'] ?? ''));
        if ($passingScore !== '' && (!ctype_digit($passingScore) || (int) $passingScore > 100 || $taskType !== 'Quiz / Assessment')) {
            throw new RuntimeException('Passing score must be between 0 and 100 and applies only to assessments.');
        }
        if ($taskType === 'Quiz / Assessment' && $passingScore === '') {
            throw new RuntimeException('Set a passing score for quiz and assessment tasks.');
        }
        $maxFileSize = trim((string) ($data['max_file_size_mb'] ?? ''));
        if ($maxFileSize !== '' && (!ctype_digit($maxFileSize) || (int) $maxFileSize < 1 || (int) $maxFileSize > 100)) {
            throw new RuntimeException('Maximum upload size must be between 1 and 100 MB.');
        }
        $scheduleAt = $this->dateTimeOrNull((string) ($data['schedule_at'] ?? ''));
        $sortStmt = $this->db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM onboarding_tasks WHERE task_phase_id = ?');
        $sortStmt->execute([$phaseId]);
        $sortOrder = (int) $sortStmt->fetchColumn();
        $stmt = $this->db->prepare("
            INSERT INTO onboarding_tasks
                (onboarding_id, task_phase_id, title, instructions, task_type, assigned_to, assigned_user_id,
                 verified_by, is_required, due_date, resource_url, allowed_file_types, max_file_size_mb,
                 schedule_at, location, facilitator, passing_score, status, created_by, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $onboardingId,
            $phaseId,
            $title,
            trim((string) ($data['instructions'] ?? '')) ?: null,
            $taskType,
            $assignedTo,
            $assignedUserId,
            $verifiedBy,
            isset($data['is_required']) ? 1 : 0,
            $dueDate ?: null,
            $resourceUrl,
            trim((string) ($data['allowed_file_types'] ?? '')) ?: null,
            $maxFileSize === '' ? null : (int) $maxFileSize,
            $scheduleAt,
            trim((string) ($data['location'] ?? '')) ?: null,
            trim((string) ($data['facilitator'] ?? '')) ?: null,
            $passingScore === '' ? null : (int) $passingScore,
            $phaseStatus === 'locked' ? 'locked' : 'not-started',
            $actorId,
            $sortOrder,
        ]);
    }

    public function updateTaskStatus(int $taskId, string $action, int $actorId, string $actorRole, string $remark = ''): void
    {
        $stmt = $this->db->prepare("
            SELECT t.*, tp.status AS phase_status
            FROM onboarding_tasks t
            INNER JOIN onboarding_task_phases tp ON tp.task_phase_id = t.task_phase_id
            WHERE t.task_id = ? AND t.is_removed = FALSE
        ");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new RuntimeException('Task not found.');
        }

        $this->db->beginTransaction();
        try {
            if ($action === 'approve' || $action === 'return') {
                if ($task['status'] !== 'submitted') {
                    throw new RuntimeException('Only submitted tasks can be reviewed.');
                }
                if (
                    ($task['verified_by'] === 'HR Staff' && !in_array($actorRole, ['HR', 'ADMIN'], true))
                    || ($task['verified_by'] === 'Manager' && !in_array($actorRole, ['MGR', 'ADMIN'], true))
                ) {
                    throw new RuntimeException('Your role is not authorized to review this task.');
                }
                if ($action === 'return' && trim($remark) === '') {
                    throw new RuntimeException('A reason is required when returning a task.');
                }
                if ($action === 'approve' && $task['task_type'] === 'Quiz / Assessment') {
                    $submission = $this->getLatestSubmission($taskId);
                    $score = $submission ? (int) $submission['response_text'] : -1;
                    if ($score < (int) ($task['passing_score'] ?? 0)) {
                        throw new RuntimeException('The submitted assessment score does not meet the passing score.');
                    }
                }
                if ($task['verified_by'] === 'Automatic') {
                    throw new RuntimeException('This task does not require manual review.');
                }
                $status = $action === 'approve' ? 'completed' : 'needs-revision';
                $update = $this->db->prepare('
                    UPDATE onboarding_tasks
                    SET status = ?, reviewer_remarks = ?, completed_at = ?
                    WHERE task_id = ?
                ');
                $update->execute([
                    $status,
                    trim($remark) ?: null,
                    $status === 'completed' ? date('Y-m-d H:i:s') : null,
                    $taskId,
                ]);
                $this->reviewLatestSubmission(
                    $taskId,
                    $actorId,
                    $action === 'approve' ? 'Approved' : 'Needs Revision',
                    $remark
                );
            } elseif ($action === 'complete') {
                if (
                    !in_array($task['assigned_to'], ['HR Staff', 'Manager'], true)
                    || !in_array($task['phase_status'], ['in-progress', 'completed'], true)
                    || !in_array($task['status'], ['not-started', 'in-progress'], true)
                ) {
                    throw new RuntimeException('This task cannot be completed by staff right now.');
                }
                $assignedRole = $task['assigned_to'] === 'Manager' ? 'MGR' : 'HR';
                if (!in_array($actorRole, [$assignedRole, 'ADMIN'], true)) {
                    throw new RuntimeException('Your role is not assigned to this task.');
                }
                if ((int) ($task['assigned_user_id'] ?? 0) > 0 && (int) $task['assigned_user_id'] !== $actorId) {
                    throw new RuntimeException('This task is assigned to another staff member.');
                }
                if ($task['task_type'] === 'Evaluation' && trim($remark) === '') {
                    throw new RuntimeException('Enter the evaluation result before completing this task.');
                }
                $update = $this->db->prepare("
                    UPDATE onboarding_tasks
                    SET status = 'completed', completed_at = NOW(), reviewer_remarks = ?
                    WHERE task_id = ?
                ");
                $update->execute([trim($remark) ?: null, $taskId]);
            } elseif ($action === 'waive') {
                if (!in_array($actorRole, ['HR', 'ADMIN'], true)) {
                    throw new RuntimeException('Only HR can waive onboarding tasks.');
                }
                if (in_array($task['status'], ['completed', 'waived'], true)) {
                    throw new RuntimeException('Completed or already waived tasks cannot be waived again.');
                }
                if (trim($remark) === '') {
                    throw new RuntimeException('A reason is required to waive a task.');
                }
                $update = $this->db->prepare("
                    UPDATE onboarding_tasks
                    SET status = 'waived', waiver_reason = ?, completed_at = NOW()
                    WHERE task_id = ?
                ");
                $update->execute([trim($remark), $taskId]);
            } else {
                throw new RuntimeException('Unsupported task action.');
            }

            $this->unlockPrerequisiteTasks((int) $task['onboarding_id']);
            $this->refreshProgress((int) $task['onboarding_id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function updateTaskDueDate(int $taskId, int $onboardingId, string $dueDate): void
    {
        $dueDate = trim($dueDate);
        if ($dueDate !== '' && !$this->isValidDate($dueDate)) {
            throw new RuntimeException('Enter a valid due date.');
        }
        $check = $this->db->prepare('SELECT status FROM onboarding_tasks WHERE task_id = ? AND onboarding_id = ? AND is_removed = FALSE');
        $check->execute([$taskId, $onboardingId]);
        $status = $check->fetchColumn();
        if ($status === false) {
            throw new RuntimeException('Task not found for this onboarding record.');
        }
        if (in_array($status, ['completed', 'waived'], true)) {
            throw new RuntimeException('Completed tasks cannot have their due date changed.');
        }
        $stmt = $this->db->prepare('UPDATE onboarding_tasks SET due_date = ? WHERE task_id = ? AND onboarding_id = ? AND is_removed = FALSE');
        $stmt->execute([$dueDate ?: null, $taskId, $onboardingId]);
    }

    public function updateTaskDetails(int $taskId, int $onboardingId, array $data): void
    {
        $stmt = $this->db->prepare("
            SELECT t.status, t.task_type,
                (SELECT COUNT(*) FROM onboarding_task_submissions s WHERE s.task_id = t.task_id) AS submission_count
            FROM onboarding_tasks t
            WHERE t.task_id = ? AND t.onboarding_id = ? AND t.is_removed = FALSE
        ");
        $stmt->execute([$taskId, $onboardingId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new RuntimeException('Task not found for this onboarding record.');
        }
        if (in_array($task['status'], ['submitted', 'completed', 'waived'], true) || (int) $task['submission_count'] > 0) {
            throw new RuntimeException('Tasks with submissions or a final status cannot be edited.');
        }

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 180) {
            throw new RuntimeException('Enter a task title of 1 to 180 characters.');
        }
        $dueDate = trim((string) ($data['due_date'] ?? ''));
        if ($dueDate !== '' && !$this->isValidDate($dueDate)) {
            throw new RuntimeException('Enter a valid due date.');
        }
        $resourceUrl = $this->resourceUrlOrNull((string) ($data['resource_url'] ?? ''));
        $this->db->beginTransaction();
        try {
            $this->db->prepare("
                UPDATE onboarding_tasks
                SET title = ?, instructions = ?, due_date = ?, resource_url = ?, is_required = ?
                WHERE task_id = ? AND onboarding_id = ? AND is_removed = FALSE
            ")->execute([
                $title,
                trim((string) ($data['instructions'] ?? '')) ?: null,
                $dueDate ?: null,
                $resourceUrl,
                isset($data['is_required']) ? 1 : 0,
                $taskId,
                $onboardingId,
            ]);
            $this->refreshProgress($onboardingId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function unlockPhase(int $onboardingId, int $phaseNumber, int $userId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('A reason is required to unlock a phase early.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                UPDATE onboarding_task_phases
                SET status = 'in-progress', unlock_reason = ?, unlocked_by = ?, unlocked_at = NOW()
                WHERE onboarding_id = ? AND phase_number = ? AND status = 'locked'
            ");
            $stmt->execute([$reason, $userId, $onboardingId, $phaseNumber]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('The phase is not locked or could not be found.');
            }
            $this->db->prepare("
                UPDATE onboarding_tasks SET status = 'not-started'
                WHERE onboarding_id = ? AND is_removed = FALSE AND task_phase_id = (
                    SELECT task_phase_id FROM onboarding_task_phases
                    WHERE onboarding_id = ? AND phase_number = ?
                ) AND status = 'locked' AND prerequisite_task_id IS NULL
            ")->execute([$onboardingId, $onboardingId, $phaseNumber]);
            $this->unlockPrerequisiteTasks($onboardingId);
            $this->refreshProgress($onboardingId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function submitTask(int $taskId, int $employeeId, string $response, ?array $upload, bool $acknowledged = false): void
    {
        $stmt = $this->db->prepare("
            SELECT t.*, o.onboarding_id, e.employee_id
            FROM onboarding_tasks t
            INNER JOIN onboarding_task_phases tp ON tp.task_phase_id = t.task_phase_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE t.task_id = ? AND e.employee_id = ? AND t.assigned_to = 'New Hire'
                AND tp.status = 'in-progress'
                AND t.is_removed = FALSE
                AND t.status IN ('not-started', 'in-progress', 'needs-revision')
        ");
        $stmt->execute([$taskId, $employeeId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new RuntimeException('This task is not available for your account.');
        }

        if ($task['task_type'] === 'Acknowledgment' && !$acknowledged) {
            throw new RuntimeException('Confirm that you have read and agree before submitting.');
        }
        if ($task['task_type'] === 'Quiz / Assessment'
            && (!ctype_digit(trim($response)) || (int) $response > 100 || (int) $response < 0)) {
            throw new RuntimeException('Enter the assessment score as a number from 0 to 100.');
        }
        if ($task['task_type'] !== 'Document Upload' && $task['task_type'] !== 'Acknowledgment' && trim($response) === '') {
            throw new RuntimeException('Enter a response before submitting this task.');
        }
        if ($task['task_type'] === 'Document Upload') {
            $uploadError = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('Choose a file to upload.');
            }
            if ($uploadError !== UPLOAD_ERR_OK) {
                throw new RuntimeException($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
                    ? 'The uploaded file exceeds the server size limit.'
                    : 'The file upload did not complete. Try again.');
            }
        }

        $filePath = null;
        $originalName = null;
        if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $maxMb = max(1, (int) ($task['max_file_size_mb'] ?? 10));
            if ((int) $upload['size'] > $maxMb * 1024 * 1024) {
                throw new RuntimeException('The uploaded file exceeds the task size limit.');
            }
            $allowed = array_filter(array_map(
                static fn(string $extension): string => ltrim(trim($extension), '.'),
                explode(',', strtolower((string) ($task['allowed_file_types'] ?: 'pdf,jpg,jpeg,png,doc,docx')))
            ));
            $extension = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, $allowed, true)) {
                throw new RuntimeException('This file type is not allowed for the task.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string) $upload['tmp_name']);
            $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
            if (!in_array($mime, $allowedMimes, true)) {
                throw new RuntimeException('The uploaded file content is not an allowed document type.');
            }
            $directory = BASE_PATH . '/storage/uploads/onboarding-tasks';
            if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create secure task upload storage.');
            }
            $filename = bin2hex(random_bytes(16)) . '.' . $extension;
            if (!move_uploaded_file((string) $upload['tmp_name'], $directory . '/' . $filename)) {
                throw new RuntimeException('Could not store the uploaded file.');
            }
            $filePath = 'storage/uploads/onboarding-tasks/' . $filename;
            $originalName = basename((string) $upload['name']);
        }

        $this->db->beginTransaction();
        try {
            $responseText = $task['task_type'] === 'Acknowledgment'
                ? 'I have read and agree to the policy.'
                : (trim($response) ?: null);
            $this->db->prepare("
                INSERT INTO onboarding_task_submissions (task_id, submitted_by, response_text, file_path, original_filename)
                VALUES (?, (SELECT user_id FROM users WHERE employee_id = ? LIMIT 1), ?, ?, ?)
            ")->execute([$taskId, $employeeId, $responseText, $filePath, $originalName]);
            $submissionId = (int) $this->db->lastInsertId();

            $autoVerified = $task['verified_by'] === 'Automatic';
            $newStatus = $autoVerified ? 'completed' : 'submitted';
            $this->db->prepare('UPDATE onboarding_tasks SET status = ?, completed_at = ? WHERE task_id = ?')
                ->execute([$newStatus, $autoVerified ? date('Y-m-d H:i:s') : null, $taskId]);

            if ($autoVerified) {
                // Accept the submission on the spot so it never reaches the review queue.
                $this->db->prepare("
                    UPDATE onboarding_task_submissions
                    SET reviewed_at = NOW(), review_result = 'Approved'
                    WHERE submission_id = ?
                ")->execute([$submissionId]);
                $this->unlockPrerequisiteTasks((int) $task['onboarding_id']);
            }

            $this->refreshProgress((int) $task['onboarding_id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($filePath !== null && is_file(BASE_PATH . '/' . $filePath)) {
                unlink(BASE_PATH . '/' . $filePath);
            }
            throw $e;
        }
    }

    public function startTask(int $taskId, int $employeeId): void
    {
        $stmt = $this->db->prepare("
            UPDATE onboarding_tasks t
            INNER JOIN onboarding_task_phases phase ON phase.task_phase_id = t.task_phase_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            SET t.status = 'in-progress'
            WHERE t.task_id = ? AND e.employee_id = ?
                AND t.assigned_to = 'New Hire'
                AND t.status = 'not-started'
                AND t.is_removed = FALSE
                AND phase.status = 'in-progress'
        ");
        $stmt->execute([$taskId, $employeeId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('This task is not available to start.');
        }
    }

    public function getLatestSubmission(int $taskId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT s.*, u.username
            FROM onboarding_task_submissions s
            INNER JOIN users u ON u.user_id = s.submitted_by
            WHERE s.task_id = ?
            ORDER BY s.submitted_at DESC
            LIMIT 1
        ");
        $stmt->execute([$taskId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getSubmissionForDownload(int $submissionId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT s.submission_id, s.file_path, s.original_filename, t.verified_by,
                t.assigned_to, t.assigned_user_id, e.employee_id
            FROM onboarding_task_submissions s
            INNER JOIN onboarding_tasks t ON t.task_id = s.task_id
            INNER JOIN onboarding o ON o.onboarding_id = t.onboarding_id
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE s.submission_id = ? AND s.file_path IS NOT NULL
            LIMIT 1
        ");
        $stmt->execute([$submissionId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getPhases(int $onboardingId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM onboarding_task_phases WHERE onboarding_id = ? ORDER BY phase_number');
        $stmt->execute([$onboardingId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function areRequiredTasksComplete(int $onboardingId): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*)
            FROM onboarding_tasks
            WHERE onboarding_id = ? AND is_removed = FALSE AND is_required = TRUE
                AND status NOT IN ('completed', 'waived')
        ");
        $stmt->execute([$onboardingId]);

        return (int) $stmt->fetchColumn() === 0;
    }

    public function assignTemplate(int $onboardingId, int $templateId): void
    {
        $check = $this->db->prepare('SELECT 1 FROM onboarding_task_phases WHERE onboarding_id = ? LIMIT 1');
        $check->execute([$onboardingId]);
        if ($check->fetchColumn()) {
            throw new RuntimeException('A checklist is already assigned. Add or edit tasks for this hire instead.');
        }

        $stmt = $this->db->prepare("
            SELECT e.position_id, e.hire_date
            FROM onboarding o
            INNER JOIN employees e ON e.application_id = o.application_id
            WHERE o.onboarding_id = ?
            LIMIT 1
        ");
        $stmt->execute([$onboardingId]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$employee) {
            throw new RuntimeException('An employee record is required before assigning a template.');
        }

        $this->copyTemplateForNewHire(
            $onboardingId,
            (int) $employee['position_id'],
            (string) $employee['hire_date'],
            $templateId
        );
    }

    private function refreshProgress(int $onboardingId): void
    {
        do {
            $changed = false;
            $phases = $this->db->prepare('SELECT * FROM onboarding_task_phases WHERE onboarding_id = ? ORDER BY phase_number');
            $phases->execute([$onboardingId]);
            $rows = $phases->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $index => $phase) {
                if ($phase['status'] !== 'in-progress') {
                    continue;
                }

                $pending = $this->db->prepare("
                    SELECT COUNT(*) FROM onboarding_tasks
                    WHERE task_phase_id = ? AND is_removed = FALSE
                        AND is_required = TRUE AND status NOT IN ('completed', 'waived')
                ");
                $pending->execute([(int) $phase['task_phase_id']]);
                if ((int) $pending->fetchColumn() !== 0) {
                    continue;
                }

                $phaseId = (int) $phase['task_phase_id'];
                $this->db->prepare("UPDATE onboarding_task_phases SET status = 'completed', completed_at = NOW() WHERE task_phase_id = ?")
                    ->execute([$phaseId]);
                if (isset($rows[$index + 1]) && $rows[$index + 1]['status'] === 'locked') {
                    $nextId = (int) $rows[$index + 1]['task_phase_id'];
                    $this->db->prepare("UPDATE onboarding_task_phases SET status = 'in-progress', unlocked_at = NOW() WHERE task_phase_id = ?")
                        ->execute([$nextId]);
                    $this->db->prepare("UPDATE onboarding_tasks SET status = 'not-started' WHERE task_phase_id = ? AND status = 'locked' AND prerequisite_task_id IS NULL")
                        ->execute([$nextId]);
                }
                $this->unlockPrerequisiteTasks($onboardingId);
                $changed = true;
                break;
            }
        } while ($changed);
    }

    private function unlockPrerequisiteTasks(int $onboardingId): void
    {
        $this->db->prepare("
            UPDATE onboarding_tasks task
            INNER JOIN onboarding_task_phases phase ON phase.task_phase_id = task.task_phase_id
            INNER JOIN onboarding_tasks prerequisite ON prerequisite.task_id = task.prerequisite_task_id
            SET task.status = 'not-started'
            WHERE task.onboarding_id = ?
                AND task.is_removed = FALSE
                AND phase.status = 'in-progress'
                AND task.status = 'locked'
                AND prerequisite.status IN ('completed', 'waived')
        ")->execute([$onboardingId]);
    }

    private function reviewLatestSubmission(int $taskId, int $reviewerId, string $result, string $remarks): void
    {
        $stmt = $this->db->prepare("
            UPDATE onboarding_task_submissions
            SET reviewed_by = ?, reviewed_at = NOW(), review_result = ?, reviewer_remarks = ?
            WHERE task_id = ?
            ORDER BY submitted_at DESC
            LIMIT 1
        ");
        $stmt->execute([$reviewerId, $result, trim($remarks) ?: null, $taskId]);
    }

    private function dateTimeOrNull(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            !$date
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d\TH:i') !== $value
        ) {
            throw new RuntimeException('Enter a valid event date and time.');
        }

        return $date->format('Y-m-d H:i:s');
    }

    private function validateAssignedUser(string $assignedTo, int $userId): void
    {
        if ($assignedTo === 'New Hire' && $userId > 0) {
            throw new RuntimeException('A new-hire task cannot be assigned to a staff user.');
        }
        if ($userId < 1) {
            return;
        }

        $stmt = $this->db->prepare("
            SELECT r.role_code
            FROM users u
            INNER JOIN roles r ON r.role_id = u.role_id
            WHERE u.user_id = ? AND u.status = 'Active'
        ");
        $stmt->execute([$userId]);
        $roleCode = $stmt->fetchColumn();
        $allowed = $assignedTo === 'Manager'
            ? ['MGR']
            : ($assignedTo === 'HR Staff' ? ['HR', 'ADMIN'] : []);
        if (!in_array($roleCode, $allowed, true)) {
            throw new RuntimeException('Choose an active staff member with the matching role.');
        }
    }

    private function resourceUrlOrNull(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > 500 || !filter_var($value, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Enter a valid http or https resource URL.');
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Resource links must use http or https.');
        }
        return $value;
    }

    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value;
    }

    private function getPhaseNumber(int $templatePhaseId, array $phases): int
    {
        foreach ($phases as $phase) {
            if ((int) $phase['template_phase_id'] === $templatePhaseId) {
                return (int) $phase['phase_number'];
            }
        }
        throw new RuntimeException('Template task refers to a missing phase.');
    }
}
