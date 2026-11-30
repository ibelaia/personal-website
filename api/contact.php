<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$params = readRequestParams();
$action = strtolower(trim((string) ($params['action'] ?? ($method === 'GET' ? 'read' : 'create'))));

if ($action === 'create' || $action === 'insert') {
    $name = trim((string) ($params['name'] ?? ($params['data']['name'] ?? '')));
    $email = trim((string) ($params['email'] ?? ($params['data']['email'] ?? '')));
    $subject = trim((string) ($params['subject'] ?? ($params['data']['subject'] ?? '')));
    $message = trim((string) ($params['message'] ?? ($params['data']['message'] ?? '')));

    if ($name === '' || $email === '' || $message === '') {
        sendJson(400, ['ok' => false, 'message' => 'Nama, email, dan pesan wajib diisi.']);
    }

    $payload = [
        'name' => $name,
        'email' => $email,
        'subject' => $subject,
        'message' => $message
    ];
    respondSupabaseResult(supabase('contact_messages', 'POST', $payload, ''));
}

if (!isAdminLoggedIn()) {
    sendJson(401, ['ok' => false, 'message' => 'Unauthorized: silakan login admin terlebih dahulu.']);
}

if ($action === 'read' || $action === 'list' || $action === 'get') {
    $query = trim((string) ($params['query'] ?? 'select=*&order=created_at.desc'));
    respondSupabaseResult(supabase('contact_messages', 'GET', null, $query));
}

if ($action === 'delete') {
    $id = trim((string) ($params['id'] ?? ''));
    if ($id === '') {
        sendJson(400, ['ok' => false, 'message' => 'Parameter "id" wajib diisi saat delete.']);
    }
    respondSupabaseResult(supabase('contact_messages', 'DELETE', null, 'id=eq.' . rawurlencode($id)));
}

sendJson(400, ['ok' => false, 'message' => 'Action tidak didukung.']);