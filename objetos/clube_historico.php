<?php

class ClubeHistorico {
    private $conn;
    private $table_name = "clube_historico";
    private static $tableEnsured = false;
    public $ultimo_erro = "";

    public function __construct($db) {
        $this->conn = $db;
        $this->ensureTable();
    }

    public function ensureTable() {
        if (self::$tableEnsured || !$this->conn || $this->conn->inTransaction()) {
            return;
        }
        try {
            $driver = strtolower((string)$this->conn->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                return;
            }
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS clube_historico (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    clube_id INT NOT NULL,
                    nome VARCHAR(120) NOT NULL,
                    sigla VARCHAR(10) DEFAULT NULL,
                    escudo VARCHAR(255) DEFAULT NULL,
                    uniforme1 VARCHAR(255) DEFAULT NULL,
                    uniforme2 VARCHAR(255) DEFAULT NULL,
                    uni1_cor1 VARCHAR(20) DEFAULT NULL,
                    uni1_cor2 VARCHAR(20) DEFAULT NULL,
                    uni1_cor3 VARCHAR(20) DEFAULT NULL,
                    uni2_cor1 VARCHAR(20) DEFAULT NULL,
                    uni2_cor2 VARCHAR(20) DEFAULT NULL,
                    uni2_cor3 VARCHAR(20) DEFAULT NULL,
                    mascote VARCHAR(255) DEFAULT NULL,
                    estadio_id INT DEFAULT NULL,
                    data_inicio DATE DEFAULT NULL,
                    data_fim DATE NOT NULL,
                    observacao VARCHAR(255) DEFAULT NULL,
                    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_ch_clube_datas (clube_id, data_inicio, data_fim),
                    INDEX idx_ch_nome (nome),
                    INDEX idx_ch_sigla (sigla)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            self::$tableEnsured = true;
        } catch (\Throwable $e) {
            error_log("Erro ao garantir tabela clube_historico: " . $e->getMessage());
        }
    }

    public static function decodeText($str) {
        if ($str === null) {
            return '';
        }
        return trim(html_entity_decode(html_entity_decode((string)$str, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function normalizarData($valor, $isFim = false) {
        $v = trim((string)($valor ?? ''));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{4}$/', $v)) {
            $year = (int)$v;
            if ($year < 1800 || $year > 2200) {
                return false;
            }
            return $isFim ? sprintf('%04d-12-31', $year) : sprintf('%04d-01-01', $year);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            $y = (int)$m[1];
            $mo = (int)$m[2];
            $d = (int)$m[3];
            if (!checkdate($mo, $d, $y)) {
                return false;
            }
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $v, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = (int)$m[3];
            if (!checkdate($mo, $d, $y)) {
                return false;
            }
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
        return false;
    }

    public static function formatarPeriodo($dataInicio, $dataFim) {
        $ini = trim((string)($dataInicio ?? ''));
        $fim = trim((string)($dataFim ?? ''));
        if ($fim === '' || $fim === '0000-00-00') {
            return '';
        }
        $fimTs = strtotime($fim);
        if ($ini === '' || $ini === '0000-00-00') {
            if (substr($fim, 4) === '-12-31') {
                return 'Até ' . substr($fim, 0, 4);
            }
            return 'Até ' . ($fimTs ? date('d/m/Y', $fimTs) : $fim);
        }
        $iniTs = strtotime($ini);
        if (substr($ini, 4) === '-01-01' && substr($fim, 4) === '-12-31') {
            $anoIni = substr($ini, 0, 4);
            $anoFim = substr($fim, 0, 4);
            return ($anoIni === $anoFim) ? $anoIni : ($anoIni . ' – ' . $anoFim);
        }
        $iniFmt = $iniTs ? date('d/m/Y', $iniTs) : $ini;
        $fimFmt = $fimTs ? date('d/m/Y', $fimTs) : $fim;
        return $iniFmt . ' – ' . $fimFmt;
    }

    public function listarPorClube($clubeId) {
        $clubeId = (int)$clubeId;
        if ($clubeId <= 0 || !$this->conn) {
            return [];
        }
        try {
            $stmt = $this->conn->prepare("
                SELECT ch.*, e.Nome AS estadio_nome
                FROM clube_historico ch
                LEFT JOIN estadio e ON ch.estadio_id = e.ID
                WHERE ch.clube_id = ?
                ORDER BY ch.data_fim ASC, ch.id ASC
            ");
            $stmt->execute([$clubeId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['id'] = (int)$r['id'];
                $r['clube_id'] = (int)$r['clube_id'];
                $r['nome'] = self::decodeText($r['nome'] ?? '');
                $r['sigla'] = self::decodeText($r['sigla'] ?? '');
                $r['observacao'] = self::decodeText($r['observacao'] ?? '');
                $r['estadio_nome'] = self::decodeText($r['estadio_nome'] ?? '');
                $r['periodo_formatado'] = self::formatarPeriodo($r['data_inicio'] ?? null, $r['data_fim'] ?? null);
            }
            unset($r);
            return $rows;
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::listarPorClube: " . $e->getMessage());
            return [];
        }
    }

    public function adicionarEra($clubeId, array $dados) {
        $clubeId = (int)$clubeId;
        $this->ultimo_erro = "";
        if ($clubeId <= 0) {
            $this->ultimo_erro = "Clube inválido.";
            return false;
        }

        $nome = self::decodeText(strip_tags((string)($dados['nome'] ?? '')));
        if ($nome === '') {
            $this->ultimo_erro = "Informe o nome do clube nessa época.";
            return false;
        }

        $dataFim = self::normalizarData($dados['data_fim'] ?? '', true);
        if ($dataFim === false || $dataFim === null) {
            $this->ultimo_erro = "Informe uma data ou ano de encerramento válido (ex: 2023 ou 2023-12-31).";
            return false;
        }

        $dataInicio = self::normalizarData($dados['data_inicio'] ?? '', false);
        if ($dataInicio === false) {
            $this->ultimo_erro = "Data ou ano de início inválido.";
            return false;
        }

        if ($dataInicio !== null && $dataInicio > $dataFim) {
            $this->ultimo_erro = "A data de início não pode ser posterior à data de fim.";
            return false;
        }

        $sigla = strtoupper(substr(self::decodeText(strip_tags((string)($dados['sigla'] ?? ''))), 0, 10));
        $sigla = $sigla !== '' ? $sigla : null;

        $escudo = isset($dados['escudo']) && trim((string)$dados['escudo']) !== '' ? trim((string)$dados['escudo']) : null;
        $uniforme1 = isset($dados['uniforme1']) && trim((string)$dados['uniforme1']) !== '' ? trim((string)$dados['uniforme1']) : null;
        $uniforme2 = isset($dados['uniforme2']) && trim((string)$dados['uniforme2']) !== '' ? trim((string)$dados['uniforme2']) : null;
        $mascote = isset($dados['mascote']) && trim((string)$dados['mascote']) !== '' ? trim((string)$dados['mascote']) : null;
        $estadioId = isset($dados['estadio_id']) && is_numeric($dados['estadio_id']) && (int)$dados['estadio_id'] > 0 ? (int)$dados['estadio_id'] : null;

        $uni1Cor1 = $this->sanitizarCor($dados['uni1_cor1'] ?? null);
        $uni1Cor2 = $this->sanitizarCor($dados['uni1_cor2'] ?? null);
        $uni1Cor3 = $this->sanitizarCor($dados['uni1_cor3'] ?? null);
        $uni2Cor1 = $this->sanitizarCor($dados['uni2_cor1'] ?? null);
        $uni2Cor2 = $this->sanitizarCor($dados['uni2_cor2'] ?? null);
        $uni2Cor3 = $this->sanitizarCor($dados['uni2_cor3'] ?? null);

        $observacao = self::decodeText(strip_tags((string)($dados['observacao'] ?? '')));
        if (mb_strlen($observacao, 'UTF-8') > 255) {
            $observacao = mb_substr($observacao, 0, 255, 'UTF-8');
        }
        $observacao = $observacao !== '' ? $observacao : null;

        try {
            $stmt = $this->conn->prepare("
                INSERT INTO clube_historico
                (clube_id, nome, sigla, escudo, uniforme1, uniforme2, uni1_cor1, uni1_cor2, uni1_cor3, uni2_cor1, uni2_cor2, uni2_cor3, mascote, estadio_id, data_inicio, data_fim, observacao)
                VALUES
                (:clube_id, :nome, :sigla, :escudo, :uniforme1, :uniforme2, :u1c1, :u1c2, :u1c3, :u2c1, :u2c2, :u2c3, :mascote, :estadio_id, :data_inicio, :data_fim, :observacao)
            ");
            $stmt->bindValue(':clube_id', $clubeId, PDO::PARAM_INT);
            $stmt->bindValue(':nome', $nome, PDO::PARAM_STR);
            $stmt->bindValue(':sigla', $sigla, $sigla !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':escudo', $escudo, $escudo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':uniforme1', $uniforme1, $uniforme1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':uniforme2', $uniforme2, $uniforme2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c1', $uni1Cor1, $uni1Cor1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c2', $uni1Cor2, $uni1Cor2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c3', $uni1Cor3, $uni1Cor3 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c1', $uni2Cor1, $uni2Cor1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c2', $uni2Cor2, $uni2Cor2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c3', $uni2Cor3, $uni2Cor3 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':mascote', $mascote, $mascote !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':estadio_id', $estadioId, $estadioId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':data_inicio', $dataInicio, $dataInicio !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $stmt->bindValue(':observacao', $observacao, $observacao !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            if ($stmt->execute()) {
                return (int)$this->conn->lastInsertId();
            }
            $this->ultimo_erro = "Não foi possível salvar a era no histórico.";
            return false;
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::adicionarEra: " . $e->getMessage());
            $this->ultimo_erro = "Erro no banco de dados ao salvar era histórica.";
            return false;
        }
    }

    public function atualizarEra($eraId, $clubeId, array $dados) {
        $eraId = (int)$eraId;
        $clubeId = (int)$clubeId;
        $this->ultimo_erro = "";
        if ($eraId <= 0 || $clubeId <= 0) {
            $this->ultimo_erro = "Identificador de era ou clube inválido.";
            return false;
        }

        $stmtCurr = $this->conn->prepare("SELECT * FROM clube_historico WHERE id = ? AND clube_id = ? LIMIT 1");
        $stmtCurr->execute([$eraId, $clubeId]);
        $atual = $stmtCurr->fetch(PDO::FETCH_ASSOC);
        if (!$atual) {
            $this->ultimo_erro = "Era histórica não encontrada para este clube.";
            return false;
        }

        $nome = isset($dados['nome']) ? self::decodeText(strip_tags((string)$dados['nome'])) : self::decodeText($atual['nome'] ?? '');
        if ($nome === '') {
            $this->ultimo_erro = "Informe o nome do clube nessa época.";
            return false;
        }

        $dataFim = array_key_exists('data_fim', $dados)
            ? self::normalizarData($dados['data_fim'], true)
            : ($atual['data_fim'] ?? null);
        if ($dataFim === false || $dataFim === null) {
            $this->ultimo_erro = "Informe uma data ou ano de encerramento válido.";
            return false;
        }

        $dataInicio = array_key_exists('data_inicio', $dados)
            ? self::normalizarData($dados['data_inicio'], false)
            : ($atual['data_inicio'] ?? null);
        if ($dataInicio === false) {
            $this->ultimo_erro = "Data ou ano de início inválido.";
            return false;
        }

        if ($dataInicio !== null && $dataInicio > $dataFim) {
            $this->ultimo_erro = "A data de início não pode ser posterior à data de fim.";
            return false;
        }

        $sigla = array_key_exists('sigla', $dados)
            ? strtoupper(substr(self::decodeText(strip_tags((string)$dados['sigla'])), 0, 10))
            : ($atual['sigla'] ?? '');
        $sigla = $sigla !== '' ? $sigla : null;

        $escudo = !empty($dados['remover_escudo']) ? null : (isset($dados['escudo']) && trim((string)$dados['escudo']) !== '' ? trim((string)$dados['escudo']) : ($atual['escudo'] ?? null));
        $uniforme1 = !empty($dados['remover_uniforme1']) ? null : (isset($dados['uniforme1']) && trim((string)$dados['uniforme1']) !== '' ? trim((string)$dados['uniforme1']) : ($atual['uniforme1'] ?? null));
        $uniforme2 = !empty($dados['remover_uniforme2']) ? null : (isset($dados['uniforme2']) && trim((string)$dados['uniforme2']) !== '' ? trim((string)$dados['uniforme2']) : ($atual['uniforme2'] ?? null));
        $mascote = !empty($dados['remover_mascote']) ? null : (isset($dados['mascote']) && trim((string)$dados['mascote']) !== '' ? trim((string)$dados['mascote']) : ($atual['mascote'] ?? null));

        $estadioId = array_key_exists('estadio_id', $dados)
            ? ((is_numeric($dados['estadio_id']) && (int)$dados['estadio_id'] > 0) ? (int)$dados['estadio_id'] : null)
            : ($atual['estadio_id'] ? (int)$atual['estadio_id'] : null);

        $uni1Cor1 = array_key_exists('uni1_cor1', $dados) ? $this->sanitizarCor($dados['uni1_cor1']) : ($atual['uni1_cor1'] ?? null);
        $uni1Cor2 = array_key_exists('uni1_cor2', $dados) ? $this->sanitizarCor($dados['uni1_cor2']) : ($atual['uni1_cor2'] ?? null);
        $uni1Cor3 = array_key_exists('uni1_cor3', $dados) ? $this->sanitizarCor($dados['uni1_cor3']) : ($atual['uni1_cor3'] ?? null);
        $uni2Cor1 = array_key_exists('uni2_cor1', $dados) ? $this->sanitizarCor($dados['uni2_cor1']) : ($atual['uni2_cor1'] ?? null);
        $uni2Cor2 = array_key_exists('uni2_cor2', $dados) ? $this->sanitizarCor($dados['uni2_cor2']) : ($atual['uni2_cor2'] ?? null);
        $uni2Cor3 = array_key_exists('uni2_cor3', $dados) ? $this->sanitizarCor($dados['uni2_cor3']) : ($atual['uni2_cor3'] ?? null);

        $observacao = array_key_exists('observacao', $dados)
            ? self::decodeText(strip_tags((string)$dados['observacao']))
            : self::decodeText($atual['observacao'] ?? '');
        if (mb_strlen($observacao, 'UTF-8') > 255) {
            $observacao = mb_substr($observacao, 0, 255, 'UTF-8');
        }
        $observacao = $observacao !== '' ? $observacao : null;

        try {
            $stmt = $this->conn->prepare("
                UPDATE clube_historico SET
                    nome = :nome,
                    sigla = :sigla,
                    escudo = :escudo,
                    uniforme1 = :uniforme1,
                    uniforme2 = :uniforme2,
                    uni1_cor1 = :u1c1,
                    uni1_cor2 = :u1c2,
                    uni1_cor3 = :u1c3,
                    uni2_cor1 = :u2c1,
                    uni2_cor2 = :u2c2,
                    uni2_cor3 = :u2c3,
                    mascote = :mascote,
                    estadio_id = :estadio_id,
                    data_inicio = :data_inicio,
                    data_fim = :data_fim,
                    observacao = :observacao
                WHERE id = :id AND clube_id = :clube_id
            ");
            $stmt->bindValue(':nome', $nome, PDO::PARAM_STR);
            $stmt->bindValue(':sigla', $sigla, $sigla !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':escudo', $escudo, $escudo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':uniforme1', $uniforme1, $uniforme1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':uniforme2', $uniforme2, $uniforme2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c1', $uni1Cor1, $uni1Cor1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c2', $uni1Cor2, $uni1Cor2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u1c3', $uni1Cor3, $uni1Cor3 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c1', $uni2Cor1, $uni2Cor1 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c2', $uni2Cor2, $uni2Cor2 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':u2c3', $uni2Cor3, $uni2Cor3 !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':mascote', $mascote, $mascote !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':estadio_id', $estadioId, $estadioId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':data_inicio', $dataInicio, $dataInicio !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $stmt->bindValue(':observacao', $observacao, $observacao !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':id', $eraId, PDO::PARAM_INT);
            $stmt->bindValue(':clube_id', $clubeId, PDO::PARAM_INT);
            if ($stmt->execute()) {
                return true;
            }
            $this->ultimo_erro = "Não foi possível atualizar a era histórica.";
            return false;
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::atualizarEra: " . $e->getMessage());
            $this->ultimo_erro = "Erro no banco de dados ao atualizar era histórica.";
            return false;
        }
    }

    public function excluirEra($eraId, $clubeId) {
        $eraId = (int)$eraId;
        $clubeId = (int)$clubeId;
        $this->ultimo_erro = "";
        if ($eraId <= 0 || $clubeId <= 0) {
            $this->ultimo_erro = "Identificador inválido.";
            return false;
        }
        try {
            $stmt = $this->conn->prepare("DELETE FROM clube_historico WHERE id = ? AND clube_id = ?");
            $stmt->execute([$eraId, $clubeId]);
            if ($stmt->rowCount() > 0) {
                return true;
            }
            $this->ultimo_erro = "Era histórica não encontrada.";
            return false;
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::excluirEra: " . $e->getMessage());
            $this->ultimo_erro = "Erro ao remover era histórica.";
            return false;
        }
    }

    public function registrarRebrand($clubeId, array $novosDados, $dataFimEraAnterior, $observacao = '') {
        $clubeId = (int)$clubeId;
        $this->ultimo_erro = "";
        if ($clubeId <= 0) {
            $this->ultimo_erro = "Clube inválido.";
            return false;
        }

        $dataFim = self::normalizarData($dataFimEraAnterior, true);
        if ($dataFim === false || $dataFim === null) {
            $this->ultimo_erro = "Informe até que data (ou ano) a identidade atual vigorou (ex: 2025 ou 2025-12-31).";
            return false;
        }

        $novoNomeRaw = self::decodeText(strip_tags((string)($novosDados['novo_nome'] ?? '')));
        if ($novoNomeRaw === '') {
            $this->ultimo_erro = "Informe o novo nome do time.";
            return false;
        }

        try {
            $this->conn->beginTransaction();

            $stmtAtual = $this->conn->prepare("
                SELECT ID, Nome, TresLetras, Escudo, Uniforme1, Uniforme2,
                       Uni1Cor1, Uni1Cor2, Uni1Cor3, Uni2Cor1, Uni2Cor2, Uni2Cor3,
                       mascote, Estadio, status
                FROM clube
                WHERE ID = ?
                LIMIT 1
            ");
            $stmtAtual->execute([$clubeId]);
            $clubeAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);
            if (!$clubeAtual) {
                $this->conn->rollBack();
                $this->ultimo_erro = "Clube não encontrado.";
                return false;
            }

            $nomeAtualDec = self::decodeText($clubeAtual['Nome'] ?? '');
            $siglaAtualDec = self::decodeText($clubeAtual['TresLetras'] ?? '');
            $novaSigla = isset($novosDados['nova_sigla']) && trim((string)$novosDados['nova_sigla']) !== ''
                ? strtoupper(substr(self::decodeText(strip_tags((string)$novosDados['nova_sigla'])), 0, 3))
                : $siglaAtualDec;

            $houveMudancaArquivo = !empty($novosDados['escudo']) || !empty($novosDados['uniforme1']) || !empty($novosDados['uniforme2']) || !empty($novosDados['mascote']);
            $houveMudancaCor = false;
            foreach (['uni1_cor1' => 'Uni1Cor1', 'uni1_cor2' => 'Uni1Cor2', 'uni1_cor3' => 'Uni1Cor3', 'uni2_cor1' => 'Uni2Cor1', 'uni2_cor2' => 'Uni2Cor2', 'uni2_cor3' => 'Uni2Cor3'] as $inKey => $dbCol) {
                if (isset($novosDados[$inKey]) && $this->sanitizarCor($novosDados[$inKey]) !== null && $this->sanitizarCor($novosDados[$inKey]) !== ($clubeAtual[$dbCol] ?? null)) {
                    $houveMudancaCor = true;
                }
            }

            if ($novoNomeRaw === $nomeAtualDec && $novaSigla === $siglaAtualDec && !$houveMudancaArquivo && !$houveMudancaCor) {
                $this->conn->rollBack();
                $this->ultimo_erro = "Altere ao menos o nome, sigla, escudo, uniforme, mascote ou cores para registrar um rebrand.";
                return false;
            }

            // Descobrir data de início automática se já houver era anterior encerrada antes desta
            $stmtPrev = $this->conn->prepare("SELECT data_fim FROM clube_historico WHERE clube_id = ? AND data_fim < ? ORDER BY data_fim DESC LIMIT 1");
            $stmtPrev->execute([$clubeId, $dataFim]);
            $prevFim = $stmtPrev->fetchColumn();
            $dataInicioArquivada = null;
            if (!empty($prevFim) && $prevFim !== '0000-00-00') {
                $tsNext = strtotime($prevFim . ' +1 day');
                if ($tsNext !== false) {
                    $candInicio = date('Y-m-d', $tsNext);
                    if ($candInicio <= $dataFim) {
                        $dataInicioArquivada = $candInicio;
                    }
                }
            }

            $obsClean = self::decodeText(strip_tags((string)$observacao));
            if ($obsClean === '') {
                $obsClean = 'Mudança de identidade (Rebrand)';
            }
            if (mb_strlen($obsClean, 'UTF-8') > 255) {
                $obsClean = mb_substr($obsClean, 0, 255, 'UTF-8');
            }

            // 1. Arquivar snapshot atual em clube_historico
            $stmtIns = $this->conn->prepare("
                INSERT INTO clube_historico
                (clube_id, nome, sigla, escudo, uniforme1, uniforme2, uni1_cor1, uni1_cor2, uni1_cor3, uni2_cor1, uni2_cor2, uni2_cor3, mascote, estadio_id, data_inicio, data_fim, observacao)
                VALUES
                (:clube_id, :nome, :sigla, :escudo, :uniforme1, :uniforme2, :u1c1, :u1c2, :u1c3, :u2c1, :u2c2, :u2c3, :mascote, :estadio_id, :data_inicio, :data_fim, :observacao)
            ");
            $stmtIns->bindValue(':clube_id', $clubeId, PDO::PARAM_INT);
            $stmtIns->bindValue(':nome', $nomeAtualDec, PDO::PARAM_STR);
            $stmtIns->bindValue(':sigla', $siglaAtualDec !== '' ? $siglaAtualDec : null, $siglaAtualDec !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':escudo', !empty($clubeAtual['Escudo']) ? $clubeAtual['Escudo'] : null, !empty($clubeAtual['Escudo']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':uniforme1', !empty($clubeAtual['Uniforme1']) ? $clubeAtual['Uniforme1'] : null, !empty($clubeAtual['Uniforme1']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':uniforme2', !empty($clubeAtual['Uniforme2']) ? $clubeAtual['Uniforme2'] : null, !empty($clubeAtual['Uniforme2']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u1c1', !empty($clubeAtual['Uni1Cor1']) ? $clubeAtual['Uni1Cor1'] : null, !empty($clubeAtual['Uni1Cor1']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u1c2', !empty($clubeAtual['Uni1Cor2']) ? $clubeAtual['Uni1Cor2'] : null, !empty($clubeAtual['Uni1Cor2']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u1c3', !empty($clubeAtual['Uni1Cor3']) ? $clubeAtual['Uni1Cor3'] : null, !empty($clubeAtual['Uni1Cor3']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u2c1', !empty($clubeAtual['Uni2Cor1']) ? $clubeAtual['Uni2Cor1'] : null, !empty($clubeAtual['Uni2Cor1']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u2c2', !empty($clubeAtual['Uni2Cor2']) ? $clubeAtual['Uni2Cor2'] : null, !empty($clubeAtual['Uni2Cor2']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':u2c3', !empty($clubeAtual['Uni2Cor3']) ? $clubeAtual['Uni2Cor3'] : null, !empty($clubeAtual['Uni2Cor3']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':mascote', !empty($clubeAtual['mascote']) ? $clubeAtual['mascote'] : null, !empty($clubeAtual['mascote']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $estIdAtual = !empty($clubeAtual['Estadio']) ? (int)$clubeAtual['Estadio'] : null;
            $stmtIns->bindValue(':estadio_id', $estIdAtual, $estIdAtual !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmtIns->bindValue(':data_inicio', $dataInicioArquivada, $dataInicioArquivada !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmtIns->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $stmtIns->bindValue(':observacao', $obsClean, PDO::PARAM_STR);
            $stmtIns->execute();

            // 2. Atualizar tabela clube com a nova identidade
            $nomeHtml = htmlspecialchars($novoNomeRaw, ENT_QUOTES, 'UTF-8', false);
            $setParts = ["Nome = :nome"];
            $params = [':nome' => $nomeHtml, ':id' => $clubeId];

            if ($novaSigla !== '') {
                $setParts[] = "TresLetras = :sigla";
                $params[':sigla'] = $novaSigla;
            }
            if (!empty($novosDados['escudo'])) {
                $setParts[] = "Escudo = :escudo";
                $params[':escudo'] = trim((string)$novosDados['escudo']);
            }
            if (!empty($novosDados['uniforme1'])) {
                $setParts[] = "Uniforme1 = :uniforme1";
                $params[':uniforme1'] = trim((string)$novosDados['uniforme1']);
            }
            if (!empty($novosDados['uniforme2'])) {
                $setParts[] = "Uniforme2 = :uniforme2";
                $params[':uniforme2'] = trim((string)$novosDados['uniforme2']);
            }
            if (!empty($novosDados['mascote'])) {
                $setParts[] = "mascote = :mascote";
                $params[':mascote'] = trim((string)$novosDados['mascote']);
            }
            $coresMap = [
                'uni1_cor1' => 'Uni1Cor1', 'uni1_cor2' => 'Uni1Cor2', 'uni1_cor3' => 'Uni1Cor3',
                'uni2_cor1' => 'Uni2Cor1', 'uni2_cor2' => 'Uni2Cor2', 'uni2_cor3' => 'Uni2Cor3'
            ];
            foreach ($coresMap as $inKey => $dbCol) {
                if (isset($novosDados[$inKey])) {
                    $corSan = $this->sanitizarCor($novosDados[$inKey]);
                    if ($corSan !== null) {
                        $setParts[] = "{$dbCol} = :{$inKey}";
                        $params[":{$inKey}"] = $corSan;
                    }
                }
            }

            $sqlUpd = "UPDATE clube SET " . implode(", ", $setParts) . " WHERE ID = :id";
            $stmtUpd = $this->conn->prepare($sqlUpd);
            $stmtUpd->execute($params);

            $this->conn->commit();
            return true;
        } catch (\PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ($e->getCode() == 23000 || (isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062)) {
                $this->ultimo_erro = "Já existe outro clube com o nome '{$novoNomeRaw}' e mesmo gênero neste país.";
            } else {
                error_log("Erro PDO em ClubeHistorico::registrarRebrand: " . $e->getMessage());
                $this->ultimo_erro = "Erro no banco de dados ao registrar rebrand.";
            }
            return false;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Erro em ClubeHistorico::registrarRebrand: " . $e->getMessage());
            $this->ultimo_erro = "Falha inesperada ao registrar rebrand.";
            return false;
        }
    }

    public function excluirPorClube($clubeId) {
        $clubeId = (int)$clubeId;
        if ($clubeId <= 0 || !$this->conn) {
            return;
        }
        try {
            $stmt = $this->conn->prepare("DELETE FROM clube_historico WHERE clube_id = ?");
            $stmt->execute([$clubeId]);
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::excluirPorClube: " . $e->getMessage());
        }
    }

    public function carregarMapaPorClubes(array $clubeIds) {
        $cleanIds = [];
        foreach ($clubeIds as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $cleanIds[$intId] = $intId;
            }
        }
        if (empty($cleanIds) || !$this->conn) {
            return [];
        }
        $ids = array_values($cleanIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        try {
            $stmt = $this->conn->prepare("
                SELECT id, clube_id, nome, sigla, escudo, uniforme1, uniforme2, data_inicio, data_fim
                FROM clube_historico
                WHERE clube_id IN ({$placeholders})
                ORDER BY data_fim ASC, id ASC
            ");
            $stmt->execute($ids);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cid = (int)$row['clube_id'];
                $row['id'] = (int)$row['id'];
                $row['clube_id'] = $cid;
                $row['nome'] = self::decodeText($row['nome'] ?? '');
                $row['sigla'] = self::decodeText($row['sigla'] ?? '');
                $mapa[$cid][] = $row;
            }
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::carregarMapaPorClubes: " . $e->getMessage());
        }
        return $mapa;
    }

    public static function resolverNoMapa(array $mapa, $clubeId, $dataRef, $fallbackNome = '', $fallbackEscudo = '0.png', $fallbackSigla = '') {
        $clubeId = (int)$clubeId;
        $base = [
            'nome' => $fallbackNome,
            'escudo' => $fallbackEscudo,
            'sigla' => $fallbackSigla,
            'uniforme1' => null,
            'uniforme2' => null,
            'is_historico' => false,
            'era_id' => null
        ];
        if ($clubeId <= 0 || empty($mapa[$clubeId])) {
            return $base;
        }
        $dataNorm = self::normalizarData($dataRef, false);
        if ($dataNorm === false || $dataNorm === null) {
            return $base;
        }
        foreach ($mapa[$clubeId] as $era) {
            $fim = $era['data_fim'] ?? '';
            $ini = $era['data_inicio'] ?? '';
            if ($fim === '' || $fim === '0000-00-00') {
                continue;
            }
            if ($dataNorm <= $fim && ($ini === '' || $ini === '0000-00-00' || $dataNorm >= $ini)) {
                return [
                    'nome' => !empty($era['nome']) ? $era['nome'] : $fallbackNome,
                    'escudo' => !empty($era['escudo']) ? $era['escudo'] : $fallbackEscudo,
                    'sigla' => !empty($era['sigla']) ? $era['sigla'] : $fallbackSigla,
                    'uniforme1' => !empty($era['uniforme1']) ? $era['uniforme1'] : null,
                    'uniforme2' => !empty($era['uniforme2']) ? $era['uniforme2'] : null,
                    'is_historico' => true,
                    'era_id' => (int)$era['id']
                ];
            }
        }
        return $base;
    }

    public function resolverIdentidadeNaData($clubeId, $dataRef, $fallbackNome = '', $fallbackEscudo = '0.png', $fallbackSigla = '') {
        $clubeId = (int)$clubeId;
        if ($clubeId <= 0) {
            return self::resolverNoMapa([], $clubeId, $dataRef, $fallbackNome, $fallbackEscudo, $fallbackSigla);
        }
        $mapa = $this->carregarMapaPorClubes([$clubeId]);
        return self::resolverNoMapa($mapa, $clubeId, $dataRef, $fallbackNome, $fallbackEscudo, $fallbackSigla);
    }

    public function buscarClubeIdPorNome($nome, $exato = true, $paisId = null, $sexo = null) {
        $nomeClean = self::decodeText(strip_tags((string)$nome));
        if ($nomeClean === '' || !$this->conn) {
            return 0;
        }
        $nomeHtml = htmlspecialchars($nomeClean, ENT_QUOTES, 'UTF-8', false);
        try {
            $where = [];
            $params = [];
            if ($exato) {
                $where[] = "(ch.nome = ? OR ch.nome = ?)";
                $params[] = $nomeClean;
                $params[] = $nomeHtml;
            } else {
                $where[] = "(ch.nome LIKE ? OR ch.nome LIKE ?)";
                $params[] = '%' . $nomeClean . '%';
                $params[] = '%' . $nomeHtml . '%';
            }
            if ($paisId !== null && (int)$paisId > 0) {
                $where[] = "c.Pais = ?";
                $params[] = (int)$paisId;
            }
            if ($sexo !== null && $sexo !== '') {
                $where[] = "c.Sexo = ?";
                $params[] = (int)$sexo;
            }
            $sql = "
                SELECT ch.clube_id
                FROM clube_historico ch
                INNER JOIN clube c ON c.ID = ch.clube_id
                WHERE " . implode(" AND ", $where) . "
                ORDER BY ch.data_fim DESC, ch.id DESC
                LIMIT 1
            ";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $found = $stmt->fetchColumn();
            return $found ? (int)$found : 0;
        } catch (\Throwable $e) {
            error_log("Erro em ClubeHistorico::buscarClubeIdPorNome: " . $e->getMessage());
            return 0;
        }
    }

    private function sanitizarCor($val) {
        if ($val === null) {
            return null;
        }
        $s = trim((string)$val);
        if ($s === '') {
            return null;
        }
        // Aceita formato 9 dígitos (ex: 255255255) ou hex (#RRGGBB -> RRRGGGBBB)
        if (preg_match('/^\d{9}$/', $s)) {
            return $s;
        }
        if (preg_match('/^#?([a-fA-F0-9]{2})([a-fA-F0-9]{2})([a-fA-F0-9]{2})$/', $s, $m)) {
            return str_pad((string)hexdec($m[1]), 3, '0', STR_PAD_LEFT)
                 . str_pad((string)hexdec($m[2]), 3, '0', STR_PAD_LEFT)
                 . str_pad((string)hexdec($m[3]), 3, '0', STR_PAD_LEFT);
        }
        return null;
    }
}
