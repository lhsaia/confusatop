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

    $idApagar = isset($_POST['tecnicoId']) ? (int)$_POST['tecnicoId'] : 0;

    require_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/tecnico.php';
    require_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

    $database = new Database();
    $db = $database->getConnection();
    $tecnico = new Tecnico($db);
    $usuario = new Usuario($db);

    $isAdmin = ((int)($_SESSION['admin_status'] ?? 0) === 1);
    $is_impersonated = !empty($_SESSION['impersonated']);
    $donoTecnico = (int)$tecnico->verificarDono($idApagar);
    $usuarioLogado = (int)($_SESSION['user_id'] ?? 0);
    $usernameLogado = (string)($_SESSION['username'] ?? '');

    if ($idApagar <= 0) {
        $error_msg = 'ID de técnico inválido.';
    } elseif ($isAdmin || $is_impersonated || ($donoTecnico > 0 && $donoTecnico === $usuarioLogado)) {
        $check = $tecnico->possivelApagarDetalhado($idApagar);
        if (!empty($check['pode'])) {
            if ($tecnico->apagar($idApagar, $usuarioLogado, $usernameLogado)) {
                $is_success = true;
                $usuario->atualizarAlteracao($usuarioLogado);
            } else {
                $error_msg = 'Falha ao apagar técnico do banco de dados' . (!empty($tecnico->ultimo_erro) ? ': ' . $tecnico->ultimo_erro : '.');
            }
        } else {
            $error_msg = !empty($check['motivo'])
                ? $check['motivo']
                : 'Técnico não pode ser excluído por possuir contratos, negociações ou vínculos ativos.';
        }
    } else {
        $error_msg = 'Técnico é de outro usuário e não pode ser apagado.';
    }
} else {
    $error_msg = 'Usuário não tem acesso para realizar essa ação.';
}

die(json_encode(['success' => $is_success, 'error' => $error_msg], JSON_UNESCAPED_UNICODE));
