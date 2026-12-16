<?php

namespace App\Models;

use Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class EmployeeRecords
{
    /**
     * Shared projection for the employee list and the single-employee view.
     * Callers append their own WHERE / ORDER BY clause.
     */
    private const SELECT_EMPLOYEE = "
        SELECT
            e.employee_id,
            e.employee_number,
            e.application_id,
            COALESCE(e.applicant_id, app.applicant_id) AS applicant_id,
            e.position_id,
            e.hire_date,
            e.employment_status,
            e.regularization_date,
            e.separation_date,
            e.separation_reason,

            app.resume_file,
            app.academic_document_file,
            app.application_status,
            app.applied_at,

            CASE
                WHEN CHAR_LENGTH(TRIM(CONCAT(
                    COALESCE(ep.first_name, ap.first_name, ''),
                    ' ',
                    COALESCE(ep.last_name, ap.last_name, '')
                ))) = 0 THEN NULL
                ELSE TRIM(CONCAT(
                    COALESCE(ep.first_name, ap.first_name, ''),
                    ' ',
                    COALESCE(ep.last_name, ap.last_name, '')
                ))
            END AS fullname,

            COALESCE(ep.personal_email, ap.email) AS email,
            COALESCE(ep.phone, ap.phone) AS phone,
            COALESCE(ep.address, ap.address) AS address,
            ep.birth_date,
            ep.sex,
            ep.civil_status,

            d.department_name,

            p.position_name AS job_title,

            COALESCE(e.employment_type, jo.employment_type, jp.employment_type) AS employment_type,
            jp.title AS posting_title

        FROM employees e

        LEFT JOIN applications app
            ON e.application_id = app.application_id

        LEFT JOIN applicants ap
            ON ap.applicant_id = COALESCE(e.applicant_id, app.applicant_id)

        LEFT JOIN job_postings jp
            ON app.posting_id = jp.posting_id

        LEFT JOIN job_offers jo
            ON jo.application_id = e.application_id

        LEFT JOIN employee_profiles ep
            ON ep.employee_id = e.employee_id

        LEFT JOIN positions p
            ON e.position_id = p.position_id

        LEFT JOIN departments d
            ON p.department_id = d.department_id
    ";

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /*
    |--------------------------------------------------------------------------
    | GET ALL EMPLOYEES
    |--------------------------------------------------------------------------
    */

    public function getAllEmployees(): array
    {
        $stmt = $this->db->prepare(self::SELECT_EMPLOYEE . ' ORDER BY e.hire_date DESC');
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmployeeEmergencyContacts(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT contact_name, relationship, phone, is_primary
             FROM employee_emergency_contacts
             WHERE employee_id = :employee_id
             ORDER BY is_primary DESC, contact_id ASC'
        );
        $stmt->execute([':employee_id' => $employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmployeeDocuments(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT document_name, category, description, expires_on,
                    document_status, uploaded_at
             FROM employee_documents
             WHERE employee_id = :employee_id
             ORDER BY uploaded_at DESC, employee_document_id DESC'
        );
        $stmt->execute([':employee_id' => $employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getEmploymentHistory(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                h.change_type,
                h.old_status,
                h.new_status,
                h.old_employment_type,
                h.new_employment_type,
                h.effective_date,
                h.remarks,
                old_position.position_name AS old_position,
                new_position.position_name AS new_position,
                old_department.department_name AS old_department,
                new_department.department_name AS new_department,
                u.username AS recorded_by
             FROM employment_history h
             LEFT JOIN positions old_position
                ON old_position.position_id = h.old_position_id
             LEFT JOIN positions new_position
                ON new_position.position_id = h.new_position_id
             LEFT JOIN departments old_department
                ON old_department.department_id = h.old_department_id
             LEFT JOIN departments new_department
                ON new_department.department_id = h.new_department_id
             LEFT JOIN users u
                ON u.user_id = h.recorded_by
             WHERE h.employee_id = :employee_id
             ORDER BY h.effective_date DESC, h.history_id DESC'
        );
        $stmt->execute([':employee_id' => $employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE EMPLOYMENT LIFECYCLE
    |--------------------------------------------------------------------------
    | Applies an HR/Admin status change or separation to the employee record
    | and writes the matching employment_history row in one transaction so
    | the outbound employment-events API can publish the change.
    */

    public function updateEmploymentLifecycle(
        int $employeeId,
        string $action,
        ?string $newStatus,
        string $effectiveDate,
        ?string $remarks,
        ?int $recordedBy
    ): void {
        if (!in_array($action, ['status_change', 'separation'], true)) {
            throw new InvalidArgumentException('Select a valid employment action.');
        }

        $effective = DateTimeImmutable::createFromFormat('!Y-m-d', $effectiveDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $effective === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $effective->format('Y-m-d') !== $effectiveDate
        ) {
            throw new InvalidArgumentException('Enter a valid effective date.');
        }

        $remarks = $remarks !== null ? trim($remarks) : '';
        if (mb_strlen($remarks) > 500) {
            throw new InvalidArgumentException('Remarks must be 500 characters or fewer.');
        }

        if ($action === 'status_change') {
            if (!in_array($newStatus, ['Probationary', 'Regular', 'Contract'], true)) {
                throw new InvalidArgumentException('Select a valid employment status.');
            }
        } elseif ($remarks === '') {
            throw new InvalidArgumentException('Enter a reason for the separation.');
        }

        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                'SELECT
                    e.employee_id,
                    e.position_id,
                    e.employment_status,
                    e.employment_type,
                    e.hire_date,
                    e.regularization_date,
                    e.separation_date,
                    p.department_id
                 FROM employees e
                 INNER JOIN positions p
                    ON p.position_id = e.position_id
                 WHERE e.employee_id = :employee_id
                 FOR UPDATE'
            );
            $stmt->execute([':employee_id' => $employeeId]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$employee) {
                throw new RuntimeException('Employee record not found.');
            }

            if (!empty($employee['separation_date'])) {
                throw new RuntimeException('This employee record is already separated.');
            }

            if (!empty($employee['hire_date']) && $effectiveDate < (string) $employee['hire_date']) {
                throw new InvalidArgumentException('The effective date cannot be earlier than the hire date.');
            }

            $oldStatus = (string) $employee['employment_status'];
            $employmentType = $employee['employment_type'];
            $positionId = (int) $employee['position_id'];
            $departmentId = (int) $employee['department_id'];

            if ($action === 'status_change') {
                if ($newStatus === $oldStatus) {
                    throw new InvalidArgumentException('Select a status different from the current employment status.');
                }

                if ($newStatus === 'Regular' && empty($employee['regularization_date'])) {
                    $update = $this->db->prepare(
                        'UPDATE employees
                         SET employment_status = :employment_status,
                             regularization_date = :regularization_date
                         WHERE employee_id = :employee_id'
                    );
                    $update->execute([
                        ':employment_status' => $newStatus,
                        ':regularization_date' => $effectiveDate,
                        ':employee_id' => $employeeId,
                    ]);
                } else {
                    $update = $this->db->prepare(
                        'UPDATE employees
                         SET employment_status = :employment_status
                         WHERE employee_id = :employee_id'
                    );
                    $update->execute([
                        ':employment_status' => $newStatus,
                        ':employee_id' => $employeeId,
                    ]);
                }

                $changeType = 'Status Change';
                $newHistoryStatus = $newStatus;
            } else {
                $update = $this->db->prepare(
                    'UPDATE employees
                     SET separation_date = :separation_date,
                         separation_reason = :separation_reason
                     WHERE employee_id = :employee_id'
                );
                $update->execute([
                    ':separation_date' => $effectiveDate,
                    ':separation_reason' => $remarks,
                    ':employee_id' => $employeeId,
                ]);

                $changeType = 'Separation';
                $newHistoryStatus = 'Separated';
            }

            $history = $this->db->prepare(
                'INSERT INTO employment_history
                    (employee_id, change_type, old_position_id, new_position_id,
                     old_department_id, new_department_id, old_status, new_status,
                     old_employment_type, new_employment_type, effective_date,
                     remarks, recorded_by)
                 VALUES
                    (:employee_id, :change_type, :old_position_id, :new_position_id,
                     :old_department_id, :new_department_id, :old_status, :new_status,
                     :old_employment_type, :new_employment_type, :effective_date,
                     :remarks, :recorded_by)'
            );
            $history->execute([
                ':employee_id' => $employeeId,
                ':change_type' => $changeType,
                ':old_position_id' => $positionId,
                ':new_position_id' => $positionId,
                ':old_department_id' => $departmentId,
                ':new_department_id' => $departmentId,
                ':old_status' => $oldStatus,
                ':new_status' => $newHistoryStatus,
                ':old_employment_type' => $employmentType,
                ':new_employment_type' => $employmentType,
                ':effective_date' => $effectiveDate,
                ':remarks' => $remarks !== '' ? $remarks : null,
                ':recorded_by' => $recordedBy,
            ]);

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | GET EMPLOYEE BY ID
    |--------------------------------------------------------------------------
    */

    public function getEmployeeById(int $employeeId): ?array
    {
        $sql = self::SELECT_EMPLOYEE . ' WHERE e.employee_id = :employee_id LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':employee_id', $employeeId, PDO::PARAM_INT);
        $stmt->execute();

        $employee = $stmt->fetch(PDO::FETCH_ASSOC);

        return $employee ?: null;
    }

    public function getEmployeeActivity(int $employeeId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 250));

        $sql = "
            SELECT
                al.activity_id,
                al.action,
                al.page,
                al.request_method,
                al.ip_address,
                al.user_agent,
                al.created_at,
                u.username

            FROM activity_logs al

            LEFT JOIN users u
                ON u.user_id = al.user_id

            WHERE al.employee_id = :employee_id

            ORDER BY al.created_at DESC, al.activity_id DESC
            LIMIT {$limit}
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':employee_id', $employeeId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /*
    |--------------------------------------------------------------------------
    | GET DEPARTMENTS USED BY EMPLOYEES
    |--------------------------------------------------------------------------
    */

    public function getDepartments(): array
    {
        $sql = "
            SELECT DISTINCT
                d.department_id,
                d.department_name

            FROM departments d

            INNER JOIN positions p
                ON p.department_id = d.department_id

            INNER JOIN employees e
                ON e.position_id = p.position_id

            ORDER BY d.department_name ASC
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}