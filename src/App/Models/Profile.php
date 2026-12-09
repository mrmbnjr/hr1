<?php

namespace App\Models;

use Core\Database;
use PDO;

/**
 * Read/write access for the signed-in user's own profile page.
 *
 * Design notes
 * ------------
 * - Personal details are stored on `employee_profiles`, separate from the
 *   applicant snapshot created during recruitment.
 * - Reads are intentionally read-only and safe to call on every page load.
 */
class Profile
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    /**
     * Everything the profile page needs about one account.
     *
     * Aliases avoid collisions between `users.email` (sign-in address) and
     * the contact email stored on an employee profile.
     */
    public function getProfile(int $userId): ?array
    {
        $sql = "
            SELECT
                u.user_id,
                u.employee_id,
                u.role_id,
                u.username,
                u.email AS account_email,
                u.email_verified_at,
                u.status,
                u.must_change_password,
                u.created_at,
                r.role_code,
                r.role_name,
                e.employee_number,
                e.hire_date,
                e.employment_status,
                e.employment_type,
                e.regularization_date,
                e.separation_date,
                e.separation_reason,
                p.position_name,
                d.department_name,
                ap.applicant_id,
                COALESCE(ep.first_name, ap.first_name) AS first_name,
                COALESCE(ep.middle_name, ap.middle_name) AS middle_name,
                COALESCE(ep.last_name, ap.last_name) AS last_name,
                COALESCE(ep.personal_email, ap.email) AS personal_email,
                COALESCE(ep.phone, ap.phone) AS phone,
                COALESCE(ep.address, ap.address) AS address,
                ep.birth_date,
                ep.sex,
                ep.civil_status
            FROM users u
            INNER JOIN roles r ON r.role_id = u.role_id
            LEFT JOIN employees e ON e.employee_id = u.employee_id
            LEFT JOIN applicants ap ON ap.applicant_id = e.applicant_id
            LEFT JOIN employee_profiles ep ON ep.employee_id = e.employee_id
            LEFT JOIN positions p ON p.position_id = e.position_id
            LEFT JOIN departments d ON d.department_id = p.department_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);

        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        return $profile ?: null;
    }

    public function getPrimaryEmergencyContact(int $employeeId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT contact_id, contact_name, relationship, phone
             FROM employee_emergency_contacts
             WHERE employee_id = :employee_id AND is_primary = TRUE
             LIMIT 1'
        );
        $stmt->execute([':employee_id' => $employeeId]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);

        return $contact ?: null;
    }

    public function savePrimaryEmergencyContact(int $employeeId, array $data): bool
    {
        $contact = $this->getPrimaryEmergencyContact($employeeId);

        if ($contact !== null) {
            $stmt = $this->db->prepare(
                'UPDATE employee_emergency_contacts
                 SET contact_name = :contact_name,
                     relationship = :relationship,
                     phone = :phone
                 WHERE contact_id = :contact_id AND employee_id = :employee_id'
            );

            return $stmt->execute([
                ':contact_name' => $data['contact_name'],
                ':relationship' => $data['relationship'],
                ':phone' => $data['phone'],
                ':contact_id' => (int) $contact['contact_id'],
                ':employee_id' => $employeeId,
            ]);
        }

        $stmt = $this->db->prepare(
            'INSERT INTO employee_emergency_contacts
                (employee_id, contact_name, relationship, phone, is_primary)
             VALUES
                (:employee_id, :contact_name, :relationship, :phone, TRUE)'
        );

        return $stmt->execute([
            ':employee_id' => $employeeId,
            ':contact_name' => $data['contact_name'],
            ':relationship' => $data['relationship'],
            ':phone' => $data['phone'],
        ]);
    }

    public function deletePrimaryEmergencyContact(int $employeeId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM employee_emergency_contacts
             WHERE employee_id = :employee_id AND is_primary = TRUE'
        );

        return $stmt->execute([':employee_id' => $employeeId]);
    }

    /**
     * Most recent activity entries for the account.
     */
    public function getRecentActivity(int $userId, int $limit = 12): array
    {
        $limit = max(1, min(50, $limit));

        $sql = "
            SELECT activity_id, action, page, request_method, ip_address, created_at
            FROM activity_logs
            WHERE user_id = :user_id
            ORDER BY activity_id DESC
            LIMIT {$limit}
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Small counters used by the activity panel and the side cards.
     */
    public function getActivitySummary(int $userId): array
    {
        $sql = "
            SELECT
                COUNT(*) AS total,
                SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS last_week,
                COUNT(DISTINCT page) AS pages,
                MAX(created_at) AS last_at
            FROM activity_logs
            WHERE user_id = :user_id
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'last_week' => (int) ($row['last_week'] ?? 0),
            'pages'     => (int) ($row['pages'] ?? 0),
            'last_at'   => $row['last_at'] ?? null,
        ];
    }

    // -----------------------------------------------------------------
    // Uniqueness guards (used by the controller before writing)
    // -----------------------------------------------------------------

    public function usernameExists(string $username, int $userId): bool
    {
        return $this->valueTaken('users', 'username', $username, 'user_id', $userId);
    }

    public function accountEmailExists(string $email, int $userId): bool
    {
        return $this->valueTaken('users', 'email', $email, 'user_id', $userId);
    }

    public function personalEmailExists(string $email, int $employeeId): bool
    {
        return $this->valueTaken('employee_profiles', 'personal_email', $email, 'employee_id', $employeeId);
    }

    public function phoneExists(string $phone, int $employeeId): bool
    {
        return $this->valueTaken('employee_profiles', 'phone', $phone, 'employee_id', $employeeId);
    }

    /**
     * True when $value already exists in $column, ignoring the row that
     * belongs to $ownerId so a record never collides with itself.
     *
     * The table/column names are internal literals, never user input.
     */
    private function valueTaken(
        string $table,
        string $column,
        string $value,
        string $ownerColumn,
        int $ownerId
    ): bool {
        $sql = "SELECT 1 FROM {$table} WHERE {$column} = :value AND {$ownerColumn} <> :owner_id LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':value' => $value, ':owner_id' => $ownerId]);

        return (bool) $stmt->fetchColumn();
    }

    // -----------------------------------------------------------------
    // Writes
    // -----------------------------------------------------------------

    /**
     * Update the sign-in identity of an account.
     *
     * When the email actually changes we clear `email_verified_at`, because a
     * brand new address has not been verified yet.
     */
    public function updateAccount(int $userId, string $username, string $email, bool $resetVerification): bool
    {
        $sql = 'UPDATE users SET username = :username, email = :email';

        if ($resetVerification) {
            $sql .= ', email_verified_at = NULL';
        }

        $sql .= ' WHERE user_id = :user_id';

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':username' => $username,
            ':email'    => $email,
            ':user_id'  => $userId,
        ]);
    }

    /**
     * Replace the password hash and clear the "must change password" flag.
     */
    public function updatePassword(int $userId, string $passwordHash): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET password = :password, must_change_password = 0
             WHERE user_id = :user_id'
        );

        return $stmt->execute([
            ':password' => $passwordHash,
            ':user_id'  => $userId,
        ]);
    }

    /**
     * Insert or update the employee's personal profile without changing the
     * recruitment applicant snapshot.
     */
    public function updatePersonalInfo(int $employeeId, array $data): bool
    {
        $stmt = $this->db->prepare(
            'INSERT INTO employee_profiles
                (employee_id, first_name, middle_name, last_name,
                 personal_email, phone, address, birth_date, sex, civil_status)
             VALUES
                (:employee_id, :first_name, :middle_name, :last_name,
                 :email, :phone, :address, :birth_date, :sex, :civil_status)
             ON DUPLICATE KEY UPDATE
                 first_name = VALUES(first_name),
                 middle_name = VALUES(middle_name),
                 last_name = VALUES(last_name),
                 personal_email = VALUES(personal_email),
                 phone = VALUES(phone),
                 address = VALUES(address),
                 birth_date = VALUES(birth_date),
                 sex = VALUES(sex),
                 civil_status = VALUES(civil_status)'
        );

        return $stmt->execute([
            ':employee_id' => $employeeId,
            ':first_name'   => $data['first_name'],
            ':middle_name'  => $data['middle_name'],
            ':last_name'    => $data['last_name'],
            ':email'        => $data['email'],
            ':phone'        => $data['phone'],
            ':address'      => $data['address'],
            ':birth_date'   => $data['birth_date'],
            ':sex'          => $data['sex'],
            ':civil_status' => $data['civil_status'],
        ]);
    }
}
