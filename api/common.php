<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../supabase.php';

$authFile = __DIR__ . '/../admin/auth.php';
if (file_exists($authFile)) {
    require_once $authFile;
}

function isAdminLoggedIn(): bool
{
    if (function_exists('is_admin_logged_in')) {
        return (bool) is_admin_logged_in();
    }
    if (function_exists('checkAdminAuth')) {
        return (bool) checkAdminAuth();
    }

    return !empty($_SESSION['admin_logged_in'])
        || !empty($_SESSION['admin_id'])
        || !empty($_SESSION['is_admin'])
        || !empty($_SESSION['user']);
}

function sendJson(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readRequestParams(): array
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $bodyData = [];
    if (is_string($rawInput) && trim($rawInput) !== '') {
        $decoded = json_decode($rawInput, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            sendJson(400, [
                'ok' => false,
                'message' => 'Payload JSON tidak valid.'
            ]);
        }
        $bodyData = $decoded;
    }

    return array_merge($_GET, $_POST, $bodyData);
}

function respondSupabaseResult(array $result): void
{
    if (!empty($result['error'])) {
        sendJson(502, [
            'ok' => false,
            'message' => 'Koneksi cURL ke Supabase gagal: ' . $result['error'],
            'supabase' => $result
        ]);
    }

    $status = (int) ($result['status'] ?? 500);
    $ok = $status >= 200 && $status < 300;

    sendJson($ok ? 200 : $status, [
        'ok' => $ok,
        'status' => $status,
        'data' => $result['data'] ?? null
    ]);
}