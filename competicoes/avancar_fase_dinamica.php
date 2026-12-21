<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    die(json_encode(['success' => false, 'error' => 'Login necessário.']));
}

if ($_SESSION['emTestes'] ?? false) {
    die(json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem avançar fases de competições.']));
}

$idCompeticao = isset($_POST['id']) ? intval($_POST['id']) : 0;
if ($idCompeticao <= 0) {
    die(json_encode(['success' => false, 'error' => 'Competição inválida.']));
}

include_once($_SERVER['DOCUMENT_ROOT'] . "/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT'] . "/objetos/competicao_clube.php");

$database = new Database();
$db = $database->getConnection();
$competicao = new Competicao_clube($db);

$compInfo = $competicao->readInfo($idCompeticao);
if (!$compInfo) {
    die(json_encode(['success' => false, 'error' => 'Competição não encontrada.']));
}

$dono = isset($compInfo['dono']) ? (int)$compInfo['dono'] : 0;
$isAdmin = (isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1);
if (!$isAdmin && (int)($_SESSION['user_id'] ?? 0) !== $dono) {
    die(json_encode(['success' => false, 'error' => 'Você não tem permissão para avançar esta competição.']));
}

$options = $competicao->getOptions($idCompeticao);
$tipo = isset($options['tipocompeticao']) ? intval($options['tipocompeticao']) : 0;

if ($tipo === 3) {
    $res = $competicao->verificarEAvancarConferencias($idCompeticao, true);
    if (!empty($res['advanced'])) {
        $faseNome = 'Playoffs';
        if ((int)$res['fase_gerada'] === 4) $faseNome = 'Semifinais de Conferência';
        elseif ((int)$res['fase_gerada'] === 5) $faseNome = 'Finais de Conferência';
        elseif ((int)$res['fase_gerada'] === 8) $faseNome = 'Grande Final';
        echo json_encode([
            'success' => true,
            'message' => $faseNome . ' gerada(s) com sucesso! (' . intval($res['jogos_criados']) . ' jogo(s) criado(s)).',
            'jogos_criados' => intval($res['jogos_criados'])
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => !empty($res['error']) ? $res['error'] : 'Não foi possível gerar os Playoffs neste momento.'
        ]);
    }
    exit;
} elseif ($tipo === 4) {
    $res = $competicao->verificarEAvancarSplit($idCompeticao, true);
    if (!empty($res['advanced'])) {
        echo json_encode([
            'success' => true,
            'message' => '2ª Fase (Split Título / Rebaixamento) gerada com sucesso! (' . intval($res['jogos_criados']) . ' jogo(s) criado(s)).',
            'jogos_criados' => intval($res['jogos_criados'])
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => !empty($res['error']) ? $res['error'] : 'Não foi possível gerar a 2ª Fase (Split) neste momento.'
        ]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Este formato não utiliza avanço dinâmico manual por aqui.']);
?>
