<?php

namespace App\Models;

use Core\Database;
use PDO;

class Onboarding
{
    /*
    |--------------------------------------------------------------------------
    | REQUEST CATALOGUE
    |--------------------------------------------------------------------------
    |
    | Canonical list for the "Request Document" form. Shared by three
    | consumers so they can never drift apart:
    |
    |   * the HR request form      -> the <option> list
    |   * requestDocument()        -> validation of what HR submitted
    |   * the Assigned Requests    -> the icon shown per request
    |     employee page
    |
    */

    public const REQUEST_TYPES = [
        'Submit Required Document' => 'fa-file-arrow-up',
        'Update Employee Information' => 'fa-user-pen',
        'Submit Additional Employment Document' => 'fa-folder-plus',
        'Complete Employee Form' => 'fa-file-signature',
        'Review and Confirm Information' => 'fa-circle-check',
        'Submit Missing Requirement' => 'fa-triangle-exclamation',
        'HR Compliance Requirement' => 'fa-scale-balanced',
        'Other' => 'fa-comment-dots',
    ];

    public const ACTION_TYPES = [
        'document',
        'response',
        'confirmation',
    ];

    public const PRIORITIES = [
        'Normal',
        'High',
        'Urgent',
    ];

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

            $documentProgress = $onboardingId > 0
                ? $this->getDocumentProgress($onboardingId)
                : [
                    'total' => 0,
                    'requested' => 0,
                    'submitted' => 0,
                    'approved' => 0,
                    'rejected' => 0,
                    'overdue' => 0,
                    'to_review' => 0,
                ];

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

            $employee['documents_total'] = (int) ($documentProgress['total'] ?? 0);
            $employee['documents_approved'] = (int) ($documentProgress['approved'] ?? 0);
            $employee['documents_to_review'] = (int) ($documentProgress['to_review'] ?? 0);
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
    | GET DOCUMENTS
    |--------------------------------------------------------------------------
    */

    public function getDocuments(int $onboardingId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                document_id,
                onboarding_id,
                document_name,
                file_path,
                instruction,
                request_type,
                action_type,
                priority,
                due_date,
                remarks,
                status,
                submitted_at,
                reviewed_at,
                response_text
            FROM onboarding_documents
            WHERE onboarding_id = ?
            ORDER BY document_id ASC
        ");
        
        $stmt->execute([
            $onboardingId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /*
    |--------------------------------------------------------------------------
    | GET DOCUMENT PROGRESS
    |--------------------------------------------------------------------------
    */

    public function getDocumentProgress(int $onboardingId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS total,

                COALESCE(SUM(status = 'Requested'), 0) AS requested,
                COALESCE(SUM(status = 'Submitted'), 0) AS submitted,
                COALESCE(SUM(status = 'Approved'), 0) AS approved,
                COALESCE(SUM(status = 'Rejected'), 0) AS rejected,

                COALESCE(
                    SUM(
                        status IN ('Requested', 'Rejected')
                        AND due_date IS NOT NULL
                        AND due_date < CURDATE()
                    ),
                    0
                ) AS overdue

            FROM onboarding_documents

            WHERE onboarding_id = ?
        ");

        $stmt->execute([
            $onboardingId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $requested = (int) ($result['requested'] ?? 0);
        $submitted = (int) ($result['submitted'] ?? 0);
        $approved = (int) ($result['approved'] ?? 0);
        $rejected = (int) ($result['rejected'] ?? 0);

        return [
            'total' => (int) ($result['total'] ?? 0),
            'requested' => $requested,
            'submitted' => $submitted,
            'approved' => $approved,
            'rejected' => $rejected,
            'overdue' => (int) ($result['overdue'] ?? 0),

            /* Compatibility aliases for existing list consumers. */
            'pending' => $requested + $submitted,
            'to_review' => $submitted
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | REQUEST DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function requestDocument(
        int $onboardingId,
        string $documentName,
        string $instruction = '',
        ?string $requestType = null,
        string $actionType = 'document',
        string $priority = 'Normal',
        ?string $dueDate = null,
        ?int $assignedBy = null,
        string $actor = 'System'
    ): array {

        $documentName = trim($documentName);
        $instruction = trim($instruction);

        if ($onboardingId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid onboarding record.'
            ];
        }

        if ($documentName === '') {
            return [
                'success' => false,
                'message' => 'Document name cannot be empty.'
            ];
        }

        /*
        * Optional categorisation. Falls back to the generic type so the
        * Assigned Requests page always has something to show.
        */
        if (
            $requestType === null
            || !array_key_exists($requestType, self::REQUEST_TYPES)
        ) {
            $requestType = 'Submit Required Document';
        }

        if (!in_array($actionType, self::ACTION_TYPES, true)) {
            $actionType = 'document';
        }

        if (!in_array($priority, self::PRIORITIES, true)) {
            $priority = 'Normal';
        }

        /*
        * Check if the onboarding record exists.
        */
        $stmt = $this->db->prepare("
            SELECT onboarding_id
            FROM onboarding
            WHERE onboarding_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $onboardingId
        ]);

        if (!$stmt->fetchColumn()) {
            return [
                'success' => false,
                'message' => 'Onboarding record not found.'
            ];
        }


        /*
        * Prevent duplicate pending/submitted requests.
        */
        $stmt = $this->db->prepare("
            SELECT document_id
            FROM onboarding_documents
            WHERE onboarding_id = ?
            AND document_name = ?
            AND status IN ('Requested', 'Submitted', 'Approved')
            LIMIT 1
        ");

        $stmt->execute([
            $onboardingId,
            $documentName
        ]);

        if ($stmt->fetch()) {
            return [
                'success' => false,
                'message' => 'This document has already been requested.'
            ];
        }


        /*
        * Create document request.
        *
        * employee_id is stored directly so the Assigned Requests page can
        * scope rows to the signed-in employee with a single predicate.
        */
        try {

            $stmt = $this->db->prepare("
                INSERT INTO onboarding_documents (
                    onboarding_id,
                    employee_id,
                    document_name,
                    request_type,
                    file_path,
                    instruction,
                    action_type,
                    priority,
                    due_date,
                    assigned_by,
                    status
                )
                VALUES (
                    :onboarding_id,
                    :employee_id,
                    :document_name,
                    :request_type,
                    NULL,
                    :instruction,
                    :action_type,
                    :priority,
                    :due_date,
                    :assigned_by,
                    'Requested'
                )
            ");

            $stmt->execute([
                ':onboarding_id' =>
                    $onboardingId,

                ':employee_id' =>
                    $this->getEmployeeIdForOnboarding(
                        $onboardingId
                    ),

                ':document_name' =>
                    $documentName,

                ':request_type' =>
                    $requestType,

                ':instruction' =>
                    $instruction !== '' ? $instruction : null,

                ':action_type' =>
                    $actionType,

                ':priority' =>
                    $priority,

                ':due_date' =>
                    $dueDate,

                ':assigned_by' =>
                    $assignedBy
            ]);

        } catch (\PDOException $e) {

            return [
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ];
        }

        $this->logActivity(
            $onboardingId,
            (int) $this->db->lastInsertId(),
            $actor,
            'Requested',
            'Requested "' . $documentName . '".'
        );


        /*
        * Update onboarding status.
        */
        $this->updateOnboardingStatus(
            $onboardingId
        );


        return [
            'success' => true,
            'message' => 'Document request sent successfully.'
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE FOR AN ONBOARDING RECORD
    |--------------------------------------------------------------------------
    |
    | onboarding.application_id and employees.application_id are both
    | unique, so this resolves to exactly one employee.
    |
    */

    public function getEmployeeIdForOnboarding(
        int $onboardingId
    ): ?int {

        $stmt = $this->db->prepare("
            SELECT e.employee_id

            FROM onboarding o

            INNER JOIN employees e
                ON o.application_id = e.application_id

            WHERE o.onboarding_id = ?

            LIMIT 1
        ");

        $stmt->execute([
            $onboardingId
        ]);

        $employeeId = $stmt->fetchColumn();

        if ($employeeId === false || $employeeId === null) {
            return null;
        }

        return (int) $employeeId;
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function updateDocumentName(
        int $documentId,
        string $documentName,
        string $instruction = '',
        ?string $requestType = null,
        string $actionType = 'document',
        string $priority = 'Normal',
        ?string $dueDate = null,
        string $actor = 'System'
    ): array {
        $documentName = trim($documentName);
        $instruction = trim($instruction);

        if ($documentId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid document.'
            ];
        }

        if ($documentName === '') {
            return [
                'success' => false,
                'message' => 'Document name cannot be empty.'
            ];
        }

        if (mb_strlen($documentName) > 150) {
            return [
                'success' => false,
                'message' => 'Document name must not exceed 150 characters.'
            ];
        }

        if (mb_strlen($instruction) > 500) {
            return [
                'success' => false,
                'message' => 'Instructions must not exceed 500 characters.'
            ];
        }

        /*
        * Optional categorisation — same fallback rules as requestDocument().
        */
        if (
            $requestType === null
            || !array_key_exists($requestType, self::REQUEST_TYPES)
        ) {
            $requestType = 'Submit Required Document';
        }

        if (!in_array($actionType, self::ACTION_TYPES, true)) {
            $actionType = 'document';
        }

        if (!in_array($priority, self::PRIORITIES, true)) {
            $priority = 'Normal';
        }

        $stmt = $this->db->prepare("
            SELECT document_id, onboarding_id, status
            FROM onboarding_documents
            WHERE document_id = ?
            LIMIT 1
        ");

        $stmt->execute([$documentId]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {
            return [
                'success' => false,
                'message' => 'Document not found.'
            ];
        }

        /*
         * Only a request still waiting for the employee can be edited.
         */
        if (($document['status'] ?? '') !== 'Requested') {
            return [
                'success' => false,
                'message' => 'Only requested documents can be edited.'
            ];
        }

        $stmt = $this->db->prepare("
            UPDATE onboarding_documents
            SET
                document_name = ?,
                instruction = ?,
                request_type = ?,
                action_type = ?,
                priority = ?,
                due_date = ?
            WHERE document_id = ?
        ");

        $stmt->execute([
            $documentName,
            $instruction !== '' ? $instruction : null,
            $requestType,
            $actionType,
            $priority,
            $dueDate !== '' ? $dueDate : null,
            $documentId
        ]);

        $this->logActivity(
            (int) $document['onboarding_id'],
            $documentId,
            $actor,
            'Edited',
            'Updated "' . $documentName . '".'
        );

        return [
            'success' => true,
            'message' => 'Document updated successfully.'
        ];
    }
    
    public function deleteDocument(
        int $documentId,
        string $actor = 'System'
    ): array {
        if ($documentId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid document.'
            ];
        }

        $stmt = $this->db->prepare("
            SELECT document_id, onboarding_id, status, submitted_at
            FROM onboarding_documents
            WHERE document_id = ?
            LIMIT 1
        ");

        $stmt->execute([$documentId]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {
            return [
                'success' => false,
                'message' => 'Document not found.'
            ];
        }

        /*
         * Only a request still waiting for the employee can be deleted.
         */
        if (($document['status'] ?? '') !== 'Requested') {
            return [
                'success' => false,
                'message' => 'Only requested documents can be deleted.'
            ];
        }

        $this->logActivity(
            (int) $document['onboarding_id'],
            $documentId,
            $actor,
            'Deleted',
            'Deleted a requested document.'
        );

        $stmt = $this->db->prepare("
            DELETE FROM onboarding_documents
            WHERE document_id = ?
        ");

        $stmt->execute([$documentId]);

        $this->updateOnboardingStatus((int) $document['onboarding_id']);

        return [
            'success' => true,
            'message' => 'Document request deleted successfully.'
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function verifyDocument(
        int $documentId,
        string $remarks = '',
        ?int $reviewedBy = null,
        string $actor = 'System'
    ): array {

        $remarks = trim($remarks);

        if ($documentId <= 0) {

            return [
                'success' => false,
                'message' => 'Invalid document.'
            ];
        }

        if (mb_strlen($remarks) > 1000) {

            return [
                'success' => false,
                'message' => 'Remarks must not exceed 1000 characters.'
            ];
        }

        /*
        * Get the document.
        */
        $stmt = $this->db->prepare("
            SELECT
                document_id,
                onboarding_id,
                status,
                submitted_at
            FROM onboarding_documents
            WHERE document_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $documentId
        ]);

        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {

            return [
                'success' => false,
                'message' => 'Document not found.'
            ];
        }

        /*
        * Only a submitted document awaiting review can be verified.
        */
        if (($document['status'] ?? '') !== 'Submitted') {

            return [
                'success' => false,
                'message' => 'Only a submitted document awaiting review can be verified.'
            ];
        }

        /*
        * Approval is the final accepted state for the requested document.
        */
        $stmt = $this->db->prepare("
            UPDATE onboarding_documents
            SET
                status = 'Approved',
                remarks = ?,
                reviewed_by = ?,
                reviewed_at = ?
            WHERE document_id = ?
        ");

        $stmt->execute([
            $remarks !== '' ? $remarks : null,
            $reviewedBy,
            date('Y-m-d H:i:s'),
            $documentId
        ]);

        $this->logActivity(
            (int) $document['onboarding_id'],
            $documentId,
            $actor,
            'Approved',
            $remarks !== '' ? $remarks : 'Document approved.'
        );

        /*
        * Recalculate onboarding status.
        */
        $this->updateOnboardingStatus(
            (int) $document['onboarding_id']
        );

        return [
            'success' => true,
            'message' => 'Document approved successfully.'
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | REJECT DOCUMENT
    |--------------------------------------------------------------------------
    */

    public function rejectDocument(
        int $documentId,
        string $remarks,
        ?int $reviewedBy = null,
        string $actor = 'System'
    ): array {

        $remarks = trim($remarks);

        if ($documentId <= 0) {

            return [
                'success' => false,
                'message' => 'Invalid document.'
            ];
        }

        /*
        * Rejection remarks are mandatory.
        */
        if ($remarks === '') {

            return [
                'success' => false,
                'message' => 'Rejection remarks are required.'
            ];
        }

        if (mb_strlen($remarks) > 1000) {

            return [
                'success' => false,
                'message' => 'Remarks must not exceed 1000 characters.'
            ];
        }

        /*
        * Get the document.
        */
        $stmt = $this->db->prepare("
            SELECT
                document_id,
                onboarding_id,
                status,
                submitted_at
            FROM onboarding_documents
            WHERE document_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $documentId
        ]);

        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {

            return [
                'success' => false,
                'message' => 'Document not found.'
            ];
        }

        /*
        * Only a submitted document awaiting review can be rejected.
        */
        if (($document['status'] ?? '') !== 'Submitted') {

            return [
                'success' => false,
                'message' => 'Only a submitted document awaiting review can be rejected.'
            ];
        }

        /*
        * Reject document and save remarks.
        */
        $stmt = $this->db->prepare("
            UPDATE onboarding_documents
            SET
                status = 'Rejected',
                remarks = ?,
                reviewed_by = ?,
                reviewed_at = ?
            WHERE document_id = ?
        ");

        $stmt->execute([
            $remarks,
            $reviewedBy,
            date('Y-m-d H:i:s'),
            $documentId
        ]);

        $this->logActivity(
            (int) $document['onboarding_id'],
            $documentId,
            $actor,
            'Rejected',
            $remarks
        );

        /*
        * Recalculate onboarding status.
        */
        $this->updateOnboardingStatus(
            (int) $document['onboarding_id']
        );

        return [
            'success' => true,
            'message' => 'Document rejected successfully.'
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE ONBOARDING STATUS
    |--------------------------------------------------------------------------
    */

    public function updateOnboardingStatus(
        int $onboardingId
    ): void {

        /*
         * Get current onboarding information.
         */
        $stmt = $this->db->prepare("
            SELECT
                orientation_date

            FROM onboarding

            WHERE onboarding_id = ?

            LIMIT 1
        ");

        $stmt->execute([
            $onboardingId
        ]);

        $onboarding = $stmt->fetch(PDO::FETCH_ASSOC);


        if (!$onboarding) {
            return;
        }


        /*
         * Get document statistics.
         */
        $progress =
            $this->getDocumentProgress(
                $onboardingId
            );


        /*
         * Completed:
         *
         * - Orientation recorded
         * - At least one document exists
         * - Every requested document has been approved
         */
        if (
            !empty($onboarding['orientation_date']) &&
            $progress['total'] > 0 &&
            $progress['approved'] === $progress['total']
        ) {

            $status = 'Completed';

        }

        /*
         * In Progress:
         *
         * - Documents exist
         * OR
         * - Orientation has been scheduled/recorded
         */
        elseif (
            $progress['total'] > 0 ||
            !empty($onboarding['orientation_date'])
        ) {

            $status = 'In Progress';

        }

        /*
         * Nothing has started yet.
         */
        else {

            $status = 'Pending';
        }


        $stmt = $this->db->prepare("
            UPDATE onboarding

            SET onboarding_status = ?

            WHERE onboarding_id = ?
        ");

        $stmt->execute([
            $status,
            $onboardingId
        ]);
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
        ?int $documentId,
        string $actor,
        string $action,
        ?string $remarks = null
    ): void {

        $stmt = $this->db->prepare("
            INSERT INTO onboarding_activity (
                onboarding_id,
                document_id,
                actor,
                action,
                remarks
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $onboardingId,
            $documentId,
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
                document_id,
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

        $progress = $this->getDocumentProgress($onboardingId);

        if ($progress['total'] < 1 || $progress['approved'] !== $progress['total']) {
            return [
                'success' => false,
                'message' => 'All required requests must be approved before onboarding can be completed.'
            ];
        }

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

        $this->updatePhaseStatus($onboardingId, 5, 'completed');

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