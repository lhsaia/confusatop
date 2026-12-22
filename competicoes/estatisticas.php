<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/session.php';
require_once($_SERVER['DOCUMENT_ROOT']."/elements/login_info.php");

$idCompeticao = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if(isset($_SESSION['loggedin']) && $_SESSION['loggedin'] == true){
    
    include_once($_SERVER['DOCUMENT_ROOT']."/config/database.php");
    include_once($_SERVER['DOCUMENT_ROOT']."/config/sqliteDatabase.php");
    include_once($_SERVER['DOCUMENT_ROOT']."/objetos/competicao_clube.php");

    $database = new Database();
    $db = $database->getConnection();
    
    $competicao = new Competicao_clube($db);
    $info = $competicao->readInfo($idCompeticao);
    
    if (!$info) {
        die("Competição não encontrada.");
    }
    
    $nome_competicao = $info['nome'];
    $ano_competicao = $info['ano'];
    $logo_competicao = $info['logo'];
    $sede_competicao = $info['sede'];
    $federacao_nome = $info['federacao'];
    
    $optionsComp = $competicao->getOptions($idCompeticao);
    $tipoCompeticao = isset($optionsComp['tipocompeticao']) ? (int)$optionsComp['tipocompeticao'] : 0;
    $numTeamsComp = isset($optionsComp['numero_times']) ? (int)$optionsComp['numero_times'] : 0;
    require_once $_SERVER['DOCUMENT_ROOT'] . "/competicoes/formato_helper.php";
    $configFormato = normalizarConfigFormato($optionsComp['config_formato'] ?? null, $tipoCompeticao, $ano_competicao);
    $desempateGrupos = isset($optionsComp['desempate_grupos']) ? $optionsComp['desempate_grupos'] : 'SG,GP,VI,CD';
    $regrasPontuacao = extrairRegrasPontuacao($optionsComp);
    $pontosVitoria = $regrasPontuacao['vitoria'];
    $pontosEmpate = $regrasPontuacao['empate'];

    // Zonas de Cores da Tabela de Classificação
    $zonasTabela = [];
    if (!empty($optionsComp['zonas_tabela'])) {
        $decodedZonas = json_decode($optionsComp['zonas_tabela'], true);
        if (is_array($decodedZonas)) {
            $zonasTabela = $decodedZonas;
        }
    }

    // Helper para obter cor/zona de uma posição na tabela
    $getZonaPosicao = function($pos, $totalTeams) use ($zonasTabela) {
        if (!empty($zonasTabela)) {
            foreach ($zonasTabela as $z) {
                $de = isset($z['de']) ? (int)$z['de'] : 1;
                $ate = isset($z['ate']) ? (int)$z['ate'] : $de;
                if ($pos >= $de && $pos <= $ate) {
                    return [
                        'custom' => true,
                        'cor' => !empty($z['cor']) ? $z['cor'] : '#10b981',
                        'descricao' => !empty($z['descricao']) ? $z['descricao'] : ''
                    ];
                }
            }
            return null;
        }
        return null;
    };

    // Conectar ao SQLite da competição
    $compDatabase = new SQLiteDatabase();
    $compDatabase->fileName = $_SERVER['DOCUMENT_ROOT']."/competicoes/databases/".$idCompeticao."-database.db3";
    $cdb = $compDatabase->getConnection();
    
    if (!$cdb) {
        die("Banco de dados da competição não disponível.");
    }
    
    $competicao->sincronizarSlotsJogos($idCompeticao);
    
    // 1. Carregar Clubes do SQLite
    $stmtClubes = $cdb->query("SELECT ID, Nome, TresLetras, Escudo FROM clube");
    $clubes = [];
    while ($row = $stmtClubes->fetch(PDO::FETCH_ASSOC)) {
        $cId = (int)($row['ID'] ?? 0);
        if (!empty($row['Escudo'])) {
            $row['Escudo'] = basename($row['Escudo']);
        } else {
            $row['Escudo'] = '0.png';
        }
        if (!empty($row['Nome'])) {
            $row['Nome'] = trim(html_entity_decode(html_entity_decode(stripslashes($row['Nome']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $row['TresLetras'] = !empty($row['TresLetras']) ? $row['TresLetras'] : substr($row['Nome'] ?? 'EXT', 0, 3);
        $clubes[$cId] = $row;
    }

    // Carregar clubes cadastrados no portal (MariaDB) para garantir nomes/escudos atualizados
    try {
        $stmtPortalTimes = $db->query("SELECT ID, Nome, TresLetras, Escudo FROM clube");
        if ($stmtPortalTimes) {
            while ($pTime = $stmtPortalTimes->fetch(PDO::FETCH_ASSOC)) {
                $pId = (int)($pTime['ID'] ?? 0);
                if (!empty($pTime['Escudo'])) {
                    $pTime['Escudo'] = basename($pTime['Escudo']);
                }
                if (!empty($pTime['Nome'])) {
                    $pTime['Nome'] = trim(html_entity_decode(html_entity_decode(stripslashes($pTime['Nome']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                if ($pId > 0) {
                    $clubes[$pId] = $pTime;
                }
            }
        }
    } catch (\Throwable $e) {}

    // Carregar vagas / slots atribuídos do MariaDB
    $assignedSlotTeams = [];
    $timesParticipantesIds = [];
    $stmtTimesSlots = $competicao->carregarListaTimes($idCompeticao);
    while ($rSlot = $stmtTimesSlots->fetch(PDO::FETCH_ASSOC)) {
        $sName = !empty($rSlot['slot']) ? $rSlot['slot'] : ("Slot " . $rSlot['codigo_time']);
        if (!empty($rSlot['id_time_portal']) && intval($rSlot['id_time_portal']) > 0) {
            $cId = intval($rSlot['id_time_portal']);
            $assignedSlotTeams[$sName] = $cId;
            $timesParticipantesIds[$cId] = true;
        } else if ($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1') {
            $cId = -1 * abs(intval($rSlot['codigo_time']));
            $assignedSlotTeams[$sName] = $cId;
            $timesParticipantesIds[$cId] = true;
        }
    }
    
    // 2. Carregar Jogos da Competição
    $stmtJogos = $db->prepare("SELECT id, timeA_id, timeA_nome, timeA_gols, timeB_id, timeB_nome, timeB_gols, timeA_penaltis, timeB_penaltis, data, status, fase, grupo, path 
                               FROM jogos_clube 
                               WHERE competicao_id = :idComp 
                                 AND simulador_interno = 1
                               ORDER BY data ASC, id ASC");
    $stmtJogos->bindParam(':idComp', $idCompeticao, PDO::PARAM_INT);
    $stmtJogos->execute();
    $jogos = $stmtJogos->fetchAll(PDO::FETCH_ASSOC);

    foreach ($jogos as $j) {
        if (!empty($j['timeA_id']) && (int)$j['timeA_id'] != 0) $timesParticipantesIds[(int)$j['timeA_id']] = true;
        if (!empty($j['timeB_id']) && (int)$j['timeB_id'] != 0) $timesParticipantesIds[(int)$j['timeB_id']] = true;
    }

    // 3. Mapear Jogador -> Clube e Jogadores que pertencem aos times da competição
    $stmtElenco = $cdb->query("SELECT * FROM elenco");
    $jogadorClubeMap = [];
    $jogadoresCompeticaoIds = [];
    if ($stmtElenco) {
        while ($row = $stmtElenco->fetch(PDO::FETCH_ASSOC)) {
            $clubeId = (int)$row['Clube'];
            if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
                continue;
            }
            for ($i = 1; $i <= 23; $i++) {
                $pId = (int)($row['Jogador' . $i] ?? 0);
                if ($pId != 0) {
                    $jogadorClubeMap[$pId] = $clubeId;
                    $jogadoresCompeticaoIds[$pId] = true;
                }
            }
        }
    }

    // Complementar mapeamento Jogador -> Clube com contratos ativos no MariaDB para os clubes participantes
    if (!empty($timesParticipantesIds)) {
        $validClubIds = [];
        foreach (array_keys($timesParticipantesIds) as $tId) {
            if ($tId > 0) $validClubIds[] = (int)$tId;
        }
        if (!empty($validClubIds)) {
            $inTimes = implode(',', $validClubIds);
            try {
                $stmtContratos = $db->query("SELECT jogador, clube FROM contratos_jogador WHERE clube IN ($inTimes) AND tipoContrato = 0");
                if ($stmtContratos) {
                    while ($cRow = $stmtContratos->fetch(PDO::FETCH_ASSOC)) {
                        $pId = (int)$cRow['jogador'];
                        $cId = (int)$cRow['clube'];
                        if (!isset($jogadorClubeMap[$pId])) {
                            $jogadorClubeMap[$pId] = $cId;
                        }
                        $jogadoresCompeticaoIds[$pId] = true;
                    }
                }
            } catch (\Throwable $e) {}
        }
    }

    // 4. Carregar Jogadores do SQLite (filtrando apenas os que pertencem à competição)
    $stmtJogadores = $cdb->query("SELECT ID, Nome, Nivel FROM jogador");
    $jogadoresMap = [];
    if ($stmtJogadores) {
        while ($row = $stmtJogadores->fetch(PDO::FETCH_ASSOC)) {
            $pId = (int)$row['ID'];
            if (!empty($jogadoresCompeticaoIds) && !isset($jogadoresCompeticaoIds[$pId])) {
                continue;
            }
            if (!empty($row['Nome'])) {
                $row['Nome'] = trim(html_entity_decode(html_entity_decode(stripslashes($row['Nome']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $jogadoresMap[$pId] = $row;
        }
    }

    // Carregar / enriquecer nomes de jogadores cadastrados no MariaDB APENAS para os jogadores da competição
    if (!empty($jogadoresCompeticaoIds)) {
        $jIdsIn = implode(',', array_keys($jogadoresCompeticaoIds));
        try {
            $stmtPortalJogadores = $db->query("SELECT id, Nome, Nivel FROM jogador WHERE id IN ($jIdsIn)");
            if ($stmtPortalJogadores) {
                while ($pJog = $stmtPortalJogadores->fetch(PDO::FETCH_ASSOC)) {
                    $pId = (int)$pJog['id'];
                    $cleanNome = trim(html_entity_decode(html_entity_decode(stripslashes($pJog['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (!empty($cleanNome)) {
                        if (!isset($jogadoresMap[$pId])) {
                            $jogadoresMap[$pId] = [
                                'ID' => $pId,
                                'Nome' => $cleanNome,
                                'Nivel' => $pJog['Nivel'] ?? 0
                            ];
                        } else {
                            $jogadoresMap[$pId]['Nome'] = $cleanNome;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {}
    }
    
    // 4. Carregar todos os jogos da Fase 2 para mapear a estrutura de Grupos e Clubes
    $stmtFase2Jogos = $db->prepare("SELECT timeA_id, timeB_id, grupo 
                                    FROM jogos_clube 
                                    WHERE competicao_id = :idComp 
                                      AND simulador_interno = 1 
                                      AND fase = 2");
    $stmtFase2Jogos->bindParam(':idComp', $idCompeticao, PDO::PARAM_INT);
    $stmtFase2Jogos->execute();
    $allFase2 = $stmtFase2Jogos->fetchAll(PDO::FETCH_ASSOC);

    // Detectar quais grupos existem na Fase 2 (para tipos 0 e 2 padrão; tipos 3 e 4 têm lógica dedicada)
    $gruposDetectados = [];
    $clubeGrupoMap = [];
    if ($tipoCompeticao !== 3 && $tipoCompeticao !== 4) {
        foreach ($allFase2 as $j) {
            $g = trim($j['grupo'] ?? '');
            if ($g !== '') {
                if (!in_array($g, $gruposDetectados)) {
                    $gruposDetectados[] = $g;
                }
                if (!empty($j['timeA_id']) && (int)$j['timeA_id'] != 0 && !isset($clubeGrupoMap[(int)$j['timeA_id']])) $clubeGrupoMap[(int)$j['timeA_id']] = $g;
                if (!empty($j['timeB_id']) && (int)$j['timeB_id'] != 0 && !isset($clubeGrupoMap[(int)$j['timeB_id']])) $clubeGrupoMap[(int)$j['timeB_id']] = $g;
            }
        }

        // Mapear também diretamente pelos slots atribuídos em competicao_times (ex: Slot A3 -> Grupo A)
        $stmtTimesSlots = $competicao->carregarListaTimes($idCompeticao);
        if ($stmtTimesSlots) {
            while ($rSlot = $stmtTimesSlots->fetch(PDO::FETCH_ASSOC)) {
                $cod = intval($rSlot['codigo_time']);
                $sRaw = trim($rSlot['slot'] ?? '');
                $cIdTeam = 0;
                if (!empty($rSlot['id_time_portal']) && intval($rSlot['id_time_portal']) > 0) {
                    $cIdTeam = intval($rSlot['id_time_portal']);
                } else if ($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1') {
                    $cIdTeam = -1 * abs($cod);
                }
                if ($cIdTeam != 0 && preg_match('/^([A-Z])\d+$/i', $sRaw, $mG)) {
                    $gL = strtoupper($mG[1]);
                    $clubeGrupoMap[$cIdTeam] = $gL;
                    if (!in_array($gL, $gruposDetectados)) {
                        $gruposDetectados[] = $gL;
                    }
                }
            }
        }
        sort($gruposDetectados);
    }
    $temGrupos = !empty($gruposDetectados);
    
    // Inicializar tabela por grupo (ou tabela única se não houver grupos)
    $tabelaPorGrupo = [];
    if ($temGrupos) {
        foreach ($gruposDetectados as $g) {
            $tabelaPorGrupo[$g] = [];
        }
        foreach ($clubeGrupoMap as $idC => $g) {
            $idCInt = (int)$idC;
            if ($g !== '' && isset($clubes[$idCInt])) {
                $c = $clubes[$idCInt];
                $tabelaPorGrupo[$g][$idCInt] = [
                    'id' => $idCInt,
                    'nome' => $c['Nome'] ?? ('Time ' . $idCInt),
                    'escudo' => !empty($c['Escudo']) ? $c['Escudo'] : '0.png',
                    'sigla' => $c['TresLetras'] ?? '',
                    'jogos' => 0,
                    'pontos' => 0,
                    'vitorias' => 0,
                    'empates' => 0,
                    'derrotas' => 0,
                    'gp' => 0,
                    'gc' => 0,
                    'sg' => 0
                ];
            }
        }
    } else {
        $tabelaPorGrupo[''] = [];
        
        // Coletar apenas os IDs dos times que efetivamente participam desta competição
        $timesParticipantesIds = [];
        foreach ($assignedSlotTeams as $sName => $cIdPortal) {
            $cIdInt = (int)$cIdPortal;
            if ($cIdInt != 0) {
                $timesParticipantesIds[$cIdInt] = true;
            }
        }

        // Adicionar também times presentes nos jogos da fase 2 (pontos corridos)
        foreach ($allFase2 as $j) {
            if (!empty($j['timeA_id']) && (int)$j['timeA_id'] != 0) $timesParticipantesIds[(int)$j['timeA_id']] = true;
            if (!empty($j['timeB_id']) && (int)$j['timeB_id'] != 0) $timesParticipantesIds[(int)$j['timeB_id']] = true;
        }

        // Se encontrou times participantes específicos, popula apenas eles
        if (!empty($timesParticipantesIds)) {
            foreach (array_keys($timesParticipantesIds) as $idC) {
                if (isset($clubes[$idC])) {
                    $c = $clubes[$idC];
                    $tabelaPorGrupo[''][$idC] = [
                        'id' => $idC,
                        'nome' => $c['Nome'],
                        'escudo' => $c['Escudo'],
                        'sigla' => $c['TresLetras'],
                        'jogos' => 0,
                        'pontos' => 0,
                        'vitorias' => 0,
                        'empates' => 0,
                        'derrotas' => 0,
                        'gp' => 0,
                        'gc' => 0,
                        'sg' => 0
                    ];
                }
            }
        } else {
            // Fallback caso não haja slots mapeados
            foreach ($clubes as $idC => $c) {
                $tabelaPorGrupo[''][$idC] = [
                    'id' => $idC,
                    'nome' => $c['Nome'],
                    'escudo' => $c['Escudo'],
                    'sigla' => $c['TresLetras'],
                    'jogos' => 0,
                    'pontos' => 0,
                    'vitorias' => 0,
                    'empates' => 0,
                    'derrotas' => 0,
                    'gp' => 0,
                    'gc' => 0,
                    'sg' => 0
                ];
            }
        }
    }
    
    $fasesKnockout = [];
    $jogosConcluidosFase2 = [];
    $splitGruposJogos = ['T' => [], 'R' => []];
    
    foreach ($jogos as $j) {
        $dataJogo = !empty($j['data']) ? strtotime($j['data']) : time();
        $temPen = ($j['timeA_penaltis'] !== null && $j['timeA_penaltis'] !== '');
        $duracaoSegundos = $temPen ? (150 * 60) : (120 * 60);
        $jaTerminou = (time() >= ($dataJogo + $duracaoSegundos));

        if ($tipoCompeticao === 4 && intval($j['fase']) === 2) {
            $grpSplit = strtoupper(trim((string)($j['grupo'] ?? '')));
            if ($grpSplit === 'T' || $grpSplit === 'R') {
                if (!empty($j['timeA_id'])) $splitGruposJogos[$grpSplit][(int)$j['timeA_id']] = true;
                if (!empty($j['timeB_id'])) $splitGruposJogos[$grpSplit][(int)$j['timeB_id']] = true;
            }
        }

        // Se já foi simulado e o tempo real da partida terminou
        if ($j['status'] == 1 && $jaTerminou) {
            $idA = (int)$j['timeA_id'];
            $idB = (int)$j['timeB_id'];
            $golsA = (int)$j['timeA_gols'];
            $golsB = (int)$j['timeB_gols'];
            
            // Fase de grupos entra na classificação
            if ($j['fase'] == 2) {
                $jogosConcluidosFase2[] = $j;
                $g = trim($j['grupo'] ?? '');
                if ($temGrupos) {
                    if ($g === '' || !isset($tabelaPorGrupo[$g])) {
                        $g = $clubeGrupoMap[$idA] ?? ($clubeGrupoMap[$idB] ?? '');
                    }
                } else {
                    $g = '';
                }
                
                if (isset($tabelaPorGrupo[$g][$idA]) && isset($tabelaPorGrupo[$g][$idB])) {
                    $tabelaPorGrupo[$g][$idA]['jogos']++;
                    $tabelaPorGrupo[$g][$idB]['jogos']++;
                    $tabelaPorGrupo[$g][$idA]['gp'] += $golsA;
                    $tabelaPorGrupo[$g][$idB]['gp'] += $golsB;
                    $tabelaPorGrupo[$g][$idA]['gc'] += $golsB;
                    $tabelaPorGrupo[$g][$idB]['gc'] += $golsA;
                    
                    if ($golsA > $golsB) {
                        $tabelaPorGrupo[$g][$idA]['pontos'] += $pontosVitoria;
                        $tabelaPorGrupo[$g][$idA]['vitorias']++;
                        $tabelaPorGrupo[$g][$idB]['derrotas']++;
                    } elseif ($golsB > $golsA) {
                        $tabelaPorGrupo[$g][$idB]['pontos'] += $pontosVitoria;
                        $tabelaPorGrupo[$g][$idB]['vitorias']++;
                        $tabelaPorGrupo[$g][$idA]['derrotas']++;
                    } else {
                        $tabelaPorGrupo[$g][$idA]['pontos'] += $pontosEmpate;
                        $tabelaPorGrupo[$g][$idB]['pontos'] += $pontosEmpate;
                        $tabelaPorGrupo[$g][$idA]['empates']++;
                        $tabelaPorGrupo[$g][$idB]['empates']++;
                    }
                }
            }
        }
        
        // Separar todos os jogos de mata-mata (agendados e concluídos)
        if ($j['fase'] > 2) {
            $fasesKnockout[$j['fase']][] = $j;
        }
    }
    
    // Atualizar saldo de gols e ordenar cada grupo
    foreach ($tabelaPorGrupo as $g => $grupoTab) {
        $tabelaPorGrupo[$g] = ordenarClassificacaoPorCriterios($grupoTab, $jogosConcluidosFase2, $desempateGrupos, $pontosVitoria, $pontosEmpate);
    }
    ksort($tabelaPorGrupo);

    // Estruturas específicas de classificação para Tipo 3 (Conferências) e Tipo 4 (Split)
    $classifConferencias = null;
    if ($tipoCompeticao === 3) {
        $divMapConf = resolverMapaDivisoesConferencias($db, $idCompeticao, $optionsComp, $configFormato);
        $classifConferencias = calcularClassificacaoConferencias($jogosConcluidosFase2, $divMapConf, $clubes, $desempateGrupos, $pontosVitoria, $pontosEmpate);
    }

    $splitAtivo = false;
    $tabelaSplitGeral = [];
    $tabelaSplitTitulo = [];
    $tabelaSplitRebaixamento = [];
    if ($tipoCompeticao === 4) {
        $tabelaSplitGeral = isset($tabelaPorGrupo['']) ? $tabelaPorGrupo[''] : [];
        $idsTop = !empty($configFormato['split_grupos']['T']) ? array_map('intval', $configFormato['split_grupos']['T']) : array_keys($splitGruposJogos['T']);
        $idsBot = !empty($configFormato['split_grupos']['R']) ? array_map('intval', $configFormato['split_grupos']['R']) : array_keys($splitGruposJogos['R']);
        if (!empty($idsTop) || !empty($idsBot)) {
            $splitAtivo = true;
            $topMap = array_flip($idsTop);
            $botMap = array_flip($idsBot);
            foreach ($tabelaSplitGeral as $rowS) {
                $tidS = intval($rowS['id']);
                if (isset($topMap[$tidS])) {
                    $tabelaSplitTitulo[] = $rowS;
                } elseif (isset($botMap[$tidS])) {
                    $tabelaSplitRebaixamento[] = $rowS;
                }
            }
            $tabelaSplitTitulo = ordenarClassificacaoPorCriterios($tabelaSplitTitulo, $jogosConcluidosFase2, $desempateGrupos, $pontosVitoria, $pontosEmpate);
            $tabelaSplitRebaixamento = ordenarClassificacaoPorCriterios($tabelaSplitRebaixamento, $jogosConcluidosFase2, $desempateGrupos, $pontosVitoria, $pontosEmpate);
        }
    }
    
    // 5. Escanear arquivos de partidas e consolidar estatísticas de jogadores (apenas de jogos encerrados no tempo real)
    $playerStats = [];
    $jogadoresSpoilerSuspensao = [];
    $jogadoresSpoilerLesao = [];
    $arquivosNaoConcluidos = [];
    $criterioSuspensao = 0;
    $limiteAmarelos = 0;
    try {
        $stmtOpt = $db->prepare("SELECT suspensao FROM competicao_opcoes WHERE id_competicao = :idComp LIMIT 1");
        $stmtOpt->bindValue(':idComp', $idCompeticao, PDO::PARAM_INT);
        $stmtOpt->execute();
        $compOptions = $stmtOpt->fetch(PDO::FETCH_ASSOC);
        $criterioSuspensao = isset($compOptions['suspensao']) ? (int)$compOptions['suspensao'] : 0;
        $limiteAmarelos = ($criterioSuspensao == 1) ? 2 : (($criterioSuspensao == 2) ? 3 : 0);
    } catch (\Throwable $e) {}
    require_once __DIR__ . '/sumula_helper.php';
    $nomeComposto = $ano_competicao . " - " . $nome_competicao;
    $arquivosHyjMap = coletarArquivosSumulasCompeticao($nomeComposto, array_column($jogos, 'path'), 'hyj');
    
    // Mapeamento de jogos por nome de arquivo para verificação de tempo real e término
    $jogosPorPath = [];
    foreach ($jogos as $j) {
        $pBasename = !empty($j['path']) ? basename($j['path']) : '';
        if ($pBasename !== '') {
            $jogosPorPath[$pBasename] = $j;
        }
    }

    $processedHyjReal = [];
    foreach ($arquivosHyjMap as $relKey => $fullPathHyj) {
        $realHyj = realpath($fullPathHyj) ?: $fullPathHyj;
        if (isset($processedHyjReal[$realHyj])) continue;
        $processedHyjReal[$realHyj] = true;

        if (strtolower(pathinfo($fullPathHyj, PATHINFO_EXTENSION)) === 'hyj') {
            $baseFilename = pathinfo($fullPathHyj, PATHINFO_FILENAME);
            
            // Verificar se a partida correspondente existe e se já encerrou no tempo real
            $jogoCorrespondente = null;
            if (isset($jogosPorPath[$baseFilename])) {
                $jogoCorrespondente = $jogosPorPath[$baseFilename];
            } else {
                foreach ($jogos as $j) {
                    if (!empty($j['path']) && strpos($j['path'], $baseFilename) !== false) {
                        $jogoCorrespondente = $j;
                        break;
                    }
                }
            }

            // Se não há partida correspondente no banco, descarta
            if (!$jogoCorrespondente) {
                continue;
            }

            $dataJogo = !empty($jogoCorrespondente['data']) ? strtotime($jogoCorrespondente['data']) : time();
            $temPen = ($jogoCorrespondente['timeA_penaltis'] !== null && $jogoCorrespondente['timeA_penaltis'] !== '' && (int)$jogoCorrespondente['timeA_penaltis'] >= 0);
            $duracaoSegundos = $temPen ? (150 * 60) : (120 * 60);
            $jaTerminou = (time() >= ($dataJogo + $duracaoSegundos));
            
            // Sigilo Temporal: só revela estatísticas de jogos com status=1 e concluídos no tempo real
            if ((int)$jogoCorrespondente['status'] !== 1 || !$jaTerminou) {
                if ((int)$jogoCorrespondente['status'] === 1 && !$jaTerminou) {
                    $arquivosNaoConcluidos[] = $fullPathHyj;
                }
                continue;
            }

            $content = @file_get_contents($fullPathHyj);
            if ($content !== false) {
                $json = json_decode($content);
                if ($json) {
                    // Processar Time 1
                    if (isset($json->time1->jogadores)) {
                        foreach ($json->time1->jogadores as $pj) {
                            $pid = (int)$pj->idJogador;
                            if ($pid != 0) {
                                if (!isset($playerStats[$pid])) {
                                    $playerStats[$pid] = ['gols' => 0, 'assistencias' => 0, 'amarelos' => 0, 'vermelhos' => 0, 'partidas' => 0, 'soma_notas' => 0.0, 'jogos_com_nota' => 0, 'posicao' => ''];
                                }
                                $playerStats[$pid]['gols'] += (int)$pj->gols;
                                $playerStats[$pid]['assistencias'] += (int)$pj->assistencias;
                                $playerStats[$pid]['amarelos'] += (int)$pj->amarelos;
                                $playerStats[$pid]['vermelhos'] += (int)$pj->vermelhos;
                                if ((int)$pj->minutos > 0 || (int)($pj->partida ?? 0) === 1) {
                                    $playerStats[$pid]['partidas']++;
                                }
                                if (isset($pj->nota) && is_numeric($pj->nota) && floatval($pj->nota) > 0) {
                                    $playerStats[$pid]['soma_notas'] += floatval($pj->nota);
                                    $playerStats[$pid]['jogos_com_nota']++;
                                }
                                if (!empty($pj->posicao) && empty($playerStats[$pid]['posicao'])) {
                                    $playerStats[$pid]['posicao'] = (string)$pj->posicao;
                                }
                            }
                        }
                    }
                    // Processar Time 2
                    if (isset($json->time2->jogadores)) {
                        foreach ($json->time2->jogadores as $pj) {
                            $pid = (int)$pj->idJogador;
                            if ($pid != 0) {
                                if (!isset($playerStats[$pid])) {
                                    $playerStats[$pid] = ['gols' => 0, 'assistencias' => 0, 'amarelos' => 0, 'vermelhos' => 0, 'partidas' => 0, 'soma_notas' => 0.0, 'jogos_com_nota' => 0, 'posicao' => ''];
                                }
                                $playerStats[$pid]['gols'] += (int)$pj->gols;
                                $playerStats[$pid]['assistencias'] += (int)$pj->assistencias;
                                $playerStats[$pid]['amarelos'] += (int)$pj->amarelos;
                                $playerStats[$pid]['vermelhos'] += (int)$pj->vermelhos;
                                if ((int)$pj->minutos > 0 || (int)($pj->partida ?? 0) === 1) {
                                    $playerStats[$pid]['partidas']++;
                                }
                                if (isset($pj->nota) && is_numeric($pj->nota) && floatval($pj->nota) > 0) {
                                    $playerStats[$pid]['soma_notas'] += floatval($pj->nota);
                                    $playerStats[$pid]['jogos_com_nota']++;
                                }
                                if (!empty($pj->posicao) && empty($playerStats[$pid]['posicao'])) {
                                    $playerStats[$pid]['posicao'] = (string)$pj->posicao;
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    
    // Sigilo Temporal: Identificar jogadores suspensos ou lesionados em jogos do dia ainda não encerrados no tempo real
    foreach ($arquivosNaoConcluidos as $fNaoConc) {
        $contentNC = @file_get_contents($fNaoConc);
        if ($contentNC !== false) {
            $jsonNC = json_decode($contentNC);
            if ($jsonNC) {
                $jogadoresNC = [];
                if (isset($jsonNC->time1->jogadores)) $jogadoresNC = array_merge($jogadoresNC, $jsonNC->time1->jogadores);
                if (isset($jsonNC->time2->jogadores)) $jogadoresNC = array_merge($jogadoresNC, $jsonNC->time2->jogadores);
                foreach ($jogadoresNC as $pj) {
                    $pid = (int)($pj->idJogador ?? 0);
                    if ($pid === 0) continue;
                    $vermelhosPartida = (int)($pj->vermelhos ?? 0);
                    $amarelosPartida = (int)($pj->amarelos ?? 0);
                    $temLesao = (int)($pj->lesao ?? 0);
                    $duracaoLesao = (int)($pj->duracaoLesao ?? 0);
                    
                    if ($vermelhosPartida > 0) {
                        $jogadoresSpoilerSuspensao[$pid] = true;
                    }
                    if ($amarelosPartida > 0 && $limiteAmarelos > 0) {
                        $amarelosConcluidos = $playerStats[$pid]['amarelos'] ?? 0;
                        if (($amarelosConcluidos + $amarelosPartida) >= $limiteAmarelos) {
                            $jogadoresSpoilerSuspensao[$pid] = true;
                        }
                    }
                    if ($temLesao == 1 || $duracaoLesao > 0) {
                        $jogadoresSpoilerLesao[$pid] = true;
                    }
                }
            }
        }
    }

    // 6. Consultar Departamento Médico (Lesionados) no MySQL
    // 6. Consultar Departamento Médico (Lesionados) no MySQL
    // Obter apenas os jogadores desta competição com lesão ativa
    $lesionados = [];
    $pIdsParaConsultar = !empty($jogadoresCompeticaoIds) ? array_keys($jogadoresCompeticaoIds) : array_keys($jogadoresMap);
    if (!empty($pIdsParaConsultar)) {
        $inClause = implode(',', $pIdsParaConsultar);
        try {
            $stmtLes = $db->prepare("SELECT val.id, GREATEST(COALESCE(j.lesionado_ate, '1970-01-01'), COALESCE(cs.lesionado_ate, '1970-01-01')) AS lesionado_ate
                                     FROM (
                                         SELECT id FROM jogador WHERE id IN ($inClause) AND lesionado_ate >= CURDATE()
                                         UNION
                                         SELECT id_jogador AS id FROM competicao_suspensos WHERE id_competicao = :idComp AND id_jogador IN ($inClause) AND lesionado_ate >= CURDATE()
                                     ) val
                                     LEFT JOIN jogador j ON val.id = j.id
                                     LEFT JOIN competicao_suspensos cs ON val.id = cs.id_jogador AND cs.id_competicao = :idComp2");
            $stmtLes->bindParam(':idComp', $idCompeticao, PDO::PARAM_INT);
            $stmtLes->bindParam(':idComp2', $idCompeticao, PDO::PARAM_INT);
            $stmtLes->execute();
            $lesRows = $stmtLes->fetchAll(PDO::FETCH_ASSOC);
            foreach ($lesRows as $l) {
                $pid = (int)$l['id'];
                $clubeId = $jogadorClubeMap[$pid] ?? 0;
                
                // Validação estrita: o clube deve ser um dos participantes desta competição
                if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
                    continue;
                }
                
                if (isset($jogadoresSpoilerLesao[$pid])) {
                    continue;
                }
                if (isset($jogadoresMap[$pid])) {
                    $lesionados[] = [
                        'id' => $pid,
                        'nome' => $jogadoresMap[$pid]['Nome'],
                        'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
                        'escudo' => $clubes[$clubeId]['Escudo'] ?? '',
                        'retorno' => date('d/m/Y', strtotime($l['lesionado_ate']))
                    ];
                }
            }
        } catch (Exception $e) {}
    }
    
    // Consultar também lesionados no SQLite da competição (para atletas de times temporários YMT ou marcados no SQLite)
    try {
        $stmtSqliteLes = $cdb->query("SELECT ID, Nome, Lesionado FROM jogador WHERE Lesionado = 1");
        if ($stmtSqliteLes) {
            while ($sRow = $stmtSqliteLes->fetch(PDO::FETCH_ASSOC)) {
                $pid = (int)$sRow['ID'];
                $clubeId = $jogadorClubeMap[$pid] ?? 0;
                
                // Validação estrita: o clube deve pertencer à competição
                if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
                    continue;
                }
                
                if (isset($jogadoresSpoilerLesao[$pid])) {
                    continue;
                }
                $jaExiste = false;
                foreach ($lesionados as $existente) {
                    if ($existente['id'] === $pid) {
                        $jaExiste = true;
                        break;
                    }
                }
                
                if (!$jaExiste) {
                    $nomeAtleta = !empty($sRow['Nome']) ? trim(html_entity_decode(html_entity_decode(stripslashes($sRow['Nome']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : ($jogadoresMap[$pid]['Nome'] ?? 'Jogador ' . $pid);
                    $lesionados[] = [
                        'id' => $pid,
                        'nome' => $nomeAtleta,
                        'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
                        'escudo' => $clubes[$clubeId]['Escudo'] ?? '',
                        'retorno' => 'Em recuperação'
                    ];
                }
            }
        }
    } catch (\Throwable $e) {}
    
    // 7. Consultar Suspensos da Competição no MySQL
    $stmtSus = $db->prepare("SELECT cs.id_jogador, cs.suspenso 
                             FROM competicao_suspensos cs 
                             WHERE cs.id_competicao = :idComp AND cs.suspenso = 1");
    $stmtSus->bindParam(':idComp', $idCompeticao, PDO::PARAM_INT);
    $stmtSus->execute();
    $suspRows = $stmtSus->fetchAll(PDO::FETCH_ASSOC);
    $suspensos = [];
    foreach ($suspRows as $s) {
        $pid = (int)$s['id_jogador'];
        $clubeId = $jogadorClubeMap[$pid] ?? 0;
        if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
            continue;
        }
        if (isset($jogadoresSpoilerSuspensao[$pid])) {
            continue;
        }
        if (isset($jogadoresMap[$pid])) {
            $suspensos[] = [
                'id' => $pid,
                'nome' => $jogadoresMap[$pid]['Nome'],
                'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
                'escudo' => $clubes[$clubeId]['Escudo'] ?? ''
            ];
        }
    }

    // Consultar também suspensos no SQLite da competição (para atletas de times temporários YMT)
    try {
        $stmtSqliteSus = $cdb->query("SELECT ID, Nome, Suspenso FROM jogador WHERE Suspenso = 1");
        if ($stmtSqliteSus) {
            while ($sRow = $stmtSqliteSus->fetch(PDO::FETCH_ASSOC)) {
                $pid = (int)$sRow['ID'];
                $clubeId = $jogadorClubeMap[$pid] ?? 0;
                
                if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
                    continue;
                }
                
                if (isset($jogadoresSpoilerSuspensao[$pid])) {
                    continue;
                }
                $jaExiste = false;
                foreach ($suspensos as $existente) {
                    if ($existente['id'] === $pid) {
                        $jaExiste = true;
                        break;
                    }
                }
                
                if (!$jaExiste) {
                    $nomeAtleta = !empty($sRow['Nome']) ? trim(html_entity_decode(html_entity_decode(stripslashes($sRow['Nome']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : ($jogadoresMap[$pid]['Nome'] ?? 'Jogador ' . $pid);
                    $suspensos[] = [
                        'id' => $pid,
                        'nome' => $nomeAtleta,
                        'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
                        'escudo' => $clubes[$clubeId]['Escudo'] ?? ''
                    ];
                }
            }
        }
    } catch (\Throwable $e) {}
    
    // 8. Consolidar Cartões Amarelos Acumulados apenas de jogos já encerrados no tempo real
    $cartoesAmarelosAcumulados = [];
    foreach ($playerStats as $pid => $stats) {
        if (!isset($jogadoresMap[$pid])) continue;
        $clubeId = $jogadorClubeMap[$pid] ?? 0;
        if (!empty($timesParticipantesIds) && !isset($timesParticipantesIds[$clubeId])) {
            continue;
        }
        if (!empty($stats['amarelos']) && $stats['amarelos'] > 0) {
            $cartoesAmarelosAcumulados[] = [
                'id' => $pid,
                'nome' => $jogadoresMap[$pid]['Nome'],
                'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
                'escudo' => $clubes[$clubeId]['Escudo'] ?? '',
                'amarelos' => (int)$stats['amarelos']
            ];
        }
    }
    usort($cartoesAmarelosAcumulados, function($a, $b) {
        return $b['amarelos'] - $a['amarelos'];
    });
    
    // Garantir nomes para jogadores com estatísticas nas partidas que possam não estar no mapa inicial
    $missingStatsPids = [];
    foreach (array_keys($playerStats) as $pid) {
        if (!isset($jogadoresMap[$pid])) {
            $missingStatsPids[] = $pid;
        }
    }
    if (!empty($missingStatsPids)) {
        $mIn = implode(',', $missingStatsPids);
        try {
            $stmtM = $db->query("SELECT id, Nome, Nivel FROM jogador WHERE id IN ($mIn)");
            if ($stmtM) {
                while ($pm = $stmtM->fetch(PDO::FETCH_ASSOC)) {
                    $pid = (int)$pm['id'];
                    $jogadoresMap[$pid] = [
                        'ID' => $pid,
                        'Nome' => trim(html_entity_decode(html_entity_decode(stripslashes($pm['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                        'Nivel' => $pm['Nivel'] ?? 0
                    ];
                }
            }
        } catch (\Throwable $e) {}
    }
    
    // Preparar listas para a aba de estatísticas
    $artilharia = [];
    $assistencias = [];
    $cartoes = [];
    
    foreach ($playerStats as $pid => $stats) {
        if (!isset($jogadoresMap[$pid])) continue;
        $clubeId = $jogadorClubeMap[$pid] ?? 0;
        
        $pInfo = [
            'id' => $pid,
            'nome' => $jogadoresMap[$pid]['Nome'],
            'clube' => $clubes[$clubeId]['Nome'] ?? 'Sem clube',
            'escudo' => $clubes[$clubeId]['Escudo'] ?? '',
            'partidas' => $stats['partidas'],
            'valor' => 0
        ];
        
        if ($stats['gols'] > 0) {
            $pInfo['valor'] = $stats['gols'];
            $artilharia[] = $pInfo;
        }
        if ($stats['assistencias'] > 0) {
            $pInfo['valor'] = $stats['assistencias'];
            $assistencias[] = $pInfo;
        }
        if ($stats['amarelos'] > 0 || $stats['vermelhos'] > 0) {
            $pInfo['amarelos'] = $stats['amarelos'];
            $pInfo['vermelhos'] = $stats['vermelhos'];
            $cartoes[] = $pInfo;
        }
    }
    
    // Ordenar listas
    usort($artilharia, function($a, $b) { return $b['valor'] - $a['valor']; });
    usort($assistencias, function($a, $b) { return $b['valor'] - $a['valor']; });
    usort($cartoes, function($a, $b) { 
        if ($a['vermelhos'] != $b['vermelhos']) return $b['vermelhos'] - $a['vermelhos'];
        return $b['amarelos'] - $a['amarelos'];
    });
    
    // Limitar tops a 15
    $totalArtilharia = count($artilharia);
    $assistencias = array_slice($assistencias, 0, 15);
    $cartoes = array_slice($cartoes, 0, 15);

    // Notas Médias dos Jogadores
    $rankingNotas = [];
    foreach ($playerStats as $pid => $stats) {
        if (($stats['jogos_com_nota'] ?? 0) > 0) {
            $cId = $jogadorClubeMap[$pid] ?? 0;
            $media = round($stats['soma_notas'] / $stats['jogos_com_nota'], 2);
            $pInfo = [
                'id' => $pid,
                'nome' => $jogadoresMap[$pid]['Nome'] ?? ('Jogador ' . $pid),
                'clube' => $clubes[$cId]['Nome'] ?? 'Sem Clube',
                'escudo' => $clubes[$cId]['Escudo'] ?? '0.png',
                'partidas' => $stats['partidas'],
                'jogos_com_nota' => $stats['jogos_com_nota'],
                'nota_media' => $media
            ];
            $rankingNotas[] = $pInfo;
        }
    }
    usort($rankingNotas, function($a, $b) {
        if ($b['nota_media'] != $a['nota_media']) {
            return ($b['nota_media'] > $a['nota_media']) ? 1 : -1;
        }
        if ($b['partidas'] != $a['partidas']) {
            return $b['partidas'] - $a['partidas'];
        }
        return strcasecmp($a['nome'], $b['nome']);
    });
    $topNotas = array_slice($rankingNotas, 0, 15);

    $page_title = "Estatísticas - " . $nome_competicao;
    $css_filename = "home_redesign";
    $aux_css = "estatisticas_redesign";
    $css_login = 'login';
    $css_versao = date('h:i:s');
    include_once($_SERVER['DOCUMENT_ROOT']."/elements/header.php");
?>

<main class="propostas-container">
    <div class="propostas-card">
        <div class="header-actions-container">
            <h2 class="propostas-title"><?php echo $nome_competicao . " " . $ano_competicao; ?> - Estatísticas</h2>
            <div class="header-buttons-wrapper">
                <a href="exportar_excel.php?id=<?php echo $idCompeticao; ?>" class="btn-action-primary" id="btn-exportar-excel" title="Exportar todas as informações para planilha Excel">
                    <span class="material-symbols-outlined">download</span>
                    <span>Exportar Excel</span>
                </a>
                <a href="exportar_notas.php?id=<?php echo $idCompeticao; ?>" class="btn-action-primary btn-action-notas" id="btn-exportar-notas" title="Exportar notas (médias) dos jogadores para Excel">
                    <span class="material-symbols-outlined">grade</span>
                    <span>Exportar Notas</span>
                </a>
            </div>
        </div>
        
        <!-- Abas -->
        <div class="stats-tabs">
            <button class="stats-tab-btn active" data-tab="tab-classificacao">
                <span class="material-symbols-outlined">table_chart</span> Classificação
            </button>
            <button class="stats-tab-btn" data-tab="tab-chave">
                <span class="material-symbols-outlined">account_tree</span> Chave de Mata-Mata
            </button>
            <button class="stats-tab-btn" data-tab="tab-jogadores">
                <span class="material-symbols-outlined">sports_soccer</span> Jogadores
            </button>
            <button class="stats-tab-btn" data-tab="tab-departamento">
                <span class="material-symbols-outlined">medical_services</span> DM & Suspensões
            </button>
        </div>
        
        <!-- Conteúdo 1: Classificação -->
        <div class="tab-content active" id="tab-classificacao">
            <?php if ($tipoCompeticao === 3 && $classifConferencias !== null): ?>
                <div class="group-tabs">
                    <button class="group-tab-btn active" data-group="conf-view-divisoes">Por Divisão</button>
                    <button class="group-tab-btn" data-group="conf-view-conferencias">Por Conferência</button>
                </div>

                <!-- Visão por Divisão -->
                <div class="group-content active" id="conf-view-divisoes">
                    <div class="conf-grid-2">
                        <?php foreach (['1' => ['A', 'B'], '2' => ['C', 'D']] as $confKey => $divKeys):
                            $confInfo = $configFormato['conferencias'][$confKey];
                        ?>
                        <div class="conf-card-block">
                            <h3 class="conf-card-title"><?php echo htmlspecialchars($confInfo['nome']); ?></h3>
                            <?php foreach ($divKeys as $dk):
                                $divNome = $confInfo['divisoes'][$dk] ?? ('Divisão ' . $dk);
                                $divRows = $classifConferencias['divisoes'][$dk] ?? [];
                            ?>
                                <h4 class="conf-div-title"><?php echo htmlspecialchars($divNome); ?></h4>
                                <div class="stats-table-wrapper">
                                    <table class="stats-table">
                                        <thead>
                                            <tr>
                                                <th class="pos-col">#</th>
                                                <th style="text-align: left;">Time</th>
                                                <th>P</th>
                                                <th>J</th>
                                                <th>V</th>
                                                <th>E</th>
                                                <th>D</th>
                                                <th>GP</th>
                                                <th>GC</th>
                                                <th>SG</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $posDiv = 1; foreach ($divRows as $team):
                                                $seedBadge = '';
                                                if (!empty($team['lider_divisao'])) {
                                                    $seedBadge = '<span class="badge-seed-div">#' . intval($team['seed']) . ' Div</span>';
                                                } elseif (!empty($team['wild_card'])) {
                                                    $seedBadge = '<span class="badge-seed-wc">#' . intval($team['seed']) . ' WC</span>';
                                                }
                                            ?>
                                            <tr>
                                                <td class="pos-col"><?php echo $posDiv++; ?>º</td>
                                                <td class="team-col">
                                                    <div class="team-cell">
                                                        <img class="team-logo" src="/images/escudos/<?php echo htmlspecialchars($team['escudo'] ?: '0.png'); ?>" alt="Escudo" />
                                                        <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                                        <?php echo $seedBadge; ?>
                                                    </div>
                                                </td>
                                                <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                                <td><?php echo $team['jogos']; ?></td>
                                                <td><?php echo $team['vitorias']; ?></td>
                                                <td><?php echo $team['empates']; ?></td>
                                                <td><?php echo $team['derrotas']; ?></td>
                                                <td><?php echo $team['gp']; ?></td>
                                                <td><?php echo $team['gc']; ?></td>
                                                <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Visão por Conferência -->
                <div class="group-content" id="conf-view-conferencias">
                    <div class="conf-grid-2">
                        <?php foreach (['1', '2'] as $confKey):
                            $confInfo = $configFormato['conferencias'][$confKey];
                            $confRows = $classifConferencias['conferencias'][$confKey] ?? [];
                        ?>
                        <div class="conf-card-block">
                            <h3 class="conf-card-title"><?php echo htmlspecialchars($confInfo['nome']); ?> (Classificação Playoffs)</h3>
                            <div class="stats-table-wrapper">
                                <table class="stats-table">
                                    <thead>
                                        <tr>
                                            <th class="pos-col">#</th>
                                            <th style="text-align: left;">Time</th>
                                            <th>P</th>
                                            <th>J</th>
                                            <th>V</th>
                                            <th>E</th>
                                            <th>D</th>
                                            <th>GP</th>
                                            <th>GC</th>
                                            <th>SG</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $posConf = 1; foreach ($confRows as $team):
                                            $divTag = '<span class="badge-div-tag">' . htmlspecialchars($team['divisao']) . '</span>';
                                            $seedBadge = '';
                                            if (!empty($team['lider_divisao'])) {
                                                $seedBadge = '<span class="badge-seed-div">#' . intval($team['seed']) . ' Div</span>';
                                            } elseif (!empty($team['wild_card'])) {
                                                $seedBadge = '<span class="badge-seed-wc">#' . intval($team['seed']) . ' WC</span>';
                                            }
                                        ?>
                                        <tr>
                                            <td class="pos-col"><?php echo $posConf++; ?>º</td>
                                            <td class="team-col">
                                                <div class="team-cell">
                                                    <img class="team-logo" src="/images/escudos/<?php echo htmlspecialchars($team['escudo'] ?: '0.png'); ?>" alt="Escudo" />
                                                    <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                                    <?php echo $divTag . $seedBadge; ?>
                                                </div>
                                            </td>
                                            <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                            <td><?php echo $team['jogos']; ?></td>
                                            <td><?php echo $team['vitorias']; ?></td>
                                            <td><?php echo $team['empates']; ?></td>
                                            <td><?php echo $team['derrotas']; ?></td>
                                            <td><?php echo $team['gp']; ?></td>
                                            <td><?php echo $team['gc']; ?></td>
                                            <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($tipoCompeticao === 4): ?>
                <?php if (!$splitAtivo):
                    $totalSplit = count($tabelaSplitGeral);
                    $halfSplit = intdiv($totalSplit, 2);
                ?>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th class="pos-col">#</th>
                                    <th style="text-align: left;">Time</th>
                                    <th>P</th>
                                    <th>J</th>
                                    <th>V</th>
                                    <th>E</th>
                                    <th>D</th>
                                    <th>GP</th>
                                    <th>GC</th>
                                    <th>SG</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $pos = 1; foreach ($tabelaSplitGeral as $team):
                                    $zonaInfo = $getZonaPosicao($pos, $totalSplit);
                                    $posClass = $zonaInfo ? 'has-custom-zone' : '';
                                    $posStyle = $zonaInfo ? ('border-left-color: ' . htmlspecialchars($zonaInfo['cor']) . '; color: ' . htmlspecialchars($zonaInfo['cor']) . ';') : '';
                                ?>
                                <tr>
                                    <td class="pos-col <?php echo $posClass; ?>" style="<?php echo $posStyle; ?>"><?php echo $pos; ?>º</td>
                                    <td class="team-col">
                                        <div class="team-cell">
                                            <img class="team-logo" src="/images/escudos/<?php echo htmlspecialchars($team['escudo'] ?: '0.png'); ?>" alt="Escudo" />
                                            <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                        </div>
                                    </td>
                                    <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                    <td><?php echo $team['jogos']; ?></td>
                                    <td><?php echo $team['vitorias']; ?></td>
                                    <td><?php echo $team['empates']; ?></td>
                                    <td><?php echo $team['derrotas']; ?></td>
                                    <td><?php echo $team['gp']; ?></td>
                                    <td><?php echo $team['gc']; ?></td>
                                    <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                </tr>
                                <?php if ($halfSplit >= 2 && $pos === $halfSplit): ?>
                                <tr class="split-divider-row">
                                    <td colspan="10">▲ Grupo do Título (1º ao <?php echo $halfSplit; ?>º) &nbsp;•&nbsp; ▼ Grupo do Rebaixamento (<?php echo ($halfSplit + 1); ?>º ao <?php echo $totalSplit; ?>º)</td>
                                </tr>
                                <?php endif; ?>
                                <?php $pos++; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else:
                    $totalSplitAll = count($tabelaSplitTitulo) + count($tabelaSplitRebaixamento);
                    $halfCount = count($tabelaSplitTitulo);
                ?>
                    <div class="split-section-block">
                        <h3 class="split-section-title titulo">
                            <span class="material-symbols-outlined">emoji_events</span>
                            Grupo do Título (1º ao <?php echo $halfCount; ?>º)
                        </h3>
                        <div class="stats-table-wrapper">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th class="pos-col">#</th>
                                        <th style="text-align: left;">Time</th>
                                        <th>P</th>
                                        <th>J</th>
                                        <th>V</th>
                                        <th>E</th>
                                        <th>D</th>
                                        <th>GP</th>
                                        <th>GC</th>
                                        <th>SG</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $pos = 1; foreach ($tabelaSplitTitulo as $team):
                                        $zonaInfo = $getZonaPosicao($pos, $totalSplitAll);
                                        $posClass = $zonaInfo ? 'has-custom-zone' : '';
                                        $posStyle = $zonaInfo ? ('border-left-color: ' . htmlspecialchars($zonaInfo['cor']) . '; color: ' . htmlspecialchars($zonaInfo['cor']) . ';') : '';
                                    ?>
                                    <tr>
                                        <td class="pos-col <?php echo $posClass; ?>" style="<?php echo $posStyle; ?>"><?php echo $pos++; ?>º</td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo htmlspecialchars($team['escudo'] ?: '0.png'); ?>" alt="Escudo" />
                                                <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                            </div>
                                        </td>
                                        <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                        <td><?php echo $team['jogos']; ?></td>
                                        <td><?php echo $team['vitorias']; ?></td>
                                        <td><?php echo $team['empates']; ?></td>
                                        <td><?php echo $team['derrotas']; ?></td>
                                        <td><?php echo $team['gp']; ?></td>
                                        <td><?php echo $team['gc']; ?></td>
                                        <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="split-section-block">
                        <h3 class="split-section-title rebaixamento">
                            <span class="material-symbols-outlined">south</span>
                            Grupo do Rebaixamento (<?php echo ($halfCount + 1); ?>º ao <?php echo $totalSplitAll; ?>º)
                        </h3>
                        <div class="stats-table-wrapper">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th class="pos-col">#</th>
                                        <th style="text-align: left;">Time</th>
                                        <th>P</th>
                                        <th>J</th>
                                        <th>V</th>
                                        <th>E</th>
                                        <th>D</th>
                                        <th>GP</th>
                                        <th>GC</th>
                                        <th>SG</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $pos = $halfCount + 1; foreach ($tabelaSplitRebaixamento as $team):
                                        $zonaInfo = $getZonaPosicao($pos, $totalSplitAll);
                                        $posClass = $zonaInfo ? 'has-custom-zone' : '';
                                        $posStyle = $zonaInfo ? ('border-left-color: ' . htmlspecialchars($zonaInfo['cor']) . '; color: ' . htmlspecialchars($zonaInfo['cor']) . ';') : '';
                                    ?>
                                    <tr>
                                        <td class="pos-col <?php echo $posClass; ?>" style="<?php echo $posStyle; ?>"><?php echo $pos++; ?>º</td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo htmlspecialchars($team['escudo'] ?: '0.png'); ?>" alt="Escudo" />
                                                <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                            </div>
                                        </td>
                                        <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                        <td><?php echo $team['jogos']; ?></td>
                                        <td><?php echo $team['vitorias']; ?></td>
                                        <td><?php echo $team['empates']; ?></td>
                                        <td><?php echo $team['derrotas']; ?></td>
                                        <td><?php echo $team['gp']; ?></td>
                                        <td><?php echo $team['gc']; ?></td>
                                        <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($zonasTabela)): ?>
                <div class="table-legend-container">
                    <?php foreach ($zonasTabela as $z): ?>
                        <div class="table-legend-item">
                            <span class="table-legend-color" style="background-color: <?php echo htmlspecialchars($z['cor'] ?? '#10b981'); ?>;"></span>
                            <span>
                                <?php 
                                $rangeTxt = (isset($z['de']) && isset($z['ate']) && $z['de'] != $z['ate']) ? "{$z['de']}º a {$z['ate']}º" : (isset($z['de']) ? "{$z['de']}º" : "");
                                echo htmlspecialchars(trim(($rangeTxt ? "({$rangeTxt}) " : "") . ($z['descricao'] ?? ''))); 
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php elseif ($temGrupos):
                $firstGroup = true;
            ?>
                <!-- Sub-abas de Grupos -->
                <div class="group-tabs">
                    <?php foreach (array_keys($tabelaPorGrupo) as $gKey): ?>
                        <?php if (trim($gKey) === '') continue; ?>
                        <button class="group-tab-btn <?php echo $firstGroup ? 'active' : ''; ?>" data-group="grupo-<?php echo htmlspecialchars($gKey); ?>">
                            Grupo <?php echo htmlspecialchars($gKey); ?>
                        </button>
                        <?php $firstGroup = false; ?>
                    <?php endforeach; ?>
                </div>
                <?php
                $firstGroup = true;
                foreach ($tabelaPorGrupo as $gKey => $grupoTab):
                    if (trim($gKey) === '') continue;
                ?>
                <div class="group-content <?php echo $firstGroup ? 'active' : ''; ?>" id="grupo-<?php echo htmlspecialchars($gKey); ?>">
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th class="pos-col">#</th>
                                    <th style="text-align: left;">Time</th>
                                    <th>P</th>
                                    <th>J</th>
                                    <th>V</th>
                                    <th>E</th>
                                    <th>D</th>
                                    <th>GP</th>
                                    <th>GC</th>
                                    <th>SG</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $pos = 1;
                                $totalGrupo = count($grupoTab);
                                foreach ($grupoTab as $team):
                                    $zonaInfo = $getZonaPosicao($pos, $totalGrupo);
                                    $posClass = '';
                                    $posStyle = '';
                                    if ($zonaInfo) {
                                        $posClass = 'has-custom-zone';
                                        $posStyle = 'border-left-color: ' . htmlspecialchars($zonaInfo['cor']) . '; color: ' . htmlspecialchars($zonaInfo['cor']) . ';';
                                    }
                                ?>
                                <tr>
                                    <td class="pos-col <?php echo $posClass; ?>" style="<?php echo $posStyle; ?>"><?php echo $pos++; ?>º</td>
                                    <td class="team-col">
                                        <div class="team-cell">
                                            <img class="team-logo" src="/images/escudos/<?php echo $team['escudo'] ? $team['escudo'] : '0.png'; ?>" alt="Escudo" />
                                            <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                        </div>
                                    </td>
                                    <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                    <td><?php echo $team['jogos']; ?></td>
                                    <td><?php echo $team['vitorias']; ?></td>
                                    <td><?php echo $team['empates']; ?></td>
                                    <td><?php echo $team['derrotas']; ?></td>
                                    <td><?php echo $team['gp']; ?></td>
                                    <td><?php echo $team['gc']; ?></td>
                                    <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php $firstGroup = false; endforeach; ?>

                <?php if (!empty($zonasTabela)): ?>
                <div class="table-legend-container">
                    <?php foreach ($zonasTabela as $z): ?>
                        <div class="table-legend-item">
                            <span class="table-legend-color" style="background-color: <?php echo htmlspecialchars($z['cor'] ?? '#10b981'); ?>;"></span>
                            <span>
                                <?php 
                                $rangeTxt = (isset($z['de']) && isset($z['ate']) && $z['de'] != $z['ate']) ? "{$z['de']}º a {$z['ate']}º" : (isset($z['de']) ? "{$z['de']}º" : "");
                                echo htmlspecialchars(trim(($rangeTxt ? "({$rangeTxt}) " : "") . ($z['descricao'] ?? ''))); 
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php else: /* Pontos corridos - tabela única */ ?>
                <div class="stats-table-wrapper">
                    <table class="stats-table">
                        <thead>
                            <tr>
                                <th class="pos-col">#</th>
                                <th style="text-align: left;">Time</th>
                                <th>P</th>
                                <th>J</th>
                                <th>V</th>
                                <th>E</th>
                                <th>D</th>
                                <th>GP</th>
                                <th>GC</th>
                                <th>SG</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $singleTab = reset($tabelaPorGrupo) ?: [];
                            $pos = 1;
                            $totalTabela = count($singleTab);
                            foreach ($singleTab as $team):
                                $zonaInfo = $getZonaPosicao($pos, $totalTabela);
                                $posClass = '';
                                $posStyle = '';
                                if ($zonaInfo) {
                                    $posClass = 'has-custom-zone';
                                    $posStyle = 'border-left-color: ' . htmlspecialchars($zonaInfo['cor']) . '; color: ' . htmlspecialchars($zonaInfo['cor']) . ';';
                                }
                            ?>
                            <tr>
                                <td class="pos-col <?php echo $posClass; ?>" style="<?php echo $posStyle; ?>"><?php echo $pos++; ?>º</td>
                                <td class="team-col">
                                    <div class="team-cell">
                                        <img class="team-logo" src="/images/escudos/<?php echo $team['escudo'] ? $team['escudo'] : '0.png'; ?>" alt="Escudo" />
                                        <span><?php echo htmlspecialchars($team['nome']); ?></span>
                                    </div>
                                </td>
                                <td class="pts-col"><?php echo $team['pontos']; ?></td>
                                <td><?php echo $team['jogos']; ?></td>
                                <td><?php echo $team['vitorias']; ?></td>
                                <td><?php echo $team['empates']; ?></td>
                                <td><?php echo $team['derrotas']; ?></td>
                                <td><?php echo $team['gp']; ?></td>
                                <td><?php echo $team['gc']; ?></td>
                                <td><?php echo ($team['sg'] > 0 ? '+' : '') . $team['sg']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($zonasTabela)): ?>
                <div class="table-legend-container">
                    <?php foreach ($zonasTabela as $z): ?>
                        <div class="table-legend-item">
                            <span class="table-legend-color" style="background-color: <?php echo htmlspecialchars($z['cor'] ?? '#10b981'); ?>;"></span>
                            <span>
                                <?php 
                                $rangeTxt = (isset($z['de']) && isset($z['ate']) && $z['de'] != $z['ate']) ? "{$z['de']}º a {$z['ate']}º" : (isset($z['de']) ? "{$z['de']}º" : "");
                                echo htmlspecialchars(trim(($rangeTxt ? "({$rangeTxt}) " : "") . ($z['descricao'] ?? ''))); 
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        
        <!-- Conteúdo 2: Chave de Mata-Mata -->
        <div class="tab-content" id="tab-chave">
            <div class="bracket-phases-container">
                <?php 
                if (empty($fasesKnockout)): 
                    echo "<p style='text-align:center; padding: 2rem; color: #64748b;'>Nenhuma partida de mata-mata registrada.</p>";
                else:
                    // Ordenar fases na ordem cronológica de disputa do mata-mata
                    $faseOrder = [10 => 1, 9 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 8 => 7];
                    uksort($fasesKnockout, function($a, $b) use ($faseOrder) {
                        $orderA = $faseOrder[$a] ?? (100 + $a);
                        $orderB = $faseOrder[$b] ?? (100 + $b);
                        return $orderA - $orderB;
                    });

                    // Ordenar os jogos de cada fase pela chave/grupo (ou ID de criação) para manter o pareamento da chave
                    foreach ($fasesKnockout as $fId => &$partidasDaFase) {
                        usort($partidasDaFase, function($a, $b) {
                            $grpA = (int)($a['grupo'] ?? 0);
                            $grpB = (int)($b['grupo'] ?? 0);
                            if ($grpA > 0 && $grpB > 0 && $grpA !== $grpB) {
                                return $grpA - $grpB;
                            }
                            return ((int)$a['id']) - ((int)$b['id']);
                        });
                    }
                    unset($partidasDaFase);
                    // Determinar se há BYEs no chaveamento de mata-mata
                    $fasesKeysTmp = array_keys($fasesKnockout);
                    $primeiraFaseId = !empty($fasesKeysTmp) ? $fasesKeysTmp[0] : null;
                    $listaByesPrimeiraFase = [];
                    if ($tipoCompeticao == 1 && !empty($primeiraFaseId) && !empty($fasesKnockout[$primeiraFaseId])) {
                        // Coletar todos os times que estão jogando na primeira fase
                        $jogandoPrimeiraFaseIds = [];
                        $jogandoPrimeiraFaseNomes = [];
                        foreach ($fasesKnockout[$primeiraFaseId] as $p) {
                            if (!empty($p['timeA_id']) && (int)$p['timeA_id'] != 0) $jogandoPrimeiraFaseIds[(int)$p['timeA_id']] = true;
                            if (!empty($p['timeA_nome'])) $jogandoPrimeiraFaseNomes[trim($p['timeA_nome'])] = true;
                            if (!empty($p['timeB_id']) && (int)$p['timeB_id'] != 0) $jogandoPrimeiraFaseIds[(int)$p['timeB_id']] = true;
                            if (!empty($p['timeB_nome'])) $jogandoPrimeiraFaseNomes[trim($p['timeB_nome'])] = true;
                        }

                        // Comparar com todos os participantes/slots da competição
                        if (!empty($assignedSlotTeams)) {
                            foreach ($assignedSlotTeams as $sName => $cId) {
                                $cIdInt = (int)$cId;
                                $isNoJogo = false;
                                if ($cIdInt != 0 && isset($jogandoPrimeiraFaseIds[$cIdInt])) $isNoJogo = true;
                                if (isset($jogandoPrimeiraFaseNomes[$sName])) $isNoJogo = true;

                                if (!$isNoJogo) {
                                    $clubeObj = ($cIdInt != 0 && isset($clubes[$cIdInt])) ? $clubes[$cIdInt] : null;
                                    $nomeBye = $clubeObj ? $clubeObj['Nome'] : $sName;
                                    $escudoBye = $clubeObj ? ($clubeObj['Escudo'] ?? '0.png') : '0.png';

                                    $listaByesPrimeiraFase[] = [
                                        'id' => $cIdInt,
                                        'slot' => $sName,
                                        'nome' => $nomeBye,
                                        'escudo' => $escudoBye
                                    ];
                                }
                            }
                        } else if (!empty($clubes)) {
                            foreach ($clubes as $cId => $cObj) {
                                if (!isset($jogandoPrimeiraFaseIds[$cId])) {
                                    $listaByesPrimeiraFase[] = [
                                        'id' => (int)$cId,
                                        'slot' => $cObj['Nome'],
                                        'nome' => $cObj['Nome'],
                                        'escudo' => $cObj['Escudo'] ?? '0.png'
                                    ];
                                }
                            }
                        }
                        // Se já existem jogos na próxima fase, ordenar a lista de BYEs para bater exatamente com a ordem dos jogos criados
                        $proximaFaseIdCheck = [10 => 9, 9 => 3, 3 => 4, 4 => 5, 5 => 8][$primeiraFaseId] ?? null;
                        if ($proximaFaseIdCheck && !empty($fasesKnockout[$proximaFaseIdCheck])) {
                            $jogosProxFase = $fasesKnockout[$proximaFaseIdCheck];
                            $byeOrderMap = [];
                            foreach ($jogosProxFase as $idxJg => $jgProx) {
                                $tA_id = (int)$jgProx['timeA_id'];
                                $tA_nome = trim($jgProx['timeA_nome'] ?? '');
                                $tB_id = (int)$jgProx['timeB_id'];
                                $tB_nome = trim($jgProx['timeB_nome'] ?? '');
                                if ($tA_id != 0) $byeOrderMap['id_' . $tA_id] = $idxJg;
                                if ($tA_nome !== '') $byeOrderMap['name_' . $tA_nome] = $idxJg;
                                if ($tB_id != 0) $byeOrderMap['id_' . $tB_id] = $idxJg;
                                if ($tB_nome !== '') $byeOrderMap['name_' . $tB_nome] = $idxJg;
                            }
                            usort($listaByesPrimeiraFase, function($a, $b) use ($byeOrderMap, $assignedSlotTeams) {
                                $idA = isset($assignedSlotTeams[$a['slot']]) ? (int)$assignedSlotTeams[$a['slot']] : 0;
                                $idB = isset($assignedSlotTeams[$b['slot']]) ? (int)$assignedSlotTeams[$b['slot']] : 0;
                                $ordA = $byeOrderMap['id_' . $idA] ?? ($byeOrderMap['name_' . $a['nome']] ?? ($byeOrderMap['name_' . $a['slot']] ?? 999));
                                $ordB = $byeOrderMap['id_' . $idB] ?? ($byeOrderMap['name_' . $b['nome']] ?? ($byeOrderMap['name_' . $b['slot']] ?? 999));
                                return $ordA - $ordB;
                            });
                        }
                    }

                    $faseNamesMap = [
                        10 => "32-avos de Final",
                        9  => "16-avos de Final",
                        3  => "Oitavas de Final",
                        4  => ($tipoCompeticao === 3 ? "Semifinais de Conferência" : "Quartas de Final"),
                        5  => ($tipoCompeticao === 3 ? "Finais de Conferência" : "Semifinal"),
                        6  => "Decisão do 3º Lugar",
                        8  => ($tipoCompeticao === 3 ? "Grande Final" : "Final")
                    ];

                    $nextFaseMap = [
                        10 => 9,  // 32-avos -> 16-avos
                        9  => 3,  // 16-avos -> Oitavas
                        3  => 4,  // Oitavas -> Quartas
                        4  => 5,  // Quartas -> Semifinal
                        5  => 8   // Semifinal -> Final
                    ];

                    // Mapeamento dos confrontos da próxima fase para resolver destinos exatos
                    $mapDestinosFase1 = [];
                    $proximaFaseIdCheck = [10 => 9, 9 => 3, 3 => 4, 4 => 5, 5 => 8][$primeiraFaseId] ?? null;
                    if ($proximaFaseIdCheck && !empty($fasesKnockout[$proximaFaseIdCheck])) {
                        foreach ($fasesKnockout[$proximaFaseIdCheck] as $idxJgProx => $jgProx) {
                            $chaveDest = $idxJgProx + 1;
                            $tA_id = (int)$jgProx['timeA_id'];
                            $tA_nome = trim($jgProx['timeA_nome'] ?? '');
                            $tB_id = (int)$jgProx['timeB_id'];
                            $tB_nome = trim($jgProx['timeB_nome'] ?? '');
                            
                            $infoA = ['chave' => $chaveDest, 'adversario_id' => $tB_id, 'adversario_nome' => $tB_nome];
                            $infoB = ['chave' => $chaveDest, 'adversario_id' => $tA_id, 'adversario_nome' => $tA_nome];
                            
                            if ($tA_id != 0) $mapDestinosFase1['id_' . $tA_id] = $infoA;
                            if ($tA_nome !== '') $mapDestinosFase1['name_' . $tA_nome] = $infoA;
                            if ($tB_id != 0) $mapDestinosFase1['id_' . $tB_id] = $infoB;
                            if ($tB_nome !== '') $mapDestinosFase1['name_' . $tB_nome] = $infoB;
                        }
                    }

                    foreach ($fasesKnockout as $faseId => $partidasFase):
                        $nomeFase = $faseNamesMap[$faseId] ?? ("Fase " . $faseId);
                        $proximaFaseId = $nextFaseMap[$faseId] ?? null;
                        $nomeProx = $proximaFaseId ? ($faseNamesMap[$proximaFaseId] ?? ("Fase " . $proximaFaseId)) : null;
                ?>
                    <div class="bracket-phase">
                        <div style="display: flex; justify-content: space-between; align-items: baseline;">
                            <h3 class="bracket-phase-title"><?php echo $nomeFase; ?></h3>
                            <?php if ($nomeProx): ?>
                                <span style="font-size: 0.82rem; color: #64748b; font-weight: 500;">
                                    Vencedores avançam para as <strong><?php echo $nomeProx; ?></strong>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="bracket-matches-grid">
                            <?php 
                            // Na primeira fase, se existirem BYEs, exibi-los pareados com seu destino
                            $numTotalByes = count($listaByesPrimeiraFase);
                            if ($faseId == $primeiraFaseId && !empty($listaByesPrimeiraFase)):
                                foreach ($listaByesPrimeiraFase as $idxBye => $byeItem):
                                    $destChaveBye = $idxBye + 1;
                                    $labelDestinoBye = "➔ Enfrenta Vencedor na Chave #{$destChaveBye}";
                                    $idBye = (int)($byeItem['id'] ?? 0);
                                    $destInfo = null;
                                    if ($idBye != 0 && isset($mapDestinosFase1['id_' . $idBye])) {
                                        $destInfo = $mapDestinosFase1['id_' . $idBye];
                                    } elseif (!empty($byeItem['slot']) && isset($mapDestinosFase1['name_' . $byeItem['slot']])) {
                                        $destInfo = $mapDestinosFase1['name_' . $byeItem['slot']];
                                    } elseif (!empty($byeItem['nome']) && isset($mapDestinosFase1['name_' . $byeItem['nome']])) {
                                        $destInfo = $mapDestinosFase1['name_' . $byeItem['nome']];
                                    }
                                    if ($destInfo) {
                                        $destChaveBye = $destInfo['chave'];
                                        $advNome = !empty($destInfo['adversario_nome']) ? $destInfo['adversario_nome'] : ($destInfo['adversario_id'] != 0 && isset($clubes[$destInfo['adversario_id']]) ? $clubes[$destInfo['adversario_id']]['Nome'] : 'A definir');
                                        $labelDestinoBye = "➔ Chave #{$destChaveBye} (vs {$advNome})";
                                    }
                            ?>
                                <div class="bracket-bye-card">
                                    <div class="bracket-match-row">
                                        <span class="bracket-team">
                                            <img class="team-logo" src="/images/escudos/<?php echo $byeItem['escudo']; ?>" alt="" />
                                            <?php echo htmlspecialchars($byeItem['nome']); ?>
                                        </span>
                                        <span class="bracket-bye-badge">BYE</span>
                                    </div>
                                    <div class="bracket-match-info" style="color: #0284c7; font-weight: 600; display: flex; justify-content: space-between; align-items: center;">
                                        <span>BYE #<?php echo ($idxBye + 1); ?></span>
                                        <span style="font-size: 0.72rem; color: #0284c7; font-weight: 700;"><?php echo $labelDestinoBye; ?></span>
                                    </div>
                                </div>
                            <?php 
                                endforeach;
                            endif;
                            ?>

                            <?php 
                            foreach ($partidasFase as $idxMatch => $partida): 
                                $tA = $clubes[$partida['timeA_id']] ?? null;
                                $tB = $clubes[$partida['timeB_id']] ?? null;
                                $nomeTimeA = $tA['Nome'] ?? ($partida['timeA_nome'] ?? 'Indefinido');
                                $nomeTimeB = $tB['Nome'] ?? ($partida['timeB_nome'] ?? 'Indefinido');
                                
                                $dtMatch = !empty($partida['data']) ? strtotime($partida['data']) : time();
                                $temPenaltis = ($partida['status'] == 1 && $partida['timeA_penaltis'] !== null && $partida['timeB_penaltis'] !== null);
                                $durMatchSec = $temPenaltis ? (150 * 60) : (120 * 60);
                                $matchTerminou = (time() >= ($dtMatch + $durMatchSec));
                                $podeRevelar = ($partida['status'] == 1 && $matchTerminou);

                                $gA = $podeRevelar ? $partida['timeA_gols'] : '-';
                                $gB = $podeRevelar ? $partida['timeB_gols'] : '-';
                                
                                $pA = ($podeRevelar && $temPenaltis) ? (int)$partida['timeA_penaltis'] : null;
                                $pB = ($podeRevelar && $temPenaltis) ? (int)$partida['timeB_penaltis'] : null;

                                $winA = "";
                                $winB = "";
                                $vencedorId = 0;
                                $vencedorNome = null;
                                if ($podeRevelar) {
                                    if ($gA > $gB) {
                                        $winA = "winner";
                                        $vencedorId = (int)$partida['timeA_id'];
                                        $vencedorNome = $nomeTimeA;
                                    } elseif ($gB > $gA) {
                                        $winB = "winner";
                                        $vencedorId = (int)$partida['timeB_id'];
                                        $vencedorNome = $nomeTimeB;
                                    } elseif ($temPenaltis) {
                                        if ($pA > $pB) {
                                            $winA = "winner";
                                            $vencedorId = (int)$partida['timeA_id'];
                                            $vencedorNome = $nomeTimeA;
                                        } elseif ($pB > $pA) {
                                            $winB = "winner";
                                            $vencedorId = (int)$partida['timeB_id'];
                                            $vencedorNome = $nomeTimeB;
                                        }
                                    }
                                }

                                // Identificador do chaveamento e destino
                                $jogoNum = $idxMatch + 1;
                                $destChaveMatch = null;
                                if ($faseId == $primeiraFaseId && !empty($mapDestinosFase1)) {
                                    if ($vencedorId != 0 && isset($mapDestinosFase1['id_' . $vencedorId])) {
                                        $destChaveMatch = $mapDestinosFase1['id_' . $vencedorId]['chave'];
                                    } elseif ($vencedorNome && isset($mapDestinosFase1['name_' . $vencedorNome])) {
                                        $destChaveMatch = $mapDestinosFase1['name_' . $vencedorNome]['chave'];
                                    }
                                }

                                if ($destChaveMatch !== null) {
                                    $labelDestino = "➔ Chave #{$destChaveMatch}";
                                } elseif ($faseId == $primeiraFaseId && $numTotalByes > 0) {
                                    if ($idxMatch < $numTotalByes) {
                                        $chaveDestinoNum = $idxMatch + 1;
                                        $labelDestino = "➔ Enfrenta BYE #" . ($idxMatch + 1) . " (Chave #{$chaveDestinoNum})";
                                    } else {
                                        $offsetAfterByes = $idxMatch - $numTotalByes;
                                        $chaveDestinoNum = $numTotalByes + floor($offsetAfterByes / 2) + 1;
                                        $labelDestino = "➔ Chave #{$chaveDestinoNum}";
                                    }
                                } else {
                                    $chaveDestinoNum = floor($idxMatch / 2) + 1;
                                    $labelDestino = "➔ Chave #{$chaveDestinoNum}";
                                }
                            ?>
                                <div class="bracket-match-card">
                                    <div class="bracket-match-row <?php echo $winA; ?>">
                                        <span class="bracket-team">
                                            <img class="team-logo" src="/images/escudos/<?php echo $tA['Escudo'] ?? '0.png'; ?>" alt="" />
                                            <?php echo htmlspecialchars($nomeTimeA); ?>
                                        </span>
                                        <span class="bracket-score">
                                            <?php echo $gA; ?>
                                            <?php if ($temPenaltis): ?>
                                                <small style="font-size: 0.8rem; color: #38bdf8; font-weight: 700; margin-left: 2px;">(<?php echo $pA; ?>)</small>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="bracket-match-row <?php echo $winB; ?>">
                                        <span class="bracket-team">
                                            <img class="team-logo" src="/images/escudos/<?php echo $tB['Escudo'] ?? '0.png'; ?>" alt="" />
                                            <?php echo htmlspecialchars($nomeTimeB); ?>
                                        </span>
                                        <span class="bracket-score">
                                            <?php echo $gB; ?>
                                            <?php if ($temPenaltis): ?>
                                                <small style="font-size: 0.8rem; color: #38bdf8; font-weight: 700; margin-left: 2px;">(<?php echo $pB; ?>)</small>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="bracket-match-info" style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <?php
                                            $jogoLabelHtml = "Jogo #" . $jogoNum;
                                            if ($tipoCompeticao === 3) {
                                                $gChaveNum = intval($partida['grupo'] ?? 0);
                                                if ($faseId == 4) {
                                                    $cNameCard = ($gChaveNum <= 2) ? $configFormato['conferencias']['1']['nome'] : $configFormato['conferencias']['2']['nome'];
                                                    $jogoLabelHtml = htmlspecialchars($cNameCard) . " • Semi #" . (($gChaveNum % 2 === 1) ? 1 : 2);
                                                } elseif ($faseId == 5) {
                                                    $cNameCard = ($idxMatch === 0) ? $configFormato['conferencias']['1']['nome'] : $configFormato['conferencias']['2']['nome'];
                                                    $jogoLabelHtml = "Final " . htmlspecialchars($cNameCard);
                                                } elseif ($faseId == 8) {
                                                    $jogoLabelHtml = "Grande Final";
                                                }
                                            }
                                            ?>
                                            <span style="font-weight: 700; color: #0284c7;"><?php echo $jogoLabelHtml; ?></span>
                                            <?php if($podeRevelar && $temPenaltis): ?>
                                                <span style="color: #0284c7; font-weight: 600; font-size: 0.78rem;"> • Pên: <?php echo $pA . " × " . $pB; ?></span>
                                            <?php elseif(!empty($partida['data'])): ?>
                                                <span> • <?php echo date('d/m H:i', strtotime($partida['data'])); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if($nomeProx): ?>
                                            <span style="font-size: 0.72rem; color: #64748b; font-weight: 600;"><?php echo $labelDestino; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php 
                    endforeach; 
                endif; 
                ?>
            </div>
        </div>
        
        <!-- Conteúdo 3: Estatísticas de Jogadores -->
        <div class="tab-content" id="tab-jogadores">
            <div class="grid-stats-cards">
                <!-- Artilharia -->
                <div class="stats-subcard">
                    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(0,0,0,0.06); padding-bottom: 8px; margin-bottom: 1rem; flex-wrap: wrap; gap: 8px;">
                        <h3 class="stats-subcard-title" style="margin-bottom: 0; padding-bottom: 0; border-bottom: none;">
                            <span class="material-symbols-outlined" style="color: #fbbf24;">workspace_premium</span>
                            Artilharia
                        </h3>
                        <?php if ($totalArtilharia > 15): ?>
                            <button type="button" class="btn-subcard-export" id="btnToggleArtilharia" onclick="toggleArtilhariaCompleta()" style="cursor: pointer; width: auto !important; max-width: fit-content; background: rgba(2, 132, 199, 0.08); border-color: rgba(2, 132, 199, 0.2);" title="Alternar entre Top 15 e lista completa">
                                <span class="material-symbols-outlined" id="iconToggleArtilharia" style="font-size: 1rem;">unfold_more</span>
                                <span id="txtBtnArtilharia">Ver Todos (<?php echo $totalArtilharia; ?>)</span>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Gols</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($artilharia)): ?>
                                    <tr><td colspan="3">Nenhum gol registrado.</td></tr>
                                <?php else: foreach ($artilharia as $idx => $art): 
                                    $isExtraArt = ($idx >= 15);
                                ?>
                                    <tr class="<?php echo $isExtraArt ? 'row-artilharia-extra' : ''; ?>" style="<?php echo $isExtraArt ? 'display: none;' : ''; ?>">
                                        <td class="player-col"><?php echo htmlspecialchars($art['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $art['escudo'] ? $art['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($art['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td><span class="stats-count-badge"><?php echo $art['valor']; ?></span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Assistências -->
                <div class="stats-subcard">
                    <h3 class="stats-subcard-title">
                        <span class="material-symbols-outlined" style="color: #34d399;">volunteer_activism</span>
                        Assistências
                    </h3>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Assists</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($assistencias)): ?>
                                    <tr><td colspan="3">Nenhuma assistência registrada.</td></tr>
                                <?php else: foreach ($assistencias as $ass): ?>
                                    <tr>
                                        <td class="player-col"><?php echo htmlspecialchars($ass['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $ass['escudo'] ? $ass['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($ass['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td><span class="stats-count-badge" style="background:#34d399;"><?php echo $ass['valor']; ?></span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Melhores Médias / Notas -->
                <div class="stats-subcard">
                    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(0,0,0,0.06); padding-bottom: 8px; margin-bottom: 1rem; flex-wrap: wrap; gap: 8px;">
                        <h3 class="stats-subcard-title" style="margin-bottom: 0; padding-bottom: 0; border-bottom: none;">
                            <span class="material-symbols-outlined" style="color: #0284c7;">grade</span>
                            Melhores Médias (Notas)
                        </h3>
                        <a href="exportar_notas.php?id=<?php echo $idCompeticao; ?>" class="btn-subcard-export" title="Exportar todas as notas para planilha Excel">
                            <span class="material-symbols-outlined" style="font-size: 1rem;">download</span>
                            <span>Exportar Todas as Notas</span>
                        </a>
                    </div>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Partidas</th>
                                    <th>Média</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($topNotas)): ?>
                                    <tr><td colspan="4">Nenhuma nota registrada nesta competição.</td></tr>
                                <?php else: foreach ($topNotas as $not): ?>
                                    <tr>
                                        <td class="player-col"><?php echo htmlspecialchars($not['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $not['escudo'] ? $not['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($not['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td><?php echo $not['partidas']; ?></td>
                                        <td><span class="stats-count-badge" style="background:#0284c7;"><?php echo number_format($not['nota_media'], 2, ',', '.'); ?></span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Conteúdo 4: DM & Suspensões -->
        <div class="tab-content" id="tab-departamento">
            <div class="grid-stats-cards">
                <!-- Suspensões -->
                <div class="stats-subcard">
                    <h3 class="stats-subcard-title" style="color: #ef4444;">
                        <span class="material-symbols-outlined">gavel</span>
                        Suspensos
                    </h3>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($suspensos)): ?>
                                    <tr><td colspan="3">Nenhum jogador suspenso.</td></tr>
                                <?php else: foreach ($suspensos as $sus): ?>
                                    <tr>
                                        <td class="player-col"><?php echo htmlspecialchars($sus['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $sus['escudo'] ? $sus['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($sus['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td><span class="stats-badge suspenso">Suspenso</span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Departamento Médico -->
                <div class="stats-subcard">
                    <h3 class="stats-subcard-title" style="color: #d97706;">
                        <span class="material-symbols-outlined">medical_services</span>
                        Departamento Médico
                    </h3>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Retorno</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($lesionados)): ?>
                                    <tr><td colspan="3">Nenhum jogador lesionado.</td></tr>
                                <?php else: foreach ($lesionados as $les): ?>
                                    <tr>
                                        <td class="player-col"><?php echo htmlspecialchars($les['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $les['escudo'] ? $les['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($les['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td><span class="stats-badge lesionado"><?php echo $les['retorno']; ?></span></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Cartões Amarelos -->
                <div class="stats-subcard">
                    <h3 class="stats-subcard-title" style="color: #fbbf24;">
                        <span class="material-symbols-outlined">warning</span>
                        Cartões Amarelos
                    </h3>
                    <div class="stats-table-wrapper">
                        <table class="stats-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left;">Jogador</th>
                                    <th>Time</th>
                                    <th>Cartões</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($cartoesAmarelosAcumulados)): ?>
                                    <tr><td colspan="3">Nenhum cartão amarelo acumulado.</td></tr>
                                <?php else: foreach ($cartoesAmarelosAcumulados as $am): ?>
                                    <tr>
                                        <td class="player-col"><?php echo htmlspecialchars($am['nome']); ?></td>
                                        <td class="team-col">
                                            <div class="team-cell">
                                                <img class="team-logo" src="/images/escudos/<?php echo $am['escudo'] ? $am['escudo'] : '0.png'; ?>" alt="" />
                                                <span><?php echo htmlspecialchars($am['clube']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; justify-content: center; gap: 4px;">
                                                <?php for ($i = 0; $i < $am['amarelos']; $i++): ?>
                                                    <span style="display: inline-block; width: 10px; height: 14px; background: #fbbf24; border-radius: 2px; border: 1px solid rgba(0,0,0,0.2);"></span>
                                                <?php endfor; ?>
                                                <span style="font-size: 0.85rem; font-weight: 600; color: #475569; margin-left: 2px;">(<?php echo $am['amarelos']; ?>)</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div style="margin-top: 30px;">
            <a href="competitionstatus.php?id=<?php echo $idCompeticao; ?>" style="display: inline-block; padding: 10px 20px; background: rgba(0, 0, 0, 0.03); border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 8px; color: #475569; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;" onmouseover="this.style.background='rgba(0, 0, 0, 0.06)'" onmouseout="this.style.background='rgba(0, 0, 0, 0.03)'">
                ← Voltar para a Competição
            </a>
        </div>
    </div>
</main>

<script>
$(document).ready(function($){
    // Alternar abas principais
    $('.stats-tab-btn').on('click', function(){
        var tabId = $(this).data('tab');
        
        $('.stats-tab-btn').removeClass('active');
        $(this).addClass('active');
        
        $('.tab-content').removeClass('active');
        $('#' + tabId).addClass('active');
    });
    
    // Alternar sub-abas de grupos
    $(document).on('click', '.group-tab-btn', function(){
        var groupId = $(this).data('group');
        var $container = $(this).closest('#tab-classificacao');
        
        $container.find('.group-tab-btn').removeClass('active');
        $(this).addClass('active');
        
        $container.find('.group-content').removeClass('active');
        $container.find('#' + groupId).addClass('active');
    });

    // Alternar visualização da artilharia completa vs top 15
    window.toggleArtilhariaCompleta = function() {
        var $extraRows = $('.row-artilharia-extra');
        var $btnTxt = $('#txtBtnArtilharia');
        var $btnIcon = $('#iconToggleArtilharia');
        if (!$extraRows.length || !$btnTxt.length) return;

        var isHidden = $extraRows.first().is(':hidden');
        if (isHidden) {
            $extraRows.show();
            $btnTxt.text('Ver Top 15');
            $btnIcon.text('unfold_less');
        } else {
            $extraRows.hide();
            $btnTxt.text('Ver Todos (' + <?php echo (int)($totalArtilharia ?? 0); ?> + ')');
            $btnIcon.text('unfold_more');
        }
    };
});
</script>

<?php
} else {
    echo "Usuário, por favor refaça o login!";
}

include_once($_SERVER['DOCUMENT_ROOT']."/elements/footer.php");
?>
