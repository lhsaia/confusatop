<?php
class Tecnico{

    // conexão de banco de dados e nome da tabela
    private $conn;
    private $table_name = "tecnico";

    // object properties
    public $id;
    public $nome;
    public $nascimento;
    public $nivel;
    public $mentalidade;
    public $estilo;
    public $pais;
    public $sexo;
    public $externalID;
    public $idJogador;
    public $foto;
    public $ultimo_erro = '';
    private static $schemaChecked = false;
    private static $db3TecnicosCache = [];

    public function __construct($db){
        $this->conn = $db;
        if (!self::$schemaChecked) {
            $this->ensureDataFalecimentoColumn();
            $this->ensureReferenciaColumn();
            $this->ensureExternalIDColumn();
            $this->ensureIdJogadorColumn();
            self::$schemaChecked = true;
        }
    }

    private function ensureIdJogadorColumn() {
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS id_jogador INT(11) DEFAULT NULL");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'id_jogador'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN id_jogador INT(11) DEFAULT NULL");
                }
            } catch (Exception $ex) {}
        }
        try {
            $idx = $this->conn->query("SHOW INDEX FROM " . $this->table_name . " WHERE Key_name = 'idx_tecnico_id_jogador'");
            if ($idx && $idx->rowCount() == 0) {
                $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD UNIQUE INDEX idx_tecnico_id_jogador (id_jogador)");
            }
        } catch (Exception $e) {}
    }

    private function ensureExternalIDColumn() {
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS externalID INT(11) DEFAULT NULL");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'externalID'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN externalID INT(11) DEFAULT NULL");
                }
            } catch (Exception $ex) {}
        }
    }

    private function ensureReferenciaColumn() {
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS referencia VARCHAR(255) DEFAULT NULL");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'referencia'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN referencia VARCHAR(255) DEFAULT NULL");
                }
            } catch (Exception $ex) {}
        }
    }

    private function ensureDataFalecimentoColumn() {
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS data_falecimento DATE DEFAULT NULL");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'data_falecimento'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN data_falecimento DATE DEFAULT NULL");
                }
            } catch (Exception $ex) {}
        }
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS disponibilidade INT(11) DEFAULT 1");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'disponibilidade'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN disponibilidade INT(11) DEFAULT 1");
                }
            } catch (Exception $ex) {}
        }
    }

    // criar time
    function create($fromScratch = null){

        $fotoSql = (!empty($this->foto)) ? ", foto=:foto" : "";
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    Nome=:nome, Nascimento=:nascimento, Nivel=:nivel, Mentalidade=:mentalidade, Estilo=:estilo, Pais=:pais, Sexo=:sexo, referencia='', externalID=:externalID, id_jogador=:idJogador" . $fotoSql . " ";

        $stmt = $this->conn->prepare($query);

        // posted values
        $this->nome = htmlspecialchars(strip_tags((string)($this->nome ?? '')));
        $this->nascimento = htmlspecialchars(strip_tags((string)($this->nascimento ?? '')));
        $this->nivel = htmlspecialchars(strip_tags((string)($this->nivel ?? '')));
        $this->mentalidade = htmlspecialchars(strip_tags((string)($this->mentalidade ?? '')));
        $this->estilo = htmlspecialchars(strip_tags((string)($this->estilo ?? '')));
        $this->pais = htmlspecialchars(strip_tags((string)($this->pais ?? '')));
        $this->sexo = htmlspecialchars(strip_tags((string)($this->sexo ?? '')));
        $this->externalID = ($this->externalID !== null && $this->externalID !== '') ? (int)$this->externalID : null;
        $idJogVal = ($this->idJogador !== null && (int)$this->idJogador > 0) ? (int)$this->idJogador : null;

        // bind values
        $stmt->bindParam(":nome", $this->nome);
        if($fromScratch != null){
            $stmt->bindValue(":nascimento", $this->nascimento);
        } else {
            $stmt->bindValue(":nascimento", $this->aniversario_reverso($this->nascimento));
        }

        $stmt->bindParam(":nivel", $this->nivel);
        $stmt->bindParam(":mentalidade", $this->mentalidade);
        $stmt->bindParam(":estilo", $this->estilo);
        $stmt->bindParam(":pais", $this->pais);
        $stmt->bindParam(":sexo", $this->sexo);
        $stmt->bindParam(":externalID", $this->externalID);
        $stmt->bindValue(":idJogador", $idJogVal, $idJogVal !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        if (!empty($this->foto)) {
            $fotoClean = htmlspecialchars(strip_tags((string)$this->foto));
            $stmt->bindValue(":foto", $fotoClean);
        }

        if($stmt->execute()){
            $this->id = (int)$this->conn->lastInsertId();
            return true;
        } else {
            return false;
        }

    }

    //ler todos os jogadores para o quadro
    function readAll($from_record_num, $records_per_page, $userID = null){

    if($userID != null){
        $subquery = " WHERE p.dono = {$userID} OR (
            (p.dono IS NULL OR p.dono = 0)
            AND a.id IN (
                SELECT ct.tecnico 
                FROM contratos_tecnico ct 
                LEFT JOIN clube cl ON ct.clube = cl.id 
                LEFT JOIN paises pl ON cl.Pais = pl.id 
                WHERE pl.dono = {$userID}
            )
        ) ";
    } else {
        $subquery = "";
    }

    $query = "SELECT
                a.ID, a.Nome, a.Nascimento,FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as idade, a.Mentalidade, a.Nivel, a.Estilo, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.id as idPais, p.dono as idDonoPais, a.Sexo, q.dono as donoClubeVinculado, b.nome as clubeVinculado, b.escudo as escudoClubeVinculado, b.id as idClubeVinculado, a.foto 
            FROM
                " . $this->table_name . " a
            LEFT JOIN paises p ON a.pais = p.id
            LEFT JOIN contratos_tecnico c ON c.tecnico = a.id AND c.tipoContrato = 0
            LEFT JOIN clube b ON c.clube = b.id
            LEFT JOIN paises q ON b.pais = q.id
             " . $subquery . "
            ORDER BY
                a.Nome ASC
            LIMIT " . (int)$from_record_num . ", " . (int)$records_per_page;

    $stmt = $this->conn->prepare( $query );
    $stmt->execute();

    return $stmt;
    }

    // used for paging products
    public function countAll($dono){

    $dono = htmlspecialchars(strip_tags($dono));

    if($dono == null){

        $query = "SELECT id FROM " . $this->table_name . "";

    } else {

        $query =    "SELECT a.ID
                    FROM " . $this->table_name . " a
                     LEFT JOIN paises p ON a.pais = p.id
                      WHERE p.dono = {$dono} OR (
                          (p.dono IS NULL OR p.dono = 0)
                          AND a.ID IN (
                              SELECT ct.tecnico 
                              FROM contratos_tecnico ct 
                              LEFT JOIN clube cl ON ct.clube = cl.id 
                              LEFT JOIN paises pl ON cl.Pais = pl.id 
                              WHERE pl.dono = {$dono}
                          )
                      )";

    }

    $stmt = $this->conn->prepare( $query );
    $stmt->execute();

    $num = $stmt->rowCount();

    return $num;
    }

    private function verificarImpedimentosTecnico($idTecnico, $sqliteDir = null){
        $idTecnico = (int)$idTecnico;
        if($idTecnico <= 0){
            return ['pode' => false, 'motivo' => 'ID de técnico inválido.'];
        }

        try {
            // 1. Propostas/negociações pendentes no mercado
            $stmtTp = $this->conn->prepare("SELECT COUNT(*) FROM transferencias_tecnico WHERE tecnico = ? AND status_execucao = 0");
            $stmtTp->execute([$idTecnico]);
            if((int)$stmtTp->fetchColumn() > 0){
                return ['pode' => false, 'motivo' => 'O técnico possui proposta ou negociação pendente no mercado.'];
            }

            // 2. Vínculo com perfil de jogador
            $stmtJog = $this->conn->prepare("SELECT id_jogador FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
            $stmtJog->execute([$idTecnico]);
            $idJogVinc = (int)$stmtJog->fetchColumn();
            if($idJogVinc > 0){
                return ['pode' => false, 'motivo' => 'O técnico está vinculado a um perfil de jogador (desvincule antes de excluir).'];
            }

            // 3. Participação em elencos de competições SQLite (.db3)
            $db3Info = $this->getTecnicosEmDb3($sqliteDir);
            if (empty($db3Info['ok'])) {
                return ['pode' => false, 'motivo' => $db3Info['motivo']];
            }
            if (!empty($db3Info['ids'][$idTecnico])) {
                return ['pode' => false, 'motivo' => 'O técnico está inscrito no elenco de uma ou mais competições (.db3).'];
            }

            return ['pode' => true, 'motivo' => ''];
        } catch (Exception $e) {
            error_log("Erro ao verificar travas do tecnico {$idTecnico}: " . $e->getMessage());
            return ['pode' => false, 'motivo' => 'Não foi possível validar as dependências do técnico com segurança.'];
        }
    }

    private function getTecnicosEmDb3($sqliteDir = null){
        if ($sqliteDir === null || $sqliteDir === '') {
            $sqliteDir = dirname(__DIR__) . '/competicoes/databases';
        }
        $normDir = rtrim(str_replace('\\', '/', $sqliteDir), '/');
        if (isset(self::$db3TecnicosCache[$normDir])) {
            return self::$db3TecnicosCache[$normDir];
        }

        $res = ['ok' => true, 'ids' => [], 'motivo' => ''];
        if (!is_dir($normDir)) {
            self::$db3TecnicosCache[$normDir] = $res;
            return $res;
        }

        $files = glob($normDir . '/*-database.db3');
        if ($files === false) {
            $res = ['ok' => false, 'ids' => [], 'motivo' => 'Falha ao consultar bancos de competições (.db3) para o técnico.'];
            self::$db3TecnicosCache[$normDir] = $res;
            return $res;
        }

        if (!empty($files)) {
            if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                $res = ['ok' => false, 'ids' => [], 'motivo' => 'Driver SQLite indisponível para validar vínculos do técnico em competições.'];
                self::$db3TecnicosCache[$normDir] = $res;
                return $res;
            }

            try {
                foreach ($files as $file) {
                    $pdo = new PDO('sqlite:' . $file);
                    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $tblStmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND LOWER(name) = 'elenco' LIMIT 1");
                    $tblName = $tblStmt ? $tblStmt->fetchColumn() : false;
                    if (!$tblName) {
                        $pdo = null;
                        continue;
                    }

                    $colStmt = $pdo->query('PRAGMA table_info("' . str_replace('"', '', (string)$tblName) . '")');
                    $tecCol = null;
                    if ($colStmt) {
                        while ($cRow = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                            if (strtolower((string)$cRow['name']) === 'tecnico') {
                                $tecCol = (string)$cRow['name'];
                                break;
                            }
                        }
                    }
                    if ($tecCol !== null) {
                        $qTbl = '"' . str_replace('"', '', (string)$tblName) . '"';
                        $qCol = '"' . str_replace('"', '', $tecCol) . '"';
                        $rowsStmt = $pdo->query("SELECT DISTINCT {$qCol} AS tec_id FROM {$qTbl} WHERE {$qCol} IS NOT NULL AND {$qCol} > 0");
                        if ($rowsStmt) {
                            while ($r = $rowsStmt->fetch(PDO::FETCH_ASSOC)) {
                                $tid = (int)$r['tec_id'];
                                if ($tid > 0) {
                                    $res['ids'][$tid] = true;
                                }
                            }
                        }
                    }
                    $pdo = null;
                }
            } catch (Exception $e) {
                error_log("Erro ao ler bancos .db3 de tecnicos em {$normDir}: " . $e->getMessage());
                $res = ['ok' => false, 'ids' => [], 'motivo' => 'Não foi possível validar as dependências do técnico nos bancos .db3 com segurança.'];
            }
        }

        self::$db3TecnicosCache[$normDir] = $res;
        return $res;
    }

    function possivelApagarDetalhado($idTecnico, $sqliteDir = null){
        $idTecnico = (int)$idTecnico;
        if($idTecnico <= 0){
            return ['pode' => false, 'motivo' => 'ID de técnico inválido.'];
        }

        try {
            // 1. Contrato ou vínculo com clube/seleção
            $stmtC = $this->conn->prepare("SELECT COUNT(*) FROM contratos_tecnico WHERE tecnico = ?");
            $stmtC->execute([$idTecnico]);
            if((int)$stmtC->fetchColumn() > 0){
                return ['pode' => false, 'motivo' => 'O técnico possui contrato ativo ou vínculo com clube/seleção.'];
            }

            // 2, 3 e 4. Propostas pendentes, vínculo com jogador e competições .db3
            return $this->verificarImpedimentosTecnico($idTecnico, $sqliteDir);
        } catch (Exception $e) {
            error_log("Erro ao verificar possivelApagarDetalhado do tecnico {$idTecnico}: " . $e->getMessage());
            return ['pode' => false, 'motivo' => 'Não foi possível validar as dependências do técnico com segurança.'];
        }
    }

    function possivelApagar($idTecnico){
        $check = $this->possivelApagarDetalhado($idTecnico);
        return !empty($check['pode']);
    }

    function possivelApagarComClube($idTecnico, $idClube, $sqliteDir = null){
        $idTecnico = (int)$idTecnico;
        $idClube = (int)$idClube;

        if($idClube <= 0){
            return $this->possivelApagar($idTecnico);
        }

        // 1. Verificar se possui contratos com outros clubes além do clube informado
        $queryContratos = "SELECT COUNT(*) FROM contratos_tecnico 
                           WHERE tecnico = ? 
                             AND clube <> ?";
        $stmtC = $this->conn->prepare($queryContratos);
        $stmtC->execute([$idTecnico, $idClube]);
        if((int)$stmtC->fetchColumn() > 0){
            return false;
        }

        $extraCheck = $this->verificarImpedimentosTecnico($idTecnico, $sqliteDir);
        return !empty($extraCheck['pode']);
    }

    //apagar tecnico e dependências com log de auditoria
    function apagar($idApagar, $userId = 0, $username = ''){
        require_once dirname(__DIR__) . '/lib/exclusao_audit.php';

        $this->ultimo_erro = '';
        $idApagar = (int)$idApagar;
        if($idApagar <= 0){
            $this->ultimo_erro = 'ID de técnico inválido.';
            return false;
        }

        ensureLogExclusoesTable($this->conn);
        $schemaErr = '';
        if (!ensureTransferSnapshotColumns($this->conn, $schemaErr)) {
            $this->ultimo_erro = 'Não foi possível preparar as colunas de histórico de transferências' . ($schemaErr !== '' ? ': ' . $schemaErr : '.');
            return false;
        }

        $stmtSnap = $this->conn->prepare("SELECT * FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
        $stmtSnap->execute([$idApagar]);
        $rowSnap = $stmtSnap->fetch(PDO::FETCH_ASSOC);
        $nomeTecSnap = ($rowSnap && trim((string)($rowSnap['Nome'] ?? '')) !== '') ? trim((string)$rowSnap['Nome']) : ('Técnico #' . $idApagar);

        try {
            $this->conn->beginTransaction();

            if($rowSnap){
                registrarExclusaoAudit($this->conn, 'tecnico', $idApagar, $rowSnap['Nome'] ?? '', $rowSnap, $userId, $username);
            }

            // Excluir contratos do técnico
            $stmtC = $this->conn->prepare("DELETE FROM contratos_tecnico WHERE tecnico = ?");
            $stmtC->execute([$idApagar]);

            // Preservar transferências concluídas entre clubes com snapshot de nome (sentinela -1) e limpar demais registros
            $stmtTSnap = $this->conn->prepare("UPDATE transferencias_tecnico SET tecnico_nome = COALESCE(tecnico_nome, ?), tecnico = -1 WHERE tecnico = ? AND status_execucao = 1 AND clubeOrigem <> 0 AND clubeDestino <> 0");
            $stmtTSnap->execute([$nomeTecSnap, $idApagar]);
            $stmtT = $this->conn->prepare("DELETE FROM transferencias_tecnico WHERE tecnico = ?");
            $stmtT->execute([$idApagar]);

            // Excluir registro do técnico
            $stmt = $this->conn->prepare("DELETE FROM " . $this->table_name . " WHERE ID = ?");
            $ok = $stmt->execute([$idApagar]);

            $this->conn->commit();
            return $ok;
        } catch (\Throwable $e) {
            if($this->conn->inTransaction()){
                $this->conn->rollBack();
            }
            $this->ultimo_erro = formatarErroExclusaoSql($e);
            error_log("Erro ao apagar tecnico {$idApagar}: " . $e->getMessage());
            return false;
        }
    }

    //alterar tecnico
    function alterar($idRecebida, $nomeTecnico, $nascimento = null, $nivel = null, $mentalidade = null, $estilo = null, $paisRec = null, $sexo = null, $externalID = null){

        $idRecebida = (int)$idRecebida;
        $nomeTecnico = htmlspecialchars(strip_tags((string)($nomeTecnico ?? '')));

        $setClauses = ["Nome = :nome"];
        $params = [":nome" => $nomeTecnico, ":id" => $idRecebida];

        if ($nivel !== null && $nivel !== '') {
            $setClauses[] = "Nivel = :nivel";
            $params[":nivel"] = htmlspecialchars(strip_tags((string)$nivel));
        }
        if ($mentalidade !== null && $mentalidade !== '') {
            $setClauses[] = "Mentalidade = :mentalidade";
            $params[":mentalidade"] = htmlspecialchars(strip_tags((string)$mentalidade));
        }
        if ($estilo !== null && $estilo !== '') {
            $setClauses[] = "Estilo = :estilo";
            $params[":estilo"] = htmlspecialchars(strip_tags((string)$estilo));
        }
        if ($paisRec !== null && (int)$paisRec > 0) {
            $setClauses[] = "Pais = :pais";
            $params[":pais"] = (int)$paisRec;
        }
        if ($sexo !== null && $sexo !== '') {
            $setClauses[] = "Sexo = :sexo";
            $params[":sexo"] = (int)$sexo;
        }
        if ($nascimento !== null && $nascimento !== '') {
            $setClauses[] = "Nascimento = :nascimento";
            if (is_numeric($nascimento)) {
                $params[":nascimento"] = $this->aniversario_reverso($nascimento);
            } else {
                $params[":nascimento"] = htmlspecialchars(strip_tags((string)$nascimento));
            }
        }
        if ($externalID !== null) {
            $setClauses[] = "externalID = :externalID";
            $params[":externalID"] = ($externalID !== '' && $externalID !== null) ? (int)$externalID : null;
        }

        $query = "UPDATE " . $this->table_name . " SET " . implode(", ", $setClauses) . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);

        foreach ($params as $paramKey => $paramVal) {
            if ($paramKey === ':externalID' && $paramVal === null) {
                $stmt->bindValue($paramKey, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($paramKey, $paramVal);
            }
        }

        return $stmt->execute();
    }

    public function aniversario_reverso( $idade ){
        $dias = mt_rand(1,350);
        return date('Y-m-d', strtotime($idade . ' years '.$dias.' days ago'));
    }

    //transferir tecnico
    function transferir($idTecnico,$idClubeDestino,$tipoTransferencia = 0,$prazo = 0){
        //escrever queries

        $error_count = 0;
        //verificar origem do jogador, se existir
        $query_origem = "SELECT clube FROM contratos_tecnico WHERE tecnico=:tecnico AND tipoContrato=:tipoContrato";

        $stmt = $this->conn->prepare( $query_origem );
        $stmt->bindParam(":tecnico", $idTecnico);
        $stmt->bindParam(":tipoContrato", $tipoTransferencia);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if($row == false){
            $origemJogador = 0;
        } else {
            $origemJogador = $row['clube'];
        }

        $query_contrato = "INSERT INTO
                    contratos_tecnico
                SET
                    tecnico=:tecnico, clube=:clube, prazo=:prazo, tipoContrato=:tipoContrato, modificadorNivel=0, salario=0
                ON DUPLICATE KEY UPDATE
                    clube=:clubeNovo, prazo=:prazoNovo";
        $stmt = $this->conn->prepare( $query_contrato );
        $stmt->bindParam(":tecnico", $idTecnico);
        $stmt->bindParam(":tipoContrato", $tipoTransferencia);
        $stmt->bindParam(":clube", $idClubeDestino);
        $stmt->bindParam(":prazo", $prazo);
        $stmt->bindParam(":clubeNovo", $idClubeDestino);
        $stmt->bindParam(":prazoNovo", $prazo);
        if($stmt->execute()){

        } else {
            $error_count++;

        }

        if ((int)$origemJogador !== (int)$idClubeDestino) {
            $query_transferencia = "INSERT INTO transferencias_tecnico
            SET
                tecnico=:tecnico, clubeOrigem=:clubeOrigem, clubeDestino=:clube, tipoTransferencia=:tipoTransferencia, status_execucao=1";
            $stmt = $this->conn->prepare( $query_transferencia );
            $stmt->bindParam(":tecnico", $idTecnico);
            $stmt->bindParam(":tipoTransferencia", $tipoTransferencia);
            $stmt->bindParam(":clube", $idClubeDestino);
            $stmt->bindParam(":clubeOrigem", $origemJogador);
            if($stmt->execute()){

            } else {
                $error_count++;

            }
        }

        if($error_count == 0){
            return true;
        } else {
            return false;
        }

    }


        //transpor para tabela de exportação
        function exportacao($idPais = null, $idTime = null, $idLiga = null){

            $idPais = $idPais !== null ? htmlspecialchars(strip_tags((string)$idPais)) : null;
            $idTime = $idTime !== null ? htmlspecialchars(strip_tags((string)$idTime)) : null;
			$idLiga = $idLiga !== null ? htmlspecialchars(strip_tags((string)$idLiga)) : null;

            if($idTime != null){
                $query = "SELECT DISTINCT a.ID, CONCAT(a.Nome,' [',p.sigla,']' ) as Nome, IFNULL(FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365),0) as Idade, a.Nivel, a.Mentalidade, a.Estilo, a.externalID 
                FROM contratos_tecnico c 
                INNER JOIN tecnico a ON c.tecnico = a.ID 
                INNER JOIN clube b ON c.clube = b.ID 
                LEFT JOIN paises p ON a.Pais = p.id 
                WHERE c.clube = :clube";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":clube", $idTime);
                $stmt->execute();
                return $stmt;
            } else if($idPais != null){
                $query = "SELECT DISTINCT a.ID, CONCAT(a.Nome,' [',p.sigla,']' ) as Nome, IFNULL(FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365),0) as Idade, a.Nivel, a.Mentalidade, a.Estilo, a.externalID 
                FROM clube b 
                INNER JOIN contratos_tecnico c ON c.clube = b.ID 
                INNER JOIN tecnico a ON c.tecnico = a.ID 
                LEFT JOIN paises p ON a.Pais = p.id 
                WHERE b.Pais = :pais";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":pais", $idPais);
                $stmt->execute();
                return $stmt;
            } else if($idLiga != null){
                $query = "SELECT DISTINCT a.ID, CONCAT(a.Nome,' [',p.sigla,']' ) as Nome, IFNULL(FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365),0) as Idade, a.Nivel, a.Mentalidade, a.Estilo, a.externalID 
                FROM clube b 
                INNER JOIN contratos_tecnico c ON c.clube = b.ID 
                INNER JOIN tecnico a ON c.tecnico = a.ID 
                LEFT JOIN paises p ON a.Pais = p.id 
                WHERE b.liga = :liga";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":liga", $idLiga);
                $stmt->execute();
                return $stmt;
            }

            return false;
        }

        function infoTecnico($idTime){

            $idTime = htmlspecialchars(strip_tags($idTime));

            $query = "SELECT t.Nome, t.ID, FLOOR((DATEDIFF(CURDATE(), t.Nascimento))/365) as idade, t.Nascimento, t.Nivel, t.Mentalidade, t.Estilo, p.id as idPais, p.bandeira as bandeiraPais, p.sigla as siglaPais, c.modificadorNivel, c.prazo as encerramento, p.dono as donoTecnico, t.Sexo, t.foto 
            FROM contratos_tecnico c
            LEFT JOIN tecnico t ON t.ID = c.tecnico
            LEFT JOIN paises p ON t.Pais = p.ID
            WHERE c.clube = :clube";
            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(":clube", $idTime);
            $stmt->execute();

            return $stmt;
        }

        function ultimaTransferencia($id_jogador, $id_time){

            $id_jogador = htmlspecialchars(strip_tags($id_jogador));
            $id_time = htmlspecialchars(strip_tags($id_time));


        $query = "SELECT c.ID, c.Nome, t.data FROM transferencias_tecnico t
        LEFT JOIN clube c ON t.clubeOrigem = c.ID
        WHERE t.tecnico=:tecnico AND t.clubeDestino=:clubeDestino ORDER BY t.data DESC LIMIT 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(":clubeDestino",$id_time);
        $stmt->bindParam(":tecnico",$id_jogador);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row) {
            $row['data'] = date("d-m-Y", strtotime($row['data']));
            $nomeClube = isset($row['Nome']) ? $row['Nome'] : '';
            if($nomeClube == ""){
                $nomeClube = "Sem clube";
            }
            $results = array("Clube" => $nomeClube, "Data" => $row['data'], "ID" => isset($row['ID']) ? $row['ID'] : 0);
        } else {
            $results = array("Clube" => "Sem clube", "Data" => "indet.", "ID" => 0);
        }

        return $results;
        }

        function geranomes($origemNomes, $origemSobrenomes,$nomeDuplo, $sexo){

            $listaNomes = array();

            $busca = ($sexo == 1 ? 'F' : 'M');
            if($origemNomes == 0){
                $query = "SELECT Nome FROM gen_nomes WHERE {$busca} = 1";
                $stmt = $this->conn->prepare($query);
                $stmt->execute();
                while($result = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $listaNomes[] = $result['Nome'];
                }
            } else {
                $query = "SELECT Nome FROM gen_nomes WHERE Origem = ? AND {$busca} = 1";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(1,$origemNomes);
                $stmt->execute();
                while($result = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $listaNomes[] = $result['Nome'];
                }
            }

            $listaSobrenomes = array();
            if($origemSobrenomes == 0){
                $query = "SELECT Sobrenome FROM gen_sobrenomes WHERE {$busca} = 1";
                $stmt = $this->conn->prepare($query);
                $stmt->execute();
                while($result = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $listaSobrenomes[] = $result['Sobrenome'];
                }

            } else {
                $query = "SELECT Sobrenome FROM gen_sobrenomes WHERE Origem = ? AND {$busca} = 1";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(1,$origemSobrenomes);
                $stmt->execute();
                while($result = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $listaSobrenomes[] = $result['Sobrenome'];
                }
            }

            //$nome = array_rand($listaNomes);

            $nome = random_int(0,count($listaNomes) - 1);
            $nome = $listaNomes[$nome];
            if($nomeDuplo === true){
                //$segundoNome = array_rand($listaNomes);
                $segundoNome = random_int(0,count($listaNomes) - 1);
                $segundoNome = $listaNomes[$segundoNome];
                $nome = $nome . " " . $segundoNome;
            }
            $sobrenome = random_int(0,count($listaSobrenomes) - 1);
            //$sobrenome = array_rand($listaSobrenomes);
            $sobrenome = $listaSobrenomes[$sobrenome];

            return $nome . " " . $sobrenome;
            //return $origemNomes . "- " . $origemSobrenomes . "- " . $nomeDuplo;
        }

        function randomTecnico($nacionalidade, $origemNomes, $origemSobrenomes,$idadeMin,$idadeMax,$nivelMin,$nivelMax,$nivelMed,$idadeMed,$ocorrenciaNomeDuplo, $indiceMiscigenacao, $sexo){

            if($idadeMin == 0){
                $idadeMin = 18;
            }

            if($idadeMax == 0){
                $idadeMax = 80;
            }

            if($nivelMin == 0){
                $nivelMin = 1;
            }

            if($nivelMax == 0){
                $nivelMax = 10;
            }

            if($nivelMax > 99){
                $nivelMax = 99;
            }

            if($nivelMin < 1){
                $nivelMin = 1;
            }

            if($nivelMed == 0){
                $nivelMed = round((($nivelMin + $nivelMax)/2),0);
            }

            if($idadeMed == 0){
                $idadeMed = round((($idadeMin + $idadeMax)/2),0);
            }


            $this->nivel = $this->sorteia($nivelMin,$nivelMax,$nivelMed);
            $idade = $this->sorteia($idadeMin,$idadeMax,$idadeMed);
            $this->mentalidade = $this->sorteia(1,5);
            $this->estilo = $this->sorteia(1,5);
            $this->nascimento = $this->aniversario_reverso($idade);

            $this->pais = $nacionalidade;

            //nome e sobrenome
            //chance de nome duplo
            $chanceNomeDuplo = mt_rand(1,101);
            if($chanceNomeDuplo <= $ocorrenciaNomeDuplo){
                $nomeDuplo = true;
            } else {
                $nomeDuplo = false;
            }

            //chance de miscigenacao
            $chanceMiscigenacao = mt_rand(0,101);
            if($chanceMiscigenacao <= $indiceMiscigenacao){
                $this->nome = $this->geranomes($origemNomes, $origemSobrenomes, $nomeDuplo, $sexo);
            } else {
                $this->nome = $this->geranomes($origemNomes, $origemNomes, $nomeDuplo, $sexo);
            }



        }



        function sorteia($inferior, $superior, $media = null){

            if($media == null){

                return (float)mt_rand($inferior, $superior);

            }

            $desvPadInf = ($media - $inferior) / 3.0;
            $desvPadSup = ($superior - $media) / 3.0;

            do {
                $rand1 = (float)mt_rand()/(float)mt_getrandmax();
                $rand2 = (float)mt_rand()/(float)mt_getrandmax();
                $gaussian_number = sqrt(-2 * log($rand1)) * cos(2 * M_PI * $rand2);
                if($media == $inferior){
                    $gaussian_number = abs($gaussian_number);
                }
                if($media == $superior){
                    $gaussian_number = - abs($gaussian_number);
                }
                if ($gaussian_number < 0) {
                    $numeroSorteado = round($media + $desvPadInf*$gaussian_number);
                } else {
                    $numeroSorteado = round($media + $desvPadSup*$gaussian_number);
                }
            } while ($numeroSorteado < $inferior || $numeroSorteado > $superior);

        return $numeroSorteado;

        }


        function proporTransferencia($idTecnico, $clubeOrigem, $clubeDestino, $tipoTransferencia = 0, $mensagem = null, $remetenteNome = null){

            $mensagensJson = null;
            if (!empty($mensagem) && trim($mensagem) !== '') {
                $historico = [
                    [
                        'remetente' => $remetenteNome ?: 'Proponente',
                        'tipo' => 'proposta',
                        'texto' => trim(htmlspecialchars(strip_tags($mensagem))),
                        'data' => date('Y-m-d H:i:s')
                    ]
                ];
                $mensagensJson = json_encode($historico, JSON_UNESCAPED_UNICODE);
            }

            $query_transferencia = "INSERT INTO transferencias_tecnico
            SET
                tecnico=:tecnico, clubeOrigem=:clubeOrigem, clubeDestino=:clube, tipoTransferencia=:tipoTransferencia, status_execucao=0, mensagens=:mensagens";
            $stmt = $this->conn->prepare( $query_transferencia );
            $stmt->bindParam(":tecnico", $idTecnico);
            $stmt->bindParam(":tipoTransferencia", $tipoTransferencia);
            $stmt->bindParam(":clube", $clubeDestino);
            $stmt->bindParam(":clubeOrigem", $clubeOrigem);
            $stmt->bindParam(":mensagens", $mensagensJson);

            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        public function avaliarProposta($idTransferencia, $acao, $mensagem = null, $remetenteNome = null){

            $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));
            $acao = htmlspecialchars(strip_tags($acao));

            // Carrega mensagens atuais para anexar se houver nova mensagem
            $queryMsg = "SELECT mensagens FROM transferencias_tecnico WHERE ID = ?";
            $stmtMsg = $this->conn->prepare($queryMsg);
            $stmtMsg->bindParam(1, $idTransferencia);
            $stmtMsg->execute();
            $rowMsg = $stmtMsg->fetch(PDO::FETCH_ASSOC);
            $historico = [];
            if (!empty($rowMsg['mensagens'])) {
                $decoded = json_decode($rowMsg['mensagens'], true);
                if (is_array($decoded)) {
                    $historico = $decoded;
                }
            }

            if (!empty($mensagem) && trim($mensagem) !== '') {
                $historico[] = [
                    'remetente' => $remetenteNome ?: 'Usuário',
                    'tipo' => $acao,
                    'texto' => trim(htmlspecialchars(strip_tags($mensagem))),
                    'data' => date('Y-m-d H:i:s')
                ];
            }
            $mensagensJson = !empty($historico) ? json_encode($historico, JSON_UNESCAPED_UNICODE) : null;

            if($acao == 'recusar'){
                $query = "UPDATE transferencias_tecnico SET status_execucao = 3, dataConclusao = NOW(), mensagens = :mensagens WHERE ID = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':mensagens', $mensagensJson);
                $stmt->bindParam(':id', $idTransferencia);

            }

            if($acao == 'aceitar'){



                $infoquery = "SELECT tecnico, clubeOrigem, clubeDestino FROM transferencias_tecnico WHERE ID = ?";
                $stmt = $this->conn->prepare($infoquery);
                $stmt->bindParam(1,$idTransferencia);
                if($stmt->execute()){
                } else {
                    return false;
                }
                $row = $stmt->fetch(PDO::FETCH_ASSOC);


                //verificar se o time tem técnico e demitir
                $queryVerificacao = "SELECT tecnico FROM contratos_tecnico WHERE clube=:clube";
                $stmt = $this->conn->prepare($queryVerificacao);
                $stmt->bindParam(":clube", $row['clubeDestino']);
                $stmt->execute();
                $tecnicoAntigo = $stmt->fetchColumn();
                if($tecnicoAntigo != null && $tecnicoAntigo !== 0){
                    $this->demitir($tecnicoAntigo, $row['clubeDestino']);
                }

                if($row['clubeOrigem'] == 0){
                    $prequery = "INSERT INTO contratos_tecnico SET
                    clube=:clube, prazo=0, tipoContrato=0, tecnico=:tecnico";
                    $stmt = $this->conn->prepare($prequery);
                } else {
                    $prequery = "UPDATE contratos_tecnico
                    SET
                        clube=:clube, prazo=0, tipoContrato=0
                        WHERE tecnico=:tecnico AND clube=:clubeOrigem";
                    $stmt = $this->conn->prepare($prequery);
                    $stmt->bindParam(':clubeOrigem',$row['clubeOrigem']);
                }
                $stmt->bindParam(':clube',$row['clubeDestino']);
                $stmt->bindParam(':tecnico',$row['tecnico']);

                if($stmt->execute()){
                } else {
                    return false;
                }



                $newquery = "UPDATE transferencias_tecnico SET status_execucao = 3, dataConclusao = NOW() WHERE ID <> ? AND tecnico = ? AND status_execucao <> 1";
                $stmt = $this->conn->prepare($newquery);
                $stmt->bindParam(1,$idTransferencia);
                $stmt->bindParam(2,$row['tecnico']);
                //$stmt->bindParam(3,$row['clubeDestino']);
                $stmt->execute();

                $query = "UPDATE transferencias_tecnico SET status_execucao = 1, dataConclusao = NOW() WHERE ID = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(1,$idTransferencia);


            }

            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function demitir($idTecnico,$idClube){

            //verificar tipo transferencia
                    $query_origem = "SELECT tipoContrato FROM contratos_tecnico WHERE tecnico=:tecnico AND clube=:clube";

                    $stmt = $this->conn->prepare( $query_origem );
                    $stmt->bindParam(":tecnico", $idTecnico);
                    $stmt->bindParam(":clube", $idClube);
                    $stmt->execute();
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if($row == false){
                        $tipoContrato = 0;
                    } else {
                        $tipoContrato = $row['tipoContrato'];
                    }

                    $error_count = 0;

              $query_contrato = "DELETE FROM
                            contratos_tecnico
                        WHERE
                            tecnico=:tecnico AND clube=:clube";
                $stmt = $this->conn->prepare( $query_contrato );
                $stmt->bindParam(":tecnico", $idTecnico);
                $stmt->bindParam(":clube", $idClube);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }

                if($tipoContrato == 0){
                            $query_transferencia = "INSERT INTO transferencias_tecnico
                            SET
                                tecnico=:tecnico, clubeOrigem=:clubeOrigem, clubeDestino=0, tipoTransferencia=:tipoTransferencia, status_execucao=1";
            $stmt = $this->conn->prepare( $query_transferencia );
            $stmt->bindParam(":tecnico", $idTecnico);
            $stmt->bindParam(":tipoTransferencia", $tipoContrato);
            $stmt->bindParam(":clubeOrigem", $idClube);
            if($stmt->execute()){
            } else {
            $error_count++;
            }

                }


                if($error_count == 0){
                    return true;
                } else {
                    return false;
                }

            }

            function pesquisaAvancada($nivelMin, $nivelMax, $nome, $nacionalidade, $mentalidade, $estilo, $semclube, $sexo, $apenasConfusa, $usuarioLogado, $liga){

            $nivelMin = htmlspecialchars(strip_tags((string)($nivelMin ?? '')));
            $nivelMax = htmlspecialchars(strip_tags((string)($nivelMax ?? '')));
            $nome = (!empty($nome) && trim((string)$nome) !== '') ? trim(htmlspecialchars(strip_tags((string)$nome))) : null;
            $nacionalidade = (!empty($nacionalidade) && (int)$nacionalidade > 0) ? (int)$nacionalidade : null;
            $mentalidade = (!empty($mentalidade) && (int)$mentalidade > 0) ? (int)$mentalidade : null;
            $estilo = (!empty($estilo) && (int)$estilo > 0) ? (int)$estilo : null;
            $semclube = (!empty($semclube)) ? 1 : null;
            $sexo = htmlspecialchars(strip_tags((string)($sexo ?? '')));
            $apenasConfusa = (!empty($apenasConfusa)) ? 1 : null;
            $liga = (!empty($liga) && (int)$liga > 0) ? (int)$liga : null;

            $subquery = '';
            if($estilo !== null){
                $subquery .= ' AND estiloIndex = :estilo ';
            }

            if($nome !== null){
                $subquery .= ' AND nomeJogador LIKE :nome ';
            }

            if($nacionalidade !== null){
                $subquery .= ' AND nacionalidade = :nacionalidade ';
            }

            if($mentalidade !== null){
                $subquery .= ' AND mentalidadeIndex = :mentalidade ';
            }
			
            if($liga !== null){
                $subquery .= ' AND idLiga = :liga ';
            }

            if($semclube !== null){
                $subquery .= ' AND idClube = 0  ';
            }

            if($apenasConfusa === null){
                $subquery .= ' AND ranqueavel = 0 ';
            }

            $subquery .= ' AND disponibilidade <> "Aposentado" AND disponibilidade <> "Expatriado" AND disponibilidade <> "Falecido" ';


            $query = "SELECT t1.*, d.Nome as nomeClube, d.Escudo as escudoClube  FROM (SELECT t.ID as idJogador, t.Nome as nomeJogador, FLOOR(DATEDIFF(NOW(),t.Nascimento)/365) as idadeJogador, m.Nome as mentalidade, e.Nome as estilo, '-' as cobrancaFalta, t.Sexo as sexoJogador, t.Pais as nacionalidade, 'T' as stringPosicoes,
            '-' as valor, t.Nivel as nivel, CASE WHEN t.disponibilidade = -1 THEN 'Aposentado' WHEN t.disponibilidade = 0 THEN 'Não' WHEN t.disponibilidade = -2 THEN 'Expatriado' WHEN t.disponibilidade = -3 THEN 'Falecido' ELSE 'Sim' END as disponibilidade, p.bandeira, q.bandeira as bandeiraClube, q.ID as paisClube, CASE WHEN b.ID is not NULL THEN b.ID ELSE 0 END as idClube, b.liga as idLiga, l.Nome as ligaClube, '-' as posicaoBaseJogador, t.Mentalidade as mentalidadeIndex, t.Estilo as estiloIndex, p.ranqueavel, CASE WHEN p.dono <> :usuarioLogado THEN 0 ELSE 1 END as donoJogador, c.tipoContrato
            FROM tecnico t
            LEFT JOIN paises p ON t.Pais = p.id
            LEFT JOIN contratos_tecnico c ON t.ID = c.tecnico AND c.tipoContrato = 0
            LEFT JOIN clube b ON b.ID = c.clube
            LEFT JOIN paises q ON b.Pais = q.ID
            LEFT JOIN mentalidade_tecnico m ON t.Mentalidade = m.ID
            LEFT JOIN estilo_tecnico e ON t.Estilo = e.ID
            LEFT JOIN liga l ON l.ID = b.liga) t1
            LEFT JOIN clube d ON d.ID = t1.idClube
            WHERE (tipoContrato = 0 OR tipoContrato is NULL) AND nivel >= :nivelMin AND nivel <= :nivelMax AND
                 sexoJogador = :sexo " . $subquery;


            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':nivelMin',$nivelMin);
            $stmt->bindParam(':nivelMax',$nivelMax);
            $stmt->bindParam(':usuarioLogado',$usuarioLogado);
            $stmt->bindParam(':sexo',$sexo);
            if($mentalidade !== null){
                $stmt->bindParam(':mentalidade',$mentalidade);
            }
            if($liga !== null){
                $stmt->bindParam(':liga',$liga);
            }
            if($estilo !== null){
                $stmt->bindParam(':estilo',$estilo);
            }
            if($nome !== null){
                $nomeParam = "%".$nome."%";
                $stmt->bindParam(':nome',$nomeParam);
            }
            if($nacionalidade !== null){
                $stmt->bindParam(':nacionalidade',$nacionalidade);
            }
            $stmt->execute();
            return $stmt;
        }

        function falecer($idTecnico, $idClube = null, $dataFalecimento = null, $propagarVinculo = true){
            $idTecnico = htmlspecialchars(strip_tags((string)$idTecnico));
            if (empty($dataFalecimento)) {
                $dataFalecimento = date('Y-m-d');
            } else {
                $dataFalecimento = htmlspecialchars(strip_tags((string)$dataFalecimento));
            }

            $error_count = 0;
            $query = "UPDATE " . $this->table_name . " SET disponibilidade = -3, data_falecimento = ? WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $dataFalecimento);
            $stmt->bindParam(2, $idTecnico);
            if(!$stmt->execute()){
                $error_count++;
            }

            // Buscar todos os contratos existentes (clubes e seleções) para demitir e registrar histórico
            $queryContratos = "SELECT clube FROM contratos_tecnico WHERE tecnico = ?";
            $stmtContratos = $this->conn->prepare($queryContratos);
            $stmtContratos->bindParam(1, $idTecnico);
            $stmtContratos->execute();
            $clubes = $stmtContratos->fetchAll(PDO::FETCH_COLUMN);

            if(!empty($clubes)){
                foreach($clubes as $clubeId){
                    if((int)$clubeId > 0){
                        $this->demitir($idTecnico, (int)$clubeId);
                    }
                }
            }

            // Garantir a remoção de qualquer contrato residual (incluindo seleções)
            $queryLimparContratos = "DELETE FROM contratos_tecnico WHERE tecnico = ?";
            $stmtLimpar = $this->conn->prepare($queryLimparContratos);
            $stmtLimpar->bindParam(1, $idTecnico);
            $stmtLimpar->execute();

            if ($propagarVinculo) {
                try {
                    $stmtVinc = $this->conn->prepare("SELECT id_jogador FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
                    $stmtVinc->execute([(int)$idTecnico]);
                    $idJog = (int)$stmtVinc->fetchColumn();
                    if ($idJog > 0) {
                        require_once __DIR__ . '/jogador.php';
                        $jog = new Jogador($this->conn);
                        $jog->falecer($idJog, null, $dataFalecimento, false);
                    }
                } catch (Exception $e) {}
            }

            if($error_count > 0){
                return false;
            } else {
                return true;
            }
        }

        function aposentar($idTecnico, $idClube = null){
            $idTecnico = htmlspecialchars(strip_tags((string)$idTecnico));
            $error_count = 0;
            $query = "UPDATE " . $this->table_name . " SET disponibilidade = -1, data_falecimento = NULL WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $idTecnico);
            if(!$stmt->execute()){
                $error_count++;
            }

            if($idClube != null && $idClube != 0){
                if(!$this->demitir($idTecnico, $idClube)){
                    $error_count++;
                }
            }
            return ($error_count === 0);
        }

        function expatriar($idTecnico, $idClube = null){
            $idTecnico = htmlspecialchars(strip_tags((string)$idTecnico));
            $error_count = 0;
            $query = "UPDATE " . $this->table_name . " SET disponibilidade = -2, data_falecimento = NULL WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $idTecnico);
            if(!$stmt->execute()){
                $error_count++;
            }

            if($idClube != null && $idClube != 0){
                if(!$this->demitir($idTecnico, $idClube)){
                    $error_count++;
                }
            }
            return ($error_count === 0);
        }

        function convocar($idTecnico, $selecaoDestino,$tipoContrato){
            $idTecnico = htmlspecialchars(strip_tags($idTecnico));
            $selecaoDestino = htmlspecialchars(strip_tags($selecaoDestino));
            $tipoContrato = htmlspecialchars(strip_tags($tipoContrato));

            if($tipoContrato == 0){
                $tipoContrato = 1;
            }

            $query = "INSERT INTO contratos_tecnico (tecnico, clube, modificadorNivel, prazo, tipoContrato, salario) VALUES (?, ?, 0, 0, ?, 0) ON DUPLICATE KEY UPDATE tecnico = tecnico";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $idTecnico);
            $stmt->bindParam(2, $selecaoDestino);
            $stmt->bindParam(3, $tipoContrato);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }

        }


        public function contarPropostas($idUsuario, $somenteRecebidas = null){

            $idUsuario = htmlspecialchars(strip_tags($idUsuario));

            if($somenteRecebidas == null){
            $subQuery = "UNION
            SELECT t.id FROM transferencias_tecnico t
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN paises p ON d.Pais = p.id
            WHERE p.dono = ? AND (t.status_execucao != 1 OR (t.clubeOrigem != 0 AND t.clubeDestino != 0))";
            } else {
                $subQuery = "";
            }

        $query = "SELECT t.id FROM transferencias_tecnico t
        LEFT JOIN tecnico j ON t.tecnico = j.id
        LEFT JOIN paises p ON j.Pais = p.id
        WHERE p.dono = ? AND t.status_execucao = 0 ".$subQuery;

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$idUsuario);
        if($somenteRecebidas == null){
            $stmt->bindParam(2,$idUsuario);
        }
        $stmt->execute();

        $num = $stmt->rowCount();

        return $num;
        }

        function lerPropostasPendentes($idUsuario, $from_record_num, $records_per_page){
            $idUsuario = htmlspecialchars(strip_tags((string)($idUsuario ?? '')));

            $query = "SELECT j.Nome as nomeJogador, c.id as idClubeOrigem, d.id as idClubeDestino, c.Nome as clubeOrigem, d.Nome as clubeDestino, c.Escudo as escudoOrigem, d.Escudo as escudoDestino, j.id as idJogador, 'inbox' as direcao, t.data as data, t.dataConclusao as dataConclusao, j.Nivel as nivelJogador, t.status_execucao as status_execucao, t.id as idTransferencia, (case when t.status_execucao = 0 then 1 when t.status_execucao = 3 then 2 end) as precedencia, t.mensagens
            FROM transferencias_tecnico t
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            LEFT JOIN tecnico j ON t.tecnico = j.id
            LEFT JOIN paises p ON c.Pais = p.id
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN paises q ON j.Pais = q.id
            WHERE ((p.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)) OR (c.id = 0 AND q.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)))
            UNION
            SELECT j.Nome as nomeJogador, c.id as idClubeOrigem, d.id as idClubeDestino, c.Nome as clubeOrigem, d.Nome as clubeDestino, c.Escudo as escudoOrigem, d.Escudo as escudoDestino, j.id as idJogador, 'outbox' as direcao, t.data as data, t.dataConclusao as dataConclusao, j.Nivel as nivelJogador, t.status_execucao, t.id as idTransferencia, (case when t.status_execucao = 2 then 1 else 2 end) as precedencia, t.mensagens
            FROM transferencias_tecnico t
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN tecnico j ON t.tecnico = j.id
            LEFT JOIN paises p ON d.Pais = p.id
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            WHERE p.dono = ? AND (t.status_execucao != 1 OR (t.clubeOrigem != 0 AND t.clubeDestino != 0))
            ORDER BY precedencia ASC, data DESC
            LIMIT " . (int)$from_record_num . ", " . (int)$records_per_page;

            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(1,$idUsuario);
            $stmt->bindParam(2,$idUsuario);
            $stmt->bindParam(3,$idUsuario);
            $stmt->execute();

            return $stmt;

        }


        function verificarDonoTimeVinculado($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT p.dono FROM tecnico t LEFT JOIN contratos_tecnico c ON c.tecnico = t.ID AND c.tipoContrato = 0 LEFT JOIN clube b ON b.ID = c.clube LEFT JOIN paises p ON b.Pais = p.id WHERE t.ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $idDono = $row ? $row['dono'] : null;

            return $idDono;

        }

        function verificarDono($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT p.dono FROM tecnico t LEFT JOIN paises p ON t.Pais = p.id WHERE t.ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $idDono = $row ? $row['dono'] : null;
            return $idDono;

        }


        function editar($idTecnico,$idTime,$nomeTecnico,$nacionalidadeTecnico,$nascimentoTecnico,$nivelTecnico,$isDono,$mentalidadeTecnico = null, $estiloTecnico = null, $foto = null,  $desdeContrato = null, $atividadeTecnico = null, $dataFalecimento = null){

            $idTecnico = htmlspecialchars(strip_tags((string)($idTecnico ?? '')));
            $idTime = ($idTime !== null && $idTime !== '') ? htmlspecialchars(strip_tags((string)$idTime)) : null;
            $nomeTecnico = htmlspecialchars(strip_tags((string)($nomeTecnico ?? '')));
            $nacionalidadeTecnico = htmlspecialchars(strip_tags((string)($nacionalidadeTecnico ?? '')));
            $nascimentoTecnico = htmlspecialchars(strip_tags((string)($nascimentoTecnico ?? '')));
            $nivelTecnico = htmlspecialchars(strip_tags((string)($nivelTecnico ?? '')));
            $mentalidadeTecnico = ($mentalidadeTecnico !== null && $mentalidadeTecnico !== '') ? htmlspecialchars(strip_tags((string)$mentalidadeTecnico)) : null;
            $estiloTecnico = ($estiloTecnico !== null && $estiloTecnico !== '') ? htmlspecialchars(strip_tags((string)$estiloTecnico)) : null;
			$foto = ($foto !== null && $foto !== '') ? htmlspecialchars(strip_tags((string)$foto)) : null;
			$desdeContrato = ($desdeContrato !== null && $desdeContrato !== '') ? htmlspecialchars(strip_tags((string)$desdeContrato)) : null;
            $atividadeTecnico = ($atividadeTecnico !== null && $atividadeTecnico !== '') ? (int)$atividadeTecnico : null;
            $dataFalecimento = ($dataFalecimento !== null && $dataFalecimento !== '') ? htmlspecialchars(strip_tags((string)$dataFalecimento)) : null;

            if($nivelTecnico > 10){
              $nivelTecnico = 10;
            }

            if($nivelTecnico < 1){
              $nivelTecnico = 1;
            }

            if($isDono){
              $nome = $nomeTecnico;
              $nacionalidade = $nacionalidadeTecnico;
              $nascimento = $nascimentoTecnico;

              if($atividadeTecnico !== null){
                  if($atividadeTecnico === -3){
                      if(empty($dataFalecimento)){
                          $dataFalecimento = date('Y-m-d');
                      }
                      $queryAtividade = " disponibilidade=-3, data_falecimento=:dataFalecimento, ";
                  } else {
                      $dataFalecimento = null;
                      $queryAtividade = " disponibilidade=:disponibilidade, data_falecimento=NULL, ";
                  }
              } else {
                  $queryAtividade = "";
              }

              if($mentalidadeTecnico != null){
                $mentalidade = $mentalidadeTecnico;
                $queryMentalidade = " Mentalidade=:mentalidade, ";
              } else {
                $queryMentalidade = "";
              }

              if($estiloTecnico != null){
                $estilo = $estiloTecnico;
                $queryEstilo = " Estilo=:estilo, ";
              } else {
                $queryEstilo = "";
              }
			  
			  if($foto != "" && $foto != null){
			   	$query_foto = ", foto=:foto";
			  } else {
				$query_foto = "";
			  }

              $query = "UPDATE tecnico SET Nome=:nome, Nascimento=:nascimento, Pais=:nacionalidade, ".$queryMentalidade ." " .$queryEstilo . $queryAtividade . " Nivel=:nivel ".$query_foto. " WHERE ID = :id";
            } else {
              $query = "UPDATE tecnico SET Nivel=:nivel WHERE ID = :id";
            }

            $nivel = $nivelTecnico;

            $stmt = $this->conn->prepare($query);

            $stmt->bindParam(":id", $idTecnico);
            $stmt->bindParam(":nivel",$nivel);
			
			if($isDono && $foto != "" && $foto != null){
				$stmt->bindParam(":foto", $foto);
			} 

            if($isDono){
              $stmt->bindParam(":nome", $nome);
              $stmt->bindParam(":nascimento", $nascimento);
              $stmt->bindParam(":nacionalidade",$nacionalidade);

              if($atividadeTecnico !== null){
                  if($atividadeTecnico === -3){
                      $stmt->bindParam(":dataFalecimento", $dataFalecimento);
                  } else {
                      $stmt->bindParam(":disponibilidade", $atividadeTecnico);
                  }
              }

              if(isset($mentalidade)){
                $stmt->bindParam(":mentalidade", $mentalidade);
              }

              if(isset($estilo)){
                  $stmt->bindParam(":estilo", $estilo);
              }
            }

			$error_count = 0;
            if($stmt->execute()){
                
            } else {
                $error_count++;
            }
			
			if($isDono && $desdeContrato != null){
				if($this->alterarInicioContrato($idTecnico,$idTime, $desdeContrato)){

				} else {
					$error_count++;
				}
			}

            if($isDono && $atividadeTecnico === -3){
                $queryContratos = "SELECT clube FROM contratos_tecnico WHERE tecnico = ?";
                $stmtContratos = $this->conn->prepare($queryContratos);
                $stmtContratos->bindParam(1, $idTecnico);
                $stmtContratos->execute();
                $clubes = $stmtContratos->fetchAll(PDO::FETCH_COLUMN);

                if(!empty($clubes)){
                    foreach($clubes as $clubeId){
                        if((int)$clubeId > 0){
                            $this->demitir($idTecnico, (int)$clubeId);
                        }
                    }
                }

                $queryLimparContratos = "DELETE FROM contratos_tecnico WHERE tecnico = ?";
                $stmtLimpar = $this->conn->prepare($queryLimparContratos);
                $stmtLimpar->bindParam(1, $idTecnico);
                $stmtLimpar->execute();

                try {
                    $stmtVinc = $this->conn->prepare("SELECT t.id_jogador, j.disponibilidade FROM " . $this->table_name . " t INNER JOIN jogador j ON j.ID = t.id_jogador WHERE t.ID = ? LIMIT 1");
                    $stmtVinc->execute([(int)$idTecnico]);
                    $rowVinc = $stmtVinc->fetch(PDO::FETCH_ASSOC);
                    if ($rowVinc && (int)$rowVinc['id_jogador'] > 0 && (int)$rowVinc['disponibilidade'] !== -3) {
                        require_once __DIR__ . '/jogador.php';
                        $jog = new Jogador($this->conn);
                        $jog->falecer((int)$rowVinc['id_jogador'], null, $dataFalecimento, false);
                    }
                } catch (Exception $e) {}
            }
			
			if($error_count == 0){
				return true;
			} else {
				return false;
			}

        }

        public function coletarTecnicoTime($idTime){
          $idTime = htmlspecialchars(strip_tags($idTime));

          $query = "SELECT a.ID as id, CONCAT(a.Nome,' [',p.sigla,']' ) as Nome, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, a.Nivel, a.Mentalidade, a.Estilo FROM tecnico a LEFT JOIN contratos_tecnico c ON c.tecnico = a.ID LEFT JOIN paises p ON a.Pais = p.ID WHERE c.clube = ?";
          $stmt = $this->conn->prepare( $query );
          $stmt->bindParam(1, $idTime);
          $stmt->execute();

          return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }


        public function enviarEmailProposta($idTecnico, $clubeOrigem, $clubeDestino, $idTransferencia){
           $isLocalhost = (DIRECTORY_SEPARATOR === '\\')
               || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'])
               || (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost:') === 0);
           if ($isLocalhost) {
               return false;
           }

           $idTecnico       = htmlspecialchars(strip_tags($idTecnico));
           $clubeOrigem     = htmlspecialchars(strip_tags($clubeOrigem));
           $clubeDestino    = htmlspecialchars(strip_tags($clubeDestino));
           $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));

           // e-mail do dono do clube/seleção de origem (ou do país do técnico se sem clube)
           if ($clubeOrigem) {
               $query = "SELECT usuarios.email FROM clube LEFT JOIN paises ON paises.id = clube.pais LEFT JOIN usuarios ON usuarios.id = paises.dono WHERE clube.id = ?";
               $bindVal = $clubeOrigem;
           } else {
               $query = "SELECT usuarios.email FROM tecnico LEFT JOIN paises ON paises.id = tecnico.Pais LEFT JOIN usuarios ON usuarios.id = paises.dono WHERE tecnico.id = ?";
               $bindVal = $idTecnico;
           }
           $stmt = $this->conn->prepare($query);
           $stmt->bindParam(1, $bindVal);
           $stmt->execute();
           $result = $stmt->fetch(PDO::FETCH_ASSOC);

           $to = $result['email'] ?? '';
           if (empty($to)) {
               return false;
           }

           // informações do técnico
           $stmt = $this->conn->prepare("SELECT Nome, Nivel FROM tecnico WHERE ID = ?");
           $stmt->bindParam(1, $idTecnico);
           $stmt->execute();
           $rowTec = $stmt->fetch(PDO::FETCH_ASSOC);
           $nomeTecnico = $rowTec['Nome'] ?? 'Técnico';
           $nivelTecnico = $rowTec['Nivel'] ?? '-';

           // informações do clube proponente (destino)
           $stmt = $this->conn->prepare("SELECT Nome, Escudo FROM clube WHERE ID = ?");
           $stmt->bindParam(1, $clubeDestino);
           $stmt->execute();
           $rowClube = $stmt->fetch(PDO::FETCH_ASSOC);
           $nomeClube  = $rowClube['Nome']   ?? 'Clube desconhecido';
           $escudoClube = $rowClube['Escudo'] ?? '';
           if (!empty($escudoClube)) {
               $escudoUrl = 'https://confusa.top/images/escudos/' . implode('/', array_map('rawurlencode', explode('/', $escudoClube)));
               $imgHtml = "<img align='middle' height='60' src='" . $escudoUrl . "' alt='" . htmlspecialchars($nomeClube, ENT_QUOTES, 'UTF-8') . "'/>";
           } else {
               $imgHtml = '';
           }

           // informações da transferência
           $stmt = $this->conn->prepare("SELECT mensagens FROM transferencias_tecnico WHERE ID = ?");
           $stmt->bindParam(1, $idTransferencia);
           $stmt->execute();
           $rowTransf = $stmt->fetch(PDO::FETCH_ASSOC);
           $mensagens = $rowTransf['mensagens'] ?? '';

           $subject = "[CONFUSA.top] " . $nomeClube . " fez uma proposta por " . $nomeTecnico;

           $mensagemExtraHtml = "";
           if (!empty($mensagens)) {
               $msgsDecoded = json_decode($mensagens, true);
               if (is_array($msgsDecoded) && count($msgsDecoded) > 0) {
                   $lastMsg = end($msgsDecoded);
                   if (!empty($lastMsg['texto'])) {
                       $mensagemExtraHtml = "
                       <div style='margin-top: 16px; padding: 14px; background: #ffffff; border: 1px solid #e2e8f0; border-left: 4px solid #0284c7; border-radius: 6px; text-align: left;'>
                           <strong style='color: #0284c7; font-size: 12px; text-transform: uppercase; display: block; margin-bottom: 4px;'>Mensagem do Clube Proponente:</strong>
                           <div style='color: #334155; font-size: 14px; font-style: italic;'>\"" . nl2br(htmlspecialchars($lastMsg['texto'])) . "\"</div>
                       </div>";
                   }
               }
           }

           require_once($_SERVER['DOCUMENT_ROOT'] . "/elements/mail_template.php");

           $contentHtml = "
           <div style='text-align: center; margin-bottom: 20px;'>
               {$imgHtml}
               <div style='font-size: 18px; font-weight: 700; color: #0f172a; margin-top: 8px;'>" . htmlspecialchars($nomeClube) . "</div>
           </div>

           <div style='background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 20px; margin-bottom: 20px;'>
               <table width='100%' border='0' cellspacing='0' cellpadding='6' style='font-size: 14px;'>
                   <tr>
                       <td style='color: #64748b; font-weight: 600; width: 35%;'>Técnico:</td>
                       <td style='color: #0f172a; font-weight: 700;'>" . htmlspecialchars($nomeTecnico) . "</td>
                   </tr>
                   <tr>
                       <td style='color: #64748b; font-weight: 600;'>Nível:</td>
                       <td style='color: #0284c7; font-weight: 700;'>" . htmlspecialchars((string)$nivelTecnico) . "</td>
                   </tr>
                   <tr>
                       <td style='color: #64748b; font-weight: 600;'>Tipo:</td>
                       <td style='color: #0f172a; font-weight: 600;'>Contratação de Comissão Técnica</td>
                   </tr>
               </table>

               {$mensagemExtraHtml}
           </div>

           <p style='color: #475569; font-size: 14px; line-height: 1.5; margin: 0; text-align: center;'>
               Acesse o portal para <strong>aceitar</strong>, <strong>rejeitar</strong> ou realizar uma <strong>contraproposta</strong>.
           </p>";

           $html_content = renderConfusaEmail([
               'title' => 'Proposta de Contratação de Técnico',
               'subtitle' => 'Seu clube recebeu uma oferta para contratação de treinador.',
               'badge' => [
                   'text' => 'Comissão Técnica',
                   'bg' => '#e0f2fe',
                   'color' => '#0369a1'
               ],
               'content_html' => $contentHtml,
               'btn' => [
                   'url' => 'https://confusa.top/mercado/transferencias.php',
                   'text' => 'Acessar Central de Transferências'
               ]
           ]);

           $sendSuccess = false;
           try {
               require_once($_SERVER['DOCUMENT_ROOT']."/elements/mail_setup.php");
               $mail->clearAddresses();
               $mail->clearReplyTos();
               $mail->setFrom('no-reply@confusa.top', 'CONFUSA.top');
               $mail->addAddress($to);
               $mail->Subject = $subject;
               $mail->Body    = $html_content;
               $mail->isHTML(true);
               $sendSuccess = $mail->send();
           } catch (Exception $e) {
               $sendSuccess = false;
           }

           return $sendSuccess;
        }
		
				        function alterarInicioContrato($idTecnico,$idClube, $inicioNovo){

                $query_contrato = "UPDATE transferencias_tecnico SET data = :inicio   
                        WHERE
                            tecnico=:tecnico AND clubeDestino=:clube AND clubeOrigem=0 AND status_execucao = 1";
                $stmt = $this->conn->prepare( $query_contrato );
				$stmt->bindParam(":inicio", $inicioNovo);
                $stmt->bindParam(":tecnico", $idTecnico);
                $stmt->bindParam(":clube", $idClube);
                if($stmt->execute()){
					return true;
                } else {
                    return false;
                }
            

        }
		
		    function createSqlite(){

        //escrever query
        $query = "INSERT OR REPLACE INTO
                    " . $this->table_name . "(ID, Nome, Idade, Nivel, Mentalidade, Estilo) 
                VALUES 
                    (:id,:nome,:nascimento,:nivel,:mentalidade,:estilo)";

        $stmt = $this->conn->prepare($query);

        // posted values
		$this->id=htmlspecialchars(strip_tags((string)$this->id));
        $this->nome=trim(html_entity_decode(strip_tags((string)$this->nome), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->nascimento=htmlspecialchars(strip_tags((string)$this->nascimento));
        $this->nivel = (int)strip_tags((string)$this->nivel);
        if ($this->nivel < 1 || $this->nivel > 10) {
            $this->nivel = 5;
        }
        $this->mentalidade = (int)strip_tags((string)$this->mentalidade);
        if ($this->mentalidade < 1 || $this->mentalidade > 5) {
            $this->mentalidade = 3;
        }
        $this->estilo = (int)strip_tags((string)$this->estilo);
        if ($this->estilo < 1 || $this->estilo > 5) {
            $this->estilo = 3;
        }

        // bind values
		$stmt->bindParam(":id", $this->id);
        $stmt->bindParam(":nome", $this->nome);
		$stmt->bindValue(":nascimento", $this->nascimento);
        $stmt->bindParam(":nivel", $this->nivel);
        $stmt->bindParam(":mentalidade", $this->mentalidade);
        $stmt->bindParam(":estilo", $this->estilo);

        try {
            if ($stmt->execute()) {
                return true;
            }
            return false;
        } catch (\PDOException $e) {
            return false;
        }

    }

    function readAllAjax($item_pesquisado, $dono = null){
        $item_pesquisado = htmlspecialchars(strip_tags($item_pesquisado));
        $dono = ($dono !== null && $dono !== '') ? (int)$dono : null;

        if($dono === null){
            $sub_query_fim = " WHERE (a.Nome LIKE ?) LIMIT 150";
        } else if($dono === 0){
            $sub_query_fim = " WHERE (p.dono = 0 OR p.dono IS NULL OR a.id IN (
                SELECT ct.tecnico 
                FROM contratos_tecnico ct 
                LEFT JOIN clube cl ON ct.clube = cl.id 
                LEFT JOIN paises pl ON cl.Pais = pl.id 
                WHERE pl.dono = 0 OR pl.dono IS NULL
            )) AND (a.Nome LIKE ?) ORDER BY a.Nome ASC LIMIT 150";
        } else {
            $sub_query_fim = " WHERE (p.dono = ? OR (
                (p.dono IS NULL OR p.dono = 0)
                AND a.id IN (
                    SELECT ct.tecnico 
                    FROM contratos_tecnico ct 
                    LEFT JOIN clube cl ON ct.clube = cl.id 
                    LEFT JOIN paises pl ON cl.Pais = pl.id 
                    WHERE pl.dono = ?
                )
            )) AND (a.Nome LIKE ?) ORDER BY a.Nome ASC LIMIT 150";
        } 

        $query = "SELECT
                    a.ID, a.Nome, a.Nascimento, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as idade, a.Mentalidade, a.Nivel, a.Estilo, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.id as idPais, p.dono as idDonoPais, a.Sexo, q.dono as donoClubeVinculado, b.nome as clubeVinculado, b.escudo as escudoClubeVinculado, b.id as idClubeVinculado, a.foto, a.disponibilidade, a.data_falecimento, a.referencia 
                FROM
                    " . $this->table_name . " a
                LEFT JOIN paises p ON a.pais = p.id
                LEFT JOIN contratos_tecnico c ON c.tecnico = a.id AND c.tipoContrato = 0
                LEFT JOIN clube b ON c.clube = b.id
                LEFT JOIN paises q ON b.pais = q.id
                " . $sub_query_fim;
                
        $stmt = $this->conn->prepare( $query );
        $item_pesquisado = "%" . $item_pesquisado . "%";
            
        if($dono === null || $dono === 0){
            $stmt->bindParam(1, $item_pesquisado);
        } else {
            $stmt->bindParam(1, $dono);
            $stmt->bindParam(2, $dono);
            $stmt->bindParam(3, $item_pesquisado);
        } 

        $stmt->execute();
        return $stmt;
    }

    function readInfo($idTecnico){
        $idTecnico = htmlspecialchars(strip_tags($idTecnico));

        $queryBase = "SELECT t.ID as id, t.Nome as nome, t.Pais as idPais, t.Nascimento as nascimento, 
                             FLOOR((DATEDIFF(CURDATE(), t.Nascimento))/365) as idade, 
                             t.Nivel as nivel, t.Mentalidade as mentalidade, t.Estilo as estilo, 
                             t.Sexo as sexo, t.foto as foto, t.disponibilidade as disponibilidade, t.data_falecimento as data_falecimento, t.referencia as referencia,
                             t.id_jogador as idJogador,
                             p.nome as Pais, p.bandeira as bandeiraPais, p.sigla as siglaPais, p.dono as donoPais 
                      FROM " . $this->table_name . " t 
                      LEFT JOIN paises p ON t.Pais = p.id 
                      WHERE t.ID = ? LIMIT 0,1";
        $stmt = $this->conn->prepare($queryBase);
        $stmt->bindParam(1, $idTecnico);
        $stmt->execute();
        $resultBase = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$resultBase) {
            $resultBase = [
                'id' => 0, 'nome' => '', 'idPais' => 0, 'nascimento' => '', 'idade' => 0,
                'nivel' => 0, 'mentalidade' => 0, 'estilo' => 0, 'sexo' => 0, 'foto' => '',
                'disponibilidade' => 1, 'data_falecimento' => null, 'referencia' => null, 'idJogador' => null,
                'Pais' => '', 'bandeiraPais' => '', 'siglaPais' => '', 'donoPais' => 0
            ];
        }

        $jogadorVinculado = null;
        if (!empty($resultBase['idJogador'])) {
            $queryJog = "SELECT j.ID as id, j.Nome as nome, j.Nascimento as nascimento, j.foto as foto,
                                j.disponibilidade as disponibilidade, j.Nivel as nivel, j.StringPosicoes as stringPosicoes,
                                j.data_falecimento as data_falecimento,
                                p.nome as pais, p.bandeira as bandeiraPais,
                                cj.clube as idClube, cl.Nome as clube, cl.Escudo as escudoClube
                         FROM jogador j
                         LEFT JOIN paises p ON j.Pais = p.id
                         LEFT JOIN contratos_jogador cj ON cj.jogador = j.ID AND cj.tipoContrato = 0
                         LEFT JOIN clube cl ON cl.ID = cj.clube
                         WHERE j.ID = ? LIMIT 0,1";
            $stmtJog = $this->conn->prepare($queryJog);
            $stmtJog->execute([(int)$resultBase['idJogador']]);
            $rowJog = $stmtJog->fetch(PDO::FETCH_ASSOC);
            if ($rowJog) {
                $jogadorVinculado = $rowJog;
            }
        }

        $queryContrato = 'SELECT c.clube as idTime, cl.Nome as time, cl.Escudo as escudoTime, cl.Pais as paisTime,
                                 l.ID as idLiga, l.nome as liga, l.logo as logoLiga, l.tier as tier,
                                 p.nome as nomePaisTime, p.bandeira as bandeiraPaisTime, p.dono as donoClube,
                                 c.prazo as fimContrato, c.salario as salario, c.modificadorNivel as modificadorNivel
                          FROM contratos_tecnico c 
                          LEFT JOIN clube cl ON cl.ID = c.clube 
                          LEFT JOIN liga l ON cl.liga = l.ID 
                          LEFT JOIN paises p ON p.id = cl.Pais 
                          WHERE c.tecnico = ? AND c.tipoContrato = 0 LIMIT 0,1';
        $stmtContrato = $this->conn->prepare($queryContrato);
        $stmtContrato->bindParam(1, $idTecnico);
        $stmtContrato->execute();
        $resultContrato = $stmtContrato->fetch(PDO::FETCH_ASSOC);

        if (!$resultContrato) {
            $resultContrato = [
                'idTime' => 0, 'time' => 'Sem clube', 'escudoTime' => '', 'paisTime' => 0,
                'idLiga' => 0, 'liga' => 'Sem clube', 'logoLiga' => '', 'tier' => '',
                'nomePaisTime' => '', 'bandeiraPaisTime' => '', 'donoClube' => 0,
                'fimContrato' => '', 'salario' => 0, 'modificadorNivel' => 0
            ];
        }

        $queryTransferencia = 'SELECT data as inicioContrato FROM transferencias_tecnico 
                               WHERE tecnico = ? AND clubeDestino = ? AND status_execucao = 1 
                               ORDER BY data DESC LIMIT 0,1';
        $stmtTransf = $this->conn->prepare($queryTransferencia);
        $stmtTransf->bindParam(1, $idTecnico);
        $stmtTransf->bindParam(2, $resultContrato['idTime']);
        $stmtTransf->execute();
        $resultTransf = $stmtTransf->fetch(PDO::FETCH_ASSOC);

        $inicioContrato = $resultTransf['inicioContrato'] ?? '';

        return array_merge($resultBase, $resultContrato, [
            'inicioContrato' => $inicioContrato,
            'jogadorVinculado' => $jogadorVinculado
        ]);
    }

    function readAllTransferencias($idTecnico, $from_record_num = 0, $records_per_page = 100){
        require_once dirname(__DIR__) . '/lib/exclusao_audit.php';
        ensureTransferSnapshotColumns($this->conn);

        $idTecnico = htmlspecialchars(strip_tags($idTecnico));

        $query = "SELECT t.id, t.data, t.dataConclusao, t.status_execucao, t.tipoTransferencia as emprestimo, 
                         t.clubeOrigem as idOrigem, COALESCE(co.Nome, t.clube_origem_nome, 'Clube extinto') as nomeOrigem, COALESCE(co.Escudo, '0.png') as escudoOrigem, 
                         lo.ID as idLigaOrigem, lo.nome as nomeLigaOrigem, po.bandeira as bandeiraOrigem, co.Pais as paisOrigem,
                         t.clubeDestino as idDestino, COALESCE(cd.Nome, t.clube_destino_nome, 'Clube extinto') as nomeDestino, COALESCE(cd.Escudo, '0.png') as escudoDestino, 
                         ld.ID as idLigaDestino, ld.nome as nomeLigaDestino, pd.bandeira as bandeiraDestino, cd.Pais as paisDestino
                  FROM transferencias_tecnico t
                  LEFT JOIN clube co ON t.clubeOrigem = co.ID
                  LEFT JOIN liga lo ON co.liga = lo.ID
                  LEFT JOIN paises po ON co.Pais = po.id
                  LEFT JOIN clube cd ON t.clubeDestino = cd.ID
                  LEFT JOIN liga ld ON cd.liga = ld.ID
                  LEFT JOIN paises pd ON cd.Pais = pd.id
                  WHERE t.tecnico = ? AND t.status_execucao = 1
                  ORDER BY t.data DESC, t.id DESC
                  LIMIT " . (int)$from_record_num . ", " . (int)$records_per_page;

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $idTecnico);
        $stmt->execute();
        return $stmt;
    }

    function countTransferencias($idTecnico){
        $idTecnico = htmlspecialchars(strip_tags($idTecnico));
        $query = "SELECT COUNT(id) as total FROM transferencias_tecnico WHERE tecnico = ? AND status_execucao = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1, $idTecnico);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'] ?? 0;
    }

    public function atualizarReferencia($idTecnico, $referencia) {
        try {
            $query = "UPDATE " . $this->table_name . " SET referencia = :referencia WHERE ID = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":referencia", $referencia);
            $stmt->bindParam(":id", $idTecnico);

            if ($stmt->execute()) {
                return true;
            }
            return false;
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                return "DUPLICATE";
            }
            return false;
        }
    }

    public function buscarPorIdJogador($idJogador) {
        $idJogador = (int)$idJogador;
        if ($idJogador <= 0) {
            return null;
        }
        $query = "SELECT t.ID as id, t.Nome as nome, t.Nascimento as nascimento, t.foto as foto,
                         t.Nivel as nivel, t.Mentalidade as mentalidade, t.Estilo as estilo,
                         t.disponibilidade as disponibilidade, t.data_falecimento as data_falecimento,
                         ct.clube as idTime, cl.Nome as time, cl.Escudo as escudoTime
                  FROM " . $this->table_name . " t
                  LEFT JOIN contratos_tecnico ct ON ct.tecnico = t.ID AND ct.tipoContrato = 0
                  LEFT JOIN clube cl ON cl.ID = ct.clube
                  WHERE t.id_jogador = ?
                  LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$idJogador]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : null;
    }

    public static function sugerirAtributosPorJogador($jogadorRow) {
        $nivelJog = isset($jogadorRow['Nivel']) ? (float)$jogadorRow['Nivel'] : (isset($jogadorRow['nivel']) ? (float)$jogadorRow['nivel'] : 60);
        $nivelTec = (int)round($nivelJog / 10);
        if ($nivelTec < 1) {
            $nivelTec = 1;
        }
        if ($nivelTec > 10) {
            $nivelTec = 10;
        }

        $posStr = isset($jogadorRow['StringPosicoes']) ? $jogadorRow['StringPosicoes'] : (isset($jogadorRow['stringPosicoes']) ? $jogadorRow['stringPosicoes'] : '');
        $posStr = str_pad((string)$posStr, 15, '0');

        $defesa = 0;
        for ($i = 0; $i <= 4; $i++) {
            if ($posStr[$i] === '1') {
                $defesa++;
            }
        }
        $meio = 0;
        for ($i = 5; $i <= 10; $i++) {
            if ($posStr[$i] === '1') {
                $meio++;
            }
        }
        $ataque = 0;
        for ($i = 11; $i <= 14; $i++) {
            if ($posStr[$i] === '1') {
                $ataque++;
            }
        }

        $visao = (int)($jogadorRow['VisaoJogo'] ?? 0);
        $cruzamentos = (int)($jogadorRow['Cruzamentos'] ?? 0);
        $finalizacao = (int)($jogadorRow['Finalizacao'] ?? 0);

        $mentalidade = 3;
        $estilo = 3;

        if ($ataque > 0 && $ataque >= $meio && $ataque >= $defesa) {
            $mentalidade = 4;
            $estilo = ($cruzamentos > $finalizacao) ? 4 : 5;
        } elseif ($defesa > 0 && $defesa >= $meio && $defesa >= $ataque) {
            $mentalidade = 2;
            $estilo = ($visao >= 65) ? 2 : 1;
        } elseif ($meio > 0) {
            $mentalidade = 3;
            $estilo = ($cruzamentos > $visao) ? 4 : 2;
        }

        return [
            'nivel' => $nivelTec,
            'mentalidade' => $mentalidade,
            'estilo' => $estilo
        ];
    }

    public function copiarFotoDeJogador($fotoJogador, $idJogador) {
        $fotoJogador = basename(trim((string)$fotoJogador));
        $placeholders = ['avatar.png', 'player.png', 'default.png', 'man.png', 'woman.png', 'manager.png', ''];
        if (in_array(strtolower($fotoJogador), $placeholders, true)) {
            return null;
        }

        $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)), '/\\');
        $origem = $docRoot . '/images/jogadores/' . $fotoJogador;
        if (!is_file($origem)) {
            return null;
        }

        $dirDestino = $docRoot . '/images/tecnicos';
        if (!is_dir($dirDestino)) {
            @mkdir($dirDestino, 0755, true);
        }

        $novoNome = 'exjog_' . (int)$idJogador . '_' . $fotoJogador;
        $destino = $dirDestino . '/' . $novoNome;
        if (@copy($origem, $destino)) {
            return $novoNome;
        }
        return null;
    }

    public function vincularJogador($idTecnico, $idJogador, $syncNascimento = 'manter') {
        $idTecnico = (int)$idTecnico;
        $idJogador = (int)$idJogador;

        if ($idTecnico <= 0 || $idJogador <= 0) {
            return ['success' => false, 'error' => 'Identificadores inválidos para vínculo.'];
        }

        $stmtTec = $this->conn->prepare("SELECT ID, Nascimento, disponibilidade, data_falecimento, id_jogador FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
        $stmtTec->execute([$idTecnico]);
        $tecRow = $stmtTec->fetch(PDO::FETCH_ASSOC);
        if (!$tecRow) {
            return ['success' => false, 'error' => 'Técnico não encontrado.'];
        }

        $stmtJog = $this->conn->prepare("SELECT ID, Nascimento, disponibilidade, data_falecimento FROM jogador WHERE ID = ? LIMIT 1");
        $stmtJog->execute([$idJogador]);
        $jogRow = $stmtJog->fetch(PDO::FETCH_ASSOC);
        if (!$jogRow) {
            return ['success' => false, 'error' => 'Jogador não encontrado.'];
        }

        $stmtDup = $this->conn->prepare("SELECT ID FROM " . $this->table_name . " WHERE id_jogador = ? AND ID <> ? LIMIT 1");
        $stmtDup->execute([$idJogador, $idTecnico]);
        if ($stmtDup->fetchColumn()) {
            return ['success' => false, 'error' => 'Este jogador já está vinculado a outro técnico.'];
        }

        $stmtUpd = $this->conn->prepare("UPDATE " . $this->table_name . " SET id_jogador = ? WHERE ID = ?");
        if (!$stmtUpd->execute([$idJogador, $idTecnico])) {
            return ['success' => false, 'error' => 'Erro ao gravar vínculo no banco de dados.'];
        }

        if ($syncNascimento === 'jogador' && !empty($jogRow['Nascimento']) && $jogRow['Nascimento'] !== '0000-00-00') {
            $stmtNasc = $this->conn->prepare("UPDATE " . $this->table_name . " SET Nascimento = ? WHERE ID = ?");
            $stmtNasc->execute([$jogRow['Nascimento'], $idTecnico]);
        } elseif ($syncNascimento === 'tecnico' && !empty($tecRow['Nascimento']) && $tecRow['Nascimento'] !== '0000-00-00') {
            $stmtNasc = $this->conn->prepare("UPDATE jogador SET Nascimento = ? WHERE ID = ?");
            $stmtNasc->execute([$tecRow['Nascimento'], $idJogador]);
        }

        $tecFalecido = ((int)$tecRow['disponibilidade'] === -3 || !empty($tecRow['data_falecimento']));
        $jogFalecido = ((int)$jogRow['disponibilidade'] === -3 || !empty($jogRow['data_falecimento']));

        if ($jogFalecido && !$tecFalecido) {
            $dataFalec = !empty($jogRow['data_falecimento']) ? $jogRow['data_falecimento'] : date('Y-m-d');
            $this->falecer($idTecnico, null, $dataFalec, false);
        } elseif ($tecFalecido && !$jogFalecido) {
            $dataFalec = !empty($tecRow['data_falecimento']) ? $tecRow['data_falecimento'] : date('Y-m-d');
            require_once __DIR__ . '/jogador.php';
            $jogObj = new Jogador($this->conn);
            $jogObj->falecer($idJogador, null, $dataFalec, false);
        }

        return ['success' => true];
    }

    public function desvincularJogador($idTecnico) {
        $idTecnico = (int)$idTecnico;
        if ($idTecnico <= 0) {
            return false;
        }
        $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET id_jogador = NULL WHERE ID = ?");
        return $stmt->execute([$idTecnico]);
    }

}
?>
