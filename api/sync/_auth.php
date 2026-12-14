<?php
declare(strict_types=1);

/**
 * Shared authentication and JSON helpers for /api/sync endpoints.
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?$#i', $origin)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

define('SYNC_BASE_ROOT', dirname(__DIR__, 2));

require_once SYNC_BASE_ROOT . '/config/database.php';
require_once SYNC_BASE_ROOT . '/objetos/usuarios.php';

function sync_respond(int $statusCode, array $payload): void {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sync_read_json(): array {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $cached = [];
        return $cached;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        sync_respond(400, ['ok' => false, 'error' => 'Corpo JSON inválido.']);
    }
    $cached = $decoded;
    return $cached;
}

function sync_require_auth(bool $requireAdmin = false): array {
    $body = sync_read_json();

    $apiKey = $_SERVER['HTTP_X_API_KEY']
        ?? $_GET['apiKey']
        ?? ($body['apiKey'] ?? '');
    $apiKey = trim((string)$apiKey);

    if ($apiKey === '') {
        sync_respond(401, ['ok' => false, 'error' => 'Header X-API-Key ausente.']);
    }

    $database = new Database();
    $db = $database->getConnection();
    if (!$db) {
        sync_respond(500, ['ok' => false, 'error' => 'Falha ao conectar ao banco de dados.']);
    }

    $usuario = new Usuario($db);
    $userId = $usuario->checkApiKey($apiKey);
    if ($userId === false || (int)$userId <= 0) {
        sync_respond(401, ['ok' => false, 'error' => 'API key inválida.']);
    }

    $userIdInt = (int)$userId;
    $isAdmin = $usuario->isAdmin($userIdInt);

    if ($requireAdmin && !$isAdmin) {
        sync_respond(403, ['ok' => false, 'error' => 'Permissão de administrador necessária para sincronização de escrita.']);
    }

    return [
        'db'       => $db,
        'user_id'  => $userIdInt,
        'is_admin' => $isAdmin,
        'body'     => $body,
    ];
}
