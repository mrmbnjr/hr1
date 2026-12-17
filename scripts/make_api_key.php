<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/bootstrap.php';

use Core\Database;

$allowed = ['employees', 'org', 'changes'];
$team = $argv[1] ?? '';
$scopes = preg_split('/[\s,]+/', implode(' ', array_slice($argv, 2)), -1, PREG_SPLIT_NO_EMPTY);

if ($team === '' || !$scopes || array_diff($scopes, $allowed)) {
    exit("Usage: php scripts/make_api_key.php <team> <permissions>\nPermissions: " . implode(', ', $allowed) . "\n");
}

$key = bin2hex(random_bytes(32));
$stmt = Database::connection()->prepare(
    'INSERT INTO api_clients (team_code, key_hash, scopes)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE
        key_hash = VALUES(key_hash),
        scopes = VALUES(scopes),
        is_active = 1'
);
$stmt->execute([$team, hash('sha256', $key), implode(',', $scopes)]);

echo "API key for $team (shown only once; send it privately):\n$key\n";
