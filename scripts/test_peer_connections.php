<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/src/bootstrap.php';

use App\Services\PeerApiClient;

$client = new PeerApiClient();
$peers = env('INTEGRATION_PEERS', []);
if (is_string($peers)) {
    $decoded = json_decode($peers, true);
    $peers = is_array($decoded) ? $decoded : [];
}

if (isset($argv[1], $argv[2])) {
    $result = $client->callTeam($argv[1], $argv[2]);
    echo $result['ok']
        ? json_encode($result['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        : "FAILED: {$result['error']}\n";
    exit($result['ok'] ? 0 : 1);
}

if (!$peers) {
    exit("No subsystems configured. Set INTEGRATION_PEERS in .env.\n");
}

foreach (array_keys($peers) as $team) {
    $result = $client->callTeam($team, 'health');
    echo str_pad((string) $team, 10)
        . ($result['ok'] ? 'CONNECTED' : 'FAILED - ' . $result['error'])
        . "\n";
}
