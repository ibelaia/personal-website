<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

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

$writeActions = ['create', 'insert', 'upsert', 'update', 'patch', 'delete'];
if (in_array($action, $writeActions, true) && !isAdminLoggedIn()) {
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
            $query = 'select=*';
            if (!empty($params['id'])) {
                $query .= '&id=eq.' . rawurlencode((string) $params['id']);
            }
        }
        respondSupabaseResult(supabase($table, 'GET', null, $query));
    }

    case 'create':
    case 'insert': {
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
        if ($filter === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id" atau "filter" wajib disertakan saat update.']);
        }

        respondSupabaseResult(supabase($table, 'PATCH', $data, ltrim($filter, '&?')));
    }

    case 'delete': {
        $filter = trim((string) ($params['filter'] ?? ''));
        if ($filter === '' && !empty($params['id'])) {
            $filter = 'id=eq.' . rawurlencode((string) $params['id']);
        }
        if ($filter === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id" atau "filter" wajib disertakan saat delete.']);
        }

        respondSupabaseResult(supabase($table, 'DELETE', null, ltrim($filter, '&?')));
    }

    default:
        sendJson(400, ['ok' => false, 'message' => 'Action tidak didukung.']);
}   