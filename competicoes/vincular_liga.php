<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Usuário não autenticado.']);
    exit;
}

include_once($_SERVER['DOCUMENT_ROOT'] . "/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT'] . "/objetos/competicao_clube.php");
include_once($_SERVER['DOCUMENT_ROOT'] . "/objetos/liga.php");

$database = new Database();
$db = $database->getConnection();

$competicao = new Competicao_clube($db);
$ligaObj = new Liga($db);

$userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
$isAdmin = (isset($_SESSION['admin_status']) && intval($_SESSION['admin_status']) === 1) || !empty($_SESSION['impersonated']);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';

    if ($action === 'candidatas') {
        $idLiga = isset($_GET['id_liga']) ? intval($_GET['id_liga']) : 0;
        if ($idLiga <= 0) {
            echo json_encode(['success' => false, 'error' => 'Liga inválida.']);
            exit;
        }
        $ligaInfo = $ligaObj->readInfo($idLiga);
        if (empty($ligaInfo) || empty($ligaInfo['nome'])) {
            echo json_encode(['success' => false, 'error' => 'Liga não encontrada.']);
            exit;
        }
        $donoLiga = intval($ligaInfo['idDonoPais'] ?? 0);
        if (!$isAdmin && ($userId <= 0 || $donoLiga !== $userId)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Sem permissão para gerenciar temporadas desta liga.']);
            exit;
        }

        $candidatas = $competicao->listarCompeticoesCandidatasParaLiga(
            $idLiga,
            intval($ligaInfo['idPais'] ?? 0),
            (string)$ligaInfo['nome'],
            $userId,
            $isAdmin
        );

        echo json_encode([
            'success' => true,
            'candidatas' => $candidatas
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'ligas_pais') {
        $allUser = isset($_GET['all_user']) && intval($_GET['all_user']) === 1;
        $idPais = isset($_GET['id_pais']) ? intval($_GET['id_pais']) : 0;
        $preferPais = isset($_GET['prefer_pais']) ? intval($_GET['prefer_pais']) : $idPais;

        if ($allUser) {
            if ($isAdmin) {
                $sql = "
                    SELECT l.id, l.nome, l.tier, l.Sexo as sexo, l.logo, l.Pais as idPais, COALESCE(p.nome, '') as paisNome
                    FROM liga l
                    LEFT JOIN paises p ON p.id = l.Pais
                    ORDER BY (CASE WHEN l.Pais = :preferPais THEN 0 ELSE 1 END) ASC, p.nome ASC, l.tier ASC, l.nome ASC
                ";
                $st = $db->prepare($sql);
                $st->bindValue(':preferPais', $preferPais, PDO::PARAM_INT);
            } else {
                $sql = "
                    SELECT l.id, l.nome, l.tier, l.Sexo as sexo, l.logo, l.Pais as idPais, COALESCE(p.nome, '') as paisNome
                    FROM liga l
                    INNER JOIN paises p ON p.id = l.Pais
                    WHERE p.dono = :userId
                    ORDER BY (CASE WHEN l.Pais = :preferPais THEN 0 ELSE 1 END) ASC, p.nome ASC, l.tier ASC, l.nome ASC
                ";
                $st = $db->prepare($sql);
                $st->bindValue(':userId', $userId, PDO::PARAM_INT);
                $st->bindValue(':preferPais', $preferPais, PDO::PARAM_INT);
            }
            $st->execute();
            $ligas = $st->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'ligas' => $ligas], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($idPais <= 0) {
            echo json_encode(['success' => true, 'ligas' => []]);
            exit;
        }

        if ($isAdmin) {
            $sql = "
                SELECT l.id, l.nome, l.tier, l.Sexo as sexo, l.logo, l.Pais as idPais, COALESCE(p.nome, '') as paisNome
                FROM liga l
                LEFT JOIN paises p ON p.id = l.Pais
                WHERE l.Pais = :idPais
                ORDER BY l.tier ASC, l.nome ASC
            ";
            $st = $db->prepare($sql);
            $st->bindValue(':idPais', $idPais, PDO::PARAM_INT);
        } else {
            $sql = "
                SELECT l.id, l.nome, l.tier, l.Sexo as sexo, l.logo, l.Pais as idPais, COALESCE(p.nome, '') as paisNome
                FROM liga l
                INNER JOIN paises p ON p.id = l.Pais
                WHERE l.Pais = :idPais AND p.dono = :userId
                ORDER BY l.tier ASC, l.nome ASC
            ";
            $st = $db->prepare($sql);
            $st->bindValue(':idPais', $idPais, PDO::PARAM_INT);
            $st->bindValue(':userId', $userId, PDO::PARAM_INT);
        }
        $st->execute();
        $ligas = $st->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'ligas' => $ligas], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Ação inválida.']);
    exit;
}

if ($method === 'POST') {
    if (!empty($_SESSION['emTestes'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem vincular ou desvincular temporadas.']);
        exit;
    }

    $idLiga = isset($_POST['id_liga']) ? intval($_POST['id_liga']) : 0;
    $compIds = [];

    if (isset($_POST['id_competicoes'])) {
        $rawComps = $_POST['id_competicoes'];
        if (is_array($rawComps)) {
            $compIds = array_map('intval', $rawComps);
        } elseif (is_string($rawComps) && trim($rawComps) !== '') {
            $compIds = array_map('intval', explode(',', $rawComps));
        }
    } elseif (isset($_POST['id_competicao'])) {
        $compIds[] = intval($_POST['id_competicao']);
    }

    $compIds = array_values(array_unique(array_filter($compIds, function($v) {
        return $v > 0;
    })));

    if (empty($compIds)) {
        echo json_encode(['success' => false, 'error' => 'Nenhuma competição selecionada.']);
        exit;
    }

    $updated = 0;
    $errors = [];
    $lastRes = ['id_liga' => null, 'liga_nome' => null];

    foreach ($compIds as $cid) {
        $res = $competicao->vincularLiga($cid, $idLiga, $userId, $isAdmin);
        if (!empty($res['success'])) {
            $updated++;
            $lastRes = $res;
        } else {
            $errors[] = $res['error'] ?? ('Erro ao atualizar competição #' . $cid);
        }
    }

    if ($updated > 0 && empty($errors)) {
        echo json_encode([
            'success' => true,
            'updated' => $updated,
            'id_liga' => $lastRes['id_liga'] ?? null,
            'liga_nome' => $lastRes['liga_nome'] ?? null
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($updated > 0) {
        echo json_encode([
            'success' => true,
            'updated' => $updated,
            'partial_errors' => $errors,
            'id_liga' => $lastRes['id_liga'] ?? null,
            'liga_nome' => $lastRes['liga_nome'] ?? null
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'updated' => 0,
            'error' => implode(' ', array_unique($errors))
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Método não permitido.']);
