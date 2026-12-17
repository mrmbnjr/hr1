<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Database;
use PDO;
use Throwable;

class ApiController
{
    private const EMPLOYEE_SQL = "
        SELECT e.employee_number,
               COALESCE(p.first_name, a.first_name) AS first_name,
               COALESCE(p.middle_name, a.middle_name) AS middle_name,
               COALESCE(p.last_name, a.last_name) AS last_name,
               pos.position_id,
               pos.position_name,
               d.department_id,
               d.department_name,
               s.employee_number AS supervisor_number,
               e.hire_date,
               e.employment_status,
               e.employment_type,
               e.separation_date,
               (e.separation_date IS NULL OR e.separation_date >= CURDATE()) AS is_active
        FROM employees e
        JOIN positions pos ON pos.position_id = e.position_id
        JOIN departments d ON d.department_id = pos.department_id
        LEFT JOIN employee_profiles p ON p.employee_id = e.employee_id
        LEFT JOIN applicants a ON a.applicant_id = e.applicant_id
        LEFT JOIN employees s ON s.employee_id = e.supervisor_id
        WHERE e.employee_number IS NOT NULL
    ";

    public function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        try {
            $this->requireHttpsOrLocalhost();

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                header('Allow: GET');
                $this->respond(405, ['error' => 'Only GET is supported']);
            }

            $client = $this->authenticate();
            $this->logApiCall($client);

            $route = trim((string) ($_GET['api_route'] ?? ''), '/');
            $parts = $route === '' ? [] : explode('/', $route);

            if (($parts[0] ?? '') === 'v1') {
                array_shift($parts);
            }

            $resource = $parts[0] ?? '';
            $id = isset($parts[1]) ? rawurldecode($parts[1]) : null;

            if (count($parts) > 2 || ($id !== null && $resource !== 'employees')) {
                $this->respond(404, ['error' => 'Unknown endpoint']);
            }

            switch ($resource) {
                case 'health':
                    $this->respond(200, [
                        'data' => [
                            'system' => 'team1',
                            'status' => 'ok',
                            'you_are' => $client['team_code'],
                        ],
                    ]);

                case 'employees':
                    $this->requireScope($client, 'employees');
                    $db = Database::connection();

                    if ($id !== null) {
                        $stmt = $db->prepare(self::EMPLOYEE_SQL . ' AND e.employee_number = ?');
                        $stmt->execute([$id]);
                        $row = $stmt->fetch(PDO::FETCH_ASSOC);
                        if (!$row) {
                            $this->respond(404, ['error' => 'Employee not found']);
                        }
                        $this->respond(200, ['data' => $row]);
                    }

                    $sql = self::EMPLOYEE_SQL;
                    if (($_GET['active'] ?? '') === '1') {
                        $sql .= ' AND (e.separation_date IS NULL OR e.separation_date >= CURDATE())';
                    }
                    $rows = $db->query($sql . ' ORDER BY e.employee_number')->fetchAll(PDO::FETCH_ASSOC);
                    $this->respond(200, ['data' => $rows]);

                case 'departments':
                    $this->requireScope($client, 'org');
                    $rows = Database::connection()->query(
                        'SELECT department_id, department_name, status FROM departments ORDER BY department_id'
                    )->fetchAll(PDO::FETCH_ASSOC);
                    $this->respond(200, ['data' => $rows]);

                case 'positions':
                    $this->requireScope($client, 'org');
                    $rows = Database::connection()->query(
                        'SELECT position_id, position_name, department_id FROM positions ORDER BY position_id'
                    )->fetchAll(PDO::FETCH_ASSOC);
                    $this->respond(200, ['data' => $rows]);

                case 'changes':
                    $this->requireScope($client, 'changes');
                    $after = max(0, filter_var($_GET['after'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
                    $stmt = Database::connection()->prepare(
                        'SELECT h.history_id, e.employee_number, h.change_type, h.effective_date,
                                h.old_position_id, h.new_position_id,
                                h.old_department_id, h.new_department_id,
                                h.old_status, h.new_status,
                                h.old_employment_type, h.new_employment_type, h.created_at
                         FROM employment_history h
                         JOIN employees e ON e.employee_id = h.employee_id
                         WHERE h.history_id > ? AND e.employee_number IS NOT NULL
                         ORDER BY h.history_id
                         LIMIT 100'
                    );
                    $stmt->execute([$after]);
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $last = $rows ? (int) end($rows)['history_id'] : $after;
                    $this->respond(200, ['data' => $rows, 'last_id' => $last]);

                default:
                    $this->respond(404, ['error' => 'Unknown endpoint']);
            }
        } catch (Throwable $error) {
            if (http_response_code() < 400) {
                error_log('Team 1 API: ' . $error->getMessage());
                $this->respond(500, ['error' => 'Server error. Check the PHP/Apache error log.']);
            }
            throw $error;
        }
    }

    private function authenticate(): array
    {
        $key = trim((string) (
            $_SERVER['HTTP_X_API_KEY']
            ?? $_SERVER['REDIRECT_HTTP_X_API_KEY']
            ?? ''
        ));
        if ($key === '') {
            $this->respond(401, ['error' => 'Missing X-API-Key header']);
        }

        $stmt = Database::connection()->prepare(
            'SELECT team_code, scopes
             FROM api_clients
             WHERE key_hash = ? AND is_active = 1'
        );
        $stmt->execute([hash('sha256', $key)]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$client) {
            $this->respond(401, ['error' => 'Invalid or disabled API key']);
        }
        return $client;
    }

    private function requireScope(array $client, string $scope): void
    {
        $scopes = array_filter(array_map('trim', explode(',', (string) $client['scopes'])));
        if (!in_array($scope, $scopes, true)) {
            $this->respond(403, ['error' => "Your key does not have the '$scope' permission"]);
        }
    }

    private function logApiCall(array $client): void
    {
        $route = trim((string) ($_GET['api_route'] ?? ''), '/');
        $stmt = Database::connection()->prepare(
            'INSERT INTO activity_logs
                (action, page, request_method, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            substr('API call by ' . $client['team_code'], 0, 150),
            substr('api/' . $route, 0, 100),
            substr((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10),
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
        ]);
    }

    private function requireHttpsOrLocalhost(): void
    {
        $https = (
            !empty($_SERVER['HTTPS'])
            && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        ) || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $hostName = explode(':', $host, 2)[0];
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $local = in_array($remote, ['127.0.0.1', '::1'], true)
            || in_array($hostName, ['localhost', '127.0.0.1'], true);
        if (!$https && !$local) {
            $this->respond(426, ['error' => 'HTTPS is required']);
        }
    }

    private function respond(int $status, array $body): never
    {
        http_response_code($status);
        echo json_encode(
            $body,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }
}
