<?php

namespace App\Models;

use Core\Database;
use PDO;

class Onboarding
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }


    /*
    |--------------------------------------------------------------------------
    | GET ALL ONBOARDING
    |--------------------------------------------------------------------------
    */

    public function getAllOnboarding(): array
    {
        $sql = "
            SELECT

                /* Onboarding */
                o.onboarding_id,
                o.application_id,
                o.orientation_date,
                o.onboarding_status,
                o.remarks,

                /* Employee */
                e.employee_id,
                e.employee_number,
                e.hire_date,
                e.employment_status,
                e.position_id,

                /* Applicant */
                a.applicant_id,
                a.first_name,
                a.middle_name,
                a.last_name,
                a.email,

                CONCAT(
                    COALESCE(a.first_name, ''),
                    ' ',
                    IF(
                        a.middle_name IS NULL
                        OR a.middle_name = '',
                        '',
                        CONCAT(a.middle_name, ' ')
                    ),
                    COALESCE(a.last_name, '')
                ) AS fullname,

                /* Organization */
                d.department_name,
                COALESCE(jp.title, p.position_name) AS job_title

            FROM onboarding o

            LEFT JOIN applications app
                ON o.application_id = app.application_id

            LEFT JOIN job_postings jp
                ON app.posting_id = jp.posting_id

            LEFT JOIN applicants a
                ON app.applicant_id = a.applicant_id

            LEFT JOIN employees e
                ON o.application_id = e.application_id

            LEFT JOIN positions p
                ON e.position_id = p.position_id

            LEFT JOIN departments d
                ON p.department_id = d.department_id

            ORDER BY
                o.onboarding_id DESC
        ";

        $employees = $this->db
            ->query($sql)
            ->fetchAll(PDO::FETCH_ASSOC);

        foreach ($employees as &$employee) {
            $onboardingId = (int) ($employee['onboarding_id'] ?? 0);

            $phases = $onboardingId > 0
                ? $this->getOnboardingPhases($onboardingId)
                : [];

            $employee['current_phase'] = $this->resolveCurrentPhase(
                $phases,
                (string) ($employee['onboarding_status'] ?? '')
            );
            $employee['phase_tasks_total'] = 0;
            $employee['phase_tasks_done'] = 0;
            $employee['phase_tasks_submitted'] = 0;
            $employee['phase_tasks_pending'] = 0;
            $employee['phase_tasks_next_due'] = null;

            if ($onboardingId > 0) {
                $phaseTaskProgress = $this->getCurrentPhaseTaskProgress(
                    $onboardingId,
                    $phases,
                    (string) $employee['current_phase']
                );
                $employee['phase_tasks_total'] = (int) ($phaseTaskProgress['total'] ?? 0);
                $employee['phase_tasks_done'] = (int) ($phaseTaskProgress['done'] ?? 0);
                $employee['phase_tasks_submitted'] = (int) ($phaseTaskProgress['submitted'] ?? 0);
                $employee['phase_tasks_pending'] = (int) ($phaseTaskProgress['pending'] ?? 0);
                $employee['phase_tasks_next_due'] = $phaseTaskProgress['next_due'] ?? null;
            }

            $employee['progress'] = $onboardingId > 0
                ? $this->calculateProgressFromPhases($onboardingId)
                : 0;

            if ($employee['progress'] === 0 && ($employee['onboarding_status'] ?? '') === 'Completed') {
                $employee['progress'] = 100;
            }

            $employee['start_date'] = $employee['hire_date'] ?? null;
        }

        unset($employee);

        return $employees;
    }


    /*
    |--------------------------------------------------------------------------
    | GET ONBOARDING DETAILS
    |--------------------------------------------------------------------------
    */

    public function getOnboardingDetails(int $employeeId): ?array
    {
        $sql = "
            SELECT

                /* Onboarding */
                o.onboarding_id,
                o.application_id,
                o.orientation_date,
                o.onboarding_status,
                o.remarks,

                /* Employee */
                e.employee_id,
                e.employee_number,
                e.hire_date,
                e.employment_status,
                e.position_id,

                /* Applicant */
                a.applicant_id,
                a.first_name,
                a.middle_name,
                a.last_name,
                a.email,
                a.phone,

                CONCAT(
                    COALESCE(a.first_name, ''),
                    ' ',
                    IF(
                        a.middle_name IS NULL
                        OR a.middle_name = '',
                        '',
                        CONCAT(a.middle_name, ' ')
                    ),
                    COALESCE(a.last_name, '')
                ) AS fullname,

                /* Organization */
                d.department_name,
                p.position_name AS job_title,

                /* Application */
                app.application_status,
                app.applied_at

            FROM onboarding o

            LEFT JOIN applications app
                ON o.application_id = app.application_id

            LEFT JOIN applicants a
                ON app.applicant_id = a.applicant_id

            LEFT JOIN employees e
                ON o.application_id = e.application_id

            LEFT JOIN positions p
                ON e.position_id = p.position_id

            LEFT JOIN departments d
                ON p.department_id = d.department_id

            WHERE e.employee_id = ?

            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            $employeeId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result) {
            return null;
        }


        /*
         * Start date is the employee's hire date.
         */
        $result['start_date'] =
            $result['hire_date'] ?? null;


        return $result;
    }


    /*
    |--------------------------------------------------------------------------
    | COUNT ALL ONBOARDING
    |--------------------------------------------------------------------------
    */

    public function countAll(): int
    {
        return (int) $this->db
            ->query("
                SELECT COUNT(*)
                FROM onboarding
            ")
            ->fetchColumn();
    }


    /*
    |--------------------------------------------------------------------------
    | COUNT ONBOARDING BY STATUS
    |--------------------------------------------------------------------------
    */

    public function countStatus(string $status): int
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*)

            FROM onboarding

            WHERE onboarding_status = ?
        ");

        $stmt->execute([
            $status
        ]);

        return (int) $stmt->fetchColumn();
    }


    /*
    |--------------------------------------------------------------------------
    | ACTIVITY LOG
    |--------------------------------------------------------------------------
    */

    public function logActivity(
        int $onboardingId,
        ?int $taskId,
        string $actor,
        string $action,
        ?string $remarks = null
    ): void {

        $stmt = $this->db->prepare("
            INSERT INTO onboarding_activity (
                onboarding_id,
                task_id,
                actor,
                action,
                remarks
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $onboardingId,
            $taskId,
            trim($actor) !== '' ? trim($actor) : 'System',
            $action,
            $remarks !== null && trim($remarks) !== ''
                ? trim($remarks)
                : null
        ]);
    }

    public function getActivity(int $onboardingId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                activity_id,
                onboarding_id,
                task_id,
                actor,
                action,
                remarks,
                created_at
            FROM onboarding_activity
            WHERE onboarding_id = ?
            ORDER BY created_at DESC, activity_id DESC
        ");

        $stmt->execute([
            $onboardingId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /*
    |--------------------------------------------------------------------------
    | APPLICATION SUMMARY (READ-ONLY HIRING SNAPSHOT)
    |--------------------------------------------------------------------------
    */

    public function getApplicationSummary(int $applicationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                ap.applicant_id,
                jp.title AS applied_role,
                ai.overall_score AS screening_score,
                (
                    SELECT i.remarks
                    FROM interviews i
                    WHERE i.application_id = ap.application_id
                      AND i.round_type = 'Assessment'
                    ORDER BY i.interview_date DESC, i.interview_id DESC
                    LIMIT 1
                ) AS test_remarks,
                (
                    SELECT jo.offered_position
                    FROM job_offers jo
                    WHERE jo.application_id = ap.application_id
                      AND jo.status = 'Accepted'
                    ORDER BY jo.offer_id DESC
                    LIMIT 1
                ) AS recommended_role,
                p.position_name AS hired_role

            FROM applications ap

            LEFT JOIN job_postings jp
                ON ap.posting_id = jp.posting_id

            LEFT JOIN ai_screening ai
                ON ap.application_id = ai.application_id

            LEFT JOIN employees e
                ON ap.application_id = e.application_id

            LEFT JOIN positions p
                ON e.position_id = p.position_id

            WHERE ap.application_id = ?

            LIMIT 1
        ");

        $stmt->execute([
            $applicationId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    /*
    |--------------------------------------------------------------------------
    | COMPLETE ONBOARDING
    |--------------------------------------------------------------------------
    */

    public function completeOnboarding(
        int $onboardingId,
        string $actor
    ): array {

        $taskCheck = $this->db->prepare("
            SELECT COUNT(*)
            FROM onboarding_tasks
            WHERE onboarding_id = ? AND is_removed = FALSE
                AND is_required = TRUE
                AND status NOT IN ('completed', 'waived')
        ");
        $taskCheck->execute([$onboardingId]);
        if ((int) $taskCheck->fetchColumn() > 0) {
            return [
                'success' => false,
                'message' => 'All required onboarding tasks must be completed or waived before onboarding can be completed.'
            ];
        }

        $stmt = $this->db->prepare("
            UPDATE onboarding
            SET
                onboarding_status = 'Completed',
                completed_at = ?
            WHERE onboarding_id = ?
        ");

        $stmt->execute([
            date('Y-m-d H:i:s'),
            $onboardingId
        ]);

        $this->db->prepare("
            UPDATE onboarding_task_phases
            SET status = 'completed', completed_at = NOW()
            WHERE onboarding_id = ?
        ")->execute([$onboardingId]);

        $this->logActivity(
            $onboardingId,
            null,
            $actor,
            'Completed',
            'Onboarding marked as complete.'
        );

        return [
            'success' => true,
            'message' => 'Onboarding marked as complete.'
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | GET ONBOARDING PHASES
    |--------------------------------------------------------------------------
    */

    public function getOnboardingPhases(int $onboardingId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                task_phase_id AS phase_id,
                onboarding_id,
                phase_number,
                phase_name,
                phase_description,
                CASE status
                    WHEN 'locked' THEN 'pending'
                    ELSE status
                END AS status,
                completed_at
            FROM onboarding_task_phases
            WHERE onboarding_id = ?
            ORDER BY phase_number ASC
        ");

        $stmt->execute([
            $onboardingId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?? [];
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE PHASE STATUS
    |--------------------------------------------------------------------------
    */

    public function updatePhaseStatus(
        int $onboardingId,
        int $phaseNumber,
        string $status
    ): bool {

        $validStatuses = ['pending', 'in-progress', 'completed'];

        if (!in_array(strtolower($status), $validStatuses)) {
            return false;
        }

        $normalizedStatus = strtolower($status);
        $taskStatus = $normalizedStatus === 'pending'
            ? 'locked'
            : $normalizedStatus;
        $completedAt = $normalizedStatus === 'completed'
            ? date('Y-m-d H:i:s')
            : null;
        $unlockedAt = $normalizedStatus === 'in-progress'
            ? date('Y-m-d H:i:s')
            : null;

        $stmt = $this->db->prepare("
            UPDATE onboarding_task_phases
            SET status = ?,
                completed_at = ?,
                unlocked_at = COALESCE(?, unlocked_at)
            WHERE onboarding_id = ?
            AND phase_number = ?
        ");

        return $stmt->execute([
            $taskStatus,
            $completedAt,
            $unlockedAt,
            $onboardingId,
            $phaseNumber
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CALCULATE ONBOARDING PROGRESS (NEW 5-PHASE)
    |--------------------------------------------------------------------------
    */

    public function calculateProgressFromPhases(int $onboardingId): int
    {
        $phases = $this->getOnboardingPhases($onboardingId);

        if (empty($phases)) {
            return 0;
        }

        $completedCount = 0;

        foreach ($phases as $phase) {
            if (strtolower($phase['status']) === 'completed') {
                $completedCount++;
            }
        }

        return (int) round(
            ($completedCount / count($phases)) * 100
        );
    }

    private function resolveCurrentPhase(array $phases, string $onboardingStatus): string
    {
        if (empty($phases)) {
            return strtolower(trim($onboardingStatus)) === 'completed'
                ? 'Completed'
                : 'Not Started';
        }

        foreach ($phases as $phase) {
            $status = strtolower((string) ($phase['status'] ?? 'pending'));

            if ($status === 'in-progress') {
                return $this->normalizePhaseName((string) ($phase['phase_name'] ?? 'In Progress'));
            }
        }

        foreach ($phases as $phase) {
            $status = strtolower((string) ($phase['status'] ?? 'pending'));

            if ($status !== 'completed') {
                return $this->normalizePhaseName((string) ($phase['phase_name'] ?? 'Pending'));
            }
        }

        $lastPhase = end($phases);

        if ($lastPhase !== false) {
            return $this->normalizePhaseName((string) ($lastPhase['phase_name'] ?? 'Completed'));
        }

        return 'Completed';
    }

    private function normalizePhaseName(string $phaseName): string
    {
        $normalizedNames = [
            'System & Access Setup' => 'Pre-boarding',
            'Orientation & Setup' => 'Orientation',
            'Document Submission' => 'Account and Work Setup',
            'Document Verification' => 'Role-based Training',
            'Final Onboarding Completion' => 'Evaluation and Completion',
        ];

        return $normalizedNames[$phaseName] ?? $phaseName;
    }

    private function getCurrentPhaseTaskProgress(
        int $onboardingId,
        array $phases,
        string $currentPhaseName
    ): array {
        $phaseId = 0;

        foreach ($phases as $phase) {
            $status = strtolower((string) ($phase['status'] ?? 'pending'));
            $phaseName = $this->normalizePhaseName((string) ($phase['phase_name'] ?? ''));

            if (
                $status === 'in-progress'
                || ($status !== 'completed' && $phaseName === $currentPhaseName)
            ) {
                $phaseId = (int) ($phase['phase_id'] ?? 0);
                break;
            }
        }

        if ($phaseId < 1) {
            return [
                'total' => 0,
                'done' => 0,
                'submitted' => 0,
                'pending' => 0,
                'next_due' => null,
            ];
        }

        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(status IN ('completed', 'waived')) AS done,
                SUM(status = 'submitted') AS submitted,
                SUM(status NOT IN ('completed', 'waived', 'submitted', 'locked')) AS pending,
                (
                    SELECT MIN(due_date)
                    FROM onboarding_tasks due_task
                    WHERE due_task.onboarding_id = ?
                        AND due_task.task_phase_id = ?
                        AND due_task.is_removed = FALSE
                        AND due_task.status NOT IN ('completed', 'waived', 'locked')
                        AND due_task.due_date IS NOT NULL
                ) AS next_due
            FROM onboarding_tasks
            WHERE onboarding_id = ?
                AND task_phase_id = ?
                AND is_removed = FALSE
        ");
        $stmt->execute([$onboardingId, $phaseId, $onboardingId, $phaseId]);
        $progress = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($progress['total'] ?? 0);
        $done = (int) ($progress['done'] ?? 0);
        $submitted = (int) ($progress['submitted'] ?? 0);
        $pending = (int) ($progress['pending'] ?? 0);

        return [
            'total' => $total,
            'done' => $done,
            'submitted' => $submitted,
            'pending' => max(0, $total - $done - $submitted),
            'next_due' => $progress['next_due'] ?? null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE ONBOARDING PHASES
    |--------------------------------------------------------------------------
    */

    public function initializePhases(int $onboardingId): bool
    {
        // Check if phases already exist
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM onboarding_task_phases
            WHERE onboarding_id = ?
        ");

        $stmt->execute([$onboardingId]);

        if ($stmt->fetchColumn() > 0) {
            return false; // Phases already initialized
        }

        $phases = [
            [
                'number' => 1,
                'name' => 'Pre-boarding',
                'description' => 'Complete the essential steps before your first day.'
            ],
            [
                'number' => 2,
                'name' => 'Orientation',
                'description' => 'Get familiar with the team, workplace, and policies.'
            ],
            [
                'number' => 3,
                'name' => 'Account and Work Setup',
                'description' => 'Set up the accounts and tools needed for your role.'
            ],
            [
                'number' => 4,
                'name' => 'Role-based Training',
                'description' => 'Complete required safety and position-specific training.'
            ],
            [
                'number' => 5,
                'name' => 'Evaluation and Completion',
                'description' => 'Complete the final review and onboarding feedback.'
            ]
        ];

        foreach ($phases as $phase) {
            $stmt = $this->db->prepare("
                INSERT INTO onboarding_task_phases (
                    onboarding_id,
                    phase_number,
                    phase_name,
                    phase_description,
                    status,
                    unlocked_at
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $onboardingId,
                $phase['number'],
                $phase['name'],
                $phase['description'],
                $phase['number'] === 1 ? 'in-progress' : 'locked',
                $phase['number'] === 1 ? date('Y-m-d H:i:s') : null
            ]);
        }

        return true;
    }
}