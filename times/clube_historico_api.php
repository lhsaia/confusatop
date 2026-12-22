<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
header('Content-Type: application/json; charset=UTF-8');

include_once $_SERVER['DOCUMENT_ROOT'] . '/config/database.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/lib/image_helper.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/time.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/clube_historico.php';
include_once $_SERVER['DOCUMENT_ROOT'] . '/objetos/usuarios.php';

$database = new Database();
$db = $database->getConnection();

if (!$db) {
    echo json_encode(['success' => false, 'error' => 'Falha ao conectar com o banco de dados.']);
    exit;
}

$time = new Time($db);
$clubeHistorico = new ClubeHistorico($db);
$usuario = new Usuario($db);

$action = trim((string)($_REQUEST['action'] ?? 'list'));
$clubeId = (int)($_REQUEST['clube_id'] ?? 0);

if ($clubeId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Clube inválido.']);
    exit;
}

$stmtClube = $db->prepare("
    SELECT c.ID, c.Nome, c.TresLetras, c.Escudo, c.Uniforme1, c.Uniforme2,
           c.Uni1Cor1, c.Uni1Cor2, c.Uni1Cor3, c.Uni2Cor1, c.Uni2Cor2, c.Uni2Cor3,
           c.mascote, c.Estadio, c.status, c.Pais, p.dono AS dono_pais
    FROM clube c
    LEFT JOIN paises p ON c.Pais = p.id
    WHERE c.ID = ?
    LIMIT 1
");
$stmtClube->execute([$clubeId]);
$clubeRow = $stmtClube->fetch(PDO::FETCH_ASSOC);

if (!$clubeRow) {
    echo json_encode(['success' => false, 'error' => 'Clube ou seleção não encontrado.']);
    exit;
}

$isLogged = (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true);
$userId = (int)($_SESSION['user_id'] ?? 0);
$isAdmin = (isset($_SESSION['admin_status']) && (string)$_SESSION['admin_status'] === '1');
$isOwner = ($isLogged && $userId > 0 && (int)($clubeRow['dono_pais'] ?? 0) === $userId);
$podeEditar = ($isLogged && ($isOwner || $isAdmin));

function formatarClubePayload(array $row) {
    return [
        'id' => (int)$row['ID'],
        'nome' => ClubeHistorico::decodeText($row['Nome'] ?? ''),
        'sigla' => ClubeHistorico::decodeText($row['TresLetras'] ?? ''),
        'escudo' => (string)($row['Escudo'] ?? '0.png'),
        'uniforme1' => (string)($row['Uniforme1'] ?? ''),
        'uniforme2' => (string)($row['Uniforme2'] ?? ''),
        'uni1_cor1' => (string)($row['Uni1Cor1'] ?? ''),
        'uni1_cor2' => (string)($row['Uni1Cor2'] ?? ''),
        'uni1_cor3' => (string)($row['Uni1Cor3'] ?? ''),
        'uni2_cor1' => (string)($row['Uni2Cor1'] ?? ''),
        'uni2_cor2' => (string)($row['Uni2Cor2'] ?? ''),
        'uni2_cor3' => (string)($row['Uni2Cor3'] ?? ''),
        'mascote' => (string)($row['mascote'] ?? ''),
        'estadio_id' => !empty($row['Estadio']) ? (int)$row['Estadio'] : null,
        'status' => (int)($row['status'] ?? 0)
    ];
}

function processarUploadHistorico($fieldName, $subdir, $maxDim, $userId, &$errorMsg) {
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $errCode = (int)($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errorMsg .= "Falha no envio da imagem ({$fieldName}). ";
        return false;
    }

    $origName = (string)($_FILES[$fieldName]['name'] ?? '');
    $fileSize = (int)($_FILES[$fieldName]['size'] ?? 0);
    $filePath = (string)($_FILES[$fieldName]['tmp_name'] ?? '');
    $fileExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $fileBase = pathinfo($origName, PATHINFO_FILENAME);
    $cleanBase = preg_replace('/[^A-Za-z0-9_-]/', '', $fileBase) ?: $fieldName;

    $allowedExts = ['png', 'jpg', 'jpeg', 'webp'];
    $allowedMimes = ['image/png', 'image/jpg', 'image/jpeg', 'image/pjpeg', 'image/x-png', 'image/webp'];

    $mime = '';
    if (function_exists('mime_content_type') && $filePath !== '' && file_exists($filePath)) {
        $mime = (string)mime_content_type($filePath);
    } elseif (!empty($_FILES[$fieldName]['type'])) {
        $mime = (string)$_FILES[$fieldName]['type'];
    }

    if ($filePath === '' || !in_array($fileExt, $allowedExts, true) || (!empty($mime) && !in_array($mime, $allowedMimes, true))) {
        $errorMsg .= "Formato inválido para {$fieldName} (use PNG, JPG ou WebP). ";
        return false;
    }
    if ($fileSize > 5000000) {
        $errorMsg .= "Imagem {$fieldName} excede o limite de 5MB. ";
        return false;
    }

    $fileName = $userId . '-hist-' . $cleanBase . '-' . time() . '-' . mt_rand(100, 9999) . '.webp';
    $destPath = $_SERVER['DOCUMENT_ROOT'] . $subdir . $fileName;
    if (!processAndSaveWebPImage($filePath, $destPath, $maxDim, 90)) {
        $errorMsg .= "Não foi possível processar a imagem ({$fieldName}) em WebP. ";
        return false;
    }
    return $fileName;
}

if ($action === 'list') {
    echo json_encode([
        'success' => true,
        'clube' => formatarClubePayload($clubeRow),
        'eras' => $clubeHistorico->listarPorClube($clubeId),
        'pode_editar' => $podeEditar
    ]);
    exit;
}

if (!$podeEditar) {
    echo json_encode(['success' => false, 'error' => 'Você não tem permissão para alterar o histórico deste clube.']);
    exit;
}

if ($action === 'rebrand') {
    $uploadErr = '';
    $escudo = processarUploadHistorico('escudo', '/images/escudos/', 512, $userId, $uploadErr);
    $uni1 = processarUploadHistorico('uni1', '/images/uniformes/', 600, $userId, $uploadErr);
    $uni2 = processarUploadHistorico('uni2', '/images/uniformes/', 600, $userId, $uploadErr);
    $mascote = processarUploadHistorico('mascote', '/images/mascotes/', 400, $userId, $uploadErr);

    if ($escudo === false || $uni1 === false || $uni2 === false || $mascote === false) {
        echo json_encode(['success' => false, 'error' => trim($uploadErr)]);
        exit;
    }

    $novosDados = [
        'novo_nome' => $_POST['novo_nome'] ?? '',
        'nova_sigla' => $_POST['nova_sigla'] ?? ''
    ];
    if ($escudo !== null) $novosDados['escudo'] = $escudo;
    if ($uni1 !== null) $novosDados['uniforme1'] = $uni1;
    if ($uni2 !== null) $novosDados['uniforme2'] = $uni2;
    if ($mascote !== null) $novosDados['mascote'] = $mascote;

    foreach (['uni1_cor1', 'uni1_cor2', 'uni1_cor3', 'uni2_cor1', 'uni2_cor2', 'uni2_cor3'] as $corKey) {
        if (isset($_POST[$corKey]) && trim((string)$_POST[$corKey]) !== '') {
            $novosDados[$corKey] = $_POST[$corKey];
        }
    }

    $ok = $clubeHistorico->registrarRebrand(
        $clubeId,
        $novosDados,
        $_POST['data_fim_anterior'] ?? '',
        $_POST['observacao'] ?? ''
    );

    if (!$ok) {
        echo json_encode(['success' => false, 'error' => $clubeHistorico->ultimo_erro ?: 'Erro ao registrar rebrand.']);
        exit;
    }

    $usuario->atualizarAlteracao($userId);

    $stmtClube->execute([$clubeId]);
    $clubeAtualizado = $stmtClube->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'message' => 'Rebrand registrado! A identidade anterior foi preservada no histórico.',
        'clube' => formatarClubePayload($clubeAtualizado ?: $clubeRow),
        'eras' => $clubeHistorico->listarPorClube($clubeId)
    ]);
    exit;
}

if ($action === 'add_era' || $action === 'update_era') {
    $uploadErr = '';
    $escudo = processarUploadHistorico('escudo', '/images/escudos/', 512, $userId, $uploadErr);
    $uni1 = processarUploadHistorico('uni1', '/images/uniformes/', 600, $userId, $uploadErr);
    $uni2 = processarUploadHistorico('uni2', '/images/uniformes/', 600, $userId, $uploadErr);
    $mascote = processarUploadHistorico('mascote', '/images/mascotes/', 400, $userId, $uploadErr);

    if ($escudo === false || $uni1 === false || $uni2 === false || $mascote === false) {
        echo json_encode(['success' => false, 'error' => trim($uploadErr)]);
        exit;
    }

    $dados = [
        'nome' => $_POST['nome'] ?? '',
        'sigla' => $_POST['sigla'] ?? '',
        'data_inicio' => $_POST['data_inicio'] ?? '',
        'data_fim' => $_POST['data_fim'] ?? '',
        'observacao' => $_POST['observacao'] ?? ''
    ];

    if ($escudo !== null) {
        $dados['escudo'] = $escudo;
    } elseif (!empty($_POST['usar_escudo_atual'])) {
        $dados['escudo'] = $clubeRow['Escudo'] ?? null;
    }

    if ($uni1 !== null) {
        $dados['uniforme1'] = $uni1;
    } elseif (!empty($_POST['usar_uniformes_atuais'])) {
        $dados['uniforme1'] = $clubeRow['Uniforme1'] ?? null;
    }

    if ($uni2 !== null) {
        $dados['uniforme2'] = $uni2;
    } elseif (!empty($_POST['usar_uniformes_atuais'])) {
        $dados['uniforme2'] = $clubeRow['Uniforme2'] ?? null;
    }

    if ($mascote !== null) {
        $dados['mascote'] = $mascote;
    }

    foreach (['uni1_cor1', 'uni1_cor2', 'uni1_cor3', 'uni2_cor1', 'uni2_cor2', 'uni2_cor3'] as $corKey) {
        if (isset($_POST[$corKey]) && trim((string)$_POST[$corKey]) !== '') {
            $dados[$corKey] = $_POST[$corKey];
        }
    }

    if (!empty($_POST['remover_escudo'])) $dados['remover_escudo'] = 1;
    if (!empty($_POST['remover_uniforme1'])) $dados['remover_uniforme1'] = 1;
    if (!empty($_POST['remover_uniforme2'])) $dados['remover_uniforme2'] = 1;
    if (!empty($_POST['remover_mascote'])) $dados['remover_mascote'] = 1;

    if ($action === 'add_era') {
        $newId = $clubeHistorico->adicionarEra($clubeId, $dados);
        if (!$newId) {
            echo json_encode(['success' => false, 'error' => $clubeHistorico->ultimo_erro ?: 'Erro ao adicionar era.']);
            exit;
        }
        $msg = 'Era histórica adicionada com sucesso!';
    } else {
        $eraId = (int)($_POST['era_id'] ?? 0);
        if (!$clubeHistorico->atualizarEra($eraId, $clubeId, $dados)) {
            echo json_encode(['success' => false, 'error' => $clubeHistorico->ultimo_erro ?: 'Erro ao atualizar era.']);
            exit;
        }
        $msg = 'Era histórica atualizada com sucesso!';
    }

    $usuario->atualizarAlteracao($userId);

    echo json_encode([
        'success' => true,
        'message' => $msg,
        'clube' => formatarClubePayload($clubeRow),
        'eras' => $clubeHistorico->listarPorClube($clubeId)
    ]);
    exit;
}

if ($action === 'delete_era') {
    $eraId = (int)($_POST['era_id'] ?? 0);
    if (!$clubeHistorico->excluirEra($eraId, $clubeId)) {
        echo json_encode(['success' => false, 'error' => $clubeHistorico->ultimo_erro ?: 'Erro ao excluir era.']);
        exit;
    }
    $usuario->atualizarAlteracao($userId);

    echo json_encode([
        'success' => true,
        'message' => 'Era removida do histórico.',
        'clube' => formatarClubePayload($clubeRow),
        'eras' => $clubeHistorico->listarPorClube($clubeId)
    ]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Ação desconhecida.']);
