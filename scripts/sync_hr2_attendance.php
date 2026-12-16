<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$options = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $argument, $matches)) {
        $options[$matches[1]] = $matches[2];
    }
}

$dateFrom = $options['date-from'] ?? '';
$dateTo = $options['date-to'] ?? '';
$employeeId = $options['employee-id'] ?? null;
if (!isValidDate($dateFrom) || !isValidDate($dateTo) || $dateFrom > $dateTo) {
    fwrite(STDERR, "Usage: php scripts/sync_hr2_attendance.php --date-from=YYYY-MM-DD --date-to=YYYY-MM-DD [--employee-id=HR1_ID]\n");
    exit(2);
}
if ($employeeId !== null && (!ctype_digit($employeeId) || (int) $employeeId < 1)) {
    fwrite(STDERR, "--employee-id must be a positive HR1 employee ID.\n");
    exit(2);
}

$baseUrl = rtrim((string) env('HR2_API_BASE_URL', 'http://localhost/RAM-YUM-WMS/api'), '/');
$token = trim((string) env('HR2_ATTENDANCE_API_TOKEN', ''));
if ($token === '') {
    fwrite(STDERR, "Configure HR2_ATTENDANCE_API_TOKEN in HR1's server-side .env.\n");
    exit(1);
}
assertSecureUrl($baseUrl);

$mappings = fetchEmployeeMappings($baseUrl . '/v1/employee-mappings', $token, $employeeId);
$db = Core\Database::connection();
$upsert = $db->prepare(
    'INSERT INTO hr2_attendance_records
     (source_attendance_id, hr1_employee_id, hr2_employee_id, attendance_date,
      time_in, break_in, break_end, time_out, total_hours, status, is_ob, ob_reason,
      ot_hours, source_created_at, source_updated_at)
     VALUES
     (:source_attendance_id, :hr1_employee_id, :hr2_employee_id, :attendance_date,
      :time_in, :break_in, :break_end, :time_out, :total_hours, :status, :is_ob, :ob_reason,
      :ot_hours, :source_created_at, :source_updated_at)
     ON DUPLICATE KEY UPDATE
        hr1_employee_id = VALUES(hr1_employee_id),
        hr2_employee_id = VALUES(hr2_employee_id),
        attendance_date = VALUES(attendance_date),
        time_in = VALUES(time_in),
        break_in = VALUES(break_in),
        break_end = VALUES(break_end),
        time_out = VALUES(time_out),
        total_hours = VALUES(total_hours),
        status = VALUES(status),
        is_ob = VALUES(is_ob),
        ob_reason = VALUES(ob_reason),
        ot_hours = VALUES(ot_hours),
        source_created_at = VALUES(source_created_at),
        source_updated_at = VALUES(source_updated_at)'
);

$synced = 0;
$chunks = dateChunks($dateFrom, $dateTo);
foreach ($mappings as $mapping) {
    $hr1EmployeeId = (int) $mapping['hr1_employee_id'];
    $hr2EmployeeId = (string) $mapping['hr2_employee_id'];
    foreach ($chunks as [$chunkFrom, $chunkTo]) {
        $afterId = 0;
        do {
            $response = requestJson($baseUrl . '/attendance.php', $token, [
                'date_from' => $chunkFrom,
                'date_to' => $chunkTo,
                'employee_id' => $hr2EmployeeId,
                'after_id' => $afterId,
                'limit' => 500,
            ]);
            if (($response['ok'] ?? false) !== true || !isset($response['data'], $response['meta'])) {
                throw new RuntimeException('HR2 returned an invalid attendance response.');
            }
            if (!is_array($response['data']) || !is_array($response['meta'])) {
                throw new RuntimeException('HR2 returned an invalid attendance page.');
            }
            foreach ($response['data'] as $attendance) {
                if (!is_array($attendance) || (string) ($attendance['employee_id'] ?? '') !== $hr2EmployeeId) {
                    throw new RuntimeException('HR2 returned an attendance row for an unexpected employee.');
                }
                $attendanceId = filter_var($attendance['attendance_id'] ?? null, FILTER_VALIDATE_INT);
                if ($attendanceId === false || $attendanceId === null || $attendanceId < 1) {
                    throw new RuntimeException('HR2 returned an invalid attendance ID.');
                }
                $attendanceDate = $attendance['attendance_date'] ?? null;
                if (!is_string($attendanceDate) || !isValidDate($attendanceDate)) {
                    throw new RuntimeException('HR2 returned an invalid attendance date.');
                }
                $isOb = filter_var($attendance['is_ob'] ?? 0, FILTER_VALIDATE_INT);
                if ($isOb === false || !in_array($isOb, [0, 1], true)) {
                    throw new RuntimeException('HR2 returned an invalid offsite attendance flag.');
                }
                $upsert->execute([
                    'source_attendance_id' => $attendanceId,
                    'hr1_employee_id' => $hr1EmployeeId,
                    'hr2_employee_id' => $hr2EmployeeId,
                    'attendance_date' => $attendanceDate,
                    'time_in' => $attendance['time_in'] ?? null,
                    'break_in' => $attendance['break_in'] ?? null,
                    'break_end' => $attendance['break_end'] ?? null,
                    'time_out' => $attendance['time_out'] ?? null,
                    'total_hours' => $attendance['total_hours'] ?? null,
                    'status' => $attendance['status'] ?? null,
                    'is_ob' => $isOb,
                    'ob_reason' => $attendance['ob_reason'] ?? null,
                    'ot_hours' => $attendance['ot_hours'] ?? null,
                    'source_created_at' => $attendance['created_at'] ?? null,
                    'source_updated_at' => $attendance['updated_at'] ?? null,
                ]);
                $synced++;
            }

            $nextAfterId = filter_var($response['meta']['next_after_id'] ?? null, FILTER_VALIDATE_INT);
            if ($nextAfterId === false || $nextAfterId === null || $nextAfterId < $afterId) {
                throw new RuntimeException('HR2 returned an invalid attendance cursor.');
            }
            $hasMore = ($response['meta']['has_more'] ?? false) === true;
            if ($hasMore && $nextAfterId <= $afterId) {
                throw new RuntimeException('HR2 attendance cursor did not advance.');
            }
            $afterId = $nextAfterId;
        } while ($hasMore);
    }
}

echo json_encode([
    'ok' => true,
    'employees' => count($mappings),
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'attendance_records_upserted' => $synced,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;

function fetchEmployeeMappings(string $url, string $token, ?string $hr1EmployeeId): array
{
    if ($hr1EmployeeId !== null) {
        $response = requestJson($url, $token, ['hr1_employee_id' => $hr1EmployeeId]);
        if (($response['ok'] ?? false) !== true || !is_array($response['data'] ?? null)) {
            throw new RuntimeException('HR2 returned an invalid employee mapping response.');
        }
        foreach ($response['data'] as $mapping) {
            if (
                !is_array($mapping)
                || (string) ($mapping['hr1_employee_id'] ?? '') !== $hr1EmployeeId
                || trim((string) ($mapping['hr2_employee_id'] ?? '')) === ''
            ) {
                throw new RuntimeException('HR2 returned an unexpected employee mapping.');
            }
        }
        return $response['data'];
    }

    $mappings = [];
    $afterEmployeeId = 0;
    do {
        $response = requestJson($url, $token, [
            'after_hr1_employee_id' => $afterEmployeeId,
            'limit' => 100,
        ]);
        if (($response['ok'] ?? false) !== true || !is_array($response['data'] ?? null)) {
            throw new RuntimeException('HR2 returned an invalid employee mapping page.');
        }
        foreach ($response['data'] as $mapping) {
            if (
                !is_array($mapping)
                || !isset($mapping['hr1_employee_id'], $mapping['hr2_employee_id'])
                || filter_var($mapping['hr1_employee_id'], FILTER_VALIDATE_INT) === false
                || trim((string) $mapping['hr2_employee_id']) === ''
            ) {
                throw new RuntimeException('HR2 returned a malformed employee mapping.');
            }
            $mappings[] = $mapping;
        }
        $next = filter_var(
            $response['meta']['next_after_hr1_employee_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        if ($next === false || $next === null || $next < $afterEmployeeId) {
            throw new RuntimeException('HR2 returned an invalid employee mapping cursor.');
        }
        $hasMore = ($response['meta']['has_more'] ?? false) === true;
        if ($hasMore && $next <= $afterEmployeeId) {
            throw new RuntimeException('HR2 employee mapping cursor did not advance.');
        }
        $afterEmployeeId = $next;
    } while ($hasMore);

    return $mappings;
}

function requestJson(string $url, string $token, array $query): array
{
    $separator = strpos($url, '?') === false ? '?' : '&';
    $handle = curl_init($url . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    if ($handle === false) {
        throw new RuntimeException('Unable to initialize the HR2 API request.');
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if ($body === false) {
        throw new RuntimeException('HR2 API request failed: ' . $error);
    }
    if ($status === 401) {
        throw new RuntimeException('HR2 rejected the configured bearer token (HTTP 401).');
    }
    if ($status === 403) {
        throw new RuntimeException('HR2 denied access to the requested integration endpoint (HTTP 403).');
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('HR2 API returned HTTP ' . $status . '.');
    }
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('HR2 API returned invalid JSON.');
    }
    return $decoded;
}

function assertSecureUrl(string $url): void
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        throw new RuntimeException('HR2_API_BASE_URL must be an absolute URL.');
    }
    $host = strtolower((string) $parts['host']);
    $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if ($scheme !== 'https' && !($isLocal && $scheme === 'http')) {
        throw new RuntimeException('HR2 API requests must use HTTPS except on localhost.');
    }
}

function dateChunks(string $from, string $to): array
{
    $chunks = [];
    $cursor = new DateTimeImmutable($from);
    $end = new DateTimeImmutable($to);
    while ($cursor <= $end) {
        $chunkEnd = $cursor->modify('+30 days');
        if ($chunkEnd > $end) {
            $chunkEnd = $end;
        }
        $chunks[] = [$cursor->format('Y-m-d'), $chunkEnd->format('Y-m-d')];
        $cursor = $chunkEnd->modify('+1 day');
    }
    return $chunks;
}

function isValidDate(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}
