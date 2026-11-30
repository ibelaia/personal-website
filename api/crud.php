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

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$params = readRequestParams();
$action = strtolower(trim((string) ($params['action'] ?? '')));
$table = trim((string) ($params['table'] ?? ''));

if ($action === '') {
    $action = match ($method) {
        'GET' => 'read',
        'POST' => 'create',
        'PATCH', 'PUT' => 'update',
        'DELETE' => 'delete',
        default => ''
    };
}

$allowedTables = [
    'translations',
    'achievements',
    'contact_messages',
    'visitor_logs'
];

if ($table === '' || !in_array($table, $allowedTables, true)) {
    sendJson(400, [
        'ok' => false,
        'message' => 'Tabel tidak valid atau tidak terdaftar.'
    ]);
}

// Form kontak publik dan log kunjungan boleh POST tanpa sesi admin
$isPublicWrite = ($table === 'contact_messages' && in_array($action, ['create', 'insert'], true))
    || ($table === 'visitor_logs' && in_array($action, ['create', 'insert', 'log'], true));

$writeActions = ['create', 'insert', 'upsert', 'update', 'patch', 'delete'];
if (in_array($action, $writeActions, true) && !$isPublicWrite && !isAdminLoggedIn()) {
    sendJson(401, [
        'ok' => false,
        'message' => 'Unauthorized: silakan login admin terlebih dahulu.'
    ]);
}

$query = trim((string) ($params['query'] ?? ''));

switch ($action) {
    case 'read':
    case 'list':
    case 'get': {
        if ($query === '') {
            if ($table === 'translations') {
                $query = 'select=key,id_text,en_text,updated_at&order=key.asc';
            } elseif ($table === 'achievements') {
                $query = 'select=*&order=sort_order.asc,created_at.desc';
            } elseif ($table === 'contact_messages' || $table === 'visitor_logs') {
                $query = 'select=*&order=created_at.desc';
            } else {
                $query = 'select=*';
            }

            if (!empty($params['id'])) {
                $query .= '&id=eq.' . rawurlencode((string) $params['id']);
            }
            if (!empty($params['key'])) {
                $query .= '&key=eq.' . rawurlencode((string) $params['key']);
            }
        }
        respondSupabaseResult(supabase($table, 'GET', null, $query));
    }

    case 'create':
    case 'insert': {
        if ($table === 'contact_messages') {
            $name = trim((string) ($params['name'] ?? ($params['data']['name'] ?? '')));
            $email = trim((string) ($params['email'] ?? ($params['data']['email'] ?? '')));
            $subject = trim((string) ($params['subject'] ?? ($params['data']['subject'] ?? '')));
            $message = trim((string) ($params['message'] ?? ($params['data']['message'] ?? '')));

            if ($name === '' || $email === '' || $message === '') {
                sendJson(400, ['ok' => false, 'message' => 'Nama, email, dan pesan wajib diisi.']);
            }

            respondSupabaseResult(supabase('contact_messages', 'POST', [
                'name' => $name,
                'email' => $email,
                'subject' => $subject,
                'message' => $message
            ], $query));
        }

        if ($table === 'visitor_logs') {
            $path = trim((string) ($params['path'] ?? '/'));
            $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            respondSupabaseResult(supabase('visitor_logs', 'POST', [
                'path' => $path !== '' ? $path : '/',
                'user_agent' => $ua
            ], $query));
        }

        $data = $params['data'] ?? null;
        if (!is_array($data) || $data === []) {
            sendJson(400, ['ok' => false, 'message' => 'Field "data" wajib diisi.']);
        }
        respondSupabaseResult(supabase($table, 'POST', $data, $query));
    }

    case 'upsert': {
        $data = $params['data'] ?? null;
        if (!is_array($data) || $data === []) {
            sendJson(400, ['ok' => false, 'message' => 'Field "data" wajib diisi untuk upsert.']);
        }
        $onConflict = trim((string) ($params['on_conflict'] ?? ($table === 'translations' ? 'key' : 'id')));
        $upsertQuery = $query !== '' ? $query : ('on_conflict=' . rawurlencode($onConflict));
        respondSupabaseResult(supabase($table, 'POST', $data, $upsertQuery));
    }

    case 'update':
    case 'patch': {
        $data = $params['data'] ?? null;
        if (!is_array($data) || $data === []) {
            sendJson(400, ['ok' => false, 'message' => 'Field "data" wajib diisi untuk update.']);
        }

        $filter = trim((string) ($params['filter'] ?? ''));
        if ($filter === '' && !empty($params['id'])) {
            $filter = 'id=eq.' . rawurlencode((string) $params['id']);
        }
        if ($filter === '' && !empty($params['key'])) {
            $filter = 'key=eq.' . rawurlencode((string) $params['key']);
        }
        if ($filter === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id", "key", atau "filter" wajib disertakan saat update.']);
        }

        respondSupabaseResult(supabase($table, 'PATCH', $data, ltrim($filter, '&?')));
    }

    case 'delete': {
        $filter = trim((string) ($params['filter'] ?? ''));
        if ($filter === '' && !empty($params['id'])) {
            $filter = 'id=eq.' . rawurlencode((string) $params['id']);
        }
        if ($filter === '' && !empty($params['key'])) {
            $filter = 'key=eq.' . rawurlencode((string) $params['key']);
        }
        if ($filter === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id", "key", atau "filter" wajib disertakan saat delete.']);
        }

        respondSupabaseResult(supabase($table, 'DELETE', null, ltrim($filter, '&?')));
    }

    default:
        sendJson(400, ['ok' => false, 'message' => 'Action tidak didukung.']);
}