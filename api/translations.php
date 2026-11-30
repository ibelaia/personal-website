<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$params = readRequestParams();
$action = strtolower(trim((string) ($params['action'] ?? ($method === 'GET' ? 'read' : 'upsert'))));

if ($action === 'read' || $action === 'list' || $action === 'get') {
    $query = trim((string) ($params['query'] ?? 'select=key,id_text,en_text,updated_at&order=key.asc'));
    if (!empty($params['key'])) {
        $query .= '&key=eq.' . rawurlencode((string) $params['key']);
    }
    respondSupabaseResult(supabase('translations', 'GET', null, $query));
}

if (!isAdminLoggedIn()) {
    sendJson(401, ['ok' => false, 'message' => 'Unauthorized: silakan login admin terlebih dahulu.']);
}

if ($action === 'delete') {
    $key = trim((string) ($params['key'] ?? ''));
    if ($key === '') {
        sendJson(400, ['ok' => false, 'message' => 'Parameter "key" wajib diisi saat delete.']);
    }
    respondSupabaseResult(supabase('translations', 'DELETE', null, 'key=eq.' . rawurlencode($key)));
}

$data = $params['data'] ?? null;
if (!is_array($data) || $data === []) {
    sendJson(400, ['ok' => false, 'message' => 'Field "data" wajib diisi.']);
}

$onConflict = trim((string) ($params['on_conflict'] ?? 'key'));
respondSupabaseResult(supabase('translations', 'POST', $data, 'on_conflict=' . rawurlencode($onConflict)));