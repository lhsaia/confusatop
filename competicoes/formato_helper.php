<?php
/**
 * Helper compartilhado para formatos avançados de competição:
 * - Tipo 3: Conferências + Playoffs (estilo EUA)
 * - Tipo 4: Pontos Corridos com Split (Grupo do Título / Rebaixamento)
 *
 * Compatível com PHP 7.2+.
 */

if (!function_exists('garantirColunaConfigFormato')) {
    /**
     * Garante que a coluna `config_formato` exista na tabela `competicao_opcoes`.
     *
     * @param PDO $db
     * @return void
     */
    function garantirColunaConfigFormato($db) {
        static $checked = false;
        if ($checked || !$db) {
            return;
        }
        $checked = true;
        try {
            $stmt = $db->query("SHOW COLUMNS FROM competicao_opcoes LIKE 'config_formato'");
            if ($stmt && !$stmt->fetch(PDO::FETCH_ASSOC)) {
                $db->exec("ALTER TABLE competicao_opcoes ADD COLUMN config_formato TEXT NULL");
            }
        } catch (\Throwable $e) {
            // Silencioso caso não tenha permissão de DDL; leitura/escrita tratarão fallback
        }
    }
}

if (!function_exists('normalizarConfigFormato')) {
    /**
     * Normaliza o JSON/array de configuração específica de formato (Tipos 3 e 4).
     *
     * @param mixed $raw
     * @param int $tipoCompeticao
     * @param mixed $anoCompeticao
     * @return array
     */
    function normalizarConfigFormato($raw, $tipoCompeticao = 0, $anoCompeticao = null) {
        $data = [];
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        } elseif (is_array($raw)) {
            $data = $raw;
        }

        $anoNum = is_numeric($anoCompeticao) ? intval($anoCompeticao) : intval(date('Y'));
        $cruzamentoDefault = ($anoNum % 2 !== 0) ? 'alternado' : 'padrao';

        $conf1Nome = 'Conferência Leste';
        $conf2Nome = 'Conferência Oeste';
        $divA = 'Divisão A';
        $divB = 'Divisão B';
        $divC = 'Divisão C';
        $divD = 'Divisão D';

        if (isset($data['conferencias']) && is_array($data['conferencias'])) {
            if (!empty($data['conferencias']['1']['nome'])) {
                $conf1Nome = trim(strip_tags((string)$data['conferencias']['1']['nome']));
            }
            if (!empty($data['conferencias']['2']['nome'])) {
                $conf2Nome = trim(strip_tags((string)$data['conferencias']['2']['nome']));
            }
            if (!empty($data['conferencias']['1']['divisoes']['A'])) {
                $divA = trim(strip_tags((string)$data['conferencias']['1']['divisoes']['A']));
            }
            if (!empty($data['conferencias']['1']['divisoes']['B'])) {
                $divB = trim(strip_tags((string)$data['conferencias']['1']['divisoes']['B']));
            }
            if (!empty($data['conferencias']['2']['divisoes']['C'])) {
                $divC = trim(strip_tags((string)$data['conferencias']['2']['divisoes']['C']));
            }
            if (!empty($data['conferencias']['2']['divisoes']['D'])) {
                $divD = trim(strip_tags((string)$data['conferencias']['2']['divisoes']['D']));
            }
        }

        $cruzamento = isset($data['cruzamento_interconf']) ? strtolower(trim((string)$data['cruzamento_interconf'])) : $cruzamentoDefault;
        if ($cruzamento !== 'padrao' && $cruzamento !== 'alternado') {
            $cruzamento = $cruzamentoDefault;
        }

        $finalMando = isset($data['final_mando']) ? strtolower(trim((string)$data['final_mando'])) : 'neutro';
        if ($finalMando !== 'neutro' && $finalMando !== 'melhor_seed') {
            $finalMando = 'neutro';
        }

        $avancoAuto = isset($data['avanco_automatico']) ? (intval($data['avanco_automatico']) === 1 ? 1 : 0) : 1;
        $turnosPosSplit = isset($data['turnos_pos_split']) ? intval($data['turnos_pos_split']) : 1;
        if ($turnosPosSplit < 1 || $turnosPosSplit > 2) {
            $turnosPosSplit = 1;
        }

        $divisoesTimes = [];
        if (isset($data['divisoes_times']) && is_array($data['divisoes_times'])) {
            foreach ($data['divisoes_times'] as $tid => $divLetter) {
                $tidInt = intval($tid);
                $dUp = strtoupper(trim((string)$divLetter));
                if ($tidInt !== 0 && in_array($dUp, ['A', 'B', 'C', 'D'], true)) {
                    $divisoesTimes[(string)$tidInt] = $dUp;
                }
            }
        }

        $splitGrupos = ['T' => [], 'R' => []];
        if (isset($data['split_grupos']) && is_array($data['split_grupos'])) {
            foreach (['T', 'R'] as $gKey) {
                if (isset($data['split_grupos'][$gKey]) && is_array($data['split_grupos'][$gKey])) {
                    foreach ($data['split_grupos'][$gKey] as $tid) {
                        $tidInt = intval($tid);
                        if ($tidInt !== 0 && !in_array($tidInt, $splitGrupos[$gKey], true)) {
                            $splitGrupos[$gKey][] = $tidInt;
                        }
                    }
                }
            }
        }

        return [
            'conferencias' => [
                '1' => [
                    'nome' => $conf1Nome !== '' ? $conf1Nome : 'Conferência Leste',
                    'divisoes' => [
                        'A' => $divA !== '' ? $divA : 'Divisão A',
                        'B' => $divB !== '' ? $divB : 'Divisão B'
                    ]
                ],
                '2' => [
                    'nome' => $conf2Nome !== '' ? $conf2Nome : 'Conferência Oeste',
                    'divisoes' => [
                        'C' => $divC !== '' ? $divC : 'Divisão C',
                        'D' => $divD !== '' ? $divD : 'Divisão D'
                    ]
                ]
            ],
            'cruzamento_interconf' => $cruzamento,
            'final_mando' => $finalMando,
            'avanco_automatico' => $avancoAuto,
            'turnos_pos_split' => $turnosPosSplit,
            'divisoes_times' => $divisoesTimes,
            'split_grupos' => $splitGrupos
        ];
    }
}

if (!function_exists('gerarGradeRoundRobinBerger')) {
    /**
     * Gera um turno completo (todos contra todos) via algoritmo de Berger.
     *
     * @param array $teams Lista de IDs ou placeholders
     * @return array Lista de rodadas, cada uma com pares ['home' => ..., 'away' => ...]
     */
    function gerarGradeRoundRobinBerger($teams) {
        $teams = array_values($teams);
        $numTeams = count($teams);
        if ($numTeams < 2) {
            return [];
        }

        $pivot = null;
        $teamsToDraw = $teams;
        if ($numTeams % 2 === 0) {
            $pivot = array_shift($teamsToDraw);
        }

        $matchdays = ($numTeams % 2 === 0) ? ($numTeams - 1) : $numTeams;
        $schedule = [];

        for ($i = 0; $i < $matchdays; $i++) {
            $matchday = [];
            $size = count($teamsToDraw);
            $half = (int)($size / 2);

            for ($j = 0; $j <= $half; $j++) {
                if ($numTeams % 2 === 1 && $j === $half) {
                    continue; // Bye
                }
                $team1 = $teamsToDraw[$j];
                if ($numTeams % 2 === 0 && $j === $half) {
                    if ($i % 2 === 1) {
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
            $schedule[] = $matchday;

            $rotationFactor = (int)($numTeams / 2);
            if ($numTeams % 2 === 1) {
                $rotationFactor++;
            }
            for ($r = 0; $r < $rotationFactor; $r++) {
                $temp = array_shift($teamsToDraw);
                array_push($teamsToDraw, $temp);
            }
        }

        return $schedule;
    }
}

if (!function_exists('gerarGradeConferencias')) {
    /**
     * Gera a grade completa da temporada regular (4N - 2 rodadas) para 2 conferências e 4 divisões (A, B, C, D).
     * - 2x intra-divisão (ida e volta)
     * - 1x intra-conferência (A×B e C×D)
     * - 1x inter-conferência (padrao: A×C e B×D | alternado: A×D e B×C)
     * Garante equilíbrio exato de mandos (2N-1 casa / 2N-1 fora) para N par ou ímpar.
     *
     * @param array $divisionsMap ['A' => [...], 'B' => [...], 'C' => [...], 'D' => [...]]
     * @param string $cruzamento 'padrao' ou 'alternado'
     * @return array Lista de rodadas
     */
    function gerarGradeConferencias($divisionsMap, $cruzamento = 'padrao') {
        $divs = ['A', 'B', 'C', 'D'];
        $n = null;
        foreach ($divs as $d) {
            if (!isset($divisionsMap[$d]) || !is_array($divisionsMap[$d]) || count($divisionsMap[$d]) < 2) {
                return [];
            }
            $divisionsMap[$d] = array_values($divisionsMap[$d]);
            if ($n === null) {
                $n = count($divisionsMap[$d]);
            } elseif (count($divisionsMap[$d]) !== $n) {
                return [];
            }
        }

        $cruzamento = ($cruzamento === 'alternado') ? 'alternado' : 'padrao';
        $ceilHalf = (int)ceil($n / 2);

        // Bloco 1: Intra-divisão (Ida)
        $divSchedules = [];
        foreach ($divs as $d) {
            $divSchedules[$d] = gerarGradeRoundRobinBerger($divisionsMap[$d]);
        }
        $numDivRounds = count($divSchedules['A']);

        $rounds = [];
        for ($m = 0; $m < $numDivRounds; $m++) {
            $dayMatches = [];
            foreach ($divs as $d) {
                if (isset($divSchedules[$d][$m])) {
                    foreach ($divSchedules[$d][$m] as $mt) {
                        $dayMatches[] = [
                            'home' => $mt['home'],
                            'away' => $mt['away'],
                            'tipo_jogo' => 'div'
                        ];
                    }
                }
            }
            $rounds[] = $dayMatches;
        }

        // Bloco 2: Intra-conferência (1 turno: A×B e C×D)
        for ($r = 0; $r < $n; $r++) {
            $dayMatches = [];
            for ($i = 0; $i < $n; $i++) {
                $tA = $divisionsMap['A'][$i];
                $tB = $divisionsMap['B'][($i + $r) % $n];
                if ($r < $ceilHalf) {
                    $dayMatches[] = ['home' => $tA, 'away' => $tB, 'tipo_jogo' => 'conf'];
                } else {
                    $dayMatches[] = ['home' => $tB, 'away' => $tA, 'tipo_jogo' => 'conf'];
                }

                $tC = $divisionsMap['C'][$i];
                $tD = $divisionsMap['D'][($i + $r) % $n];
                if ($cruzamento === 'padrao') {
                    // C×D: D joga em casa nas primeiras ceilHalf rodadas para compensar bloco interconferência
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tD, 'away' => $tC, 'tipo_jogo' => 'conf'];
                    } else {
                        $dayMatches[] = ['home' => $tC, 'away' => $tD, 'tipo_jogo' => 'conf'];
                    }
                } else {
                    // alternado: C joga em casa nas primeiras ceilHalf rodadas
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tC, 'away' => $tD, 'tipo_jogo' => 'conf'];
                    } else {
                        $dayMatches[] = ['home' => $tD, 'away' => $tC, 'tipo_jogo' => 'conf'];
                    }
                }
            }
            $rounds[] = $dayMatches;
        }

        // Bloco 3: Inter-conferência (1 turno cruzado)
        for ($r = 0; $r < $n; $r++) {
            $dayMatches = [];
            for ($i = 0; $i < $n; $i++) {
                if ($cruzamento === 'padrao') {
                    // A×C e B×D
                    $tA = $divisionsMap['A'][$i];
                    $tC = $divisionsMap['C'][($i + $r) % $n];
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tC, 'away' => $tA, 'tipo_jogo' => 'inter'];
                    } else {
                        $dayMatches[] = ['home' => $tA, 'away' => $tC, 'tipo_jogo' => 'inter'];
                    }

                    $tB = $divisionsMap['B'][$i];
                    $tD = $divisionsMap['D'][($i + $r) % $n];
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tB, 'away' => $tD, 'tipo_jogo' => 'inter'];
                    } else {
                        $dayMatches[] = ['home' => $tD, 'away' => $tB, 'tipo_jogo' => 'inter'];
                    }
                } else {
                    // alternado: A×D e B×C
                    $tA = $divisionsMap['A'][$i];
                    $tD = $divisionsMap['D'][($i + $r) % $n];
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tD, 'away' => $tA, 'tipo_jogo' => 'inter'];
                    } else {
                        $dayMatches[] = ['home' => $tA, 'away' => $tD, 'tipo_jogo' => 'inter'];
                    }

                    $tB = $divisionsMap['B'][$i];
                    $tC = $divisionsMap['C'][($i + $r) % $n];
                    if ($r < $ceilHalf) {
                        $dayMatches[] = ['home' => $tB, 'away' => $tC, 'tipo_jogo' => 'inter'];
                    } else {
                        $dayMatches[] = ['home' => $tC, 'away' => $tB, 'tipo_jogo' => 'inter'];
                    }
                }
            }
            $rounds[] = $dayMatches;
        }

        // Bloco 4: Intra-divisão (Volta — inversão exata do Bloco 1)
        for ($m = 0; $m < $numDivRounds; $m++) {
            $dayMatches = [];
            foreach ($divs as $d) {
                if (isset($divSchedules[$d][$m])) {
                    foreach ($divSchedules[$d][$m] as $mt) {
                        $dayMatches[] = [
                            'home' => $mt['away'],
                            'away' => $mt['home'],
                            'tipo_jogo' => 'div'
                        ];
                    }
                }
            }
            $rounds[] = $dayMatches;
        }

        return $rounds;
    }
}

if (!function_exists('gerarGradePosSplit')) {
    /**
     * Gera as rodadas pós-split para um subgrupo (Título ou Rebaixamento),
     * invertendo automaticamente o mando da 1ª fase no 1º turno do split.
     *
     * @param array $teamIds
     * @param array $jogosFase1 Lista de jogos da 1ª fase contendo timeA_id e timeB_id
     * @param int $turnosPosSplit 1 ou 2
     * @return array
     */
    function gerarGradePosSplit($teamIds, $jogosFase1, $turnosPosSplit = 1) {
        $teamIds = array_values($teamIds);
        if (count($teamIds) < 2) {
            return [];
        }

        $turnosPosSplit = ($turnosPosSplit >= 2) ? 2 : 1;

        $fase1Mandante = [];
        if (is_array($jogosFase1)) {
            foreach ($jogosFase1 as $jg) {
                $tA = intval($jg['timeA_id'] ?? 0);
                $tB = intval($jg['timeB_id'] ?? 0);
                if ($tA !== 0 && $tB !== 0) {
                    $minId = min($tA, $tB);
                    $maxId = max($tA, $tB);
                    $fase1Mandante[$minId . '_' . $maxId] = $tA;
                }
            }
        }

        $baseSchedule = gerarGradeRoundRobinBerger($teamIds);
        $roundsTurn1 = [];

        foreach ($baseSchedule as $matchday) {
            $dayMatches = [];
            foreach ($matchday as $m) {
                $t1 = intval($m['home']);
                $t2 = intval($m['away']);
                $pairKey = min($t1, $t2) . '_' . max($t1, $t2);
                if (isset($fase1Mandante[$pairKey])) {
                    if ($fase1Mandante[$pairKey] === $t1) {
                        $home = $t2;
                        $away = $t1;
                    } else {
                        $home = $t1;
                        $away = $t2;
                    }
                } else {
                    $home = $t1;
                    $away = $t2;
                }
                $dayMatches[] = ['home' => $home, 'away' => $away];
            }
            $roundsTurn1[] = $dayMatches;
        }

        $allRounds = $roundsTurn1;
        if ($turnosPosSplit === 2) {
            foreach ($roundsTurn1 as $dayMatches) {
                $invMatches = [];
                foreach ($dayMatches as $m) {
                    $invMatches[] = ['home' => $m['away'], 'away' => $m['home']];
                }
                $allRounds[] = $invMatches;
            }
        }

        return $allRounds;
    }
}

if (!function_exists('extrairRegrasPontuacao')) {
    /**
     * Extrai os pontos por vitória e empate das opções da competição (padrão 3 e 1, faixa 0..20).
     *
     * @param array|null $options
     * @return array ['vitoria' => int, 'empate' => int]
     */
    function extrairRegrasPontuacao($options = null) {
        $vitoria = 3;
        $empate = 1;
        if (is_array($options)) {
            if (isset($options['pontos_vitoria']) && $options['pontos_vitoria'] !== '' && $options['pontos_vitoria'] !== null) {
                $vitoria = max(0, min(20, intval($options['pontos_vitoria'])));
            }
            if (isset($options['pontos_empate']) && $options['pontos_empate'] !== '' && $options['pontos_empate'] !== null) {
                $empate = max(0, min(20, intval($options['pontos_empate'])));
            }
        }
        return ['vitoria' => $vitoria, 'empate' => $empate];
    }
}

if (!function_exists('ordenarClassificacaoPorCriterios')) {
    /**
     * Ordena uma tabela de classificação respeitando os critérios configurados nas opções (`SG,GP,VI,CD`).
     *
     * @param array $tabela Lista de linhas com chaves: id, pontos, vitorias, gp, gc (sg calculado automaticamente)
     * @param array $jogosConcluidos Jogos concluídos usados para Confronto Direto (CD)
     * @param string $desempateStr Ex: 'SG,GP,VI,CD'
     * @param int $pontosVitoria Pontos atribuídos por vitória no confronto direto
     * @param int $pontosEmpate Pontos atribuídos por empate no confronto direto
     * @return array
     */
    function ordenarClassificacaoPorCriterios($tabela, $jogosConcluidos = [], $desempateStr = 'SG,GP,VI,CD', $pontosVitoria = 3, $pontosEmpate = 1) {
        $pontosVitoria = max(0, min(20, intval($pontosVitoria)));
        $pontosEmpate = max(0, min(20, intval($pontosEmpate)));
        $rows = array_values($tabela);
        foreach ($rows as &$row) {
            $row['gp'] = intval($row['gp'] ?? 0);
            $row['gc'] = intval($row['gc'] ?? 0);
            $row['sg'] = $row['gp'] - $row['gc'];
            $row['pontos'] = intval($row['pontos'] ?? 0);
            $row['vitorias'] = intval($row['vitorias'] ?? 0);
        }
        unset($row);

        $criterios = [];
        $rawParts = explode(',', strtoupper((string)$desempateStr));
        foreach ($rawParts as $part) {
            $p = trim($part);
            if (in_array($p, ['SG', 'GP', 'VI', 'CD'], true) && !in_array($p, $criterios, true)) {
                $criterios[] = $p;
            }
        }
        foreach (['SG', 'GP', 'VI', 'CD'] as $defCrit) {
            if (!in_array($defCrit, $criterios, true)) {
                $criterios[] = $defCrit;
            }
        }

        // Pré-computar confronto direto par-a-par
        $h2h = [];
        if (is_array($jogosConcluidos)) {
            foreach ($jogosConcluidos as $jg) {
                $idA = intval($jg['timeA_id'] ?? 0);
                $idB = intval($jg['timeB_id'] ?? 0);
                if ($idA === 0 || $idB === 0 || $idA === $idB) {
                    continue;
                }
                $gA = intval($jg['timeA_gols'] ?? 0);
                $gB = intval($jg['timeB_gols'] ?? 0);

                if (!isset($h2h[$idA][$idB])) {
                    $h2h[$idA][$idB] = ['pts' => 0, 'gp' => 0, 'gc' => 0, 'jogos' => 0];
                }
                if (!isset($h2h[$idB][$idA])) {
                    $h2h[$idB][$idA] = ['pts' => 0, 'gp' => 0, 'gc' => 0, 'jogos' => 0];
                }

                $h2h[$idA][$idB]['jogos']++;
                $h2h[$idB][$idA]['jogos']++;
                $h2h[$idA][$idB]['gp'] += $gA;
                $h2h[$idA][$idB]['gc'] += $gB;
                $h2h[$idB][$idA]['gp'] += $gB;
                $h2h[$idB][$idA]['gc'] += $gA;

                if ($gA > $gB) {
                    $h2h[$idA][$idB]['pts'] += $pontosVitoria;
                } elseif ($gB > $gA) {
                    $h2h[$idB][$idA]['pts'] += $pontosVitoria;
                } else {
                    $h2h[$idA][$idB]['pts'] += $pontosEmpate;
                    $h2h[$idB][$idA]['pts'] += $pontosEmpate;
                }
            }
        }

        usort($rows, function($a, $b) use ($criterios, $h2h) {
            if ($a['pontos'] !== $b['pontos']) {
                return $b['pontos'] - $a['pontos'];
            }

            $idA = intval($a['id'] ?? 0);
            $idB = intval($b['id'] ?? 0);

            foreach ($criterios as $crit) {
                if ($crit === 'SG') {
                    if ($a['sg'] !== $b['sg']) {
                        return $b['sg'] - $a['sg'];
                    }
                } elseif ($crit === 'GP') {
                    if ($a['gp'] !== $b['gp']) {
                        return $b['gp'] - $a['gp'];
                    }
                } elseif ($crit === 'VI') {
                    if ($a['vitorias'] !== $b['vitorias']) {
                        return $b['vitorias'] - $a['vitorias'];
                    }
                } elseif ($crit === 'CD') {
                    if (isset($h2h[$idA][$idB]) && $h2h[$idA][$idB]['jogos'] > 0) {
                        $recA = $h2h[$idA][$idB];
                        $recB = $h2h[$idB][$idA];
                        if ($recA['pts'] !== $recB['pts']) {
                            return $recB['pts'] - $recA['pts'];
                        }
                        $sgA = $recA['gp'] - $recA['gc'];
                        $sgB = $recB['gp'] - $recB['gc'];
                        if ($sgA !== $sgB) {
                            return $sgB - $sgA;
                        }
                        if ($recA['gp'] !== $recB['gp']) {
                            return $recB['gp'] - $recA['gp'];
                        }
                    }
                }
            }

            return $idA - $idB;
        });

        return array_values($rows);
    }
}

if (!function_exists('resolverMapaDivisoesConferencias')) {
    /**
     * Resolve o mapa [teamId => 'A'|'B'|'C'|'D'] a partir de `competicao_times.slot` e fallback de `config_formato`.
     *
     * @param PDO $db
     * @param int $idCompeticao
     * @param array $options
     * @param array $configFormato
     * @return array
     */
    function resolverMapaDivisoesConferencias($db, $idCompeticao, $options = [], $configFormato = []) {
        $map = [];
        $idCompeticao = intval($idCompeticao);

        if ($db && $idCompeticao > 0) {
            try {
                $stmt = $db->prepare("SELECT codigo_time, has_team, id_time_portal, slot FROM competicao_times WHERE id_competicao = :idComp ORDER BY codigo_time ASC");
                $stmt->execute([':idComp' => $idCompeticao]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $numTimes = isset($options['numero_times']) ? intval($options['numero_times']) : count($rows);
                $nPorDiv = max(2, intdiv(max(8, $numTimes), 4));
                $divs = ['A', 'B', 'C', 'D'];

                foreach ($rows as $r) {
                    $cod = intval($r['codigo_time']);
                    $teamId = 0;
                    if (!empty($r['id_time_portal']) && intval($r['id_time_portal']) > 0) {
                        $teamId = intval($r['id_time_portal']);
                    } elseif (isset($r['has_team']) && ($r['has_team'] == 1 || $r['has_team'] == '1')) {
                        $teamId = -1 * abs($cod);
                    }
                    if ($teamId === 0) {
                        continue;
                    }

                    $slotStr = trim((string)($r['slot'] ?? ''));
                    if (preg_match('/^([ABCD])\s*(\d+)$/i', $slotStr, $m)) {
                        $map[$teamId] = strtoupper($m[1]);
                    } elseif (isset($configFormato['divisoes_times'][(string)$teamId])) {
                        $map[$teamId] = $configFormato['divisoes_times'][(string)$teamId];
                    } else {
                        // Fallback posicional pela vaga
                        $idxDiv = intdiv(max(0, $cod - 1), $nPorDiv);
                        if ($idxDiv >= 0 && $idxDiv < 4) {
                            $map[$teamId] = $divs[$idxDiv];
                        }
                    }
                }
            } catch (\Throwable $e) {}
        }

        if (isset($configFormato['divisoes_times']) && is_array($configFormato['divisoes_times'])) {
            foreach ($configFormato['divisoes_times'] as $tidStr => $divLetter) {
                $tidInt = intval($tidStr);
                if ($tidInt !== 0 && !isset($map[$tidInt]) && in_array($divLetter, ['A', 'B', 'C', 'D'], true)) {
                    $map[$tidInt] = $divLetter;
                }
            }
        }

        return $map;
    }
}

if (!function_exists('calcularClassificacaoConferencias')) {
    /**
     * Calcula a classificação das 4 divisões, das 2 conferências (com Seeds #1..#4 e Wild Cards)
     * e a classificação geral da temporada regular (fase = 2).
     *
     * @param array $jogosConcluidosFase2 Jogos já concluídos e reveláveis da fase 2
     * @param array $teamDivisionsMap [teamId => 'A'|'B'|'C'|'D']
     * @param array $clubesMap [teamId => ['Nome' => ..., 'Escudo' => ..., 'TresLetras' => ...]]
     * @param string $desempateStr
     * @param int $pontosVitoria
     * @param int $pontosEmpate
     * @return array
     */
    function calcularClassificacaoConferencias($jogosConcluidosFase2, $teamDivisionsMap, $clubesMap = [], $desempateStr = 'SG,GP,VI,CD', $pontosVitoria = 3, $pontosEmpate = 1) {
        $pontosVitoria = max(0, min(20, intval($pontosVitoria)));
        $pontosEmpate = max(0, min(20, intval($pontosEmpate)));
        $stats = [];

        $initTeam = function($tId) use (&$stats, $teamDivisionsMap, $clubesMap) {
            $tId = intval($tId);
            if ($tId === 0 || isset($stats[$tId])) {
                return;
            }
            $c = isset($clubesMap[$tId]) ? $clubesMap[$tId] : null;
            $nome = $c ? ($c['Nome'] ?? ($c['nome'] ?? ('Time ' . $tId))) : ('Time ' . $tId);
            $escudo = $c ? ($c['Escudo'] ?? ($c['escudo'] ?? '0.png')) : '0.png';
            $sigla = $c ? ($c['TresLetras'] ?? ($c['sigla'] ?? '')) : '';
            $div = isset($teamDivisionsMap[$tId]) ? $teamDivisionsMap[$tId] : 'A';
            $conf = ($div === 'A' || $div === 'B') ? '1' : '2';

            $stats[$tId] = [
                'id' => $tId,
                'nome' => $nome,
                'escudo' => !empty($escudo) ? $escudo : '0.png',
                'sigla' => $sigla,
                'divisao' => $div,
                'conferencia' => $conf,
                'jogos' => 0,
                'pontos' => 0,
                'vitorias' => 0,
                'empates' => 0,
                'derrotas' => 0,
                'gp' => 0,
                'gc' => 0,
                'sg' => 0,
                'seed' => null,
                'lider_divisao' => false,
                'wild_card' => false
            ];
        };

        foreach ($teamDivisionsMap as $tId => $div) {
            $initTeam($tId);
        }

        $jogosReg = [];
        if (is_array($jogosConcluidosFase2)) {
            foreach ($jogosConcluidosFase2 as $j) {
                if (intval($j['fase'] ?? 2) !== 2) {
                    continue;
                }
                $idA = intval($j['timeA_id'] ?? 0);
                $idB = intval($j['timeB_id'] ?? 0);
                if ($idA === 0 || $idB === 0) {
                    continue;
                }
                $initTeam($idA);
                $initTeam($idB);

                $gA = intval($j['timeA_gols'] ?? 0);
                $gB = intval($j['timeB_gols'] ?? 0);

                $stats[$idA]['jogos']++;
                $stats[$idB]['jogos']++;
                $stats[$idA]['gp'] += $gA;
                $stats[$idA]['gc'] += $gB;
                $stats[$idB]['gp'] += $gB;
                $stats[$idB]['gc'] += $gA;

                if ($gA > $gB) {
                    $stats[$idA]['pontos'] += $pontosVitoria;
                    $stats[$idA]['vitorias']++;
                    $stats[$idB]['derrotas']++;
                } elseif ($gB > $gA) {
                    $stats[$idB]['pontos'] += $pontosVitoria;
                    $stats[$idB]['vitorias']++;
                    $stats[$idA]['derrotas']++;
                } else {
                    $stats[$idA]['pontos'] += $pontosEmpate;
                    $stats[$idB]['pontos'] += $pontosEmpate;
                    $stats[$idA]['empates']++;
                    $stats[$idB]['empates']++;
                }
                $jogosReg[] = $j;
            }
        }

        $divisoes = ['A' => [], 'B' => [], 'C' => [], 'D' => []];
        foreach ($stats as $tId => $row) {
            $div = $row['divisao'];
            if (!isset($divisoes[$div])) {
                $divisoes[$div] = [];
            }
            $divisoes[$div][] = $row;
        }

        foreach ($divisoes as $d => $lista) {
            $divisoes[$d] = ordenarClassificacaoPorCriterios($lista, $jogosReg, $desempateStr, $pontosVitoria, $pontosEmpate);
            if (!empty($divisoes[$d])) {
                $divisoes[$d][0]['lider_divisao'] = true;
            }
        }

        $confDefs = [
            '1' => ['A', 'B'],
            '2' => ['C', 'D']
        ];

        $conferencias = ['1' => [], '2' => []];
        $seeds = ['1' => [], '2' => []];
        $seedByTeamId = [];

        foreach ($confDefs as $confId => $divKeys) {
            $leaders = [];
            $nonLeaders = [];

            foreach ($divKeys as $dk) {
                $divList = $divisoes[$dk];
                foreach ($divList as $idx => $row) {
                    if ($idx === 0) {
                        $row['lider_divisao'] = true;
                        $leaders[] = $row;
                    } else {
                        $row['lider_divisao'] = false;
                        $nonLeaders[] = $row;
                    }
                }
            }

            $leadersSorted = ordenarClassificacaoPorCriterios($leaders, $jogosReg, $desempateStr, $pontosVitoria, $pontosEmpate);
            $nonLeadersSorted = ordenarClassificacaoPorCriterios($nonLeaders, $jogosReg, $desempateStr, $pontosVitoria, $pontosEmpate);

            $seedNum = 1;
            foreach ($leadersSorted as &$lRow) {
                $lRow['seed'] = $seedNum;
                $seeds[$confId][$seedNum] = $lRow;
                $seedByTeamId[(int)$lRow['id']] = $seedNum;
                $seedNum++;
            }
            unset($lRow);

            foreach ($nonLeadersSorted as $idxNl => &$nlRow) {
                if ($idxNl < 2) {
                    $nlRow['wild_card'] = true;
                    $nlRow['seed'] = $seedNum;
                    $seeds[$confId][$seedNum] = $nlRow;
                    $seedByTeamId[(int)$nlRow['id']] = $seedNum;
                    $seedNum++;
                }
            }
            unset($nlRow);

            $conferencias[$confId] = array_merge($leadersSorted, $nonLeadersSorted);
        }

        // Atualizar flags de seed nas divisões também
        foreach ($divisoes as $d => &$dList) {
            foreach ($dList as &$row) {
                $tid = (int)$row['id'];
                if (isset($seedByTeamId[$tid])) {
                    $row['seed'] = $seedByTeamId[$tid];
                    if ($row['seed'] >= 3) {
                        $row['wild_card'] = true;
                    }
                }
            }
            unset($row);
        }
        unset($dList);

        $geral = ordenarClassificacaoPorCriterios(array_values($stats), $jogosReg, $desempateStr, $pontosVitoria, $pontosEmpate);

        return [
            'divisoes' => $divisoes,
            'conferencias' => $conferencias,
            'seeds' => $seeds,
            'seed_by_team' => $seedByTeamId,
            'geral' => $geral
        ];
    }
}
?>
