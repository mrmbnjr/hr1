<?php

namespace App\Models;

use Core\Database;
use PDO;

class Integration
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function getEmploymentEvents(int $afterId, int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                h.history_id,
                h.change_type,
                h.effective_date,
                h.old_status,
                h.new_status,
                h.old_employment_type,
                h.new_employment_type,
                e.employee_id,
                e.employee_number,
                e.central_branch_id,
                e.supervisor_id,
                e.hire_date,
                e.employment_status,
                e.employment_type,
                e.regularization_date,
                e.separation_date,
                p.position_id,
                p.position_name,
                ep.first_name,
                ep.last_name,
                d.department_id,
                d.department_name,
                old_position.position_name AS old_position_name,
                new_position.position_name AS new_position_name,
                old_department.department_name AS old_department_name,
                new_department.department_name AS new_department_name
             FROM employment_history h
             INNER JOIN employees e
                ON e.employee_id = h.employee_id
             LEFT JOIN employee_profiles ep
                ON ep.employee_id = e.employee_id
             LEFT JOIN positions p
                ON p.position_id = e.position_id
             LEFT JOIN departments d
                ON d.department_id = p.department_id
             LEFT JOIN positions old_position
                ON old_position.position_id = h.old_position_id
             LEFT JOIN positions new_position
                ON new_position.position_id = h.new_position_id
             LEFT JOIN departments old_department
                ON old_department.department_id = h.old_department_id
             LEFT JOIN departments new_department
                ON new_department.department_id = h.new_department_id
             WHERE h.history_id > :after_id
               AND h.change_type IN ('Hired', 'Status Change', 'Separation')
             ORDER BY h.history_id ASC
             LIMIT :row_limit"
        );
        $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $stmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
