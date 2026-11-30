<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$params = readRequestParams();
$action = strtolower(trim((string) ($params['action'] ?? match ($method) {
    'GET' => 'read',
    'POST' => 'create',
    'PATCH', 'PUT' => 'update',
    'DELETE' => 'delete',
    default => 'read'
})));

if ($action === 'read' || $action === 'list' || $action === 'get') {
    $query = trim((string) ($params['query'] ?? 'select=*&order=sort_order.asc,created_at.desc'));
    if (!empty($params['id'])) {
        $query .= '&id=eq.' . rawurlencode((string) $params['id']);
    }
    if (isset($params['show_home']) && $params['show_home'] !== '') {
        $flag = filter_var($params['show_home'], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $query .= '&show_home=eq.' . $flag;
    }
    respondSupabaseResult(supabase('achievements', 'GET', null, $query));
}

if (!isAdminLoggedIn()) {
    sendJson(401, ['ok' => false, 'message' => 'Unauthorized: silakan login admin terlebih dahulu.']);
}

switch ($action) {
    case 'create':
    case 'insert': {
        $data = $params['data'] ?? null;
        if (!is_array($data) || $data === []) {
            sendJson(400, ['ok' => false, 'message' => 'Field "data" wajib diisi.']);
        }
        respondSupabaseResult(supabase('achievements', 'POST', $data, ''));
    }
    case 'update':
    case 'patch': {
        $data = $params['data'] ?? null;
        $id = trim((string) ($params['id'] ?? ''));
        if (!is_array($data) || $data === [] || $id === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id" dan "data" wajib diisi.']);
        }
        respondSupabaseResult(supabase('achievements', 'PATCH', $data, 'id=eq.' . rawurlencode($id)));
    }
    case 'delete': {
        $id = trim((string) ($params['id'] ?? ''));
        if ($id === '') {
            sendJson(400, ['ok' => false, 'message' => 'Parameter "id" wajib diisi saat delete.']);
        }
        respondSupabaseResult(supabase('achievements', 'DELETE', null, 'id=eq.' . rawurlencode($id)));
    }
    default:
        sendJson(400, ['ok' => false, 'message' => 'Action tidak didukung.']);
}