<?php
header('Content-Type: application/json; charset=utf-8');
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    echo json_encode(['success' => false, 'error' => 'Login necessário.']);
    exit;
}

if ($_SESSION['emTestes'] ?? false) {
    echo json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem alterar datas de competições.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método não permitido.']);
    exit;
}

$idCompeticao = isset($_POST['id_competicao']) ? intval($_POST['id_competicao']) : 0;
if ($idCompeticao <= 0) {
    echo json_encode(['success' => false, 'error' => 'Competição inválida.']);
    exit;
}

include_once($_SERVER['DOCUMENT_ROOT'] . '/config/database.php');
include_once($_SERVER['DOCUMENT_ROOT'] . '/objetos/competicao_clube.php');
require_once($_SERVER['DOCUMENT_ROOT'] . '/competicoes/calendario_helper.php');

$database = new Database();
$db = $database->getConnection();
$competicao = new Competicao_clube($db);

$compInfo = $competicao->readInfo($idCompeticao);
if (!$compInfo) {
    echo json_encode(['success' => false, 'error' => 'Competição não encontrada.']);
    exit;
}

$dono = isset($compInfo['dono']) ? intval($compInfo['dono']) : 0;
$isAdmin = (isset($_SESSION['admin_status']) && intval($_SESSION['admin_status']) === 1);
if (!$isAdmin && intval($_SESSION['user_id']) !== $dono) {
    echo json_encode(['success' => false, 'error' => 'Você não tem permissão para alterar datas desta competição.']);
    exit;
}

$options = $competicao->getOptions($idCompeticao);
if (!$options) {
    echo json_encode(['success' => false, 'error' => 'Opções da competição não encontradas.']);
    exit;
}

$data_inicial = array_key_exists('data_inicial', $_POST)
    ? (!empty($_POST['data_inicial']) ? htmlspecialchars(strip_tags($_POST['data_inicial'])) : null)
    : (isset($options['data_inicial']) ? $options['data_inicial'] : null);

$max_jogos_dia = array_key_exists('max_jogos_dia', $_POST)
    ? max(0, intval($_POST['max_jogos_dia']))
    : (isset($options['max_jogos_dia']) ? max(0, intval($options['max_jogos_dia'])) : 0);

$dias_semana = array_key_exists('dias_semana', $_POST)
    ? htmlspecialchars(strip_tags((string)$_POST['dias_semana']))
    : (isset($options['dias_semana']) ? (string)$options['dias_semana'] : '');

$rawUnidade = array_key_exists('intervalo_unidade', $_POST)
    ? $_POST['intervalo_unidade']
    : (isset($options['intervalo_unidade']) ? $options['intervalo_unidade'] : 'semanas');
$intervalo_unidade = (strtolower(trim((string)$rawUnidade)) === 'dias') ? 'dias' : 'semanas';
$max_intervalo = ($intervalo_unidade === 'dias') ? 365 : 52;

$rawIntervalo = array_key_exists('intervalo_rodadas', $_POST)
    ? intval($_POST['intervalo_rodadas'])
    : (isset($options['intervalo_rodadas']) ? intval($options['intervalo_rodadas']) : 1);
$intervalo_rodadas = max(1, min($max_intervalo, $rawIntervalo));

$horarios_jogos = array_key_exists('horarios_jogos', $_POST)
    ? (!empty($_POST['horarios_jogos']) ? htmlspecialchars(strip_tags((string)$_POST['horarios_jogos'])) : '16:00')
    : (!empty($options['horarios_jogos']) ? $options['horarios_jogos'] : '16:00');

$rawDatasRodadas = array_key_exists('datas_rodadas', $_POST)
    ? $_POST['datas_rodadas']
    : (isset($options['datas_rodadas']) ? $options['datas_rodadas'] : null);
$datasNorm = normalizarDatasRodadas($rawDatasRodadas);
$datas_rodadas_json = json_encode($datasNorm);

$stmtSaveOpt = $db->prepare("
    UPDATE competicao_opcoes
    SET data_inicial = :data_inicial,
        max_jogos_dia = :max_jogos_dia,
        dias_semana = :dias_semana,
        intervalo_rodadas = :intervalo_rodadas,
        intervalo_unidade = :intervalo_unidade,
        horarios_jogos = :horarios_jogos,
        datas_rodadas = :datas_rodadas
    WHERE id_competicao = :id
");
$stmtSaveOpt->bindValue(':data_inicial', $data_inicial, $data_inicial === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
$stmtSaveOpt->bindValue(':max_jogos_dia', $max_jogos_dia, PDO::PARAM_INT);
$stmtSaveOpt->bindValue(':dias_semana', $dias_semana, PDO::PARAM_STR);
$stmtSaveOpt->bindValue(':intervalo_rodadas', $intervalo_rodadas, PDO::PARAM_INT);
$stmtSaveOpt->bindValue(':intervalo_unidade', $intervalo_unidade, PDO::PARAM_STR);
$stmtSaveOpt->bindValue(':horarios_jogos', $horarios_jogos, PDO::PARAM_STR);
$stmtSaveOpt->bindValue(':datas_rodadas', $datas_rodadas_json, PDO::PARAM_STR);
$stmtSaveOpt->bindValue(':id', $idCompeticao, PDO::PARAM_INT);
$stmtSaveOpt->execute();

$stmtJogos = $db->prepare("
    SELECT id, timeA_id, timeB_id, timeA_nome, timeB_nome, fase, grupo, data, status, timeA_gols, timeB_gols, rodada_chave
    FROM jogos_clube
    WHERE competicao_id = :id AND simulador_interno = 1
    ORDER BY data ASC, id ASC
");
$stmtJogos->bindValue(':id', $idCompeticao, PDO::PARAM_INT);
$stmtJogos->execute();
$jogos = $stmtJogos->fetchAll(PDO::FETCH_ASSOC);

if (empty($jogos)) {
    echo json_encode(['success' => false, 'error' => 'Esta competição ainda não possui jogos gerados.']);
    exit;
}

$tipoCompeticao = isset($options['tipocompeticao']) ? intval($options['tipocompeticao']) : 0;
$gruposRodadas = agruparJogosPorRodadaChave($jogos, $tipoCompeticao);

$effectiveOptions = [
    'data_inicial' => $data_inicial,
    'max_jogos_dia' => $max_jogos_dia,
    'dias_semana' => $dias_semana,
    'intervalo_rodadas' => $intervalo_rodadas,
    'intervalo_unidade' => $intervalo_unidade,
    'horarios_jogos' => $horarios_jogos,
    'datas_rodadas' => $datasNorm
];
$scheduler = new CompetitionMatchScheduler($effectiveOptions);

$atualizados = 0;
$simuladosPreservados = 0;

try {
    $db->beginTransaction();

    $stmtUpd = $db->prepare("
        UPDATE jogos_clube
        SET data = :data,
            rodada_chave = COALESCE(NULLIF(rodada_chave, ''), :rchave)
        WHERE id = :id AND status = 0 AND timeA_gols IS NULL AND timeB_gols IS NULL
    ");

    foreach ($gruposRodadas as $grp) {
        $scheduler->startRound($grp['type'], $grp['key']);
        foreach ($grp['jogos'] as $jogo) {
            $newDateTime = $scheduler->getNextMatchDateTime();
            $isSimulated = (intval($jogo['status']) === 1 || $jogo['timeA_gols'] !== null || $jogo['timeB_gols'] !== null);
            if ($isSimulated) {
                $simuladosPreservados++;
                continue;
            }
            $stmtUpd->bindValue(':data', $newDateTime, PDO::PARAM_STR);
            $stmtUpd->bindValue(':rchave', $grp['rodada_chave'], PDO::PARAM_STR);
            $stmtUpd->bindValue(':id', intval($jogo['id']), PDO::PARAM_INT);
            $stmtUpd->execute();
            if ($stmtUpd->rowCount() > 0) {
                $atualizados++;
            }
        }
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'atualizados' => $atualizados,
        'simulados_preservados' => $simuladosPreservados,
        'total_jogos' => count($jogos),
        'rodadas_processadas' => count($gruposRodadas)
    ]);
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode(['success' => false, 'error' => 'Erro ao atualizar datas dos jogos: ' . $e->getMessage()]);
}
?>
