<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
header('Content-Type: application/json; charset=utf-8');

$is_success = false;
$error_msg = '';
$redirect = '';

if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/exclusao_audit.php';
    if (!validarExclusaoCsrfToken()) {
        http_response_code(403);
        die(json_encode(['success' => false, 'error' => 'Token de segurança (CSRF) inválido ou expirado. Recarregue a página e tente novamente.', 'redirect' => ''], JSON_UNESCAPED_UNICODE));
    }

    $idApagar = isset($_POST['timeId']) ? (int)$_POST['timeId'] : 0;

    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/time.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

    $database = new Database();
    $db = $database->getConnection();
    $time = new Time($db);
    $usuario = new Usuario($db);

    $isAdmin = ((int)($_SESSION['admin_status'] ?? 0) === 1);
    $is_impersonated = !empty($_SESSION['impersonated']);
    $donoClube = (int)$time->verificarDono($idApagar);
    $usuarioLogado = (int)($_SESSION['user_id'] ?? 0);
    $usernameLogado = (string)($_SESSION['username'] ?? '');

    if ($idApagar <= 0) {
        $error_msg = 'ID de clube inválido.';
    } elseif ($isAdmin || $is_impersonated || ($donoClube > 0 && $donoClube === $usuarioLogado)) {
        $check = $time->possivelApagar($idApagar);
        if (!empty($check['pode'])) {
            $infoClube = $time->readInfo($idApagar);
            $idLiga = $infoClube['liga_id'] ?? 0;

            if ($time->apagar($idApagar, $usuarioLogado, $usernameLogado)) {
                $is_success = true;
                $usuario->atualizarAlteracao($usuarioLogado);
                $redirect = ($idLiga > 0) ? '/ligas/leaguestatus.php?league=' . $idLiga : '/usuario/meustimes.php';
            } else {
                $error_msg = 'Falha ao apagar clube do banco de dados' . (!empty($time->ultimo_erro) ? ': ' . $time->ultimo_erro : '.');
            }
        } else {
            $error_msg = !empty($check['motivo']) ? $check['motivo'] : 'O clube possui vínculos e não pode ser apagado.';
        }
    } else {
        $error_msg = 'O clube pertence a outro usuário e não pode ser apagado.';
    }
} else {
    $error_msg = 'Usuário não tem acesso para realizar essa ação.';
}

die(json_encode(['success' => $is_success, 'error' => $error_msg, 'redirect' => $redirect], JSON_UNESCAPED_UNICODE));
