<?php
header('Content-Type: application/json; charset=utf-8');
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    echo json_encode(['success' => false, 'error' => 'Login necessário.']);
    exit;
}

if ($_SESSION['emTestes'] ?? false) {
    echo json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem remarcar jogos de competições.']);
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
    echo json_encode(['success' => false, 'error' => 'Você não tem permissão para remarcar jogos desta competição.']);
    exit;
}

$dataOrigem = isset($_POST['data_origem']) ? trim((string)$_POST['data_origem']) : '';
$novaData = isset($_POST['nova_data']) ? trim((string)$_POST['nova_data']) : '';
$deslocarPosteriores = (isset($_POST['deslocar_posteriores']) && intval($_POST['deslocar_posteriores']) === 1);
$pularBloqueios = (isset($_POST['pular_bloqueios']) && intval($_POST['pular_bloqueios']) === 1);
$novoHorario = isset($_POST['novo_horario']) ? trim((string)$_POST['novo_horario']) : '';

if (!isValidCalendarDateYmd($dataOrigem) || !isValidCalendarDateYmd($novaData)) {
    echo json_encode(['success' => false, 'error' => 'Data original e nova data devem estar no formato YYYY-MM-DD válido.']);
    exit;
}

if ($novoHorario !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $novoHorario)) {
    echo json_encode(['success' => false, 'error' => 'Horário inválido. Use o formato HH:MM.']);
    exit;
}

$utcTz = new DateTimeZone('UTC');
$dtOrig = DateTimeImmutable::createFromFormat('!Y-m-d', $dataOrigem, $utcTz);
$dtNova = DateTimeImmutable::createFromFormat('!Y-m-d', $novaData, $utcTz);
if (!$dtOrig || !$dtNova) {
    echo json_encode(['success' => false, 'error' => 'Não foi possível interpretar as datas informadas.']);
    exit;
}

$deltaDays = intval($dtOrig->diff($dtNova)->format('%r%a'));
if ($deltaDays === 0 && $novoHorario === '') {
    echo json_encode(['success' => false, 'error' => 'Informe uma nova data diferente da data original ou um novo horário.']);
    exit;
}

$options = $competicao->getOptions($idCompeticao);
$datasNorm = normalizarDatasRodadas(isset($options['datas_rodadas']) ? $options['datas_rodadas'] : null);
$bloqueios = isset($datasNorm['bloqueios']) ? $datasNorm['bloqueios'] : [];

$stmtJogos = $db->prepare("
    SELECT id, data, status, timeA_gols, timeB_gols
    FROM jogos_clube
    WHERE competicao_id = :idComp
      AND simulador_interno = 1
      AND data IS NOT NULL
      AND data != ''
    ORDER BY data ASC, id ASC
");
$stmtJogos->bindValue(':idComp', $idCompeticao, PDO::PARAM_INT);
$stmtJogos->execute();
$allRows = $stmtJogos->fetchAll(PDO::FETCH_ASSOC);

$pendingRows = [];
$simuladosPreservados = 0;

foreach ($allRows as $row) {
    $rowDate = substr(trim((string)$row['data']), 0, 10);
    if (!isValidCalendarDateYmd($rowDate)) {
        continue;
    }

    $matchesTarget = $deslocarPosteriores ? ($rowDate >= $dataOrigem) : ($rowDate === $dataOrigem);
    if (!$matchesTarget) {
        continue;
    }

    $isSimulated = (intval($row['status']) === 1 || $row['timeA_gols'] !== null || $row['timeB_gols'] !== null);
    if ($isSimulated) {
        $simuladosPreservados++;
        continue;
    }

    $row['_date_only'] = $rowDate;
    $pendingRows[] = $row;
}

if (empty($pendingRows)) {
    echo json_encode(['success' => false, 'error' => 'Nenhum jogo pendente encontrado na data selecionada.']);
    exit;
}

$dateMap = [];
foreach ($pendingRows as $row) {
    $origD = $row['_date_only'];
    if (isset($dateMap[$origD])) {
        continue;
    }

    if ($origD === $dataOrigem) {
        $dateMap[$origD] = $novaData;
        continue;
    }

    $dtCur = DateTimeImmutable::createFromFormat('!Y-m-d', $origD, $utcTz);
    if (!$dtCur) {
        $dateMap[$origD] = $origD;
        continue;
    }

    $shiftExpr = ($deltaDays >= 0 ? '+' : '') . $deltaDays . ' days';
    $dtTarget = $dtCur->modify($shiftExpr);
    $targetYmd = $dtTarget->format('Y-m-d');

    if ($pularBloqueios && !empty($bloqueios) && $deltaDays !== 0) {
        $stepExpr = ($deltaDays < 0) ? '-1 day' : '+1 day';
        for ($guard = 0; $guard < 366; $guard++) {
            if (!isDateBlockedYmd($targetYmd, $bloqueios)) {
                break;
            }
            $dtTarget = $dtTarget->modify($stepExpr);
            $targetYmd = $dtTarget->format('Y-m-d');
        }
    }

    $dateMap[$origD] = $targetYmd;
}

$atualizados = 0;

try {
    $db->beginTransaction();

    $stmtUpd = $db->prepare("
        UPDATE jogos_clube
        SET data = :data
        WHERE id = :id
          AND status = 0
          AND timeA_gols IS NULL
          AND timeB_gols IS NULL
    ");

    foreach ($pendingRows as $row) {
        $origD = $row['_date_only'];
        $targetD = isset($dateMap[$origD]) ? $dateMap[$origD] : $origD;

        if ($novoHorario !== '') {
            $timePart = $novoHorario . ':00';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}\s+(\d{2}:\d{2}(?::\d{2})?)/', trim((string)$row['data']), $tm)) {
            $timePart = (strlen($tm[1]) === 5) ? ($tm[1] . ':00') : $tm[1];
        } else {
            $timePart = '16:00:00';
        }

        $newDateTime = $targetD . ' ' . $timePart;
        $stmtUpd->bindValue(':data', $newDateTime, PDO::PARAM_STR);
        $stmtUpd->bindValue(':id', intval($row['id']), PDO::PARAM_INT);
        $stmtUpd->execute();
        if ($stmtUpd->rowCount() > 0) {
            $atualizados++;
        }
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'atualizados' => $atualizados,
        'simulados_preservados' => $simuladosPreservados,
        'delta_dias' => $deltaDays,
        'datas_afetadas' => count($dateMap)
    ]);
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode(['success' => false, 'error' => 'Erro ao remarcar jogos: ' . $e->getMessage()]);
}
?>
