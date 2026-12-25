<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): array {
    $u = current_user();
    if (!$u) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
        exit;
    }
    return $u;
}

function require_super_admin(): array {
    $u = require_login();
    if (($u['role'] ?? '') !== 'admin_super') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Akses ditolak: khusus admin_super']);
        exit;
    }
    return $u;
}

function write_audit(int $userId, string $action, string $entityType, int $entityId, array $detail = []): void {
    $stmt = db()->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, detail_json) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $action, $entityType, $entityId, json_encode($detail, JSON_UNESCAPED_UNICODE)]);
}