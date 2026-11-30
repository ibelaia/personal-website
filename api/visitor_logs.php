<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$params = readRequestParams();
$action = strtolower(trim((string) ($params['action'] ?? ($method === 'GET' ? 'read' : 'create'))));

if ($action === 'create' || $action === 'insert' || $action === 'log') {
    $path = trim((string) ($params['path'] ?? '/'));
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    respondSupabaseResult(supabase('visitor_logs', 'POST', [
        'path' => $path !== '' ? $path : '/',
        'user_agent' => $ua
    ], ''));
}

if (!isAdminLoggedIn()) {
    sendJson(401, ['ok' => false, 'message' => 'Unauthorized: silakan login admin terlebih dahulu.']);
}

$query = trim((string) ($params['query'] ?? 'select=*&order=created_at.desc&limit=100'));
respondSupabaseResult(supabase('visitor_logs', 'GET', null, $query));