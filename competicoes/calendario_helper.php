<?php
/**
 * Helper compartilhado para agendamento de datas por rodada/fase nas competições.
 * Compatível com PHP 7.2+.
 */

if (!function_exists('isValidCalendarDateYmd')) {
    /**
     * Valida uma string de data no formato YYYY-MM-DD.
     *
     * @param mixed $dateStr
     * @return bool
     */
    function isValidCalendarDateYmd($dateStr) {
        if (!is_string($dateStr)) {
            return false;
        }
        $dateStr = trim($dateStr);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateStr, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
}

if (!function_exists('normalizarDatasRodadas')) {
    /**
     * Normaliza e valida a estrutura JSON/array de datas personalizadas por rodada e fase.
     *
     * @param mixed $raw
     * @return array
     */
    function normalizarDatasRodadas($raw) {
        $result = [
            'modo' => 'automatico',
            'rodadas' => [],
            'fases' => [],
            'bloqueios' => []
        ];

        if (empty($raw)) {
            return $result;
        }

        $data = $raw;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $result;
            }
            $data = $decoded;
        } elseif (!is_array($raw)) {
            return $result;
        }

        if (isset($data['modo']) && strtolower(trim((string)$data['modo'])) === 'personalizado') {
            $result['modo'] = 'personalizado';
        }

        if (isset($data['rodadas']) && is_array($data['rodadas'])) {
            foreach ($data['rodadas'] as $k => $v) {
                $kStr = trim((string)$k);
                $vStr = is_string($v) ? trim($v) : '';
                if (preg_match('/^[1-9]\d*$/', $kStr) && isValidCalendarDateYmd($vStr)) {
                    $result['rodadas'][$kStr] = $vStr;
                }
            }
        }

        if (isset($data['fases']) && is_array($data['fases'])) {
            foreach ($data['fases'] as $k => $v) {
                $kStr = trim((string)$k);
                $vStr = is_string($v) ? trim($v) : '';
                if (preg_match('/^(preliminar|\d+)_(ida|volta)$/', $kStr) && isValidCalendarDateYmd($vStr)) {
                    $result['fases'][$kStr] = $vStr;
                }
            }
        }

        if (isset($data['bloqueios']) && is_array($data['bloqueios'])) {
            $dedup = [];
            foreach ($data['bloqueios'] as $item) {
                $inicio = '';
                $fim = '';
                $label = '';

                if (is_string($item)) {
                    $inicio = trim($item);
                    $fim = $inicio;
                } elseif (is_array($item)) {
                    $inicio = isset($item['inicio']) ? trim((string)$item['inicio']) : '';
                    $fim = isset($item['fim']) ? trim((string)$item['fim']) : '';
                    $label = isset($item['label']) ? trim(strip_tags((string)$item['label'])) : '';
                } else {
                    continue;
                }

                if ($fim === '') {
                    $fim = $inicio;
                }
                if (!isValidCalendarDateYmd($inicio) || !isValidCalendarDateYmd($fim)) {
                    continue;
                }
                if ($fim < $inicio) {
                    $tmp = $inicio;
                    $inicio = $fim;
                    $fim = $tmp;
                }
                if ($label !== '') {
                    $label = function_exists('mb_substr') ? mb_substr($label, 0, 60, 'UTF-8') : substr($label, 0, 60);
                }

                $dedupKey = $inicio . '|' . $fim;
                if (!isset($dedup[$dedupKey])) {
                    $dedup[$dedupKey] = [
                        'inicio' => $inicio,
                        'fim' => $fim,
                        'label' => $label
                    ];
                } elseif ($dedup[$dedupKey]['label'] === '' && $label !== '') {
                    $dedup[$dedupKey]['label'] = $label;
                }
            }

            if (!empty($dedup)) {
                $bloqueiosList = array_values($dedup);
                usort($bloqueiosList, function($a, $b) {
                    $cmpInicio = strcmp($a['inicio'], $b['inicio']);
                    if ($cmpInicio !== 0) {
                        return $cmpInicio;
                    }
                    return strcmp($a['fim'], $b['fim']);
                });
                $result['bloqueios'] = $bloqueiosList;
            }
        }

        return $result;
    }
}

if (!function_exists('isDateBlockedYmd')) {
    /**
     * Verifica se uma data (YYYY-MM-DD ou YYYY-MM-DD HH:MM:SS) cai dentro de algum intervalo bloqueado.
     *
     * @param string $ymd
     * @param array $bloqueios
     * @return bool
     */
    function isDateBlockedYmd($ymd, $bloqueios) {
        if (!is_string($ymd) || empty($bloqueios) || !is_array($bloqueios)) {
            return false;
        }
        $dateOnly = substr(trim($ymd), 0, 10);
        if (!isValidCalendarDateYmd($dateOnly)) {
            return false;
        }
        foreach ($bloqueios as $b) {
            if (!is_array($b) || empty($b['inicio'])) {
                continue;
            }
            $inicio = $b['inicio'];
            $fim = !empty($b['fim']) ? $b['fim'] : $inicio;
            if ($dateOnly >= $inicio && $dateOnly <= $fim) {
                return true;
            }
        }
        return false;
    }
}

if (!class_exists('CompetitionMatchScheduler')) {
    /**
     * Scheduler inteligente para cálculo de datas e horários das partidas,
     * suportando modo automático por intervalo e datas personalizadas por rodada/fase.
     */
    class CompetitionMatchScheduler {
        private $startDate;
        private $maxGamesPerDay;
        private $allowedDaysOfWeek; // array de inteiros 0 (Dom) a 6 (Sab), vazio = qualquer dia
        private $intervalValue;
        private $intervalUnit; // 'semanas' ou 'dias'
        private $timesOfDay; // array de strings '16:00:00', '19:00:00', etc.

        private $customMode = false;
        private $customRodadas = [];
        private $customFases = [];
        private $blockedRanges = [];
        private $hasStarted = false;

        private $currentDayTimestamp;
        private $gamesScheduledToday = 0;
        private $timeIndexToday = 0;

        public function __construct($options) {
            if (!is_array($options)) {
                $options = [];
            }

            $rawStart = !empty($options['data_inicial']) ? $options['data_inicial'] : date("Y-m-d");
            $parsedStart = strtotime((string)$rawStart);
            $this->startDate = $parsedStart ? date("Y-m-d", $parsedStart) : date("Y-m-d");

            $this->maxGamesPerDay = isset($options['max_jogos_dia']) ? intval($options['max_jogos_dia']) : 0;

            $this->allowedDaysOfWeek = [];
            if (isset($options['dias_semana']) && trim((string)$options['dias_semana']) !== '') {
                $daysArr = explode(',', (string)$options['dias_semana']);
                foreach ($daysArr as $d) {
                    $d = trim($d);
                    if ($d !== '' && is_numeric($d)) {
                        $this->allowedDaysOfWeek[] = intval($d);
                    }
                }
            }

            $this->intervalUnit = (isset($options['intervalo_unidade']) && strtolower(trim((string)$options['intervalo_unidade'])) === 'dias') ? 'dias' : 'semanas';
            $this->intervalValue = (isset($options['intervalo_rodadas']) && intval($options['intervalo_rodadas']) > 0)
                ? intval($options['intervalo_rodadas'])
                : 1;

            $rawTimes = !empty($options['horarios_jogos']) ? (string)$options['horarios_jogos'] : '16:00';
            $timeParts = explode(',', $rawTimes);
            $this->timesOfDay = [];
            foreach ($timeParts as $tp) {
                $tClean = trim($tp);
                if (!empty($tClean)) {
                    if (preg_match('/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/', $tClean)) {
                        $this->timesOfDay[] = $tClean . ':00';
                    } elseif (preg_match('/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/', $tClean)) {
                        $this->timesOfDay[] = $tClean;
                    } else {
                        $this->timesOfDay[] = '16:00:00';
                    }
                }
            }
            if (empty($this->timesOfDay)) {
                $this->timesOfDay = ['16:00:00'];
            }

            $customCfg = normalizarDatasRodadas(isset($options['datas_rodadas']) ? $options['datas_rodadas'] : null);
            $this->customMode = ($customCfg['modo'] === 'personalizado');
            $this->customRodadas = $customCfg['rodadas'];
            $this->customFases = $customCfg['fases'];
            $this->blockedRanges = isset($customCfg['bloqueios']) ? $customCfg['bloqueios'] : [];

            // Posicionar na primeira data válida
            $startTs = strtotime($this->startDate . " 00:00:00");
            $this->currentDayTimestamp = $this->findNextValidDay($startTs, true);
            $this->gamesScheduledToday = 0;
            $this->timeIndexToday = 0;
            $this->hasStarted = false;
        }

        public function getBlockedRanges() {
            return $this->blockedRanges;
        }

        private function isBlockedTimestamp($ts) {
            return isDateBlockedYmd(date("Y-m-d", $ts), $this->blockedRanges);
        }

        public function isCustomMode() {
            return $this->customMode;
        }

        public function getCustomDate($type, $key) {
            $keyStr = trim((string)$key);
            if ($type === 'rodada') {
                return isset($this->customRodadas[$keyStr]) ? $this->customRodadas[$keyStr] : null;
            }
            if ($type === 'fase') {
                return isset($this->customFases[$keyStr]) ? $this->customFases[$keyStr] : null;
            }
            return null;
        }

        public function hasCustomDate($type, $key) {
            return $this->getCustomDate($type, $key) !== null;
        }

        /**
         * Posiciona o scheduler no início de uma rodada ou fase.
         * Se estiver em modo personalizado e existir data explícita para a chave, usa-a exatamente.
         * Caso contrário, segue a regra automática (mantendo a inicial na primeira chamada ou avançando).
         *
         * @param string $type 'rodada' ou 'fase'
         * @param string $key ex: '1', '3_ida', 'preliminar_volta'
         * @param bool $advanceIfUnset
         */
        public function startRound($type, $key, $advanceIfUnset = true) {
            if ($this->customMode) {
                $customDate = $this->getCustomDate($type, $key);
                if ($customDate !== null) {
                    $this->currentDayTimestamp = strtotime($customDate . " 00:00:00");
                    $this->gamesScheduledToday = 0;
                    $this->timeIndexToday = 0;
                    $this->hasStarted = true;
                    return;
                }
            }

            if ($this->hasStarted && $advanceIfUnset) {
                $this->advanceRound();
            }
            $this->hasStarted = true;
        }

        private function findNextValidDay($fromTimestamp, $inclusive = false) {
            $ts = $inclusive ? $fromTimestamp : strtotime("+1 day", $fromTimestamp);
            if (empty($this->allowedDaysOfWeek) && empty($this->blockedRanges)) {
                return $ts;
            }

            for ($i = 0; $i < 366; $i++) {
                $w = intval(date('w', $ts));
                $weekdayOk = empty($this->allowedDaysOfWeek) || in_array($w, $this->allowedDaysOfWeek, true);
                $notBlocked = !$this->isBlockedTimestamp($ts);
                if ($weekdayOk && $notBlocked) {
                    return $ts;
                }
                $ts = strtotime("+1 day", $ts);
            }
            return $ts;
        }

        public function getNextMatchDateTime() {
            // Se excedeu o máximo de jogos no dia atual (quando maxGamesPerDay > 0), avança para o próximo dia válido
            if ($this->maxGamesPerDay > 0 && $this->gamesScheduledToday >= $this->maxGamesPerDay) {
                $this->currentDayTimestamp = $this->findNextValidDay($this->currentDayTimestamp, false);
                $this->gamesScheduledToday = 0;
                $this->timeIndexToday = 0;
            }

            $timeStr = $this->timesOfDay[$this->timeIndexToday % count($this->timesOfDay)];
            $dateStr = date("Y-m-d", $this->currentDayTimestamp);

            $this->gamesScheduledToday++;
            $this->timeIndexToday++;

            return $dateStr . " " . $timeStr;
        }

        public function advanceRound() {
            // Avança pelo intervalo configurado (em dias ou semanas) a partir do dia atual
            $strtotimeUnit = ($this->intervalUnit === 'dias') ? 'days' : 'weeks';
            $nextTs = strtotime("+" . $this->intervalValue . " " . $strtotimeUnit, $this->currentDayTimestamp);

            // Encontra o próximo dia permitido a partir da nova data
            $this->currentDayTimestamp = $this->findNextValidDay($nextTs, true);
            $this->gamesScheduledToday = 0;
            $this->timeIndexToday = 0;
        }
    }
}

if (!function_exists('agruparJogosPorRodadaChave')) {
    /**
     * Identificador estável de um time na linha de jogo (suporta IDs reais, negativos e slots textuais).
     *
     * @param array $jogo
     * @param string $side 'A' ou 'B'
     * @return string
     */
    function _calendarioTeamKey($jogo, $side) {
        $idCol = ($side === 'A') ? 'timeA_id' : 'timeB_id';
        $nomeCol = ($side === 'A') ? 'timeA_nome' : 'timeB_nome';
        $tid = isset($jogo[$idCol]) ? intval($jogo[$idCol]) : 0;
        if ($tid !== 0) {
            return 'id:' . $tid;
        }
        $tnome = isset($jogo[$nomeCol]) ? strtolower(trim((string)$jogo[$nomeCol])) : '';
        if ($tnome !== '') {
            return 'nome:' . $tnome;
        }
        return 'unknown:' . $side . ':' . (isset($jogo['id']) ? intval($jogo['id']) : 0);
    }

    /**
     * Determina o peso de ordenação canônica de uma rodada_chave.
     *
     * @param string $rodadaChave
     * @return array
     */
    function _calendarioSortOrder($rodadaChave) {
        if ($rodadaChave === 'fase_preliminar_ida') {
            return [0, 0, 0];
        }
        if ($rodadaChave === 'fase_preliminar_volta') {
            return [0, 1, 0];
        }
        if (preg_match('/^rodada_(\d+)$/', $rodadaChave, $m)) {
            return [1, intval($m[1]), 0];
        }
        if (preg_match('/^fase_(\d+)_(ida|volta)$/', $rodadaChave, $m)) {
            $faseOrder = [11 => 1, 10 => 2, 9 => 3, 3 => 4, 4 => 5, 5 => 6, 8 => 7];
            $faseId = intval($m[1]);
            $pesoFase = isset($faseOrder[$faseId]) ? $faseOrder[$faseId] : (100 + $faseId);
            $pesoLeg = ($m[2] === 'ida') ? 0 : 1;
            return [2, $pesoFase, $pesoLeg];
        }
        return [3, 0, 0];
    }

    /**
     * Agrupa jogos existentes (ou de origem para espelhamento) por sua chave canônica de rodada/fase.
     * Usa rodada_chave salva quando disponível e infere deterministicamente para jogos legados.
     *
     * @param array $jogos
     * @param int $tipoCompeticao
     * @return array
     */
    function agruparJogosPorRodadaChave($jogos, $tipoCompeticao = 0) {
        if (empty($jogos) || !is_array($jogos)) {
            return [];
        }

        // Ordenação cronológica determinística antes de inferir rodadas legadas
        $sorted = array_values($jogos);
        usort($sorted, function($a, $b) {
            $da = isset($a['data']) ? (string)$a['data'] : '';
            $db = isset($b['data']) ? (string)$b['data'] : '';
            if ($da !== $db) {
                return strcmp($da, $db);
            }
            $ia = isset($a['id']) ? intval($a['id']) : 0;
            $ib = isset($b['id']) ? intval($b['id']) : 0;
            if ($ia === $ib) {
                return 0;
            }
            return ($ia < $ib) ? -1 : 1;
        });

        $groupsMap = [];
        $prelimPairCount = [];
        $knockoutOccCount = [];
        $groupRoundState = []; // [grupoKey => ['round' => int, 'used' => [teamKey => true]]]

        foreach ($sorted as $jogo) {
            $existingKey = isset($jogo['rodada_chave']) ? trim((string)$jogo['rodada_chave']) : '';
            $assignedKey = '';
            $type = 'rodada';
            $shortKey = '';

            if (preg_match('/^rodada_(\d+)$/', $existingKey, $m)) {
                $assignedKey = $existingKey;
                $type = 'rodada';
                $shortKey = $m[1];
            } elseif (preg_match('/^fase_((?:preliminar|\d+)_(?:ida|volta))$/', $existingKey, $m)) {
                $assignedKey = $existingKey;
                $type = 'fase';
                $shortKey = $m[1];
            } else {
                $fase = isset($jogo['fase']) ? intval($jogo['fase']) : 2;
                $grupoStr = isset($jogo['grupo']) ? trim((string)$jogo['grupo']) : '';
                $tA = _calendarioTeamKey($jogo, 'A');
                $tB = _calendarioTeamKey($jogo, 'B');

                if ($fase === 1) {
                    $pairArr = [$tA, $tB];
                    sort($pairArr);
                    $pairKey = $pairArr[0] . '|' . $pairArr[1];
                    if (!isset($prelimPairCount[$pairKey])) {
                        $prelimPairCount[$pairKey] = 0;
                    }
                    $prelimPairCount[$pairKey]++;
                    $leg = ($prelimPairCount[$pairKey] <= 1) ? 'ida' : 'volta';
                    $shortKey = 'preliminar_' . $leg;
                    $assignedKey = 'fase_' . $shortKey;
                    $type = 'fase';
                } elseif ($fase === 2) {
                    $grpKey = ($tipoCompeticao === 2 || $tipoCompeticao === 3) ? '' : $grupoStr;
                    if (!isset($groupRoundState[$grpKey])) {
                        $groupRoundState[$grpKey] = ['round' => 1, 'used' => []];
                    }
                    if (isset($groupRoundState[$grpKey]['used'][$tA]) || isset($groupRoundState[$grpKey]['used'][$tB])) {
                        $groupRoundState[$grpKey]['round']++;
                        $groupRoundState[$grpKey]['used'] = [];
                    }
                    $roundNum = $groupRoundState[$grpKey]['round'];
                    $groupRoundState[$grpKey]['used'][$tA] = true;
                    $groupRoundState[$grpKey]['used'][$tB] = true;

                    $shortKey = (string)$roundNum;
                    $assignedKey = 'rodada_' . $shortKey;
                    $type = 'rodada';
                } else {
                    if ($grupoStr !== '') {
                        $tieKey = $fase . '|grp:' . $grupoStr;
                    } else {
                        $pairArr = [$tA, $tB];
                        sort($pairArr);
                        $tieKey = $fase . '|pair:' . $pairArr[0] . '|' . $pairArr[1];
                    }
                    if (!isset($knockoutOccCount[$tieKey])) {
                        $knockoutOccCount[$tieKey] = 0;
                    }
                    $knockoutOccCount[$tieKey]++;
                    $leg = ($knockoutOccCount[$tieKey] <= 1) ? 'ida' : 'volta';
                    $shortKey = $fase . '_' . $leg;
                    $assignedKey = 'fase_' . $shortKey;
                    $type = 'fase';
                }
            }

            if (!isset($groupsMap[$assignedKey])) {
                $groupsMap[$assignedKey] = [
                    'rodada_chave' => $assignedKey,
                    'type' => $type,
                    'key' => $shortKey,
                    'jogos' => []
                ];
            }
            $groupsMap[$assignedKey]['jogos'][] = $jogo;
        }

        $groupsList = array_values($groupsMap);
        usort($groupsList, function($a, $b) {
            $oa = _calendarioSortOrder($a['rodada_chave']);
            $ob = _calendarioSortOrder($b['rodada_chave']);
            for ($i = 0; $i < 3; $i++) {
                if ($oa[$i] !== $ob[$i]) {
                    return ($oa[$i] < $ob[$i]) ? -1 : 1;
                }
            }
            return strcmp($a['rodada_chave'], $b['rodada_chave']);
        });

        return $groupsList;
    }
}
?>
