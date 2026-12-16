<?php

namespace App\Controllers;

use App\Models\Integration;

class IntegrationApiController
{
    private const MAX_LIMIT = 100;
    private const DEFAULT_LIMIT = 50;

    public function employmentEvents(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (!$this->isSecureRequest() && !$this->isLocalRequest()) {
            $this->respond(426, ['success' => false, 'error' => 'https_required']);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            $this->respond(405, ['success' => false, 'error' => 'method_not_allowed']);
        }

        $configuredKey = (string) env('HR1_INTEGRATION_API_KEY', '');
        if ($configuredKey === '') {
            error_log('Outbound integration API is unavailable: HR1_INTEGRATION_API_KEY is not configured.');
            $this->respond(503, ['success' => false, 'error' => 'integration_not_configured']);
        }

        $authorization = trim((string) (
            $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? ''
        ));
        if (
            !preg_match('/^Bearer\s+([^\s]+)$/i', $authorization, $matches)
            || !hash_equals($configuredKey, $matches[1])
        ) {
            header('WWW-Authenticate: Bearer');
            $this->respond(401, ['success' => false, 'error' => 'unauthorized']);
        }

        $afterId = $this->queryInteger('after_id', 0);
        $limit = $this->queryInteger('limit', self::DEFAULT_LIMIT);
        if ($afterId === null || $limit === null || $limit < 1 || $limit > self::MAX_LIMIT) {
            $this->respond(400, [
                'success' => false,
                'error' => 'invalid_query',
                'message' => 'after_id must be a non-negative integer and limit must be between 1 and 100.',
            ]);
        }

        $rows = (new Integration())->getEmploymentEvents($afterId, $limit + 1);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }

        $events = array_map(static function (array $row): array {
            $historyId = (int) $row['history_id'];
            unset($row['history_id']);

            return [
                'event_id' => $historyId,
                'event_type' => $row['change_type'],
                'effective_date' => $row['effective_date'],
                'employee' => [
                    'employee_id' => (int) $row['employee_id'],
                    'employee_number' => $row['employee_number'],
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'central_branch_id' => $row['central_branch_id'],
                    'supervisor_id' => $row['supervisor_id'] === null ? null : (int) $row['supervisor_id'],
                    'hire_date' => $row['hire_date'],
                    'employment_status' => $row['employment_status'],
                    'employment_type' => $row['employment_type'],
                    'regularization_date' => $row['regularization_date'],
                    'separation_date' => $row['separation_date'],
                    'position' => [
                        'id' => $row['position_id'] === null ? null : (int) $row['position_id'],
                        'name' => $row['position_name'],
                    ],
                    'department' => [
                        'id' => $row['department_id'] === null ? null : (int) $row['department_id'],
                        'name' => $row['department_name'],
                    ],
                ],
                'change' => [
                    'old_status' => $row['old_status'],
                    'new_status' => $row['new_status'],
                    'old_employment_type' => $row['old_employment_type'],
                    'new_employment_type' => $row['new_employment_type'],
                    'old_position' => $row['old_position_name'],
                    'new_position' => $row['new_position_name'],
                    'old_department' => $row['old_department_name'],
                    'new_department' => $row['new_department_name'],
                ],
            ];
        }, $rows);

        $nextAfterId = $events === []
            ? $afterId
            : $events[count($events) - 1]['event_id'];

        $this->respond(200, [
            'success' => true,
            'data' => $events,
            'meta' => [
                'after_id' => $afterId,
                'next_after_id' => $nextAfterId,
                'has_more' => $hasMore,
            ],
        ]);
    }

    private function isSecureRequest(): bool
    {
        return (
            !empty($_SERVER['HTTPS'])
            && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        ) || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    private function isLocalRequest(): bool
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    private function queryInteger(string $key, int $default): ?int
    {
        if (!array_key_exists($key, $_GET)) {
            return $default;
        }

        $value = $_GET[$key];
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        return $parsed === false ? null : $parsed;
    }

    private function respond(int $status, array $body): never
    {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
}
