<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Services\Auth;
use Core\Database;
use PDO;
use Throwable;

class SsoController
{
    private const PENDING_REQUEST_KEY = 'sso_authorization_pending';
    private const REQUEST_LIFETIME = 600;
    private const CODE_LIFETIME_SECONDS = 60;

    public function authorize(): void
    {
        header('Cache-Control: no-store');
        header('Pragma: no-cache');
        $this->requireHttpsOrLocalhost();

        $request = $this->authorizationRequest();
        if ($request === null) {
            $this->respond(400, ['success' => false, 'error' => 'invalid_authorization_request']);
        }

        if (!Auth::check()) {
            $_SESSION[self::PENDING_REQUEST_KEY] = $request;
            header('Location: ' . url('?page=login'));
            exit;
        }

        $user = User::findById((int) Auth::userId());
        if (!$user || ($user['status'] ?? '') !== 'Active') {
            unset($_SESSION[self::PENDING_REQUEST_KEY]);
            Auth::logout();
            $this->respond(403, ['success' => false, 'error' => 'account_inactive']);
        }
        if (!empty($user['must_change_password'])) {
            $_SESSION[self::PENDING_REQUEST_KEY] = $request;
            header('Location: ' . url('?page=change-password'));
            exit;
        }

        $config = $this->configuration();
        $code = bin2hex(random_bytes(32));
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO sso_authorization_codes
                (code_hash, client_id, redirect_uri, code_challenge, user_id, expires_at)
             VALUES
                (:code_hash, :client_id, :redirect_uri, :code_challenge, :user_id,
                 DATE_ADD(NOW(), INTERVAL ' . self::CODE_LIFETIME_SECONDS . ' SECOND))'
        );
        $stmt->execute([
            ':code_hash' => hash('sha256', $code),
            ':client_id' => $request['client_id'],
            ':redirect_uri' => $request['redirect_uri'],
            ':code_challenge' => $request['code_challenge'],
            ':user_id' => (int) $user['user_id'],
        ]);
        unset($_SESSION[self::PENDING_REQUEST_KEY]);

        $separator = strpos($request['redirect_uri'], '?') === false ? '?' : '&';
        $location = $request['redirect_uri'] . $separator . http_build_query([
            'code' => $code,
            'state' => $request['state'],
        ], '', '&', PHP_QUERY_RFC3986);
        header('Location: ' . $location, true, 302);
        exit;
    }

    public function exchangeCode(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $this->requireHttpsOrLocalhost();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            $this->respond(405, ['success' => false, 'error' => 'method_not_allowed']);
        }

        $config = $this->configuration();
        $credentials = $this->clientCredentials();
        if (
            $credentials === null
            || !hash_equals($config['client_id'], $credentials['client_id'])
            || !hash_equals($config['client_secret'], $credentials['client_secret'])
        ) {
            header('WWW-Authenticate: Basic realm="HR1 SSO token endpoint"');
            $this->respond(401, ['success' => false, 'error' => 'unauthorized_client']);
        }

        $code = $_POST['code'] ?? '';
        $redirectUri = $_POST['redirect_uri'] ?? '';
        $verifier = $_POST['code_verifier'] ?? '';
        if (
            ($_POST['grant_type'] ?? '') !== 'authorization_code'
            || !is_string($code)
            || !preg_match('/^[a-f0-9]{64}$/', $code)
            || !is_string($redirectUri)
            || !hash_equals($config['redirect_uri'], $redirectUri)
            || !is_string($verifier)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
        ) {
            $this->respond(400, ['success' => false, 'error' => 'invalid_grant']);
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'SELECT code_hash, client_id, redirect_uri, code_challenge, user_id
                 FROM sso_authorization_codes
                 WHERE code_hash = :code_hash
                   AND consumed_at IS NULL
                   AND expires_at > NOW()
                 FOR UPDATE'
            );
            $stmt->execute([':code_hash' => hash('sha256', $code)]);
            $authorizationCode = $stmt->fetch(PDO::FETCH_ASSOC);
            if (
                !$authorizationCode
                || !hash_equals($config['client_id'], (string) $authorizationCode['client_id'])
                || !hash_equals($config['redirect_uri'], (string) $authorizationCode['redirect_uri'])
                || !hash_equals(
                    (string) $authorizationCode['code_challenge'],
                    self::codeChallenge($verifier)
                )
            ) {
                $db->rollBack();
                $this->respond(400, ['success' => false, 'error' => 'invalid_grant']);
            }

            $consume = $db->prepare(
                'UPDATE sso_authorization_codes
                 SET consumed_at = NOW()
                 WHERE code_hash = :code_hash AND consumed_at IS NULL'
            );
            $consume->execute([':code_hash' => hash('sha256', $code)]);
            if ($consume->rowCount() !== 1) {
                $db->rollBack();
                $this->respond(400, ['success' => false, 'error' => 'invalid_grant']);
            }

            $user = User::findById((int) $authorizationCode['user_id']);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        if (
            !$user
            || ($user['status'] ?? '') !== 'Active'
            || !empty($user['must_change_password'])
            || empty($user['role_code'])
        ) {
            $this->respond(403, ['success' => false, 'error' => 'account_not_authorized']);
        }

        $this->respond(200, [
            'success' => true,
            'identity' => [
                'sub' => (string) $user['user_id'],
                'username' => (string) $user['username'],
                'role_code' => (string) $user['role_code'],
                'employee_id' => $user['employee_id'] === null
                    ? null
                    : (int) $user['employee_id'],
            ],
        ]);
    }

    public function logout(): void
    {
        Auth::logout();
        header('Location: ' . url('?page=login'));
        exit;
    }

    private function authorizationRequest(): ?array
    {
        $config = $this->configuration();
        if (($_GET['continue'] ?? '') === '1') {
            $request = $_SESSION[self::PENDING_REQUEST_KEY] ?? null;
            if (
                !is_array($request)
                || (int) ($request['expires_at'] ?? 0) < time()
            ) {
                unset($_SESSION[self::PENDING_REQUEST_KEY]);
                return null;
            }
            return $request;
        }

        $clientId = $_GET['client_id'] ?? '';
        $redirectUri = $_GET['redirect_uri'] ?? '';
        $state = $_GET['state'] ?? '';
        $challenge = $_GET['code_challenge'] ?? '';
        if (
            !is_string($clientId)
            || !hash_equals($config['client_id'], $clientId)
            || !is_string($redirectUri)
            || !hash_equals($config['redirect_uri'], $redirectUri)
            || !is_string($state)
            || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', $state)
            || !is_string($challenge)
            || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)
            || ($_GET['code_challenge_method'] ?? '') !== 'S256'
        ) {
            return null;
        }

        return [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'code_challenge' => $challenge,
            'expires_at' => time() + self::REQUEST_LIFETIME,
        ];
    }

    private function configuration(): array
    {
        $config = [
            'client_id' => trim((string) env('HR1_SSO_CLIENT_ID', '')),
            'client_secret' => trim((string) env('HR1_SSO_CLIENT_SECRET', '')),
            'redirect_uri' => trim((string) env('HR1_SSO_HR2_REDIRECT_URI', '')),
        ];
        if (in_array('', $config, true)) {
            $this->respond(503, ['success' => false, 'error' => 'sso_not_configured']);
        }
        return $config;
    }

    private function clientCredentials(): ?array
    {
        $authorization = trim((string) (
            $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? ''
        ));
        if (!preg_match('/^Basic\s+([A-Za-z0-9+\/=]+)$/i', $authorization, $matches)) {
            return null;
        }
        $decoded = base64_decode($matches[1], true);
        if (!is_string($decoded) || strpos($decoded, ':') === false) {
            return null;
        }
        [$clientId, $clientSecret] = explode(':', $decoded, 2);
        return [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ];
    }

    private function requireHttpsOrLocalhost(): void
    {
        $https = (
            !empty($_SERVER['HTTPS'])
            && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        ) || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!$https && !$local) {
            $this->respond(426, ['success' => false, 'error' => 'https_required']);
        }
    }

    private static function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function respond(int $status, array $payload): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
}
