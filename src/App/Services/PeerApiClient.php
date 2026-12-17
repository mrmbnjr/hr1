<?php

declare(strict_types=1);

namespace App\Services;

class PeerApiClient
{
    public function callTeam(string $team, string $path): array
    {
        $peers = env('INTEGRATION_PEERS', []);
        if (is_string($peers)) {
            $decoded = json_decode($peers, true);
            $peers = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($peers)) {
            $peers = [];
        }

        $peer = $peers[$team] ?? null;
        if (!is_array($peer) || empty($peer['url']) || empty($peer['key'])) {
            return $this->failure("No '$team' entry in INTEGRATION_PEERS");
        }

        $url = rtrim((string) $peer['url'], '/') . '/' . ltrim($path, '/');
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $local = in_array($host, ['localhost', '127.0.0.1'], true);
        if (!$local && $scheme !== 'https') {
            return $this->failure('Refusing to send the API key without HTTPS');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'X-API-Key: ' . (string) $peer['key'],
            ],
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($raw === false) {
            $message = curl_error($ch);
            curl_close($ch);
            return $this->failure('Could not connect: ' . $message, $status);
        }
        curl_close($ch);

        $body = json_decode((string) $raw, true);
        if (!is_array($body)) {
            return $this->failure("HTTP $status, and the reply was not JSON", $status);
        }
        if ($status !== 200) {
            return $this->failure((string) ($body['error'] ?? "HTTP $status"), $status);
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body['data'] ?? $body,
            'error' => null,
        ];
    }

    private function failure(string $message, int $status = 0): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'data' => null,
            'error' => $message,
        ];
    }
}
