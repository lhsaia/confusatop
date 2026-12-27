<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/octamotor/config/database.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/media_auditor.php';

// Apenas administradores logados
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || (int)($_SESSION['admin_status'] ?? 0) !== 1) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acesso não autorizado.']);
    exit;
}

if (empty($_SESSION['midia_orfa_csrf'])) {
    $_SESSION['midia_orfa_csrf'] = bin2hex(random_bytes(24));
}

$docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');

// Conexão banco principal
$mainDb = null;
$mainDbError = '';
try {
    $database = new Database();
    $mainDb = $database->getConnection();
} catch (Throwable $e) {
    $mainDb = null;
    $mainDbError = $e->getMessage();
}

// Conexão Octamotor (captura qualquer echo de erro interno)
$octaDb = null;
$octaDbError = '';
try {
    ob_start();
    $octaDatabase = new OctamotorDatabase();
    $octaDb = $octaDatabase->getConnection();
    $octaOutput = trim((string)ob_get_clean());
    if (!$octaDb instanceof PDO) {
        $octaDbError = $octaOutput !== '' ? $octaOutput : 'Conexão com banco Octamotor indisponível.';
    }
} catch (Throwable $e) {
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    $octaDb = null;
    $octaDbError = $e->getMessage();
}

$auditor = new MediaAuditor($mainDb, $octaDb, $docRoot, $mainDbError, $octaDbError);

// Parse payload (suporta POST form-data ou JSON)
$rawInput = '';
$jsonBody = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string)$_SERVER['CONTENT_TYPE']) : '';
    if (strpos($contentType, 'application/json') !== false) {
        $rawInput = (string)file_get_contents('php://input');
        $decoded = json_decode($rawInput, true);
        if (is_array($decoded)) {
            $jsonBody = $decoded;
        }
    }
}

$action = isset($_GET['action'])
    ? (string)$_GET['action']
    : (isset($_POST['action']) ? (string)$_POST['action'] : (isset($jsonBody['action']) ? (string)$jsonBody['action'] : 'summary'));

// Stream seguro de miniatura dentro de _quarentena_midia/
if ($action === 'preview_quarantine') {
    $rel = isset($_GET['rel']) ? (string)$_GET['rel'] : '';
    $fileInfo = $auditor->getQuarantinePreviewFile($rel);
    if ($fileInfo === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Arquivo não encontrado na quarentena.';
        exit;
    }

    header('Content-Type: ' . $fileInfo['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    header('Content-Length: ' . filesize($fileInfo['path']));
    readfile($fileInfo['path']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

function jsonResponse($payload, $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function verifyCsrf($jsonBody)
{
    $token = '';
    if (!empty($_POST['csrf_token'])) {
        $token = (string)$_POST['csrf_token'];
    } elseif (!empty($jsonBody['csrf_token'])) {
        $token = (string)$jsonBody['csrf_token'];
    } elseif (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
    }

    $expected = isset($_SESSION['midia_orfa_csrf']) ? (string)$_SESSION['midia_orfa_csrf'] : '';
    if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
        jsonResponse(['success' => false, 'error' => 'Token CSRF inválido ou expirado. Recarregue a página.'], 403);
    }
}

$actorName = isset($_SESSION['username']) ? (string)$_SESSION['username'] : 'admin';
$actorId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

if ($action === 'summary') {
    $minAgeMonths = isset($_GET['min_age_months']) ? max(0, (int)$_GET['min_age_months']) : 6;
    $graceDays = isset($_GET['grace_days']) ? max(7, (int)$_GET['grace_days']) : 7;

    $data = $auditor->auditAll([
        'min_age_months' => $minAgeMonths,
        'grace_days' => $graceDays,
        'summary_only' => true,
    ]);

    jsonResponse([
        'success' => true,
        'csrf_token' => $_SESSION['midia_orfa_csrf'],
        'filters' => [
            'min_age_months' => $minAgeMonths,
            'grace_days' => $graceDays,
        ],
        'data' => $data,
    ]);
}

if ($action === 'list_orphans') {
    $category = isset($_GET['category']) ? trim((string)$_GET['category']) : 'escudos';
    if (!$auditor->getCategory($category)) {
        jsonResponse(['success' => false, 'error' => 'Categoria inválida.'], 400);
    }

    $minAgeMonths = isset($_GET['min_age_months']) ? max(0, (int)$_GET['min_age_months']) : 6;
    $graceDays = isset($_GET['grace_days']) ? max(7, (int)$_GET['grace_days']) : 7;
    $minSizeKb = isset($_GET['min_size_kb']) ? max(0, (int)$_GET['min_size_kb']) : 0;
    $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
    $sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'oldest';
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(200, (int)$_GET['per_page'])) : 50;

    $audit = $auditor->auditCategory($category, [
        'min_age_months' => $minAgeMonths,
        'grace_days' => $graceDays,
        'min_size_kb' => $minSizeKb,
        'search' => $search,
        'sort' => $sort,
    ]);

    $allItems = $audit['eligible_orphans'];
    $totalItems = count($allItems);
    $totalPages = max(1, (int)ceil($totalItems / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;
    $pageItems = array_slice($allItems, $offset, $perPage);

    unset($audit['eligible_orphans'], $audit['raw_orphans_map']);

    jsonResponse([
        'success' => true,
        'category' => $audit,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total_items' => $totalItems,
            'total_pages' => $totalPages,
        ],
        'items' => $pageItems,
    ]);
}

if ($action === 'list_quarantine') {
    $category = isset($_GET['category']) ? trim((string)$_GET['category']) : 'all';
    $minQDays = isset($_GET['min_quarantine_days']) ? max(0, (int)$_GET['min_quarantine_days']) : 0;
    $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
    $sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'q_newest';
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = isset($_GET['per_page']) ? max(1, min(200, (int)$_GET['per_page'])) : 50;

    $qData = $auditor->listQuarantined([
        'category' => $category,
        'min_quarantine_days' => $minQDays,
        'search' => $search,
        'sort' => $sort,
        'page' => $page,
        'per_page' => $perPage,
    ]);

    jsonResponse([
        'success' => true,
        'summary' => $auditor->getQuarantineSummary(),
        'data' => $qData,
    ]);
}

if ($action === 'quarantine') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Método não permitido.'], 405);
    }
    verifyCsrf($jsonBody);

    $paths = isset($_POST['paths']) ? $_POST['paths'] : (isset($jsonBody['paths']) ? $jsonBody['paths'] : []);
    if (!is_array($paths)) {
        jsonResponse(['success' => false, 'error' => 'Lista de caminhos inválida.'], 400);
    }
    $graceDays = isset($_POST['grace_days'])
        ? max(7, (int)$_POST['grace_days'])
        : (isset($jsonBody['grace_days']) ? max(7, (int)$jsonBody['grace_days']) : 7);

    $res = $auditor->quarantineFiles($paths, $actorName, $actorId, 200, $graceDays);
    $ok = count($res['moved']) > 0 || empty($res['errors']);
    jsonResponse([
        'success' => $ok,
        'result' => $res,
        'quarantine' => $auditor->getQuarantineSummary(),
    ]);
}

if ($action === 'restore') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Método não permitido.'], 405);
    }
    verifyCsrf($jsonBody);

    $paths = isset($_POST['paths']) ? $_POST['paths'] : (isset($jsonBody['paths']) ? $jsonBody['paths'] : []);
    if (!is_array($paths)) {
        jsonResponse(['success' => false, 'error' => 'Lista de caminhos inválida.'], 400);
    }

    $res = $auditor->restoreFiles($paths, $actorName, $actorId);
    $ok = count($res['restored']) > 0 || empty($res['errors']);
    jsonResponse([
        'success' => $ok,
        'result' => $res,
        'quarantine' => $auditor->getQuarantineSummary(),
    ]);
}

if ($action === 'purge') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Método não permitido.'], 405);
    }
    verifyCsrf($jsonBody);

    $confirmText = isset($_POST['confirm_text'])
        ? trim((string)$_POST['confirm_text'])
        : (isset($jsonBody['confirm_text']) ? trim((string)$jsonBody['confirm_text']) : '');
    if ($confirmText !== 'EXCLUIR') {
        jsonResponse(['success' => false, 'error' => 'Confirmação inválida. Digite EXCLUIR para apagar definitivamente.'], 400);
    }

    $paths = isset($_POST['paths']) ? $_POST['paths'] : (isset($jsonBody['paths']) ? $jsonBody['paths'] : []);
    if (!is_array($paths)) {
        jsonResponse(['success' => false, 'error' => 'Lista de caminhos inválida.'], 400);
    }
    $minQDays = isset($_POST['min_quarantine_days'])
        ? max(0, (int)$_POST['min_quarantine_days'])
        : (isset($jsonBody['min_quarantine_days']) ? max(0, (int)$jsonBody['min_quarantine_days']) : 0);

    $res = $auditor->purgeQuarantined($paths, $actorName, $actorId, $minQDays);
    $ok = count($res['deleted']) > 0 || empty($res['errors']);
    jsonResponse([
        'success' => $ok,
        'result' => $res,
        'quarantine' => $auditor->getQuarantineSummary(),
    ]);
}

jsonResponse(['success' => false, 'error' => 'Ação desconhecida.'], 400);
