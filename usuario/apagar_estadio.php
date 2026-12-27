<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
header('Content-Type: application/json; charset=utf-8');

$is_success = false;
$error_msg = '';

if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/exclusao_audit.php';
    if (!validarExclusaoCsrfToken()) {
        http_response_code(403);
        die(json_encode(['success' => false, 'error' => 'Token de segurança (CSRF) inválido ou expirado. Recarregue a página e tente novamente.'], JSON_UNESCAPED_UNICODE));
    }

    $idApagar = isset($_POST['estadioId']) ? (int)$_POST['estadioId'] : 0;

    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/estadio.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

    $database = new Database();
    $db = $database->getConnection();
    $estadio = new Estadio($db);
    $usuario = new Usuario($db);

    $isAdmin = ((int)($_SESSION['admin_status'] ?? 0) === 1);
    $is_impersonated = !empty($_SESSION['impersonated']);
    $usuarioLogado = (int)($_SESSION['user_id'] ?? 0);
    $usernameLogado = (string)($_SESSION['username'] ?? '');
    $donoEstadio = $estadio->verificarDono($idApagar);

    if ($idApagar <= 0) {
        $error_msg = 'ID de estádio inválido.';
    } elseif ($isAdmin || $is_impersonated || ($donoEstadio > 0 && $donoEstadio === $usuarioLogado)) {
        $check = $estadio->possivelApagar($idApagar);
        if (!empty($check['pode'])) {
            if ($estadio->apagar($idApagar, $usuarioLogado, $usernameLogado)) {
                $is_success = true;
                $usuario->atualizarAlteracao($usuarioLogado);
            } else {
                $error_msg = 'Falha ao apagar estádio do banco de dados' . (!empty($estadio->ultimo_erro) ? ': ' . $estadio->ultimo_erro : '.');
            }
        } else {
            $error_msg = !empty($check['motivo']) ? $check['motivo'] : 'O estádio possui vínculos e não pode ser apagado.';
        }
    } else {
        $error_msg = 'O estádio pertence a outro usuário e não pode ser apagado.';
    }
} else {
    $error_msg = 'Usuário não tem acesso para realizar essa ação.';
}

die(json_encode(['success' => $is_success, 'error' => $error_msg], JSON_UNESCAPED_UNICODE));
