<?php
/**
 * Helper de Sanitização e Validação Pré-Simulação para a Engine Hexacolor YMT
 * Garante que formações, posições, desfalques e elencos estejam 100% íntegros
 * antes da execução da engine Java legada/fixa, prevenindo IllegalArgumentException (bound must be positive)
 * e crashes por falta de marcadores/posições válidas.
 */

if (!function_exists('sanitizarNomePastaCompeticao')) {
    function sanitizarNomePastaCompeticao($nomeComposto) {
        $nome = html_entity_decode((string)$nomeComposto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $nome = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $nome);
        $nome = preg_replace('/\s+/', ' ', $nome);
        return trim($nome);
    }
}

if (!function_exists('normalizarPosicaoHexacolor')) {
    function normalizarPosicaoHexacolor($pos, $slotIndex = 2) {
        $pos = strtoupper(trim((string)$pos));
        $map = [
            'G' => 'G', 'GOL' => 'G', 'GK' => 'G', 'GOALKEEPER' => 'G',
            'Z' => 'Z', 'ZAG' => 'Z', 'CB' => 'Z', 'DF' => 'Z', 'DC' => 'Z', 'DEF' => 'Z',
            'LD' => 'LD', 'LAT_DIR' => 'LD', 'RB' => 'LD', 'DR' => 'LD',
            'LE' => 'LE', 'LAT_ESQ' => 'LE', 'LB' => 'LE', 'DL' => 'LE',
            'V' => 'V', 'VOL' => 'V', 'DM' => 'V', 'DMC' => 'V',
            'MC' => 'MC', 'MEI' => 'MC', 'CM' => 'MC', 'MF' => 'MC', 'M' => 'MC',
            'MD' => 'MD', 'MEI_DIR' => 'MD', 'RM' => 'MD', 'MR' => 'MD',
            'ME' => 'ME', 'MEI_ESQ' => 'ME', 'LM' => 'ME', 'ML' => 'ME',
            'AD' => 'AD', 'ALA_DIR' => 'AD', 'RWB' => 'AD',
            'AE' => 'AE', 'ALA_ESQ' => 'AE', 'LWB' => 'AE',
            'MA' => 'MA', 'MEI_ATQ' => 'MA', 'AM' => 'MA', 'AMC' => 'MA', 'CAM' => 'MA',
            'PD' => 'PD', 'PON_DIR' => 'PD', 'RW' => 'PD', 'AMR' => 'PD',
            'PE' => 'PE', 'PON_ESQ' => 'PE', 'LW' => 'PE', 'AML' => 'PE',
            'AM' => 'Am', 'Am' => 'Am', 'ATA' => 'Am', 'AT' => 'Am', 'ST' => 'Am', 'CF' => 'Am', 'FW' => 'Am', 'CA' => 'Am',
            'AA' => 'Aa', 'Aa' => 'Aa', 'CENTROAVANTE' => 'Aa', 'SA' => 'Aa'
        ];

        if (isset($map[$pos])) {
            return $map[$pos];
        }

        // Fallback baseado no slot do jogador (1 a 11)
        if ($slotIndex === 1) return 'G';
        if ($slotIndex <= 5) return 'Z';
        if ($slotIndex <= 8) return 'MC';
        return 'Am';
    }
}

if (!function_exists('obterJogadoresClubeSQLite')) {
    function obterJogadoresClubeSQLite($ldb, $clubeId) {
        $clubeId = (int)$clubeId;
        if (!$ldb || $clubeId === 0) return [];

        $elIds = [];
        try {
            // 1. Tentar ler do elenco
            $stmtEl = $ldb->prepare("SELECT * FROM elenco WHERE Clube = :clube LIMIT 1");
            $stmtEl->bindValue(':clube', $clubeId, PDO::PARAM_INT);
            $stmtEl->execute();
            $elRow = $stmtEl->fetch(PDO::FETCH_ASSOC);
            if ($elRow) {
                for ($i = 1; $i <= 23; $i++) {
                    if (!empty($elRow['Jogador' . $i])) {
                        $elIds[] = (int)$elRow['Jogador' . $i];
                    }
                }
            }

            // 2. Se o elenco estiver vazio ou tiver menos de 11 jogadores:
            if (count($elIds) < 11) {
                // Se for time YMT (ID negativo), os jogadores foram gerados na faixa de IDs: $clubeId * 1000 - key
                if ($clubeId < 0) {
                    $maxIdYmt = $clubeId * 1000;
                    $minIdYmt = ($clubeId * 1000) - 100;
                    $stmtYmt = $ldb->prepare("SELECT ID FROM jogador WHERE ID <= :maxId AND ID >= :minId ORDER BY ID DESC");
                    $stmtYmt->bindValue(':maxId', $maxIdYmt, PDO::PARAM_INT);
                    $stmtYmt->bindValue(':minId', $minIdYmt, PDO::PARAM_INT);
                    $stmtYmt->execute();
                    while ($jYmtId = $stmtYmt->fetchColumn()) {
                        $valId = (int)$jYmtId;
                        if (!in_array($valId, $elIds)) {
                            $elIds[] = $valId;
                        }
                    }
                }
            }

            // 3. Se ainda assim não tiver jogadores suficientes, buscar jogadores no banco
            if (count($elIds) < 11) {
                $stmtAll = $ldb->query("SELECT ID FROM jogador ORDER BY Nivel DESC LIMIT 25");
                if ($stmtAll) {
                    while ($jAllId = $stmtAll->fetchColumn()) {
                        $valId = (int)$jAllId;
                        if (!in_array($valId, $elIds)) {
                            $elIds[] = $valId;
                        }
                        if (count($elIds) >= 23) break;
                    }
                }
            }

            if (empty($elIds)) return [];

            // 4. Buscar detalhes dos jogadores e suas posições
            $inIds = implode(',', array_unique(array_filter($elIds)));
            if (empty($inIds)) return [];

            $temSuspenso = false;
            $temLesionado = false;
            try {
                $stmtCols = $ldb->query("PRAGMA table_info(jogador)");
                if ($stmtCols) {
                    while ($col = $stmtCols->fetch(PDO::FETCH_ASSOC)) {
                        $colName = $col['name'] ?? '';
                        if (strcasecmp($colName, 'Suspenso') === 0) $temSuspenso = true;
                        if (strcasecmp($colName, 'Lesionado') === 0) $temLesionado = true;
                    }
                }
            } catch (\Throwable $e) {}

            $colSuspenso = $temSuspenso ? "COALESCE(j.Suspenso, 0) as Suspenso" : "0 as Suspenso";
            $colLesionado = $temLesionado ? "COALESCE(j.Lesionado, 0) as Lesionado" : "0 as Lesionado";

            $query = "SELECT j.ID, j.Nome, j.Nivel, 
                             {$colSuspenso}, 
                             {$colLesionado},
                             pj.G, pj.LD, pj.LE, pj.Z, pj.AD, pj.AE, pj.V, pj.MD, pj.ME, pj.MC, pj.PD, pj.PE, pj.MA, pj.Am, pj.Aa
                      FROM jogador j
                      LEFT JOIN posicaojogador pj ON j.ID = pj.Jogador
                      WHERE j.ID IN ($inIds)";
            $stmt = $ldb->query($query);
            $jogadores = [];
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $jId = (int)$row['ID'];
                    
                    // Determinar posição primária
                    $pos = 'MC';
                    if (!empty($row['G']) && (int)$row['G'] === 1) {
                        $pos = 'G';
                    } else {
                        $posicoesOrdem = ['Z', 'LD', 'LE', 'V', 'MC', 'MD', 'ME', 'MA', 'PD', 'PE', 'Am', 'Aa', 'AD', 'AE'];
                        foreach ($posicoesOrdem as $pCheck) {
                            if (!empty($row[$pCheck]) && (int)$row[$pCheck] === 1) {
                                $pos = $pCheck;
                                break;
                            }
                        }
                    }
                    
                    // Fallback para goleiro se estiver na tabela atributosgoleiro
                    if ($pos !== 'G') {
                        $stmtGk = $ldb->prepare("SELECT 1 FROM atributosgoleiro WHERE Goleiro = :id LIMIT 1");
                        $stmtGk->bindValue(':id', $jId, PDO::PARAM_INT);
                        $stmtGk->execute();
                        if ($stmtGk->fetch()) {
                            $pos = 'G';
                        }
                    }

                    $row['Pos'] = $pos;
                    $jogadores[$jId] = $row;
                }
            }

            return $jogadores;
        } catch (\Throwable $e) {
            error_log("Erro em obterJogadoresClubeSQLite para o clube #{$clubeId}: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('garantirTecnicoValidoSQLite')) {
    function garantirTecnicoValidoSQLite($ldb, $clubeId, $tecnicoPreferidoId = 0, $db = null) {
        $clubeId = (int)$clubeId;
        $tecnicoPreferidoId = (int)$tecnicoPreferidoId;
        if (!$ldb || $clubeId === 0) return $tecnicoPreferidoId;

        $normalizarParametrosTecnico = function($tecRow) use ($ldb) {
            $id = (int)$tecRow['ID'];
            $niv = isset($tecRow['Nivel']) ? (int)$tecRow['Nivel'] : 5;
            $men = isset($tecRow['Mentalidade']) ? (int)$tecRow['Mentalidade'] : 3;
            $est = isset($tecRow['Estilo']) ? (int)$tecRow['Estilo'] : 3;

            $nivOk = ($niv >= 1 && $niv <= 10) ? $niv : max(1, min(10, $niv ?: 5));
            $menOk = ($men >= 1 && $men <= 5) ? $men : 3;
            $estOk = ($est >= 1 && $est <= 5) ? $est : 3;

            if ($nivOk !== $niv || $menOk !== $men || $estOk !== $est) {
                $stmtUp = $ldb->prepare("UPDATE tecnico SET Nivel = :niv, Mentalidade = :men, Estilo = :est WHERE ID = :id");
                $stmtUp->bindValue(':niv', $nivOk, PDO::PARAM_INT);
                $stmtUp->bindValue(':men', $menOk, PDO::PARAM_INT);
                $stmtUp->bindValue(':est', $estOk, PDO::PARAM_INT);
                $stmtUp->bindValue(':id', $id, PDO::PARAM_INT);
                $stmtUp->execute();
            }
            return $id;
        };

        try {
            // 1. Verificar o ID preferido (vindo de elenco.Tecnico) no SQLite
            if ($tecnicoPreferidoId !== 0) {
                $stmtTec = $ldb->prepare("SELECT ID, Nivel, Mentalidade, Estilo FROM tecnico WHERE ID = :id LIMIT 1");
                $stmtTec->bindValue(':id', $tecnicoPreferidoId, PDO::PARAM_INT);
                $stmtTec->execute();
                if ($rTec = $stmtTec->fetch(PDO::FETCH_ASSOC)) {
                    return $normalizarParametrosTecnico($rTec);
                }
            }

            // 2. Verificar se o técnico está cadastrado no SQLite com o ID do próprio clube (padrão YMT)
            $stmtTecC = $ldb->prepare("SELECT ID, Nivel, Mentalidade, Estilo FROM tecnico WHERE ID = :id LIMIT 1");
            $stmtTecC->bindValue(':id', $clubeId, PDO::PARAM_INT);
            $stmtTecC->execute();
            if ($rTecC = $stmtTecC->fetch(PDO::FETCH_ASSOC)) {
                return $normalizarParametrosTecnico($rTecC);
            }

            // 3. Se for clube do portal e tivermos conexão com o MariaDB ($db), sincronizar o técnico oficial do clube/seleção
            if ($db && $clubeId > 0) {
                $sqlPortalTec = "SELECT a.ID, CONCAT(a.Nome, IF(p.sigla IS NOT NULL, CONCAT(' [', p.sigla, ']'), '')) as Nome,
                                        IFNULL(FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365), 45) as Idade,
                                        a.Nivel, a.Mentalidade, a.Estilo
                                 FROM contratos_tecnico c
                                 INNER JOIN tecnico a ON c.tecnico = a.ID
                                 LEFT JOIN paises p ON a.Pais = p.id
                                 WHERE c.clube = :clube
                                 ORDER BY c.tipoContrato ASC
                                 LIMIT 1";
                $stmtPT = $db->prepare($sqlPortalTec);
                $stmtPT->bindValue(':clube', $clubeId, PDO::PARAM_INT);
                $stmtPT->execute();
                $rPT = $stmtPT->fetch(PDO::FETCH_ASSOC);

                if (!$rPT && $tecnicoPreferidoId > 0) {
                    $sqlById = "SELECT a.ID, CONCAT(a.Nome, IF(p.sigla IS NOT NULL, CONCAT(' [', p.sigla, ']'), '')) as Nome,
                                       IFNULL(FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365), 45) as Idade,
                                       a.Nivel, a.Mentalidade, a.Estilo
                                FROM tecnico a
                                LEFT JOIN paises p ON a.Pais = p.id
                                WHERE a.ID = :idTec
                                LIMIT 1";
                    $stmtById = $db->prepare($sqlById);
                    $stmtById->bindValue(':idTec', $tecnicoPreferidoId, PDO::PARAM_INT);
                    $stmtById->execute();
                    $rPT = $stmtById->fetch(PDO::FETCH_ASSOC);
                }

                if ($rPT) {
                    $idReal = (int)$rPT['ID'];
                    $nomeReal = html_entity_decode((string)($rPT['Nome'] ?? 'Técnico'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $idadeReal = max(18, min(90, (int)($rPT['Idade'] ?? 45)));
                    $nivReal = (int)($rPT['Nivel'] ?? 5);
                    if ($nivReal < 1 || $nivReal > 10) $nivReal = 5;
                    $menReal = (int)($rPT['Mentalidade'] ?? 3);
                    if ($menReal < 1 || $menReal > 5) $menReal = 3;
                    $estReal = (int)($rPT['Estilo'] ?? 3);
                    if ($estReal < 1 || $estReal > 5) $estReal = 3;

                    $stmtInsT = $ldb->prepare("INSERT OR REPLACE INTO tecnico (ID, Nome, Idade, Nivel, Mentalidade, Estilo) VALUES (:id, :nome, :idade, :niv, :men, :est)");
                    $stmtInsT->bindValue(':id', $idReal, PDO::PARAM_INT);
                    $stmtInsT->bindValue(':nome', $nomeReal, PDO::PARAM_STR);
                    $stmtInsT->bindValue(':idade', $idadeReal, PDO::PARAM_INT);
                    $stmtInsT->bindValue(':niv', $nivReal, PDO::PARAM_INT);
                    $stmtInsT->bindValue(':men', $menReal, PDO::PARAM_INT);
                    $stmtInsT->bindValue(':est', $estReal, PDO::PARAM_INT);
                    $stmtInsT->execute();

                    return $idReal;
                }
            }
        } catch (\Throwable $e) {
            error_log("Erro em garantirTecnicoValidoSQLite para o clube #{$clubeId}: " . $e->getMessage());
        }

        return ($tecnicoPreferidoId !== 0) ? $tecnicoPreferidoId : $clubeId;
    }
}

if (!function_exists('garantirIntegridadeJogadorSQLite')) {
    function garantirIntegridadeJogadorSQLite($ldb, $jogadorId) {
        $jogadorId = (int)$jogadorId;
        if (!$ldb || $jogadorId === 0) return false;

        try {
            $stmtJ = $ldb->prepare("SELECT ID FROM jogador WHERE ID = :id LIMIT 1");
            $stmtJ->bindValue(':id', $jogadorId, PDO::PARAM_INT);
            $stmtJ->execute();
            return (bool)$stmtJ->fetch();
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('garantirTitularesNoElencoSQLite')) {
    function garantirTitularesNoElencoSQLite($ldb, $clubeId, array $titulares, $db = null) {
        $clubeId = (int)$clubeId;
        if (!$ldb || $clubeId === 0) return;

        try {
            $stmtEl = $ldb->prepare("SELECT * FROM elenco WHERE Clube = :clube LIMIT 1");
            $stmtEl->bindValue(':clube', $clubeId, PDO::PARAM_INT);
            $stmtEl->execute();
            $elRow = $stmtEl->fetch(PDO::FETCH_ASSOC);

            $tecnicoPreferido = $elRow ? (int)($elRow['Tecnico'] ?? 0) : 0;
            $tecnicoValidoId = garantirTecnicoValidoSQLite($ldb, $clubeId, $tecnicoPreferido, $db);

            $elPlayers = [];
            if ($elRow) {
                for ($i = 1; $i <= 23; $i++) {
                    $pid = (int)($elRow['Jogador' . $i] ?? 0);
                    if ($pid !== 0 && !in_array($pid, $elPlayers)) {
                        if (garantirIntegridadeJogadorSQLite($ldb, $pid)) {
                            $elPlayers[] = $pid;
                        }
                    }
                }
            }

            // Inserir os titulares no topo do elenco se faltar algum
            $titularesValues = array_values($titulares);
            foreach ($titularesValues as $tId) {
                $tId = (int)$tId;
                if ($tId !== 0 && !in_array($tId, $elPlayers)) {
                    if (garantirIntegridadeJogadorSQLite($ldb, $tId)) {
                        array_unshift($elPlayers, $tId);
                    }
                }
            }

            // Preencher até 23 slots se necessário
            while (count($elPlayers) < 23) {
                $elPlayers[] = 0;
            }
            $elPlayers = array_slice($elPlayers, 0, 23);

            $sqlEl = "INSERT OR REPLACE INTO elenco (
                Clube, Jogador1, Jogador2, Jogador3, Jogador4, Jogador5, Jogador6, Jogador7, Jogador8, Jogador9, Jogador10, 
                Jogador11, Jogador12, Jogador13, Jogador14, Jogador15, Jogador16, Jogador17, Jogador18, Jogador19, Jogador20, 
                Jogador21, Jogador22, Jogador23, Tecnico
            ) VALUES (
                :clube, :j1, :j2, :j3, :j4, :j5, :j6, :j7, :j8, :j9, :j10,
                :j11, :j12, :j13, :j14, :j15, :j16, :j17, :j18, :j19, :j20,
                :j21, :j22, :j23, :tecnico
            )";
            $stmtInsEl = $ldb->prepare($sqlEl);
            $stmtInsEl->bindValue(':clube', $clubeId, PDO::PARAM_INT);
            for ($k = 1; $k <= 23; $k++) {
                $stmtInsEl->bindValue(':j' . $k, $elPlayers[$k - 1], PDO::PARAM_INT);
            }
            $stmtInsEl->bindValue(':tecnico', $tecnicoValidoId, PDO::PARAM_INT);
            $stmtInsEl->execute();
        } catch (\Throwable $e) {
            error_log("Erro em garantirTitularesNoElencoSQLite para o clube #{$clubeId}: " . $e->getMessage());
        }
    }
}

if (!function_exists('sanitizarEscalacaoPreSimulacao')) {
    function sanitizarEscalacaoPreSimulacao($ldb, $clubeId, $desfalquesIds = [], $db = null) {
        $clubeId = (int)$clubeId;
        if (!$ldb || $clubeId === 0) return;

        try {
            $jogadoresClube = obterJogadoresClubeSQLite($ldb, $clubeId);

            // Mapear jogadores disponíveis por ID (descartando os que estão em desfalques apenas se precisarmos preencher slot vazio/inexistente)
            $disponiveis = [];
            $goleiros = [];
            $jogadoresLinha = [];

            foreach ($jogadoresClube as $j) {
                $jId = (int)$j['ID'];
                if (in_array($jId, $desfalquesIds)) continue;
                if (!empty($j['Suspenso']) || !empty($j['Lesionado'])) continue;

                $disponiveis[$jId] = $j;
                $posNorm = normalizarPosicaoHexacolor($j['Pos'] ?? '', 2);
                if ($posNorm === 'G') {
                    $goleiros[$jId] = $j;
                } else {
                    $jogadoresLinha[$jId] = $j;
                }
            }

            // 2. Ler escalação atual
            $stmtEsc = $ldb->prepare("SELECT * FROM escalacao WHERE Clube = :clube LIMIT 1");
            $stmtEsc->bindValue(':clube', $clubeId, PDO::PARAM_INT);
            $stmtEsc->execute();
            $esc = $stmtEsc->fetch(PDO::FETCH_ASSOC);

            if (!$esc || empty($esc['Jogador1'])) {
                return;
            }

            // Se todos os 11 titulares existem no banco e não há IDs zerados ou duplicados,
            // manter a escalação 100% intacta! Caso haja desfalques (suspensos/lesionados) que
            // não foram substituídos manualmente pelo técnico, o próprio motor HexacolorYMTv2.jar
            // fará a substituição inteligente via outTeam1 / outTeam2 (chooseStartingTeam).
            $precisaAjuste = false;
            $vistos = [];
            for ($i = 1; $i <= 11; $i++) {
                $jId = (int)($esc['Jogador' . $i] ?? 0);
                if ($jId === 0 || isset($vistos[$jId]) || !garantirIntegridadeJogadorSQLite($ldb, $jId)) {
                    $precisaAjuste = true;
                    break;
                }
                $vistos[$jId] = true;
            }

            if (!$precisaAjuste) {
                $titularesExistentes = [];
                for ($i = 1; $i <= 11; $i++) {
                    $titularesExistentes[$i] = (int)$esc['Jogador' . $i];
                }
                garantirTitularesNoElencoSQLite($ldb, $clubeId, $titularesExistentes, $db);
                return;
            }

            // 3. Apenas se houver slot corrompido (ID 0, jogador inexistente no SQLite ou duplicado):
            // preserva todos os titulares válidos (inclusive desfalcados, para o Hexacolor substituir)
            // e preenche somente os slots inválidos.
            $titularesEscolhidos = [];
            $posicoesFinais = [];

            // Primeiro passe: reservar todos os jogadores válidos já escalados para não duplicá-los
            $jaEscalados = [];
            for ($i = 1; $i <= 11; $i++) {
                $jId = (int)($esc['Jogador' . $i] ?? 0);
                if ($jId !== 0 && !isset($jaEscalados[$jId]) && garantirIntegridadeJogadorSQLite($ldb, $jId)) {
                    $jaEscalados[$jId] = $i;
                    unset($goleiros[$jId], $jogadoresLinha[$jId], $disponiveis[$jId]);
                }
            }

            // Slot 1: Goleiro
            $jog1 = (int)($esc['Jogador1'] ?? 0);
            if (!isset($jaEscalados[$jog1]) || $jaEscalados[$jog1] !== 1) {
                $jog1 = !empty($goleiros) ? array_key_first($goleiros) : array_key_first($disponiveis);
                unset($goleiros[$jog1], $disponiveis[$jog1]);
            }
            $titularesEscolhidos[1] = $jog1;
            $posicoesFinais[1] = !empty($esc['Pos1']) ? $esc['Pos1'] : 'G';

            // Slots 2 a 11: Preserva o jogador escalado se existir no banco; só substitui se o slot estiver inválido
            for ($i = 2; $i <= 11; $i++) {
                $posRaw = $esc['Pos' . $i] ?? 'MC';
                $posNorm = normalizarPosicaoHexacolor($posRaw, $i);
                if ($posNorm === 'G') $posNorm = 'Z';

                $jogId = (int)($esc['Jogador' . $i] ?? 0);
                if (!isset($jaEscalados[$jogId]) || $jaEscalados[$jogId] !== $i) {
                    $candidatoSub = null;
                    foreach ($jogadoresLinha as $candId => $candJ) {
                        if (normalizarPosicaoHexacolor($candJ['Pos'] ?? '', $i) === $posNorm) {
                            $candidatoSub = $candId;
                            break;
                        }
                    }
                    if (!$candidatoSub) {
                        $isDef = in_array($posNorm, ['Z', 'LD', 'LE', 'AD', 'AE', 'V']);
                        $isAta = in_array($posNorm, ['MA', 'PD', 'PE', 'Am', 'Aa']);
                        foreach ($jogadoresLinha as $candId => $candJ) {
                            $pCand = normalizarPosicaoHexacolor($candJ['Pos'] ?? '', 2);
                            if ($isDef && in_array($pCand, ['Z', 'LD', 'LE', 'AD', 'AE', 'V'])) {
                                $candidatoSub = $candId;
                                break;
                            } elseif ($isAta && in_array($pCand, ['MA', 'PD', 'PE', 'Am', 'Aa'])) {
                                $candidatoSub = $candId;
                                break;
                            }
                        }
                    }
                    $jogId = $candidatoSub ? $candidatoSub : (!empty($jogadoresLinha) ? array_key_first($jogadoresLinha) : array_key_first($disponiveis));
                    unset($jogadoresLinha[$jogId], $disponiveis[$jogId]);
                }

                $titularesEscolhidos[$i] = $jogId;
                $posicoesFinais[$i] = $posRaw;
            }

            // 4. Garantir capitão e batedores de pênalti válidos
            $capitao = (int)($esc['Capitao'] ?? 0);
            if (!in_array($capitao, $titularesEscolhidos)) {
                $capitao = $titularesEscolhidos[1];
            }

            $penaltis = [];
            for ($p = 1; $p <= 3; $p++) {
                $pen = (int)($esc['Penalti' . $p] ?? 0);
                if (!in_array($pen, $titularesEscolhidos)) {
                    $pen = $titularesEscolhidos[min(11, 10 + $p - 1)] ?? $titularesEscolhidos[2];
                }
                $penaltis[$p] = $pen;
            }

            // 5. Gravar com INSERT OR REPLACE INTO escalacao
            $sqlEsc = "INSERT OR REPLACE INTO escalacao (
                Clube, 
                Pos1, Jogador1, Pos2, Jogador2, Pos3, Jogador3, Pos4, Jogador4, Pos5, Jogador5, 
                Pos6, Jogador6, Pos7, Jogador7, Pos8, Jogador8, Pos9, Jogador9, Pos10, Jogador10, 
                Pos11, Jogador11, Capitao, Penalti1, Penalti2, Penalti3
            ) VALUES (
                :clube,
                :pos1, :jog1, :pos2, :jog2, :pos3, :jog3, :pos4, :jog4, :pos5, :jog5,
                :pos6, :jog6, :pos7, :jog7, :pos8, :jog8, :pos9, :jog9, :pos10, :jog10,
                :pos11, :jog11, :capitao, :pen1, :pen2, :pen3
            )";
            $stmtUp = $ldb->prepare($sqlEsc);
            $stmtUp->bindValue(':clube', $clubeId, PDO::PARAM_INT);
            for ($i = 1; $i <= 11; $i++) {
                $stmtUp->bindValue(':pos' . $i, $posicoesFinais[$i]);
                $stmtUp->bindValue(':jog' . $i, $titularesEscolhidos[$i], PDO::PARAM_INT);
            }
            $stmtUp->bindValue(':capitao', $capitao, PDO::PARAM_INT);
            $stmtUp->bindValue(':pen1', $penaltis[1], PDO::PARAM_INT);
            $stmtUp->bindValue(':pen2', $penaltis[2], PDO::PARAM_INT);
            $stmtUp->bindValue(':pen3', $penaltis[3], PDO::PARAM_INT);
            $stmtUp->execute();

            // 6. Garantir que o elenco do clube no SQLite contenha todos os 11 titulares
            garantirTitularesNoElencoSQLite($ldb, $clubeId, $titularesEscolhidos, $db);

        } catch (\Throwable $e) {
            error_log("Erro em sanitizarEscalacaoPreSimulacao para o clube #{$clubeId}: " . $e->getMessage());
        }
    }
}

if (!function_exists('aplicarEscalacaoEmergenciaSQLite')) {
    /**
     * Desabilitado: não deve alterar nem inventar formações arbitrárias.
     */
    function aplicarEscalacaoEmergenciaSQLite($ldb, $clubeId) {
        return;
    }
}

if (!function_exists('imagemValida')) {
    function imagemValida($absPath) {
        if (!file_exists($absPath) || !is_file($absPath) || @filesize($absPath) <= 0) {
            return false;
        }
        $handle = @fopen($absPath, 'rb');
        if (!$handle) return false;
        $header = fread($handle, 12);
        fclose($handle);
        if (strlen($header) < 4) return false;
        $b = unpack('C*', $header);
        // PNG
        if ($b[1] === 0x89 && $b[2] === 0x50 && $b[3] === 0x4E && $b[4] === 0x47) return true;
        // JPEG
        if ($b[1] === 0xFF && $b[2] === 0xD8 && $b[3] === 0xFF) return true;
        // GIF
        if ($b[1] === 0x47 && $b[2] === 0x49 && $b[3] === 0x46) return true;
        // WEBP
        if (substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') return true;
        return false;
    }
}

if (!function_exists('resolverCaminhoImagem')) {
    function resolverCaminhoImagem($relPath, $hexacolorDir, $docRoot, $fallbackRel) {
        if (empty($relPath)) {
            return $fallbackRel;
        }
        
        // Caminho absoluto no disco
        if (strpos($relPath, '../../') === 0) {
            $sub = substr($relPath, 6);
            $abs = $docRoot . '/' . ltrim($sub, '/\\');
        } elseif ($docRoot !== '' && strpos($relPath, $docRoot) === 0) {
            // Caso o caminho tenha sido gravado como caminho absoluto do servidor anteriormente
            $abs = $relPath;
            $relPath = '../../' . ltrim(substr($relPath, strlen($docRoot)), '/\\');
        } elseif (strpos($relPath, '/images/') === 0 || strpos($relPath, 'images/') === 0) {
            $abs = $docRoot . '/' . ltrim($relPath, '/\\');
            $relPath = '../../' . ltrim($relPath, '/\\');
        } else {
            $abs = $hexacolorDir . '/' . ltrim($relPath, '/\\');
        }
        
        $resolvedAbs = null;
        $resolvedRel = null;
        
        if (file_exists($abs) && is_file($abs) && @filesize($abs) > 0) {
            $resolvedAbs = $abs;
            $resolvedRel = $relPath;
        } else {
            // Tenta encontrar ignorando maiúsculas/minúsculas no mesmo diretório
            $dir = dirname($abs);
            $filename = basename($abs);
            if (is_dir($dir)) {
                $files = @scandir($dir);
                if ($files) {
                    foreach ($files as $f) {
                        if ($f !== '.' && $f !== '..' && strcasecmp($f, $filename) === 0 && is_file($dir . '/' . $f)) {
                            $resolvedAbs = $dir . '/' . $f;
                            if ($docRoot !== '' && strpos($resolvedAbs, $docRoot) === 0 && strpos($resolvedAbs, $hexacolorDir) !== 0) {
                                $resolvedRel = '../../' . ltrim(substr($resolvedAbs, strlen($docRoot)), '/\\');
                            } elseif (strpos($relPath, '../../') === 0) {
                                $resolvedRel = '../../' . ltrim(substr(dirname($relPath), 6), '/\\') . '/' . $f;
                            } else {
                                $resolvedRel = (dirname($relPath) !== '.' ? dirname($relPath) . '/' : '') . $f;
                            }
                            break;
                        }
                    }
                }
            }
            
            // Tenta procurar em images/escudos, images/uniformes ou images/bandeiras pelo nome do arquivo
            if (!$resolvedAbs) {
                $filenameBase = basename($relPath);
                if (!empty($filenameBase)) {
                    $altDirs = [
                        $docRoot . '/images/escudos',
                        $docRoot . '/images/uniformes',
                        $docRoot . '/images/bandeiras',
                        $docRoot . '/competicoes/temp_uniformes',
                        $hexacolorDir . '/Imagens',
                        $hexacolorDir . '/Escudos',
                        $hexacolorDir . '/Uniformes',
                        $hexacolorDir . '/imagens',
                        $hexacolorDir . '/escudos',
                        $hexacolorDir . '/uniformes'
                    ];
                    foreach ($altDirs as $altDir) {
                        if (is_dir($altDir)) {
                            $altFiles = @scandir($altDir);
                            if ($altFiles) {
                                foreach ($altFiles as $af) {
                                    if ($af !== '.' && $af !== '..' && strcasecmp($af, $filenameBase) === 0 && is_file($altDir . '/' . $af)) {
                                        $resolvedAbs = $altDir . '/' . $af;
                                        if ($docRoot !== '' && strpos($altDir, $docRoot) === 0 && strpos($altDir, $hexacolorDir) !== 0) {
                                            $relFromDoc = substr($altDir, strlen($docRoot));
                                            $resolvedRel = '../../' . ltrim($relFromDoc, '/\\') . '/' . $af;
                                        } elseif (strpos($altDir, $hexacolorDir) === 0) {
                                            $relFromHexa = substr($altDir, strlen($hexacolorDir));
                                            $resolvedRel = ltrim($relFromHexa, '/\\') . '/' . $af;
                                        }
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        
        // Se não encontrou o arquivo em lugar nenhum, usar fallback
        if (!$resolvedAbs || !file_exists($resolvedAbs) || @filesize($resolvedAbs) <= 0) {
            return $fallbackRel;
        }
        
        $ext = strtolower(pathinfo($resolvedAbs, PATHINFO_EXTENSION));
        $isWebp = ($ext === 'webp');
        if (!$isWebp) {
            $h = @fopen($resolvedAbs, 'rb');
            if ($h) {
                $sig = fread($h, 12);
                fclose($h);
                if (strlen($sig) >= 12 && substr($sig, 0, 4) === 'RIFF' && substr($sig, 8, 4) === 'WEBP') {
                    $isWebp = true;
                }
            }
        }
        
        // Tratamento especial para WEBP: Java 8 (ImageIO) não suporta .webp nativamente e dá erro "image == null"
        if ($isWebp) {
            $cacheDir = $hexacolorDir . '/cache_images';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0777, true);
            }
            $pngFilename = md5($resolvedAbs) . '.png';
            $pngAbs = $cacheDir . '/' . $pngFilename;
            $pngRel = 'cache_images/' . $pngFilename;
            
            if (file_exists($pngAbs) && @filesize($pngAbs) > 0) {
                return $pngRel;
            }
            
            if (function_exists('imagecreatefromwebp')) {
                $img = @imagecreatefromwebp($resolvedAbs);
                if ($img) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                    if (@imagepng($img, $pngAbs, 6)) {
                        @imagedestroy($img);
                        return $pngRel;
                    }
                    @imagedestroy($img);
                }
            }
            
            // Fallback com imagecreatefromstring caso imagecreatefromwebp falhe
            $rawBytes = @file_get_contents($resolvedAbs);
            if ($rawBytes) {
                $img = @imagecreatefromstring($rawBytes);
                if ($img) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                    if (@imagepng($img, $pngAbs, 6)) {
                        @imagedestroy($img);
                        return $pngRel;
                    }
                    @imagedestroy($img);
                }
            }
            
            // Se a conversão webp falhou, usar o placeholder PNG padrão
            return $fallbackRel;
        }
        
        return $resolvedRel;
    }
}

if (!function_exists('ehImagemPadraoOuCache')) {
    function ehImagemPadraoOuCache($path) {
        $p = strtolower(trim((string)$path));
        if ($p === '' || $p === '../../images/escudos/' || $p === '../../images/uniformes/') {
            return true;
        }
        if (strpos($p, 'escudopadrao') !== false || strpos($p, 'uniformepadrao') !== false) {
            return true;
        }
        if (strpos($p, 'cache_images/') === 0 || strpos($p, 'cache_images\\') === 0) {
            return true;
        }
        return false;
    }
}

if (!function_exists('curarImagensClubesSQLiteComPortal')) {
    /**
     * Verifica todos os clubes do SQLite e, caso algum clube cadastrado no portal (MariaDB)
     * esteja com Escudo/Uniforme1/Uniforme2 apontando para EscudoPadrao, UniformePadrao,
     * cache_images ou arquivo inexistente, restaura automaticamente o caminho original do MariaDB.
     * Retorna um array com os valores originais do clube para serem restaurados após a simulação.
     */
    function curarImagensClubesSQLiteComPortal($ldb, $db, $hexacolorDir, $docRoot) {
        $originaisClube = [];
        if (!$ldb) return $originaisClube;

        try {
            $stmtClubs = $ldb->query("SELECT ID, Nome, TresLetras, Escudo, Uniforme1, Uniforme2 FROM clube");
            if (!$stmtClubs) return $originaisClube;
            $clubs = $stmtClubs->fetchAll(PDO::FETCH_ASSOC);
            $stmtClubs = null;

            $stmtUpOriginal = $ldb->prepare("UPDATE clube SET Escudo = :esc, Uniforme1 = :uni1, Uniforme2 = :uni2 WHERE ID = :id");

            foreach ($clubs as $c) {
                $cid = (int)$c['ID'];
                $esc = trim((string)($c['Escudo'] ?? ''));
                $u1  = trim((string)($c['Uniforme1'] ?? ''));
                $u2  = trim((string)($c['Uniforme2'] ?? ''));

                if (!ehImagemPadraoOuCache($esc) && !ehImagemPadraoOuCache($u1) && !ehImagemPadraoOuCache($u2)) {
                    $originaisClube[$cid] = [
                        'Escudo'    => $esc,
                        'Uniforme1' => $u1,
                        'Uniforme2' => $u2
                    ];
                    continue;
                }

                // Verificar se o clube existe no MariaDB (por ID positivo ou por Nome caso tenha sido importado/negativo)
                $portalClub = null;
                if ($db) {
                    if ($cid > 0) {
                        $stP = $db->prepare("SELECT ID, Nome, Escudo, Uniforme1, Uniforme2, status, Pais FROM clube WHERE ID = :id LIMIT 1");
                        $stP->execute([':id' => $cid]);
                        $portalClub = $stP->fetch(PDO::FETCH_ASSOC);
                    }
                    if (!$portalClub && !empty($c['Nome'])) {
                        $nomeLimpo = trim((string)$c['Nome']);
                        $stP = $db->prepare("SELECT ID, Nome, Escudo, Uniforme1, Uniforme2, status, Pais FROM clube WHERE LOWER(TRIM(Nome)) = LOWER(:nome) LIMIT 1");
                        $stP->execute([':nome' => $nomeLimpo]);
                        $portalClub = $stP->fetch(PDO::FETCH_ASSOC);
                    }
                }

                if ($portalClub) {
                    $isSelecao = ((int)($portalClub['status'] ?? 0) > 0);
                    $portalEsc = trim((string)($portalClub['Escudo'] ?? ($portalClub['escudo'] ?? '')));
                    $portalU1  = trim((string)($portalClub['Uniforme1'] ?? ($portalClub['uniforme1'] ?? '')));
                    $portalU2  = trim((string)($portalClub['Uniforme2'] ?? ($portalClub['uniforme2'] ?? '')));

                    $folderEsc = ($isSelecao && strpos($portalEsc, '.') !== false && !file_exists($docRoot . '/images/escudos/' . $portalEsc) && file_exists($docRoot . '/images/bandeiras/' . $portalEsc))
                        ? '../../images/bandeiras/'
                        : '../../images/escudos/';

                    $canonEsc = ($portalEsc !== '' && stripos($portalEsc, 'padrao') === false) ? ($folderEsc . $portalEsc) : $esc;
                    $canonU1  = ($portalU1 !== '' && stripos($portalU1, 'padrao') === false) ? ('../../images/uniformes/' . $portalU1) : $u1;
                    $canonU2  = ($portalU2 !== '' && stripos($portalU2, 'padrao') === false) ? ('../../images/uniformes/' . $portalU2) : $u2;

                    $needHeal = false;
                    if (ehImagemPadraoOuCache($esc) && $canonEsc !== '' && !ehImagemPadraoOuCache($canonEsc)) {
                        $esc = $canonEsc;
                        $needHeal = true;
                    }
                    if (ehImagemPadraoOuCache($u1) && $canonU1 !== '' && !ehImagemPadraoOuCache($canonU1)) {
                        $u1 = $canonU1;
                        $needHeal = true;
                    }
                    if (ehImagemPadraoOuCache($u2) && $canonU2 !== '' && !ehImagemPadraoOuCache($canonU2)) {
                        $u2 = $canonU2;
                        $needHeal = true;
                    }

                    if ($needHeal && $stmtUpOriginal) {
                        $stmtUpOriginal->execute([
                            ':esc'  => $esc,
                            ':uni1' => $u1,
                            ':uni2' => $u2,
                            ':id'   => $cid
                        ]);
                    }
                }

                $originaisClube[$cid] = [
                    'Escudo'    => $esc,
                    'Uniforme1' => $u1,
                    'Uniforme2' => $u2
                ];
            }
            $stmtUpOriginal = null;
        } catch (\Throwable $e) {
            error_log("Erro em curarImagensClubesSQLiteComPortal: " . $e->getMessage());
        }

        return $originaisClube;
    }
}

if (!function_exists('normalizarImagensClubesSQLite')) {
    function normalizarImagensClubesSQLite($ldb, $hexacolorDir, $docRoot, $db = null) {
        $originaisClube = [];
        if (!$ldb) return $originaisClube;
        try {
            // Garantir compatibilidade de pastas no Linux
            $imageFolders = ['Imagens' => 'imagens', 'Escudos' => 'escudos', 'Uniformes' => 'uniformes'];
            foreach ($imageFolders as $orig => $lower) {
                $origDir = $hexacolorDir . '/' . $orig;
                $lowerDir = $hexacolorDir . '/' . $lower;
                if (is_dir($origDir) && !is_dir($lowerDir)) {
                    if (!@symlink($origDir, $lowerDir)) {
                        @mkdir($lowerDir, 0777, true);
                        $files = glob($origDir . '/*');
                        if ($files) {
                            foreach ($files as $f) {
                                if (is_file($f)) {
                                    @copy($f, $lowerDir . '/' . basename($f));
                                }
                            }
                        }
                    }
                }
            }

            // 1. Auto-curar clubes do SQLite que tenham sido sobrescritos por EscudoPadrao/UniformePadrao/cache_images
            $originaisClube = curarImagensClubesSQLiteComPortal($ldb, $db, $hexacolorDir, $docRoot);

            $stmtClubs = $ldb->query("SELECT ID, Nome, Escudo, Uniforme1, Uniforme2 FROM clube");
            if (!$stmtClubs) return $originaisClube;
            $clubs = $stmtClubs->fetchAll(PDO::FETCH_ASSOC);
            $stmtClubs = null;
            
            $fallbackEscudo = 'Imagens/EscudoPadrao.png';
            $fallbackUniforme = 'Imagens/UniformePadrao.PNG';
            
            $stmtUpClube = $ldb->prepare("UPDATE clube SET Escudo = :esc, Uniforme1 = :uni1, Uniforme2 = :uni2 WHERE ID = :id");
            
            foreach ($clubs as $c) {
                $cid = (int)$c['ID'];
                $changed = false;
                $escudo = trim($c['Escudo'] ?? '');
                $uni1 = trim($c['Uniforme1'] ?? '');
                $uni2 = trim($c['Uniforme2'] ?? '');

                if (!isset($originaisClube[$cid])) {
                    $originaisClube[$cid] = [
                        'Escudo'    => $escudo,
                        'Uniforme1' => $uni1,
                        'Uniforme2' => $uni2
                    ];
                }
                
                $escudoResolvido = resolverCaminhoImagem($escudo, $hexacolorDir, $docRoot, $fallbackEscudo);
                if ($escudoResolvido !== $escudo) {
                    $escudo = $escudoResolvido;
                    $changed = true;
                }
                
                $uni1Resolvido = resolverCaminhoImagem($uni1, $hexacolorDir, $docRoot, $fallbackUniforme);
                if ($uni1Resolvido !== $uni1) {
                    $uni1 = $uni1Resolvido;
                    $changed = true;
                }
                
                $uni2Resolvido = resolverCaminhoImagem($uni2, $hexacolorDir, $docRoot, $fallbackUniforme);
                if ($uni2Resolvido !== $uni2) {
                    $uni2 = $uni2Resolvido;
                    $changed = true;
                }
                
                if ($changed) {
                    $stmtUpClube->bindValue(':esc', $escudo);
                    $stmtUpClube->bindValue(':uni1', $uni1);
                    $stmtUpClube->bindValue(':uni2', $uni2);
                    $stmtUpClube->bindValue(':id', $cid, PDO::PARAM_INT);
                    $stmtUpClube->execute();
                }
            }
            $stmtUpClube = null;
        } catch (\Throwable $e) {
            error_log("Erro ao normalizar imagens dos clubes: " . $e->getMessage());
        }
        return $originaisClube;
    }
}

if (!function_exists('restaurarImagensOriginaisClubesSQLite')) {
    /**
     * Restaura os caminhos originais (ex: ../../images/escudos/arquivo.webp) no SQLite
     * antes de copiar data/database.db3 de volta para {id}-database.db3, impedindo que
     * caminhos temporários (cache_images/*.png ou Imagens/EscudoPadrao.png) sobrescrevam
     * permanentemente o banco da competição.
     */
    function restaurarImagensOriginaisClubesSQLite($ldb, $originaisClube) {
        if (!$ldb || empty($originaisClube) || !is_array($originaisClube)) return;
        try {
            $stmtRest = $ldb->prepare("UPDATE clube SET Escudo = :esc, Uniforme1 = :uni1, Uniforme2 = :uni2 WHERE ID = :id");
            foreach ($originaisClube as $cid => $imgs) {
                $stmtRest->execute([
                    ':esc'  => $imgs['Escudo'],
                    ':uni1' => $imgs['Uniforme1'],
                    ':uni2' => $imgs['Uniforme2'],
                    ':id'   => (int)$cid
                ]);
            }
            $stmtRest = null;
        } catch (\Throwable $e) {
            error_log("Erro ao restaurar imagens originais dos clubes no SQLite: " . $e->getMessage());
        }
    }
}

if (!function_exists('diagnosticarErroSimulacao')) {
    /**
     * Analisa o banco SQLite e a saída bruta do motor Java (HexacolorYMTv2.jar)
     * para produzir uma mensagem de erro clara, específica e acionável ao usuário.
     */
    function diagnosticarErroSimulacao($sqlitePath, $idTeam1, $idTeam2, $idEstadio, $javaOutput = '', $expectedHylFile = '') {
        $motivos = [];
        $idTeam1 = (int)$idTeam1;
        $idTeam2 = (int)$idTeam2;
        $idEstadio = (int)$idEstadio;
        $javaOutput = trim((string)$javaOutput);

        // 1. Inspecionar integridade dos dados no SQLite
        if (!empty($sqlitePath) && file_exists($sqlitePath)) {
            try {
                $pdo = new PDO('sqlite:' . $sqlitePath);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);

                // Verificar Árbitros
                $stArb = $pdo->query("SELECT COUNT(*) FROM trioarbitragem");
                $qtdArb = $stArb ? (int)$stArb->fetchColumn() : 0;
                if ($qtdArb === 0) {
                    $motivos[] = "A competição não possui nenhum trio de arbitragem cadastrado no banco SQLite.";
                }

                // Verificar Estádio e Clima
                if ($idEstadio === 0) {
                    $motivos[] = "A partida está sem estádio definido (ID 0).";
                } else {
                    $stEst = $pdo->prepare("SELECT ID, Nome, Clima FROM estadio WHERE ID = :id LIMIT 1");
                    $stEst->execute([':id' => $idEstadio]);
                    $rEst = $stEst->fetch(PDO::FETCH_ASSOC);
                    if (!$rEst) {
                        $motivos[] = "O estádio selecionado (ID #{$idEstadio}) não existe no banco SQLite da competição.";
                    } else {
                        $idClima = (int)($rEst['Clima'] ?? 0);
                        $nomeEst = $rEst['Nome'] ?: "#{$idEstadio}";
                        if ($idClima === 0) {
                            $motivos[] = "O estádio '{$nomeEst}' não possui clima vinculado no SQLite.";
                        } else {
                            $stCli = $pdo->prepare("SELECT * FROM clima WHERE ID = :id LIMIT 1");
                            $stCli->execute([':id' => $idClima]);
                            $rCli = $stCli->fetch(PDO::FETCH_ASSOC);
                            if (!$rCli) {
                                $motivos[] = "O clima (ID #{$idClima}) vinculado ao estádio '{$nomeEst}' não existe na tabela `clima` do SQLite.";
                            } else {
                                $camposClima = ['TempVerao', 'EstiloVerao', 'TempOutono', 'EstiloOutono', 'TempInverno', 'EstiloInverno', 'TempPrimavera', 'EstiloPrimavera'];
                                foreach ($camposClima as $cc) {
                                    if (!isset($rCli[$cc]) || trim((string)$rCli[$cc]) === '') {
                                        $motivos[] = "O clima '{$rCli['Nome']}' (#{$idClima}) do estádio '{$nomeEst}' possui parâmetros climáticos vazios ou inválidos ({$cc}).";
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }

                // Verificar cada um dos dois times (Mandante e Visitante)
                $timesCheck = [
                    'Mandante' => $idTeam1,
                    'Visitante' => $idTeam2
                ];

                foreach ($timesCheck as $labelTipo => $cid) {
                    if ($cid === 0) {
                        $motivos[] = "Time {$labelTipo} não está definido na partida (ID 0).";
                        continue;
                    }

                    $stCl = $pdo->prepare("SELECT ID, Nome, TresLetras FROM clube WHERE ID = :id LIMIT 1");
                    $stCl->execute([':id' => $cid]);
                    $rCl = $stCl->fetch(PDO::FETCH_ASSOC);

                    if (!$rCl) {
                        $motivos[] = "O time {$labelTipo} (ID #{$cid}) não foi encontrado na tabela `clube` do SQLite da competição (verifique se o time foi sincronizado/importado na vaga).";
                        continue;
                    }

                    $nomeTime = !empty($rCl['Nome']) ? $rCl['Nome'] : "Time #{$cid}";

                    // Verificar Elenco e Técnico
                    $stEl = $pdo->prepare("SELECT * FROM elenco WHERE Clube = :id LIMIT 1");
                    $stEl->execute([':id' => $cid]);
                    $rEl = $stEl->fetch(PDO::FETCH_ASSOC);

                    $jogadoresElenco = [];
                    if (!$rEl) {
                        $motivos[] = "O time '{$nomeTime}' não possui elenco cadastrado na tabela `elenco` do SQLite.";
                    } else {
                        $idTec = (int)($rEl['Tecnico'] ?? 0);
                        if ($idTec === 0) {
                            $motivos[] = "O time '{$nomeTime}' está sem técnico definido no elenco do SQLite.";
                        } else {
                            $stTec = $pdo->prepare("SELECT ID, Nome, Nivel, Mentalidade, Estilo FROM tecnico WHERE ID = :id LIMIT 1");
                            $stTec->execute([':id' => $idTec]);
                            $rTec = $stTec->fetch(PDO::FETCH_ASSOC);
                            if (!$rTec) {
                                $motivos[] = "O técnico (ID #{$idTec}) vinculado ao time '{$nomeTime}' não existe na tabela `tecnico` do SQLite.";
                            }
                        }

                        for ($k = 1; $k <= 23; $k++) {
                            $pid = (int)($rEl['Jogador' . $k] ?? 0);
                            if ($pid !== 0) {
                                $jogadoresElenco[] = $pid;
                            }
                        }
                        if (count($jogadoresElenco) < 11) {
                            $motivos[] = "O time '{$nomeTime}' possui apenas " . count($jogadoresElenco) . " jogador(es) no elenco do SQLite (mínimo exigido: 11).";
                        }
                    }

                    // Verificar Escalação
                    $stEsc = $pdo->prepare("SELECT * FROM escalacao WHERE Clube = :id LIMIT 1");
                    $stEsc->execute([':id' => $cid]);
                    $rEsc = $stEsc->fetch(PDO::FETCH_ASSOC);

                    if (!$rEsc) {
                        $motivos[] = "O time '{$nomeTime}' não possui escalação cadastrada na tabela `escalacao` do SQLite.";
                    } else {
                        $titulares = [];
                        $slotsVazios = [];
                        $goleirosTitulares = 0;

                        for ($k = 1; $k <= 11; $k++) {
                            $jid = (int)($rEsc['Jogador' . $k] ?? 0);
                            $pos = trim((string)($rEsc['Pos' . $k] ?? ''));
                            if ($jid === 0) {
                                $slotsVazios[] = $k;
                            } else {
                                $titulares[$k] = $jid;
                                if (strtoupper($pos) === 'G') {
                                    $goleirosTitulares++;
                                }
                            }
                        }

                        if (!empty($slotsVazios)) {
                            $motivos[] = "O time '{$nomeTime}' está com escalação incompleta (sem jogador nas posições: " . implode(', ', $slotsVazios) . ").";
                        } else {
                            if ($goleirosTitulares === 0) {
                                $motivos[] = "O time '{$nomeTime}' não possui nenhum goleiro ('G') escalado entre os 11 titulares.";
                            } elseif ($goleirosTitulares > 1) {
                                $motivos[] = "O time '{$nomeTime}' possui {$goleirosTitulares} goleiros escalados como titulares (deve ter exatamente 1).";
                            }

                            // Checar duplicatas na escalação
                            $contagemTit = array_count_values($titulares);
                            foreach ($contagemTit as $jid => $qtd) {
                                if ($qtd > 1) {
                                    $motivos[] = "O time '{$nomeTime}' possui o mesmo jogador (ID #{$jid}) escalado {$qtd} vezes entre os titulares.";
                                }
                            }

                            // Checar existência, idade, posições e atributos dos titulares
                            $stJog = $pdo->prepare("SELECT ID, Nome, Idade FROM jogador WHERE ID = :id LIMIT 1");
                            $stPos = $pdo->prepare("SELECT * FROM posicaojogador WHERE Jogador = :id LIMIT 1");
                            $stAj = $pdo->prepare("SELECT 1 FROM atributosjogador WHERE Jogador = :id LIMIT 1");
                            $stAg = $pdo->prepare("SELECT 1 FROM atributosgoleiro WHERE Goleiro = :id LIMIT 1");

                            foreach ($titulares as $slot => $jid) {
                                $stJog->execute([':id' => $jid]);
                                $rJ = $stJog->fetch(PDO::FETCH_ASSOC);
                                if (!$rJ) {
                                    $motivos[] = "No time '{$nomeTime}', o titular da posição {$slot} (ID #{$jid}) não existe na tabela `jogador` do SQLite.";
                                    continue;
                                }
                                $nomeJ = $rJ['Nome'] ?: "#{$jid}";
                                if (isset($rJ['Idade']) && (int)$rJ['Idade'] > 45) {
                                    $motivos[] = "No time '{$nomeTime}', o jogador '{$nomeJ}' tem {$rJ['Idade']} anos (limite máximo do motor: 45 anos).";
                                }

                                $stPos->execute([':id' => $jid]);
                                if (!$stPos->fetch(PDO::FETCH_ASSOC)) {
                                    $motivos[] = "No time '{$nomeTime}', o jogador '{$nomeJ}' (#{$jid}) não possui registro de posições (`posicaojogador`).";
                                }

                                $stAj->execute([':id' => $jid]);
                                $hasAj = (bool)$stAj->fetchColumn();
                                $stAg->execute([':id' => $jid]);
                                $hasAg = (bool)$stAg->fetchColumn();
                                if (!$hasAj && !$hasAg) {
                                    $motivos[] = "No time '{$nomeTime}', o jogador '{$nomeJ}' (#{$jid}) não possui atributos cadastrados (`atributosjogador`/`atributosgoleiro`).";
                                }
                            }

                            // Checar capitão
                            $capId = (int)($rEsc['Capitao'] ?? 0);
                            if ($capId === 0) {
                                $motivos[] = "O time '{$nomeTime}' está sem capitão definido na escalação.";
                            } elseif (!in_array($capId, $titulares)) {
                                $motivos[] = "No time '{$nomeTime}', o capitão definido (ID #{$capId}) não está entre os 11 titulares.";
                            }
                        }
                    }
                }
                $pdo = null;
            } catch (\Throwable $e) {
                $motivos[] = "Erro ao inspecionar o banco SQLite da partida: " . $e->getMessage();
            }
        }

        // 2. Analisar o stack trace / output da engine Java se existir
        $resumoJava = '';
        if (!empty($javaOutput)) {
            $cleanOut = preg_replace('/Compatibilidade com o portal web realizada com sucesso!\s*/i', '', $javaOutput);
            $cleanOut = preg_replace('/\[REENVIO AUTOMÁTICO #\d+\]:\s*/i', '', $cleanOut);
            $cleanOut = trim($cleanOut);

            if (stripos($cleanOut, 'getProbFenomenoClimatico') !== false || stripos($cleanOut, 'gerarClima') !== false) {
                $motivos[] = "Falha na geração climática do motor (parâmetros de clima do estádio nulos ou incompatíveis com o Hexacolor).";
            } elseif (stripos($cleanOut, 'bound must be positive') !== false) {
                $motivos[] = "Sorteio com limite zerado na engine ('bound must be positive'): verifique se há árbitros cadastrados, se a formação tática possui jogadores de linha válidos ou se todos os atletas disponíveis estão suspensos/lesionados.";
            } elseif (stripos($cleanOut, 'javax.imageio.ImageIO') !== false || stripos($cleanOut, 'input == null') !== false || stripos($cleanOut, 'image == null') !== false) {
                $motivos[] = "Falha ao carregar imagem de escudo ou uniforme de um dos clubes na engine Java.";
            } elseif (stripos($cleanOut, 'SQLITE_BUSY') !== false || stripos($cleanOut, 'database is locked') !== false) {
                $motivos[] = "O banco de dados SQLite estava bloqueado por outra operação (database locked).";
            } elseif (stripos($cleanOut, 'SQLITE_CORRUPT') !== false || stripos($cleanOut, 'malformed') !== false || stripos($cleanOut, 'Erro ao criar compatibilidade') !== false) {
                $motivos[] = "O arquivo SQLite da competição está corrompido ou incompatível com a versão 2.10 do motor Hexacolor (verifique a integridade executando `php competicoes/checar_bancos_sqlite.php`).";
            } elseif (stripos($cleanOut, 'ArrayIndexOutOfBoundsException') !== false || stripos($cleanOut, 'IndexOutOfBoundsException') !== false) {
                $motivos[] = "Índice fora dos limites na engine Java (provável escalação com menos de 11 titulares, clube sem jogadores suficientes ou ausência de cobradores/árbitros).";
            } elseif (stripos($cleanOut, 'HeadlessException') !== false) {
                $motivos[] = "O motor tentou abrir uma janela gráfica interativa no servidor (HeadlessException) — provável erro de dados pendentes ou alerta de validação.";
            } elseif (stripos($cleanOut, 'NullPointerException') !== false) {
                // Extrair a primeira linha do stack trace interno do pacote do simulador
                if (preg_match('/NullPointerException.*?\n\s*at\s+([^\r\n]+)/i', $cleanOut, $mStack)) {
                    $motivos[] = "Referência nula no motor de simulação em: " . trim($mStack[1]);
                } else {
                    $motivos[] = "Referência nula (NullPointerException) durante a execução do motor Java.";
                }
            }

            if (!empty($cleanOut)) {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $cleanOut))));
                $previewLines = array_slice($lines, 0, 4);
                $resumoJava = implode(' | ', $previewLines);
            }
        }

        $motivos = array_values(array_unique($motivos));

        if (!empty($motivos)) {
            $msg = "Não foi possível concluir a simulação pelo(s) seguinte(s) motivo(s):\n• " . implode("\n• ", $motivos);
            if (!empty($resumoJava) && count($motivos) === 1 && strpos($motivos[0], 'Referência nula') !== false) {
                $msg .= "\nDetalhe técnico: " . $resumoJava;
            }
            return $msg;
        }

        if (!empty($resumoJava)) {
            return "A engine de simulação retornou um erro durante o processamento: " . $resumoJava;
        }

        if (!empty($expectedHylFile)) {
            return "O motor finalizou sem gerar o arquivo de súmula esperado (" . basename($expectedHylFile) . ") e não retornou saída de erro. Verifique se as siglas dos clubes ou o nome da competição contêm caracteres inválidos para diretórios.";
        }

        return "O arquivo .hyl da súmula não foi gerado pelo motor de simulação.";
    }
}

if (!function_exists('limparArquivosSQLiteTemporarios')) {
    /**
     * Remove um arquivo SQLite temporário e quaisquer arquivos auxiliares (-wal, -shm, -journal).
     */
    function limparArquivosSQLiteTemporarios($dbPath) {
        if (empty($dbPath)) {
            return;
        }
        if (file_exists($dbPath)) {
            @unlink($dbPath);
        }
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (file_exists($dbPath . $suffix)) {
                @unlink($dbPath . $suffix);
            }
        }
    }
}

if (!function_exists('desativarWalNoSQLiteTemporario')) {
    /**
     * Executa checkpoint completo e alterna o banco temporário para journal_mode=DELETE,
     * garantindo que não restem arquivos -wal/-shm quando o motor Java abrir o arquivo.
     */
    function desativarWalNoSQLiteTemporario($ldb) {
        if (!$ldb) {
            return;
        }
        try {
            $ldb->exec("PRAGMA wal_checkpoint(TRUNCATE);");
        } catch (\Throwable $e) {}
        try {
            $ldb->exec("PRAGMA journal_mode=DELETE;");
        } catch (\Throwable $e) {}
    }
}

if (!function_exists('criarCopiaSeguraSQLiteParaSimulacao')) {
    /**
     * Valida a integridade do SQLite da competição e gera um snapshot atômico e isolado
     * (via VACUUM INTO) em $targetDbPath sem modificar ou bloquear o banco original.
     */
    function criarCopiaSeguraSQLiteParaSimulacao($sourceDbPath, $targetDbPath) {
        if (empty($sourceDbPath) || !file_exists($sourceDbPath) || @filesize($sourceDbPath) <= 0) {
            return ['ok' => false, 'error' => 'Banco de dados SQLite da competição não encontrado ou vazio.'];
        }

        $targetDir = dirname($targetDbPath);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0777, true);
        }

        limparArquivosSQLiteTemporarios($targetDbPath);

        $srcPdo = null;
        try {
            $srcPdo = new PDO('sqlite:' . $sourceDbPath);
            $srcPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $srcPdo->exec("PRAGMA busy_timeout=5000;");

            $quickCheck = $srcPdo->query("PRAGMA quick_check")->fetchColumn();
            if ($quickCheck !== 'ok') {
                $srcPdo = null;
                gc_collect_cycles();
                return ['ok' => false, 'error' => "O banco SQLite da competição está corrompido no disco (quick_check: {$quickCheck})."];
            }

            try {
                $srcPdo->exec("VACUUM INTO " . $srcPdo->quote($targetDbPath));
            } catch (\Throwable $vacuumErr) {
                $msg = $vacuumErr->getMessage();
                if (stripos($msg, 'syntax error') !== false) {
                    $chkRow = $srcPdo->query("PRAGMA wal_checkpoint(TRUNCATE)")->fetch(PDO::FETCH_NUM);
                    $busy = ($chkRow && isset($chkRow[0])) ? (int)$chkRow[0] : 1;
                    $srcPdo = null;
                    gc_collect_cycles();
                    if ($busy !== 0) {
                        limparArquivosSQLiteTemporarios($targetDbPath);
                        return ['ok' => false, 'error' => 'O banco SQLite da competição está ocupado por outra operação. Tente novamente em instantes.'];
                    }
                    if (!@copy($sourceDbPath, $targetDbPath)) {
                        limparArquivosSQLiteTemporarios($targetDbPath);
                        return ['ok' => false, 'error' => 'Falha ao copiar o banco SQLite da competição para a engine de simulação.'];
                    }
                } else {
                    $srcPdo = null;
                    gc_collect_cycles();
                    limparArquivosSQLiteTemporarios($targetDbPath);
                    return ['ok' => false, 'error' => 'Falha ao criar snapshot seguro do banco SQLite: ' . $msg];
                }
            }

            $srcPdo = null;
            gc_collect_cycles();

            if (!file_exists($targetDbPath) || @filesize($targetDbPath) <= 0) {
                limparArquivosSQLiteTemporarios($targetDbPath);
                return ['ok' => false, 'error' => 'A cópia temporária do banco SQLite para simulação não foi criada corretamente.'];
            }

            return ['ok' => true, 'error' => ''];
        } catch (\Throwable $e) {
            $srcPdo = null;
            gc_collect_cycles();
            limparArquivosSQLiteTemporarios($targetDbPath);
            return ['ok' => false, 'error' => 'O banco SQLite da competição está corrompido ou ilegível: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('sincronizarEstadioDoMariaDBParaSQLite')) {
    /**
     * Garante que um estádio (e seu respectivo clima) exista no banco SQLite da competição,
     * copiando os dados do MariaDB caso esteja ausente.
     */
    function sincronizarEstadioDoMariaDBParaSQLite($db, $ldb, $idEstadio) {
        $idEstadio = (int)$idEstadio;
        if (!$db || !$ldb || $idEstadio <= 0) {
            return false;
        }

        $syncClima = function($climaId) use ($db, $ldb) {
            $climaId = (int)$climaId;
            if ($climaId <= 0) {
                return;
            }
            $stCliCheck = $ldb->prepare("SELECT 1 FROM clima WHERE ID = :idCli LIMIT 1");
            $stCliCheck->bindValue(':idCli', $climaId, PDO::PARAM_INT);
            $stCliCheck->execute();
            if ($stCliCheck->fetch()) {
                return;
            }

            $stCliMdb = $db->prepare("SELECT ID, Nome, TempVerao, EstiloVerao, TempOutono, EstiloOutono, TempInverno, EstiloInverno, TempPrimavera, EstiloPrimavera, Hemisferio FROM clima WHERE ID = :idCli LIMIT 1");
            $stCliMdb->bindValue(':idCli', $climaId, PDO::PARAM_INT);
            $stCliMdb->execute();
            $cRow = $stCliMdb->fetch(PDO::FETCH_ASSOC);
            if (!$cRow) {
                return;
            }

            $nomeClima = html_entity_decode((string)($cRow['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $stCliIns = $ldb->prepare("INSERT OR REPLACE INTO clima (ID, Nome, TempVerao, EstiloVerao, TempOutono, EstiloOutono, TempInverno, EstiloInverno, TempPrimavera, EstiloPrimavera, Hemisferio) VALUES (:id, :nome, :tv, :ev, :to, :eo, :ti, :ei, :tp, :ep, :hem)");
            $stCliIns->bindValue(':id', (int)$cRow['ID'], PDO::PARAM_INT);
            $stCliIns->bindValue(':nome', $nomeClima, PDO::PARAM_STR);
            $stCliIns->bindValue(':tv', (string)($cRow['TempVerao'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':ev', (string)($cRow['EstiloVerao'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':to', (string)($cRow['TempOutono'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':eo', (string)($cRow['EstiloOutono'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':ti', (string)($cRow['TempInverno'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':ei', (string)($cRow['EstiloInverno'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':tp', (string)($cRow['TempPrimavera'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':ep', (string)($cRow['EstiloPrimavera'] ?? ''), PDO::PARAM_STR);
            $stCliIns->bindValue(':hem', (int)($cRow['Hemisferio'] ?? 0), PDO::PARAM_INT);
            $stCliIns->execute();
        };

        try {
            $stEstCheck = $ldb->prepare("SELECT ID, Clima FROM estadio WHERE ID = :id LIMIT 1");
            $stEstCheck->bindValue(':id', $idEstadio, PDO::PARAM_INT);
            $stEstCheck->execute();
            $rEst = $stEstCheck->fetch(PDO::FETCH_ASSOC);
            if ($rEst) {
                $climaId = (int)($rEst['Clima'] ?? 0);
                if ($climaId > 0) {
                    $syncClima($climaId);
                }
                return true;
            }

            $stEstMdb = $db->prepare("SELECT ID, Nome, Capacidade, Clima, Altitude, Caldeirao FROM estadio WHERE ID = :id LIMIT 1");
            $stEstMdb->bindValue(':id', $idEstadio, PDO::PARAM_INT);
            $stEstMdb->execute();
            $row = $stEstMdb->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }

            $nomeEstadio = html_entity_decode((string)($row['Nome'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $stEstIns = $ldb->prepare("INSERT OR REPLACE INTO estadio (ID, Nome, Capacidade, Clima, Altitude, Caldeirao) VALUES (:id, :nome, :cap, :clima, :alt, :cald)");
            $stEstIns->bindValue(':id', (int)$row['ID'], PDO::PARAM_INT);
            $stEstIns->bindValue(':nome', $nomeEstadio, PDO::PARAM_STR);
            $stEstIns->bindValue(':cap', (int)($row['Capacidade'] ?? 0), PDO::PARAM_INT);
            $stEstIns->bindValue(':clima', (int)($row['Clima'] ?? 0), PDO::PARAM_INT);
            $stEstIns->bindValue(':alt', (int)($row['Altitude'] ?? 0), PDO::PARAM_INT);
            $stEstIns->bindValue(':cald', (int)($row['Caldeirao'] ?? 0), PDO::PARAM_INT);
            $stEstIns->execute();

            if (!empty($row['Clima'])) {
                $syncClima((int)$row['Clima']);
            }

            return true;
        } catch (\Throwable $e) {
            error_log("Erro em sincronizarEstadioDoMariaDBParaSQLite para estádio #{$idEstadio}: " . $e->getMessage());
            return false;
        }
    }
}


