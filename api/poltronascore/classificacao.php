<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

require_once isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' 
    ? $_SERVER['DOCUMENT_ROOT'] . '/config/database.php' 
    : dirname(__DIR__, 2) . '/config/database.php';

require_once isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' 
    ? $_SERVER['DOCUMENT_ROOT'] . '/objetos/clube_historico.php' 
    : dirname(__DIR__, 2) . '/objetos/clube_historico.php';

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn) {
        throw new Exception("Falha na conexão com o banco de dados MySQL.");
    }
    
    $compId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $compParam = trim($_GET['championship'] ?? '');
    
    if ($compId <= 0 && !empty($compParam)) {
        if (is_numeric($compParam)) {
            $compId = (int)$compParam;
        } else {
            $stmtFind = $conn->prepare("
                SELECT c.id 
                FROM competicao_lista c
                INNER JOIN jogos_clube j ON j.competicao_id = c.id
                WHERE c.nome = ? OR CONCAT(c.nome, ' ', c.ano) = ? OR c.nome LIKE ? OR CONCAT(c.nome, ' ', c.ano) LIKE ?
                ORDER BY 
                    CASE 
                        WHEN c.nome = ? OR CONCAT(c.nome, ' ', c.ano) = ? THEN 0
                        WHEN c.nome LIKE ? OR CONCAT(c.nome, ' ', c.ano) LIKE ? THEN 1
                        ELSE 2
                    END,
                    c.ano DESC, c.id DESC
                LIMIT 1
            ");
            $stmtFind->execute([
                $compParam,
                $compParam,
                "%$compParam%",
                "%$compParam%",
                $compParam,
                $compParam,
                "$compParam%",
                "$compParam%"
            ]);
            $compId = (int)$stmtFind->fetchColumn();
        }
    }
    
    if ($compId <= 0) {
        $stmtLatest = $conn->query("
            SELECT c.id 
            FROM competicao_lista c
            INNER JOIN jogos_clube j ON j.competicao_id = c.id
            GROUP BY c.id
            ORDER BY c.ano DESC, c.id DESC
            LIMIT 1
        ");
        $compId = (int)$stmtLatest->fetchColumn();
    }
    
    if ($compId <= 0) {
        echo json_encode([
            'success' => true,
            'competition_id' => 0,
            'championship' => '',
            'competition_type' => 0,
            'has_standings' => false,
            'has_bracket' => false,
            'has_groups' => false,
            'groups' => [],
            'standings' => [],
            'bracket' => [],
            'rounds' => []
        ]);
        exit;
    }
    
    // 1. Informações da competição
    $stmtComp = $conn->prepare("SELECT id, nome, ano, logo, tipo FROM competicao_lista WHERE id = ?");
    $stmtComp->execute([$compId]);
    $compInfo = $stmtComp->fetch(PDO::FETCH_ASSOC);
    
    $compDisplayName = $compInfo ? ($compInfo['nome'] . (!empty($compInfo['ano']) ? ' ' . $compInfo['ano'] : '')) : "Competição #$compId";
    $compTipo = isset($compInfo['tipo']) ? (int)$compInfo['tipo'] : 0; // 0 = Misto, 1 = Mata-mata, 2 = Pontos Corridos

    // 1.1. Obter opções de classificação, pontuação e zonas da tabela (competicao_opcoes)
    $tableZones = [];
    $ptsVitoria = 3;
    $ptsEmpate = 1;
    try {
        $stmtOpt = $conn->prepare("SELECT * FROM competicao_opcoes WHERE id_competicao = ? LIMIT 1");
        $stmtOpt->execute([$compId]);
        $optRow = $stmtOpt->fetch(PDO::FETCH_ASSOC);
        if ($optRow) {
            if (!empty($optRow['zonas_tabela'])) {
                $decoded = json_decode($optRow['zonas_tabela'], true);
                if (is_array($decoded)) {
                    $tableZones = $decoded;
                }
            }
            if (isset($optRow['pontos_vitoria']) && $optRow['pontos_vitoria'] !== '' && $optRow['pontos_vitoria'] !== null) {
                $ptsVitoria = max(0, min(20, (int)$optRow['pontos_vitoria']));
            }
            if (isset($optRow['pontos_empate']) && $optRow['pontos_empate'] !== '' && $optRow['pontos_empate'] !== null) {
                $ptsEmpate = max(0, min(20, (int)$optRow['pontos_empate']));
            }
        }
    } catch (\Throwable $e) {}
    
    // 2. Partidas da competição
    $stmtMatches = $conn->prepare("
        SELECT 
            j.id,
            j.timeA_id,
            j.timeA_nome,
            j.timeA_gols,
            j.timeB_id,
            j.timeB_nome,
            j.timeB_gols,
            j.timeA_penaltis,
            j.timeB_penaltis,
            j.data,
            j.fase,
            j.grupo,
            COALESCE(NULLIF(j.estadio_nome, ''), eDirect.Nome, eHome.Nome, '') as estadio_nome,
            j.status,
            j.simulador_interno
        FROM jogos_clube j
        LEFT JOIN clube cA ON cA.ID = j.timeA_id
        LEFT JOIN estadio eDirect ON eDirect.ID = j.estadio_id
        LEFT JOIN estadio eHome ON eHome.ID = cA.Estadio
        WHERE j.competicao_id = ?
        ORDER BY j.data ASC, j.id ASC
    ");
    $stmtMatches->execute([$compId]);
    $allMatches = $stmtMatches->fetchAll(PDO::FETCH_ASSOC);
    
    $simIntMatches = array_filter($allMatches, function($m) {
        return (int)($m['simulador_interno'] ?? 0) === 1;
    });
    $matches = !empty($simIntMatches) ? array_values($simIntMatches) : $allMatches;
    
    // 3. Escudos e nomes de clubes
    $teamIds = [];
    foreach ($matches as $m) {
        if (!empty($m['timeA_id']) && (int)$m['timeA_id'] != 0) $teamIds[(int)$m['timeA_id']] = true;
        if (!empty($m['timeB_id']) && (int)$m['timeB_id'] != 0) $teamIds[(int)$m['timeB_id']] = true;
    }
    
    $teamLogos = [];
    $teamNames = [];

    // 3.1. Carregar PRIMEIRO os clubes do MariaDB (portal principal)
    // No MariaDB estão os escudos e nomes oficiais mais atualizados dos clubes cadastrados no portal.
    $posTeamIds = [];
    foreach (array_keys($teamIds) as $tId) {
        if ($tId > 0) $posTeamIds[$tId] = true;
    }
    try {
        $stSlotsPre = $conn->prepare("SELECT id_time_portal FROM competicao_times WHERE id_competicao = ? AND id_time_portal > 0");
        $stSlotsPre->execute([$compId]);
        while ($rSlot = $stSlotsPre->fetch(PDO::FETCH_ASSOC)) {
            $posTeamIds[(int)$rSlot['id_time_portal']] = true;
        }
    } catch (\Throwable $e) {}

    if (!empty($posTeamIds)) {
        $posKeys = array_keys($posTeamIds);
        $placeholders = implode(',', array_fill(0, count($posKeys), '?'));
        try {
            $clubeHist = new ClubeHistorico($conn);
            $histMap = $clubeHist->carregarMapaPorClubes($posKeys);
            $compRefDate = '';
            if (!empty($optRow['data_inicial'])) {
                $compRefDate = substr((string)$optRow['data_inicial'], 0, 10);
            } else {
                foreach ($matches as $mItem) {
                    $mD = trim((string)($mItem['data'] ?? ''));
                    if ($mD !== '' && substr($mD, 0, 4) !== '0000') {
                        $mD = substr($mD, 0, 10);
                        if ($compRefDate === '' || $mD < $compRefDate) {
                            $compRefDate = $mD;
                        }
                    }
                }
            }
            if ($compRefDate === '') {
                $compRefDate = !empty($compInfo['ano']) ? ((int)$compInfo['ano'] . '-06-01') : date('Y-m-d');
            }

            $stmtTeams = $conn->prepare("SELECT ID as id, Nome as nome, TresLetras as sigla, Escudo as escudo FROM clube WHERE ID IN ($placeholders)");
            $stmtTeams->execute($posKeys);
            while ($t = $stmtTeams->fetch(PDO::FETCH_ASSOC)) {
                $tId = (int)$t['id'];
                $resolved = ClubeHistorico::resolverNoMapa($histMap, $tId, $compRefDate, $t['nome'], $t['escudo'] ?? '0.png', $t['sigla'] ?? '');
                $escRaw = $resolved['escudo'];
                $logoUrl = '';
                if (!empty($escRaw) && $escRaw !== '0.png' && $escRaw !== 'Imagens/EscudoPadrao.png') {
                    $escClean = str_replace(['../../images/escudos/', '../images/escudos/'], '', $escRaw);
                    $logoUrl = (strpos($escClean, 'http') === 0) ? $escClean : '/images/escudos/' . basename($escClean);
                }
                $teamLogos[$tId] = $logoUrl;
                $teamNames[$tId] = $resolved['nome'];
                $negId = -1 * abs($tId);
                $teamNames[$negId] = $resolved['nome'];
                $teamLogos[$negId] = $logoUrl;
            }
        } catch (\Throwable $e) {}
    }

    // 3.2. Carregar do SQLite da competição apenas clubes que NÃO existem no MariaDB (ex: times externos / YMT)
    // ou cujo escudo esteja vazio, evitando sobrescrever escudos reais com caches temporários (ex: cache_images/<md5>.png da engine Java)
    $db3File = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') 
        ? $_SERVER['DOCUMENT_ROOT'] . "/competicoes/databases/" . $compId . "-database.db3"
        : dirname(__DIR__, 2) . "/competicoes/databases/" . $compId . "-database.db3";
    if (file_exists($db3File)) {
        try {
            $sqliteConn = new PDO("sqlite:" . $db3File);
            $stSqlite = $sqliteConn->query("SELECT ID, Nome, TresLetras, Escudo FROM clube");
            if ($stSqlite) {
                while ($c = $stSqlite->fetch(PDO::FETCH_ASSOC)) {
                    $cId = (int)$c['ID'];
                    $posId = abs($cId);
                    $negId = -1 * $posId;
                    
                    // Se já temos esse clube do MariaDB com nome e escudo válido, manter a fonte canônica
                    if (!empty($teamNames[$posId]) && !empty($teamLogos[$posId])) {
                        continue;
                    }

                    $cNome = trim(html_entity_decode(html_entity_decode(stripslashes($c['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $logoUrl = '';
                    $rawEsc = trim($c['Escudo'] ?? '');
                    if (!empty($rawEsc) && $rawEsc !== '0.png' && $rawEsc !== 'Imagens/EscudoPadrao.png') {
                        if (strpos($rawEsc, 'http') === 0) {
                            $logoUrl = $rawEsc;
                        } elseif (strpos($rawEsc, 'cache_images/') === 0) {
                            $logoUrl = '/competicoes/hexacolor/' . $rawEsc;
                        } else {
                            $escClean = str_replace(['../../images/escudos/', '../images/escudos/'], '', $rawEsc);
                            $logoUrl = '/images/escudos/' . basename($escClean);
                        }
                    }
                    if ($cNome !== '') {
                        if (empty($teamNames[$cId])) $teamNames[$cId] = $cNome;
                        if (empty($teamLogos[$cId]) && $logoUrl !== '') $teamLogos[$cId] = $logoUrl;
                        if (empty($teamNames[$negId])) $teamNames[$negId] = $cNome;
                        if (empty($teamLogos[$negId]) && $logoUrl !== '') $teamLogos[$negId] = $logoUrl;
                        if (empty($teamNames[$posId])) $teamNames[$posId] = $cNome;
                        if (empty($teamLogos[$posId]) && $logoUrl !== '') $teamLogos[$posId] = $logoUrl;
                    }
                }
            }
        } catch (\Throwable $e) {}
    }
    
    $faseNamesMap = [
        10 => "32-avos de Final",
        9  => "16-avos de Final",
        1  => "Fase Preliminar",
        2  => "Fase de Grupos",
        3  => "Oitavas de Final",
        4  => "Quartas de Final",
        5  => "Semifinal",
        6  => "Decisão do 3º Lugar",
        7  => "Repescagem",
        8  => "Final"
    ];
    
    $groups = [];
    $teamForms = [];
    $bracketPhases = [];
    $rounds = [];

    // Inicializar grupos e times mapeados de competicao_times
    try {
        $stSlots = $conn->prepare("SELECT codigo_time, has_team, id_time_portal, slot FROM competicao_times WHERE id_competicao = ? ORDER BY codigo_time ASC");
        $stSlots->execute([$compId]);
        while ($rSlot = $stSlots->fetch(PDO::FETCH_ASSOC)) {
            $sName = trim($rSlot['slot'] ?? '');
            if ($sName === '') continue;
            $grpLetra = '';
            if (preg_match('/^([A-Za-z])/i', $sName, $mGrp)) {
                $grpLetra = strtoupper($mGrp[1]);
            }
            if ($grpLetra !== '') {
                $grpKey = 'Grupo ' . $grpLetra;
                if (!isset($groups[$grpKey])) {
                    $groups[$grpKey] = [];
                }
                $cId = 0;
                if (!empty($rSlot['id_time_portal']) && (int)$rSlot['id_time_portal'] > 0) {
                    $cId = (int)$rSlot['id_time_portal'];
                } elseif ($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1') {
                    $cId = -1 * abs((int)$rSlot['codigo_time']);
                }
                if ($cId != 0 && !isset($groups[$grpKey][$cId])) {
                    $tName = $teamNames[$cId] ?? ("Time " . abs($cId));
                    $tLogo = $teamLogos[$cId] ?? '';
                    $groups[$grpKey][$cId] = [
                        'id' => $cId,
                        'team' => $tName,
                        'logo' => $tLogo,
                        'played' => 0,
                        'won' => 0,
                        'drawn' => 0,
                        'lost' => 0,
                        'goals_for' => 0,
                        'goals_against' => 0,
                        'goal_diff' => 0,
                        'points' => 0,
                        'percentage' => 0,
                        'form' => []
                    ];
                }
            }
        }
    } catch (\Throwable $e) {}
    
    foreach ($matches as $m) {
        $idA = (int)$m['timeA_id'];
        $idB = (int)$m['timeB_id'];
        $nameA = !empty($teamNames[$idA]) ? $teamNames[$idA] : ($m['timeA_nome'] ?: ($idA != 0 ? "Time $idA" : "A definir"));
        $nameB = !empty($teamNames[$idB]) ? $teamNames[$idB] : ($m['timeB_nome'] ?: ($idB != 0 ? "Time $idB" : "A definir"));
        $logoA = $teamLogos[$idA] ?? '';
        $logoB = $teamLogos[$idB] ?? '';
        $faseInt = (int)$m['fase'];
        
        $grpKey = !empty($m['grupo']) ? 'Grupo ' . strtoupper(trim($m['grupo'])) : 'Geral';
        
        // Uma partida só é considerada encerrada se foi simulada (status=1) E seu horário real já passou/concluiu
        $matchTs = !empty($m['data']) ? strtotime($m['data']) : 0;
        $temPenaltis = ($m['timeA_penaltis'] !== null && $m['timeB_penaltis'] !== null);
        $durMatchSec = $temPenaltis ? (150 * 60) : (120 * 60);
        $hasPassed = ($matchTs > 0) ? (time() >= ($matchTs + $durMatchSec)) : ((int)$m['status'] === 1);
        $isFinished = ((int)$m['status'] === 1 && $hasPassed);
        $statusLabel = $isFinished ? 'previous' : 'next';
        
        $matchDateFormatted = !empty($m['data']) ? date('d/m/Y', strtotime($m['data'])) : '';
        $matchTimeFormatted = !empty($m['data']) ? date('H:i', strtotime($m['data'])) : '';
        
        $golsA = $isFinished ? (int)$m['timeA_gols'] : null;
        $golsB = $isFinished ? (int)$m['timeB_gols'] : null;
        $penA = ($m['timeA_penaltis'] !== null && $m['timeA_penaltis'] !== '') ? (int)$m['timeA_penaltis'] : null;
        $penB = ($m['timeB_penaltis'] !== null && $m['timeB_penaltis'] !== '') ? (int)$m['timeB_penaltis'] : null;
        
        // Determinar vencedor da partida
        $winner = null;
        if ($isFinished) {
            if ($golsA > $golsB) {
                $winner = 'home';
            } elseif ($golsB > $golsA) {
                $winner = 'away';
            } elseif ($penA !== null && $penB !== null) {
                if ($penA > $penB) $winner = 'home';
                elseif ($penB > $penA) $winner = 'away';
            }
        }
        
        $matchFormatted = [
            'id' => (int)$m['id'],
            'home_id' => $idA,
            'home_team' => $nameA,
            'home_logo' => $logoA,
            'home_score' => $golsA,
            'home_penalties' => $penA,
            'away_id' => $idB,
            'away_team' => $nameB,
            'away_logo' => $logoB,
            'away_score' => $golsB,
            'away_penalties' => $penB,
            'winner' => $winner,
            'match_date' => $matchDateFormatted,
            'match_time' => $matchTimeFormatted,
            'stadium' => $m['estadio_nome'] ?: '',
            'status' => $statusLabel
        ];
        
        $isGroupMatch = (!empty($m['grupo']) || $faseInt === 2 || ($compTipo === 2 && $faseInt <= 2));
        $isKnockoutMatch = ($faseInt > 2 || $faseInt === 10 || $faseInt === 9 || ($compTipo === 1 && empty($m['grupo']) && $faseInt !== 2));
        
        // 1. Processar Classificação (fase de grupos ou pontos corridos)
        if ($isGroupMatch) {
            if (!isset($groups[$grpKey])) {
                $groups[$grpKey] = [];
            }
            if ($idA != 0 && !isset($groups[$grpKey][$idA])) {
                $groups[$grpKey][$idA] = [
                    'id' => $idA,
                    'team' => $nameA,
                    'logo' => $logoA,
                    'played' => 0,
                    'won' => 0,
                    'drawn' => 0,
                    'lost' => 0,
                    'goals_for' => 0,
                    'goals_against' => 0,
                    'goal_diff' => 0,
                    'points' => 0,
                    'percentage' => 0,
                    'form' => []
                ];
            }
            if ($idB != 0 && !isset($groups[$grpKey][$idB])) {
                $groups[$grpKey][$idB] = [
                    'id' => $idB,
                    'team' => $nameB,
                    'logo' => $logoB,
                    'played' => 0,
                    'won' => 0,
                    'drawn' => 0,
                    'lost' => 0,
                    'goals_for' => 0,
                    'goals_against' => 0,
                    'goal_diff' => 0,
                    'points' => 0,
                    'percentage' => 0,
                    'form' => []
                ];
            }
            
            if ($isFinished && $idA != 0 && $idB != 0) {
                $groups[$grpKey][$idA]['played']++;
                $groups[$grpKey][$idB]['played']++;
                $groups[$grpKey][$idA]['goals_for'] += $golsA;
                $groups[$grpKey][$idA]['goals_against'] += $golsB;
                $groups[$grpKey][$idB]['goals_for'] += $golsB;
                $groups[$grpKey][$idB]['goals_against'] += $golsA;
                
                if ($golsA > $golsB) {
                    $groups[$grpKey][$idA]['won']++;
                    $groups[$grpKey][$idA]['points'] += $ptsVitoria;
                    $groups[$grpKey][$idB]['lost']++;
                    $teamForms[$idA][] = ['result' => 'V', 'opponent' => $nameB, 'score' => "$golsA-$golsB"];
                    $teamForms[$idB][] = ['result' => 'D', 'opponent' => $nameA, 'score' => "$golsB-$golsA"];
                } elseif ($golsA < $golsB) {
                    $groups[$grpKey][$idB]['won']++;
                    $groups[$grpKey][$idB]['points'] += $ptsVitoria;
                    $groups[$grpKey][$idA]['lost']++;
                    $teamForms[$idA][] = ['result' => 'D', 'opponent' => $nameB, 'score' => "$golsA-$golsB"];
                    $teamForms[$idB][] = ['result' => 'V', 'opponent' => $nameA, 'score' => "$golsB-$golsA"];
                } else {
                    $groups[$grpKey][$idA]['drawn']++;
                    $groups[$grpKey][$idA]['points'] += $ptsEmpate;
                    $groups[$grpKey][$idB]['drawn']++;
                    $groups[$grpKey][$idB]['points'] += $ptsEmpate;
                    $teamForms[$idA][] = ['result' => 'E', 'opponent' => $nameB, 'score' => "$golsA-$golsB"];
                    $teamForms[$idB][] = ['result' => 'E', 'opponent' => $nameA, 'score' => "$golsB-$golsA"];
                }
            }
        }
        
        // 2. Processar Mata-Mata / Chaveamento
        if ($isKnockoutMatch) {
            $bracketPhases[$faseInt][] = $matchFormatted;
        }
        
        // 3. Processar Rodadas & Jogos
        $faseTitle = $faseNamesMap[$faseInt] ?? ('Fase ' . $faseInt);
        if (!empty($m['grupo'])) {
            $faseTitle .= ' - Grupo ' . strtoupper(trim($m['grupo']));
        }
        $rounds[$faseTitle][] = $matchFormatted;
    }
    
    // Processar e ordenar cada grupo da classificação
    $sortedGroups = [];
    foreach ($groups as $grpName => $teamsList) {
        foreach ($teamsList as $tId => &$teamData) {
            $teamData['goal_diff'] = $teamData['goals_for'] - $teamData['goals_against'];
            $maxPts = $teamData['played'] * $ptsVitoria;
            $teamData['percentage'] = $maxPts > 0 ? round(($teamData['points'] / $maxPts) * 100, 1) : 0;
            $fList = $teamForms[$tId] ?? [];
            $teamData['form'] = array_slice($fList, -5);
        }
        unset($teamData);
        
        $tableArr = array_values($teamsList);
        usort($tableArr, function($a, $b) {
            if ($a['points'] !== $b['points']) return $b['points'] <=> $a['points'];
            if ($a['won'] !== $b['won']) return $b['won'] <=> $a['won'];
            if ($a['goal_diff'] !== $b['goal_diff']) return $b['goal_diff'] <=> $a['goal_diff'];
            if ($a['goals_for'] !== $b['goals_for']) return $b['goals_for'] <=> $a['goals_for'];
            return strcmp($a['team'], $b['team']);
        });
        
        foreach ($tableArr as $idx => &$row) {
            $row['position'] = $idx + 1;
        }
        unset($row);
        
        $sortedGroups[$grpName] = $tableArr;
    }
    ksort($sortedGroups);
    
    $flatStandings = isset($sortedGroups['Geral']) ? $sortedGroups['Geral'] : (count($sortedGroups) === 1 ? reset($sortedGroups) : []);
    
    // Ordenar fases do chaveamento de mata-mata na ordem cronológica de disputa
    $faseChronologicalOrder = [10 => 1, 9 => 2, 1 => 3, 3 => 4, 4 => 5, 5 => 6, 6 => 7, 7 => 8, 8 => 9];
    uksort($bracketPhases, function($a, $b) use ($faseChronologicalOrder) {
        $oa = $faseChronologicalOrder[$a] ?? (100 + $a);
        $ob = $faseChronologicalOrder[$b] ?? (100 + $b);
        return $oa - $ob;
    });
    
    $structuredBracket = [];
    foreach ($bracketPhases as $fId => $fMatches) {
        $structuredBracket[] = [
            'phase_id' => $fId,
            'phase_name' => $faseNamesMap[$fId] ?? ("Fase " . $fId),
            'matches' => $fMatches
        ];
    }
    
    // Determinar quais abas devem ser exibidas
    $hasStandings = !empty($sortedGroups);
    $hasBracket = !empty($structuredBracket);
    
    echo json_encode([
        'success' => true,
        'competition_id' => $compId,
        'championship' => $compDisplayName,
        'competition_type' => $compTipo,
        'has_standings' => $hasStandings,
        'has_bracket' => $hasBracket,
        'has_groups' => count($sortedGroups) > 1 || (count($sortedGroups) === 1 && !isset($sortedGroups['Geral'])),
        'groups' => $sortedGroups,
        'standings' => $flatStandings,
        'table_zones' => $tableZones,
        'bracket' => $structuredBracket,
        'rounds' => $rounds
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
