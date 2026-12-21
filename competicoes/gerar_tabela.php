<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
if(!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true){
    die(json_encode(['success' => false, 'error' => 'Login required']));
}

if($_SESSION['emTestes'] ?? false){
    die(json_encode(['success' => false, 'error' => 'Usuários em período de testes não podem gerar tabelas de competições.']));
}

$idCompeticao = intval($_POST['id']);
$tipo = isset($_POST['tipo']) ? intval($_POST['tipo']) : 0; // 0: Misto, 1: Mata-mata, 2: Round-robin

include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
include_once($_SERVER['DOCUMENT_ROOT']."/config/sqliteDatabase.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/arbitros.php");
include_once($_SERVER['DOCUMENT_ROOT']."/objetos/estadio.php");
require_once($_SERVER['DOCUMENT_ROOT']."/competicoes/calendario_helper.php");
require_once($_SERVER['DOCUMENT_ROOT']."/competicoes/formato_helper.php");

$database = new Database();
$db = $database->getConnection();
$competicao = new Competicao_clube($db);

$compInfo = $competicao->readInfo($idCompeticao);
$dono = isset($compInfo['dono']) ? (int)$compInfo['dono'] : 0;
$isAdmin = (isset($_SESSION['admin_status']) && $_SESSION['admin_status'] == 1);

if (!$isAdmin && $_SESSION['user_id'] != $dono) {
    die(json_encode(array("success" => false, "error" => "Você não tem permissão para gerar a tabela desta competição.")));
}

$options = $competicao->getOptions($idCompeticao);
$isSlots = (isset($options['sorteio']) && intval($options['sorteio']) == 2);
$estadios_times = isset($options['estadios_times']) ? intval($options['estadios_times']) : 1;
$espelharCompeticaoId = isset($_POST['espelhar_id']) ? intval($_POST['espelhar_id']) : 0;

// Clean existing games
$competicao->limparJogos($idCompeticao);

// Get SQLite connection for referees and stadiums
$liteDatabase = new SQLiteDatabase();
$liteDatabase->fileName = $_SERVER['DOCUMENT_ROOT']."/competicoes/databases/".$idCompeticao."-database.db3";
$ldb = $liteDatabase->getConnection();

$arbitros = [];
try {
    if($ldb){
        $arbitro_obj = new TrioArbitragem($ldb);
        $stmtArbitros = $arbitro_obj->carregarListaArbitrosSqlite();
        if($stmtArbitros){
            $arbitros = $stmtArbitros->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch(Exception $e) {
    $arbitros = [];
}

$estadios = [];
try {
    if($ldb){
        $stmtEstadios = $ldb->query("SELECT ID, Nome, Capacidade FROM estadio");
        if($stmtEstadios){
            $estadios = $stmtEstadios->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch(Exception $e) {
    $estadios = [];
}

// -------------------------------------------------------------
// MODO APERTURA / CLAUSURA: ESPELHAMENTO COM INVERSÃO DE MANDOS
// -------------------------------------------------------------
if ($espelharCompeticaoId > 0) {
    $stmtOrigem = $db->prepare("SELECT id, timeA_id, timeA_nome, timeB_id, timeB_nome, fase, grupo, neutro, data, status, timeA_gols, timeB_gols, rodada_chave 
                                FROM jogos_clube 
                                WHERE competicao_id = :idOrigem AND simulador_interno = 1 
                                ORDER BY data ASC, id ASC");
    $stmtOrigem->bindParam(':idOrigem', $espelharCompeticaoId, PDO::PARAM_INT);
    $stmtOrigem->execute();
    $jogosOrigem = $stmtOrigem->fetchAll(PDO::FETCH_ASSOC);

    if (empty($jogosOrigem)) {
        die(json_encode(['success' => false, 'error' => 'A competição de origem selecionada não possui jogos agendados para espelhamento.']));
    }

    require_once $_SERVER['DOCUMENT_ROOT'] . "/config/sqliteDatabase.php";
    $scheduler = new CompetitionMatchScheduler($options);
    $gruposEspelho = agruparJogosPorRodadaChave($jogosOrigem, $tipo);

    $totalJogosEspelhados = 0;

    foreach ($gruposEspelho as $grp) {
        $scheduler->startRound($grp['type'], $grp['key']);
        foreach ($grp['jogos'] as $jOrigem) {
            $faseOrigem = intval($jOrigem['fase']);
            $grupoOrigem = trim($jOrigem['grupo'] ?? '');

            // Inversão de Mandos: Quem era visitante vira mandante, quem era mandante vira visitante
            $novoHomeId = intval($jOrigem['timeB_id'] ?? 0);
            $novoHomeNome = $jOrigem['timeB_nome'] ?? null;
            $novoAwayId = intval($jOrigem['timeA_id'] ?? 0);
            $novoAwayNome = $jOrigem['timeA_nome'] ?? null;

            $novoEstId = getStadiumForMatch($ldb, $novoHomeId, $estadios_times, $estadios);
            $novoArbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
            $dataMatch = $scheduler->getNextMatchDateTime();
            $isNeutro = (isset($jOrigem['neutro']) && intval($jOrigem['neutro']) == 1) ? "true" : "false";

            // Inserir novo confronto espelhado
            $competicao->inserirJogo(
                $idCompeticao,
                ($novoHomeId > 0 ? $novoHomeId : $novoHomeNome),
                ($novoAwayId > 0 ? $novoAwayId : $novoAwayNome),
                $faseOrigem,
                $novoArbId,
                $novoEstId,
                $dataMatch,
                $isNeutro,
                $grupoOrigem,
                null,
                null,
                null,
                null,
                $grp['rodada_chave']
            );
            $totalJogosEspelhados++;
        }
    }

    echo json_encode([
        'success' => true,
        'total_jogos' => $totalJogosEspelhados,
        'modo' => 'espelhado_invertido',
        'origem_id' => $espelharCompeticaoId
    ]);
    exit;
}

// Load teams from MariaDB
$stmt = $competicao->carregarListaTimes($idCompeticao);
$teams = [];
if($stmt){
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
        if(isset($row['has_team']) && ($row['has_team'] == '1' || $row['has_team'] === 1)){
            $teamId = (isset($row['id_time_portal']) && intval($row['id_time_portal']) > 0) ? intval($row['id_time_portal']) : -1 * abs(intval($row['codigo_time']));
            if($teamId != 0 && !in_array($teamId, $teams)){
                $teams[] = $teamId;
            }
        }
    }
}

// Fallback: Se tiver menos de 2 times marcados no MariaDB, buscar no SQLite da competição diretamente
if(count($teams) < 2){
    $teams = [];
    $db3File = $_SERVER['DOCUMENT_ROOT']."/competicoes/databases/".$idCompeticao."-database.db3";
    if(file_exists($db3File)){
        $liteDb = new SQLiteDatabase();
        $liteDb->fileName = $db3File;
        $sdbTmp = $liteDb->getConnection();
        if($sdbTmp){
            $stmtClube = $sdbTmp->query("SELECT ID FROM clube");
            if($stmtClube){
                while($rC = $stmtClube->fetch(PDO::FETCH_ASSOC)){
                    $cId = intval($rC['ID']);
                    if($cId != 0 && !in_array($cId, $teams)){
                        $teams[] = $cId;
                    }
                }
            }
        }
    }
}

if(!$isSlots && count($teams) < 2){
    die(json_encode(['success' => false, 'error' => 'É necessário confirmar pelo menos 2 times na competição (na tela Lista de Times) para gerar a tabela automaticamente. Times confirmados encontrados: ' . count($teams)]));
}

// Get SQLite connection for referees and stadiums
$liteDatabase = new SQLiteDatabase();
$liteDatabase->fileName = $_SERVER['DOCUMENT_ROOT']."/competicoes/databases/".$idCompeticao."-database.db3";
$ldb = $liteDatabase->getConnection();

$arbitros = [];
try {
    if($ldb){
        $arbitro_obj = new TrioArbitragem($ldb);
        $stmtArbitros = $arbitro_obj->carregarListaArbitrosSqlite();
        if($stmtArbitros){
            $arbitros = $stmtArbitros->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch(Exception $e) {
    $arbitros = [];
}

$estadios = [];
try {
    if($ldb){
        $stmtEstadios = $ldb->query("SELECT ID, Nome, Capacidade FROM estadio");
        if($stmtEstadios){
            $estadios = $stmtEstadios->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch(Exception $e) {
    $estadios = [];
}

function getStadiumForTeam($ldb, $teamId) {
    if(!$ldb || !is_numeric($teamId) || intval($teamId) == 0) return 0;
    try {
        $query = "SELECT Estadio FROM clube WHERE ID = :id";
        $stmt = $ldb->prepare($query);
        $stmt->bindParam(":id", $teamId);
        $stmt->execute();
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return ($res && isset($res['Estadio'])) ? intval($res['Estadio']) : 0;
    } catch(Exception $e) {
        return 0;
    }
}

function getStadiumForMatch($ldb, $teamId, $estadios_times, $estadios, $minCapacidade = 0) {
    if ($estadios_times == 1 && is_numeric($teamId) && intval($teamId) != 0) {
        return getStadiumForTeam($ldb, $teamId);
    } else {
        $candidatos = $estadios;
        if ($minCapacidade > 0) {
            $filtrados = array_filter($estadios, function($e) use ($minCapacidade) {
                return intval($e['Capacidade'] ?? 0) >= $minCapacidade;
            });
            if (!empty($filtrados)) {
                $candidatos = array_values($filtrados);
            }
        }
        return count($candidatos) > 0 ? $candidatos[array_rand($candidatos)]['ID'] : 0;
    }
}

function getNeutralStadiumForMatch($ldb, $teamA_id, $teamB_id, $estadios, &$usedStadiumsInPhase, $minCapacidade = 0) {
    if (empty($estadios)) return 0;

    $estadioA = getStadiumForTeam($ldb, $teamA_id);
    $estadioB = getStadiumForTeam($ldb, $teamB_id);

    // 1. Filtrar estádios que não pertencem nem ao time A nem ao time B
    $disponiveis = [];
    foreach ($estadios as $est) {
        $eId = intval($est['ID']);
        if ($eId > 0 && $eId != $estadioA && $eId != $estadioB) {
            $disponiveis[] = $eId;
        }
    }

    // Se não sobrar nenhum estádio exclusivo, usa todos exceto os dos times
    if (empty($disponiveis)) {
        foreach ($estadios as $est) {
            $disponiveis[] = intval($est['ID']);
        }
    }

    $capMap = [];
    foreach ($estadios as $est) {
        $capMap[intval($est['ID'])] = intval($est['Capacidade'] ?? 0);
    }
    if ($minCapacidade > 0) {
        $comCap = array_filter($disponiveis, function($id) use ($capMap, $minCapacidade) {
            return ($capMap[$id] ?? 0) >= $minCapacidade;
        });
        if (!empty($comCap)) {
            $disponiveis = array_values($comCap);
        }
    }

    // 2. Tentar selecionar um estádio que ainda não foi usado nesta fase
    $naoUsados = array_values(array_diff($disponiveis, $usedStadiumsInPhase));
    if (!empty($naoUsados)) {
        $escolhido = $naoUsados[array_rand($naoUsados)];
    } else {
        // Se todos os disponíveis já foram usados pelo menos uma vez na fase, reseta ou pega dos disponíveis
        $escolhido = $disponiveis[array_rand($disponiveis)];
    }

    $usedStadiumsInPhase[] = $escolhido;
    return $escolhido;
}

$scheduler = new CompetitionMatchScheduler($options);

$assignedSlotTeams = [];
if ($isSlots) {
    $stSlots = $db->prepare("SELECT slot, id_time_portal, codigo_time, has_team FROM competicao_times WHERE id_competicao = :id AND slot IS NOT NULL AND slot != ''");
    $stSlots->bindParam(':id', $idCompeticao);
    $stSlots->execute();
    while($rSlot = $stSlots->fetch(PDO::FETCH_ASSOC)){
        $sName = trim($rSlot['slot']);
        if($sName !== ''){
            if(!empty($rSlot['id_time_portal']) && intval($rSlot['id_time_portal']) > 0){
                $assignedSlotTeams[$sName] = intval($rSlot['id_time_portal']);
            } else if($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1'){
                $assignedSlotTeams[$sName] = -1 * abs(intval($rSlot['codigo_time']));
            }
        }
    }
}

if($tipo == 2) { // Round-robin (Pontos Corridos)
    $roundsLimit = (isset($options['turnos_pontos_corridos']) && intval($options['turnos_pontos_corridos']) >= 1 && intval($options['turnos_pontos_corridos']) <= 4) 
                   ? intval($options['turnos_pontos_corridos']) 
                   : 2;

    if ($isSlots) {
        $numTeams = (isset($options['numero_times']) && intval($options['numero_times']) >= 2) ? intval($options['numero_times']) : (count($teams) >= 2 ? count($teams) : 8);
        $drawTeams = [];
        for ($s = 1; $s <= $numTeams; $s++) {
            $drawTeams[] = "Slot " . $s;
        }
    } else {
        $numTeams = count($teams);
        shuffle($teams);
        $drawTeams = $teams;
    }
    
    $pivot = null;
    $teamsToDraw = $drawTeams;
    if ($numTeams % 2 == 0) {
        $pivot = array_shift($teamsToDraw);
    }
    
    $matchdays = ($numTeams % 2 == 0) ? $numTeams - 1 : $numTeams;
    $baseSchedule = [];
    
    for ($i = 0; $i < $matchdays; $i++) {
        $matchday = [];
        $size = count($teamsToDraw);
        $half = (int)($size / 2);
        
        for ($j = 0; $j <= $half; $j++) {
            if ($numTeams % 2 == 1 && $j == $half) {
                continue; // Bye
            }
            $team1 = $teamsToDraw[$j];
            if ($numTeams % 2 == 0 && $j == $half) {
                if ($i % 2 == 1) {
                    $team2 = $pivot;
                } else {
                    $team2 = $team1;
                    $team1 = $pivot;
                }
            } else {
                $team2 = $teamsToDraw[$size - 1 - $j];
            }
            $matchday[] = ['home' => $team1, 'away' => $team2];
        }
        $baseSchedule[] = $matchday;
        
        // Rotate
        $rotationFactor = (int)($numTeams / 2);
        if ($numTeams % 2 == 1) {
            $rotationFactor++;
        }
        for ($r = 0; $r < $rotationFactor; $r++) {
            $temp = array_shift($teamsToDraw);
            array_push($teamsToDraw, $temp);
        }
    }
    
    // Inserir jogos no banco conforme o número de turnos escolhido
    $roundNumber = 0;
    for ($r = 1; $r <= $roundsLimit; $r++) {
        $shouldInvert = ($r % 2 == 0);
        foreach ($baseSchedule as $mdayIndex => $matchdayMatches) {
            $roundNumber++;
            $scheduler->startRound('rodada', (string)$roundNumber);
            $rodadaChave = 'rodada_' . $roundNumber;
            foreach ($matchdayMatches as $match) {
                $home = $shouldInvert ? $match['away'] : $match['home'];
                $away = $shouldInvert ? $match['home'] : $match['away'];
                
                $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                $dateMatch = $scheduler->getNextMatchDateTime();
                
                if ($isSlots) {
                    $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
                    $tA_nome = ($tA_id == 0) ? $home : null;
                    $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
                    $tB_nome = ($tB_id == 0) ? $away : null;
                    $estId = ($tA_id != 0) ? getStadiumForMatch($ldb, $tA_id, $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                    $competicao->inserirJogo($idCompeticao, $tA_id, $tB_id, 2, $arbId, $estId, $dateMatch, "false", null, null, $tA_nome, $tB_nome, null, $rodadaChave);
                } else {
                    $estId = getStadiumForMatch($ldb, $home, $estadios_times, $estadios);
                    $competicao->inserirJogo($idCompeticao, $home, $away, 2, $arbId, $estId, $dateMatch, "false", null, null, null, null, null, $rodadaChave);
                }
            }
        }
    }
} else if ($tipo == 1) { // Mata-mata
    if ($isSlots) {
        $numTeams = (isset($options['numero_times']) && intval($options['numero_times']) >= 2) ? intval($options['numero_times']) : (count($teams) >= 2 ? count($teams) : 8);
        $drawTeams = [];
        for ($s = 1; $s <= $numTeams; $s++) {
            $drawTeams[] = "Slot " . $s;
        }
    } else {
        shuffle($teams);
        $numTeams = count($teams);
        $drawTeams = $teams;
    }
    
    // 1. Determinar tamanho padrão da chave (potência de 2 mais próxima acima)
    $bracketSize = 2;
    if ($numTeams > 64) {
        $bracketSize = 128;
    } else if ($numTeams > 32) {
        $bracketSize = 64;
    } else if ($numTeams > 16) {
        $bracketSize = 32;
    } else if ($numTeams > 8) {
        $bracketSize = 16;
    } else if ($numTeams > 4) {
        $bracketSize = 8;
    } else if ($numTeams > 2) {
        $bracketSize = 4;
    } else {
        $bracketSize = 2;
    }

    // Determinar fase inicial baseada no tamanho da chave
    $faseMapSize = [
        128 => 11, // 64-avos-de-final
        64  => 10, // 32-avos-de-final
        32  => 9,  // 16-avos-de-final
        16  => 3,  // Oitavas
        8   => 4,  // Quartas
        4   => 5,  // Semifinal
        2   => 8   // Final
    ];
    $fase = $faseMapSize[$bracketSize] ?? 3;

    // Calcular quantidade de BYEs (times que avançam direto para a fase seguinte)
    $numByes = $bracketSize - $numTeams;
    $usedStadiumsInPhase = [];

    $tipoKnockout = isset($options['tipo_preliminar']) ? intval($options['tipo_preliminar']) : 0;
    $finalUnica = isset($options['finalunica']) ? intval($options['finalunica']) : 0;
    $temVolta = ($tipoKnockout == 1);
    if ($fase == 8 && $finalUnica == 1) {
        $temVolta = false;
    }

    $capGeral = isset($options['capacidade_minima_estadio']) ? intval($options['capacidade_minima_estadio']) : 0;
    $capFinal = isset($options['capacidade_minima_final']) ? intval($options['capacidade_minima_final']) : 0;
    $minCapFase = ($fase == 8 && $capFinal > 0) ? $capFinal : $capGeral;

    $matchPairs = [];
    if ($numByes > 0 && $bracketSize > 2) {
        // Sorteio dos times que ganham BYE: embaralha a lista antes de separar
        shuffle($drawTeams);
        $teamsWithBye = array_slice($drawTeams, 0, $numByes);
        $teamsPlayingFirstRound = array_slice($drawTeams, $numByes);
        for ($i = 0; $i < count($teamsPlayingFirstRound); $i += 2) {
            if (isset($teamsPlayingFirstRound[$i+1])) {
                $matchPairs[] = [
                    'home' => $teamsPlayingFirstRound[$i],
                    'away' => $teamsPlayingFirstRound[$i+1]
                ];
            }
        }
    } else {
        // Chave perfeita sem BYEs (ex: 64, 32, 16, 8, 4, 2)
        shuffle($drawTeams);
        for ($i = 0; $i < $numTeams; $i += 2) {
            if (isset($drawTeams[$i+1])) {
                $matchPairs[] = [
                    'home' => $drawTeams[$i],
                    'away' => $drawTeams[$i+1]
                ];
            }
        }
    }

    // Inserir os jogos de IDA
    $scheduler->startRound('fase', $fase . '_ida');
    $rodadaChaveIda = 'fase_' . $fase . '_ida';
    foreach ($matchPairs as $idx => $pair) {
        $matchIndex = $idx + 1;
        $home = $pair['home'];
        $away = $pair['away'];
        $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
        $dateMatch = $scheduler->getNextMatchDateTime();

        if ($isSlots) {
            $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
            $tA_nome = ($tA_id == 0) ? $home : null;
            $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
            $tB_nome = ($tB_id == 0) ? $away : null;
        } else {
            $tA_id = $home;
            $tA_nome = null;
            $tB_id = $away;
            $tB_nome = null;
        }

        if ($temVolta && $estadios_times == 1) {
            $estId = ($tA_id != 0) ? getStadiumForMatch($ldb, $tA_id, $estadios_times, $estadios, $minCapFase) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
            $neutro = "false";
        } else {
            $estId = getNeutralStadiumForMatch($ldb, $tA_id, $tB_id, $estadios, $usedStadiumsInPhase, $minCapFase);
            $neutro = "true";
        }

        $competicao->inserirJogo($idCompeticao, $tA_id, $tB_id, $fase, $arbId, $estId, $dateMatch, $neutro, (string)$matchIndex, null, $tA_nome, $tB_nome, null, $rodadaChaveIda);
    }

    // Se for ida e volta, avançar rodada e inserir jogos de VOLTA
    if ($temVolta) {
        $scheduler->startRound('fase', $fase . '_volta');
        $rodadaChaveVolta = 'fase_' . $fase . '_volta';
        $usedStadiumsInVolta = [];
        foreach ($matchPairs as $idx => $pair) {
            $matchIndex = $idx + 1;
            $home = $pair['home'];
            $away = $pair['away'];
            $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
            $dateMatchVolta = $scheduler->getNextMatchDateTime();

            if ($isSlots) {
                $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
                $tA_nome = ($tA_id == 0) ? $home : null;
                $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
                $tB_nome = ($tB_id == 0) ? $away : null;
            } else {
                $tA_id = $home;
                $tA_nome = null;
                $tB_id = $away;
                $tB_nome = null;
            }

            if ($estadios_times == 1) {
                $estIdVolta = ($tB_id != 0) ? getStadiumForMatch($ldb, $tB_id, $estadios_times, $estadios, $minCapFase) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                $neutroVolta = "false";
            } else {
                $estIdVolta = getNeutralStadiumForMatch($ldb, $tB_id, $tA_id, $estadios, $usedStadiumsInVolta, $minCapFase);
                $neutroVolta = "true";
            }

            // Inverte mando: time B joga em casa contra time A
            $competicao->inserirJogo($idCompeticao, $tB_id, $tA_id, $fase, $arbId, $estIdVolta, $dateMatchVolta, $neutroVolta, (string)$matchIndex, null, $tB_nome, $tA_nome, null, $rodadaChaveVolta);
        }
    }
} else if ($tipo == 0) { // Misto (Grupos + Mata-Mata)
    $numGroups = (isset($options['num_grupos']) && intval($options['num_grupos']) > 0) ? intval($options['num_grupos']) : 4;
    $teamsPerGroup = (isset($options['times_por_grupo']) && intval($options['times_por_grupo']) > 0) ? intval($options['times_por_grupo']) : 4;
    $tipoPreliminar = isset($options['tipo_preliminar']) ? intval($options['tipo_preliminar']) : 1; // 0=ida, 1=ida e volta
    $roundsLimit = (isset($options['turnos_pontos_corridos']) && intval($options['turnos_pontos_corridos']) >= 1 && intval($options['turnos_pontos_corridos']) <= 4) 
                   ? intval($options['turnos_pontos_corridos']) 
                   : 2;
    $capacidadeGrupos = $numGroups * $teamsPerGroup;

    if ($isSlots) {
        $totalTeams = (isset($options['numero_times']) && intval($options['numero_times']) >= $capacidadeGrupos) ? intval($options['numero_times']) : $capacidadeGrupos;
        
        if ($totalTeams > $capacidadeGrupos) {
            $excedente = $totalTeams - $capacidadeGrupos;
            $numTimesPreliminar = $excedente * 2;
            $prelimPairs = [];
            
            for ($p = 0; $p < $numTimesPreliminar; $p += 2) {
                $pHome = "P" . ($p + 1);
                $pAway = "P" . ($p + 2);
                $tA_id = isset($assignedSlotTeams[$pHome]) ? $assignedSlotTeams[$pHome] : 0;
                $tA_nome = ($tA_id == 0) ? $pHome : null;
                $tB_id = isset($assignedSlotTeams[$pAway]) ? $assignedSlotTeams[$pAway] : 0;
                $tB_nome = ($tB_id == 0) ? $pAway : null;
                $prelimPairs[] = [
                    'tA_id' => $tA_id,
                    'tA_nome' => $tA_nome,
                    'tB_id' => $tB_id,
                    'tB_nome' => $tB_nome
                ];
            }

            if (!empty($prelimPairs)) {
                $scheduler->startRound('fase', 'preliminar_ida');
                foreach ($prelimPairs as $pp) {
                    $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                    $dateMatch1 = $scheduler->getNextMatchDateTime();
                    $estId1 = ($pp['tA_id'] != 0) ? getStadiumForMatch($ldb, $pp['tA_id'], $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                    $competicao->inserirJogo($idCompeticao, $pp['tA_id'], $pp['tB_id'], 1, $arbId, $estId1, $dateMatch1, "false", "P", null, $pp['tA_nome'], $pp['tB_nome'], null, 'fase_preliminar_ida');
                }

                if ($tipoPreliminar == 1) {
                    $scheduler->startRound('fase', 'preliminar_volta');
                    foreach ($prelimPairs as $pp) {
                        $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                        $dateMatch2 = $scheduler->getNextMatchDateTime();
                        $estIdVolta = ($pp['tB_id'] != 0) ? getStadiumForMatch($ldb, $pp['tB_id'], $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                        $competicao->inserirJogo($idCompeticao, $pp['tB_id'], $pp['tA_id'], 1, $arbId, $estIdVolta, $dateMatch2, "false", "P", null, $pp['tB_nome'], $pp['tA_nome'], null, 'fase_preliminar_volta');
                    }
                }
            }
        }
        
        // Montar grade de todas as rodadas de todos os grupos juntas
        $allGroupSchedules = [];
        $maxMatchdaysInGroups = 0;

        for($g = 0; $g < $numGroups; $g++){
            $groupName = chr(65 + $g); // A, B, C...
            $groupSlots = [];
            for ($k = 1; $k <= $teamsPerGroup; $k++) {
                $groupSlots[] = $groupName . $k;
            }
            $n = count($groupSlots);
            if ($n < 2) continue;
            
            $pivot = null;
            $teamsToDraw = $groupSlots;
            if ($n % 2 == 0) {
                $pivot = array_shift($teamsToDraw);
            }
            
            $matchdays = ($n % 2 == 0) ? $n - 1 : $n;
            if ($matchdays > $maxMatchdaysInGroups) {
                $maxMatchdaysInGroups = $matchdays;
            }
            $groupSchedule = [];
            
            for ($i = 0; $i < $matchdays; $i++) {
                $matchday = [];
                $size = count($teamsToDraw);
                $half = (int)($size / 2);
                
                for ($j = 0; $j <= $half; $j++) {
                    if ($n % 2 == 1 && $j == $half) {
                        continue;
                    }
                    $team1 = $teamsToDraw[$j];
                    if ($n % 2 == 0 && $j == $half) {
                        if ($i % 2 == 1) {
                            $team2 = $pivot;
                        } else {
                            $team2 = $team1;
                            $team1 = $pivot;
                        }
                    } else {
                        $team2 = $teamsToDraw[$size - 1 - $j];
                    }
                    $matchday[] = ['home' => $team1, 'away' => $team2, 'group' => $groupName];
                }
                $groupSchedule[] = $matchday;
                
                $rotationFactor = (int)($n / 2);
                if ($n % 2 == 1) {
                    $rotationFactor++;
                }
                for ($r = 0; $r < $rotationFactor; $r++) {
                    $temp = array_shift($teamsToDraw);
                    array_push($teamsToDraw, $temp);
                }
            }
            $allGroupSchedules[$g] = $groupSchedule;
        }

        // Iterar rodada a rodada através de todos os grupos simultaneamente conforme o número de turnos configurado
        $roundNumber = 0;
        for ($roundTurn = 1; $roundTurn <= $roundsLimit; $roundTurn++) {
            $shouldInvert = ($roundTurn % 2 == 0);
            for ($mdayIndex = 0; $mdayIndex < $maxMatchdaysInGroups; $mdayIndex++) {
                $roundNumber++;
                $scheduler->startRound('rodada', (string)$roundNumber);
                $rodadaChave = 'rodada_' . $roundNumber;
                for ($g = 0; $g < $numGroups; $g++) {
                    if (isset($allGroupSchedules[$g][$mdayIndex])) {
                        foreach ($allGroupSchedules[$g][$mdayIndex] as $match) {
                            $home = $shouldInvert ? $match['away'] : $match['home'];
                            $away = $shouldInvert ? $match['home'] : $match['away'];
                            $groupName = $match['group'];
                            $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                            $dateMatch = $scheduler->getNextMatchDateTime();
                            
                            $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
                            $tA_nome = ($tA_id == 0) ? $home : null;
                            $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
                            $tB_nome = ($tB_id == 0) ? $away : null;
                            $estId = ($tA_id != 0) ? getStadiumForMatch($ldb, $tA_id, $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                            
                            $competicao->inserirJogo($idCompeticao, $tA_id, $tB_id, 2, $arbId, $estId, $dateMatch, "false", $groupName, null, $tA_nome, $tB_nome, null, $rodadaChave);
                        }
                    }
                }
            }
        }
    } else {
        shuffle($teams);
        $totalTeams = count($teams);
        $teamsForGroups = $teams;
        
        if ($totalTeams > $capacidadeGrupos) {
            $excedente = $totalTeams - $capacidadeGrupos;
            $numTimesPreliminar = $excedente * 2;
            
            $timesPreliminar = array_slice($teams, 0, $numTimesPreliminar);
            $timesGarantidos = array_slice($teams, $numTimesPreliminar);
            $prelimPairs = [];
            
            for ($p = 0; $p < $numTimesPreliminar; $p += 2) {
                if (isset($timesPreliminar[$p+1])) {
                    $prelimPairs[] = [
                        'home' => $timesPreliminar[$p],
                        'away' => $timesPreliminar[$p+1]
                    ];
                }
            }

            if (!empty($prelimPairs)) {
                $scheduler->startRound('fase', 'preliminar_ida');
                foreach ($prelimPairs as $pp) {
                    $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                    $estId = getStadiumForMatch($ldb, $pp['home'], $estadios_times, $estadios);
                    $dateMatch1 = $scheduler->getNextMatchDateTime();
                    $competicao->inserirJogo($idCompeticao, $pp['home'], $pp['away'], 1, $arbId, $estId, $dateMatch1, "false", "P", null, null, null, null, 'fase_preliminar_ida');
                }

                if ($tipoPreliminar == 1) {
                    $scheduler->startRound('fase', 'preliminar_volta');
                    foreach ($prelimPairs as $pp) {
                        $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                        $estIdVolta = getStadiumForMatch($ldb, $pp['away'], $estadios_times, $estadios);
                        $dateMatch2 = $scheduler->getNextMatchDateTime();
                        $competicao->inserirJogo($idCompeticao, $pp['away'], $pp['home'], 1, $arbId, $estIdVolta, $dateMatch2, "false", "P", null, null, null, null, 'fase_preliminar_volta');
                    }
                }
            }
            
            $vencedoresPreliminarSlots = [];
            for ($v = 1; $v <= $excedente; $v++) {
                $idxP = ($v - 1) * 2;
                $vencedoresPreliminarSlots[] = $timesPreliminar[$idxP];
            }
            $teamsForGroups = array_merge($timesGarantidos, $vencedoresPreliminarSlots);
        }
        
        // Montar grade de todas as rodadas de todos os grupos juntas
        $allGroupSchedules = [];
        $maxMatchdaysInGroups = 0;

        for($g = 0; $g < $numGroups; $g++){
            $groupTeams = array_slice($teamsForGroups, $g * $teamsPerGroup, $teamsPerGroup);
            $groupName = chr(65 + $g); // A, B, C...
            $n = count($groupTeams);
            if($n < 2) continue;
            
            $pivot = null;
            $teamsToDraw = $groupTeams;
            if ($n % 2 == 0) {
                $pivot = array_shift($teamsToDraw);
            }
            
            $matchdays = ($n % 2 == 0) ? $n - 1 : $n;
            if ($matchdays > $maxMatchdaysInGroups) {
                $maxMatchdaysInGroups = $matchdays;
            }
            $groupSchedule = [];
            
            for ($i = 0; $i < $matchdays; $i++) {
                $matchday = [];
                $size = count($teamsToDraw);
                $half = (int)($size / 2);
                
                for ($j = 0; $j <= $half; $j++) {
                    if ($n % 2 == 1 && $j == $half) {
                        continue;
                    }
                    $team1 = $teamsToDraw[$j];
                    if ($n % 2 == 0 && $j == $half) {
                        if ($i % 2 == 1) {
                            $team2 = $pivot;
                        } else {
                            $team2 = $team1;
                            $team1 = $pivot;
                        }
                    } else {
                        $team2 = $teamsToDraw[$size - 1 - $j];
                    }
                    $matchday[] = ['home' => $team1, 'away' => $team2, 'group' => $groupName];
                }
                $groupSchedule[] = $matchday;
                
                $rotationFactor = (int)($n / 2);
                if ($n % 2 == 1) {
                    $rotationFactor++;
                }
                for ($r = 0; $r < $rotationFactor; $r++) {
                    $temp = array_shift($teamsToDraw);
                    array_push($teamsToDraw, $temp);
                }
            }
            $allGroupSchedules[$g] = $groupSchedule;
        }

        // Iterar rodada a rodada através de todos os grupos simultaneamente conforme o número de turnos configurado
        $roundNumber = 0;
        for ($roundTurn = 1; $roundTurn <= $roundsLimit; $roundTurn++) {
            $shouldInvert = ($roundTurn % 2 == 0);
            for ($mdayIndex = 0; $mdayIndex < $maxMatchdaysInGroups; $mdayIndex++) {
                $roundNumber++;
                $scheduler->startRound('rodada', (string)$roundNumber);
                $rodadaChave = 'rodada_' . $roundNumber;
                for ($g = 0; $g < $numGroups; $g++) {
                    if (isset($allGroupSchedules[$g][$mdayIndex])) {
                        foreach ($allGroupSchedules[$g][$mdayIndex] as $match) {
                            $home = $shouldInvert ? $match['away'] : $match['home'];
                            $away = $shouldInvert ? $match['home'] : $match['away'];
                            $groupName = $match['group'];
                            $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
                            $estId = getStadiumForMatch($ldb, $home, $estadios_times, $estadios);
                            $dateMatch = $scheduler->getNextMatchDateTime();
                            
                            $competicao->inserirJogo($idCompeticao, $home, $away, 2, $arbId, $estId, $dateMatch, "false", $groupName, null, null, null, null, $rodadaChave);
                        }
                    }
                }
            }
        }
    }
} else if ($tipo == 3) { // Conferências + Playoffs (Estilo EUA)
    $numTeams = $isSlots
        ? ((isset($options['numero_times']) && intval($options['numero_times']) >= 8) ? intval($options['numero_times']) : max(8, count($teams)))
        : count($teams);

    if ($numTeams < 8 || $numTeams % 4 !== 0) {
        die(json_encode(['success' => false, 'error' => 'O formato Conferências + Playoffs exige número de times múltiplo de 4 e mínimo de 8 (encontrados: ' . $numTeams . ').']));
    }

    $nPorDiv = intdiv($numTeams, 4);
    $divs = ['A', 'B', 'C', 'D'];
    $divisionsMap = ['A' => [], 'B' => [], 'C' => [], 'D' => []];
    $teamDivisionsToSave = [];

    if ($isSlots) {
        foreach ($divs as $d) {
            for ($k = 1; $k <= $nPorDiv; $k++) {
                $slotKey = $d . $k;
                $divisionsMap[$d][] = $slotKey;
                if (isset($assignedSlotTeams[$slotKey]) && intval($assignedSlotTeams[$slotKey]) !== 0) {
                    $teamDivisionsToSave[(string)intval($assignedSlotTeams[$slotKey])] = $d;
                }
            }
        }
    } else {
        // Respeitar divisões já atribuídas via slot em competicao_times; sortear apenas os não atribuídos
        $preAssigned = [];
        try {
            $stDivSlots = $db->prepare("SELECT codigo_time, id_time_portal, has_team, slot FROM competicao_times WHERE id_competicao = :id ORDER BY codigo_time ASC");
            $stDivSlots->execute([':id' => $idCompeticao]);
            while ($rDs = $stDivSlots->fetch(PDO::FETCH_ASSOC)) {
                $tId = (!empty($rDs['id_time_portal']) && intval($rDs['id_time_portal']) > 0)
                    ? intval($rDs['id_time_portal'])
                    : (($rDs['has_team'] == 1 || $rDs['has_team'] == '1') ? (-1 * abs(intval($rDs['codigo_time']))) : 0);
                $sRaw = trim((string)($rDs['slot'] ?? ''));
                if ($tId !== 0 && in_array($tId, $teams, true) && preg_match('/^([ABCD])\s*(\d+)$/i', $sRaw, $mD)) {
                    $dLet = strtoupper($mD[1]);
                    if (count($divisionsMap[$dLet]) < $nPorDiv && !isset($preAssigned[$tId])) {
                        $divisionsMap[$dLet][] = $tId;
                        $preAssigned[$tId] = $dLet;
                        $teamDivisionsToSave[(string)$tId] = $dLet;
                    }
                }
            }
        } catch (\Throwable $e) {}

        $unassigned = [];
        foreach ($teams as $tId) {
            if (!isset($preAssigned[$tId])) {
                $unassigned[] = $tId;
            }
        }
        shuffle($unassigned);

        foreach ($divs as $d) {
            while (count($divisionsMap[$d]) < $nPorDiv && !empty($unassigned)) {
                $tPick = array_shift($unassigned);
                $divisionsMap[$d][] = $tPick;
                $teamDivisionsToSave[(string)$tPick] = $d;
            }
        }
    }

    $cfgFormato = normalizarConfigFormato(isset($options['config_formato']) ? $options['config_formato'] : null, 3, $compInfo['ano'] ?? null);
    $cfgFormato['divisoes_times'] = $teamDivisionsToSave;
    $competicao->salvarConfigFormato($idCompeticao, $cfgFormato);

    $scheduleRounds = gerarGradeConferencias($divisionsMap, $cfgFormato['cruzamento_interconf']);
    if (empty($scheduleRounds)) {
        die(json_encode(['success' => false, 'error' => 'Não foi possível gerar a grade de jogos das Conferências.']));
    }

    foreach ($scheduleRounds as $roundIdx => $dayMatches) {
        $roundNumber = $roundIdx + 1;
        $scheduler->startRound('rodada', (string)$roundNumber);
        $rodadaChave = 'rodada_' . $roundNumber;

        foreach ($dayMatches as $match) {
            $home = $match['home'];
            $away = $match['away'];
            $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
            $dateMatch = $scheduler->getNextMatchDateTime();

            if ($isSlots) {
                $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
                $tA_nome = ($tA_id == 0) ? $home : null;
                $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
                $tB_nome = ($tB_id == 0) ? $away : null;
                $estId = ($tA_id != 0) ? getStadiumForMatch($ldb, $tA_id, $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                $competicao->inserirJogo($idCompeticao, $tA_id, $tB_id, 2, $arbId, $estId, $dateMatch, "false", null, null, $tA_nome, $tB_nome, null, $rodadaChave);
            } else {
                $estId = getStadiumForMatch($ldb, $home, $estadios_times, $estadios);
                $competicao->inserirJogo($idCompeticao, $home, $away, 2, $arbId, $estId, $dateMatch, "false", null, null, null, null, null, $rodadaChave);
            }
        }
    }
} else if ($tipo == 4) { // Pontos Corridos com Split (1ª Fase em Turno Único)
    if ($isSlots) {
        $numTeams = (isset($options['numero_times']) && intval($options['numero_times']) >= 4) ? intval($options['numero_times']) : max(4, count($teams));
        $drawTeams = [];
        for ($s = 1; $s <= $numTeams; $s++) {
            $drawTeams[] = "Slot " . $s;
        }
    } else {
        $numTeams = count($teams);
        shuffle($teams);
        $drawTeams = $teams;
    }

    if ($numTeams < 4 || $numTeams % 2 !== 0) {
        die(json_encode(['success' => false, 'error' => 'O formato Pontos Corridos com Split exige número par de times e mínimo de 4 (encontrados: ' . $numTeams . ').']));
    }

    $cfgFormato = normalizarConfigFormato(isset($options['config_formato']) ? $options['config_formato'] : null, 4, $compInfo['ano'] ?? null);
    $cfgFormato['split_grupos'] = ['T' => [], 'R' => []];
    $competicao->salvarConfigFormato($idCompeticao, $cfgFormato);

    $baseSchedule = gerarGradeRoundRobinBerger($drawTeams);
    foreach ($baseSchedule as $roundIdx => $matchdayMatches) {
        $roundNumber = $roundIdx + 1;
        $scheduler->startRound('rodada', (string)$roundNumber);
        $rodadaChave = 'rodada_' . $roundNumber;

        foreach ($matchdayMatches as $match) {
            $home = $match['home'];
            $away = $match['away'];
            $arbId = count($arbitros) > 0 ? $arbitros[array_rand($arbitros)]['ID'] : 0;
            $dateMatch = $scheduler->getNextMatchDateTime();

            if ($isSlots) {
                $tA_id = isset($assignedSlotTeams[$home]) ? $assignedSlotTeams[$home] : 0;
                $tA_nome = ($tA_id == 0) ? $home : null;
                $tB_id = isset($assignedSlotTeams[$away]) ? $assignedSlotTeams[$away] : 0;
                $tB_nome = ($tB_id == 0) ? $away : null;
                $estId = ($tA_id != 0) ? getStadiumForMatch($ldb, $tA_id, $estadios_times, $estadios) : (count($estadios) > 0 ? $estadios[array_rand($estadios)]['ID'] : 0);
                $competicao->inserirJogo($idCompeticao, $tA_id, $tB_id, 2, $arbId, $estId, $dateMatch, "false", null, null, $tA_nome, $tB_nome, null, $rodadaChave);
            } else {
                $estId = getStadiumForMatch($ldb, $home, $estadios_times, $estadios);
                $competicao->inserirJogo($idCompeticao, $home, $away, 2, $arbId, $estId, $dateMatch, "false", null, null, null, null, null, $rodadaChave);
            }
        }
    }
}

$countQuery = $db->prepare("SELECT COUNT(*) as total FROM jogos_clube WHERE competicao_id = :id AND simulador_interno = 1");
$countQuery->bindParam(':id', $idCompeticao);
$countQuery->execute();
$resCount = $countQuery->fetch(PDO::FETCH_ASSOC);
$totalGerados = $resCount ? intval($resCount['total']) : 0;

echo json_encode(['success' => true, 'total_jogos' => $totalGerados, 'teams_count' => count($teams), 'tipo' => $tipo, 'is_slots' => $isSlots]);
?>
